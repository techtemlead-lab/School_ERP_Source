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

$acadUpdSrc = (string) file_get_contents($root . '/config/academic_update_schema.php');
bds_assert(
    str_contains($acadUpdSrc, 'bds_ensure_schema($pdo, true)'),
    'config/academic_update_schema.php runs bds_ensure_schema($pdo, true) across multi-DB demo_worker & migrate_production'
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

// -------------------------------------------------------------------------
// 6. End-to-End Live Page Execution Test (include admin/student_book_distribution.php)
// -------------------------------------------------------------------------
require_once $root . '/config/csrf.php';
require_once $root . '/config/branch_scope.php';

final class BdsE2EStmt extends PDOStatement
{
    private array $rows;
    private int $idx = 0;
    /** @var callable|null */
    private $onExec;

    public function __construct(array $rows = [], ?callable $onExec = null)
    {
        $this->rows   = array_values($rows);
        $this->onExec = $onExec;
    }

    public function execute(?array $params = null): bool
    {
        if ($this->onExec !== null) {
            $res = ($this->onExec)($params ?? []);
            if (is_array($res)) {
                $this->rows = array_values($res);
                $this->idx  = 0;
            }
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        return $this->rows[$this->idx++];
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        $row = $this->rows[$this->idx++];
        if (!is_array($row)) {
            return $row;
        }
        $vals = array_values($row);
        return $vals[$column] ?? false;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        if ($mode === PDO::FETCH_COLUMN) {
            $colIdx = isset($args[0]) ? (int) $args[0] : 0;
            return array_map(static function ($r) use ($colIdx) {
                if (!is_array($r)) return $r;
                $v = array_values($r);
                return $v[$colIdx] ?? null;
            }, $this->rows);
        }
        return $this->rows;
    }
}

final class BdsE2EPdo extends PDO
{
    public bool $hasBdsTable = true;
    public array $classConfigs = [];
    public array $distributions = [];
    private bool $inTx = false;

    public function __construct()
    {
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }

    public function beginTransaction(): bool
    {
        $this->inTx = true;
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function commit(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function rollBack(): bool
    {
        $this->inTx = false;
        return true;
    }

    public function quote(string $string, int $type = PDO::PARAM_STR): string
    {
        return "'" . addslashes($string) . "'";
    }

    public function exec(string $statement): int|false
    {
        return 0;
    }

    private function sampleStudents(): array
    {
        $d101 = $this->distributions[101] ?? null;
        $d102 = $this->distributions[102] ?? null;
        return [
            [
                'id'                   => 101,
                'branch_id'            => 1,
                'session_id'           => 2,
                'class_id'             => 3,
                'shift_id'             => 1,
                'section_id'           => 1,
                'group_id'             => null,
                'student_id'           => '2602022',
                'roll_no'              => '1',
                'name_en'              => 'Md. Abdullah Al Mouin',
                'name_bn'              => 'মোঃ আব্দুল্লাহ আল মঈন',
                'gender'               => 'Male',
                'dob'                  => '2020-05-10',
                'blood_group'          => 'Unknown',
                'father_name'          => 'Md. Fozley Rabbi',
                'mother_name'          => 'Mst. Mitu Akter',
                'guardian_phone'       => '০১৭৯৩৭১০৯৭২',
                'mobile'               => '',
                'father_phone'         => '+8801793710972',
                'mother_phone'         => '01811223344',
                'present_address'      => 'Jummapara, Rangpur',
                'session_name'         => '2027',
                'class_name'           => 'KG',
                'shift_name'           => 'Morning',
                'section_name'         => 'A',
                'group_name'           => null,
                'is_old_student'       => 1,
                'bds_id'               => ($this->hasBdsTable && $d101) ? 1 : null,
                'saved_total_books'    => ($this->hasBdsTable && $d101) ? $d101['total_books'] : 0,
                'saved_books_received' => ($this->hasBdsTable && $d101) ? $d101['books_received'] : 0,
                'received_books_list'  => null,
                'pending_books'        => ($this->hasBdsTable && $d101) ? $d101['pending_books'] : null,
                'saved_status'         => ($this->hasBdsTable && $d101) ? $d101['status'] : null,
                'distribution_date'    => ($this->hasBdsTable && $d101) ? $d101['date'] : null,
                'receiver_name_sign'   => null,
                'remarks'              => ($this->hasBdsTable && $d101) ? $d101['remarks'] : null,
            ],
            [
                'id'                   => 102,
                'branch_id'            => 1,
                'session_id'           => 2,
                'class_id'             => 3,
                'shift_id'             => 1,
                'section_id'           => 1,
                'group_id'             => null,
                'student_id'           => '2701005',
                'roll_no'              => '2',
                'name_en'              => 'Junaena Nur Jafrin',
                'name_bn'              => 'জুনাইনা নূর জাফরিন',
                'gender'               => 'Female',
                'dob'                  => '2020-08-15',
                'blood_group'          => 'O+',
                'father_name'          => 'Md. Nur Islam',
                'mother_name'          => 'Mst. Jannat Begum',
                'guardian_phone'       => '01911223344',
                'mobile'               => '',
                'father_phone'         => '',
                'mother_phone'         => '',
                'present_address'      => 'Sadar, Rangpur',
                'session_name'         => '2027',
                'class_name'           => 'KG',
                'shift_name'           => 'Morning',
                'section_name'         => 'A',
                'group_name'           => null,
                'is_old_student'       => 0,
                'bds_id'               => ($this->hasBdsTable && $d102) ? 2 : null,
                'saved_total_books'    => ($this->hasBdsTable && $d102) ? $d102['total_books'] : 0,
                'saved_books_received' => ($this->hasBdsTable && $d102) ? $d102['books_received'] : 0,
                'received_books_list'  => null,
                'pending_books'        => ($this->hasBdsTable && $d102) ? $d102['pending_books'] : null,
                'saved_status'         => ($this->hasBdsTable && $d102) ? $d102['status'] : null,
                'distribution_date'    => ($this->hasBdsTable && $d102) ? $d102['date'] : null,
                'receiver_name_sign'   => null,
                'remarks'              => ($this->hasBdsTable && $d102) ? $d102['remarks'] : null,
            ],
        ];
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query, '@@SESSION.sql_mode')) {
            return new BdsE2EStmt([['m' => '']]);
        }
        if (str_contains($query, 'SHOW COLUMNS FROM `students`') || str_contains($query, 'SHOW COLUMNS FROM students')) {
            $cols = ['id','branch_id','session_id','class_id','shift_id','section_id','group_id','student_id','roll_no','name_en','name_bn','gender','dob','blood_group','father_name','mother_name','guardian_phone','mobile','father_phone','mother_phone','present_address','promoted_from_id','is_current','status'];
            return new BdsE2EStmt(array_map(static fn($c) => ['Field' => $c, 'Type' => 'varchar(150)', 'Null' => 'YES'], $cols));
        }
        if (str_contains($query, 'SHOW COLUMNS FROM')) {
            return new BdsE2EStmt([['Field' => 'id', 'Type' => 'int', 'Null' => 'NO']]);
        }
        if (str_contains($query, 'FROM academic_sessions')) {
            return new BdsE2EStmt([['id' => 2, 'session_name' => '2027', 'is_current_session' => 1]]);
        }
        if (str_contains($query, 'FROM academic_classes')) {
            return new BdsE2EStmt([['id' => 3, 'class_name' => 'KG', 'has_group' => 0, 'rank' => 3]]);
        }
        if (str_contains($query, 'FROM academic_groups')) {
            return new BdsE2EStmt([]);
        }
        if (str_contains($query, 'FROM academic_subjects')) {
            return new BdsE2EStmt([
                ['class_id' => 3, 'subject_name' => 'বাংলা'],
                ['class_id' => 3, 'subject_name' => 'ইংরেজি'],
                ['class_id' => 3, 'subject_name' => 'গণিত'],
                ['class_id' => 3, 'subject_name' => 'আরবি'],
            ]);
        }
        if (str_contains($query, 'FROM institute_settings')) {
            return new BdsE2EStmt([['id' => 1, 'institute_name' => 'Taw Haa Zin Nurain Islamic School, Rangpur', 'address' => 'Rangpur', 'phone_number' => '01779802912']]);
        }
        if (str_contains($query, 'FROM branches')) {
            return new BdsE2EStmt([['id' => 1, 'branch_name' => 'Main Campus', 'address' => 'Jummapara', 'city' => 'Rangpur', 'phone' => '01779802912']]);
        }
        return new BdsE2EStmt([]);
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'information_schema.TABLES')) {
            return new BdsE2EStmt([], function (array $p): array {
                $tbl = (string) ($p[0] ?? '');
                if ($tbl === 'student_book_distributions' && !$this->hasBdsTable) {
                    return [];
                }
                return [['1' => 1]];
            });
        }
        if (str_contains($query, 'FROM branches WHERE id')) {
            return new BdsE2EStmt([['id' => 1, 'branch_name' => 'Main Campus', 'address' => 'Jummapara', 'city' => 'Rangpur', 'phone' => '01779802912']]);
        }
        if (str_contains($query, 'FROM academic_shifts')) {
            return new BdsE2EStmt([['id' => 1, 'shift_name' => 'Morning']]);
        }
        if (str_contains($query, 'FROM academic_sections')) {
            return new BdsE2EStmt([['id' => 1, 'section_name' => 'A', 'class_id' => 3, 'class_name' => 'KG']]);
        }
        if (str_contains($query, 'SELECT id FROM class_book_set_configs')) {
            return new BdsE2EStmt([], function (array $p): array {
                $key = ((int) ($p[0] ?? 0)) . ':' . ((int) ($p[1] ?? 0));
                return isset($this->classConfigs[$key]) ? [['id' => 1]] : [];
            });
        }
        if (str_contains($query, 'INSERT INTO class_book_set_configs')) {
            return new BdsE2EStmt([], function (array $p): array {
                $key = ((int) $p[1]) . ':' . ((int) $p[2]);
                $this->classConfigs[$key] = ['class_id' => (int) $p[2], 'session_id' => (int) $p[1], 'total_books' => (int) $p[3], 'book_names_csv' => (string) $p[4]];
                return [];
            });
        }
        if (str_contains($query, 'UPDATE class_book_set_configs')) {
            return new BdsE2EStmt([], function (array $p): array {
                foreach ($this->classConfigs as $k => $v) {
                    $this->classConfigs[$k]['total_books']    = (int) $p[1];
                    $this->classConfigs[$k]['book_names_csv'] = (string) $p[2];
                }
                return [];
            });
        }
        if (str_contains($query, 'FROM class_book_set_configs')) {
            return new BdsE2EStmt([], fn(): array => array_values($this->classConfigs));
        }
        if (str_contains($query, 'SELECT branch_id FROM students WHERE id') || str_contains($query, 'SELECT id, session_id, class_id, branch_id FROM students')) {
            return new BdsE2EStmt([], function (array $p): array {
                $sid = (int) ($p[0] ?? 0);
                return in_array($sid, [101, 102], true)
                    ? [['id' => $sid, 'session_id' => 2, 'class_id' => 3, 'branch_id' => 1]]
                    : [];
            });
        }
        if (str_contains($query, 'SELECT id FROM student_book_distributions')) {
            return new BdsE2EStmt([], function (array $p): array {
                $sid = (int) ($p[0] ?? 0);
                return isset($this->distributions[$sid]) ? [['id' => $sid]] : [];
            });
        }
        if (str_contains($query, 'INSERT INTO student_book_distributions')) {
            return new BdsE2EStmt([], function (array $p): array {
                $sid = (int) $p[3];
                $this->distributions[$sid] = [
                    'total_books'    => (int) $p[4],
                    'books_received' => (int) $p[5],
                    'pending_books'  => $p[7],
                    'status'         => (string) $p[8],
                    'date'           => $p[9],
                    'remarks'        => $p[11],
                ];
                return [];
            });
        }
        if (str_contains($query, 'UPDATE student_book_distributions')) {
            return new BdsE2EStmt([], function (array $p): array {
                $sid = (int) $p[11];
                $this->distributions[$sid] = [
                    'total_books'    => (int) $p[2],
                    'books_received' => (int) $p[3],
                    'pending_books'  => $p[5],
                    'status'         => (string) $p[6],
                    'date'           => $p[7],
                    'remarks'        => $p[9],
                ];
                return [];
            });
        }
        if (str_contains($query, 'FROM students')) {
            if (!$this->hasBdsTable && str_contains($query, 'student_book_distributions')) {
                throw new PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table 'student_book_distributions' doesn't exist");
            }
            return new BdsE2EStmt([], fn(): array => $this->sampleStudents());
        }
        return new BdsE2EStmt([]);
    }
}

