<?php
declare(strict_types=1);

/**
 * Regression Specification: One-Click Bulk SMS (All Classes & Class-wise Broadcast)
 * - send_sms_bulk() deduplication, invalid skipping, Bangla phone normalization, simulated & disabled-gateway safety
 * - sms_is_account_fatal_error() early-abort detection
 * - promo_bulk_sms.php UI/POST contract, routing, permissions, sidebar, dashboard shortcut, and SMS report labels
 *
 * Run: php tests/bulk_sms_broadcast_spec.php
 */

$_SERVER['HTTP_HOST'] = 'tawhaaschool.com';
$_SERVER['HTTPS'] = 'on';

$root = dirname(__DIR__);
require_once $root . '/config/sms.php';
require_once $root . '/config/school_policy.php';
require_once $root . '/config/permissions.php';

$passed = 0;
$failed = 0;

function bsb_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

final class BulkSmsSpecStmt extends PDOStatement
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
            ($this->onExec)($params ?? []);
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
        return $this->rows;
    }
}

final class BulkSmsSpecPdo extends PDO
{
    public array $gwRow;
    public array $logs = [];

    public function __construct(array $gwRow)
    {
        $this->gwRow = $gwRow;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (str_contains($query, 'SHOW COLUMNS FROM sms_settings')) {
            $cols = [
                'api_provider', 'api_method', 'api_url', 'api_token', 'api_user', 'api_sender_id', 'api_enabled',
                'show_video_home', 'show_gallery_home', 'show_notices_home', 'show_events_home', 'show_edu_links_home',
                'fcr_show_class_wise', 'show_section_filter', 'breaking_news_position',
                'balance_api_url', 'sms_balance', 'sms_balance_taka', 'sms_rate', 'sms_expiry',
                'sms_token_sent', 'sms_account_total_sent', 'sms_account_monthly_sent', 'sms_token_monthly_sent',
                'sms_buy', 'balance_checked_at',
            ];
            return new BulkSmsSpecStmt(array_map(
                static fn(string $f): array => [
                    'Field' => $f,
                    'Type'  => in_array($f, ['sms_balance', 'sms_buy', 'sms_token_sent', 'sms_account_total_sent', 'sms_account_monthly_sent', 'sms_token_monthly_sent'], true)
                        ? 'bigint(20)'
                        : 'varchar(255)',
                ],
                $cols
            ));
        }
        if (str_contains($query, 'FROM sms_settings WHERE id = 1')) {
            return new BulkSmsSpecStmt([$this->gwRow]);
        }
        return new BulkSmsSpecStmt([]);
    }

    public function exec(string $statement): int|false
    {
        return 0;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_contains($query, 'INSERT INTO sms_logs')) {
            return new BulkSmsSpecStmt([], function (array $p): void {
                $this->logs[] = $p;
            });
        }
        return new BulkSmsSpecStmt([]);
    }
}

// -------------------------------------------------------------------------
// 1. Account Fatal Error Detection Tests
// -------------------------------------------------------------------------
bsb_assert(sms_is_account_fatal_error("Error: You Don't Have Enough Balance ! Your Balance: 0 BDT"), 'Detects GreenWeb 0 BDT balance error as fatal');
bsb_assert(sms_is_account_fatal_error('Invalid Token provided'), 'Detects Invalid Token as fatal');
bsb_assert(sms_is_account_fatal_error('IP Not Whitelisted'), 'Detects IP Not Whitelisted as fatal');
bsb_assert(!sms_is_account_fatal_error('Invalid Destination Number 8801000000000'), 'Single bad recipient number is NOT treated as account-fatal');

// -------------------------------------------------------------------------
// 2. send_sms_bulk() Simulated Mode: Deduplication, Bangla Normalization & Logging
// -------------------------------------------------------------------------
putenv('ERP_INTEGRATIONS_ENABLED=0');
$simPdo = new BulkSmsSpecPdo([
    'api_provider'  => 'GreenWeb',
    'api_method'    => 'POST',
    'api_url'       => 'https://api.bdbulksms.net/api.php?token={token}&to={phone}&message={message}&json',
    'api_token'     => 'sim_tok',
    'api_user'      => '',
    'api_sender_id' => '',
    'api_enabled'   => 1,
]);

