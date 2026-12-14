<?php
// admin/asset_dashboard.php - Asset Management > Overview & Analytics
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$bid = function_exists('branch_current_id') ? branch_current_id() : null;
$branchName = function_exists('branch_current_name') ? branch_current_name($pdo) : 'All Branch';

$wItem = [];
$pItem = [];
branch_apply_filter($wItem, $pItem, 'i.branch_id');
$whereActiveItem = array_merge($wItem, ["i.status = 'Active'"]);
$sqlActiveWhere = ' WHERE ' . implode(' AND ', $whereActiveItem);

// KPI totals
$stKpi = $pdo->prepare(
    "SELECT
        COUNT(*) AS active_records,
        COALESCE(SUM(i.quantity), 0) AS total_qty,
        COALESCE(SUM(i.total_cost), 0) AS total_purchase,
        COALESCE(SUM(i.current_value), 0) AS total_current,
        SUM(CASE WHEN i.condition_status = 'Good' THEN 1 ELSE 0 END) AS cond_good,
        SUM(CASE WHEN i.condition_status = 'Needs Repair' THEN 1 ELSE 0 END) AS cond_repair,
        SUM(CASE WHEN i.condition_status = 'Damaged' THEN 1 ELSE 0 END) AS cond_damaged,
        SUM(CASE WHEN i.condition_status = 'Disposed' THEN 1 ELSE 0 END) AS cond_disposed
     FROM asset_items i $sqlActiveWhere"
);
$stKpi->execute($pItem);
$kpi = $stKpi->fetch(PDO::FETCH_ASSOC) ?: [];

// Compute live Book Value across active assets (respecting Straight-Line / Reducing-Balance)
$stAllActive = $pdo->prepare(
    "SELECT id, total_cost, current_value, depreciation_method, useful_life_years, salvage_value, depreciation_rate, purchase_date, condition_status
     FROM asset_items i $sqlActiveWhere"
);
$stAllActive->execute($pItem);
$totalBookValue = 0.0;
$totalAccDep = 0.0;
foreach ($stAllActive->fetchAll(PDO::FETCH_ASSOC) as $arow) {
    $dep = asset_compute_depreciation($arow);
    $totalBookValue += $dep['book_value'];
    $totalAccDep += $dep['accumulated_depreciation'];
}

$stArch = $pdo->prepare(
    "SELECT COUNT(*) FROM asset_items i WHERE i.status = 'Archived'" . ($wItem ? ' AND ' . implode(' AND ', $wItem) : '')
);
$stArch->execute($pItem);
$archivedCount = (int) $stArch->fetchColumn();

// Maintenance spend KPI
$wLog = [];
$pLog = [];
branch_apply_filter($wLog, $pLog, 'l.branch_id');
$sqlLogWhere = $wLog ? (' WHERE ' . implode(' AND ', $wLog)) : '';

$stMaint = $pdo->prepare("SELECT COUNT(*) AS log_count, COALESCE(SUM(l.cost), 0) AS total_spent FROM asset_maintenance_logs l $sqlLogWhere");
$stMaint->execute($pLog);
$maintKpi = $stMaint->fetch(PDO::FETCH_ASSOC) ?: [];

// Transfers & Audits KPI
$transferCount = 0;
$openAuditCount = 0;
try {
    $wTr = [];
    $pTr = [];
    branch_apply_filter($wTr, $pTr, 'branch_id');
    $stTrCnt = $pdo->prepare("SELECT COUNT(*) FROM asset_transfers" . ($wTr ? ' WHERE ' . implode(' AND ', $wTr) : ''));
    $stTrCnt->execute($pTr);
    $transferCount = (int) $stTrCnt->fetchColumn();

    $wAu = ["status = 'Open'"];
    $pAu = [];
    branch_apply_filter($wAu, $pAu, 'branch_id');
    $stAuCnt = $pdo->prepare("SELECT COUNT(*) FROM asset_audits WHERE " . implode(' AND ', $wAu));
    $stAuCnt->execute($pAu);
    $openAuditCount = (int) $stAuCnt->fetchColumn();
} catch (Throwable $e) {}

