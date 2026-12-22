<?php
// admin/hostel_fees.php - Hostel Management > Monthly Billing, Payment Collection & Receipts
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hf_msg = $_SESSION['hf_msg'] ?? '';
$hf_err = $_SESSION['hf_err'] ?? '';
unset($_SESSION['hf_msg'], $_SESSION['hf_err']);

$canAdd  = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_fees', 'add');
$canEdit = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_fees', 'edit');
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

$fMonth  = trim((string) ($_GET['month'] ?? date('Y-m')));
if (!preg_match('/^\d{4}-\d{2}$/', $fMonth)) { $fMonth = date('Y-m'); }
$fStatus = trim((string) ($_GET['status'] ?? 'All'));
$fBldg   = (int) ($_GET['building_id'] ?? 0);

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hf_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=hostel_fees&month=' . urlencode($fMonth));
        exit();
    }

    if (isset($_POST['generate_bills'])) {
        $genMonth = trim((string) ($_POST['month_year'] ?? $fMonth));
        if (!preg_match('/^\d{4}-\d{2}$/', $genMonth)) { $genMonth = date('Y-m'); }
        if (!$canAdd) {
            $_SESSION['hf_err'] = 'হোস্টেল বিল জেনারেট করার অনুমতি নেই।';
        } else {
            $wAl = ["status = 'Active'"]; $pAl = [];
            branch_apply_filter($wAl, $pAl, 'branch_id');
            $stAl = $pdo->prepare("SELECT * FROM hostel_allocations WHERE " . implode(' AND ', $wAl));
            $stAl->execute($pAl);
            $chk = $pdo->prepare("SELECT id FROM hostel_fee_invoices WHERE student_id = ? AND month_year = ? LIMIT 1");
            $ins = $pdo->prepare(
                "INSERT INTO hostel_fee_invoices (branch_id, invoice_no, student_id, allocation_id, month_year, seat_fee, mess_fee, other_charges, discount_amount, net_amount, paid_amount, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0, 0, ?, 0, 'Unpaid', ?)"
            );
            $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
            $created = 0;
            foreach ($stAl->fetchAll(PDO::FETCH_ASSOC) as $al) {
                $chk->execute([(int) $al['student_id'], $genMonth]);
                if ($chk->fetchColumn()) { continue; }
                $seat = (float) $al['monthly_seat_fee'];
                $mess = ($al['meal_plan'] === 'No Mess') ? 0.0 : (float) $al['monthly_mess_fee'];
                $net  = round($seat + $mess, 2);
                $invNo = hostel_generate_invoice_no($pdo, $genMonth);
                $ins->execute([$al['branch_id'], $invNo, (int) $al['student_id'], (int) $al['id'], $genMonth, $seat, $mess, $net, $actor]);
                $created++;
            }
            $_SESSION['hf_msg'] = "{$genMonth} মাসের জন্য {$created}টি নতুন হোস্টেল ফি ইনভয়েস জেনারেট হয়েছে।";
        }
        header('Location: index.php?page=hostel_fees&month=' . urlencode($genMonth));
        exit();
    } elseif (isset($_POST['collect_payment'])) {
        $invId   = (int) ($_POST['invoice_id'] ?? 0);
        $payAmt  = max(0.0, round((float) ($_POST['pay_amount'] ?? 0), 2));
        $method  = trim((string) ($_POST['payment_method'] ?? 'Cash'));
        $trxId   = trim((string) ($_POST['trx_id'] ?? ''));
        $payDate = trim((string) ($_POST['payment_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $payDate)) { $payDate = date('Y-m-d'); }

        $inv = hostel_scoped_row($pdo, 'hostel_fee_invoices', $invId);
        if (!$inv || !$canEdit) {
            $_SESSION['hf_err'] = 'ইনভয়েস পাওয়া যায়নি বা পেমেন্ট গ্রহণের অনুমতি নেই।';
        } elseif ($payAmt <= 0) {
            $_SESSION['hf_err'] = 'পেমেন্টের পরিমাণ শূন্যের বেশি হতে হবে।';
        } else {
            $newPaid = min((float) $inv['net_amount'], round((float) $inv['paid_amount'] + $payAmt, 2));
            $newSt   = ($newPaid >= (float) $inv['net_amount']) ? 'Paid' : ($newPaid > 0 ? 'Partial' : 'Unpaid');
            $pdo->prepare(
                "UPDATE hostel_fee_invoices SET paid_amount=?, status=?, payment_date=?, payment_method=?, trx_id=? WHERE id=?"
            )->execute([$newPaid, $newSt, $payDate, mb_substr($method, 0, 50), ($trxId ?: null), $invId]);
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Hostel', 'Update', "হোস্টেল ফি আদায়: {$inv['invoice_no']} — ৳{$payAmt}");
            }
            $_SESSION['hf_msg'] = "পেমেন্ট গ্রহণ করা হয়েছে ({$inv['invoice_no']} · ৳" . number_format($payAmt, 2) . ")।";
        }
        header('Location: index.php?page=hostel_fees&month=' . urlencode((string) ($_POST['redirect_month'] ?? $fMonth)));
        exit();
    }
}

// Printable Fee Receipt
$printInvId = (int) ($_GET['print_receipt'] ?? 0);
if ($printInvId > 0) {
    $invRow = hostel_scoped_row($pdo, 'hostel_fee_invoices', $printInvId);
    if ($invRow) {
        $stR = $pdo->prepare(
            "SELECT inv.*, s.name_en, s.student_id AS stu_code, s.roll_no, ac.class_name,
                    b.name AS building_name, r.room_no, bd.bed_label
             FROM hostel_fee_invoices inv
             LEFT JOIN students s ON s.id = inv.student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             LEFT JOIN hostel_allocations a ON a.id = inv.allocation_id
             LEFT JOIN hostel_buildings b ON b.id = a.building_id
             LEFT JOIN hostel_rooms r ON r.id = a.room_id
             LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
             WHERE inv.id = ?"
        );
        $stR->execute([$printInvId]);
        $rc = $stR->fetch(PDO::FETCH_ASSOC);
        if ($rc) {
            echo tprint_page_css('portrait', 12);
            hostel_render_top_nav('hostel_fees', $branchDisplay);
            $due = max(0.0, (float) $rc['net_amount'] - (float) $rc['paid_amount']);
            ?>
            <div class="card-custom" style="max-width:680px;margin:0 auto;">
                <?php echo tprint_header_html($pdo, 'Hostel Fee Money Receipt', 'Invoice: ' . $rc['invoice_no'] . ' | Month: ' . $rc['month_year']); ?>
                <div class="d-flex justify-content-end gap-2 mb-3 no-print">
                    <a href="index.php?page=hostel_fees&amp;month=<?php echo urlencode($rc['month_year']); ?>" class="btn btn-sm btn-outline-secondary">Back</a>
                    <button type="button" onclick="window.print()" class="btn btn-sm btn-dark"><i class="fa-solid fa-print me-1"></i> Print Receipt</button>
                </div>
                <table class="table table-bordered table-sm mb-3" style="font-size:13px;">
                    <tr><th>Invoice No</th><td><strong><?php echo hostel_e($rc['invoice_no']); ?></strong></td><th>Month</th><td><strong><?php echo hostel_e($rc['month_year']); ?></strong></td></tr>
                    <tr><th>Student</th><td><strong><?php echo hostel_e($rc['name_en']); ?></strong></td><th>ID / Class</th><td><?php echo hostel_e($rc['stu_code'] . ($rc['class_name'] ? ' · ' . $rc['class_name'] : '')); ?></td></tr>
                    <tr><th>Hostel Seat</th><td colspan="3"><?php echo hostel_e(($rc['building_name'] ?: '-') . ($rc['room_no'] ? ' · Room ' . $rc['room_no'] . ' · ' . $rc['bed_label'] : '')); ?></td></tr>
                    <tr><th colspan="3">Seat / Room Rent</th><td class="text-end"><?php echo hostel_money($rc['seat_fee']); ?></td></tr>
                    <tr><th colspan="3">Mess / Dining Fee</th><td class="text-end"><?php echo hostel_money($rc['mess_fee']); ?></td></tr>
                    <tr class="table-light"><th colspan="3">Net Payable</th><td class="text-end fw-bold"><?php echo hostel_money($rc['net_amount']); ?></td></tr>
                    <tr><th colspan="3">Total Paid (<?php echo hostel_e(($rc['payment_method'] ?: '-') . ($rc['payment_date'] ? ' on ' . $rc['payment_date'] : '')); ?>)</th><td class="text-end text-success fw-bold"><?php echo hostel_money($rc['paid_amount']); ?></td></tr>
                    <tr><th colspan="3">Balance Due</th><td class="text-end text-danger fw-bold"><?php echo hostel_money($due); ?></td></tr>
                </table>
                <?php echo hostel_print_signature_bar(); ?>
            </div>
            <?php
            return;
        }
    }
}

// Fetch invoices
$wInv = ["inv.month_year = ?"]; $pInv = [$fMonth];
branch_apply_filter($wInv, $pInv, 'inv.branch_id');
if ($fStatus === 'defaulters') {
    $wInv[] = "inv.status IN ('Unpaid','Partial') AND inv.net_amount > inv.paid_amount";
} elseif (in_array($fStatus, ['Unpaid', 'Partial', 'Paid'], true)) {
    $wInv[] = 'inv.status = ?'; $pInv[] = $fStatus;
}
if ($fBldg > 0) { $wInv[] = 'a.building_id = ?'; $pInv[] = $fBldg; }

$stInv = $pdo->prepare(
    "SELECT inv.*, s.name_en AS student_name, s.student_id AS student_code, b.name AS building_name, r.room_no, bd.bed_label
     FROM hostel_fee_invoices inv
     LEFT JOIN students s ON s.id = inv.student_id
     LEFT JOIN hostel_allocations a ON a.id = inv.allocation_id
     LEFT JOIN hostel_buildings b ON b.id = a.building_id
     LEFT JOIN hostel_rooms r ON r.id = a.room_id
     LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
     WHERE " . implode(' AND ', $wInv) . "
     ORDER BY inv.status = 'Paid' ASC, inv.id DESC"
);
$stInv->execute($pInv);
$invoices = $stInv->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = [];
    foreach ($invoices as $iv) {
        $rows[] = [$iv['invoice_no'], $iv['month_year'], $iv['student_code'], $iv['student_name'], $iv['building_name'], $iv['room_no'], $iv['seat_fee'], $iv['mess_fee'], $iv['net_amount'], $iv['paid_amount'], $iv['status'], $iv['payment_date'] ?? ''];
    }
    hostel_export_csv('hostel_fees_' . $fMonth . '.csv', ['Invoice', 'Month', 'Student ID', 'Name', 'Building', 'Room', 'Seat Fee', 'Mess Fee', 'Net Amount', 'Paid', 'Status', 'Payment Date'], $rows);
}

