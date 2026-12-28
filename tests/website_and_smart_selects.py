"""Local-only E2E regression tests for smart single-option selects, logo flexibility,
teacher PII privacy, public result publishing & stats, and the multi-page institutional website.
"""
from pathlib import Path
import hashlib
import hmac
import http.cookiejar
import json
import re
import secrets
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
DC = ['docker', 'compose', '--env-file', 'deployment/.env.local', '-f', 'deployment/compose.local.yml']
ENV = dict(line.split('=', 1) for line in (ROOT / 'deployment/.env.local').read_text().splitlines() if '=' in line)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Browser:
    def __init__(self, port=8088, host='demo.schoolmng.localhost'):
        self.port, self.host = port, host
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
        body = urllib.parse.urlencode(data).encode() if isinstance(data, dict) else data
        req = urllib.request.Request(f'http://127.0.0.1:{self.port}{path}', data=body, headers=hdr)
        for attempt in range(31):
            try:
                r = self.op.open(req, timeout=60)
            except urllib.error.HTTPError as e:
                r = e
            raw = r.read()
            if r.code != 503 or b'All demo sessions are busy' not in raw or attempt == 30:
                return r.code, raw, r.headers
            time.sleep(2)


def php(code: str, service: str = 'worker') -> bytes:
    guard = "<?php if(getenv('APP_ENV')!=='local')exit(91);require 'config/runtime.php';"
    r = subprocess.run(DC + ['exec', '-T', service, 'php'], input=(guard + code).encode(), capture_output=True, cwd=ROOT, timeout=120)
    assert r.returncode == 0, r.stderr.decode(errors='replace')[-1200:]
    return r.stdout


def csrf(raw: bytes) -> str:
    m = re.search(rb'name="csrf_token"[^>]*value="([^"]+)"', raw)
    assert m, 'CSRF token not found in response'
    return m[1].decode()


def captcha(raw: bytes) -> str:
    return ''.join(x.decode() for x in re.findall(rb'<text[^>]*>([0-9])</text>', raw))


def check(ok: bool, name: str):
    assert ok, f'FAIL: {name}'
    print('PASS', name, flush=True)


# 1) Provision an isolated demo sandbox & obtain its DB name
adm = Browser()
status, raw, _ = adm.get('/admin/')
check(status == 200 and b'PUBLIC DEMO' in raw, 'demo admin session initialized')
visitor = next(c.value for c in adm.jar if c.name == 'erp_demo_visitor')
digest = hmac.new(ENV['LOCAL_TOKEN_SECRET'].encode(), visitor.encode(), hashlib.sha256).hexdigest()
db = php(
    "$p=new PDO('mysql:host=db;dbname=school_demo_control','root',getenv('DEMO_PROVISION_PASS'));"
    "$q=$p->prepare('SELECT db_name FROM demo_sandboxes WHERE token_hash=?');$q->execute([" + json.dumps(digest) + "]);"
    "echo $q->fetchColumn();"
).decode().strip()
assert re.fullmatch(r'ds_[a-f0-9]{32}', db), f'Unexpected db_name: {db}'

db_head = (
    "$pdo=new PDO('mysql:host=db;dbname=" + db + ";charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
    "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
)

# 2) Inspect seeded data for smart select, privacy, and result tests
meta_json = php(db_head + r"""
$branches = $pdo->query("SELECT id, branch_name FROM branches WHERE status='Active' ORDER BY id ASC")->fetchAll();
$stu = $pdo->query("SELECT id, student_id, roll_no, class_id, shift_id, section_id, session_id, branch_id FROM students WHERE status='Active' ORDER BY id ASC LIMIT 1")->fetch();
$emp = $pdo->query("SELECT id, name, mobile, email, present_address FROM employees WHERE type='Teachers' AND status='Active' AND is_current=1 ORDER BY (`rank` IS NULL OR `rank` = 0), `rank` ASC, name ASC LIMIT 1")->fetch();
$term = $pdo->query("SELECT id, session_id, term_name, website_result_publish FROM exam_terms ORDER BY id ASC LIMIT 1")->fetch();
$part = $pdo->query("SELECT id, part_name FROM exam_parts ORDER BY id ASC LIMIT 1")->fetch();
echo json_encode(['branches'=>$branches,'stu'=>$stu,'emp'=>$emp,'term'=>$term,'part'=>$part]);
""").decode()
meta = json.loads(meta_json)
check(len(meta['branches']) >= 1 and bool(meta['stu']) and bool(meta['emp']), 'demo fixture rows present')

