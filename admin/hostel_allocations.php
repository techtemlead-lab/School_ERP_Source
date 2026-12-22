<?php
// admin/hostel_allocations.php - Hostel Management > Resident Allocation, Transfer, Vacate & Seat Slip
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$ha_msg = $_SESSION['ha_msg'] ?? '';
$ha_err = $_SESSION['ha_err'] ?? '';
unset($_SESSION['ha_msg'], $_SESSION['ha_err']);

$canAdd  = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_allocations', 'add');
$canEdit = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_allocations', 'edit');

$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ha_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=hostel_allocations');
        exit();
    }

    if (isset($_POST['allocate_bed'])) {
        if (!$canAdd) {
            $_SESSION['ha_err'] = 'আপনার সিট বরাদ্দ করার অনুমতি নেই।';
        } else {
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $bedId     = (int) ($_POST['bed_id'] ?? 0);
            $allocDate = trim((string) ($_POST['allocated_date'] ?? date('Y-m-d')));
            $seatFee   = max(0.0, round((float) ($_POST['monthly_seat_fee'] ?? 0), 2));
            $messFee   = max(0.0, round((float) ($_POST['monthly_mess_fee'] ?? 0), 2));
            $deposit   = max(0.0, round((float) ($_POST['security_deposit'] ?? 0), 2));
            $mealPlan  = (string) ($_POST['meal_plan'] ?? 'Full Board');
            $emName    = trim((string) ($_POST['emergency_contact_name'] ?? ''));
            $emPhone   = trim((string) ($_POST['emergency_contact_phone'] ?? ''));
            $medNotes  = trim((string) ($_POST['medical_notes'] ?? ''));
            $remarks   = trim((string) ($_POST['remarks'] ?? ''));

            if (!in_array($mealPlan, hostel_meal_plans(), true)) { $mealPlan = 'Full Board'; }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $allocDate)) { $allocDate = date('Y-m-d'); }

            $bed = hostel_scoped_row($pdo, 'hostel_beds', $bedId);
            $room = $bed ? hostel_scoped_row($pdo, 'hostel_rooms', (int) $bed['room_id']) : null;
            if (!$bed || !$room || $bed['status'] !== 'Available') {
                $_SESSION['ha_err'] = 'নির্বাচিত বেডটি বর্তমানে খালি নেই।';
            } elseif ($studentId <= 0) {
                $_SESSION['ha_err'] = 'সঠিক শিক্ষার্থী নির্বাচন করুন।';
            } else {
                $chk = $pdo->prepare("SELECT id FROM hostel_allocations WHERE student_id = ? AND status = 'Active' LIMIT 1");
                $chk->execute([$studentId]);
                if ($chk->fetchColumn()) {
                    $_SESSION['ha_err'] = 'এই শিক্ষার্থীর ইতিমধ্যে একটি Active হোস্টেল সিট রয়েছে (প্রয়োজনে Transfer করুন)।';
                } else {
                    try {
                        $pdo->beginTransaction();
                        $bid = $room['branch_id'] ?? branch_id_for_insert();
                        $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                        $pdo->prepare(
                            "INSERT INTO hostel_allocations
                             (branch_id, student_id, building_id, room_id, bed_id, allocated_date, monthly_seat_fee, monthly_mess_fee, security_deposit, meal_plan, emergency_contact_name, emergency_contact_phone, medical_notes, status, remarks, created_by)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?, ?)"
                        )->execute([
                            $bid, $studentId, (int) $room['building_id'], (int) $room['id'], $bedId, $allocDate,
                            $seatFee, $messFee, $deposit, $mealPlan,
                            ($emName ?: null), ($emPhone ?: null), ($medNotes ?: null), ($remarks ?: null), $actor
                        ]);
                        $pdo->prepare("UPDATE hostel_beds SET status = 'Occupied', current_student_id = ? WHERE id = ?")
                            ->execute([$studentId, $bedId]);
                        $pdo->prepare("UPDATE students SET is_hostel_student = 1 WHERE id = ?")->execute([$studentId]);
                        hostel_refresh_room_status($pdo, (int) $room['id']);
                        $pdo->commit();
                        if (function_exists('sec_log_activity')) {
                            sec_log_activity($pdo, 'Hostel', 'Create', "শিক্ষার্থী #{$studentId} কে Room {$room['room_no']} / Bed {$bed['bed_label']} বরাদ্দ করা হয়েছে");
                        }
                        $_SESSION['ha_msg'] = "সিট বরাদ্দ সম্পন্ন হয়েছে (Room {$room['room_no']} · {$bed['bed_label']})।";
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        $_SESSION['ha_err'] = 'সিট বরাদ্দ করতে সমস্যা হয়েছে।';
                    }
                }
            }
        }
        header('Location: index.php?page=hostel_allocations');
        exit();
    } elseif (isset($_POST['transfer_bed'])) {
        $allocId  = (int) ($_POST['allocation_id'] ?? 0);
        $newBedId = (int) ($_POST['new_bed_id'] ?? 0);
        $alloc    = hostel_scoped_row($pdo, 'hostel_allocations', $allocId);
        $newBed   = hostel_scoped_row($pdo, 'hostel_beds', $newBedId);
        $newRoom  = $newBed ? hostel_scoped_row($pdo, 'hostel_rooms', (int) $newBed['room_id']) : null;

        if (!$canEdit || !$alloc || $alloc['status'] !== 'Active' || !$newBed || !$newRoom || $newBed['status'] !== 'Available') {
            $_SESSION['ha_err'] = 'রুম/বেড পরিবর্তন করা সম্ভব নয়। নির্বাচিত নতুন বেড খালি থাকতে হবে।';
        } else {
            try {
                $pdo->beginTransaction();
                $today = date('Y-m-d');
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');

                $pdo->prepare("UPDATE hostel_allocations SET status = 'Transferred', vacated_date = ? WHERE id = ?")
                    ->execute([$today, $allocId]);
                $pdo->prepare("UPDATE hostel_beds SET status = 'Available', current_student_id = NULL WHERE id = ?")
                    ->execute([(int) $alloc['bed_id']]);
                hostel_refresh_room_status($pdo, (int) $alloc['room_id']);

                $pdo->prepare(
                    "INSERT INTO hostel_allocations
                     (branch_id, student_id, building_id, room_id, bed_id, allocated_date, monthly_seat_fee, monthly_mess_fee, security_deposit, meal_plan, emergency_contact_name, emergency_contact_phone, medical_notes, status, remarks, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active', ?, ?)"
                )->execute([
                    $alloc['branch_id'], (int) $alloc['student_id'], (int) $newRoom['building_id'], (int) $newRoom['id'], $newBedId, $today,
                    $newRoom['monthly_seat_fee'], ($alloc['meal_plan'] === 'No Mess' ? 0 : $newRoom['monthly_mess_fee']),
                    $alloc['security_deposit'], $alloc['meal_plan'], $alloc['emergency_contact_name'], $alloc['emergency_contact_phone'],
                    $alloc['medical_notes'], 'Transferred from Room #' . $alloc['room_id'], $actor
                ]);
                $pdo->prepare("UPDATE hostel_beds SET status = 'Occupied', current_student_id = ? WHERE id = ?")
                    ->execute([(int) $alloc['student_id'], $newBedId]);
                hostel_refresh_room_status($pdo, (int) $newRoom['id']);

                $pdo->commit();
                $_SESSION['ha_msg'] = "শিক্ষার্থীর বেড স্থানান্তর সম্পন্ন হয়েছে (Room {$newRoom['room_no']} · {$newBed['bed_label']})।";
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $_SESSION['ha_err'] = 'বেড স্থানান্তর করতে সমস্যা হয়েছে।';
            }
        }
        header('Location: index.php?page=hostel_allocations');
        exit();
    } elseif (isset($_POST['vacate_bed'])) {
        $allocId = (int) ($_POST['allocation_id'] ?? 0);
        $alloc = hostel_scoped_row($pdo, 'hostel_allocations', $allocId);
        if (!$canEdit || !$alloc || $alloc['status'] !== 'Active') {
            $_SESSION['ha_err'] = 'সিট বাতিল করা সম্ভব নয়।';
        } else {
            try {
                $secDep = (float) ($alloc['security_deposit'] ?? 0);
                $damageDed = max(0.0, round((float) ($_POST['damage_deduction'] ?? 0), 2));
                $rawRef = trim((string) ($_POST['deposit_refunded'] ?? ''));
                $depRefund = ($rawRef !== '' && is_numeric($rawRef)) ? max(0.0, round((float) $rawRef, 2)) : max(0.0, round($secDep - $damageDed, 2));
                $refNote = trim((string) ($_POST['refund_note'] ?? ''));
                $pdo->beginTransaction();
                $pdo->prepare(
                    "UPDATE hostel_allocations
                     SET status = 'Vacated', vacated_date = CURDATE(), damage_deduction = ?, deposit_refunded = ?, refund_date = CURDATE(), refund_note = ?
                     WHERE id = ?"
                )->execute([$damageDed, $depRefund, ($refNote !== '' ? mb_substr($refNote, 0, 255) : null), $allocId]);
                $pdo->prepare("UPDATE hostel_beds SET status = 'Available', current_student_id = NULL WHERE id = ?")->execute([(int) $alloc['bed_id']]);
                $pdo->prepare("UPDATE students SET is_hostel_student = 0 WHERE id = ?")->execute([(int) $alloc['student_id']]);
                hostel_refresh_room_status($pdo, (int) $alloc['room_id']);
                $pdo->commit();
                $_SESSION['ha_msg'] = 'আবাসিক সিট Vacate (খালি) ও Caution Deposit সমন্বয় (৳' . number_format($depRefund, 2) . ') করা হয়েছে।';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $_SESSION['ha_err'] = 'সিট খালি করতে সমস্যা হয়েছে।';
            }
        }
        header('Location: index.php?page=hostel_allocations');
        exit();
    }
}