// Unit / Category highlights
$stHighlights = $pdo->prepare(
    "SELECT
        COALESCE(SUM(CASE WHEN i.unit LIKE '%Room%' OR i.unit LIKE '%কক্ষ%' THEN i.quantity ELSE 0 END), 0) AS total_rooms,
        COALESCE(SUM(CASE WHEN i.unit LIKE '%শতক%' OR i.unit LIKE '%Decimal%' THEN i.quantity ELSE 0 END), 0) AS land_decimal,
        COALESCE(SUM(CASE WHEN i.unit LIKE '%কাঠা%' THEN i.quantity ELSE 0 END), 0) AS land_katha,
        COALESCE(SUM(CASE WHEN i.unit LIKE '%Sq.Ft%' OR i.unit LIKE '%বর্গফুট%' THEN i.quantity ELSE 0 END), 0) AS area_sqft,
        COALESCE(SUM(CASE WHEN c.code = 'ITE' THEN i.quantity ELSE 0 END), 0) AS it_qty,
        COALESCE(SUM(CASE WHEN c.code = 'FRN' AND i.unit NOT LIKE '%কক্ষ%' AND i.unit NOT LIKE '%Room%' THEN i.quantity ELSE 0 END), 0) AS furniture_qty
     FROM asset_items i
     LEFT JOIN asset_categories c ON c.id = i.category_id
     $sqlActiveWhere"
);
$stHighlights->execute($pItem);
$hl = $stHighlights->fetch(PDO::FETCH_ASSOC) ?: [];

// Campus Land/Rent & Rooms Summary
$campusRentTotal = 0.0; $campusPropCnt = 0; $campusRoomCnt = 0;
$unitGood = 0.0; $unitRepair = 0.0; $unitDamaged = 0.0;
try {
    $wPr = ["status = 'Active'"]; $pPr = [];
    branch_apply_filter($wPr, $pPr, 'branch_id');
    $stPr = $pdo->prepare("SELECT COUNT(*) AS cnt, COALESCE(SUM(CASE WHEN ownership_type='Rented / Leased' THEN monthly_rent ELSE 0 END), 0) AS rent_sum FROM asset_properties WHERE " . implode(' AND ', $wPr));
    $stPr->execute($pPr);
    $prAgg = $stPr->fetch(PDO::FETCH_ASSOC) ?: [];
    $campusPropCnt = (int) ($prAgg['cnt'] ?? 0);
    $campusRentTotal = (float) ($prAgg['rent_sum'] ?? 0);

    $wRm = ["status != 'Inactive'"]; $pRm = [];
    branch_apply_filter($wRm, $pRm, 'branch_id');
    $stRm = $pdo->prepare("SELECT COUNT(*) FROM asset_rooms WHERE " . implode(' AND ', $wRm));
    $stRm->execute($pRm);
    $campusRoomCnt = (int) $stRm->fetchColumn();

    $stUq = $pdo->prepare("SELECT COALESCE(SUM(qty_good),0) AS g, COALESCE(SUM(qty_repair),0) AS r, COALESCE(SUM(qty_damaged),0) AS d FROM asset_items i $sqlActiveWhere");
    $stUq->execute($pItem);
    $uq = $stUq->fetch(PDO::FETCH_ASSOC) ?: [];
    $unitGood = (float) ($uq['g'] ?? 0);
    $unitRepair = (float) ($uq['r'] ?? 0);
    $unitDamaged = (float) ($uq['d'] ?? 0);
} catch (Throwable $e) {}

// Category Breakdown
$catJoinFilter = "i.category_id = c.id AND i.status = 'Active'";
$catParams = [];
$wCatItem = [];
branch_apply_filter($wCatItem, $catParams, 'i.branch_id');
if ($wCatItem) {
    $catJoinFilter .= ' AND ' . implode(' AND ', $wCatItem);
}
$stCat = $pdo->prepare(
    "SELECT c.id, c.name, c.name_bn, c.code, c.icon_class, c.status,
            COUNT(i.id) AS item_count,
            COALESCE(SUM(i.quantity), 0) AS total_qty,
            COALESCE(SUM(i.total_cost), 0) AS purchase_val,
            COALESCE(SUM(i.current_value), 0) AS current_val,
            SUM(CASE WHEN i.condition_status = 'Good' THEN 1 ELSE 0 END) AS good_cnt,
            SUM(CASE WHEN i.condition_status IN ('Needs Repair','Damaged') THEN 1 ELSE 0 END) AS issue_cnt,
            SUM(CASE WHEN i.condition_status = 'Disposed' THEN 1 ELSE 0 END) AS disposed_cnt
     FROM asset_categories c
     LEFT JOIN asset_items i ON ($catJoinFilter)
     GROUP BY c.id, c.name, c.name_bn, c.code, c.icon_class, c.status
     ORDER BY purchase_val DESC, c.id ASC"
);
$stCat->execute($catParams);
$catRows = $stCat->fetchAll(PDO::FETCH_ASSOC);

