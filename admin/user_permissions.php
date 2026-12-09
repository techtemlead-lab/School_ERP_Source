<?php
// admin/user_permissions.php - User Management > User Permission
// শুধুমাত্র Super Admin এই পেজ দেখতে/ব্যবহার করতে পারবে — এখান থেকে একজন
// system_user (Admin/Accountant/HR/Data Entry Operator/Demo ইত্যাদি) কে
// sidebar-এর কোন কোন মেনু/সাবমেনু পেজে এক্সেস দেওয়া হবে তা সিলেক্ট করা যায়।
//
// এক্সেস আসলে বন্ধ হয় admin/index.php-এর রাউটারে (perm_page_allowed চেক) —
// এখানে শুধু কোন পেজ allowed সেটা সেভ করা হয়। ঠিক সেভাবেই sidebar.php-এ
// module-level এ perm_module_allowed() দিয়ে হোল মডিউল hide করা হয়।

$is_super_admin = !empty($_SESSION['is_super_admin']);
$is_admin_type  = !$is_super_admin && ($_SESSION['user_role'] ?? '') === 'Admin';
if (!$is_super_admin && !$is_admin_type) {
    echo '<div class="card-custom"><div class="alert alert-danger mb-0"><i class="fa-solid fa-lock me-2"></i>শুধুমাত্র <b>Super Admin</b> বা <b>Admin</b> User Permission অ্যাক্সেস করতে পারবে।</div></div>';
    return;
}
$my_branch_id = branch_current_id();
$my_system_uid = (int) ($_SESSION['system_user_id'] ?? 0);
// Admin টাইপ ইউজার অন্য ইউজার/Role-এর পারমিশন সেট করতে পারে, কিন্তু 'Admin' টাইপ ইউজার/Role-এর নয়
// (নিজেকে বা অন্য Admin-কে আটকানো/ক্ষমতা বাড়ানো শুধু Super Admin পারবে)।

perm_ensure_tables($pdo);

$up_err = $_SESSION['up_err'] ?? '';
$up_msg = $_SESSION['up_msg'] ?? '';
unset($_SESSION['up_err'], $_SESSION['up_msg']);

function upv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$menu_tree = require __DIR__ . '/inc/menu_permissions_tree.php';

// -----------------------------------------------------------
// সেভ (POST)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_permissions'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['up_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=user_permissions');
        exit();
    }

    $uid = (int) ($_POST['uid'] ?? 0);
    $chk = $pdo->prepare("SELECT id, branch_id, username, user_type FROM system_users WHERE id = ?");
    $chk->execute([$uid]);
    $chk_row = $chk->fetch();
    if (!$chk_row) {
        $_SESSION['up_err'] = 'ইউজার খুঁজে পাওয়া যায়নি।';
        header('Location: index.php?page=user_permissions');
        exit();
    }
    if ($is_admin_type && ($chk_row['user_type'] === 'Admin' || $chk_row['user_type'] === 'Demo' || $uid === $my_system_uid || ($my_branch_id === null && !empty(branch_list_active($pdo))) || ($my_branch_id !== null && (int) ($chk_row['branch_id'] ?? 0) !== $my_branch_id))) {
        $_SESSION['up_err'] = 'নিজের, Admin/Demo ইউজারের অথবা অন্য ব্রাঞ্চের পারমিশন পরিবর্তন করার অনুমতি নেই।';
        header('Location: index.php?page=user_permissions');
        exit();
    }

    $restricted = isset($_POST['restricted']) ? 1 : 0;
    if (!perm_is_privileged_role((string) ($chk_row['user_type'] ?? ''))) {
        $role_rows_chk = perm_role_allowed_rows($pdo, (string) $chk_row['user_type']);
        if ($role_rows_chk === null) {
            $restricted = 1;
        }
    }
    $keys   = is_array($_POST['perm_keys'] ?? null) ? $_POST['perm_keys'] : [];
    $p_add  = array_map('strval', (array) ($_POST['perm_add'] ?? []));
    $p_edit = array_map('strval', (array) ($_POST['perm_edit'] ?? []));
    $p_del  = array_map('strval', (array) ($_POST['perm_del'] ?? []));

    try {
        perm_save_user_permissions($pdo, $uid, $restricted, $keys, $p_add, $p_edit, $p_del);
        if (function_exists('sec_log_activity')) {
            sec_log_activity($pdo, 'User Management', 'Update', "ইউজার পারমিশন আপডেট: " . ($chk_row['username'] ?? "#$uid"));
        }
        $_SESSION['up_msg'] = 'পারমিশন সেভ হয়েছে।';
    } catch (Throwable $e) {
        $_SESSION['up_err'] = 'পারমিশন সেভ করতে সমস্যা হয়েছে।';
    }
    header('Location: index.php?page=user_permissions&uid=' . $uid);
    exit();
}

