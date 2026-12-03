<?php
// admin/payroll_employee_payscale.php - Human Resource > Payroll Module > Employee Payscale
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="alert alert-warning">HR / Payroll মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'payroll_employee_payscale');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'payroll_employee_payscale')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$ps_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'payroll_employee_payscale') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_employee_payscale', 'add'));
$ps_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'payroll_employee_payscale') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_employee_payscale', 'edit'));
$ps_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'payroll_employee_payscale') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_employee_payscale', 'delete'));

$ps_err = $_SESSION['ps_err'] ?? '';
$ps_msg = $_SESSION['ps_msg'] ?? '';
unset($_SESSION['ps_err'], $_SESSION['ps_msg']);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS payscale_grades (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL DEFAULT NULL,
        name VARCHAR(100) NOT NULL,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
branch_ensure_column($pdo, 'payscale_grades');
if ((int) $pdo->query("SELECT COUNT(*) FROM payscale_grades")->fetchColumn() === 0) {
    $pdo->exec("INSERT INTO payscale_grades (name) VALUES ('Grade-1'),('Grade-2'),('Grade-3'),('Grade-4'),('Grade-5')");
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS payroll_payscales (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL DEFAULT NULL,
        role_type VARCHAR(50) NULL DEFAULT NULL,
        title VARCHAR(150) NOT NULL,
        employee_type_id INT NOT NULL,
        grade_id INT NOT NULL,
        basic_salary DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
branch_ensure_column($pdo, 'payroll_payscales');
try {
    if (!$pdo->query("SHOW COLUMNS FROM payroll_payscales LIKE 'role_type'")->fetch()) {
        $pdo->exec("ALTER TABLE payroll_payscales ADD COLUMN role_type VARCHAR(50) NULL DEFAULT NULL AFTER branch_id");
    }
} catch (Throwable $e) {
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS payroll_payscale_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        payscale_id INT NOT NULL,
        payroll_head_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
        UNIQUE KEY uniq_payscale_head (payscale_id, payroll_head_id),
        CONSTRAINT fk_ppi_payscale FOREIGN KEY (payscale_id) REFERENCES payroll_payscales(id) ON DELETE CASCADE,
        CONSTRAINT fk_ppi_head FOREIGN KEY (payroll_head_id) REFERENCES payroll_heads(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

function ps_branch_ok(PDO $pdo, int $id): bool
{
    [$bf_sql, $bf_p] = branch_sql_and('branch_id');
    $st = $pdo->prepare("SELECT 1 FROM payroll_payscales WHERE id = ?{$bf_sql} LIMIT 1");
    $st->execute(array_merge([$id], $bf_p));
    return (bool) $st->fetchColumn();
}

$role_types = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];

// -----------------------------------------------------------
// POST Handlers (Create / Update / Delete)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ps_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=payroll_employee_payscale');
        exit();
    }

    if (isset($_POST['save_payscale'])) {
        $id               = (int) ($_POST['id'] ?? 0);
        if ($id > 0 && !$ps_can_edit) {
            $_SESSION['ps_err'] = 'আপনার Payscale এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_employee_payscale');
            exit();
        }
        if ($id <= 0 && !$ps_can_add) {
            $_SESSION['ps_err'] = 'আপনার Payscale যোগ করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_employee_payscale');
            exit();
        }
        if ($id > 0 && !ps_branch_ok($pdo, $id)) {
            $_SESSION['ps_err'] = 'Payscale আপনার Branch-এ পাওয়া যায়নি।';
            header('Location: index.php?page=payroll_employee_payscale');
            exit();
        }

        $role_type        = trim((string) ($_POST['role_type'] ?? ''));
        if ($role_type !== '' && !in_array($role_type, $role_types, true)) { $role_type = ''; }
        $title            = trim($_POST['title'] ?? '');
        $employee_type_id = (int) ($_POST['employee_type_id'] ?? 0);
        $grade_id         = (int) ($_POST['grade_id'] ?? 0);
        $basic_salary     = (float) ($_POST['basic_salary'] ?? 0);
        $status           = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        $amounts          = $_POST['amount'] ?? [];

        if ($title === '' || $employee_type_id <= 0 || $grade_id <= 0) {
            $_SESSION['ps_err'] = 'Pay Scale Title, Employee Type এবং Grade অবশ্যই দিতে হবে।';
            header('Location: index.php?page=payroll_employee_payscale' . ($id > 0 ? '&view=edit&id=' . $id : '&view=add'));
            exit();
        } else {
            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE payroll_payscales SET role_type=?, title=?, employee_type_id=?, grade_id=?, basic_salary=?, status=? WHERE id=?");
                $stmt->execute([$role_type ?: null, $title, $employee_type_id, $grade_id, $basic_salary, $status, $id]);
                $_SESSION['ps_msg'] = 'Payscale আপডেট করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Update', "Payscale আপডেট করা হয়েছে: {$title} (Basic ৳" . number_format($basic_salary, 2) . ")");
            } else {
                $branch_id = branch_id_for_insert();
                $stmt = $pdo->prepare("INSERT INTO payroll_payscales (branch_id, role_type, title, employee_type_id, grade_id, basic_salary, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$branch_id, $role_type ?: null, $title, $employee_type_id, $grade_id, $basic_salary, $status]);
                $id = (int) $pdo->lastInsertId();
                $_SESSION['ps_msg'] = 'নতুন Payscale যোগ করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Create', "নতুন Payscale যোগ করা হয়েছে: {$title} (Basic ৳" . number_format($basic_salary, 2) . ")");
            }

            if ($id > 0 && is_array($amounts)) {
                $up = $pdo->prepare("INSERT INTO payroll_payscale_items (payscale_id, payroll_head_id, amount) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE amount = VALUES(amount)");
                foreach ($amounts as $head_id => $amt) {
                    $head_id = (int) $head_id;
                    $amt = (float) $amt;
                    if ($head_id > 0) {
                        $up->execute([$id, $head_id, $amt]);
                    }
                }
            }
        }
    } elseif (isset($_POST['toggle_status'])) {
        if (!$ps_can_edit) {
            $_SESSION['ps_err'] = 'আপনার Payscale এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_employee_payscale');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !ps_branch_ok($pdo, $id)) {
            $_SESSION['ps_err'] = 'Payscale আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $tg_row = $pdo->prepare("SELECT title, status FROM payroll_payscales WHERE id = ?");
            $tg_row->execute([$id]);
            $tg_scale = $tg_row->fetch();
            if (!$tg_scale) {
                $_SESSION['ps_err'] = 'Payscale আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                $tg_new = ($tg_scale['status'] === 'Active') ? 'Inactive' : 'Active';
                $pdo->prepare("UPDATE payroll_payscales SET status = ? WHERE id = ?")->execute([$tg_new, $id]);
                $_SESSION['ps_msg'] = 'Payscale স্ট্যাটাস ' . $tg_new . ' করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Update', "Payscale স্ট্যাটাস {$tg_new} করা হয়েছে: " . ($tg_scale['title'] ?: "#$id"));
            }
        }
    } elseif (isset($_POST['delete_payscale'])) {
        if (!$ps_can_delete) {
            $_SESSION['ps_err'] = 'আপনার Payscale ডিলিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_employee_payscale');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !ps_branch_ok($pdo, $id)) {
            $_SESSION['ps_err'] = 'Payscale আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $del_row = $pdo->prepare("SELECT title FROM payroll_payscales WHERE id = ?");
            $del_row->execute([$id]);
            $del_title = $del_row->fetchColumn();
            $pdo->prepare("DELETE FROM payroll_payscales WHERE id = ?")->execute([$id]);
            $_SESSION['ps_msg'] = 'Payscale মুছে ফেলা হয়েছে।';
            sec_log_activity($pdo, 'Payroll', 'Delete', "Payscale মুছে ফেলা হয়েছে: " . ($del_title ?: "#$id"));
        }
    }

    header('Location: index.php?page=payroll_employee_payscale');
    exit();
}

