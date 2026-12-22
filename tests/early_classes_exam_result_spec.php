<?php
declare(strict_types=1);

/**
 * tests/early_classes_exam_result_spec.php
 * -------------------------------------------------------------------------
 * Comprehensive verification suite for the Exam Module & Result Module Update
 * Specification targeting Play, Nursery, and KG (with Upper-Class backward
 * compatibility).
 *
 * Runs standalone in PHP CLI (no external MySQL daemon required; uses a
 * lightweight in-memory PDO test harness) and verifies:
 *   1. Assign Exam: Full Marks + Overall Pass Marks, NO Pass Mark input
 *      beside Written, conditional Oral visibility, NO manual Monthly input.
 *   2. Marks Entry: Auto-populated read-only Monthly Exam marks badged
 *      "From Monthly Exam" with fallback 0 / "Pending", Oral hidden if unset.
 *   3. Result Calculation & Sheets: Total = Written + Formative + Oral + Monthly,
 *      strict Pass/Fail & Grade by Total Marks vs Full Marks Pass Marks (no
 *      component-level Written fail), Oral hidden in Result sheets when unset,
 *      and full backward compatibility with upper classes.
 */

require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/exam_att_grid.php';
require_once __DIR__ . '/../config/exam_blank_sheet_helper.php';
require_once __DIR__ . '/../config/exam_models_helper.php';

final class SpecMockStmt extends PDOStatement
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

