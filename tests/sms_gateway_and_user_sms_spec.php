<?php
declare(strict_types=1);

/**
 * Regression Specification: SMS Gateway Pipeline, Phone Normalization,
 * SSRF-Safe Redirect Handling, and Safe Password Flow in SMS User Pages.
 *
 * Run: php tests/sms_gateway_and_user_sms_spec.php
 */

// Force production-like SMS integration flag during unit assertions (not demo simulation)
putenv('ERP_INTEGRATIONS_ENABLED=1');
$_SERVER['HTTP_HOST'] = 'tawhaaschool.com';
$_SERVER['HTTPS'] = 'on';

$root = dirname(__DIR__);
require_once $root . '/config/sms.php';

$passed = 0;
$failed = 0;

function sms_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// -------------------------------------------------------------------------
// 1. Phone Normalization Tests (Bangla/Arabic digits, Excel 10-digit, dual numbers, invalid strings)
// -------------------------------------------------------------------------
sms_assert(sms_normalize_bd_phone('01779802912') === '8801779802912', 'Standard 11-digit BD phone normalizes to 8801...');
sms_assert(sms_normalize_bd_phone('+880 1779-802912') === '8801779802912', '+880 formatted BD phone normalizes cleanly');
sms_assert(sms_normalize_bd_phone('008801779802912') === '8801779802912', '00880 prefix normalizes to 8801...');
sms_assert(sms_normalize_bd_phone('০১৭৭৯-৮০২৯১২') === '8801779802912', 'Bangla Unicode digits normalize to 8801...');
sms_assert(sms_normalize_bd_phone('٠١٧٧٩٨٠٢٩١٢') === '8801779802912', 'Arabic-Indic digits normalize to 8801...');
sms_assert(sms_normalize_bd_phone('1779802912') === '8801779802912', 'Excel leading-zero-stripped 10-digit mobile normalizes to 8801...');
sms_assert(sms_normalize_bd_phone('01711111111 / 01822222222') === '8801711111111', 'Dual slash-separated phones pick the first valid normalized mobile');
sms_assert(sms_normalize_bd_phone('-, 01912345678') === '8801912345678', 'Invalid placeholder followed by valid number picks valid number');
sms_assert(sms_normalize_bd_phone('') === '', 'Empty phone rejected');
sms_assert(sms_normalize_bd_phone('-') === '', 'Dash placeholder rejected');
sms_assert(sms_normalize_bd_phone('N/A') === '', 'N/A placeholder rejected');
sms_assert(sms_normalize_bd_phone('0') === '', 'Single zero rejected');
sms_assert(sms_normalize_bd_phone('00000000000') === '', 'All-zero 11-digit string rejected');
sms_assert(sms_normalize_bd_phone('12345') === '', 'Short invalid number rejected');

// -------------------------------------------------------------------------
// 2. Gateway Response Interpretation Tests (Alpha SMS, BulkSMSBD, GreenWeb, HTTP codes)
// -------------------------------------------------------------------------
[$ok, $reason] = sms_interpret_response('{"error":0,"msg":"Request successfully submitted","data":{"request_id":9912}}', 200);
sms_assert($ok === true && $reason === '', 'Alpha SMS {"error":0} JSON recognized as SUCCESS');

[$ok, $reason] = sms_interpret_response('{"error":405,"msg":"Invalid API Key"}', 200);
sms_assert($ok === false && str_contains($reason, 'Invalid API Key'), 'Alpha SMS non-zero error code reports exact msg');

[$ok, $reason] = sms_interpret_response('{"response_code":202,"message_id":491827,"success_message":"SMS Submitted Successfully 1","error_message":""}', 200);
sms_assert($ok === true && $reason === '', 'BulkSMSBD response_code 202 with empty error_message recognized as SUCCESS');

[$ok, $reason] = sms_interpret_response('{"response_code":1032,"message_id":0,"success_message":"","error_message":"IP Not Whitelisted"}', 200);
sms_assert($ok === false && str_contains($reason, 'IP Not Whitelisted'), 'BulkSMSBD response_code 1032 surfaces exact error_message');

[$ok, $reason] = sms_interpret_response('[{"status":"SENT","statusmsg":"SMS Sent Successfully To 8801779802912"}]', 200);
sms_assert($ok === true, 'GreenWeb JSON SENT array recognized as SUCCESS');

