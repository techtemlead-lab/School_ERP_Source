"""Local E2E verification for School ERP Mobile REST API v1."""
from pathlib import Path
import json
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request
import uuid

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
    for attempt in range(25):
        try:
            r = opener.open(req, timeout=20)
            raw = r.read()
            return r.code, json.loads(raw.decode('utf-8')) if raw else {}, r.headers
        except urllib.error.HTTPError as e:
            raw = e.read()
            if e.code == 503 and b'All demo sessions are busy' in raw and attempt < 24:
                time.sleep(2)
                continue
            try:
                parsed = json.loads(raw.decode('utf-8')) if raw else {}
            except Exception:
                parsed = {'raw': raw.decode('utf-8', errors='replace')}
            return e.code, parsed, e.headers


def check(cond: bool, msg: str):
    if not cond:
        raise AssertionError(msg)
    print('PASS', msg)


# 1) Primary host rejects tenant API discovery
code, res, _ = api_call(8087, 'schoolmng.localhost', '/api/v1/school-info')
check(code == 404 and res.get('error_code') == 'PRIMARY_HOST_NOT_TENANT', 'primary host rejects school-info with JSON 404')

# 2) Demo host discovery
demo_visitor = uuid.uuid4().hex + uuid.uuid4().hex
code, res, _ = api_call(8088, 'demo.schoolmng.localhost', '/api/v1/school-info', extra_headers={'X-Demo-Visitor': demo_visitor})
check(code == 200 and res.get('success') is True and res['data'].get('erp_verified') is True, 'demo host school-info verified')
check(str(res['data'].get('erp_logo_url', '')).endswith('/assets/erp-mark.svg'), 'school-info exposes new SME erp-mark.svg')

