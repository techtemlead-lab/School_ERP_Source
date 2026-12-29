<?php
declare(strict_types=1);

/**
 * config/recorded_class_helpers.php
 * -----------------------------------------------------------
 * Shared helpers for Recorded Class E-Learning (Admin, Teacher, Student Web + /api/v1/):
 * - Self-healing schema migration adding `upload` to `video_type` ENUM
 * - 3 MB chunked video upload assembly up to 100 MB (20 MB on public demo)
 * - Magic-byte + MIME verification for MP4 / WebM / MOV / M4V
 * - Strict tenant upload containment & orphan file cleanup on replace/delete
 */

if (!defined('RC_MAX_VIDEO_BYTES')) {
    define('RC_MAX_VIDEO_BYTES', 100 * 1024 * 1024);
}
if (!defined('RC_DEMO_MAX_VIDEO_BYTES')) {
    define('RC_DEMO_MAX_VIDEO_BYTES', 20 * 1024 * 1024);
}
if (!defined('RC_MAX_CHUNK_BYTES')) {
    define('RC_MAX_CHUNK_BYTES', 6 * 1024 * 1024);
}

function rc_max_video_bytes(): int
{
    if (function_exists('erp_is_demo') && erp_is_demo()) {
        return RC_DEMO_MAX_VIDEO_BYTES;
    }
    return RC_MAX_VIDEO_BYTES;
}

function rc_allowed_video_exts(): array
{
    return ['mp4', 'webm', 'mov', 'm4v'];
}

function rc_ensure_schema(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS elearning_recorded_classes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            branch_id INT NULL,
            class_id INT NOT NULL,
            section_id INT NULL,
            subject_id INT NOT NULL,
            teacher_id INT NULL,
            title VARCHAR(200) NOT NULL,
            description TEXT NULL,
            video_type ENUM('youtube','vimeo','upload') NOT NULL DEFAULT 'youtube',
            video_url VARCHAR(500) NOT NULL,
            status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY idx_class_section (class_id, section_id),
            KEY idx_subject (subject_id),
            KEY idx_teacher (teacher_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    if (is_file(__DIR__ . '/branch_scope.php')) {
        require_once __DIR__ . '/branch_scope.php';
        if (function_exists('branch_ensure_column')) {
            branch_ensure_column($pdo, 'elearning_recorded_classes');
        }
    }
    try {
        $col = $pdo->query("SHOW COLUMNS FROM elearning_recorded_classes LIKE 'video_type'")->fetch(PDO::FETCH_ASSOC);
        $colType = strtolower((string) ($col['Type'] ?? ''));
        if ($colType !== '' && !str_contains($colType, "'upload'")) {
            $pdo->exec("ALTER TABLE elearning_recorded_classes MODIFY COLUMN video_type ENUM('youtube','vimeo','upload') NOT NULL DEFAULT 'youtube'");
        }
    } catch (Throwable $e) {
    }
    $ensured = true;
}

function rc_embed_url(string $url, string $type): string
{
    $url = trim($url);
    if ($type === 'youtube') {
        if (preg_match('~youtu\.be/([A-Za-z0-9_-]{6,20})~', $url, $m)
            || preg_match('~[?&]v=([A-Za-z0-9_-]{6,20})~', $url, $m)
            || preg_match('~youtube\.com/(?:embed|shorts|live)/([A-Za-z0-9_-]{6,20})~', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1];
        }
        return '';
    }
    if ($type === 'vimeo') {
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1];
        }
        return '';
    }
    return '';
}

function rc_is_local_upload_path(string $path): bool
{
    $clean = ltrim(str_replace('\\', '/', trim($path)), '/');
    return (bool) preg_match('#^uploads/(?:demo/)?(?:[A-Za-z0-9_-]+/)?recorded_videos/[a-f0-9]{32}\.(mp4|webm|mov|m4v)$#i', $clean);
}

function rc_video_storage_dir(string $projectRoot): string
{
    $dir = tenant_upload_abs($projectRoot, 'recorded_videos');
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('Video storage directory is unavailable.');
    }
    return $dir;
}

