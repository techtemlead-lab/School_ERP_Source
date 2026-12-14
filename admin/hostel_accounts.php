<?php
// admin/hostel_accounts.php - Hostel Management > Daily Expenses & Monthly Income/Expense Statement
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hac_msg = $_SESSION['hac_msg'] ?? '';
$hac_err = $_SESSION['hac_err'] ?? '';
unset($_SESSION['hac_msg'], $_SESSION['hac_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_accounts', 'add');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_accounts', 'delete');
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

$tab = (string) ($_GET['tab'] ?? 'expenses');
if (!in_array($tab, ['expenses', 'monthly'], true)) { $tab = 'expenses'; }

$fMonth = trim((string) ($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $fMonth)) { $fMonth = date('Y-m'); }
$fBldg = (int) ($_GET['building_id'] ?? 0);
$fCat  = trim((string) ($_GET['category'] ?? ''));

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hac_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=hostel_accounts&tab=' . urlencode($tab) . '&month=' . urlencode($fMonth));
        exit();
    }

    if (isset($_POST['save_expense'])) {
        if (!$canAdd) {
            $_SESSION['hac_err'] = 'দৈনিক খরচ যুক্ত করার অনুমতি নেই।';
        } else {
            $bldgId  = (int) ($_POST['building_id'] ?? 0) ?: null;
            $expDate = trim((string) ($_POST['expense_date'] ?? date('Y-m-d')));
            $cat     = trim((string) ($_POST['category'] ?? ''));
            $title   = trim((string) ($_POST['title'] ?? ''));
            $amount  = max(0.0, round((float) ($_POST['amount'] ?? 0), 2));
            $method  = trim((string) ($_POST['payment_method'] ?? 'Cash'));
            $voucher = trim((string) ($_POST['voucher_no'] ?? ''));
            $paidTo  = trim((string) ($_POST['paid_to'] ?? ''));
            $notes   = trim((string) ($_POST['notes'] ?? ''));

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expDate)) { $expDate = date('Y-m-d'); }
            if ($title === '' || $amount <= 0) {
                $_SESSION['hac_err'] = 'খরচের বিবরণ এবং টাকার পরিমাণ শূন্যের বেশি হতে হবে।';
            } else {
                $bid = branch_id_for_insert();
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                $pdo->prepare(
                    "INSERT INTO hostel_expenses (branch_id, building_id, expense_date, category, title, amount, payment_method, voucher_no, paid_to, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, $bldgId, $expDate, mb_substr($cat ?: 'Other Hostel Expense', 0, 80), mb_substr($title, 0, 180),
                    $amount, mb_substr($method, 0, 40), ($voucher ?: null), ($paidTo ?: null), ($notes ?: null), $actor
                ]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Hostel', 'Create', "হোস্টেল খরচ যুক্ত হয়েছে: {$title} — ৳{$amount}");
                }
                $_SESSION['hac_msg'] = "হোস্টেল খরচ সংরক্ষণ করা হয়েছে (৳" . number_format($amount, 2) . ")।";
                $fMonth = substr($expDate, 0, 7);
            }
        }
        header('Location: index.php?page=hostel_accounts&tab=expenses&month=' . urlencode($fMonth));
        exit();
    } elseif (isset($_POST['delete_expense'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $row = hostel_scoped_row($pdo, 'hostel_expenses', $id);
        if ($row && $canDelete) {
            $pdo->prepare("DELETE FROM hostel_expenses WHERE id=?")->execute([$id]);
            $_SESSION['hac_msg'] = 'খরচের এন্ট্রি মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=hostel_accounts&tab=expenses&month=' . urlencode($fMonth));
        exit();
    } elseif (isset($_POST['save_other_income'])) {
        if (!$canAdd) {
            $_SESSION['hac_err'] = 'আয় যুক্ত করার অনুমতি নেই।';
        } else {
            $bldgId   = (int) ($_POST['building_id'] ?? 0) ?: null;
            $incDate  = trim((string) ($_POST['income_date'] ?? date('Y-m-d')));
            $cat      = trim((string) ($_POST['category'] ?? 'Other Hostel Income'));
            $title    = trim((string) ($_POST['title'] ?? ''));
            $amount   = max(0.0, round((float) ($_POST['amount'] ?? 0), 2));
            $method   = trim((string) ($_POST['payment_method'] ?? 'Cash'));
            $rcpNo    = trim((string) ($_POST['receipt_no'] ?? ''));
            $recvFrom = trim((string) ($_POST['received_from'] ?? ''));
            $notes    = trim((string) ($_POST['notes'] ?? ''));

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $incDate)) { $incDate = date('Y-m-d'); }
            if ($title === '' || $amount <= 0) {
                $_SESSION['hac_err'] = 'আয়ের বিবরণ এবং পরিমাণ শূন্যের বেশি হতে হবে।';
            } else {
                $bid = branch_id_for_insert();
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                $pdo->prepare(
                    "INSERT INTO hostel_other_incomes (branch_id, building_id, income_date, category, title, amount, payment_method, receipt_no, received_from, notes, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, $bldgId, $incDate, mb_substr($cat, 0, 80), mb_substr($title, 0, 180),
                    $amount, mb_substr($method, 0, 40), ($rcpNo ?: null), ($recvFrom ?: null), ($notes ?: null), $actor
                ]);
                $_SESSION['hac_msg'] = "অন্যান্য হোস্টেল আয় সংরক্ষণ হয়েছে (৳" . number_format($amount, 2) . ")।";
                $fMonth = substr($incDate, 0, 7);
            }
        }
        header('Location: index.php?page=hostel_accounts&tab=monthly&month=' . urlencode($fMonth));
        exit();
    } elseif (isset($_POST['delete_other_income'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $row = hostel_scoped_row($pdo, 'hostel_other_incomes', $id);
        if ($row && $canDelete) {
            $pdo->prepare("DELETE FROM hostel_other_incomes WHERE id=?")->execute([$id]);
            $_SESSION['hac_msg'] = 'আয়ের এন্ট্রি মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=hostel_accounts&tab=monthly&month=' . urlencode($fMonth));
        exit();
    }
}

$monthStart = $fMonth . '-01';
$monthEnd   = date('Y-m-t', strtotime($monthStart));

// Buildings
$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'branch_id');
$stB = $pdo->prepare("SELECT id, name FROM hostel_buildings" . ($wB ? ' WHERE ' . implode(' AND ', $wB) : '') . " ORDER BY name ASC");
$stB->execute($pB);
$buildings = $stB->fetchAll(PDO::FETCH_ASSOC);

