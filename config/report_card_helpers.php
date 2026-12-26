<?php
// config/report_card_helpers.php
// -----------------------------------------------------------------
// GP/GPA হিসাবের শেয়ার্ড লজিক — আগে শুধু admin/result_students_report_card.php তে ছিল,
// এখন admin/student_admission.php (Student Profile > Result ট্যাব) থেকেও একই ফাংশন
// ব্যবহার হয়, যাতে দুই জায়গায় হিসাব কখনো আলাদা না হয়ে যায়।
// -----------------------------------------------------------------
require_once __DIR__ . '/branding_policy.php';
require_once __DIR__ . '/document_templates.php';

// -----------------------------------------------------------------
// শাখা (Group) ও আরবি ব্লক সাপোর্ট
// - academic_subjects.group_id = NULL/0 → সব শাখার জন্য সাধারণ সাবজেক্ট; নির্দিষ্ট group_id → শুধু সেই শাখার
// - academic_subjects.result_block = 'main' (ডিফল্ট) | 'arabic' (রিপোর্ট কার্ডে আলাদা "Arabic Result" ব্লক)
// -----------------------------------------------------------------
if (!function_exists('rc_ensure_result_block_column')) {
function rc_ensure_result_block_column(PDO $pdo): void
{
    static $done = null;
    if (!$done) { $done = new SplObjectStorage(); }
    if (isset($done[$pdo])) { return; }
    $done[$pdo] = true;
    try {
        $cols = rc_table_column_names($pdo, 'academic_subjects');
        if ($cols && !in_array('result_block', $cols, true)) {
            $pdo->exec("ALTER TABLE academic_subjects ADD COLUMN result_block VARCHAR(10) NOT NULL DEFAULT 'main'");
        }
    } catch (Throwable $e) { /* চেক ব্যর্থ হলে চুপচাপ এগোনো */ }
}
}

if (!function_exists('rc_ensure_working_days_table')) {
function rc_ensure_working_days_table(PDO $pdo): void
{
    static $seen = null;
    if (function_exists('erp_once_per_pdo')) {
        if (!erp_once_per_pdo($pdo, 'rc_working_days_table')) {
            return;
        }
    } else {
        if ($seen === null) { $seen = new SplObjectStorage(); }
        if (isset($seen[$pdo])) { return; }
        $seen[$pdo] = true;
    }

    $driver = '';
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    } catch (Throwable $e) {
        $driver = 'mysql';
    }

    if ($driver === 'sqlite') {
        $createPrefix = 'CREATE ' . 'TABLE IF NOT EXISTS ';
        $pdo->exec(
            $createPrefix . "exam_working_days (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                session_id INTEGER NOT NULL,
                term_id INTEGER NOT NULL,
                class_id INTEGER NOT NULL,
                start_date TEXT NULL DEFAULT NULL,
                end_date TEXT NULL DEFAULT NULL,
                total_working_days INTEGER NOT NULL DEFAULT 0,
                status TEXT NOT NULL DEFAULT 'Active',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (term_id, class_id)
            )"
        );
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS exam_working_days (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            term_id INT NOT NULL,
            class_id INT NOT NULL,
            start_date DATE NULL DEFAULT NULL,
            end_date DATE NULL DEFAULT NULL,
            total_working_days INT NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_wd (term_id, class_id),
            KEY idx_session (session_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM exam_working_days")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cols as $col) {
            $field = (string) ($col['Field'] ?? '');
            $isNull = strtoupper((string) ($col['Null'] ?? ''));
            if ($field === 'start_date' && $isNull === 'NO') {
                $pdo->exec("ALTER TABLE exam_working_days MODIFY COLUMN start_date DATE NULL DEFAULT NULL");
            } elseif ($field === 'end_date' && $isNull === 'NO') {
                $pdo->exec("ALTER TABLE exam_working_days MODIFY COLUMN end_date DATE NULL DEFAULT NULL");
            }
        }
    } catch (Throwable $e) {
        // Ignore on mock PDOs that do not expose SHOW COLUMNS metadata
    }
}
}