// Printable Seat Allotment Slip
$printSlipId = (int) ($_GET['print_slip'] ?? 0);
if ($printSlipId > 0) {
    $slipRow = hostel_scoped_row($pdo, 'hostel_allocations', $printSlipId);
    if ($slipRow) {
        $stS = $pdo->prepare(
            "SELECT a.*, s.name_en, s.student_id AS stu_code, s.roll_no, s.father_name, s.mobile, s.father_phone,
                    ac.class_name, asec.section_name, b.name AS building_name, b.warden_name, b.warden_phone, b.curfew_time,
                    r.room_no, r.floor_label, r.room_type, bd.bed_label
             FROM hostel_allocations a
             LEFT JOIN students s ON s.id = a.student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             LEFT JOIN academic_sections asec ON asec.id = s.section_id
             LEFT JOIN hostel_buildings b ON b.id = a.building_id
             LEFT JOIN hostel_rooms r ON r.id = a.room_id
             LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
             WHERE a.id = ?"
        );
        $stS->execute([$printSlipId]);
        $sl = $stS->fetch(PDO::FETCH_ASSOC);
        if ($sl) {
            echo tprint_page_css('portrait', 12);
            hostel_render_top_nav('hostel_allocations', $branchDisplay);
            ?>
            <div class="card-custom" style="max-width:760px;margin:0 auto;">
                <?php echo tprint_header_html($pdo, 'Hostel Seat Allotment Slip', 'Allotment #' . (int) $sl['id'] . ' | Date: ' . $sl['allocated_date']); ?>
                <div class="d-flex justify-content-end gap-2 mb-3 no-print">
                    <a href="index.php?page=hostel_allocations" class="btn btn-sm btn-outline-secondary">Back</a>
                    <button type="button" onclick="window.print()" class="btn btn-sm btn-dark"><i class="fa-solid fa-print me-1"></i> Print Slip</button>
                </div>
                <table class="table table-bordered table-sm mb-3" style="font-size:13px;">
                    <tr><th style="width:28%;">Student Name</th><td><strong><?php echo hostel_e($sl['name_en']); ?></strong></td><th style="width:22%;">Student ID / Roll</th><td><?php echo hostel_e($sl['stu_code'] . ' / Roll ' . $sl['roll_no']); ?></td></tr>
                    <tr><th>Class / Section</th><td><?php echo hostel_e(($sl['class_name'] ?: '-') . ($sl['section_name'] ? ' (' . $sl['section_name'] . ')' : '')); ?></td><th>Guardian / Phone</th><td><?php echo hostel_e(($sl['father_name'] ?: '-') . ' · ' . ($sl['mobile'] ?: $sl['father_phone'] ?: '-')); ?></td></tr>
                    <tr><th>Hostel Building</th><td><strong><?php echo hostel_e($sl['building_name']); ?></strong></td><th>Room &amp; Bed</th><td><strong>Room <?php echo hostel_e($sl['room_no']); ?> (<?php echo hostel_e($sl['floor_label']); ?>) &bull; Bed <?php echo hostel_e($sl['bed_label']); ?></strong></td></tr>
                    <tr><th>Room Type</th><td><?php echo hostel_e($sl['room_type']); ?></td><th>Meal Plan</th><td><?php echo hostel_e($sl['meal_plan']); ?></td></tr>
                    <tr><th>Monthly Seat Fee</th><td><?php echo hostel_money($sl['monthly_seat_fee']); ?></td><th>Monthly Mess Fee</th><td><?php echo hostel_money($sl['monthly_mess_fee']); ?></td></tr>
                    <tr><th>Security Deposit</th><td><?php echo hostel_money($sl['security_deposit']); ?></td><th>Night Curfew</th><td><?php echo hostel_e(substr((string) $sl['curfew_time'], 0, 5)); ?></td></tr>
                    <tr><th>Warden</th><td colspan="3"><?php echo hostel_e(($sl['warden_name'] ?: '-') . ($sl['warden_phone'] ? ' (' . $sl['warden_phone'] . ')' : '')); ?></td></tr>
                    <?php if (!empty($sl['medical_notes'])): ?><tr><th>Medical / Allergy Notes</th><td colspan="3"><?php echo hostel_e($sl['medical_notes']); ?></td></tr><?php endif; ?>
                </table>
                <?php echo hostel_print_signature_bar(); ?>
            </div>
            <?php
            return;
        }
    }
}