// Expenses for month
$wExp = ["e.expense_date BETWEEN ? AND ?"]; $pExp = [$monthStart, $monthEnd];
branch_apply_filter($wExp, $pExp, 'e.branch_id');
if ($fBldg > 0) { $wExp[] = 'e.building_id = ?'; $pExp[] = $fBldg; }
if ($fCat !== '') { $wExp[] = 'e.category = ?'; $pExp[] = $fCat; }
$stExp = $pdo->prepare(
    "SELECT e.*, b.name AS building_name FROM hostel_expenses e LEFT JOIN hostel_buildings b ON b.id = e.building_id
     WHERE " . implode(' AND ', $wExp) . " ORDER BY e.expense_date DESC, e.id DESC"
);
$stExp->execute($pExp);
$expenses = $stExp->fetchAll(PDO::FETCH_ASSOC);

$totalExpense = 0.0;
$expByCat = [];
foreach ($expenses as $ex) {
    $amt = (float) $ex['amount'];
    $totalExpense += $amt;
    $c = (string) $ex['category'];
    $expByCat[$c] = ($expByCat[$c] ?? 0.0) + $amt;
}
arsort($expByCat);

// Monthly Income Calculations (Fees Collected + Guest Meals + Other Hostel Income)
$wFee = ["inv.month_year = ?"]; $pFee = [$fMonth];
branch_apply_filter($wFee, $pFee, 'inv.branch_id');
$feeJoin = $fBldg > 0 ? " INNER JOIN hostel_allocations a ON a.id = inv.allocation_id AND a.building_id = " . (int) $fBldg : "";
$stFee = $pdo->prepare(
    "SELECT COALESCE(SUM(inv.net_amount),0) AS billed, COALESCE(SUM(inv.paid_amount),0) AS collected
     FROM hostel_fee_invoices inv $feeJoin WHERE " . implode(' AND ', $wFee)
);
$stFee->execute($pFee);
$feeAgg = $stFee->fetch(PDO::FETCH_ASSOC) ?: [];
$feeBilled    = (float) ($feeAgg['billed'] ?? 0);
$feeCollected = (float) ($feeAgg['collected'] ?? 0);
$feeDue       = max(0.0, $feeBilled - $feeCollected);

