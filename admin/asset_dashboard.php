<?php
// admin/asset_dashboard.php - Asset Management > Dashboard
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$bid = function_exists('branch_current_id') ? branch_current_id() : null;
$branchName = function_exists('branch_current_name') ? branch_current_name($pdo) : 'All Branch';

// Base scope for asset_items
$wItem = [];
$pItem = [];
branch_apply_filter($wItem, $pItem, 'i.branch_id');
$whereActiveItem = array_merge($wItem, ["i.status = 'Active'"]);
$sqlActiveWhere = ' WHERE ' . implode(' AND ', $whereActiveItem);
$sqlAllWhere    = $wItem ? (' WHERE ' . implode(' AND ', $wItem)) : '';

// KPI totals
$stKpi = $pdo->prepare(
    "SELECT
        COUNT(*) AS active_records,
        COALESCE(SUM(i.quantity), 0) AS total_qty,
        COALESCE(SUM(i.total_cost), 0) AS total_purchase,
        COALESCE(SUM(i.current_value), 0) AS total_current,
        SUM(CASE WHEN i.condition_status = 'Good' THEN 1 ELSE 0 END) AS cond_good,
        SUM(CASE WHEN i.condition_status = 'Needs Repair' THEN 1 ELSE 0 END) AS cond_repair,
        SUM(CASE WHEN i.condition_status = 'Damaged' THEN 1 ELSE 0 END) AS cond_damaged
     FROM asset_items i $sqlActiveWhere"
);
$stKpi->execute($pItem);
$kpi = $stKpi->fetch(PDO::FETCH_ASSOC) ?: [];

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

// Unit / Category highlights (Rooms, Land, IT/Computers, Furniture)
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

// Category Breakdown
$catJoinFilter = "i.category_id = c.id AND i.status = 'Active'";
$catParams = [];
$wCatItem = [];
branch_apply_filter($wCatItem, $catParams, 'i.branch_id');
if ($wCatItem) {
    $catJoinFilter .= ' AND ' . implode(' AND ', $wCatItem);
}
$stCat = $pdo->prepare(
    "SELECT c.id, c.name, c.name_bn, c.code, c.status,
            COUNT(i.id) AS item_count,
            COALESCE(SUM(i.quantity), 0) AS total_qty,
            COALESCE(SUM(i.total_cost), 0) AS purchase_val,
            COALESCE(SUM(i.current_value), 0) AS current_val,
            SUM(CASE WHEN i.condition_status = 'Good' THEN 1 ELSE 0 END) AS good_cnt,
            SUM(CASE WHEN i.condition_status IN ('Needs Repair','Damaged') THEN 1 ELSE 0 END) AS issue_cnt,
            SUM(CASE WHEN i.condition_status = 'Disposed' THEN 1 ELSE 0 END) AS disposed_cnt
     FROM asset_categories c
     LEFT JOIN asset_items i ON ($catJoinFilter)
     GROUP BY c.id, c.name, c.name_bn, c.code, c.status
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
     LIMIT 12"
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
     LIMIT 10"
);
$stRec->execute($pLog);
$recentLogs = $stRec->fetchAll(PDO::FETCH_ASSOC);