$recipients = [
    ['phone' => '01779802912', 'student_id' => 101],
    ['phone' => '০১৭৭৯-৮০২৯১২', 'student_id' => 102], // Sibling duplicate (same normalized 8801779802912)
    ['phone' => '1812345678',  'student_id' => 103], // Excel 10-digit -> 8801812345678
    ['phone' => '---',         'student_id' => 104], // Invalid -> skipped
    ['phone' => '',            'student_id' => 105], // Empty -> skipped
    '01911223344',                                   // Extra plain string phone
];

$longBanglaNotice = str_repeat('আগামীকাল বিদ্যালয় বন্ধ থাকবে এবং পরশু যথারীতি ক্লাস চলবে। ', 6);
$resSim = send_sms_bulk($simPdo, $recipients, $longBanglaNotice, [
    'deduplicate' => true,
    'purpose'     => 'bulk_sms',
    'sent_by'     => 'tawhaa',
]);

bsb_assert($resSim['simulated'] === true, 'Simulated flag set when ERP_INTEGRATIONS_ENABLED=0');
bsb_assert($resSim['sent'] === 3, 'Deduplicated bulk send delivers to exactly 3 unique valid numbers');
bsb_assert($resSim['duplicate_merged'] === 1, 'Sibling duplicate phone counted in duplicate_merged');
bsb_assert($resSim['invalid_skipped'] === 2, 'Empty and dash phones counted in invalid_skipped');
bsb_assert(count($simPdo->logs) === 3 && $simPdo->logs[0][2] === 'bulk_sms', 'Logs all 3 unique bulk recipients into sms_logs with purpose=bulk_sms');

// Without deduplication
$simPdoNoDedup = new BulkSmsSpecPdo($simPdo->gwRow);
$resNoDedup = send_sms_bulk($simPdoNoDedup, $recipients, 'Short notice', ['deduplicate' => false]);
bsb_assert($resNoDedup['sent'] === 4 && $resNoDedup['duplicate_merged'] === 0, 'deduplicate=false sends to all 4 valid entries including sibling duplicate');

// -------------------------------------------------------------------------
// 3. send_sms_bulk() Live Flag with Disabled Gateway (Immediate Pre-check, No Network Loop)
// -------------------------------------------------------------------------
putenv('ERP_INTEGRATIONS_ENABLED=1');
$offPdo = new BulkSmsSpecPdo([
    'api_provider'  => 'GreenWeb',
    'api_method'    => 'POST',
    'api_url'       => '',
    'api_token'     => '',
    'api_user'      => '',
    'api_sender_id' => '',
    'api_enabled'   => 0,
]);

$resOff = send_sms_bulk($offPdo, $recipients, 'Important school notice');
bsb_assert(
    $resOff['sent'] === 0
    && $resOff['failed'] === 3
    && count($resOff['failed_phones']) === 3
    && !empty($resOff['reasons'])
    && str_contains($resOff['reasons'][0], 'SMS Gateway'),
    'Disabled gateway fails fast with explicit Bengali gateway configuration message and returns failed_phones list'
);

$resEmptyMsg = send_sms_bulk($offPdo, $recipients, '   ');
bsb_assert($resEmptyMsg['sent'] === 0 && str_contains($resEmptyMsg['reasons'][0], 'ফাঁকা মেসেজ'), 'Rejects empty/whitespace-only SMS body');

// -------------------------------------------------------------------------
// 3b. GreenWeb / BDBulkSMS g_api.php All-in-One Stats, IEEE-754 Float Drift & Partial-Balance Sub-Batching
// -------------------------------------------------------------------------
bsb_assert(sms_normalize_month_year('01-2027') === '01-2027', 'Preserves MM-YYYY month format (01-2027)');
bsb_assert(sms_normalize_month_year('2027-01') === '01-2027', 'Converts HTML input[type=month] YYYY-MM (2027-01) to MM-YYYY (01-2027)');
bsb_assert(sms_normalize_month_year('13-2027') === null, 'Rejects invalid month 13-2027');

$autoGwUrl = sms_build_balance_stats_url([
    'api_provider'    => 'GreenWeb',
    'api_url'         => 'https://api.bdbulksms.net/api.php?token={token}&to={phone}&message={message}&json',
    'api_token'       => 'gw_secret_tok_123',
    'balance_api_url' => '',
]);
bsb_assert(
    $autoGwUrl === 'https://api.bdbulksms.net/g_api.php?token=gw_secret_tok_123&balance&expiry&rate&tokensms&totalsms&monthlysms&tokenmonthlysms&json',
    'Auto-builds full all-in-one g_api.php JSON URL even when balance_api_url is blank'
);

