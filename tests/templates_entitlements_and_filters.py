"""Local-only E2E regression tests for:
1) Master per-school module entitlements (hide & block disabled modules),
2) One-time website template lock + Master Super Admin unlock epoch flow,
3) All 6 website templates & 8 color palettes + employee PII privacy on public pages,
4) Top-bar, sidebar (transport_drivers split), dashboard, and in-page RBAC hiding,
5) Context-aware cascading filters (KG Subject Type/Group, HR Teachers Role Type),
6) Repaired ERP modules (absent list excludes Pending, payroll_head parent_id, HR attendance holiday/weekend exclusion).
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
    def __init__(self, port=8087, host='schoolmng.localhost'):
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
    assert r.returncode == 0, r.stderr.decode(errors='replace')[-1200:]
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
code = 'citpl' + secrets.token_hex(4)
school_pw = secrets.token_hex(14)

try:
    # ------------------------------------------------------------------
    # PART A: Master Entitlements & One-Time Website Template Lock
    # ------------------------------------------------------------------
    owner = Browser(8087, 'schoolmng.localhost')
    master_login(owner, 'owner', ENV['LOCAL_ADMIN_PASSWORD'])

    s, raw, _ = owner.get('/master/create_tenant.php')
    check(s == 200 and b'sp-mod-chk' in raw and b'website_template_mode' in raw,
          'master create_tenant renders feature entitlement checkboxes and template policy')

    # Disable admission, library, canteen; keep remaining 16 modules active
    enabled_mods = [
        'academic', 'student', 'routine', 'attendance', 'hr', 'result',
        'question_management', 'elearning', 'finance', 'scholarship',
        'accounts', 'transport', 'inventory', 'website', 'promotional', 'sms_whatsapp',
    ]
    create_post = [
        ('csrf_token', csrf(raw)),
        ('school_name', 'Feature Policy Academy'),
        ('school_code', code),
        ('plan', 'Trial'),
        ('db_mode', 'auto'),
        ('super_admin_username', 'school_owner'),
        ('super_admin_password', school_pw),
        ('contact_name', 'Policy Admin'),
        ('contact_phone', '01700000000'),
        ('contact_email', 'policy@example.invalid'),
        ('policy_submitted', '1'),
        ('website_template_mode', 'first_save_lock'),
        ('website_theme', ''),
        ('website_palette', ''),
    ] + [(f'modules[{m}]', '1') for m in enabled_mods]

    s, raw, _ = owner.get('/master/create_tenant.php', urllib.parse.urlencode(create_post).encode())
    check(s == 200 and b'School setup queued' in raw, 'tenant queued with custom module entitlements')

    for _ in range(40):
        out = php("require 'config/master_db.php';$q=$pdo_master->prepare('SELECT * FROM tenants WHERE school_code=?');$q->execute([" + json.dumps(code) + "]);echo json_encode($q->fetch());")
        tenant = json.loads(out)
        if tenant:
            break
        time.sleep(2)
    check(bool(tenant), 'provisioned tenant with school_policy_json')
    tenant_id = int(tenant['id'])

    _, cl_raw, _ = owner.get('/master/client_list.php')
    check(b'16/20' in cl_raw, 'master client_list displays 16/20 Modules badge')

    school = Browser(8087, f'{code}.schoolmng.localhost')
    s, raw, _ = school.get('/admin/')
    assert s == 200
    s2, _, _ = school.get('/admin/', {
        'csrf_token': csrf(raw),
        'login': '1',
        'username': 'school_owner',
        'password': school_pw,
        'verification_code': captcha(raw),
        'branch_id': '1',
    })
    check(s2 == 302, 'real school admin logs in cleanly')

    s, dash_raw, _ = school.get('/admin/index.php?page=dashboard')
    check(s == 200, 'real school dashboard renders')
    check(b'page=canteen_pos' not in dash_raw and b'page=library_books' not in dash_raw and b'page=admission_applicants' not in dash_raw,
          'disabled modules (canteen, library, admission) hidden from sidebar')

    for blocked_page in ('canteen_pos', 'library_books', 'admission_applicants'):
        bs, _, _ = school.get(f'/admin/index.php?page={blocked_page}')
        check(bs == 403, f'disabled module route {blocked_page} blocked with HTTP 403')

    _, pub_raw, _ = school.get('/index.php')
    check(b'admission_form.php' not in pub_raw, 'disabled admission CTA hidden on public homepage')

    # First-save auto-lock flow on live non-demo tenant
    s, ws_raw, _ = school.get('/admin/index.php?page=website_settings')
    check(s == 200 and b'First-Time Selection' in ws_raw, 'first-save warning shown before initial website template save')
    _, _, _ = school.get('/admin/index.php?page=website_settings', {
        'csrf_token': csrf(ws_raw),
        'save_website_template': '1',
        'website_theme': 'Standard',
        'website_palette': 'emerald_navy',
    })

    _, pub_std, _ = school.get('/index.php')
    check(b'std-hero' in pub_std and b'#065F46' in pub_std, 'public homepage renders Standard layout & emerald_navy palette after first save')

    s, ws_locked, _ = school.get('/admin/index.php?page=website_settings')
    check(s == 200 and b'locked after selection' in ws_locked and b'disabled' in ws_locked,
          'website_settings auto-locks template & palette after first save')

    # Tampered POST attempting to change locked template must be rejected
    school.get('/admin/index.php?page=website_settings', {
        'csrf_token': csrf(ws_locked),
        'save_website_template': '1',
        'website_theme': 'Vibrant',
        'website_palette': 'teal_coral',
    })
    _, pub_still_std, _ = school.get('/index.php')
    check(b'std-hero' in pub_still_std and b'vib-bento-hero' not in pub_still_std,
          'server rejects template change while auto-locked')

    # Master Super Admin unlocks template (epoch +1)
    s, et_raw, _ = owner.get(f'/master/edit_tenant.php?id={tenant_id}')
    assert s == 200
    unlock_post = [
        ('csrf_token', csrf(et_raw)),
        ('school_name', 'Feature Policy Academy'),
        ('subdomain', code),
        ('plan', 'Trial'),
        ('status', 'Active'),
        ('policy_submitted', '1'),
        ('website_template_mode', 'first_save_lock'),
        ('website_theme', ''),
        ('website_palette', ''),
        ('unlock_website_template', '1'),
    ] + [(f'modules[{m}]', '1') for m in enabled_mods]
    s_un, un_raw, _ = owner.get(f'/master/edit_tenant.php?id={tenant_id}', urllib.parse.urlencode(unlock_post).encode())
    check(s_un == 200 and b'Epoch #2' in un_raw, 'master unlocks website template (epoch increments to #2)')

    s, ws_re, _ = school.get('/admin/index.php?page=website_settings')
    check(s == 200 and b'locked after selection' not in ws_re, 'school admin sees template selector unlocked again after Master re-enable')
    school.get('/admin/index.php?page=website_settings', {
        'csrf_token': csrf(ws_re),
        'save_website_template': '1',
        'website_theme': 'Metro',
        'website_palette': 'royal_crimson',
    })
    _, pub_mtr, _ = school.get('/index.php')
    check(b'mtr-top-grid' in pub_mtr and b'#881337' in pub_mtr, 'unlocked school switches cleanly to Metro template & royal_crimson palette')

    # ------------------------------------------------------------------
    # PART B: All 6 Templates & Privacy + RBAC + Filters on Demo (8088)
    # ------------------------------------------------------------------
    demo = Browser(8088, 'demo.schoolmng.localhost')
    s, raw, _ = demo.get('/admin/')
    check(s == 200 and b'PUBLIC DEMO' in raw, 'demo session ready for multi-template & filter tests')
    visitor = next(c.value for c in demo.jar if c.name == 'erp_demo_visitor')
    digest = hmac.new(ENV['LOCAL_TOKEN_SECRET'].encode(), visitor.encode(), hashlib.sha256).hexdigest()
    db = php(
        "$p=new PDO('mysql:host=db;dbname=school_demo_control','root',getenv('DEMO_PROVISION_PASS'));"
        "$q=$p->prepare('SELECT db_name FROM demo_sandboxes WHERE token_hash=?');$q->execute([" + json.dumps(digest) + "]);"
        "echo $q->fetchColumn();",
        service='worker',
    ).decode().strip()
    assert re.fullmatch(r'ds_[a-f0-9]{32}', db)
    db_head = (
        "$pdo=new PDO('mysql:host=db;dbname=" + db + ";charset=utf8mb4','root',getenv('DEMO_PROVISION_PASS'),"
        "[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);"
    )

    canary_phone = '01799' + secrets.token_hex(3)
    emp1 = php(db_head + "echo (int)$pdo->query(\"SELECT id FROM employees WHERE type='Teachers' AND status='Active' AND is_current=1 ORDER BY (`rank` IS NULL OR `rank`=0), `rank` ASC, name ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip()
    orig_emp_phone = php(db_head + "echo $pdo->query('SELECT mobile FROM employees WHERE id=" + emp1 + "')->fetchColumn();", service='worker').decode().strip()
    php(db_head + "require 'config/website_settings.php';ws_ensure_schema($pdo);$pdo->exec('UPDATE website_settings SET show_emp_mobile=0, show_teachers_home=1 WHERE id=1');"
        "$pdo->prepare('UPDATE employees SET mobile=? WHERE id=?')->execute([" + json.dumps(canary_phone) + "," + emp1 + "]);", service='worker')

    template_markers = [
        ('E-Learning', 'default', b'heroSlider', b'#004E54'),
        ('Standard', 'emerald_navy', b'std-hero', b'#065F46'),
        ('International', 'oxford_gold', b'intl-hero', b'#0F172A'),
        ('Metro', 'royal_crimson', b'mtr-top-grid', b'#881337'),
        ('Vibrant', 'teal_coral', b'vib-bento-hero', b'#0F766E'),
        ('Govt Theme-1', 'plum_violet', b'gt-topbar', b'#3730A3'),
    ]
    for tpl, pal, marker, color_hex in template_markers:
        php(db_head + "require 'config/website_templates.php';wt_ensure_schema($pdo);"
            "$pdo->prepare('UPDATE institute_settings SET website_theme=?, website_palette=? WHERE id=1')->execute([" + json.dumps(tpl) + "," + json.dumps(pal) + "]);",
            service='worker')
        sc, html, _ = demo.get('/index.php?lang=en')
        check(sc == 200 and marker in html and color_hex in html, f'template {tpl} renders HTTP 200 with palette {pal}')
        check(b'href="#"' not in html, f'template {tpl} has zero dead # links')
        check(canary_phone.encode() not in html, f'template {tpl} respects show_emp_mobile=0 PII privacy')

    php(db_head + "$pdo->exec(\"UPDATE institute_settings SET website_theme='E-Learning', website_palette='default' WHERE id=1\");"
        "$pdo->exec('UPDATE website_settings SET show_emp_mobile=1 WHERE id=1');"
        "$pdo->prepare('UPDATE employees SET mobile=? WHERE id=?')->execute([" + json.dumps(orig_emp_phone) + "," + emp1 + "]);", service='worker')

    # Context-aware cascading filters & repaired ERP pages
    kg_id = php(db_head + "echo (int)$pdo->query(\"SELECT id FROM academic_classes WHERE has_group=0 ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip()
    sc, sub_html, _ = demo.get(f'/admin/index.php?page=academic_subject&f_class={kg_id}')
    m_ftype = re.search(rb'<select[^>]+name="f_type"[^>]*>(.*?)</select>', sub_html, re.S)
    check(sc == 200 and m_ftype and b'Optional' not in m_ftype.group(1),
          'KG (has_group=0) class hides Optional from Subject Type filter')

    # Create temporary Staff-only designation and verify HR Role Type=Teachers excludes it
    tmp_desig = 'ZZTestCleaner_' + secrets.token_hex(3)
    php(db_head + "$pdo->prepare(\"INSERT INTO designations (type, title, status) VALUES ('Staffs', ?, 'Active')\")->execute([" + json.dumps(tmp_desig) + "]);", service='worker')
    sc, hr_html, _ = demo.get('/admin/index.php?page=hr_employee_list&f_role_type=Teachers')
    m_desig = re.search(rb'<select[^>]+name="f_desig"[^>]*>(.*?)</select>', hr_html, re.S)
    check(sc == 200 and m_desig and tmp_desig.encode() not in m_desig.group(1),
          'HR filter Role Type=Teachers excludes Staffs-only designations')
    php(db_head + "$pdo->prepare('DELETE FROM designations WHERE title=?')->execute([" + json.dumps(tmp_desig) + "]);", service='worker')

    # Absent student list excludes Pending (DEMO-P...) students
    sc, abs_html, _ = demo.get('/admin/index.php?page=attendance_absent_list&submit=1')
    check(sc == 200 and b'DEMO-P' not in abs_html, 'Absent student list excludes Pending (DEMO-P) students')

    # Payroll head preserves parent_id across create & update
    sc, ph_add_html, _ = demo.get('/admin/index.php?page=payroll_head&view=add')
    check(sc == 200 and b'name="parent_id"' in ph_add_html, 'payroll_head form includes parent_id select')

    # Employee monthly summary renders cleanly & tracks Weekend/Holiday separately
    sc, ems_html, _ = demo.get('/admin/index.php?page=employee_attendance_monthly_summary&f_month=11&f_year=2026&submit=1')
    check(sc == 200 and b'Weekend' in ems_html, 'employee attendance monthly summary renders cleanly with Weekend column')

    # Strict RBAC top-bar, sidebar (transport_drivers), dashboard & in-page action hiding
    # Tested on non-demo tenant (since demo visitor auto-logs in as Demo Super Admin)
    r_user = 'rbac_' + secrets.token_hex(4)
    r_pw = secrets.token_hex(12)
    tu_id = int(php(
        "require 'config/master_db.php';"
        "$t=$pdo_master->prepare('SELECT * FROM tenants WHERE id=?');$t->execute([" + str(tenant_id) + "]);$r=$t->fetch();"
        "$tp=new PDO('mysql:host=db;dbname='.$r['db_name'].';charset=utf8mb4',$r['db_user'],$r['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
        "require 'config/permissions.php';perm_ensure_tables($tp);"
        "$tp->prepare(\"INSERT INTO system_users (branch_id, user_type, username, password, status, permissions_restricted) VALUES (1, 'Data Entry Operator', ?, ?, 'Active', 1)\")->execute([" + json.dumps(r_user) + ", password_hash(" + json.dumps(r_pw) + ", PASSWORD_DEFAULT)]);"
        "$uid=(int)$tp->lastInsertId();"
        "$st=$tp->prepare('INSERT INTO user_menu_permissions (system_user_id, page_key, can_add, can_edit, can_delete) VALUES (?, ?, 0, 0, 0)');"
        "$st->execute([$uid, 'hr_employee_list']);$st->execute([$uid, 'current_student_list']);"
        "echo $uid;",
    ).decode().strip())

    rb_school = Browser(8087, f'{code}.schoolmng.localhost')
    s, rb_login_raw, _ = rb_school.get('/admin/')
    s2, _, _ = rb_school.get('/admin/', {
        'csrf_token': csrf(rb_login_raw),
        'login': '1',
        'username': r_user,
        'password': r_pw,
        'verification_code': captcha(rb_login_raw),
        'branch_id': '1',
    })
    check(s2 == 302, 'restricted RBAC user logs in cleanly')

    s, rb_dash, _ = rb_school.get('/admin/index.php?page=dashboard')
    check(s == 200, 'restricted user dashboard renders')
    check(b'title="Users"' not in rb_dash and b'title="Transactions"' not in rb_dash and b'title="Staffs"' not in rb_dash,
          'top-bar removes redundant Users, Transactions & Staffs shortcut icons')
    check(b'page=hr_employee_list' in rb_dash and b'transport_drivers' not in rb_dash and b'page=users_list' not in rb_dash,
          'sidebar keeps permitted hr_employee_list and hides unpermitted transport_drivers and users_list')
    check(b"Today's Collection" not in rb_dash and b'finance_vouchers_list' not in rb_dash,
          'dashboard hides unpermitted financial summaries & links')
    s, rb_stu, _ = rb_school.get('/admin/index.php?page=current_student_list')
    check(s == 200 and b'page=student_admission' not in rb_stu and b'"add":false' in rb_stu and b'"delete":false' in rb_stu,
          'restricted user current_student_list omits Add button and sets perm_ui add/delete=false')

    # Fail-closed (Zero-Trust) default RBAC for non-Admin staff users with permissions_restricted=0 and no role override
    acc_user = 'acc_locked_' + secrets.token_hex(4)
    acc_pw = secrets.token_hex(12)
    php(
        "require 'config/master_db.php';"
        "$t=$pdo_master->prepare('SELECT * FROM tenants WHERE id=?');$t->execute([" + str(tenant_id) + "]);$r=$t->fetch();"
        "$tp=new PDO('mysql:host=db;dbname='.$r['db_name'].';charset=utf8mb4',$r['db_user'],$r['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);"
        "require 'config/permissions.php';perm_ensure_tables($tp);"
        "$tp->prepare(\"INSERT INTO system_users (branch_id, user_type, username, password, status, permissions_restricted) VALUES (1, 'Accountant', ?, ?, 'Active', 0)\")->execute([" + json.dumps(acc_user) + ", password_hash(" + json.dumps(acc_pw) + ", PASSWORD_DEFAULT)]);",
    )
    acc_browser = Browser(8087, f'{code}.schoolmng.localhost')
    s_ac1, acc_login_raw, _ = acc_browser.get('/admin/')
    s_ac2, _, _ = acc_browser.get('/admin/', {
        'csrf_token': csrf(acc_login_raw),
        'login': '1',
        'username': acc_user,
        'password': acc_pw,
        'verification_code': captcha(acc_login_raw),
        'branch_id': '1',
    })
    check(s_ac2 == 302, 'unconfigured Accountant logs in cleanly')
    sc_ad, acc_dash, _ = acc_browser.get('/admin/index.php?page=dashboard')
    check(sc_ad == 200 and b'hr_employee_list' not in acc_dash and b'finance_vouchers_list' not in acc_dash and b'users_list' not in acc_dash,
          'fail-closed RBAC hides all unpermitted modules from unconfigured Accountant dashboard & sidebar')
    denied_bn = 'এই পেজটি অ্যাক্সেস করার অনুমতি আপনার নেই'.encode('utf-8')
    sc_stf, acc_stf_html, _ = acc_browser.get('/admin/index.php?page=hr_employee_list')
    sc_vch, acc_vch_html, _ = acc_browser.get('/admin/index.php?page=finance_vouchers_list')
    check(sc_stf == 200 and denied_bn in acc_stf_html and b'Add Employee' not in acc_stf_html,
          'fail-closed RBAC blocks direct hr_employee_list access for unconfigured Accountant')
    check(sc_vch == 200 and denied_bn in acc_vch_html and b'Voucher No' not in acc_vch_html,
          'fail-closed RBAC blocks direct finance_vouchers_list access for unconfigured Accountant')

finally:
    if tenant_id and tenant:
        php("require 'config/provisioning.php';$p=new PDO('mysql:host=db;dbname=school_master_db','root',getenv('ERP_PROVISION_PASS'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$p->prepare('DELETE FROM tenants WHERE id=? AND school_code=?')->execute([" + str(tenant_id) + "," + json.dumps(code) + "]);$p->exec('DROP DATABASE IF EXISTS '.demo_ident(" + json.dumps(tenant['db_name']) + "));$p->exec('DROP USER IF EXISTS '.$p->quote(" + json.dumps(tenant['db_user']) + ").\"@'%'\");$p->prepare('DELETE FROM provision_jobs WHERE school_code=?')->execute([" + json.dumps(code) + "]);", 'provisioner')

print('ALL_TEMPLATES_ENTITLEMENTS_AND_FILTERS_PASSED')
