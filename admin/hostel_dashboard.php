<?php
// admin/hostel_dashboard.php - Hostel Management > Overview & Occupancy
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$branchName = function_exists('branch_current_name') ? branch_current_name($pdo) : 'All Branch';

// Buildings & Occupancy Stats
$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'b.branch_id');
$bWhere = $wB ? (' WHERE ' . implode(' AND ', $wB)) : '';

$stBldgs = $pdo->prepare(
    "SELECT b.*,
            COUNT(DISTINCT r.id) AS room_count,
            COUNT(bd.id) AS total_beds,
            SUM(CASE WHEN bd.status = 'Occupied' THEN 1 ELSE 0 END) AS occupied_beds,
            SUM(CASE WHEN bd.status = 'Available' THEN 1 ELSE 0 END) AS available_beds,
            SUM(CASE WHEN bd.status = 'Maintenance' THEN 1 ELSE 0 END) AS maint_beds
     FROM hostel_buildings b
     LEFT JOIN hostel_rooms r ON r.building_id = b.id
     LEFT JOIN hostel_beds bd ON bd.room_id = r.id
     $bWhere
     GROUP BY b.id
     ORDER BY b.status = 'Active' DESC, b.name ASC"
);
$stBldgs->execute($pB);
$buildings = $stBldgs->fetchAll(PDO::FETCH_ASSOC);

$totalBldgs = count($buildings);
$totalRooms = 0; $totalBeds = 0; $occupiedBeds = 0; $availBeds = 0; $maintBeds = 0;
foreach ($buildings as $b) {
    $totalRooms   += (int) $b['room_count'];
    $totalBeds    += (int) $b['total_beds'];
    $occupiedBeds += (int) $b['occupied_beds'];
    $availBeds    += (int) $b['available_beds'];
    $maintBeds    += (int) $b['maint_beds'];
}
$occPct = $totalBeds > 0 ? round(($occupiedBeds / $totalBeds) * 100, 1) : 0.0;

// Active Boarders
$wAl = ["status = 'Active'"]; $pAl = [];
branch_apply_filter($wAl, $pAl, 'branch_id');
$stAlCnt = $pdo->prepare("SELECT COUNT(*) FROM hostel_allocations WHERE " . implode(' AND ', $wAl));
$stAlCnt->execute($pAl);
$activeBoarders = (int) $stAlCnt->fetchColumn();

// Gate Passes (Pending & Checked Out / Overdue)
$wGp = []; $pGp = [];
branch_apply_filter($wGp, $pGp, 'gp.branch_id');
$gpScope = $wGp ? (' AND ' . implode(' AND ', $wGp)) : '';
$stGpKpi = $pdo->prepare(
    "SELECT
        SUM(CASE WHEN gp.status = 'Pending' THEN 1 ELSE 0 END) AS pending_cnt,
        SUM(CASE WHEN gp.status = 'Checked Out' THEN 1 ELSE 0 END) AS out_cnt,
        SUM(CASE WHEN gp.status = 'Checked Out' AND gp.expected_return < NOW() THEN 1 ELSE 0 END) AS overdue_cnt
     FROM hostel_gate_passes gp WHERE 1=1 $gpScope"
);
$stGpKpi->execute($pGp);
$gpKpi = $stGpKpi->fetch(PDO::FETCH_ASSOC) ?: [];

// Active Visitors inside campus
$wVis = ["v.check_out_at IS NULL"]; $pVis = [];
branch_apply_filter($wVis, $pVis, 'v.branch_id');
$stVis = $pdo->prepare(
    "SELECT v.*, s.name_en AS student_name, s.student_id AS student_code
     FROM hostel_visitors v
     LEFT JOIN students s ON s.id = v.student_id
     WHERE " . implode(' AND ', $wVis) . "
     ORDER BY v.check_in_at DESC LIMIT 6"
);
$stVis->execute($pVis);
$activeVisitors = $stVis->fetchAll(PDO::FETCH_ASSOC);

// Today's Night Attendance summary
$today = date('Y-m-d');
$wAtt = ["attendance_date = ?"]; $pAtt = [$today];
branch_apply_filter($wAtt, $pAtt, 'branch_id');
$stAtt = $pdo->prepare(
    "SELECT
        COUNT(*) AS marked_cnt,
        SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_cnt,
        SUM(CASE WHEN status = 'On Gate Pass' THEN 1 ELSE 0 END) AS pass_cnt,
        SUM(CASE WHEN status IN ('Absent','Sick') THEN 1 ELSE 0 END) AS alert_cnt
     FROM hostel_attendance WHERE " . implode(' AND ', $wAtt)
);
$stAtt->execute($pAtt);
$attKpi = $stAtt->fetch(PDO::FETCH_ASSOC) ?: [];

