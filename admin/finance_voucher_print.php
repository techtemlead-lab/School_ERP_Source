<?php
// admin/finance_voucher_print.php - Enterprise Multi-Size Finance Voucher Print
require_once __DIR__ . '/../config/portal_access.php';
erp_portal_controller_role(['admin']);
erp_portal_require_role($pdo, 'admin', 'finance_voucher_print');
if (function_exists('sec_enforce_session')) {
    sec_enforce_session($pdo, 'admin');
}
branch_ensure_column($pdo, 'finance_vouchers');
function vpv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
function vp_money($n): string { return number_format((float) $n, 2); }

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS finance_vouchers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        voucher_no VARCHAR(50) NOT NULL,
        voucher_type VARCHAR(20) NOT NULL,
        transaction_date DATE NOT NULL,
        payment_type VARCHAR(10) NOT NULL DEFAULT 'Cash',
        description TEXT NULL,
        total_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        created_by VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_voucher_no (voucher_no),
        KEY idx_type (voucher_type), KEY idx_date (transaction_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS finance_voucher_details (
        id INT AUTO_INCREMENT PRIMARY KEY,
        voucher_id INT NOT NULL,
        ac_head_id INT NOT NULL,
        amount DECIMAL(12,2) NOT NULL DEFAULT 0,
        remarks VARCHAR(255) NULL,
        KEY idx_voucher (voucher_id), KEY idx_head (ac_head_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
function vp_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $chk = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $chk->execute([$table, $column]);
    if (!$chk->fetch()) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}
$id = (int) ($_GET['id'] ?? 0);
$voucher = false;
try {
    vp_ensure_column($pdo, 'finance_vouchers', 'cheque_no', "VARCHAR(60) NULL AFTER payment_type");
    vp_ensure_column($pdo, 'finance_vouchers', 'party_name', "VARCHAR(150) NULL AFTER cheque_no");

    $fvp_w = ['id = ?']; $fvp_p = [$id];
    branch_apply_filter($fvp_w, $fvp_p);
    $stmt = $pdo->prepare("SELECT * FROM finance_vouchers WHERE " . implode(' AND ', $fvp_w));
    $stmt->execute($fvp_p);
    $voucher = $stmt->fetch();
} catch (Throwable $e) {
    $voucher = false;
}

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch();
if (!$inst) { $inst = ['institute_name' => 'School Name', 'phone_number' => '', 'logo_path' => null]; }

$details = [];
if ($voucher) {
    $d = $pdo->prepare(
        "SELECT vd.*, h.ac_head, h.ac_code FROM finance_voucher_details vd
         LEFT JOIN finance_account_heads h ON h.id = vd.ac_head_id
         WHERE vd.voucher_id = ? ORDER BY vd.id ASC"
    );
    $d->execute([$id]);
    $details = $d->fetchAll();
}

require_once __DIR__ . '/../config/branding_policy.php';
require_once __DIR__ . '/../config/money_receipt_render.php';
require_once __DIR__ . '/../config/document_templates.php';
$vp_branch = null;
try {
    $vp_bid = function_exists('branch_current_id') ? branch_current_id() : null;
    if ($vp_bid !== null) {
        $bs = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
        $bs->execute([$vp_bid]);
        $vp_branch = $bs->fetch();
    } else {
        $vp_branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
    }
} catch (\Throwable $e) { $vp_branch = null; }
$vp_addr = $vp_branch ? trim(($vp_branch['address'] ?? '') . ', ' . ($vp_branch['city'] ?? '') . ' ' . ($vp_branch['zip_code'] ?? ''), ', ') : '';
$vp_is_recv = $voucher && $voucher['voucher_type'] === 'Receive';

$vp_templates = [
    'corporate_audit'      => ['label' => 'Corporate Audit (Portrait A4)', 'ori' => 'portrait', 'paper' => 'A4'],
    'half_a5_landscape'    => ['label' => 'Compact Accounting Pad (A5 Landscape)', 'ori' => 'landscape', 'paper' => 'A5'],
    'dual_office_party'    => ['label' => 'Dual 2-Up (Office Copy + Party Copy)', 'ori' => 'portrait', 'paper' => 'A4'],
    'international_ledger' => ['label' => 'IFRS Executive Ledger (Portrait A4)', 'ori' => 'portrait', 'paper' => 'A4'],
];
$vp_tpl = isset($vp_templates[$_GET['tpl'] ?? '']) ? (string) $_GET['tpl'] : 'corporate_audit';
$vp_paper = isset($_GET['paper']) && in_array(strtoupper((string) $_GET['paper']), ['A4', 'A5', 'LETTER', 'LEGAL'], true)
    ? strtoupper((string) $_GET['paper'])
    : $vp_templates[$vp_tpl]['paper'];
$vp_ori = $vp_templates[$vp_tpl]['ori'];
$vp_color = (($_GET['color'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$vp_dims = dt_paper_dims_mm($vp_paper, $vp_ori);
$vp_min_h_mm = dt_print_content_min_height_mm($vp_paper, $vp_ori, 'normal');
$vp_pow_size = ($vp_tpl === 'dual_office_party' || $vp_paper === 'A5') ? 'half' : 'full';
$vp_logo_src = dt_logo_src($inst['logo_path'] ?? '', '../');
?>
<style>
    <?php echo dt_page_print_css($vp_paper, $vp_ori, 'normal'); ?>
    @media print {
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        html, body { background: #fff !important; }
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, .alert, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; }
        .voucher-print-wrap { box-shadow: none !important; border: none !important; max-width: none !important; width: 100% !important; padding: 0 !important; <?php echo $vp_tpl === 'dual_office_party' ? '' : 'min-height: ' . $vp_min_h_mm . 'mm !important;'; ?> }
        .vp-table tr { page-break-inside: avoid; }
    }
    .voucher-print-wrap {
        background: #fff; width: <?php echo $vp_dims['w']; ?>mm; max-width: 100%; margin: 0 auto;
        padding: <?php echo $vp_tpl === 'half_a5_landscape' ? '6mm 8mm' : '10mm 12mm'; ?>;
        border: 1px solid #cbd5e1; box-shadow: 0 4px 16px rgba(15,23,42,.12);
        position: relative; overflow: hidden; display: flex; flex-direction: column;
        min-height: <?php echo $vp_tpl === 'dual_office_party' ? 'auto' : $vp_min_h_mm . 'mm'; ?>;
        font-family: Arial, 'Noto Sans Bengali', sans-serif; color: #111827; box-sizing: border-box;
    }
    .voucher-print-wrap.dt-grayscale { filter: grayscale(100%) contrast(108%); }
    .vp-watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%,-50%); max-width: 55%; max-height: 55%; opacity: .065; z-index: 1; pointer-events: none; }
    .vp-body { position: relative; z-index: 2; flex: 1 1 auto; display: flex; flex-direction: column; }
    .vp-head { display: flex; align-items: flex-start; gap: 10px; }
    .vp-head-logo { width: 52px; flex: 0 0 52px; } .vp-head-logo img { max-width: 52px; max-height: 52px; object-fit: contain; }
    .vp-head-text { flex: 1 1 auto; text-align: center; }
    .vp-head-text h4 { margin: 0; font-weight: 700; color: #1f2937; font-size: <?php echo $vp_tpl === 'half_a5_landscape' ? '16px' : '19px'; ?>; }
    .vp-inst-line { font-size: 11px; color: #4b5563; }
    .vp-head-qr { width: 54px; flex: 0 0 54px; }
    .vp-tagrow { display: flex; justify-content: space-between; align-items: center; margin: 8px 0; }
    .vp-pill { background: #1e3a5f; color: #fff; font-weight: 700; font-size: 11.5px; letter-spacing: .6px; padding: 5px 12px; border-radius: 4px; text-transform: uppercase; }
    .vp-pill-out { border: 1.5px solid #1e3a5f; color: #1e3a5f; font-weight: 700; font-size: 11px; letter-spacing: .5px; padding: 4px 11px; border-radius: 999px; text-transform: uppercase; }
    table.vp-grid { width: 100%; border-collapse: collapse; border: 1px solid #d1d5db; margin-bottom: 8px; }
    table.vp-grid td { width: 50%; border: 1px solid #e5e7eb; padding: 4px 8px; vertical-align: top; }
    .vp-lbl { display: block; font-size: 9px; color: #6b7280; text-transform: uppercase; letter-spacing: .4px; }
    .vp-val { display: block; font-size: 12.5px; font-weight: 700; color: #111827; word-break: break-word; }
    .vp-table { width: 100%; border-collapse: collapse; border: 1px solid #d1d5db; margin-top: 4px; font-size: <?php echo $vp_tpl === 'half_a5_landscape' ? '11px' : '12.5px'; ?>; }
    .vp-table th { background: #e8eef7; color: #1f2937; border-bottom: 1px solid #cbd5e1; padding: 5px 8px; text-align: left; font-weight: 700; }
    .vp-table td { padding: 5px 8px; border-bottom: 1px solid #e5e7eb; }
    .vp-table .vp-total td { border-top: 1px solid #9ca3af; font-weight: 700; }
    .vp-table .text-end, .vp-table th.text-end { text-align: right; }
    .vp-words { font-size: 11.5px; font-style: italic; margin: 6px 0; }
    .vp-desc { border: 1px solid #d1d5db; border-radius: 4px; padding: 5px 9px; font-size: 12px; margin-top: 4px; }
    .vp-stamp { position: absolute; bottom: 52mm; right: 16mm; z-index: 3; transform: rotate(-18deg); width: 100px; height: 100px; border: 3px double; border-radius: 50%;
                display: flex; flex-direction: column; align-items: center; justify-content: center; opacity: .38; pointer-events: none; }
    .vp-stamp b { font-size: 15px; letter-spacing: 1px; } .vp-stamp span { font-size: 9px; }
    .vp-sign { display: flex; justify-content: space-between; margin-top: auto; padding-top: <?php echo ($vp_tpl === 'dual_office_party' || $vp_tpl === 'half_a5_landscape') ? '40px' : '54px'; ?>; gap: 12px; break-inside: avoid; page-break-inside: avoid; }
    .vp-sign div { border-top: 1px solid #374151; flex: 1; text-align: center; padding-top: 4px; font-size: 11.5px; font-weight: 700; }
    .vp-foot { text-align: center; font-size: 8.5px; color: #9ca3af; margin-top: 4px; }
    .vp-ifrs-band { background: linear-gradient(135deg,#0f172a,#1e3a8a); color: #fff; padding: 10px 14px; border-bottom: 4px solid #b45309; display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; border-radius: 4px 4px 0 0; }
    .vp-dual-copy { border: 1.5px solid #334155; border-radius: 6px; padding: 6mm 8mm; position: relative; display: flex; flex-direction: column; min-height: 131mm; box-sizing: border-box; }
    .voucher-print-wrap .dt-cut-line { margin: 8px 0 !important; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a href="index.php?page=finance_vouchers_list" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> Back to List</a>
    <?php if ($voucher): ?>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select class="form-select form-select-sm" style="width:auto;" onchange="vpNav('tpl', this.value)">
                <?php foreach ($vp_templates as $vk => $vm): ?>
                    <option value="<?php echo vpv($vk); ?>" <?php echo $vp_tpl === $vk ? 'selected' : ''; ?>><?php echo vpv($vm['label']); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="vpNav('paper', this.value)">
                <?php foreach (['A4', 'A5', 'LETTER', 'LEGAL'] as $pk): ?>
                    <option value="<?php echo $pk; ?>" <?php echo $vp_paper === $pk ? 'selected' : ''; ?>><?php echo $pk; ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="vpNav('color', this.value)">
                <option value="color" <?php echo $vp_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $vp_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <button type="button" class="btn btn-primary btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
        </div>
        <script>
            function vpNav(k, v) {
                const u = new URL(window.location.href);
                u.searchParams.set(k, v);
                if (k === 'tpl') u.searchParams.delete('paper');
                window.location.href = u.toString();
            }
        </script>
    <?php endif; ?>
</div>

<?php if (!$voucher): ?>
    <div class="alert alert-danger">ভাউচার খুঁজে পাওয়া যায়নি।</div>
<?php else:
    $vp_color_hex = $vp_is_recv ? '#15803d' : '#1e3a5f';
    $vp_qr_text = $voucher['voucher_no'] . ' | ' . vp_money($voucher['total_amount']) . ' | ' . $voucher['transaction_date'];
    $render_core = static function (string $copy_badge = '') use ($voucher, $inst, $vp_addr, $vp_logo_src, $details, $vp_is_recv, $vp_color_hex, $vp_qr_text, $vp_tpl, $vp_pow_size): string {
        ob_start(); ?>
        <?php if ($vp_tpl === 'international_ledger' && $copy_badge === ''): ?>
            <div class="vp-ifrs-band">
                <div class="d-flex align-items-center gap-2">
                    <?php if ($vp_logo_src !== ''): ?><img src="<?php echo vpv($vp_logo_src); ?>" style="height:40px;background:#fff;padding:3px;border-radius:4px;" alt=""><?php endif; ?>
                    <div>
                        <div class="fw-bold" style="font-size:16px;"><?php echo vpv($inst['institute_name']); ?></div>
                        <?php if ($vp_addr !== ''): ?><div style="font-size:10.5px;color:#cbd5e1;"><?php echo vpv($vp_addr); ?></div><?php endif; ?>
                    </div>
                </div>
                <div class="text-end">
                    <div style="font-size:12px;font-weight:800;color:#fbbf24;letter-spacing:1px;"><?php echo $vp_is_recv ? 'OFFICIAL RECEIVE VOUCHER' : 'OFFICIAL PAYMENT VOUCHER'; ?></div>
                    <div style="font-size:10.5px;color:#e2e8f0;">IFRS / Audit Standard &bull; #<?php echo vpv($voucher['voucher_no']); ?></div>
                </div>
            </div>
        <?php else: ?>
            <div class="vp-head">
                <div class="vp-head-logo"><?php if ($vp_logo_src !== ''): ?><img src="<?php echo vpv($vp_logo_src); ?>" alt=""><?php endif; ?></div>
                <div class="vp-head-text">
                    <h4><?php echo vpv($inst['institute_name']); ?></h4>
                    <?php if ($vp_addr !== ''): ?><div class="vp-inst-line">(<?php echo vpv($vp_addr); ?>)</div><?php endif; ?>
                    <?php if (!empty($inst['phone_number'])): ?><div class="vp-inst-line">Phone: <?php echo vpv($inst['phone_number']); ?></div><?php endif; ?>
                </div>
                <div class="vp-head-qr"><?php echo dt_qr_img($vp_qr_text, 52); ?></div>
            </div>
        <?php endif; ?>

        <div class="vp-tagrow">
            <div class="vp-pill"><?php echo $vp_is_recv ? 'Receive Voucher' : 'Payment Voucher'; ?><?php echo $copy_badge ? ' — ' . vpv($copy_badge) : ''; ?></div>
            <div class="vp-pill-out"><?php echo vpv($voucher['payment_type']); ?></div>
        </div>

        <table class="vp-grid">
            <tr>
                <td><span class="vp-lbl">Voucher No</span><span class="vp-val"><?php echo vpv($voucher['voucher_no']); ?></span></td>
                <td><span class="vp-lbl">Date</span><span class="vp-val"><?php echo vpv(date('d F Y', strtotime($voucher['transaction_date']))); ?></span></td>
            </tr>
            <tr>
                <td><span class="vp-lbl">Payment Type</span><span class="vp-val"><?php echo vpv($voucher['payment_type']); ?></span></td>
                <td><span class="vp-lbl">Cheque / Deposit Slip No</span><span class="vp-val"><?php echo !empty($voucher['cheque_no']) ? vpv($voucher['cheque_no']) : '—'; ?></span></td>
            </tr>
            <?php if (!empty($voucher['party_name'])): ?>
            <tr><td colspan="2"><span class="vp-lbl"><?php echo $vp_is_recv ? 'Received From' : 'Paid To'; ?></span><span class="vp-val"><?php echo vpv($voucher['party_name']); ?></span></td></tr>
            <?php endif; ?>
        </table>

        <table class="vp-table">
            <thead><tr><th style="width:45px;">Srl.</th><th>Particulars (A/C Head)</th><th style="width:120px;" class="text-end">Amount (৳)</th><th>Remarks</th></tr></thead>
            <tbody>
                <?php $srl = 1; foreach ($details as $d): ?>
                    <tr>
                        <td><?php echo $srl++; ?></td>
                        <td><?php echo vpv($d['ac_head'] ?? ''); ?> <?php echo $d['ac_code'] ? '(' . vpv($d['ac_code']) . ')' : ''; ?></td>
                        <td class="text-end"><?php echo vp_money($d['amount']); ?></td>
                        <td><?php echo vpv($d['remarks']); ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr class="vp-total"><td colspan="2" class="text-end">Total :</td><td class="text-end"><?php echo vp_money($voucher['total_amount']); ?></td><td></td></tr>
            </tbody>
        </table>
        <div class="vp-words"><b>In Words :</b> <?php echo vpv(ucfirst(mr_number_to_words((int) round((float) $voucher['total_amount']))) . ' Tk. Only'); ?></div>
        <?php if (!empty($voucher['description'])): ?>
            <div class="vp-desc"><strong>Description:</strong> <?php echo nl2br(vpv($voucher['description'])); ?></div>
        <?php endif; ?>
        <div class="vp-sign">
            <div>Prepared By</div>
            <div>Checked By</div>
            <div>Authorized Signature</div>
        </div>
        <?php if ($copy_badge !== ''): ?>
            <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'logo_prefix' => '../', 'size' => $vp_pow_size, 'border_top' => true]); ?>
        <?php endif; ?>
        <?php return (string) ob_get_clean();
    };
    ?>
    <div class="voucher-print-wrap <?php echo $vp_color === 'grayscale' ? 'dt-grayscale' : ''; ?>">
        <?php if ($vp_logo_src !== ''): ?><img src="<?php echo vpv($vp_logo_src); ?>" class="vp-watermark" alt=""><?php endif; ?>
        <div class="vp-body">
            <?php if ($vp_tpl === 'dual_office_party'): ?>
                <div class="vp-dual-copy"><?php echo $render_core('Office Copy'); ?></div>
                <?php echo dt_counterfoil_cut_line_svg('CUT HERE / কাটিং লাইন'); ?>
                <div class="vp-dual-copy"><?php echo $render_core('Party / Payee Copy'); ?></div>
            <?php else: ?>
                <div class="vp-stamp" style="color:<?php echo $vp_color_hex; ?>;border-color:<?php echo $vp_color_hex; ?>;"><b><?php echo $vp_is_recv ? 'RECEIVED' : 'PAID'; ?></b><span><?php echo vpv(date('d/m/Y', strtotime($voucher['transaction_date']))); ?></span></div>
                <?php echo $render_core(); ?>
                <?php if ($vp_tpl === 'international_ledger'): ?>
                    <div class="d-flex justify-content-between align-items-center mt-2">
                        <div><?php echo dt_gold_seal_svg('AUDIT VERIFIED', 66); ?></div>
                        <div><?php echo dt_qr_img($vp_qr_text, 56); ?></div>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <div class="vp-foot">Printed on <?php echo vpv(date('d M Y, h:i A')); ?></div>
            <?php if ($vp_tpl !== 'dual_office_party'): ?>
                <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'logo_prefix' => '../', 'size' => $vp_pow_size, 'border_top' => true]); ?>
            <?php endif; ?>
        </div>
    </div>
    <?php echo dt_qr_script(); ?>
<?php endif; ?>
