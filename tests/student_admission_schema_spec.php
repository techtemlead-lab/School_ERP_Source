<?php
declare(strict_types=1);

/**
 * Regression spec for Student Admission page (admin/student_admission.php)
 * and additive legacy-safe schema helper (config/student_schema_helpers.php).
 *
 * Runs standalone in PHP CLI without external DB daemons or pdo_sqlite by using
 * a MySQL-simulating PDO harness that enforces:
 *  - MySQL 8.0 strict zero-date ('0000-00-00') & NOT NULL checks during MODIFY COLUMN
 *    unless sql_mode is relaxed and zero-dates/NULLs are normalized first!
 *  - ALTER TABLE ... ADD COLUMN ... AFTER <missing_col> failing unless retried
 *    without AFTER or checked against known columns!
 *  - Stripped legacy schemas missing academic_groups.class_id,
 *    institute_settings.admission_type, students.optional_subject_id,
 *    students.arabic_department, students.admission_result, students.is_current,
 *    academic_shifts.branch_id, academic_sections.branch_id!
 *  - Completely DDL-blocked mode (every CREATE/ALTER throws PDOException) where
 *    admin/student_admission.php STILL renders add, edit, and view modes cleanly!
 */

$passed = 0;
$failed = 0;

function sa_spec_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

require_once __DIR__ . '/../config/runtime.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/branch_scope.php';
require_once __DIR__ . '/../config/student_schema_helpers.php';

if (!function_exists('sec_log_activity')) {
    function sec_log_activity(PDO $pdo, string $module, string $action, string $details = ''): void {}
}

final class SaMockStmt extends PDOStatement
{
    private array $rows;
    private int $cursor = 0;
    /** @var null|callable */
    private $onExec;

    public function __construct(array $rows = [], ?callable $onExec = null)
    {
        $this->rows = array_values($rows);
        $this->onExec = $onExec;
    }

    public function execute(?array $params = null): bool
    {
        if ($this->onExec !== null) {
            $res = ($this->onExec)($params ?? []);
            if (is_array($res)) {
                $this->rows = array_values($res);
            }
        }
        $this->cursor = 0;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
        $row = $this->rows[$this->cursor++];
        if ($mode === PDO::FETCH_COLUMN) {
            return is_array($row) ? reset($row) : $row;
        }
        return $row;
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $rem = array_slice($this->rows, $this->cursor);
        $this->cursor = count($this->rows);
        if ($mode === PDO::FETCH_COLUMN) {
            $idx = isset($args[0]) ? (int) $args[0] : 0;
            $out = [];
            foreach ($rem as $r) {
                $vals = array_values((array) $r);
                $out[] = $vals[$idx] ?? null;
            }
            return $out;
        }
        if ($mode === PDO::FETCH_NUM) {
            return array_map(static fn($r) => array_values((array) $r), $rem);
        }
        return $rem;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
        $row = $this->rows[$this->cursor++];
        $vals = array_values((array) $row);
        return $vals[$column] ?? false;
    }
}

final class SaLegacyMysqlSimPdo extends PDO
{
    public bool $blockDdl = false;
    public string $sqlMode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
    /** @var array<string, array<string, array{Field:string,Type:string,Null:string,Default:mixed}>> */
    public array $schema = [];
    /** @var array<string, list<array<string, mixed>>> */
    public array $data = [];
    public array $executedSql = [];