// Current Month Fee Collection vs Due
$curYm = date('Y-m');
$wFee = ["month_year = ?"]; $pFee = [$curYm];
branch_apply_filter($wFee, $pFee, 'branch_id');
$stFee = $pdo->prepare(
    "SELECT COALESCE(SUM(net_amount),0) AS billed, COALESCE(SUM(paid_amount),0) AS collected
     FROM hostel_fee_invoices WHERE " . implode(' AND ', $wFee)
);
$stFee->execute($pFee);
$feeKpi = $stFee->fetch(PDO::FETCH_ASSOC) ?: [];
$feeDue = max(0.0, (float) ($feeKpi['billed'] ?? 0) - (float) ($feeKpi['collected'] ?? 0));

// Monthly Expenses & Assigned Hostel Staff
$monthExpense = 0.0;
$hostelStaffCnt = 0;
try {
    $wEx = ["expense_date BETWEEN ? AND ?"]; $pEx = [$curYm . '-01', date('Y-m-t', strtotime($curYm . '-01'))];
    branch_apply_filter($wEx, $pEx, 'branch_id');
    $stEx = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM hostel_expenses WHERE " . implode(' AND ', $wEx));
    $stEx->execute($pEx);
    $monthExpense = (float) $stEx->fetchColumn();

    $wHs = ["status = 'Active'"]; $pHs = [];
    branch_apply_filter($wHs, $pHs, 'branch_id');
    $stHs = $pdo->prepare("SELECT COUNT(*) FROM hostel_staff WHERE " . implode(' AND ', $wHs));
    $stHs->execute($pHs);
    $hostelStaffCnt = (int) $stHs->fetchColumn();
} catch (Throwable $e) {}

// Recent Gate Passes
$stRecentGp = $pdo->prepare(
    "SELECT gp.*, s.name_en AS student_name, s.student_id AS student_code
     FROM hostel_gate_passes gp
     LEFT JOIN students s ON s.id = gp.student_id
     WHERE 1=1 $gpScope
     ORDER BY gp.created_at DESC LIMIT 6"
);
$stRecentGp->execute($pGp);
$recentPasses = $stRecentGp->fetchAll(PDO::FETCH_ASSOC);

// Recent Allocations
$wRa = ["a.status = 'Active'"]; $pRa = [];
branch_apply_filter($wRa, $pRa, 'a.branch_id');
$stRecentAl = $pdo->prepare(
    "SELECT a.*, s.name_en AS student_name, s.student_id AS student_code, s.roll_no,
            b.name AS building_name, r.room_no, bd.bed_label
     FROM hostel_allocations a
     LEFT JOIN students s ON s.id = a.student_id
     LEFT JOIN hostel_buildings b ON b.id = a.building_id
     LEFT JOIN hostel_rooms r ON r.id = a.room_id
     LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
     WHERE " . implode(' AND ', $wRa) . "
     ORDER BY a.id DESC LIMIT 6"
);
$stRecentAl->execute($pRa);
$recentAllocs = $stRecentAl->fetchAll(PDO::FETCH_ASSOC);

