<?php
// config/permissions.php
// -----------------------------------------------------------
// Super Admin অন্য system_users (Admin/Accountant/HR/Data Entry Operator/
// Demo ইত্যাদি) কে নির্দিষ্ট মেনু/সাবমেনু পেজে এক্সেস দিতে বা আটকাতে পারে —
// User Management > User Permission পেজ থেকে (শুধু Super Admin দেখতে/ব্যবহার
// করতে পারবে)।
//
// নিয়ম:
// - Super Admin সবসময় সব পেজেই এক্সেস পাবে, এই ফাইলের কোনো চেক তার উপর প্রযোজ্য না।
// - system_users.permissions_restricted = 0 (ডিফল্ট) মানে ঐ ইউজারের জন্য এখনো
//   কোনো restriction সেট করা হয়নি — তাই আগের মতোই সব পেজে এক্সেস থাকবে (backward
//   compatible, পুরনো ইউজার হঠাৎ লক-আউট হয়ে যাবে না)।
// - permissions_restricted = 1 হলে ঐ ইউজার শুধু user_menu_permissions টেবিলে
//   তার জন্য যে page_key গুলো সেভ করা আছে, শুধু সেগুলোতেই ঢুকতে পারবে। কোনো
//   key সেভ করা না থাকলে (restricted কিন্তু ০টা পেজ) সে শুধু Dashboard দেখবে।
// - Role অনুযায়ী পারমিশন (role_menu_permissions + role_permission_settings):
//   Super Admin একটা Role (যেমন Accountant) এর জন্য একবার মেনু/পেজ সিলেক্ট করলে ঐ Role-এর
//   সব ইউজার সেটা পাবে। ইউজারের নিজস্ব Restrict চালু থাকলে সেটাই অগ্রাধিকার পায় (User > Role > ডিফল্ট সব)।
// - এই পুরো সিস্টেম "মডিউল/পেজ" লেভেলে কাজ করে — User Management, System &
//   Security, Database Reset এই তিনটা মডিউলের জন্য প্রযোজ্য না, ওগুলো আগে থেকেই
//   role-based (is_super_admin / user_role==='Admin') ভাবে গার্ড করা আছে।
// -----------------------------------------------------------

require_once __DIR__ . '/school_policy.php';