// Printable Hostel Clearance & Caution Deposit Settlement Slip
$printClrId = (int) ($_GET['print_clearance'] ?? 0);
if ($printClrId > 0) {
    $clrRow = hostel_scoped_row($pdo, 'hostel_allocations', $printClrId);
    if ($clrRow) {
        $stC = $pdo->prepare(
            "SELECT a.*, s.name_en, s.student_id AS stu_code, s.roll_no, s.father_name,
                    ac.class_name, b.name AS building_name, r.room_no, bd.bed_label
             FROM hostel_allocations a
             LEFT JOIN students s ON s.id = a.student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             LEFT JOIN hostel_buildings b ON b.id = a.building_id
             LEFT JOIN hostel_rooms r ON r.id = a.room_id
             LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
             WHERE a.id = ?"
        );
        $stC->execute([$printClrId]);
        $cl = $stC->fetch(PDO::FETCH_ASSOC);
        if ($cl) {
            $stDues = $pdo->prepare("SELECT COALESCE(SUM(net_amount - paid_amount), 0) FROM hostel_fee_invoices WHERE student_id = ? AND status != 'Paid'");
            $stDues->execute([(int) $cl['student_id']]);
            $unpaidDues = max(0.0, (float) $stDues->fetchColumn());
            echo tprint_page_css('portrait', 12);
            hostel_render_top_nav('hostel_allocations', $branchDisplay);
            ?>
            <div class="card-custom" style="max-width:760px;margin:0 auto;">
                <?php echo tprint_header_html($pdo, 'Hostel Clearance & Caution Deposit Settlement', 'Allotment #' . (int) $cl['id'] . ' | Status: ' . $cl['status']); ?>
                <div class="d-flex justify-content-end gap-2 mb-3 no-print">
                    <a href="index.php?page=hostel_allocations&amp;status=All" class="btn btn-sm btn-outline-secondary">Back</a>
                    <button type="button" onclick="window.print()" class="btn btn-sm btn-dark"><i class="fa-solid fa-print me-1"></i> Print Clearance</button>
                </div>
                <table class="table table-bordered table-sm mb-3" style="font-size:13px;">
                    <tr><th>Student</th><td><strong><?php echo hostel_e($cl['name_en']); ?></strong></td><th>ID / Class</th><td><?php echo hostel_e($cl['stu_code'] . ($cl['class_name'] ? ' · ' . $cl['class_name'] : '')); ?></td></tr>
                    <tr><th>Hostel Seat</th><td><?php echo hostel_e($cl['building_name'] . ' · Room ' . $cl['room_no'] . ' · ' . $cl['bed_label']); ?></td><th>Stay Period</th><td><?php echo hostel_e($cl['allocated_date'] . ' → ' . ($cl['vacated_date'] ?: 'Present')); ?></td></tr>
                    <tr><th>Caution / Security Deposit Held</th><td class="fw-bold"><?php echo hostel_money($cl['security_deposit']); ?></td><th>Damage / Fine Deduction</th><td class="text-danger fw-bold">-<?php echo hostel_money($cl['damage_deduction'] ?? 0); ?></td></tr>
                    <tr><th>Net Deposit Refunded</th><td class="text-success fw-bold"><?php echo hostel_money($cl['deposit_refunded'] ?? 0); ?></td><th>Pending Hostel Fee Dues</th><td class="fw-bold <?php echo $unpaidDues > 0 ? 'text-danger' : 'text-success'; ?>"><?php echo hostel_money($unpaidDues); ?></td></tr>
                    <tr><th>Refund Date &amp; Note</th><td colspan="3"><?php echo hostel_e(($cl['refund_date'] ?: '-') . ($cl['refund_note'] ? ' — ' . $cl['refund_note'] : '')); ?></td></tr>
                </table>
                <?php echo hostel_print_signature_bar(); ?>
            </div>
            <?php
            return;
        }
    }
}