if (($_GET['print_report'] ?? '') === '1'):
    require_once __DIR__ . '/../config/modern_print_kit.php';

    $base_fee_map = [];
    try {
        $wBf = []; $pBf = [];
        branch_apply_filter($wBf, $pBf, 'branch_id');
        $bfSql = "SELECT building_id, COALESCE(MIN(NULLIF(monthly_seat_fee, 0)), 0) AS min_fee
                  FROM hostel_rooms" . ($wBf ? (' WHERE ' . implode(' AND ', $wBf)) : '') . " GROUP BY building_id";
        $stBf = $pdo->prepare($bfSql);
        $stBf->execute($pBf);
        foreach ($stBf->fetchAll(PDO::FETCH_ASSOC) as $bfr) {
            $base_fee_map[(int) $bfr['building_id']] = (float) $bfr['min_fee'];
        }
    } catch (Throwable $e) {}

    $mpk_hostels = [];
    foreach ($buildings as $b) {
        $w_parts = array_filter([trim((string) ($b['warden_name'] ?? '')), trim((string) ($b['warden_phone'] ?? ''))]);
        $mpk_hostels[] = [
            'hostel_name'    => (string) ($b['name'] ?? ''),
            'hostel_type'    => (string) ($b['hostel_type'] ?? 'Hostel'),
            'warden_info'    => $w_parts ? implode(' · ', $w_parts) : '—',
            'total_rooms'    => (int) ($b['room_count'] ?? 0),
            'total_seats'    => (int) ($b['total_beds'] ?? 0),
            'occupied_seats' => (int) ($b['occupied_beds'] ?? 0),
            'base_fee'       => $base_fee_map[(int) ($b['id'] ?? 0)] ?? 0.0,
        ];
    }

    $mpk_residents = [];
    $expected_fee = 0.0;
    try {
        $wRes = ["a.status = 'Active'"]; $pRes = [];
        branch_apply_filter($wRes, $pRes, 'a.branch_id');
        $stRes = $pdo->prepare(
            "SELECT s.name_en AS student_name, s.roll_no, COALESCE(ac.class_name, '—') AS class_name,
                    b.name AS hostel_name, r.room_no, COALESCE(bd.bed_label, '—') AS bed_no,
                    (COALESCE(a.monthly_seat_fee, 0) + COALESCE(a.monthly_mess_fee, 0)) AS monthly_fee
             FROM hostel_allocations a
             LEFT JOIN students s ON s.id = a.student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             LEFT JOIN hostel_buildings b ON b.id = a.building_id
             LEFT JOIN hostel_rooms r ON r.id = a.room_id
             LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
             WHERE " . implode(' AND ', $wRes) . "
             ORDER BY b.name ASC, r.room_no ASC, (s.roll_no + 0) ASC, s.roll_no ASC"
        );
        $stRes->execute($pRes);
        foreach ($stRes->fetchAll(PDO::FETCH_ASSOC) as $rr) {
            $mf = (float) ($rr['monthly_fee'] ?? 0);
            $expected_fee += $mf;
            $mpk_residents[] = [
                'student_name' => (string) ($rr['student_name'] ?? 'Student'),
                'roll_no'      => (string) ($rr['roll_no'] ?? ''),
                'class_name'   => (string) ($rr['class_name'] ?? '—'),
                'hostel_name'  => (string) ($rr['hostel_name'] ?? ''),
                'room_no'      => (string) ($rr['room_no'] ?? ''),
                'bed_no'       => (string) ($rr['bed_no'] ?? '—'),
                'monthly_fee'  => $mf,
            ];
        }
    } catch (Throwable $e) {}
?>
<div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a href="index.php?page=hostel_dashboard" class="btn btn-secondary btn-sm fw-bold"><i class="fa-solid fa-arrow-left me-1"></i> Back to Hostel Dashboard</a>
    <button type="button" class="btn btn-success btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print me-1"></i> Print Hostel Report</button>
</div>
<?php echo mpk_render_hostel_report($pdo, $mpk_hostels, $mpk_residents, [
    'hostels'      => $totalBldgs,
    'rooms'        => $totalRooms,
    'seats'        => $totalBeds,
    'residents'    => count($mpk_residents),
    'expected_fee' => $expected_fee,
]); ?>
<?php else: ?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_dashboard', $branchName); ?>

<?php if ((int) ($gpKpi['overdue_cnt'] ?? 0) > 0 || (int) ($gpKpi['pending_cnt'] ?? 0) > 0): ?>
<div class="alert alert-warning py-2 px-3 small no-print mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <i class="fa-solid fa-triangle-exclamation me-1"></i>
        <strong>সিকিউরিটি সতর্কতা:</strong>
        <?php if ((int) ($gpKpi['pending_cnt'] ?? 0) > 0): ?>
            অনুমোদনের অপেক্ষায় গেট পাস: <strong><?php echo (int) $gpKpi['pending_cnt']; ?>টি</strong>
        <?php endif; ?>
        <?php if ((int) ($gpKpi['overdue_cnt'] ?? 0) > 0): ?>
            &bull; নির্ধারিত সময়ের পরও হোস্টেলে ফেরেনি: <strong class="text-danger"><?php echo (int) $gpKpi['overdue_cnt']; ?> জন</strong>
        <?php endif; ?>
    </div>
    <a href="index.php?page=hostel_gatepass" class="btn btn-sm btn-warning text-dark fw-bold">Manage Gate Passes &rarr;</a>
</div>
<?php endif; ?>