$wGm = ["log_date BETWEEN ? AND ?"]; $pGm = [$monthStart, $monthEnd];
branch_apply_filter($wGm, $pGm, 'branch_id');
$stGm = $pdo->prepare("SELECT COALESCE(SUM(guest_fee_total),0) FROM hostel_mess_logs WHERE " . implode(' AND ', $wGm));
$stGm->execute($pGm);
$guestMealIncome = ($fBldg > 0) ? 0.0 : (float) $stGm->fetchColumn();

$wOi = ["oi.income_date BETWEEN ? AND ?"]; $pOi = [$monthStart, $monthEnd];
branch_apply_filter($wOi, $pOi, 'oi.branch_id');
if ($fBldg > 0) { $wOi[] = 'oi.building_id = ?'; $pOi[] = $fBldg; }
$stOi = $pdo->prepare(
    "SELECT oi.*, b.name AS building_name FROM hostel_other_incomes oi LEFT JOIN hostel_buildings b ON b.id = oi.building_id
     WHERE " . implode(' AND ', $wOi) . " ORDER BY oi.income_date DESC, oi.id DESC"
);
$stOi->execute($pOi);
$otherIncomes = $stOi->fetchAll(PDO::FETCH_ASSOC);
$otherIncTotal = 0.0;
foreach ($otherIncomes as $oi) { $otherIncTotal += (float) $oi['amount']; }