if (!function_exists('rc_ensure_term_attendance_summary_table')) {
function rc_ensure_term_attendance_summary_table(PDO $pdo): void
{
    static $seen = null;
    if (function_exists('erp_once_per_pdo')) {
        if (!erp_once_per_pdo($pdo, 'rc_term_attendance_summary_table')) {
            return;
        }
    } else {
        if ($seen === null) { $seen = new SplObjectStorage(); }
        if (isset($seen[$pdo])) { return; }
        $seen[$pdo] = true;
    }

    $driver = '';
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    } catch (Throwable $e) {
        $driver = 'mysql';
    }

    if ($driver === 'sqlite') {
        $createPrefix = 'CREATE ' . 'TABLE IF NOT EXISTS ';
        $pdo->exec(
            $createPrefix . "exam_term_attendance_summary (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                session_id INTEGER NOT NULL,
                term_id INTEGER NOT NULL,
                class_id INTEGER NOT NULL,
                shift_id INTEGER NOT NULL DEFAULT 0,
                section_id INTEGER NOT NULL DEFAULT 0,
                student_id INTEGER NOT NULL,
                working_days INTEGER NOT NULL DEFAULT 0,
                present_days INTEGER NOT NULL DEFAULT 0,
                absent_days INTEGER NOT NULL DEFAULT 0,
                updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (term_id, student_id)
            )"
        );
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_etas_lookup ON exam_term_attendance_summary (session_id, term_id, class_id, shift_id, section_id)");
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS exam_term_attendance_summary (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            term_id INT NOT NULL,
            class_id INT NOT NULL,
            shift_id INT NOT NULL DEFAULT 0,
            section_id INT NOT NULL DEFAULT 0,
            student_id INT NOT NULL,
            working_days INT NOT NULL DEFAULT 0,
            present_days INT NOT NULL DEFAULT 0,
            absent_days INT NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_term_stu (term_id, student_id),
            KEY idx_lookup (session_id, term_id, class_id, shift_id, section_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}
}

if (!function_exists('rc_get_working_days_for_class_term')) {
function rc_get_working_days_for_class_term(PDO $pdo, int $term_id, int $class_id): ?int
{
    rc_ensure_working_days_table($pdo);
    if ($term_id <= 0 || $class_id <= 0) {
        return null;
    }
    try {
        $stmt = $pdo->prepare(
            "SELECT total_working_days
             FROM exam_working_days
             WHERE term_id = ? AND class_id = ? AND status = 'Active'
             LIMIT 1"
        );
        $stmt->execute([$term_id, $class_id]);
        $val = $stmt->fetchColumn();
        if ($val === false || $val === null) {
            return null;
        }
        return (int) $val;
    } catch (Throwable $e) {
        return null;
    }
}
}

if (!function_exists('rc_resolve_students_attendance_map')) {
function rc_resolve_students_attendance_map(PDO $pdo, array $student_ids, int $term_id = 0, int $class_id = 0): array
{
    $student_ids = array_values(array_unique(array_filter(
        array_map('intval', $student_ids),
        static fn(int $id): bool => $id > 0
    )));
    if (!$student_ids) {
        return [];
    }

    rc_ensure_working_days_table($pdo);
    rc_ensure_term_attendance_summary_table($pdo);

    $stu_class_map = [];
    if ($class_id <= 0) {
        try {
            $in_s = implode(',', array_fill(0, count($student_ids), '?'));
            $st = $pdo->prepare("SELECT id, class_id FROM students WHERE id IN ($in_s)");
            $st->execute($student_ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $stu_class_map[(int) $r['id']] = (int) ($r['class_id'] ?? 0);
            }
        } catch (Throwable $e) {
            $stu_class_map = [];
        }
    }

    $ewd_map = [];
    if ($term_id > 0) {
        try {
            $st = $pdo->prepare(
                "SELECT class_id, total_working_days
                 FROM exam_working_days
                 WHERE term_id = ? AND status = 'Active'"
            );
            $st->execute([$term_id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ewd_map[(int) $r['class_id']] = max(0, (int) ($r['total_working_days'] ?? 0));
            }
        } catch (Throwable $e) {
            $ewd_map = [];
        }
    }

    $summary_rows = [];
    if ($term_id > 0) {
        try {
            $in_s = implode(',', array_fill(0, count($student_ids), '?'));
            $st = $pdo->prepare(
                "SELECT student_id, class_id, working_days, present_days, absent_days
                 FROM exam_term_attendance_summary
                 WHERE term_id = ? AND student_id IN ($in_s)"
            );
            $st->execute(array_merge([$term_id], $student_ids));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $summary_rows[(int) $r['student_id']] = $r;
            }
        } catch (Throwable $e) {
            $summary_rows = [];
        }
    }

    $missing_ids = [];
    foreach ($student_ids as $stu_id) {
        if (!isset($summary_rows[$stu_id])) {
            $missing_ids[] = $stu_id;
        }
    }

    $daily_present_map = [];
    $daily_absent_map = [];
    if ($missing_ids) {
        try {
            $in_m = implode(',', array_fill(0, count($missing_ids), '?'));
            $st = $pdo->prepare(
                "SELECT student_id, status, COUNT(*) AS cnt
                 FROM student_daily_attendance
                 WHERE student_id IN ($in_m)
                 GROUP BY student_id, status"
            );
            $st->execute($missing_ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $sid = (int) ($r['student_id'] ?? 0);
                $status = (string) ($r['status'] ?? '');
                $cnt = max(0, (int) ($r['cnt'] ?? 0));
                if ($status === 'Present' || $status === 'Late') {
                    $daily_present_map[$sid] = ($daily_present_map[$sid] ?? 0) + $cnt;
                } elseif ($status === 'Absent') {
                    $daily_absent_map[$sid] = ($daily_absent_map[$sid] ?? 0) + $cnt;
                }
            }
        } catch (Throwable $e) {
            $daily_present_map = [];
            $daily_absent_map = [];
        }
    }

    $out = [];
    foreach ($student_ids as $stu_id) {
        $stu_class_id = $class_id > 0 ? $class_id : ($stu_class_map[$stu_id] ?? 0);

        if (isset($summary_rows[$stu_id])) {
            $row = $summary_rows[$stu_id];
            $present_days = max(0, (int) ($row['present_days'] ?? 0));
            $sum_wd = max(0, (int) ($row['working_days'] ?? 0));
            $ewd = $ewd_map[$stu_class_id] ?? ($ewd_map[(int) ($row['class_id'] ?? 0)] ?? 0);
            $working_days = $sum_wd > 0 ? $sum_wd : max(0, (int) $ewd);
            $raw_absent = (int) ($row['absent_days'] ?? 0);
            if ($sum_wd > 0) {
                $absent_days = max(0, $raw_absent);
            } elseif ($raw_absent > 0) {
                $absent_days = $raw_absent;
            } else {
                $absent_days = $working_days > 0 ? max(0, $working_days - $present_days) : 0;
            }
            $source = 'summary';
        } else {
            $daily_present = (int) ($daily_present_map[$stu_id] ?? 0);
            $daily_absent = (int) ($daily_absent_map[$stu_id] ?? 0);
            $ewd = ($term_id > 0 && isset($ewd_map[$stu_class_id])) ? max(0, (int) $ewd_map[$stu_class_id]) : 0;
            if ($daily_present > 0 || $daily_absent > 0) {
                $present_days = $daily_present;
                $working_days = $ewd > 0 ? $ewd : ($daily_present + $daily_absent);
                $absent_days = $daily_absent > 0 ? $daily_absent : max(0, $working_days - $present_days);
                $source = 'daily';
            } else {
                $present_days = 0;
                $absent_days = 0;
                $working_days = $ewd;
                $source = 'none';
            }
        }

        $percentage = $working_days > 0 ? round(($present_days / $working_days) * 100, 1) : 0.0;
        $out[$stu_id] = [
            'working_days' => $working_days,
            'present_days' => $present_days,
            'absent_days'  => $absent_days,
            'percentage'   => $percentage,
            'source'       => $source,
        ];
    }

    return $out;
}
}

if (!function_exists('rc_resolve_student_attendance')) {
function rc_resolve_student_attendance(PDO $pdo, int $student_id, int $term_id = 0, int $class_id = 0): array
{
    $default = [
        'working_days' => 0,
        'present_days' => 0,
        'absent_days'  => 0,
        'percentage'   => 0.0,
        'source'       => 'none',
    ];
    if ($student_id <= 0) {
        return $default;
    }
    $map = rc_resolve_students_attendance_map($pdo, [$student_id], $term_id, $class_id);
    return $map[$student_id] ?? $default;
}
}

if (!function_exists('rc_table_column_names')) {
function rc_table_column_names(PDO $pdo, string $table): array
{
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) { return []; }
    try {
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        if ($driver === 'sqlite') {
            $rows = $pdo->query("PRAGMA table_info(`{$table}`)")->fetchAll(PDO::FETCH_ASSOC);
            return array_values(array_filter(array_map(static fn($r) => (string) ($r['name'] ?? ''), $rows)));
        }
        return $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}
}

if (!function_exists('rc_ensure_assign_pass_mark_column')) {
/**
 * Ensures exam_assign_subjects has pass_mark_subject (overall subject pass threshold on Full Marks).
 */
function rc_ensure_assign_pass_mark_column(PDO $pdo): void
{
    static $done_cache = null;
    if (!$done_cache) { $done_cache = new SplObjectStorage(); }
    if (isset($done_cache[$pdo])) { return; }
    $done_cache[$pdo] = true;
    try {
        $cols = rc_table_column_names($pdo, 'exam_assign_subjects');
        if (!$cols) {
            unset($done_cache[$pdo]);
            return;
        }
        if (!in_array('pass_mark_subject', $cols, true)) {
            $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
            $after = ($driver !== 'sqlite' && in_array('full_mark_subject', $cols, true)) ? ' AFTER full_mark_subject' : '';
            $pdo->exec("ALTER TABLE exam_assign_subjects ADD COLUMN pass_mark_subject DECIMAL(6,2) NULL DEFAULT NULL{$after}");
        }
    } catch (Throwable $e) {
        unset($done_cache[$pdo]);
    }
}
}

if (!function_exists('rc_is_early_childhood_class')) {
/**
 * Returns true for target early-childhood classes: Play, Nursery, and KG (plus common variants).
 */
function rc_is_early_childhood_class(string $class_name, string $class_code = ''): bool
{
    foreach ([$class_name, $class_code] as $raw) {
        $s = mb_strtolower(trim($raw), 'UTF-8');
        if ($s === '') { continue; }
        if (str_contains($s, 'নার্সারি') || str_contains($s, 'নার্সারী') || str_contains($s, 'প্লে') || str_contains($s, 'কেজি') || str_contains($s, 'কে.জি')) {
            return true;
        }
        $norm = preg_replace('/[^a-z0-9]+/', ' ', $s);
        $norm = trim((string) $norm);
        if ($norm === '') { continue; }
        if (preg_match('/\b(play|playgroup|nursery|kg|kg1|kg2|k\s+g|kindergarten)\b/', $norm)) {
            return true;
        }
    }
    return false;
}
}

if (!function_exists('rc_class_is_early_childhood')) {
function rc_class_is_early_childhood(PDO $pdo, int $class_id): bool
{
    if ($class_id <= 0) { return false; }
    static $cache = null;
    if (!$cache) { $cache = new SplObjectStorage(); }
    $map = isset($cache[$pdo]) ? $cache[$pdo] : [];
    if (array_key_exists($class_id, $map)) { return $map[$class_id]; }
    $res = false;
    try {
        $cols = rc_table_column_names($pdo, 'academic_classes');
        $sel = in_array('class_code', $cols, true) ? 'class_name, class_code' : "class_name, '' AS class_code";
        $st = $pdo->prepare("SELECT {$sel} FROM academic_classes WHERE id = ? LIMIT 1");
        $st->execute([$class_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $res = rc_is_early_childhood_class((string) ($row['class_name'] ?? ''), (string) ($row['class_code'] ?? ''));
        }
    } catch (Throwable $e) {
        $res = false;
    }
    $map[$class_id] = $res;
    $cache[$pdo] = $map;
    return $res;
}
}

if (!function_exists('rc_is_monthly_term_name')) {
function rc_is_monthly_term_name(string $term_name): bool
{
    $s = mb_strtolower(trim($term_name), 'UTF-8');
    if ($s === '') { return false; }
    return str_contains($s, 'monthly') || str_contains($s, 'মাসিক');
}
}

if (!function_exists('rc_term_is_monthly')) {
function rc_term_is_monthly(PDO $pdo, int $term_id): bool
{
    if ($term_id <= 0) { return false; }
    static $cache = null;
    if (!$cache) { $cache = new SplObjectStorage(); }
    $map = isset($cache[$pdo]) ? $cache[$pdo] : [];
    if (array_key_exists($term_id, $map)) { return $map[$term_id]; }
    $res = false;
    try {
        rc_pct_ensure_term_columns($pdo);
        $cols = rc_table_column_names($pdo, 'exam_terms');
        $has_parent = in_array('parent_term_id', $cols, true);
        $sql = $has_parent
            ? 'SELECT term_name, COALESCE(parent_term_id, 0) AS parent_term_id FROM exam_terms WHERE id = ? LIMIT 1'
            : 'SELECT term_name, 0 AS parent_term_id FROM exam_terms WHERE id = ? LIMIT 1';
        $st = $pdo->prepare($sql);
        $st->execute([$term_id]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $res = ((int) ($row['parent_term_id'] ?? 0) > 0) || rc_is_monthly_term_name((string) ($row['term_name'] ?? ''));
        }
    } catch (Throwable $e) {
        $res = false;
    }
    $map[$term_id] = $res;
    $cache[$pdo] = $map;
    return $res;
}
}

if (!function_exists('rc_discover_monthly_source_terms')) {
/**
 * Finds Monthly Exam term(s) feeding a main term:
 *   1) Explicit active sub-terms with parent_term_id = $term_id
 *   2) Standalone active Monthly Exam term(s) in the same session (matching "Monthly" / "মাসিক"),
 *      preferring Monthly term(s) positioned before this main term (after any earlier main term)
 *      or holding assigned subjects / marks for $class_id.
 */
function rc_discover_monthly_source_terms(PDO $pdo, int $term_id, int $class_id = 0): array
{
    if ($term_id <= 0 || rc_term_is_monthly($pdo, $term_id)) {
        return [];
    }
    rc_pct_ensure_term_columns($pdo);
    try {
        $cols = rc_table_column_names($pdo, 'exam_terms');
        $has_parent = in_array('parent_term_id', $cols, true);
        $has_weight = in_array('weight_pct', $cols, true);
        $sel_parent = $has_parent ? 'COALESCE(parent_term_id, 0)' : '0';
        $sel_weight = $has_weight ? 'COALESCE(weight_pct, 0)' : '0';

        $mt = $pdo->prepare("SELECT id, session_id, term_name, rank, {$sel_parent} AS parent_term_id FROM exam_terms WHERE id = ? AND status = 'Active' LIMIT 1");
        $mt->execute([$term_id]);
        $main = $mt->fetch(PDO::FETCH_ASSOC);
        if (!$main || (int) ($main['parent_term_id'] ?? 0) > 0) {
            return [];
        }
        $session_id = (int) ($main['session_id'] ?? 0);
        $main_rank  = (int) ($main['rank'] ?? 0);

        if ($has_parent) {
            $sq = $pdo->prepare(
                "SELECT id, term_name, rank, {$sel_weight} AS weight_pct
                 FROM exam_terms
                 WHERE parent_term_id = ? AND status = 'Active'
                 ORDER BY rank ASC, id ASC"
            );
            $sq->execute([$term_id]);
            $linked = [];
            foreach ($sq->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $linked[] = [
                    'id'     => (int) $r['id'],
                    'name'   => (string) $r['term_name'],
                    'weight' => (float) ($r['weight_pct'] ?? 0),
                    'linked' => true,
                ];
            }
            if ($linked) {
                return $linked;
            }
        }

        if ($session_id <= 0) {
            return [];
        }
        $aq = $pdo->prepare(
            "SELECT id, term_name, rank, {$sel_parent} AS parent_term_id, {$sel_weight} AS weight_pct
             FROM exam_terms
             WHERE session_id = ? AND status = 'Active'
             ORDER BY rank ASC, id ASC"
        );
        $aq->execute([$session_id]);
        $all_terms = $aq->fetchAll(PDO::FETCH_ASSOC);

        $monthly_cands = [];
        $prev_main_rank = -999999;
        foreach ($all_terms as $tr) {
            $tid = (int) $tr['id'];
            if ($tid === $term_id || (int) ($tr['parent_term_id'] ?? 0) > 0) {
                continue;
            }
            $tr_rank = (int) ($tr['rank'] ?? 0);
            if (rc_is_monthly_term_name((string) ($tr['term_name'] ?? ''))) {
                $monthly_cands[] = $tr;
            } elseif ($tr_rank < $main_rank || ($tr_rank === $main_rank && $tid < $term_id)) {
                if ($tr_rank > $prev_main_rank) {
                    $prev_main_rank = $tr_rank;
                }
            }
        }
        if (!$monthly_cands) {
            return [];
        }

        // Check which candidate Monthly terms have assigned subjects or marks for $class_id
        $has_data_ids = [];
        if ($class_id > 0) {
            $cand_ids = array_map(static fn($r) => (int) $r['id'], $monthly_cands);
            $in_c = implode(',', array_fill(0, count($cand_ids), '?'));
            try {
                $st1 = $pdo->prepare("SELECT DISTINCT term_id FROM exam_assign_subjects WHERE class_id = ? AND status = 'Active' AND full_mark_exam > 0 AND term_id IN ($in_c)");
                $st1->execute(array_merge([$class_id], $cand_ids));
                foreach ($st1->fetchAll(PDO::FETCH_COLUMN) as $x) { $has_data_ids[(int) $x] = true; }
            } catch (Throwable $e) {}
            try {
                $st2 = $pdo->prepare("SELECT DISTINCT term_id FROM exam_marks WHERE class_id = ? AND marks_obtained IS NOT NULL AND term_id IN ($in_c)");
                $st2->execute(array_merge([$class_id], $cand_ids));
                foreach ($st2->fetchAll(PDO::FETCH_COLUMN) as $x) { $has_data_ids[(int) $x] = true; }
            } catch (Throwable $e) {}
        }

        $window = [];
        foreach ($monthly_cands as $mc) {
            $mr = (int) ($mc['rank'] ?? 0);
            $mid = (int) $mc['id'];
            $before_or_eq = ($mr < $main_rank) || ($mr === $main_rank && $mid < $term_id);
            $after_prev   = ($prev_main_rank === -999999) || ($mr > $prev_main_rank);
            if ($before_or_eq && $after_prev) {
                $window[] = $mc;
            }
        }

        $pool = $window ?: $monthly_cands;
        if ($has_data_ids) {
            $with_data = array_values(array_filter($pool, static fn($r) => isset($has_data_ids[(int) $r['id']])));
            if ($with_data) {
                $pool = $with_data;
            } else {
                $any_with_data = array_values(array_filter($monthly_cands, static fn($r) => isset($has_data_ids[(int) $r['id']])));
                if ($any_with_data) {
                    $pool = [end($any_with_data)];
                }
            }
        }
        // Pick the closest Monthly Exam term for standalone mode so multi-monthly sessions don't double-count
        $picked = count($pool) > 1 ? [end($pool)] : $pool;
        $out = [];
        foreach ($picked as $p) {
            $out[] = [
                'id'     => (int) $p['id'],
                'name'   => (string) $p['term_name'],
                'weight' => (float) ($p['weight_pct'] ?? 0),
                'linked' => false,
            ];
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}
}

if (!function_exists('rc_filter_assignable_parts')) {
/**
 * Filters an exam_parts list so:
 *   1) Manual 'Monthly' parts are hidden in non-Monthly terms (Monthly is fetched automatically).
 *   2) When $require_assigned = true for ($class_id, $term_id[, $subject_id]), hides Oral (and any
 *      unassigned part) if not active with full_mark_exam > 0 in exam_assign_subjects.
 */
function rc_filter_assignable_parts(
    PDO $pdo,
    array $parts,
    int $term_id = 0,
    int $class_id = 0,
    int $subject_id = 0,
    bool $require_assigned = false
): array {
    if (!$parts) { return []; }
    $is_monthly_term = $term_id > 0 ? rc_term_is_monthly($pdo, $term_id) : false;

    $non_monthly = [];
    foreach ($parts as $p) {
        $ck = rc_match_component_key((string) ($p['part_name'] ?? ''), (string) ($p['part_short_name'] ?? ''));
        if ($ck === 'monthly' && !$is_monthly_term) {
            continue;
        }
        $non_monthly[] = $p;
    }
    if ($non_monthly || !$is_monthly_term) {
        $parts = $non_monthly;
    }

    if ($require_assigned && $class_id > 0 && $term_id > 0 && $parts) {
        try {
            $sql = "SELECT DISTINCT part_id FROM exam_assign_subjects WHERE class_id = ? AND term_id = ? AND status = 'Active' AND full_mark_exam > 0";
            $params = [$class_id, $term_id];
            if ($subject_id > 0) {
                $sql .= ' AND subject_id = ?';
                $params[] = $subject_id;
            }
            $st = $pdo->prepare($sql);
            $st->execute($params);
            $assigned_ids = array_flip(array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
            if ($assigned_ids) {
                $parts = array_values(array_filter($parts, static fn($p) => isset($assigned_ids[(int) ($p['id'] ?? 0)])));
            }
        } catch (Throwable $e) {}
    }

    return array_values($parts);
}
}

if (!function_exists('rc_ensure_arabic_student_columns')) {
/**
 * students টেবিলে আলাদা আরবি রেজাল্টের জন্য arabic_department (নুরানি/নাজেরা/হিফজ)
 * ও arabic_class কলাম নিরাপদে একবার যোগ করে (idempotent, প্রতি PDO-তে ক্যাশড)।
 */
function rc_ensure_arabic_student_columns(PDO $pdo): void
{
    static $done_cache = null;
    if (!$done_cache) { $done_cache = new SplObjectStorage(); }
    if (isset($done_cache[$pdo])) { return; }
    $done_cache[$pdo] = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
        if ($cols) {
            if (!in_array('arabic_department', $cols, true)) {
                $after = in_array('group_id', $cols, true) ? ' AFTER group_id' : '';
                $pdo->exec("ALTER TABLE students ADD COLUMN arabic_department VARCHAR(50) NULL{$after}");
            }
            if (!in_array('arabic_class', $cols, true)) {
                $after = in_array('arabic_department', $cols, true) ? ' AFTER arabic_department' : '';
                $pdo->exec("ALTER TABLE students ADD COLUMN arabic_class VARCHAR(60) NULL{$after}");
            }
        }
    } catch (Throwable $e) {
        unset($done_cache[$pdo]);
    }
}
}

if (!function_exists('rc_arabic_department_options')) {
function rc_arabic_department_options(): array
{
    return ['নুরানি', 'নাজেরা', 'হিফজ'];
}
}

if (!function_exists('rc_arabic_modes')) {
// separate = আরবি আলাদা ব্লকে (মূল Total/GPA/Fail-এ ধরা হয় না) | merged = আরবি সহ একসাথে (আরবিতে ফেল করলে মূল রেজাল্টও ফেল)
// exclude = আরবি ছাড়া (শুধু মূল রেজাল্ট, আরবি ব্লক দেখানো হয় না)
function rc_arabic_modes(): array { return ['separate' => 'আরবি আলাদা ব্লকে', 'merged' => 'আরবি সহ (একসাথে)', 'exclude' => 'আরবি ছাড়া']; }
}

if (!function_exists('rc_filter_defs_by_group')) {
function rc_filter_defs_by_group(array $defs, int $group_id): array
{
    if ($group_id <= 0) { return $defs; }
    return array_filter($defs, function ($d) use ($group_id) {
        $g = (int) ($d['group_id'] ?? 0);
        return $g === 0 || $g === $group_id;
    });
}
}

if (!function_exists('rc_student_group_id')) {
function rc_student_group_id(PDO $pdo, int $student_row_id): int
{
    $st = $pdo->prepare("SELECT group_id FROM students WHERE id = ?");
    $st->execute([$student_row_id]);
    return (int) $st->fetchColumn();
}
}

if (!function_exists('rc_split_defs')) {
// ফেরত: [main_defs, arabic_defs]
function rc_split_defs(array $defs): array
{
    $main = []; $ar = [];
    foreach ($defs as $sid => $d) {
        if (($d['result_block'] ?? 'main') === 'arabic') { $ar[$sid] = $d; } else { $main[$sid] = $d; }
    }
    return [$main, $ar];
}
}

if (!function_exists('rc_get_subject_defs')) {
function rc_get_subject_defs(PDO $pdo, int $class_id, int $term_id, int $part_id, int $group_id = 0): array
{
    require_once __DIR__ . '/subject_rank.php'; subject_rank_ensure($pdo);
    rc_ensure_result_block_column($pdo);
    rc_ensure_assign_pass_mark_column($pdo);

    $eas_cols = rc_table_column_names($pdo, 'exam_assign_subjects');
    $sel_fms  = in_array('full_mark_subject', $eas_cols, true) ? 'eas.full_mark_subject' : 'eas.full_mark_exam AS full_mark_subject';
    $sel_pms  = in_array('pass_mark_subject', $eas_cols, true) ? 'eas.pass_mark_subject' : 'NULL AS pass_mark_subject';
    $has_ep   = (bool) rc_table_column_names($pdo, 'exam_parts');
    $ep_cols  = $has_ep ? rc_table_column_names($pdo, 'exam_parts') : [];
    $ep_join  = $has_ep ? 'LEFT JOIN exam_parts ep ON ep.id = eas.part_id' : '';
    $sel_ep   = $has_ep
        ? ('ep.part_name, ' . (in_array('part_short_name', $ep_cols, true) ? "COALESCE(ep.part_short_name, '') AS part_short_name" : "'' AS part_short_name"))
        : "'' AS part_name, '' AS part_short_name";

    $sql = "SELECT eas.part_id, eas.subject_id, {$sel_fms}, {$sel_pms}, eas.full_mark_exam, eas.pass_mark_exam, eas.pass_individual, eas.fail_on_absent,
                   {$sel_ep},
                   asub.subject_name, asub.subject_code, asub.subject_type, asub.optional_count, asub.group_id AS subject_group_id, asub.result_block
            FROM exam_assign_subjects eas
            INNER JOIN academic_subjects asub ON asub.id = eas.subject_id
            {$ep_join}
            WHERE eas.class_id = ? AND eas.term_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0";
    // INNER JOIN: Subject মুছে ফেলার পরেও exam_assign_subjects-এ পড়ে থাকা "এতিম" রেকর্ড (নামহীন ব্ল্যাংক সাবজেক্ট) রিপোর্ট কার্ডে আসবে না
    $params = [$class_id, $term_id];
    if ($part_id) { $sql .= " AND eas.part_id = ?"; $params[] = $part_id; }
    $sql .= " ORDER BY asub.sort_order ASC, asub.id ASC, eas.part_id ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $is_early_class  = rc_class_is_early_childhood($pdo, $class_id);
    $is_monthly_term = rc_term_is_monthly($pdo, $term_id);

    // subject_id => ['subject_id'=>, 'name'=>, 'parts'=>[part_id => row]]
    // Part ফিল্টার না থাকলে (Combined mode) একটা সাবজেক্টের সব Part এখানে জমা হয়,
    // ফলে সব Part-এর মার্ক যোগ হয়ে Term-এর মোট রেজাল্ট বের হয়।
    $defs = [];
    foreach ($stmt->fetchAll() as $r) {
        $comp_key = rc_match_component_key((string) ($r['part_name'] ?? ''), (string) ($r['part_short_name'] ?? ''));
        if (!$is_monthly_term && $part_id === 0 && $comp_key === 'monthly') {
            // Manual Monthly parts in non-monthly terms are ignored in favor of automatic Monthly Exam fetching
            continue;
        }
        $r['component_key'] = $comp_key;
        $sid = (int) $r['subject_id'];
        $fms = (float) ($r['full_mark_subject'] ?? 0);
        $pms = ($r['pass_mark_subject'] !== null && $r['pass_mark_subject'] !== '') ? (float) $r['pass_mark_subject'] : null;
        if (!isset($defs[$sid])) {
            $defs[$sid] = [
                'subject_id' => $sid, 'name' => $r['subject_name'], 'code' => trim((string) ($r['subject_code'] ?? '')), 'parts' => [],
                'subject_type' => $r['subject_type'] ?? 'Compulsory',
                'group_id' => (int) ($r['subject_group_id'] ?? 0),
                'result_block' => ($r['result_block'] ?? 'main') === 'arabic' ? 'arabic' : 'main',
                // Optional subject-এ GP থেকে যত বাদ যাবে (ডিফল্ট ২ — বাংলাদেশের নিয়ম)
                'optional_deduct' => $r['optional_count'] !== null ? (float) $r['optional_count'] : 2.0,
                'full_mark_subject' => $fms,
                'pass_mark_subject' => $pms,
                'is_early_class' => $is_early_class,
            ];
        } else {
            if ($fms > (float) ($defs[$sid]['full_mark_subject'] ?? 0)) {
                $defs[$sid]['full_mark_subject'] = $fms;
            }
            if ($pms !== null && $defs[$sid]['pass_mark_subject'] === null) {
                $defs[$sid]['pass_mark_subject'] = $pms;
            }
        }
        $defs[$sid]['parts'][(int) $r['part_id']] = $r;
    }
    return rc_filter_defs_by_group($defs, $group_id);
}
}

if (!function_exists('rc_student_active_or_promoted_sql')) {
/**
 * মাইগ্রেশন/প্রমোশনের পর পুরনো সেশনের স্টুডেন্ট রো-তে status = 'Inactive', is_current = 0 সেট হয়,
 * কিন্তু নতুন সেশনে তার promoted_from_id দিয়ে লিংক থাকে। পুরনো সেশনের সব রেজাল্ট শিট ও রিপোর্ট কার্ড
 * যাতে অক্ষুণ্ণ থাকে (এবং ড্রপ-আউট বা সাধারণ Inactive স্টুডেন্ট বাদ থাকে), তাই এই শর্ত ব্যবহার হয়।
 */
function rc_student_active_or_promoted_sql(string $alias = ''): string
{
    $p = $alias !== '' ? rtrim($alias, '.') . '.' : '';
    return "({$p}status = 'Active' OR ({$p}is_current = 0 AND EXISTS (SELECT 1 FROM students s_prom WHERE s_prom.promoted_from_id = {$p}id)))";
}
}

if (!function_exists('rc_lowest_passing_grade_band')) {
function rc_lowest_passing_grade_band(array $grade_bands): ?array
{
    $lowest = null;
    foreach ($grade_bands as $band) {
        $gl = strtoupper(trim((string) ($band['grade_letter'] ?? '')));
        $gp = (float) ($band['gpa'] ?? 0.0);
        if ($gl === 'F' || $gp <= 0.0) { continue; }
        if ($lowest === null || (float) ($band['mark_from'] ?? 0) < (float) ($lowest['mark_from'] ?? 0)) {
            $lowest = $band;
        }
    }
    return $lowest;
}
}

if (!function_exists('rc_default_pass_mark_for_full')) {
function rc_default_pass_mark_for_full(float $full_marks, array $grade_bands): float
{
    if ($full_marks <= 0) { return 0.0; }
    $lowest = rc_lowest_passing_grade_band($grade_bands);
    $pct = $lowest !== null ? (float) ($lowest['mark_from'] ?? 33.0) : 33.0;
    return round($full_marks * ($pct / 100.0), 2);
}
}

if (!function_exists('rc_calc_subject_totals')) {
function rc_calc_subject_totals(array $parts_def, array $marks_by_part, array $att_by_part, array $subj_def = []): array
{
    $full = 0.0; $obtained = 0.0; $fail = false;

    foreach ($parts_def as $pid => $pinfo) {
        $pfull = (float) ($pinfo['full_mark_exam'] ?? 0);
        if ($pfull <= 0) { continue; } // Full Mark 0 মানে এই Part এই সাবজেক্টে নেই (যেমন MCQ/Oral 0) — Fail/Total এ ধরা হবে না
        $full += $pfull;
        $is_auto_monthly = !empty($pinfo['is_auto_monthly']) || ((int) $pid <= -1000);

        $mark = $marks_by_part[$pid] ?? null;
        if ($mark === '') { $mark = null; }
        $att_status = $att_by_part[$pid] ?? 'Present';
        $absent = ($att_status === 'Absent') && !$is_auto_monthly;

        // Pass/Fail is determined strictly by comparing subject Total Marks against Full Marks Pass Marks in rc_student_result()
        // (no component-level Written/part pass mark failure; missing/pending components contribute 0)
        $obtained += $absent ? 0.0 : ($mark !== null ? (float) $mark : 0.0);
    }
    return [$full, $obtained, $fail];
}
}

if (!function_exists('rc_apply_optional_bonus')) {
/**
 * Optional (৪র্থ) subject-এর GPA বোনাস মূল GPA-তে যোগ করে — বাংলাদেশের নিয়ম অনুযায়ী
 * (GPA = (Compulsory GP-এর যোগফল + (Optional GP − ২)) ÷ Compulsory subject সংখ্যা, সর্বোচ্চ ৫)।
 * $gpa_add = (Optional GP − deduct) ÷ Compulsory subject সংখ্যা। ফেরত: [gpa, grade_letter, remarks]
 */
function rc_apply_optional_bonus(float $base_gpa, float $base_gl_gpa_add, array $grade_bands, string $base_gl, string $base_remarks): array
{
    if ($base_gl_gpa_add <= 0 || !$grade_bands) { return [$base_gpa, $base_gl, $base_remarks]; }
    $max_gp = 0.0;
    foreach ($grade_bands as $band) { $max_gp = max($max_gp, (float) $band['gpa']); }
    $final = min($max_gp, $base_gpa + $base_gl_gpa_add);
    if ($final <= $base_gpa) { return [$base_gpa, $base_gl, $base_remarks]; }
    $final = round($final, 2);
    // নতুন GPA-র জন্য Grade Letter: যে Grade-এর GPA ≤ final সেগুলোর মধ্যে সর্বোচ্চটা
    $pick = null;
    foreach ($grade_bands as $band) {
        $g = (float) $band['gpa'];
        if ($g <= $final + 0.00001 && ($pick === null || $g > (float) $pick['gpa'])) { $pick = $band; }
    }
    if ($pick === null) { return [$final, $base_gl, $base_remarks]; }
    return [$final, $pick['grade_letter'], trim((string) ($pick['remarks'] ?? ''))];
}
}

if (!function_exists('rc_excluded_subjects')) {
/**
 * এই শিক্ষার্থীর জন্য যেসব Subject রেজাল্টে ধরা হবে না তার তালিকা [subject_id => true]।
 *  ১) Subject-এর Group শিক্ষার্থীর Group-এর সাথে না মিললে (যেমন Humanities-এর স্টুডেন্টের জন্য Science Group-এর Subject)
 *     — Group-ছাড়া কমন/Class-wise Subject সবসময় থাকে।
 *  ২) ধর্মভিত্তিক Subject (academic_subjects.religion) শিক্ষার্থীর ধর্মের সাথে না মিললে।
 *  ৩) Exam Eligibility-তে এই Term-এ এই Subject-এ Eligible = No (is_eligible = 0) সেভ করা থাকলে।
 */
function rc_excluded_subjects(PDO $pdo, array $defs, int $term_id, int $student_id): array
{
    static $pdo_cache = null;
    if (!$pdo_cache) { $pdo_cache = new SplObjectStorage(); }
    if (!isset($pdo_cache[$pdo])) {
        $pdo_cache[$pdo] = ['stu_group' => [], 'sub_group' => [], 'elig' => []];
    }
    $bag = $pdo_cache[$pdo];
    $stu_group = &$bag['stu_group'];
    $sub_group = &$bag['sub_group'];
    $elig = &$bag['elig'];
    $pdo_cache[$pdo] = $bag;

    $ex = [];
    if (!$defs || $student_id <= 0) { return $ex; }

    if (!array_key_exists($student_id, $stu_group)) {
        try {
            $q = $pdo->prepare("SELECT group_id FROM students WHERE id = ?");
            $q->execute([$student_id]);
            $stu_group[$student_id] = (int) $q->fetchColumn();
        } catch (Throwable $e) { $stu_group[$student_id] = 0; }
    }
    $missing = [];
    foreach (array_keys($defs) as $sid) { if (!array_key_exists((int) $sid, $sub_group)) { $missing[] = (int) $sid; } }
    if ($missing) {
        try {
            $in = implode(',', $missing);
            foreach ($pdo->query("SELECT id, group_id FROM academic_subjects WHERE id IN ($in)")->fetchAll() as $r) {
                $sub_group[(int) $r['id']] = (int) $r['group_id'];
            }
        } catch (Throwable $e) {}
        foreach ($missing as $m) { if (!array_key_exists($m, $sub_group)) { $sub_group[$m] = 0; } }
    }
    $ek = $term_id . '_' . $student_id;
    if (!isset($elig[$ek])) {
        $elig[$ek] = [];
        try {
            $q = $pdo->prepare("SELECT subject_id FROM exam_eligibility WHERE term_id = ? AND student_id = ? AND is_eligible = 0");
            $q->execute([$term_id, $student_id]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $x) { $elig[$ek][(int) $x] = true; }
        } catch (Throwable $e) {}
    }

    // ৩) ধর্মভিত্তিক Subject: Subject-এর religion ফাঁকা না হলে শুধু ঐ ধর্মের শিক্ষার্থীর জন্য
    require_once __DIR__ . '/subject_religion.php';
    $sub_rel = sr_subject_map($pdo, array_keys($defs));
    $stu_rel = sr_student_religion($pdo, [$student_id])[$student_id] ?? '';

    $tg = $stu_group[$student_id];
    foreach (array_keys($defs) as $sid) {
        $sid = (int) $sid;
        $sg = $sub_group[$sid] ?? 0;
        if ($sg !== 0 && $tg !== 0 && $sg !== $tg) { $ex[$sid] = true; continue; }
        if (!sr_applicable($sub_rel[$sid] ?? '', $stu_rel)) { $ex[$sid] = true; continue; }
        if (!empty($elig[$ek][$sid])) { $ex[$sid] = true; }
    }
    $pdo_cache[$pdo] = ['stu_group' => $stu_group, 'sub_group' => $sub_group, 'elig' => $elig];
    return $ex;
}
}

if (!function_exists('rc_match_grade_band')) {
function rc_match_grade_band(float $pct, array $grade_bands): ?array
{
    if (!$grade_bands) {
        return null;
    }
    foreach ($grade_bands as $band) {
        if ($pct + 0.000001 >= (float) $band['mark_from'] && $pct - 0.000001 <= (float) $band['mark_to']) {
            return $band;
        }
    }

    // Fractional gap between integer bands (e.g. 79.5 between 70–79 and 80–100):
    // match via unrounded lower threshold (>= mark_from, i.e. Bangladesh Board / IFS(pct>=80,...,pct>=70,...))
    // so 79.5 maps to 70–79 (A / 4.00) rather than rounding up to 80 (A+ / 5.00).
    $max_to_band = null;
    $min_from_band = null;
    $best_threshold_band = null;
    foreach ($grade_bands as $band) {
        $from = (float) $band['mark_from'];
        $to   = (float) $band['mark_to'];
        if ($max_to_band === null || $to > (float) $max_to_band['mark_to']) {
            $max_to_band = $band;
        }
        if ($min_from_band === null || $from < (float) $min_from_band['mark_from']) {
            $min_from_band = $band;
        }
        if ($pct + 0.000001 >= $from) {
            if ($best_threshold_band === null || $from > (float) $best_threshold_band['mark_from']) {
                $best_threshold_band = $band;
            }
        }
    }

    if ($max_to_band !== null && $pct > (float) $max_to_band['mark_to'] + 0.000001) {
        return $max_to_band;
    }
    return $best_threshold_band ?? $min_from_band;
}
}

if (!function_exists('rc_match_grade_band_by_gpa')) {
/**
 * Subject GP গড় (GPA) থেকে চূড়ান্ত Grade Letter ও Remarks নির্ধারণ করে
 * (যেমন GPA >= 5.00 -> A+, >= 4.00 -> A, >= 3.50 -> A-, >= 3.00 -> B, >= 2.00 -> C, >= 1.00 -> D)।
 */
function rc_match_grade_band_by_gpa(float $gpa, array $grade_bands): ?array
{
    $pick = null;
    foreach ($grade_bands as $band) {
        $gl = strtoupper(trim((string) ($band['grade_letter'] ?? '')));
        $bgpa = (float) ($band['gpa'] ?? 0.0);
        if ($gl === 'F' || $bgpa <= 0.0) {
            continue;
        }
        if ($bgpa <= $gpa + 0.00001 && ($pick === null || $bgpa > (float) $pick['gpa'])) {
            $pick = $band;
        }
    }
    if ($pick === null && $gpa > 0.0) {
        return rc_lowest_passing_grade_band($grade_bands);
    }
    return $pick;
}
}

if (!function_exists('rc_student_result')) {
function rc_student_result(array $defs, array $marks_map, array $att_map, array $grade_bands, array $exclude = []): array
{
    // Compulsory / Continuous Assessment subject-গুলোই Total, % ও মূল GPA নির্ধারণ করে।
    // Optional subject-এর মার্ক Total-এ যোগ হয় না — শুধু (Optional GP − deduct) মূল GPA-তে যোগ হয়,
    // আর Optional-এ ফেল করলে শিক্ষার্থী ফেল ধরা হয় না।
    $full_total = 0.0; $obtained_total = 0.0; $overall_fail = false;
    $subject_rows = []; $srl = 1;
    $comp_count = 0;          // মূল (non-optional) subject সংখ্যা
    $comp_gp_sum = 0.0;       // মূল (non-optional) subject-গুলোর GP যোগফল
    $opt_gp_sum = 0.0;        // Σ max(0, Optional GP − deduct)
    $opt_full = 0.0; $opt_obt = 0.0;
    $any_strict_pass_rule = false;

    foreach ($defs as $sid => $def) {
        if (!empty($exclude[$sid])) { continue; } // অন্য Group-এর / Not Eligible Subject রেজাল্টে আসবে না
        $is_opt = (($def['subject_type'] ?? 'Compulsory') === 'Optional');

        // Optional subject শিক্ষার্থী নেয়নি (কোনো Part-এ মার্কই এন্ট্রি নেই, Absent-ও না) — সারি থাকে কিন্তু হিসাবে ধরা হয় না
        if ($is_opt) {
            $taken = false;
            foreach ($def['parts'] as $pid => $pinfo) {
                if (!empty($pinfo['is_auto_monthly']) || (int) $pid <= -1000) { continue; }
                if (($marks_map[$sid][$pid] ?? null) !== null || (($att_map[$sid][$pid] ?? 'Present') === 'Absent')) { $taken = true; break; }
            }
            if (!$taken) {
                $subject_rows[] = [
                    'sl' => $srl++, 'subject_id' => (int) $sid, 'name' => $def['name'], 'gl' => '-', 'gp' => 0.00,
                    'fail' => false, 'absent' => false, 'obtained' => 0.0, 'full' => 0.0,
                    'optional' => true, 'not_taken' => true, 'opt_gp_add' => 0.0,
                ];
                continue;
            }
        }

        [$sfull, $sobt, $sfail] = rc_calc_subject_totals($def['parts'], $marks_map[$sid] ?? [], $att_map[$sid] ?? [], $def);

        $has_subj_pass = array_key_exists('pass_mark_subject', $def) && $def['pass_mark_subject'] !== null;
        if (!$is_opt) { $any_strict_pass_rule = true; }
        $pass_threshold = $has_subj_pass
            ? (float) $def['pass_mark_subject']
            : rc_default_pass_mark_for_full($sfull, $grade_bands);
        if ($pass_threshold > 0 && ($sobt + 0.0001) < $pass_threshold) {
            $sfail = true;
        }

        $subj_percentage = $sfull > 0 ? ($sobt / $sfull) * 100 : 0;
        $subj_gl = 'F'; $subj_gp = 0.00;
        if (!$sfail) {
            $matched = rc_match_grade_band($subj_percentage, $grade_bands);
            if ($matched) {
                $subj_gl = $matched['grade_letter']; $subj_gp = (float) $matched['gpa'];
            }
            if ($subj_gl === 'F') {
                $low_pass = rc_lowest_passing_grade_band($grade_bands);
                if ($low_pass) {
                    $subj_gl = (string) $low_pass['grade_letter'];
                    $subj_gp = (float) $low_pass['gpa'];
                } else {
                    $subj_gl = 'D';
                    $subj_gp = 1.00;
                }
            }
        }

        $opt_add = 0.0;
        if ($is_opt) {
            $opt_full += $sfull; $opt_obt += $sobt;
            if (!$sfail) { $opt_add = max(0.0, $subj_gp - (float) ($def['optional_deduct'] ?? 2.0)); }
            $opt_gp_sum += $opt_add;
        } else {
            $full_total += $sfull;
            $obtained_total += $sobt;
            $comp_count++;
            $comp_gp_sum += $subj_gp;
            if ($sfail) { $overall_fail = true; }
        }

        $subject_rows[] = [
            'sl' => $srl++, 'subject_id' => (int) $sid, 'name' => $def['name'], 'gl' => $subj_gl, 'gp' => $subj_gp,
            'fail' => $sfail, 'absent' => false, 'obtained' => $sobt, 'full' => $sfull,
            'pass_mark' => $has_subj_pass ? (float) $def['pass_mark_subject'] : null,
            'optional' => $is_opt, 'not_taken' => false, 'opt_gp_add' => $opt_add,
        ];
    }

    $overall_gl = 'F'; $overall_gpa = 0.00; $overall_remarks = '';
    $percentage = $full_total > 0 ? ($obtained_total / $full_total) * 100 : 0;
    $opt_gpa_add = ($comp_count > 0) ? ($opt_gp_sum / $comp_count) : 0.0; // মূল GPA-তে আসলে যত যোগ হবে
    if ($comp_count <= 0) {
        $overall_fail = true;
    } elseif (!$overall_fail) {
        $max_gp = 0.0;
        foreach ($grade_bands as $band) {
            $max_gp = max($max_gp, (float) ($band['gpa'] ?? 0.0));
        }
        if ($max_gp <= 0.0) {
            $max_gp = 5.0;
        }

        $raw_base_gpa  = $comp_gp_sum / $comp_count;
        $raw_final_gpa = min($max_gp, $raw_base_gpa + $opt_gpa_add);
        $overall_gpa   = round($raw_final_gpa, 2);
        if ($raw_final_gpa + 0.00001 < $max_gp && $overall_gpa >= $max_gp) {
            $overall_gpa = round($max_gp - 0.01, 2);
        }

        $matched = rc_match_grade_band_by_gpa($raw_final_gpa, $grade_bands);
        if ($matched) {
            $overall_gl = (string) $matched['grade_letter'];
            $overall_remarks = trim((string) ($matched['remarks'] ?? ''));
        } elseif ($raw_final_gpa > 0.0) {
            $overall_gl = 'D';
        } else {
            $overall_fail = true;
        }
    }

    $fail_subject_count = 0;
    foreach ($subject_rows as $sr) { if ($sr['fail'] && empty($sr['optional'])) { $fail_subject_count++; } }

    return [
        'subject_rows' => $subject_rows,
        'full_total' => $full_total,
        'obtained_total' => $obtained_total,
        'percentage' => $percentage,
        'overall_fail' => $overall_fail,
        'overall_gl' => $overall_gl,
        'overall_gpa' => $overall_gpa,
        // Grade Points সেটিংসে অ্যাডমিন যদি এই Grade Letter-এর জন্য নিজের একটা Remarks লিখে
        // রাখেন (Result Module > Grade Points > Remarks কলাম), সেটা এখানে ফেরত আসে — খালি
        // থাকলে '' রিটার্ন হয়, তখন কলার (Report Card ইত্যাদি) নিজের ডিফল্ট % ভিত্তিক
        // Remark (Excellent/Very Good/...) ব্যবহার করবে।
        'overall_remarks' => $overall_remarks,
        'fail_subject_count' => $fail_subject_count,
        // Optional subject-এর তথ্য (Report Card / Tabulation-এ দেখানোর জন্য)
        'optional_gpa_add' => $opt_gpa_add,
        'optional_obtained' => $opt_obt,
        'optional_full' => $opt_full,
    ];
}
}

if (!function_exists('rc_student_result_mode')) {
/**
 * শাখা-ভিত্তিক সাবজেক্ট ($defs আগে থেকেই rc_filter_defs_by_group দিয়ে ছাঁটা) ধরে রেজাল্ট বের করে।
 * $mode: separate | merged | exclude (rc_arabic_modes() দেখুন)।
 * ফেরত: rc_student_result()-এর মতোই অ্যারে + 'arabic' কী (separate মোডে আরবি থাকলে ব্লকের তথ্য, নাহলে null)।
 * 'arabic' = [rows, full_total, obtained_total, fail, gl, gp, part_marks[part_id=>মার্ক], parts[part_id=>true]]
 */
function rc_student_result_mode(array $defs, array $marks_map, array $att_map, array $grade_bands, string $mode = 'separate', array $exclude = []): array
{
    // $exclude = rc_excluded_subjects() এর ফল (অন্য শাখার / Not Eligible সাবজেক্ট বাদ)
    if ($exclude = array_filter($exclude)) { $defs = array_diff_key($defs, $exclude); }
    if ($mode === 'merged') {
        $res = rc_student_result($defs, $marks_map, $att_map, $grade_bands);
        $res['arabic'] = null;
        return $res;
    }
    [$main_defs, $ar_defs] = rc_split_defs($defs);
    $res = rc_student_result($main_defs, $marks_map, $att_map, $grade_bands);
    $res['arabic'] = null;
    if ($mode === 'separate' && $ar_defs) {
        $ar = rc_student_result($ar_defs, $marks_map, $att_map, $grade_bands);
        $part_marks = []; $part_ids = [];
        foreach ($ar_defs as $sid => $d) {
            foreach ($d['parts'] as $pid => $pinfo) {
                $part_ids[$pid] = true;
                $m = $marks_map[$sid][$pid] ?? null;
                if ($m !== null) { $part_marks[$pid] = ($part_marks[$pid] ?? 0.0) + (float) $m; }
            }
        }
        $res['arabic'] = [
            'rows' => $ar['subject_rows'], 'full_total' => $ar['full_total'], 'obtained_total' => $ar['obtained_total'],
            'fail' => $ar['overall_fail'], 'gl' => $ar['overall_gl'], 'gp' => $ar['overall_gpa'],
            'percentage' => $ar['percentage'], 'part_marks' => $part_marks, 'parts' => $part_ids,
        ];
    }
    return $res;
}
}

// =========================================================================
// টার্ম-ভিত্তিক Monthly + Term + Formative ভাগ (যেমন Monthly 10 + Term 80 + Formative 10 = 100)
// - Monthly = ঐ Main টার্মের Sub টার্ম (Exam Terms-এ দেওয়া ওয়েট %), একাধিক Monthly থাকলে সবগুলো মিলিয়ে তাদের ওয়েটের যোগফল
// - Formative = Exam Terms-এ "Formative ওয়েট %", Formative Settings-এ যে Part-এ মার্ক সেভ হয় সেই Part
// - Term = বাকি ওয়েট (১০০ − Monthly − Formative)
// কোনো Monthly ওয়েট বা Formative ওয়েট না থাকলে আগের মতোই (এই ফাংশনগুলো null ফেরত দেয়)।
// টার্ম একত্র করার নিয়ম (Percentage/Average Model) আগের মতোই মাস্টার সেটিং থেকে চলে — এখানে বদলায়নি।
// =========================================================================
if (!function_exists('rc_ensure_formative_weight_column')) {
function rc_ensure_formative_weight_column(PDO $pdo): void
{
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        rc_pct_ensure_term_columns($pdo);
        $cols = $pdo->query("SHOW COLUMNS FROM exam_terms")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('formative_weight_pct', $cols, true)) {
            $pdo->exec("ALTER TABLE exam_terms ADD COLUMN formative_weight_pct DECIMAL(6,2) NULL DEFAULT NULL");
        }
    } catch (Throwable $e) { $done = false; }
}
}

if (!function_exists('rc_term_composition')) {
/** ফেরত: null (ভাগ নেই) অথবা ['term_id','subs'=>[[id,name,weight]],'formative_w','own_w','fpart'=>[subject_id=>part_id, 0=>ডিফল্ট],'labels'=>[partKey=>নাম],'order'=>[partKey..]] */
function rc_term_composition(PDO $pdo, int $term_id, int $class_id): ?array
{
    if ($term_id <= 0) { return null; }
    rc_ensure_formative_weight_column($pdo);
    try {
        $q = $pdo->prepare("SELECT id, session_id, term_name, parent_term_id, formative_weight_pct FROM exam_terms WHERE id = ? AND status = 'Active'");
        $q->execute([$term_id]);
        $t = $q->fetch();
        if (!$t || (int) ($t['parent_term_id'] ?? 0) > 0) { return null; } // Sub টার্মে ভাগ হয় না
        $sq = $pdo->prepare("SELECT id, term_name, weight_pct FROM exam_terms WHERE parent_term_id = ? AND status = 'Active' AND weight_pct > 0 ORDER BY rank ASC, id ASC");
        $sq->execute([$term_id]);
        $subs = [];
        foreach ($sq->fetchAll() as $s) { $subs[] = ['id' => (int) $s['id'], 'name' => $s['term_name'], 'weight' => (float) $s['weight_pct']]; }
        $fw = (float) ($t['formative_weight_pct'] ?? 0);
        if (!$subs && $fw <= 0) { return null; }
        $sub_sum = array_sum(array_column($subs, 'weight'));
        $own = round(100 - $sub_sum - $fw, 2);
        if ($own < 0) { return null; } // ওয়েটের যোগফল ১০০-র বেশি — ভুল সেটিং, আগের মতো চলবে

        // Formative যে Part-এ সেভ হয়: Subject+Term > Subject+সব Term > সব Subject+Term > সব Subject+সব Term
        $fpart = [];
        if ($fw > 0) {
            $fs = $pdo->prepare("SELECT subject_id, term_id, part_id FROM formative_settings WHERE class_id = ? AND term_id IN (?, 0) AND part_id > 0 AND status = 'Active'");
            $fs->execute([$class_id, $term_id]);
            $rows = $fs->fetchAll();
            foreach ($rows as $r) { // কম অগ্রাধিকার আগে বসাই, পরে বেশি অগ্রাধিকার ওভাররাইট করে
                if ((int) $r['subject_id'] === 0 && (int) $r['term_id'] === 0) { $fpart[0] = (int) $r['part_id']; }
            }
            foreach ($rows as $r) { if ((int) $r['subject_id'] === 0 && (int) $r['term_id'] === $term_id) { $fpart[0] = (int) $r['part_id']; } }
            foreach ($rows as $r) { if ((int) $r['subject_id'] > 0 && (int) $r['term_id'] === 0) { $fpart[(int) $r['subject_id']] = (int) $r['part_id']; } }
            foreach ($rows as $r) { if ((int) $r['subject_id'] > 0 && (int) $r['term_id'] === $term_id) { $fpart[(int) $r['subject_id']] = (int) $r['part_id']; } }
            if (!$fpart) { $fw = 0.0; $own = round(100 - $sub_sum, 2); if (!$subs) { return null; } }
        }
        $labels = []; $order = [];
        foreach ($subs as $s) { $labels[-(1000 + $s['id'])] = $s['name']; $order[] = -(1000 + $s['id']); }
        $labels[-1] = 'Term'; $order[] = -1;
        if ($fw > 0) { $labels[-2] = 'Formative'; $order[] = -2; }
        return ['term_id' => $term_id, 'subs' => $subs, 'formative_w' => $fw, 'own_w' => $own, 'fpart' => $fpart, 'labels' => $labels, 'order' => $order];
    } catch (Throwable $e) { return null; }
}
}

if (!function_exists('rc_subject_full_marks_map')) {
/**
 * academic_subjects.full_marks নিরাপদে লোড করে [subject_id => float|null]।
 */
function rc_subject_full_marks_map(PDO $pdo, array $subject_ids): array
{
    $subject_ids = array_values(array_unique(array_filter(array_map('intval', $subject_ids))));
    if (!$subject_ids) { return []; }
    static $has_col_cache = null;
    if (!$has_col_cache) { $has_col_cache = new SplObjectStorage(); }
    if (!isset($has_col_cache[$pdo])) {
        try {
            $has_col_cache[$pdo] = (bool) $pdo->query("SHOW COLUMNS FROM academic_subjects LIKE 'full_marks'")->fetch();
        } catch (Throwable $e) {
            $has_col_cache[$pdo] = false;
        }
    }
    $out = [];
    if (!$has_col_cache[$pdo]) { return $out; }
    try {
        $in = implode(',', array_fill(0, count($subject_ids), '?'));
        $st = $pdo->prepare("SELECT id, full_marks FROM academic_subjects WHERE id IN ($in)");
        $st->execute($subject_ids);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $fm = $r['full_marks'] !== null ? (float) $r['full_marks'] : 0.0;
            $out[(int) $r['id']] = $fm > 0 ? $fm : null;
        }
    } catch (Throwable $e) {}
    return $out;
}
}

if (!function_exists('rc_compose_subject_scale')) {
/**
 * প্রতিটা সাবজেক্টের টার্গেট পূর্ণমান অনুযায়ী স্কেল বের করে (যেমন ১০০-মার্ক → ১.০, ৫০-মার্ক → ০.৫)।
 */
function rc_compose_subject_scale(?float $explicit_full_marks, array $t_parts, array $f_parts, float $own_w, float $formative_w): float
{
    if ($explicit_full_marks !== null && $explicit_full_marks > 0) {
        return $explicit_full_marks / 100.0;
    }
    $raw_own_formative = 0.0;
    foreach ($t_parts as $p) { $raw_own_formative += (float) ($p['full_mark_exam'] ?? 0); }
    foreach ($f_parts as $p) { $raw_own_formative += (float) ($p['full_mark_exam'] ?? 0); }
    $eff_fw = $f_parts ? $formative_w : 0.0;
    $share_pct = $own_w + $eff_fw;
    if ($raw_own_formative > 0 && $share_pct > 0) {
        $inferred = round($raw_own_formative / ($share_pct / 100.0));
        $target_full = ($inferred <= 55.0) ? 50.0 : 100.0;
        return $target_full / 100.0;
    }
    return 1.0;
}
}

if (!function_exists('rc_compose_term')) {
/**
 * $defs/$marks_all[student][subject][part]/$att_all-কে Monthly+Term+Formative কৃত্রিম Part-এ (নেগেটিভ id) ভেঙে দেয়।
 * ফেরত: [$defs, $marks_all, $att_all]। সাবজেক্টের full_marks (যেমন ৫০ বা ১০০) অনুযায়ী স্কেল করা হয়।
 */
function rc_compose_term(PDO $pdo, array $comp, int $class_id, array $defs, array $marks_all, array $att_all, array $student_ids): array
{
    // Monthly (Sub টার্ম): subject => sub => পূর্ণমান; student => subject => sub => প্রাপ্ত
    $sub_full = []; $sub_obt = [];
    foreach ($comp['subs'] as $s) {
        foreach (rc_get_subject_defs($pdo, $class_id, $s['id'], 0, 0) as $sid => $d) {
            $f = 0.0; foreach ($d['parts'] as $p) { $f += (float) $p['full_mark_exam']; }
            if ($f > 0) { $sub_full[$sid][$s['id']] = $f; }
        }
    }
    if ($comp['subs'] && $student_ids) {
        $ti = implode(',', array_fill(0, count($comp['subs']), '?'));
        $si = implode(',', array_fill(0, count($student_ids), '?'));
        $st = $pdo->prepare("SELECT student_id, subject_id, term_id, SUM(marks_obtained) AS m FROM exam_marks WHERE term_id IN ($ti) AND student_id IN ($si) GROUP BY student_id, subject_id, term_id");
        $st->execute(array_merge(array_column($comp['subs'], 'id'), $student_ids));
        foreach ($st->fetchAll() as $r) { $sub_obt[$r['student_id']][$r['subject_id']][$r['term_id']] = (float) $r['m']; }
    }

    $sub_full_marks_map = rc_subject_full_marks_map($pdo, array_keys($defs));

    $new_defs = []; $new_marks = []; $new_att = [];
    foreach ($defs as $sid => $def) {
        $fpid = $comp['fpart'][$sid] ?? ($comp['fpart'][0] ?? 0);
        $t_parts = []; $f_parts = [];
        foreach ($def['parts'] as $pid => $p) {
            if ((float) $p['full_mark_exam'] <= 0) { continue; }
            if ($comp['formative_w'] > 0 && $fpid && (int) $pid === (int) $fpid) { $f_parts[$pid] = $p; } else { $t_parts[$pid] = $p; }
        }
        $missing_w = 0.0; $parts = [];
        $month_keys = [];
        foreach ($comp['subs'] as $s) {
            if (isset($sub_full[$sid][$s['id']])) { $month_keys[] = $s; } else { $missing_w += $s['weight']; }
        }
        $has_f = (bool) $f_parts;
        if (!$has_f) { $missing_w += $comp['formative_w']; }
        $own_w = $comp['own_w'] + $missing_w;

        $scale = rc_compose_subject_scale($sub_full_marks_map[(int) $sid] ?? null, $t_parts, $f_parts, $own_w, (float) $comp['formative_w']);
        $scaled_sub_w = [];
        foreach ($month_keys as $s) {
            $scaled_sub_w[$s['id']] = round($s['weight'] * $scale, 2);
        }
        $scaled_own_w = round($own_w * $scale, 2);
        $scaled_fw    = round($comp['formative_w'] * $scale, 2);

        $mk = function (array $row, float $full, float $pass, int $pass_ind, int $foa) {
            return array_merge($row, ['full_mark_exam' => $full, 'pass_mark_exam' => $pass, 'pass_individual' => $pass_ind, 'fail_on_absent' => $foa]);
        };
        $base = $def['parts'] ? reset($def['parts']) : [];
        foreach ($month_keys as $s) { $parts[-(1000 + $s['id'])] = $mk($base, $scaled_sub_w[$s['id']], 0.0, 0, 0); }
        if ($t_parts && $scaled_own_w > 0) {
            $parts[-1] = $mk($base, $scaled_own_w, 0.0, 0, 0);
        }
        if ($has_f && $scaled_fw > 0) {
            $parts[-2] = $mk($base, $scaled_fw, 0.0, 0, 0);
        }
        $order = array_values(array_intersect($comp['order'], array_keys($parts)));
        $sorted = []; foreach ($order as $k) { $sorted[$k] = $parts[$k]; }
        $new_defs[$sid] = array_merge($def, ['parts' => $sorted]);

        foreach ($student_ids as $stu) {
            $mm = $marks_all[$stu][$sid] ?? []; $aa = $att_all[$stu][$sid] ?? [];
            $out = []; $oat = [];
            foreach ($month_keys as $s) {
                $o = $sub_obt[$stu][$sid][$s['id']] ?? 0.0;
                $out[-(1000 + $s['id'])] = round($o / $sub_full[$sid][$s['id']] * $scaled_sub_w[$s['id']], 2);
            }
            if ($t_parts && $scaled_own_w > 0) {
                $o = 0.0; $f = 0.0; $any_val = false; $abs = false;
                foreach ($t_parts as $pid => $p) {
                    $p_full = (float) $p['full_mark_exam'];
                    if ($p_full <= 0) { continue; }
                    $f += $p_full;
                    $isabs = (($aa[$pid] ?? 'Present') === 'Absent');
                    $v = $mm[$pid] ?? null;
                    if ($isabs) { $abs = true; continue; }
                    if ($v !== null && $v !== '') { $o += (float) $v; $any_val = true; }
                }
                $out[-1] = (!$any_val || $f <= 0) ? 0.0 : round($o / $f * $scaled_own_w, 2);
                $oat[-1] = ($abs && !$any_val) ? 'Absent' : 'Present';
            }
            if ($has_f && $scaled_fw > 0) {
                $o = 0.0; $f = 0.0; $any_val = false;
                foreach ($f_parts as $pid => $p) {
                    $f += (float) $p['full_mark_exam'];
                    $v = $mm[$pid] ?? null;
                    if ($v !== null && $v !== '') { $o += (float) $v; $any_val = true; }
                }
                $out[-2] = (!$any_val || $f <= 0) ? 0.0 : round($o / $f * $scaled_fw, 2);
            }
            $new_marks[$stu][$sid] = $out; $new_att[$stu][$sid] = $oat;
        }
    }
    return [$new_defs, $new_marks, $new_att];
}
}

if (!function_exists('rc_apply_term_monthly_and_composition')) {
/**
 * Unified term preparation for Marks Entry & Result Reports when $part_id === 0:
 *   1) Direct Additive Mode (Full Marks > Sum of Assigned Parts, e.g. Full 50, Written 40 -> Monthly 10):
 *      keeps Written / Oral (if set) / Formative (if set) intact and attaches a read-only Monthly Exam
 *      part fetched automatically from the Monthly Exam term (with fallback 0 / pending = true if not entered yet).
 *   2) Legacy Percentage Sub-Term Composition Mode (when Full Marks == Sum of Assigned Parts and
 *      rc_term_composition() is configured with weight_pct > 0): delegates to rc_compose_term().
 *
 * Returns ['defs' => array, 'marks' => array, 'att' => array, 'comp' => ?array, 'part_labels' => array, 'monthly_meta' => array].
 */
function rc_apply_term_monthly_and_composition(
    PDO $pdo,
    int $class_id,
    int $term_id,
    int $part_id,
    array $defs_orig,
    array $marks_orig,
    array $att_orig,
    array $student_ids
): array {
    $student_ids = array_values(array_unique(array_filter(array_map('intval', $student_ids))));
    $noop = [
        'defs'         => $defs_orig,
        'marks'        => $marks_orig,
        'att'          => $att_orig,
        'comp'         => null,
        'part_labels'  => [],
        'monthly_meta' => [],
    ];
    if ($part_id !== 0 || $class_id <= 0 || $term_id <= 0 || !$defs_orig || rc_term_is_monthly($pdo, $term_id)) {
        return $noop;
    }

    // Check which subjects have a direct Monthly share (Full Marks > sum of assigned parts)
    $gaps = [];
    foreach ($defs_orig as $sid => $def) {
        $fms = (float) ($def['full_mark_subject'] ?? 0);
        $psum = 0.0;
        foreach (($def['parts'] ?? []) as $pinfo) {
            $psum += (float) ($pinfo['full_mark_exam'] ?? 0);
        }
        $gap = ($fms > $psum + 0.009) ? round($fms - $psum, 2) : 0.0;
        if ($gap > 0) {
            $gaps[(int) $sid] = $gap;
        }
    }

    if ($gaps) {
        $m_terms = rc_discover_monthly_source_terms($pdo, $term_id, $class_id);
        $m_tids  = array_map(static fn($r) => (int) $r['id'], $m_terms);
        $first_mtid = $m_tids ? (int) $m_tids[0] : 0;
        $mpid = $first_mtid > 0 ? -(1000 + $first_mtid) : -1000;
        $mlabel = (count($m_terms) === 1 && trim((string) $m_terms[0]['name']) !== '')
            ? (string) $m_terms[0]['name']
            : 'Monthly';

        // Assigned full mark per subject across discovered Monthly Exam term(s)
        $src_full = []; // [sid => float]
        foreach ($m_tids as $mtid) {
            foreach (rc_get_subject_defs($pdo, $class_id, $mtid, 0, 0) as $sid0 => $md) {
                $mf = 0.0;
                foreach (($md['parts'] ?? []) as $mp) {
                    $mf += (float) ($mp['full_mark_exam'] ?? 0);
                }
                if ($mf > 0) {
                    $src_full[(int) $sid0] = ($src_full[(int) $sid0] ?? 0.0) + $mf;
                }
            }
        }

        // Student obtained marks in discovered Monthly Exam term(s)
        $src_obt = []; // [stu_id => [sid => float]]
        if ($m_tids && $student_ids) {
            $in_t = implode(',', array_fill(0, count($m_tids), '?'));
            $in_s = implode(',', array_fill(0, count($student_ids), '?'));
            $in_sub = implode(',', array_fill(0, count($gaps), '?'));
            try {
                $st = $pdo->prepare(
                    "SELECT student_id, subject_id, SUM(marks_obtained) AS total_m, COUNT(marks_obtained) AS cnt
                     FROM exam_marks
                     WHERE term_id IN ($in_t) AND student_id IN ($in_s) AND subject_id IN ($in_sub)
                     GROUP BY student_id, subject_id"
                );
                $st->execute(array_merge($m_tids, $student_ids, array_keys($gaps)));
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    if ((int) ($r['cnt'] ?? 0) > 0 && $r['total_m'] !== null) {
                        $src_obt[(int) $r['student_id']][(int) $r['subject_id']] = (float) $r['total_m'];
                    }
                }
            } catch (Throwable $e) {}
        }

        $new_defs = $defs_orig;
        $new_marks = $marks_orig;
        $new_att = $att_orig;
        $monthly_meta = [];

        foreach ($gaps as $sid => $gap_full) {
            $base = !empty($new_defs[$sid]['parts']) ? reset($new_defs[$sid]['parts']) : [];
            $new_defs[$sid]['parts'][$mpid] = array_merge($base, [
                'part_id'         => $mpid,
                'subject_id'      => $sid,
                'part_name'       => 'Monthly',
                'part_short_name' => 'Monthly',
                'component_key'   => 'monthly',
                'is_auto_monthly' => true,
                'full_mark_exam'  => $gap_full,
                'pass_mark_exam'  => 0.0,
                'pass_individual' => 0,
                'fail_on_absent'  => 0,
            ]);

            $raw_f = (float) ($src_full[$sid] ?? 0.0);
            foreach ($student_ids as $stu_id) {
                $has_m = isset($src_obt[$stu_id]) && array_key_exists($sid, $src_obt[$stu_id]);
                if ($has_m) {
                    $raw_o = (float) $src_obt[$stu_id][$sid];
                    if ($raw_f > 0 && abs($raw_f - $gap_full) > 0.009) {
                        $val = round(($raw_o / $raw_f) * $gap_full, 2);
                    } else {
                        $val = min($gap_full, max(0.0, round($raw_o, 2)));
                    }
                    $new_marks[$stu_id][$sid][$mpid] = $val;
                    $monthly_meta[$stu_id][$sid] = [
                        'obtained' => $val,
                        'full'     => $gap_full,
                        'absent'   => false,
                        'pending'  => false,
                        'source'   => $mlabel,
                    ];
                } else {
                    // Fallback 0 (Pending) when Monthly Exam marks are not entered yet
                    $new_marks[$stu_id][$sid][$mpid] = 0.0;
                    $monthly_meta[$stu_id][$sid] = [
                        'obtained' => 0.0,
                        'full'     => $gap_full,
                        'absent'   => false,
                        'pending'  => true,
                        'source'   => $mlabel,
                    ];
                }
                $new_att[$stu_id][$sid][$mpid] = 'Present';
            }
        }

        return [
            'defs'         => $new_defs,
            'marks'        => $new_marks,
            'att'          => $new_att,
            'comp'         => null,
            'part_labels'  => [$mpid => 'Monthly'],
            'monthly_meta' => $monthly_meta,
        ];
    }

    $rc_comp = rc_term_composition($pdo, $term_id, $class_id);
    if ($rc_comp) {
        [$c_defs, $c_marks, $c_att] = rc_compose_term($pdo, $rc_comp, $class_id, $defs_orig, $marks_orig, $att_orig, $student_ids);
        $labels = [];
        foreach (($rc_comp['labels'] ?? []) as $lk => $ll) {
            $lk = (int) $lk;
            $labels[$lk] = ($lk === -1) ? 'Exam' : (($lk === -2) ? 'Formative' : (string) $ll);
        }
        return [
            'defs'         => $c_defs,
            'marks'        => $c_marks,
            'att'          => $c_att,
            'comp'         => $rc_comp,
            'part_labels'  => $labels,
            'monthly_meta' => [],
        ];
    }

    return $noop;
}
}

