<?php
// admin/users_list.php - User Management > User List (স্ক্রিনশট অনুযায়ী)
// এখানে Admin/Teacher/Student/Accountant/HR/Data Entry Operator/Demo টাইপের সিস্টেম ইউজার
// তৈরি, লিস্ট, এডিট ও ডিলিট করা যায়। প্রতিটা ইউজার username/password দিয়ে লগইন করবে।
// Super Admin এবং system_users এর 'Admin' টাইপ — দুজনেই এই পেজ দেখতে/ব্যবহার করতে পারবে।
// তবে 'Demo' ইউজার শুধু Super Admin-ই তৈরি করতে পারবে (নিচে ফর্মে আলাদাভাবে হ্যান্ডেল করা হয়েছে)।

// পুরনো সেশনে (এই ফিচার আসার আগে লগইন করা) is_super_admin সেট নাই — সেক্ষেত্রে
// ব্যাকওয়ার্ড-কম্প্যাটিবিলিটির জন্য Super Admin হিসেবেই ধরা হচ্ছে
$is_super_admin = !empty($_SESSION['is_super_admin']);
$is_admin_type  = ($_SESSION['user_role'] ?? '') === 'Admin'; // system_users এর 'Admin' টাইপ (Super Admin না)
if (!$is_super_admin && !$is_admin_type) {
    echo '<div class="card-custom"><div class="alert alert-danger mb-0"><i class="fa-solid fa-lock me-2"></i>শুধুমাত্র <b>Super Admin</b> অথবা <b>Admin</b> User Management অ্যাক্সেস করতে পারবেন।</div></div>';
    return;
}
$my_branch_id = branch_current_id();
$my_system_uid = (int) ($_SESSION['system_user_id'] ?? 0);
$ul_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'users_list') : (function_exists('perm_action_allowed') ? perm_action_allowed($pdo, 'users_list', 'add') : true);
$ul_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'users_list') : (function_exists('perm_action_allowed') ? perm_action_allowed($pdo, 'users_list', 'edit') : true);
$ul_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'users_list') : (function_exists('perm_action_allowed') ? perm_action_allowed($pdo, 'users_list', 'delete') : true);

$ul_err = $_SESSION['ul_err'] ?? '';
$ul_msg = $_SESSION['ul_msg'] ?? '';
unset($_SESSION['ul_err'], $_SESSION['ul_msg']);

// -----------------------------------------------------------
// টেবিল না থাকলে অটো তৈরি (self-healing migration)
// -----------------------------------------------------------
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS system_users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL,
        user_type VARCHAR(30) NOT NULL,
        username VARCHAR(100) NOT NULL UNIQUE,
        email VARCHAR(150) NULL,
        password VARCHAR(255) NOT NULL,
        status VARCHAR(20) NOT NULL DEFAULT 'Active',
        expires_at DATETIME NULL,
        last_login DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// পুরনো ডাটাবেজে expires_at কলাম না থাকলে যোগ করা (Demo/Trial User Expiry ফিচার)
function ul_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $chk = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $chk->execute([$table, $column]);
    if (!$chk->fetch()) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}
ul_ensure_column($pdo, 'system_users', 'expires_at', 'DATETIME NULL AFTER status');
ul_ensure_column($pdo, 'system_users', 'full_name', 'VARCHAR(120) NULL AFTER username');
ul_ensure_column($pdo, 'system_users', 'role_title', 'VARCHAR(80) NULL AFTER full_name');
perm_ensure_tables($pdo);

function ulv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$user_types = perm_all_roles($pdo);

