<?php
/**
 * config/traccar.php
 * -----------------------------------------------------------
 * Traccar GPS Platform এর সাথে কথা বলার হেল্পার ফাংশন।
 * Session-based auth ব্যবহার করে (Traccar এর REST API), cookie
 * একটা টেম্প ফাইলে ক্যাশ করে রাখা হয় যাতে প্রতিবার login করতে না হয়
 * (২০ মিনিট পর পর নতুন করে login হবে)।
 */

require_once __DIR__ . '/http_security.php';

function traccar_get_settings(PDO $pdo): array
{
    static $cache = null;
    if ($cache === null) { $cache = new SplObjectStorage(); }
    if ($cache->offsetExists($pdo)) return $cache[$pdo];
    $row = $pdo->query("SELECT * FROM transport_gps_settings WHERE id = 1")->fetch();
    $res = $row ?: [];
    if (!empty($res['password'])) {
        $res['password'] = (string) erp_secret_decrypt((string) $res['password']);
    }
    $cache[$pdo] = $res;
    return $res;
}

function traccar_cookie_path(array $settings): string
{
    global $pdo;
    $dir = sys_get_temp_dir() . '/erp_traccar_cookies';
    if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
    @chmod($dir, 0700);
    $dbKey = ($pdo instanceof PDO) ? (string) $pdo->query('SELECT DATABASE()')->fetchColumn() : 'default';
    $file = $dir . '/cookie_' . hash('sha256', $dbKey . '|' . (string) ($settings['base_url'] ?? '') . '|' . (string) ($settings['username'] ?? '')) . '.txt';
    if (!is_file($file)) {
        @touch($file);
    }
    @chmod($file, 0600);
    return $file;
}

/**
 * Login করে session cookie নিশ্চিত করা (দরকার হলে নতুন করে, নাহলে cached cookie ব্যবহার)
 * সফল হলে true, ব্যর্থ হলে false রিটার্ন করে।
 */
function traccar_ensure_session(array $settings): bool
{
    if (function_exists('erp_is_demo') && (erp_is_demo() || erp_env('ERP_INTEGRATIONS_ENABLED','1')==='0')) { return false; }
    $base_url = rtrim($settings['base_url'] ?? '', '/');
    $pw = (string) erp_secret_decrypt((string) ($settings['password'] ?? ''));
    if ($base_url === '' || empty($settings['username']) || $pw === '') return false;

    $cookie_file = traccar_cookie_path($settings);
    $is_fresh = file_exists($cookie_file) && filesize($cookie_file) > 0 && (time() - filemtime($cookie_file) < 1200); // ২০ মিনিট পর্যন্ত reuse

    if ($is_fresh) return true;

    [$ch, $err] = erp_safe_curl_init($base_url . '/api/session', 10);
    if (!$ch) return false;
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query(['email' => $settings['username'], 'password' => $pw]),
        CURLOPT_COOKIEJAR      => $cookie_file,
    ]);
    $resp = curl_exec($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    @chmod($cookie_file, 0600);
    return $resp !== false && $http_code === 200;
}

/**
 * একটা authenticated GET কল — /api/devices, /api/positions ইত্যাদির জন্য
 * ৪0১ পেলে cookie মুছে একবার retry করে। ব্যর্থ হলে null রিটার্ন করে।
 */
function traccar_api_get(array $settings, string $endpoint, bool $retried = false): ?array
{
    if (!traccar_ensure_session($settings)) return null;

    $base_url = rtrim($settings['base_url'] ?? '', '/');
    $cookie_file = traccar_cookie_path($settings);

    [$ch, $err] = erp_safe_curl_init($base_url . $endpoint, 10);
    if (!$ch) return null;
    curl_setopt_array($ch, [
        CURLOPT_COOKIEFILE => $cookie_file,
    ]);
    $resp = curl_exec($ch);
    $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($http_code === 401 && !$retried) {
        @unlink($cookie_file);
        return traccar_api_get($settings, $endpoint, true);
    }
    if ($resp === false || $http_code !== 200) return null;
    $data = json_decode($resp, true);
    return is_array($data) ? $data : null;
}

/** সব ডিভাইসের লিস্ট (id, name, uniqueId ইত্যাদি) */
function traccar_get_devices(array $settings): ?array
{
    return traccar_api_get($settings, '/api/devices');
}

/** সব ডিভাইসের সর্বশেষ অবস্থান (latitude, longitude, speed, course, deviceTime ইত্যাদি) */
function traccar_get_positions(array $settings): ?array
{
    return traccar_api_get($settings, '/api/positions');
}

/** কানেকশন টেস্ট — login + devices fetch সফল হলে true */
function traccar_test_connection(array $settings): array
{
    // পুরনো cookie থাকলে মুছে ফেলে ফ্রেশ login বাধ্য করা হচ্ছে (টেস্ট বাটনের জন্য)
    @unlink(traccar_cookie_path($settings));

    if (!traccar_ensure_session($settings)) {
        return ['success' => false, 'message' => 'Login ব্যর্থ হয়েছে — URL/Email/Password চেক করুন।'];
    }
    $devices = traccar_get_devices($settings);
    if ($devices === null) {
        return ['success' => false, 'message' => 'Login সফল হলেও Device লিস্ট আনা যায়নি।'];
    }
    return ['success' => true, 'message' => count($devices) . ' টি ডিভাইস পাওয়া গেছে।', 'devices' => $devices];
}
