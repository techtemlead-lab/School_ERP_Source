<?php
declare(strict_types=1);
require_once __DIR__ . '/runtime.php';

/**
 * config/http_security.php
 * -----------------------------------------------------------
 * Outbound SSRF protection, secret encryption at rest, and
 * canonical base URL resolution.
 */

if (!function_exists('erp_is_disallowed_ip')) {
    function erp_is_disallowed_ip(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return true;
        }
        // Standard private & reserved range check (10/8, 172.16/12, 192.168/16, 127/8, 169.254/16, ::1, etc.)
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return true;
        }
        // Extra explicit checks for CGNAT (100.64.0.0/10), IPv6 ULA/link-local/mapped IPv4
        if (str_contains($ip, ':')) {
            $bin = @inet_pton($ip);
            if ($bin === false) {
                return true;
            }
            $hex = bin2hex($bin);
            // ::1, ::, fe80::/10, fc00::/7
            if ($hex === str_repeat('0', 32) || $hex === str_repeat('0', 31) . '1') {
                return true;
            }
            $firstByte = hexdec(substr($hex, 0, 2));
            if (($firstByte & 0xfe) === 0xfc) { // fc00::/7 ULA
                return true;
            }
            if (substr($hex, 0, 3) === 'fe8' || substr($hex, 0, 3) === 'fe9' || substr($hex, 0, 3) === 'fea' || substr($hex, 0, 3) === 'feb') {
                return true;
            }
            // IPv4-mapped ::ffff:0:0/96
            if (str_starts_with($hex, str_repeat('0', 20) . 'ffff')) {
                $v4 = @inet_ntop(substr($bin, 12, 4));
                if ($v4 === false || erp_is_disallowed_ip($v4)) {
                    return true;
                }
            }
        } else {
            $long = ip2long($ip);
            if ($long === false) {
                return true;
            }
            $u = (int) sprintf('%u', $long);
            // 0.0.0.0/8, 100.64.0.0/10 (CGNAT)
            if (($u >= 0 && $u <= 16777215) || ($u >= 1681915904 && $u <= 1686110207)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('erp_validate_outbound_url')) {
    function erp_validate_outbound_url(string $url, array $schemes = ['https', 'http'], ?array $hostSuffixes = null): array
    {
        $url = trim($url);
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return ['ok' => false, 'url' => '', 'host' => '', 'port' => 0, 'ips' => [], 'error' => 'Invalid outbound URL.'];
        }
        $parts = @parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return ['ok' => false, 'url' => '', 'host' => '', 'port' => 0, 'ips' => [], 'error' => 'Malformed outbound URL.'];
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return ['ok' => false, 'url' => '', 'host' => '', 'port' => 0, 'ips' => [], 'error' => 'Credentials in URL are not allowed.'];
        }
        $scheme = strtolower((string) $parts['scheme']);
        $allowedSchemes = array_map('strtolower', $schemes);
        if (!in_array($scheme, $allowedSchemes, true)) {
            return ['ok' => false, 'url' => '', 'host' => '', 'port' => 0, 'ips' => [], 'error' => 'Disallowed URL scheme.'];
        }

        $host = strtolower(rtrim(trim((string) $parts['host'], '[]'), '.'));
        if ($host === '') {
            return ['ok' => false, 'url' => '', 'host' => '', 'port' => 0, 'ips' => [], 'error' => 'Missing URL host.'];
        }

        if ($hostSuffixes !== null && !empty($hostSuffixes)) {
            $matched = false;
            foreach ($hostSuffixes as $suf) {
                $suf = strtolower(ltrim(trim((string) $suf), '.'));
                if ($suf !== '' && ($host === $suf || str_ends_with($host, '.' . $suf))) {
                    $matched = true;
                    break;
                }
            }
            if (!$matched) {
                return ['ok' => false, 'url' => '', 'host' => $host, 'port' => 0, 'ips' => [], 'error' => 'Disallowed destination host.'];
            }
        }

        $port = isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        if ($port < 1 || $port > 65535) {
            return ['ok' => false, 'url' => '', 'host' => $host, 'port' => 0, 'ips' => [], 'error' => 'Invalid port.'];
        }

        $allowLocal = erp_env('APP_ENV') === 'local' && erp_env('ERP_ALLOW_LOCAL_HTTP') === '1';
        $ips = [];
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips[] = $host;
        } else {
            $ipsV4 = [];
            $ipsV6 = [];
            if (function_exists('dns_get_record')) {
                $recs = @dns_get_record($host, DNS_A | DNS_AAAA);
                if (is_array($recs)) {
                    foreach ($recs as $r) {
                        if (!empty($r['ip'])) { $ipsV4[] = (string) $r['ip']; }
                        elseif (!empty($r['ipv6'])) { $ipsV6[] = (string) $r['ipv6']; }
                    }
                }
            }
            if (empty($ipsV4) && function_exists('gethostbynamel')) {
                $v4 = @gethostbynamel($host);
                if (is_array($v4)) {
                    $ipsV4 = array_merge($ipsV4, $v4);
                }
            }
            // Prefer IPv4 addresses ahead of IPv6 so IPv4-only Docker bridge networks never fail with unreachable AAAA endpoints
            $ips = array_values(array_unique(array_merge($ipsV4, $ipsV6)));
        }

        if (empty($ips)) {
            return ['ok' => false, 'url' => '', 'host' => $host, 'port' => $port, 'ips' => [], 'error' => 'Host could not be resolved.'];
        }
        if (!$allowLocal) {
            foreach ($ips as $ip) {
                if (erp_is_disallowed_ip($ip)) {
                    return ['ok' => false, 'url' => '', 'host' => $host, 'port' => $port, 'ips' => [], 'error' => 'Blocked private or reserved destination IP.'];
                }
            }
        }

        return ['ok' => true, 'url' => $url, 'host' => $host, 'port' => $port, 'ips' => $ips, 'error' => ''];
    }
}

