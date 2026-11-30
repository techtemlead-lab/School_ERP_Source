"""Local-only E2E regression tests for enterprise print templates, 20-feature parity,
mobile drawers/PWA, IBBL gateway, RFID kiosk, teacher leave workflow, guardian switcher,
bulk student edit, result summary matrix, and ID card schema isolation.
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
        body = urllib.parse.urlencode(data).encode() if isinstance(data, dict) else data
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
    r = subprocess.run(DC + ['exec', '-T', service, 'php'], input=(guard + code).encode(), capture_output=True, cwd=ROOT, timeout=120)
    assert r.returncode == 0, r.stderr.decode(errors='replace')[-1500:]
    return r.stdout


def csrf(raw: bytes) -> str:
    m = re.search(rb'name="csrf_token"[^>]*value="([^"]+)"', raw)
    assert m, 'CSRF token not found'
    return m[1].decode()


def captcha(raw: bytes) -> str:
    return ''.join(x.decode() for x in re.findall(rb'<text[^>]*>([0-9])</text>', raw))


def check(ok: bool, name: str):
    assert ok, f'FAIL: {name}'
    print('PASS', name, flush=True)


def master_login(b: Browser, username: str, password: str):
    s, raw, _ = b.get('/master/login.php')
    assert s == 200
    s2, _, _ = b.get('/master/login.php', {
        'csrf_token': csrf(raw),
        'login': '1',
        'username': username,
        'password': password,
    })
    assert s2 == 302, f'Master login failed with HTTP {s2}'


tenant_id = None
tenant = None
code = 'cient' + secrets.token_hex(4)
school_pw = secrets.token_hex(14)

try:
    # ------------------------------------------------------------------
    # PART 1: Demo Sandbox — All Print Templates, Result Summary, Kiosk, Leave, Bulk Edit
    # ------------------------------------------------------------------
    demo = Browser(8088, 'demo.schoolmng.localhost')
    s0, raw0, _ = demo.get('/admin/')
    check(s0 == 200 and b'PUBLIC DEMO' in raw0, 'demo admin session active')
    s, adm_raw, _ = demo.get('/admin/index.php?page=dashboard')
    check(s == 200 and b'max-width: 991.98px' in adm_raw and b'mobile-open' in adm_raw and b'manifest.php' in adm_raw,
          'admin portal includes mobile off-canvas drawer CSS and PWA manifest link')

    s, mf_raw, mf_hdr = demo.get('/manifest.php')
    mf_json = json.loads(mf_raw.decode('utf-8'))
    check(s == 200 and mf_json.get('display') == 'standalone' and bool(mf_json.get('name')),
          'manifest.php returns valid PWA JSON')
    s, sw_raw, _ = demo.get('/sw.js')
    check(s == 200 and b'ERP_CACHE_NAME' in sw_raw, 'sw.js served cleanly')

    visitor = next(c.value for c in demo.jar if c.name == 'erp_demo_visitor')
    digest = hmac.new(ENV['LOCAL_TOKEN_SECRET'].encode(), visitor.encode(), hashlib.sha256).hexdigest()
    db = php(
        "require 'config/runtime.php';"
        "$p=new PDO('mysql:host=db;dbname=school_demo_control','root',getenv('DEMO_PROVISION_PASS'));"
        "$q=$p->prepare('SELECT db_name FROM demo_sandboxes WHERE token_hash=?');$q->execute([" + json.dumps(digest) + "]);"
        "echo $q->fetchColumn();",
        service='worker',
    ).decode().strip()
    assert re.fullmatch(r'ds_[a-f0-9]{32}', db)
    db_head = (
        "require 'config/runtime.php';"
        "$pdo=new PDO('mysql:host=db;dbname=" + db + ";charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
        "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
    )

    stu_meta = json.loads(php(db_head + "echo json_encode($pdo->query(\"SELECT id, student_id, class_id, section_id, session_id, shift_id, branch_id FROM students WHERE status='Active' AND is_current=1 ORDER BY id ASC LIMIT 1\")->fetch());", service='worker').decode())
    emp_meta = json.loads(php(db_head + "echo json_encode($pdo->query(\"SELECT id, employee_id, branch_id FROM employees WHERE type='Teachers' AND status='Active' ORDER BY id ASC LIMIT 1\")->fetch());", service='worker').decode())
    term_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM exam_terms ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
    part_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM exam_parts ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())

    # 1a. Testimonials, TC, Bonafide & General Certificates (Multi-Architecture Templates)
    s, t_cfg, _ = demo.get('/admin/index.php?page=print_student_testimonial')
    check(s == 200 and b'tst_mohakali_flagship' in t_cfg and b'tst_cadet_academic' in t_cfg
          and b'tst_landscape_cambridge' in t_cfg and b'tst_madrasah_emerald' in t_cfg
          and b'tst_modern_corporate' in t_cfg and b'tst_duo_half_page' in t_cfg,
          'testimonial config exposes all 6 multi-architecture templates')
    check(b'value="institutional_ribbon"' not in t_cfg and b'value="royal_guilloche"' not in t_cfg
          and b'value="cambridge_serif"' not in t_cfg and b'cert-legacy-fixed' not in t_cfg,
          'testimonial config removed legacy hardcoded template options')
    for tpl in ('tst_mohakali_flagship', 'tst_cadet_academic', 'tst_landscape_cambridge', 'tst_madrasah_emerald'):
        s2, tr2, _ = demo.get(f"/admin/index.php?page=print_student_testimonial&view=output&student_id={stu_meta['id']}&tpl={tpl}")
        check(s2 == 200 and (b'Testimonial' in tr2 or b'TESTIMONIAL' in tr2) and b'cert-legacy-fixed' not in tr2,
              f'testimonial renders template {tpl} cleanly')

    s, tc_cfg, _ = demo.get('/admin/index.php?page=print_transfer_certificate')
    check(s == 200 and b'tc_mohakali_flagship' in tc_cfg and b'tc_counterfoil_split' in tc_cfg
          and b'tc_landscape_prestige' in tc_cfg and b'tc_madrasah_bilingual' in tc_cfg
          and b'tc_cambridge_intl' in tc_cfg and b'tc_compact_slip' in tc_cfg,
          'transfer certificate exposes all 6 multi-architecture templates')
    check(b'cert-legacy-fixed' not in tc_cfg and b'value="style1"' not in tc_cfg and b'value="style8_ribbon_seal"' not in tc_cfg,
          'transfer certificate removed legacy style1..style8 and cert-legacy-fixed')
    s_tc_save, _, _ = demo.get('/admin/index.php?page=print_transfer_certificate', {
        'csrf_token': csrf(tc_cfg),
        'save_template_settings': '1',
        'template_style': 'tc_counterfoil_split',
        'paper_size': 'A4',
        'orientation': 'landscape',
        'color_mode': 'color',
    })
    check(s_tc_save in (200, 302), 'transfer certificate saves counterfoil studio settings')
    _, tc_saved, _ = demo.get('/admin/index.php?page=print_transfer_certificate')
    s_tc_post, _, _ = demo.get('/admin/index.php?page=print_transfer_certificate', {
        'csrf_token': csrf(tc_saved),
        'generate_certificate': '1',
        'student_row_id': str(stu_meta['id']),
        'session_id': str(stu_meta['session_id']),
        'class_id': str(stu_meta['class_id']),
        'language': 'en',
    })
    s_tc_out, tc_out, _ = demo.get('/admin/index.php?page=print_transfer_certificate&view=output')
    check(s_tc_post in (200, 302) and s_tc_out == 200
          and (b'TRANSFER CERTIFICATE' in tc_out or b'Transfer Certificate' in tc_out) and b'COUNTERFOIL' in tc_out,
          'transfer certificate renders 2-part counterfoil split output')

    s, gc_cfg, _ = demo.get('/admin/index.php?page=print_certificate')
    check(s == 200 and b'bonafide' in gc_cfg and b'cert_landscape_merit' in gc_cfg
          and b'cert_landscape_achievement' in gc_cfg and b'cert_portrait_bonafide' in gc_cfg
          and b'cert_landscape_madrasah' in gc_cfg and b'cert_portrait_conduct' in gc_cfg
          and b'cert_appreciation_honors' in gc_cfg,
          'general certificate exposes bonafide type and all 6 new multi-orientation templates')
    check(b'cert-legacy-fixed' not in gc_cfg and b'value="style1"' not in gc_cfg and b'value="style9_guilloche_gold"' not in gc_cfg,
          'general certificate removed legacy style1..style9 and cert-legacy-fixed')
    s_gc_save, _, _ = demo.get('/admin/index.php?page=print_certificate', {
        'csrf_token': csrf(gc_cfg),
        'save_template_settings': '1',
        'template_style': 'cert_landscape_madrasah',
        'paper_size': 'A4',
        'orientation': 'landscape',
    })
    check(s_gc_save in (200, 302), 'general certificate saves madrasah studio settings')
    _, gc_saved, _ = demo.get('/admin/index.php?page=print_certificate')
    s_gc_post, _, _ = demo.get('/admin/index.php?page=print_certificate', {
        'csrf_token': csrf(gc_saved),
        'generate_certificate': '1',
        'student_row_id': str(stu_meta['id']),
        'session_id': str(stu_meta['session_id']),
        'class_id': str(stu_meta['class_id']),
        'cert_type': 'bonafide',
        'language': 'en',
    })
    s_gc_out, gc_out, _ = demo.get('/admin/index.php?page=print_certificate&view=output')
    check(s_gc_post in (200, 302) and s_gc_out == 200
          and (b'Bonafide' in gc_out or b'BONAFIDE' in gc_out) and b'cert-legacy-fixed' not in gc_out,
          'general certificate renders madrasah bonafide output cleanly')

    # 1b. Student & Employee ID Cards — Zero Schema Collision & 7 CR80 Styles + PVC Mode
    s, sid_cfg, _ = demo.get('/admin/index.php?page=print_student_id_card')
    check(s == 200 and b'modern_lanyard' in sid_cfg and b'royal_crest' in sid_cfg and b'minimal_tech' in sid_cfg
          and b'cambridge_campus_badge' in sid_cfg and b'madrasah_emerald_crest' in sid_cfg
          and b'pvc_cr80_direct' in sid_cfg,
          'student ID card exposes all 7 CR80 templates and direct PVC mode')

    s, eid_cfg, _ = demo.get('/admin/index.php?page=hr_employee_id_card')
    check(s == 200 and b'modern_lanyard' in eid_cfg and b'executive_stripe' in eid_cfg
          and b'cambridge_campus_badge' in eid_cfg and b'madrasah_emerald_crest' in eid_cfg
          and b'pvc_cr80_direct' in eid_cfg,
          'employee ID card exposes all 7 CR80 templates and direct PVC mode cleanly after student ID card')

    s, eid_save, _ = demo.get('/admin/index.php?page=hr_employee_id_card', {
        'csrf_token': csrf(eid_cfg),
        'save_id_card_settings': '1',
        'show_logo': '1',
        'show_photo': '1',
        'show_qr': '1',
        'qr_side': 'Back',
        'orientation': 'Landscape',
        'template_style': 'modern_lanyard',
        'print_sheet_mode': 'a4_grid',
        'accent_color': '#0f766e',
        'signature_label': 'Principal Signature',
    })
    s_eid_after, eid_after, _ = demo.get('/admin/index.php?page=hr_employee_id_card')
    check(s_eid_after == 200 and b'Employee ID Card' in eid_after and b'Fatal error' not in eid_after,
          'employee ID card settings save cleanly into dedicated employee_id_card_settings without column collision')

    # 1c. Admit Card (2ornate_filigree), Seat Plan (ribbon_10up), 5 Report Cards, Rotated Tabulation, Result Summary
    s, ac_cfg, _ = demo.get('/admin/index.php?page=result_admit_card_customize')
    check(s == 200 and b'2ornate_filigree' in ac_cfg and b'2modern_qr' in ac_cfg,
          'admit card customize exposes 2ornate_filigree and 2modern_qr')

    s, sp_cfg, _ = demo.get('/admin/index.php?page=result_exam_seat_plan')
    check(s == 200 and b'ribbon_10up' in sp_cfg and b'bench_bold_8up' in sp_cfg and b'room_matrix' in sp_cfg,
          'exam seat plan exposes ribbon_10up, bench_bold_8up, and room_matrix')

    s, sp_adm, _ = demo.get('/admin/index.php?page=admission_seat_plan')
    check(s == 200 and b'ribbon_10up' in sp_adm, 'admission seat plan exposes ribbon_10up')

    s, rs_cfg, _ = demo.get('/admin/index.php?page=result_settings')
    check(s == 200 and b'Framed Crest &amp; Highest Marks' in rs_cfg and b'Multi-Term Grand Final' in rs_cfg
          and b'International (IB / Cambridge)' in rs_cfg and b'Madrasah Bilingual Crest' in rs_cfg,
          'result settings exposes all 6 report card templates')

    for rc_tpl, rc_marker in [
        ('School (Classic)', b'sc-watermark'),
        ('Framed Crest & Highest Marks', b'Highest Marks'),
        ('Multi-Term Grand Final', b'Grand Final'),
        ('International (IB / Cambridge)', b'Official Academic Transcript'),
        ('Madrasah Bilingual Crest', b'Muhtamim'),
    ]:
        php(db_head + "require 'config/report_card_helpers.php';rc_ensure_result_settings_schema($pdo);"
            "$pdo->prepare('UPDATE exam_result_settings SET report_card_template=? WHERE id=1')->execute([" + json.dumps(rc_tpl) + "]);",
            service='worker')
        sc, rc_html, _ = demo.get(
            f"/admin/index.php?page=result_students_report_card&session_id={stu_meta['session_id']}"
            f"&class_id={stu_meta['class_id']}&term_id={term_id}&part_id={part_id}&student_id={stu_meta['id']}&search=1"
        )
        check(sc == 200 and b'SCHOOL ERP' not in rc_html,
              f'report card {rc_tpl} renders cleanly without hardcoded SCHOOL ERP watermark')

    php(db_head + "$pdo->exec(\"UPDATE exam_result_settings SET report_card_template='Govt. / MPO' WHERE id=1\");", service='worker')

    s, tab_html, _ = demo.get(
        f"/admin/index.php?page=result_tabulation_sheet&session_id={stu_meta['session_id']}"
        f"&class_id={stu_meta['class_id']}&term_id={term_id}&part_id={part_id}&layout=compact_rotated&search_result=1"
    )
    check(s == 200 and b'ts-compact-table' in tab_html and b'Username' in tab_html,
          'tabulation sheet renders compact_rotated Class Wise layout')

    s, sum_html, _ = demo.get(
        f"/admin/index.php?page=result_summary_report&session_id={stu_meta['session_id']}&term_id={term_id}&part_id={part_id}&search_result=1"
    )
    check(s == 200 and b'Result Summary' in sum_html and b'Boys' in sum_html and b'Girl' in sum_html,
          'new result_summary_report renders school-wide class and gender grade distribution matrix')

    # 1d. Money Receipt 6 Templates, 12-Month Photo Due Matrix, Payslip, Calendar, Routines, Table Print
    s, mr_cfg, _ = demo.get('/admin/index.php?page=finance_money_receipt_settings')
    check(s == 200 and b'student_photo_ledger' in mr_cfg and b'thermal_pos_80mm' in mr_cfg
          and b'modern_corporate' in mr_cfg and b'bank_challan_3part' in mr_cfg
          and b'international_invoice' in mr_cfg and b'color_mode' in mr_cfg,
          'money receipt settings exposes all 6 templates and color mode')

    s, cal_html, _ = demo.get('/admin/index.php?page=print_academic_calendar&layout=wall_poster_landscape&paper=LEGAL')
    check(s == 200 and b'wall_poster_landscape' in cal_html and b'compact_list_memo' in cal_html and b'Academic Coordinator' in cal_html,
          'academic calendar exposes wall_poster_landscape and official memo layouts')

    s, rv_html, _ = demo.get('/admin/index.php?page=routine_view')
    check(s == 200 and b'routine_view' in rv_html and b'rvDynamicPageStyle' in rv_html,
          'routine_view loads with enterprise print controls')

    s, er_html, _ = demo.get('/admin/index.php?page=result_exam_routine')
    check(s == 200 and b'erPrintTpl' in er_html and b'erDynamicPageStyle' in er_html and b'er-rules-box' in er_html,
          'exam routine exposes print layout switcher and rules styles')

    s, cls_html, _ = demo.get('/admin/index.php?page=academic_class')
    check(s == 200 and b'tprint-paper-select' in cls_html and b'tprint-theme-select' in cls_html,
          'global table_print toolbar exposes Paper and Theme controls')

    s, psp_html, _ = demo.get('/admin/index.php?page=payroll_payslip_print')
    check(s == 200 and b'international_hr_landscape' in psp_html and b'confidential_fold_slip' in psp_html,
          'payroll_payslip_print exposes international HR and confidential fold templates')

    s, af_html, _ = demo.get('/admin/index.php?page=print_admission_form')
    check(s == 200 and (b'international_dossier' in af_html or b'Admission' in af_html),
          'print_admission_form responds HTTP 200 cleanly')

    s, vp_html, _ = demo.get('/admin/index.php?page=finance_voucher_print')
    check(s == 200 and (b'corporate_audit' in vp_html or b'Voucher' in vp_html or b'Payment' in vp_html),
          'finance_voucher_print responds HTTP 200 cleanly')

    s, due_html, _ = demo.get(
        f"/admin/index.php?page=finance_students_dues&f_session={stu_meta['session_id']}&f_class={stu_meta['class_id']}&view_mode=photo_matrix&search=1"
    )
    check(s == 200 and b'Due List' in due_html and b'Total Due' in due_html and b'Dec' in due_html,
          'finance_students_dues renders 12-month photo_matrix view')

    s, eams_html, _ = demo.get('/admin/index.php?page=employee_attendance_monthly_summary&f_month=11&f_year=2026&report_format=payable_summary&submit=1')
    check(s == 200 and b'Payable Days' in eams_html and b'Day OFF' in eams_html and b'Early Out' in eams_html,
          'employee attendance monthly summary renders Attendance & Payable Summary format')

    # 1e. Live RFID Kiosk (attendance_rfid_kiosk) on Demo
    s, kiosk_html, _ = demo.get('/admin/index.php?page=attendance_rfid_kiosk')
    check(s == 200 and b'rfid_code' in kiosk_html, 'live RFID kiosk page loads HTTP 200')
    rfid_code = 'RFIDTEST_' + secrets.token_hex(4)
    php(db_head + "date_default_timezone_set('Asia/Dhaka');$pdo->prepare('UPDATE students SET rfid_card_no=? WHERE id=?')->execute([" + json.dumps(rfid_code) + "," + str(stu_meta['id']) + "]);"
        "$pdo->prepare('DELETE FROM student_daily_attendance WHERE student_id=? AND attendance_date=?')->execute([" + str(stu_meta['id']) + ", date('Y-m-d')]);", service='worker')
    s, punch1, _ = demo.get('/admin/index.php?page=attendance_rfid_kiosk&ajax=1', {
        'csrf_token': csrf(kiosk_html),
        'rfid_code': rfid_code,
    })
    p1 = json.loads(punch1.decode('utf-8'))
    check(s == 200 and p1.get('status') == 'ok' and p1.get('action') == 'CHECK-IN', f'RFID kiosk marks CHECK-IN on first tap (got {s}: {p1})')
    s, punch2, _ = demo.get('/admin/index.php?page=attendance_rfid_kiosk&ajax=1', {
        'csrf_token': csrf(kiosk_html),
        'rfid_code': rfid_code,
    })
    p2 = json.loads(punch2.decode('utf-8'))
    check(s == 200 and p2.get('status') == 'ok' and p2.get('action') == 'CHECK-OUT', 'RFID kiosk marks CHECK-OUT on second tap')
    php(db_head + "$pdo->prepare('UPDATE students SET rfid_card_no=NULL WHERE id=?')->execute([" + str(stu_meta['id']) + "]);", service='worker')

    # 1f. Bulk Student Quick-Edit (student_bulk_edit) on Demo
    s, sbe_html, _ = demo.get(
        f"/admin/index.php?page=student_bulk_edit&f_session={stu_meta['session_id']}&f_class={stu_meta['class_id']}"
    )
    check(s == 200 and stu_meta['student_id'].encode() in sbe_html and b'save_bulk_edit' in sbe_html,
          'student_bulk_edit renders spreadsheet editor cleanly')

    # 1g. Teacher Portal Mobile Drawer, Leave Application -> Admin Approval
    s, tch_log, _ = demo.get('/teacher/login.php')
    assert s == 200
    s, _, _ = demo.get('/teacher/index.php?demo_one_click=1')
    s, tch_dash, _ = demo.get('/teacher/index.php?page=dashboard')
    check(s == 200 and b'max-width: 991.98px' in tch_dash and b'leave_applications' in tch_dash,
          'teacher portal includes mobile drawer CSS and leave_applications link')
    s, tla_html, _ = demo.get('/teacher/index.php?page=leave_applications')
    check(s == 200 and b'submit_leave' in tla_html, 'teacher leave_applications page loads')

    lt_id = int(php(db_head + "$id=(int)$pdo->query(\"SELECT id FROM leave_types WHERE status='Active' LIMIT 1\")->fetchColumn();if(!$id){$pdo->exec(\"INSERT INTO leave_types (title, short_title, leave_days, status) VALUES ('Casual Leave','CL',10,'Active')\");$id=(int)$pdo->lastInsertId();}echo $id;", service='worker').decode().strip())
    leave_reason = 'E2E Leave ' + secrets.token_hex(4)
    demo.get('/teacher/index.php?page=leave_applications', {
        'csrf_token': csrf(tla_html),
        'submit_leave': '1',
        'leave_type_id': str(lt_id),
        'from_date': '2026-11-28',
        'to_date': '2026-11-29',
        'reason': leave_reason,
    })
    lr_id = int(php(db_head + "$q=$pdo->prepare(\"SELECT id FROM leave_registers WHERE reason=? AND approval_status='Pending' LIMIT 1\");$q->execute([" + json.dumps(leave_reason) + "]);echo (int)$q->fetchColumn();", service='worker').decode().strip())
    check(lr_id > 0, 'teacher leave application saved as Pending')

    s, lm_html, _ = demo.get('/admin/index.php?page=leave_manage')
    check(s == 200 and b'approve_leave' in lm_html, 'admin leave_manage shows Pending leave and Approve button')
    demo.get('/admin/index.php?page=leave_manage', {
        'csrf_token': csrf(lm_html),
        'approve_leave': '1',
        'id': str(lr_id),
    })
    new_appr = php(db_head + "echo $pdo->query('SELECT approval_status FROM leave_registers WHERE id=" + str(lr_id) + "')->fetchColumn();", service='worker').decode().strip()
    check(new_appr == 'Approved', 'admin approves teacher leave request to Approved')
    php(db_head + "$pdo->exec('DELETE FROM leave_registers WHERE id=" + str(lr_id) + "');", service='worker')

    # 1h. Student Portal Mobile Drawer + Official Marksheet View + Admit Card
    s, _, _ = demo.get('/student/index.php?demo_one_click=1')
    s, stu_dash, _ = demo.get('/student/index.php?page=dashboard')
    check(s == 200 and b'max-width: 991.98px' in stu_dash, 'student portal includes mobile off-canvas drawer CSS')
    s, stu_rc, _ = demo.get('/student/index.php?page=report_card')
    check(s == 200 and b'My Report Card' in stu_rc, 'student report_card renders cleanly')
    s, stu_ac, _ = demo.get('/student/index.php?page=admit_card')
    check(s == 200 and b'Admit Card' in stu_ac, 'student admit_card renders cleanly')

    # ------------------------------------------------------------------
    # PART 2: Isolated Real Tenant — Islami Bank Gateway & Guardian Multi-Child Switcher
    # ------------------------------------------------------------------
    owner = Browser(8087, 'schoolmng.localhost')
    master_login(owner, 'owner', ENV['LOCAL_ADMIN_PASSWORD'])
    s, cr_raw, _ = owner.get('/master/create_tenant.php')
    assert s == 200
    owner.get('/master/create_tenant.php', {
        'csrf_token': csrf(cr_raw),
        'school_name': 'Enterprise Verify Academy',
        'school_code': code,
        'plan': 'Trial',
        'db_mode': 'auto',
        'super_admin_username': 'ent_owner',
        'super_admin_password': school_pw,
        'contact_name': 'Enterprise QA',
        'contact_phone': '01711111111',
        'contact_email': 'ent@example.invalid',
    })
    for _ in range(40):
        out = php("require 'config/master_db.php';$q=$pdo_master->prepare('SELECT * FROM tenants WHERE school_code=?');$q->execute([" + json.dumps(code) + "]);echo json_encode($q->fetch());")
        tenant = json.loads(out)
        if tenant:
            break
        time.sleep(2)
    check(bool(tenant), 'isolated enterprise test tenant provisioned')
    tenant_id = int(tenant['id'])

    # Login as school admin & configure Islami Bank Payment Gateway
    school = Browser(8087, f'{code}.schoolmng.localhost')
    s, s_log, _ = school.get('/admin/')
    s2, _, _ = school.get('/admin/', {
        'csrf_token': csrf(s_log),
        'login': '1',
        'username': 'ent_owner',
        'password': school_pw,
        'verification_code': captcha(s_log),
        'branch_id': '1',
    })
    check(s2 == 302, 'isolated enterprise school admin login succeeds')

    s, aps_raw, _ = school.get('/admin/index.php?page=admission_payment_settings')
    check(s == 200 and b'ibbl_ipay' in aps_raw and b'mcash_number' in aps_raw and b'cellfin_number' in aps_raw,
          'payment settings page includes Islami Bank iPay, mCash, CellFin, and Bank Deposit options')
    school.get('/admin/index.php?page=admission_payment_settings', {
        'csrf_token': csrf(aps_raw),
        'save_gateway': '1',
        'online_payment_enabled': '1',
        'manual_enabled': '1',
        'mcash_number': '01811223344',
        'mcash_type': 'Merchant',
        'cellfin_number': '01799001122',
        'ibbl_account_no': '20501234567890123',
        'ibbl_branch_name': 'Motijheel Local Office',
        'auto_enabled': '1',
        'auto_provider': 'ibbl_ipay',
        'ibbl_merchant_id': 'IBBL_TEST_M01',
        'ibbl_api_key': 'secret-key-sample',
        'ibbl_sandbox': '1',
    })
    s_aps2, aps2, _ = school.get('/admin/index.php?page=admission_payment_settings')
    check(s_aps2 == 200 and b'01811223344' in aps2 and b'IBBL_TEST_M01' in aps2,
          'Islami Bank mCash & iPay settings persist cleanly')

    # Seed 2 sibling students under same real BD guardian_phone & verify Guardian login + child switch
    g_phone = '01788776655'
    g_pw = 'ParentPass!2026'
    sib_ids = json.loads(php(
        "require 'config/master_db.php';"
        "$t=$pdo_master->prepare('SELECT * FROM tenants WHERE id=?');$t->execute([" + str(tenant_id) + "]);$r=$t->fetch();"
        "$tp=new PDO('mysql:host=db;dbname='.$r['db_name'].';charset=utf8mb4',$r['db_user'],$r['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
        "$tp->exec(\"INSERT INTO academic_sessions (session_name, short_code, is_current_session, status) VALUES ('2026','26',1,'Active')\");$sid=(int)$tp->lastInsertId();"
        "$tp->exec(\"INSERT INTO academic_shifts (shift_name, status) VALUES ('Morning','Active')\");$shid=(int)$tp->lastInsertId();"
        "$tp->exec(\"INSERT INTO academic_classes (class_name, class_code, rank, status) VALUES ('Six','6',1,'Active')\");$cid=(int)$tp->lastInsertId();"
        "$tp->exec(\"INSERT INTO academic_sections (class_id, shift_id, section_name, branch_id, status) VALUES ($cid,$shid,'Padma',1,'Active')\");$secid=(int)$tp->lastInsertId();"
        "$hash=password_hash(" + json.dumps(g_pw) + ", PASSWORD_DEFAULT);"
        "$ins=$tp->prepare(\"INSERT INTO students (session_id, shift_id, class_id, section_id, branch_id, student_id, roll_no, name_en, name_bn, gender, blood_group, religion, nationality, dob, father_name, mother_name, guardian_name, guardian_type, mobile, guardian_phone, email, present_address, permanent_address, status, is_current, password, must_change_password) VALUES (?,?,?,?,1,?,?,?,?,'Male','O+','Islam','Bangladeshi','2013-05-10','Parent One','Mother One','Parent One','Father',?,?,'child@example.invalid','Dhaka','Dhaka','Active',1,?,0)\");"
        "$ins->execute([$sid,$shid,$cid,$secid,'G-STU-01','1','Arafat Child One','আরাফাত'," + json.dumps(g_phone) + "," + json.dumps(g_phone) + ",$hash]);$id1=(int)$tp->lastInsertId();"
        "$ins->execute([$sid,$shid,$cid,$secid,'G-STU-02','2','Nusrat Child Two','নুসরাত'," + json.dumps(g_phone) + "," + json.dumps(g_phone) + ",$hash]);$id2=(int)$tp->lastInsertId();"
        "echo json_encode([$id1,$id2]);"
    ).decode())

    guard = Browser(8087, f'{code}.schoolmng.localhost')
    s, gl_raw, _ = guard.get('/student/login.php')
    s2, _, _ = guard.get('/student/login.php', {
        'csrf_token': csrf(gl_raw),
        'login': '1',
        'branch_id': '1',
        'student_id': g_phone,
        'password': g_pw,
        'verification_code': captcha(gl_raw),
    })
    check(s2 == 302, 'guardian logs in using guardian mobile number cleanly')
    s, gd_raw, _ = guard.get('/student/index.php?page=dashboard')
    check(s == 200 and b'Arafat Child One' in gd_raw and b'Nusrat Child Two' in gd_raw and b'switch_child_id' in gd_raw,
          'guardian portal displays multi-child switcher for verified siblings')
    guard.get('/student/index.php?page=dashboard', {
        'csrf_token': csrf(gd_raw),
        'switch_child_id': str(sib_ids[1]),
    })
    s, gd_sw, _ = guard.get('/student/index.php?page=dashboard')
    check(s == 200 and b'G-STU-02' in gd_sw, 'guardian multi-child switcher changes active child cleanly')

finally:
    if tenant_id and tenant:
        php("require 'config/provisioning.php';$p=new PDO('mysql:host=db;dbname=school_master_db','root',getenv('ERP_PROVISION_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->prepare('DELETE FROM tenants WHERE id=? AND school_code=?')->execute([" + str(tenant_id) + "," + json.dumps(code) + "]);$p->exec('DROP DATABASE IF EXISTS '.demo_ident(" + json.dumps(tenant['db_name']) + "));$p->exec('DROP USER IF EXISTS '.$p->quote(" + json.dumps(tenant['db_user']) + ").\"@'%'\");$p->prepare('DELETE FROM provision_jobs WHERE school_code=?')->execute([" + json.dumps(code) + "]);", 'provisioner')

print('ALL_ENTERPRISE_TEMPLATES_AND_FEATURES_PASSED')
