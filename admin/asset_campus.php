<?php
// admin/asset_campus.php - Asset Management > Campus Land, Ownership Source & Lease/Rent Management
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$acp_msg = $_SESSION['acp_msg'] ?? '';
$acp_err = $_SESSION['acp_err'] ?? '';
unset($_SESSION['acp_msg'], $_SESSION['acp_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_campus', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_campus', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_campus', 'delete');
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['acp_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=asset_campus');
        exit();
    }

    if (isset($_POST['save_property'])) {
        $id          = (int) ($_POST['id'] ?? 0);
        $propCode    = strtoupper(trim((string) ($_POST['property_code'] ?? '')));
        $title       = trim((string) ($_POST['title'] ?? ''));
        $propType    = (string) ($_POST['property_type'] ?? 'Campus Land');
        $ownType     = (string) ($_POST['ownership_type'] ?? 'Own Land');
        $acqSource   = (string) ($_POST['acquisition_source'] ?? 'Purchased by School');
        $areaQty     = max(0.0, round((float) ($_POST['area_qty'] ?? 0), 2));
        $areaUnit    = trim((string) ($_POST['area_unit'] ?? 'শতক (Decimal)'));
        $mouza       = trim((string) ($_POST['mouza_dag_khatian'] ?? ''));
        $deedNo      = trim((string) ($_POST['deed_no'] ?? ''));
        $estVal      = max(0.0, round((float) ($_POST['estimated_value'] ?? 0), 2));
        $monthlyRent = max(0.0, round((float) ($_POST['monthly_rent'] ?? 0), 2));
        $advDep      = max(0.0, round((float) ($_POST['advance_deposit'] ?? 0), 2));
        $landlord    = trim((string) ($_POST['landlord_name'] ?? ''));
        $lPhone      = trim((string) ($_POST['landlord_phone'] ?? ''));
        $leaseStart  = trim((string) ($_POST['lease_start'] ?? ''));
        $leaseExp    = trim((string) ($_POST['lease_expiry'] ?? ''));
        $dueDay      = max(1, min(31, (int) ($_POST['rent_due_day'] ?? 5)));
        $address     = trim((string) ($_POST['address'] ?? ''));
        $notes       = trim((string) ($_POST['notes'] ?? ''));
        $status      = ($_POST['status'] ?? 'Active') === 'Archived' ? 'Archived' : 'Active';

        if (!in_array($propType, asset_property_types(), true)) { $propType = 'Campus Land'; }
        if (!in_array($ownType, asset_ownership_types(), true)) { $ownType = 'Own Land'; }
        if (!in_array($acqSource, asset_acquisition_sources(), true)) { $acqSource = 'Purchased by School'; }
        if ($ownType === 'Rented / Leased' && $acqSource === 'Purchased by School') { $acqSource = 'Lease / Rental'; }
        if ($leaseStart !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $leaseStart)) { $leaseStart = ''; }
        if ($leaseExp !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $leaseExp)) { $leaseExp = ''; }
        if ($propCode === '') { $propCode = asset_generate_property_code($pdo); }

        if (($id > 0 && !$canEdit) || ($id === 0 && !$canAdd)) {
            $_SESSION['acp_err'] = 'ক্যাম্পাস ও জমি সংরক্ষণের অনুমতি নেই।';
        } elseif ($title === '') {
            $_SESSION['acp_err'] = 'Property Title / নাম অবশ্যই দিতে হবে।';
        } else {
            $bid = branch_id_for_insert();
            if ($id > 0) {
                $ex = asset_scoped_property($pdo, $id);
                if (!$ex) {
                    $_SESSION['acp_err'] = 'সম্পত্তি রেকর্ড পাওয়া যায়নি।';
                } else {
                    $pdo->prepare(
                        "UPDATE asset_properties
                         SET property_code=?, title=?, property_type=?, ownership_type=?, acquisition_source=?, area_qty=?, area_unit=?,
                             mouza_dag_khatian=?, deed_no=?, estimated_value=?, monthly_rent=?, advance_deposit=?, landlord_name=?, landlord_phone=?,
                             lease_start=?, lease_expiry=?, rent_due_day=?, address=?, notes=?, status=?
                         WHERE id=?"
                    )->execute([
                        substr($propCode, 0, 40), mb_substr($title, 0, 150), $propType, $ownType, $acqSource, $areaQty, mb_substr($areaUnit, 0, 40),
                        ($mouza ?: null), ($deedNo ?: null), $estVal, $monthlyRent, $advDep, ($landlord ?: null), ($lPhone ?: null),
                        ($leaseStart ?: null), ($leaseExp ?: null), $dueDay, ($address ?: null), ($notes ?: null), $status, $id
                    ]);
                    $_SESSION['acp_msg'] = "ক্যাম্পাস প্রোপার্টি ({$propCode}) আপডেট হয়েছে।";
                }
            } else {
                $pdo->prepare(
                    "INSERT INTO asset_properties
                     (branch_id, property_code, title, property_type, ownership_type, acquisition_source, area_qty, area_unit,
                      mouza_dag_khatian, deed_no, estimated_value, monthly_rent, advance_deposit, landlord_name, landlord_phone,
                      lease_start, lease_expiry, rent_due_day, address, notes, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, substr($propCode, 0, 40), mb_substr($title, 0, 150), $propType, $ownType, $acqSource, $areaQty, mb_substr($areaUnit, 0, 40),
                    ($mouza ?: null), ($deedNo ?: null), $estVal, $monthlyRent, $advDep, ($landlord ?: null), ($lPhone ?: null),
                    ($leaseStart ?: null), ($leaseExp ?: null), $dueDay, ($address ?: null), ($notes ?: null), $status
                ]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Create', "নতুন ক্যাম্পাস/জমি যোগ হয়েছে: {$title} ({$ownType})");
                }
                $_SESSION['acp_msg'] = "নতুন ক্যাম্পাস প্রোপার্টি ({$propCode}) সংরক্ষণ হয়েছে।";
            }
        }
        header('Location: index.php?page=asset_campus');
        exit();
    } elseif (isset($_POST['delete_property'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $ex = asset_scoped_property($pdo, $id);
        if ($ex && $canDelete) {
            $pdo->prepare("DELETE FROM asset_properties WHERE id=?")->execute([$id]);
            $_SESSION['acp_msg'] = 'প্রোপার্টি রেকর্ড মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=asset_campus');
        exit();
    }
}

$fOwn = trim((string) ($_GET['ownership'] ?? ''));
$wP = ["status = 'Active'"]; $pP = [];
branch_apply_filter($wP, $pP, 'branch_id');
if ($fOwn !== '' && in_array($fOwn, asset_ownership_types(), true)) {
    $wP[] = 'ownership_type = ?';
    $pP[] = $fOwn;
}
$stP = $pdo->prepare("SELECT * FROM asset_properties WHERE " . implode(' AND ', $wP) . " ORDER BY ownership_type ASC, id DESC");
$stP->execute($pP);
$properties = $stP->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = [];
    foreach ($properties as $pr) {
        $rows[] = [$pr['property_code'], $pr['title'], $pr['property_type'], $pr['ownership_type'], $pr['acquisition_source'], $pr['area_qty'], $pr['area_unit'], $pr['deed_no'] ?? '', $pr['estimated_value'], $pr['monthly_rent'], $pr['landlord_name'] ?? '', $pr['lease_expiry'] ?? ''];
    }
    asset_export_csv('campus_land_and_rent_' . date('Y-m-d') . '.csv', ['Code', 'Title', 'Type', 'Ownership', 'Acquisition Source', 'Area', 'Unit', 'Deed/Agreement No', 'Est Value', 'Monthly Rent', 'Landlord', 'Lease Expiry'], $rows);
}

