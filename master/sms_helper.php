<?php
// ══════════════════════════════════════════════════════════════
// School SaaS — Master Panel — SMS Helper
// যেকোনো Bangladeshi SMS Gateway (BulkSMSBD, GreenWeb, Alpha SMS,
// ইত্যাদি) generic parameter mapping দিয়ে কনফিগার করা যায়
// (Settings > 📩 SMS Gateway ট্যাব থেকে)। sendSaasSMS() /
// smsSendDueReminder() / smsSendPaymentSuccess() call করলেই হবে।
// ══════════════════════════════════════════════════════════════

require_once __DIR__ . '/../config/http_security.php';

function saasSmsEnsureTables($pdo) {
    if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'saas_sms_tables')) {
        return;
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS saas_sms_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        tenant_id INT DEFAULT NULL,
        recipient VARCHAR(20) NOT NULL,
        message TEXT NOT NULL,
        type VARCHAR(50) DEFAULT 'manual',
        status ENUM('sent','failed','pending') DEFAULT 'pending',
        error_msg VARCHAR(255) DEFAULT NULL,
        created_by INT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    ensureSaasSettingsTable($pdo);
}

function getSaasSmsSetting($pdo, $key, $default = '') {
    try {
        ensureSaasSettingsTable($pdo);
        $s = $pdo->prepare("SELECT setting_value FROM saas_settings WHERE setting_key=?");
        $s->execute(['sms_' . $key]);
        $r = $s->fetchColumn();
        if ($r === false || $r === '') { return $default; }
        if ($key === 'api_key') { return (string) erp_secret_decrypt((string) $r); }
        return $r;
    } catch (Exception $e) { return $default; }
}

function saveSaasSmsSettings($pdo, array $values) {
    ensureSaasSettingsTable($pdo);
    foreach ($values as $key => $val) {
        $clean = trim((string) $val);
        if ($key === 'api_key') {
            if ($clean === '') { continue; }
            $clean = (string) erp_secret_encrypt($clean);
        }
        $pdo->prepare("INSERT INTO saas_settings (setting_key, setting_value) VALUES (?,?)
            ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")
            ->execute(['sms_' . $key, $clean]);
    }
}

// ── ফোন নাম্বার নরমালাইজ (01xxxxxxxxx → 8801xxxxxxxxx) ──────────
function saasNormalizePhone($phone) {
    $phone = preg_replace('/\D/', '', (string) $phone);
    if (strlen($phone) === 11 && substr($phone, 0, 2) === '01') return '88' . $phone;
    if (strlen($phone) === 13 && substr($phone, 0, 2) === '88') return $phone;
    return $phone;
}

// ── মূল SMS পাঠানোর ফাংশন — যেকোনো Gateway-এর জন্য জেনেরিক ─────
function sendSaasSMS($pdo, $phone, $message, $type = 'manual', $tenantId = null) {
    saasSmsEnsureTables($pdo);
    $phone = saasNormalizePhone($phone);

    $apiUrl      = getSaasSmsSetting($pdo, 'api_url');
    $apiKey      = getSaasSmsSetting($pdo, 'api_key');
    $senderId    = getSaasSmsSetting($pdo, 'sender_id');
    $phoneParam  = getSaasSmsSetting($pdo, 'param_phone', 'to');
    $msgParam    = getSaasSmsSetting($pdo, 'param_message', 'message');
    $apiKeyParam = getSaasSmsSetting($pdo, 'param_apikey', 'api_key');
    $senderParam = getSaasSmsSetting($pdo, 'param_sender', 'sender_id');
    $method      = strtoupper(getSaasSmsSetting($pdo, 'method', 'GET'));
    $successKw   = strtolower(getSaasSmsSetting($pdo, 'success_keyword', ''));
    $userId      = $_SESSION['master_user_id'] ?? null;
    $status      = 'failed';
    $errorMsg    = null;
    $response    = '';

    if (empty($apiUrl) || empty($apiKey)) {
        $pdo->prepare("INSERT INTO saas_sms_logs (tenant_id,recipient,message,type,status,error_msg,created_by) VALUES (?,?,?,?,?,?,?)")
            ->execute([$tenantId, $phone, $message, $type, 'pending', 'Gateway কনফিগার করা নেই', $userId]);
        return ['success' => false, 'error' => 'SMS Gateway কনফিগার করা নেই (Settings > SMS Gateway)'];
    }

    $params = [$apiKeyParam => $apiKey, $phoneParam => $phone, $msgParam => $message];
    if (!empty($senderId) && !empty($senderParam)) $params[$senderParam] = $senderId;

    try {
        $targetUrl = ($method === 'POST')
            ? $apiUrl
            : ($apiUrl . (str_contains($apiUrl, '?') ? '&' : '?') . http_build_query($params));
        [$ch, $ssrfErr] = erp_safe_curl_init($targetUrl, 15);
        if (!$ch) {
            $errorMsg = 'অবৈধ Gateway URL: ' . ($ssrfErr ?: 'blocked');
        } else {
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            }
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $curlErr  = curl_error($ch);
            curl_close($ch);

            if ($curlErr) {
                $errorMsg = 'cURL Error: ' . $curlErr;
            } elseif ($httpCode >= 200 && $httpCode < 300) {
                if (empty($successKw) || stripos((string) $response, $successKw) !== false) {
                    $status = 'sent';
                } else {
                    $errorMsg = 'Gateway প্রত্যাশিত success keyword দেয়নি।';
                }
            } else {
                $errorMsg = 'Gateway HTTP ' . $httpCode . ' ত্রুটি দিয়েছে।';
            }
        }
    } catch (Exception $e) {
        $errorMsg = $e->getMessage();
    }

    $pdo->prepare("INSERT INTO saas_sms_logs (tenant_id,recipient,message,type,status,error_msg,created_by) VALUES (?,?,?,?,?,?,?)")
        ->execute([$tenantId, $phone, $message, $type, $status, $errorMsg, $userId]);

    return ['success' => $status === 'sent', 'status' => $status, 'error' => $errorMsg];
}

