<?php
declare(strict_types=1);

/**
 * config/transfer_certificate_helpers.php
 * -----------------------------------------------------------
 * Schema management, smart single-student data prefill, serial number
 * generation, and pixel-accurate 1-page A4 Portrait Official Transfer
 * Certificate (18-point statutory layout) renderer.
 */

require_once __DIR__ . '/document_templates.php';
require_once __DIR__ . '/report_card_helpers.php';

if (!function_exists('atc_e')) {
    function atc_e(mixed $val): string
    {
        return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tc_records_ensure_schema')) {
    function tc_records_ensure_schema(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'tc_records_schema')) {
            return;
        }

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS student_transfer_certificates (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    branch_id INT NULL DEFAULT NULL,
                    student_row_id INT NOT NULL DEFAULT 0,
                    session_id INT NULL DEFAULT NULL,
                    class_id INT NULL DEFAULT NULL,
                    section_id INT NULL DEFAULT NULL,
                    serial_no VARCHAR(50) NOT NULL,
                    id_no VARCHAR(50) NOT NULL DEFAULT '',
                    student_name VARCHAR(180) NOT NULL,
                    guardian_name VARCHAR(180) NOT NULL DEFAULT '',
                    nationality VARCHAR(80) NOT NULL DEFAULT 'Bangladeshi',
                    scheduled_caste_tribe VARCHAR(80) NOT NULL DEFAULT 'No',
                    first_admission_info VARCHAR(150) NOT NULL DEFAULT '',
                    dob_text VARCHAR(60) NOT NULL DEFAULT '',
                    last_class_studied VARCHAR(100) NOT NULL DEFAULT '',
                    last_exam_result VARCHAR(150) NOT NULL DEFAULT '',
                    failed_info VARCHAR(100) NOT NULL DEFAULT 'No',
                    dues_paid_upto VARCHAR(100) NOT NULL DEFAULT '',
                    fee_concession_info VARCHAR(150) NOT NULL DEFAULT 'No',
                    ncc_scout_guide_info VARCHAR(150) NOT NULL DEFAULT 'No',
                    extracurricular_info VARCHAR(255) NOT NULL DEFAULT '',
                    general_conduct VARCHAR(100) NOT NULL DEFAULT 'GOOD',
                    application_date_text VARCHAR(60) NOT NULL DEFAULT '',
                    issue_date_text VARCHAR(60) NOT NULL DEFAULT '',
                    issue_date_iso DATE NULL DEFAULT NULL,
                    leaving_reason VARCHAR(255) NOT NULL DEFAULT '',
                    other_remarks VARCHAR(255) NOT NULL DEFAULT 'No',
                    header_website VARCHAR(150) NOT NULL DEFAULT '',
                    header_phone VARCHAR(150) NOT NULL DEFAULT '',
                    header_email VARCHAR(150) NOT NULL DEFAULT '',
                    sign_left_label VARCHAR(80) NOT NULL DEFAULT 'Prepared by',
                    sign_center_label VARCHAR(80) NOT NULL DEFAULT 'Verified by',
                    sign_right_label VARCHAR(80) NOT NULL DEFAULT 'Vice Principal',
                    issued_by VARCHAR(100) NULL DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_tc_student (student_row_id),
                    INDEX idx_tc_serial (serial_no),
                    INDEX idx_tc_id_no (id_no),
                    INDEX idx_tc_branch (branch_id),
                    INDEX idx_tc_issue_iso (issue_date_iso)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            error_log('[tc_records_ensure_schema] CREATE skipped: ' . $e->getMessage());
        }

        try {
            $cols = $pdo->query("SHOW COLUMNS FROM student_transfer_certificates")->fetchAll(PDO::FETCH_COLUMN);
            $needed = [
                'branch_id'             => "INT NULL DEFAULT NULL",
                'session_id'            => "INT NULL DEFAULT NULL",
                'class_id'              => "INT NULL DEFAULT NULL",
                'section_id'            => "INT NULL DEFAULT NULL",
                'header_website'        => "VARCHAR(150) NOT NULL DEFAULT ''",
                'header_phone'          => "VARCHAR(150) NOT NULL DEFAULT ''",
                'header_email'          => "VARCHAR(150) NOT NULL DEFAULT ''",
                'sign_left_label'       => "VARCHAR(80) NOT NULL DEFAULT 'Prepared by'",
                'sign_center_label'     => "VARCHAR(80) NOT NULL DEFAULT 'Verified by'",
                'sign_right_label'      => "VARCHAR(80) NOT NULL DEFAULT 'Vice Principal'",
                'issue_date_iso'        => "DATE NULL DEFAULT NULL",
                'issued_by'             => "VARCHAR(100) NULL DEFAULT NULL",
            ];
            foreach ($needed as $c => $def) {
                if (!in_array($c, $cols, true)) {
                    $pdo->exec("ALTER TABLE student_transfer_certificates ADD COLUMN `{$c}` {$def}");
                }
            }
        } catch (Throwable $e) {
        }
    }
}

