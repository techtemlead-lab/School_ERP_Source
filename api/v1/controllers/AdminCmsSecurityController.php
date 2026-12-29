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
            $groupId = (int) ($body['group_id'] ?? 0);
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
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;

        $type = strtolower(trim((string) ($_GET['type'] ?? 'id_card')));
        if (!in_array($type, ['id_card', 'tc', 'testimonial', 'certificate'], true)) {
            api_err('সঠিক type (id_card|tc|testimonial|certificate) দিন।', 422, 'VALIDATION_ERROR');
        }
        $studentId = (int) ($_GET['student_id'] ?? 0);
        if ($studentId <= 0) {
            api_err('student_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }

        $institute = [
            'name' => (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP'),
            'address' => '',
            'phone' => '',
            'email' => '',
            'eiin' => '',
            'logo_url' => null,
        ];
        try {
            $row = $pdo->query('SELECT * FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $institute['name'] = (string) ($row['institute_name'] ?? $institute['name']);
                $institute['address'] = (string) ($row['address'] ?? '');
                $institute['phone'] = (string) ($row['phone'] ?? $row['phone_number'] ?? '');
                $institute['email'] = (string) ($row['email'] ?? '');
                $institute['eiin'] = (string) ($row['eiin'] ?? $row['eiin_no'] ?? '');
                $institute['logo_url'] = api_abs_url($row['logo_path'] ?? $row['institute_logo'] ?? null);
            }
        } catch (Throwable $e) {
        }

        $student = null;
        try {
            $sw = ['s.id = ?'];
            $sp = [$studentId];
            if ($branchId > 0) {
                $sw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $sp[] = $branchId;
            }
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
                 WHERE " . implode(' AND ', $sw) . ' LIMIT 1'
            );
            $st->execute($sp);
            $s = $st->fetch(PDO::FETCH_ASSOC);
            if (!$s) {
                api_err('শিক্ষার্থী পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
            $student = [
                'id' => (int) $s['id'],
                'student_id' => (string) ($s['student_id'] ?? ''),
                'roll_no' => (string) ($s['roll_no'] ?? ''),
                'name_en' => (string) ($s['name_en'] ?? ''),
                'name_bn' => (string) ($s['name_bn'] ?? ''),
                'father_name' => (string) ($s['father_name'] ?? ''),
                'mother_name' => (string) ($s['mother_name'] ?? ''),
                'guardian_phone' => (string) ($s['guardian_phone'] ?? ''),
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
                'photo_url' => api_abs_url($s['photo_path'] ?? null),
            ];
        } catch (Throwable $e) {
            api_err('ডকুমেন্ট ডাটা লোড করা যায়নি।', 500, 'SERVER_ERROR');
        }

        $titles = [
            'id_card' => 'Student Identity Card',
            'tc' => 'Transfer Certificate',
            'testimonial' => 'Student Testimonial',
            'certificate' => 'Study / Character Certificate',
        ];
        api_ok([
            'document_type' => $type,
            'document_title' => $titles[$type],
            'issued_date' => date('Y-m-d'),
            'ref_no' => strtoupper($type) . '-' . date('Y') . '-' . $student['id'],
            'institute' => $institute,
            'student' => $student,
        ]);
    }

    public static function website(PDO $pdo): never
    {
        api_require_auth($pdo, 'admin');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'resolve_inquiry')));
            $id = (int) ($body['id'] ?? $body['inquiry_id'] ?? 0);
            if ($action === 'resolve_inquiry' && $id > 0) {
                try {
                    $pdo->prepare('UPDATE website_inquiries SET is_read = 1 WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id, 'is_read' => 1], 'ইনকোয়ারি সমাধান/পঠিত হিসেবে চিহ্নিত হয়েছে');
                } catch (Throwable $e) {
                    api_err('ইনকোয়ারি আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
                }
            }
            api_err('সঠিক action (resolve_inquiry) ও id দিন।', 422, 'VALIDATION_ERROR');
        }

        $settings = [];
        $inquiries = [];
        $categories = [];

        try {
            require_once __DIR__ . '/../../../config/website_settings.php';
            ws_ensure_schema($pdo);
            $rawWs = ws_get($pdo);
            $settings = [
                'active_theme' => (string) ($rawWs['active_theme'] ?? 'classic'),
                'active_palette' => (string) ($rawWs['active_palette'] ?? 'default'),
                'logo_shape' => (string) ($rawWs['logo_shape'] ?? 'auto'),
                'logo_height' => (int) ($rawWs['logo_height'] ?? 64),
                'logo_bg' => (string) ($rawWs['logo_bg'] ?? 'transparent'),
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
        $isAdmin = $isSuper || (($auth['admin']['user_type'] ?? '') === 'Admin');

        try {
            require_once __DIR__ . '/../../../config/permissions.php';
            perm_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            if (!$isAdmin) {
                api_err('শুধুমাত্র Super Admin বা Admin নিরাপত্তা সেটিংস পরিবর্তন করতে পারবেন।', 403, 'FORBIDDEN');
            }
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'update_permissions')));
            try {
                if ($action === 'revoke_session') {
                    $tokenId = (int) ($body['session_id'] ?? $body['id'] ?? 0);
                    if ($tokenId <= 0) {
                        api_err('session_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare('UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE id = ?')->execute([$tokenId]);
                    api_ok(['id' => $tokenId], 'API সেশন বাতিল করা হয়েছে');
                }
                if ($action === 'update_permissions') {
                    $uid = (int) ($body['user_id'] ?? $body['uid'] ?? 0);
                    if ($uid <= 0) {
                        api_err('user_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $restricted = !empty($body['restricted']) ? 1 : 0;
                    $keys = is_array($body['perm_keys'] ?? null) ? array_map('strval', $body['perm_keys']) : [];
                    $pAdd = is_array($body['perm_add'] ?? null) ? array_map('strval', $body['perm_add']) : $keys;
                    $pEdit = is_array($body['perm_edit'] ?? null) ? array_map('strval', $body['perm_edit']) : $keys;
                    $pDel = is_array($body['perm_del'] ?? null) ? array_map('strval', $body['perm_del']) : [];

                    if (function_exists('perm_save_user_permissions')) {
                        perm_save_user_permissions($pdo, $uid, $restricted, $keys, $pAdd, $pEdit, $pDel);
                    } else {
                        $pdo->prepare('UPDATE system_users SET permissions_restricted = ? WHERE id = ?')->execute([$restricted, $uid]);
                        $pdo->prepare('DELETE FROM user_menu_permissions WHERE system_user_id = ?')->execute([$uid]);
                        $ins = $pdo->prepare('INSERT INTO user_menu_permissions (system_user_id, page_key, can_add, can_edit, can_delete) VALUES (?, ?, 1, 1, 0)');
                        foreach ($keys as $pk) {
                            $ins->execute([$uid, mb_substr($pk, 0, 100)]);
                        }
                    }
                    api_ok(['user_id' => $uid, 'restricted' => (bool) $restricted, 'perm_keys' => $keys], 'পারমিশন আপডেট হয়েছে');
                }
                api_err('সঠিক action (update_permissions|revoke_session) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                error_log('[admin/security POST] ' . $e->getMessage());
                api_err('নিরাপত্তা সেটিংস আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        $users = [];
        $loginLogs = [];
        $activeSessions = [];

        try {
            $uSt = $pdo->query("SELECT id, username, full_name, role_title, user_type, status, COALESCE(permissions_restricted, 0) AS permissions_restricted FROM system_users WHERE user_type <> 'Demo' ORDER BY id ASC LIMIT 80");
            $uRows = $uSt ? $uSt->fetchAll(PDO::FETCH_ASSOC) : [];
            $pMap = [];
            try {
                $pSt = $pdo->query('SELECT system_user_id, page_key FROM user_menu_permissions');
                foreach ($pSt ? $pSt->fetchAll(PDO::FETCH_ASSOC) : [] as $pr) {
                    $pMap[(int) $pr['system_user_id']][] = (string) $pr['page_key'];
                }
            } catch (Throwable $e) {
            }
            foreach ($uRows as $ur) {
                $uid = (int) $ur['id'];
                $users[] = [
                    'id' => $uid,
                    'username' => (string) ($ur['username'] ?? ''),
                    'full_name' => (string) ($ur['full_name'] ?? ''),
                    'role_title' => (string) ($ur['role_title'] ?? ''),
                    'user_type' => (string) ($ur['user_type'] ?? ''),
                    'status' => (string) ($ur['status'] ?? 'Active'),
                    'permissions_restricted' => !empty($ur['permissions_restricted']),
                    'perm_keys' => $pMap[$uid] ?? [],
                ];
            }
        } catch (Throwable $e) {
        }
        try {
            $loginLogs = $pdo->query('SELECT id, username, user_type, login_status, ip_address, device_type, browser, os, login_time FROM login_logs ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $activeSessions = $pdo->query(
                'SELECT id, portal, user_id, meta_username, device_id, device_name, expires_at, created_at
                 FROM api_refresh_tokens
                 WHERE revoked_at IS NULL AND expires_at > NOW()
                 ORDER BY created_at DESC LIMIT 60'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok([
            'rbac_users' => $users,
            'login_logs' => $loginLogs,
            'active_api_sessions' => $activeSessions,
        ]);
    }

    public static function transferCertificates(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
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
