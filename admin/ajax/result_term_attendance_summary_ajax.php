<?php
// admin/ajax/result_term_attendance_summary_ajax.php
// Result Module > Marks Entry > Term Attendance Summary পেজের AJAX এন্ডপয়েন্ট।
// Actions:
//   action=sections (GET class_id, shift_id)                   -> JSON {success, sections: [{id, name}]}
//   action=table    (GET class_id, shift_id, section_id, term_id) -> HTML (tas_render_grid)
require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();

if (!isset($_SESSION['admin_logged'])) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Session শেষ হয়ে গেছে, আবার লগইন করুন।']);
    exit();
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/portal_access.php';
require_once __DIR__ . '/../../config/security_helpers.php';
erp_portal_require_role($pdo, 'admin', 'result_term_attendance_summary');
if (sec_enforce_session($pdo) !== null) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Session মেয়াদোত্তীর্ণ হয়েছে, আবার লগইন করুন।']);
    exit();
}
require_once __DIR__ . '/../../config/branch_scope.php';
require_once __DIR__ . '/../../config/permissions.php';
require_once __DIR__ . '/../../config/report_card_helpers.php';

if (!perm_page_allowed($pdo, 'result_term_attendance_summary')) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'এই পেজ দেখার অনুমতি নেই।']);
    exit();
}
perm_write_guard($pdo, 'result_term_attendance_summary');

$action = $_GET['action'] ?? '';

if ($action === 'sections') {
    header('Content-Type: application/json; charset=utf-8');

    $class_id = (int) ($_GET['class_id'] ?? 0);
    $shift_id = (int) ($_GET['shift_id'] ?? 0);

    $sections = [];
    if ($class_id > 0 && $shift_id > 0) {
        $sw = ['class_id = ?', 'shift_id = ?', "status = 'Active'"];
        $sp = [$class_id, $shift_id];
        branch_apply_filter($sw, $sp);
        $stmt = $pdo->prepare(
            "SELECT id, section_name FROM academic_sections WHERE " . implode(' AND ', $sw) . " ORDER BY section_name ASC"
        );
        $stmt->execute($sp);
        $sections = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $result = [];
    foreach ($sections as $s) {
        $result[] = ['id' => (int) $s['id'], 'name' => (string) $s['section_name']];
    }
    echo json_encode(['success' => true, 'sections' => $result], JSON_UNESCAPED_UNICODE);
    exit();
}

if ($action === 'table') {
    header('Content-Type: text/html; charset=utf-8');

    require_once __DIR__ . '/../../config/csrf.php';

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS exam_terms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            session_id INT NOT NULL,
            term_name VARCHAR(100) NOT NULL,
            rank INT NOT NULL DEFAULT 1,
            is_final_term TINYINT(1) NOT NULL DEFAULT 0,
            is_aggregated_result TINYINT(1) NOT NULL DEFAULT 0,
            admit_card_with_routine TINYINT(1) NOT NULL DEFAULT 0,
            admit_card_with_instruction TINYINT(1) NOT NULL DEFAULT 0,
            exam_routine_with_instruction TINYINT(1) NOT NULL DEFAULT 0,
            website_result_publish TINYINT(1) NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'Active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_session (session_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    if (!defined('TAS_LIB_ONLY')) {
        define('TAS_LIB_ONLY', true);
    }
    require_once __DIR__ . '/../result_term_attendance_summary.php';

    $can_write = perm_can_add($pdo, 'result_term_attendance_summary') || perm_can_edit($pdo, 'result_term_attendance_summary');
    tas_render_grid(
        $pdo,
        (int) ($_GET['class_id'] ?? 0),
        (int) ($_GET['shift_id'] ?? 0),
        (int) ($_GET['section_id'] ?? 0),
        (int) ($_GET['term_id'] ?? 0),
        $can_write
    );
    exit();
}

http_response_code(400);
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['success' => false, 'message' => 'Invalid action']);