    public function __construct(bool $blockDdl = false)
    {
        $this->blockDdl = $blockDdl;

        // Seed stripped legacy schema simulating restored cPanel/MariaDB dump on MySQL 8.0:
        // - students has ENUM('Active','Inactive') status, VARCHAR(5) NULL blood_group with NULL value, and '0000-00-00' dob!
        // - academic_groups lacks class_id!
        // - institute_settings lacks admission_type!
        // - academic_shifts & academic_sections lack branch_id!
        $this->schema = [
            'branches' => [
                'id'          => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'short_name'  => ['Field' => 'short_name', 'Type' => 'varchar(30)', 'Null' => 'NO', 'Default' => ''],
                'branch_name' => ['Field' => 'branch_name', 'Type' => 'varchar(200)', 'Null' => 'NO', 'Default' => ''],
                'status'      => ['Field' => 'status', 'Type' => "enum('Active','Inactive')", 'Null' => 'NO', 'Default' => 'Active'],
            ],
            'institute_settings' => [
                'id'             => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => 1],
                'institute_name' => ['Field' => 'institute_name', 'Type' => 'varchar(200)', 'Null' => 'NO', 'Default' => ''],
                'phone_number'   => ['Field' => 'phone_number', 'Type' => 'varchar(30)', 'Null' => 'YES', 'Default' => null],
                'email'          => ['Field' => 'email', 'Type' => 'varchar(150)', 'Null' => 'YES', 'Default' => null],
                'updated_at'     => ['Field' => 'updated_at', 'Type' => 'timestamp', 'Null' => 'NO', 'Default' => '0000-00-00 00:00:00'],
            ],
            'academic_sessions' => [
                'id'           => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'session_name' => ['Field' => 'session_name', 'Type' => 'varchar(50)', 'Null' => 'NO', 'Default' => ''],
            ],
            'academic_shifts' => [
                'id'         => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'shift_name' => ['Field' => 'shift_name', 'Type' => 'varchar(100)', 'Null' => 'NO', 'Default' => ''],
            ],
            'academic_classes' => [
                'id'         => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'class_name' => ['Field' => 'class_name', 'Type' => 'varchar(100)', 'Null' => 'NO', 'Default' => ''],
            ],
            'academic_sections' => [
                'id'           => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'section_name' => ['Field' => 'section_name', 'Type' => 'varchar(100)', 'Null' => 'NO', 'Default' => ''],
            ],
            'academic_groups' => [
                'id'         => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'group_name' => ['Field' => 'group_name', 'Type' => 'varchar(100)', 'Null' => 'NO', 'Default' => ''],
                'status'     => ['Field' => 'status', 'Type' => "enum('Active','Inactive')", 'Null' => 'NO', 'Default' => 'Active'],
            ],
            'academic_subjects' => [
                'id'           => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'subject_name' => ['Field' => 'subject_name', 'Type' => 'varchar(150)', 'Null' => 'NO', 'Default' => ''],
            ],
            'students' => [
                'id'                => ['Field' => 'id', 'Type' => 'int', 'Null' => 'NO', 'Default' => null],
                'session_id'        => ['Field' => 'session_id', 'Type' => 'int', 'Null' => 'YES', 'Default' => null],
                'shift_id'          => ['Field' => 'shift_id', 'Type' => 'int', 'Null' => 'YES', 'Default' => null],
                'class_id'          => ['Field' => 'class_id', 'Type' => 'int', 'Null' => 'YES', 'Default' => null],
                'section_id'        => ['Field' => 'section_id', 'Type' => 'int', 'Null' => 'YES', 'Default' => null],
                'student_id'        => ['Field' => 'student_id', 'Type' => 'varchar(50)', 'Null' => 'NO', 'Default' => ''],
                'roll_no'           => ['Field' => 'roll_no', 'Type' => 'varchar(20)', 'Null' => 'NO', 'Default' => ''],
                'name_en'           => ['Field' => 'name_en', 'Type' => 'varchar(150)', 'Null' => 'NO', 'Default' => ''],
                'dob'               => ['Field' => 'dob', 'Type' => 'date', 'Null' => 'NO', 'Default' => null],
                'gender'            => ['Field' => 'gender', 'Type' => 'varchar(10)', 'Null' => 'NO', 'Default' => 'Male'],
                'blood_group'       => ['Field' => 'blood_group', 'Type' => 'varchar(5)', 'Null' => 'YES', 'Default' => null],
                'religion'          => ['Field' => 'religion', 'Type' => 'varchar(30)', 'Null' => 'NO', 'Default' => 'Islam'],
                'present_address'   => ['Field' => 'present_address', 'Type' => 'text', 'Null' => 'NO', 'Default' => ''],
                'permanent_address' => ['Field' => 'permanent_address', 'Type' => 'text', 'Null' => 'NO', 'Default' => ''],
                'father_name'       => ['Field' => 'father_name', 'Type' => 'varchar(150)', 'Null' => 'NO', 'Default' => ''],
                'mother_name'       => ['Field' => 'mother_name', 'Type' => 'varchar(150)', 'Null' => 'NO', 'Default' => ''],
                'guardian_name'     => ['Field' => 'guardian_name', 'Type' => 'varchar(150)', 'Null' => 'NO', 'Default' => ''],
                'guardian_phone'    => ['Field' => 'guardian_phone', 'Type' => 'varchar(20)', 'Null' => 'NO', 'Default' => ''],
                'status'            => ['Field' => 'status', 'Type' => "enum('Active','Inactive')", 'Null' => 'NO', 'Default' => 'Active'],
                'branch_id'         => ['Field' => 'branch_id', 'Type' => 'int', 'Null' => 'YES', 'Default' => null],
                'created_at'        => ['Field' => 'created_at', 'Type' => 'timestamp', 'Null' => 'NO', 'Default' => null],
                'updated_at'        => ['Field' => 'updated_at', 'Type' => 'timestamp', 'Null' => 'NO', 'Default' => null],
            ],
        ];

