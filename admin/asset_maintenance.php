<?php
// admin/asset_maintenance.php - Asset Management > Maintenance, Repair, Inspection & Disposal
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$am_msg = $_SESSION['am_msg'] ?? '';
$am_err = $_SESSION['am_err'] ?? '';
unset($_SESSION['am_msg'], $_SESSION['am_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_maintenance', 'add');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_maintenance', 'delete');

// Load scoped assets for dropdown & filter
$wAssets = [];
$pAssets = [];
branch_apply_filter($wAssets, $pAssets, 'branch_id');
$stAssets = $pdo->prepare(
    "SELECT id, branch_id, asset_code, name, quantity, unit, unit_cost, total_cost, current_value, condition_status, status
     FROM asset_items" . ($wAssets ? ' WHERE ' . implode(' AND ', $wAssets) : '') . "
     ORDER BY status = 'Active' DESC, name ASC"
);
$stAssets->execute($pAssets);
$assetsList = $stAssets->fetchAll(PDO::FETCH_ASSOC);

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['am_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=asset_maintenance');
        exit();
    }

    if (isset($_POST['add_log'])) {
        if (!$canAdd) {
            $_SESSION['am_err'] = 'আপনার মেইনটেন্যান্স লগ যোগ করার অনুমতি নেই।';
            header('Location: index.php?page=asset_maintenance');
            exit();
        }

        $assetId     = (int) ($_POST['asset_id'] ?? 0);
        $logType     = (string) ($_POST['log_type'] ?? 'Maintenance');
        $logDate     = trim((string) ($_POST['log_date'] ?? date('Y-m-d')));
        $nextService = trim((string) ($_POST['next_service_date'] ?? ''));
        $cost        = max(0.0, round((float) ($_POST['cost'] ?? 0), 2));
        $vendor      = trim((string) ($_POST['vendor_or_person'] ?? ''));
        $details     = trim((string) ($_POST['details'] ?? ''));
        $newCond     = trim((string) ($_POST['new_condition'] ?? ''));
        $disposalQty = max(0.0, (float) ($_POST['disposal_qty'] ?? 0));

        if (!in_array($logType, asset_log_types(), true)) {
            $logType = 'Maintenance';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) {
            $logDate = date('Y-m-d');
        }
        if ($nextService !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $nextService)) {
            $nextService = '';
        }
        if ($newCond !== '' && !in_array($newCond, asset_conditions(), true)) {
            $newCond = '';
        }

        $asset = asset_scoped_item($pdo, $assetId);
        if (!$asset) {
            $_SESSION['am_err'] = 'সঠিক Asset নির্বাচন করুন।';
            header('Location: index.php?page=asset_maintenance');
            exit();
        }

        $vendor  = $vendor !== '' ? mb_substr($vendor, 0, 120) : null;
        $details = $details !== '' ? $details : null;
        $actor   = (string) ($_SESSION['admin_user'] ?? 'Admin');

        try {
            $pdo->beginTransaction();

            $curQty = (float) $asset['quantity'];
            $recordedCond = $newCond !== '' ? $newCond : null;

            if ($logType === 'Disposal') {
                $nextService = '';
                if ($disposalQty > 0 && $disposalQty < $curQty) {
                    $newQty = round($curQty - $disposalQty, 2);
                    $ratio = $curQty > 0 ? ($newQty / $curQty) : 0;
                    $newTotalCost = (float) $asset['unit_cost'] > 0
                        ? round($newQty * (float) $asset['unit_cost'], 2)
                        : round((float) $asset['total_cost'] * $ratio, 2);
                    $newCurrentVal = round((float) $asset['current_value'] * $ratio, 2);

                    $updSql = "UPDATE asset_items SET quantity = ?, total_cost = ?, current_value = ?";
                    $updParams = [$newQty, $newTotalCost, $newCurrentVal];
                    if ($newCond !== '') {
                        $updSql .= ", condition_status = ?";
                        $updParams[] = $newCond;
                    }
                    $updSql .= " WHERE id = ?";
                    $updParams[] = $assetId;
                    $pdo->prepare($updSql)->execute($updParams);

                    $dispNote = 'Partial disposal: ' . asset_qty_fmt($disposalQty) . ' ' . $asset['unit'] . ' disposed.';
                    $details = $details ? ($dispNote . ' ' . $details) : $dispNote;
                } else {
                    $recordedCond = 'Disposed';
                    $pdo->prepare(
                        "UPDATE asset_items SET condition_status = 'Disposed', status = 'Archived', current_value = 0 WHERE id = ?"
                    )->execute([$assetId]);
                }
            } elseif ($newCond !== '') {
                if ($newCond === 'Disposed') {
                    $pdo->prepare(
                        "UPDATE asset_items SET condition_status = 'Disposed', status = 'Archived', current_value = 0 WHERE id = ?"
                    )->execute([$assetId]);
                } else {
                    $pdo->prepare("UPDATE asset_items SET condition_status = ? WHERE id = ?")
                        ->execute([$newCond, $assetId]);
                }
            }

            $logBranchId = $asset['branch_id'] ?? branch_id_for_insert();
            $pdo->prepare(
                "INSERT INTO asset_maintenance_logs
                 (branch_id, asset_id, log_type, log_date, next_service_date, cost, vendor_or_person, details, new_condition, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $logBranchId, $assetId, $logType, $logDate, ($nextService !== '' ? $nextService : null), $cost, $vendor, $details, $recordedCond, $actor
            ]);

            $pdo->commit();

            if (function_exists('sec_log_activity')) {
                sec_log_activity(
                    $pdo,
                    'Assets',
                    'Create',
                    "Asset {$logType} লগ যোগ করা হয়েছে: {$asset['asset_code']} ({$asset['name']}), খরচ: ৳{$cost}"
                );
            }
            $_SESSION['am_msg'] = "{$logType} লগ সংরক্ষণ করা হয়েছে ({$asset['asset_code']})।";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Asset maintenance log error: ' . $e->getMessage());
            $_SESSION['am_err'] = 'লগ সংরক্ষণ করতে সমস্যা হয়েছে।';
        }

        header('Location: index.php?page=asset_maintenance' . ($assetId > 0 ? '&asset_id=' . $assetId : ''));
        exit();
    } elseif (isset($_POST['delete_log'])) {
        if (!$canDelete) {
            $_SESSION['am_err'] = 'আপনার মেইনটেন্যান্স লগ মুছে ফেলার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $log = asset_scoped_log($pdo, $id);
            if (!$log) {
                $_SESSION['am_err'] = 'লগ রেকর্ড পাওয়া যায়নি।';
            } else {
                $pdo->prepare("DELETE FROM asset_maintenance_logs WHERE id = ?")->execute([$id]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Delete', "Asset Maintenance লগ মুছে ফেলা হয়েছে: {$log['log_type']} ({$log['asset_code']})");
                }
                $_SESSION['am_msg'] = 'লগ রেকর্ড মুছে ফেলা হয়েছে।';
            }
        }
        header('Location: index.php?page=asset_maintenance');
        exit();
    }
}

