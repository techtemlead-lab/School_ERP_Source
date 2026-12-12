<?php
// config/result_v2_engine.php
// Unified Result Module v2 Engine — Custom Exam Types, Dynamic Mark Components,
// Exam Blueprints, Auto-Pull Calculation, Presets, and Custom Result Theme Config.

require_once __DIR__ . '/report_card_helpers.php';
require_once __DIR__ . '/result_scope.php';

if (!function_exists('rv2_ensure_schema')) {
function rv2_ensure_schema(PDO $pdo): void
{
    static $done = null;
    if (!$done) { $done = new SplObjectStorage(); }
    if (isset($done[$pdo])) { return; }
    $done[$pdo] = true;

    try {
        // Ensure legacy result tables exist on fresh DBs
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
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_parts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                main_part_id INT NULL,
                part_name VARCHAR(100) NOT NULL,
                part_short_name VARCHAR(30) NOT NULL,
                calc_method VARCHAR(20) NOT NULL DEFAULT 'Average',
                sub_part_full_marks DECIMAL(6,2) NULL,
                rank INT NOT NULL DEFAULT 1,
                term_combine_method VARCHAR(20) NOT NULL DEFAULT 'None',
                attach_scope VARCHAR(20) NOT NULL DEFAULT 'Every Term',
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_session (session_id),
                KEY idx_main_part (main_part_id)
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
                KEY idx_class (class_id), KEY idx_session (session_id)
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
                shift_id INT NOT NULL,
                section_id INT NOT NULL,
                student_id INT NOT NULL,
                marks_obtained DECIMAL(6,2) NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_mark (term_id, part_id, subject_id, student_id),
                KEY idx_lookup (class_id, shift_id, section_id, term_id, part_id, subject_id)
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
                shift_id INT NOT NULL,
                section_id INT NOT NULL,
                student_id INT NOT NULL,
                status ENUM('Present','Absent') NOT NULL DEFAULT 'Absent',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_att (term_id, part_id, subject_id, student_id),
                KEY idx_lookup (class_id, shift_id, section_id, term_id, part_id, subject_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_grade_points (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                grade_letter VARCHAR(10) NOT NULL,
                gpa DECIMAL(4,2) NOT NULL DEFAULT 0.00,
                mark_from DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                mark_to DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                remarks VARCHAR(100) NULL,
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_result_settings (
                id INT PRIMARY KEY DEFAULT 1,
                show_medium_name TINYINT(1) NOT NULL DEFAULT 1,
                show_student_roll_no TINYINT(1) NOT NULL DEFAULT 1,
                show_student_picture_qr TINYINT(1) NOT NULL DEFAULT 0,
                add_watermark_background TINYINT(1) NOT NULL DEFAULT 1,
                show_banner_instead_logo TINYINT(1) NOT NULL DEFAULT 0,
                pass_fail_summary_merit_list TINYINT(1) NOT NULL DEFAULT 1,
                merit_list_with_subjects TINYINT(1) NOT NULL DEFAULT 1,
                show_final_grade_letter_point TINYINT(1) NOT NULL DEFAULT 1,
                show_subject_grade_letter TINYINT(1) NOT NULL DEFAULT 1,
                show_subject_grade_point TINYINT(1) NOT NULL DEFAULT 1,
                show_result_remarks TINYINT(1) NOT NULL DEFAULT 1,
                show_working_days_attend_absent TINYINT(1) NOT NULL DEFAULT 1,
                show_absent_count TINYINT(1) NOT NULL DEFAULT 1,
                write_manual_attendance_count TINYINT(1) NOT NULL DEFAULT 1,
                show_discipline_cleanliness TINYINT(1) NOT NULL DEFAULT 1,
                show_interpretation TINYINT(1) NOT NULL DEFAULT 1,
                show_total_subject_fail_count TINYINT(1) NOT NULL DEFAULT 0,
                show_part_marks_calculation TINYINT(1) NOT NULL DEFAULT 1,
                calculate_merit_position_by_marks TINYINT(1) NOT NULL DEFAULT 0,
                enable_merit_tiebreaker TINYINT(1) NOT NULL DEFAULT 1,
                aggregate_result_type VARCHAR(50) NOT NULL DEFAULT 'Terms Wise Percentage',
                report_card_template VARCHAR(50) NOT NULL DEFAULT 'Govt. / MPO',
                report_card_columns_json TEXT NULL,
                strict_elig_att_gate TINYINT(1) NOT NULL DEFAULT 0,
                result_theme_json TEXT NULL,
                left_signature VARCHAR(100) NOT NULL DEFAULT 'Signature of Teacher',
                middle_signature VARCHAR(100) NOT NULL DEFAULT 'Signature of Coordinator',
                right_signature VARCHAR(100) NOT NULL DEFAULT 'Signature of Headmaster',
                body_font_size INT NOT NULL DEFAULT 12,
                body_font_color VARCHAR(10) NOT NULL DEFAULT '#333333',
                institute_name_color VARCHAR(10) NOT NULL DEFAULT '#000080',
                table_header_color VARCHAR(10) NOT NULL DEFAULT '#333333',
                fail_letter_grade_color VARCHAR(10) NOT NULL DEFAULT '#ff0000',
                body_font_style VARCHAR(20) NOT NULL DEFAULT 'Normal',
                gpa_color VARCHAR(10) NOT NULL DEFAULT '#00B1E1',
                remarks_progress_color VARCHAR(10) NOT NULL DEFAULT '#00B1E1',
                table_footer_color VARCHAR(10) NOT NULL DEFAULT '#00B1E1',
                fail_part_marks_color VARCHAR(10) NOT NULL DEFAULT '#ff0000',
                show_powered_by TINYINT(1) NOT NULL DEFAULT 1,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec("INSERT IGNORE INTO exam_result_settings (id) VALUES (1)");
        rc_ensure_result_settings_schema($pdo);
        rc_ensure_result_block_column($pdo);
        rc_ensure_arabic_student_columns($pdo);
        rc_pct_ensure_term_columns($pdo);
        rc_tiebreaker_ensure_table($pdo);

        // Result v2 Core Tables
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS result_v2_exam_types (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                type_key VARCHAR(40) NOT NULL,
                type_name VARCHAR(80) NOT NULL,
                type_name_bn VARCHAR(120) NULL,
                sort_order INT NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_type (session_id, type_key),
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS result_v2_components (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                comp_key VARCHAR(50) NOT NULL,
                label_en VARCHAR(80) NOT NULL,
                label_bn VARCHAR(120) NULL,
                source_type VARCHAR(30) NOT NULL DEFAULT 'manual',
                default_source_pct DECIMAL(6,2) NOT NULL DEFAULT 50.00,
                linked_part_id INT NULL,
                sort_order INT NOT NULL DEFAULT 1,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_comp (session_id, comp_key),
                KEY idx_session (session_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS result_v2_blueprints (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                term_id INT NOT NULL,
                class_id INT NOT NULL,
                exam_type_key VARCHAR(40) NOT NULL DEFAULT 'term',
                blueprint_name VARCHAR(150) NOT NULL DEFAULT '',
                arabic_mode VARCHAR(20) NOT NULL DEFAULT 'separate',
                merit_tiebreak_json TEXT NULL,
                source_term_ids_json TEXT NULL,
                source_calc_mode VARCHAR(30) NOT NULL DEFAULT 'pct',
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_bp (session_id, term_id, class_id),
                KEY idx_term_class (term_id, class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS result_v2_blueprint_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                blueprint_id INT NOT NULL,
                subject_id INT NOT NULL,
                component_id INT NOT NULL,
                max_mark DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                pass_mark DECIMAL(6,2) NOT NULL DEFAULT 0.00,
                source_type VARCHAR(30) NOT NULL DEFAULT 'manual',
                source_term_ids_json TEXT NULL,
                source_pct DECIMAL(6,2) NOT NULL DEFAULT 50.00,
                pass_individual TINYINT(1) NOT NULL DEFAULT 0,
                fail_on_absent TINYINT(1) NOT NULL DEFAULT 1,
                sort_order INT NOT NULL DEFAULT 1,
                UNIQUE KEY uniq_item (blueprint_id, subject_id, component_id),
                KEY idx_bp (blueprint_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (Throwable $e) {
        unset($done[$pdo]);
    }
}
}

if (!function_exists('rv2_seed_defaults')) {
function rv2_seed_defaults(PDO $pdo, int $session_id): void
{
    if ($session_id <= 0) { return; }
    rv2_ensure_schema($pdo);

    try {
        $etCnt = $pdo->prepare("SELECT COUNT(*) FROM result_v2_exam_types WHERE session_id = ?");
        $etCnt->execute([$session_id]);
        if ((int) $etCnt->fetchColumn() === 0) {
            $types = [
                ['monthly',     'Monthly Exam',     'মাসিক পরীক্ষা',    1],
                ['term',        'Term Exam',        'সাময়িক পরীক্ষা',   2],
                ['half_yearly', 'Half Yearly Exam', 'অর্ধবার্ষিক পরীক্ষা', 3],
                ['annual',      'Annual Exam',      'বার্ষিক পরীক্ষা',   4],
                ['model_test',  'Model Test',       'মডেল টেস্ট',       5],
            ];
            $ins = $pdo->prepare(
                "INSERT IGNORE INTO result_v2_exam_types (session_id, type_key, type_name, type_name_bn, sort_order, status)
                 VALUES (?, ?, ?, ?, ?, 'Active')"
            );
            foreach ($types as $t) {
                $ins->execute([$session_id, $t[0], $t[1], $t[2], $t[3]]);
            }
        }

        $compCnt = $pdo->prepare("SELECT COUNT(*) FROM result_v2_components WHERE session_id = ?");
        $compCnt->execute([$session_id]);
        if ((int) $compCnt->fetchColumn() === 0) {
            $comps = [
                ['monthly_carry', 'Monthly (Auto)',          'মাসিক (অটো)',          'auto_exam_pct', 50.00, 1],
                ['formative',     'Formative',               'ফর্মেটিভ',             'manual',        50.00, 2],
                ['exam_mark',     'Exam Mark',               'পরীক্ষার মার্ক',       'manual',        50.00, 3],
                ['written',       'Written',                 'লিখিত',                'manual',        50.00, 4],
                ['oral',          'Oral',                    'মৌখিক',                'manual',        50.00, 5],
                ['mcq',           'MCQ',                     'বহুনির্বাচনি',         'manual',        50.00, 6],
                ['practical',     'Practical',               'ব্যবহারিক',            'manual',        50.00, 7],
                ['physical',      'Physical / Co-curricular','শারীরিক কার্যক্রম',    'manual',        50.00, 8],
            ];
            $ins = $pdo->prepare(
                "INSERT IGNORE INTO result_v2_components (session_id, comp_key, label_en, label_bn, source_type, default_source_pct, sort_order, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Active')"
            );
            foreach ($comps as $c) {
                $ins->execute([$session_id, $c[0], $c[1], $c[2], $c[3], $c[4], $c[5]]);
            }
        }
    } catch (Throwable $e) {
        // Keep non-fatal if concurrent insert occurs
    }
}
}

if (!function_exists('rv2_get_exam_types')) {
function rv2_get_exam_types(PDO $pdo, int $session_id, bool $active_only = true): array
{
    rv2_seed_defaults($pdo, $session_id);
    $sql = "SELECT * FROM result_v2_exam_types WHERE session_id = ?" . ($active_only ? " AND status = 'Active'" : "") . " ORDER BY sort_order ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute([$session_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
}

if (!function_exists('rv2_get_components')) {
function rv2_get_components(PDO $pdo, int $session_id, bool $active_only = true): array
{
    rv2_seed_defaults($pdo, $session_id);
    $sql = "SELECT * FROM result_v2_components WHERE session_id = ?" . ($active_only ? " AND status = 'Active'" : "") . " ORDER BY sort_order ASC, id ASC";
    $st = $pdo->prepare($sql);
    $st->execute([$session_id]);
    return $st->fetchAll(PDO::FETCH_ASSOC);
}
}

if (!function_exists('rv2_ensure_linked_part')) {
/**
 * Ensures a Result v2 component maps to an active exam_parts row for legacy compatibility.
 */
function rv2_ensure_linked_part(PDO $pdo, int $session_id, array $comp): int
{
    rv2_ensure_schema($pdo);
    $comp_id = (int) ($comp['id'] ?? 0);
    $linked  = (int) ($comp['linked_part_id'] ?? 0);

    if ($linked > 0) {
        $chk = $pdo->prepare("SELECT id FROM exam_parts WHERE id = ? AND session_id = ? LIMIT 1");
        $chk->execute([$linked, $session_id]);
        if ((int) $chk->fetchColumn() > 0) {
            return $linked;
        }
    }

    $label_en = trim((string) ($comp['label_en'] ?? ''));
    $comp_key = trim((string) ($comp['comp_key'] ?? ''));
    if ($label_en === '') {
        $label_en = $comp_key !== '' ? ucwords(str_replace('_', ' ', $comp_key)) : ('Component ' . $comp_id);
    }

    // Try matching existing active exam_parts in this session
    $st = $pdo->prepare("SELECT id, part_name, part_short_name FROM exam_parts WHERE session_id = ? ORDER BY status = 'Active' DESC, rank ASC, id ASC");
    $st->execute([$session_id]);
    $existing_parts = $st->fetchAll(PDO::FETCH_ASSOC);

    $found_id = 0;
    foreach ($existing_parts as $ep) {
        $pn = strtolower(trim((string) $ep['part_name']));
        $ps = strtolower(trim((string) $ep['part_short_name']));
        if ($pn === strtolower($label_en) || $ps === strtolower($label_en)) {
            $found_id = (int) $ep['id'];
            break;
        }
        // Only match canonical keys for direct 1:1 components (written, oral, mcq, practical, formative)
        if (in_array($comp_key, ['formative', 'written', 'oral', 'mcq', 'practical'], true)) {
            if (rc_match_component_key((string) $ep['part_name'], (string) $ep['part_short_name']) === $comp_key) {
                $found_id = (int) $ep['id'];
                break;
            }
        }
    }

    if ($found_id <= 0) {
        $mx = $pdo->prepare("SELECT COALESCE(MAX(rank), 0) FROM exam_parts WHERE session_id = ?");
        $mx->execute([$session_id]);
        $next_rank = (int) $mx->fetchColumn() + 1;
        $short = mb_substr($label_en, 0, 20);
        $ins = $pdo->prepare(
            "INSERT INTO exam_parts (session_id, main_part_id, part_name, part_short_name, calc_method, sub_part_full_marks, rank, term_combine_method, attach_scope, status)
             VALUES (?, NULL, ?, ?, 'Average', NULL, ?, 'None', 'Every Term', 'Active')"
        );
        $ins->execute([$session_id, $label_en, $short, $next_rank]);
        $found_id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare("UPDATE exam_parts SET status = 'Active' WHERE id = ?")->execute([$found_id]);
    }

    if ($comp_id > 0 && $found_id > 0) {
        $pdo->prepare("UPDATE result_v2_components SET linked_part_id = ? WHERE id = ?")->execute([$found_id, $comp_id]);
    }
    return $found_id;
}
}

if (!function_exists('rv2_sync_blueprint_to_legacy')) {
/**
 * Syncs a blueprint's active subject/component allocations into exam_assign_subjects
 * and optionally updates result_merit_tiebreakers for that class.
 */
function rv2_sync_blueprint_to_legacy(PDO $pdo, int $blueprint_id): array
{
    rv2_ensure_schema($pdo);
    $bp_st = $pdo->prepare("SELECT * FROM result_v2_blueprints WHERE id = ? LIMIT 1");
    $bp_st->execute([$blueprint_id]);
    $bp = $bp_st->fetch(PDO::FETCH_ASSOC);
    if (!$bp) {
        return ['ok' => false, 'synced' => 0, 'msg' => 'Blueprint not found'];
    }

    $session_id = (int) $bp['session_id'];
    $term_id    = (int) $bp['term_id'];
    $class_id   = (int) $bp['class_id'];

    $comps = [];
    foreach (rv2_get_components($pdo, $session_id, false) as $c) {
        $comps[(int) $c['id']] = $c;
    }

    $it_st = $pdo->prepare("SELECT * FROM result_v2_blueprint_items WHERE blueprint_id = ? ORDER BY subject_id ASC, sort_order ASC, id ASC");
    $it_st->execute([$blueprint_id]);
    $items = $it_st->fetchAll(PDO::FETCH_ASSOC);

    $subj_totals = [];
    $active_pairs = [];
    foreach ($items as $it) {
        $sid = (int) $it['subject_id'];
        $cid = (int) $it['component_id'];
        $mm  = (float) $it['max_mark'];
        if ($sid <= 0 || $cid <= 0 || $mm <= 0 || !isset($comps[$cid])) { continue; }
        $subj_totals[$sid] = ($subj_totals[$sid] ?? 0.0) + $mm;
    }

    $upsert = $pdo->prepare(
        "INSERT INTO exam_assign_subjects
            (session_id, class_id, term_id, part_id, subject_id, full_mark_subject, mark_for_term_percent, full_mark_exam, pass_mark_exam, pass_individual, fail_on_absent, status)
         VALUES (?, ?, ?, ?, ?, ?, 100.00, ?, ?, ?, ?, 'Active')
         ON DUPLICATE KEY UPDATE
            session_id = VALUES(session_id),
            class_id = VALUES(class_id),
            full_mark_subject = VALUES(full_mark_subject),
            mark_for_term_percent = 100.00,
            full_mark_exam = VALUES(full_mark_exam),
            pass_mark_exam = VALUES(pass_mark_exam),
            pass_individual = VALUES(pass_individual),
            fail_on_absent = VALUES(fail_on_absent),
            status = 'Active'"
    );

    $synced = 0;
    foreach ($items as $it) {
        $sid = (int) $it['subject_id'];
        $cid = (int) $it['component_id'];
        $mm  = round((float) $it['max_mark'], 2);
        if ($sid <= 0 || $cid <= 0 || $mm <= 0 || !isset($comps[$cid])) { continue; }
        $part_id = rv2_ensure_linked_part($pdo, $session_id, $comps[$cid]);
        $comps[$cid]['linked_part_id'] = $part_id;

        $full_sub = round((float) ($subj_totals[$sid] ?? $mm), 2);
        $pm       = round((float) ($it['pass_mark'] ?? 0), 2);
        $p_ind    = ((int) ($it['pass_individual'] ?? 0)) === 1 ? 1 : 0;
        $f_abs    = ((int) ($it['fail_on_absent'] ?? 1)) === 1 ? 1 : 0;

        $upsert->execute([
            $session_id, $class_id, $term_id, $part_id, $sid,
            $full_sub, $mm, $pm, $p_ind, $f_abs,
        ]);
        $active_pairs[$sid . '_' . $part_id] = true;
        $synced++;
    }

    // Deactivate stale exam_assign_subjects rows for this class+term not in this blueprint
    $cur_st = $pdo->prepare("SELECT id, subject_id, part_id FROM exam_assign_subjects WHERE term_id = ? AND class_id = ? AND status = 'Active'");
    $cur_st->execute([$term_id, $class_id]);
    $deact = $pdo->prepare("UPDATE exam_assign_subjects SET status = 'Inactive' WHERE id = ?");
    foreach ($cur_st->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $k = ((int) $row['subject_id']) . '_' . ((int) $row['part_id']);
        if (!isset($active_pairs[$k])) {
            $deact->execute([(int) $row['id']]);
        }
    }

    // Sync merit tie-breaker rules if defined on blueprint
    $tb_raw = trim((string) ($bp['merit_tiebreak_json'] ?? ''));
    if ($tb_raw !== '') {
        $tb_list = json_decode($tb_raw, true);
        if (is_array($tb_list)) {
            $pdo->prepare("DELETE FROM result_merit_tiebreakers WHERE session_id = ? AND class_id = ?")->execute([$session_id, $class_id]);
            $ins_tb = $pdo->prepare(
                "INSERT INTO result_merit_tiebreakers (session_id, class_id, criterion_type, subject_id, priority_order, status)
                 VALUES (?, ?, ?, ?, ?, 'Active')"
            );
            $prio = 1;
            foreach ($tb_list as $tb_item) {
                if (is_numeric($tb_item) && (int) $tb_item > 0) {
                    $ins_tb->execute([$session_id, $class_id, 'subject', (int) $tb_item, $prio++]);
                } elseif (is_array($tb_item)) {
                    $ctype = (string) ($tb_item['type'] ?? 'subject');
                    $csid  = (int) ($tb_item['subject_id'] ?? 0);
                    if ($ctype === 'subject' && $csid > 0) {
                        $ins_tb->execute([$session_id, $class_id, 'subject', $csid, $prio++]);
                    } elseif (in_array($ctype, ['attendance', 'age'], true)) {
                        $ins_tb->execute([$session_id, $class_id, $ctype, null, $prio++]);
                    }
                }
            }
        }
    }

    return ['ok' => true, 'synced' => $synced, 'msg' => 'Synced successfully'];
}
}

if (!function_exists('rv2_compute_auto_marks')) {
/**
 * Computes (and optionally persists into exam_marks) auto-pulled component marks
 * from source terms (e.g. Monthly 50% carry, exact copy, or multi-exam average).
 * Returns [student_id => [subject_id => [component_id => ['value' => float|null, 'source_raw' => float|null, 'source_terms' => int]]]].
 */
function rv2_compute_auto_marks(PDO $pdo, int $blueprint_id, int $class_id, int $shift_id, int $section_id, array $student_ids, array $subject_ids = [], bool $persist = false): array
{
    rv2_ensure_schema($pdo);
    $student_ids = array_values(array_unique(array_filter(array_map('intval', $student_ids))));
    if ($blueprint_id <= 0 || !$student_ids) {
        return [];
    }

    $bp_st = $pdo->prepare("SELECT * FROM result_v2_blueprints WHERE id = ? LIMIT 1");
    $bp_st->execute([$blueprint_id]);
    $bp = $bp_st->fetch(PDO::FETCH_ASSOC);
    if (!$bp) {
        return [];
    }

    $session_id = (int) $bp['session_id'];
    $term_id    = (int) $bp['term_id'];
    $bp_sources = json_decode((string) ($bp['source_term_ids_json'] ?? '[]'), true);
    if (!is_array($bp_sources)) { $bp_sources = []; }
    $bp_sources = array_values(array_unique(array_filter(array_map('intval', $bp_sources))));

    $comps = [];
    foreach (rv2_get_components($pdo, $session_id, false) as $c) {
        $comps[(int) $c['id']] = $c;
    }

    $sql = "SELECT * FROM result_v2_blueprint_items WHERE blueprint_id = ? AND max_mark > 0 AND source_type IN ('auto_exam_pct','auto_exam_exact','auto_exam_avg')";
    $params = [$blueprint_id];
    $subject_ids = array_values(array_unique(array_filter(array_map('intval', $subject_ids))));
    if ($subject_ids) {
        $sql .= " AND subject_id IN (" . implode(',', array_fill(0, count($subject_ids), '?')) . ")";
        $params = array_merge($params, $subject_ids);
    }
    $it_st = $pdo->prepare($sql);
    $it_st->execute($params);
    $auto_items = $it_st->fetchAll(PDO::FETCH_ASSOC);
    if (!$auto_items) {
        return [];
    }

    // Gather all needed source term IDs and subject IDs
    $all_src_terms = $bp_sources;
    $target_subjs  = [];
    foreach ($auto_items as $it) {
        $target_subjs[(int) $it['subject_id']] = true;
        $isrc = json_decode((string) ($it['source_term_ids_json'] ?? '[]'), true);
        if (is_array($isrc)) {
            foreach ($isrc as $st_id) {
                if ((int) $st_id > 0) { $all_src_terms[] = (int) $st_id; }
            }
        }
    }
    $all_src_terms = array_values(array_unique(array_filter($all_src_terms)));
    $target_sids   = array_keys($target_subjs);
    if (!$all_src_terms || !$target_sids) {
        return [];
    }

    // Fetch raw marks from source terms (summed per term+subject+student across parts)
    $in_t = implode(',', array_fill(0, count($all_src_terms), '?'));
    $in_s = implode(',', array_fill(0, count($target_sids), '?'));
    $in_u = implode(',', array_fill(0, count($student_ids), '?'));

    $raw = []; // [student_id][subject_id][src_term_id] = float
    $subj_has_any = []; // [src_term_id][subject_id] = true
    $mk = $pdo->prepare(
        "SELECT student_id, subject_id, term_id, SUM(marks_obtained) AS total_m, COUNT(marks_obtained) AS cnt
         FROM exam_marks
         WHERE term_id IN ($in_t) AND subject_id IN ($in_s) AND student_id IN ($in_u)
         GROUP BY student_id, subject_id, term_id"
    );
    $mk->execute(array_merge($all_src_terms, $target_sids, $student_ids));
    foreach ($mk->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((int) ($r['cnt'] ?? 0) > 0 && $r['total_m'] !== null) {
            $stid = (int) $r['student_id'];
            $sid  = (int) $r['subject_id'];
            $tid  = (int) $r['term_id'];
            $raw[$stid][$sid][$tid] = (float) $r['total_m'];
            $subj_has_any[$tid][$sid] = true;
        }
    }

    // Explicit Absent map in target term so we never overwrite an explicit Absent with Present
    $target_absent = [];
    if ($persist) {
        $at = $pdo->prepare(
            "SELECT student_id, subject_id, part_id FROM exam_attendance_subject
             WHERE term_id = ? AND subject_id IN ($in_s) AND student_id IN ($in_u) AND status = 'Absent'"
        );
        $at->execute(array_merge([$term_id], $target_sids, $student_ids));
        foreach ($at->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $target_absent[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['part_id']] = true;
        }
    }

    $upsert_mk = $persist ? $pdo->prepare(
        "INSERT INTO exam_marks (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained)"
    ) : null;

    $upsert_att = $persist ? $pdo->prepare(
        "INSERT INTO exam_attendance_subject (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Present')
         ON DUPLICATE KEY UPDATE status = IF(status = 'Absent', 'Absent', 'Present')"
    ) : null;

    $out = [];
    foreach ($auto_items as $it) {
        $sid     = (int) $it['subject_id'];
        $cid     = (int) $it['component_id'];
        $max_m   = (float) $it['max_mark'];
        $stype   = (string) $it['source_type'];
        $spct    = (float) ($it['source_pct'] ?? 50.0);

        $item_src = json_decode((string) ($it['source_term_ids_json'] ?? '[]'), true);
        $src_list = (is_array($item_src) && $item_src) ? array_values(array_unique(array_filter(array_map('intval', $item_src)))) : $bp_sources;
        if (!$src_list) { continue; }

        $part_id = isset($comps[$cid]) ? rv2_ensure_linked_part($pdo, $session_id, $comps[$cid]) : 0;
        if (isset($comps[$cid])) { $comps[$cid]['linked_part_id'] = $part_id; }

        $any_entered_for_subj = false;
        foreach ($src_list as $src_tid) {
            if (!empty($subj_has_any[$src_tid][$sid])) { $any_entered_for_subj = true; break; }
        }

        foreach ($student_ids as $stid) {
            $vals = [];
            foreach ($src_list as $src_tid) {
                if (isset($raw[$stid][$sid][$src_tid])) {
                    $vals[] = (float) $raw[$stid][$sid][$src_tid];
                }
            }
            $computed = null;
            $raw_val  = null;
            if ($vals) {
                if ($stype === 'auto_exam_exact') {
                    $raw_val = array_sum($vals);
                    $computed = min($max_m, round($raw_val, 2));
                } elseif ($stype === 'auto_exam_avg') {
                    $raw_val = array_sum($vals) / count($vals);
                    $computed = min($max_m, round($raw_val, 2));
                } else { // auto_exam_pct
                    $raw_val = count($vals) === 1 ? $vals[0] : (array_sum($vals) / count($vals));
                    $computed = min($max_m, round($raw_val * ($spct / 100.0), 2));
                }
            } elseif ($any_entered_for_subj) {
                // Source exam has marks for this subject, student scored 0 / absent in source
                $raw_val  = 0.0;
                $computed = 0.0;
            }

            $out[$stid][$sid][$cid] = [
                'value'        => $computed,
                'source_raw'   => $raw_val,
                'source_terms' => count($vals),
            ];

            if ($persist && $part_id > 0 && $computed !== null && empty($target_absent[$stid][$sid][$part_id])) {
                $upsert_mk->execute([$session_id, $term_id, $part_id, $sid, $class_id, $shift_id, $section_id, $stid, $computed]);
                $upsert_att->execute([$session_id, $term_id, $part_id, $sid, $class_id, $shift_id, $section_id, $stid]);
            }
        }
    }

    return $out;
}
}

if (!function_exists('rv2_subject_is_core_for_annual_primary')) {
function rv2_subject_is_core_for_annual_primary(string $subject_name): bool
{
    $s = mb_strtolower(trim($subject_name), 'UTF-8');
    // Core 100-mark subjects: Bangla, English, Math, Bangladesh & Global Studies (BGS), Islam, Arabic
    $core_patterns = [
        'bangla', 'bengali', 'বাংলা',
        'english', 'ইংরেজি',
        'math', 'mathematics', 'গণিত',
        'bgs', 'global', 'বিশ্বপরিচয়', 'বিশ্বপরিচয়', 'বাংলাদেশ ও বিশ্ব',
        'islam', 'islamic', 'নৈতিক', 'ইসলাম',
        'arabic', 'আরবি', 'আরবী', 'quran', 'কুরআন',
    ];
    foreach ($core_patterns as $pat) {
        if (mb_strpos($s, $pat, 0, 'UTF-8') !== false) {
            return true;
        }
    }
    return false;
}
}

if (!function_exists('rv2_match_tiebreak_subjects')) {
function rv2_match_tiebreak_subjects(array $subjects, array $priority_groups): array
{
    $matched_ids = [];
    foreach ($priority_groups as $patterns) {
        foreach ($subjects as $sub) {
            $sid = (int) $sub['id'];
            if (in_array($sid, $matched_ids, true)) { continue; }
            $nm = mb_strtolower(trim((string) $sub['subject_name']), 'UTF-8');
            foreach ($patterns as $pat) {
                if (mb_strpos($nm, $pat, 0, 'UTF-8') !== false) {
                    $matched_ids[] = $sid;
                    break 2;
                }
            }
        }
    }
    return $matched_ids;
}
}

if (!function_exists('rv2_apply_preset')) {
/**
 * Applies a pre-built exam mark blueprint preset across one or more classes for a term.
 */
function rv2_apply_preset(PDO $pdo, int $session_id, int $term_id, array $class_ids, string $preset_key, array $source_term_ids = []): array
{
    rv2_seed_defaults($pdo, $session_id);
    $class_ids = array_values(array_unique(array_filter(array_map('intval', $class_ids))));
    $source_term_ids = array_values(array_unique(array_filter(array_map('intval', $source_term_ids))));
    if ($session_id <= 0 || $term_id <= 0 || !$class_ids) {
        return ['ok' => false, 'msg' => 'Session, Exam Term ও অন্তত একটি Class সিলেক্ট করুন।'];
    }

    $comps_by_key = [];
    foreach (rv2_get_components($pdo, $session_id, true) as $c) {
        $comps_by_key[$c['comp_key']] = $c;
    }

    $term_st = $pdo->prepare("SELECT term_name FROM exam_terms WHERE id = ? LIMIT 1");
    $term_st->execute([$term_id]);
    $term_name = (string) ($term_st->fetchColumn() ?: 'Exam');

    $exam_type_key = 'term';
    if (in_array($preset_key, ['annual_2026_junior', 'annual_2026_primary'], true)) {
        $exam_type_key = 'annual';
    } elseif ($preset_key === 'monthly_full_components') {
        $exam_type_key = 'monthly';
    }

    $src_json = json_encode($source_term_ids);
    $applied_classes = 0;
    $applied_items = 0;

    $bp_upsert = $pdo->prepare(
        "INSERT INTO result_v2_blueprints (session_id, term_id, class_id, exam_type_key, blueprint_name, arabic_mode, merit_tiebreak_json, source_term_ids_json, source_calc_mode, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pct', 'Active')
         ON DUPLICATE KEY UPDATE
            exam_type_key = VALUES(exam_type_key),
            blueprint_name = VALUES(blueprint_name),
            arabic_mode = VALUES(arabic_mode),
            merit_tiebreak_json = VALUES(merit_tiebreak_json),
            source_term_ids_json = VALUES(source_term_ids_json),
            status = 'Active'"
    );
    $bp_find = $pdo->prepare("SELECT id FROM result_v2_blueprints WHERE session_id = ? AND term_id = ? AND class_id = ? LIMIT 1");
    $item_ins = $pdo->prepare(
        "INSERT INTO result_v2_blueprint_items (blueprint_id, subject_id, component_id, max_mark, pass_mark, source_type, source_term_ids_json, source_pct, pass_individual, fail_on_absent, sort_order)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );

    foreach ($class_ids as $cid) {
        $sub_st = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
        $sub_st->execute([$cid]);
        $subjects = $sub_st->fetchAll(PDO::FETCH_ASSOC);
        if (!$subjects) { continue; }

        $arabic_mode = ($preset_key === 'annual_2026_primary') ? 'separate' : 'separate';
        $tie_sids = [];
        if ($preset_key === 'annual_2026_junior') {
            $tie_sids = rv2_match_tiebreak_subjects($subjects, [
                ['arabic', 'আরবি', 'আরবী'],
                ['english', 'ইংরেজি'],
                ['math', 'গণিত'],
                ['bangla', 'বাংলা'],
            ]);
        } elseif ($preset_key === 'annual_2026_primary') {
            $tie_sids = rv2_match_tiebreak_subjects($subjects, [
                ['english', 'ইংরেজি'],
                ['math', 'গণিত'],
                ['bangla', 'বাংলা'],
            ]);
        }

        $tie_json = $tie_sids ? json_encode(array_map(static fn($id) => ['type' => 'subject', 'subject_id' => $id], $tie_sids)) : null;
        $bp_upsert->execute([$session_id, $term_id, $cid, $exam_type_key, $term_name . ' (' . $preset_key . ')', $arabic_mode, $tie_json, $src_json]);
        $bp_find->execute([$session_id, $term_id, $cid]);
        $bp_id = (int) $bp_find->fetchColumn();
        if ($bp_id <= 0) { continue; }

        $pdo->prepare("DELETE FROM result_v2_blueprint_items WHERE blueprint_id = ?")->execute([$bp_id]);

        foreach ($subjects as $sub) {
            $sid = (int) $sub['id'];
            $allocs = []; // [comp_key, max_mark, pass_mark, source_type, source_pct, pass_individual, fail_on_absent]

            if ($preset_key === 'annual_2026_junior') {
                // Play, Nursery, KG: all subjects 50 = 5 + 5 + 40
                $allocs = [
                    ['monthly_carry', 5,  0, 'auto_exam_pct', 50, 0, 0],
                    ['formative',     5,  0, 'manual',        50, 0, 1],
                    ['exam_mark',     40, 0, 'manual',        50, 0, 1],
                ];
            } elseif ($preset_key === 'annual_2026_primary') {
                $is_core = rv2_subject_is_core_for_annual_primary((string) $sub['subject_name']);
                if ($is_core) {
                    $allocs = [
                        ['monthly_carry', 10, 0, 'auto_exam_pct', 50, 0, 0],
                        ['formative',     10, 0, 'manual',        50, 0, 1],
                        ['exam_mark',     80, 0, 'manual',        50, 0, 1],
                    ];
                } else {
                    $allocs = [
                        ['monthly_carry', 5,  0, 'auto_exam_pct', 50, 0, 0],
                        ['formative',     5,  0, 'manual',        50, 0, 1],
                        ['exam_mark',     40, 0, 'manual',        50, 0, 1],
                    ];
                }
            } elseif ($preset_key === 'monthly_full_components') {
                $allocs = [
                    ['written',   30, 0, 'manual', 50, 0, 1],
                    ['oral',      10, 0, 'manual', 50, 0, 1],
                    ['formative',  5, 0, 'manual', 50, 0, 1],
                    ['physical',   5, 0, 'manual', 50, 0, 1],
                ];
            } elseif ($preset_key === 'standard_board') {
                $allocs = [
                    ['written', 70, 23, 'manual', 50, 1, 1],
                    ['mcq',     30, 10, 'manual', 50, 1, 1],
                ];
            } else { // simple_single
                $allocs = [
                    ['exam_mark', 100, 33, 'manual', 50, 1, 1],
                ];
            }

            $ord = 1;
            foreach ($allocs as $a) {
                $ckey = $a[0];
                if (!isset($comps_by_key[$ckey])) { continue; }
                $comp_id = (int) $comps_by_key[$ckey]['id'];
                $item_ins->execute([
                    $bp_id, $sid, $comp_id, $a[1], $a[2], $a[3], $src_json, $a[4], $a[5], $a[6], $ord++,
                ]);
                $applied_items++;
            }
        }

        rv2_sync_blueprint_to_legacy($pdo, $bp_id);
        $applied_classes++;
    }

    return [
        'ok' => $applied_classes > 0,
        'classes' => $applied_classes,
        'items' => $applied_items,
        'msg' => $applied_classes > 0
            ? "{$applied_classes}টি ক্লাসে প্রিসেট প্রয়োগ ও সিঙ্ক করা হয়েছে ({$applied_items}টি এন্ট্রি)।"
            : 'নির্বাচিত ক্লাসগুলোতে কোনো সক্রিয় Subject পাওয়া যায়নি।',
    ];
}
}

if (!function_exists('rv2_seed_bd_grades')) {
function rv2_seed_bd_grades(PDO $pdo, int $session_id): int
{
    if ($session_id <= 0) { return 0; }
    rv2_ensure_schema($pdo);
    $chk = $pdo->prepare("SELECT COUNT(*) FROM exam_grade_points WHERE session_id = ?");
    $chk->execute([$session_id]);
    if ((int) $chk->fetchColumn() > 0) { return 0; }

    $bands = [
        ['A+', 5.00, 80, 100, 'Outstanding'],
        ['A',  4.00, 70,  79.99, 'Excellent'],
        ['A-', 3.50, 60,  69.99, 'Very Good'],
        ['B',  3.00, 50,  59.99, 'Good'],
        ['C',  2.00, 40,  49.99, 'Satisfactory'],
        ['D',  1.00, 33,  39.99, 'Pass'],
        ['F',  0.00,  0,  32.99, 'Fail'],
    ];
    $ins = $pdo->prepare(
        "INSERT INTO exam_grade_points (session_id, grade_letter, gpa, mark_from, mark_to, remarks) VALUES (?, ?, ?, ?, ?, ?)"
    );
    foreach ($bands as $b) {
        $ins->execute([$session_id, $b[0], $b[1], $b[2], $b[3], $b[4]]);
    }
    return count($bands);
}
}

if (!function_exists('rv2_get_theme_config')) {
function rv2_get_theme_config(PDO $pdo): array
{
    rv2_ensure_schema($pdo);
    $row = $pdo->query("SELECT * FROM exam_result_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $theme_extra = json_decode((string) ($row['result_theme_json'] ?? '{}'), true);
    if (!is_array($theme_extra)) { $theme_extra = []; }

    $avail = rc_available_result_columns($pdo);
    $cols  = rc_normalize_selected_columns($row['report_card_columns_json'] ?? '', $avail);

    return [
        'settings'              => $row,
        'theme'                 => $theme_extra + [
            'layout_style'       => $row['report_card_template'] ?? 'Custom Column Breakdown',
            'arabic_default_mode'=> 'separate',
            'header_style'       => 'classic_crest',
            'compact_density'    => 'normal',
            'show_merit_badge'   => 1,
            'show_grade_scale'   => 1,
        ],
        'columns'               => $cols,
        'available_columns'     => $avail,
        'strict_elig_att_gate'  => ((int) ($row['strict_elig_att_gate'] ?? 0)) === 1,
    ];
}
}

if (!function_exists('rv2_save_theme_config')) {
function rv2_save_theme_config(PDO $pdo, array $cfg): void
{
    rv2_ensure_schema($pdo);
    $avail = rc_available_result_columns($pdo);
    $cols  = rc_normalize_selected_columns($cfg['columns'] ?? [], $avail);
    $cols_json = json_encode(array_values($cols));

    $theme_json = json_encode($cfg['theme'] ?? []);
    $template   = (string) ($cfg['report_card_template'] ?? 'Custom Column Breakdown');
    $agg_type   = (string) ($cfg['aggregate_result_type'] ?? 'Terms Wise Percentage');
    $strict     = !empty($cfg['strict_elig_att_gate']) ? 1 : 0;

    $allowed_toggles = [
        'show_medium_name', 'show_student_roll_no', 'show_student_picture_qr', 'add_watermark_background',
        'show_banner_instead_logo', 'pass_fail_summary_merit_list', 'merit_list_with_subjects',
        'show_final_grade_letter_point', 'show_subject_grade_letter', 'show_subject_grade_point',
        'show_result_remarks', 'show_working_days_attend_absent', 'show_absent_count',
        'write_manual_attendance_count', 'show_discipline_cleanliness', 'show_interpretation',
        'show_total_subject_fail_count', 'show_part_marks_calculation', 'calculate_merit_position_by_marks',
        'enable_merit_tiebreaker', 'show_powered_by',
    ];
    $allowed_text = [
        'left_signature', 'middle_signature', 'right_signature',
        'body_font_color', 'institute_name_color', 'table_header_color', 'fail_letter_grade_color',
        'gpa_color', 'remarks_progress_color', 'table_footer_color', 'fail_part_marks_color',
        'body_font_style',
    ];

    $sets = [
        'report_card_template = ?',
        'report_card_columns_json = ?',
        'result_theme_json = ?',
        'aggregate_result_type = ?',
        'strict_elig_att_gate = ?',
    ];
    $params = [$template, $cols_json, $theme_json, $agg_type, $strict];

    foreach ($allowed_toggles as $tk) {
        if (array_key_exists($tk, $cfg)) {
            $sets[] = "{$tk} = ?";
            $params[] = !empty($cfg[$tk]) ? 1 : 0;
        }
    }
    foreach ($allowed_text as $txk) {
        if (array_key_exists($txk, $cfg)) {
            $sets[] = "{$txk} = ?";
            $params[] = trim((string) $cfg[$txk]);
        }
    }
    if (isset($cfg['body_font_size'])) {
        $sets[] = 'body_font_size = ?';
        $params[] = max(9, min(22, (int) $cfg['body_font_size']));
    }

    $sql = "UPDATE exam_result_settings SET " . implode(', ', $sets) . " WHERE id = 1";
    $pdo->prepare($sql)->execute($params);
}
}