        $this->data = [
            'branches'           => [['id' => 1, 'short_name' => 'MAIN', 'branch_name' => 'Taw Haa Zin Nurain Islamic School, Rangpur', 'status' => 'Active']],
            'institute_settings' => [['id' => 1, 'institute_name' => 'Taw Haa School', 'phone_number' => '01700000000', 'email' => 'info@tawhaaschool.com', 'updated_at' => '0000-00-00 00:00:00']],
            'academic_sessions'  => [['id' => 1, 'session_name' => '2026']],
            'academic_shifts'    => [['id' => 1, 'shift_name' => 'Morning']],
            'academic_classes'   => [['id' => 1, 'class_name' => 'Play']],
            'academic_sections'  => [['id' => 1, 'section_name' => 'A']],
            'academic_groups'    => [['id' => 1, 'group_name' => 'General', 'status' => 'Active']],
            'academic_subjects'  => [['id' => 1, 'subject_name' => 'Bangla']],
            'students'           => [[
                'id' => 1, 'session_id' => 1, 'shift_id' => 1, 'class_id' => 1, 'section_id' => 1,
                'student_id' => '2601001', 'roll_no' => '1', 'name_en' => 'Junaena Nur Jafrin',
                'dob' => '0000-00-00', 'gender' => 'Female', 'blood_group' => null, 'religion' => 'Islam',
                'present_address' => 'Rangpur', 'permanent_address' => 'Rangpur',
                'father_name' => 'Father', 'mother_name' => 'Mother',
                'guardian_name' => 'Father', 'guardian_phone' => '01700000001',
                'status' => 'Active', 'branch_id' => 1,
                'created_at' => '0000-00-00 00:00:00', 'updated_at' => '0000-00-00 00:00:00',
            ]],
        ];
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }

    public function quote(string $string, int $type = PDO::PARAM_STR): string
    {
        return "'" . str_replace("'", "''", $string) . "'";
    }

    private function isStrictZeroDate(): bool
    {
        return stripos($this->sqlMode, 'NO_ZERO_DATE') !== false && stripos($this->sqlMode, 'STRICT_') !== false;
    }

    private function assertSelectColumnsExist(string $table, string $sql): void
    {
        if (!isset($this->schema[$table])) {
            throw new PDOException("SQLSTATE[42S02]: Base table or view not found: 1146 Table '{$table}' doesn't exist");
        }
        $cols = $this->schema[$table];
        foreach (['class_id', 'has_group', 'rank', 'branch_id', 'admission_type', 'optional_subject_id', 'group_id', 'subject_type', 'subject_code', 'category', 'is_current_session'] as $checkCol) {
            if (preg_match('/\b' . preg_quote($checkCol, '/') . '\b/i', $sql) && !preg_match('/\bAS\s+' . preg_quote($checkCol, '/') . '\b/i', $sql)) {
                // Only enforce when query directly targets this single table without JOIN
                if (stripos($sql, 'JOIN') === false && !isset($cols[$checkCol])) {
                    throw new PDOException("SQLSTATE[42S22]: Column not found: 1054 Unknown column '{$checkCol}' in '{$table}' ({$sql})");
                }
            }
        }
    }

    public function exec(string $statement): int|false
    {
        $sql = trim($statement);
        $this->executedSql[] = $sql;

        if (preg_match("/^SET\s+SESSION\s+sql_mode\s*=\s*'(.*)'$/is", $sql, $m)) {
            $this->sqlMode = str_replace("''", "'", $m[1]);
            return 0;
        }

        if ($this->blockDdl && preg_match('/^(ALTER|CREATE|DROP)\b/i', $sql)) {
            throw new PDOException('SQLSTATE[42000]: DDL command denied to user');
        }

        if (preg_match('/^CREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`?([a-zA-Z0-9_]+)`?\s*\((.*)\)/is', $sql, $m)) {
            $tbl = $m[1];
            if (!isset($this->schema[$tbl])) {
                $this->schema[$tbl] = [];
                $this->data[$tbl] = [];
                foreach (explode("\n", $m[2]) as $line) {
                    $line = trim($line, " \t\r\n,");
                    if ($line === '' || preg_match('/^(PRIMARY|UNIQUE|KEY|INDEX|FOREIGN|CONSTRAINT)\b/i', $line)) {
                        continue;
                    }
                    if (preg_match('/^`?([a-zA-Z0-9_]+)`?\s+([A-Za-z0-9_(),\'\s]+)/', $line, $cm)) {
                        $c = $cm[1];
                        $this->schema[$tbl][$c] = [
                            'Field'   => $c,
                            'Type'    => trim(explode(' ', trim($cm[2]))[0]),
                            'Null'    => stripos($line, 'NOT NULL') !== false ? 'NO' : 'YES',
                            'Default' => null,
                        ];
                    }
                }
            }
            return 0;
        }

        if (preg_match("/^UPDATE\s+students\s+SET\s+dob\s*=\s*NULL/i", $sql)) {
            foreach ($this->data['students'] as &$r) {
                if (($r['dob'] ?? null) === '0000-00-00') {
                    $r['dob'] = null;
                }
            }
            return 1;
        }
        if (preg_match("/^UPDATE\s+students\s+SET\s+`?(created_at|updated_at)`?\s*=\s*CURRENT_TIMESTAMP/i", $sql, $m)) {
            $col = $m[1];
            foreach ($this->data['students'] as &$r) {
                if (str_starts_with((string) ($r[$col] ?? ''), '0000-00-00')) {
                    $r[$col] = '2026-12-28 12:00:00';
                }
            }
            return 1;
        }
        if (preg_match("/^UPDATE\s+students\s+SET\s+blood_group\s*=\s*''\s+WHERE\s+blood_group\s+IS\s+NULL/i", $sql)) {
            foreach ($this->data['students'] as &$r) {
                if (($r['blood_group'] ?? null) === null) {
                    $r['blood_group'] = '';
                }
            }
            return 1;
        }
        if (preg_match("/^UPDATE\s+/i", $sql)) {
            return 0;
        }

        if (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+MODIFY\s+COLUMN\s+`?([a-zA-Z0-9_]+)`?\s+(.+)$/is', $sql, $m)) {
            $tbl = $m[1];
            $col = $m[2];
            $def = trim($m[3]);
            // Simulate strict MySQL 8.0 ALGORITHM=COPY failure if zero-dates or NULLs violate strict mode!
            if ($tbl === 'students' && $this->isStrictZeroDate()) {
                foreach ($this->data['students'] as $r) {
                    if (($r['dob'] ?? null) === '0000-00-00' || ($r['created_at'] ?? '') === '0000-00-00 00:00:00') {
                        throw new PDOException("SQLSTATE[22007]: Invalid datetime format: 1292 Incorrect date value: '0000-00-00'");
                    }
                }
            }
            if ($tbl === 'students' && stripos($def, 'NOT NULL') !== false) {
                foreach ($this->data['students'] as $r) {
                    if (($r[$col] ?? null) === null) {
                        throw new PDOException("SQLSTATE[22004]: Invalid use of null value: 1138 Invalid use of NULL value for {$col}");
                    }
                }
            }
            $this->schema[$tbl][$col] = [
                'Field'   => $col,
                'Type'    => trim(explode(' ', $def)[0]),
                'Null'    => stripos($def, 'NOT NULL') !== false ? 'NO' : 'YES',
                'Default' => null,
            ];
            return 0;
        }

        if (preg_match('/^ALTER\s+TABLE\s+`?([a-zA-Z0-9_]+)`?\s+ADD\s+COLUMN\s+`?([a-zA-Z0-9_]+)`?\s+(.+)$/is', $sql, $m)) {
            $tbl = $m[1];
            $col = $m[2];
            $def = trim($m[3]);
            if (preg_match('/\s+AFTER\s+`?([a-zA-Z0-9_]+)`?$/i', $def, $am)) {
                $afterCol = $am[1];
                if (!isset($this->schema[$tbl][$afterCol])) {
                    throw new PDOException("SQLSTATE[42S22]: Unknown column '{$afterCol}' in '{$tbl}'");
                }
            }
            $this->schema[$tbl][$col] = [
                'Field'   => $col,
                'Type'    => trim(explode(' ', $def)[0]),
                'Null'    => stripos($def, 'NOT NULL') !== false ? 'NO' : 'YES',
                'Default' => null,
            ];
            foreach ($this->data[$tbl] as &$r) {
                if (!array_key_exists($col, $r)) {
                    $r[$col] = ($col === 'admission_type') ? 'General' : (($col === 'status') ? 'Active' : null);
                }
            }
            return 0;
        }

        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $stmt = $this->prepare($query);
        $stmt->execute();
        return $stmt;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $sql = trim($query);
        return new SaMockStmt([], function (array $params) use ($sql): array {
            if (preg_match('/SELECT\s+@@SESSION\.sql_mode/i', $sql)) {
                return [['sql_mode' => $this->sqlMode]];
            }
            if (preg_match('/FROM\s+information_schema\.TABLES/i', $sql)) {
                $tbl = (string) ($params[0] ?? '');
                return isset($this->schema[$tbl]) ? [['1' => 1]] : [];
            }
            if (preg_match('/^SHOW\s+TABLES\s+LIKE\s+\'([^\']+)\'/i', $sql, $m)) {
                return isset($this->schema[$m[1]]) ? [[$m[1]]] : [];
            }
            if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+`?([a-zA-Z0-9_]+)`?(?:\s+LIKE\s+\'([^\']+)\')?/i', $sql, $m)) {
                $tbl = $m[1];
                if (!isset($this->schema[$tbl])) {
                    throw new PDOException("Table '{$tbl}' doesn't exist");
                }
                if (!empty($m[2])) {
                    return isset($this->schema[$tbl][$m[2]]) ? [$this->schema[$tbl][$m[2]]] : [];
                }
                return array_values($this->schema[$tbl]);
            }
            if (preg_match('/FROM\s+branches\b/i', $sql)) {
                if (stripos($sql, 'COUNT(*)') !== false) {
                    return [['cnt' => count($this->data['branches'])]];
                }
                return $this->data['branches'];
            }
            if (preg_match('/FROM\s+institute_settings\b/i', $sql)) {
                $this->assertSelectColumnsExist('institute_settings', $sql);
                return $this->data['institute_settings'];
            }
            if (preg_match('/FROM\s+academic_sessions\b/i', $sql)) {
                $this->assertSelectColumnsExist('academic_sessions', $sql);
                return $this->data['academic_sessions'];
            }
            if (preg_match('/FROM\s+academic_shifts\b/i', $sql)) {
                $this->assertSelectColumnsExist('academic_shifts', $sql);
                return $this->data['academic_shifts'];
            }
            if (preg_match('/FROM\s+academic_classes\b/i', $sql)) {
                $this->assertSelectColumnsExist('academic_classes', $sql);
                return $this->data['academic_classes'];
            }
            if (preg_match('/FROM\s+academic_sections\b/i', $sql)) {
                $this->assertSelectColumnsExist('academic_sections', $sql);
                return $this->data['academic_sections'];
            }
            if (preg_match('/FROM\s+academic_groups\b/i', $sql)) {
                $this->assertSelectColumnsExist('academic_groups', $sql);
                return $this->data['academic_groups'];
            }
            if (preg_match('/FROM\s+academic_subjects\b/i', $sql)) {
                $this->assertSelectColumnsExist('academic_subjects', $sql);
                return [];
            }
            if (preg_match('/FROM\s+scholarship_types\b/i', $sql)) {
                $this->assertSelectColumnsExist('scholarship_types', $sql);
                return $this->data['scholarship_types'] ?? [];
            }
            if (preg_match('/FROM\s+scholarship_awards\b/i', $sql)) {
                if (!isset($this->schema['scholarship_awards'])) {
                    throw new PDOException("Table 'scholarship_awards' doesn't exist");
                }
                return [];
            }
            if (preg_match('/FROM\s+finance_admission_fee_settings\b/i', $sql)) {
                $this->assertSelectColumnsExist('finance_admission_fee_settings', $sql);
                return [];
            }
            if (preg_match('/SELECT\s+1\s+FROM\s+students\s+WHERE\s+id\s*=\s*\?/i', $sql)) {
                return [['1' => 1]];
            }
            if (preg_match('/SELECT\s+DISTINCT\s+TRIM\(arabic_class\)\s+FROM\s+students/i', $sql)) {
                $this->assertSelectColumnsExist('students', $sql);
                return [];
            }
            if (preg_match('/FROM\s+students\b/i', $sql)) {
                $row = $this->data['students'][0];
                if (stripos($sql, 'LEFT JOIN') !== false) {
                    $row['session_name'] = '2026';
                    $row['medium_name'] = null;
                    $row['shift_name'] = 'Morning';
                    $row['class_name'] = 'Play';
                    $row['section_name'] = 'A';
                    $row['group_name'] = null;
                    $row['optional_subject_name'] = null;
                    $row['prev_class_name'] = null;
                }
                return [$row];
            }
            return [];
        });
    }
}

