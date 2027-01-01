<?php
/**
 * config/sms.php
 * -----------------------------------------------------------
 * কেন্দ্রীয় SMS পাঠানোর হেল্পার ফাংশন। GreenWeb SMS (বা GreenWeb-এর
 * মতো যেকোনো HTTP GET/POST ভিত্তিক BD SMS গেটওয়ে) দিয়ে পাঠানোর জন্য
 * বানানো। API URL/Token/Sender ID কোডে হার্ডকোড না করে
 * "SMS Settings > SMS Gateway API Settings" পেজ থেকে (sms_settings
 * টেবিলে) সেভ হয়, এখান থেকে সেটাই রিড হয় — তাই ক্রেডেনশিয়াল বদলাতে
 * কোনো কোড টাচ করতে হবে না।
 */

// -----------------------------------------------------------
// sms_settings টেবিলে API কলামগুলো না থাকলে অটো যোগ করে দেওয়া
// (পুরনো ইনস্টলেশনেও যেন কোনো ম্যানুয়াল SQL ছাড়াই কাজ করে)
// -----------------------------------------------------------
require_once __DIR__ . '/http_security.php';

function sms_ensure_schema(PDO $pdo): void
{
    if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'sms_schema')) {
        return;
    }

    $colRows = $pdo->query("SHOW COLUMNS FROM sms_settings")->fetchAll(PDO::FETCH_ASSOC);
    $existing = array_column($colRows, 'Field');
    $colTypes = [];
    foreach ($colRows as $cr) {
        $colTypes[$cr['Field']] = strtolower((string) ($cr['Type'] ?? ''));
    }
    $needed = [
        'api_provider'  => "VARCHAR(50) NULL DEFAULT 'GreenWeb'",
        'api_method'    => "ENUM('GET','POST') NOT NULL DEFAULT 'GET'",
        'api_url'       => "TEXT NULL",
        'api_token'     => "VARCHAR(255) NULL",
        'api_user'      => "VARCHAR(150) NULL",
        'api_sender_id' => "VARCHAR(50) NULL",
        'api_enabled'   => "TINYINT(1) NOT NULL DEFAULT 0",
        'show_video_home'   => "TINYINT(1) NOT NULL DEFAULT 1",
        'show_gallery_home' => "TINYINT(1) NOT NULL DEFAULT 1",
        'show_notices_home' => "TINYINT(1) NOT NULL DEFAULT 1",
        'show_events_home'  => "TINYINT(1) NOT NULL DEFAULT 1",
        'show_edu_links_home' => "TINYINT(1) NOT NULL DEFAULT 1",
        // Fees Collection Report-এ Class Wise অংশের ডিফল্ট On/Off
        'fcr_show_class_wise' => "TINYINT(1) NOT NULL DEFAULT 1",
        // ওয়েবসাইটে Teacher/Staff School/College সেকশন অনুযায়ী আলাদা দেখাবে কি না (ডিফল্ট OFF = All/Teacher/Staff)
        'show_section_filter' => "TINYINT(1) NOT NULL DEFAULT 0",
        // ব্রেকিং নিউজ বার হোমপেজের হিরো/স্লাইডার সেকশনের উপরে না নিচে দেখাবে
        'breaking_news_position' => "VARCHAR(20) NOT NULL DEFAULT 'above_hero'",
        // SMS ব্যালেন্স ও GreenWeb/BDBulkSMS g_api.php লাইভ স্ট্যাটাস ক্যাশ করার কলামসমূহ
        'balance_api_url'          => "TEXT NULL",
        'sms_balance'              => "BIGINT NOT NULL DEFAULT 0",
        'sms_balance_taka'         => "DECIMAL(12,2) NOT NULL DEFAULT 0",
        'sms_rate'                 => "DECIMAL(10,4) NULL DEFAULT NULL",
        'sms_expiry'               => "VARCHAR(120) NULL DEFAULT NULL",
        'sms_token_sent'           => "BIGINT NOT NULL DEFAULT 0",
        'sms_account_total_sent'   => "BIGINT NOT NULL DEFAULT 0",
        'sms_account_monthly_sent' => "BIGINT NOT NULL DEFAULT 0",
        'sms_token_monthly_sent'   => "BIGINT NOT NULL DEFAULT 0",
        'sms_buy'                  => "BIGINT NOT NULL DEFAULT 0",
        'balance_checked_at'       => "TIMESTAMP NULL DEFAULT NULL",
    ];
    foreach ($needed as $col => $def) {
        if (!in_array($col, $existing, true)) {
            // একটা কলাম যোগ করতে ব্যর্থ হলেও (পারমিশন/রেস-কন্ডিশন ইত্যাদি কারণে)
            // পুরো পেজ যেন ৫০০ এরর দিয়ে ডাউন না হয়ে যায় — শুধু লগ করে চালিয়ে যাওয়া
            try {
                $pdo->exec("ALTER TABLE sms_settings ADD COLUMN $col $def");
            } catch (PDOException $e) {
                error_log('sms_ensure_schema: failed to add column ' . $col . ' — ' . $e->getMessage());
            }
        }
    }
    if (isset($colTypes['sms_balance']) && !str_starts_with($colTypes['sms_balance'], 'bigint')) {
        try { $pdo->exec("ALTER TABLE sms_settings MODIFY COLUMN sms_balance BIGINT NOT NULL DEFAULT 0"); } catch (PDOException $e) {}
    }
    if (isset($colTypes['sms_buy']) && !str_starts_with($colTypes['sms_buy'], 'bigint')) {
        try { $pdo->exec("ALTER TABLE sms_settings MODIFY COLUMN sms_buy BIGINT NOT NULL DEFAULT 0"); } catch (PDOException $e) {}
    }
}

/**
 * DB থেকে সেভ করা SMS গেটওয়ে সেটিংস রিড করা (প্রতি $pdo-তে ক্যাশ থাকে)।
 */
function sms_get_gateway_settings(PDO $pdo): array
{
    static $cache = null;
    if ($cache === null) { $cache = new SplObjectStorage(); }
    if ($cache->offsetExists($pdo)) return $cache[$pdo];

    sms_ensure_schema($pdo);
    $row = $pdo->query("SELECT api_provider, api_method, api_url, api_token, api_user, api_sender_id, api_enabled FROM sms_settings WHERE id = 1")->fetch();
    $dec_tok = trim((string) erp_secret_decrypt($row['api_token'] ?? ''));
    // কেউ ভুলবশত Token ফিল্ডে {actual_token} ব্র্যাকেটসহ বসালে নিরাপদে পরিষ্কার করা
    if (strlen($dec_tok) > 2 && str_starts_with($dec_tok, '{') && str_ends_with($dec_tok, '}')) {
        $dec_tok = trim(substr($dec_tok, 1, -1));
    }
    $gw = [
        'provider'  => trim((string) ($row['api_provider'] ?? 'GreenWeb')) ?: 'GreenWeb',
        'method'    => strtoupper($row['api_method'] ?? 'GET') === 'POST' ? 'POST' : 'GET',
        'url'       => trim((string) ($row['api_url'] ?? '')),
        'token'     => $dec_tok,
        'user'      => trim((string) ($row['api_user'] ?? '')),
        'sender_id' => trim((string) ($row['api_sender_id'] ?? '')),
        'enabled'   => (bool) ($row['api_enabled'] ?? 0),
    ];
    $cache[$pdo] = $gw;
    return $gw;
}

/**
 * সার্ভারে বাইরের সার্ভিস (SMS/WhatsApp/GPS) বন্ধ করা আছে কিনা — ডেমো হোস্ট অথবা ERP_INTEGRATIONS_ENABLED=0।
 * বন্ধ থাকলে আসলে কিছু পাঠানো হয় না (সিমুলেটেড রেসপন্স আসে)।
 */
if (!function_exists('sms_integrations_disabled')) {
    function sms_integrations_disabled(): bool
    {
        return function_exists('erp_is_demo') && (erp_is_demo() || (function_exists('erp_env') && erp_env('ERP_INTEGRATIONS_ENABLED', '1') === '0'));
    }
}

