<?php
declare(strict_types=1);

/**
 * Multi-tenant database resolver for /api/v1/ without HTML/plain-text die() calls.
 */
function api_resolve_tenant_pdo(): PDO
{
    if (erp_is_demo()) {
        if (!empty($_SERVER['HTTP_X_DEMO_VISITOR']) && preg_match('/^[a-f0-9]{64}$/', (string) $_SERVER['HTTP_X_DEMO_VISITOR'])) {
            $_COOKIE['erp_demo_visitor'] = (string) $_SERVER['HTTP_X_DEMO_VISITOR'];
        }
        require_once __DIR__ . '/../../config/demo.php';
        try {
            $tenant = demo_prepare();
        } catch (Throwable $e) {
            api_err($e->getMessage(), 503, 'DEMO_UNAVAILABLE');
        }
    } elseif (erp_env('ERP_ROLE') === 'tenant') {
        $file = erp_env('ERP_TENANT_PROFILE', '/run/erp/tenant.json');
        $raw = @file_get_contents($file);
        $profile = is_string($raw) ? json_decode($raw, true) : null;
        $code = erp_env('ERP_TENANT_CODE');
        if (!is_array($profile) || ($profile['school_code'] ?? '') !== $code) {
            api_err('স্কুল কনফিগারেশন পাওয়া যাচ্ছে না।', 503, 'TENANT_CONFIG_UNAVAILABLE');
        }
        if (!empty($profile['deleted_at'])) {
            api_err('এই স্কুলটি আর সক্রিয় নেই।', 404, 'TENANT_NOT_FOUND');
        }
        if (($profile['status'] ?? '') !== 'Active') {
            api_err('এই স্কুলের সাবস্ক্রিপশন সক্রিয় নয়।', 403, 'TENANT_INACTIVE');
        }
        $profile['db_host'] = erp_env('TENANT_DB_HOST');
        $profile['db_name'] = erp_env('TENANT_DB_NAME');
        $profile['db_user'] = erp_env('TENANT_DB_USER');
        $profile['db_pass'] = erp_env('TENANT_DB_PASS');
        $tenant = $profile;
    } else {
        require_once __DIR__ . '/../../config/master_db.php';
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\d+$/', '', $host);
        $overrideCode = (erp_env('APP_ENV') === 'local' && erp_env('ALLOW_TENANT_OVERRIDE') === '1')
            ? ($_GET['school'] ?? $_SERVER['HTTP_X_SCHOOL_CODE'] ?? null)
            : null;
        $tenant = null;
        if ($overrideCode) {
            $stmt = $pdo_master->prepare('SELECT * FROM tenants WHERE school_code = ? LIMIT 1');
            $stmt->execute([$overrideCode]);
            $tenant = $stmt->fetch();
        }
        if (!$tenant && $host) {
            $hostNoWww = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
            $stmt = $pdo_master->prepare('SELECT * FROM tenants WHERE custom_domain IN (?, ?) LIMIT 1');
            $stmt->execute([$host, $hostNoWww]);
            $tenant = $stmt->fetch();

            if (!$tenant) {
                $suffix = '.' . erp_primary_host();
                $sub = str_ends_with($hostNoWww, $suffix) ? substr($hostNoWww, 0, -strlen($suffix)) : '';
                if (str_contains($sub, '.')) {
                    $sub = '';
                }
                if ($sub && $sub !== 'www') {
                    $stmt = $pdo_master->prepare('SELECT * FROM tenants WHERE subdomain = ? LIMIT 1');
                    $stmt->execute([$sub]);
                    $tenant = $stmt->fetch();
                }
            }
        }
        if (!$tenant || !empty($tenant['deleted_at'])) {
            api_err('এই ঠিকানায় কোনো স্কুল খুঁজে পাওয়া যায়নি। সঠিক স্কুল URL দিন।', 404, 'TENANT_NOT_FOUND');
        }
        if (($tenant['status'] ?? '') !== 'Active') {
            api_err('এই স্কুলের সার্ভিসটি বর্তমানে সক্রিয় নয়।', 403, 'TENANT_INACTIVE');
        }
    }

    $GLOBALS['tenant'] = $tenant;

    try {
        $pdo = new PDO(
            "mysql:host={$tenant['db_host']};dbname={$tenant['db_name']};charset=utf8mb4",
            $tenant['db_user'],
            $tenant['db_pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        $pdo->exec("SET time_zone = '+06:00'");
    } catch (PDOException $e) {
        error_log('API Tenant DB Error [' . ($tenant['school_code'] ?? '') . ']: ' . $e->getMessage());
        api_err('ডাটাবেজে সংযোগ করা যায়নি।', 500, 'DB_ERROR');
    }

    require_once __DIR__ . '/../../config/uploads.php';
    require_once __DIR__ . '/../../config/school_policy.php';

    if (erp_is_demo()) {
        require_once __DIR__ . '/../../config/demo_sync.php';
        try {
            demo_refresh_if_code_changed($pdo);
        } catch (Throwable $e) {
            error_log('API demo sync error: ' . $e->getMessage());
        }
    }

    return $pdo;
}
