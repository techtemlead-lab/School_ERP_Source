<?php
declare(strict_types=1);

/**
 * tests/merit_list_and_oneclick_result_spec.php
 * -------------------------------------------------------------------------
 * Standalone PHP 8.4 CLI black-box acceptance & regression suite for:
 *   - Milestone M1: Merit ranking engine (`rc_build_merit_map`,
 *     `rc_compare_roll_asc`, `rc_prepare_merit_context`,
 *     `rc_merit_compare_students`) across all 6 modes (`joint`, `unique_roll`,
 *     `subject_mark`, `gpa_first`, `attendance`, `master_settings`).
 *   - Milestone M3: One-click publish & exam term settings, student dashboard
 *     eligibility/published fallback, public academic result component filtering,
 *     and bulk PDF export safety guards.
 *
 * Runs standalone in PHP CLI without an external MySQL daemon or Docker using
 * an in-memory PDO test harness.
 */

require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/branch_scope.php';
require_once __DIR__ . '/../config/permissions.php';
require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/public_result_helpers.php';
require_once __DIR__ . '/../config/exam_fee_helpers.php';
require_once __DIR__ . '/../config/security_helpers.php';

final class MlorMockStmt extends PDOStatement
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

final class MlorInMemoryPDO extends PDO
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $tables = [];
    /** @var array<string, list<string>> */
    public array $columns = [];
    public int $lastRowCount = 0;
    private int $lastInsertIdVal = 0;
    private bool $inTx = false;

    public function __construct()
    {
        $this->columns = [
            'academic_sessions'             => ['id', 'session_name', 'short_code', 'start_month', 'end_month', 'is_current_session'],
            'academic_classes'              => ['id', 'class_name', 'class_code', 'rank', 'status'],
            'academic_sections'             => ['id', 'class_id', 'shift_id', 'section_name', 'status'],
            'academic_shifts'               => ['id', 'shift_name', 'status'],
            'academic_groups'               => ['id', 'class_id', 'group_name', 'status'],
            'academic_subjects'             => ['id', 'class_id', 'subject_name', 'subject_code', 'full_marks', 'subject_type', 'optional_count', 'group_id', 'result_block', 'religion', 'sort_order', 'status'],
            'exam_terms'                    => ['id', 'session_id', 'term_name', 'rank', 'is_final_term', 'is_aggregated_result', 'admit_card_with_routine', 'admit_card_with_instruction', 'exam_routine_with_instruction', 'website_result_publish', 'parent_term_id', 'weight_pct', 'formative_weight_pct', 'fee_month', 'exam_fee_head_id', 'exam_model_id', 'status'],
            'exam_parts'                    => ['id', 'session_id', 'part_name', 'part_short_name', 'main_part_id', 'rank', 'status'],
            'exam_grade_points'             => ['id', 'session_id', 'grade_letter', 'gpa', 'mark_from', 'mark_to', 'remarks'],
            'exam_assign_subjects'          => ['id', 'session_id', 'class_id', 'term_id', 'part_id', 'subject_id', 'full_mark_subject', 'pass_mark_subject', 'mark_for_term_percent', 'full_mark_exam', 'pass_mark_exam', 'pass_individual', 'fail_on_absent', 'status'],
            'exam_marks'                    => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'marks_obtained'],
            'exam_attendance_subject'       => ['id', 'session_id', 'term_id', 'part_id', 'subject_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'status'],
            'exam_eligibility'              => ['id', 'session_id', 'term_id', 'part_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'subject_id', 'is_eligible'],
            'exam_result_settings'          => ['id', 'aggregate_result_type', 'enable_merit_tiebreaker', 'calculate_merit_position_by_marks', 'report_card_template', 'report_card_columns_json', 'show_working_days_attend_absent', 'show_absent_count', 'show_powered_by', 'left_signature', 'right_signature'],
            'result_merit_tiebreakers'      => ['id', 'session_id', 'class_id', 'criterion_type', 'subject_id', 'priority_order', 'status'],
            'result_separate_groups'        => ['id', 'session_id', 'class_id', 'group_name', 'subject_ids_json', 'status', 'sort_order'],
            'exam_working_days'             => ['id', 'session_id', 'term_id', 'class_id', 'start_date', 'end_date', 'total_working_days', 'status'],
            'exam_term_attendance_summary'  => ['id', 'session_id', 'term_id', 'class_id', 'shift_id', 'section_id', 'student_id', 'working_days', 'present_days', 'absent_days'],
            'student_daily_attendance'      => ['id', 'session_id', 'branch_id', 'student_id', 'class_id', 'section_id', 'shift_id', 'attendance_date', 'status'],
            'students'                      => ['id', 'session_id', 'branch_id', 'class_id', 'shift_id', 'section_id', 'group_id', 'student_id', 'roll_no', 'name_en', 'guardian_phone', 'gender', 'religion', 'dob', 'status', 'is_current', 'arabic_department', 'arabic_class'],
            'sms_settings'                  => ['id', 'api_provider', 'api_method', 'api_url', 'api_token', 'api_user', 'api_sender_id', 'api_enabled', 'sms_balance', 'sms_buy'],
            'sms_templates'                 => ['event_key', 'content', 'is_enabled'],
            'finance_account_heads'         => ['id', 'ac_type', 'ac_category', 'parent_id', 'ac_code', 'ac_head', 'period_type', 'has_child', 'is_late_fee', 'status'],
            'finance_student_monthly_fees'  => ['id', 'student_id', 'session_id', 'month', 'ac_head_id', 'amount'],
            'finance_monthly_fee_settings'  => ['id', 'session_id', 'class_id', 'section_id', 'shift_id', 'gender', 'late_fee_due_day'],
            'finance_monthly_fee_items'     => ['id', 'setting_id', 'month', 'ac_head_id', 'amount'],
            'finance_student_waivers'       => ['id', 'student_id', 'session_id', 'month', 'ac_head_id', 'waiver_type', 'waiver_value', 'status'],
            'finance_fee_collections'       => ['id', 'student_id', 'session_id', 'branch_id', 'period_type', 'month', 'ac_head_id', 'amount', 'payment_method', 'status'],
            'exam_fee_online_claims'        => ['id', 'session_id', 'term_id', 'student_id', 'ac_head_id', 'month', 'amount', 'status'],
            'system_users'                  => ['id', 'branch_id', 'user_type', 'username', 'status', 'permissions_restricted'],
            'user_menu_permissions'         => ['id', 'system_user_id', 'page_key', 'can_add', 'can_edit', 'can_delete'],
            'role_permission_settings'      => ['user_type', 'restricted'],
            'role_menu_permissions'         => ['id', 'user_type', 'page_key', 'can_add', 'can_edit', 'can_delete'],
            'system_roles'                  => ['role_name', 'description', 'is_system'],
            'activity_logs'                 => ['id', 'username', 'user_type', 'module', 'action', 'description', 'ip_address'],
            'institute_settings'            => ['id', 'institute_name', 'logo_path'],
            'branches'                      => ['id', 'branch_name', 'address', 'city', 'zip_code', 'status'],
            'formative_settings'            => ['id', 'session_id', 'class_id', 'term_id', 'subject_id', 'part_id', 'status'],
            'exam_models'                   => ['id', 'session_id', 'class_id', 'model_name', 'status'],
            'notices'                       => ['id', 'title', 'notice_date', 'is_active'],
            'academic_holidays'             => ['id', 'holiday_name', 'start_date', 'end_date', 'holiday_type', 'status'],
            'sales_invoices'                => ['id', 'buyer_type', 'student_pk', 'due_amount'],
            'sms_logs'                      => ['id', 'student_id', 'phone', 'purpose', 'message', 'status'],
        ];
        foreach (array_keys($this->columns) as $t) {
            $this->tables[$t] = [];
        }
    }

    public function beginTransaction(): bool { $this->inTx = true; return true; }
    public function commit(): bool { $this->inTx = false; return true; }
    public function rollBack(): bool { $this->inTx = false; return true; }
    public function inTransaction(): bool { return $this->inTx; }
    public function lastInsertId(?string $name = null): string|false { return (string) $this->lastInsertIdVal; }

    public function quote(string $string, int $type = PDO::PARAM_STR): string|false
    {
        return "'" . addslashes($string) . "'";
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
        $norm = trim(preg_replace('/\s+/', ' ', $statement));
        if (preg_match('/CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?[`"]?(\w+)[`"]?\s*\(/i', $norm, $m)) {
            $tbl = $m[1];
            if (!isset($this->tables[$tbl])) {
                $this->tables[$tbl] = [];
                $this->columns[$tbl] = $this->columns[$tbl] ?? ['id'];
            }
            return 0;
        }
        if (preg_match('/ALTER\s+TABLE\s+[`"]?(\w+)[`"]?\s+ADD\s+(?:COLUMN\s+)?[`"]?(\w+)[`"]?/i', $norm, $m)) {
            $t = $m[1];
            $c = $m[2];
            if (!in_array($c, $this->columns[$t] ?? [], true)) {
                $this->columns[$t][] = $c;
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
            return new MlorMockStmt($st->fetchAll($fetchMode));
        }
        return $st;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $pdo = $this;
        return new class($pdo, $query) extends PDOStatement {
            private MlorInMemoryPDO $db;
            private string $sql;
            private array $rows = [];
            private int $cursor = 0;
            private int $affected = 0;

            public function __construct(MlorInMemoryPDO $db, string $sql)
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
            return [['DATABASE()' => 'mlor_spec_db']];
        }
        if (preg_match('/^SHOW\s+TABLES\s+LIKE\s+\'(\w+)\'/i', $sql, $m)) {
            return isset($this->tables[$m[1]]) ? [['Table' => $m[1]]] : [];
        }
        if (preg_match('/^SHOW\s+COLUMNS\s+FROM\s+[`"]?(\w+)[`"]?(?:\s+LIKE\s+\'([^\']+)\')?/i', $sql, $m)) {
            $cols = $this->columns[$m[1]] ?? [];
            if (!empty($m[2])) {
                $cols = array_values(array_filter($cols, static fn($c) => $c === $m[2]));
            }
            return array_map(static fn($c) => ['Field' => $c, 'Type' => 'varchar(60)'], $cols);
        }
        if (stripos($sql, 'information_schema.TABLES') !== false) {
            $tbl = (string) ($p[0] ?? '');
            return isset($this->tables[$tbl]) ? [['1' => 1]] : [];
        }
        if (stripos($sql, 'information_schema.COLUMNS') !== false) {
            if (count($p) >= 2) {
                $tbl = (string) $p[0];
                $col = (string) $p[1];
                return in_array($col, $this->columns[$tbl] ?? [], true) ? [['1' => 1]] : [];
            }
            return [['COLUMN_NAME' => 'permissions_restricted']];
        }

        // UPDATE exam_terms
        if (stripos($sql, 'UPDATE exam_terms SET website_result_publish = NOT website_result_publish') === 0) {
            $id = (int) ($p[0] ?? 0);
            $sid = isset($p[1]) ? (int) $p[1] : null;
            $cnt = 0;
            foreach ($this->tables['exam_terms'] as &$r) {
                if ((int) $r['id'] === $id && ($sid === null || (int) $r['session_id'] === $sid)) {
                    $r['website_result_publish'] = empty($r['website_result_publish']) ? 1 : 0;
                    $cnt++;
                }
            }
            unset($r);
            $this->lastRowCount = $cnt;
            return [];
        }
        if (stripos($sql, 'UPDATE exam_terms SET admit_card_with_routine') === 0) {
            $tid = (int) ($p[4] ?? 0);
            $cnt = 0;
            foreach ($this->tables['exam_terms'] as &$r) {
                if ((int) $r['id'] === $tid) {
                    $r['admit_card_with_routine']       = (int) ($p[0] ?? 0);
                    $r['admit_card_with_instruction']   = (int) ($p[1] ?? 0);
                    $r['exam_routine_with_instruction'] = (int) ($p[2] ?? 0);
                    $r['website_result_publish']        = (int) ($p[3] ?? 0);
                    $cnt++;
                }
            }
            unset($r);
            $this->lastRowCount = $cnt;
            return [];
        }

        if (stripos($sql, 'INSERT INTO sms_logs') === 0) {
            $this->tables['sms_logs'][] = [
                'id'         => count($this->tables['sms_logs']) + 1,
                'student_id' => $p[0] ?? null,
                'phone'      => $p[1] ?? '',
                'purpose'    => 'result',
                'message'    => $p[2] ?? '',
                'status'     => $p[3] ?? 'Sent',
                'response'   => $p[4] ?? '',
                'sent_by'    => $p[5] ?? '',
            ];
            $this->lastRowCount = 1;
            return [];
        }
        if (stripos($sql, 'INSERT IGNORE INTO system_roles') === 0 || stripos($sql, 'INSERT INTO activity_logs') === 0) {
            $this->lastRowCount = 1;
            return [];
        }

        // exam_result_settings
        if (str_contains($sql, 'FROM exam_result_settings')) {
            $rows = $this->tables['exam_result_settings'];
            if (preg_match('/^SELECT\s+([a-zA-Z0-9_]+)\s+FROM\s+exam_result_settings/i', $sql, $cm)) {
                $col = $cm[1];
                return array_map(static fn($r) => [$col => $r[$col] ?? null], $rows);
            }
            return $rows;
        }

        // result_merit_tiebreakers
        if (str_contains($sql, 'FROM result_merit_tiebreakers')) {
            $sid = (int) ($p[0] ?? 0);
            $cid = (int) ($p[1] ?? 0);
            $subMap = array_column($this->tables['academic_subjects'], 'subject_name', 'id');
            $rows = [];
            foreach ($this->tables['result_merit_tiebreakers'] as $r) {
                if ((int) $r['session_id'] === $sid && (int) ($r['class_id'] ?? 0) === $cid && ($r['status'] ?? 'Active') === 'Active') {
                    $r['subject_name'] = $subMap[(int) ($r['subject_id'] ?? 0)] ?? null;
                    $rows[] = $r;
                }
            }
            usort($rows, static fn($a, $b) => ((int) $a['priority_order'] <=> (int) $b['priority_order']));
            return $rows;
        }

        // Permissions tables
        if (str_contains($sql, 'FROM system_users WHERE id = ?')) {
            $id = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['system_users'], static fn($r) => (int) $r['id'] === $id));
        }
        if (str_contains($sql, 'FROM user_menu_permissions WHERE system_user_id = ?')) {
            $uid = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['user_menu_permissions'], static fn($r) => (int) $r['system_user_id'] === $uid));
        }
        if (str_contains($sql, 'FROM role_permission_settings WHERE user_type = ?')) {
            $ut = (string) ($p[0] ?? '');
            return array_values(array_filter($this->tables['role_permission_settings'], static fn($r) => (string) $r['user_type'] === $ut));
        }
        if (str_contains($sql, 'FROM role_menu_permissions WHERE user_type = ?')) {
            $ut = (string) ($p[0] ?? '');
            return array_values(array_filter($this->tables['role_menu_permissions'], static fn($r) => (string) $r['user_type'] === $ut));
        }

        // exam_working_days & exam_term_attendance_summary & student_daily_attendance
        if (str_contains($sql, 'FROM exam_working_days')) {
            $tid = (int) ($p[0] ?? 0);
            return array_values(array_filter($this->tables['exam_working_days'], static fn($r) => (int) $r['term_id'] === $tid && ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM exam_term_attendance_summary')) {
            $tid = (int) ($p[0] ?? 0);
            $sids = array_map('intval', array_slice($p, 1));
            return array_values(array_filter($this->tables['exam_term_attendance_summary'], static fn($r) => (int) $r['term_id'] === $tid && in_array((int) $r['student_id'], $sids, true)));
        }
        if (str_contains($sql, 'FROM student_daily_attendance')) {
            if (str_contains($sql, 'CURDATE()')) {
                return [];
            }
            $sids = array_map('intval', $p);
            if (str_contains($sql, 'GROUP BY student_id, status')) {
                $counts = [];
                foreach ($this->tables['student_daily_attendance'] as $r) {
                    $sid = (int) $r['student_id'];
                    if ($sids && !in_array($sid, $sids, true)) { continue; }
                    $k = $sid . ':' . $r['status'];
                    if (!isset($counts[$k])) {
                        $counts[$k] = ['student_id' => $sid, 'status' => $r['status'], 'cnt' => 0];
                    }
                    $counts[$k]['cnt']++;
                }
                return array_values($counts);
            }
            $agg = [];
            foreach ($this->tables['student_daily_attendance'] as $r) {
                $sid = (int) $r['student_id'];
                if ($sids && !in_array($sid, $sids, true)) { continue; }
                if (!isset($agg[$sid])) {
                    $agg[$sid] = ['student_id' => $sid, 'present_days' => 0, 'total_days' => 0];
                }
                if (($r['status'] ?? '') === 'Present') { $agg[$sid]['present_days']++; }
                $agg[$sid]['total_days']++;
            }
            return array_values($agg);
        }

        // students
        if (str_contains($sql, 'FROM students')) {
            if (str_contains($sql, 'DISTINCT TRIM(arabic_class)')) {
                $vals = [];
                foreach ($this->tables['students'] as $r) {
                    $ac = trim((string) ($r['arabic_class'] ?? ''));
                    if ($ac !== '' && !in_array($ac, $vals, true)) {
                        $vals[] = $ac;
                    }
                }
                sort($vals);
                return array_map(static fn($v) => ['arabic_class' => $v], $vals);
            }
            if (preg_match('/id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cnt = substr_count($mi[1], '?');
                $ids = $cnt > 0 ? array_map('intval', array_slice($p, 0, $cnt)) : [];
                $rows = array_values(array_filter($this->tables['students'], static fn($r) => in_array((int) $r['id'], $ids, true)));
                if (str_contains($sql, "status = 'Active'")) {
                    $rows = array_values(array_filter($rows, static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
                }
                if (preg_match('/branch_id\s*=\s*\?/i', $sql)) {
                    $bid = (int) ($p[$cnt] ?? 0);
                    $rows = array_values(array_filter($rows, static fn($r) => empty($r['branch_id']) || (int) $r['branch_id'] === $bid));
                }
                return $rows;
            }
            if (str_contains($sql, 'WHERE id = ?') || str_contains($sql, 'WHERE id=?')) {
                $id = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['students'], static fn($r) => (int) $r['id'] === $id));
            }
            if (str_contains($sql, 'students.session_id = ?')) {
                $pi = 0;
                $sid   = (int) ($p[$pi++] ?? 0);
                $cid   = (int) ($p[$pi++] ?? 0);
                $shid  = (int) ($p[$pi++] ?? 0);
                $secid = (int) ($p[$pi++] ?? 0);
                $gid   = str_contains($sql, 'students.group_id = ?') ? (int) ($p[$pi++] ?? 0) : null;
                $adept = str_contains($sql, 'students.arabic_department = ?') ? (string) ($p[$pi++] ?? '') : null;
                $acls  = str_contains($sql, 'students.arabic_class = ?') ? (string) ($p[$pi++] ?? '') : null;
                $bid   = str_contains($sql, 'students.branch_id = ?') ? (int) ($p[$pi++] ?? 0) : null;
                $rows = array_values(array_filter($this->tables['students'], static function ($r) use ($sid, $cid, $shid, $secid, $gid, $adept, $acls, $bid): bool {
                    if (($r['status'] ?? 'Active') !== 'Active') { return false; }
                    if ((int) ($r['session_id'] ?? 0) !== $sid) { return false; }
                    if ((int) ($r['class_id'] ?? 0) !== $cid) { return false; }
                    if ((int) ($r['shift_id'] ?? 0) !== $shid) { return false; }
                    if ((int) ($r['section_id'] ?? 0) !== $secid) { return false; }
                    if ($gid !== null && (int) ($r['group_id'] ?? 0) !== $gid) { return false; }
                    if ($adept !== null && (string) ($r['arabic_department'] ?? '') !== $adept) { return false; }
                    if ($acls !== null && (string) ($r['arabic_class'] ?? '') !== $acls) { return false; }
                    if ($bid !== null && !empty($r['branch_id']) && (int) $r['branch_id'] !== $bid) { return false; }
                    return true;
                }));
                usort($rows, static fn($a, $b) => ((int) ($a['roll_no'] ?? 0) <=> (int) ($b['roll_no'] ?? 0)) ?: strcmp((string) ($a['roll_no'] ?? ''), (string) ($b['roll_no'] ?? '')));
                return $rows;
            }
            return $this->tables['students'];
        }

        // academic_sessions / classes / shifts / groups / sections / subjects
        if (str_contains($sql, 'FROM academic_sessions')) {
            if (str_contains($sql, 'is_current_session = 1')) {
                return array_values(array_filter($this->tables['academic_sessions'], static fn($r) => (int) ($r['is_current_session'] ?? 0) === 1));
            }
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['academic_sessions'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+session_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['session_name' => $r['session_name']], $rows);
                }
                return $rows;
            }
            $rows = $this->tables['academic_sessions'];
            usort($rows, static fn($a, $b) => strcmp((string) ($b['session_name'] ?? ''), (string) ($a['session_name'] ?? '')));
            return $rows;
        }
        if (str_contains($sql, 'FROM academic_classes')) {
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['academic_classes'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+class_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['class_name' => $r['class_name']], $rows);
                }
                return $rows;
            }
            return array_values(array_filter($this->tables['academic_classes'], static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM academic_shifts')) {
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['academic_shifts'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+shift_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['shift_name' => $r['shift_name']], $rows);
                }
                return $rows;
            }
            return array_values(array_filter($this->tables['academic_shifts'], static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM academic_groups')) {
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['academic_groups'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+group_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['group_name' => $r['group_name']], $rows);
                }
                return $rows;
            }
            return array_values(array_filter($this->tables['academic_groups'], static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM `academic_sections`') || str_contains($sql, 'FROM academic_sections')) {
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['academic_sections'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+section_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['section_name' => $r['section_name']], $rows);
                }
                return $rows;
            }
            return array_values(array_filter($this->tables['academic_sections'], static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM academic_subjects') && !str_contains($sql, 'exam_assign_subjects')) {
            return array_values(array_filter($this->tables['academic_subjects'], static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM result_separate_groups')) {
            return $this->tables['result_separate_groups'];
        }
        if (str_contains($sql, 'FROM sms_settings')) {
            return $this->tables['sms_settings'] ?: [['id' => 1, 'api_provider' => 'GreenWeb', 'api_method' => 'GET', 'api_url' => 'https://example.invalid', 'api_token' => '', 'api_user' => '', 'api_sender_id' => '', 'api_enabled' => 1]];
        }
        if (str_contains($sql, 'FROM sms_templates')) {
            return $this->tables['sms_templates'];
        }

        // exam_terms
        if (str_contains($sql, 'FROM exam_terms')) {
            if (str_contains($sql, 'EXISTS (SELECT 1 FROM exam_marks')) {
                $sid = (int) ($p[0] ?? 0);
                $stuId = (int) ($p[1] ?? 0);
                $markedTerms = [];
                foreach ($this->tables['exam_marks'] as $m) {
                    if ((int) $m['student_id'] === $stuId && $m['marks_obtained'] !== null) {
                        $markedTerms[(int) $m['term_id']] = true;
                    }
                }
                $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) =>
                    (int) $r['session_id'] === $sid
                    && ($r['status'] ?? 'Active') === 'Active'
                    && (int) ($r['website_result_publish'] ?? 0) === 1
                    && isset($markedTerms[(int) $r['id']])
                ));
                usort($rows, static fn($a, $b) => ((int) $b['rank'] <=> (int) $a['rank']) ?: ((int) $b['id'] <=> (int) $a['id']));
                return $rows;
            }
            if (str_contains($sql, 'LEFT JOIN finance_account_heads')) {
                $tid = (int) ($p[0] ?? 0);
                $heads = array_column($this->tables['finance_account_heads'], null, 'id');
                foreach ($this->tables['exam_terms'] as $r) {
                    if ((int) $r['id'] === $tid) {
                        $hid = (int) ($r['exam_fee_head_id'] ?? 0);
                        $h = $heads[$hid] ?? [];
                        return [[
                            'fee_month' => $r['fee_month'] ?? null,
                            'exam_fee_head_id' => $r['exam_fee_head_id'] ?? null,
                            'ac_head' => $h['ac_head'] ?? null,
                            'ac_code' => $h['ac_code'] ?? null,
                        ]];
                    }
                }
                return [];
            }
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+term_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['term_name' => $r['term_name']], $rows);
                }
                return $rows;
            }
            if (str_contains($sql, 'parent_term_id = ?')) {
                $ptid = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) ($r['parent_term_id'] ?? 0) === $ptid && ($r['status'] ?? 'Active') === 'Active'));
            }
            if (str_contains($sql, 'session_id = ?')) {
                $sid = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['exam_terms'], static fn($r) => (int) ($r['session_id'] ?? 0) === $sid));
                usort($rows, static fn($a, $b) => ((int) ($a['rank'] ?? 0) <=> (int) ($b['rank'] ?? 0)) ?: ((int) $a['id'] <=> (int) $b['id']));
                return $rows;
            }
            return $this->tables['exam_terms'];
        }

        // finance fee resolution for ef_is_eligible
        if (str_contains($sql, 'FROM finance_account_heads')) {
            if (str_contains($sql, 'is_late_fee = 1')) {
                return array_values(array_filter($this->tables['finance_account_heads'], static fn($r) => !empty($r['is_late_fee'])));
            }
            return array_values(array_filter($this->tables['finance_account_heads'], static fn($r) => ($r['status'] ?? 'Active') === 'Active'));
        }
        if (str_contains($sql, 'FROM finance_student_monthly_fees')) {
            [$stuId, $sid, $mo] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0), (int) ($p[2] ?? 0)];
            return array_values(array_filter($this->tables['finance_student_monthly_fees'], static fn($r) =>
                (int) $r['student_id'] === $stuId && (int) $r['session_id'] === $sid && (int) $r['month'] === $mo
            ));
        }
        if (str_contains($sql, 'FROM finance_monthly_fee_settings')) {
            return $this->tables['finance_monthly_fee_settings'];
        }
        if (str_contains($sql, 'FROM finance_monthly_fee_items')) {
            [$setId, $mo] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0)];
            return array_values(array_filter($this->tables['finance_monthly_fee_items'], static fn($r) =>
                (int) $r['setting_id'] === $setId && (int) $r['month'] === $mo
            ));
        }
        if (str_contains($sql, 'FROM finance_student_waivers')) {
            [$stuId, $sid, $mo] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0), (int) ($p[2] ?? 0)];
            return array_values(array_filter($this->tables['finance_student_waivers'], static fn($r) =>
                (int) $r['student_id'] === $stuId && (int) $r['session_id'] === $sid && (int) $r['month'] === $mo && ($r['status'] ?? 'Active') === 'Active'
            ));
        }
        if (str_contains($sql, 'FROM finance_fee_collections')) {
            [$stuId, $sid, $ptype, $mo] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0), (string) ($p[2] ?? 'Monthly'), (int) ($p[3] ?? 0)];
            $byHead = [];
            foreach ($this->tables['finance_fee_collections'] as $r) {
                if ((int) $r['student_id'] === $stuId && (int) $r['session_id'] === $sid && ($r['period_type'] ?? '') === $ptype && (int) $r['month'] === $mo && ($r['status'] ?? 'Paid') === 'Paid') {
                    $hid = $r['ac_head_id'];
                    $key = $hid === null ? '__null__' : (string) (int) $hid;
                    if (!isset($byHead[$key])) {
                        $byHead[$key] = ['ac_head_id' => $hid, 'paid_amt' => 0.0];
                    }
                    $byHead[$key]['paid_amt'] += (float) $r['amount'];
                }
            }
            return array_values($byHead);
        }
        if (str_contains($sql, 'FROM exam_fee_online_claims')) {
            [$tid, $stuId] = [(int) ($p[0] ?? 0), (int) ($p[1] ?? 0)];
            return array_values(array_filter($this->tables['exam_fee_online_claims'], static fn($r) =>
                (int) $r['term_id'] === $tid && (int) $r['student_id'] === $stuId
            ));
        }

        // Academic subjects / parts / assign / marks / attendance / grades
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
        if (str_contains($sql, 'FROM exam_parts')) {
            if (str_contains($sql, 'WHERE id = ?')) {
                $id = (int) ($p[0] ?? 0);
                $rows = array_values(array_filter($this->tables['exam_parts'], static fn($r) => (int) $r['id'] === $id));
                if (preg_match('/^SELECT\s+part_name\s+FROM/i', $sql)) {
                    return array_map(static fn($r) => ['part_name' => $r['part_name']], $rows);
                }
                return $rows;
            }
            return $this->tables['exam_parts'];
        }
        if (str_contains($sql, 'FROM exam_grade_points')) {
            $sid = (int) ($p[0] ?? 0);
            $rows = array_values(array_filter($this->tables['exam_grade_points'], static fn($r) => (int) $r['session_id'] === $sid));
            usort($rows, static fn($a, $b) => ((float) $b['mark_from'] <=> (float) $a['mark_from']));
            return $rows;
        }
        if (str_contains($sql, 'FROM exam_marks')) {
            if (str_contains($sql, 'GROUP BY student_id, subject_id, term_id')) {
                return [];
            }
            $tid = (int) ($p[0] ?? 0);
            if (preg_match('/subject_id\s+IN\s*\(([^)]+)\)\s+AND\s+student_id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cSubj = substr_count($mi[1], '?');
                $cStu  = substr_count($mi[2], '?');
                $subjIds = array_map('intval', array_slice($p, 1, $cSubj));
                $stuIds  = array_map('intval', array_slice($p, 1 + $cSubj, $cStu));
                $pidFilter = str_contains($sql, 'AND part_id = ?') ? (int) ($p[1 + $cSubj + $cStu] ?? 0) : 0;
                return array_values(array_filter($this->tables['exam_marks'], static fn($r) =>
                    (int) $r['term_id'] === $tid
                    && in_array((int) $r['subject_id'], $subjIds, true)
                    && in_array((int) $r['student_id'], $stuIds, true)
                    && ($pidFilter <= 0 || (int) $r['part_id'] === $pidFilter)
                ));
            }
            $stuId = (int) ($p[1] ?? 0);
            $subjIds = array_map('intval', array_slice($p, 2));
            return array_values(array_filter($this->tables['exam_marks'], static fn($r) =>
                (int) $r['term_id'] === $tid && (int) $r['student_id'] === $stuId && (!$subjIds || in_array((int) $r['subject_id'], $subjIds, true))
            ));
        }
        if (str_contains($sql, 'FROM exam_attendance_subject')) {
            $tid = (int) ($p[0] ?? 0);
            if (preg_match('/subject_id\s+IN\s*\(([^)]+)\)\s+AND\s+student_id\s+IN\s*\(([^)]+)\)/i', $sql, $mi)) {
                $cSubj = substr_count($mi[1], '?');
                $cStu  = substr_count($mi[2], '?');
                $subjIds = array_map('intval', array_slice($p, 1, $cSubj));
                $stuIds  = array_map('intval', array_slice($p, 1 + $cSubj, $cStu));
                $pidFilter = str_contains($sql, 'AND part_id = ?') ? (int) ($p[1 + $cSubj + $cStu] ?? 0) : 0;
                return array_values(array_filter($this->tables['exam_attendance_subject'], static fn($r) =>
                    (int) $r['term_id'] === $tid
                    && in_array((int) $r['subject_id'], $subjIds, true)
                    && in_array((int) $r['student_id'], $stuIds, true)
                    && ($pidFilter <= 0 || (int) $r['part_id'] === $pidFilter)
                ));
            }
            $stuId = (int) ($p[1] ?? 0);
            return array_values(array_filter($this->tables['exam_attendance_subject'], static fn($r) =>
                (int) $r['term_id'] === $tid && (int) $r['student_id'] === $stuId
            ));
        }
        if (str_contains($sql, 'FROM institute_settings')) {
            return $this->tables['institute_settings'] ?: [['id' => 1, 'institute_name' => 'Spec Academy', 'logo_path' => '']];
        }
        if (str_contains($sql, 'FROM branches')) {
            return $this->tables['branches'] ?: [['id' => 1, 'branch_name' => 'Main', 'address' => '', 'city' => '', 'zip_code' => '', 'status' => 'Active']];
        }

        return [];
    }
}