// ডিফল্ট Branch — School-এ একাধিক Branch থাকলেও নতুন User তৈরির সময় প্রথম Active
// Branch-টা অটো এসাইন হবে (স্ক্রিনশটে আলাদা Branch ফিল্ড নেই)
$default_branch = $pdo->query("SELECT id, branch_name FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
$default_branch_id = $default_branch ? (int) $default_branch['id'] : null;

// -----------------------------------------------------------
// POST Handlers (Create / Update / Delete)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ul_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=users_list');
        exit();
    }

    if (isset($_POST['save_user'])) {
        $id        = (int) ($_POST['id'] ?? 0);
        if ($id <= 0 && !$ul_can_add) {
            $_SESSION['ul_err'] = 'নতুন User তৈরি করার অনুমতি আপনার নেই।';
            header('Location: index.php?page=users_list');
            exit();
        }
        if ($id > 0 && !$ul_can_edit) {
            $_SESSION['ul_err'] = 'User আপডেট করার অনুমতি আপনার নেই।';
            header('Location: index.php?page=users_list');
            exit();
        }
        $user_type = trim($_POST['user_type'] ?? '');
        $username  = trim($_POST['username'] ?? '');
        $full_name = mb_substr(trim((string) ($_POST['full_name'] ?? '')), 0, 120);
        $role_title = mb_substr(trim((string) ($_POST['role_title'] ?? '')), 0, 80);
        $email     = trim($_POST['email'] ?? '');
        $password  = (string) ($_POST['password'] ?? '');
        $retype    = (string) ($_POST['retype_password'] ?? '');
        $status    = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        $perm_mode = ($_POST['perm_mode'] ?? 'role') === 'custom' ? 'custom' : 'role';
        $expires_at_raw = trim($_POST['expires_at'] ?? ''); // datetime-local ইনপুট থেকে, e.g. 2026-09-01T18:00
        $expires_ts = $expires_at_raw !== '' ? strtotime($expires_at_raw) : false;
        $expires_at = ($expires_at_raw !== '' && $expires_ts !== false) ? date('Y-m-d H:i:s', $expires_ts) : null;

        $existing_row = null;
        if ($id > 0) {
            $ex_st = $pdo->prepare("SELECT * FROM system_users WHERE id = ? LIMIT 1");
            $ex_st->execute([$id]);
            $existing_row = $ex_st->fetch();
        }
        $has_branches = !empty(branch_list_active($pdo));
        $posted_branch_id = trim($_POST['branch_id'] ?? '');
        $selected_branch_id = $posted_branch_id !== '' ? (int) $posted_branch_id : null;
        if (!$is_super_admin) {
            $selected_branch_id = $my_branch_id;
        }
        $can_manage_user_perms = $is_super_admin || (
            $is_admin_type
            && perm_page_allowed($pdo, 'user_permissions')
            && $user_type !== 'Admin'
            && $user_type !== 'Demo'
            && ($existing_row === null || ($existing_row['user_type'] !== 'Admin' && $existing_row['user_type'] !== 'Demo' && (int) $existing_row['id'] !== $my_system_uid))
        );

        if ($id > 0 && !$existing_row) {
            $_SESSION['ul_err'] = 'ইউজার খুঁজে পাওয়া যায়নি।';
        } elseif (!$is_super_admin && $has_branches && $my_branch_id === null) {
            $_SESSION['ul_err'] = 'আপনার অ্যাকাউন্টে নির্দিষ্ট ব্রাঞ্চ নির্ধারিত নেই।';
        } elseif (!$is_super_admin && $existing_row && $my_branch_id !== null && (int) ($existing_row['branch_id'] ?? 0) !== $my_branch_id) {
            $_SESSION['ul_err'] = 'অন্য ব্রাঞ্চের ইউজার পরিবর্তন করার অনুমতি নেই।';
        } elseif (!$is_super_admin && $existing_row && $existing_row['user_type'] === 'Demo') {
            $_SESSION['ul_err'] = 'শুধুমাত্র Super Admin Demo ইউজার পরিবর্তন করতে পারবেন।';
        } elseif (!$is_super_admin && $id > 0 && $id === $my_system_uid && ($user_type !== $existing_row['user_type'] || $status !== 'Active')) {
            $_SESSION['ul_err'] = 'নিজের Role বা স্ট্যাটাস পরিবর্তন করা যাবে না।';
        } elseif (!in_array($user_type, $user_types, true) || $username === '') {
            $_SESSION['ul_err'] = 'User Type ও Username আবশ্যক।';
        } elseif ($user_type === 'Demo' && !$is_super_admin) {
            $_SESSION['ul_err'] = 'শুধুমাত্র Super Admin Demo ইউজার তৈরি/আপডেট করতে পারবেন।';
        } elseif (!$is_super_admin && $user_type === 'Admin' && $has_branches && $selected_branch_id !== $my_branch_id) {
            $_SESSION['ul_err'] = 'অন্য ব্রাঞ্চের জন্য Admin ইউজার তৈরি করা যাবে না।';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['ul_err'] = 'সঠিক Email দিন।';
        } elseif ($id <= 0 && $password === '') {
            $_SESSION['ul_err'] = 'নতুন User তৈরির জন্য Password আবশ্যক।';
        } elseif ($password !== '' && $password !== $retype) {
            $_SESSION['ul_err'] = 'Password এবং Retype Password মিলছে না।';
        } elseif ($password !== '' && strlen($password) < 8) {
            $_SESSION['ul_err'] = 'Password কমপক্ষে ৮ ক্যারেক্টার হতে হবে।';
        } elseif ($expires_at_raw !== '' && $expires_ts === false) {
            $_SESSION['ul_err'] = 'Expiry তারিখ/সময় সঠিক ফরম্যাটে দিন।';
        } elseif ($selected_branch_id === null && $has_branches) {
            $_SESSION['ul_err'] = 'অনুগ্রহ করে এই User-এর জন্য একটা Branch সিলেক্ট করুন।';
        } else {
            // Username ইউনিক কিনা যাচাই (নিজের id বাদে)
            $chk = $pdo->prepare("SELECT id FROM system_users WHERE username = ? AND id != ?");
            $chk->execute([$username, $id]);
            if ($chk->fetch()) {
                $_SESSION['ul_err'] = 'এই Username ইতিমধ্যে ব্যবহৃত হয়েছে। অন্য একটি Username দিন।';
            } else {
                $p_keys = is_array($_POST['perm_keys'] ?? null) ? $_POST['perm_keys'] : [];
                $p_add  = array_map('strval', (array) ($_POST['perm_add'] ?? []));
                $p_edit = array_map('strval', (array) ($_POST['perm_edit'] ?? []));
                $p_del  = array_map('strval', (array) ($_POST['perm_del'] ?? []));

                if ($id > 0) {
                    $pdo->beginTransaction();
                    try {
                        if ($password !== '') {
                            $hash = password_hash($password, PASSWORD_DEFAULT);
                            $stmt = $pdo->prepare(
                                "UPDATE system_users SET branch_id=?, user_type=?, username=?, full_name=?, role_title=?, email=?, password=?, status=?, expires_at=? WHERE id=?"
                            );
                            $stmt->execute([$selected_branch_id, $user_type, $username, $full_name ?: null, $role_title ?: null, $email ?: null, $hash, $status, $expires_at, $id]);
                        } else {
                            $stmt = $pdo->prepare(
                                "UPDATE system_users SET branch_id=?, user_type=?, username=?, full_name=?, role_title=?, email=?, status=?, expires_at=? WHERE id=?"
                            );
                            $stmt->execute([$selected_branch_id, $user_type, $username, $full_name ?: null, $role_title ?: null, $email ?: null, $status, $expires_at, $id]);
                        }
                        if ($can_manage_user_perms) {
                            if ($perm_mode === 'custom') {
                                perm_save_user_permissions($pdo, $id, 1, $p_keys, $p_add, $p_edit, $p_del);
                            } else {
                                perm_save_user_permissions($pdo, $id, 0, [], [], [], []);
                            }
                        }
                        if ($status !== 'Active') {
                            $pdo->prepare("UPDATE active_sessions SET status = 'ForceLogout' WHERE username = ? AND user_type = ? AND status = 'Active'")->execute([$username, $user_type]);
                        }
                        $pdo->commit();
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        throw $e;
                    }
                    $_SESSION['ul_msg'] = ($can_manage_user_perms && $perm_mode === 'custom')
                        ? 'User ও কাস্টম পারমিশন আপডেট করা হয়েছে।'
                        : 'User আপডেট করা হয়েছে।';
                    sec_log_activity($pdo, 'User Management', 'Update', "User আপডেট করা হয়েছে: {$username} ({$user_type})");
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $use_custom_perms = $can_manage_user_perms && $perm_mode === 'custom';
                    $initial_restricted = $use_custom_perms ? 1 : 0;
                    $pdo->beginTransaction();
                    try {
                        $stmt = $pdo->prepare(
                            "INSERT INTO system_users (branch_id, user_type, username, full_name, role_title, email, password, status, permissions_restricted, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                        );
                        $stmt->execute([$selected_branch_id, $user_type, $username, $full_name ?: null, $role_title ?: null, $email ?: null, $hash, $status, $initial_restricted, $expires_at]);
                        $new_uid = (int) $pdo->lastInsertId();
                        if ($use_custom_perms) {
                            perm_save_user_permissions($pdo, $new_uid, 1, $p_keys, $p_add, $p_edit, $p_del);
                        }
                        $pdo->commit();
                    } catch (Throwable $e) {
                        if ($pdo->inTransaction()) { $pdo->rollBack(); }
                        throw $e;
                    }
                    $role_has_tpl = perm_is_privileged_role($user_type) || perm_role_allowed_rows($pdo, $user_type) !== null;
                    if ($use_custom_perms) {
                        $_SESSION['ul_msg'] = 'নতুন User ও কাস্টম পারমিশন তৈরি করা হয়েছে।';
                    } elseif ($role_has_tpl) {
                        $_SESSION['ul_msg'] = 'নতুন User তৈরি করা হয়েছে (Role অনুযায়ী পারমিশন প্রযোজ্য হবে)।';
                    } else {
                        $_SESSION['ul_msg'] = 'নতুন User তৈরি করা হয়েছে। এই Role-এ এখনো কোনো পারমিশন সেট করা নেই — নিরাপত্তার স্বার্থে সব মডিউল লক থাকবে যতক্ষণ না Role Permission বা কাস্টম পারমিশন সেট করা হয়।';
                    }
                    sec_log_activity($pdo, 'User Management', 'Create', "নতুন User তৈরি করা হয়েছে: {$username} ({$user_type})");
                }
                header('Location: index.php?page=users_list');
                exit();
            }
        }
        // এরর হলে ফর্মেই ফেরত পাঠানো হবে, তবে পাসওয়ার্ড সেশনে সংরক্ষণ করা হয় না
        $ul_old_clean = $_POST;
        unset($ul_old_clean['password'], $ul_old_clean['retype_password']);
        $_SESSION['ul_old'] = $ul_old_clean;
        $redirect = $id > 0 ? "index.php?page=users_list&view=edit&id={$id}" : "index.php?page=users_list&view=add";
        header("Location: {$redirect}");
        exit();
    } elseif (isset($_POST['toggle_status'])) {
        if (!$ul_can_edit) {
            $_SESSION['ul_err'] = 'User স্ট্যাটাস পরিবর্তন করার অনুমতি আপনার নেই।';
            header('Location: index.php?page=users_list');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        $target = $pdo->prepare("SELECT id, branch_id, username, user_type, status FROM system_users WHERE id = ?");
        $target->execute([$id]);
        $target_row = $target->fetch();

        if (!$target_row) {
            $_SESSION['ul_err'] = 'ইউজার খুঁজে পাওয়া যায়নি।';
        } elseif (!$is_super_admin && $id === $my_system_uid) {
            $_SESSION['ul_err'] = 'নিজের অ্যাকাউন্ট ব্লক করা যাবে না।';
        } elseif ($target_row['user_type'] === 'Demo' && !$is_super_admin) {
            $_SESSION['ul_err'] = 'শুধুমাত্র Super Admin Demo ইউজারের স্ট্যাটাস পরিবর্তন করতে পারবেন।';
        } elseif (!$is_super_admin && $my_branch_id !== null && (int) ($target_row['branch_id'] ?? 0) !== $my_branch_id) {
            $_SESSION['ul_err'] = 'অন্য ব্রাঞ্চের ইউজার ব্লক/আনব্লক করার অনুমতি নেই।';
        } else {
            $new_status = $target_row['status'] === 'Active' ? 'Inactive' : 'Active';
            $pdo->prepare("UPDATE system_users SET status = ? WHERE id = ?")->execute([$new_status, $id]);
            if ($new_status === 'Inactive') {
                $pdo->prepare("UPDATE active_sessions SET status = 'ForceLogout' WHERE username = ? AND user_type = ? AND status = 'Active'")
                    ->execute([$target_row['username'], $target_row['user_type']]);
            }
            $_SESSION['ul_msg'] = $new_status === 'Inactive'
                ? "User ব্লক করা হয়েছে: {$target_row['username']}"
                : "User আনব্লক করা হয়েছে: {$target_row['username']}";
            sec_log_activity($pdo, 'User Management', 'Status Change', "User স্ট্যাটাস পরিবর্তন: {$target_row['username']} ({$target_row['user_type']}) -> {$new_status}");
        }
    } elseif (isset($_POST['delete_user'])) {
        if (!$ul_can_delete) {
            $_SESSION['ul_err'] = 'User ডিলিট করার অনুমতি আপনার নেই।';
            header('Location: index.php?page=users_list');
            exit();
        }
        $id = (int) ($_POST['id'] ?? 0);
        $target = $pdo->prepare("SELECT id, branch_id, username, user_type FROM system_users WHERE id = ?");
        $target->execute([$id]);
        $target_row = $target->fetch();
        $target_type = $target_row['user_type'] ?? '';

        if (!$target_row) {
            $_SESSION['ul_err'] = 'ইউজার খুঁজে পাওয়া যায়নি।';
        } elseif (!$is_super_admin && $id === $my_system_uid) {
            $_SESSION['ul_err'] = 'নিজের অ্যাকাউন্ট মুছে ফেলা যাবে না।';
        } elseif ($target_type === 'Demo' && !$is_super_admin) {
            $_SESSION['ul_err'] = 'শুধুমাত্র Super Admin Demo ইউজার ডিলিট করতে পারবেন।';
        } elseif (!$is_super_admin && $my_branch_id !== null && (int) ($target_row['branch_id'] ?? 0) !== $my_branch_id) {
            $_SESSION['ul_err'] = 'অন্য ব্রাঞ্চের ইউজার মুছে ফেলার অনুমতি নেই।';
        } else {
            $del_username = $target_row['username'];
            $pdo->prepare("UPDATE active_sessions SET status = 'ForceLogout' WHERE username = ? AND user_type = ? AND status = 'Active'")
                ->execute([$del_username, $target_type]);
            $pdo->prepare("DELETE FROM user_menu_permissions WHERE system_user_id = ?")->execute([$id]);
            $pdo->prepare("DELETE FROM system_users WHERE id = ?")->execute([$id]);
            $_SESSION['ul_msg'] = 'User মুছে ফেলা হয়েছে।';
            sec_log_activity($pdo, 'User Management', 'Delete', "User মুছে ফেলা হয়েছে: " . ($del_username ?: "#$id") . " ($target_type)");
        }
    }

    header('Location: index.php?page=users_list');
    exit();
}

$view = $_GET['view'] ?? 'list';
$old = $_SESSION['ul_old'] ?? null;
unset($_SESSION['ul_old']);
?>

<?php if ($view === 'add' || $view === 'edit'): ?>
    <?php
    // ------------------- ADD / EDIT FORM VIEW -------------------
    $edit_row = null;
    if ($view === 'edit') {
        $edit_id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT * FROM system_users WHERE id = ?");
        $stmt->execute([$edit_id]);
        $edit_row = $stmt->fetch();

        // Demo ইউজার এবং অন্য ব্রাঞ্চের ইউজার Admin টাইপের জন্য ব্লক
        if ($edit_row && !$is_super_admin && ($edit_row['user_type'] === 'Demo' || ($my_branch_id !== null && (int) ($edit_row['branch_id'] ?? 0) !== $my_branch_id))) {
            echo '<div class="card-custom"><div class="alert alert-danger mb-0"><i class="fa-solid fa-lock me-2"></i>এই ইউজার দেখার বা এডিট করার অনুমতি আপনার নেই।</div></div>';
            return;
        }
    }
    $d = $old ?: ($edit_row ?: ['id' => 0, 'user_type' => '', 'username' => '', 'full_name' => '', 'role_title' => '', 'email' => '', 'status' => 'Active', 'expires_at' => '', 'branch_id' => $my_branch_id]);
    $d['id'] = $edit_row['id'] ?? ($old['id'] ?? 0);
    if (!$is_super_admin && $my_branch_id !== null) {
        $d['branch_id'] = $my_branch_id;
    }

    $show_perm_section = $is_super_admin || (
        $is_admin_type
        && perm_page_allowed($pdo, 'user_permissions')
        && !($view === 'edit' && $edit_row && ($edit_row['user_type'] === 'Admin' || $edit_row['user_type'] === 'Demo' || (int) $edit_row['id'] === $my_system_uid))
    );
    $ul_menu_tree = $show_perm_section ? (require __DIR__ . '/inc/menu_permissions_tree.php') : [];
    $ul_role_templates = [];
    if ($show_perm_section) {
        foreach ($user_types as $ut_name) {
            if ($ut_name === 'Demo' && !$is_super_admin) continue;
            $rt = perm_role_allowed_rows($pdo, $ut_name);
            $ul_role_templates[$ut_name] = [
                'privileged' => perm_is_privileged_role($ut_name),
                'configured' => $rt !== null,
                'count'      => $rt !== null ? count($rt) : 0,
                'rows'       => $rt ?? [],
            ];
        }
    }

    $form_perm_mode = 'role';
    $form_allowed_lookup = [];
    $form_action_lookup  = [];
    if ($show_perm_section) {
        if ($old) {
            $form_perm_mode = ($old['perm_mode'] ?? 'role') === 'custom' ? 'custom' : 'role';
            $old_keys = is_array($old['perm_keys'] ?? null) ? array_map('strval', $old['perm_keys']) : [];
            $form_allowed_lookup = array_flip($old_keys);
            $oa = array_flip(array_map('strval', (array) ($old['perm_add'] ?? [])));
            $oe = array_flip(array_map('strval', (array) ($old['perm_edit'] ?? [])));
            $od = array_flip(array_map('strval', (array) ($old['perm_del'] ?? [])));
            foreach ($old_keys as $ok) {
                $form_action_lookup[$ok] = ['add' => isset($oa[$ok]), 'edit' => isset($oe[$ok]), 'delete' => isset($od[$ok])];
            }
        } elseif ($view === 'edit' && $edit_row) {
            $form_perm_mode = !empty($edit_row['permissions_restricted']) ? 'custom' : 'role';
            $ump = $pdo->prepare("SELECT page_key, can_add, can_edit, can_delete FROM user_menu_permissions WHERE system_user_id = ?");
            $ump->execute([(int) $edit_row['id']]);
            $u_rows = $ump->fetchAll(PDO::FETCH_ASSOC);
            if ($form_perm_mode === 'custom' || !empty($u_rows)) {
                foreach ($u_rows as $ur) {
                    $form_allowed_lookup[$ur['page_key']] = true;
                    $form_action_lookup[$ur['page_key']] = ['add' => (bool) $ur['can_add'], 'edit' => (bool) $ur['can_edit'], 'delete' => (bool) $ur['can_delete']];
                }
            } elseif (!empty($ul_role_templates[$edit_row['user_type']]['rows'])) {
                foreach ($ul_role_templates[$edit_row['user_type']]['rows'] as $rk => $ra) {
                    $form_allowed_lookup[$rk] = true;
                    $form_action_lookup[$rk]  = $ra;
                }
            }
        }
    }
    ?>
    <div class="card-custom">
        <?php if ($ul_err): ?><div class="alert alert-danger py-2"><?php echo ulv($ul_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-4">
            <!-- হলুদ Manage আইকন — ক্লিক করলে নিচের ফর্ম প্যানেল কোলাপ্স/এক্সপ্যান্ড হয় -->
            <button type="button"
                    class="btn bg-warning bg-opacity-75 border-0 p-2"
                    style="width:40px;border-radius:4px;"
                    data-bs-toggle="collapse"
                    data-bs-target="#userFormBody"
                    aria-expanded="true"
                    aria-controls="userFormBody"
                    title="Manage / Collapse">
                <i class="fa-solid fa-file-lines text-white"></i>
            </button>
            <div>
                <button type="button" class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="collapse" data-bs-target="#userFormBody" title="Collapse"><i class="fa-solid fa-chevron-up"></i></button>
                <a href="index.php?page=users_list" class="btn btn-sm btn-outline-danger" title="Cancel / Close"><i class="fa-solid fa-xmark"></i></a>
            </div>
        </div>

        <div id="userFormBody" class="collapse show">
            <form method="POST" action="index.php?page=users_list">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">User Type <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="user_type" class="form-select" required>
                            <option value="">Select User Type</option>
                            <?php foreach ($user_types as $ut): ?>
                                <?php if ($ut === 'Demo' && !$is_super_admin) continue; // Demo user শুধু Super Admin-ই তৈরি/দেখতে পারবে ?>
                                <option value="<?php echo ulv($ut); ?>" <?php echo ($d['user_type'] ?? '') === $ut ? 'selected' : ''; ?>><?php echo ulv($ut); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <?php if (!$is_super_admin): ?>
                <div class="row mb-3">
                    <div class="col-sm-6 offset-sm-3">
                        <small class="text-muted"><i class="fa-solid fa-circle-info me-1"></i> Demo/Trial ইউজার শুধুমাত্র Super Admin তৈরি করতে পারবেন।</small>
                    </div>
                </div>
                <?php endif; ?>

                <?php $ul_branches = branch_list_active($pdo); if ($ul_branches): ?>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Branch <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="branch_id" class="form-select" required <?php echo (!$is_super_admin && $my_branch_id !== null) ? 'disabled' : ''; ?>>
                            <option value="">-- Branch সিলেক্ট করুন --</option>
                            <?php foreach ($ul_branches as $ulb): ?>
                                <option value="<?php echo (int) $ulb['id']; ?>" <?php echo (int) ($d['branch_id'] ?? 0) === (int) $ulb['id'] ? 'selected' : ''; ?>><?php echo ulv($ulb['branch_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$is_super_admin && $my_branch_id !== null): ?>
                            <input type="hidden" name="branch_id" value="<?php echo (int) $my_branch_id; ?>">
                        <?php endif; ?>
                        <small class="text-muted">এই ইউজার লগইন করার পর শুধু এই branch-এর ডাটাই দেখতে/এডিট করতে পারবে।</small>
                    </div>
                </div>
                <?php endif; ?>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Username <span class="text-danger">*</span></label>
                    <div class="col-sm-6"><input type="text" name="username" class="form-control" value="<?php echo ulv($d['username'] ?? ''); ?>" required></div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">পূর্ণ নাম (Full Name)</label>
                    <div class="col-sm-6"><input type="text" name="full_name" class="form-control" maxlength="120" placeholder="যেমন: মোঃ আব্দুর রহমান" value="<?php echo ulv($d['full_name'] ?? ''); ?>"></div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">পদবি / রোল টাইপ (Role Title)</label>
                    <div class="col-sm-6">
                        <input type="text" name="role_title" class="form-control" maxlength="80" list="role_title_presets" placeholder="যেমন: Principal, Vice Principal, Admin" value="<?php echo ulv($d['role_title'] ?? ''); ?>">
                        <datalist id="role_title_presets">
                            <option value="Principal">
                            <option value="Vice Principal">
                            <option value="Admin">
                            <option value="Accountant">
                            <option value="Academic Coordinator">
                            <option value="Office Staff">
                        </datalist>
                        <small class="text-muted">Principal / Vice Principal / Admin অথবা কাস্টম পদবি লিখুন (অ্যাপ কমিউনিকেশনে নামের পাশে দেখাবে)।</small>
                    </div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Email</label>
                    <div class="col-sm-6"><input type="email" name="email" class="form-control" value="<?php echo ulv($d['email'] ?? ''); ?>"></div>
                </div>

                <div class="row mb-3 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Password <?php echo $view === 'add' ? '<span class="text-danger">*</span>' : ''; ?></label>
                    <div class="col-sm-6">
                        <input type="password" name="password" class="form-control" autocomplete="new-password" <?php echo $view === 'add' ? 'required' : ''; ?>>
                        <?php if ($view === 'edit'): ?><small class="text-muted">খালি রাখলে বর্তমান Password অপরিবর্তিত থাকবে।</small><?php endif; ?>
                    </div>
                </div>

                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Retype Password <?php echo $view === 'add' ? '<span class="text-danger">*</span>' : ''; ?></label>
                    <div class="col-sm-6"><input type="password" name="retype_password" class="form-control" autocomplete="new-password" <?php echo $view === 'add' ? 'required' : ''; ?>></div>
                </div>

                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Status <span class="text-danger">*</span></label>
                    <div class="col-sm-6">
                        <select name="status" class="form-select">
                            <option value="Active" <?php echo ($d['status'] ?? 'Active') === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($d['status'] ?? '') === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="row mb-4 align-items-center">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Expiry Date/Time</label>
                    <div class="col-sm-6">
                        <input type="datetime-local" name="expires_at" class="form-control"
                               value="<?php echo !empty($d['expires_at']) ? ulv(date('Y-m-d\TH:i', strtotime($d['expires_at']))) : ''; ?>">
                        <small class="text-muted">Demo/Trial User দিলে একটা Expiry সেট করুন — এই সময়ের পর ইউজার আর লগইন করতে পারবে না। খালি রাখলে কখনো মেয়াদ শেষ হবে না।</small>
                    </div>
                </div>

                <?php if ($show_perm_section): ?>
                <div class="row mb-3" id="ulPermSection">
                    <label class="col-sm-3 col-form-label fw-bold text-end">Permissions</label>
                    <div class="col-sm-9">
                        <div class="d-flex flex-wrap gap-3 mb-2">
                            <label class="border rounded px-3 py-2 bg-light d-flex align-items-center gap-2" style="cursor:pointer;">
                                <input type="radio" class="form-check-input mt-0" name="perm_mode" value="role" id="ulPermModeRole" <?php echo $form_perm_mode === 'role' ? 'checked' : ''; ?> onchange="ulSyncPermMode()">
                                <span>
                                    <strong class="d-block small">Use Role Permissions (Role অনুযায়ী)</strong>
                                    <span class="text-muted" style="font-size:11px;">নির্বাচিত Role-এর কনফিগার করা পারমিশন স্বয়ংক্রিয়ভাবে প্রযোজ্য হবে</span>
                                </span>
                            </label>
                            <label class="border rounded px-3 py-2 bg-light d-flex align-items-center gap-2" style="cursor:pointer;">
                                <input type="radio" class="form-check-input mt-0" name="perm_mode" value="custom" id="ulPermModeCustom" <?php echo $form_perm_mode === 'custom' ? 'checked' : ''; ?> onchange="ulSyncPermMode()">
                                <span>
                                    <strong class="d-block small">Custom User Permissions (নিজস্ব কাস্টম পারমিশন)</strong>
                                    <span class="text-muted" style="font-size:11px;">শুধুমাত্র এই ইউজারের জন্য আলাদা মডিউল ও Add/Edit/Delete নির্ধারণ করুন</span>
                                </span>
                            </label>
                        </div>

                        <div id="ulRolePermBanner" class="alert alert-info py-2 px-3 small mb-2"></div>

                        <div id="ulCustomPermBox" class="border rounded p-3 bg-white <?php echo $form_perm_mode === 'custom' ? '' : 'd-none'; ?>">
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2 pb-2 border-bottom">
                                <span class="fw-bold small text-primary"><i class="fa-solid fa-user-shield me-1"></i>Module → Sub-module → View / Add / Edit / Delete</span>
                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2" id="ulLoadRoleTplBtn" onclick="ulLoadRoleTemplate(true)">
                                    <i class="fa-solid fa-copy me-1"></i>Role-এর পারমিশন লোড করুন
                                </button>
                            </div>
                            <?php perm_render_tree_matrix($ul_menu_tree, $form_allowed_lookup, $form_action_lookup, 'ul'); ?>
                        </div>
                    </div>
                </div>
                <script>
                    (function () {
                        var UL_ROLE_TEMPLATES = <?php echo json_encode($ul_role_templates, JSON_HEX_TAG | JSON_HEX_AMP); ?>;
                        var UL_IS_SUPER = <?php echo $is_super_admin ? 'true' : 'false'; ?>;
                        var utSelect = document.querySelector('select[name="user_type"]');
                        function escHtml(s) {
                            var d = document.createElement('div');
                            d.textContent = String(s || '');
                            return d.innerHTML;
                        }

                        window.ulLoadRoleTemplate = function (force) {
                            var ut = utSelect ? utSelect.value : '';
                            var tpl = UL_ROLE_TEMPLATES[ut];
                            if (!tpl || !tpl.configured) {
                                if (force) { alert('নির্বাচিত Role-এর জন্য এখনো কোনো Role Template কনফিগার করা নেই।'); }
                                return;
                            }
                            if (window.permTreeApplyRows) {
                                window.permTreeApplyRows('ul', tpl.rows || {});
                            }
                        };

                        window.ulSyncPermMode = function () {
                            var ut = utSelect ? utSelect.value : '';
                            var tpl = UL_ROLE_TEMPLATES[ut] || null;
                            var roleRadio = document.getElementById('ulPermModeRole');
                            var customRadio = document.getElementById('ulPermModeCustom');
                            var customBox = document.getElementById('ulCustomPermBox');
                            var banner = document.getElementById('ulRolePermBanner');
                            var loadBtn = document.getElementById('ulLoadRoleTplBtn');
                            if (!roleRadio || !customRadio || !customBox || !banner) return;

                            var blockedForAdmin = (!UL_IS_SUPER && (ut === 'Admin' || ut === 'Demo'));
                            customRadio.disabled = blockedForAdmin;
                            if (blockedForAdmin && customRadio.checked) {
                                roleRadio.checked = true;
                            }

                            var isCustom = customRadio.checked && !blockedForAdmin;
                            customBox.classList.toggle('d-none', !isCustom);
                            if (loadBtn) loadBtn.classList.toggle('d-none', !(tpl && tpl.configured));

                            if (isCustom) {
                                var anyChecked = customBox.querySelectorAll('.perm-leaf:checked').length > 0;
                                if (!anyChecked && tpl && tpl.configured) {
                                    window.ulLoadRoleTemplate(false);
                                }
                                banner.className = 'alert alert-secondary py-2 px-3 small mb-2';
                                banner.innerHTML = '<i class="fa-solid fa-sliders me-1"></i> এই ইউজারের জন্য নিচের <b>Custom User Permissions</b> ম্যাট্রিক্স প্রযোজ্য হবে।';
                            } else if (!ut) {
                                banner.className = 'alert alert-light border py-2 px-3 small mb-2';
                                banner.textContent = 'প্রথমে একটি User Type সিলেক্ট করুন।';
                            } else if (blockedForAdmin) {
                                banner.className = 'alert alert-warning py-2 px-3 small mb-2';
                                banner.textContent = 'Admin/Demo রোলের কাস্টম পারমিশন শুধুমাত্র Super Admin নির্ধারণ করতে পারবেন।';
                            } else if (tpl && tpl.configured) {
                                banner.className = 'alert alert-info py-2 px-3 small mb-2';
                                banner.innerHTML = '<i class="fa-solid fa-shield-halved me-1"></i> <b>' + escHtml(ut) + '</b> Role-এ বর্তমানে <b>' + parseInt(tpl.count, 10) + 'টি</b> অনুমোদিত পেজ রয়েছে — সেভ করলে ইউজার সেগুলোই পাবে।';
                            } else if (tpl && tpl.privileged) {
                                banner.className = 'alert alert-success py-2 px-3 small mb-2';
                                banner.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i> <b>' + escHtml(ut) + '</b> রোল ডিফল্টভাবে আনরেস্ট্রিক্টেড।';
                            } else {
                                banner.className = 'alert alert-warning py-2 px-3 small mb-2';
                                banner.innerHTML = '<i class="fa-solid fa-lock me-1"></i> <b>' + escHtml(ut) + '</b> Role-এ এখনো কোনো পারমিশন সেট করা নেই — ডিফল্টভাবে সব মডিউল <b>Fail-Closed (লক)</b> থাকবে। প্রয়োজনে উপরে "Custom User Permissions" সিলেক্ট করুন অথবা User Permission → Role অনুযায়ী ট্যাব থেকে সেট করুন।';
                            }
                        };

                        if (utSelect) {
                            utSelect.addEventListener('change', window.ulSyncPermMode);
                        }
                        window.ulSyncPermMode();
                    })();
                </script>
                <?php endif; ?>

                <hr>
                <div class="row">
                    <div class="col-sm-6 offset-sm-3">
                        <?php if (($view === 'edit' && $ul_can_edit) || ($view === 'add' && $ul_can_add)): ?>
                        <button type="submit" name="save_user" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                        <?php endif; ?>
                        <a href="index.php?page=users_list" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                    </div>
                </div>
            </form>
        </div>
    </div>

<?php else: ?>
    <?php
    // ------------------- LIST VIEW -------------------
    $f_branch = $_GET['f_branch'] ?? 'All';
    $f_type   = $_GET['f_type'] ?? 'All';
    $f_uname  = trim($_GET['f_uname'] ?? '');
    $f_email  = trim($_GET['f_email'] ?? '');
    $f_status = $_GET['f_status'] ?? 'All';

    $where = [];
    $params = [];
    if ($f_branch !== 'All') { $where[] = 'system_users.branch_id = ?'; $params[] = (int) $f_branch; }
    if ($f_type !== 'All')   { $where[] = 'system_users.user_type = ?'; $params[] = $f_type; }
    if ($f_uname !== '')     { $where[] = 'system_users.username LIKE ?'; $params[] = "%$f_uname%"; }
    if ($f_email !== '')     { $where[] = 'system_users.email LIKE ?'; $params[] = "%$f_email%"; }
    if ($f_status !== 'All') { $where[] = 'system_users.status = ?'; $params[] = $f_status; }
    if (!$is_super_admin) {
        $where[] = "system_users.user_type != 'Demo'";
        branch_apply_filter($where, $params, 'system_users.branch_id');
    }

    $sql = "SELECT system_users.*, branches.branch_name FROM system_users
            LEFT JOIN branches ON branches.id = system_users.branch_id";
    if ($where) { $sql .= " WHERE " . implode(' AND ', $where); }
    $sql .= " ORDER BY system_users.id DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $branches = $pdo->query("SELECT id, branch_name FROM branches WHERE status = 'Active' ORDER BY branch_name ASC")->fetchAll();
    $role_configured = [];
    foreach ($user_types as $ut_name) {
        $role_configured[$ut_name] = perm_role_allowed_rows($pdo, $ut_name) !== null;
    }
    $user_custom_counts = [];
    foreach ($pdo->query("SELECT system_user_id, COUNT(*) c FROM user_menu_permissions GROUP BY system_user_id")->fetchAll() as $uc) {
        $user_custom_counts[(int) $uc['system_user_id']] = (int) $uc['c'];
    }
    $csrf = htmlspecialchars(csrf_token());
    ?>
    <style>
        /* Bootstrap-এর .collapse.show ডিফল্টভাবে display:block করে দেয়, যা <tr> ভেঙে
           ফেলে — তাই ফিল্টার রো-এর জন্য table-row ফোর্স করা হচ্ছে */
        #userFilterRow.collapse:not(.show) { display: none; }
        #userFilterRow.collapse.show { display: table-row; }
    </style>
    <div class="card-custom">
        <?php if ($ul_msg): ?><div class="alert alert-success py-2"><?php echo ulv($ul_msg); ?></div><?php endif; ?>
        <?php if ($ul_err): ?><div class="alert alert-danger py-2"><?php echo ulv($ul_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <?php if ($ul_can_add): ?>
                <a href="index.php?page=users_list&view=add" class="btn btn-success" title="Add New User"><i class="fa-solid fa-plus"></i></a>
                <?php endif; ?>
            </div>
            <div>
                <button type="button" class="btn btn-sm btn-outline-secondary me-1" data-bs-toggle="collapse" data-bs-target="#userFilterRow" title="Show/Hide Filter"><i class="fa-solid fa-chevron-up"></i></button>
                <a href="index.php?page=users_list" class="btn btn-sm btn-outline-danger" title="Clear Filter"><i class="fa-solid fa-xmark"></i></a>
            </div>
        </div>

        <div class="text-end mb-2"><span class="text-muted small">Showing 1-<?php echo count($rows); ?> of <?php echo count($rows); ?> items.</span></div>

        <form method="GET" action="index.php">
            <input type="hidden" name="page" value="users_list">
            <div class="table-responsive">
                <table class="table table-bordered align-middle" style="font-size:13px;">
                    <thead class="table-light">
                        <tr>
                            <th>Srl.</th>
                            <th>Branch</th>
                            <th>User Type</th>
                            <th>Username</th>
                            <th>Email</th>
                            <th>Last Login</th>
                            <th>Expiry</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        <tr class="collapse show" id="userFilterRow">
                            <th></th>
                            <th>
                                <select name="f_branch" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All">All</option>
                                    <?php foreach ($branches as $b): ?>
                                        <option value="<?php echo (int) $b['id']; ?>" <?php echo (string) $f_branch === (string) $b['id'] ? 'selected' : ''; ?>><?php echo ulv($b['branch_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th>
                                <select name="f_type" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All">All</option>
                                    <?php foreach ($user_types as $ut): ?>
                                        <?php if ($ut === 'Demo' && !$is_super_admin) continue; ?>
                                        <option value="<?php echo ulv($ut); ?>" <?php echo $f_type === $ut ? 'selected' : ''; ?>><?php echo ulv($ut); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th><input type="text" name="f_uname" class="form-control form-control-sm" value="<?php echo ulv($f_uname); ?>"></th>
                            <th><input type="text" name="f_email" class="form-control form-control-sm" value="<?php echo ulv($f_email); ?>"></th>
                            <th></th>
                            <th></th>
                            <th>
                                <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                    <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo $f_status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </th>
                            <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows): $srl = 1; foreach ($rows as $row): ?>
                            <?php $is_expired = !empty($row['expires_at']) && strtotime($row['expires_at']) < time(); ?>
                            <tr>
                                <td><?php echo $srl++; ?></td>
                                <td><?php echo ulv($row['branch_name'] ?? '-'); ?></td>
                                <td>
                                    <div><?php echo ulv($row['user_type']); ?></div>
                                    <?php if (!empty($row['role_title'])): ?>
                                        <div><span class="badge bg-primary-subtle text-primary border border-primary-subtle" style="font-size:10px;"><?php echo ulv($row['role_title']); ?></span></div>
                                    <?php endif; ?>
                                    <?php if (!empty($row['permissions_restricted'])): ?>
                                        <span class="badge bg-info text-dark" style="font-size:10px;" title="User-specific custom permissions">Custom Permissions (<?php echo (int) ($user_custom_counts[(int) $row['id']] ?? 0); ?>)</span>
                                    <?php elseif (!empty($role_configured[$row['user_type']]) || perm_is_privileged_role($row['user_type'])): ?>
                                        <span class="badge bg-light text-primary border border-primary-subtle" style="font-size:10px;" title="Inherits Role permissions">Role Template</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark" style="font-size:10px;" title="Role has no template configured — Fail-Closed">Role Template (Locked)</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?php echo ulv($row['username']); ?></div>
                                    <?php if (!empty($row['full_name'])): ?>
                                        <small class="text-muted"><?php echo ulv($row['full_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $row['email'] ? '<a href="mailto:' . ulv($row['email']) . '">' . ulv($row['email']) . '</a>' : '-'; ?></td>
                                <td><?php echo $row['last_login'] ? ulv(date('Y-m-d H:i:s', strtotime($row['last_login']))) : '<span class="fst-italic text-muted">(not set)</span>'; ?></td>
                                <td>
                                    <?php if (empty($row['expires_at'])): ?>
                                        <span class="text-muted">—</span>
                                    <?php elseif ($is_expired): ?>
                                        <span class="badge bg-danger" title="<?php echo ulv(date('Y-m-d H:i', strtotime($row['expires_at']))); ?>">Expired</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning text-dark"><?php echo ulv(date('Y-m-d H:i', strtotime($row['expires_at']))); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo $row['status'] === 'Active' ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Inactive</span>'; ?></td>
                                <td class="text-nowrap">
                                    <a href="index.php?page=users_list&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-secondary" title="View"><i class="fa-solid fa-eye"></i></a>
                                    <?php if ($is_super_admin): ?>
                                    <a href="index.php?page=user_permissions&mode=user&uid=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-info" title="Permissions"><i class="fa-solid fa-user-shield"></i></a>
                                    <?php endif; ?>
                                    <?php if ($ul_can_edit): ?>
                                    <a href="index.php?page=users_list&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <?php if ($row['status'] === 'Active'): ?>
                                        <button type="button" class="btn btn-sm btn-outline-warning" title="Block" onclick="ulToggleStatus(<?php echo (int) $row['id']; ?>, '<?php echo ulv($row['username']); ?>', true)"><i class="fa-solid fa-ban"></i></button>
                                    <?php else: ?>
                                        <button type="button" class="btn btn-sm btn-outline-success" title="Unblock" onclick="ulToggleStatus(<?php echo (int) $row['id']; ?>, '<?php echo ulv($row['username']); ?>', false)"><i class="fa-solid fa-lock-open"></i></button>
                                    <?php endif; ?>
                                    <?php endif; ?>
                                    <?php if ($ul_can_delete): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="ulDeleteRow(<?php echo (int) $row['id']; ?>)"><i class="fa-solid fa-trash"></i></button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="9" class="text-center text-muted py-3">No data found</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </form>

        <!-- ডিলিটের জন্য আলাদা, ফিল্টার ফর্মের বাইরে একটা শেয়ার্ড হিডেন ফর্ম — সারি-ভিত্তিক
             ফর্ম আগে ফিল্টার ফর্মের ভেতরে নেস্টেড থাকায় ব্রাউজার সেটাকে ইনভ্যালিড HTML
             ধরে নিয়ে বাদ দিয়ে দিচ্ছিল, তাই ডিলিট কাজ করছিল না — সেটার ফিক্স -->
        <form method="POST" action="index.php?page=users_list" id="ulDeleteForm" class="d-none">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" id="ulDeleteId">
            <input type="hidden" name="delete_user" value="1">
        </form>
        <form method="POST" action="index.php?page=users_list" id="ulStatusForm" class="d-none">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" id="ulStatusId">
            <input type="hidden" name="toggle_status" value="1">
        </form>
        <script>
            function ulDeleteRow(id) {
                if (!confirm('এই User মুছে ফেলবেন?')) return;
                document.getElementById('ulDeleteId').value = id;
                document.getElementById('ulDeleteForm').submit();
            }
            function ulToggleStatus(id, username, isBlocking) {
                const msg = isBlocking
                    ? `"${username}" কে ব্লক করবেন? এই ইউজার আর লগইন করতে পারবে না।`
                    : `"${username}" কে আনব্লক করবেন?`;
                if (!confirm(msg)) return;
                document.getElementById('ulStatusId').value = id;
                document.getElementById('ulStatusForm').submit();
            }
        </script>
    </div>
<?php endif; ?>