<div class="card-custom mb-3">
    <?php echo tprint_header_html($pdo, 'Hostel Occupancy & Operations Summary', 'Scope: ' . $branchName . ' | Active Boarders: ' . $activeBoarders); ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0 text-dark d-print-none"><i class="fa-solid fa-chart-pie text-success me-2"></i>Overview &amp; Occupancy</h5>
            <p class="text-muted mb-0 no-print" style="font-size:13px;">আবাসিক ভবন, সিট/বেড ক্যাপাসিটি, নৈশ হাজিরা, গেট পাস ও হোস্টেল ফি-র সারসংক্ষেপ।</p>
        </div>
        <div class="d-flex gap-2 flex-wrap no-print">
            <a href="index.php?page=hostel_rooms" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-building me-1"></i> Rooms &amp; Bed Matrix</a>
            <a href="index.php?page=hostel_attendance" class="btn btn-sm btn-outline-dark fw-semibold"><i class="fa-solid fa-moon me-1"></i> Night Roll Call</a>
            <a href="index.php?page=hostel_dashboard&print_report=1" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-file-invoice me-1"></i> Emerald Report</a>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl-4 col-xxl">
            <div class="hst-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="hst-kpi-label">Hostel Capacity</div>
                        <div class="hst-kpi-val text-success"><?php echo $occupiedBeds; ?> / <?php echo $totalBeds; ?></div>
                    </div>
                    <span class="hst-kpi-icon bg-success bg-opacity-10 text-success"><i class="fa-solid fa-bed"></i></span>
                </div>
                <div class="hst-kpi-foot">
                    Occupancy: <strong><?php echo $occPct; ?>%</strong> &bull; Available: <strong class="text-success"><?php echo $availBeds; ?></strong>
                    <br>Buildings: <?php echo $totalBldgs; ?> &bull; Rooms: <?php echo $totalRooms; ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-4 col-xxl">
            <div class="hst-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="hst-kpi-label">Active Boarders</div>
                        <div class="hst-kpi-val text-primary"><?php echo $activeBoarders; ?></div>
                    </div>
                    <span class="hst-kpi-icon bg-primary bg-opacity-10 text-primary"><i class="fa-solid fa-users"></i></span>
                </div>
                <div class="hst-kpi-foot">Currently allotted residential students<?php if ($hostelStaffCnt > 0): ?> &bull; Staff/Wardens: <strong><?php echo $hostelStaffCnt; ?></strong><?php endif; ?><?php if ($maintBeds > 0): ?><br>Beds in maintenance: <?php echo $maintBeds; ?><?php endif; ?></div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-4 col-xxl">
            <div class="hst-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="hst-kpi-label">Tonight Roll Call</div>
                        <div class="hst-kpi-val"><?php echo (int) ($attKpi['present_cnt'] ?? 0); ?> <span class="fs-6 fw-normal text-muted">/ <?php echo (int) ($attKpi['marked_cnt'] ?? 0); ?></span></div>
                    </div>
                    <span class="hst-kpi-icon bg-dark bg-opacity-10 text-dark"><i class="fa-solid fa-moon"></i></span>
                </div>
                <div class="hst-kpi-foot">
                    On Gate Pass: <strong><?php echo (int) ($attKpi['pass_cnt'] ?? 0); ?></strong>
                    &bull; Absent/Sick: <strong class="text-danger"><?php echo (int) ($attKpi['alert_cnt'] ?? 0); ?></strong>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-6 col-xl-6 col-xxl">
            <div class="hst-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="hst-kpi-label">Gate Pass &amp; Visitors</div>
                        <div class="hst-kpi-val text-warning text-dark"><?php echo (int) ($gpKpi['out_cnt'] ?? 0); ?> <span class="fs-6 fw-normal text-muted">outside</span></div>
                    </div>
                    <span class="hst-kpi-icon bg-warning bg-opacity-10 text-warning"><i class="fa-solid fa-id-badge"></i></span>
                </div>
                <div class="hst-kpi-foot">
                    Pending Approval: <strong><?php echo (int) ($gpKpi['pending_cnt'] ?? 0); ?></strong>
                    &bull; Active Visitors: <strong><?php echo count($activeVisitors); ?></strong>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-6 col-xxl">
            <div class="hst-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="hst-kpi-label">Fees (<?php echo hostel_e($curYm); ?>)</div>
                        <div class="hst-kpi-val text-success"><?php echo hostel_money($feeKpi['collected'] ?? 0); ?></div>
                    </div>
                    <span class="hst-kpi-icon bg-info bg-opacity-10 text-info"><i class="fa-solid fa-file-invoice-dollar"></i></span>
                </div>
                <div class="hst-kpi-foot">
                    Billed: <strong><?php echo hostel_money($feeKpi['billed'] ?? 0); ?></strong>
                    &bull; Due: <strong class="text-danger"><?php echo hostel_money($feeDue); ?></strong>
                    <br>Expenses: <strong class="text-danger"><?php echo hostel_money($monthExpense); ?></strong>
                    &bull; <a href="index.php?page=hostel_accounts&amp;tab=monthly" class="text-decoration-none">P&amp;L &rarr;</a>
                </div>
            </div>
        </div>
    </div>

    <!-- Building Occupancy Breakdown -->
    <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-building text-success me-1"></i> Hostel Building Occupancy</h6>
    <?php if ($buildings): ?>
        <div class="row g-3 mb-4">
            <?php foreach ($buildings as $b):
                $bt = (int) $b['total_beds'];
                $bo = (int) $b['occupied_beds'];
                $bp = $bt > 0 ? round(($bo / $bt) * 100) : 0;
            ?>
            <div class="col-md-6 col-lg-4">
                <div class="border rounded-3 p-3 h-100 bg-light">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <div class="fw-bold text-dark"><?php echo hostel_e($b['name']); ?> <span class="badge bg-white text-dark border ms-1"><?php echo hostel_e($b['hostel_type']); ?></span></div>
                            <div class="small text-muted">Warden: <?php echo hostel_e($b['warden_name'] ?: 'Not Assigned'); ?> <?php echo $b['warden_phone'] ? '(' . hostel_e($b['warden_phone']) . ')' : ''; ?></div>
                        </div>
                        <a href="index.php?page=hostel_rooms&amp;building_id=<?php echo (int) $b['id']; ?>" class="btn btn-sm btn-outline-success no-print">Matrix</a>
                    </div>
                    <div class="progress mb-2" style="height:8px;">
                        <div class="progress-bar bg-success" style="width:<?php echo $bp; ?>%"></div>
                    </div>
                    <div class="d-flex justify-content-between small text-muted">
                        <span>Rooms: <strong><?php echo (int) $b['room_count']; ?></strong></span>
                        <span>Occupied: <strong><?php echo $bo; ?>/<?php echo $bt; ?></strong> (<?php echo $bp; ?>%)</span>
                        <span class="text-success">Free: <strong><?php echo (int) $b['available_beds']; ?></strong></span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="alert alert-light border text-muted small mb-4">
            এখনো কোনো হোস্টেল ভবন তৈরি হয়নি। <a href="index.php?page=hostel_rooms&amp;tab=buildings" class="fw-bold">Buildings &amp; Rooms</a> থেকে প্রথম হোস্টেল ভবন ও রুম তৈরি করুন।
        </div>
    <?php endif; ?>

    <div class="row g-3">
        <!-- Recent Allocations -->
        <div class="col-lg-6">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-bed text-primary me-1"></i> Recent Bed Allocations</h6>
                <a href="index.php?page=hostel_allocations" class="small text-decoration-none no-print">All Residents &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
                    <thead class="table-light"><tr><th>Student</th><th>Hostel / Room / Bed</th><th>Meal Plan</th><th>Since</th></tr></thead>
                    <tbody>
                        <?php if ($recentAllocs): foreach ($recentAllocs as $ra): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?php echo hostel_e($ra['student_name'] ?: ('#' . $ra['student_id'])); ?></div>
                                    <div class="text-muted small"><?php echo hostel_e($ra['student_code'] ?: ''); ?></div>
                                </td>
                                <td><?php echo hostel_e($ra['building_name'] . ' · Room ' . $ra['room_no'] . ' · ' . $ra['bed_label']); ?></td>
                                <td><span class="badge bg-light text-dark border"><?php echo hostel_e($ra['meal_plan']); ?></span></td>
                                <td class="text-nowrap"><?php echo hostel_e($ra['allocated_date']); ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="4" class="text-center text-muted py-3">এখনো কোনো সিট বরাদ্দ হয়নি।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Gate Passes -->
        <div class="col-lg-6">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-id-badge text-warning me-1"></i> Recent Gate Passes &amp; Visitors</h6>
                <a href="index.php?page=hostel_gatepass" class="small text-decoration-none no-print">Gate Desk &rarr;</a>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
                    <thead class="table-light"><tr><th>Pass No</th><th>Student</th><th>Type</th><th>Return Due</th><th>Status</th></tr></thead>
                    <tbody>
                        <?php if ($recentPasses): foreach ($recentPasses as $gp): ?>
                            <tr>
                                <td class="fw-semibold text-nowrap"><?php echo hostel_e($gp['pass_no']); ?></td>
                                <td><?php echo hostel_e($gp['student_name'] ?: ('#' . $gp['student_id'])); ?></td>
                                <td><?php echo hostel_e($gp['pass_type']); ?></td>
                                <td class="text-nowrap small"><?php echo hostel_e(substr((string) $gp['expected_return'], 0, 16)); ?></td>
                                <td><?php echo hostel_pass_badge((string) $gp['status']); ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">কোনো গেট পাস রেকর্ড নেই।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php echo hostel_print_signature_bar(); ?>
</div>
<?php endif; ?>
