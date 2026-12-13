<?php
// admin/asset_items.php - Asset Management > Asset Register
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$ai_msg = $_SESSION['ai_msg'] ?? '';
$ai_err = $_SESSION['ai_err'] ?? '';
unset($_SESSION['ai_msg'], $_SESSION['ai_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_items', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_items', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_items', 'delete');
$canMaint  = !function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'asset_maintenance');

$currentBranchId = function_exists('branch_current_id') ? branch_current_id() : null;
$isSuperAllBranch = function_exists('branch_is_super_admin') && branch_is_super_admin() && $currentBranchId === null;
$branches = $isSuperAllBranch && function_exists('branch_list_active') ? branch_list_active($pdo) : [];
$branchMap = $isSuperAllBranch ? asset_branch_map($pdo) : [];

// Load categories
$categories = $pdo->query("SELECT * FROM asset_categories ORDER BY status = 'Active' DESC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$catById = [];
$catByCode = [];
foreach ($categories as $c) {
    $catById[(int) $c['id']] = $c;
    if (!empty($c['code'])) {
        $catByCode[strtoupper((string) $c['code'])] = (int) $c['id'];
    }
}

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ai_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=asset_items');
        exit();
    }

    if (isset($_POST['save_item'])) {
        $id            = (int) ($_POST['id'] ?? 0);
        $assetCode     = strtoupper(trim((string) ($_POST['asset_code'] ?? '')));
        $name          = trim((string) ($_POST['name'] ?? ''));
        $categoryId    = (int) ($_POST['category_id'] ?? 0);
        $quantity      = (float) ($_POST['quantity'] ?? 1);
        $unit          = trim((string) ($_POST['unit'] ?? 'টি (Pcs)'));
        $location      = trim((string) ($_POST['location'] ?? ''));
        $serialNo       = trim((string) ($_POST['serial_no'] ?? ''));
        $purchaseDate   = trim((string) ($_POST['purchase_date'] ?? ''));
        $warrantyExpiry = trim((string) ($_POST['warranty_expiry'] ?? ''));
        $unitCost       = max(0.0, (float) ($_POST['unit_cost'] ?? 0));
        $totalCostRaw   = trim((string) ($_POST['total_cost'] ?? ''));
        $currentValRaw  = trim((string) ($_POST['current_value'] ?? ''));
        $condition      = (string) ($_POST['condition_status'] ?? 'Good');
        $assignedTo     = trim((string) ($_POST['assigned_to'] ?? ''));
        $vendorName     = trim((string) ($_POST['vendor_name'] ?? ''));
        $notes          = trim((string) ($_POST['notes'] ?? ''));
        $status        = ($_POST['status'] ?? 'Active') === 'Archived' ? 'Archived' : 'Active';

        if (!in_array($condition, asset_conditions(), true)) {
            $condition = 'Good';
        }
        if ($unit === '') {
            $unit = 'টি (Pcs)';
        }
        $unit = mb_substr($unit, 0, 40);

        if ($id > 0 && !$canEdit) {
            $_SESSION['ai_err'] = 'আপনার সম্পদ এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=asset_items');
            exit();
        }
        if ($id === 0 && !$canAdd) {
            $_SESSION['ai_err'] = 'আপনার নতুন সম্পদ যোগ করার অনুমতি নেই।';
            header('Location: index.php?page=asset_items');
            exit();
        }

        if ($name === '' || $categoryId <= 0 || !isset($catById[$categoryId])) {
            $_SESSION['ai_err'] = 'Asset Name এবং Category অবশ্যই দিতে হবে।';
            header('Location: index.php?page=asset_items&view=' . ($id > 0 ? 'edit&id=' . $id : 'add'));
            exit();
        }
        if ($quantity <= 0) {
            $_SESSION['ai_err'] = 'Quantity শূন্যের বেশি হতে হবে।';
            header('Location: index.php?page=asset_items&view=' . ($id > 0 ? 'edit&id=' . $id : 'add'));
            exit();
        }

        if ($purchaseDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
            $purchaseDate = '';
        }
        if ($warrantyExpiry !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $warrantyExpiry)) {
            $warrantyExpiry = '';
        }

        $calcTotal = round($quantity * $unitCost, 2);
        $totalCost = ($totalCostRaw !== '' && (float) $totalCostRaw >= 0) ? round((float) $totalCostRaw, 2) : $calcTotal;
        if ($totalCost <= 0 && $calcTotal > 0) {
            $totalCost = $calcTotal;
        }
        $currentValue = ($currentValRaw !== '' && is_numeric($currentValRaw) && (float) $currentValRaw >= 0)
            ? round((float) $currentValRaw, 2)
            : $totalCost;

        if ($assetCode === '') {
            $assetCode = asset_generate_code($pdo);
        }
        $assetCode = substr($assetCode, 0, 40);
        $name      = mb_substr($name, 0, 150);
        $location  = $location !== '' ? mb_substr($location, 0, 150) : null;
        $serialNo   = $serialNo !== '' ? mb_substr($serialNo, 0, 100) : null;
        $assignedTo = $assignedTo !== '' ? mb_substr($assignedTo, 0, 120) : null;
        $vendorName = $vendorName !== '' ? mb_substr($vendorName, 0, 120) : null;
        $notes      = $notes !== '' ? $notes : null;

        $saveBranchId = $isSuperAllBranch
            ? ((int) ($_POST['branch_id'] ?? 0) ?: null)
            : branch_id_for_insert();

        if ($id > 0) {
            $existing = asset_scoped_item($pdo, $id);
            if (!$existing) {
                $_SESSION['ai_err'] = 'সম্পদ রেকর্ডটি পাওয়া যায়নি বা আপনার শাখার অন্তর্ভুক্ত নয়।';
            } else {
                $finalBranchId = $isSuperAllBranch ? $saveBranchId : $existing['branch_id'];
                $stmt = $pdo->prepare(
                    "UPDATE asset_items
                     SET branch_id=?, asset_code=?, name=?, category_id=?, quantity=?, unit=?, location=?, serial_no=?,
                         purchase_date=?, warranty_expiry=?, unit_cost=?, total_cost=?, current_value=?, condition_status=?, assigned_to=?, vendor_name=?, notes=?, status=?
                     WHERE id=?"
                );
                $stmt->execute([
                    $finalBranchId, $assetCode, $name, $categoryId, $quantity, $unit, $location, $serialNo,
                    $purchaseDate ?: null, $warrantyExpiry ?: null, $unitCost, $totalCost, $currentValue, $condition, $assignedTo, $vendorName, $notes, $status, $id
                ]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Update', "Asset আপডেট করা হয়েছে: {$name} ({$assetCode})");
                }
                $_SESSION['ai_msg'] = "Asset আপডেট করা হয়েছে ({$assetCode})।";
            }
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO asset_items
                 (branch_id, asset_code, name, category_id, quantity, unit, location, serial_no,
                  purchase_date, warranty_expiry, unit_cost, total_cost, current_value, condition_status, assigned_to, vendor_name, notes, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $saveBranchId, $assetCode, $name, $categoryId, $quantity, $unit, $location, $serialNo,
                $purchaseDate ?: null, $warrantyExpiry ?: null, $unitCost, $totalCost, $currentValue, $condition, $assignedTo, $vendorName, $notes, $status
            ]);
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Assets', 'Create', "নতুন Asset যোগ করা হয়েছে: {$name} ({$assetCode}), মূল্য: ৳{$totalCost}");
            }
            $_SESSION['ai_msg'] = "নতুন Asset যোগ করা হয়েছে ({$assetCode})।";
            if (($_POST['save_item'] ?? '') === 'new') {
                header('Location: index.php?page=asset_items&view=add');
                exit();
            }
        }
    } elseif (isset($_POST['toggle_archive'])) {
        if (!$canEdit) {
            $_SESSION['ai_err'] = 'আপনার স্ট্যাটাস পরিবর্তন করার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $row = asset_scoped_item($pdo, $id);
            if (!$row) {
                $_SESSION['ai_err'] = 'সম্পদ রেকর্ডটি পাওয়া যায়নি।';
            } else {
                $next = $row['status'] === 'Active' ? 'Archived' : 'Active';
                $pdo->prepare("UPDATE asset_items SET status = ? WHERE id = ?")->execute([$next, $id]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Update', "Asset {$next} করা হয়েছে: {$row['name']} ({$row['asset_code']})");
                }
                $_SESSION['ai_msg'] = "{$row['asset_code']} এখন {$next}।";
            }
        }
    } elseif (isset($_POST['delete_item'])) {
        if (!$canDelete) {
            $_SESSION['ai_err'] = 'আপনার সম্পদ মুছে ফেলার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $row = asset_scoped_item($pdo, $id);
            if (!$row) {
                $_SESSION['ai_err'] = 'সম্পদ রেকর্ডটি পাওয়া যায়নি।';
            } else {
                $logChk = $pdo->prepare("SELECT COUNT(*) FROM asset_maintenance_logs WHERE asset_id = ?");
                $logChk->execute([$id]);
                if ((int) $logChk->fetchColumn() > 0) {
                    $pdo->prepare("UPDATE asset_items SET status = 'Archived' WHERE id = ?")->execute([$id]);
                    if (function_exists('sec_log_activity')) {
                        sec_log_activity($pdo, 'Assets', 'Update', "Maintenance লগ থাকায় Asset ডিলিট না করে Archived করা হয়েছে: {$row['asset_code']}");
                    }
                    $_SESSION['ai_msg'] = "{$row['asset_code']}-এর Maintenance লগ আছে, তাই ইতিহাস রক্ষার্থে ডিলিট না করে Archived করা হয়েছে।";
                } else {
                    $pdo->prepare("DELETE FROM asset_items WHERE id = ?")->execute([$id]);
                    if (function_exists('sec_log_activity')) {
                        sec_log_activity($pdo, 'Assets', 'Delete', "Asset মুছে ফেলা হয়েছে: {$row['name']} ({$row['asset_code']})");
                    }
                    $_SESSION['ai_msg'] = "Asset ({$row['asset_code']}) মুছে ফেলা হয়েছে।";
                }
            }
        }
    }

    header('Location: index.php?page=asset_items');
    exit();
}