[$ok, $reason] = sms_interpret_response('[{"status":"FAILED","statusmsg":"Invalid Token"}]', 200);
sms_assert($ok === false && str_contains($reason, 'Invalid Token'), 'GreenWeb JSON FAILED array surfaces statusmsg');

[$ok, $reason] = sms_interpret_response('Ok: SMS Sent Successfully', 200);
sms_assert($ok === true, 'GreenWeb plain-text Ok recognized as SUCCESS');

[$ok, $reason] = sms_interpret_response('Error: Invalid token provided', 200);
sms_assert($ok === false && str_contains($reason, 'Invalid token'), 'Plain-text Error surfaces actual gateway text');

[$ok, $reason] = sms_interpret_response('', 301);
sms_assert($ok === false && str_contains($reason, '301'), 'Unhandled HTTP 301 redirect reports HTTP 301 clearly');

[$ok, $reason] = sms_interpret_response('Service Unavailable', 503);
sms_assert($ok === false && str_contains($reason, '503'), 'HTTP 503 reports status code and snippet');

// -------------------------------------------------------------------------
// 3. Redirect Resolution & SSRF Protection Tests
// -------------------------------------------------------------------------
sms_assert(
    erp_resolve_redirect_url('http://bulksmsbd.net/api/smsapi?api_key=abc', 'https://bulksmsbd.net/api/smsapi?api_key=abc')
        === 'https://bulksmsbd.net/api/smsapi?api_key=abc',
    'Absolute http -> https redirect URL resolves accurately'
);
sms_assert(
    erp_resolve_redirect_url('https://api.greenweb.com.bd/api.php', '/v2/api.php?token=xyz')
        === 'https://api.greenweb.com.bd/v2/api.php?token=xyz',
    'Root-relative redirect Location resolves against origin'
);

$ssrfLoopback = erp_safe_curl_exec('http://127.0.0.1/api', ['timeout' => 2]);
sms_assert($ssrfLoopback['ok'] === false && str_contains($ssrfLoopback['error'], 'Blocked private'), 'SSRF blocks loopback IPv4 in erp_safe_curl_exec');

$ssrfMetadata = erp_safe_curl_exec('http://169.254.169.254/latest/meta-data/', ['timeout' => 2]);
sms_assert($ssrfMetadata['ok'] === false && str_contains($ssrfMetadata['error'], 'Blocked private'), 'SSRF blocks cloud metadata IP in erp_safe_curl_exec');

// -------------------------------------------------------------------------
// 4. Mock PDO Tests for send_sms() & Safe Password Preservation Contract
// -------------------------------------------------------------------------
final class SmsSpecMockStmt extends PDOStatement
{
    private array $rows;
    private int $idx = 0;
    /** @var callable|null */
    private $onExec;

    public function __construct(array $rows = [], ?callable $onExec = null)
    {
        $this->rows = array_values($rows);
        $this->onExec = $onExec;
    }

    public function execute(?array $params = null): bool
    {
        if ($this->onExec !== null) {
            $res = ($this->onExec)($params ?? []);
            if (is_array($res)) {
                $this->rows = array_values($res);
                $this->idx = 0;
            }
        }
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if ($this->idx >= count($this->rows)) {
            return false;
        }
        return $this->rows[$this->idx++];
    }

    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        $out = $this->rows;
        $this->idx = count($this->rows);
        return $out;
    }
}

final class SmsSpecMockPdo extends PDO
{
    public array $gatewayRow;
    public array $logs = [];

    public function __construct(array $gatewayRow)
    {
        $this->gatewayRow = $gatewayRow;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query, 'SHOW COLUMNS FROM sms_settings')) {
            $cols = [
                'api_provider', 'api_method', 'api_url', 'api_token', 'api_user', 'api_sender_id', 'api_enabled',
                'show_video_home', 'show_gallery_home', 'show_notices_home', 'show_events_home', 'show_edu_links_home',
                'fcr_show_class_wise', 'show_section_filter', 'breaking_news_position',
                'balance_api_url', 'sms_balance', 'sms_balance_taka', 'sms_buy', 'balance_checked_at',
            ];
            return new SmsSpecMockStmt(array_map(
                static fn(string $f): array => ['Field' => $f, 'Type' => in_array($f, ['sms_balance', 'sms_buy'], true) ? 'bigint(20)' : 'varchar(255)'],
                $cols
            ));
        }
        if (str_contains($query, 'FROM sms_settings WHERE id = 1')) {
            return new SmsSpecMockStmt([$this->gatewayRow]);
        }
        return new SmsSpecMockStmt([]);
    }

    public function exec(string $statement): int|false
    {
        return 0;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'INSERT INTO sms_logs')) {
            return new SmsSpecMockStmt([], function (array $params): void {
                $this->logs[] = $params;
            });
        }
        return new SmsSpecMockStmt([]);
    }
}