// Filters & Data
$fBldg   = (int) ($_GET['building_id'] ?? 0);
$fStatus = trim((string) ($_GET['status'] ?? 'Active'));
$fQuery  = trim((string) ($_GET['q'] ?? ''));

$wAl = []; $pAl = [];
branch_apply_filter($wAl, $pAl, 'a.branch_id');
if ($fBldg > 0) { $wAl[] = 'a.building_id = ?'; $pAl[] = $fBldg; }
if (in_array($fStatus, ['Active', 'Transferred', 'Vacated'], true)) { $wAl[] = 'a.status = ?'; $pAl[] = $fStatus; }
if ($fQuery !== '') {
    $lk = '%' . $fQuery . '%';
    $wAl[] = '(s.name_en LIKE ? OR s.student_id LIKE ? OR s.roll_no LIKE ? OR r.room_no LIKE ?)';
    array_push($pAl, $lk, $lk, $lk, $lk);
}
$stList = $pdo->prepare(
    "SELECT a.*, s.name_en AS student_name, s.student_id AS student_code, s.roll_no, s.mobile, s.father_phone,
            ac.class_name, b.name AS building_name, r.room_no, bd.bed_label
     FROM hostel_allocations a
     LEFT JOIN students s ON s.id = a.student_id
     LEFT JOIN academic_classes ac ON ac.id = s.class_id
     LEFT JOIN hostel_buildings b ON b.id = a.building_id
     LEFT JOIN hostel_rooms r ON r.id = a.room_id
     LEFT JOIN hostel_beds bd ON bd.id = a.bed_id"
    . ($wAl ? ' WHERE ' . implode(' AND ', $wAl) : '')
    . " ORDER BY a.status = 'Active' DESC, b.name ASC, r.room_no ASC"
);
$stList->execute($pAl);
$allocations = $stList->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = [];
    foreach ($allocations as $al) {
        $rows[] = [
            $al['student_code'] ?? '', $al['student_name'] ?? '', $al['class_name'] ?? '',
            $al['building_name'] ?? '', $al['room_no'] ?? '', $al['bed_label'] ?? '',
            $al['meal_plan'], $al['monthly_seat_fee'], $al['monthly_mess_fee'],
            $al['allocated_date'], $al['vacated_date'] ?? '', $al['status'],
        ];
    }
    hostel_export_csv('hostel_residents_' . date('Y-m-d') . '.csv', ['Student ID', 'Name', 'Class', 'Building', 'Room', 'Bed', 'Meal Plan', 'Seat Fee', 'Mess Fee', 'Allocated', 'Vacated', 'Status'], $rows);
}

