<?php
declare(strict_types=1);

/**
 * config/leave_application_helpers.php
 * -----------------------------------------------------------
 * Official Bangla Leave Application ("ছুটির জন্য আবেদন পত্র") schema,
 * smart prefill, 7-category box mapping, sanction order helpers, and
 * 1-page A4 Portrait printable sheet renderer for Teacher & Admin panels.
 */

require_once __DIR__ . '/document_templates.php';

if (!function_exists('la_e')) {
    function la_e(mixed $v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('la_bn_digits')) {
    function la_bn_digits(string $str): string
    {
        return strtr($str, [
            '0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪',
            '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯',
        ]);
    }
}

if (!function_exists('la_format_bn_date')) {
    /**
     * Converts YYYY-MM-DD (or dd/mm/yyyy) into Bangla dd/mm/yyyy (e.g. ২৮/১২/২০২৬).
     */
    function la_format_bn_date(?string $isoOrText): string
    {
        $s = trim((string) ($isoOrText ?? ''));
        if ($s === '' || $s === '0000-00-00') {
            return '';
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $s, $m)) {
            return la_bn_digits($m[3] . '/' . $m[2] . '/' . $m[1]);
        }
        return la_bn_digits($s);
    }
}

if (!function_exists('la_category_boxes')) {
    /**
     * Returns the exact 7-column leave category boxes from item #8 of the official form.
     */
    function la_category_boxes(): array
    {
        return ['নৈমিত্তিক', 'অর্জিত', 'শিক্ষা', 'চিকিৎসা', 'মাতৃত্বজনিত', 'অবৈতনিক', 'বৈতনিক'];
    }
}

if (!function_exists('la_infer_category_box')) {
    /**
     * Maps a leave_types title/short_title to one of the primary leave category boxes.
     */
    function la_infer_category_box(string $title, string $short = ''): string
    {
        $hay = mb_strtolower(trim($title . ' ' . $short));
        if (str_contains($hay, 'অর্জিত') || str_contains($hay, 'earned') || $hay === 'el') {
            return 'অর্জিত';
        }
        if (str_contains($hay, 'শিক্ষা') || str_contains($hay, 'study') || $hay === 'sl') {
            return 'শিক্ষা';
        }
        if (str_contains($hay, 'চিকিৎসা') || str_contains($hay, 'medical') || str_contains($hay, 'sick') || $hay === 'ml') {
            return 'চিকিৎসা';
        }
        if (str_contains($hay, 'মাতৃত্ব') || str_contains($hay, 'maternity') || $hay === 'mat') {
            return 'মাতৃত্বজনিত';
        }
        if (str_contains($hay, 'অবৈতনিক') || str_contains($hay, 'without pay') || str_contains($hay, 'unpaid') || $hay === 'lwp') {
            return 'অবৈতনিক';
        }
        if (str_contains($hay, 'বৈতনিক') || str_contains($hay, 'paid')) {
            return 'বৈতনিক';
        }
        return 'নৈমিত্তিক';
    }
}

