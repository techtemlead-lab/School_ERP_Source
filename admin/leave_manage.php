<?php
// admin/leave_manage.php - Leave Module > Leave Registers > Manage Leave Register
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="alert alert-warning">HR / Leave মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'leave_manage');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'leave_manage')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$lm_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'leave_manage') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'leave_manage', 'add'));
$lm_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'leave_manage') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'leave_manage', 'edit'));
$lm_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'leave_manage') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'leave_manage', 'delete'));

$lm_msg = $_SESSION['lm_msg'] ?? '';
$lm_err = $_SESSION['lm_err'] ?? '';
unset($_SESSION['lm_msg'], $_SESSION['lm_err']);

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
$lm_lr_cols = $pdo->query("SHOW COLUMNS FROM leave_registers")->fetchAll(PDO::FETCH_COLUMN);
foreach ([
    'approval_status'    => "ENUM('Approved','Pending','Rejected') NOT NULL DEFAULT 'Approved'",
    'reason'             => "TEXT NULL",
    'applied_by_teacher' => "TINYINT(1) NOT NULL DEFAULT 0",
    'reviewed_by'        => "VARCHAR(100) NULL",
    'reviewed_at'        => "DATETIME NULL",
] as $col => $def) {
    if (!in_array($col, $lm_lr_cols, true)) {
        try { $pdo->exec("ALTER TABLE leave_registers ADD COLUMN `$col` $def"); } catch (Throwable $e) {}
    }
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS leave_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_type_id INT NULL,
        title VARCHAR(150) NOT NULL,
        short_title VARCHAR(30) NOT NULL,
        leave_days INT NOT NULL DEFAULT 0,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['lm_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=leave_manage');
        exit();
    }

    if (isset($_POST['delete_leave'])) {
        if (!$lm_can_delete) {
            $_SESSION['lm_err'] = 'আপনার Leave Entry ডিলিট করার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            [$bf_sql, $bf_p] = branch_sql_and('lr.branch_id');
            $del_stmt = $pdo->prepare(
                "SELECT lr.id, e.name AS employee_name, lr.from_date, lr.to_date FROM leave_registers lr LEFT JOIN employees e ON e.id = lr.employee_id WHERE lr.id = ?{$bf_sql}"
            );
            $del_stmt->execute(array_merge([$id], $bf_p));
            $del_row = $del_stmt->fetch();
            if (!$del_row) {
                $_SESSION['lm_err'] = 'Leave Entry আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                $pdo->prepare("DELETE FROM leave_registers WHERE id = ?")->execute([$id]);
                sec_log_activity($pdo, 'Leave', 'Delete', "Leave Entry মুছে ফেলা হয়েছে: " . ($del_row['employee_name'] ?? "#$id") . " (" . ($del_row['from_date'] ?? '') . " - " . ($del_row['to_date'] ?? '') . ")");
                $_SESSION['lm_msg'] = 'Leave Entry মুছে ফেলা হয়েছে।';
            }
        }
        header('Location: index.php?page=leave_manage');
        exit();
    }

    if (isset($_POST['toggle_leave_status'])) {
        if (!$lm_can_edit) {
            $_SESSION['lm_err'] = 'আপনার Leave Status পরিবর্তন করার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            [$bf_sql, $bf_p] = branch_sql_and('branch_id');
            $cur_st = $pdo->prepare("SELECT status FROM leave_registers WHERE id = ?{$bf_sql}");
            $cur_st->execute(array_merge([$id], $bf_p));
            $cur_status = $cur_st->fetchColumn();
            if ($cur_status === false) {
                $_SESSION['lm_err'] = 'Leave Entry আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                $next_status = ($cur_status === 'Active') ? 'Inactive' : 'Active';
                $pdo->prepare("UPDATE leave_registers SET status = ? WHERE id = ?{$bf_sql}")
                    ->execute(array_merge([$next_status, $id], $bf_p));
                $_SESSION['lm_msg'] = "Leave Status {$next_status} করা হয়েছে।";
            }
        }
        header('Location: index.php?page=leave_manage');
        exit();
    }

    if (isset($_POST['approve_leave']) || isset($_POST['reject_leave'])) {
        if (!$lm_can_edit) {
            $_SESSION['lm_err'] = 'আপনার Leave Approve/Reject করার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $is_approve = isset($_POST['approve_leave']);
            $new_approval = $is_approve ? 'Approved' : 'Rejected';
            $new_status   = $is_approve ? 'Active' : 'Inactive';
            $reviewer     = $_SESSION['admin_user'] ?? 'Admin';
            [$bf_sql, $bf_p] = branch_sql_and('lr.branch_id');
            $chk_st = $pdo->prepare(
                "SELECT lr.id, e.name AS employee_name, lr.from_date, lr.to_date FROM leave_registers lr LEFT JOIN employees e ON e.id = lr.employee_id WHERE lr.id = ?{$bf_sql}"
            );
            $chk_st->execute(array_merge([$id], $bf_p));
            $chk_row = $chk_st->fetch();
            if (!$chk_row) {
                $_SESSION['lm_err'] = 'Leave Entry আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                [$bf_u, $bf_up] = branch_sql_and('branch_id');
                $pdo->prepare("UPDATE leave_registers SET approval_status = ?, status = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?{$bf_u}")
                    ->execute(array_merge([$new_approval, $new_status, $reviewer, $id], $bf_up));
                sec_log_activity($pdo, 'Leave', 'Update', "Leave {$new_approval} করা হয়েছে: " . ($chk_row['employee_name'] ?? "#$id") . " (" . ($chk_row['from_date'] ?? '') . " - " . ($chk_row['to_date'] ?? '') . ")");
                $_SESSION['lm_msg'] = "Leave Application {$new_approval} করা হয়েছে।";
            }
        }
        header('Location: index.php?page=leave_manage');
        exit();
    }
}

