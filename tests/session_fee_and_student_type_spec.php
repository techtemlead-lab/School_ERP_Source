<?php
declare(strict_types=1);

/**
 * Standalone regression specification for:
 *  1. New vs Old (Migrated / Promoted) student classification (`fc_is_old_student`, `fc_period_zero_label`).
 *  2. Period 0 (`Admission Fee` vs `Session Fee`) head & setting resolution (`fc_resolve_period_zero_base_map`,
 *     `sfc_resolve_period`, `dr_resolve_period`):
 *     - Old / migrated student NEVER charged initial Admission Fee (`001 Admission fee`), only Session Fee (`003 Session fee`) + non-admission yearly heads.
 *     - Brand-new admitted student NEVER picks `Existing`-only settings, and in a single combined class setting
 *       containing both Admission Fee and Session Fee heads, pays Admission Fee (`001 Admission fee`) without old-student Session Fee.
 *     - Separate `New` + `Existing` settings, historical paid protection (`paid > 0`), and per-student overrides.
 *  3. UI & filter integration across `admin/finance_fees_collection.php`, `admin/ajax/fees_dues_preview_ajax.php`,
 *     `admin/ajax/fees_students_ajax.php`, `admin/finance_quick_collection.php`, and `admin/student_list.php` (`f_stu_type`).
 */

require_once __DIR__ . '/../config/fees_period_resolver.php';
require_once __DIR__ . '/../admin/finance_due_report_common.php';

function sfst_assert(bool $cond, string $msg): void
{
    if (!$cond) {
        fwrite(STDERR, "FAIL: {$msg}\n");
        exit(1);
    }
    echo "PASS: {$msg}\n";
}

final class SfstMockStatement extends PDOStatement
{
    private SfstMockPDO $pdo;
    private string $sql;
    /** @var array<int, array<string, mixed>> */
    private array $rows = [];
    private int $cursor = 0;

    public function __construct(SfstMockPDO $pdo, string $sql)
    {
        $this->pdo = $pdo;
        $this->sql = $sql;
    }

    public function execute(?array $params = null): bool
    {
        $this->rows = $this->pdo->evaluate($this->sql, $params ?? []);
        $this->cursor = 0;
        return true;
    }

    public function fetch(int $mode = PDO::FETCH_ASSOC, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        if (!isset($this->rows[$this->cursor])) {
            return false;
        }
        return $this->rows[$this->cursor++];
    }

    public function fetchAll(int $mode = PDO::FETCH_ASSOC, mixed ...$args): array
    {
        $out = $this->rows;
        $this->cursor = count($this->rows);
        if ($mode === PDO::FETCH_COLUMN) {
            return array_map(static fn(array $r) => reset($r), $out);
        }
        return $out;
    }

    public function fetchColumn(int $column = 0): mixed
    {
        $row = $this->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return false;
        }
        $vals = array_values($row);
        return $vals[$column] ?? false;
    }
}

final class SfstMockPDO extends PDO
{
    /** @var array<string, array<int, array<string, mixed>>> */
    public array $tables = [
        'students' => [],
        'finance_account_heads' => [],
        'finance_admission_fee_settings' => [],
        'finance_admission_fee_items' => [],
        'finance_monthly_fee_settings' => [],
        'finance_monthly_fee_items' => [],
        'finance_student_admission_fees' => [],
        'finance_student_monthly_fees' => [],
        'finance_student_waivers' => [],
        'finance_fee_collections' => [],
    ];

    public function __construct()
    {
        // in-memory mock PDO without driver dependency
    }

    public function getAttribute(int $attribute): mixed
    {
        if ($attribute === PDO::ATTR_DRIVER_NAME) {
            return 'mysql';
        }
        return null;
    }

    public function exec(string $statement): int|false
    {
        return 0;
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $st = new SfstMockStatement($this, $query);
        $st->execute([]);
        return $st;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return new SfstMockStatement($this, $query);
    }