# 3) Smart Single-Branch Auto-Selection on REAL school (isolated: sc_boundfixture, admin + student login)
bound_head = (
    "$pdo=new PDO('mysql:host=db;dbname=sc_boundfixture;charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
    "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
)
subprocess.run(DC + ['up', '-d', 'isolated'], cwd=ROOT, check=True, capture_output=True)
try:
    school = Browser(8089, 'boundfixture.schoolmng.localhost')
    for _ in range(30):
        try:
            if school.get('/health.php')[0] == 200:
                break
        except (OSError, urllib.error.URLError):
            pass
        time.sleep(1)

    b_info = json.loads(php(bound_head + r"""
$brs = $pdo->query("SELECT id FROM branches WHERE status='Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
if (count($brs) > 1) {
    $pdo->exec("UPDATE branches SET status='Inactive' WHERE id != " . (int)$brs[0]);
} elseif (count($brs) === 0) {
    $pdo->exec("INSERT INTO branches (branch_name, short_name, address, status) VALUES ('Main Branch', 'MAIN', 'Dhaka', 'Active')");
}
$b1 = (int)$pdo->query("SELECT id FROM branches WHERE status='Active' ORDER BY id ASC LIMIT 1")->fetchColumn();
$stuPw = password_hash('TestStuPass!2026', PASSWORD_DEFAULT);
$pdo->prepare("DELETE FROM students WHERE student_id='TEST-SMART-1'")->execute();
$sr = $pdo->query("SELECT * FROM students ORDER BY id ASC LIMIT 1")->fetch();
if ($sr) {
    unset($sr['id']);
    $sr['student_id'] = 'TEST-SMART-1';
    $sr['roll_no'] = '999';
    $sr['branch_id'] = $b1;
    $sr['status'] = 'Active';
    $sr['is_current'] = 1;
    $sr['password'] = $stuPw;
    $sr['must_change_password'] = 0;
    $cols = array_map(fn($c) => "`$c`", array_keys($sr));
    $pdo->prepare("INSERT INTO students (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($sr), '?')) . ")")->execute(array_values($sr));
}
echo json_encode(['b1' => $b1, 'has_stu' => (bool)$sr]);
""").decode())

    b1_id = str(int(b_info['b1']))
    # 3a) 1 Active Branch -> Admin login auto-selects AND succeeds without explicit branch_id
    s_adm_lg, adm_lg_raw, _ = school.get('/admin/')
    check(s_adm_lg == 200 and re.search(rf'<option value="{b1_id}"[^>]*selected', adm_lg_raw.decode('utf-8', 'ignore')) is not None, 'single branch pre-selected in admin login')
    s_adm_post, _, _ = school.get('/admin/', {
        'login': '1',
        'csrf_token': csrf(adm_lg_raw),
        'verification_code': captcha(adm_lg_raw),
        'username': 'bound_owner',
        'password': ENV['LOCAL_ADMIN_PASSWORD'],
    })
    check(s_adm_post == 302, 'admin login succeeds without explicit branch_id when only 1 branch exists')
    school.get('/admin/index.php?logout=1')

    if b_info['has_stu']:
        s_stu_lg, stu_lg_raw, _ = school.get('/student/login.php')
        check(s_stu_lg == 200 and re.search(rf'<option value="{b1_id}"[^>]*selected', stu_lg_raw.decode('utf-8', 'ignore')) is not None, 'single branch pre-selected in student login')
        s_stu_post, _, _ = school.get('/student/login.php', {
            'login': '1',
            'csrf_token': csrf(stu_lg_raw),
            'verification_code': captcha(stu_lg_raw),
            'student_id': 'TEST-SMART-1',
            'password': 'TestStuPass!2026',
        })
        check(s_stu_post == 302, 'student login succeeds without explicit branch_id when only 1 branch exists')

    # 3b) 2 Active Branches -> Auto-select OFF & omitted branch_id rejected
    php(bound_head + r"""
$br = $pdo->query("SELECT * FROM branches ORDER BY id ASC LIMIT 1")->fetch();
unset($br['id']);
$br['branch_name'] = 'Second Campus';
$br['short_name'] = 'B2TMP';
$br['status'] = 'Active';
$cols = array_map(fn($c) => "`$c`", array_keys($br));
$pdo->prepare("INSERT INTO branches (" . implode(',', $cols) . ") VALUES (" . implode(',', array_fill(0, count($br), '?')) . ")")->execute(array_values($br));
""")
    school2 = Browser(8089, 'boundfixture.schoolmng.localhost')
    s_adm2, adm2_raw, _ = school2.get('/admin/')
    adm2_sel = re.search(r'<select[^>]*name="branch_id"[^>]*>(.*?)</select>', adm2_raw.decode('utf-8', 'ignore'), re.S)
    check(s_adm2 == 200 and bool(adm2_sel) and 'selected' not in adm2_sel.group(1), 'multiple branches do NOT auto-select in admin login')
    s_adm2_fail, _, _ = school2.get('/admin/', {
        'login': '1',
        'csrf_token': csrf(adm2_raw),
        'verification_code': captcha(adm2_raw),
        'username': 'bound_owner',
        'password': ENV['LOCAL_ADMIN_PASSWORD'],
    })
    check(s_adm2_fail == 200, 'admin login rejects omitted branch_id when 2+ branches exist')

    if b_info['has_stu']:
        s_stu2, stu2_raw, _ = school2.get('/student/login.php')
        stu2_sel = re.search(r'<select[^>]*name="branch_id"[^>]*>(.*?)</select>', stu2_raw.decode('utf-8', 'ignore'), re.S)
        check(s_stu2 == 200 and bool(stu2_sel) and 'selected' not in stu2_sel.group(1), 'multiple branches do NOT auto-select in student login')
        s_stu2_fail, _, _ = school2.get('/student/login.php', {
            'login': '1',
            'csrf_token': csrf(stu2_raw),
            'verification_code': captcha(stu2_raw),
            'student_id': 'TEST-SMART-1',
            'password': 'TestStuPass!2026',
        })
        check(s_stu2_fail == 200, 'student login rejects omitted branch_id when 2+ branches exist')
