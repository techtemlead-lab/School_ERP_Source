<?php
// admin/employee_attendance_monthly_summary.php - Attendance Module > Employee Attendance > Attendance Summary (Monthly)
// ২টি রিপোর্ট ফরম্যাট:
//   1) Daily Grid (1..31) — Weekend/Holidays/Attend/Absent + Avg IN/OUT + G/Y/R (Default, backward compatible)
//   2) Attendance & Payable Summary — SL | Reg ID | Name | Working Days | Day OFF | Present | Absent | Leave | Late | Early Out | Total Payable Days | Present (%)

require_once __DIR__ . '/employee_attendance_common.php';
require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/academic_calendar_helpers.php';

if (function_exists('sp_module_enabled') && !sp_module_enabled('attendance')) {
    echo '<div class="alert alert-warning m-3">Attendance module is disabled for this institute.</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'employee_attendance_monthly_summary');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'employee_attendance_monthly_summary')) {
    echo '<div class="alert alert-danger m-3">You do not have permission to view this page.</div>';
    return;
}

function edms_esc($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$employee_daily_table_ready = true;
try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS employee_daily_attendance (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            attendance_date DATE NOT NULL,
            shift_id INT NULL,
            check_in_time DATETIME NULL,
            check_out_time DATETIME NULL,
            status ENUM('Present','Absent') NOT NULL DEFAULT 'Present',
            marked_by VARCHAR(100) NULL,
            source VARCHAR(30) NOT NULL DEFAULT 'device',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_employee_date (employee_id, attendance_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
} catch (PDOException $e) {
    $employee_daily_table_ready = false;
}

// -----------------------------------------------------------
// ফিল্টার
// -----------------------------------------------------------
$months = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April', 5 => 'May', 6 => 'June',
    7 => 'July', 8 => 'August', 9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];

$f_type        = trim($_GET['f_type'] ?? '');
$f_emp_type    = (int) ($_GET['f_emp_type'] ?? 0);
$f_desig       = (int) ($_GET['f_desig'] ?? 0);
$f_shift       = (int) ($_GET['f_shift'] ?? 0);
$f_month       = (int) ($_GET['f_month'] ?? date('n'));
$f_year        = (int) ($_GET['f_year'] ?? date('Y'));
$report_format = (($_GET['report_format'] ?? 'daily_grid') === 'payable_summary') ? 'payable_summary' : 'daily_grid';
if ($f_month < 1 || $f_month > 12) { $f_month = (int) date('n'); }
if ($f_year < 2000 || $f_year > 2100) { $f_year = (int) date('Y'); }
$submitted = isset($_GET['submit']);

$types_list          = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];
$employee_types_list = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
$designations_list   = $pdo->query("SELECT id, type, title FROM designations WHERE status = 'Active' ORDER BY title ASC")->fetchAll();
$shifts_list         = $pdo->query("SELECT id, name FROM employee_shifts WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
$years_range = range((int) date('Y') + 1, 2023);

// -----------------------------------------------------------
// Report — সিলেক্ট করা মাসে ফিল্টার অনুযায়ী সব কর্মীর অ্যাগ্রিগেট কাউন্ট
// -----------------------------------------------------------
$report_rows = [];
$branch = null;
if ($submitted) {
    $cur_bid = function_exists('branch_current_id') ? (int) branch_current_id() : 0;
    $branch_weekly_map = [];
    foreach ($pdo->query("SELECT * FROM branches ORDER BY id ASC")->fetchAll() as $b_row) {
        $bid_k = (int) $b_row['id'];
        $wraw = trim((string) ($b_row['weekly_holidays'] ?? 'Friday'));
        $branch_weekly_map[$bid_k] = $wraw !== '' ? array_values(array_filter(array_map('trim', explode(',', $wraw)))) : ['Friday'];
        if ($cur_bid > 0 && $bid_k === $cur_bid) {
            $branch = $b_row;
        } elseif (!$branch) {
            $branch = $b_row;
        }
    }
    $weekly_raw = trim((string) ($branch['weekly_holidays'] ?? 'Friday'));
    $weekly_holidays = $weekly_raw !== '' ? array_values(array_filter(array_map('trim', explode(',', $weekly_raw)))) : ['Friday'];

    $sql = "SELECT e.id, e.branch_id, e.employee_id, e.name, e.photo_path, e.rfid_card_no, e.tracking_id, e.device_serial,
                   dg.title AS designation_title, esh.name AS shift_name, esh.start_time, esh.end_time,
                   esh.green_limit, esh.orange_limit, esh.red_limit
            FROM employees e
            LEFT JOIN designations dg ON dg.id = e.designation_id
            LEFT JOIN employee_shifts esh ON esh.id = e.shift_id
            WHERE e.is_current = 1";
    $params = [];
    if ($f_type !== '')    { $sql .= " AND e.type = ?";             $params[] = $f_type; }
    if ($f_emp_type > 0)   { $sql .= " AND e.employee_type_id = ?"; $params[] = $f_emp_type; }
    if ($f_desig > 0)      { $sql .= " AND e.designation_id = ?";   $params[] = $f_desig; }
    if ($f_shift > 0)      { $sql .= " AND e.shift_id = ?";         $params[] = $f_shift; }
    $ebf_where = []; $ebf_params = [];
    branch_apply_filter($ebf_where, $ebf_params, 'e.branch_id');
    if ($ebf_where) { $sql .= ' AND ' . implode(' AND ', $ebf_where); $params = array_merge($params, $ebf_params); }
    $sql .= " ORDER BY e.name ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $employees = $stmt->fetchAll();

    $today = new DateTime();
    $is_current_month = ((int) $today->format('n') === $f_month && (int) $today->format('Y') === $f_year);
    $days_in_month = (int) date('t', mktime(0, 0, 0, $f_month, 1, $f_year));
    $end_day = $is_current_month ? max(0, (int) $today->format('j') - 1) : $days_in_month;
    if (mktime(0, 0, 0, $f_month, 1, $f_year) > $today->getTimestamp()) { $end_day = 0; }

    $month_start = sprintf('%04d-%02d-01', $f_year, $f_month);
    $month_end   = date('Y-m-t', strtotime($month_start));
    $ac_cats     = ac_categories($pdo);
    $day_map     = ac_day_map($pdo, $month_start, $month_end, $ac_cats, $weekly_holidays);

    // Leave registers overlapping this month (একবারে লোড করা হচ্ছে পারফরম্যান্সের জন্য)
    $leave_dates_by_emp = [];
    if ($employees) {
        try {
            $has_leave_tbl = (bool) $pdo->query("SHOW TABLES LIKE 'leave_registers'")->fetchColumn();
            if ($has_leave_tbl) {
                $emp_ids = array_map(fn($e) => (int) $e['id'], $employees);
                $in_ph = implode(',', array_fill(0, count($emp_ids), '?'));
                $lr_has_appr = (bool) $pdo->query("SHOW COLUMNS FROM leave_registers LIKE 'approval_status'")->fetch();
                $appr_clause = $lr_has_appr ? " AND COALESCE(approval_status, 'Approved') = 'Approved'" : '';
                $lst = $pdo->prepare(
                    "SELECT employee_id, from_date, to_date
                     FROM leave_registers
                     WHERE employee_id IN ($in_ph)
                       AND status IN ('Active', 'Approved'){$appr_clause}
                       AND from_date <= ? AND to_date >= ?"
                );
                $lst->execute(array_merge($emp_ids, [$month_end, $month_start]));
                $m_start_ts = strtotime($month_start);
                $m_end_ts   = strtotime($month_end);
                foreach ($lst->fetchAll() as $lr) {
                    $eid = (int) $lr['employee_id'];
                    $s_ts = max($m_start_ts, strtotime((string) $lr['from_date']));
                    $e_ts = min($m_end_ts, strtotime((string) $lr['to_date']));
                    for ($ts = $s_ts; $ts <= $e_ts; $ts += 86400) {
                        $leave_dates_by_emp[$eid][date('Y-m-d', $ts)] = true;
                    }
                }
            }
        } catch (Throwable $e) {
            // leave_registers না থাকলেও রিপোর্ট স্বাভাবিকভাবে চলবে
        }
    }

    foreach ($employees as $emp) {
        $summary = [
            'weekend' => 0, 'holidays' => 0, 'attend' => 0, 'absent' => 0,
            'green' => 0, 'orange' => 0, 'red' => 0,
            'working_days' => 0, 'day_off' => 0, 'present' => 0, 'pay_absent' => 0,
            'leave' => 0, 'late' => 0, 'early_out' => 0, 'payable_days' => 0, 'present_pct' => 0.0,
        ];
        $emp_id  = (int) $emp['id'];
        $emp_bid = (int) ($emp['branch_id'] ?? 0);
        $emp_weekly = ($cur_bid <= 0 && $emp_bid > 0 && isset($branch_weekly_map[$emp_bid]))
            ? $branch_weekly_map[$emp_bid]
            : $weekly_holidays;

        $punch_by_day = ea_fetch_punches($pdo, $emp, $month_start, date('Y-m-d', strtotime($month_start . ' +1 month')));
        $in_secs = []; $out_secs = [];

        $manual_by_day = [];
        if ($employee_daily_table_ready) {
            $mstmt = $pdo->prepare(
                "SELECT attendance_date, status FROM employee_daily_attendance
                 WHERE employee_id = ? AND attendance_date >= ? AND attendance_date < DATE_ADD(?, INTERVAL 1 MONTH)"
            );
            $mstmt->execute([$emp_id, $month_start, $month_start]);
            foreach ($mstmt->fetchAll() as $m) { $manual_by_day[$m['attendance_date']] = $m['status']; }
        }

        $shift_start_raw = trim((string) ($emp['start_time'] ?? ''));
        $shift_end_raw   = trim((string) ($emp['end_time'] ?? ''));
        $green_limit     = (int) ($emp['green_limit'] ?? 0);
        $orange_limit    = (int) ($emp['orange_limit'] ?? 0);

        for ($d = 1; $d <= $end_day; $d++) {
            $date_str   = sprintf('%04d-%02d-%02d', $f_year, $f_month, $d);
            $day_name   = date('l', strtotime($date_str));
            $day_info   = $day_map[$date_str] ?? ['weekly' => false, 'holiday' => false];
            $is_weekend = ($cur_bid > 0 ? !empty($day_info['weekly']) : false) || in_array($day_name, $emp_weekly, true);
            $is_holiday = !$is_weekend && !empty($day_info['holiday']);
            $is_day_off = $is_weekend || $is_holiday;

            $dt = ea_day_times($punch_by_day[$date_str] ?? []);
            $in_time  = $dt['in'];
            $out_time = $dt['out'];
            if ($in_time)  { $in_secs[]  = strtotime($in_time) - strtotime($date_str); }
            if ($out_time) { $out_secs[] = strtotime($out_time) - strtotime($date_str); }
            $manual_status = $manual_by_day[$date_str] ?? null;
            $attended = ($in_time !== null) || ($manual_status === 'Present');
            $on_leave = !empty($leave_dates_by_emp[$emp_id][$date_str]);

            $mark = null;
            $is_late = false;
            if ($in_time && $shift_start_raw !== '') {
                $shift_start = strtotime($date_str . ' ' . $shift_start_raw);
                if ($shift_start !== false) {
                    $minutes_late = max(0, (int) round((strtotime($in_time) - $shift_start) / 60));
                    if ($minutes_late <= $green_limit) { $mark = 'G'; }
                    elseif ($minutes_late <= $orange_limit) { $mark = 'Y'; $is_late = true; }
                    else { $mark = 'R'; $is_late = true; }
                }
            }

            $is_early_out = false;
            if ($out_time && $shift_end_raw !== '' && $shift_end_raw !== '00:00:00') {
                $shift_end = strtotime($date_str . ' ' . $shift_end_raw);
                if ($shift_end !== false && strtotime($out_time) < $shift_end) {
                    $is_early_out = true;
                }
            }

            // Daily Grid counters (preserved identically)
            if ($is_weekend) { $summary['weekend']++; }
            elseif ($is_holiday) { $summary['holidays']++; }
            if ($attended) { $summary['attend']++; }
            elseif (!$is_day_off) { $summary['absent']++; }
            if ($mark === 'G') { $summary['green']++; }
            if ($mark === 'Y') { $summary['orange']++; }
            if ($mark === 'R') { $summary['red']++; }

            // Payable Summary counters
            if ($is_day_off) {
                $summary['day_off']++;
            } else {
                $summary['working_days']++;
                if ($attended) {
                    $summary['present']++;
                    if ($is_late) { $summary['late']++; }
                    if ($is_early_out) { $summary['early_out']++; }
                } elseif ($on_leave) {
                    $summary['leave']++;
                } else {
                    $summary['pay_absent']++;
                }
            }
        }

        $summary['payable_days'] = min($days_in_month, $summary['present'] + $summary['day_off'] + $summary['leave']);
        $summary['present_pct']  = $summary['working_days'] > 0
            ? round(($summary['present'] / $summary['working_days']) * 100, 1)
            : 0.0;

        $avg = function (array $a) use ($month_start) {
            return $a ? date('h:i A', strtotime($month_start) + (int) round(array_sum($a) / count($a))) : '';
        };
        $summary['avg_in']  = $avg($in_secs);
        $summary['avg_out'] = $avg($out_secs);
        $report_rows[] = $emp + ['summary' => $summary];
    }
}

$display_month_year = ($months[$f_month] ?? '') . ' ' . $f_year;
?>
<style>
    @media print {
        @page { size: A4 landscape; margin: 8mm; }
        html, body { background: #fff !important; }
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; }
        .table-responsive { overflow: visible !important; }
        .card-custom table { width: 100% !important; font-size: 9.5px !important; }
        .card-custom table th, .card-custom table td { padding: 2px 3px !important; }
        .card-custom table a { color: #000 !important; text-decoration: none !important; }
        .card-custom table thead { display: table-header-group; }
        .card-custom table tr { page-break-inside: avoid; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
    .dms-report-header { text-align: center; margin-bottom: 18px; }
    .dms-report-header h4 { color: #1e3a8a; font-weight: 800; margin-bottom: 4px; }
</style>

<!-- Filter Bar -->
<div class="card-custom no-print" id="filterCard">
    <div class="d-flex justify-content-end gap-2 mb-3">
        <button type="button" class="btn btn-sm btn-light border" title="Collapse" onclick="toggleFilterBox()"><i class="fa-solid fa-chevron-up" id="filterChevron"></i></button>
        <a href="index.php?page=employee_attendance_monthly_summary" class="btn btn-sm btn-danger" title="Reset"><i class="fa-solid fa-xmark"></i></a>
    </div>

    <form method="GET" id="filterForm">
        <input type="hidden" name="page" value="employee_attendance_monthly_summary">
        <input type="hidden" name="submit" value="1">
        <div class="row g-3" id="filterFields">
            <div class="col-md-3">
                <label class="form-label fw-bold small">Role Type</label>
                <select name="f_type" id="edms_type" class="form-select" onchange="edmsCascade(true)">
                    <option value="">-- All --</option>
                    <?php foreach ($types_list as $t): ?>
                        <option value="<?php echo edms_esc($t); ?>" <?php echo $f_type === $t ? 'selected' : ''; ?>><?php echo edms_esc($t); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Employee Type</label>
                <select name="f_emp_type" id="edms_emp_type" class="form-select">
                    <option value="0">-- All --</option>
                    <?php foreach ($employee_types_list as $et): ?>
                        <option value="<?php echo (int) $et['id']; ?>" <?php echo $f_emp_type === (int) $et['id'] ? 'selected' : ''; ?>><?php echo edms_esc($et['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Designation</label>
                <select name="f_desig" id="edms_desig" class="form-select">
                    <option value="0">-- Select Designation --</option>
                    <?php foreach ($designations_list as $d): ?>
                        <option value="<?php echo (int) $d['id']; ?>" data-type="<?php echo edms_esc($d['type'] ?? ''); ?>" <?php echo $f_desig === (int) $d['id'] ? 'selected' : ''; ?>><?php echo edms_esc($d['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Shift</label>
                <select name="f_shift" class="form-select">
                    <option value="0">-- Select Shift --</option>
                    <?php foreach ($shifts_list as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_shift === (int) $s['id'] ? 'selected' : ''; ?>><?php echo edms_esc($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Month</label>
                <select name="f_month" class="form-select">
                    <?php foreach ($months as $num => $name): ?>
                        <option value="<?php echo $num; ?>" <?php echo $f_month === $num ? 'selected' : ''; ?>><?php echo $name; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Year</label>
                <select name="f_year" class="form-select">
                    <?php foreach ($years_range as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $f_year === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label fw-bold small">Report Format</label>
                <select name="report_format" class="form-select">
                    <option value="daily_grid" <?php echo $report_format === 'daily_grid' ? 'selected' : ''; ?>>Daily Grid (1..31)</option>
                    <option value="payable_summary" <?php echo $report_format === 'payable_summary' ? 'selected' : ''; ?>>Attendance &amp; Payable Summary</option>
                </select>
            </div>

            <div class="col-md-12 d-flex justify-content-end">
                <button type="submit" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">Submit</button>
            </div>
        </div>
    </form>
</div>

<?php if ($submitted): ?>
    <?php
    $fmt_qs = ['page' => 'employee_attendance_monthly_summary', 'submit' => 1, 'f_type' => $f_type, 'f_emp_type' => $f_emp_type, 'f_desig' => $f_desig, 'f_shift' => $f_shift, 'f_month' => $f_month, 'f_year' => $f_year];
    $url_dg = 'index.php?' . http_build_query($fmt_qs + ['report_format' => 'daily_grid']);
    $url_ps = 'index.php?' . http_build_query($fmt_qs + ['report_format' => 'payable_summary']);
    ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 no-print">
        <div class="btn-group btn-group-sm" role="group">
            <a href="<?php echo edms_esc($url_dg); ?>" class="btn <?php echo $report_format === 'daily_grid' ? 'btn-primary' : 'btn-outline-secondary'; ?>">Daily Grid (1..31)</a>
            <a href="<?php echo edms_esc($url_ps); ?>" class="btn <?php echo $report_format === 'payable_summary' ? 'btn-success' : 'btn-outline-secondary'; ?>">Attendance &amp; Payable Summary</a>
        </div>
        <?php ea_print_controls('landscape', false); ?>
    </div>

    <div class="card-custom">
        <div class="dms-report-header">
            <h4><?php echo edms_esc(ea_inst_name($pdo, $branch)); ?></h4>
            <div class="text-muted small">(<?php echo edms_esc(trim(($branch['address'] ?? '') . ', ' . ($branch['city'] ?? '') . '-' . ($branch['zip_code'] ?? ''), ', ')); ?>)</div>
            <div class="text-muted small">Phone: <?php echo edms_esc($branch['phone'] ?? ''); ?></div>

            <?php if ($report_format === 'payable_summary'): ?>
                <div class="mt-3 fw-bold text-primary">Employee Attendance &amp; Payable Summary — <?php echo edms_esc($display_month_year); ?></div>
            <?php else: ?>
                <div class="mt-3 fw-semibold text-secondary">Monthly Attendance Summary for the Month of <?php echo edms_esc($display_month_year); ?></div>
            <?php endif; ?>
        </div>

        <div class="table-responsive">
            <?php if ($report_format === 'payable_summary'): ?>
                <table class="table table-bordered align-middle text-center m-0" style="font-size:13px;">
                    <thead class="table-light">
                        <tr>
                            <th>SL.</th>
                            <th>Reg ID</th>
                            <th class="text-start">Name</th>
                            <th>Working Days</th>
                            <th style="color:#d97706;">Day OFF</th>
                            <th style="color:#16a34a;">Present</th>
                            <th style="color:#ef4444;">Absent</th>
                            <th style="color:#0284c7;">Leave</th>
                            <th style="color:#ea580c;">Late</th>
                            <th style="color:#7c3aed;">Early Out</th>
                            <th class="table-success text-success">Total Payable Days</th>
                            <th>Present (%)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($report_rows): $sl = 1; foreach ($report_rows as $row): $sm = $row['summary']; ?>
                            <tr>
                                <td><?php echo $sl++; ?></td>
                                <td class="fw-semibold"><?php echo edms_esc($row['employee_id']); ?></td>
                                <td class="text-start">
                                    <img src="<?php echo $row['photo_path'] ? '../' . edms_esc($row['photo_path']) : 'data:image/svg+xml;charset=UTF-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2728%27 height=%2728%27%3E%3Crect width=%2728%27 height=%2728%27 fill=%27%23e2e8f0%27/%3E%3C/svg%3E'; ?>" style="width:26px;height:26px;border-radius:50%;object-fit:cover;margin-right:6px;border:1px solid #e2e8f0;">
                                    <span class="fw-semibold"><?php echo edms_esc($row['name']); ?></span>
                                    <?php if (!empty($row['designation_title'])): ?>
                                        <span class="text-muted small">(<?php echo edms_esc($row['designation_title']); ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td class="fw-semibold"><?php echo (int) $sm['working_days']; ?></td>
                                <td style="color:#d97706;font-weight:700;"><?php echo (int) $sm['day_off']; ?></td>
                                <td style="color:#16a34a;font-weight:700;"><?php echo (int) $sm['present']; ?></td>
                                <td style="color:#ef4444;font-weight:700;"><?php echo (int) $sm['pay_absent']; ?></td>
                                <td style="color:#0284c7;font-weight:700;"><?php echo (int) $sm['leave']; ?></td>
                                <td style="color:#ea580c;font-weight:700;"><?php echo (int) $sm['late']; ?></td>
                                <td style="color:#7c3aed;font-weight:700;"><?php echo (int) $sm['early_out']; ?></td>
                                <td class="table-success fw-bold text-success"><?php echo (int) $sm['payable_days']; ?></td>
                                <td class="fw-semibold"><?php echo number_format((float) $sm['present_pct'], 1); ?>%</td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="12" class="text-muted py-4">এই ফিল্টারে কোনো কর্মী পাওয়া যায়নি।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <table class="table table-bordered align-middle text-center m-0" style="font-size:13.5px;">
                    <thead class="table-light">
                        <tr>
                            <th>Sl.</th>
                            <th>ID</th>
                            <th class="text-start">Name</th>
                            <th>Designation</th>
                            <th>Shift</th>
                            <th style="color:#d97706;">Weekend</th>
                            <th style="color:#ec4899;">Holidays</th>
                            <th style="color:#16a34a;">Attend</th>
                            <th>Avg IN</th>
                            <th>Avg OUT</th>
                            <th style="color:#ef4444;">Absent</th>
                            <th style="background:#10b981;color:#fff;">G</th>
                            <th style="background:#f59e0b;color:#fff;">Y</th>
                            <th style="background:#ef4444;color:#fff;">R</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($report_rows): $sl = 1; foreach ($report_rows as $row): $sm = $row['summary']; ?>
                            <tr>
                                <td><?php echo $sl++; ?></td>
                                <td><?php echo edms_esc($row['employee_id']); ?></td>
                                <td class="text-start">
                                    <img src="<?php echo $row['photo_path'] ? '../' . edms_esc($row['photo_path']) : 'data:image/svg+xml;charset=UTF-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2728%27 height=%2728%27%3E%3Crect width=%2728%27 height=%2728%27 fill=%27%23e2e8f0%27/%3E%3C/svg%3E'; ?>" style="width:28px;height:28px;border-radius:50%;object-fit:cover;margin-right:8px;border:1px solid #e2e8f0;">
                                    <?php echo edms_esc($row['name']); ?>
                                </td>
                                <td><?php echo edms_esc($row['designation_title']); ?></td>
                                <td><?php echo edms_esc($row['shift_name']); ?></td>
                                <td style="color:#d97706;font-weight:700;"><?php echo (int) $sm['weekend']; ?></td>
                                <td style="color:#ec4899;font-weight:700;"><?php echo (int) $sm['holidays']; ?></td>
                                <td style="color:#16a34a;font-weight:700;"><?php echo (int) $sm['attend']; ?></td>
                                <td><?php echo edms_esc($sm['avg_in'] ?: '-'); ?></td>
                                <td><?php echo edms_esc($sm['avg_out'] ?: '-'); ?></td>
                                <td style="color:#ef4444;font-weight:700;"><?php echo (int) $sm['absent']; ?></td>
                                <td style="color:#10b981;font-weight:700;"><?php echo (int) $sm['green']; ?></td>
                                <td style="color:#f59e0b;font-weight:700;"><?php echo (int) $sm['orange']; ?></td>
                                <td style="color:#ef4444;font-weight:700;"><?php echo (int) $sm['red']; ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="14" class="text-muted py-4">এই ফিল্টারে কোনো কর্মী পাওয়া যায়নি।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <div class="card-custom text-center text-muted py-4">
        <i class="fa-solid fa-arrow-up"></i> রিপোর্ট দেখতে উপর থেকে ফিল্টার সিলেক্ট করে Submit চাপুন।
    </div>
<?php endif; ?>

<script>
function toggleFilterBox() {
    var fields = document.getElementById('filterFields');
    var icon = document.getElementById('filterChevron');
    var collapsed = fields.style.display === 'none';
    fields.style.display = collapsed ? '' : 'none';
    icon.className = collapsed ? 'fa-solid fa-chevron-up' : 'fa-solid fa-chevron-down';
}
function edmsCascade(resetDesig) {
    var typeSel  = document.getElementById('edms_type');
    var desigSel = document.getElementById('edms_desig');
    if (!typeSel || !desigSel) return;
    var rType = typeSel.value;
    Array.from(desigSel.options).forEach(function (opt) {
        if (opt.value === '0') { opt.hidden = false; return; }
        var dt = opt.getAttribute('data-type') || '';
        var ok = (!rType || !dt || dt === rType);
        opt.hidden = !ok;
        if (!ok && opt.selected) { desigSel.value = '0'; }
    });
    if (resetDesig) {
        var curOpt = desigSel.options[desigSel.selectedIndex];
        if (curOpt && curOpt.hidden) { desigSel.value = '0'; }
    }
}
document.addEventListener('DOMContentLoaded', function () { edmsCascade(false); });
</script>