// Filters
$fAssetId  = (int) ($_GET['asset_id'] ?? 0);
$fLogType  = trim((string) ($_GET['log_type'] ?? ''));
$fFromDate = trim((string) ($_GET['from_date'] ?? ''));
$fToDate   = trim((string) ($_GET['to_date'] ?? ''));
$fQuery    = trim((string) ($_GET['q'] ?? ''));

$wLog = [];
$pLog = [];
branch_apply_filter($wLog, $pLog, 'l.branch_id');

if ($fAssetId > 0) {
    $wLog[]   = 'l.asset_id = ?';
    $pLog[]   = $fAssetId;
}
if ($fLogType !== '' && in_array($fLogType, asset_log_types(), true)) {
    $wLog[]   = 'l.log_type = ?';
    $pLog[]   = $fLogType;
}
if ($fFromDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fFromDate)) {
    $wLog[]   = 'l.log_date >= ?';
    $pLog[]   = $fFromDate;
}
if ($fToDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fToDate)) {
    $wLog[]   = 'l.log_date <= ?';
    $pLog[]   = $fToDate;
}
if ($fQuery !== '') {
    $like = '%' . $fQuery . '%';
    $wLog[] = '(i.asset_code LIKE ? OR i.name LIKE ? OR l.vendor_or_person LIKE ? OR l.details LIKE ?)';
    array_push($pLog, $like, $like, $like, $like);
}