// Available beds + unallocated students for Allocate / Transfer forms
$wAv = ["bd.status = 'Available'", "r.status IN ('Available','Full')"]; $pAv = [];
branch_apply_filter($wAv, $pAv, 'r.branch_id');
$stAvBeds = $pdo->prepare(
    "SELECT bd.id AS bed_id, bd.bed_label, r.id AS room_id, r.room_no, r.monthly_seat_fee, r.monthly_mess_fee,
            b.id AS building_id, b.name AS building_name
     FROM hostel_beds bd
     INNER JOIN hostel_rooms r ON r.id = bd.room_id
     INNER JOIN hostel_buildings b ON b.id = r.building_id
     WHERE " . implode(' AND ', $wAv) . "
     ORDER BY b.name ASC, r.room_no ASC, bd.bed_label ASC"
);
$stAvBeds->execute($pAv);
$availableBeds = $stAvBeds->fetchAll(PDO::FETCH_ASSOC);

$wStu = ["s.status = 'Active'", "s.is_current = 1"]; $pStu = [];
branch_apply_filter($wStu, $pStu, 's.branch_id');
$stStus = $pdo->prepare(
    "SELECT s.id, s.student_id, s.name_en, s.roll_no, COALESCE(s.is_hostel_student, 0) AS is_hostel_student, ac.class_name
     FROM students s
     LEFT JOIN academic_classes ac ON ac.id = s.class_id
     WHERE " . implode(' AND ', $wStu) . "
       AND s.id NOT IN (SELECT student_id FROM hostel_allocations WHERE status = 'Active')
     ORDER BY COALESCE(s.is_hostel_student, 0) DESC, s.name_en ASC LIMIT 500"
);
$stStus->execute($pStu);
$eligibleStudents = $stStus->fetchAll(PDO::FETCH_ASSOC);

$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'branch_id');
$stB = $pdo->prepare("SELECT id, name FROM hostel_buildings" . ($wB ? ' WHERE ' . implode(' AND ', $wB) : '') . " ORDER BY name ASC");
$stB->execute($pB);
$buildings = $stB->fetchAll(PDO::FETCH_ASSOC);

$view = (string) ($_GET['view'] ?? 'list');
$transferRow = ($view === 'transfer') ? hostel_scoped_row($pdo, 'hostel_allocations', (int) ($_GET['id'] ?? 0)) : null;
$preBedId = (int) ($_GET['bed_id'] ?? 0);
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_allocations', $branchDisplay); ?>

