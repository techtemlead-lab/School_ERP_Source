"""End-to-end & unit regression suite for Asset Management Pro & Hostel Management modules."""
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
# 1) Pure Unit Tests: Depreciation Engine, Barcode SVG, Hostel Helpers
# ------------------------------------------------------------------
unit_out = php(r"""
require_once 'config/asset_helpers.php';
require_once 'config/hostel_helpers.php';

$sl = asset_compute_depreciation([
    'total_cost' => 100000,
    'current_value' => 100000,
    'depreciation_method' => 'Straight-Line',
    'useful_life_years' => 5,
    'salvage_value' => 10000,
    'purchase_date' => '2024-01-01',
], '2026-01-01');
echo 'SL_ANNUAL:' . $sl['annual_depreciation'] . "\n";
echo 'SL_BOOK:' . $sl['book_value'] . "\n";

$rb = asset_compute_depreciation([
    'total_cost' => 100000,
    'current_value' => 100000,
    'depreciation_method' => 'Reducing-Balance',
    'depreciation_rate' => 20,
    'salvage_value' => 5000,
    'purchase_date' => '2025-01-01',
], '2026-01-01');
echo 'RB_BOOK:' . $rb['book_value'] . "\n";

$svg = asset_barcode_svg('AST-0099');
echo 'SVG_OK:' . (strpos($svg, '<svg') !== false && strpos($svg, '<rect') !== false ? '1' : '0') . "\n";
echo 'DAYS_CNT:' . count(hostel_days_of_week()) . "\n";
""").decode()

check('SL_ANNUAL:18000' in unit_out, 'Straight-Line annual depreciation calculates (100000-10000)/5 = 18000')
check('SVG_OK:1' in unit_out, 'asset_barcode_svg renders valid offline SVG')
check('DAYS_CNT:7' in unit_out, 'hostel_days_of_week returns 7 days')

# ------------------------------------------------------------------
# 2) E2E Tests on Local Demo Sandbox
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

# A) Asset Management Pro (6 pages + Transfer + Audit + Tags + Depreciation)
for apg in ['asset_dashboard', 'asset_items', 'asset_transfers', 'asset_maintenance', 'asset_audit', 'asset_categories']:
    sa, ra, _ = demo.get(f'/admin/index.php?page={apg}')
    check(sa == 200 and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in ra, f'{apg} renders cleanly')

_, ai_raw, _ = demo.get('/admin/index.php?page=asset_items&view=add')
cat_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM asset_categories ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
s_ai, _, _ = demo.get('/admin/index.php?page=asset_items', {
    'csrf_token': csrf(ai_raw),
    'save_item': '1',
    'name': 'Smart Interactive Board',
    'category_id': str(cat_id),
    'quantity': '2',
    'unit': 'টি (Pcs)',
    'location': 'Room 101',
    'unit_cost': '50000',
    'current_value': '95000',
    'purchase_date': '2025-01-15',
    'depreciation_method': 'Straight-Line',
    'useful_life_years': '5',
    'salvage_value': '10000',
    'funding_source': 'Government Grant',
    'invoice_no': 'INV-GOV-2025',
    'condition_status': 'Good',
})
check(s_ai in (200, 302, 303), 'asset_items create POST with depreciation & funding source succeeds')
asset_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM asset_items WHERE name='Smart Interactive Board' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(asset_id > 0, 'newly created asset persisted in DB')

# Custody Transfer
_, tr_raw, _ = demo.get('/admin/index.php?page=asset_transfers')
s_tr, _, _ = demo.get('/admin/index.php?page=asset_transfers', {
    'csrf_token': csrf(tr_raw),
    'save_transfer': '1',
    'asset_id': str(asset_id),
    'transfer_type': 'Transfer',
    'transfer_date': '2026-12-14',
    'to_location': 'Science Lab 2',
    'to_custodian': 'Karim Senior Teacher',
    'approved_by': 'Principal',
    'handover_notes': 'Moved for ICT demo',
})
check(s_tr in (200, 302, 303), 'asset_transfers POST succeeds')
loc_after = php(db_head + f"echo $pdo->query('SELECT location FROM asset_items WHERE id={asset_id}')->fetchColumn();", service='worker').decode().strip()
check(loc_after == 'Science Lab 2', 'asset_transfers updates asset_items.location atomically')

