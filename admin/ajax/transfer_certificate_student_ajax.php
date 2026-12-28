<?php
// admin/ajax/transfer_certificate_student_ajax.php
// Academic Module > Transfer Certificate (TC) পেজে একক শিক্ষার্থী সিলেক্ট করলে
// ১৮টি ফিল্ডের স্মার্ট প্রি-ফিল তথ্য JSON আকারে রিটার্ন করে।
require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['admin_logged'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Session শেষ হয়ে গেছে, আবার লগইন করুন।']);
    exit();
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/portal_access.php';
require_once __DIR__ . '/../../config/security_helpers.php';
erp_portal_require_role($pdo, 'admin', 'academic_transfer_certificate');
if (sec_enforce_session($pdo) !== null) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Session মেয়াদোত্তীর্ণ হয়েছে, আবার লগইন করুন।']);
    exit();
}

require_once __DIR__ . '/../../config/branch_scope.php';
require_once __DIR__ . '/../../config/permissions.php';
require_once __DIR__ . '/../../config/transfer_certificate_helpers.php';

if (!perm_page_allowed($pdo, 'academic_transfer_certificate') && !perm_page_allowed($pdo, 'print_transfer_certificate')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'এই পেজ দেখার অনুমতি নেই।']);
    exit();
}

$student_row_id = (int) ($_GET['student_row_id'] ?? 0);
if ($student_row_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'শিক্ষার্থী নির্বাচন করা হয়নি।']);
    exit();
}

$prefill = tc_build_student_prefill($pdo, $student_row_id);
if (!$prefill) {
    echo json_encode(['success' => false, 'message' => 'শিক্ষার্থী খুঁজে পাওয়া যায়নি বা আপনার ব্রাঞ্চের আওতাভুক্ত নয়।']);
    exit();
}

echo json_encode([
    'success' => true,
    'data'    => $prefill,
], JSON_UNESCAPED_UNICODE);