if (!function_exists('rc_filter_visible_result_columns')) {
/**
 * Hides unset 'oral' (and unset oral part_<id>) columns in Result sheets across ALL classes
 * whenever Oral is NOT set in Assign Exam for that Class + Term.
 */
function rc_filter_visible_result_columns(
    PDO $pdo,
    int $class_id,
    int $term_id,
    array $defs_orig,
    array $selected_cols,
    array $parts_meta = []
): array {
    if (!$selected_cols || !$defs_orig) {
        return $selected_cols;
    }

    $has_oral = false;
    foreach ($defs_orig as $def) {
        foreach (($def['parts'] ?? []) as $pid => $pinfo) {
            if ((float) ($pinfo['full_mark_exam'] ?? 0) <= 0) {
                continue;
            }
            $ck = $pinfo['component_key'] ?? null;
            if ($ck === null) {
                $pm = $parts_meta[(int) $pid] ?? [];
                $ck = rc_match_component_key(
                    (string) ($pinfo['part_name'] ?? $pm['part_name'] ?? ''),
                    (string) ($pinfo['part_short_name'] ?? $pm['part_short_name'] ?? '')
                );
            }
            if ($ck === 'oral') {
                $has_oral = true;
                break 2;
            }
        }
    }
    if ($has_oral) {
        return $selected_cols;
    }

    $oral_part_keys = ['oral' => true];
    foreach ($parts_meta as $pid => $pm) {
        if (rc_match_component_key((string) ($pm['part_name'] ?? ''), (string) ($pm['part_short_name'] ?? '')) === 'oral') {
            $oral_part_keys['part_' . (int) $pid] = true;
        }
    }

    $filtered = array_values(array_filter($selected_cols, static fn($k) => !isset($oral_part_keys[(string) $k])));
    return $filtered ?: ['total'];
}
}