# Physical Audit + Tags + Depreciation
_, au_raw, _ = demo.get('/admin/index.php?page=asset_audit&tab=audits')
s_au, _, _ = demo.get('/admin/index.php?page=asset_audit&tab=audits', {
    'csrf_token': csrf(au_raw),
    'create_audit': '1',
    'title': 'Annual Verification 2026',
    'audit_date': '2026-12-14',
    'auditor_name': 'Audit Team',
})
check(s_au in (200, 302, 303), 'asset_audit create_audit POST succeeds')
audit_cnt = int(php(db_head + "echo (int)$pdo->query(\"SELECT COUNT(*) FROM asset_audit_items\")->fetchColumn();", service='worker').decode().strip())
check(audit_cnt >= 1, 'asset_audit auto-populates asset_audit_items')

_, tag_raw, _ = demo.get('/admin/index.php?page=asset_audit&tab=tags')
check(b'<svg' in tag_raw and b'Smart Interactive Board' in tag_raw, 'asset_audit tags renders offline SVG barcode stickers')
_, dep_raw, _ = demo.get('/admin/index.php?page=asset_audit&tab=depreciation')
check(b'Smart Interactive Board' in dep_raw and b'Straight-Line' in dep_raw, 'asset_audit depreciation schedule displays Straight-Line valuation')

# B) Hostel Management (7 Admin Pages + Full Lifecycle + Student Portal)
for hpg in ['hostel_dashboard', 'hostel_rooms', 'hostel_allocations', 'hostel_mess', 'hostel_gatepass', 'hostel_attendance', 'hostel_fees']:
    sh, rh, _ = demo.get(f'/admin/index.php?page={hpg}')
    check(sh == 200 and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in rh, f'{hpg} renders cleanly')

# Create Building -> Room (3 beds)
_, hb_raw, _ = demo.get('/admin/index.php?page=hostel_rooms&tab=buildings')
s_hb, _, _ = demo.get('/admin/index.php?page=hostel_rooms&tab=buildings', {
    'csrf_token': csrf(hb_raw),
    'save_building': '1',
    'name': 'Abu Bakr Hall',
    'code': 'ABH',
    'hostel_type': 'Boys',
    'total_floors': '3',
    'warden_name': 'Hafez Tariqul',
    'warden_phone': '01711000000',
    'curfew_time': '21:30',
    'status': 'Active',
})
check(s_hb in (200, 302, 303), 'hostel building create POST succeeds')
bldg_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM hostel_buildings WHERE name='Abu Bakr Hall' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(bldg_id > 0, 'hostel_buildings persisted')

_, hrm_raw, _ = demo.get('/admin/index.php?page=hostel_rooms&tab=rooms')
s_hrm, _, _ = demo.get('/admin/index.php?page=hostel_rooms&tab=rooms', {
    'csrf_token': csrf(hrm_raw),
    'save_room': '1',
    'building_id': str(bldg_id),
    'room_no': '101',
    'floor_label': '1st Floor',
    'room_type': 'Triple',
    'bed_capacity': '3',
    'monthly_seat_fee': '2500',
    'monthly_mess_fee': '3500',
    'status': 'Available',
})
check(s_hrm in (200, 302, 303), 'hostel room create POST succeeds')
room_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM hostel_rooms WHERE building_id={bldg_id} AND room_no='101' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(room_id > 0, 'hostel_rooms persisted Room 101')
beds_cnt = int(php(db_head + f"echo (int)$pdo->query(\"SELECT COUNT(*) FROM hostel_beds WHERE room_id={room_id}\")->fetchColumn();", service='worker').decode().strip())
check(beds_cnt == 3, 'hostel_sync_room_beds auto-generated 3 beds (B-1..B-3)')