$pdo = new BdsE2EPdo();
bds_ensure_schema($pdo);

// Test class book config save + upsert
$cfgOk = bds_save_class_book_config($pdo, 2, 3, 6, 'বাংলা, ইংরেজি, গণিত, আরবি, সাধারণ জ্ঞান, ড্রয়িং', 'tawhaa');
bds_assert($cfgOk === true, 'bds_save_class_book_config inserts class book config cleanly');
$cfgOk2 = bds_save_class_book_config($pdo, 2, 3, 7, 'বাংলা, ইংরেজি, গণিত, আরবি, সাধারণ জ্ঞান, ড্রয়িং, হাদিস', 'tawhaa');
$loadedCfg = bds_get_class_book_configs($pdo, 2);
bds_assert($cfgOk2 === true && ($loadedCfg[3]['total_books'] ?? 0) === 7 && count($loadedCfg[3]['book_names'] ?? []) === 7, 'bds_save_class_book_config updates existing class book config idempotently');

// Test student distribution save + upsert
$_SESSION['admin_logged'] = true;
$_SESSION['is_super_admin'] = true;
$_SESSION['admin_user'] = 'tawhaa';
$_SESSION['active_branch_id'] = 1;

$savedCnt = bds_save_distribution_rows($pdo, 2, [
    101 => ['total_books' => 7, 'books_received' => 5, 'pending_books' => 'গণিত, হাদিস', 'remarks' => 'বাবা গ্রহণ করেছেন'],
    102 => ['total_books' => 7, 'books_received' => 7, 'pending_books' => '', 'remarks' => 'সব বই পেয়েছে'],
], 'tawhaa');
bds_assert($savedCnt === 2, 'bds_save_distribution_rows saves 2 student rows cleanly');