$logWhereSql = $wLog ? (' WHERE ' . implode(' AND ', $wLog)) : '';

$stLogs = $pdo->prepare(
    "SELECT l.*, i.asset_code, i.name AS asset_name, i.location AS asset_location, c.name AS category_name
     FROM asset_maintenance_logs l
     LEFT JOIN asset_items i ON i.id = l.asset_id
     LEFT JOIN asset_categories c ON c.id = i.category_id
     $logWhereSql
     ORDER BY l.log_date DESC, l.id DESC"
);
$stLogs->execute($pLog);
$logs = $stLogs->fetchAll(PDO::FETCH_ASSOC);

// Export CSV
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csvRows = [];
    foreach ($logs as $lg) {
        $csvRows[] = [
            $lg['log_date'],
            $lg['next_service_date'] ?? '',
            $lg['asset_code'] ?? '',
            $lg['asset_name'] ?? ('Asset #' . (int) $lg['asset_id']),
            $lg['category_name'] ?? '',
            $lg['log_type'],
            $lg['vendor_or_person'] ?? '',
            number_format((float) $lg['cost'], 2, '.', ''),
            $lg['new_condition'] ?? '',
            $lg['details'] ?? '',
            $lg['created_by'] ?? '',
        ];
    }
    asset_export_csv(
        'asset_maintenance_' . date('Y-m-d') . '.csv',
        ['Date', 'Next Service', 'Asset Code', 'Asset Name', 'Category', 'Type', 'Vendor / Person', 'Cost', 'New Condition', 'Details', 'Logged By'],
        $csvRows
    );
}

