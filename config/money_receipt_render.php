<?php
/**
 * config/money_receipt_render.php
 * -----------------------------------------------------------
 * Money Receipt-এর কপি রেন্ডার করার শেয়ার্ড হেল্পার (CSS + HTML) —
 * admin/print_money_receipt.php এবং public money_receipt.php / mr.php
 * সব জায়গাতেই এই একই ৪-টেম্পলেট ইঞ্জিন ব্যবহার হয়।
 */

require_once __DIR__ . '/branding_policy.php';

if (!function_exists('mr_e')) {
    function mr_e($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('mr_money')) {
    function mr_money($n): string { return number_format((float) $n, 2); }
}

// সংখ্যাকে ইংরেজি শব্দে রূপান্তর (Taka amount, ছোট/মাঝারি রেঞ্জের জন্য যথেষ্ট)
if (!function_exists('mr_number_to_words')) {
    function mr_number_to_words(int $num): string
    {
        if ($num === 0) return 'zero';
        $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten',
            'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

        $words = function (int $n) use (&$words, $ones, $tens): string {
            if ($n < 20) return $ones[$n];
            if ($n < 100) return trim($tens[intdiv($n, 10)] . ' ' . $ones[$n % 10]);
            if ($n < 1000) return trim($ones[intdiv($n, 100)] . ' hundred ' . $words($n % 100));
            if ($n < 100000) return trim($words(intdiv($n, 1000)) . ' thousand ' . $words($n % 1000));
            if ($n < 10000000) return trim($words(intdiv($n, 100000)) . ' lakh ' . $words($n % 100000));
            return trim($words(intdiv($n, 10000000)) . ' crore ' . $words($n % 10000000));
        };
        return $words($num);
    }
}

if (!function_exists('mr_valid_templates')) {
    function mr_valid_templates(): array
    {
        return [
            'classic_stamp' => [
                'label' => 'Classic Stamp (Default)',
                'badge' => 'A4 Portrait / Half Slip',
                'desc'  => 'ঐতিহ্যবাহী PAID/DUE স্ট্যাম্প ও ওয়াটারমার্ক রিসিট',
            ],
            'student_photo_ledger' => [
                'label' => 'Student Photo Ledger',
                'badge' => 'A4 Portrait Photo Ledger',
                'desc'  => 'শিক্ষার্থীর ছবি, বিস্তারিত লেজার ও Payment History টেবিলসহ',
            ],
            'modern_corporate' => [
                'label' => 'Modern Corporate',
                'badge' => 'A4 Portrait Executive',
                'desc'  => 'নেভি/টিল বর্ডার্ড এক্সিকিউটিভ কার্ড, QR ও স্ট্রাকচার্ড টোটাল',
            ],
            'thermal_pos_80mm' => [
                'label' => 'Thermal POS (80mm / 58mm)',
                'badge' => '80mm POS Roll',
                'desc'  => 'POS থার্মাল রোল প্রিন্টার উপযোগী কমপ্যাক্ট রিসিট',
            ],
            'bank_challan_3part' => [
                'label' => 'Bank Challan (3-Part Landscape)',
                'badge' => 'A4 Landscape 3-Copy',
                'desc'  => 'Student/Office/Bank 3-কপি পাশাপাশি ব্যাংক জমা স্লিপ (নোট ডিনোমিনেশন বক্সসহ)',
            ],
            'international_invoice' => [
                'label' => 'International Fee Invoice',
                'badge' => 'A4 Portrait Corporate Invoice',
                'desc'  => 'আন্তর্জাতিক ইংলিশ-মিডিয়াম/IB/Cambridge স্কুলের Bill-To ইনভয়েস ও পেমেন্ট স্লিপ',
            ],
        ];
    }
}

if (!function_exists('mr_ensure_settings_schema')) {
    function mr_ensure_settings_schema(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'mr_settings_schema')) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS finance_money_receipt_settings (
                id INT PRIMARY KEY DEFAULT 1,
                copy_type VARCHAR(20) NOT NULL DEFAULT 'student',
                paper_size VARCHAR(20) NOT NULL DEFAULT 'a4_portrait',
                receipt_template VARCHAR(30) NOT NULL DEFAULT 'classic_stamp',
                show_due TINYINT(1) NOT NULL DEFAULT 1,
                show_waiver TINYINT(1) NOT NULL DEFAULT 1,
                show_waiver_student TINYINT(1) NOT NULL DEFAULT 1,
                allow_instant_waiver TINYINT(1) NOT NULL DEFAULT 0,
                show_logo TINYINT(1) NOT NULL DEFAULT 1,
                show_signature TINYINT(1) NOT NULL DEFAULT 1,
                show_powered_by TINYINT(1) NOT NULL DEFAULT 1,
                footer_note VARCHAR(255) NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        if ((int) $pdo->query("SELECT COUNT(*) FROM finance_money_receipt_settings")->fetchColumn() === 0) {
            $pdo->exec("INSERT INTO finance_money_receipt_settings (id) VALUES (1)");
        }
        $cols = $pdo->query("SHOW COLUMNS FROM finance_money_receipt_settings")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('show_waiver', $cols, true)) {
            $pdo->exec("ALTER TABLE finance_money_receipt_settings ADD COLUMN show_waiver TINYINT(1) NOT NULL DEFAULT 1 AFTER show_due");
        }
        if (!in_array('show_waiver_student', $cols, true)) {
            $pdo->exec("ALTER TABLE finance_money_receipt_settings ADD COLUMN show_waiver_student TINYINT(1) NOT NULL DEFAULT 1 AFTER show_waiver");
        }
        if (!in_array('allow_instant_waiver', $cols, true)) {
            $pdo->exec("ALTER TABLE finance_money_receipt_settings ADD COLUMN allow_instant_waiver TINYINT(1) NOT NULL DEFAULT 0 AFTER show_waiver_student");
        }
        if (!in_array('receipt_template', $cols, true)) {
            $pdo->exec("ALTER TABLE finance_money_receipt_settings ADD COLUMN receipt_template VARCHAR(30) NOT NULL DEFAULT 'classic_stamp' AFTER paper_size");
        }
        if (!in_array('show_powered_by', $cols, true)) {
            $pdo->exec("ALTER TABLE finance_money_receipt_settings ADD COLUMN show_powered_by TINYINT(1) NOT NULL DEFAULT 1 AFTER show_signature");
        }
        if (!in_array('color_mode', $cols, true)) {
            $pdo->exec("ALTER TABLE finance_money_receipt_settings ADD COLUMN color_mode VARCHAR(10) NOT NULL DEFAULT 'color' AFTER paper_size");
        }
    }
}

if (!function_exists('mr_resolve_template')) {
    function mr_resolve_template(array $ctx = []): string
    {
        $tpl = trim((string) ($ctx['receipt_template'] ?? ($GLOBALS['mr_settings']['receipt_template'] ?? '')));
        if ($tpl === '' && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            try {
                mr_ensure_settings_schema($GLOBALS['pdo']);
                $tpl = (string) ($GLOBALS['pdo']->query("SELECT receipt_template FROM finance_money_receipt_settings WHERE id = 1")->fetchColumn() ?: '');
            } catch (Throwable $e) {
                $tpl = '';
            }
        }
        $valid = mr_valid_templates();
        return isset($valid[$tpl]) ? $tpl : 'classic_stamp';
    }
}

if (!function_exists('mr_show_powered_by')) {
    function mr_show_powered_by(array $ctx = []): bool
    {
        $school_pref = true;
        if (array_key_exists('show_powered_by', $ctx)) {
            $school_pref = !empty($ctx['show_powered_by']);
        } elseif (is_array($GLOBALS['mr_settings'] ?? null) && array_key_exists('show_powered_by', $GLOBALS['mr_settings'])) {
            $school_pref = !empty($GLOBALS['mr_settings']['show_powered_by']);
        }
        return erp_branding_resolve_show('money_receipt', $school_pref);
    }
}

