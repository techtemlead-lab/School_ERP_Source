<?php
/**
 * config/student_schema_helpers.php
 * ------------------------------------------------------------------
 * Additive, legacy-safe schema synchronization for Student & Admission
 * modules. Runs during production tenant migrations (cron/migrate_production.php),
 * fresh tenant provisioning (erp_install_empty_school), and self-healing page loads
 * (admin/student_admission.php, af_finalize_admission) without failing on
 * MySQL 8.0 strict zero-dates ('0000-00-00'), NULL legacy blood_group values,
 * missing optional columns, or restricted DDL privileges.
 */

if (!function_exists('erp_student_schema_driver')) {
    function erp_student_schema_driver(PDO $pdo): string
    {
        try {
            return strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        } catch (Throwable $e) {
            return 'mysql';
        }
    }
}

if (!function_exists('erp_student_schema_table_exists')) {
    function erp_student_schema_table_exists(PDO $pdo, string $table): bool
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return false;
        }
        $driver = erp_student_schema_driver($pdo);
        try {
            if ($driver === 'sqlite') {
                $st = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
                $st->execute([$table]);
                return (bool) $st->fetchColumn();
            }
            $st = $pdo->prepare(
                "SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1"
            );
            $st->execute([$table]);
            return (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            try {
                $st = $pdo->query("SHOW TABLES LIKE " . $pdo->quote($table));
                return $st ? (bool) $st->fetchColumn() : false;
            } catch (Throwable $e2) {
                return false;
            }
        }
    }
}

if (!function_exists('erp_student_schema_columns')) {
    /**
     * Returns lower/exact column metadata map keyed by exact column name.
     * @return array<string, array<string, mixed>>
     */
    function erp_student_schema_columns(PDO $pdo, string $table): array
    {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
            return [];
        }
        $driver = erp_student_schema_driver($pdo);
        $map = [];
        try {
            if ($driver === 'sqlite') {
                $st = $pdo->query("PRAGMA table_info(`{$table}`)");
                if ($st) {
                    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                        $name = (string) ($r['name'] ?? '');
                        if ($name !== '') {
                            $map[$name] = [
                                'Field'   => $name,
                                'Type'    => (string) ($r['type'] ?? ''),
                                'Null'    => ((int) ($r['notnull'] ?? 0) === 1) ? 'NO' : 'YES',
                                'Default' => $r['dflt_value'] ?? null,
                            ];
                        }
                    }
                }
                return $map;
            }

            $st = $pdo->query("SHOW COLUMNS FROM `{$table}`");
            if ($st) {
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $name = (string) ($r['Field'] ?? '');
                    if ($name !== '') {
                        $map[$name] = $r;
                    }
                }
            }
        } catch (Throwable $e) {
            return [];
        }
        return $map;
    }
}

if (!function_exists('erp_student_schema_has_column')) {
    function erp_student_schema_has_column(PDO $pdo, string $table, string $column): bool
    {
        $cols = erp_student_schema_columns($pdo, $table);
        return isset($cols[$column]);
    }
}