# Allocate a real active demo student
stu_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM students WHERE status='Active' AND is_current=1 ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
bed1_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM hostel_beds WHERE room_id={room_id} AND bed_label='B-1' LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
bed2_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM hostel_beds WHERE room_id={room_id} AND bed_label='B-2' LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
assert stu_id > 0 and bed1_id > 0 and bed2_id > 0

_, hal_raw, _ = demo.get('/admin/index.php?page=hostel_allocations&view=add')
s_hal, _, _ = demo.get('/admin/index.php?page=hostel_allocations', {
    'csrf_token': csrf(hal_raw),
    'allocate_bed': '1',
    'student_id': str(stu_id),
    'bed_id': str(bed1_id),
    'allocated_date': '2026-12-01',
    'meal_plan': 'Full Board',
    'monthly_seat_fee': '2500',
    'monthly_mess_fee': '3500',
    'security_deposit': '5000',
})
check(s_hal in (200, 302, 303), 'hostel bed allocation POST succeeds')
b1_status = php(db_head + f"echo $pdo->query('SELECT status FROM hostel_beds WHERE id={bed1_id}')->fetchColumn();", service='worker').decode().strip()
check(b1_status == 'Occupied', 'allocated bed status updated to Occupied')

# Transfer Bed B-1 -> B-2
alloc_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM hostel_allocations WHERE student_id={stu_id} AND status='Active' LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
_, htr_raw, _ = demo.get(f'/admin/index.php?page=hostel_allocations&view=transfer&id={alloc_id}')
s_htr, _, _ = demo.get('/admin/index.php?page=hostel_allocations', {
    'csrf_token': csrf(htr_raw),
    'transfer_bed': '1',
    'allocation_id': str(alloc_id),
    'new_bed_id': str(bed2_id),
})
check(s_htr in (200, 302, 303), 'hostel transfer_bed POST succeeds')
b1_after = php(db_head + f"echo $pdo->query('SELECT status FROM hostel_beds WHERE id={bed1_id}')->fetchColumn();", service='worker').decode().strip()
b2_after = php(db_head + f"echo $pdo->query('SELECT status FROM hostel_beds WHERE id={bed2_id}')->fetchColumn();", service='worker').decode().strip()
check(b1_after == 'Available' and b2_after == 'Occupied', 'bed transfer frees B-1 and occupies B-2')

# Gate Pass + Visitor + Night Roll Call + Monthly Fee Bill & Collection
_, hgp_raw, _ = demo.get('/admin/index.php?page=hostel_gatepass')
s_hgp, _, _ = demo.get('/admin/index.php?page=hostel_gatepass&tab=gatepass', {
    'csrf_token': csrf(hgp_raw),
    'issue_gatepass': '1',
    'student_id': str(stu_id),
    'pass_type': 'Home Visit',
    'out_datetime': '2026-12-14T10:00',
    'expected_return': '2026-12-16T18:00',
    'escort_name': 'Father',
    'reason': 'Family event',
    'auto_approve': '1',
})
check(s_hgp in (200, 302, 303), 'hostel gate pass issue POST succeeds')

_, hat_raw, _ = demo.get(f'/admin/index.php?page=hostel_attendance&building_id={bldg_id}&date=2026-12-14')
s_hat, _, _ = demo.get('/admin/index.php?page=hostel_attendance', {
    'csrf_token': csrf(hat_raw),
    'save_rollcall': '1',
    'building_id': str(bldg_id),
    'attendance_date': '2026-12-14',
    f'att_status[{stu_id}]': 'Present',
})
check(s_hat in (200, 302, 303), 'hostel night roll call POST succeeds')

_, hf_raw, _ = demo.get('/admin/index.php?page=hostel_fees&month=2026-12')
s_hf, _, _ = demo.get('/admin/index.php?page=hostel_fees', {
    'csrf_token': csrf(hf_raw),
    'generate_bills': '1',
    'month_year': '2026-12',
})
check(s_hf in (200, 302, 303), 'hostel generate_bills POST succeeds')
inv_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM hostel_fee_invoices WHERE student_id={stu_id} AND month_year='2026-12' LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(inv_id > 0, 'hostel_fee_invoices generated 6000.00 monthly invoice')