function sa_render_page(PDO $pdo, array $get): string
{
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_HOST'] = 'tawhaaschool.com';
    $_GET = $get;
    $_POST = [];
    $_SESSION['admin_logged'] = true;
    $_SESSION['admin_user'] = 'tawhaa';
    $_SESSION['is_super_admin'] = true;
    $_SESSION['active_branch_id'] = 1;
    $_SESSION['csrf_token'] = 'test_csrf_token_1234567890';

    ob_start();
    try {
        include __DIR__ . '/../admin/student_admission.php';
    } finally {
        $html = (string) ob_get_clean();
    }
    return $html;
}

// --- Case 1: Self-healing migration runs on strict MySQL 8.0 with legacy zero-dates & NULL blood_group ---
$pdo1 = new SaLegacyMysqlSimPdo(false);
$origMode = $pdo1->sqlMode;
$htmlAdd1 = sa_render_page($pdo1, ['page' => 'student_admission']);
sa_spec_assert(strpos($htmlAdd1, 'id="studentForm"') !== false, 'Add form renders after self-healing strict MySQL 8.0 legacy zero-date + NULL blood_group schema');
sa_spec_assert($pdo1->sqlMode === $origMode, 'Strict MySQL SESSION sql_mode is restored after schema migration');
sa_spec_assert($pdo1->data['students'][0]['dob'] === null, "Legacy '0000-00-00' student dob normalized to NULL");
sa_spec_assert($pdo1->data['students'][0]['blood_group'] === '', 'Legacy NULL student blood_group normalized safely before VARCHAR(10) NOT NULL');
sa_spec_assert(isset($pdo1->schema['students']['optional_subject_id']), 'students.optional_subject_id added');
sa_spec_assert(isset($pdo1->schema['students']['arabic_department']), 'students.arabic_department added');
sa_spec_assert(isset($pdo1->schema['students']['admission_result']), 'students.admission_result added');
sa_spec_assert(isset($pdo1->schema['students']['is_current']), 'students.is_current added');
sa_spec_assert(isset($pdo1->schema['institute_settings']['admission_type']), 'institute_settings.admission_type added');
sa_spec_assert(isset($pdo1->schema['academic_groups']['class_id']), 'academic_groups.class_id added');
sa_spec_assert(isset($pdo1->schema['academic_shifts']['branch_id']), 'academic_shifts.branch_id added');
sa_spec_assert(isset($pdo1->schema['academic_sections']['branch_id']), 'academic_sections.branch_id added');
sa_spec_assert(isset($pdo1->schema['scholarship_types']['category']), 'scholarship_types table and category column ensured');
sa_spec_assert(isset($pdo1->schema['finance_admission_fee_settings']['status']), 'finance_admission_fee_settings table ensured');

