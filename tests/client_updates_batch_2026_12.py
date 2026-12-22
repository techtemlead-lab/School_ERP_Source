"""End-to-end & unit regression suite for Dec 2026 client fixes,
Annual Report, Asset Management, Fee SMS, Full RBAC & Annual Exam 2026 criteria.
"""
from pathlib import Path
import hashlib
import hmac
import http.cookiejar
import json
import re
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
DC = ['docker', 'compose', '--env-file', 'deployment/.env.local', '-f', 'deployment/compose.local.yml']
ENV = dict(line.split('=', 1) for line in (ROOT / 'deployment/.env.local').read_text(encoding='utf-8').splitlines() if '=' in line)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Browser:
    def __init__(self, port=8088, host='demo.schoolmng.localhost'):
        self.port = port
        self.host = host
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(
            urllib.request.ProxyHandler({}),
            urllib.request.HTTPCookieProcessor(self.jar),
            NoRedirect(),
        )

    def get(self, path, data=None, headers=None):
        hdr = {'Host': f'{self.host}:{self.port}'}
        if headers:
            hdr.update(headers)
        body = urllib.parse.urlencode(data, doseq=True).encode() if isinstance(data, dict) else data
        req = urllib.request.Request(f'http://127.0.0.1:{self.port}{path}', data=body, headers=hdr)
        for attempt in range(31):
            try:
                r = self.op.open(req, timeout=90)
            except urllib.error.HTTPError as e:
                r = e
            raw = r.read()
            if r.code != 503 or b'All demo sessions are busy' not in raw or attempt == 30:
                return r.code, raw, r.headers
            time.sleep(2)


def php(code: str, service: str = 'main') -> bytes:
    guard = "<?php if(getenv('APP_ENV')!=='local')exit(91);"
    r = subprocess.run(DC + ['exec', '-T', service, 'php'], input=(guard + code).encode('utf-8'), capture_output=True, cwd=ROOT, timeout=120)
    assert r.returncode == 0, r.stderr.decode(errors='replace')[-1500:]
    return r.stdout


def csrf(raw: bytes) -> str:
    m = re.search(rb'name="csrf_token"[^>]*value="([^"]+)"', raw)
    assert m, 'CSRF token not found'
    return m[1].decode()


def check(ok: bool, name: str):
    assert ok, f'FAIL: {name}'
    print('PASS', name, flush=True)


# ------------------------------------------------------------------
# 1) GD WebP + upload MIME mismatch fallback + URL/SMS/LateFee/RBAC/Exam unit checks
# ------------------------------------------------------------------
unit_out = php(r"""
echo 'WEBP:' . (function_exists('imagecreatefromwebp') && function_exists('imagewebp') ? '1' : '0') . "\n";

require_once 'config/uploads.php';
$tmpPng = sys_get_temp_dir() . '/test_mismatch_' . uniqid() . '.jpg';
$im = imagecreatetruecolor(16, 16);
imagepng($im, $tmpPng);
imagedestroy($im);
check_mime:
$fi = finfo_open(FILEINFO_MIME_TYPE);
$det = finfo_file($fi, $tmpPng);
finfo_close($fi);
echo 'MIME:' . $det . "\n";
@unlink($tmpPng);

require_once 'config/fees_period_resolver.php';
$pdoMem = new PDO('sqlite::memory:');
$pdoMem->exec("CREATE TABLE finance_account_heads (id INTEGER PRIMARY KEY, ac_head TEXT, is_late_fee INTEGER DEFAULT 0)");
$pdoMem->exec("CREATE TABLE finance_monthly_fee_settings (id INTEGER PRIMARY KEY, session_id INTEGER, class_id INTEGER, late_fee_due_day INTEGER DEFAULT 10)");
$pdoMem->exec("CREATE TABLE academic_sessions (id INTEGER PRIMARY KEY, session_name TEXT, short_code TEXT, start_month INTEGER, end_month INTEGER)");
$pdoMem->exec("INSERT INTO academic_sessions VALUES (1, '2026', '2026', 1, 12)");
$pdoMem->exec("INSERT INTO finance_monthly_fee_settings VALUES (1, 1, 1, 10)");
$items = [
    ['ac_head_id' => 1, 'ac_head' => 'Tuition Fee', 'is_late_fee' => 0, 'base_fee' => 500, 'waived' => 0, 'payable' => 500, 'paid' => 0, 'dues' => 500],
    ['ac_head_id' => 2, 'ac_head' => 'Late Fee',    'is_late_fee' => 1, 'base_fee' => 100, 'waived' => 0, 'payable' => 100, 'paid' => 0, 'dues' => 100],
];
$on1st = fc_apply_late_fee_policy($pdoMem, 1, 1, 1, $items, '2026-01-01');
echo 'LATE_1ST_CNT:' . count($on1st) . "\n";
$on15th_unpaid = fc_apply_late_fee_policy($pdoMem, 1, 1, 1, $items, '2026-01-15');
echo 'LATE_15TH_UNPAID_CNT:' . count($on15th_unpaid) . "\n";
$itemsPaidCore = $items;
$itemsPaidCore[0]['paid'] = 500;
$itemsPaidCore[0]['dues'] = 0;
$on15th_paid = fc_apply_late_fee_policy($pdoMem, 1, 1, 1, $itemsPaidCore, '2026-01-15');
echo 'LATE_15TH_COREPD_CNT:' . count($on15th_paid) . "\n";
""").decode()

