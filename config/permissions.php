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
    $add_re  = '/(^|_)(save|add|create|insert|store|new|submit|publish)(_|$)/';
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