// Filters
$fCat       = (int) ($_GET['category_id'] ?? 0);
$fCond      = trim((string) ($_GET['condition'] ?? ''));
$fLoc       = trim((string) ($_GET['location'] ?? ''));
$fStatus    = trim((string) ($_GET['status'] ?? 'Active'));
$fQuery     = trim((string) ($_GET['q'] ?? ''));
$fBranch    = $isSuperAllBranch ? (int) ($_GET['branch_id'] ?? 0) : 0;

$where  = [];
$params = [];
branch_apply_filter($where, $params, 'i.branch_id');

if ($isSuperAllBranch && $fBranch > 0) {
    $where[]  = 'i.branch_id = ?';
    $params[] = $fBranch;
}
if ($fCat > 0) {
    $where[]  = 'i.category_id = ?';
    $params[] = $fCat;
}
if ($fCond !== '' && in_array($fCond, asset_conditions(), true)) {
    $where[]  = 'i.condition_status = ?';
    $params[] = $fCond;
}
if ($fLoc !== '') {
    $where[]  = 'i.location = ?';
    $params[] = $fLoc;
}
if ($fStatus === 'Active' || $fStatus === 'Archived') {
    $where[]  = 'i.status = ?';
    $params[] = $fStatus;
}
if ($fQuery !== '') {
    $like = '%' . $fQuery . '%';
    $where[] = '(i.asset_code LIKE ? OR i.name LIKE ? OR i.serial_no LIKE ? OR i.location LIKE ? OR i.assigned_to LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like);
}

$whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

$stmt = $pdo->prepare(
    "SELECT i.*, c.name AS category_name, c.name_bn AS category_name_bn, c.code AS category_code
     FROM asset_items i
     LEFT JOIN asset_categories c ON c.id = i.category_id
     $whereSql
     ORDER BY i.id DESC"
);
$stmt->execute($params);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $csvRows = [];
    foreach ($items as $it) {
        $csvRows[] = [
            $it['asset_code'],
            $it['name'],
            $it['category_name'] ?? '',
            asset_qty_fmt($it['quantity']),
            $it['unit'],
            $it['location'] ?? '',
            $it['serial_no'] ?? '',
            $it['purchase_date'] ?? '',
            number_format((float) $it['unit_cost'], 2, '.', ''),
            number_format((float) $it['total_cost'], 2, '.', ''),
            number_format((float) $it['current_value'], 2, '.', ''),
            $it['condition_status'],
            $it['assigned_to'] ?? '',
            $it['status'],
            $it['vendor_name'] ?? '',
            $it['warranty_expiry'] ?? '',
        ];
    }
    asset_export_csv(
        'asset_register_' . date('Y-m-d') . '.csv',
        ['Code', 'Asset Name', 'Category', 'Qty', 'Unit', 'Location / Room', 'Serial / Reg No', 'Purchase Date', 'Unit Cost', 'Total Cost', 'Current Value', 'Condition', 'Assigned To', 'Status', 'Vendor', 'Warranty Expiry'],
        $csvRows
    );
}

// Distinct locations for filter dropdown (scoped by branch)
$locWhere = ["NULLIF(TRIM(location), '') IS NOT NULL"];
$locParams = [];
branch_apply_filter($locWhere, $locParams, 'branch_id');
$stLocs = $pdo->prepare("SELECT DISTINCT location FROM asset_items WHERE " . implode(' AND ', $locWhere) . " ORDER BY location ASC");
$stLocs->execute($locParams);
$locations = $stLocs->fetchAll(PDO::FETCH_COLUMN);