/**
 * গেটওয়ের উত্তর দেখে বোঝা — সত্যিই পাঠানো হলো কিনা। আগে যেকোনো উত্তরকেই "সফল" ধরা হতো,
 * ফলে GreenWeb "Error: Invalid token" দিলেও অ্যাপ "পাঠানো হয়েছে" দেখাত।
 * রিটার্ন: [bool ok, string reason]
 */
if (!function_exists('sms_normalize_bd_phone')) {
    /**
     * বাংলা/আরবি ডিজিট (০-৯), +880/00880 প্রিফিক্স, Excel-এ শুরুর 0 কেটে যাওয়া ১০ ডিজিট (17XXXXXXXX),
     * এবং একাধিক নম্বর ("017... / 018...") থেকে প্রথম বৈধ নম্বরটিকে 8801XXXXXXXXX ফরম্যাটে নরমালাইজ করে।
     * বৈধ নম্বর না পাওয়া গেলে '' (ফাঁকা স্ট্রিং) রিটার্ন করে।
     */
    function sms_normalize_bd_phone(string $raw): string
    {
        $converted = strtr($raw, [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        ]);
        $candidates = preg_split('/[,\/;|]+/', $converted) ?: [$converted];
        foreach ($candidates as $cand) {
            $digits = preg_replace('/[^0-9]/', '', (string) $cand) ?? '';
            if ($digits === '') {
                continue;
            }
            if (strlen($digits) === 15 && str_starts_with($digits, '008801')) {
                $digits = substr($digits, 2);
            } elseif (strlen($digits) === 14 && str_starts_with($digits, '08801')) {
                $digits = substr($digits, 1);
            } elseif (strlen($digits) === 11 && str_starts_with($digits, '01')) {
                $digits = '88' . $digits;
            } elseif (strlen($digits) === 10 && preg_match('/^1[3-9][0-9]{8}$/', $digits)) {
                // Excel/CSV ইমপোর্টে শুরুর 0 কেটে গেলে (যেমন 1779802912 -> 8801779802912)
                $digits = '880' . $digits;
            }
            // সব শূন্য বা ১০ ডিজিটের কম অবৈধ ইনপুট বাদ দেওয়া
            if (strlen($digits) < 10 || preg_match('/^0+$/', $digits)) {
                continue;
            }
            return $digits;
        }
        return '';
    }
}

if (!function_exists('sms_phone_to_local11')) {
    /**
     * নরমালাইজ করা 8801XXXXXXXXX নম্বরকে ১১ ডিজিটের লোকাল 01XXXXXXXXX ফরম্যাটে রূপান্তর করে (কপি/পেস্ট ও ডিসপ্লের সুবিধার জন্য)।
     */
    function sms_phone_to_local11(string $rawOrNorm): string
    {
        $norm = sms_normalize_bd_phone($rawOrNorm);
        if ($norm === '') {
            return '';
        }
        if (strlen($norm) === 13 && str_starts_with($norm, '8801')) {
            return substr($norm, 2);
        }
        return $norm;
    }
}

if (!function_exists('sms_record_log')) {
    /**
     * সব ধরনের SMS পাঠানোর চেষ্টা sms_logs টেবিলে সংরক্ষণ করে (ডায়াগনস্টিক ও অডিটের জন্য)।
     */
    function sms_record_log(PDO $pdo, ?int $student_id, string $phone, string $purpose, string $message, bool $success, string $response, string $sent_by = ''): void
    {
        try {
            if (!function_exists('erp_once_per_pdo') || erp_once_per_pdo($pdo, 'sms_logs_tbl')) {
                $pdo->exec(
                    "CREATE TABLE IF NOT EXISTS sms_logs (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        student_id INT NULL,
                        phone VARCHAR(30) NOT NULL,
                        purpose VARCHAR(50) NOT NULL DEFAULT 'general',
                        message TEXT NOT NULL,
                        status VARCHAR(20) NOT NULL DEFAULT 'Sent',
                        response TEXT NULL,
                        sent_by VARCHAR(100) NULL,
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
                );
            }
            if ($sent_by === '') {
                $sent_by = (string) ($_SESSION['admin_user'] ?? ($_SESSION['username'] ?? 'system'));
            }
            $st = $pdo->prepare(
                "INSERT INTO sms_logs (student_id, phone, purpose, message, status, response, sent_by) VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            $st->execute([
                $student_id,
                mb_substr($phone !== '' ? $phone : '-', 0, 30),
                mb_substr($purpose, 0, 50),
                $message,
                $success ? 'Sent' : 'Failed',
                mb_substr($response, 0, 1000),
                mb_substr($sent_by, 0, 100),
            ]);
        } catch (Throwable $e) {
            // লগ সেভ ব্যর্থ হলেও মূল SMS প্রবাহ যেন না ভাঙে
        }
    }
}

if (!function_exists('sms_interpret_response')) {
    function sms_interpret_response(string $resp, int $http_code = 200): array
    {
        $t = trim($resp);
        if ($http_code >= 400) {
            return [false, 'গেটওয়ে HTTP ' . $http_code . ' দিয়েছে' . ($t !== '' ? ' (' . mb_substr($t, 0, 100) . ')' : '')];
        }
        if ($http_code >= 300 && $http_code < 400) {
            return [false, 'গেটওয়ে রিডাইরেক্ট (HTTP ' . $http_code . ') দিয়েছে — সরাসরি HTTPS API URL ব্যবহার করুন।'];
        }
        if ($t === '') { return [false, 'গেটওয়ে ফাঁকা উত্তর দিয়েছে।']; }
        $j = json_decode($t, true);
        if (is_array($j)) {
            $items = (isset($j[0]) && is_array($j[0])) ? $j : [$j];
            foreach ($items as $it) {
                if (!is_array($it)) { continue; }
                $st = strtolower(trim((string) ($it['status'] ?? $it['api_response_message'] ?? '')));
                $hasErrVal = array_key_exists('error', $it)
                    && $it['error'] !== null
                    && $it['error'] !== false
                    && $it['error'] !== 0
                    && $it['error'] !== '0'
                    && trim((string) $it['error']) !== '';
                $errMsgField = trim((string) ($it['error_message'] ?? $it['errormessage'] ?? ''));
                // BulkSMSBD response_code: 202 (বা 200) মানে সফল; অন্য কোড (1002, 1007, 1032 ইত্যাদি) মানে ব্যর্থ
                if (isset($it['response_code']) && is_numeric($it['response_code'])) {
                    $rc = (int) $it['response_code'];
                    if (!in_array($rc, [0, 200, 202], true)) {
                        $msg = $errMsgField !== '' ? $errMsgField : (string) ($it['message'] ?? $it['msg'] ?? ("Response code {$rc}"));
                        return [false, mb_substr($msg, 0, 160)];
                    }
                }
                if (isset($it['error_code']) && is_numeric($it['error_code']) && (int) $it['error_code'] !== 0) {
                    $msg = (string) ($it['error_message'] ?? $it['message'] ?? $it['msg'] ?? ("Error code " . (int) $it['error_code']));
                    return [false, mb_substr($msg, 0, 160)];
                }
                if (in_array($st, ['failed', 'fail', 'error'], true) || $hasErrVal || ($errMsgField !== '' && !isset($it['response_code']))) {
                    $msg = (string) ($it['statusmsg'] ?? $it['error_message'] ?? $it['message'] ?? $it['msg'] ?? ($hasErrVal && is_scalar($it['error']) ? $it['error'] : 'Gateway rejected request'));
                    return [false, mb_substr(trim($msg) !== '' ? trim($msg) : 'Gateway rejected request', 0, 160)];
                }
            }
            return [true, ''];
        }
        if (
            preg_match('/^\s*(error|failed|fail)\b/i', $t)
            || preg_match('/invalid\s+(token|api\s*key|sender|number)|authentication\s+failed|unauthori[sz]ed|insufficient|low\s+balance|not\s+enough\s+balance|ip\s+not\s+(allowed|whitelisted)|sender\s*id\s*not\s*found/i', $t)
        ) {
            $cleanReason = preg_replace('/\s+/', ' ', strip_tags($t)) ?: 'গেটওয়ে অনুমোদন/ব্যালেন্স ত্রুটি দিয়েছে।';
            return [false, mb_substr(trim($cleanReason), 0, 160)];
        }
        return [true, ''];
    }
}

