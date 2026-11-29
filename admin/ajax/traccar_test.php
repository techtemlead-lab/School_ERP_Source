<?php
// admin/ajax/traccar_test.php - Test Connection বাটনের জন্য
require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();
header('Content-Type: application/json; charset=utf-8');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit();
}
if (!isset($_SESSION['admin_logged'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Session শেষ হয়ে গেছে, আবার লগইন করুন।']);
    exit();
}
if (erp_is_demo()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Public demo mode-এ Traccar test নিষ্ক্রিয়।']);
    exit();
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/csrf.php';
require_once __DIR__ . '/../../config/permissions.php';
require_once __DIR__ . '/../../config/security_helpers.php';
require_once __DIR__ . '/../../config/traccar.php';

if (!csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'সিকিউরিটি টোকেন মেয়াদোত্তীর্ণ।']);
    exit();
}
if (sec_enforce_session($pdo) !== null || !perm_page_allowed($pdo, 'transport_gps_settings')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'এই অপারেশনের অনুমতি নেই।']);
    exit();
}

$settings = $pdo->query("SELECT * FROM transport_gps_settings WHERE id = 1")->fetch();
if (!$settings) {
    echo json_encode(['success' => false, 'message' => 'GPS Settings পাওয়া যায়নি।']);
    exit();
}

$result = traccar_test_connection($settings);

$pdo->prepare("UPDATE transport_gps_settings SET connection_status = ?, last_tested_at = NOW() WHERE id = 1")
    ->execute([$result['success'] ? 'Connected' : 'Failed']);

echo json_encode(['success' => $result['success'], 'message' => $result['message']]);