// =========================================================================
// Merit Tie-Breaker — Total মার্ক সমান হলে (যেমন ৩ জন প্রথম) কাকে আগে বসানো
// হবে তা ঠিক করার জন্য Admin-এর নিজের সাজানো ক্রাইটেরিয়া (Result Module >
// Exam Settings > Merit Tie-Breaker পেজ থেকে কনফিগার করা হয়)। Tabulation
// Sheet ও Students Merit List — দুই জায়গাতেই এই একই শেয়ার্ড ফাংশন ব্যবহার হয়।
// =========================================================================

if (!function_exists('rc_tiebreaker_ensure_table')) {
function rc_tiebreaker_ensure_table(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS result_merit_tiebreakers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            class_id INT NOT NULL DEFAULT 0,
            criterion_type VARCHAR(20) NOT NULL,
            subject_id INT NULL,
            priority_order INT NOT NULL DEFAULT 1,
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_session_class (session_id, class_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    // পুরনো ইনস্টলেশনে (Class-wise ফিচার আসার আগে তৈরি হওয়া টেবিলে) class_id কলাম না
    // থাকলে নিরাপদে যোগ করা হচ্ছে — result_exam_terms-এ fee_month/exam_fee_head_id যেভাবে
    // যোগ করা হয়েছিল সেই একই self-heal প্যাটার্ন
    $chk = $pdo->query("SHOW COLUMNS FROM result_merit_tiebreakers LIKE 'class_id'")->fetch();
    if (!$chk) {
        $pdo->exec("ALTER TABLE result_merit_tiebreakers ADD COLUMN class_id INT NOT NULL DEFAULT 0 AFTER session_id");
    }
}
}

// Result Module > Exam Settings > Master Settings পেজে "Enable Merit Tie-Breaker" Yes/No টগল
// আছে (exam_result_settings.enable_merit_tiebreaker) — টেবিলটা এখনো না থাকলে (Master Settings
// পেজ কখনো ভিজিট করা না থাকলে) ডিফল্ট Enabled ধরা হয়, টেবিল থাকলে কিন্তু কলামটা না থাকলে
// (পুরনো ইনস্টলেশন) নিরাপদে self-heal করে যোগ করা হয় — result_settings.php-এর সাথে একই প্যাটার্ন।
if (!function_exists('rc_merit_tiebreaker_globally_enabled')) {
function rc_merit_tiebreaker_globally_enabled(PDO $pdo): bool
{
    $exists = $pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch();
    if (!$exists) { return true; }

    $cols = $pdo->query("SHOW COLUMNS FROM exam_result_settings")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('enable_merit_tiebreaker', $cols, true)) {
        $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN enable_merit_tiebreaker TINYINT(1) NOT NULL DEFAULT 1");
        return true;
    }

    $val = $pdo->query("SELECT enable_merit_tiebreaker FROM exam_result_settings WHERE id = 1")->fetchColumn();
    return $val === false ? true : ((int) $val === 1);
}
}

// Session + Class-এর জন্য অ্যাডমিনের সাজানো Tie-Breaker ক্রাইটেরিয়া (Priority ক্রমে) — প্রতিটা
// ক্লাসের জন্য আলাদা ক্রাইটেরিয়া সেট করা যায় (যেমন Class Six-এ Math > Attendance, কিন্তু Class
// Nine-এ হয়তো Physics > English)। খালি হলে অথবা Master Settings-এ টগল বন্ধ থাকলে পুরনো আচরণই
// থাকবে (সমান Total = যৌথ Merit Position)
if (!function_exists('rc_get_tiebreak_criteria')) {
function rc_get_tiebreak_criteria(PDO $pdo, int $session_id, int $class_id): array
{
    rc_tiebreaker_ensure_table($pdo);
    if (!rc_merit_tiebreaker_globally_enabled($pdo)) { return []; }
    $stmt = $pdo->prepare(
        "SELECT rmt.id, rmt.criterion_type, rmt.subject_id, rmt.priority_order, asub.subject_name
         FROM result_merit_tiebreakers rmt
         LEFT JOIN academic_subjects asub ON asub.id = rmt.subject_id
         WHERE rmt.session_id = ? AND rmt.class_id = ? AND rmt.status = 'Active'
         ORDER BY rmt.priority_order ASC"
    );
    $stmt->execute([$session_id, $class_id]);
    return $stmt->fetchAll();
}
}

