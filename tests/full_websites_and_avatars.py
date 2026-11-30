"""Local-only E2E tests for:
1) 6 Truly Distinct Full-Website Templates (distinct Headers, Navbars, Footers & inner-page shells),
2) Polytechnic-style Separate Teachers / Officers & Staffs / Governing Body pages + Select/Search filters,
3) Smart Gender & Madrasah/Islamic SVG Avatar CMS controls (no 'MM'/'MR' text initials, presets, modes),
4) Template-aware streamlined Website Module CMS sidebar & tabbed navigation.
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
import xml.etree.ElementTree as ET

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
    assert m, 'CSRF token not found'
    return m[1].decode()


def check(ok: bool, name: str):
    assert ok, f'FAIL: {name}'
    print('PASS', name, flush=True)


# 1) Verify all 21 SVG avatar assets on disk
av_dir = ROOT / 'assets' / 'avatars'
expected_svgs = (
    [f'm_formal_{i}.svg' for i in range(1, 6)]
    + [f'm_islamic_{i}.svg' for i in range(1, 5)]
    + [f'f_formal_{i}.svg' for i in range(1, 5)]
    + [f'f_hijab_{i}.svg' for i in range(1, 5)]
    + [f'f_niqab_{i}.svg' for i in range(1, 5)]
)
for fn in expected_svgs:
    p = av_dir / fn
    assert p.is_file(), f'Missing avatar SVG: {p}'
    raw_svg = p.read_text(encoding='utf-8')
    ET.fromstring(raw_svg)
    assert '<text' not in raw_svg.lower(), f'Unexpected <text> in {fn}'
check(True, f'all {len(expected_svgs)} gender/Islamic SVG avatars exist, parse cleanly, and contain zero text initials')

# 2) Demo Sandbox setup
adm = Browser(8088, 'demo.schoolmng.localhost')
s, raw, _ = adm.get('/admin/')
check(s == 200 and b'PUBLIC DEMO' in raw, 'demo session ready for full website & avatar E2E checks')
visitor = next(c.value for c in adm.jar if c.name == 'erp_demo_visitor')
digest = hmac.new(ENV['LOCAL_TOKEN_SECRET'].encode(), visitor.encode(), hashlib.sha256).hexdigest()
db = php(
    "$p=new PDO('mysql:host=db;dbname=school_demo_control','root',getenv('DEMO_PROVISION_PASS'));"
    "$q=$p->prepare('SELECT db_name FROM demo_sandboxes WHERE token_hash=?');$q->execute([" + json.dumps(digest) + "]);"
    "echo $q->fetchColumn();"
).decode().strip()
assert re.fullmatch(r'ds_[a-f0-9]{32}', db)
db_head = (
    "$pdo=new PDO('mysql:host=db;dbname=" + db + ";charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
    "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
)

# 3) Distinct Full-Website Shells across BOTH index.php AND inner pages (teachers.php, staffs.php, notices.php, contact.php)
shells = [
    ('E-Learning', 'default', b'class="header-brand"', b'class="pub-footer"', True),
    ('Standard', 'emerald_navy', b'class="std-site-header"', b'class="std-site-footer"', True),
    ('International', 'oxford_gold', b'class="intl-site-header"', b'class="intl-site-footer"', False),
    ('Metro', 'royal_crimson', b'class="mtr-site-header"', b'class="mtr-site-footer"', False),
    ('Vibrant', 'teal_coral', b'class="vib-site-header"', b'class="vib-site-footer"', False),
    ('Govt Theme-1', 'forest_sage', b'class="gt-topbar"', b'class="gt-site-footer"', True),
]
for tpl, pal, hdr_mark, ftr_mark, expects_about_in_nav in shells:
    php(db_head + "require 'config/website_templates.php';wt_ensure_schema($pdo);"
        "$pdo->prepare('UPDATE institute_settings SET website_theme=?, website_palette=? WHERE id=1')->execute([" + json.dumps(tpl) + "," + json.dumps(pal) + "]);")
    for route in ('/index.php?lang=en', '/teachers.php?lang=en', '/staffs.php?lang=en', '/committee.php?lang=en', '/notices.php?lang=en', '/contact.php?lang=en'):
        sc, html, _ = adm.get(route)
        assert sc == 200, f'{tpl} {route} returned HTTP {sc}'
        assert hdr_mark in html, f'{tpl} {route} missing distinct header marker {hdr_mark!r}'
        assert ftr_mark in html, f'{tpl} {route} missing distinct footer marker {ftr_mark!r}'
        assert b'ttl-credit-popover' in html and b'TechTeamLead' in html and b'techteamlead.com' in html and b'techteam-logo-horizontal.svg' in html and b'Developed by' in html, f'{tpl} {route} missing TechTeam hover credit footer'
        assert b'href="#"' not in html, f'{tpl} {route} contains dead href="#"'
        assert b'Fatal error' not in html and b'Uncaught' not in html
    # Distinct page sets in navbar
    _, home_html, _ = adm.get('/index.php?lang=en')
    _, inner_html, _ = adm.get('/notices.php?lang=en')
    if tpl == 'International':
        assert b'intl-nav-links' in inner_html and b'class="breaking-news-bar"' not in inner_html
    if tpl == 'Vibrant':
        assert b'vib-pill-nav' in inner_html and b'careers.php' not in inner_html
    if tpl in ('Standard', 'Metro', 'Govt Theme-1'):
        assert b'staffs.php' in inner_html and b'teachers.php' in inner_html
    check(True, f'{tpl} renders distinct full-website header & footer across homepage and all inner pages')

# 4) Polytechnic Separate Teachers & Staffs Directories + Department/Designation Selects + Privacy
canary_phone = '01888' + secrets.token_hex(3)
tag = secrets.token_hex(3)
male_nophoto = f'Prof. Tariqul Islam {tag}'
male2_nophoto = f'Md. Kamrul Hasan {tag}'
female_legacy_nophoto = f'Mst. Fatema Khatun {tag}'
staff_nophoto = f'Senior Office Executive {tag}'

php(db_head + f"""
$pdo->exec("DELETE FROM employees WHERE employee_id LIKE 'TEST-AV-%'");
$d1 = (int)$pdo->query("SELECT id FROM designations LIMIT 1")->fetchColumn();
$ins = $pdo->prepare("INSERT INTO employees (type, designation_id, employee_id, name, gender, mobile, major_subject, photo_path, status, is_current, branch_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active', 1, 1)");
$ins->execute(['Teachers', $d1, 'TEST-AV-M1', {json.dumps(male_nophoto)}, 'Male', {json.dumps(canary_phone)}, 'Computer Technology', '']);
$ins->execute(['Teachers', $d1, 'TEST-AV-M2', {json.dumps(male2_nophoto)}, 'Male', '', 'Electrical Engineering', '']);
// Legacy female row with empty gender column -> inferred female via Mst. Fatema Khatun
$ins->execute(['Teachers', $d1, 'TEST-AV-F1', {json.dumps(female_legacy_nophoto)}, '', '', 'Civil Technology', '']);
$ins->execute(['Staffs', $d1, 'TEST-AV-S1', {json.dumps(staff_nophoto)}, 'Male', {json.dumps(canary_phone)}, '', '']);
$pdo->exec("UPDATE institute_settings SET website_theme='Standard', website_palette='emerald_navy' WHERE id=1");
$pdo->exec("UPDATE website_settings SET show_teachers_page=1, show_type_teachers=1, show_type_staffs=1, show_emp_mobile=0, show_emp_photo=1 WHERE id=1");
""")

_, t_split, _ = adm.get('/teachers.php?lang=en')
_, s_split, _ = adm.get('/staffs.php?lang=en')
check(male_nophoto.encode() in t_split and staff_nophoto.encode() not in t_split, 'Standard/Polytechnic split teachers.php excludes Staffs')
check(staff_nophoto.encode() in s_split and male_nophoto.encode() not in s_split, 'Standard/Polytechnic split staffs.php shows Staffs and excludes Teachers')
check(b'id="tdDeptSelect"' in t_split and b'id="tdDesigSelect"' in t_split and b'id="tdSearchInput"' in t_split, 'Polytechnic Department, Designation & Live Search filters rendered on teachers.php')
check(canary_phone.encode() not in t_split and canary_phone.encode() not in s_split, 'show_emp_mobile=0 suppresses canary phone on both teachers.php and staffs.php')
check(b'td-avatar-fallback' not in t_split and b'td-avatar-fallback' not in s_split, 'Zero ugly MM/MR text initials rendered on photo-less employees')

# 5) Smart Avatar CMS Controls: General, Islamic Hijab, Madrasah Burqa/Niqab & Modes (single, serial, random_seeded, auto_rotate)
def save_avatar_cms(preset, mode, split_mode='template'):
    _, pg_raw, _ = adm.get('/admin/index.php?page=website_settings')
    payload = {
        'csrf_token': csrf(pg_raw),
        'save_website_settings': '1',
        'logo_shape': 'auto',
        'logo_height': '64',
        'logo_bg': 'transparent',
        'breaking_news_position': 'above_hero',
        'show_teachers_page': '1',
        'show_teachers_home': '1',
        'show_type_teachers': '1',
        'show_type_staffs': '1',
        'show_emp_photo': '1',
        'show_emp_name': '1',
        'show_emp_designation': '1',
        'show_emp_department': '1',
        'avatar_preset': preset,
        'avatar_mode': mode,
        'directory_split_mode': split_mode,
    }
    code, _, _ = adm.get('/admin/index.php?page=website_settings', payload)
    assert code in (200, 302, 303), f'save_website_settings returned {code}'

# 5a) Islamic Hijab + Serial
save_avatar_cms('islamic_hijab', 'serial')
_, h_hijab, _ = adm.get('/teachers.php?lang=en')
check(b'assets/avatars/m_islamic_' in h_hijab and b'assets/avatars/f_hijab_' in h_hijab,
      'CMS Islamic Hijab preset assigns Islamic Tupi avatars for males & Hijab avatars for females')

# 5b) Madrasah Burqa/Niqab + Single Fixed
save_avatar_cms('madrasah_niqab', 'single')
_, h_niqab, _ = adm.get('/teachers.php?lang=en')
check(b'assets/avatars/m_islamic_1.svg' in h_niqab and b'assets/avatars/f_niqab_1.svg' in h_niqab,
      'CMS Madrasah Niqab preset assigns Burqa/Niqab SVG avatar even to legacy female row with empty gender')
check(b'f_niqab_2.svg' not in h_niqab and b'f_formal_' not in h_niqab,
      'single avatar mode uses strictly the single first selected Male & Female SVG')

# 5c) Serial assigns different sequential avatars for male1 vs male2
save_avatar_cms('general', 'serial')
_, h_ser, _ = adm.get('/teachers.php?lang=en')
check(b'assets/avatars/m_formal_1.svg' in h_ser and b'assets/avatars/m_formal_2.svg' in h_ser,
      'serial mode rotates sequentially across m_formal_1 -> m_formal_2 for photo-less male faculty')

# 5d) Auto-rotate embeds data-av-pool for pool rotation
save_avatar_cms('islamic_hijab', 'auto_rotate')
_, h_rot, _ = adm.get('/teachers.php?lang=en')
check(b'data-av-pool=' in h_rot, 'auto_rotate mode exposes active avatar pool metadata cleanly')

# 6) Template-Aware Streamlined Admin Website Module Sidebar + In-Page Hiding & Hidden Field Preservation
php(db_head + "$pdo->exec(\"UPDATE institute_settings SET website_theme='International' WHERE id=1\");"
    "$pdo->exec(\"UPDATE website_settings SET eiin_portal_url='https://board.example.test', show_edu_links_home=1 WHERE id=1\");")
_, dash_intl, _ = adm.get('/admin/index.php?page=dashboard')
m_wb = re.search(rb'id="websiteModuleSubmenu"(.*?)</ul>', dash_intl, re.S)
assert m_wb
wb_html = m_wb.group(1)
check(b'website_settings' in wb_html and b'website_inquiries' in wb_html
      and b'website_why_choose' not in wb_html and b'website_govt_apa' not in wb_html,
      'Streamlined Website Module sidebar removes clutter and hides Govt/unused links under International template')

_, ws_intl_html, _ = adm.get('/admin/index.php?page=website_settings')
check(b'name="show_video_home"' in ws_intl_html
      and b'name="breaking_news_position"' not in ws_intl_html
      and b'name="eiin_portal_url"' not in ws_intl_html,
      'Website Settings hides template-unused fields (breaking_news_position, eiin_portal_url) under International template')

# Submitting partial ws_present_fields under International must preserve hidden DB fields
sc_ws_post, _, _ = adm.get('/admin/index.php?page=website_settings', {
    'csrf_token': csrf(ws_intl_html),
    'save_website_settings': '1',
    'avatar_settings_submitted': '1',
    'logo_shape': 'auto',
    'logo_height': '64',
    'logo_bg': 'transparent',
    'avatar_preset': 'general',
    'avatar_mode': 'serial',
    'directory_split_mode': 'template',
    'ws_present_fields[]': 'show_teachers_page',
    'show_teachers_page': '1',
})
assert sc_ws_post in (200, 302, 303)
saved_hidden = json.loads(php(db_head + "echo json_encode($pdo->query('SELECT eiin_portal_url, show_edu_links_home FROM website_settings WHERE id=1')->fetch());").decode())
check(saved_hidden['eiin_portal_url'] == 'https://board.example.test' and int(saved_hidden['show_edu_links_home']) == 1,
      'Website Settings preserves hidden template fields in DB when saving partial UI')

php(db_head + "$pdo->exec(\"UPDATE institute_settings SET website_theme='Govt Theme-1' WHERE id=1\");")
_, dash_govt, _ = adm.get('/admin/index.php?page=dashboard')
m_wbg = re.search(rb'id="websiteModuleSubmenu"(.*?)</ul>', dash_govt, re.S)
check(bool(m_wbg) and b'website_govt_apa' in m_wbg.group(1),
      'Govt Portal APA/Suddhachar link surfaces cleanly in sidebar when Govt Theme-1 is active')
_, ws_govt_html, _ = adm.get('/admin/index.php?page=website_settings')
check(b'name="show_video_home"' not in ws_govt_html and b'name="eiin_portal_url"' in ws_govt_html,
      'Website Settings hides show_video_home and keeps eiin_portal_url under Govt Theme-1')

# 7) Print Pagination & Row-Adjustment Fix Check
ebs_css_check = php("require 'config/exam_blank_sheet_helper.php'; echo ebs_css('A4','portrait');")
check(b'--ebs-page-h' not in ebs_css_check and b'min-height: 0 !important' in ebs_css_check,
      'Exam blank sheet CSS removes artificial min-height stretching and uses clean natural print flow')

# Restore defaults cleanly
php(db_head + """
$pdo->exec("DELETE FROM employees WHERE employee_id LIKE 'TEST-AV-%'");
$pdo->exec("UPDATE institute_settings SET website_theme='E-Learning', website_palette='default' WHERE id=1");
$pdo->exec("UPDATE website_settings SET show_emp_mobile=1, avatar_preset='general', avatar_mode='serial', directory_split_mode='template', eiin_portal_url=NULL, show_edu_links_home=1 WHERE id=1");
""")

print('ALL_FULL_WEBSITES_AND_AVATARS_PASSED')
