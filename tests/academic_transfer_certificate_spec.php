<?php
declare(strict_types=1);

/**
 * Regression Specification: Academic Module Transfer Certificate (TC)
 * - 18-Point Official Sample Design Renderer (A4 Portrait, Sage-Green Frame, Dotted Leaders, 3 Signatures)
 * - Single-Student Editable Form (No Bulk Generation)
 * - Sequential Serial Number Generation & Smart Student Prefill
 * - Issued TC Registry List & Academic Module Routing/Permissions
 *
 * Run: php tests/academic_transfer_certificate_spec.php
 */

$_SERVER['HTTP_HOST'] = 'tawhaaschool.com';
$_SERVER['HTTPS'] = 'on';

$root = dirname(__DIR__);
require_once $root . '/config/transfer_certificate_helpers.php';
require_once $root . '/config/school_policy.php';

$passed = 0;
$failed = 0;

function atc_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// -------------------------------------------------------------------------
// 1. School Title Splitting & Date Formatting/Parsing Tests
// -------------------------------------------------------------------------
$split = tc_split_school_title('Taw Haa Zin Nurain Islamic School, Rangpur');
atc_assert(
    $split['line1'] === 'Taw Haa Zin Nurain' && $split['line2'] === 'ISLAMIC SCHOOL',
    'Splits "Taw Haa Zin Nurain Islamic School, Rangpur" into "Taw Haa Zin Nurain" + "ISLAMIC SCHOOL"'
);

$split2 = tc_split_school_title('Mohakhali Model High School');
atc_assert(
    $split2['line1'] === 'Mohakhali' && $split2['line2'] === 'MODEL HIGH SCHOOL',
    'Splits generic school title with Model High School suffix cleanly'
);

atc_assert(tc_format_date_dmy('2019-07-13') === '13/07/2019', 'Formats ISO date YYYY-MM-DD as dd/mm/yyyy');
atc_assert(tc_format_date_dmy('0000-00-00') === '', 'Ignores invalid 0000-00-00 date');
atc_assert(tc_format_date_dmy('27/12/2026') === '27/12/2026', 'Preserves existing dd/mm/yyyy input');

atc_assert(tc_parse_dmy_to_iso('27/12/2026') === '2026-12-27', 'Parses dd/mm/yyyy into YYYY-MM-DD');
atc_assert(tc_parse_dmy_to_iso('01/01/23') === '2023-01-01', 'Parses 2-digit year dd/mm/yy into 20YY-MM-DD');
atc_assert(tc_parse_dmy_to_iso('invalid') === null, 'Returns null on unparseable date string');

// -------------------------------------------------------------------------
// 2. Sequential Serial Number Generation Tests (Mock PDO)
// -------------------------------------------------------------------------
final class AtcSpecStmt extends PDOStatement
{
    private array $rows;
    private int $idx = 0;

    public function __construct(array $rows = [])
    {
        $this->rows = array_values($rows);
    }

    public function execute(?array $params = null): bool
    {
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        return $this->rows[$this->idx++];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_COLUMN) {
            return array_map(static fn($r) => is_array($r) ? reset($r) : $r, $this->rows);
        }
        return $this->rows;
    }
}

final class AtcSpecPdo extends PDO
{
    /** @var array<int,string> */
    public array $serials;
    public int $ddlCalls = 0;

    /** @param array<int,string> $serials */
    public function __construct(array $serials = [])
    {
        $this->serials = $serials;
    }

    public function exec(string $statement): int|false
    {
        if (str_contains($statement, 'CREATE TABLE IF NOT EXISTS student_transfer_certificates')) {
            $this->ddlCalls++;
        }
        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query, 'SHOW COLUMNS FROM student_transfer_certificates')) {
            return new AtcSpecStmt([
                ['Field' => 'branch_id'], ['Field' => 'session_id'], ['Field' => 'class_id'], ['Field' => 'section_id'],
                ['Field' => 'header_website'], ['Field' => 'header_phone'], ['Field' => 'header_email'],
                ['Field' => 'sign_left_label'], ['Field' => 'sign_center_label'], ['Field' => 'sign_right_label'],
                ['Field' => 'issue_date_iso'], ['Field' => 'issued_by'],
            ]);
        }
        return new AtcSpecStmt([]);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'SELECT serial_no FROM student_transfer_certificates')) {
            return new AtcSpecStmt($this->serials);
        }
        return new AtcSpecStmt([]);
    }
}

