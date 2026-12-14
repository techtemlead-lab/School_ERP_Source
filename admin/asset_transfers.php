<?php
// admin/asset_transfers.php - Asset Management > Custody & Room Transfers
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$at_msg = $_SESSION['at_msg'] ?? '';
$at_err = $_SESSION['at_err'] ?? '';
unset($_SESSION['at_msg'], $_SESSION['at_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_transfers', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_transfers', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_transfers', 'delete');
$tab = (string) ($_GET['tab'] ?? 'transfers');
if (!in_array($tab, ['transfers', 'checkouts'], true)) {
    $tab = 'transfers';
}

// Load active scoped assets
$wAssets = ["status = 'Active'"];
$pAssets = [];
branch_apply_filter($wAssets, $pAssets, 'branch_id');
$stAssets = $pdo->prepare(
    "SELECT id, branch_id, asset_code, name, location, assigned_to, quantity, unit
     FROM asset_items WHERE " . implode(' AND ', $wAssets) . " ORDER BY name ASC"
);
$stAssets->execute($pAssets);
$assetsList = $stAssets->fetchAll(PDO::FETCH_ASSOC);

// Distinct locations & employee custodians for datalists
$locations = [];
try {
    $locW = ["NULLIF(TRIM(location), '') IS NOT NULL"];
    $locP = [];
    branch_apply_filter($locW, $locP, 'branch_id');
    $stL = $pdo->prepare("SELECT DISTINCT location FROM asset_items WHERE " . implode(' AND ', $locW) . " ORDER BY location ASC");
    $stL->execute($locP);
    $locations = $stL->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

$empCustodians = [];
try {
    $empCustodians = $pdo->query("SELECT DISTINCT name FROM employees WHERE status = 'Active' AND is_current = 1 ORDER BY name ASC LIMIT 120")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['at_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=asset_transfers');
        exit();
    }

    if (isset($_POST['save_transfer'])) {
        if (!$canAdd) {
            $_SESSION['at_err'] = 'আপনার জিম্মা হস্তান্তর রেকর্ড করার অনুমতি নেই।';
            header('Location: index.php?page=asset_transfers');
            exit();
        }
        $assetId      = (int) ($_POST['asset_id'] ?? 0);
        $transferType = (string) ($_POST['transfer_type'] ?? 'Transfer');
        $transferDate = trim((string) ($_POST['transfer_date'] ?? date('Y-m-d')));
        $toLocation   = trim((string) ($_POST['to_location'] ?? ''));
        $toCustodian  = trim((string) ($_POST['to_custodian'] ?? ''));
        $approvedBy   = trim((string) ($_POST['approved_by'] ?? ''));
        $notes        = trim((string) ($_POST['handover_notes'] ?? ''));

        if (!in_array($transferType, asset_transfer_types(), true)) {
            $transferType = 'Transfer';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $transferDate)) {
            $transferDate = date('Y-m-d');
        }

        $asset = asset_scoped_item($pdo, $assetId);
        if (!$asset) {
            $_SESSION['at_err'] = 'সঠিক Asset নির্বাচন করুন।';
            header('Location: index.php?page=asset_transfers');
            exit();
        }

        if ($transferType === 'Return') {
            if ($toLocation === '') {
                $toLocation = 'Central Store';
            }
            if ($toCustodian === '') {
                $toCustodian = 'Store Keeper';
            }
        }

        if ($toLocation === '' && $toCustodian === '') {
            $_SESSION['at_err'] = 'নতুন অবস্থান (Location) অথবা নতুন জিম্মাদার (Custodian) লিখুন।';
            header('Location: index.php?page=asset_transfers&asset_id=' . $assetId);
            exit();
        }

        $fromLoc  = $asset['location'] ?: null;
        $fromCust = $asset['assigned_to'] ?: null;
        $finalLoc  = $toLocation !== '' ? mb_substr($toLocation, 0, 150) : $fromLoc;
        $finalCust = $toCustodian !== '' ? mb_substr($toCustodian, 0, 120) : ($transferType === 'Return' ? null : $fromCust);
        $approvedBy = $approvedBy !== '' ? mb_substr($approvedBy, 0, 120) : null;
        $notes      = $notes !== '' ? $notes : null;
        $actor      = (string) ($_SESSION['admin_user'] ?? 'Admin');

        try {
            $pdo->beginTransaction();
            $trBranch = $asset['branch_id'] ?? branch_id_for_insert();
            $pdo->prepare(
                "INSERT INTO asset_transfers
                 (branch_id, asset_id, transfer_type, transfer_date, from_location, to_location, from_custodian, to_custodian, handover_notes, approved_by, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $trBranch, $assetId, $transferType, $transferDate, $fromLoc, $finalLoc, $fromCust, $finalCust, $notes, $approvedBy, $actor
            ]);

            $pdo->prepare("UPDATE asset_items SET location = ?, assigned_to = ? WHERE id = ?")
                ->execute([$finalLoc, $finalCust, $assetId]);

            $pdo->commit();
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Assets', 'Update', "Asset {$transferType}: {$asset['asset_code']} -> " . ($finalLoc ?: '-') . " / " . ($finalCust ?: '-'));
            }
            $_SESSION['at_msg'] = "হস্তান্তর সংরক্ষণ করা হয়েছে ({$asset['asset_code']})।";
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Asset transfer error: ' . $e->getMessage());
            $_SESSION['at_err'] = 'হস্তান্তর সংরক্ষণ করতে সমস্যা হয়েছে।';
        }
        header('Location: index.php?page=asset_transfers&asset_id=' . $assetId);
        exit();
    } elseif (isset($_POST['delete_transfer'])) {
        if (!$canDelete) {
            $_SESSION['at_err'] = 'আপনার হস্তান্তর রেকর্ড মুছে ফেলার অনুমতি নেই।';
        } else {
            $tid = (int) ($_POST['id'] ?? 0);
            $wDel = ['id = ?'];
            $pDel = [$tid];
            branch_apply_filter($wDel, $pDel, 'branch_id');
            $stChk = $pdo->prepare("SELECT id FROM asset_transfers WHERE " . implode(' AND ', $wDel) . " LIMIT 1");
            $stChk->execute($pDel);
            if ($stChk->fetchColumn()) {
                $pdo->prepare("DELETE FROM asset_transfers WHERE id = ?")->execute([$tid]);
                $_SESSION['at_msg'] = 'হস্তান্তর লগ মুছে ফেলা হয়েছে।';
            } else {
                $_SESSION['at_err'] = 'হস্তান্তর রেকর্ড পাওয়া যায়নি।';
            }
        }
        header('Location: index.php?page=asset_transfers');
        exit();
    } elseif (isset($_POST['save_checkout'])) {
        if (!$canAdd) {
            $_SESSION['at_err'] = 'আপনার চেক-আউট ইস্যু করার অনুমতি নেই।';
        } else {
            $assetId    = (int) ($_POST['asset_id'] ?? 0);
            $bType      = (string) ($_POST['borrower_type'] ?? 'Teacher');
            $bName      = trim((string) ($_POST['borrower_name'] ?? ''));
            $bPhone     = trim((string) ($_POST['borrower_phone'] ?? ''));
            $qty        = max(0.01, round((float) ($_POST['quantity'] ?? 1), 2));
            $chkDate    = trim((string) ($_POST['checkout_date'] ?? date('Y-m-d')));
            $expRetDate = trim((string) ($_POST['expected_return_date'] ?? date('Y-m-d', strtotime('+7 days'))));
            $notes      = trim((string) ($_POST['notes'] ?? ''));
            $asset      = asset_scoped_item($pdo, $assetId);
            if (!in_array($bType, asset_borrower_types(), true)) { $bType = 'Teacher'; }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $chkDate)) { $chkDate = date('Y-m-d'); }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $expRetDate)) { $expRetDate = date('Y-m-d', strtotime('+7 days')); }

            if (!$asset || $bName === '') {
                $_SESSION['at_err'] = 'সঠিক Asset এবং Borrower-এর নাম নির্বাচন করুন।';
            } else {
                $chkNo = asset_generate_checkout_no($pdo);
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                $pdo->prepare(
                    "INSERT INTO asset_checkouts
                     (branch_id, checkout_no, asset_id, borrower_type, borrower_name, borrower_phone, quantity, checkout_date, expected_return_date, status, notes, issued_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Checked Out', ?, ?)"
                )->execute([
                    $asset['branch_id'] ?? branch_id_for_insert(),
                    $chkNo,
                    $assetId,
                    $bType,
                    mb_substr($bName, 0, 120),
                    $bPhone !== '' ? mb_substr($bPhone, 0, 30) : null,
                    $qty,
                    $chkDate,
                    $expRetDate,
                    $notes !== '' ? mb_substr($notes, 0, 255) : null,
                    $actor,
                ]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Create', "Asset Checkout {$chkNo}: {$asset['asset_code']} -> {$bName}");
                }
                $_SESSION['at_msg'] = "Asset Check-Out ({$chkNo}) ইস্যু করা হয়েছে।";
            }
        }
        header('Location: index.php?page=asset_transfers&tab=checkouts');
        exit();
    } elseif (isset($_POST['return_checkout'])) {
        $cid = (int) ($_POST['id'] ?? 0);
        $chk = asset_scoped_checkout($pdo, $cid);
        if (!$chk || !$canEdit) {
            $_SESSION['at_err'] = 'চেক-ইন আপডেট করার অনুমতি নেই বা রেকর্ড পাওয়া যায়নি।';
        } else {
            $retCond = (string) ($_POST['return_condition'] ?? 'Good');
            if (!in_array($retCond, asset_conditions(), true)) { $retCond = 'Good'; }
            $retDate = trim((string) ($_POST['actual_return_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $retDate)) { $retDate = date('Y-m-d'); }
            $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
            $pdo->prepare(
                "UPDATE asset_checkouts SET status = 'Returned', actual_return_date = ?, return_condition = ?, returned_to = ? WHERE id = ?"
            )->execute([$retDate, $retCond, $actor, $cid]);
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Assets', 'Update', "Asset Returned {$chk['checkout_no']} ({$retCond})");
            }
            $_SESSION['at_msg'] = "{$chk['checkout_no']} সফলভাবে ফেরত নেওয়া হয়েছে ({$retCond})।";
        }
        header('Location: index.php?page=asset_transfers&tab=checkouts');
        exit();
    } elseif (isset($_POST['delete_checkout'])) {
        $cid = (int) ($_POST['id'] ?? 0);
        $chk = asset_scoped_checkout($pdo, $cid);
        if (!$chk || !$canDelete) {
            $_SESSION['at_err'] = 'চেক-আউট রেকর্ড মুছে ফেলার অনুমতি নেই।';
        } else {
            $pdo->prepare("DELETE FROM asset_checkouts WHERE id = ?")->execute([$cid]);
            $_SESSION['at_msg'] = 'চেক-আউট রেকর্ড মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=asset_transfers&tab=checkouts');
        exit();
    }
}

// Filters
$fAssetId = (int) ($_GET['asset_id'] ?? 0);
$fType    = trim((string) ($_GET['transfer_type'] ?? ''));
$fQuery   = trim((string) ($_GET['q'] ?? ''));

$wTr = [];
$pTr = [];
branch_apply_filter($wTr, $pTr, 't.branch_id');
if ($fAssetId > 0) {
    $wTr[] = 't.asset_id = ?';
    $pTr[] = $fAssetId;
}
if ($fType !== '' && in_array($fType, asset_transfer_types(), true)) {
    $wTr[] = 't.transfer_type = ?';
    $pTr[] = $fType;
}
if ($fQuery !== '') {
    $like = '%' . $fQuery . '%';
    $wTr[] = '(i.asset_code LIKE ? OR i.name LIKE ? OR t.from_location LIKE ? OR t.to_location LIKE ? OR t.from_custodian LIKE ? OR t.to_custodian LIKE ?)';
    array_push($pTr, $like, $like, $like, $like, $like, $like);
}

$trWhereSql = $wTr ? (' WHERE ' . implode(' AND ', $wTr)) : '';
$stTr = $pdo->prepare(
    "SELECT t.*, i.asset_code, i.name AS asset_name
     FROM asset_transfers t
     LEFT JOIN asset_items i ON i.id = t.asset_id
     $trWhereSql
     ORDER BY t.transfer_date DESC, t.id DESC"
);
$stTr->execute($pTr);
$transfers = $stTr->fetchAll(PDO::FETCH_ASSOC);

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = [];
    foreach ($transfers as $t) {
        $rows[] = [
            $t['transfer_date'],
            $t['asset_code'] ?? '',
            $t['asset_name'] ?? '',
            $t['transfer_type'],
            $t['from_location'] ?? '',
            $t['to_location'] ?? '',
            $t['from_custodian'] ?? '',
            $t['to_custodian'] ?? '',
            $t['approved_by'] ?? '',
            $t['handover_notes'] ?? '',
        ];
    }
    asset_export_csv(
        'asset_transfers_' . date('Y-m-d') . '.csv',
        ['Date', 'Asset Code', 'Asset Name', 'Type', 'From Location', 'To Location', 'From Custodian', 'To Custodian', 'Approved By', 'Notes'],
        $rows
    );
}