/**
 * একটা নম্বরে SMS পাঠানো — যেকোনো HTTP-ভিত্তিক BD SMS গেটওয়ে সাপোর্ট করে
 * (GreenWeb, BulkSMSBD, Alpha SMS, Elitbuzz, Adn SMS ইত্যাদি), কারণ
 * প্যারামিটার নাম হার্ডকোড না করে URL-টাকে টেমপ্লেট হিসেবে ব্যবহার করা হয়।
 *
 * SMS Settings পেজে API URL এভাবে বসাতে হবে (প্লেসহোল্ডার সহ, আপনার
 * গেটওয়ের ডকুমেন্টেশন থেকে URL কপি করে শুধু আসল ভ্যালুগুলো
 * {token} {user} {sender_id} {phone} {message} দিয়ে রিপ্লেস করুন):
 *
 *   GreenWeb:   https://api.greenweb.com.bd/api.php?token={token}&to={phone}&message={message}
 *   BulkSMSBD:  http://bulksmsbd.net/api/smsapi?api_key={token}&type=text&number={phone}&senderid={sender_id}&message={message}
 *   Alpha SMS:  https://sms.hostmybd.net/smsapi?api_key={token}&sid={sender_id}&msisdn={phone}&sms={message}
 *
 * URL/Body-তে {phone} বা {message} প্লেসহোল্ডার না থাকলে (পুরনো
 * স্টাইলে শুধু বেস URL দেওয়া থাকলে), ব্যাকওয়ার্ড-কম্প্যাটিবিলিটির জন্য
 * GreenWeb-এর ডিফল্ট প্যারামিটার নাম (token/to/message) দিয়ে অটো
 * query string বানিয়ে নেওয়া হয়।
 *
 * রিটার্ন করে ['success' => bool, 'response' => string]
 */
if (!function_exists('sms_dispatch_gateway_payload')) {
    /**
     * Internal low-level dispatcher for single or comma-separated batch numbers.
     * Automatically upgrades long URLs (>1800 chars, e.g. long Bangla Unicode notices or multi-number batches)
     * or POST-configured template URLs into clean POST body requests so 2048-byte URL limits are never hit.
     *
     * @return array{ok:bool,body:string,http_code:int,error:string}
     */
    function sms_dispatch_gateway_payload(array $gw, string $targetPhonesCsv, string $message, int $timeout = 15): array
    {
        $rawMap = [
            '{token}'     => (string) $gw['token'],
            '{api_key}'   => (string) $gw['token'],
            '{apikey}'    => (string) $gw['token'],
            '{key}'       => (string) $gw['token'],
            '{user}'      => (string) $gw['user'],
            '{username}'  => (string) $gw['user'],
            '{sender_id}' => (string) $gw['sender_id'],
            '{senderid}'  => (string) $gw['sender_id'],
            '{sender}'    => (string) $gw['sender_id'],
            '{sid}'       => (string) $gw['sender_id'],
            '{from}'      => (string) $gw['sender_id'],
            '{phone}'     => $targetPhonesCsv,
            '{to}'        => $targetPhonesCsv,
            '{number}'    => $targetPhonesCsv,
            '{numbers}'   => $targetPhonesCsv,
            '{msisdn}'    => $targetPhonesCsv,
            '{mobile}'    => $targetPhonesCsv,
            '{receiver}'  => $targetPhonesCsv,
            '{message}'   => $message,
            '{sms}'       => $message,
            '{msg}'       => $message,
            '{text}'      => $message,
            '{content}'   => $message,
        ];
        $encMap = [];
        foreach ($rawMap as $k => $v) {
            $encMap[$k] = rawurlencode($v);
        }

        $has_phone_ph = false;
        foreach (['{phone}', '{to}', '{number}', '{numbers}', '{msisdn}', '{mobile}', '{receiver}'] as $pph) {
            if (strpos($gw['url'], $pph) !== false) { $has_phone_ph = true; break; }
        }
        $has_msg_ph = false;
        foreach (['{message}', '{sms}', '{msg}', '{text}', '{content}'] as $mph) {
            if (strpos($gw['url'], $mph) !== false) { $has_msg_ph = true; break; }
        }
        $has_template = $has_phone_ph && $has_msg_ph;

        if ($has_template) {
            $final_url = strtr($gw['url'], $encMap);
            // যদি POST সিলেক্ট করা থাকে অথবা বড় বাংলা মেসেজ/একাধিক নম্বরের কারণে URL 1800 অক্ষরের বড় হয়,
            // তাহলে query প্যারামিটারগুলোকে নিরাপদে POST body-তে পাঠিয়ে দেওয়া হয়
            if ($gw['method'] === 'POST' || strlen($final_url) > 1800) {
                $qPos = strpos($gw['url'], '?');
                if ($qPos !== false) {
                    $baseEndpoint = substr($gw['url'], 0, $qPos);
                    $rawQuery     = substr($gw['url'], $qPos + 1);
                    $hashPos      = strpos($rawQuery, '#');
                    if ($hashPos !== false) {
                        $rawQuery = substr($rawQuery, 0, $hashPos);
                    }
                    $postFields = [];
                    $bareFlags  = [];
                    foreach (explode('&', $rawQuery) as $seg) {
                        if ($seg === '') { continue; }
                        $eqPos = strpos($seg, '=');
                        if ($eqPos === false) {
                            $bareFlags[] = strtr(rawurldecode($seg), $rawMap);
                        } else {
                            $pKey = rawurldecode(substr($seg, 0, $eqPos));
                            $pValTpl = rawurldecode(substr($seg, $eqPos + 1));
                            $postFields[$pKey] = strtr($pValTpl, $rawMap);
                        }
                    }
                    $postUrl = strtr($baseEndpoint, $encMap) . ($bareFlags ? ('?' . implode('&', array_map('rawurlencode', $bareFlags))) : '');
                    return erp_safe_curl_exec($postUrl, [
                        'method'      => 'POST',
                        'post_fields' => $postFields,
                        'timeout'     => $timeout,
                    ]);
                }
            }
            return erp_safe_curl_exec($final_url, ['method' => $gw['method'], 'timeout' => $timeout]);
        }

        // বেস URL দেওয়া থাকলে Provider / ডোমেইন অনুযায়ী সঠিক প্যারামিটার ম্যাপ তৈরি করা
        $urlWithAuth = strtr($gw['url'], $encMap);
        $urlLower    = strtolower($urlWithAuth);
        $prov        = strtolower($gw['provider'] . ' ' . $urlWithAuth);
        $isGreenWebDomain = str_contains($urlLower, 'bdbulksms.net') || str_contains($urlLower, 'greenweb.com.bd');

        if (!$isGreenWebDomain && str_contains($prov, 'bulksmsbd')) {
            $fields = array_filter([
                'api_key'  => $gw['token'],
                'type'     => 'text',
                'number'   => $targetPhonesCsv,
                'senderid' => $gw['sender_id'],
                'message'  => $message,
            ], static fn($v) => $v !== '');
        } elseif (!$isGreenWebDomain && str_contains($prov, 'sms.net.bd')) {
            $fields = array_filter([
                'api_key'   => $gw['token'],
                'msg'       => $message,
                'to'        => $targetPhonesCsv,
                'sender_id' => $gw['sender_id'],
            ], static fn($v) => $v !== '');
        } elseif (!$isGreenWebDomain && (str_contains($prov, 'hostmybd') || str_contains($prov, 'alpha'))) {
            $fields = str_contains($urlLower, 'hostmybd')
                ? array_filter([
                    'api_key' => $gw['token'],
                    'sid'     => $gw['sender_id'],
                    'msisdn'  => $targetPhonesCsv,
                    'sms'     => $message,
                ], static fn($v) => $v !== '')
                : array_filter([
                    'api_key'   => $gw['token'],
                    'msg'       => $message,
                    'to'        => $targetPhonesCsv,
                    'sender_id' => $gw['sender_id'],
                ], static fn($v) => $v !== '');
        } else {
            // GreenWeb / BDBulkSMS ও সাধারণ গেটওয়ে ডিফল্ট
            $fields = array_filter([
                'token'     => $gw['token'],
                'user'      => $gw['user'],
                'sender_id' => $gw['sender_id'],
                'to'        => $targetPhonesCsv,
                'message'   => $message,
            ], static fn($v) => $v !== '');
        }

        $qs = http_build_query($fields);
        $getTarget = $urlWithAuth . (str_contains($urlWithAuth, '?') ? '&' : '?') . $qs;
        if ($gw['method'] === 'POST' || strlen($getTarget) > 1800) {
            return erp_safe_curl_exec($urlWithAuth, [
                'method'      => 'POST',
                'post_fields' => $fields,
                'timeout'     => $timeout,
            ]);
        }

        return erp_safe_curl_exec($getTarget, ['method' => 'GET', 'timeout' => $timeout]);
    }
}

