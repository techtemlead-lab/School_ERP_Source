<?php
declare(strict_types=1);

/**
 * config/fcm_helper.php
 * -----------------------------------------------------------
 * Firebase Cloud Messaging (FCM HTTP v1) push notification sender.
 * Gracefully no-ops if FCM_PROJECT_ID / FCM_SERVICE_ACCOUNT_JSON are not set.
 */

if (!function_exists('erp_fcm_access_token')) {
    function erp_fcm_access_token(array $sa): ?string
    {
        static $cachedToken = null;
        static $cachedExp = 0;

        if ($cachedToken !== null && time() < $cachedExp - 60) {
            return $cachedToken;
        }
        $clientEmail = (string) ($sa['client_email'] ?? '');
        $privateKey = (string) ($sa['private_key'] ?? '');
        $tokenUri = (string) ($sa['token_uri'] ?? 'https://oauth2.googleapis.com/token');
        if ($clientEmail === '' || $privateKey === '') {
            return null;
        }

        $now = time();
        $b64 = static fn(string $raw): string => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $header = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64((string) json_encode([
            'iss' => $clientEmail,
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $tokenUri,
            'iat' => $now,
            'exp' => $now + 3600,
        ]));
        $signingInput = $header . '.' . $claims;
        $sig = '';
        if (!@openssl_sign($signingInput, $sig, $privateKey, OPENSSL_ALGO_SHA256)) {
            return null;
        }
        $jwt = $signingInput . '.' . $b64($sig);

        $ch = curl_init($tokenUri);
        if (!$ch) {
            return null;
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($res === false || $code < 200 || $code >= 300) {
            return null;
        }
        $json = json_decode((string) $res, true);
        $token = is_array($json) ? (string) ($json['access_token'] ?? '') : '';
        if ($token === '') {
            return null;
        }
        $cachedToken = $token;
        $cachedExp = $now + (int) ($json['expires_in'] ?? 3600);
        return $cachedToken;
    }
}

if (!function_exists('erp_fcm_notify_users')) {
    function erp_fcm_notify_users(
        PDO $pdo,
        string $portal,
        array $userIds,
        string $title,
        string $body,
        array $data = []
    ): void {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            fn(int $v): bool => $portal === 'admin' ? $v >= 0 : $v > 0
        )));
        if (!$userIds) {
            return;
        }
        if (function_exists('erp_is_demo') && (erp_is_demo() || erp_env('ERP_INTEGRATIONS_ENABLED', '1') === '0')) {
            return;
        }

        $projectId = trim((string) (function_exists('erp_env') ? erp_env('FCM_PROJECT_ID', '') : ''));
        $saRaw = trim((string) (function_exists('erp_env') ? erp_env('FCM_SERVICE_ACCOUNT_JSON', '') : ''));
        if ($projectId === '' || $saRaw === '') {
            return;
        }

        $sa = str_starts_with($saRaw, '{') ? json_decode($saRaw, true) : (is_file($saRaw) ? json_decode((string) file_get_contents($saRaw), true) : null);
        if (!is_array($sa)) {
            return;
        }

        try {
            $placeholders = implode(',', array_fill(0, count($userIds), '?'));
            $stmt = $pdo->prepare(
                "SELECT id, fcm_token FROM api_device_tokens WHERE portal = ? AND user_id IN ($placeholders)"
            );
            $stmt->execute(array_merge([$portal], $userIds));
            $tokens = $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return;
        }
        if (!$tokens) {
            return;
        }

        $accessToken = erp_fcm_access_token($sa);
        if (!$accessToken) {
            return;
        }

        $stringData = [];
        foreach ($data as $k => $v) {
            $stringData[(string) $k] = (string) $v;
        }
        $endpoint = 'https://fcm.googleapis.com/v1/projects/' . rawurlencode($projectId) . '/messages:send';
        $staleIds = [];

        foreach ($tokens as $row) {
            $fcmToken = (string) ($row['fcm_token'] ?? '');
            if ($fcmToken === '') {
                continue;
            }
            $payload = json_encode([
                'message' => [
                    'token' => $fcmToken,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    'data' => $stringData,
                    'android' => [
                        'priority' => 'HIGH',
                        'notification' => [
                            'channel_id' => (string) ($stringData['channel'] ?? 'erp_general'),
                        ],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            $ch = curl_init($endpoint);
            if (!$ch) {
                continue;
            }
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $accessToken,
                    'Content-Type: application/json; charset=UTF-8',
                ],
                CURLOPT_POSTFIELDS => $payload,
            ]);
            $res = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code === 404 || ($code === 400 && is_string($res) && str_contains($res, 'UNREGISTERED'))) {
                $staleIds[] = (int) $row['id'];
            }
        }

        if ($staleIds) {
            try {
                $in = implode(',', array_fill(0, count($staleIds), '?'));
                $pdo->prepare("DELETE FROM api_device_tokens WHERE id IN ($in)")->execute($staleIds);
            } catch (Throwable $e) {
            }
        }
    }
}
