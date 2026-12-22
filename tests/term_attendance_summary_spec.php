<?php
declare(strict_types=1);

/**
 * tests/term_attendance_summary_spec.php
 * -------------------------------------------------------------------------
 * Black-box acceptance & regression suite for Hybrid Auto + Manual Report Card
 * Attendance (Working Days manual override, Term Attendance Summary resolution
 * priority, Multi-Term Sheet, Public Transcript, Bulk PDF Export, and static
 * routing/permission/integration contracts).
 *
 * Runs standalone in PHP CLI without an external MySQL daemon or network calls
 * using an in-memory PDO test harness (compatible with environments lacking
 * pdo_sqlite).
 */

require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/public_result_helpers.php';

final class TasMockStmt extends PDOStatement
{
    private array $rows;
    private int $cursor = 0;

    public function __construct(array $rows = [])
    {
        $this->rows = array_values($rows);
    }

    public function execute(?array $params = null): bool
    {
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
            $colIdx = isset($args[0]) ? (int) $args[0] : 0;
            $out = [];
            foreach ($rem as $r) {
                $vals = array_values((array) $r);
                $out[] = $vals[$colIdx] ?? null;
            }
            return $out;
        }
        return $rem;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
        $vals = array_values((array) $this->rows[$this->cursor++]);
        return $vals[$column] ?? false;
    }

    public function rowCount(): int
    {
        return count($this->rows);
    }
}