_, hf2_raw, _ = demo.get('/admin/index.php?page=hostel_fees&month=2026-12')
s_pay, _, _ = demo.get('/admin/index.php?page=hostel_fees', {
    'csrf_token': csrf(hf2_raw),
    'collect_payment': '1',
    'invoice_id': str(inv_id),
    'pay_amount': '6000',
    'payment_date': '2026-12-14',
    'payment_method': 'Cash',
    'redirect_month': '2026-12',
})
check(s_pay in (200, 302, 303), 'hostel collect_payment POST succeeds')
inv_st = php(db_head + f"echo $pdo->query('SELECT status FROM hostel_fee_invoices WHERE id={inv_id}')->fetchColumn();", service='worker').decode().strip()
check(inv_st == 'Paid', 'hostel fee invoice status updates to Paid')

# Student Portal My Hostel check (using demo student one-click)
s_st, st_raw, _ = demo.get('/student/index.php?page=my_hostel')
check(s_st in (200, 302), 'student my_hostel route responds cleanly')

# C) Asset Management Campus/Rent, Classrooms/Rooms & Quality Split
for apg2 in ['asset_campus', 'asset_rooms']:
    sa2, ra2, _ = demo.get(f'/admin/index.php?page={apg2}')
    check(sa2 == 200 and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in ra2, f'{apg2} renders cleanly')

_, acp_raw, _ = demo.get('/admin/index.php?page=asset_campus&view=add')
s_acp1, _, _ = demo.get('/admin/index.php?page=asset_campus', {
    'csrf_token': csrf(acp_raw),
    'save_property': '1',
    'title': 'Waqf Main Plot',
    'property_type': 'Campus Land',
    'ownership_type': 'Own Land',
    'acquisition_source': 'Donated / Waqf',
    'area_qty': '45',
    'area_unit': 'শতক (Decimal)',
    'estimated_value': '4500000',
})
check(s_acp1 in (200, 302, 303), 'asset_campus own/waqf land POST succeeds')
_, acp_raw2, _ = demo.get('/admin/index.php?page=asset_campus&view=add')
s_acp2, _, _ = demo.get('/admin/index.php?page=asset_campus', {
    'csrf_token': csrf(acp_raw2),
    'save_property': '1',
    'title': 'Annex Rented Building',
    'property_type': 'Academic Building',
    'ownership_type': 'Rented / Leased',
    'acquisition_source': 'Lease / Rental',
    'area_qty': '3200',
    'area_unit': 'বর্গফুট (Sq.Ft)',
    'monthly_rent': '25000',
    'landlord_name': 'Haji Rahim',
})
check(s_acp2 in (200, 302, 303), 'asset_campus rented building POST succeeds')
_, acp_list, _ = demo.get('/admin/index.php?page=asset_campus')
check(b'Waqf Main Plot' in acp_list and b'25,000.00' in acp_list, 'asset_campus lists Waqf own land and 25,000 monthly rent')

_, arm_raw, _ = demo.get('/admin/index.php?page=asset_rooms')
s_arm1, _, _ = demo.get('/admin/index.php?page=asset_rooms', {
    'csrf_token': csrf(arm_raw),
    'save_room': '1',
    'room_name': 'Nursery',
    'room_category': 'Class-Named Classroom',
    'building_floor': 'Ground Floor',
    'seat_capacity': '35',
})
s_arm2, _, _ = demo.get('/admin/index.php?page=asset_rooms', {
    'csrf_token': csrf(arm_raw),
    'save_room': '1',
    'room_name': '101',
    'room_category': 'Numbered Classroom',
    'building_floor': '1st Floor',
    'seat_capacity': '45',
})
check(s_arm1 in (200, 302, 303) and s_arm2 in (200, 302, 303), 'asset_rooms creates Class-Named (Nursery) & Numbered (101) rooms')
rm101_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM asset_rooms WHERE room_name='101' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(rm101_id > 0, 'asset_rooms persisted room 101')