function lmv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$role_types     = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];
$employee_types = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
$designations   = $pdo->query("SELECT id, type, title FROM designations WHERE status = 'Active' ORDER BY title ASC")->fetchAll();
$leave_types_all = $pdo->query("SELECT id, title FROM leave_types WHERE status = 'Active' ORDER BY title ASC")->fetchAll();

$ew = ["is_current = 1"]; $ep = [];
branch_apply_filter($ew, $ep, 'branch_id');
$est = $pdo->prepare("SELECT id, name, employee_id, type AS role_type, designation_id FROM employees WHERE " . implode(' AND ', $ew) . " ORDER BY name ASC");
$est->execute($ep);
$employees_all = $est->fetchAll();

$f_role  = trim((string) ($_GET['f_role'] ?? ''));
if ($f_role !== '' && !in_array($f_role, $role_types, true)) { $f_role = ''; }
$f_etype = (int) ($_GET['f_etype'] ?? 0);
$f_desig = (int) ($_GET['f_desig'] ?? 0);
$f_emp   = (int) ($_GET['f_emp'] ?? 0);
$f_ltype = (int) ($_GET['f_ltype'] ?? 0);
$f_from     = trim($_GET['f_from'] ?? '');
$f_to       = trim($_GET['f_to'] ?? '');
$f_days     = trim($_GET['f_days'] ?? '');
$f_approval = trim((string) ($_GET['f_approval'] ?? ''));
if (!in_array($f_approval, ['', 'Pending', 'Approved', 'Rejected'], true)) { $f_approval = ''; }

$where = [];
$params = [];
branch_apply_filter($where, $params, 'lr.branch_id');
branch_apply_filter($where, $params, 'e.branch_id');
if ($f_role !== '')     { $where[] = 'e.type = ?';              $params[] = $f_role; }
if ($f_etype > 0)       { $where[] = 'lr.employee_type_id = ?'; $params[] = $f_etype; }
if ($f_desig > 0)       { $where[] = 'e.designation_id = ?';    $params[] = $f_desig; }
if ($f_emp > 0)         { $where[] = 'lr.employee_id = ?';      $params[] = $f_emp; }
if ($f_ltype > 0)       { $where[] = 'lr.leave_type_id = ?';    $params[] = $f_ltype; }
if ($f_from !== '')     { $where[] = 'lr.from_date >= ?';       $params[] = $f_from; }
if ($f_to !== '')       { $where[] = 'lr.to_date <= ?';         $params[] = $f_to; }
if ($f_days !== '')     { $where[] = 'lr.total_days = ?';       $params[] = (int) $f_days; }
if ($f_approval !== '') { $where[] = 'lr.approval_status = ?';  $params[] = $f_approval; }

