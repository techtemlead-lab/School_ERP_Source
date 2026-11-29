<?php
/**
 * 100ms-webhook.php - প্রতিটা স্কুল তাদের নিজের 100ms Dashboard → Developer → Webhooks এ
 * এই URL বসাবে (Admin Panel-এর Live Class Setting পেজে সম্পূর্ণ URL-টা দেখানো হয়):
 *   https://<সেই স্কুলের নিজের ডোমেইন>/100ms-webhook.php?token=<hms_webhook_secret>
 *
 * যেহেতু প্রতিটা স্কুল তাদের নিজের ডোমেইন দিয়ে এই URL কল করবে, config/db.php নিজে থেকেই
 * ঠিক সেই স্কুলের DB-তে কানেক্ট করে দেবে (বাকি সব পেজের মতোই) — আলাদা কিছু করা লাগে না।
 *
 * ইচ্ছা করেই হালকা রাখা হয়েছে — শুধু verify + job insert করে সাথে সাথে 200 রেসপন্স দেয়।
 * ভারী কাজ (ডাউনলোড + YouTube আপলোড) cron/process_recorded_uploads.php করে।
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/live_class_100ms.php';

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method not allowed']);
    exit();
}

$expected_token = lc_ensure_webhook_secret($pdo);
$given_token = (string) ($_SERVER['HTTP_X_WEBHOOK_TOKEN'] ?? '');
if ($given_token === '' && !empty($_SERVER['HTTP_AUTHORIZATION']) && preg_match('/^Bearer\s+(\S+)$/i', (string) $_SERVER['HTTP_AUTHORIZATION'], $bm)) {
    $given_token = $bm[1];
}
if ($given_token === '') {
    $given_token = (string) ($_GET['token'] ?? '');
}
if ($expected_token === '' || !hash_equals($expected_token, $given_token)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'invalid token']);
    exit();
}

lc_ensure_recording_jobs_table($pdo);

$raw = file_get_contents('php://input', false, null, 0, 1048576);
$payload = json_decode((string) $raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid json']);
    exit();
}

if (($payload['type'] ?? '') !== 'beam.recording.success') {
    // অন্য ইভেন্ট (যেমন failure) — শুধু ack করা, retry এড়াতে
    http_response_code(200);
    echo json_encode(['ok' => true, 'skipped' => true]);
    exit();
}

$data = $payload['data'] ?? [];
$room_id = is_string($data['room_id'] ?? null) ? trim($data['room_id']) : '';
$recording_url = is_string($data['recording_presigned_url'] ?? null) ? trim($data['recording_presigned_url']) : '';

if ($room_id === '' || $recording_url === '') {
    http_response_code(200); // 100ms কে retry করানো এড়াতে 200, কিন্তু কাজ হবে না
    echo json_encode(['ok' => false, 'error' => 'missing room_id/recording_url']);
    exit();
}

$urlCheck = erp_validate_outbound_url($recording_url, ['https']);
if (!$urlCheck['ok']) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid recording_url']);
    exit();
}

$class_stmt = $pdo->prepare("SELECT id FROM elearning_live_classes WHERE room_id = ? LIMIT 1");
$class_stmt->execute([$room_id]);
$live_class_id = $class_stmt->fetchColumn();
if (!$live_class_id) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'error' => 'unknown room_id']);
    exit();
}

$dup = $pdo->prepare("SELECT id FROM elearning_recording_jobs WHERE room_id = ? AND recording_url = ? LIMIT 1");
$dup->execute([$room_id, $recording_url]);
if ($dup->fetchColumn()) {
    http_response_code(200);
    echo json_encode(['ok' => true, 'duplicate' => true]);
    exit();
}

$pdo->prepare(
    "INSERT INTO elearning_recording_jobs (live_class_id, room_id, recording_url, status) VALUES (?, ?, ?, 'pending')"
)->execute([(int) $live_class_id, $room_id, $recording_url]);

http_response_code(200);
echo json_encode(['ok' => true]);