// ── বকেয়া বিল রিমাইন্ডার — subscription_ends_at এর কাছাকাছি tenant-দের জন্য ──
function smsSendDueReminder($pdo, $tenantId) {
    $t = $pdo->prepare("SELECT * FROM tenants WHERE id=?");
    $t->execute([$tenantId]);
    $tenant = $t->fetch();
    if (!$tenant) return ['success' => false, 'error' => 'Tenant পাওয়া যায়নি'];
    if (empty($tenant['contact_phone'])) return ['success' => false, 'error' => 'যোগাযোগের ফোন নম্বর নেই'];

    $msg = "প্রিয় {$tenant['contact_name']}, আপনার \"{$tenant['school_name']}\" প্যানেলের মেয়াদ "
        . ($tenant['subscription_ends_at'] ?: $tenant['trial_ends_at']) . " তারিখে শেষ হচ্ছে। সময়মতো রিনিউ করুন, ধন্যবাদ।";

    return sendSaasSMS($pdo, $tenant['contact_phone'], $msg, 'due_reminder', $tenantId);
}

// ── পেমেন্ট সফল হওয়ার SMS — billing.php থেকে approve হলে অটো কল হয় ──
function smsSendPaymentSuccess($pdo, $tenantId, $amount = 0) {
    $t = $pdo->prepare("SELECT * FROM tenants WHERE id=?");
    $t->execute([$tenantId]);
    $tenant = $t->fetch();
    if (!$tenant) return ['success' => false, 'error' => 'Tenant পাওয়া যায়নি'];
    if (empty($tenant['contact_phone'])) return ['success' => false, 'error' => 'যোগাযোগের ফোন নম্বর নেই'];

    $msg = "প্রিয় {$tenant['contact_name']}, আপনার \"{$tenant['school_name']}\" এর ৳" . number_format($amount, 0)
        . " পেমেন্ট সফলভাবে গৃহীত হয়েছে। নতুন মেয়াদ: {$tenant['subscription_ends_at']}। ধন্যবাদ।";

    return sendSaasSMS($pdo, $tenant['contact_phone'], $msg, 'payment_success', $tenantId);
}