finally:
    php(bound_head + "$pdo->exec(\"DELETE FROM branches WHERE short_name='B2TMP'\");$pdo->exec(\"DELETE FROM students WHERE student_id='TEST-SMART-1'\");")
    subprocess.run(DC + ['stop', 'isolated'], cwd=ROOT, check=True, capture_output=True)

# 4) Flexible Logo Shapes via Website Settings
s, ws_page, _ = adm.get('/admin/index.php?page=website_settings')
check(s == 200, 'admin website_settings loads HTTP 200')
ws_token = csrf(ws_page)

def save_ws(overrides: dict):
    s_cur, cur_raw, _ = adm.get('/admin/index.php?page=website_settings')
    assert s_cur == 200
    payload = {
        'csrf_token': csrf(cur_raw),
        'save_website_settings': '1',
        'logo_shape': 'auto',
        'logo_height': '68',
        'logo_bg': 'transparent',
        'breaking_news_position': 'above_hero',
        'show_teachers_page': '1',
        'show_teachers_home': '1',
        'show_type_teachers': '1',
        'show_type_staffs': '1',
        'show_type_directors': '1',
        'show_type_committee': '1',
        'show_emp_photo': '1',
        'show_emp_name': '1',
        'show_emp_designation': '1',
        'show_emp_department': '1',
        'show_emp_qualification': '1',
        'show_emp_mobile': '1',
        'show_emp_email': '1',
        'show_count_home': '1',
        'show_video_home': '1',
        'show_gallery_home': '1',
        'show_notices_home': '1',
        'show_events_home': '1',
        'show_edu_links_home': '1',
    }
    payload.update(overrides)
    code, _, _ = adm.get('/admin/index.php?page=website_settings', payload)
    assert code in (200, 302, 303), f'save_ws unexpected status {code}'

save_ws({'logo_shape': 'circle', 'logo_height': '72', 'logo_bg': 'white'})
_, home_circle, _ = adm.get('/index.php')
check(b'border-radius: 50%' in home_circle and b'height: 72px' in home_circle, 'circle logo mode reflected on public header')

save_ws({'logo_shape': 'auto', 'logo_height': '64', 'logo_bg': 'transparent'})
_, home_auto, _ = adm.get('/index.php')
check(b'border-radius: 0; object-fit: contain' in home_auto, 'auto unclipped logo mode reflected on public header')

# 5) Teacher PII Privacy & Home vs Directory Independence
emp_mobile_str = '01999888777'
emp_email_str = 'canary.teacher@private.invalid'
emp_addr_str = 'Secret House 42, Private Road'
php(db_head + "$pdo->prepare('UPDATE employees SET mobile=?, email=?, present_address=? WHERE id=?')->execute([" + json.dumps(emp_mobile_str) + "," + json.dumps(emp_email_str) + "," + json.dumps(emp_addr_str) + "," + str(int(meta['emp']['id'])) + "]);")
emp_mobile = emp_mobile_str.encode()
emp_email = emp_email_str.encode()
emp_addr = emp_addr_str.encode()
emp_name = (meta['emp']['name'] or '').encode()