// Room / Location Summary
$stLoc = $pdo->prepare(
    "SELECT COALESCE(NULLIF(TRIM(i.location), ''), 'Unassigned / General') AS loc_name,
            COUNT(*) AS item_count,
            COALESCE(SUM(i.quantity), 0) AS total_qty,
            COALESCE(SUM(i.current_value), 0) AS current_val,
            SUM(CASE WHEN i.condition_status IN ('Needs Repair','Damaged') THEN 1 ELSE 0 END) AS issue_cnt
     FROM asset_items i
     $sqlActiveWhere
     GROUP BY loc_name
     ORDER BY current_val DESC, item_count DESC
     LIMIT 10"
);
$stLoc->execute($pItem);
$locRows = $stLoc->fetchAll(PDO::FETCH_ASSOC);

// Recent Maintenance Logs
$stRec = $pdo->prepare(
    "SELECT l.*, i.asset_code, i.name AS asset_name
     FROM asset_maintenance_logs l
     LEFT JOIN asset_items i ON i.id = l.asset_id
     $sqlLogWhere
     ORDER BY l.log_date DESC, l.id DESC
     LIMIT 8"
);
$stRec->execute($pLog);
$recentLogs = $stRec->fetchAll(PDO::FETCH_ASSOC);

// Recent Custody Transfers
$recentTransfers = [];
try {
    $wTrL = [];
    $pTrL = [];
    branch_apply_filter($wTrL, $pTrL, 't.branch_id');
    $stTrL = $pdo->prepare(
        "SELECT t.*, i.asset_code, i.name AS asset_name
         FROM asset_transfers t
         LEFT JOIN asset_items i ON i.id = t.asset_id"
        . ($wTrL ? ' WHERE ' . implode(' AND ', $wTrL) : '')
        . " ORDER BY t.transfer_date DESC, t.id DESC LIMIT 6"
    );
    $stTrL->execute($pTrL);
    $recentTransfers = $stTrL->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Recently Registered Assets
$stRecentAssets = $pdo->prepare(
    "SELECT i.id, i.asset_code, i.name, i.quantity, i.unit, i.location, i.total_cost, i.condition_status, c.name AS category_name
     FROM asset_items i
     LEFT JOIN asset_categories c ON c.id = i.category_id
     $sqlActiveWhere
     ORDER BY i.id DESC LIMIT 6"
);
$stRecentAssets->execute($pItem);
$recentAssets = $stRecentAssets->fetchAll(PDO::FETCH_ASSOC);

// Warranty expiring within 30 days
$expiringAssets = [];
try {
    $stExp = $pdo->prepare(
        "SELECT i.id, i.asset_code, i.name, i.warranty_expiry, i.vendor_name
         FROM asset_items i
         $sqlActiveWhere AND i.warranty_expiry IS NOT NULL
           AND i.warranty_expiry BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
         ORDER BY i.warranty_expiry ASC
         LIMIT 8"
    );
    $stExp->execute($pItem);
    $expiringAssets = $stExp->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Upcoming / Overdue Scheduled Services (within 14 days)
$dueServices = [];
try {
    $wDue = ["l.next_service_date IS NOT NULL", "l.next_service_date <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)", "i.status = 'Active'"];
    $pDue = [];
    branch_apply_filter($wDue, $pDue, 'l.branch_id');
    $stDue = $pdo->prepare(
        "SELECT l.asset_id, MAX(l.next_service_date) AS next_date, i.asset_code, i.name
         FROM asset_maintenance_logs l
         INNER JOIN asset_items i ON i.id = l.asset_id
         WHERE " . implode(' AND ', $wDue) . "
         GROUP BY l.asset_id, i.asset_code, i.name
         ORDER BY next_date ASC LIMIT 6"
    );
    $stDue->execute($pDue);
    $dueServices = $stDue->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

// Expiring AMC, Insurance & Campus Leases (within 30 days) & Active Checkouts
$expiringAmc = [];
$expiringIns = [];
$expiringLeases = [];
$activeCheckoutCnt = 0;
$overdueCheckoutCnt = 0;
try {
    $stAmc = $pdo->prepare("SELECT id, asset_code, name, amc_provider, amc_expiry FROM asset_items i $sqlActiveWhere AND i.amc_expiry IS NOT NULL AND i.amc_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY i.amc_expiry ASC LIMIT 6");
    $stAmc->execute($pItem);
    $expiringAmc = $stAmc->fetchAll(PDO::FETCH_ASSOC);

    $stIns = $pdo->prepare("SELECT id, asset_code, name, insurance_policy_no, insurance_expiry FROM asset_items i $sqlActiveWhere AND i.insurance_expiry IS NOT NULL AND i.insurance_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) ORDER BY i.insurance_expiry ASC LIMIT 6");
    $stIns->execute($pItem);
    $expiringIns = $stIns->fetchAll(PDO::FETCH_ASSOC);

    $wLse = ["status = 'Active'", "ownership_type = 'Rented / Leased'", "lease_expiry IS NOT NULL", "lease_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)"];
    $pLse = [];
    branch_apply_filter($wLse, $pLse, 'branch_id');
    $stLse = $pdo->prepare("SELECT id, property_code, title, lease_expiry FROM asset_properties WHERE " . implode(' AND ', $wLse) . " ORDER BY lease_expiry ASC LIMIT 6");
    $stLse->execute($pLse);
    $expiringLeases = $stLse->fetchAll(PDO::FETCH_ASSOC);

    $wCkAgg = ["status = 'Checked Out'"]; $pCkAgg = [];
    branch_apply_filter($wCkAgg, $pCkAgg, 'branch_id');
    $stCkAgg = $pdo->prepare("SELECT COUNT(*) AS out_cnt, SUM(CASE WHEN expected_return_date < CURDATE() THEN 1 ELSE 0 END) AS ov_cnt FROM asset_checkouts WHERE " . implode(' AND ', $wCkAgg));
    $stCkAgg->execute($pCkAgg);
    $ckRow = $stCkAgg->fetch(PDO::FETCH_ASSOC) ?: [];
    $activeCheckoutCnt = (int) ($ckRow['out_cnt'] ?? 0);
    $overdueCheckoutCnt = (int) ($ckRow['ov_cnt'] ?? 0);
} catch (Throwable $e) {}

$canViewItems     = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_items');
$canAddItems      = $canViewItems && (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_items', 'add'));
$canViewCats      = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_categories');
$canViewMaint     = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_maintenance');
$canViewTransfers = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_transfers');
$canViewAudit     = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_audit');

$totalRecs = max(1, (int) ($kpi['active_records'] ?? 0));
$pctGood = round(((int) ($kpi['cond_good'] ?? 0) / $totalRecs) * 100, 1);
$pctRep  = round(((int) ($kpi['cond_repair'] ?? 0) / $totalRecs) * 100, 1);
$pctDmg  = round(((int) ($kpi['cond_damaged'] ?? 0) / $totalRecs) * 100, 1);
$pctDisp = max(0.0, 100 - $pctGood - $pctRep - $pctDmg);
$totalPurVal = max(0.01, (float) ($kpi['total_purchase'] ?? 0));
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_dashboard', $branchName); ?>

<?php if ($expiringAssets || $dueServices || $expiringAmc || $expiringIns || $expiringLeases): ?>
<div class="row g-2 mb-3 no-print">
    <?php if ($expiringAssets): ?>
    <div class="col-lg-6">
        <div class="alert alert-warning py-2 px-3 small mb-0 border-warning-subtle rounded-3">
            <i class="fa-solid fa-shield-halved me-1"></i>
            <strong>আগামী ৩০ দিনে ওয়ারেন্টি শেষ হচ্ছে (<?php echo count($expiringAssets); ?>টি):</strong>
            <?php foreach ($expiringAssets as $idxExp => $ea): ?>
                <?php echo $idxExp > 0 ? ' · ' : ' '; ?>
                <a href="index.php?page=asset_items&amp;view=edit&amp;id=<?php echo (int) $ea['id']; ?>" class="fw-semibold text-dark text-decoration-underline">
                    <?php echo asset_e($ea['asset_code'] . ' ' . $ea['name']); ?>
                </a>
                (<?php echo asset_e($ea['warranty_expiry']); ?>)
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($dueServices): ?>
    <div class="col-lg-6">
        <div class="alert alert-info py-2 px-3 small mb-0 border-info-subtle rounded-3">
            <i class="fa-solid fa-calendar-check me-1"></i>
            <strong>নির্ধারিত সার্ভিস / মেইনটেন্যান্স বাকি (<?php echo count($dueServices); ?>টি):</strong>
            <?php foreach ($dueServices as $idxDs => $ds): ?>
                <?php echo $idxDs > 0 ? ' · ' : ' '; ?>
                <a href="index.php?page=asset_maintenance&amp;asset_id=<?php echo (int) $ds['asset_id']; ?>" class="fw-semibold text-dark text-decoration-underline">
                    <?php echo asset_e($ds['asset_code'] . ' ' . $ds['name']); ?>
                </a>
                (<?php echo asset_e($ds['next_date']); ?>)
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
    <?php if ($expiringAmc || $expiringIns || $expiringLeases): ?>
    <div class="col-12">
        <div class="alert alert-danger py-2 px-3 small mb-0 border-danger-subtle rounded-3">
            <i class="fa-solid fa-bell me-1"></i>
            <strong>Renewals &amp; Compliance Alerts (AMC / Insurance / Rent Lease — 30d):</strong>
            <?php foreach ($expiringAmc as $amc): ?>
                &bull; AMC: <a href="index.php?page=asset_items&amp;view=edit&amp;id=<?php echo (int) $amc['id']; ?>" class="fw-semibold text-dark text-decoration-underline"><?php echo asset_e($amc['asset_code'] . ' ' . $amc['name']); ?></a> (<?php echo asset_e($amc['amc_expiry']); ?>)
            <?php endforeach; ?>
            <?php foreach ($expiringIns as $ins): ?>
                &bull; Insurance: <a href="index.php?page=asset_items&amp;view=edit&amp;id=<?php echo (int) $ins['id']; ?>" class="fw-semibold text-dark text-decoration-underline"><?php echo asset_e($ins['asset_code'] . ' ' . $ins['name']); ?></a> (<?php echo asset_e($ins['insurance_expiry']); ?>)
            <?php endforeach; ?>
            <?php foreach ($expiringLeases as $lse): ?>
                &bull; Lease: <a href="index.php?page=asset_campus" class="fw-semibold text-dark text-decoration-underline"><?php echo asset_e($lse['property_code'] . ' ' . $lse['title']); ?></a> (<?php echo asset_e($lse['lease_expiry']); ?>)
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card-custom mb-3">
    <?php echo tprint_header_html($pdo, 'Asset Management Executive Summary', 'Scope: ' . $branchName . ' | Active Assets: ' . (int) ($kpi['active_records'] ?? 0)); ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0 text-dark d-print-none">
                <i class="fa-solid fa-chart-pie text-primary me-2"></i>Overview &amp; Analytics
            </h5>
            <p class="text-muted mb-0 no-print" style="font-size:13px;">
                সম্পদ মূল্যায়ন, অবচয়, অবস্থানভিত্তিক বণ্টন ও রক্ষণাবেক্ষণের সারসংক্ষেপ (<span class="fw-semibold"><?php echo asset_e($branchName); ?></span>)।
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap no-print">
            <?php if ($canViewTransfers): ?>
                <a href="index.php?page=asset_transfers" class="btn btn-sm btn-outline-primary fw-semibold">
                    <i class="fa-solid fa-people-arrows me-1"></i> Transfer Custody
                </a>
            <?php endif; ?>
            <?php if ($canViewAudit): ?>
                <a href="index.php?page=asset_audit&amp;tab=tags" class="btn btn-sm btn-outline-dark fw-semibold">
                    <i class="fa-solid fa-qrcode me-1"></i> Print QR Tags
                </a>
            <?php endif; ?>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>
    </div>

    <!-- Executive KPI Grid -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl-4 col-xxl">
            <div class="ast-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="ast-kpi-label">Active Assets</div>
                        <div class="ast-kpi-val text-primary"><?php echo (int) ($kpi['active_records'] ?? 0); ?></div>
                    </div>
                    <span class="ast-kpi-icon bg-primary bg-opacity-10 text-primary"><i class="fa-solid fa-cubes"></i></span>
                </div>
                <div class="ast-kpi-foot">
                    Good: <strong class="text-success"><?php echo (int) ($kpi['cond_good'] ?? 0); ?></strong>
                    &bull; Alert: <strong class="text-warning"><?php echo (int) (($kpi['cond_repair'] ?? 0) + ($kpi['cond_damaged'] ?? 0)); ?></strong>
                    <?php if ($archivedCount > 0): ?>&bull; Arch: <?php echo $archivedCount; ?><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-4 col-xxl">
            <div class="ast-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="ast-kpi-label">Physical Footprint</div>
                        <div class="ast-kpi-val"><?php echo asset_qty_fmt($kpi['total_qty'] ?? 0); ?> <span class="fs-6 fw-normal text-muted">units</span></div>
                    </div>
                    <span class="ast-kpi-icon bg-info bg-opacity-10 text-info"><i class="fa-solid fa-school"></i></span>
                </div>
                <div class="ast-kpi-foot">
                    Rooms: <strong><?php echo $campusRoomCnt ?: asset_qty_fmt($hl['total_rooms'] ?? 0); ?></strong>
                    &bull; IT: <strong><?php echo asset_qty_fmt($hl['it_qty'] ?? 0); ?></strong>
                    &bull; Furn: <strong><?php echo asset_qty_fmt($hl['furniture_qty'] ?? 0); ?></strong><br>
                    Properties: <strong><?php echo $campusPropCnt; ?></strong>
                    <?php if ($campusRentTotal > 0): ?> &bull; Rent: <strong class="text-danger"><?php echo asset_money($campusRentTotal); ?>/mo</strong><?php endif; ?>
                    <?php if ((float) ($hl['land_decimal'] ?? 0) > 0): ?><br>Land: <strong><?php echo asset_qty_fmt($hl['land_decimal']); ?></strong> শতক<?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl-4 col-xxl">
            <div class="ast-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="ast-kpi-label">Purchase Value</div>
                        <div class="ast-kpi-val text-success"><?php echo asset_money($kpi['total_purchase'] ?? 0); ?></div>
                    </div>
                    <span class="ast-kpi-icon bg-success bg-opacity-10 text-success"><i class="fa-solid fa-sack-dollar"></i></span>
                </div>
                <div class="ast-kpi-foot">Original acquisition cost across active assets</div>
            </div>
        </div>

        <div class="col-6 col-md-6 col-xl-6 col-xxl">
            <div class="ast-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="ast-kpi-label">Net Book / Current Value</div>
                        <div class="ast-kpi-val" style="color:#4338ca;"><?php echo asset_money($totalBookValue); ?></div>
                    </div>
                    <span class="ast-kpi-icon" style="background:rgba(67,56,202,.1);color:#4338ca;"><i class="fa-solid fa-chart-line"></i></span>
                </div>
                <div class="ast-kpi-foot">
                    Recorded Current: <strong><?php echo asset_money($kpi['total_current'] ?? 0); ?></strong>
                    <?php if ($totalAccDep > 0): ?>
                        <br>Depreciation: <span class="text-danger">-<?php echo asset_money($totalAccDep); ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-6 col-xxl">
            <div class="ast-kpi">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="ast-kpi-label">Maintenance &amp; Governance</div>
                        <div class="ast-kpi-val text-danger"><?php echo asset_money($maintKpi['total_spent'] ?? 0); ?></div>
                    </div>
                    <span class="ast-kpi-icon bg-danger bg-opacity-10 text-danger"><i class="fa-solid fa-wrench"></i></span>
                </div>
                <div class="ast-kpi-foot">
                    Logs: <strong><?php echo (int) ($maintKpi['log_count'] ?? 0); ?></strong>
                    &bull; Transfers: <strong><?php echo $transferCount; ?></strong>
                    &bull; Check-Outs: <a href="index.php?page=asset_transfers&amp;tab=checkouts" class="fw-bold text-decoration-none <?php echo $overdueCheckoutCnt > 0 ? 'text-danger' : 'text-primary'; ?>"><?php echo $activeCheckoutCnt; ?><?php echo $overdueCheckoutCnt > 0 ? " ({$overdueCheckoutCnt} overdue)" : ''; ?></a>
                    &bull; Open Audits: <strong class="<?php echo $openAuditCount > 0 ? 'text-warning' : 'text-success'; ?>"><?php echo $openAuditCount; ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Asset Health Bar -->
    <?php if ((int) ($kpi['active_records'] ?? 0) > 0): ?>
    <div class="ast-sec-card py-3 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <span class="small fw-bold text-dark"><i class="fa-solid fa-heart-pulse text-success me-1"></i> Asset Condition Health</span>
            <div class="d-flex flex-wrap gap-3 small">
                <span><span class="badge bg-success me-1">&nbsp;</span>Good: <strong><?php echo (int) ($kpi['cond_good'] ?? 0); ?></strong> (<?php echo $pctGood; ?>%<?php if ($unitGood > 0): ?> · <?php echo asset_qty_fmt($unitGood); ?> pcs<?php endif; ?>)</span>
                <span><span class="badge bg-warning me-1">&nbsp;</span>Needs Repair: <strong><?php echo (int) ($kpi['cond_repair'] ?? 0); ?></strong> (<?php echo $pctRep; ?>%<?php if ($unitRepair > 0): ?> · <?php echo asset_qty_fmt($unitRepair); ?> pcs<?php endif; ?>)</span>
                <span><span class="badge bg-danger me-1">&nbsp;</span>Damaged: <strong><?php echo (int) ($kpi['cond_damaged'] ?? 0); ?></strong> (<?php echo $pctDmg; ?>%<?php if ($unitDamaged > 0): ?> · <?php echo asset_qty_fmt($unitDamaged); ?> pcs<?php endif; ?>)</span>
            </div>
        </div>
        <div class="progress" style="height:10px;border-radius:999px;">
            <div class="progress-bar bg-success" style="width:<?php echo $pctGood; ?>%"></div>
            <div class="progress-bar bg-warning" style="width:<?php echo $pctRep; ?>%"></div>
            <div class="progress-bar bg-danger" style="width:<?php echo $pctDmg; ?>%"></div>
            <div class="progress-bar bg-secondary" style="width:<?php echo $pctDisp; ?>%"></div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Category Breakdown Table -->
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-layer-group text-primary me-1"></i> Category-Wise Asset Portfolio</h6>
        <?php if ($canViewItems): ?>
            <a href="index.php?page=asset_items" class="small text-decoration-none no-print fw-semibold">View Full Register &rarr;</a>
        <?php endif; ?>
    </div>
    <div class="table-responsive mb-4">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13px;">
            <thead class="table-light">
                <tr>
                    <th>Category</th>
                    <th class="text-center">Code</th>
                    <th class="text-end">Records</th>
                    <th class="text-end">Total Qty</th>
                    <th class="text-end">Purchase Value</th>
                    <th class="text-end">Current Value</th>
                    <th style="width:130px;">Portfolio Share</th>
                    <th class="text-center">Good</th>
                    <th class="text-center">Alerts</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sumRec = 0; $sumQty = 0.0; $sumPur = 0.0; $sumCur = 0.0; $sumGood = 0; $sumIss = 0;
                if ($catRows):
                    foreach ($catRows as $cr):
                        $sumRec  += (int) $cr['item_count'];
                        $sumQty  += (float) $cr['total_qty'];
                        $sumPur  += (float) $cr['purchase_val'];
                        $sumCur  += (float) $cr['current_val'];
                        $sumGood += (int) $cr['good_cnt'];
                        $sumIss  += (int) $cr['issue_cnt'];
                        $sharePct = $totalPurVal > 0 ? min(100, round(((float) $cr['purchase_val'] / $totalPurVal) * 100, 1)) : 0;
                        $cIcon = !empty($cr['icon_class']) ? $cr['icon_class'] : 'fa-cube';
                ?>
                    <tr>
                        <td>
                            <a href="index.php?page=asset_items&amp;category_id=<?php echo (int) $cr['id']; ?>" class="fw-semibold text-decoration-none text-dark d-inline-flex align-items-center gap-2">
                                <span class="badge bg-primary-subtle text-primary p-2"><i class="fa-solid <?php echo asset_e($cIcon); ?>"></i></span>
                                <span>
                                    <?php echo asset_e($cr['name']); ?>
                                    <?php if (!empty($cr['name_bn'])): ?>
                                        <span class="d-block text-muted small fw-normal"><?php echo asset_e($cr['name_bn']); ?></span>
                                    <?php endif; ?>
                                </span>
                            </a>
                        </td>
                        <td class="text-center"><span class="badge bg-light text-dark border"><?php echo asset_e($cr['code'] ?: '-'); ?></span></td>
                        <td class="text-end fw-semibold"><?php echo (int) $cr['item_count']; ?></td>
                        <td class="text-end"><?php echo asset_qty_fmt($cr['total_qty']); ?></td>
                        <td class="text-end"><?php echo asset_money($cr['purchase_val']); ?></td>
                        <td class="text-end fw-semibold"><?php echo asset_money($cr['current_val']); ?></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="ast-progress flex-grow-1"><div style="width:<?php echo $sharePct; ?>%;height:100%;background:#1e3a8a;"></div></div>
                                <span class="small text-muted" style="min-width:36px;text-align:right;"><?php echo $sharePct; ?>%</span>
                            </div>
                        </td>
                        <td class="text-center"><span class="badge bg-success-subtle text-success border border-success-subtle"><?php echo (int) $cr['good_cnt']; ?></span></td>
                        <td class="text-center">
                            <?php if ((int) $cr['issue_cnt'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?php echo (int) $cr['issue_cnt']; ?></span>
                            <?php else: ?>
                                <span class="text-muted">0</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="9" class="text-center text-muted py-3">No categories found.</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr class="table-light fw-bold">
                    <td colspan="2">Total (Active Assets)</td>
                    <td class="text-end"><?php echo $sumRec; ?></td>
                    <td class="text-end"><?php echo asset_qty_fmt($sumQty); ?></td>
                    <td class="text-end"><?php echo asset_money($sumPur); ?></td>
                    <td class="text-end"><?php echo asset_money($sumCur); ?></td>
                    <td></td>
                    <td class="text-center"><?php echo $sumGood; ?></td>
                    <td class="text-center"><?php echo $sumIss; ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="row g-3 mb-3">
        <!-- Room / Location Summary -->
        <div class="col-lg-5">
            <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-location-dot text-danger me-1"></i> Room / Location Matrix</h6>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
                    <thead class="table-light">
                        <tr>
                            <th>Location / Room</th>
                            <th class="text-end">Items</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Current Value</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($locRows): foreach ($locRows as $lr): ?>
                            <tr>
                                <td class="fw-semibold">
                                    <a href="index.php?page=asset_items&amp;location=<?php echo urlencode((string) $lr['loc_name']); ?>" class="text-dark text-decoration-none">
                                        <?php echo asset_e($lr['loc_name']); ?>
                                    </a>
                                </td>
                                <td class="text-end"><?php echo (int) $lr['item_count']; ?></td>
                                <td class="text-end"><?php echo asset_qty_fmt($lr['total_qty']); ?></td>
                                <td class="text-end"><?php echo asset_money($lr['current_val']); ?></td>
                                <td class="text-center">
                                    <?php if ((int) $lr['issue_cnt'] > 0): ?>
                                        <span class="badge bg-warning text-dark"><?php echo (int) $lr['issue_cnt']; ?></span>
                                    <?php else: ?>
                                        <span class="text-success small"><i class="fa-solid fa-check"></i></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">No active assets recorded yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Recent Maintenance & Custody Activity -->
        <div class="col-lg-7">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-clock-rotate-left text-warning me-1"></i> Recent Maintenance &amp; Service Logs</h6>
                <?php if ($canViewMaint): ?>
                    <a href="index.php?page=asset_maintenance" class="small text-decoration-none no-print">Manage Logs &rarr;</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive mb-3">
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Asset</th>
                            <th>Type</th>
                            <th>Vendor / Person</th>
                            <th class="text-end">Cost</th>
                            <th>Result</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($recentLogs): foreach ($recentLogs as $lg): ?>
                            <tr>
                                <td class="text-nowrap"><?php echo asset_e($lg['log_date']); ?></td>
                                <td>
                                    <span class="fw-semibold"><?php echo asset_e($lg['asset_name'] ?: ('Asset #' . (int) $lg['asset_id'])); ?></span>
                                    <?php if (!empty($lg['asset_code'])): ?>
                                        <span class="text-muted small ms-1">(<?php echo asset_e($lg['asset_code']); ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo asset_log_type_badge((string) $lg['log_type']); ?></td>
                                <td><?php echo asset_e($lg['vendor_or_person'] ?: '-'); ?></td>
                                <td class="text-end"><?php echo asset_money($lg['cost']); ?></td>
                                <td><?php echo !empty($lg['new_condition']) ? asset_condition_badge((string) $lg['new_condition']) : '<span class="text-muted">-</span>'; ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">No maintenance or inspection logs yet.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($recentTransfers): ?>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-people-arrows text-info me-1"></i> Recent Custody &amp; Room Transfers</h6>
                    <?php if ($canViewTransfers): ?>
                        <a href="index.php?page=asset_transfers" class="small text-decoration-none no-print">View All &rarr;</a>
                    <?php endif; ?>
                </div>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12px;">
                        <thead class="table-light">
                            <tr><th>Date</th><th>Asset</th><th>Type</th><th>Movement</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentTransfers as $tr): ?>
                                <tr>
                                    <td class="text-nowrap"><?php echo asset_e($tr['transfer_date']); ?></td>
                                    <td class="fw-semibold"><?php echo asset_e(($tr['asset_code'] ? $tr['asset_code'] . ' — ' : '') . ($tr['asset_name'] ?: 'Asset')); ?></td>
                                    <td><?php echo asset_transfer_type_badge((string) $tr['transfer_type']); ?></td>
                                    <td class="small">
                                        <?php echo asset_e(($tr['from_location'] ?: 'Store') . ' (' . ($tr['from_custodian'] ?: 'Unassigned') . ')'); ?>
                                        &rarr;
                                        <strong><?php echo asset_e(($tr['to_location'] ?: 'Store') . ' (' . ($tr['to_custodian'] ?: 'Unassigned') . ')'); ?></strong>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($recentAssets): ?>
    <div class="d-flex justify-content-between align-items-center mb-2 mt-2">
        <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-clock text-primary me-1"></i> Recently Registered Assets</h6>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr>
                    <th>Code</th>
                    <th>Asset Name</th>
                    <th>Category</th>
                    <th class="text-end">Qty</th>
                    <th>Location</th>
                    <th class="text-end">Total Cost</th>
                    <th class="text-center">Condition</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recentAssets as $ra): ?>
                    <tr>
                        <td class="fw-semibold"><?php echo asset_e($ra['asset_code']); ?></td>
                        <td class="fw-semibold"><?php echo asset_e($ra['name']); ?></td>
                        <td><?php echo asset_e($ra['category_name'] ?: '-'); ?></td>
                        <td class="text-end"><?php echo asset_qty_fmt($ra['quantity']) . ' ' . asset_e($ra['unit']); ?></td>
                        <td><?php echo asset_e($ra['location'] ?: '-'); ?></td>
                        <td class="text-end fw-semibold"><?php echo asset_money($ra['total_cost']); ?></td>
                        <td class="text-center"><?php echo asset_condition_badge((string) $ra['condition_status']); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php echo asset_print_signature_bar(); ?>
</div>