$sql = "SELECT lr.*, et.name AS employee_type_name, e.name AS employee_name, e.employee_id AS employee_code, e.type AS role_type, lt.title AS leave_type_title
        FROM leave_registers lr
        LEFT JOIN employee_types et ON et.id = lr.employee_type_id
        LEFT JOIN employees e ON e.id = lr.employee_id
        LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id";
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
$sql .= " ORDER BY lr.from_date DESC, lr.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();
?>
<div class="card-custom">
    <?php if ($lm_msg): ?><div class="alert alert-success py-2"><?php echo lmv($lm_msg); ?></div><?php endif; ?>
    <?php if ($lm_err): ?><div class="alert alert-danger py-2"><?php echo lmv($lm_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <?php if ($lm_can_add): ?>
            <a href="index.php?page=leave_entry" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
        <?php else: ?>
            <span></span>
        <?php endif; ?>
        <span class="text-muted small">Showing 1-<?php echo count($rows); ?> of <?php echo count($rows); ?> items.</span>
    </div>

    <form method="POST" id="wcRowActionForm" style="display:none">
        <input type="hidden" name="csrf_token" id="wcRowActionCsrf" value="<?php echo htmlspecialchars(csrf_token()); ?>">
        <input type="hidden" name="id" id="wcRowActionId" value="">
    </form>
    <script>
    function wcRowAction(url, field, id, confirmMsg) {
        if (confirmMsg && !window.confirm(confirmMsg)) return false;
        var f = document.getElementById('wcRowActionForm');
        f.setAttribute('action', url);
        document.getElementById('wcRowActionId').value = id;
        var old = f.querySelector('input[data-dyn-field]');
        if (old) old.parentNode.removeChild(old);
        var fld = document.createElement('input');
        fld.type = 'hidden'; fld.name = field; fld.value = '1'; fld.setAttribute('data-dyn-field', '1');
        f.appendChild(fld);
        f.submit();
        return false;
    }
    </script>
    <form method="GET" action="index.php">
        <input type="hidden" name="page" value="leave_manage">
        <div class="row g-2 mb-3">
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Role Type</label>
                <select name="f_role" id="lmRoleSelect" class="form-select form-select-sm" onchange="lmCascade('role'); this.form.submit()">
                    <option value="">All Roles</option>
                    <?php foreach ($role_types as $rt): ?>
                        <option value="<?php echo lmv($rt); ?>" <?php echo $f_role === $rt ? 'selected' : ''; ?>><?php echo lmv($rt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Designation</label>
                <select name="f_desig" id="lmDesigSelect" class="form-select form-select-sm" onchange="lmCascade('desig'); this.form.submit()">
                    <option value="0">All Designations</option>
                    <?php foreach ($designations as $dg): ?>
                        <option value="<?php echo (int) $dg['id']; ?>" data-role="<?php echo lmv($dg['type']); ?>" <?php echo $f_desig === (int) $dg['id'] ? 'selected' : ''; ?>><?php echo lmv($dg['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Approval Status</label>
                <select name="f_approval" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Approval</option>
                    <option value="Pending" <?php echo $f_approval === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                    <option value="Approved" <?php echo $f_approval === 'Approved' ? 'selected' : ''; ?>>Approved</option>
                    <option value="Rejected" <?php echo $f_approval === 'Rejected' ? 'selected' : ''; ?>>Rejected</option>
                </select>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered align-middle" style="font-size:13px;">
                <thead class="table-light">
                    <tr>
                        <th>Srl.</th>
                        <th>Employee Type</th>
                        <th>Employee</th>
                        <th>Leave Type</th>
                        <th>From Date</th>
                        <th>End Date</th>
                        <th>Total Days</th>
                        <th>Approval</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    <tr>
                        <th></th>
                        <th>
                            <select name="f_etype" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="0">All</option>
                                <?php foreach ($employee_types as $et): ?>
                                    <option value="<?php echo (int) $et['id']; ?>" <?php echo $f_etype === (int) $et['id'] ? 'selected' : ''; ?>><?php echo lmv($et['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <select name="f_emp" id="lmEmpSelect" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="0">All</option>
                                <?php foreach ($employees_all as $emp): ?>
                                    <option value="<?php echo (int) $emp['id']; ?>" data-role="<?php echo lmv($emp['role_type']); ?>" data-desig="<?php echo (int) $emp['designation_id']; ?>" <?php echo $f_emp === (int) $emp['id'] ? 'selected' : ''; ?>><?php echo lmv($emp['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <select name="f_ltype" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="0">All</option>
                                <?php foreach ($leave_types_all as $lt): ?>
                                    <option value="<?php echo (int) $lt['id']; ?>" <?php echo $f_ltype === (int) $lt['id'] ? 'selected' : ''; ?>><?php echo lmv($lt['title']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </th>
                        <th><input type="date" name="f_from" class="form-control form-control-sm" value="<?php echo lmv($f_from); ?>"></th>
                        <th><input type="date" name="f_to" class="form-control form-control-sm" value="<?php echo lmv($f_to); ?>"></th>
                        <th><input type="text" name="f_days" class="form-control form-control-sm" value="<?php echo lmv($f_days); ?>"></th>
                        <th></th>
                        <th></th>
                        <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows): $srl = 1; foreach ($rows as $row):
                        $ap_st = $row['approval_status'] ?? 'Approved';
                        $ap_badge = match ($ap_st) {
                            'Pending'  => '<span class="badge bg-warning text-dark">Pending</span>',
                            'Rejected' => '<span class="badge bg-danger">Rejected</span>',
                            default    => '<span class="badge bg-success">Approved</span>',
                        };
                    ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td><?php echo lmv($row['employee_type_name'] ?: '-'); ?></td>
                            <td><?php echo lmv(($row['employee_code'] ? $row['employee_code'] . ' - ' : '') . ($row['employee_name'] ?: '-')); ?></td>
                            <td>
                                <?php echo lmv($row['leave_type_title'] ?: '-'); ?>
                                <?php if (!empty($row['reason'])): ?>
                                    <div class="small text-muted" style="max-width:220px;white-space:normal;"><?php echo lmv($row['reason']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo lmv(date('d-M-Y', strtotime($row['from_date']))); ?></td>
                            <td><?php echo lmv(date('d-M-Y', strtotime($row['to_date']))); ?></td>
                            <td><?php echo (int) $row['total_days']; ?></td>
                            <td>
                                <?php echo $ap_badge; ?>
                                <?php if (!empty($row['reviewed_by'])): ?>
                                    <div class="small text-muted" style="font-size:11px;"><?php echo lmv($row['reviewed_by']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $row['status'] === 'Active' ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                            <td class="text-nowrap">
                                <?php if ($lm_can_edit): ?>
                                    <?php if ($ap_st === 'Pending'): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success" title="Approve" onclick="return wcRowAction('index.php?page=leave_manage', 'approve_leave', <?php echo (int) $row['id']; ?>, 'ছুটির আবেদন Approve করবেন?');"><i class="fa-solid fa-check"></i> Approve</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Reject" onclick="return wcRowAction('index.php?page=leave_manage', 'reject_leave', <?php echo (int) $row['id']; ?>, 'ছুটির আবেদন Reject করবেন?');"><i class="fa-solid fa-xmark"></i> Reject</button>
                                    <?php endif; ?>
                                    <a href="index.php?page=leave_entry&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <button type="button" class="btn btn-sm btn-outline-warning" title="Toggle Status" onclick="return wcRowAction('index.php?page=leave_manage', 'toggle_leave_status', <?php echo (int) $row['id']; ?>, 'Status পরিবর্তন করবেন?');"><i class="fa-solid fa-repeat"></i></button>
                                <?php endif; ?>
                                <?php if ($lm_can_delete): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=leave_manage', 'delete_leave', <?php echo (int) $row['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="10" class="text-center text-muted py-3">No result found !</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>
</div>
<script>
function lmCascade(lvl) {
    var role = document.getElementById('lmRoleSelect').value;
    var dgSel = document.getElementById('lmDesigSelect');
    var empSel = document.getElementById('lmEmpSelect');
    if (lvl === 'role') {
        Array.from(dgSel.options).forEach(function (opt) {
            if (opt.value === '0') { opt.hidden = false; return; }
            opt.hidden = !!role && opt.dataset.role !== role;
        });
        if (dgSel.value !== '0' && dgSel.options[dgSel.selectedIndex]?.hidden) { dgSel.value = '0'; }
    }
    var desig = dgSel.value;
    Array.from(empSel.options).forEach(function (opt) {
        if (opt.value === '0') { opt.hidden = false; return; }
        var okR = !role || opt.dataset.role === role;
        var okD = desig === '0' || opt.dataset.desig === desig;
        opt.hidden = !(okR && okD);
    });
    if (empSel.value !== '0' && empSel.options[empSel.selectedIndex]?.hidden) { empSel.value = '0'; }
}
lmCascade('role');
</script>
