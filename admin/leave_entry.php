<?php
// admin/leave_entry.php - Leave Module > Leave Registers > Leave Entry
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="alert alert-warning">HR / Leave মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'leave_entry');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'leave_entry')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$le_can_add  = function_exists('perm_can_add') ? perm_can_add($pdo, 'leave_entry') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'leave_entry', 'add'));
$le_can_edit = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'leave_entry') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'leave_entry', 'edit'));

$le_err = $_SESSION['le_err'] ?? '';
unset($_SESSION['le_err']);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS leave_registers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL DEFAULT NULL,
        employee_type_id INT NULL,
        employee_id INT NOT NULL,
        leave_type_id INT NULL,
        from_date DATE NOT NULL,
        to_date DATE NOT NULL,
        total_days INT NOT NULL DEFAULT 0,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
branch_ensure_column($pdo, 'leave_registers');
$le_lr_cols = $pdo->query("SHOW COLUMNS FROM leave_registers")->fetchAll(PDO::FETCH_COLUMN);
foreach ([
    'approval_status'    => "ENUM('Approved','Pending','Rejected') NOT NULL DEFAULT 'Approved'",
    'reason'             => "TEXT NULL",
    'applied_by_teacher' => "TINYINT(1) NOT NULL DEFAULT 0",
    'reviewed_by'        => "VARCHAR(100) NULL",
    'reviewed_at'        => "DATETIME NULL",
] as $col => $def) {
    if (!in_array($col, $le_lr_cols, true)) {
        try { $pdo->exec("ALTER TABLE leave_registers ADD COLUMN `$col` $def"); } catch (Throwable $e) {}
    }
}

function le_branch_ok(PDO $pdo, int $id): bool
{
    [$bf_sql, $bf_p] = branch_sql_and('branch_id');
    $st = $pdo->prepare("SELECT 1 FROM leave_registers WHERE id = ?{$bf_sql} LIMIT 1");
    $st->execute(array_merge([$id], $bf_p));
    return (bool) $st->fetchColumn();
}