# 3) Bound isolated school tenant full API E2E
subprocess.run(dc + ['up', '-d', 'isolated'], cwd=root, check=True, capture_output=True)
try:
    for _ in range(30):
        try:
            c, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/school-info')
            if c == 200:
                break
        except (OSError, urllib.error.URLError):
            pass
        time.sleep(1)

    # Seed disposable test branch/class/section/shift/session/students/teacher inside sc_boundfixture
    seed_php = r"""<?php
require 'config/bound_tenant.php';
$t = erp_bound_tenant();
$pdo = new PDO("mysql:host={$t['db_host']};dbname={$t['db_name']};charset=utf8mb4", $t['db_user'], $t['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec("INSERT IGNORE INTO academic_sessions (id, session_name, is_current_session, status) VALUES (1, '2026', 1, 'Active')");
$pdo->exec("INSERT IGNORE INTO branches (id, branch_name, status) VALUES (1, 'Main Campus', 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_shifts (id, branch_id, shift_name, status) VALUES (1, 1, 'Morning', 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_classes (id, class_name, rank, status) VALUES (1, 'Class 6', 1, 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_sections (id, branch_id, class_id, shift_id, section_name, status) VALUES (1, 1, 1, 1, 'Padma', 'Active')");
$pdo->exec("INSERT IGNORE INTO academic_subjects (id, class_id, subject_name, full_marks, status) VALUES (1, 1, 'Bangla', 100, 'Active')");
$pwStu = password_hash('StudentPass123', PASSWORD_DEFAULT);
$pwTch = password_hash('TeacherPass123!', PASSWORD_DEFAULT);
$pdo->exec("DELETE FROM students WHERE student_id IN ('API-S001', 'API-S002')");
$pdo->prepare("INSERT INTO students (branch_id, session_id, class_id, shift_id, section_id, student_id, roll_no, name_en, name_bn, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, password, status, is_current)
    VALUES (1, 1, 1, 1, 1, 'API-S001', '1', 'Amina Khatun', 'আমিনা খাতুন', 'Female', 'O+', 'Islam', 'Dhaka', 'Dhaka', 'Abdur Rahman', 'Fatema Begum', 'Abdur Rahman', '01711223344', ?, 'Active', 1)")->execute([$pwStu]);
$pdo->prepare("INSERT INTO students (branch_id, session_id, class_id, shift_id, section_id, student_id, roll_no, name_en, name_bn, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, password, status, is_current)
    VALUES (1, 1, 1, 1, 1, 'API-S002', '2', 'Karim Hasan', 'করিম হাসান', 'Male', 'A+', 'Islam', 'Dhaka', 'Dhaka', 'Abdur Rahman', 'Fatema Begum', 'Abdur Rahman', '01711223344', ?, 'Active', 1)")->execute([$pwStu]);
$pdo->prepare("INSERT INTO employees (branch_id, employee_id, name, type, mobile, password, status, must_change_password)
    VALUES (1, 'API-T001', 'Md. Rahim Teacher', 'Teachers', '01811223344', ?, 'Active', 0)
    ON DUPLICATE KEY UPDATE password=VALUES(password), status='Active', must_change_password=0")->execute([$pwTch]);
$tid = (int) $pdo->query("SELECT id FROM employees WHERE employee_id='API-T001' LIMIT 1")->fetchColumn();
$pdo->prepare("INSERT IGNORE INTO teacher_subject_assignments (employee_id, class_id, subject_id) VALUES (?, 1, 1)")->execute([$tid]);
$pdo->exec("INSERT IGNORE INTO leave_types (id, title, short_title, leave_days, status) VALUES (1, 'Casual Leave', 'CL', 10, 'Active')");
echo "SEEDED\n";
"""
    r = subprocess.run(dc + ['exec', '-T', 'isolated', 'php'], input=seed_php.encode('utf-8'), capture_output=True, cwd=root, timeout=30)
    check(r.returncode == 0 and b'SEEDED' in r.stdout, f'seeded mobile API test fixtures ({r.stderr.decode()})')

    code, info, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/school-info')
    check(code == 200 and info['data']['school_code'] == 'boundfixture', 'tenant school-info resolved')

    # Wrong password rejected
    code, err, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
        'portal': 'student', 'identifier': 'API-S001', 'password': 'WrongPassword', 'branch_id': 1,
    })
    check(code == 401, 'invalid student credentials rejected')

    # Guardian phone login returns 2 children
    code, stuLogin, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
        'portal': 'student', 'identifier': '01711223344', 'password': 'StudentPass123', 'branch_id': 1,
    })
    check(code == 200 and stuLogin['success'] is True, 'guardian phone login succeeded')
    children = stuLogin['data']['children']
    check(len(children) == 2, f'guardian multi-child returned 2 siblings (got {len(children)})')
    stuToken = stuLogin['data']['access_token']
    stuRefresh = stuLogin['data']['refresh_token']

    # Switch child
    otherChild = next(c for c in children if c['id'] != stuLogin['data']['user']['id'])
    code, swRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/switch-child', 'POST', {
        'student_id': otherChild['id'],
    }, token=stuToken)
    check(code == 200 and swRes['data']['user']['id'] == otherChild['id'], 'guardian switched active child')
    stuToken = swRes['data']['access_token']

    # Cross-portal forbidden
    code, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/dashboard', token=stuToken)
    check(code == 403, 'student token blocked from teacher endpoint')

    # Refresh token rotation
    code, refRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/refresh', 'POST', {
        'refresh_token': stuRefresh,
    })
    check(code == 200 and refRes['data']['refresh_token'] != stuRefresh, 'refresh token rotated')
    code, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/refresh', 'POST', {
        'refresh_token': stuRefresh,
    })
    check(code == 401, 'reusing rotated refresh token denied')

    # Teacher login & batch offline attendance sync
    code, tchLogin, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/login', 'POST', {
        'portal': 'teacher', 'identifier': 'API-T001', 'password': 'TeacherPass123!',
    })
    check(code == 200 and tchLogin['data']['portal'] == 'teacher', 'teacher login succeeded')
    tchToken = tchLogin['data']['access_token']

    code, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/dashboard', token=tchToken)
    check(code == 403, 'teacher token blocked from student endpoint')

    code, meta, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/meta', token=tchToken)
    check(code == 200 and len(meta['data']['classes']) >= 1, 'teacher metadata fetched')

    today = time.strftime('%Y-%m-%d')
    code, roster, _ = api_call(8089, 'boundfixture.schoolmng.localhost', f'/api/v1/teacher/attendance/students?class_id=1&shift_id=1&section_id=1&date={today}', token=tchToken)
    check(code == 200 and len(roster['data']['students']) >= 2, 'teacher attendance roster loaded')

    batchId = uuid.uuid4().hex
    code, syncRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/attendance/sync', 'POST', {
        'batches': [{
            'client_batch_id': batchId,
            'date': today,
            'class_id': 1,
            'shift_id': 1,
            'section_id': 1,
            'records': [
                {'student_id': otherChild['id'], 'status': 'Present'},
            ],
        }],
    }, token=tchToken)
    check(code == 200 and batchId in syncRes['data']['synced_batch_ids'], 'teacher batch offline attendance synced')

    # Verify student immediately sees synced attendance in dashboard & attendance endpoints
    code, stuAtt, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/attendance', token=stuToken)
    check(code == 200 and any(r['date'] == today and r['status'] == 'Present' for r in stuAtt['data']['records']), 'student attendance reflects teacher sync')

    code, stuDash, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/dashboard', token=stuToken)
    check(code == 200 and stuDash['data']['attendance']['today_status'] == 'Present', 'student dashboard reflects today Present status')

    # Document signed web_bridge URL
    code, docRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/documents/url?type=admit_card', token=stuToken)
    check(code == 200 and 'web_bridge.php?ticket=' in docRes['data']['url'], 'signed document bridge URL issued')

    # Teacher Homework -> Student Homework visibility
    code, hwCreate, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/homework', 'POST', {
        'class_id': 1, 'section_id': 1, 'subject_id': 1,
        'title': 'API Test Homework', 'description': 'Read Chapter 1',
    }, token=tchToken)
    check(code == 201, f'teacher created homework ({hwCreate})')

    code, stuHw, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/homework', token=stuToken)
    check(code == 200 and any(h['title'] == 'API Test Homework' for h in stuHw['data']['items']), 'student sees teacher homework')

    # Teacher Lesson Plan -> Student Lesson Plans & Syllabus
    code, lpCreate, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/lesson-plans', 'POST', {
        'class_id': 1, 'section_id': 1, 'subject_id': 1,
        'title': 'API Lesson Plan 1', 'submit_for_approval': True,
    }, token=tchToken)
    check(code == 201 and lpCreate['data']['status'] == 'Pending', f'teacher created pending lesson plan ({lpCreate})')

    code, lpList, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/lesson-plans', token=tchToken)
    check(code == 200 and any(p['title'] == 'API Lesson Plan 1' for p in lpList['data']['items']), 'teacher lists own lesson plans')

    code, stuLp, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/lesson-plans', token=stuToken)
    check(code == 200 and isinstance(stuLp['data']['items'], list), 'student lesson-plans endpoint succeeds')

    code, stuSyl, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/syllabus', token=stuToken)
    check(code == 200 and len(stuSyl['data']['subjects']) >= 1, 'student syllabus endpoint returns class subjects')

    # Teacher Leave apply & cancel
    code, lvRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/leaves', 'POST', {
        'action': 'apply', 'leave_type_id': 1, 'from_date': today, 'to_date': today, 'reason': 'Family work',
    }, token=tchToken)
    check(code == 201, f'teacher submitted leave ({lvRes})')
    leaveId = lvRes['data']['id']

    code, lvList, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/leaves', token=tchToken)
    check(code == 200 and any(l['id'] == leaveId and l['approval_status'] == 'Pending' for l in lvList['data']['applications']), 'teacher sees pending leave')

    code, lvCancel, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/leaves', 'POST', {
        'action': 'cancel', 'leave_id': leaveId,
    }, token=tchToken)
    check(code == 200, 'teacher cancelled pending leave')

    # Teacher Question Upload (text)
    code, qRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/questions', 'POST', {
        'class_id': 1, 'subject_id': 1, 'exam_name': 'Midterm', 'title': 'Bangla Model Q', 'question_text': 'Q1. Write a paragraph.',
    }, token=tchToken)
    check(code == 201, f'teacher uploaded question paper ({qRes})')

    # Student Dues, Notices, Routine, Teacher Routine
    code, duesRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/dues', token=stuToken)
    check(code == 200 and len(duesRes['data']['months']) == 12, 'student dues returns 12-month matrix')
    code, noticesRes, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/notices', token=stuToken)
    check(code == 200 and isinstance(noticesRes['data']['items'], list), 'student notices returns list')
    code, stuRt, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/student/routine', token=stuToken)
    check(code == 200 and 'Saturday' in stuRt['data']['days'], 'student routine returns week days')
    code, tchRt, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/teacher/routine', token=tchToken)
    check(code == 200 and 'Saturday' in tchRt['data']['days'], 'teacher routine returns week days')

    # Logout revokes refresh token
    code, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/logout', 'POST', {
        'refresh_token': refRes['data']['refresh_token'],
    })
    check(code == 200, 'logout succeeded')
    code, _, _ = api_call(8089, 'boundfixture.schoolmng.localhost', '/api/v1/auth/refresh', 'POST', {
        'refresh_token': refRes['data']['refresh_token'],
    })
    check(code == 401, 'revoked refresh token rejected after logout')

finally:
    subprocess.run(dc + ['stop', 'isolated'], cwd=root, check=True, capture_output=True)

print('ALL_MOBILE_API_V1_TESTS_PASSED')
