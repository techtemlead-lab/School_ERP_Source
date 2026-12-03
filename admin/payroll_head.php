<?php
// admin/payroll_head.php - Human Resource > Payroll Module > Payroll Head
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="alert alert-warning">HR / Payroll মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'payroll_head');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'payroll_head')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$ph_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'payroll_head') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_head', 'add'));
$ph_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'payroll_head') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_head', 'edit'));
$ph_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'payroll_head') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'payroll_head', 'delete'));

$ph_err = $_SESSION['ph_err'] ?? '';
$ph_msg = $_SESSION['ph_msg'] ?? '';
unset($_SESSION['ph_err'], $_SESSION['ph_msg']);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS payroll_heads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL DEFAULT NULL,
        category ENUM('Addition','Deduction') NOT NULL DEFAULT 'Addition',
        absent_deduction ENUM('Yes','No') NOT NULL DEFAULT 'No',
        parent_id INT NULL DEFAULT NULL,
        ac_code VARCHAR(50) NOT NULL,
        ac_head VARCHAR(150) NOT NULL,
        period_type ENUM('Monthly','Yearly') NOT NULL DEFAULT 'Monthly',
        has_child ENUM('Yes','No') NOT NULL DEFAULT 'No',
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_parent_id (parent_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
branch_ensure_column($pdo, 'payroll_heads');

function ph_branch_ok(PDO $pdo, int $id): bool
{
    [$bf_sql, $bf_p] = branch_sql_and('branch_id');
    $st = $pdo->prepare("SELECT 1 FROM payroll_heads WHERE id = ?{$bf_sql} LIMIT 1");
    $st->execute(array_merge([$id], $bf_p));
    return (bool) $st->fetchColumn();
}

function ph_would_cycle(PDO $pdo, int $id, int $parent_id): bool
{
    if ($id <= 0 || $parent_id <= 0) return false;
    if ($id === $parent_id) return true;
    $cur = $parent_id;
    $seen = [$id => true];
    for ($i = 0; $i < 25 && $cur > 0; $i++) {
        if (isset($seen[$cur])) return true;
        $seen[$cur] = true;
        $st = $pdo->prepare("SELECT parent_id FROM payroll_heads WHERE id = ? LIMIT 1");
        $st->execute([$cur]);
        $cur = (int) ($st->fetchColumn() ?: 0);
    }
    return false;
}

// -----------------------------------------------------------
// POST Handlers (Create / Update / Delete)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ph_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=payroll_head');
        exit();
    }

    if (isset($_POST['save_payroll_head'])) {
        $id               = (int) ($_POST['id'] ?? 0);
        if ($id > 0 && !$ph_can_edit) {
            $_SESSION['ph_err'] = 'আপনার Payroll Head এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_head');
            exit();
        }
        if ($id <= 0 && !$ph_can_add) {
            $_SESSION['ph_err'] = 'আপনার Payroll Head যোগ করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_head');
            exit();
        }
        if ($id > 0 && !ph_branch_ok($pdo, $id)) {
            $_SESSION['ph_err'] = 'Payroll Head আপনার Branch-এ পাওয়া যায়নি।';
            header('Location: index.php?page=payroll_head');
            exit();
        }

        $category         = ($_POST['category'] ?? 'Addition') === 'Deduction' ? 'Deduction' : 'Addition';
        $absent_deduction = ($_POST['absent_deduction'] ?? 'No') === 'Yes' ? 'Yes' : 'No';
        $parent_id        = (int) ($_POST['parent_id'] ?? 0);
        $ac_code          = trim($_POST['ac_code'] ?? '');
        $ac_head          = trim($_POST['ac_head'] ?? '');
        $period_type      = ($_POST['period_type'] ?? 'Monthly') === 'Yearly' ? 'Yearly' : 'Monthly';
        $has_child        = ($_POST['has_child'] ?? 'No') === 'Yes' ? 'Yes' : 'No';
        $status           = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($parent_id > 0) {
            if (!ph_branch_ok($pdo, $parent_id) || ph_would_cycle($pdo, $id, $parent_id)) {
                $parent_id = 0;
            }
        }

        if ($ac_code === '' || $ac_head === '') {
            $_SESSION['ph_err'] = 'A/C Code এবং A/C Head খালি রাখা যাবে না।';
            header('Location: index.php?page=payroll_head' . ($id > 0 ? '&view=edit&id=' . $id : '&view=add'));
            exit();
        } else {
            $parent_val = $parent_id > 0 ? $parent_id : null;
            if ($id > 0) {
                $stmt = $pdo->prepare("UPDATE payroll_heads SET category=?, absent_deduction=?, parent_id=?, ac_code=?, ac_head=?, period_type=?, has_child=?, status=? WHERE id=?");
                $stmt->execute([$category, $absent_deduction, $parent_val, $ac_code, $ac_head, $period_type, $has_child, $status, $id]);
                $_SESSION['ph_msg'] = 'Payroll Head আপডেট করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Update', "Payroll Head আপডেট করা হয়েছে: {$ac_code} - {$ac_head} ({$category})");
            } else {
                $branch_id = branch_id_for_insert();
                $stmt = $pdo->prepare("INSERT INTO payroll_heads (branch_id, category, absent_deduction, parent_id, ac_code, ac_head, period_type, has_child, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$branch_id, $category, $absent_deduction, $parent_val, $ac_code, $ac_head, $period_type, $has_child, $status]);
                $_SESSION['ph_msg'] = 'নতুন Payroll Head যোগ করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Create', "নতুন Payroll Head যোগ করা হয়েছে: {$ac_code} - {$ac_head} ({$category})");
            }
        }
    } elseif (isset($_POST['toggle_status'])) {
        if (!$ph_can_edit) {
            $_SESSION['ph_err'] = 'আপনার Payroll Head এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_head');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !ph_branch_ok($pdo, $id)) {
            $_SESSION['ph_err'] = 'Payroll Head আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $tg_row = $pdo->prepare("SELECT ac_code, ac_head, status FROM payroll_heads WHERE id = ?");
            $tg_row->execute([$id]);
            $tg_head = $tg_row->fetch();
            if (!$tg_head) {
                $_SESSION['ph_err'] = 'Payroll Head আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                $tg_new = ($tg_head['status'] === 'Active') ? 'Inactive' : 'Active';
                $pdo->prepare("UPDATE payroll_heads SET status = ? WHERE id = ?")->execute([$tg_new, $id]);
                $_SESSION['ph_msg'] = 'Payroll Head স্ট্যাটাস ' . $tg_new . ' করা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Update', "Payroll Head স্ট্যাটাস {$tg_new} করা হয়েছে: {$tg_head['ac_code']} - {$tg_head['ac_head']}");
            }
        }
    } elseif (isset($_POST['delete_payroll_head'])) {
        if (!$ph_can_delete) {
            $_SESSION['ph_err'] = 'আপনার Payroll Head ডিলিট করার অনুমতি নেই।';
            header('Location: index.php?page=payroll_head');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !ph_branch_ok($pdo, $id)) {
            $_SESSION['ph_err'] = 'Payroll Head আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM payroll_heads WHERE parent_id = ?");
            $chk->execute([$id]);
            if ($chk->fetchColumn() > 0) {
                $_SESSION['ph_err'] = 'এই Head-এর অধীনে Child Head আছে, আগে সেগুলো মুছুন বা Parent পরিবর্তন করুন।';
            } else {
                $del_row = $pdo->prepare("SELECT ac_code, ac_head FROM payroll_heads WHERE id = ?");
                $del_row->execute([$id]);
                $del_head = $del_row->fetch();
                $pdo->prepare("DELETE FROM payroll_heads WHERE id = ?")->execute([$id]);
                $_SESSION['ph_msg'] = 'Payroll Head মুছে ফেলা হয়েছে।';
                sec_log_activity($pdo, 'Payroll', 'Delete', "Payroll Head মুছে ফেলা হয়েছে: " . ($del_head ? "{$del_head['ac_code']} - {$del_head['ac_head']}" : "#$id"));
            }
        }
    }

    header('Location: index.php?page=payroll_head');
    exit();
}

