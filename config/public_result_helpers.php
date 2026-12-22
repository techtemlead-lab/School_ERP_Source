<?php
/**
 * config/public_result_helpers.php
 * -----------------------------------------------------------
 * পাবলিক ফলাফল (academic_result.php ও result_statistics.php) এবং
 * student/report_card.php-এর জন্য নিরাপদ স্কিমা নিশ্চিতকরণ ও রিপোর্ট কার্ড
 * ইঞ্জিন (config/report_card_helpers.php)-এর সাথে পূর্ণ সামঞ্জস্যপূর্ণ ক্যালকুলেশন।
 */

require_once __DIR__ . '/report_card_helpers.php';
require_once __DIR__ . '/subject_rank.php';

function pr_ensure_result_tables(PDO $pdo): void
{
    static $done = [];
    $dbKey = spl_object_id($pdo) . ':' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (isset($done[$dbKey])) {
        return;
    }

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_terms (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                term_name VARCHAR(100) NOT NULL,
                rank INT NOT NULL DEFAULT 1,
                is_final_term TINYINT(1) NOT NULL DEFAULT 0,
                is_aggregated_result TINYINT(1) NOT NULL DEFAULT 0,
                admit_card_with_routine TINYINT(1) NOT NULL DEFAULT 0,
                admit_card_with_instruction TINYINT(1) NOT NULL DEFAULT 0,
                exam_routine_with_instruction TINYINT(1) NOT NULL DEFAULT 0,
                website_result_publish TINYINT(1) NOT NULL DEFAULT 0,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $etCols = $pdo->query("SHOW COLUMNS FROM exam_terms")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('website_result_publish', $etCols, true)) {
            $pdo->exec("ALTER TABLE exam_terms ADD COLUMN website_result_publish TINYINT(1) NOT NULL DEFAULT 0");
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_parts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                part_name VARCHAR(100) NOT NULL,
                part_short_name VARCHAR(30) NULL,
                rank INT NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_grade_points (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                grade_letter VARCHAR(10) NOT NULL,
                gpa DECIMAL(4,2) NOT NULL DEFAULT 0.00,
                mark_from DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                mark_to DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                remarks VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_assign_subjects (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                term_id INT NOT NULL,
                part_id INT NOT NULL,
                class_id INT NOT NULL,
                subject_id INT NOT NULL,
                full_mark_subject DECIMAL(6,2) NOT NULL DEFAULT 100.00,
                pass_mark_subject DECIMAL(6,2) NULL DEFAULT NULL,
                mark_for_term_percent DECIMAL(6,2) NOT NULL DEFAULT 100.00,
                full_mark_exam DECIMAL(6,2) NOT NULL DEFAULT 100.00,
                pass_mark_exam DECIMAL(6,2) NOT NULL DEFAULT 33.00,
                pass_individual TINYINT(1) NOT NULL DEFAULT 1,
                fail_on_absent TINYINT(1) NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                KEY idx_term_class (term_id, class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_marks (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                term_id INT NOT NULL,
                part_id INT NOT NULL,
                subject_id INT NOT NULL,
                class_id INT NOT NULL,
                shift_id INT NULL,
                section_id INT NULL,
                student_id INT NOT NULL,
                marks_obtained DECIMAL(6,2) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_mark (term_id, part_id, subject_id, student_id),
                KEY idx_stu (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_attendance_subject (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                term_id INT NOT NULL,
                part_id INT NOT NULL,
                subject_id INT NOT NULL,
                class_id INT NOT NULL,
                shift_id INT NULL,
                section_id INT NULL,
                student_id INT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Present',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_att (term_id, part_id, subject_id, student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        subject_rank_ensure($pdo);
        rc_ensure_assign_pass_mark_column($pdo);
    } catch (Throwable $e) {
        error_log('pr_ensure_result_tables warning: ' . $e->getMessage());
    }

    $done[$dbKey] = true;
}

/**
 * অ্যাডমিন রিপোর্ট কার্ড ইঞ্জিনের (config/report_card_helpers.php) মতো হুবহু
 * একক শিক্ষার্থীর রেজাল্ট বের করে (Group সাবজেক্ট, 4th Subject বোনাস, Sub-term/Formative সহ)।
 */
function pr_compute_student_transcript(PDO $pdo, array $student, int $session_id, int $term_id, int $part_id, array $grade_bands): array
{
    pr_ensure_result_tables($pdo);
    $class_id   = (int) ($student['class_id'] ?? 0);
    $student_id = (int) ($student['id'] ?? 0);
    $group_id   = (int) ($student['group_id'] ?? 0);
    $att        = rc_resolve_student_attendance($pdo, $student_id, $term_id, $class_id);

    $defs_orig = rc_get_subject_defs($pdo, $class_id, $term_id, $part_id, $group_id);
    if (!$defs_orig) {
        return [
            'gpa' => 0.00, 'gl' => 'F', 'fail' => true, 'obtained_total' => 0.0, 'full_total' => 0.0,
            'percentage' => 0.0, 'subject_rows' => [], 'grade_bands' => $grade_bands,
            'has_subjects' => false, 'arabic' => null, 'attendance' => $att,
        ];
    }

    $subject_ids = array_keys($defs_orig);
    $in_subj = implode(',', array_fill(0, count($subject_ids), '?'));
    $mk_sql = "SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND subject_id IN ($in_subj) AND student_id = ?";
    $mk_p = array_merge([$term_id], $subject_ids, [$student_id]);
    if ($part_id > 0) {
        $mk_sql .= " AND part_id = ?";
        $mk_p[] = $part_id;
    }
    $mk = $pdo->prepare($mk_sql);
    $mk->execute($mk_p);
    $marks_all = [$student_id => []];
    foreach ($mk->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $marks_all[$student_id][(int) $r['subject_id']][(int) $r['part_id']] = $r['marks_obtained'];
    }

    $at_sql = "SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND subject_id IN ($in_subj) AND student_id = ?";
    if ($part_id > 0) {
        $at_sql .= " AND part_id = ?";
    }
    $at = $pdo->prepare($at_sql);
    $at->execute($mk_p);
    $att_all = [$student_id => []];
    foreach ($at->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $att_all[$student_id][(int) $r['subject_id']][(int) $r['part_id']] = $r['status'];
    }

    $pr_prep = rc_apply_term_monthly_and_composition(
        $pdo,
        $class_id,
        $term_id,
        $part_id,
        $defs_orig,
        $marks_all,
        $att_all,
        [$student_id]
    );
    $defs      = $pr_prep['defs'];
    $marks_all = $pr_prep['marks'];
    $att_all   = $pr_prep['att'];

    $excl = rc_excluded_subjects($pdo, $defs, $term_id, $student_id);
    $computed = rc_student_result_mode($defs, $marks_all[$student_id] ?? [], $att_all[$student_id] ?? [], $grade_bands, 'separate', $excl);

    return [
        'gpa'            => (float) ($computed['overall_gpa'] ?? 0.00),
        'gl'             => (string) ($computed['overall_gl'] ?? 'F'),
        'fail'           => !empty($computed['overall_fail']),
        'obtained_total' => (float) ($computed['obtained_total'] ?? 0.0),
        'full_total'     => (float) ($computed['full_total'] ?? 0.0),
        'percentage'     => (float) ($computed['percentage'] ?? 0.0),
        'subject_rows'   => $computed['subject_rows'] ?? [],
        'grade_bands'    => $grade_bands,
        'has_subjects'   => !empty($computed['subject_rows']),
        'arabic'         => $computed['arabic'] ?? null,
        'attendance'     => $att,
    ];
}

/**
 * হোমপেজ Stats-এর জন্য প্রকাশিত সর্বশেষ টার্মের প্রকৃত পাসের হার বের করে (ডাটা না থাকলে null)।
 */
function pr_overall_pass_rate(PDO $pdo): ?float
{
    pr_ensure_result_tables($pdo);
    try {
        $term = $pdo->query(
            "SELECT id, session_id FROM exam_terms
             WHERE status = 'Active' AND website_result_publish = 1
             ORDER BY id DESC LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);
        if (!$term) {
            return null;
        }
        $tid = (int) $term['id'];
        $sid = (int) $term['session_id'];

        $st = $pdo->prepare(
            "SELECT DISTINCT s.id, s.class_id, s.group_id, s.religion
             FROM students s
             INNER JOIN exam_marks m ON m.student_id = s.id AND m.term_id = ?
             WHERE s.status = 'Active'
             LIMIT 300"
        );
        $st->execute([$tid]);
        $students = $st->fetchAll(PDO::FETCH_ASSOC);
        if (!$students) {
            return null;
        }

        $gStmt = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
        $gStmt->execute([$sid]);
        $grade_bands = $gStmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$grade_bands) {
            return null;
        }

        $appeared = 0;
        $passed = 0;
        foreach ($students as $stu) {
            $res = pr_compute_student_transcript($pdo, $stu, $sid, $tid, 0, $grade_bands);
            if (empty($res['has_subjects'])) {
                continue;
            }
            $appeared++;
            if (empty($res['fail'])) {
                $passed++;
            }
        }
        return $appeared > 0 ? round(($passed / $appeared) * 100, 1) : null;
    } catch (Throwable $e) {
        return null;
    }
}
