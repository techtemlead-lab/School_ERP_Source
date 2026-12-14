<?php
// admin/asset_categories.php - Asset Management > Categories
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$ac_msg = $_SESSION['ac_msg'] ?? '';
$ac_err = $_SESSION['ac_err'] ?? '';
unset($_SESSION['ac_msg'], $_SESSION['ac_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_categories', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_categories', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_categories', 'delete');

$iconChoices = [
    'fa-building-columns' => 'Building / Land',
    'fa-chair'            => 'Furniture / Bench',
    'fa-laptop-code'      => 'IT / Computer',
    'fa-flask-vial'       => 'Lab / Library',
    'fa-futbol'           => 'Sports / Cultural',
    'fa-bus'              => 'Transport / Utility',
    'fa-cube'             => 'General Asset',
    'fa-shield-halved'    => 'Security / CCTV',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ac_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=asset_categories');
        exit();
    }

    if (isset($_POST['save_category'])) {
        $id          = (int) ($_POST['id'] ?? 0);
        $name        = trim((string) ($_POST['name'] ?? ''));
        $nameBn      = trim((string) ($_POST['name_bn'] ?? ''));
        $code        = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_POST['code'] ?? ''))));
        $desc        = trim((string) ($_POST['description'] ?? ''));
        $defLife     = isset($_POST['default_useful_life']) && $_POST['default_useful_life'] !== '' ? max(0, (int) $_POST['default_useful_life']) : 5;
        $defRate     = max(0.0, min(100.0, round((float) ($_POST['default_depreciation_rate'] ?? 10.0), 2)));
        $iconClass   = trim((string) ($_POST['icon_class'] ?? 'fa-cube'));
        if (!array_key_exists($iconClass, $iconChoices)) {
            $iconClass = 'fa-cube';
        }
        $status      = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($id > 0 && !$canEdit) {
            $_SESSION['ac_err'] = 'আপনার ক্যাটাগরি এডিট করার অনুমতি নেই।';
        } elseif ($id === 0 && !$canAdd) {
            $_SESSION['ac_err'] = 'আপনার নতুন ক্যাটাগরি যোগ করার অনুমতি নেই।';
        } elseif ($name === '') {
            $_SESSION['ac_err'] = 'Category Name খালি রাখা যাবে না।';
        } else {
            $name   = mb_substr($name, 0, 120);
            $nameBn = $nameBn !== '' ? mb_substr($nameBn, 0, 150) : null;
            $code   = $code !== '' ? substr($code, 0, 30) : null;
            $desc   = $desc !== '' ? mb_substr($desc, 0, 255) : null;

            if ($id > 0) {
                $stmt = $pdo->prepare(
                    "UPDATE asset_categories
                     SET name=?, name_bn=?, code=?, description=?, default_useful_life=?, default_depreciation_rate=?, icon_class=?, status=?
                     WHERE id=?"
                );
                $stmt->execute([$name, $nameBn, $code, $desc, $defLife, $defRate, $iconClass, $status, $id]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Update', "Asset Category আপডেট করা হয়েছে: {$name} (#{$id})");
                }
                $_SESSION['ac_msg'] = 'Asset Category আপডেট করা হয়েছে।';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO asset_categories
                     (name, name_bn, code, description, default_useful_life, default_depreciation_rate, icon_class, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $stmt->execute([$name, $nameBn, $code, $desc, $defLife, $defRate, $iconClass, $status]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Create', "নতুন Asset Category যোগ করা হয়েছে: {$name}");
                }
                $_SESSION['ac_msg'] = 'নতুন Asset Category যোগ করা হয়েছে।';
            }
        }
    } elseif (isset($_POST['toggle_status'])) {
        if (!$canEdit) {
            $_SESSION['ac_err'] = 'আপনার স্ট্যাটাস পরিবর্তন করার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $curStmt = $pdo->prepare("SELECT id, name, status FROM asset_categories WHERE id = ?");
            $curStmt->execute([$id]);
            $cur = $curStmt->fetch(PDO::FETCH_ASSOC);
            if (!$cur) {
                $_SESSION['ac_err'] = 'Category পাওয়া যায়নি।';
            } else {
                $next = $cur['status'] === 'Active' ? 'Inactive' : 'Active';
                $pdo->prepare("UPDATE asset_categories SET status = ? WHERE id = ?")->execute([$next, $id]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Update', "Asset Category স্ট্যাটাস {$next} করা হয়েছে: {$cur['name']}");
                }
                $_SESSION['ac_msg'] = "স্ট্যাটাস {$next} করা হয়েছে।";
            }
        }
    } elseif (isset($_POST['delete_category'])) {
        if (!$canDelete) {
            $_SESSION['ac_err'] = 'আপনার ক্যাটাগরি মুছে ফেলার অনুমতি নেই।';
        } else {
            $id = (int) ($_POST['id'] ?? 0);
            $chk = $pdo->prepare("SELECT COUNT(*) FROM asset_items WHERE category_id = ?");
            $chk->execute([$id]);
            if ((int) $chk->fetchColumn() > 0) {
                $_SESSION['ac_err'] = 'এই Category-তে সম্পদ রেকর্ড আছে, তাই মুছে ফেলা যাবে না। চাইলে Inactive করতে পারেন।';
            } else {
                $nmStmt = $pdo->prepare("SELECT name FROM asset_categories WHERE id = ?");
                $nmStmt->execute([$id]);
                $nm = $nmStmt->fetchColumn();
                $pdo->prepare("DELETE FROM asset_categories WHERE id = ?")->execute([$id]);
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Delete', "Asset Category মুছে ফেলা হয়েছে: " . ($nm ?: "#$id"));
                }
                $_SESSION['ac_msg'] = 'Category মুছে ফেলা হয়েছে।';
            }
        }
    }

    header('Location: index.php?page=asset_categories');
    exit();
}