final class TasInMemoryPDO extends PDO
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $tables = [];
    /** @var array<string, array<int, array{Field: string, Null: string}>> */
    public array $columnMeta = [];
    /** @var list<string> */
    public array $executedDdl = [];
    public int $lastRowCount = 0;
    private int $lastInsertIdVal = 0;
    private bool $inTx = false;

    public function __construct()
    {
        $defaults = [
            'academic_sessions'            => ['id', 'session_name', 'is_current_session'],
            'academic_classes'             => ['id', 'class_name', 'class_code', 'rank', 'status'],
            'academic_groups'              => ['id', 'class_id', 'group_name', 'status'],
            'academic_subjects'            => ['id', 'class_id', 'subject_name', 'subject_code', 'full_marks', 'subject_type', 'optional_count', 'group_id', 'result_block', 'religion', 'sort_order', 'status'],
            'exam_terms'                   => ['id', 'session_id', 'term_name', 'rank', 'parent_term_id', 'weight_pct', 'formative_weight_pct', 'website_result_publish', 'status'],
            'exam_parts'                   => ['id', 'session_id', 'part_name', 'part_short_name', 'main_part_id', 'rank', 'status'],
            'exam_grade_points'            => ['id', 'session_id', 'grade_letter', 'gpa', 'mark_from', 'mark_to', 'remarks'],
            'exam_assign_subjects'         => ['id', 'session_id', 'class_id', 'term_id', 'part_id', 'subject_id', 'full_mark_subject', 'pass_mark_subject', 'mark_for_term_percent', 'full_mark_exam', 'pass_mark_exam', 'pass_individual', 'fail_on_absent', 'status'],
            'exam_marks'                   => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'marks_obtained'],
            'exam_attendance_subject'      => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'status'],
            'exam_eligibility'             => ['id', 'session_id', 'term_id', 'part_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'subject_id', 'is_eligible'],
            'students'                     => ['id', 'session_id', 'branch_id', 'class_id', 'shift_id', 'section_id', 'group_id', 'student_id', 'roll_no', 'name_en', 'religion', 'status', 'is_current'],
            'formative_settings'           => ['id', 'session_id', 'class_id', 'term_id', 'subject_id', 'part_id', 'status'],
            'student_daily_attendance'     => ['id', 'session_id', 'branch_id', 'student_id', 'attendance_date', 'status'],
            'institute_settings'           => ['id', 'institute_name', 'logo_path'],
            'branches'                     => ['id', 'branch_name', 'address', 'city', 'zip_code', 'status'],
        ];
        foreach ($defaults as $tbl => $cols) {
            $this->tables[$tbl] = [];
            $this->columnMeta[$tbl] = array_map(
                static fn(string $c): array => ['Field' => $c, 'Null' => 'YES'],
                $cols
            );
        }
    }

    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }
    public function lastInsertId(?string $name = null): string|false { return (string) $this->lastInsertIdVal; }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }

    public function exec(string $statement): int|false
    {
        $norm = trim(preg_replace('/\s+/', ' ', $statement));
        $this->executedDdl[] = $norm;

        if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?(\w+)[`"]?\s*\((.+)\)/i', $norm, $m)) {
            $tbl = $m[1];
            if (!isset($this->tables[$tbl])) {
                $this->tables[$tbl] = [];
                $this->columnMeta[$tbl] = [];
                foreach (explode(',', $m[2]) as $part) {
                    $part = trim($part);
                    if (preg_match('/^(?:UNIQUE\s+KEY|PRIMARY\s+KEY|KEY|INDEX|CONSTRAINT)\b/i', $part)) {
                        continue;
                    }
                    if (preg_match('/^[`"]?(\w+)[`"]?\s+(.*)$/i', $part, $cm)) {
                        $col = $cm[1];
                        $isNotNull = stripos($cm[2], 'NOT NULL') !== false;
                        $this->columnMeta[$tbl][] = ['Field' => $col, 'Null' => $isNotNull ? 'NO' : 'YES'];
                    }
                }
            }
            return 0;
        }

        if (preg_match('/ALTER\s+TABLE\s+[`"]?(\w+)[`"]?\s+MODIFY\s+(?:COLUMN\s+)?[`"]?(\w+)[`"]?\s+(.*)$/i', $norm, $m)) {
            $tbl = $m[1];
            $col = $m[2];
            $def = $m[3];
            $nullable = stripos($def, 'NOT NULL') === false ? 'YES' : 'NO';
            if (isset($this->columnMeta[$tbl])) {
                foreach ($this->columnMeta[$tbl] as &$cm) {
                    if ($cm['Field'] === $col) {
                        $cm['Null'] = $nullable;
                    }
                }
                unset($cm);
            }
            return 0;
        }

        if (preg_match('/ALTER\s+TABLE\s+[`"]?(\w+)[`"]?\s+ADD\s+(?:COLUMN\s+)?[`"]?(\w+)[`"]?/i', $norm, $m)) {
            $tbl = $m[1];
            $col = $m[2];
            $exists = false;
            foreach ($this->columnMeta[$tbl] ?? [] as $cm) {
                if ($cm['Field'] === $col) { $exists = true; break; }
            }
            if (!$exists) {
                $this->columnMeta[$tbl][] = ['Field' => $col, 'Null' => 'YES'];
            }
            return 0;
        }

        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $st = $this->prepare($query);
        $st->execute([]);
        if ($fetchMode !== null) {
            return new TasMockStmt($st->fetchAll($fetchMode));
        }
        return $st;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $pdo = $this;
        return new class($pdo, $query) extends PDOStatement {
            private TasInMemoryPDO $db;
            private string $sql;
            private array $rows = [];
            private int $cursor = 0;

            public function __construct(TasInMemoryPDO $db, string $sql)
            {
                $this->db = $db;
                $this->sql = trim(preg_replace('/\s+/', ' ', $sql));
            }

            public function execute(?array $params = null): bool
            {
                $this->rows = $this->db->evaluateSql($this->sql, array_values($params ?? []));
                $this->cursor = 0;
                return true;
            }

            public function rowCount(): int { return count($this->rows); }

            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                if (!isset($this->rows[$this->cursor])) { return false; }
                $r = $this->rows[$this->cursor++];
                return $mode === PDO::FETCH_COLUMN ? reset($r) : $r;
            }

            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
            {
                $rem = array_slice($this->rows, $this->cursor);
                $this->cursor = count($this->rows);
                if ($mode === PDO::FETCH_COLUMN) {
                    $idx = isset($args[0]) ? (int) $args[0] : 0;
                    return array_map(static fn($r) => array_values((array) $r)[$idx] ?? null, $rem);
                }
                return $rem;
            }

            public function fetchColumn(int $column = 0): mixed
            {
                if (!isset($this->rows[$this->cursor])) { return false; }
                $vals = array_values((array) $this->rows[$this->cursor++]);
                return $vals[$column] ?? false;
            }
        };
    }

    public function evaluateSql(string $sql, array $p): array
    {
        $this->lastRowCount = 0;

        if (preg_match('/^SELECT\s+DATABASE\(\)/i', $sql)) {
            return [['DATABASE()' => 'tas_spec_db']];
        }
        if (preg_match('/^SHOW\s+TABLES\s+LIKE\s+\'(\w+)\'/i', $sql, $m)) {
            return isset($this->tables[$m[1]]) ? [['Table' => $m[1]]] : [];
        }
        if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+[`"]?(\w+)[`"]?(?:\s+LIKE\s+\'(\w+)\')?/i', $sql, $m)) {
            $cols = $this->columnMeta[$m[1]] ?? [];
            if (!empty($m[2])) {
                $cols = array_values(array_filter($cols, static fn($c) => $c['Field'] === $m[2]));
            }
            return $cols;
        }
        if (stripos($sql, 'information_schema.COLUMNS') !== false) {
            // Support either SHOW COLUMNS or information_schema.COLUMNS queries
            $tbl = '';
            foreach ($p as $arg) {
                if (is_string($arg) && isset($this->columnMeta[$arg])) { $tbl = $arg; break; }
            }
            if ($tbl === '' && preg_match('/TABLE_NAME\s*=\s*\'(\w+)\'/i', $sql, $tm)) {
                $tbl = $tm[1];
            }
            $meta = $this->columnMeta[$tbl] ?? [];
            return array_map(static fn($c) => ['COLUMN_NAME' => $c['Field'], 'IS_NULLABLE' => $c['Null']], $meta);
        }

        // exam_working_days queries
        if (str_contains($sql, 'FROM exam_working_days')) {
            $rows = $this->tables['exam_working_days'] ?? [];
            $pi = 0;
            $tid = str_contains($sql, 'term_id') ? (int) ($p[$pi++] ?? 0) : null;
            $cid = str_contains($sql, 'class_id = ?') || str_contains($sql, 'class_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $rows = array_values(array_filter($rows, static function ($r) use ($tid, $cid, $sql): bool {
                if ($tid !== null && (int) ($r['term_id'] ?? 0) !== $tid) { return false; }
                if ($cid !== null && (int) ($r['class_id'] ?? 0) !== $cid) { return false; }
                if (str_contains($sql, "status = 'Active'") || str_contains($sql, "status='Active'")) {
                    if (($r['status'] ?? 'Active') !== 'Active') { return false; }
                }
                return true;
            }));
            if (preg_match('/^SELECT\s+total_working_days\s+FROM/i', $sql)) {
                return array_map(static fn($r) => ['total_working_days' => (int) $r['total_working_days']], $rows);
            }
            return $rows;
        }

        // exam_term_attendance_summary queries
        if (str_contains($sql, 'FROM exam_term_attendance_summary')) {
            $rows = $this->tables['exam_term_attendance_summary'] ?? [];
            $pi = 0;
            $tid = str_contains($sql, 'term_id = ?') || str_contains($sql, 'term_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $sids = null;
            if (preg_match('/student_id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $sids = $cnt > 0 ? array_map('intval', array_slice($p, $pi, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
                $pi += $cnt;
            } elseif (str_contains($sql, 'student_id = ?') || str_contains($sql, 'student_id=?')) {
                $sids = [(int) ($p[$pi++] ?? 0)];
            }
            return array_values(array_filter($rows, static function ($r) use ($tid, $sids): bool {
                if ($tid !== null && (int) ($r['term_id'] ?? 0) !== $tid) { return false; }
                if ($sids !== null && !in_array((int) ($r['student_id'] ?? 0), $sids, true)) { return false; }
                return true;
            }));
        }

        // student_daily_attendance GROUP BY student_id, status
        if (str_contains($sql, 'FROM student_daily_attendance')) {
            $rows = $this->tables['student_daily_attendance'] ?? [];
            $sids = null;
            if (preg_match('/student_id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $sids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
            } elseif (str_contains($sql, 'student_id = ?') || str_contains($sql, 'student_id=?')) {
                $sids = [(int) ($p[0] ?? 0)];
            }
            $counts = [];
            foreach ($rows as $r) {
                $sid = (int) ($r['student_id'] ?? 0);
                if ($sids !== null && !in_array($sid, $sids, true)) { continue; }
                $st = (string) ($r['status'] ?? '');
                $key = $sid . ':' . $st;
                if (!isset($counts[$key])) {
                    $counts[$key] = ['student_id' => $sid, 'status' => $st, 'cnt' => 0];
                }
                $counts[$key]['cnt']++;
            }
            return array_values($counts);
        }

        // students queries
        if (str_contains($sql, 'FROM students')) {
            if (preg_match('/id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
                return array_values(array_filter($this->tables['students'], static fn($r) => in_array((int) $r['id'], $ids, true)));
            }
            if (str_contains($sql, 'WHERE id = ?') || str_contains($sql, 'WHERE id=?')) {
                $id = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['students'], static fn($r) => (int) $r['id'] === $id));
            }
            return $this->tables['students'];
        }

        // institute_settings & branches (needed when including admin/result_bulk_pdf_export.php)
        if (str_contains($sql, 'FROM institute_settings')) {
            return $this->tables['institute_settings'] ?: [['id' => 1, 'institute_name' => 'Test Academy', 'logo_path' => '']];
        }
        if (str_contains($sql, 'FROM branches')) {
            return $this->tables['branches'] ?: [['id' => 1, 'branch_name' => 'Main Campus', 'address' => 'Road 1', 'city' => 'Rangpur', 'zip_code' => '5400', 'status' => 'Active']];
        }

        if (str_contains($sql, 'FROM academic_sessions')) {
            if (str_contains($sql, 'is_current_session = 1') || str_contains($sql, 'is_current_session=1')) {
                return array_values(array_filter($this->tables['academic_sessions'], static fn($r) => (int) ($r['is_current_session'] ?? 0) === 1));
            }
            return $this->tables['academic_sessions'];
        }
        if (str_contains($sql, 'FROM academic_classes')) {
            if (str_contains($sql, 'WHERE id = ?') || str_contains($sql, 'WHERE id=?')) {
                $id = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['academic_classes'], static fn($r) => (int) $r['id'] === $id));
            }
            return $this->tables['academic_classes'];
        }
        if (str_contains($sql, 'FROM academic_groups')) {
            $cid = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['academic_groups'], static fn($r) => (int) $r['class_id'] === $cid && ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM academic_subjects')) {
            if (str_contains($sql, 'class_id=?') || str_contains($sql, 'class_id = ?')) {
                $cid = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['academic_subjects'], static fn($r) => (int) $r['class_id'] === $cid && ($r['status'] ?? 'Active') === 'Active'));
            }
            if (preg_match('/id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
                return array_values(array_filter($this->tables['academic_subjects'], static fn($r) => in_array((int) $r['id'], $ids, true)));
            }
            return $this->tables['academic_subjects'];
        }
        if (str_contains($sql, 'FROM exam_terms')) {
            if (str_contains($sql, 'WHERE id = ?') || str_contains($sql, 'WHERE id=?')) {
                $id = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) $r['id'] === $id));
            }
            if (preg_match('/id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : [];
                return array_values(array_filter($this->tables['exam_terms'], static fn($r) => in_array((int) $r['id'], $ids, true)));
            }
            if (str_contains($sql, 'parent_term_id = ?')) {
                $ptid = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) ($r['parent_term_id'] ?? 0) === $ptid && ($r['status'] ?? 'Active') === 'Active'));
            }
            if (str_contains($sql, 'session_id = ?')) {
                $sid = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) ($r['session_id'] ?? 0) === $sid && ($r['status'] ?? 'Active') === 'Active'));
                if (str_contains($sql, 'parent_term_id = 0')) {
                    $rows = array_values(array_filter($rows, static fn($r) => (int) ($r['parent_term_id'] ?? 0) === 0));
                }
                return $rows;
            }
            return $this->tables['exam_terms'];
        }
        if (str_contains($sql, 'FROM exam_parts')) {
            $sid = (int) ($p[0] ?? 0);
            $rows = $this->tables['exam_parts'];
            if ($sid > 0) {
                $rows = array_values(array_filter($rows, static fn($r) => (int) ($r['session_id'] ?? 0) === $sid));
            }
            return array_map(static fn($r) => array_merge(['part_short_name' => $r['part_short_name'] ?? $r['part_name'], 'short_name' => $r['part_short_name'] ?? $r['part_name']], $r), $rows);
        }
        if (str_contains($sql, 'FROM exam_assign_subjects eas') && str_contains($sql, 'academic_subjects asub')) {
            $cid = (int) ($p[0] ?? 0);
            $tid = (int) ($p[1] ?? 0);
            $pidFilter = isset($p[2]) ? (int) $p[2] : 0;
            $subById = array_column($this->tables['academic_subjects'], null, 'id');
            $partById = array_column($this->tables['exam_parts'], null, 'id');
            $out = [];
            foreach ($this->tables['exam_assign_subjects'] as $eas) {
                if ((int) $eas['class_id'] !== $cid || (int) $eas['term_id'] !== $tid) { continue; }
                if (($eas['status'] ?? 'Active') !== 'Active' || (float) ($eas['full_mark_exam'] ?? 0) <= 0) { continue; }
                if ($pidFilter > 0 && (int) $eas['part_id'] !== $pidFilter) { continue; }
                $sub = $subById[(int) $eas['subject_id']] ?? null;
                if (!$sub) { continue; }
                $ep = $partById[(int) $eas['part_id']] ?? [];
                $out[] = [
                    'part_id'          => (int) $eas['part_id'],
                    'subject_id'       => (int) $eas['subject_id'],
                    'full_mark_subject'=> $eas['full_mark_subject'] ?? 100,
                    'pass_mark_subject'=> $eas['pass_mark_subject'] ?? null,
                    'full_mark_exam'   => $eas['full_mark_exam'],
                    'pass_mark_exam'   => $eas['pass_mark_exam'] ?? 0,
                    'pass_individual'  => $eas['pass_individual'] ?? 0,
                    'fail_on_absent'   => $eas['fail_on_absent'] ?? 0,
                    'part_name'        => $ep['part_name'] ?? '',
                    'part_short_name'  => $ep['part_short_name'] ?? '',
                    'subject_name'     => $sub['subject_name'],
                    'subject_code'     => $sub['subject_code'] ?? '',
                    'subject_type'     => $sub['subject_type'] ?? 'Compulsory',
                    'optional_count'   => $sub['optional_count'] ?? 2,
                    'subject_group_id' => $sub['group_id'] ?? 0,
                    'result_block'     => $sub['result_block'] ?? 'main',
                ];
            }
            return $out;
        }
        if (str_contains($sql, 'FROM exam_marks')) {
            if (str_contains($sql, 'GROUP BY student_id, subject_id, term_id')) {
                return [];
            }
            $tid = (int) ($p[0] ?? 0);
            $sidFilter = null;
            $subjFilter = null;
            if (preg_match('/student_id\s*=\s*\?/i', $sql)) {
                $sidFilter = (int) ($p[1] ?? 0);
                $subjFilter = array_map('intval', array_slice($p, 2));
                if (str_contains($sql, 'AND part_id = ?')) {
                    array_pop($subjFilter);
                }
            }
            return array_values(array_filter($this->tables['exam_marks'], static function ($r) use ($tid, $sidFilter, $subjFilter): bool {
                if ((int) $r['term_id'] !== $tid) { return false; }
                if ($sidFilter !== null && (int) $r['student_id'] !== $sidFilter) { return false; }
                if ($subjFilter && !in_array((int) $r['subject_id'], $subjFilter, true)) { return false; }
                return true;
            }));
        }
        if (str_contains($sql, 'FROM exam_attendance_subject')) {
            $tid = (int) ($p[0] ?? 0);
            $stuId = (int) ($p[1] ?? 0);
            return array_values(array_filter($this->tables['exam_attendance_subject'], static fn($r) => (int) $r['term_id'] === $tid && (int) $r['student_id'] === $stuId));
        }
        if (str_contains($sql, 'FROM exam_eligibility')) {
            return [];
        }
        if (str_contains($sql, 'FROM exam_grade_points')) {
            $sid = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['exam_grade_points'], static fn($r) => (int) ($r['session_id'] ?? 0) === $sid));
        }
        if (str_contains($sql, 'FROM exam_result_settings')) {
            return [['id' => 1, 'aggregate_type' => 'percentage', 'arabic_mode' => 'separate']];
        }

        return [];
    }
}