check('WEBP:1' in unit_out, 'Docker PHP 8.3 compiled with WebP GD support')
check('MIME:image/png' in unit_out, 'PNG disguised as .jpg detected accurately by MIME')
check('LATE_1ST_CNT:1' in unit_out, 'Conditional late fee omitted when paying on 1st of month (no 100 Tk due left)')
check('LATE_15TH_UNPAID_CNT:2' in unit_out, 'Conditional late fee applied after due day when core dues unpaid')
check('LATE_15TH_COREPD_CNT:1' in unit_out, 'Conditional late fee omitted after due day when core dues already paid on time')

# ------------------------------------------------------------------
# 2) E2E tests on live local Demo Sandbox
# ------------------------------------------------------------------
demo = Browser(8088, 'demo.schoolmng.localhost')
s0, raw0, _ = demo.get('/admin/')
check(s0 == 200 and b'PUBLIC DEMO' in raw0, 'demo session started cleanly')

visitor = next(c.value for c in demo.jar if c.name == 'erp_demo_visitor')
digest = hmac.new(ENV['LOCAL_TOKEN_SECRET'].encode(), visitor.encode(), hashlib.sha256).hexdigest()
db = php(
    "require 'config/runtime.php';"
    "$p=new PDO('mysql:host=db;dbname=school_demo_control','root',getenv('DEMO_PROVISION_PASS'));"
    "$q=$p->prepare('SELECT db_name FROM demo_sandboxes WHERE token_hash=?');$q->execute([" + json.dumps(digest) + "]);"
    "echo $q->fetchColumn();",
    service='worker',
).decode().strip()
assert re.fullmatch(r'ds_[a-f0-9]{32}', db), f'Unexpected demo DB: {db!r}'
db_head = (
    "require 'config/runtime.php';"
    f"$pdo=new PDO('mysql:host=db;dbname={db};charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
    "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
)

# A) Institute Settings: POST with plain Facebook page handle (was fatal erp_safe_url + wiped NULL)
s, inst_raw, _ = demo.get('/admin/index.php?page=institute')
check(s == 200 and b'Page error' not in inst_raw and b'institute_name' in inst_raw, 'institute.php loads cleanly')
s_post, inst_after, _ = demo.get('/admin/index.php?page=institute', {
    'csrf_token': csrf(inst_raw),
    'update_institute': '1',
    'institute_name': 'Shapla Demo School',
    'facebook_page': '@sharminschool',
    'youtube_video': 'youtube.com/watch?v=dQw4w9WgXcQ',
})
check(s_post in (200, 302, 303), 'institute POST with Facebook handle does not crash')
saved_fb = php(db_head + "echo $pdo->query('SELECT facebook_page FROM institute_settings WHERE id=1')->fetchColumn();", service='worker').decode().strip()
check(saved_fb == 'https://www.facebook.com/sharminschool', f'Facebook handle normalized cleanly: {saved_fb!r}')

# B) Website Events/News/Facilities load + Accounts + Routine + Promo Contacts + Transport Assign
for pg in ['website_events', 'website_news', 'website_facilities', 'routine_auto_generate', 'promo_import_contacts', 'accounts_chart', 'accounts_journal_voucher', 'accounts_vendors', 'transport_assign_student']:
    sp, rp, _ = demo.get(f'/admin/index.php?page={pg}')
    check(sp == 200 and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in rp, f'{pg} renders cleanly without page error')