$totalIncome = $feeCollected + $guestMealIncome + $otherIncTotal;
$netBalance  = $totalIncome - $totalExpense;

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if ($tab === 'monthly') {
        $rows = [
            ['Income', 'Hostel Monthly Fee Collection', number_format($feeCollected, 2, '.', '')],
            ['Income', 'Mess Guest Meal Revenue', number_format($guestMealIncome, 2, '.', '')],
            ['Income', 'Other Hostel Income', number_format($otherIncTotal, 2, '.', '')],
            ['TOTAL INCOME', '', number_format($totalIncome, 2, '.', '')],
        ];
        foreach ($expByCat as $cName => $cSum) {
            $rows[] = ['Expense', $cName, number_format($cSum, 2, '.', '')];
        }
        $rows[] = ['TOTAL EXPENSE', '', number_format($totalExpense, 2, '.', '')];
        $rows[] = ['NET SURPLUS / DEFICIT', '', number_format($netBalance, 2, '.', '')];
        hostel_export_csv('hostel_monthly_statement_' . $fMonth . '.csv', ['Type', 'Head / Category', 'Amount'], $rows);
    } else {
        $rows = [];
        foreach ($expenses as $ex) {
            $rows[] = [$ex['expense_date'], $ex['building_name'] ?: 'All Hostels', $ex['category'], $ex['title'], number_format((float) $ex['amount'], 2, '.', ''), $ex['payment_method'], $ex['voucher_no'] ?? '', $ex['paid_to'] ?? ''];
        }
        hostel_export_csv('hostel_expenses_' . $fMonth . '.csv', ['Date', 'Building', 'Category', 'Description', 'Amount', 'Method', 'Voucher', 'Paid To'], $rows);
    }
}
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_accounts', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hac_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hac_msg); ?></div><?php endif; ?>
    <?php if ($hac_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hac_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-scale-balanced text-success me-2"></i>Hostel Daily Expenses &amp; Monthly Accounts</h5>
            <p class="text-muted mb-0" style="font-size:13px;">হোস্টেলের দৈনিক বাজার ও পরিচালনা খরচ এন্ট্রি করুন এবং মাস শেষে সম্পূর্ণ আয়-ব্যয় (Profit &amp; Loss) হিসাব দেখুন।</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="index.php?page=hostel_accounts&amp;tab=expenses&amp;month=<?php echo urlencode($fMonth); ?>" class="hst-chip <?php echo $tab === 'expenses' ? 'active' : ''; ?>"><i class="fa-solid fa-receipt"></i> Daily Expenses</a>
            <a href="index.php?page=hostel_accounts&amp;tab=monthly&amp;month=<?php echo urlencode($fMonth); ?>" class="hst-chip <?php echo $tab === 'monthly' ? 'active' : ''; ?>"><i class="fa-solid fa-chart-column"></i> Monthly Income &amp; Expense</a>
            <a href="index.php?page=hostel_accounts&amp;tab=<?php echo urlencode($tab); ?>&amp;month=<?php echo urlencode($fMonth); ?>&amp;export=csv" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-file-csv me-1"></i> Export CSV</a>
        </div>
    </div>

    <form method="GET" action="index.php" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="hostel_accounts">
        <input type="hidden" name="tab" value="<?php echo hostel_e($tab); ?>">
        <div class="col-md-3"><label class="form-label small fw-bold mb-1">Month</label><input type="month" name="month" class="form-control form-control-sm" value="<?php echo hostel_e($fMonth); ?>"></div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Building</label>
            <select name="building_id" class="form-select form-select-sm">
                <option value="0">All Hostels</option>
                <?php foreach ($buildings as $b): ?><option value="<?php echo (int) $b['id']; ?>" <?php echo $fBldg === (int) $b['id'] ? 'selected' : ''; ?>><?php echo hostel_e($b['name']); ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php if ($tab === 'expenses'): ?>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Expense Category</label>
            <select name="category" class="form-select form-select-sm">
                <option value="">All Categories</option>
                <?php foreach (hostel_expense_categories() as $ec): ?><option value="<?php echo hostel_e($ec); ?>" <?php echo $fCat === $ec ? 'selected' : ''; ?>><?php echo hostel_e($ec); ?></option><?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-success fw-semibold w-100"><i class="fa-solid fa-filter me-1"></i> Load Month</button></div>
    </form>
</div>

<?php if ($tab === 'expenses'): ?>
    <?php if ($canAdd): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-plus-circle text-danger me-1"></i> Add Daily Hostel Expense (দৈনিক খরচ এন্ট্রি)</h6>
        <form method="POST" action="index.php?page=hostel_accounts&amp;tab=expenses&amp;month=<?php echo urlencode($fMonth); ?>" class="row g-2">
            <?php echo csrf_field(); ?>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Date</label><input type="date" name="expense_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required></div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Building</label>
                <select name="building_id" class="form-select form-select-sm">
                    <option value="0">All / Mess</option>
                    <?php foreach ($buildings as $b): ?><option value="<?php echo (int) $b['id']; ?>"><?php echo hostel_e($b['name']); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <?php foreach (hostel_expense_categories() as $ec): ?><option value="<?php echo hostel_e($ec); ?>"><?php echo hostel_e($ec); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Description <span class="text-danger">*</span></label><input type="text" name="title" class="form-control form-control-sm" required placeholder="যেমন: চাল, মাছ, সবজি ও মসলা বাজার"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Amount (৳) <span class="text-danger">*</span></label><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required placeholder="0.00"></div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Method</label>
                <select name="payment_method" class="form-select form-select-sm"><option value="Cash">Cash</option><option value="bKash">bKash</option><option value="Nagad">Nagad</option><option value="Bank">Bank</option></select>
            </div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Voucher No</label><input type="text" name="voucher_no" class="form-control form-control-sm" placeholder="VCH-101"></div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Paid To / Vendor</label><input type="text" name="paid_to" class="form-control form-control-sm" placeholder="বাজারদার / দোকানদার"></div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Notes</label><input type="text" name="notes" class="form-control form-control-sm" placeholder="Optional"></div>
            <div class="col-md-2 d-flex align-items-end"><button type="submit" name="save_expense" class="btn btn-sm btn-danger fw-bold w-100"><i class="fa-solid fa-floppy-disk me-1"></i> Save Expense</button></div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card-custom">
        <?php echo tprint_header_html($pdo, 'Hostel Daily Expense Ledger', 'Month: ' . $fMonth . ' | Total Expense: ' . hostel_money($totalExpense)); ?>
        <div class="d-flex justify-content-between align-items-center mb-2">
            <span class="small">Entries: <strong><?php echo count($expenses); ?></strong> &bull; Total Expense (<?php echo hostel_e($fMonth); ?>): <strong class="text-danger"><?php echo hostel_money($totalExpense); ?></strong></span>
            <span class="no-print"><?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?></span>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Date</th><th>Building</th><th>Category</th><th>Description</th><th>Paid To / Voucher</th><th>Method</th><th class="text-end">Amount (৳)</th><th class="text-center no-print">Action</th></tr></thead>
                <tbody>
                    <?php if ($expenses): foreach ($expenses as $ex): ?>
                        <tr>
                            <td class="text-nowrap"><?php echo hostel_e($ex['expense_date']); ?></td>
                            <td><?php echo hostel_e($ex['building_name'] ?: 'All / Mess'); ?></td>
                            <td><span class="badge bg-light text-dark border"><?php echo hostel_e($ex['category']); ?></span></td>
                            <td class="fw-semibold"><?php echo hostel_e($ex['title']); ?><?php if ($ex['notes']): ?><div class="small text-muted fw-normal"><?php echo hostel_e($ex['notes']); ?></div><?php endif; ?></td>
                            <td class="small"><?php echo hostel_e(($ex['paid_to'] ?: '-') . ($ex['voucher_no'] ? ' · #' . $ex['voucher_no'] : '')); ?></td>
                            <td><?php echo hostel_e($ex['payment_method']); ?></td>
                            <td class="text-end fw-bold text-danger"><?php echo hostel_money($ex['amount']); ?></td>
                            <td class="text-center no-print">
                                <?php if ($canDelete): ?>
                                    <form method="POST" action="index.php?page=hostel_accounts&amp;tab=expenses&amp;month=<?php echo urlencode($fMonth); ?>" class="d-inline" onsubmit="return confirm('এই খরচটি মুছে ফেলবেন?');"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $ex['id']; ?>"><button type="submit" name="delete_expense" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="8" class="text-center text-muted py-4"><?php echo hostel_e($fMonth); ?> মাসে কোনো খরচ রেকর্ড করা হয়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if ($expenses): ?>
                <tfoot><tr class="table-light fw-bold"><td colspan="6">Total Monthly Expenses</td><td class="text-end text-danger"><?php echo hostel_money($totalExpense); ?></td><td class="no-print"></td></tr></tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?php echo hostel_print_signature_bar(); ?>
    </div>
<?php else: ?>
    <div class="card-custom mb-3">
        <?php echo tprint_header_html($pdo, 'Monthly Hostel Income & Expense Statement', 'Month: ' . $fMonth . ' | Net Balance: ' . hostel_money($netBalance)); ?>
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-chart-column text-success me-1"></i> Monthly Financial Statement — <?php echo hostel_e($fMonth); ?></h6>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6 col-md-3"><div class="hst-kpi"><div class="hst-kpi-label">Total Income (আয়)</div><div class="hst-kpi-val text-success"><?php echo hostel_money($totalIncome); ?></div><div class="hst-kpi-foot">Fees + Guest Meals + Other</div></div></div>
            <div class="col-6 col-md-3"><div class="hst-kpi"><div class="hst-kpi-label">Total Expenses (ব্যয়)</div><div class="hst-kpi-val text-danger"><?php echo hostel_money($totalExpense); ?></div><div class="hst-kpi-foot"><?php echo count($expenses); ?> expense voucher(s)</div></div></div>
            <div class="col-6 col-md-3"><div class="hst-kpi"><div class="hst-kpi-label">Net Surplus / Deficit</div><div class="hst-kpi-val <?php echo $netBalance >= 0 ? 'text-primary' : 'text-danger'; ?>"><?php echo ($netBalance >= 0 ? '+' : '') . hostel_money($netBalance); ?></div><div class="hst-kpi-foot"><?php echo $netBalance >= 0 ? 'উদ্বৃত্ত (Surplus)' : 'ঘাটতি (Deficit)'; ?></div></div></div>
            <div class="col-6 col-md-3"><div class="hst-kpi"><div class="hst-kpi-label">Uncollected Fee Dues</div><div class="hst-kpi-val text-warning text-dark"><?php echo hostel_money($feeDue); ?></div><div class="hst-kpi-foot">Billed: <?php echo hostel_money($feeBilled); ?></div></div></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <h6 class="fw-bold mb-2 text-success"><i class="fa-solid fa-arrow-trend-up me-1"></i> Income Breakdown (আয়ের হিসাব)</h6>
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:13px;">
                    <thead class="table-light"><tr><th>Income Source</th><th class="text-end">Amount (৳)</th></tr></thead>
                    <tbody>
                        <tr><td>Hostel Monthly Fee Collection (সিট ও মেস ফি আদায়)</td><td class="text-end fw-semibold"><?php echo hostel_money($feeCollected); ?></td></tr>
                        <tr><td>Mess Guest Meal Revenue (অতিথি খাবার)</td><td class="text-end fw-semibold"><?php echo hostel_money($guestMealIncome); ?></td></tr>
                        <tr><td>Other Hostel Income (ভর্তি/জরিমানা/অন্যান্য)</td><td class="text-end fw-semibold"><?php echo hostel_money($otherIncTotal); ?></td></tr>
                    </tbody>
                    <tfoot><tr class="table-light fw-bold"><td>Total Monthly Income</td><td class="text-end text-success"><?php echo hostel_money($totalIncome); ?></td></tr></tfoot>
                </table>
            </div>
            <div class="col-lg-6">
                <h6 class="fw-bold mb-2 text-danger"><i class="fa-solid fa-arrow-trend-down me-1"></i> Expense Breakdown by Category (ব্যয়ের খাতসমূহ)</h6>
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:13px;">
                    <thead class="table-light"><tr><th>Expense Category</th><th class="text-end">Share</th><th class="text-end">Amount (৳)</th></tr></thead>
                    <tbody>
                        <?php if ($expByCat): foreach ($expByCat as $cName => $cSum): $pct = $totalExpense > 0 ? round(($cSum / $totalExpense) * 100, 1) : 0; ?>
                            <tr><td><?php echo hostel_e($cName); ?></td><td class="text-end text-muted"><?php echo $pct; ?>%</td><td class="text-end fw-semibold"><?php echo hostel_money($cSum); ?></td></tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="3" class="text-center text-muted py-3">এই মাসে কোনো ব্যয় নেই।</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <tfoot><tr class="table-light fw-bold"><td colspan="2">Total Monthly Expenses</td><td class="text-end text-danger"><?php echo hostel_money($totalExpense); ?></td></tr></tfoot>
                </table>
            </div>
        </div>
        <?php echo hostel_print_signature_bar(); ?>
    </div>

    <?php if ($canAdd): ?>
    <div class="card-custom no-print">
        <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> Record Other Hostel Income (অন্যান্য আয় যেমন: সিট ভর্তি ফি, জরিমানা, জামানত)</h6>
        <form method="POST" action="index.php?page=hostel_accounts&amp;tab=monthly&amp;month=<?php echo urlencode($fMonth); ?>" class="row g-2 mb-3">
            <?php echo csrf_field(); ?>
            <div class="col-md-2"><input type="date" name="income_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required></div>
            <div class="col-md-3">
                <select name="category" class="form-select form-select-sm"><?php foreach (hostel_income_categories() as $ic): ?><option value="<?php echo hostel_e($ic); ?>"><?php echo hostel_e($ic); ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-md-3"><input type="text" name="title" class="form-control form-control-sm" required placeholder="আয়ের বিবরণ"></div>
            <div class="col-md-2"><input type="number" step="0.01" min="0.01" name="amount" class="form-control form-control-sm" required placeholder="Amount ৳"></div>
            <div class="col-md-2"><button type="submit" name="save_other_income" class="btn btn-sm btn-success fw-bold w-100">Add Income</button></div>
        </form>
        <?php if ($otherIncomes): ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0" style="font-size:12px;">
                <thead class="table-light"><tr><th>Date</th><th>Category</th><th>Title</th><th class="text-end">Amount</th><th class="text-center">Action</th></tr></thead>
                <tbody>
                    <?php foreach ($otherIncomes as $oi): ?>
                        <tr>
                            <td><?php echo hostel_e($oi['income_date']); ?></td>
                            <td><?php echo hostel_e($oi['category']); ?></td>
                            <td><?php echo hostel_e($oi['title']); ?></td>
                            <td class="text-end fw-semibold text-success"><?php echo hostel_money($oi['amount']); ?></td>
                            <td class="text-center">
                                <?php if ($canDelete): ?>
                                <form method="POST" action="index.php?page=hostel_accounts&amp;tab=monthly&amp;month=<?php echo urlencode($fMonth); ?>" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $oi['id']; ?>"><button type="submit" name="delete_other_income" class="btn btn-sm btn-outline-danger py-0"><i class="fa-solid fa-trash"></i></button></form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>
