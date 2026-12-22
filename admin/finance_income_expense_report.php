<?php
// admin/finance_income_expense_report.php - Finance Module > Finance Reports > Annual / Period Income & Expense Report
// নির্দিষ্ট সময়সীমার (Monthly / Quarterly / Half-Yearly / Annual / Custom) সবগুলো আয় ও ব্যয়ের উৎস
// একত্রিত করে শ্রেণিভিত্তিক ফি আয়, উৎস/খাতভিত্তিক আয়-ব্যয় বিবরণী এবং মাসভিত্তিক সারাংশ প্রিন্টযোগ্য আকারে দেখায়।

require_once __DIR__ . '/../config/table_print.php';

function ie_esc($val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ie_money($n): string
{
    return number_format((float) $n, 2);
}

function ie_valid_date(string $d): bool
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return false;
    }
    $dt = DateTime::createFromFormat('Y-m-d', $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function ie_table_exists(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) {
        return $cache[$table];
    }
    try {
        $st = $pdo->prepare("SHOW TABLES LIKE ?");
        $st->execute([$table]);
        return $cache[$table] = (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        return $cache[$table] = false;
    }
}

function ie_col_exists(PDO $pdo, string $table, string $column): bool
{
    static $cache = [];
    $key = $table . '.' . $column;
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    if (!ie_table_exists($pdo, $table)) {
        return $cache[$key] = false;
    }
    try {
        $st = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
        $st->execute([$column]);
        return $cache[$key] = (bool) $st->fetchColumn();
    } catch (Throwable $e) {
        return $cache[$key] = false;
    }
}

// -----------------------------------------------------------
// ফিল্টার ইনপুট ও পিরিয়ড প্রিসেট
// -----------------------------------------------------------
$today = date('Y-m-d');
$cur_year = date('Y');

$preset_ranges = [
    'monthly'     => [date('Y-m-01'), date('Y-m-t')],
    'quarterly'   => [date('Y-m-01', strtotime('-2 months')), date('Y-m-t')],
    'half_yearly' => [date('Y-m-01', strtotime('-5 months')), date('Y-m-t')],
    'annual'      => [$cur_year . '-01-01', $cur_year . '-12-31'],
];

$preset_labels = [
    'monthly'     => 'Monthly (১ মাস)',
    'quarterly'   => 'Quarterly (৩ মাস)',
    'half_yearly' => 'Half-Yearly (৬ মাস)',
    'annual'      => 'Annual (বার্ষিক)',
    'custom'      => 'Custom Range (কাস্টম)',
];

$has_explicit_dates = isset($_GET['from_date']) || isset($_GET['to_date']);
$preset = trim((string) ($_GET['preset'] ?? ''));
if (!array_key_exists($preset, $preset_labels)) {
    $preset = $has_explicit_dates ? 'custom' : 'annual';
}

if ($preset !== 'custom' && isset($preset_ranges[$preset]) && !$has_explicit_dates) {
    [$from_date, $to_date] = $preset_ranges[$preset];
} else {
    $from_date = trim((string) ($_GET['from_date'] ?? $preset_ranges['annual'][0]));
    $to_date   = trim((string) ($_GET['to_date'] ?? $preset_ranges['annual'][1]));
    if (!ie_valid_date($from_date)) {
        $from_date = $preset_ranges['annual'][0];
    }
    if (!ie_valid_date($to_date)) {
        $to_date = $preset_ranges['annual'][1];
    }
    if ($preset !== 'custom' && isset($preset_ranges[$preset])) {
        if ([$from_date, $to_date] !== $preset_ranges[$preset]) {
            $preset = 'custom';
        }
    }
}

if (strtotime($from_date) > strtotime($to_date)) {
    [$from_date, $to_date] = [$to_date, $from_date];
}

// Branch scope (respecting branch_current_id / branch_apply_filter, plus All Branches selector for global Super Admin)
$locked_branch_id = branch_current_id();
$is_global_scope  = ($locked_branch_id === null && branch_is_super_admin());
$active_branches  = [];
if (ie_table_exists($pdo, 'branches')) {
    try {
        $active_branches = branch_list_active($pdo);
    } catch (Throwable $e) {
        $active_branches = [];
    }
}

$f_branch = 0;
if ($is_global_scope) {
    $req_branch = (int) ($_GET['f_branch'] ?? 0);
    if ($req_branch > 0) {
        foreach ($active_branches as $br) {
            if ((int) $br['id'] === $req_branch) {
                $f_branch = $req_branch;
                break;
            }
        }
    }
}

$branch_label = branch_current_name($pdo);
if ($is_global_scope && $f_branch > 0) {
    foreach ($active_branches as $br) {
        if ((int) $br['id'] === $f_branch) {
            $branch_label = (string) $br['branch_name'];
            break;
        }
    }
}
$effective_branch_id = $locked_branch_id !== null ? $locked_branch_id : ($f_branch > 0 ? $f_branch : null);

function ie_apply_branch(array &$where, array &$params, string $column, int $f_branch, bool $is_global_scope): void
{
    if ($is_global_scope && $f_branch > 0) {
        $where[]  = "$column = ?";
        $params[] = $f_branch;
        return;
    }
    branch_apply_filter($where, $params, $column);
}

// Optional Session & Class filter (for Class-wise Student Fee Income table)
$sessions = [];
if (ie_table_exists($pdo, 'academic_sessions')) {
    try {
        $sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
    } catch (Throwable $e) {
        $sessions = [];
    }
}
$classes = [];
if (ie_table_exists($pdo, 'academic_classes')) {
    try {
        $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
    } catch (Throwable $e) {
        $classes = [];
    }
}

$f_session = max(0, (int) ($_GET['f_session'] ?? 0));
$f_class   = max(0, (int) ($_GET['f_class'] ?? 0));
$f_session_name = '';
foreach ($sessions as $s) {
    if ((int) $s['id'] === $f_session) {
        $f_session_name = (string) $s['session_name'];
        break;
    }
}
$f_class_name = '';
foreach ($classes as $c) {
    if ((int) $c['id'] === $f_class) {
        $f_class_name = (string) $c['class_name'];
        break;
    }
}

// -----------------------------------------------------------
// Exam Fee হেড শনাক্তকরণ (exam_terms.exam_fee_head_id + নামের মিল)
// -----------------------------------------------------------
$exam_head_ids = [];
if (ie_table_exists($pdo, 'exam_terms') && ie_col_exists($pdo, 'exam_terms', 'exam_fee_head_id')) {
    try {
        $exam_head_ids = array_map('intval', $pdo->query(
            "SELECT DISTINCT exam_fee_head_id FROM exam_terms WHERE exam_fee_head_id IS NOT NULL AND exam_fee_head_id > 0"
        )->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        $exam_head_ids = [];
    }
}

function ie_classify_fee_bucket(string $fc_period, string $head_name, string $head_code, int $head_id, array $exam_head_ids): string
{
    $hn = strtolower($head_name);
    $hc = strtoupper($head_code);
    if (
        $fc_period === 'Admission'
        || strpos($hn, 'admission') !== false
        || strpos($head_name, 'ভর্তি') !== false
        || strpos($hc, 'ADM') === 0
    ) {
        return 'admission';
    }
    if (
        ($head_id > 0 && in_array($head_id, $exam_head_ids, true))
        || strpos($hn, 'exam') !== false
        || strpos($head_name, 'পরীক্ষা') !== false
        || strpos($hc, 'EXM') === 0
    ) {
        return 'exam_other';
    }
    if ($fc_period === 'Monthly') {
        return 'monthly';
    }
    return 'exam_other';
}

// -----------------------------------------------------------
// Section 1 + Student Fee Income সংগ্রহ
// -----------------------------------------------------------
$class_matrix = [];
foreach ($classes as $cl) {
    $cid = (int) $cl['id'];
    if ($f_class > 0 && $cid !== $f_class) {
        continue;
    }
    $class_matrix[$cid] = [
        'class_id'    => $cid,
        'class_name'  => (string) $cl['class_name'],
        'admission'   => 0.0,
        'monthly'     => 0.0,
        'exam_other'  => 0.0,
        'cash_total'  => 0.0,
        'scholarship' => 0.0,
    ];
}

$fee_head_breakdown = []; // key => ['category', 'head_name', 'cash_amt', 'sch_amt']
$fee_cash_total = 0.0;
$fee_scholarship_total = 0.0;

// মাসভিত্তিক ট্রেন্ড বাকেট (YYYY-MM => ['income' => float, 'expense' => float])
$monthly_trend = [];
$add_monthly = function (?string $ym, string $kind, float $amt) use (&$monthly_trend): void {
    if (!$ym || !preg_match('/^\d{4}-\d{2}$/', $ym) || abs($amt) < 0.0001) {
        return;
    }
    if (!isset($monthly_trend[$ym])) {
        $monthly_trend[$ym] = ['income' => 0.0, 'expense' => 0.0];
    }
    $monthly_trend[$ym][$kind] += $amt;
};

// ১) Class-wise Matrix (optional Session & Class filter প্রযোজ্য)
if (ie_table_exists($pdo, 'finance_fee_collections') && ie_table_exists($pdo, 'students')) {
    try {
        $has_fc_branch = ie_col_exists($pdo, 'finance_fee_collections', 'branch_id');
        $has_heads_tbl = ie_table_exists($pdo, 'finance_account_heads');
        $br_col = $has_fc_branch ? 'COALESCE(NULLIF(fc.branch_id, 0), s.branch_id)' : 's.branch_id';

        $cw_where  = ["fc.status = 'Paid'", 'DATE(fc.collected_at) BETWEEN ? AND ?'];
        $cw_params = [$from_date, $to_date];
        ie_apply_branch($cw_where, $cw_params, $br_col, $f_branch, $is_global_scope);
        if ($f_session > 0) {
            $cw_where[]  = 'fc.session_id = ?';
            $cw_params[] = $f_session;
        }
        if ($f_class > 0) {
            $cw_where[]  = 's.class_id = ?';
            $cw_params[] = $f_class;
        }

        $head_select = $has_heads_tbl
            ? "COALESCE(ah.ac_head, '') AS head_name_val, COALESCE(ah.ac_code, '') AS head_code_val"
            : "'' AS head_name_val, '' AS head_code_val";
        $head_join = $has_heads_tbl
            ? "LEFT JOIN finance_account_heads ah ON ah.id = fc.ac_head_id"
            : "";

        $cw_sql = "SELECT COALESCE(s.class_id, 0) AS stu_class_id,
                          COALESCE(c.class_name, 'Unassigned / Other') AS stu_class_name,
                          fc.period_type,
                          COALESCE(fc.ac_head_id, 0) AS fee_head_id,
                          $head_select,
                          CASE WHEN fc.payment_method LIKE 'Scholarship-%' THEN 1 ELSE 0 END AS is_sch,
                          SUM(fc.amount) AS amt
                   FROM finance_fee_collections fc
                   LEFT JOIN students s ON s.id = fc.student_id
                   LEFT JOIN academic_classes c ON c.id = s.class_id
                   $head_join
                   WHERE " . implode(' AND ', $cw_where) . "
                   GROUP BY stu_class_id, stu_class_name, fc.period_type, fee_head_id, head_name_val, head_code_val, is_sch";

        $cw_stmt = $pdo->prepare($cw_sql);
        $cw_stmt->execute($cw_params);

        foreach ($cw_stmt->fetchAll() as $r) {
            $cid = (int) $r['stu_class_id'];
            $amt = (float) $r['amt'];
            if (abs($amt) < 0.0001) {
                continue;
            }
            if (!isset($class_matrix[$cid])) {
                if ($f_class > 0 && $cid !== $f_class) {
                    continue;
                }
                $class_matrix[$cid] = [
                    'class_id'    => $cid,
                    'class_name'  => (string) ($r['stu_class_name'] ?: 'Unassigned / Other'),
                    'admission'   => 0.0,
                    'monthly'     => 0.0,
                    'exam_other'  => 0.0,
                    'cash_total'  => 0.0,
                    'scholarship' => 0.0,
                ];
            }
            if ((int) $r['is_sch'] === 1) {
                $class_matrix[$cid]['scholarship'] += $amt;
            } else {
                $bucket = ie_classify_fee_bucket(
                    (string) $r['period_type'],
                    (string) $r['head_name_val'],
                    (string) $r['head_code_val'],
                    (int) $r['fee_head_id'],
                    $exam_head_ids
                );
                $class_matrix[$cid][$bucket] += $amt;
                $class_matrix[$cid]['cash_total'] += $amt;
            }
        }

        // ২) পূর্ণাঙ্গ Student Fee Income (Account Head + Month অনুযায়ী, Session/Class ফিল্টার ছাড়াই পুরো প্রতিষ্ঠানের আয় হিসেবে)
        $fc_where  = ["fc.status = 'Paid'", 'DATE(fc.collected_at) BETWEEN ? AND ?'];
        $fc_params = [$from_date, $to_date];
        ie_apply_branch($fc_where, $fc_params, $br_col, $f_branch, $is_global_scope);

        $fc_sql = "SELECT DATE_FORMAT(fc.collected_at, '%Y-%m') AS ym,
                          fc.period_type,
                          COALESCE(fc.ac_head_id, 0) AS fee_head_id,
                          $head_select,
                          CASE WHEN fc.payment_method LIKE 'Scholarship-%' THEN 1 ELSE 0 END AS is_sch,
                          SUM(fc.amount) AS amt
                   FROM finance_fee_collections fc
                   LEFT JOIN students s ON s.id = fc.student_id
                   $head_join
                   WHERE " . implode(' AND ', $fc_where) . "
                   GROUP BY ym, fc.period_type, fee_head_id, head_name_val, head_code_val, is_sch";

        $fc_stmt = $pdo->prepare($fc_sql);
        $fc_stmt->execute($fc_params);
        foreach ($fc_stmt->fetchAll() as $r) {
            $amt    = (float) $r['amt'];
            $hid    = (int) $r['fee_head_id'];
            $is_sch = ((int) $r['is_sch'] === 1);
            $bucket = ie_classify_fee_bucket(
                (string) $r['period_type'],
                (string) $r['head_name_val'],
                (string) $r['head_code_val'],
                $hid,
                $exam_head_ids
            );
            $cat_label = $bucket === 'admission'
                ? 'Admission Fee'
                : ($bucket === 'exam_other' ? 'Exam & Other Fee' : 'Monthly Tuition / Subject Fee');
            $hlabel = trim((string) $r['head_name_val']) !== ''
                ? (($r['head_code_val'] !== '' ? $r['head_code_val'] . ' - ' : '') . $r['head_name_val'])
                : ($cat_label . ' (Unassigned)');

            $bkey = $bucket . '|' . $hid . '|' . $hlabel;
            if (!isset($fee_head_breakdown[$bkey])) {
                $fee_head_breakdown[$bkey] = [
                    'category'  => $cat_label,
                    'head_name' => $hlabel,
                    'cash_amt'  => 0.0,
                    'sch_amt'   => 0.0,
                ];
            }
            if ($is_sch) {
                $fee_head_breakdown[$bkey]['sch_amt'] += $amt;
                $fee_scholarship_total += $amt;
            } else {
                $fee_head_breakdown[$bkey]['cash_amt'] += $amt;
                $fee_cash_total += $amt;
                $add_monthly((string) $r['ym'], 'income', $amt);
            }
        }
    } catch (Throwable $e) {
        error_log('income_expense_report fee_collections: ' . $e->getMessage());
    }
}

$class_totals = ['admission' => 0.0, 'monthly' => 0.0, 'exam_other' => 0.0, 'cash_total' => 0.0, 'scholarship' => 0.0];
foreach ($class_matrix as $cm) {
    $class_totals['admission']   += $cm['admission'];
    $class_totals['monthly']     += $cm['monthly'];
    $class_totals['exam_other']  += $cm['exam_other'];
    $class_totals['cash_total']  += $cm['cash_total'];
    $class_totals['scholarship'] += $cm['scholarship'];
}

// -----------------------------------------------------------
// Section 2: Income & Expense Items সংগ্রহ (সব মডিউল গার্ডসহ)
// -----------------------------------------------------------
$income_items  = []; // ['source' => ..., 'head' => ..., 'amount' => float]
$expense_items = []; // ['source' => ..., 'head' => ..., 'amount' => float]
$report_notes  = [];

// Student Fee Collections (Cash/Bank/Online) — হেডভিত্তিক যোগ করা
uasort($fee_head_breakdown, fn($a, $b) => [$a['category'], $a['head_name']] <=> [$b['category'], $b['head_name']]);
foreach ($fee_head_breakdown as $fb) {
    if ($fb['cash_amt'] > 0.004) {
        $income_items[] = [
            'source' => 'Student Fees (' . $fb['category'] . ')',
            'head'   => $fb['head_name'],
            'amount' => $fb['cash_amt'],
        ];
    }
}

// Receive & Payment Vouchers (finance_vouchers + finance_voucher_details)
if (ie_table_exists($pdo, 'finance_vouchers') && ie_table_exists($pdo, 'finance_voucher_details')) {
    try {
        $has_v_branch  = ie_col_exists($pdo, 'finance_vouchers', 'branch_id');
        $has_heads_tbl = ie_table_exists($pdo, 'finance_account_heads');
        $vw = ['v.transaction_date BETWEEN ? AND ?'];
        $vp = [$from_date, $to_date];
        if ($has_v_branch) {
            ie_apply_branch($vw, $vp, 'v.branch_id', $f_branch, $is_global_scope);
        }
        $ah_sel  = $has_heads_tbl ? "COALESCE(ah.ac_head, 'Uncategorized Head') AS head_name_val, COALESCE(ah.ac_code, '') AS head_code_val" : "'Uncategorized Head' AS head_name_val, '' AS head_code_val";
        $ah_join = $has_heads_tbl ? "LEFT JOIN finance_account_heads ah ON ah.id = d.ac_head_id" : "";

        $vstmt = $pdo->prepare(
            "SELECT v.voucher_type,
                    DATE_FORMAT(v.transaction_date, '%Y-%m') AS ym,
                    d.ac_head_id,
                    $ah_sel,
                    SUM(d.amount) AS amt
             FROM finance_vouchers v
             JOIN finance_voucher_details d ON d.voucher_id = v.id
             $ah_join
             WHERE " . implode(' AND ', $vw) . " AND v.voucher_type IN ('Receive', 'Payment')
             GROUP BY v.voucher_type, ym, d.ac_head_id, head_name_val, head_code_val"
        );
        $vstmt->execute($vp);

        $v_acc = ['Receive' => [], 'Payment' => []];
        foreach ($vstmt->fetchAll() as $r) {
            $vt  = (string) $r['voucher_type'];
            $amt = (float) $r['amt'];
            if (abs($amt) < 0.0001) {
                continue;
            }
            $lbl = trim(($r['head_code_val'] !== '' ? $r['head_code_val'] . ' - ' : '') . $r['head_name_val']);
            $v_acc[$vt][$lbl] = ($v_acc[$vt][$lbl] ?? 0.0) + $amt;
            $add_monthly((string) $r['ym'], $vt === 'Receive' ? 'income' : 'expense', $amt);
        }
        ksort($v_acc['Receive']);
        foreach ($v_acc['Receive'] as $h => $amt) {
            if ($amt > 0.004) {
                $income_items[] = ['source' => 'Receive Voucher', 'head' => $h, 'amount' => $amt];
            }
        }
        ksort($v_acc['Payment']);
        foreach ($v_acc['Payment'] as $h => $amt) {
            if ($amt > 0.004) {
                $expense_items[] = ['source' => 'Payment Voucher', 'head' => $h, 'amount' => $amt];
            }
        }
    } catch (Throwable $e) {
        error_log('income_expense_report vouchers: ' . $e->getMessage());
    }
}

// Transport Fees — Student
if (ie_table_exists($pdo, 'transport_fee_payments') && ie_table_exists($pdo, 'transport_fee_invoices') && ie_table_exists($pdo, 'students')) {
    try {
        $tw = ['DATE(p.paid_at) BETWEEN ? AND ?'];
        $tp = [$from_date, $to_date];
        ie_apply_branch($tw, $tp, 's.branch_id', $f_branch, $is_global_scope);
        $tst = $pdo->prepare(
            "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS amt
             FROM transport_fee_payments p
             JOIN transport_fee_invoices inv ON inv.id = p.invoice_id
             LEFT JOIN students s ON s.id = inv.student_id
             WHERE " . implode(' AND ', $tw) . "
             GROUP BY ym"
        );
        $tst->execute($tp);
        $tr_stu_sum = 0.0;
        foreach ($tst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $tr_stu_sum += $amt;
            $add_monthly((string) $r['ym'], 'income', $amt);
        }
        if ($tr_stu_sum > 0.004) {
            $income_items[] = ['source' => 'Transport Module', 'head' => 'Student Transport Fee Collections', 'amount' => $tr_stu_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report transport_stu: ' . $e->getMessage());
    }
}

// Transport Fees — Staff
if (ie_table_exists($pdo, 'transport_staff_fee_payments') && ie_table_exists($pdo, 'transport_staff_fee_invoices') && ie_table_exists($pdo, 'employees')) {
    try {
        $tsw = ['DATE(p.paid_at) BETWEEN ? AND ?'];
        $tsp = [$from_date, $to_date];
        ie_apply_branch($tsw, $tsp, 'e.branch_id', $f_branch, $is_global_scope);
        $tsst = $pdo->prepare(
            "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS amt
             FROM transport_staff_fee_payments p
             JOIN transport_staff_fee_invoices inv ON inv.id = p.invoice_id
             LEFT JOIN employees e ON e.id = inv.employee_id
             WHERE " . implode(' AND ', $tsw) . "
             GROUP BY ym"
        );
        $tsst->execute($tsp);
        $tr_emp_sum = 0.0;
        foreach ($tsst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $tr_emp_sum += $amt;
            $add_monthly((string) $r['ym'], 'income', $amt);
        }
        if ($tr_emp_sum > 0.004) {
            $income_items[] = ['source' => 'Transport Module', 'head' => 'Staff Transport Fee Collections', 'amount' => $tr_emp_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report transport_staff: ' . $e->getMessage());
    }
}

// Canteen Sales
if (ie_table_exists($pdo, 'canteen_sale_payments') && ie_table_exists($pdo, 'canteen_sales')) {
    try {
        $csw = ['DATE(p.paid_at) BETWEEN ? AND ?'];
        $csp = [$from_date, $to_date];
        if (ie_col_exists($pdo, 'canteen_sales', 'branch_id')) {
            ie_apply_branch($csw, $csp, 'cs.branch_id', $f_branch, $is_global_scope);
        }
        $csst = $pdo->prepare(
            "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS amt
             FROM canteen_sale_payments p
             JOIN canteen_sales cs ON cs.id = p.sale_id
             WHERE " . implode(' AND ', $csw) . "
             GROUP BY ym"
        );
        $csst->execute($csp);
        $can_sale_sum = 0.0;
        foreach ($csst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $can_sale_sum += $amt;
            $add_monthly((string) $r['ym'], 'income', $amt);
        }
        if ($can_sale_sum > 0.004) {
            $income_items[] = ['source' => 'Canteen Module', 'head' => 'Canteen Sales Payments (Net of Refunds)', 'amount' => $can_sale_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report canteen_sales: ' . $e->getMessage());
    }
}

// Inventory / Store Sales
if (ie_table_exists($pdo, 'inv_sale_payments') && ie_table_exists($pdo, 'sales_invoices')) {
    try {
        $isw = ['DATE(p.paid_at) BETWEEN ? AND ?'];
        $isp = [$from_date, $to_date];
        if (ie_col_exists($pdo, 'sales_invoices', 'branch_id')) {
            ie_apply_branch($isw, $isp, 'si.branch_id', $f_branch, $is_global_scope);
        }
        $isst = $pdo->prepare(
            "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS amt
             FROM inv_sale_payments p
             JOIN sales_invoices si ON si.id = p.sale_id
             WHERE " . implode(' AND ', $isw) . "
             GROUP BY ym"
        );
        $isst->execute($isp);
        $inv_sale_sum = 0.0;
        foreach ($isst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $inv_sale_sum += $amt;
            $add_monthly((string) $r['ym'], 'income', $amt);
        }
        if ($inv_sale_sum > 0.004) {
            $income_items[] = ['source' => 'Inventory / Store', 'head' => 'Store Sales Payments (Net of Refunds)', 'amount' => $inv_sale_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report inv_sales: ' . $e->getMessage());
    }
}

// Library Fines
if (ie_table_exists($pdo, 'library_issues') && ie_table_exists($pdo, 'students')) {
    try {
        $lw = ['li.fine_paid = 1', 'li.fine_amount > 0', 'li.return_date BETWEEN ? AND ?'];
        $lp = [$from_date, $to_date];
        ie_apply_branch($lw, $lp, 's.branch_id', $f_branch, $is_global_scope);
        $lst = $pdo->prepare(
            "SELECT DATE_FORMAT(li.return_date, '%Y-%m') AS ym, SUM(li.fine_amount) AS amt
             FROM library_issues li
             LEFT JOIN students s ON s.id = li.student_id
             WHERE " . implode(' AND ', $lw) . "
             GROUP BY ym"
        );
        $lst->execute($lp);
        $lib_sum = 0.0;
        foreach ($lst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $lib_sum += $amt;
            $add_monthly((string) $r['ym'], 'income', $amt);
        }
        if ($lib_sum > 0.004) {
            $income_items[] = ['source' => 'Library Module', 'head' => 'Library Late / Damage Fines Collected', 'amount' => $lib_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report library: ' . $e->getMessage());
    }
}

// -----------------------------------------------------------
// Expense Sources
// -----------------------------------------------------------

// Payroll Salary Payments
if (
    ie_table_exists($pdo, 'payroll_salary_sheet_items')
    && ie_table_exists($pdo, 'payroll_salary_sheets')
    && ie_col_exists($pdo, 'payroll_salary_sheet_items', 'payment_status')
) {
    try {
        $has_pss_branch = ie_col_exists($pdo, 'payroll_salary_sheets', 'branch_id');
        $has_emp_tbl    = ie_table_exists($pdo, 'employees');
        $pay_date_expr  = ie_col_exists($pdo, 'payroll_salary_sheet_items', 'payment_date')
            ? (ie_col_exists($pdo, 'payroll_salary_sheet_items', 'paid_at')
                ? 'COALESCE(psi.payment_date, DATE(psi.paid_at))'
                : 'psi.payment_date')
            : (ie_col_exists($pdo, 'payroll_salary_sheet_items', 'paid_at') ? 'DATE(psi.paid_at)' : null);

        if ($pay_date_expr !== null) {
            $pw = ["psi.payment_status = 'Paid'", "$pay_date_expr BETWEEN ? AND ?"];
            $pp = [$from_date, $to_date];
            $emp_join = $has_emp_tbl ? "LEFT JOIN employees e ON e.id = psi.employee_id" : "";
            if ($has_pss_branch && $has_emp_tbl) {
                ie_apply_branch($pw, $pp, 'COALESCE(pss.branch_id, e.branch_id)', $f_branch, $is_global_scope);
            } elseif ($has_pss_branch) {
                ie_apply_branch($pw, $pp, 'pss.branch_id', $f_branch, $is_global_scope);
            } elseif ($has_emp_tbl) {
                ie_apply_branch($pw, $pp, 'e.branch_id', $f_branch, $is_global_scope);
            }
            $pst = $pdo->prepare(
                "SELECT DATE_FORMAT($pay_date_expr, '%Y-%m') AS ym, SUM(psi.net_salary) AS amt
                 FROM payroll_salary_sheet_items psi
                 JOIN payroll_salary_sheets pss ON pss.id = psi.sheet_id
                 $emp_join
                 WHERE " . implode(' AND ', $pw) . "
                 GROUP BY ym"
            );
            $pst->execute($pp);
            $pay_sum = 0.0;
            foreach ($pst->fetchAll() as $r) {
                $amt = (float) $r['amt'];
                $pay_sum += $amt;
                $add_monthly((string) $r['ym'], 'expense', $amt);
            }
            if ($pay_sum > 0.004) {
                $expense_items[] = ['source' => 'HR / Payroll', 'head' => 'Employee Salary Payments (Paid)', 'amount' => $pay_sum];
            }
        }
    } catch (Throwable $e) {
        error_log('income_expense_report payroll: ' . $e->getMessage());
    }
}

// Scholarship Cash Disbursement (cash_amount only — adjusted_amount is non-cash fee offset)
if (ie_table_exists($pdo, 'scholarship_disbursements') && ie_table_exists($pdo, 'students')) {
    try {
        $sdw = ['DATE(sd.disbursed_at) BETWEEN ? AND ?', 'sd.cash_amount > 0'];
        $sdp = [$from_date, $to_date];
        ie_apply_branch($sdw, $sdp, 's.branch_id', $f_branch, $is_global_scope);
        $sdst = $pdo->prepare(
            "SELECT DATE_FORMAT(sd.disbursed_at, '%Y-%m') AS ym, SUM(sd.cash_amount) AS amt
             FROM scholarship_disbursements sd
             LEFT JOIN students s ON s.id = sd.student_id
             WHERE " . implode(' AND ', $sdw) . "
             GROUP BY ym"
        );
        $sdst->execute($sdp);
        $sch_cash_sum = 0.0;
        foreach ($sdst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $sch_cash_sum += $amt;
            $add_monthly((string) $r['ym'], 'expense', $amt);
        }
        if ($sch_cash_sum > 0.004) {
            $expense_items[] = ['source' => 'Scholarship', 'head' => 'Scholarship Cash Disbursements', 'amount' => $sch_cash_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report scholarship: ' . $e->getMessage());
    }
}

// Poor Fund / Aid (voucher_id IS NULL only, avoiding double count with finance_vouchers)
if (ie_table_exists($pdo, 'poor_fund_aids') && ie_table_exists($pdo, 'students')) {
    try {
        $pfw = ['pf.voucher_id IS NULL', 'DATE(pf.given_at) BETWEEN ? AND ?', 'pf.amount > 0'];
        $pfp = [$from_date, $to_date];
        ie_apply_branch($pfw, $pfp, 's.branch_id', $f_branch, $is_global_scope);
        $pfst = $pdo->prepare(
            "SELECT DATE_FORMAT(pf.given_at, '%Y-%m') AS ym, SUM(pf.amount) AS amt
             FROM poor_fund_aids pf
             LEFT JOIN students s ON s.id = pf.student_id
             WHERE " . implode(' AND ', $pfw) . "
             GROUP BY ym"
        );
        $pfst->execute($pfp);
        $pf_sum = 0.0;
        foreach ($pfst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $pf_sum += $amt;
            $add_monthly((string) $r['ym'], 'expense', $amt);
        }
        if ($pf_sum > 0.004) {
            $expense_items[] = ['source' => 'Poor Fund / Aid', 'head' => 'Direct Poor Fund Aid (Non-Voucher)', 'amount' => $pf_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report poor_fund: ' . $e->getMessage());
    }
}

// Canteen Purchases
if (ie_table_exists($pdo, 'canteen_supplier_payments') && ie_table_exists($pdo, 'canteen_purchases')) {
    try {
        $cpw = ['DATE(p.paid_at) BETWEEN ? AND ?'];
        $cpp = [$from_date, $to_date];
        if (ie_col_exists($pdo, 'canteen_purchases', 'branch_id')) {
            ie_apply_branch($cpw, $cpp, 'cp.branch_id', $f_branch, $is_global_scope);
        }
        $cpst = $pdo->prepare(
            "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS amt
             FROM canteen_supplier_payments p
             JOIN canteen_purchases cp ON cp.id = p.purchase_id
             WHERE " . implode(' AND ', $cpw) . "
             GROUP BY ym"
        );
        $cpst->execute($cpp);
        $can_pur_sum = 0.0;
        foreach ($cpst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $can_pur_sum += $amt;
            $add_monthly((string) $r['ym'], 'expense', $amt);
        }
        if ($can_pur_sum > 0.004) {
            $expense_items[] = ['source' => 'Canteen Module', 'head' => 'Canteen Raw Material Purchase Payments', 'amount' => $can_pur_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report canteen_purchases: ' . $e->getMessage());
    }
}

// Inventory Purchases
if (ie_table_exists($pdo, 'inv_supplier_payments') && ie_table_exists($pdo, 'inv_purchases')) {
    try {
        $ipw = ['DATE(p.paid_at) BETWEEN ? AND ?'];
        $ipp = [$from_date, $to_date];
        if (ie_col_exists($pdo, 'inv_purchases', 'branch_id')) {
            ie_apply_branch($ipw, $ipp, 'ip.branch_id', $f_branch, $is_global_scope);
        }
        $ipst = $pdo->prepare(
            "SELECT DATE_FORMAT(p.paid_at, '%Y-%m') AS ym, SUM(p.amount) AS amt
             FROM inv_supplier_payments p
             JOIN inv_purchases ip ON ip.id = p.purchase_id
             WHERE " . implode(' AND ', $ipw) . "
             GROUP BY ym"
        );
        $ipst->execute($ipp);
        $inv_pur_sum = 0.0;
        foreach ($ipst->fetchAll() as $r) {
            $amt = (float) $r['amt'];
            $inv_pur_sum += $amt;
            $add_monthly((string) $r['ym'], 'expense', $amt);
        }
        if ($inv_pur_sum > 0.004) {
            $expense_items[] = ['source' => 'Inventory / Store', 'head' => 'Store / Inventory Supplier Payments', 'amount' => $inv_pur_sum];
        }
    } catch (Throwable $e) {
        error_log('income_expense_report inv_purchases: ' . $e->getMessage());
    }
}

// Accounts Vendor Payments
if (ie_table_exists($pdo, 'accounts_vendor_payments')) {
    try {
        $has_avp_branch = ie_col_exists($pdo, 'accounts_vendor_payments', 'branch_id');
        $is_multi_br    = function_exists('branch_multi_branch_mode') && branch_multi_branch_mode($pdo);
        if (!$has_avp_branch && $effective_branch_id !== null && $is_multi_br) {
            $report_notes[] = 'Accounts Vendor Payments গ্লোবাল অ্যাকাউন্টস মডিউলের আওতাধীন (branch-scoped নয়) — All Branches ভিউতে অন্তর্ভুক্ত থাকে।';
        } else {
            $avw = ['avp.payment_date BETWEEN ? AND ?'];
            $avp = [$from_date, $to_date];
            if ($has_avp_branch) {
                ie_apply_branch($avw, $avp, 'avp.branch_id', $f_branch, $is_global_scope);
            }
            $avst = $pdo->prepare(
                "SELECT DATE_FORMAT(avp.payment_date, '%Y-%m') AS ym, SUM(avp.amount) AS amt
                 FROM accounts_vendor_payments avp
                 WHERE " . implode(' AND ', $avw) . "
                 GROUP BY ym"
            );
            $avst->execute($avp);
            $av_sum = 0.0;
            foreach ($avst->fetchAll() as $r) {
                $amt = (float) $r['amt'];
                $av_sum += $amt;
                $add_monthly((string) $r['ym'], 'expense', $amt);
            }
            if ($av_sum > 0.004) {
                $expense_items[] = ['source' => 'Accounts Payable', 'head' => 'Vendor Bill Payments', 'amount' => $av_sum];
            }
        }
    } catch (Throwable $e) {
        error_log('income_expense_report vendor_payments: ' . $e->getMessage());
    }
}

$total_income  = 0.0;
foreach ($income_items as $it) {
    $total_income += $it['amount'];
}
$total_expense = 0.0;
foreach ($expense_items as $ex) {
    $total_expense += $ex['amount'];
}
$net_result = $total_income - $total_expense;

// -----------------------------------------------------------
// Section 3: Month-by-Month Trend সিরিয়াল তৈরি (from_date .. to_date)
// -----------------------------------------------------------
$month_rows = [];
try {
    $m_cur = new DateTime(substr($from_date, 0, 7) . '-01');
    $m_end = new DateTime(substr($to_date, 0, 7) . '-01');
    $guard = 0;
    while ($m_cur <= $m_end && $guard < 60) {
        $ym = $m_cur->format('Y-m');
        $inc = $monthly_trend[$ym]['income'] ?? 0.0;
        $exp = $monthly_trend[$ym]['expense'] ?? 0.0;
        $month_rows[] = [
            'ym'      => $ym,
            'label'   => $m_cur->format('F Y'),
            'income'  => $inc,
            'expense' => $exp,
            'net'     => $inc - $exp,
        ];
        $m_cur->modify('+1 month');
        $guard++;
    }
    // যদি রেঞ্জ ৬০ মাসের বেশি হয় ও তার বাইরে কোনো ট্রানজেকশন থাকে, সেগুলোও যোগ করা
    foreach ($monthly_trend as $ym => $vals) {
        $found = false;
        foreach ($month_rows as $mr) {
            if ($mr['ym'] === $ym) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $month_rows[] = [
                'ym'      => $ym,
                'label'   => date('F Y', strtotime($ym . '-01')),
                'income'  => $vals['income'],
                'expense' => $vals['expense'],
                'net'     => $vals['income'] - $vals['expense'],
            ];
        }
    }
    usort($month_rows, fn($a, $b) => strcmp($a['ym'], $b['ym']));
} catch (Throwable $e) {
    $month_rows = [];
}

$period_days = (int) ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;
$print_subtitle = 'Period: ' . date('d M Y', strtotime($from_date)) . ' to ' . date('d M Y', strtotime($to_date))
    . ' | Branch: ' . $branch_label
    . ($f_session_name !== '' ? ' | Session (Fee Table): ' . $f_session_name : '')
    . ($f_class_name !== '' ? ' | Class (Fee Table): ' . $f_class_name : '');
?>

<?php echo tprint_page_css('landscape', 10); ?>
<style>
    .ie-kpi-card {
        border-radius: 10px;
        padding: 16px 18px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        height: 100%;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
    }
    .ie-kpi-label {
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 4px;
    }
    .ie-kpi-value {
        font-size: 22px;
        font-weight: 800;
        line-height: 1.2;
    }
    .ie-kpi-sub {
        font-size: 11.5px;
        color: #64748b;
        margin-top: 4px;
    }
    .ie-kpi-income { border-left: 4px solid #16a34a; background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%); }
    .ie-kpi-expense { border-left: 4px solid #dc2626; background: linear-gradient(135deg, #ffffff 0%, #fef2f2 100%); }
    .ie-kpi-surplus { border-left: 4px solid #0284c7; background: linear-gradient(135deg, #ffffff 0%, #f0f9ff 100%); }
    .ie-kpi-deficit { border-left: 4px solid #d97706; background: linear-gradient(135deg, #ffffff 0%, #fffbeb 100%); }
    .ie-kpi-period { border-left: 4px solid #1e3a8a; background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%); }

    .ie-section-title {
        font-size: 15px;
        font-weight: 700;
        color: #1e3a8a;
        border-bottom: 2px solid #e2e8f0;
        padding-bottom: 6px;
        margin-bottom: 12px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
    }
    .ie-sig-wrap {
        display: flex;
        justify-content: space-between;
        gap: 24px;
        margin-top: 64px;
        margin-bottom: 24px;
        page-break-inside: avoid;
        break-inside: avoid;
    }
    .ie-sig-box {
        flex: 1 1 0;
        text-align: center;
        padding-top: 8px;
        border-top: 1px solid #334155;
        font-size: 12px;
        font-weight: 600;
        color: #1e293b;
    }
    @media print {
        .ie-kpi-row {
            display: flex !important;
            flex-wrap: nowrap !important;
            gap: 8px !important;
        }
        .ie-kpi-row > div {
            flex: 1 1 0 !important;
            width: 25% !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        .ie-kpi-card {
            padding: 8px 10px !important;
            box-shadow: none !important;
        }
        .ie-kpi-value { font-size: 15px !important; }
        .ie-kpi-label { font-size: 10px !important; }
        .ie-kpi-sub { font-size: 9.5px !important; }
        .ie-split-row {
            display: flex !important;
            flex-wrap: nowrap !important;
            gap: 12px !important;
        }
        .ie-split-row > .col-lg-6 {
            width: 50% !important;
            flex: 0 0 50% !important;
            padding-left: 0 !important;
            padding-right: 0 !important;
        }
        .ie-section-break {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .ie-sig-wrap {
            margin-top: 64px !important;
            margin-bottom: 28px !important;
        }
    }
</style>

<div class="card-custom mb-3 no-print">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-file-invoice-dollar text-primary me-2"></i>বার্ষিক / সময়সীমাভিত্তিক পূর্ণাঙ্গ আয়-ব্যয় রিপোর্ট</h4>
            <p class="text-muted small mb-0">Annual / Period Income &amp; Expense Report — ফি কালেকশন, ভাউচার, ট্রান্সপোর্ট, ক্যান্টিন, ইনভেন্টরি, লাইব্রেরি, বেতন ও বৃত্তির পূর্ণাঙ্গ হিসাব।</p>
        </div>
        <a href="index.php?page=finance_income_expense_report" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left me-1"></i> Reset</a>
    </div>

    <form method="GET" action="index.php" id="ieFilterForm" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="finance_income_expense_report">
        <input type="hidden" name="preset" id="iePresetInput" value="<?php echo ie_esc($preset); ?>">

        <div class="col-12 mb-1">
            <label class="form-label fw-bold small text-secondary mb-1">দ্রুত সময়সীমা (Quick Period Presets):</label>
            <div class="d-flex flex-wrap gap-1" role="group" aria-label="Period Presets">
                <?php foreach ($preset_labels as $pk => $plbl):
                    $is_act = ($preset === $pk);
                ?>
                    <button type="button"
                            class="btn btn-sm ie-preset-btn <?php echo $is_act ? 'btn-primary fw-bold' : 'btn-outline-primary'; ?>"
                            data-preset="<?php echo ie_esc($pk); ?>"
                            <?php if (isset($preset_ranges[$pk])): ?>
                                data-from="<?php echo ie_esc($preset_ranges[$pk][0]); ?>"
                                data-to="<?php echo ie_esc($preset_ranges[$pk][1]); ?>"
                            <?php endif; ?>>
                        <?php echo ie_esc($plbl); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <div class="col-sm-6 col-md-2">
            <label class="form-label fw-bold small mb-1">শুরুর তারিখ (From)</label>
            <input type="date" name="from_date" id="ieFromDate" class="form-control form-control-sm" value="<?php echo ie_esc($from_date); ?>" required>
        </div>
        <div class="col-sm-6 col-md-2">
            <label class="form-label fw-bold small mb-1">শেষ তারিখ (To)</label>
            <input type="date" name="to_date" id="ieToDate" class="form-control form-control-sm" value="<?php echo ie_esc($to_date); ?>" required>
        </div>

        <div class="col-sm-6 col-md-2">
            <label class="form-label fw-bold small mb-1">শাখা (Branch)</label>
            <?php if ($is_global_scope): ?>
                <select name="f_branch" class="form-select form-select-sm">
                    <option value="0">All Branches (সকল শাখা)</option>
                    <?php foreach ($active_branches as $br): ?>
                        <option value="<?php echo (int) $br['id']; ?>" <?php echo $f_branch === (int) $br['id'] ? 'selected' : ''; ?>>
                            <?php echo ie_esc($br['branch_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <input type="text" class="form-control form-control-sm bg-light" value="<?php echo ie_esc($branch_label); ?>" readonly>
            <?php endif; ?>
        </div>

        <div class="col-sm-6 col-md-2">
            <label class="form-label fw-bold small mb-1">Session <span class="text-muted fw-normal">(Fee Table)</span></label>
            <select name="f_session" class="form-select form-select-sm">
                <option value="0">All Sessions</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>>
                        <?php echo ie_esc($s['session_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-sm-6 col-md-2">
            <label class="form-label fw-bold small mb-1">Class <span class="text-muted fw-normal">(Fee Table)</span></label>
            <select name="f_class" class="form-select form-select-sm">
                <option value="0">All Active Classes</option>
                <?php foreach ($classes as $cl): ?>
                    <option value="<?php echo (int) $cl['id']; ?>" <?php echo $f_class === (int) $cl['id'] ? 'selected' : ''; ?>>
                        <?php echo ie_esc($cl['class_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="col-sm-6 col-md-2">
            <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold">
                <i class="fa-solid fa-magnifying-glass me-1"></i> রিপোর্ট দেখুন
            </button>
        </div>
    </form>

    <script>
    (function () {
        var form = document.getElementById('ieFilterForm');
        var presetIn = document.getElementById('iePresetInput');
        var fromIn = document.getElementById('ieFromDate');
        var toIn = document.getElementById('ieToDate');
        if (!form || !presetIn || !fromIn || !toIn) return;

        form.querySelectorAll('.ie-preset-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var p = btn.getAttribute('data-preset') || 'custom';
                presetIn.value = p;
                if (p !== 'custom') {
                    var df = btn.getAttribute('data-from');
                    var dt = btn.getAttribute('data-to');
                    if (df) fromIn.value = df;
                    if (dt) toIn.value = dt;
                    form.submit();
                } else {
                    form.querySelectorAll('.ie-preset-btn').forEach(function (b) {
                        b.classList.remove('btn-primary', 'fw-bold');
                        b.classList.add('btn-outline-primary');
                    });
                    btn.classList.remove('btn-outline-primary');
                    btn.classList.add('btn-primary', 'fw-bold');
                    fromIn.focus();
                }
            });
        });

        [fromIn, toIn].forEach(function (el) {
            el.addEventListener('change', function () {
                presetIn.value = 'custom';
            });
        });
    })();
    </script>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Annual / Period Income & Expense Report', $print_subtitle); ?>

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2 no-print">
        <div class="small text-muted">
            <i class="fa-regular fa-calendar-days me-1 text-primary"></i>
            <strong><?php echo ie_esc(date('d M Y', strtotime($from_date))); ?></strong> &mdash;
            <strong><?php echo ie_esc(date('d M Y', strtotime($to_date))); ?></strong>
            &middot; Branch: <strong><?php echo ie_esc($branch_label); ?></strong>
        </div>
        <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false, 'font_px' => 10]); ?>
    </div>

    <?php if ($report_notes): ?>
        <div class="alert alert-info py-2 small mb-3 no-print">
            <i class="fa-solid fa-circle-info me-1"></i> <?php echo ie_esc(implode(' ', $report_notes)); ?>
        </div>
    <?php endif; ?>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4 ie-kpi-row">
        <div class="col-sm-6 col-xl-3">
            <div class="ie-kpi-card ie-kpi-income">
                <div class="ie-kpi-label text-success">মোট আয় (Total Income)</div>
                <div class="ie-kpi-value text-success">&#2547; <?php echo ie_money($total_income); ?></div>
                <div class="ie-kpi-sub">
                    Cash/Bank/Online আয়<?php if ($fee_scholarship_total > 0): ?> &middot; বৃত্তি সমন্বয়: &#2547; <?php echo ie_money($fee_scholarship_total); ?><?php endif; ?>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="ie-kpi-card ie-kpi-expense">
                <div class="ie-kpi-label text-danger">মোট ব্যয় (Total Expense)</div>
                <div class="ie-kpi-value text-danger">&#2547; <?php echo ie_money($total_expense); ?></div>
                <div class="ie-kpi-sub"><?php echo count($expense_items); ?> টি সক্রিয় ব্যয়ের খাত</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="ie-kpi-card <?php echo $net_result >= 0 ? 'ie-kpi-surplus' : 'ie-kpi-deficit'; ?>">
                <div class="ie-kpi-label <?php echo $net_result >= 0 ? 'text-primary' : 'text-warning'; ?>">নিট উদ্বৃত্ত / ঘাটতি (Net Result)</div>
                <div class="ie-kpi-value <?php echo $net_result >= 0 ? 'text-primary' : 'text-danger'; ?>">
                    <?php echo $net_result < 0 ? '-' : ''; ?>&#2547; <?php echo ie_money(abs($net_result)); ?>
                </div>
                <div class="ie-kpi-sub">
                    <?php echo $net_result >= 0 ? 'নিট উদ্বৃত্ত (Net Surplus)' : 'নিট ঘাটতি (Net Deficit)'; ?>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="ie-kpi-card ie-kpi-period">
                <div class="ie-kpi-label text-dark">ব্যাপ্তি (Selected Period)</div>
                <div class="ie-kpi-value text-dark" style="font-size:17px;">
                    <?php echo ie_esc(date('d M Y', strtotime($from_date))); ?> &ndash; <?php echo ie_esc(date('d M Y', strtotime($to_date))); ?>
                </div>
                <div class="ie-kpi-sub">
                    <?php echo $period_days; ?> দিন &middot; <?php echo ie_esc($preset_labels[$preset] ?? 'Custom'); ?> &middot; <?php echo ie_esc($branch_label); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Section 1: Class-wise Student Fee Income -->
    <div class="mb-4 ie-section-break">
        <div class="ie-section-title">
            <span><i class="fa-solid fa-graduation-cap me-2"></i>১. শ্রেণিভিত্তিক ছাত্র-ছাত্রী ফি আয় (All Classes Annual / Period Fee Income)</span>
            <span class="small fw-normal text-muted">
                <?php if ($f_session_name !== ''): ?>Session: <strong><?php echo ie_esc($f_session_name); ?></strong><?php else: ?>All Sessions<?php endif; ?>
                <?php if ($f_class_name !== ''): ?> &middot; Class: <strong><?php echo ie_esc($f_class_name); ?></strong><?php endif; ?>
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-2">
                <thead class="table-light">
                    <tr>
                        <th style="width:45px;" class="text-center">#</th>
                        <th>Class Name</th>
                        <th class="text-end" style="width:140px;">Admission Fee</th>
                        <th class="text-end" style="width:140px;">Monthly Fees</th>
                        <th class="text-end" style="width:150px;">Exam &amp; Other Fees</th>
                        <th class="text-end" style="width:160px;">Total Collected</th>
                        <th class="text-end" style="width:145px;">Scholarship Adj. <span class="text-muted fw-normal">(Non-Cash)</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($class_matrix): $sl = 1; foreach ($class_matrix as $cm): ?>
                        <tr>
                            <td class="text-center text-muted"><?php echo $sl++; ?></td>
                            <td class="fw-semibold"><?php echo ie_esc($cm['class_name']); ?></td>
                            <td class="text-end"><?php echo ie_money($cm['admission']); ?></td>
                            <td class="text-end"><?php echo ie_money($cm['monthly']); ?></td>
                            <td class="text-end"><?php echo ie_money($cm['exam_other']); ?></td>
                            <td class="text-end fw-bold text-success"><?php echo ie_money($cm['cash_total']); ?></td>
                            <td class="text-end text-muted"><?php echo ie_money($cm['scholarship']); ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-3">কোনো সক্রিয় শ্রেণি বা ফি কালেকশন পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if ($class_matrix): ?>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="2" class="text-end">সর্বমোট (Grand Total):</td>
                            <td class="text-end"><?php echo ie_money($class_totals['admission']); ?></td>
                            <td class="text-end"><?php echo ie_money($class_totals['monthly']); ?></td>
                            <td class="text-end"><?php echo ie_money($class_totals['exam_other']); ?></td>
                            <td class="text-end text-success">&#2547; <?php echo ie_money($class_totals['cash_total']); ?></td>
                            <td class="text-end text-muted">&#2547; <?php echo ie_money($class_totals['scholarship']); ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php if ($fee_head_breakdown): ?>
            <div class="mt-2">
                <div class="small fw-bold text-secondary mb-1">ফি খাতভিত্তিক বিস্তারিত (Fee Category &amp; Account Head Breakdown &mdash; Re-collections অন্তর্ভুক্ত, Void বাদে):</div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12px;">
                        <thead class="table-light">
                            <tr>
                                <th>Category / Period</th>
                                <th>Account Head</th>
                                <th class="text-end" style="width:150px;">Cash / Bank / Online</th>
                                <th class="text-end" style="width:150px;">Scholarship Adj. (Non-Cash)</th>
                                <th class="text-end" style="width:150px;">Gross Settled</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($fee_head_breakdown as $fb): ?>
                                <tr>
                                    <td><?php echo ie_esc($fb['category']); ?></td>
                                    <td><?php echo ie_esc($fb['head_name']); ?></td>
                                    <td class="text-end fw-semibold text-success"><?php echo ie_money($fb['cash_amt']); ?></td>
                                    <td class="text-end text-muted"><?php echo ie_money($fb['sch_amt']); ?></td>
                                    <td class="text-end fw-semibold"><?php echo ie_money($fb['cash_amt'] + $fb['sch_amt']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="2" class="text-end">মোট ছাত্র-ছাত্রী ফি:</td>
                                <td class="text-end text-success">&#2547; <?php echo ie_money($fee_cash_total); ?></td>
                                <td class="text-end text-muted">&#2547; <?php echo ie_money($fee_scholarship_total); ?></td>
                                <td class="text-end">&#2547; <?php echo ie_money($fee_cash_total + $fee_scholarship_total); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Section 2: Income vs Expense Detailed Statement -->
    <div class="mb-4">
        <div class="ie-section-title">
            <span><i class="fa-solid fa-scale-balanced me-2"></i>২. উৎস ও খাতভিত্তিক পূর্ণাঙ্গ আয়-ব্যয় বিবরণী (Income vs Expense Statement)</span>
            <span class="small fw-normal text-muted">No double-counting &middot; Realized Cash/Bank/Online</span>
        </div>

        <div class="row g-3 ie-split-row">
            <div class="col-lg-6">
                <h6 class="fw-bold text-success mb-2"><i class="fa-solid fa-arrow-down-left me-1"></i> আয়ের উৎস ও খাত (Income Sources)</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:38px;" class="text-center">#</th>
                                <th>Source</th>
                                <th>Account Head / Particulars</th>
                                <th class="text-end" style="width:130px;">Amount (&#2547;)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($income_items): $i = 1; foreach ($income_items as $inc): ?>
                                <tr>
                                    <td class="text-center text-muted"><?php echo $i++; ?></td>
                                    <td class="small text-secondary"><?php echo ie_esc($inc['source']); ?></td>
                                    <td><?php echo ie_esc($inc['head']); ?></td>
                                    <td class="text-end fw-semibold"><?php echo ie_money($inc['amount']); ?></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">এই সময়সীমায় কোনো আয় পাওয়া যায়নি।</td></tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="3" class="text-end">মোট আয় (Total Income):</td>
                                <td class="text-end text-success">&#2547; <?php echo ie_money($total_income); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <?php if ($fee_scholarship_total > 0): ?>
                    <div class="small text-muted mt-1">
                        <i class="fa-solid fa-circle-info me-1"></i> Non-Cash Scholarship Fee Adjustment: <strong>&#2547; <?php echo ie_money($fee_scholarship_total); ?></strong> (আয়ের মধ্যে দ্বিগুণ হিসাব এড়াতে আলাদা রাখা হয়েছে)।
                    </div>
                <?php endif; ?>
            </div>

            <div class="col-lg-6">
                <h6 class="fw-bold text-danger mb-2"><i class="fa-solid fa-arrow-up-right me-1"></i> ব্যয়ের উৎস ও খাত (Expense Sources)</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width:38px;" class="text-center">#</th>
                                <th>Source</th>
                                <th>Account Head / Particulars</th>
                                <th class="text-end" style="width:130px;">Amount (&#2547;)</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($expense_items): $j = 1; foreach ($expense_items as $exp): ?>
                                <tr>
                                    <td class="text-center text-muted"><?php echo $j++; ?></td>
                                    <td class="small text-secondary"><?php echo ie_esc($exp['source']); ?></td>
                                    <td><?php echo ie_esc($exp['head']); ?></td>
                                    <td class="text-end fw-semibold"><?php echo ie_money($exp['amount']); ?></td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="4" class="text-center text-muted py-3">এই সময়সীমায় কোনো ব্যয় পাওয়া যায়নি।</td></tr>
                            <?php endif; ?>
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="3" class="text-end">মোট ব্যয় (Total Expense):</td>
                                <td class="text-end text-danger">&#2547; <?php echo ie_money($total_expense); ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="alert <?php echo $net_result >= 0 ? 'alert-success' : 'alert-danger'; ?> fw-bold mt-3 mb-0 d-flex justify-content-between align-items-center flex-wrap gap-2 tprint-keep-alert">
            <span>
                মোট আয়: &#2547; <?php echo ie_money($total_income); ?>
                &nbsp;|&nbsp;
                মোট ব্যয়: &#2547; <?php echo ie_money($total_expense); ?>
            </span>
            <span>
                নিট ফলাফল (<?php echo $net_result >= 0 ? 'উদ্বৃত্ত / Net Surplus' : 'ঘাটতি / Net Deficit'; ?>):
                <?php echo $net_result < 0 ? '-' : ''; ?>&#2547; <?php echo ie_money(abs($net_result)); ?>
            </span>
        </div>
    </div>

    <!-- Section 3: Month-by-Month Trend -->
    <div class="mb-3 ie-section-break">
        <div class="ie-section-title">
            <span><i class="fa-solid fa-chart-column me-2"></i>৩. মাসভিত্তিক আয়-ব্যয়ের সারাংশ (Month-by-Month Trend)</span>
            <span class="small fw-normal text-muted"><?php echo count($month_rows); ?> মাস</span>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;" class="text-center">#</th>
                        <th>Month</th>
                        <th class="text-end" style="width:170px;">Total Income (&#2547;)</th>
                        <th class="text-end" style="width:170px;">Total Expense (&#2547;)</th>
                        <th class="text-end" style="width:180px;">Net Balance (&#2547;)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($month_rows): $msl = 1; foreach ($month_rows as $mr): ?>
                        <tr>
                            <td class="text-center text-muted"><?php echo $msl++; ?></td>
                            <td class="fw-semibold"><?php echo ie_esc($mr['label']); ?></td>
                            <td class="text-end text-success"><?php echo ie_money($mr['income']); ?></td>
                            <td class="text-end text-danger"><?php echo ie_money($mr['expense']); ?></td>
                            <td class="text-end fw-bold <?php echo $mr['net'] >= 0 ? 'text-primary' : 'text-danger'; ?>">
                                <?php echo $mr['net'] < 0 ? '-' : ''; ?><?php echo ie_money(abs($mr['net'])); ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">মাসভিত্তিক কোনো তথ্য পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if ($month_rows): ?>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td colspan="2" class="text-end">সর্বমোট (Totals):</td>
                            <td class="text-end text-success">&#2547; <?php echo ie_money($total_income); ?></td>
                            <td class="text-end text-danger">&#2547; <?php echo ie_money($total_expense); ?></td>
                            <td class="text-end <?php echo $net_result >= 0 ? 'text-primary' : 'text-danger'; ?>">
                                <?php echo $net_result < 0 ? '-' : ''; ?>&#2547; <?php echo ie_money(abs($net_result)); ?>
                            </td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Print Signature Block (generous top gap >= 48px so Powered by TechTeam footer stacks cleanly) -->
    <div class="ie-sig-wrap">
        <div class="ie-sig-box">Accountant</div>
        <div class="ie-sig-box">Cashier / Admin</div>
        <div class="ie-sig-box">Principal / Headmaster</div>
    </div>
</div>