if (!function_exists('mr_powered_footer_html')) {
    function mr_powered_footer_html(string $logo_prefix, bool $show_powered, $size_mode = 'half'): string
    {
        if ($size_mode === true) {
            $sz = 'pos';
        } elseif ($size_mode === false) {
            $sz = 'half';
        } else {
            $sz = in_array((string) $size_mode, ['full', 'half', 'split', 'pos'], true) ? (string) $size_mode : 'half';
        }
        return erp_render_powered_by_block([
            'surface'     => 'money_receipt',
            'school_pref' => $show_powered,
            'logo_prefix' => $logo_prefix,
            'size'        => $sz,
            'border_top'  => true,
        ]);
    }
}

if (!function_exists('mr_enrich_student_meta')) {
    /**
     * money_receipt.php (পাবলিক ভিউ) থেকে আসা $first-এ photo_path/medium/group/section না থাকলে
     * নিরাপদে DB থেকে লোড করে দেয়, যাতে Student Photo Ledger টেম্পলেট সব জায়গায় পূর্ণ তথ্য দেখায়।
     */
    function mr_enrich_student_meta(array $first): array
    {
        $needs_fetch = !array_key_exists('photo_path', $first)
            || !array_key_exists('section_name', $first)
            || !array_key_exists('group_name', $first)
            || !array_key_exists('medium_name', $first);

        if ($needs_fetch && !empty($first['student_id']) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO) {
            try {
                $st = $GLOBALS['pdo']->prepare(
                    "SELECT s.photo_path, sec.section_name, grp.group_name, m.medium_name, sh.shift_name, c.class_name
                     FROM students s
                     LEFT JOIN academic_sections sec ON sec.id = s.section_id
                     LEFT JOIN academic_groups grp ON grp.id = s.group_id
                     LEFT JOIN academic_classes c ON c.id = s.class_id
                     LEFT JOIN academic_shifts sh ON sh.id = s.shift_id
                     LEFT JOIN academic_mediums m ON m.id = COALESCE(c.medium_id, sh.medium_id)
                     WHERE s.id = ? LIMIT 1"
                );
                $st->execute([(int) $first['student_id']]);
                $meta = $st->fetch(PDO::FETCH_ASSOC);
                if (is_array($meta)) {
                    foreach ($meta as $k => $v) {
                        if (!isset($first[$k]) || $first[$k] === '' || $first[$k] === null) {
                            $first[$k] = $v;
                        }
                    }
                }
            } catch (Throwable $e) {
                // ignore missing columns on legacy installs
            }
        }
        return $first;
    }
}

if (!function_exists('mr_build_payment_txns')) {
    /** Payment Details টেবিলের জন্য ইনভয়েস/রিসিট ভিত্তিক ট্রানজেকশন তালিকা তৈরি করে। */
    function mr_build_payment_txns(array $rows, string $folio_no): array
    {
        $txns = [];
        foreach ($rows as $r) {
            $inv = trim((string) ($r['receipt_no'] ?? '')) ?: $folio_no;
            $dt  = (string) ($r['collected_at'] ?? '');
            $mth = trim((string) ($r['payment_method'] ?? 'Cash')) ?: 'Cash';
            $sts = trim((string) ($r['status'] ?? 'Paid')) ?: 'Paid';
            $key = $inv . '|' . $mth . '|' . $sts . '|' . substr($dt, 0, 16);
            if (!isset($txns[$key])) {
                $txns[$key] = [
                    'invoice_no' => $inv,
                    'date'       => $dt,
                    'method'     => $mth,
                    'status'     => $sts,
                    'amount'     => 0.0,
                ];
            }
            $txns[$key]['amount'] += (float) ($r['amount'] ?? 0);
        }
        return array_values($txns);
    }
}

if (!function_exists('mr_student_photo_src')) {
    function mr_student_photo_src(?string $photo_path, string $logo_prefix = '../'): string
    {
        $p = str_replace('\\', '/', ltrim(trim((string) ($photo_path ?? '')), '/'));
        if ($p !== '' && strpos($p, '..') === false) {
            if (preg_match('#^https?://#i', $p) || strpos($p, 'data:') === 0) {
                return $p;
            }
            return $logo_prefix . $p;
        }
        return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode(
            '<svg xmlns="http://www.w3.org/2000/svg" width="84" height="96" viewBox="0 0 84 96">'
            . '<rect width="84" height="96" fill="#f1f5f9"/>'
            . '<circle cx="42" cy="34" r="16" fill="#cbd5e1"/>'
            . '<path d="M16 86c0-15 11.6-24 26-24s26 9 26 24" fill="#cbd5e1"/>'
            . '</svg>'
        );
    }
}

/**
 * একটা কপির HTML রেন্ডার করার হেল্পার — সিলেক্ট করা receipt_template অনুযায়ী
 * classic_stamp | student_photo_ledger | modern_corporate | thermal_pos_80mm রেন্ডার করে।
 */