$view = $_GET['view'] ?? 'list';
function psv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
?>

<?php if ($view === 'add' || $view === 'edit'): ?>
    <?php
    $edit_row = null;
    if ($view === 'edit') {
        $edit_id = (int) ($_GET['id'] ?? 0);
        if ($edit_id > 0 && ps_branch_ok($pdo, $edit_id)) {
            $stmt = $pdo->prepare("SELECT * FROM payroll_payscales WHERE id = ?");
            $stmt->execute([$edit_id]);
            $edit_row = $stmt->fetch();
        }
        if (!$edit_row) {
            echo '<div class="card-custom"><div class="alert alert-danger mb-0">Payscale পাওয়া যায়নি।</div></div>';
            return;
        }
    }
    $p = $edit_row ?: [
        'id' => 0, 'role_type' => '', 'title' => '', 'employee_type_id' => 0, 'grade_id' => 0,
        'basic_salary' => '', 'status' => 'Active',
    ];

    $employee_types = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
    $designations   = $pdo->query("SELECT id, type, title FROM designations WHERE status = 'Active' ORDER BY title ASC")->fetchAll();

    $cur_bid = branch_current_id();
    if ($cur_bid !== null) {
        $gr_st = $pdo->prepare("SELECT id, name FROM payscale_grades WHERE status = 'Active' AND (branch_id = ? OR branch_id IS NULL) ORDER BY id ASC");
        $gr_st->execute([$cur_bid]);
        $grades = $gr_st->fetchAll();
    } else {
        $grades = $pdo->query("SELECT id, name FROM payscale_grades WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
    }

    $ph_w = ["status = 'Active'"]; $ph_p = [];
    branch_apply_filter($ph_w, $ph_p, 'branch_id');
    $ph_st = $pdo->prepare("SELECT id, ac_code, ac_head, category FROM payroll_heads WHERE " . implode(' AND ', $ph_w) . " ORDER BY ac_code ASC");
    $ph_st->execute($ph_p);
    $payroll_heads = $ph_st->fetchAll();

    // Salary Chart heads per branch & employee_type (to highlight matching chart heads)
    $chart_heads_by_type = [];
    try {
        $sc_w = ["status = 'Active'"]; $sc_p = [];
        branch_apply_filter($sc_w, $sc_p, 'branch_id');
        $sc_st = $pdo->prepare("SELECT employee_type_id, payrolls_head FROM salary_charts WHERE " . implode(' AND ', $sc_w));
        $sc_st->execute($sc_p);
        foreach ($sc_st->fetchAll() as $sc) {
            $chart_heads_by_type[(int) $sc['employee_type_id']][] = strtolower(trim((string) $sc['payrolls_head']));
        }
    } catch (Throwable $e) { /* salary_charts table may not exist yet */ }

    // Employees in current branch for cascading preview (branch_id + role_type -> emp_type -> designation)
    $emp_w = ["e.status = 'Active'", "e.is_current = 1"]; $emp_p = [];
    branch_apply_filter($emp_w, $emp_p, 'e.branch_id');
    $emp_st = $pdo->prepare(
        "SELECT e.id, e.employee_id, e.name, e.type AS role_type, e.employee_type_id, e.designation_id, d.title AS designation_name
         FROM employees e LEFT JOIN designations d ON d.id = e.designation_id
         WHERE " . implode(' AND ', $emp_w) . " ORDER BY e.name ASC"
    );
    $emp_st->execute($emp_p);
    $branch_employees = $emp_st->fetchAll();

    $existing_amounts = [];
    if ((int) $p['id'] > 0) {
        $ai = $pdo->prepare("SELECT payroll_head_id, amount FROM payroll_payscale_items WHERE payscale_id = ?");
        $ai->execute([$p['id']]);
        foreach ($ai->fetchAll() as $r) { $existing_amounts[(int) $r['payroll_head_id']] = $r['amount']; }
    }
    ?>
    <div class="card-custom">
        <?php if ($ps_err): ?><div class="alert alert-danger py-2"><?php echo psv($ps_err); ?></div><?php endif; ?>

        <div class="bg-warning bg-opacity-75 p-2 mb-3" style="width:40px;border-radius:4px;">
            <i class="fa-solid fa-bars text-white"></i>
        </div>

        <form method="POST" action="index.php?page=payroll_employee_payscale" id="payscaleForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">

            <ul class="nav nav-tabs border-0 mb-0" id="psTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active d-flex align-items-center gap-2 fw-bold" id="tab-general-btn" type="button" data-tab="general">
                        <i class="fa-solid fa-user"></i> General Information
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link d-flex align-items-center gap-2 fw-bold text-primary" id="tab-chart-btn" type="button" data-tab="chart">
                        <i class="fa-solid fa-file-lines"></i> Chart Information
                    </button>
                </li>
            </ul>

            <div class="border p-4" id="ps-pane-general">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Pay Scale Title <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <input type="text" name="title" class="form-control <?php echo ($ps_err && trim($p['title']) === '') ? 'is-invalid' : ''; ?>" value="<?php echo psv($p['title']); ?>" placeholder="e.g. Senior Teacher Scale" required>
                    </div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Role Type</label>
                    <div class="col-sm-6">
                        <select name="role_type" id="psRoleType" class="form-select" onchange="psCascadeEmployees()">
                            <option value="">-- All Role Types --</option>
                            <?php foreach ($role_types as $rt): ?>
                                <option value="<?php echo psv($rt); ?>" <?php echo (($p['role_type'] ?? '') === $rt) ? 'selected' : ''; ?>><?php echo psv($rt); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Employee Type <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="employee_type_id" id="psEmployeeType" class="form-select" required onchange="psCascadeEmployees()">
                            <option value="">Select Employee type</option>
                            <?php foreach ($employee_types as $et): ?>
                                <option value="<?php echo (int) $et['id']; ?>" <?php echo ((int) $p['employee_type_id'] === (int) $et['id']) ? 'selected' : ''; ?>><?php echo psv($et['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$employee_types): ?><small class="text-danger">প্রথমে "Employee Type" পেজ থেকে অন্তত একটা টাইপ যোগ করুন।</small><?php endif; ?>
                    </div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Designation Filter</label>
                    <div class="col-sm-6">
                        <select id="psDesignation" class="form-select" onchange="psCascadeEmployees()">
                            <option value="">-- All Designations --</option>
                            <?php foreach ($designations as $dg): ?>
                                <option value="<?php echo (int) $dg['id']; ?>" data-role="<?php echo psv($dg['type']); ?>"><?php echo psv($dg['title']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted" id="psEmpMatchPreview"></small>
                    </div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Grade <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="grade_id" class="form-select" required>
                            <option value="">Select Employee Grade</option>
                            <?php foreach ($grades as $g): ?>
                                <option value="<?php echo (int) $g['id']; ?>" <?php echo ((int) $p['grade_id'] === (int) $g['id']) ? 'selected' : ''; ?>><?php echo psv($g['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Basic Salary <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <input type="number" step="0.01" min="0" name="basic_salary" class="form-control" value="<?php echo psv($p['basic_salary']); ?>" placeholder="0.00" required>
                    </div>
                </div>

                <div class="row mb-1 align-items-center">
                    <label class="col-sm-3 col-form-label text-end">Status <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="status" class="form-select">
                            <option value="Active" <?php echo $p['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $p['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>
            </div>

            <div class="border p-4 d-none" id="ps-pane-chart">
                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Fee Type</th>
                                <th>Head Type</th>
                                <th style="width:200px;">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($payroll_heads): foreach ($payroll_heads as $h): ?>
                                <tr>
                                    <td><?php echo psv($h['ac_code'] . ' ' . $h['ac_head']); ?></td>
                                    <td><?php echo $h['category'] === 'Deduction' ? '<span class="text-danger fw-bold">Deduction</span>' : '<span class="text-success fw-bold">Addition</span>'; ?></td>
                                    <td>
                                        <input type="number" step="0.01" min="0" name="amount[<?php echo (int) $h['id']; ?>]" class="form-control" value="<?php echo psv($existing_amounts[(int) $h['id']] ?? '0.00'); ?>">
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="3" class="text-center text-muted py-3">কোনো Payroll Head পাওয়া যায়নি। আগে "Payroll Head" পেজ থেকে হেড যোগ করুন।</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit & Cancel buttons kept outside tab panes so they are ALWAYS visible & reachable -->
            <div class="mt-3">
                <?php if (($view === 'edit' && $ps_can_edit) || ($view === 'add' && $ps_can_add)): ?>
                    <button type="submit" name="save_payscale" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                <?php endif; ?>
                <a href="index.php?page=payroll_employee_payscale" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
            </div>
        </form>
    </div>

    <script>
    (function () {
        var btns = document.querySelectorAll('#psTabs .nav-link');
        var panes = { general: document.getElementById('ps-pane-general'), chart: document.getElementById('ps-pane-chart') };
        btns.forEach(function (btn) {
            btn.addEventListener('click', function () {
                btns.forEach(function (b) { b.classList.remove('active'); });
                btn.classList.add('active');
                Object.keys(panes).forEach(function (k) { panes[k].classList.add('d-none'); });
                panes[btn.getAttribute('data-tab')].classList.remove('d-none');
            });
        });
    })();

    var PS_EMPLOYEES = <?php echo json_encode($branch_employees, JSON_UNESCAPED_UNICODE); ?>;
    function psCascadeEmployees() {
        var role = document.getElementById('psRoleType')?.value || '';
        var etId = document.getElementById('psEmployeeType')?.value || '';
        var dgSel = document.getElementById('psDesignation');
        if (dgSel) {
            Array.from(dgSel.options).forEach(function (opt) {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = !!role && opt.dataset.role !== role;
            });
            if (dgSel.value && dgSel.options[dgSel.selectedIndex]?.hidden) { dgSel.value = ''; }
        }
        var dgId = dgSel ? dgSel.value : '';
        var matched = PS_EMPLOYEES.filter(function (e) {
            if (role && e.role_type !== role) return false;
            if (etId && String(e.employee_type_id) !== String(etId)) return false;
            if (dgId && String(e.designation_id) !== String(dgId)) return false;
            return true;
        });
        var prev = document.getElementById('psEmpMatchPreview');
        if (prev) {
            prev.textContent = 'এই ব্রাঞ্চে মিলে যাওয়া Active Employee: ' + matched.length + ' জন';
        }
    }
    psCascadeEmployees();
    </script>

<?php else: ?>
    <?php
    $f_title  = trim($_GET['f_title'] ?? '');
    $f_status = $_GET['f_status'] ?? 'All';
    $f_role   = trim($_GET['f_role'] ?? 'All');

    $where = [];
    $params = [];
    branch_apply_filter($where, $params, 'p.branch_id');
    if ($f_title !== '')     { $where[] = 'p.title LIKE ?'; $params[] = "%$f_title%"; }
    if ($f_status !== 'All') { $where[] = 'p.status = ?'; $params[] = $f_status; }
    if ($f_role !== 'All')   { $where[] = 'p.role_type = ?'; $params[] = $f_role; }

    $sql = "SELECT p.*, et.name AS employee_type_name, g.name AS grade_name
            FROM payroll_payscales p
            LEFT JOIN employee_types et ON et.id = p.employee_type_id
            LEFT JOIN payscale_grades g ON g.id = p.grade_id";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY p.title ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    ?>
    <div class="card-custom">
        <?php if ($ps_msg): ?><div class="alert alert-success py-2"><?php echo psv($ps_msg); ?></div><?php endif; ?>
        <?php if ($ps_err): ?><div class="alert alert-danger py-2"><?php echo psv($ps_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <?php if ($ps_can_add): ?>
                <a href="index.php?page=payroll_employee_payscale&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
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
            <input type="hidden" name="page" value="payroll_employee_payscale">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Srl.</th>
                            <th>Pay Scale Title</th>
                            <th>Role Type</th>
                            <th>Employee Type</th>
                            <th>Grade</th>
                            <th>Basic Salary</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th><input type="text" name="f_title" class="form-control form-control-sm" value="<?php echo psv($f_title); ?>"></th>
                            <th>
                                <select name="f_role" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_role === 'All' ? 'selected' : ''; ?>>All</option>
                                    <?php foreach ($role_types as $rt): ?>
                                        <option value="<?php echo psv($rt); ?>" <?php echo $f_role === $rt ? 'selected' : ''; ?>><?php echo psv($rt); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th></th>
                            <th></th>
                            <th></th>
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
                                <td><?php echo psv($row['title']); ?></td>
                                <td><?php echo psv($row['role_type'] ?: 'All'); ?></td>
                                <td><?php echo psv($row['employee_type_name'] ?? '—'); ?></td>
                                <td><?php echo psv($row['grade_name'] ?? '—'); ?></td>
                                <td><?php echo number_format((float) $row['basic_salary'], 2); ?></td>
                                <td><?php
                                    $ps_is_active = $row['status'] === 'Active';
                                    if ($ps_can_edit) {
                                        $ps_to = $ps_is_active ? 'Inactive' : 'Active';
                                        echo '<button type="button" class="badge border-0 ' . ($ps_is_active ? 'bg-success' : 'bg-secondary') . '" title="Click to make ' . $ps_to . '" onclick="return wcRowAction(\'index.php?page=payroll_employee_payscale\', \'toggle_status\', ' . (int) $row['id'] . ', \'স্ট্যাটাস ' . $ps_to . ' করবেন?\');">' . ($ps_is_active ? 'Active' : 'Inactive') . '</button>';
                                    } else {
                                        echo $ps_is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>';
                                    }
                                ?></td>
                                <td class="text-nowrap">
                                    <?php if ($ps_can_edit): ?>
                                        <a href="index.php?page=payroll_employee_payscale&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <?php endif; ?>
                                    <?php if ($ps_can_delete): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=payroll_employee_payscale', 'delete_payscale', <?php echo (int) $row['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="8" class="text-center text-muted py-3">No data found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
    </div>
<?php endif; ?>