function rc_video_tmp_dir(string $projectRoot): string
{
    $dir = tenant_upload_abs($projectRoot, 'recorded_videos_tmp');
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Video temp directory is unavailable.');
    }
    $deny = "Require all denied\n";
    $ht = $dir . '.htaccess';
    if (!is_file($ht) || @file_get_contents($ht) !== $deny) {
        @file_put_contents($ht, $deny, LOCK_EX);
    }
    // Prune stale temp files older than 2 hours
    $cutoff = time() - 7200;
    $entries = @scandir($dir);
    if (is_array($entries)) {
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..' || $entry === '.htaccess') {
                continue;
            }
            $fp = $dir . $entry;
            if (is_file($fp) && (@filemtime($fp) ?: time()) < $cutoff) {
                @unlink($fp);
            }
        }
    }
    return $dir;
}

function rc_resolve_local_abs(string $projectRoot, ?string $relPath): ?string
{
    $clean = ltrim(str_replace('\\', '/', trim((string) ($relPath ?? ''))), '/');
    if (!rc_is_local_upload_path($clean)) {
        return null;
    }
    $root = realpath(tenant_upload_abs($projectRoot, 'recorded_videos'));
    if ($root === false) {
        return null;
    }
    $abs = realpath(rtrim($projectRoot, '/\\') . DIRECTORY_SEPARATOR . $clean);
    if ($abs === false || !is_file($abs)) {
        return null;
    }
    if (!str_starts_with($abs, $root . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $abs;
}

function rc_delete_local_video(string $projectRoot, ?string $relPath): void
{
    $abs = rc_resolve_local_abs($projectRoot, $relPath);
    if ($abs !== null) {
        @unlink($abs);
    }
}

function rc_video_claimed_by_other(PDO $pdo, string $videoPath, int $excludeId = 0): bool
{
    try {
        $st = $pdo->prepare("SELECT 1 FROM elearning_recorded_classes WHERE video_type = 'upload' AND video_url = ? AND id <> ? LIMIT 1");
        $st->execute([$videoPath, $excludeId]);
        return (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

function rc_delete_local_video_if_unreferenced(PDO $pdo, string $projectRoot, ?string $relPath): void
{
    $clean = ltrim(str_replace('\\', '/', trim((string) ($relPath ?? ''))), '/');
    if ($clean === '' || !rc_is_local_upload_path($clean)) {
        return;
    }
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM elearning_recorded_classes WHERE video_type = 'upload' AND video_url = ?");
        $st->execute([$clean]);
        if ((int) $st->fetchColumn() > 0) {
            return;
        }
    } catch (Throwable $e) {
        return;
    }
    rc_delete_local_video($projectRoot, $clean);
}

function rc_validate_video_magic(string $filePath, string $ext): bool
{
    $fh = @fopen($filePath, 'rb');
    if (!$fh) {
        return false;
    }
    $head = (string) fread($fh, 32);
    fclose($fh);
    if (strlen($head) < 12) {
        return false;
    }
    $ext = strtolower($ext);
    if ($ext === 'webm') {
        if (!str_starts_with($head, "\x1A\x45\xDF\xA3")) {
            return false;
        }
    } else {
        // ISO Base Media (MP4 / MOV / M4V): ftyp / moov / mdat / wide / free box at offset 4
        $box = substr($head, 4, 4);
        if (!in_array($box, ['ftyp', 'moov', 'mdat', 'wide', 'free'], true)) {
            return false;
        }
    }
    if (function_exists('finfo_open')) {
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $fi ? strtolower((string) finfo_file($fi, $filePath)) : '';
        if ($fi) {
            finfo_close($fi);
        }
        $allowedMimes = [
            'video/mp4',
            'video/webm',
            'video/quicktime',
            'video/x-m4v',
            'video/3gpp',
            'application/mp4',
            'application/octet-stream',
        ];
        if ($ext === 'webm') {
            $allowedMimes[] = 'video/x-matroska';
        }
        if ($mime !== '' && !in_array($mime, $allowedMimes, true)) {
            return false;
        }
    }
    return true;
}

function rc_save_direct_video_upload(string $projectRoot, array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'ভিডিও আপলোডে সমস্যা হয়েছে।'];
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $maxBytes = rc_max_video_bytes();
    if ($tmp === '' || !is_uploaded_file($tmp) || $size <= 0) {
        return ['ok' => false, 'error' => 'সঠিক ভিডিও ফাইল নির্বাচন করুন।'];
    }
    if ($size > $maxBytes) {
        $mb = (int) round($maxBytes / (1024 * 1024));
        return ['ok' => false, 'error' => "ভিডিও ফাইল সর্বোচ্চ {$mb} MB হতে পারবে।"];
    }
    $ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, rc_allowed_video_exts(), true)) {
        return ['ok' => false, 'error' => 'শুধুমাত্র MP4, WebM, MOV অথবা M4V ভিডিও অনুমোদিত।'];
    }
    if (!rc_validate_video_magic($tmp, $ext)) {
        return ['ok' => false, 'error' => 'ফাইলটি বৈধ ভিডিও নয়। সঠিক MP4 বা WebM ভিডিও দিন।'];
    }
    $destDir = rc_video_storage_dir($projectRoot);
    $fname = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($tmp, $destDir . $fname)) {
        return ['ok' => false, 'error' => 'ভিডিও ফাইল সংরক্ষণ করা যায়নি।'];
    }
    return [
        'ok' => true,
        'video_path' => tenant_upload_rel('recorded_videos') . '/' . $fname,
        'size' => $size,
    ];
}