function send_sms(PDO $pdo, string $phone, string $message): array
{
    if (sms_integrations_disabled()) { return ['success'=>true,'simulated'=>true,'response'=>'DEMO: SMS simulated. No message was sent.']; }
    $norm_phone = sms_normalize_bd_phone($phone);
    $message = trim($message);

    if ($norm_phone === '') {
        return ['success' => false, 'response' => 'সঠিক মোবাইল নম্বর দেওয়া নেই।'];
    }
    if ($message === '') {
        return ['success' => false, 'response' => 'ফাঁকা মেসেজ।'];
    }

    $gw = sms_get_gateway_settings($pdo);

    if (!$gw['enabled']) {
        return ['success' => false, 'response' => 'SMS Settings পেজে SMS Gateway সচল (Enable) করা নেই।'];
    }
    if ($gw['url'] === '') {
        return ['success' => false, 'response' => 'SMS গেটওয়ে এখনো কনফিগার করা হয়নি — SMS Settings পেজ থেকে API URL বসান।'];
    }

    $httpRes = sms_dispatch_gateway_payload($gw, $norm_phone, $message, 12);

    if (!$httpRes['ok']) {
        return ['success' => false, 'response' => 'গেটওয়ে সংযোগ ত্রুটি: ' . ($httpRes['error'] ?: 'SMS API রেসপন্স করেনি।')];
    }

    [$ok, $reason] = sms_interpret_response($httpRes['body'], $httpRes['http_code']);
    if (!$ok) {
        return ['success' => false, 'response' => 'গেটওয়ে এরর — ' . $reason];
    }

    try {
        $pdo->exec("UPDATE sms_settings SET balance_checked_at = NULL WHERE id = 1");
    } catch (Throwable $e) {
    }

    return ['success' => true, 'response' => $httpRes['body']];
}

if (!function_exists('sms_is_account_fatal_error')) {
    /**
     * ব্যালেন্স শেষ, ভুল টোকেন, অথবা IP ব্লক হলে বাকি শত শত নম্বরে অযথা লুপ না চালিয়ে দ্রুত থামার জন্য।
     */
    function sms_is_account_fatal_error(string $reason): bool
    {
        return (bool) preg_match(
            '/invalid\s+(token|api\s*key)|authentication\s+failed|unauthori[sz]ed|insufficient|enough\s+balance|low\s+balance|ip\s+not\s+(allowed|whitelisted)|গেটওয়ে\s+সংযোগ\s+ত্রুটি/iu',
            $reason
        );
    }
}

if (!function_exists('sms_calc_affordable_subbatch')) {
    /**
     * GreenWeb/BDBulkSMS যখন ৩০ জনের ব্যাচে "Your Balance: 39.60 BDT, SMS Cost: 64.8 BDT" এরর দেয়,
     * তখন অবশিষ্ট ব্যালেন্স দিয়ে ওই ব্যাচের যতজনকে পাঠানো সম্ভব (যেমন ৩৯.৬০ ÷ ২.১৬ = ১৮ জন) সেই সংখ্যা বের করে।
     */
    function sms_calc_affordable_subbatch(string $reason, int $chunkCount): int
    {
        if ($chunkCount <= 1) {
            return 0;
        }
        if (!preg_match('/your\s+balance\s*:\s*([0-9]+(?:\.[0-9]+)?)\s*bdt\s*,\s*sms\s+cost\s*:\s*([0-9]+(?:\.[0-9]+)?)\s*bdt/i', $reason, $m)) {
            return 0;
        }
        $availBdt  = (float) $m[1];
        $batchCost = (float) $m[2];
        if ($availBdt <= 0.0 || $batchCost <= 0.0 || $batchCost <= $availBdt) {
            return 0;
        }
        $perRecipientCost = $batchCost / $chunkCount;
        if ($perRecipientCost <= 0.0) {
            return 0;
        }
        $affordable = (int) floor(($availBdt + 1e-4) / $perRecipientCost);
        return ($affordable >= 1 && $affordable < $chunkCount) ? $affordable : 0;
    }
}

