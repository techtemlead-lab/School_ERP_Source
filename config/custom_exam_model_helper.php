<?php
/**
 * config/custom_exam_model_helper.php
 * Reusable Custom Result Model Builder helper.
 * Lets each school compose per-class exam structures using percentage weights:
 * source exams (e.g. Monthly 10%) + optional Formative (10%) + remaining Main Exam (80%),
 * plus subject full marks and part distribution with strict validation.
 */

if (!function_exists('cem_ensure_schema')) {
    /**
     * Create result_custom_models table idempotently.
     */
    function cem_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $key = function_exists('spl_object_id') ? (string) spl_object_id($pdo) : 'default';
        if (!empty($done[$key])) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS result_custom_models (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                model_name VARCHAR(150) NOT NULL,
                target_term_id INT NOT NULL,
                class_ids_json TEXT NOT NULL,
                source_exams_json TEXT NOT NULL,
                has_formative TINYINT(1) NOT NULL DEFAULT 0,
                formative_pct DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                exam_pct DECIMAL(6,2) NOT NULL DEFAULT 100.00,
                subjects_json TEXT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_session_term (session_id, target_term_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done[$key] = true;
    }
}

if (!function_exists('cem_validate_weights')) {
    /**
     * Validate percentage weights for source exams and optional Formative mark.
     * Ensures all weights are non-negative and leave strictly > 0% for the main exam.
     *
     * @param array<int, array{term_id:int, weight_pct:float}> $source_exams
     * @return array{ok:bool, source_sum:float, formative_pct:float, exam_pct:float, error:string}
     */
    function cem_validate_weights(array $source_exams, bool $has_formative, float $formative_pct): array
    {
        $source_sum = 0.0;
        foreach ($source_exams as $se) {
            $w = round((float) ($se['weight_pct'] ?? 0), 2);
            if ($w < 0) {
                return [
                    'ok' => false, 'source_sum' => 0.0, 'formative_pct' => 0.0, 'exam_pct' => 0.0,
                    'error' => 'কোনো পরীক্ষার ওয়েট (%) ঋণাত্মক হতে পারবে না।',
                ];
            }
            $source_sum += $w;
        }
        $source_sum = round($source_sum, 2);

        $fp = $has_formative ? round($formative_pct, 2) : 0.0;
        if ($fp < 0) {
            return [
                'ok' => false, 'source_sum' => $source_sum, 'formative_pct' => 0.0, 'exam_pct' => 0.0,
                'error' => 'Formative ওয়েট (%) ঋণাত্মক হতে পারবে না।',
            ];
        }

        $exam_pct = round(100.0 - $source_sum - $fp, 2);
        if ($exam_pct <= 0) {
            return [
                'ok' => false, 'source_sum' => $source_sum, 'formative_pct' => $fp, 'exam_pct' => $exam_pct,
                'error' => sprintf('মোট অতিরিক্ত ওয়েট (%.2f%% + %.2f%% = %.2f%%) ১০০%% এর কম হতে হবে, যাতে মূল পরীক্ষার জন্য > 0%% থাকে।', $source_sum, $fp, $source_sum + $fp),
            ];
        }

        return [
            'ok'            => true,
            'source_sum'    => $source_sum,
            'formative_pct' => $fp,
            'exam_pct'      => $exam_pct,
            'error'         => '',
        ];
    }
}

if (!function_exists('cem_ensure_formative_part')) {
    /**
     * Find or create an active 'Formative' exam part for the given session.
     */
    function cem_ensure_formative_part(PDO $pdo, int $session_id): int
    {
        $st = $pdo->prepare("SELECT id FROM exam_parts WHERE session_id = ? AND LOWER(part_name) = 'formative' LIMIT 1");
        $st->execute([$session_id]);
        $pid = (int) ($st->fetchColumn() ?: 0);
        if ($pid > 0) {
            $pdo->prepare("UPDATE exam_parts SET status = 'Active' WHERE id = ?")->execute([$pid]);
            return $pid;
        }
        $pdo->prepare(
            "INSERT INTO exam_parts (session_id, main_part_id, part_name, part_short_name, calc_method, rank, term_combine_method, attach_scope, status)
             VALUES (?, NULL, 'Formative', 'Formative', 'Percentage', 9, 'Percentage', 'Every Term', 'Active')"
        )->execute([$session_id]);
        return (int) $pdo->lastInsertId();
    }
}

if (!function_exists('cem_apply_custom_model')) {
    /**
     * Apply a saved Custom Result Model to exam_terms, formative_settings, academic_subjects, and exam_assign_subjects.
     *
     * @return array{ok:bool, msg:string, subjects:int, classes:int}
     */
    function cem_apply_custom_model(PDO $pdo, int $model_id): array
    {
        cem_ensure_schema($pdo);
        $st = $pdo->prepare("SELECT * FROM result_custom_models WHERE id = ? LIMIT 1");
        $st->execute([$model_id]);
        $model = $st->fetch(PDO::FETCH_ASSOC);
        if (!$model) {
            return ['ok' => false, 'msg' => 'Custom Model পাওয়া যায়নি।', 'subjects' => 0, 'classes' => 0];
        }

        $session_id     = (int) $model['session_id'];
        $target_term_id = (int) $model['target_term_id'];
        $class_ids      = array_values(array_unique(array_filter(array_map('intval', json_decode((string) $model['class_ids_json'], true) ?: []))));
        $source_exams   = json_decode((string) $model['source_exams_json'], true) ?: [];
        $has_formative  = !empty($model['has_formative']);
        $formative_pct  = round((float) $model['formative_pct'], 2);
        $subjects_cfg   = json_decode((string) $model['subjects_json'], true) ?: [];

        $w_chk = cem_validate_weights($source_exams, $has_formative, $formative_pct);
        if (!$w_chk['ok']) {
            return ['ok' => false, 'msg' => $w_chk['error'], 'subjects' => 0, 'classes' => 0];
        }
        $exam_pct = $w_chk['exam_pct'];

        // Ensure core tables exist
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS formative_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                class_id INT NOT NULL,
                subject_id INT NOT NULL DEFAULT 0,
                term_id INT NOT NULL DEFAULT 0,
                part_id INT NOT NULL DEFAULT 0,
                mode VARCHAR(20) NOT NULL DEFAULT 'Direct',
                full_mark DECIMAL(6,2) NOT NULL DEFAULT 10,
                aggregate_method VARCHAR(20) NOT NULL DEFAULT 'Average',
                best_n INT NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_scope (session_id, class_id, subject_id, term_id)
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

        $has_full_marks_col = false;
        try {
            $has_full_marks_col = (bool) $pdo->query("SHOW COLUMNS FROM academic_subjects LIKE 'full_marks'")->fetch();
        } catch (Throwable $e) {
            $has_full_marks_col = false;
        }

        $own_tx = !$pdo->inTransaction();
        if ($own_tx) {
            $pdo->beginTransaction();
        }
        try {
            // 1. Update target term formative_weight_pct
            $pdo->prepare("UPDATE exam_terms SET parent_term_id = NULL, formative_weight_pct = ? WHERE id = ?")
                ->execute([$has_formative && $formative_pct > 0 ? $formative_pct : null, $target_term_id]);

            // 2. Link selected source exams as Sub Terms with percentage weight
            foreach ($source_exams as $se) {
                $stid = (int) ($se['term_id'] ?? 0);
                $sw   = round((float) ($se['weight_pct'] ?? 0), 2);
                if ($stid > 0 && $stid !== $target_term_id && $sw > 0) {
                    $pdo->prepare("UPDATE exam_terms SET parent_term_id = ?, weight_pct = ? WHERE id = ?")
                        ->execute([$target_term_id, $sw, $stid]);
                }
            }

            // 3. Ensure Formative exam part & formative_settings for selected classes
            $formative_part_id = 0;
            if ($has_formative && $formative_pct > 0) {
                $formative_part_id = cem_ensure_formative_part($pdo, $session_id);
                $fs_up = $pdo->prepare(
                    "INSERT INTO formative_settings (session_id, class_id, subject_id, term_id, part_id, mode, full_mark, aggregate_method, best_n, status)
                     VALUES (?, ?, 0, ?, ?, 'Direct', ?, 'Average', 1, 'Active')
                     ON DUPLICATE KEY UPDATE part_id = VALUES(part_id), mode = 'Direct', full_mark = VALUES(full_mark), status = 'Active'"
                );
                foreach ($class_ids as $cid) {
                    $fs_up->execute([$session_id, $cid, $target_term_id, $formative_part_id, $formative_pct]);
                }
            }

            // 4. Upsert subject full_marks + exam_assign_subjects
            $up_eas = $pdo->prepare(
                "INSERT INTO exam_assign_subjects
                    (session_id, class_id, term_id, part_id, subject_id, full_mark_subject, mark_for_term_percent, full_mark_exam, pass_mark_exam, pass_individual, fail_on_absent, status)
                 VALUES (?, ?, ?, ?, ?, ?, 100.00, ?, ?, ?, ?, 'Active')
                 ON DUPLICATE KEY UPDATE
                    session_id = VALUES(session_id),
                    class_id = VALUES(class_id),
                    full_mark_subject = VALUES(full_mark_subject),
                    full_mark_exam = VALUES(full_mark_exam),
                    pass_mark_exam = VALUES(pass_mark_exam),
                    pass_individual = VALUES(pass_individual),
                    fail_on_absent = VALUES(fail_on_absent),
                    status = 'Active'"
            );
            $upd_fm = $has_full_marks_col
                ? $pdo->prepare("UPDATE academic_subjects SET full_marks = ? WHERE id = ?")
                : null;

            $sub_cnt = 0;
            foreach ($subjects_cfg as $sc) {
                $cid = (int) ($sc['class_id'] ?? 0);
                $sid = (int) ($sc['subject_id'] ?? 0);
                $fm  = round((float) ($sc['full_mark'] ?? 0), 2);
                $pm  = round((float) ($sc['pass_mark'] ?? ($fm * 0.33)), 2);
                $parts = is_array($sc['parts'] ?? null) ? $sc['parts'] : [];
                $pi = !empty($sc['pass_individual']) ? 1 : 0;
                $fa = isset($sc['fail_on_absent']) ? (!empty($sc['fail_on_absent']) ? 1 : 0) : 1;

                if ($sid <= 0 || $cid <= 0 || $fm <= 0) {
                    continue;
                }
                if ($upd_fm) {
                    $upd_fm->execute([$fm, $sid]);
                }

                $target_exam_mark = round($fm * ($exam_pct / 100.0), 2);
                foreach ($parts as $pid_raw => $pval_raw) {
                    $pid = (int) $pid_raw;
                    $pval = round((float) $pval_raw, 2);
                    if ($pid <= 0 || $pval <= 0 || $pid === $formative_part_id) {
                        continue;
                    }
                    $part_pass = $target_exam_mark > 0 ? round(($pval / $target_exam_mark) * ($pm * ($exam_pct / 100.0)), 2) : 0.0;
                    $up_eas->execute([$session_id, $cid, $target_term_id, $pid, $sid, $fm, $pval, $part_pass, $pi, $fa]);
                }

                if ($has_formative && $formative_pct > 0 && $formative_part_id > 0) {
                    $form_fm = round($fm * ($formative_pct / 100.0), 2);
                    $up_eas->execute([$session_id, $cid, $target_term_id, $formative_part_id, $sid, $fm, $form_fm, 0.0, 0, 0]);
                }
                $sub_cnt++;
            }

            if ($own_tx) {
                $pdo->commit();
            }
            return [
                'ok'       => true,
                'msg'      => sprintf('Custom Model সফলভাবে প্রয়োগ হয়েছে (%d টি ক্লাস, %d টি সাবজেক্ট; Main Exam %.2f%%)।', count($class_ids), $sub_cnt, $exam_pct),
                'subjects' => $sub_cnt,
                'classes'  => count($class_ids),
            ];
        } catch (Throwable $e) {
            if ($own_tx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return ['ok' => false, 'msg' => 'প্রয়োগ করতে সমস্যা হয়েছে: ' . $e->getMessage(), 'subjects' => 0, 'classes' => 0];
        }
    }
}
