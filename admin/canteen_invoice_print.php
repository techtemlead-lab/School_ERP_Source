<?php
// admin/canteen_invoice_print.php - Canteen Sale Invoice (4 Enterprise Real-Size Templates)
require_once __DIR__ . '/../config/runtime.php';
erp_session_start();
require_once __DIR__ . '/../config/db.php';

require_once __DIR__ . '/../config/portal_access.php';
require_once __DIR__ . '/../config/branch_scope.php';
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';
erp_portal_require_role($pdo, 'admin', ['canteen_pos', 'canteen_due']);
$can_print = !empty($_SESSION['is_super_admin']) || in_array($_SESSION['user_role'] ?? '', ['Admin', 'Canteen Staff'], true);
if (!$can_print) {
    http_response_code(403);
    die('এই Invoice দেখার অনুমতি আপনার নেই।');
}

function ipv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$sale_id = (int) ($_GET['id'] ?? 0);

$pr_where = ['id = ?']; $pr_params = [$sale_id];
branch_apply_filter($pr_where, $pr_params);
$stmt = $pdo->prepare("SELECT * FROM canteen_sales WHERE " . implode(' AND ', $pr_where));
$stmt->execute($pr_params);
$sale = $stmt->fetch();

if (!$sale) {
    die('এই Invoice পাওয়া যায়নি।');
}

$stmt = $pdo->prepare(
    "SELECT si.qty, si.rate, si.amount, mi.name AS item_name
     FROM canteen_sale_items si LEFT JOIN canteen_menu_items mi ON mi.id = si.menu_item_id
     WHERE si.sale_id = ? ORDER BY si.id ASC"
);
$stmt->execute([$sale_id]);
$lines = $stmt->fetchAll();

$extra_info = null;
if ($sale['buyer_type'] === 'student' && $sale['student_pk']) {
    $stmt = $pdo->prepare(
        "SELECT s.roll_no, s.student_id, c.class_name, sec.section_name
         FROM students s
         LEFT JOIN academic_classes c ON c.id = s.class_id
         LEFT JOIN academic_sections sec ON sec.id = s.section_id
         WHERE s.id = ?"
    );
    $stmt->execute([$sale['student_pk']]);
    $extra_info = $stmt->fetch() ?: null;
}

$institute_name = $_SESSION['institute_branch'] ?? 'School ERP';
$subtotal = (float) $sale['total_amount'] + (float) $sale['discount_amount'];
$inst_row = $pdo->query("SELECT institute_name, phone_number, logo_path FROM institute_settings WHERE id = 1")->fetch();
$logo_path = $inst_row['logo_path'] ?? null;
$logo_src = dt_logo_src($logo_path, '../');
if (!empty($inst_row['institute_name']) && $institute_name === 'School ERP') {
    $institute_name = $inst_row['institute_name'];
}

