<?php
// student/my_hostel.php - Student/Guardian Portal > My Hostel Seat, Mess Menu, Fees & Gate Pass Request
require_once __DIR__ . '/../config/hostel_helpers.php';
hostel_ensure_tables($pdo);

$stuPk = (int) ($student['id'] ?? 0);
$mh_msg = $_SESSION['mh_msg'] ?? '';
$mh_err = $_SESSION['mh_err'] ?? '';
unset($_SESSION['mh_msg'], $_SESSION['mh_err']);

// Active seat allocation
$stAlloc = $pdo->prepare(
    "SELECT a.*, b.name AS building_name, b.hostel_type, b.warden_name, b.warden_phone, b.curfew_time,
            r.room_no, r.floor_label, r.room_type, bd.bed_label
     FROM hostel_allocations a
     LEFT JOIN hostel_buildings b ON b.id = a.building_id
     LEFT JOIN hostel_rooms r ON r.id = a.room_id
     LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
     WHERE a.student_id = ? AND a.status = 'Active' LIMIT 1"
);
$stAlloc->execute([$stuPk]);
$alloc = $stAlloc->fetch(PDO::FETCH_ASSOC) ?: null;

// Gate pass request submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_gatepass']) && $alloc) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['mh_err'] = 'Session expired. Please reload and try again.';
    } else {
        $passType = (string) ($_POST['pass_type'] ?? 'Home Visit');
        $outDt    = str_replace('T', ' ', trim((string) ($_POST['out_datetime'] ?? date('Y-m-d H:i'))));
        $retDt    = str_replace('T', ' ', trim((string) ($_POST['expected_return'] ?? date('Y-m-d 18:00'))));
        $escName  = trim((string) ($_POST['escort_name'] ?? ''));
        $escPhone = trim((string) ($_POST['escort_phone'] ?? ''));
        $reason   = trim((string) ($_POST['reason'] ?? ''));

        if (!in_array($passType, hostel_pass_types(), true)) { $passType = 'Home Visit'; }
        if ($reason === '') {
            $_SESSION['mh_err'] = 'Please enter a reason for the gate pass request.';
        } else {
            $passNo = hostel_generate_pass_no($pdo);
            $pdo->prepare(
                "INSERT INTO hostel_gate_passes
                 (branch_id, pass_no, student_id, allocation_id, pass_type, out_datetime, expected_return, escort_name, escort_phone, reason, status, requested_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?)"
            )->execute([
                $alloc['branch_id'], $passNo, $stuPk, (int) $alloc['id'], $passType, $outDt, $retDt,
                ($escName ?: null), ($escPhone ?: null), mb_substr($reason, 0, 255),
                (string) ($student['name_en'] ?? 'Student')
            ]);
            $_SESSION['mh_msg'] = "Gate pass request ({$passNo}) submitted for Warden approval.";
        }
    }
    header('Location: index.php?page=my_hostel');
    exit();
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_complaint']) && $alloc) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['mh_err'] = 'Session expired. Please reload and try again.';
    } else {
        $cat      = trim((string) ($_POST['category'] ?? 'Electrical'));
        $priority = trim((string) ($_POST['priority'] ?? 'Normal'));
        $subject  = trim((string) ($_POST['subject'] ?? ''));
        $desc     = trim((string) ($_POST['description'] ?? ''));
        if (!in_array($priority, hostel_complaint_priorities(), true)) { $priority = 'Normal'; }
        if ($subject === '') {
            $_SESSION['mh_err'] = 'Please enter a subject for your maintenance request.';
        } else {
            $ticketNo = hostel_generate_ticket_no($pdo);
            $pdo->prepare(
                "INSERT INTO hostel_complaints
                 (branch_id, ticket_no, student_id, allocation_id, building_id, room_id, category, priority, subject, description, status, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?)"
            )->execute([
                $alloc['branch_id'], $ticketNo, $stuPk, (int) $alloc['id'],
                (int) $alloc['building_id'], (int) $alloc['room_id'],
                mb_substr($cat, 0, 60), $priority, mb_substr($subject, 0, 160),
                ($desc !== '' ? $desc : null), (string) ($student['name_en'] ?? 'Student'),
            ]);
            $_SESSION['mh_msg'] = "Maintenance request ({$ticketNo}) submitted to Hostel Warden.";
        }
    }
    header('Location: index.php?page=my_hostel');
    exit();
}

$days = hostel_days_of_week();
$menuRows = $pdo->query("SELECT * FROM hostel_mess_menu ORDER BY day_of_week ASC")->fetchAll(PDO::FETCH_ASSOC);

$stInv = $pdo->prepare("SELECT * FROM hostel_fee_invoices WHERE student_id = ? ORDER BY month_year DESC LIMIT 12");
$stInv->execute([$stuPk]);
$invoices = $stInv->fetchAll(PDO::FETCH_ASSOC);

$stGp = $pdo->prepare("SELECT * FROM hostel_gate_passes WHERE student_id = ? ORDER BY id DESC LIMIT 12");
$stGp->execute([$stuPk]);
$passes = $stGp->fetchAll(PDO::FETCH_ASSOC);

