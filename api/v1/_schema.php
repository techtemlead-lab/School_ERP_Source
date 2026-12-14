<?php
declare(strict_types=1);

function api_ensure_tables(PDO $pdo): void
{
    if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'api_v1_tables')) {
        return;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS api_refresh_tokens (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            portal VARCHAR(20) NOT NULL,
            user_id INT NOT NULL,
            guardian_phone VARCHAR(30) NULL,
            branch_id INT NOT NULL DEFAULT 0,
            token_hash CHAR(64) NOT NULL,
            device_id VARCHAR(120) NULL,
            device_name VARCHAR(150) NULL,
            expires_at DATETIME NOT NULL,
            revoked_at DATETIME NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_token_hash (token_hash),
            KEY idx_portal_user (portal, user_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS api_device_tokens (
            id BIGINT AUTO_INCREMENT PRIMARY KEY,
            portal VARCHAR(20) NOT NULL,
            user_id INT NOT NULL,
            fcm_token VARCHAR(512) NOT NULL,
            platform VARCHAR(20) NOT NULL DEFAULT 'android',
            app_version VARCHAR(30) NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_device (portal, user_id, fcm_token(191))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
}

function api_check_rate_limit(PDO $pdo, string $scope, ?string $account = null): void
{
    if (erp_is_demo() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        return;
    }
    require_once __DIR__ . '/../../config/auth_rate_limit.php';
    if (erp_once_per_pdo($pdo, 'auth_limits')) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS auth_limits(bucket CHAR(64) PRIMARY KEY,window_start BIGINT NOT NULL,attempts INT NOT NULL DEFAULT 0) ENGINE=InnoDB");
    }
    $secret = erp_env_nonempty(
        'AUTH_RATE_SECRET',
        erp_env_nonempty('LEAD_REQUEST_SALT', erp_env_nonempty('TENANT_DB_PASS', erp_env_nonempty('MASTER_DB_PASS', '')))
    );
    if (strlen($secret) < 32) {
        $secret = hash('sha256', __DIR__ . '|' . erp_host() . '|' . $secret);
    }
    $ip = erp_rate_limit_client_ip();
    $window = intdiv(time(), 900) * 900;
    $buckets = [
        [hash_hmac('sha256', $scope . '|ip|' . $ip, $secret), 60],
    ];
    $acct = strtolower(trim((string) ($account ?? '')));
    if ($acct !== '') {
        $buckets[] = [hash_hmac('sha256', $scope . '|acct|' . $ip . '|' . $acct, $secret), 15];
    }
    $pdo->beginTransaction();
    try {
        foreach ($buckets as [$bucket, $limit]) {
            $pdo->prepare('INSERT IGNORE INTO auth_limits(bucket,window_start,attempts) VALUES(?,?,0)')->execute([$bucket, $window]);
            $q = $pdo->prepare('SELECT window_start,attempts FROM auth_limits WHERE bucket=? FOR UPDATE');
            $q->execute([$bucket]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            $attempts = (int) ($row['window_start'] ?? 0) === $window ? (int) ($row['attempts'] ?? 0) : 0;
            if ($attempts >= $limit) {
                $pdo->commit();
                header('Retry-After: ' . ($window + 900 - time()));
                api_err('অনেকবার চেষ্টা করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।', 429, 'RATE_LIMITED');
            }
            $pdo->prepare('UPDATE auth_limits SET window_start=?,attempts=? WHERE bucket=?')->execute([$window, $attempts + 1, $bucket]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
