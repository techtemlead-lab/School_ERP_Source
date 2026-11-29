<?php
require_once __DIR__ . '/employee_attendance_common.php';
require_once __DIR__ . '/../config/class_scope_filter.php';
// admin/employee_attendance_today.php - Attendance Module > Employee Attendance > Today's Attendance
// device_attendance_logs টেবিল থেকে (ZKTeco/eSSL ইত্যাদি ADMS পুশ ডেটা) নির্দিষ্ট দিনের
// IN/OUT পাঞ্চ বের করে employees টেবিলের সাথে ম্যাচ করে (rfid_card_no অথবা employee_id দিয়ে) দেখানো হয়।
// প্যাটার্ন: attendance_today.php (Student) থেকে হুবহু — শুধু students এর জায়গায় employees।

function eat_esc($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

// -----------------------------------------------------------
// Filters
// -----------------------------------------------------------
$f_date = $_GET['date'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_date)) { $f_date = date('Y-m-d'); }
$types_list = csf_hr_role_types();
$f_type  = trim($_GET['f_type'] ?? ($_GET['f_role_type'] ?? 'All'));
if ($f_type !== 'All' && !in_array($f_type, $types_list, true)) { $f_type = 'All'; }
$f_desig = (int) ($_GET['f_desig'] ?? 0);
$f_q     = trim($_GET['q'] ?? '');

$hr_opts = csf_hr_options_for_role($pdo, $f_type === 'All' ? '' : $f_type);
$designations_list = $hr_opts['designations'];
if ($f_type !== 'All' && $f_desig > 0 && !in_array($f_desig, array_map('intval', array_column($designations_list, 'id')), true)) {
    $f_desig = 0;
}

// -----------------------------------------------------------
// Data fetch — নির্দিষ্ট দিনের প্রতিটা কর্মীর প্রথম IN ও শেষ OUT পাঞ্চ বের করা হচ্ছে
// -----------------------------------------------------------
$rows = [];
$attendance_table_missing = false;

try {
    // সেভ করা punch_type ('in'/'out') ধরা হচ্ছে না — ডিভাইস/এজেন্ট থেকে ক্রম উল্টে এলে IN হারিয়ে যেত।
    // এখন দিনের সব পাঞ্চ সময় ধরে: প্রথম = IN, শেষ = OUT (২টার বেশি হলে), মাঝেরগুলো = Middle Punch।
    $sql = "SELECT e.id, e.employee_id, e.name, e.type, dg.title AS designation_title, l.punch_time
            FROM device_attendance_logs l
            JOIN employees e ON (e.rfid_card_no = l.person_uid OR e.employee_id = l.person_uid OR e.tracking_id = l.person_uid OR e.device_serial = l.person_uid)
            LEFT JOIN designations dg ON dg.id = e.designation_id
            WHERE l.person_type = 'employee' AND DATE(l.punch_time) = ?";
    $params = [$f_date];

    if ($f_type !== 'All') {
        $sql .= " AND e.type = ?";
        $params[] = $f_type;
    }
    if ($f_desig > 0) {
        $sql .= " AND e.designation_id = ?";
        $params[] = $f_desig;
    }
    if ($f_q !== '') {
        $sql .= " AND (e.name LIKE ? OR e.employee_id LIKE ?)";
        $like = '%' . $f_q . '%';
        $params[] = $like; $params[] = $like;
    }
    $eat_bw = []; $eat_bp = [];
    branch_apply_filter($eat_bw, $eat_bp, 'e.branch_id');
    if ($eat_bw) {
        $sql .= ' AND ' . implode(' AND ', $eat_bw);
        $params = array_merge($params, $eat_bp);
    }
    $sql .= " ORDER BY l.punch_time ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $by_emp = [];
    foreach ($stmt->fetchAll() as $r) {
        $k = $r['id'];
        if (!isset($by_emp[$k])) { $by_emp[$k] = $r + ['times' => []]; }
        $by_emp[$k]['times'][$r['punch_time']] = true; // একই সময় দুবার এলে একটাই
    }
    foreach ($by_emp as $e) {
        $dt = ea_day_times(array_keys($e['times']));
        $e['time_in']  = $dt['in'];
        $e['time_out'] = $dt['out'];
        $e['middle']   = $dt['middle'];
        $rows[] = $e;
    }
    usort($rows, function ($x, $y) { return strcmp($x['time_in'], $y['time_in']) ?: strcmp($x['name'], $y['name']); });
} catch (PDOException $e) {
    $attendance_table_missing = true;
    error_log('employee_attendance_today.php query failed: ' . $e->getMessage());
}