// Upcoming Scheduled Services
$upcomingDue = [];
try {
    $wUp = ["l.next_service_date IS NOT NULL", "l.next_service_date <= DATE_ADD(CURDATE(), INTERVAL 14 DAY)", "i.status = 'Active'"];
    $pUp = [];
    branch_apply_filter($wUp, $pUp, 'l.branch_id');
    $stUp = $pdo->prepare(
        "SELECT l.asset_id, MAX(l.next_service_date) AS next_date, i.asset_code, i.name
         FROM asset_maintenance_logs l
         INNER JOIN asset_items i ON i.id = l.asset_id
         WHERE " . implode(' AND ', $wUp) . "
         GROUP BY l.asset_id, i.asset_code, i.name
         ORDER BY next_date ASC LIMIT 6"
    );
    $stUp->execute($pUp);
    $upcomingDue = $stUp->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$totalSpend = 0.0;
$typeCounts = ['Maintenance' => 0, 'Repair' => 0, 'Inspection' => 0, 'Disposal' => 0];
$typeSpend  = ['Maintenance' => 0.0, 'Repair' => 0.0, 'Inspection' => 0.0, 'Disposal' => 0.0];
foreach ($logs as $lg) {
    $totalSpend += (float) $lg['cost'];
    $t = (string) $lg['log_type'];
    if (isset($typeCounts[$t])) {
        $typeCounts[$t]++;
        $typeSpend[$t] += (float) $lg['cost'];
    }
}

$printSubParts = [];
if ($fLogType !== '') { $printSubParts[] = 'Type: ' . $fLogType; }
if ($fFromDate !== '' || $fToDate !== '') { $printSubParts[] = 'Period: ' . ($fFromDate ?: 'Start') . ' to ' . ($fToDate ?: 'Today'); }
$printSubtitle = ($printSubParts ? implode(' | ', $printSubParts) : 'All Maintenance & Inspection Logs') . ' | Total Spend: ' . asset_money($totalSpend);

$exportQuery = http_build_query(array_filter([
    'page'      => 'asset_maintenance',
    'asset_id'  => $fAssetId ?: null,
    'log_type'  => $fLogType ?: null,
    'from_date' => $fFromDate ?: null,
    'to_date'   => $fToDate ?: null,
    'q'         => $fQuery ?: null,
    'export'    => 'csv',
]));
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_maintenance', $branchDisplay); ?>

<?php if ($upcomingDue): ?>
<div class="alert alert-info py-2 px-3 small no-print mb-3">
    <i class="fa-solid fa-calendar-check me-1"></i>
    <strong>আসন্ন / মেয়াদোত্তীর্ণ নির্ধারিত সার্ভিসিং (<?php echo count($upcomingDue); ?>টি):</strong>
    <?php foreach ($upcomingDue as $idxU => $ud): ?>
        <?php echo $idxU > 0 ? ' · ' : ' '; ?>
        <a href="index.php?page=asset_maintenance&amp;asset_id=<?php echo (int) $ud['asset_id']; ?>" class="fw-semibold text-dark text-decoration-underline">
            <?php echo asset_e($ud['asset_code'] . ' ' . $ud['name']); ?>
        </a>
        (<?php echo asset_e($ud['next_date']); ?>)
    <?php endforeach; ?>
</div>
<?php endif; ?>

<div class="card-custom mb-3 no-print">
    <?php if ($am_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($am_msg); ?></div><?php endif; ?>
    <?php if ($am_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($am_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-screwdriver-wrench text-primary me-2"></i>Maintenance, Repair &amp; Disposal</h5>
            <p class="text-muted mb-0" style="font-size:13px;">সম্পদের মেরামত, রক্ষণাবেক্ষণ শিডিউল, পরিদর্শন ও বাতিল (Disposal) লগ সংরক্ষণ করুন।</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="index.php?<?php echo asset_e($exportQuery); ?>" class="btn btn-sm btn-outline-success fw-semibold">
                <i class="fa-solid fa-file-csv me-1"></i> Export CSV
            </a>
            <a href="index.php?page=asset_items" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-boxes-stacked me-1"></i> Asset Register
            </a>
        </div>
    </div>

    <!-- Summary Strip -->
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Total Spend (Filtered)</div>
                <div class="fs-5 fw-bold text-danger mt-1"><?php echo asset_money($totalSpend); ?></div>
                <div class="small text-muted"><?php echo count($logs); ?> log(s)</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Repair Spend</div>
                <div class="fs-5 fw-bold text-dark mt-1"><?php echo asset_money($typeSpend['Repair']); ?></div>
                <div class="small text-muted"><?php echo $typeCounts['Repair']; ?> repair(s)</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Maintenance Spend</div>
                <div class="fs-5 fw-bold text-dark mt-1"><?php echo asset_money($typeSpend['Maintenance']); ?></div>
                <div class="small text-muted"><?php echo $typeCounts['Maintenance']; ?> maintenance</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Inspections / Disposals</div>
                <div class="fs-5 fw-bold text-primary mt-1"><?php echo $typeCounts['Inspection']; ?> / <?php echo $typeCounts['Disposal']; ?></div>
                <div class="small text-muted">Inspection / Disposal</div>
            </div>
        </div>
    </div>

    <?php if ($canAdd): ?>
        <div class="border rounded-3 p-3 bg-light mb-3">
            <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> Record Maintenance / Repair / Inspection / Disposal</h6>
            <form method="POST" action="index.php?page=asset_maintenance" class="row g-2">
                <?php echo csrf_field(); ?>

                <div class="col-md-4">
                    <label class="form-label small fw-bold mb-1">Select Asset <span class="text-danger">*</span></label>
                    <select name="asset_id" id="amAssetSelect" class="form-select form-select-sm" required>
                        <option value="">-- Choose Asset --</option>
                        <?php foreach ($assetsList as $as): ?>
                            <option value="<?php echo (int) $as['id']; ?>"
                                    data-qty="<?php echo asset_e($as['quantity']); ?>"
                                    data-unit="<?php echo asset_e($as['unit']); ?>"
                                    <?php echo $fAssetId === (int) $as['id'] ? 'selected' : ''; ?>>
                                <?php echo asset_e($as['asset_code'] . ' — ' . $as['name'] . ' (' . asset_qty_fmt($as['quantity']) . ' ' . $as['unit'] . ', ' . $as['condition_status'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Log Type <span class="text-danger">*</span></label>
                    <select name="log_type" id="amLogType" class="form-select form-select-sm" required>
                        <?php foreach (asset_log_types() as $lt): ?>
                            <option value="<?php echo asset_e($lt); ?>"><?php echo asset_e($lt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Service Date <span class="text-danger">*</span></label>
                    <input type="date" name="log_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Next Service Due</label>
                    <input type="date" name="next_service_date" class="form-control form-control-sm">
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Cost (৳)</label>
                    <input type="number" step="0.01" min="0" name="cost" class="form-control form-control-sm" value="0">
                </div>

                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Update Condition</label>
                    <select name="new_condition" id="amNewCond" class="form-select form-select-sm">
                        <option value="">(Keep Unchanged)</option>
                        <?php foreach (asset_conditions() as $cond): ?>
                            <option value="<?php echo asset_e($cond); ?>"><?php echo asset_e($cond); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2 d-none" id="amDisposalQtyWrap">
                    <label class="form-label small fw-bold mb-1">Disposed Qty</label>
                    <input type="number" step="0.01" min="0" name="disposal_qty" id="amDisposalQty" class="form-control form-control-sm" placeholder="All if blank/0">
                    <div class="text-muted" style="font-size:11px;" id="amDisposalHint">Blank/0 = Full Disposal</div>
                </div>

                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Vendor / Technician</label>
                    <input type="text" name="vendor_or_person" class="form-control form-control-sm" maxlength="120" placeholder="Technician, Workshop, or Committee">
                </div>

                <div class="col-md-5">
                    <label class="form-label small fw-bold mb-1">Details / Work Done</label>
                    <input type="text" name="details" class="form-control form-control-sm" placeholder="Parts replaced, inspection notes, disposal reason...">
                </div>

                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" name="add_log" class="btn btn-sm btn-primary fw-bold w-100" style="background-color:#1e3a8a;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Log
                    </button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <!-- Filter History -->
    <form method="GET" action="index.php" class="row g-2">
        <input type="hidden" name="page" value="asset_maintenance">
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Asset</label>
            <select name="asset_id" class="form-select form-select-sm">
                <option value="0">All Assets</option>
                <?php foreach ($assetsList as $as): ?>
                    <option value="<?php echo (int) $as['id']; ?>" <?php echo $fAssetId === (int) $as['id'] ? 'selected' : ''; ?>>
                        <?php echo asset_e($as['asset_code'] . ' — ' . $as['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Log Type</label>
            <select name="log_type" class="form-select form-select-sm">
                <option value="">All Types</option>
                <?php foreach (asset_log_types() as $lt): ?>
                    <option value="<?php echo asset_e($lt); ?>" <?php echo $fLogType === $lt ? 'selected' : ''; ?>><?php echo asset_e($lt); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">From Date</label>
            <input type="date" name="from_date" class="form-control form-control-sm" value="<?php echo asset_e($fFromDate); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">To Date</label>
            <input type="date" name="to_date" class="form-control form-control-sm" value="<?php echo asset_e($fToDate); ?>">
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Keyword</label>
            <input type="text" name="q" class="form-control form-control-sm" value="<?php echo asset_e($fQuery); ?>" placeholder="Vendor, details...">
        </div>
        <div class="col-md-1 d-flex align-items-end gap-1">
            <button type="submit" class="btn btn-sm btn-primary w-100" title="Filter"><i class="fa-solid fa-filter"></i></button>
            <a href="index.php?page=asset_maintenance" class="btn btn-sm btn-outline-secondary" title="Reset"><i class="fa-solid fa-rotate-left"></i></a>
        </div>
    </form>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Asset Maintenance & Inspection Report', $printSubtitle); ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h6 class="fw-bold mb-0 text-dark d-print-none"><i class="fa-solid fa-list text-primary me-1"></i> Maintenance &amp; Inspection History (<?php echo count($logs); ?>)</h6>
        <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr>
                    <th style="width:40px;">#</th>
                    <th>Date / Next Due</th>
                    <th>Asset</th>
                    <th>Category</th>
                    <th>Type</th>
                    <th>Vendor / Person</th>
                    <th>Details</th>
                    <th class="text-end">Cost (৳)</th>
                    <th class="text-center">Updated Condition</th>
                    <th>Logged By</th>
                    <th class="text-center no-print" style="width:70px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($logs): foreach ($logs as $idx => $lg): ?>
                    <tr>
                        <td><?php echo $idx + 1; ?></td>
                        <td class="text-nowrap">
                            <div><?php echo asset_e($lg['log_date']); ?></div>
                            <?php if (!empty($lg['next_service_date'])): ?>
                                <div class="text-primary small">Next: <?php echo asset_e($lg['next_service_date']); ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-semibold"><?php echo asset_e($lg['asset_name'] ?: ('Asset #' . (int) $lg['asset_id'])); ?></div>
                            <div class="text-muted small">
                                <?php echo asset_e($lg['asset_code'] ?: ''); ?>
                                <?php if (!empty($lg['asset_location'])): ?> &bull; <?php echo asset_e($lg['asset_location']); ?><?php endif; ?>
                            </div>
                        </td>
                        <td><?php echo asset_e($lg['category_name'] ?: '-'); ?></td>
                        <td><?php echo asset_log_type_badge((string) $lg['log_type']); ?></td>
                        <td><?php echo asset_e($lg['vendor_or_person'] ?: '-'); ?></td>
                        <td><?php echo asset_e($lg['details'] ?: '-'); ?></td>
                        <td class="text-end fw-semibold text-nowrap"><?php echo asset_money($lg['cost']); ?></td>
                        <td class="text-center"><?php echo !empty($lg['new_condition']) ? asset_condition_badge((string) $lg['new_condition']) : '<span class="text-muted">-</span>'; ?></td>
                        <td><?php echo asset_e($lg['created_by'] ?: '-'); ?></td>
                        <td class="text-center no-print">
                            <?php if ($canDelete): ?>
                                <form method="POST" action="index.php?page=asset_maintenance" class="d-inline" onsubmit="return confirm('এই লগটি মুছে ফেলতে চান?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $lg['id']; ?>">
                                    <button type="submit" name="delete_log" class="btn btn-sm btn-outline-danger" title="Delete Log">
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="11" class="text-center text-muted py-4">কোনো Maintenance লগ পাওয়া যায়নি।</td></tr>
                <?php endif; ?>
            </tbody>
            <?php if ($logs): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="7">Total Spend (<?php echo count($logs); ?> entries)</td>
                        <td class="text-end"><?php echo asset_money($totalSpend); ?></td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>

    <?php echo asset_print_signature_bar(); ?>
</div>

<script>
(function () {
    var typeSel = document.getElementById('amLogType');
    var wrap    = document.getElementById('amDisposalQtyWrap');
    var condSel = document.getElementById('amNewCond');
    var assetSel = document.getElementById('amAssetSelect');
    var hint    = document.getElementById('amDisposalHint');

    function syncDisposalUI() {
        if (!typeSel || !wrap) { return; }
        var isDisp = typeSel.value === 'Disposal';
        wrap.classList.toggle('d-none', !isDisp);
        if (isDisp && condSel && !condSel.value) {
            condSel.value = 'Disposed';
        }
        if (assetSel && hint) {
            var opt = assetSel.options[assetSel.selectedIndex];
            var q = opt ? opt.getAttribute('data-qty') : '';
            var u = opt ? opt.getAttribute('data-unit') : '';
            hint.textContent = q ? ('Available: ' + q + ' ' + u + ' (0 = Full)') : 'Blank/0 = Full Disposal';
        }
    }
    if (typeSel) { typeSel.addEventListener('change', syncDisposalUI); }
    if (assetSel) { assetSel.addEventListener('change', syncDisposalUI); }
    syncDisposalUI();
})();
</script>