// প্রতিটা স্টুডেন্টের সামগ্রিক (সব রেকর্ড করা তারিখ মিলিয়ে) উপস্থিতির হার % — Attendance
// ক্রাইটেরিয়ার জন্য দরকার (student_daily_attendance টেবিল, attendance_manual.php-এর সাথে হুবহু মিল)
if (!function_exists('rc_get_attendance_percent_map')) {
function rc_get_attendance_percent_map(PDO $pdo, array $student_ids): array
{
    $student_ids = array_values(array_unique(array_map('intval', $student_ids)));
    if (!$student_ids) { return []; }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS student_daily_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            class_id INT NULL,
            section_id INT NULL,
            shift_id INT NULL,
            attendance_date DATE NOT NULL,
            status ENUM('Present','Absent') NOT NULL DEFAULT 'Absent',
            marked_by VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_student_date (student_id, attendance_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $in = implode(',', array_fill(0, count($student_ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT student_id,
                SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_days,
                COUNT(*) AS total_days
         FROM student_daily_attendance WHERE student_id IN ($in) GROUP BY student_id"
    );
    $stmt->execute($student_ids);
    $map = [];
    foreach ($stmt->fetchAll() as $r) {
        $total = (float) $r['total_days'];
        $map[(int) $r['student_id']] = $total > 0 ? ((float) $r['present_days'] / $total) * 100 : 0.0;
    }
    return $map;
}
}

if (!function_exists('rc_merit_rank_by_marks')) {
/**
 * exam_result_settings.calculate_merit_position_by_marks পড়ে (ডিফল্ট false = GPA আগে, তারপর Total)।
 */
function rc_merit_rank_by_marks(PDO $pdo): bool
{
    static $cache = null;
    if (!$cache) { $cache = new SplObjectStorage(); }
    if (isset($cache[$pdo])) { return $cache[$pdo]; }
    $val = false;
    try {
        $exists = $pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch();
        if ($exists) {
            $cols = $pdo->query("SHOW COLUMNS FROM exam_result_settings")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('calculate_merit_position_by_marks', $cols, true)) {
                $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN calculate_merit_position_by_marks TINYINT(1) NOT NULL DEFAULT 0");
            } else {
                $v = $pdo->query("SELECT calculate_merit_position_by_marks FROM exam_result_settings WHERE id = 1")->fetchColumn();
                $val = ($v !== false && (int) $v === 1);
            }
        }
    } catch (Throwable $e) {
        $val = false;
    }
    $cache[$pdo] = $val;
    return $val;
}
}

if (!function_exists('rc_compare_roll_asc')) {
function rc_compare_roll_asc(string $ra, string $rb, int $ida = 0, int $idb = 0): int
{
    $ra = trim($ra);
    $rb = trim($rb);
    if ($ra === '' && $rb === '') {
        return $ida <=> $idb;
    }
    if ($ra === '') {
        return 1;
    }
    if ($rb === '') {
        return -1;
    }
    if (preg_match('/^\d+/', $ra, $ma) && preg_match('/^\d+/', $rb, $mb)) {
        $za = ltrim($ma[0], '0');
        $zb = ltrim($mb[0], '0');
        $za = ($za === '') ? '0' : $za;
        $zb = ($zb === '') ? '0' : $zb;
        if (strlen($za) !== strlen($zb)) {
            return strlen($za) <=> strlen($zb);
        }
        if ($za !== $zb) {
            return strcmp($za, $zb);
        }
    }
    $cmp = strnatcasecmp($ra, $rb);
    if ($cmp !== 0) {
        return $cmp;
    }
    return $ida <=> $idb;
}
}

if (!function_exists('rc_merit_extract_gpa')) {
function rc_merit_extract_gpa(array $student): float
{
    return round((float) ($student['gpa'] ?? ($student['gp'] ?? 0.0)), 4);
}
}

if (!function_exists('rc_merit_extract_subject_mark')) {
function rc_merit_extract_subject_mark(array $student, int $subject_id): float
{
    if ($subject_id <= 0) {
        return -1.0;
    }
    $raw = null;
    if (isset($student['tie_subject_marks']) && is_array($student['tie_subject_marks'])) {
        $raw = $student['tie_subject_marks'][$subject_id] ?? null;
    } elseif (isset($student['subject_marks']) && is_array($student['subject_marks'])) {
        $entry = $student['subject_marks'][$subject_id] ?? null;
        if (is_array($entry)) {
            $raw = !empty($entry['absent']) ? null : ($entry['mark'] ?? null);
        } else {
            $raw = $entry;
        }
    }
    if ($raw === null || $raw === '') {
        return -1.0;
    }
    return (float) $raw;
}
}

// দুইজন স্টুডেন্ট GPA + Total + সবগুলো Tie-Breaker ক্রাইটেরিয়াতেও হুবহু সমান কিনা — সমান হলে তারা
// একই Merit Position পাবে (Competition ranking: 1,2,2,4 — পুরনো আচরণের সাথে সামঞ্জস্যপূর্ণ)
if (!function_exists('rc_students_fully_tied')) {
function rc_students_fully_tied(array $a, array $b, array $criteria, array $attendance_map, array $dob_map): bool
{
    $ag = rc_merit_extract_gpa($a);
    $bg = rc_merit_extract_gpa($b);
    $at = round((float) ($a['total'] ?? 0.0), 4);
    $bt = round((float) ($b['total'] ?? 0.0), 4);
    if ($ag !== $bg || $at !== $bt) { return false; }
    foreach ($criteria as $c) {
        if ($c['criterion_type'] === 'subject') {
            $sid = (int) $c['subject_id'];
            $av = rc_merit_extract_subject_mark($a, $sid);
            $bv = rc_merit_extract_subject_mark($b, $sid);
            if ($av !== $bv) { return false; }
        } elseif ($c['criterion_type'] === 'attendance') {
            $av = (float) ($attendance_map[$a['id']] ?? -1);
            $bv = (float) ($attendance_map[$b['id']] ?? -1);
            if ($av !== $bv) { return false; }
        } elseif ($c['criterion_type'] === 'age') {
            $ad = ($dob_map[$a['id']] ?? null) ?: null; $bd = ($dob_map[$b['id']] ?? null) ?: null;
            if ($ad !== $bd) { return false; }
        }
    }
    return true;
}
}

if (!function_exists('rc_prepare_merit_context')) {
function rc_prepare_merit_context(PDO $pdo, array $students, int $session_id, int $class_id, array $options = []): array
{
    $valid_modes = ['joint', 'unique_roll', 'subject_mark', 'gpa_first', 'attendance', 'master_settings'];
    $mode = isset($options['mode']) ? (string) $options['mode'] : 'master_settings';
    if (!in_array($mode, $valid_modes, true)) {
        $mode = 'master_settings';
    }

    $explicit_rank_style = isset($options['rank_style']) && in_array((string) $options['rank_style'], ['dense', 'competition'], true)
        ? (string) $options['rank_style']
        : '';
    if ($mode === 'unique_roll') {
        $rank_style = 'unique';
    } elseif ($explicit_rank_style !== '') {
        $rank_style = $explicit_rank_style;
    } elseif ($mode === 'master_settings') {
        $rank_style = 'competition';
    } else {
        $rank_style = 'dense';
    }

    $tie_subject_id = (int) ($options['tie_subject_id'] ?? 0);
    $term_id = (int) ($options['term_id'] ?? 0);

    $criteria = [];
    $by_marks = false;
    $need_attendance = ($mode === 'attendance');
    $need_age = false;

    if ($mode === 'master_settings') {
        $criteria = rc_get_tiebreak_criteria($pdo, $session_id, $class_id);
        if (!$criteria && $class_id > 0) {
            $criteria = rc_get_tiebreak_criteria($pdo, $session_id, 0);
        }
        $by_marks = rc_merit_rank_by_marks($pdo);
        foreach ($criteria as $c) {
            if (($c['criterion_type'] ?? '') === 'attendance') {
                $need_attendance = true;
            } elseif (($c['criterion_type'] ?? '') === 'age') {
                $need_age = true;
            }
        }
    }

    $ids = [];
    foreach ($students as $stu) {
        $sid = (int) ($stu['id'] ?? 0);
        if ($sid > 0) {
            $ids[$sid] = $sid;
        }
    }
    $ids = array_values($ids);

    $attendance_map = [];
    if ($need_attendance && $ids) {
        if ($term_id > 0) {
            $resolved_att = rc_resolve_students_attendance_map($pdo, $ids, $term_id, $class_id);
            foreach ($resolved_att as $sid_a => $arow) {
                if (($arow['source'] ?? 'none') === 'none') {
                    $attendance_map[(int) $sid_a] = -1.0;
                } else {
                    $attendance_map[(int) $sid_a] = (float) ($arow['percentage'] ?? 0.0);
                }
            }
        } else {
            $attendance_map = rc_get_attendance_percent_map($pdo, $ids);
        }
    }

    $dob_map = [];
    if ($need_age && $ids) {
        try {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT id, dob FROM students WHERE id IN ($in)");
            $stmt->execute($ids);
            foreach ($stmt->fetchAll() as $r) {
                $dob_map[(int) $r['id']] = $r['dob'];
            }
        } catch (Throwable $e) {
            $dob_map = [];
        }
    }

    return [
        'mode'           => $mode,
        'rank_style'     => $rank_style,
        'tie_subject_id' => $tie_subject_id,
        'term_id'        => $term_id,
        'by_marks'       => $by_marks,
        'criteria'       => $criteria,
        'attendance_map' => $attendance_map,
        'dob_map'        => $dob_map,
    ];
}
}

if (!function_exists('rc_merit_compare_students')) {
function rc_merit_compare_students(array $a, array $b, array $ctx): int
{
    $mode = (string) ($ctx['mode'] ?? 'master_settings');
    $ag = rc_merit_extract_gpa($a);
    $bg = rc_merit_extract_gpa($b);
    $at = round((float) ($a['total'] ?? 0.0), 4);
    $bt = round((float) ($b['total'] ?? 0.0), 4);
    $ra = (string) ($a['roll_no'] ?? '');
    $rb = (string) ($b['roll_no'] ?? '');
    $ida = (int) ($a['id'] ?? 0);
    $idb = (int) ($b['id'] ?? 0);

    if ($mode === 'joint' || $mode === 'unique_roll') {
        if ($at !== $bt) {
            return $bt <=> $at;
        }
        return rc_compare_roll_asc($ra, $rb, $ida, $idb);
    }

    if ($mode === 'subject_mark') {
        if ($at !== $bt) {
            return $bt <=> $at;
        }
        $tie_subject_id = (int) ($ctx['tie_subject_id'] ?? 0);
        if ($tie_subject_id > 0) {
            $av = round(rc_merit_extract_subject_mark($a, $tie_subject_id), 4);
            $bv = round(rc_merit_extract_subject_mark($b, $tie_subject_id), 4);
            if ($av !== $bv) {
                return $bv <=> $av;
            }
        }
        return rc_compare_roll_asc($ra, $rb, $ida, $idb);
    }

    if ($mode === 'gpa_first') {
        if ($ag !== $bg) {
            return $bg <=> $ag;
        }
        if ($at !== $bt) {
            return $bt <=> $at;
        }
        return rc_compare_roll_asc($ra, $rb, $ida, $idb);
    }

    if ($mode === 'attendance') {
        if ($at !== $bt) {
            return $bt <=> $at;
        }
        $attendance_map = (array) ($ctx['attendance_map'] ?? []);
        $av = round((float) ($attendance_map[$ida] ?? -1.0), 4);
        $bv = round((float) ($attendance_map[$idb] ?? -1.0), 4);
        if ($av !== $bv) {
            return $bv <=> $av;
        }
        return rc_compare_roll_asc($ra, $rb, $ida, $idb);
    }

    // 'master_settings'
    $by_marks = !empty($ctx['by_marks']);
    if ($by_marks) {
        if ($at !== $bt) { return $bt <=> $at; }
        if ($ag !== $bg) { return $bg <=> $ag; }
    } else {
        if ($ag !== $bg) { return $bg <=> $ag; }
        if ($at !== $bt) { return $bt <=> $at; }
    }

    $criteria = (array) ($ctx['criteria'] ?? []);
    $attendance_map = (array) ($ctx['attendance_map'] ?? []);
    $dob_map = (array) ($ctx['dob_map'] ?? []);
    foreach ($criteria as $c) {
        if ($c['criterion_type'] === 'subject') {
            $sid = (int) $c['subject_id'];
            $av = rc_merit_extract_subject_mark($a, $sid);
            $bv = rc_merit_extract_subject_mark($b, $sid);
            if ($av !== $bv) { return $bv <=> $av; }
        } elseif ($c['criterion_type'] === 'attendance') {
            $av = (float) ($attendance_map[$ida] ?? -1);
            $bv = (float) ($attendance_map[$idb] ?? -1);
            if ($av !== $bv) { return $bv <=> $av; }
        } elseif ($c['criterion_type'] === 'age') {
            $ad = ($dob_map[$ida] ?? null) ?: null;
            $bd = ($dob_map[$idb] ?? null) ?: null;
            $ats = ($ad && ($tsA = strtotime($ad)) !== false) ? $tsA : PHP_INT_MIN;
            $bts = ($bd && ($tsB = strtotime($bd)) !== false) ? $tsB : PHP_INT_MIN;
            // বয়স কম = জন্মতারিখ পরে (বেশি recent) = আগে বসবে; null সবসময় নিচে থাকবে
            if ($ats !== $bts) { return $bts <=> $ats; }
        }
    }

    return rc_compare_roll_asc($ra, $rb, $ida, $idb);
}
}

if (!function_exists('rc_students_tied_for_mode')) {
function rc_students_tied_for_mode(array $a, array $b, string $mode, array $ctx): bool
{
    if ($mode === 'unique_roll') {
        return false;
    }

    $at = round((float) ($a['total'] ?? 0.0), 4);
    $bt = round((float) ($b['total'] ?? 0.0), 4);

    if ($mode === 'joint') {
        return $at === $bt;
    }

    if ($mode === 'subject_mark') {
        if ($at !== $bt) {
            return false;
        }
        $tie_subject_id = (int) ($ctx['tie_subject_id'] ?? 0);
        if ($tie_subject_id > 0) {
            $av = round(rc_merit_extract_subject_mark($a, $tie_subject_id), 4);
            $bv = round(rc_merit_extract_subject_mark($b, $tie_subject_id), 4);
            if ($av !== $bv) {
                return false;
            }
        }
        return true;
    }

    if ($mode === 'attendance') {
        if ($at !== $bt) {
            return false;
        }
        $attendance_map = (array) ($ctx['attendance_map'] ?? []);
        $av = round((float) ($attendance_map[(int) ($a['id'] ?? 0)] ?? -1.0), 4);
        $bv = round((float) ($attendance_map[(int) ($b['id'] ?? 0)] ?? -1.0), 4);
        return $av === $bv;
    }

    if ($mode === 'gpa_first') {
        return rc_merit_extract_gpa($a) === rc_merit_extract_gpa($b) && $at === $bt;
    }

    return rc_students_fully_tied(
        $a,
        $b,
        (array) ($ctx['criteria'] ?? []),
        (array) ($ctx['attendance_map'] ?? []),
        (array) ($ctx['dob_map'] ?? [])
    );
}
}

// Pass করা স্টুডেন্টদের Merit Position বের করা — ডিফল্টভাবে Master Settings অনুযায়ী GPA → Total অথবা
// Total → GPA (Descending), সমান হলে Admin-এর সাজানো ক্রাইটেরিয়া (Subject মার্ক > Attendance % > বয়স,
// Priority ক্রমে) দিয়ে কাটাকাটি, অথবা $options['mode'] অনুযায়ী ('joint', 'unique_roll', 'subject_mark',
// 'gpa_first', 'attendance', 'master_settings') পজিশন নির্ধারণ।
// $students: প্রতিটা এন্ট্রি ['id'=>student_id, 'roll_no'=>রোল (ঐচ্ছিক), 'gpa'=>overall_gpa (ঐচ্ছিক), 'total'=>obtained_total, 'subject_marks'=>[subject_id=>obtained মার্ক]]
// রিটার্ন করে: [student_id => 'merit position (string)']
if (!function_exists('rc_build_merit_map')) {
function rc_build_merit_map(PDO $pdo, array $students, int $session_id, int $class_id, array $options = []): array
{
    if (!$students) { return []; }
    $ctx = rc_prepare_merit_context($pdo, $students, $session_id, $class_id, $options);
    $mode = (string) ($ctx['mode'] ?? 'master_settings');
    $rank_style = (string) ($ctx['rank_style'] ?? 'competition');

    $students = array_values($students);
    usort($students, static fn(array $a, array $b): int => rc_merit_compare_students($a, $b, $ctx));

    $merit_map = [];
    $count = count($students);
    $dense_rank = 1;
    for ($i = 0; $i < $count; $i++) {
        $sid = $students[$i]['id'];
        if ($mode === 'unique_roll') {
            $merit_map[$sid] = (string) ($i + 1);
            continue;
        }
        $is_tied = ($i > 0) && rc_students_tied_for_mode($students[$i - 1], $students[$i], $mode, $ctx);
        if ($rank_style === 'dense') {
            if ($i > 0 && !$is_tied) {
                $dense_rank++;
            }
            $merit_map[$sid] = (string) $dense_rank;
        } else {
            if ($is_tied) {
                $merit_map[$sid] = $merit_map[$students[$i - 1]['id']];
            } else {
                $merit_map[$sid] = (string) ($i + 1);
            }
        }
    }
    return $merit_map;
}
}

// =========================================================================
// Final / Aggregated Result — একাধিক Exam Term (যেমন Half Yearly + Annual)
// মিলিয়ে একটা চূড়ান্ত Yearly রেজাল্ট বের করা। Master Settings > Result Templates
// Settings > "Aggregate Result Type"-এ ৪টা ভিন্ন হিসাব-পদ্ধতি আছে — এই ফাংশন
// প্রতিটা টাইপের জন্য সত্যিকারের আলাদা গণনা করে:
//   Terms Wise Percentage           → প্রতি Term-এর % বের করে, সেই %-গুলোর গড়
//   Terms Wise Average               → প্রতি Term-এর প্রাপ্ত Total মার্কের গড়
//   Terms & Subjects Wise Average    → প্রতি Subject আলাদাভাবে সব Term মিলিয়ে গড় করে যোগ
//   Terms, Subjects & Part Wise Average → প্রতি Subject-এর প্রতিটা Part আলাদাভাবে
//                                          সব Term মিলিয়ে গড় করে, তারপর যোগ
// এই ৪টা হিসাব একই তখনই মিলে যায় যখন সবগুলো Term-এ Subject/Part/Full-Mark
// স্ট্রাকচার হুবহু এক — বাস্তবে Half Yearly ও Annual-এর স্ট্রাকচার আলাদা হলে
// (নতুন Subject যোগ, আলাদা Full Mark, আলাদা Part) ফলাফলও আলাদা হবে।
// =========================================================================

if (!function_exists('rc_aggregate_terms_result')) {
function rc_aggregate_terms_result(PDO $pdo, int $student_id, array $term_ids, int $class_id, string $aggregate_type, array $grade_bands, int $pick_group_id = 0): array
{
    // শতকরা (Percentage) ওয়েট মডেল ১-৪ — নিচে আলাদা ফাংশনে হিসাব হয় (আগের ৪টা গড়-ভিত্তিক পদ্ধতি অপরিবর্তিত)
    if (rc_pct_is_model($aggregate_type)) {
        return rc_aggregate_pct_model($pdo, $student_id, $term_ids, $class_id, $aggregate_type, $grade_bands, $pick_group_id);
    }
    $per_term = [];
    // subject_id => ['name'=>, 'entries'=>[ ['obtained'=>,'full'=>,'parts'=>[part_id=>['obtained'=>,'full'=>,'name'=>]]] , ... ] ]
    $subject_union = [];

    foreach ($term_ids as $term_id) {
        // শাখা অনুযায়ী সাবজেক্ট; আরবি সাবজেক্ট মূল Total/GPA-তে ধরা হয় না (আলাদা ব্লকে দেখানো হয়)
        $defs = rc_split_defs(rc_get_subject_defs($pdo, $class_id, $term_id, 0, rc_student_group_id($pdo, $student_id)))[0];
        if (!$defs) { continue; }
        $subject_ids = array_keys($defs);
        $in_subj = implode(',', array_fill(0, count($subject_ids), '?'));

        $mk = $pdo->prepare("SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND student_id = ? AND subject_id IN ($in_subj)");
        $mk->execute(array_merge([$term_id, $student_id], $subject_ids));
        $marks_map = [];
        foreach ($mk->fetchAll() as $r) { $marks_map[$r['subject_id']][$r['part_id']] = $r['marks_obtained']; }

        $at = $pdo->prepare("SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND student_id = ? AND subject_id IN ($in_subj)");
        $at->execute(array_merge([$term_id, $student_id], $subject_ids));
        $att_map = [];
        foreach ($at->fetchAll() as $r) { $att_map[$r['subject_id']][$r['part_id']] = $r['status']; }

        $prep_agg = rc_apply_term_monthly_and_composition(
            $pdo,
            $class_id,
            (int) $term_id,
            0,
            $defs,
            [$student_id => $marks_map],
            [$student_id => $att_map],
            [$student_id]
        );
        $defs      = $prep_agg['defs'];
        $marks_map = $prep_agg['marks'][$student_id] ?? [];
        $att_map   = $prep_agg['att'][$student_id] ?? [];

        $res = rc_student_result($defs, $marks_map, $att_map, $grade_bands, rc_excluded_subjects($pdo, $defs, (int) $term_id, (int) $student_id));

        $per_term[$term_id] = [
            'obtained_total' => $res['obtained_total'], 'full_total' => $res['full_total'],
            'percentage' => $res['percentage'], 'fail' => $res['overall_fail'],
            'opt_gpa_add' => $res['optional_gpa_add'] ?? 0.0,
        ];

        $sr_map = array_column($res['subject_rows'], null, 'subject_id');
        foreach ($defs as $sid => $def) {
            $sr = $sr_map[$sid] ?? null;
            if ($sr === null) { continue; } // Group-এর নয় / Not Eligible
            if (!empty($sr['not_taken'])) { continue; } // এই Term-এ Optional subject নেয়নি
            if (!isset($subject_union[$sid])) { $subject_union[$sid] = ['name' => $def['name'], 'entries' => [], 'optional' => !empty($sr['optional'])]; }
            $part_entries = [];
            foreach ($def['parts'] as $pid => $pinfo) {
                $pmark = $marks_map[$sid][$pid] ?? null;
                $pabsent = ($att_map[$sid][$pid] ?? 'Present') === 'Absent';
                $part_entries[$pid] = ['obtained' => $pabsent ? 0 : (float) ($pmark ?? 0), 'full' => (float) $pinfo['full_mark_exam']];
            }
            $subject_union[$sid]['entries'][] = ['obtained' => $sr['obtained'], 'full' => $sr['full'], 'parts' => $part_entries];
        }
    }

    if (!$per_term) {
        return ['per_term' => [], 'subject_breakdown' => [], 'final_obtained' => 0, 'final_full' => 0, 'final_percentage' => 0, 'final_gl' => 'F', 'final_gpa' => 0.0, 'final_fail' => true];
    }

    // সব সময় Subject-ভিত্তিক গড় করে ব্রেকডাউন টেবিল দেখানো হয় (c/d-এর হিসাব, ডিসপ্লের জন্য) —
    // চূড়ান্ত Total/% নিচে aggregate_type অনুযায়ী ভিন্নভাবে বের হবে
    $subject_breakdown = [];
    foreach ($subject_union as $sid => $s) {
        $sum_obt = 0.0; $sum_full = 0.0;
        foreach ($s['entries'] as $e) { $sum_obt += $e['obtained']; $sum_full += $e['full']; }
        $n = count($s['entries']);
        $subject_breakdown[$sid] = [
            'name' => $s['name'],
            'optional' => !empty($s['optional']),
            'avg_obtained' => $n > 0 ? $sum_obt / $n : 0,
            'avg_full' => $n > 0 ? $sum_full / $n : 0,
        ];
    }

    $any_term_fail = false;
    foreach ($per_term as $pt) { if ($pt['fail']) { $any_term_fail = true; break; } }

    $final_obtained = 0.0; $final_full = 0.0; $final_percentage = 0.0;

    if ($aggregate_type === 'Terms Wise Percentage') {
        $sum_pct = 0.0;
        foreach ($per_term as $pt) { $sum_pct += $pt['percentage']; }
        $final_percentage = $sum_pct / count($per_term);
        // ডিসপ্লের জন্য Total/Full-ও দেখানো হয় (Full = Term-গুলোর Full-এর গড়, Obtained = % থেকে reverse হিসাব)
        $sum_full = 0.0;
        foreach ($per_term as $pt) { $sum_full += $pt['full_total']; }
        $final_full = $sum_full / count($per_term);
        $final_obtained = ($final_percentage / 100) * $final_full;
    } elseif ($aggregate_type === 'Terms Wise Average') {
        $sum_obt = 0.0; $sum_full = 0.0;
        foreach ($per_term as $pt) { $sum_obt += $pt['obtained_total']; $sum_full += $pt['full_total']; }
        $final_obtained = $sum_obt / count($per_term);
        $final_full = $sum_full / count($per_term);
        $final_percentage = $final_full > 0 ? ($final_obtained / $final_full) * 100 : 0;
    } elseif ($aggregate_type === 'Terms & Subjects Wise Average') {
        foreach ($subject_breakdown as $sb) { if (!empty($sb['optional'])) continue; $final_obtained += $sb['avg_obtained']; $final_full += $sb['avg_full']; }
        $final_percentage = $final_full > 0 ? ($final_obtained / $final_full) * 100 : 0;
    } else { // 'Terms, Subjects & Part Wise Average'
        foreach ($subject_union as $sid => $s) {
            if (!empty($s['optional'])) continue; // Optional subject-এর মার্ক Total-এ যোগ হয় না
            // প্রতিটা Part আলাদাভাবে যত টার্মে এই Subject+Part পাওয়া গেছে তার গড়
            $part_sums = []; // part_id => ['obt'=>, 'full'=>, 'n'=>]
            foreach ($s['entries'] as $e) {
                foreach ($e['parts'] as $pid => $p) {
                    if (!isset($part_sums[$pid])) { $part_sums[$pid] = ['obt' => 0.0, 'full' => 0.0, 'n' => 0]; }
                    $part_sums[$pid]['obt']  += $p['obtained'];
                    $part_sums[$pid]['full'] += $p['full'];
                    $part_sums[$pid]['n']++;
                }
            }
            foreach ($part_sums as $ps) {
                $final_obtained += $ps['n'] > 0 ? $ps['obt'] / $ps['n'] : 0;
                $final_full     += $ps['n'] > 0 ? $ps['full'] / $ps['n'] : 0;
            }
        }
        $final_percentage = $final_full > 0 ? ($final_obtained / $final_full) * 100 : 0;
    }

    $final_gl = 'F'; $final_gpa = 0.00; $final_fail = $any_term_fail;
    if (!$final_fail) {
        $mb = rc_match_grade_band($final_percentage, $grade_bands);
        if ($mb) {
            $final_gl = $mb['grade_letter'];
            $final_gpa = (float) $mb['gpa'];
        }
        if ($final_gl === 'F') { $final_fail = true; }
    }
    if (!$final_fail) {
        // Optional subject-এর GPA বোনাস — Term-গুলোর গড়
        $sum_add = 0.0;
        foreach ($per_term as $pt) { $sum_add += (float) ($pt['opt_gpa_add'] ?? 0); }
        [$final_gpa, $final_gl] = array_slice(rc_apply_optional_bonus($final_gpa, $sum_add / count($per_term), $grade_bands, $final_gl, ''), 0, 2);
    }

    return [
        'per_term' => $per_term,
        'subject_breakdown' => $subject_breakdown,
        'final_obtained' => $final_obtained,
        'final_full' => $final_full,
        'final_percentage' => $final_percentage,
        'final_gl' => $final_gl,
        'final_gpa' => $final_gpa,
        'final_fail' => $final_fail,
    ];
}
}

// =========================================================================
// শতকরা (Percentage) ওয়েট মডেল ১-৪ ও গড় মডেল — Master Settings > Result Templates >
// "Aggregate Result Type"-এর অপশন। ওয়েট/কাঠামো এখন Exam Terms পেজে টার্ম বানানোর সময়ই দেওয়া হয়:
//   * Main টার্ম  = parent_term_id ফাঁকা। ১ম টার্ম, ২য় টার্ম, ফাইনাল ইত্যাদি
//   * Sub টার্ম   = parent_term_id = কোনো Main টার্মের id। মাসিক / ক্লাস টেস্ট
//   * weight_pct  = Main-এর ক্ষেত্রে "মোটে ওয়েট %", Sub-এর ক্ষেত্রে "Main-এর ভেতরে ওয়েট %"
// Main টার্মের নিজের পরীক্ষার ওয়েট = ১০০ − তার সব Sub-এর ওয়েটের যোগফল (অটো)।
//   মডেল ১ (flat)       : সব Main; ফাইনাল% = Σ (ওয়েট × পরীক্ষার%) ÷ ১০০ ; ওয়েটের যোগফল ১০০ (Sub ধরা হয় না)
//   মডেল ২ (nested)     : প্রতিটা Main = একটা গ্রুপ (নিজের পরীক্ষা + Sub-গুলো), গ্রুপের ভেতরের ওয়েট অনুযায়ী মিলিত %;
//                          ফাইনাল% = Σ (Main-এর মোটে ওয়েট × গ্রুপ%) ÷ ১০০ ; Main ওয়েটের যোগফল ১০০
//   মডেল ৩ (standalone) : প্রতিটা Main আলাদা রেজাল্ট (Main + Sub-এর ভেতরের ওয়েট), অন্য Main-এর সাথে যোগ হয় না
//   মডেল ৪ (flat)       : মডেল ১-এর মতোই — সব পরীক্ষা (সাময়িক/মাসিক) Main, প্রত্যেকে সরাসরি মোট ওয়েট পায়
//   গড় মডেল (avg_group): "Aggregated Result = YES" Main + তার Sub-দের নম্বরের সাধারণ গড় = গ্রুপ; গ্রুপগুলোর গড় = ফাইনাল
// অনুপস্থিত / মার্ক এন্ট্রি নেই / সাবজেক্ট অ্যাসাইন নেই = সেই পরীক্ষা ০ ধরা হয় (ওয়েট পুনর্বণ্টন হয় না)।
// =========================================================================

if (!function_exists('rc_pct_models')) {
function rc_pct_models(): array
{
    return [
        'Percentage Model 1' => ['type' => 'flat'],
        'Percentage Model 2' => ['type' => 'nested'],
        'Percentage Model 3' => ['type' => 'standalone'],
        'Percentage Model 4' => ['type' => 'flat'],
        'Average Model 1'    => ['type' => 'avg_group'],
        'Custom Model'       => ['type' => 'standalone'],
    ];
}
}

// Exam Terms পেজ ইত্যাদিতে দেখানোর ছোট নাম
if (!function_exists('rc_pct_model_label')) {
function rc_pct_model_label(string $key): string
{
    $l = [
        'Percentage Model 1' => 'শতকরা মডেল ১ — টার্ম ওয়েট',
        'Custom Model'       => 'কাস্টম মডেল — নিজের মতো ক্লাস ও % ওয়েট বিল্ডার',
        'Percentage Model 2' => 'শতকরা মডেল ২ — মাসিক + টার্ম মিলিত, তারপর টার্ম ওয়েট',
        'Percentage Model 3' => 'শতকরা মডেল ৩ — প্রতি টার্ম আলাদা রেজাল্ট',
        'Percentage Model 4' => 'শতকরা মডেল ৪ — সব পরীক্ষার সরাসরি ওয়েট',
        'Average Model 1'    => 'গড় মডেল — মাসিক + টার্ম গড়',
    ];
    return $l[$key] ?? $key;
}
}

if (!function_exists('rc_pct_is_model')) {
function rc_pct_is_model(string $t): bool
{
    return isset(rc_pct_models()[$t]);
}
}

// exam_terms-এ Main/Sub কাঠামো ও ওয়েটের কলাম — না থাকলে নিজে যোগ হয় (পুরনো ইনস্টলেশনেও)
if (!function_exists('rc_pct_ensure_term_columns')) {
function rc_pct_ensure_term_columns(PDO $pdo): void
{
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM exam_terms")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('parent_term_id', $cols, true)) {
            $pdo->exec("ALTER TABLE exam_terms ADD COLUMN parent_term_id INT NULL DEFAULT NULL");
        }
        if (!in_array('weight_pct', $cols, true)) {
            $pdo->exec("ALTER TABLE exam_terms ADD COLUMN weight_pct DECIMAL(6,2) NULL DEFAULT NULL");
        }
    } catch (Throwable $e) { /* পরের রিকোয়েস্টে আবার চেষ্টা হবে */ $done = false; }
}
}

