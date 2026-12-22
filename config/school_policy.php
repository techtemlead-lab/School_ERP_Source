<?php
/**
 * config/school_policy.php
 * -----------------------------------------------------------
 * Per-tenant feature entitlements & website template lock policy engine.
 * Pure helper with zero master DB dependencies (safe inside ERP_ROLE=tenant).
 * Policy JSON is stored in master `tenants.school_policy_json` and synced to
 * runtime tenant JSON profile (`$GLOBALS['tenant']['school_policy_json']`).
 */

if (!function_exists('sp_modules_catalog')) {
    function sp_modules_catalog(): array
    {
        return [
            'academic' => [
                'label'   => 'Academic Setup',
                'desc'    => 'Session, Medium, Shift, Class, Section, Group, Subject & Calendar',
                'icon'    => 'fa-graduation-cap',
                'default' => true,
            ],
            'admission' => [
                'label'   => 'Admission & Lottery',
                'desc'    => 'Online/Offline Admission, Seat Plan, Marks & Lottery Publish',
                'icon'    => 'fa-user-plus',
                'default' => true,
            ],
            'student' => [
                'label'   => 'Student Information',
                'desc'    => 'Student Profiles, ID Cards, Switch, Branch Transfer, Migration & Certificates',
                'icon'    => 'fa-user-graduate',
                'default' => true,
            ],
            'routine' => [
                'label'   => 'Class Routine',
                'desc'    => 'General, Dynamic & Smart Auto Routine Creator',
                'icon'    => 'fa-calendar-days',
                'default' => true,
            ],
            'attendance' => [
                'label'   => 'Attendance & Biometric',
                'desc'    => 'Student & Employee Daily/Manual Attendance, Monthly Summaries & Device Sync',
                'icon'    => 'fa-clipboard-user',
                'default' => true,
            ],
            'hr' => [
                'label'   => 'HR, Payroll & Leave',
                'desc'    => 'Employees, Designations, Payscale, Salary Sheets, Payslips & Leave',
                'icon'    => 'fa-users-gear',
                'default' => true,
            ],
            'result' => [
                'label'   => 'Exam & Result Processing',
                'desc'    => 'Grade Points, Marks Entry, Tabulation, Merit List, Admit & Report Cards',
                'icon'    => 'fa-award',
                'default' => true,
            ],
            'question_management' => [
                'label'   => 'Question Bank & Builder',
                'desc'    => 'Question Creation, Teacher Question Pool & Exam Paper Assembly',
                'icon'    => 'fa-file-circle-question',
                'default' => true,
            ],
            'elearning' => [
                'label'   => 'E-Learning & Live Class',
                'desc'    => 'Homework, Lesson Plans, Live Class & Recorded Videos',
                'icon'    => 'fa-laptop-file',
                'default' => true,
            ],
            'finance' => [
                'label'   => 'Fees & Finance Collection',
                'desc'    => 'Fee Setup, Waivers, Invoices, Collection, Online Payments & Cash/Bank Reports',
                'icon'    => 'fa-coins',
                'default' => true,
            ],
            'scholarship' => [
                'label'   => 'Scholarship & Poor Fund',
                'desc'    => 'Scholarship Types, Awards, Disbursement, Applications & Poor Fund Aid',
                'icon'    => 'fa-hand-holding-heart',
                'default' => true,
            ],
            'accounts' => [
                'label'   => 'Double-Entry Accounts',
                'desc'    => 'Chart of Accounts, Journal/Payment/Receipt/Contra Vouchers & Vendors',
                'icon'    => 'fa-scale-balanced',
                'default' => true,
            ],
            'library' => [
                'label'   => 'Library Management',
                'desc'    => 'Books Catalog, Issue/Return, Fines & Library Reports',
                'icon'    => 'fa-book-open-reader',
                'default' => true,
            ],
            'transport' => [
                'label'   => 'Transport & GPS Tracking',
                'desc'    => 'Vehicles, Routes, Stops, Driver/Student Assignments & Live Map',
                'icon'    => 'fa-bus',
                'default' => true,
            ],
            'inventory' => [
                'label'   => 'Inventory & Store',
                'desc'    => 'Items, Purchase, Sales, Due, Suppliers & Stock Reports',
                'icon'    => 'fa-boxes-stacked',
                'default' => true,
            ],
            'assets' => [
                'label'   => 'Asset Management',
                'desc'    => 'Land, Buildings, Furniture, IT Assets, Transfers, Depreciation, Audits & QR Tags',
                'icon'    => 'fa-boxes-stacked',
                'default' => true,
            ],
            'hostel' => [
                'label'   => 'Hostel & Boarding Management',
                'desc'    => 'Buildings, Rooms & Bed Matrix, Resident Allocation, Mess, Gate Pass, Night Roll Call & Fees',
                'icon'    => 'fa-bed',
                'default' => true,
            ],
            'canteen' => [
                'label'   => 'Canteen & POS',
                'desc'    => 'Canteen POS, Menu, Raw Materials, Purchase, Suppliers & Due Tracking',
                'icon'    => 'fa-utensils',
                'default' => true,
            ],
            'website' => [
                'label'   => 'Public Website & CMS',
                'desc'    => 'Public School Portal, Notices, Gallery, Downloads & Inquiries',
                'icon'    => 'fa-globe',
                'default' => true,
            ],
            'promotional' => [
                'label'   => 'Promotional Campaigns',
                'desc'    => 'Contact Groups, Bulk Promotional SMS & Delivery Reports',
                'icon'    => 'fa-bullhorn',
                'default' => true,
            ],
            'sms_whatsapp' => [
                'label'   => 'SMS & WhatsApp Gateway',
                'desc'    => 'Transactional SMS Settings, WhatsApp API & Notification Templates',
                'icon'    => 'fa-comment-sms',
                'default' => true,
            ],
        ];
    }
}