if (!function_exists('tc_next_serial_no')) {
    /**
     * Generates the next sequential TC serial number for the year, e.g., 2026001, 2026002, ...
     */
    function tc_next_serial_no(PDO $pdo, ?string $year = null): string
    {
        tc_records_ensure_schema($pdo);
        $yr = ($year !== null && preg_match('/^\d{4}$/', $year)) ? $year : date('Y');
        $stmt = $pdo->prepare("SELECT serial_no FROM student_transfer_certificates WHERE serial_no LIKE ? ORDER BY id DESC LIMIT 250");
        $stmt->execute([$yr . '%']);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $maxSeq = 0;
        foreach ($rows as $sn) {
            $sn = trim((string) $sn);
            if (preg_match('/^' . preg_quote($yr, '/') . '(\d+)$/', $sn, $m)) {
                $val = (int) $m[1];
                if ($val > $maxSeq) {
                    $maxSeq = $val;
                }
            }
        }
        return $yr . str_pad((string) ($maxSeq + 1), 3, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('tc_format_date_dmy')) {
    /**
     * Formats YYYY-MM-DD or parseable date strings as dd/mm/yyyy (e.g. 13/07/2019).
     */
    function tc_format_date_dmy(?string $raw): string
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '' || $s === '0000-00-00' || str_starts_with($s, '0000-00-00')) {
            return '';
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{2,4})$#', $s)) {
            return $s;
        }
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})#', $s, $m)) {
            return $m[3] . '/' . $m[2] . '/' . $m[1];
        }
        $ts = strtotime($s);
        return $ts !== false ? date('d/m/Y', $ts) : $s;
    }
}

if (!function_exists('tc_parse_dmy_to_iso')) {
    /**
     * Parses dd/mm/yyyy, dd/mm/yy, or yyyy-mm-dd into YYYY-MM-DD for SQL indexing/filtering.
     */
    function tc_parse_dmy_to_iso(?string $raw): ?string
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '') {
            return null;
        }
        if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $s, $m)) {
            $d = (int) $m[1];
            $mo = (int) $m[2];
            $y = (int) $m[3];
            if ($y < 100) {
                $y += ($y >= 70 ? 1900 : 2000);
            }
            if (checkdate($mo, $d, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $mo, $d);
            }
        }
        if (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $s, $m)) {
            if (checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $s;
            }
        }
        return null;
    }
}

if (!function_exists('tc_split_school_title')) {
    /**
     * Splits an institute name into the 2-line classical letterhead style from the sample PDF:
     * e.g. "Taw Haa Zin Nurain Islamic School, Rangpur" -> ["line1" => "Taw Haa Zin Nurain", "line2" => "ISLAMIC SCHOOL"]
     */
    function tc_split_school_title(string $full_name): array
    {
        $clean = trim(preg_replace('/\s+/', ' ', $full_name) ?? '');
        if ($clean === '') {
            return ['line1' => 'School Name', 'line2' => ''];
        }
        // Strip trailing ", City/District" suffix after school type (e.g. ", Rangpur")
        $withoutCity = preg_replace('/,\s*[^,]+$/u', '', $clean) ?? $clean;
        $withoutCity = trim($withoutCity);

        $suffixes = [
            'Islamic School & College',
            'Islamic School and College',
            'Islamic High School',
            'Islamic School',
            'Model High School & College',
            'High School & College',
            'High School and College',
            'School & College',
            'School and College',
            'International School',
            'Model High School',
            'Public School',
            'High School',
            'Ideal School',
            'Kindergarten',
            'Kamil Madrasah',
            'Fazil Madrasah',
            'Alim Madrasah',
            'Dakhil Madrasah',
            'Model Madrasah',
            'Madrasah',
            'Academy',
            'School',
            'College',
        ];
        foreach ($suffixes as $suf) {
            $len = strlen($suf);
            if (strlen($withoutCity) > $len + 2 && strcasecmp(substr($withoutCity, -$len), $suf) === 0) {
                $prefix = trim(substr($withoutCity, 0, -$len), " \t\n\r\0\x0B,-–—");
                if ($prefix !== '') {
                    return [
                        'line1' => $prefix,
                        'line2' => strtoupper($suf),
                    ];
                }
            }
        }
        return ['line1' => $withoutCity, 'line2' => ''];
    }
}

