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
    private string $lastSql = '';

    public function __construct()
    {
        $this->columns = [
            'academic_sessions'       => ['id', 'session_name', 'is_current_session'],
            'academic_classes'        => ['id', 'class_name', 'class_code', 'rank', 'status'],
            'academic_subjects'       => ['id', 'class_id', 'subject_name', 'subject_code', 'full_marks', 'subject_type', 'optional_count', 'group_id', 'result_block', 'religion', 'sort_order', 'status'],
            'exam_terms'              => ['id', 'session_id', 'term_name', 'rank', 'parent_term_id', 'weight_pct', 'formative_weight_pct', 'website_result_publish', 'status'],
            'exam_parts'              => ['id', 'session_id', 'part_name', 'part_short_name', 'main_part_id', 'rank', 'status'],
            'exam_assign_subjects'    => ['id', 'session_id', 'class_id', 'term_id', 'part_id', 'subject_id', 'full_mark_subject', 'pass_mark_subject', 'mark_for_term_percent', 'full_mark_exam', 'pass_mark_exam', 'pass_individual', 'fail_on_absent', 'status'],
            'exam_marks'              => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'marks_obtained'],
            'exam_attendance_subject' => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'status'],
            'exam_eligibility'        => ['id', 'session_id', 'term_id', 'part_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'subject_id', 'is_eligible'],
            'students'                => ['id', 'session_id', 'class_id', 'shift_id', 'section_id', 'group_id', 'student_id', 'roll_no', 'name_en', 'religion', 'status'],
            'formative_settings'      => ['id', 'session_id', 'class_id', 'term_id', 'subject_id', 'part_id', 'status'],
        ];
        foreach (array_keys($this->columns) as $t) {
            $this->tables[$t] = [];
        }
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

            public function __construct(SpecInMemoryPDO $db, string $sql)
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

    public function evaluateSql(string $sql, array $p): array
    {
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
        if (str_contains($sql, "FROM academic_subjects WHERE class_id=?")) {
            $cid = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['academic_subjects'], static fn($r) => (int) $r['class_id'] === $cid));
        }
        if (str_contains($sql, "SELECT * FROM exam_assign_subjects WHERE session_id=? AND class_id=? AND term_id=?")) {
            [$sid, $cid, $tid] = [(int) $p[0], (int) $p[1], (int) $p[2]];
            return array_values(array_filter($this->tables['exam_assign_subjects'], static fn($r) => (int) $r['session_id'] === $sid && (int) $r['class_id'] === $cid && (int) $r['term_id'] === $tid && ($r['status'] ?? 'Active') === 'Active' && (float) ($r['full_mark_exam'] ?? 0) > 0));
        }
        if (str_contains($sql, 'FROM exam_terms WHERE id = ?')) {
            $id = (int) ($p[0] ?? 0);
            $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) $r['id'] === $id && (!str_contains($sql, "status = 'Active'") || ($r['status'] ?? 'Active') === 'Active')));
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
            usort($rows, static fn($a, $b) => ((int) ($a['rank'] ?? 0) <=> (int) ($b['rank'] ?? 0)) ?: ((int) $a['id'] <=> (int) $b['id']));
            return array_map(static fn($r) => array_merge(['part_short_name' => $r['part_short_name'] ?? $r['part_name'], 'short_name' => $r['part_short_name'] ?? $r['part_name']], $r), $rows);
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
                    'full_mark_exam'    => $eas['full_mark_exam'],
                    'part_name'         => $ep['part_name'],
                    'part_short_name'   => $ep['part_short_name'] ?? '',
                    '_rank'             => (int) ($ep['rank'] ?? 1),
                ];
            }
            usort($out, static fn($a, $b) => ($a['_rank'] <=> $b['_rank']) ?: ($a['part_id'] <=> $b['part_id']));
            return $out;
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
            // Sub-term monthly query: term_id IN (...) AND student_id IN (...)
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
            preg_match('/term_id IN \(([^)]+)\)/', $sql, $mt);
            $nT = isset($mt[1]) ? substr_count($mt[1], '?') : 1;
            $tids = array_map('intval', array_slice($p, 0, $nT));
            $subId = (int) $p[$nT];
            $stids = array_map('intval', array_slice($p, $nT + 1));
            $agg = [];
            foreach ($this->tables['exam_marks'] as $m) {
                if (!in_array((int) $m['term_id'], $tids, true) || (int) $m['subject_id'] !== $subId || !in_array((int) $m['student_id'], $stids, true)) { continue; }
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
        if (str_contains($sql, 'FROM academic_subjects WHERE id IN')) {
            return $this->tables['academic_subjects'];
        }
        if (str_contains($sql, 'FROM students WHERE id')) {
            $id = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['students'], static fn($r) => (int) $r['id'] === $id));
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
// 4. Verify Marks Entry Auto-Populated Read-Only Monthly Exam HTML
// =========================================================================
$play_stus = array_slice($pdo->tables['students'], 0, 3);
$play_subcols = mes_load_subterm_columns($pdo, 1, 20, 101, [1001, 1002, 1003]);
spec_check(count($play_subcols) === 1 && $play_subcols[0]['editable'] === false && (float) $play_subcols[0]['scaled_full'] === 10.0,
    'mes_load_subterm_columns creates read-only 10-mark Monthly Exam column for Play (50 - 40 = 10)');
spec_check((float) $play_subcols[0]['values'][1001] === 8.0 && $play_subcols[0]['pending'][1001] === false,
    'Student 1001 Monthly Exam mark auto-populated as 8 from 1st Monthly Exam');
spec_check((float) $play_subcols[0]['values'][1002] === 0.0 && $play_subcols[0]['pending'][1002] === true,
    'Student 1002 missing Monthly Exam mark falls back to 0 with pending=true');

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

spec_check(str_contains($me_html, 'From Monthly Exam') && str_contains($me_html, 'Pending'),
    'Marks Entry HTML renders "From Monthly Exam" badge and "Pending" badge for unentered Monthly marks');
spec_check(!str_contains($me_html, 'Oral') && !str_contains($me_html, 'marks_subterm'),
    'Marks Entry HTML completely hides unset Oral and does NOT render editable Monthly input');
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
    count($c6_subcols) === 1 && !$c6_subcols[0]['editable'] && (float) $c6_subcols[0]['scaled_full'] === 20.0
    && (float) $c6_subcols[0]['values'][6001] === 16.0 && $c6_subcols[0]['pending'][6002] === true,
    'Upper Class (Class 6): auto-fetches read-only 20-mark Monthly Exam column (16 for 6001, 0 Pending for 6002)'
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

if ($failures) {
    fwrite(STDERR, "\nFAILED (" . count($failures) . "):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "\nALL_EARLY_CLASSES_EXAM_RESULT_SPEC_TESTS_PASSED\n";