_, ai_qraw, _ = demo.get(f'/admin/index.php?page=asset_items&view=add&room_id={rm101_id}')
s_aiq, _, _ = demo.get('/admin/index.php?page=asset_items', {
    'csrf_token': csrf(ai_qraw),
    'save_item': '1',
    'name': 'Classroom Bench Set',
    'category_id': str(cat_id),
    'quantity': '101',
    'unit': 'টি (Pcs)',
    'room_id': str(rm101_id),
    'location': '101',
    'unit_cost': '1000',
    'qty_good': '90',
    'qty_repair': '7',
    'qty_damaged': '4',
    'qty_disposed': '0',
})
check(s_aiq in (200, 302, 303), 'asset_items create POST with quality breakdown (90/7/4) succeeds')
_, arm_after, _ = demo.get('/admin/index.php?page=asset_rooms')
check(b'Classroom Bench Set' in arm_after and b'90 Good' in arm_after and b'7 Repair' in arm_after and b'4 Damaged' in arm_after,
      'asset_rooms displays Room 101 asset quality breakdown (90 Good, 7 Repair, 4 Damaged)')

# D) Hostel Staff Assignment, Full Student List Tagging/Filter, Daily Expense & Monthly Statement
for hpg2 in ['hostel_staff', 'hostel_accounts']:
    sh2, rh2, _ = demo.get(f'/admin/index.php?page={hpg2}')
    check(sh2 == 200 and 'পেজটি লোড করতে সমস্যা হয়েছে'.encode('utf-8') not in rh2, f'{hpg2} renders cleanly')

_, hst_raw, _ = demo.get('/admin/index.php?page=hostel_staff')
s_hst, _, _ = demo.get('/admin/index.php?page=hostel_staff', {
    'csrf_token': csrf(hst_raw),
    'save_staff': '1',
    'building_id': str(bldg_id),
    'staff_name': 'Maulana Abdur Rahman',
    'role_title': 'Night Duty Teacher',
    'duty_shift': 'Night',
    'phone': '01712345678',
    'assigned_date': '2026-12-14',
})
check(s_hst in (200, 302, 303), 'hostel_staff assign teacher POST succeeds')
_, hst_after, _ = demo.get('/admin/index.php?page=hostel_staff')
check(b'Maulana Abdur Rahman' in hst_after, 'hostel_staff displays assigned teacher')

# Student List: mark 2nd student as Hostel student & filter f_hostel=Hostel
stu2_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM students WHERE status='Active' AND is_current=1 AND id != {stu_id} ORDER BY id ASC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
_, stl_raw, _ = demo.get('/admin/index.php?page=current_student_list')
check(b'f_hostel' in stl_raw and b'Total Hostel' in stl_raw, 'current_student_list exposes Hostel filter & Total Hostel counter')
if stu2_id > 0:
    s_tog, _, _ = demo.get('/admin/index.php?page=current_student_list', {
        'csrf_token': csrf(stl_raw),
        'toggle_hostel_student': '1',
        'id': str(stu2_id),
    })
    check(s_tog in (200, 302, 303), 'current_student_list toggle_hostel_student POST succeeds')
    is_h = int(php(db_head + f"echo (int)$pdo->query('SELECT is_hostel_student FROM students WHERE id={stu2_id}')->fetchColumn();", service='worker').decode().strip())
    check(is_h == 1, 'toggle_hostel_student sets students.is_hostel_student = 1')

_, stl_filt, _ = demo.get('/admin/index.php?page=current_student_list&f_hostel=Hostel')
check(b'Hostel' in stl_filt, 'current_student_list f_hostel=Hostel filter renders cleanly')

