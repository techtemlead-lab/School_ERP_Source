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
                'balance_api_url', 'sms_balance', 'sms_balance_taka', 'sms_buy', 'balance_checked_at',
            ];
            return new BulkSmsSpecStmt(array_map(
                static fn(string $f): array => ['Field' => $f, 'Type' => in_array($f, ['sms_balance', 'sms_buy'], true) ? 'bigint(20)' : 'varchar(255)'],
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
    $resOff['sent'] === 0 && $resOff['failed'] === 3 && !empty($resOff['reasons']) && str_contains($resOff['reasons'][0], 'SMS Gateway'),
    'Disabled gateway fails fast with explicit Bengali gateway configuration message'
);

$resEmptyMsg = send_sms_bulk($offPdo, $recipients, '   ');
bsb_assert($resEmptyMsg['sent'] === 0 && str_contains($resEmptyMsg['reasons'][0], 'ফাঁকা মেসেজ'), 'Rejects empty/whitespace-only SMS body');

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
    && str_contains($bulkPageSrc, 'send_sms_bulk'),
    'admin/promo_bulk_sms.php provides All Classes 1-click mode, Class-wise multi-checkbox mode, Paste button, and send_sms_bulk() integration'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: bulk_sms_broadcast_spec passed ({$passed} assertions).\n";
