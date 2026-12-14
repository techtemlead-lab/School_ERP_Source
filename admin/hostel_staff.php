<?php
// admin/hostel_staff.php - Hostel Management > Staff, Teachers & Wardens Assignment
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hs_msg = $_SESSION['hs_msg'] ?? '';
$hs_err = $_SESSION['hs_err'] ?? '';
unset($_SESSION['hs_msg'], $_SESSION['hs_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_staff', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_staff', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_staff', 'delete');
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hs_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=hostel_staff');
        exit();
    }

    if (isset($_POST['save_staff'])) {
        $id        = (int) ($_POST['id'] ?? 0);
        $bldgId    = (int) ($_POST['building_id'] ?? 0) ?: null;
        $empId     = (int) ($_POST['employee_id'] ?? 0) ?: null;
        $staffName = trim((string) ($_POST['staff_name'] ?? ''));
        $roleTitle = (string) ($_POST['role_title'] ?? 'Night Duty Teacher');
        $dutyShift = (string) ($_POST['duty_shift'] ?? 'Full-Time Residential');
        $phone     = trim((string) ($_POST['phone'] ?? ''));
        $assDate   = trim((string) ($_POST['assigned_date'] ?? date('Y-m-d')));
        $remarks   = trim((string) ($_POST['remarks'] ?? ''));
        $status    = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if (!in_array($roleTitle, hostel_staff_roles(), true)) { $roleTitle = 'Night Duty Teacher'; }
        if (!in_array($dutyShift, hostel_duty_shifts(), true)) { $dutyShift = 'Full-Time Residential'; }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $assDate)) { $assDate = date('Y-m-d'); }

        if ($empId && $staffName === '') {
            $stE = $pdo->prepare("SELECT name, mobile FROM employees WHERE id = ?");
            $stE->execute([$empId]);
            if ($er = $stE->fetch(PDO::FETCH_ASSOC)) {
                $staffName = (string) $er['name'];
                if ($phone === '') { $phone = (string) ($er['mobile'] ?? ''); }
            }
        }

        if (($id > 0 && !$canEdit) || ($id === 0 && !$canAdd)) {
            $_SESSION['hs_err'] = 'হোস্টেল দায়িত্বশীল সংরক্ষণের অনুমতি নেই।';
        } elseif ($staffName === '') {
            $_SESSION['hs_err'] = 'শিক্ষক বা স্টাফ নির্বাচন/নাম লিখুন।';
        } else {
            $bid = branch_id_for_insert();
            if ($id > 0) {
                $ex = hostel_scoped_row($pdo, 'hostel_staff', $id);
                if (!$ex) {
                    $_SESSION['hs_err'] = 'রেকর্ড পাওয়া যায়নি।';
                } else {
                    $pdo->prepare(
                        "UPDATE hostel_staff SET building_id=?, employee_id=?, staff_name=?, role_title=?, duty_shift=?, phone=?, assigned_date=?, status=?, remarks=? WHERE id=?"
                    )->execute([
                        $bldgId, $empId, mb_substr($staffName, 0, 120), $roleTitle, $dutyShift, ($phone ?: null), $assDate, $status, ($remarks ?: null), $id
                    ]);
                    $_SESSION['hs_msg'] = 'হোস্টেল স্টাফ দায়িত্ব আপডেট হয়েছে।';
                }
            } else {
                $pdo->prepare(
                    "INSERT INTO hostel_staff (branch_id, building_id, employee_id, staff_name, role_title, duty_shift, phone, assigned_date, status, remarks)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, $bldgId, $empId, mb_substr($staffName, 0, 120), $roleTitle, $dutyShift, ($phone ?: null), $assDate, $status, ($remarks ?: null)
                ]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Hostel', 'Create', "হোস্টেল দায়িত্বশীল অ্যাসাইন করা হয়েছে: {$staffName} ({$roleTitle})");
                }
                $_SESSION['hs_msg'] = "{$staffName} ({$roleTitle}) কে হোস্টেলের দায়িত্বে অ্যাসাইন করা হয়েছে।";
            }
        }
        header('Location: index.php?page=hostel_staff');
        exit();
    } elseif (isset($_POST['toggle_staff'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $row = hostel_scoped_row($pdo, 'hostel_staff', $id);
        if ($row && $canEdit) {
            $next = $row['status'] === 'Active' ? 'Inactive' : 'Active';
            $pdo->prepare("UPDATE hostel_staff SET status=? WHERE id=?")->execute([$next, $id]);
            $_SESSION['hs_msg'] = "{$row['staff_name']} এখন {$next}।";
        }
        header('Location: index.php?page=hostel_staff');
        exit();
    } elseif (isset($_POST['delete_staff'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $row = hostel_scoped_row($pdo, 'hostel_staff', $id);
        if ($row && $canDelete) {
            $pdo->prepare("DELETE FROM hostel_staff WHERE id=?")->execute([$id]);
            $_SESSION['hs_msg'] = 'হোস্টেল দায়িত্ব তালিকা থেকে মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=hostel_staff');
        exit();
    }
}

// Filters & Data
$fBldg = (int) ($_GET['building_id'] ?? 0);
$fRole = trim((string) ($_GET['role_title'] ?? ''));

$wS = []; $pS = [];
branch_apply_filter($wS, $pS, 'hs.branch_id');
if ($fBldg > 0) { $wS[] = 'hs.building_id = ?'; $pS[] = $fBldg; }
if ($fRole !== '' && in_array($fRole, hostel_staff_roles(), true)) { $wS[] = 'hs.role_title = ?'; $pS[] = $fRole; }

$stList = $pdo->prepare(
    "SELECT hs.*, b.name AS building_name, e.type AS emp_type, d.title AS designation_title
     FROM hostel_staff hs
     LEFT JOIN hostel_buildings b ON b.id = hs.building_id
     LEFT JOIN employees e ON e.id = hs.employee_id
     LEFT JOIN designations d ON d.id = e.designation_id"
    . ($wS ? ' WHERE ' . implode(' AND ', $wS) : '')
    . " ORDER BY hs.status = 'Active' DESC, hs.role_title ASC, hs.staff_name ASC"
);
$stList->execute($pS);
$staffRows = $stList->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = [];
    foreach ($staffRows as $sr) {
        $rows[] = [$sr['staff_name'], $sr['role_title'], $sr['duty_shift'], $sr['building_name'] ?: 'All Hostels', $sr['phone'] ?? '', $sr['assigned_date'] ?? '', $sr['status']];
    }
    hostel_export_csv('hostel_staff_' . date('Y-m-d') . '.csv', ['Name', 'Hostel Role', 'Duty Shift', 'Assigned Building', 'Phone', 'Assigned Date', 'Status'], $rows);
}

$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'branch_id');
$stB = $pdo->prepare("SELECT id, name FROM hostel_buildings" . ($wB ? ' WHERE ' . implode(' AND ', $wB) : '') . " ORDER BY name ASC");
$stB->execute($pB);
$buildings = $stB->fetchAll(PDO::FETCH_ASSOC);

$employees = [];
try {
    $wE = ["e.status = 'Active'", "e.is_current = 1"]; $pE = [];
    branch_apply_filter($wE, $pE, 'e.branch_id');
    $stE = $pdo->prepare(
        "SELECT e.id, e.name, e.type, e.mobile, d.title AS designation
         FROM employees e LEFT JOIN designations d ON d.id = e.designation_id
         WHERE " . implode(' AND ', $wE) . " ORDER BY e.type ASC, e.name ASC LIMIT 250"
    );
    $stE->execute($pE);
    $employees = $stE->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$editRow = isset($_GET['edit_id']) ? hostel_scoped_row($pdo, 'hostel_staff', (int) $_GET['edit_id']) : null;
$d = $editRow ?: ['id' => 0, 'building_id' => 0, 'employee_id' => 0, 'staff_name' => '', 'role_title' => 'Night Duty Teacher', 'duty_shift' => 'Full-Time Residential', 'phone' => '', 'assigned_date' => date('Y-m-d'), 'remarks' => '', 'status' => 'Active'];

$activeCnt = 0; $teacherCnt = 0;
foreach ($staffRows as $sr) {
    if ($sr['status'] === 'Active') $activeCnt++;
    if (($sr['emp_type'] ?? '') === 'Teachers' || stripos((string) $sr['role_title'], 'Teacher') !== false || stripos((string) $sr['role_title'], 'Warden') !== false || stripos((string) $sr['role_title'], 'Tutor') !== false) {
        $teacherCnt++;
    }
}
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_staff', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hs_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hs_msg); ?></div><?php endif; ?>
    <?php if ($hs_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hs_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-user-tie text-success me-2"></i>Hostel Staff, Teachers &amp; Wardens</h5>
            <p class="text-muted mb-0" style="font-size:13px;">হোস্টেলের দায়িত্বে থাকা সকল শিক্ষক, ওয়ার্ডেন, হাউজ টিউটর, মেস সুপারভাইজার ও গার্ডদের দায়িত্ব বণ্টন করুন।</p>
        </div>
        <a href="index.php?page=hostel_staff&amp;export=csv" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-file-csv me-1"></i> Export CSV</a>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-md-4"><div class="hst-kpi p-3"><div class="hst-kpi-label">Total Assigned Staff</div><div class="fs-5 fw-bold text-primary mt-1"><?php echo count($staffRows); ?></div></div></div>
        <div class="col-md-4"><div class="hst-kpi p-3"><div class="hst-kpi-label">Active On Duty</div><div class="fs-5 fw-bold text-success mt-1"><?php echo $activeCnt; ?></div></div></div>
        <div class="col-md-4"><div class="hst-kpi p-3"><div class="hst-kpi-label">Teachers / Wardens / Tutors</div><div class="fs-5 fw-bold text-dark mt-1"><?php echo $teacherCnt; ?></div></div></div>
    </div>

    <?php if ($canAdd || ($editRow && $canEdit)): ?>
    <div class="border rounded-3 p-3 bg-light mb-3">
        <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-user-plus text-success me-1"></i> <?php echo $d['id'] > 0 ? 'Edit Hostel Duty Assignment' : 'Assign Teacher / Staff to Hostel'; ?></h6>
        <form method="POST" action="index.php?page=hostel_staff" class="row g-2">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">

            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Select Teacher / Employee (অথবা নিচে নাম লিখুন)</label>
                <select name="employee_id" id="hsEmpSel" class="form-select form-select-sm">
                    <option value="0">-- Manual / External Staff --</option>
                    <?php foreach ($employees as $em): ?>
                        <option value="<?php echo (int) $em['id']; ?>"
                                data-name="<?php echo hostel_e($em['name']); ?>"
                                data-phone="<?php echo hostel_e($em['mobile'] ?? ''); ?>"
                                <?php echo (int) ($d['employee_id'] ?? 0) === (int) $em['id'] ? 'selected' : ''; ?>>
                            <?php echo hostel_e($em['name'] . ' (' . $em['type'] . ($em['designation'] ? ' · ' . $em['designation'] : '') . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Staff / Teacher Name <span class="text-danger">*</span></label>
                <input type="text" name="staff_name" id="hsNameIn" class="form-control form-control-sm" required value="<?php echo hostel_e($d['staff_name']); ?>" placeholder="দায়িত্বশীলের নাম">
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Hostel Building</label>
                <select name="building_id" class="form-select form-select-sm">
                    <option value="0">All Hostels / General</option>
                    <?php foreach ($buildings as $b): ?>
                        <option value="<?php echo (int) $b['id']; ?>" <?php echo (int) ($d['building_id'] ?? 0) === (int) $b['id'] ? 'selected' : ''; ?>><?php echo hostel_e($b['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Hostel Role</label>
                <select name="role_title" class="form-select form-select-sm">
                    <?php foreach (hostel_staff_roles() as $rl): ?>
                        <option value="<?php echo hostel_e($rl); ?>" <?php echo $d['role_title'] === $rl ? 'selected' : ''; ?>><?php echo hostel_e($rl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Duty Shift</label>
                <select name="duty_shift" class="form-select form-select-sm">
                    <?php foreach (hostel_duty_shifts() as $ds): ?>
                        <option value="<?php echo hostel_e($ds); ?>" <?php echo $d['duty_shift'] === $ds ? 'selected' : ''; ?>><?php echo hostel_e($ds); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Phone</label>
                <input type="text" name="phone" id="hsPhoneIn" class="form-control form-control-sm" value="<?php echo hostel_e($d['phone']); ?>" placeholder="017...">
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Assigned Date</label>
                <input type="date" name="assigned_date" class="form-control form-control-sm" value="<?php echo hostel_e($d['assigned_date'] ?: date('Y-m-d')); ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Responsibilities / Remarks</label>
                <input type="text" name="remarks" class="form-control form-control-sm" value="<?php echo hostel_e($d['remarks']); ?>" placeholder="যেমন: ২য় তলার দায়িত্ব / নৈশ পড়াশোনা তদারকি">
            </div>

            <div class="col-md-2 d-flex align-items-end gap-1">
                <button type="submit" name="save_staff" class="btn btn-sm btn-success fw-bold w-100"><i class="fa-solid fa-floppy-disk me-1"></i> Save</button>
                <?php if ($d['id'] > 0): ?><a href="index.php?page=hostel_staff" class="btn btn-sm btn-outline-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <form method="GET" action="index.php" class="row g-2">
        <input type="hidden" name="page" value="hostel_staff">
        <div class="col-md-4">
            <select name="building_id" class="form-select form-select-sm">
                <option value="0">All Buildings</option>
                <?php foreach ($buildings as $b): ?><option value="<?php echo (int) $b['id']; ?>" <?php echo $fBldg === (int) $b['id'] ? 'selected' : ''; ?>><?php echo hostel_e($b['name']); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <select name="role_title" class="form-select form-select-sm">
                <option value="">All Roles</option>
                <?php foreach (hostel_staff_roles() as $rl): ?><option value="<?php echo hostel_e($rl); ?>" <?php echo $fRole === $rl ? 'selected' : ''; ?>><?php echo hostel_e($rl); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-success w-100"><i class="fa-solid fa-filter me-1"></i> Filter</button>
            <a href="index.php?page=hostel_staff" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left"></i></a>
        </div>
    </form>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Hostel Teachers, Wardens & Duty Staff', 'Total Assigned: ' . count($staffRows)); ?>
    <div class="d-flex justify-content-end mb-2 no-print"><?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?></div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light"><tr><th>#</th><th>Name</th><th>Designation / Type</th><th>Hostel Role</th><th>Duty Shift</th><th>Building</th><th>Phone</th><th>Status</th><th class="text-center no-print">Action</th></tr></thead>
            <tbody>
                <?php if ($staffRows): foreach ($staffRows as $idx => $sr): ?>
                    <tr>
                        <td><?php echo $idx + 1; ?></td>
                        <td>
                            <div class="fw-semibold"><?php echo hostel_e($sr['staff_name']); ?></div>
                            <?php if (!empty($sr['remarks'])): ?><div class="small text-muted"><?php echo hostel_e($sr['remarks']); ?></div><?php endif; ?>
                        </td>
                        <td class="small"><?php echo hostel_e(($sr['emp_type'] ?: 'External') . ($sr['designation_title'] ? ' · ' . $sr['designation_title'] : '')); ?></td>
                        <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?php echo hostel_e($sr['role_title']); ?></span></td>
                        <td><?php echo hostel_e($sr['duty_shift']); ?></td>
                        <td><?php echo hostel_e($sr['building_name'] ?: 'All Hostels'); ?></td>
                        <td class="text-nowrap"><?php echo hostel_e($sr['phone'] ?: '-'); ?></td>
                        <td><?php echo hostel_bed_badge((string) $sr['status']); ?></td>
                        <td class="text-center no-print text-nowrap">
                            <?php if ($canEdit): ?>
                                <a href="index.php?page=hostel_staff&amp;edit_id=<?php echo (int) $sr['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen-to-square"></i></a>
                                <form method="POST" action="index.php?page=hostel_staff" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $sr['id']; ?>"><button type="submit" name="toggle_staff" class="btn btn-sm btn-outline-warning text-dark" title="Toggle Status"><i class="fa-solid fa-power-off"></i></button></form>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                                <form method="POST" action="index.php?page=hostel_staff" class="d-inline" onsubmit="return confirm('দায়িত্ব তালিকা থেকে মুছে ফেলবেন?');"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $sr['id']; ?>"><button type="submit" name="delete_staff" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">এখনো কোনো শিক্ষক বা স্টাফকে হোস্টেলের দায়িত্বে যুক্ত করা হয়নি।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo hostel_print_signature_bar(); ?>
</div>

<script>
(function(){
    var sel = document.getElementById('hsEmpSel');
    var nm  = document.getElementById('hsNameIn');
    var ph  = document.getElementById('hsPhoneIn');
    if (sel) {
        sel.addEventListener('change', function(){
            var opt = sel.options[sel.selectedIndex];
            if (!opt || opt.value === '0') return;
            if (nm) nm.value = opt.getAttribute('data-name') || '';
            if (ph) ph.value = opt.getAttribute('data-phone') || '';
        });
    }
})();
</script>