if (!function_exists('rc_pct_fmt')) {
function rc_pct_fmt($n): string
{
    return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
}
}

// এই সেশনের Exam Term-এর Main/Sub কাঠামো থেকে মডেলের গ্রুপ-কনফিগ বানানো ও যাচাই।
// ফেরত: ['groups' => [ ['id','name','weight','items'=>[['term_id','weight'],..]],.. ], 'errors' => [..], 'warnings' => [..], 'names' => [id => নাম]]
// errors খালি না হলে কনফিগ ব্যবহারযোগ্য নয় (rc_pct_load_config তখন খালি ফেরত দেয়)।
if (!function_exists('rc_pct_structure')) {
function rc_pct_structure(PDO $pdo, int $session_id, string $model_key): array
{
    $out = ['groups' => [], 'errors' => [], 'warnings' => [], 'names' => []];
    $m = rc_pct_models()[$model_key] ?? null;
    if (!$m || $session_id <= 0) { $out['errors'][] = 'Session বা মডেল ঠিক নেই।'; return $out; }
    $type = $m['type'];
    rc_pct_ensure_term_columns($pdo);

    $q = $pdo->prepare("SELECT id, term_name, rank, parent_term_id, weight_pct, is_aggregated_result FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
    $q->execute([$session_id]);
    $mains = []; $subs = []; $by_id = [];
    foreach ($q->fetchAll() as $r) { $by_id[(int) $r['id']] = $r; $out['names'][(int) $r['id']] = $r['term_name']; }
    foreach ($by_id as $id => $r) {
        $pid = (int) ($r['parent_term_id'] ?? 0);
        if ($pid > 0 && isset($by_id[$pid]) && (int) ($by_id[$pid]['parent_term_id'] ?? 0) === 0) { $subs[$pid][] = $r; }
        elseif ($pid > 0) { $out['warnings'][] = '"' . $r['term_name'] . '" Sub টার্মের Main টার্ম পাওয়া যায়নি (Inactive বা মুছে গেছে) — এটা ধরা হয়নি।'; }
        else { $mains[$id] = $r; }
    }
    if (!$mains) { $out['errors'][] = 'এই সেশনে কোনো সক্রিয় Main টার্ম নেই।'; return $out; }

    $wt = fn($r) => $r['weight_pct'] === null || $r['weight_pct'] === '' ? 0.0 : round((float) $r['weight_pct'], 2);
    $eps = 0.011;
    $sub_total = 0; foreach ($subs as $list) { $sub_total += count($list); }

    if ($type === 'flat') {
        $items = []; $sum = 0.0;
        foreach ($mains as $id => $r) {
            if ($wt($r) > 0) { $items[] = ['term_id' => $id, 'weight' => $wt($r)]; $sum += $wt($r); }
            else { $out['warnings'][] = '"' . $r['term_name'] . '"-এ মোটে ওয়েট নেই — ফাইনাল ফলাফলে ধরা হবে না।'; }
        }
        if ($sub_total > 0) { $out['warnings'][] = 'এই মডেলে সব পরীক্ষা Main হিসেবেই ধরা হয় — ' . $sub_total . 'টা Sub টার্ম হিসাবে আসবে না।'; }
        if (!$items) { $out['errors'][] = 'কোনো Main টার্মে ওয়েট দেওয়া হয়নি।'; }
        elseif (abs($sum - 100) > $eps) { $out['errors'][] = 'সব Main টার্মের মোটে ওয়েটের যোগফল এখন ' . rc_pct_fmt($sum) . '% — ঠিক ১০০% হতে হবে।'; }
        $out['groups'] = [['id' => 0, 'name' => 'টার্ম', 'weight' => 100.0, 'items' => $items]];
        return $out;
    }

    if ($type === 'avg_group') {
        foreach ($mains as $id => $r) {
            if ((int) $r['is_aggregated_result'] !== 1) { $out['warnings'][] = '"' . $r['term_name'] . '"-এ Aggregated Result = NO — গড়ে ধরা হবে না।'; continue; }
            $items = [['term_id' => $id, 'weight' => 0.0]];
            foreach ($subs[$id] ?? [] as $sr) { $items[] = ['term_id' => (int) $sr['id'], 'weight' => 0.0]; }
            $out['groups'][] = ['id' => $id, 'name' => $r['term_name'], 'weight' => 0.0, 'items' => $items];
        }
        if (!$out['groups']) { $out['errors'][] = 'Aggregated Result = YES করা কোনো Main টার্ম নেই।'; }
        return $out;
    }

    // nested / standalone: প্রতিটা Main = একটা গ্রুপ (নিজের পরীক্ষা + Sub)
    $gw_sum = 0.0; $n_groups = 0;
    foreach ($mains as $id => $r) {
        $include = $type === 'standalone' ? true : ($wt($r) > 0);
        if (!$include) { $out['warnings'][] = '"' . $r['term_name'] . '"-এ মোটে ওয়েট নেই — ফাইনাল ফলাফলে (ও এর Sub-গুলো) ধরা হবে না।'; continue; }
        $items = []; $sub_sum = 0.0; $bad = false;
        foreach ($subs[$id] ?? [] as $sr) {
            if ($wt($sr) <= 0) { $out['errors'][] = '"' . $sr['term_name'] . '" Sub টার্মের (প্যারেন্ট: ' . $r['term_name'] . ') ভেতরের ওয়েট দেওয়া হয়নি।'; $bad = true; continue; }
            $items[] = ['term_id' => (int) $sr['id'], 'weight' => $wt($sr)]; $sub_sum += $wt($sr);
        }
        if ($sub_sum > 100 + $eps) { $out['errors'][] = '"' . $r['term_name'] . '"-এর Sub টার্মগুলোর ওয়েটের যোগফল ' . rc_pct_fmt($sub_sum) . '% — ১০০%-এর বেশি হতে পারবে না।'; }
        $own = round(100 - $sub_sum, 2);
        if ($own > $eps) { array_unshift($items, ['term_id' => $id, 'weight' => $own]); }
        $out['groups'][] = ['id' => $id, 'name' => $r['term_name'], 'weight' => $type === 'nested' ? $wt($r) : 0.0, 'items' => $items];
        $gw_sum += $wt($r); $n_groups++;
    }
    if (!$n_groups) { $out['errors'][] = $type === 'nested' ? 'কোনো Main টার্মে মোটে ওয়েট দেওয়া হয়নি।' : 'কোনো Main টার্ম পাওয়া যায়নি।'; }
    elseif ($type === 'nested' && abs($gw_sum - 100) > $eps) { $out['errors'][] = 'সব Main টার্মের মোটে ওয়েটের যোগফল এখন ' . rc_pct_fmt($gw_sum) . '% — ঠিক ১০০% হতে হবে।'; }
    return $out;
}
}

// হিসাবের জন্য ব্যবহারযোগ্য গ্রুপ-কনফিগ (কাঠামোতে ভুল থাকলে খালি — তখন রেজাল্ট বের হয় না)
if (!function_exists('rc_pct_load_config')) {
function rc_pct_load_config(PDO $pdo, int $session_id, string $model_key): array
{
    $s = rc_pct_structure($pdo, $session_id, $model_key);
    return $s['errors'] ? [] : $s['groups'];
}
}

if (!function_exists('rc_pct_config_term_ids')) {
function rc_pct_config_term_ids(array $groups): array
{
    $ids = [];
    foreach ($groups as $g) { foreach ($g['items'] as $i) { $ids[(int) $i['term_id']] = true; } }
    return array_keys($ids);
}
}

// কাঠামোর অবস্থা HTML (Exam Terms ও Master Settings-এ দেখানোর জন্য): ত্রুটি (লাল), নোট (হলুদ), আর ঠিক থাকলে গ্রুপ-সারাংশ (সবুজ)
if (!function_exists('rc_pct_structure_html')) {
function rc_pct_structure_html(array $st, string $model_key): string
{
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $type = rc_pct_models()[$model_key]['type'] ?? 'flat';
    $h = '';
    if ($st['errors']) {
        $h .= '<div class="alert alert-danger py-2 small mb-2"><strong>⚠ ওয়েট/কাঠামো এখনো ঠিক হয়নি:</strong><ul class="mb-0">';
        foreach ($st['errors'] as $x) { $h .= '<li>' . $e($x) . '</li>'; }
        $h .= '</ul></div>';
    } else {
        $h .= '<div class="alert alert-success py-2 small mb-2"><strong>✔ কাঠামো ঠিক আছে।</strong><ul class="mb-0">';
        foreach ($st['groups'] as $g) {
            $parts = [];
            foreach ($g['items'] as $i) {
                $nm = $st['names'][$i['term_id']] ?? ('#' . $i['term_id']);
                $parts[] = $type === 'avg_group' ? $e($nm) : $e($nm) . ' ' . rc_pct_fmt($i['weight']) . '%';
            }
            if ($type === 'flat') { $h .= '<li>' . implode(' + ', $parts) . ' = ১০০%</li>'; }
            elseif ($type === 'nested') { $h .= '<li><strong>' . $e($g['name']) . '</strong> (মোটে ' . rc_pct_fmt($g['weight']) . '%): ' . implode(', ', $parts) . '</li>'; }
            elseif ($type === 'standalone') { $h .= '<li><strong>' . $e($g['name']) . '</strong> (আলাদা রেজাল্ট): ' . implode(', ', $parts) . '</li>'; }
            else { $h .= '<li><strong>' . $e($g['name']) . '</strong> গ্রুপ: ' . implode(' + ', $parts) . ' এর গড়</li>'; }
        }
        $h .= '</ul></div>';
    }
    if ($st['warnings']) {
        $h .= '<div class="alert alert-warning py-2 small mb-2"><ul class="mb-0">';
        foreach ($st['warnings'] as $x) { $h .= '<li>' . $e($x) . '</li>'; }
        $h .= '</ul></div>';
    }
    return $h;
}
}

// Exam Terms তালিকার ক্রম: Main (rank অনুযায়ী) → তার Sub-গুলো (rank অনুযায়ী, ইনডেন্ট)। ফিল্টারে প্যারেন্ট বাদ পড়লে Sub শেষে আলাদা।
// প্রতিটা সারিতে 'depth' (0 = Main, 1 = Sub) যোগ হয়।
if (!function_exists('rc_term_tree_order')) {
function rc_term_tree_order(array $rows): array
{
    $ids = []; foreach ($rows as $r) { $ids[(int) $r['id']] = true; }
    $subs = []; $mains = []; $orphans = [];
    foreach ($rows as $r) {
        $pid = (int) ($r['parent_term_id'] ?? 0);
        if ($pid > 0 && isset($ids[$pid])) { $subs[$pid][] = $r; }
        elseif ($pid > 0) { $orphans[] = $r; }
        else { $mains[] = $r; }
    }
    $out = [];
    foreach ($mains as $r) {
        $r['depth'] = 0; $out[] = $r;
        foreach ($subs[(int) $r['id']] ?? [] as $s) { $s['depth'] = 1; $out[] = $s; }
    }
    foreach ($orphans as $r) { $r['depth'] = 1; $out[] = $r; }
    return $out;
}
}

// তালিকার "Type / Weight" ঘরের HTML
if (!function_exists('rc_term_weight_cell_html')) {
function rc_term_weight_cell_html(array $row, array $names, string $model_type): string
{
    $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $w = ($row['weight_pct'] ?? null) === null || $row['weight_pct'] === '' ? null : rc_pct_fmt($row['weight_pct']);
    $fw = ($row['formative_weight_pct'] ?? null) === null || $row['formative_weight_pct'] === '' ? null : rc_pct_fmt($row['formative_weight_pct']);
    $pid = (int) ($row['parent_term_id'] ?? 0);
    if ($pid > 0) {
        $h = '<span class="badge bg-info text-dark">Sub</span> <span class="small text-muted">' . $e($names[$pid] ?? '?') . '-এর</span>';
        if ($w !== null || in_array($model_type, ['nested', 'standalone'], true)) {
            $h .= ' ' . ($w !== null ? '<strong>ভেতরে ' . $e($w) . '%</strong>' : '<span class="text-danger small">ওয়েট নেই</span>');
        }
        return $h;
    }
    $h = '<span class="badge bg-primary">Main</span>';
    if (in_array($model_type, ['flat', 'nested'], true)) { $h .= ' ' . ($w !== null ? '<strong>মোটে ' . $e($w) . '%</strong>' : '<span class="text-muted small">ওয়েট নেই</span>'); }
    if ($fw !== null && (float) $fw > 0) { $h .= ' <span class="badge bg-secondary">Formative ' . $e($fw) . '%</span>'; }
    return $h;
}
}

// শুদ্ধ হিসাব (ডাটাবেস ছাড়া)। $pct_by_term = [term_id => %]। ফেরত: ['total' => ফাইনাল %, 'group_pct' => [group_id => মান]]
// flat-এ group_pct = ঐ গ্রুপ থেকে মোটে যত পয়েন্ট যোগ হলো; nested/standalone-এ গ্রুপের নিজের %।
// standalone-এ $pick_group_id যে গ্রুপের (না পেলে শেষ গ্রুপ) রেজাল্টই 'total'।
if (!function_exists('rc_pct_compute')) {
function rc_pct_compute(string $model_key, array $groups, array $pct_by_term, int $pick_group_id = 0): array
{
    $type = rc_pct_models()[$model_key]['type'] ?? 'flat';
    $group_pct = []; $total = 0.0;
    $standalone_val = null; // standalone-এ বেছে নেওয়া গ্রুপের মান (না পেলে শেষ গ্রুপের)
    foreach ($groups as $gi => $g) {
        $gid = $g['id'] ?? $gi;
        $sum = 0.0;
        foreach ($g['items'] as $it) { $sum += (float) $it['weight'] * (float) ($pct_by_term[$it['term_id']] ?? 0); }
        $val = $sum / 100.0;
        $group_pct[$gid] = $val;
        if ($type === 'flat') { $total += $val; }
        elseif ($type === 'nested') { $total += ((float) $g['weight']) * $val / 100.0; }
        else {
            if ($pick_group_id > 0 && (int) $gid === $pick_group_id) { $standalone_val = $val; $pick_group_id = -1; }
            elseif ($pick_group_id !== -1) { $standalone_val = $val; } // এখনো মিলেনি — আপাতত শেষ দেখা গ্রুপ
        }
    }
    if ($type === 'standalone') { $total = $standalone_val ?? 0.0; }
    return ['total' => $total, 'group_pct' => $group_pct];
}
}

// গড় মডেলের শুদ্ধ হিসাব: গ্রুপ = তার পরীক্ষাগুলোর নম্বরের সাধারণ গড় (মার্ক নেই/অনুপস্থিত পরীক্ষা = ০ নম্বর);
// ফাইনাল = গ্রুপগুলোর গড়। পূর্ণমানের গড়ও একইভাবে (যে পরীক্ষার পূর্ণমান জানা — অর্থাৎ Subject Assign আছে — শুধু সেগুলোর গড়)।
// $obt_by_term / $full_by_term = [term_id => মান]; ফেরত: obtained, full, group_obtained, group_full
if (!function_exists('rc_avg_group_compute')) {
function rc_avg_group_compute(array $groups, array $obt_by_term, array $full_by_term): array
{
    $g_obt = []; $g_full = []; $sum_o = 0.0; $sum_f = 0.0; $n = 0;
    foreach ($groups as $gi => $g) {
        $gid = $g['id'] ?? $gi;
        $cnt = count($g['items']);
        if ($cnt === 0) { continue; }
        $so = 0.0; $sf = 0.0; $nf = 0;
        foreach ($g['items'] as $it) {
            $tid = $it['term_id'];
            $so += (float) ($obt_by_term[$tid] ?? 0);
            if (isset($full_by_term[$tid])) { $sf += (float) $full_by_term[$tid]; $nf++; }
        }
        $g_obt[$gid] = $so / $cnt;
        $g_full[$gid] = $nf > 0 ? $sf / $nf : 0.0;
        $sum_o += $g_obt[$gid]; $sum_f += $g_full[$gid]; $n++;
    }
    return [
        'obtained' => $n ? $sum_o / $n : 0.0, 'full' => $n ? $sum_f / $n : 0.0,
        'group_obtained' => $g_obt, 'group_full' => $g_full,
    ];
}
}

if (!function_exists('rc_aggregate_pct_model')) {
function rc_aggregate_pct_model(PDO $pdo, int $student_id, array $term_ids, int $class_id, string $model_key, array $grade_bands, int $pick_group_id = 0): array
{
    $empty = [
        'per_term' => [], 'subject_breakdown' => [], 'final_obtained' => 0, 'final_full' => 0, 'final_percentage' => 0,
        'final_gl' => 'F', 'final_gpa' => 0.0, 'final_fail' => true, 'group_pct' => [], 'config_missing' => false,
    ];
    $term_ids = array_values(array_filter(array_map('intval', $term_ids)));
    if (!$term_ids) { return $empty; }

    $s = $pdo->prepare("SELECT session_id FROM exam_terms WHERE id = ?");
    $s->execute([$term_ids[0]]);
    $session_id = (int) $s->fetchColumn();
    $groups = $session_id ? rc_pct_load_config($pdo, $session_id, $model_key) : [];
    if (!$groups) { $empty['config_missing'] = true; return $empty; }

    // মডেল ৩-এ শুধু বেছে নেওয়া গ্রুপের (না পেলে শেষ গ্রুপের) পরীক্ষাগুলো লাগে
    $type = rc_pct_models()[$model_key]['type'];
    $active = $groups;
    if ($type === 'standalone') {
        $picked = null;
        foreach ($groups as $g) { $picked = $g; if ($g['id'] === $pick_group_id) { break; } }
        $active = [$picked];
        $pick_group_id = (int) $picked['id'];
    }
    $need = rc_pct_config_term_ids($active);

    $per_term = [];
    $subj = []; // subject_id => ['name','optional','pct'=>[term_id=>%],'full_sum','n']
    foreach ($need as $term_id) {
        $defs = rc_split_defs(rc_get_subject_defs($pdo, $class_id, $term_id, 0, rc_student_group_id($pdo, $student_id)))[0];
        if (!$defs) { continue; } // এই পরীক্ষায় Subject Assign নেই → ০% ধরা হবে
        $subject_ids = array_keys($defs);
        $in_subj = implode(',', array_fill(0, count($subject_ids), '?'));

        $mk = $pdo->prepare("SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND student_id = ? AND subject_id IN ($in_subj)");
        $mk->execute(array_merge([$term_id, $student_id], $subject_ids));
        $marks_map = [];
        foreach ($mk->fetchAll() as $r) { $marks_map[$r['subject_id']][$r['part_id']] = $r['marks_obtained']; }

        $at = $pdo->prepare("SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND student_id = ? AND subject_id IN ($in_subj)");
        $at->execute(array_merge([$term_id, $student_id], $subject_ids));
        $att_map = [];
        foreach ($at->fetchAll() as $r) { $att_map[$r['subject_id']][$r['part_id']] = $r['status']; }

        $prep_agg = rc_apply_term_monthly_and_composition(
            $pdo,
            $class_id,
            (int) $term_id,
            0,
            $defs,
            [$student_id => $marks_map],
            [$student_id => $att_map],
            [$student_id]
        );
        $defs      = $prep_agg['defs'];
        $marks_map = $prep_agg['marks'][$student_id] ?? [];
        $att_map   = $prep_agg['att'][$student_id] ?? [];

        $res = rc_student_result($defs, $marks_map, $att_map, $grade_bands, rc_excluded_subjects($pdo, $defs, (int) $term_id, (int) $student_id));
        $per_term[$term_id] = [
            'obtained_total' => $res['obtained_total'], 'full_total' => $res['full_total'],
            'percentage' => $res['percentage'], 'fail' => $res['overall_fail'],
            'opt_gpa_add' => $res['optional_gpa_add'] ?? 0.0,
        ];

        $sr_map = array_column($res['subject_rows'], null, 'subject_id');
        foreach ($defs as $sid => $def) {
            $sr = $sr_map[$sid] ?? null;
            if ($sr === null) { continue; } // Group-এর নয় / Not Eligible
            if (!empty($sr['not_taken'])) { continue; }
            if (!isset($subj[$sid])) { $subj[$sid] = ['name' => $def['name'], 'optional' => !empty($sr['optional']), 'pct' => [], 'obt' => [], 'full' => [], 'full_sum' => 0.0, 'n' => 0]; }
            $subj[$sid]['pct'][$term_id] = $sr['full'] > 0 ? ($sr['obtained'] / $sr['full']) * 100 : 0.0;
            $subj[$sid]['obt'][$term_id] = (float) $sr['obtained'];
            $subj[$sid]['full'][$term_id] = (float) $sr['full'];
            $subj[$sid]['full_sum'] += $sr['full'];
            $subj[$sid]['n']++;
        }
    }

    if (!$per_term) { $empty['group_pct'] = []; return $empty; }

    $pct_by_term = []; $opt_by_term = [];
    foreach ($need as $tid) {
        $pct_by_term[$tid] = isset($per_term[$tid]) ? $per_term[$tid]['percentage'] : 0.0; // অনুপস্থিত/ডেটা নেই = ০
        $opt_by_term[$tid] = isset($per_term[$tid]) ? (float) $per_term[$tid]['opt_gpa_add'] : 0.0;
    }
    $subject_breakdown = [];
    if ($type === 'avg_group') {
        // গড় মডেল: নম্বরের সাধারণ গড় (গ্রুপের গড় → গ্রুপগুলোর গড়); % = গড় প্রাপ্ত ÷ গড় পূর্ণমান
        $obt_by_term = []; $full_by_term = [];
        foreach ($per_term as $tid => $pt) { $obt_by_term[$tid] = (float) $pt['obtained_total']; $full_by_term[$tid] = (float) $pt['full_total']; }
        $calc_a = rc_avg_group_compute($active, $obt_by_term, $full_by_term);
        $final_obtained = $calc_a['obtained']; $final_full = $calc_a['full'];
        $final_percentage = $final_full > 0 ? ($final_obtained / $final_full) * 100 : 0.0;
        $calc = ['group_pct' => $calc_a['group_obtained']];
        foreach ($subj as $sid => $sb) {
            $sc = rc_avg_group_compute($active, $sb['obt'], $sb['full']);
            $subject_breakdown[$sid] = ['name' => $sb['name'], 'optional' => $sb['optional'], 'avg_obtained' => $sc['obtained'], 'avg_full' => $sc['full']];
        }
    } else {
        $calc = rc_pct_compute($model_key, $active, $pct_by_term, $pick_group_id);
        $final_percentage = $calc['total'];
        foreach ($subj as $sid => $sb) {
            $sp = [];
            foreach ($need as $tid) { $sp[$tid] = $sb['pct'][$tid] ?? 0.0; }
            $sc = rc_pct_compute($model_key, $active, $sp, $pick_group_id)['total'];
            $avg_full = $sb['n'] > 0 ? $sb['full_sum'] / $sb['n'] : 0.0;
            $subject_breakdown[$sid] = [
                'name' => $sb['name'], 'optional' => $sb['optional'],
                'avg_obtained' => ($sc / 100) * $avg_full, 'avg_full' => $avg_full,
            ];
        }
        $sum_full = 0.0;
        foreach ($per_term as $pt) { $sum_full += $pt['full_total']; }
        $final_full = $sum_full / count($per_term);
        $final_obtained = ($final_percentage / 100) * $final_full;
    }

    // ফেল = ফাইনাল %-এর Grade Point সেটিংসে পাস গ্রেড না পড়লে (মাসিক/ক্লাস টেস্টে আলাদা ফেল ধরা হয় না)
    $final_gl = 'F'; $final_gpa = 0.00; $final_fail = false;
    $matched = rc_match_grade_band($final_percentage, $grade_bands);
    if ($matched) {
        $final_gl = $matched['grade_letter']; $final_gpa = (float) $matched['gpa'];
    }
    if ($final_gl === 'F') { $final_fail = true; }
    if (!$final_fail) {
        $opt_add = $type === 'avg_group'
            ? rc_avg_group_compute($active, $opt_by_term, [])['obtained']
            : rc_pct_compute($model_key, $active, $opt_by_term, $pick_group_id)['total'];
        [$final_gpa, $final_gl] = array_slice(rc_apply_optional_bonus($final_gpa, $opt_add, $grade_bands, $final_gl, ''), 0, 2);
    }

    return [
        'per_term' => $per_term,
        'subject_breakdown' => $subject_breakdown,
        'final_obtained' => $final_obtained,
        'final_full' => $final_full,
        'final_percentage' => $final_percentage,
        'final_gl' => $final_gl,
        'final_gpa' => $final_gpa,
        'final_fail' => $final_fail,
        'group_pct' => $calc['group_pct'],
        'config_missing' => false,
    ];
}
}

if (!function_exists('rc_lock_branch_id')) {
function rc_lock_branch_id(): int
{
    require_once __DIR__ . '/branch_scope.php';
    return function_exists('branch_current_id') ? (int) (branch_current_id() ?? 0) : 0;
}
}

if (!function_exists('rc_lock_ensure_tables')) {
function rc_lock_ensure_tables(PDO $pdo): void
{
    if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'rc_lock_tables')) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS result_locks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            branch_id INT NOT NULL DEFAULT 0,
            class_id INT NOT NULL,
            term_id INT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'Unlocked',
            auto_lock_date DATE NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_lock (session_id, branch_id, class_id, term_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS result_lock_audit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            branch_id INT NOT NULL DEFAULT 0,
            class_id INT NOT NULL,
            term_id INT NOT NULL,
            action VARCHAR(20) NOT NULL,
            acted_by VARCHAR(100) NULL,
            acted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_lookup (session_id, class_id, term_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    if (!$pdo->query("SHOW COLUMNS FROM result_locks LIKE 'auto_lock_date'")->fetch()) {
        $pdo->exec("ALTER TABLE result_locks ADD COLUMN auto_lock_date DATE NULL AFTER status");
    }
    if (!$pdo->query("SHOW COLUMNS FROM result_locks LIKE 'branch_id'")->fetch()) {
        $pdo->exec("ALTER TABLE result_locks ADD COLUMN branch_id INT NOT NULL DEFAULT 0 AFTER session_id");
    }
    if (!$pdo->query("SHOW COLUMNS FROM result_lock_audit LIKE 'branch_id'")->fetch()) {
        $pdo->exec("ALTER TABLE result_lock_audit ADD COLUMN branch_id INT NOT NULL DEFAULT 0 AFTER session_id");
    }
    try {
        $old_idx = $pdo->query("SHOW INDEX FROM result_locks WHERE Key_name = 'uniq_lock'")->fetchAll();
        if ($old_idx && !in_array('branch_id', array_column($old_idx, 'Column_name'), true)) {
            $pdo->exec("ALTER TABLE result_locks DROP INDEX uniq_lock, ADD UNIQUE KEY uniq_lock (session_id, branch_id, class_id, term_id)");
        }
    } catch (Throwable $e) {}
}
}

if (!function_exists('rc_apply_auto_locks')) {
function rc_apply_auto_locks(PDO $pdo, int $session_id = 0, int $class_id = 0, int $term_id = 0): void
{
    rc_lock_ensure_tables($pdo);
    $bid = rc_lock_branch_id();
    $sql = "SELECT id, session_id, branch_id, class_id, term_id FROM result_locks
            WHERE status <> 'Locked' AND auto_lock_date IS NOT NULL AND auto_lock_date < ?";
    $params = [date('Y-m-d')];
    if ($session_id > 0) { $sql .= " AND session_id = ?"; $params[] = $session_id; }
    if ($class_id > 0)   { $sql .= " AND class_id = ?";   $params[] = $class_id; }
    if ($term_id > 0)    { $sql .= " AND term_id = ?";    $params[] = $term_id; }
    if ($bid > 0) {
        $sql .= " AND (branch_id = ? OR branch_id = 0)";
        $params[] = $bid;
    } else {
        $sql .= " AND branch_id = 0";
    }
    $q = $pdo->prepare($sql);
    $q->execute($params);
    $due = $q->fetchAll();
    if (!$due) { return; }
    $up  = $pdo->prepare("UPDATE result_locks SET status = 'Locked' WHERE id = ? AND status <> 'Locked'");
    $log = $pdo->prepare("INSERT INTO result_lock_audit (session_id, branch_id, class_id, term_id, action, acted_by) VALUES (?, ?, ?, ?, 'Auto Locked', 'system')");
    foreach ($due as $r) {
        $up->execute([$r['id']]);
        if ($up->rowCount() > 0) { $log->execute([$r['session_id'], (int) ($r['branch_id'] ?? 0), $r['class_id'], $r['term_id']]); }
    }
}
}

if (!function_exists('rc_is_result_locked')) {
function rc_is_result_locked(PDO $pdo, int $session_id, int $class_id, int $term_id): bool
{
    rc_lock_ensure_tables($pdo);
    rc_apply_auto_locks($pdo, $session_id, $class_id, $term_id);
    $bid = rc_lock_branch_id();
    if ($bid > 0) {
        $stmt = $pdo->prepare("SELECT status FROM result_locks WHERE session_id = ? AND class_id = ? AND term_id = ? AND branch_id IN (?, 0) ORDER BY (status = 'Locked') DESC LIMIT 1");
        $stmt->execute([$session_id, $class_id, $term_id, $bid]);
    } else {
        $stmt = $pdo->prepare("SELECT status FROM result_locks WHERE session_id = ? AND branch_id = 0 AND class_id = ? AND term_id = ? LIMIT 1");
        $stmt->execute([$session_id, $class_id, $term_id]);
    }
    $status = $stmt->fetchColumn();
    return $status === 'Locked';
}
}

if (!function_exists('rc_set_result_auto_lock_date')) {
function rc_set_result_auto_lock_date(PDO $pdo, int $session_id, array $class_ids, int $term_id, ?string $date): void
{
    rc_lock_ensure_tables($pdo);
    $bid = rc_lock_branch_id();
    $date = ($date !== null && $date !== '') ? $date : null;
    $stmt = $pdo->prepare(
        "INSERT INTO result_locks (session_id, branch_id, class_id, term_id, status, auto_lock_date) VALUES (?, ?, ?, ?, 'Unlocked', ?)
         ON DUPLICATE KEY UPDATE auto_lock_date = VALUES(auto_lock_date)"
    );
    foreach ($class_ids as $cid) {
        $cid = (int) $cid;
        if ($cid > 0) { $stmt->execute([$session_id, $bid, $cid, $term_id, $date]); }
    }
}
}

if (!function_exists('rc_set_result_lock')) {
function rc_set_result_lock(PDO $pdo, int $session_id, int $class_id, int $term_id, bool $lock, string $actor): void
{
    rc_lock_ensure_tables($pdo);
    $bid = rc_lock_branch_id();
    $status = $lock ? 'Locked' : 'Unlocked';
    $stmt = $pdo->prepare(
        "INSERT INTO result_locks (session_id, branch_id, class_id, term_id, status, auto_lock_date) VALUES (?, ?, ?, ?, ?, NULL)
         ON DUPLICATE KEY UPDATE status = VALUES(status)" . ($lock ? '' : ", auto_lock_date = NULL")
    );
    $stmt->execute([$session_id, $bid, $class_id, $term_id, $status]);

    $log = $pdo->prepare(
        "INSERT INTO result_lock_audit (session_id, branch_id, class_id, term_id, action, acted_by) VALUES (?, ?, ?, ?, ?, ?)"
    );
    $log->execute([$session_id, $bid, $class_id, $term_id, $lock ? 'Locked' : 'Unlocked', $actor]);
}
}

if (!function_exists('rc_report_card_templates')) {
function rc_report_card_templates(): array
{
    return [
        'Govt. / MPO'                    => 'Portrait standard academic transcript with grade table & signature bar',
        'School (Classic)'               => 'Landscape maroon & gold heritage transcript with crest watermark',
        'Framed Crest & Highest Marks'   => 'Portrait olive/gold framed marksheet with Subject Highest Marks',
        'Multi-Term Grand Final'         => 'Landscape multi-term marksheet with term comparison & grand final',
        'International (IB / Cambridge)' => 'Portrait corporate navy/slate transcript with progress bars & QR verification',
        'Madrasah Bilingual Crest'       => 'Emerald & gold Islamic arch border, Arabic Bismillah calligraphy, subject highest marks, attendance & triple signatures.',
        'Custom Column Breakdown'        => 'Dynamic marksheet with selectable mark components (Formative, Written, Oral, Monthly, etc.) & custom columns',
        'Modern Emerald & Gold'          => 'Portrait sage/emerald & gold marksheet with pill marks, 1st+2nd paper GP merge, optional GPA note, progress checkboxes & QR',
        'Bangladesh Board Transcript'    => 'Portrait official Bangladesh Education Board double-bordered Academic Transcript with Additional Subject GP Above 2',
        'Modern Emerald Multi-Term'      => 'Landscape emerald & gold multi-term marksheet with per-term comparison, weighted final & QR',
        'Classic Boxed Progress Report'  => 'Portrait bordered monochrome Progress Report with Full/Highest/Monthly/Formative/Exam/Total/LG/GP, Result & Attendance boxes, QR & large Teacher Comment box',
    ];
}
}

if (!function_exists('rc_ensure_result_settings_schema')) {
function rc_ensure_result_settings_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        $cols = $pdo->query("SHOW COLUMNS FROM exam_result_settings")->fetchAll(PDO::FETCH_ASSOC);
        $by_name = [];
        foreach ($cols as $c) { $by_name[$c['Field']] = $c; }
        if (isset($by_name['report_card_template'])) {
            $type_str = strtolower((string) ($by_name['report_card_template']['Type'] ?? ''));
            if (preg_match('/varchar\((\d+)\)/', $type_str, $m) && (int) $m[1] < 50) {
                $pdo->exec("ALTER TABLE exam_result_settings MODIFY COLUMN report_card_template VARCHAR(50) NOT NULL DEFAULT 'Govt. / MPO'");
            }
        }
        if (!isset($by_name['show_absent_count'])) {
            $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN show_absent_count TINYINT(1) NOT NULL DEFAULT 1 AFTER show_working_days_attend_absent");
        }
        if (!isset($by_name['enable_merit_tiebreaker'])) {
            $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN enable_merit_tiebreaker TINYINT(1) NOT NULL DEFAULT 1 AFTER calculate_merit_position_by_marks");
        }
        if (!isset($by_name['report_card_columns_json'])) {
            $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN report_card_columns_json TEXT NULL AFTER report_card_template");
        }
        if (!isset($by_name['report_card_logo_position'])) {
            $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN report_card_logo_position VARCHAR(20) NOT NULL DEFAULT 'left' AFTER report_card_columns_json");
        }
        if (!isset($by_name['show_powered_by'])) {
            $pdo->exec("ALTER TABLE exam_result_settings ADD COLUMN show_powered_by TINYINT(1) NOT NULL DEFAULT 1 AFTER fail_part_marks_color");
        }
    } catch (Throwable $e) {
        $done = false;
    }
}
}

