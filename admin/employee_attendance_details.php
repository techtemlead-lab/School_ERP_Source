<?php
// admin/employee_attendance_details.php - Attendance Module > Employee Attendance > Attendance Details
// একজন নির্দিষ্ট কর্মীর এক মাসের দিনভিত্তিক Attend/Absent + IN/OUT/Middle Punches +
// Green/Orange/Red (লেট মার্কিং, employee_shifts এর green_limit/orange_limit/red_limit অনুযায়ী) রিপোর্ট।
// প্যাটার্ন: attendance_details.php (Student) থেকে হুবহু।

require_once __DIR__ . '/employee_attendance_common.php';
require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/academic_calendar_helpers.php';

if (function_exists('sp_module_enabled') && !sp_module_enabled('attendance')) {
    echo '<div class="alert alert-warning m-3">Attendance module is disabled for this institute.</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'employee_attendance_details');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'employee_attendance_details')) {
    echo '<div class="alert alert-danger m-3">You do not have permission to view this page.</div>';
    return;
}

function ead_esc($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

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

$f_type     = trim($_GET['f_type'] ?? '');
$f_emp_type = (int) ($_GET['f_emp_type'] ?? 0);
$f_desig    = (int) ($_GET['f_desig'] ?? 0);
$f_shift    = (int) ($_GET['f_shift'] ?? 0);
$f_employee = (int) ($_GET['employee_id'] ?? 0);
$f_month    = (int) ($_GET['f_month'] ?? date('n'));
$f_year     = (int) ($_GET['f_year'] ?? date('Y'));
if ($f_month < 1 || $f_month > 12) { $f_month = (int) date('n'); }
if ($f_year < 2000 || $f_year > 2100) { $f_year = (int) date('Y'); }

$types_list          = ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'];
$employee_types_list = $pdo->query("SELECT id, name FROM employee_types WHERE status = 'Active' ORDER BY name ASC")->fetchAll();
$designations_list   = $pdo->query("SELECT id, type, title FROM designations WHERE status = 'Active' ORDER BY title ASC")->fetchAll();
$shifts_list         = $pdo->query("SELECT id, name, start_time, green_limit, orange_limit, red_limit FROM employee_shifts WHERE status = 'Active' ORDER BY name ASC")->fetchAll();

// Employee ড্রপডাউনের লিস্ট (উপরের Type/Emp Type/Designation/Shift ফিল্টার ও ব্রাঞ্চ দিয়ে সংকুচিত হবে)
$emp_sql = "SELECT id, employee_id, name, type, employee_type_id, designation_id, shift_id FROM employees WHERE is_current = 1";
$emp_params = [];
if ($f_type !== '')    { $emp_sql .= " AND type = ?";             $emp_params[] = $f_type; }
if ($f_emp_type > 0)   { $emp_sql .= " AND employee_type_id = ?"; $emp_params[] = $f_emp_type; }
if ($f_desig > 0)      { $emp_sql .= " AND designation_id = ?";   $emp_params[] = $f_desig; }
if ($f_shift > 0)      { $emp_sql .= " AND shift_id = ?";         $emp_params[] = $f_shift; }
$edf_where = []; $edf_params = [];
branch_apply_filter($edf_where, $edf_params, 'branch_id');
if ($edf_where) { $emp_sql .= ' AND ' . implode(' AND ', $edf_where); $emp_params = array_merge($emp_params, $edf_params); }
$emp_sql .= " ORDER BY name ASC";
$emp_stmt = $pdo->prepare($emp_sql);
$emp_stmt->execute($emp_params);
$employees_list = $emp_stmt->fetchAll();

// Unfiltered branch employees for dynamic client-side cascade
$all_emp_sql = "SELECT id, employee_id, name, type, employee_type_id, designation_id, shift_id FROM employees WHERE is_current = 1";
$all_emp_where = []; $all_emp_params = [];
branch_apply_filter($all_emp_where, $all_emp_params, 'branch_id');
if ($all_emp_where) { $all_emp_sql .= ' AND ' . implode(' AND ', $all_emp_where); }
$all_emp_sql .= " ORDER BY name ASC";
$all_emp_stmt = $pdo->prepare($all_emp_sql);
$all_emp_stmt->execute($all_emp_params);
$all_employees_list = $all_emp_stmt->fetchAll();

$years_range = range((int) date('Y') + 1, 2023);

// -----------------------------------------------------------
// রিপোর্ট বানানো (কর্মী সিলেক্ট করা থাকলেই)
// -----------------------------------------------------------
$report_employee = null;
$report_rows = [];
$summary = ['weekend' => 0, 'holidays' => 0, 'attend' => 0, 'absent' => 0, 'green' => 0, 'orange' => 0, 'red' => 0];
$cur_bid = function_exists('branch_current_id') ? (int) branch_current_id() : 0;
$branch = null;
if ($cur_bid > 0) {
    $bst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bst->execute([$cur_bid]);
    $branch = $bst->fetch();
}
if (!$branch) {
    $branch = $pdo->query("SELECT * FROM branches ORDER BY id ASC LIMIT 1")->fetch();
}

if ($f_employee > 0) {
    $rep_where = ["e.id = ?"];
    $rep_params = [$f_employee];
    branch_apply_filter($rep_where, $rep_params, 'e.branch_id');
    $stmt = $pdo->prepare(
        "SELECT e.*, esh.start_time, esh.green_limit, esh.orange_limit, esh.red_limit
         FROM employees e LEFT JOIN employee_shifts esh ON esh.id = e.shift_id
         WHERE " . implode(' AND ', $rep_where)
    );
    $stmt->execute($rep_params);
    $report_employee = $stmt->fetch();

    if ($report_employee) {
        if (!empty($report_employee['branch_id'])) {
            $ebst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
            $ebst->execute([(int) $report_employee['branch_id']]);
            $emp_branch = $ebst->fetch();
            if ($emp_branch) { $branch = $emp_branch; }
        }
        $weekly_raw = trim((string) ($branch['weekly_holidays'] ?? 'Friday'));
        $weekly_holidays = $weekly_raw !== '' ? array_values(array_filter(array_map('trim', explode(',', $weekly_raw)))) : ['Friday'];

        $today = new DateTime();
        $is_current_month = ((int) $today->format('n') === $f_month && (int) $today->format('Y') === $f_year);
        $days_in_month = (int) date('t', mktime(0, 0, 0, $f_month, 1, $f_year));
        $end_day = $is_current_month ? max(0, (int) $today->format('j') - 1) : $days_in_month;
        if (mktime(0, 0, 0, $f_month, 1, $f_year) > $today->getTimestamp()) { $end_day = 0; }

        $month_start_d = sprintf('%04d-%02d-01', $f_year, $f_month);
        $month_end_d   = date('Y-m-t', strtotime($month_start_d));
        $ac_cats       = ac_categories($pdo);
        $day_map       = ac_day_map($pdo, $month_start_d, $month_end_d, $ac_cats, $weekly_holidays);
        $month_punches = ea_fetch_punches($pdo, $report_employee, $month_start_d, date('Y-m-d', strtotime($month_start_d . ' +1 month')));

        for ($d = 1; $d <= $end_day; $d++) {
            $date_str   = sprintf('%04d-%02d-%02d', $f_year, $f_month, $d);
            $day_name   = date('l', strtotime($date_str));
            $day_info   = $day_map[$date_str] ?? ['weekly' => false, 'holiday' => false, 'primary' => null];
            $is_weekend = !empty($day_info['weekly']) || in_array($day_name, $weekly_holidays, true);
            $is_holiday = !$is_weekend && !empty($day_info['holiday']);
            $holiday_title = '';
            if ($is_holiday && !empty($day_info['primary'])) {
                $holiday_title = (string) ($day_info['primary']['title'] ?: ($day_info['primary']['category_label'] ?? 'Holiday'));
            }

            $dt = ea_day_times($month_punches[$date_str] ?? []);
            $in_time = $dt['in']; $out_time = $dt['out'];
            $middle = array_map('ea_fmt_time', $dt['middle']);

            $manual_status = null;
            if ($employee_daily_table_ready) {
                $mstmt = $pdo->prepare("SELECT status FROM employee_daily_attendance WHERE employee_id = ? AND attendance_date = ?");
                $mstmt->execute([$f_employee, $date_str]);
                $manual_status = $mstmt->fetch()['status'] ?? null;
            }

            $attended = ($in_time !== null) || ($manual_status === 'Present');

            $mark = null;
            if ($in_time && !empty($report_employee['start_time'])) {
                $shift_start = strtotime($date_str . ' ' . $report_employee['start_time']);
                $minutes_late = max(0, (int) round((strtotime($in_time) - $shift_start) / 60));
                $green_limit  = (int) ($report_employee['green_limit'] ?? 0);
                $orange_limit = (int) ($report_employee['orange_limit'] ?? 0);
                if ($minutes_late <= $green_limit) { $mark = 'G'; }
                elseif ($minutes_late <= $orange_limit) { $mark = 'Y'; }
                else { $mark = 'R'; }
            }

            if ($is_weekend) { $summary['weekend']++; }
            elseif ($is_holiday) { $summary['holidays']++; }
            if ($attended) { $summary['attend']++; }
            elseif (!$is_weekend && !$is_holiday) { $summary['absent']++; }
            if ($mark === 'G') { $summary['green']++; }
            if ($mark === 'Y') { $summary['orange']++; }
            if ($mark === 'R') { $summary['red']++; }

            $report_rows[] = [
                'date' => $date_str, 'day' => $day_name,
                'is_weekend' => $is_weekend, 'is_holiday' => $is_holiday, 'holiday_title' => $holiday_title,
                'attended' => $attended, 'in' => $in_time, 'out' => $out_time,
                'middle' => $middle, 'mark' => $mark,
            ];
        }
    }
}

$display_month_year = ($months[$f_month] ?? '') . ' ' . $f_year;
?>
<style>
    @media print {
        @page { size: A4 portrait; margin: 8mm; }
        html, body { background: #fff !important; }
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { box-shadow: none !important; border: none !important; padding: 0 !important; margin: 0 !important; }
        .table-responsive { overflow: visible !important; }
        .card-custom table { width: 100% !important; font-size: 11px !important; }
        .card-custom table th, .card-custom table td { padding: 3px 4px !important; }
        .card-custom table a { color: #000 !important; text-decoration: none !important; }
        .card-custom table thead { display: table-header-group; }
        .card-custom table tr { page-break-inside: avoid; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
    .ad-report-header { text-align: center; margin-bottom: 18px; }
    .ad-report-header h4 { color: #1e3a8a; font-weight: 800; margin-bottom: 4px; }
    .mark-dot { width: 16px; height: 16px; border-radius: 4px; display: inline-block; }
    .mark-G { background: #10b981; }
    .mark-Y { background: #f59e0b; }
    .mark-R { background: #ef4444; }
</style>

<!-- Filter Bar -->
<div class="card-custom no-print" id="filterCard">
    <div class="d-flex justify-content-end gap-2 mb-3">
        <button type="button" class="btn btn-sm btn-light border" title="Collapse" onclick="toggleFilterBox()"><i class="fa-solid fa-chevron-up" id="filterChevron"></i></button>
        <a href="index.php?page=employee_attendance_details" class="btn btn-sm btn-danger" title="Reset"><i class="fa-solid fa-xmark"></i></a>
    </div>

    <form method="GET" id="filterForm">
        <input type="hidden" name="page" value="employee_attendance_details">
        <div class="row g-3" id="filterFields">
            <div class="col-md-3">
                <label class="form-label fw-bold small">Role Type</label>
                <select name="f_type" id="ead_type" class="form-select" onchange="eadCascade(true)">
                    <option value="">-- All --</option>
                    <?php foreach ($types_list as $t): ?>
                        <option value="<?php echo ead_esc($t); ?>" <?php echo $f_type === $t ? 'selected' : ''; ?>><?php echo ead_esc($t); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Employee Type</label>
                <select name="f_emp_type" id="ead_emp_type" class="form-select" onchange="eadCascade(false)">
                    <option value="0">-- All --</option>
                    <?php foreach ($employee_types_list as $et): ?>
                        <option value="<?php echo (int) $et['id']; ?>" <?php echo $f_emp_type === (int) $et['id'] ? 'selected' : ''; ?>><?php echo ead_esc($et['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Designation</label>
                <select name="f_desig" id="ead_desig" class="form-select" onchange="eadCascade(false)">
                    <option value="0">-- Select Designation --</option>
                    <?php foreach ($designations_list as $d): ?>
                        <option value="<?php echo (int) $d['id']; ?>" data-type="<?php echo ead_esc($d['type'] ?? ''); ?>" <?php echo $f_desig === (int) $d['id'] ? 'selected' : ''; ?>><?php echo ead_esc($d['title']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Shift</label>
                <select name="f_shift" id="ead_shift" class="form-select" onchange="eadCascade(false)">
                    <option value="0">-- Select Shift --</option>
                    <?php foreach ($shifts_list as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_shift === (int) $s['id'] ? 'selected' : ''; ?>><?php echo ead_esc($s['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label fw-bold small">Employee <span class="text-danger">*</span></label>
                <select name="employee_id" id="ead_emp" class="form-select" required>
                    <option value="">-- Select Employee --</option>
                    <?php foreach ($all_employees_list as $emp): ?>
                        <option value="<?php echo (int) $emp['id']; ?>"
                                data-type="<?php echo ead_esc($emp['type'] ?? ''); ?>"
                                data-emp-type="<?php echo (int) ($emp['employee_type_id'] ?? 0); ?>"
                                data-desig="<?php echo (int) ($emp['designation_id'] ?? 0); ?>"
                                data-shift="<?php echo (int) ($emp['shift_id'] ?? 0); ?>"
                                <?php echo $f_employee === (int) $emp['id'] ? 'selected' : ''; ?>>
                            <?php echo ead_esc($emp['employee_id']); ?> - <?php echo ead_esc($emp['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Month</label>
                <select name="f_month" class="form-select">
                    <?php foreach ($months as $num => $name): ?>
                        <option value="<?php echo $num; ?>" <?php echo $f_month === $num ? 'selected' : ''; ?>><?php echo $name; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold small">Year</label>
                <select name="f_year" class="form-select">
                    <?php foreach ($years_range as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $f_year === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-12 d-flex align-items-end justify-content-end">
                <button type="submit" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">Submit</button>
            </div>
        </div>
    </form>
</div>

<?php if ($f_employee > 0 && $report_employee): ?>
    <?php ea_print_controls('portrait'); ?>

    <div class="card-custom">
        <div class="ad-report-header">
            <h4><?php echo ead_esc(ea_inst_name($pdo, $branch)); ?></h4>
            <div class="text-muted small">(<?php echo ead_esc(trim(($branch['address'] ?? '') . ', ' . ($branch['city'] ?? '') . '-' . ($branch['zip_code'] ?? ''), ', ')); ?>)</div>
            <div class="text-muted small">Phone: <?php echo ead_esc($branch['phone'] ?? ''); ?></div>
            <?php if (!empty($branch['email'])): ?><div class="small"><?php echo ead_esc($branch['email']); ?></div><?php endif; ?>

            <div class="mt-3 fw-semibold text-secondary">Attendance Details for the Month of <?php echo ead_esc($display_month_year); ?></div>
            <div class="text-secondary">ID : <?php echo ead_esc($report_employee['employee_id']); ?>, Name : <?php echo ead_esc($report_employee['name']); ?></div>

            <div class="mt-2">
                <span style="color:#d97706;font-weight:700;">Weekend : <?php echo (int) $summary['weekend']; ?></span>,
                <span style="color:#ec4899;font-weight:700;">Holidays : <?php echo (int) $summary['holidays']; ?></span>,
                <span style="color:#16a34a;font-weight:700;">Attend : <?php echo (int) $summary['attend']; ?></span>,
                <span style="color:#ef4444;font-weight:700;">Absent : <?php echo (int) $summary['absent']; ?></span>,
                <span style="color:#10b981;font-weight:700;">Green : <?php echo (int) $summary['green']; ?></span>,
                <span style="color:#f59e0b;font-weight:700;">Orange : <?php echo (int) $summary['orange']; ?></span>,
                <span style="color:#ef4444;font-weight:700;">Red : <?php echo (int) $summary['red']; ?></span>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered align-middle text-center m-0" style="font-size:13.5px;">
                <thead class="table-light">
                    <tr>
                        <th>Sl.</th>
                        <th>Date</th>
                        <th>Attend / Absent</th>
                        <th class="text-success">IN</th>
                        <th class="text-danger">OUT</th>
                        <th>Middle Punches</th>
                        <th style="background:#10b981;color:#fff;">G</th>
                        <th style="background:#f59e0b;color:#fff;">Y</th>
                        <th style="background:#ef4444;color:#fff;">R</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($report_rows): $sl = 1; foreach ($report_rows as $row):
                        $row_cls = $row['is_weekend'] ? 'table-warning bg-opacity-25' : (!empty($row['is_holiday']) ? 'table-info bg-opacity-25' : '');
                    ?>
                        <tr class="<?php echo $row_cls; ?>">
                            <td><?php echo $sl++; ?></td>
                            <td class="text-start">
                                <?php echo date('d, M Y', strtotime($row['date'])); ?><br>
                                <small class="text-muted">(<?php echo ead_esc($row['day']); ?>)</small>
                                <?php if (!empty($row['is_holiday']) && !empty($row['holiday_title'])): ?>
                                    <div class="small text-info-emphasis fw-semibold"><?php echo ead_esc($row['holiday_title']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($row['attended']): ?>
                                    <i class="fa-solid fa-check text-success fw-bold"></i>
                                <?php elseif ($row['is_weekend']): ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Weekend</span>
                                <?php elseif (!empty($row['is_holiday'])): ?>
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Holiday</span>
                                <?php else: ?>
                                    <i class="fa-solid fa-xmark text-danger fw-bold"></i>
                                <?php endif; ?>
                            </td>
                            <td class="text-success fw-bold"><?php echo $row['in'] ? ead_esc(date('h:i A', strtotime($row['in']))) : ''; ?></td>
                            <td class="text-danger fw-bold"><?php echo $row['out'] ? ead_esc(date('h:i A', strtotime($row['out']))) : ''; ?></td>
                            <td class="small"><?php echo $row['middle'] ? ead_esc(implode(', ', $row['middle'])) : ''; ?></td>
                            <td><?php echo $row['mark'] === 'G' ? '<span class="mark-dot mark-G"></span>' : ''; ?></td>
                            <td><?php echo $row['mark'] === 'Y' ? '<span class="mark-dot mark-Y"></span>' : ''; ?></td>
                            <td><?php echo $row['mark'] === 'R' ? '<span class="mark-dot mark-R"></span>' : ''; ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="9" class="text-muted py-4">এই মাসে দেখানোর মতো কোনো দিন নেই।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php elseif ($f_employee > 0): ?>
    <div class="alert alert-warning">কর্মী পাওয়া যায়নি।</div>
<?php else: ?>
    <div class="card-custom text-center text-muted py-4">
        <i class="fa-solid fa-arrow-up"></i> রিপোর্ট দেখতে উপর থেকে একজন <b>Employee</b> সিলেক্ট করে Submit চাপুন।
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
function eadCascade(resetDesig) {
    var typeSel    = document.getElementById('ead_type');
    var empTypeSel = document.getElementById('ead_emp_type');
    var desigSel   = document.getElementById('ead_desig');
    var shiftSel   = document.getElementById('ead_shift');
    var empSel     = document.getElementById('ead_emp');
    if (!typeSel || !desigSel || !empSel) return;

    var rType   = typeSel.value;
    var empType = empTypeSel ? empTypeSel.value : '0';
    var shift   = shiftSel ? shiftSel.value : '0';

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

    var desig = desigSel.value;
    Array.from(empSel.options).forEach(function (opt) {
        if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
        var ok = true;
        if (rType && (opt.getAttribute('data-type') || '') !== rType) ok = false;
        if (empType && empType !== '0' && (opt.getAttribute('data-emp-type') || '0') !== empType) ok = false;
        if (desig && desig !== '0' && (opt.getAttribute('data-desig') || '0') !== desig) ok = false;
        if (shift && shift !== '0' && (opt.getAttribute('data-shift') || '0') !== shift) ok = false;
        opt.hidden = !ok;
        if (!ok && opt.selected) { empSel.value = ''; }
    });
}
document.addEventListener('DOMContentLoaded', function () { eadCascade(false); });
</script>