if (!function_exists('erp_student_schema_add_column')) {
    function erp_student_schema_add_column(
        PDO $pdo,
        string $table,
        string $column,
        string $definition,
        string $after = '',
        ?array &$knownCols = null
    ): bool {
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $table) || !preg_match('/^[a-zA-Z0-9_]+$/', $column)) {
            return false;
        }
        if ($knownCols === null) {
            $knownCols = erp_student_schema_columns($pdo, $table);
        }
        if (isset($knownCols[$column])) {
            return true;
        }
        $driver = erp_student_schema_driver($pdo);
        $cleanDef = preg_replace('/\s+AFTER\s+[`"]?[a-zA-Z0-9_]+[`"]?/i', '', $definition);

        if ($driver === 'sqlite') {
            try {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$cleanDef}");
                $knownCols[$column] = ['Field' => $column, 'Type' => $cleanDef];
                return true;
            } catch (Throwable $e) {
                error_log("[student_schema] SQLite add {$table}.{$column} skipped: " . $e->getMessage());
                return false;
            }
        }

        if ($after !== '' && isset($knownCols[$after]) && preg_match('/^[a-zA-Z0-9_]+$/', $after)) {
            try {
                $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$cleanDef} AFTER `{$after}`");
                $knownCols[$column] = ['Field' => $column, 'Type' => $cleanDef];
                return true;
            } catch (Throwable $e) {
                // Retry below without AFTER clause
            }
        }

        try {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$cleanDef}");
            $knownCols[$column] = ['Field' => $column, 'Type' => $cleanDef];
            return true;
        } catch (Throwable $e) {
            error_log("[student_schema] Add {$table}.{$column} skipped: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('erp_student_schema_varchar_len')) {
    function erp_student_schema_varchar_len(string $type): ?int
    {
        if (preg_match('/^(?:var)?char\s*\(\s*(\d+)\s*\)/i', trim($type), $m)) {
            return (int) $m[1];
        }
        return null;
    }
}

if (!function_exists('erp_student_admission_schema_ensure')) {
    function erp_student_admission_schema_ensure(PDO $pdo): void
    {
        static $seen = null;
        if (function_exists('erp_once_per_pdo')) {
            if (!erp_once_per_pdo($pdo, 'student_admission_schema_v2')) {
                return;
            }
        } else {
            if ($seen === null) {
                $seen = new SplObjectStorage();
            }
            if (isset($seen[$pdo])) {
                return;
            }
            $seen[$pdo] = true;
        }

        $driver = erp_student_schema_driver($pdo);
        $origSqlMode = null;

        if ($driver === 'mysql') {
            try {
                $origSqlMode = $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
                if (is_string($origSqlMode)) {
                    $modes = array_filter(array_map('trim', explode(',', $origSqlMode)), static function (string $m): bool {
                        return $m !== '' && !in_array(strtoupper($m), [
                            'NO_ZERO_DATE',
                            'NO_ZERO_IN_DATE',
                            'STRICT_TRANS_TABLES',
                            'STRICT_ALL_TABLES',
                        ], true);
                    });
                    $relaxed = implode(',', $modes);
                    $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($relaxed));
                }
            } catch (Throwable $e) {
                $origSqlMode = null;
            }
        }

        try {
            // 1. Academic core lookup columns required by Student Admission & Admission Module
            if (erp_student_schema_table_exists($pdo, 'academic_groups')) {
                $grpCols = erp_student_schema_columns($pdo, 'academic_groups');
                erp_student_schema_add_column($pdo, 'academic_groups', 'class_id', 'INT NULL', 'id', $grpCols);
                erp_student_schema_add_column($pdo, 'academic_groups', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'group_name', $grpCols);
            } elseif ($driver === 'mysql') {
                try {
                    $pdo->exec(
                        "CREATE TABLE IF NOT EXISTS academic_groups (
                            id INT AUTO_INCREMENT PRIMARY KEY,
                            class_id INT NULL,
                            group_name VARCHAR(100) NOT NULL,
                            status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                    );
                } catch (Throwable $e) {
                    error_log('[student_schema] Create academic_groups skipped: ' . $e->getMessage());
                }
            }

            if (erp_student_schema_table_exists($pdo, 'academic_classes')) {
                $clsCols = erp_student_schema_columns($pdo, 'academic_classes');
                erp_student_schema_add_column($pdo, 'academic_classes', 'medium_id', 'INT NULL', 'id', $clsCols);
                erp_student_schema_add_column($pdo, 'academic_classes', 'rank', 'INT NOT NULL DEFAULT 0', 'class_name', $clsCols);
                erp_student_schema_add_column($pdo, 'academic_classes', 'class_code', 'VARCHAR(10) NULL', 'rank', $clsCols);
                erp_student_schema_add_column($pdo, 'academic_classes', 'has_group', 'TINYINT(1) NOT NULL DEFAULT 0', 'class_code', $clsCols);
                erp_student_schema_add_column($pdo, 'academic_classes', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'has_group', $clsCols);
            }

            if (erp_student_schema_table_exists($pdo, 'academic_sections')) {
                $secCols = erp_student_schema_columns($pdo, 'academic_sections');
                erp_student_schema_add_column($pdo, 'academic_sections', 'class_id', 'INT NULL', 'id', $secCols);
                erp_student_schema_add_column($pdo, 'academic_sections', 'shift_id', 'INT NULL', 'class_id', $secCols);
                erp_student_schema_add_column($pdo, 'academic_sections', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'section_name', $secCols);
                erp_student_schema_add_column($pdo, 'academic_sections', 'branch_id', 'INT NULL', 'status', $secCols);
            }

            if (erp_student_schema_table_exists($pdo, 'academic_shifts')) {
                $shCols = erp_student_schema_columns($pdo, 'academic_shifts');
                erp_student_schema_add_column($pdo, 'academic_shifts', 'medium_id', 'INT NULL', 'id', $shCols);
                erp_student_schema_add_column($pdo, 'academic_shifts', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'shift_name', $shCols);
                erp_student_schema_add_column($pdo, 'academic_shifts', 'branch_id', 'INT NULL', 'status', $shCols);
            }

            if (erp_student_schema_table_exists($pdo, 'academic_sessions')) {
                $sesCols = erp_student_schema_columns($pdo, 'academic_sessions');
                erp_student_schema_add_column($pdo, 'academic_sessions', 'short_code', 'VARCHAR(20) NULL', 'session_name', $sesCols);
                erp_student_schema_add_column($pdo, 'academic_sessions', 'is_current_session', 'TINYINT(1) NOT NULL DEFAULT 0', 'short_code', $sesCols);
                erp_student_schema_add_column($pdo, 'academic_sessions', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'is_current_session', $sesCols);
            }

            if (erp_student_schema_table_exists($pdo, 'academic_subjects')) {
                $subCols = erp_student_schema_columns($pdo, 'academic_subjects');
                erp_student_schema_add_column($pdo, 'academic_subjects', 'class_id', 'INT NULL', 'id', $subCols);
                erp_student_schema_add_column($pdo, 'academic_subjects', 'subject_code', 'VARCHAR(20) NULL', 'subject_name', $subCols);
                erp_student_schema_add_column($pdo, 'academic_subjects', 'subject_type', "VARCHAR(40) NOT NULL DEFAULT 'Compulsory'", 'subject_code', $subCols);
                erp_student_schema_add_column($pdo, 'academic_subjects', 'group_id', 'INT NULL', 'subject_type', $subCols);
                erp_student_schema_add_column($pdo, 'academic_subjects', 'optional_count', 'INT NULL', 'group_id', $subCols);
                erp_student_schema_add_column($pdo, 'academic_subjects', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'optional_count', $subCols);
            }

            // 2. institute_settings columns
            if (erp_student_schema_table_exists($pdo, 'institute_settings')) {
                if ($driver === 'mysql') {
                    try {
                        $instCols = erp_student_schema_columns($pdo, 'institute_settings');
                        if (isset($instCols['updated_at'])) {
                            $pdo->exec("UPDATE institute_settings SET updated_at = CURRENT_TIMESTAMP WHERE CAST(updated_at AS CHAR) LIKE '0000-00-00%'");
                        }
                    } catch (Throwable $e) {
                        // Ignore zero-date cleanup failure
                    }
                }
                $instCols = erp_student_schema_columns($pdo, 'institute_settings');
                erp_student_schema_add_column($pdo, 'institute_settings', 'eiin_no', 'VARCHAR(30) NULL', '', $instCols);
                erp_student_schema_add_column($pdo, 'institute_settings', 'emis_no', 'VARCHAR(50) NULL', 'eiin_no', $instCols);
                erp_student_schema_add_column($pdo, 'institute_settings', 'admission_type', "VARCHAR(20) NOT NULL DEFAULT 'General'", '', $instCols);
                erp_student_schema_add_column($pdo, 'institute_settings', 'phone_number', 'VARCHAR(30) NULL', '', $instCols);
                erp_student_schema_add_column($pdo, 'institute_settings', 'email', 'VARCHAR(150) NULL', '', $instCols);
                erp_student_schema_add_column($pdo, 'institute_settings', 'website', 'VARCHAR(255) NULL', '', $instCols);
                if (isset($instCols['institute_name']) && isset($instCols['eiin_no'])) {
                    try {
                        $pdo->exec("UPDATE institute_settings SET eiin_no = '485991' WHERE institute_name LIKE '%Taw Haa%' AND (eiin_no IS NULL OR TRIM(eiin_no) = '' OR TRIM(eiin_no) = '123456')");
                    } catch (Throwable $e) {
                        // Ignore when read-only/restricted
                    }
                }
                if (isset($instCols['institute_name']) && isset($instCols['emis_no'])) {
                    try {
                        $pdo->exec("UPDATE institute_settings SET emis_no = '00705083403' WHERE institute_name LIKE '%Taw Haa%' AND (emis_no IS NULL OR TRIM(emis_no) = '')");
                    } catch (Throwable $e) {
                        // Ignore when read-only/restricted
                    }
                }
            }

            // 3. students table legacy cleanup + additive/widened columns
            if (erp_student_schema_table_exists($pdo, 'students')) {
                $stuCols = erp_student_schema_columns($pdo, 'students');

                if ($driver === 'mysql') {
                    // Ensure dob is nullable and sanitize legacy '0000-00-00' dates before any ALGORITHM=COPY MODIFY COLUMN
                    if (isset($stuCols['dob'])) {
                        if (strtoupper((string) ($stuCols['dob']['Null'] ?? 'YES')) === 'NO') {
                            try {
                                $pdo->exec("ALTER TABLE students MODIFY COLUMN dob DATE NULL");
                                $stuCols['dob']['Null'] = 'YES';
                            } catch (Throwable $e) {
                                error_log('[student_schema] Modify students.dob nullable skipped: ' . $e->getMessage());
                            }
                        }
                        try {
                            $pdo->exec("UPDATE students SET dob = NULL WHERE CAST(dob AS CHAR) = '0000-00-00'");
                        } catch (Throwable $e) {
                            // Ignore
                        }
                    }
                    foreach (['created_at', 'updated_at', 'result_published_at'] as $tsCol) {
                        if (isset($stuCols[$tsCol])) {
                            try {
                                $replacement = ($tsCol === 'result_published_at') ? 'NULL' : 'CURRENT_TIMESTAMP';
                                $pdo->exec("UPDATE students SET `{$tsCol}` = {$replacement} WHERE CAST(`{$tsCol}` AS CHAR) LIKE '0000-00-00%'");
                            } catch (Throwable $e) {
                                // Ignore
                            }
                        }
                    }

                    // Widen students.status from ENUM('Active','Inactive') to VARCHAR(20) so Pending/Transfer work
                    if (isset($stuCols['status'])) {
                        $statusType = (string) ($stuCols['status']['Type'] ?? '');
                        $statusLen = erp_student_schema_varchar_len($statusType);
                        if ($statusLen === null || $statusLen < 20) {
                            try {
                                $pdo->exec("UPDATE students SET status = 'Active' WHERE status IS NULL OR TRIM(CAST(status AS CHAR)) = ''");
                                $pdo->exec("ALTER TABLE students MODIFY COLUMN status VARCHAR(20) NOT NULL DEFAULT 'Active'");
                            } catch (Throwable $e) {
                                error_log('[student_schema] Modify students.status skipped: ' . $e->getMessage());
                            }
                        }
                    }

                    // Widen students.blood_group from VARCHAR(5) to VARCHAR(10) safely even when legacy rows have NULL
                    if (isset($stuCols['blood_group'])) {
                        $bgType = (string) ($stuCols['blood_group']['Type'] ?? '');
                        $bgLen = erp_student_schema_varchar_len($bgType);
                        if ($bgLen !== null && $bgLen < 10) {
                            try {
                                $pdo->exec("UPDATE students SET blood_group = '' WHERE blood_group IS NULL");
                                $pdo->exec("ALTER TABLE students MODIFY COLUMN blood_group VARCHAR(10) NOT NULL DEFAULT ''");
                            } catch (Throwable $e) {
                                try {
                                    $pdo->exec("ALTER TABLE students MODIFY COLUMN blood_group VARCHAR(10) NULL DEFAULT NULL");
                                } catch (Throwable $e2) {
                                    error_log('[student_schema] Modify students.blood_group skipped: ' . $e2->getMessage());
                                }
                            }
                        }
                    }
                }

                $additiveStudentCols = [
                    'group_id'                => ['INT NULL', 'section_id'],
                    'optional_subject_id'     => ['INT NULL', 'group_id'],
                    'arabic_department'       => ['VARCHAR(50) NULL', 'optional_subject_id'],
                    'arabic_class'            => ['VARCHAR(60) NULL', 'arabic_department'],
                    'device_serial'           => ['VARCHAR(100) NULL', 'section_id'],
                    'tracking_id'             => ['VARCHAR(100) NULL', 'student_id'],
                    'rfid_card_no'            => ['VARCHAR(100) NULL', 'tracking_id'],
                    'attendance_sms'          => ['TINYINT(1) NOT NULL DEFAULT 1', 'roll_no'],
                    'name_bn'                 => ['VARCHAR(150) NULL', 'name_en'],
                    'dob'                     => ['DATE NULL', 'name_bn'],
                    'birth_reg_no'            => ['VARCHAR(50) NULL', 'dob'],
                    'orphan'                  => ['VARCHAR(10) NULL', 'gender'],
                    'disability_status'       => ['VARCHAR(30) NULL', 'orphan'],
                    'blood_group'             => ["VARCHAR(10) NOT NULL DEFAULT ''", 'disability_status'],
                    'religion'                => ["VARCHAR(30) NOT NULL DEFAULT ''", 'blood_group'],
                    'nationality'             => ["VARCHAR(50) NOT NULL DEFAULT 'Bangladeshi'", 'religion'],
                    'working_student'         => ['VARCHAR(10) NULL', 'nationality'],
                    'photo_path'              => ['VARCHAR(255) NULL', 'working_student'],
                    'mobile'                  => ['VARCHAR(20) NULL', 'photo_path'],
                    'email'                   => ['VARCHAR(150) NULL', 'mobile'],
                    'present_address'         => ['TEXT NULL', 'email'],
                    'permanent_address'       => ['TEXT NULL', 'present_address'],
                    'prev_school_name'        => ['VARCHAR(200) NULL', 'permanent_address'],
                    'prev_class_id'           => ['INT NULL', 'prev_school_name'],
                    'prev_section'            => ['VARCHAR(50) NULL', 'prev_class_id'],
                    'prev_roll'               => ['VARCHAR(20) NULL', 'prev_section'],
                    'prev_result'             => ['VARCHAR(50) NULL', 'prev_roll'],
                    'father_name'             => ["VARCHAR(150) NOT NULL DEFAULT ''", 'prev_result'],
                    'father_phone'            => ['VARCHAR(20) NULL', 'father_name'],
                    'father_nid'              => ['VARCHAR(30) NULL', 'father_phone'],
                    'father_profession'       => ['VARCHAR(100) NULL', 'father_nid'],
                    'father_designation'      => ['VARCHAR(100) NULL', 'father_profession'],
                    'father_office_address'   => ['TEXT NULL', 'father_designation'],
                    'father_office_phone'     => ['VARCHAR(20) NULL', 'father_office_address'],
                    'father_photo_path'       => ['VARCHAR(255) NULL', 'father_office_phone'],
                    'mother_name'             => ["VARCHAR(150) NOT NULL DEFAULT ''", 'father_photo_path'],
                    'mother_phone'            => ['VARCHAR(20) NULL', 'mother_name'],
                    'mother_nid'              => ['VARCHAR(30) NULL', 'mother_phone'],
                    'mother_profession'       => ['VARCHAR(100) NULL', 'mother_nid'],
                    'mother_designation'      => ['VARCHAR(100) NULL', 'mother_profession'],
                    'mother_office_address'   => ['TEXT NULL', 'mother_designation'],
                    'mother_office_phone'     => ['VARCHAR(20) NULL', 'mother_office_address'],
                    'mother_photo_path'       => ['VARCHAR(255) NULL', 'mother_office_phone'],
                    'yearly_income'           => ['VARCHAR(50) NULL', 'mother_photo_path'],
                    'landless'                => ['VARCHAR(10) NULL', 'yearly_income'],
                    'guardian_type'           => ["VARCHAR(20) NOT NULL DEFAULT 'Father'", 'landless'],
                    'guardian_name'           => ["VARCHAR(150) NOT NULL DEFAULT ''", 'guardian_type'],
                    'guardian_relation'       => ['VARCHAR(100) NULL', 'guardian_name'],
                    'guardian_phone'          => ["VARCHAR(20) NOT NULL DEFAULT ''", 'guardian_relation'],
                    'guardian_profession'     => ['VARCHAR(100) NULL', 'guardian_phone'],
                    'guardian_designation'    => ['VARCHAR(100) NULL', 'guardian_profession'],
                    'guardian_office_contact' => ['VARCHAR(20) NULL', 'guardian_designation'],
                    'guardian_office_address' => ['TEXT NULL', 'guardian_office_contact'],
                    'admission_id'            => ['INT NULL', 'group_id'],
                    'admission_slip_token'    => ['VARCHAR(64) NULL', 'admission_id'],
                    'admission_result'        => ['VARCHAR(20) NULL', 'status'],
                    'test_marks'              => ['DECIMAL(6,2) NULL', 'admission_result'],
                    'result_published_at'     => ['TIMESTAMP NULL', 'test_marks'],
                    'comments'                => ['TEXT NULL', 'status'],
                    'is_current'              => ['TINYINT(1) NOT NULL DEFAULT 1', 'comments'],
                    'promoted_from_id'        => ['INT NULL DEFAULT NULL', 'is_current'],
                    'is_hostel_student'       => ['TINYINT(1) NOT NULL DEFAULT 0', 'promoted_from_id'],
                    'branch_id'               => ['INT NULL', 'is_hostel_student'],
                ];
                foreach ($additiveStudentCols as $col => [$def, $after]) {
                    erp_student_schema_add_column($pdo, 'students', $col, $def, $after, $stuCols);
                }
            }

            // 4. Legacy admissions table (optional)
            if ($driver === 'mysql' && erp_student_schema_table_exists($pdo, 'admissions')) {
                $admCols = erp_student_schema_columns($pdo, 'admissions');
                if (isset($admCols['blood_group'])) {
                    $admBgLen = erp_student_schema_varchar_len((string) ($admCols['blood_group']['Type'] ?? ''));
                    if ($admBgLen !== null && $admBgLen < 10) {
                        try {
                            $pdo->exec("ALTER TABLE admissions MODIFY COLUMN blood_group VARCHAR(10) NULL");
                        } catch (Throwable $e) {
                            error_log('[student_schema] Modify admissions.blood_group skipped: ' . $e->getMessage());
                        }
                    }
                }
                erp_student_schema_add_column($pdo, 'admissions', 'branch_id', 'INT NULL', 'status', $admCols);
            }

            // 4b. employees table blood_group width (VARCHAR(5) -> VARCHAR(10) for 'Unknown')
            if ($driver === 'mysql' && erp_student_schema_table_exists($pdo, 'employees')) {
                $empCols = erp_student_schema_columns($pdo, 'employees');
                if (isset($empCols['blood_group'])) {
                    $empBgLen = erp_student_schema_varchar_len((string) ($empCols['blood_group']['Type'] ?? ''));
                    if ($empBgLen !== null && $empBgLen < 10) {
                        try {
                            $pdo->exec("ALTER TABLE employees MODIFY COLUMN blood_group VARCHAR(10) NULL");
                        } catch (Throwable $e) {
                            error_log('[student_schema] Modify employees.blood_group skipped: ' . $e->getMessage());
                        }
                    }
                }
            }

            // 5. Scholarship & Finance Admission Fee tables
            if ($driver === 'mysql') {
                require_once __DIR__ . '/scholarship_helpers.php';
                try {
                    sch_ensure_tables($pdo);
                } catch (Throwable $e) {
                    error_log('[student_schema] sch_ensure_tables skipped: ' . $e->getMessage());
                }
                if (erp_student_schema_table_exists($pdo, 'scholarship_types')) {
                    $stCols = erp_student_schema_columns($pdo, 'scholarship_types');
                    erp_student_schema_add_column($pdo, 'scholarship_types', 'category', "VARCHAR(30) NOT NULL DEFAULT 'Government'", 'name', $stCols);
                    erp_student_schema_add_column($pdo, 'scholarship_types', 'description', 'TEXT NULL', 'category', $stCols);
                    erp_student_schema_add_column($pdo, 'scholarship_types', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Active'", 'description', $stCols);
                }
                if (erp_student_schema_table_exists($pdo, 'scholarship_awards')) {
                    $saCols = erp_student_schema_columns($pdo, 'scholarship_awards');
                    erp_student_schema_add_column($pdo, 'scholarship_awards', 'session_id', 'INT NOT NULL DEFAULT 0', 'scholarship_type_id', $saCols);
                    erp_student_schema_add_column($pdo, 'scholarship_awards', 'class_id', 'INT NOT NULL DEFAULT 0', 'session_id', $saCols);
                    erp_student_schema_add_column($pdo, 'scholarship_awards', 'amount', 'DECIMAL(10,2) NOT NULL DEFAULT 0', 'class_id', $saCols);
                    erp_student_schema_add_column($pdo, 'scholarship_awards', 'status', "VARCHAR(20) NOT NULL DEFAULT 'Pending'", 'amount', $saCols);
                    erp_student_schema_add_column($pdo, 'scholarship_awards', 'remarks', 'VARCHAR(255) NULL', 'status', $saCols);
                    erp_student_schema_add_column($pdo, 'scholarship_awards', 'created_by', 'VARCHAR(100) NULL', 'remarks', $saCols);
                }

                require_once __DIR__ . '/admission_fee_helpers.php';
                try {
                    admission_fee_tables_ensure($pdo);
                } catch (Throwable $e) {
                    error_log('[student_schema] admission_fee_tables_ensure skipped: ' . $e->getMessage());
                }
                try {
                    af_ensure_tables($pdo);
                } catch (Throwable $e) {
                    error_log('[student_schema] af_ensure_tables skipped: ' . $e->getMessage());
                }
                if (erp_student_schema_table_exists($pdo, 'admission_settings')) {
                    $asCols = erp_student_schema_columns($pdo, 'admission_settings');
                    erp_student_schema_add_column($pdo, 'admission_settings', 'branch_id', 'INT NOT NULL DEFAULT 0', 'class_id', $asCols);
                }
            }
        } finally {
            if ($driver === 'mysql' && is_string($origSqlMode)) {
                try {
                    $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote($origSqlMode));
                } catch (Throwable $e) {
                    // Ignore restore error
                }
            }
        }
    }
}