// -----------------------------------------------------------
// Role অনুযায়ী সেভ / Custom Role তৈরি ও ডিলিট (POST) — শুধুমাত্র Super Admin
// -----------------------------------------------------------
$perm_roles = $is_super_admin ? perm_all_roles($pdo) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_role'])) {
    if (!$is_super_admin) {
        $_SESSION['up_err'] = 'Custom Role তৈরি করার অনুমতি শুধুমাত্র Super Admin-এর।';
        header('Location: index.php?page=user_permissions');
        exit();
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['up_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }
    $new_role = trim((string) ($_POST['new_role_name'] ?? ''));
    $new_desc = trim((string) ($_POST['new_role_desc'] ?? ''));
    $new_desc = function_exists('mb_substr') ? mb_substr($new_desc, 0, 150, 'UTF-8') : substr($new_desc, 0, 150);

    $dup = false;
    foreach ($perm_roles as $er) {
        if (strcasecmp($er, $new_role) === 0) {
            $dup = true;
            break;
        }
    }

    if (!preg_match('/^[A-Za-z0-9 _-]{2,30}$/', $new_role)) {
        $_SESSION['up_err'] = 'Role-এর নাম ২ থেকে ৩০ অক্ষরের ইংরেজি বর্ণ, সংখ্যা, স্পেস, হাইফেন বা আন্ডারস্কোর হতে হবে।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }
    if ($dup) {
        $_SESSION['up_err'] = 'এই নামে একটি Role ইতিমধ্যেই আছে।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }

    try {
        $pdo->prepare("INSERT INTO system_roles (role_name, description, is_system) VALUES (?, ?, 0)")
            ->execute([$new_role, $new_desc !== '' ? $new_desc : null]);
        if (function_exists('sec_log_activity')) {
            sec_log_activity($pdo, 'User Management', 'Create', "নতুন Custom Role তৈরি: {$new_role}");
        }
        $_SESSION['up_msg'] = "নতুন Custom Role '{$new_role}' তৈরি হয়েছে। এখন নিচে থেকে এর পারমিশন নির্ধারণ করুন।";
        header('Location: index.php?page=user_permissions&mode=role&role=' . urlencode($new_role));
    } catch (Throwable $e) {
        $_SESSION['up_err'] = 'Custom Role তৈরি করতে সমস্যা হয়েছে।';
        header('Location: index.php?page=user_permissions&mode=role');
    }
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_role'])) {
    if (!$is_super_admin) {
        $_SESSION['up_err'] = 'Custom Role ডিলিট করার অনুমতি শুধুমাত্র Super Admin-এর।';
        header('Location: index.php?page=user_permissions');
        exit();
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['up_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }
    $del_role = trim((string) ($_POST['delete_role_name'] ?? ''));
    $sr_st = $pdo->prepare("SELECT role_name, is_system FROM system_roles WHERE role_name = ? LIMIT 1");
    $sr_st->execute([$del_role]);
    $sr_row = $sr_st->fetch(PDO::FETCH_ASSOC);

    if (!$sr_row) {
        $_SESSION['up_err'] = 'Role খুঁজে পাওয়া যায়নি।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }
    if (!empty($sr_row['is_system']) || perm_is_privileged_role($del_role)) {
        $_SESSION['up_err'] = 'সিস্টেমের মূল Role ডিলিট করা যাবে না।';
        header('Location: index.php?page=user_permissions&mode=role&role=' . urlencode($del_role));
        exit();
    }

    $uc_st = $pdo->prepare("SELECT COUNT(*) FROM system_users WHERE user_type = ?");
    $uc_st->execute([$del_role]);
    $assigned_cnt = (int) $uc_st->fetchColumn();
    if ($assigned_cnt > 0) {
        $_SESSION['up_err'] = "'{$del_role}' Role-এ এখনো {$assigned_cnt} জন ইউজার যুক্ত আছে। আগে ইউজারদের Role পরিবর্তন বা ডিলিট করুন।";
        header('Location: index.php?page=user_permissions&mode=role&role=' . urlencode($del_role));
        exit();
    }

    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM role_menu_permissions WHERE user_type = ?")->execute([$del_role]);
        $pdo->prepare("DELETE FROM role_permission_settings WHERE user_type = ?")->execute([$del_role]);
        $pdo->prepare("DELETE FROM system_roles WHERE role_name = ? AND is_system = 0")->execute([$del_role]);
        $pdo->commit();
        if (function_exists('sec_log_activity')) {
            sec_log_activity($pdo, 'User Management', 'Delete', "Custom Role ডিলিট: {$del_role}");
        }
        $_SESSION['up_msg'] = "Custom Role '{$del_role}' ডিলিট করা হয়েছে।";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $_SESSION['up_err'] = 'Custom Role ডিলিট করতে সমস্যা হয়েছে।';
    }
    header('Location: index.php?page=user_permissions&mode=role');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_role_permissions'])) {
    if (!$is_super_admin) {
        $_SESSION['up_err'] = 'Role ভিত্তিক গ্লোবাল পারমিশন শুধুমাত্র Super Admin পরিবর্তন করতে পারবেন।';
        header('Location: index.php?page=user_permissions');
        exit();
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['up_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }
    $role = (string) ($_POST['role_type'] ?? '');
    if (!in_array($role, $perm_roles, true)) {
        $_SESSION['up_err'] = 'Role খুঁজে পাওয়া যায়নি।';
        header('Location: index.php?page=user_permissions&mode=role');
        exit();
    }
    $restricted = isset($_POST['restricted']) ? 1 : 0;
    if (!perm_is_privileged_role($role)) {
        $role_rows_chk = perm_role_allowed_rows($pdo, $role);
        if ($role_rows_chk === null) {
            $restricted = 1;
        }
    }
    $keys = $_POST['perm_keys'] ?? [];
    if (!is_array($keys)) $keys = [];
    $valid_keys = perm_valid_page_keys($menu_tree);
    $keys = array_values(array_unique(array_intersect(array_map('strval', $keys), $valid_keys)));
    $p_add  = array_flip(array_map('strval', (array) ($_POST['perm_add'] ?? [])));
    $p_edit = array_flip(array_map('strval', (array) ($_POST['perm_edit'] ?? [])));
    $p_del  = array_flip(array_map('strval', (array) ($_POST['perm_del'] ?? [])));

    try {
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO role_permission_settings (user_type, restricted) VALUES (?, ?) ON DUPLICATE KEY UPDATE restricted = VALUES(restricted)")->execute([$role, $restricted]);
        $pdo->prepare("DELETE FROM role_menu_permissions WHERE user_type = ?")->execute([$role]);
        if ($restricted && $keys) {
            $ins = $pdo->prepare("INSERT INTO role_menu_permissions (user_type, page_key, can_add, can_edit, can_delete) VALUES (?, ?, ?, ?, ?)");
            foreach ($keys as $k) {
                $ins->execute([$role, $k, isset($p_add[$k]) ? 1 : 0, isset($p_edit[$k]) ? 1 : 0, isset($p_del[$k]) ? 1 : 0]);
            }
        }
        $pdo->commit();
        if (function_exists('sec_log_activity')) { sec_log_activity($pdo, 'User Management', 'Update', "Role পারমিশন আপডেট: {$role}"); }
        $_SESSION['up_msg'] = $role . ' Role-এর পারমিশন সেভ হয়েছে।';
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        $_SESSION['up_err'] = 'Role পারমিশন সেভ করতে সমস্যা হয়েছে।';
    }
    header('Location: index.php?page=user_permissions&mode=role&role=' . urlencode($role));
    exit();
}

// -----------------------------------------------------------
// ইউজার লিস্ট + সিলেক্টেড ইউজার
// -----------------------------------------------------------
$u_where = [];
$u_params = [];
if ($is_admin_type) {
    $u_where[] = "user_type NOT IN ('Admin', 'Demo')";
    $u_where[] = "id != ?";
    $u_params[] = $my_system_uid;
    branch_apply_filter($u_where, $u_params, 'branch_id');
}
$u_sql = "SELECT id, username, user_type, status FROM system_users"
    . ($u_where ? " WHERE " . implode(' AND ', $u_where) : "")
    . " ORDER BY user_type ASC, username ASC";
$u_st = $pdo->prepare($u_sql);
$u_st->execute($u_params);
$users = $u_st->fetchAll();

$selected_uid = (int) ($_GET['uid'] ?? 0);
$selected_user = null;
$allowed_keys = [];
$is_restricted = false;

if ($selected_uid) {
    foreach ($users as $u) {
        if ((int) $u['id'] === $selected_uid) { $selected_user = $u; break; }
    }
}
if ($selected_user) {
    $stmt = $pdo->prepare("SELECT permissions_restricted FROM system_users WHERE id = ?");
    $stmt->execute([$selected_uid]);
    $is_restricted = (bool) $stmt->fetchColumn();

    $stmt2 = $pdo->prepare("SELECT page_key FROM user_menu_permissions WHERE system_user_id = ?");
    $stmt2->execute([$selected_uid]);
    $allowed_keys = $stmt2->fetchAll(PDO::FETCH_COLUMN);
}
$mode = ($is_super_admin && ($_GET['mode'] ?? '') === 'role') ? 'role' : 'user';
$selected_role = (string) ($_GET['role'] ?? '');
if (!in_array($selected_role, $perm_roles, true)) { $selected_role = ''; }
$role_users_count = [];
foreach ($pdo->query("SELECT user_type, COUNT(*) c FROM system_users GROUP BY user_type")->fetchAll() as $rc) { $role_users_count[$rc['user_type']] = (int) $rc['c']; }
$user_role_default = null; // ইউজার মোডে: তার Role-এ পারমিশন চালু থাকলে সেই তালিকা
if ($mode === 'role' && $selected_role !== '') {
    $role_keys_now = perm_role_allowed_keys($pdo, $selected_role);
    $is_restricted = $role_keys_now !== null;
    $allowed_keys = $role_keys_now ?? [];
} elseif ($mode === 'user' && $selected_user) {
    $user_role_default = perm_role_allowed_rows($pdo, (string) $selected_user['user_type']);
    if (!perm_is_privileged_role((string) $selected_user['user_type']) && $user_role_default === null) {
        $is_restricted = true;
    }
}
$allowed_lookup = array_flip($allowed_keys);
$action_lookup = [];
if ($mode === 'role' && $selected_role !== '') {
    $action_lookup = perm_role_allowed_rows($pdo, $selected_role) ?? [];
} elseif ($mode === 'user' && $selected_user) {
    $al = $pdo->prepare("SELECT page_key, can_add, can_edit, can_delete FROM user_menu_permissions WHERE system_user_id = ?");
    $al->execute([$selected_uid]);
    foreach ($al->fetchAll() as $r) { $action_lookup[$r['page_key']] = ['add' => (bool) $r['can_add'], 'edit' => (bool) $r['can_edit'], 'delete' => (bool) $r['can_delete']]; }
}
$role_meta = [];
if ($is_super_admin) {
    foreach ($pdo->query("SELECT role_name, description, is_system FROM system_roles")->fetchAll(PDO::FETCH_ASSOC) as $rm) {
        $role_meta[$rm['role_name']] = $rm;
    }
}
$selected_role_meta = ($selected_role !== '' && isset($role_meta[$selected_role])) ? $role_meta[$selected_role] : null;
$selected_role_is_system = $selected_role_meta ? !empty($selected_role_meta['is_system']) : in_array($selected_role, ['Accountant', 'Admin', 'Canteen Staff', 'Data Entry Operator', 'Demo', 'Human Resource', 'Student', 'Teacher'], true);
$show_form = ($mode === 'role') ? ($selected_role !== '') : (bool) $selected_user;
?>
<div class="card-custom">
    <?php if ($up_msg): ?><div class="alert alert-success py-2"><?php echo upv($up_msg); ?></div><?php endif; ?>
    <?php if ($up_err): ?><div class="alert alert-danger py-2"><?php echo upv($up_err); ?></div><?php endif; ?>

    <ul class="nav nav-pills mb-3">
        <li class="nav-item"><a class="nav-link <?php echo $mode === 'user' ? 'active' : ''; ?>" href="index.php?page=user_permissions"><i class="fa-solid fa-user me-1"></i> ইউজার অনুযায়ী</a></li>
        <?php if ($is_super_admin): ?>
        <li class="nav-item"><a class="nav-link <?php echo $mode === 'role' ? 'active' : ''; ?>" href="index.php?page=user_permissions&mode=role"><i class="fa-solid fa-user-shield me-1"></i> Role অনুযায়ী</a></li>
        <?php endif; ?>
    </ul>

    <?php if ($mode === 'role'): ?>
    <div class="row g-3 mb-3 align-items-start">
        <div class="col-md-5 col-lg-4">
            <label class="form-label fw-bold" style="font-size:13px;">Role সিলেক্ট করুন</label>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="user_permissions">
                <input type="hidden" name="mode" value="role">
                <select name="role" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">-- Role সিলেক্ট করুন --</option>
                    <?php foreach ($perm_roles as $pr): ?>
                        <?php $is_sys_tag = (!isset($role_meta[$pr]) || !empty($role_meta[$pr]['is_system'])) ? '' : ' [Custom]'; ?>
                        <option value="<?php echo upv($pr); ?>" <?php echo $selected_role === $pr ? 'selected' : ''; ?>><?php echo upv($pr . $is_sys_tag); ?> (<?php echo (int) ($role_users_count[$pr] ?? 0); ?> জন ইউজার)</option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if ($selected_role !== ''): ?>
                <div class="mt-2 d-flex flex-wrap align-items-center gap-2">
                    <?php if ($selected_role_is_system): ?>
                        <span class="badge bg-secondary">System Role</span>
                    <?php else: ?>
                        <span class="badge bg-primary">Custom Role</span>
                        <?php $sel_role_cnt = (int) ($role_users_count[$selected_role] ?? 0); ?>
                        <?php if ($sel_role_cnt > 0): ?>
                            <span class="badge bg-warning text-dark" title="আগে ইউজারদের Role পরিবর্তন করুন"><i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo $sel_role_cnt; ?> জন ইউজার যুক্ত থাকায় ডিলিট করা যাবে না</span>
                        <?php else: ?>
                            <form method="POST" action="index.php?page=user_permissions&mode=role" class="d-inline" onsubmit="return confirm('Custom Role \'<?php echo upv($selected_role); ?>\' ডিলিট করবেন?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="delete_role_name" value="<?php echo upv($selected_role); ?>">
                                <button type="submit" name="delete_role" value="1" class="btn btn-xs btn-sm btn-outline-danger py-0 px-2"><i class="fa-solid fa-trash me-1"></i>Role ডিলিট</button>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if (!empty($selected_role_meta['description'])): ?>
                        <span class="small text-muted"><?php echo upv($selected_role_meta['description']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <div class="text-muted small mt-2">Role-এর পারমিশন ঐ Role-এর সব ইউজারে প্রযোজ্য হবে। কোনো ইউজারের নিজস্ব Restrict (ইউজার অনুযায়ী ট্যাব) চালু থাকলে সেটাই আগে ধরা হবে।</div>
        </div>
        <div class="col-md-7 col-lg-8">
            <div class="border rounded p-2 bg-light">
                <div class="d-flex justify-content-between align-items-center">
                    <span class="fw-bold small"><i class="fa-solid fa-plus-circle text-success me-1"></i>নতুন Custom Role তৈরি করুন</span>
                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" data-bs-toggle="collapse" data-bs-target="#upCreateRoleBox">ফর্ম দেখুন / লুকান</button>
                </div>
                <div id="upCreateRoleBox" class="collapse mt-2">
                    <form method="POST" action="index.php?page=user_permissions&mode=role" class="row g-2 align-items-end">
                        <?php echo csrf_field(); ?>
                        <div class="col-sm-4">
                            <label class="form-label small mb-1 fw-semibold">Role Name <span class="text-danger">*</span></label>
                            <input type="text" name="new_role_name" class="form-control form-control-sm" maxlength="30" placeholder="যেমন: Librarian, Proctor" pattern="[A-Za-z0-9 _-]{2,30}" required>
                        </div>
                        <div class="col-sm-5">
                            <label class="form-label small mb-1 fw-semibold">Description (ঐচ্ছিক)</label>
                            <input type="text" name="new_role_desc" class="form-control form-control-sm" maxlength="150" placeholder="Role-এর সংক্ষিপ্ত বিবরণ">
                        </div>
                        <div class="col-sm-3">
                            <button type="submit" name="create_role" value="1" class="btn btn-sm btn-success w-100"><i class="fa-solid fa-plus me-1"></i>Create Role</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($mode === 'user'): ?>
    <div class="row g-3 mb-3">
        <div class="col-md-5 col-lg-4">
            <label class="form-label fw-bold" style="font-size:13px;">ইউজার সিলেক্ট করুন</label>
            <form method="GET" action="index.php">
                <input type="hidden" name="page" value="user_permissions">
                <select name="uid" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">-- ইউজার সিলেক্ট করুন --</option>
                    <?php foreach ($users as $u): ?>
                        <option value="<?php echo (int) $u['id']; ?>" <?php echo $selected_uid === (int) $u['id'] ? 'selected' : ''; ?>>
                            <?php echo upv($u['user_type']); ?> — <?php echo upv($u['username']); ?><?php echo $u['status'] !== 'Active' ? ' (Inactive)' : ''; ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
            <?php if (!$users): ?>
                <div class="text-muted small mt-2">User Management &gt; User List থেকে আগে একটা ইউজার তৈরি করুন।</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($show_form): ?>
        <form method="POST" action="index.php?page=user_permissions<?php echo $mode === 'role' ? '&mode=role&role=' . urlencode($selected_role) : ''; ?>">
            <?php echo csrf_field(); ?>
            <?php if ($mode === 'role'): ?>
                <input type="hidden" name="save_role_permissions" value="1">
                <input type="hidden" name="role_type" value="<?php echo upv($selected_role); ?>">
            <?php else: ?>
                <input type="hidden" name="save_permissions" value="1">
                <input type="hidden" name="uid" value="<?php echo (int) $selected_uid; ?>">
                <?php if ($user_role_default !== null): ?>
                    <div class="alert alert-info py-2 small">
                        এই ইউজারের Role (<b><?php echo upv($selected_user['user_type']); ?></b>)-এ পারমিশন সেট করা আছে — নিচের Restrict <b>অফ</b> থাকলে সেই Role-এর পারমিশনই প্রযোজ্য। শুধু এই ইউজারের জন্য আলাদা করতে Restrict অন করুন।
                        <button type="button" class="btn btn-sm btn-outline-primary ms-2" onclick="upCopyRole()">Role-এর পারমিশন এখানে কপি করুন</button>
                    </div>
                    <script>var UP_ROLE_ROWS = <?php echo json_encode($user_role_default ? $user_role_default : new stdClass(), JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                    function upCopyRole(){ document.getElementById('upRestrictedToggle').checked = true; document.getElementById('upTreeWrap').classList.remove('opacity-50');
                        if (window.permTreeApplyRows) { window.permTreeApplyRows('up', UP_ROLE_ROWS); } }</script>
                <?php endif; ?>
            <?php endif; ?>

            <?php
                $up_is_priv = ($mode === 'role')
                    ? perm_is_privileged_role($selected_role)
                    : perm_is_privileged_role((string) ($selected_user['user_type'] ?? ''));
                $up_force_locked = ($mode === 'user' && !$up_is_priv && $user_role_default === null);
            ?>
            <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" role="switch" id="upRestrictedToggle" name="restricted" value="1" <?php echo ($is_restricted || $up_force_locked) ? 'checked' : ''; ?> <?php echo $up_force_locked ? 'disabled' : ''; ?> onchange="document.getElementById('upTreeWrap').classList.toggle('opacity-50', !this.checked)">
                <?php if ($up_force_locked): ?><input type="hidden" name="restricted" value="1"><?php endif; ?>
                <label class="form-check-label fw-bold" for="upRestrictedToggle">
                    <?php echo $mode === 'role' ? 'এই Role-এর জন্য Menu Permission সীমাবদ্ধ করুন (Restrict)' : 'এই ইউজারের জন্য Menu Permission সীমাবদ্ধ করুন (Restrict)'; ?>
                </label>
                <div class="text-muted small">
                    <?php if ($mode === 'role'): ?>
                        <?php echo $up_is_priv
                            ? 'অফ থাকলে এই Role-এর ইউজারদের কোনো সীমা থাকবে না। অন করলে নিচে টিক দেওয়া পেজ ছাড়া বাকি সব মেনু লুকানো থাকবে।'
                            : 'নন-অ্যাডমিন স্টাফ Role-এর জন্য সিস্টেম ডিফল্টভাবে লক (Zero-Trust) থাকে: অন করে Role ভিত্তিক নির্দিষ্ট মেনু দিন, অথবা অফ রাখলে প্রতিটি ইউজারের নিজস্ব লকড পারমিশন প্রযোজ্য হবে।'; ?>
                    <?php else: ?>
                        <?php echo $up_force_locked
                            ? 'নিরাপত্তার স্বার্থে নন-অ্যাডমিন স্টাফ ইউজার ডিফল্টভাবে লক থাকে — নিচে শুধু যেসব পেজে টিক দেবেন, ইউজার কেবল সেগুলোই দেখবে (টিক না দিলে শুধু ড্যাশবোর্ড দেখবে)।'
                            : 'অফ থাকলে এই ইউজার তার Role-এর পারমিশন অনুযায়ী মেনু দেখবে। অন করলে শুধু নিচে টিক দেওয়া পেজগুলোই দেখতে পাবে।'; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div id="upTreeWrap" class="<?php echo $is_restricted ? '' : 'opacity-50'; ?>">
                <?php perm_render_tree_matrix($menu_tree, $allowed_lookup, $action_lookup, 'up'); ?>
            </div>

            <div class="mt-3">
                <button type="submit" class="btn btn-success"><i class="fa-solid fa-floppy-disk me-1"></i> পারমিশন সেভ করুন</button>
            </div>
        </form>
    <?php elseif ($mode === 'role'): ?>
        <div class="text-muted">উপরে থেকে একটা Role সিলেক্ট করুন।</div>
    <?php elseif ($users): ?>
        <div class="text-muted">উপরে থেকে একজন ইউজার সিলেক্ট করুন।</div>
    <?php endif; ?>
</div>