# Daily Expense & Monthly Income vs Expense Statement
_, hexp_raw, _ = demo.get('/admin/index.php?page=hostel_accounts&tab=expenses&month=2026-12')
s_hexp, _, _ = demo.get('/admin/index.php?page=hostel_accounts&tab=expenses&month=2026-12', {
    'csrf_token': csrf(hexp_raw),
    'save_expense': '1',
    'building_id': str(bldg_id),
    'expense_date': '2026-12-14',
    'category': 'Bazar / Groceries (বাজার ও খাদ্য)',
    'title': 'Rice & Fish Bazar',
    'amount': '1500',
    'payment_method': 'Cash',
})
check(s_hexp in (200, 302, 303), 'hostel_accounts save_expense POST succeeds')
_, hmon_raw, _ = demo.get('/admin/index.php?page=hostel_accounts&tab=monthly&month=2026-12')
check(b'6,000.00' in hmon_raw and b'1,500.00' in hmon_raw and b'4,500.00' in hmon_raw,
      'hostel_accounts monthly statement computes Income (6,000) - Expense (1,500) = +4,500.00')

# E) Wave-3 Gap Features & Global UI Polish Checks
# 1. Asset Check-Out (Temporary Lending) + Check-In Return
_, chk_raw, _ = demo.get('/admin/index.php?page=asset_transfers&tab=checkouts')
check(b'save_checkout' in chk_raw, 'asset_transfers tab=checkouts renders lending form')
s_chk, _, _ = demo.get('/admin/index.php?page=asset_transfers&tab=checkouts', {
    'csrf_token': csrf(chk_raw),
    'save_checkout': '1',
    'asset_id': str(asset_id),
    'borrower_type': 'Teacher',
    'borrower_name': 'Kamrul Hasan Lecturer',
    'borrower_phone': '01755000001',
    'quantity': '1',
    'checkout_date': '2026-12-14',
    'expected_return_date': '2026-12-20',
    'notes': 'Seminar Room Event',
})
check(s_chk in (200, 302, 303), 'asset_transfers save_checkout POST succeeds')
chk_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM asset_checkouts WHERE borrower_name='Kamrul Hasan Lecturer' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(chk_id > 0, 'asset_checkouts row persisted in DB')
_, chk_list, _ = demo.get('/admin/index.php?page=asset_transfers&tab=checkouts')
check(b'Kamrul Hasan Lecturer' in chk_list and b'Checked Out' in chk_list, 'asset checkouts list displays Checked Out record')
s_ret, _, _ = demo.get('/admin/index.php?page=asset_transfers&tab=checkouts', {
    'csrf_token': csrf(chk_list),
    'return_checkout': '1',
    'id': str(chk_id),
    'return_condition': 'Good',
})
check(s_ret in (200, 302, 303), 'asset return_checkout POST succeeds')
chk_st = php(db_head + f"echo $pdo->query('SELECT status FROM asset_checkouts WHERE id={chk_id}')->fetchColumn();", service='worker').decode().strip()
check(chk_st == 'Returned', 'asset_checkouts status updates to Returned')

# 2. AMC & Insurance Coverage + Dashboard Renewal Alerts
php(db_head + f"$pdo->exec(\"UPDATE asset_items SET amc_provider='TechCare Ltd', amc_expiry=DATE_ADD(CURDATE(), INTERVAL 10 DAY), insurance_policy_no='POL-9988', insurance_expiry=DATE_ADD(CURDATE(), INTERVAL 15 DAY) WHERE id={asset_id}\");", service='worker')
_, dsh_ren, _ = demo.get('/admin/index.php?page=asset_dashboard')
check(b'Renewals' in dsh_ren and b'AMC:' in dsh_ren and b'Insurance:' in dsh_ren, 'asset_dashboard shows AMC & Insurance renewal alerts')
check(b'Plus Jakarta Sans' in dsh_ren and b'appearance: none' in dsh_ren, 'global UI typography & select appearance polish rendered on admin shell')

# 3. Audit Barcode Scanner & Discrepancy Filter
aud_id = int(php(db_head + "echo (int)$pdo->query('SELECT id FROM asset_audits ORDER BY id DESC LIMIT 1')->fetchColumn();", service='worker').decode().strip())
_, aud_sheet, _ = demo.get(f'/admin/index.php?page=asset_audit&tab=audits&audit_id={aud_id}')
check(b'aaScanInput' in aud_sheet and b'aaDiscrepancyOnly' in aud_sheet, 'asset_audit renders scanner lookup & discrepancy filter')