function le_emp_branch_ok(PDO $pdo, int $emp_id): bool
{
    [$bf_sql, $bf_p] = branch_sql_and('branch_id');
    $st = $pdo->prepare("SELECT 1 FROM employees WHERE id = ?{$bf_sql} LIMIT 1");
    $st->execute(array_merge([$emp_id], $bf_p));
    return (bool) $st->fetchColumn();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_leave_entry'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['le_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=leave_entry');
        exit();
    }

    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0 && !$le_can_edit) {
        $_SESSION['le_err'] = 'আপনার Leave Entry এডিট করার অনুমতি নেই।';
        header('Location: index.php?page=leave_manage');
        exit();
    }
    if ($id <= 0 && !$le_can_add) {
        $_SESSION['le_err'] = 'আপনার Leave Entry যোগ করার অনুমতি নেই।';
        header('Location: index.php?page=leave_manage');
        exit();
    }
    if ($id > 0 && !le_branch_ok($pdo, $id)) {
        $_SESSION['le_err'] = 'Leave Entry আপনার Branch-এ পাওয়া যায়নি।';
        header('Location: index.php?page=leave_manage');
        exit();
    }

    $employee_type_id = (int) ($_POST['employee_type_id'] ?? 0);
    $employee_id = (int) ($_POST['employee_id'] ?? 0);
    $leave_type_id = (int) ($_POST['leave_type_id'] ?? 0);
    $from_date = trim($_POST['from_date'] ?? '');
    $to_date = trim($_POST['to_date'] ?? '');
    $reason = trim($_POST['reason'] ?? '');
    $status = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

    if ($employee_type_id <= 0 || $employee_id <= 0 || $leave_type_id <= 0 || $from_date === '' || $to_date === '') {
        $_SESSION['le_err'] = 'Employee Type, Employee, Leave Type, From Date, End Date — এই ফিল্ডগুলো আবশ্যক।';
    } elseif (!le_emp_branch_ok($pdo, $employee_id)) {
        $_SESSION['le_err'] = 'নির্বাচিত Employee আপনার Branch-এ পাওয়া যায়নি।';
    } elseif (strtotime($to_date) < strtotime($from_date)) {
        $_SESSION['le_err'] = 'End Date অবশ্যই From Date-এর সমান বা তার পরে হতে হবে।';
    } else {
        $total_days = (int) ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;

        $emp_name_stmt = $pdo->prepare("SELECT name, branch_id FROM employees WHERE id = ?");
        $emp_name_stmt->execute([$employee_id]);
        $emp_info = $emp_name_stmt->fetch();
        $emp_name = $emp_info['name'] ?? "#$employee_id";
        $lt_title_stmt = $pdo->prepare("SELECT title FROM leave_types WHERE id = ?");
        $lt_title_stmt->execute([$leave_type_id]);
        $lt_title = $lt_title_stmt->fetchColumn() ?: '';

        if ($id > 0) {
            $stmt = $pdo->prepare(
                "UPDATE leave_registers SET employee_type_id=?, employee_id=?, leave_type_id=?, from_date=?, to_date=?, total_days=?, reason=?, status=? WHERE id=?"
            );
            $stmt->execute([$employee_type_id, $employee_id, $leave_type_id, $from_date, $to_date, $total_days, $reason !== '' ? $reason : null, $status, $id]);
            sec_log_activity($pdo, 'Leave', 'Update', "Leave Entry আপডেট করা হয়েছে: {$emp_name} ({$lt_title}), {$from_date} থেকে {$to_date} ({$total_days} দিন)");
            $_SESSION['lm_msg'] = 'Leave Entry আপডেট করা হয়েছে।';
        } else {
            $branch_id = branch_id_for_insert() ?? ($emp_info['branch_id'] !== null ? (int) $emp_info['branch_id'] : null);
            $stmt = $pdo->prepare(
                "INSERT INTO leave_registers (branch_id, employee_type_id, employee_id, leave_type_id, from_date, to_date, total_days, reason, status, approval_status, applied_by_teacher) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved', 0)"
            );
            $stmt->execute([$branch_id, $employee_type_id, $employee_id, $leave_type_id, $from_date, $to_date, $total_days, $reason !== '' ? $reason : null, $status]);
            sec_log_activity($pdo, 'Leave', 'Create', "নতুন Leave Entry যোগ করা হয়েছে: {$emp_name} ({$lt_title}), {$from_date} থেকে {$to_date} ({$total_days} দিন)");
            $_SESSION['lm_msg'] = 'নতুন Leave Entry যোগ করা হয়েছে।';
        }
        header('Location: index.php?page=leave_manage');
        exit();
    }
    header('Location: index.php?page=leave_entry' . ($id ? '&id=' . $id : ''));
    exit();
}

function lev($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$role_types = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];
$employee_types = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
$designations   = $pdo->query("SELECT id, type, title FROM designations WHERE status = 'Active' ORDER BY title ASC")->fetchAll();

$edit_id = (int) ($_GET['id'] ?? 0);
$edit_row = null;
if ($edit_id > 0) {
    if (le_branch_ok($pdo, $edit_id)) {
        $stmt = $pdo->prepare(
            "SELECT lr.*, e.type AS emp_role_type, e.designation_id AS emp_designation_id
             FROM leave_registers lr
             LEFT JOIN employees e ON e.id = lr.employee_id
             WHERE lr.id = ?"
        );
        $stmt->execute([$edit_id]);
        $edit_row = $stmt->fetch();
    }
    if (!$edit_row) {
        echo '<div class="card-custom"><div class="alert alert-danger mb-0">Leave Entry পাওয়া যায়নি।</div></div>';
        return;
    }
}
$preselect_type = isset($_GET['preselect_type']) ? (int) $_GET['preselect_type'] : null;
$d = $edit_row ?: ['id' => 0, 'employee_type_id' => $preselect_type ?: '', 'employee_id' => '', 'leave_type_id' => '', 'from_date' => '', 'to_date' => '', 'total_days' => '', 'status' => 'Active', 'emp_role_type' => '', 'emp_designation_id' => ''];
if ($edit_row && $preselect_type !== null && $preselect_type > 0) {
    $d['employee_type_id'] = $preselect_type;
}