$monthGwUrl = sms_build_balance_stats_url([
    'api_provider'    => 'GreenWeb',
    'api_url'         => 'http://api.greenweb.com.bd/api.php?token=hardcoded_tok_999&to={phone}&message={message}',
    'api_token'       => '',
    'balance_api_url' => 'http://api.bdbulksms.net/g_api.php?token={token}&balance',
], '2027-01');
bsb_assert(
    $monthGwUrl === 'https://api.bdbulksms.net/g_api.php?token=hardcoded_tok_999&balance&expiry&rate&tokensms&totalsms&monthlysms=01-2027&tokenmonthlysms=01-2027&json',
    'Upgrades partial g_api.php URL, recovers hardcoded token if needed, and injects monthlysms=01-2027 & tokenmonthlysms=01-2027'
);

$sampleAllJson = json_encode([
    ['action' => 'balance',         'response' => '104.40'],
    ['action' => 'expiry',          'response' => '01-02-2027'],
    ['action' => 'rate',            'response' => '0.36'],
    ['action' => 'tokensms',        'response' => '1420'],
    ['action' => 'totalsms',        'response' => '3890'],
    ['action' => 'monthlysms',      'response' => '180'],
    ['action' => 'tokenmonthlysms', 'response' => '180'],
]);
$parsedAll = sms_parse_g_api_response((string) $sampleAllJson, 200);
bsb_assert(
    $parsedAll['success'] === true
    && $parsedAll['balance'] === 290
    && $parsedAll['balance_taka'] === 104.40
    && $parsedAll['rate'] === 0.36
    && $parsedAll['expiry'] === '01-02-2027'
    && $parsedAll['tokensms'] === 1420
    && $parsedAll['totalsms'] === 3890
    && $parsedAll['monthlysms'] === 180
    && $parsedAll['tokenmonthlysms'] === 180,
    'Parses all 7 GreenWeb g_api.php JSON actions accurately (104.40 BDT / 0.36 = 290 SMS)'
);

$driftJson = json_encode([
    ['action' => 'balance', 'response' => '39.599999999999913'],
    ['action' => 'rate',    'response' => '0.36'],
]);
$parsedDrift = sms_parse_g_api_response((string) $driftJson, 200);
bsb_assert(
    $parsedDrift['success'] === true && $parsedDrift['balance'] === 110 && $parsedDrift['balance_taka'] === 39.60,
    'Handles IEEE-754 floating-point drift (39.599999999999913 / 0.36 = exact 110 SMS, not 109)'
);

$errParsed = sms_parse_g_api_response('Error: Invalid Token', 200);
bsb_assert($errParsed['success'] === false, 'Rejects Error: Invalid Token in g_api response');

$liveBatchErr = "Error: You Don't Have Enough Balance ! Please Recharge Your Account ! Your Balance: 39.599999999999913 BDT, SMS Cost: 64.8 BDT";
bsb_assert(
    sms_calc_affordable_subbatch($liveBatchErr, 30) === 18,
    'Calculates exact affordable sub-batch size (18 recipients out of 30 when 39.60 BDT remains vs 64.80 BDT batch cost)'
);
bsb_assert(
    sms_calc_affordable_subbatch("Error: You Don't Have Enough Balance ! Your Balance: 0 BDT, SMS Cost: 64.8 BDT", 30) === 0,
    'Returns 0 affordable recipients when remaining balance is 0 BDT'
);

// -------------------------------------------------------------------------
// 4. Wiring, Permissions, Sidebar, Dashboard & UI Contract Verification
// -------------------------------------------------------------------------
bsb_assert(sp_page_module('promo_bulk_sms') === 'promotional', 'school_policy maps promo_bulk_sms to promotional module');
bsb_assert(perm_parent_page('promo_bulk_sms') === 'promo_send_sms', 'permissions.php maps promo_bulk_sms parent fallback to promo_send_sms');

$permTree = require $root . '/admin/inc/menu_permissions_tree.php';
$promoKeys = array_column($permTree['promotional']['children'] ?? [], 'key');
bsb_assert(in_array('promo_bulk_sms', $promoKeys, true), 'menu_permissions_tree.php registers promo_bulk_sms under promotional');

$sidebarSrc = (string) file_get_contents($root . '/admin/sidebar.php');
bsb_assert(str_contains($sidebarSrc, 'index.php?page=promo_bulk_sms'), 'admin/sidebar.php links Bulk SMS (All / Class-wise) under Promotional Module');

$indexSrc = (string) file_get_contents($root . '/admin/index.php');
bsb_assert(str_contains($indexSrc, "'promo_bulk_sms'           => 'promo_bulk_sms.php'"), 'admin/index.php maps promo_bulk_sms in page_map');