final class SpecInMemoryPDO extends PDO
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $tables = [];
    /** @var array<string, list<string>> */
    public array $columns = [];
    private bool $inTx = false;
    private int $lastInsertIdVal = 0;
    public int $lastRowCount = 0;

    public function __construct()
    {
        $this->columns = [
            'academic_sessions'       => ['id', 'session_name', 'is_current_session'],
            'academic_classes'        => ['id', 'class_name', 'class_code', 'rank', 'status'],
            'academic_groups'         => ['id', 'class_id', 'group_name', 'status'],
            'academic_subjects'       => ['id', 'class_id', 'subject_name', 'subject_code', 'full_marks', 'subject_type', 'optional_count', 'group_id', 'result_block', 'religion', 'sort_order', 'status'],
            'exam_terms'              => ['id', 'session_id', 'term_name', 'rank', 'parent_term_id', 'weight_pct', 'formative_weight_pct', 'website_result_publish', 'status'],
            'exam_parts'              => ['id', 'session_id', 'part_name', 'part_short_name', 'main_part_id', 'rank', 'status'],
            'exam_assign_subjects'    => ['id', 'session_id', 'class_id', 'term_id', 'part_id', 'subject_id', 'full_mark_subject', 'pass_mark_subject', 'mark_for_term_percent', 'full_mark_exam', 'pass_mark_exam', 'pass_individual', 'fail_on_absent', 'status'],
            'exam_marks'              => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'marks_obtained'],
            'exam_attendance_subject' => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'status'],
            'exam_eligibility'        => ['id', 'session_id', 'term_id', 'part_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'subject_id', 'is_eligible'],
            'students'                => ['id', 'session_id', 'branch_id', 'class_id', 'shift_id', 'section_id', 'group_id', 'student_id', 'roll_no', 'name_en', 'religion', 'status', 'is_current'],
            'formative_settings'      => ['id', 'session_id', 'class_id', 'term_id', 'subject_id', 'part_id', 'status'],
            'result_locks'            => ['id', 'session_id', 'branch_id', 'class_id', 'term_id', 'status', 'auto_lock_date'],
            'result_lock_audit'       => ['id', 'session_id', 'branch_id', 'class_id', 'term_id', 'action', 'acted_by'],
        ];
        foreach (array_keys($this->columns) as $t) {
            $this->tables[$t] = [];
        }
    }

    public function beginTransaction(): bool
    {
        $this->inTx = true;
        return true;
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

    public function inTransaction(): bool
    {
        return $this->inTx;
    }

    public function lastInsertId(?string $name = null): string|false
    {
        return (string) $this->lastInsertIdVal;
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }

    public function exec(string $statement): int|false
    {
        if (preg_match('/ALTER\s+TABLE\s+[`"]?(\w+)[`"]?\s+ADD\s+COLUMN\s+[`"]?(\w+)[`"]?/i', $statement, $m)) {
            $t = $m[1];
            $c = $m[2];
            if (!in_array($c, $this->columns[$t] ?? [], true)) {
                $this->columns[$t][] = $c;
            }
        }
        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $st = $this->prepare($query);
        $st->execute([]);
        if ($fetchMode !== null) {
            return new SpecMockStmt($st->fetchAll($fetchMode));
        }
        return $st;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $pdo = $this;
        return new class($pdo, $query) extends PDOStatement {
            private SpecInMemoryPDO $db;
            private string $sql;
            private array $rows = [];
            private int $cursor = 0;
            private int $affected = 0;

            public function __construct(SpecInMemoryPDO $db, string $sql)
            {
                $this->db = $db;
                $this->sql = trim(preg_replace('/\s+/', ' ', $sql));
            }

            public function execute(?array $params = null): bool
            {
                $this->rows = $this->db->evaluateSql($this->sql, array_values($params ?? []));
                $this->affected = $this->db->lastRowCount;
                $this->cursor = 0;
                return true;
            }

            public function rowCount(): int
            {
                if (preg_match('/^(INSERT|UPDATE|DELETE)\b/i', $this->sql)) {
                    return $this->affected;
                }
                return count($this->rows);
            }

            public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
            {
                if (!isset($this->rows[$this->cursor])) {
                    return false;
                }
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
                if (!isset($this->rows[$this->cursor])) {
                    return false;
                }
                $vals = array_values((array) $this->rows[$this->cursor++]);
                return $vals[$column] ?? false;
            }
        };
    }

    private function splitSqlCsv(string $csv): array
    {
        $parts = [];
        $buf = '';
        $inQuote = false;
        $len = strlen($csv);
        for ($i = 0; $i < $len; $i++) {
            $ch = $csv[$i];
            if ($ch === "'" && ($i === 0 || $csv[$i - 1] !== '\\')) {
                $inQuote = !$inQuote;
                $buf .= $ch;
            } elseif ($ch === ',' && !$inQuote) {
                $parts[] = trim($buf);
                $buf = '';
            } else {
                $buf .= $ch;
            }
        }
        if (trim($buf) !== '') {
            $parts[] = trim($buf);
        }
        return $parts;
    }

    private function nextIdFor(string $table): int
    {
        $max = 0;
        foreach ($this->tables[$table] ?? [] as $r) {
            $id = (int) ($r['id'] ?? 0);
            if ($id > $max) {
                $max = $id;
            }
        }
        return $max + 1;
    }

    private function handleInsert(string $sql, array $p): void
    {
        if (!preg_match('/^INSERT\s+INTO\s+[`"]?(\w+)[`"]?\s*\(([^)]+)\)\s*VALUES\s*\(/i', $sql, $m, PREG_OFFSET_CAPTURE)) {
            return;
        }
        $table = $m[1][0];
        $cols = array_map(static fn($c) => trim($c, " \t\n\r`\""), explode(',', $m[2][0]));
        $start = $m[0][1] + strlen($m[0][0]);
        $len = strlen($sql);
        $depth = 1;
        $inQuote = false;
        $valStr = '';
        $i = $start;
        for (; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === "'" && ($i === 0 || $sql[$i - 1] !== '\\')) {
                $inQuote = !$inQuote;
            } elseif (!$inQuote) {
                if ($ch === '(') {
                    $depth++;
                } elseif ($ch === ')') {
                    $depth--;
                    if ($depth === 0) {
                        break;
                    }
                }
            }
            $valStr .= $ch;
        }
        $onDup = substr($sql, $i + 1);
        $valTokens = $this->splitSqlCsv($valStr);
        $row = [];
        $pi = 0;
        foreach ($cols as $idx => $col) {
            $tok = $valTokens[$idx] ?? 'NULL';
            if ($tok === '?') {
                $val = $p[$pi++] ?? null;
            } elseif (strcasecmp($tok, 'NULL') === 0) {
                $val = null;
            } elseif (strlen($tok) >= 2 && $tok[0] === "'" && $tok[strlen($tok) - 1] === "'") {
                $val = stripcslashes(substr($tok, 1, -1));
            } elseif (is_numeric($tok)) {
                $val = str_contains($tok, '.') ? (float) $tok : (int) $tok;
            } else {
                $val = $tok;
            }
            $row[$col] = $val;
        }

        $hasOnDup = stripos($onDup, 'ON DUPLICATE KEY UPDATE') !== false;
        $findMatch = function () use ($table, $row): ?int {
            foreach ($this->tables[$table] ?? [] as $idx => $existing) {
                if ($table === 'exam_marks') {
                    if ((int) $existing['term_id'] === (int) ($row['term_id'] ?? 0)
                        && (int) $existing['part_id'] === (int) ($row['part_id'] ?? 0)
                        && (int) $existing['subject_id'] === (int) ($row['subject_id'] ?? 0)
                        && (int) $existing['student_id'] === (int) ($row['student_id'] ?? 0)) {
                        return $idx;
                    }
                } elseif ($table === 'exam_assign_subjects') {
                    if ((int) $existing['term_id'] === (int) ($row['term_id'] ?? 0)
                        && (int) $existing['part_id'] === (int) ($row['part_id'] ?? 0)
                        && (int) $existing['subject_id'] === (int) ($row['subject_id'] ?? 0)) {
                        return $idx;
                    }
                } elseif ($table === 'exam_eligibility') {
                    if ((int) $existing['term_id'] === (int) ($row['term_id'] ?? 0)
                        && (int) $existing['class_id'] === (int) ($row['class_id'] ?? 0)
                        && (int) $existing['shift_id'] === (int) ($row['shift_id'] ?? 0)
                        && (int) $existing['section_id'] === (int) ($row['section_id'] ?? 0)
                        && (int) $existing['student_id'] === (int) ($row['student_id'] ?? 0)
                        && (int) $existing['subject_id'] === (int) ($row['subject_id'] ?? 0)) {
                        return $idx;
                    }
                } elseif ($table === 'exam_attendance_subject') {
                    if ((int) $existing['term_id'] === (int) ($row['term_id'] ?? 0)
                        && (int) $existing['part_id'] === (int) ($row['part_id'] ?? 0)
                        && (int) $existing['subject_id'] === (int) ($row['subject_id'] ?? 0)
                        && (int) $existing['student_id'] === (int) ($row['student_id'] ?? 0)) {
                        return $idx;
                    }
                } elseif ($table === 'result_locks') {
                    if ((int) $existing['session_id'] === (int) ($row['session_id'] ?? 0)
                        && (int) ($existing['branch_id'] ?? 0) === (int) ($row['branch_id'] ?? 0)
                        && (int) $existing['class_id'] === (int) ($row['class_id'] ?? 0)
                        && (int) $existing['term_id'] === (int) ($row['term_id'] ?? 0)) {
                        return $idx;
                    }
                }
            }
            return null;
        };

        $dupIdx = $hasOnDup ? $findMatch() : null;
        if ($dupIdx !== null) {
            if ($table === 'exam_marks') {
                $this->tables[$table][$dupIdx]['marks_obtained'] = $row['marks_obtained'] ?? null;
                $this->tables[$table][$dupIdx]['session_id'] = $row['session_id'] ?? $this->tables[$table][$dupIdx]['session_id'];
            } elseif ($table === 'exam_assign_subjects') {
                foreach (['class_id', 'full_mark_subject', 'pass_mark_subject', 'full_mark_exam', 'status'] as $uc) {
                    if (array_key_exists($uc, $row)) {
                        $this->tables[$table][$dupIdx][$uc] = $row[$uc];
                    }
                }
                if (stripos($onDup, "status = 'Active'") !== false || stripos($onDup, "status='Active'") !== false) {
                    $this->tables[$table][$dupIdx]['status'] = 'Active';
                }
            } elseif ($table === 'exam_eligibility') {
                $this->tables[$table][$dupIdx]['is_eligible'] = $row['is_eligible'] ?? 0;
            } elseif ($table === 'exam_attendance_subject') {
                $this->tables[$table][$dupIdx]['status'] = $row['status'] ?? 'Absent';
            } elseif ($table === 'result_locks') {
                foreach (['status', 'auto_lock_date'] as $uc) {
                    if (array_key_exists($uc, $row) && stripos($onDup, $uc) !== false) {
                        $this->tables[$table][$dupIdx][$uc] = $row[$uc];
                    }
                }
            }
            $this->lastInsertIdVal = (int) ($this->tables[$table][$dupIdx]['id'] ?? 0);
            $this->lastRowCount = 1;
            return;
        }

        if (!isset($row['id'])) {
            $row['id'] = $this->nextIdFor($table);
        }
        $this->tables[$table][] = $row;
        $this->lastInsertIdVal = (int) $row['id'];
        $this->lastRowCount = 1;
    }

    private function handleDeleteExamMarks(string $sql, array $p): void
    {
        $pi = 0;
        $termId = null;
        $partIds = null;
        $subjectId = null;
        $studentId = null;
        if (preg_match_all('/\b(term_id|part_id|subject_id|student_id)\s*(=|IN)\s*(\([^)]+\)|\?)/i', $sql, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $col = strtolower($m[1]);
                $op = strtoupper($m[2]);
                $rhs = $m[3];
                if ($op === '=' && $rhs === '?') {
                    $val = (int) ($p[$pi++] ?? 0);
                    if ($col === 'term_id') { $termId = $val; }
                    elseif ($col === 'part_id') { $partIds = [$val]; }
                    elseif ($col === 'subject_id') { $subjectId = $val; }
                    elseif ($col === 'student_id') { $studentId = $val; }
                } elseif ($op === 'IN') {
                    $cnt = substr_count($rhs, '?');
                    $vals = $cnt > 0
                        ? array_map('intval', array_slice($p, $pi, $cnt))
                        : array_map('intval', array_filter(explode(',', trim($rhs, '() ')), 'is_numeric'));
                    $pi += $cnt;
                    if ($col === 'part_id') { $partIds = $vals; }
                }
            }
        }
        $before = count($this->tables['exam_marks']);
        $this->tables['exam_marks'] = array_values(array_filter(
            $this->tables['exam_marks'],
            static function ($r) use ($termId, $partIds, $subjectId, $studentId): bool {
                if ($termId !== null && (int) $r['term_id'] !== $termId) { return true; }
                if ($partIds !== null && !in_array((int) $r['part_id'], $partIds, true)) { return true; }
                if ($subjectId !== null && (int) $r['subject_id'] !== $subjectId) { return true; }
                if ($studentId !== null && (int) $r['student_id'] !== $studentId) { return true; }
                return false;
            }
        ));
        $this->lastRowCount = $before - count($this->tables['exam_marks']);
    }

    private function handleUpdate(string $sql, array $p): void
    {
        if (stripos($sql, 'UPDATE exam_attendance_subject') === 0) {
            $newStatus = 'Present';
            $pi = 0;
            if (preg_match('/SET\s+status\s*=\s*(\?|\'[^\']+\')/i', $sql, $sm)) {
                $newStatus = $sm[1] === '?' ? (string) ($p[$pi++] ?? 'Present') : trim($sm[1], "'");
            }
            $termId = (int) ($p[$pi++] ?? 0);
            $partId = (int) ($p[$pi++] ?? 0);
            $subjectId = (int) ($p[$pi++] ?? 0);
            $studentId = (int) ($p[$pi++] ?? 0);
            $needAbsent = stripos($sql, "status='Absent'") !== false || stripos($sql, "status = 'Absent'") !== false;
            $cnt = 0;
            foreach ($this->tables['exam_attendance_subject'] as &$r) {
                if ((int) $r['term_id'] === $termId
                    && (int) $r['part_id'] === $partId
                    && (int) $r['subject_id'] === $subjectId
                    && (int) $r['student_id'] === $studentId
                    && (!$needAbsent || ($r['status'] ?? '') === 'Absent')) {
                    $r['status'] = $newStatus;
                    $cnt++;
                }
            }
            unset($r);
            $this->lastRowCount = $cnt;
            return;
        }
        if (stripos($sql, 'UPDATE result_locks') === 0) {
            $id = (int) ($p[0] ?? 0);
            $cnt = 0;
            foreach ($this->tables['result_locks'] as &$r) {
                if ((int) $r['id'] === $id && ($r['status'] ?? '') !== 'Locked') {
                    $r['status'] = 'Locked';
                    $cnt++;
                }
            }
            unset($r);
            $this->lastRowCount = $cnt;
        }
    }

    public function evaluateSql(string $sql, array $p): array
    {
        $this->lastRowCount = 0;
        if (stripos($sql, 'INSERT INTO ') === 0) {
            $this->handleInsert($sql, $p);
            return [];
        }
        if (stripos($sql, 'DELETE FROM exam_marks') === 0) {
            $this->handleDeleteExamMarks($sql, $p);
            return [];
        }
        if (stripos($sql, 'UPDATE ') === 0) {
            $this->handleUpdate($sql, $p);
            return [];
        }
        if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+[`"]?(\w+)[`"]?(?:\s+LIKE\s+\'(\w+)\')?/i', $sql, $m)) {
            $cols = $this->columns[$m[1]] ?? [];
            if (!empty($m[2])) {
                $cols = array_values(array_filter($cols, static fn($c) => $c === $m[2]));
            }
            return array_map(static fn($c) => ['Field' => $c], $cols);
        }
        if (preg_match('/^SHOW\s+TABLES\s+LIKE\s+\'(\w+)\'/i', $sql, $m)) {
            return isset($this->tables[$m[1]]) ? [['Table' => $m[1]]] : [];
        }
        if (stripos($sql, 'SHOW INDEX FROM') === 0) {
            return [];
        }
        if (str_contains($sql, 'FROM academic_sessions')) {
            return array_values(array_filter($this->tables['academic_sessions'], static fn($r) => (int) ($r['is_current_session'] ?? 0) === 1));
        }
        if (str_contains($sql, 'FROM academic_classes WHERE id = ?') || str_contains($sql, 'FROM academic_classes WHERE id=?')) {
            $id = (int) ($p[0] ?? 0);
            $rows = array_values(array_filter($this->tables['academic_classes'], static fn($r) => (int) $r['id'] === $id));
            if (str_contains($sql, 'SELECT rank FROM')) {
                return array_map(static fn($r) => ['rank' => $r['rank']], $rows);
            }
            return $rows;
        }
        if (str_contains($sql, "FROM academic_classes WHERE status='Active'")) {
            return $this->tables['academic_classes'];
        }
        if (str_contains($sql, 'FROM academic_groups')) {
            $cid = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['academic_groups'], static fn($r) => (int) $r['class_id'] === $cid && ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM result_locks')) {
            if (str_contains($sql, "status <> 'Locked'")) {
                $today = (string) ($p[0] ?? date('Y-m-d'));
                return array_values(array_filter($this->tables['result_locks'], static fn($r) => ($r['status'] ?? '') !== 'Locked' && !empty($r['auto_lock_date']) && $r['auto_lock_date'] < $today));
            }
            $sid = (int) ($p[0] ?? 0);
            $cid = (int) ($p[1] ?? 0);
            $tid = (int) ($p[2] ?? 0);
            $bid = isset($p[3]) ? (int) $p[3] : 0;
            $rows = array_values(array_filter($this->tables['result_locks'], static function ($r) use ($sid, $cid, $tid, $bid): bool {
                if ((int) $r['session_id'] !== $sid || (int) $r['class_id'] !== $cid || (int) $r['term_id'] !== $tid) { return false; }
                $rb = (int) ($r['branch_id'] ?? 0);
                return $bid > 0 ? ($rb === $bid || $rb === 0) : ($rb === 0);
            }));
            usort($rows, static fn($a, $b) => ((($b['status'] ?? '') === 'Locked') <=> (($a['status'] ?? '') === 'Locked')));
            return array_map(static fn($r) => ['status' => $r['status']], $rows);
        }
        if (str_contains($sql, 'FROM exam_eligibility')) {
            [$tid, $cid, $shid, $secid] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0), (int) ($p[2] ?? 0), (int) ($p[3] ?? 0)];
            return array_values(array_filter($this->tables['exam_eligibility'], static fn($r) =>
                (int) $r['term_id'] === $tid && (int) $r['class_id'] === $cid && (int) $r['shift_id'] === $shid && (int) $r['section_id'] === $secid
            ));
        }
        if (str_contains($sql, 'FROM exam_attendance_subject')) {
            [$tid, $pid, $cid, $shid, $secid] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0), (int) ($p[2] ?? 0), (int) ($p[3] ?? 0), (int) ($p[4] ?? 0)];
            return array_values(array_filter($this->tables['exam_attendance_subject'], static fn($r) =>
                (int) $r['term_id'] === $tid && (int) $r['part_id'] === $pid && (int) $r['class_id'] === $cid && (int) $r['shift_id'] === $shid && (int) $r['section_id'] === $secid
            ));
        }
        if (str_contains($sql, "FROM academic_subjects WHERE class_id=?")) {
            $cid = (int) ($p[0] ?? 0);
            $rows = array_values(array_filter($this->tables['academic_subjects'], static fn($r) => (int) $r['class_id'] === $cid && ($r['status'] ?? 'Active') === 'Active'));
            if (preg_match('/id IN \(([^)]+)\)/', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 1, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
                $rows = array_values(array_filter($rows, static fn($r) => in_array((int) $r['id'], $ids, true)));
            }
            usort($rows, static fn($a, $b) => ((int) ($a['sort_order'] ?? $a['id']) <=> (int) ($b['sort_order'] ?? $b['id'])) ?: ((int) $a['id'] <=> (int) $b['id']));
            if (str_starts_with(strtoupper(trim($sql)), 'SELECT ID FROM')) {
                return array_map(static fn($r) => ['id' => (int) $r['id']], $rows);
            }
            return $rows;
        }
        if (str_contains($sql, 'FROM academic_subjects WHERE id IN')) {
            if (preg_match('/id IN \(([^)]+)\)/', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
                return array_values(array_filter($this->tables['academic_subjects'], static fn($r) => in_array((int) $r['id'], $ids, true)));
            }
            return $this->tables['academic_subjects'];
        }
        if (str_contains($sql, 'FROM students')) {
            if (str_contains($sql, 'WHERE id IN')) {
                preg_match('/id IN \(([^)]+)\)/', $sql, $mi);
                $cnt = substr_count($mi[1] ?? '', '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1] ?? ''), 'is_numeric'));
                return array_values(array_filter($this->tables['students'], static fn($r) => in_array((int) $r['id'], $ids, true)));
            }
            if (str_contains($sql, 'WHERE id = ?') || str_contains($sql, 'WHERE id=?')) {
                $id = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['students'], static fn($r) => (int) $r['id'] === $id));
            }
            $pi = 0;
            $cid = str_contains($sql, 'class_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $shid = str_contains($sql, 'shift_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $secid = str_contains($sql, 'section_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $gid = str_contains($sql, 'group_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $bid = str_contains($sql, 'branch_id=?') ? (int) ($p[$pi++] ?? 0) : null;
            $ids = null;
            if (preg_match('/id IN \(([^)]+)\)/', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, $pi, $cnt)) : array_map('intval', array_filter(explode(',', $mi[1]), 'is_numeric'));
            }
            return array_values(array_filter($this->tables['students'], static function ($r) use ($cid, $shid, $secid, $gid, $bid, $ids, $sql): bool {
                if ($cid !== null && (int) $r['class_id'] !== $cid) { return false; }
                if ($shid !== null && (int) $r['shift_id'] !== $shid) { return false; }
                if ($secid !== null && (int) $r['section_id'] !== $secid) { return false; }
                if ($gid !== null && (int) ($r['group_id'] ?? 0) !== $gid) { return false; }
                if ($bid !== null && (int) ($r['branch_id'] ?? 0) !== $bid) { return false; }
                if (str_contains($sql, "status='Active'") && ($r['status'] ?? 'Active') !== 'Active') { return false; }
                if (str_contains($sql, 'is_current=1') && (int) ($r['is_current'] ?? 1) !== 1) { return false; }
                if ($ids !== null && !in_array((int) $r['id'], $ids, true)) { return false; }
                return true;
            }));
        }
        if (str_contains($sql, "SELECT * FROM exam_assign_subjects WHERE session_id=? AND class_id=? AND term_id=?")) {
            [$sid, $cid, $tid] = [(int) $p[0], (int) $p[1], (int) $p[2]];
            return array_values(array_filter($this->tables['exam_assign_subjects'], static fn($r) => (int) $r['session_id'] === $sid && (int) $r['class_id'] === $cid && (int) $r['term_id'] === $tid && ($r['status'] ?? 'Active') === 'Active' && (float) ($r['full_mark_exam'] ?? 0) > 0));
        }
        if (str_contains($sql, 'FROM exam_terms WHERE id = ?')) {
            $id = (int) ($p[0] ?? 0);
            $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) $r['id'] === $id && (!str_contains($sql, "status = 'Active'") || ($r['status'] ?? 'Active') === 'Active')));
            if (preg_match('/^SELECT\s+rank\s+FROM/i', $sql)) {
                return array_map(static fn($r) => ['rank' => (int) ($r['rank'] ?? 0)], $rows);
            }
            return array_map(static fn($r) => array_merge(['parent_term_id' => 0, 'weight_pct' => 0, 'formative_weight_pct' => 0], $r), $rows);
        }
        if (str_contains($sql, 'FROM exam_terms WHERE parent_term_id = ?')) {
            $ptid = (int) ($p[0] ?? 0);
            $needW = str_contains($sql, 'weight_pct > 0');
            $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) ($r['parent_term_id'] ?? 0) === $ptid && ($r['status'] ?? 'Active') === 'Active' && (!$needW || (float) ($r['weight_pct'] ?? 0) > 0)));
            usort($rows, static fn($a, $b) => ((int) ($a['rank'] ?? 0) <=> (int) ($b['rank'] ?? 0)) ?: ((int) $a['id'] <=> (int) $b['id']));
            return $rows;
        }
        if (str_contains($sql, 'FROM exam_terms WHERE session_id = ?')) {
            $sid = (int) ($p[0] ?? 0);
            $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) ($r['session_id'] ?? 0) === $sid && ($r['status'] ?? 'Active') === 'Active'));
            if (stripos($sql, 'ORDER BY id DESC') !== false) {
                usort($rows, static fn($a, $b) => ((int) $b['id'] <=> (int) $a['id']));
                if (stripos($sql, 'LIMIT 1') !== false) {
                    $rows = $rows ? [$rows[0]] : [];
                }
                if (preg_match('/^SELECT\s+id\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['id' => (int) $r['id']], $rows);
                }
                return $rows;
            }
            usort($rows, static fn($a, $b) => ((int) ($a['rank'] ?? 0) <=> (int) ($b['rank'] ?? 0)) ?: ((int) $a['id'] <=> (int) $b['id']));
            return array_map(static fn($r) => array_merge(['parent_term_id' => 0, 'weight_pct' => 0], $r), $rows);
        }
        if (str_contains($sql, 'FROM exam_parts')) {
            $sid = (int) ($p[0] ?? 0);
            $rows = $this->tables['exam_parts'];
            if ($sid > 0) {
                $rows = array_values(array_filter($rows, static fn($r) => (int) ($r['session_id'] ?? 0) === $sid));
            }
            if (str_contains($sql, "status = 'Active'") || str_contains($sql, "status='Active'")) {
                $rows = array_values(array_filter($rows, static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
            }
            if (stripos($sql, "NOT LIKE '%formative%'") !== false) {
                $rows = array_values(array_filter($rows, static fn($r) => !str_contains(strtolower((string) ($r['part_name'] ?? '')), 'formative')));
            }
            usort($rows, static fn($a, $b) => ((int) ($a['rank'] ?? 0) <=> (int) ($b['rank'] ?? 0)) ?: ((int) $a['id'] <=> (int) $b['id']));
            $rows = array_map(static fn($r) => array_merge(['part_short_name' => $r['part_short_name'] ?? $r['part_name'], 'short_name' => $r['part_short_name'] ?? $r['part_name']], $r), $rows);
            if (stripos($sql, 'LIMIT 1') !== false) {
                return $rows ? [$rows[0]] : [];
            }
            return $rows;
        }
        if (str_contains($sql, 'SELECT DISTINCT term_id FROM exam_assign_subjects')) {
            $cid = (int) $p[0];
            $tids = array_map('intval', array_slice($p, 1));
            $found = [];
            foreach ($this->tables['exam_assign_subjects'] as $r) {
                if ((int) $r['class_id'] === $cid && ($r['status'] ?? 'Active') === 'Active' && (float) ($r['full_mark_exam'] ?? 0) > 0 && in_array((int) $r['term_id'], $tids, true)) {
                    $found[(int) $r['term_id']] = ['term_id' => (int) $r['term_id']];
                }
            }
            return array_values($found);
        }
        if (str_contains($sql, 'SELECT DISTINCT part_id FROM exam_assign_subjects')) {
            $cid = (int) $p[0];
            $tid = (int) $p[1];
            $subId = isset($p[2]) ? (int) $p[2] : 0;
            $found = [];
            foreach ($this->tables['exam_assign_subjects'] as $r) {
                if ((int) $r['class_id'] === $cid && (int) $r['term_id'] === $tid && ($r['status'] ?? 'Active') === 'Active' && (float) ($r['full_mark_exam'] ?? 0) > 0 && ($subId <= 0 || (int) $r['subject_id'] === $subId)) {
                    $found[(int) $r['part_id']] = ['part_id' => (int) $r['part_id']];
                }
            }
            return array_values($found);
        }
        if (str_contains($sql, 'SELECT MAX(pass_mark_subject) FROM exam_assign_subjects')) {
            [$cid, $tid, $subId] = [(int) $p[0], (int) $p[1], (int) $p[2]];
            $max = null;
            foreach ($this->tables['exam_assign_subjects'] as $r) {
                if ((int) $r['class_id'] === $cid && (int) $r['term_id'] === $tid && (int) $r['subject_id'] === $subId && ($r['status'] ?? 'Active') === 'Active' && (float) ($r['full_mark_exam'] ?? 0) > 0) {
                    if (isset($r['pass_mark_subject']) && $r['pass_mark_subject'] !== null) {
                        $max = $max === null ? (float) $r['pass_mark_subject'] : max($max, (float) $r['pass_mark_subject']);
                    }
                }
            }
            return [['max_pm' => $max]];
        }
        if (str_contains($sql, 'FROM exam_assign_subjects eas') && str_contains($sql, 'academic_subjects asub')) {
            $cid = (int) $p[0];
            $tid = (int) $p[1];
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
                    '_sort'            => (int) ($sub['sort_order'] ?? $sub['id']),
                ];
            }
            usort($out, static fn($a, $b) => ($a['_sort'] <=> $b['_sort']) ?: ($a['subject_id'] <=> $b['subject_id']) ?: ($a['part_id'] <=> $b['part_id']));
            return $out;
        }
        if (str_contains($sql, 'FROM exam_assign_subjects eas') && str_contains($sql, 'INNER JOIN exam_parts p')) {
            [$cid, $tid, $subId] = [(int) $p[0], (int) $p[1], (int) $p[2]];
            $partById = array_column($this->tables['exam_parts'], null, 'id');
            $out = [];
            foreach ($this->tables['exam_assign_subjects'] as $eas) {
                if ((int) $eas['class_id'] !== $cid || (int) $eas['term_id'] !== $tid || (int) $eas['subject_id'] !== $subId) { continue; }
                if (($eas['status'] ?? 'Active') !== 'Active' || (float) ($eas['full_mark_exam'] ?? 0) <= 0) { continue; }
                $ep = $partById[(int) $eas['part_id']] ?? null;
                if (!$ep || ($ep['status'] ?? 'Active') !== 'Active') { continue; }
                $out[] = [
                    'part_id'           => (int) $eas['part_id'],
                    'full_mark_subject' => $eas['full_mark_subject'] ?? 100,
                    'pass_mark_subject' => $eas['pass_mark_subject'] ?? null,
                    'full_mark_exam'    => $eas['full_mark_exam'],
                    'part_name'         => $ep['part_name'],
                    'part_short_name'   => $ep['part_short_name'] ?? '',
                    '_rank'             => (int) ($ep['rank'] ?? 1),
                ];
            }
            usort($out, static fn($a, $b) => ($a['_rank'] <=> $b['_rank']) ?: ($a['part_id'] <=> $b['part_id']));
            return $out;
        }
        if (str_contains($sql, 'FROM exam_assign_subjects')) {
            $pi = 0;
            $cols_cond = [];
            if (preg_match_all('/\b(class_id|term_id|part_id|subject_id)\s*=\s*\?/i', $sql, $cm)) {
                foreach ($cm[1] as $cn) {
                    $cols_cond[strtolower($cn)] = (int) ($p[$pi++] ?? 0);
                }
            }
            return array_values(array_filter($this->tables['exam_assign_subjects'], static function ($r) use ($cols_cond): bool {
                if (($r['status'] ?? 'Active') !== 'Active' || (float) ($r['full_mark_exam'] ?? 0) <= 0) { return false; }
                foreach ($cols_cond as $k => $v) {
                    if ((int) ($r[$k] ?? 0) !== $v) { return false; }
                }
                return true;
            }));
        }
        if (str_contains($sql, 'SELECT DISTINCT term_id FROM exam_marks')) {
            $cid = (int) $p[0];
            $tids = array_map('intval', array_slice($p, 1));
            $found = [];
            foreach ($this->tables['exam_marks'] as $m) {
                if ((int) $m['class_id'] === $cid && $m['marks_obtained'] !== null && in_array((int) $m['term_id'], $tids, true)) {
                    $found[(int) $m['term_id']] = ['term_id' => (int) $m['term_id']];
                }
            }
            return array_values($found);
        }
        if (str_contains($sql, 'FROM exam_marks') && str_contains($sql, 'GROUP BY student_id, subject_id, term_id')) {
            preg_match('/term_id IN \(([^)]+)\)/', $sql, $mt);
            $nT = substr_count($mt[1] ?? '?', '?');
            $tids = array_map('intval', array_slice($p, 0, $nT));
            $stids = array_map('intval', array_slice($p, $nT));
            $agg = [];
            foreach ($this->tables['exam_marks'] as $m) {
                if (!in_array((int) $m['term_id'], $tids, true) || !in_array((int) $m['student_id'], $stids, true)) { continue; }
                $k = $m['student_id'] . ':' . $m['subject_id'] . ':' . $m['term_id'];
                if (!isset($agg[$k])) {
                    $agg[$k] = ['student_id' => (int) $m['student_id'], 'subject_id' => (int) $m['subject_id'], 'term_id' => (int) $m['term_id'], 'm' => 0.0, 'cnt' => 0];
                }
                if ($m['marks_obtained'] !== null) {
                    $agg[$k]['m'] += (float) $m['marks_obtained'];
                    $agg[$k]['cnt']++;
                }
            }
            return array_values($agg);
        }
        if (str_contains($sql, 'FROM exam_marks') && str_contains($sql, 'GROUP BY student_id, subject_id')) {
            preg_match('/term_id IN \(([^)]+)\)/', $sql, $mt);
            preg_match('/student_id IN \(([^)]+)\)/', $sql, $ms);
            $nT = substr_count($mt[1] ?? '?', '?');
            $nS = substr_count($ms[1] ?? '?', '?');
            $tids = array_map('intval', array_slice($p, 0, $nT));
            $stids = array_map('intval', array_slice($p, $nT, $nS));
            $subIds = array_map('intval', array_slice($p, $nT + $nS));
            $agg = [];
            foreach ($this->tables['exam_marks'] as $m) {
                if (!in_array((int) $m['term_id'], $tids, true) || !in_array((int) $m['student_id'], $stids, true) || !in_array((int) $m['subject_id'], $subIds, true)) { continue; }
                $k = $m['student_id'] . ':' . $m['subject_id'];
                if (!isset($agg[$k])) {
                    $agg[$k] = ['student_id' => (int) $m['student_id'], 'subject_id' => (int) $m['subject_id'], 'total_m' => 0.0, 'cnt' => 0];
                }
                if ($m['marks_obtained'] !== null) {
                    $agg[$k]['total_m'] += (float) $m['marks_obtained'];
                    $agg[$k]['cnt']++;
                }
            }
            return array_values($agg);
        }
        if (str_contains($sql, 'FROM exam_marks') && str_contains($sql, 'GROUP BY student_id')) {
            $pi = 0;
            $tids = null; $subId = null; $partIds = null; $stids = null;
            if (preg_match_all('/\b(term_id|subject_id|part_id|student_id)\s*(=|IN)\s*(\([^)]+\)|\?)/i', $sql, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $col = strtolower($m[1]);
                    $op = strtoupper($m[2]);
                    $rhs = $m[3];
                    if ($op === '=' && $rhs === '?') {
                        $val = (int) ($p[$pi++] ?? 0);
                        if ($col === 'term_id') { $tids = [$val]; }
                        elseif ($col === 'subject_id') { $subId = $val; }
                        elseif ($col === 'part_id') { $partIds = [$val]; }
                        elseif ($col === 'student_id') { $stids = [$val]; }
                    } elseif ($op === 'IN') {
                        $cnt = substr_count($rhs, '?');
                        $vals = $cnt > 0 ? array_map('intval', array_slice($p, $pi, $cnt)) : [];
                        $pi += $cnt;
                        if ($col === 'term_id') { $tids = $vals; }
                        elseif ($col === 'part_id') { $partIds = $vals; }
                        elseif ($col === 'student_id') { $stids = $vals; }
                    }
                }
            }
            $agg = [];
            foreach ($this->tables['exam_marks'] as $m) {
                if ($tids !== null && !in_array((int) $m['term_id'], $tids, true)) { continue; }
                if ($subId !== null && (int) $m['subject_id'] !== $subId) { continue; }
                if ($partIds !== null && !in_array((int) $m['part_id'], $partIds, true)) { continue; }
                if ($stids !== null && !in_array((int) $m['student_id'], $stids, true)) { continue; }
                $stid = (int) $m['student_id'];
                if (!isset($agg[$stid])) {
                    $agg[$stid] = ['student_id' => $stid, 'total_obt' => 0.0, 'cnt' => 0];
                }
                if ($m['marks_obtained'] !== null) {
                    $agg[$stid]['total_obt'] += (float) $m['marks_obtained'];
                    $agg[$stid]['cnt']++;
                }
            }
            return array_values($agg);
        }
        if (str_contains($sql, 'FROM exam_marks')) {
            $pi = 0;
            $tids = null; $partIds = null; $subIds = null; $stids = null;
            if (preg_match_all('/\b(term_id|subject_id|part_id|student_id)\s*(=|IN)\s*(\([^)]+\)|\?)/i', $sql, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $col = strtolower($m[1]);
                    $op = strtoupper($m[2]);
                    $rhs = $m[3];
                    if ($op === '=' && $rhs === '?') {
                        $val = (int) ($p[$pi++] ?? 0);
                        if ($col === 'term_id') { $tids = [$val]; }
                        elseif ($col === 'subject_id') { $subIds = [$val]; }
                        elseif ($col === 'part_id') { $partIds = [$val]; }
                        elseif ($col === 'student_id') { $stids = [$val]; }
                    } elseif ($op === 'IN') {
                        $cnt = substr_count($rhs, '?');
                        $vals = $cnt > 0 ? array_map('intval', array_slice($p, $pi, $cnt)) : [];
                        $pi += $cnt;
                        if ($col === 'term_id') { $tids = $vals; }
                        elseif ($col === 'subject_id') { $subIds = $vals; }
                        elseif ($col === 'part_id') { $partIds = $vals; }
                        elseif ($col === 'student_id') { $stids = $vals; }
                    }
                }
            }
            return array_values(array_filter($this->tables['exam_marks'], static function ($m) use ($tids, $partIds, $subIds, $stids): bool {
                if ($tids !== null && !in_array((int) $m['term_id'], $tids, true)) { return false; }
                if ($partIds !== null && !in_array((int) $m['part_id'], $partIds, true)) { return false; }
                if ($subIds !== null && !in_array((int) $m['subject_id'], $subIds, true)) { return false; }
                if ($stids !== null && !in_array((int) $m['student_id'], $stids, true)) { return false; }
                return true;
            }));
        }
        return [];
    }
}