<?php if ($view === 'add' && $canAdd): ?>
    <div class="card-custom mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-bed text-success me-2"></i>Allocate Hostel Bed</h5>
            <a href="index.php?page=hostel_allocations" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> Back to Residents</a>
        </div>
        <?php if (!$availableBeds): ?>
            <div class="alert alert-warning small">কোনো খালি বেড পাওয়া যায়নি। আগে <a href="index.php?page=hostel_rooms">Buildings &amp; Rooms</a> থেকে রুম তৈরি করুন।</div>
        <?php else: ?>
        <form method="POST" action="index.php?page=hostel_allocations" class="row g-3">
            <?php echo csrf_field(); ?>
            <div class="col-md-5">
                <label class="form-label small fw-bold">Select Student <span class="text-danger">*</span></label>
                <select name="student_id" class="form-select" required>
                    <option value="">-- Choose Student --</option>
                    <?php foreach ($eligibleStudents as $st): ?>
                        <option value="<?php echo (int) $st['id']; ?>" <?php echo ((int) ($_GET['student_id'] ?? 0) === (int) $st['id']) ? 'selected' : ''; ?>>
                            <?php echo (!empty($st['is_hostel_student']) ? '[Hostel] ' : '') . hostel_e($st['student_id'] . ' — ' . $st['name_en'] . ($st['class_name'] ? ' (' . $st['class_name'] . ', Roll ' . $st['roll_no'] . ')' : '')); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label small fw-bold">Select Available Bed <span class="text-danger">*</span></label>
                <select name="bed_id" id="haBedSel" class="form-select" required>
                    <option value="">-- Building / Room / Bed --</option>
                    <?php foreach ($availableBeds as $ab): ?>
                        <option value="<?php echo (int) $ab['bed_id']; ?>"
                                data-seat="<?php echo hostel_e($ab['monthly_seat_fee']); ?>"
                                data-mess="<?php echo hostel_e($ab['monthly_mess_fee']); ?>"
                                <?php echo $preBedId === (int) $ab['bed_id'] ? 'selected' : ''; ?>>
                            <?php echo hostel_e($ab['building_name'] . ' — Room ' . $ab['room_no'] . ' — ' . $ab['bed_label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Allocation Date</label>
                <input type="date" name="allocated_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Meal Plan</label>
                <select name="meal_plan" id="haMealSel" class="form-select">
                    <?php foreach (hostel_meal_plans() as $mp): ?>
                        <option value="<?php echo hostel_e($mp); ?>"><?php echo hostel_e($mp); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Monthly Seat Fee (৳)</label>
                <input type="number" step="0.01" min="0" name="monthly_seat_fee" id="haSeatFee" class="form-control" value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Monthly Mess Fee (৳)</label>
                <input type="number" step="0.01" min="0" name="monthly_mess_fee" id="haMessFee" class="form-control" value="0">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Security Deposit (৳)</label>
                <input type="number" step="0.01" min="0" name="security_deposit" class="form-control" value="0">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Emergency Guardian Name</label>
                <input type="text" name="emergency_contact_name" class="form-control" maxlength="120" placeholder="অভিভাবকের নাম">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Emergency Phone</label>
                <input type="text" name="emergency_contact_phone" class="form-control" maxlength="30" placeholder="017...">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Medical / Allergy Notes</label>
                <input type="text" name="medical_notes" class="form-control" maxlength="255" placeholder="বিশেষ অসুস্থতা বা খাবারে অ্যালার্জি">
            </div>
            <div class="col-12">
                <button type="submit" name="allocate_bed" class="btn btn-success fw-bold px-4"><i class="fa-solid fa-check me-1"></i> Confirm Bed Allocation</button>
            </div>
        </form>
        <script>
        (function(){
            var bs = document.getElementById('haBedSel');
            var sf = document.getElementById('haSeatFee');
            var mf = document.getElementById('haMessFee');
            var mp = document.getElementById('haMealSel');
            function syncFees() {
                var o = bs && bs.options[bs.selectedIndex];
                if (o && o.value) {
                    if (sf) sf.value = o.getAttribute('data-seat') || '0';
                    if (mf) mf.value = (mp && mp.value === 'No Mess') ? '0' : (o.getAttribute('data-mess') || '0');
                }
            }
            if (bs) bs.addEventListener('change', syncFees);
            if (mp) mp.addEventListener('change', syncFees);
            syncFees();
        })();
        </script>
        <?php endif; ?>
    </div>
<?php elseif ($view === 'transfer' && $transferRow && $canEdit): ?>
    <div class="card-custom mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-right-left text-primary me-2"></i>Transfer / Swap Hostel Bed</h5>
            <a href="index.php?page=hostel_allocations" class="btn btn-sm btn-outline-secondary">Back</a>
        </div>
        <form method="POST" action="index.php?page=hostel_allocations" class="row g-3">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="allocation_id" value="<?php echo (int) $transferRow['id']; ?>">
            <div class="col-md-8">
                <label class="form-label small fw-bold">Select New Available Bed <span class="text-danger">*</span></label>
                <select name="new_bed_id" class="form-select" required>
                    <option value="">-- Choose Destination Bed --</option>
                    <?php foreach ($availableBeds as $ab): ?>
                        <option value="<?php echo (int) $ab['bed_id']; ?>">
                            <?php echo hostel_e($ab['building_name'] . ' — Room ' . $ab['room_no'] . ' — ' . $ab['bed_label'] . ' (Seat: ৳' . $ab['monthly_seat_fee'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button type="submit" name="transfer_bed" class="btn btn-primary fw-bold w-100"><i class="fa-solid fa-right-left me-1"></i> Confirm Transfer</button>
            </div>
        </form>
    </div>
<?php endif; ?>

<div class="card-custom mb-3 no-print">
    <?php if ($ha_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($ha_msg); ?></div><?php endif; ?>
    <?php if ($ha_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($ha_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-bed text-success me-2"></i>Resident Allocations (<?php echo count($allocations); ?>)</h5>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <?php if ($canAdd): ?>
                <a href="index.php?page=hostel_allocations&amp;view=add" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-plus me-1"></i> Allocate Bed</a>
            <?php endif; ?>
            <a href="index.php?page=hostel_allocations&amp;export=csv&amp;building_id=<?php echo $fBldg; ?>&amp;status=<?php echo urlencode($fStatus); ?>" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-file-csv me-1"></i> Export CSV</a>
        </div>
    </div>

    <form method="GET" action="index.php" class="row g-2">
        <input type="hidden" name="page" value="hostel_allocations">
        <div class="col-md-4"><input type="text" name="q" class="form-control form-control-sm" value="<?php echo hostel_e($fQuery); ?>" placeholder="Search student name, ID, roll, room..."></div>
        <div class="col-md-3">
            <select name="building_id" class="form-select form-select-sm">
                <option value="0">All Buildings</option>
                <?php foreach ($buildings as $b): ?><option value="<?php echo (int) $b['id']; ?>" <?php echo $fBldg === (int) $b['id'] ? 'selected' : ''; ?>><?php echo hostel_e($b['name']); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <select name="status" class="form-select form-select-sm">
                <option value="Active" <?php echo $fStatus === 'Active' ? 'selected' : ''; ?>>Active Boarders</option>
                <option value="Transferred" <?php echo $fStatus === 'Transferred' ? 'selected' : ''; ?>>Transferred</option>
                <option value="Vacated" <?php echo $fStatus === 'Vacated' ? 'selected' : ''; ?>>Vacated</option>
                <option value="All" <?php echo $fStatus === 'All' ? 'selected' : ''; ?>>All History</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-success w-100"><i class="fa-solid fa-filter me-1"></i> Filter</button>
            <a href="index.php?page=hostel_allocations" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left"></i></a>
        </div>
    </form>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Hostel Resident Register', 'Total: ' . count($allocations)); ?>
    <div class="d-flex justify-content-end mb-2 no-print"><?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?></div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>Student</th>
                    <th>Building / Room / Bed</th>
                    <th>Meal Plan</th>
                    <th class="text-end">Monthly Fee</th>
                    <th>Allocated</th>
                    <th>Status</th>
                    <th class="text-center no-print" style="width:185px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($allocations): foreach ($allocations as $idx => $al): ?>
                    <tr>
                        <td><?php echo $idx + 1; ?></td>
                        <td>
                            <div class="fw-semibold"><?php echo hostel_e($al['student_name'] ?: ('#' . $al['student_id'])); ?></div>
                            <div class="text-muted small"><?php echo hostel_e(($al['student_code'] ?: '') . ($al['class_name'] ? ' · ' . $al['class_name'] : '') . ($al['roll_no'] ? ' · Roll ' . $al['roll_no'] : '')); ?></div>
                        </td>
                        <td>
                            <div class="fw-semibold"><?php echo hostel_e($al['building_name']); ?></div>
                            <div class="small text-muted">Room <?php echo hostel_e($al['room_no']); ?> &bull; <strong><?php echo hostel_e($al['bed_label']); ?></strong></div>
                        </td>
                        <td><span class="badge bg-light text-dark border"><?php echo hostel_e($al['meal_plan']); ?></span></td>
                        <td class="text-end text-nowrap">
                            <strong><?php echo hostel_money((float) $al['monthly_seat_fee'] + (float) $al['monthly_mess_fee']); ?></strong>
                            <div class="small text-muted">Seat <?php echo hostel_money($al['monthly_seat_fee']); ?> + Mess <?php echo hostel_money($al['monthly_mess_fee']); ?></div>
                        </td>
                        <td class="text-nowrap">
                            <?php echo hostel_e($al['allocated_date']); ?>
                            <?php if (!empty($al['vacated_date'])): ?><div class="small text-muted">Out: <?php echo hostel_e($al['vacated_date']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo hostel_bed_badge((string) $al['status']); ?></td>
                        <td class="text-center no-print text-nowrap">
                            <a href="index.php?page=hostel_allocations&amp;print_slip=<?php echo (int) $al['id']; ?>" class="btn btn-sm btn-outline-dark" title="Print Seat Allotment Slip"><i class="fa-solid fa-print"></i></a>
                            <a href="index.php?page=hostel_allocations&amp;print_clearance=<?php echo (int) $al['id']; ?>" class="btn btn-sm btn-outline-secondary" title="Clearance &amp; Deposit Settlement"><i class="fa-solid fa-file-shield"></i></a>
                            <?php if ($al['status'] === 'Active' && $canEdit): ?>
                                <a href="index.php?page=hostel_allocations&amp;view=transfer&amp;id=<?php echo (int) $al['id']; ?>" class="btn btn-sm btn-outline-primary" title="Transfer Bed"><i class="fa-solid fa-right-left"></i></a>
                                <button type="button" class="btn btn-sm btn-outline-danger hst-vacate-btn" title="Vacate &amp; Settle Deposit"
                                        data-bs-toggle="modal" data-bs-target="#hstVacateModal"
                                        data-id="<?php echo (int) $al['id']; ?>"
                                        data-name="<?php echo hostel_e($al['student_name'] ?: ('#' . $al['student_id'])); ?>"
                                        data-dep="<?php echo number_format((float) $al['security_deposit'], 2, '.', ''); ?>">
                                    <i class="fa-solid fa-right-from-bracket"></i>
                                </button>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">কোনো আবাসিক শিক্ষার্থী পাওয়া যায়নি।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo hostel_print_signature_bar(); ?>
</div>

<?php if ($canEdit): ?>
<div class="modal fade no-print" id="hstVacateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="index.php?page=hostel_allocations" class="modal-content">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="allocation_id" id="vacAllocId" value="">
            <div class="modal-header py-2">
                <h6 class="modal-title fw-bold"><i class="fa-solid fa-right-from-bracket text-danger me-1"></i> Vacate Seat &amp; Settle Caution Deposit</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-2">
                <div class="col-12 small text-muted">Resident: <strong id="vacStuName"></strong> &bull; Security Deposit: <strong id="vacDepDisp">৳0.00</strong></div>
                <div class="col-6">
                    <label class="form-label small fw-bold mb-1">Damage / Fine Deduction (৳)</label>
                    <input type="number" step="0.01" min="0" name="damage_deduction" id="vacDmgInp" class="form-control form-control-sm" value="0.00">
                </div>
                <div class="col-6">
                    <label class="form-label small fw-bold mb-1">Deposit Refunded (৳)</label>
                    <input type="number" step="0.01" min="0" name="deposit_refunded" id="vacRefInp" class="form-control form-control-sm" value="0.00">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-bold mb-1">Clearance / Settlement Note</label>
                    <input type="text" name="refund_note" class="form-control form-control-sm" placeholder="Room key &amp; furniture verified ok">
                </div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="vacate_bed" class="btn btn-sm btn-danger fw-bold">Confirm Vacate &amp; Settle</button>
            </div>
        </form>
    </div>
</div>
<script>
(function(){
    var baseDep = 0;
    var dmg = document.getElementById('vacDmgInp');
    var ref = document.getElementById('vacRefInp');
    document.querySelectorAll('.hst-vacate-btn').forEach(function(btn){
        btn.addEventListener('click', function(){
            document.getElementById('vacAllocId').value = btn.getAttribute('data-id') || '';
            document.getElementById('vacStuName').textContent = btn.getAttribute('data-name') || '';
            baseDep = parseFloat(btn.getAttribute('data-dep') || '0') || 0;
            document.getElementById('vacDepDisp').textContent = '৳' + baseDep.toFixed(2);
            if (dmg) dmg.value = '0.00';
            if (ref) ref.value = baseDep.toFixed(2);
        });
    });
    if (dmg && ref) {
        dmg.addEventListener('input', function(){
            var d = parseFloat(dmg.value || '0') || 0;
            ref.value = Math.max(0, baseDep - d).toFixed(2);
        });
    }
})();
</script>
<?php endif; ?>
