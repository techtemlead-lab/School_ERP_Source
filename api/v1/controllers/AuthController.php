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
            'photo_url' => !empty($s['photo_path']) ? api_photo_url((string) $s['photo_path']) : null,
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
            'photo_url' => !empty($t['photo_path']) ? api_photo_url((string) $t['photo_path']) : null,
            'must_change_password' => !erp_is_demo() && !empty($t['must_change_password']),
        ];
    }

    public static function adminSummaryPayload(array $row, bool $isSuperAdmin, ?int $branchId = null): array
    {
        if ($isSuperAdmin) {
            return [
                'id' => 0,
                'username' => (string) ($row['username'] ?? 'admin'),
                'full_name' => 'Super Admin',
                'role_title' => 'Super Admin',
                'user_type' => 'Super Admin',
                'is_super_admin' => true,
                'branch_id' => $branchId ?: null,
            ];
        }
        $uname = (string) ($row['username'] ?? '');
        $fullName = trim((string) ($row['full_name'] ?? '')) !== '' ? trim((string) $row['full_name']) : $uname;
        $roleTitle = trim((string) ($row['role_title'] ?? '')) !== '' ? trim((string) $row['role_title']) : (string) ($row['user_type'] ?? 'Admin');
        return [
            'id' => (int) ($row['id'] ?? 0),
            'username' => $uname,
            'full_name' => $fullName,
            'role_title' => $roleTitle,
            'user_type' => (string) ($row['user_type'] ?? 'Admin'),
            'is_super_admin' => false,
            'branch_id' => $branchId ?: (!empty($row['branch_id']) ? (int) $row['branch_id'] : null),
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
        string $deviceName,
        array $extraClaims = [],
        ?string $metaUsername = null
    ): array {
        $accessToken = api_jwt_issue(array_merge([
            'portal' => $portal,
            'uid' => $uid,
            'siblings' => $siblings,
            'branch_id' => $branchId,
        ], $extraClaims), 1800);

        $rawRefresh = bin2hex(random_bytes(32));
        $hash = hash('sha256', $rawRefresh);
        $expiresAt = date('Y-m-d H:i:s', time() + 86400 * 30);

        $pdo->prepare(
            "INSERT INTO api_refresh_tokens (portal, user_id, meta_username, guardian_phone, branch_id, token_hash, device_id, device_name, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $portal,
            $uid,
            $metaUsername,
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
        if (!in_array($portal, ['student', 'teacher', 'admin'], true)) {
            api_err('শুধু শিক্ষার্থী/অভিভাবক, শিক্ষক অথবা অ্যাডমিন পোর্টাল সাপোর্টেড।', 400, 'INVALID_PORTAL');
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
                'must_change_password' => !erp_is_demo() && !empty($row['must_change_password']),
                'user' => self::studentSummaryPayload($pdo, $row),
                'children' => self::childrenList($pdo, $siblings),
            ], 'সফলভাবে লগইন হয়েছে');
        }

        if ($portal === 'admin') {
            $branches = [];
            try {
                $branches = $pdo->query("SELECT id FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable $e) {
            }
            if ($branchId <= 0 && count($branches) === 1) {
                $branchId = (int) $branches[0];
            }

            $saStmt = $pdo->prepare('SELECT * FROM admin WHERE username = ? LIMIT 1');
            $saStmt->execute([$identifier]);
            $saRow = $saStmt->fetch(PDO::FETCH_ASSOC);
            if ($saRow && !empty($saRow['password']) && password_verify($password, (string) $saRow['password'])) {
                $tokens = self::issueTokenPair(
                    $pdo,
                    'admin',
                    0,
                    [],
                    $branchId,
                    null,
                    $deviceId,
                    $deviceName,
                    [
                        'is_super_admin' => true,
                        'admin_username' => (string) $saRow['username'],
                    ],
                    (string) $saRow['username']
                );
                $adminSummary = self::adminSummaryPayload($saRow, true, $branchId > 0 ? $branchId : null);
                api_ok([
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'expires_in' => $tokens['expires_in'],
                    'portal' => 'admin',
                    'must_change_password' => false,
                    'user' => null,
                    'admin' => $adminSummary,
                    'children' => [],
                ], 'সফলভাবে অ্যাডমিন লগইন হয়েছে');
            }

            $suStmt = $pdo->prepare('SELECT * FROM system_users WHERE username = ? LIMIT 1');
            $suStmt->execute([$identifier]);
            $suRow = $suStmt->fetch(PDO::FETCH_ASSOC);
            if ($suRow && !empty($suRow['password']) && password_verify($password, (string) $suRow['password'])) {
                $isExpired = !empty($suRow['expires_at']) && strtotime((string) $suRow['expires_at']) < time();
                if ($isExpired) {
                    api_err('এই ইউজার অ্যাকাউন্টের মেয়াদ শেষ হয়ে গেছে।', 403, 'ACCOUNT_EXPIRED');
                }
                if (($suRow['status'] ?? '') !== 'Active') {
                    api_err('এই ইউজার অ্যাকাউন্টটি নিষ্ক্রিয় (Inactive)।', 403, 'USER_INACTIVE');
                }
                $effBranch = !empty($suRow['branch_id']) ? (int) $suRow['branch_id'] : $branchId;
                if ($branchId > 0 && !empty($suRow['branch_id']) && (int) $suRow['branch_id'] !== $branchId) {
                    api_err('ভুল ব্রাঞ্চ নির্বাচন করা হয়েছে।', 403, 'WRONG_BRANCH');
                }
                try {
                    $pdo->prepare('UPDATE system_users SET last_login = NOW() WHERE id = ?')->execute([(int) $suRow['id']]);
                } catch (Throwable $e) {
                }
                $tokens = self::issueTokenPair(
                    $pdo,
                    'admin',
                    (int) $suRow['id'],
                    [],
                    $effBranch,
                    null,
                    $deviceId,
                    $deviceName,
                    [
                        'is_super_admin' => false,
                        'admin_username' => (string) $suRow['username'],
                    ],
                    (string) $suRow['username']
                );
                $adminSummary = self::adminSummaryPayload($suRow, false, $effBranch > 0 ? $effBranch : null);
                api_ok([
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'expires_in' => $tokens['expires_in'],
                    'portal' => 'admin',
                    'must_change_password' => false,
                    'user' => null,
                    'admin' => $adminSummary,
                    'children' => [],
                ], 'সফলভাবে অ্যাডমিন লগইন হয়েছে');
            }

            api_err('ভুল Username অথবা পাসওয়ার্ড।', 401, 'INVALID_CREDENTIALS');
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

        $extraClaims = [];
        $metaUsername = !empty($row['meta_username']) ? (string) $row['meta_username'] : null;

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
        } elseif ($portal === 'admin') {
            if ($uid === 0) {
                if ($metaUsername === null || $metaUsername === '') {
                    api_err('সুপার অ্যাডমিন তথ্য পাওয়া যায়নি।', 401, 'USER_INACTIVE');
                }
                $u = $pdo->prepare('SELECT id, username FROM admin WHERE username = ? LIMIT 1');
                $u->execute([$metaUsername]);
                $adm = $u->fetch(PDO::FETCH_ASSOC);
                if (!$adm) {
                    api_err('সুপার অ্যাডমিন সক্রিয় নন।', 401, 'USER_INACTIVE');
                }
                $extraClaims = ['is_super_admin' => true, 'admin_username' => (string) $adm['username']];
            } else {
                $u = $pdo->prepare("SELECT * FROM system_users WHERE id = ? AND status = 'Active' LIMIT 1");
                $u->execute([$uid]);
                $su = $u->fetch(PDO::FETCH_ASSOC);
                $isExpired = $su && !empty($su['expires_at']) && strtotime((string) $su['expires_at']) < time();
                if (!$su || $isExpired) {
                    api_err('অ্যাডমিন সক্রিয় নন।', 401, 'USER_INACTIVE');
                }
                $metaUsername = (string) $su['username'];
                $extraClaims = ['is_super_admin' => false, 'admin_username' => $metaUsername];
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
            (string) ($row['device_name'] ?? 'Android Device'),
            $extraClaims,
            $metaUsername
        );

        api_ok($tokens, 'Token refreshed');
    }

    public static function sessionBridge(PDO $pdo): never
    {
        $body = api_read_json_body();
        $hint = strtolower(trim((string) ($body['portal'] ?? '')));

        $tryOrder = ['admin', 'teacher', 'student'];
        if (in_array($hint, ['admin', 'teacher', 'student'], true)) {
            $tryOrder = array_values(array_unique(array_merge([$hint], $tryOrder)));
        }

        foreach ($tryOrder as $cand) {
            if ($cand === 'admin' && !empty($_SESSION['admin_logged'])) {
                $isSuper = !empty($_SESSION['is_super_admin']);
                if ($isSuper) {
                    $uname = trim((string) ($_SESSION['admin_user'] ?? 'admin'));
                    $st = $pdo->prepare('SELECT id, username FROM admin WHERE username = ? LIMIT 1');
                    $st->execute([$uname]);
                    $adm = $st->fetch(PDO::FETCH_ASSOC);
                    if ($adm) {
                        $branchId = (int) ($_SESSION['active_branch_id'] ?? 0);
                        $token = api_jwt_issue([
                            'portal' => 'admin',
                            'uid' => 0,
                            'siblings' => [],
                            'branch_id' => $branchId,
                            'is_super_admin' => true,
                            'admin_username' => (string) $adm['username'],
                        ], 3600);
                        api_ok([
                            'access_token' => $token,
                            'portal' => 'admin',
                            'profile' => self::adminSummaryPayload($adm, true, $branchId > 0 ? $branchId : null),
                        ], 'Session bridged');
                    }
                } else {
                    $suId = (int) ($_SESSION['system_user_id'] ?? 0);
                    if ($suId > 0) {
                        $st = $pdo->prepare("SELECT * FROM system_users WHERE id = ? AND status = 'Active' LIMIT 1");
                        $st->execute([$suId]);
                        $su = $st->fetch(PDO::FETCH_ASSOC);
                        $isExpired = $su && !empty($su['expires_at']) && strtotime((string) $su['expires_at']) < time();
                        if ($su && !$isExpired) {
                            $branchId = (int) ($_SESSION['branch_id'] ?? ($su['branch_id'] ?? 0));
                            $token = api_jwt_issue([
                                'portal' => 'admin',
                                'uid' => (int) $su['id'],
                                'siblings' => [],
                                'branch_id' => $branchId,
                                'is_super_admin' => false,
                                'admin_username' => (string) $su['username'],
                            ], 3600);
                            api_ok([
                                'access_token' => $token,
                                'portal' => 'admin',
                                'profile' => self::adminSummaryPayload($su, false, $branchId > 0 ? $branchId : null),
                            ], 'Session bridged');
                        }
                    }
                }
            }

            if ($cand === 'teacher' && !empty($_SESSION['teacher_logged']) && !empty($_SESSION['teacher_id'])) {
                $tid = (int) $_SESSION['teacher_id'];
                $st = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND type = 'Teachers' AND status = 'Active' LIMIT 1");
                $st->execute([$tid]);
                $t = $st->fetch(PDO::FETCH_ASSOC);
                if ($t) {
                    $token = api_jwt_issue([
                        'portal' => 'teacher',
                        'uid' => (int) $t['id'],
                        'siblings' => [],
                        'branch_id' => (int) ($t['branch_id'] ?? 0),
                    ], 3600);
                    api_ok([
                        'access_token' => $token,
                        'portal' => 'teacher',
                        'profile' => self::teacherSummaryPayload($pdo, $t),
                    ], 'Session bridged');
                }
            }

            if ($cand === 'student' && !empty($_SESSION['student_logged']) && !empty($_SESSION['student_pk'])) {
                $sid = (int) $_SESSION['student_pk'];
                $st = $pdo->prepare("SELECT * FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
                $st->execute([$sid]);
                $s = $st->fetch(PDO::FETCH_ASSOC);
                if ($s) {
                    $branchId = (int) ($s['branch_id'] ?? 0);
                    $siblings = api_student_guardian_siblings($pdo, $s, $branchId);
                    $token = api_jwt_issue([
                        'portal' => 'student',
                        'uid' => (int) $s['id'],
                        'siblings' => $siblings,
                        'branch_id' => $branchId,
                    ], 3600);
                    api_ok([
                        'access_token' => $token,
                        'portal' => 'student',
                        'profile' => self::studentSummaryPayload($pdo, $s),
                    ], 'Session bridged');
                }
            }
        }

        api_err('কোনো সক্রিয় ওয়েব সেশন পাওয়া যায়নি।', 401, 'NO_ACTIVE_WEB_SESSION');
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

        if (strlen($newPass) < 12) {
            api_err('নতুন পাসওয়ার্ড কমপক্ষে ১২ অক্ষরের হতে হবে।', 422, 'PASSWORD_TOO_SHORT');
        }
        if ($newPass !== $confirm) {
            api_err('নতুন পাসওয়ার্ড ও কনফার্ম পাসওয়ার্ড মেলেনি।', 422, 'PASSWORD_MISMATCH');
        }

        if ($portal === 'admin') {
            $isSuper = !empty($auth['admin']['is_super_admin']);
            if ($isSuper) {
                $st = $pdo->prepare('SELECT id, password FROM admin WHERE username = ? LIMIT 1');
                $st->execute([(string) ($auth['admin']['username'] ?? '')]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row || !password_verify($current, (string) ($row['password'] ?? ''))) {
                    api_err('বর্তমান পাসওয়ার্ড সঠিক নয়।', 400, 'WRONG_CURRENT_PASSWORD');
                }
                $pdo->prepare('UPDATE admin SET password = ? WHERE id = ?')
                    ->execute([password_hash($newPass, PASSWORD_DEFAULT), (int) $row['id']]);
            } else {
                $st = $pdo->prepare('SELECT id, password FROM system_users WHERE id = ? LIMIT 1');
                $st->execute([(int) ($auth['admin']['id'] ?? 0)]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!$row || !password_verify($current, (string) ($row['password'] ?? ''))) {
                    api_err('বর্তমান পাসওয়ার্ড সঠিক নয়।', 400, 'WRONG_CURRENT_PASSWORD');
                }
                $pdo->prepare('UPDATE system_users SET password = ? WHERE id = ?')
                    ->execute([password_hash($newPass, PASSWORD_DEFAULT), (int) $row['id']]);
            }
            api_ok(['must_change_password' => false], 'পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে');
        }

        if (!password_verify($current, (string) ($user['password'] ?? ''))) {
            api_err('বর্তমান পাসওয়ার্ড সঠিক নয়।', 400, 'WRONG_CURRENT_PASSWORD');
        }

        $hashed = password_hash($newPass, PASSWORD_DEFAULT);
        if ($portal === 'teacher') {
            try {
                $pdo->prepare('UPDATE employees SET password = ?, must_change_password = 0 WHERE id = ?')
                    ->execute([$hashed, (int) $user['id']]);
            } catch (Throwable $e) {
                $pdo->prepare('UPDATE employees SET password = ? WHERE id = ?')
                    ->execute([$hashed, (int) $user['id']]);
            }
        } else {
            try {
                $pdo->prepare('UPDATE students SET password = ?, must_change_password = 0 WHERE id = ?')
                    ->execute([$hashed, (int) $user['id']]);
            } catch (Throwable $e) {
                $pdo->prepare('UPDATE students SET password = ? WHERE id = ?')
                    ->execute([$hashed, (int) $user['id']]);
            }
        }

        api_ok(['must_change_password' => false], 'পাসওয়ার্ড সফলভাবে পরিবর্তন হয়েছে');
    }

    public static function registerFcmToken(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $body = api_read_json_body();
        $fcm = trim((string) ($body['fcm_token'] ?? ''));
        $appVer = trim((string) ($body['app_version'] ?? '2.1.0'));
        $platform = strtolower(trim((string) ($body['platform'] ?? 'android')));
        if (!in_array($platform, ['android', 'ios', 'desktop'], true)) {
            $platform = 'android';
        }
        if ($fcm === '' || strlen($fcm) > 500) {
            api_err('সঠিক FCM token দিন।', 422, 'INVALID_FCM_TOKEN');
        }
        $uidClaim = $auth['portal'] === 'admin'
            ? (int) ($auth['admin']['id'] ?? 0)
            : (int) ($auth['user']['id'] ?? 0);
        $pdo->prepare(
            "INSERT INTO api_device_tokens (portal, user_id, fcm_token, platform, app_version)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE platform = VALUES(platform), app_version = VALUES(app_version), updated_at = CURRENT_TIMESTAMP"
        )->execute([$auth['portal'], $uidClaim, $fcm, $platform, mb_substr($appVer, 0, 30)]);

        api_ok([], 'Device token saved');
    }

    public static function notificationFeed(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $portal = (string) $auth['portal'];
        $branchId = 0;
        if ($portal === 'admin') {
            $branchId = (int) ($auth['admin']['branch_id'] ?? 0);
        } elseif ($portal === 'teacher') {
            $branchId = (int) ($auth['teacher']['branch_id'] ?? 0);
        } else {
            $branchId = (int) ($auth['student']['branch_id'] ?? 0);
        }

        $items = [];

        // 1) Recent active notices
        try {
            $nw = ['is_active = 1'];
            $np = [];
            if ($branchId > 0) {
                $nw[] = '(branch_id IS NULL OR branch_id = ?)';
                $np[] = $branchId;
            }
            $nSt = $pdo->prepare('SELECT id, title, notice_date, body FROM notices WHERE ' . implode(' AND ', $nw) . ' ORDER BY notice_date DESC, id DESC LIMIT 6');
            $nSt->execute($np);
            foreach ($nSt->fetchAll(PDO::FETCH_ASSOC) as $nr) {
                $items[] = [
                    'id' => 'notice-' . (int) $nr['id'],
                    'kind' => 'notice',
                    'title' => (string) $nr['title'],
                    'body' => mb_substr(trim(strip_tags((string) ($nr['body'] ?? ''))), 0, 120),
                    'route' => $portal === 'admin' ? 'a_notices' : ($portal === 'teacher' ? 't_dashboard' : 'notices'),
                    'created_at' => (string) ($nr['notice_date'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        // 2) Recent unread communication messages visible to this portal
        try {
            if ($portal === 'admin') {
                $aid = (int) ($auth['admin']['id'] ?? 0);
                $isSuper = !empty($auth['admin']['is_super_admin']) || $aid === 0;
                $scopeSql = $isSuper
                    ? ''
                    : " AND (t.channel_type IN ('student_support', 'broadcast')
                             OR (t.channel_type = 'staff_internal' AND (t.admin_user_id IS NULL OR t.admin_user_id = ?))
                             OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'admin' AND gm.member_id = ?)))";
                $mSt = $pdo->prepare(
                    "SELECT m.id, m.thread_id, m.sender_name, m.sender_role_title, m.body, m.message_type, m.created_at, t.subject
                     FROM comm_messages m
                     JOIN comm_threads t ON t.id = m.thread_id
                     LEFT JOIN comm_thread_reads ctr ON ctr.thread_id = t.id AND ctr.actor_portal = 'admin' AND ctr.actor_id = ?
                     WHERE m.sender_portal <> 'admin'
                       AND m.id > COALESCE(ctr.last_read_message_id, 0)
                       AND (m.expires_at IS NULL OR m.expires_at > NOW() OR m.is_pinned = 1)
                       {$scopeSql}
                     ORDER BY m.id DESC LIMIT 6"
                );
                $mSt->execute($isSuper ? [$aid] : [$aid, $aid, $aid]);
                $mRows = $mSt->fetchAll(PDO::FETCH_ASSOC);
            } elseif ($portal === 'teacher') {
                $tid = (int) ($auth['teacher']['id'] ?? 0);
                $mSt = $pdo->prepare(
                    "SELECT m.id, m.thread_id, m.sender_name, m.sender_role_title, m.body, m.message_type, m.created_at, t.subject
                     FROM comm_messages m
                     JOIN comm_threads t ON t.id = m.thread_id
                     LEFT JOIN comm_thread_reads ctr ON ctr.thread_id = t.id AND ctr.actor_portal = 'teacher' AND ctr.actor_id = ?
                     WHERE m.sender_portal <> 'teacher'
                       AND m.id > COALESCE(ctr.last_read_message_id, 0)
                       AND (m.expires_at IS NULL OR m.expires_at > NOW() OR m.is_pinned = 1)
                       AND ((t.channel_type = 'staff_internal' AND (t.teacher_id = ? OR t.teacher_id IS NULL))
                            OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'teacher' AND gm.member_id = ?))
                            OR (t.channel_type = 'broadcast' AND COALESCE(NULLIF(t.broadcast_audience, ''), 'all') IN ('all', 'teachers'))
                            OR EXISTS (SELECT 1 FROM comm_dedicated_teachers dt WHERE (dt.thread_id = t.id OR dt.thread_id IS NULL) AND dt.employee_id = ?)
                            OR EXISTS (SELECT 1 FROM comm_class_teachers ct WHERE ct.class_id = t.class_id AND ct.employee_id = ?))
                     ORDER BY m.id DESC LIMIT 6"
                );
                $mSt->execute([$tid, $tid, $tid, $tid, $tid]);
                $mRows = $mSt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $sid = (int) ($auth['student']['id'] ?? 0);
                $siblings = array_values(array_filter(array_map('intval', (array) ($auth['siblings'] ?? [$sid])), static fn (int $v): bool => $v > 0));
                if (!$siblings) {
                    $siblings = [$sid];
                }
                $ph = implode(',', array_fill(0, count($siblings), '?'));
                $mSt = $pdo->prepare(
                    "SELECT m.id, m.thread_id, m.sender_name, m.sender_role_title, m.body, m.message_type, m.created_at, t.subject
                     FROM comm_messages m
                     JOIN comm_threads t ON t.id = m.thread_id
                     LEFT JOIN comm_thread_reads ctr ON ctr.thread_id = t.id AND ctr.actor_portal = 'student' AND ctr.actor_id = ?
                     WHERE m.sender_portal <> 'student'
                       AND m.id > COALESCE(ctr.last_read_message_id, 0)
                       AND (m.expires_at IS NULL OR m.expires_at > NOW() OR m.is_pinned = 1)
                       AND ((t.channel_type = 'student_support' AND t.student_id IN ($ph))
                            OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'student' AND gm.member_id IN ($ph)))
                            OR t.channel_type = 'broadcast')
                     ORDER BY m.id DESC LIMIT 6"
                );
                $mSt->execute(array_merge([$sid], $siblings, $siblings));
                $mRows = $mSt->fetchAll(PDO::FETCH_ASSOC);
            }
            foreach ($mRows as $mr) {
                $prefix = $mr['message_type'] === 'google_meet'
                    ? 'Google Meet: '
                    : ($mr['message_type'] === 'call_invite' ? 'কল ইনভাইট: ' : '');
                $items[] = [
                    'id' => 'comm-' . (int) $mr['id'],
                    'kind' => $mr['message_type'] === 'text' ? 'message' : 'call',
                    'title' => (string) $mr['sender_name'] . ($mr['subject'] ? ' — ' . $mr['subject'] : ''),
                    'body' => $prefix . mb_substr((string) ($mr['body'] ?? ''), 0, 110),
                    'route' => 'comm',
                    'created_at' => (string) ($mr['created_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        // 3) Admin pending leaves summary notification
        if ($portal === 'admin') {
            try {
                $cnt = (int) $pdo->query("SELECT COUNT(*) FROM leave_registers WHERE approval_status = 'Pending'")->fetchColumn();
                if ($cnt > 0) {
                    $items[] = [
                        'id' => 'leaves-pending-' . $cnt,
                        'kind' => 'leave',
                        'title' => "{$cnt}টি ছুটির আবেদন অনুমোদনের অপেক্ষায়",
                        'body' => 'শিক্ষক ছুটির আবেদনগুলো পর্যালোচনা করুন।',
                        'route' => 'a_leaves',
                        'created_at' => date('Y-m-d H:i:s'),
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        usort($items, static fn(array $a, array $b): int => strcmp((string) $b['created_at'], (string) $a['created_at']));
        api_ok(['items' => array_slice($items, 0, 15)]);
    }

    public static function bootstrap(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        require_once __DIR__ . '/../../../config/website_templates.php';
        $tenant = $GLOBALS['tenant'] ?? [];

        $inst = ['institute_name' => $tenant['school_name'] ?? 'School ERP', 'logo_path' => ''];
        try {
            $row = $pdo->query("SELECT * FROM institute_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $inst = array_merge($inst, $row);
            }
        } catch (Throwable $e) {
        }

        $wt = ['primary_color' => '#16285B', 'accent_color' => '#1DB5AC', 'active_theme' => 'E-Learning', 'active_palette' => 'default'];
        $themePalettes = [];
        try {
            $rwt = wt_resolve_state($pdo);
            if (!empty($rwt['primary_color'])) {
                $wt['primary_color'] = (string) $rwt['primary_color'];
            }
            if (!empty($rwt['accent_color'])) {
                $wt['accent_color'] = (string) $rwt['accent_color'];
            }
            if (!empty($rwt['active_theme'])) {
                $wt['active_theme'] = (string) $rwt['active_theme'];
            }
            if (!empty($rwt['active_palette'])) {
                $wt['active_palette'] = (string) $rwt['active_palette'];
            }
            if (function_exists('wt_palettes')) {
                foreach (wt_palettes() as $pk => $pv) {
                    $themePalettes[] = [
                        'key' => (string) $pk,
                        'name' => (string) ($pv['name'] ?? $pk),
                        'primary_color' => (string) ($pv['primary'] ?? $pv['primary_color'] ?? '#16285B'),
                        'accent_color' => (string) ($pv['accent'] ?? $pv['accent_color'] ?? '#1DB5AC'),
                    ];
                }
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

        require_once __DIR__ . '/../../../config/app_release.php';
        $appRelease = erp_app_release_info();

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
                'my_hostel' => 'hostel',
                'scholarship_apply' => 'scholarship',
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
                    'active_theme' => $wt['active_theme'],
                    'active_palette' => $wt['active_palette'],
                    'theme_palettes' => $themePalettes,
                ],
                'enabled_modules' => $modules,
                'enabled_pages' => $pages,
                'must_change_password' => !erp_is_demo() && !empty($auth['student']['must_change_password']),
                'user' => self::studentSummaryPayload($pdo, $auth['student']),
                'children' => self::childrenList($pdo, $auth['siblings']),
                'app_release' => $appRelease,
            ]);
        }

        if ($auth['portal'] === 'admin') {
            api_ok([
                'portal' => 'admin',
                'school' => [
                    'school_code' => (string) ($tenant['school_code'] ?? ''),
                    'school_name' => (string) ($inst['institute_name'] ?? 'School ERP'),
                    'school_logo_url' => $schoolLogoUrl,
                    'erp_logo_url' => api_abs_url('assets/erp-mark.svg'),
                    'primary_color' => $wt['primary_color'],
                    'accent_color' => $wt['accent_color'],
                    'active_theme' => $wt['active_theme'],
                    'active_palette' => $wt['active_palette'],
                    'theme_palettes' => $themePalettes,
                ],
                'enabled_modules' => $modules,
                'enabled_pages' => api_admin_enabled_pages($pdo, $auth),
                'page_actions' => api_admin_page_actions_map($pdo, $auth),
                'must_change_password' => false,
                'user' => null,
                'admin' => $auth['admin'],
                'children' => [],
                'app_release' => $appRelease,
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
            'result_formative_report' => sp_page_enabled('result_formative_report'),
            'teacher_exam_duty_plan' => sp_page_enabled('teacher_exam_duty_plan'),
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
                'active_theme' => $wt['active_theme'],
                'active_palette' => $wt['active_palette'],
                'theme_palettes' => $themePalettes,
            ],
            'enabled_modules' => $modules,
            'enabled_pages' => $teacherPages,
            'must_change_password' => $teacherSummary['must_change_password'],
            'user' => $teacherSummary,
            'children' => [],
            'app_release' => $appRelease,
        ]);
    }
}