$employees = [];
$leave_types = [];
if ($d['employee_type_id']) {
    $ew = ["employee_type_id = ?", "is_current = 1", "status = 'Active'"];
    $ep = [$d['employee_type_id']];
    branch_apply_filter($ew, $ep, 'branch_id');
    $stmt = $pdo->prepare("SELECT id, name, employee_id, type AS role_type, designation_id FROM employees WHERE " . implode(' AND ', $ew) . " ORDER BY name ASC");
    $stmt->execute($ep);
    $employees = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT id, title, leave_days FROM leave_types WHERE employee_type_id = ? AND status = 'Active' ORDER BY title ASC");
    $stmt->execute([$d['employee_type_id']]);
    $leave_types = $stmt->fetchAll();
}
?>
<div class="card-custom">
    <?php if ($le_err): ?><div class="alert alert-danger py-2"><?php echo lev($le_err); ?></div><?php endif; ?>

    <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;">
        <i class="fa-solid fa-file-lines text-white"></i>
    </div>

    <form method="POST" action="index.php?page=leave_entry<?php echo $edit_id ? '&id=' . $edit_id : ''; ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="id" id="leaveEntryId" value="<?php echo (int) $d['id']; ?>">

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Employee Type <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="employee_type_id" id="employeeTypeSelect" class="form-select" required onchange="reloadForType()">
                    <option value="">Select Employee Type</option>
                    <?php foreach ($employee_types as $et): ?>
                        <option value="<?php echo (int) $et['id']; ?>" <?php echo (int) $d['employee_type_id'] === (int) $et['id'] ? 'selected' : ''; ?>><?php echo lev($et['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Role Type</label>
            <div class="col-sm-6">
                <select id="leRoleSelect" class="form-select" onchange="leCascadeEmployees('role')">
                    <option value="">-- All Role Types --</option>
                    <?php foreach ($role_types as $rt): ?>
                        <option value="<?php echo lev($rt); ?>" <?php echo (($d['emp_role_type'] ?? '') === $rt) ? 'selected' : ''; ?>><?php echo lev($rt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Designation</label>
            <div class="col-sm-6">
                <select id="leDesigSelect" class="form-select" onchange="leCascadeEmployees('desig')">
                    <option value="">-- All Designations --</option>
                    <?php foreach ($designations as $dg): ?>
                        <option value="<?php echo (int) $dg['id']; ?>" data-role="<?php echo lev($dg['type']); ?>" <?php echo ((int) ($d['emp_designation_id'] ?? 0) === (int) $dg['id']) ? 'selected' : ''; ?>><?php echo lev($dg['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Employee <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="employee_id" id="employeeSelect" class="form-select" required>
                    <option value="">Select Employee</option>
                    <?php foreach ($employees as $emp): ?>
                        <option value="<?php echo (int) $emp['id']; ?>" data-role="<?php echo lev($emp['role_type']); ?>" data-desig="<?php echo (int) $emp['designation_id']; ?>" <?php echo (int) $d['employee_id'] === (int) $emp['id'] ? 'selected' : ''; ?>><?php echo lev($emp['employee_id'] . ' - ' . $emp['name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($d['employee_type_id'] && !$employees): ?><small class="text-danger">এই Employee Type-এর কোনো Employee আপনার Branch-এ পাওয়া যায়নি।</small><?php endif; ?>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Leave Type <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="leave_type_id" id="leaveTypeSelect" class="form-select" required>
                    <option value="">Select Leave Type</option>
                    <?php foreach ($leave_types as $lt): ?>
                        <option value="<?php echo (int) $lt['id']; ?>" <?php echo (int) $d['leave_type_id'] === (int) $lt['id'] ? 'selected' : ''; ?>><?php echo lev($lt['title']); ?> (<?php echo (int) $lt['leave_days']; ?> days/yr)</option>
                    <?php endforeach; ?>
                </select>
                <?php if ($d['employee_type_id'] && !$leave_types): ?><small class="text-danger">এই Employee Type-এর কোনো Leave Type নেই — প্রথমে "Leave Types" পেজ থেকে যোগ করুন।</small><?php endif; ?>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">From Date <span class="text-danger">*</span></label>
            <div class="col-sm-6"><input type="date" name="from_date" id="fromDate" class="form-control" value="<?php echo lev($d['from_date']); ?>" required onchange="calcTotalDays()"></div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">End Date <span class="text-danger">*</span></label>
            <div class="col-sm-6"><input type="date" name="to_date" id="toDate" class="form-control" value="<?php echo lev($d['to_date']); ?>" required onchange="calcTotalDays()"></div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Total Days <span class="text-danger">*</span></label>
            <div class="col-sm-6"><input type="text" id="totalDaysDisplay" class="form-control" value="<?php echo lev($d['total_days']); ?>" readonly style="background:#f1f5f9;"></div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Reason</label>
            <div class="col-sm-6"><textarea name="reason" class="form-control" rows="2" maxlength="1000" placeholder="Optional reason / remarks"><?php echo lev($d['reason'] ?? ''); ?></textarea></div>
        </div>

        <div class="row mb-4 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">Status</label>
            <div class="col-sm-6">
                <select name="status" class="form-select">
                    <option value="Active" <?php echo $d['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Inactive" <?php echo $d['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
        </div>

        <hr>
        <div class="row">
            <div class="col-sm-6 offset-sm-3">
                <?php if (($edit_id && $le_can_edit) || (!$edit_id && $le_can_add)): ?>
                    <button type="submit" name="save_leave_entry" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $edit_id ? 'Update' : 'Create'; ?></button>
                <?php endif; ?>
                <a href="index.php?page=leave_manage" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
            </div>
        </div>
    </form>
</div>

<script>
function calcTotalDays() {
    const from = document.getElementById('fromDate').value;
    const to = document.getElementById('toDate').value;
    const out = document.getElementById('totalDaysDisplay');
    if (from && to) {
        const diff = (new Date(to) - new Date(from)) / (1000 * 60 * 60 * 24) + 1;
        out.value = diff > 0 ? diff : '';
    } else {
        out.value = '';
    }
}
function reloadForType() {
    const typeId = document.getElementById('employeeTypeSelect').value;
    const editId = document.getElementById('leaveEntryId').value;
    let url = 'index.php?page=leave_entry';
    if (editId && Number(editId) > 0) { url += '&id=' + encodeURIComponent(editId); }
    if (typeId) { url += '&preselect_type=' + encodeURIComponent(typeId); }
    window.location.href = url;
}
function leCascadeEmployees(lvl) {
    const role = document.getElementById('leRoleSelect').value;
    const dgSel = document.getElementById('leDesigSelect');
    const empSel = document.getElementById('employeeSelect');
    if (lvl === 'role') {
        Array.from(dgSel.options).forEach(opt => {
            if (!opt.value) { opt.hidden = false; return; }
            opt.hidden = !!role && opt.dataset.role !== role;
        });
        if (dgSel.value && dgSel.options[dgSel.selectedIndex]?.hidden) { dgSel.value = ''; }
    }
    const desig = dgSel.value;
    Array.from(empSel.options).forEach(opt => {
        if (!opt.value) { opt.hidden = false; return; }
        const okR = !role || opt.dataset.role === role;
        const okD = !desig || opt.dataset.desig === desig;
        opt.hidden = !(okR && okD);
    });
    if (empSel.value && empSel.options[empSel.selectedIndex]?.hidden) { empSel.value = ''; }
}
leCascadeEmployees('role');
</script>
