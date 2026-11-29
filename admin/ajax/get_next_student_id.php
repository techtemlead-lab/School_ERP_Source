<?php
// admin/ajax/get_next_student_id.php - Session+Class+Section+Shift সিলেক্ট হলে
// পরবর্তী Student ID ও Roll No প্রিভিউ করে দেয় (student_admission.php থেকে AJAX দিয়ে কল হয়)
require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();
header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_logged'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/portal_access.php';
require_once __DIR__ . '/../../config/security_helpers.php';
require_once __DIR__ . '/../../config/permissions.php';
require_once __DIR__ . '/../../config/branch_scope.php';

erp_portal_require_role($pdo, 'admin', 'student_admission');
sec_enforce_session($pdo, 'admin');
if (!perm_page_allowed($pdo, 'student_admission')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit();
}

$session_id = (int) ($_GET['session_id'] ?? 0);
$class_id   = (int) ($_GET['class_id'] ?? 0);
$section_id = (int) ($_GET['section_id'] ?? 0);
$shift_id   = (int) ($_GET['shift_id'] ?? 0);

if (!$session_id || !$class_id) {
    echo json_encode(['success' => false, 'message' => 'Session ও Class সিলেক্ট করুন']);
    exit();
}

// Student ID: {Session শেষ ২ ডিজিট}{Class Code ২ ডিজিট}{কমপক্ষে ৩ ডিজিট সিরিয়াল, ১০০০+ হলে ৪+ ডিজিট}
$session_name = $pdo->prepare("SELECT session_name FROM academic_sessions WHERE id = ?");
$session_name->execute([$session_id]);
$session_name = $session_name->fetchColumn() ?: '';
$yy = substr(preg_replace('/[^0-9]/', '', $session_name), -2) ?: date('y');

$class_code = $pdo->prepare("SELECT class_code FROM academic_classes WHERE id = ?");
$class_code->execute([$class_id]);
$class_code = $class_code->fetchColumn() ?: '00';
$class_code = str_pad(substr($class_code, 0, 2), 2, '0', STR_PAD_LEFT);

$prefix = $yy . $class_code;
$plen = strlen($prefix) + 1;
$last = $pdo->prepare(
    "SELECT MAX(CAST(SUBSTR(student_id, ?) AS UNSIGNED)) FROM students WHERE student_id LIKE ? AND SUBSTR(student_id, ?) REGEXP '^[0-9]+$'"
);
$last->execute([$plen, $prefix . '%', $plen]);
$serial = ((int) $last->fetchColumn()) + 1;
$student_id = $prefix . str_pad((string) $serial, max(3, strlen((string) $serial)), '0', STR_PAD_LEFT);

// Roll No: একই Session+Class+Section+Shift (+Branch) এর মধ্যে MAX(CAST(roll_no AS UNSIGNED)) + 1
$roll_no = 1;
if ($section_id && $shift_id) {
    $rw = ['session_id = ?', 'class_id = ?', 'section_id = ?', 'shift_id = ?'];
    $rp = [$session_id, $class_id, $section_id, $shift_id];
    branch_apply_filter($rw, $rp);
    $roll_stmt = $pdo->prepare(
        "SELECT COALESCE(MAX(CAST(roll_no AS UNSIGNED)), 0) FROM students WHERE " . implode(' AND ', $rw) . " AND roll_no REGEXP '^[0-9]+$'"
    );
    $roll_stmt->execute($rp);
    $roll_no = (int) $roll_stmt->fetchColumn() + 1;
}

echo json_encode(['success' => true, 'student_id' => $student_id, 'roll_no' => (string) $roll_no]);