$cntAssign = 0; $cntTrans = 0; $cntRet = 0;
foreach ($transfers as $t) {
    if ($t['transfer_type'] === 'Assignment') $cntAssign++;
    elseif ($t['transfer_type'] === 'Transfer') $cntTrans++;
    elseif ($t['transfer_type'] === 'Return') $cntRet++;
}
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// Load Temporary Check-Outs / Lending
$fChkStatus = trim((string) ($_GET['chk_status'] ?? ''));
$wCk = [];
$pCk = [];
branch_apply_filter($wCk, $pCk, 'ck.branch_id');
if ($fAssetId > 0) {
    $wCk[] = 'ck.asset_id = ?';
    $pCk[] = $fAssetId;
}
if ($fQuery !== '') {
    $like = '%' . $fQuery . '%';
    $wCk[] = '(ck.checkout_no LIKE ? OR ck.borrower_name LIKE ? OR i.asset_code LIKE ? OR i.name LIKE ?)';
    array_push($pCk, $like, $like, $like, $like);
}
$ckWhere = $wCk ? (' WHERE ' . implode(' AND ', $wCk)) : '';
$stCk = $pdo->prepare(
    "SELECT ck.*, i.asset_code, i.name AS asset_name, i.unit
     FROM asset_checkouts ck
     LEFT JOIN asset_items i ON i.id = ck.asset_id
     $ckWhere
     ORDER BY (ck.status = 'Checked Out') DESC, ck.expected_return_date ASC, ck.id DESC"
);
$stCk->execute($pCk);
$allCheckouts = $stCk->fetchAll(PDO::FETCH_ASSOC);