if (!function_exists('la_ensure_schema')) {
    /**
     * Idempotent, DDL-safe schema migration for leave_types and leave_registers.
     */
    function la_ensure_schema(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'la_official_schema')) {
            return;
        }

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS leave_types (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    employee_type_id INT NULL,
                    title VARCHAR(150) NOT NULL,
                    short_title VARCHAR(30) NOT NULL,
                    leave_days INT NOT NULL DEFAULT 0,
                    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            error_log('[la_ensure_schema] leave_types CREATE skipped: ' . $e->getMessage());
        }

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS leave_registers (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    branch_id INT NULL DEFAULT NULL,
                    employee_type_id INT NULL,
                    employee_id INT NOT NULL,
                    leave_type_id INT NULL,
                    from_date DATE NOT NULL,
                    to_date DATE NOT NULL,
                    total_days INT NOT NULL DEFAULT 0,
                    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            error_log('[la_ensure_schema] leave_registers CREATE skipped: ' . $e->getMessage());
        }

        if (function_exists('branch_ensure_column')) {
            try {
                branch_ensure_column($pdo, 'leave_registers');
            } catch (Throwable $e) {
            }
        }

        try {
            $lr_cols = $pdo->query("SHOW COLUMNS FROM leave_registers")->fetchAll(PDO::FETCH_COLUMN);
            $needed = [
                'approval_status'         => "ENUM('Approved','Pending','Rejected') NOT NULL DEFAULT 'Approved'",
                'reason'                  => "TEXT NULL",
                'applied_by_teacher'      => "TINYINT(1) NOT NULL DEFAULT 0",
                'reviewed_by'             => "VARCHAR(100) NULL",
                'reviewed_at'             => "DATETIME NULL",
                'application_date'        => "DATE NULL",
                'recipient_designation'   => "VARCHAR(100) NULL DEFAULT 'অধ্যক্ষ'",
                'applicant_name_snapshot' => "VARCHAR(180) NULL",
                'designation_snapshot'    => "VARCHAR(180) NULL",
                'department_office'       => "VARCHAR(180) NULL",
                'leave_time_text'         => "VARCHAR(220) NULL",
                'leave_address_phone'     => "VARCHAR(255) NULL",
                'reliever_info'           => "VARCHAR(255) NULL",
                'leave_category_box'      => "VARCHAR(60) NULL",
                'pay_category_box'        => "VARCHAR(40) NULL",
                'rejoining_date_text'     => "VARCHAR(100) NULL",
                'leave_due_text'          => "VARCHAR(180) NULL",
                'sanction_from_date'      => "DATE NULL",
                'sanction_to_date'        => "DATE NULL",
                'sanction_leave_label'    => "VARCHAR(120) NULL",
                'sanction_pay_type'       => "VARCHAR(60) NULL",
                'admin_review_note'       => "VARCHAR(255) NULL",
            ];
            foreach ($needed as $col => $def) {
                if (!in_array($col, $lr_cols, true)) {
                    try {
                        $pdo->exec("ALTER TABLE leave_registers ADD COLUMN `{$col}` {$def}");
                    } catch (Throwable $e) {
                    }
                }
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('la_ensure_default_leave_types')) {
    /**
     * Ensures at least the standard statutory leave types exist when leave_types is empty,
     * so teachers can immediately apply for leave out of the box.
     */
    function la_ensure_default_leave_types(PDO $pdo): void
    {
        try {
            $cnt = (int) $pdo->query("SELECT COUNT(*) FROM leave_types WHERE status = 'Active'")->fetchColumn();
            if ($cnt > 0) {
                return;
            }
            $defaults = [
                ['নৈমিত্তিক ছুটি (Casual Leave)', 'CL', 10],
                ['চিকিৎসা ছুটি (Medical Leave)', 'ML', 14],
                ['অর্জিত ছুটি (Earned Leave)', 'EL', 15],
                ['শিক্ষা ছুটি (Study Leave)', 'SL', 15],
                ['মাতৃত্বজনিত ছুটি (Maternity Leave)', 'MAT', 120],
                ['অবৈতনিক ছুটি (Without Pay)', 'LWP', 30],
            ];
            $ins = $pdo->prepare("INSERT INTO leave_types (employee_type_id, title, short_title, leave_days, status) VALUES (NULL, ?, ?, ?, 'Active')");
            foreach ($defaults as $d) {
                $ins->execute($d);
            }
        } catch (Throwable $e) {
            // DDL/write-restricted demo visitor DB may skip seeding safely
        }
    }
}

if (!function_exists('la_resolve_school_header')) {
    /**
     * Resolves Bangla (or fallback) school name, address, mobile, email, website, and logo for the official form.
     */
    function la_resolve_school_header(PDO $pdo, string $logoPrefix = '../'): array
    {
        $inst = [];
        try {
            $inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
        }

        $branch = null;
        try {
            $bid = function_exists('branch_current_id') ? branch_current_id() : null;
            if ($bid !== null) {
                $bst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
                $bst->execute([$bid]);
                $branch = $bst->fetch(PDO::FETCH_ASSOC) ?: null;
            } else {
                $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
            }
        } catch (Throwable $e) {
        }

        $ws = [];
        try {
            if ($pdo->query("SHOW TABLES LIKE 'website_settings'")->fetch()) {
                $ws = $pdo->query("SELECT * FROM website_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
            }
        } catch (Throwable $e) {
        }

        $rawName = trim((string) ($inst['institute_name'] ?? ($GLOBALS['tenant']['school_name'] ?? 'School Name')));
        $nameBn  = trim((string) ($inst['institute_name_bn'] ?? ($ws['school_name_bn'] ?? '')));
        if ($nameBn === '') {
            if (stripos($rawName, 'Taw Haa Zin Nurain') !== false) {
                $nameBn = 'ত্ব-হা যিন নূরাঈন ইসলামিক স্কুল, রংপুর';
            } else {
                $nameBn = $rawName;
            }
        }

        $rawAddr = $branch
            ? implode(', ', array_filter([trim((string) ($branch['address'] ?? '')), trim((string) ($branch['city'] ?? ''))]))
            : trim((string) ($inst['address'] ?? ''));
        $addrBn = trim((string) ($ws['address_bn'] ?? ''));
        if ($addrBn === '') {
            if (stripos($rawName, 'Taw Haa Zin Nurain') !== false && (stripos($rawAddr, 'Jummapara') !== false || $rawAddr === '')) {
                $addrBn = 'জুম্মাপাড়া, সরকারি পলিটেকনিক ইন্সটিটিউট সংলগ্ন, রংপুর সদর রংপুর';
            } else {
                $addrBn = $rawAddr;
            }
        }

        $phone = trim((string) ($inst['phone_number'] ?? ($branch['phone'] ?? '')));
        $phoneBn = $phone !== '' ? la_bn_digits($phone) : '';
        $email = trim((string) ($inst['email'] ?? ($branch['email'] ?? '')));

        $website = trim((string) ($inst['website'] ?? ''));
        if ($website === '') {
            $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
            $host = preg_replace('/:\d+$/', '', $host) ?? $host;
            if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1') {
                $website = str_starts_with($host, 'www.') ? $host : ('www.' . $host);
            }
        } else {
            $website = rtrim(preg_replace('#^https?://#i', '', $website) ?? $website, '/');
        }

        $logoSrc = dt_logo_src($inst['logo_path'] ?? '', $logoPrefix);

        return [
            'school_name_bn' => $nameBn,
            'address_bn'     => $addrBn,
            'phone_bn'       => $phoneBn,
            'email'          => $email,
            'website'        => $website,
            'logo_src'       => $logoSrc,
        ];
    }
}

if (!function_exists('la_official_form_css')) {
    function la_official_form_css(bool $forPrintPage = false): string
    {
        $css = <<<'CSS'
@import url('https://fonts.googleapis.com/css2?family=Noto+Serif+Bengali:wght@400;600;700&family=Noto+Sans+Bengali:wght@400;600;700&display=swap');

.laf-sheet {
    width: 210mm;
    min-height: 295mm;
    background: #ffffff;
    padding: 12mm 16mm 12mm 16mm;
    margin: 0 auto;
    box-sizing: border-box;
    box-shadow: 0 8px 28px rgba(15, 23, 42, 0.14);
    color: #0f172a;
    font-family: 'Noto Serif Bengali', 'Noto Sans Bengali', Georgia, serif;
    position: relative;
    display: flex;
    flex-direction: column;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
.laf-header {
    display: flex;
    align-items: center;
    gap: 14px;
    padding-bottom: 8px;
    border-bottom: 3px solid #111827;
}
.laf-logo {
    width: 88px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}
.laf-logo img {
    max-width: 86px;
    max-height: 84px;
    object-fit: contain;
}
.laf-head-text {
    flex: 1;
    text-align: center;
    padding-right: 40px;
}
.laf-school-title {
    font-size: 25px;
    font-weight: 700;
    color: #000000;
    line-height: 1.25;
    margin: 0;
}
.laf-school-addr {
    font-size: 13.5px;
    font-weight: 700;
    color: #111827;
    line-height: 1.35;
    margin-top: 1px;
}
.laf-school-contact {
    font-size: 12.5px;
    color: #111827;
    line-height: 1.32;
}
.laf-date-row {
    display: flex;
    justify-content: flex-end;
    margin-top: 10px;
    font-size: 14px;
}
.laf-date-val {
    display: inline-block;
    min-width: 135px;
    border-bottom: 1.5px dotted #111827;
    text-align: center;
    font-weight: 600;
    padding: 0 6px 1px;
}
.laf-salutation {
    margin-top: 2px;
    font-size: 14px;
    line-height: 1.52;
    color: #111827;
}
.laf-form-heading {
    text-align: center;
    margin: 10px 0 14px;
}
.laf-form-heading span {
    font-size: 20px;
    font-weight: 700;
    color: #000000;
    border-bottom: 2px solid #000000;
    padding-bottom: 2px;
}
.laf-items {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.laf-item-row {
    display: flex;
    align-items: baseline;
    font-size: 14px;
    line-height: 1.4;
}
.laf-item-no {
    width: 30px;
    flex-shrink: 0;
    font-weight: 600;
}
.laf-item-lbl {
    width: 245px;
    flex-shrink: 0;
    padding-right: 6px;
}
.laf-item-colon {
    width: 14px;
    flex-shrink: 0;
    font-weight: 700;
}
.laf-item-val {
    flex: 1;
    border-bottom: 1.6px dotted #111827;
    min-height: 20px;
    padding: 0 8px 1px 8px;
    font-weight: 600;
    color: #0f172a;
    word-break: break-word;
}
.laf-type-table {
    width: 100%;
    border-collapse: collapse;
    margin: 4px 0 6px;
    font-size: 13.5px;
}
.laf-type-table td {
    border: 1.2px solid #111827;
    text-align: center;
    padding: 5px 4px;
    width: 14.285%;
    position: relative;
    font-weight: 500;
}
.laf-type-table td.laf-box-checked {
    background: #ecfdf5;
    font-weight: 700;
}
.laf-tick {
    color: #047857;
    font-weight: 800;
    margin-right: 3px;
}
.laf-signatures {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 18px;
    margin-top: 34px;
    font-size: 13px;
}
.laf-sig-col {
    text-align: center;
}
.laf-sig-dots {
    border-top: 1.5px dotted #111827;
    padding-top: 4px;
    line-height: 1.4;
}
.laf-sanction-box {
    margin-top: 20px;
    font-size: 13.8px;
    line-height: 1.85;
    color: #111827;
    text-align: justify;
}
.laf-inline-dot {
    display: inline-block;
    min-width: 125px;
    border-bottom: 1.5px dotted #111827;
    text-align: center;
    font-weight: 700;
    padding: 0 6px;
    line-height: 1.2;
}
.laf-sanction-choice-active {
    font-weight: 700;
    text-decoration: underline;
    color: #047857;
}
.laf-sanction-choice-dim {
    text-decoration: line-through;
    color: #64748b;
}
.laf-footnote {
    margin-top: auto;
    padding-top: 16px;
    text-align: center;
    font-size: 14px;
    font-weight: 700;
    color: #000000;
}
CSS;

        if ($forPrintPage) {
            $css .= <<<'PRINTCSS'

@page {
    size: A4 portrait;
    margin: 0;
}
@media print {
    .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay {
        display: none !important;
    }
    html, body {
        width: 210mm !important;
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
        overflow: visible !important;
    }
    .main-wrapper, .main-wrapper.expanded, .content-body {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
        min-height: 0 !important;
    }
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .laf-sheet {
        width: 210mm !important;
        min-height: 295mm !important;
        max-height: 296.5mm !important;
        margin: 0 !important;
        box-shadow: none !important;
        overflow: hidden !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        page-break-after: avoid !important;
        break-after: avoid !important;
    }
}
PRINTCSS;
        }
        return $css;
    }
}

if (!function_exists('la_render_official_leave_form_html')) {
    /**
     * Renders the exact 1-page A4 Portrait Official Bangla "ছুটির জন্য আবেদন পত্র" document.
     */
    function la_render_official_leave_form_html(array $row, array $hdr): string
    {
        $appDateRaw = !empty($row['application_date']) ? (string) $row['application_date'] : substr((string) ($row['created_at'] ?? date('Y-m-d')), 0, 10);
        $appDateBn  = la_format_bn_date($appDateRaw);

        $recipient  = trim((string) ($row['recipient_designation'] ?? '')) ?: 'অধ্যক্ষ';
        $appName    = trim((string) ($row['applicant_name_snapshot'] ?? ($row['employee_name'] ?? '')));
        $desig      = trim((string) ($row['designation_snapshot'] ?? ($row['designation_title'] ?? '')));
        $dept       = trim((string) ($row['department_office'] ?? ($row['employee_type_name'] ?? '')));

        $fromBn     = la_format_bn_date((string) ($row['from_date'] ?? ''));
        $toBn       = la_format_bn_date((string) ($row['to_date'] ?? ''));
        $daysBn     = la_bn_digits((string) ((int) ($row['total_days'] ?? 0)));
        $leaveTime  = trim((string) ($row['leave_time_text'] ?? ''));
        if ($leaveTime === '' && $fromBn !== '') {
            $leaveTime = ($fromBn === $toBn)
                ? "{$fromBn} তারিখ (মোট {$daysBn} দিন)"
                : "{$fromBn} হইতে {$toBn} পর্যন্ত (মোট {$daysBn} দিন)";
        }

        $reason     = trim((string) ($row['reason'] ?? ''));
        $addrPhone  = trim((string) ($row['leave_address_phone'] ?? ''));
        $reliever   = trim((string) ($row['reliever_info'] ?? ''));

        $catBox = trim((string) ($row['leave_category_box'] ?? ''));
        if ($catBox === '') {
            $catBox = la_infer_category_box((string) ($row['leave_type_title'] ?? ''), (string) ($row['short_title'] ?? ''));
        }
        $payBox = trim((string) ($row['pay_category_box'] ?? ''));

        $rejoinText = trim((string) ($row['rejoining_date_text'] ?? ''));
        if ($rejoinText === '' && !empty($row['to_date'])) {
            $ts = strtotime((string) $row['to_date']);
            if ($ts !== false) {
                $rejoinText = la_format_bn_date(date('Y-m-d', $ts + 86400));
            }
        }
        $leaveDue   = trim((string) ($row['leave_due_text'] ?? ''));

        $apStatus   = (string) ($row['approval_status'] ?? 'Pending');
        $isApproved = ($apStatus === 'Approved');
        $isRejected = ($apStatus === 'Rejected');

        $sancFromBn = $isApproved
            ? la_format_bn_date((string) (!empty($row['sanction_from_date']) ? $row['sanction_from_date'] : ($row['from_date'] ?? '')))
            : '';
        $sancToBn = $isApproved
            ? la_format_bn_date((string) (!empty($row['sanction_to_date']) ? $row['sanction_to_date'] : ($row['to_date'] ?? '')))
            : '';
        $sancLeaveLbl = trim((string) ($row['sanction_leave_label'] ?? ''));
        $sancPayType  = trim((string) ($row['sanction_pay_type'] ?? 'পূর্ণ বেতন'));

        $logoHtml = !empty($hdr['logo_src'])
            ? '<img src="' . la_e($hdr['logo_src']) . '" alt="Logo">'
            : '';

        // Build 7-column category boxes row
        $boxesHtml = '';
        foreach (la_category_boxes() as $bx) {
            $checked = ($bx === $catBox || ($payBox !== '' && $bx === $payBox));
            $cls = $checked ? ' class="laf-box-checked"' : '';
            $tick = $checked ? '<span class="laf-tick">&#10003;</span>' : '';
            $boxesHtml .= '<td' . $cls . '>' . $tick . la_e($bx) . '</td>';
        }

        // Format sanction choices highlighting when Approved
        $sancTypesMap = [
            'নৈমিত্তিক'   => 'নৈমিত্তিক ছুটি',
            'অর্জিত'      => 'অর্জিতছুটি',
            'চিকিৎসা'     => 'চিকিৎসা প্রত্যয়নপত্র বলে ছুটি',
            'মাতৃত্বজনিত' => 'মাতৃত্বজনিত ছুটি',
        ];
        $activeSancLeave = $sancLeaveLbl !== '' ? $sancLeaveLbl : ($sancTypesMap[$catBox] ?? 'নৈমিত্তিক ছুটি');
        $sancLeaveParts = [];
        foreach (['নৈমিত্তিক ছুটি', 'অর্জিতছুটি', 'চিকিৎসা প্রত্যয়নপত্র বলে ছুটি', 'মাতৃত্বজনিত ছুটি'] as $opt) {
            if (!$isApproved) {
                $sancLeaveParts[] = la_e($opt);
            } elseif ($opt === $activeSancLeave) {
                $sancLeaveParts[] = '<span class="laf-sanction-choice-active">&#10003; ' . la_e($opt) . '</span>';
            } else {
                $sancLeaveParts[] = '<span class="laf-sanction-choice-dim">' . la_e($opt) . '</span>';
            }
        }
        if ($isApproved && !in_array($activeSancLeave, ['নৈমিত্তিক ছুটি', 'অর্জিতছুটি', 'চিকিৎসা প্রত্যয়নপত্র বলে ছুটি', 'মাতৃত্বজনিত ছুটি'], true)) {
            $sancLeaveParts[] = '<span class="laf-sanction-choice-active">&#10003; ' . la_e($activeSancLeave) . '</span>';
        }

        $sancPayParts = [];
        foreach (['পূর্ণ বেতন', 'অর্ধ বেতনে', 'বিনা বেতনে'] as $pOpt) {
            if (!$isApproved) {
                $sancPayParts[] = la_e($pOpt);
            } elseif ($pOpt === $sancPayType) {
                $sancPayParts[] = '<span class="laf-sanction-choice-active">&#10003; ' . la_e($pOpt) . '</span>';
            } else {
                $sancPayParts[] = '<span class="laf-sanction-choice-dim">' . la_e($pOpt) . '</span>';
            }
        }

        $rejectNotice = $isRejected
            ? '<div style="margin-top:8px;padding:6px 12px;border:1.5px solid #dc2626;color:#b91c1c;font-weight:700;border-radius:4px;text-align:center;">আবেদনটি কর্তৃপক্ষ কর্তৃক নামঞ্জুর (Rejected) করা হয়েছে' . (!empty($row['admin_review_note']) ? ' — মন্তব্য: ' . la_e($row['admin_review_note']) : '') . '।</div>'
            : '';

        $approvedStamp = ($isApproved && !empty($row['reviewed_by']))
            ? '<div style="font-size:11.5px;color:#047857;font-weight:700;margin-bottom:2px;">মঞ্জুরকারী: ' . la_e($row['reviewed_by']) . (!empty($row['reviewed_at']) ? ' (' . la_e(la_format_bn_date(substr((string) $row['reviewed_at'], 0, 10))) . ')' : '') . '</div>'
            : '<div style="height:18px;"></div>';

        return '<div class="laf-sheet">'
            . '<div class="laf-header">'
            . '  <div class="laf-logo">' . $logoHtml . '</div>'
            . '  <div class="laf-head-text">'
            . '    <h1 class="laf-school-title">' . la_e($hdr['school_name_bn']) . '</h1>'
            .      ($hdr['address_bn'] !== '' ? '<div class="laf-school-addr">' . la_e($hdr['address_bn']) . '</div>' : '')
            .      ($hdr['phone_bn'] !== '' ? '<div class="laf-school-contact">মোবাইলঃ ' . la_e($hdr['phone_bn']) . '</div>' : '')
            .      ($hdr['email'] !== '' ? '<div class="laf-school-contact">E-mail &ndash; ' . la_e($hdr['email']) . '</div>' : '')
            .      ($hdr['website'] !== '' ? '<div class="laf-school-contact">' . la_e($hdr['website']) . '</div>' : '')
            . '  </div>'
            . '</div>'
            . '<div class="laf-date-row"><span>তারিখ ঃ</span><span class="laf-date-val">' . la_e($appDateBn) . '</span></div>'
            . '<div class="laf-salutation">'
            . '  <div>বরাবর</div>'
            . '  <div style="font-weight:700;">' . la_e($recipient) . '</div>'
            . '  <div>' . la_e($hdr['school_name_bn']) . '।</div>'
            .    ($hdr['address_bn'] !== '' ? '<div>' . la_e($hdr['address_bn']) . '</div>' : '')
            . '</div>'
            . '<div class="laf-form-heading"><span>ছুটির জন্য আবেদন পত্র</span></div>'
            . '<div class="laf-items">'
            . '  <div class="laf-item-row"><span class="laf-item-no">১.</span><span class="laf-item-lbl"><b>আবেদনকারীর নাম</b></span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($appName) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">২.</span><span class="laf-item-lbl">পদবী</span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($desig) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">৩.</span><span class="laf-item-lbl">বিভাগ/অফিস</span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($dept) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">৪.</span><span class="laf-item-lbl">ছুটির সময়</span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($leaveTime) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">৫.</span><span class="laf-item-lbl">ছুটি ভোগের কারণ</span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($reason) . '</span></div>'
            . '  <div class="laf-item-row" style="align-items:flex-end;"><span class="laf-item-no" style="align-self:flex-start;">৬.</span><span class="laf-item-lbl">ছুটিকালীন ঠিকানা ও টেলিফোন নম্বর<br>(যদি থাকে)</span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($addrPhone) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">৭.</span><span class="laf-item-lbl">দায়িত্ব পালনকারীর নাম, পদবী ও বিভাগ</span><span class="laf-item-colon">:</span><span class="laf-item-val">' . la_e($reliever) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">৮.</span><span class="laf-item-lbl">ছুটির ধরণ</span><span class="laf-item-colon">ঃ</span></div>'
            . '  <table class="laf-type-table"><tr>' . $boxesHtml . '</tr></table>'
            . '  <div class="laf-item-row"><span class="laf-item-no">৯.</span><span class="laf-item-lbl">ছুটি ভোগের পরে যোগদানের তারিখ</span><span class="laf-item-colon">ঃ</span><span class="laf-item-val">' . la_e($rejoinText) . '</span></div>'
            . '  <div class="laf-item-row"><span class="laf-item-no">১০.</span><span class="laf-item-lbl">ছুটি পাওনা</span><span class="laf-item-colon">ঃ</span><span class="laf-item-val">' . la_e($leaveDue) . '</span></div>'
            . '</div>'
            . '<div class="laf-signatures">'
            . '  <div class="laf-sig-col" style="width:190px;">'
            . '    <div style="font-size:12px;font-weight:600;min-height:18px;">' . la_e($appName) . '</div>'
            . '    <div class="laf-sig-dots">আবেদনকারীর নাম ও স্বাক্ষর</div>'
            . '  </div>'
            . '  <div class="laf-sig-col" style="width:240px;">'
            . '    <div style="font-size:11.5px;min-height:18px;">' . la_e($reliever) . '</div>'
            . '    <div class="laf-sig-dots">তাঁর অবর্তমানে দায়িত্ব পালনে সম্মতি<br>প্রদানকারীর নাম পদবি ও স্বাক্ষর</div>'
            . '  </div>'
            . '  <div class="laf-sig-col" style="width:175px;">'
            .      $approvedStamp
            . '    <div class="laf-sig-dots">দায়িত্বরত কর্মকর্তার স্বাক্ষর</div>'
            . '  </div>'
            . '</div>'
            . '<div class="laf-sanction-box">'
            . '  ছুটি মঞ্জুরের আদেশ ঃ <span class="laf-inline-dot">' . la_e($sancFromBn) . '</span> তারিখ হইতে <span class="laf-inline-dot">' . la_e($sancToBn) . '</span> তারিখ পর্যন্ত '
            .    implode('/ ', $sancLeaveParts)
            . '  (' . implode('/ ', $sancPayParts) . ') মঞ্জুর করা হইল এবং ছুটি ভোগের পর কর্তৃপক্ষকে অবহিত করিতে বাধ্য থাকিবেন।'
            .    $rejectNotice
            . '</div>'
            . '<div class="laf-footnote">বি.দ্র.- মঞ্জুরকৃত আবেদনপত্রের অনুলিপি আবেদনকারীকে নিজ দায়িত্বে সংরক্ষন করিতে হইবে।</div>'
            . '</div>';
    }
}
