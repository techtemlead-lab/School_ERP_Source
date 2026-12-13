<?php
declare(strict_types=1);

function api_json(array $payload, int $status = 200): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    if (!isset($payload['meta'])) {
        $payload['meta'] = ['server_time' => date(DATE_ATOM)];
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit();
}

function api_ok(mixed $data = [], string $message = 'OK', int $status = 200): never
{
    api_json([
        'success' => true,
        'message' => $message,
        'data' => $data,
    ], $status);
}

function api_err(string $message, int $status = 400, string $errorCode = 'BAD_REQUEST', array $extra = []): never
{
    api_json(array_merge([
        'success' => false,
        'error_code' => $errorCode,
        'message' => $message,
        'data' => null,
    ], $extra), $status);
}

function api_read_json_body(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $raw = file_get_contents('php://input');
    if (is_string($raw) && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            $cached = $decoded;
            return $cached;
        }
    }
    $cached = is_array($_POST) ? $_POST : [];
    return $cached;
}

function api_base_url(): string
{
    $scheme = erp_https() ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? erp_host());
    return $scheme . '://' . $host;
}

function api_abs_url(?string $relPath): ?string
{
    $p = trim((string) ($relPath ?? ''));
    if ($p === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $p)) {
        return $p;
    }
    $clean = ltrim(str_replace('\\', '/', $p), '/');
    return api_base_url() . '/' . $clean;
}

function api_str_or_null(mixed $v): ?string
{
    if ($v === null) {
        return null;
    }
    $s = trim((string) $v);
    return $s === '' ? null : $s;
}
