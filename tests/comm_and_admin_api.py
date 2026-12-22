"""Local Docker E2E tests for Admin mobile API, User Management role_title, and App-Only Communication module."""
from pathlib import Path
import http.cookiejar
import json
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

root = Path(__file__).resolve().parents[1]
dc = ['docker', 'compose', '--env-file', 'deployment/.env.local', '-f', 'deployment/compose.local.yml']


class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *args, **kwargs):
        return None


opener = urllib.request.build_opener(urllib.request.ProxyHandler({}), NoRedirect())


def api_call(port: int, host: str, path: str, method: str = 'GET', body=None, token: str = None, extra_headers=None):
    headers = {'Host': f'{host}:{port}' if port in (8087, 8088) else host}
    data = None
    if body is not None:
        data = json.dumps(body).encode('utf-8')
        headers['Content-Type'] = 'application/json'
    if token:
        headers['Authorization'] = f'Bearer {token}'
        headers['X-ERP-Token'] = token
    if extra_headers:
        headers.update(extra_headers)
    req = urllib.request.Request(f'http://127.0.0.1:{port}{path}', data=data, headers=headers, method=method)
    try:
        r = opener.open(req, timeout=20)
        raw = r.read()
        return r.code, json.loads(raw.decode('utf-8')) if raw else {}, r.headers
    except urllib.error.HTTPError as e:
        raw = e.read()
        try:
            parsed = json.loads(raw.decode('utf-8')) if raw else {}
        except Exception:
            parsed = {'raw': raw.decode('utf-8', errors='replace')}
        return e.code, parsed, e.headers


def check(cond: bool, msg: str):
    if not cond:
        raise AssertionError(msg)
    print('PASS', msg)


# 1) Verify App-Only invariant: web sidebars do NOT link to communication
for sidebar in ['admin/sidebar.php', 'teacher/sidebar.php', 'student/sidebar.php']:
    p = root / sidebar
    if p.exists():
        txt = p.read_text(encoding='utf-8', errors='ignore').lower()
        check('comm/threads' not in txt and 'page=communication' not in txt, f'{sidebar} has zero web Communication links')

users_list_txt = (root / 'admin/users_list.php').read_text(encoding='utf-8')
check('name="role_title"' in users_list_txt and 'name="full_name"' in users_list_txt, 'admin/users_list.php has full_name & role_title fields')
check('Principal' in users_list_txt and 'Vice Principal' in users_list_txt, 'admin/users_list.php includes Principal / Vice Principal presets')

# 2) Spin up isolated tenant and seed fixtures
subprocess.run(dc + ['up', '-d', 'isolated'], cwd=root, check=True, capture_output=True)
for _ in range(30):
    try:
        c, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/school-info')
        if c == 200:
            break
    except (OSError, urllib.error.URLError):
        pass
    time.sleep(1)

