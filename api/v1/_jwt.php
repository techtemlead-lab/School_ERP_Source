<?php
declare(strict_types=1);

function api_b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function api_b64url_decode(string $data): string|false
{
    $pad = strlen($data) % 4;
    if ($pad > 0) {
        $data .= str_repeat('=', 4 - $pad);
    }
    return base64_decode(strtr($data, '-_', '+/'), true);
}

function api_tenant_jwt_secret(): string
{
    $tenant = $GLOBALS['tenant'] ?? [];
    $rootSecret = erp_env_nonempty(
        'API_JWT_SECRET',
        erp_env_nonempty(
            'AUTH_RATE_SECRET',
            erp_env_nonempty(
                'LEAD_REQUEST_SALT',
                erp_env_nonempty(
                    'DEMO_TOKEN_SECRET',
                    erp_env_nonempty('TENANT_DB_PASS', erp_env_nonempty('MASTER_DB_PASS', __DIR__))
                )
            )
        )
    );
    return hash_hmac(
        'sha256',
        'erp-api-v1|' . ($tenant['school_code'] ?? '') . '|' . ($tenant['db_name'] ?? ''),
        $rootSecret,
        true
    );
}

function api_jwt_issue(array $claims, int $ttlSeconds = 1800): string
{
    $now = time();
    $payload = array_merge($claims, [
        'iss' => erp_host(),
        'sc' => (string) ($GLOBALS['tenant']['school_code'] ?? ''),
        'iat' => $now,
        'exp' => $now + $ttlSeconds,
    ]);
    $h = api_b64url_encode((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $p = api_b64url_encode((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $sig = api_b64url_encode(hash_hmac('sha256', $h . '.' . $p, api_tenant_jwt_secret(), true));
    return $h . '.' . $p . '.' . $sig;
}

function api_jwt_verify(string $token): ?array
{
    $parts = explode('.', trim($token));
    if (count($parts) !== 3) {
        return null;
    }
    [$h, $p, $s] = $parts;
    $expected = api_b64url_encode(hash_hmac('sha256', $h . '.' . $p, api_tenant_jwt_secret(), true));
    if (!hash_equals($expected, $s)) {
        return null;
    }
    $hdr = json_decode((string) api_b64url_decode($h), true);
    $payload = json_decode((string) api_b64url_decode($p), true);
    if (!is_array($hdr) || ($hdr['alg'] ?? '') !== 'HS256' || !is_array($payload)) {
        return null;
    }
    if ((int) ($payload['exp'] ?? 0) < time()) {
        return null;
    }
    $currentSc = (string) ($GLOBALS['tenant']['school_code'] ?? '');
    if ($currentSc === '' || !hash_equals($currentSc, (string) ($payload['sc'] ?? ''))) {
        return null;
    }
    return $payload;
}

function api_bearer_token(): string
{
    $headers = [];
    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $key) {
        if (!empty($_SERVER[$key])) {
            $headers[] = (string) $_SERVER[$key];
        }
    }
    if (function_exists('apache_request_headers')) {
        $reqHdrs = apache_request_headers();
        if (is_array($reqHdrs)) {
            foreach ($reqHdrs as $k => $v) {
                if (strcasecmp((string) $k, 'Authorization') === 0) {
                    $headers[] = (string) $v;
                }
            }
        }
    }
    foreach ($headers as $h) {
        if (preg_match('/^\s*Bearer\s+(.+)$/i', $h, $m)) {
            return trim($m[1]);
        }
    }
    if (!empty($_SERVER['HTTP_X_ERP_TOKEN'])) {
        return trim((string) $_SERVER['HTTP_X_ERP_TOKEN']);
    }
    return '';
}

function api_student_guardian_siblings(PDO $pdo, array $studentRow, int $branchId = 0): array
{
    // Phone normalizer compatible with student/login.php
    $normPhone = static function (string $raw): string {
        $d = (string) preg_replace('/\D+/', '', $raw);
        if (strlen($d) === 13 && str_starts_with($d, '880')) {
            $d = substr($d, 2);
        } elseif (strlen($d) === 10 && str_starts_with($d, '1')) {
            $d = '0' . $d;
        }
        return $d;
    };
    $isRealBd = static function (string $raw) use ($normPhone): bool {
        if (strcasecmp(trim($raw), '01XXXXXXXXX') === 0) {
            return false;
        }
        return (bool) preg_match('/^01[3-9]\d{8}$/', $normPhone($raw));
    };

    $gRaw = (string) ($studentRow['guardian_phone'] ?? '');
    if (!$isRealBd($gRaw)) {
        return [(int) $studentRow['id']];
    }
    $gNorm = $normPhone($gRaw);
    $effBranch = $branchId > 0 ? $branchId : (int) ($studentRow['branch_id'] ?? 0);

    $sql = "SELECT s.id, s.guardian_phone, s.password
            FROM students s
            WHERE s.status = 'Active' AND COALESCE(s.is_current, 1) = 1";
    $params = [];
    if ($effBranch > 0) {
        $sql .= ' AND (s.branch_id = ? OR s.branch_id IS NULL)';
        $params[] = $effBranch;
    }
    $sql .= ' ORDER BY s.id ASC';
    $st = $pdo->prepare($sql);
    $st->execute($params);

    $ids = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $cand) {
        if ($normPhone((string) ($cand['guardian_phone'] ?? '')) !== $gNorm) {
            continue;
        }
        $ids[] = (int) $cand['id'];
    }
    if (!in_array((int) $studentRow['id'], $ids, true)) {
        array_unshift($ids, (int) $studentRow['id']);
    }
    if (count($ids) > 10) {
        return [(int) $studentRow['id']];
    }
    return $ids;
}

function api_require_auth(PDO $pdo, ?string $expectedPortal = null, bool $allowMustChangePassword = false): array
{
    $raw = api_bearer_token();
    if ($raw === '') {
        api_err('অনুগ্রহ করে আবার লগইন করুন।', 401, 'UNAUTHENTICATED');
    }
    $claims = api_jwt_verify($raw);
    if (!$claims) {
        api_err('সেশনের মেয়াদ শেষ হয়ে গেছে।', 401, 'TOKEN_EXPIRED');
    }
    $portal = (string) ($claims['portal'] ?? '');
    if (!in_array($portal, ['student', 'teacher', 'admin'], true)) {
        api_err('অবৈধ টোকেন।', 401, 'INVALID_PORTAL');
    }
    if ($expectedPortal !== null && $portal !== $expectedPortal) {
        api_err('এই অ্যাক্সেসের অনুমতি নেই।', 403, 'WRONG_PORTAL');
    }

    $uid = (int) ($claims['uid'] ?? 0);
    if ($portal === 'admin') {
        $isSuper = !empty($claims['is_super_admin']);
        if ($isSuper) {
            $uname = trim((string) ($claims['admin_username'] ?? ''));
            if ($uname === '') {
                api_err('অবৈধ অ্যাডমিন টোকেন।', 401, 'INVALID_USER');
            }
            $st = $pdo->prepare("SELECT id, username FROM admin WHERE username = ? LIMIT 1");
            $st->execute([$uname]);
            $adm = $st->fetch(PDO::FETCH_ASSOC);
            if (!$adm) {
                api_err('সুপার অ্যাডমিন অ্যাকাউন্ট পাওয়া যায়নি।', 401, 'USER_INACTIVE');
            }
            $user = [
                'id' => 0,
                'username' => (string) $adm['username'],
                'full_name' => 'Super Admin',
                'role_title' => 'Super Admin',
                'user_type' => 'Super Admin',
                'is_super_admin' => true,
                'branch_id' => !empty($claims['branch_id']) ? (int) $claims['branch_id'] : null,
            ];
            return [
                'portal' => 'admin',
                'claims' => $claims,
                'user' => $user,
                'admin' => $user,
                'siblings' => [],
            ];
        }

        if ($uid <= 0) {
            api_err('অবৈধ ইউজার টোকেন।', 401, 'INVALID_USER');
        }
        $st = $pdo->prepare("SELECT * FROM system_users WHERE id = ? LIMIT 1");
        $st->execute([$uid]);
        $su = $st->fetch(PDO::FETCH_ASSOC);
        $isExpired = $su && !empty($su['expires_at']) && strtotime((string) $su['expires_at']) < time();
        if (!$su || ($su['status'] ?? '') !== 'Active' || $isExpired) {
            api_err('অ্যাডমিন অ্যাকাউন্ট সক্রিয় পাওয়া যায়নি।', 401, 'USER_INACTIVE');
        }
        $fullName = trim((string) ($su['full_name'] ?? '')) !== '' ? trim((string) $su['full_name']) : (string) $su['username'];
        $roleTitle = trim((string) ($su['role_title'] ?? '')) !== '' ? trim((string) $su['role_title']) : (string) $su['user_type'];
        $user = [
            'id' => (int) $su['id'],
            'username' => (string) $su['username'],
            'full_name' => $fullName,
            'role_title' => $roleTitle,
            'user_type' => (string) $su['user_type'],
            'is_super_admin' => false,
            'branch_id' => !empty($su['branch_id']) ? (int) $su['branch_id'] : null,
        ];
        if (!empty($user['branch_id'])) {
            $_SESSION['branch_id'] = (int) $user['branch_id'];
            $_SESSION['active_branch_id'] = (int) $user['branch_id'];
        }
        return [
            'portal' => 'admin',
            'claims' => $claims,
            'user' => $user,
            'admin' => $user,
            'siblings' => [],
        ];
    }

    if ($uid <= 0) {
        api_err('অবৈধ ইউজার টোকেন।', 401, 'INVALID_USER');
    }

    if ($portal === 'student') {
        $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
        $stmt->execute([$uid]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            api_err('শিক্ষার্থীর অ্যাকাউন্ট সক্রিয় পাওয়া যায়নি।', 401, 'USER_INACTIVE');
        }
        $GLOBALS['__sp_branch_id'] = (int) ($user['branch_id'] ?? 0);
        if (!empty($user['branch_id'])) {
            $_SESSION['student_branch_id'] = (int) $user['branch_id'];
        }
        $siblings = $claims['siblings'] ?? api_student_guardian_siblings($pdo, $user, (int) ($claims['branch_id'] ?? 0));
        $siblings = array_values(array_unique(array_map('intval', is_array($siblings) ? $siblings : [$uid])));
        if (!in_array($uid, $siblings, true)) {
            array_unshift($siblings, $uid);
        }
        return [
            'portal' => 'student',
            'claims' => $claims,
            'user' => $user,
            'student' => $user,
            'siblings' => $siblings,
        ];
    }

    $stmt = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND type = 'Teachers' AND status = 'Active' LIMIT 1");
    $stmt->execute([$uid]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        api_err('শিক্ষকের অ্যাকাউন্ট সক্রিয় পাওয়া যায়নি।', 401, 'USER_INACTIVE');
    }
    if (!$allowMustChangePassword && !erp_is_demo() && !empty($user['must_change_password'])) {
        api_err('প্রথমে ডিফল্ট পাসওয়ার্ড পরিবর্তন করুন।', 403, 'PASSWORD_CHANGE_REQUIRED');
    }
    if (!empty($user['branch_id'])) {
        $_SESSION['teacher_branch_id'] = (int) $user['branch_id'];
    }
    return [
        'portal' => 'teacher',
        'claims' => $claims,
        'user' => $user,
        'teacher' => $user,
        'siblings' => [],
    ];
}

function api_issue_signed_ticket(array $payload, int $ttlSeconds = 120): string
{
    $data = array_merge($payload, [
        'sc' => (string) ($GLOBALS['tenant']['school_code'] ?? ''),
        'exp' => time() + $ttlSeconds,
    ]);
    $p = api_b64url_encode((string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $sig = api_b64url_encode(hash_hmac('sha256', 'ticket|' . $p, api_tenant_jwt_secret(), true));
    return $p . '.' . $sig;
}

function api_verify_signed_ticket(string $ticket): ?array
{
    $parts = explode('.', trim($ticket));
    if (count($parts) !== 2) {
        return null;
    }
    [$p, $s] = $parts;
    $expected = api_b64url_encode(hash_hmac('sha256', 'ticket|' . $p, api_tenant_jwt_secret(), true));
    if (!hash_equals($expected, $s)) {
        return null;
    }
    $data = json_decode((string) api_b64url_decode($p), true);
    if (!is_array($data) || (int) ($data['exp'] ?? 0) < time()) {
        return null;
    }
    $currentSc = (string) ($GLOBALS['tenant']['school_code'] ?? '');
    if ($currentSc === '' || !hash_equals($currentSc, (string) ($data['sc'] ?? ''))) {
        return null;
    }
    return $data;
}
