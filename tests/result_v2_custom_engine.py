"""E2E and unit regression suite for Result Module v2 (Unified Custom-Configurable Engine).
Covers:
1. All 6 Result v2 pages load cleanly without PHP fatals/warnings.
2. Annual Exam 2026 Junior preset (5+5+40=50): auto-pull 50% from Monthly, Unified Marks Entry, GPA + Arabic->English->Math->Bangla tie-breaker.
3. Annual Exam 2026 Primary preset (Core 100 [10+10+80] / Minor 50 [5+5+40]), Arabic Separate Result (নুরানি/নাজেরা/হিফজ), English->Math->Bangla tie-breaker.
4. Custom school component (Physical Activity) created in Setup, used in Unified Marks Entry without Eligibility/Attendance gate, inline Absent checkbox, Result Theme Studio -> Report Card / Tabulation / Public academic_result.php.
5. Teacher Portal scoped access to result_v2_marks_entry.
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
# 1) Start demo sandbox and inspect DB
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

# ------------------------------------------------------------------
# 2) All 6 Result v2 hub pages load HTTP 200 without errors + streamlined sidebar
# ------------------------------------------------------------------
s_dash, r_dash, _ = demo.get('/admin/index.php?page=result_v2_dashboard')
check(s_dash == 200 and b'Result Studio' in r_dash and b'result_v2_setup' in r_dash, 'result_v2_dashboard renders cleanly')
check(b'resultModuleSubmenu' in r_dash and b'Unified Marks Entry' in r_dash and b'Result Theme &amp; Settings' in r_dash,
      'sidebar shows streamlined 6 Result v2 hub links')

for pg in ['result_v2_setup', 'result_v2_marks_entry', 'result_v2_operations', 'result_v2_reports', 'result_v2_theme']:
    sp, rp, _ = demo.get(f'/admin/index.php?page={pg}')
    check(sp == 200 and b'Fatal error' not in rp and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in rp, f'{pg} loads cleanly')

# ------------------------------------------------------------------
# 3) Setup isolated test fixtures inside demo DB for Junior (50) & Primary (100/50 + Arabic Separate)
# ------------------------------------------------------------------
setup_json = php(
    db_head + r"""
    require_once 'config/result_v2_engine.php';
    rv2_ensure_schema($pdo);
    $sid = (int) $pdo->query("SELECT id FROM academic_sessions WHERE is_current_session=1 LIMIT 1")->fetchColumn();
    rv2_seed_defaults($pdo, $sid);
    rv2_seed_bd_grades($pdo, $sid);

    $branch_id = (int) $pdo->query("SELECT id FROM branches WHERE status='Active' ORDER BY id ASC LIMIT 1")->fetchColumn();
    $shift_id  = (int) $pdo->query("SELECT id FROM academic_shifts WHERE status='Active' ORDER BY id ASC LIMIT 1")->fetchColumn();

    // Create two test classes: Play V2 (Junior 50) & Class One V2 (Primary 100/50)
    $pdo->prepare("INSERT INTO academic_classes (class_name, rank, status) VALUES ('Play V2', 91, 'Active')")->execute();
    $c_jr = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO academic_classes (class_name, rank, status) VALUES ('Class One V2', 92, 'Active')")->execute();
    $c_pr = (int) $pdo->lastInsertId();

    $pdo->prepare("INSERT INTO academic_sections (section_name, class_id, shift_id, branch_id, status) VALUES ('A', ?, ?, ?, 'Active')")->execute([$c_jr, $shift_id, $branch_id]);
    $sec_jr = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO academic_sections (section_name, class_id, shift_id, branch_id, status) VALUES ('A', ?, ?, ?, 'Active')")->execute([$c_pr, $shift_id, $branch_id]);
    $sec_pr = (int) $pdo->lastInsertId();

    // Subjects for Play V2 (Bangla, English, Math, Arabic)
    $sub_jr = [];
    foreach ([['Bangla', 'main'], ['English', 'main'], ['Mathematics', 'main'], ['Arabic', 'main']] as $idx => $sinfo) {
        $pdo->prepare("INSERT INTO academic_subjects (class_id, subject_name, full_marks, sort_order, result_block, status) VALUES (?, ?, 50, ?, ?, 'Active')")
            ->execute([$c_jr, $sinfo[0], $idx + 1, $sinfo[1]]);
        $sub_jr[$sinfo[0]] = (int) $pdo->lastInsertId();
    }

    // Subjects for Class One V2 (Bangla, English, Math, Science, Arabic with result_block='arabic')
    $sub_pr = [];
    foreach ([['Bangla', 100, 'main'], ['English', 100, 'main'], ['Mathematics', 100, 'main'], ['Science', 50, 'main'], ['Arabic', 100, 'arabic']] as $idx => $sinfo) {
        $pdo->prepare("INSERT INTO academic_subjects (class_id, subject_name, full_marks, sort_order, result_block, status) VALUES (?, ?, ?, ?, ?, 'Active')")
            ->execute([$c_pr, $sinfo[0], $sinfo[1], $idx + 1, $sinfo[2]]);
        $sub_pr[$sinfo[0]] = (int) $pdo->lastInsertId();
    }

    // Students for Play V2 (3 students to test tie-breakers: Arabic > English > Math > Bangla)
    $stu_jr = [];
    foreach ([['V2J01', '1', 'Jr Alpha'], ['V2J02', '2', 'Jr Beta'], ['V2J03', '3', 'Jr Absent']] as $st) {
        $pdo->prepare("INSERT INTO students (student_id, roll_no, name_en, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, session_id, class_id, shift_id, section_id, branch_id, status, is_current) VALUES (?, ?, ?, 'Male', 'O+', 'Islam', 'Dhaka', 'Dhaka', 'Father', 'Mother', 'Father', '01711000001', ?, ?, ?, ?, ?, 'Active', 1)")
            ->execute([$st[0], $st[1], $st[2], $sid, $c_jr, $shift_id, $sec_jr, $branch_id]);
        $stu_jr[$st[0]] = (int) $pdo->lastInsertId();
    }

    // Students for Class One V2 (2 Nurani students + 1 Nazera student)
    $stu_pr = [];
    foreach ([['V2P01', '1', 'Pr Nurani A', 'নুরানি', 'N1'], ['V2P02', '2', 'Pr Nurani B', 'নুরানি', 'N1'], ['V2P03', '3', 'Pr Nazera', 'নাজেরা', 'Z1']] as $st) {
        $pdo->prepare("INSERT INTO students (student_id, roll_no, name_en, gender, blood_group, religion, present_address, permanent_address, father_name, mother_name, guardian_name, guardian_phone, session_id, class_id, shift_id, section_id, branch_id, arabic_department, arabic_class, status, is_current) VALUES (?, ?, ?, 'Male', 'O+', 'Islam', 'Dhaka', 'Dhaka', 'Father', 'Mother', 'Father', '01711000002', ?, ?, ?, ?, ?, ?, ?, 'Active', 1)")
            ->execute([$st[0], $st[1], $st[2], $sid, $c_pr, $shift_id, $sec_pr, $branch_id, $st[3], $st[4]]);
        $stu_pr[$st[0]] = (int) $pdo->lastInsertId();
    }

    // Create Terms: Monthly Test V2 & Annual Exam 2026 V2
    $pdo->prepare("INSERT INTO exam_terms (session_id, term_name, rank, is_final_term, website_result_publish, status) VALUES (?, 'Monthly Test V2', 91, 0, 1, 'Active')")->execute([$sid]);
    $t_monthly = (int) $pdo->lastInsertId();
    $pdo->prepare("INSERT INTO exam_terms (session_id, term_name, rank, is_final_term, website_result_publish, status) VALUES (?, 'Annual Exam 2026 V2', 92, 1, 1, 'Active')")->execute([$sid]);
    $t_annual = (int) $pdo->lastInsertId();

    echo json_encode([
        'sid' => $sid, 'branch_id' => $branch_id, 'shift_id' => $shift_id,
        'c_jr' => $c_jr, 'sec_jr' => $sec_jr, 'sub_jr' => $sub_jr, 'stu_jr' => $stu_jr,
        'c_pr' => $c_pr, 'sec_pr' => $sec_pr, 'sub_pr' => $sub_pr, 'stu_pr' => $stu_pr,
        't_monthly' => $t_monthly, 't_annual' => $t_annual,
    ]);
    """,
    service='worker',
).decode().strip()
fx = json.loads(setup_json)

# ------------------------------------------------------------------
# 4) Custom Component creation via UI + Monthly Blueprint + Unified Marks Entry (no Eligibility/Attendance!)
# ------------------------------------------------------------------
_, comp_page, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=components')
s_add_comp, _, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=components', {
    'csrf_token': csrf(comp_page),
    'tab': 'components',
    'save_component': '1',
    'label_en': 'Discipline Activity',
    'label_bn': 'শৃঙ্খলা কার্যক্রম',
    'source_type': 'manual',
    'default_source_pct': '50',
    'sort_order': '9',
})
check(s_add_comp in (200, 302, 303), 'custom component Discipline Activity created via UI')

# Apply monthly_full_components preset on Monthly Test V2 for Play V2, then enter marks via Unified Marks Entry
_, bp_page, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=blueprint')
s_pre_m, _, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=blueprint', {
    'csrf_token': csrf(bp_page),
    'tab': 'blueprint',
    'apply_preset': '1',
    'preset_term_id': str(fx['t_monthly']),
    'preset_key': 'monthly_full_components',
    'preset_class_ids[]': [str(fx['c_jr']), str(fx['c_pr'])],
})
check(s_pre_m in (200, 302, 303), 'monthly_full_components preset applied via UI')

# Verify Unified Marks Entry loads WITHOUT Eligibility/Attendance gate & allows saving + inline Absent
for sub_name, sub_id in fx['sub_jr'].items():
    um_url = f"/admin/index.php?page=result_v2_marks_entry&class_id={fx['c_jr']}&shift_id={fx['shift_id']}&section_id={fx['sec_jr']}&term_id={fx['t_monthly']}&subject_id={sub_id}"
    su, ru, _ = demo.get(um_url)
    check(su == 200 and b'Save Unified Marks' in ru and b'Eligibility' not in ru, f'Unified Marks Entry open directly without gate for Monthly {sub_name}')
    # Extract part_ids from input names marks[stu_id][part_id]
    pids = sorted(set(re.findall(rb'name="marks\[' + str(fx['stu_jr']['V2J01']).encode() + rb'\]\[(\d+)\]"', ru)), key=int)
    check(len(pids) == 4, f'Monthly grid has 4 unified columns (Written, Oral, Formative, Physical) for {sub_name}')
    # Give V2J01 & V2J02 total 10/50 in Monthly (so 50% = 5.0 in Annual Exam!) -> 5+3+1+1 = 10
    post_data = {
        'csrf_token': csrf(ru),
        'save_unified_marks': '1',
        'class_id': str(fx['c_jr']), 'shift_id': str(fx['shift_id']), 'section_id': str(fx['sec_jr']),
        'term_id': str(fx['t_monthly']), 'subject_id': str(sub_id),
        'student_ids[]': [str(fx['stu_jr']['V2J01']), str(fx['stu_jr']['V2J02']), str(fx['stu_jr']['V2J03'])],
        f'absent[{fx["stu_jr"]["V2J03"]}]': '1',
    }
    vals = ['5', '3', '1', '1']
    for st_key in ['V2J01', 'V2J02']:
        stid = fx['stu_jr'][st_key]
        for idx, pid_b in enumerate(pids):
            post_data[f'marks[{stid}][{pid_b.decode()}]'] = vals[idx]
    spost, _, _ = demo.get('/admin/index.php?page=result_v2_marks_entry', post_data)
    check(spost in (200, 302, 303), f'Unified Marks Entry saved Monthly {sub_name}')

# ------------------------------------------------------------------
# 5) Annual Exam 2026 Junior Preset (5+5+40 = 50): Auto-pull Monthly 50% + Tie-breaker Arabic > English > Math > Bangla
# ------------------------------------------------------------------
_, bp_page2, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=blueprint')
s_pre_jr, _, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=blueprint', {
    'csrf_token': csrf(bp_page2),
    'tab': 'blueprint',
    'apply_preset': '1',
    'preset_term_id': str(fx['t_annual']),
    'preset_key': 'annual_2026_junior',
    'preset_class_ids[]': [str(fx['c_jr'])],
    'preset_source_term_ids[]': [str(fx['t_monthly'])],
})
check(s_pre_jr in (200, 302, 303), 'annual_2026_junior preset applied via UI')

# Verify Play V2 Unified Marks Entry shows Auto Monthly 5.0 (= 50% of 10), enter Formative=5 & Exam:
# Both V2J01 & V2J02 get GPA 5.00 and same total 184/200 (46 avg),
# BUT V2J02 scores higher in Arabic (40 vs 38) while V2J01 scores higher in English (40 vs 38) -> V2J02 MUST rank #1!
jr_exam_scores = {
    'Arabic':      {'V2J01': '35', 'V2J02': '38'}, # Total: 45 vs 48 (both A+)
    'English':     {'V2J01': '38', 'V2J02': '35'}, # Total: 48 vs 45 (both A+)
    'Mathematics': {'V2J01': '36', 'V2J02': '36'}, # Total: 46 vs 46
    'Bangla':      {'V2J01': '36', 'V2J02': '36'}, # Total: 46 vs 46
}
for sub_name, sub_id in fx['sub_jr'].items():
    um_url = f"/admin/index.php?page=result_v2_marks_entry&class_id={fx['c_jr']}&shift_id={fx['shift_id']}&section_id={fx['sec_jr']}&term_id={fx['t_annual']}&subject_id={sub_id}"
    su, ru, _ = demo.get(um_url)
    check(su == 200 and b'Auto 50%' in ru and b'value="5"' in ru, f'Annual Play V2 auto-pulls Monthly 50% = 5 for {sub_name}')
    pids = re.findall(rb'name="marks\[' + str(fx['stu_jr']['V2J01']).encode() + rb'\]\[(\d+)\]"', ru)
    check(len(pids) == 2, f'Annual Play V2 has 2 manual columns (Formative + Exam Mark) + 1 readonly Auto column for {sub_name}')
    post_data = {
        'csrf_token': csrf(ru),
        'save_unified_marks': '1',
        'class_id': str(fx['c_jr']), 'shift_id': str(fx['shift_id']), 'section_id': str(fx['sec_jr']),
        'term_id': str(fx['t_annual']), 'subject_id': str(sub_id),
        'student_ids[]': [str(fx['stu_jr']['V2J01']), str(fx['stu_jr']['V2J02'])],
    }
    for st_key in ['V2J01', 'V2J02']:
        stid = fx['stu_jr'][st_key]
        post_data[f'marks[{stid}][{pids[0].decode()}]'] = '5'
        post_data[f'marks[{stid}][{pids[1].decode()}]'] = jr_exam_scores[sub_name][st_key]
    demo.get('/admin/index.php?page=result_v2_marks_entry', post_data)

# Check Merit List for Play V2: V2J02 (#1 via Arabic tie-breaker) and V2J01 (#2)
ml_jr_url = f"/admin/index.php?page=result_students_merit_list&search_result=1&session_id={fx['sid']}&class_id={fx['c_jr']}&shift_id={fx['shift_id']}&section_id={fx['sec_jr']}&term_id={fx['t_annual']}&show_merit=1"
sm_jr, rm_jr, _ = demo.get(ml_jr_url)
check(sm_jr == 200 and b'Jr Beta' in rm_jr and b'Jr Alpha' in rm_jr, 'Play V2 Merit List loads with Annual 2026 results')
# Extract merit position for Jr Beta vs Jr Alpha from merit list table rows
beta_row = re.search(rb'Jr Beta.*?</tr>', rm_jr, re.S)
alpha_row = re.search(rb'Jr Alpha.*?</tr>', rm_jr, re.S)
check(beta_row and alpha_row and b'>1<' in beta_row.group(0) and b'>2<' in alpha_row.group(0),
      'Play V2 tie-breaker ranks Arabic-higher Jr Beta #1 over Jr Alpha #2')

# ------------------------------------------------------------------
# 6) Annual Exam 2026 Primary Preset (100 Core / 50 Minor + Arabic Separate by Nurani/Nazera/Hifz)
# ------------------------------------------------------------------
_, bp_page3, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=blueprint')
s_pre_pr, _, _ = demo.get('/admin/index.php?page=result_v2_setup&tab=blueprint', {
    'csrf_token': csrf(bp_page3),
    'tab': 'blueprint',
    'apply_preset': '1',
    'preset_term_id': str(fx['t_annual']),
    'preset_key': 'annual_2026_primary',
    'preset_class_ids[]': [str(fx['c_pr'])],
    'preset_source_term_ids[]': [str(fx['t_monthly'])],
})
check(s_pre_pr in (200, 302, 303), 'annual_2026_primary preset applied via UI')

# Verify full_mark_subject in exam_assign_subjects: Bangla=100, Science=50, Arabic=100
c_pr_id = fx['c_pr']
t_ann_id = fx['t_annual']
pr_alloc = php(
    db_head + f"foreach ($pdo->query(\"SELECT s.subject_name, MAX(eas.full_mark_subject) AS fm FROM exam_assign_subjects eas JOIN academic_subjects s ON s.id=eas.subject_id WHERE eas.class_id={c_pr_id} AND eas.term_id={t_ann_id} AND eas.status='Active' GROUP BY s.id\") as $r) echo $r['subject_name'].':'.intval($r['fm']).';';",
    service='worker',
).decode().strip()
check('Bangla:100;' in pr_alloc and 'Science:50;' in pr_alloc and 'Arabic:100;' in pr_alloc,
      f'Primary preset scales Core=100 and Minor=50 accurately ({pr_alloc})')

# Enter Primary marks for V2P01 & V2P02 (Nurani) and V2P03 (Nazera) directly via PHP/DB + verify Arabic-only Merit List separation
php(
    db_head + r"""
    $sid = """ + str(fx['sid']) + r""";
    $cid = """ + str(fx['c_pr']) + r""";
    $shid = """ + str(fx['shift_id']) + r""";
    $sec = """ + str(fx['sec_pr']) + r""";
    $tid = """ + str(fx['t_annual']) + r""";
    $subs = json_decode(""" + json.dumps(json.dumps(fx['sub_pr'])) + r""", true);
    $stus = json_decode(""" + json.dumps(json.dumps(fx['stu_pr'])) + r""", true);
    $parts = [];
    foreach ($pdo->query("SELECT c.comp_key, c.linked_part_id FROM result_v2_components c WHERE c.session_id=$sid AND c.linked_part_id > 0") as $r) {
        $parts[$r['comp_key']] = (int) $r['linked_part_id'];
    }
    $ins = $pdo->prepare("INSERT INTO exam_marks (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE marks_obtained=VALUES(marks_obtained)");
    // Give V2P01 English 78, Bangla 75 -> Total Main 300+; V2P02 English 75, Bangla 78 -> same total, English tie-breaker!
    // Arabic: V2P01 gets 92, V2P02 gets 85, V2P03 (Nazera) gets 95
    $data = [
        'V2P01' => ['Bangla'=>[8,8,74], 'English'=>[8,8,78], 'Mathematics'=>[8,8,76], 'Science'=>[4,4,36], 'Arabic'=>[8,8,76]],
        'V2P02' => ['Bangla'=>[8,8,78], 'English'=>[8,8,74], 'Mathematics'=>[8,8,76], 'Science'=>[4,4,36], 'Arabic'=>[8,8,69]],
        'V2P03' => ['Bangla'=>[7,7,65], 'English'=>[7,7,65], 'Mathematics'=>[7,7,65], 'Science'=>[4,4,35], 'Arabic'=>[9,9,77]],
    ];
    foreach ($data as $sk => $smap) {
        $stid = $stus[$sk];
        foreach ($smap as $subn => $vals) {
            $subid = $subs[$subn];
            $ins->execute([$sid, $tid, $parts['monthly_carry'], $subid, $cid, $shid, $sec, $stid, $vals[0]]);
            $ins->execute([$sid, $tid, $parts['formative'],     $subid, $cid, $shid, $sec, $stid, $vals[1]]);
            $ins->execute([$sid, $tid, $parts['exam_mark'],     $subid, $cid, $shid, $sec, $stid, $vals[2]]);
        }
    }
    """,
    service='worker',
)

# Arabic-only Merit List filtered by নুরানি excludes নাজেরা
ml_ar_url = f"/admin/index.php?page=result_students_merit_list&search_result=1&session_id={fx['sid']}&class_id={fx['c_pr']}&shift_id={fx['shift_id']}&section_id={fx['sec_pr']}&term_id={fx['t_annual']}&arabic_mode=arabic_only&arabic_department=" + urllib.parse.quote('নুরানি') + "&show_merit=1"
sm_ar, rm_ar, _ = demo.get(ml_ar_url)
check(sm_ar == 200 and b'Pr Nurani A' in rm_ar and b'Pr Nurani B' in rm_ar and b'Pr Nazera' not in rm_ar,
      'Arabic-only Merit List isolates Nurani department from Nazera')

# Main Result Merit List: Pr Nurani A ranks #1 via English tie-breaker over Pr Nurani B #2
ml_pr_url = f"/admin/index.php?page=result_students_merit_list&search_result=1&session_id={fx['sid']}&class_id={fx['c_pr']}&shift_id={fx['shift_id']}&section_id={fx['sec_pr']}&term_id={fx['t_annual']}&arabic_mode=separate&show_merit=1"
sm_pr, rm_pr, _ = demo.get(ml_pr_url)
p1_row = re.search(rb'Pr Nurani A.*?</tr>', rm_pr, re.S)
p2_row = re.search(rb'Pr Nurani B.*?</tr>', rm_pr, re.S)
check(p1_row and p2_row and b'>1<' in p1_row.group(0) and b'>2<' in p2_row.group(0),
      'Class One V2 tie-breaker ranks English-higher Pr Nurani A #1 over Pr Nurani B #2')

# ------------------------------------------------------------------
# 7) Result Theme Studio -> Report Card + Tabulation + Public academic_result.php
# ------------------------------------------------------------------
_, th_raw, _ = demo.get('/admin/index.php?page=result_v2_theme')
check(b'Discipline Activity' in th_raw and b'strictGateSwitch' in th_raw, 'Result Theme Studio lists custom components & strict gate switch')

# Pick linked part key for Exam Mark + Monthly + Formative + Summary columns and save Custom Column Breakdown theme
em_part_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT linked_part_id FROM result_v2_components WHERE session_id={fx['sid']} AND comp_key='exam_mark'\")->fetchColumn();", service='worker').decode().strip())
sel_cols = ['monthly', 'formative', f'part_{em_part_id}', 'total', 'letter_grade', 'grade_point']
s_th_post, _, _ = demo.get('/admin/index.php?page=result_v2_theme', {
    'csrf_token': csrf(th_raw),
    'save_result_theme': '1',
    'report_card_template': 'Custom Column Breakdown',
    'arabic_default_mode': 'separate',
    'aggregate_result_type': 'Terms Wise Percentage',
    'col_order[]': sel_cols,
    'selected_columns[]': sel_cols,
    'show_final_grade_letter_point': '1',
    'show_subject_grade_letter': '1',
    'show_subject_grade_point': '1',
    'show_student_roll_no': '1',
    'show_powered_by': '1',
    'left_signature': 'Class Teacher',
    'middle_signature': 'Coordinator',
    'right_signature': 'Principal',
    'body_font_size': '12',
    'body_font_style': 'Normal',
})
check(s_th_post in (200, 302, 303), 'Custom Result Theme saved via Result Theme Studio')

# Verify Admin Report Card uses Custom Column Breakdown + Arabic Separate Block
rc_url = f"/admin/index.php?page=result_students_report_card&search_result=1&session_id={fx['sid']}&class_id={fx['c_pr']}&shift_id={fx['shift_id']}&section_id={fx['sec_pr']}&term_id={fx['t_annual']}&student_id={fx['stu_pr']['V2P01']}"
src, rrc, _ = demo.get(rc_url)
check(src == 200 and b'Pr Nurani A' in rrc and b'Exam Mark' in rrc and b'Monthly' in rrc and b'Formative' in rrc and b'Arabic' in rrc,
      'Report Card renders custom theme columns + separate Arabic block')

# Verify Public academic_result.php renders Custom Column Breakdown for V2P01
pub_url = f"/academic_result.php?search_result=1&branch_id={fx['branch_id']}&session_id={fx['sid']}&class_id={fx['c_pr']}&shift_id={fx['shift_id']}&section_id={fx['sec_pr']}&term_id={fx['t_annual']}&roll_no=1"
spub, rpub, _ = demo.get(pub_url)
check(spub == 200 and b'Pr Nurani A' in rpub and b'Exam Mark' in rpub and b'Monthly' in rpub,
      'Public academic_result.php renders Custom Theme columns accurately')

# Verify Tabulation Sheet custom_columns renders Exam Mark & Monthly
ts_url = f"/admin/index.php?page=result_tabulation_sheet&search_result=1&session_id={fx['sid']}&class_id={fx['c_pr']}&shift_id={fx['shift_id']}&section_id={fx['sec_pr']}&term_id={fx['t_annual']}&layout=custom_columns"
sts, rts, _ = demo.get(ts_url)
check(sts == 200 and b'Pr Nurani A' in rts and b'Exam Mark' in rts and b'Monthly' in rts,
      'Tabulation Sheet custom_columns renders Custom Theme columns accurately')

# ------------------------------------------------------------------
# 8) Teacher Portal scoped access to result_v2_marks_entry
# ------------------------------------------------------------------
st_t0, _, _ = demo.get('/teacher/')
check(st_t0 == 200, 'teacher demo login succeeded')
st_t, rt_raw, _ = demo.get('/teacher/index.php?page=result_v2_marks_entry')
check(st_t == 200 and b'Unified Marks Entry' in rt_raw and b'Fatal error' not in rt_raw,
      'Teacher Portal loads result_v2_marks_entry cleanly')

print('ALL_RESULT_V2_CUSTOM_ENGINE_PASSED')