$failures = [];
$passed = 0;
function tas_check(bool $cond, string $label): void
{
    global $failures, $passed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failures[] = $label;
        echo "[FAIL] {$label}\n";
    }
}

$grade_bands = [
    ['grade_letter' => 'A+', 'gpa' => 5.00, 'mark_from' => 80, 'mark_to' => 100, 'remarks' => 'Excellent'],
    ['grade_letter' => 'A',  'gpa' => 4.00, 'mark_from' => 70, 'mark_to' => 79,  'remarks' => 'Very Good'],
    ['grade_letter' => 'A-', 'gpa' => 3.50, 'mark_from' => 60, 'mark_to' => 69,  'remarks' => 'Good'],
    ['grade_letter' => 'B',  'gpa' => 3.00, 'mark_from' => 50, 'mark_to' => 59,  'remarks' => 'Satisfactory'],
    ['grade_letter' => 'C',  'gpa' => 2.00, 'mark_from' => 40, 'mark_to' => 49,  'remarks' => 'Average'],
    ['grade_letter' => 'D',  'gpa' => 1.00, 'mark_from' => 33, 'mark_to' => 39,  'remarks' => 'Pass'],
    ['grade_letter' => 'F',  'gpa' => 0.00, 'mark_from' => 0,  'mark_to' => 32,  'remarks' => 'Fail'],
];

