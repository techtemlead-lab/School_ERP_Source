<?php
/**
 * student/exam_fee_payment_init.php
 * -----------------------------------------------------------
 * Student পোর্টালের Admit Card / Seat Plan পেজ থেকে "Pay Online" বাটনে ক্লিক করলে এখানে
 * আসে — সেই Term-এর Exam Fee অনলাইন গেটওয়ে দিয়ে পরিশোধের সেশন তৈরি করে এবং ইউজারকে
 * পেমেন্ট গেটওয়েতে রিডাইরেক্ট করে।
 */

require_once __DIR__ . '/_bootstrap.php';
sp_require_login();
require_once __DIR__ . '/../config/exam_fee_helpers.php';
require_once __DIR__ . '/../config/admission_fee_helpers.php';
require_once __DIR__ . '/../config/payment_gateway_engine.php';
ef_ensure_tables($pdo);
af_ensure_tables($pdo);

$student_pk = (int) ($_SESSION['student_pk'] ?? 0);
$term_id = (int) ($_GET['term_id'] ?? 0);
$return_page = ($_GET['return'] ?? '') === 'seat_plan' ? 'seat_plan' : 'admit_card';

$back_url = static function (string $suffix = '') use ($return_page, $term_id): void {
    header('Location: index.php?page=' . $return_page . ($term_id ? '&term_id=' . $term_id : '') . $suffix);
    exit();
};

if (!$student_pk || $term_id <= 0) {
    $back_url('');
}

$stu_stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
$stu_stmt->execute([$student_pk]);
$student = $stu_stmt->fetch();
if (!$student) {
    header('Location: login.php');
    exit();
}

$session_id = (int) $student['session_id'];
$term_chk = $pdo->prepare("SELECT id FROM exam_terms WHERE id = ? AND session_id = ? AND status = 'Active' LIMIT 1");
$term_chk->execute([$term_id, $session_id]);
if (!$term_chk->fetchColumn()) {
    $back_url('&payment=failed');
}

$cfg = ef_term_fee_config($pdo, $term_id);
if ($cfg['fee_month'] <= 0 || $cfg['ac_head_id'] <= 0) {
    $back_url('');
}

$gateway = af_gateway_settings($pdo);
if (!af_head_online_allowed($gateway, (int) $cfg['ac_head_id']) || !af_auto_gateway_ready($gateway)) {
    $back_url('');
}

$elig = ef_is_eligible($pdo, $session_id, $term_id, (int) $student['class_id'], $student_pk);
if ($elig['eligible'] || (float) ($elig['dues'] ?? 0) <= 0) {
    $back_url('&payment=success');
}

$due_amount = round((float) $elig['dues'], 2);
$provider = $gateway['auto_provider'] ?? 'sslcommerz';

$claim_stmt = $pdo->prepare(
    "INSERT INTO exam_fee_online_claims (session_id, term_id, student_id, ac_head_id, month, amount, method, provider, status)
     VALUES (?, ?, ?, ?, ?, ?, 'AutoGateway', ?, 'Pending')
     ON DUPLICATE KEY UPDATE
        session_id = IF(status = 'Approved', session_id, VALUES(session_id)),
        ac_head_id = IF(status = 'Approved', ac_head_id, VALUES(ac_head_id)),
        month = IF(status = 'Approved', month, VALUES(month)),
        amount = IF(status = 'Approved', amount, VALUES(amount)),
        method = IF(status = 'Approved', method, 'AutoGateway'),
        provider = IF(status = 'Approved', provider, VALUES(provider)),
        gateway_val_id = IF(status = 'Approved', gateway_val_id, NULL),
        status = IF(status = 'Approved', 'Approved', 'Pending'),
        submitted_at = IF(status = 'Approved', submitted_at, CURRENT_TIMESTAMP),
        verified_by = IF(status = 'Approved', verified_by, NULL),
        verified_at = IF(status = 'Approved', verified_at, NULL)"
);
$claim_stmt->execute([$session_id, $term_id, $student_pk, $cfg['ac_head_id'], $cfg['fee_month'], $due_amount, $provider]);

$c_stmt = $pdo->prepare("SELECT * FROM exam_fee_online_claims WHERE term_id = ? AND student_id = ? LIMIT 1");
$c_stmt->execute([$term_id, $student_pk]);
$claim = $c_stmt->fetch();
if (!$claim || $claim['status'] === 'Approved') {
    $back_url('&payment=success');
}

$tran_id = 'EXM' . $claim['id'] . '_' . bin2hex(random_bytes(8));
$pdo->prepare("UPDATE exam_fee_online_claims SET trx_id = ?, provider = ? WHERE id = ? AND status = 'Pending'")
    ->execute([$tran_id, $provider, $claim['id']]);

$callback_url = erp_gateway_callback_url('exam_fee_payment_callback.php');
$init = erp_gateway_initiate(
    $gateway,
    $provider,
    (float) $claim['amount'],
    $tran_id,
    $callback_url,
    [
        'name' => $student['name_en'] ?: 'Student',
        'phone' => $student['mobile'] ?: $student['guardian_phone'] ?: '01700000000',
        'email' => $student['email'] ?: 'no-reply@example.com',
        'address' => $student['present_address'] ?: 'N/A',
    ],
    'Exam Fee'
);

if (!empty($init['url'])) {
    $_SESSION['ef_return_' . $claim['id']] = $return_page;
    header('Location: ' . $init['url']);
    exit();
}

$pdo->prepare("UPDATE exam_fee_online_claims SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
error_log("Exam fee payment gateway ($provider) init failed: " . ($init['error'] ?? 'unknown'));
$back_url('&payment=failed');
