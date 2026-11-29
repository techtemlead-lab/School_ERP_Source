<?php
/**
 * admission_payment_callback.php
 * -----------------------------------------------------------
 * Payment Gateway (SSLCommerz/ShurjoPay/PayStation/EPS) সফল/ব্যর্থ/বাতিল হলে এই URL-এ ইউজারকে
 * (এবং IPN/webhook হলে সার্ভার-টু-সার্ভার) রিডাইরেক্ট/POST করে।
 * ক্লায়েন্ট থেকে আসা status কখনও সরাসরি বিশ্বাস করা হয় না — সফল দাবি করলে সেই গেটওয়ের নিজস্ব
 * Validation/Verification API কল করে amount/tran_id মিলিয়ে নিশ্চিত হওয়ার পরই admission_fee_claims
 * Approved মার্ক করা হয় এবং af_post_to_finance() দিয়ে Finance Module-এ Paid এন্ট্রি বসে।
 */

require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/admission_fee_helpers.php';
require_once __DIR__ . '/config/payment_gateway_engine.php';
af_ensure_tables($pdo);

$req_provider = trim((string) ($_REQUEST['provider'] ?? ''));
$status = trim((string) ($_REQUEST['status'] ?? ''));
$tran_id = trim((string) ($_REQUEST['tran_id'] ?? ''));
$val_id = trim((string) ($_REQUEST['val_id'] ?? ''));

function acb_reply_ipn(bool $ok, string $msg): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => $ok, 'message' => $msg]);
    exit();
}

function acb_claim_token(PDO $pdo, array $claim): string
{
    if (empty($claim['student_pk'])) { return ''; }
    $s = $pdo->prepare("SELECT admission_slip_token FROM students WHERE id = ? LIMIT 1");
    $s->execute([$claim['student_pk']]);
    return (string) ($s->fetchColumn() ?: '');
}

function acb_redirect_slip(PDO $pdo, ?array $claim, string $payment_status): void
{
    $token = $claim ? acb_claim_token($pdo, $claim) : '';
    $session_tok = (string) ($_SESSION['af_last_slip_token'] ?? '');
    if ($token !== '' && $session_tok !== '' && hash_equals($token, $session_tok)) {
        header('Location: admission_slip.php?token=' . urlencode($token));
        exit();
    }
    $ok = ($payment_status === 'success');
    echo '<!DOCTYPE html><html lang="bn"><head><meta charset="UTF-8"><title>Payment Status</title></head>'
        . '<body style="font-family:sans-serif;max-width:560px;margin:60px auto;text-align:center;">'
        . '<h3>' . ($ok ? 'আপনার Admission Fee পেমেন্ট সফলভাবে যাচাই হয়েছে' : 'পেমেন্ট সম্পন্ন হয়নি') . '</h3>'
        . '<p><a href="admission_form.php">Admission ফর্মে ফিরে যান</a></p></body></html>';
    exit();
}

if ($tran_id === '') {
    if ($status === 'ipn') { acb_reply_ipn(false, 'MISSING_TRAN_ID'); }
    header('Location: admission_form.php');
    exit();
}

$c_stmt = $pdo->prepare("SELECT * FROM admission_fee_claims WHERE trx_id = ? AND method = 'AutoGateway' LIMIT 1");
$c_stmt->execute([$tran_id]);
$claim = $c_stmt->fetch();

if (!$claim) {
    if ($status === 'ipn') { acb_reply_ipn(false, 'NOT_FOUND'); }
    header('Location: admission_form.php');
    exit();
}

$claim_token = acb_claim_token($pdo, $claim);
$session_owns_claim = $claim_token !== '' && !empty($_SESSION['af_last_slip_token']) && hash_equals($claim_token, (string) $_SESSION['af_last_slip_token']);

if ($claim['status'] === 'Approved') {
    if ($status === 'ipn') { acb_reply_ipn(true, 'OK'); }
    acb_redirect_slip($pdo, $claim, 'success');
}

if ($status === 'fail' || $status === 'cancel') {
    if ($session_owns_claim) {
        $pdo->prepare("UPDATE admission_fee_claims SET status = 'Failed' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
    }
    if ($status === 'ipn') { acb_reply_ipn(false, 'IGNORED'); }
    acb_redirect_slip($pdo, $claim, 'failed');
}

$gateway = af_gateway_settings($pdo);
$provider = trim((string) ($claim['provider'] ?: ($gateway['auto_provider'] ?? '')));
if ($req_provider !== '' && $provider !== '' && !hash_equals($provider, $req_provider)) {
    error_log("Admission fee provider mismatch for tran_id $tran_id: expected=$provider got=$req_provider");
    if ($status === 'ipn') { acb_reply_ipn(false, 'PROVIDER_MISMATCH'); }
    acb_redirect_slip($pdo, $claim, 'failed');
}

$v = erp_gateway_verify($gateway, $provider, $tran_id, $val_id, (float) $claim['amount']);
if (!$v['verified']) {
    error_log("Payment validation failed ($provider) for tran_id $tran_id: " . ($v['error'] ?? 'unknown'));
    if ($session_owns_claim) {
        $pdo->prepare("UPDATE admission_fee_claims SET status = 'Failed' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
    }
    if ($status === 'ipn') { acb_reply_ipn(false, 'IGNORED'); }
    acb_redirect_slip($pdo, $claim, 'failed');
}

$provider_label = af_provider_label($provider);
$pdo->beginTransaction();
try {
    $l_stmt = $pdo->prepare("SELECT * FROM admission_fee_claims WHERE id = ? LIMIT 1 FOR UPDATE");
    $l_stmt->execute([$claim['id']]);
    $locked = $l_stmt->fetch();
    if (!$locked) {
        $pdo->rollBack();
        if ($status === 'ipn') { acb_reply_ipn(false, 'NOT_FOUND'); }
        header('Location: admission_form.php');
        exit();
    }
    if ($locked['status'] === 'Approved') {
        $pdo->commit();
        if ($status === 'ipn') { acb_reply_ipn(true, 'OK'); }
        acb_redirect_slip($pdo, $locked, 'success');
    }
    $fc_id = af_post_to_finance($pdo, $locked, $provider_label);
    $pdo->prepare(
        "UPDATE admission_fee_claims SET status = 'Approved', gateway_val_id = ?, verified_by = ?, verified_at = NOW(), finance_collection_id = ? WHERE id = ? AND status = 'Pending'"
    )->execute([$v['val_id'], $provider_label . ' (Auto)', $fc_id ?: null, $locked['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log("Admission fee callback tx error ($tran_id): " . $e->getMessage());
    if ($status === 'ipn') { acb_reply_ipn(false, 'ERROR'); }
    acb_redirect_slip($pdo, $claim, 'failed');
}

if ($status === 'ipn') { acb_reply_ipn(true, 'OK'); }

acb_redirect_slip($pdo, $claim, 'success');