$failures = [];
function spec_check(bool $cond, string $label): void
{
    global $failures;
    if ($cond) {
        echo "PASS: {$label}\n";
    } else {
        echo "FAIL: {$label}\n";
        $failures[] = $label;
    }
}

// =========================================================================
// 1. Target Class Detection (Play, Nursery, KG vs Upper Classes)
// =========================================================================
spec_check(rc_is_early_childhood_class('Play'), 'Detects Play as early-childhood target class');
spec_check(rc_is_early_childhood_class('Play Group'), 'Detects Play Group as early-childhood target class');
spec_check(rc_is_early_childhood_class('Nursery'), 'Detects Nursery as early-childhood target class');
spec_check(rc_is_early_childhood_class('KG') && rc_is_early_childhood_class('K.G.') && rc_is_early_childhood_class('Kindergarten'), 'Detects KG / K.G. / Kindergarten as early-childhood target class');
spec_check(rc_is_early_childhood_class('প্লে') && rc_is_early_childhood_class('নার্সারি') && rc_is_early_childhood_class('কেজি'), 'Detects Bangla Play/Nursery/KG names');
spec_check(!rc_is_early_childhood_class('Class 6') && !rc_is_early_childhood_class('Class One') && !rc_is_early_childhood_class('Class 10'), 'Does NOT false-match upper classes (Class 1..10)');

// =========================================================================
// 2. Build In-Memory Fixture for Play, Nursery, KG & Upper Class (Class 6)
// =========================================================================
$pdo = new SpecInMemoryPDO();
$pdo->tables['academic_sessions'][] = ['id' => 1, 'session_name' => '2026', 'is_current_session' => 1];
$pdo->tables['academic_classes'] = [
    ['id' => 1, 'class_name' => 'Play',    'class_code' => 'PLAY', 'rank' => 1, 'status' => 'Active'],
    ['id' => 2, 'class_name' => 'Nursery', 'class_code' => 'NUR',  'rank' => 2, 'status' => 'Active'],
    ['id' => 3, 'class_name' => 'KG',      'class_code' => 'KG',   'rank' => 3, 'status' => 'Active'],
    ['id' => 6, 'class_name' => 'Class 6', 'class_code' => '6',    'rank' => 9, 'status' => 'Active'],
];
$pdo->tables['exam_terms'] = [
    ['id' => 10, 'session_id' => 1, 'term_name' => '1st Monthly Exam', 'rank' => 1, 'parent_term_id' => 0, 'weight_pct' => 0, 'status' => 'Active'],
    ['id' => 20, 'session_id' => 1, 'term_name' => 'First Term Exam',  'rank' => 2, 'parent_term_id' => 0, 'weight_pct' => 0, 'status' => 'Active'],
];
$pdo->tables['exam_parts'] = [
    ['id' => 1, 'session_id' => 1, 'part_name' => 'Written',   'part_short_name' => 'Written',   'rank' => 1, 'status' => 'Active'],
    ['id' => 2, 'session_id' => 1, 'part_name' => 'Oral',      'part_short_name' => 'Oral',      'rank' => 2, 'status' => 'Active'],
    ['id' => 3, 'session_id' => 1, 'part_name' => 'Formative', 'part_short_name' => 'Formative', 'rank' => 3, 'status' => 'Active'],
    ['id' => 4, 'session_id' => 1, 'part_name' => 'Monthly',   'part_short_name' => 'Monthly',   'rank' => 4, 'status' => 'Active'],
    ['id' => 5, 'session_id' => 1, 'part_name' => 'MCQ',       'part_short_name' => 'MCQ',       'rank' => 5, 'status' => 'Active'],
];