$cntOut = 0; $cntOverdue = 0; $cntReturned = 0;
$todayStr = date('Y-m-d');
$checkouts = [];
foreach ($allCheckouts as $ck) {
    $isOverdue = ($ck['status'] === 'Checked Out' && $ck['expected_return_date'] < $todayStr);
    if ($ck['status'] === 'Checked Out') {
        $cntOut++;
        if ($isOverdue) $cntOverdue++;
    } elseif ($ck['status'] === 'Returned') {
        $cntReturned++;
    }
    if ($fChkStatus === 'overdue' && !$isOverdue) continue;
    if ($fChkStatus === 'Checked Out' && $ck['status'] !== 'Checked Out') continue;
    if ($fChkStatus === 'Returned' && $ck['status'] !== 'Returned') continue;
    $ck['_is_overdue'] = $isOverdue;
    $checkouts[] = $ck;
}

if ($tab === 'checkouts' && isset($_GET['export']) && $_GET['export'] === 'csv') {
    $rows = [];
    foreach ($checkouts as $ck) {
        $rows[] = [
            $ck['checkout_no'],
            $ck['asset_code'] ?? '',
            $ck['asset_name'] ?? '',
            $ck['borrower_type'],
            $ck['borrower_name'],
            $ck['borrower_phone'] ?? '',
            $ck['quantity'],
            $ck['checkout_date'],
            $ck['expected_return_date'],
            $ck['actual_return_date'] ?? '',
            $ck['_is_overdue'] ? 'Overdue' : $ck['status'],
            $ck['return_condition'] ?? '',
        ];
    }
    asset_export_csv(
        'asset_checkouts_' . date('Y-m-d') . '.csv',
        ['Checkout No', 'Asset Code', 'Asset Name', 'Borrower Type', 'Borrower', 'Phone', 'Qty', 'Out Date', 'Due Date', 'Return Date', 'Status', 'Return Condition'],
        $rows
    );
}