$buyer_badge = ['student' => 'Student', 'employee' => 'Teacher/Staff', 'walkin' => 'Walk-in Customer'][$sale['buyer_type']] ?? 'Walk-in Customer';
$inv_templates = [
    'corporate_a4' => ['label' => 'Corporate Invoice (A4 Portrait)', 'paper' => 'A4', 'ori' => 'portrait'],
    'cash_memo_a5' => ['label' => 'Cash Memo (A5 Half-Page)', 'paper' => 'A5', 'ori' => 'portrait'],
    'thermal_80mm' => ['label' => 'Thermal POS Roll (80mm)', 'paper' => '80MM', 'ori' => 'portrait'],
    'dual_a4_2up'  => ['label' => 'Dual 2-Up (Office + Customer A4)', 'paper' => 'A4', 'ori' => 'portrait'],
];
$tpl = isset($inv_templates[$_GET['tpl'] ?? '']) ? (string) $_GET['tpl'] : 'corporate_a4';
$color_mode = (($_GET['color'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$show_powered = erp_branding_resolve_show('money_receipt', true);
$qr_payload = 'CANTEEN|' . $sale['invoice_no'] . '|AMT:' . number_format((float) $sale['total_amount'], 2, '.', '') . '|DUE:' . number_format((float) $sale['due_amount'], 2, '.', '');
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="UTF-8">
    <title>Invoice - <?php echo ipv($sale['invoice_no']); ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        <?php echo dt_page_print_css($inv_templates[$tpl]['paper'], $inv_templates[$tpl]['ori'], $tpl === 'thermal_80mm' ? 'none' : 'normal'); ?>
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { font-family: 'Segoe UI', Tahoma, sans-serif; background: #f1f5f9; padding: 20px; }
        .dt-grayscale { filter: grayscale(100%) contrast(108%); }
        .invoice-box { max-width: <?php echo $tpl === 'cash_memo_a5' ? '140mm' : ($tpl === 'thermal_80mm' ? '80mm' : '820px'); ?>; margin: 0 auto; background: #fff; padding: <?php echo $tpl === 'thermal_80mm' ? '4mm' : ($tpl === 'cash_memo_a5' ? '18px' : '32px'); ?>; border-radius: 8px; box-shadow: 0 4px 20px rgba(0,0,0,0.08); position: relative; overflow: hidden; display: flex; flex-direction: column; box-sizing: border-box; min-height: <?php echo $tpl === 'corporate_a4' ? '274mm' : ($tpl === 'cash_memo_a5' ? '190mm' : 'auto'); ?>; }
        .inv-body-outer { position: relative; flex: 1 1 auto; display: flex; flex-direction: column; }
        .inv-body-inner { position: relative; z-index: 2; flex: 1 1 auto; display: flex; flex-direction: column; }
        .inv-bottom-dock { margin-top: auto; width: 100%; padding-top: 10px; break-inside: avoid; page-break-inside: avoid; }
        .invoice-box .dt-cut-line { margin: 8px 0 !important; }
        .invoice-head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid #0d6efd; padding-bottom: 12px; margin-bottom: 16px; }
        .invoice-head h2 { font-weight: 800; color: #0a2540; margin: 0; font-size: <?php echo $tpl === 'cash_memo_a5' ? '17px' : '22px'; ?>; }
        .invoice-head .badge-invoice { text-align: right; }
        .invoice-head .badge-invoice .inv-no { font-size: 17px; font-weight: 700; color: #0d6efd; }
        .buyer-box { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 14px; margin-bottom: 16px; font-size: 13px; }
        table.items-table th { background: #0a2540; color: #fff; font-size: 12.5px; }
        table.items-table td, table.items-table th { padding: <?php echo $tpl === 'cash_memo_a5' ? '5px 8px' : '8px 11px'; ?>; font-size: <?php echo $tpl === 'cash_memo_a5' ? '12px' : '13px'; ?>; }
        .totals-box { max-width: 290px; margin-left: auto; margin-top: 10px; }
        .totals-box .row-line { display: flex; justify-content: space-between; padding: 3px 0; font-size: 13px; }
        .totals-box .row-line.grand { font-size: 16px; font-weight: 800; border-top: 2px solid #0a2540; margin-top: 4px; padding-top: 6px; }
        .totals-box .row-line.due { color: #dc2626; font-weight: 700; }
        .footer-note { text-align: center; color: #94a3b8; font-size: 11px; margin-top: 18px; }
        .pos-80 { font-family: 'Courier New', monospace; font-size: 11px; color: #000; }
        .pos-dash { border-top: 1px dashed #000; margin: 5px 0; }
        .dual-copy { border: 1.5px solid #334155; border-radius: 6px; padding: 12px 16px; display: flex; flex-direction: column; min-height: 134mm; box-sizing: border-box; }
        .no-print { max-width: 820px; margin: 0 auto 16px; display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; }
        @media print {
            body { background: #fff; padding: 0; margin: 0; }
            .invoice-box { box-shadow: none; padding: 0; max-width: <?php echo $tpl === 'thermal_80mm' ? '80mm' : '100%'; ?>; border-radius: 0; min-height: <?php echo $tpl === 'corporate_a4' ? '274mm' : ($tpl === 'cash_memo_a5' ? '190mm' : 'auto'); ?>; }
            .dual-copy { min-height: 134mm !important; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="no-print">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select class="form-select form-select-sm" style="width:auto;" onchange="cinvNav('tpl', this.value)">
                <?php foreach ($inv_templates as $tk => $tm): ?>
                    <option value="<?php echo ipv($tk); ?>" <?php echo $tpl === $tk ? 'selected' : ''; ?>><?php echo ipv($tm['label']); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="cinvNav('color', this.value)">
                <option value="color" <?php echo $color_mode === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $color_mode === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-primary btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
            <button class="btn btn-secondary btn-sm" onclick="window.close()">Close</button>
        </div>
    </div>
    <script>
        function cinvNav(k, v) {
            const u = new URL(window.location.href);
            u.searchParams.set(k, v);
            u.searchParams.delete('autoprint');
            window.location.href = u.toString();
        }
    </script>

    <?php
    $render_inv_body = static function (string $copy_lbl = '') use ($sale, $lines, $extra_info, $institute_name, $subtotal, $logo_src, $buyer_badge, $qr_payload, $show_powered, $tpl): string {
        $pow_sz = ($tpl === 'corporate_a4') ? 'full' : 'half';
        ob_start(); ?>
        <div class="inv-body-outer">
            <?php if ($tpl !== 'dual_a4_2up') { echo dt_watermark_html($logo_src ?: null, (string) $institute_name, 0.045); } ?>
            <div class="inv-body-inner">
                <div class="invoice-head">
                    <div class="d-flex align-items-center gap-3">
                        <?php if ($logo_src !== ''): ?><img src="<?php echo ipv($logo_src); ?>" alt="Logo" style="height:<?php echo $tpl === 'dual_a4_2up' ? '40px' : '52px'; ?>; width:auto;object-fit:contain;"><?php endif; ?>
                        <div>
                            <h2 style="<?php echo $tpl === 'dual_a4_2up' ? 'font-size:17px;' : ''; ?>"><?php echo ipv($institute_name); ?></h2>
                            <div class="text-muted" style="font-size:12px;">Canteen Sales Invoice / ক্যানটিন বিক্রয় রশিদ <?php echo $copy_lbl ? ' — <strong>' . ipv($copy_lbl) . '</strong>' : ''; ?></div>
                        </div>
                    </div>
                    <div class="badge-invoice">
                        <div class="inv-no">#<?php echo ipv($sale['invoice_no']); ?></div>
                        <div class="text-muted" style="font-size:12px;">Date: <?php echo ipv(date('d M Y, h:i A', strtotime($sale['created_at']))); ?></div>
                    </div>
                </div>

                <div class="buyer-box">
                    <strong>Buyer:</strong> <?php echo ipv($sale['customer_name']); ?>
                    <span class="badge <?php echo $sale['buyer_type'] === 'walkin' ? 'bg-secondary' : ($sale['buyer_type'] === 'student' ? 'bg-info' : 'bg-primary'); ?> ms-2"><?php echo $buyer_badge; ?></span>
                    <?php if ($sale['buyer_type'] === 'student' && $extra_info): ?>
                        <div class="small text-muted mt-1">
                            ID: <?php echo ipv($sale['student_code']); ?> &middot; Roll: <?php echo ipv($extra_info['roll_no']); ?>
                            <?php if ($extra_info['class_name']): ?>&middot; Class: <?php echo ipv($extra_info['class_name']); ?><?php endif; ?>
                            <?php if ($extra_info['section_name']): ?> (<?php echo ipv($extra_info['section_name']); ?>)<?php endif; ?>
                        </div>
                    <?php elseif ($sale['buyer_type'] === 'employee'): ?>
                        <div class="small text-muted mt-1">ID: <?php echo ipv($sale['employee_code']); ?></div>
                    <?php endif; ?>
                </div>

                <table class="table table-bordered items-table mb-2">
                    <thead><tr><th>#</th><th>Item</th><th class="text-center">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        <?php $sl = 1; foreach ($lines as $ln): ?>
                            <tr>
                                <td><?php echo $sl++; ?></td>
                                <td><?php echo ipv($ln['item_name'] ?? 'Item'); ?></td>
                                <td class="text-center"><?php echo (int) $ln['qty']; ?></td>
                                <td class="text-end">৳<?php echo number_format((float) $ln['rate'], 2); ?></td>
                                <td class="text-end">৳<?php echo number_format((float) $ln['amount'], 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div class="d-flex justify-content-between align-items-end gap-3 mt-2">
                    <div><?php echo dt_qr_img($qr_payload, $tpl === 'dual_a4_2up' ? 52 : 64); ?></div>
                    <div class="totals-box m-0" style="min-width:240px;">
                        <div class="row-line"><span>Subtotal</span><span>৳<?php echo number_format($subtotal, 2); ?></span></div>
                        <div class="row-line"><span>Discount</span><span>৳<?php echo number_format((float) $sale['discount_amount'], 2); ?></span></div>
                        <div class="row-line grand"><span>Grand Total</span><span>৳<?php echo number_format((float) $sale['total_amount'], 2); ?></span></div>
                        <div class="row-line"><span>Paid</span><span>৳<?php echo number_format((float) $sale['paid_amount'], 2); ?></span></div>
                        <div class="row-line due"><span>Due</span><span>৳<?php echo number_format((float) $sale['due_amount'], 2); ?></span></div>
                    </div>
                </div>
                <div class="inv-bottom-dock">
                    <p class="footer-note mb-0">এই রশিদটি কম্পিউটার-জেনারেটেড। ধন্যবাদ!</p>
                    <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'logo_prefix' => '../', 'size' => $pow_sz, 'border_top' => true]); ?>
                </div>
            </div>
        </div>
        <?php return (string) ob_get_clean();
    };
    ?>

    <div class="invoice-box <?php echo $color_mode === 'grayscale' ? 'dt-grayscale' : ''; ?>">
        <?php if ($tpl === 'thermal_80mm'): ?>
            <div class="pos-80">
                <div class="text-center">
                    <?php if ($logo_src !== ''): ?><img src="<?php echo ipv($logo_src); ?>" style="max-height:36px;" alt=""><br><?php endif; ?>
                    <strong style="font-size:13px;"><?php echo ipv($institute_name); ?></strong><br>
                    <span>Canteen POS Receipt</span><br>
                    <strong>#<?php echo ipv($sale['invoice_no']); ?></strong>
                </div>
                <div class="pos-dash"></div>
                <div>Date: <?php echo ipv(date('d/m/y h:i A', strtotime($sale['created_at']))); ?></div>
                <div>Buyer: <?php echo ipv($sale['customer_name']); ?> (<?php echo $buyer_badge; ?>)</div>
                <div class="pos-dash"></div>
                <table style="width:100%;font-size:11px;border-collapse:collapse;">
                    <tr><th style="text-align:left;">Item</th><th style="text-align:center;">Q</th><th style="text-align:right;">Amt</th></tr>
                    <?php foreach ($lines as $ln): ?>
                        <tr><td><?php echo ipv($ln['item_name'] ?? 'Item'); ?></td><td style="text-align:center;"><?php echo (int) $ln['qty']; ?></td><td style="text-align:right;"><?php echo number_format((float) $ln['amount'], 2); ?></td></tr>
                    <?php endforeach; ?>
                </table>
                <div class="pos-dash"></div>
                <div class="d-flex justify-content-between"><span>Subtotal:</span><span><?php echo number_format($subtotal, 2); ?></span></div>
                <div class="d-flex justify-content-between"><span>Discount:</span><span><?php echo number_format((float) $sale['discount_amount'], 2); ?></span></div>
                <div class="d-flex justify-content-between fw-bold"><span>TOTAL:</span><span><?php echo number_format((float) $sale['total_amount'], 2); ?> TK</span></div>
                <div class="d-flex justify-content-between"><span>Paid / Due:</span><span><?php echo number_format((float) $sale['paid_amount'], 2); ?> / <?php echo number_format((float) $sale['due_amount'], 2); ?></span></div>
                <div class="text-center mt-2"><?php echo dt_qr_img($qr_payload, 56); ?></div>
                <div class="text-center mt-1" style="font-size:10px;">Thank you!</div>
                <?php echo erp_render_powered_by_block(['surface' => 'money_receipt', 'school_pref' => $show_powered, 'logo_prefix' => '../', 'size' => 'pos', 'border_top' => true]); ?>
            </div>
        <?php elseif ($tpl === 'dual_a4_2up'): ?>
            <div class="dual-copy"><?php echo $render_inv_body('Customer Copy'); ?></div>
            <?php echo dt_counterfoil_cut_line_svg('CUT HERE / কাটিং লাইন'); ?>
            <div class="dual-copy"><?php echo $render_inv_body('Office / Canteen Copy'); ?></div>
        <?php else: ?>
            <?php echo $render_inv_body(); ?>
        <?php endif; ?>
    </div>
    <?php echo dt_qr_script(); ?>
    <?php if (($_GET['autoprint'] ?? '') === '1'): ?>
    <script>
        window.addEventListener('load', function () {
            setTimeout(function () { window.print(); }, 350);
        });
    </script>
    <?php endif; ?>
</body>
</html>
