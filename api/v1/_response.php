<?php
declare(strict_types=1);

function api_send_cors_headers(): void
{
    $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
    if ($origin === '') {
        return;
    }
    $allowed = false;
    if (in_array($origin, [
        'https://localhost',
        'http://localhost',
        'capacitor://localhost',
        'ionic://localhost',
        api_base_url(),
    ], true)) {
        $allowed = true;
    } elseif (preg_match('#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#i', $origin)) {
        $allowed = true;
    } elseif (
        $origin === 'null'
        && (
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'OPTIONS'
            || isset($_SERVER['HTTP_X_ERP_APP_CODE'])
            || isset($_SERVER['HTTP_X_ERP_TOKEN'])
            || isset($_SERVER['HTTP_AUTHORIZATION'])
        )
    ) {
        $allowed = true;
    }
    if (!$allowed) {
        return;
    }
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept, X-ERP-Token, X-ERP-App-Version, X-ERP-App-Code, X-Requested-With');
    header('Access-Control-Max-Age: 86400');
}

function api_json(array $payload, int $status = 200): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($status);
    api_send_cors_headers();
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

function api_photo_url(?string $relPath): ?string
{
    $p = trim((string) ($relPath ?? ''));
    if ($p === '') {
        return null;
    }
    if (preg_match('#^https?://#i', $p)) {
        if (str_ends_with(strtolower((string) parse_url($p, PHP_URL_PATH)), 'demo-avatar.svg')) {
            return null;
        }
        return $p;
    }
    $clean = str_replace('\\', '/', $p);
    $clean = preg_replace('#^(?:\.\.?/)+#', '', $clean) ?? $clean;
    $clean = ltrim($clean, '/');
    if ($clean === '' || str_ends_with(strtolower($clean), 'demo-avatar.svg')) {
        return null;
    }
    $diskPath = dirname(__DIR__, 2) . '/' . $clean;
    if (!is_file($diskPath)) {
        return null;
    }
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

/**
 * Extracts an uploaded file from either multipart $_FILES or JSON base64 fields
 * (`<field>_base64` + `<field>_name`). Validates size, extension, and optional image MIME.
 * Returns null if no file was supplied; calls api_err() on invalid uploads.
 */
function api_extract_upload(
    array $fieldNames,
    array $body,
    int $maxBytes,
    array $allowedExts,
    ?array $allowedImageMimes = null
): ?array {
    foreach ($fieldNames as $name) {
        if (isset($_FILES[$name]) && ($_FILES[$name]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $file = $_FILES[$name];
            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                api_err('ফাইল আপলোডে সমস্যা হয়েছে।', 400, 'UPLOAD_FAILED');
            }
            $size = (int) ($file['size'] ?? 0);
            if ($size <= 0 || $size > $maxBytes) {
                $mb = max(1, (int) round($maxBytes / (1024 * 1024)));
                api_err("ফাইলের সাইজ সর্বোচ্চ {$mb} MB হতে পারবে।", 422, 'FILE_TOO_LARGE');
            }
            $origName = basename((string) ($file['name'] ?? 'file'));
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($allowedImageMimes !== null) {
                $fi = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $fi ? (string) finfo_file($fi, (string) $file['tmp_name']) : '';
                if ($fi) {
                    finfo_close($fi);
                }
                if (!isset($allowedImageMimes[$mime])) {
                    api_err('শুধুমাত্র JPG, PNG অথবা WEBP ছবি অনুমোদিত।', 422, 'INVALID_FILE_TYPE');
                }
                $ext = $allowedImageMimes[$mime];
            } elseif (!in_array($ext, $allowedExts, true)) {
                api_err('অনুমোদিত ফাইল ফরম্যাট নয়।', 422, 'INVALID_FILE_TYPE');
            }
            return [
                'tmp_path' => (string) $file['tmp_name'],
                'bytes' => null,
                'name' => $origName,
                'ext' => $ext,
                'size' => $size,
            ];
        }
    }

    foreach ($fieldNames as $name) {
        $b64Key = $name . '_base64';
        if (empty($body[$b64Key]) || !is_string($body[$b64Key])) {
            continue;
        }
        $raw = trim($body[$b64Key]);
        if (str_contains($raw, ',')) {
            $parts = explode(',', $raw, 2);
            $raw = $parts[1];
        }
        $bytes = base64_decode($raw, true);
        if ($bytes === false || $bytes === '') {
            api_err('আপলোডকৃত ফাইলটি সঠিক নয়।', 422, 'INVALID_UPLOAD_DATA');
        }
        $size = strlen($bytes);
        if ($size > $maxBytes) {
            $mb = max(1, (int) round($maxBytes / (1024 * 1024)));
            api_err("ফাইলের সাইজ সর্বোচ্চ {$mb} MB হতে পারবে।", 422, 'FILE_TOO_LARGE');
        }
        $origName = basename((string) ($body[$name . '_name'] ?? 'upload.bin'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if ($allowedImageMimes !== null) {
            $fi = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $fi ? (string) finfo_buffer($fi, $bytes) : '';
            if ($fi) {
                finfo_close($fi);
            }
            if (!isset($allowedImageMimes[$mime])) {
                api_err('শুধুমাত্র JPG, PNG অথবা WEBP ছবি অনুমোদিত।', 422, 'INVALID_FILE_TYPE');
            }
            $ext = $allowedImageMimes[$mime];
        } elseif (!in_array($ext, $allowedExts, true)) {
            api_err('অনুমোদিত ফাইল ফরম্যাট নয়।', 422, 'INVALID_FILE_TYPE');
        }
        return [
            'tmp_path' => null,
            'bytes' => $bytes,
            'name' => $origName,
            'ext' => $ext,
            'size' => $size,
        ];
    }

    return null;
}

function api_save_extracted_upload(array $upload, string $destDir, string $relDir): array
{
    if (!is_dir($destDir) && !@mkdir($destDir, 0755, true) && !is_dir($destDir)) {
        api_err('আপলোড ফোল্ডার তৈরি করা যায়নি।', 500, 'UPLOAD_DIR_ERROR');
    }
    $ext = (string) $upload['ext'];
    $fname = bin2hex(random_bytes(16)) . '.' . $ext;
    $target = rtrim($destDir, '/\\') . DIRECTORY_SEPARATOR . $fname;
    if (!empty($upload['tmp_path'])) {
        if (!move_uploaded_file((string) $upload['tmp_path'], $target)) {
            api_err('ফাইল সেভ করা যায়নি।', 500, 'UPLOAD_MOVE_ERROR');
        }
    } else {
        if (file_put_contents($target, (string) ($upload['bytes'] ?? '')) === false) {
            api_err('ফাইল সেভ করা যায়নি।', 500, 'UPLOAD_WRITE_ERROR');
        }
    }
    return [
        'rel_path' => rtrim($relDir, '/') . '/' . $fname,
        'file_name' => (string) ($upload['name'] ?? $fname),
        'file_ext' => $ext,
    ];
}
