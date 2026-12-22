"""E2E and unit regression tests for:
1. Dynamic selectable result columns (Report Card, Result Settings, Exam Parts, Blank Sheet, Tabulation Sheet).
2. Unified stacked Powered by TechTeam + techteamlead.com footer sizing & bottom pinning.
3. Generous signature spacing across printable templates.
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
    r = subprocess.run(DC + ['exec', '-T', service, 'php'], input=(guard + code).encode(), capture_output=True, cwd=ROOT, timeout=120)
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
# 1) Unit checks for shared branding, blank sheets, agency credit & signatures
# ------------------------------------------------------------------
pow_html = php(
    "require 'config/branding_policy.php';"
    "echo 'FULL:' . erp_render_powered_by_block(['surface'=>'report_card','size'=>'full']);"
    "echo '|HALF:' . erp_render_powered_by_block(['surface'=>'money_receipt','size'=>'half']);"
    "echo '|SPLIT:' . erp_render_powered_by_block(['surface'=>'money_receipt','size'=>'split']);"
    "echo '|POS:' . erp_render_powered_by_block(['surface'=>'seat_plan','size'=>'pos']);"
    "echo '|MICRO:' . erp_render_powered_by_block(['surface'=>'id_card','size'=>'micro']);"
    "$GLOBALS['tenant']=['branding_policy_json'=>json_encode(['report_card'=>'force_off'])];"
    "echo '|OFF:' . erp_render_powered_by_block(['surface'=>'report_card','size'=>'full']) . '|END';"
)
check(b'erp-pow-sz-full' in pow_html and b'height:13px' in pow_html, 'erp_render_powered_by_block full size uses 13px SVG')
check(b'erp-pow-sz-half' in pow_html and b'height:9.5px' in pow_html, 'erp_render_powered_by_block half size uses 9.5px SVG')
check(b'erp-pow-sz-split' in pow_html and b'height:8.5px' in pow_html, 'erp_render_powered_by_block split size uses 8.5px SVG')
check(b'erp_render_powered_by_block' not in pow_html and b'erp-pow-sz-pos' in pow_html and b'height:7.5px' in pow_html, 'erp_render_powered_by_block pos size uses 7.5px SVG')
check(b'erp-pow-sz-micro' in pow_html and b'height:6px' in pow_html, 'erp_render_powered_by_block micro size uses 6px SVG')
check(b'erp-pow-url' in pow_html and b'techteamlead.com' in pow_html, 'erp_render_powered_by_block stacks techteamlead.com below logo')
check(b'|OFF:|END' in pow_html, 'erp_render_powered_by_block honors force_off white-label policy')

mr_foot = php(
    "require 'config/branding_policy.php';"
    "require 'config/money_receipt_render.php';"
    "echo mr_powered_footer_html('../', true, 'split');"
)
check(b'erp-pow-sz-split' in mr_foot and b'erp-pow-url' in mr_foot and b'techteamlead.com' in mr_foot,
      'mr_powered_footer_html emits split-sized stacked techteamlead.com block')

ebs_css_out = php("require 'config/exam_blank_sheet_helper.php'; echo ebs_css('A4', 'portrait');")
check(b'--ebs-page-h' not in ebs_css_out and b'min-height: 0 !important' in ebs_css_out and b'margin-top: 54px' in ebs_css_out,
      'ebs_css keeps CI print flow invariant and increases signature margin-top to 54px')

ag_out = php("require 'config/agency_credit.php'; echo erp_render_agency_footer_credit('dark', '');")
check(b'ttl-credit-popover' in ag_out and b'TechTeamLead' in ag_out and b'techteamlead.com' in ag_out
      and b'techteam-logo-horizontal.svg' in ag_out and b'Developed by' in ag_out
      and b'ttl-credit-under-url' in ag_out and b'ttl-print-footer' in ag_out,
      'agency_credit stacks URL below trigger, preserves hover popover invariants, and emits fixed print footer')

dt_out = php(
    "require 'config/document_templates.php';"
    "echo dt_print_content_min_height_mm('A4','portrait','normal') . '|';"
    "echo dt_render_signature_bar(['Teacher','Principal'], '#1e3a8a', null, false) . '|';"
    "echo dt_render_signature_bar(['Teacher','Principal'], '#1e3a8a', null, true);"
)
check(b'278.5|' in dt_out and b'height:48px;' in dt_out and b'height:36px;' in dt_out and b'break-inside:avoid' in dt_out,
      'document_templates computes safe print height and generous signature spacer bars')

# ------------------------------------------------------------------
# 2) E2E checks on demo sandbox
# ------------------------------------------------------------------
demo = Browser(8088, 'demo.schoolmng.localhost')
s0, raw0, _ = demo.get('/admin/')
check(s0 == 200 and b'PUBLIC DEMO' in raw0, 'demo admin session active')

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
    "$pdo=new PDO('mysql:host=db;dbname=" + db + ";charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
    "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
)

stu_meta = json.loads(php(
    db_head + "echo json_encode($pdo->query(\"SELECT id, session_id, class_id, shift_id, section_id FROM students WHERE status='Active' ORDER BY id ASC LIMIT 1\")->fetch(PDO::FETCH_ASSOC));",
    service='worker',
).decode())
term_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM exam_terms WHERE status='Active' ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode())
sub_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT subject_id FROM exam_assign_subjects WHERE class_id={int(stu_meta['class_id'])} AND term_id={term_id} AND status='Active' LIMIT 1\")->fetchColumn();", service='worker').decode())

# Quick add standard exam parts (Formative, Oral, Monthly, Written)
s, ep_raw, _ = demo.get('/admin/index.php?page=result_exam_parts')
check(s == 200 and b'quick_add_parts' in ep_raw, 'exam parts exposes quick add standard parts form')
s_post, _, _ = demo.get('/admin/index.php?page=result_exam_parts', {
    'csrf_token': csrf(ep_raw),
    'quick_add_parts': '1',
    'preset_parts[]': ['Formative', 'Written', 'Oral', 'Monthly'],
})
check(s_post in (200, 302, 303), 'quick add standard parts POST succeeds')

# Result settings: save Custom Column Breakdown + Formative/Written/Oral/Monthly/Total (no MCQ)
s, rs_raw, _ = demo.get('/admin/index.php?page=result_settings')
check(s == 200 and b'Custom Column Breakdown' in rs_raw and b'report_card_columns[]' in rs_raw,
      'result settings exposes Custom Column Breakdown template and column checkboxes')

rs_post, _, _ = demo.get('/admin/index.php?page=result_settings', {
    'csrf_token': csrf(rs_raw),
    'save_result_settings': '1',
    'rc_cols_present': '1',
    'aggregate_result_type': 'Terms Wise Percentage',
    'report_card_template': 'Custom Column Breakdown',
    'report_card_columns[]': ['formative', 'written', 'oral', 'monthly', 'total'],
    'show_medium_name': '1',
    'show_student_roll_no': '1',
    'show_final_grade_letter_point': '1',
    'show_subject_grade_letter': '1',
    'show_subject_grade_point': '1',
    'show_result_remarks': '1',
    'show_working_days_attend_absent': '1',
    'show_absent_count': '1',
    'show_part_marks_calculation': '1',
    'show_powered_by': '1',
    'left_signature': 'Signature of Teacher',
    'middle_signature': 'Signature of Coordinator',
    'right_signature': 'Signature of Headmaster',
    'body_font_size': '12',
    'body_font_style': 'Normal',
    'body_font_color': '#333333',
    'institute_name_color': '#000080',
    'table_header_color': '#333333',
    'fail_letter_grade_color': '#ff0000',
    'gpa_color': '#00B1E1',
    'remarks_progress_color': '#00B1E1',
    'table_footer_color': '#00B1E1',
    'fail_part_marks_color': '#ff0000',
})
check(rs_post in (200, 302, 303), 'saving Custom Column Breakdown settings succeeds')

saved_cols = json.loads(php(db_head + "echo $pdo->query('SELECT report_card_columns_json FROM exam_result_settings WHERE id=1')->fetchColumn();", service='worker').decode())
check(saved_cols == ['formative', 'written', 'oral', 'monthly', 'total'], 'report_card_columns_json persists exact client columns without mcq')

# Report Card: hides Oral when Oral is NOT set in Assign Exam, and shows Oral once assigned
s, rc_custom, _ = demo.get(
    f"/admin/index.php?page=result_students_report_card&session_id={stu_meta['session_id']}"
    f"&class_id={stu_meta['class_id']}&term_id={term_id}&student_id={stu_meta['id']}&search_result=1"
)
rc_table_m = re.search(rb'<table class="cc-marks".*?</table>', rc_custom, re.S)
check(s == 200 and rc_table_m is not None, 'Custom Column Breakdown report card renders cc-marks table')
rc_tbl_no_oral = rc_table_m.group(0)
check(b'Oral' not in rc_tbl_no_oral and b'Written' in rc_tbl_no_oral,
      'Custom Column Breakdown hides Oral when Oral is not set in Assign Exam')

# Assign Oral (10 marks) so conditional Oral visibility renders Oral across Report Card, Tabulation & Blank Sheet
php(
    db_head
    + f"$oralPid=(int)$pdo->query(\"SELECT id FROM exam_parts WHERE session_id={int(stu_meta['session_id'])} AND LOWER(part_name)='oral' LIMIT 1\")->fetchColumn();"
    + f"if($oralPid>0){{$pdo->exec(\"INSERT INTO exam_assign_subjects (session_id,class_id,term_id,part_id,subject_id,full_mark_subject,mark_for_term_percent,full_mark_exam,pass_mark_exam,pass_individual,fail_on_absent,status) VALUES ({int(stu_meta['session_id'])},{int(stu_meta['class_id'])},{term_id},$oralPid,{sub_id},100,100,10,0,0,0,'Active') ON DUPLICATE KEY UPDATE full_mark_exam=10,status='Active'\");}}",
    service='worker',
)

s, rc_custom, _ = demo.get(
    f"/admin/index.php?page=result_students_report_card&session_id={stu_meta['session_id']}"
    f"&class_id={stu_meta['class_id']}&term_id={term_id}&student_id={stu_meta['id']}&search_result=1"
)
rc_table_m = re.search(rb'<table class="cc-marks".*?</table>', rc_custom, re.S)
rc_tbl = rc_table_m.group(0)
check(b'Formative' in rc_tbl and b'Written' in rc_tbl and b'Oral' in rc_tbl and b'Monthly' in rc_tbl and b'Total' in rc_tbl and b'>MCQ<' not in rc_tbl,
      'Custom Column Breakdown table renders exact checked columns (including assigned Oral) without MCQ')
check(b'erp-pow-wrap' in rc_custom and b'techteamlead.com' in rc_custom,
      'Custom Column Breakdown report card renders bottom-pinned stacked TechTeam footer')

# Tabulation Sheet: layout=custom_columns
s, tab_custom, _ = demo.get(
    f"/admin/index.php?page=result_tabulation_sheet&session_id={stu_meta['session_id']}"
    f"&class_id={stu_meta['class_id']}&term_id={term_id}&layout=custom_columns"
    f"&ts_cols[]=formative&ts_cols[]=written&ts_cols[]=oral&ts_cols[]=monthly&ts_cols[]=subj_total&ts_cols[]=overall_total&search_result=1"
)
check(s == 200 and b'Formative' in tab_custom and b'Written' in tab_custom and b'Oral' in tab_custom and b'Monthly' in tab_custom
      and b'erp-pow-wrap' in tab_custom and b'techteamlead.com' in tab_custom,
      'Tabulation sheet custom_columns layout renders selected columns and TechTeam print footer')

# Marks Entry Blank Sheet: formative_oral_monthly + custom_columns
s, mb_page, _ = demo.get('/admin/index.php?page=result_marks_entry_blank_sheet')
check(s == 200 and b'formative_oral_monthly' in mb_page and b'custom_columns' in mb_page and b'mb_cols[]' in mb_page,
      'Marks Entry Blank Sheet exposes formative_oral_monthly and custom_columns checkboxes')

s, mb_out, _ = demo.get('/admin/index.php?page=result_marks_entry_blank_sheet', {
    'csrf_token': csrf(mb_page),
    'generate_blank_sheet': '1',
    'session_id': str(stu_meta['session_id']),
    'class_id': str(stu_meta['class_id']),
    'shift_id': str(stu_meta['shift_id']),
    'section_id': str(stu_meta['section_id']),
    'term_id': str(term_id),
    'subject_id': str(sub_id),
    'template': 'formative_oral_monthly',
})
if s in (302, 303):
    s, mb_out, _ = demo.get('/admin/index.php?page=result_marks_entry_blank_sheet&view=output')
check(s == 200 and b'Formative' in mb_out and b'Written' in mb_out and b'Oral' in mb_out and b'Monthly' in mb_out
      and b'MCQ' not in mb_out.split(b'<table', 1)[-1].split(b'</table>', 1)[0]
      and b'erp-pow-wrap' in mb_out and b'techteamlead.com' in mb_out,
      'Marks Entry Blank Sheet formative_oral_monthly renders exact client columns and stacked footer')

# Certificate suite: no duplicate TechTeam</span> and includes stacked URL
for pg in ['print_transfer_certificate', 'print_student_testimonial', 'print_certificate']:
    sc, html, _ = demo.get(f'/admin/index.php?page={pg}')
    check(sc == 200 and b'TechTeam</span>' not in html and b'cert-legacy-fixed' not in html,
          f'{pg} loads cleanly without duplicate TechTeam text or legacy class')

php(db_head + "$pdo->exec(\"UPDATE exam_result_settings SET report_card_template='Govt. / MPO' WHERE id=1\");", service='worker')

print('ALL_DYNAMIC_COLUMNS_AND_PRINT_BRANDING_PASSED')