$sumBilled = 0.0; $sumPaid = 0.0;
foreach ($invoices as $iv) { $sumBilled += (float) $iv['net_amount']; $sumPaid += (float) $iv['paid_amount']; }
$sumDue = max(0.0, $sumBilled - $sumPaid);

$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'branch_id');
$stB = $pdo->prepare("SELECT id, name FROM hostel_buildings" . ($wB ? ' WHERE ' . implode(' AND ', $wB) : '') . " ORDER BY name ASC");
$stB->execute($pB);
$buildings = $stB->fetchAll(PDO::FETCH_ASSOC);
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_fees', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hf_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hf_msg); ?></div><?php endif; ?>
    <?php if ($hf_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hf_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-file-invoice-dollar text-success me-2"></i>Hostel Fees &amp; Monthly Billing</h5>
            <p class="text-muted mb-0" style="font-size:13px;">১ ক্লিকে মাসিক সিট ভাড়া ও মেস বিল তৈরি, আংশিক/পূর্ণ পেমেন্ট গ্রহণ এবং মানি রিসিট প্রিন্ট করুন।</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if ($canAdd): ?>
            <form method="POST" action="index.php?page=hostel_fees" class="d-inline">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="month_year" value="<?php echo hostel_e($fMonth); ?>">
                <button type="submit" name="generate_bills" class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Generate <?php echo hostel_e($fMonth); ?> Bills</button>
            </form>
            <?php endif; ?>
            <a href="index.php?page=hostel_fees&amp;month=<?php echo urlencode($fMonth); ?>&amp;export=csv" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-file-csv me-1"></i> Export CSV</a>
        </div>
    </div>

    <div class="row g-2 mb-3">
        <div class="col-md-4"><div class="hst-kpi p-3"><div class="ast-kpi-label">Total Billed (<?php echo hostel_e($fMonth); ?>)</div><div class="fs-5 fw-bold text-primary mt-1"><?php echo hostel_money($sumBilled); ?></div></div></div>
        <div class="col-md-4"><div class="hst-kpi p-3"><div class="ast-kpi-label">Collected</div><div class="fs-5 fw-bold text-success mt-1"><?php echo hostel_money($sumPaid); ?></div></div></div>
        <div class="col-md-4"><div class="hst-kpi p-3"><div class="ast-kpi-label">Outstanding Due</div><div class="fs-5 fw-bold text-danger mt-1"><?php echo hostel_money($sumDue); ?></div></div></div>
    </div>

    <form method="GET" action="index.php" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="hostel_fees">
        <div class="col-md-3"><label class="form-label small fw-bold mb-1">Month</label><input type="month" name="month" class="form-control form-control-sm" value="<?php echo hostel_e($fMonth); ?>"></div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Building</label>
            <select name="building_id" class="form-select form-select-sm">
                <option value="0">All Buildings</option>
                <?php foreach ($buildings as $b): ?><option value="<?php echo (int) $b['id']; ?>" <?php echo $fBldg === (int) $b['id'] ? 'selected' : ''; ?>><?php echo hostel_e($b['name']); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Payment Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="All" <?php echo $fStatus === 'All' ? 'selected' : ''; ?>>All</option>
                <option value="defaulters" <?php echo $fStatus === 'defaulters' ? 'selected' : ''; ?>>Defaulters (Unpaid &amp; Partial Due)</option>
                <option value="Unpaid" <?php echo $fStatus === 'Unpaid' ? 'selected' : ''; ?>>Unpaid</option>
                <option value="Partial" <?php echo $fStatus === 'Partial' ? 'selected' : ''; ?>>Partial</option>
                <option value="Paid" <?php echo $fStatus === 'Paid' ? 'selected' : ''; ?>>Paid</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-success fw-semibold w-100"><i class="fa-solid fa-filter me-1"></i> Filter</button>
            <a href="index.php?page=hostel_fees&amp;month=<?php echo urlencode($fMonth); ?>&amp;status=defaulters" class="btn btn-sm btn-outline-danger text-nowrap fw-semibold">Defaulters</a>
        </div>
    </form>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Hostel Fee Collection Report', 'Month: ' . $fMonth . ' | Billed: ' . hostel_money($sumBilled) . ' | Collected: ' . hostel_money($sumPaid)); ?>
    <div class="d-flex justify-content-end mb-2 no-print"><?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?></div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr><th>Invoice</th><th>Student</th><th>Hostel / Room</th><th class="text-end">Seat</th><th class="text-end">Mess</th><th class="text-end">Net</th><th class="text-end">Paid</th><th class="text-end">Due</th><th>Status</th><th class="text-center no-print">Action</th></tr>
            </thead>
            <tbody>
                <?php if ($invoices): foreach ($invoices as $iv):
                    $due = max(0.0, (float) $iv['net_amount'] - (float) $iv['paid_amount']);
                ?>
                    <tr>
                        <td class="fw-semibold text-nowrap"><?php echo hostel_e($iv['invoice_no']); ?></td>
                        <td><div class="fw-semibold"><?php echo hostel_e($iv['student_name']); ?></div><div class="small text-muted"><?php echo hostel_e($iv['student_code']); ?></div></td>
                        <td class="small"><?php echo hostel_e(($iv['building_name'] ?: '-') . ($iv['room_no'] ? ' · R-' . $iv['room_no'] : '')); ?></td>
                        <td class="text-end"><?php echo hostel_money($iv['seat_fee']); ?></td>
                        <td class="text-end"><?php echo hostel_money($iv['mess_fee']); ?></td>
                        <td class="text-end fw-semibold"><?php echo hostel_money($iv['net_amount']); ?></td>
                        <td class="text-end text-success fw-semibold"><?php echo hostel_money($iv['paid_amount']); ?></td>
                        <td class="text-end text-danger fw-semibold"><?php echo hostel_money($due); ?></td>
                        <td><?php echo hostel_fee_badge((string) $iv['status']); ?></td>
                        <td class="text-center no-print text-nowrap">
                            <a href="index.php?page=hostel_fees&amp;print_receipt=<?php echo (int) $iv['id']; ?>" class="btn btn-sm btn-outline-dark" title="Print Receipt"><i class="fa-solid fa-print"></i></a>
                            <?php if ($due > 0 && $canEdit): ?>
                                <button type="button" class="btn btn-sm btn-success hst-pay-btn"
                                        data-bs-toggle="modal" data-bs-target="#hstPayModal"
                                        data-id="<?php echo (int) $iv['id']; ?>"
                                        data-inv="<?php echo hostel_e($iv['invoice_no']); ?>"
                                        data-due="<?php echo number_format($due, 2, '.', ''); ?>">
                                    Collect
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="10" class="text-center text-muted py-4"><?php echo hostel_e($fMonth); ?> মাসের জন্য কোনো হোস্টেল বিল পাওয়া যায়নি। "Generate <?php echo hostel_e($fMonth); ?> Bills" বাটনে ক্লিক করুন।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo hostel_print_signature_bar(); ?>
</div>

<!-- Collect Payment Modal -->
<div class="modal fade" id="hstPayModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="index.php?page=hostel_fees" class="modal-content">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="invoice_id" id="hstPayInvId">
            <input type="hidden" name="redirect_month" value="<?php echo hostel_e($fMonth); ?>">
            <div class="modal-header"><h6 class="modal-title fw-bold">Collect Hostel Fee — <span id="hstPayInvLabel"></span></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body row g-2">
                <div class="col-6"><label class="form-label small fw-bold">Amount (৳)</label><input type="number" step="0.01" min="0.01" name="pay_amount" id="hstPayAmt" class="form-control" required></div>
                <div class="col-6"><label class="form-label small fw-bold">Payment Date</label><input type="date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required></div>
                <div class="col-6">
                    <label class="form-label small fw-bold">Method</label>
                    <select name="payment_method" class="form-select"><option value="Cash">Cash</option><option value="bKash">bKash</option><option value="Nagad">Nagad</option><option value="Bank">Bank</option></select>
                </div>
                <div class="col-6"><label class="form-label small fw-bold">Trx / Receipt Ref</label><input type="text" name="trx_id" class="form-control" placeholder="Optional"></div>
            </div>
            <div class="modal-footer"><button type="submit" name="collect_payment" class="btn btn-success fw-bold">Save Payment</button></div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('.hst-pay-btn').forEach(function(b){
    b.addEventListener('click', function(){
        document.getElementById('hstPayInvId').value = b.getAttribute('data-id');
        document.getElementById('hstPayInvLabel').textContent = b.getAttribute('data-inv');
        document.getElementById('hstPayAmt').value = b.getAttribute('data-due');
    });
});
</script>