if (!function_exists('sp_template_modes')) {
    function sp_template_modes(): array
    {
        return [
            'first_save_lock' => 'First-Save Auto-Lock (School picks & saves once, then locked until Master unlocks)',
            'master_locked'   => 'Master Assigned & Locked (Super Admin picks theme/palette; school cannot change)',
            'unlocked'        => 'Always Unlocked (School can switch website template & colors anytime)',
        ];
    }
}

if (!function_exists('sp_default_policy')) {
    function sp_default_policy(): array
    {
        $modules = [];
        foreach (sp_modules_catalog() as $k => $meta) {
            $modules[$k] = !empty($meta['default']);
        }
        return [
            'modules'               => $modules,
            'website_template_mode' => 'first_save_lock',
            'website_theme'         => '',
            'website_palette'       => '',
            'primary_color'         => '',
            'accent_color'          => '',
            'template_unlock_epoch' => 1,
        ];
    }
}

if (!function_exists('sp_parse_policy')) {
    function sp_parse_policy($raw): array
    {
        $base = sp_default_policy();
        $data = [];
        if (is_array($raw)) {
            $data = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $dec = json_decode($raw, true);
            if (is_array($dec)) {
                $data = $dec;
            }
        }

        if (isset($data['modules']) && is_array($data['modules'])) {
            foreach ($base['modules'] as $k => $_def) {
                if (array_key_exists($k, $data['modules'])) {
                    $base['modules'][$k] = (bool) $data['modules'][$k];
                }
            }
        }

        $mode = trim((string) ($data['website_template_mode'] ?? 'first_save_lock'));
        if (array_key_exists($mode, sp_template_modes())) {
            $base['website_template_mode'] = $mode;
        }

        $base['website_theme'] = trim((string) ($data['website_theme'] ?? ''));
        $base['website_palette'] = trim((string) ($data['website_palette'] ?? ''));

        $pc = trim((string) ($data['primary_color'] ?? ''));
        $ac = trim((string) ($data['accent_color'] ?? ''));
        $base['primary_color'] = preg_match('/^#[0-9a-fA-F]{6}$/', $pc) ? strtoupper($pc) : '';
        $base['accent_color']  = preg_match('/^#[0-9a-fA-F]{6}$/', $ac) ? strtoupper($ac) : '';

        $epoch = (int) ($data['template_unlock_epoch'] ?? 1);
        $base['template_unlock_epoch'] = $epoch > 0 ? $epoch : 1;

        return $base;
    }
}