function mlor_seed_m2_pdo(array $overrides = []): MlorInMemoryPDO
{
    $pdo = new MlorInMemoryPDO();
    $pdo->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
    $pdo->tables['academic_classes']  = [['id' => 10, 'class_name' => 'Six', 'class_code' => '6', 'has_group' => 1, 'rank' => 6, 'status' => 'Active']];
    $pdo->tables['academic_shifts']   = [['id' => 1, 'shift_name' => 'Morning', 'status' => 'Active']];
    $pdo->tables['academic_sections'] = [['id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_name' => 'A', 'status' => 'Active']];
    $pdo->tables['academic_groups']   = [['id' => 1, 'class_id' => 10, 'group_name' => 'Science', 'status' => 'Active']];
    $pdo->tables['academic_subjects'] = [
        ['id' => 101, 'class_id' => 10, 'subject_name' => 'Bangla', 'subject_code' => '101', 'full_marks' => 200, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active'],
        ['id' => 102, 'class_id' => 10, 'subject_name' => 'Math',   'subject_code' => '102', 'full_marks' => 200, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 2, 'status' => 'Active'],
        ['id' => 103, 'class_id' => 10, 'subject_name' => 'Quran',  'subject_code' => '103', 'full_marks' => 100, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'arabic', 'sort_order' => 3, 'status' => 'Active'],
    ];
    $pdo->tables['exam_terms'] = [['id' => 20, 'session_id' => 1, 'term_name' => 'Annual Exam', 'rank' => 1, 'status' => 'Active']];
    $pdo->tables['exam_parts'] = [['id' => 1, 'session_id' => 1, 'part_name' => 'Written', 'part_short_name' => 'Wr', 'rank' => 1, 'status' => 'Active']];
    $pdo->tables['exam_grade_points'] = [
        ['id' => 1, 'session_id' => 1, 'grade_letter' => 'A+', 'gpa' => 5.00, 'mark_from' => 80, 'mark_to' => 100, 'remarks' => 'Excellent'],
        ['id' => 2, 'session_id' => 1, 'grade_letter' => 'A',  'gpa' => 4.00, 'mark_from' => 70, 'mark_to' => 79,  'remarks' => 'Very Good'],
        ['id' => 3, 'session_id' => 1, 'grade_letter' => 'A-', 'gpa' => 3.50, 'mark_from' => 60, 'mark_to' => 69,  'remarks' => 'Good'],
        ['id' => 4, 'session_id' => 1, 'grade_letter' => 'B',  'gpa' => 3.00, 'mark_from' => 50, 'mark_to' => 59,  'remarks' => 'Satisfactory'],
        ['id' => 5, 'session_id' => 1, 'grade_letter' => 'C',  'gpa' => 2.00, 'mark_from' => 40, 'mark_to' => 49,  'remarks' => 'Average'],
        ['id' => 6, 'session_id' => 1, 'grade_letter' => 'D',  'gpa' => 1.00, 'mark_from' => 33, 'mark_to' => 39,  'remarks' => 'Pass'],
        ['id' => 7, 'session_id' => 1, 'grade_letter' => 'F',  'gpa' => 0.00, 'mark_from' => 0,  'mark_to' => 32,  'remarks' => 'Fail'],
    ];
    $pdo->tables['exam_assign_subjects'] = [
        ['id' => 1, 'session_id' => 1, 'class_id' => 10, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 200, 'pass_mark_subject' => 66, 'full_mark_exam' => 200, 'pass_mark_exam' => 66, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
        ['id' => 2, 'session_id' => 1, 'class_id' => 10, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'full_mark_subject' => 200, 'pass_mark_subject' => 66, 'full_mark_exam' => 200, 'pass_mark_exam' => 66, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
        ['id' => 3, 'session_id' => 1, 'class_id' => 10, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'full_mark_subject' => 100, 'pass_mark_subject' => 33, 'full_mark_exam' => 100, 'pass_mark_exam' => 33, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ];
    // Students:
    //  801 Roll 5: 180+160=340, GPA 5.00 (Pass)
    //  802 Roll 10: 160+140=300, GPA 4.50 (Pass)
    //  803 Roll 2: 190+110=300, GPA 4.00 (Pass) -> same Total 300, lower GPA, smaller Roll!
    //  804 Roll 1: 140+140=280, GPA 4.00 (Pass)
    //  805 Roll 3: 190+50=240, Fail (Fail)
    $pdo->tables['students'] = [
        ['id' => 801, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-801', 'roll_no' => '5',  'name_en' => 'Amina Top',   'guardian_phone' => '01700000801', 'arabic_department' => 'নাজেরা', 'arabic_class' => 'One', 'status' => 'Active', 'is_current' => 1],
        ['id' => 802, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-802', 'roll_no' => '10', 'name_en' => 'Bilal Ten',   'guardian_phone' => '01700000802', 'arabic_department' => 'নাজেরা', 'arabic_class' => 'One', 'status' => 'Active', 'is_current' => 1],
        ['id' => 803, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-803', 'roll_no' => '2',  'name_en' => 'Champa Two',  'guardian_phone' => '01700000803', 'arabic_department' => 'নাজেরা', 'arabic_class' => 'One', 'status' => 'Active', 'is_current' => 1],
        ['id' => 804, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-804', 'roll_no' => '1',  'name_en' => 'Dalia One',   'guardian_phone' => '01700000804', 'arabic_department' => 'নাজেরা', 'arabic_class' => 'One', 'status' => 'Active', 'is_current' => 1],
        ['id' => 805, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-805', 'roll_no' => '3',  'name_en' => 'Emon Fail',   'guardian_phone' => '01700000805', 'arabic_department' => 'নাজেরা', 'arabic_class' => 'One', 'status' => 'Active', 'is_current' => 1],
    ];
    $pdo->tables['exam_marks'] = [
        ['id' => 1, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 801, 'marks_obtained' => 180],
        ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 801, 'marks_obtained' => 160],
        ['id' => 3, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 802, 'marks_obtained' => 160],
        ['id' => 4, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 802, 'marks_obtained' => 140],
        ['id' => 5, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 803, 'marks_obtained' => 190],
        ['id' => 6, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 803, 'marks_obtained' => 110],
        ['id' => 7, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 804, 'marks_obtained' => 140],
        ['id' => 8, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 804, 'marks_obtained' => 140],
        ['id' => 9, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 805, 'marks_obtained' => 190],
        ['id' => 10,'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 805, 'marks_obtained' => 50],
    ];
    $pdo->tables['exam_result_settings'] = [[
        'id' => 1,
        'enable_merit_tiebreaker' => 1,
        'calculate_merit_position_by_marks' => 0,
        'show_powered_by' => 1,
        'left_signature' => 'Class Teacher',
        'right_signature' => 'Head Master',
    ]];
    $pdo->tables['institute_settings'] = [[
        'id' => 1,
        'institute_name' => 'Spec Model School',
        'logo_path' => '',
        'website' => 'https://spec.example.invalid',
        'phone_number' => '01700000000',
    ]];
    $pdo->tables['branches'] = [[
        'id' => 1, 'branch_name' => 'Spec Campus', 'address' => 'Road 1', 'city' => 'Dhaka', 'zip_code' => '1200', 'phone' => '01700000000', 'status' => 'Active',
    ]];
    foreach ($overrides as $tbl => $rows) {
        $pdo->tables[$tbl] = $rows;
    }
    return $pdo;
}

function mlor_extract_table_structure(string $html, string $tableSelectorClass): array
{
    $dom = new DOMDocument();
    libxml_use_internal_errors(true);
    $dom->loadHTML('<?xml encoding="utf-8" ?>' . $html);
    libxml_clear_errors();
    $xp = new DOMXPath($dom);
    $tables = $xp->query("//table[contains(concat(' ', normalize-space(@class), ' '), ' {$tableSelectorClass} ')]");
    if (!$tables || $tables->length === 0) {
        return ['headers' => [], 'rows' => []];
    }
    $tbl = $tables->item(0);
    $headers = [];
    $firstTr = $xp->query('.//thead/tr[1]/th', $tbl);
    if ($firstTr) {
        foreach ($firstTr as $th) {
            $headers[] = [
                'text' => trim(preg_replace('/\s+/', ' ', $th->textContent)),
                'class' => $th instanceof DOMElement ? $th->getAttribute('class') : '',
                'colspan' => $th instanceof DOMElement ? $th->getAttribute('colspan') : '',
            ];
        }
    }
    $rows = [];
    $bodyTrs = $xp->query('.//tbody/tr', $tbl);
    if ($bodyTrs) {
        foreach ($bodyTrs as $tr) {
            $cells = [];
            foreach ($xp->query('./td', $tr) as $td) {
                $cells[] = trim(preg_replace('/\s+/', ' ', $td->textContent));
            }
            $rows[] = $cells;
        }
    }
    return ['headers' => $headers, 'rows' => $rows];
}

if (defined('MLOR_LIB_ONLY')) {
    return;
}

$failures = [];
$passed = 0;
function mlor_check(bool $cond, string $label): void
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

function mlor_run_php_snippet(string $code): array
{
    $specFile = __FILE__;
    $prelude = "define('MLOR_LIB_ONLY', true); require " . var_export($specFile, true) . ";\n";
    $desc = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open([PHP_BINARY], $desc, $pipes, dirname(__DIR__));
    if (!is_resource($proc)) {
        return ['code' => -1, 'out' => '', 'err' => 'proc_open failed'];
    }
    fwrite($pipes[0], "<?php\n" . $prelude . $code);
    fclose($pipes[0]);
    $out = (string) stream_get_contents($pipes[1]);
    $err = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $codeExit = proc_close($proc);
    return ['code' => $codeExit, 'out' => $out, 'err' => $err];
}

// =========================================================================
// PART 1: Milestone M1 — Merit Ranking Engine
// =========================================================================

// 1.1 Roll comparator natural order + zero-padding + empty/duplicate fallback
mlor_check(
    rc_compare_roll_asc('2', '10') < 0
    && rc_compare_roll_asc('10', '2') > 0
    && rc_compare_roll_asc('02', '10') < 0
    && rc_compare_roll_asc('A-2', 'A-10') < 0
    && rc_compare_roll_asc('1', '') < 0
    && rc_compare_roll_asc('', '1') > 0
    && rc_compare_roll_asc('', '', 10, 20) < 0
    && rc_compare_roll_asc('5', '5', 22, 11) > 0,
    'M1: rc_compare_roll_asc() orders natural numeric/alphanumeric rolls, puts empty last, and breaks ties by ID'
);

// 1.2 Empty students returns []
$pdoM1 = new MlorInMemoryPDO();
mlor_check(rc_build_merit_map($pdoM1, [], 1, 10) === [], 'M1: rc_build_merit_map() returns [] for empty input');

// 1.3 Backward compat: 4-arg call ('master_settings' + competition 1,2,2,4 + client_updates_batch_2026_12 scenario)
$pdoCompat = new MlorInMemoryPDO();
$pdoCompat->tables['exam_result_settings'] = [['id' => 1, 'enable_merit_tiebreaker' => 1, 'calculate_merit_position_by_marks' => 0]];
$pdoCompat->tables['result_merit_tiebreakers'] = [
    ['id' => 1, 'session_id' => 99999, 'class_id' => 99999, 'criterion_type' => 'subject', 'subject_id' => 101, 'priority_order' => 1, 'status' => 'Active'],
    ['id' => 2, 'session_id' => 99999, 'class_id' => 99999, 'criterion_type' => 'subject', 'subject_id' => 102, 'priority_order' => 2, 'status' => 'Active'],
];
$batchMap = rc_build_merit_map($pdoCompat, [
    ['id' => 1, 'gpa' => 5.00, 'total' => 270, 'subject_marks' => [101 => 85, 102 => 90]],
    ['id' => 2, 'gpa' => 5.00, 'total' => 270, 'subject_marks' => [101 => 92, 102 => 80]],
    ['id' => 3, 'gpa' => 4.50, 'total' => 280, 'subject_marks' => [101 => 99, 102 => 99]],
], 99999, 99999);
mlor_check(
    ($batchMap[2] ?? '') === '1' && ($batchMap[1] ?? '') === '2' && ($batchMap[3] ?? '') === '3',
    'M1: 4-arg backward compat matches client_updates_batch_2026_12 scenario (GPA -> Total -> Subject tiebreakers)'
);

$pdoComp = new MlorInMemoryPDO();
$pdoComp->tables['exam_result_settings'] = [['id' => 1, 'enable_merit_tiebreaker' => 0, 'calculate_merit_position_by_marks' => 0]];
$compMap = rc_build_merit_map($pdoComp, [
    ['id' => 11, 'roll_no' => '1',  'gpa' => 5.00, 'total' => 350],
    ['id' => 12, 'roll_no' => '10', 'gpa' => 5.00, 'total' => 300],
    ['id' => 13, 'roll_no' => '2',  'gpa' => 5.00, 'total' => 300],
    ['id' => 14, 'roll_no' => '3',  'gpa' => 4.50, 'total' => 290],
], 1, 10);
mlor_check(
    ($compMap[11] ?? '') === '1'
    && ($compMap[13] ?? '') === '2'
    && ($compMap[12] ?? '') === '2'
    && ($compMap[14] ?? '') === '4',
    'M1: 4-arg default uses competition ranking (1, 2, 2, 4) when tiebreakers are disabled'
);

// 1.4 'joint' mode: equal Total with different GPAs gets joint dense rank (1, 2, 2, 3), roll 2 before roll 10
$jointStudents = [
    ['id' => 201, 'roll_no' => '5',  'gpa' => 5.00, 'total' => 340],
    ['id' => 202, 'roll_no' => '10', 'gpa' => 5.00, 'total' => 300],
    ['id' => 203, 'roll_no' => '2',  'gpa' => 4.25, 'total' => 300],
    ['id' => 204, 'roll_no' => '1',  'gpa' => 4.90, 'total' => 280],
];
$ctxJoint = rc_prepare_merit_context($pdoM1, $jointStudents, 1, 10, ['mode' => 'joint']);
$sortedJoint = $jointStudents;
usort($sortedJoint, static fn($a, $b) => rc_merit_compare_students($a, $b, $ctxJoint));
$jointMap = rc_build_merit_map($pdoM1, $jointStudents, 1, 10, ['mode' => 'joint']);
mlor_check(
    array_column($sortedJoint, 'id') === [201, 203, 202, 204]
    && ($jointMap[201] ?? '') === '1'
    && ($jointMap[203] ?? '') === '2'
    && ($jointMap[202] ?? '') === '2'
    && ($jointMap[204] ?? '') === '3',
    'M1: joint mode ignores GPA differences on equal Total, orders roll 2 before roll 10, and emits dense ranks (1, 2, 2, 3)'
);

$jointCompMap = rc_build_merit_map($pdoM1, $jointStudents, 1, 10, ['mode' => 'joint', 'rank_style' => 'competition']);
mlor_check(
    ($jointCompMap[201] ?? '') === '1'
    && ($jointCompMap[203] ?? '') === '2'
    && ($jointCompMap[202] ?? '') === '2'
    && ($jointCompMap[204] ?? '') === '4',
    'M1: joint mode honors explicit rank_style=competition override (1, 2, 2, 4)'
);

// 1.5 'unique_roll' mode: equal Total gets unique sequential ranks 1..4 by natural roll (handles duplicate & empty roll)
$uniqStudents = [
    ['id' => 301, 'roll_no' => '',   'gpa' => 4.00, 'total' => 300],
    ['id' => 302, 'roll_no' => '10', 'gpa' => 4.50, 'total' => 300],
    ['id' => 303, 'roll_no' => '2',  'gpa' => 3.50, 'total' => 300],
    ['id' => 304, 'roll_no' => '10', 'gpa' => 5.00, 'total' => 300],
];
$ctxUniq = rc_prepare_merit_context($pdoM1, $uniqStudents, 1, 10, ['mode' => 'unique_roll']);
$sortedUniq = $uniqStudents;
usort($sortedUniq, static fn($a, $b) => rc_merit_compare_students($a, $b, $ctxUniq));
$uniqMap = rc_build_merit_map($pdoM1, $uniqStudents, 1, 10, ['mode' => 'unique_roll']);
mlor_check(
    array_column($sortedUniq, 'id') === [303, 302, 304, 301]
    && ($uniqMap[303] ?? '') === '1'
    && ($uniqMap[302] ?? '') === '2'
    && ($uniqMap[304] ?? '') === '3'
    && ($uniqMap[301] ?? '') === '4',
    'M1: unique_roll mode gives unique sequential ranks (1, 2, 3, 4) by natural roll order including duplicate & empty rolls'
);

// 1.6 'subject_mark' mode: present 0.0 beats absent/unassigned -1.0; equal Total+Subject gets joint dense rank
$subjStudents = [
    ['id' => 401, 'roll_no' => '1', 'gpa' => 5.00, 'total' => 350, 'subject_marks' => [101 => ['mark' => 80.0, 'absent' => false]]],
    ['id' => 402, 'roll_no' => '9', 'gpa' => 4.00, 'total' => 300, 'subject_marks' => [101 => ['mark' => 50.0, 'absent' => false]]],
    ['id' => 403, 'roll_no' => '2', 'gpa' => 4.50, 'total' => 300, 'subject_marks' => [101 => ['mark' => 50.0, 'absent' => false]]],
    ['id' => 404, 'roll_no' => '3', 'gpa' => 4.00, 'total' => 300, 'subject_marks' => [101 => ['mark' => 0.0,  'absent' => false]]],
    ['id' => 405, 'roll_no' => '4', 'gpa' => 4.00, 'total' => 300, 'subject_marks' => [101 => ['mark' => 0.0,  'absent' => true]]],
    ['id' => 406, 'roll_no' => '5', 'gpa' => 4.00, 'total' => 300, 'subject_marks' => []],
];
$ctxSubj = rc_prepare_merit_context($pdoM1, $subjStudents, 1, 10, ['mode' => 'subject_mark', 'tie_subject_id' => 101]);
$sortedSubj = $subjStudents;
usort($sortedSubj, static fn($a, $b) => rc_merit_compare_students($a, $b, $ctxSubj));
$subjMap = rc_build_merit_map($pdoM1, $subjStudents, 1, 10, ['mode' => 'subject_mark', 'tie_subject_id' => 101]);
mlor_check(
    array_column($sortedSubj, 'id') === [401, 403, 402, 404, 405, 406]
    && ($subjMap[401] ?? '') === '1'
    && ($subjMap[403] ?? '') === '2'
    && ($subjMap[402] ?? '') === '2'
    && ($subjMap[404] ?? '') === '3'
    && ($subjMap[405] ?? '') === '4'
    && ($subjMap[406] ?? '') === '4',
    'M1: subject_mark mode breaks equal Total by subject mark, lets present 0.0 beat absent/unassigned -1.0, and dense-ranks ties'
);

// 1.7 'gpa_first' mode: higher GPA wins even with lower Total; equal (GPA, Total) gets joint dense rank
$gpaStudents = [
    ['id' => 501, 'roll_no' => '8', 'gpa' => 5.00, 'total' => 270],
    ['id' => 502, 'roll_no' => '3', 'gpa' => 4.50, 'total' => 290],
    ['id' => 503, 'roll_no' => '1', 'gpa' => 4.50, 'total' => 290],
    ['id' => 504, 'roll_no' => '2', 'gpa' => 4.50, 'total' => 285],
];
$ctxGpa = rc_prepare_merit_context($pdoM1, $gpaStudents, 1, 10, ['mode' => 'gpa_first']);
$sortedGpa = $gpaStudents;
usort($sortedGpa, static fn($a, $b) => rc_merit_compare_students($a, $b, $ctxGpa));
$gpaMap = rc_build_merit_map($pdoM1, $gpaStudents, 1, 10, ['mode' => 'gpa_first']);
mlor_check(
    array_column($sortedGpa, 'id') === [501, 503, 502, 504]
    && ($gpaMap[501] ?? '') === '1'
    && ($gpaMap[503] ?? '') === '2'
    && ($gpaMap[502] ?? '') === '2'
    && ($gpaMap[504] ?? '') === '3',
    'M1: gpa_first mode ranks higher GPA (5.00/270) above lower GPA (4.50/290) and dense-ranks equal (GPA, Total)'
);

// 1.8 'attendance' mode: 'source' === 'none' normalizes to -1.0 while 0.0% (source !== 'none') stays 0.0
$pdoAtt = new MlorInMemoryPDO();
$pdoAtt->tables['students'] = [
    ['id' => 601, 'session_id' => 1, 'class_id' => 10, 'roll_no' => '1', 'name_en' => 'Top', 'status' => 'Active', 'is_current' => 1],
    ['id' => 602, 'roll_no' => '5', 'session_id' => 1, 'class_id' => 10, 'name_en' => 'HiAtt1', 'status' => 'Active', 'is_current' => 1],
    ['id' => 603, 'roll_no' => '2', 'session_id' => 1, 'class_id' => 10, 'name_en' => 'HiAtt2', 'status' => 'Active', 'is_current' => 1],
    ['id' => 604, 'roll_no' => '3', 'session_id' => 1, 'class_id' => 10, 'name_en' => 'ZeroPct', 'status' => 'Active', 'is_current' => 1],
    ['id' => 605, 'roll_no' => '4', 'session_id' => 1, 'class_id' => 10, 'name_en' => 'NoData', 'status' => 'Active', 'is_current' => 1],
];
$pdoAtt->tables['exam_working_days'] = [
    ['id' => 1, 'session_id' => 1, 'term_id' => 7, 'class_id' => 10, 'total_working_days' => 50, 'status' => 'Active'],
];
$pdoAtt->tables['exam_term_attendance_summary'] = [
    ['id' => 1, 'session_id' => 1, 'term_id' => 7, 'class_id' => 10, 'student_id' => 601, 'working_days' => 50, 'present_days' => 45, 'absent_days' => 5],
    ['id' => 2, 'session_id' => 1, 'term_id' => 7, 'class_id' => 10, 'student_id' => 602, 'working_days' => 50, 'present_days' => 40, 'absent_days' => 10],
    ['id' => 3, 'session_id' => 1, 'term_id' => 7, 'class_id' => 10, 'student_id' => 603, 'working_days' => 50, 'present_days' => 40, 'absent_days' => 10],
    ['id' => 4, 'session_id' => 1, 'term_id' => 7, 'class_id' => 10, 'student_id' => 604, 'working_days' => 50, 'present_days' => 0,  'absent_days' => 50],
    // 605 intentionally has NO summary and NO daily rows -> source='none'
];
$attStudents = [
    ['id' => 601, 'roll_no' => '1', 'gpa' => 5.00, 'total' => 350],
    ['id' => 602, 'roll_no' => '5', 'gpa' => 4.50, 'total' => 300],
    ['id' => 603, 'roll_no' => '2', 'gpa' => 4.50, 'total' => 300],
    ['id' => 604, 'roll_no' => '3', 'gpa' => 4.50, 'total' => 300],
    ['id' => 605, 'roll_no' => '4', 'gpa' => 4.50, 'total' => 300],
];
$ctxAtt = rc_prepare_merit_context($pdoAtt, $attStudents, 1, 10, ['mode' => 'attendance', 'term_id' => 7]);
$sortedAtt = $attStudents;
usort($sortedAtt, static fn($a, $b) => rc_merit_compare_students($a, $b, $ctxAtt));
$attMap = rc_build_merit_map($pdoAtt, $attStudents, 1, 10, ['mode' => 'attendance', 'term_id' => 7]);
mlor_check(
    ($ctxAtt['attendance_map'][604] ?? -99) === 0.0
    && ($ctxAtt['attendance_map'][605] ?? -99) === -1.0
    && array_column($sortedAtt, 'id') === [601, 603, 602, 604, 605]
    && ($attMap[601] ?? '') === '1'
    && ($attMap[603] ?? '') === '2'
    && ($attMap[602] ?? '') === '2'
    && ($attMap[604] ?? '') === '3'
    && ($attMap[605] ?? '') === '4',
    'M1: attendance mode keeps 0.0% (source=summary) at 0.0, normalizes source=none to -1.0, and dense-ranks equal ties'
);


// =========================================================================
// PART 2: Milestone M3 — One-Click Publish, Term Settings, Student Dashboard,
//                        Public Academic Result, Bulk PDF Export
// =========================================================================

// 2.1 admin/result_exam_terms.php GET rendering (editable vs read-only perm_can_edit) + tree order + Type/Weight + "+ Sub"
$pdoEt = new MlorInMemoryPDO();
$pdoEt->tables['academic_sessions'] = [
    ['id' => 1, 'session_name' => '2026', 'is_current_session' => 1],
    ['id' => 2, 'session_name' => '2025', 'is_current_session' => 0],
];
$pdoEt->tables['exam_result_settings'] = [['id' => 1, 'aggregate_result_type' => 'Percentage Model 2']];
$pdoEt->tables['exam_terms'] = [
    ['id' => 10, 'session_id' => 1, 'term_name' => 'First Term', 'rank' => 1, 'is_final_term' => 0, 'is_aggregated_result' => 0, 'admit_card_with_routine' => 0, 'admit_card_with_instruction' => 0, 'exam_routine_with_instruction' => 0, 'website_result_publish' => 1, 'parent_term_id' => null, 'weight_pct' => 50, 'formative_weight_pct' => 10, 'status' => 'Active'],
    ['id' => 11, 'session_id' => 1, 'term_name' => 'Monthly 1',  'rank' => 2, 'is_final_term' => 0, 'is_aggregated_result' => 0, 'admit_card_with_routine' => 0, 'admit_card_with_instruction' => 0, 'exam_routine_with_instruction' => 0, 'website_result_publish' => 0, 'parent_term_id' => 10, 'weight_pct' => 20, 'formative_weight_pct' => null, 'status' => 'Active'],
    ['id' => 99, 'session_id' => 2, 'term_name' => 'Old Session Term', 'rank' => 1, 'is_final_term' => 1, 'is_aggregated_result' => 0, 'admit_card_with_routine' => 0, 'admit_card_with_instruction' => 0, 'exam_routine_with_instruction' => 0, 'website_result_publish' => 0, 'parent_term_id' => null, 'weight_pct' => 100, 'formative_weight_pct' => null, 'status' => 'Active'],
];
$pdoEt->tables['system_users'] = [
    ['id' => 101, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'editor_u', 'status' => 'Active', 'permissions_restricted' => 1],
    ['id' => 102, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'viewer_u', 'status' => 'Active', 'permissions_restricted' => 1],
];
$pdoEt->tables['user_menu_permissions'] = [
    ['id' => 1, 'system_user_id' => 101, 'page_key' => 'result_exam_terms', 'can_add' => 1, 'can_edit' => 1, 'can_delete' => 1],
    ['id' => 2, 'system_user_id' => 102, 'page_key' => 'result_exam_terms', 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0],
];

// Render as editable user (id 101)
$pdo = $pdoEt;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['page' => 'result_exam_terms'];
$_POST = [];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 101, 'csrf_token' => 'mlor_csrf'];
ob_start();
include __DIR__ . '/../admin/result_exam_terms.php';
$etEditHtml = (string) ob_get_clean();

mlor_check(
    str_contains($etEditHtml, '<th>Type / Weight</th>')
    && str_contains($etEditHtml, 'view=add&parent=10')
    && str_contains($etEditHtml, 'toggle_website_publish')
    && preg_match('/>\s*Published\s*<\/button>/', $etEditHtml) === 1
    && preg_match('/>\s*Hidden\s*<\/button>/', $etEditHtml) === 1
    && str_contains($etEditHtml, 'First Term')
    && str_contains($etEditHtml, 'Monthly 1')
    && strpos($etEditHtml, 'First Term') < strpos($etEditHtml, 'Monthly 1')
    && !str_contains($etEditHtml, 'Old Session Term'),
    'M3: result_exam_terms.php renders Type / Weight, rc_term_tree_order, + Sub, session scoping, and clickable publish buttons when editable'
);

// Render as read-only user (id 102) in an isolated PHP process (result_exam_terms.php declares etv())
$etViewRes = mlor_run_php_snippet(<<<'PHP'
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
$pdo->tables['exam_result_settings'] = [['id' => 1, 'aggregate_result_type' => 'Percentage Model 2']];
$pdo->tables['exam_terms'] = [
    ['id' => 10, 'session_id' => 1, 'term_name' => 'First Term', 'rank' => 1, 'is_final_term' => 0, 'is_aggregated_result' => 0, 'website_result_publish' => 1, 'parent_term_id' => null, 'weight_pct' => 50, 'formative_weight_pct' => 10, 'status' => 'Active'],
    ['id' => 11, 'session_id' => 1, 'term_name' => 'Monthly 1',  'rank' => 2, 'is_final_term' => 0, 'is_aggregated_result' => 0, 'website_result_publish' => 0, 'parent_term_id' => 10, 'weight_pct' => 20, 'formative_weight_pct' => null, 'status' => 'Active'],
];
$pdo->tables['system_users'] = [
    ['id' => 102, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'viewer_u', 'status' => 'Active', 'permissions_restricted' => 1],
];
$pdo->tables['user_menu_permissions'] = [
    ['id' => 2, 'system_user_id' => 102, 'page_key' => 'result_exam_terms', 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0],
];
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['page' => 'result_exam_terms'];
$_POST = [];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 102, 'csrf_token' => 'mlor_csrf'];
ob_start();
include __DIR__ . '/admin/result_exam_terms.php';
echo (string) ob_get_clean();
PHP
);
$etViewHtml = $etViewRes['out'];

mlor_check(
    $etViewRes['code'] === 0
    && !str_contains($etViewHtml, 'toggle_website_publish')
    && str_contains($etViewHtml, '<span class="badge bg-success">Published</span>')
    && str_contains($etViewHtml, '<span class="badge bg-secondary">Hidden</span>'),
    'M3: result_exam_terms.php renders non-clickable Publish badges when perm_can_edit is false'
);

// 2.2 POST toggle_website_publish behavioral checks (permission guard + session_id scoping)
$postRes = mlor_run_php_snippet(<<<'PHP'
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [
    ['id' => 1, 'session_name' => '2026', 'is_current_session' => 1],
    ['id' => 2, 'session_name' => '2025', 'is_current_session' => 0],
];
$pdo->tables['exam_terms'] = [
    ['id' => 10, 'session_id' => 1, 'term_name' => 'T1', 'rank' => 1, 'website_result_publish' => 0, 'status' => 'Active'],
    ['id' => 99, 'session_id' => 2, 'term_name' => 'T_OLD', 'rank' => 1, 'website_result_publish' => 0, 'status' => 'Active'],
];
$pdo->tables['system_users'] = [
    ['id' => 101, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'editor_u', 'status' => 'Active', 'permissions_restricted' => 1],
    ['id' => 102, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'viewer_u', 'status' => 'Active', 'permissions_restricted' => 1],
];
$pdo->tables['user_menu_permissions'] = [
    ['id' => 1, 'system_user_id' => 101, 'page_key' => 'result_exam_terms', 'can_add' => 1, 'can_edit' => 1, 'can_delete' => 1],
    ['id' => 2, 'system_user_id' => 102, 'page_key' => 'result_exam_terms', 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0],
];

// Verify direct edit permission works for session 1 term 10, and cross-session term 99 is NOT modified
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 101, 'csrf_token' => 'tok'];
$_POST = ['csrf_token' => 'tok', 'toggle_website_publish' => '1', 'id' => '99'];
// Run in shutdown-safe sub-call? result_exam_terms exits after header, so run inside register_shutdown_function observer!
register_shutdown_function(static function () use ($pdo): void {
    echo 'CROSS_PUB:' . $pdo->tables['exam_terms'][1]['website_result_publish'] . '|';
});
include __DIR__ . '/admin/result_exam_terms.php';
PHP
);
$postRes2 = mlor_run_php_snippet(<<<'PHP'
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
$pdo->tables['exam_terms'] = [['id' => 10, 'session_id' => 1, 'term_name' => 'T1', 'rank' => 1, 'website_result_publish' => 0, 'status' => 'Active']];
$pdo->tables['system_users'] = [['id' => 101, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'editor_u', 'status' => 'Active', 'permissions_restricted' => 1]];
$pdo->tables['user_menu_permissions'] = [['id' => 1, 'system_user_id' => 101, 'page_key' => 'result_exam_terms', 'can_add' => 1, 'can_edit' => 1, 'can_delete' => 1]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 101, 'csrf_token' => 'tok'];
$_POST = ['csrf_token' => 'tok', 'toggle_website_publish' => '1', 'id' => '10'];
register_shutdown_function(static function () use ($pdo): void {
    echo 'TOGGLED:' . $pdo->tables['exam_terms'][0]['website_result_publish'] . '|MSG:' . ($_SESSION['et_msg'] ?? '') . '|ERR:' . ($_SESSION['et_err'] ?? '');
});
include __DIR__ . '/admin/result_exam_terms.php';
PHP
);
$postResDenied = mlor_run_php_snippet(<<<'PHP'
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
$pdo->tables['exam_terms'] = [['id' => 10, 'session_id' => 1, 'term_name' => 'T1', 'rank' => 1, 'website_result_publish' => 0, 'status' => 'Active']];
$pdo->tables['system_users'] = [['id' => 102, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'viewer_u', 'status' => 'Active', 'permissions_restricted' => 1]];
$pdo->tables['user_menu_permissions'] = [['id' => 2, 'system_user_id' => 102, 'page_key' => 'result_exam_terms', 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 102, 'csrf_token' => 'tok'];
$_POST = ['csrf_token' => 'tok', 'toggle_website_publish' => '1', 'id' => '10'];
register_shutdown_function(static function () use ($pdo): void {
    echo 'DENIED_PUB:' . $pdo->tables['exam_terms'][0]['website_result_publish'] . '|ERR:' . (!empty($_SESSION['et_err']) ? '1' : '0');
});
include __DIR__ . '/admin/result_exam_terms.php';
PHP
);
mlor_check(
    str_contains($postRes['out'], 'CROSS_PUB:0')
    && str_contains($postRes2['out'], 'TOGGLED:1')
    && str_contains($postResDenied['out'], 'DENIED_PUB:0')
    && str_contains($postResDenied['out'], 'ERR:1'),
    'M3: result_exam_terms POST toggle_website_publish enforces perm_can_edit and scopes updates to current session_id'
);

// 2.3 AJAX table column parity check on admin/ajax/result_exam_terms_ajax.php
$ajaxEtSrc = (string) file_get_contents(__DIR__ . '/../admin/ajax/result_exam_terms_ajax.php');
mlor_check(
    str_contains($ajaxEtSrc, '<th>Type / Weight</th>')
    && str_contains($ajaxEtSrc, 'rc_term_tree_order(')
    && str_contains($ajaxEtSrc, 'rc_term_weight_cell_html(')
    && str_contains($ajaxEtSrc, 'view=add&parent=')
    && str_contains($ajaxEtSrc, 'perm_can_edit($pdo, \'result_exam_terms\')')
    && str_contains($ajaxEtSrc, 'toggle_website_publish')
    && str_contains($ajaxEtSrc, '<span class="badge <?php echo $wp_pub ? \'bg-success\' : \'bg-secondary\'; ?>">'),
    'M3: admin/ajax/result_exam_terms_ajax.php maintains full table column, tree order, + Sub, and perm_can_edit badge parity'
);

// 2.4 result_term_settings.php & perm_classify_request() behavior
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['csrf_token' => 'tok', 'update_publish_settings' => '1', 'save_publish_settings' => '1', 'session_id' => '2'];
$clsWithUpdate = perm_classify_request();
$_POST = ['csrf_token' => 'tok', 'save_publish_settings' => '1', 'session_id' => '2'];
$clsWithoutUpdate = perm_classify_request();
mlor_check(
    $clsWithUpdate === 'edit' && $clsWithoutUpdate === 'add',
    'M3: perm_classify_request() classifies POST with update_publish_settings as edit (not add)'
);

// Render admin/result_term_settings.php?session_id=2
$pdo = $pdoEt;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = ['page' => 'result_term_settings', 'session_id' => '2'];
$_POST = [];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'mlor_csrf'];
ob_start();
include __DIR__ . '/../admin/result_term_settings.php';
$tsHtml = (string) ob_get_clean();
mlor_check(
    str_contains($tsHtml, 'action="index.php?page=result_term_settings&session_id=2"')
    && str_contains($tsHtml, '<input type="hidden" name="update_publish_settings" value="1">')
    && str_contains($tsHtml, '<input type="hidden" name="session_id" value="2">')
    && str_contains($tsHtml, 'Old Session Term')
    && !str_contains($tsHtml, 'First Term'),
    'M3: result_term_settings.php preserves session_id in form/action and emits update_publish_settings hidden input'
);

// Verify POST save_publish_settings perm_can_edit guard & update behavior
$tsPostAllowed = mlor_run_php_snippet(<<<'PHP'
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 2, 'session_name' => '2025', 'is_current_session' => 0]];
$pdo->tables['exam_terms'] = [['id' => 99, 'session_id' => 2, 'term_name' => 'Old', 'rank' => 1, 'admit_card_with_routine' => 0, 'admit_card_with_instruction' => 0, 'exam_routine_with_instruction' => 0, 'website_result_publish' => 0, 'status' => 'Active']];
$pdo->tables['system_users'] = [['id' => 101, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'editor_u', 'status' => 'Active', 'permissions_restricted' => 1]];
$pdo->tables['user_menu_permissions'] = [['id' => 1, 'system_user_id' => 101, 'page_key' => 'result_term_settings', 'can_add' => 0, 'can_edit' => 1, 'can_delete' => 0]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 101, 'csrf_token' => 'tok'];
$_POST = [
    'csrf_token' => 'tok', 'update_publish_settings' => '1', 'save_publish_settings' => '1', 'session_id' => '2',
    'term_id' => ['99'], 'website_result_publish' => ['99' => '1'],
];
register_shutdown_function(static function () use ($pdo): void {
    echo 'PUB:' . $pdo->tables['exam_terms'][0]['website_result_publish'] . '|MSG:' . (!empty($_SESSION['ts_msg']) ? '1' : '0');
});
include __DIR__ . '/admin/result_term_settings.php';
PHP
);
$tsPostDenied = mlor_run_php_snippet(<<<'PHP'
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 2, 'session_name' => '2025', 'is_current_session' => 0]];
$pdo->tables['exam_terms'] = [['id' => 99, 'session_id' => 2, 'term_name' => 'Old', 'rank' => 1, 'admit_card_with_routine' => 0, 'admit_card_with_instruction' => 0, 'exam_routine_with_instruction' => 0, 'website_result_publish' => 0, 'status' => 'Active']];
$pdo->tables['system_users'] = [['id' => 102, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'viewer_u', 'status' => 'Active', 'permissions_restricted' => 1]];
$pdo->tables['user_menu_permissions'] = [['id' => 2, 'system_user_id' => 102, 'page_key' => 'result_term_settings', 'can_add' => 1, 'can_edit' => 0, 'can_delete' => 0]];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 102, 'csrf_token' => 'tok'];
$_POST = [
    'csrf_token' => 'tok', 'update_publish_settings' => '1', 'save_publish_settings' => '1', 'session_id' => '2',
    'term_id' => ['99'], 'website_result_publish' => ['99' => '1'],
];
register_shutdown_function(static function () use ($pdo): void {
    echo 'DENIED_PUB:' . $pdo->tables['exam_terms'][0]['website_result_publish'] . '|ERR:' . (!empty($_SESSION['ts_err']) ? '1' : '0');
});
include __DIR__ . '/admin/result_term_settings.php';
PHP
);
$ajaxTsSrc = (string) file_get_contents(__DIR__ . '/../admin/ajax/result_term_settings_ajax.php');
mlor_check(
    str_contains($tsPostAllowed['out'], 'PUB:1')
    && str_contains($tsPostAllowed['out'], 'MSG:1')
    && str_contains($tsPostDenied['out'], 'DENIED_PUB:0')
    && str_contains($tsPostDenied['out'], 'ERR:1')
    && str_contains($ajaxTsSrc, 'name="update_publish_settings" value="1"')
    && str_contains($ajaxTsSrc, 'name="session_id"')
    && str_contains($ajaxTsSrc, "perm_write_guard(\$pdo, 'result_term_settings')"),
    'M3: result_term_settings & result_term_settings_ajax enforce perm_can_edit and preserve session_id & update_publish_settings'
);

// 2.5 student/dashboard.php: website_result_publish = 1 + ef_is_eligible() + multi-term fallback
if (!function_exists('sp_e')) {
    function sp_e($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('sp_lookup_name')) {
    function sp_lookup_name(PDO $pdo, string $table, ?int $id): string { return $id ? 'Mock' : '—'; }
}

$pdoSd = new MlorInMemoryPDO();
$pdoSd->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
$pdoSd->tables['academic_classes']  = [['id' => 10, 'class_name' => 'Six', 'class_code' => '6', 'rank' => 6, 'status' => 'Active']];
$pdoSd->tables['academic_sections'] = [['id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_name' => 'A', 'status' => 'Active']];
$pdoSd->tables['academic_subjects'] = [['id' => 101, 'class_id' => 10, 'subject_name' => 'Bangla', 'subject_code' => '101', 'full_marks' => 100, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active']];
$pdoSd->tables['exam_parts'] = [['id' => 1, 'session_id' => 1, 'part_name' => 'Written', 'part_short_name' => 'Wr', 'rank' => 1, 'status' => 'Active']];
$pdoSd->tables['exam_grade_points'] = [
    ['id' => 1, 'session_id' => 1, 'grade_letter' => 'A+', 'gpa' => 5.00, 'mark_from' => 80, 'mark_to' => 100, 'remarks' => 'Excellent'],
    ['id' => 2, 'session_id' => 1, 'grade_letter' => 'A',  'gpa' => 4.00, 'mark_from' => 70, 'mark_to' => 79,  'remarks' => 'Very Good'],
    ['id' => 3, 'session_id' => 1, 'grade_letter' => 'F',  'gpa' => 0.00, 'mark_from' => 0,  'mark_to' => 32,  'remarks' => 'Fail'],
];
$pdoSd->tables['finance_account_heads'] = [
    ['id' => 50, 'ac_type' => 'Academic', 'ac_category' => 'Receipts', 'parent_id' => 0, 'ac_code' => 'EXF', 'ac_head' => 'Exam Fee', 'period_type' => 'Monthly', 'has_child' => 'No', 'is_late_fee' => 0, 'status' => 'Active'],
];
$pdoSd->tables['finance_student_monthly_fees'] = [
    // Month 6 Exam Fee = 500 (unpaid -> ineligible!)
    ['id' => 1, 'student_id' => 701, 'session_id' => 1, 'month' => 6, 'ac_head_id' => 50, 'amount' => 500],
];
$pdoSd->tables['exam_terms'] = [
    // Rank 3: highest rank, has marks, but NOT published
    ['id' => 30, 'session_id' => 1, 'term_name' => 'Unpublished Final', 'rank' => 3, 'website_result_publish' => 0, 'fee_month' => null, 'exam_fee_head_id' => null, 'status' => 'Active'],
    // Rank 2: published, has marks, but requires unpaid month-6 Exam Fee -> ineligible
    ['id' => 20, 'session_id' => 1, 'term_name' => 'Fee Blocked Term', 'rank' => 2, 'website_result_publish' => 1, 'fee_month' => 6, 'exam_fee_head_id' => 50, 'status' => 'Active'],
    // Rank 1: published, has marks, no fee gate -> eligible fallback!
    ['id' => 10, 'session_id' => 1, 'term_name' => 'Eligible Published Term', 'rank' => 1, 'website_result_publish' => 1, 'fee_month' => null, 'exam_fee_head_id' => null, 'status' => 'Active'],
];
$pdoSd->tables['exam_assign_subjects'] = [
    ['id' => 1, 'session_id' => 1, 'class_id' => 10, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 100, 'pass_mark_subject' => 33, 'full_mark_exam' => 100, 'pass_mark_exam' => 33, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ['id' => 2, 'session_id' => 1, 'class_id' => 10, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 100, 'pass_mark_subject' => 33, 'full_mark_exam' => 100, 'pass_mark_exam' => 33, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ['id' => 3, 'session_id' => 1, 'class_id' => 10, 'term_id' => 30, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 100, 'pass_mark_subject' => 33, 'full_mark_exam' => 100, 'pass_mark_exam' => 33, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
];
$pdoSd->tables['students'] = [
    ['id' => 701, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'S-701', 'roll_no' => '1', 'name_en' => 'Tariq', 'status' => 'Active', 'is_current' => 1],
];
$pdoSd->tables['exam_marks'] = [
    ['id' => 1, 'session_id' => 1, 'term_id' => 30, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 701, 'marks_obtained' => 95],
    ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 701, 'marks_obtained' => 75],
    ['id' => 3, 'session_id' => 1, 'term_id' => 10, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 701, 'marks_obtained' => 88],
];

$pdo = $pdoSd;
$student = $pdoSd->tables['students'][0];
$GLOBALS['tenant'] = ['school_policy_json' => json_encode(['modules' => ['result' => true, 'finance' => false, 'attendance' => false, 'elearning' => false, 'inventory' => false, 'website' => false, 'academic' => false]])];
$_SESSION = ['student_logged' => true, 'student_pk' => 701];
ob_start();
include __DIR__ . '/../student/dashboard.php';
$sdHtml = (string) ob_get_clean();

mlor_check(
    !str_contains($sdHtml, 'Unpublished Final')
    && !str_contains($sdHtml, 'Fee Blocked Term')
    && str_contains($sdHtml, 'Result - Eligible Published Term')
    && str_contains($sdHtml, '5.00')
    && str_contains($sdHtml, '88%'),
    'M3: student/dashboard.php skips unpublished and fee-blocked terms and falls back to latest eligible published term'
);

// When only unpublished/fee-blocked terms exist, dashboard shows unpublished state (isolated process since dashboard.php declares sp_event_color)
$sdNoneRes = mlor_run_php_snippet(<<<'PHP'
function sp_e($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
function sp_lookup_name(PDO $pdo, string $table, ?int $id): string { return $id ? 'Mock' : '—'; }
$pdo = new MlorInMemoryPDO();
$pdo->tables['academic_sessions'] = [['id' => 1, 'session_name' => '2026', 'is_current_session' => 1]];
$pdo->tables['academic_classes']  = [['id' => 10, 'class_name' => 'Six', 'class_code' => '6', 'rank' => 6, 'status' => 'Active']];
$pdo->tables['academic_sections'] = [['id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_name' => 'A', 'status' => 'Active']];
$pdo->tables['academic_subjects'] = [['id' => 101, 'class_id' => 10, 'subject_name' => 'Bangla', 'subject_code' => '101', 'full_marks' => 100, 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active']];
$pdo->tables['exam_parts'] = [['id' => 1, 'session_id' => 1, 'part_name' => 'Written', 'part_short_name' => 'Wr', 'rank' => 1, 'status' => 'Active']];
$pdo->tables['finance_account_heads'] = [['id' => 50, 'ac_type' => 'Academic', 'ac_category' => 'Receipts', 'parent_id' => 0, 'ac_code' => 'EXF', 'ac_head' => 'Exam Fee', 'period_type' => 'Monthly', 'has_child' => 'No', 'is_late_fee' => 0, 'status' => 'Active']];
$pdo->tables['finance_student_monthly_fees'] = [['id' => 1, 'student_id' => 701, 'session_id' => 1, 'month' => 6, 'ac_head_id' => 50, 'amount' => 500]];
$pdo->tables['exam_terms'] = [
    ['id' => 30, 'session_id' => 1, 'term_name' => 'Unpublished Final', 'rank' => 3, 'website_result_publish' => 0, 'fee_month' => null, 'exam_fee_head_id' => null, 'status' => 'Active'],
    ['id' => 20, 'session_id' => 1, 'term_name' => 'Fee Blocked Term', 'rank' => 2, 'website_result_publish' => 1, 'fee_month' => 6, 'exam_fee_head_id' => 50, 'status' => 'Active'],
];
$pdo->tables['students'] = [['id' => 701, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 0, 'student_id' => 'S-701', 'roll_no' => '1', 'name_en' => 'Tariq', 'status' => 'Active', 'is_current' => 1]];
$pdo->tables['exam_marks'] = [
    ['id' => 1, 'session_id' => 1, 'term_id' => 30, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 701, 'marks_obtained' => 95],
    ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 701, 'marks_obtained' => 75],
];
$student = $pdo->tables['students'][0];
$GLOBALS['tenant'] = ['school_policy_json' => json_encode(['modules' => ['result' => true, 'finance' => false, 'attendance' => false, 'elearning' => false, 'inventory' => false, 'website' => false, 'academic' => false]])];
$_SESSION = ['student_logged' => true, 'student_pk' => 701];
ob_start();
include __DIR__ . '/student/dashboard.php';
echo (string) ob_get_clean();
PHP
);
$sdNoneHtml = $sdNoneRes['out'];
mlor_check(
    $sdNoneRes['code'] === 0
    && str_contains($sdNoneHtml, 'এখনো কোনো Result প্রকাশিত হয়নি।')
    && !str_contains($sdNoneHtml, 'Fee Blocked Term'),
    'M3: student/dashboard.php hides result card metrics when no eligible published term exists'
);

// 2.6 academic_result.php: rc_filter_visible_result_columns() filters unassigned component columns
$pdoAr = new MlorInMemoryPDO();
$pdoAr->tables['academic_subjects'] = [
    ['id' => 101, 'class_id' => 10, 'subject_name' => 'Bangla', 'subject_code' => '101', 'subject_type' => 'Compulsory', 'optional_count' => 2, 'group_id' => 0, 'result_block' => 'main', 'sort_order' => 1, 'status' => 'Active'],
];
$pdoAr->tables['exam_parts'] = [
    1 => ['id' => 1, 'part_name' => 'Written', 'part_short_name' => 'Wr'],
    2 => ['id' => 2, 'part_name' => 'Oral',    'part_short_name' => 'Or'],
];
$pdoAr->tables['exam_assign_subjects'] = [
    ['id' => 1, 'session_id' => 1, 'class_id' => 10, 'term_id' => 5, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 100, 'full_mark_exam' => 100, 'status' => 'Active'],
];
$arDefs = rc_get_subject_defs($pdoAr, 10, 5, 0);
$arFilteredNoOral = rc_filter_visible_result_columns($pdoAr, 10, 5, $arDefs, ['written', 'oral', 'part_2', 'total'], $pdoAr->tables['exam_parts']);
$pdoAr->tables['exam_assign_subjects'][] = ['id' => 2, 'session_id' => 1, 'class_id' => 10, 'term_id' => 5, 'part_id' => 2, 'subject_id' => 101, 'full_mark_subject' => 100, 'full_mark_exam' => 10, 'status' => 'Active'];
$arDefsWithOral = rc_get_subject_defs($pdoAr, 10, 5, 0);
$arFilteredWithOral = rc_filter_visible_result_columns($pdoAr, 10, 5, $arDefsWithOral, ['written', 'oral', 'part_2', 'total'], $pdoAr->tables['exam_parts']);
$arSrc = (string) file_get_contents(__DIR__ . '/../academic_result.php');
mlor_check(
    $arFilteredNoOral === ['written', 'total']
    && $arFilteredWithOral === ['written', 'oral', 'part_2', 'total']
    && str_contains($arSrc, 'rc_filter_visible_result_columns($pdo, $f_class, $f_term, $ar_defs_orig, $ar_custom_cols)'),
    'M3: academic_result.php filters unassigned Oral/part columns via rc_filter_visible_result_columns()'
);

// 2.7 admin/result_bulk_pdf_export.php safety & contract checks
$bpeSrc = (string) file_get_contents(__DIR__ . '/../admin/result_bulk_pdf_export.php');
$unsafeRoll = '12/../sub\\dir:05';
$safeRoll = (string) preg_replace('/[^A-Za-z0-9\-_]/', '', $unsafeRoll);
$pdo = $pdoSd;
$_GET = [];
$_SESSION = [];
ob_start();
include __DIR__ . '/../admin/result_bulk_pdf_export.php';
$bpeHtml = (string) ob_get_clean();
mlor_check(
    str_contains($bpeSrc, 'CREATE TABLE IF NOT EXISTS exam_attendance_subject')
    && str_contains($bpeSrc, "\$safe_roll = preg_replace('/[^A-Za-z0-9\\-_]/', '',")
    && $safeRoll === '12subdir05'
    && !str_contains($safeRoll, '/')
    && !str_contains($safeRoll, '\\')
    && str_contains($bpeSrc, "\$zip->open(\$zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true")
    && str_contains($bpeSrc, '$bpe_redir_url = \'index.php?page=result_bulk_pdf_export&session_id=\' . (int) $f_session_id')
    && str_contains($bpeSrc, '&class_id=\' . (int) $f_class_id')
    && str_contains($bpeSrc, '&term_id=\' . (int) $f_term_id')
    && str_contains($bpeSrc, '&part_id=\' . (int) $f_part_id')
    && str_contains($bpeSrc, "header('Location: ' . \$bpe_redir_url)")
    && str_contains($bpeHtml, 'Bulk Result PDF Export'),
    'M3: result_bulk_pdf_export.php includes exam_attendance_subject DDL, strips / and \\ from $safe_roll, checks $zip->open(), and preserves query params on error redirects'
);

// =========================================================================
// PART 3: Milestone M2 — Students Merit List (admin/result_students_merit_list.php)
// =========================================================================

// 3.1 Classic Sheet & Modern Emerald DOM column layout, default merit_mode=joint, zero Exam Controller
$m2ClassicRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$m2ClassicHtml = $m2ClassicRes['out'];
$cParsed = mlor_extract_table_structure($m2ClassicHtml, 'table-bordered');
$cHdrs = $cParsed['headers'];
$cRows = $cParsed['rows'];
$cRolls = array_map(static fn($r) => $r[0] ?? '', $cRows);
$cMerits = array_map(static fn($r) => $r[1] ?? '', $cRows);
mlor_check(
    $m2ClassicRes['code'] === 0
    && ($cHdrs[0]['text'] ?? '') === 'Roll'
    && ($cHdrs[1]['text'] ?? '') === 'Merit'
    && ($cHdrs[2]['text'] ?? '') === 'Total'
    && ($cHdrs[3]['text'] ?? '') === 'GP'
    && ($cHdrs[4]['text'] ?? '') === 'Grade Letter'
    && ($cHdrs[5]['text'] ?? '') === 'Subjects'
    && ($cHdrs[6]['text'] ?? '') === 'Student Name'
    && str_contains($cHdrs[7]['class'] ?? '', 'no-print')
    && $cRolls === ['5', '2', '10', '1', '3']
    && $cMerits === ['1', '2', '2', '3', '-']
    && !str_contains($m2ClassicHtml, 'Exam Controller'),
    'M2: Classic Sheet renders Roll/Merit/Total/GP/Grade Letter/Subjects/Student Name/.no-print, default joint dense ranks (1,2,2,3,-), Roll 2 before 10, fail last, zero Exam Controller'
);

// Modern Emerald render + show_powered_by toggle + landscape + .table-responsive + @page no !important
$m2EmeraldRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo(['exam_result_settings' => [[
    'id' => 1, 'enable_merit_tiebreaker' => 1, 'calculate_merit_position_by_marks' => 0,
    'show_powered_by' => 0, 'left_signature' => 'Class Teacher', 'right_signature' => 'Head Master',
]]]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'show_merit' => '1', 'search_result' => '1', 'print_tpl' => 'modern_emerald',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$m2EmeraldHtml = $m2EmeraldRes['out'];
$eParsed = mlor_extract_table_structure($m2EmeraldHtml, 'mpk-table');
$eHdrs = $eParsed['headers'];
$eRows = $eParsed['rows'];
$eRolls = array_map(static fn($r) => $r[0] ?? '', $eRows);
$eMerits = array_map(static fn($r) => $r[1] ?? '', $eRows);
$mrlFileSrc = (string) file_get_contents(__DIR__ . '/../admin/result_students_merit_list.php');
preg_match_all('/@page\s*\{[^}]*\}/i', $mrlFileSrc, $atPageMatches);
$atPageHasImportant = false;
foreach ($atPageMatches[0] as $ap) {
    if (stripos($ap, '!important') !== false) { $atPageHasImportant = true; }
}
mlor_check(
    $m2EmeraldRes['code'] === 0
    && ($eHdrs[0]['text'] ?? '') === 'Roll'
    && ($eHdrs[1]['text'] ?? '') === 'Merit'
    && ($eHdrs[2]['text'] ?? '') === 'Total'
    && ($eHdrs[3]['text'] ?? '') === 'GP'
    && ($eHdrs[4]['text'] ?? '') === 'Grade Letter'
    && ($eHdrs[5]['text'] ?? '') === 'Bangla'
    && ($eHdrs[6]['text'] ?? '') === 'Math'
    && ($eHdrs[7]['text'] ?? '') === 'Student Name'
    && str_contains(end($eHdrs)['class'] ?? '', 'no-print')
    && $eRolls === ['5', '2', '10', '1', '3']
    && $eMerits === ['1', '2', '2', '3', '-']
    && str_contains($m2EmeraldHtml, 'A4 landscape')
    && str_contains($m2EmeraldHtml, 'table-responsive')
    && !str_contains($m2EmeraldHtml, 'Exam Controller')
    && !str_contains($m2EmeraldHtml, 'erp-pow-wrap')
    && !empty($atPageMatches[0])
    && !$atPageHasImportant,
    'M2: Modern Emerald renders exact column order, landscape + .table-responsive, honors show_powered_by=0, zero Exam Controller, and @page has no !important'
);

mlor_check(
    str_contains($m2ClassicHtml, '(document.body || document.head).appendChild(s);')
    && str_contains($m2EmeraldHtml, '(document.body || document.head).appendChild(s);')
    && !str_contains($mrlFileSrc, 'document.head.appendChild(s)')
    && !str_contains($mrlFileSrc, '_origEaPrintMrl'),
    'M2: eaPrint appends #eaPageStyle to document.body (not document.head.appendChild(s)) and removes unused _origEaPrintMrl'
);

// 3.2 Filter UI, onchange="filterMrlDependents()" on #mrlGroupSelect, and #mrlSmsForm action preservation
mlor_check(
    str_contains($m2ClassicHtml, 'id="mrlMeritMode"')
    && str_contains($m2ClassicHtml, 'id="mrlTieSubject"')
    && preg_match('/<select[^>]*id="mrlGroupSelect"[^>]*onchange="filterMrlDependents\(\)"/', $m2ClassicHtml) === 1
    && preg_match('/<form[^>]*action="index\.php\?[^"]*page=result_students_merit_list[^"]*search_result=1"[^>]*id="mrlSmsForm"/', $m2ClassicHtml) === 1,
    'M2: Filter UI exposes #mrlMeritMode, #mrlTieSubject, #mrlGroupSelect onchange=filterMrlDependents(), and #mrlSmsForm preserves GET params'
);

// 3.3 merit_mode=unique_roll
$m2UniqRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'unique_roll', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$uParsed = mlor_extract_table_structure($m2UniqRes['out'], 'table-bordered');
$uRolls = array_map(static fn($r) => $r[0] ?? '', $uParsed['rows']);
$uMerits = array_map(static fn($r) => $r[1] ?? '', $uParsed['rows']);
mlor_check(
    $m2UniqRes['code'] === 0 && $uRolls === ['5', '2', '10', '1', '3'] && $uMerits === ['1', '2', '3', '4', '-'],
    'M2: merit_mode=unique_roll assigns unique sequential ranks (1, 2, 3, 4, -) by Roll'
);

// 3.4 merit_mode=subject_mark&tie_subject_id=102 (present 0.0 beats absent) + tie_subject_id=0 warning
$m2SubjWarnRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'subject_mark', 'tie_subject_id' => '0', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$m2SubjRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo([
    'exam_assign_subjects' => [
        ['id' => 1, 'session_id' => 1, 'class_id' => 10, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'full_mark_subject' => 200, 'pass_mark_subject' => 0, 'full_mark_exam' => 200, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
        ['id' => 2, 'session_id' => 1, 'class_id' => 10, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'full_mark_subject' => 200, 'pass_mark_subject' => 0, 'full_mark_exam' => 200, 'pass_mark_exam' => 0, 'pass_individual' => 0, 'fail_on_absent' => 0, 'status' => 'Active'],
    ],
    'students' => [
        ['id' => 811, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-811', 'roll_no' => '1', 'name_en' => 'AbsTie',  'status' => 'Active', 'is_current' => 1],
        ['id' => 812, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-812', 'roll_no' => '2', 'name_en' => 'ZeroTie', 'status' => 'Active', 'is_current' => 1],
        ['id' => 813, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-813', 'roll_no' => '3', 'name_en' => 'HiSubj',  'status' => 'Active', 'is_current' => 1],
    ],
    'exam_marks' => [
        ['id' => 1, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 811, 'marks_obtained' => 160],
        ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 812, 'marks_obtained' => 160],
        ['id' => 3, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 812, 'marks_obtained' => 0],
        ['id' => 4, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 101, 'class_id' => 10, 'student_id' => 813, 'marks_obtained' => 110],
        ['id' => 5, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 813, 'marks_obtained' => 50],
    ],
    'exam_attendance_subject' => [
        ['id' => 1, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 811, 'status' => 'Absent'],
        ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 102, 'class_id' => 10, 'student_id' => 812, 'status' => 'Present'],
    ],
]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'subject_mark', 'tie_subject_id' => '102', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$sParsed = mlor_extract_table_structure($m2SubjRes['out'], 'table-bordered');
$sRolls = array_map(static fn($r) => $r[0] ?? '', $sParsed['rows']);
$sMerits = array_map(static fn($r) => $r[1] ?? '', $sParsed['rows']);
mlor_check(
    str_contains($m2SubjWarnRes['out'], 'কোনো Tie-Break Subject নির্বাচন করা হয়নি')
    && $m2SubjRes['code'] === 0
    && $sRolls === ['3', '2', '1']
    && $sMerits === ['1', '2', '3']
    && preg_match('/<form[^>]*action="index\.php\?[^"]*merit_mode=subject_mark[^"]*tie_subject_id=102[^"]*"[^>]*id="mrlSmsForm"/', $m2SubjRes['out']) === 1,
    'M2: merit_mode=subject_mark breaks equal Total by Math mark (50 > present 0.0 > Absent), warns when tie_subject_id=0, and preserves params in #mrlSmsForm'
);

// 3.5 merit_mode=gpa_first, attendance, master_settings
$m2GpaRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'gpa_first', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$gParsed = mlor_extract_table_structure($m2GpaRes['out'], 'table-bordered');
$gRolls = array_map(static fn($r) => $r[0] ?? '', $gParsed['rows']);
$gMerits = array_map(static fn($r) => $r[1] ?? '', $gParsed['rows']);

$m2AttRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo([
    'exam_working_days' => [['id' => 1, 'session_id' => 1, 'term_id' => 20, 'class_id' => 10, 'total_working_days' => 50, 'status' => 'Active']],
    'exam_term_attendance_summary' => [
        ['id' => 1, 'session_id' => 1, 'term_id' => 20, 'class_id' => 10, 'student_id' => 802, 'working_days' => 50, 'present_days' => 45, 'absent_days' => 5],
        ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'class_id' => 10, 'student_id' => 803, 'working_days' => 50, 'present_days' => 35, 'absent_days' => 15],
    ],
]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'attendance', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$aParsed = mlor_extract_table_structure($m2AttRes['out'], 'table-bordered');
$aRolls = array_map(static fn($r) => $r[0] ?? '', $aParsed['rows']);
$aMerits = array_map(static fn($r) => $r[1] ?? '', $aParsed['rows']);

$m2MasterRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo([
    'result_merit_tiebreakers' => [
        ['id' => 1, 'session_id' => 1, 'class_id' => 10, 'criterion_type' => 'subject', 'subject_id' => 102, 'priority_order' => 1, 'status' => 'Active'],
    ],
]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'master_settings', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$mParsed = mlor_extract_table_structure($m2MasterRes['out'], 'table-bordered');
$mRolls = array_map(static fn($r) => $r[0] ?? '', $mParsed['rows']);
$mMerits = array_map(static fn($r) => $r[1] ?? '', $mParsed['rows']);

mlor_check(
    $gRolls === ['5', '10', '2', '1', '3'] && $gMerits === ['1', '2', '3', '4', '-']
    && $aRolls === ['5', '10', '2', '1', '3'] && $aMerits === ['1', '2', '3', '4', '-']
    && $mRolls === ['5', '10', '2', '1', '3'] && $mMerits === ['1', '2', '3', '4', '-'],
    'M2: merit_mode=gpa_first, attendance, and master_settings sort and rank Roll 10 ahead of Roll 2 accurately'
);

// 3.6 Show Merit unchecked (show_merit omitted) still sorts passed students in merit/tie-break order
$m2NoShowMeritRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'merit_mode' => 'joint', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$nsParsed = mlor_extract_table_structure($m2NoShowMeritRes['out'], 'table-bordered');
$nsRolls = array_map(static fn($r) => $r[0] ?? '', $nsParsed['rows']);
$nsMerits = array_map(static fn($r) => $r[1] ?? '', $nsParsed['rows']);
mlor_check(
    $nsRolls === ['5', '2', '10', '1', '3'] && $nsMerits === ['-', '-', '-', '-', '-'],
    'M2: show_merit unchecked hides merit numbers (-) while preserving merit/tie-break row order (5, 2, 10, 1, 3)'
);

// 3.7 arabic_only mode passes roll_no and $merit_options properly
$m2ArabicRes = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo([
    'exam_marks' => [
        ['id' => 1, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'class_id' => 10, 'student_id' => 801, 'marks_obtained' => 92],
        ['id' => 2, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'class_id' => 10, 'student_id' => 802, 'marks_obtained' => 80],
        ['id' => 3, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'class_id' => 10, 'student_id' => 803, 'marks_obtained' => 80],
        ['id' => 4, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'class_id' => 10, 'student_id' => 804, 'marks_obtained' => 70],
        ['id' => 5, 'session_id' => 1, 'term_id' => 20, 'part_id' => 1, 'subject_id' => 103, 'class_id' => 10, 'student_id' => 805, 'marks_obtained' => 20],
    ],
]);
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = [
    'page' => 'result_students_merit_list',
    'session_id' => '1', 'class_id' => '10', 'shift_id' => '1', 'section_id' => '1',
    'term_id' => '20', 'arabic_mode' => 'arabic_only', 'merit_mode' => 'unique_roll', 'show_merit' => '1', 'search_result' => '1',
];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'm2_csrf'];
ob_start();
include __DIR__ . '/admin/result_students_merit_list.php';
echo (string) ob_get_clean();
PHP
);
$arParsed = mlor_extract_table_structure($m2ArabicRes['out'], 'table-bordered');
$arRolls = array_map(static fn($r) => $r[0] ?? '', $arParsed['rows']);
$arMerits = array_map(static fn($r) => $r[1] ?? '', $arParsed['rows']);
mlor_check(
    $m2ArabicRes['code'] === 0
    && str_contains($m2ArabicRes['out'], 'Arabic Merit List')
    && str_contains($m2ArabicRes['out'], '<th>Arabic Dept</th>')
    && $arRolls === ['5', '2', '10', '1', '3']
    && $arMerits === ['1', '2', '3', '4', '-'],
    'M2: arabic_only mode passes roll_no and $merit_options (unique_roll) accurately and renders Arabic columns'
);

// 3.8 send_result_sms POST handler: perm_can_edit, sms_template_enabled, active+branch scoping, redirect GET params
$smsPermDenied = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$pdo->tables['system_users'] = [['id' => 102, 'branch_id' => 1, 'user_type' => 'Admin', 'username' => 'viewer', 'status' => 'Active', 'permissions_restricted' => 1]];
$pdo->tables['user_menu_permissions'] = [['id' => 1, 'system_user_id' => 102, 'page_key' => 'result_students_merit_list', 'can_add' => 0, 'can_edit' => 0, 'can_delete' => 0]];
$pdo->tables['sms_templates'] = [['event_key' => 'result', 'content' => '', 'is_enabled' => 1]];
define('DEMO_MODE', true);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = ['page' => 'result_students_merit_list', 'merit_mode' => 'joint', 'search_result' => '1'];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 0, 'system_user_id' => 102, 'csrf_token' => 'tok'];
$_POST = ['csrf_token' => 'tok', 'send_result_sms' => '1', 'student_ids' => ['801']];
register_shutdown_function(static function () use ($pdo): void {
    echo 'LOGS:' . count($pdo->tables['sms_logs']) . '|ERR:' . ($_SESSION['ml_err'] ?? '');
});
include __DIR__ . '/admin/result_students_merit_list.php';
PHP
);

$smsTplDisabled = mlor_run_php_snippet(<<<'PHP'
$pdo = mlor_seed_m2_pdo();
$pdo->tables['sms_templates'] = [['event_key' => 'result', 'content' => '', 'is_enabled' => 0]];
define('DEMO_MODE', true);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = ['page' => 'result_students_merit_list', 'merit_mode' => 'joint', 'search_result' => '1'];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'csrf_token' => 'tok'];
$_POST = ['csrf_token' => 'tok', 'send_result_sms' => '1', 'student_ids' => ['801']];
register_shutdown_function(static function () use ($pdo): void {
    echo 'LOGS:' . count($pdo->tables['sms_logs']) . '|ERR:' . ($_SESSION['ml_err'] ?? '');
});
include __DIR__ . '/admin/result_students_merit_list.php';
PHP
);

$smsScopedSent = mlor_run_php_snippet(<<<'PHP'
require_once __DIR__ . '/config/runtime.php';
putenv('ERP_INTEGRATIONS_ENABLED=0');
$_ENV['ERP_INTEGRATIONS_ENABLED'] = '0';
$pdo = mlor_seed_m2_pdo();
$pdo->tables['sms_templates'] = [['event_key' => 'result', 'content' => '', 'is_enabled' => 1]];
// Add an Inactive student (806) and another-branch student (807, branch_id=2)
$pdo->tables['students'][] = ['id' => 806, 'session_id' => 1, 'branch_id' => 1, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-806', 'roll_no' => '6', 'name_en' => 'InactiveStu', 'guardian_phone' => '01700000806', 'status' => 'Inactive', 'is_current' => 1];
$pdo->tables['students'][] = ['id' => 807, 'session_id' => 1, 'branch_id' => 2, 'class_id' => 10, 'shift_id' => 1, 'section_id' => 1, 'group_id' => 1, 'student_id' => 'S-807', 'roll_no' => '7', 'name_en' => 'OtherBranch', 'guardian_phone' => '01700000807', 'status' => 'Active', 'is_current' => 1];
$_SERVER['REQUEST_METHOD'] = 'POST';
$_GET = ['page' => 'result_students_merit_list', 'merit_mode' => 'subject_mark', 'tie_subject_id' => '102', 'search_result' => '1'];
$_SESSION = ['admin_logged' => true, 'is_super_admin' => 1, 'active_branch_id' => 1, 'csrf_token' => 'tok'];
$_POST = [
    'csrf_token' => 'tok', 'send_result_sms' => '1',
    'student_ids' => ['801', '806', '807'],
    'result_map' => json_encode(['801' => ['total' => 340, 'gp' => '5.00', 'gl' => 'A+', 'merit' => '1']]),
];
register_shutdown_function(static function () use ($pdo): void {
    $ids = array_column($pdo->tables['sms_logs'], 'student_id');
    echo 'IDS:' . implode(',', $ids) . '|MSG:' . (!empty($_SESSION['ml_msg']) ? '1' : '0');
});
include __DIR__ . '/admin/result_students_merit_list.php';
PHP
);

mlor_check(
    str_contains($smsPermDenied['out'], 'LOGS:0')
    && str_contains($smsPermDenied['out'], 'অনুমতি নেই')
    && str_contains($smsTplDisabled['out'], 'LOGS:0')
    && str_contains($smsTplDisabled['out'], 'Exam Result SMS বন্ধ আছে')
    && str_contains($smsScopedSent['out'], 'IDS:801|MSG:1')
    && str_contains($mrlFileSrc, "\$redir_qs = \$_GET;\n    unset(\$redir_qs['page']);\n    header('Location: index.php?page=result_students_merit_list' . (\$redir_qs ? '&' . http_build_query(\$redir_qs) : ''));"),
    'M2: send_result_sms enforces perm_can_edit, sms_template_enabled, active+branch scoping, and preserves GET params on redirect'
);

echo "\nSummary: {$passed} passed, " . count($failures) . " failed.\n";
if ($failures) {
    fwrite(STDERR, "FAILED (" . count($failures) . "):\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}
echo "ALL_MERIT_LIST_AND_ONECLICK_RESULT_SPEC_TESTS_PASSED\n";
