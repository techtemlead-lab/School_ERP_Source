<?php
declare(strict_types=1);

/**
 * Public School Code resolver for the Android app.
 *
 * IMPORTANT:
 * - This file must be placed on the SAME School ERP installation as config/master_db.php.
 * - It uses the existing master DB connection instead of duplicating credentials here.
 * - The master DB tenants table contains the per-school routing information.
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed'], JSON_UNESCAPED_UNICODE);
    exit;
}

$schoolCode = trim((string)($_REQUEST['school_code'] ?? ''));

if ($schoolCode === '') {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'School Code দেওয়া হয়নি'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if (strlen($schoolCode) > 50 || !preg_match('/^[A-Za-z0-9_-]+$/', $schoolCode)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'School Code সঠিক নয়'
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    require_once __DIR__ . '/../config/master_db.php';
    require_once __DIR__ . '/../config/auth_rate_limit.php';
    require_once __DIR__ . '/_features.php';
    if (erp_once_per_pdo($pdo_master, 'resolve_auth_limits')) {
        $pdo_master->exec("CREATE TABLE IF NOT EXISTS auth_limits(bucket CHAR(64) PRIMARY KEY,window_start BIGINT NOT NULL,attempts INT NOT NULL DEFAULT 0) ENGINE=InnoDB");
    }
    $rlSecret = erp_env_nonempty('AUTH_RATE_SECRET', erp_env_nonempty('LEAD_REQUEST_SALT', erp_env_nonempty('MASTER_DB_PASS', '')));
    if (strlen($rlSecret) < 32) {
        $rlSecret = hash('sha256', __DIR__ . '|' . erp_host() . '|' . $rlSecret);
    }
    $rlBucket = hash_hmac('sha256', 'resolve-school|ip|' . erp_rate_limit_client_ip(), $rlSecret);
    $rlWindow = intdiv(time(), 300) * 300;
    $rlExceeded = false;
    $pdo_master->beginTransaction();
    try {
        $pdo_master->prepare('INSERT IGNORE INTO auth_limits(bucket,window_start,attempts) VALUES(?,?,0)')->execute([$rlBucket, $rlWindow]);
        $rlQ = $pdo_master->prepare('SELECT window_start,attempts FROM auth_limits WHERE bucket=? FOR UPDATE');
        $rlQ->execute([$rlBucket]);
        $rlRow = $rlQ->fetch(PDO::FETCH_ASSOC);
        $rlAttempts = ((int) ($rlRow['window_start'] ?? 0) === $rlWindow) ? (int) ($rlRow['attempts'] ?? 0) : 0;
        if ($rlAttempts >= 60) {
            $rlExceeded = true;
        } else {
            $pdo_master->prepare('UPDATE auth_limits SET window_start=?,attempts=? WHERE bucket=?')->execute([$rlWindow, $rlAttempts + 1, $rlBucket]);
        }
        $pdo_master->commit();
    } catch (Throwable $rlErr) {
        if ($pdo_master->inTransaction()) { $pdo_master->rollBack(); }
        throw $rlErr;
    }
    if ($rlExceeded) {
        http_response_code(429);
        header('Retry-After: ' . ($rlWindow + 300 - time()));
        echo json_encode([
            'success' => false,
            'message' => 'অনেকগুলো অনুরোধ পাঠানো হয়েছে, কিছুক্ষণ পর চেষ্টা করুন'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if (!function_exists('erp_once_per_pdo') || erp_once_per_pdo($pdo_master, 'resolve_trash_cols')) {
        ensureTenantTrashColumns($pdo_master);
    }

    $stmt = $pdo_master->prepare(
        'SELECT school_code, subdomain, custom_domain, status, deleted_at
         FROM tenants
         WHERE school_code = ?
         LIMIT 1'
    );
    $stmt->execute([$schoolCode]);
    $tenant = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tenant || !empty($tenant['deleted_at']) || ($tenant['status'] ?? '') !== 'Active') {
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'এই School Code দিয়ে কোনো সক্রিয় স্কুল পাওয়া যায়নি'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $customDomain = trim((string)($tenant['custom_domain'] ?? ''));
    $subdomain = trim((string)($tenant['subdomain'] ?? ''));

    if ($customDomain !== '') {
        $baseUrl = 'https://' . preg_replace('#^https?://#i', '', rtrim($customDomain, '/'));
    } elseif ($subdomain !== '') {
        $primary = preg_replace('/^www\./i', '', erp_primary_host());
        $baseUrl = 'https://' . $subdomain . '.' . $primary;
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'এই স্কুলের কোনো ডোমেইন/সাবডোমেইন সেট করা নেই'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode([
        'success' => true,
        'base_url' => $baseUrl,
        'school_code' => $tenant['school_code']
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('School resolver error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Server error'
    ], JSON_UNESCAPED_UNICODE);
}
