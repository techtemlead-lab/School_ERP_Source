<?php
declare(strict_types=1);

class AuthController
{
    private static function normBdPhone(string $raw): string
    {
        $digits = (string) preg_replace('/\D+/', '', $raw);
        if (strlen($digits) === 13 && str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '1')) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    private static function isRealBdPhone(string $raw): bool
    {
        if (strcasecmp(trim($raw), '01XXXXXXXXX') === 0) {
            return false;
        }
        return (bool) preg_match('/^01[3-9]\d{8}$/', self::normBdPhone($raw));
    }

    public static function studentSummaryPayload(PDO $pdo, array $s): array
    {
        $lookup = static function (string $table, string $col, mixed $id) use ($pdo): string {
            $iid = (int) ($id ?? 0);
            if ($iid <= 0) {
                return '';
            }
            try {
                $q = $pdo->prepare("SELECT `$col` FROM `$table` WHERE id = ? LIMIT 1");
                $q->execute([$iid]);
                return (string) ($q->fetchColumn() ?: '');
            } catch (Throwable $e) {
                return '';
            }
        };

        return [
            'id' => (int) $s['id'],
            'student_id' => (string) ($s['student_id'] ?? ''),
            'roll_no' => (string) ($s['roll_no'] ?? ''),
            'name_en' => (string) ($s['name_en'] ?? ''),
            'name_bn' => (string) ($s['name_bn'] ?? ''),
            'branch_id' => !empty($s['branch_id']) ? (int) $s['branch_id'] : null,
            'session_id' => !empty($s['session_id']) ? (int) $s['session_id'] : null,
            'class_id' => !empty($s['class_id']) ? (int) $s['class_id'] : null,
            'section_id' => !empty($s['section_id']) ? (int) $s['section_id'] : null,
            'shift_id' => !empty($s['shift_id']) ? (int) $s['shift_id'] : null,
            'group_id' => !empty($s['group_id']) ? (int) $s['group_id'] : null,
            'class_name' => $lookup('academic_classes', 'class_name', $s['class_id'] ?? 0),
            'section_name' => $lookup('academic_sections', 'section_name', $s['section_id'] ?? 0),
            'shift_name' => $lookup('academic_shifts', 'shift_name', $s['shift_id'] ?? 0),
            'session_name' => $lookup('academic_sessions', 'session_name', $s['session_id'] ?? 0),
            'photo_url' => !empty($s['photo_path']) ? api_abs_url((string) $s['photo_path']) : null,
            'guardian_phone' => (string) ($s['guardian_phone'] ?? ''),
        ];
    }