$emptyPdo = new AtcSpecPdo([]);
atc_assert(tc_next_serial_no($emptyPdo, '2026') === '2026001', 'First TC serial of 2026 defaults to 2026001');
atc_assert($emptyPdo->ddlCalls === 1, 'tc_records_ensure_schema creates student_transfer_certificates table');

$seededPdo = new AtcSpecPdo(['2026004', '2026002', '2026001']);
atc_assert(tc_next_serial_no($seededPdo, '2026') === '2026005', 'Increments sequential TC serial after 2026004 to 2026005');

// -------------------------------------------------------------------------
// 3. Pixel-Accurate 18-Point Sample Certificate HTML & CSS Verification
// -------------------------------------------------------------------------
$sampleTc = [
    'serial_no'             => '2026004',
    'id_no'                 => '2605007',
    'student_name'          => 'R Z M Raqat',
    'guardian_name'         => 'Md. Asaduzzaman',
    'nationality'           => 'Bangladeshi',
    'scheduled_caste_tribe' => 'No',
    'first_admission_info'  => '01/01/2023 (Play)',
    'dob_text'              => '13/07/2019',
    'last_class_studied'    => 'Two',
    'last_exam_result'      => 'A+ (GPA 5.00)',
    'failed_info'           => 'No',
    'dues_paid_upto'        => 'December 2026',
    'fee_concession_info'   => 'No',
    'ncc_scout_guide_info'  => 'No',
    'extracurricular_info'  => 'ART, Nasheeds',
    'general_conduct'       => 'GOOD',
    'application_date_text' => '27/12/2026',
    'issue_date_text'       => '27/12/2026',
    'leaving_reason'        => 'To continue studies in the next class at another institution',
    'other_remarks'         => 'No',
    'header_website'        => 'www.tawhaaschool.com',
    'header_phone'          => '+88 01779-802 912, 01779-811 373',
    'header_email'          => 'tawhaazinnurain@gmail.com',
    'sign_left_label'       => 'Prepared by',
    'sign_center_label'     => 'Verified by',
    'sign_right_label'      => 'Vice Principal',
];

$sampleInst = [
    'institute_name' => 'Taw Haa Zin Nurain Islamic School, Rangpur',
    'phone_number'   => '01779802912',
    'email'          => 'tawhaazinnurain@gmail.com',
];

$html = tc_render_official_certificate_html($sampleTc, $sampleInst, '../uploads/logo.png');
$css  = tc_official_certificate_css(true);

atc_assert(str_contains($css, '#8eb3a2') && str_contains($css, 'size: A4 portrait'), 'Print CSS enforces sage-green frame (#8eb3a2) and single-page A4 Portrait @page rule');
$fontPath = $root . '/assets/fonts/CloisterBlack.ttf';
atc_assert(is_file($fontPath) && filesize($fontPath) > 10000 && substr((string) file_get_contents($fontPath), 0, 4) === "\x00\x01\x00\x00", 'CloisterBlack.ttf TrueType font asset exists and has valid SFNT header');
atc_assert(
    str_contains($css, "font-family: 'CloisterBlack'")
    && str_contains($css, 'CloisterBlack.ttf')
    && preg_match('/\.atc-school-l1\s*\{[^}]*CloisterBlack/s', $css) === 1
    && preg_match('/\.atc-school-l2\s*\{[^}]*CloisterBlack/s', $css) === 1
    && preg_match('/\.atc-main-title\s*\{[^}]*CloisterBlack/s', $css) === 1,
    'School name lines (.atc-school-l1, .atc-school-l2) and Transfer Certificate title (.atc-main-title) use CloisterBlack font'
);
atc_assert(str_contains($html, 'www.tawhaaschool.com'), 'Renders top-right website URL');
atc_assert(str_contains($html, 'Taw Haa Zin Nurain') && str_contains($html, 'ISLAMIC SCHOOL'), 'Renders 2-line classical school header');
atc_assert(str_contains($html, 'Serial No :') && str_contains($html, '2026004'), 'Renders Serial No : 2026004');
atc_assert(str_contains($html, 'Id No :') && str_contains($html, '2605007'), 'Renders Id No : 2605007');
atc_assert(str_contains($html, '<h1 class="atc-main-title">Transfer Certificate</h1>'), 'Renders crimson Transfer Certificate heading');
atc_assert(str_contains($html, '<svg class="atc-ornament"'), 'Renders vintage scrollwork ornament divider SVG');