$ownCnt = 0; $rentCnt = 0; $totalVal = 0.0; $totalRent = 0.0; $expSoon = [];
foreach ($properties as $pr) {
    if ($pr['ownership_type'] === 'Rented / Leased') {
        $rentCnt++;
        $totalRent += (float) $pr['monthly_rent'];
        if (!empty($pr['lease_expiry']) && strtotime($pr['lease_expiry']) <= strtotime('+60 days')) {
            $expSoon[] = $pr;
        }
    } else {
        $ownCnt++;
        $totalVal += (float) $pr['estimated_value'];
    }
}

$view = (string) ($_GET['view'] ?? 'list');
$editRow = ($view === 'edit') ? asset_scoped_property($pdo, (int) ($_GET['id'] ?? 0)) : null;
$d = $editRow ?: [
    'id' => 0, 'property_code' => asset_generate_property_code($pdo), 'title' => '', 'property_type' => 'Campus Land',
    'ownership_type' => 'Own Land', 'acquisition_source' => 'Purchased by School', 'area_qty' => '0',
    'area_unit' => 'শতক (Decimal)', 'mouza_dag_khatian' => '', 'deed_no' => '', 'estimated_value' => '0',
    'monthly_rent' => '0', 'advance_deposit' => '0', 'landlord_name' => '', 'landlord_phone' => '',
    'lease_start' => '', 'lease_expiry' => '', 'rent_due_day' => 5, 'address' => '', 'notes' => '', 'status' => 'Active'
];
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_campus', $branchDisplay); ?>

