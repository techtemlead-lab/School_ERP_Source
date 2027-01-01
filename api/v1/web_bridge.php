<?php
declare(strict_types=1);

/**
 * api/v1/web_bridge.php
 * -----------------------------------------------------------
 * Bridges short-lived signed tickets from the Android app into existing
 * enterprise printable documents (Admit Card, Report Card, Seat Plan, Money Receipt),
 * Online Payment Checkout (Chrome Custom Tabs), and Live Class views.
 */

require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();
require_once __DIR__ . '/_response.php';
require_once __DIR__ . '/_tenant_db.php';
require_once __DIR__ . '/_jwt.php';

$pdo = api_resolve_tenant_pdo();

$ticket = trim((string) ($_GET['ticket'] ?? ''));
$data = api_verify_signed_ticket($ticket);
if (!$data) {
    erp_stop(403, 'লিংকটির মেয়াদ শেষ হয়েছে বা সঠিক নয়। অনুগ্রহ করে অ্যাপ থেকে আবার চেষ্টা করুন।');
}

$portal = (string) ($data['portal'] ?? '');
$uid = (int) ($data['uid'] ?? 0);
$target = (string) ($data['target'] ?? '');
$params = is_array($data['params'] ?? null) ? $data['params'] : [];

if ($portal === 'student') {
    $st = $pdo->prepare("SELECT * FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
    $st->execute([$uid]);
    $stu = $st->fetch(PDO::FETCH_ASSOC);
    if (!$stu) {
        erp_stop(403, 'শিক্ষার্থী সক্রিয় পাওয়া যায়নি।');
    }
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['student_logged'] = true;
    $_SESSION['student_pk'] = (int) $stu['id'];
    $_SESSION['student_id'] = $stu['student_id'];
    $_SESSION['student_name'] = $stu['name_en'] ?: $stu['name_bn'];
    $_SESSION['student_class_id'] = (int) ($stu['class_id'] ?? 0);
    $_SESSION['student_branch_id'] = !empty($stu['branch_id']) ? (int) $stu['branch_id'] : null;

    switch ($target) {
        case 'admit_card':
            $qs = ['page' => 'admit_card'];
            if (!empty($params['term_id'])) { $qs['term_id'] = (int) $params['term_id']; }
            if (!empty($params['part_id'])) { $qs['part_id'] = (int) $params['part_id']; }
            header('Location: ../../student/index.php?' . http_build_query($qs));
            exit();
        case 'report_card':
            $qs = ['page' => 'report_card', 'official' => '1'];
            if (!empty($params['term_id'])) { $qs['term_id'] = (int) $params['term_id']; }
            if (!empty($params['part_id'])) { $qs['part_id'] = (int) $params['part_id']; }
            header('Location: ../../student/index.php?' . http_build_query($qs));
            exit();
        case 'seat_plan':
            $qs = ['page' => 'seat_plan'];
            if (!empty($params['term_id'])) { $qs['term_id'] = (int) $params['term_id']; }
            if (!empty($params['part_id'])) { $qs['part_id'] = (int) $params['part_id']; }
            header('Location: ../../student/index.php?' . http_build_query($qs));
            exit();
        case 'money_receipt':
            $receiptNo = trim((string) ($params['receipt_no'] ?? ''));
            if ($receiptNo === '') {
                erp_stop(400, 'Receipt number required.');
            }
            $tok = '';
            try {
                $tkSt = $pdo->prepare("SELECT receipt_token FROM finance_fee_collections WHERE receipt_no = ? AND receipt_token IS NOT NULL AND receipt_token <> '' LIMIT 1");
                $tkSt->execute([$receiptNo]);
                $tok = (string) ($tkSt->fetchColumn() ?: '');
            } catch (Throwable $e) {
            }
            if ($tok !== '') {
                header('Location: ../../money_receipt.php?' . http_build_query(['token' => $tok]));
            } else {
                header('Location: ../../money_receipt.php?' . http_build_query(['receipt_no' => $receiptNo]));
            }
            exit();
        case 'fee_pay':
            $month = (int) ($params['month'] ?? 0);
            if ($month < 1 || $month > 12) {
                erp_stop(400, 'Invalid fee month.');
            }
            $_SESSION['erp_mobile_return'] = 1;
            header('Location: ../../student/fee_payment_init.php?month=' . $month);
            exit();
        case 'exam_fee_pay':
            $termId = (int) ($params['term_id'] ?? 0);
            $ret = in_array((string) ($params['return'] ?? ''), ['admit_card', 'seat_plan', 'report_card'], true)
                ? (string) $params['return']
                : 'admit_card';
            if ($termId <= 0) {
                erp_stop(400, 'Invalid exam term.');
            }
            $_SESSION['erp_mobile_return'] = 1;
            header('Location: ../../student/exam_fee_payment_init.php?' . http_build_query(['term_id' => $termId, 'return' => $ret]));
            exit();
        case 'lesson_plan_print':
            $lpId = (int) ($params['id'] ?? 0);
            header('Location: ../../lesson_plan_print.php?' . http_build_query(['id' => $lpId, 'portal' => 'student']));
            exit();
        case 'scholarship_application_print':
            $saId = (int) ($params['id'] ?? 0);
            header('Location: ../../scholarship_application_print.php?' . http_build_query(['portal' => 'student', 'id' => $saId]));
            exit();
        case 'scholarship_receipt_print':
            $saId = (int) ($params['id'] ?? 0);
            header('Location: ../../scholarship_receipt_print.php?' . http_build_query(['portal' => 'student', 'app' => $saId]));
            exit();
        case 'live_class':
            $cid = (int) ($params['id'] ?? 0);
            header('Location: ../../student/index.php?' . http_build_query(['page' => 'live_class', 'action' => 'join', 'id' => $cid]));
            exit();
        default:
            erp_stop(404, 'Unknown document target.');
    }
}

if ($portal === 'teacher') {
    $st = $pdo->prepare("SELECT * FROM employees WHERE id = ? AND type = 'Teachers' AND status = 'Active' LIMIT 1");
    $st->execute([$uid]);
    $t = $st->fetch(PDO::FETCH_ASSOC);
    if (!$t) {
        erp_stop(403, 'শিক্ষক সক্রিয় পাওয়া যায়নি।');
    }
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $_SESSION['teacher_logged'] = true;
    $_SESSION['teacher_id'] = (int) $t['id'];
    $_SESSION['teacher_employee_id'] = $t['employee_id'];
    $_SESSION['teacher_name'] = $t['name'];
    $_SESSION['teacher_photo'] = $t['photo_path'];

    if ($target === 'live_class_host') {
        $cid = (int) ($params['id'] ?? 0);
        header('Location: ../../teacher/index.php?' . http_build_query(['page' => 'live_class_host', 'id' => $cid]));
        exit();
    }
    if ($target === 'leave_print') {
        $lid = (int) ($params['id'] ?? 0);
        header('Location: ../../teacher/index.php?' . http_build_query(['page' => 'leave_applications', 'view' => 'print', 'id' => $lid]));
        exit();
    }
    if ($target === 'lesson_plan_print') {
        $lpId = (int) ($params['id'] ?? 0);
        header('Location: ../../lesson_plan_print.php?' . http_build_query(['id' => $lpId, 'portal' => 'teacher']));
        exit();
    }
    if ($target === 'question_file') {
        $qid = (int) ($params['id'] ?? 0);
        header('Location: ../../teacher_question_file.php?' . http_build_query(['id' => $qid, 'portal' => 'teacher']));
        exit();
    }
    erp_stop(404, 'Unknown teacher bridge target.');
}

if ($portal === 'admin' && in_array($target, ['admin_panel', 'question_file', 'lesson_plan_print', 'live_class_host'], true)) {
    $isSuper = !empty($params['is_super_admin']);
    $uname = trim((string) ($params['username'] ?? ''));
    $branchId = !empty($params['branch_id']) ? (int) $params['branch_id'] : null;

    if ($isSuper) {
        $st = $pdo->prepare('SELECT id, username FROM admin WHERE username = ? LIMIT 1');
        $st->execute([$uname]);
        $adm = $st->fetch(PDO::FETCH_ASSOC);
        if (!$adm) {
            erp_stop(403, 'সুপার অ্যাডমিন সক্রিয় পাওয়া যায়নি।');
        }
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['admin_logged'] = true;
        $_SESSION['admin_user'] = (string) $adm['username'];
        $_SESSION['is_super_admin'] = true;
        $_SESSION['user_role'] = 'Super Admin';
        if ($branchId !== null && $branchId > 0) {
            $_SESSION['active_branch_id'] = $branchId;
        } else {
            unset($_SESSION['active_branch_id']);
        }
        $logRole = 'Super Admin';
        $logUser = (string) $adm['username'];
    } else {
        $st = $pdo->prepare("SELECT * FROM system_users WHERE id = ? AND status = 'Active' LIMIT 1");
        $st->execute([$uid]);
        $su = $st->fetch(PDO::FETCH_ASSOC);
        $isExpired = $su && !empty($su['expires_at']) && strtotime((string) $su['expires_at']) < time();
        if (!$su || $isExpired) {
            erp_stop(403, 'অ্যাডমিন ইউজার সক্রিয় পাওয়া যায়নি।');
        }
        session_regenerate_id(true);
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['admin_logged'] = true;
        $_SESSION['admin_user'] = (string) $su['username'];
        $_SESSION['is_super_admin'] = false;
        $_SESSION['user_role'] = (string) $su['user_type'];
        $_SESSION['system_user_id'] = (int) $su['id'];
        $_SESSION['branch_id'] = !empty($su['branch_id']) ? (int) $su['branch_id'] : $branchId;
        $logRole = (string) $su['user_type'];
        $logUser = (string) $su['username'];
    }

    try {
        $instRow = $pdo->query('SELECT institute_name FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        $_SESSION['institute_branch'] = (string) ($instRow['institute_name'] ?? ($GLOBALS['tenant']['school_name'] ?? 'School ERP'));
    } catch (Throwable $e) {
    }
    if (is_file(__DIR__ . '/../../config/security_helpers.php')) {
        require_once __DIR__ . '/../../config/security_helpers.php';
        if (function_exists('sec_start_session')) {
            sec_start_session($pdo, $logUser, $logRole);
        }
    }

    if ($target === 'question_file') {
        $qid = (int) ($params['id'] ?? 0);
        header('Location: ../../teacher_question_file.php?' . http_build_query(['id' => $qid, 'portal' => 'admin']));
        exit();
    }
    if ($target === 'lesson_plan_print') {
        $lpId = (int) ($params['id'] ?? 0);
        header('Location: ../../lesson_plan_print.php?' . http_build_query(['id' => $lpId, 'portal' => 'admin']));
        exit();
    }
    if ($target === 'live_class_host') {
        $cid = (int) ($params['id'] ?? 0);
        header('Location: ../../admin/index.php?' . http_build_query(['page' => 'live_class_host', 'id' => $cid]));
        exit();
    }
    $page = trim((string) ($params['page'] ?? ''));
    $loc = '../../admin/index.php' . ($page !== '' ? '?' . http_build_query(['page' => $page]) : '');
    header('Location: ' . $loc);
    exit();
}

erp_stop(403, 'Invalid portal.');