if (!function_exists('erp_safe_curl_init')) {
    /**
     * Returns [CurlHandle|null, ?string $error].
     */
    function erp_safe_curl_init(string $url, int $timeout = 15, array $schemes = ['https', 'http'], ?array $hostSuffixes = null): array
    {
        $v = erp_validate_outbound_url($url, $schemes, $hostSuffixes);
        if (!$v['ok']) {
            return [null, $v['error']];
        }
        $ch = curl_init($v['url']);
        if (!$ch) {
            return [null, 'Failed to initialize HTTP client.'];
        }
        $allowedSchemes = array_map('strtolower', $schemes);
        $protoMask = 0;
        if (in_array('https', $allowedSchemes, true)) { $protoMask |= CURLPROTO_HTTPS; }
        if (in_array('http', $allowedSchemes, true)) { $protoMask |= CURLPROTO_HTTP; }
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => $protoMask ?: CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => min(5, max(1, $timeout)),
            CURLOPT_TIMEOUT        => max(1, $timeout),
        ];
        if (!filter_var($v['host'], FILTER_VALIDATE_IP) && !empty($v['ips'])) {
            $v4List = array_values(array_filter($v['ips'], static fn(string $ip): bool => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false));
            if (!empty($v4List)) {
                $opts[CURLOPT_RESOLVE] = [$v['host'] . ':' . $v['port'] . ':' . implode(',', $v4List)];
                if (defined('CURL_IPRESOLVE_V4')) {
                    $opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
                }
            } else {
                $formatted = array_map(static fn(string $ip): string => str_contains($ip, ':') ? ('[' . $ip . ']') : $ip, $v['ips']);
                $opts[CURLOPT_RESOLVE] = [$v['host'] . ':' . $v['port'] . ':' . implode(',', $formatted)];
            }
        }
        curl_setopt_array($ch, $opts);
        return [$ch, null];
    }
}

if (!function_exists('erp_resolve_redirect_url')) {
    function erp_resolve_redirect_url(string $baseUrl, string $location): string
    {
        $location = trim($location);
        if ($location === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $base = @parse_url($baseUrl);
        if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
            return '';
        }
        $origin = strtolower((string) $base['scheme']) . '://' . $base['host']
            . (isset($base['port']) ? ':' . (int) $base['port'] : '');
        if (str_starts_with($location, '//')) {
            return strtolower((string) $base['scheme']) . ':' . $location;
        }
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $basePath = (string) ($base['path'] ?? '/');
        $dir = preg_replace('#/[^/]*$#', '/', $basePath) ?: '/';
        return $origin . $dir . $location;
    }
}