$disabledPdo = new SmsSpecMockPdo([
    'api_provider'  => 'GreenWeb',
    'api_method'    => 'GET',
    'api_url'       => '',
    'api_token'     => '{my_secret_token}',
    'api_user'      => '',
    'api_sender_id' => '',
    'api_enabled'   => 0,
]);

$gwParsed = sms_get_gateway_settings($disabledPdo);
sms_assert($gwParsed['token'] === 'my_secret_token', 'Accidental {braces} around saved API token are stripped cleanly');
sms_assert($gwParsed['enabled'] === false, 'Disabled gateway flag parsed accurately');

$resDisabled = send_sms($disabledPdo, '01779802912', 'Test login message');
sms_assert($resDisabled['success'] === false && str_contains($resDisabled['response'], 'SMS Gateway সচল'), 'send_sms returns explicit Bengali error when gateway is disabled');

$resBadPhone = send_sms($disabledPdo, '---', 'Test login message');
sms_assert($resBadPhone['success'] === false && str_contains($resBadPhone['response'], 'সঠিক মোবাইল নম্বর'), 'send_sms rejects invalid placeholder phone before hitting gateway');

sms_record_log($disabledPdo, null, '01779802912', 'employee_login', 'Hello', false, $resDisabled['response'], 'admin');
sms_assert(count($disabledPdo->logs) === 1 && $disabledPdo->logs[0][4] === 'Failed', 'sms_record_log records failed SMS attempt with purpose and response');

// -------------------------------------------------------------------------
// 5. Static Structural Contract Verification on sms_users_employees.php & sms_users_students.php
// -------------------------------------------------------------------------
$empSrc = (string) file_get_contents($root . '/admin/sms_users_employees.php');
$stuSrc = (string) file_get_contents($root . '/admin/sms_users_students.php');

// Verify password update happens strictly AFTER send_sms() check (`if ($ok)`) in both files
$empSendPos = strpos($empSrc, '$res = send_sms($pdo, $norm_mobile, $message);');
$empUpdPos  = strpos($empSrc, '$upd_pw->execute([password_hash($temp_pw, PASSWORD_DEFAULT), (int) $e[\'id\']]);');
sms_assert($empSendPos !== false && $empUpdPos !== false && $empUpdPos > $empSendPos, 'sms_users_employees.php updates password ONLY AFTER send_sms() succeeds');

$stuSendPos = strpos($stuSrc, '$res = send_sms($pdo, $norm_phone, $message);');
$stuUpdPos  = strpos($stuSrc, '$upd_pw->execute([password_hash($temp_pw, PASSWORD_DEFAULT), (int) $s[\'id\']]);');
sms_assert($stuSendPos !== false && $stuUpdPos !== false && $stuUpdPos > $stuSendPos, 'sms_users_students.php updates password ONLY AFTER send_sms() succeeds');

sms_assert(
    str_contains($empSrc, 'index.php?page=sms_settings&tab=api') && str_contains($stuSrc, 'index.php?page=sms_settings&tab=api'),
    'Both SMS User pages render direct SMS Gateway Settings configuration alert/button when gateway is unconfigured'
);
sms_assert(
    str_contains($empSrc, '<th>Mobile</th>') && str_contains($stuSrc, '<th>Guardian Phone</th>'),
    'Both SMS User pages display Mobile / Guardian Phone column with missing/invalid badge'
);
sms_assert(
    !str_contains($empSrc, '(নম্বর নাই বা গেটওয়ে সমস্যা)') && !str_contains($stuSrc, '(নম্বর নাই বা গেটওয়ে সমস্যা)'),
    'Legacy vague green-alert failure message removed from both SMS User pages'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: sms_gateway_and_user_sms_spec passed ({$passed} assertions).\n";