    /**
     * @param array<int, mixed> $p
     * @return array<int, array<string, mixed>>
     */
    public function evaluate(string $sql, array $p): array
    {
        $norm = preg_replace('/\s+/', ' ', trim($sql)) ?: '';
        if (stripos($norm, 'SHOW COLUMNS') === 0) {
            return [['Field' => 'is_late_fee'], ['Field' => 'late_fee_due_day']];
        }
        if (stripos($norm, 'FROM students') !== false) {
            if (stripos($norm, 'WHERE id = ?') !== false) {
                $id = (int) ($p[0] ?? 0);
                return array_values(array_filter($this->tables['students'], static fn(array $r): bool => (int) $r['id'] === $id));
            }
            if (stripos($norm, 'WHERE student_id = ? AND id < ?') !== false) {
                $code = (string) ($p[0] ?? '');
                $maxId = (int) ($p[1] ?? 0);
                return array_values(array_filter(
                    $this->tables['students'],
                    static fn(array $r): bool => (string) ($r['student_id'] ?? '') === $code && (int) ($r['id'] ?? 0) < $maxId
                ));
            }
            return $this->tables['students'];
        }
        if (stripos($norm, 'FROM finance_student_admission_fees') !== false) {
            $sid = (int) ($p[0] ?? 0);
            $ses = (int) ($p[1] ?? 0);
            return array_values(array_filter(
                $this->tables['finance_student_admission_fees'],
                static fn(array $r): bool => (int) $r['student_id'] === $sid && (int) $r['session_id'] === $ses
            ));
        }
        if (stripos($norm, 'finance_admission_fee_settings') !== false) {
            $ses = (int) ($p[0] ?? 0);
            $cls = (int) ($p[1] ?? 0);
            $rows = array_values(array_filter(
                $this->tables['finance_admission_fee_settings'],
                static fn(array $r): bool => (int) $r['session_id'] === $ses && (int) $r['class_id'] === $cls
            ));
            usort($rows, static fn(array $a, array $b): int => ((int) $a['id']) <=> ((int) $b['id']));
            return $rows;
        }
        if (stripos($norm, 'FROM finance_admission_fee_items') !== false) {
            $setId = (int) ($p[0] ?? 0);
            return array_values(array_filter(
                $this->tables['finance_admission_fee_items'],
                static fn(array $r): bool => (int) $r['setting_id'] === $setId
            ));
        }
        if (stripos($norm, 'FROM finance_account_heads') !== false) {
            if (stripos($norm, 'is_late_fee = 1') !== false) {
                return array_values(array_filter($this->tables['finance_account_heads'], static fn(array $r): bool => !empty($r['is_late_fee'])));
            }
            if (stripos($norm, 'WHERE id IN') !== false) {
                $ids = array_map('intval', $p);
                return array_values(array_filter($this->tables['finance_account_heads'], static fn(array $r): bool => in_array((int) $r['id'], $ids, true)));
            }
            return $this->tables['finance_account_heads'];
        }
        if (stripos($norm, 'FROM finance_student_waivers') !== false) {
            $sid = (int) ($p[0] ?? 0);
            $ses = (int) ($p[1] ?? 0);
            $mo  = (int) ($p[2] ?? 0);
            return array_values(array_filter(
                $this->tables['finance_student_waivers'],
                static fn(array $r): bool => (int) $r['student_id'] === $sid && (int) $r['session_id'] === $ses && (int) $r['month'] === $mo && ($r['status'] ?? 'Active') === 'Active'
            ));
        }
        if (stripos($norm, 'FROM finance_fee_collections') !== false) {
            $sid   = (int) ($p[0] ?? 0);
            $ses   = (int) ($p[1] ?? 0);
            $ptype = (string) ($p[2] ?? 'Admission');
            $mo    = (int) ($p[3] ?? 0);
            $byHead = [];
            foreach ($this->tables['finance_fee_collections'] as $r) {
                if ((int) $r['student_id'] === $sid && (int) $r['session_id'] === $ses && ($r['period_type'] ?? '') === $ptype && (int) $r['month'] === $mo && ($r['status'] ?? 'Paid') === 'Paid') {
                    $hid = $r['ac_head_id'];
                    $key = $hid === null ? '__null__' : (string) (int) $hid;
                    if (!isset($byHead[$key])) {
                        $byHead[$key] = ['ac_head_id' => $hid, 'paid_amt' => 0.0];
                    }
                    $byHead[$key]['paid_amt'] += (float) $r['amount'];
                }
            }
            return array_values($byHead);
        }
        return [];
    }
}

