<?php
/**
 * config/exam_master_settings_helper.php
 * Self-healing schema and loader for Exam Module > Exam Master Settings.
 */

require_once __DIR__ . '/seat_card_helper.php';
require_once __DIR__ . '/exam_blank_sheet_helper.php';

if (!function_exists('ems_defaults')) {
    /**
     * Default configuration values for Exam Master Settings.
     */
    function ems_defaults(): array
    {
        return [
            'default_admit_layout'            => 'modern_emerald_detailed',
            'default_seat_template'           => 'modern_emerald_8up',
            'default_blank_sheet_template'    => 'nctb_board',
            'default_blank_sheet_paper'       => 'A4',
            'default_print_color_mode'        => 'color',
            'seat_plan_show_photo_default'    => 1,
            'default_exam_start_time'         => '10:00 AM',
            'default_exam_end_time'           => '01:00 PM',
            'reporting_minutes_before'        => 30,
            'require_routine_for_admit'       => 1,
            'strict_eligibility_gate'         => 0,
            'auto_sync_exam_date_blank_sheet' => 1,
            'exam_left_signature'             => 'Signature of Student',
            'exam_middle_signature'           => 'Signature of Invigilator',
            'exam_right_signature'            => 'Controller of Examinations',
            'default_exam_instructions'       => "1. Reach the examination hall at least 30 minutes before the exam starts.\n2. Bring this Admit Card and show it to the invigilator when asked.\n3. Mobile phones, smartwatches, or unauthorized electronic devices are strictly prohibited.",
        ];
    }
}

if (!function_exists('ems_admit_layout_options')) {
    /**
     * Valid Admit Card layout options derived from seat_card_helper.
     */
    function ems_admit_layout_options(): array
    {
        return ac_layout_labels();
    }
}

if (!function_exists('ems_ensure_schema')) {
    /**
     * Create exam_master_settings table idempotently and ensure single config row (id = 1).
     */
    function ems_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $key = function_exists('spl_object_id') ? (string) spl_object_id($pdo) : 'default';
        if (!empty($done[$key])) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_master_settings (
                id INT PRIMARY KEY DEFAULT 1,
                default_admit_layout VARCHAR(50) NOT NULL DEFAULT 'modern_emerald_detailed',
                default_seat_template VARCHAR(50) NOT NULL DEFAULT 'modern_emerald_8up',
                default_blank_sheet_template VARCHAR(50) NOT NULL DEFAULT 'nctb_board',
                default_blank_sheet_paper VARCHAR(20) NOT NULL DEFAULT 'A4',
                default_print_color_mode VARCHAR(20) NOT NULL DEFAULT 'color',
                seat_plan_show_photo_default TINYINT(1) NOT NULL DEFAULT 1,
                default_exam_start_time VARCHAR(30) NOT NULL DEFAULT '10:00 AM',
                default_exam_end_time VARCHAR(30) NOT NULL DEFAULT '01:00 PM',
                reporting_minutes_before INT NOT NULL DEFAULT 30,
                require_routine_for_admit TINYINT(1) NOT NULL DEFAULT 1,
                strict_eligibility_gate TINYINT(1) NOT NULL DEFAULT 0,
                auto_sync_exam_date_blank_sheet TINYINT(1) NOT NULL DEFAULT 1,
                exam_left_signature VARCHAR(120) NOT NULL DEFAULT 'Signature of Student',
                exam_middle_signature VARCHAR(120) NOT NULL DEFAULT 'Signature of Invigilator',
                exam_right_signature VARCHAR(120) NOT NULL DEFAULT 'Controller of Examinations',
                default_exam_instructions TEXT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $pdo->exec("INSERT IGNORE INTO exam_master_settings (id) VALUES (1)");
        $done[$key] = true;
    }
}

if (!function_exists('ems_load_settings')) {
    /**
     * Load Exam Master Settings merged with safe defaults.
     */
    function ems_load_settings(PDO $pdo): array
    {
        $defaults = ems_defaults();
        try {
            ems_ensure_schema($pdo);
            $row = $pdo->query("SELECT * FROM exam_master_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return $defaults;
            }
            $merged = array_merge($defaults, $row);
            $merged['default_admit_layout'] = ac_normalize_layout_key($merged['default_admit_layout'] ?? null);
            $merged['default_seat_template'] = sc_normalize_seat_template($merged['default_seat_template'] ?? null);
            $valid_mb = array_keys(ebs_marks_templates());
            if (!in_array((string) ($merged['default_blank_sheet_template'] ?? ''), $valid_mb, true)) {
                $merged['default_blank_sheet_template'] = $defaults['default_blank_sheet_template'];
            }
            if (!in_array((string) ($merged['default_blank_sheet_paper'] ?? ''), ['A4', 'Legal', 'Letter'], true)) {
                $merged['default_blank_sheet_paper'] = 'A4';
            }
            $merged['default_print_color_mode'] = (($merged['default_print_color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
            foreach (['seat_plan_show_photo_default', 'require_routine_for_admit', 'strict_eligibility_gate', 'auto_sync_exam_date_blank_sheet'] as $bf) {
                $merged[$bf] = !empty($merged[$bf]) ? 1 : 0;
            }
            $merged['reporting_minutes_before'] = max(0, min(180, (int) ($merged['reporting_minutes_before'] ?? 30)));
            return $merged;
        } catch (Throwable $e) {
            return $defaults;
        }
    }
}
