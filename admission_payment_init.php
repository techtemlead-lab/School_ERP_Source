<?php
/**
 * admission_payment_init.php
 * -----------------------------------------------------------
 * submit_admission_form.php থেকে Auto পেমেন্ট বেছে নিলে এখানে রিডাইরেক্ট হয়ে আসে।
 * Admin যে গেটওয়ে Active করেছেন (SSLCommerz / ShurjoPay / PayStation / EPS) তার Session/Checkout
 * Init API-তে POST করে Payment পেজের URL নেয়, তারপর ইউজারকে সেই পেজে রিডাইরেক্ট করে।
 * নেটওয়ার্ক/API সমস্যা হলে সুন্দরভাবে এরর দেখিয়ে Admission Slip পেজে ফিরিয়ে নেয়
 * (ভর্তি আবেদন ততক্ষণে জমা হয়ে গেছে, শুধু পেমেন্ট বাকি থাকে)।
 */

require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/admission_fee_helpers.php';
require_once __DIR__ . '/config/payment_gateway_engine.php';
af_ensure_tables($pdo);

$student_pk = (int) ($_GET['student_pk'] ?? 0);
$slip_token = trim($_GET['token'] ?? '');

if (!$student_pk || $slip_token === '') {
    header('Location: admission_form.php');
    exit();
}

$stu_stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? AND admission_slip_token = ? LIMIT 1");
$stu_stmt->execute([$student_pk, $slip_token]);
$student = $stu_stmt->fetch();

if (!$student) {
    header('Location: admission_form.php');
    exit();
}

$_SESSION['af_last_slip_token'] = $slip_token;

// সবচেয়ে সাম্প্রতিক Pending Auto claim খোঁজা (একই ছাত্রের জন্য বারবার এলে আগেরটাই পুনর্ব্যবহার)
$claim_stmt = $pdo->prepare(
    "SELECT * FROM admission_fee_claims WHERE student_pk = ? AND method = 'AutoGateway' AND status = 'Pending' ORDER BY id DESC LIMIT 1"
);
$claim_stmt->execute([$student_pk]);
$claim = $claim_stmt->fetch();

if (!$claim) {
    $app_stmt = $pdo->prepare("SELECT id FROM admission_fee_claims WHERE student_pk = ? AND status = 'Approved' LIMIT 1");
    $app_stmt->execute([$student_pk]);
    $approved = (bool) $app_stmt->fetchColumn();
    header('Location: admission_slip.php?token=' . urlencode($slip_token) . ($approved ? '&payment=success' : ''));
    exit();
}

$gateway = af_gateway_settings($pdo);
$provider = $gateway['auto_provider'] ?? 'sslcommerz';

if (!af_auto_gateway_ready($gateway)) {
    header('Location: admission_slip.php?token=' . urlencode($slip_token));
    exit();
}

$tran_id = 'ADM' . $claim['id'] . '_' . bin2hex(random_bytes(8));
$pdo->prepare("UPDATE admission_fee_claims SET trx_id = ?, provider = ? WHERE id = ? AND status = 'Pending'")
    ->execute([$tran_id, $provider, $claim['id']]);

$callback_url = erp_gateway_callback_url('admission_payment_callback.php');
$init = erp_gateway_initiate(
    $gateway,
    $provider,
    (float) $claim['amount'],
    $tran_id,
    $callback_url,
    [
        'name' => $student['name_en'] ?: 'Applicant',
        'phone' => $student['mobile'] ?: $student['guardian_phone'] ?: '01700000000',
        'email' => $student['email'] ?: 'no-reply@example.com',
        'address' => $student['present_address'] ?: 'N/A',
    ],
    'Admission Fee'
);

if (!empty($init['url'])) {
    header('Location: ' . $init['url']);
    exit();
}

$pdo->prepare("UPDATE admission_fee_claims SET status = 'Failed' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
error_log("Payment gateway ($provider) init failed: " . ($init['error'] ?? 'unknown'));
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="UTF-8"><title>Payment Error</title>
<style>body{font-family:sans-serif;max-width:600px;margin:60px auto;padding:0 20px;color:#333;text-align:center;}
.box{border:1px solid #f3c8c4;background:#fdf0ee;color:#b3261e;border-radius:8px;padding:24px;}
a.btn{display:inline-block;margin-top:18px;background:#17263b;color:#fff;padding:10px 24px;border-radius:5px;text-decoration:none;}</style>
</head>
<body>
<div class="box">
    <h3>অনলাইন পেমেন্ট এই মুহূর্তে সম্ভব হচ্ছে না</h3>
    <p>আপনার ভর্তি আবেদন সফলভাবে জমা হয়ে গেছে, কিন্তু Payment Gateway-তে সংযোগ করা যায়নি। অনুগ্রহ করে কিছুক্ষণ পর আবার চেষ্টা করুন অথবা সরাসরি স্কুলে যোগাযোগ করে ফি পরিশোধ করুন।</p>
    <a class="btn" href="admission_slip.php?token=<?php echo urlencode($slip_token); ?>&payment=failed">Admission Slip দেখুন</a>
</div>
</body>
</html>