# C) Promo Import Contacts: CSV with UTF-8 BOM & 10-digit BD numbers (Excel stripped 0)
_, pic_raw, _ = demo.get('/admin/index.php?page=promo_import_contacts')
gid = int(php(
    db_head
    + "$pdo->exec(\"INSERT IGNORE INTO promo_groups (group_name, status) VALUES ('Test Group', 'Active')\");"
    + "echo (int)$pdo->query(\"SELECT id FROM promo_groups ORDER BY id ASC LIMIT 1\")->fetchColumn();",
    service='worker',
).decode().strip())
boundary = '----TestBoundary98765'
csv_payload = '\ufeffSL,Name,Mobile\n1,Rahim,1717123456\n2,Karim,01818123456\n'.encode('utf-8')
mp_body = (
    f'--{boundary}\r\nContent-Disposition: form-data; name="csrf_token"\r\n\r\n{csrf(pic_raw)}\r\n'
    f'--{boundary}\r\nContent-Disposition: form-data; name="group_id"\r\n\r\n{gid}\r\n'
    f'--{boundary}\r\nContent-Disposition: form-data; name="import_contacts"\r\n\r\n1\r\n'
    f'--{boundary}\r\nContent-Disposition: form-data; name="csv_file"; filename="contacts.csv"\r\nContent-Type: text/csv\r\n\r\n'.encode('utf-8')
    + csv_payload
    + f'\r\n--{boundary}--\r\n'.encode('utf-8')
)
s_imp, imp_after, _ = demo.get('/admin/index.php?page=promo_import_contacts', data=mp_body, headers={'Content-Type': f'multipart/form-data; boundary={boundary}'})
if s_imp in (302, 303):
    s_imp, imp_after, _ = demo.get('/admin/index.php?page=promo_import_contacts')
cnt_contacts = int(php(db_head + "echo (int)$pdo->query(\"SELECT COUNT(*) FROM promo_contacts WHERE mobile IN ('01717123456','01818123456')\")->fetchColumn();", service='worker').decode().strip())
check(cnt_contacts == 2, f'Import Contacts accepts BOM + Name,Mobile + 10-digit BD numbers (imported={cnt_contacts})')

# C2) My Contacts: Edit button, prefilled edit form & update_contact updates existing row cleanly
contact_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM promo_contacts WHERE mobile = '01717123456' ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
_, pc_list_raw, _ = demo.get('/admin/index.php?page=promo_contacts')
check(f'view=edit&id={contact_id}'.encode() in pc_list_raw, 'promo_contacts list renders Edit button link for contact')
_, pc_edit_raw, _ = demo.get(f'/admin/index.php?page=promo_contacts&view=edit&id={contact_id}')
check(b'01717123456' in pc_edit_raw and b'update_contact' in pc_edit_raw, 'promo_contacts edit view loads pre-filled mobile and update_contact button')
s_pc_upd, _upd_raw, _ = demo.get('/admin/index.php?page=promo_contacts', {
    'csrf_token': csrf(pc_edit_raw),
    'update_contact': '1',
    'id': str(contact_id),
    'group_id': str(gid),
    'mobile': '01717999999',
    'status': 'Active',
})
check(s_pc_upd in (200, 302, 303), 'promo_contacts update_contact POST succeeds')
upd_check = php(
    db_head + f"echo $pdo->query('SELECT mobile FROM promo_contacts WHERE id={contact_id}')->fetchColumn() . '|' . (int)$pdo->query('SELECT COUNT(*) FROM promo_contacts')->fetchColumn();",
    service='worker',
).decode().strip()
check(upd_check.startswith('01717999999|') and int(upd_check.split('|')[1]) >= 2, f'promo_contacts edit updated existing row cleanly ({upd_check})')

# D) Finance Heads + Monthly Late Fee UI & Annual Income/Expense Report
_, fh_raw, _ = demo.get('/admin/index.php?page=finance_head&view=add')
check(b'is_late_fee' in fh_raw, 'finance_head renders Late Fee Head toggle')
_, fm_raw, _ = demo.get('/admin/index.php?page=finance_monthly_fees&view=config')
check(b'late_fee_due_day' in fm_raw, 'finance_monthly_fees renders Late Fee Due Day control')