$htmlEdit1 = sa_render_page($pdo1, ['page' => 'student_admission', 'view' => 'edit', 'id' => '1']);
sa_spec_assert(strpos($htmlEdit1, 'Junaena Nur Jafrin') !== false, 'Edit form loads existing student cleanly');

$htmlView1 = sa_render_page($pdo1, ['page' => 'student_admission', 'view' => 'view', 'id' => '1']);
sa_spec_assert(strpos($htmlView1, 'Junaena Nur Jafrin') !== false && strpos($htmlView1, 'Personal Information') !== false, 'View profile renders existing student cleanly');

// --- Case 2: DDL completely blocked (every CREATE/ALTER throws PDOException) ---
$pdo2 = new SaLegacyMysqlSimPdo(true);
$htmlAdd2 = sa_render_page($pdo2, ['page' => 'student_admission']);
sa_spec_assert(strpos($htmlAdd2, 'id="studentForm"') !== false, 'Add form renders without throwing even when DDL is completely blocked on legacy schema');

$htmlEdit2 = sa_render_page($pdo2, ['page' => 'student_admission', 'view' => 'edit', 'id' => '1']);
sa_spec_assert(strpos($htmlEdit2, 'Junaena Nur Jafrin') !== false, 'Edit form renders without throwing even when DDL is completely blocked on legacy schema');