function perm_ensure_tables(PDO $pdo): void
{
    if (function_exists('erp_once_per_pdo')) {
        if (!erp_once_per_pdo($pdo, 'perm_tables')) return;
    } else {
        static $done = false;
        if ($done) return;
        $done = true;
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS user_menu_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            system_user_id INT NOT NULL,
            page_key VARCHAR(100) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_user_page (system_user_id, page_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Role অনুযায়ী পারমিশন (user_type ভিত্তিক)
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS role_menu_permissions (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_type VARCHAR(30) NOT NULL,
            page_key VARCHAR(100) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uniq_role_page (user_type, page_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS role_permission_settings (
            user_type VARCHAR(30) NOT NULL PRIMARY KEY,
            restricted TINYINT(1) NOT NULL DEFAULT 0,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    // Add/Edit/Delete লেভেল (View = page_key থাকা)। পুরনো রো-গুলো ডিফল্ট ১ — আগের মতোই সব কাজ করতে পারবে
    foreach (['user_menu_permissions', 'role_menu_permissions'] as $pt) {
        try {
            $have = $pdo->query("SHOW COLUMNS FROM {$pt}")->fetchAll(PDO::FETCH_COLUMN);
            foreach (['can_add', 'can_edit', 'can_delete'] as $ac) {
                if (!in_array($ac, $have, true)) { $pdo->exec("ALTER TABLE {$pt} ADD COLUMN {$ac} TINYINT(1) NOT NULL DEFAULT 1"); }
            }
        } catch (Throwable $e) { /* পরের রিকোয়েস্টে আবার চেষ্টা */ }
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS system_roles (
            role_name VARCHAR(30) NOT NULL PRIMARY KEY,
            description VARCHAR(150) NULL,
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    $seed_role = $pdo->prepare("INSERT IGNORE INTO system_roles (role_name, is_system) VALUES (?, 1)");
    foreach (['Accountant', 'Admin', 'Canteen Staff', 'Data Entry Operator', 'Demo', 'Human Resource', 'Student', 'Teacher'] as $br) {
        $seed_role->execute([$br]);
    }

    // system_users.permissions_restricted কলাম না থাকলে যোগ করা (পুরনো ডাটাবেজ)
    $chk = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'system_users' AND COLUMN_NAME = 'permissions_restricted'"
    );
    $chk->execute();
    if (!$chk->fetch()) {
        $pdo->exec("ALTER TABLE system_users ADD COLUMN permissions_restricted TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
    }
}

// লগইন করা ইউজার যে system_users.id এর, সেটা সেশন থেকে বের করে
function perm_current_system_user_id(): ?int
{
    return isset($_SESSION['system_user_id']) ? (int) $_SESSION['system_user_id'] : null;
}

function perm_is_super_admin(): bool
{
    return !empty($_SESSION['is_super_admin']);
}

// শুধু Admin এবং Demo রোল ডিফল্টভাবে (পারমিশন সেট না থাকলে) আনরেস্ট্রিক্টেড থাকে;
// অন্যান্য সব স্টাফ/অপারেটর রোল (Accountant, HR, Data Entry Operator, Canteen Staff ইত্যাদি)
// fail-closed থাকে যতক্ষণ না User বা Role Permission থেকে মডিউল অনুমতি দেওয়া হয়।
function perm_is_privileged_role(?string $user_type): bool
{
    return in_array(trim((string) ($user_type ?? '')), ['Admin', 'Demo'], true);
}

// সিস্টেমের সব Role (system_roles + system_users.user_type মার্জ করে) নির্ধারিত ক্রমে রিটার্ন করে
function perm_all_roles(PDO $pdo): array
{
    perm_ensure_tables($pdo);
    $roles = [];
    foreach ($pdo->query("SELECT role_name FROM system_roles")->fetchAll(PDO::FETCH_COLUMN) as $r) {
        $r = trim((string) $r);
        if ($r !== '') {
            $roles[$r] = true;
        }
    }
    try {
        foreach ($pdo->query("SELECT DISTINCT user_type FROM system_users WHERE user_type IS NOT NULL AND TRIM(user_type) != ''")->fetchAll(PDO::FETCH_COLUMN) as $r) {
            $r = trim((string) $r);
            if ($r !== '') {
                $roles[$r] = true;
            }
        }
    } catch (Throwable $e) {
        // system_users টেবিল এখনো তৈরি না হয়ে থাকলে উপেক্ষা
    }
    $list = array_keys($roles);
    usort($list, static function (string $a, string $b): int {
        if ($a === $b) return 0;
        if ($a === 'Admin') return -1;
        if ($b === 'Admin') return 1;
        if ($a === 'Demo') return 1;
        if ($b === 'Demo') return -1;
        return strnatcasecmp($a, $b);
    });
    return $list;
}

// menu_permissions_tree.php থেকে বৈধ সব leaf page_key রিটার্ন করে
function perm_valid_page_keys(?array $menu_tree = null): array
{
    if ($menu_tree === null) {
        $tree_file = __DIR__ . '/../admin/inc/menu_permissions_tree.php';
        $menu_tree = is_file($tree_file) ? (require $tree_file) : [];
    }
    $valid = [];
    foreach ($menu_tree as $module) {
        foreach (($module['children'] ?? []) as $child) {
            if (($child['type'] ?? '') === 'leaf') {
                $valid[(string) $child['key']] = true;
            } else {
                foreach (($child['children'] ?? []) as $leaf) {
                    $valid[(string) $leaf['key']] = true;
                }
            }
        }
    }
    return array_keys($valid);
}

// ইউজারের কাস্টম মেনু পারমিশন (View + Add/Edit/Delete) সেভ বা রিসেট করার কেন্দ্রীয় হেল্পার
function perm_save_user_permissions(PDO $pdo, int $user_id, int $restricted, array $perm_keys, array $perm_add, array $perm_edit, array $perm_del): void
{
    perm_ensure_tables($pdo);
    $restricted = $restricted ? 1 : 0;
    $valid_keys = perm_valid_page_keys();
    $keys = array_values(array_unique(array_intersect(array_map('strval', $perm_keys), $valid_keys)));
    $p_add  = array_flip(array_map('strval', $perm_add));
    $p_edit = array_flip(array_map('strval', $perm_edit));
    $p_del  = array_flip(array_map('strval', $perm_del));

    $own_tx = !$pdo->inTransaction();
    if ($own_tx) {
        $pdo->beginTransaction();
    }
    try {
        $pdo->prepare("UPDATE system_users SET permissions_restricted = ? WHERE id = ?")->execute([$restricted, $user_id]);
        $pdo->prepare("DELETE FROM user_menu_permissions WHERE system_user_id = ?")->execute([$user_id]);
        if ($restricted && $keys) {
            $ins = $pdo->prepare("INSERT INTO user_menu_permissions (system_user_id, page_key, can_add, can_edit, can_delete) VALUES (?, ?, ?, ?, ?)");
            foreach ($keys as $k) {
                $ins->execute([
                    $user_id,
                    $k,
                    isset($p_add[$k]) ? 1 : 0,
                    isset($p_edit[$k]) ? 1 : 0,
                    isset($p_del[$k]) ? 1 : 0,
                ]);
            }
        }
        if ($own_tx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($own_tx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

// একটা Role (user_type) এর পারমিশন: restricted না হলে null (মানে Role-এ কোনো সীমা নেই), হলে allowed page_key-এর তালিকা
function perm_role_allowed_rows(PDO $pdo, string $user_type): ?array
{
    perm_ensure_tables($pdo);
    $st = $pdo->prepare("SELECT restricted FROM role_permission_settings WHERE user_type = ?");
    $st->execute([$user_type]);
    if (!(int) $st->fetchColumn()) { return null; }
    $st2 = $pdo->prepare("SELECT page_key, can_add, can_edit, can_delete FROM role_menu_permissions WHERE user_type = ?");
    $st2->execute([$user_type]);
    $rows = [];
    foreach ($st2->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $rows[$r['page_key']] = ['add' => (bool) $r['can_add'], 'edit' => (bool) $r['can_edit'], 'delete' => (bool) $r['can_delete']];
    }
    return $rows;
}

function perm_role_allowed_keys(PDO $pdo, string $user_type): ?array
{
    $rows = perm_role_allowed_rows($pdo, $user_type);
    return $rows === null ? null : array_keys($rows);
}

// একজন নির্দিষ্ট system_user-এর জন্য restricted mode চালু আছে কিনা, আর থাকলে
// কোন কোন page_key allowed — একবার কুয়েরি করে রিকোয়েস্ট জুড়ে static ক্যাশ রাখা হয়
function perm_load(PDO $pdo, int $system_user_id): array
{
    static $cache = [];
    if (isset($cache[$system_user_id])) return $cache[$system_user_id];

    perm_ensure_tables($pdo);

    $stmt = $pdo->prepare("SELECT permissions_restricted, user_type FROM system_users WHERE id = ?");
    $stmt->execute([$system_user_id]);
    $urow = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $utype = trim((string) ($urow['user_type'] ?? ''));
    $restricted = !empty($urow['permissions_restricted']);
    $source = $restricted ? 'user' : 'none';

    $allowed = []; $actions = [];
    $load_user_rows = static function (PDO $pdo, int $uid): array {
        $st = $pdo->prepare("SELECT page_key, can_add, can_edit, can_delete FROM user_menu_permissions WHERE system_user_id = ?");
        $st->execute([$uid]);
        $al = []; $ac = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $al[] = $r['page_key'];
            $ac[$r['page_key']] = ['add' => (bool) $r['can_add'], 'edit' => (bool) $r['can_edit'], 'delete' => (bool) $r['can_delete']];
        }
        return [$al, $ac];
    };

    if ($restricted) {
        [$allowed, $actions] = $load_user_rows($pdo, $system_user_id);
    } elseif ($utype !== '') {
        // ইউজারের নিজস্ব Restrict নেই — তার Role-এর পারমিশন থাকলে সেটা প্রযোজ্য
        $rows = perm_role_allowed_rows($pdo, $utype);
        if ($rows !== null) {
            $allowed = array_keys($rows);
            $actions = $rows;
            $restricted = true;
            $source = 'role';
        } elseif (!perm_is_privileged_role($utype)) {
            // Fail-closed: নন-অ্যাডমিন স্টাফ ইউজারের জন্য কোনো Role বা User পারমিশন না থাকলে সব মডিউল বন্ধ
            [$allowed, $actions] = $load_user_rows($pdo, $system_user_id);
            $restricted = true;
            $source = 'default_locked';
        }
    }

    return $cache[$system_user_id] = ['restricted' => $restricted, 'allowed' => $allowed, 'actions' => $actions, 'source' => $source];
}

function perm_child_page_map(): array
{
    static $map = [
        'live_class_host'                  => 'live_class',
        'live_class_youtube_connect'       => 'live_class_settings',
        'accounts_vendor_payment'          => 'accounts_vendor_bills',
        'finance_students_due_details'     => 'finance_students_dues',
        'finance_student_due_month_details'=> 'finance_students_dues',
        'finance_voucher_print'            => 'finance_vouchers_list',
        'hr_employee_view'                 => 'hr_employee_list',
        'academic_class_import'            => 'academic_class',
        'academic_subject_import'          => 'academic_subject',
        'print_academic_calendar'          => 'academic_calendar',
        'print_admission_slip'             => 'admission_applicants',
        'admission_selection'              => 'admission_publish',
        'admissions'                       => 'admission_applicants',
        'student_promote'                  => 'student_migration',
        'transport_stops'                  => 'transport_routes',
        'result_merit_tiebreaker'          => 'result_settings',
        'result_v2_dashboard'              => 'result_settings',
        'result_v2_setup'                  => 'result_assign_exams',
        'result_v2_marks_entry'            => 'result_marks_entry_subject',
        'result_v2_operations'             => 'result_exam_routine',
        'result_v2_reports'                => 'result_students_report_card',
        'result_v2_theme'                  => 'result_settings',
        'website_directory'                => 'website_settings',
    ];
    return $map;
}

// একটা নির্দিষ্ট পেজ (page_map এর key) এ বর্তমান লগইন করা ইউজারের এক্সেস আছে কিনা
function perm_parent_page(string $page_key): ?string
{
    $map = perm_child_page_map();
    return $map[$page_key] ?? null;
}

function perm_page_allowed(PDO $pdo, string $page_key): bool
{
    if (!sp_page_enabled($page_key)) return false;

    if (perm_is_super_admin()) return true;

    $uid = perm_current_system_user_id();
    if (!$uid) return false;

    $p = perm_load($pdo, $uid);
    if (!$p['restricted']) return true;

    if (in_array($page_key, $p['allowed'], true)) return true;
    $parent = perm_parent_page($page_key);
    return $parent !== null && sp_page_enabled($parent) && in_array($parent, $p['allowed'], true);
}

// একটা মডিউলে (sidebar-এর একটা top-level menu) কমপক্ষে একটা পেজে এক্সেস আছে
// কিনা — থাকলে মডিউলটা sidebar-এ দেখানো হবে, না থাকলে পুরো মডিউলটাই hide
function perm_module_allowed(PDO $pdo, array $leaf_keys): bool
{
    $enabled_keys = [];
    foreach ($leaf_keys as $key) {
        if (sp_page_enabled((string) $key)) {
            $enabled_keys[] = (string) $key;
        }
    }
    if (empty($enabled_keys)) return false;

    if (perm_is_super_admin()) return true;

    $uid = perm_current_system_user_id();
    if (!$uid) return false;

    $p = perm_load($pdo, $uid);
    if (!$p['restricted']) return true;

    foreach ($enabled_keys as $key) {
        if (in_array($key, $p['allowed'], true)) return true;
    }
    return false;
}

// menu_permissions_tree.php থেকে একটা মডিউলের সব leaf page_key ফ্ল্যাট করে বের করা
function perm_flatten_module_keys(array $module): array
{
    $keys = [];
    foreach ($module['children'] as $child) {
        if ($child['type'] === 'leaf') {
            $keys[] = $child['key'];
        } else {
            foreach ($child['children'] as $leaf) {
                $keys[] = $leaf['key'];
            }
        }
    }
    return $keys;
}

// একটা পেজে একটা কাজ (add/edit/delete) করার অনুমতি। View না থাকলে কোনো কাজই না।
function perm_action_allowed(PDO $pdo, string $page_key, string $action): bool
{
    if (!sp_page_enabled($page_key)) return false;
    if (perm_is_super_admin()) return true;
    $uid = perm_current_system_user_id();
    if (!$uid) return false;
    $p = perm_load($pdo, $uid);
    if (!$p['restricted']) return true;
    $effective_key = $page_key;
    if (!in_array($effective_key, $p['allowed'], true)) {
        $parent = perm_parent_page($page_key);
        if ($parent !== null && in_array($parent, $p['allowed'], true)) {
            $effective_key = $parent;
        } else {
            return false;
        }
    }
    $a = $p['actions'][$effective_key] ?? ['add' => true, 'edit' => true, 'delete' => true];
    return !empty($a[$action]);
}

function perm_can_add(PDO $pdo, string $page_key): bool { return perm_action_allowed($pdo, $page_key, 'add'); }
function perm_can_edit(PDO $pdo, string $page_key): bool { return perm_action_allowed($pdo, $page_key, 'edit'); }
function perm_can_delete(PDO $pdo, string $page_key): bool { return perm_action_allowed($pdo, $page_key, 'delete'); }

// বর্তমান রিকোয়েস্ট কোন ধরনের কাজ: 'delete' | 'edit' | 'add' | null (দেখা/সার্চ/রিপোর্ট ইত্যাদি — আটকানো হয় না)।
// পেজগুলোর ফর্মের নামের সাধারণ রীতি (delete_x, update_x, save_x + id>0 ইত্যাদি) দেখে আন্দাজ করা হয়।
function perm_classify_request(): ?string
{
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $names = array_map('strtolower', array_keys($method === 'POST' ? $_POST : []));
    $vals  = [];
    foreach (['action', 'do', 'op', 'mode', 'type'] as $k) {
        if ($method === 'POST' && isset($_POST[$k]) && is_scalar($_POST[$k])) { $vals[] = strtolower((string) $_POST[$k]); }
    }
    $has = function (array $list, string $re) { foreach ($list as $n) { if (preg_match($re, $n)) return true; } return false; };

    $del_re  = '/(^|_)(delete|del|remove|destroy|trash)(_|$)/';
    $edit_re = '/(^|_)(update|edit|modify|toggle|change|approve|reject|activate|deactivate|disconnect)(_|$)/';
    $add_re  = '/(^|_)(save|add|create|insert|store|new|submit|publish|import|assign)(_|$)/';
    $skip_re = '/^(search|filter|show|view|load|export|print|download|report|page|csrf_token|f_.*|p_.*|do_search|month|year|session_id|class_id|section_id|shift_id|branch_id)$/';

    // GET-এ ডিলিট বা স্টেট-চেঞ্জ লিংক (?delete=ID / ?action=delete / ?toggle=...)
    if ($method !== 'POST') {
        foreach ($_GET as $gk => $gv) {
            $gk_l = strtolower((string) $gk);
            if ($gk_l === 'page') continue;
            if (preg_match($del_re, $gk_l)) return 'delete';
            if (preg_match('/(^|_)(toggle|approve|reject|disconnect)(_|$)/', $gk_l)) return 'edit';
        }
        if (isset($_GET['action']) && is_scalar($_GET['action'])) {
            $ga = strtolower((string) $_GET['action']);
            if (preg_match($del_re, $ga)) return 'delete';
            if (preg_match('/(^|_)(toggle|approve|reject|disconnect)(_|$)/', $ga)) return 'edit';
        }
        return null;
    }
    if ($has($names, $del_re) || $has($vals, $del_re)) return 'delete';
    $id_posted = false;
    foreach (['id', 'edit_id', 'update_id', 'record_id'] as $k) { if (!empty($_POST[$k]) && (int) $_POST[$k] > 0) { $id_posted = true; } }
    $explicit_add = $has($names, $add_re) || $has($vals, $add_re);
    if ($has($names, $edit_re) || $has($vals, $edit_re)) return 'edit';
    if ($explicit_add) return $id_posted ? 'edit' : 'add';
    // শুধু read-only ফিল্টার/সার্চ/এক্সপোর্ট হলে তবেই null (সব key allowlisted read-only হতে হবে)
    if (!empty($names)) {
        $all_read_only = true;
        foreach ($names as $n) {
            if (!preg_match($skip_re, $n)) { $all_read_only = false; break; }
        }
        if ($all_read_only && !$has($vals, $del_re) && !$has($vals, $edit_re) && !$has($vals, $add_re)) {
            return null;
        }
    }
    return 'edit';
}

// বর্তমান রিকোয়েস্টের জন্য এই পেজে কাজটা করার অনুমতি আছে কিনা (পেজ রাউটার ও AJAX গার্ড দুটোই এটা ব্যবহার করে)
function perm_can_write(PDO $pdo, string $page_key): bool
{
    $kind = perm_classify_request();
    if ($kind === null) return true;
    return perm_action_allowed($pdo, $page_key, $kind);
}

function perm_action_label(string $kind): string
{
    return ['add' => 'নতুন যোগ (Add)', 'edit' => 'এডিট (Edit)', 'delete' => 'ডিলিট (Delete)'][$kind] ?? $kind;
}

/**
 * AJAX এন্ডপয়েন্টের জন্য: "Read-only" (শুধু View) পারমিশন লেভেল থাকলে POST (সেভ/মুছা) আটকানোর হুক।
 * এই প্রজেক্টে পেজ-পারমিশন শুধু On/Off (Read-only লেভেল নেই), তাই এখন কিছু আটকায় না — কিন্তু result_*_ajax.php
 * ফাইলগুলো (Skooly থেকে আনা) এই ফাংশন কল করে, তাই থাকা দরকার। ভবিষ্যতে Read/Write লেভেল যোগ হলে শুধু এটা বদলালেই হবে।
 */
if (!function_exists('perm_write_guard')) {
    function perm_write_guard(PDO $pdo, string $page_key): void
    {
        if (function_exists('perm_can_write') && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !perm_can_write($pdo, $page_key)) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['success' => false, 'ok' => false, 'message' => 'আপনার এই পেজে সেভ/পরিবর্তনের অনুমতি নেই।']);
            exit();
        }
    }
}

// Module -> Sub-module -> Page (View | Add | Edit | Delete) পারমিশন ম্যাট্রিক্স রেন্ডারার
function perm_render_tree_matrix(array $menu_tree, array $allowed_lookup = [], array $action_lookup = [], string $prefix = 'up'): void
{
    $esc = static function ($v): string {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8', false);
    };
    static $css_printed = false;
    if (!$css_printed) {
        $css_printed = true;
        ?>
        <style>
            .perm-tree-box .perm-mod-head {
                background: #f8fafc;
                border: 1px solid #e2e8f0;
                border-radius: 6px;
                padding: 6px 10px;
            }
            .perm-tree-box .perm-grp-head {
                background: #f1f5f9;
                border-left: 3px solid #1e3a8a;
                border-radius: 4px;
                padding: 5px 10px;
                margin-top: 8px;
                margin-bottom: 4px;
            }
            .perm-tree-box .perm-leaf-row {
                border-bottom: 1px dashed #e2e8f0;
                padding: 5px 8px;
                font-size: 13px;
            }
            .perm-tree-box .perm-leaf-row:last-child { border-bottom: none; }
            .perm-tree-box .perm-leaf-row.perm-in-grp { padding-left: 20px; }
            .perm-tree-box .perm-act-cols { min-width: 195px; justify-content: flex-end; }
            .perm-tree-box .perm-act-lbl { cursor: pointer; user-select: none; font-size: 12px; }
        </style>
        <?php
    }

    $render_leaf = static function (array $leaf, int $mi, string $gid) use ($allowed_lookup, $action_lookup, $prefix, $esc): void {
        $k = (string) $leaf['key'];
        $act = $action_lookup[$k] ?? ['add' => true, 'edit' => true, 'delete' => true];
        $checked = isset($allowed_lookup[$k]) ? ' checked' : '';
        $in_grp = $gid !== '' ? ' perm-in-grp' : '';
        $id_attr = $esc($prefix . 'k_' . $k);
        ?>
        <div class="perm-leaf-row d-flex align-items-center justify-content-between gap-2<?php echo $in_grp; ?>">
            <div class="form-check mb-0 flex-grow-1">
                <input class="form-check-input perm-leaf" type="checkbox" name="perm_keys[]" value="<?php echo $esc($k); ?>" id="<?php echo $id_attr; ?>" data-mod="<?php echo $mi; ?>" data-grp="<?php echo $esc($gid); ?>"<?php echo $checked; ?>>
                <label class="form-check-label" for="<?php echo $id_attr; ?>"><?php echo $esc($leaf['label']); ?></label>
            </div>
            <div class="d-flex align-items-center gap-2 text-nowrap perm-act-cols">
                <?php foreach (['add' => ['perm_add[]', 'Add'], 'edit' => ['perm_edit[]', 'Edit'], 'delete' => ['perm_del[]', 'Delete']] as $ak => $ad): ?>
                    <label class="perm-act-lbl mb-0 text-nowrap" title="<?php echo $ad[1]; ?>">
                        <input type="checkbox" class="form-check-input me-1 perm-act" name="<?php echo $ad[0]; ?>" value="<?php echo $esc($k); ?>" data-act="<?php echo $ak; ?>" data-mod="<?php echo $mi; ?>" data-grp="<?php echo $esc($gid); ?>"<?php echo !empty($act[$ak]) ? ' checked' : ''; ?>><?php echo $ad[1]; ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php
    };

    $gi = 0;
    $render_module = static function (int $mi, array $module) use ($prefix, $esc, $render_leaf, &$gi): void {
        $acc_id = $esc($prefix . 'Accordion');
        $col_id = $esc($prefix . 'Mod' . $mi);
        $mv_id  = $esc($prefix . 'ModView' . $mi);
        ?>
        <div class="accordion-item mb-2">
            <h2 class="accordion-header">
                <button class="accordion-button collapsed py-2" type="button" data-bs-toggle="collapse" data-bs-target="#<?php echo $col_id; ?>">
                    <span class="fw-bold"><?php echo $esc($module['label']); ?></span>
                    <span class="badge bg-light text-dark border ms-2 perm-mod-count" data-mod="<?php echo $mi; ?>">0/0</span>
                </button>
            </h2>
            <div id="<?php echo $col_id; ?>" class="accordion-collapse collapse" data-bs-parent="#<?php echo $acc_id; ?>">
                <div class="accordion-body p-2">
                    <div class="perm-mod-head d-flex align-items-center justify-content-between gap-2 mb-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input perm-mod-view" type="checkbox" id="<?php echo $mv_id; ?>" data-mod="<?php echo $mi; ?>">
                            <label class="form-check-label fw-semibold small" for="<?php echo $mv_id; ?>">View — সম্পূর্ণ মডিউল</label>
                        </div>
                        <div class="d-flex align-items-center gap-2 text-nowrap perm-act-cols">
                            <label class="perm-act-lbl fw-semibold mb-0"><input type="checkbox" class="form-check-input me-1 perm-mod-act" data-mod="<?php echo $mi; ?>" data-act="add">Add</label>
                            <label class="perm-act-lbl fw-semibold mb-0"><input type="checkbox" class="form-check-input me-1 perm-mod-act" data-mod="<?php echo $mi; ?>" data-act="edit">Edit</label>
                            <label class="perm-act-lbl fw-semibold mb-0"><input type="checkbox" class="form-check-input me-1 perm-mod-act" data-mod="<?php echo $mi; ?>" data-act="delete">Delete</label>
                        </div>
                    </div>
                    <div>
                        <?php foreach (($module['children'] ?? []) as $child): ?>
                            <?php if (($child['type'] ?? '') === 'leaf'): ?>
                                <?php $render_leaf($child, $mi, ''); ?>
                            <?php else: ?>
                                <?php $gid = $mi . '_' . (++$gi); $gv_id = $esc($prefix . 'GrpView' . $gid); ?>
                                <div class="perm-grp-head d-flex align-items-center justify-content-between gap-2">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input perm-grp-view" type="checkbox" id="<?php echo $gv_id; ?>" data-mod="<?php echo $mi; ?>" data-grp="<?php echo $esc($gid); ?>">
                                        <label class="form-check-label fw-semibold small" for="<?php echo $gv_id; ?>"><?php echo $esc($child['label']); ?> <span class="text-muted fw-normal">(View)</span></label>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 text-nowrap perm-act-cols">
                                        <label class="perm-act-lbl mb-0"><input type="checkbox" class="form-check-input me-1 perm-grp-act" data-mod="<?php echo $mi; ?>" data-grp="<?php echo $esc($gid); ?>" data-act="add">Add</label>
                                        <label class="perm-act-lbl mb-0"><input type="checkbox" class="form-check-input me-1 perm-grp-act" data-mod="<?php echo $mi; ?>" data-grp="<?php echo $esc($gid); ?>" data-act="edit">Edit</label>
                                        <label class="perm-act-lbl mb-0"><input type="checkbox" class="form-check-input me-1 perm-grp-act" data-mod="<?php echo $mi; ?>" data-grp="<?php echo $esc($gid); ?>" data-act="delete">Delete</label>
                                    </div>
                                </div>
                                <?php foreach (($child['children'] ?? []) as $leaf): ?>
                                    <?php $render_leaf($leaf, $mi, $gid); ?>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php
    };

    $modules_indexed = [];
    $mi = 0;
    foreach ($menu_tree as $module) {
        $mi++;
        $modules_indexed[] = [$mi, $module];
    }
    $box_id = $esc($prefix . 'TreeBox');
    $acc_id = $esc($prefix . 'Accordion');
    ?>
    <div class="perm-tree-box" id="<?php echo $box_id; ?>">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
            <div>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="permTreeToggleAll('<?php echo $esc($prefix); ?>', true)">সব সিলেক্ট</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="permTreeToggleAll('<?php echo $esc($prefix); ?>', false)">সব আনসিলেক্ট</button>
            </div>
            <div class="small text-muted">
                <span class="badge bg-light text-dark border">View</span> পেজ দেখা &nbsp;|&nbsp;
                <span class="badge bg-light text-dark border">Add</span> নতুন যোগ &nbsp;|&nbsp;
                <span class="badge bg-light text-dark border">Edit</span> এডিট &nbsp;|&nbsp;
                <span class="badge bg-light text-dark border">Delete</span> ডিলিট
            </div>
        </div>
        <div class="accordion" id="<?php echo $acc_id; ?>">
            <div class="row g-2">
                <div class="col-lg-6">
                    <?php foreach ($modules_indexed as $idx => $pair): if ($idx % 2 === 0) $render_module($pair[0], $pair[1]); endforeach; ?>
                </div>
                <div class="col-lg-6">
                    <?php foreach ($modules_indexed as $idx => $pair): if ($idx % 2 === 1) $render_module($pair[0], $pair[1]); endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <script>
        (function () {
            if (!window.permTreeSync) {
                window.permTreeSync = function (prefix) {
                    var box = document.getElementById(prefix + 'TreeBox');
                    if (!box) return;
                    box.querySelectorAll('.perm-leaf').forEach(function (leaf) {
                        var row = leaf.closest('.perm-leaf-row');
                        if (!row) return;
                        row.querySelectorAll('.perm-act').forEach(function (a) {
                            a.disabled = !leaf.checked;
                            var lbl = a.closest('label');
                            if (lbl) lbl.style.opacity = leaf.checked ? '1' : '0.38';
                        });
                    });
                    box.querySelectorAll('.perm-grp-view').forEach(function (gv) {
                        var gid = gv.getAttribute('data-grp');
                        var leaves = box.querySelectorAll('.perm-leaf[data-grp="' + gid + '"]');
                        var total = leaves.length, checked = 0;
                        leaves.forEach(function (l) { if (l.checked) checked++; });
                        gv.checked = total > 0 && checked === total;
                        gv.indeterminate = checked > 0 && checked < total;
                    });
                    box.querySelectorAll('.perm-grp-act').forEach(function (ga) {
                        var gid = ga.getAttribute('data-grp'), act = ga.getAttribute('data-act');
                        var acts = Array.prototype.filter.call(
                            box.querySelectorAll('.perm-act[data-grp="' + gid + '"][data-act="' + act + '"]'),
                            function (a) { return !a.disabled; }
                        );
                        var total = acts.length, checked = 0;
                        acts.forEach(function (a) { if (a.checked) checked++; });
                        ga.disabled = total === 0;
                        ga.checked = total > 0 && checked === total;
                        ga.indeterminate = checked > 0 && checked < total;
                    });
                    box.querySelectorAll('.perm-mod-count').forEach(function (badge) {
                        var mi = badge.getAttribute('data-mod');
                        var leaves = box.querySelectorAll('.perm-leaf[data-mod="' + mi + '"]');
                        var total = leaves.length, checked = 0;
                        leaves.forEach(function (l) { if (l.checked) checked++; });
                        badge.textContent = checked + '/' + total;
                        var mv = box.querySelector('.perm-mod-view[data-mod="' + mi + '"]');
                        if (mv) {
                            mv.checked = total > 0 && checked === total;
                            mv.indeterminate = checked > 0 && checked < total;
                        }
                    });
                    box.querySelectorAll('.perm-mod-act').forEach(function (ma) {
                        var mi = ma.getAttribute('data-mod'), act = ma.getAttribute('data-act');
                        var acts = Array.prototype.filter.call(
                            box.querySelectorAll('.perm-act[data-mod="' + mi + '"][data-act="' + act + '"]'),
                            function (a) { return !a.disabled; }
                        );
                        var total = acts.length, checked = 0;
                        acts.forEach(function (a) { if (a.checked) checked++; });
                        ma.disabled = total === 0;
                        ma.checked = total > 0 && checked === total;
                        ma.indeterminate = checked > 0 && checked < total;
                    });
                };
                window.permTreeToggleAll = function (prefix, state) {
                    var box = document.getElementById(prefix + 'TreeBox');
                    if (!box) return;
                    box.querySelectorAll('.perm-leaf').forEach(function (cb) { cb.checked = !!state; });
                    window.permTreeSync(prefix);
                };
                window.permTreeApplyRows = function (prefix, rowsMap) {
                    var box = document.getElementById(prefix + 'TreeBox');
                    if (!box) return;
                    rowsMap = rowsMap || {};
                    box.querySelectorAll('.perm-leaf').forEach(function (leaf) {
                        var r = rowsMap[leaf.value];
                        leaf.checked = !!r;
                        var row = leaf.closest('.perm-leaf-row');
                        if (!row) return;
                        row.querySelectorAll('.perm-act').forEach(function (a) {
                            var ak = a.getAttribute('data-act');
                            a.checked = r ? !!r[ak] : true;
                        });
                    });
                    window.permTreeSync(prefix);
                };
                window.permTreeInit = function (prefix) {
                    var box = document.getElementById(prefix + 'TreeBox');
                    if (!box || box.getAttribute('data-perm-init')) return;
                    box.setAttribute('data-perm-init', '1');
                    box.addEventListener('change', function (e) {
                        var t = e.target;
                        if (!t) return;
                        if (t.classList.contains('perm-mod-view')) {
                            var mi = t.getAttribute('data-mod');
                            box.querySelectorAll('.perm-leaf[data-mod="' + mi + '"]').forEach(function (l) { l.checked = t.checked; });
                        } else if (t.classList.contains('perm-grp-view')) {
                            var gid = t.getAttribute('data-grp');
                            box.querySelectorAll('.perm-leaf[data-grp="' + gid + '"]').forEach(function (l) { l.checked = t.checked; });
                        } else if (t.classList.contains('perm-mod-act')) {
                            var mi2 = t.getAttribute('data-mod'), act = t.getAttribute('data-act');
                            box.querySelectorAll('.perm-act[data-mod="' + mi2 + '"][data-act="' + act + '"]').forEach(function (a) {
                                if (!a.disabled) a.checked = t.checked;
                            });
                        } else if (t.classList.contains('perm-grp-act')) {
                            var gid2 = t.getAttribute('data-grp'), act2 = t.getAttribute('data-act');
                            box.querySelectorAll('.perm-act[data-grp="' + gid2 + '"][data-act="' + act2 + '"]').forEach(function (a) {
                                if (!a.disabled) a.checked = t.checked;
                            });
                        }
                        window.permTreeSync(prefix);
                    });
                    window.permTreeSync(prefix);
                };
            }
            window.permTreeInit('<?php echo $esc($prefix); ?>');
        })();
    </script>
    <?php
}
