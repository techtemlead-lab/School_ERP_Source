<?php
// admin/payroll_payslip_print.php - Human Resource > Payroll Module > Employee Pay Slip Print
// Finalized Salary Sheet থেকে একজন নির্দিষ্ট Employee-এর জন্য ইনডিভিজুয়াল প্রিন্টযোগ্য Pay Slip
// ৩টি টেম্পলেট: classic (default), executive_crest (Crest Watermark + QR + Net Words), compact_2up (Dual Slip per A4).

require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/branding_policy.php';
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/money_receipt_render.php';

if (!sp_module_enabled('hr')) {
    echo '<div class="alert alert-warning">HR / Payroll মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'payroll_payslip_print');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'payroll_payslip_print')) {
    include __DIR__ . '/access_denied.php';
    return;
}

function pspv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
function psp_money($n): string { return number_format((float) $n, 2); }

$months = [1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'];
$psp_templates = [
    'classic'                    => 'Classic (Default)',
    'executive_crest'            => 'Executive Crest (Watermark + QR + Words)',
    'compact_2up'                => 'Compact 2-Up (Dual Slips / A4)',
    'international_hr_landscape' => 'International HR Statement (A4 Landscape)',
    'confidential_fold_slip'     => 'Confidential Fold Slip (Employer Stub + Employee Copy)',
];

if (!function_exists('sp_ensure_column')) {
    function sp_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
    {
        $chk = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
        $chk->execute([$table, $column]);
        if (!$chk->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }
}
try {
    if ($pdo->query("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_salary_sheet_items'")->fetchColumn()) {
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'payment_status', "ENUM('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid'");
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'payment_method', 'VARCHAR(20) NULL');
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'payment_date', 'DATE NULL');
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'payment_reference', 'VARCHAR(100) NULL');
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'payment_remarks', 'VARCHAR(255) NULL');
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'paid_by', 'VARCHAR(100) NULL');
        sp_ensure_column($pdo, 'payroll_salary_sheet_items', 'paid_at', 'TIMESTAMP NULL');
    }
} catch (Throwable $e) {
}

$view = $_GET['view'] ?? 'list';
$tpl = trim((string) ($_GET['tpl'] ?? 'classic'));
if (!isset($psp_templates[$tpl])) { $tpl = 'classic'; }
?>

