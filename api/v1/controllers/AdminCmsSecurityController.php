<?php
declare(strict_types=1);

class AdminCmsSecurityController
{
    private static function actorName(array $auth): string
    {
        $name = trim((string) ($auth['admin']['full_name'] ?? $auth['admin']['username'] ?? 'Admin'));
        return $name !== '' ? mb_substr($name, 0, 100) : 'Admin';
    }

    public static function sms(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'promotional', 'promo_send_sms');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            if (erp_is_demo()) {
                api_err('পাবলিক ডেমো মোডে আসল SMS পাঠানো বন্ধ রাখা হয়েছে।', 403, 'DEMO_READ_ONLY');
            }
            $body = api_read_json_body();
            $message = trim((string) ($body['message'] ?? ''));
            $phones = is_array($body['phones'] ?? null) ? $body['phones'] : [];
            $singlePhone = trim((string) ($body['phone'] ?? ''));
            if ($singlePhone !== '') {
                $phones[] = $singlePhone;
            }
            $customRaw = trim((string) ($body['custom_numbers'] ?? ''));
            if ($customRaw !== '') {
                foreach (preg_split('/[\s,;]+/', $customRaw) ?: [] as $cn) {
                    if (trim($cn) !== '') {
                        $phones[] = trim($cn);
                    }
                }
            }
            $targetGroup = strtolower(trim((string) ($body['target_group'] ?? '')));
            if ($targetGroup === 'all_students' || $targetGroup === 'students') {
                try {
                    foreach ($pdo->query("SELECT guardian_phone FROM students WHERE status = 'Active' AND guardian_phone IS NOT NULL AND guardian_phone <> '' LIMIT 200")->fetchAll(PDO::FETCH_COLUMN) as $sp) {
                        $phones[] = (string) $sp;
                    }
                } catch (Throwable $e) {
                }
            } elseif ($targetGroup === 'all_teachers' || $targetGroup === 'teachers') {
                try {
                    foreach ($pdo->query("SELECT mobile FROM employees WHERE type = 'Teachers' AND status = 'Active' AND mobile IS NOT NULL AND mobile <> '' LIMIT 200")->fetchAll(PDO::FETCH_COLUMN) as $tp) {
                        $phones[] = (string) $tp;
                    }
                } catch (Throwable $e) {
                }
            } elseif ($targetGroup === 'all_staff' || $targetGroup === 'staff') {
                try {
                    foreach ($pdo->query("SELECT mobile FROM employees WHERE status = 'Active' AND mobile IS NOT NULL AND mobile <> '' LIMIT 200")->fetchAll(PDO::FETCH_COLUMN) as $ep) {
                        $phones[] = (string) $ep;
                    }
                } catch (Throwable $e) {
                }
            }
            $groupId = (int) ($body['group_id'] ?? (ctype_digit($targetGroup) ? $targetGroup : 0));
            if ($groupId > 0) {
                try {
                    $gSt = $pdo->prepare('SELECT phone FROM promo_contacts WHERE group_id = ?');
                    $gSt->execute([$groupId]);
                    foreach ($gSt->fetchAll(PDO::FETCH_COLUMN) as $gp) {
                        $phones[] = (string) $gp;
                    }
                } catch (Throwable $e) {
                }
            }
            $phones = array_values(array_unique(array_filter(array_map('trim', $phones))));
            if ($message === '' || !$phones) {
                api_err('মেসেজ ও অন্তত একটি মোবাইল নম্বর বা গ্রুপ দিন।', 422, 'VALIDATION_ERROR');
            }

            $sent = 0;
            $failed = 0;
            try {
                require_once __DIR__ . '/../../../config/sms.php';
                sms_ensure_schema($pdo);
                $logSt = $pdo->prepare("INSERT INTO sms_logs (student_id, phone, purpose, message, status, response, sent_by) VALUES (NULL, ?, 'admin_api', ?, ?, ?, ?)");
                $sentBy = self::actorName($auth);
                foreach (array_slice($phones, 0, 100) as $phone) {
                    $res = send_sms($pdo, $phone, $message);
                    $ok = !empty($res['success']);
                    $logSt->execute([$phone, $message, $ok ? 'Sent' : 'Failed', (string) ($res['response'] ?? ''), $sentBy]);
                    $ok ? $sent++ : $failed++;
                }
            } catch (Throwable $e) {
                api_err('SMS গেটওয়ে কনফিগারেশনে সমস্যা হয়েছে।', 500, 'SMS_ERROR');
            }