// =========================================================================
// 1. DDL Helpers: Schema Creation, Self-Heal Migration & Idempotency
// =========================================================================
$hasEnsureWd = function_exists('rc_ensure_working_days_table');
$hasEnsureTas = function_exists('rc_ensure_term_attendance_summary_table');
tas_check($hasEnsureWd, 'Function rc_ensure_working_days_table() exists in config/report_card_helpers.php');
tas_check($hasEnsureTas, 'Function rc_ensure_term_attendance_summary_table() exists in config/report_card_helpers.php');

if ($hasEnsureWd && $hasEnsureTas) {
    // 1a. Fresh DB creation + idempotency
    $dbFresh = new TasInMemoryPDO();
    rc_ensure_working_days_table($dbFresh);
    $ddlCount1 = count($dbFresh->executedDdl);
    rc_ensure_working_days_table($dbFresh);
    $ddlCount2 = count($dbFresh->executedDdl);
    $wdSql = implode(' ', $dbFresh->executedDdl);
    tas_check(
        isset($dbFresh->tables['exam_working_days'])
        && str_contains($wdSql, 'CREATE TABLE IF NOT EXISTS exam_working_days')
        && $ddlCount1 >= 1 && $ddlCount2 === $ddlCount1,
        'rc_ensure_working_days_table() creates exam_working_days and is idempotent on repeat call'
    );

    $beforeTasCount = count($dbFresh->executedDdl);
    rc_ensure_term_attendance_summary_table($dbFresh);
    $afterTasCount1 = count($dbFresh->executedDdl);
    rc_ensure_term_attendance_summary_table($dbFresh);
    $afterTasCount2 = count($dbFresh->executedDdl);
    $tasSql = implode(' ', array_slice($dbFresh->executedDdl, $beforeTasCount));
    tas_check(
        isset($dbFresh->tables['exam_term_attendance_summary'])
        && str_contains($tasSql, 'CREATE TABLE IF NOT EXISTS exam_term_attendance_summary')
        && str_contains($tasSql, 'uniq_term_stu')
        && $afterTasCount1 > $beforeTasCount && $afterTasCount2 === $afterTasCount1,
        'rc_ensure_term_attendance_summary_table() creates exam_term_attendance_summary with uniq_term_stu and is idempotent'
    );

    // 1b. Legacy exam_working_days with NOT NULL start_date / end_date self-heals to NULL
    $dbLegacy = new TasInMemoryPDO();
    $dbLegacy->tables['exam_working_days'] = [];
    $dbLegacy->columnMeta['exam_working_days'] = [
        ['Field' => 'id', 'Null' => 'NO'],
        ['Field' => 'session_id', 'Null' => 'NO'],
        ['Field' => 'term_id', 'Null' => 'NO'],
        ['Field' => 'class_id', 'Null' => 'NO'],
        ['Field' => 'start_date', 'Null' => 'NO'],
        ['Field' => 'end_date', 'Null' => 'NO'],
        ['Field' => 'total_working_days', 'Null' => 'NO'],
        ['Field' => 'status', 'Null' => 'NO'],
    ];
    rc_ensure_working_days_table($dbLegacy);
    $startMeta = array_values(array_filter($dbLegacy->columnMeta['exam_working_days'], static fn($c) => $c['Field'] === 'start_date'))[0] ?? [];
    $endMeta   = array_values(array_filter($dbLegacy->columnMeta['exam_working_days'], static fn($c) => $c['Field'] === 'end_date'))[0] ?? [];
    tas_check(
        ($startMeta['Null'] ?? '') === 'YES' && ($endMeta['Null'] ?? '') === 'YES',
        'rc_ensure_working_days_table() migrates legacy NOT NULL start_date/end_date to nullable'
    );
}

// =========================================================================
// 2. Resolution Priority: rc_get_working_days_for_class_term, Map & Single
// =========================================================================
$hasGetWd = function_exists('rc_get_working_days_for_class_term');
$hasMapFn = function_exists('rc_resolve_students_attendance_map');
$hasOneFn = function_exists('rc_resolve_student_attendance');
tas_check($hasGetWd && $hasMapFn && $hasOneFn, 'Attendance resolution helpers exist in config/report_card_helpers.php');