# First verify enabled PII renders
s_cur, cur_raw, _ = adm.get('/admin/index.php?page=website_settings')
adm.get('/admin/index.php?page=website_settings', {
    'csrf_token': csrf(cur_raw),
    'save_website_settings': '1',
    'logo_shape': 'auto', 'logo_height': '64', 'logo_bg': 'transparent', 'breaking_news_position': 'above_hero',
    'show_teachers_page': '1', 'show_teachers_home': '1', 'show_type_teachers': '1',
    'show_emp_photo': '1', 'show_emp_name': '1', 'show_emp_designation': '1',
    'show_emp_mobile': '1', 'show_emp_email': '1', 'show_emp_address': '1',
    'show_count_home': '1', 'show_video_home': '1', 'show_gallery_home': '1', 'show_notices_home': '1', 'show_events_home': '1',
})
_, pub_home_on, _ = adm.get('/index.php')
_, pub_tch_all, _ = adm.get('/teachers.php')
check(emp_mobile in pub_home_on and emp_email in pub_home_on and emp_addr in pub_home_on, 'enabled canary PII renders on home')
check(emp_mobile in pub_tch_all and emp_email in pub_tch_all and emp_addr in pub_tch_all, 'enabled canary PII renders on teachers.php')

# Omit unchecked privacy flags because HTML checkboxes are presence-based
s_cur, cur_raw, _ = adm.get('/admin/index.php?page=website_settings')
adm.get('/admin/index.php?page=website_settings', {
    'csrf_token': csrf(cur_raw),
    'save_website_settings': '1',
    'logo_shape': 'auto', 'logo_height': '64', 'logo_bg': 'transparent', 'breaking_news_position': 'above_hero',
    'show_teachers_page': '1', 'show_teachers_home': '1', 'show_type_teachers': '1',
    'show_emp_photo': '1', 'show_emp_name': '1', 'show_emp_designation': '1',
    'show_count_home': '1', 'show_video_home': '1', 'show_gallery_home': '1', 'show_notices_home': '1', 'show_events_home': '1',
})
_, pub_home, _ = adm.get('/index.php')
_, pub_tch, _ = adm.get('/teachers.php')
php(db_head + "$pdo->exec(\"UPDATE institute_settings SET website_theme='Govt Theme-1' WHERE id=1\");")
_, pub_govt, _ = adm.get('/index.php')
php(db_head + "$pdo->exec(\"UPDATE institute_settings SET website_theme='E-Learning' WHERE id=1\");")
for label, html_bytes in [('home', pub_home), ('teachers.php', pub_tch), ('Govt Theme-1', pub_govt)]:
    check(emp_mobile not in html_bytes, f'disabled mobile PII omitted on {label}')
    check(emp_email not in html_bytes, f'disabled email PII omitted on {label}')
    check(emp_addr not in html_bytes, f'disabled address PII omitted on {label}')
    check(emp_name in html_bytes, f'teacher name still shown on {label}')

# Independence: hide on homepage, keep on /teachers.php
s_cur, cur_raw, _ = adm.get('/admin/index.php?page=website_settings')
adm.get('/admin/index.php?page=website_settings', {
    'csrf_token': csrf(cur_raw),
    'save_website_settings': '1',
    'logo_shape': 'auto', 'logo_height': '64', 'logo_bg': 'transparent', 'breaking_news_position': 'above_hero',
    'show_teachers_page': '1', 'show_type_teachers': '1', 'show_emp_photo': '1', 'show_emp_name': '1',
})
_, pub_home_off, _ = adm.get('/index.php')
_, pub_tch_on, _ = adm.get('/teachers.php')
check(emp_name not in pub_home_off and emp_name in pub_tch_on, 'homepage teacher section hidden independently while teachers.php stays active')

# Restore visible homepage teachers
save_ws({})