$grade_bands = [
    ['grade_letter' => 'A+', 'gpa' => 5.00, 'mark_from' => 80, 'mark_to' => 100, 'remarks' => 'Excellent'],
    ['grade_letter' => 'A',  'gpa' => 4.00, 'mark_from' => 70, 'mark_to' => 79,  'remarks' => 'Very Good'],
    ['grade_letter' => 'A-', 'gpa' => 3.50, 'mark_from' => 60, 'mark_to' => 69,  'remarks' => 'Good'],
    ['grade_letter' => 'B',  'gpa' => 3.00, 'mark_from' => 50, 'mark_to' => 59,  'remarks' => 'Average'],
    ['grade_letter' => 'C',  'gpa' => 2.00, 'mark_from' => 40, 'mark_to' => 49,  'remarks' => 'Satisfactory'],
    ['grade_letter' => 'D',  'gpa' => 1.00, 'mark_from' => 33, 'mark_to' => 39,  'remarks' => 'Pass'],
    ['grade_letter' => 'F',  'gpa' => 0.00, 'mark_from' => 0,  'mark_to' => 32,  'remarks' => 'Fail'],
];

// Subjects:
// Play (class 1): Subject 101 (Bangla) -> Full Marks = 50, Pass Marks = 20, Written = 40, Oral NOT set (Monthly auto = 10)
// KG   (class 3): Subject 301 (English) -> Full Marks = 50, Pass Marks = 17, Written = 30, Oral = 5, Formative = 5 (Monthly auto = 10)
// Class 6 (class 6): Subject 601 (Math) -> Legacy upper class: Written/CQ = 70, MCQ = 30 (pass_mark_exam=10, pass_individual=1), pass_mark_subject = NULL
$pdo->tables['academic_subjects'] = [
    ['id' => 101, 'class_id' => 1, 'subject_name' => 'Bangla',      'subject_code' => '101', 'full_marks' => 50,  'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active'],
    ['id' => 301, 'class_id' => 3, 'subject_name' => 'English',     'subject_code' => '301', 'full_marks' => 50,  'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active'],
    ['id' => 601, 'class_id' => 6, 'subject_name' => 'Mathematics', 'subject_code' => '601', 'full_marks' => 100, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active'],
];

$pdo->tables['exam_assign_subjects'] = [
    // Monthly Exam (term 10) assignments (Play: 10, KG: 10, Class 6: 20)
    ['id' => 1, 'session_id' => 1, 'class_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 10, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ['id' => 2, 'session_id' => 1, 'class_id' => 3, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 301, 'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 10, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ['id' => 9, 'session_id' => 1, 'class_id' => 6, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 601, 'full_mark_subject' => 20, 'pass_mark_subject' => 6.6, 'full_mark_exam' => 20, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],

    // First Term (term 20) Play Bangla: Full 50, Pass 20, Written 40 ONLY (Oral NOT set!)
    ['id' => 3, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],

    // First Term (term 20) KG English: Full 50, Pass 17, Written 30 + Oral 5 + Formative 5
    ['id' => 4, 'session_id' => 1, 'class_id' => 3, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 301, 'full_mark_subject' => 50, 'pass_mark_subject' => 17, 'full_mark_exam' => 30, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ['id' => 5, 'session_id' => 1, 'class_id' => 3, 'term_id' => 20, 'part_id' => 2, 'subject_id' => 301, 'full_mark_subject' => 50, 'pass_mark_subject' => 17, 'full_mark_exam' => 5,  'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ['id' => 6, 'session_id' => 1, 'class_id' => 3, 'term_id' => 20, 'part_id' => 3, 'subject_id' => 301, 'full_mark_subject' => 50, 'pass_mark_subject' => 17, 'full_mark_exam' => 5,  'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],

    // First Term (term 20) Upper Class 6 Math: Full 100, Pass 35, Written 60 + MCQ 20 (Oral NOT set; Monthly auto = 20!)
    ['id' => 7, 'session_id' => 1, 'class_id' => 6, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 601, 'full_mark_subject' => 100, 'pass_mark_subject' => 35, 'full_mark_exam' => 60, 'pass_mark_exam' => 23, 'pass_individual' => 1, 'fail_on_absent' => 1, 'status' => 'Active'],
    ['id' => 8, 'session_id' => 1, 'class_id' => 6, 'term_id' => 20, 'part_id' => 5, 'subject_id' => 601, 'full_mark_subject' => 100, 'pass_mark_subject' => 35, 'full_mark_exam' => 20, 'pass_mark_exam' => 10, 'pass_individual' => 1, 'fail_on_absent' => 1, 'status' => 'Active'],
];

// Play Students:
//   Student 1001: Written = 12/40 (30%, < 33% of Written!) + Monthly = 8/10 -> Total = 20 >= Pass 20 -> PASS!
//   Student 1002: Written = 22/40 + Monthly NOT ENTERED (Pending -> 0)     -> Total = 22 >= Pass 20 -> PASS!
//   Student 1003: Written = 18/40 (36% of 50!) + Monthly NOT ENTERED (0)   -> Total = 18 <  Pass 20 -> FAIL!
$pdo->tables['students'] = [
    ['id' => 1001, 'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'P-01', 'roll_no' => '1', 'name_en' => 'Ayesha Play', 'religion' => 'Islam', 'status' => 'Active'],
    ['id' => 1002, 'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'P-02', 'roll_no' => '2', 'name_en' => 'Rohan Play',  'religion' => 'Islam', 'status' => 'Active'],
    ['id' => 1003, 'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'P-03', 'roll_no' => '3', 'name_en' => 'Mim Play',    'religion' => 'Islam', 'status' => 'Active'],
    ['id' => 3001, 'session_id' => 1, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'K-01', 'roll_no' => '1', 'name_en' => 'Tanvir KG',   'religion' => 'Islam', 'status' => 'Active'],
    ['id' => 6001, 'session_id' => 1, 'class_id' => 6, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'C6-01', 'roll_no' => '1', 'name_en' => 'Sakib Six',  'religion' => 'Islam', 'status' => 'Active'],
    ['id' => 6002, 'session_id' => 1, 'class_id' => 6, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'C6-02', 'roll_no' => '2', 'name_en' => 'Nadia Six',  'religion' => 'Islam', 'status' => 'Active'],
];

$pdo->tables['exam_marks'] = [
    // Monthly Exam (term 10): Student 1001 (8/10), Student 3001 (7/10), Student 6001 (16/20); 1002, 1003 & 6002 pending!
    ['id' => 1, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'marks_obtained' => 8],
    ['id' => 2, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 301, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 3001, 'marks_obtained' => 7],
    ['id' => 9, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 601, 'class_id' => 6, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 6001, 'marks_obtained' => 16],

    // First Term (term 20) Play Bangla Written
    ['id' => 3, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'marks_obtained' => 12],
    ['id' => 4, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'marks_obtained' => 22],
    ['id' => 5, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1003, 'marks_obtained' => 18],

    // First Term (term 20) KG English: Written = 6 (<33% of 30!), Oral = 4, Formative = 3 (+ Monthly 7 = 20 >= Pass 17)
    ['id' => 6, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 301, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 3001, 'marks_obtained' => 6],
    ['id' => 7, 'session_id' => 1, 'term_id' => 20, 'part_id' => 2, 'subject_id' => 301, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 3001, 'marks_obtained' => 4],
    ['id' => 8, 'session_id' => 1, 'term_id' => 20, 'part_id' => 3, 'subject_id' => 301, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 3001, 'marks_obtained' => 3],
];

// =========================================================================
// 3. Verify Assign Exam Part Filtering & Marks Entry Dropdown Filtering
// =========================================================================
$assign_parts = rc_filter_assignable_parts($pdo, $pdo->tables['exam_parts'], 20);
$assign_part_names = array_column($assign_parts, 'part_name');
spec_check(!in_array('Monthly', $assign_part_names, true), 'Assign Exam excludes manual Monthly part in non-Monthly terms');

$play_me_parts = rc_filter_assignable_parts($pdo, $pdo->tables['exam_parts'], 20, 1, 101, true);
$play_me_names = array_column($play_me_parts, 'part_name');
spec_check($play_me_names === ['Written'], 'Marks Entry part list for Play hides unset Oral and manual Monthly (only Written shown)');

$kg_me_parts = rc_filter_assignable_parts($pdo, $pdo->tables['exam_parts'], 20, 3, 301, true);
$kg_me_names = array_column($kg_me_parts, 'part_name');
spec_check($kg_me_names === ['Written', 'Oral', 'Formative'], 'Marks Entry part list for KG shows Written, Oral, Formative when enabled');

// =========================================================================
// 4. Verify Marks Entry Editable Monthly Exam HTML & Pre-Population
// =========================================================================
$_SESSION['is_super_admin'] = 1;
$play_stus = array_slice($pdo->tables['students'], 0, 3);
$play_subcols = mes_load_subterm_columns($pdo, 1, 20, 101, [1001, 1002, 1003]);
spec_check(
    count($play_subcols) === 1
    && $play_subcols[0]['editable'] === true
    && (float) $play_subcols[0]['scaled_full'] === 10.0
    && (float) $play_subcols[0]['raw_full'] === 10.0
    && (float) $play_subcols[0]['max'] === 10.0
    && abs((float) $play_subcols[0]['scale'] - 1.0) < 0.0001,
    'mes_load_subterm_columns creates editable 10-mark Monthly Exam column for Play (50 - 40 = 10)'
);
spec_check((float) $play_subcols[0]['values'][1001] === 8.0 && $play_subcols[0]['pending'][1001] === false,
    'Student 1001 Monthly Exam mark pre-populated as 8 from 1st Monthly Exam');
spec_check($play_subcols[0]['values'][1002] === null && $play_subcols[0]['pending'][1002] === true,
    'Student 1002 missing Monthly Exam mark returns null (empty) with pending=true');

$_SESSION['csrf_token'] = 'test_csrf_token';
ob_start();
mes_render_multipart_subject_form(
    $pdo,
    1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    $play_stus,
    [1001 => [1 => 12], 1002 => [1 => 22], 1003 => [1 => 18]],
    [],
    true,
    $play_subcols
);
$me_html = (string) ob_get_clean();

$inp_1001_match = preg_match('/<input[^>]*name="marks_subterm\[1001\]\[10\]"[^>]*>/', $me_html, $m1001) === 1;
$inp_1002_match = preg_match('/<input[^>]*name="marks_subterm\[1002\]\[10\]"[^>]*>/', $me_html, $m1002) === 1;
$inp_1001_html = $m1001[0] ?? '';
$inp_1002_html = $m1002[0] ?? '';

spec_check(
    str_contains($me_html, 'From Monthly Exam')
    && !str_contains($me_html, 'Read-only')
    && !str_contains($me_html, '>Pending<'),
    'Marks Entry HTML renders "From Monthly Exam" badge without "Read-only" or "Pending" badge'
);
spec_check(
    !str_contains($me_html, 'Oral')
    && $inp_1001_match
    && str_contains($inp_1001_html, 'value="8"')
    && str_contains($inp_1001_html, 'data-editable="1"')
    && !preg_match('/\b(readonly|disabled)\b/i', $inp_1001_html)
    && !str_contains($inp_1001_html, 'tabindex="-1"'),
    'Marks Entry HTML hides unset Oral and renders editable pre-populated Monthly input (value="8", no readonly/disabled)'
);
spec_check(
    $inp_1002_match
    && str_contains($inp_1002_html, 'value=""')
    && str_contains($inp_1002_html, 'data-editable="1"')
    && !preg_match('/\b(readonly|disabled)\b/i', $inp_1002_html),
    'Marks Entry HTML renders empty editable Monthly input (value="") when Monthly Exam mark is missing'
);
spec_check(str_contains($me_html, 'max="40"') && str_contains($me_html, 'Overall Pass Mark: 20'),
    'Marks Entry HTML enforces Written max="40" and displays Overall Pass Mark: 20');
spec_check(
    preg_match('/data-row-total="1001">20</', $me_html) === 1
    && preg_match('/data-row-total="1002">22</', $me_html) === 1
    && preg_match('/data-row-total="1003">18</', $me_html) === 1,
    'Marks Entry HTML computes live Total Marks = Written + Monthly (20, 22, 18)'
);

// =========================================================================
// 5. Verify Play Result Calculation & Conditional Oral Hiding in Result Sheets
// =========================================================================
$play_defs_orig = rc_get_subject_defs($pdo, 1, 20, 0);
$play_marks_orig = [
    1001 => [101 => [1 => 12]],
    1002 => [101 => [1 => 22]],
    1003 => [101 => [1 => 18]],
];
$play_prep = rc_apply_term_monthly_and_composition($pdo, 1, 20, 0, $play_defs_orig, $play_marks_orig, [], [1001, 1002, 1003]);

$res_1001 = rc_student_result($play_prep['defs'], $play_prep['marks'][1001], [], $grade_bands);
$res_1002 = rc_student_result($play_prep['defs'], $play_prep['marks'][1002], [], $grade_bands);
$res_1003 = rc_student_result($play_prep['defs'], $play_prep['marks'][1003], [], $grade_bands);

spec_check(
    !$res_1001['overall_fail'] && (float) $res_1001['obtained_total'] === 20.0 && (float) $res_1001['full_total'] === 50.0 && $res_1001['overall_gl'] === 'C',
    'Play Student 1001: Written 12/40 (30%) + Monthly 8/10 = Total 20/50 >= Pass 20 -> PASS (Grade C, NOT failed on Written!)'
);
spec_check(
    !$res_1002['overall_fail'] && (float) $res_1002['obtained_total'] === 22.0 && $res_1002['overall_gl'] === 'C',
    'Play Student 1002: Written 22/40 + Pending Monthly (0) = Total 22/50 >= Pass 20 -> PASS (Grade C)'
);
spec_check(
    $res_1003['overall_fail'] && (float) $res_1003['obtained_total'] === 18.0 && $res_1003['overall_gl'] === 'F' && (float) $res_1003['overall_gpa'] === 0.0,
    'Play Student 1003: Written 18/40 (36% of 50) + Pending Monthly (0) = Total 18/50 < Pass 20 -> STRICT FAIL (F, 0.00)'
);

// Custom Column visibility filter for Play when Oral is NOT set
$play_vis_cols = rc_filter_visible_result_columns($pdo, 1, 20, $play_defs_orig, rc_default_custom_columns(), array_column($pdo->tables['exam_parts'], null, 'id'));
spec_check(!in_array('oral', $play_vis_cols, true) && in_array('written', $play_vis_cols, true) && in_array('monthly', $play_vis_cols, true),
    'rc_filter_visible_result_columns removes Oral from Play report/tabulation columns when Oral is unset');

// Blank Sheet Oral hiding for Play when Oral is unset
$play_bs_html = ebs_render_marks_sheet([
    'template'       => 'formative_oral_monthly',
    'inst'           => ['name' => 'Demo School', 'address' => '', 'phone' => '', 'email' => '', 'website' => '', 'eiin' => '', 'logo' => '', 'slogan' => '', 'principal_label' => 'Principal'],
    'students'       => $play_stus,
    'session_name'   => '2026',
    'class_name'     => 'Play',
    'shift_name'     => 'Morning',
    'section_name'   => 'A',
    'term_name'      => 'First Term',
    'subject_name'   => 'Bangla',
    'full_marks'     => 50,
    'pass_marks'     => 20,
    'hide_oral'      => true,
]);
spec_check(!str_contains($play_bs_html, '>Oral<') && str_contains($play_bs_html, '>Written<') && str_contains($play_bs_html, '50 (Pass: 20)'),
    'Marks Entry Blank Sheet hides Oral when Oral is unset for Play and shows Full 50 (Pass: 20)');

// =========================================================================
// 6. Verify KG (Written 30 + Oral 5 + Formative 5 + Monthly 10 = 50, Pass 17)
// =========================================================================
$kg_defs_orig = rc_get_subject_defs($pdo, 3, 20, 0);
$kg_marks_orig = [3001 => [301 => [1 => 6, 2 => 4, 3 => 3]]];
$kg_prep = rc_apply_term_monthly_and_composition($pdo, 3, 20, 0, $kg_defs_orig, $kg_marks_orig, [], [3001]);
$res_kg = rc_student_result($kg_prep['defs'], $kg_prep['marks'][3001], [], $grade_bands);

spec_check(
    !$res_kg['overall_fail'] && (float) $res_kg['obtained_total'] === 20.0 && (float) $res_kg['full_total'] === 50.0,
    'KG Student 3001: Written 6 + Oral 4 + Formative 3 + Monthly 7 = Total 20/50 >= Pass 17 -> PASS'
);
$kg_vis_cols = rc_filter_visible_result_columns($pdo, 3, 20, $kg_defs_orig, rc_default_custom_columns(), array_column($pdo->tables['exam_parts'], null, 'id'));
spec_check(in_array('oral', $kg_vis_cols, true) && in_array('formative', $kg_vis_cols, true),
    'rc_filter_visible_result_columns keeps Oral in KG report/tabulation columns when Oral IS set in Assign Exam');

// =========================================================================
// 7. Verify Upper Classes (Class 6) Follow the EXACT SAME Unified Rules
// =========================================================================
$c6_defs_orig = rc_get_subject_defs($pdo, 6, 20, 0);
$c6_marks_orig = [
    // Student 6001: Written 15/60 (25%) + MCQ 4/20 (20%) + Monthly 16/20 = Total 35/100 >= Pass 35 -> PASS!
    6001 => [601 => [1 => 15, 5 => 4]],
    // Student 6002: Written 20/60 + MCQ 14/20 + Pending Monthly (0) = Total 34/100 < Pass 35 -> STRICT FAIL!
    6002 => [601 => [1 => 20, 5 => 14]],
];
$c6_prep = rc_apply_term_monthly_and_composition($pdo, 6, 20, 0, $c6_defs_orig, $c6_marks_orig, [], [6001, 6002]);
$res_c6_pass = rc_student_result($c6_prep['defs'], $c6_prep['marks'][6001], [], $grade_bands);
$res_c6_fail = rc_student_result($c6_prep['defs'], $c6_prep['marks'][6002], [], $grade_bands);
$c6_vis_cols = rc_filter_visible_result_columns($pdo, 6, 20, $c6_defs_orig, ['formative', 'written', 'oral', 'monthly', 'total'], array_column($pdo->tables['exam_parts'], null, 'id'));
$c6_subcols  = mes_load_subterm_columns($pdo, 6, 20, 601, [6001, 6002]);

spec_check(
    count($c6_subcols) === 1 && $c6_subcols[0]['editable'] === true && (float) $c6_subcols[0]['scaled_full'] === 20.0
    && (float) $c6_subcols[0]['values'][6001] === 16.0 && $c6_subcols[0]['values'][6002] === null && $c6_subcols[0]['pending'][6002] === true,
    'Upper Class (Class 6): auto-fetches editable 20-mark Monthly Exam column (16 for 6001, null/empty Pending for 6002)'
);
spec_check(
    $res_c6_pass['overall_fail'] === false && (float) $res_c6_pass['obtained_total'] === 35.0 && $res_c6_pass['overall_gl'] === 'D',
    'Upper Class (Class 6): Written 15/60 + MCQ 4/20 + Monthly 16/20 = Total 35/100 >= Pass 35 -> PASS (no component-level fail!)'
);
spec_check(
    $res_c6_fail['overall_fail'] === true && (float) $res_c6_fail['obtained_total'] === 34.0 && $res_c6_fail['overall_gl'] === 'F',
    'Upper Class (Class 6): Written 20/60 + MCQ 14/20 + Pending Monthly 0 = Total 34/100 < Pass 35 -> STRICT FAIL (F)'
);
spec_check(!in_array('oral', $c6_vis_cols, true) && in_array('written', $c6_vis_cols, true) && in_array('monthly', $c6_vis_cols, true),
    'Upper Class (Class 6): hides unset Oral column in Result sheets just like Play/Nursery/KG');

// Exam Models part sum validation allows both exact sum and Monthly gap, and rejects sum > Full Mark
spec_check(
    em_validate_subject_parts(100, [1 => 70, 5 => 30])['ok'] === true
    && em_validate_subject_parts(50, [1 => 40])['ok'] === true
    && em_validate_subject_parts(50, [1 => 45, 2 => 10])['ok'] === false,
    'Exam Models helper supports both sum == Full Mark and sum < Full Mark (+Monthly Auto) while blocking sum > Full Mark'
);

// =========================================================================
// 8. Live HTML Render Check on admin/result_assign_exams.php & report_card_custom_columns.php
// =========================================================================
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['view' => 'add', 'class_id' => '1', 'term_id' => '20'];
ob_start();
include __DIR__ . '/../admin/result_assign_exams.php';
$ae_play_html = (string) ob_get_clean();

spec_check(
    str_contains($ae_play_html, 'name="full_mark_subject[101]"')
    && str_contains($ae_play_html, 'name="pass_mark_subject[101]"')
    && str_contains($ae_play_html, 'value="20"')
    && str_contains($ae_play_html, 'name="part_full[101][1]"')
    && !str_contains($ae_play_html, 'name="part_pass[101][1]"')
    && !str_contains($ae_play_html, '<span>Monthly</span>'),
    'Live render of result_assign_exams.php (Play): has Full Mark (50) + Pass Mark (20) + Written Max (40), NO Written Pass Mark input, NO manual Monthly part'
);

$_GET = ['view' => 'add', 'class_id' => '6', 'term_id' => '20'];
ob_start();
include __DIR__ . '/../admin/result_assign_exams.php';
$ae_c6_html = (string) ob_get_clean();

spec_check(
    str_contains($ae_c6_html, 'name="full_mark_subject[601]"')
    && str_contains($ae_c6_html, 'name="pass_mark_subject[601]"')
    && str_contains($ae_c6_html, 'name="part_full[601][1]"')
    && !str_contains($ae_c6_html, 'name="part_pass[601][1]"')
    && str_contains($ae_c6_html, 'name="part_full[601][5]"')
    && !str_contains($ae_c6_html, 'name="part_pass[601][5]"')
    && !str_contains($ae_c6_html, 'Pass Ind.?')
    && !str_contains($ae_c6_html, '<span>Monthly</span>'),
    'Live render of result_assign_exams.php (Upper Class 6): Full Mark + Pass Mark + Max Marks only, NO component Pass Mark inputs, NO manual Monthly'
);

// Render Custom Column Breakdown Report Card partial for Play (Oral unset -> hidden)
if (!function_exists('rcv')) {
    function rcv($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}
$selected_cols = $play_vis_cols;
$rc_avail_cols = rc_available_result_columns($pdo, 1, 1, 20);
$subterm_m = rc_load_subterm_monthly_marks($pdo, 20, 1, [1001]);
$cc_resolved = rc_resolve_subject_component_cells($pdo, 1, 1, 20, $play_defs_orig, $play_marks_orig[1001], [], null, [], $subterm_m[1001] ?? [], $selected_cols);
$rep = ['subject_highest' => [101 => 22], 'arabic' => null];
$rc_settings = [];
$rc_show_powered = true;
$subject_rows = $res_1001['subject_rows'];
$overall_remarks = $res_1001['overall_remarks'];
$overall_fail = $res_1001['overall_fail'];
$percentage = $res_1001['percentage'];
$full_total = $res_1001['full_total'];
$obtained_total = $res_1001['obtained_total'];
$overall_gpa = $res_1001['overall_gpa'];
$overall_gl = $res_1001['overall_gl'];
$fail_subject_count = $res_1001['fail_subject_count'];
$rc_idx = 0;
$reports = [$rep];
$RC_WATERMARK = false; $RC_PHOTO_QR = false; $RC_BANNER = false; $RC_ROLL = true; $RC_MEDIUM = false;
$RC_FINAL_GL_GP = true; $RC_PART_PERCENT = true; $RC_FAIL_COUNT = true; $RC_ATTEND = false; $RC_SHOW_ABSENT = false;
$RC_PASS_FAIL_SUM = false; $RC_REMARKS = true; $RC_DISCIPLINE = false; $RC_INTERPRET = false;
$show_merit = false; $class_position = null;
$inst_logo = ''; $inst_banner = ''; $inst_display_name = 'Demo School'; $addr_line = ''; $inst_eiin = ''; $inst_phone = ''; $institute = [];
$term_name = 'First Term Exam'; $sheet_session_name = '2026';
$student = array_merge($pdo->tables['students'][0], ['class_name' => 'Play', 'section_name' => 'A', 'shift_name' => 'Morning', 'father_name' => 'F', 'mother_name' => 'M']);
$parts = $pdo->tables['exam_parts'];
$left_sig = 'Teacher'; $middle_sig = 'Guardian'; $right_sig = 'Headmaster';

ob_start();
include __DIR__ . '/../admin/partials/report_card_custom_columns.php';
$rc_play_html = (string) ob_get_clean();

spec_check(
    !str_contains($rc_play_html, '<th>Oral')
    && str_contains($rc_play_html, '<th>Written')
    && str_contains($rc_play_html, '<th>Monthly')
    && str_contains($rc_play_html, 'Passed'),
    'Live render of report_card_custom_columns.php (Play): hides unset Oral column, renders Written + Monthly + Total, and marks student Passed'
);

// =========================================================================
// 9. Editable Monthly Save-Back Sync & Edge Cases (Milestone 2)
// =========================================================================
$makeBasePdo = static function () use ($pdo): SpecInMemoryPDO {
    $db = new SpecInMemoryPDO();
    $db->tables = unserialize(serialize($pdo->tables));
    foreach ($db->tables['students'] as &$stRow) {
        $stRow['is_current'] = 1;
        $stRow['branch_id'] = 1;
    }
    unset($stRow);
    return $db;
};
$findMonthlyMark = static function (SpecInMemoryPDO $db, int $termId, int $subjectId, int $studentId, ?int $partId = null): ?float {
    $sum = 0.0;
    $found = false;
    foreach ($db->tables['exam_marks'] as $r) {
        if ((int) $r['term_id'] === $termId && (int) $r['subject_id'] === $subjectId && (int) $r['student_id'] === $studentId) {
            if ($partId !== null && (int) $r['part_id'] !== $partId) { continue; }
            if ($r['marks_obtained'] !== null) {
                $sum += (float) $r['marks_obtained'];
                $found = true;
            }
        }
    }
    return $found ? round($sum, 2) : null;
};

// 9A. Insert missing Monthly mark (1002), update existing Monthly mark (1001), explicit 0 & clear "" (1003), + Absent -> Present
$db9a = $makeBasePdo();
$db9a->tables['exam_attendance_subject'][] = [
    'id' => 1, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101,
    'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Absent',
];
$save9a = mes_save_subterm_marks($db9a, [
    'session_id'    => 1,
    'class_id'      => 1,
    'shift_id'      => 1,
    'section_id'    => 1,
    'term_id'       => 20,
    'subject_id'    => 101,
    'marks_subterm' => [
        1001 => [10 => '5'],   // was 8 -> 5 (12 + 5 = 17 < 20 -> FAIL)
        1002 => [10 => '9'],   // was missing -> 9 (22 + 9 = 31 >= 20 -> PASS)
        1003 => [10 => '0'],   // explicit 0
    ],
]);
$att1002 = '';
foreach ($db9a->tables['exam_attendance_subject'] as $ar) {
    if ((int) $ar['term_id'] === 10 && (int) $ar['student_id'] === 1002) {
        $att1002 = (string) $ar['status'];
    }
}
spec_check(
    $save9a['count'] === 3
    && $findMonthlyMark($db9a, 10, 101, 1001) === 5.0
    && $findMonthlyMark($db9a, 10, 101, 1002) === 9.0
    && $findMonthlyMark($db9a, 10, 101, 1003) === 0.0
    && $att1002 === 'Present',
    'mes_save_subterm_marks syncs updated (5), new (9), and explicit zero (0) marks back to Monthly Exam & flips Admin Absent->Present'
);

$reloaded9a = mes_load_subterm_columns($db9a, 1, 20, 101, [1001, 1002, 1003]);
ob_start();
mes_render_multipart_subject_form(
    $db9a, 1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    array_slice($db9a->tables['students'], 0, 3),
    [1001 => [1 => 12], 1002 => [1 => 22], 1003 => [1 => 18]],
    [], true, $reloaded9a
);
$html9a = (string) ob_get_clean();
preg_match('/<input[^>]*name="marks_subterm\[1003\]\[10\]"[^>]*>/', $html9a, $m1003z);
spec_check(
    $reloaded9a[0]['values'][1003] === 0.0
    && $reloaded9a[0]['pending'][1003] === false
    && str_contains($m1003z[0] ?? '', 'value="0"'),
    'Explicit zero Monthly mark (0) reloads as 0.0 (pending=false) and renders value="0" (not empty)'
);

$defs9a = rc_get_subject_defs($db9a, 1, 20, 0);
$prep9a = rc_apply_term_monthly_and_composition($db9a, 1, 20, 0, $defs9a, $play_marks_orig, [], [1001, 1002, 1003]);
$res9a_1001 = rc_student_result($prep9a['defs'], $prep9a['marks'][1001], [], $grade_bands);
$res9a_1002 = rc_student_result($prep9a['defs'], $prep9a['marks'][1002], [], $grade_bands);
spec_check(
    $res9a_1001['overall_fail'] === true && (float) $res9a_1001['obtained_total'] === 17.0 && $res9a_1001['overall_gl'] === 'F'
    && $res9a_1002['overall_fail'] === false && (float) $res9a_1002['obtained_total'] === 31.0 && $res9a_1002['overall_gl'] === 'A-',
    'Recomputed rc_apply_term_monthly_and_composition + rc_student_result reflects synced Monthly marks (1001 flips to Fail 17/F; 1002 rises to 31/A-)'
);

// Clear Student 1003 Monthly mark with "" -> DELETEs row from exam_marks, re-renders value=""
$save9a_clear = mes_save_subterm_marks($db9a, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1003 => [10 => '']],
]);
$raw_rows_1003 = array_values(array_filter($db9a->tables['exam_marks'], static fn($r) => (int) $r['term_id'] === 10 && (int) $r['subject_id'] === 101 && (int) $r['student_id'] === 1003));
$reloaded9a_clear = mes_load_subterm_columns($db9a, 1, 20, 101, [1003]);
ob_start();
mes_render_multipart_subject_form(
    $db9a, 1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    [$db9a->tables['students'][2]],
    [1003 => [1 => 18]], [], true, $reloaded9a_clear
);
$html9a_clear = (string) ob_get_clean();
preg_match('/<input[^>]*name="marks_subterm\[1003\]\[10\]"[^>]*>/', $html9a_clear, $m1003c);
spec_check(
    $save9a_clear['deleted'] === 1
    && count($raw_rows_1003) === 0
    && $reloaded9a_clear[0]['values'][1003] === null
    && $reloaded9a_clear[0]['pending'][1003] === true
    && str_contains($m1003c[0] ?? '', 'value=""'),
    'Clearing Monthly mark ("") DELETEs row from exam_marks (no NULL phantom row) and re-renders value=""'
);

// 9B. Scaling (raw_full = 20, scaled_full = 10, scale = 0.5)
$db9b = $makeBasePdo();
foreach ($db9b->tables['exam_assign_subjects'] as &$easRow) {
    if ((int) $easRow['term_id'] === 10 && (int) $easRow['subject_id'] === 101) {
        $easRow['full_mark_subject'] = 20;
        $easRow['full_mark_exam'] = 20;
    }
}
unset($easRow);
foreach ($db9b->tables['exam_marks'] as &$emRow) {
    if ((int) $emRow['term_id'] === 10 && (int) $emRow['subject_id'] === 101 && (int) $emRow['student_id'] === 1001) {
        $emRow['marks_obtained'] = 16;
    }
}
unset($emRow);
$sc9b = mes_load_subterm_columns($db9b, 1, 20, 101, [1001, 1002]);
ob_start();
mes_render_multipart_subject_form(
    $db9b, 1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    array_slice($db9b->tables['students'], 0, 2),
    [1001 => [1 => 12], 1002 => [1 => 22]], [], true, $sc9b
);
$html9b = (string) ob_get_clean();
spec_check(
    (float) $sc9b[0]['raw_full'] === 20.0
    && (float) $sc9b[0]['scaled_full'] === 10.0
    && abs((float) $sc9b[0]['scale'] - 0.5) < 0.0001
    && (float) $sc9b[0]['values'][1001] === 16.0
    && str_contains($html9b, 'Full: 20 &rarr; 10')
    && str_contains($html9b, 'value="16"')
    && preg_match('/data-row-total="1001">20</', $html9b) === 1,
    'Scaling (raw=20 -> scaled=10, scale=0.5): pre-populates raw 16, shows "Full: 20 -> 10", live total = 12 + 16*0.5 = 20'
);
mes_save_subterm_marks($db9b, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [10 => '18']],
]);
$defs9b = rc_get_subject_defs($db9b, 1, 20, 0);
$prep9b = rc_apply_term_monthly_and_composition($db9b, 1, 20, 0, $defs9b, [1001 => [101 => [1 => 12]]], [], [1001]);
$res9b = rc_student_result($prep9b['defs'], $prep9b['marks'][1001], [], $grade_bands);
spec_check(
    $findMonthlyMark($db9b, 10, 101, 1001) === 18.0
    && (float) $res9b['obtained_total'] === 21.0
    && !$res9b['overall_fail'],
    'Scaling save-back stores exact raw 18.0 in Monthly Exam and recomputes scaled total 12 + (18/20)*10 = 21.0'
);

// 9C. 0-Part Monthly Auto-Creation in Mode 1 and Mode 2 (pass_mark_subject <= full_mark_exam)
$db9c = $makeBasePdo();
// Add subject 102 with main term Written=40 / Full=50, but ZERO rows on Monthly term 10
$db9c->tables['academic_subjects'][] = [
    'id' => 102, 'class_id' => 1, 'subject_name' => 'Math', 'subject_code' => '102',
    'full_marks' => 50, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0,
    'result_block' => 'main', 'sort_order' => 2, 'status' => 'Active',
];
$db9c->tables['exam_assign_subjects'][] = [
    'id' => 20, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102,
    'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0,
    'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active',
];
// Empty POST must NOT create dummy exam_assign_subjects
mes_save_subterm_marks($db9c, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 102,
    'marks_subterm' => [1001 => [10 => '']],
]);
$asg102_before = array_values(array_filter($db9c->tables['exam_assign_subjects'], static fn($r) => (int) $r['term_id'] === 10 && (int) $r['subject_id'] === 102));
mes_save_subterm_marks($db9c, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 102,
    'marks_subterm' => [1001 => [10 => '7']],
]);
$asg102_after = array_values(array_filter($db9c->tables['exam_assign_subjects'], static fn($r) => (int) $r['term_id'] === 10 && (int) $r['subject_id'] === 102));
spec_check(
    count($asg102_before) === 0
    && count($asg102_after) === 1
    && (float) $asg102_after[0]['full_mark_exam'] === 10.0
    && (float) $asg102_after[0]['pass_mark_subject'] <= (float) $asg102_after[0]['full_mark_exam']
    && $findMonthlyMark($db9c, 10, 102, 1001) === 7.0,
    'Mode 1 0-part Monthly auto-creates exam_assign_subjects only on valid mark (pass_mark_subject <= full_mark_exam) and saves mark'
);

// Mode 2 (rc_term_composition): Main term 30 (80%) + linked sub-term 31 (weight_pct=20%), subject 102 full=50 -> scaled_full=10, 0-part on 31
$db9c->tables['exam_terms'][] = ['id' => 30, 'session_id' => 1, 'term_name' => 'Annual Exam', 'rank' => 5, 'parent_term_id' => 0, 'weight_pct' => 0, 'formative_weight_pct' => 0, 'status' => 'Active'];
$db9c->tables['exam_terms'][] = ['id' => 31, 'session_id' => 1, 'term_name' => '3rd Monthly', 'rank' => 4, 'parent_term_id' => 30, 'weight_pct' => 20, 'formative_weight_pct' => 0, 'status' => 'Active'];
$db9c->tables['exam_assign_subjects'][] = [
    'id' => 21, 'session_id' => 1, 'class_id' => 1, 'term_id' => 30, 'part_id' => 1, 'subject_id' => 102,
    'full_mark_subject' => 40, 'pass_mark_subject' => 16, 'full_mark_exam' => 40, 'pass_mark_exam' => 0,
    'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active',
];
$m2_cols = mes_load_subterm_columns($db9c, 1, 30, 102, [1001]);
mes_save_subterm_marks($db9c, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 30, 'subject_id' => 102,
    'marks_subterm' => [1001 => [31 => '8']],
]);
$asg31_after = array_values(array_filter($db9c->tables['exam_assign_subjects'], static fn($r) => (int) $r['term_id'] === 31 && (int) $r['subject_id'] === 102));
$defs30 = rc_get_subject_defs($db9c, 1, 30, 0);
$prep30 = rc_apply_term_monthly_and_composition($db9c, 1, 30, 0, $defs30, [1001 => [102 => [1 => 30]]], [], [1001]);
$res30 = rc_student_result($prep30['defs'], $prep30['marks'][1001], [], $grade_bands);
spec_check(
    count($m2_cols) === 1 && $m2_cols[0]['editable'] === true && $m2_cols[0]['direct_additive'] === false && (float) $m2_cols[0]['scaled_full'] === 10.0
    && count($asg31_after) === 1
    && (float) $asg31_after[0]['full_mark_exam'] === 10.0
    && (float) $asg31_after[0]['pass_mark_subject'] <= (float) $asg31_after[0]['full_mark_exam']
    && $findMonthlyMark($db9c, 31, 102, 1001) === 8.0
    && (float) $res30['obtained_total'] === 38.0,
    'Mode 2 (composition) 0-part sub-term auto-creates exam_assign_subjects with scaled_full=10, pass<=full, saves 8, and recomputes total=38'
);