<?php if ($expSoon): ?>
<div class="alert alert-warning py-2 px-3 small no-print mb-3">
    <i class="fa-solid fa-file-contract me-1"></i>
    <strong>ভাড়া/লিজ চুক্তির মেয়াদ সতর্কতা (আগামী ৬০ দিন):</strong>
    <?php foreach ($expSoon as $ix => $ex): ?>
        <?php echo $ix > 0 ? ' · ' : ' '; ?>
        <strong><?php echo asset_e($ex['title']); ?></strong> (মেয়াদ: <?php echo asset_e($ex['lease_expiry']); ?>)
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (($view === 'add' && $canAdd) || ($view === 'edit' && $editRow && $canEdit)): ?>
    <div class="card-custom mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-landmark text-primary me-2"></i><?php echo $d['id'] > 0 ? 'Edit Campus / Land / Rent Record' : 'Add Campus Land, Building or Rented Property'; ?></h5>
                <div class="small text-muted">জমি বা ভবন নিজস্ব (ক্রয়কৃত/সরকারি/দানকৃত/প্রাইভেট) নাকি ভাড়ায় নেওয়া ও মাসিক ভাড়া কত তা এখানে যুক্ত করুন।</div>
            </div>
            <a href="index.php?page=asset_campus" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> Back</a>
        </div>
        <form method="POST" action="index.php?page=asset_campus" class="row g-3">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
            <div class="col-md-4"><label class="form-label small fw-bold">Property / Campus Title <span class="text-danger">*</span></label><input type="text" name="title" class="form-control" required value="<?php echo asset_e($d['title']); ?>" placeholder="যেমন: Main Campus Land / Branch-2 Rented Building"></div>
            <div class="col-md-2"><label class="form-label small fw-bold">Code</label><input type="text" name="property_code" class="form-control" value="<?php echo asset_e($d['property_code']); ?>"></div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Property Type</label>
                <select name="property_type" class="form-select"><?php foreach (asset_property_types() as $pt): ?><option value="<?php echo asset_e($pt); ?>" <?php echo $d['property_type'] === $pt ? 'selected' : ''; ?>><?php echo asset_e($pt); ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Ownership Type <span class="text-danger">*</span></label>
                <select name="ownership_type" id="acpOwnSel" class="form-select"><?php foreach (asset_ownership_types() as $ot): ?><option value="<?php echo asset_e($ot); ?>" <?php echo $d['ownership_type'] === $ot ? 'selected' : ''; ?>><?php echo asset_e($ot); ?></option><?php endforeach; ?></select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold">Acquisition Source (প্রাপ্তির উৎস)</label>
                <select name="acquisition_source" id="acpSrcSel" class="form-select"><?php foreach (asset_acquisition_sources() as $as): ?><option value="<?php echo asset_e($as); ?>" <?php echo $d['acquisition_source'] === $as ? 'selected' : ''; ?>><?php echo asset_e($as); ?></option><?php endforeach; ?></select>
                <div class="form-text small">সরকারি, দান/ওয়াকফ, প্রাইভেট/প্রতিষ্ঠাতা নাকি স্কুলের ক্রয়কৃত</div>
            </div>
            <div class="col-md-2"><label class="form-label small fw-bold">Area / Size</label><input type="number" step="0.01" min="0" name="area_qty" class="form-control" value="<?php echo asset_e($d['area_qty']); ?>"></div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Area Unit</label>
                <select name="area_unit" class="form-select">
                    <?php foreach (['শতক (Decimal)', 'কাঠা', 'একর (Acre)', 'বর্গফুট (Sq.Ft)', 'ফ্লোর (Floor)'] as $au): ?>
                        <option value="<?php echo asset_e($au); ?>" <?php echo $d['area_unit'] === $au ? 'selected' : ''; ?>><?php echo asset_e($au); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5"><label class="form-label small fw-bold">Address / Campus Location</label><input type="text" name="address" class="form-control" value="<?php echo asset_e($d['address']); ?>" placeholder="রোড, গ্রাম/ওয়ার্ড, থানা, জেলা"></div>

            <!-- Own Land / Deed Section -->
            <div class="col-12" id="acpOwnBox">
                <div class="ast-sec-card mb-0 bg-light">
                    <div class="ast-sec-head"><span><i class="fa-solid fa-file-signature text-success me-2"></i>নিজস্ব / দানকৃত / সরকারি জমির দলিল ও মূল্য তথ্য</span></div>
                    <div class="row g-3">
                        <div class="col-md-5"><label class="form-label small fw-bold">Mouza, CS/RS Dag &amp; Khatian No</label><input type="text" name="mouza_dag_khatian" class="form-control" value="<?php echo asset_e($d['mouza_dag_khatian']); ?>" placeholder="মৌজা, দাগ নং, খতিয়ান নং"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Deed / Allocation Ref No</label><input type="text" name="deed_no" class="form-control" value="<?php echo asset_e($d['deed_no']); ?>" placeholder="দলিল নং / সরকারি স্মারক"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold">Estimated Market Value (৳)</label><input type="number" step="0.01" min="0" name="estimated_value" class="form-control" value="<?php echo asset_e($d['estimated_value']); ?>"></div>
                    </div>
                </div>
            </div>

            <!-- Rented / Leased Section -->
            <div class="col-12" id="acpRentBox">
                <div class="ast-sec-card mb-0 bg-light border-warning">
                    <div class="ast-sec-head"><span><i class="fa-solid fa-house-circle-check text-warning me-2"></i>ভাড়ার জমি / ভবন ও মাসিক ভাড়া (Rent &amp; Lease Details)</span></div>
                    <div class="row g-3">
                        <div class="col-md-3"><label class="form-label small fw-bold">Monthly Rent (৳/মাস)</label><input type="number" step="0.01" min="0" name="monthly_rent" class="form-control fw-bold" value="<?php echo asset_e($d['monthly_rent']); ?>"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Advance / Security Deposit (৳)</label><input type="number" step="0.01" min="0" name="advance_deposit" class="form-control" value="<?php echo asset_e($d['advance_deposit']); ?>"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Landlord / Owner Name</label><input type="text" name="landlord_name" class="form-control" value="<?php echo asset_e($d['landlord_name']); ?>" placeholder="মালিকের নাম"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Landlord Phone</label><input type="text" name="landlord_phone" class="form-control" value="<?php echo asset_e($d['landlord_phone']); ?>" placeholder="017..."></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Lease Start Date</label><input type="date" name="lease_start" class="form-control" value="<?php echo asset_e($d['lease_start']); ?>"></div>
                        <div class="col-md-3"><label class="form-label small fw-bold">Lease Expiry Date</label><input type="date" name="lease_expiry" class="form-control" value="<?php echo asset_e($d['lease_expiry']); ?>"></div>
                        <div class="col-md-2"><label class="form-label small fw-bold">Rent Due Day</label><input type="number" min="1" max="31" name="rent_due_day" class="form-control" value="<?php echo (int) ($d['rent_due_day'] ?: 5); ?>"></div>
                    </div>
                </div>
            </div>

            <div class="col-12"><label class="form-label small fw-bold">Notes / Terms</label><textarea name="notes" class="form-control" rows="2"><?php echo asset_e($d['notes']); ?></textarea></div>
            <div class="col-12 d-flex gap-2">
                <button type="submit" name="save_property" class="btn btn-primary fw-bold px-4" style="background:#1e3a8a;"><i class="fa-solid fa-floppy-disk me-1"></i> Save Property</button>
                <a href="index.php?page=asset_campus" class="btn btn-outline-secondary">Cancel</a>
            </div>
        </form>
    </div>
    <script>
    (function(){
        var own = document.getElementById('acpOwnSel');
        var ownBox = document.getElementById('acpOwnBox');
        var rentBox = document.getElementById('acpRentBox');
        function sync(){
            if (!own) return;
            var isRent = own.value === 'Rented / Leased';
            if (rentBox) rentBox.classList.toggle('d-none', !isRent);
            if (ownBox) ownBox.classList.toggle('d-none', isRent);
        }
        if (own) { own.addEventListener('change', sync); sync(); }
    })();
    </script>