$htmlView2 = sa_render_page($pdo2, ['page' => 'student_admission', 'view' => 'view', 'id' => '1']);
sa_spec_assert(strpos($htmlView2, 'Junaena Nur Jafrin') !== false, 'View profile renders without throwing even when DDL is completely blocked on legacy schema');

// --- Case 3: Unknown blood group option & native unclipped dropdown contract across all forms ---
sa_spec_assert(
    strpos($htmlAdd1, '<option value="Unknown"') !== false && strpos($htmlAdd1, 'name="blood_group" data-ss="off"') !== false,
    'admin/student_admission.php renders unclipped Unknown blood group option'
);
foreach ([
    'admission_form.php',
    'admin/student_admission.php',
    'admin/student_bulk_edit.php',
    'admin/student_search.php',
    'admin/promo_send_sms.php',
    'admin/hr_employee_add.php',
    'admin/hr_employee_search.php',
    'teacher/hr_update_info.php',
] as $bgFile) {
    $bgSrc = (string) file_get_contents(__DIR__ . '/../' . $bgFile);
    sa_spec_assert(strpos($bgSrc, "'Unknown'") !== false, "{$bgFile} includes 'Unknown' in blood group options");
}
$ssSrc = (string) file_get_contents(__DIR__ . '/../config/searchable_select.php');
sa_spec_assert(strpos($ssSrc, 'max-height:360px') !== false, 'searchable_select.php uses 360px list max-height so 10-option lists never clip Unknown');