$canViewItems = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_items');
$canAddItems  = $canViewItems && (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_items', 'add'));
$canViewCats  = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_categories');
$canViewMaint = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_maintenance');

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
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_dashboard', $branchName); ?>

<?php if ($expiringAssets): ?>
<div class="alert alert-warning py-2 px-3 small no-print mb-3">
    <i class="fa-solid fa-clock me-1"></i>
    <strong>আগামী ৩০ দিনে ওয়ারেন্টি শেষ হচ্ছে (<?php echo count($expiringAssets); ?>টি সম্পদ):</strong>
    <?php foreach ($expiringAssets as $idxExp => $ea): ?>
        <?php echo $idxExp > 0 ? ' · ' : ' '; ?>
        <a href="index.php?page=asset_items&amp;view=edit&amp;id=<?php echo (int) $ea['id']; ?>" class="fw-semibold text-dark text-decoration-underline">
            <?php echo asset_e($ea['asset_code'] . ' ' . $ea['name']); ?>
        </a>
        (<?php echo asset_e($ea['warranty_expiry']); ?>)
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card-custom mb-3">
    <?php echo tprint_header_html($pdo, 'Asset Management Summary', 'Scope: ' . $branchName . ' | Active Assets: ' . (int) ($kpi['active_records'] ?? 0)); ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark d-print-none">
                <i class="fa-solid fa-boxes-stacked text-primary me-2"></i>Asset Management &raquo; Dashboard
            </h4>
            <p class="text-muted mb-0 no-print" style="font-size:13px;">
                স্কুলের জমি, ভবন, শ্রেণিকক্ষ, আসবাবপত্র, আইটি ও অন্যান্য স্থায়ী সম্পদের সারসংক্ষেপ (<span class="fw-semibold"><?php echo asset_e($branchName); ?></span>)।
            </p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap no-print">
            <?php if ($canAddItems): ?>
                <a href="index.php?page=asset_items&amp;view=add" class="btn btn-sm btn-success fw-semibold">
                    <i class="fa-solid fa-plus me-1"></i> Add Asset
                </a>
            <?php endif; ?>
            <?php if ($canViewItems): ?>
                <a href="index.php?page=asset_items" class="btn btn-sm btn-outline-primary fw-semibold">
                    <i class="fa-solid fa-list-check me-1"></i> Asset Register
                </a>
            <?php endif; ?>
            <?php if ($canViewCats): ?>
                <a href="index.php?page=asset_categories" class="btn btn-sm btn-outline-secondary fw-semibold">
                    <i class="fa-solid fa-tags me-1"></i> Categories
                </a>
            <?php endif; ?>
            <?php if ($canViewMaint): ?>
                <a href="index.php?page=asset_maintenance" class="btn btn-sm btn-outline-warning text-dark fw-semibold">
                    <i class="fa-solid fa-screwdriver-wrench me-1"></i> Maintenance
                </a>
            <?php endif; ?>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4 col-xl">
            <div class="border rounded-3 p-3 h-100 bg-light">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold">Total Asset Records</div>
                        <div class="fs-4 fw-bold text-primary mt-1"><?php echo (int) ($kpi['active_records'] ?? 0); ?></div>
                    </div>
                    <span class="badge bg-primary bg-opacity-10 text-primary p-2"><i class="fa-solid fa-cubes"></i></span>
                </div>
                <div class="small text-muted mt-2">
                    Good: <strong class="text-success"><?php echo (int) ($kpi['cond_good'] ?? 0); ?></strong>
                    &bull; Alert: <strong class="text-warning"><?php echo (int) (($kpi['cond_repair'] ?? 0) + ($kpi['cond_damaged'] ?? 0)); ?></strong>
                    <?php if ($archivedCount > 0): ?>
                        &bull; Archived: <?php echo $archivedCount; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl">
            <div class="border rounded-3 p-3 h-100 bg-light">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold">Quantity &amp; Land Summary</div>
                        <div class="fs-4 fw-bold text-dark mt-1"><?php echo asset_qty_fmt($kpi['total_qty'] ?? 0); ?> <span class="fs-6 fw-normal text-muted">units</span></div>
                    </div>
                    <span class="badge bg-info bg-opacity-10 text-info p-2"><i class="fa-solid fa-school"></i></span>
                </div>
                <div class="small text-muted mt-2" style="line-height:1.35;">
                    Rooms: <strong><?php echo asset_qty_fmt($hl['total_rooms'] ?? 0); ?></strong>
                    &bull; IT: <strong><?php echo asset_qty_fmt($hl['it_qty'] ?? 0); ?></strong>
                    &bull; Furniture: <strong><?php echo asset_qty_fmt($hl['furniture_qty'] ?? 0); ?></strong><br>
                    Land: <strong><?php echo asset_qty_fmt($hl['land_decimal'] ?? 0); ?></strong> শতক
                    <?php if ((float) ($hl['land_katha'] ?? 0) > 0): ?>/ <?php echo asset_qty_fmt($hl['land_katha']); ?> কাঠা<?php endif; ?>
                    <?php if ((float) ($hl['area_sqft'] ?? 0) > 0): ?>/ <?php echo asset_qty_fmt($hl['area_sqft']); ?> Sq.Ft<?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-6 col-md-4 col-xl">
            <div class="border rounded-3 p-3 h-100 bg-light">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold">Total Purchase Value</div>
                        <div class="fs-4 fw-bold text-success mt-1"><?php echo asset_money($kpi['total_purchase'] ?? 0); ?></div>
                    </div>
                    <span class="badge bg-success bg-opacity-10 text-success p-2"><i class="fa-solid fa-sack-dollar"></i></span>
                </div>
                <div class="small text-muted mt-2">Original acquisition cost (Active)</div>
            </div>
        </div>

        <div class="col-6 col-md-6 col-xl">
            <div class="border rounded-3 p-3 h-100 bg-light">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold">Current Estimated Value</div>
                        <div class="fs-4 fw-bold text-indigo mt-1" style="color:#4338ca;"><?php echo asset_money($kpi['total_current'] ?? 0); ?></div>
                    </div>
                    <span class="badge bg-primary bg-opacity-10 text-primary p-2"><i class="fa-solid fa-chart-line"></i></span>
                </div>
                <div class="small text-muted mt-2">Present valuation across categories</div>
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl">
            <div class="border rounded-3 p-3 h-100 bg-light">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="text-muted small fw-semibold">Maintenance Spent</div>
                        <div class="fs-4 fw-bold text-danger mt-1"><?php echo asset_money($maintKpi['total_spent'] ?? 0); ?></div>
                    </div>
                    <span class="badge bg-danger bg-opacity-10 text-danger p-2"><i class="fa-solid fa-wrench"></i></span>
                </div>
                <div class="small text-muted mt-2">Across <strong><?php echo (int) ($maintKpi['log_count'] ?? 0); ?></strong> service/repair log(s)</div>
            </div>
        </div>
    </div>

    <!-- Category Breakdown Table -->
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-layer-group text-primary me-1"></i> Category-Wise Asset Breakdown</h6>
        <?php if ($canViewItems): ?>
            <a href="index.php?page=asset_items" class="small text-decoration-none no-print">View Full Register &rarr;</a>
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
                    <th class="text-center">Good</th>
                    <th class="text-center">Needs Repair / Damaged</th>
                    <th class="text-center">Disposed</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $sumRec = 0; $sumQty = 0.0; $sumPur = 0.0; $sumCur = 0.0; $sumGood = 0; $sumIss = 0; $sumDisp = 0;
                if ($catRows):
                    foreach ($catRows as $cr):
                        $sumRec  += (int) $cr['item_count'];
                        $sumQty  += (float) $cr['total_qty'];
                        $sumPur  += (float) $cr['purchase_val'];
                        $sumCur  += (float) $cr['current_val'];
                        $sumGood += (int) $cr['good_cnt'];
                        $sumIss  += (int) $cr['issue_cnt'];
                        $sumDisp += (int) $cr['disposed_cnt'];
                ?>
                    <tr>
                        <td>
                            <a href="index.php?page=asset_items&amp;category_id=<?php echo (int) $cr['id']; ?>" class="fw-semibold text-decoration-none text-dark">
                                <?php echo asset_e($cr['name']); ?>
                            </a>
                            <?php if (!empty($cr['name_bn'])): ?>
                                <div class="text-muted small"><?php echo asset_e($cr['name_bn']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><span class="badge bg-light text-dark border"><?php echo asset_e($cr['code'] ?: '-'); ?></span></td>
                        <td class="text-end fw-semibold"><?php echo (int) $cr['item_count']; ?></td>
                        <td class="text-end"><?php echo asset_qty_fmt($cr['total_qty']); ?></td>
                        <td class="text-end"><?php echo asset_money($cr['purchase_val']); ?></td>
                        <td class="text-end fw-semibold"><?php echo asset_money($cr['current_val']); ?></td>
                        <td class="text-center"><span class="badge bg-success"><?php echo (int) $cr['good_cnt']; ?></span></td>
                        <td class="text-center">
                            <?php if ((int) $cr['issue_cnt'] > 0): ?>
                                <span class="badge bg-warning text-dark"><?php echo (int) $cr['issue_cnt']; ?></span>
                            <?php else: ?>
                                <span class="text-muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?php echo (int) $cr['disposed_cnt']; ?></td>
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
                    <td class="text-center"><?php echo $sumGood; ?></td>
                    <td class="text-center"><?php echo $sumIss; ?></td>
                    <td class="text-center"><?php echo $sumDisp; ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="row g-3">
        <!-- Room / Location Summary -->
        <div class="col-lg-5">
            <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-location-dot text-danger me-1"></i> Room / Location Summary</h6>
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
                    <thead class="table-light">
                        <tr>
                            <th>Location / Room</th>
                            <th class="text-end">Items</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Current Value</th>
                            <th class="text-center">Alerts</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($locRows): foreach ($locRows as $lr): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo asset_e($lr['loc_name']); ?></td>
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

        <!-- Recent Maintenance Logs -->
        <div class="col-lg-7">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-clock-rotate-left text-warning me-1"></i> Recent Maintenance &amp; Inspection Logs</h6>
                <?php if ($canViewMaint): ?>
                    <a href="index.php?page=asset_maintenance" class="small text-decoration-none no-print">Manage Logs &rarr;</a>
                <?php endif; ?>
            </div>
            <div class="table-responsive">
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
                                        <div class="text-muted small"><?php echo asset_e($lg['asset_code']); ?></div>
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
        </div>
    </div>

    <?php echo asset_print_signature_bar(); ?>
</div>
