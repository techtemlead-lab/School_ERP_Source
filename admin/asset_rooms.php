<?php
// admin/asset_rooms.php - Asset Management > Classrooms, Rooms & Room-Wise Inventory Matrix
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$ar_msg = $_SESSION['ar_msg'] ?? '';
$ar_err = $_SESSION['ar_err'] ?? '';
unset($_SESSION['ar_msg'], $_SESSION['ar_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_rooms', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_rooms', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_rooms', 'delete');
$canAddAsset = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_items');
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ar_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=asset_rooms');
        exit();
    }

    if (isset($_POST['save_room'])) {
        $id       = (int) ($_POST['id'] ?? 0);
        $rName    = trim((string) ($_POST['room_name'] ?? ''));
        $rCode    = strtoupper(trim((string) ($_POST['room_code'] ?? '')));
        $rCat     = (string) ($_POST['room_category'] ?? 'Numbered Classroom');
        $floor    = trim((string) ($_POST['building_floor'] ?? ''));
        $cap      = max(0, (int) ($_POST['seat_capacity'] ?? 40));
        $areaSqft = ($_POST['area_sqft'] ?? '') !== '' ? max(0.0, round((float) $_POST['area_sqft'], 2)) : null;
        $cust     = trim((string) ($_POST['custodian_name'] ?? ''));
        $status   = (string) ($_POST['status'] ?? 'Active');
        $notes    = trim((string) ($_POST['notes'] ?? ''));

        if (!in_array($rCat, asset_room_categories(), true)) { $rCat = 'Numbered Classroom'; }
        if (!in_array($status, ['Active', 'Under Maintenance', 'Inactive'], true)) { $status = 'Active'; }

        if (($id > 0 && !$canEdit) || ($id === 0 && !$canAdd)) {
            $_SESSION['ar_err'] = 'রুম বা শ্রেণিকক্ষ সংরক্ষণের অনুমতি নেই।';
        } elseif ($rName === '') {
            $_SESSION['ar_err'] = 'Room / Class Name অবশ্যই দিতে হবে (যেমন: 101, 1, বা Nursery)।';
        } else {
            $bid = branch_id_for_insert();
            if ($id > 0) {
                $ex = asset_scoped_room($pdo, $id);
                if (!$ex) {
                    $_SESSION['ar_err'] = 'রুম রেকর্ড পাওয়া যায়নি।';
                } else {
                    $pdo->prepare(
                        "UPDATE asset_rooms SET room_name=?, room_code=?, room_category=?, building_floor=?, seat_capacity=?, area_sqft=?, custodian_name=?, status=?, notes=? WHERE id=?"
                    )->execute([
                        mb_substr($rName, 0, 100), ($rCode ?: null), $rCat, ($floor ?: null), $cap, $areaSqft, ($cust ?: null), $status, ($notes ?: null), $id
                    ]);
                    $_SESSION['ar_msg'] = "রুম ({$rName}) আপডেট হয়েছে।";
                }
            } else {
                $pdo->prepare(
                    "INSERT INTO asset_rooms (branch_id, room_name, room_code, room_category, building_floor, seat_capacity, area_sqft, custodian_name, status, notes)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, mb_substr($rName, 0, 100), ($rCode ?: null), $rCat, ($floor ?: null), $cap, $areaSqft, ($cust ?: null), $status, ($notes ?: null)
                ]);
                $_SESSION['ar_msg'] = "নতুন রুম ({$rName}) যুক্ত হয়েছে।";
            }
        }
        header('Location: index.php?page=asset_rooms');
        exit();
    } elseif (isset($_POST['bulk_preset_rooms'])) {
        if (!$canAdd) {
            $_SESSION['ar_err'] = 'বাল্ক রুম তৈরির অনুমতি নেই।';
        } else {
            $preset = (string) ($_POST['preset_kind'] ?? '');
            $bid = branch_id_for_insert();
            $toAdd = [];
            if ($preset === 'class_named') {
                foreach (['Play', 'Nursery', 'KG', 'Class 1', 'Class 2', 'Class 3', 'Class 4', 'Class 5'] as $cn) {
                    $toAdd[] = [$cn, 'Class-Named Classroom', 'Academic Building'];
                }
            } elseif ($preset === 'numbered_101') {
                foreach (['101', '102', '103', '104', '105'] as $rn) {
                    $toAdd[] = [$rn, 'Numbered Classroom', '1st Floor'];
                }
            } elseif ($preset === 'numbered_1') {
                foreach (['1', '2', '3', '4', '5'] as $rn) {
                    $toAdd[] = [$rn, 'Numbered Classroom', 'Ground Floor'];
                }
            }
            $chk = $pdo->prepare("SELECT id FROM asset_rooms WHERE room_name = ? AND (branch_id = ? OR (? IS NULL AND branch_id IS NULL)) LIMIT 1");
            $ins = $pdo->prepare("INSERT INTO asset_rooms (branch_id, room_name, room_category, building_floor, seat_capacity, status) VALUES (?, ?, ?, ?, 40, 'Active')");
            $added = 0;
            foreach ($toAdd as [$nm, $cat, $fl]) {
                $chk->execute([$nm, $bid, $bid]);
                if (!$chk->fetchColumn()) {
                    $ins->execute([$bid, $nm, $cat, $fl]);
                    $added++;
                }
            }
            $_SESSION['ar_msg'] = "{$added}টি নতুন শ্রেণিকক্ষ/রুম তৈরি হয়েছে।";
        }
        header('Location: index.php?page=asset_rooms');
        exit();
    } elseif (isset($_POST['delete_room'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $ex = asset_scoped_room($pdo, $id);
        if ($ex && $canDelete) {
            $pdo->prepare("UPDATE asset_items SET room_id = NULL WHERE room_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM asset_rooms WHERE id = ?")->execute([$id]);
            $_SESSION['ar_msg'] = "রুম ({$ex['room_name']}) মুছে ফেলা হয়েছে।";
        }
        header('Location: index.php?page=asset_rooms');
        exit();
    }
}

$fCat = trim((string) ($_GET['room_category'] ?? ''));
$fQuery = trim((string) ($_GET['q'] ?? ''));

$wR = []; $pR = [];
branch_apply_filter($wR, $pR, 'r.branch_id');
if ($fCat !== '' && in_array($fCat, asset_room_categories(), true)) {
    $wR[] = 'r.room_category = ?'; $pR[] = $fCat;
}
if ($fQuery !== '') {
    $lk = '%' . $fQuery . '%';
    $wR[] = '(r.room_name LIKE ? OR r.room_code LIKE ? OR r.building_floor LIKE ?)';
    array_push($pR, $lk, $lk, $lk);
}

$stRooms = $pdo->prepare(
    "SELECT r.* FROM asset_rooms r" . ($wR ? ' WHERE ' . implode(' AND ', $wR) : '') . " ORDER BY r.room_category ASC, r.room_name ASC"
);
$stRooms->execute($pR);
$rooms = $stRooms->fetchAll(PDO::FETCH_ASSOC);

// Load all active assets grouped by room_id (or matching location name)
$wIt = ["i.status = 'Active'"]; $pIt = [];
branch_apply_filter($wIt, $pIt, 'i.branch_id');
$stIt = $pdo->prepare(
    "SELECT i.*, c.name AS category_name FROM asset_items i LEFT JOIN asset_categories c ON c.id = i.category_id
     WHERE " . implode(' AND ', $wIt) . " ORDER BY c.name ASC, i.name ASC"
);
$stIt->execute($pIt);
$allItems = $stIt->fetchAll(PDO::FETCH_ASSOC);

$itemsByRoomId = [];
$itemsByLocLower = [];
foreach ($allItems as $it) {
    if (!empty($it['room_id'])) {
        $itemsByRoomId[(int) $it['room_id']][] = $it;
    } elseif (!empty($it['location'])) {
        $itemsByLocLower[mb_strtolower(trim((string) $it['location']))][] = $it;
    }
}

$empCustodians = [];
try {
    $empCustodians = $pdo->query("SELECT DISTINCT name FROM employees WHERE status = 'Active' AND is_current = 1 ORDER BY name ASC LIMIT 120")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

$editRow = isset($_GET['edit_id']) ? asset_scoped_room($pdo, (int) $_GET['edit_id']) : null;
$d = $editRow ?: ['id' => 0, 'room_name' => '', 'room_code' => '', 'room_category' => 'Numbered Classroom', 'building_floor' => '1st Floor', 'seat_capacity' => 40, 'area_sqft' => '', 'custodian_name' => '', 'status' => 'Active', 'notes' => ''];

$totalCap = 0; $classNamedCnt = 0; $numberedCnt = 0;
foreach ($rooms as $r) {
    $totalCap += (int) $r['seat_capacity'];
    if ($r['room_category'] === 'Class-Named Classroom') $classNamedCnt++;
    elseif ($r['room_category'] === 'Numbered Classroom') $numberedCnt++;
}
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_rooms', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($ar_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($ar_msg); ?></div><?php endif; ?>
    <?php if ($ar_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($ar_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-door-open text-primary me-2"></i>Classrooms, Rooms &amp; Room-Wise Asset Inventory</h5>
            <p class="text-muted mb-0" style="font-size:13px;">Play/Nursery/KG অথবা 101, 102 কিংবা 1, 2, 3—যেভাবে চান রুম তৈরি করুন এবং প্রতিটি রুমে কতটি ভালো/খারাপ/মেরামতযোগ্য সম্পদ আছে তা দেখুন।</p>
        </div>
        <?php if ($canAdd): ?>
        <div class="d-flex flex-wrap gap-1">
            <form method="POST" action="index.php?page=asset_rooms" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="preset_kind" value="class_named"><button type="submit" name="bulk_preset_rooms" class="btn btn-sm btn-outline-primary">+ Quick: Play–Class 5</button></form>
            <form method="POST" action="index.php?page=asset_rooms" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="preset_kind" value="numbered_101"><button type="submit" name="bulk_preset_rooms" class="btn btn-sm btn-outline-success">+ Quick: 101–105</button></form>
            <form method="POST" action="index.php?page=asset_rooms" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="preset_kind" value="numbered_1"><button type="submit" name="bulk_preset_rooms" class="btn btn-sm btn-outline-dark">+ Quick: 1–5</button></form>
        </div>
        <?php endif; ?>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Total Rooms</div><div class="fs-5 fw-bold text-primary mt-1"><?php echo count($rooms); ?></div></div></div>
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Class-Named / Numbered</div><div class="fs-5 fw-bold text-dark mt-1"><?php echo $classNamedCnt; ?> / <?php echo $numberedCnt; ?></div></div></div>
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Total Seat Capacity</div><div class="fs-5 fw-bold text-success mt-1"><?php echo $totalCap; ?></div></div></div>
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Mapped Asset Records</div><div class="fs-5 fw-bold text-info mt-1"><?php echo count($allItems); ?></div></div></div>
    </div>

    <?php if ($canAdd || ($editRow && $canEdit)): ?>
    <div class="border rounded-3 p-3 bg-light mb-3">
        <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-plus-circle text-primary me-1"></i> <?php echo $d['id'] > 0 ? 'Edit Room — ' . asset_e($d['room_name']) : 'Create Custom Room / Classroom'; ?></h6>
        <form method="POST" action="index.php?page=asset_rooms" class="row g-2">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Room / Class Name <span class="text-danger">*</span></label><input type="text" name="room_name" class="form-control form-control-sm" required value="<?php echo asset_e($d['room_name']); ?>" placeholder="যেমন: Nursery বা 101 বা 1"></div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Room Category</label>
                <select name="room_category" class="form-select form-select-sm"><?php foreach (asset_room_categories() as $rc): ?><option value="<?php echo asset_e($rc); ?>" <?php echo $d['room_category'] === $rc ? 'selected' : ''; ?>><?php echo asset_e($rc); ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Building / Floor</label><input type="text" name="building_floor" class="form-control form-control-sm" value="<?php echo asset_e($d['building_floor']); ?>" placeholder="1st Floor"></div>
            <div class="col-md-1"><label class="form-label small fw-bold mb-1">Seats</label><input type="number" min="0" name="seat_capacity" class="form-control form-control-sm" value="<?php echo (int) $d['seat_capacity']; ?>"></div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Room In-Charge</label>
                <input type="text" name="custodian_name" list="arEmpList" class="form-control form-control-sm" value="<?php echo asset_e($d['custodian_name']); ?>" placeholder="Class Teacher / In-Charge">
                <datalist id="arEmpList"><?php foreach ($empCustodians as $en): ?><option value="<?php echo asset_e($en); ?>"><?php endforeach; ?></datalist>
            </div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Room Code</label><input type="text" name="room_code" class="form-control form-control-sm" value="<?php echo asset_e($d['room_code']); ?>" placeholder="RM-101"></div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm"><option value="Active" <?php echo $d['status'] === 'Active' ? 'selected' : ''; ?>>Active</option><option value="Under Maintenance" <?php echo $d['status'] === 'Under Maintenance' ? 'selected' : ''; ?>>Under Maintenance</option><option value="Inactive" <?php echo $d['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option></select>
            </div>
            <div class="col-md-6"><label class="form-label small fw-bold mb-1">Notes</label><input type="text" name="notes" class="form-control form-control-sm" value="<?php echo asset_e($d['notes']); ?>" placeholder="Optional notes..."></div>
            <div class="col-md-2 d-flex align-items-end gap-1">
                <button type="submit" name="save_room" class="btn btn-sm btn-primary fw-bold w-100" style="background:#1e3a8a;">Save Room</button>
                <?php if ($d['id'] > 0): ?><a href="index.php?page=asset_rooms" class="btn btn-sm btn-outline-secondary">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- Category Chips + Search -->
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div class="d-flex flex-wrap gap-1">
            <a href="index.php?page=asset_rooms" class="ast-chip <?php echo $fCat === '' ? 'active' : ''; ?>">All Rooms</a>
            <?php foreach (asset_room_categories() as $rc): ?>
                <a href="index.php?page=asset_rooms&amp;room_category=<?php echo urlencode($rc); ?>" class="ast-chip <?php echo $fCat === $rc ? 'active' : ''; ?>"><?php echo asset_e($rc); ?></a>
            <?php endforeach; ?>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-1">
            <input type="hidden" name="page" value="asset_rooms">
            <input type="text" name="q" class="form-control form-control-sm" value="<?php echo asset_e($fQuery); ?>" placeholder="Search room...">
            <button type="submit" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-magnifying-glass"></i></button>
        </form>
    </div>
</div>

<!-- Room-Wise Asset Inventory Cards -->
<?php if ($rooms): foreach ($rooms as $rm):
    $rKey = mb_strtolower(trim((string) $rm['room_name']));
    $rItems = array_merge($itemsByRoomId[(int) $rm['id']] ?? [], $itemsByLocLower[$rKey] ?? []);
    $totUnits = 0; $totGood = 0; $totRep = 0; $totDmg = 0;
    foreach ($rItems as $ri) {
        $totUnits += (float) $ri['quantity'];
        $g = (float) ($ri['qty_good'] ?? 0);
        $rp = (float) ($ri['qty_repair'] ?? 0);
        $dm = (float) ($ri['qty_damaged'] ?? 0);
        if (($g + $rp + $dm) <= 0) {
            if ($ri['condition_status'] === 'Good') $g = (float) $ri['quantity'];
            elseif ($ri['condition_status'] === 'Needs Repair') $rp = (float) $ri['quantity'];
            elseif ($ri['condition_status'] === 'Damaged') $dm = (float) $ri['quantity'];
        }
        $totGood += $g; $totRep += $rp; $totDmg += $dm;
    }
?>
<div class="ast-sec-card">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 pb-2 mb-3 border-bottom">
        <div>
            <span class="fw-bold fs-6 text-dark"><i class="fa-solid fa-door-open text-primary me-1"></i> <?php echo asset_e($rm['room_name']); ?></span>
            <?php if ($rm['room_code']): ?><span class="badge bg-dark ms-1"><?php echo asset_e($rm['room_code']); ?></span><?php endif; ?>
            <span class="badge bg-primary-subtle text-primary border border-primary-subtle ms-1"><?php echo asset_e($rm['room_category']); ?></span>
            <?php if ($rm['building_floor']): ?><span class="badge bg-light text-dark border ms-1"><?php echo asset_e($rm['building_floor']); ?></span><?php endif; ?>
            <div class="small text-muted mt-1">
                Seat Capacity: <strong><?php echo (int) $rm['seat_capacity']; ?></strong>
                <?php if ($rm['custodian_name']): ?> &bull; In-Charge: <strong><?php echo asset_e($rm['custodian_name']); ?></strong><?php endif; ?>
                &bull; Total Asset Qty: <strong><?php echo asset_qty_fmt($totUnits); ?></strong>
                (<span class="text-success"><?php echo asset_qty_fmt($totGood); ?> Good</span>
                <?php if ($totRep > 0): ?> / <span class="text-warning-emphasis"><?php echo asset_qty_fmt($totRep); ?> Repair</span><?php endif; ?>
                <?php if ($totDmg > 0): ?> / <span class="text-danger"><?php echo asset_qty_fmt($totDmg); ?> Damaged</span><?php endif; ?>)
            </div>
        </div>
        <div class="d-flex align-items-start gap-1 no-print">
            <?php if ($canAddAsset): ?>
                <a href="index.php?page=asset_items&amp;view=add&amp;room_id=<?php echo (int) $rm['id']; ?>" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-plus me-1"></i> Add Asset Here</a>
            <?php endif; ?>
            <?php if ($canEdit): ?>
                <a href="index.php?page=asset_rooms&amp;edit_id=<?php echo (int) $rm['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen-to-square"></i></a>
            <?php endif; ?>
            <?php if ($canDelete): ?>
                <form method="POST" action="index.php?page=asset_rooms" class="d-inline" onsubmit="return confirm('এই রুমটি মুছে ফেলবেন?');"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $rm['id']; ?>"><button type="submit" name="delete_room" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($rItems): ?>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Code</th><th>Asset Item</th><th>Category</th><th class="text-end">Total Qty</th><th class="text-center">Quality Breakdown (ভালো / মেরামত / নষ্ট)</th><th class="text-end">Current Value</th></tr></thead>
                <tbody>
                    <?php foreach ($rItems as $ri): ?>
                        <tr>
                            <td class="fw-semibold"><?php echo asset_e($ri['asset_code']); ?></td>
                            <td class="fw-semibold"><?php echo asset_e($ri['name']); ?></td>
                            <td><?php echo asset_e($ri['category_name'] ?: '-'); ?></td>
                            <td class="text-end fw-semibold"><?php echo asset_qty_fmt($ri['quantity']) . ' ' . asset_e($ri['unit']); ?></td>
                            <td class="text-center"><?php echo asset_quality_pills_html($ri); ?></td>
                            <td class="text-end"><?php echo asset_money($ri['current_value']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="small text-muted">এই রুমে এখনো কোনো সম্পদ (চেয়ার, টেবিল, প্রজেক্টর ইত্যাদি) যুক্ত করা হয়নি।</div>
    <?php endif; ?>
</div>
<?php endforeach; else: ?>
    <div class="card-custom text-center text-muted py-4">কোনো শ্রেণিকক্ষ বা রুম পাওয়া যায়নি। উপরের "Quick" বাটন বা কাস্টম ফর্ম থেকে রুম তৈরি করুন।</div>
<?php endif; ?>