// --- Case 4: EMIS No. schema + Notice ticker label contract ---
sa_spec_assert(isset($pdo1->schema['institute_settings']['emis_no']), 'institute_settings.emis_no column ensured');
$instSrc = (string) file_get_contents(__DIR__ . '/../admin/institute.php');
sa_spec_assert(strpos($instSrc, 'name="emis_no"') !== false, 'admin/institute.php exposes EMIS No. input field');
require_once __DIR__ . '/../config/lang.php';
$dict = site_i18n_dictionary();
sa_spec_assert(
    ($dict['breaking_news_label']['bn'] ?? '') === 'নোটিশ'
    && ($dict['breaking_news_label']['en'] ?? '') === 'Notice'
    && ($dict['emis_label']['en'] ?? '') === 'EMIS',
    'config/lang.php sets Notice / নোটিশ ticker label and EMIS label'
);
$hdrStdSrc = (string) file_get_contents(__DIR__ . '/../templates/shells/header_standard.php');
$homeStdSrc = (string) file_get_contents(__DIR__ . '/../templates/home_standard.php');
sa_spec_assert(
    strpos($hdrStdSrc, "t('emis_label')") !== false && strpos($homeStdSrc, "t('emis_label')") !== false,
    'Standard website header and sub-ribbon render EMIS alongside EIIN'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