if ($hasGetWd && $hasMapFn && $hasOneFn) {
    $dbRes = new TasInMemoryPDO();
    rc_ensure_working_days_table($dbRes);
    rc_ensure_term_attendance_summary_table($dbRes);

    $dbRes->tables['students'] = [
        ['id' => 1001, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '1', 'name_en' => 'Stu Summary Precedence', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1002, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '2', 'name_en' => 'Stu Zero Present', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1003, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '3', 'name_en' => 'Stu Summary WD Zero', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1004, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '4', 'name_en' => 'Stu Manual Absent', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1005, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '5', 'name_en' => 'Stu Daily With Absent', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1006, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '6', 'name_en' => 'Stu Daily No Absent', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1007, 'session_id' => 1, 'class_id' => 20, 'shift_id' => 1, 'section_id' => 2, 'group_id' => 0, 'roll_no' => '7', 'name_en' => 'Stu Daily No EWD', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1008, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '8', 'name_en' => 'Stu None With EWD', 'status' => 'Active', 'is_current' => 1],
        ['id' => 1009, 'session_id' => 1, 'class_id' => 20, 'shift_id' => 1, 'section_id' => 2, 'group_id' => 0, 'roll_no' => '9', 'name_en' => 'Stu None No EWD', 'status' => 'Active', 'is_current' => 1],
    ];

    $dbRes->tables['exam_working_days'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'start_date' => null, 'end_date' => null, 'total_working_days' => 97, 'status' => 'Active'],
    ];

    $dbRes->tables['exam_term_attendance_summary'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'working_days' => 97, 'present_days' => 82, 'absent_days' => 15],
        ['id' => 2, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'working_days' => 97, 'present_days' => 0,  'absent_days' => 97],
        ['id' => 3, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1003, 'working_days' => 0,  'present_days' => 80, 'absent_days' => 0],
        ['id' => 4, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1004, 'working_days' => 97, 'present_days' => 80, 'absent_days' => 10],
    ];

    $addDaily = static function (TasInMemoryPDO $db, int $stuId, string $status, int $count): void {
        for ($i = 0; $i < $count; $i++) {
            $db->tables['student_daily_attendance'][] = [
                'id' => count($db->tables['student_daily_attendance']) + 1,
                'session_id' => 1, 'branch_id' => 1, 'student_id' => $stuId,
                'attendance_date' => '2026-01-01', 'status' => $status,
            ];
        }
    };
    $addDaily($dbRes, 1001, 'Present', 10);
    $addDaily($dbRes, 1001, 'Absent', 5);
    $addDaily($dbRes, 1002, 'Present', 20);
    $addDaily($dbRes, 1005, 'Present', 60);
    $addDaily($dbRes, 1005, 'Late', 5);
    $addDaily($dbRes, 1005, 'Absent', 10);
    $addDaily($dbRes, 1006, 'Present', 70);
    $addDaily($dbRes, 1006, 'Late', 2);
    $addDaily($dbRes, 1007, 'Present', 18);
    $addDaily($dbRes, 1007, 'Late', 2);
    $addDaily($dbRes, 1007, 'Absent', 4);

    tas_check(
        rc_get_working_days_for_class_term($dbRes, 6, 10) === 97
        && rc_get_working_days_for_class_term($dbRes, 6, 20) === null,
        'rc_get_working_days_for_class_term() returns 97 when set and null when absent'
    );

    tas_check(
        rc_resolve_students_attendance_map($dbRes, [], 6, 10) === [],
        'rc_resolve_students_attendance_map() returns [] for empty student_ids'
    );

    // Resolve with class_id = 0 so it batch-resolves each student's class_id from students table
    $map = rc_resolve_students_attendance_map($dbRes, [1001, 1002, 1003, 1004, 1005, 1006, 1007, 1008, 1009], 6, 0);

    tas_check(
        ($map[1001]['source'] ?? '') === 'summary'
        && $map[1001]['working_days'] === 97
        && $map[1001]['present_days'] === 82
        && $map[1001]['absent_days'] === 15
        && abs((float) $map[1001]['percentage'] - 84.5) < 0.01,
        'Summary row takes precedence over daily attendance (82/97 = 84.5%)'
    );

    tas_check(
        ($map[1002]['source'] ?? '') === 'summary'
        && $map[1002]['working_days'] === 97
        && $map[1002]['present_days'] === 0
        && $map[1002]['absent_days'] === 97
        && (float) $map[1002]['percentage'] === 0.0,
        'present_days = 0 in summary is honored (does NOT fall back to daily attendance)'
    );

    tas_check(
        ($map[1003]['source'] ?? '') === 'summary'
        && $map[1003]['working_days'] === 97
        && $map[1003]['present_days'] === 80
        && $map[1003]['absent_days'] === 17
        && abs((float) $map[1003]['percentage'] - 82.5) < 0.01,
        'Summary working_days = 0 falls back to exam_working_days.total_working_days (97) and computes absent=17'
    );

    tas_check(
        ($map[1004]['source'] ?? '') === 'summary'
        && $map[1004]['working_days'] === 97
        && $map[1004]['present_days'] === 80
        && $map[1004]['absent_days'] === 10,
        'Manual absent_days (10) in summary is preserved when working_days > 0'
    );

    tas_check(
        ($map[1005]['source'] ?? '') === 'daily'
        && $map[1005]['present_days'] === 65
        && $map[1005]['working_days'] === 97
        && $map[1005]['absent_days'] === 10
        && abs((float) $map[1005]['percentage'] - 67.0) < 0.01
        && ($map[1006]['source'] ?? '') === 'daily'
        && $map[1006]['present_days'] === 72
        && $map[1006]['working_days'] === 97
        && $map[1006]['absent_days'] === 25,
        'Missing summary falls back to student_daily_attendance (Present+Late) + exam_working_days (with/without explicit Absent)'
    );

    tas_check(
        ($map[1007]['source'] ?? '') === 'daily'
        && $map[1007]['present_days'] === 20
        && $map[1007]['absent_days'] === 4
        && $map[1007]['working_days'] === 24
        && abs((float) $map[1007]['percentage'] - 83.3) < 0.01,
        'Daily fallback without exam_working_days uses present + absent (20+4=24)'
    );

    tas_check(
        ($map[1008]['source'] ?? '') === 'none'
        && $map[1008]['present_days'] === 0
        && $map[1008]['absent_days'] === 0
        && $map[1008]['working_days'] === 97
        && ($map[1009]['source'] ?? '') === 'none'
        && $map[1009]['present_days'] === 0
        && $map[1009]['absent_days'] === 0
        && $map[1009]['working_days'] === 0,
        'Neither summary nor daily returns present=0, absent=0, working_days=ewd_or_0, source=none'
    );

    $single = rc_resolve_student_attendance($dbRes, 1001, 6, 10);
    tas_check(
        $single === $map[1001],
        'rc_resolve_student_attendance() matches batch map result'
    );

    // 2b. Boundary cases: working_days=0, present_days > working_days, invalid IDs, inactive working days, term_id=0
    $dbEdge = new TasInMemoryPDO();
    rc_ensure_working_days_table($dbEdge);
    rc_ensure_term_attendance_summary_table($dbEdge);
    $dbEdge->tables['students'] = [
        ['id' => 2001, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '1', 'name_en' => 'ZeroWD', 'status' => 'Active', 'is_current' => 1],
        ['id' => 2002, 'session_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '2', 'name_en' => 'OverSum', 'status' => 'Active', 'is_current' => 1],
        ['id' => 2003, 'session_id' => 1, 'class_id' => 11, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'roll_no' => '3', 'name_en' => 'OverDaily', 'status' => 'Active', 'is_current' => 1],
    ];
    $dbEdge->tables['exam_working_days'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'start_date' => null, 'end_date' => null, 'total_working_days' => 0, 'status' => 'Active'],
        ['id' => 2, 'session_id' => 1, 'term_id' => 6, 'class_id' => 11, 'start_date' => null, 'end_date' => null, 'total_working_days' => 97, 'status' => 'Active'],
        ['id' => 3, 'session_id' => 1, 'term_id' => 6, 'class_id' => 12, 'start_date' => null, 'end_date' => null, 'total_working_days' => 97, 'status' => 'Inactive'],
    ];
    $dbEdge->tables['exam_term_attendance_summary'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 2001, 'working_days' => 0, 'present_days' => 0, 'absent_days' => 0],
        ['id' => 2, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 2002, 'working_days' => 97, 'present_days' => 100, 'absent_days' => 0],
    ];
    $addDaily($dbEdge, 2003, 'Present', 105);

    tas_check(
        rc_get_working_days_for_class_term($dbEdge, 6, 10) === 0
        && rc_get_working_days_for_class_term($dbEdge, 6, 12) === null
        && rc_get_working_days_for_class_term($dbEdge, 0, 10) === null
        && rc_get_working_days_for_class_term($dbEdge, 6, -1) === null,
        'rc_get_working_days_for_class_term() returns 0 (not null) for 0 working days and null for Inactive/non-positive IDs'
    );

    tas_check(
        rc_resolve_students_attendance_map($dbEdge, [0, -5, 'abc'], 6, 10) === [],
        'rc_resolve_students_attendance_map() ignores non-positive/non-numeric IDs'
    );

    $edgeMap = rc_resolve_students_attendance_map($dbEdge, [2001, 2002, 2003], 6, 0);
    tas_check(
        ($edgeMap[2001]['working_days'] ?? -1) === 0
        && ($edgeMap[2001]['present_days'] ?? -1) === 0
        && ($edgeMap[2001]['absent_days'] ?? -1) === 0
        && (float) ($edgeMap[2001]['percentage'] ?? -1) === 0.0
        && ($edgeMap[2001]['source'] ?? '') === 'summary'
        && ($edgeMap[2002]['working_days'] ?? -1) === 97
        && ($edgeMap[2002]['present_days'] ?? -1) === 100
        && ($edgeMap[2002]['absent_days'] ?? -1) === 0
        && abs((float) ($edgeMap[2002]['percentage'] ?? 0) - 103.1) < 0.01
        && ($edgeMap[2003]['working_days'] ?? -1) === 97
        && ($edgeMap[2003]['present_days'] ?? -1) === 105
        && ($edgeMap[2003]['absent_days'] ?? -1) === 0
        && abs((float) ($edgeMap[2003]['percentage'] ?? 0) - 108.2) < 0.01,
        'Boundary resolution handles working_days=0 (0%) and present_days > working_days without negative absent or division by zero'
    );

    $edgeT0 = rc_resolve_students_attendance_map($dbEdge, [2001, 2003], 0, 0);
    tas_check(
        ($edgeT0[2001]['source'] ?? '') === 'none'
        && ($edgeT0[2003]['source'] ?? '') === 'daily'
        && ($edgeT0[2003]['working_days'] ?? -1) === 105,
        'term_id=0 bypasses summary and exam_working_days and falls back cleanly'
    );
}

