<?php
/**
 * config/payment_gateway_engine.php
 * -----------------------------------------------------------
 * Shared hardened payment gateway client & callback verifier for
 * SSLCommerz, ShurjoPay, PayStation, and EPS across Admission Fee,
 * Monthly Fee, and Exam Fee checkouts.
 */

require_once __DIR__ . '/http_security.php';
require_once __DIR__ . '/admission_fee_helpers.php';

if (!function_exists('erp_gateway_callback_url')) {
    function erp_gateway_callback_url(string $script_filename): string
    {
        $dir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
        $suffix = ($dir !== '' && $dir !== '.' ? $dir : '') . '/' . ltrim($script_filename, '/');
        return erp_canonical_base_url($suffix);
    }
}

if (!function_exists('erp_gateway_host_allowlist')) {
    function erp_gateway_host_allowlist(string $provider): array
    {
        return match ($provider) {
            'sslcommerz' => ['sslcommerz.com'],
            'shurjopay'  => ['shurjopayment.com'],
            'paystation' => ['paystation.com.bd'],
            'eps'        => ['eps.com.bd'],
            'ibbl_ipay'  => ['islamibankbd.com', 'ibblportal.com'],
            default      => [],
        };
    }
}

if (!function_exists('erp_gateway_curl')) {
    function erp_gateway_curl(string $url, ?array $post_fields = null, array $extra_headers = [], bool $json = false, ?array $host_suffixes = null): array
    {
        if (!function_exists('curl_init')) {
            return [null, 'cURL extension সার্ভারে ইনস্টল নেই।'];
        }
        [$ch, $err] = erp_safe_curl_init($url, 20, ['https'], $host_suffixes);
        if (!$ch) {
            return [null, $err ?: 'Invalid gateway URL.'];
        }
        $headers = $extra_headers;
        if ($post_fields !== null) {
            if ($json) {
                $headers = array_merge(['Content-Type: application/json'], $headers);
                $body = json_encode($post_fields);
            } else {
                $body = http_build_query($post_fields);
            }
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        if ($headers) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        $response = curl_exec($ch);
        $curl_err = $response === false ? curl_error($ch) : null;
        $http_code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($response === false) {
            return [null, $curl_err ?: 'Gateway request failed'];
        }
        if ($http_code < 200 || $http_code >= 400) {
            return [null, 'Gateway returned HTTP ' . $http_code];
        }
        return [$response, null];
    }
}

if (!function_exists('erp_gateway_initiate')) {
    /**
     * Initiates checkout on the selected provider and returns ['url' => ?string, 'error' => ?string].
     */
    function erp_gateway_initiate(
        array $gateway,
        string $provider,
        float $amount_val,
        string $tran_id,
        string $callback_url,
        array $customer,
        string $product_name = 'School Fee'
    ): array {
        $amount = number_format($amount_val, 2, '.', '');
        $customer_name = trim((string) ($customer['name'] ?? 'Student')) ?: 'Student';
        $customer_phone = trim((string) ($customer['phone'] ?? '01700000000')) ?: '01700000000';
        $customer_email = trim((string) ($customer['email'] ?? 'no-reply@example.com')) ?: 'no-reply@example.com';
        $customer_addr = trim((string) ($customer['address'] ?? 'N/A')) ?: 'N/A';

        $allow = erp_gateway_host_allowlist($provider);
        $gateway_page_url = null;
        $curl_error = null;

        switch ($provider) {
            case 'sslcommerz':
                $sandbox = !empty($gateway['sslcz_sandbox']);
                $api_url = $sandbox
                    ? 'https://sandbox.sslcommerz.com/gwprocess/v4/api.php'
                    : 'https://securepay.sslcommerz.com/gwprocess/v4/api.php';
                [$response, $curl_error] = erp_gateway_curl($api_url, [
                    'store_id' => $gateway['sslcz_store_id'],
                    'store_passwd' => $gateway['sslcz_store_password'],
                    'total_amount' => $amount,
                    'currency' => 'BDT',
                    'tran_id' => $tran_id,
                    'success_url' => $callback_url . '?provider=sslcommerz&status=success&tran_id=' . urlencode($tran_id),
                    'fail_url' => $callback_url . '?provider=sslcommerz&status=fail&tran_id=' . urlencode($tran_id),
                    'cancel_url' => $callback_url . '?provider=sslcommerz&status=cancel&tran_id=' . urlencode($tran_id),
                    'ipn_url' => $callback_url . '?provider=sslcommerz&status=ipn&tran_id=' . urlencode($tran_id),
                    'emi_option' => 0,
                    'cus_name' => $customer_name,
                    'cus_email' => $customer_email,
                    'cus_add1' => $customer_addr,
                    'cus_city' => 'N/A',
                    'cus_country' => 'Bangladesh',
                    'cus_phone' => $customer_phone,
                    'shipping_method' => 'NO',
                    'product_name' => $product_name,
                    'product_category' => 'Education',
                    'product_profile' => 'general',
                ], [], false, $allow);
                if ($response) {
                    $decoded = json_decode($response, true);
                    if (is_array($decoded) && ($decoded['status'] ?? '') === 'SUCCESS' && !empty($decoded['GatewayPageURL'])) {
                        $gateway_page_url = (string) $decoded['GatewayPageURL'];
                    } else {
                        $curl_error = 'SSLCommerz API থেকে ভ্যালিড রেসপন্স পাওয়া যায়নি।';
                    }
                }
                break;

            case 'shurjopay':
                $sp_base = !empty($gateway['shurjopay_sandbox']) ? 'https://sandbox.shurjopayment.com' : 'https://engine.shurjopayment.com';
                [$tok_response, $curl_error] = erp_gateway_curl($sp_base . '/api/get_token', [
                    'username' => $gateway['shurjopay_username'],
                    'password' => $gateway['shurjopay_password'],
                ], [], false, $allow);
                $token = null;
                $store_id = null;
                if ($tok_response) {
                    $tok = json_decode($tok_response, true);
                    $token = $tok['token'] ?? null;
                    $store_id = $tok['store_id'] ?? $gateway['shurjopay_prefix'];
                    if (!$token) {
                        $curl_error = 'ShurjoPay Authentication ব্যর্থ — username/password যাচাই করুন।';
                    }
                }
                if ($token) {
                    $client_ip = function_exists('sec_client_ip') ? sec_client_ip() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
                    [$pay_response, $curl_error] = erp_gateway_curl($sp_base . '/api/secret-pay', [
                        'token' => $token,
                        'store_id' => $store_id,
                        'prefix' => $gateway['shurjopay_prefix'],
                        'amount' => $amount,
                        'order_id' => $tran_id,
                        'currency' => 'BDT',
                        'customer_name' => $customer_name,
                        'customer_phone' => $customer_phone,
                        'customer_email' => $customer_email,
                        'customer_address' => $customer_addr,
                        'customer_city' => 'Dhaka',
                        'customer_state' => 'Dhaka',
                        'customer_postcode' => '1000',
                        'customer_country' => 'Bangladesh',
                        'return_url' => $callback_url . '?provider=shurjopay&tran_id=' . urlencode($tran_id),
                        'cancel_url' => $callback_url . '?provider=shurjopay&status=cancel&tran_id=' . urlencode($tran_id),
                        'client_ip' => $client_ip,
                    ], ['Authorization: Bearer ' . $token], false, $allow);
                    if ($pay_response) {
                        $pay = json_decode($pay_response, true);
                        $gateway_page_url = $pay['checkout_url'] ?? null;
                        if (!$gateway_page_url) {
                            $curl_error = 'ShurjoPay checkout_url পাওয়া যায়নি।';
                        }
                    }
                }
                break;

            case 'paystation':
                $ps_api = 'https://api.paystation.com.bd/initiate-payment';
                [$response, $curl_error] = erp_gateway_curl($ps_api, [
                    'merchantId' => $gateway['paystation_merchant_id'],
                    'password' => $gateway['paystation_password'],
                    'invoice_number' => $tran_id,
                    'payment_amount' => (int) round($amount_val),
                    'cust_name' => $customer_name,
                    'cust_phone' => $customer_phone,
                    'cust_email' => $customer_email,
                    'currency' => 'BDT',
                    'callback_url' => $callback_url . '?provider=paystation&tran_id=' . urlencode($tran_id),
                    'reference' => $product_name,
                ], [], false, $allow);
                if ($response) {
                    $decoded = json_decode($response, true);
                    if (is_array($decoded) && ($decoded['status_code'] ?? '') === '200' && !empty($decoded['payment_url'])) {
                        $gateway_page_url = (string) $decoded['payment_url'];
                    } else {
                        $curl_error = 'PayStation API থেকে ভ্যালিড রেসপন্স পাওয়া যায়নি।';
                    }
                }
                break;

            case 'eps':
                $eps_base = !empty($gateway['eps_sandbox']) ? 'https://sandboxpg.eps.com.bd' : 'https://gateway.eps.com.bd';
                $eps_hash = hash('sha512', $gateway['eps_merchant_id'] . $tran_id . $amount . $gateway['eps_hash_key']);
                [$response, $curl_error] = erp_gateway_curl($eps_base . '/v1/EPSEngine/checkout', [
                    'merchantId' => $gateway['eps_merchant_id'],
                    'username' => $gateway['eps_username'],
                    'password' => $gateway['eps_password'],
                    'hash' => $eps_hash,
                    'orderID' => $tran_id,
                    'amount' => $amount,
                    'currency' => 'BDT',
                    'successUrl' => $callback_url . '?provider=eps&status=success&tran_id=' . urlencode($tran_id),
                    'failUrl' => $callback_url . '?provider=eps&status=fail&tran_id=' . urlencode($tran_id),
                    'cancelUrl' => $callback_url . '?provider=eps&status=cancel&tran_id=' . urlencode($tran_id),
                    'customerName' => $customer_name,
                    'customerEmail' => $customer_email,
                    'customerPhone' => $customer_phone,
                    'customerAddress' => $customer_addr,
                ], [], true, $allow);
                if ($response) {
                    $decoded = json_decode($response, true);
                    $gateway_page_url = $decoded['redirectUrl'] ?? $decoded['GatewayPageURL'] ?? $decoded['url'] ?? null;
                    if (!$gateway_page_url) {
                        $curl_error = 'EPS API থেকে redirect URL পাওয়া যায়নি।';
                    }
                }
                break;

            case 'ibbl_ipay':
                $ibbl_base = !empty($gateway['ibbl_sandbox']) ? 'https://sandbox.islamibankbd.com' : 'https://ipay.islamibankbd.com';
                $ibbl_mid  = trim((string) ($gateway['ibbl_merchant_id'] ?? ''));
                $ibbl_key  = (string) ($gateway['ibbl_api_key'] ?? '');
                $ibbl_sec  = (string) ($gateway['ibbl_api_secret'] ?? '');
                $ibbl_sig  = hash_hmac('sha256', $ibbl_mid . '|' . $tran_id . '|' . $amount, $ibbl_sec);
                [$response, $curl_error] = erp_gateway_curl(
                    $ibbl_base . '/api/v1/checkout/init',
                    [
                        'merchant_id'      => $ibbl_mid,
                        'tran_id'          => $tran_id,
                        'amount'           => $amount,
                        'currency'         => 'BDT',
                        'product_name'     => $product_name,
                        'product_category' => 'Education',
                        'success_url'      => $callback_url . '?provider=ibbl_ipay&status=success&tran_id=' . urlencode($tran_id),
                        'fail_url'         => $callback_url . '?provider=ibbl_ipay&status=fail&tran_id=' . urlencode($tran_id),
                        'cancel_url'       => $callback_url . '?provider=ibbl_ipay&status=cancel&tran_id=' . urlencode($tran_id),
                        'customer_name'    => $customer_name,
                        'customer_phone'   => $customer_phone,
                        'customer_email'   => $customer_email,
                        'customer_address' => $customer_addr,
                    ],
                    [
                        'X-Merchant-Id: ' . $ibbl_mid,
                        'X-Api-Key: ' . $ibbl_key,
                        'X-Signature: ' . $ibbl_sig,
                    ],
                    true,
                    $allow
                );
                if ($response) {
                    $decoded = json_decode($response, true);
                    $gateway_page_url = is_array($decoded)
                        ? ($decoded['payment_url'] ?? $decoded['redirect_url'] ?? $decoded['GatewayPageURL'] ?? $decoded['url'] ?? null)
                        : null;
                    if (!$gateway_page_url) {
                        $curl_error = 'Islami Bank iPay API থেকে redirect URL পাওয়া যায়নি।';
                    }
                }
                break;

            default:
                $curl_error = 'অজানা Payment Provider।';
        }

        if ($gateway_page_url) {
            $v = erp_validate_outbound_url($gateway_page_url, ['https'], null);
            if (!$v['ok']) {
                return ['url' => null, 'error' => 'Invalid gateway redirect URL: ' . $v['error']];
            }
            return ['url' => $gateway_page_url, 'error' => null];
        }
        return ['url' => null, 'error' => $curl_error ?: 'Gateway init failed'];
    }
}

if (!function_exists('erp_gateway_verify')) {
    /**
     * Verifies a completed payment against the gateway API.
     * Returns ['verified' => bool, 'val_id' => string, 'error' => ?string].
     */
    function erp_gateway_verify(array $gateway, string $provider, string $tran_id, string $val_id, float $expected_amount): array
    {
        $allow = erp_gateway_host_allowlist($provider);
        $verified = false;
        $val_error = null;
        $resolved_val_id = $val_id ?: $tran_id;

        switch ($provider) {
            case 'sslcommerz':
                $sandbox = !empty($gateway['sslcz_sandbox']);
                $validation_url = $sandbox
                    ? 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php'
                    : 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php';
                if ($val_id === '' || empty($gateway['sslcz_store_id']) || empty($gateway['sslcz_store_password'])) {
                    return ['verified' => false, 'val_id' => $resolved_val_id, 'error' => 'val_id বা Store Credential পাওয়া যায়নি।'];
                }
                $query = http_build_query([
                    'val_id' => $val_id,
                    'store_id' => $gateway['sslcz_store_id'],
                    'store_passwd' => $gateway['sslcz_store_password'],
                    'v' => 1,
                    'format' => 'json',
                ]);
                [$response, $val_error] = erp_gateway_curl($validation_url . '?' . $query, null, [], false, $allow);
                if ($response) {
                    $decoded = json_decode($response, true);
                    $curr = strtoupper((string) ($decoded['currency_type'] ?? $decoded['currency'] ?? ''));
                    if (
                        is_array($decoded)
                        && in_array($decoded['status'] ?? '', ['VALID', 'VALIDATED'], true)
                        && ($decoded['tran_id'] ?? '') === $tran_id
                        && $curr === 'BDT'
                        && abs((float) ($decoded['amount'] ?? 0) - $expected_amount) < 0.01
                    ) {
                        $verified = true;
                        $resolved_val_id = (string) ($decoded['val_id'] ?? $val_id);
                    } else {
                        $val_error = 'SSLCommerz Validation failed (status/tran_id/currency/amount mismatch)';
                    }
                }
                break;

            case 'shurjopay':
                $sp_base = !empty($gateway['shurjopay_sandbox']) ? 'https://sandbox.shurjopayment.com' : 'https://engine.shurjopayment.com';
                [$tok_response, $val_error] = erp_gateway_curl($sp_base . '/api/get_token', [
                    'username' => $gateway['shurjopay_username'],
                    'password' => $gateway['shurjopay_password'],
                ], [], false, $allow);
                $token = null;
                if ($tok_response) {
                    $tok = json_decode($tok_response, true);
                    $token = $tok['token'] ?? null;
                }
                if ($token) {
                    [$response, $val_error] = erp_gateway_curl(
                        $sp_base . '/api/verification',
                        ['order_id' => $tran_id],
                        ['Authorization: Bearer ' . $token],
                        false,
                        $allow
                    );
                    if ($response) {
                        $decoded = json_decode($response, true);
                        $row = is_array($decoded) && isset($decoded[0]) ? $decoded[0] : $decoded;
                        $curr = strtoupper((string) ($row['currency'] ?? ''));
                        $order_match = (string) ($row['customer_order_id'] ?? $row['order_id'] ?? '');
                        if (
                            is_array($row)
                            && (string) ($row['sp_code'] ?? '') === '1000'
                            && $order_match === $tran_id
                            && ($curr === '' || $curr === 'BDT')
                            && abs((float) ($row['amount'] ?? 0) - $expected_amount) < 0.01
                        ) {
                            $verified = true;
                            $resolved_val_id = (string) ($row['order_id'] ?? $resolved_val_id);
                        } else {
                            $val_error = 'ShurjoPay Verification failed (code/order/currency/amount mismatch)';
                        }
                    }
                } elseif (!$val_error) {
                    $val_error = 'ShurjoPay token পাওয়া যায়নি।';
                }
                break;

            case 'paystation':
                [$response, $val_error] = erp_gateway_curl(
                    'https://api.paystation.com.bd/transaction-status',
                    ['invoice_number' => $tran_id],
                    ['merchantId: ' . ($gateway['paystation_merchant_id'] ?? '')],
                    false,
                    $allow
                );
                if ($response) {
                    $decoded = json_decode($response, true);
                    $trx_status = strtolower((string) ($decoded['trx_status'] ?? $decoded['status'] ?? ''));
                    $inv_match = (string) ($decoded['invoice_number'] ?? $tran_id);
                    $curr = strtoupper((string) ($decoded['currency'] ?? 'BDT'));
                    // PayStation bills whole-BDT rounded amounts on checkout init
                    $expected_ps = (float) round($expected_amount);
                    $paid_ps = (float) ($decoded['trx_amount'] ?? $decoded['payment_amount'] ?? 0);
                    if (
                        is_array($decoded)
                        && $trx_status === 'success'
                        && $inv_match === $tran_id
                        && $curr === 'BDT'
                        && abs($paid_ps - $expected_ps) < 0.01
                    ) {
                        $verified = true;
                        $resolved_val_id = (string) ($decoded['trx_id'] ?? $resolved_val_id);
                    } else {
                        $val_error = 'PayStation Verification failed';
                    }
                }
                break;

            case 'eps':
                $eps_base = !empty($gateway['eps_sandbox']) ? 'https://sandboxpg.eps.com.bd' : 'https://gateway.eps.com.bd';
                [$response, $val_error] = erp_gateway_curl(
                    $eps_base . '/v1/EPSEngine/verify',
                    [
                        'merchantId' => $gateway['eps_merchant_id'],
                        'username' => $gateway['eps_username'],
                        'password' => $gateway['eps_password'],
                        'orderID' => $tran_id,
                    ],
                    [],
                    true,
                    $allow
                );
                if ($response) {
                    $decoded = json_decode($response, true);
                    $eps_status = strtolower((string) ($decoded['status'] ?? $decoded['transactionStatus'] ?? ''));
                    $ord_match = (string) ($decoded['orderID'] ?? $decoded['merchantTransactionId'] ?? $tran_id);
                    $curr = strtoupper((string) ($decoded['currency'] ?? 'BDT'));
                    if (
                        is_array($decoded)
                        && in_array($eps_status, ['success', 'completed', 'paid'], true)
                        && $ord_match === $tran_id
                        && $curr === 'BDT'
                        && abs((float) ($decoded['amount'] ?? 0) - $expected_amount) < 0.01
                    ) {
                        $verified = true;
                    } else {
                        $val_error = 'EPS Verification failed';
                    }
                }
                break;

            case 'ibbl_ipay':
                $ibbl_base = !empty($gateway['ibbl_sandbox']) ? 'https://sandbox.islamibankbd.com' : 'https://ipay.islamibankbd.com';
                $ibbl_mid  = trim((string) ($gateway['ibbl_merchant_id'] ?? ''));
                $ibbl_key  = (string) ($gateway['ibbl_api_key'] ?? '');
                $ibbl_sec  = (string) ($gateway['ibbl_api_secret'] ?? '');
                if ($ibbl_mid === '' || $ibbl_key === '' || $ibbl_sec === '') {
                    return ['verified' => false, 'val_id' => $resolved_val_id, 'error' => 'Islami Bank iPay credentials পাওয়া যায়নি।'];
                }
                $ibbl_sig = hash_hmac('sha256', $ibbl_mid . '|' . $tran_id . '|' . $val_id, $ibbl_sec);
                [$response, $val_error] = erp_gateway_curl(
                    $ibbl_base . '/api/v1/checkout/verify',
                    [
                        'merchant_id' => $ibbl_mid,
                        'tran_id'     => $tran_id,
                        'val_id'      => $val_id,
                    ],
                    [
                        'X-Merchant-Id: ' . $ibbl_mid,
                        'X-Api-Key: ' . $ibbl_key,
                        'X-Signature: ' . $ibbl_sig,
                    ],
                    true,
                    $allow
                );
                if ($response) {
                    $decoded = json_decode($response, true);
                    $ibbl_status = strtolower((string) ($decoded['status'] ?? $decoded['transaction_status'] ?? ''));
                    $ord_match   = (string) ($decoded['tran_id'] ?? $decoded['order_id'] ?? '');
                    $curr        = strtoupper((string) ($decoded['currency'] ?? 'BDT'));
                    if (
                        is_array($decoded)
                        && in_array($ibbl_status, ['valid', 'validated', 'success', 'completed', 'paid'], true)
                        && $ord_match === $tran_id
                        && ($curr === '' || $curr === 'BDT')
                        && abs((float) ($decoded['amount'] ?? 0) - $expected_amount) < 0.01
                    ) {
                        $verified = true;
                        $resolved_val_id = (string) ($decoded['val_id'] ?? $decoded['trx_id'] ?? $resolved_val_id);
                    } else {
                        $val_error = 'Islami Bank iPay Verification failed';
                    }
                }
                break;

            default:
                $val_error = 'অজানা Payment Provider।';
        }

        return ['verified' => $verified, 'val_id' => $resolved_val_id, 'error' => $val_error];
    }
}