if (!function_exists('erp_safe_curl_exec')) {
    /**
     * Executes an outbound HTTP(S) request while safely validating every redirect hop
     * against SSRF rules (allowing legitimate http:// -> https:// gateway redirects).
     *
     * @param array{method?:string,post_fields?:string|array<string,mixed>|null,headers?:array<int,string>,timeout?:int,max_redirects?:int,schemes?:array<int,string>,host_suffixes?:?array<int,string>} $options
     * @return array{ok:bool,body:string,http_code:int,error:string}
     */
    function erp_safe_curl_exec(string $url, array $options = []): array
    {
        $method       = strtoupper((string) ($options['method'] ?? 'GET')) === 'POST' ? 'POST' : 'GET';
        $postFields   = $options['post_fields'] ?? null;
        $headers      = $options['headers'] ?? [];
        $timeout      = (int) ($options['timeout'] ?? 12);
        $maxRedirects = max(0, min(5, (int) ($options['max_redirects'] ?? 3)));
        $schemes      = $options['schemes'] ?? ['https', 'http'];
        $hostSuffixes = $options['host_suffixes'] ?? null;

        $currentUrl = $url;
        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            [$ch, $ssrfErr] = erp_safe_curl_init($currentUrl, $timeout, $schemes, $hostSuffixes);
            if (!$ch) {
                return ['ok' => false, 'body' => '', 'http_code' => 0, 'error' => 'Invalid outbound URL: ' . ($ssrfErr ?: 'blocked')];
            }
            if ($headers) {
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            }
            if ($method === 'POST') {
                curl_setopt($ch, CURLOPT_POST, true);
                if ($postFields !== null) {
                    $encoded = is_array($postFields) ? http_build_query($postFields) : (string) $postFields;
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $encoded);
                }
            }

            $locationHdr = '';
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, static function ($curl, string $headerLine) use (&$locationHdr): int {
                if (stripos($headerLine, 'Location:') === 0) {
                    $locationHdr = trim(substr($headerLine, 9));
                }
                return strlen($headerLine);
            });

            $resp = curl_exec($ch);
            $err  = curl_error($ch);
            $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($resp === false) {
                return ['ok' => false, 'body' => '', 'http_code' => $http, 'error' => $err ?: 'HTTP request failed.'];
            }

            if (in_array($http, [301, 302, 303, 307, 308], true) && $locationHdr !== '' && $hop < $maxRedirects) {
                $nextUrl = erp_resolve_redirect_url($currentUrl, $locationHdr);
                if ($nextUrl === '') {
                    return ['ok' => false, 'body' => (string) $resp, 'http_code' => $http, 'error' => 'Invalid redirect Location header.'];
                }
                $oldParts = @parse_url($currentUrl) ?: [];
                $newParts = @parse_url($nextUrl) ?: [];
                $sameHostHttpUpgrade = ($method === 'POST')
                    && strtolower((string) ($oldParts['scheme'] ?? '')) === 'http'
                    && strtolower((string) ($newParts['scheme'] ?? '')) === 'https'
                    && strcasecmp((string) ($oldParts['host'] ?? ''), (string) ($newParts['host'] ?? '')) === 0;
                if ($http === 303 || (in_array($http, [301, 302], true) && !$sameHostHttpUpgrade)) {
                    $method = 'GET';
                    $postFields = null;
                }
                $currentUrl = $nextUrl;
                continue;
            }

            return ['ok' => true, 'body' => (string) $resp, 'http_code' => $http, 'error' => ''];
        }

        return ['ok' => false, 'body' => '', 'http_code' => 0, 'error' => 'Too many redirects.'];
    }
}

if (!function_exists('erp_secret_encrypt')) {
    function erp_secret_encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '' || str_starts_with($plain, 'enc:v1:')) {
            return $plain;
        }
        $rawKey = erp_env_nonempty('ERP_APP_KEY', '');
        if (strlen($rawKey) < 32 || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) {
            return $plain;
        }
        $key = hash('sha256', 'erp-secret-v1|' . $rawKey, true);
        $nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
        $cipher = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plain, '', $nonce, $key);
        return 'enc:v1:' . base64_encode($nonce . $cipher);
    }
}

if (!function_exists('erp_secret_decrypt')) {
    function erp_secret_decrypt(?string $stored): ?string
    {
        if ($stored === null || $stored === '' || !str_starts_with($stored, 'enc:v1:')) {
            return $stored;
        }
        $rawKey = erp_env_nonempty('ERP_APP_KEY', '');
        if (strlen($rawKey) < 32 || !function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) {
            return '';
        }
        $bin = base64_decode(substr($stored, 7), true);
        $nLen = SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES;
        if ($bin === false || strlen($bin) <= $nLen) {
            return '';
        }
        $key = hash('sha256', 'erp-secret-v1|' . $rawKey, true);
        $nonce = substr($bin, 0, $nLen);
        $cipher = substr($bin, $nLen);
        $plain = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt($cipher, '', $nonce, $key);
        return $plain === false ? '' : $plain;
    }
}

if (!function_exists('erp_canonical_base_url')) {
    function erp_canonical_base_url(string $suffix = ''): string
    {
        $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '' || !preg_match('/^[a-z0-9.-]+(?::\d{1,5})?$/i', $host)) {
            $host = erp_primary_host();
        }
        $scheme = erp_https() ? 'https' : 'http';
        $base = $scheme . '://' . $host;
        if ($suffix !== '') {
            $base .= '/' . ltrim($suffix, '/');
        }
        return $base;
    }
}
