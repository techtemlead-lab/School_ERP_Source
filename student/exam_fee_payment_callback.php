<?php
/**
 * student/exam_fee_payment_callback.php
 * -----------------------------------------------------------
 * Exam Fee Auto Gateway (SSLCommerz/ShurjoPay/PayStation/EPS) Callback & IPN handler.
 */

require_once __DIR__ . '/../config/runtime.php';
erp_session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/exam_fee_helpers.php';
require_once __DIR__ . '/../config/admission_fee_helpers.php';
require_once __DIR__ . '/../config/payment_gateway_engine.php';
ef_ensure_tables($pdo);
af_ensure_tables($pdo);

$req_provider = trim((string) ($_REQUEST['provider'] ?? ''));
$status = trim((string) ($_REQUEST['status'] ?? ''));
$tran_id = trim((string) ($_REQUEST['tran_id'] ?? ''));
$val_id = trim((string) ($_REQUEST['val_id'] ?? ''));

function efcb_reply_ipn(bool $ok, string $msg): void
{
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['ok' => $ok, 'message' => $msg]);
    exit();
}

function efcb_redirect(array $claim, string $payment_status): void
{
    $ret_key = 'ef_return_' . ($claim['id'] ?? 0);
    $page = (!empty($_SESSION[$ret_key]) && $_SESSION[$ret_key] === 'seat_plan') ? 'seat_plan' : 'admit_card';
    unset($_SESSION[$ret_key]);
    header('Location: index.php?page=' . $page . '&term_id=' . (int) $claim['term_id'] . '&payment=' . urlencode($payment_status));
    exit();
}

if ($tran_id === '') {
    if ($status === 'ipn') { efcb_reply_ipn(false, 'MISSING_TRAN_ID'); }
    header('Location: login.php');
    exit();
}

$c_stmt = $pdo->prepare("SELECT * FROM exam_fee_online_claims WHERE trx_id = ? AND method = 'AutoGateway' LIMIT 1");
$c_stmt->execute([$tran_id]);
$claim = $c_stmt->fetch();

if (!$claim) {
    if ($status === 'ipn') { efcb_reply_ipn(false, 'NOT_FOUND'); }
    header('Location: login.php');
    exit();
}

if ($claim['status'] === 'Approved') {
    if ($status === 'ipn') { efcb_reply_ipn(true, 'OK'); }
    efcb_redirect($claim, 'success');
}

$session_owns_claim = !empty($_SESSION['student_pk']) && (int) $_SESSION['student_pk'] === (int) $claim['student_id'];

if ($status === 'fail' || $status === 'cancel') {
    if ($session_owns_claim) {
        $pdo->prepare("UPDATE exam_fee_online_claims SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
    }
    if ($status === 'ipn') { efcb_reply_ipn(false, 'IGNORED'); }
    efcb_redirect($claim, 'failed');
}

$gateway = af_gateway_settings($pdo);
$provider = trim((string) ($claim['provider'] ?: ($gateway['auto_provider'] ?? '')));
if ($req_provider !== '' && $provider !== '' && !hash_equals($provider, $req_provider)) {
    error_log("Exam fee provider mismatch for tran_id $tran_id: expected=$provider got=$req_provider");
    if ($status === 'ipn') { efcb_reply_ipn(false, 'PROVIDER_MISMATCH'); }
    efcb_redirect($claim, 'failed');
}

$v = erp_gateway_verify($gateway, $provider, $tran_id, $val_id, (float) $claim['amount']);
if (!$v['verified']) {
    error_log("Exam fee payment validation failed ($provider) for tran_id $tran_id: " . ($v['error'] ?? 'unknown'));
    if ($session_owns_claim) {
        $pdo->prepare("UPDATE exam_fee_online_claims SET status = 'Rejected' WHERE id = ? AND status = 'Pending'")->execute([$claim['id']]);
    }
    if ($status === 'ipn') { efcb_reply_ipn(false, 'IGNORED'); }
    efcb_redirect($claim, 'failed');
}

$provider_label = af_provider_label($provider);
$pdo->beginTransaction();
try {
    $l_stmt = $pdo->prepare("SELECT * FROM exam_fee_online_claims WHERE id = ? LIMIT 1 FOR UPDATE");
    $l_stmt->execute([$claim['id']]);
    $locked = $l_stmt->fetch();
    if (!$locked) {
        $pdo->rollBack();
        if ($status === 'ipn') { efcb_reply_ipn(false, 'NOT_FOUND'); }
        header('Location: login.php');
        exit();
    }
    if ($locked['status'] === 'Approved') {
        $pdo->commit();
        if ($status === 'ipn') { efcb_reply_ipn(true, 'OK'); }
        efcb_redirect($locked, 'success');
    }
    $fc_id = ef_post_to_finance($pdo, $locked, $provider_label . ' (Auto)');
    $pdo->prepare(
        "UPDATE exam_fee_online_claims SET status = 'Approved', gateway_val_id = ?, verified_by = ?, verified_at = NOW(), finance_collection_id = ? WHERE id = ? AND status = 'Pending'"
    )->execute([$v['val_id'], $provider_label . ' (Auto)', $fc_id ?: null, $locked['id']]);
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    error_log("Exam fee callback tx error ($tran_id): " . $e->getMessage());
    if ($status === 'ipn') { efcb_reply_ipn(false, 'ERROR'); }
    efcb_redirect($claim, 'failed');
}

if ($status === 'ipn') { efcb_reply_ipn(true, 'OK'); }

efcb_redirect($claim, 'success');
