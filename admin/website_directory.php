<?php
// admin/website_directory.php - Website Module > Teachers & Staff Categories & Serial Ordering
require_once __DIR__ . '/../config/portal_access.php';
erp_portal_require_role($pdo, 'admin', 'website_settings');

require_once __DIR__ . '/../config/website_settings.php';
require_once __DIR__ . '/../config/website_directory_categories.php';
require_once __DIR__ . '/../config/avatar_helpers.php';

ws_ensure_schema($pdo);
wdc_ensure_schema($pdo);

$can_edit = function_exists('perm_action_allowed') ? perm_action_allowed($pdo, 'website_settings', 'edit') : true;
$wd_msg = $_SESSION['wd_msg'] ?? '';
$wd_err = $_SESSION['wd_err'] ?? '';
unset($_SESSION['wd_msg'], $_SESSION['wd_err']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['wd_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=website_directory');
        exit();
    }
    if (!$can_edit) {
        $_SESSION['wd_err'] = 'আপনার ওয়েবসাইট ক্যাটাগরি পরিবর্তন করার অনুমতি নেই।';
        header('Location: index.php?page=website_directory');
        exit();
    }

    if (isset($_POST['seed_presets'])) {
        $added = wdc_seed_presets($pdo);
        sec_log_activity($pdo, 'Website', 'Update', "রেকমেন্ডেড শিক্ষক/স্টাফ ক্যাটাগরি লোড করা হয়েছে ({$added}টি নতুন)");
        $_SESSION['wd_msg'] = $added > 0
            ? "{$added}টি রেকমেন্ডেড ক্যাটাগরি (Principal, Senior Teachers, Assistant Teachers, Staff) যোগ করা হয়েছে।"
            : 'রেকমেন্ডেড ক্যাটাগরিগুলো আগেই যোগ করা আছে।';
        header('Location: index.php?page=website_directory');
        exit();
    }

    if (isset($_POST['save_category'])) {
        $cid      = (int) ($_POST['category_id'] ?? 0);
        $name_en  = mb_substr(trim((string) ($_POST['category_name'] ?? '')), 0, 120);
        $name_bn  = mb_substr(trim((string) ($_POST['category_name_bn'] ?? '')), 0, 120);
        $applies  = (string) ($_POST['applies_to'] ?? 'All');
        $layout   = (string) ($_POST['layout_style'] ?? 'grid');
        $order    = max(1, (int) ($_POST['sort_order'] ?? 1));
        $active   = isset($_POST['is_active']) ? 1 : 0;

        if (!in_array($applies, ['All', 'Teachers', 'Staffs', 'Committee'], true)) $applies = 'All';
        if (!in_array($layout, ['spotlight', 'grid'], true)) $layout = 'grid';

        if ($name_en === '') {
            $_SESSION['wd_err'] = 'ক্যাটাগরির ইংরেজি নাম অবশ্যই দিতে হবে।';
        } else {
            if ($cid > 0) {
                $pdo->prepare(
                    "UPDATE website_staff_categories
                     SET category_name = ?, category_name_bn = ?, applies_to = ?, layout_style = ?, sort_order = ?, is_active = ?
                     WHERE id = ?"
                )->execute([$name_en, $name_bn !== '' ? $name_bn : null, $applies, $layout, $order, $active, $cid]);
                $_SESSION['wd_msg'] = 'ক্যাটাগরি সফলভাবে আপডেট হয়েছে।';
            } else {
                $pdo->prepare(
                    "INSERT INTO website_staff_categories (category_name, category_name_bn, applies_to, layout_style, sort_order, is_active)
                     VALUES (?, ?, ?, ?, ?, ?)"
                )->execute([$name_en, $name_bn !== '' ? $name_bn : null, $applies, $layout, $order, $active]);
                $_SESSION['wd_msg'] = 'নতুন ক্যাটাগরি সফলভাবে তৈরি হয়েছে।';
            }
            wdc_normalize_orders($pdo);
            sec_log_activity($pdo, 'Website', 'Update', "শিক্ষক/স্টাফ ক্যাটাগরি সংরক্ষণ: {$name_en}");
        }
        header('Location: index.php?page=website_directory');
        exit();
    }

    if (isset($_POST['move_category'])) {
        $cid = (int) ($_POST['category_id'] ?? 0);
        $dir = (($_POST['dir'] ?? 'up') === 'down') ? 'down' : 'up';
        if ($cid > 0) {
            wdc_move_category($pdo, $cid, $dir);
            $_SESSION['wd_msg'] = 'ক্যাটাগরির প্রদর্শন সিরিয়াল আপডেট করা হয়েছে।';
        }
        header('Location: index.php?page=website_directory');
        exit();
    }

    if (isset($_POST['delete_category'])) {
        $cid = (int) ($_POST['category_id'] ?? 0);
        if ($cid > 0) {
            $pdo->prepare("UPDATE employees SET website_category_id = NULL, website_cat_order = NULL WHERE website_category_id = ?")->execute([$cid]);
            $pdo->prepare("DELETE FROM website_staff_categories WHERE id = ?")->execute([$cid]);
            wdc_normalize_orders($pdo);
            sec_log_activity($pdo, 'Website', 'Delete', "শিক্ষক/স্টাফ ক্যাটাগরি ডিলিট (#{$cid})");
            $_SESSION['wd_msg'] = 'ক্যাটাগরি মুছে ফেলা হয়েছে এবং সংশ্লিষ্ট সদস্যদের ক্যাটাগরি রিসেট করা হয়েছে।';
        }
        header('Location: index.php?page=website_directory');
        exit();
    }

    if (isset($_POST['save_member_assignments'])) {
        $catMap = is_array($_POST['emp_cat'] ?? null) ? $_POST['emp_cat'] : [];
        $ordMap = is_array($_POST['emp_order'] ?? null) ? $_POST['emp_order'] : [];
        $validCats = array_flip(array_map('intval', $pdo->query("SELECT id FROM website_staff_categories")->fetchAll(PDO::FETCH_COLUMN)));

        $upd = $pdo->prepare("UPDATE employees SET website_category_id = ?, website_cat_order = ? WHERE id = ?");
        $cnt = 0;
        foreach ($catMap as $empIdRaw => $catIdRaw) {
            $empId = (int) $empIdRaw;
            if ($empId <= 0) continue;
            $catId = (int) $catIdRaw;
            if ($catId > 0 && !isset($validCats[$catId])) {
                $catId = 0;
            }
            $ordRaw = trim((string) ($ordMap[$empIdRaw] ?? ''));
            $ordVal = ($ordRaw !== '' && (int) $ordRaw > 0) ? (int) $ordRaw : null;
            $upd->execute([$catId > 0 ? $catId : null, $ordVal, $empId]);
            $cnt++;
        }
        sec_log_activity($pdo, 'Website', 'Update', "শিক্ষক/স্টাফ ক্যাটাগরি ও সিরিয়াল অ্যাসাইনমেন্ট আপডেট ({$cnt} জন)");
        $_SESSION['wd_msg'] = "{$cnt} জন শিক্ষক/স্টাফের ক্যাটাগরি ও সিরিয়াল সফলভাবে সেভ হয়েছে!";
        header('Location: index.php?page=website_directory');
        exit();
    }
}