// =========================================================================
// 3. rc_build_multiterm_sheet_data(): Per-Term & Non-Double-Counted Total
// =========================================================================
$makeAcademicDb = static function () use ($grade_bands): TasInMemoryPDO {
    $db = new TasInMemoryPDO();
    $db->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
    $db->tables['academic_classes']  = [['id' => 10, 'class_name' => 'Play', 'class_code' => 'PLAY', 'rank' => 1, 'status' => 'Active']];
    $db->tables['academic_subjects'] = [
        ['id' => 101, 'class_id' => 10, 'subject_name' => 'Bangla', 'subject_code' => '101', 'full_marks' => 50, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active'],
    ];
    $db->tables['exam_terms'] = [
        ['id' => 5, 'session_id' => 1, 'term_name' => 'Half Yearly', 'rank' => 1, 'parent_term_id' => 0, 'weight_pct' => 0, 'formative_weight_pct' => 0, 'status' => 'Active'],
        ['id' => 6, 'session_id' => 1, 'term_name' => 'Annual Exam', 'rank' => 2, 'parent_term_id' => 0, 'weight_pct' => 0, 'formative_weight_pct' => 0, 'status' => 'Active'],
    ];
    $db->tables['exam_parts'] = [
        ['id' => 1, 'session_id' => 1, 'part_name' => 'Written', 'part_short_name' => 'Wr', 'rank' => 1, 'status' => 'Active'],
    ];
    $db->tables['exam_grade_points'] = $grade_bands;
    $db->tables['exam_assign_subjects'] = [
        ['id' => 1, 'session_id' => 1, 'class_id' => 10, 'term_id' => 5, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 50, 'pass_mark_subject' => 17, 'full_mark_exam' => 50, 'pass_mark_exam' => 17, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
        ['id' => 2, 'session_id' => 1, 'class_id' => 10, 'term_id' => 6, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 50, 'pass_mark_subject' => 17, 'full_mark_exam' => 50, 'pass_mark_exam' => 17, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ];
    $db->tables['students'] = [
        ['id' => 1001, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'S-1001', 'roll_no' => '1', 'name_en' => 'Amina', 'status' => 'Active', 'is_current' => 1],
    ];
    $db->tables['exam_marks'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 5, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'marks_obtained' => 42],
        ['id' => 2, 'session_id' => 1, 'term_id' => 6, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'marks_obtained' => 46],
    ];
    return $db;
};

if ($hasMapFn) {
    // 3a. Summary rows across 2 terms sum cleanly
    $dbMt1 = $makeAcademicDb();
    $dbMt1->tables['exam_term_attendance_summary'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 5, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'working_days' => 45, 'present_days' => 40, 'absent_days' => 5],
        ['id' => 2, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'working_days' => 52, 'present_days' => 48, 'absent_days' => 4],
    ];
    $mt1 = rc_build_multiterm_sheet_data($dbMt1, 1, 10, $dbMt1->tables['students'][0], [5, 6], $grade_bands, 'percentage');
    $t5Att = $mt1['terms'][5]['summary']['attendance'] ?? null;
    $t6Att = $mt1['terms'][6]['summary']['attendance'] ?? null;
    $topAtt1 = $mt1['attendance'] ?? null;
    tas_check(
        is_array($t5Att) && ($t5Att['present_days'] ?? -1) === 40
        && is_array($t6Att) && ($t6Att['present_days'] ?? -1) === 48
        && is_array($topAtt1)
        && ($topAtt1['source'] ?? '') === 'summary'
        && ($topAtt1['working_days'] ?? -1) === 97
        && ($topAtt1['present_days'] ?? -1) === 88
        && ($topAtt1['absent_days'] ?? -1) === 9
        && abs((float) ($topAtt1['percentage'] ?? 0) - 90.7) < 0.01,
        'rc_build_multiterm_sheet_data() attaches per-term attendance and sums summary terms into top-level attendance (88/97)'
    );

    // 3b. Daily fallback across 2 terms does NOT double-count daily records
    $dbMt2 = $makeAcademicDb();
    $dbMt2->tables['exam_working_days'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'start_date' => null, 'end_date' => null, 'total_working_days' => 50, 'status' => 'Active'],
    ];
    for ($i = 0; $i < 30; $i++) {
        $dbMt2->tables['student_daily_attendance'][] = ['id' => $i + 1, 'session_id' => 1, 'branch_id' => 1, 'student_id' => 1001, 'attendance_date' => '2026-02-01', 'status' => 'Present'];
    }
    for ($i = 0; $i < 5; $i++) {
        $dbMt2->tables['student_daily_attendance'][] = ['id' => 100 + $i, 'session_id' => 1, 'branch_id' => 1, 'student_id' => 1001, 'attendance_date' => '2026-02-10', 'status' => 'Absent'];
    }
    $mt2 = rc_build_multiterm_sheet_data($dbMt2, 1, 10, $dbMt2->tables['students'][0], [5, 6], $grade_bands, 'percentage');
    $topAtt2 = $mt2['attendance'] ?? null;
    tas_check(
        is_array($topAtt2)
        && ($topAtt2['source'] ?? '') === 'daily'
        && ($topAtt2['present_days'] ?? -1) === 30
        && ($topAtt2['absent_days'] ?? -1) === 5
        && ($topAtt2['working_days'] ?? -1) === 50,
        'rc_build_multiterm_sheet_data() does NOT double-count student_daily_attendance across multiple terms (30 present, not 60)'
    );

    // 3c. Mixed summary (Term 5) + daily (Term 6): per-term preserves each source, top-level sums only summary terms
    $dbMt3 = $makeAcademicDb();
    $dbMt3->tables['exam_term_attendance_summary'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 5, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'working_days' => 45, 'present_days' => 40, 'absent_days' => 5],
    ];
    $dbMt3->tables['exam_working_days'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'start_date' => null, 'end_date' => null, 'total_working_days' => 52, 'status' => 'Active'],
    ];
    for ($i = 0; $i < 30; $i++) {
        $dbMt3->tables['student_daily_attendance'][] = ['id' => $i + 1, 'session_id' => 1, 'branch_id' => 1, 'student_id' => 1001, 'attendance_date' => '2026-02-01', 'status' => 'Present'];
    }
    $mt3 = rc_build_multiterm_sheet_data($dbMt3, 1, 10, $dbMt3->tables['students'][0], [5, 6], $grade_bands, 'percentage');
    $topAtt3 = $mt3['attendance'] ?? null;
    tas_check(
        ($mt3['terms'][5]['summary']['attendance']['source'] ?? '') === 'summary'
        && ($mt3['terms'][6]['summary']['attendance']['source'] ?? '') === 'daily'
        && is_array($topAtt3)
        && ($topAtt3['source'] ?? '') === 'summary'
        && ($topAtt3['working_days'] ?? -1) === 45
        && ($topAtt3['present_days'] ?? -1) === 40
        && ($topAtt3['absent_days'] ?? -1) === 5,
        'rc_build_multiterm_sheet_data() with mixed summary + daily terms sums only summary terms into top-level attendance'
    );
}

