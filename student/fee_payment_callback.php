<?php
/**
 * student/fee_payment_callback.php
 * -----------------------------------------------------------
 * Payment Gateway সফল/ব্যর্থ/বাতিল হলে এই URL-এ ইউজারকে (এবং IPN/webhook হলে সার্ভার-টু-সার্ভার)
 * রিডাইরেক্ট/POST করে। ক্লায়েন্ট থেকে আসা status কখনও সরাসরি বিশ্বাস করা হয় না — সফল দাবি
 * করলে সেই গেটওয়ের নিজস্ব Validation/Verification API কল করে amount/tran_id মিলিয়ে নিশ্চিত
 * হওয়ার পরই claim Approved মার্ক করা হয় এবং mf_post_to_finance() দিয়ে প্রতিটা Account Head-এ
 * Finance Module-এ Paid এন্ট্রি বসে — যার ফলে My Dues পেজে সেই মাসের Due সাথে সাথে শূন্য
 * হয়ে যায়। এই ফাইলে লগইন-সেশন লাগে না (IPN কল ব্রাউজার সেশন নিয়ে আসে না) — শুধু tran_id
 * দিয়েই claim যাচাই করা হয়।
 */

require_once __DIR__ . '/../config/runtime.php';
erp_session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/monthly_fee_helpers.php';
require_once __DIR__ . '/../config/admission_fee_helpers.php';
require_once __DIR__ . '/../config/payment_gateway_engine.php';
mf_ensure_tables($pdo);
af_ensure_tables($pdo);

$req_provider = trim((string) ($_REQUEST['provider'] ?? ''));
$status = trim((string) ($_REQUEST['status'] ?? ''));
$tran_id = trim((string) ($_REQUEST['tran_id'] ?? ''));
$val_id = trim((string) ($_REQUEST['val_id'] ?? ''));

function fpcb_reply_ipn(bool $ok, string $msg): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => $ok, 'message' => $msg]);
    exit();
}

function fpcb_redirect(string $payment_status): void
{
    if (!empty($_SESSION['erp_mobile_return'])) {
        unset($_SESSION['erp_mobile_return']);
        $deepLink = 'schoolerp://payment-result?status=' . rawurlencode($payment_status);
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="bn"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<title>Payment Status</title></head><body style="font-family:system-ui,sans-serif;text-align:center;padding:48px 20px;background:#f8fafc;color:#0f172a;">'
            . '<h2>' . ($payment_status === 'success' ? 'পেমেন্ট সফল হয়েছে' : 'পেমেন্ট সম্পন্ন হয়নি') . '</h2>'
            . '<p>অ্যাপে ফিরে যেতে নিচের বাটনে চাপ দিন।</p>'
            . '<a href="' . htmlspecialchars($deepLink, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:12px 24px;background:#16285B;color:#fff;border-radius:10px;text-decoration:none;font-weight:700;">অ্যাপে ফিরে যান</a>'
            . '<script>setTimeout(function(){window.location.href=' . json_encode($deepLink) . ';},250);</script>'
            . '</body></html>';
        exit();
    }
    header('Location: index.php?page=my_dues&payment=' . urlencode($payment_status));
    exit();
}

if ($tran_id === '') {
    if ($status === 'ipn') { fpcb_reply_ipn(false, 'MISSING_TRAN_ID'); }
    header('Location: login.php');
    exit();
}

$c_stmt = $pdo->prepare("SELECT * FROM monthly_fee_online_claims WHERE trx_id = ? AND method = 'AutoGateway' LIMIT 1");
$c_stmt->execute([$tran_id]);
$claim = $c_stmt->fetch();

if (!$claim) {
    if ($status === 'ipn') { fpcb_reply_ipn(false, 'NOT_FOUND'); }
    header('Location: login.php');
    exit();
}

if ($claim['status'] === 'Approved') {
    if ($status === 'ipn') { fpcb_reply_ipn(true, 'OK'); }
    fpcb_redirect('success');
}

$session_owns_claim = !empty($_SESSION['student_pk']) && (int) $_SESSION['student_pk'] === (int) $claim['student_id'];

if ($status === 'fail' || $status === 'cancel') {
    if ($session_owns_claim) {
        $pdo->prepare("UPDATE monthly_fee_online_claims SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
    }
    if ($status === 'ipn') { fpcb_reply_ipn(false, 'IGNORED'); }
    fpcb_redirect('failed');
}

$gateway = af_gateway_settings($pdo);
$provider = trim((string) ($claim['provider'] ?: ($gateway['auto_provider'] ?? '')));
if ($req_provider !== '' && $provider !== '' && !hash_equals($provider, $req_provider)) {
    error_log("Monthly fee provider mismatch for tran_id $tran_id: expected=$provider got=$req_provider");
    if ($status === 'ipn') { fpcb_reply_ipn(false, 'PROVIDER_MISMATCH'); }
    fpcb_redirect('failed');
}

$v = erp_gateway_verify($gateway, $provider, $tran_id, $val_id, (float) $claim['amount']);
if (!$v['verified']) {
    error_log("Monthly fee payment validation failed ($provider) for tran_id $tran_id: " . ($v['error'] ?? 'unknown'));
    if ($session_owns_claim) {
        $pdo->prepare("UPDATE monthly_fee_online_claims SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
    }
    if ($status === 'ipn') { fpcb_reply_ipn(false, 'IGNORED'); }
    fpcb_redirect('failed');
}

$provider_label = af_provider_label($provider);
$pdo->beginTransaction();
try {
    $l_stmt = $pdo->prepare("SELECT * FROM monthly_fee_online_claims WHERE id = ? LIMIT 1 FOR UPDATE");
    $l_stmt->execute([$claim['id']]);
    $locked = $l_stmt->fetch();
    if (!$locked) {
        $pdo->rollBack();
        if ($status === 'ipn') { fpcb_reply_ipn(false, 'NOT_FOUND'); }
        fpcb_redirect('failed');
    }
    if ($locked['status'] === 'Approved') {
        $pdo->commit();
        if ($status === 'ipn') { fpcb_reply_ipn(true, 'OK'); }
        fpcb_redirect('success');
    }
    $result = mf_post_to_finance($pdo, $locked, $provider_label . ' (Auto)');
    $upd = $pdo->prepare(
        "UPDATE monthly_fee_online_claims SET status = 'Approved', gateway_val_id = ?, verified_by = ?, verified_at = NOW(), folio_no = ? WHERE id = ? AND status = 'Pending'"
    );
    $upd->execute([$v['val_id'], $provider_label . ' (Auto)', $result['folio_no'], $locked['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log("Monthly fee callback tx error ($tran_id): " . $e->getMessage());
    if ($status === 'ipn') { fpcb_reply_ipn(false, 'ERROR'); }
    fpcb_redirect('failed');
}

if ($status === 'ipn') { fpcb_reply_ipn(true, 'OK'); }

fpcb_redirect('success');