# 6) Public Results Lookup (strict required fields + cascading filter + individual roll + publish toggle + statistics)
if meta['term'] and meta['part']:
    sess_id = int(meta['term']['session_id'])
    term_id = int(meta['term']['id'])
    part_id = int(meta['part']['id'])
    cls_id = int(meta['stu']['class_id'])
    shf_id = int(meta['stu'].get('shift_id') or 0)
    sec_id = int(meta['stu'].get('section_id') or 0)
    qs_blank = f'/academic_result.php?session_id={sess_id}&class_id={cls_id}&shift_id={shf_id}&section_id={sec_id}&term_id={term_id}&part_id={part_id}&roll_no=&search_result=1'
    s_res, res_blank, _ = adm.get(qs_blank)
    check(s_res == 200 and (b'Roll No / Student ID is required' in res_blank or 'বাধ্যতামূলক'.encode() in res_blank) and meta['stu']['student_id'].encode() not in res_blank, 'academic_result.php rejects blank roll_no as compulsory')

    qs_one = f'/academic_result.php?session_id={sess_id}&class_id={cls_id}&shift_id={shf_id}&section_id={sec_id}&term_id={term_id}&part_id={part_id}&roll_no={urllib.parse.quote(meta["stu"]["student_id"])}&search_result=1'
    s_one, res_one, _ = adm.get(qs_one)
    check(s_one == 200 and meta['stu']['student_id'].encode() in res_one and b'ar-official-rc-stage' in res_one and b'window.print()' in res_one and b'Fatal error' not in res_one, 'academic_result.php renders official printable student report card by default')

    qs_sum = qs_one + '&view=summary'
    s_sum, res_sum, _ = adm.get(qs_sum)
    check(s_sum == 200 and meta['stu']['student_id'].encode() in res_sum and b'Fatal error' not in res_sum, 'academic_result.php renders quick summary view when requested')

    s_stat, stat_raw, _ = adm.get(f'/result_statistics.php?session_id={sess_id}&term_id={term_id}&search_result=1')
    check(s_stat == 200 and b'Fatal error' not in stat_raw and b'Uncaught' not in stat_raw, 'result_statistics.php loads HTTP 200 cleanly')

    # Test website_result_publish toggle off & back on
    s_terms, terms_raw, _ = adm.get('/admin/index.php?page=result_exam_terms')
    t_csrf = csrf(terms_raw)
    adm.get('/admin/index.php?page=result_exam_terms', {'toggle_website_publish': '1', 'id': str(term_id), 'csrf_token': t_csrf})
    _, blocked_raw, _ = adm.get(qs_one)
    check(meta['stu']['student_id'].encode() not in blocked_raw or b'not been published' in blocked_raw or 'প্রকাশ করা হয়নি'.encode() in blocked_raw, 'unpublished term hides public result')
    _, terms_raw2, _ = adm.get('/admin/index.php?page=result_exam_terms')
    adm.get('/admin/index.php?page=result_exam_terms', {'toggle_website_publish': '1', 'id': str(term_id), 'csrf_token': csrf(terms_raw2)})

# 7) Multi-Page Public Routes, 3 Themes, Bilingual bn/en & Zero Dead href="#"
public_routes = [
    '/index.php', '/about.php', '/academics.php', '/teachers.php', '/staffs.php', '/committee.php',
    '/notices.php', '/events.php', '/news.php', '/videos.php', '/gallery.php', '/careers.php',
    '/contact.php', '/branches.php', '/why_choose.php', '/messages.php',
    '/academic_result.php', '/result_statistics.php', '/admission_form.php',
]
for theme in ['E-Learning', 'Standard', 'Govt Theme-1']:
    php(db_head + "$pdo->prepare('UPDATE institute_settings SET website_theme=? WHERE id=1')->execute([" + json.dumps(theme) + "]);")
    for route in public_routes:
        for lang in ['bn', 'en']:
            sep = '&' if '?' in route else '?'
            code, body, _ = adm.get(f'{route}{sep}lang={lang}')
            assert code == 200, f'{route} ({theme}, {lang}) returned {code}'
            assert b'Fatal error' not in body and b'Parse error' not in body and b'Uncaught' not in body, f'PHP error in {route} ({theme})'
            assert b'href="#"' not in body, f'Dead href="#" found on {route} ({theme}, {lang})'
    print(f'PASS all public routes clean under theme {theme} (bn & en, 0 dead links)', flush=True)

php(db_head + "$pdo->exec(\"UPDATE institute_settings SET website_theme='E-Learning' WHERE id=1\");")

# 8) Public Contact Inquiry Flow -> Admin Inquiries View
s_c, c_raw, _ = adm.get('/contact.php')
check(s_c == 200, 'contact.php loads HTTP 200')
uniq_sub = 'Inquiry ' + secrets.token_hex(4)
s_post, _, h_post = adm.get('/contact.php', {
    'csrf_token': csrf(c_raw),
    'send_inquiry': '1',
    'name': 'Guardian Tester',
    'phone': '01711112222',
    'email': 'guardian@example.com',
    'subject': uniq_sub,
    'message': 'Please share admission schedule for Class 6.',
})
check(s_post in (200, 302, 303), 'contact inquiry POST accepted')
s_inq, inq_raw, _ = adm.get('/admin/index.php?page=website_inquiries')
check(s_inq == 200 and uniq_sub.encode() in inq_raw, 'submitted inquiry appears in admin website_inquiries list')

print('ALL_WEBSITE_AND_SMART_SELECT_CHECKS_PASSED')