$view = $_GET['view'] ?? 'list';
$editRow = null;
if ($view === 'edit') {
    $editRow = asset_scoped_item($pdo, (int) ($_GET['id'] ?? 0));
}
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : 'All Branch';
$empCustodians = [];
try {
    $empCustodians = $pdo->query("SELECT DISTINCT name FROM employees WHERE status = 'Active' AND is_current = 1 ORDER BY name ASC LIMIT 120")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

// Filter summary for print header
$subParts = [];
if ($fCat > 0 && isset($catById[$fCat])) {
    $subParts[] = 'Category: ' . $catById[$fCat]['name'];
}
if ($fCond !== '') {
    $subParts[] = 'Condition: ' . $fCond;
}
if ($fLoc !== '') {
    $subParts[] = 'Location: ' . $fLoc;
}
if ($fStatus !== '' && $fStatus !== 'All') {
    $subParts[] = 'Status: ' . $fStatus;
}
if ($fQuery !== '') {
    $subParts[] = 'Search: "' . $fQuery . '"';
}
$printSubtitle = ($subParts ? implode(' | ', $subParts) : 'All Registered Assets') . ' | Total Records: ' . count($items);
$exportQuery = http_build_query(array_filter([
    'page'        => 'asset_items',
    'category_id' => $fCat ?: null,
    'condition'   => $fCond ?: null,
    'location'    => $fLoc ?: null,
    'status'      => $fStatus !== '' ? $fStatus : null,
    'q'           => $fQuery ?: null,
    'branch_id'   => $fBranch ?: null,
    'export'      => 'csv',
]));
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav($view === 'add' ? 'asset_add' : 'asset_items', $branchDisplay); ?>

<?php if (($view === 'add' && $canAdd) || ($view === 'edit' && $editRow && $canEdit)): ?>
    <?php
    $isEdit = $editRow !== null;
    $d = $editRow ?: [
        'id'               => 0,
        'branch_id'        => $currentBranchId,
        'asset_code'       => asset_generate_code($pdo),
        'name'             => '',
        'category_id'      => $categories ? (int) $categories[0]['id'] : 0,
        'quantity'         => '1',
        'unit'             => 'টি (Pcs)',
        'location'         => '',
        'serial_no'        => '',
        'purchase_date'    => date('Y-m-d'),
        'warranty_expiry'  => '',
        'unit_cost'        => '0',
        'total_cost'       => '0',
        'current_value'    => '0',
        'condition_status' => 'Good',
        'assigned_to'      => '',
        'vendor_name'      => '',
        'notes'            => '',
        'status'           => 'Active',
    ];
    $presetUnits = asset_units();
    $curUnit = (string) ($d['unit'] ?? 'টি (Pcs)');
    if ($curUnit !== '' && !in_array($curUnit, $presetUnits, true)) {
        $presetUnits[] = $curUnit;
    }
    ?>
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark">
                    <i class="fa-solid <?php echo $isEdit ? 'fa-pen-to-square' : 'fa-plus-circle'; ?> text-primary me-2"></i>
                    <?php echo $isEdit ? 'Edit Asset — ' . asset_e($d['asset_code']) : 'Add New School Asset'; ?>
                </h5>
                <p class="text-muted mb-0" style="font-size:13px;">তিনটি সহজ ধাপে স্কুলের জমি, ভবন, আসবাবপত্র, আইটি সরঞ্জাম ও ওয়ারেন্টি তথ্য নিবন্ধন করুন।</p>
            </div>
            <a href="index.php?page=asset_items" class="btn btn-sm btn-outline-secondary">
                <i class="fa-solid fa-arrow-left me-1"></i> Back to Register
            </a>
        </div>

        <?php if ($ai_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($ai_msg); ?></div><?php endif; ?>
        <?php if ($ai_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($ai_err); ?></div><?php endif; ?>

        <?php if (!$isEdit): ?>
            <div class="mb-3 p-3 bg-light border rounded-3">
                <div class="small fw-bold text-primary mb-2"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Quick Presets (১ ক্লিকে ক্যাটাগরি ও একক অটো সেট হবে):</div>
                <div class="d-flex flex-wrap gap-2">
                    <?php foreach (asset_presets() as $pr):
                        $prCatId = $catByCode[$pr['cat']] ?? ($categories ? (int) $categories[0]['id'] : 0);
                    ?>
                        <button type="button" class="btn btn-sm btn-outline-primary rounded-pill asset-preset-btn"
                                data-name="<?php echo asset_e($pr['name']); ?>"
                                data-cat-id="<?php echo (int) $prCatId; ?>"
                                data-unit="<?php echo asset_e($pr['unit']); ?>">
                            <i class="fa-solid <?php echo asset_e($pr['icon']); ?> me-1"></i><?php echo asset_e($pr['label']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php?page=asset_items" id="assetItemForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
            <?php if (!$isEdit): ?>
                <input type="hidden" name="status" value="Active">
            <?php endif; ?>

            <!-- Section 1: Basic Identification -->
            <div class="ast-sec-card">
                <div class="ast-sec-head"><i class="fa-solid fa-tag"></i> ১. মূল পরিচয় (Basic Identification)</div>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-bold small">Asset Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="assetNameInput" class="form-control" maxlength="150" required
                               value="<?php echo asset_e($d['name']); ?>" placeholder="যেমন: Student High-Low Bench বা Desktop PC">
                        <div class="form-text small">সম্পদের পরিষ্কার নাম লিখুন (যেমন: Classroom Fan, School Land Plot-1)</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Category <span class="text-danger">*</span></label>
                        <select name="category_id" id="assetCatSelect" class="form-select" required>
                            <option value="">-- Select Category --</option>
                            <?php foreach ($categories as $cat): ?>
                                <?php if ($cat['status'] !== 'Active' && (int) $d['category_id'] !== (int) $cat['id']) continue; ?>
                                <option value="<?php echo (int) $cat['id']; ?>" <?php echo (int) $d['category_id'] === (int) $cat['id'] ? 'selected' : ''; ?>>
                                    <?php echo asset_e($cat['name'] . (!empty($cat['name_bn']) ? ' (' . $cat['name_bn'] . ')' : '')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small">সম্পদটি কোন শ্রেণির (জমি, আসবাব, আইটি ইত্যাদি)</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Asset Code</label>
                        <input type="text" name="asset_code" class="form-control" maxlength="40"
                               value="<?php echo asset_e($d['asset_code']); ?>" placeholder="AST-0001">
                        <div class="form-text small">স্বয়ংক্রিয় কোড তৈরি হয়; চাইলে বদলাতে পারেন</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Quantity <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" min="0.01" name="quantity" id="assetQtyInput" class="form-control" required
                               value="<?php echo asset_e($d['quantity']); ?>">
                        <div class="form-text small">মোট সংখ্যা বা পরিমাণ (যেমন: ৫০ বা ৫.৫)</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Unit <span class="text-danger">*</span></label>
                        <select name="unit" id="assetUnitSelect" class="form-select" required>
                            <?php foreach ($presetUnits as $u): ?>
                                <option value="<?php echo asset_e($u); ?>" <?php echo $curUnit === $u ? 'selected' : ''; ?>>
                                    <?php echo asset_e($u); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small">একক: টি (Pcs), শতক, কাঠা, বর্গফুট বা কক্ষ</div>
                    </div>
                </div>
            </div>

            <!-- Section 2: Financial & Acquisition -->
            <div class="ast-sec-card">
                <div class="ast-sec-head"><i class="fa-solid fa-coins text-success"></i> ২. মূল্য, ক্রয় ও ওয়ারেন্টি তথ্য (Financial &amp; Acquisition)</div>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Unit Cost (৳)</label>
                        <input type="number" step="0.01" min="0" name="unit_cost" id="assetUnitCostInput" class="form-control"
                               value="<?php echo asset_e($d['unit_cost']); ?>">
                        <div class="form-text small">প্রতি ১টির ক্রয়মূল্য (জমির ক্ষেত্রে প্রতি শতকের দাম)</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Total Cost (৳)</label>
                        <input type="number" step="0.01" min="0" name="total_cost" id="assetTotalCostInput" class="form-control bg-light fw-bold"
                               value="<?php echo asset_e($d['total_cost']); ?>">
                        <div class="form-text small">Quantity × Unit Cost থেকে অটো হিসাব হয়</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Current Value (৳)</label>
                        <input type="number" step="0.01" min="0" name="current_value" id="assetCurrentValInput" class="form-control"
                               value="<?php echo asset_e($d['current_value']); ?>">
                        <div class="form-text small">বর্তমান আনুমানিক বাজারমূল্য (অটোমেটিক মোট মূল্য বসে)</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Purchase / Reg Date</label>
                        <input type="date" name="purchase_date" class="form-control"
                               value="<?php echo asset_e($d['purchase_date']); ?>">
                        <div class="form-text small">ক্রয় বা রেজিস্ট্রির তারিখ</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Vendor / Supplier (ঐচ্ছিক)</label>
                        <input type="text" name="vendor_name" class="form-control" maxlength="120"
                               value="<?php echo asset_e($d['vendor_name'] ?? ''); ?>" placeholder="যেমন: Star Tech / Walton Plaza">
                        <div class="form-text small">কোন দোকান বা সরবরাহকারীর কাছ থেকে কেনা হয়েছে</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Warranty Expiry (ঐচ্ছিক)</label>
                        <input type="date" name="warranty_expiry" class="form-control"
                               value="<?php echo asset_e($d['warranty_expiry'] ?? ''); ?>">
                        <div class="form-text small">ওয়ারেন্টি থাকলে শেষ তারিখ দিন (৩০ দিন আগে ড্যাশবোর্ডে সতর্কতা দেখাবে)</div>
                    </div>
                </div>
            </div>

            <!-- Section 3: Location, Condition & Custodian -->
            <div class="ast-sec-card">
                <div class="ast-sec-head"><i class="fa-solid fa-location-dot text-info"></i> ৩. অবস্থান, অবস্থা ও দায়িত্বশীল (Location &amp; Custodian)</div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Location / Room / Plot</label>
                        <input type="text" name="location" list="astLocList" class="form-control" maxlength="150"
                               value="<?php echo asset_e($d['location']); ?>" placeholder="যেমন: Room 102 / Computer Lab / Main Campus">
                        <datalist id="astLocList">
                            <?php foreach ($locations as $lc): ?>
                                <option value="<?php echo asset_e($lc); ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <div class="form-text small">সম্পদটি কোন ভবন, কক্ষ বা ক্যাম্পাসে আছে</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Assigned To / Custodian</label>
                        <input type="text" name="assigned_to" list="astEmpList" class="form-control" maxlength="120"
                               value="<?php echo asset_e($d['assigned_to']); ?>" placeholder="শিক্ষক, স্টাফ বা বিভাগের নাম">
                        <datalist id="astEmpList">
                            <?php foreach ($empCustodians as $enm): ?>
                                <option value="<?php echo asset_e($enm); ?>">
                            <?php endforeach; ?>
                        </datalist>
                        <div class="form-text small">সম্পদটি কার জিম্মায় রয়েছে (টাইপ করলে শিক্ষক/স্টাফ সাজেস্ট করবে)</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Condition</label>
                        <select name="condition_status" class="form-select">
                            <?php foreach (asset_conditions() as $cond): ?>
                                <option value="<?php echo asset_e($cond); ?>" <?php echo $d['condition_status'] === $cond ? 'selected' : ''; ?>>
                                    <?php echo asset_e($cond); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text small">Good (ভালো), Needs Repair (মেরামত দরকার), Damaged বা Disposed</div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Serial / Deed / Reg No (ঐচ্ছিক)</label>
                        <input type="text" name="serial_no" class="form-control" maxlength="100"
                               value="<?php echo asset_e($d['serial_no']); ?>" placeholder="মডেল নম্বর, সিরিয়াল বা দলিল/দাগ-খতিয়ান নম্বর">
                        <div class="form-text small">আইটি ডিভাইসের সিরিয়াল বা জমির দলিল/দাগ নম্বর লিখুন</div>
                    </div>

                    <?php if ($isSuperAllBranch && $branches): ?>
                        <div class="col-md-4">
                            <label class="form-label fw-bold small">Branch</label>
                            <select name="branch_id" class="form-select">
                                <option value="">-- Shared / All Branch --</option>
                                <?php foreach ($branches as $br): ?>
                                    <option value="<?php echo (int) $br['id']; ?>" <?php echo (int) ($d['branch_id'] ?? 0) === (int) $br['id'] ? 'selected' : ''; ?>>
                                        <?php echo asset_e($br['branch_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <?php if ($isEdit): ?>
                        <div class="col-md-4">
                            <label class="form-label fw-bold small">Record Status</label>
                            <select name="status" class="form-select">
                                <option value="Active" <?php echo ($d['status'] ?? 'Active') === 'Active' ? 'selected' : ''; ?>>Active</option>
                                <option value="Archived" <?php echo ($d['status'] ?? 'Active') === 'Archived' ? 'selected' : ''; ?>>Archived</option>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="col-12">
                        <label class="form-label fw-bold small">Notes / Remarks (ঐচ্ছিক)</label>
                        <textarea name="notes" class="form-control" rows="2" placeholder="ইনভয়েস নম্বর, স্পেসিফিকেশন বা জমির দলিল সংক্রান্ত অতিরিক্ত নোট..."><?php echo asset_e($d['notes']); ?></textarea>
                    </div>
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2 align-items-center pt-1">
                <button type="submit" name="save_item" value="1" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">
                    <i class="fa-solid fa-floppy-disk me-1"></i> <?php echo $isEdit ? 'Update Asset' : 'Save Asset'; ?>
                </button>
                <?php if (!$isEdit): ?>
                    <button type="submit" name="save_item" value="new" class="btn btn-success fw-bold px-4">
                        <i class="fa-solid fa-plus me-1"></i> Save &amp; Add Another
                    </button>
                <?php endif; ?>
                <a href="index.php?page=asset_items" class="btn btn-outline-secondary ms-auto">Cancel</a>
            </div>
        </form>
    </div>

    <script>
    (function () {
        var qtyEl  = document.getElementById('assetQtyInput');
        var unitEl = document.getElementById('assetUnitCostInput');
        var totEl  = document.getElementById('assetTotalCostInput');
        var curEl  = document.getElementById('assetCurrentValInput');
        var isEdit = <?php echo $isEdit ? 'true' : 'false'; ?>;
        var curTouched = isEdit;

        if (curEl) {
            curEl.addEventListener('input', function () { curTouched = true; });
        }
        function recalcTotal() {
            var q = parseFloat(qtyEl ? qtyEl.value : '0') || 0;
            var u = parseFloat(unitEl ? unitEl.value : '0') || 0;
            var t = Math.max(0, q * u).toFixed(2);
            if (totEl) { totEl.value = t; }
            if (curEl && !curTouched) { curEl.value = t; }
        }
        if (qtyEl)  { qtyEl.addEventListener('input', recalcTotal); }
        if (unitEl) { unitEl.addEventListener('input', recalcTotal); }

        document.querySelectorAll('.asset-preset-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var nameIn = document.getElementById('assetNameInput');
                var catSel = document.getElementById('assetCatSelect');
                var uSel   = document.getElementById('assetUnitSelect');
                if (nameIn && (!nameIn.value.trim() || nameIn.dataset.fromPreset === '1')) {
                    nameIn.value = btn.getAttribute('data-name') || '';
                    nameIn.dataset.fromPreset = '1';
                }
                if (catSel && btn.getAttribute('data-cat-id')) {
                    catSel.value = btn.getAttribute('data-cat-id');
                    catSel.dispatchEvent(new Event('change'));
                }
                if (uSel && btn.getAttribute('data-unit')) {
                    uSel.value = btn.getAttribute('data-unit');
                    uSel.dispatchEvent(new Event('change'));
                }
                if (qtyEl) { qtyEl.focus(); }
            });
        });
    })();
    </script>

<?php else: ?>
    <?php
    $sumQty = 0.0;
    $sumPurchase = 0.0;
    $sumCurrent = 0.0;
    foreach ($items as $it) {
        $sumQty += (float) $it['quantity'];
        $sumPurchase += (float) $it['total_cost'];
        $sumCurrent += (float) $it['current_value'];
    }
    ?>
    <div class="card-custom mb-3 no-print">
        <?php if ($ai_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($ai_msg); ?></div><?php endif; ?>
        <?php if ($ai_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($ai_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h4 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-boxes-stacked text-primary me-2"></i>Asset Management &raquo; Asset Register</h4>
                <p class="text-muted mb-0" style="font-size:13px;">সকল স্থায়ী সম্পদের তালিকা, ফিল্টার, প্রিন্ট ও অফিসিয়াল রিপোর্ট।</p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <?php if ($canAdd): ?>
                    <a href="index.php?page=asset_items&amp;view=add" class="btn btn-sm btn-success fw-semibold">
                        <i class="fa-solid fa-plus me-1"></i> Add Asset
                    </a>
                <?php endif; ?>
                <a href="index.php?<?php echo asset_e($exportQuery); ?>" class="btn btn-sm btn-outline-success fw-semibold">
                    <i class="fa-solid fa-file-csv me-1"></i> Export CSV
                </a>
                <a href="index.php?page=asset_dashboard" class="btn btn-sm btn-outline-secondary">
                    <i class="fa-solid fa-gauge-high me-1"></i> Dashboard
                </a>
            </div>
        </div>

        <!-- Search & Filter Bar -->
        <form method="GET" action="index.php" class="row g-2">
            <input type="hidden" name="page" value="asset_items">
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Keyword</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?php echo asset_e($fQuery); ?>" placeholder="Code, Name, Serial, Custodian...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo (int) $cat['id']; ?>" <?php echo $fCat === (int) $cat['id'] ? 'selected' : ''; ?>>
                            <?php echo asset_e($cat['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Condition</label>
                <select name="condition" class="form-select form-select-sm">
                    <option value="">All Conditions</option>
                    <?php foreach (asset_conditions() as $cond): ?>
                        <option value="<?php echo asset_e($cond); ?>" <?php echo $fCond === $cond ? 'selected' : ''; ?>>
                            <?php echo asset_e($cond); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Location / Room</label>
                <select name="location" class="form-select form-select-sm">
                    <option value="">All Locations</option>
                    <?php foreach ($locations as $loc): ?>
                        <option value="<?php echo asset_e($loc); ?>" <?php echo $fLoc === $loc ? 'selected' : ''; ?>>
                            <?php echo asset_e($loc); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1">
                <label class="form-label small fw-bold mb-1">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="Active" <?php echo $fStatus === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Archived" <?php echo $fStatus === 'Archived' ? 'selected' : ''; ?>>Archived</option>
                    <option value="All" <?php echo $fStatus === 'All' ? 'selected' : ''; ?>>All</option>
                </select>
            </div>
            <?php if ($isSuperAllBranch && $branches): ?>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Branch</label>
                    <select name="branch_id" class="form-select form-select-sm">
                        <option value="0">All Branches</option>
                        <?php foreach ($branches as $br): ?>
                            <option value="<?php echo (int) $br['id']; ?>" <?php echo $fBranch === (int) $br['id'] ? 'selected' : ''; ?>>
                                <?php echo asset_e($br['branch_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>
            <div class="col-md-2 d-flex align-items-end gap-1">
                <button type="submit" class="btn btn-sm btn-primary fw-semibold w-100"><i class="fa-solid fa-filter me-1"></i> Filter</button>
                <a href="index.php?page=asset_items" class="btn btn-sm btn-outline-secondary" title="Reset Filters"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
        </form>
    </div>

    <div class="card-custom">
        <?php echo tprint_header_html($pdo, 'Official Asset Register Report', $printSubtitle); ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div class="d-flex flex-wrap gap-3 small">
                <span>Records: <strong><?php echo count($items); ?></strong></span>
                <span>Total Qty: <strong><?php echo asset_qty_fmt($sumQty); ?></strong></span>
                <span>Purchase Cost: <strong class="text-success"><?php echo asset_money($sumPurchase); ?></strong></span>
                <span>Current Value: <strong class="text-primary"><?php echo asset_money($sumCurrent); ?></strong></span>
            </div>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light">
                    <tr>
                        <th style="width:36px;">#</th>
                        <th>Code</th>
                        <th>Asset Name</th>
                        <th>Category</th>
                        <th class="text-end">Qty &amp; Unit</th>
                        <th>Location / Room</th>
                        <th>Purchase Date</th>
                        <th class="text-end">Unit Cost</th>
                        <th class="text-end">Total Cost</th>
                        <th class="text-end">Current Value</th>
                        <th class="text-center">Condition</th>
                        <th>Assigned To</th>
                        <?php if ($isSuperAllBranch && $branchMap): ?><th>Branch</th><?php endif; ?>
                        <th class="text-center no-print" style="width:140px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($items): foreach ($items as $idx => $it): ?>
                        <tr class="<?php echo $it['status'] === 'Archived' ? 'table-secondary text-muted' : ''; ?>">
                            <td><?php echo $idx + 1; ?></td>
                            <td class="fw-semibold text-nowrap">
                                <?php echo asset_e($it['asset_code']); ?>
                                <?php if ($it['status'] === 'Archived'): ?>
                                    <span class="badge bg-secondary ms-1">Archived</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?php echo asset_e($it['name']); ?></div>
                                <?php if (!empty($it['serial_no'])): ?>
                                    <div class="text-muted" style="font-size:11px;">S/N: <?php echo asset_e($it['serial_no']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($it['vendor_name'])): ?>
                                    <div class="text-muted" style="font-size:11px;">Vendor: <?php echo asset_e($it['vendor_name']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo asset_e($it['category_name'] ?: '-'); ?></td>
                            <td class="text-end text-nowrap fw-semibold">
                                <?php echo asset_qty_fmt($it['quantity']); ?>
                                <span class="text-muted fw-normal"><?php echo asset_e($it['unit']); ?></span>
                            </td>
                            <td><?php echo asset_e($it['location'] ?: '-'); ?></td>
                            <td class="text-nowrap">
                                <?php echo asset_e($it['purchase_date'] ?: '-'); ?>
                                <?php if (!empty($it['warranty_expiry'])): ?>
                                    <div class="text-muted" style="font-size:11px;">War: <?php echo asset_e($it['warranty_expiry']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap"><?php echo asset_money($it['unit_cost']); ?></td>
                            <td class="text-end text-nowrap fw-semibold"><?php echo asset_money($it['total_cost']); ?></td>
                            <td class="text-end text-nowrap fw-semibold"><?php echo asset_money($it['current_value']); ?></td>
                            <td class="text-center"><?php echo asset_condition_badge((string) $it['condition_status']); ?></td>
                            <td><?php echo asset_e($it['assigned_to'] ?: '-'); ?></td>
                            <?php if ($isSuperAllBranch && $branchMap): ?>
                                <td><?php echo asset_e($branchMap[(int) ($it['branch_id'] ?? 0)] ?? 'All'); ?></td>
                            <?php endif; ?>
                            <td class="text-center no-print text-nowrap">
                                <?php if ($canMaint): ?>
                                    <a href="index.php?page=asset_maintenance&amp;asset_id=<?php echo (int) $it['id']; ?>" class="btn btn-sm btn-outline-warning text-dark" title="Log Maintenance / Repair">
                                        <i class="fa-solid fa-wrench"></i>
                                    </a>
                                <?php endif; ?>
                                <?php if ($canEdit): ?>
                                    <a href="index.php?page=asset_items&amp;view=edit&amp;id=<?php echo (int) $it['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <form method="POST" action="index.php?page=asset_items" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>">
                                        <button type="submit" name="toggle_archive" class="btn btn-sm btn-outline-secondary" title="<?php echo $it['status'] === 'Active' ? 'Archive' : 'Restore Active'; ?>">
                                            <i class="fa-solid <?php echo $it['status'] === 'Active' ? 'fa-box-archive' : 'fa-rotate-left'; ?>"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="POST" action="index.php?page=asset_items" class="d-inline" onsubmit="return confirm('এই Asset রেকর্ডটি মুছে ফেলতে চান?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $it['id']; ?>">
                                        <button type="submit" name="delete_item" class="btn btn-sm btn-outline-danger" title="Delete">
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr>
                            <td colspan="<?php echo ($isSuperAllBranch && $branchMap) ? 14 : 13; ?>" class="text-center text-muted py-4">
                                কোনো Asset পাওয়া যায়নি। <?php if ($canAdd): ?><a href="index.php?page=asset_items&amp;view=add">নতুন Asset যোগ করুন</a>।<?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
                <?php if ($items): ?>
                    <tfoot>
                        <tr class="table-light fw-bold">
                            <td colspan="4">Total (<?php echo count($items); ?> records)</td>
                            <td class="text-end"><?php echo asset_qty_fmt($sumQty); ?></td>
                            <td colspan="3"></td>
                            <td class="text-end"><?php echo asset_money($sumPurchase); ?></td>
                            <td class="text-end"><?php echo asset_money($sumCurrent); ?></td>
                            <td colspan="<?php echo ($isSuperAllBranch && $branchMap) ? 4 : 3; ?>"></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>

        <?php echo asset_print_signature_bar(); ?>
    </div>
<?php endif; ?>