seed_php = r"""<?php
require 'config/bound_tenant.php';
$t = erp_bound_tenant();
$pdo = new PDO("mysql:host={$t['db_host']};dbname={$t['db_name']};charset=utf8mb4", $t['db_user'], $t['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("INSERT IGNORE INTO academic_sessions (id, session_name, is_current_session, status) VALUES (1, '2026', 1, 'Active')");
$pdo->exec("INSERT IGNORE INTO branches (id, branch_name, status) VALUES (1, 'Main Campus', 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_shifts (id, branch_id, shift_name, status) VALUES (1, 1, 'Morning', 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_classes (id, class_name, rank, status) VALUES (1, 'Class 6', 1, 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_sections (id, branch_id, class_id, shift_id, section_name, status) VALUES (1, 1, 1, 1, 'Padma', 'Active')");
$pwStu = password_hash('StudentPass123', PASSWORD_DEFAULT);
$pwTch = password_hash('TeacherPass123!', PASSWORD_DEFAULT);
$pwAdm = password_hash('AdminPass123!', PASSWORD_DEFAULT);

// Seed admin & principal
$pdo->exec("DELETE FROM admin WHERE username = 'api_superadmin'");
$pdo->prepare("INSERT INTO admin (username, password) VALUES ('api_superadmin', ?)")->execute([$pwAdm]);

require_once 'api/v1/_schema.php';
api_ensure_tables($pdo);

$pdo->exec("DELETE FROM system_users WHERE username IN ('principal_user', 'vp_user')");
$pdo->prepare("INSERT INTO system_users (branch_id, user_type, username, full_name, role_title, email, password, status)
    VALUES (1, 'Admin', 'principal_user', 'Dr. Hasan Mahmud', 'Principal', 'principal@demo.schoolmng.com', ?, 'Active')")->execute([$pwAdm]);
$pdo->prepare("INSERT INTO system_users (branch_id, user_type, username, full_name, role_title, email, password, status)
    VALUES (1, 'Admin', 'vp_user', 'Mrs. Nasima Akter', 'Vice Principal', 'vp@demo.schoolmng.com', ?, 'Active')")->execute([$pwAdm]);

// Seed 2 teachers & 1 student
$pdo->prepare("INSERT INTO employees (branch_id, employee_id, name, type, mobile, password, status, must_change_password)
    VALUES (1, 'COMM-T001', 'Class Teacher Karim', 'Teachers', '01811000001', ?, 'Active', 0)
    ON DUPLICATE KEY UPDATE name=VALUES(name), password=VALUES(password), status='Active', must_change_password=0")->execute([$pwTch]);
$pdo->prepare("INSERT INTO employees (branch_id, employee_id, name, type, mobile, password, status, must_change_password)
    VALUES (1, 'COMM-T002', 'Other Teacher Selina', 'Teachers', '01811000002', ?, 'Active', 0)
    ON DUPLICATE KEY UPDATE name=VALUES(name), password=VALUES(password), status='Active', must_change_password=0")->execute([$pwTch]);

$pdo->exec("DELETE FROM students WHERE student_id = 'COMM-S001'");
$pdo->prepare("INSERT INTO students (branch_id, session_id, class_id, shift_id, section_id, student_id, roll_no, name_en, name_bn, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, password, status, is_current)
    VALUES (1, 1, 1, 1, 1, 'COMM-S001', '10', 'Nadia Islam', 'নাদিয়া ইসলাম', 'Female', 'O+', 'Islam', 'Dhaka', 'Dhaka', 'Kamal Islam', 'Salma Begum', 'Kamal Islam', '01799000001', ?, 'Active', 1)")->execute([$pwStu]);

// Clean communication state
$pdo->exec("DELETE FROM comm_messages");
$pdo->exec("DELETE FROM comm_threads");
$pdo->exec("DELETE FROM comm_dedicated_teachers");
$pdo->exec("DELETE FROM comm_class_teachers");
$pdo->exec("UPDATE comm_settings SET routing_template = 'dedicated_only' WHERE id = 1");
echo "SEEDED_COMM\n";
"""
r = subprocess.run(dc + ['exec', '-T', 'isolated', 'php'], input=seed_php.encode('utf-8'), capture_output=True, cwd=root, timeout=30)
check(r.returncode == 0 and b'SEEDED_COMM' in r.stdout, f'seeded communication fixtures ({r.stderr.decode()})')

# 3) Login as Super Admin, Principal, Student, Teacher 1, Teacher 2
c, saLogin, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
    'portal': 'admin', 'identifier': 'api_superadmin', 'password': 'AdminPass123!', 'branch_id': 1,
})
check(c == 200 and saLogin['data']['portal'] == 'admin' and saLogin['data']['admin']['is_super_admin'] is True, 'super admin mobile login works')
saTok = saLogin['data']['access_token']

c, prLogin, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
    'portal': 'admin', 'identifier': 'principal_user', 'password': 'AdminPass123!', 'branch_id': 1,
})
check(c == 200 and prLogin['data']['admin']['role_title'] == 'Principal' and prLogin['data']['admin']['full_name'] == 'Dr. Hasan Mahmud', 'Principal system_user login returns full_name & role_title')
prTok = prLogin['data']['access_token']

c, dash, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/admin/dashboard', 'GET', token=prTok)
check(c == 200 and dash['data']['total_students'] >= 1 and dash['data']['comm_routing_template'] == 'dedicated_only', 'admin/dashboard returns KPIs')