            api_ok(['sent' => $sent, 'failed' => $failed, 'total' => $sent + $failed], "{$sent}টি SMS পাঠানো হয়েছে");
        }

        $groups = [];
        $logs = [];
        try {
            $groups = $pdo->query(
                "SELECT g.id, g.group_name, g.status,
                        (SELECT COUNT(*) FROM promo_contacts c WHERE c.group_id = g.id) AS contact_count
                 FROM promo_groups g ORDER BY g.id DESC LIMIT 50"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $logs = $pdo->query('SELECT id, student_id, phone, purpose, message, status, sent_by, created_at FROM sms_logs ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok(['groups' => $groups, 'logs' => $logs, 'demo_mode' => erp_is_demo()]);
    }

    public static function printStudio(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'student', 'print_student_id_card');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;

        // Ensure Student & Employee ID card settings tables exist (matching print_student_id_card.php & hr_employee_id_card.php)
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS id_card_settings (
                    id INT PRIMARY KEY,
                    show_session TINYINT(1) DEFAULT 1,
                    show_class_section TINYINT(1) DEFAULT 1,
                    show_shift TINYINT(1) DEFAULT 1,
                    show_group TINYINT(1) DEFAULT 1,
                    show_roll TINYINT(1) DEFAULT 1,
                    show_dob TINYINT(1) DEFAULT 0,
                    show_blood TINYINT(1) DEFAULT 1,
                    show_parent_photo TINYINT(1) DEFAULT 0,
                    show_parent_phone TINYINT(1) DEFAULT 1,
                    show_qr TINYINT(1) DEFAULT 1,
                    show_powered_by TINYINT(1) DEFAULT 1,
                    front_part VARCHAR(30) DEFAULT 'general',
                    back_part VARCHAR(30) DEFAULT 'general',
                    orientation VARCHAR(20) DEFAULT 'Portrait',
                    top_color VARCHAR(20) DEFAULT '#ef4444',
                    bottom_color VARCHAR(20) DEFAULT '#1e293b',
                    establishment VARCHAR(50) DEFAULT '',
                    qr_side VARCHAR(10) DEFAULT 'Back',
                    template_style VARCHAR(40) DEFAULT 'general',
                    print_sheet_mode VARCHAR(30) DEFAULT 'a4_grid'
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $pdo->exec("INSERT IGNORE INTO id_card_settings (id) VALUES (1)");
        } catch (Throwable $e) {
        }
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS employee_id_card_settings (
                    id INT PRIMARY KEY,
                    show_logo TINYINT(1) DEFAULT 1,
                    logo_position VARCHAR(10) DEFAULT 'Left',
                    show_photo TINYINT(1) DEFAULT 1,
                    show_qr TINYINT(1) DEFAULT 1,
                    qr_side VARCHAR(10) DEFAULT 'Back',
                    show_school_name_front TINYINT(1) DEFAULT 1,
                    show_school_name_back TINYINT(1) DEFAULT 1,
                    accent_color VARCHAR(20) DEFAULT '#1e3a8a',
                    signature_label VARCHAR(80) DEFAULT 'Signature of Headmaster',
                    orientation VARCHAR(20) DEFAULT 'Portrait',
                    template_style VARCHAR(40) DEFAULT 'general',
                    print_sheet_mode VARCHAR(30) DEFAULT 'a4_grid',
                    show_powered_by TINYINT(1) DEFAULT 1
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            $pdo->exec("INSERT IGNORE INTO employee_id_card_settings (id) VALUES (1)");
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'save_student_id_settings')));
            try {
                if ($action === 'save_employee_id_settings') {
                    $pdo->prepare(
                        'UPDATE employee_id_card_settings SET
                            show_logo = ?, logo_position = ?, show_photo = ?, show_qr = ?, qr_side = ?,
                            show_school_name_front = ?, show_school_name_back = ?, accent_color = ?,
                            signature_label = ?, orientation = ?, template_style = ?, print_sheet_mode = ?
                         WHERE id = 1'
                    )->execute([
                        !empty($body['show_logo']) ? 1 : 0,
                        in_array((string) ($body['logo_position'] ?? 'Left'), ['Left', 'Right'], true) ? (string) $body['logo_position'] : 'Left',
                        !empty($body['show_photo']) ? 1 : 0,
                        !empty($body['show_qr']) ? 1 : 0,
                        in_array((string) ($body['qr_side'] ?? 'Back'), ['Front', 'Back'], true) ? (string) $body['qr_side'] : 'Back',
                        !empty($body['show_school_name_front']) ? 1 : 0,
                        !empty($body['show_school_name_back']) ? 1 : 0,
                        mb_substr(trim((string) ($body['accent_color'] ?? '#1e3a8a')), 0, 20),
                        mb_substr(trim((string) ($body['signature_label'] ?? 'Signature of Headmaster')), 0, 80),
                        in_array((string) ($body['orientation'] ?? 'Portrait'), ['Portrait', 'Landscape'], true) ? (string) $body['orientation'] : 'Portrait',
                        mb_substr(trim((string) ($body['template_style'] ?? 'general')), 0, 40),
                        in_array((string) ($body['print_sheet_mode'] ?? 'a4_grid'), ['a4_grid', 'pvc_cr80_direct'], true) ? (string) $body['print_sheet_mode'] : 'a4_grid',
                    ]);
                    api_ok(['saved' => true], 'শিক্ষক/স্টাফ ID কার্ড সেটিংস সংরক্ষিত হয়েছে');
                }
                $pdo->prepare(
                    'UPDATE id_card_settings SET
                        show_session = ?, show_class_section = ?, show_shift = ?, show_group = ?, show_roll = ?,
                        show_dob = ?, show_blood = ?, show_parent_photo = ?, show_parent_phone = ?, show_qr = ?,
                        back_part = ?, orientation = ?, top_color = ?, bottom_color = ?, establishment = ?,
                        qr_side = ?, template_style = ?, print_sheet_mode = ?
                     WHERE id = 1'
                )->execute([
                    !empty($body['show_session']) ? 1 : 0,
                    !empty($body['show_class_section']) ? 1 : 0,
                    !empty($body['show_shift']) ? 1 : 0,
                    !empty($body['show_group']) ? 1 : 0,
                    !empty($body['show_roll']) ? 1 : 0,
                    !empty($body['show_dob']) ? 1 : 0,
                    !empty($body['show_blood']) ? 1 : 0,
                    !empty($body['show_parent_photo']) ? 1 : 0,
                    !empty($body['show_parent_phone']) ? 1 : 0,
                    !empty($body['show_qr']) ? 1 : 0,
                    in_array((string) ($body['back_part'] ?? 'general'), ['general', 'parents'], true) ? (string) $body['back_part'] : 'general',
                    in_array((string) ($body['orientation'] ?? 'Portrait'), ['Portrait', 'Landscape'], true) ? (string) $body['orientation'] : 'Portrait',
                    mb_substr(trim((string) ($body['top_color'] ?? '#ef4444')), 0, 20),
                    mb_substr(trim((string) ($body['bottom_color'] ?? '#1e293b')), 0, 20),
                    mb_substr(trim((string) ($body['establishment'] ?? '')), 0, 50),
                    in_array((string) ($body['qr_side'] ?? 'Back'), ['Front', 'Back'], true) ? (string) $body['qr_side'] : 'Back',
                    mb_substr(trim((string) ($body['template_style'] ?? 'general')), 0, 40),
                    in_array((string) ($body['print_sheet_mode'] ?? 'a4_grid'), ['a4_grid', 'pvc_cr80_direct'], true) ? (string) $body['print_sheet_mode'] : 'a4_grid',
                ]);
                api_ok(['saved' => true], 'শিক্ষার্থী ID কার্ড সেটিংস সংরক্ষিত হয়েছে');
            } catch (Throwable $e) {
                api_err('ID কার্ড সেটিংস সংরক্ষণ করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        // Resolve institute + active branch details (address, city, zip, phone, principal signature)
        $institute = [
            'name' => (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP'),
            'branch_name' => '',
            'address' => '',
            'city' => '',
            'zip_code' => '',
            'phone' => '',
            'email' => '',
            'website' => '',
            'eiin' => '',
            'logo_url' => null,
            'signature_url' => null,
        ];
        try {
            $row = $pdo->query('SELECT * FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $institute['name'] = (string) ($row['institute_name'] ?? $institute['name']);
                $institute['address'] = (string) ($row['address'] ?? '');
                $institute['phone'] = (string) ($row['phone'] ?? $row['phone_number'] ?? '');
                $institute['email'] = (string) ($row['email'] ?? '');
                $institute['website'] = (string) ($row['website'] ?? '');
                $institute['eiin'] = (string) ($row['eiin'] ?? $row['eiin_no'] ?? '');
                $institute['logo_url'] = api_abs_url($row['logo_path'] ?? $row['institute_logo'] ?? null);
            }
            $bSql = $branchId > 0
                ? 'SELECT * FROM branches WHERE id = ? LIMIT 1'
                : "SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1";
            $bSt = $pdo->prepare($bSql);
            $bSt->execute($branchId > 0 ? [$branchId] : []);
            $br = $bSt->fetch(PDO::FETCH_ASSOC);
            if ($br) {
                $institute['branch_name'] = (string) ($br['branch_name'] ?? '');
                if ($institute['address'] === '' && !empty($br['address'])) {
                    $institute['address'] = (string) $br['address'];
                }
                $institute['city'] = (string) ($br['city'] ?? '');
                $institute['zip_code'] = (string) ($br['zip_code'] ?? '');
                if ($institute['phone'] === '' && !empty($br['phone'])) {
                    $institute['phone'] = (string) $br['phone'];
                }
                $institute['signature_url'] = api_abs_url($br['signature_path'] ?? null);
            }
        } catch (Throwable $e) {
        }
        $institute['institute_name'] = $institute['name'];

        $stuIdSettings = [];
        $empIdSettings = [];
        try {
            $stuIdSettings = $pdo->query('SELECT * FROM id_card_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
        }
        try {
            $empIdSettings = $pdo->query('SELECT * FROM employee_id_card_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
        }

        $action = strtolower(trim((string) ($_GET['action'] ?? '')));
        if ($action === 'meta') {
            $classes = [];
            $sections = [];
            $shifts = [];
            try {
                $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                try {
                    $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
                } catch (Throwable $e2) {
                }
            }
            try {
                $sections = $pdo->query("SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
            }
            try {
                $shifts = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
            }
            api_ok([
                'institute' => $institute,
                'classes' => $classes,
                'sections' => $sections,
                'shifts' => $shifts,
                'employee_types' => ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'],
                'student_id_settings' => $stuIdSettings,
                'employee_id_settings' => $empIdSettings,
            ]);
        }

        $type = strtolower(trim((string) ($_GET['type'] ?? 'id_card')));
        if (!in_array($type, ['id_card', 'employee_id_card', 'tc', 'testimonial', 'certificate'], true)) {
            api_err('সঠিক type (id_card|employee_id_card|tc|testimonial|certificate) দিন।', 422, 'VALIDATION_ERROR');
        }

        if ($type === 'employee_id_card') {
            $empRaw = trim((string) ($_GET['employee_id'] ?? ''));
            $empType = trim((string) ($_GET['emp_type'] ?? ''));
            $ew = ["e.status = 'Active'"];
            $ep = [];
            if ($branchId > 0) {
                $ew[] = '(e.branch_id = ? OR e.branch_id IS NULL)';
                $ep[] = $branchId;
            }
            if ($empRaw !== '') {
                $eid = ctype_digit($empRaw) ? (int) $empRaw : 0;
                $ew[] = '(e.id = ? OR e.employee_id = ? OR e.name LIKE ?)';
                array_push($ep, $eid, $empRaw, '%' . $empRaw . '%');
            } elseif ($empType !== '' && $empType !== 'All') {
                $ew[] = 'e.type = ?';
                $ep[] = $empType;
            }
            $employees = [];
            try {
                $st = $pdo->prepare(
                    "SELECT e.*, COALESCE(dg.title, e.type, 'Staff') AS designation_title
                     FROM employees e
                     LEFT JOIN designations dg ON dg.id = e.designation_id
                     WHERE " . implode(' AND ', $ew) . '
                     ORDER BY e.name ASC LIMIT 60'
                );
                $st->execute($ep);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
                    $code = (string) ($e['employee_id'] ?? ('EMP-' . (int) $e['id']));
                    $jDate = api_str_or_null($e['joining_date'] ?? null);
                    $employees[] = [
                        'id' => (int) $e['id'],
                        'employee_id' => $code,
                        'name' => (string) ($e['name'] ?? ''),
                        'type' => (string) ($e['type'] ?? 'Staffs'),
                        'designation_title' => (string) ($e['designation_title'] ?? ''),
                        'major_subject' => (string) ($e['major_subject'] ?? ''),
                        'blood_group' => (string) ($e['blood_group'] ?? ''),
                        'mobile' => (string) ($e['mobile'] ?? ''),
                        'email' => (string) ($e['email'] ?? ''),
                        'joining_date' => $jDate,
                        'joining_date_formatted' => $jDate ? date('d-M-Y', strtotime($jDate)) : '',
                        'present_address' => (string) ($e['present_address'] ?? ''),
                        'permanent_address' => (string) ($e['permanent_address'] ?? $e['present_address'] ?? ''),
                        'photo_url' => api_photo_url($e['photo_path'] ?? null),
                        'qr_payload' => 'EMP|' . $code . '|R:' . ((string) ($e['type'] ?? 'Staff')),
                    ];
                }
            } catch (Throwable $ex) {
                api_err('শিক্ষক/স্টাফ তথ্য লোড করা যায়নি।', 500, 'SERVER_ERROR');
            }
            if (!$employees) {
                api_err('কোনো শিক্ষক/স্টাফ পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
            api_ok([
                'document_type' => 'employee_id_card',
                'document_title' => 'Employee Identity Card',
                'issued_date' => date('Y-m-d'),
                'institute' => $institute,
                'employee_id_settings' => $empIdSettings,
                'employee' => $employees[0],
                'employees' => $employees,
            ]);
        }

        $studentRaw = trim((string) ($_GET['student_id'] ?? ''));
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        if ($studentRaw === '' && $classId <= 0) {
            api_err('student_id অথবা class_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $studentId = ctype_digit($studentRaw) ? (int) $studentRaw : 0;

        $students = [];
        try {
            $sw = [];
            $sp = [];
            if ($studentRaw !== '') {
                $sw[] = '(s.id = ? OR s.student_id = ?)';
                array_push($sp, $studentId, $studentRaw);
            } else {
                $sw[] = "s.status = 'Active'";
                $sw[] = 's.class_id = ?';
                $sp[] = $classId;
                if ($sectionId > 0) {
                    $sw[] = 's.section_id = ?';
                    $sp[] = $sectionId;
                }
                if ($shiftId > 0) {
                    $sw[] = 's.shift_id = ?';
                    $sp[] = $shiftId;
                }
            }
            if ($branchId > 0) {
                $sw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $sp[] = $branchId;
            }
            $lim = $studentRaw !== '' ? 1 : 60;
            $st = $pdo->prepare(
                "SELECT s.*, COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(asec.section_name, '') AS section_name,
                        COALESCE(ash.shift_name, '') AS shift_name,
                        COALESCE(ses.session_name, '') AS session_name,
                        COALESCE(ag.group_name, '') AS group_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 LEFT JOIN academic_shifts ash ON ash.id = s.shift_id
                 LEFT JOIN academic_sessions ses ON ses.id = s.session_id
                 LEFT JOIN academic_groups ag ON ag.id = s.group_id
                 WHERE " . implode(' AND ', $sw) . "
                 ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC LIMIT {$lim}"
            );
            $st->execute($sp);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $s) {
                $code = (string) ($s['student_id'] ?? ('STU-' . (int) $s['id']));
                $students[] = [
                    'id' => (int) $s['id'],
                    'student_id' => $code,
                    'roll_no' => (string) ($s['roll_no'] ?? ''),
                    'name_en' => (string) ($s['name_en'] ?? ''),
                    'name_bn' => (string) ($s['name_bn'] ?? ''),
                    'father_name' => (string) ($s['father_name'] ?? ''),
                    'father_phone' => (string) ($s['father_phone'] ?? ''),
                    'mother_name' => (string) ($s['mother_name'] ?? ''),
                    'mother_phone' => (string) ($s['mother_phone'] ?? ''),
                    'guardian_name' => (string) ($s['guardian_name'] ?? ''),
                    'guardian_phone' => (string) ($s['guardian_phone'] ?? ''),
                    'mobile' => (string) ($s['mobile'] ?? $s['guardian_phone'] ?? $s['father_phone'] ?? ''),
                    'dob' => api_str_or_null($s['dob'] ?? $s['date_of_birth'] ?? null),
                    'gender' => (string) ($s['gender'] ?? ''),
                    'religion' => (string) ($s['religion'] ?? ''),
                    'blood_group' => (string) ($s['blood_group'] ?? ''),
                    'present_address' => (string) ($s['present_address'] ?? ''),
                    'permanent_address' => (string) ($s['permanent_address'] ?? ''),
                    'class_name' => (string) $s['class_name'],
                    'section_name' => (string) $s['section_name'],
                    'shift_name' => (string) $s['shift_name'],
                    'session_name' => (string) $s['session_name'],
                    'group_name' => (string) $s['group_name'],
                    'photo_url' => api_photo_url($s['photo_path'] ?? null),
                    'father_photo_url' => api_photo_url($s['father_photo_path'] ?? null),
                    'mother_photo_url' => api_photo_url($s['mother_photo_path'] ?? null),
                    'qr_payload' => 'STU|' . $code . '|C:' . ((string) $s['class_name']) . '|S:' . ((string) $s['session_name']),
                ];
            }
            if (!$students) {
                api_err('শিক্ষার্থী পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
        } catch (Throwable $e) {
            api_err('ডকুমেন্ট ডাটা লোড করা যায়নি।', 500, 'SERVER_ERROR');
        }

        $titles = [
            'id_card' => 'Student Identity Card',
            'tc' => 'Transfer Certificate',
            'testimonial' => 'Student Testimonial',
            'certificate' => 'Study / Character Certificate',
        ];
        $issuedDate = date('Y-m-d');
        api_ok([
            'document_type' => $type,
            'document_title' => $titles[$type],
            'issued_date' => $issuedDate,
            'issue_date' => $issuedDate,
            'institute_name' => $institute['name'],
            'institute_address' => $institute['address'],
            'ref_no' => strtoupper($type) . '-' . date('Y') . '-' . $students[0]['id'],
            'institute' => $institute,
            'student_id_settings' => $stuIdSettings,
            'student' => $students[0],
            'students' => $students,
        ]);
    }

    public static function website(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'website', 'website_settings');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'resolve_inquiry')));
            if ($action === 'update_settings') {
                try {
                    require_once __DIR__ . '/../../../config/website_settings.php';
                    require_once __DIR__ . '/../../../config/website_templates.php';
                    ws_ensure_schema($pdo);
                    wt_ensure_schema($pdo);
                    $theme = mb_substr(trim((string) ($body['active_theme'] ?? 'E-Learning')), 0, 40);
                    $palette = mb_substr(trim((string) ($body['active_palette'] ?? 'default')), 0, 40);
                    $shape = mb_substr(trim((string) ($body['logo_shape'] ?? 'auto')), 0, 20);
                    $height = max(24, min(160, (int) ($body['logo_height'] ?? 64)));
                    $bg = mb_substr(trim((string) ($body['logo_bg'] ?? 'transparent')), 0, 20);
                    $pdo->prepare('UPDATE institute_settings SET website_theme = ?, website_palette = ?, logo_shape = ?, logo_height = ?, logo_bg = ? WHERE id = 1')
                        ->execute([$theme, $palette, $shape, $height, $bg]);
                    api_ok(['active_theme' => $theme, 'active_palette' => $palette], 'ওয়েবসাইট সেটিংস আপডেট হয়েছে');
                } catch (Throwable $e) {
                    api_err('ওয়েবসাইট সেটিংস সংরক্ষণ করা যায়নি।', 500, 'UPDATE_FAILED');
                }
            }
            $id = (int) ($body['id'] ?? $body['inquiry_id'] ?? 0);
            if ($action === 'resolve_inquiry' && $id > 0) {
                try {
                    $pdo->prepare('UPDATE website_inquiries SET is_read = 1 WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id, 'is_read' => 1], 'ইনকোয়ারি সমাধান/পঠিত হিসেবে চিহ্নিত হয়েছে');
                } catch (Throwable $e) {
                    api_err('ইনকোয়ারি আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
                }
            }
            api_err('সঠিক action (resolve_inquiry/update_settings) দিন।', 422, 'VALIDATION_ERROR');
        }

        $settings = [];
        $inquiries = [];
        $categories = [];

        try {
            require_once __DIR__ . '/../../../config/website_settings.php';
            require_once __DIR__ . '/../../../config/website_templates.php';
            ws_ensure_schema($pdo);
            $wtState = wt_resolve_state($pdo, $GLOBALS['tenant'] ?? null);
            $instRow = $pdo->query('SELECT logo_shape, logo_height, logo_bg FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
            $settings = [
                'active_theme' => (string) ($wtState['active_theme'] ?? 'E-Learning'),
                'active_palette' => (string) ($wtState['active_palette'] ?? 'default'),
                'logo_shape' => (string) ($instRow['logo_shape'] ?? 'auto'),
                'logo_height' => (int) ($instRow['logo_height'] ?? 64),
                'logo_bg' => (string) ($instRow['logo_bg'] ?? 'transparent'),
            ];
        } catch (Throwable $e) {
        }
        try {
            $inquiries = $pdo->query('SELECT * FROM website_inquiries ORDER BY is_read ASC, id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            require_once __DIR__ . '/../../../config/website_directory_categories.php';
            wdc_ensure_schema($pdo);
            $categories = $pdo->query('SELECT * FROM website_staff_categories ORDER BY sort_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok([
            'settings' => $settings,
            'inquiries' => $inquiries,
            'staff_categories' => $categories,
        ]);
    }

    public static function security(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $isSuper = !empty($auth['admin']['is_super_admin']);
        $myBranchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : null;
        $isAdmin = $isSuper || (($auth['admin']['user_type'] ?? '') === 'Admin');
        if (!$isAdmin) {
            api_err('শুধুমাত্র Super Admin বা Admin নিরাপত্তা সেটিংস দেখতে ও পরিবর্তন করতে পারবেন।', 403, 'FORBIDDEN');
        }

        try {
            require_once __DIR__ . '/../../../config/permissions.php';
            perm_ensure_tables($pdo);
        } catch (Throwable $e) {
        }
        $menuTree = [];
        try {
            $treePath = __DIR__ . '/../../../admin/inc/menu_permissions_tree.php';
            if (is_file($treePath)) {
                $loadedTree = require $treePath;
                if (is_array($loadedTree)) {
                    $menuTree = $loadedTree;
                }
            }
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'update_permissions')));
            try {
                if ($action === 'revoke_session') {
                    if (!$isSuper) {
                        api_err('শুধুমাত্র Super Admin API সেশন বাতিল করতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                    }
                    $tokenId = (int) ($body['session_id'] ?? $body['id'] ?? 0);
                    if ($tokenId <= 0) {
                        api_err('session_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare('UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE id = ?')->execute([$tokenId]);
                    api_ok(['id' => $tokenId], 'API সেশন বাতিল করা হয়েছে');
                }
                if ($action === 'force_logout_web_session') {
                    if (!$isSuper) {
                        api_err('শুধুমাত্র Super Admin ওয়েব সেশন বন্ধ করতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                    }
                    $sid = (int) ($body['session_id'] ?? $body['id'] ?? 0);
                    if ($sid <= 0) {
                        api_err('session_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare("UPDATE active_sessions SET status = 'ForceLogout' WHERE id = ?")->execute([$sid]);
                    api_ok(['id' => $sid], 'ওয়েব সেশন ফোর্স লগআউট করা হয়েছে');
                }
                if ($action === 'update_security_settings') {
                    if (!$isSuper) {
                        api_err('শুধুমাত্র Super Admin সিকিউরিটি সেটিংস পরিবর্তন করতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                    }
                    $timeout = max(5, min(1440, (int) ($body['session_timeout_minutes'] ?? 60)));
                    $single = !empty($body['force_single_session']) ? 1 : 0;
                    try {
                        $pdo->exec(
                            'CREATE TABLE IF NOT EXISTS security_settings (
                                id INT PRIMARY KEY,
                                session_timeout_minutes INT NOT NULL DEFAULT 60,
                                force_single_session TINYINT(1) NOT NULL DEFAULT 0,
                                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
                        );
                        $pdo->prepare(
                            'INSERT INTO security_settings (id, session_timeout_minutes, force_single_session)
                             VALUES (1, ?, ?)
                             ON DUPLICATE KEY UPDATE session_timeout_minutes = VALUES(session_timeout_minutes), force_single_session = VALUES(force_single_session)'
                        )->execute([$timeout, $single]);
                    } catch (Throwable $eSs) {
                    }
                    api_ok(['session_timeout_minutes' => $timeout, 'force_single_session' => (bool) $single], 'নিরাপত্তা সেটিংস সংরক্ষিত হয়েছে');
                }
                if ($action === 'create_role') {
                    if (!$isSuper) {
                        api_err('শুধুমাত্র Super Admin নতুন Custom Role তৈরি করতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                    }
                    $roleName = trim((string) ($body['role_name'] ?? ''));
                    $desc = mb_substr(trim((string) ($body['description'] ?? '')), 0, 150);
                    if (!preg_match('/^[A-Za-z0-9 _-]{2,30}$/', $roleName)) {
                        api_err('Role-এর নাম ২ থেকে ৩০ অক্ষরের ইংরেজি বর্ণ/সংখ্যা হতে হবে।', 422, 'VALIDATION_ERROR');
                    }
                    $dup = $pdo->prepare('SELECT role_name FROM system_roles WHERE LOWER(role_name) = LOWER(?) LIMIT 1');
                    $dup->execute([$roleName]);
                    if ($dup->fetchColumn()) {
                        api_err('এই নামে Role ইতিমধ্যে আছে।', 409, 'DUPLICATE_ROLE');
                    }
                    $pdo->prepare('INSERT INTO system_roles (role_name, description, is_system) VALUES (?, ?, 0)')
                        ->execute([$roleName, $desc !== '' ? $desc : null]);
                    api_ok(['role_name' => $roleName], 'নতুন Custom Role তৈরি হয়েছে', 201);
                }
                if ($action === 'delete_role') {
                    if (!$isSuper) {
                        api_err('শুধুমাত্র Super Admin Role মুছে ফেলতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                    }
                    $roleName = trim((string) ($body['role_name'] ?? ''));
                    if ($roleName === '') {
                        api_err('role_name আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $srSt = $pdo->prepare('SELECT is_system FROM system_roles WHERE role_name = ? LIMIT 1');
                    $srSt->execute([$roleName]);
                    $sr = $srSt->fetch(PDO::FETCH_ASSOC);
                    if (!$sr) {
                        api_err('Role পাওয়া যায়নি।', 404, 'NOT_FOUND');
                    }
                    if (!empty($sr['is_system']) || in_array($roleName, ['Admin', 'Demo'], true)) {
                        api_err('সিস্টেম Role মুছে ফেলা যাবে না।', 422, 'SYSTEM_ROLE_LOCKED');
                    }
                    $uCntSt = $pdo->prepare('SELECT COUNT(*) FROM system_users WHERE user_type = ?');
                    $uCntSt->execute([$roleName]);
                    if ((int) $uCntSt->fetchColumn() > 0) {
                        api_err('এই Role-এ সক্রিয় ইউজার আছে, তাই মুছে ফেলা যাবে না।', 422, 'ROLE_IN_USE');
                    }
                    $pdo->prepare('DELETE FROM role_menu_permissions WHERE user_type = ?')->execute([$roleName]);
                    $pdo->prepare('DELETE FROM role_permission_settings WHERE user_type = ?')->execute([$roleName]);
                    $pdo->prepare('DELETE FROM system_roles WHERE role_name = ?')->execute([$roleName]);
                    api_ok(['role_name' => $roleName], 'Custom Role মুছে ফেলা হয়েছে');
                }
                if ($action === 'save_role_permissions') {
                    if (!$isSuper) {
                        api_err('শুধুমাত্র Super Admin Role-এর পারমিশন পরিবর্তন করতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                    }
                    $roleName = trim((string) ($body['role_name'] ?? ''));
                    if ($roleName === '') {
                        api_err('role_name আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $restricted = !empty($body['restricted']) ? 1 : 0;
                    $keys = is_array($body['perm_keys'] ?? null) ? array_values(array_unique(array_map('strval', $body['perm_keys']))) : [];
                    $addSet = array_flip(is_array($body['perm_add'] ?? null) ? array_map('strval', $body['perm_add']) : []);
                    $editSet = array_flip(is_array($body['perm_edit'] ?? null) ? array_map('strval', $body['perm_edit']) : []);
                    $delSet = array_flip(is_array($body['perm_del'] ?? null) ? array_map('strval', $body['perm_del']) : []);

                    $pdo->beginTransaction();
                    try {
                        $pdo->prepare(
                            'INSERT INTO role_permission_settings (user_type, restricted) VALUES (?, ?)
                             ON DUPLICATE KEY UPDATE restricted = VALUES(restricted)'
                        )->execute([$roleName, $restricted]);
                        $pdo->prepare('DELETE FROM role_menu_permissions WHERE user_type = ?')->execute([$roleName]);
                        $ins = $pdo->prepare('INSERT INTO role_menu_permissions (user_type, page_key, can_add, can_edit, can_delete) VALUES (?, ?, ?, ?, ?)');
                        foreach ($keys as $pk) {
                            $pkClean = mb_substr(trim($pk), 0, 100);
                            if ($pkClean === '') {
                                continue;
                            }
                            $ins->execute([
                                $roleName,
                                $pkClean,
                                isset($addSet[$pk]) ? 1 : 0,
                                isset($editSet[$pk]) ? 1 : 0,
                                isset($delSet[$pk]) ? 1 : 0,
                            ]);
                        }
                        $pdo->commit();
                    } catch (Throwable $eTx) {
                        if ($pdo->inTransaction()) {
                            $pdo->rollBack();
                        }
                        throw $eTx;
                    }
                    api_ok(['role_name' => $roleName, 'restricted' => (bool) $restricted, 'count' => count($keys)], 'Role-এর পারমিশন সংরক্ষিত হয়েছে');
                }
                if ($action === 'toggle_permission') {
                    $uid = (int) ($body['user_id'] ?? $body['uid'] ?? 0);
                    $perm = mb_substr(trim((string) ($body['permission'] ?? $body['page_key'] ?? '')), 0, 100);
                    $enabled = !empty($body['enabled']);
                    if ($uid <= 0 || $perm === '') {
                        api_err('user_id ও permission আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if (!$isSuper) {
                        $uSt = $pdo->prepare('SELECT user_type, branch_id FROM system_users WHERE id = ? LIMIT 1');
                        $uSt->execute([$uid]);
                        $uMeta = $uSt->fetch(PDO::FETCH_ASSOC);
                        if (!$uMeta || in_array((string) $uMeta['user_type'], ['Admin', 'Demo'], true) || ($myBranchId && (int) ($uMeta['branch_id'] ?? 0) !== $myBranchId)) {
                            api_err('এই ইউজারের পারমিশন পরিবর্তনের অনুমতি নেই।', 403, 'FORBIDDEN');
                        }
                    }
                    $uChk = $pdo->prepare('SELECT COALESCE(permissions_restricted, 0) FROM system_users WHERE id = ? LIMIT 1');
                    $uChk->execute([$uid]);
                    $wasRestricted = (int) ($uChk->fetchColumn() ?: 0) === 1;
                    if (!$wasRestricted && !$enabled) {
                        $pdo->prepare('UPDATE system_users SET permissions_restricted = 1 WHERE id = ?')->execute([$uid]);
                        $allKeys = function_exists('perm_valid_page_keys') ? perm_valid_page_keys() : [];
                        $insAll = $pdo->prepare('INSERT IGNORE INTO user_menu_permissions (system_user_id, page_key, can_add, can_edit, can_delete) VALUES (?, ?, 1, 1, 0)');
                        foreach ($allKeys as $ak) {
                            if ($ak !== $perm) {
                                $insAll->execute([$uid, $ak]);
                            }
                        }
                    } else {
                        $pdo->prepare('UPDATE system_users SET permissions_restricted = 1 WHERE id = ?')->execute([$uid]);
                        if ($enabled) {
                            $ex = $pdo->prepare('SELECT id FROM user_menu_permissions WHERE system_user_id = ? AND page_key = ? LIMIT 1');
                            $ex->execute([$uid, $perm]);
                            if (!$ex->fetchColumn()) {
                                $pdo->prepare('INSERT INTO user_menu_permissions (system_user_id, page_key, can_add, can_edit, can_delete) VALUES (?, ?, 1, 1, 0)')
                                    ->execute([$uid, $perm]);
                            }
                        } else {
                            $pdo->prepare('DELETE FROM user_menu_permissions WHERE system_user_id = ? AND page_key = ?')->execute([$uid, $perm]);
                        }
                    }
                    api_ok(['user_id' => $uid, 'permission' => $perm, 'enabled' => $enabled], 'পারমিশন আপডেট হয়েছে');
                }
                if ($action === 'update_permissions' || $action === 'save_user_permissions') {
                    $uid = (int) ($body['user_id'] ?? $body['uid'] ?? 0);
                    if ($uid <= 0) {
                        api_err('user_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if (!$isSuper) {
                        $uSt = $pdo->prepare('SELECT user_type, branch_id FROM system_users WHERE id = ? LIMIT 1');
                        $uSt->execute([$uid]);
                        $uMeta = $uSt->fetch(PDO::FETCH_ASSOC);
                        if (!$uMeta || in_array((string) $uMeta['user_type'], ['Admin', 'Demo'], true) || ($myBranchId && (int) ($uMeta['branch_id'] ?? 0) !== $myBranchId)) {
                            api_err('এই ইউজারের পারমিশন পরিবর্তনের অনুমতি নেই।', 403, 'FORBIDDEN');
                        }
                    }
                    $restricted = !empty($body['restricted']) ? 1 : 0;
                    $keys = is_array($body['perm_keys'] ?? null) ? array_map('strval', $body['perm_keys']) : [];
                    $pAdd = is_array($body['perm_add'] ?? null) ? array_map('strval', $body['perm_add']) : [];
                    $pEdit = is_array($body['perm_edit'] ?? null) ? array_map('strval', $body['perm_edit']) : [];
                    $pDel = is_array($body['perm_del'] ?? null) ? array_map('strval', $body['perm_del']) : [];

                    if (function_exists('perm_save_user_permissions')) {
                        perm_save_user_permissions($pdo, $uid, $restricted, $keys, $pAdd, $pEdit, $pDel);
                    } else {
                        $pdo->prepare('UPDATE system_users SET permissions_restricted = ? WHERE id = ?')->execute([$restricted, $uid]);
                        $pdo->prepare('DELETE FROM user_menu_permissions WHERE system_user_id = ?')->execute([$uid]);
                        $addSet = array_flip($pAdd);
                        $editSet = array_flip($pEdit);
                        $delSet = array_flip($pDel);
                        $ins = $pdo->prepare('INSERT INTO user_menu_permissions (system_user_id, page_key, can_add, can_edit, can_delete) VALUES (?, ?, ?, ?, ?)');
                        foreach ($keys as $pk) {
                            $ins->execute([$uid, mb_substr($pk, 0, 100), isset($addSet[$pk]) ? 1 : 0, isset($editSet[$pk]) ? 1 : 0, isset($delSet[$pk]) ? 1 : 0]);
                        }
                    }
                    api_ok(['user_id' => $uid, 'restricted' => (bool) $restricted, 'perm_keys' => $keys], 'পারমিশন আপডেট হয়েছে');
                }
                api_err('সঠিক action দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                error_log('[admin/security POST] ' . $e->getMessage());
                api_err('নিরাপত্তা সেটিংস আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        $users = [];
        $roles = [];
        $loginLogs = [];
        $activityLogs = [];
        $activeSessions = [];
        $webActiveSessions = [];
        $secSettings = ['session_timeout_minutes' => 60, 'force_single_session' => false];

        $roleRestrictedMap = [];
        $rolePermMap = [];
        try {
            foreach ($pdo->query('SELECT user_type, restricted FROM role_permission_settings')->fetchAll(PDO::FETCH_ASSOC) as $rs) {
                $roleRestrictedMap[(string) $rs['user_type']] = !empty($rs['restricted']);
            }
            foreach ($pdo->query('SELECT user_type, page_key, can_add, can_edit, can_delete FROM role_menu_permissions')->fetchAll(PDO::FETCH_ASSOC) as $rp) {
                $rolePermMap[(string) $rp['user_type']][(string) $rp['page_key']] = [
                    'add' => !empty($rp['can_add']),
                    'edit' => !empty($rp['can_edit']),
                    'delete' => !empty($rp['can_delete']),
                ];
            }
            $cntByRole = [];
            foreach ($pdo->query('SELECT user_type, COUNT(*) AS c FROM system_users GROUP BY user_type')->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $cntByRole[(string) $cr['user_type']] = (int) $cr['c'];
            }
            foreach ($pdo->query('SELECT role_name, description, is_system FROM system_roles ORDER BY is_system DESC, role_name ASC')->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $rn = (string) $sr['role_name'];
                if ($rn === 'Demo' && !$isSuper) {
                    continue;
                }
                $roles[] = [
                    'role_name' => $rn,
                    'description' => api_str_or_null($sr['description'] ?? null),
                    'is_system' => !empty($sr['is_system']),
                    'is_privileged' => in_array($rn, ['Admin', 'Demo'], true),
                    'restricted' => !empty($roleRestrictedMap[$rn]),
                    'user_count' => $cntByRole[$rn] ?? 0,
                    'perm_rows' => $rolePermMap[$rn] ?? new stdClass(),
                ];
            }
        } catch (Throwable $e) {
        }

        try {
            $uw = $isSuper ? '1=1' : ("u.user_type <> 'Demo'" . ($myBranchId ? ' AND u.branch_id = ' . (int) $myBranchId : ''));
            $uSt = $pdo->query(
                "SELECT u.id, u.branch_id, COALESCE(b.branch_name, '') AS branch_name, u.username, u.full_name, u.role_title, u.user_type, u.status,
                        COALESCE(u.permissions_restricted, 0) AS permissions_restricted
                 FROM system_users u
                 LEFT JOIN branches b ON b.id = u.branch_id
                 WHERE {$uw} ORDER BY u.id ASC LIMIT 120"
            );
            $uRows = $uSt ? $uSt->fetchAll(PDO::FETCH_ASSOC) : [];
            $pMap = [];
            $pRowsMap = [];
            try {
                $pSt = $pdo->query('SELECT system_user_id, page_key, can_add, can_edit, can_delete FROM user_menu_permissions');
                foreach ($pSt ? $pSt->fetchAll(PDO::FETCH_ASSOC) : [] as $pr) {
                    $uidKey = (int) $pr['system_user_id'];
                    $pk = (string) $pr['page_key'];
                    $pMap[$uidKey][] = $pk;
                    $pRowsMap[$uidKey][$pk] = [
                        'add' => !empty($pr['can_add']),
                        'edit' => !empty($pr['can_edit']),
                        'delete' => !empty($pr['can_delete']),
                    ];
                }
            } catch (Throwable $e) {
            }
            foreach ($uRows as $ur) {
                $uid = (int) $ur['id'];
                $pKeys = $pMap[$uid] ?? [];
                $users[] = [
                    'id' => $uid,
                    'branch_id' => !empty($ur['branch_id']) ? (int) $ur['branch_id'] : null,
                    'branch_name' => (string) ($ur['branch_name'] ?? ''),
                    'username' => (string) ($ur['username'] ?? ''),
                    'full_name' => (string) ($ur['full_name'] ?? ''),
                    'role_title' => (string) ($ur['role_title'] ?? ''),
                    'user_type' => (string) ($ur['user_type'] ?? ''),
                    'status' => (string) ($ur['status'] ?? 'Active'),
                    'permissions_restricted' => !empty($ur['permissions_restricted']),
                    'perm_keys' => $pKeys,
                    'permissions' => $pKeys,
                    'perm_rows' => $pRowsMap[$uid] ?? new stdClass(),
                ];
            }
        } catch (Throwable $e) {
        }
        try {
            foreach ($pdo->query('SELECT id, username, user_type, login_status, ip_address, device_type, browser, os, login_time FROM login_logs ORDER BY id DESC LIMIT 60')->fetchAll(PDO::FETCH_ASSOC) as $lg) {
                $lg['status'] = (string) ($lg['login_status'] ?? '');
                $lg['login_at'] = (string) ($lg['login_time'] ?? '');
                $loginLogs[] = $lg;
            }
        } catch (Throwable $e) {
        }
        try {
            $activityLogs = $pdo->query('SELECT id, username, user_type, module, action, description, ip_address, created_at FROM activity_logs ORDER BY id DESC LIMIT 80')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            foreach ($pdo->query(
                'SELECT id, portal, user_id, meta_username, device_id, device_name, expires_at, created_at
                 FROM api_refresh_tokens
                 WHERE revoked_at IS NULL AND expires_at > NOW()
                 ORDER BY created_at DESC LIMIT 60'
            )->fetchAll(PDO::FETCH_ASSOC) as $sess) {
                $sess['user_label'] = trim((string) ($sess['meta_username'] ?? '')) ?: (ucfirst((string) ($sess['portal'] ?? 'user')) . ' #' . (int) ($sess['user_id'] ?? 0));
                $sess['last_used_at'] = (string) ($sess['created_at'] ?? '');
                $activeSessions[] = $sess;
            }
        } catch (Throwable $e) {
        }
        if ($isSuper) {
            try {
                $webActiveSessions = $pdo->query(
                    "SELECT id, username, user_type, ip_address, device_type, browser, os, login_time, last_activity
                     FROM active_sessions WHERE status = 'Active' ORDER BY last_activity DESC LIMIT 60"
                )->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
            }
            try {
                $ss = $pdo->query('SELECT session_timeout_minutes, force_single_session FROM security_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
                if ($ss) {
                    $secSettings = [
                        'session_timeout_minutes' => (int) ($ss['session_timeout_minutes'] ?? 60),
                        'force_single_session' => !empty($ss['force_single_session']),
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        api_ok([
            'is_super_admin' => $isSuper,
            'menu_tree' => $menuTree,
            'roles' => $roles,
            'rbac_users' => $users,
            'login_logs' => $loginLogs,
            'activity_logs' => $activityLogs,
            'active_api_sessions' => $activeSessions,
            'sessions' => $activeSessions,
            'web_active_sessions' => $webActiveSessions,
            'security_settings' => $secSettings,
        ]);
    }

    public static function transferCertificates(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'academic', 'academic_transfer_certificate');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;

        require_once __DIR__ . '/../../../config/transfer_certificate_helpers.php';
        tc_records_ensure_schema($pdo);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'save')));

            if ($action === 'delete') {
                $id = (int) ($body['id'] ?? 0);
                if ($id <= 0) {
                    api_err('সঠিক TC ID দিন।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare('DELETE FROM student_transfer_certificates WHERE id = ?')->execute([$id]);
                api_ok(['id' => $id], 'Transfer Certificate মুছে ফেলা হয়েছে');
            }

            $id = (int) ($body['id'] ?? 0);
            $studentName = mb_substr(trim((string) ($body['student_name'] ?? '')), 0, 180);
            if ($studentName === '') {
                api_err('শিক্ষার্থীর নাম (student_name) আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
            $serialNo = mb_substr(trim((string) ($body['serial_no'] ?? '')), 0, 50);
            if ($serialNo === '') {
                $serialNo = tc_next_serial_no($pdo);
            }
            $issueDateIso = trim((string) ($body['issue_date_iso'] ?? ''));
            $issueDateVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $issueDateIso) ? $issueDateIso : date('Y-m-d');
            $issueDateText = mb_substr(trim((string) ($body['issue_date_text'] ?? $issueDateVal)), 0, 60);

            $fields = [
                'student_row_id'        => (int) ($body['student_row_id'] ?? 0),
                'serial_no'             => $serialNo,
                'id_no'                 => mb_substr(trim((string) ($body['id_no'] ?? '')), 0, 50),
                'student_name'          => $studentName,
                'guardian_name'         => mb_substr(trim((string) ($body['guardian_name'] ?? '')), 0, 180),
                'nationality'           => mb_substr(trim((string) ($body['nationality'] ?? 'Bangladeshi')), 0, 80),
                'scheduled_caste_tribe' => mb_substr(trim((string) ($body['scheduled_caste_tribe'] ?? 'No')), 0, 80),
                'first_admission_info'  => mb_substr(trim((string) ($body['first_admission_info'] ?? '')), 0, 150),
                'dob_text'              => mb_substr(trim((string) ($body['dob_text'] ?? '')), 0, 60),
                'last_class_studied'    => mb_substr(trim((string) ($body['last_class_studied'] ?? '')), 0, 100),
                'last_exam_result'      => mb_substr(trim((string) ($body['last_exam_result'] ?? '')), 0, 150),
                'failed_info'           => mb_substr(trim((string) ($body['failed_info'] ?? 'No')), 0, 100),
                'dues_paid_upto'        => mb_substr(trim((string) ($body['dues_paid_upto'] ?? '')), 0, 100),
                'fee_concession_info'   => mb_substr(trim((string) ($body['fee_concession_info'] ?? 'No')), 0, 150),
                'ncc_scout_guide_info'  => mb_substr(trim((string) ($body['ncc_scout_guide_info'] ?? 'No')), 0, 150),
                'extracurricular_info'  => mb_substr(trim((string) ($body['extracurricular_info'] ?? '')), 0, 255),
                'general_conduct'       => mb_substr(trim((string) ($body['general_conduct'] ?? 'GOOD')), 0, 100),
                'application_date_text' => mb_substr(trim((string) ($body['application_date_text'] ?? '')), 0, 60),
                'issue_date_text'       => $issueDateText,
                'issue_date_iso'        => $issueDateVal,
                'leaving_reason'        => mb_substr(trim((string) ($body['leaving_reason'] ?? '')), 0, 255),
                'other_remarks'         => mb_substr(trim((string) ($body['other_remarks'] ?? 'No')), 0, 255),
                'issued_by'             => self::actorName($auth),
            ];

            if ($id > 0) {
                $sets = [];
                $params = [];
                foreach ($fields as $col => $val) {
                    $sets[] = "`{$col}` = ?";
                    $params[] = $val;
                }
                $params[] = $id;
                $pdo->prepare('UPDATE student_transfer_certificates SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
                api_ok(['id' => $id, 'serial_no' => $serialNo], 'Transfer Certificate আপডেট হয়েছে');
            }

            $fields['branch_id'] = $branchId > 0 ? $branchId : null;
            $cols = array_keys($fields);
            $placeholders = implode(', ', array_fill(0, count($cols), '?'));
            $pdo->prepare('INSERT INTO student_transfer_certificates (`' . implode('`, `', $cols) . "`) VALUES ({$placeholders})")
                ->execute(array_values($fields));
            api_ok(['id' => (int) $pdo->lastInsertId(), 'serial_no' => $serialNo], 'Transfer Certificate সংরক্ষিত হয়েছে', 201);
        }

        // Optional prefill lookup by student_id code or DB id
        $prefillStudent = null;
        $lookup = trim((string) ($_GET['lookup_student'] ?? ''));
        if ($lookup !== '') {
            try {
                $st = $pdo->prepare(
                    "SELECT s.*, COALESCE(ac.class_name, '') AS class_name
                     FROM students s
                     LEFT JOIN academic_classes ac ON ac.id = s.class_id
                     WHERE s.student_id = ? OR s.id = ? LIMIT 1"
                );
                $st->execute([$lookup, (int) $lookup]);
                $sr = $st->fetch(PDO::FETCH_ASSOC);
                if ($sr) {
                    $prefillStudent = [
                        'student_row_id' => (int) $sr['id'],
                        'id_no' => (string) ($sr['student_id'] ?? ''),
                        'student_name' => (string) ($sr['name_en'] ?: ($sr['name_bn'] ?? '')),
                        'guardian_name' => (string) ($sr['father_name'] ?: ($sr['guardian_name'] ?? '')),
                        'dob_text' => (string) ($sr['dob'] ?? $sr['date_of_birth'] ?? ''),
                        'last_class_studied' => (string) ($sr['class_name'] ?? ''),
                        'first_admission_info' => (string) ($sr['admission_date'] ?? ''),
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        $items = [];
        try {
            $w = ['1=1'];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(branch_id = ? OR branch_id IS NULL)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare('SELECT * FROM student_transfer_certificates WHERE ' . implode(' AND ', $w) . ' ORDER BY id DESC LIMIT 100');
            $st->execute($p);
            $items = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
        }

        api_ok([
            'next_serial_no' => tc_next_serial_no($pdo),
            'prefill_student' => $prefillStudent,
            'items' => $items,
        ]);
    }
}
