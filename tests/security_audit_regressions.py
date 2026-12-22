"""Local-only end-to-end regression suite for Wave 1–7 security and logic audit fixes."""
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
COMPOSE = ['docker', 'compose', '--env-file', 'deployment/.env.local', '-f', 'deployment/compose.local.yml']
ENV = dict(line.split('=', 1) for line in (ROOT / 'deployment/.env.local').read_text().splitlines() if '=' in line)


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


class Browser:
    def __init__(self, port=8088, host='demo.schoolmng.localhost'):
        self.port, self.host = port, host
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(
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
                resp = self.opener.open(req, timeout=45)
            except urllib.error.HTTPError as err:
                resp = err
            raw = resp.read()
            if resp.code != 503 or b'All demo sessions are busy' not in raw or attempt == 30:
                return resp.code, raw, resp.headers
            time.sleep(2)


def php(code: str, service: str = 'worker') -> bytes:
    guard = "<?php if(getenv('APP_ENV')!=='local')exit(91);"
    res = subprocess.run(
        COMPOSE + ['exec', '-T', service, 'php'],
        input=(guard + code).encode(),
        capture_output=True,
        cwd=ROOT,
        timeout=60,
    )
    assert res.returncode == 0, res.stderr.decode(errors='replace')[-1000:]
    return res.stdout


def visitor_db_exec(visitor_cookie: str, body: str) -> bytes:
    token_hash = hmac.new(ENV['LOCAL_TOKEN_SECRET'].encode(), visitor_cookie.encode(), hashlib.sha256).hexdigest()
    return php(
        "require 'config/demo_worker.php';"
        "$c=demo_provisioner();$c->exec('USE school_demo_control');"
        "$q=$c->prepare('SELECT db_name FROM demo_sandboxes WHERE token_hash=? AND hour_key='.demo_hour().' LIMIT 1');"
        "$q->execute([" + json.dumps(token_hash) + "]);$db=$q->fetchColumn();"
        "if(!$db)throw new RuntimeException('Visitor sandbox not found');"
        "$p=new PDO('mysql:host=db;dbname='.$db.';charset=utf8mb4',getenv('DEMO_PROVISION_USER'),getenv('DEMO_PROVISION_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
        + body,
        service='worker',
    )


def demo_sql(body: str) -> bytes:
    return php(
        "require 'config/demo_worker.php';"
        "$c=demo_provisioner();$c->exec('USE school_demo_control');"
        "$db=$c->query('SELECT db_name FROM demo_sandboxes WHERE ready=1 AND hour_key='.demo_hour().' ORDER BY id DESC LIMIT 1')->fetchColumn();"
        "$p=new PDO('mysql:host=db;dbname='.$db.';charset=utf8mb4',getenv('DEMO_PROVISION_USER'),getenv('DEMO_PROVISION_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
        + body,
        service='worker',
    )


def csrf(raw: bytes) -> str:
    m = re.search(rb'name="csrf_token"[^>]*value="([^"]+)"', raw)
    assert m, 'missing csrf_token'
    return m[1].decode()


def captcha(raw: bytes) -> str:
    return ''.join(x.decode() for x in re.findall(rb'<text[^>]*>([0-9])</text>', raw))


def check(ok: bool, label: str) -> None:
    if not ok:
        raise AssertionError(label)
    print('PASS', label)


# 1. Double-slash //master/ guard on demo host & direct subpage 404 blocking
anon = Browser(8088, 'demo.schoolmng.localhost')
check(anon.get('//master/login.php')[0] == 404, 'double-slash //master/login.php blocked on demo host')
for subpage in ['/admin/lesson_plan.php', '/admin/homework.php', '/teacher/exam_routine.php', '/student/report_card.php']:
    check(anon.get(subpage)[0] == 404, f'direct included controller denied with 404: {subpage}')
check(anon.get('/admin/captcha_refresh.php')[0] == 200, 'allowed standalone endpoint admin/captcha_refresh.php stays reachable')

# 2. Unauthenticated ZKTeco SN rejection (no auto device registration)
before_dev = int(demo_sql("echo (int)$p->query(\"SELECT COUNT(*) FROM attendance_devices WHERE cloud_device_sn='ROGUE-SN-999' OR device_serial='ROGUE-SN-999'\")->fetchColumn();"))
zk_status, _, _ = anon.get('/admin/zk_receiver.php?SN=ROGUE-SN-999&table=ATTLOG', data=b'101\t2026-10-01 08:00:00\t0\t1\n')
after_dev = int(demo_sql("echo (int)$p->query(\"SELECT COUNT(*) FROM attendance_devices WHERE cloud_device_sn='ROGUE-SN-999' OR device_serial='ROGUE-SN-999'\")->fetchColumn();"))
check(zk_status == 403 and after_dev == before_dev, 'zk_receiver rejects unauthenticated unknown SN without creating device row')

# 3. Helper collision & ledger/grade-band/landing i18n unit invariants via container PHP
php(
    "require 'config/accounts_helpers.php';"
    "require 'config/academic_calendar_helpers.php';"
    "require 'config/report_card_helpers.php';"
    "require 'landing/i18n.php';"
    "$bands=[['mark_from'=>80,'mark_to'=>100,'grade_name'=>'A+','grade_point'=>5.0],['mark_from'=>70,'mark_to'=>79,'grade_name'=>'A','grade_point'=>4.0]];"
    "$b0=rc_match_grade_band(80.0,$bands);$b1=rc_match_grade_band(79.5,$bands);$b2=rc_match_grade_band(79.4,$bands);"
    "if(!$b0||$b0['grade_name']!=='A+')throw new RuntimeException('80.0 band failed');"
    "if(!$b1||$b1['grade_name']!=='A')throw new RuntimeException('79.5 band failed');"
    "if(!$b2||$b2['grade_name']!=='A')throw new RuntimeException('79.4 band failed');"
    "$html='<textarea>Standard</textarea><p>Pricing</p>';"
    "$_GET['lang']='bn';$out=landing_translate_html($html);"
    "if(!str_contains($out,'<textarea>Standard</textarea>'))throw new RuntimeException('landing_i18n mutated textarea');"
    "echo 'OK';",
    service='demo',
)
check(True, 'accounts + academic calendar helpers load without collision, grade bands handle 79.4/79.5, and landing_i18n preserves textarea')

# 4. Negative Dr/Cr lines rejected in ac_post_journal()
neg_res = demo_sql(
    "require 'config/accounts_helpers.php';"
    "try{"
    "  ac_post_journal($p,'Journal','2026-10-01','Negative test',[['account_id'=>1,'debit'=>-10,'credit'=>0],['account_id'=>2,'debit'=>0,'credit'=>-10]],'tester');"
    "  echo 'UNSAFE';"
    "}catch(RuntimeException $e){echo 'SAFE';}"
)
check(neg_res.strip() == b'SAFE', 'ac_post_journal rejects negative Debit/Credit amounts')

# 5. Zero Rickroll placeholder left in index.php
idx_txt = (ROOT / 'index.php').read_text(encoding='utf-8')
check('dQw4w9WgXcQ' not in idx_txt and '৬ষ্ঠ ৮TM' not in idx_txt, 'index.php free of Rickroll embed and class typo')

# 6. Read-only restricted admin RBAC (incl. change_password=1 bypass) & non-teacher Staffs login denial on real isolated tenant
subprocess.run(COMPOSE + ['up', '-d', 'isolated'], cwd=ROOT, check=True, capture_output=True)
ro_uid = None
staff_eid = None
try:
    iso = Browser(8089, 'boundfixture.schoolmng.localhost')
    for _ in range(30):
        try:
            if iso.get('/health.php')[0] == 200:
                break
        except (OSError, urllib.error.URLError):
            pass
        time.sleep(1)

    ro_user = 'ro_' + secrets.token_hex(4)
    ro_pw = 'AuditPass!' + secrets.token_hex(6)
    staff_code = 'STF-' + secrets.token_hex(3)
    staff_pw = 'StaffPass!' + secrets.token_hex(6)

    created = json.loads(php(
        "require 'config/bound_tenant.php';$t=erp_bound_tenant();"
        "$p=new PDO('mysql:host='.$t['db_host'].';dbname='.$t['db_name'].';charset=utf8mb4',$t['db_user'],$t['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
        "require 'config/permissions.php';perm_ensure_tables($p);"
        "$p->prepare(\"INSERT INTO system_users(branch_id,user_type,username,password,status,permissions_restricted) VALUES(1,'Admin',?,?,'Active',1)\")->execute([" + json.dumps(ro_user) + ",password_hash(" + json.dumps(ro_pw) + ",PASSWORD_DEFAULT)]);"
        "$uid=(int)$p->lastInsertId();"
        "$p->prepare(\"INSERT INTO user_menu_permissions(system_user_id,page_key,can_add,can_edit,can_delete) VALUES(?,'website_notice',0,0,0) ON DUPLICATE KEY UPDATE can_add=0,can_edit=0,can_delete=0\")->execute([$uid]);"
        "$p->prepare(\"INSERT INTO employees(employee_id,name,mobile,type,status,branch_id,password,must_change_password) VALUES(?,'Office Staff','01700000998','Staffs','Active',1,?,0)\")->execute([" + json.dumps(staff_code) + ",password_hash(" + json.dumps(staff_pw) + ",PASSWORD_DEFAULT)]);"
        "$sid=(int)$p->lastInsertId();"
        "echo json_encode([$uid,$sid]);",
        service='isolated',
    ).decode())
    ro_uid, staff_eid = created

    _, raw, _ = iso.get('/admin/')
    login_code, _, _ = iso.get('/admin/', {
        'csrf_token': csrf(raw),
        'login': '1',
        'username': ro_user,
        'password': ro_pw,
        'verification_code': captcha(raw),
        'branch_id': '1',
    })
    check(login_code == 302, 'restricted admin login succeeds on isolated school tenant')

    v_status, page_raw, _ = iso.get('/admin/index.php?page=website_notice')
    check(v_status == 200, 'restricted admin can view authorized module page')
    deny_code, deny_body, _ = iso.get('/admin/index.php?page=website_notice', {
        'csrf_token': csrf(page_raw),
        'save_notice': '1',
        'title': 'Restricted Admin Denied Write',
        'notice_date': '2026-10-01',
    })
    deny_cnt = int(php(
        "require 'config/bound_tenant.php';$t=erp_bound_tenant();"
        "$p=new PDO('mysql:host='.$t['db_host'].';dbname='.$t['db_name'].';charset=utf8mb4',$t['db_user'],$t['db_pass']);"
        "echo (int)$p->query(\"SELECT COUNT(*) FROM notices WHERE title='Restricted Admin Denied Write'\")->fetchColumn();",
        service='isolated',
    ).decode())
    check((deny_code == 403 or 'করার অনুমতি আপনার নেই'.encode() in deny_body) and deny_cnt == 0, 'restricted admin denied mutation on authorized view-only page')
    iso.get('/admin/index.php?page=website_notice', {
        'csrf_token': csrf(page_raw),
        'change_password': '1',
        'save_notice': '1',
        'title': 'Bypass Attempt Marker',
        'notice_date': '2026-10-01',
    })
    bypass_cnt = int(php(
        "require 'config/bound_tenant.php';$t=erp_bound_tenant();"
        "$p=new PDO('mysql:host='.$t['db_host'].';dbname='.$t['db_name'].';charset=utf8mb4',$t['db_user'],$t['db_pass']);"
        "echo (int)$p->query(\"SELECT COUNT(*) FROM notices WHERE title='Bypass Attempt Marker'\")->fetchColumn();",
        service='isolated',
    ).decode())
    check(bypass_cnt == 0, 'change_password=1 cannot bypass RBAC to trigger page mutation')
    ajax_code, _, _ = iso.get('/admin/ajax/result_marks_entry_subject_ajax.php', {'action': 'load'})
    check(ajax_code == 403, 'restricted admin denied unauthorized result AJAX endpoint')

    # Non-teacher employee denied teacher portal login
    staff_browser = Browser(8089, 'boundfixture.schoolmng.localhost')
    _, t_raw, _ = staff_browser.get('/teacher/login.php')
    t_code, t_body, _ = staff_browser.get('/teacher/login.php', {
        'csrf_token': csrf(t_raw),
        'login': '1',
        'employee_id': staff_code,
        'password': staff_pw,
        'verification_code': captcha(t_raw),
    })
    check(t_code == 200 and staff_browser.get('/teacher/index.php')[0] == 302, 'non-teacher employee (Staffs) rejected by teacher portal login')
finally:
    if ro_uid or staff_eid:
        php(
            "require 'config/bound_tenant.php';$t=erp_bound_tenant();"
            "$p=new PDO('mysql:host='.$t['db_host'].';dbname='.$t['db_name'].';charset=utf8mb4',$t['db_user'],$t['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
            + (f"$p->exec('DELETE FROM user_menu_permissions WHERE system_user_id={int(ro_uid)}');$p->exec('DELETE FROM system_users WHERE id={int(ro_uid)}');" if ro_uid else "")
            + (f"$p->exec('DELETE FROM employees WHERE id={int(staff_eid)}');" if staff_eid else ""),
            service='isolated',
        )
    subprocess.run(COMPOSE + ['stop', 'isolated'], cwd=ROOT, check=True, capture_output=True)

# 7. Teacher exam_routine is read-only & cross-teacher homework delete IDOR blocked
teacher_only = Browser(8088, 'demo.schoolmng.localhost')
check(teacher_only.get('/teacher/')[0] == 200, 'demo teacher one-click login')
v_cookie = next(c.value for c in teacher_only.jar if c.name == 'erp_demo_visitor')
er_code, er_raw, _ = teacher_only.get('/teacher/index.php?page=result_exam_routine')
check(er_code == 200 and b'Exam Routine (Read-Only)' in er_raw and b'delete_routine' not in er_raw, 'teacher exam_routine renders read-only schedule without admin mutators')
er_cnt_before = int(visitor_db_exec(v_cookie, "echo $p->query(\"SHOW TABLES LIKE 'exam_routines'\")->fetchColumn() ? (int)$p->query('SELECT COUNT(*) FROM exam_routines')->fetchColumn() : 0;").decode())
teacher_only.get('/teacher/index.php?page=result_exam_routine', {'save_routine': '1', 'delete': '1', 'id': '1'})
er_cnt_after = int(visitor_db_exec(v_cookie, "echo $p->query(\"SHOW TABLES LIKE 'exam_routines'\")->fetchColumn() ? (int)$p->query('SELECT COUNT(*) FROM exam_routines')->fetchColumn() : 0;").decode())
adm_er_code, adm_er_body, _ = teacher_only.get('/admin/index.php?page=result_exam_routine', {'save_routine': '1'})
check(er_cnt_before == er_cnt_after and (adm_er_code in (302, 403) or b'name="login"' in adm_er_body) and teacher_only.get('/admin/result_exam_routine.php')[0] == 404, 'teacher cannot mutate exam_routine via POST or admin router')

hw_id = int(visitor_db_exec(
    v_cookie,
    "$p->exec(\"INSERT IGNORE INTO employees(employee_id,name,mobile,type,status,branch_id) VALUES('DEMO-T999','Other Teacher','01700000999','Teachers','Active',1)\");"
    "$t2=(int)$p->query(\"SELECT id FROM employees WHERE employee_id='DEMO-T999'\")->fetchColumn();"
    "$p->prepare(\"INSERT INTO elearning_homework(teacher_id,class_id,subject_id,title) VALUES(?,1,1,'Other Teacher HW')\")->execute([$t2]);"
    "echo (int)$p->lastInsertId();",
).decode())
teacher_only.get(f'/teacher/index.php?page=homework&delete={hw_id}')
still_exists = int(visitor_db_exec(v_cookie, f"echo (int)$p->query('SELECT COUNT(*) FROM elearning_homework WHERE id={hw_id}')->fetchColumn();").decode())
check(still_exists == 1, 'teacher cannot delete another teacher homework (cross-teacher IDOR blocked)')

# 8. Student portal implemented pages (report_card, my_teacher, my_syllabus, assignment) render real UI
check(teacher_only.get('/student/')[0] == 200, 'demo student one-click login')
expected_markers = {
    'report_card': b'My Report Card',
    'my_teacher': b'My Subject Teachers',
    'my_syllabus': b'My Syllabus',
    'assignment': b'My Assignments',
}
for sp, marker in expected_markers.items():
    sc, sbody, _ = teacher_only.get(f'/student/index.php?page={sp}')
    check(sc == 200 and b'Coming Soon' not in sbody and b'Feature coming soon' not in sbody and marker in sbody, f'student portal page implemented & renders 200: {sp}')

# 9. master/resolve-school.php returns 404 JSON (not 500 TypeError) & result_exam_routine_ajax works
main_browser = Browser(8087, 'schoolmng.localhost')
rs_code, rs_body, _ = main_browser.get('/master/resolve-school.php?school_code=INVALID_CODE_XYZ')
check(rs_code == 404 and b'"success":false' in rs_body, 'master/resolve-school.php returns 404 JSON cleanly without TypeError')

admin_demo = Browser(8088, 'demo.schoolmng.localhost')
check(admin_demo.get('/admin/')[0] == 200, 'demo admin session initialized for exam routine AJAX check')
er_ajax_code, er_ajax_body, _ = admin_demo.get('/admin/ajax/result_exam_routine_ajax.php?portal=admin&action=sections&class_id=1&shift_id=1')
check(er_ajax_code == 200 and b'"success":true' in er_ajax_body, 'result_exam_routine_ajax responds 200 JSON with portal=admin')

print('All Wave 8 security & audit regression checks passed.')