$expected18 = [
    '1. Name of the student :',
    '2. Father\'s/Mother\'s/Guardian\'s Name :',
    '3. Nationality :',
    '4. Whether the candidate belongs to Scheduled Caste of Scheduled Tribe :',
    '5. Date of first admission in school with class :',
    '6. Date of Birth :',
    '7. Class in Which the pupil last studied(in figures):',
    '8. School/Board Annual Examination last taken with result :',
    '9. Whether failed, if so once/twice in the same class :',
    '10. Month up to which the students has paid schools dues :',
    '11. Any fee concession availed of, if so, the nature of such concessions:',
    '12. Whether NCC cadet/scout/guide(details may be given):',
    '13. Games played of extracurricular activities in which the pupil usually took part',
    '(*mention achievement level there in):',
    '14. General conduct:',
    '15. Date of Application for certificate :',
    '16. Date of issuing the certificate :',
    '17. Reasons for leaving the school :',
    '18. Any Other remarks :',
];
foreach ($expected18 as $lbl) {
    atc_assert(str_contains($html, $lbl), "Certificate HTML contains exact statutory label: {$lbl}");
}

atc_assert(substr_count($html, '(dd/mm/yy)') === 3, 'Renders (dd/mm/yy) format hint under items #6, #15, and #16');
atc_assert(
    str_contains($html, 'R Z M Raqat')
    && str_contains($html, 'Md. Asaduzzaman')
    && str_contains($html, '01/01/2023 (Play)')
    && str_contains($html, 'A+ (GPA 5.00)')
    && str_contains($html, 'ART, Nasheeds')
    && str_contains($html, 'To continue studies in the next class at another institution'),
    'Renders all sample student values accurately onto dotted leaders'
);
atc_assert(
    str_contains($html, 'Prepared by') && str_contains($html, 'Verified by') && str_contains($html, 'Vice Principal'),
    'Renders 3-column signature bar: Prepared by, Verified by, Vice Principal'
);

// -------------------------------------------------------------------------
// 4. Module Policy, Routing, Sidebar, Permission Tree, and Single-Student Contracts
// -------------------------------------------------------------------------
atc_assert(sp_page_module('academic_transfer_certificate') === 'academic', 'school_policy maps academic_transfer_certificate to academic module');

$sidebarSrc = (string) file_get_contents($root . '/admin/sidebar.php');
atc_assert(str_contains($sidebarSrc, "index.php?page=academic_transfer_certificate"), 'sidebar.php links academic_transfer_certificate under Academic Module');

$permTree = require $root . '/admin/inc/menu_permissions_tree.php';
$academicKeys = array_column($permTree['academic']['children'] ?? [], 'key');
atc_assert(in_array('academic_transfer_certificate', $academicKeys, true), 'menu_permissions_tree.php registers academic_transfer_certificate under academic');

$indexSrc = (string) file_get_contents($root . '/admin/index.php');
atc_assert(
    str_contains($indexSrc, "'academic_transfer_certificate' => 'academic_transfer_certificate.php'"),
    'admin/index.php maps academic_transfer_certificate in page_map'
);

$demoSyncSrc = (string) file_get_contents($root . '/config/demo_sync.php');
atc_assert(
    str_contains($demoSyncSrc, "['config/transfer_certificate_helpers.php', 'tc_records_ensure_schema']"),
    'config/demo_sync.php registers tc_records_ensure_schema for demo sandboxes'
);

$pageSrc = (string) file_get_contents($root . '/admin/academic_transfer_certificate.php');
atc_assert(
    str_contains($pageSrc, 'save_and_print_tc')
    && str_contains($pageSrc, 'save_tc_only')
    && str_contains($pageSrc, 'delete_tc')
    && str_contains($pageSrc, 'Issued TC List')
    && !str_contains($pageSrc, 'সবাই (Bulk)'),
    'academic_transfer_certificate.php enforces single-student editable save/print flow and Issued TC List with zero bulk option'
);

$legacyTcSrc = (string) file_get_contents($root . '/admin/print_transfer_certificate.php');
atc_assert(
    !str_contains($legacyTcSrc, 'সবাই (Bulk)') && str_contains($legacyTcSrc, "(int) (\$_POST['student_row_id'] ?? 0) <= 0"),
    'print_transfer_certificate.php removes bulk option and enforces single student selection'
);

$ajaxSrc = (string) file_get_contents($root . '/admin/ajax/transfer_certificate_student_ajax.php');
atc_assert(
    str_contains($ajaxSrc, 'erp_session_start()')
    && str_contains($ajaxSrc, 'erp_portal_require_role')
    && str_contains($ajaxSrc, 'sec_enforce_session')
    && str_contains($ajaxSrc, 'perm_page_allowed'),
    'transfer_certificate_student_ajax.php enforces full session, portal role, and permission guards'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: academic_transfer_certificate_spec passed ({$passed} assertions).\n";