$savedCntUpd = bds_save_distribution_rows($pdo, 2, [
    101 => ['total_books' => 7, 'books_received' => 6, 'pending_books' => 'গণিত', 'remarks' => 'হাদিস দেওয়া হয়েছে'],
], 'tawhaa');
bds_assert($savedCntUpd === 1 && ($pdo->distributions[101]['books_received'] ?? 0) === 6, 'bds_save_distribution_rows updates existing student row idempotently');

// Execute actual admin/student_book_distribution.php GET render end-to-end!
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['page' => 'student_book_distribution', 'f_session' => '2', 'f_class' => '3', 'f_extra_cols' => '1'];
ob_start();
include $root . '/admin/student_book_distribution.php';
$renderedHtml = (string) ob_get_clean();

bds_assert(
    str_contains($renderedHtml, 'Md. Abdullah Al Mouin')
    && str_contains($renderedHtml, 'Md. Fozley Rabbi')
    && str_contains($renderedHtml, 'Mst. Mitu Akter')
    && str_contains($renderedHtml, '01793710972')
    && str_contains($renderedHtml, 'গণিত')
    && str_contains($renderedHtml, 'Junaena Nur Jafrin'),
    'Live include of admin/student_book_distribution.php renders student info, father/mother name, normalized phone, and pending books without any exception'
);

// Filter by Partial status
$_GET = ['page' => 'student_book_distribution', 'f_session' => '2', 'f_book_status' => 'Partial'];
ob_start();
include $root . '/admin/student_book_distribution.php';
$filteredHtml = (string) ob_get_clean();
bds_assert(
    str_contains($filteredHtml, 'Md. Abdullah Al Mouin') && !str_contains($filteredHtml, 'Junaena Nur Jafrin'),
    'Filtering by Partial status isolates only the student with pending books'
);

// Defense-in-depth test: simulate unmigrated DB ($pdo->hasBdsTable = false) where referencing student_book_distributions throws 1146!
$pdo->hasBdsTable = false;
$_GET = ['page' => 'student_book_distribution', 'f_session' => '2', 'f_search' => 'Abdullah'];
ob_start();
include $root . '/admin/student_book_distribution.php';
$fallbackHtml = (string) ob_get_clean();
bds_assert(
    str_contains($fallbackHtml, 'Md. Abdullah Al Mouin'),
    'Page renders gracefully without SQL 1146 exception even if student_book_distributions table does not exist yet'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: student_book_distribution_spec passed ({$passed} assertions).\n";