$view = $_GET['view'] ?? 'list';
$editRow = null;
if ($view === 'edit') {
    $editId = (int) ($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT * FROM asset_categories WHERE id = ?");
    $st->execute([$editId]);
    $editRow = $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Branch-scoped item count per category
$itemJoin = 'i.category_id = c.id';
$itemParams = [];
$wBranch = [];
branch_apply_filter($wBranch, $itemParams, 'i.branch_id');
if ($wBranch) {
    $itemJoin .= ' AND ' . implode(' AND ', $wBranch);
}

$stList = $pdo->prepare(
    "SELECT c.*,
            COUNT(i.id) AS total_items,
            SUM(CASE WHEN i.status = 'Active' THEN 1 ELSE 0 END) AS active_items,
            COALESCE(SUM(CASE WHEN i.status = 'Active' THEN i.current_value ELSE 0 END), 0) AS total_value
     FROM asset_categories c
     LEFT JOIN asset_items i ON ($itemJoin)
     GROUP BY c.id
     ORDER BY c.id ASC"
);
$stList->execute($itemParams);
$categories = $stList->fetchAll(PDO::FETCH_ASSOC);
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';
?>
<?php echo tprint_page_css('portrait', 11); ?>

<?php asset_render_top_nav('asset_categories', $branchDisplay); ?>

<?php if (($view === 'add' && $canAdd) || ($view === 'edit' && $editRow && $canEdit)): ?>
    <?php
    $d = $editRow ?: [
        'id'                        => 0,
        'name'                      => '',
        'name_bn'                   => '',
        'code'                      => '',
        'description'               => '',
        'default_useful_life'       => 5,
        'default_depreciation_rate' => '10.00',
        'icon_class'                => 'fa-cube',
        'status'                    => 'Active',
    ];
    ?>
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold mb-0 text-dark">
                <i class="fa-solid fa-tags text-primary me-2"></i>
                <?php echo $d['id'] > 0 ? 'Edit Asset Category' : 'Add Asset Category'; ?>
            </h5>
            <a href="index.php?page=asset_categories" class="btn btn-sm btn-outline-secondary">
                <i class="fa-solid fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <?php if ($ac_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($ac_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=asset_categories" class="row g-3">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">

            <div class="col-md-5">
                <label class="form-label fw-bold small">Category Name (English) <span class="text-danger">*</span></label>
                <input type="text" name="name" class="form-control" maxlength="120" required
                       value="<?php echo asset_e($d['name']); ?>" placeholder="e.g. Lab &amp; Library">
                <div class="form-text small">ক্যাটাগরির ইংরেজি নাম লিখুন (যেমন: IT Equipment, Science Lab)</div>
            </div>

            <div class="col-md-5">
                <label class="form-label fw-bold small">Category Name (Bangla)</label>
                <input type="text" name="name_bn" class="form-control" maxlength="150"
                       value="<?php echo asset_e($d['name_bn']); ?>" placeholder="যেমন: ল্যাব ও লাইব্রেরি">
                <div class="form-text small">ঐচ্ছিক — বাংলায় নাম লিখলে রিপোর্টে দেখতে সহজ হবে</div>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-bold small">Short Code</label>
                <input type="text" name="code" class="form-control text-uppercase" maxlength="30"
                       value="<?php echo asset_e($d['code']); ?>" placeholder="e.g. LAB">
                <div class="form-text small">৩–৫ অক্ষরের কোড</div>
            </div>

            <div class="col-md-3">
                <label class="form-label fw-bold small">Default Useful Life (Years)</label>
                <input type="number" min="0" max="100" name="default_useful_life" class="form-control"
                       value="<?php echo asset_e($d['default_useful_life'] ?? 5); ?>">
                <div class="form-text small">নতুন সম্পদে অটো সাজেস্ট হবে</div>
            </div>

            <div class="col-md-3">
                <label class="form-label fw-bold small">Default Dep. Rate (% / yr)</label>
                <input type="number" step="0.01" min="0" max="100" name="default_depreciation_rate" class="form-control"
                       value="<?php echo asset_e($d['default_depreciation_rate'] ?? '10.00'); ?>">
            </div>

            <div class="col-md-3">
                <label class="form-label fw-bold small">Category Icon</label>
                <select name="icon_class" class="form-select">
                    <?php foreach ($iconChoices as $ic => $ilbl): ?>
                        <option value="<?php echo asset_e($ic); ?>" <?php echo ($d['icon_class'] ?? 'fa-cube') === $ic ? 'selected' : ''; ?>>
                            <?php echo asset_e($ilbl); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label fw-bold small">Status</label>
                <select name="status" class="form-select">
                    <option value="Active" <?php echo $d['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                    <option value="Inactive" <?php echo $d['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>

            <div class="col-12">
                <label class="form-label fw-bold small">Description</label>
                <input type="text" name="description" class="form-control" maxlength="255"
                       value="<?php echo asset_e($d['description']); ?>" placeholder="Brief description of assets under this category">
            </div>

            <div class="col-12 pt-2">
                <button type="submit" name="save_category" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">
                    <i class="fa-solid fa-floppy-disk me-1"></i> <?php echo $d['id'] > 0 ? 'Update Category' : 'Create Category'; ?>
                </button>
                <a href="index.php?page=asset_categories" class="btn btn-outline-secondary ms-2">Cancel</a>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="card-custom">
        <?php echo tprint_header_html($pdo, 'Asset Categories', 'Total Categories: ' . count($categories)); ?>

        <?php if ($ac_msg): ?><div class="alert alert-success py-2 no-print"><?php echo asset_e($ac_msg); ?></div><?php endif; ?>
        <?php if ($ac_err): ?><div class="alert alert-danger py-2 no-print"><?php echo asset_e($ac_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-1 text-dark d-print-none"><i class="fa-solid fa-tags text-primary me-2"></i>Asset Categories</h5>
                <p class="text-muted mb-0 no-print" style="font-size:13px;">সম্পদের শ্রেণিবিন্যাস ও ক্যাটাগরি ভিত্তিক অবচয় (Depreciation) নীতি নির্ধারণ করুন।</p>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap no-print">
                <?php if ($canAdd): ?>
                    <a href="index.php?page=asset_categories&amp;view=add" class="btn btn-sm btn-success fw-semibold">
                        <i class="fa-solid fa-plus me-1"></i> Add Category
                    </a>
                <?php endif; ?>
                <a href="index.php?page=asset_items" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-boxes-stacked me-1"></i> Asset Register
                </a>
                <?php echo tprint_controls(['orient' => 'portrait', 'wrap' => false]); ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13.5px;">
                <thead class="table-light">
                    <tr>
                        <th style="width:45px;">#</th>
                        <th style="width:80px;">Code</th>
                        <th>Category Name</th>
                        <th>Description</th>
                        <th class="text-center" style="width:125px;">Dep. Policy</th>
                        <th class="text-center" style="width:105px;">Active Items</th>
                        <th class="text-end" style="width:135px;">Current Value</th>
                        <th class="text-center" style="width:90px;">Status</th>
                        <th class="text-center no-print" style="width:170px;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($categories): foreach ($categories as $idx => $cat):
                        $ic = !empty($cat['icon_class']) ? $cat['icon_class'] : 'fa-cube';
                    ?>
                        <tr>
                            <td><?php echo $idx + 1; ?></td>
                            <td><span class="badge bg-light text-dark border"><?php echo asset_e($cat['code'] ?: '-'); ?></span></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-subtle text-primary p-2"><i class="fa-solid <?php echo asset_e($ic); ?>"></i></span>
                                    <div>
                                        <div class="fw-semibold"><?php echo asset_e($cat['name']); ?></div>
                                        <?php if (!empty($cat['name_bn'])): ?>
                                            <div class="text-muted small"><?php echo asset_e($cat['name_bn']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td class="text-muted small"><?php echo asset_e($cat['description'] ?: '-'); ?></td>
                            <td class="text-center small">
                                <?php echo (int) ($cat['default_useful_life'] ?? 0); ?> yrs /
                                <strong><?php echo number_format((float) ($cat['default_depreciation_rate'] ?? 0), 1); ?>%</strong>
                            </td>
                            <td class="text-center">
                                <a href="index.php?page=asset_items&amp;category_id=<?php echo (int) $cat['id']; ?>" class="badge bg-primary text-decoration-none">
                                    <?php echo (int) $cat['active_items']; ?>
                                </a>
                                <?php if ((int) $cat['total_items'] > (int) $cat['active_items']): ?>
                                    <div class="text-muted" style="font-size:11px;">(Total: <?php echo (int) $cat['total_items']; ?>)</div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end fw-semibold"><?php echo asset_money($cat['total_value']); ?></td>
                            <td class="text-center">
                                <?php if ($cat['status'] === 'Active'): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle">Active</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle">Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center no-print text-nowrap">
                                <?php if ($canEdit): ?>
                                    <a href="index.php?page=asset_categories&amp;view=edit&amp;id=<?php echo (int) $cat['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit">
                                        <i class="fa-solid fa-pen-to-square"></i>
                                    </a>
                                    <form method="POST" action="index.php?page=asset_categories" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $cat['id']; ?>">
                                        <button type="submit" name="toggle_status" class="btn btn-sm btn-outline-warning text-dark" title="Toggle Active/Inactive">
                                            <i class="fa-solid fa-power-off"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($canDelete): ?>
                                    <form method="POST" action="index.php?page=asset_categories" class="d-inline" onsubmit="return confirm('এই Category টি মুছে ফেলতে চান?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $cat['id']; ?>">
                                        <button type="submit" name="delete_category" class="btn btn-sm btn-outline-danger" title="Delete" <?php echo (int) $cat['total_items'] > 0 ? 'disabled' : ''; ?>>
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">কোনো Category পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