$feeHeads = [
    ['id' => 1, 'ac_code' => '001', 'ac_head' => 'Admission fee', 'is_late_fee' => 0],
    ['id' => 3, 'ac_code' => '003', 'ac_head' => 'Session fee',   'is_late_fee' => 0],
    ['id' => 4, 'ac_code' => '004', 'ac_head' => 'ID Card fee',   'is_late_fee' => 0],
];

// -------------------------------------------------------------------------
// Scenario 1: Taw Haa School's exact combined setting (001 Admission fee 8500 + 003 Session fee 3500)
// -------------------------------------------------------------------------
$pdo1 = new SfstMockPDO();
$pdo1->tables['finance_account_heads'] = $feeHeads;
$pdo1->tables['students'] = [
    // Archived 2026 Nursery record (first admission in 2026)
    ['id' => 10,  'student_id' => '2602022', 'session_id' => 1, 'class_id' => 2, 'shift_id' => 1, 'section_id' => 1, 'gender' => 'Male', 'name_en' => 'Md. Abdullah Al Mouin', 'status' => 'Inactive', 'is_current' => 0, 'promoted_from_id' => null],
    // Migrated 2027 KG record (promoted_from_id = 10)
    ['id' => 250, 'student_id' => '2602022', 'session_id' => 2, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 2, 'gender' => 'Male', 'name_en' => 'Md. Abdullah Al Mouin', 'status' => 'Active',   'is_current' => 1, 'promoted_from_id' => 10],
    // Legacy migrated 2027 KG record without promoted_from_id (detected via archived 2026 record)
    ['id' => 11,  'student_id' => '2602099', 'session_id' => 1, 'class_id' => 2, 'shift_id' => 1, 'section_id' => 1, 'gender' => 'Female', 'name_en' => 'Ayesha Old', 'status' => 'Inactive', 'is_current' => 0, 'promoted_from_id' => null],
    ['id' => 251, 'student_id' => '2602099', 'session_id' => 2, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 2, 'gender' => 'Female', 'name_en' => 'Ayesha Old', 'status' => 'Active',   'is_current' => 1, 'promoted_from_id' => null],
    // Brand-new first-time 2027 KG admission
    ['id' => 252, 'student_id' => '2703001', 'session_id' => 2, 'class_id' => 3, 'shift_id' => 1, 'section_id' => 2, 'gender' => 'Male', 'name_en' => 'Brand New Student', 'status' => 'Active', 'is_current' => 1, 'promoted_from_id' => null],
];
$pdo1->tables['finance_admission_fee_settings'] = [
    ['id' => 1, 'session_id' => 2, 'class_id' => 3, 'shift_id' => 0, 'section_id' => 0, 'gender' => '', 'applicability' => 'New', 'status' => 'Active'],
];
$pdo1->tables['finance_admission_fee_items'] = [
    ['id' => 1, 'setting_id' => 1, 'ac_head_id' => 1, 'amount' => 8500.00],
    ['id' => 2, 'setting_id' => 1, 'ac_head_id' => 3, 'amount' => 3500.00],
];

