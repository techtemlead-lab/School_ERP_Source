<?php
/**
 * student/fee_payment_init.php
 * -----------------------------------------------------------
 * Student পোর্টালের My Dues পেজ থেকে কোনো মাসের পাশে "Pay Online" বাটনে ক্লিক করলে এখানে
 * আসে — সেই মাসের Tuition/Session/অন্য সব Academic Account Head এর Due একসাথে যোগ করে
 * একটাই Payment তৈরি হয়। Admin যে গেটওয়ে Active করেছেন (SSLCommerz/ShurjoPay/PayStation/EPS —
 * Admission Fee-এর সাথে শেয়ার করা একই Global গেটওয়ে) তার Checkout Init API-তে POST করে
 * Payment পেজের URL নেয়, তারপর ইউজারকে সেই পেজে রিডাইরেক্ট করে। পেমেন্ট সফল হলে callback
 * ভ্যালিডেশনের পরপরই প্রতিটা Account Head-এ Finance-এ Paid এন্ট্রি বসে যায় (fee_payment_callback.php দেখুন)।
 */

require_once __DIR__ . '/_bootstrap.php';
sp_require_login();
require_once __DIR__ . '/../config/monthly_fee_helpers.php';
require_once __DIR__ . '/../config/admission_fee_helpers.php';
require_once __DIR__ . '/../config/payment_gateway_engine.php';
mf_ensure_tables($pdo);
af_ensure_tables($pdo);

$student_pk = (int) ($_SESSION['student_pk'] ?? 0);
$month = (int) ($_GET['month'] ?? 0);

if (!$student_pk || $month < 1 || $month > 12) {
    header('Location: index.php?page=my_dues');
    exit();
}

$stu_stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? LIMIT 1");
$stu_stmt->execute([$student_pk]);
$student = $stu_stmt->fetch();

if (!$student) {
    header('Location: login.php');
    exit();
}

$session_id = (int) $student['session_id'];
$info = mf_month_due($pdo, $student, $session_id, $month);

if ($info['due'] <= 0) {
    header('Location: index.php?page=my_dues&payment=success');
    exit();
}

$gateway = af_gateway_settings($pdo);
$provider = (string) ($gateway['auto_provider'] ?? 'sslcommerz');
if (!in_array($provider, ['sslcommerz', 'shurjopay', 'paystation', 'eps', 'ibbl_ipay'], true)) {
    $provider = 'sslcommerz';
}

if (!af_auto_gateway_ready($gateway)) {
    header('Location: index.php?page=my_dues');
    exit();
}

// এই Student+Session+Month এর জন্য একটা Pending claim বসানো/আপডেট করা হচ্ছে (Approved থাকলে overwrite নয়)
$claim_stmt = $pdo->prepare(
    "INSERT INTO monthly_fee_online_claims (student_id, session_id, class_id, month, amount, method, provider, status)
     VALUES (?, ?, ?, ?, ?, 'AutoGateway', ?, 'Pending')
     ON DUPLICATE KEY UPDATE
        class_id = IF(status = 'Approved', class_id, VALUES(class_id)),
        amount = IF(status = 'Approved', amount, VALUES(amount)),
        method = IF(status = 'Approved', method, 'AutoGateway'),
        provider = IF(status = 'Approved', provider, VALUES(provider)),
        sender_number = IF(status = 'Approved', sender_number, NULL),
        gateway_val_id = IF(status = 'Approved', gateway_val_id, NULL),
        status = IF(status = 'Approved', 'Approved', 'Pending'),
        submitted_at = IF(status = 'Approved', submitted_at, CURRENT_TIMESTAMP),
        verified_by = IF(status = 'Approved', verified_by, NULL),
        verified_at = IF(status = 'Approved', verified_at, NULL)"
);
$claim_stmt->execute([$student_pk, $session_id, (int) $student['class_id'], $month, $info['due'], $provider]);

$claim_row = $pdo->prepare("SELECT * FROM monthly_fee_online_claims WHERE student_id = ? AND session_id = ? AND month = ? LIMIT 1");
$claim_row->execute([$student_pk, $session_id, $month]);
$claim = $claim_row->fetch();
if (!$claim || $claim['status'] === 'Approved') {
    header('Location: index.php?page=my_dues&payment=success');
    exit();
}

$tran_id = 'FEE' . $claim['id'] . '_' . bin2hex(random_bytes(8));
$pdo->prepare("UPDATE monthly_fee_online_claims SET trx_id = ?, provider = ? WHERE id = ? AND status = 'Pending'")
    ->execute([$tran_id, $provider, $claim['id']]);

$callback_url = erp_gateway_callback_url('fee_payment_callback.php');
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
    'Monthly Fee'
);

if (!empty($init['url'])) {
    header('Location: ' . $init['url']);
    exit();
}

// গেটওয়েতে পৌঁছানো যায়নি — claim Rejected মার্ক করে My Dues পেজে এরর দেখিয়ে ফেরত
$pdo->prepare("UPDATE monthly_fee_online_claims SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
error_log("Monthly fee payment gateway ($provider) init failed: " . ($init['error'] ?? 'unknown'));
header('Location: index.php?page=my_dues&payment=failed');
exit();