// 9D. No Monthly exam_terms row exists yet ($main_rank <= 0) & duplicate prevention
$db9d = $makeBasePdo();
$db9d->tables['exam_terms'] = [
    ['id' => 20, 'session_id' => 1, 'term_name' => 'First Term Exam', 'rank' => 0, 'parent_term_id' => 0, 'weight_pct' => 0, 'status' => 'Active'],
];
$db9d->tables['academic_subjects'][] = [
    'id' => 102, 'class_id' => 1, 'subject_name' => 'Math', 'subject_code' => '102',
    'full_marks' => 50, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0,
    'result_block' => 'main', 'sort_order' => 2, 'status' => 'Active',
];
$db9d->tables['exam_assign_subjects'][] = [
    'id' => 30, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102,
    'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0,
    'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active',
];
$sc9d_0 = mes_load_subterm_columns($db9d, 1, 20, 101, [1001]);
// Empty submit must not create exam_terms
mes_save_subterm_marks($db9d, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [0 => '']],
]);
$terms_after_empty = count($db9d->tables['exam_terms']);
$save9d_1 = mes_save_subterm_marks($db9d, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [0 => '9']],
]);
$save9d_2 = mes_save_subterm_marks($db9d, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 102,
    'marks_subterm' => [1001 => [0 => '8']],
    'resolved_monthly_term_id' => $save9d_1['resolved_monthly_term_id'],
]);
$created_mtid = (int) $save9d_1['resolved_monthly_term_id'];
$created_term = null;
foreach ($db9d->tables['exam_terms'] as $tr) {
    if ((int) $tr['id'] === $created_mtid) { $created_term = $tr; }
}
$disc9d = rc_discover_monthly_source_terms($db9d, 20, 1);
spec_check(
    count($sc9d_0) === 1 && $sc9d_0[0]['term_id'] === 0 && $sc9d_0[0]['editable'] === true && $sc9d_0[0]['values'][1001] === null
    && $terms_after_empty === 1
    && count($db9d->tables['exam_terms']) === 2
    && $created_term !== null && (int) $created_term['rank'] === -1
    && count($disc9d) === 1 && (int) $disc9d[0]['id'] === $created_mtid
    && $findMonthlyMark($db9d, $created_mtid, 101, 1001) === 9.0
    && $findMonthlyMark($db9d, $created_mtid, 102, 1001) === 8.0,
    'Missing Monthly exam_terms auto-creates exactly 1 term with rank=-1 when main_rank=0, skips on empty, and prevents duplicate creation'
);