if (!function_exists('sp_encode_policy')) {
    function sp_encode_policy(array $in): string
    {
        return (string) json_encode(sp_parse_policy($in), JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('sp_get_policy')) {
    function sp_get_policy(?array $tenant = null): array
    {
        $t = $tenant ?? (is_array($GLOBALS['tenant'] ?? null) ? $GLOBALS['tenant'] : null);
        $raw = is_array($t) ? ($t['school_policy_json'] ?? ($t['school_policy'] ?? null)) : null;
        return sp_parse_policy($raw);
    }
}

if (!function_exists('sp_is_demo')) {
    function sp_is_demo(?array $tenant = null): bool
    {
        $t = $tenant ?? (is_array($GLOBALS['tenant'] ?? null) ? $GLOBALS['tenant'] : null);
        if (is_array($t) && !empty($t['is_demo'])) {
            return true;
        }
        return defined('DEMO_MODE') && DEMO_MODE;
    }
}

if (!function_exists('sp_module_enabled')) {
    function sp_module_enabled(string $module_key, ?array $tenant = null): bool
    {
        // Core platform capabilities cannot be turned off so a school never locks out login/settings
        if (in_array($module_key, ['global_settings', 'user_management', 'system_security'], true)) {
            return true;
        }
        $policy = sp_get_policy($tenant);
        if (!array_key_exists($module_key, $policy['modules'])) {
            return true;
        }
        return !empty($policy['modules'][$module_key]);
    }
}

if (!function_exists('sp_page_module')) {
    function sp_page_module(string $page_key): ?string
    {
        $p = trim($page_key);
        if ($p === '' || $p === 'dashboard') {
            return null;
        }

        // Core platform pages
        if (in_array($p, [
            'institute', 'branch', 'device_settings',
            'users_list', 'user_permissions', 'login_logs',
            'security_active_sessions', 'security_settings', 'security_activity_log',
            'database_reset',
        ], true)) {
            return null;
        }

        // Exact mappings that cut across prefixes
        static $exact = [
            'academic'                    => 'academic',
            'sms_settings'                => 'sms_whatsapp',
            'whatsapp_settings'           => 'sms_whatsapp',
            'admission_payment_settings'  => 'admission',
            'admissions'                  => 'admission',
            'student_admission'           => 'admission',
            'print_admission_form'        => 'admission',
            'print_admission_slip'        => 'admission',
            'current_student_list'        => 'student',
            'archive_student_list'        => 'student',
            'current_student_search'      => 'student',
            'archive_student_search'      => 'student',
            'print_student_id_card'       => 'student',
            'print_student_testimonial'   => 'student',
            'print_transfer_certificate'  => 'student',
            'print_certificate'           => 'student',
            'sms_users_students'          => 'student',
            'sms_users_employees'         => 'hr',
            'transport_drivers'           => 'transport',
            'result_question_create'      => 'question_management',
            'result_question_list'        => 'question_management',
            'teacher_questions'           => 'question_management',
            'exam_master_settings'        => 'result',
            'teacher_exam_duty_plan'      => 'result',
            'homework'                    => 'elearning',
            'lesson_plan'                 => 'elearning',
            'recorded_class'              => 'elearning',
            'poor_fund_aid'               => 'scholarship',
            // Teacher & Student portal page keys
            'teacher_attendance'          => 'attendance',
            'teacher_routine'             => 'routine',
            'teacher_exam_routine'        => 'result',
            'teacher_marks_entry'         => 'result',
            'teacher_formative_entry'     => 'result',
            'teacher_homework'            => 'elearning',
            'teacher_lesson_plans'        => 'elearning',
            'teacher_live_class'          => 'elearning',
            'teacher_live_class_host'     => 'elearning',
            'teacher_recorded_class'      => 'elearning',
            'teacher_leave'               => 'hr',
            'teacher_payslip'             => 'hr',
            'teacher_students'            => 'student',
            'student_profile'             => 'student',
            'student_attendance'          => 'attendance',
            'student_routine'             => 'routine',
            'student_exam_routine'        => 'result',
            'student_admit_card'          => 'result',
            'student_results'             => 'result',
            'student_fees'                => 'finance',
            'student_homework'            => 'elearning',
            'student_live_class'          => 'elearning',
            'student_recorded_class'      => 'elearning',
            'student_library'             => 'library',
            'student_transport'           => 'transport',
            'student_leave'               => 'attendance',
            'student_scholarship'         => 'scholarship',
            'my_hostel'                   => 'hostel',
            'attendance_rfid_kiosk'       => 'attendance',
            'student_bulk_edit'           => 'student',
            'result_summary_report'       => 'result',
            'leave_applications'          => 'hr',
        ];
        if (isset($exact[$p])) {
            return $exact[$p];
        }

        // Prefix rules
        $prefixes = [
            'academic_'            => 'academic',
            'print_academic_'      => 'academic',
            'admission_'           => 'admission',
            'student_'             => 'student',
            'routine_'             => 'routine',
            'employee_attendance_' => 'attendance',
            'attendance_'          => 'attendance',
            'hr_'                  => 'hr',
            'leave_'               => 'hr',
            'payroll_'             => 'hr',
            'exam_'                => 'result',
            'result_'              => 'result',
            'live_class'           => 'elearning',
            'scholarship_'         => 'scholarship',
            'finance_'             => 'finance',
            'accounts_'            => 'accounts',
            'library_'             => 'library',
            'transport_'           => 'transport',
            'inventory'            => 'inventory',
            'asset_'               => 'assets',
            'hostel_'              => 'hostel',
            'canteen_'             => 'canteen',
            'website_'             => 'website',
            'promo_'               => 'promotional',
        ];
        foreach ($prefixes as $pre => $mod) {
            if (strpos($p, $pre) === 0) {
                return $mod;
            }
        }

        return null;
    }
}

if (!function_exists('sp_page_enabled')) {
    function sp_page_enabled(string $page_key, ?array $tenant = null): bool
    {
        $mod = sp_page_module($page_key);
        if ($mod === null) {
            return true;
        }
        return sp_module_enabled($mod, $tenant);
    }
}