$total_present = count($rows);
$display_date  = date('F j, Y', strtotime($f_date));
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
        .card-custom table { width: 100% !important; font-size: 10px !important; }
        .card-custom table th, .card-custom table td { padding: 2px 4px !important; }
        .card-custom table thead { display: table-header-group; }
        .card-custom table tr { page-break-inside: avoid; }
    }
</style>

<?php ea_print_controls('landscape'); ?>
<div class="card-custom">
    <?php ea_print_header($pdo, 'Employees Attendance (' . $display_date . ')', false); ?>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h6 class="fw-bold text-dark m-0 d-print-none">
            <i class="fa-solid fa-user-check text-primary"></i>
            Employees Attendance <span class="text-danger">(<?php echo eat_esc($display_date); ?>)</span>
        </h6>
        <div class="d-flex align-items-center gap-3">
            <div class="fw-bold text-dark">Total : (<?php echo (int) $total_present; ?>)</div>
            
        </div>
    </div>

    <!-- Filter Bar -->
    <form method="GET" class="row g-2 align-items-center mb-3 no-print">
        <input type="hidden" name="page" value="employee_attendance_today">
        <div class="col-6 col-md-2">
            <input type="date" name="date" class="form-control form-control-sm" value="<?php echo eat_esc($f_date); ?>" max="<?php echo date('Y-m-d'); ?>">
        </div>
        <div class="col-6 col-md-3">
            <select name="f_type" class="form-select form-select-sm" data-server-scoped="<?php echo $f_type !== 'All' ? eat_esc($f_type) : ''; ?>" onchange="if(this.dataset.serverScoped && this.dataset.serverScoped!==this.value){ this.form.submit(); }">
                <option value="All">-- All Role Types --</option>
                <?php foreach ($types_list as $t): ?>
                    <option value="<?php echo eat_esc($t); ?>" <?php echo $f_type === $t ? 'selected' : ''; ?>><?php echo eat_esc($t); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <select name="f_desig" class="form-select form-select-sm">
                <option value="0">-- All Designations --</option>
                <?php foreach ($designations_list as $dg): ?>
                    <option value="<?php echo (int) $dg['id']; ?>" data-role-type="<?php echo eat_esc($dg['type'] ?? ''); ?>" <?php echo $f_desig === (int) $dg['id'] ? 'selected' : ''; ?>><?php echo eat_esc($dg['title']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search ID or Name" value="<?php echo eat_esc($f_q); ?>">
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary flex-fill"><i class="fa-solid fa-filter"></i> Filter</button>
            <a href="index.php?page=employee_attendance_today" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="fa-solid fa-rotate"></i></a>
        </div>
    </form>

    <?php if ($attendance_table_missing): ?>
        <div class="alert alert-warning py-2 small mb-3">
            <i class="fa-solid fa-triangle-exclamation"></i>
            Attendance ডিভাইস ডেটা টেবিল এখনো সেটআপ হয়নি। প্রথমে <a href="index.php?page=device_settings">Device Settings</a> থেকে অ্যাটেন্ডেন্স মেশিন যোগ করুন।
        </div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-bordered text-center align-middle m-0" style="font-size: 13.5px;">
            <thead class="table-light">
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Designation</th>
                    <th>Type</th>
                    <th style="color:#10b981;">IN</th>
                    <th style="color:#ef4444;">OUT</th>
                    <th>Middle Punch</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($rows): foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo eat_esc($r['employee_id']); ?></td>
                        <td class="text-start fw-semibold"><?php echo eat_esc($r['name']); ?></td>
                        <td><?php echo eat_esc($r['designation_title']); ?></td>
                        <td><?php echo eat_esc($r['type']); ?></td>
                        <td class="fw-bold text-success">
                            <?php echo $r['time_in'] ? eat_esc(date('h:i A', strtotime($r['time_in']))) : '-'; ?>
                        </td>
                        <td class="fw-bold text-danger">
                            <?php echo $r['time_out'] ? eat_esc(date('h:i A', strtotime($r['time_out']))) : '-'; ?>
                        </td>
                        <td>
                            <?php if ($r['middle']): ?>
                                <span class="badge bg-secondary"><?php echo count($r['middle']); ?> বার</span>
                                <div class="small text-muted"><?php echo eat_esc(implode(', ', array_map(function ($m) { return date('h:i A', strtotime($m)); }, $r['middle']))); ?></div>
                            <?php else: ?><span class="text-muted">-</span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7" class="text-muted py-3">No data found</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