if (!function_exists('tc_default_header_meta')) {
    /**
     * Resolves default website, phone, and email for the TC header from institute_settings / branch / host.
     */
    function tc_default_header_meta(array $inst, ?array $branch = null): array
    {
        $web = trim((string) ($inst['website'] ?? ''));
        if ($web === '') {
            $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
            $host = preg_replace('/:\d+$/', '', $host) ?? $host;
            if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1') {
                $web = str_starts_with($host, 'www.') ? $host : ('www.' . $host);
            }
        } else {
            $web = preg_replace('#^https?://#i', '', $web) ?? $web;
            $web = rtrim($web, '/');
        }

        $phone = trim((string) ($inst['phone_number'] ?? ''));
        if ($phone === '' && $branch && !empty($branch['phone'])) {
            $phone = trim((string) $branch['phone']);
        }

        $email = trim((string) ($inst['email'] ?? ''));
        if ($email === '' && $branch && !empty($branch['email'])) {
            $email = trim((string) $branch['email']);
        }

        return [
            'website' => $web,
            'phone'   => $phone,
            'email'   => $email,
        ];
    }
}

if (!function_exists('tc_compute_student_exam_result')) {
    /**
     * Computes student's latest/aggregated exam result formatted like "A+ (GPA 5.00)".
     */
    function tc_compute_student_exam_result(PDO $pdo, array $student): ?array
    {
        $session_id = (int) ($student['session_id'] ?? 0);
        $class_id   = (int) ($student['class_id'] ?? 0);
        $stu_id     = (int) ($student['id'] ?? 0);
        if ($session_id <= 0 || $class_id <= 0 || $stu_id <= 0) {
            return null;
        }
        try {
            $terms_stmt = $pdo->prepare("SELECT id FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
            $terms_stmt->execute([$session_id]);
            $term_ids = $terms_stmt->fetchAll(PDO::FETCH_COLUMN);
            if (!$term_ids) {
                return null;
            }
            $gb_stmt = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
            $gb_stmt->execute([$session_id]);
            $grade_bands = $gb_stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$grade_bands) {
                return null;
            }
            $agg_type_row = $pdo->query("SELECT aggregate_result_type FROM exam_result_settings WHERE id = 1")->fetchColumn();
            $agg_type = $agg_type_row ?: 'Terms Wise Percentage';
            $agg = rc_aggregate_terms_result($pdo, $stu_id, $term_ids, $class_id, (string) $agg_type, $grade_bands);
            if (empty($agg['per_term'])) {
                return null;
            }
            $gl = trim((string) ($agg['final_gl'] ?? ''));
            $gpa = (float) ($agg['final_gpa'] ?? 0.0);
            $fail = !empty($agg['final_fail']);
            $label = $fail
                ? ('F (GPA ' . number_format($gpa, 2) . ')')
                : (($gl !== '' ? $gl . ' ' : '') . '(GPA ' . number_format($gpa, 2) . ')');
            return [
                'gpa'   => $gpa,
                'gl'    => $gl,
                'fail'  => $fail,
                'label' => trim($label),
            ];
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('tc_build_student_prefill')) {
    /**
     * Loads a single student and builds smart defaults for all 18 Transfer Certificate fields.
     */
    function tc_build_student_prefill(PDO $pdo, int $student_row_id): ?array
    {
        tc_records_ensure_schema($pdo);
        if ($student_row_id <= 0) {
            return null;
        }

        $where = ['students.id = ?'];
        $params = [$student_row_id];
        if (function_exists('branch_apply_filter')) {
            branch_apply_filter($where, $params, 'students.branch_id');
        }

        $sql = "SELECT students.*,
                       academic_sessions.session_name,
                       academic_classes.class_name,
                       academic_sections.section_name,
                       prev_c.class_name AS prev_class_name
                FROM students
                LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
                LEFT JOIN academic_classes ON academic_classes.id = students.class_id
                LEFT JOIN academic_sections ON academic_sections.id = students.section_id
                LEFT JOIN academic_classes prev_c ON prev_c.id = students.prev_class_id
                WHERE " . implode(' AND ', $where) . "
                LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $st = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$st) {
            return null;
        }

        $studentCode = trim((string) ($st['student_id'] ?? ''));
        $firstAdmitDate = tc_format_date_dmy((string) ($st['created_at'] ?? ''));
        $firstClass = trim((string) ($st['prev_class_name'] ?? '')) ?: trim((string) ($st['class_name'] ?? ''));

        // Look up earliest historical row for this student_id (across session migrations)
        if ($studentCode !== '') {
            try {
                $ew = ['students.student_id = ?'];
                $ep = [$studentCode];
                if (function_exists('branch_apply_filter')) {
                    branch_apply_filter($ew, $ep, 'students.branch_id');
                }
                $est = $pdo->prepare(
                    "SELECT students.created_at, academic_classes.class_name, prev_c.class_name AS prev_class_name
                     FROM students
                     LEFT JOIN academic_classes ON academic_classes.id = students.class_id
                     LEFT JOIN academic_classes prev_c ON prev_c.id = students.prev_class_id
                     WHERE " . implode(' AND ', $ew) . "
                     ORDER BY students.id ASC LIMIT 1"
                );
                $est->execute($ep);
                $earliest = $est->fetch(PDO::FETCH_ASSOC);
                if ($earliest) {
                    $ed = tc_format_date_dmy((string) ($earliest['created_at'] ?? ''));
                    if ($ed !== '') {
                        $firstAdmitDate = $ed;
                    }
                    $ec = trim((string) ($earliest['prev_class_name'] ?? '')) ?: trim((string) ($earliest['class_name'] ?? ''));
                    if ($ec !== '') {
                        $firstClass = $ec;
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $firstAdmissionInfo = trim($firstAdmitDate . ($firstClass !== '' ? ' (' . $firstClass . ')' : ''));
        $lastClass = trim((string) ($st['class_name'] ?? ''));
        $lastClassClean = preg_replace('/^class\s+/i', '', $lastClass) ?: $lastClass;

        // Latest exam result
        $res = tc_compute_student_exam_result($pdo, $st);
        $examResultText = $res ? $res['label'] : '';
        $failedText = ($res && $res['fail']) ? 'Yes (Once)' : 'No';

        // Dues paid up to (from finance_fee_collections if available)
        $sessionYear = preg_match('/\b(20\d{2})\b/', (string) ($st['session_name'] ?? ''), $ym) ? $ym[1] : date('Y');
        $duesPaidUpto = 'December ' . $sessionYear;
        try {
            $monthNames = [
                1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
                5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
                9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
            ];
            $mStmt = $pdo->prepare(
                "SELECT MAX(month) FROM finance_fee_collections
                 WHERE student_id = ? AND session_id = ? AND period_type = 'Monthly' AND amount > 0"
            );
            $mStmt->execute([(int) $st['id'], (int) ($st['session_id'] ?? 0)]);
            $maxMonth = (int) $mStmt->fetchColumn();
            if ($maxMonth >= 1 && $maxMonth <= 12) {
                $duesPaidUpto = $monthNames[$maxMonth] . ' ' . $sessionYear;
            }
        } catch (Throwable $e) {
        }

        // Fee concession / waiver check
        $concessionInfo = 'No';
        try {
            $wStmt = $pdo->prepare(
                "SELECT waiver_type, waiver_value FROM finance_student_waivers
                 WHERE student_id = ? AND session_id = ? AND waiver_value > 0
                 ORDER BY id DESC LIMIT 1"
            );
            $wStmt->execute([(int) $st['id'], (int) ($st['session_id'] ?? 0)]);
            $wRow = $wStmt->fetch(PDO::FETCH_ASSOC);
            if ($wRow) {
                $wv = rtrim(rtrim(number_format((float) $wRow['waiver_value'], 2, '.', ''), '0'), '.');
                $concessionInfo = ($wRow['waiver_type'] ?? '') === 'Percentage'
                    ? "Yes ({$wv}% Fee Waiver)"
                    : "Yes (BDT {$wv} Waiver)";
            }
        } catch (Throwable $e) {
        }

        // Existing issued TC check for this student
        $existingTc = null;
        try {
            $exStmt = $pdo->prepare(
                "SELECT id, serial_no, issue_date_text FROM student_transfer_certificates
                 WHERE student_row_id = ? ORDER BY id DESC LIMIT 1"
            );
            $exStmt->execute([(int) $st['id']]);
            $existingTc = $exStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } catch (Throwable $e) {
        }

        $father = trim((string) ($st['father_name'] ?? ''));
        $mother = trim((string) ($st['mother_name'] ?? ''));
        $guardian = trim((string) ($st['guardian_name'] ?? ''));
        $primaryGuardian = $father !== '' ? $father : ($guardian !== '' ? $guardian : $mother);

        $todayDmy = date('d/m/Y');

        return [
            'student_row_id'        => (int) $st['id'],
            'session_id'            => (int) ($st['session_id'] ?? 0),
            'class_id'              => (int) ($st['class_id'] ?? 0),
            'section_id'            => (int) ($st['section_id'] ?? 0),
            'session_name'          => (string) ($st['session_name'] ?? ''),
            'class_name'            => $lastClass,
            'section_name'          => (string) ($st['section_name'] ?? ''),
            'roll_no'               => (string) ($st['roll_no'] ?? ''),
            'status'                => (string) ($st['status'] ?? ''),
            'father_name'           => $father,
            'mother_name'           => $mother,
            'raw_guardian_name'     => $guardian,
            'id_no'                 => $studentCode,
            'student_name'          => trim((string) ($st['name_en'] ?? '')),
            'guardian_name'         => $primaryGuardian,
            'nationality'           => trim((string) ($st['nationality'] ?? '')) ?: 'Bangladeshi',
            'scheduled_caste_tribe' => 'No',
            'first_admission_info'  => $firstAdmissionInfo,
            'dob_text'              => tc_format_date_dmy((string) ($st['dob'] ?? '')),
            'last_class_studied'    => $lastClassClean,
            'last_exam_result'      => $examResultText,
            'failed_info'           => $failedText,
            'dues_paid_upto'        => $duesPaidUpto,
            'fee_concession_info'   => $concessionInfo,
            'ncc_scout_guide_info'  => 'No',
            'extracurricular_info'  => '',
            'general_conduct'       => 'GOOD',
            'application_date_text' => $todayDmy,
            'issue_date_text'       => $todayDmy,
            'leaving_reason'        => 'To continue studies in the next class at another institution',
            'other_remarks'         => 'No',
            'existing_tc'           => $existingTc,
        ];
    }
}

if (!function_exists('tc_official_certificate_css')) {
    /**
     * CSS for the exact 1-page A4 Portrait Transfer Certificate matching the sample PDF.
     */
    function tc_official_certificate_css(bool $forPrintPage = false): string
    {
        $css = <<<'CSS'
@font-face {
    font-family: 'CloisterBlack';
    src: url('../assets/fonts/CloisterBlack.ttf') format('truetype'),
         url('/assets/fonts/CloisterBlack.ttf') format('truetype');
    font-weight: 400;
    font-style: normal;
    font-display: block;
}

.atc-print-sheet {
    width: 210mm;
    height: 296.5mm;
    background: #8eb3a2;
    padding: 8mm;
    box-sizing: border-box;
    margin: 0 auto;
    box-shadow: 0 10px 30px rgba(15, 23, 42, 0.16);
    position: relative;
    overflow: hidden;
    color: #111827;
    font-family: 'Times New Roman', Times, Georgia, serif;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
.atc-canvas {
    width: 100%;
    height: 100%;
    background: #ffffff;
    padding: 4.5mm 10.5mm 10mm 10.5mm;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    position: relative;
}
.atc-top-website {
    text-align: right;
    font-size: 11.5px;
    color: #1f2937;
    line-height: 1.2;
    min-height: 14px;
    margin-bottom: 2px;
}
.atc-header-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
}
.atc-logo-box {
    width: 102px;
    flex-shrink: 0;
    display: flex;
    align-items: center;
    justify-content: center;
}
.atc-logo-box img {
    max-width: 100px;
    max-height: 92px;
    object-fit: contain;
}
.atc-school-box {
    flex: 1;
    padding-left: 4px;
}
.atc-school-l1 {
    font-family: 'CloisterBlack', 'Times New Roman', Georgia, serif;
    font-size: 33px;
    font-weight: 400;
    font-synthesis: none;
    color: #1673b8;
    line-height: 1.08;
    letter-spacing: 0.5px;
    word-spacing: 4px;
}
.atc-school-l2 {
    font-family: 'CloisterBlack', 'Times New Roman', Georgia, serif;
    font-size: 19px;
    font-weight: 400;
    font-synthesis: none;
    color: #1c7c4d;
    letter-spacing: 6.5px;
    word-spacing: 9px;
    text-transform: uppercase;
    line-height: 1.25;
    margin-top: 3px;
    margin-bottom: 5px;
}
.atc-school-contact {
    font-size: 12px;
    color: #111827;
    line-height: 1.35;
}
.atc-serial-box {
    width: 152px;
    flex-shrink: 0;
    font-size: 12.5px;
    color: #111827;
    align-self: center;
}
.atc-serial-line {
    display: flex;
    align-items: baseline;
    justify-content: flex-end;
    margin-bottom: 7px;
    white-space: nowrap;
}
.atc-serial-line:last-child {
    margin-bottom: 0;
}
.atc-serial-lbl {
    margin-right: 4px;
}
.atc-serial-val {
    display: inline-block;
    min-width: 78px;
    border-bottom: 1.5px dotted #111827;
    text-align: center;
    font-weight: 700;
    font-size: 12.5px;
    padding: 0 3px 1px;
    line-height: 1.15;
}
.atc-title-block {
    text-align: center;
    margin: 9px 0 13px;
}
.atc-main-title {
    font-family: 'CloisterBlack', 'Times New Roman', Georgia, serif;
    font-size: 39px;
    font-weight: 400;
    font-synthesis: none;
    color: #b51f1f;
    margin: 0;
    line-height: 1.1;
    letter-spacing: 0.8px;
    word-spacing: 5px;
}
.atc-ornament {
    display: block;
    margin: 3px auto 0;
    width: 315px;
    height: 18px;
}
.atc-items-list {
    display: flex;
    flex-direction: column;
    gap: 5.5px;
    margin-top: 2px;
}
.atc-row {
    display: flex;
    align-items: baseline;
    width: 100%;
    font-size: 13.7px;
    line-height: 1.32;
    color: #111827;
}
.atc-lbl {
    white-space: nowrap;
    padding-right: 6px;
    flex-shrink: 0;
}
.atc-val {
    flex: 1;
    border-bottom: 1.6px dotted #111827;
    font-weight: 700;
    font-size: 13.8px;
    color: #0f172a;
    padding: 0 6px 1px 14px;
    min-height: 17px;
    line-height: 1.22;
    word-break: break-word;
}
.atc-val.atc-val-center {
    text-align: center;
    padding-left: 6px;
}
.atc-subhint-row {
    display: flex;
    width: 100%;
    font-size: 12.2px;
    color: #111827;
    line-height: 1.05;
    margin-top: -2px;
    margin-bottom: 1px;
}
.atc-twoline-block {
    width: 100%;
    font-size: 13.7px;
    line-height: 1.34;
    color: #111827;
}
.atc-twoline-second {
    display: flex;
    align-items: baseline;
    width: 100%;
    padding-left: 20px;
    box-sizing: border-box;
    margin-top: 2px;
}
.atc-sign-footer {
    margin-top: auto;
    padding-top: 22px;
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 24px;
}
.atc-sign-col {
    width: 155px;
    text-align: center;
}
.atc-sign-line {
    border-top: 1.2px solid #111827;
    padding-top: 4px;
    font-size: 15px;
    color: #111827;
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
    .atc-print-sheet {
        width: 210mm !important;
        height: 296.5mm !important;
        max-height: 296.5mm !important;
        margin: 0 !important;
        box-shadow: none !important;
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

if (!function_exists('tc_ornament_divider_svg')) {
    /**
     * Classical black calligraphy scrollwork divider directly beneath "Transfer Certificate".
     */
    function tc_ornament_divider_svg(): string
    {
        return '<svg class="atc-ornament" viewBox="0 0 360 24" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">'
            // Left decorative knot
            . '<path d="M16 12 L24 7 L24 17 Z" stroke="#111827" stroke-width="1.3" fill="none"/>'
            . '<circle cx="27" cy="9" r="2.6" stroke="#111827" stroke-width="1.3" fill="none"/>'
            . '<circle cx="27" cy="15" r="2.6" stroke="#111827" stroke-width="1.3" fill="none"/>'
            // Left horizontal line
            . '<line x1="31" y1="12" x2="147" y2="12" stroke="#111827" stroke-width="1.35"/>'
            // Center scrollwork motif
            . '<path d="M147 12 C152 5, 162 5, 164 12 C166 17, 159 19, 157 15 C155 12, 160 9, 165 12" stroke="#111827" stroke-width="1.35" fill="none" stroke-linecap="round"/>'
            . '<path d="M174 16 C176 9, 178 5, 180 5 C182 5, 184 9, 186 16" stroke="#111827" stroke-width="1.35" fill="none" stroke-linecap="round"/>'
            . '<circle cx="171" cy="15.5" r="1.4" fill="#111827"/>'
            . '<circle cx="189" cy="15.5" r="1.4" fill="#111827"/>'
            . '<path d="M213 12 C208 5, 198 5, 196 12 C194 17, 201 19, 203 15 C205 12, 200 9, 195 12" stroke="#111827" stroke-width="1.35" fill="none" stroke-linecap="round"/>'
            // Right horizontal line
            . '<line x1="213" y1="12" x2="329" y2="12" stroke="#111827" stroke-width="1.35"/>'
            // Right decorative knot
            . '<circle cx="333" cy="9" r="2.6" stroke="#111827" stroke-width="1.3" fill="none"/>'
            . '<circle cx="333" cy="15" r="2.6" stroke="#111827" stroke-width="1.3" fill="none"/>'
            . '<path d="M344 12 L336 7 L336 17 Z" stroke="#111827" stroke-width="1.3" fill="none"/>'
            . '</svg>';
    }
}

if (!function_exists('tc_render_official_certificate_html')) {
    /**
     * Renders the 1-page A4 Portrait Official Transfer Certificate HTML matching the sample PDF.
     */
    function tc_render_official_certificate_html(array $tc, array $inst, string $logo_src = '', ?array $branch = null): string
    {
        $instName = trim((string) ($inst['institute_name'] ?? 'School Name'));
        $titleParts = tc_split_school_title($instName);
        $hdrDefaults = tc_default_header_meta($inst, $branch);

        $website = trim((string) ($tc['header_website'] ?? ''));
        if ($website === '') {
            $website = $hdrDefaults['website'];
        }
        $phone = trim((string) ($tc['header_phone'] ?? ''));
        if ($phone === '') {
            $phone = $hdrDefaults['phone'];
        }
        $email = trim((string) ($tc['header_email'] ?? ''));
        if ($email === '') {
            $email = $hdrDefaults['email'];
        }

        $signLeft   = trim((string) ($tc['sign_left_label'] ?? '')) ?: 'Prepared by';
        $signCenter = trim((string) ($tc['sign_center_label'] ?? '')) ?: 'Verified by';
        $signRight  = trim((string) ($tc['sign_right_label'] ?? '')) ?: 'Vice Principal';

        $logoHtml = $logo_src !== ''
            ? '<img src="' . atc_e($logo_src) . '" alt="School Logo">'
            : '';

        $line2Html = $titleParts['line2'] !== ''
            ? '<div class="atc-school-l2" data-atc-bind="school_l2">' . atc_e($titleParts['line2']) . '</div>'
            : '';

        $phoneHtml = $phone !== ''
            ? '<div class="atc-school-contact">Phone :<span data-atc-bind="header_phone">' . atc_e($phone) . '</span></div>'
            : '<div class="atc-school-contact" data-atc-wrap="header_phone" style="display:none;">Phone :<span data-atc-bind="header_phone"></span></div>';

        $emailHtml = $email !== ''
            ? '<div class="atc-school-contact">E-mail :<span data-atc-bind="header_email">' . atc_e($email) . '</span></div>'
            : '<div class="atc-school-contact" data-atc-wrap="header_email" style="display:none;">E-mail :<span data-atc-bind="header_email"></span></div>';

        $ornament = tc_ornament_divider_svg();

        return '<div class="atc-print-sheet" id="atcCertificateSheet">'
            . '<div class="atc-canvas">'
            . '  <div class="atc-top-website" data-atc-bind="header_website">' . atc_e($website) . '</div>'
            . '  <div class="atc-header-row">'
            . '    <div class="atc-logo-box">' . $logoHtml . '</div>'
            . '    <div class="atc-school-box">'
            . '      <div class="atc-school-l1" data-atc-bind="school_l1">' . atc_e($titleParts['line1']) . '</div>'
            .        $line2Html
            .        $phoneHtml
            .        $emailHtml
            . '    </div>'
            . '    <div class="atc-serial-box">'
            . '      <div class="atc-serial-line"><span class="atc-serial-lbl">Serial No :</span><span class="atc-serial-val" data-atc-bind="serial_no">' . atc_e($tc['serial_no'] ?? '') . '</span></div>'
            . '      <div class="atc-serial-line"><span class="atc-serial-lbl">Id No :</span><span class="atc-serial-val" data-atc-bind="id_no">' . atc_e($tc['id_no'] ?? '') . '</span></div>'
            . '    </div>'
            . '  </div>'
            . '  <div class="atc-title-block">'
            . '    <h1 class="atc-main-title">Transfer Certificate</h1>'
            .      $ornament
            . '  </div>'
            . '  <div class="atc-items-list">'
            . '    <div class="atc-row"><span class="atc-lbl">1. Name of the student :</span><span class="atc-val" data-atc-bind="student_name">' . atc_e($tc['student_name'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">2. Father\'s/Mother\'s/Guardian\'s Name :</span><span class="atc-val" data-atc-bind="guardian_name">' . atc_e($tc['guardian_name'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">3. Nationality :</span><span class="atc-val" data-atc-bind="nationality">' . atc_e($tc['nationality'] ?? 'Bangladeshi') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">4. Whether the candidate belongs to Scheduled Caste of Scheduled Tribe :</span><span class="atc-val atc-val-center" data-atc-bind="scheduled_caste_tribe">' . atc_e($tc['scheduled_caste_tribe'] ?? 'No') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">5. Date of first admission in school with class :</span><span class="atc-val" data-atc-bind="first_admission_info">' . atc_e($tc['first_admission_info'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">6. Date of Birth :</span><span class="atc-val" data-atc-bind="dob_text">' . atc_e($tc['dob_text'] ?? '') . '</span></div>'
            . '    <div class="atc-subhint-row"><span style="padding-left:155px;">(dd/mm/yy)</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">7. Class in Which the pupil last studied(in figures):</span><span class="atc-val atc-val-center" data-atc-bind="last_class_studied">' . atc_e($tc['last_class_studied'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">8. School/Board Annual Examination last taken with result :</span><span class="atc-val" data-atc-bind="last_exam_result">' . atc_e($tc['last_exam_result'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">9. Whether failed, if so once/twice in the same class :</span><span class="atc-val" data-atc-bind="failed_info">' . atc_e($tc['failed_info'] ?? 'No') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">10. Month up to which the students has paid schools dues :</span><span class="atc-val" data-atc-bind="dues_paid_upto">' . atc_e($tc['dues_paid_upto'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">11. Any fee concession availed of, if so, the nature of such concessions:</span><span class="atc-val atc-val-center" data-atc-bind="fee_concession_info">' . atc_e($tc['fee_concession_info'] ?? 'No') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">12. Whether NCC cadet/scout/guide(details may be given):</span><span class="atc-val" data-atc-bind="ncc_scout_guide_info">' . atc_e($tc['ncc_scout_guide_info'] ?? 'No') . '</span></div>'
            . '    <div class="atc-twoline-block">'
            . '      <div>13. Games played of extracurricular activities in which the pupil usually took part</div>'
            . '      <div class="atc-twoline-second"><span class="atc-lbl">(*mention achievement level there in):</span><span class="atc-val" data-atc-bind="extracurricular_info">' . atc_e($tc['extracurricular_info'] ?? '') . '</span></div>'
            . '    </div>'
            . '    <div class="atc-row"><span class="atc-lbl">14. General conduct:</span><span class="atc-val" data-atc-bind="general_conduct">' . atc_e($tc['general_conduct'] ?? 'GOOD') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">15. Date of Application for certificate :</span><span class="atc-val atc-val-center" data-atc-bind="application_date_text">' . atc_e($tc['application_date_text'] ?? '') . '</span></div>'
            . '    <div class="atc-subhint-row"><span style="width:235px;flex-shrink:0;"></span><span style="flex:1;text-align:center;">(dd/mm/yy)</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">16. Date of issuing the certificate :</span><span class="atc-val atc-val-center" data-atc-bind="issue_date_text">' . atc_e($tc['issue_date_text'] ?? '') . '</span></div>'
            . '    <div class="atc-subhint-row"><span style="width:215px;flex-shrink:0;"></span><span style="flex:1;text-align:center;">(dd/mm/yy)</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">17. Reasons for leaving the school :</span><span class="atc-val" style="padding-left:6px;" data-atc-bind="leaving_reason">' . atc_e($tc['leaving_reason'] ?? '') . '</span></div>'
            . '    <div class="atc-row"><span class="atc-lbl">18. Any Other remarks :</span><span class="atc-val" data-atc-bind="other_remarks">' . atc_e($tc['other_remarks'] ?? 'No') . '</span></div>'
            . '  </div>'
            . '  <div class="atc-sign-footer">'
            . '    <div class="atc-sign-col"><div class="atc-sign-line" data-atc-bind="sign_left_label">' . atc_e($signLeft) . '</div></div>'
            . '    <div class="atc-sign-col"><div class="atc-sign-line" data-atc-bind="sign_center_label">' . atc_e($signCenter) . '</div></div>'
            . '    <div class="atc-sign-col"><div class="atc-sign-line" data-atc-bind="sign_right_label">' . atc_e($signRight) . '</div></div>'
            . '  </div>'
            . '</div>'
            . '</div>';
    }
}