# Web ticket & session-bridge test
c, ticketRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/admin/web-ticket', 'GET', token=prTok)
check(c == 200 and 'web_bridge.php?ticket=' in ticketRes['data']['url'], 'admin/web-ticket returns signed URL')
qs = urllib.parse.urlparse(ticketRes['data']['url']).query
cj = http.cookiejar.CookieJar()
cookieOpener = urllib.request.build_opener(urllib.request.ProxyHandler({}), urllib.request.HTTPCookieProcessor(cj), NoRedirect())
req = urllib.request.Request(f'http://127.0.0.1:8089/api/v1/web_bridge.php?{qs}', headers={'Host': 'boundfixture.schoolmng.localhost'})
try:
    wbResp = cookieOpener.open(req, timeout=15)
    wbCode, wbLoc = wbResp.code, wbResp.headers.get('Location', '')
except urllib.error.HTTPError as e:
    wbCode, wbLoc = e.code, e.headers.get('Location', '')
check(wbCode in (301, 302) and 'admin/index.php' in wbLoc and len(list(cj)) > 0, 'web_bridge sets admin session cookie & redirects')

cookieHeader = '; '.join(f'{ck.name}={ck.value}' for ck in cj)
c, brRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/session-bridge', 'POST', {'portal': 'admin'}, extra_headers={'Cookie': cookieHeader})
check(c == 200 and brRes['data']['portal'] == 'admin' and brRes['data']['profile']['role_title'] == 'Principal' and bool(brRes['data']['access_token']), 'session-bridge exchanges Desktop web cookie for JWT')

c, stuLogin, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
    'portal': 'student', 'identifier': 'COMM-S001', 'password': 'StudentPass123', 'branch_id': 1,
})
check(c == 200, 'student login succeeds')
stuTok = stuLogin['data']['access_token']

c, t1Login, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
    'portal': 'teacher', 'identifier': 'COMM-T001', 'password': 'TeacherPass123!', 'branch_id': 1,
})
t1Tok = t1Login['data']['access_token']
t1Id = t1Login['data']['user']['id']

c, t2Login, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
    'portal': 'teacher', 'identifier': 'COMM-T002', 'password': 'TeacherPass123!', 'branch_id': 1,
})
t2Tok = t2Login['data']['access_token']
t2Id = t2Login['data']['user']['id']

# 4) Student starts support chat -> Template 1 (dedicated_only): only Admin sees it initially
c, thRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads', 'POST', {
    'channel_type': 'student_support', 'message': 'স্যার, আমাদের ক্লাস রুটিন জানতে চাই।',
}, token=stuTok)
check(c in (200, 201), 'student creates student_support thread')
stuThreadId = thRes['data']['thread']['id']

c, adminThreads, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads', 'GET', token=prTok)
check(c == 200 and any(t['id'] == stuThreadId for t in adminThreads['data']['threads']), 'Admin/Principal sees student message immediately')

c, t1Threads, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads?channel_type=student_support', 'GET', token=t1Tok)
check(c == 200 and len(t1Threads['data']['threads']) == 0, 'Template 1 default: Teacher 1 does NOT see student thread before Admin assignment')

c, t1Blocked, _ = api_call(8089, 'boundfixture.schoolmng.localhost', f'/api/v1/comm/messages?thread_id={stuThreadId}', 'GET', token=t1Tok)
check(c == 403, 'Template 1 default: unassigned teacher gets 403 on student thread')

# Admin dedicates Teacher 1 to this thread -> Teacher 1 can now view & reply; Teacher 2 still blocked
c, asgRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/assign-teacher', 'POST', {
    'thread_id': stuThreadId, 'teacher_ids': [t1Id],
}, token=prTok)
check(c == 200 and t1Id in asgRes['data']['thread']['dedicated_teacher_ids'], 'Admin assigns dedicated teacher to thread')

c, t1Reply, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': stuThreadId, 'body': 'রুটিন আপডেট করা হয়েছে।',
}, token=t1Tok)
check(c == 201, 'dedicated Teacher 1 replies to student thread')

c, t2StillBlocked, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': stuThreadId, 'body': 'Unauthorized reply',
}, token=t2Tok)
check(c == 403, 'Template 1: non-dedicated Teacher 2 cannot reply')

# Admin replies too -> verify sender audit identity in listMessages
c, prReply, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': stuThreadId, 'body': 'প্রিন্সিপাল অফিস থেকে নিশ্চিত করা হলো।',
}, token=prTok)
check(c == 201, 'Principal replies to student thread')