if (!function_exists('mr_render_copy')) {
    function mr_render_copy(array $ctx, string $copy_label, string $qr_id, string $logo_prefix = '../'): string
    {
        extract($ctx);
        $tpl = mr_resolve_template($ctx);
        $show_powered = mr_show_powered_by($ctx);
        $paper_ctx = (string) ($ctx['paper_size'] ?? ($GLOBALS['mr_settings']['paper_size'] ?? 'a4_portrait'));
        $copy_cnt  = (int) ($ctx['copy_count'] ?? 0);
        if ($copy_cnt <= 0) {
            $ct = (string) ($GLOBALS['mr_settings']['copy_type'] ?? 'student');
            $copy_cnt = $ct === 'office_bank_student' ? 3 : ($ct === 'office_student' ? 2 : 1);
        }
        if ($tpl === 'thermal_pos_80mm') {
            $pow_size = 'pos';
        } elseif ($tpl === 'bank_challan_3part' || ($tpl !== 'student_photo_ledger' && $paper_ctx !== 'a5' && $copy_cnt >= 2)) {
            $pow_size = 'split';
        } else {
            $pow_size = 'half';
        }
        $mr_show_wv = $mr_waiver_on && ($copy_label === 'Student Copy' ? $mr_wv_student : $mr_wv_office);
        $GLOBALS['mr_qr_ids'][] = ['id' => $qr_id, 'text' => $folio_no . ' | ' . ($first['receipt_no'] ?? '')];
        $pay_ts = strtotime((string) ($first['collected_at'] ?? 'now')) ?: time();
        $pay_date_str = date('d F Y', $pay_ts);
        $pay_month_year = date('F Y', $pay_ts);

        if ($tpl === 'student_photo_ledger') {
            $first = mr_enrich_student_meta($first);
            $txns = mr_build_payment_txns($rows, $folio_no);
            $due_val = $period_due_total !== null ? (float) $period_due_total : 0.0;
            $payable_amount = $mr_show_wv ? (float) $total_fee : ((float) $total_amount + $due_val);
            $photo_src = mr_student_photo_src($first['photo_path'] ?? '', $logo_prefix);
            ob_start();
            ?>
            <div class="mr-copy mr-tpl-student_photo_ledger">
                <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                    <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-watermark">
                <?php endif; ?>
                <div class="mr-copy-body">
                    <div class="mr-spl-header">
                        <div class="mr-spl-crest">
                            <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                                <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" alt="Crest">
                            <?php endif; ?>
                        </div>
                        <div class="mr-spl-inst">
                            <h4><?php echo mr_e($inst['institute_name'] ?? 'School Name'); ?></h4>
                            <?php if ($addr_line): ?><div class="mr-inst-line"><?php echo mr_e($addr_line); ?></div><?php endif; ?>
                            <?php if (!empty($inst['phone_number']) || !empty($inst['website'])): ?>
                                <div class="mr-inst-line">
                                    <?php if (!empty($inst['phone_number'])): ?>Phone: <?php echo mr_e($inst['phone_number']); ?><?php endif; ?>
                                    <?php if (!empty($inst['phone_number']) && !empty($inst['website'])): ?> &bull; <?php endif; ?>
                                    <?php if (!empty($inst['website'])): ?><span class="mr-web"><?php echo mr_e($inst['website']); ?></span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <div class="mr-spl-pill-wrap">
                                <span class="mr-spl-green-pill">Fee Receipt - (<?php echo mr_e($pay_month_year); ?>)</span>
                                <span class="mr-pill-out ms-2"><?php echo mr_e($copy_label); ?></span>
                            </div>
                        </div>
                        <div class="mr-head-qr" id="<?php echo mr_e($qr_id); ?>"></div>
                    </div>

                    <div class="mr-spl-student-strip">
                        <div class="mr-spl-stu-left">
                            <div class="mr-spl-sec-title">Student Details</div>
                            <table class="mr-spl-meta-table">
                                <tr>
                                    <th>Name</th>
                                    <td colspan="3" class="fw-bold"><?php echo mr_e($first['student_name'] ?? '—'); ?></td>
                                </tr>
                                <tr>
                                    <th>Class</th>
                                    <td><?php echo mr_e($first['class_name'] ?? '—'); ?></td>
                                    <th>Shift</th>
                                    <td><?php echo mr_e($first['shift_name'] ?? '—'); ?></td>
                                </tr>
                                <tr>
                                    <th>Group</th>
                                    <td><?php echo mr_e(($first['group_name'] ?? '') !== '' ? $first['group_name'] : '—'); ?></td>
                                    <th>Medium</th>
                                    <td><?php echo mr_e(($first['medium_name'] ?? '') !== '' ? $first['medium_name'] : '—'); ?></td>
                                </tr>
                                <tr>
                                    <th>Section</th>
                                    <td><?php echo mr_e(($first['section_name'] ?? '') !== '' ? $first['section_name'] : '—'); ?></td>
                                    <th>Roll No</th>
                                    <td class="fw-bold"><?php echo mr_e($first['roll_no'] ?? '—'); ?></td>
                                </tr>
                                <tr>
                                    <th>Session</th>
                                    <td><?php echo mr_e($first['session_name'] ?? '—'); ?></td>
                                    <th>Paid For</th>
                                    <td><?php echo mr_e($paid_for_label ?: '—'); ?></td>
                                </tr>
                            </table>
                        </div>
                        <div class="mr-spl-stu-right">
                            <img src="<?php echo mr_e($photo_src); ?>" alt="Student Photo" class="mr-spl-photo">
                            <div class="mr-spl-stu-id">ID: <?php echo mr_e($first['student_code'] ?? '—'); ?></div>
                        </div>
                    </div>

                    <div class="mr-spl-sec-title">Payment Details</div>
                    <table class="mr-items mr-spl-table mb-2">
                        <thead>
                            <tr>
                                <th style="width:36px;">SL</th>
                                <th>Invoice No</th>
                                <th>Date</th>
                                <th>Method</th>
                                <th>Status</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $tsl = 1; foreach ($txns as $tx): ?>
                                <tr>
                                    <td><?php echo $tsl++; ?></td>
                                    <td class="fw-semibold"><?php echo mr_e($tx['invoice_no']); ?></td>
                                    <td><?php echo mr_e($tx['date'] !== '' ? date('d M Y', strtotime($tx['date'])) : $pay_date_str); ?></td>
                                    <td><?php echo mr_e($tx['method']); ?></td>
                                    <td><span class="mr-spl-status-badge"><?php echo mr_e($tx['status']); ?></span></td>
                                    <td class="text-end fw-semibold"><?php echo mr_money($tx['amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="mr-spl-sec-title">Fee Head List</div>
                    <table class="mr-items mr-spl-table">
                        <thead>
                            <tr>
                                <th style="width:36px;">SL</th>
                                <th>Fee Name</th>
                                <th>Status</th>
                                <?php if ($mr_show_wv): ?>
                                    <th class="text-end">Fee</th>
                                    <th class="text-end">Waiver</th>
                                <?php endif; ?>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $hsl = 1; foreach ($rows as $r): $rf = $mr_row_fin[(int) $r['id']] ?? null; ?>
                                <tr>
                                    <td><?php echo $hsl++; ?></td>
                                    <td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td>
                                    <td><span class="mr-spl-status-badge"><?php echo mr_e($r['status'] ?? 'Paid'); ?></span></td>
                                    <?php if ($mr_show_wv): ?>
                                        <td class="text-end"><?php echo mr_money($rf ? $rf['base'] : $r['amount']); ?></td>
                                        <td class="text-end"><?php echo mr_money($rf ? $rf['waived'] : 0); ?></td>
                                    <?php endif; ?>
                                    <td class="text-end fw-semibold"><?php echo mr_money($r['amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="mr-spl-summary-wrap">
                        <div class="mr-spl-words">
                            <div><b>In Words :</b> <?php echo mr_e(ucfirst(mr_number_to_words((int) round($total_amount))) . ' Tk. Only'); ?></div>
                            <div class="text-muted small mt-1">Folio No: <strong><?php echo mr_e($folio_no); ?></strong> &bull; Payment Date: <strong><?php echo mr_e($pay_date_str); ?></strong></div>
                            <?php if (!empty($footer_note)): ?>
                                <p class="mr-footer-note mt-1 mb-0"><?php echo mr_e($footer_note); ?></p>
                            <?php endif; ?>
                        </div>
                        <table class="mr-spl-totals">
                            <tr>
                                <th>Payable Amount</th>
                                <td class="text-end"><?php echo mr_money($payable_amount); ?></td>
                            </tr>
                            <?php if ($mr_show_wv): ?>
                                <tr>
                                    <th>Waiver</th>
                                    <td class="text-end">- <?php echo mr_money($total_waiver); ?></td>
                                </tr>
                            <?php endif; ?>
                            <tr class="mr-spl-paid-row">
                                <th>Paid</th>
                                <td class="text-end"><?php echo mr_money($total_amount); ?></td>
                            </tr>
                            <?php if ($period_due_total !== null): ?>
                                <tr class="<?php echo $due_val > 0.005 ? 'mr-spl-due-row' : ''; ?>">
                                    <th>Due</th>
                                    <td class="text-end"><?php echo mr_money($due_val); ?></td>
                                </tr>
                            <?php endif; ?>
                        </table>
                    </div>

                    <div class="mr-bottom-dock">
                        <?php if ($show_signature): ?>
                            <div class="mr-sign-row">
                                <div class="mr-sign"><div class="mr-sign-line"></div>Account's Signature</div>
                                <div class="mr-sign"><div class="mr-sign-line" style="border-top:none;font-weight:600;color:#475569;"><?php echo mr_e($pay_date_str); ?></div>Payment Date</div>
                                <div class="mr-sign"><div class="mr-sign-line"></div>Principal's Signature</div>
                            </div>
                        <?php endif; ?>
                        <?php echo mr_powered_footer_html($logo_prefix, $show_powered, $pow_size); ?>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        if ($tpl === 'modern_corporate') {
            $due_val = $period_due_total !== null ? (float) $period_due_total : 0.0;
            ob_start();
            ?>
            <div class="mr-copy mr-tpl-modern_corporate">
                <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                    <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-watermark">
                <?php endif; ?>
                <div class="mr-copy-body mr-mc-card">
                    <div class="mr-mc-top">
                        <div class="mr-mc-brand">
                            <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                                <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-mc-logo" alt="Logo">
                            <?php endif; ?>
                            <div>
                                <h4><?php echo mr_e($inst['institute_name'] ?? 'School Name'); ?></h4>
                                <?php if ($addr_line): ?><div class="mr-mc-sub"><?php echo mr_e($addr_line); ?></div><?php endif; ?>
                                <?php if (!empty($inst['phone_number'])): ?><div class="mr-mc-sub">Phone: <?php echo mr_e($inst['phone_number']); ?></div><?php endif; ?>
                                <?php if (!empty($inst['website'])): ?><div class="mr-mc-sub" style="color:#5eead4;"><?php echo mr_e($inst['website']); ?></div><?php endif; ?>
                            </div>
                        </div>
                        <div class="mr-mc-qr-box">
                            <div class="mr-head-qr" id="<?php echo mr_e($qr_id); ?>"></div>
                        </div>
                    </div>

                    <div class="mr-mc-banner">
                        <span class="mr-mc-title">Official Money Receipt</span>
                        <span class="mr-mc-copy-pill"><?php echo mr_e($copy_label); ?></span>
                    </div>

                    <div class="mr-mc-info">
                        <div><span class="mr-lbl">Student Name</span><span class="mr-val"><?php echo mr_e($first['student_name'] ?? '—'); ?></span></div>
                        <div><span class="mr-lbl">Student ID / Roll</span><span class="mr-val"><?php echo mr_e(($first['student_code'] ?? '—') . ' / ' . ($first['roll_no'] ?? '—')); ?></span></div>
                        <div><span class="mr-lbl">Session / Class</span><span class="mr-val"><?php echo mr_e(($first['session_name'] ?? '—') . ' · ' . ($class_label ?: '—')); ?></span></div>
                        <div><span class="mr-lbl">Folio No / Date</span><span class="mr-val"><?php echo mr_e($folio_no . ' · ' . date('d M Y', $pay_ts)); ?></span></div>
                        <div style="grid-column:1 / -1;"><span class="mr-lbl">Paid For / Method</span><span class="mr-val"><?php echo mr_e(($paid_for_label ?: '—') . ' (' . ($first['payment_method'] ?? 'Cash') . ')'); ?></span></div>
                    </div>

                    <table class="mr-items mr-mc-table">
                        <?php if ($mr_show_wv): ?>
                        <thead><tr><th>Fees Description</th><th class="text-end">Fee</th><th class="text-end">Waiver</th><th class="text-end">Paid</th></tr></thead>
                        <tbody>
                            <?php foreach ($rows as $r): $rf = $mr_row_fin[(int) $r['id']] ?? null; ?>
                                <tr>
                                    <td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td>
                                    <td class="text-end"><?php echo mr_money($rf ? $rf['base'] : $r['amount']); ?></td>
                                    <td class="text-end"><?php echo mr_money($rf ? $rf['waived'] : 0); ?></td>
                                    <td class="text-end fw-bold"><?php echo mr_money($r['amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php else: ?>
                        <thead><tr><th>Fees Description</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td>
                                    <td class="text-end fw-bold"><?php echo mr_money($r['amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <?php endif; ?>
                    </table>

                    <div class="mr-mc-totals">
                        <div class="mr-mc-words">
                            <div><b>In Words:</b> <?php echo mr_e(ucfirst(mr_number_to_words((int) round($total_amount))) . ' Tk. Only'); ?></div>
                            <?php if (!empty($footer_note)): ?><p class="mr-footer-note mt-1 mb-0"><?php echo mr_e($footer_note); ?></p><?php endif; ?>
                        </div>
                        <div class="mr-mc-sum-box">
                            <?php if ($mr_show_wv): ?>
                                <div><span>Total Fee:</span><b><?php echo mr_money($total_fee); ?></b></div>
                                <div><span>Waiver:</span><b>- <?php echo mr_money($total_waiver); ?></b></div>
                            <?php endif; ?>
                            <div class="mr-mc-sum-paid"><span>Total Paid:</span><b><?php echo mr_money($total_amount); ?></b></div>
                            <?php if ($period_due_total !== null): ?>
                                <div class="<?php echo $due_val > 0.005 ? 'text-danger' : 'text-success'; ?>"><span>Dues:</span><b><?php echo mr_money($due_val); ?></b></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mr-bottom-dock">
                        <?php if ($show_signature): ?>
                            <div class="mr-sign-row">
                                <div class="mr-sign"><div class="mr-sign-line"></div>Received By</div>
                                <div class="mr-sign"><div class="mr-sign-line"></div>Accounts Officer</div>
                            </div>
                        <?php endif; ?>
                        <?php echo mr_powered_footer_html($logo_prefix, $show_powered, $pow_size); ?>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        if ($tpl === 'thermal_pos_80mm') {
            ob_start();
            ?>
            <div class="mr-copy mr-tpl-thermal_pos_80mm">
                <div class="mr-copy-body mr-pos-wrap">
                    <div class="mr-pos-head">
                        <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                            <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-pos-logo" alt="Logo">
                        <?php endif; ?>
                        <div class="mr-pos-inst"><?php echo mr_e($inst['institute_name'] ?? 'School Name'); ?></div>
                        <?php if ($addr_line): ?><div class="mr-pos-sub"><?php echo mr_e($addr_line); ?></div><?php endif; ?>
                        <?php if (!empty($inst['phone_number'])): ?><div class="mr-pos-sub">Tel: <?php echo mr_e($inst['phone_number']); ?></div><?php endif; ?>
                        <div class="mr-pos-title">MONEY RECEIPT (<?php echo mr_e(strtoupper($copy_label)); ?>)</div>
                    </div>

                    <div class="mr-pos-dash"></div>
                    <div class="mr-pos-kv"><span>Folio:</span><strong><?php echo mr_e($folio_no); ?></strong></div>
                    <div class="mr-pos-kv"><span>Date:</span><span><?php echo mr_e(date('d/m/Y h:i A', $pay_ts)); ?></span></div>
                    <div class="mr-pos-kv"><span>ID / Roll:</span><span><?php echo mr_e(($first['student_code'] ?? '—') . ' / ' . ($first['roll_no'] ?? '—')); ?></span></div>
                    <div class="mr-pos-kv"><span>Name:</span><strong><?php echo mr_e($first['student_name'] ?? '—'); ?></strong></div>
                    <div class="mr-pos-kv"><span>Class:</span><span><?php echo mr_e($class_label ?: '—'); ?></span></div>
                    <div class="mr-pos-kv"><span>Paid For:</span><span><?php echo mr_e($paid_for_label ?: '—'); ?></span></div>
                    <div class="mr-pos-kv"><span>Method:</span><span><?php echo mr_e($first['payment_method'] ?? 'Cash'); ?></span></div>

                    <div class="mr-pos-dash"></div>
                    <table class="mr-pos-items">
                        <thead><tr><th>Fee Head</th><th class="text-end">Paid</th></tr></thead>
                        <tbody>
                            <?php foreach ($rows as $r): $rf = $mr_row_fin[(int) $r['id']] ?? null; ?>
                                <tr>
                                    <td>
                                        <?php echo mr_e($r['ac_head'] ?: '—'); ?>
                                        <?php if ($mr_show_wv && $rf && $rf['waived'] > 0): ?>
                                            <div class="mr-pos-sub">(Fee <?php echo mr_money($rf['base']); ?>, Wv <?php echo mr_money($rf['waived']); ?>)</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end"><?php echo mr_money($r['amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="mr-pos-dash"></div>
                    <?php if ($mr_show_wv): ?>
                        <div class="mr-pos-kv"><span>Gross Fee:</span><span><?php echo mr_money($total_fee); ?></span></div>
                        <div class="mr-pos-kv"><span>Waiver:</span><span>- <?php echo mr_money($total_waiver); ?></span></div>
                    <?php endif; ?>
                    <div class="mr-pos-kv mr-pos-total"><span>TOTAL PAID:</span><strong><?php echo mr_money($total_amount); ?> TK</strong></div>
                    <?php if ($period_due_total !== null): ?>
                        <div class="mr-pos-kv"><span>REMAINING DUE:</span><strong><?php echo mr_money($period_due_total); ?> TK</strong></div>
                    <?php endif; ?>
                    <div class="mr-pos-words">In Words: <?php echo mr_e(ucfirst(mr_number_to_words((int) round($total_amount))) . ' Tk. Only'); ?></div>

                    <div class="mr-pos-qr-row">
                        <div class="mr-head-qr" id="<?php echo mr_e($qr_id); ?>"></div>
                    </div>
                    <?php if (!empty($footer_note)): ?>
                        <div class="mr-pos-sub text-center mt-1"><?php echo mr_e($footer_note); ?></div>
                    <?php endif; ?>
                    <?php if ($show_signature): ?>
                        <div class="mr-pos-sign">Collected By: <?php echo mr_e($first['collected_by'] ?? 'Accounts'); ?></div>
                    <?php endif; ?>
                    <?php echo mr_powered_footer_html($logo_prefix, $show_powered, 'pos'); ?>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        if ($tpl === 'bank_challan_3part') {
            $first = mr_enrich_student_meta($first);
            $due_val = $period_due_total !== null ? (float) $period_due_total : 0.0;
            ob_start();
            ?>
            <div class="mr-copy mr-tpl-bank_challan_3part">
                <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                    <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-watermark" alt="">
                <?php endif; ?>
                <div class="mr-copy-body mr-bc-card">
                    <div class="mr-bc-head">
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                                <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" style="height:36px;width:auto;object-fit:contain;" alt="">
                            <?php endif; ?>
                            <div class="flex-grow-1">
                                <div class="fw-bold" style="font-size:13px;color:#0f172a;"><?php echo mr_e($inst['institute_name'] ?? 'School Name'); ?></div>
                                <?php if ($addr_line): ?><div style="font-size:9px;color:#475569;"><?php echo mr_e($addr_line); ?></div><?php endif; ?>
                            </div>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-1 pt-1 border-top">
                            <span class="mr-bc-pill">BANK CHALLAN</span>
                            <span class="mr-bc-copy"><?php echo mr_e($copy_label); ?></span>
                        </div>
                    </div>

                    <div class="mr-bc-bank-box">
                        <div><strong>Bank / Branch:</strong> Institutional Collection Account</div>
                        <div><strong>Challan No:</strong> <?php echo mr_e($folio_no); ?> &bull; <strong>Date:</strong> <?php echo mr_e(date('d/m/Y', $pay_ts)); ?></div>
                    </div>

                    <table class="mr-info-grid" style="font-size:10px;margin-bottom:5px;">
                        <tr><td><span class="mr-lbl">Student Name</span><span class="mr-val" style="font-size:10.5px;"><?php echo mr_e($first['student_name'] ?? '—'); ?></span></td><td><span class="mr-lbl">Student ID / Roll</span><span class="mr-val" style="font-size:10.5px;"><?php echo mr_e(($first['student_code'] ?? '—') . ' / ' . ($first['roll_no'] ?? '—')); ?></span></td></tr>
                        <tr><td><span class="mr-lbl">Class / Section</span><span class="mr-val" style="font-size:10.5px;"><?php echo mr_e($class_label ?: '—'); ?></span></td><td><span class="mr-lbl">Session / Month</span><span class="mr-val" style="font-size:10.5px;"><?php echo mr_e($paid_for_label ?: ($first['session_name'] ?? '—')); ?></span></td></tr>
                    </table>

                    <table class="mr-items" style="font-size:10px;">
                        <thead><tr><th>Sl</th><th>Fee Head</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                            <?php $sl = 1; foreach ($rows as $r): ?>
                                <tr><td><?php echo $sl++; ?></td><td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td><td class="text-end"><?php echo mr_money($r['amount']); ?></td></tr>
                            <?php endforeach; ?>
                            <tr class="mr-total-row"><td colspan="2" class="text-end">Total Deposited (Tk)</td><td class="text-end"><?php echo mr_money($total_amount); ?></td></tr>
                        </tbody>
                    </table>

                    <div class="mr-bc-denom">
                        <div class="fw-bold" style="font-size:9.5px;color:#334155;">Cash / Cheque Denomination:</div>
                        <div style="font-size:9px;color:#64748b;">1000 x ___ | 500 x ___ | 200 x ___ | 100 x ___ | Others: ___</div>
                    </div>
                    <div class="mr-in-words" style="font-size:9.5px;"><b>In Words:</b> <?php echo mr_e(ucfirst(mr_number_to_words((int) round($total_amount))) . ' Tk. Only'); ?></div>
                    <?php if ($period_due_total !== null && $due_val > 0.005): ?>
                        <div class="mr-due-line" style="font-size:10px;"><span>Due Balance</span><span><?php echo mr_money($due_val); ?> Tk</span></div>
                    <?php endif; ?>

                    <div class="mr-bottom-dock">
                        <?php if ($show_signature): ?>
                            <div class="mr-sign-row">
                                <div class="mr-sign" style="font-size:9.5px;"><div class="mr-sign-line" style="width:85px;"></div>Depositor</div>
                                <div class="mr-sign" style="font-size:9.5px;"><div class="mr-sign-line" style="width:95px;"></div>Bank Officer / Seal</div>
                            </div>
                        <?php endif; ?>
                        <?php echo mr_powered_footer_html($logo_prefix, $show_powered, 'split'); ?>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        if ($tpl === 'international_invoice') {
            $first = mr_enrich_student_meta($first);
            $due_val = $period_due_total !== null ? (float) $period_due_total : 0.0;
            $inv_status = $due_val > 0.005 ? 'PARTIALLY PAID' : 'PAID IN FULL';
            ob_start();
            ?>
            <div class="mr-copy mr-tpl-international_invoice">
                <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                    <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-watermark" alt="">
                <?php endif; ?>
                <div class="mr-copy-body mr-intl-card">
                    <div class="mr-intl-band">
                        <div class="d-flex align-items-center gap-2">
                            <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                                <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" style="width:42px;height:42px;object-fit:contain;background:#fff;border-radius:5px;padding:2px;" alt="">
                            <?php endif; ?>
                            <div>
                                <div class="fw-bold" style="font-size:15px;color:#fff;"><?php echo mr_e($inst['institute_name'] ?? 'School Name'); ?></div>
                                <?php if ($addr_line): ?><div style="font-size:9.5px;color:#cbd5e1;"><?php echo mr_e($addr_line); ?></div><?php endif; ?>
                            </div>
                        </div>
                        <div class="text-end">
                            <div style="font-size:12px;font-weight:800;letter-spacing:1px;color:#fbbf24;">FEE INVOICE &amp; RECEIPT</div>
                            <div style="font-size:9.5px;color:#e2e8f0;">#<?php echo mr_e($folio_no); ?> &bull; <?php echo mr_e($copy_label); ?></div>
                        </div>
                    </div>

                    <div class="mr-intl-billto">
                        <div>
                            <div class="mr-lbl">Billed To Student</div>
                            <div class="fw-bold" style="font-size:12px;color:#0f172a;"><?php echo mr_e($first['student_name'] ?? '—'); ?></div>
                            <div style="font-size:10px;color:#475569;">ID: <?php echo mr_e($first['student_code'] ?? '—'); ?> &bull; Class: <?php echo mr_e($class_label ?: '—'); ?> &bull; Roll: <?php echo mr_e($first['roll_no'] ?? '—'); ?></div>
                        </div>
                        <div class="text-end">
                            <span class="mr-intl-status <?php echo $due_val > 0.005 ? 'due' : 'paid'; ?>"><?php echo $inv_status; ?></span>
                            <div style="font-size:10px;color:#475569;margin-top:3px;">Date: <?php echo mr_e($pay_date_str); ?> &bull; <?php echo mr_e($first['payment_method'] ?? 'Cash'); ?></div>
                        </div>
                    </div>

                    <table class="mr-items mr-intl-table">
                        <thead><tr><th style="width:32px;">#</th><th>Tuition / Fee Description</th><?php if ($mr_show_wv): ?><th class="text-end">Fee</th><th class="text-end">Waiver</th><?php endif; ?><th class="text-end">Amount (৳)</th></tr></thead>
                        <tbody>
                            <?php $sl = 1; foreach ($rows as $r): $rf = $mr_row_fin[(int) $r['id']] ?? null; ?>
                                <tr>
                                    <td><?php echo $sl++; ?></td>
                                    <td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td>
                                    <?php if ($mr_show_wv): ?>
                                        <td class="text-end"><?php echo mr_money($rf ? $rf['base'] : $r['amount']); ?></td>
                                        <td class="text-end"><?php echo mr_money($rf ? $rf['waived'] : 0); ?></td>
                                    <?php endif; ?>
                                    <td class="text-end fw-bold"><?php echo mr_money($r['amount']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <div class="mr-mc-totals">
                        <div class="mr-mc-words">
                            <div><b>Amount in Words:</b> <?php echo mr_e(ucfirst(mr_number_to_words((int) round($total_amount))) . ' Taka Only'); ?></div>
                            <div style="font-size:9.5px;color:#64748b;margin-top:2px;">Period: <?php echo mr_e($paid_for_label ?: '—'); ?></div>
                        </div>
                        <div class="mr-mc-sum-box">
                            <?php if ($mr_show_wv): ?>
                                <div><span>Total Fee</span><span><?php echo mr_money($total_fee); ?></span></div>
                                <div><span>Scholarship/Waiver</span><span>- <?php echo mr_money($total_waiver); ?></span></div>
                            <?php endif; ?>
                            <div class="mr-mc-sum-paid"><strong>Total Paid</strong><strong>৳<?php echo mr_money($total_amount); ?></strong></div>
                            <?php if ($period_due_total !== null): ?>
                                <div><span>Balance Due</span><strong style="color:<?php echo $due_val > 0.005 ? '#b91c1c' : '#15803d'; ?>;">৳<?php echo mr_money($due_val); ?></strong></div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="mr-bottom-dock">
                        <div class="d-flex justify-content-between align-items-end pt-2">
                            <div class="mr-head-qr" id="<?php echo mr_e($qr_id); ?>"></div>
                            <?php if ($show_signature): ?>
                                <div class="mr-sign-row flex-grow-1 ps-3">
                                    <div class="mr-sign"><div class="mr-sign-line"></div>Bursar / Accounts</div>
                                    <div class="mr-sign"><div class="mr-sign-line"></div>Principal / Head</div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <?php echo mr_powered_footer_html($logo_prefix, $show_powered, $pow_size); ?>
                    </div>
                </div>
            </div>
            <?php
            return ob_get_clean();
        }

        // ---- Default: classic_stamp (সম্পূর্ণ অপরিবর্তিত ডিফল্ট + পোলিসি অনুযায়ী Branding footer) ----
        ob_start();
        ?>
        <div class="mr-copy">
            <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>" class="mr-watermark">
            <?php endif; ?>

            <?php if ($period_due_total !== null): $mr_is_due = ((float) $period_due_total) > 0.005; ?>
                <div class="mr-stamp <?php echo $mr_is_due ? 'mr-stamp-due' : 'mr-stamp-paid'; ?>"><b><?php echo $mr_is_due ? 'DUE' : 'PAID'; ?></b><span><?php echo mr_e(date('d/m/Y', $pay_ts)); ?></span></div>
            <?php endif; ?>

            <div class="mr-copy-body">
                <div class="mr-head">
                    <div class="mr-head-logo">
                        <?php if ($show_logo && !empty($inst['logo_path'])): ?>
                            <img src="<?php echo mr_e($logo_prefix . $inst['logo_path']); ?>">
                        <?php endif; ?>
                    </div>
                    <div class="mr-head-text">
                        <h4><?php echo mr_e($inst['institute_name'] ?? 'School Name'); ?></h4>
                        <?php if ($addr_line): ?><div class="mr-inst-line">(<?php echo mr_e($addr_line); ?>)</div><?php endif; ?>
                        <?php if (!empty($inst['phone_number'])): ?><div class="mr-inst-line">Phone: <?php echo mr_e($inst['phone_number']); ?></div><?php endif; ?>
                        <?php if (!empty($inst['website'])): ?><div class="mr-inst-line mr-web"><?php echo mr_e($inst['website']); ?></div><?php endif; ?>
                    </div>
                    <div class="mr-head-qr" id="<?php echo mr_e($qr_id); ?>"></div>
                </div>

                <div class="mr-tagrow">
                    <div class="mr-pill">Money Receipt</div>
                    <div class="mr-pill-out"><?php echo mr_e($copy_label); ?></div>
                </div>

                <table class="mr-info-grid">
                    <tr>
                        <td><span class="mr-lbl">Session</span><span class="mr-val"><?php echo mr_e($first['session_name'] ?? '—'); ?></span></td>
                        <td><span class="mr-lbl">Class</span><span class="mr-val"><?php echo mr_e($class_label ?: '—'); ?></span></td>
                    </tr>
                    <tr>
                        <td><span class="mr-lbl">Student ID</span><span class="mr-val"><?php echo mr_e($first['student_code'] ?? '—'); ?></span></td>
                        <td><span class="mr-lbl">Roll</span><span class="mr-val"><?php echo mr_e($first['roll_no'] ?? '—'); ?></span></td>
                    </tr>
                    <tr>
                        <td colspan="2"><span class="mr-lbl">Student Name</span><span class="mr-val"><?php echo mr_e($first['student_name'] ?? '—'); ?></span></td>
                    </tr>
                    <tr>
                        <td><span class="mr-lbl">Date</span><span class="mr-val"><?php echo mr_e($pay_date_str); ?></span></td>
                        <td><span class="mr-lbl">Folio No</span><span class="mr-val"><?php echo mr_e($folio_no); ?></span></td>
                    </tr>
                    <tr>
                        <td colspan="2"><span class="mr-lbl">Paid for</span><span class="mr-val"><?php echo mr_e($paid_for_label ?: '—'); ?></span></td>
                    </tr>
                </table>

                <table class="mr-items">
                    <?php if ($mr_show_wv): ?>
                    <thead><tr><th>Fees Type</th><th class="text-end">Fee</th><th class="text-end">Waiver</th><th class="text-end">Paid</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): $rf = $mr_row_fin[(int) $r['id']] ?? null; ?>
                            <tr>
                                <td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td>
                                <td class="text-end"><?php echo mr_money($rf ? $rf['base'] : $r['amount']); ?></td>
                                <td class="text-end"><?php echo mr_money($rf ? $rf['waived'] : 0); ?></td>
                                <td class="text-end"><?php echo mr_money($r['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="mr-total-row"><td class="text-end">Total :</td><td class="text-end"><?php echo mr_money($total_fee); ?></td><td class="text-end"><?php echo mr_money($total_waiver); ?></td><td class="text-end"><?php echo mr_money($total_amount); ?></td></tr>
                    </tbody>
                    <?php else: ?>
                    <thead><tr><th>Fees Type</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td><?php echo mr_e($r['ac_head'] ?: '—'); ?></td>
                                <td class="text-end"><?php echo mr_money($r['amount']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="mr-total-row"><td class="text-end">Total :</td><td class="text-end"><?php echo mr_money($total_amount); ?></td></tr>
                    </tbody>
                    <?php endif; ?>
                </table>

                <div class="mr-in-words"><b>In Words :</b> <?php echo mr_e(ucfirst(mr_number_to_words((int) round($total_amount))) . ' Tk. Only'); ?></div>

                <?php if ($period_due_total !== null): ?>
                    <div class="mr-due-line">
                        <span>Dues for <?php echo mr_e($paid_for_label ?: '—'); ?></span>
                        <span><?php echo mr_money($period_due_total); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($footer_note)): ?>
                    <p class="mr-footer-note"><?php echo mr_e($footer_note); ?></p>
                <?php endif; ?>

                <div class="mr-bottom-dock">
                    <?php if ($show_signature): ?>
                        <div class="mr-sign-row">
                            <div class="mr-sign"><div class="mr-sign-line"></div>Received By</div>
                            <div class="mr-sign"><div class="mr-sign-line"></div>Accounts Officer</div>
                        </div>
                    <?php endif; ?>
                    <?php echo mr_powered_footer_html($logo_prefix, $show_powered, $pow_size); ?>
                </div>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

/** দুই পেজেই (admin প্রিন্ট + public view) হুবহু একই CSS — এক জায়গায় রাখা হলো। */
if (!function_exists('mr_receipt_css')) {
    function mr_receipt_css(string $mr_paper, string $receipt_template = '', string $color_mode = ''): string
    {
        $tpl = mr_resolve_template($receipt_template !== '' ? ['receipt_template' => $receipt_template] : []);
        $is_thermal = ($tpl === 'thermal_pos_80mm');
        $is_ledger  = ($tpl === 'student_photo_ledger');
        $is_challan = ($tpl === 'bank_challan_3part');
        $cm = $color_mode !== '' ? $color_mode : (string) ($GLOBALS['mr_settings']['color_mode'] ?? 'color');
        $is_gray = ($cm === 'grayscale');
        ob_start();
        ?>
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        body { font-family: Arial, 'Noto Sans Bengali', sans-serif; background: #eef1f5; padding: 16px; }
        .no-print-bar { max-width: 1000px; margin: 0 auto 16px; display: flex; justify-content: space-between; }
        .mr-sheet { background: #fff; margin: 0 auto 20px; box-shadow: 0 0 8px rgba(0,0,0,0.15); position: relative; display: flex; <?php echo $is_gray ? 'filter: grayscale(100%) contrast(108%);' : ''; ?> }
        <?php if ($is_challan): ?>
        .mr-sheet { width: 297mm !important; min-height: 192mm !important; padding: 6mm !important; flex-direction: row !important; gap: 0; }
        .mr-copy { border-right: 1.5px dashed #64748b !important; border-bottom: none !important; padding: 0 8px !important; }
        .mr-copy:last-child { border-right: none !important; }
        <?php endif; ?>
        .mr-portrait { width: 210mm; min-height: 138mm; padding: 8mm; box-sizing: border-box; }
        .mr-landscape { width: 297mm; min-height: 192mm; padding: 8mm; box-sizing: border-box; }
        .mr-a5 { width: 148mm; min-height: 192mm; padding: 8mm; box-sizing: border-box; }

        .mr-copy { flex: 1 1 0; padding: 0 10px; position: relative; border-right: 1px dotted #888; overflow: hidden; display: flex; flex-direction: column; box-sizing: border-box; }
        .mr-copy:last-child { border-right: none; }
        .mr-copy-body { position: relative; z-index: 2; flex: 1 1 auto; width: 100%; display: flex; flex-direction: column; }
        .mr-watermark { position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); max-width: 60%; max-height: 60%; opacity: 0.08; z-index: 1; }

        .mr-head { display: flex; align-items: flex-start; gap: 6px; }
        .mr-head-logo { width: 46px; flex: 0 0 46px; }
        .mr-head-logo img { max-width: 46px; max-height: 46px; }
        .mr-head-text { flex: 1 1 auto; text-align: center; }
        .mr-head-text h4 { margin: 0; font-weight: 700; color: #1f2937; font-size: 16px; }
        .mr-inst-line { font-size: 10px; color: #4b5563; }
        .mr-web { color: #1a56c4; }
        .mr-head-qr { width: 46px; flex: 0 0 46px; }
        .mr-head-qr img, .mr-head-qr canvas { width: 46px !important; height: 46px !important; }

        .mr-tagrow { display: flex; justify-content: space-between; align-items: center; margin: 8px 0 6px; }
        .mr-pill { background: #1e3a5f; color: #fff; font-weight: 700; font-size: 11px; letter-spacing: .6px; padding: 5px 10px; border-radius: 4px; text-transform: uppercase; }
        .mr-pill-out { border: 1.5px solid #1e3a5f; color: #1e3a5f; font-weight: 700; font-size: 10px; letter-spacing: .5px; padding: 3px 10px; border-radius: 999px; text-transform: uppercase; }

        table.mr-info-grid { width: 100%; border-collapse: collapse; border: 1px solid #d1d5db; margin-bottom: 8px; }
        table.mr-info-grid td { width: 50%; border: 1px solid #e5e7eb; padding: 3px 6px; vertical-align: top; }
        .mr-lbl { display: block; font-size: 8.5px; color: #6b7280; text-transform: uppercase; letter-spacing: .4px; }
        .mr-val { display: block; font-size: 11.5px; font-weight: 700; color: #111827; word-break: break-word; }

        table.mr-items { width: 100%; border-collapse: collapse; border: 1px solid #d1d5db; font-size: 11px; margin-bottom: 6px; }
        table.mr-items thead th { background: #e8eef7; color: #1f2937; border-bottom: 1px solid #cbd5e1; padding: 4px 6px; text-align: left; font-weight: 700; }
        table.mr-items thead th.text-end { text-align: right; }
        table.mr-items tbody td { padding: 4px 6px; border-bottom: 1px solid #f1f5f9; }
        table.mr-items tbody tr.mr-total-row td { border-top: 1px solid #9ca3af; font-weight: 700; padding-top: 5px; }
        .text-end { text-align: right; }

        .mr-in-words { font-size: 11px; font-style: italic; margin: 4px 0 8px; }
        .mr-due-line { display: flex; justify-content: space-between; color: #b91c1c; background: #fef2f2; border: 1px solid #fca5a5; border-radius: 4px; padding: 4px 8px; font-weight: 700; font-size: 11px; margin-bottom: 6px; }
        .mr-footer-note { font-size: 10px; color: #666; margin: 4px 0; }

        .mr-bottom-dock { margin-top: auto; width: 100%; break-inside: avoid; page-break-inside: avoid; }
        .mr-sign-row { display: flex; justify-content: space-between; margin-top: 0; padding-top: 42px; gap: 12px; break-inside: avoid; page-break-inside: avoid; }
        .mr-tpl-student_photo_ledger .mr-sign-row { padding-top: 38px; }
        .mr-tpl-bank_challan_3part .mr-sign-row { padding-top: 36px; }
        .mr-tpl-international_invoice .mr-sign-row { padding-top: 42px; }
        .mr-sign { text-align: center; font-size: 10.5px; font-weight: 700; min-width: 0; }
        .mr-sign-line { border-top: 1px solid #374151; width: 120px; max-width: 100%; margin: 0 auto 3px; }
        .mr-stamp { position: absolute; top: 46%; left: 50%; z-index: 3; transform: translate(-50%,-50%) rotate(-18deg); width: 96px; height: 96px; border: 3px double; border-radius: 50%; display: flex; flex-direction: column; align-items: center; justify-content: center; opacity: .4; pointer-events: none; }
        .mr-stamp b { font-size: 20px; letter-spacing: 1px; } .mr-stamp span { font-size: 8px; }
        .mr-stamp-due { color: #b91c1c; border-color: #b91c1c; } .mr-stamp-paid { color: #15803d; border-color: #15803d; }

        /* ---- Student Photo Ledger Template ---- */
        <?php if ($is_ledger): ?>
        .mr-portrait { flex-direction: column; gap: 10mm; }
        .mr-portrait .mr-copy { border-right: none; border-bottom: 1.5px dashed #94a3b8; padding: 0 0 6mm; min-height: 134mm; box-sizing: border-box; }
        .mr-portrait .mr-copy:last-child { border-bottom: none; padding-bottom: 0; }
        <?php endif; ?>
        .mr-spl-header { display: flex; align-items: flex-start; gap: 10px; border-bottom: 2px solid #15803d; padding-bottom: 8px; margin-bottom: 10px; }
        .mr-spl-crest { width: 54px; flex: 0 0 54px; }
        .mr-spl-crest img { max-width: 54px; max-height: 54px; object-fit: contain; }
        .mr-spl-inst { flex: 1 1 auto; text-align: center; }
        .mr-spl-inst h4 { margin: 0; font-size: 17px; font-weight: 800; color: #0f172a; }
        .mr-spl-pill-wrap { margin-top: 5px; display: flex; align-items: center; justify-content: center; flex-wrap: wrap; gap: 6px; }
        .mr-spl-green-pill { display: inline-block; background: linear-gradient(135deg, #16a34a, #15803d); color: #fff; font-weight: 700; font-size: 12px; padding: 4px 16px; border-radius: 999px; letter-spacing: .3px; }
        .mr-spl-sec-title { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: #14532d; background: #dcfce7; border-left: 3px solid #16a34a; padding: 3px 8px; margin-bottom: 5px; }
        .mr-spl-student-strip { display: flex; gap: 10px; align-items: stretch; margin-bottom: 10px; }
        .mr-spl-stu-left { flex: 1 1 auto; }
        .mr-spl-meta-table { width: 100%; border-collapse: collapse; font-size: 11px; border: 1px solid #cbd5e1; }
        .mr-spl-meta-table th { background: #f8fafc; color: #475569; font-weight: 600; padding: 3px 6px; border: 1px solid #e2e8f0; width: 16%; text-align: left; }
        .mr-spl-meta-table td { padding: 3px 6px; border: 1px solid #e2e8f0; color: #0f172a; width: 34%; }
        .mr-spl-stu-right { width: 92px; flex: 0 0 92px; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px; text-align: center; background: #f8fafc; display: flex; flex-direction: column; align-items: center; justify-content: center; }
        .mr-spl-photo { width: 78px; height: 86px; object-fit: cover; border-radius: 4px; border: 1px solid #cbd5e1; background: #fff; }
        .mr-spl-stu-id { font-size: 9.5px; font-weight: 700; color: #0f172a; margin-top: 4px; word-break: break-all; }
        .mr-spl-table thead th { background: #f0fdf4 !important; color: #14532d !important; border-bottom: 1.5px solid #86efac !important; }
        .mr-spl-status-badge { display: inline-block; background: #dcfce7; color: #15803d; font-weight: 700; font-size: 9.5px; padding: 1px 6px; border-radius: 999px; }
        .mr-spl-summary-wrap { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; margin-top: 6px; }
        .mr-spl-words { flex: 1 1 auto; font-size: 11px; }
        table.mr-spl-totals { width: 220px; border-collapse: collapse; border: 1px solid #cbd5e1; font-size: 11px; flex: 0 0 220px; }
        table.mr-spl-totals th, table.mr-spl-totals td { padding: 4px 8px; border-bottom: 1px solid #e2e8f0; }
        table.mr-spl-totals th { text-align: left; background: #f8fafc; color: #334155; }
        table.mr-spl-totals tr.mr-spl-paid-row th, table.mr-spl-totals tr.mr-spl-paid-row td { background: #ecfdf5; color: #065f46; font-weight: 700; }
        table.mr-spl-totals tr.mr-spl-due-row th, table.mr-spl-totals tr.mr-spl-due-row td { background: #fef2f2; color: #b91c1c; font-weight: 700; }

        /* ---- Modern Corporate Template ---- */
        .mr-mc-card { border: 2px solid #0f172a; border-radius: 8px; padding: 10px; background: #fff; }
        .mr-mc-top { display: flex; justify-content: space-between; align-items: center; gap: 8px; background: linear-gradient(135deg, #0f172a, #0f766e); color: #fff; padding: 8px 10px; border-radius: 6px; margin-bottom: 8px; }
        .mr-mc-brand { display: flex; align-items: center; gap: 8px; }
        .mr-mc-logo { width: 42px; height: 42px; object-fit: contain; background: #fff; border-radius: 4px; padding: 2px; }
        .mr-mc-brand h4 { margin: 0; font-size: 15px; font-weight: 800; color: #fff; }
        .mr-mc-sub { font-size: 9.5px; color: #cbd5e1; }
        .mr-mc-qr-box { background: #fff; padding: 3px; border-radius: 4px; }
        .mr-mc-banner { display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; border-bottom: 1.5px solid #0d9488; padding-bottom: 4px; }
        .mr-mc-title { font-size: 12px; font-weight: 800; letter-spacing: .6px; color: #0f172a; text-transform: uppercase; }
        .mr-mc-copy-pill { background: #ccfbf1; color: #0f766e; border: 1px solid #0d9488; font-weight: 700; font-size: 9.5px; padding: 2px 9px; border-radius: 999px; }
        .mr-mc-info { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 5px; padding: 6px 8px; margin-bottom: 8px; }
        .mr-mc-table thead th { background: #0f172a !important; color: #fff !important; }
        .mr-mc-totals { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; margin-top: 6px; }
        .mr-mc-words { flex: 1 1 auto; font-size: 10.5px; }
        .mr-mc-sum-box { width: 185px; flex: 0 0 185px; border: 1px solid #cbd5e1; border-radius: 5px; padding: 5px 8px; background: #f8fafc; font-size: 11px; }
        .mr-mc-sum-box > div { display: flex; justify-content: space-between; padding: 2px 0; }
        .mr-mc-sum-paid { border-top: 1px solid #94a3b8; margin-top: 2px; padding-top: 3px !important; color: #0f766e; font-size: 12px; }

        /* ---- Thermal POS 80mm Template ---- */
        <?php if ($is_thermal): ?>
        .mr-sheet { width: 80mm !important; min-height: auto !important; padding: 3mm !important; flex-direction: column !important; gap: 6mm; }
        .mr-copy { border-right: none !important; border-bottom: 1.5px dashed #475569; padding: 0 0 5mm !important; }
        .mr-copy:last-child { border-bottom: none; padding-bottom: 0 !important; }
        <?php endif; ?>
        .mr-pos-wrap { font-family: 'Courier New', Consolas, monospace; font-size: 11px; color: #000; }
        .mr-pos-head { text-align: center; }
        .mr-pos-logo { max-width: 38px; max-height: 38px; margin-bottom: 3px; }
        .mr-pos-inst { font-size: 13px; font-weight: 700; }
        .mr-pos-sub { font-size: 9.5px; color: #334155; }
        .mr-pos-title { font-size: 11px; font-weight: 700; margin-top: 4px; border: 1px solid #000; display: inline-block; padding: 1px 6px; }
        .mr-pos-dash { border-top: 1px dashed #000; margin: 5px 0; }
        .mr-pos-kv { display: flex; justify-content: space-between; gap: 6px; font-size: 10.5px; line-height: 1.35; }
        .mr-pos-total { font-size: 12px; margin-top: 2px; }
        table.mr-pos-items { width: 100%; border-collapse: collapse; font-size: 10.5px; }
        table.mr-pos-items th { border-bottom: 1px dashed #000; text-align: left; padding: 2px 0; }
        table.mr-pos-items th.text-end { text-align: right; }
        table.mr-pos-items td { padding: 2px 0; vertical-align: top; }
        .mr-pos-words { font-size: 9.5px; margin-top: 4px; font-style: italic; }
        .mr-pos-qr-row { display: flex; justify-content: center; margin: 6px 0 3px; }
        .mr-pos-sign { text-align: center; font-size: 10px; margin-top: 28px; border-top: 1px dotted #000; padding-top: 3px; }

        /* ---- Bank Challan 3-Part & International Invoice ---- */
        .mr-bc-card { border: 1.5px solid #1e3a8a; border-radius: 5px; padding: 7px 9px; background: #fff; }
        .mr-bc-head { border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; margin-bottom: 5px; }
        .mr-bc-pill { background: #1e3a8a; color: #fff; font-size: 9.5px; font-weight: 800; padding: 2px 8px; border-radius: 3px; letter-spacing: 0.6px; }
        .mr-bc-copy { border: 1px solid #1e3a8a; color: #1e3a8a; font-size: 9.5px; font-weight: 700; padding: 1px 8px; border-radius: 999px; }
        .mr-bc-bank-box { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px; padding: 4px 7px; font-size: 9.5px; margin-bottom: 5px; color: #1e3a8a; }
        .mr-bc-denom { border: 1px dashed #94a3b8; border-radius: 4px; padding: 4px 6px; margin: 4px 0; background: #f8fafc; }
        .mr-intl-card { border: 1.5px solid #cbd5e1; border-radius: 8px; padding: 10px 12px; background: #fff; }
        .mr-intl-band { background: #0f172a; border-bottom: 3px solid #b45309; padding: 8px 12px; border-radius: 5px 5px 0 0; display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; }
        .mr-intl-billto { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; background: #f8fafc; border: 1px solid #e2e8f0; border-left: 3px solid #1e3a8a; padding: 6px 10px; border-radius: 4px; margin-bottom: 8px; }
        .mr-intl-status { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 9.5px; font-weight: 800; letter-spacing: 0.4px; }
        .mr-intl-status.paid { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
        .mr-intl-status.due { background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5; }
        .mr-intl-table thead th { background: #1e3a8a !important; color: #fff !important; }

        @media print {
            body { background: #fff; padding: 0; margin: 0; }
            .no-print-bar { display: none; }
            .mr-sheet { box-shadow: none; margin: 0; width: <?php echo $is_thermal ? '80mm' : '100%'; ?> !important; padding: 0 !important; <?php echo $is_thermal ? 'min-height: auto !important;' : ''; ?> }
            <?php if (!$is_thermal): ?>
            .mr-portrait { min-height: 138mm; }
            .mr-landscape { min-height: 192mm; }
            .mr-a5 { min-height: 192mm; }
            <?php if ($is_challan): ?>
            .mr-sheet { min-height: 192mm !important; }
            <?php endif; ?>
            <?php endif; ?>
            .mr-page-break { page-break-after: always; }
            .mr-copy { page-break-inside: avoid; break-inside: avoid; }
        }
        <?php if ($is_thermal): ?>
        @page { size: 80mm auto; margin: 3mm; }
        <?php elseif ($is_challan || $mr_paper === 'a4_landscape'): ?>
        @page { size: A4 landscape; margin: 6mm; }
        <?php elseif ($mr_paper === 'a5'): ?>
        @page { size: A5 portrait; margin: 8mm; }
        <?php else: ?>
        @page { size: A4 portrait; margin: 8mm; }
        <?php endif; ?>
        <?php
        return ob_get_clean();
    }
}