sfst_assert(fc_is_old_student($pdo1, 10) === false && fc_period_zero_label($pdo1, 10) === 'Admission Fee', 'Initial 2026 admission record remains classified as New (Admission Fee)');
sfst_assert(fc_is_old_student($pdo1, 250) === true && fc_period_zero_label($pdo1, 250) === 'Session Fee', 'Migrated 2027 student (promoted_from_id > 0) is classified as Old (Session Fee)');
sfst_assert(fc_is_old_student($pdo1, 251) === true && fc_period_zero_label($pdo1, 251) === 'Session Fee', 'Legacy migrated student with archived prior session row is classified as Old (Session Fee)');
sfst_assert(fc_is_old_student($pdo1, 252) === false && fc_period_zero_label($pdo1, 252) === 'Admission Fee', 'First-time admitted 2027 student is classified as New (Admission Fee)');

$oldItems = sfc_resolve_period($pdo1, 250, 2, 3, 0, $feeHeads);
sfst_assert(count($oldItems) === 1 && $oldItems[0]['ac_head_id'] === 3 && (float) $oldItems[0]['dues'] === 3500.0, 'Old migrated student in combined 8500+3500 setting resolves ONLY 003 Session fee (3,500.00)');

$drOldItems = dr_resolve_period($pdo1, 250, 2, 3, 0, $feeHeads);
sfst_assert(count($drOldItems) === 1 && $drOldItems[0]['ac_head_id'] === 3 && (float) $drOldItems[0]['dues'] === 3500.0, 'Due report dr_resolve_period matches sfc_resolve_period for Old migrated student (3,500.00)');

$newItems = sfc_resolve_period($pdo1, 252, 2, 3, 0, $feeHeads);
sfst_assert(count($newItems) === 1 && $newItems[0]['ac_head_id'] === 1 && (float) $newItems[0]['dues'] === 8500.0, 'Brand-new student in combined 8500+3500 setting resolves ONLY 001 Admission fee (8,500.00)');

// -------------------------------------------------------------------------
// Scenario 2: Separate `New` and `Existing` settings for the same class
// -------------------------------------------------------------------------
$pdo2 = new SfstMockPDO();
$pdo2->tables['finance_account_heads'] = $feeHeads;
$pdo2->tables['students'] = $pdo1->tables['students'];
$pdo2->tables['finance_admission_fee_settings'] = [
    ['id' => 10, 'session_id' => 2, 'class_id' => 3, 'shift_id' => 0, 'section_id' => 0, 'gender' => '', 'applicability' => 'New',      'status' => 'Active'],
    ['id' => 11, 'session_id' => 2, 'class_id' => 3, 'shift_id' => 0, 'section_id' => 0, 'gender' => '', 'applicability' => 'Existing', 'status' => 'Active'],
];
$pdo2->tables['finance_admission_fee_items'] = [
    ['id' => 1, 'setting_id' => 10, 'ac_head_id' => 1, 'amount' => 8500.00],
    ['id' => 2, 'setting_id' => 10, 'ac_head_id' => 4, 'amount' => 200.00],
    ['id' => 3, 'setting_id' => 11, 'ac_head_id' => 3, 'amount' => 3500.00],
    ['id' => 4, 'setting_id' => 11, 'ac_head_id' => 4, 'amount' => 200.00],
];

$sepOld = sfc_resolve_period($pdo2, 250, 2, 3, 0, $feeHeads);
$sepNew = sfc_resolve_period($pdo2, 252, 2, 3, 0, $feeHeads);
sfst_assert(round(array_sum(array_column($sepOld, 'dues')), 2) === 3700.00, 'Separate Existing setting gives Old student Session Fee + ID Card (3,700.00)');
sfst_assert(round(array_sum(array_column($sepNew, 'dues')), 2) === 8700.00, 'Separate New setting gives New student Admission Fee + ID Card (8,700.00)');