/**
 * Handles a sequential 3 MB video chunk (multipart $_FILES['chunk'] or JSON chunk_base64).
 * Returns ['ok' => bool, 'done' => bool, 'upload_id' => string, 'video_path' => ?string, 'error' => ?string].
 */
function rc_handle_video_chunk(string $projectRoot, string $actorKey, array $input, ?array $fileUpload = null): array
{
    $fail = static fn(string $msg): array => ['ok' => false, 'done' => false, 'error' => $msg];
    $maxBytes = rc_max_video_bytes();
    $maxMb = (int) round($maxBytes / (1024 * 1024));

    $chunkIndex = (int) ($input['chunk_index'] ?? -1);
    $totalChunks = (int) ($input['total_chunks'] ?? 0);
    $totalSize = (int) ($input['total_size'] ?? 0);
    $fileName = basename((string) ($input['file_name'] ?? 'video.mp4'));
    $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

    if (!in_array($ext, rc_allowed_video_exts(), true)) {
        return $fail('শুধুমাত্র MP4, WebM, MOV অথবা M4V ভিডিও আপলোড করা যাবে।');
    }
    if ($totalSize <= 0 || $totalSize > $maxBytes) {
        return $fail("ভিডিও ফাইল সর্বোচ্চ {$maxMb} MB হতে পারবে।");
    }
    if ($totalChunks < 1 || $totalChunks > 40 || $chunkIndex < 0 || $chunkIndex >= $totalChunks) {
        return $fail('অবৈধ ভিডিও চাঙ্ক নম্বর।');
    }

    // Extract raw chunk bytes
    $chunkBytes = null;
    if ($fileUpload && ($fileUpload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        if (($fileUpload['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return $fail('ভিডিও অংশ আপলোড ব্যর্থ হয়েছে।');
        }
        $cSize = (int) ($fileUpload['size'] ?? 0);
        if ($cSize <= 0 || $cSize > RC_MAX_CHUNK_BYTES) {
            return $fail('প্রতিটি চাঙ্ক সর্বোচ্চ 6 MB হতে পারবে।');
        }
        $chunkBytes = @file_get_contents((string) $fileUpload['tmp_name']);
    } elseif (!empty($input['chunk_base64']) && is_string($input['chunk_base64'])) {
        $raw = trim($input['chunk_base64']);
        if (str_contains($raw, ',')) {
            $raw = explode(',', $raw, 2)[1];
        }
        $decoded = base64_decode($raw, true);
        if ($decoded === false || $decoded === '') {
            return $fail('ভিডিও ডেটা ডিকোড করা যায়নি।');
        }
        if (strlen($decoded) > RC_MAX_CHUNK_BYTES) {
            return $fail('প্রতিটি চাঙ্ক সর্বোচ্চ 6 MB হতে পারবে।');
        }
        $chunkBytes = $decoded;
    }

    if (!is_string($chunkBytes) || $chunkBytes === '') {
        return $fail('ভিডিও ডেটা পাওয়া যায়নি।');
    }

    $tmpDir = rc_video_tmp_dir($projectRoot);
    $uploadId = trim((string) ($input['upload_id'] ?? ''));

    if ($chunkIndex === 0) {
        if (!preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
            $uploadId = bin2hex(random_bytes(16));
        }
        $metaPath = $tmpDir . $uploadId . '.meta.json';
        $partPath = $tmpDir . $uploadId . '.part';
        if (is_file($metaPath) || is_file($partPath)) {
            $uploadId = bin2hex(random_bytes(16));
            $metaPath = $tmpDir . $uploadId . '.meta.json';
            $partPath = $tmpDir . $uploadId . '.part';
        }
        $meta = [
            'actor' => $actorKey,
            'ext' => $ext,
            'total_chunks' => $totalChunks,
            'total_size' => $totalSize,
            'next_index' => 0,
            'bytes_written' => 0,
        ];
    } else {
        if (!preg_match('/^[a-f0-9]{32}$/', $uploadId)) {
            return $fail('অবৈধ upload_id।');
        }
        $metaPath = $tmpDir . $uploadId . '.meta.json';
        $partPath = $tmpDir . $uploadId . '.part';
        if (!is_file($metaPath) || !is_file($partPath)) {
            return $fail('আপলোড সেশন পাওয়া যায়নি। আবার চেষ্টা করুন।');
        }
        $meta = json_decode((string) @file_get_contents($metaPath), true);
        if (!is_array($meta) || ($meta['actor'] ?? '') !== $actorKey) {
            return $fail('এই আপলোড সেশনে অনুমতি নেই।');
        }
        if ((int) ($meta['next_index'] ?? -1) !== $chunkIndex || (int) ($meta['total_chunks'] ?? 0) !== $totalChunks) {
            return $fail('ভিডিও অংশের ক্রম মেলেনি। আবার আপলোড করুন।');
        }
        $ext = (string) ($meta['ext'] ?? $ext);
    }

    $newBytes = (int) ($meta['bytes_written'] ?? 0) + strlen($chunkBytes);
    if ($newBytes > $maxBytes) {
        @unlink($partPath);
        @unlink($metaPath);
        return $fail("ভিডিও ফাইল সর্বোচ্চ {$maxMb} MB হতে পারবে।");
    }

    $flags = $chunkIndex === 0 ? LOCK_EX : (FILE_APPEND | LOCK_EX);
    if (@file_put_contents($partPath, $chunkBytes, $flags) === false) {
        @unlink($partPath);
        @unlink($metaPath);
        return $fail('ভিডিও অংশ সংরক্ষণ করা যায়নি।');
    }

    $meta['next_index'] = $chunkIndex + 1;
    $meta['bytes_written'] = $newBytes;
    @file_put_contents($metaPath, json_encode($meta), LOCK_EX);

    if ($chunkIndex < $totalChunks - 1) {
        return [
            'ok' => true,
            'done' => false,
            'upload_id' => $uploadId,
            'next_index' => $chunkIndex + 1,
            'bytes_written' => $newBytes,
        ];
    }

    // Final chunk: validate real video magic bytes & move to public recorded_videos/
    if (!rc_validate_video_magic($partPath, $ext)) {
        @unlink($partPath);
        @unlink($metaPath);
        return $fail('ফাইলটি বৈধ ভিডিও নয়। সঠিক MP4, WebM, MOV বা M4V ভিডিও দিন।');
    }

    $destDir = rc_video_storage_dir($projectRoot);
    $finalName = bin2hex(random_bytes(16)) . '.' . $ext;
    $finalAbs = $destDir . $finalName;
    if (!@rename($partPath, $finalAbs)) {
        @unlink($partPath);
        @unlink($metaPath);
        return $fail('ভিডিও ফাইল চূড়ান্তভাবে সংরক্ষণ করা যায়নি।');
    }
    @chmod($finalAbs, 0644);
    @unlink($metaPath);

    return [
        'ok' => true,
        'done' => true,
        'upload_id' => $uploadId,
        'video_path' => tenant_upload_rel('recorded_videos') . '/' . $finalName,
        'size' => $newBytes,
    ];
}