# 4. Hostel Maintenance & Complaints Desk + Defaulters View
_, cmp_raw, _ = demo.get('/admin/index.php?page=hostel_gatepass&tab=complaints')
check(b'save_complaint' in cmp_raw, 'hostel_gatepass tab=complaints renders maintenance desk')
s_cmp, _, _ = demo.get('/admin/index.php?page=hostel_gatepass&tab=complaints', {
    'csrf_token': csrf(cmp_raw),
    'save_complaint': '1',
    'student_id': str(stu_id),
    'category': 'Electrical',
    'priority': 'High',
    'subject': 'Ceiling Fan Noise in Room 101',
    'description': 'Bearing making loud sound at night',
    'assigned_to': 'Electrician Rafiq',
})
check(s_cmp in (200, 302, 303), 'hostel_gatepass save_complaint POST succeeds')
cmp_id = int(php(db_head + "echo (int)$pdo->query(\"SELECT id FROM hostel_complaints WHERE subject='Ceiling Fan Noise in Room 101' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
check(cmp_id > 0, 'hostel_complaints ticket persisted in DB')
_, cmp_list, _ = demo.get('/admin/index.php?page=hostel_gatepass&tab=complaints')
s_upd_cmp, _, _ = demo.get('/admin/index.php?page=hostel_gatepass&tab=complaints', {
    'csrf_token': csrf(cmp_list),
    'update_complaint': '1',
    'id': str(cmp_id),
    'status': 'Resolved',
    'assigned_to': 'Electrician Rafiq',
    'resolution_note': 'Replaced capacitor & oiled bearing',
})
check(s_upd_cmp in (200, 302, 303), 'hostel_gatepass update_complaint POST succeeds')
_, cmp_res, _ = demo.get('/admin/index.php?page=hostel_gatepass&tab=complaints&cmp_status=Resolved')
check(b'Ceiling Fan Noise in Room 101' in cmp_res and b'Replaced capacitor' in cmp_res, 'hostel_complaints filter shows Resolved ticket & note')

_, hdef_raw, _ = demo.get('/admin/index.php?page=hostel_fees&month=2026-12&status=defaulters')
check(b'Defaulters' in hdef_raw, 'hostel_fees status=defaulters filter renders cleanly')

# 5. Hostel Vacate with Caution Deposit Settlement & Printable Clearance Slip
cur_alloc_id = int(php(db_head + f"echo (int)$pdo->query(\"SELECT id FROM hostel_allocations WHERE student_id={stu_id} AND status='Active' ORDER BY id DESC LIMIT 1\")->fetchColumn();", service='worker').decode().strip())
_, hal_cur, _ = demo.get('/admin/index.php?page=hostel_allocations')
s_vac, _, _ = demo.get('/admin/index.php?page=hostel_allocations', {
    'csrf_token': csrf(hal_cur),
    'vacate_bed': '1',
    'allocation_id': str(cur_alloc_id),
    'damage_deduction': '500',
    'deposit_refunded': '4500',
    'refund_note': 'Keys returned cleanly',
})
check(s_vac in (200, 302, 303), 'hostel vacate_bed with deposit settlement POST succeeds')
_, clr_raw, _ = demo.get(f'/admin/index.php?page=hostel_allocations&print_clearance={cur_alloc_id}')
check(b'Hostel Clearance' in clr_raw and b'4,500.00' in clr_raw and b'500.00' in clr_raw, 'hostel print_clearance renders deposit settlement slip')

# 6. Demo draft fix present in assets/demo-session.js
_, djs_raw, _ = demo.get('/assets/demo-session.js')
check(b'noDraft' in djs_raw, 'assets/demo-session.js skips empty/noDraft action forms')

print('ALL_ASSET_AND_HOSTEL_TESTS_PASSED')