// 9E. Mode 1 with >1 Linked Sub-Terms (weight_pct = 0) emits separate columns without double-counting
$db9e = $makeBasePdo();
$db9e->tables['exam_terms'] = [
    ['id' => 20, 'session_id' => 1, 'term_name' => 'First Term Exam', 'rank' => 3, 'parent_term_id' => 0, 'weight_pct' => 0, 'status' => 'Active'],
    ['id' => 11, 'session_id' => 1, 'term_name' => '1st Monthly', 'rank' => 1, 'parent_term_id' => 20, 'weight_pct' => 0, 'status' => 'Active'],
    ['id' => 12, 'session_id' => 1, 'term_name' => '2nd Monthly', 'rank' => 2, 'parent_term_id' => 20, 'weight_pct' => 0, 'status' => 'Active'],
];
$db9e->tables['exam_assign_subjects'][] = ['id' => 41, 'session_id' => 1, 'class_id' => 1, 'term_id' => 11, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 10, 'pass_mark_exam' => 0, 'status' => 'Active'];
$db9e->tables['exam_assign_subjects'][] = ['id' => 42, 'session_id' => 1, 'class_id' => 1, 'term_id' => 12, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 10, 'pass_mark_exam' => 0, 'status' => 'Active'];
$cols9e = mes_load_subterm_columns($db9e, 1, 20, 101, [1001]);
mes_save_subterm_marks($db9e, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [11 => '8', 12 => '6']],
]);
$defs9e = rc_get_subject_defs($db9e, 1, 20, 0);
$prep9e = rc_apply_term_monthly_and_composition($db9e, 1, 20, 0, $defs9e, [1001 => [101 => [1 => 13]]], [], [1001]);
$res9e = rc_student_result($prep9e['defs'], $prep9e['marks'][1001], [], $grade_bands);
spec_check(
    count($cols9e) === 2
    && (int) $cols9e[0]['term_id'] === 11 && (int) $cols9e[1]['term_id'] === 12
    && (float) $cols9e[0]['scaled_full'] === 5.0 && (float) $cols9e[1]['scaled_full'] === 5.0
    && $findMonthlyMark($db9e, 11, 101, 1001) === 8.0
    && $findMonthlyMark($db9e, 12, 101, 1001) === 6.0
    && (float) $res9e['obtained_total'] === 20.0,
    'Mode 1 with >1 linked sub-terms emits 2 separate columns (scaled_full 5+5=10), saves independently, and computes 13 + (14/20)*10 = 20.0'
);