// -------------------------------------------------------------------------
// Scenario 3: Demo / Fresh school with ONLY Admission Fee = 5000 (no Session Fee configured)
// -------------------------------------------------------------------------
$pdo3 = new SfstMockPDO();
$pdo3->tables['finance_account_heads'] = $feeHeads;
$pdo3->tables['students'] = $pdo1->tables['students'];
$pdo3->tables['finance_admission_fee_settings'] = [
    ['id' => 20, 'session_id' => 2, 'class_id' => 3, 'shift_id' => 0, 'section_id' => 0, 'gender' => '', 'applicability' => 'New', 'status' => 'Active'],
];
$pdo3->tables['finance_admission_fee_items'] = [
    ['id' => 1, 'setting_id' => 20, 'ac_head_id' => 1, 'amount' => 5000.00],
];
sfst_assert(count(sfc_resolve_period($pdo3, 250, 2, 3, 0, $feeHeads)) === 0, 'Old student is NOT charged New-only Admission Fee when no Session Fee is configured');
sfst_assert((float) (sfc_resolve_period($pdo3, 252, 2, 3, 0, $feeHeads)[0]['dues'] ?? 0) === 5000.00, 'New student gets 5,000.00 Admission Fee');

// -------------------------------------------------------------------------
// Scenario 4: Historical already-paid protection & per-student override
// -------------------------------------------------------------------------
$pdo4 = new SfstMockPDO();
$pdo4->tables['finance_account_heads'] = $feeHeads;
$pdo4->tables['students'] = $pdo1->tables['students'];
$pdo4->tables['finance_admission_fee_settings'] = $pdo1->tables['finance_admission_fee_settings'];
$pdo4->tables['finance_admission_fee_items'] = $pdo1->tables['finance_admission_fee_items'];
$pdo4->tables['finance_fee_collections'] = [
    ['student_id' => 250, 'session_id' => 2, 'period_type' => 'Admission', 'month' => 0, 'ac_head_id' => 1, 'amount' => 8500.00, 'status' => 'Paid'],
];
$histOld = sfc_resolve_period($pdo4, 250, 2, 3, 0, $feeHeads);
sfst_assert(count($histOld) === 2 && (float) $histOld[0]['paid'] === 8500.0 && (float) $histOld[0]['dues'] === 0.0, 'Historical already-paid head is preserved on paid receipts');

$pdo4->tables['finance_student_admission_fees'] = [
    ['student_id' => 250, 'session_id' => 2, 'ac_head_id' => 3, 'amount' => 2500.00],
];
$ovrOld = sfc_resolve_period($pdo4, 250, 2, 3, 0, $feeHeads);
sfst_assert(count($ovrOld) === 1 && $ovrOld[0]['ac_head_id'] === 3 && (float) $ovrOld[0]['dues'] === 2500.0, 'Explicit per-student override in finance_student_admission_fees wins cleanly');

// -------------------------------------------------------------------------
// Scenario 5: UI & Student List wiring assertions
// -------------------------------------------------------------------------
$ffcSrc = (string) file_get_contents(__DIR__ . '/../admin/finance_fees_collection.php');
sfst_assert(
    str_contains($ffcSrc, 'id="sfcPeriodZeroLabel"') && str_contains($ffcSrc, 'sfcUpdatePeriodZeroLabel'),
    'finance_fees_collection.php dynamically toggles Period 0 button label between Session Fee and Admission Fee'
);

$stlSrc = (string) file_get_contents(__DIR__ . '/../admin/student_list.php');
sfst_assert(
    str_contains($stlSrc, 'name="f_stu_type"') && str_contains($stlSrc, 'new_count') && str_contains($stlSrc, 'old_count') && str_contains($stlSrc, 'stl_type_url'),
    'student_list.php exposes New vs Old student filter (f_stu_type), summary counts (new_count / old_count), and Student Type badges'
);

echo "ALL SESSION FEE & STUDENT TYPE SPECS PASSED.\n";