$exportQuery = http_build_query(array_filter([
    'page'          => 'asset_transfers',
    'tab'           => $tab,
    'asset_id'      => $fAssetId ?: null,
    'transfer_type' => $fType ?: null,
    'chk_status'    => $fChkStatus ?: null,
    'q'             => $fQuery ?: null,
    'export'        => 'csv',
]));
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_transfers', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($at_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($at_msg); ?></div><?php endif; ?>
    <?php if ($at_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($at_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-people-arrows text-primary me-2"></i>Custody Transfers &amp; Temporary Check-Out</h5>
            <p class="text-muted mb-0" style="font-size:13px;">স্থায়ী জিম্মা/রুম ট্রান্সফার এবং প্রজেক্টর, ল্যাপটপ, ক্রীড়া বা ল্যাব সরঞ্জামের অস্থায়ী চেক-আউট / ফেরত রেকর্ড রাখুন।</p>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="index.php?page=asset_transfers&amp;tab=transfers" class="ast-chip <?php echo $tab === 'transfers' ? 'active' : ''; ?>">
                <i class="fa-solid fa-right-left"></i> Permanent Transfers (<?php echo count($transfers); ?>)
            </a>
            <a href="index.php?page=asset_transfers&amp;tab=checkouts" class="ast-chip <?php echo $tab === 'checkouts' ? 'active' : ''; ?>">
                <i class="fa-solid fa-hand-holding"></i> Check-Out / Lending (<?php echo $cntOut; ?> Active<?php echo $cntOverdue > 0 ? ' · ' . $cntOverdue . ' Overdue' : ''; ?>)
            </a>
            <a href="index.php?<?php echo asset_e($exportQuery); ?>" class="btn btn-sm btn-outline-success fw-semibold">
                <i class="fa-solid fa-file-csv me-1"></i> Export CSV
            </a>
        </div>
    </div>

    <?php if ($tab === 'checkouts'): ?>
        <div class="row g-2 mb-3">
            <div class="col-6 col-md-4"><div class="ast-kpi p-3"><div class="ast-kpi-label">Active Checked Out</div><div class="fs-5 fw-bold text-primary mt-1"><?php echo $cntOut; ?></div></div></div>
            <div class="col-6 col-md-4"><div class="ast-kpi p-3"><div class="ast-kpi-label">Overdue Returns</div><div class="fs-5 fw-bold <?php echo $cntOverdue > 0 ? 'text-danger' : 'text-success'; ?> mt-1"><?php echo $cntOverdue; ?></div></div></div>
            <div class="col-12 col-md-4"><div class="ast-kpi p-3"><div class="ast-kpi-label">Total Returned</div><div class="fs-5 fw-bold text-success mt-1"><?php echo $cntReturned; ?></div></div></div>
        </div>

        <?php if ($canAdd): ?>
        <div class="border rounded-3 p-3 bg-light mb-3">
            <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-hand-holding-heart text-primary me-1"></i> Issue Asset Check-Out (অস্থায়ী লেন্ডিং)</h6>
            <form method="POST" action="index.php?page=asset_transfers&amp;tab=checkouts" class="row g-2">
                <?php echo csrf_field(); ?>
                <div class="col-md-4">
                    <label class="form-label small fw-bold mb-1">Asset <span class="text-danger">*</span></label>
                    <select name="asset_id" class="form-select form-select-sm" required>
                        <option value="">-- Select Asset --</option>
                        <?php foreach ($assetsList as $as): ?>
                            <option value="<?php echo (int) $as['id']; ?>" <?php echo $fAssetId === (int) $as['id'] ? 'selected' : ''; ?>>
                                <?php echo asset_e($as['asset_code'] . ' — ' . $as['name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Borrower Type</label>
                    <select name="borrower_type" class="form-select form-select-sm">
                        <?php foreach (asset_borrower_types() as $bt): ?>
                            <option value="<?php echo asset_e($bt); ?>"><?php echo asset_e($bt); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Borrower Name <span class="text-danger">*</span></label>
                    <input type="text" name="borrower_name" list="atEmpList" class="form-control form-control-sm" required placeholder="শিক্ষক/শিক্ষার্থী/বিভাগ">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Phone</label>
                    <input type="text" name="borrower_phone" class="form-control form-control-sm" maxlength="30" placeholder="017...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Qty</label>
                    <input type="number" step="0.01" min="0.01" name="quantity" class="form-control form-control-sm" value="1">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Check-Out Date</label>
                    <input type="date" name="checkout_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Expected Return</label>
                    <input type="date" name="expected_return_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold mb-1">Purpose / Notes</label>
                    <input type="text" name="notes" class="form-control form-control-sm" maxlength="255" placeholder="ইভেন্ট, ক্লাস প্রেজেন্টেশন বা স্পোর্টস...">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" name="save_checkout" class="btn btn-sm btn-primary fw-bold w-100" style="background:#1e3a8a;">
                        <i class="fa-solid fa-paper-plane me-1"></i> Issue Asset
                    </button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <form method="GET" action="index.php" class="row g-2">
            <input type="hidden" name="page" value="asset_transfers">
            <input type="hidden" name="tab" value="checkouts">
            <div class="col-md-4"><input type="text" name="q" class="form-control form-control-sm" value="<?php echo asset_e($fQuery); ?>" placeholder="Search checkout #, borrower, or asset..."></div>
            <div class="col-md-3">
                <select name="chk_status" class="form-select form-select-sm">
                    <option value="">All Statuses</option>
                    <option value="Checked Out" <?php echo $fChkStatus === 'Checked Out' ? 'selected' : ''; ?>>Checked Out</option>
                    <option value="overdue" <?php echo $fChkStatus === 'overdue' ? 'selected' : ''; ?>>Overdue Only</option>
                    <option value="Returned" <?php echo $fChkStatus === 'Returned' ? 'selected' : ''; ?>>Returned</option>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-primary w-100"><i class="fa-solid fa-filter me-1"></i> Filter</button>
                <a href="index.php?page=asset_transfers&amp;tab=checkouts" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
        </form>
    </div>

    <div class="card-custom">
        <?php echo tprint_header_html($pdo, 'Asset Temporary Check-Out & Return Register', 'Total Records: ' . count($checkouts)); ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h6 class="fw-bold mb-0 text-dark d-print-none"><i class="fa-solid fa-hand-holding text-primary me-1"></i> Asset Lending / Check-Out Ledger (<?php echo count($checkouts); ?>)</h6>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light">
                    <tr>
                        <th>Checkout #</th>
                        <th>Asset</th>
                        <th>Borrower</th>
                        <th class="text-center">Qty</th>
                        <th>Out / Due Date</th>
                        <th>Status</th>
                        <th class="no-print" style="width:240px;">Check-In / Return</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($checkouts): foreach ($checkouts as $ck): ?>
                        <tr>
                            <td class="fw-semibold text-primary text-nowrap"><?php echo asset_e($ck['checkout_no']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo asset_e($ck['asset_name'] ?: ('Asset #' . (int) $ck['asset_id'])); ?></div>
                                <div class="small text-muted"><?php echo asset_e($ck['asset_code'] ?? ''); ?></div>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border me-1"><?php echo asset_e($ck['borrower_type']); ?></span>
                                <strong><?php echo asset_e($ck['borrower_name']); ?></strong>
                                <?php if (!empty($ck['borrower_phone'])): ?><div class="small text-muted"><?php echo asset_e($ck['borrower_phone']); ?></div><?php endif; ?>
                            </td>
                            <td class="text-center fw-bold"><?php echo asset_qty_fmt($ck['quantity']); ?></td>
                            <td class="small text-nowrap">
                                Out: <?php echo asset_e($ck['checkout_date']); ?><br>
                                Due: <strong class="<?php echo $ck['_is_overdue'] ? 'text-danger' : ''; ?>"><?php echo asset_e($ck['expected_return_date']); ?></strong>
                                <?php if (!empty($ck['actual_return_date'])): ?><br><span class="text-success">Ret: <?php echo asset_e($ck['actual_return_date']); ?></span><?php endif; ?>
                            </td>
                            <td>
                                <?php if ($ck['status'] === 'Returned'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Returned (<?php echo asset_e($ck['return_condition'] ?: 'Good'); ?>)</span>
                                <?php elseif ($ck['_is_overdue']): ?>
                                    <span class="badge bg-danger text-white">Overdue</span>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Checked Out</span>
                                <?php endif; ?>
                            </td>
                            <td class="no-print">
                                <div class="d-flex flex-wrap gap-1 align-items-center">
                                    <?php if ($ck['status'] !== 'Returned' && $canEdit): ?>
                                        <form method="POST" action="index.php?page=asset_transfers&amp;tab=checkouts" class="d-flex gap-1 align-items-center">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int) $ck['id']; ?>">
                                            <select name="return_condition" class="form-select form-select-sm" style="width:auto;" data-ss="off">
                                                <option value="Good">Good</option>
                                                <option value="Needs Repair">Needs Repair</option>
                                                <option value="Damaged">Damaged</option>
                                            </select>
                                            <button type="submit" name="return_checkout" class="btn btn-sm btn-success fw-semibold">
                                                <i class="fa-solid fa-rotate-left me-1"></i> Return
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if ($canDelete): ?>
                                        <form method="POST" action="index.php?page=asset_transfers&amp;tab=checkouts" class="d-inline" onsubmit="return confirm('Delete checkout record?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="id" value="<?php echo (int) $ck['id']; ?>">
                                            <button type="submit" name="delete_checkout" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">কোনো Check-Out / Lending রেকর্ড পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php echo asset_print_signature_bar(); ?>
    </div>
    <?php else: ?>

    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Total Handovers</div>
                <div class="fs-5 fw-bold text-primary mt-1"><?php echo count($transfers); ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Custodian Assignments</div>
                <div class="fs-5 fw-bold text-dark mt-1"><?php echo $cntAssign; ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Room Transfers</div>
                <div class="fs-5 fw-bold text-info mt-1"><?php echo $cntTrans; ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="ast-kpi p-3">
                <div class="ast-kpi-label">Store Returns</div>
                <div class="fs-5 fw-bold text-success mt-1"><?php echo $cntRet; ?></div>
            </div>
        </div>
    </div>

    <?php if ($canAdd): ?>
    <div class="border rounded-3 p-3 bg-light mb-3">
        <h6 class="fw-bold mb-2 text-dark"><i class="fa-solid fa-right-left text-primary me-1"></i> New Handover / Room Transfer</h6>
        <form method="POST" action="index.php?page=asset_transfers" class="row g-2">
            <?php echo csrf_field(); ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Select Asset <span class="text-danger">*</span></label>
                <select name="asset_id" id="atAssetSel" class="form-select form-select-sm" required>
                    <option value="">-- Choose Active Asset --</option>
                    <?php foreach ($assetsList as $as): ?>
                        <option value="<?php echo (int) $as['id']; ?>"
                                data-loc="<?php echo asset_e($as['location'] ?: 'Unassigned'); ?>"
                                data-cust="<?php echo asset_e($as['assigned_to'] ?: 'Unassigned'); ?>"
                                <?php echo $fAssetId === (int) $as['id'] ? 'selected' : ''; ?>>
                            <?php echo asset_e($as['asset_code'] . ' — ' . $as['name'] . ' (' . ($as['location'] ?: 'No Room') . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="small text-muted mt-1" id="atCurrentInfo">বর্তমান অবস্থান ও জিম্মাদার দেখতে সম্পদ সিলেক্ট করুন</div>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Handover Type</label>
                <select name="transfer_type" class="form-select form-select-sm">
                    <?php foreach (asset_transfer_types() as $tt): ?>
                        <option value="<?php echo asset_e($tt); ?>"><?php echo asset_e($tt); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Transfer Date</label>
                <input type="date" name="transfer_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">New Location / Room</label>
                <input type="text" name="to_location" list="atLocList" class="form-control form-control-sm" maxlength="150" placeholder="যেমন: Lab 2 / Room 105">
                <datalist id="atLocList">
                    <?php foreach ($locations as $lc): ?><option value="<?php echo asset_e($lc); ?>"><?php endforeach; ?>
                </datalist>
            </div>

            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">New Custodian</label>
                <input type="text" name="to_custodian" list="atEmpList" class="form-control form-control-sm" maxlength="120" placeholder="শিক্ষক/স্টাফের নাম">
                <datalist id="atEmpList">
                    <?php foreach ($empCustodians as $en): ?><option value="<?php echo asset_e($en); ?>"><?php endforeach; ?>
                </datalist>
            </div>

            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Approved By</label>
                <input type="text" name="approved_by" class="form-control form-control-sm" maxlength="120" placeholder="Principal / Admin">
            </div>

            <div class="col-md-7">
                <label class="form-label small fw-bold mb-1">Handover Remarks</label>
                <input type="text" name="handover_notes" class="form-control form-control-sm" placeholder="কী কারণে স্থানান্তর করা হলো বা বর্তমান অবস্থা...">
            </div>

            <div class="col-md-2 d-flex align-items-end">
                <button type="submit" name="save_transfer" class="btn btn-sm btn-primary fw-bold w-100" style="background-color:#1e3a8a;">
                    <i class="fa-solid fa-check me-1"></i> Record Transfer
                </button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- Filter -->
    <form method="GET" action="index.php" class="row g-2">
        <input type="hidden" name="page" value="asset_transfers">
        <div class="col-md-4">
            <input type="text" name="q" class="form-control form-control-sm" value="<?php echo asset_e($fQuery); ?>" placeholder="Search asset code, room, or custodian...">
        </div>
        <div class="col-md-3">
            <select name="transfer_type" class="form-select form-select-sm">
                <option value="">All Handover Types</option>
                <?php foreach (asset_transfer_types() as $tt): ?>
                    <option value="<?php echo asset_e($tt); ?>" <?php echo $fType === $tt ? 'selected' : ''; ?>><?php echo asset_e($tt); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-1">
            <button type="submit" class="btn btn-sm btn-primary w-100"><i class="fa-solid fa-filter me-1"></i> Filter</button>
            <a href="index.php?page=asset_transfers" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-rotate-left"></i></a>
        </div>
    </form>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Asset Custody & Transfer Register', 'Total Transfers: ' . count($transfers)); ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <h6 class="fw-bold mb-0 text-dark d-print-none"><i class="fa-solid fa-clock-rotate-left text-primary me-1"></i> Chain-of-Custody History (<?php echo count($transfers); ?>)</h6>
        <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr>
                    <th style="width:40px;">#</th>
                    <th>Date</th>
                    <th>Asset</th>
                    <th>Type</th>
                    <th>From Location &rarr; To Location</th>
                    <th>From Custodian &rarr; To Custodian</th>
                    <th>Approved By</th>
                    <th>Notes</th>
                    <th class="text-center no-print" style="width:60px;">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($transfers): foreach ($transfers as $idx => $tr): ?>
                    <tr>
                        <td><?php echo $idx + 1; ?></td>
                        <td class="text-nowrap"><?php echo asset_e($tr['transfer_date']); ?></td>
                        <td>
                            <div class="fw-semibold"><?php echo asset_e($tr['asset_name'] ?: ('Asset #' . (int) $tr['asset_id'])); ?></div>
                            <div class="text-muted small"><?php echo asset_e($tr['asset_code'] ?: ''); ?></div>
                        </td>
                        <td><?php echo asset_transfer_type_badge((string) $tr['transfer_type']); ?></td>
                        <td>
                            <span class="text-muted"><?php echo asset_e($tr['from_location'] ?: '-'); ?></span>
                            &rarr;
                            <strong class="text-primary"><?php echo asset_e($tr['to_location'] ?: '-'); ?></strong>
                        </td>
                        <td>
                            <span class="text-muted"><?php echo asset_e($tr['from_custodian'] ?: 'Unassigned'); ?></span>
                            &rarr;
                            <strong><?php echo asset_e($tr['to_custodian'] ?: 'Unassigned'); ?></strong>
                        </td>
                        <td><?php echo asset_e($tr['approved_by'] ?: '-'); ?></td>
                        <td class="small"><?php echo asset_e($tr['handover_notes'] ?: '-'); ?></td>
                        <td class="text-center no-print">
                            <?php if ($canDelete): ?>
                                <form method="POST" action="index.php?page=asset_transfers" class="d-inline" onsubmit="return confirm('এই ট্রান্সফার লগটি মুছে ফেলতে চান?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="id" value="<?php echo (int) $tr['id']; ?>">
                                    <button type="submit" name="delete_transfer" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">এখনো কোনো হস্তান্তর বা রুম ট্রান্সফার রেকর্ড নেই।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php echo asset_print_signature_bar(); ?>
</div>
    <?php endif; ?>

<script>
(function () {
    var sel = document.getElementById('atAssetSel');
    var info = document.getElementById('atCurrentInfo');
    function sync() {
        if (!sel || !info) { return; }
        var opt = sel.options[sel.selectedIndex];
        if (!opt || !opt.value) {
            info.textContent = 'বর্তমান অবস্থান ও জিম্মাদার দেখতে সম্পদ সিলেক্ট করুন';
            return;
        }
        info.innerHTML = 'বর্তমান: <strong>' + opt.getAttribute('data-loc') + '</strong> · জিম্মাদার: <strong>' + opt.getAttribute('data-cust') + '</strong>';
    }
    if (sel) { sel.addEventListener('change', sync); sync(); }
})();
</script>