if (!function_exists('send_sms_bulk')) {
    /**
     * এক ক্লিকে শত শত শিক্ষার্থী/অভিভাবক বা কাস্টম নম্বরে দ্রুত বাল্ক SMS পাঠানোর ইঞ্জিন।
     * - বাংলা/ইংরেজি সব নম্বর নরমালাইজ ও ডুপ্লিকেট ফিল্টার করে
     * - GreenWeb / BDBulkSMS / BulkSMSBD / Alpha SMS গেটওয়েতে ৩০টি করে নম্বরের ব্যাচে পাঠায়
     * - কোনো ব্যাচে আংশিক ব্যালেন্স থাকলে অবশিষ্ট ব্যালেন্স অনুযায়ী সাব-ব্যাচে পাঠিয়ে ব্যালেন্সের সর্বোচ্চ ব্যবহার নিশ্চিত করে
     * - পাঠানো শেষে স্বয়ংক্রিয়ভাবে গেটওয়ের লাইভ ব্যালেন্স সিঙ্ক করে এবং ব্যর্থ নম্বরগুলোর তালিকা ফেরত দেয়
     *
     * @param array<int, string|array{phone?:string,student_id?:int|null}> $recipients
     * @param array{deduplicate?:bool,purpose?:string,sent_by?:string} $options
     * @return array{sent:int,failed:int,invalid_skipped:int,duplicate_merged:int,simulated:bool,reasons:array<int,string>,failed_phones:array<int,string>}
     */
    function send_sms_bulk(PDO $pdo, array $recipients, string $message, array $options = []): array
    {
        @set_time_limit(300);

        $deduplicate = array_key_exists('deduplicate', $options) ? (bool) $options['deduplicate'] : true;
        $purpose     = trim((string) ($options['purpose'] ?? 'bulk_sms')) ?: 'bulk_sms';
        $sent_by     = trim((string) ($options['sent_by'] ?? ''));
        if ($sent_by === '') {
            $sent_by = (string) ($_SESSION['admin_user'] ?? ($_SESSION['username'] ?? 'admin'));
        }
        $message = trim($message);

        $invalid_skipped  = 0;
        $duplicate_merged = 0;
        $seen_phones      = [];
        $queue            = [];

        foreach ($recipients as $rec) {
            $rawPhone = is_array($rec) ? (string) ($rec['phone'] ?? '') : (string) $rec;
            $stuId    = (is_array($rec) && !empty($rec['student_id'])) ? (int) $rec['student_id'] : null;
            $norm     = sms_normalize_bd_phone($rawPhone);
            if ($norm === '') {
                $invalid_skipped++;
                continue;
            }
            if ($deduplicate && isset($seen_phones[$norm])) {
                $duplicate_merged++;
                continue;
            }
            $seen_phones[$norm] = true;
            $queue[] = ['phone' => $norm, 'student_id' => $stuId];
        }

        if ($message === '') {
            return [
                'sent'             => 0,
                'failed'           => count($queue),
                'invalid_skipped'  => $invalid_skipped,
                'duplicate_merged' => $duplicate_merged,
                'simulated'        => false,
                'reasons'          => ['ফাঁকা মেসেজ পাঠানো যাবে না।'],
                'failed_phones'    => array_column($queue, 'phone'),
            ];
        }

        if (!$queue) {
            return [
                'sent'             => 0,
                'failed'           => 0,
                'invalid_skipped'  => $invalid_skipped,
                'duplicate_merged' => $duplicate_merged,
                'simulated'        => false,
                'reasons'          => ['পাঠানোর মতো কোনো বৈধ মোবাইল নম্বর পাওয়া যায়নি।'],
                'failed_phones'    => [],
            ];
        }

        if (sms_integrations_disabled()) {
            foreach ($queue as $item) {
                sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, true, 'DEMO: SMS simulated.', $sent_by);
            }
            return [
                'sent'             => count($queue),
                'failed'           => 0,
                'invalid_skipped'  => $invalid_skipped,
                'duplicate_merged' => $duplicate_merged,
                'simulated'        => true,
                'reasons'          => [],
                'failed_phones'    => [],
            ];
        }

        $gw = sms_get_gateway_settings($pdo);
        if (!$gw['enabled'] || $gw['url'] === '') {
            $errReason = !$gw['enabled']
                ? 'SMS Settings পেজে SMS Gateway সচল (Enable) করা নেই।'
                : 'SMS গেটওয়ে এখনো কনফিগার করা হয়নি — SMS Settings পেজ থেকে API URL বসান।';
            return [
                'sent'             => 0,
                'failed'           => count($queue),
                'invalid_skipped'  => $invalid_skipped,
                'duplicate_merged' => $duplicate_merged,
                'simulated'        => false,
                'reasons'          => [$errReason],
                'failed_phones'    => array_column($queue, 'phone'),
            ];
        }

        $urlLower = strtolower($gw['url'] . ' ' . $gw['provider']);
        $supportsCsvBatch = str_contains($urlLower, 'greenweb.com.bd')
            || str_contains($urlLower, 'bdbulksms.net')
            || str_contains($urlLower, 'bulksmsbd')
            || str_contains($urlLower, 'sms.net.bd')
            || strtolower($gw['provider']) === 'greenweb';

        $sent          = 0;
        $failed        = 0;
        $reasons       = [];
        $failed_phones = [];

        if ($supportsCsvBatch && count($queue) > 1) {
            $chunks = array_chunk($queue, 30);
            $fatalReason = null;

            foreach ($chunks as $chunk) {
                if ($fatalReason !== null) {
                    foreach ($chunk as $item) {
                        $failed++;
                        $failed_phones[] = $item['phone'];
                        sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, false, $fatalReason, $sent_by);
                    }
                    continue;
                }

                $csvPhones = implode(',', array_column($chunk, 'phone'));
                $httpRes   = sms_dispatch_gateway_payload($gw, $csvPhones, $message, 25);

                if (!$httpRes['ok']) {
                    $errTxt = 'গেটওয়ে সংযোগ ত্রুটি: ' . ($httpRes['error'] ?: 'SMS API রেসপন্স করেনি।');
                    $reasons[] = $errTxt;
                    $fatalReason = $errTxt;
                    foreach ($chunk as $item) {
                        $failed++;
                        $failed_phones[] = $item['phone'];
                        sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, false, $errTxt, $sent_by);
                    }
                    continue;
                }

                // GreenWeb ?json রেসপন্স অ্যারে হলে প্রতি নম্বরের আলাদা স্ট্যাটাস পার্স করা
                $decoded = json_decode(trim($httpRes['body']), true);
                if ($httpRes['http_code'] < 300 && is_array($decoded) && isset($decoded[0]) && is_array($decoded[0]) && isset($decoded[0]['status'])) {
                    $perPhoneMap = [];
                    foreach ($decoded as $dItem) {
                        if (!is_array($dItem)) { continue; }
                        $dTo = sms_normalize_bd_phone((string) ($dItem['to'] ?? ''));
                        $dSt = strtoupper(trim((string) ($dItem['status'] ?? '')));
                        $dMsg = trim((string) ($dItem['statusmsg'] ?? $dItem['status'] ?? ''));
                        if ($dTo !== '') {
                            $perPhoneMap[$dTo] = ['ok' => ($dSt === 'SENT' || $dSt === 'OK' || $dSt === 'SUCCESS'), 'msg' => $dMsg];
                        }
                    }
                    if ($perPhoneMap) {
                        foreach ($chunk as $item) {
                            $pInfo = $perPhoneMap[$item['phone']] ?? null;
                            if ($pInfo !== null) {
                                if ($pInfo['ok']) {
                                    $sent++;
                                    sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, true, $pInfo['msg'] ?: 'SENT', $sent_by);
                                } else {
                                    $failed++;
                                    $failed_phones[] = $item['phone'];
                                    $rTxt = 'গেটওয়ে এরর — ' . ($pInfo['msg'] ?: 'FAILED');
                                    $reasons[] = $rTxt;
                                    sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, false, $rTxt, $sent_by);
                                    if (sms_is_account_fatal_error($rTxt)) {
                                        $fatalReason = $rTxt;
                                    }
                                }
                            } else {
                                $sent++;
                                sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, true, $httpRes['body'], $sent_by);
                            }
                        }
                        continue;
                    }
                }

                [$ok, $reason] = sms_interpret_response($httpRes['body'], $httpRes['http_code']);
                if ($ok) {
                    foreach ($chunk as $item) {
                        $sent++;
                        sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, true, $httpRes['body'], $sent_by);
                    }
                } else {
                    // আংশিক ব্যালেন্স থাকলে (যেমন ৩০ জনের খরচ ৬৪.৮০ টাকা কিন্তু ব্যালেন্স ৩৯.৬০ টাকা আছে -> ১৮ জনকে পাঠানো সম্ভব)
                    $affordable = sms_calc_affordable_subbatch($reason, count($chunk));
                    if ($affordable > 0) {
                        $subSend = array_slice($chunk, 0, $affordable);
                        $subRest = array_slice($chunk, $affordable);
                        $subCsv  = implode(',', array_column($subSend, 'phone'));
                        $subHttp = sms_dispatch_gateway_payload($gw, $subCsv, $message, 25);
                        if ($subHttp['ok']) {
                            [$subOk, ] = sms_interpret_response($subHttp['body'], $subHttp['http_code']);
                            if ($subOk) {
                                foreach ($subSend as $item) {
                                    $sent++;
                                    sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, true, $subHttp['body'], $sent_by);
                                }
                                $errTxt = 'গেটওয়ে এরর — ' . $reason;
                                $reasons[] = $errTxt;
                                $fatalReason = $errTxt;
                                foreach ($subRest as $item) {
                                    $failed++;
                                    $failed_phones[] = $item['phone'];
                                    sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, false, $errTxt, $sent_by);
                                }
                                continue;
                            }
                        }
                    }

                    $errTxt = 'গেটওয়ে এরর — ' . $reason;
                    $reasons[] = $errTxt;
                    if (sms_is_account_fatal_error($reason)) {
                        $fatalReason = $errTxt;
                    }
                    foreach ($chunk as $item) {
                        $failed++;
                        $failed_phones[] = $item['phone'];
                        sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, false, $errTxt, $sent_by);
                    }
                }
            }
        } else {
            $fatalReason = null;
            foreach ($queue as $item) {
                if ($fatalReason !== null) {
                    $failed++;
                    $failed_phones[] = $item['phone'];
                    sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, false, $fatalReason, $sent_by);
                    continue;
                }
                $res = send_sms($pdo, $item['phone'], $message);
                $ok  = !empty($res['success']);
                $respTxt = trim((string) ($res['response'] ?? ''));
                sms_record_log($pdo, $item['student_id'], $item['phone'], $purpose, $message, $ok, $respTxt, $sent_by);
                if ($ok) {
                    $sent++;
                } else {
                    $failed++;
                    $failed_phones[] = $item['phone'];
                    if ($respTxt !== '') {
                        $reasons[] = $respTxt;
                        if (sms_is_account_fatal_error($respTxt)) {
                            $fatalReason = $respTxt;
                        }
                    }
                }
            }
        }

        // পাঠানো বা ব্যালেন্স পরিবর্তন হলে সাথে সাথেই গেটওয়ের লাইভ ব্যালেন্স সিঙ্ক করে নেওয়া
        if ($sent > 0 || $failed > 0) {
            try {
                sms_check_balance($pdo);
            } catch (Throwable $e) {
            }
        }

        return [
            'sent'             => $sent,
            'failed'           => $failed,
            'invalid_skipped'  => $invalid_skipped,
            'duplicate_merged' => $duplicate_merged,
            'simulated'        => false,
            'reasons'          => array_values(array_unique($reasons)),
            'failed_phones'    => array_values(array_unique($failed_phones)),
        ];
    }
}