$dashSrc = (string) file_get_contents($root . '/admin/dashboard.php');
bsb_assert(str_contains($dashSrc, 'index.php?page=promo_bulk_sms'), 'admin/dashboard.php exposes 1-click Bulk SMS shortcut button');

$reportSrc = (string) file_get_contents($root . '/admin/promo_sms_report.php');
bsb_assert(str_contains($reportSrc, "'bulk_sms'"), 'admin/promo_sms_report.php labels bulk_sms broadcasts cleanly');

$bulkPageSrc = (string) file_get_contents($root . '/admin/promo_bulk_sms.php');
bsb_assert(
    str_contains($bulkPageSrc, 'all_classes')
    && str_contains($bulkPageSrc, 'class_wise')
    && str_contains($bulkPageSrc, 'class_ids[]')
    && str_contains($bulkPageSrc, 'send_bulk_sms')
    && str_contains($bulkPageSrc, 'pbsPasteBtn')
    && str_contains($bulkPageSrc, 'send_sms_bulk')
    && str_contains($bulkPageSrc, 'refresh_gateway_stats')
    && str_contains($bulkPageSrc, 'retry_failed_session')
    && str_contains($bulkPageSrc, 'retry_failed_log_batch')
    && str_contains($bulkPageSrc, 'pbsBalanceWarnBox'),
    'admin/promo_bulk_sms.php provides All Classes, Class-wise, live g_api balance sync, pre-send insufficient balance warning, and 1-click retry for failed numbers'
);

$smsSettingsSrc = (string) file_get_contents($root . '/admin/sms_settings.php');
bsb_assert(
    str_contains($smsSettingsSrc, 'check_monthly_sms_usage')
    && str_contains($smsSettingsSrc, 'tokenmonthlysms')
    && str_contains($smsSettingsSrc, 'sms_expiry'),
    'admin/sms_settings.php exposes full g_api.php stats and month-wise (MM-YYYY) usage query'
);

bsb_assert(
    str_contains($reportSrc, 'gw_month') && str_contains($reportSrc, 'sms_sync_live_balance'),
    'admin/promo_sms_report.php integrates live g_api.php balance/expiry/monthly stats bar'
);

// -------------------------------------------------------------------------
// 5. One-Click Class-wise Phone Number Copy Specification
// -------------------------------------------------------------------------
bsb_assert(sms_phone_to_local11('০১৭৭৯-৮০২৯১২') === '01779802912', 'sms_phone_to_local11 normalizes Bangla digits to 11-digit 01XXXXXXXXX');
bsb_assert(sms_phone_to_local11('+8801779802912') === '01779802912', 'sms_phone_to_local11 strips +88 prefix to 11-digit 01XXXXXXXXX');
bsb_assert(sms_phone_to_local11('1812345678') === '01812345678', 'sms_phone_to_local11 restores stripped leading 0 to 01812345678');
bsb_assert(sms_phone_to_local11('---') === '', 'sms_phone_to_local11 returns empty string for invalid phone');

bsb_assert(
    str_contains($bulkPageSrc, 'pbsClassCopyBar')
    && str_contains($bulkPageSrc, 'pbsCopySingleClass')
    && str_contains($bulkPageSrc, 'pbsCopyAllClasses')
    && str_contains($bulkPageSrc, 'pbsCopyActiveSelection')
    && str_contains($bulkPageSrc, 'pbsCopyFmt')
    && str_contains($bulkPageSrc, 'pbsCopySep'),
    'admin/promo_bulk_sms.php exposes 1-click class-wise phone copy buttons, all-classes copy, active-selection copy, and format/separator selectors'
);

$sendCustomSrc = (string) file_get_contents($root . '/admin/promo_send_sms.php');
bsb_assert(
    str_contains($sendCustomSrc, 'pssCopyNumbersBtn') && str_contains($sendCustomSrc, 'sms_phone_to_local11'),
    'admin/promo_send_sms.php exposes 1-click Copy All Numbers button with normalized 11-digit BD phones'
);

$studentListSrc = (string) file_get_contents($root . '/admin/student_list.php');
bsb_assert(
    str_contains($studentListSrc, 'stlCopyPhonesBtn') && str_contains($studentListSrc, 'stlCopyFilteredPhones'),
    'admin/student_list.php exposes 1-click Copy All Numbers button for filtered class/student list'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: bulk_sms_broadcast_spec passed ({$passed} assertions).\n";