// =========================================================================
// 4. pr_compute_student_transcript(): Includes 'attendance' Key
// =========================================================================
$dbPr = $makeAcademicDb();
$dbPr->tables['exam_working_days'] = [
    ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'start_date' => null, 'end_date' => null, 'total_working_days' => 97, 'status' => 'Active'],
];
$dbPr->tables['exam_term_attendance_summary'] = [
    ['id' => 1, 'session_id' => 1, 'term_id' => 6, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'working_days' => 97, 'present_days' => 85, 'absent_days' => 12],
];
$prNormal = pr_compute_student_transcript($dbPr, $dbPr->tables['students'][0], 1, 6, 0, $grade_bands);
$prEmpty  = pr_compute_student_transcript($dbPr, ['id' => 1001, 'class_id' => 999, 'group_id' => 0], 1, 6, 0, $grade_bands);
tas_check(
    isset($prNormal['attendance']) && is_array($prNormal['attendance'])
    && ($prNormal['attendance']['source'] ?? '') === 'summary'
    && ($prNormal['attendance']['working_days'] ?? -1) === 97
    && ($prNormal['attendance']['present_days'] ?? -1) === 85
    && ($prNormal['attendance']['absent_days'] ?? -1) === 12
    && isset($prEmpty['attendance']) && is_array($prEmpty['attendance']),
    'pr_compute_student_transcript() includes attendance in both normal and empty-subjects return payloads'
);

// =========================================================================
// 5. bpe_build_html(): Optional $attendance Parameter & Rendering
// =========================================================================
$pdo = new TasInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
$pdo->tables['academic_classes']  = [['id' => 10, 'class_name' => 'Play', 'rank' => 1, 'status' => 'Active']];
$_GET = [];
$_SESSION = [];
ob_start();
require_once __DIR__ . '/../admin/result_bulk_pdf_export.php';
ob_end_clean();

$bpeRef = new ReflectionFunction('bpe_build_html');
$bpeParams = $bpeRef->getParameters();
$hasAttParam = count($bpeParams) >= 10 && $bpeParams[9]->isOptional();
tas_check($hasAttParam, 'bpe_build_html() accepts optional 10th parameter $attendance');

$sampleStu = ['name_en' => 'Amina Khatun', 'student_id' => 'S-1001', 'roll_no' => '1'];
$sampleRes = [
    'subject_rows' => [
        ['sl' => 1, 'subject_id' => 101, 'name' => 'Bangla', 'obtained' => 45.0, 'full' => 50.0, 'gl' => 'A+', 'gp' => 5.0, 'fail' => false],
    ],
    'obtained_total' => 45.0,
    'full_total' => 50.0,
    'percentage' => 90.0,
    'overall_gpa' => 5.0,
    'overall_gl' => 'A+',
    'overall_fail' => false,
    'overall_remarks' => 'Excellent',
    'arabic' => null,
];

$errWarnings = [];
set_error_handler(static function (int $errno, string $errstr) use (&$errWarnings): bool {
    $errWarnings[] = $errstr;
    return true;
});
$htmlLegacy = bpe_build_html($sampleStu, $sampleRes, 'Test School', 'Rangpur', 'Annual Exam', '2026', 'Play');
$htmlWithAtt = $hasAttParam
    ? bpe_build_html($sampleStu, $sampleRes, 'Test School', 'Rangpur', 'Annual Exam', '2026', 'Play', null, [], [
        'working_days' => 97, 'present_days' => 82, 'absent_days' => 15, 'percentage' => 84.5,
        'show_attend' => true, 'show_absent' => true,
    ])
    : '';
$htmlHiddenAtt = $hasAttParam
    ? bpe_build_html($sampleStu, $sampleRes, 'Test School', 'Rangpur', 'Annual Exam', '2026', 'Play', null, [], [
        'working_days' => 97, 'present_days' => 82, 'absent_days' => 15, 'percentage' => 84.5,
        'show_attend' => false, 'show_absent' => true,
    ])
    : '';
$htmlNoAbsent = $hasAttParam
    ? bpe_build_html($sampleStu, $sampleRes, 'Test School', 'Rangpur', 'Annual Exam', '2026', 'Play', null, [], [
        'working_days' => 97, 'present_days' => 82, 'absent_days' => 15, 'percentage' => 84.5,
        'show_attend' => true, 'show_absent' => false,
    ])
    : '';
restore_error_handler();