/**
 * SMS টেমপ্লেটের {PLACEHOLDER} গুলো আসল ডেটা দিয়ে রিপ্লেস করা।
 */
function sms_apply_template(string $template, array $data): string
{
    $search  = array_map(fn($k) => '{' . $k . '}', array_keys($data));
    $replace = array_values($data);
    return str_replace($search, $replace, $template);
}

/**
 * মাস-বছর স্ট্রিং (MM-YYYY যেমন 01-2027 অথবা HTML month ইনপুট YYYY-MM যেমন 2027-01) কে
 * GreenWeb g_api.php-এর স্ট্যান্ডার্ড MM-YYYY ফরম্যাটে নরমালাইজ করে।
 */
function sms_normalize_month_year(?string $raw): ?string
{
    $s = trim((string) ($raw ?? ''));
    if ($s === '') {
        return null;
    }
    if (preg_match('/^(0[1-9]|1[0-2])-(\d{4})$/', $s, $m)) {
        return $m[1] . '-' . $m[2];
    }
    if (preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $s, $m)) {
        return $m[2] . '-' . $m[1];
    }
    return null;
}

/**
 * sms_settings row থেকে ডিক্রিপ্ট করা API Token বের করে (অথবা URL-এ হার্ডকোডেড token=... থাকলে সেটি উদ্ধার করে)।
 */
function sms_extract_token_from_row(array $row): string
{
    $tok = trim((string) erp_secret_decrypt($row['api_token'] ?? ''));
    if (strlen($tok) > 2 && str_starts_with($tok, '{') && str_ends_with($tok, '}')) {
        $tok = trim(substr($tok, 1, -1));
    }
    if ($tok !== '') {
        return $tok;
    }
    foreach (['balance_api_url', 'api_url'] as $urlField) {
        $u = trim((string) ($row[$urlField] ?? ''));
        if ($u !== '' && preg_match('/[?&](?:token|api_key|apikey|key)=(?!\{[a-z_]+\})([^&#\s]+)/i', $u, $m)) {
            return trim(rawurldecode($m[1]));
        }
    }
    return '';
}

/**
 * গেটওয়েটি GreenWeb / BDBulkSMS কিনা শনাক্ত করা।
 */
function sms_is_greenweb_gateway(array $row): bool
{
    $prov = strtolower(trim((string) ($row['api_provider'] ?? '')));
    $urls = strtolower(trim((string) ($row['api_url'] ?? '')) . ' ' . trim((string) ($row['balance_api_url'] ?? '')));
    if (str_contains($urls, 'bdbulksms.net') || str_contains($urls, 'greenweb.com.bd')) {
        return true;
    }
    if ($prov === 'greenweb') {
        // যদি অন্য কোনো নন-GreenWeb ডোমেইন স্পষ্টভাবে সেট করা না থাকে
        if ($urls === '' || (!str_contains($urls, 'bulksmsbd') && !str_contains($urls, 'hostmybd') && !str_contains($urls, 'sms.net.bd'))) {
            return true;
        }
    }
    return false;
}

/**
 * GreenWeb / BDBulkSMS হলে স্বয়ংক্রিয়ভাবে সব একত্রে JSON স্ট্যাটাস URL তৈরি করে:
 * https://api.bdbulksms.net/g_api.php?token={token}&balance&expiry&rate&tokensms&totalsms&monthlysms&tokenmonthlysms&json
 * (নির্দিষ্ট মাস দিলে &monthlysms=MM-YYYY&tokenmonthlysms=MM-YYYY যোগ করে)।
 * অন্য গেটওয়ে হলে সেভ করা balance_api_url টেমপ্লেট ফিল করে রিটার্ন করে।
 */
function sms_build_balance_stats_url(array $row, ?string $monthYear = null): string
{
    $tok       = sms_extract_token_from_row($row);
    $balUrl    = trim((string) ($row['balance_api_url'] ?? ''));
    $apiUrl    = trim((string) ($row['api_url'] ?? ''));
    $normMonth = sms_normalize_month_year($monthYear);
    $isGw      = sms_is_greenweb_gateway($row);

    if ($isGw && ($balUrl === '' || stripos($balUrl, 'g_api.php') !== false)) {
        if ($tok === '') {
            return '';
        }
        $base = 'https://api.bdbulksms.net/g_api.php';
        if ($balUrl !== '' && preg_match('~^(https?://[^/?#]+/g_api\.php)~i', $balUrl, $m)) {
            $base = $m[1];
            if (stripos($base, 'http://api.bdbulksms.net/') === 0) {
                $base = 'https://' . substr($base, 7);
            }
        } elseif ($balUrl === '' && stripos($apiUrl, 'greenweb.com.bd') !== false && stripos($apiUrl, 'bdbulksms.net') === false) {
            $scheme = stripos($apiUrl, 'http://') === 0 ? 'http' : 'https';
            $base = $scheme . '://api.greenweb.com.bd/g_api.php';
        }
        $mSuffix = $normMonth !== null ? ('=' . rawurlencode($normMonth)) : '';
        return $base
            . '?token=' . rawurlencode($tok)
            . '&balance&expiry&rate&tokensms&totalsms'
            . '&monthlysms' . $mSuffix
            . '&tokenmonthlysms' . $mSuffix
            . '&json';
    }

    if ($balUrl === '') {
        return '';
    }

    return strtr($balUrl, [
        '{token}'     => rawurlencode($tok),
        '{api_key}'   => rawurlencode($tok),
        '{apikey}'    => rawurlencode($tok),
        '{key}'       => rawurlencode($tok),
        '{user}'      => rawurlencode((string) ($row['api_user'] ?? '')),
        '{sender_id}' => rawurlencode((string) ($row['api_sender_id'] ?? '')),
        '{senderid}'  => rawurlencode((string) ($row['api_sender_id'] ?? '')),
    ]);
}

/**
 * সংখ্যা স্ট্রিং (যেমন "104.40", "1,250", "0.36 BDT") থেকে নিরাপদ float বের করে।
 */
function sms_parse_numeric_metric(mixed $val): ?float
{
    if (is_int($val) || is_float($val)) {
        return (float) $val;
    }
    $clean = str_replace(',', '', trim((string) ($val ?? '')));
    if ($clean === '') {
        return null;
    }
    if (is_numeric($clean)) {
        return (float) $clean;
    }
    if (preg_match('/-?\d+(?:\.\d+)?/', $clean, $m)) {
        return (float) $m[0];
    }
    return null;
}

/**
 * GreenWeb / BDBulkSMS g_api.php (JSON array বা টেক্সট) এবং অন্যান্য গেটওয়ের ব্যালেন্স/স্ট্যাটাস রেসপন্স পার্স করে।
 *
 * @return array{
 *   success:bool,
 *   balance:?int,
 *   balance_taka:?float,
 *   rate:?float,
 *   expiry:?string,
 *   tokensms:?int,
 *   totalsms:?int,
 *   monthlysms:?int,
 *   tokenmonthlysms:?int,
 *   response:string
 * }
 */