<?php endif; ?>

<div class="card-custom mb-3 no-print">
    <?php if ($acp_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($acp_msg); ?></div><?php endif; ?>
    <?php if ($acp_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($acp_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-landmark text-primary me-2"></i>Campus Land, Ownership &amp; Monthly Rent</h5>
            <p class="text-muted mb-0" style="font-size:13px;">স্কুলের নিজস্ব জমি (সরকারি অনুদান/দান/প্রাইভেট/ক্রয়কৃত) এবং ভাড়া করা জমি বা ভবনের মাসিক ভাড়ার হিসাব।</p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($canAdd): ?>
                <a href="index.php?page=asset_campus&amp;view=add" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-plus me-1"></i> Add Land / Rented Property</a>
            <?php endif; ?>
            <a href="index.php?page=asset_campus&amp;export=csv" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-file-csv me-1"></i> Export CSV</a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Total Properties</div><div class="fs-5 fw-bold text-primary mt-1"><?php echo count($properties); ?></div></div></div>
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Own / Grant / Waqf</div><div class="fs-5 fw-bold text-success mt-1"><?php echo $ownCnt; ?> <span class="small fw-normal text-muted">(<?php echo asset_money($totalVal); ?>)</span></div></div></div>
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Rented / Leased</div><div class="fs-5 fw-bold text-warning text-dark mt-1"><?php echo $rentCnt; ?></div></div></div>
        <div class="col-6 col-md-3"><div class="ast-kpi p-3"><div class="ast-kpi-label">Total Monthly Rent</div><div class="fs-5 fw-bold text-danger mt-1"><?php echo asset_money($totalRent); ?> <span class="small fw-normal text-muted">/ mo</span></div></div></div>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=asset_campus" class="ast-chip <?php echo $fOwn === '' ? 'active' : ''; ?>">All Properties</a>
        <?php foreach (asset_ownership_types() as $ot): ?>
            <a href="index.php?page=asset_campus&amp;ownership=<?php echo urlencode($ot); ?>" class="ast-chip <?php echo $fOwn === $ot ? 'active' : ''; ?>"><?php echo asset_e($ot); ?></a>
        <?php endforeach; ?>
    </div>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Campus Land & Lease Register', 'Total Properties: ' . count($properties) . ' | Monthly Rent: ' . asset_money($totalRent)); ?>
    <div class="d-flex justify-content-end mb-2 no-print"><?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?></div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr><th>Code</th><th>Property Title</th><th>Type</th><th>Ownership &amp; Source</th><th>Area</th><th>Deed / Landlord</th><th class="text-end">Est. Value / Monthly Rent</th><th class="text-center no-print">Action</th></tr>
            </thead>
            <tbody>
                <?php if ($properties): foreach ($properties as $pr):
                    $isRent = $pr['ownership_type'] === 'Rented / Leased';
                ?>
                    <tr>
                        <td class="fw-semibold"><?php echo asset_e($pr['property_code']); ?></td>
                        <td>
                            <div class="fw-semibold"><?php echo asset_e($pr['title']); ?></div>
                            <?php if ($pr['address']): ?><div class="small text-muted"><?php echo asset_e($pr['address']); ?></div><?php endif; ?>
                        </td>
                        <td><?php echo asset_e($pr['property_type']); ?></td>
                        <td>
                            <span class="badge rounded-pill <?php echo $isRent ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-success-subtle text-success border border-success-subtle'; ?>"><?php echo asset_e($pr['ownership_type']); ?></span>
                            <div class="small text-muted mt-1"><?php echo asset_e($pr['acquisition_source']); ?></div>
                        </td>
                        <td class="text-nowrap fw-semibold"><?php echo asset_qty_fmt($pr['area_qty']) . ' ' . asset_e($pr['area_unit']); ?></td>
                        <td class="small">
                            <?php if ($isRent): ?>
                                <strong><?php echo asset_e($pr['landlord_name'] ?: '-'); ?></strong>
                                <?php if ($pr['landlord_phone']): ?><div><?php echo asset_e($pr['landlord_phone']); ?></div><?php endif; ?>
                                <?php if ($pr['lease_expiry']): ?><div class="text-danger">Exp: <?php echo asset_e($pr['lease_expiry']); ?></div><?php endif; ?>
                            <?php else: ?>
                                <?php if ($pr['deed_no']): ?><div>Deed: <strong><?php echo asset_e($pr['deed_no']); ?></strong></div><?php endif; ?>
                                <?php if ($pr['mouza_dag_khatian']): ?><div class="text-muted"><?php echo asset_e($pr['mouza_dag_khatian']); ?></div><?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ($isRent): ?>
                                <strong class="text-danger"><?php echo asset_money($pr['monthly_rent']); ?> / mo</strong>
                                <?php if ((float) $pr['advance_deposit'] > 0): ?><div class="small text-muted">Adv: <?php echo asset_money($pr['advance_deposit']); ?></div><?php endif; ?>
                            <?php else: ?>
                                <strong class="text-success"><?php echo asset_money($pr['estimated_value']); ?></strong>
                            <?php endif; ?>
                        </td>
                        <td class="text-center no-print text-nowrap">
                            <?php if ($canEdit): ?><a href="index.php?page=asset_campus&amp;view=edit&amp;id=<?php echo (int) $pr['id']; ?>" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-pen-to-square"></i></a><?php endif; ?>
                            <?php if ($canDelete): ?>
                                <form method="POST" action="index.php?page=asset_campus" class="d-inline" onsubmit="return confirm('এই প্রোপার্টি রেকর্ড মুছে ফেলবেন?');"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $pr['id']; ?>"><button type="submit" name="delete_property" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">কোনো ক্যাম্পাস জমি বা ভাড়া ভবনের তথ্য এখনো যোগ করা হয়নি।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo asset_print_signature_bar(); ?>
</div>
