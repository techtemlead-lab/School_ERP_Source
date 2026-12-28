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

require_once __DIR__ . '/../config/leave_application_helpers.php';
la_ensure_schema($pdo);
la_ensure_default_leave_types($pdo);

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
        $id = (int) ($_POST['id'] ?? 0);
        $return_to_review = !empty($_POST['return_to_review']);
        if (!$lm_can_edit) {
            $_SESSION['lm_err'] = 'আপনার Leave Approve/Reject করার অনুমতি নেই।';
        } else {
            $is_approve   = isset($_POST['approve_leave']);
            $new_approval = $is_approve ? 'Approved' : 'Rejected';
            $new_status   = $is_approve ? 'Active' : 'Inactive';
            $reviewer     = (string) ($_SESSION['admin_user'] ?? 'Admin');
            [$bf_sql, $bf_p] = branch_sql_and('lr.branch_id');
            $chk_st = $pdo->prepare(
                "SELECT lr.*, e.name AS employee_name, lt.title AS leave_type_title, lt.short_title
                 FROM leave_registers lr
                 LEFT JOIN employees e ON e.id = lr.employee_id
                 LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id
                 WHERE lr.id = ?{$bf_sql}"
            );
            $chk_st->execute(array_merge([$id], $bf_p));
            $chk_row = $chk_st->fetch(PDO::FETCH_ASSOC);
            if (!$chk_row) {
                $_SESSION['lm_err'] = 'Leave Entry আপনার Branch-এ পাওয়া যায়নি।';
            } else {
                $sanc_from = trim((string) ($_POST['sanction_from_date'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sanc_from)) {
                    $sanc_from = (string) $chk_row['from_date'];
                }
                $sanc_to = trim((string) ($_POST['sanction_to_date'] ?? ''));
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $sanc_to) || strtotime($sanc_to) < strtotime($sanc_from)) {
                    $sanc_to = (strtotime((string) $chk_row['to_date']) >= strtotime($sanc_from)) ? (string) $chk_row['to_date'] : $sanc_from;
                }
                $sanc_days = (int) ((strtotime($sanc_to) - strtotime($sanc_from)) / 86400) + 1;

                $cat_box = trim((string) ($chk_row['leave_category_box'] ?? '')) ?: la_infer_category_box((string) ($chk_row['leave_type_title'] ?? ''), (string) ($chk_row['short_title'] ?? ''));
                $default_sanc_map = [
                    'নৈমিত্তিক'   => 'নৈমিত্তিক ছুটি',
                    'অর্জিত'      => 'অর্জিতছুটি',
                    'চিকিৎসা'     => 'চিকিৎসা প্রত্যয়নপত্র বলে ছুটি',
                    'মাতৃত্বজনিত' => 'মাতৃত্বজনিত ছুটি',
                ];
                $sanc_lbl = trim((string) ($_POST['sanction_leave_label'] ?? ''));
                if ($sanc_lbl === '') {
                    $sanc_lbl = $default_sanc_map[$cat_box] ?? ($cat_box . ' ছুটি');
                }
                $sanc_pay = trim((string) ($_POST['sanction_pay_type'] ?? ''));
                if (!in_array($sanc_pay, ['পূর্ণ বেতন', 'অর্ধ বেতনে', 'বিনা বেতনে'], true)) {
                    $sanc_pay = (($chk_row['pay_category_box'] ?? '') === 'অবৈতনিক' || $cat_box === 'অবৈতনিক') ? 'বিনা বেতনে' : 'পূর্ণ বেতন';
                }
                $review_note = trim((string) ($_POST['admin_review_note'] ?? ''));

                [$bf_u, $bf_up] = branch_sql_and('branch_id');
                if ($is_approve) {
                    $pdo->prepare(
                        "UPDATE leave_registers
                         SET approval_status = 'Approved', status = 'Active',
                             from_date = ?, to_date = ?, total_days = ?,
                             sanction_from_date = ?, sanction_to_date = ?,
                             sanction_leave_label = ?, sanction_pay_type = ?,
                             admin_review_note = ?, reviewed_by = ?, reviewed_at = NOW()
                         WHERE id = ?{$bf_u}"
                    )->execute(array_merge([
                        $sanc_from, $sanc_to, $sanc_days,
                        $sanc_from, $sanc_to,
                        mb_substr($sanc_lbl, 0, 120),
                        mb_substr($sanc_pay, 0, 60),
                        $review_note !== '' ? mb_substr($review_note, 0, 255) : null,
                        $reviewer,
                        $id,
                    ], $bf_up));
                } else {
                    $pdo->prepare(
                        "UPDATE leave_registers
                         SET approval_status = 'Rejected', status = 'Inactive',
                             admin_review_note = ?, reviewed_by = ?, reviewed_at = NOW()
                         WHERE id = ?{$bf_u}"
                    )->execute(array_merge([
                        $review_note !== '' ? mb_substr($review_note, 0, 255) : null,
                        $reviewer,
                        $id,
                    ], $bf_up));
                }
                sec_log_activity($pdo, 'Leave', 'Update', "Leave {$new_approval} করা হয়েছে: " . ($chk_row['employee_name'] ?? "#$id") . " ({$sanc_from} - {$sanc_to})");
                $_SESSION['lm_msg'] = $is_approve
                    ? "ছুটির আবেদন সফলভাবে মঞ্জুর (Approved) করা হয়েছে।"
                    : "ছুটির আবেদন নামঞ্জুর (Rejected) করা হয়েছে (ছুটি কার্যকর হবে না)।";
            }
        }
        $redir = $return_to_review && $id > 0
            ? ('index.php?page=leave_manage&view=review&id=' . $id)
            : 'index.php?page=leave_manage';
        header('Location: ' . $redir);
        exit();
    }
}