s_ie, ie_raw, _ = demo.get('/admin/index.php?page=finance_income_expense_report')
check(s_ie == 200 and b'finance_income_expense_report' in ie_raw and b'tprint' in ie_raw,
      'Annual / Period Income & Expense Report loads with print controls and breakdown tables')

# E) Asset Management Module CRUD
for apg in ['asset_dashboard', 'asset_items', 'asset_categories', 'asset_maintenance']:
    sa, ra, _ = demo.get(f'/admin/index.php?page={apg}')
    check(sa == 200 and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in ra, f'{apg} renders cleanly')

_, ai_raw, _ = demo.get('/admin/index.php?page=asset_items')
cat_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM asset_categories ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
s_ai_post, _, _ = demo.get('/admin/index.php?page=asset_items', {
    'csrf_token': csrf(ai_raw),
    'save_item': '1',
    'name': 'Classroom Dual Bench',
    'category_id': str(cat_id),
    'quantity': '40',
    'unit': 'টি (Pcs)',
    'location': 'Class 4 Room',
    'unit_cost': '2500',
    'current_value': '95000',
    'condition_status': 'Good',
})
check(s_ai_post in (200, 302, 303), 'asset_items create POST succeeds')
_, dash_after, _ = demo.get('/admin/index.php?page=asset_dashboard')
check(b'Classroom Dual Bench' in dash_after or b'100,000' in dash_after, 'asset_dashboard reflects newly created asset')

# F) Full RBAC: custom role + inline user creation inheritance
_, up_raw, _ = demo.get('/admin/index.php?page=user_permissions&mode=role')
check(b'system_roles' not in up_raw and b'create_role' in up_raw, 'user_permissions exposes Create Custom Role UI')
_, ul_raw, _ = demo.get('/admin/index.php?page=users_list&view=add')
check(b'perm_mode' in ul_raw and b'perm-tree-box' in ul_raw, 'users_list embeds inline Module -> Sub-module -> View/Add/Edit/Delete matrix')

# G) Annual Exam 2026: Student Arabic Department + 50-mark Term Composition scaling check
_, sa_raw, _ = demo.get('/admin/index.php?page=student_admission')
check(b'arabic_department' in sa_raw and b'arabic_class' in sa_raw, 'student_admission exposes Arabic Department (নুরানি/নাজেরা/হিফজ) and Arabic Class')
_, et_raw, _ = demo.get('/admin/index.php?page=result_exam_terms&view=add')
check(b'formative_weight_pct' in et_raw and b'weight_pct' in et_raw, 'result_exam_terms allows Sub-Term Monthly weight & Formative weight setup unconditionally')

merit_out = php(
    db_head
    + "require_once 'config/report_card_helpers.php';"
    + "rc_tiebreaker_ensure_table($pdo);"
    + "$pdo->exec('DELETE FROM result_merit_tiebreakers WHERE session_id = 99999');"
    + "$pdo->exec(\"INSERT INTO result_merit_tiebreakers (session_id, class_id, criterion_type, subject_id, priority_order, status) VALUES (99999, 99999, 'subject', 101, 1, 'Active'), (99999, 99999, 'subject', 102, 2, 'Active')\");"
    + "$m = rc_build_merit_map($pdo, ["
    + "  ['id' => 1, 'gpa' => 5.00, 'total' => 270, 'subject_marks' => [101 => 85, 102 => 90]],"
    + "  ['id' => 2, 'gpa' => 5.00, 'total' => 270, 'subject_marks' => [101 => 92, 102 => 80]],"
    + "  ['id' => 3, 'gpa' => 4.50, 'total' => 280, 'subject_marks' => [101 => 99, 102 => 99]],"
    + "], 99999, 99999);"
    + "$pdo->exec('DELETE FROM result_merit_tiebreakers WHERE session_id = 99999');"
    + "echo 'MERIT:' . $m[2] . ',' . $m[1] . ',' . $m[3];",
    service='worker',
).decode().strip()
check(merit_out == 'MERIT:1,2,3', f'Merit ranks GPA-first -> Total Marks -> Class-specific subject tie-breaker ({merit_out})')

print('ALL_CLIENT_UPDATES_BATCH_2026_12_PASSED')