$categories = wdc_list_categories($pdo, false);
$editCat = null;
$editId = (int) ($_GET['edit_cat'] ?? 0);
if ($editId > 0) {
    foreach ($categories as $c) {
        if ((int) $c['id'] === $editId) {
            $editCat = $c;
            break;
        }
    }
}

$employees = $pdo->query(
    "SELECT e.id, e.name, e.type, e.`rank`, e.website_category_id, e.website_cat_order, e.photo_path, e.gender,
            d.title AS designation_title
     FROM employees e
     LEFT JOIN designations d ON d.id = e.designation_id
     WHERE e.status = 'Active' AND e.is_current = 1
     ORDER BY COALESCE(NULLIF(e.website_category_id, 0), 999999) ASC,
              (e.website_cat_order IS NULL OR e.website_cat_order = 0), e.website_cat_order ASC,
              (e.`rank` IS NULL OR e.`rank` = 0), e.`rank` ASC, e.name ASC"
)->fetchAll(PDO::FETCH_ASSOC);

$ws = ws_get($pdo);
$h = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$nextSort = count($categories) + 1;
?>

<div class="card-custom mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="fa-solid fa-people-group me-2"></i>Teachers &amp; Staff Website Categories &amp; Order</h4>
            <p class="text-muted small mb-0">পাবলিক ওয়েবসাইটে অধ্যক্ষ/উপাধ্যক্ষ, সিনিয়র শিক্ষক, সহকারী শিক্ষক ও স্টাফদের আলাদা ক্যাটাগরি তৈরি করে উপর-নিচ সিরিয়াল অনুযায়ী সাজান।</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if ($can_edit): ?>
                <form method="POST" action="index.php?page=website_directory" class="d-inline">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="seed_presets" value="1">
                    <button type="submit" class="btn btn-sm btn-success fw-bold">
                        <i class="fa-solid fa-wand-magic-sparkles me-1"></i>Load Recommended Categories
                    </button>
                </form>
            <?php endif; ?>
            <a href="index.php?page=website_settings" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-sliders me-1"></i>Website Settings</a>
            <a href="../teachers.php" target="_blank" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Preview Teachers Page</a>
        </div>
    </div>

    <?php if ($wd_msg): ?><div class="alert alert-success py-2"><?php echo $h($wd_msg); ?></div><?php endif; ?>
    <?php if ($wd_err): ?><div class="alert alert-danger py-2"><?php echo $h($wd_err); ?></div><?php endif; ?>

    <!-- ১. ক্যাটাগরি তৈরি ও সিরিয়াল -->
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card border h-100">
                <div class="card-header bg-light fw-bold">
                    <i class="fa-solid fa-folder-plus me-1 text-primary"></i>
                    <?php echo $editCat ? 'Edit Category #' . (int) $editCat['id'] : 'Add New Category'; ?>
                </div>
                <div class="card-body">
                    <form method="POST" action="index.php?page=website_directory">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="save_category" value="1">
                        <input type="hidden" name="category_id" value="<?php echo (int) ($editCat['id'] ?? 0); ?>">
                        <div class="mb-2">
                            <label class="form-label small fw-bold">Category Name (English) *</label>
                            <input type="text" name="category_name" class="form-control form-control-sm" required placeholder="e.g. Principal & Vice Principal" value="<?php echo $h($editCat['category_name'] ?? ''); ?>">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small fw-bold">Category Name (বাংলা)</label>
                            <input type="text" name="category_name_bn" class="form-control form-control-sm" placeholder="যেমন: অধ্যক্ষ ও উপাধ্যক্ষ" value="<?php echo $h($editCat['category_name_bn'] ?? ''); ?>">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Applies To</label>
                                <?php $appVal = $editCat['applies_to'] ?? 'All'; ?>
                                <select name="applies_to" class="form-select form-select-sm">
                                    <option value="All" <?php echo $appVal === 'All' ? 'selected' : ''; ?>>All Members</option>
                                    <option value="Teachers" <?php echo $appVal === 'Teachers' ? 'selected' : ''; ?>>Teachers Only</option>
                                    <option value="Staffs" <?php echo $appVal === 'Staffs' ? 'selected' : ''; ?>>Staffs Only</option>
                                    <option value="Committee" <?php echo $appVal === 'Committee' ? 'selected' : ''; ?>>Committee / Board</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Row / Display Style</label>
                                <?php $layVal = $editCat['layout_style'] ?? 'grid'; ?>
                                <select name="layout_style" class="form-select form-select-sm">
                                    <option value="spotlight" <?php echo $layVal === 'spotlight' ? 'selected' : ''; ?>>Spotlight Row (Centered — Principal/VP)</option>
                                    <option value="grid" <?php echo $layVal === 'grid' ? 'selected' : ''; ?>>Standard Grid (Teachers / Staff)</option>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 align-items-center mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-bold">Vertical Serial Order</label>
                                <input type="number" name="sort_order" min="1" class="form-control form-control-sm" value="<?php echo (int) ($editCat['sort_order'] ?? $nextSort); ?>">
                            </div>
                            <div class="col-md-6 pt-3">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="wdActiveChk" name="is_active" value="1" <?php echo (!isset($editCat['is_active']) || !empty($editCat['is_active'])) ? 'checked' : ''; ?>>
                                    <label class="form-check-label small fw-bold" for="wdActiveChk">Active on Website</label>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm fw-bold flex-fill" <?php echo $can_edit ? '' : 'disabled'; ?>>
                                <i class="fa-solid fa-floppy-disk me-1"></i><?php echo $editCat ? 'Update Category' : 'Add Category'; ?>
                            </button>
                            <?php if ($editCat): ?>
                                <a href="index.php?page=website_directory" class="btn btn-outline-secondary btn-sm">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="card border h-100">
                <div class="card-header bg-light d-flex justify-content-between align-items-center">
                    <span class="fw-bold"><i class="fa-solid fa-arrow-down-short-wide me-1 text-primary"></i>Categories Display Order (Top → Bottom)</span>
                    <span class="badge bg-secondary"><?php echo count($categories); ?> Categories</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th style="width:70px;">Order</th>
                                <th>Category Title</th>
                                <th>Layout</th>
                                <th>Members</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$categories): ?>
                            <tr><td colspan="5" class="text-center text-muted py-4">কোনো ক্যাটাগরি নেই। ডানে/উপরে <b>Load Recommended Categories</b> বাটনে ক্লিক করুন অথবা নতুন ক্যাটাগরি তৈরি করুন।</td></tr>
                        <?php endif; ?>
                        <?php foreach ($categories as $idx => $cat): ?>
                            <tr class="<?php echo empty($cat['is_active']) ? 'table-secondary text-muted' : ''; ?>">
                                <td>
                                    <div class="d-flex align-items-center gap-1">
                                        <span class="badge bg-dark"><?php echo (int) $cat['sort_order']; ?></span>
                                        <?php if ($can_edit): ?>
                                            <div class="btn-group btn-group-sm">
                                                <form method="POST" action="index.php?page=website_directory" class="d-inline">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="move_category" value="1">
                                                    <input type="hidden" name="category_id" value="<?php echo (int) $cat['id']; ?>">
                                                    <input type="hidden" name="dir" value="up">
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-1" <?php echo $idx === 0 ? 'disabled' : ''; ?> title="Move Up">▲</button>
                                                </form>
                                                <form method="POST" action="index.php?page=website_directory" class="d-inline">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="move_category" value="1">
                                                    <input type="hidden" name="category_id" value="<?php echo (int) $cat['id']; ?>">
                                                    <input type="hidden" name="dir" value="down">
                                                    <button type="submit" class="btn btn-outline-secondary btn-sm py-0 px-1" <?php echo $idx === count($categories) - 1 ? 'disabled' : ''; ?> title="Move Down">▼</button>
                                                </form>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold"><?php echo $h($cat['category_name']); ?></div>
                                    <?php if (!empty($cat['category_name_bn'])): ?>
                                        <div class="text-muted"><?php echo $h($cat['category_name_bn']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($cat['layout_style'] === 'spotlight'): ?>
                                        <span class="badge bg-warning text-dark">Spotlight Row</span>
                                    <?php else: ?>
                                        <span class="badge bg-info text-dark">Grid</span>
                                    <?php endif; ?>
                                    <span class="badge bg-light text-dark border"><?php echo $h($cat['applies_to']); ?></span>
                                </td>
                                <td><span class="badge bg-primary"><?php echo (int) $cat['member_count']; ?></span></td>
                                <td class="text-end text-nowrap">
                                    <a href="index.php?page=website_directory&edit_cat=<?php echo (int) $cat['id']; ?>" class="btn btn-sm btn-outline-primary py-0 px-2" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <?php if ($can_edit): ?>
                                        <form method="POST" action="index.php?page=website_directory" class="d-inline" onsubmit="return confirm('এই ক্যাটাগরিটি মুছে ফেলবেন?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="delete_category" value="1">
                                            <input type="hidden" name="category_id" value="<?php echo (int) $cat['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ২. শিক্ষক ও স্টাফদের ক্যাটাগরি এবং সিরিয়াল অ্যাসাইন -->
<div class="card-custom">
    <form method="POST" action="index.php?page=website_directory">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="save_member_assignments" value="1">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-bold mb-0"><i class="fa-solid fa-list-ol me-2 text-success"></i>Assign Members to Categories &amp; Within-Category Serial</h5>
                <div class="small text-muted">প্রতিটি ক্যাটাগরির ভেতরে ছোট সিরিয়াল নম্বর (১, ২, ৩...) আগে দেখাবে। ফাঁকা রাখলে HR Rank অনুযায়ী দেখাবে।</div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <input type="search" id="wdMemberSearch" class="form-control form-control-sm" style="width:190px;" placeholder="নাম বা পদবি খুঁজুন...">
                <select id="wdTypeFilter" class="form-select form-select-sm" style="width:150px;">
                    <option value="">All Types</option>
                    <option value="Teachers">Teachers</option>
                    <option value="Staffs">Staffs</option>
                    <option value="Board Of Directors">Board Of Directors</option>
                    <option value="Academic Committee">Academic Committee</option>
                </select>
                <button type="submit" class="btn btn-success btn-sm fw-bold" <?php echo $can_edit ? '' : 'disabled'; ?>>
                    <i class="fa-solid fa-check me-1"></i>Save All Assignments
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 small" id="wdMembersTable">
                <thead class="table-light">
                    <tr>
                        <th>Member</th>
                        <th>Type &amp; Designation</th>
                        <th style="width:80px;">HR Rank</th>
                        <th style="width:270px;">Website Category</th>
                        <th style="width:140px;">Serial in Category</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!$employees): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">কোনো সক্রিয় শিক্ষক বা স্টাফ পাওয়া যায়নি।</td></tr>
                <?php endif; ?>
                <?php foreach ($employees as $emp):
                    $av = av_resolve_photo($emp, $ws, true);
                    $curCatId = (int) ($emp['website_category_id'] ?? 0);
                    $curOrd   = $emp['website_cat_order'] !== null && (int) $emp['website_cat_order'] > 0 ? (int) $emp['website_cat_order'] : '';
                    $blob     = mb_strtolower(trim(($emp['name'] ?? '') . ' ' . ($emp['designation_title'] ?? '')), 'UTF-8');
                ?>
                    <tr data-type="<?php echo $h($emp['type']); ?>" data-search="<?php echo $h($blob); ?>">
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <img src="<?php echo $h($av['src']); ?>" alt="" style="width:36px;height:36px;object-fit:cover;border-radius:8px;background:#f1f5f9;">
                                <div class="fw-bold"><?php echo $h($emp['name']); ?></div>
                            </div>
                        </td>
                        <td>
                            <span class="badge bg-light text-dark border"><?php echo $h($emp['type']); ?></span>
                            <div class="text-muted mt-1"><?php echo $h($emp['designation_title'] ?: '—'); ?></div>
                        </td>
                        <td class="text-center"><span class="badge bg-secondary"><?php echo (int) ($emp['rank'] ?? 0); ?></span></td>
                        <td>
                            <select name="emp_cat[<?php echo (int) $emp['id']; ?>]" class="form-select form-select-sm" <?php echo $can_edit ? '' : 'disabled'; ?>>
                                <option value="0">— Uncategorized (Default Order) —</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo (int) $cat['id']; ?>" <?php echo $curCatId === (int) $cat['id'] ? 'selected' : ''; ?>>
                                        <?php echo (int) $cat['sort_order'] . '. ' . $h($cat['category_name']); ?>
                                        <?php echo !empty($cat['category_name_bn']) ? ' (' . $h($cat['category_name_bn']) . ')' : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input type="number" name="emp_order[<?php echo (int) $emp['id']; ?>]" min="1" class="form-control form-control-sm" placeholder="Auto (HR Rank)" value="<?php echo $h($curOrd); ?>" <?php echo $can_edit ? '' : 'disabled'; ?>>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($employees && $can_edit): ?>
            <div class="mt-3 text-end">
                <button type="submit" class="btn btn-success fw-bold px-4">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save All Assignments
                </button>
            </div>
        <?php endif; ?>
    </form>
</div>

<script>
(function () {
    const qInp = document.getElementById('wdMemberSearch');
    const tSel = document.getElementById('wdTypeFilter');
    const rows = document.querySelectorAll('#wdMembersTable tbody tr[data-type]');
    function applyFilter() {
        const q = (qInp?.value || '').toLowerCase().trim();
        const t = tSel?.value || '';
        rows.forEach(function (tr) {
            const okT = !t || tr.getAttribute('data-type') === t;
            const okQ = !q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1;
            tr.style.display = (okT && okQ) ? '' : 'none';
        });
    }
    if (qInp) qInp.addEventListener('input', applyFilter);
    if (tSel) tSel.addEventListener('change', applyFilter);
})();
</script>
