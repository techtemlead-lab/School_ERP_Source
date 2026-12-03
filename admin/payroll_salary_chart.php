<?php
// admin/payroll_salary_chart.php - Human Resource > Payroll Module > Employee Salary Chart
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="alert alert-warning">HR / Payroll মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'payroll_salary_chart');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'payroll_salary_chart')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$sc_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'payroll_salary_chart') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_salary_chart', 'add'));
$sc_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'payroll_salary_chart') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_salary_chart', 'edit'));
$sc_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'payroll_salary_chart') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_salary_chart', 'delete'));

$sc_err = $_SESSION['sc_err'] ?? '';
$sc_msg = $_SESSION['sc_msg'] ?? '';
unset($_SESSION['sc_err'], $_SESSION['sc_msg']);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS salary_charts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL DEFAULT NULL,
        role_type VARCHAR(50) NULL DEFAULT NULL,
        employee_type_id INT NOT NULL,
        payrolls_head VARCHAR(150) NOT NULL,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
branch_ensure_column($pdo, 'salary_charts');
try {
    if (!$pdo->query("SHOW COLUMNS FROM salary_charts LIKE 'role_type'")->fetch()) {
        $pdo->exec("ALTER TABLE salary_charts ADD COLUMN role_type VARCHAR(50) NULL DEFAULT NULL AFTER branch_id");
    }
} catch (Throwable $e) {
}

function sc_branch_ok(PDO $pdo, int $id): bool
{
    [$bf_sql, $bf_p] = branch_sql_and('branch_id');
    $st = $pdo->prepare("SELECT 1 FROM salary_charts WHERE id = ?{$bf_sql} LIMIT 1");
    $st->execute(array_merge([$id], $bf_p));
    return (bool) $st->fetchColumn();
}

$role_types = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];

// -----------------------------------------------------------
// POST Handlers (Create / Update / Delete)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=payroll_salary_chart');
        exit();
    }

    if (isset($_POST['save_salary_chart'])) {
        $id               = (int) ($_POST['id'] ?? 0);
        if ($id > 0 && !$sc_can_edit) {
            $_SESSION['sc_err'] = 'আপনার Salary Chart এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_salary_chart');
            exit();
        }
        if ($id <= 0 && !$sc_can_add) {
            $_SESSION['sc_err'] = 'আপনার Salary Chart যোগ করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_salary_chart');
            exit();
        }
        if ($id > 0 && !sc_branch_ok($pdo, $id)) {
            $_SESSION['sc_err'] = 'Salary Chart আপনার Branch-এ পাওয়া যায়নি।';
            header('Location: index.php?page=payroll_salary_chart');
            exit();
        }

        $role_type        = trim((string) ($_POST['role_type'] ?? ''));
        if ($role_type !== '' && !in_array($role_type, $role_types, true)) { $role_type = ''; }
        $employee_type_id = (int) ($_POST['employee_type_id'] ?? 0);
        $payrolls_head    = trim($_POST['payrolls_head'] ?? '');
        $status           = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($employee_type_id <= 0 || $payrolls_head === '') {
            $_SESSION['sc_err'] = 'Employee Type এবং Payrolls Head অবশ্যই দিতে হবে।';
            header('Location: index.php?page=payroll_salary_chart' . ($id > 0 ? '&view=edit&id=' . $id : '&view=add'));
            exit();
        } else {
            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE salary_charts SET role_type=?, employee_type_id=?, payrolls_head=?, status=? WHERE id=?");
                $stmt->execute([$role_type ?: null, $employee_type_id, $payrolls_head, $status, $id]);
                $_SESSION['sc_msg'] = 'Salary Chart আপডেট করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Update', "Salary Chart আপডেট করা হয়েছে: {$payrolls_head}");
            } else {
                $branch_id = branch_id_for_insert();
                $stmt = $pdo->prepare("INSERT INTO salary_charts (branch_id, role_type, employee_type_id, payrolls_head, status) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$branch_id, $role_type ?: null, $employee_type_id, $payrolls_head, $status]);
                $_SESSION['sc_msg'] = 'নতুন Salary Chart যোগ করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Create', "নতুন Salary Chart যোগ করা হয়েছে: {$payrolls_head}");
            }
        }
    } elseif (isset($_POST['toggle_status'])) {
        if (!$sc_can_edit) {
            $_SESSION['sc_err'] = 'আপনার Salary Chart এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_salary_chart');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !sc_branch_ok($pdo, $id)) {
            $_SESSION['sc_err'] = 'Salary Chart আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $tg_row = $pdo->prepare("SELECT payrolls_head, status FROM salary_charts WHERE id = ?");
            $tg_row->execute([$id]);
            $tg_chart = $tg_row->fetch();
            if (!$tg_chart) {
                $_SESSION['sc_err'] = 'Salary Chart আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                $tg_new = ($tg_chart['status'] === 'Active') ? 'Inactive' : 'Active';
                $pdo->prepare("UPDATE salary_charts SET status = ? WHERE id = ?")->execute([$tg_new, $id]);
                $_SESSION['sc_msg'] = 'Salary Chart স্ট্যাটাস ' . $tg_new . ' করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Update', "Salary Chart স্ট্যাটাস {$tg_new} করা হয়েছে: " . ($tg_chart['payrolls_head'] ?: "#$id"));
            }
        }
    } elseif (isset($_POST['delete_salary_chart'])) {
        if (!$sc_can_delete) {
            $_SESSION['sc_err'] = 'আপনার Salary Chart ডিলিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_salary_chart');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !sc_branch_ok($pdo, $id)) {
            $_SESSION['sc_err'] = 'Salary Chart আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $del_row = $pdo->prepare("SELECT payrolls_head FROM salary_charts WHERE id = ?");
            $del_row->execute([$id]);
            $del_head = $del_row->fetchColumn();
            $pdo->prepare("DELETE FROM salary_charts WHERE id = ?")->execute([$id]);
            $_SESSION['sc_msg'] = 'Salary Chart মুছে ফেলা হয়েছে।';
            sec_log_activity($pdo, 'Payroll', 'Delete', "Salary Chart মুছে ফেলা হয়েছে: " . ($del_head ?: "#$id"));
        }
    }

    header('Location: index.php?page=payroll_salary_chart');
    exit();
}