    public static function childrenList(PDO $pdo, array $siblingIds): array
    {
        if (!$siblingIds) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($siblingIds), '?'));
        $st = $pdo->prepare(
            "SELECT * FROM students WHERE id IN ($placeholders) AND status = 'Active' ORDER BY id ASC"
        );
        $st->execute(array_values($siblingIds));
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $out[] = self::studentSummaryPayload($pdo, $row);
        }
        return $out;
    }

    public static function teacherSummaryPayload(PDO $pdo, array $t): array
    {
        $desig = '';
        $empType = (string) ($t['type'] ?? 'Teachers');
        try {
            if (!empty($t['designation_id'])) {
                $q = $pdo->prepare('SELECT title FROM designations WHERE id = ? LIMIT 1');
                $q->execute([(int) $t['designation_id']]);
                $desig = (string) ($q->fetchColumn() ?: '');
            }
            if (!empty($t['employee_type_id'])) {
                $q2 = $pdo->prepare('SELECT name FROM employee_types WHERE id = ? LIMIT 1');
                $q2->execute([(int) $t['employee_type_id']]);
                $et = (string) ($q2->fetchColumn() ?: '');
                if ($et !== '') {
                    $empType = $et;
                }
            }
        } catch (Throwable $e) {
        }

        return [
            'id' => (int) $t['id'],
            'employee_id' => (string) ($t['employee_id'] ?? ''),
            'name' => (string) ($t['name'] ?? ''),
            'designation' => $desig,
            'employee_type' => $empType,
            'branch_id' => !empty($t['branch_id']) ? (int) $t['branch_id'] : null,
            'mobile' => (string) ($t['mobile'] ?? ''),
            'email' => (string) ($t['email'] ?? ''),
            'joining_date' => api_str_or_null($t['joining_date'] ?? null),
            'photo_url' => !empty($t['photo_path']) ? api_abs_url((string) $t['photo_path']) : null,
            'must_change_password' => !erp_is_demo() && !empty($t['must_change_password']),
        ];
    }

    private static function issueTokenPair(
        PDO $pdo,
        string $portal,
        int $uid,
        array $siblings,
        int $branchId,
        ?string $guardianPhone,
        string $deviceId,
        string $deviceName
    ): array {
        $accessToken = api_jwt_issue([
            'portal' => $portal,
            'uid' => $uid,
            'siblings' => $siblings,
            'branch_id' => $branchId,
        ], 1800);

        $rawRefresh = bin2hex(random_bytes(32));
        $hash = hash('sha256', $rawRefresh);
        $expiresAt = date('Y-m-d H:i:s', time() + 86400 * 30);

        $pdo->prepare(
            "INSERT INTO api_refresh_tokens (portal, user_id, guardian_phone, branch_id, token_hash, device_id, device_name, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $portal,
            $uid,
            $guardianPhone,
            $branchId,
            $hash,
            mb_substr($deviceId, 0, 120),
            mb_substr($deviceName, 0, 150),
            $expiresAt,
        ]);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $rawRefresh,
            'expires_in' => 1800,
        ];
    }

    public static function login(PDO $pdo): never
    {
        $body = api_read_json_body();
        $portal = strtolower(trim((string) ($body['portal'] ?? 'student')));
        if (!in_array($portal, ['student', 'teacher'], true)) {
            api_err('শুধু শিক্ষার্থী/অভিভাবক অথবা শিক্ষক পোর্টাল সাপোর্টেড।', 400, 'INVALID_PORTAL');
        }
        $identifier = trim((string) ($body['identifier'] ?? $body['username'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $branchId = (int) ($body['branch_id'] ?? 0);
        $deviceId = trim((string) ($body['device_id'] ?? 'android'));
        $deviceName = trim((string) ($body['device_name'] ?? 'Android Device'));

        api_check_rate_limit($pdo, 'api-' . $portal, $identifier);

        if ($identifier === '' || $password === '') {
            api_err('আইডি/মোবাইল নম্বর ও পাসওয়ার্ড দিন।', 422, 'VALIDATION_ERROR');
        }

        if ($portal === 'student') {
            $branches = [];
            try {
                $branches = $pdo->query("SELECT id FROM branches WHERE status = 'Active'")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable $e) {
            }
            if ($branchId <= 0 && count($branches) === 1) {
                $branchId = (int) $branches[0];
            }
            if (!empty($branches) && $branchId <= 0) {
                api_err('অনুগ্রহ করে ব্রাঞ্চ নির্বাচন করুন।', 422, 'BRANCH_REQUIRED');
            }

            try {
                $cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
                if (!in_array('is_current', $cols, true)) {
                    $pdo->exec("ALTER TABLE students ADD COLUMN is_current TINYINT(1) NOT NULL DEFAULT 1");
                }
            } catch (Throwable $e) {
            }

            $row = null;
            $ok = false;

            $stmt = $pdo->prepare("SELECT * FROM students WHERE student_id = ? AND status = 'Active' ORDER BY is_current DESC, id DESC LIMIT 1");
            $stmt->execute([$identifier]);
            $cand = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($cand) {
                $candBranchOk = empty($cand['branch_id']) || $branchId <= 0 || (int) $cand['branch_id'] === $branchId;
                if ($candBranchOk && !empty($cand['password']) && password_verify($password, (string) $cand['password'])) {
                    $row = $cand;
                    $ok = true;
                }
            }

            $normPhone = self::normBdPhone($identifier);
            if (!$ok && self::isRealBdPhone($identifier)) {
                $gSql = "SELECT * FROM students
                         WHERE status = 'Active' AND is_current = 1
                           AND (guardian_phone = ? OR RIGHT(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(guardian_phone,''),'-',''),' ',''),'+',''),'.',''), 11) = ?)";
                $gParams = [$identifier, $normPhone];
                if ($branchId > 0) {
                    $gSql .= " AND (branch_id = ? OR branch_id IS NULL)";
                    $gParams[] = $branchId;
                }
                $gSql .= " ORDER BY id ASC";
                $gStmt = $pdo->prepare($gSql);
                $gStmt->execute($gParams);
                foreach ($gStmt->fetchAll(PDO::FETCH_ASSOC) as $gCand) {
                    if (self::normBdPhone((string) ($gCand['guardian_phone'] ?? '')) !== $normPhone) {
                        continue;
                    }
                    if (!empty($gCand['password']) && password_verify($password, (string) $gCand['password'])) {
                        $row = $gCand;
                        $ok = true;
                        break;
                    }
                }
            }

            if (!$ok || !$row) {
                api_err('ভুল Student ID / মোবাইল নম্বর অথবা পাসওয়ার্ড।', 401, 'INVALID_CREDENTIALS');
            }

            $effBranch = $branchId > 0 ? $branchId : (int) ($row['branch_id'] ?? 0);
            $siblings = api_student_guardian_siblings($pdo, $row, $effBranch);
            $tokens = self::issueTokenPair(
                $pdo,
                'student',
                (int) $row['id'],
                $siblings,
                $effBranch,
                api_str_or_null($row['guardian_phone'] ?? null),
                $deviceId,
                $deviceName
            );

            api_ok([
                'access_token' => $tokens['access_token'],
                'refresh_token' => $tokens['refresh_token'],
                'expires_in' => $tokens['expires_in'],
                'portal' => 'student',
                'must_change_password' => false,
                'user' => self::studentSummaryPayload($pdo, $row),
                'children' => self::childrenList($pdo, $siblings),
            ], 'সফলভাবে লগইন হয়েছে');
        }

        // Teacher login
        $stmt = $pdo->prepare("SELECT * FROM employees WHERE employee_id = ? AND type = 'Teachers' AND status = 'Active' LIMIT 1");
        $stmt->execute([$identifier]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['password']) || !password_verify($password, (string) $row['password'])) {
            api_err('ভুল Employee ID অথবা পাসওয়ার্ড।', 401, 'INVALID_CREDENTIALS');
        }

        $tokens = self::issueTokenPair(
            $pdo,
            'teacher',
            (int) $row['id'],
            [],
            (int) ($row['branch_id'] ?? 0),
            null,
            $deviceId,
            $deviceName
        );
        $teacherSummary = self::teacherSummaryPayload($pdo, $row);

        api_ok([
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $tokens['expires_in'],
            'portal' => 'teacher',
            'must_change_password' => $teacherSummary['must_change_password'],
            'user' => $teacherSummary,
            'children' => [],
        ], 'সফলভাবে লগইন হয়েছে');
    }

    public static function refresh(PDO $pdo): never
    {
        $body = api_read_json_body();
        $rawRefresh = trim((string) ($body['refresh_token'] ?? ''));
        if ($rawRefresh === '') {
            api_err('Refresh token দেওয়া হয়নি।', 400, 'MISSING_REFRESH_TOKEN');
        }
        $hash = hash('sha256', $rawRefresh);
        $st = $pdo->prepare('SELECT * FROM api_refresh_tokens WHERE token_hash = ? LIMIT 1');
        $st->execute([$hash]);
        $row = $st->fetch(PDO::FETCH_ASSOC);

        if (!$row || !empty($row['revoked_at']) || strtotime((string) $row['expires_at']) < time()) {
            api_err('রিফ্রেশ টোকেন মেয়াদোত্তীর্ণ বা বাতিল। আবার লগইন করুন।', 401, 'REFRESH_EXPIRED');
        }

        $portal = (string) $row['portal'];
        $uid = (int) $row['user_id'];
        $branchId = (int) ($row['branch_id'] ?? 0);
        $siblings = [];

        if ($portal === 'student') {
            $u = $pdo->prepare("SELECT * FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
            $u->execute([$uid]);
            $stu = $u->fetch(PDO::FETCH_ASSOC);
            if (!$stu) {
                api_err('শিক্ষার্থী সক্রিয় নয়।', 401, 'USER_INACTIVE');
            }
            $siblings = api_student_guardian_siblings($pdo, $stu, $branchId);
        } elseif ($portal === 'teacher') {
            $u = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND type = 'Teachers' AND status = 'Active' LIMIT 1");
            $u->execute([$uid]);
            $tch = $u->fetch(PDO::FETCH_ASSOC);
            if (!$tch) {
                api_err('শিক্ষক সক্রিয় নন।', 401, 'USER_INACTIVE');
            }
        } else {
            api_err('অবৈধ পোর্টাল।', 401, 'INVALID_PORTAL');
        }

        $pdo->prepare('UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
        $tokens = self::issueTokenPair(
            $pdo,
            $portal,
            $uid,
            $siblings,
            $branchId,
            api_str_or_null($row['guardian_phone'] ?? null),
            (string) ($row['device_id'] ?? 'android'),
            (string) ($row['device_name'] ?? 'Android Device')
        );

        api_ok($tokens, 'Token refreshed');
    }

    public static function logout(PDO $pdo): never
    {
        $body = api_read_json_body();
        $rawRefresh = trim((string) ($body['refresh_token'] ?? ''));
        $fcmToken = trim((string) ($body['fcm_token'] ?? ''));

        if ($rawRefresh !== '') {
            $pdo->prepare('UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE token_hash = ?')
                ->execute([hash('sha256', $rawRefresh)]);
        }
        if ($fcmToken !== '') {
            $pdo->prepare('DELETE FROM api_device_tokens WHERE fcm_token = ?')->execute([$fcmToken]);
        }
        api_ok([], 'লগআউট সম্পন্ন হয়েছে');
    }

    public static function changePassword(PDO $pdo): never
    {
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে পাসওয়ার্ড পরিবর্তন বন্ধ রাখা হয়েছে।', 403, 'DEMO_READ_ONLY');
        }
        $auth = api_require_auth($pdo, null, true);
        $body = api_read_json_body();
        $current = (string) ($body['current_password'] ?? '');
        $newPass = (string) ($body['new_password'] ?? '');
        $confirm = (string) ($body['confirm_password'] ?? '');

        $portal = $auth['portal'];
        $user = $auth['user'];

        if ($portal === 'teacher' && strlen($newPass) < 12) {
            api_err('শিক্ষকদের নতুন পাসওয়ার্ড কমপক্ষে ১২ অক্ষরের হতে হবে।', 422, 'PASSWORD_TOO_SHORT');
        }
        if ($portal === 'student' && strlen($newPass) < 6) {
            api_err('নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে।', 422, 'PASSWORD_TOO_SHORT');
        }
        if ($newPass !== $confirm) {
            api_err('নতুন পাসওয়ার্ড ও কনফার্ম পাসওয়ার্ড মেলেনি।', 422, 'PASSWORD_MISMATCH');
        }
        if (!password_verify($current, (string) ($user['password'] ?? ''))) {
            api_err('বর্তমান পাসওয়ার্ড সঠিক নয়।', 400, 'WRONG_CURRENT_PASSWORD');
        }

        $hashed = password_hash($newPass, PASSWORD_DEFAULT);
        if ($portal === 'teacher') {
            $pdo->prepare('UPDATE employees SET password = ?, must_change_password = 0 WHERE id = ?')
                ->execute([$hashed, (int) $user['id']]);
        } else {
            $pdo->prepare('UPDATE students SET password = ? WHERE id = ?')
                ->execute([$hashed, (int) $user['id']]);
        }

        api_ok(['must_change_password' => false], 'পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে');
    }

    public static function registerFcmToken(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $body = api_read_json_body();
        $fcm = trim((string) ($body['fcm_token'] ?? ''));
        $appVer = trim((string) ($body['app_version'] ?? '1.0'));
        if ($fcm === '' || strlen($fcm) > 500) {
            api_err('সঠিক FCM token দিন।', 422, 'INVALID_FCM_TOKEN');
        }
        $pdo->prepare(
            "INSERT INTO api_device_tokens (portal, user_id, fcm_token, platform, app_version)
             VALUES (?, ?, ?, 'android', ?)
             ON DUPLICATE KEY UPDATE app_version = VALUES(app_version), updated_at = CURRENT_TIMESTAMP"
        )->execute([$auth['portal'], (int) $auth['user']['id'], $fcm, mb_substr($appVer, 0, 30)]);

        api_ok([], 'Device token saved');
    }

    public static function bootstrap(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        require_once __DIR__ . '/../../../config/website_templates.php';
        $tenant = $GLOBALS['tenant'] ?? [];

        $inst = ['institute_name' => $tenant['school_name'] ?? 'School ERP', 'logo_path' => ''];
        try {
            $row = $pdo->query("SELECT institute_name, short_name, logo_path FROM institute_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $inst = array_merge($inst, $row);
            }
        } catch (Throwable $e) {
        }

        $wt = ['primary_color' => '#16285B', 'accent_color' => '#1DB5AC'];
        try {
            $rwt = wt_resolve_state($pdo);
            if (!empty($rwt['primary_color'])) {
                $wt['primary_color'] = (string) $rwt['primary_color'];
            }
            if (!empty($rwt['accent_color'])) {
                $wt['accent_color'] = (string) $rwt['accent_color'];
            }
        } catch (Throwable $e) {
        }

        $modules = [];
        foreach (array_keys(sp_modules_catalog()) as $k) {
            $modules[$k] = sp_module_enabled($k);
        }

        $logoPath = trim((string) ($inst['logo_path'] ?? ''));
        $schoolLogoUrl = ($logoPath !== '' && is_file(__DIR__ . '/../../../' . ltrim($logoPath, '/')))
            ? api_abs_url($logoPath)
            : null;

        if ($auth['portal'] === 'student') {
            $pages = [];
            $studentModMap = [
                'academic_calendar' => 'academic',
                'my_syllabus' => 'academic',
                'live_class' => 'elearning',
                'recorded_class' => 'elearning',
                'home_work' => 'elearning',
                'assignment' => 'elearning',
                'lesson_plan' => 'elearning',
                'my_attendance' => 'attendance',
                'class_routine' => 'routine',
                'exam_routine' => 'result',
                'seat_plan' => 'result',
                'admit_card' => 'result',
                'report_card' => 'result',
                'my_dues' => 'finance',
                'transport' => 'transport',
            ];
            foreach ($studentModMap as $pk => $mk) {
                $pages[$pk] = sp_module_enabled($mk);
            }

            api_ok([
                'portal' => 'student',
                'school' => [
                    'school_code' => (string) ($tenant['school_code'] ?? ''),
                    'school_name' => (string) ($inst['institute_name'] ?? 'School ERP'),
                    'school_logo_url' => $schoolLogoUrl,
                    'erp_logo_url' => api_abs_url('assets/erp-mark.svg'),
                    'primary_color' => $wt['primary_color'],
                    'accent_color' => $wt['accent_color'],
                ],
                'enabled_modules' => $modules,
                'enabled_pages' => $pages,
                'must_change_password' => false,
                'user' => self::studentSummaryPayload($pdo, $auth['student']),
                'children' => self::childrenList($pdo, $auth['siblings']),
            ]);
        }

        $teacherPages = [
            'routine_view' => sp_page_enabled('routine_view'),
            'attendance_manual' => sp_module_enabled('attendance'),
            'hr_view_info' => sp_page_enabled('hr_view_info'),
            'hr_update_info' => sp_page_enabled('hr_update_info'),
            'leave_applications' => sp_module_enabled('hr') && sp_page_enabled('leave_applications'),
            'result_exam_routine' => sp_page_enabled('result_exam_routine'),
            'result_marks_entry_subject' => sp_page_enabled('result_marks_entry_subject'),
            'result_formative_entry' => sp_page_enabled('result_formative_entry'),
            'homework' => sp_page_enabled('homework'),
            'lesson_plan' => sp_page_enabled('lesson_plan'),
            'teacher_questions' => sp_page_enabled('teacher_questions'),
            'live_class' => sp_page_enabled('live_class'),
            'recorded_class' => sp_page_enabled('recorded_class'),
        ];

        $teacherSummary = self::teacherSummaryPayload($pdo, $auth['teacher']);

        api_ok([
            'portal' => 'teacher',
            'school' => [
                'school_code' => (string) ($tenant['school_code'] ?? ''),
                'school_name' => (string) ($inst['institute_name'] ?? 'School ERP'),
                'school_logo_url' => $schoolLogoUrl,
                'erp_logo_url' => api_abs_url('assets/erp-mark.svg'),
                'primary_color' => $wt['primary_color'],
                'accent_color' => $wt['accent_color'],
            ],
            'enabled_modules' => $modules,
            'enabled_pages' => $teacherPages,
            'must_change_password' => $teacherSummary['must_change_password'],
            'user' => $teacherSummary,
            'children' => [],
        ]);
    }
}