function lmv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

// =========================================================================
// REVIEW & PRINT OFFICIAL BANGLA LEAVE APPLICATION ("ছুটির জন্য আবেদন পত্র")
// =========================================================================
if (($_GET['view'] ?? '') === 'review') {
    $rev_id = (int) ($_GET['id'] ?? 0);
    [$bf_sql, $bf_p] = branch_sql_and('lr.branch_id');
    $rev_st = $pdo->prepare(
        "SELECT lr.*, et.name AS employee_type_name, e.name AS employee_name,
                e.employee_id AS employee_code, dg.title AS designation_title,
                lt.title AS leave_type_title, lt.short_title
         FROM leave_registers lr
         LEFT JOIN employee_types et ON et.id = lr.employee_type_id
         LEFT JOIN employees e ON e.id = lr.employee_id
         LEFT JOIN designations dg ON dg.id = e.designation_id
         LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id
         WHERE lr.id = ?{$bf_sql}
         LIMIT 1"
    );
    $rev_st->execute(array_merge([$rev_id], $bf_p));
    $rev_row = $rev_st->fetch(PDO::FETCH_ASSOC);

    if (!$rev_row) {
        echo '<div class="card-custom"><div class="alert alert-danger mb-2">ছুটির আবেদন খুঁজে পাওয়া যায়নি।</div>'
            . '<a href="index.php?page=leave_manage" class="btn btn-sm btn-secondary">তালিকায় ফিরে যান</a></div>';
        return;
    }

    $school_hdr = la_resolve_school_header($pdo, '../');
    $ap_st = (string) ($rev_row['approval_status'] ?? 'Approved');
    $ap_cls = $ap_st === 'Approved' ? 'bg-success' : ($ap_st === 'Rejected' ? 'bg-danger' : 'bg-warning text-dark');
    $ap_lbl = $ap_st === 'Approved' ? 'মঞ্জুরকৃত (Approved)' : ($ap_st === 'Rejected' ? 'নামঞ্জুর (Rejected)' : 'রিভিউয়ের অপেক্ষায় (Pending)');

    $cat_box = trim((string) ($rev_row['leave_category_box'] ?? '')) ?: la_infer_category_box((string) ($rev_row['leave_type_title'] ?? ''), (string) ($rev_row['short_title'] ?? ''));
    $sanc_map = [
        'নৈমিত্তিক'   => 'নৈমিত্তিক ছুটি',
        'অর্জিত'      => 'অর্জিতছুটি',
        'চিকিৎসা'     => 'চিকিৎসা প্রত্যয়নপত্র বলে ছুটি',
        'মাতৃত্বজনিত' => 'মাতৃত্বজনিত ছুটি',
    ];
    $cur_sanc_lbl = trim((string) ($rev_row['sanction_leave_label'] ?? '')) ?: ($sanc_map[$cat_box] ?? 'নৈমিত্তিক ছুটি');
    $cur_sanc_pay = trim((string) ($rev_row['sanction_pay_type'] ?? '')) ?: ((($rev_row['pay_category_box'] ?? '') === 'অবৈতনিক' || $cat_box === 'অবৈতনিক') ? 'বিনা বেতনে' : 'পূর্ণ বেতন');
    $cur_sanc_from = !empty($rev_row['sanction_from_date']) ? (string) $rev_row['sanction_from_date'] : (string) $rev_row['from_date'];
    $cur_sanc_to   = !empty($rev_row['sanction_to_date']) ? (string) $rev_row['sanction_to_date'] : (string) $rev_row['to_date'];

    echo '<style>' . la_official_form_css(true) . '</style>';
    ?>
    <div class="no-print card-custom mb-3 py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <a href="index.php?page=leave_manage" class="btn btn-sm btn-outline-secondary fw-bold">
                <i class="fa-solid fa-arrow-left me-1"></i> ছুটির রেজিস্টারে ফিরে যান
            </a>
            <span class="badge <?php echo $ap_cls; ?> px-2 py-1"><?php echo lmv($ap_lbl); ?></span>
        </div>
        <button type="button" class="btn btn-sm btn-primary fw-bold px-3" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i> আবেদনপত্র প্রিন্ট করুন
        </button>
    </div>

    <?php if ($lm_msg): ?><div class="no-print alert alert-success py-2"><?php echo lmv($lm_msg); ?></div><?php endif; ?>
    <?php if ($lm_err): ?><div class="no-print alert alert-danger py-2"><?php echo lmv($lm_err); ?></div><?php endif; ?>

    <?php if ($lm_can_edit): ?>
    <div class="no-print card-custom mb-3 border-start border-4 border-primary">
        <h6 class="fw-bold mb-2 text-primary">
            <i class="fa-solid fa-gavel me-1"></i> ছুটি রিভিউ ও মঞ্জুরের আদেশ প্যানেল (Admin Review &amp; Sanction Order)
        </h6>
        <form method="POST" action="index.php?page=leave_manage">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $rev_row['id']; ?>">
            <input type="hidden" name="return_to_review" value="1">
            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">মঞ্জুরকৃত শুরু তারিখ</label>
                    <input type="date" name="sanction_from_date" class="form-control form-control-sm" value="<?php echo lmv($cur_sanc_from); ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">মঞ্জুরকৃত শেষ তারিখ</label>
                    <input type="date" name="sanction_to_date" class="form-control form-control-sm" value="<?php echo lmv($cur_sanc_to); ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">মঞ্জুরকৃত ছুটির ধরণ</label>
                    <select name="sanction_leave_label" class="form-select form-select-sm">
                        <?php foreach (['নৈমিত্তিক ছুটি', 'অর্জিতছুটি', 'চিকিৎসা প্রত্যয়নপত্র বলে ছুটি', 'মাতৃত্বজনিত ছুটি', 'শিক্ষা ছুটি'] as $sl): ?>
                            <option value="<?php echo lmv($sl); ?>" <?php echo $cur_sanc_lbl === $sl ? 'selected' : ''; ?>><?php echo lmv($sl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">বেতনের ধরণ</label>
                    <select name="sanction_pay_type" class="form-select form-select-sm">
                        <?php foreach (['পূর্ণ বেতন', 'অর্ধ বেতনে', 'বিনা বেতনে'] as $sp): ?>
                            <option value="<?php echo lmv($sp); ?>" <?php echo $cur_sanc_pay === $sp ? 'selected' : ''; ?>><?php echo lmv($sp); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">মন্তব্য (ঐচ্ছিক)</label>
                    <input type="text" name="admin_review_note" class="form-control form-control-sm"
                           value="<?php echo lmv($rev_row['admin_review_note'] ?? ''); ?>" placeholder="রিভিউ নোট (যদি থাকে)">
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="submit" name="reject_leave" class="btn btn-sm btn-danger fw-bold px-3"
                        onclick="return confirm('এই ছুটির আবেদনটি নামঞ্জুর (Reject) করবেন? নামঞ্জুর করলে ছুটি কার্যকর হবে না।');">
                    <i class="fa-solid fa-xmark me-1"></i> নামঞ্জুর করুন (Reject)
                </button>
                <button type="submit" name="approve_leave" class="btn btn-sm btn-success fw-bold px-3"
                        onclick="return confirm('উপরের আদেশ অনুযায়ী ছুটির আবেদনটি একসেপ্ট / মঞ্জুর (Approve) করবেন?');">
                    <i class="fa-solid fa-check me-1"></i> একসেপ্ট ও মঞ্জুর করুন (Accept &amp; Approve)
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="pb-4" style="overflow-x:auto;">
        <?php echo la_render_official_leave_form_html($rev_row, $school_hdr); ?>
    </div>
    <?php
    return;
}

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
$sql .= " ORDER BY (lr.approval_status = 'Pending') DESC, lr.from_date DESC, lr.id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Count pending applications in current branch
$pend_w = ["lr.approval_status = 'Pending'"];
$pend_p = [];
branch_apply_filter($pend_w, $pend_p, 'lr.branch_id');
$pend_st = $pdo->prepare("SELECT COUNT(*) FROM leave_registers lr WHERE " . implode(' AND ', $pend_w));
$pend_st->execute($pend_p);
$pending_total_cnt = (int) $pend_st->fetchColumn();
?>
<div class="card-custom">
    <?php if ($lm_msg): ?><div class="alert alert-success py-2"><?php echo lmv($lm_msg); ?></div><?php endif; ?>
    <?php if ($lm_err): ?><div class="alert alert-danger py-2"><?php echo lmv($lm_err); ?></div><?php endif; ?>
    <?php if ($pending_total_cnt > 0): ?>
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 mb-3">
            <div>
                <i class="fa-solid fa-bell me-1"></i>
                <strong><?php echo $pending_total_cnt; ?> টি ছুটির আবেদন রিভিউয়ের অপেক্ষায় আছে:</strong> আবেদনপত্র দেখে একসেপ্ট (Approve) করলে ছুটি মঞ্জুর হবে, নামঞ্জুর (Reject) করলে কার্যকর হবে না।
            </div>
            <?php if ($f_approval !== 'Pending'): ?>
                <a href="index.php?page=leave_manage&f_approval=Pending" class="btn btn-sm btn-dark fw-bold">শুধু Pending আবেদন দেখুন</a>
            <?php else: ?>
                <a href="index.php?page=leave_manage" class="btn btn-sm btn-outline-dark fw-bold">সব আবেদন দেখুন</a>
            <?php endif; ?>
        </div>
    <?php endif; ?>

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
                                <a href="index.php?page=leave_manage&view=review&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-primary" title="ছুটির আবেদনপত্র রিভিউ ও প্রিন্ট করুন"><i class="fa-solid fa-file-signature"></i> ফরম / রিভিউ</a>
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