$view = $_GET['view'] ?? 'list';
function phv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
?>

<?php if ($view === 'add' || $view === 'edit'): ?>
    <?php
    $edit_row = null;
    if ($view === 'edit') {
        $edit_id = (int) ($_GET['id'] ?? 0);
        if ($edit_id > 0 && ph_branch_ok($pdo, $edit_id)) {
            $stmt = $pdo->prepare("SELECT * FROM payroll_heads WHERE id = ?");
            $stmt->execute([$edit_id]);
            $edit_row = $stmt->fetch();
        }
        if (!$edit_row) {
            echo '<div class="card-custom"><div class="alert alert-danger mb-0">Payroll Head পাওয়া যায়নি।</div></div>';
            return;
        }
    }
    $p = $edit_row ?: [
        'id' => 0, 'category' => 'Addition', 'absent_deduction' => 'No', 'parent_id' => null,
        'ac_code' => '', 'ac_head' => '', 'period_type' => 'Monthly', 'has_child' => 'No', 'status' => 'Active',
    ];

    $pw = []; $pp = [];
    branch_apply_filter($pw, $pp, 'branch_id');
    if ((int) $p['id'] > 0) {
        $pw[] = 'id != ?';
        $pp[] = (int) $p['id'];
    }
    $psql = "SELECT id, ac_code, ac_head, category FROM payroll_heads" . ($pw ? ' WHERE ' . implode(' AND ', $pw) : '') . " ORDER BY ac_head ASC";
    $pstmt = $pdo->prepare($psql);
    $pstmt->execute($pp);
    $parent_options = $pstmt->fetchAll();
    ?>
    <div class="card-custom">
        <?php if ($ph_err): ?><div class="alert alert-danger py-2"><?php echo phv($ph_err); ?></div><?php endif; ?>

        <div class="bg-warning bg-opacity-75 p-2 mb-4" style="width:40px;border-radius:4px;">
            <i class="fa-solid fa-bars text-white"></i>
        </div>

        <form method="POST" action="index.php?page=payroll_head">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $p['id']; ?>">

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">A/C Category</label>
                <div class="col-sm-8 d-flex gap-4 align-items-center">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="category" id="cat_addition" value="Addition" <?php echo $p['category'] === 'Addition' ? 'checked' : ''; ?> onchange="phFilterParents()">
                        <label class="form-check-label" for="cat_addition">Addition</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="category" id="cat_deduction" value="Deduction" <?php echo $p['category'] === 'Deduction' ? 'checked' : ''; ?> onchange="phFilterParents()">
                        <label class="form-check-label" for="cat_deduction">Deduction</label>
                    </div>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Absent Deduction?</label>
                <div class="col-sm-8 d-flex gap-4 align-items-center">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="absent_deduction" id="ad_yes" value="Yes" <?php echo $p['absent_deduction'] === 'Yes' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="ad_yes">Yes</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="absent_deduction" id="ad_no" value="No" <?php echo $p['absent_deduction'] === 'No' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="ad_no">No</label>
                    </div>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">A/C Parents</label>
                <div class="col-sm-6">
                    <select name="parent_id" id="phParentSelect" class="form-select">
                        <option value="">-- Top Level (No Parent) --</option>
                        <?php foreach ($parent_options as $po): ?>
                            <option value="<?php echo (int) $po['id']; ?>" data-category="<?php echo phv($po['category']); ?>" <?php echo ((int) ($p['parent_id'] ?? 0) === (int) $po['id']) ? 'selected' : ''; ?>>
                                <?php echo phv($po['ac_code'] . ' - ' . $po['ac_head'] . ' (' . $po['category'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">A/C Code <span class="text-danger">*</span></label>
                <div class="col-sm-6">
                    <input type="text" name="ac_code" class="form-control <?php echo ($ph_err && trim($p['ac_code']) === '') ? 'is-invalid' : ''; ?>" value="<?php echo phv($p['ac_code']); ?>" placeholder="e.g. 1001" required>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">A/C Head <span class="text-danger">*</span></label>
                <div class="col-sm-6">
                    <input type="text" name="ac_head" class="form-control <?php echo ($ph_err && trim($p['ac_head']) === '') ? 'is-invalid' : ''; ?>" value="<?php echo phv($p['ac_head']); ?>" placeholder="e.g. Basic Salary" required>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Yearly / Monthly <span class="text-danger">*</span></label>
                <div class="col-sm-8 d-flex gap-4 align-items-center">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="period_type" id="pt_monthly" value="Monthly" <?php echo $p['period_type'] === 'Monthly' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="pt_monthly">Monthly</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="period_type" id="pt_yearly" value="Yearly" <?php echo $p['period_type'] === 'Yearly' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="pt_yearly">Yearly</label>
                    </div>
                </div>
            </div>

            <div class="row mb-4 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Has Child? <span class="text-danger">*</span></label>
                <div class="col-sm-8 d-flex gap-4 align-items-center">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="has_child" id="hc_yes" value="Yes" <?php echo $p['has_child'] === 'Yes' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="hc_yes">Yes</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="has_child" id="hc_no" value="No" <?php echo $p['has_child'] === 'No' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="hc_no">No</label>
                    </div>
                </div>
            </div>

            <div class="row mb-4 align-items-center">
                <label class="col-sm-3 col-form-label text-end">Status <span class="text-danger">*</span></label>
                <div class="col-sm-6">
                    <select name="status" class="form-select">
                        <option value="Active" <?php echo $p['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Inactive" <?php echo $p['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <hr>
            <div class="row">
                <div class="col-sm-6 offset-sm-3">
                    <?php if (($view === 'edit' && $ph_can_edit) || ($view === 'add' && $ph_can_add)): ?>
                        <button type="submit" name="save_payroll_head" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                    <?php endif; ?>
                    <a href="index.php?page=payroll_head" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
    <script>
    function phFilterParents() {
        var cat = document.querySelector('input[name="category"]:checked')?.value || 'Addition';
        var sel = document.getElementById('phParentSelect');
        if (!sel) return;
        Array.from(sel.options).forEach(function (opt) {
            if (!opt.value) { opt.hidden = false; return; }
            opt.hidden = opt.dataset.category && opt.dataset.category !== cat;
        });
        if (sel.value && sel.options[sel.selectedIndex]?.hidden) {
            sel.value = '';
        }
    }
    phFilterParents();
    </script>

<?php else: ?>
    <?php
    $f_category = $_GET['f_category'] ?? 'All';
    $f_head     = trim($_GET['f_head'] ?? '');
    $f_status   = $_GET['f_status'] ?? 'All';

    $where = [];
    $params = [];
    branch_apply_filter($where, $params, 'ph.branch_id');
    if ($f_category !== 'All') { $where[] = 'ph.category = ?'; $params[] = $f_category; }
    if ($f_head !== '')        { $where[] = '(ph.ac_head LIKE ? OR ph.ac_code LIKE ?)'; $params[] = "%$f_head%"; $params[] = "%$f_head%"; }
    if ($f_status !== 'All')   { $where[] = 'ph.status = ?'; $params[] = $f_status; }

    $sql = "SELECT ph.*, parent.ac_head AS parent_head FROM payroll_heads ph LEFT JOIN payroll_heads parent ON parent.id = ph.parent_id";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    $sql .= " ORDER BY ph.ac_code ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    ?>
    <div class="card-custom">
        <?php if ($ph_msg): ?><div class="alert alert-success py-2"><?php echo phv($ph_msg); ?></div><?php endif; ?>
        <?php if ($ph_err): ?><div class="alert alert-danger py-2"><?php echo phv($ph_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <?php if ($ph_can_add): ?>
                <a href="index.php?page=payroll_head&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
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
            <input type="hidden" name="page" value="payroll_head">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Srl.</th>
                            <th>Category</th>
                            <th>Absent Ded.</th>
                            <th>Parent</th>
                            <th>A/C Code</th>
                            <th>A/C Head</th>
                            <th>Period</th>
                            <th>Has Child</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th>
                                <select name="f_category" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_category === 'All' ? 'selected' : ''; ?>>All</option>
                                    <option value="Addition" <?php echo $f_category === 'Addition' ? 'selected' : ''; ?>>Addition</option>
                                    <option value="Deduction" <?php echo $f_category === 'Deduction' ? 'selected' : ''; ?>>Deduction</option>
                                </select>
                            </th>
                            <th></th>
                            <th></th>
                            <th></th>
                            <th><input type="text" name="f_head" class="form-control form-control-sm" placeholder="Code / Head" value="<?php echo phv($f_head); ?>"></th>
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
                                <td><?php echo $row['category'] === 'Addition' ? '<span class="badge bg-success">Addition</span>' : '<span class="badge bg-danger">Deduction</span>'; ?></td>
                                <td><?php echo phv($row['absent_deduction']); ?></td>
                                <td><?php echo $row['parent_head'] ? phv($row['parent_head']) : '<span class="text-muted">— Top Level —</span>'; ?></td>
                                <td><?php echo phv($row['ac_code']); ?></td>
                                <td><?php echo phv($row['ac_head']); ?></td>
                                <td><?php echo phv($row['period_type']); ?></td>
                                <td><?php echo phv($row['has_child']); ?></td>
                                <td><?php
                                    $ph_is_active = $row['status'] === 'Active';
                                    if ($ph_can_edit) {
                                        $ph_to = $ph_is_active ? 'Inactive' : 'Active';
                                        echo '<button type="button" class="badge border-0 ' . ($ph_is_active ? 'bg-success' : 'bg-secondary') . '" title="Click to make ' . $ph_to . '" onclick="return wcRowAction(\'index.php?page=payroll_head\', \'toggle_status\', ' . (int) $row['id'] . ', \'স্ট্যাটাস ' . $ph_to . ' করবেন?\');">' . ($ph_is_active ? 'Active' : 'Inactive') . '</button>';
                                    } else {
                                        echo $ph_is_active ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>';
                                    }
                                ?></td>
                                <td class="text-nowrap">
                                    <?php if ($ph_can_edit): ?>
                                        <a href="index.php?page=payroll_head&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <?php endif; ?>
                                    <?php if ($ph_can_delete): ?>
                                        <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=payroll_head', 'delete_payroll_head', <?php echo (int) $row['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="10" class="text-center text-muted py-3">No data found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>
    </div>
<?php endif; ?>