if (!function_exists('rc_match_component_key')) {
/**
 * Maps an exam_parts name / short name (case-insensitive) to a canonical component key, or null if custom.
 */
function rc_match_component_key(string $part_name, string $short_name = ''): ?string
{
    $candidates = [];
    foreach ([$part_name, $short_name] as $raw) {
        $s = strtolower(trim(preg_replace('/\s+/', ' ', $raw)));
        if ($s !== '') {
            $candidates[] = $s;
        }
    }
    if (!$candidates) {
        return null;
    }
    foreach ($candidates as $s) {
        if ($s === 'formative' || str_contains($s, 'formative') || $s === 'ca' || $s === 'sba' || str_contains($s, 'continuous assessment')) {
            return 'formative';
        }
        if ($s === 'written' || str_contains($s, 'written') || $s === 'cq' || str_contains($s, 'subjective') || str_contains($s, 'theory') || str_contains($s, 'creative')) {
            return 'written';
        }
        if ($s === 'oral' || str_contains($s, 'oral') || str_contains($s, 'viva')) {
            return 'oral';
        }
        if ($s === 'monthly' || str_contains($s, 'monthly')) {
            return 'monthly';
        }
        if ($s === 'mcq' || str_contains($s, 'mcq') || str_contains($s, 'objective') || str_contains($s, 'multiple choice')) {
            return 'mcq';
        }
        if ($s === 'practical' || str_contains($s, 'practical') || $s === 'prac' || str_contains($s, 'lab')) {
            return 'practical';
        }
        if (preg_match('/\bct\b/', $s) || str_contains($s, 'tutorial') || str_contains($s, 'class test') || str_contains($s, 'assignment') || str_contains($s, 'quiz')) {
            return 'ct';
        }
    }
    return null;
}
}

