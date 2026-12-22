<?php
/**
 * config/exam_models_helper.php
 * Reusable Exam Models with strict equal-total validation (sum of parts === full mark)
 * and one-click sync to Exam Terms / exam_assign_subjects.
 */

if (!function_exists('em_ensure_schema')) {
    /**
     * Create exam_models and exam_model_subjects tables idempotently.
     */
    function em_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $key = function_exists('spl_object_id') ? (string) spl_object_id($pdo) : 'default';
        if (!empty($done[$key])) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_models (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                class_id INT NOT NULL,
                model_name VARCHAR(150) NOT NULL,
                description VARCHAR(255) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_session_class (session_id, class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_model_subjects (
                id INT AUTO_INCREMENT PRIMARY KEY,
                model_id INT NOT NULL,
                subject_id INT NOT NULL,
                full_mark DECIMAL(6,2) NOT NULL DEFAULT 100.00,
                pass_mark DECIMAL(6,2) NOT NULL DEFAULT 33.00,
                pass_individual TINYINT(1) NOT NULL DEFAULT 1,
                fail_on_absent TINYINT(1) NOT NULL DEFAULT 1,
                parts_json TEXT NOT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_model_sub (model_id, subject_id),
                KEY idx_model (model_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_assign_subjects (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                class_id INT NOT NULL,
                term_id INT NOT NULL,
                part_id INT NOT NULL,
                subject_id INT NOT NULL,
                full_mark_subject DECIMAL(6,2) NOT NULL DEFAULT 100,
                pass_mark_subject DECIMAL(6,2) NULL DEFAULT NULL,
                mark_for_term_percent DECIMAL(6,2) NOT NULL DEFAULT 100,
                full_mark_exam DECIMAL(6,2) NOT NULL DEFAULT 100,
                pass_mark_exam DECIMAL(6,2) NOT NULL DEFAULT 33,
                pass_individual TINYINT(1) NOT NULL DEFAULT 1,
                fail_on_absent TINYINT(1) NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_assign (term_id, part_id, subject_id),
                KEY idx_class (class_id),
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done[$key] = true;
    }
}

if (!function_exists('em_ensure_term_column')) {
    /**
     * Add exam_terms.exam_model_id column safely if missing.
     */
    function em_ensure_term_column(PDO $pdo): void
    {
        static $done = [];
        $key = function_exists('spl_object_id') ? (string) spl_object_id($pdo) : 'default';
        if (!empty($done[$key])) {
            return;
        }
        try {
            $col = $pdo->query("SHOW COLUMNS FROM exam_terms LIKE 'exam_model_id'")->fetch();
            if (!$col) {
                $pdo->exec("ALTER TABLE exam_terms ADD COLUMN exam_model_id INT NULL DEFAULT NULL AFTER status");
            }
            $done[$key] = true;
        } catch (Throwable $e) {
            // exam_terms may not exist yet on an uninitialized DB
        }
    }
}

if (!function_exists('em_validate_subject_parts')) {
    /**
     * Strictly validate that a subject's part marks sum to EXACTLY its Full Mark.
     *
     * @param float $full_mark Total subject full mark (> 0)
     * @param array $parts     Map of part_id => numeric mark
     * @return array{ok:bool,sum:float,error:string}
     */
    function em_validate_subject_parts(float $full_mark, array $parts): array
    {
        $fm = round($full_mark, 2);
        if ($fm <= 0) {
            return ['ok' => false, 'sum' => 0.0, 'error' => 'Full Mark অবশ্যই ০-এর বেশি হতে হবে।'];
        }
        $sum = 0.0;
        $positive_count = 0;
        foreach ($parts as $pid => $raw) {
            $val = round((float) $raw, 2);
            if ($val < 0) {
                return ['ok' => false, 'sum' => 0.0, 'error' => 'কোনো Exam Part-এর নম্বর ঋণাত্মক (negative) হতে পারবে না।'];
            }
            if ($val > 0) {
                $sum += $val;
                $positive_count++;
            }
        }
        $sum = round($sum, 2);
        if ($positive_count === 0) {
            return ['ok' => false, 'sum' => 0.0, 'error' => 'কমপক্ষে ১টি Exam Part-এ ০-এর বেশি নম্বর দিতে হবে।'];
        }
        if ($sum > $fm + 0.001) {
            return [
                'ok'    => false,
                'sum'   => $sum,
                'error' => sprintf('পার্টগুলোর যোগফল %.2f কিন্তু Full Mark %.2f — বেশি হতে পারবে না।', $sum, $fm),
            ];
        }
        return ['ok' => true, 'sum' => $sum, 'error' => ''];
    }
}

if (!function_exists('em_apply_model_to_term')) {
    /**
     * Sync an Exam Model's subject/part configuration into exam_assign_subjects for a given Exam Term.
     * Returns ['ok' => bool, 'msg' => string, 'subjects' => int, 'parts_written' => int].
     */
    function em_apply_model_to_term(PDO $pdo, int $model_id, int $term_id): array
    {
        require_once __DIR__ . '/report_card_helpers.php';
        em_ensure_schema($pdo);
        rc_ensure_assign_pass_mark_column($pdo);
        $m_st = $pdo->prepare("SELECT * FROM exam_models WHERE id = ? LIMIT 1");
        $m_st->execute([$model_id]);
        $model = $m_st->fetch(PDO::FETCH_ASSOC);
        if (!$model) {
            return ['ok' => false, 'msg' => 'নির্বাচিত Exam Model পাওয়া যায়নি।', 'subjects' => 0, 'parts_written' => 0];
        }

        $t_st = $pdo->prepare("SELECT * FROM exam_terms WHERE id = ? LIMIT 1");
        $t_st->execute([$term_id]);
        $term = $t_st->fetch(PDO::FETCH_ASSOC);
        if (!$term) {
            return ['ok' => false, 'msg' => 'নির্বাচিত Exam Term পাওয়া যায়নি।', 'subjects' => 0, 'parts_written' => 0];
        }

        $s_st = $pdo->prepare("SELECT * FROM exam_model_subjects WHERE model_id = ?");
        $s_st->execute([$model_id]);
        $rows = $s_st->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) {
            return ['ok' => false, 'msg' => 'এই Exam Model-এ কোনো Subject কনফিগার করা নেই।', 'subjects' => 0, 'parts_written' => 0];
        }

        $session_id = (int) $term['session_id'];
        $class_id   = (int) $model['class_id'];

        $up_st = $pdo->prepare(
            "INSERT INTO exam_assign_subjects
                (session_id, class_id, term_id, part_id, subject_id, full_mark_subject, pass_mark_subject, mark_for_term_percent, full_mark_exam, pass_mark_exam, pass_individual, fail_on_absent, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 100.00, ?, 0.00, 0, ?, 'Active')
             ON DUPLICATE KEY UPDATE
                session_id = VALUES(session_id),
                class_id = VALUES(class_id),
                full_mark_subject = VALUES(full_mark_subject),
                pass_mark_subject = VALUES(pass_mark_subject),
                full_mark_exam = VALUES(full_mark_exam),
                pass_mark_exam = 0.00,
                pass_individual = 0,
                fail_on_absent = VALUES(fail_on_absent),
                status = 'Active'"
        );

        $sub_cnt = 0;
        $part_cnt = 0;

        $own_tx = !$pdo->inTransaction();
        if ($own_tx) {
            $pdo->beginTransaction();
        }
        try {
            foreach ($rows as $row) {
                $subject_id = (int) $row['subject_id'];
                $full_mark  = round((float) $row['full_mark'], 2);
                $pass_total = round((float) $row['pass_mark'], 2);
                $fail_abs   = !empty($row['fail_on_absent']) ? 1 : 0;
                $parts_raw  = json_decode((string) ($row['parts_json'] ?? '{}'), true);
                if (!is_array($parts_raw)) {
                    $parts_raw = [];
                }
                $check = em_validate_subject_parts($full_mark, $parts_raw);
                if (!$check['ok']) {
                    throw new RuntimeException("Subject ID {$subject_id}: " . $check['error']);
                }

                $active_part_ids = [];
                foreach ($parts_raw as $pid_raw => $pm_raw) {
                    $pid = (int) $pid_raw;
                    $pm  = round((float) $pm_raw, 2);
                    if ($pid <= 0 || $pm <= 0) {
                        continue;
                    }
                    $up_st->execute([$session_id, $class_id, $term_id, $pid, $subject_id, $full_mark, $pass_total, $pm, $fail_abs]);
                    $active_part_ids[] = $pid;
                    $part_cnt++;
                }

                if ($active_part_ids) {
                    $ph = implode(',', array_fill(0, count($active_part_ids), '?'));
                    $deact = $pdo->prepare(
                        "UPDATE exam_assign_subjects SET status = 'Inactive'
                         WHERE class_id = ? AND term_id = ? AND subject_id = ? AND part_id NOT IN ($ph)"
                    );
                    $deact->execute(array_merge([$class_id, $term_id, $subject_id], $active_part_ids));
                }
                $sub_cnt++;
            }
            if ($own_tx) {
                $pdo->commit();
            }
            return [
                'ok'            => true,
                'msg'           => sprintf('%d টি Subject (%d টি Exam Part) সফলভাবে Assign Exams-এ সিঙ্ক করা হয়েছে।', $sub_cnt, $part_cnt),
                'subjects'      => $sub_cnt,
                'parts_written' => $part_cnt,
            ];
        } catch (Throwable $e) {
            if ($own_tx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'msg' => 'সিঙ্ক ব্যর্থ হয়েছে: ' . $e->getMessage(), 'subjects' => 0, 'parts_written' => 0];
        }
    }
}
