<?php
declare(strict_types=1);

/**
 * Regression Specification: Student Book Distribution Sheet (শিক্ষার্থীদের বই বিতরণ শিট)
 * - bds_parse_book_names(), bds_compute_status(), bds_resolve_student_phones()
 * - bds_ensure_schema() DDL-denied resilience (demo visitor safety)
 * - Permissions, school_policy, sidebar, menu_permissions_tree, router, demo_sync, CSV export & Blank/Filled Print contracts
 *
 * Run: php tests/student_book_distribution_spec.php
 */

$_SERVER['HTTP_HOST'] = 'tawhaaschool.com';
$_SERVER['HTTPS'] = 'on';

$root = dirname(__DIR__);
require_once $root . '/config/book_distribution_helpers.php';
require_once $root . '/config/school_policy.php';
require_once $root . '/config/permissions.php';

$passed = 0;
$failed = 0;

function bds_assert(bool $cond, string $label): void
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
// 1. Book Name Parsing & Deduplication
// -------------------------------------------------------------------------
$parsedBooks = bds_parse_book_names("বাংলা, ইংরেজি, গণিত\nবাংলা; আরবি | নাই");
bds_assert(
    $parsedBooks === ['বাংলা', 'ইংরেজি', 'গণিত', 'আরবি'],
    'bds_parse_book_names parses Bangla book list, deduplicates, and ignores "নাই"'
);
bds_assert(bds_parse_book_names('নাই') === [], 'bds_parse_book_names treats standalone "নাই" as zero pending books');
bds_assert(bds_parse_book_names('   ') === [], 'bds_parse_book_names returns empty array for whitespace');

// -------------------------------------------------------------------------
// 2. Distribution Status Calculation (Not Given / Partial / Complete)
// -------------------------------------------------------------------------
bds_assert(
    bds_compute_status(7, 0, '') === 'Not Given',
    '0 received and empty pending books resolves to Not Given'
);
bds_assert(
    bds_compute_status(7, 5, 'গণিত, ইংরেজি') === 'Partial',
    '5 of 7 received with pending book names resolves to Partial'
);
bds_assert(
    bds_compute_status(7, 0, 'বাংলা, গণিত') === 'Partial',
    '0 received but explicit pending book names entered resolves to Partial'
);
bds_assert(
    bds_compute_status(7, 4, '') === 'Partial',
    '4 of 7 received even without typed pending names resolves to Partial'
);
bds_assert(
    bds_compute_status(7, 7, '') === 'Complete',
    '7 of 7 received with no pending books resolves to Complete'
);
bds_assert(
    bds_compute_status(7, 7, 'নাই') === 'Complete',
    '7 of 7 received with "নাই" in pending books resolves to Complete'
);
bds_assert(
    bds_compute_status(0, 6, '') === 'Complete',
    '6 received when class total_books=0 (unconfigured) and no pending books resolves to Complete'
);

// -------------------------------------------------------------------------
// 3. Student Phone Resolution (Bangla Digit & Secondary Phone Support)
// -------------------------------------------------------------------------
$phones = bds_resolve_student_phones([
    'guardian_phone' => '০১৭৭৯-৮০২৯১২',
    'father_phone'   => '+8801779802912', // Duplicate of guardian_phone
    'mother_phone'   => '01812345678',
    'mobile'         => '',
]);
bds_assert(
    $phones['primary'] === '01779802912'
    && $phones['secondary'] === '01812345678'
    && $phones['display'] === '01779802912, 01812345678',
    'bds_resolve_student_phones normalizes Bangla digits, deduplicates guardian/father, and keeps distinct mother phone'
);

// -------------------------------------------------------------------------
// 4. DDL-Denied Resilience (Demo Visitor MySQL User Safety)
// -------------------------------------------------------------------------
final class BdsDdlDeniedPdo extends PDO
{
    public function __construct()
    {
    }

    public function exec(string $statement): int|false
    {
        throw new PDOException('SQLSTATE[42000]: CREATE command denied to user');
    }
}

$ddlSafe = true;
try {
    $deniedPdo = new BdsDdlDeniedPdo();
    bds_ensure_schema($deniedPdo);
} catch (Throwable $e) {
    $ddlSafe = false;
}
bds_assert($ddlSafe, 'bds_ensure_schema swallows DDL permission errors gracefully for read-only/demo users');

// -------------------------------------------------------------------------
// 5. Policy, Permissions, Request Classification & Navigation Wiring
// -------------------------------------------------------------------------
bds_assert(
    sp_page_module('student_book_distribution') === 'student',
    'sp_page_module maps student_book_distribution to student module'
);
bds_assert(
    perm_parent_page('student_book_distribution') === 'current_student_list',
    'permissions.php maps student_book_distribution parent fallback to current_student_list'
);

$origMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$origPost   = $_POST;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['update_book_distribution' => '1', 'bds_payload_json' => '{}'];
bds_assert(perm_classify_request() === 'edit', 'perm_classify_request classifies update_book_distribution as edit');
$_POST = ['update_class_book_set' => '1'];
bds_assert(perm_classify_request() === 'edit', 'perm_classify_request classifies update_class_book_set as edit');
$_SERVER['REQUEST_METHOD'] = $origMethod;
$_POST = $origPost;

$permTree = require $root . '/admin/inc/menu_permissions_tree.php';
$studentKeys = array_column($permTree['student']['children'] ?? [], 'key');
bds_assert(
    in_array('student_book_distribution', $studentKeys, true),
    'menu_permissions_tree.php registers student_book_distribution under student module'
);

$sidebarSrc = (string) file_get_contents($root . '/admin/sidebar.php');
bds_assert(
    str_contains($sidebarSrc, 'index.php?page=student_book_distribution'),
    'admin/sidebar.php links Book Distribution Sheet under Student Module'
);

$indexSrc = (string) file_get_contents($root . '/admin/index.php');
bds_assert(
    str_contains($indexSrc, "'student_book_distribution' => 'student_book_distribution.php'"),
    'admin/index.php whitelists student_book_distribution in page_map'
);

$demoSyncSrc = (string) file_get_contents($root . '/config/demo_sync.php');
bds_assert(
    str_contains($demoSyncSrc, "['config/book_distribution_helpers.php', 'bds_ensure_schema']"),
    'config/demo_sync.php registers bds_ensure_schema for demo database provisioning'
);

$pageSrc = (string) file_get_contents($root . '/admin/student_book_distribution.php');
bds_assert(
    str_contains($pageSrc, 'পিতার নাম')
    && str_contains($pageSrc, 'মাতার নাম')
    && str_contains($pageSrc, 'মোবাইল নম্বর')
    && str_contains($pageSrc, 'শ্রেণি ও শাখা')
    && str_contains($pageSrc, 'কয়টি বই নিল')
    && str_contains($pageSrc, 'কি কি বই বাকি আছে')
    && str_contains($pageSrc, 'bds-blank-print-mode')
    && str_contains($pageSrc, "export'] === 'csv'")
    && str_contains($pageSrc, 'bdsPayloadJson'),
    'admin/student_book_distribution.php includes Father Name, Mother Name, Mobile, Class, Books Taken, Pending Books, Blank/Filled Print, CSV export, and max_input_vars-safe JSON batch save'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: student_book_distribution_spec passed ({$passed} assertions).\n";