$stCmp = $pdo->prepare("SELECT * FROM hostel_complaints WHERE student_id = ? ORDER BY id DESC LIMIT 10");
$stCmp->execute([$stuPk]);
$myComplaints = $stCmp->fetchAll(PDO::FETCH_ASSOC);
?>
<div class="container-fluid px-0">
    <?php if ($mh_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($mh_msg); ?></div><?php endif; ?>
    <?php if ($mh_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($mh_err); ?></div><?php endif; ?>

    <div class="card border-0 shadow-sm mb-3" style="background:linear-gradient(135deg,#065f46,#0d9488);color:#fff;border-radius:14px;">
        <div class="card-body p-3">
            <h5 class="fw-bold mb-1"><i class="fa-solid fa-bed me-2"></i>My Hostel &amp; Boarding</h5>
            <p class="mb-0 small opacity-75">আবাসিক সিট, ওয়ার্ডেন যোগাযোগ, মেস রুটিন, হোস্টেল ফি এবং গেট পাস আবেদন।</p>
        </div>
    </div>

    <?php if (!$alloc): ?>
        <div class="card border-0 shadow-sm p-4 text-center">
            <i class="fa-solid fa-hotel fa-2x text-muted mb-2"></i>
            <h6 class="fw-bold text-dark">You are not currently assigned to a hostel bed.</h6>
            <p class="text-muted small mb-0">আপনি বর্তমানে কোনো আবাসিক হোস্টেল সিটে নিবন্ধিত নন। হোস্টেল সিটের জন্য স্কুল/হোস্টেল অফিসে যোগাযোগ করুন।</p>
        </div>
    <?php else: ?>
        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold"><i class="fa-solid fa-door-open text-success me-1"></i> My Seat &amp; Warden Info</div>
                    <div class="card-body">
                        <div class="row g-2 small">
                            <div class="col-6"><span class="text-muted d-block">Building</span><strong><?php echo hostel_e($alloc['building_name']); ?></strong></div>
                            <div class="col-6"><span class="text-muted d-block">Room &amp; Bed</span><strong>Room <?php echo hostel_e($alloc['room_no']); ?> &bull; <?php echo hostel_e($alloc['bed_label']); ?></strong></div>
                            <div class="col-6"><span class="text-muted d-block">Floor / Type</span><?php echo hostel_e($alloc['floor_label'] . ' (' . $alloc['room_type'] . ')'); ?></div>
                            <div class="col-6"><span class="text-muted d-block">Meal Plan</span><span class="badge bg-success-subtle text-success border"><?php echo hostel_e($alloc['meal_plan']); ?></span></div>
                            <div class="col-6"><span class="text-muted d-block">Warden</span><?php echo hostel_e($alloc['warden_name'] ?: '-'); ?> <?php echo $alloc['warden_phone'] ? '(' . hostel_e($alloc['warden_phone']) . ')' : ''; ?></div>
                            <div class="col-6"><span class="text-muted d-block">Night Curfew</span><strong class="text-danger"><?php echo hostel_e(substr((string) $alloc['curfew_time'], 0, 5)); ?></strong></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm h-100">
                    <div class="card-header bg-white fw-bold"><i class="fa-solid fa-id-badge text-primary me-1"></i> Request Gate Pass / Home Visit</div>
                    <div class="card-body">
                        <form method="POST" action="index.php?page=my_hostel" class="row g-2">
                            <?php echo csrf_field(); ?>
                            <div class="col-md-4"><label class="form-label small fw-bold mb-1">Type</label><select name="pass_type" class="form-select form-select-sm"><?php foreach (hostel_pass_types() as $pt): ?><option value="<?php echo hostel_e($pt); ?>"><?php echo hostel_e($pt); ?></option><?php endforeach; ?></select></div>
                            <div class="col-md-4"><label class="form-label small fw-bold mb-1">Out Time</label><input type="datetime-local" name="out_datetime" class="form-control form-control-sm" value="<?php echo date('Y-m-d\TH:i'); ?>" required></div>
                            <div class="col-md-4"><label class="form-label small fw-bold mb-1">Return Time</label><input type="datetime-local" name="expected_return" class="form-control form-control-sm" value="<?php echo date('Y-m-d\T18:00', strtotime('+1 day')); ?>" required></div>
                            <div class="col-md-6"><input type="text" name="escort_name" class="form-control form-control-sm" placeholder="Guardian / Escort Name"></div>
                            <div class="col-md-6"><input type="text" name="escort_phone" class="form-control form-control-sm" placeholder="Guardian Phone"></div>
                            <div class="col-md-8"><input type="text" name="reason" class="form-control form-control-sm" placeholder="Reason for leaving hostel..." required></div>
                            <div class="col-md-4"><button type="submit" name="request_gatepass" class="btn btn-sm btn-primary w-100 fw-semibold">Submit Request</button></div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Gate Passes & Fees -->
        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-bold">My Gate Pass History</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" style="font-size:12.5px;">
                            <thead class="table-light"><tr><th>Pass No</th><th>Type</th><th>Out &rarr; Return</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php if ($passes): foreach ($passes as $gp): ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo hostel_e($gp['pass_no']); ?></td>
                                        <td><?php echo hostel_e($gp['pass_type']); ?></td>
                                        <td class="small"><?php echo hostel_e(substr((string) $gp['out_datetime'], 0, 16) . ' → ' . substr((string) $gp['expected_return'], 0, 16)); ?></td>
                                        <td><?php echo hostel_pass_badge((string) $gp['status']); ?></td>
                                    </tr>
                                <?php endforeach; else: ?><tr><td colspan="4" class="text-center text-muted py-3">No gate passes yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white fw-bold">My Hostel Fee Invoices</div>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered mb-0" style="font-size:12.5px;">
                            <thead class="table-light"><tr><th>Month</th><th>Invoice</th><th class="text-end">Total</th><th class="text-end">Paid</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php if ($invoices): foreach ($invoices as $iv): ?>
                                    <tr>
                                        <td class="fw-semibold"><?php echo hostel_e($iv['month_year']); ?></td>
                                        <td><?php echo hostel_e($iv['invoice_no']); ?></td>
                                        <td class="text-end"><?php echo hostel_money($iv['net_amount']); ?></td>
                                        <td class="text-end text-success"><?php echo hostel_money($iv['paid_amount']); ?></td>
                                        <td><?php echo hostel_fee_badge((string) $iv['status']); ?></td>
                                    </tr>
                                <?php endforeach; else: ?><tr><td colspan="5" class="text-center text-muted py-3">No hostel fee invoices yet.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Room Maintenance & Complaints -->
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white fw-bold"><i class="fa-solid fa-screwdriver-wrench text-warning me-1"></i> Room Maintenance &amp; Complaint Request</div>
            <div class="card-body">
                <form method="POST" action="index.php?page=my_hostel" class="row g-2 mb-3">
                    <?php echo csrf_field(); ?>
                    <div class="col-md-3">
                        <select name="category" class="form-select form-select-sm" data-ss="off">
                            <?php foreach (hostel_complaint_categories() as $cc): ?><option value="<?php echo hostel_e($cc); ?>"><?php echo hostel_e($cc); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="priority" class="form-select form-select-sm" data-ss="off">
                            <?php foreach (hostel_complaint_priorities() as $cp): ?><option value="<?php echo hostel_e($cp); ?>" <?php echo $cp === 'Normal' ? 'selected' : ''; ?>><?php echo hostel_e($cp); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5"><input type="text" name="subject" class="form-control form-control-sm" placeholder="Describe room issue (e.g. Fan / Tap / Lock repair)" required></div>
                    <div class="col-md-2"><button type="submit" name="submit_complaint" class="btn btn-sm btn-warning fw-bold w-100">Submit Ticket</button></div>
                    <div class="col-12"><input type="text" name="description" class="form-control form-control-sm" placeholder="Additional details (optional)"></div>
                </form>
                <?php if ($myComplaints): ?>
                <div class="table-responsive">
                    <table class="table table-sm table-bordered mb-0" style="font-size:12.5px;">
                        <thead class="table-light"><tr><th>Ticket</th><th>Category</th><th>Issue</th><th>Status</th><th>Note</th></tr></thead>
                        <tbody>
                            <?php foreach ($myComplaints as $mc): ?>
                                <tr>
                                    <td class="fw-semibold"><?php echo hostel_e($mc['ticket_no']); ?></td>
                                    <td><?php echo hostel_e($mc['category']); ?></td>
                                    <td><?php echo hostel_e($mc['subject']); ?></td>
                                    <td><span class="badge bg-secondary-subtle text-dark border"><?php echo hostel_e($mc['status']); ?></span></td>
                                    <td class="small text-muted"><?php echo hostel_e($mc['resolution_note'] ?: '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Weekly Mess Menu -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white fw-bold"><i class="fa-solid fa-utensils text-success me-1"></i> Weekly Hostel Dining Menu</div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered mb-0" style="font-size:12.5px;">
                    <thead class="table-light"><tr><th>Day</th><th>Breakfast</th><th>Lunch</th><th>Snacks</th><th>Dinner</th></tr></thead>
                    <tbody>
                        <?php foreach ($menuRows as $mr): $dInfo = $days[(int) $mr['day_of_week']] ?? ['en' => 'Day', 'bn' => '']; ?>
                            <tr>
                                <td class="fw-bold"><?php echo hostel_e($dInfo['en']); ?> <span class="text-muted small fw-normal">(<?php echo hostel_e($dInfo['bn']); ?>)</span></td>
                                <td><?php echo hostel_e($mr['breakfast']); ?></td>
                                <td><?php echo hostel_e($mr['lunch']); ?></td>
                                <td><?php echo hostel_e($mr['snacks']); ?></td>
                                <td><?php echo hostel_e($mr['dinner']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>