$view = $_GET['view'] ?? 'list';
function scv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
?>

<?php if ($view === 'add' || $view === 'edit'): ?>
    <?php
    $edit_row = null;
    if ($view === 'edit') {
        $edit_id = (int) ($_GET['id'] ?? 0);
        if ($edit_id > 0 && sc_branch_ok($pdo, $edit_id)) {
            $stmt = $pdo->prepare("SELECT * FROM salary_charts WHERE id = ?");
            $stmt->execute([$edit_id]);
            $edit_row = $stmt->fetch();
        }
        if (!$edit_row) {
            echo '<div class="card-custom"><div class="alert alert-danger mb-0">Salary Chart পাওয়া যায়নি।</div></div>';
            return;
        }
    }
    $s = $edit_row ?: ['id' => 0, 'role_type' => '', 'employee_type_id' => 0, 'payrolls_head' => '', 'status' => 'Active'];

    $employee_types = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
    ?>
    <div class="card-custom">
        <?php if ($sc_err): ?><div class="alert alert-danger py-2"><?php echo scv($sc_err); ?></div><?php endif; ?>

        <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;">
            <i class="fa-solid fa-bars text-white"></i>
        </div>

        <form method="POST" action="index.php?page=payroll_salary_chart">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $s['id']; ?>">

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Role Type</label>
                <div class="col-sm-6">
                    <select name="role_type" class="form-select">
                        <option value="">-- All Role Types --</option>
                        <?php foreach ($role_types as $rt): ?>
                            <option value="<?php echo scv($rt); ?>" <?php echo (($s['role_type'] ?? '') === $rt) ? 'selected' : ''; ?>><?php echo scv($rt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Employee Type <span class="text-danger">*</span></label>
                <div class="col-sm-6">
                    <select name="employee_type_id" class="form-select" required>
                        <option value="">Select Employee Type</option>
                        <?php foreach ($employee_types as $et): ?>
                            <option value="<?php echo (int) $et['id']; ?>" <?php echo ((int) $s['employee_type_id'] === (int) $et['id']) ? 'selected' : ''; ?>><?php echo scv($et['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!$employee_types): ?><small class="text-danger">প্রথমে "Employee Type" পেজ থেকে অন্তত একটা টাইপ যোগ করুন।</small><?php endif; ?>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Payrolls Head <span class="text-danger">*</span></label>
                <div class="col-sm-6">
                    <input type="text" name="payrolls_head" class="form-control <?php echo ($sc_err && trim($s['payrolls_head']) === '') ? 'is-invalid' : ''; ?>" value="<?php echo scv($s['payrolls_head']); ?>" placeholder="e.g. Basic Salary" required>
                </div>
            </div>

            <div class="row mb-4 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Status</label>
                <div class="col-sm-6">
                    <select name="status" class="form-select">
                        <option value="Active" <?php echo $s['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Inactive" <?php echo $s['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <hr>
            <div class="row">
                <div class="col-sm-6 offset-sm-3">
                    <?php if (($view === 'edit' && $sc_can_edit) || ($view === 'add' && $sc_can_add)): ?>
                        <button type="submit" name="save_salary_chart" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                    <?php endif; ?>
                    <a href="index.php?page=payroll_salary_chart" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>

<?php else: ?>
    <?php
    $f_role   = trim($_GET['f_role'] ?? 'All');
    $f_type   = $_GET['f_type'] ?? 'All';
    $f_head   = trim($_GET['f_head'] ?? '');
    $f_status = $_GET['f_status'] ?? 'All';

    $where = [];
    $params = [];
    branch_apply_filter($where, $params, 'sc.branch_id');
    if ($f_role !== 'All')  { $where[] = 'sc.role_type = ?'; $params[] = $f_role; }
    if ($f_type !== 'All')  { $where[] = 'sc.employee_type_id = ?'; $params[] = $f_type; }
    if ($f_head !== '')     { $where[] = 'sc.payrolls_head LIKE ?'; $params[] = "%$f_head%"; }
    if ($f_status !== 'All'){ $where[] = 'sc.status = ?'; $params[] = $f_status; }

    $sql = "SELECT sc.*, et.name AS employee_type_name FROM salary_charts sc LEFT JOIN employee_types et ON et.id = sc.employee_type_id";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY sc.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $employee_types = $pdo->query("SELECT id, name FROM employee_types ORDER BY name ASC")->fetchAll();
    ?>
    <div class="card-custom">
        <?php if ($sc_msg): ?><div class="alert alert-success py-2"><?php echo scv($sc_msg); ?></div><?php endif; ?>
        <?php if ($sc_err): ?><div class="alert alert-danger py-2"><?php echo scv($sc_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <?php if ($sc_can_add): ?>
                <a href="index.php?page=payroll_salary_chart&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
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
            <input type="hidden" name="page" value="payroll_salary_chart">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Srl.</th>
                            <th>Role Type</th>
                            <th>Employee Type</th>
                            <th>Payrolls Head</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th>
                                <select name="f_role" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_role === 'All' ? 'selected' : ''; ?>>All</option>
                                    <?php foreach ($role_types as $rt): ?>
                                        <option value="<?php echo scv($rt); ?>" <?php echo $f_role === $rt ? 'selected' : ''; ?>><?php echo scv($rt); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th>
                                <select name="f_type" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_type === 'All' ? 'selected' : ''; ?>>All</option>
                                    <?php foreach ($employee_types as $et): ?>
                                        <option value="<?php echo (int) $et['id']; ?>" <?php echo ((string) $f_type === (string) $et['id']) ? 'selected' : ''; ?>><?php echo scv($et['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th><input type="text" name="f_head" class="form-control form-control-sm" value="<?php echo scv($f_head); ?>"></th>
                            <th>
                                <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                    <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo $f_status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </th>
                            <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows): $srl = 1; foreach ($rows as $row): ?>
                            <tr>
                                <td><?php echo $srl++; ?></td>
                                <td><?php echo scv($row['role_type'] ?: 'All'); ?></td>
                                <td><?php echo scv($row['employee_type_name'] ?? '—'); ?></td>
                                <td><?php echo scv($row['payrolls_head']); ?></td>
                                <td><?php
                                    $sc_is_active = $row['status'] === 'Active';
                                    if ($sc_can_edit) {
                                        $sc_to = $sc_is_active ? 'Inactive' : 'Active';
                                        echo '<button type="button" class="badge border-0 ' . ($sc_is_active ? 'bg-success' : 'bg-secondary') . '" title="Click to make ' . $sc_to . '" onclick="return wcRowAction(\'index.php?page=payroll_salary_chart\', \'toggle_status\', ' . (int) $row['id'] . ', \'স্ট্যাটাস ' . $sc_to . ' করবেন?\');">' . ($sc_is_active ? 'Active' : 'Inactive') . '</button>';
                                    } else {
                                        echo $sc_is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>';
                                    }
                                ?></td>
                                <td class="text-nowrap">
                                    <?php if ($sc_can_edit): ?>
                                        <a href="index.php?page=payroll_salary_chart&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <?php endif; ?>
                                    <?php if ($sc_can_delete): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=payroll_salary_chart', 'delete_salary_chart', <?php echo (int) $row['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">No data found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
    </div>
<?php endif; ?>