c, msgList, _ = api_call(8089, 'boundfixture.schoolmng.localhost', f'/api/v1/comm/messages?thread_id={stuThreadId}', 'GET', token=saTok)
msgs = msgList['data']['messages']
check(any(m['sender_name'] == 'Dr. Hasan Mahmud' and m['sender_role_title'] == 'Principal' for m in msgs), 'Admin audit sees sender_name + role_title (Principal)')
check(any(m['sender_name'] == 'Class Teacher Karim' and m['sender_portal'] == 'teacher' for m in msgs), 'Admin audit sees teacher identity')

# 5) Template 2 (class_teacher): clear thread override & map Teacher 1 to Class 6 (class_id=1)
api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/assign-teacher', 'POST', {'thread_id': stuThreadId, 'teacher_ids': []}, token=prTok)
c, tpl2Res, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/settings', 'POST', {
    'routing_template': 'class_teacher',
    'class_teachers': [{'class_id': 1, 'employee_id': t1Id}],
}, token=prTok)
check(c == 200 and tpl2Res['data']['routing_template'] == 'class_teacher', 'Admin sets Template 2 (class_teacher)')

c, t1ClassThreads, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads?channel_type=student_support', 'GET', token=t1Tok)
check(c == 200 and any(t['id'] == stuThreadId for t in t1ClassThreads['data']['threads']), 'Template 2: assigned Class Teacher sees class student thread')

c, t2ClassBlocked, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads?channel_type=student_support', 'GET', token=t2Tok)
check(c == 200 and len(t2ClassBlocked['data']['threads']) == 0, 'Template 2: Teacher 2 (not Class Teacher) does not see Class 6 thread')

# 6) Template 3 (all_teachers): Teacher 2 can now see & reply!
c, tpl3Res, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/settings', 'POST', {
    'routing_template': 'all_teachers',
}, token=prTok)
check(c == 200 and tpl3Res['data']['routing_template'] == 'all_teachers', 'Admin sets Template 3 (all_teachers)')

c, t2AllThreads, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads?channel_type=student_support', 'GET', token=t2Tok)
check(c == 200 and any(t['id'] == stuThreadId for t in t2AllThreads['data']['threads']), 'Template 3: all active teachers see student thread')

c, t2AllReply, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': stuThreadId, 'body': 'আমিও উত্তর দিতে পারছি।',
}, token=t2Tok)
check(c == 201, 'Template 3: any teacher can reply')

# 7) Internal Teacher <-> Principal chat + Call + Google Meet + Bad URL guard
c, dirRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/directory', 'GET', token=t1Tok)
check(c == 200 and any(a['role_title'] == 'Principal' for a in dirRes['data']['admins']), 'Teacher directory lists Principal')
principalRow = next(a for a in dirRes['data']['admins'] if a['role_title'] == 'Principal')

c, staffTh, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/threads', 'POST', {
    'channel_type': 'staff_internal',
    'admin_user_id': principalRow['id'],
    'subject': 'পরীক্ষার প্রস্তুতি ও মিটিং',
    'message': 'আসসালামু আলাইকুম স্যার, আজ মিটিং কখন?',
}, token=t1Tok)
check(c in (200, 201), 'Teacher starts internal thread with Principal')
staffThreadId = staffTh['data']['thread']['id']

c, callMsg, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': staffThreadId,
    'message_type': 'call_invite',
    'body': 'জরুরি ভয়েস/ভিডিও কল জয়েন করুন',
}, token=prTok)
check(c == 201 and str(callMsg['data']['message']['meeting_url']).startswith('https://meet.jit.si/SchoolERP-'), 'Principal sends app-to-app Call invite link')

c, meetMsg, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': staffThreadId,
    'message_type': 'google_meet',
    'body': 'স্টাফ গুগল মিট',
    'meeting_url': 'https://meet.google.com/abc-defg-hij',
}, token=prTok)
check(c == 201 and meetMsg['data']['message']['meeting_url'] == 'https://meet.google.com/abc-defg-hij', 'Principal sends Google Meet link')

c, badMeet, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/comm/messages', 'POST', {
    'thread_id': staffThreadId,
    'message_type': 'google_meet',
    'body': 'XSS test',
    'meeting_url': 'javascript:alert(1)',
}, token=prTok)
check(c == 422, 'Unsafe non-Meet/Jitsi URL rejected with 422')

print('ALL_COMM_AND_ADMIN_API_TESTS_PASSED')
