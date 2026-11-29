<?php
/**
 * qms-webhook.php - বাইরের Question Management System (QMS) থেকে প্রশ্ন এই URL এ পাঠাবে:
 *   https://<এই স্কুলের ডোমেইন>/qms-webhook.php?token=<webhook_token>
 * (URL + token টা Result Module > Question Management > Create Question পেজে দেখানো হয়)
 *
 * প্রতিটা স্কুল তাদের নিজের ডোমেইন দিয়ে এই URL কল পাবে, তাই config/db.php নিজে থেকেই
 * ঠিক সেই স্কুলের DB-তে কানেক্ট করে দেয় (বাকি সব পেজের মতোই) — আলাদা কিছু করা লাগে না।
 *
 * Body (JSON) একটা প্রশ্ন হতে পারে, অথবা {"questions": [...]} আকারে অনেকগুলো একসাথে।
 * সাপোর্টেড ফিল্ড: external_question_id, subject, class_name / class, question_type,
 * question_text / question, options, correct_answer, marks
 */
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/qms_helpers.php';

header('Content-Type: application/json');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method not allowed']);
    exit();
}

$settings = qms_get_settings($pdo);
$expected_token = (string) ($settings['webhook_token'] ?? '');
$given_token = (string) ($_SERVER['HTTP_X_WEBHOOK_TOKEN'] ?? ($_GET['token'] ?? ''));
if ($expected_token === '' || !hash_equals($expected_token, $given_token)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'invalid token']);
    exit();
}

$raw = file_get_contents('php://input', false, null, 0, 1048577);
if ($raw === false || strlen($raw) > 1048576) {
    http_response_code(413);
    echo json_encode(['ok' => false, 'error' => 'payload too large']);
    exit();
}
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid json']);
    exit();
}

// একটা প্রশ্ন হোক বা একাধিক (questions: []) - সর্বোচ্চ ২০০টি পর্যন্ত সাপোর্ট করা হলো
$items = isset($payload['questions']) && is_array($payload['questions']) ? $payload['questions'] : [$payload];
if (count($items) > 200) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'batch size exceeds limit (200)']);
    exit();
}

$scalar = static function ($v, int $maxLen = 255): string {
    if (!is_scalar($v)) { return ''; }
    return mb_substr(trim((string) $v), 0, $maxLen, 'UTF-8');
};

$dupCheck = $pdo->prepare("SELECT id FROM qms_questions WHERE external_question_id = ? LIMIT 1");
$stmt = $pdo->prepare(
    "INSERT INTO qms_questions
        (external_question_id, subject, class_name, question_type, question_text, options_json, correct_answer, marks, raw_payload)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

$saved = 0;
$pdo->beginTransaction();
try {
    foreach ($items as $item) {
        if (!is_array($item)) continue;

        $external_id   = $scalar($item['external_question_id'] ?? $item['id'] ?? '', 100);
        $subject       = $scalar($item['subject'] ?? '', 100);
        $class_name    = $scalar($item['class_name'] ?? $item['class'] ?? '', 100);
        $question_type = $scalar($item['question_type'] ?? $item['type'] ?? '', 50);
        $question_text = is_scalar($item['question_text'] ?? $item['question'] ?? '')
            ? trim((string) ($item['question_text'] ?? $item['question'] ?? ''))
            : '';
        $options       = $item['options'] ?? null;
        $options_json  = (is_array($options) || is_string($options)) ? json_encode($options, JSON_UNESCAPED_UNICODE) : null;
        $correct       = $scalar($item['correct_answer'] ?? $item['answer'] ?? '', 255);
        $marks         = null;
        if (isset($item['marks']) && is_numeric($item['marks'])) {
            $mVal = (float) $item['marks'];
            if ($mVal >= 0 && $mVal <= 9999) {
                $marks = $mVal;
            }
        }

        if ($question_text === '') continue; // ন্যূনতম দরকারি ফিল্ড
        if ($external_id !== '') {
            $dupCheck->execute([$external_id]);
            if ($dupCheck->fetchColumn()) continue;
        }

        $stmt->execute([
            $external_id ?: null,
            $subject ?: null,
            $class_name ?: null,
            $question_type ?: null,
            $question_text,
            $options_json,
            $correct ?: null,
            $marks,
            json_encode($item, JSON_UNESCAPED_UNICODE),
        ]);
        $saved++;
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'failed to store questions']);
    exit();
}

http_response_code(200);
echo json_encode(['ok' => true, 'saved' => $saved]);