function sms_parse_g_api_response(string $resp, int $httpCode = 200): array
{
    $empty = [
        'success'         => false,
        'balance'         => null,
        'balance_taka'    => null,
        'rate'            => null,
        'expiry'          => null,
        'tokensms'        => null,
        'totalsms'        => null,
        'monthlysms'      => null,
        'tokenmonthlysms' => null,
        'response'        => '',
    ];

    $trimmed = trim($resp);
    if ($httpCode >= 400) {
        $empty['response'] = 'Balance API HTTP ' . $httpCode . ' দিয়েছে।';
        return $empty;
    }
    if ($trimmed === '') {
        $empty['response'] = 'Balance API ফাঁকা উত্তর দিয়েছে।';
        return $empty;
    }
    if (preg_match('/^\s*error\s*:/i', $trimmed) || preg_match('/invalid\s+token/i', $trimmed)) {
        $empty['response'] = 'গেটওয়ে এরর দিয়েছেঃ ' . mb_substr(preg_replace('/\s+/', ' ', strip_tags($trimmed)) ?: $trimmed, 0, 180);
        return $empty;
    }

    $decoded = json_decode($trimmed, true);
    $map = [];
    if (is_array($decoded)) {
        $items = (isset($decoded[0]) && is_array($decoded[0])) ? $decoded : [$decoded];
        foreach ($items as $item) {
            if (!is_array($item)) { continue; }
            if (isset($item['status']) && strtoupper((string) $item['status']) === 'FAILED') {
                $msg = (string) ($item['statusmsg'] ?? $item['status']);
                $empty['response'] = 'গেটওয়ে এরর দিয়েছেঃ ' . $msg . ' — Token ফিল্ডে অতিরিক্ত { } ব্র্যাকেট বা স্পেস আছে কিনা চেক করুন।';
                return $empty;
            }
            if (isset($item['error']) && $item['error'] !== false && $item['error'] !== 0 && $item['error'] !== '0' && trim((string) $item['error']) !== '') {
                $empty['response'] = 'গেটওয়ে এরর দিয়েছেঃ ' . trim((string) $item['error']);
                return $empty;
            }
            if (isset($item['action']) && array_key_exists('response', $item)) {
                $actKey = strtolower(trim((string) $item['action']));
                $map[$actKey] = $item['response'];
            }
            foreach (['balance', 'rate', 'credit', 'remaining', 'sms_balance', 'expiry', 'expire', 'tokensms', 'totalsms', 'monthlysms', 'tokenmonthlysms'] as $key) {
                if (array_key_exists($key, $item)) {
                    $map[$key] = $item[$key];
                }
            }
        }
    }

    $balance_taka = null;
    foreach (['balance', 'credit', 'remaining', 'sms_balance'] as $key) {
        if (isset($map[$key])) {
            $num = sms_parse_numeric_metric($map[$key]);
            if ($num !== null) {
                $balance_taka = $num;
                break;
            }
        }
    }

    $rate            = isset($map['rate']) ? sms_parse_numeric_metric($map['rate']) : null;
    $expiry          = null;
    $tokensms        = null;
    $totalsms        = null;
    $monthlysms      = null;
    $tokenmonthlysms = null;

    foreach ($map as $k => $v) {
        if ($expiry === null && ($k === 'expiry' || $k === 'expire' || str_contains($k, 'expir'))) {
            $expStr = trim(preg_replace('/\s+/', ' ', strip_tags((string) $v)) ?? '');
            if ($expStr !== '') {
                $expiry = mb_substr($expStr, 0, 120);
            }
        } elseif ($tokensms === null && ($k === 'tokensms' || $k === 'token_sms')) {
            $n = sms_parse_numeric_metric($v);
            if ($n !== null) { $tokensms = max(0, (int) round($n)); }
        } elseif ($totalsms === null && ($k === 'totalsms' || $k === 'total_sms')) {
            $n = sms_parse_numeric_metric($v);
            if ($n !== null) { $totalsms = max(0, (int) round($n)); }
        } elseif ($tokenmonthlysms === null && str_starts_with($k, 'tokenmonthlysms')) {
            $n = sms_parse_numeric_metric($v);
            if ($n !== null) { $tokenmonthlysms = max(0, (int) round($n)); }
        } elseif ($monthlysms === null && str_starts_with($k, 'monthlysms')) {
            $n = sms_parse_numeric_metric($v);
            if ($n !== null) { $monthlysms = max(0, (int) round($n)); }
        }
    }

    // JSON-এ কিছু না মিললে প্লেইন টেক্সট থেকে চেষ্টা (fallback)
    if ($balance_taka === null && preg_match('/balance["\']?\s*[:=]\s*["\']?(-?\d+(?:\.\d+)?)/i', $trimmed, $m)) {
        $balance_taka = (float) $m[1];
    }
    if ($balance_taka === null && preg_match('/^\s*(-?\d+(?:\.\d+)?)\s*(?:BDT|TK)?\s*$/i', $trimmed, $m)) {
        $balance_taka = (float) $m[1];
    }

    // যদি শুধু মাসভিত্তিক রিপোর্ট বা রেট/মেয়াদ কুয়েরি করা হয় এবং balance না থাকে, তবুও বৈধ মেট্রিক থাকলে সফল ধরা
    $hasOtherMetrics = ($rate !== null || $expiry !== null || $tokensms !== null || $totalsms !== null || $monthlysms !== null || $tokenmonthlysms !== null);
    if ($balance_taka === null && !$hasOtherMetrics) {
        $empty['response'] = 'রেসপন্স থেকে ব্যালেন্স সংখ্যা বোঝা যায়নি।';
        return $empty;
    }
    if ($balance_taka !== null && ($balance_taka < -1000000 || $balance_taka > 100000000)) {
        $empty['response'] = 'রেসপন্স থেকে পাওয়া মান বাস্তবসম্মত মনে হচ্ছে না।';
        return $empty;
    }

    $sms_count = null;
    if ($balance_taka !== null) {
        // IEEE-754 float drift প্রতিরোধে +1e-6 যোগ করা হয়েছে (যেমন 39.599999999999913 / 0.36 যেন 109 না হয়ে ঠিক 110 SMS হয়)
        $sms_count = ($rate !== null && $rate > 0)
            ? max(0, (int) floor(($balance_taka + 1e-6) / $rate))
            : max(0, (int) round($balance_taka));
    }

    $parts = [];
    if ($balance_taka !== null) {
        $parts[] = 'টাকা ব্যালেন্সঃ ' . number_format($balance_taka, 2) . ' BDT';
    }
    if ($rate !== null && $rate > 0) {
        $parts[] = 'রেটঃ ' . rtrim(rtrim(number_format($rate, 4, '.', ''), '0'), '.') . ' BDT/SMS';
    }
    if ($sms_count !== null) {
        $parts[] = 'আনুমানিক বাকিঃ ' . number_format($sms_count) . ' SMS';
    }
    if ($expiry !== null) {
        $parts[] = 'মেয়াদঃ ' . $expiry;
    }

    return [
        'success'         => true,
        'balance'         => $sms_count,
        'balance_taka'    => $balance_taka !== null ? round($balance_taka, 2) : null,
        'rate'            => $rate,
        'expiry'          => $expiry,
        'tokensms'        => $tokensms,
        'totalsms'        => $totalsms,
        'monthlysms'      => $monthlysms,
        'tokenmonthlysms' => $tokenmonthlysms,
        'response'        => $parts ? implode(' · ', $parts) : 'স্ট্যাটাস আপডেট হয়েছে।',
    ];
}

/**
 * গেটওয়ের নিজস্ব "Balance & Stats Check" API কল করে বর্তমান SMS ব্যালেন্স, রেট, মেয়াদ ও মাসিক/মোট পাঠানো SMS বের করা।
 * GreenWeb / BDBulkSMS হলে এক কলেই সবগুলো তথ্য (balance, expiry, rate, tokensms, totalsms, monthlysms, tokenmonthlysms) আনে।
 *
 * @param ?string $monthYear নির্দিষ্ট মাসের হিসাব দেখতে চাইলে 'MM-YYYY' বা 'YYYY-MM' (যেমন '01-2027')
 */