<?php if ($view === 'print'):
    // =====================================================================
    // একজন Employee-এর Pay Slip প্রিন্ট
    // =====================================================================
    $item_id = (int) ($_GET['item_id'] ?? 0);

    $pw = ['si.id = ?']; $pp = [$item_id];
    branch_apply_filter($pw, $pp, 's.branch_id');
    branch_apply_filter($pw, $pp, 'e.branch_id');

    $stmt = $pdo->prepare(
        "SELECT si.*, e.employee_id AS emp_code, e.name AS emp_name, e.mobile AS emp_mobile,
                e.bank_account_no, e.photo_path, d.title AS designation_name,
                s.month, s.year, s.working_days, s.status AS sheet_status,
                p.title AS payscale_title, et.name AS employee_type_name
         FROM payroll_salary_sheet_items si
         JOIN payroll_salary_sheets s ON s.id = si.sheet_id
         JOIN employees e ON e.id = si.employee_id
         LEFT JOIN payroll_payscales p ON p.id = s.payscale_id
         LEFT JOIN employee_types et ON et.id = p.employee_type_id
         LEFT JOIN designations d ON d.id = e.designation_id
         WHERE " . implode(' AND ', $pw)
    );
    $stmt->execute($pp);
    $slip = $stmt->fetch();

    if (!$slip) {
        echo '<div class="card-custom"><div class="alert alert-danger py-2 mb-0">Pay Slip পাওয়া যায়নি।</div></div>';
        return;
    }

    $breakdown = json_decode((string) ($slip['breakdown_json'] ?? ''), true);
    $additions = [];
    $deductions = [];
    if (is_array($breakdown) && isset($breakdown['additions'])) {
        foreach ($breakdown['additions'] ?? [] as $a) { $additions[] = [$a['head'] ?? 'Addition', (float) ($a['amount'] ?? 0)]; }
        foreach ($breakdown['deductions'] ?? [] as $d) { $deductions[] = [$d['head'] ?? 'Deduction', (float) ($d['amount'] ?? 0)]; }
    } else {
        if ((float) $slip['gross_addition'] > 0) { $additions[] = ['Total Addition', (float) $slip['gross_addition']]; }
        if ((float) $slip['gross_deduction'] > 0) { $deductions[] = ['Total Deduction', (float) $slip['gross_deduction']]; }
    }

    $inst = $pdo->query("SELECT institute_name, phone_number, email, logo_path FROM institute_settings WHERE id = 1")->fetch();
    if (!$inst) { $inst = ['institute_name' => 'School Name', 'phone_number' => '', 'email' => '', 'logo_path' => null]; }
    $fr_bid2 = branch_current_id();
    if ($fr_bid2 !== null) {
        $branch_stmt2 = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
        $branch_stmt2->execute([$fr_bid2]);
        $branch = $branch_stmt2->fetch();
    } else {
        $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
    }

    $month_label = ($months[(int) $slip['month']] ?? $slip['month']) . ' ' . (int) $slip['year'];
    $total_earnings = (float) $slip['basic_salary'] + (float) $slip['gross_addition'];
    $net_words = ucfirst(mr_number_to_words((int) round((float) $slip['net_salary']))) . ' Taka Only';
    $logo_src = dt_logo_src($inst['logo_path'] ?? '', '../');
    $show_powered = erp_branding_resolve_show('money_receipt', true);
    $qr_payload = 'PAYSLIP|' . ($slip['emp_code'] ?? '') . '|' . (int) $slip['month'] . '-' . (int) $slip['year'] . '|NET:' . number_format((float) $slip['net_salary'], 2, '.', '') . '|' . ($slip['payment_status'] ?? 'Unpaid');
    $psp_paper = isset($_GET['paper']) && in_array(strtoupper((string) $_GET['paper']), ['A4', 'LETTER', 'LEGAL'], true) ? strtoupper((string) $_GET['paper']) : 'A4';
    $psp_color = (($_GET['color'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
    $psp_ori   = ($tpl === 'international_hr_landscape') ? 'landscape' : 'portrait';
    $psp_margin = ($tpl === 'compact_2up' || $tpl === 'confidential_fold_slip') ? 'narrow' : 'normal';
    $psp_gs_cls = $psp_color === 'grayscale' ? 'dt-grayscale' : '';
    ?>
    <style>
    <?php echo dt_page_print_css($psp_paper, $psp_ori, $psp_margin); ?>
    @media print {
        .no-print { display: none !important; }
        .sidebar, .breadcrumb-bar, .top-navbar, footer { display: none !important; }
        body { padding: 0 !important; margin: 0 !important; background: #fff !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { box-shadow: none !important; border: none !important; }
        .card-custom.psp-classic-sheet { min-height: 274mm !important; padding: 0 !important; }
        .psp-land-sheet { min-height: 188mm !important; }
        .psp-exec-sheet { min-height: 274mm !important; }
        .psp-conf-sheet { min-height: 274mm !important; }
        .psp-conf-sheet .psp-exec-sheet { min-height: 0 !important; }
        .psp-2up-slip { min-height: 136mm !important; }
        .psp-2up-cut { margin: 8px 0 !important; }
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    }
    .dt-grayscale { filter: grayscale(100%) contrast(108%); }
    .psp-box { border: 1px solid #dee2e6; border-radius: 6px; }
    .psp-box table td { padding: 6px 10px; }
    .psp-bottom-dock { margin-top: auto; width: 100%; break-inside: avoid; page-break-inside: avoid; }

    /* International HR Landscape */
    .psp-land-sheet { max-width: 280mm; margin: 0 auto; background: #fff; border: 2px solid #0f172a; border-radius: 8px; padding: 14px 20px; position: relative; overflow: hidden; display: flex; flex-direction: column; min-height: 188mm; box-sizing: border-box; }
    .psp-land-band { background: #0f172a; color: #fff; padding: 10px 16px; border-bottom: 4px solid #b45309; border-radius: 5px 5px 0 0; display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
    .psp-conf-stub { background: #f8fafc; border: 1.5px dashed #334155; border-radius: 6px; padding: 10px 14px; }

    /* Executive Crest & Classic */
    .psp-classic-sheet { display: flex; flex-direction: column; min-height: 274mm; box-sizing: border-box; }
    .psp-exec-sheet { position: relative; max-width: 820px; margin: 0 auto; background: #fff; border: 2px solid #1e3a8a; border-radius: 8px; padding: 20px 24px; overflow: hidden; display: flex; flex-direction: column; min-height: 274mm; box-sizing: border-box; }
    .psp-exec-inner { position: relative; z-index: 2; flex: 1 1 auto; display: flex; flex-direction: column; }
    .psp-conf-sheet { display: flex; flex-direction: column; min-height: 274mm; box-sizing: border-box; }
    .psp-conf-sheet .psp-exec-sheet { flex: 1 1 auto; min-height: 0; margin: 0; width: 100%; }
    .psp-conf-sheet .dt-cut-line { margin: 10px 0 !important; }
    .psp-exec-head { display: flex; justify-content: space-between; align-items: center; gap: 12px; border-bottom: 2px solid #b45309; padding-bottom: 12px; margin-bottom: 14px; }
    .psp-exec-title-bar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; }
    .psp-exec-ledger { border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; height: 100%; }
    .psp-exec-ledger-hdr { padding: 7px 12px; font-weight: 700; font-size: 13px; border-bottom: 1px solid #cbd5e1; }
    .psp-exec-net { background: linear-gradient(135deg, #eff6ff, #f8fafc); border: 1.5px solid #1e3a8a; border-radius: 6px; padding: 12px 16px; }

    /* Compact 2-Up */
    .psp-2up-sheet { max-width: 820px; margin: 0 auto; background: #fff; }
    .psp-2up-slip { border: 1.5px solid #334155; border-radius: 6px; padding: 12px 16px; background: #fff; page-break-inside: avoid; break-inside: avoid; display: flex; flex-direction: column; min-height: 136mm; box-sizing: border-box; }
    .psp-2up-cut { border-top: 1.5px dashed #64748b; margin: 14px 0; text-align: center; position: relative; }
    .psp-2up-cut span { position: relative; top: -10px; background: #fff; padding: 0 10px; font-size: 10.5px; color: #64748b; letter-spacing: .5px; }
    .psp-2up-table { width: 100%; border-collapse: collapse; font-size: 11.5px; }
    .psp-2up-table th, .psp-2up-table td { border: 1px solid #cbd5e1; padding: 3px 7px; }
    .psp-2up-table thead th { background: #f1f5f9; }
    </style>

    <div class="no-print d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <a href="index.php?page=payroll_payslip_print" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <label class="small fw-bold mb-0">Template:</label>
            <select class="form-select form-select-sm" style="width:auto;" onchange="pspNav('tpl', this.value)">
                <?php foreach ($psp_templates as $tk => $tl): ?>
                    <option value="<?php echo pspv($tk); ?>" <?php echo $tpl === $tk ? 'selected' : ''; ?>><?php echo pspv($tl); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="pspNav('paper', this.value)">
                <?php foreach (['A4', 'LETTER', 'LEGAL'] as $pk): ?>
                    <option value="<?php echo $pk; ?>" <?php echo $psp_paper === $pk ? 'selected' : ''; ?>><?php echo $pk; ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="pspNav('color', this.value)">
                <option value="color" <?php echo $psp_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $psp_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <button type="button" class="btn btn-primary btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Pay Slip</button>
        </div>
    </div>
    <script>
        function pspNav(k, v) {
            const u = new URL(window.location.href);
            u.searchParams.set(k, v);
            window.location.href = u.toString();
        }
    </script>

    <?php if ($tpl === 'international_hr_landscape'): ?>
        <div class="psp-land-sheet <?php echo $psp_gs_cls; ?>">
            <?php echo dt_watermark_html($logo_src ?: null, (string) ($inst['institute_name'] ?? 'School')); ?>
            <div style="position:relative;z-index:2;flex:1 1 auto;display:flex;flex-direction:column;">
                <div class="psp-land-band">
                    <div class="d-flex align-items-center gap-3">
                        <?php if ($logo_src !== ''): ?><img src="<?php echo pspv($logo_src); ?>" style="height:46px;background:#fff;padding:3px;border-radius:5px;" alt=""><?php endif; ?>
                        <div>
                            <h5 class="fw-bold mb-0"><?php echo pspv($inst['institute_name']); ?></h5>
                            <?php if ($branch && !empty($branch['address'])): ?><div style="font-size:11px;color:#cbd5e1;"><?php echo pspv($branch['address'] . ($branch['city'] ? ', ' . $branch['city'] : '')); ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="text-end">
                        <div style="font-size:13px;font-weight:800;color:#fbbf24;letter-spacing:1px;">INTERNATIONAL HR PAYROLL STATEMENT</div>
                        <div style="font-size:11px;color:#e2e8f0;">Period: <strong><?php echo pspv($month_label); ?></strong> &bull; Status: <strong><?php echo pspv($slip['payment_status']); ?></strong></div>
                    </div>
                </div>

                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="psp-exec-ledger">
                            <div class="psp-exec-ledger-hdr bg-light text-dark">Employee &amp; Attendance</div>
                            <table class="table table-sm table-borderless mb-0" style="font-size:12px;">
                                <tr><td class="text-muted">Employee ID</td><td class="fw-bold"><?php echo pspv($slip['emp_code']); ?></td></tr>
                                <tr><td class="text-muted">Full Name</td><td class="fw-bold"><?php echo pspv($slip['emp_name']); ?></td></tr>
                                <tr><td class="text-muted">Designation</td><td><?php echo pspv($slip['designation_name'] ?? '—'); ?></td></tr>
                                <tr><td class="text-muted">Payscale</td><td><?php echo pspv($slip['payscale_title']); ?></td></tr>
                                <tr><td class="text-muted">Working / Absent</td><td><strong><?php echo (int) $slip['working_days']; ?></strong> / <strong class="text-danger"><?php echo (int) $slip['absent_days']; ?></strong></td></tr>
                                <tr><td class="text-muted">Bank A/C</td><td class="fw-semibold"><?php echo pspv($slip['bank_account_no'] ?: 'Cash Disbursement'); ?></td></tr>
                            </table>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="psp-exec-ledger">
                            <div class="psp-exec-ledger-hdr bg-success bg-opacity-10 text-success">Earnings</div>
                            <table class="table table-sm table-borderless mb-0" style="font-size:12px;">
                                <tbody>
                                    <tr><td>Basic Salary</td><td class="text-end"><?php echo psp_money($slip['basic_salary']); ?></td></tr>
                                    <?php foreach ($additions as $a): ?><tr><td><?php echo pspv($a[0]); ?></td><td class="text-end"><?php echo psp_money($a[1]); ?></td></tr><?php endforeach; ?>
                                </tbody>
                                <tfoot><tr class="border-top fw-bold bg-light"><td>Gross Earnings</td><td class="text-end"><?php echo psp_money($total_earnings); ?></td></tr></tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="psp-exec-ledger">
                            <div class="psp-exec-ledger-hdr bg-danger bg-opacity-10 text-danger">Deductions</div>
                            <table class="table table-sm table-borderless mb-0" style="font-size:12px;">
                                <tbody>
                                    <?php if ($deductions): foreach ($deductions as $d): ?><tr><td><?php echo pspv($d[0]); ?></td><td class="text-end"><?php echo psp_money($d[1]); ?></td></tr><?php endforeach; else: ?><tr><td class="text-muted">No Deductions</td><td class="text-end">0.00</td></tr><?php endif; ?>
                                </tbody>
                                <tfoot><tr class="border-top fw-bold bg-light"><td>Total Deductions</td><td class="text-end"><?php echo psp_money($slip['gross_deduction']); ?></td></tr></tfoot>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="psp-exec-net my-3 d-flex justify-content-between align-items-center">
                    <div>
                        <div class="fw-bold fs-6" style="color:#0f172a;">Net Disbursed Salary: <span style="color:#0f766e;">BDT <?php echo psp_money($slip['net_salary']); ?></span></div>
                        <div class="small fst-italic text-secondary">In Words: <?php echo pspv($net_words); ?></div>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <?php echo dt_gold_seal_svg('PAYROLL VERIFIED', 64); ?>
                        <?php echo dt_qr_img($qr_payload, 58); ?>
                    </div>
                </div>

                <div class="psp-bottom-dock">
                    <?php echo dt_render_signature_bar(['Employee Acknowledgement', 'HR / Accounts Officer', 'Principal / Director'], '#0f172a'); ?>
                    <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'size' => 'full', 'border_top' => true]); ?>
                </div>
            </div>
        </div>
        <?php echo dt_qr_script(); ?>

    <?php elseif ($tpl === 'confidential_fold_slip'): ?>
        <div class="psp-2up-sheet psp-conf-sheet <?php echo $psp_gs_cls; ?>">
            <div class="psp-conf-stub">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <strong class="small" style="color:#0f172a;">EMPLOYER ARCHIVE STUB (CONFIDENTIAL) — <?php echo pspv($inst['institute_name']); ?></strong>
                    <span class="badge bg-secondary"><?php echo pspv($month_label); ?></span>
                </div>
                <table class="psp-2up-table">
                    <tr><th>Emp ID &amp; Name</th><td><strong><?php echo pspv($slip['emp_code'] . ' — ' . $slip['emp_name']); ?></strong></td><th>Net Salary</th><td class="fw-bold">BDT <?php echo psp_money($slip['net_salary']); ?></td></tr>
                    <tr><th>Method / Bank A/C</th><td><?php echo pspv(($slip['payment_method'] ?: 'Cash') . ($slip['bank_account_no'] ? ' (' . $slip['bank_account_no'] . ')' : '')); ?></td><th>Receiver Sign</th><td style="height:38px;"></td></tr>
                </table>
            </div>
            <?php echo dt_counterfoil_cut_line_svg('FOLD OR DETACH ALONG DOTTED LINE — EMPLOYEE CONFIDENTIAL COPY BELOW'); ?>
            <div class="psp-exec-sheet" style="padding:14px 18px;">
                <?php echo dt_watermark_html($logo_src ?: null, (string) ($inst['institute_name'] ?? 'School'), 0.05); ?>
                <div class="psp-exec-inner">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($logo_src !== ''): ?><img src="<?php echo pspv($logo_src); ?>" style="height:40px;object-fit:contain;" alt=""><?php endif; ?>
                            <div>
                                <div class="fw-bold" style="color:#1e3a8a;"><?php echo pspv($inst['institute_name']); ?></div>
                                <div class="small text-muted">Confidential Pay Advice — <?php echo pspv($month_label); ?></div>
                            </div>
                        </div>
                        <div class="text-end">
                            <?php echo dt_qr_img($qr_payload, 52); ?>
                        </div>
                    </div>
                    <div class="row g-1 mb-2 small">
                        <div class="col-6"><strong>Employee:</strong> <?php echo pspv($slip['emp_name']); ?> (<?php echo pspv($slip['emp_code']); ?>)</div>
                        <div class="col-6"><strong>Designation:</strong> <?php echo pspv($slip['designation_name'] ?? '—'); ?></div>
                        <div class="col-6"><strong>Attendance:</strong> Work <?php echo (int) $slip['working_days']; ?> | Absent <?php echo (int) $slip['absent_days']; ?></div>
                        <div class="col-6"><strong>Status:</strong> <?php echo pspv($slip['payment_status']); ?></div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col-6"><table class="psp-2up-table"><thead><tr><th>Earnings</th><th class="text-end">Amount</th></tr></thead><tbody><tr><td>Basic</td><td class="text-end"><?php echo psp_money($slip['basic_salary']); ?></td></tr><?php foreach ($additions as $a): ?><tr><td><?php echo pspv($a[0]); ?></td><td class="text-end"><?php echo psp_money($a[1]); ?></td></tr><?php endforeach; ?></tbody><tfoot><tr class="fw-bold bg-light"><td>Total</td><td class="text-end"><?php echo psp_money($total_earnings); ?></td></tr></tfoot></table></div>
                        <div class="col-6"><table class="psp-2up-table"><thead><tr><th>Deductions</th><th class="text-end">Amount</th></tr></thead><tbody><?php if ($deductions): foreach ($deductions as $d): ?><tr><td><?php echo pspv($d[0]); ?></td><td class="text-end"><?php echo psp_money($d[1]); ?></td></tr><?php endforeach; else: ?><tr><td class="text-muted">None</td><td class="text-end">0.00</td></tr><?php endif; ?></tbody><tfoot><tr class="fw-bold bg-light"><td>Total</td><td class="text-end"><?php echo psp_money($slip['gross_deduction']); ?></td></tr></tfoot></table></div>
                    </div>
                    <div class="psp-exec-net py-2 px-3 mb-2 d-flex justify-content-between align-items-center">
                        <div><strong>Net Payable:</strong> <span class="small fst-italic"><?php echo pspv($net_words); ?></span></div>
                        <strong class="fs-5" style="color:#0f766e;">BDT <?php echo psp_money($slip['net_salary']); ?></strong>
                    </div>
                    <div class="psp-bottom-dock">
                        <?php echo dt_render_signature_bar(['Employee Signature', 'Accountant', 'Authorized Signature'], '#1e3a8a'); ?>
                        <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'size' => 'full', 'border_top' => true]); ?>
                    </div>
                </div>
            </div>
        </div>
        <?php echo dt_qr_script(); ?>

    <?php elseif ($tpl === 'executive_crest'): ?>
        <div class="psp-exec-sheet <?php echo $psp_gs_cls; ?>">
            <?php echo dt_watermark_html($logo_src ?: null, (string) ($inst['institute_name'] ?? 'School')); ?>
            <div class="psp-exec-inner">
                <div class="psp-exec-head">
                    <div class="d-flex align-items-center gap-3">
                        <?php if ($logo_src !== ''): ?><img src="<?php echo pspv($logo_src); ?>" alt="Crest" style="width:56px;height:56px;object-fit:contain;"><?php endif; ?>
                        <div>
                            <h5 class="fw-bold mb-0" style="color:#1e3a8a;"><?php echo pspv($inst['institute_name']); ?></h5>
                            <?php if ($branch && !empty($branch['address'])): ?>
                                <div class="small text-muted"><?php echo pspv($branch['address']); ?><?php echo !empty($branch['city']) ? ', ' . pspv($branch['city']) : ''; ?></div>
                            <?php endif; ?>
                            <?php if (!empty($inst['phone_number']) || !empty($inst['email'])): ?>
                                <div class="small text-muted">
                                    <?php if (!empty($inst['phone_number'])): ?>Phone: <?php echo pspv($inst['phone_number']); ?><?php endif; ?>
                                    <?php if (!empty($inst['phone_number']) && !empty($inst['email'])): ?> &bull; <?php endif; ?>
                                    <?php if (!empty($inst['email'])): ?><?php echo pspv($inst['email']); ?><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="text-end">
                        <?php echo dt_qr_img($qr_payload, 68); ?>
                    </div>
                </div>

                <div class="psp-exec-title-bar">
                    <?php echo dt_ribbon_badge('Salary Pay Slip — ' . $month_label, 'linear-gradient(135deg, #1e3a8a, #0f766e)'); ?>
                    <div>
                        <?php echo $slip['payment_status'] === 'Paid' ? '<span class="badge bg-success px-3 py-2">PAID</span>' : '<span class="badge bg-warning text-dark px-3 py-2">UNPAID</span>'; ?>
                    </div>
                </div>

                <div class="psp-box mb-3 bg-white bg-opacity-75">
                    <table class="table table-sm table-borderless mb-0" style="font-size:13px;">
                        <tr>
                            <td class="text-muted" style="width:140px;">Employee ID</td>
                            <td class="fw-bold"><?php echo pspv($slip['emp_code']); ?></td>
                            <td class="text-muted" style="width:140px;">Employee Name</td>
                            <td class="fw-bold"><?php echo pspv($slip['emp_name']); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Designation</td>
                            <td><?php echo pspv($slip['designation_name'] ?? '—'); ?></td>
                            <td class="text-muted">Employee Type</td>
                            <td><?php echo pspv($slip['employee_type_name'] ?? '—'); ?></td>
                        </tr>
                        <tr>
                            <td class="text-muted">Payscale</td>
                            <td><?php echo pspv($slip['payscale_title']); ?></td>
                            <td class="text-muted">Attendance</td>
                            <td>Working: <strong><?php echo (int) $slip['working_days']; ?></strong> | Absent: <strong class="text-danger"><?php echo (int) $slip['absent_days']; ?></strong></td>
                        </tr>
                        <?php if (!empty($slip['bank_account_no'])): ?>
                        <tr>
                            <td class="text-muted">Bank A/C No</td>
                            <td colspan="3" class="fw-semibold"><?php echo pspv($slip['bank_account_no']); ?></td>
                        </tr>
                        <?php endif; ?>
                    </table>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <div class="psp-exec-ledger">
                            <div class="psp-exec-ledger-hdr bg-success bg-opacity-10 text-success">Earnings</div>
                            <table class="table table-sm table-borderless mb-0" style="font-size:13px;">
                                <tbody>
                                    <tr><td>Basic Salary</td><td class="text-end"><?php echo psp_money($slip['basic_salary']); ?></td></tr>
                                    <?php foreach ($additions as $a): ?>
                                        <tr><td><?php echo pspv($a[0]); ?></td><td class="text-end"><?php echo psp_money($a[1]); ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="border-top fw-bold bg-light">
                                        <td>Total Earnings</td>
                                        <td class="text-end"><?php echo psp_money($total_earnings); ?></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="psp-exec-ledger">
                            <div class="psp-exec-ledger-hdr bg-danger bg-opacity-10 text-danger">Deductions</div>
                            <table class="table table-sm table-borderless mb-0" style="font-size:13px;">
                                <tbody>
                                    <?php if ($deductions): foreach ($deductions as $d): ?>
                                        <tr><td><?php echo pspv($d[0]); ?></td><td class="text-end"><?php echo psp_money($d[1]); ?></td></tr>
                                    <?php endforeach; else: ?>
                                        <tr><td class="text-muted">No Deductions</td><td class="text-end">0.00</td></tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="border-top fw-bold bg-light">
                                        <td>Total Deductions</td>
                                        <td class="text-end"><?php echo psp_money($slip['gross_deduction']); ?></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="psp-exec-net mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="fw-bold fs-5" style="color:#1e3a8a;">Net Payable Salary</span>
                        <span class="fw-bold fs-4" style="color:#0f766e;">BDT <?php echo psp_money($slip['net_salary']); ?></span>
                    </div>
                    <div class="small mt-1 fst-italic text-secondary">
                        <strong>In Words:</strong> <?php echo pspv($net_words); ?>
                    </div>
                </div>

                <?php if ($slip['payment_status'] === 'Paid'): ?>
                    <div class="small text-muted mb-3">
                        Paid on <strong><?php echo $slip['payment_date'] ? pspv(date('d M Y', strtotime($slip['payment_date']))) : '—'; ?></strong>
                        via <strong><?php echo pspv($slip['payment_method'] ?: 'Cash'); ?></strong>
                        <?php if (!empty($slip['payment_reference'])): ?> &bull; Ref: <?php echo pspv($slip['payment_reference']); ?><?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="psp-bottom-dock">
                    <div class="row" style="padding-top:40px;">
                        <div class="col-4 text-center"><div class="border-top pt-2 small fw-semibold">Employee Signature</div></div>
                        <div class="col-4 text-center"><div class="border-top pt-2 small fw-semibold">Accountant</div></div>
                        <div class="col-4 text-center"><div class="border-top pt-2 small fw-semibold">Authorized Signature</div></div>
                    </div>

                    <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'size' => 'full', 'border_top' => true]); ?>
                </div>
            </div>
        </div>
        <?php echo dt_qr_script(); ?>

    <?php elseif ($tpl === 'compact_2up'): ?>
        <div class="psp-2up-sheet <?php echo $psp_gs_cls; ?>">
            <?php foreach (['Employee Copy', 'Office / Accounts Copy'] as $copy_idx => $copy_name): ?>
                <?php if ($copy_idx > 0): ?>
                    <div class="psp-2up-cut"><span><i class="fa-solid fa-scissors"></i> CUT HERE</span></div>
                <?php endif; ?>
                <div class="psp-2up-slip">
                    <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($logo_src !== ''): ?><img src="<?php echo pspv($logo_src); ?>" alt="" style="width:34px;height:34px;object-fit:contain;"><?php endif; ?>
                            <div>
                                <div class="fw-bold" style="font-size:14px;color:#1e3a8a;"><?php echo pspv($inst['institute_name']); ?></div>
                                <div class="text-muted" style="font-size:10.5px;">Pay Slip — <?php echo pspv($month_label); ?></div>
                            </div>
                        </div>
                        <div class="text-end">
                            <span class="badge bg-dark"><?php echo pspv($copy_name); ?></span>
                            <div style="font-size:10.5px;" class="mt-1">
                                Status: <strong><?php echo pspv($slip['payment_status']); ?></strong>
                                <?php if ($slip['payment_status'] === 'Paid' && $slip['payment_date']): ?> (<?php echo pspv(date('d/m/Y', strtotime($slip['payment_date']))); ?>)<?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="row g-1 mb-2" style="font-size:11.5px;">
                        <div class="col-6"><strong>Name:</strong> <?php echo pspv($slip['emp_name']); ?> (<?php echo pspv($slip['emp_code']); ?>)</div>
                        <div class="col-6"><strong>Designation:</strong> <?php echo pspv($slip['designation_name'] ?? '—'); ?></div>
                        <div class="col-4"><strong>Payscale:</strong> <?php echo pspv($slip['payscale_title']); ?></div>
                        <div class="col-4"><strong>Work/Absent:</strong> <?php echo (int) $slip['working_days']; ?> / <?php echo (int) $slip['absent_days']; ?></div>
                        <div class="col-4"><strong>Bank A/C:</strong> <?php echo pspv($slip['bank_account_no'] ?: '—'); ?></div>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <table class="psp-2up-table">
                                <thead><tr><th>Earnings</th><th class="text-end">Amount</th></tr></thead>
                                <tbody>
                                    <tr><td>Basic Salary</td><td class="text-end"><?php echo psp_money($slip['basic_salary']); ?></td></tr>
                                    <?php foreach ($additions as $a): ?>
                                        <tr><td><?php echo pspv($a[0]); ?></td><td class="text-end"><?php echo psp_money($a[1]); ?></td></tr>
                                    <?php endforeach; ?>
                                </tbody>
                                <tfoot><tr class="fw-bold bg-light"><td>Total Earnings</td><td class="text-end"><?php echo psp_money($total_earnings); ?></td></tr></tfoot>
                            </table>
                        </div>
                        <div class="col-6">
                            <table class="psp-2up-table">
                                <thead><tr><th>Deductions</th><th class="text-end">Amount</th></tr></thead>
                                <tbody>
                                    <?php if ($deductions): foreach ($deductions as $d): ?>
                                        <tr><td><?php echo pspv($d[0]); ?></td><td class="text-end"><?php echo psp_money($d[1]); ?></td></tr>
                                    <?php endforeach; else: ?>
                                        <tr><td class="text-muted">No Deductions</td><td class="text-end">0.00</td></tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot><tr class="fw-bold bg-light"><td>Total Deductions</td><td class="text-end"><?php echo psp_money($slip['gross_deduction']); ?></td></tr></tfoot>
                            </table>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center bg-light border rounded px-2 py-1 mb-2" style="font-size:12px;">
                        <span><strong>Net Payable:</strong> <span class="text-muted fst-italic">(<?php echo pspv($net_words); ?>)</span></span>
                        <strong class="text-primary fs-6">BDT <?php echo psp_money($slip['net_salary']); ?></strong>
                    </div>

                    <div class="psp-bottom-dock">
                        <div class="row" style="font-size:10.5px;padding-top:40px;">
                            <div class="col-4 text-center"><div class="border-top pt-1">Employee Signature</div></div>
                            <div class="col-4 text-center"><div class="border-top pt-1">Accountant</div></div>
                            <div class="col-4 text-center"><div class="border-top pt-1">Authorized Signature</div></div>
                        </div>
                        <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'size' => 'half', 'border_top' => true]); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>
    <div class="card-custom psp-classic-sheet <?php echo $psp_gs_cls; ?>" style="max-width:820px;margin:0 auto;">
        <div class="d-flex justify-content-between align-items-start mb-3 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($inst['logo_path'])): ?><img src="../<?php echo pspv($inst['logo_path']); ?>" style="max-width:45px;max-height:45px;"><?php endif; ?>
                <div>
                    <h6 class="fw-bold text-primary mb-0"><?php echo pspv($inst['institute_name']); ?></h6>
                    <?php if (!empty($inst['phone_number'])): ?><div class="small text-muted">Phone: <?php echo pspv($inst['phone_number']); ?></div><?php endif; ?>
                    <?php if (!empty($inst['email'])): ?><div class="small text-primary"><?php echo pspv($inst['email']); ?></div><?php endif; ?>
                </div>
            </div>
            <?php if ($branch): ?>
                <div class="text-end">
                    <?php if (!empty($branch['branch_name']) && trim($branch['branch_name']) !== trim($inst['institute_name'])): ?>
                        <div class="fw-bold small"><?php echo pspv($branch['branch_name']); ?></div>
                    <?php endif; ?>
                    <?php if (!empty($branch['address'])): ?>
                        <div class="small text-muted"><?php echo pspv($branch['address']); ?><?php echo $branch['city'] ? ', ' . pspv($branch['city']) : ''; ?></div>
                    <?php endif; ?>
                    <?php if (!empty($branch['phone']) || !empty($inst['phone_number'])): ?>
                        <div class="small text-muted">Phone: <?php echo pspv($branch['phone'] ?: $inst['phone_number']); ?></div>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <hr class="mb-3">

        <div class="text-center mb-4">
            <h5 class="fw-bold mb-0">Pay Slip</h5>
            <div class="small text-muted">For the month of <?php echo pspv($months[(int) $slip['month']] ?? $slip['month']); ?> <?php echo (int) $slip['year']; ?></div>
        </div>

        <div class="psp-box mb-4">
            <table class="table table-borderless mb-0">
                <tbody>
                    <tr>
                        <td class="text-muted" style="width:150px;">Employee ID</td>
                        <td class="fw-bold"><?php echo pspv($slip['emp_code']); ?></td>
                        <td class="text-muted" style="width:150px;">Name</td>
                        <td class="fw-bold"><?php echo pspv($slip['emp_name']); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Designation</td>
                        <td><?php echo pspv($slip['designation_name'] ?? '—'); ?></td>
                        <td class="text-muted">Employee Type</td>
                        <td><?php echo pspv($slip['employee_type_name'] ?? '—'); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">Payscale</td>
                        <td><?php echo pspv($slip['payscale_title']); ?></td>
                        <td class="text-muted">Working Days</td>
                        <td><?php echo (int) $slip['working_days']; ?> (Absent: <?php echo (int) $slip['absent_days']; ?>)</td>
                    </tr>
                    <?php if (!empty($slip['bank_account_no'])): ?>
                    <tr>
                        <td class="text-muted">Bank A/C No</td>
                        <td colspan="3"><?php echo pspv($slip['bank_account_no']); ?></td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-md-6">
                <div class="psp-box h-100">
                    <div class="bg-success bg-opacity-10 fw-bold px-3 py-2 border-bottom">Earnings</div>
                    <table class="table table-borderless mb-0">
                        <tbody>
                            <tr>
                                <td>Basic Salary</td>
                                <td class="text-end"><?php echo psp_money($slip['basic_salary']); ?></td>
                            </tr>
                            <?php foreach ($additions as $a): ?>
                                <tr>
                                    <td><?php echo pspv($a[0]); ?></td>
                                    <td class="text-end"><?php echo psp_money($a[1]); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="border-top fw-bold">
                                <td>Total Earnings</td>
                                <td class="text-end"><?php echo psp_money($total_earnings); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="col-md-6">
                <div class="psp-box h-100">
                    <div class="bg-danger bg-opacity-10 fw-bold px-3 py-2 border-bottom">Deductions</div>
                    <table class="table table-borderless mb-0">
                        <tbody>
                            <?php if ($deductions): foreach ($deductions as $d): ?>
                                <tr>
                                    <td><?php echo pspv($d[0]); ?></td>
                                    <td class="text-end"><?php echo psp_money($d[1]); ?></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td class="text-muted">No Deductions</td><td class="text-end">0.00</td></tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot>
                            <tr class="border-top fw-bold">
                                <td>Total Deductions</td>
                                <td class="text-end"><?php echo psp_money($slip['gross_deduction']); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="psp-box mb-4 bg-light">
            <div class="d-flex justify-content-between align-items-center px-3 py-3">
                <span class="fw-bold fs-5">Net Salary</span>
                <span class="fw-bold fs-4 text-primary"><?php echo psp_money($slip['net_salary']); ?></span>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-6">
                <span class="text-muted">Payment Status: </span>
                <?php echo $slip['payment_status'] === 'Paid' ? '<span class="badge bg-success">Paid</span>' : '<span class="badge bg-secondary">Unpaid</span>'; ?>
            </div>
            <div class="col-6 text-end">
                <?php if ($slip['payment_status'] === 'Paid'): ?>
                    <span class="text-muted">Paid on <?php echo $slip['payment_date'] ? pspv(date('d M Y', strtotime($slip['payment_date']))) : '—'; ?> via <?php echo pspv($slip['payment_method']); ?></span>
                <?php endif; ?>
            </div>
        </div>

        <div class="psp-bottom-dock">
            <div class="row" style="padding-top:40px;">
                <div class="col-4 text-center">
                    <div class="border-top pt-2">Employee Signature</div>
                </div>
                <div class="col-4 text-center">
                    <div class="border-top pt-2">Accountant</div>
                </div>
                <div class="col-4 text-center">
                    <div class="border-top pt-2">Authorized Signature</div>
                </div>
            </div>
            <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'size' => 'full', 'border_top' => true]); ?>
        </div>
    </div>
    <?php endif; ?>

<?php else:
    // =====================================================================
    // Finalized Salary Sheet ফিল্টার করে Employee লিস্ট থেকে Pay Slip বাছাই (LIST VIEW)
    // =====================================================================
    $f_year     = (int) ($_GET['f_year'] ?? date('Y'));
    $f_month    = (int) ($_GET['f_month'] ?? date('n'));
    $f_payscale = (int) ($_GET['f_payscale'] ?? 0);
    $f_role     = trim((string) ($_GET['f_role'] ?? ''));
    $role_types = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];
    if ($f_role !== '' && !in_array($f_role, $role_types, true)) { $f_role = ''; }
    $f_desig    = (int) ($_GET['f_desig'] ?? 0);
    $f_emp      = (int) ($_GET['f_emp'] ?? 0);
    $f_keyword  = trim($_GET['f_keyword'] ?? '');

    $payscales = [];
    try {
        $ps_w = []; $ps_p = [];
        branch_apply_filter($ps_w, $ps_p, 'branch_id');
        $ps_st = $pdo->prepare("SELECT id, title FROM payroll_payscales" . ($ps_w ? ' WHERE ' . implode(' AND ', $ps_w) : '') . " ORDER BY title ASC");
        $ps_st->execute($ps_p);
        $payscales = $ps_st->fetchAll();
    } catch (Throwable $e) {
        $payscales = [];
    }

    $designations = $pdo->query("SELECT id, type, title FROM designations WHERE status = 'Active' ORDER BY title ASC")->fetchAll();
    $ew = ["is_current = 1"]; $ep = [];
    branch_apply_filter($ew, $ep, 'branch_id');
    $est = $pdo->prepare("SELECT id, employee_id, name, type AS role_type, designation_id FROM employees WHERE " . implode(' AND ', $ew) . " ORDER BY name ASC");
    $est->execute($ep);
    $employees_list = $est->fetchAll();

    $where = ["s.status = 'Finalized'", "s.year = ?", "s.month = ?"];
    $params = [$f_year, $f_month];
    branch_apply_filter($where, $params, 's.branch_id');
    branch_apply_filter($where, $params, 'e.branch_id');
    if ($f_payscale > 0) { $where[] = "s.payscale_id = ?"; $params[] = $f_payscale; }
    if ($f_role !== '')  { $where[] = "e.type = ?"; $params[] = $f_role; }
    if ($f_desig > 0)    { $where[] = "e.designation_id = ?"; $params[] = $f_desig; }
    if ($f_emp > 0)      { $where[] = "e.id = ?"; $params[] = $f_emp; }
    if ($f_keyword !== '') {
        $where[] = "(e.name LIKE ? OR e.employee_id LIKE ?)";
        $params[] = '%' . $f_keyword . '%';
        $params[] = '%' . $f_keyword . '%';
    }

    $rows = [];
    try {
        $sql = "SELECT si.id AS item_id, e.employee_id AS emp_code, e.name AS emp_name, si.net_salary, si.payment_status,
                       p.title AS payscale_title
                FROM payroll_salary_sheet_items si
                JOIN payroll_salary_sheets s ON s.id = si.sheet_id
                JOIN employees e ON e.id = si.employee_id
                LEFT JOIN payroll_payscales p ON p.id = s.payscale_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY e.name ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
    } catch (Throwable $e) {
        $rows = [];
    }
    ?>
    <div class="card-custom mb-3">
        <h6 class="fw-bold mb-3"><i class="fa-solid fa-file-invoice"></i> Employee Pay Slip Print — ফিল্টার</h6>
        <form method="GET" action="index.php" class="row g-3 align-items-end">
            <input type="hidden" name="page" value="payroll_payslip_print">
            <div class="col-md-2">
                <label class="form-label fw-bold">Year <span class="text-danger">*</span></label>
                <input type="number" name="f_year" class="form-control" value="<?php echo (int) $f_year; ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Month <span class="text-danger">*</span></label>
                <select name="f_month" class="form-select" required>
                    <?php foreach ($months as $mi => $mn): ?>
                        <option value="<?php echo $mi; ?>" <?php echo $f_month === $mi ? 'selected' : ''; ?>><?php echo $mn; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Payscale</label>
                <select name="f_payscale" class="form-select">
                    <option value="0">All Payscales</option>
                    <?php foreach ($payscales as $ps): ?>
                        <option value="<?php echo (int) $ps['id']; ?>" <?php echo $f_payscale === (int) $ps['id'] ? 'selected' : ''; ?>><?php echo pspv($ps['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Role Type</label>
                <select name="f_role" id="pspRoleSelect" class="form-select" onchange="pspCascade('role')">
                    <option value="">All Roles</option>
                    <?php foreach ($role_types as $rt): ?>
                        <option value="<?php echo pspv($rt); ?>" <?php echo $f_role === $rt ? 'selected' : ''; ?>><?php echo pspv($rt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Designation</label>
                <select name="f_desig" id="pspDesigSelect" class="form-select" onchange="pspCascade('desig')">
                    <option value="0">All Designations</option>
                    <?php foreach ($designations as $dg): ?>
                        <option value="<?php echo (int) $dg['id']; ?>" data-role="<?php echo pspv($dg['type']); ?>" <?php echo $f_desig === (int) $dg['id'] ? 'selected' : ''; ?>><?php echo pspv($dg['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Payslip Template</label>
                <select name="tpl" class="form-select">
                    <?php foreach ($psp_templates as $tk => $tl): ?>
                        <option value="<?php echo pspv($tk); ?>" <?php echo $tpl === $tk ? 'selected' : ''; ?>><?php echo pspv($tl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold">Employee</label>
                <select name="f_emp" id="pspEmpSelect" class="form-select">
                    <option value="0">All Employees</option>
                    <?php foreach ($employees_list as $el): ?>
                        <option value="<?php echo (int) $el['id']; ?>" data-role="<?php echo pspv($el['role_type']); ?>" data-desig="<?php echo (int) $el['designation_id']; ?>" <?php echo $f_emp === (int) $el['id'] ? 'selected' : ''; ?>><?php echo pspv($el['employee_id'] . ' - ' . $el['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold">Employee Name / ID</label>
                <input type="text" name="f_keyword" class="form-control" placeholder="Search..." value="<?php echo pspv($f_keyword); ?>">
            </div>
            <div class="col-md-4 text-end">
                <button type="submit" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
            </div>
        </form>
    </div>
    <script>
    function pspCascade(lvl) {
        var role = document.getElementById('pspRoleSelect').value;
        var dgSel = document.getElementById('pspDesigSelect');
        var empSel = document.getElementById('pspEmpSelect');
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
    pspCascade('role');
    </script>

    <div class="card-custom">
        <h6 class="fw-bold mb-3">
            <?php echo pspv($months[$f_month] ?? $f_month); ?> <?php echo (int) $f_year; ?> — Employee লিস্ট
        </h6>
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr><th>Srl.</th><th>Employee ID</th><th>Name</th><th>Payscale</th><th class="text-end">Net Salary</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php if ($rows): $srl = 1; foreach ($rows as $r): ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td><?php echo pspv($r['emp_code']); ?></td>
                            <td><?php echo pspv($r['emp_name']); ?></td>
                            <td><?php echo pspv($r['payscale_title']); ?></td>
                            <td class="text-end"><?php echo psp_money($r['net_salary']); ?></td>
                            <td><?php echo $r['payment_status'] === 'Paid' ? '<span class="badge bg-success">Paid</span>' : '<span class="badge bg-secondary">Unpaid</span>'; ?></td>
                            <td>
                                <a href="index.php?page=payroll_payslip_print&view=print&item_id=<?php echo (int) $r['item_id']; ?>&tpl=<?php echo urlencode($tpl); ?>" class="btn btn-sm btn-primary" style="background-color:#1e3a8a;" target="_blank">
                                    <i class="fa-solid fa-print"></i> Pay Slip
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">এই মাসে কোনো Finalized Salary Sheet / Employee পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