// 9F. Range Validation, Monthly Result Lock, Multi-Part Split & Teacher Gating (part_count > 1)
$db9f = $makeBasePdo();
$bad9f = mes_save_subterm_marks($db9f, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [10 => '15'], 1002 => [10 => '-2'], 1003 => [10 => 'abc']],
]);
spec_check(
    $bad9f['bad_range'] === 3 && $bad9f['count'] === 0 && $findMonthlyMark($db9f, 10, 101, 1001) === 8.0,
    'Range validation rejects >max, <0, and non-numeric inputs without overwriting existing mark (8.0)'
);

$db9f->tables['result_locks'][] = ['id' => 1, 'session_id' => 1, 'branch_id' => 0, 'class_id' => 1, 'term_id' => 10, 'status' => 'Locked', 'auto_lock_date' => null];
$lock9f = mes_save_subterm_marks($db9f, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [10 => '9']],
]);
spec_check(
    $lock9f['sub_locked_skip'] === 1 && $lock9f['count'] === 0 && $findMonthlyMark($db9f, 10, 101, 1001) === 8.0,
    'Monthly Exam result_locks blocks save-back (sub_locked_skip=1) and preserves existing mark'
);

// Multi-part Monthly (part_count > 1: Written 6 + Oral 4 = 10) + Teacher gating with Absent attendance
$db9g = $makeBasePdo();
$db9g->tables['exam_marks'] = array_values(array_filter($db9g->tables['exam_marks'], static fn($r) => !((int) $r['term_id'] === 10 && (int) $r['subject_id'] === 101)));
foreach ($db9g->tables['exam_assign_subjects'] as &$easRow) {
    if ((int) $easRow['term_id'] === 10 && (int) $easRow['subject_id'] === 101) {
        $easRow['full_mark_exam'] = 6;
    }
}
unset($easRow);
$db9g->tables['exam_assign_subjects'][] = [
    'id' => 50, 'session_id' => 1, 'class_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101,
    'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 4, 'pass_mark_exam' => 0,
    'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active',
];
// Eligibility & Attendance for Main term 20 (both 1001 & 1002 Present) and Monthly term 10 (1001 Absent on BOTH parts; 1002 Absent on Written, Present on Oral)
foreach ([1001, 1002] as $stId) {
    $db9g->tables['exam_eligibility'][] = ['id' => $stId, 'session_id' => 1, 'term_id' => 20, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => $stId, 'subject_id' => 101, 'is_eligible' => 1];
    $db9g->tables['exam_eligibility'][] = ['id' => $stId + 100, 'session_id' => 1, 'term_id' => 10, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => $stId, 'subject_id' => 101, 'is_eligible' => 1];
    $db9g->tables['exam_attendance_subject'][] = ['id' => $stId, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => $stId, 'status' => 'Present'];
}
$db9g->tables['exam_attendance_subject'][] = ['id' => 501, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'status' => 'Absent'];
$db9g->tables['exam_attendance_subject'][] = ['id' => 502, 'session_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'status' => 'Absent'];
$db9g->tables['exam_attendance_subject'][] = ['id' => 503, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Absent'];
$db9g->tables['exam_attendance_subject'][] = ['id' => 504, 'session_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Present'];

$cols9g = mes_load_subterm_columns($db9g, 1, 20, 101, [1001, 1002]);
ob_start();
mes_render_multipart_subject_form(
    $db9g, 1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    array_slice($db9g->tables['students'], 0, 2),
    [], [], false, $cols9g // Teacher view!
);
$teacher_html = (string) ob_get_clean();
$t_save = mes_save_subterm_marks($db9g, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'is_teacher_ctx' => true,
    'marks_subterm' => [1001 => [10 => '5'], 1002 => [10 => '3']],
]);
$m1001_after_teacher = $findMonthlyMark($db9g, 10, 101, 1001);
$m1002_p2_after_teacher = $findMonthlyMark($db9g, 10, 101, 1002, 2);
// Admin save of 7.5 across both parts (6 + 4 = 10 -> 4.5 + 3.0)
$a_save = mes_save_subterm_marks($db9g, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'is_teacher_ctx' => false,
    'marks_subterm' => [1001 => [10 => '7.5']],
]);
$att1001_parts = [];
foreach ($db9g->tables['exam_attendance_subject'] as $ar) {
    if ((int) $ar['term_id'] === 10 && (int) $ar['subject_id'] === 101 && (int) $ar['student_id'] === 1001) {
        $att1001_parts[(int) $ar['part_id']] = (string) $ar['status'];
    }
}
spec_check(
    !str_contains($teacher_html, 'marks_subterm[1001][10]')
    && str_contains($teacher_html, 'marks_subterm[1002][10]')
    && $t_save['blocked'] === 1 && $t_save['count'] === 1
    && $m1001_after_teacher === null
    && $m1002_p2_after_teacher === 3.0
    && $a_save['count'] === 1
    && $findMonthlyMark($db9g, 10, 101, 1001, 1) === 4.5
    && $findMonthlyMark($db9g, 10, 101, 1001, 2) === 3.0
    && ($att1001_parts[1] ?? '') === 'Present'
    && ($att1001_parts[2] ?? '') === 'Present',
    'Teacher gating across part_count>1 blocks Absent Monthly student (1001), opens Present part (1002->part 2), and Admin proportionally splits 7.5 into 4.5 + 3.0 (flipping Absent->Present)'
);

// 9G. Marks Entry (Exam) Virtual Monthly Parts & mx_render_exam_monthly_form() + Multi-Subject Save-Back
$db9h = $makeBasePdo();
// Subject 101 has gap=10; add Subject 103 with gap=0 (Full 40, Written 40) to test mixed-subject filtering; add Subject 102 with gap=10
$db9h->tables['academic_subjects'][] = ['id' => 102, 'class_id' => 1, 'subject_name' => 'Math', 'subject_code' => '102', 'full_marks' => 50, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 2, 'status' => 'Active'];
$db9h->tables['academic_subjects'][] = ['id' => 103, 'class_id' => 1, 'subject_name' => 'Drawing', 'subject_code' => '103', 'full_marks' => 40, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 3, 'status' => 'Active'];
$db9h->tables['exam_assign_subjects'][] = ['id' => 60, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0, 'status' => 'Active'];
$db9h->tables['exam_assign_subjects'][] = ['id' => 61, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'full_mark_subject' => 40, 'pass_mark_subject' => 15, 'full_mark_exam' => 40, 'pass_mark_exam' => 0, 'status' => 'Active'];

$vparts_1 = mxe_virtual_monthly_parts($db9h, 1, 20);
$resolved_vp = mxe_resolve_virtual_monthly_term($db9h, 1, 20, -1);
$mxe_subjects = array_values(array_filter($db9h->tables['academic_subjects'], static fn($r) => (int) $r['class_id'] === 1));
$mxe_students = array_slice($db9h->tables['students'], 0, 2);
ob_start();
mx_render_exam_monthly_form($db9h, 1, 1, 1, 20, -1, 0, $mxe_subjects, $mxe_students, $resolved_vp ?? []);
$mxe_html = (string) ob_get_clean();

preg_match('/<input[^>]*name="marks_subterm\[101\]\[1001\]\[10\]"[^>]*>/', $mxe_html, $mx1001);
preg_match('/<input[^>]*name="marks_subterm\[101\]\[1002\]\[10\]"[^>]*>/', $mxe_html, $mx1002);
spec_check(
    count($vparts_1) === 1 && (int) $vparts_1[0]['id'] === -1 && (int) $vparts_1[0]['monthly_term_id'] === 10
    && $resolved_vp !== null
    && str_contains($mxe_html, 'marks_subterm[101][1001][10]')
    && str_contains($mxe_html, 'marks_subterm[102][1002][10]')
    && !str_contains($mxe_html, 'Drawing')
    && str_contains($mx1001[0] ?? '', 'value="8"')
    && str_contains($mx1002[0] ?? '', 'value=""')
    && !preg_match('/\b(readonly|disabled)\b/i', ($mx1001[0] ?? '') . ($mx1002[0] ?? '')),
    'mx_render_exam_monthly_form (part_id=-1) filters mixed subjects (hides Drawing), renders editable marks_subterm[subj][stu][term] (8 & empty)'
);

// Multi-subject save-back loop (like result_marks_entry_exam.php POST save_marks with part_id < 0)
$posted_mxe = [
    101 => [1002 => [10 => '9']],
    102 => [1002 => [10 => '8.5']],
];
$shared_mtid = (int) ($resolved_vp['monthly_term_id'] ?? 0);
foreach ($posted_mxe as $sjId => $stuMap) {
    $sr = mes_save_subterm_marks($db9h, [
        'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
        'term_id' => 20, 'subject_id' => (int) $sjId,
        'marks_subterm' => $stuMap,
        'resolved_monthly_term_id' => $shared_mtid,
    ]);
    if ($shared_mtid <= 0 && !empty($sr['resolved_monthly_term_id'])) {
        $shared_mtid = (int) $sr['resolved_monthly_term_id'];
    }
}
spec_check(
    $findMonthlyMark($db9h, 10, 101, 1002) === 9.0
    && $findMonthlyMark($db9h, 10, 102, 1002) === 8.5,
    'Marks Entry (Exam) multi-subject save-back syncs both Subject 101 (9) and Subject 102 (8.5) to Monthly Exam'
);

// Multi-subterm virtual parts -(1000 + $tid) on $db9e
$vparts_multi = mxe_virtual_monthly_parts($db9e, 1, 20);
$vp_12 = mxe_resolve_virtual_monthly_term($db9e, 1, 20, -1012);
ob_start();
mx_render_exam_monthly_form($db9e, 1, 1, 1, 20, -1012, 0, [$db9e->tables['academic_subjects'][0]], [$db9e->tables['students'][0]], $vp_12 ?? []);
$mxe_multi_html = (string) ob_get_clean();
spec_check(
    count($vparts_multi) === 2
    && (int) $vparts_multi[0]['id'] === -1011
    && (int) $vparts_multi[1]['id'] === -1012
    && $vp_12 !== null
    && str_contains($mxe_multi_html, 'marks_subterm[101][1001][12]')
    && str_contains($mxe_multi_html, 'value="6"'),
    'mxe_virtual_monthly_parts & mx_render_exam_monthly_form handle >1 linked sub-terms via -(1000+$tid)'
);

// 9H. Teacher partial-open gating & open_max enforcement on multi-part Monthly Exam
// Case H1: 2 parts (5 + 5 = 10), Part 1 Absent, Part 2 Present -> open_max = 5
$db9h2 = $makeBasePdo();
$db9h2->tables['exam_marks'] = array_values(array_filter($db9h2->tables['exam_marks'], static fn($r) => !((int) $r['term_id'] === 10 && (int) $r['subject_id'] === 101)));
foreach ($db9h2->tables['exam_assign_subjects'] as &$easRow) {
    if ((int) $easRow['term_id'] === 10 && (int) $easRow['subject_id'] === 101) {
        $easRow['full_mark_exam'] = 5;
    }
}
unset($easRow);
$db9h2->tables['exam_assign_subjects'][] = [
    'id' => 70, 'session_id' => 1, 'class_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101,
    'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 5, 'pass_mark_exam' => 0,
    'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active',
];
$db9h2->tables['exam_eligibility'][] = ['id' => 701, 'session_id' => 1, 'term_id' => 20, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'subject_id' => 101, 'is_eligible' => 1];
$db9h2->tables['exam_eligibility'][] = ['id' => 702, 'session_id' => 1, 'term_id' => 10, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'subject_id' => 101, 'is_eligible' => 1];
$db9h2->tables['exam_attendance_subject'][] = ['id' => 703, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Present'];
$db9h2->tables['exam_attendance_subject'][] = ['id' => 704, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Absent'];
$db9h2->tables['exam_attendance_subject'][] = ['id' => 705, 'session_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Present'];

$cols9h2 = mes_load_subterm_columns($db9h2, 1, 20, 101, [1002]);
ob_start();
mes_render_multipart_subject_form(
    $db9h2, 1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    [$db9h2->tables['students'][1]], [], [], false, $cols9h2
);
$html9h2 = (string) ob_get_clean();
preg_match('/<input[^>]*name="marks_subterm\[1002\]\[10\]"[^>]*>/', $html9h2, $mh2);
$rej9h2 = mes_save_subterm_marks($db9h2, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101, 'is_teacher_ctx' => true,
    'marks_subterm' => [1002 => [10 => '8']],
]);
$m_after_rej9h2 = $findMonthlyMark($db9h2, 10, 101, 1002);
$ok9h2 = mes_save_subterm_marks($db9h2, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101, 'is_teacher_ctx' => true,
    'marks_subterm' => [1002 => [10 => '4']],
]);
spec_check(
    str_contains($mh2[0] ?? '', 'max="5"')
    && $rej9h2['bad_range'] === 1 && $rej9h2['count'] === 0 && $m_after_rej9h2 === null
    && $ok9h2['count'] === 1
    && $findMonthlyMark($db9h2, 10, 101, 1002, 1) === null
    && $findMonthlyMark($db9h2, 10, 101, 1002, 2) === 4.0,
    'Teacher partial-open 2-part Monthly (5+5, Part 1 Absent): renders max="5", rejects 8 (bad_range=1), saves 4 to Part 2 only'
);

