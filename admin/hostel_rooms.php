<?php
// admin/hostel_rooms.php - Hostel Management > Buildings, Rooms & Visual Bed Matrix
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hr_msg = $_SESSION['hr_msg'] ?? '';
$hr_err = $_SESSION['hr_err'] ?? '';
unset($_SESSION['hr_msg'], $_SESSION['hr_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_rooms', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_rooms', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_rooms', 'delete');

$tab = (string) ($_GET['tab'] ?? 'rooms');
if (!in_array($tab, ['rooms', 'buildings'], true)) {
    $tab = 'rooms';
}
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hr_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=hostel_rooms&tab=' . urlencode($tab));
        exit();
    }

    if (isset($_POST['save_building'])) {
        $id       = (int) ($_POST['id'] ?? 0);
        $name     = trim((string) ($_POST['name'] ?? ''));
        $code     = strtoupper(trim((string) ($_POST['code'] ?? '')));
        $hType    = (string) ($_POST['hostel_type'] ?? 'Boys');
        $floors   = max(1, (int) ($_POST['total_floors'] ?? 1));
        $warden   = trim((string) ($_POST['warden_name'] ?? ''));
        $wPhone   = trim((string) ($_POST['warden_phone'] ?? ''));
        $curfew   = trim((string) ($_POST['curfew_time'] ?? '21:00'));
        $address  = trim((string) ($_POST['address'] ?? ''));
        $facs     = trim((string) ($_POST['facilities'] ?? ''));
        $status   = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if (!in_array($hType, hostel_types(), true)) { $hType = 'Boys'; }
        if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $curfew)) { $curfew = '21:00:00'; }
        elseif (strlen($curfew) === 5) { $curfew .= ':00'; }

        if (($id > 0 && !$canEdit) || ($id === 0 && !$canAdd)) {
            $_SESSION['hr_err'] = 'আপনার হোস্টেল ভবন সংরক্ষণের অনুমতি নেই।';
        } elseif ($name === '') {
            $_SESSION['hr_err'] = 'Building Name অবশ্যই দিতে হবে।';
        } else {
            $bid = branch_id_for_insert();
            if ($id > 0) {
                $existing = hostel_scoped_row($pdo, 'hostel_buildings', $id);
                if (!$existing) {
                    $_SESSION['hr_err'] = 'ভবনটি পাওয়া যায়নি।';
                } else {
                    $pdo->prepare(
                        "UPDATE hostel_buildings
                         SET name=?, code=?, hostel_type=?, total_floors=?, warden_name=?, warden_phone=?, curfew_time=?, address=?, facilities=?, status=?
                         WHERE id=?"
                    )->execute([
                        mb_substr($name, 0, 120), ($code ?: null), $hType, $floors,
                        ($warden ?: null), ($wPhone ?: null), $curfew, ($address ?: null), ($facs ?: null), $status, $id
                    ]);
                    $_SESSION['hr_msg'] = 'হোস্টেল ভবনের তথ্য আপডেট হয়েছে।';
                }
            } else {
                $pdo->prepare(
                    "INSERT INTO hostel_buildings (branch_id, name, code, hostel_type, total_floors, warden_name, warden_phone, curfew_time, address, facilities, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, mb_substr($name, 0, 120), ($code ?: null), $hType, $floors,
                    ($warden ?: null), ($wPhone ?: null), $curfew, ($address ?: null), ($facs ?: null), $status
                ]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Hostel', 'Create', "নতুন হোস্টেল ভবন তৈরি হয়েছে: {$name}");
                }
                $_SESSION['hr_msg'] = "নতুন হোস্টেল ভবন ({$name}) তৈরি হয়েছে।";
            }
        }
        header('Location: index.php?page=hostel_rooms&tab=buildings');
        exit();
    } elseif (isset($_POST['delete_building'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $b = hostel_scoped_row($pdo, 'hostel_buildings', $id);
        if (!$b || !$canDelete) {
            $_SESSION['hr_err'] = 'মুছে ফেলার অনুমতি নেই বা ভবন পাওয়া যায়নি।';
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM hostel_rooms WHERE building_id = ?");
            $chk->execute([$id]);
            if ((int) $chk->fetchColumn() > 0) {
                $_SESSION['hr_err'] = 'এই ভবনে রুম রয়েছে, তাই ডিলিট করা যাবে না।';
            } else {
                $pdo->prepare("DELETE FROM hostel_buildings WHERE id = ?")->execute([$id]);
                $_SESSION['hr_msg'] = 'ভবনটি মুছে ফেলা হয়েছে।';
            }
        }
        header('Location: index.php?page=hostel_rooms&tab=buildings');
        exit();
    } elseif (isset($_POST['save_room'])) {
        $id        = (int) ($_POST['id'] ?? 0);
        $bldgId    = (int) ($_POST['building_id'] ?? 0);
        $roomNo    = trim((string) ($_POST['room_no'] ?? ''));
        $floorLbl  = trim((string) ($_POST['floor_label'] ?? 'Ground Floor')) ?: 'Ground Floor';
        $roomType  = (string) ($_POST['room_type'] ?? 'Dormitory');
        $capacity  = max(1, min(60, (int) ($_POST['bed_capacity'] ?? 4)));
        $seatFee   = max(0.0, round((float) ($_POST['monthly_seat_fee'] ?? 0), 2));
        $messFee   = max(0.0, round((float) ($_POST['monthly_mess_fee'] ?? 0), 2));
        $facs      = trim((string) ($_POST['facilities'] ?? ''));
        $notes     = trim((string) ($_POST['notes'] ?? ''));
        $status    = (string) ($_POST['status'] ?? 'Available');
        if (!in_array($roomType, hostel_room_types(), true)) { $roomType = 'Dormitory'; }
        if (!in_array($status, ['Available', 'Full', 'Maintenance', 'Inactive'], true)) { $status = 'Available'; }

        $bldg = hostel_scoped_row($pdo, 'hostel_buildings', $bldgId);
        if (($id > 0 && !$canEdit) || ($id === 0 && !$canAdd)) {
            $_SESSION['hr_err'] = 'আপনার রুম সংরক্ষণের অনুমতি নেই।';
        } elseif (!$bldg || $roomNo === '') {
            $_SESSION['hr_err'] = 'সঠিক ভবন এবং Room No দিতে হবে।';
        } else {
            try {
                if ($id > 0) {
                    $existing = hostel_scoped_row($pdo, 'hostel_rooms', $id);
                    if (!$existing) {
                        $_SESSION['hr_err'] = 'রুমটি পাওয়া যায়নি।';
                    } else {
                        $pdo->prepare(
                            "UPDATE hostel_rooms
                             SET building_id=?, room_no=?, floor_label=?, room_type=?, bed_capacity=?, monthly_seat_fee=?, monthly_mess_fee=?, facilities=?, status=?, notes=?
                             WHERE id=?"
                        )->execute([
                            $bldgId, mb_substr($roomNo, 0, 40), mb_substr($floorLbl, 0, 40), $roomType, $capacity,
                            $seatFee, $messFee, ($facs ?: null), $status, ($notes ?: null), $id
                        ]);
                        hostel_sync_room_beds($pdo, $id, $capacity, $existing['branch_id'] ? (int) $existing['branch_id'] : null);
                        $_SESSION['hr_msg'] = "Room {$roomNo} ও বেড ম্যাট্রিক্স আপডেট হয়েছে।";
                    }
                } else {
                    $bid = $bldg['branch_id'] ?? branch_id_for_insert();
                    $pdo->prepare(
                        "INSERT INTO hostel_rooms (branch_id, building_id, room_no, floor_label, room_type, bed_capacity, monthly_seat_fee, monthly_mess_fee, facilities, status, notes)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([
                        $bid, $bldgId, mb_substr($roomNo, 0, 40), mb_substr($floorLbl, 0, 40), $roomType, $capacity,
                        $seatFee, $messFee, ($facs ?: null), $status, ($notes ?: null)
                    ]);
                    $newRoomId = (int) $pdo->lastInsertId();
                    hostel_sync_room_beds($pdo, $newRoomId, $capacity, $bid ? (int) $bid : null);
                    $_SESSION['hr_msg'] = "Room {$roomNo} ({$capacity}টি বেড সহ) তৈরি হয়েছে।";
                }
            } catch (Throwable $e) {
                $_SESSION['hr_err'] = 'রুম সংরক্ষণ করতে সমস্যা হয়েছে (একই ভবনে একই রুম নম্বর থাকতে পারে)।';
            }
        }
        header('Location: index.php?page=hostel_rooms&tab=rooms&building_id=' . $bldgId);
        exit();
    } elseif (isset($_POST['toggle_bed_maint'])) {
        $bedId = (int) ($_POST['bed_id'] ?? 0);
        $bed = hostel_scoped_row($pdo, 'hostel_beds', $bedId);
        if (!$bed || !$canEdit) {
            $_SESSION['hr_err'] = 'বেড পাওয়া যায়নি বা অনুমতি নেই।';
        } elseif ($bed['status'] === 'Occupied') {
            $_SESSION['hr_err'] = 'দখলকৃত (Occupied) বেড Maintenance-এ দেওয়া যাবে না; আগে শিক্ষার্থী Vacate করুন।';
        } else {
            $next = $bed['status'] === 'Maintenance' ? 'Available' : 'Maintenance';
            $pdo->prepare("UPDATE hostel_beds SET status = ? WHERE id = ?")->execute([$next, $bedId]);
            hostel_refresh_room_status($pdo, (int) $bed['room_id']);
            $_SESSION['hr_msg'] = "বেড {$bed['bed_label']} এখন {$next}।";
        }
        header('Location: index.php?page=hostel_rooms&tab=rooms');
        exit();
    } elseif (isset($_POST['delete_room'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $rm = hostel_scoped_row($pdo, 'hostel_rooms', $id);
        if (!$rm || !$canDelete) {
            $_SESSION['hr_err'] = 'রুম পাওয়া যায়নি বা অনুমতি নেই।';
        } else {
            $chk = $pdo->prepare("SELECT COUNT(*) FROM hostel_beds WHERE room_id = ? AND status = 'Occupied'");
            $chk->execute([$id]);
            if ((int) $chk->fetchColumn() > 0) {
                $_SESSION['hr_err'] = 'এই রুমে আবাসিক শিক্ষার্থী রয়েছে, তাই ডিলিট করা যাবে না।';
            } else {
                $pdo->prepare("DELETE FROM hostel_beds WHERE room_id = ?")->execute([$id]);
                $pdo->prepare("DELETE FROM hostel_rooms WHERE id = ?")->execute([$id]);
                $_SESSION['hr_msg'] = "Room {$rm['room_no']} মুছে ফেলা হয়েছে।";
            }
        }
        header('Location: index.php?page=hostel_rooms&tab=rooms');
        exit();
    }
}

// Fetch Buildings
$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'b.branch_id');
$stB = $pdo->prepare(
    "SELECT b.*, COUNT(DISTINCT r.id) AS room_count, COUNT(bd.id) AS bed_count,
            SUM(CASE WHEN bd.status = 'Occupied' THEN 1 ELSE 0 END) AS occ_count
     FROM hostel_buildings b
     LEFT JOIN hostel_rooms r ON r.building_id = b.id
     LEFT JOIN hostel_beds bd ON bd.room_id = r.id"
    . ($wB ? ' WHERE ' . implode(' AND ', $wB) : '')
    . " GROUP BY b.id ORDER BY b.name ASC"
);
$stB->execute($pB);
$buildings = $stB->fetchAll(PDO::FETCH_ASSOC);

$empList = [];
try {
    $empList = $pdo->query("SELECT name, mobile FROM employees WHERE status = 'Active' AND is_current = 1 ORDER BY name ASC LIMIT 120")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$fBuildingId = (int) ($_GET['building_id'] ?? 0);
$editBldg = ($tab === 'buildings' && isset($_GET['edit_id'])) ? hostel_scoped_row($pdo, 'hostel_buildings', (int) $_GET['edit_id']) : null;
$editRoom = ($tab === 'rooms' && isset($_GET['edit_id'])) ? hostel_scoped_row($pdo, 'hostel_rooms', (int) $_GET['edit_id']) : null;
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_rooms', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hr_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hr_msg); ?></div><?php endif; ?>
    <?php if ($hr_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hr_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-building text-success me-2"></i>Buildings, Rooms &amp; Visual Bed Matrix</h5>
            <p class="text-muted mb-0" style="font-size:13px;">প্রথমে হোস্টেল ভবন তৈরি করুন, তারপর রুম ও বেড সংখ্যা দিলে সিস্টেম স্বয়ংক্রিয়ভাবে লাইভ বেড ম্যাট্রিক্স তৈরি করবে।</p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=hostel_rooms&amp;tab=rooms" class="hst-chip <?php echo $tab === 'rooms' ? 'active' : ''; ?>"><i class="fa-solid fa-door-open"></i> Rooms &amp; Bed Matrix</a>
            <a href="index.php?page=hostel_rooms&amp;tab=buildings" class="hst-chip <?php echo $tab === 'buildings' ? 'active' : ''; ?>"><i class="fa-solid fa-building"></i> Hostel Buildings (<?php echo count($buildings); ?>)</a>
        </div>
    </div>
</div>

<?php if ($tab === 'buildings'): ?>
    <?php $bd = $editBldg ?: ['id' => 0, 'name' => '', 'code' => '', 'hostel_type' => 'Boys', 'total_floors' => 2, 'warden_name' => '', 'warden_phone' => '', 'curfew_time' => '21:00', 'address' => '', 'facilities' => '', 'status' => 'Active']; ?>
    <?php if ($canAdd || ($editBldg && $canEdit)): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> <?php echo $bd['id'] > 0 ? 'Edit Hostel Building' : 'Add Hostel Building'; ?></h6>
        <form method="POST" action="index.php?page=hostel_rooms&amp;tab=buildings" class="row g-2">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $bd['id']; ?>">
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Building Name <span class="text-danger">*</span></label>
                <input type="text" name="name" class="form-control form-control-sm" required value="<?php echo hostel_e($bd['name']); ?>" placeholder="যেমন: Hazrat Ayesha (RA) Hall / Boys Hostel-1">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Short Code</label>
                <input type="text" name="code" class="form-control form-control-sm text-uppercase" value="<?php echo hostel_e($bd['code']); ?>" placeholder="BH-01">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Hostel Type</label>
                <select name="hostel_type" class="form-select form-select-sm">
                    <?php foreach (hostel_types() as $ht): ?>
                        <option value="<?php echo hostel_e($ht); ?>" <?php echo $bd['hostel_type'] === $ht ? 'selected' : ''; ?>><?php echo hostel_e($ht); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Floors</label>
                <input type="number" min="1" max="30" name="total_floors" class="form-control form-control-sm" value="<?php echo (int) $bd['total_floors']; ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Night Curfew</label>
                <input type="time" name="curfew_time" class="form-control form-control-sm" value="<?php echo hostel_e(substr((string) $bd['curfew_time'], 0, 5)); ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Warden Name</label>
                <input type="text" name="warden_name" list="hstEmpList" class="form-control form-control-sm" value="<?php echo hostel_e($bd['warden_name']); ?>" placeholder="হোস্টেল সুপার / ওয়ার্ডেন">
                <datalist id="hstEmpList">
                    <?php foreach ($empList as $em): ?><option value="<?php echo hostel_e($em['name']); ?>"><?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Warden Phone</label>
                <input type="text" name="warden_phone" class="form-control form-control-sm" value="<?php echo hostel_e($bd['warden_phone']); ?>" placeholder="017...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Facilities</label>
                <input type="text" name="facilities" class="form-control form-control-sm" value="<?php echo hostel_e($bd['facilities']); ?>" placeholder="WiFi, IPS, Filtered Water, CCTV">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="Active" <?php echo $bd['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Inactive" <?php echo $bd['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end gap-1">
                <button type="submit" name="save_building" class="btn btn-sm btn-success fw-bold w-100"><i class="fa-solid fa-floppy-disk me-1"></i> Save</button>
                <?php if ($bd['id'] > 0): ?><a href="index.php?page=hostel_rooms&amp;tab=buildings" class="btn btn-sm btn-outline-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card-custom">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13px;">
                <thead class="table-light">
                    <tr><th>Code</th><th>Building Name</th><th>Type</th><th>Warden &amp; Curfew</th><th class="text-center">Rooms</th><th class="text-center">Occupancy</th><th>Status</th><th class="text-center" style="width:150px;">Action</th></tr>
                </thead>
                <tbody>
                    <?php if ($buildings): foreach ($buildings as $b): ?>
                        <tr>
                            <td class="fw-semibold"><?php echo hostel_e($b['code'] ?: '-'); ?></td>
                            <td>
                                <div class="fw-bold"><?php echo hostel_e($b['name']); ?></div>
                                <?php if (!empty($b['facilities'])): ?><div class="small text-muted"><?php echo hostel_e($b['facilities']); ?></div><?php endif; ?>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?php echo hostel_e($b['hostel_type']); ?></span></td>
                            <td class="small">
                                <strong><?php echo hostel_e($b['warden_name'] ?: '-'); ?></strong>
                                <?php if ($b['warden_phone']): ?> &bull; <?php echo hostel_e($b['warden_phone']); ?><?php endif; ?>
                                <div class="text-muted">Curfew: <?php echo hostel_e(substr((string) $b['curfew_time'], 0, 5)); ?></div>
                            </td>
                            <td class="text-center fw-semibold"><?php echo (int) $b['room_count']; ?></td>
                            <td class="text-center fw-semibold"><?php echo (int) $b['occ_count']; ?> / <?php echo (int) $b['bed_count']; ?></td>
                            <td><?php echo hostel_bed_badge((string) $b['status']); ?></td>
                            <td class="text-center text-nowrap">
                                <a href="index.php?page=hostel_rooms&amp;building_id=<?php echo (int) $b['id']; ?>" class="btn btn-sm btn-outline-success" title="View Rooms"><i class="fa-solid fa-door-open"></i></a>
                                <?php if ($canEdit): ?>
                                    <a href="index.php?page=hostel_rooms&amp;tab=buildings&amp;edit_id=<?php echo (int) $b['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen-to-square"></i></a>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="POST" action="index.php?page=hostel_rooms&amp;tab=buildings" class="d-inline" onsubmit="return confirm('এই ভবনটি মুছে ফেলতে চান?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $b['id']; ?>">
                                        <button type="submit" name="delete_building" class="btn btn-sm btn-outline-danger" <?php echo (int) $b['room_count'] > 0 ? 'disabled' : ''; ?>><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">কোনো হোস্টেল ভবন তৈরি হয়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <?php
    $rd = $editRoom ?: ['id' => 0, 'building_id' => $fBuildingId ?: ($buildings[0]['id'] ?? 0), 'room_no' => '', 'floor_label' => '1st Floor', 'room_type' => 'Dormitory', 'bed_capacity' => 4, 'monthly_seat_fee' => '2500', 'monthly_mess_fee' => '3500', 'facilities' => '', 'status' => 'Available', 'notes' => ''];

    $wR = []; $pR = [];
    branch_apply_filter($wR, $pR, 'r.branch_id');
    if ($fBuildingId > 0) { $wR[] = 'r.building_id = ?'; $pR[] = $fBuildingId; }
    $stRooms = $pdo->prepare(
        "SELECT r.*, b.name AS building_name, b.hostel_type
         FROM hostel_rooms r
         INNER JOIN hostel_buildings b ON b.id = r.building_id"
        . ($wR ? ' WHERE ' . implode(' AND ', $wR) : '')
        . " ORDER BY b.name ASC, r.room_no ASC"
    );
    $stRooms->execute($pR);
    $rooms = $stRooms->fetchAll(PDO::FETCH_ASSOC);

    $bedsByRoom = [];
    if ($rooms) {
        $rIds = array_map(fn($x) => (int) $x['id'], $rooms);
        $inPh = implode(',', array_fill(0, count($rIds), '?'));
        $stBeds = $pdo->prepare(
            "SELECT bd.*, s.name_en AS student_name, s.student_id AS student_code, s.roll_no, ac.class_name
             FROM hostel_beds bd
             LEFT JOIN students s ON s.id = bd.current_student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             WHERE bd.room_id IN ($inPh)
             ORDER BY bd.id ASC"
        );
        $stBeds->execute($rIds);
        foreach ($stBeds->fetchAll(PDO::FETCH_ASSOC) as $bdRow) {
            $bedsByRoom[(int) $bdRow['room_id']][] = $bdRow;
        }
    }
    ?>

    <?php if (($canAdd || ($editRoom && $canEdit)) && $buildings): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> <?php echo $rd['id'] > 0 ? 'Edit Room — ' . hostel_e($rd['room_no']) : 'Add Hostel Room & Auto-Generate Beds'; ?></h6>
        <form method="POST" action="index.php?page=hostel_rooms&amp;tab=rooms" class="row g-2">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $rd['id']; ?>">
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Building <span class="text-danger">*</span></label>
                <select name="building_id" class="form-select form-select-sm" required>
                    <?php foreach ($buildings as $b): ?>
                        <option value="<?php echo (int) $b['id']; ?>" <?php echo (int) $rd['building_id'] === (int) $b['id'] ? 'selected' : ''; ?>>
                            <?php echo hostel_e($b['name'] . ' (' . $b['hostel_type'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Room No <span class="text-danger">*</span></label>
                <input type="text" name="room_no" class="form-control form-control-sm" required value="<?php echo hostel_e($rd['room_no']); ?>" placeholder="e.g. 101">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Floor</label>
                <input type="text" name="floor_label" class="form-control form-control-sm" value="<?php echo hostel_e($rd['floor_label']); ?>" placeholder="1st Floor">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Room Type</label>
                <select name="room_type" class="form-select form-select-sm">
                    <?php foreach (hostel_room_types() as $rt): ?>
                        <option value="<?php echo hostel_e($rt); ?>" <?php echo $rd['room_type'] === $rt ? 'selected' : ''; ?>><?php echo hostel_e($rt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label small fw-bold mb-1">Beds</label>
                <input type="number" min="1" max="60" name="bed_capacity" class="form-control form-control-sm" value="<?php echo (int) $rd['bed_capacity']; ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Seat Fee (৳/mo)</label>
                <input type="number" step="0.01" min="0" name="monthly_seat_fee" class="form-control form-control-sm" value="<?php echo hostel_e($rd['monthly_seat_fee']); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Mess Fee (৳/mo)</label>
                <input type="number" step="0.01" min="0" name="monthly_mess_fee" class="form-control form-control-sm" value="<?php echo hostel_e($rd['monthly_mess_fee']); ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Facilities / Notes</label>
                <input type="text" name="facilities" class="form-control form-control-sm" value="<?php echo hostel_e($rd['facilities']); ?>" placeholder="Attached Bath, Fan, Study Table...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <?php foreach (['Available', 'Full', 'Maintenance', 'Inactive'] as $st): ?>
                        <option value="<?php echo hostel_e($st); ?>" <?php echo $rd['status'] === $st ? 'selected' : ''; ?>><?php echo hostel_e($st); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end gap-2">
                <button type="submit" name="save_room" class="btn btn-sm btn-success fw-bold px-4"><i class="fa-solid fa-floppy-disk me-1"></i> Save Room &amp; Sync Beds</button>
                <?php if ($rd['id'] > 0): ?><a href="index.php?page=hostel_rooms&amp;tab=rooms" class="btn btn-sm btn-outline-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
    <?php elseif (!$buildings): ?>
        <div class="alert alert-warning small">রুম যোগ করার আগে কমপক্ষে একটি <a href="index.php?page=hostel_rooms&amp;tab=buildings" class="fw-bold">Hostel Building</a> তৈরি করুন।</div>
    <?php endif; ?>

    <!-- Filter by Building -->
    <?php if ($buildings): ?>
    <div class="d-flex flex-wrap gap-2 mb-3 no-print">
        <a href="index.php?page=hostel_rooms" class="hst-chip <?php echo $fBuildingId === 0 ? 'active' : ''; ?>">All Buildings</a>
        <?php foreach ($buildings as $b): ?>
            <a href="index.php?page=hostel_rooms&amp;building_id=<?php echo (int) $b['id']; ?>" class="hst-chip <?php echo $fBuildingId === (int) $b['id'] ? 'active' : ''; ?>">
                <?php echo hostel_e($b['name']); ?> (<?php echo (int) $b['occ_count']; ?>/<?php echo (int) $b['bed_count']; ?>)
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- Visual Bed Matrix by Room -->
    <?php if ($rooms): foreach ($rooms as $rm):
        $rBeds = $bedsByRoom[(int) $rm['id']] ?? [];
    ?>
        <div class="hst-sec-card">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-2 mb-3 border-bottom">
                <div>
                    <span class="fw-bold fs-6 text-dark">
                        <i class="fa-solid fa-door-open text-success me-1"></i>
                        <?php echo hostel_e($rm['building_name']); ?> &mdash; Room <?php echo hostel_e($rm['room_no']); ?>
                    </span>
                    <span class="badge bg-light text-dark border ms-2"><?php echo hostel_e($rm['floor_label']); ?></span>
                    <span class="badge bg-light text-dark border"><?php echo hostel_e($rm['room_type']); ?></span>
                    <?php echo hostel_bed_badge((string) $rm['status']); ?>
                    <span class="small text-muted ms-2">Seat: <?php echo hostel_money($rm['monthly_seat_fee']); ?> &bull; Mess: <?php echo hostel_money($rm['monthly_mess_fee']); ?></span>
                </div>
                <div class="d-flex align-items-start gap-1 no-print">
                    <?php if ($canEdit): ?>
                        <a href="index.php?page=hostel_rooms&amp;tab=rooms&amp;edit_id=<?php echo (int) $rm['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen-to-square"></i> Edit</a>
                    <?php endif; ?>
                    <?php if ($canDelete): ?>
                        <form method="POST" action="index.php?page=hostel_rooms&amp;tab=rooms" class="d-inline" onsubmit="return confirm('এই রুমটি মুছে ফেলতে চান?');">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="id" value="<?php echo (int) $rm['id']; ?>">
                            <button type="submit" name="delete_room" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>

            <div class="hst-bed-grid">
                <?php foreach ($rBeds as $bd):
                    $stCls = 'is-' . strtolower((string) $bd['status']);
                ?>
                    <div class="hst-bed-tile <?php echo hostel_e($stCls); ?>">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-bold"><i class="fa-solid fa-bed me-1"></i><?php echo hostel_e($bd['bed_label']); ?></span>
                            <span class="badge bg-white text-dark border" style="font-size:10px;"><?php echo hostel_e($bd['status']); ?></span>
                        </div>
                        <?php if ($bd['status'] === 'Occupied' && !empty($bd['student_name'])): ?>
                            <div class="fw-semibold text-truncate" title="<?php echo hostel_e($bd['student_name']); ?>"><?php echo hostel_e($bd['student_name']); ?></div>
                            <div class="text-muted" style="font-size:11px;"><?php echo hostel_e(($bd['student_code'] ?: '') . ($bd['class_name'] ? ' · ' . $bd['class_name'] : '')); ?></div>
                        <?php elseif ($bd['status'] === 'Available'): ?>
                            <a href="index.php?page=hostel_allocations&amp;view=add&amp;building_id=<?php echo (int) $rm['building_id']; ?>&amp;room_id=<?php echo (int) $rm['id']; ?>&amp;bed_id=<?php echo (int) $bd['id']; ?>" class="btn btn-sm btn-success w-100 mt-1 py-0" style="font-size:11px;">
                                + Allocate
                            </a>
                        <?php else: ?>
                            <div class="small text-muted">Under Maintenance</div>
                        <?php endif; ?>

                        <?php if ($canEdit && $bd['status'] !== 'Occupied'): ?>
                            <form method="POST" action="index.php?page=hostel_rooms&amp;tab=rooms" class="mt-1">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="bed_id" value="<?php echo (int) $bd['id']; ?>">
                                <button type="submit" name="toggle_bed_maint" class="btn btn-link p-0 text-decoration-none" style="font-size:10px;">
                                    <?php echo $bd['status'] === 'Maintenance' ? 'Mark Available' : 'Set Maintenance'; ?>
                                </button>
                            </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; else: ?>
        <div class="card-custom text-center text-muted py-4">কোনো রুম পাওয়া যায়নি। উপরের ফর্ম থেকে রুম যোগ করুন।</div>
    <?php endif; ?>
<?php endif; ?>