if (!function_exists('rc_available_result_columns')) {
/**
 * Returns catalog of selectable result columns: [key => ['label' => ..., 'group' => 'component'|'summary']].
 */
function rc_available_result_columns(PDO $pdo, int $session_id = 0, int $class_id = 0, int $term_id = 0): array
{
    $cols = [
        'formative' => ['label' => 'Formative',     'group' => 'component'],
        'written'   => ['label' => 'Written',       'group' => 'component'],
        'oral'      => ['label' => 'Oral',          'group' => 'component'],
        'monthly'   => ['label' => 'Monthly',       'group' => 'component'],
        'mcq'       => ['label' => 'MCQ',           'group' => 'component'],
        'practical' => ['label' => 'Practical',     'group' => 'component'],
        'ct'        => ['label' => 'CT / Tutorial', 'group' => 'component'],
    ];

    try {
        $sid = $session_id;
        if ($sid <= 0) {
            $sid = (int) ($pdo->query("SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetchColumn() ?: 0);
        }
        if ($sid > 0) {
            $st = $pdo->prepare(
                "SELECT id, part_name, COALESCE(NULLIF(part_short_name, ''), part_name) AS short_name
                 FROM exam_parts
                 WHERE session_id = ? AND status = 'Active'
                 ORDER BY rank ASC, id ASC"
            );
            $st->execute([$sid]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $ep) {
                $pname = trim((string) ($ep['part_name'] ?? ''));
                $pshort = trim((string) ($ep['short_name'] ?? ''));
                if ($pname === '') { continue; }
                if (rc_match_component_key($pname, $pshort) === null) {
                    $cols['part_' . (int) $ep['id']] = ['label' => $pname, 'group' => 'component'];
                }
            }
        }
    } catch (Throwable $e) {
        // Fallback silently to standard columns if exam_parts not ready
    }

    $cols['full_marks']    = ['label' => 'Full Marks',       'group' => 'summary'];
    $cols['highest_marks'] = ['label' => 'Highest Marks',    'group' => 'summary'];
    $cols['total']         = ['label' => 'Total',            'group' => 'summary'];
    $cols['percentage']    = ['label' => '%',                'group' => 'summary'];
    $cols['letter_grade']  = ['label' => 'Letter Grade',     'group' => 'summary'];
    $cols['grade_point']   = ['label' => 'Grade Point (GP)', 'group' => 'summary'];
    $cols['gpa']           = ['label' => 'GPA',              'group' => 'summary'];
    $cols['remarks']       = ['label' => 'Remarks',          'group' => 'summary'];

    return $cols;
}
}

if (!function_exists('rc_default_custom_columns')) {
function rc_default_custom_columns(): array
{
    return ['formative', 'written', 'oral', 'monthly', 'total', 'letter_grade', 'grade_point'];
}
}

if (!function_exists('rc_normalize_selected_columns')) {
/**
 * Normalizes JSON or array column selections against $available, preserving order, falling back to ['total'].
 */
function rc_normalize_selected_columns($raw, array $available): array
{
    $list = [];
    if (is_string($raw)) {
        $trim = trim($raw);
        if ($trim !== '') {
            $dec = json_decode($trim, true);
            if (is_array($dec)) {
                $list = $dec;
            }
        }
    } elseif (is_array($raw)) {
        $list = $raw;
    }

    $out = [];
    $seen = [];
    foreach ($list as $k) {
        $key = trim((string) $k);
        if ($key !== '' && isset($available[$key]) && !isset($seen[$key])) {
            $seen[$key] = true;
            $out[] = $key;
        }
    }
    if (!$out) {
        return isset($available['total']) ? ['total'] : array_slice(array_keys($available), 0, 1);
    }
    return $out;
}
}

if (!function_exists('rc_load_subterm_monthly_marks')) {
/**
 * Loads raw sub-term / auto-discovered Monthly Exam marks & attendance for a main term and student list.
 * Supports both explicit linked sub-terms (parent_term_id) AND standalone Monthly Exam terms / Full-Marks gap share,
 * falling back to obtained = 0.0 (pending = true) when Monthly marks are not entered yet.
 * Returns [student_id => [subject_id => ['obtained' => float|null, 'full' => float, 'absent' => bool, 'pending' => bool, 'subs' => [...]]]].
 */
function rc_load_subterm_monthly_marks(PDO $pdo, int $term_id, int $class_id, array $student_ids): array
{
    $student_ids = array_values(array_unique(array_filter(array_map('intval', $student_ids))));
    if ($term_id <= 0 || $class_id <= 0 || !$student_ids || rc_term_is_monthly($pdo, $term_id)) {
        return [];
    }
    rc_pct_ensure_term_columns($pdo);
    try {
        // Compute direct Monthly gap share per subject on main term (Full Marks - Sum of Assigned Parts)
        $main_defs = rc_get_subject_defs($pdo, $class_id, $term_id, 0, 0);
        $gaps = [];
        foreach ($main_defs as $sid0 => $mdef) {
            $fms = (float) ($mdef['full_mark_subject'] ?? 0);
            $psum = 0.0;
            foreach (($mdef['parts'] ?? []) as $mp) {
                $psum += (float) ($mp['full_mark_exam'] ?? 0);
            }
            if ($fms > $psum + 0.009) {
                $gaps[(int) $sid0] = round($fms - $psum, 2);
            }
        }

        $subs = rc_discover_monthly_source_terms($pdo, $term_id, $class_id);
        if (!$subs && !$gaps) {
            return [];
        }

        $sub_ids = array_map(static fn($r) => (int) $r['id'], $subs);
        $sub_full = []; // [subject_id => [sub_id => float]]
        foreach ($sub_ids as $sub_id) {
            foreach (rc_get_subject_defs($pdo, $class_id, $sub_id, 0, 0) as $sid => $d) {
                $f = 0.0;
                foreach ($d['parts'] as $p) {
                    $f += (float) ($p['full_mark_exam'] ?? 0);
                }
                if ($f > 0) {
                    $sub_full[(int) $sid][$sub_id] = $f;
                }
            }
        }
        if (!$sub_full && !$gaps) {
            return [];
        }

        $raw_marks = [];
        $raw_att   = [];
        if ($sub_ids) {
            $ti = implode(',', array_fill(0, count($sub_ids), '?'));
            $si = implode(',', array_fill(0, count($student_ids), '?'));

            $mk = $pdo->prepare(
                "SELECT student_id, subject_id, term_id, SUM(marks_obtained) AS m, COUNT(marks_obtained) AS cnt
                 FROM exam_marks
                 WHERE term_id IN ($ti) AND student_id IN ($si)
                 GROUP BY student_id, subject_id, term_id"
            );
            $mk->execute(array_merge($sub_ids, $student_ids));
            foreach ($mk->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ((int) ($r['cnt'] ?? 0) > 0 && $r['m'] !== null) {
                    $raw_marks[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['term_id']] = (float) $r['m'];
                }
            }

            try {
                $at = $pdo->prepare(
                    "SELECT student_id, subject_id, term_id,
                            SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS abs_cnt,
                            SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS prs_cnt
                     FROM exam_attendance_subject
                     WHERE term_id IN ($ti) AND student_id IN ($si)
                     GROUP BY student_id, subject_id, term_id"
                );
                $at->execute(array_merge($sub_ids, $student_ids));
                foreach ($at->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $raw_att[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['term_id']] = [
                        'absent'  => ((int) ($r['abs_cnt'] ?? 0)) > 0 && ((int) ($r['prs_cnt'] ?? 0)) === 0,
                        'any_abs' => ((int) ($r['abs_cnt'] ?? 0)) > 0,
                    ];
                }
            } catch (Throwable $e) {
                $raw_att = [];
            }
        }

        $all_sids = array_values(array_unique(array_merge(array_keys($sub_full), array_keys($gaps))));
        $out = [];
        foreach ($student_ids as $stu_id) {
            foreach ($all_sids as $sid) {
                $by_sub = $sub_full[$sid] ?? [];
                $gap_f  = $gaps[$sid] ?? 0.0;
                $tot_full = 0.0;
                $tot_obt = 0.0;
                $has_any_mark = false;
                $all_absent = !empty($by_sub);
                $any_absent = false;
                $sub_entries = [];
                foreach ($by_sub as $sub_id => $sf) {
                    $tot_full += $sf;
                    $m = $raw_marks[$stu_id][$sid][$sub_id] ?? null;
                    $att_info = $raw_att[$stu_id][$sid][$sub_id] ?? ['absent' => false, 'any_abs' => false];
                    $is_abs = !empty($att_info['absent']) && $m === null;
                    if (!empty($att_info['any_abs'])) {
                        $any_absent = true;
                    }
                    if (!$is_abs) {
                        $all_absent = false;
                    }
                    if ($m !== null) {
                        $has_any_mark = true;
                        $tot_obt += $m;
                    }
                    $sub_entries[$sub_id] = [
                        'obtained' => $m,
                        'full'     => $sf,
                        'absent'   => $is_abs,
                    ];
                }
                if (!$by_sub && $sub_ids && $gap_f > 0) {
                    foreach ($sub_ids as $sub_id) {
                        if (isset($raw_marks[$stu_id][$sid][$sub_id])) {
                            $has_any_mark = true;
                            $tot_obt += (float) $raw_marks[$stu_id][$sid][$sub_id];
                        }
                    }
                }

                if ($gap_f > 0) {
                    $scaled_obt = 0.0;
                    if ($has_any_mark) {
                        if ($tot_full > 0 && abs($tot_full - $gap_f) > 0.009) {
                            $scaled_obt = round(($tot_obt / $tot_full) * $gap_f, 2);
                        } else {
                            $scaled_obt = min($gap_f, max(0.0, round($tot_obt, 2)));
                        }
                    }
                    $out[$stu_id][$sid] = [
                        'obtained' => $scaled_obt,
                        'full'     => $gap_f,
                        'absent'   => false,
                        'pending'  => !$has_any_mark,
                        'subs'     => $sub_entries,
                    ];
                } elseif ($tot_full > 0) {
                    $out[$stu_id][$sid] = [
                        'obtained' => $has_any_mark ? $tot_obt : 0.0,
                        'full'     => $tot_full,
                        'absent'   => ($all_absent && $any_absent && !$has_any_mark),
                        'pending'  => !$has_any_mark && !($all_absent && $any_absent),
                        'subs'     => $sub_entries,
                    ];
                }
            }
        }
        return $out;
    } catch (Throwable $e) {
        return [];
    }
}
}

if (!function_exists('rc_resolve_subject_component_cells')) {
/**
 * Resolves component columns (formative, written, oral, monthly, mcq, practical, ct, part_<id>) per subject.
 * Returns ['cells' => [sid => [col_key => ['value'=>float|null,'absent'=>bool,'applicable'=>bool,'full'=>float]]], 'col_full' => [col_key => float|null]].
 */
function rc_resolve_subject_component_cells(
    PDO $pdo,
    int $session_id,
    int $class_id,
    int $term_id,
    array $defs_orig,
    array $marks_orig_stu,
    array $att_orig_stu,
    ?array $rc_comp,
    array $comp_marks_stu,
    array $subterm_monthly_stu,
    array $selected_cols,
    array $parts_meta = []
): array {
    static $parts_cache = [];

    if (!$parts_meta) {
        $sid = $session_id;
        if ($sid <= 0) {
            try {
                $sid = (int) ($pdo->query("SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetchColumn() ?: 0);
            } catch (Throwable $e) {
                $sid = 0;
            }
        }
        $ck = spl_object_id($pdo) . ':' . $sid;
        if (!isset($parts_cache[$ck])) {
            $parts_cache[$ck] = [];
            try {
                if ($sid > 0) {
                    $st = $pdo->prepare(
                        "SELECT id, part_name, COALESCE(NULLIF(part_short_name, ''), part_name) AS part_short_name
                         FROM exam_parts WHERE session_id = ?"
                    );
                    $st->execute([$sid]);
                } else {
                    $st = $pdo->query("SELECT id, part_name, COALESCE(NULLIF(part_short_name, ''), part_name) AS part_short_name FROM exam_parts");
                }
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $parts_cache[$ck][(int) $r['id']] = $r;
                }
            } catch (Throwable $e) {
                $parts_cache[$ck] = [];
            }
        }
        $parts_meta = $parts_cache[$ck];
    }

    $summary_keys = ['full_marks', 'highest_marks', 'total', 'percentage', 'letter_grade', 'grade_point', 'gpa', 'remarks'];
    $comp_cols = array_values(array_filter($selected_cols, static fn($k) => !in_array($k, $summary_keys, true)));
    $sub_full_marks_map = $rc_comp ? rc_subject_full_marks_map($pdo, array_keys($defs_orig)) : [];

    $cells = [];
    $full_samples = []; // col_key => [string_val => float]

    foreach ($defs_orig as $sid => $def) {
        $sid = (int) $sid;
        $def_parts = is_array($def['parts'] ?? null) ? $def['parts'] : [];
        $stu_m = $marks_orig_stu[$sid] ?? [];
        $stu_a = $att_orig_stu[$sid] ?? [];
        $stu_comp = $comp_marks_stu[$sid] ?? [];
        $stu_subm = $subterm_monthly_stu[$sid] ?? null;

        $comp_scale = 1.0;
        if ($rc_comp) {
            $fpid_c = (int) ($rc_comp['fpart'][$sid] ?? ($rc_comp['fpart'][0] ?? 0));
            $tp_c = []; $fp_c = [];
            foreach ($def_parts as $pid_c => $p_c) {
                if ((float) ($p_c['full_mark_exam'] ?? 0) <= 0) { continue; }
                if ((float) ($rc_comp['formative_w'] ?? 0) > 0 && $fpid_c && (int) $pid_c === $fpid_c) { $fp_c[$pid_c] = $p_c; } else { $tp_c[$pid_c] = $p_c; }
            }
            $miss_c = 0.0;
            foreach ((array) ($rc_comp['subs'] ?? []) as $s_c) {
                $sk_c = -(1000 + (int) $s_c['id']);
                if (!array_key_exists($sk_c, $stu_comp) && !isset($stu_subm['subs'][(int) $s_c['id']])) {
                    $miss_c += (float) $s_c['weight'];
                }
            }
            if (!$fp_c) { $miss_c += (float) ($rc_comp['formative_w'] ?? 0); }
            $comp_scale = rc_compose_subject_scale(
                $sub_full_marks_map[$sid] ?? null,
                $tp_c,
                $fp_c,
                (float) ($rc_comp['own_w'] ?? 0) + $miss_c,
                (float) ($rc_comp['formative_w'] ?? 0)
            );
        }

        // Pre-index original parts by canonical key and by part_<id>
        $by_key_pids = [];
        foreach ($def_parts as $pid => $pinfo) {
            $pid = (int) $pid;
            $pfull = (float) ($pinfo['full_mark_exam'] ?? 0);
            if ($pfull <= 0) { continue; }
            $pm = $parts_meta[$pid] ?? [];
            $mkey = rc_match_component_key((string) ($pm['part_name'] ?? ''), (string) ($pm['part_short_name'] ?? ''));
            if ($mkey !== null) {
                $by_key_pids[$mkey][] = $pid;
            }
            $by_key_pids['part_' . $pid][] = $pid;
        }

        foreach ($comp_cols as $ck) {
            $cell = ['value' => null, 'absent' => false, 'applicable' => false, 'full' => 0.0];

            if ($ck === 'formative' && $rc_comp && (float) ($rc_comp['formative_w'] ?? 0) > 0) {
                $fpid = (int) ($rc_comp['fpart'][$sid] ?? ($rc_comp['fpart'][0] ?? 0));
                $has_fpart = $fpid > 0 && isset($def_parts[$fpid]) && (float) ($def_parts[$fpid]['full_mark_exam'] ?? 0) > 0;
                if ($has_fpart || array_key_exists(-2, $stu_comp)) {
                    $ffull = round((float) $rc_comp['formative_w'] * $comp_scale, 2);
                    $fval = $stu_comp[-2] ?? null;
                    $fabs = $fpid > 0 && (($stu_a[$fpid] ?? 'Present') === 'Absent') && $fval === null;
                    $cell = [
                        'value'      => $fval !== null ? (float) $fval : null,
                        'absent'     => $fabs,
                        'applicable' => ($ffull > 0),
                        'full'       => $ffull,
                    ];
                    $cells[$sid][$ck] = $cell;
                    if ($cell['applicable'] && $cell['full'] > 0) {
                        $full_samples[$ck][(string) round($cell['full'], 2)] = $cell['full'];
                    }
                    continue;
                }
            }

            if ($ck === 'monthly') {
                if ($rc_comp && !empty($rc_comp['subs'])) {
                    $m_full = 0.0;
                    $m_obt = 0.0;
                    $m_has = false;
                    $m_any_sub = false;
                    foreach ($rc_comp['subs'] as $sub_meta) {
                        $sub_key = -(1000 + (int) $sub_meta['id']);
                        if (array_key_exists($sub_key, $stu_comp) || isset($stu_subm['subs'][(int) $sub_meta['id']])) {
                            $m_any_sub = true;
                            $m_full += round((float) $sub_meta['weight'] * $comp_scale, 2);
                            if (isset($stu_comp[$sub_key]) && $stu_comp[$sub_key] !== null) {
                                $m_has = true;
                                $m_obt += (float) $stu_comp[$sub_key];
                            }
                        }
                    }
                    if ($m_any_sub && $m_full > 0) {
                        $is_abs = !empty($stu_subm['absent']) && !$m_has;
                        $cell = [
                            'value'      => $m_has ? $m_obt : null,
                            'absent'     => $is_abs,
                            'applicable' => true,
                            'full'       => $m_full,
                        ];
                        $cells[$sid][$ck] = $cell;
                        $full_samples[$ck][(string) round($cell['full'], 2)] = $cell['full'];
                        continue;
                    }
                }
                if (is_array($stu_subm) && (float) ($stu_subm['full'] ?? 0) > 0) {
                    $cell = [
                        'value'      => $stu_subm['obtained'] !== null ? (float) $stu_subm['obtained'] : null,
                        'absent'     => !empty($stu_subm['absent']),
                        'applicable' => true,
                        'full'       => (float) $stu_subm['full'],
                    ];
                    $cells[$sid][$ck] = $cell;
                    $full_samples[$ck][(string) round($cell['full'], 2)] = $cell['full'];
                    continue;
                }
            }

            // Standard exam_parts resolution
            $pids = $by_key_pids[$ck] ?? [];
            if ($pids) {
                $p_full = 0.0;
                $p_obt = 0.0;
                $has_mark = false;
                $all_absent = true;
                $any_absent = false;
                foreach ($pids as $pid) {
                    $p_full += (float) ($def_parts[$pid]['full_mark_exam'] ?? 0);
                    $is_abs = (($stu_a[$pid] ?? 'Present') === 'Absent');
                    $m = $stu_m[$pid] ?? null;
                    if ($is_abs) { $any_absent = true; } else { $all_absent = false; }
                    if ($m !== null && $m !== '' && !$is_abs) {
                        $has_mark = true;
                        $p_obt += (float) $m;
                    }
                }
                $cell = [
                    'value'      => $has_mark ? $p_obt : null,
                    'absent'     => ($any_absent && $all_absent && !$has_mark),
                    'applicable' => ($p_full > 0),
                    'full'       => $p_full,
                ];
            }

            $cells[$sid][$ck] = $cell;
            if ($cell['applicable'] && $cell['full'] > 0) {
                $full_samples[$ck][(string) round($cell['full'], 2)] = $cell['full'];
            }
        }
    }

    $col_full = [];
    foreach ($comp_cols as $ck) {
        $samples = $full_samples[$ck] ?? [];
        $col_full[$ck] = (count($samples) === 1) ? (float) reset($samples) : null;
    }

    return ['cells' => $cells, 'col_full' => $col_full];
}
}

if (!function_exists('rc_build_multiterm_sheet_data')) {
/**
 * Multi-Term Grand Final ল্যান্ডস্কেপ মার্কশিটের জন্য একক শিক্ষার্থীর সব টার্মের Part-ভিত্তিক ও চূড়ান্ত ফলাফল তৈরি করে।
 */
function rc_build_multiterm_sheet_data(PDO $pdo, int $session_id, int $class_id, array $student_row, array $term_ids, array $grade_bands, string $aggregate_type, string $arabic_mode = 'separate'): array
{
    $student_id = (int) ($student_row['id'] ?? 0);
    $group_id   = (int) ($student_row['group_id'] ?? 0);
    $term_ids   = array_values(array_unique(array_filter(array_map('intval', $term_ids))));
    if (!$term_ids && $session_id > 0) {
        $tq = $pdo->prepare("SELECT id FROM exam_terms WHERE session_id = ? AND status = 'Active' AND (parent_term_id IS NULL OR parent_term_id = 0) ORDER BY rank ASC, id ASC");
        $tq->execute([$session_id]);
        $term_ids = array_map('intval', $tq->fetchAll(PDO::FETCH_COLUMN));
    }

    $parts_stmt = $pdo->prepare("SELECT id, part_name, COALESCE(NULLIF(part_short_name, ''), part_name) AS short_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
    $parts_stmt->execute([$session_id]);
    $all_parts = $parts_stmt->fetchAll(PDO::FETCH_ASSOC);
    $part_labels = [];
    $part_order = [];
    foreach ($all_parts as $ap) {
        $pid = (int) $ap['id'];
        $part_labels[$pid] = trim((string) $ap['short_name']);
        $part_order[$pid] = count($part_order);
    }

    $term_names = [];
    if ($term_ids) {
        $in_t = implode(',', array_fill(0, count($term_ids), '?'));
        $tn = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE id IN ($in_t)");
        $tn->execute($term_ids);
        foreach ($tn->fetchAll(PDO::FETCH_ASSOC) as $r) { $term_names[(int) $r['id']] = (string) $r['term_name']; }
    }

    $terms_meta = [];   // term_id => ['id'=>,'name'=>,'parts'=>[pid=>label],'summary'=>[...]]
    $subjects_union = []; // subject_id => ['id'=>,'name'=>,'optional'=>,'terms'=>[tid=>[...]],'grand'=>[...]]

    foreach ($term_ids as $tid) {
        $defs_all = rc_get_subject_defs($pdo, $class_id, $tid, 0, $group_id);
        $excl = rc_excluded_subjects($pdo, $defs_all, $tid, $student_id);
        $defs_use = $excl ? array_diff_key($defs_all, $excl) : $defs_all;
        if ($arabic_mode !== 'merged') {
            [$defs_use] = rc_split_defs($defs_use);
        }
        $sids = array_keys($defs_use);
        $marks_map = []; $att_map = [];
        if ($sids) {
            $in_s = implode(',', array_fill(0, count($sids), '?'));
            $mk = $pdo->prepare("SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND student_id = ? AND subject_id IN ($in_s)");
            $mk->execute(array_merge([$tid, $student_id], $sids));
            foreach ($mk->fetchAll(PDO::FETCH_ASSOC) as $r) { $marks_map[(int) $r['subject_id']][(int) $r['part_id']] = $r['marks_obtained']; }

            $at = $pdo->prepare("SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND student_id = ? AND subject_id IN ($in_s)");
            $at->execute(array_merge([$tid, $student_id], $sids));
            foreach ($at->fetchAll(PDO::FETCH_ASSOC) as $r) { $att_map[(int) $r['subject_id']][(int) $r['part_id']] = $r['status']; }
        }

        $prep_mt = rc_apply_term_monthly_and_composition(
            $pdo,
            $class_id,
            $tid,
            0,
            $defs_use,
            [$student_id => $marks_map],
            [$student_id => $att_map],
            [$student_id]
        );
        $defs_use  = $prep_mt['defs'];
        $marks_map = $prep_mt['marks'][$student_id] ?? [];
        $att_map   = $prep_mt['att'][$student_id] ?? [];
        foreach (($prep_mt['part_labels'] ?? []) as $pl_k => $pl_v) {
            $part_labels[(int) $pl_k] = (string) $pl_v;
            if (!isset($part_order[(int) $pl_k])) {
                $part_order[(int) $pl_k] = count($part_order);
            }
        }

        $res = rc_student_result($defs_use, $marks_map, $att_map, $grade_bands);
        $sr_by_sid = array_column($res['subject_rows'], null, 'subject_id');

        // Active part IDs present in this term for this student's class subjects
        $t_part_ids = [];
        foreach ($defs_use as $sid => $d) {
            foreach ($d['parts'] as $pid => $pinfo) {
                if ((float) ($pinfo['full_mark_exam'] ?? 0) > 0) {
                    $t_part_ids[(int) $pid] = $part_labels[(int) $pid] ?? ('P' . $pid);
                }
            }
        }
        uksort($t_part_ids, static fn(int $a, int $b): int => ($part_order[$a] ?? 999) <=> ($part_order[$b] ?? 999));

        $term_att = rc_resolve_student_attendance($pdo, $student_id, $tid, $class_id);

        $terms_meta[$tid] = [
            'id'      => $tid,
            'name'    => $term_names[$tid] ?? ('Term #' . $tid),
            'parts'   => $t_part_ids,
            'summary' => [
                'obtained_total' => $res['obtained_total'],
                'full_total'     => $res['full_total'],
                'percentage'     => $res['percentage'],
                'gl'             => $res['overall_fail'] ? 'F' : $res['overall_gl'],
                'gpa'            => $res['overall_fail'] ? 0.00 : $res['overall_gpa'],
                'fail'           => $res['overall_fail'],
                'fail_count'     => $res['fail_subject_count'],
                'position'       => null,
                'attendance'     => $term_att,
            ],
        ];

        foreach ($defs_use as $sid => $d) {
            $sr = $sr_by_sid[$sid] ?? null;
            if (!$sr) { continue; }
            if (!isset($subjects_union[$sid])) {
                $subjects_union[$sid] = [
                    'subject_id' => (int) $sid,
                    'name'       => $d['name'],
                    'optional'   => !empty($sr['optional']),
                    'terms'      => [],
                    'grand'      => ['obtained' => 0.0, 'full' => 0.0, 'gl' => '-', 'gp' => 0.00, 'fail' => false],
                ];
            }
            $pm = [];
            foreach ($t_part_ids as $pid => $_pl) {
                $abs = ($att_map[$sid][$pid] ?? 'Present') === 'Absent';
                $val = $marks_map[$sid][$pid] ?? null;
                $pm[$pid] = $abs ? 'Ab' : ($val !== null ? (float) $val : '-');
            }
            $subjects_union[$sid]['terms'][$tid] = [
                'parts'    => $pm,
                'obtained' => (float) ($sr['obtained'] ?? 0),
                'full'     => (float) ($sr['full'] ?? 0),
                'gl'       => !empty($sr['fail']) ? 'F' : (string) ($sr['gl'] ?? '-'),
                'gp'       => !empty($sr['fail']) ? 0.00 : (float) ($sr['gp'] ?? 0),
                'fail'     => !empty($sr['fail']),
                'not_taken'=> !empty($sr['not_taken']),
            ];
        }
    }

    $agg = rc_aggregate_terms_result($pdo, $student_id, $term_ids, $class_id, $aggregate_type, $grade_bands);
    foreach ($agg['subject_breakdown'] as $sid => $sb) {
        if (!isset($subjects_union[$sid])) { continue; }
        $obt = (float) ($sb['avg_obtained'] ?? 0);
        $full = (float) ($sb['avg_full'] ?? 0);
        $pct = $full > 0 ? ($obt / $full) * 100 : 0.0;
        $mb = rc_match_grade_band($pct, $grade_bands);
        $gl = $mb ? (string) $mb['grade_letter'] : 'F';
        $gp = $mb ? (float) $mb['gpa'] : 0.00;
        $subjects_union[$sid]['grand'] = [
            'obtained' => $obt,
            'full'     => $full,
            'gl'       => $gl,
            'gp'       => $gp,
            'fail'     => ($gl === 'F'),
        ];
    }

    $sum_wd = 0;
    $sum_p = 0;
    $sum_a = 0;
    $has_summary_att = false;
    foreach ($terms_meta as $tm) {
        $ta = $tm['summary']['attendance'] ?? null;
        if (is_array($ta) && ($ta['source'] ?? '') === 'summary') {
            $has_summary_att = true;
            $sum_wd += (int) ($ta['working_days'] ?? 0);
            $sum_p  += (int) ($ta['present_days'] ?? 0);
            $sum_a  += (int) ($ta['absent_days'] ?? 0);
        }
    }
    if ($has_summary_att) {
        $top_attendance = [
            'working_days' => $sum_wd,
            'present_days' => $sum_p,
            'absent_days'  => $sum_a,
            'percentage'   => $sum_wd > 0 ? round(($sum_p / $sum_wd) * 100, 1) : 0.0,
            'source'       => 'summary',
        ];
    } else {
        $last_tid = $term_ids ? (int) end($term_ids) : 0;
        $top_attendance = rc_resolve_student_attendance($pdo, $student_id, $last_tid, $class_id);
    }

    return [
        'terms'      => $terms_meta,
        'subjects'   => array_values($subjects_union),
        'grand'      => [
            'obtained_total' => (float) ($agg['final_obtained'] ?? 0),
            'full_total'     => (float) ($agg['final_full'] ?? 0),
            'percentage'     => (float) ($agg['final_percentage'] ?? 0),
            'gl'             => !empty($agg['final_fail']) ? 'F' : (string) ($agg['final_gl'] ?? 'F'),
            'gpa'            => !empty($agg['final_fail']) ? 0.00 : (float) ($agg['final_gpa'] ?? 0),
            'fail'           => !empty($agg['final_fail']),
        ],
        'attendance' => $top_attendance,
    ];
}
}