// Case H2: 3 parts ([4, 3, 3] = 10), Part 1 Absent, Parts 2 & 3 Present -> open_max = 6
$db9h3 = $makeBasePdo();
$db9h3->tables['exam_marks'] = array_values(array_filter($db9h3->tables['exam_marks'], static fn($r) => !((int) $r['term_id'] === 10 && (int) $r['subject_id'] === 101)));
foreach ($db9h3->tables['exam_assign_subjects'] as &$easRow) {
    if ((int) $easRow['term_id'] === 10 && (int) $easRow['subject_id'] === 101) {
        $easRow['full_mark_exam'] = 4;
    }
}
unset($easRow);
$db9h3->tables['exam_assign_subjects'][] = [
    'id' => 71, 'session_id' => 1, 'class_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101,
    'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 3, 'pass_mark_exam' => 0, 'status' => 'Active',
];
$db9h3->tables['exam_assign_subjects'][] = [
    'id' => 72, 'session_id' => 1, 'class_id' => 1, 'term_id' => 10, 'part_id' => 3, 'subject_id' => 101,
    'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 3, 'pass_mark_exam' => 0, 'status' => 'Active',
];
$db9h3->tables['exam_eligibility'][] = ['id' => 711, 'session_id' => 1, 'term_id' => 20, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'subject_id' => 101, 'is_eligible' => 1];
$db9h3->tables['exam_eligibility'][] = ['id' => 712, 'session_id' => 1, 'term_id' => 10, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'subject_id' => 101, 'is_eligible' => 1];
$db9h3->tables['exam_attendance_subject'][] = ['id' => 713, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Present'];
$db9h3->tables['exam_attendance_subject'][] = ['id' => 714, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Absent'];
$db9h3->tables['exam_attendance_subject'][] = ['id' => 715, 'session_id' => 1, 'term_id' => 10, 'part_id' => 2, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Present'];
$db9h3->tables['exam_attendance_subject'][] = ['id' => 716, 'session_id' => 1, 'term_id' => 10, 'part_id' => 3, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1002, 'status' => 'Present'];

$cols9h3 = mes_load_subterm_columns($db9h3, 1, 20, 101, [1002]);
ob_start();
mes_render_multipart_subject_form(
    $db9h3, 1, 1, 1, 20, 101, 0,
    [['part_id' => 1, 'part_name' => 'Written', 'full_mark_exam' => 40]],
    [$db9h3->tables['students'][1]], [], [], false, $cols9h3
);
$html9h3 = (string) ob_get_clean();
preg_match('/<input[^>]*name="marks_subterm\[1002\]\[10\]"[^>]*>/', $html9h3, $mh3);
$rej9h3 = mes_save_subterm_marks($db9h3, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101, 'is_teacher_ctx' => true,
    'marks_subterm' => [1002 => [10 => '8']],
]);
$m_after_rej9h3 = $findMonthlyMark($db9h3, 10, 101, 1002);
$ok9h3 = mes_save_subterm_marks($db9h3, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101, 'is_teacher_ctx' => true,
    'marks_subterm' => [1002 => [10 => '5']],
]);
spec_check(
    str_contains($mh3[0] ?? '', 'max="6"')
    && $rej9h3['bad_range'] === 1 && $rej9h3['count'] === 0 && $m_after_rej9h3 === null
    && $ok9h3['count'] === 1
    && $findMonthlyMark($db9h3, 10, 101, 1002, 1) === null
    && $findMonthlyMark($db9h3, 10, 101, 1002, 2) === 2.5
    && $findMonthlyMark($db9h3, 10, 101, 1002, 3) === 2.5,
    'Teacher partial-open 3-part Monthly ([4,3,3], Part 1 Absent): renders max="6", rejects 8 without clamping, splits 5 across Parts 2 & 3 (2.5+2.5)'
);

// 9I. Mode 1 (>1 linked sub-terms, weight_pct=0): all-unassigned vs assigned subset parity
// Case I1: All unassigned initially (gap=10, two linked sub-terms 11 & 12), save 4 in 11 and "" in 12
$db9i1 = $makeBasePdo();
$db9i1->tables['exam_marks'] = [];
$db9i1->tables['exam_terms'] = [
    ['id' => 20, 'session_id' => 1, 'term_name' => 'First Term Exam', 'rank' => 3, 'parent_term_id' => 0, 'weight_pct' => 0, 'status' => 'Active'],
    ['id' => 11, 'session_id' => 1, 'term_name' => '1st Monthly', 'rank' => 1, 'parent_term_id' => 20, 'weight_pct' => 0, 'status' => 'Active'],
    ['id' => 12, 'session_id' => 1, 'term_name' => '2nd Monthly', 'rank' => 2, 'parent_term_id' => 20, 'weight_pct' => 0, 'status' => 'Active'],
];
$db9i1->tables['exam_assign_subjects'] = [
    ['id' => 3, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0, 'status' => 'Active'],
];
$cols9i1_before = mes_load_subterm_columns($db9i1, 1, 20, 101, [1001]);
mes_save_subterm_marks($db9i1, [
    'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
    'term_id' => 20, 'subject_id' => 101,
    'marks_subterm' => [1001 => [11 => '4', 12 => '']],
]);
$cols9i1_after = mes_load_subterm_columns($db9i1, 1, 20, 101, [1001]);
$defs9i1 = rc_get_subject_defs($db9i1, 1, 20, 0);
$prep9i1 = rc_apply_term_monthly_and_composition($db9i1, 1, 20, 0, $defs9i1, [1001 => [101 => [1 => 16]]], [], [1001]);
$res9i1 = rc_student_result($prep9i1['defs'], $prep9i1['marks'][1001], [], $grade_bands);
$me_monthly_sum_9i1 = 0.0;
foreach ($cols9i1_after as $c9i) {
    if ($c9i['values'][1001] !== null) {
        $me_monthly_sum_9i1 += (float) $c9i['values'][1001] * (float) $c9i['scale'];
    }
}
spec_check(
    count($cols9i1_before) === 2 && count($cols9i1_after) === 2
    && (float) $cols9i1_after[0]['values'][1001] === 4.0 && $cols9i1_after[1]['values'][1001] === null
    && abs($me_monthly_sum_9i1 - 4.0) < 0.001
    && abs((float) ($prep9i1['monthly_meta'][1001][101]['obtained'] ?? -1) - 4.0) < 0.001
    && (float) $res9i1['obtained_total'] === 20.0 && !$res9i1['overall_fail'],
    'Mode 1 >1 unassigned linked sub-terms: saving 4 in 1st & "" in 2nd yields exact 4.0 in both Marks Entry reload and Result calculation'
);

// Case I2: Assigned subset (only 1st sub-term 11 assigned full=10 with mark 8; 2nd sub-term 12 unassigned)
$db9i2 = $makeBasePdo();
$db9i2->tables['exam_terms'] = $db9i1->tables['exam_terms'];
$db9i2->tables['exam_assign_subjects'] = [
    ['id' => 3,  'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0, 'status' => 'Active'],
    ['id' => 81, 'session_id' => 1, 'class_id' => 1, 'term_id' => 11, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 10, 'pass_mark_subject' => 3.3, 'full_mark_exam' => 10, 'pass_mark_exam' => 0, 'status' => 'Active'],
];
$db9i2->tables['exam_marks'] = [
    ['id' => 801, 'session_id' => 1, 'term_id' => 11, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1, 'student_id' => 1001, 'marks_obtained' => 8],
];
$cols9i2 = mes_load_subterm_columns($db9i2, 1, 20, 101, [1001]);
$defs9i2 = rc_get_subject_defs($db9i2, 1, 20, 0);
$prep9i2 = rc_apply_term_monthly_and_composition($db9i2, 1, 20, 0, $defs9i2, [1001 => [101 => [1 => 12]]], [], [1001]);
$res9i2 = rc_student_result($prep9i2['defs'], $prep9i2['marks'][1001], [], $grade_bands);
spec_check(
    count($cols9i2) === 1
    && (int) $cols9i2[0]['term_id'] === 11
    && (float) $cols9i2[0]['scaled_full'] === 10.0
    && abs((float) $cols9i2[0]['scale'] - 1.0) < 0.0001
    && (float) $cols9i2[0]['values'][1001] === 8.0
    && abs((float) ($prep9i2['monthly_meta'][1001][101]['obtained'] ?? -1) - 8.0) < 0.001
    && (float) $res9i2['obtained_total'] === 20.0 && !$res9i2['overall_fail'],
    'Mode 1 >1 linked sub-terms subset (11 assigned, 12 unassigned): emits only 11 with scaled_full=10, matching Result 8.0'
);

// 9J. Capacity-bounded multi-part proportional rounding across >= 4 parts
$checkCapacitySplit = static function (int $numParts, float $val) use ($makeBasePdo): bool {
    $db = $makeBasePdo();
    $db->tables['exam_parts'] = [];
    $db->tables['exam_assign_subjects'] = [
        ['id' => 1, 'session_id' => 1, 'class_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 50, 'pass_mark_subject' => 20, 'full_mark_exam' => 40, 'pass_mark_exam' => 0, 'status' => 'Active'],
    ];
    for ($i = 1; $i <= $numParts; $i++) {
        $db->tables['exam_parts'][] = ['id' => $i, 'session_id' => 1, 'part_name' => 'P' . $i, 'part_short_name' => 'P' . $i, 'rank' => $i, 'status' => 'Active'];
        $db->tables['exam_assign_subjects'][] = [
            'id' => 100 + $i, 'session_id' => 1, 'class_id' => 1, 'term_id' => 10, 'part_id' => $i, 'subject_id' => 101,
            'full_mark_subject' => (float) $numParts, 'pass_mark_subject' => round($numParts * 0.33, 2), 'full_mark_exam' => 1.0, 'pass_mark_exam' => 0, 'status' => 'Active',
        ];
    }
    $db->tables['exam_marks'] = [];
    $res = mes_save_subterm_marks($db, [
        'session_id' => 1, 'class_id' => 1, 'shift_id' => 1, 'section_id' => 1,
        'term_id' => 20, 'subject_id' => 101,
        'marks_subterm' => [1001 => [10 => (string) $val]],
    ]);
    if ($res['count'] !== 1) {
        return false;
    }
    $byPart = [];
    foreach ($db->tables['exam_marks'] as $mr) {
        if ((int) $mr['term_id'] === 10 && (int) $mr['subject_id'] === 101 && (int) $mr['student_id'] === 1001) {
            $pv = (float) $mr['marks_obtained'];
            if ($pv < -0.0001 || $pv > 1.0001) {
                return false;
            }
            $byPart[(int) $mr['part_id']] = $pv;
        }
    }
    if (count($byPart) !== $numParts) {
        return false;
    }
    return abs(round(array_sum($byPart), 2) - round($val, 2)) < 0.0001;
};

spec_check(
    $checkCapacitySplit(4, 0.02)
    && $checkCapacitySplit(6, 0.04)
    && $checkCapacitySplit(6, 5.96)
    && $checkCapacitySplit(7, 0.04),
    'Capacity-bounded multi-part proportional rounding (>=4 parts: [1x4]=0.02, [1x6]=0.04/5.96, [1x7]=0.04) preserves 0 <= part <= pf and exact sum'
);

// 10. Subject GP Average GPA, unrounded .5% grade threshold, and multi-student report card partial isolation
$stdBands10 = [
    ['mark_from' => 80, 'mark_to' => 100, 'grade_letter' => 'A+', 'gpa' => 5.00, 'remarks' => 'Outstanding'],
    ['mark_from' => 70, 'mark_to' => 79,  'grade_letter' => 'A',  'gpa' => 4.00, 'remarks' => 'Very Good'],
    ['mark_from' => 60, 'mark_to' => 69,  'grade_letter' => 'A-', 'gpa' => 3.50, 'remarks' => 'Good'],
    ['mark_from' => 50, 'mark_to' => 59,  'grade_letter' => 'B',  'gpa' => 3.00, 'remarks' => 'Satisfactory'],
    ['mark_from' => 40, 'mark_to' => 49,  'grade_letter' => 'C',  'gpa' => 2.00, 'remarks' => 'Average'],
    ['mark_from' => 33, 'mark_to' => 39,  'grade_letter' => 'D',  'gpa' => 1.00, 'remarks' => 'Pass'],
    ['mark_from' => 0,  'mark_to' => 32,  'grade_letter' => 'F',  'gpa' => 0.00, 'remarks' => 'Fail'],
];

$b795 = rc_match_grade_band(79.5, $stdBands10);
$b695 = rc_match_grade_band(69.5, $stdBands10);
$b595 = rc_match_grade_band(59.5, $stdBands10);
$b495 = rc_match_grade_band(49.5, $stdBands10);
$b395 = rc_match_grade_band(39.5, $stdBands10);
$b800 = rc_match_grade_band(80.0, $stdBands10);
spec_check(
    ($b795['grade_letter'] ?? '') === 'A' && (float) ($b795['gpa'] ?? -1) === 4.0
    && ($b695['grade_letter'] ?? '') === 'A-' && (float) ($b695['gpa'] ?? -1) === 3.5
    && ($b595['grade_letter'] ?? '') === 'B' && (float) ($b595['gpa'] ?? -1) === 3.0
    && ($b495['grade_letter'] ?? '') === 'C' && (float) ($b495['gpa'] ?? -1) === 2.0
    && ($b395['grade_letter'] ?? '') === 'D' && (float) ($b395['gpa'] ?? -1) === 1.0
    && ($b800['grade_letter'] ?? '') === 'A+' && (float) ($b800['gpa'] ?? -1) === 5.0,
    'Unrounded .5% gap percentages (79.5, 69.5, 59.5, 49.5, 39.5) map to lower integer band threshold while 80.0 maps to A+'
);

$defs10 = [];
$marks10 = [];
$att10 = [];
// 6 compulsory subjects: 5 subjects at 90/100 (A+ = 5.0) + 1 subject at 79.5/100 (A = 4.0)
// Total = 529.5/600 (88.25% >= 80%), yet GP average = (5*5 + 4)/6 = 29/6 = 4.83 -> Grade 'A' (not 'A+')
$scores10 = [90.0, 90.0, 90.0, 90.0, 90.0, 79.5];
foreach ($scores10 as $idx10 => $sc10) {
    $sid10 = 500 + $idx10;
    $defs10[$sid10] = [
        'name' => 'Subj' . $idx10,
        'full_mark_subject' => 100.0,
        'pass_mark_subject' => 33.0,
        'subject_type' => 'Compulsory',
        'parts' => [1 => ['full_mark_exam' => 100.0, 'pass_mark_exam' => 0.0, 'part_name' => 'Written']],
    ];
    $marks10[$sid10] = [1 => $sc10];
    $att10[$sid10] = [1 => 'Present'];
}
$res10 = rc_student_result($defs10, $marks10, $att10, $stdBands10);
spec_check(
    !$res10['overall_fail']
    && abs((float) $res10['obtained_total'] - 529.5) < 0.001
    && abs((float) $res10['overall_gpa'] - 4.83) < 0.001
    && $res10['overall_gl'] === 'A'
    && ($res10['subject_rows'][5]['gl'] ?? '') === 'A'
    && (float) ($res10['subject_rows'][5]['gp'] ?? -1) === 4.0,
    'Overall GPA uses compulsory Subject GP average (29/6 = 4.83 -> Grade A) even when mark percentage is 88.25%'
);

if ($failures) {
    fwrite(STDERR, "\nFAILED (" . count($failures) . "):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "\nALL_EARLY_CLASSES_EXAM_RESULT_SPEC_TESTS_PASSED\n";