function sms_check_balance(PDO $pdo, ?string $monthYear = null): array
{
    $normMonth = sms_normalize_month_year($monthYear);
    if (sms_integrations_disabled()) {
        return [
            'success'         => true,
            'simulated'       => true,
            'balance'         => 500,
            'balance_taka'    => 180.00,
            'rate'            => 0.36,
            'expiry'          => date('d-m-Y', strtotime('+30 days')),
            'tokensms'        => 120,
            'totalsms'        => 350,
            'monthlysms'      => 45,
            'tokenmonthlysms' => 45,
            'month_year'      => $normMonth ?? date('m-Y'),
            'response'        => 'DEMO: simulated balance',
        ];
    }

    sms_ensure_schema($pdo);
    $row = $pdo->query("SELECT api_provider, api_url, api_token, api_user, api_sender_id, balance_api_url, sms_rate FROM sms_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $final_url = sms_build_balance_stats_url($row, $normMonth);
    if ($final_url === '') {
        return [
            'success'  => false,
            'balance'  => null,
            'response' => 'Balance Check API URL বা API Token সেট করা নেই — SMS Settings > SMS Gateway Settings-এ বসান।',
        ];
    }

    $balRes = erp_safe_curl_exec($final_url, ['method' => 'GET', 'timeout' => 12]);
    if (!$balRes['ok']) {
        return [
            'success'  => false,
            'balance'  => null,
            'response' => 'Balance API সংযোগ ত্রুটি: ' . ($balRes['error'] ?: 'রেসপন্স করেনি।'),
        ];
    }

    $parsed = sms_parse_g_api_response((string) $balRes['body'], (int) ($balRes['http_code'] ?? 200));
    if (!$parsed['success']) {
        return $parsed;
    }

    // যদি কাস্টম URL-এ &rate না থাকায় এই কলে rate না আসে কিন্তু আগে sms_rate সেভ করা থাকে, তবে সেটি দিয়ে SMS সংখ্যা বের করা
    $effectiveRate = $parsed['rate'];
    if (($effectiveRate === null || $effectiveRate <= 0) && !empty($row['sms_rate']) && (float) $row['sms_rate'] > 0) {
        $effectiveRate = (float) $row['sms_rate'];
        if ($parsed['balance_taka'] !== null) {
            $parsed['balance'] = max(0, (int) floor(($parsed['balance_taka'] + 1e-6) / $effectiveRate));
        }
    }

    // ডাটাবেজে সর্বশেষ লাইভ ব্যালেন্স ও স্ট্যাটাস ক্যাশ করে রাখা
    $sets = ['balance_checked_at = NOW()'];
    $vals = [];
    if ($parsed['balance'] !== null) {
        $sets[] = 'sms_balance = ?';
        $vals[] = (int) $parsed['balance'];
    }
    if ($parsed['balance_taka'] !== null) {
        $sets[] = 'sms_balance_taka = ?';
        $vals[] = (float) $parsed['balance_taka'];
    }
    if ($effectiveRate !== null && $effectiveRate > 0) {
        $sets[] = 'sms_rate = ?';
        $vals[] = $effectiveRate;
    }
    if ($parsed['expiry'] !== null) {
        $sets[] = 'sms_expiry = ?';
        $vals[] = $parsed['expiry'];
    }
    if ($parsed['tokensms'] !== null) {
        $sets[] = 'sms_token_sent = ?';
        $vals[] = (int) $parsed['tokensms'];
    }
    if ($parsed['totalsms'] !== null) {
        $sets[] = 'sms_account_total_sent = ?';
        $vals[] = (int) $parsed['totalsms'];
    }
    $isCurrentMonthQuery = ($normMonth === null || $normMonth === date('m-Y'));
    if ($isCurrentMonthQuery) {
        if ($parsed['monthlysms'] !== null) {
            $sets[] = 'sms_account_monthly_sent = ?';
            $vals[] = (int) $parsed['monthlysms'];
        }
        if ($parsed['tokenmonthlysms'] !== null) {
            $sets[] = 'sms_token_monthly_sent = ?';
            $vals[] = (int) $parsed['tokenmonthlysms'];
        }
    }

    try {
        $pdo->prepare('UPDATE sms_settings SET ' . implode(', ', $sets) . ' WHERE id = 1')->execute($vals);
    } catch (Throwable $e) {
        error_log('sms_check_balance cache update failed: ' . $e->getMessage());
    }

    $parsed['month_year'] = $normMonth ?? date('m-Y');
    return $parsed;
}

/**
 * sms_settings টেবিলে সংরক্ষিত সর্বশেষ গেটওয়ে ব্যালেন্স ও g_api স্ট্যাটাস রিটার্ন করে।
 */
function sms_get_cached_stats(PDO $pdo): array
{
    sms_ensure_schema($pdo);
    $row = $pdo->query(
        "SELECT api_provider, api_url, api_token, balance_api_url, api_enabled,
                sms_balance, sms_balance_taka, sms_rate, sms_expiry,
                sms_token_sent, sms_account_total_sent, sms_account_monthly_sent, sms_token_monthly_sent,
                sms_buy, balance_checked_at
         FROM sms_settings WHERE id = 1"
    )->fetch(PDO::FETCH_ASSOC) ?: [];

    return [
        'is_greenweb'              => sms_is_greenweb_gateway($row),
        'can_check_live'           => sms_build_balance_stats_url($row) !== '',
        'api_enabled'              => !empty($row['api_enabled']),
        'sms_balance'              => (int) ($row['sms_balance'] ?? 0),
        'sms_balance_taka'         => (float) ($row['sms_balance_taka'] ?? 0.0),
        'sms_rate'                 => isset($row['sms_rate']) && $row['sms_rate'] !== null ? (float) $row['sms_rate'] : null,
        'sms_expiry'               => trim((string) ($row['sms_expiry'] ?? '')),
        'sms_token_sent'           => (int) ($row['sms_token_sent'] ?? 0),
        'sms_account_total_sent'   => (int) ($row['sms_account_total_sent'] ?? 0),
        'sms_account_monthly_sent' => (int) ($row['sms_account_monthly_sent'] ?? 0),
        'sms_token_monthly_sent'   => (int) ($row['sms_token_monthly_sent'] ?? 0),
        'sms_buy'                  => (int) ($row['sms_buy'] ?? 0),
        'balance_checked_at'       => $row['balance_checked_at'] ?? null,
    ];
}

/**
 * ক্যাশ পুরনো হলে (ডিফল্ট ৯০ সেকেন্ডের বেশি) বা $force=true দিলে গেটওয়ে থেকে লাইভ ব্যালেন্স ও সব g_api স্ট্যাটাস সিঙ্ক করে আনে।
 */
function sms_sync_live_balance(PDO $pdo, bool $force = false, int $ttlSeconds = 90, ?string $monthYear = null): array
{
    $stats = sms_get_cached_stats($pdo);
    $normMonth = sms_normalize_month_year($monthYear);
    $checkRes = null;
    $refreshed = false;

    if ($normMonth !== null) {
        $checkRes = sms_check_balance($pdo, $normMonth);
        $refreshed = !empty($checkRes['success']);
        $stats = sms_get_cached_stats($pdo);
        return [
            'stats'        => $stats,
            'refreshed'    => $refreshed,
            'month_query'  => $normMonth,
            'month_result' => $checkRes,
        ];
    }

    if (sms_integrations_disabled() || !$stats['can_check_live']) {
        return [
            'stats'        => $stats,
            'refreshed'    => false,
            'month_query'  => null,
            'month_result' => null,
        ];
    }

    $needsRefresh = $force;
    if (!$needsRefresh) {
        if (empty($stats['balance_checked_at'])) {
            $needsRefresh = true;
        } else {
            $checkedTs = strtotime((string) $stats['balance_checked_at']);
            if ($checkedTs === false || (time() - $checkedTs) >= max(10, $ttlSeconds)) {
                $needsRefresh = true;
            }
        }
    }

    if ($needsRefresh) {
        $checkRes = sms_check_balance($pdo);
        $refreshed = !empty($checkRes['success']);
        if ($refreshed) {
            $stats = sms_get_cached_stats($pdo);
        }
    }

    return [
        'stats'        => $stats,
        'refreshed'    => $refreshed,
        'check_result' => $checkRes,
        'month_query'  => null,
        'month_result' => null,
    ];
}

// প্রতিটা SMS ইভেন্টের আলাদা টেমপ্লেট (SMS Settings > SMS Template Settings)
require_once __DIR__ . '/sms_templates.php';