tas_check(
    $errWarnings === [] && str_contains($htmlLegacy, 'Amina Khatun'),
    'bpe_build_html() backward-compatible call without $attendance emits zero warnings'
);
tas_check(
    $hasAttParam
    && str_contains($htmlWithAtt, '97')
    && str_contains($htmlWithAtt, '82')
    && str_contains($htmlWithAtt, '15')
    && (str_contains($htmlWithAtt, '84.5%') || str_contains($htmlWithAtt, '85%'))
    && !str_contains($htmlHiddenAtt, 'Total Working Day')
    && str_contains($htmlNoAbsent, 'Total Working Day')
    && !str_contains($htmlNoAbsent, 'Total Absent'),
    'bpe_build_html() renders Attendance metrics when show_attend=true and respects show_attend/show_absent flags'
);

$edgeBpeWarns = [];
set_error_handler(static function (int $errno, string $errstr) use (&$edgeBpeWarns): bool {
    $edgeBpeWarns[] = $errstr;
    return true;
});
$htmlZeroAtt = $hasAttParam
    ? bpe_build_html($sampleStu, $sampleRes, 'Test School', 'Rangpur', 'Annual Exam', '2026', 'Play', null, [], [
        'working_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'percentage' => 0.0,
    ])
    : '';
$htmlOverAtt = $hasAttParam
    ? bpe_build_html($sampleStu, $sampleRes, 'Test School', 'Rangpur', 'Annual Exam', '2026', 'Play', null, [], [
        'working_days' => 97, 'present_days' => 100, 'absent_days' => 0,
    ])
    : '';
restore_error_handler();
tas_check(
    $hasAttParam
    && $edgeBpeWarns === []
    && str_contains($htmlZeroAtt, '0%')
    && str_contains($htmlOverAtt, '103.1%'),
    'bpe_build_html() handles zero working_days and omitted percentage/flags (including >100%) without warnings'
);

// =========================================================================
// 6. Static Contract Assertions Across M1-M3 Deliverables
// =========================================================================
$root = dirname(__DIR__);
$checkFile = static function (string $rel, array $needles, array $forbidden = []) use ($root): bool {
    $path = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_file($path)) {
        return false;
    }
    $src = (string) file_get_contents($path);
    foreach ($needles as $n) {
        if (!str_contains($src, $n)) {
            return false;
        }
    }
    foreach ($forbidden as $f) {
        if (str_contains($src, $f)) {
            return false;
        }
    }
    return true;
};

tas_check(
    $checkFile('admin/result_working_days.php', [
        'rc_ensure_working_days_table',
        'total_working_days',
        'wd_total_input',
        'isManualOverride',
        'exam_terms',
    ]),
    'Static contract: admin/result_working_days.php uses rc_ensure_working_days_table, wd_total_input, isManualOverride, and exam_terms validation'
);

tas_check(
    $checkFile('admin/ajax/result_working_days_ajax.php', [
        'preview',
        'calculate_working_days',
    ]),
    'Static contract: admin/ajax/result_working_days_ajax.php exposes preview action'
);

tas_check(
    $checkFile('admin/result_term_attendance_summary.php', [
        'rc_ensure_working_days_table',
        'rc_ensure_term_attendance_summary_table',
        'csrf_verify',
        'perm_can_add',
        'perm_can_edit',
        'result_scope_students',
        'save_term_attendance',
        'exam_term_attendance_summary',
        'exam_working_days',
        'student_daily_attendance',
        'tas_working_days',
        'tas_render_grid',
    ]),
    'Static contract: admin/result_term_attendance_summary.php implements DDL, CSRF/perm/scope guards, grid, and transactional save'
);

tas_check(
    $checkFile('admin/ajax/result_term_attendance_summary_ajax.php', [
        'admin_logged',
        'erp_portal_require_role',
        'sec_enforce_session',
        'perm_page_allowed',
        'perm_write_guard',
        'branch_apply_filter',
        'tas_render_grid',
    ]),
    'Static contract: admin/ajax/result_term_attendance_summary_ajax.php enforces session, role, permissions, and branch filter'
);

tas_check(
    $checkFile('admin/index.php', [
        "'result_term_attendance_summary'",
        'result_term_attendance_summary.php',
        'Term Attendance Summary',
    ]),
    'Static contract: admin/index.php routes and breadcrumbs result_term_attendance_summary'
);

tas_check(
    $checkFile('admin/sidebar.php', [
        'result_term_attendance_summary',
        'Term Attendance Summary',
    ]),
    'Static contract: admin/sidebar.php links Term Attendance Summary inside Result Marks Entry submenu'
);

tas_check(
    $checkFile('admin/inc/menu_permissions_tree.php', [
        'result_term_attendance_summary',
        'Term Attendance Summary',
    ]),
    'Static contract: admin/inc/menu_permissions_tree.php registers result_term_attendance_summary'
);

tas_check(
    $checkFile('config/table_print.php', [
        'result_term_attendance_summary',
    ]),
    'Static contract: config/table_print.php registers result_term_attendance_summary'
);

tas_check(
    $checkFile('config/demo_sync.php', [
        'rc_ensure_working_days_table',
        'rc_ensure_term_attendance_summary_table',
    ]),
    'Static contract: config/demo_sync.php registers working_days & term_attendance_summary DDL helpers'
);

tas_check(
    $checkFile('admin/result_students_report_card.php', [
        'rc_resolve_students_attendance_map',
    ]),
    'Static contract: admin/result_students_report_card.php resolves attendance via rc_resolve_students_attendance_map'
);

tas_check(
    $checkFile('admin/result_final_aggregated_result.php', [
        'rc_build_multiterm_sheet_data',
        "['attendance']",
    ]),
    'Static contract: admin/result_final_aggregated_result.php uses $mt_data[attendance] from rc_build_multiterm_sheet_data'
);

tas_check(
    $checkFile('admin/result_bulk_pdf_export.php', [
        'rc_resolve_students_attendance_map',
        '$attendance',
    ]),
    'Static contract: admin/result_bulk_pdf_export.php wires rc_resolve_students_attendance_map into bpe_build_html'
);

tas_check(
    $checkFile('admin/partials/profile_result_dynamic.php', [
        'report_card_helpers.php',
        'rc_resolve_student_attendance',
    ]),
    'Static contract: admin/partials/profile_result_dynamic.php guards report_card_helpers.php and calls rc_resolve_student_attendance'
);

tas_check(
    $checkFile('config/public_result_helpers.php', [
        'rc_resolve_student_attendance',
        "'attendance'",
    ]),
    'Static contract: config/public_result_helpers.php wires rc_resolve_student_attendance into pr_compute_student_transcript'
);

tas_check(
    $checkFile('student/report_card.php', [
        "['attendance']",
        'show_working_days_attend_absent',
    ]),
    'Static contract: student/report_card.php reads $computed[attendance] and respects show_working_days_attend_absent'
);

tas_check(
    $checkFile('api/v1/controllers/StudentController.php', [
        '$termAttendance',
        'rc_resolve_student_attendance',
    ]),
    'Static contract: api/v1/controllers/StudentController.php integrates attendance into results() and dashboard()'
);

echo "\nSummary: {$passed} passed, " . count($failures) . " failed.\n";
if ($failures) {
    fwrite(STDERR, "FAILED (" . count($failures) . "):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "ALL_TERM_ATTENDANCE_SUMMARY_SPEC_TESTS_PASSED\n";
