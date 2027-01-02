<?php
// admin/index.php - School ERP Admin Dashboard
require_once __DIR__ . '/../config/runtime.php';
erp_session_start();
ob_start(); // পুরো পেজ output buffer করা হচ্ছে, যাতে HTML প্রিন্ট শুরু হয়ে যাওয়ার পরও
            // ভেতরে include হওয়া পেজ ফাইল (institute.php, admissions.php, website.php)
            // থেকে header('Location: ...') redirect ঠিকভাবে কাজ করে ("headers already
            // sent" এরর ছাড়াই)
require_once __DIR__ . '/../config/db.php';   // $pdo (PDO) এখানে সেট হয়
require_once __DIR__.'/../config/auth_rate_limit.php';
if(isset($_POST['login']))erp_login_limit($pdo,'school-admin',(string)($_POST['username']??''));
require_once __DIR__ . '/../config/csrf.php'; // csrf_token() / csrf_field() / csrf_verify()
require_once __DIR__ . '/../config/captcha.php'; // captcha_new() / captcha_verify() / captcha_svg_markup()
require_once __DIR__ . '/../config/branch_scope.php'; // branch_current_id() / branch_apply_filter() ইত্যাদি (Branch-wise ডাটা আলাদা করার হেল্পার)
require_once __DIR__ . '/../config/security_helpers.php'; // System & Security মডিউল — Active Sessions/Session Timeout/Activity Log
require_once __DIR__ . '/../config/permissions.php'; // User Permission ফিচার — perm_page_allowed()/perm_module_allowed()
branch_ensure_column($pdo, 'students'); // পুরনো ডাটাবেজে branch_id কলাম না থাকলে যোগ করা
branch_ensure_column($pdo, 'employees'); // employees টেবিল তৈরি হয়ে থাকলে branch_id কলাম নিশ্চিত করা
branch_ensure_column($pdo, 'notices'); // পাবলিক ওয়েবসাইটের নোটিশ কোন branch-এর তা ট্যাগ করার জন্য
branch_ensure_column($pdo, 'academic_sections'); // Section এখন থেকে branch-wise আলাদা
branch_ensure_column($pdo, 'academic_shifts'); // Shift এখন থেকে branch-wise আলাদা
branch_ensure_column($pdo, 'routines'); // পুরনো routines টেবিলে branch_id কলাম না থাকলে যোগ করা (routine_general/routine_view/routine_dynamic ব্যবহার করে)

// ব্রাউজার ট্যাবের favicon — institute_settings-এ favicon_path আলাদাভাবে আপলোড করা
// থাকলে সেটাই দেখাবে। আলাদা আপলোড না করা থাকলে কিছুই বসবে না (আগে Logo-কে
// fallback হিসেবে ব্যবহার করা হতো, এখন সেটা বন্ধ — ব্যবহারকারীর অনুরোধে)।
$_favicon_tag = '';
try {
    $fav_row = $pdo->query("SELECT favicon_path FROM institute_settings WHERE id = 1")->fetch();
    $fav_src = $fav_row['favicon_path'] ?? null;
    if (!empty($fav_src)) {
        $_favicon_tag = '<link rel="icon" href="../' . htmlspecialchars($fav_src, ENT_QUOTES, 'UTF-8') . '">';
    }
} catch (PDOException $e) {
    // institute_settings টেবিল/কলাম না থাকলে (খুবই পুরনো/আংশিক schema) চুপচাপ বাদ দাও
}

// system_users টেবিল (User Management > User List) — লগইন চেকের আগেই লাগে,
// তাই এখানে self-healing create করে নেওয়া হচ্ছে (users_list.php তেও একই CREATE আছে)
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

// পুরনো ডাটাবেজে (এই ফিচার আসার আগে তৈরি হওয়া) system_users টেবিলে expires_at
// কলাম না থাকলে যোগ করা হচ্ছে — Demo/Trial User Expiry ফিচারের জন্য দরকার
function ix_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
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
ix_ensure_column($pdo, 'system_users', 'expires_at', 'DATETIME NULL AFTER status');

// -----------------------------------------------------------
// Login / Session Log — কে, কখন, কোন Username দিয়ে, কোন ডিভাইস/ব্রাউজার/IP
// থেকে লগইন (বা লগইন চেষ্টা) করেছে তার হিস্ট্রি রাখা হয়
// -----------------------------------------------------------
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS login_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(100) NOT NULL,
        user_type VARCHAR(30) NOT NULL,
        login_status VARCHAR(10) NOT NULL DEFAULT 'Success',
        ip_address VARCHAR(45) NULL,
        device_type VARCHAR(20) NULL,
        browser VARCHAR(50) NULL,
        os VARCHAR(50) NULL,
        user_agent VARCHAR(255) NULL,
        login_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_username (username),
        INDEX idx_login_time (login_time)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// ইউজারের আসল IP বের করা (শুধু trusted proxy হলে forwarding header পড়া হয়)
function ix_client_ip(): string
{
    $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? 'Unknown');
    $isTrustedProxy = filter_var($remote, FILTER_VALIDATE_IP) !== false
        && filter_var($remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    if ($isTrustedProxy) {
        if (!empty($_SERVER['HTTP_X_REAL_IP']) && filter_var((string) $_SERVER['HTTP_X_REAL_IP'], FILTER_VALIDATE_IP)) {
            return (string) $_SERVER['HTTP_X_REAL_IP'];
        }
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $first = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
            if (filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }
    }
    return $remote;
}

// User-Agent স্ট্রিং থেকে সহজ Device/Browser/OS বের করা (কোনো এক্সটার্নাল লাইব্রেরি ছাড়াই)
function ix_parse_user_agent(string $ua): array
{
    $device = 'Desktop';
    if (preg_match('/Tablet|iPad/i', $ua)) { $device = 'Tablet'; }
    elseif (preg_match('/Mobile|Android|iPhone/i', $ua)) { $device = 'Mobile'; }

    $browser = 'Unknown';
    if (preg_match('/Edg\//i', $ua)) { $browser = 'Edge'; }
    elseif (preg_match('/OPR\//i', $ua)) { $browser = 'Opera'; }
    elseif (preg_match('/Chrome\//i', $ua) && !preg_match('/Chromium/i', $ua)) { $browser = 'Chrome'; }
    elseif (preg_match('/Firefox\//i', $ua)) { $browser = 'Firefox'; }
    elseif (preg_match('/Safari\//i', $ua) && !preg_match('/Chrome/i', $ua)) { $browser = 'Safari'; }

    $os = 'Unknown';
    if (preg_match('/Windows/i', $ua)) { $os = 'Windows'; }
    elseif (preg_match('/Android/i', $ua)) { $os = 'Android'; }
    elseif (preg_match('/iPhone|iPad|iOS/i', $ua)) { $os = 'iOS'; }
    elseif (preg_match('/Mac OS X/i', $ua)) { $os = 'macOS'; }
    elseif (preg_match('/Linux/i', $ua)) { $os = 'Linux'; }

    return [$device, $browser, $os];
}

// একটা লগইন (সফল/ব্যর্থ) login_logs টেবিলে রেকর্ড করা
function ix_log_login(PDO $pdo, string $username, string $user_type, string $status): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    [$device, $browser, $os] = ix_parse_user_agent($ua);
    $stmt = $pdo->prepare(
        "INSERT INTO login_logs (username, user_type, login_status, ip_address, device_type, browser, os, user_agent)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $stmt->execute([$username, $user_type, $status, ix_client_ip(), $device, $browser, $os, substr($ua, 0, 255)]);
}

// সাধারণ লগইন ব্রুট-ফোর্স throttle (সহজ সংস্করণ)
if (empty($_SESSION['login_attempts'])) { $_SESSION['login_attempts'] = 0; }
if (empty($_SESSION['login_locked_until'])) { $_SESSION['login_locked_until'] = 0; }

// অন্তত একটা Branch তৈরি করা থাকলেই লগইন ফর্মে Branch সিলেক্ট দেখানো হবে (এক branch হলেও, যাতে
// শুরু থেকেই স্পষ্ট থাকে — Super Admin ছাড়া বাকি সবার জন্য সিলেকশন করা বাধ্যতামূলক, যদি না তার
// Username-এ User Management থেকে আগে থেকেই একটা নির্দিষ্ট Branch অ্যাসাইন করা থাকে)
$branch_login_list   = branch_list_active($pdo);
$branch_login_needed = !empty($branch_login_list);
$single_branch_id    = (count($branch_login_list) === 1) ? (int) $branch_login_list[0]['id'] : 0;

// Check Login
if (!isset($_SESSION['admin_logged'])) {
    $login_error = '';
    // sec_enforce_session() (নিচে) কোনো সেশন Force Logout/Timeout করে দিলে এখানে সেই
    // বার্তা দেখানোর জন্য flash করা থাকে — একবার দেখিয়ে সাথে সাথেই মুছে ফেলা হচ্ছে
    if (!empty($_SESSION['login_kick_msg'])) {
        $login_kick_msg = $_SESSION['login_kick_msg'];
        unset($_SESSION['login_kick_msg']);
    } else {
        $login_kick_msg = '';
    }
    if (isset($_POST['login'])) {
        if (time() < $_SESSION['login_locked_until']) {
            $login_error = 'অনেকবার ভুল চেষ্টা করা হয়েছে। কিছুক্ষণ পর আবার চেষ্টা করুন।';
        } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
            $login_error = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        } elseif (!captcha_verify('captcha_admin', $_POST['verification_code'] ?? null)) {
            $login_error = 'ভেরিফিকেশন কোড সঠিক নয়!';
        } else {
            $username = trim($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';

            // ধাপ ১: Super Admin (admin টেবিল — স্কুল তৈরির সময় SaaS প্যানেল থেকে
            // অটো তৈরি হওয়া একমাত্র Super Admin অ্যাকাউন্ট)
            $stmt = $pdo->prepare('SELECT * FROM admin WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $row = $stmt->fetch();

            // ধাপ ২: Super Admin না মিললে system_users (User Management > User List)
            // টেবিল থেকে Admin/Teacher/Student/Accountant/HR/Data Entry Operator/Demo চেক
            // (status/expiry এখানে ফিল্টার না করে সব রো আনা হচ্ছে, যাতে নিচে Inactive/Expired
            // এর জন্য আলাদা, স্পষ্ট মেসেজ দেখানো যায়)
            $su_row = null;
            if (!$row) {
                $su_stmt = $pdo->prepare("SELECT * FROM system_users WHERE username = ? LIMIT 1");
                $su_stmt->execute([$username]);
                $su_row = $su_stmt->fetch();
            }

            if ($row && password_verify($password, $row['password'])) {
                // Super Admin-কেও এখন Branch সিলেক্ট করে লগইন করতে হবে — username/password
                // সবসময় Main (একমাত্র) Super Admin অ্যাকাউন্টেরই, শুধু কোন branch-এ ঢুকছে
                // সেটা প্রতিবার সিলেক্ট করতে হবে।
                $sa_branch_error = '';
                $sa_active_branch_id = null;
                if ($branch_login_needed) {
                    $sa_posted_branch_id = (int) ($_POST['branch_id'] ?? 0);
                    if ($sa_posted_branch_id <= 0 && $single_branch_id > 0) {
                        $sa_posted_branch_id = $single_branch_id;
                    }
                    $sa_valid_branch_ids = array_map('intval', array_column($branch_login_list, 'id'));
                    if ($sa_posted_branch_id <= 0 || !in_array($sa_posted_branch_id, $sa_valid_branch_ids, true)) {
                        $sa_branch_error = 'অনুগ্রহ করে আপনার Branch সিলেক্ট করুন।';
                    } else {
                        $sa_active_branch_id = $sa_posted_branch_id;
                    }
                }

                if ($sa_branch_error !== '') {
                    ix_log_login($pdo, $row['username'], 'Super Admin', 'Failed');
                    $login_error = $sa_branch_error;
                } else {
                    session_regenerate_id(true); // session fixation প্রতিরোধ
                    $_SESSION['csrf_token']      = bin2hex(random_bytes(32));
                    $_SESSION['admin_logged']    = true;
                    $_SESSION['admin_user']      = $row['username'];
                    $_SESSION['is_super_admin']  = true;
                    $_SESSION['user_role']       = 'Super Admin';
                    if ($sa_active_branch_id !== null) {
                        $_SESSION['active_branch_id'] = $sa_active_branch_id; // লগইনের সময় সিলেক্ট করা branch-এই লক
                    } else {
                        unset($_SESSION['active_branch_id']); // কোনো branch তৈরিই না থাকলে All Branch মোড
                    }
                    // SaaS: প্রতিটা স্কুলের নিজের DB থেকে institute_name রিড হয় (হার্ডকোড না)
                    $inst_row = $pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetch();
                    $_SESSION['institute_branch'] = $inst_row['institute_name'] ?? ($GLOBALS['tenant']['school_name'] ?? 'Your School Name');
                    $_SESSION['login_attempts'] = 0;
                    ix_log_login($pdo, $row['username'], 'Super Admin', 'Success');
                    sec_start_session($pdo, $row['username'], 'Super Admin');
                    header("Location: index.php");
                    exit();
                }
            }

            if ($su_row && password_verify($password, $su_row['password'])) {
                // Demo/Trial User Expiry চেক — মেয়াদ পার হয়ে গেলে পাসওয়ার্ড ঠিক থাকলেও লগইন করতে দেওয়া হবে না
                $is_expired = !empty($su_row['expires_at']) && strtotime($su_row['expires_at']) < time();
                if ($is_expired) {
                    ix_log_login($pdo, $su_row['username'], $su_row['user_type'], 'Failed');
                    $login_error = 'এই ইউজার অ্যাকাউন্টের মেয়াদ শেষ হয়ে গেছে। এক্সেস দরকার হলে Administrator-এর সাথে যোগাযোগ করুন।';
                } elseif ($su_row['status'] !== 'Active') {
                    ix_log_login($pdo, $su_row['username'], $su_row['user_type'], 'Failed');
                    $login_error = 'এই ইউজার অ্যাকাউন্টটি বর্তমানে নিষ্ক্রিয় (Inactive)।';
                } else {
                    // -----------------------------------------------------------
                    // Branch Lock — এই ইউজারকে নির্দিষ্ট একটা branch-এ session-level
                    // লক করে দেওয়া হচ্ছে, যাতে লগইন করার পর সে যেন শুধু নিজের
                    // branch-এর ডাটাই দেখতে/এডিট করতে পারে (users_list.php > Edit User
                    // থেকে অ্যাসাইন করা branch_id, সেটা না থাকলে লগইন ফর্মে নিজে সিলেক্ট করা branch)
                    $branch_login_error = '';
                    $resolved_branch_id = null;
                    if ($branch_login_needed) {
                        // একটাই active branch থাকলে ফর্মে/পোস্টে সেটা অটো-সিলেক্ট হবে; ২ বা ততোধিক
                        // branch থাকলে ম্যানুয়ালি সিলেক্ট করা বাধ্যতামূলক (এবং assigned branch থাকলে মিলতে হবে)।
                        $posted_branch_id = (int) ($_POST['branch_id'] ?? 0);
                        if ($posted_branch_id <= 0 && $single_branch_id > 0) {
                            $posted_branch_id = $single_branch_id;
                        }
                        $valid_branch_ids = array_map('intval', array_column($branch_login_list, 'id'));
                        if ($posted_branch_id <= 0 || !in_array($posted_branch_id, $valid_branch_ids, true)) {
                            $branch_login_error = 'অনুগ্রহ করে আপনার Branch সিলেক্ট করুন।';
                        } elseif (!empty($su_row['branch_id']) && (int) $su_row['branch_id'] !== $posted_branch_id) {
                            $branch_login_error = 'ভুল Branch সিলেক্ট করেছেন।';
                        } else {
                            $resolved_branch_id = !empty($su_row['branch_id']) ? (int) $su_row['branch_id'] : $posted_branch_id;
                        }
                    } elseif (!empty($su_row['branch_id'])) {
                        $resolved_branch_id = (int) $su_row['branch_id'];
                    }

                    if ($branch_login_error !== '') {
                        ix_log_login($pdo, $su_row['username'], $su_row['user_type'], 'Failed');
                        $login_error = $branch_login_error;
                    } else {
                        session_regenerate_id(true); // session fixation প্রতিরোধ
                        $_SESSION['csrf_token']      = bin2hex(random_bytes(32));
                        $_SESSION['admin_logged']    = true;
                        $_SESSION['admin_user']      = $su_row['username'];
                        $_SESSION['is_super_admin']  = false;
                        $_SESSION['user_role']       = $su_row['user_type'];
                        $_SESSION['system_user_id']  = (int) $su_row['id'];
                        $_SESSION['branch_id']       = $resolved_branch_id; // null = কোনো branch এখনো অ্যাসাইন করা হয়নি এবং সিস্টেমেও একটাই branch
                        $pdo->prepare("UPDATE system_users SET last_login = NOW() WHERE id = ?")->execute([$su_row['id']]);
                        $inst_row = $pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetch();
                        $_SESSION['institute_branch'] = $inst_row['institute_name'] ?? ($GLOBALS['tenant']['school_name'] ?? 'Your School Name');
                        $_SESSION['login_attempts'] = 0;
                        ix_log_login($pdo, $su_row['username'], $su_row['user_type'], 'Success');
                        sec_start_session($pdo, $su_row['username'], $su_row['user_type']);
                        header("Location: index.php");
                        exit();
                    }
                }
            }

            if ($login_error === '') {
                // ভুল Username/Password — ব্যর্থ চেষ্টাও লগ হবে (username যা টাইপ করা হয়েছে সেটাই, কারণ
                // এই মুহূর্তে জানা যাচ্ছে না এটা আসলে কার অ্যাকাউন্ট)
                ix_log_login($pdo, $username !== '' ? $username : '(empty)', 'Unknown', 'Failed');
                $_SESSION['login_attempts']++;
                if ($_SESSION['login_attempts'] >= 5) {
                    $_SESSION['login_locked_until'] = time() + 60; // ৫ বার ভুলের পর ১ মিনিট লক
                    $_SESSION['login_attempts'] = 0;
                }
                $login_error = 'Invalid Username or Password!';
            }
        }
    }
    ?>
    <?php
    // প্রতিবার লগইন ফর্ম রেন্ডার হওয়ার আগে নতুন ভেরিফিকেশন কোড
    $admin_captcha_code = captcha_new('captcha_admin');
    ?>
    <?php
    // নতুন লগইন ডিজাইন (Admin/Teacher/Student শেয়ার্ড) — config/login_ui.php
    require_once __DIR__ . '/../config/login_ui.php';
    $lg_inst_name = 'School ERP';
    try { $lg_inst_name = $pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetchColumn() ?: $lg_inst_name; } catch (\Throwable $e) { /* টেবিল নাই */ }
    $lg_logo = login_ui_logo_url($pdo, '../');
    ?>
    <!DOCTYPE html>
    <html lang="bn">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login - <?php echo htmlspecialchars($lg_inst_name); ?></title>
        <?php echo $_favicon_tag; ?>
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
        <style><?php echo login_ui_css('admin'); ?></style>
    </head>
    <body class="lg">
    <main class="lg-shell">
        <?php echo login_ui_aside('admin', $lg_inst_name, $lg_logo); ?>

        <section class="lg-main">
            <div class="lg-card">
                <div class="lg-bar"></div>
                <h2>অ্যাডমিন সাইন-ইন</h2>
                <p class="lg-sub">আপনার ইউজারনেম ও পাসওয়ার্ড দিয়ে প্রবেশ করুন</p>

                <?php if ($login_kick_msg): ?><div class="lg-alert warn"><i class="fa-solid fa-triangle-exclamation mt-1"></i><span><?php echo htmlspecialchars($login_kick_msg); ?></span></div><?php endif; ?>
                <?php if ($login_error): ?><div class="lg-alert err"><i class="fa-solid fa-circle-exclamation mt-1"></i><span><?php echo htmlspecialchars($login_error); ?></span></div><?php endif; ?>

                <form method="POST" autocomplete="on">
                    <?php echo csrf_field(); ?>
                    <?php if ($branch_login_needed):
                        $selected_branch_val = $_POST['branch_id'] ?? ($single_branch_id > 0 ? (string) $single_branch_id : '');
                    ?>
                    <div class="lg-field">
                        <label class="lg-label">Branch</label>
                        <div class="lg-input"><i class="fa-solid fa-building-columns"></i>
                            <select name="branch_id" required>
                                <?php if ($single_branch_id <= 0): ?>
                                    <option value="">-- Branch সিলেক্ট করুন --</option>
                                <?php endif; ?>
                                <?php foreach ($branch_login_list as $bl): ?>
                                    <option value="<?php echo (int) $bl['id']; ?>" <?php echo ((string) $selected_branch_val === (string) $bl['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($bl['branch_name']); ?></option>
                                <?php endforeach; ?>
                            </select></div>
                    </div>
                    <?php endif; ?>
                    <div class="lg-field">
                        <label class="lg-label">Username</label>
                        <div class="lg-input"><i class="fa-solid fa-user"></i>
                            <input type="text" name="username" placeholder="ইউজারনেম" value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required autofocus></div>
                    </div>
                    <div class="lg-field">
                        <label class="lg-label">Password</label>
                        <div class="lg-input"><i class="fa-solid fa-lock"></i>
                            <input type="password" name="password" placeholder="পাসওয়ার্ড" required>
                            <button type="button" class="lg-eye" title="দেখান/লুকান"><i class="fa-solid fa-eye"></i></button></div>
                    </div>
                    <?php echo login_ui_captcha(captcha_svg_markup($admin_captcha_code)); ?>
                    <button type="submit" name="login" class="lg-btn">সাইন-ইন করুন <i class="fa-solid fa-arrow-right"></i></button>
                </form>

                <?php echo login_ui_switch([
                    ['label' => 'শিক্ষক', 'href' => '../teacher/login.php', 'icon' => 'fa-chalkboard-user'],
                    ['label' => 'শিক্ষার্থী / অভিভাবক', 'href' => '../student/login.php', 'icon' => 'fa-user-graduate'],
                ]); ?>
            </div>
        </section>
    </main>
    <?php echo login_ui_script(); ?>
    </body>
    </html>
    <?php
    exit();
}

// শুধু Admin পোর্টাল লগআউট — Teacher/Student পোর্টাল সেশন থাকলে অক্ষুণ্ণ রাখা হয়
function ix_clear_admin_session(): void
{
    foreach ([
        'admin_logged', 'admin_user', 'is_super_admin', 'user_role', 'system_user_id',
        'branch_id', 'active_branch_id', 'institute_branch', 'login_attempts',
        'login_locked_until', 'sec_registered_hash',
    ] as $ak) {
        unset($_SESSION[$ak]);
    }
    if (!empty($_SESSION['teacher_logged']) || !empty($_SESSION['student_logged'])) {
        session_regenerate_id(true);
    } else {
        $_SESSION = [];
        session_destroy();
    }
}

// Logout Handler
if (isset($_GET['logout'])) {
    sec_end_session($pdo);
    ix_clear_admin_session();
    header("Location: index.php");
    exit();
}

// প্রতিটা অথেন্টিকেটেড রিকোয়েস্টে non-Super-Admin ইউজার এখনো Active ও non-expired কিনা যাচাই করা
if (!empty($_SESSION['admin_logged']) && empty($_SESSION['is_super_admin'])) {
    $su_chk = $pdo->prepare("SELECT status, expires_at FROM system_users WHERE id = ? AND username = ? LIMIT 1");
    $su_chk->execute([(int) ($_SESSION['system_user_id'] ?? 0), (string) ($_SESSION['admin_user'] ?? '')]);
    $su_active_row = $su_chk->fetch();
    $su_expired = !$su_active_row || $su_active_row['status'] !== 'Active'
        || (!empty($su_active_row['expires_at']) && strtotime((string) $su_active_row['expires_at']) < time());
    if ($su_expired) {
        sec_end_session($pdo);
        ix_clear_admin_session();
        erp_session_start();
        $_SESSION['login_kick_msg'] = 'আপনার অ্যাকাউন্টটি নিষ্ক্রিয় বা মেয়াদোত্তীর্ণ হয়েছে — আবার লগইন করুন।';
        header('Location: index.php');
        exit();
    }
}

// -----------------------------------------------------------
// System & Security — প্রতিটা অথেন্টিকেটেড রিকোয়েস্টে এই সেশনটা এখনো বৈধ কিনা যাচাই করা
// (কেউ Active Sessions পেজ থেকে Force Logout করে দিয়েছে কিনা, বা Idle Timeout পার হয়ে
// গেছে কিনা)। অবৈধ হলে আসল PHP session ডেস্ট্রয় করে, একটা কারণ-সহ বার্তা flash করে
// লগইন পেজে ফিরিয়ে দেওয়া হয়।
// -----------------------------------------------------------
if (!empty($_SESSION['admin_logged'])) {
    $sec_kick_reason = sec_enforce_session($pdo);
    if ($sec_kick_reason) {
        $sec_kicked_user = $_SESSION['admin_user'] ?? null;
        if ($sec_kicked_user) {
            sec_log_activity(
                $pdo,
                'Auth',
                'Auto Logout',
                $sec_kicked_user . ' - কারণ: ' . ($sec_kick_reason === 'timeout' ? 'Session Timeout (নিষ্ক্রিয়তা)' : 'Force Logout (Administrator)')
            );
        }
        ix_clear_admin_session();
        require_once __DIR__ . '/../config/runtime.php';
        erp_session_start();
        $_SESSION['login_kick_msg'] = $sec_kick_reason === 'timeout'
            ? 'আপনার সেশনের মেয়াদ শেষ হয়ে গেছে (নিষ্ক্রিয়তার কারণে) — আবার লগইন করুন।'
            : 'একজন Administrator আপনাকে জোরপূর্বক লগআউট করে দিয়েছেন — আবার লগইন করুন।';
        header('Location: index.php');
        exit();
    }
}

// -----------------------------------------------------------
// Core self-healing migrations — পুরনো ইনস্টলেশনে কিছু কলাম না থাকলে
// প্রতিটা admin পেজ লোড হওয়ার আগেই এখানে নিশ্চিত করে নেওয়া হয়, যাতে
// student_list.php / student_promote.php / admission_applicants.php
// ইত্যাদি "Column not found" ফেটাল এরর না দেয়
// -----------------------------------------------------------
function idx_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $chk = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $chk->execute([$table, $column]);
    if (!$chk->fetch()) { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition"); }
}
// students টেবিল থাকলে তবেই মাইগ্রেশন চালানো হচ্ছে (একদম নতুন/খালি tenant DB-তে সমস্যা এড়াতে)
$idx_students_exists = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students'"
)->fetchColumn();
if ($idx_students_exists) {
    idx_ensure_column($pdo, 'students', 'is_current', "TINYINT(1) NOT NULL DEFAULT 1");
    idx_ensure_column($pdo, 'students', 'test_marks', "DECIMAL(6,2) NULL");
    idx_ensure_column($pdo, 'students', 'admission_result', "VARCHAR(20) NULL");
    idx_ensure_column($pdo, 'students', 'result_published_at', "TIMESTAMP NULL");
}

// Change Password Handler
$pass_msg = $_SESSION['adm_pass_msg'] ?? '';
$pass_err = $_SESSION['adm_pass_err'] ?? '';
unset($_SESSION['adm_pass_msg'], $_SESSION['adm_pass_err']);
if (!erp_is_demo() && isset($_POST['change_password'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['adm_pass_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $current_pass = $_POST['current_password'] ?? '';
        $new_pass = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';
        $username = $_SESSION['admin_user'];

        if (strlen($new_pass) < 12) {
            $_SESSION['adm_pass_err'] = 'নতুন পাসওয়ার্ড কমপক্ষে ১২ ক্যারেক্টার হতে হবে!';
        } elseif ($new_pass !== $confirm_pass) {
            $_SESSION['adm_pass_err'] = 'New password and confirm password do not match!';
        } elseif (!empty($_SESSION['is_super_admin'])) {
            $stmt = $pdo->prepare('SELECT * FROM admin WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $row = $stmt->fetch();

            if ($row && password_verify($current_pass, $row['password'])) {
                $hashed_new_pass = password_hash($new_pass, PASSWORD_DEFAULT);
                $update = $pdo->prepare('UPDATE admin SET password = ? WHERE username = ?');
                $update->execute([$hashed_new_pass, $username]);
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                if (function_exists('sec_start_session')) {
                    $pdo->prepare("UPDATE active_sessions SET session_key = ? WHERE username = ? AND user_type = 'Super Admin' AND status = 'Active'")->execute([sec_session_key(), $username]);
                    $_SESSION['sec_registered_hash'] = sec_session_key();
                }
                $_SESSION['adm_pass_msg'] = 'Password changed successfully!';
            } else {
                $_SESSION['adm_pass_err'] = 'Current password is incorrect!';
            }
        } else {
            // system_users ভিত্তিক লগইন (Admin/Teacher/Student/Accountant/HR/Data Entry Operator)
            $stmt = $pdo->prepare("SELECT * FROM system_users WHERE username = ? LIMIT 1");
            $stmt->execute([$username]);
            $row = $stmt->fetch();

            if ($row && password_verify($current_pass, $row['password'])) {
                $hashed_new_pass = password_hash($new_pass, PASSWORD_DEFAULT);
                $update = $pdo->prepare('UPDATE system_users SET password = ? WHERE username = ?');
                $update->execute([$hashed_new_pass, $username]);
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                if (function_exists('sec_start_session')) {
                    $pdo->prepare("UPDATE active_sessions SET session_key = ? WHERE username = ? AND user_type = ? AND status = 'Active'")->execute([sec_session_key(), $username, $row['user_type']]);
                    $_SESSION['sec_registered_hash'] = sec_session_key();
                }
                $_SESSION['adm_pass_msg'] = 'Password changed successfully!';
            } else {
                $_SESSION['adm_pass_err'] = 'Current password is incorrect!';
            }
        }
    }
    $cp_page = isset($_GET['page']) && is_string($_GET['page']) && preg_match('/^[a-zA-Z0-9_]+$/', $_GET['page']) ? '?page=' . urlencode($_GET['page']) : '';
    header('Location: index.php' . $cp_page);
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0f766e">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="manifest" href="../manifest.php">
    <title>School ERP - <?php echo htmlspecialchars($_SESSION['institute_branch'] ?? ($GLOBALS['tenant']['school_name'] ?? 'Your School Name')); ?></title>
    <?php echo $_favicon_tag; ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Bengali:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #0a2540;
            --accent: #10b981;
            --sidebar-width: 260px;
            --sidebar-collapsed-width: 80px;
        }
        body { background-color: #f1f5f9; font-family: 'Plus Jakarta Sans', 'Noto Sans Bengali', 'Segoe UI', system-ui, sans-serif; color: #0f172a; -webkit-font-smoothing: antialiased; overflow-x: hidden; }
        
        .sidebar {
            position: fixed; top: 0; left: 0;
            width: var(--sidebar-width); height: 100vh;
            background: #0f172a; border-right: 1px solid #1e293b;
            z-index: 1000; display: flex; flex-direction: column;
            overflow-y: auto; overflow-x: hidden; transition: all 0.3s ease-in-out;
            scrollbar-width: thin; scrollbar-color: #334155 #0f172a;
        }
        .sidebar::-webkit-scrollbar { width: 5px; }
        .sidebar::-webkit-scrollbar-track { background: #0f172a; }
        .sidebar::-webkit-scrollbar-thumb { background: #334155; border-radius: 999px; }
        .sidebar::-webkit-scrollbar-thumb:hover { background: #475569; }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); }
        .sidebar.collapsed .brand-text,
        .sidebar.collapsed .sidebar-search,
        .sidebar.collapsed .menu-text { display: none !important; }
        .sidebar.collapsed .sidebar-menu li a { justify-content: center; padding: 12px 0; }
        .sidebar.collapsed .sidebar-menu li a i.menu-icon {
            font-size: 18px; width: 40px; height: 40px; background: #1e293b;
            color: #94a3b8; border-radius: 50%; display: flex; align-items: center;
            justify-content: center; border: 1px solid #334155; transition: all 0.2s;
        }

        .sidebar-brand {
            background: #090d16; color: white; padding: 15px 20px;
            font-size: 18px; font-weight: 800; white-space: nowrap; height: 60px; border-bottom: 1px solid #1e293b;
        }
        .sidebar-search { padding: 15px; border-bottom: 1px solid #1e293b; }
        .sidebar-search input { font-size: 13px; background: #1e293b; border-color: #334155; color: white; }
        .sidebar-search input::placeholder { color: #94a3b8; }
        
        .sidebar-menu { list-style: none; padding: 10px 0; margin: 0; white-space: nowrap; }
        .sidebar-menu li a {
            color: #cbd5e1; text-decoration: none; display: flex;
            align-items: center; justify-content: space-between; gap: 8px; padding: 10px 16px;
            font-size: 13px; font-weight: 600; transition: all 0.2s; border-left: 4px solid transparent;
        }
        .sidebar-menu li a > span { min-width: 0; overflow: hidden; }
        .sidebar-menu li a .menu-text { overflow: hidden; text-overflow: ellipsis; }
        .sidebar-menu li a:hover, .sidebar-menu li a.active {
            background: #1e293b; color: #38bdf8; border-left-color: #38bdf8;
        }
        .sidebar-menu li a i { width: 22px; flex-shrink: 0; color: #94a3b8; text-align: center; }
        .sidebar-menu li a > i:last-child { width: auto; font-size: 10px; }

        .submenu { list-style: none; padding-left: 0; background: #090d16; border-bottom: 1px solid #1e293b; }
        .submenu li a { padding: 8px 20px 8px 35px !important; font-size: 12.5px !important; color: #94a3b8 !important; border-left: none !important; }
        .submenu li a:hover { color: #38bdf8 !important; background: #1e293b; }
        .submenu li a.active { color: #38bdf8 !important; background: #1e293b; border-left: 3px solid #38bdf8 !important; font-weight: 700; }
        .submenu li.has-submenu > a.active-parent { color: #38bdf8 !important; }
        .submenu li.has-submenu > a i { width: auto; font-size: 10px !important; color: #64748b; }
        .submenu-nested { border-bottom: none; }
        .submenu-nested li a { padding-left: 50px !important; font-size: 12px !important; }

        .main-wrapper {
            margin-left: var(--sidebar-width); min-height: 100vh;
            display: flex; flex-direction: column; transition: all 0.3s ease-in-out;
        }
        .main-wrapper.expanded { margin-left: var(--sidebar-collapsed-width); }

        /* সব পেজের প্রিন্ট: sidebar/topbar লুকিয়ে কনটেন্ট পুরো পাতায় (পেজ-নির্দিষ্ট প্রিন্ট CSS এর আগে কাজ করে) */
        @media print {
            html, body { background: #fff !important; height: auto !important; overflow: visible !important; }
            .sidebar, .sidebar-overlay, .sticky-top-area, .top-navbar, .breadcrumb-bar, .sidebar-toggle-btn { display: none !important; }
            .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; display: block !important; }
            .content-body { padding: 0 !important; margin: 0 !important; }
            .card-custom { box-shadow: none !important; }
            .table-responsive { overflow: visible !important; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }

        .sticky-top-area { position: sticky; top: 0; z-index: 999; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
        .top-navbar {
            background: linear-gradient(90deg, #0a2540 0%, #0f172a 100%); color: white; padding: 0px 20px; height: 60px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .top-navbar .nav-icons { display: flex; gap: 12px; align-items: center; }
        .top-navbar .nav-icons a { color: white; font-size: 16px; text-decoration: none; position: relative; }
        
        .dropdown-menu .dropdown-item { color: #334155 !important; font-weight: 600; }
        .dropdown-menu .dropdown-item:hover { background-color: #f1f5f9 !important; color: #0284c7 !important; }

        .breadcrumb-bar {
            background: #ffffff; padding: 10px 30px; font-size: 13px; color: #64748b;
            border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;
        }
        .breadcrumb-bar b { color: var(--primary); }

        .content-body { padding: 25px 30px; flex: 1; }
        .top-stat-box {
            border-radius: 8px; padding: 18px 15px; color: white;
            display: flex; align-items: center; justify-content: space-between;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08); height: 100%;
        }
        .top-stat-box h3 { font-size: 22px; font-weight: 800; margin: 0; line-height: 1.2; }
        .top-stat-box p { font-size: 11.5px; margin: 0; opacity: 0.9; font-weight: 500; }
        .top-stat-icon {
            width: 50px; height: 50px; background: rgba(255, 255, 255, 0.2);
            border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0;
        }
        .side-stat-card {
            width: 100%; max-width: 320px; height: 95px; margin-left: auto; margin-right: 0;
            border-radius: 8px; padding: 14px 18px; color: white; display: flex; align-items: center;
            justify-content: space-between; box-shadow: 0 4px 12px rgba(0,0,0,0.08); margin-bottom: 15px;
        }
        .side-stat-icon {
            width: 48px; height: 48px; background: rgba(255, 255, 255, 0.2);
            border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;
        }
        .side-stat-info h3 { font-size: 22px; font-weight: 800; margin: 0; line-height: 1.2; }
        .side-stat-info p { font-size: 11.5px; margin: 0; opacity: 0.95; font-weight: 500; }
        .card-custom {
            background: white; border-radius: 12px; border: 1px solid #e2e8f0;
            box-shadow: 0 4px 16px rgba(15, 23, 42, 0.04); padding: 24px; margin-bottom: 24px;
        }
        select.form-select {
            -webkit-appearance: none !important;
            -moz-appearance: none !important;
            appearance: none !important;
            white-space: nowrap;
        }
        select.form-select::picker-icon, select::picker-icon { display: none !important; }
        .form-control:focus, .form-select:focus {
            border-color: #0284c7;
            box-shadow: 0 0 0 3px rgba(2, 132, 199, 0.15);
        }
        .table thead th {
            font-size: 0.78rem; font-weight: 700; text-transform: uppercase;
            letter-spacing: 0.03em; color: #475569; background-color: #f8fafc;
        }
        .btn { border-radius: 8px; }
        .btn-sm { border-radius: 7px; }
        .tab-btn { cursor: pointer; text-decoration: none; transition: 0.2s; }
        .sidebar-overlay {
            display: none; position: fixed; inset: 0;
            background: rgba(15, 23, 42, 0.55); z-index: 1050;
        }
        .sidebar-overlay.active { display: block; }
        .mobile-menu-btn {
            background: transparent; border: 1px solid rgba(255, 255, 255, 0.25);
            color: #fff; border-radius: 6px; width: 36px; height: 36px;
            display: inline-flex; align-items: center; justify-content: center;
            cursor: pointer; padding: 0;
        }
        @media (max-width: 991.98px) {
            .sidebar {
                transform: translateX(-100%);
                z-index: 1055;
                width: 268px !important;
                transition: transform .25s ease;
            }
            .sidebar.mobile-open { transform: translateX(0); }
            .sidebar.collapsed .brand-text,
            .sidebar.collapsed .sidebar-search,
            .sidebar.collapsed .menu-text { display: initial !important; }
            .sidebar.collapsed .sidebar-menu li a { justify-content: space-between; padding: 11px 20px; }
            .main-wrapper,
            .main-wrapper.expanded,
            .main-wrapper.collapsed {
                margin-left: 0 !important;
                width: 100% !important;
            }
            .content-body { padding: 14px 12px; min-width: 0; max-width: 100%; }
            .content-body .table-responsive,
            .content-body .card-custom { overflow-x: auto; -webkit-overflow-scrolling: touch; min-width: 0; max-width: 100%; }
            .breadcrumb-bar { padding: 8px 14px; flex-wrap: wrap; gap: 4px; }
        }
    </style>
</head>
<body>
<?php if (erp_is_demo()) require __DIR__ . '/../demo/banner.php'; ?>

    <!-- SIDEBAR -->
    <?php include 'sidebar.php'; ?>
    <div class="sidebar-overlay" id="sidebarOverlay"></div>

    <!-- MAIN WRAPPER -->
    <div class="main-wrapper" id="mainWrapper">
        
        <!-- STICKY TOP AREA -->
        <div class="sticky-top-area">
            <div class="top-navbar">
                <div class="d-flex align-items-center gap-3">
                    <button type="button" class="mobile-menu-btn d-lg-none" id="mobileSidebarToggle" aria-label="Toggle Menu"><i class="fa-solid fa-bars"></i></button>
                </div>

                <div class="nav-icons">
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center gap-1 text-decoration-none dropdown-toggle text-white" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa-solid fa-user-circle fs-5"></i> 
                            <span class="fs-6"><?php echo htmlspecialchars($_SESSION['admin_user']); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2" style="font-size: 13.5px;">
                            <?php if (!erp_is_demo()): ?><li><a class="dropdown-item py-2" href="#" data-bs-toggle="modal" data-bs-target="#changePasswordModal"><i class="fa-solid fa-key text-primary me-2"></i> Change Password</a></li><?php endif; ?>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li><a class="dropdown-item text-danger fw-bold py-2" href="index.php?logout=true"><i class="fa-solid fa-power-off me-2"></i> Logout</a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- DYNAMIC BREADCRUMB -->
            <div class="breadcrumb-bar">
                <span>
                    Home > School ERP > 
                    <?php 
                    $page = $_GET['page'] ?? 'dashboard';
                    if ($page == 'dashboard') {
                        echo 'Dashboard';
                    } elseif ($page == 'institute') {
                        echo 'Global Settings > Institute Settings';
                    } elseif ($page == 'branch') {
                        echo 'Global Settings > Branch Settings';
                    } elseif ($page == 'sms_settings') {
                        $st = $_GET['tab'] ?? 'home';
                        $settings_tab_labels = [
                            'home' => 'Home Page Settings',
                            'sms_toggle' => 'SMS Settings (On/Off)',
                            'content' => 'SMS Template Settings',
                            'api' => 'SMS Gateway Settings',
                        ];
                        echo 'Global Settings > Settings > ' . ($settings_tab_labels[$st] ?? 'Home Page Settings');
                    } elseif ($page == 'device_settings') {
                        echo 'Global Settings > Device Settings';
                    } elseif ($page == 'routine_general') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Routine Module > General Routine' . ($sv === 'add' ? ' > Add' : ($sv === 'edit' ? ' > Edit' : ''));
                    } elseif ($page == 'routine_dynamic') {
                        echo 'Routine Module > Dynamic Routine';
                    } elseif ($page == 'routine_view') {
                        echo 'Routine Module > View / Print Routine';
                    } elseif ($page == 'routine_auto_generate') {
                        echo 'Routine Module > Smart Routine Creator';
                    } elseif ($page == 'academic') {
                        echo 'Academic Module > Management';
                    } elseif ($page == 'academic_session') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Sessions > ' . ($sv === 'add' ? 'Add Session' : ($sv === 'edit' ? 'Edit Session' : 'Manage Session'));
                    } elseif ($page == 'academic_medium') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Media > ' . ($sv === 'add' ? 'Add Medium' : ($sv === 'edit' ? 'Edit Medium' : 'Manage Medium'));
                    } elseif ($page == 'academic_shift') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Shifts > ' . ($sv === 'add' ? 'Add Shift' : ($sv === 'edit' ? 'Edit Shift' : 'Manage Shift'));
                    } elseif ($page == 'academic_class') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Classes > ' . ($sv === 'add' ? 'Add Class' : ($sv === 'edit' ? 'Edit Class' : 'Manage Classes'));
                    } elseif ($page == 'academic_class_import') {
                        echo 'Academic Module > Classes > Import Class';
                    } elseif ($page == 'academic_section') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Sections > ' . ($sv === 'add' ? 'Add Section' : ($sv === 'edit' ? 'Edit Section' : 'Manage Section'));
                    } elseif ($page == 'academic_group') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Groups > ' . ($sv === 'add' ? 'Add Group' : ($sv === 'edit' ? 'Edit Group' : 'Manage Group'));
                    } elseif ($page == 'academic_subject') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Subjects > ' . ($sv === 'add' ? 'Add Subject' : ($sv === 'edit' ? 'Edit Subject' : 'Manage Subject'));
                    } elseif ($page == 'academic_subject_import') {
                        echo 'Academic Module > Subjects > Import Subject';
                    } elseif ($page == 'academic_calendar') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Academic Calendar > ' . ($sv === 'add' ? 'Add Holiday' : ($sv === 'edit' ? 'Edit Holiday' : 'Manage Holidays'));
                    } elseif ($page == 'print_academic_calendar') {
                        echo 'Academic Module > Academic Calendar > Print / Download PDF';
                    } elseif ($page == 'academic_transfer_certificate') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Academic Module > Transfer Certificate (TC) > '
                            . ($sv === 'create' ? 'Issue New TC' : ($sv === 'edit' ? 'Edit TC' : ($sv === 'print' ? 'Print TC' : 'Issued TC List')));
                    } elseif (strpos($page, 'academic_') === 0) {
                        $labels = [
                            'academic_session' => 'All Session', 'academic_medium' => 'All Medium', 'academic_shift' => 'All Shift List',
                            'academic_class' => 'All Class List', 'academic_section' => 'All Section List',
                            'academic_group' => 'All Group List', 'academic_subject' => 'All Subject List',
                        ];
                        echo 'Academic Module > ' . ($labels[$page] ?? 'Management');
                    } elseif (in_array($page, ['inventory', 'inventory_items', 'inventory_purchase', 'inventory_sales', 'inventory_sales_return', 'inventory_due', 'inventory_supplier', 'inventory_adjustment', 'inventory_reports', 'inventory_settings'], true)) {
                        $inv_labels = [
                            'inventory' => 'Items', 'inventory_items' => 'Items', 'inventory_purchase' => 'Purchase',
                            'inventory_sales' => 'Sales (POS)', 'inventory_sales_return' => 'Sales Return', 'inventory_due' => 'Due Collection',
                            'inventory_supplier' => 'Supplier Payment', 'inventory_adjustment' => 'Stock Adjustment',
                            'inventory_reports' => 'Reports', 'inventory_settings' => 'Settings',
                        ];
                        echo 'Inventory & Sales > ' . ($inv_labels[$page] ?? 'Management');
                    } elseif (in_array($page, ['asset_dashboard', 'asset_campus', 'asset_rooms', 'asset_items', 'asset_transfers', 'asset_categories', 'asset_maintenance', 'asset_audit'], true)) {
                        $asset_labels = [
                            'asset_dashboard' => 'Overview & Analytics', 'asset_campus' => 'Campus, Land & Rent',
                            'asset_rooms' => 'Classrooms & Rooms', 'asset_items' => 'Asset Register',
                            'asset_transfers' => 'Custody & Transfers', 'asset_categories' => 'Asset Categories',
                            'asset_maintenance' => 'Maintenance & Disposal', 'asset_audit' => 'Audit & QR Tags',
                        ];
                        echo 'Asset Management > ' . ($asset_labels[$page] ?? 'Management');
                    } elseif (in_array($page, ['hostel_dashboard', 'hostel_rooms', 'hostel_allocations', 'hostel_staff', 'hostel_mess', 'hostel_gatepass', 'hostel_attendance', 'hostel_fees', 'hostel_accounts'], true)) {
                        $hostel_labels = [
                            'hostel_dashboard' => 'Overview & Occupancy', 'hostel_rooms' => 'Buildings & Rooms',
                            'hostel_allocations' => 'Resident Allocation', 'hostel_staff' => 'Staff & Wardens',
                            'hostel_mess' => 'Mess & Meal Plans', 'hostel_gatepass' => 'Gate Pass & Visitors',
                            'hostel_attendance' => 'Night Roll Call', 'hostel_fees' => 'Hostel Fees & Billing',
                            'hostel_accounts' => 'Expenses & Accounts',
                        ];
                        echo 'Hostel Management > ' . ($hostel_labels[$page] ?? 'Management');
                    } elseif (in_array($page, ['canteen_raw_materials', 'canteen_purchase', 'canteen_supplier', 'canteen_menu', 'canteen_pos', 'canteen_due', 'canteen_stock_adjustment', 'canteen_reports', 'canteen_settings'], true)) {
                        $canteen_labels = [
                            'canteen_raw_materials' => 'Raw Materials', 'canteen_purchase' => 'Purchase', 'canteen_supplier' => 'Supplier Payment', 'canteen_menu' => 'Items',
                            'canteen_pos' => 'Sales (POS)', 'canteen_due' => 'Due Collection',
                            'canteen_stock_adjustment' => 'Stock Adjustment', 'canteen_reports' => 'Reports', 'canteen_settings' => 'Settings',
                        ];
                        echo 'Canteen Module > ' . ($canteen_labels[$page] ?? 'Management');
                    } elseif (in_array($page, ['promo_bulk_sms', 'promo_groups', 'promo_contacts', 'promo_import_contacts', 'promo_send_sms', 'promo_sms_report'], true)) {
                        $promo_labels = [
                            'promo_bulk_sms' => 'Bulk SMS (All / Class-wise)',
                            'promo_groups' => 'My Groups', 'promo_contacts' => 'My Contacts',
                            'promo_import_contacts' => 'Import Contacts', 'promo_send_sms' => 'Send Custom SMS',
                            'promo_sms_report' => 'SMS Details Report',
                        ];
                        echo 'Promotional Module > ' . ($promo_labels[$page] ?? 'Management');
                    } elseif ($page == 'whatsapp_settings') {
                        echo 'Global Settings > WhatsApp API Settings';
                    } elseif ($page == 'admissions') {
                        echo 'Student Module > Pending Admission Applications';
                    } elseif ($page == 'current_student_list') {
                        echo "Students Module > Manage Student Information's (Current)";
                    } elseif ($page == 'archive_student_list') {
                        echo "Students Module > Manage Student Information's (Archive)";
                    } elseif ($page == 'student_promote') {
                        echo "Students Module > Student Promotion";
                    } elseif ($page == 'print_transfer_certificate') {
                        echo "Students Module > Student Transfer Certificate";
                    } elseif ($page == 'student_bulk_edit') {
                        echo 'Student Module > Bulk Quick Edit (Spreadsheet)';
                    } elseif (in_array($page, ['student_admission', 'print_admission_form', 'current_student_search', 'archive_student_search', 'student_switch', 'student_branch_transfer', 'print_student_id_card', 'student_biometric_export', 'student_migration', 'print_student_testimonial', 'print_certificate'], true)) {
                        $sm_labels = [
                            'student_admission' => 'Student Admission', 'print_admission_form' => 'Print Admission Form',
                            'current_student_search' => 'Current Student Search',
                            'archive_student_search' => 'Archive Student Search', 'student_switch' => 'Student Switch Process',
                            'student_branch_transfer' => 'Student Branch Transfer',
                            'print_student_id_card' => 'Print Students ID Card', 'student_biometric_export' => 'Student Biometric Export',
                            'student_migration' => 'Student Migration Process', 'print_student_testimonial' => 'Print Student Testimonial',
                            'print_certificate' => 'Print Certificate',
                        ];
                        echo 'Student Module > ' . ($sm_labels[$page] ?? '');
                    } elseif ($page == 'attendance_today') {
                        echo 'Students > Student Attendances > Today Students Attendance';
                    } elseif ($page == 'attendance_manual') {
                        echo 'Students > Student Attendance > Add Student Attendance';
                    } elseif ($page == 'attendance_rfid_kiosk') {
                        echo 'Attendance Module > Student Attendance > RFID / Card Live Kiosk';
                    } elseif ($page == 'attendance_absent_list') {
                        echo 'Students > Student Attendances > Absent Student List';
                    } elseif ($page == 'attendance_details') {
                        echo 'Students > Student Attendance > Attendance Details';
                    } elseif ($page == 'attendance_daily_summary') {
                        echo 'Attendance Module > Student Attendance > Attendance Summary (Daily)';
                    } elseif ($page == 'attendance_monthly_summary') {
                        echo 'Attendance Module > Student Attendance > Attendance Summary (Monthly)';
                    } elseif ($page == 'hr_employee_type') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Human Resource > Employee Types > ' . ($sv === 'add' ? 'Add Employee Type' : ($sv === 'edit' ? 'Edit Employee Type' : 'Manage Employee Type'));
                    } elseif ($page == 'hr_designation') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Human Resource > Designations > ' . ($sv === 'add' ? 'Add Designation' : ($sv === 'edit' ? 'Edit Designation' : 'Manage Designation'));
                    } elseif ($page == 'hr_working_shift') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'HR & Payrolls > Working Shift > ' . ($sv === 'add' ? 'Add Working Shift' : ($sv === 'edit' ? 'Edit Working Shift' : 'Manage Working Shift'));
                    } elseif ($page == 'hr_employee_add') {
                        echo 'Human Resource > HR Module > ' . (($_GET['id'] ?? 0) ? 'Edit Employee' : 'Add Employee');
                    } elseif ($page == 'hr_employee_view') {
                        echo 'Human Resource > Employees > View Employee';
                    } elseif ($page == 'hr_employee_list' || $page == 'transport_drivers') {
                        echo ($page === 'transport_drivers' || ($_GET['tab'] ?? '') === 'transport') ? 'Transport Module > Driver & Helper' : 'Human Resource > Employees > Manage Employees';
                    } elseif ($page == 'hr_employee_search') {
                        echo 'Human Resource > Employee Search';
                    } elseif ($page == 'hr_employee_id_card') {
                        echo 'Human Resource > Employees ID Card';
                    } elseif ($page == 'hr_employee_export') {
                        echo 'Human Resource > HR Module > Employees Export (Att.)';
                    } elseif ($page == 'leave_types') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Leave Module > Leave Types > ' . ($sv === 'add' ? 'Add Leave Type' : ($sv === 'edit' ? 'Edit Leave Type' : 'Manage Leave Type'));
                    } elseif ($page == 'leave_entry') {
                        echo 'Leave Module > Leave Registers > Leave Entry';
                    } elseif ($page == 'leave_manage') {
                        echo 'Leave Module > Leave Registers > Manage Leave Register';
                    } elseif ($page == 'payroll_head') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Human Resource > Payroll Module > Payroll Head' . ($sv === 'add' ? ' > Add Payroll Head' : ($sv === 'edit' ? ' > Edit Payroll Head' : ''));
                    } elseif ($page == 'payroll_employee_payscale') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Human Resource > Payroll Module > Employee Payscale' . ($sv === 'add' ? ' > Add Payscale' : ($sv === 'edit' ? ' > Edit Payscale' : ''));
                    } elseif ($page == 'payroll_salary_chart') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Human Resource > Payroll Module > Employee Salary Chart' . ($sv === 'add' ? ' > Add Employee Salary Chart' : ($sv === 'edit' ? ' > Edit Employee Salary Chart' : ''));
                    } elseif ($page == 'exam_master_settings') {
                        echo 'Exam Module > Exam Settings > Exam Master Settings';
                    } elseif ($page == 'exam_models') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Exam Module > Exam Settings > Exam Models' . ($sv === 'add' ? ' > Create Model' : ($sv === 'edit' ? ' > Edit Model' : ''));
                    } elseif ($page == 'exam_duty_plan') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Teacher Routine &amp; Duty Plan';
                    } elseif ($page == 'result_settings') {
                        echo 'Result Module > Result Settings > Result Master Settings';
                    } elseif ($page == 'result_custom_model') {
                        echo 'Result Module > Result Settings > Custom Model Builder';
                    } elseif ($page == 'result_grade_points') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Result Module > Result Settings > Grade Points' . ($sv === 'add' ? ' > Add Grade Point' : ($sv === 'edit' ? ' > Edit Grade Point' : ''));
                    } elseif ($page == 'result_exam_terms') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Exam Module > Exam Settings > Exam Terms' . ($sv === 'add' ? ' > Add Exam Term' : ($sv === 'edit' ? ' > Edit Exam Term' : ''));
                    } elseif ($page == 'result_term_settings') {
                        echo 'Result Module > Result Settings > Term Publish Settings';
                    } elseif ($page == 'result_exam_parts') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Exam Module > Exam Settings > Exam Parts' . ($sv === 'add' ? ' > Add Exam Part' : ($sv === 'edit' ? ' > Edit Exam Part' : ''));
                    } elseif ($page == 'result_assign_exams') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Exam Module > Exam Settings > Assign Exam' . ($sv === 'add' ? ' > Assign Exam' : '');
                    } elseif ($page == 'result_formative_settings') {
                        echo 'Result Module > Result Settings > Formative / Class Test';
                    } elseif ($page == 'result_merit_tiebreaker') {
                        echo 'Result Module > Result Settings > Merit Tie-Breaker';
                    } elseif ($page == 'result_lock_control') {
                        echo 'Result Module > Result Settings > Result Lock/Unlock';
                    } elseif ($page == 'result_assign_subject_teacher') {
                        echo 'Exam Module > Exam Settings > Assign Subject to Teacher';
                    } elseif ($page == 'result_working_days') {
                        $sv = $_GET['view'] ?? 'list';
                        $cur_sess = $pdo->query("SELECT session_name FROM academic_sessions WHERE is_current_session=1 LIMIT 1")->fetch();
                        echo 'Exam Module > Exam Settings > ' . ($sv === 'add' ? 'Add Working Days for Session : ' . ($cur_sess['session_name'] ?? '') : 'Working Days');
                    } elseif ($page == 'result_exam_routine') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Exam Routine';
                    } elseif ($page == 'result_exam_eligibility') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Exam Eligibility';
                    } elseif ($page == 'result_attendance_subject') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Attendance (Subject)';
                    } elseif ($page == 'result_attendance_exam') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Attendance (Exam)';
                    } elseif ($page == 'result_exam_seat_plan') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Exam Seat Plan';
                    } elseif ($page == 'result_exam_fee_settings') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Exam Fee Gateway Settings';
                    } elseif ($page == 'result_exam_fee_collection') {
                        echo 'Exam Module > Exam Operations &amp; Fees > Exam Fee Online Payments';
                    } elseif ($page == 'result_formative_report') {
                        echo 'Result Module > Marks Entry > Formative / Class Test Report';
                    } elseif ($page == 'result_formative_entry') {
                        echo 'Result Module > Marks Entry > Formative / Class Test Entry';
                    } elseif ($page == 'result_term_attendance_summary') {
                        echo 'Result Module > Marks Entry > Term Attendance Summary';
                    } elseif ($page == 'result_marks_entry_subject') {
                        echo 'Result Module > Marks Entry > Marks Entry (Subject)';
                    } elseif ($page == 'result_marks_entry_exam') {
                        echo 'Result Module > Marks Entry > Marks Entry (Exam)';
                    } elseif ($page == 'result_admit_card_customize') {
                        echo 'Exam Module > Exam Documents &amp; Blank Sheets > Customize Admit Card';
                    } elseif ($page == 'result_download_admit_card') {
                        echo 'Exam Module > Exam Documents &amp; Blank Sheets > Download Admit Card';
                    } elseif ($page == 'result_attendance_blank_sheet') {
                        echo 'Exam Module > Exam Documents &amp; Blank Sheets > Attendance Blank Sheet';
                    } elseif ($page == 'result_marks_entry_blank_sheet') {
                        echo 'Exam Module > Exam Documents &amp; Blank Sheets > Marks Entry Blank Sheet';
                    } elseif ($page == 'result_tabulation_sheet') {
                        echo 'Result Module > Result Sheets &amp; Print > Tabulation Sheet';
                    } elseif ($page == 'result_students_merit_list') {
                        echo 'Result Module > Result Sheets &amp; Print > Students Merit List';
                    } elseif ($page == 'result_students_report_card') {
                        echo 'Result Module > Result Sheets &amp; Print > Students Report Card';
                    } elseif ($page == 'result_final_aggregated_result') {
                        echo 'Result Module > Result Sheets &amp; Print > Final Aggregated Result';
                    } elseif ($page == 'result_summary_report') {
                        echo 'Result Module > Result Analytics > Result Summary (Class &amp; Gender)';
                    } elseif ($page == 'result_subject_analysis') {
                        echo 'Result Module > Result Analytics > Subject-wise Performance Analysis';
                    } elseif ($page == 'result_student_progress') {
                        echo 'Result Module > Result Analytics > Student Progress Tracking';
                    } elseif ($page == 'result_section_comparison') {
                        echo 'Result Module > Result Analytics > Class/Section Comparison Report';
                    } elseif ($page == 'result_performer_alert') {
                        echo 'Result Module > Result Analytics > Top/Bottom Performer Alert';
                    } elseif ($page == 'result_marks_pending') {
                        echo 'Result Module > Marks Entry > Marks Entry Pending Status';
                    } elseif ($page == 'result_view_marks') {
                        echo 'Result Module > Marks Entry > View Marks';
                    } elseif ($page == 'result_bulk_pdf_export') {
                        echo 'Result Module > Result Sheets &amp; Print > Bulk Result PDF Export';
                    } elseif ($page == 'result_multiyear_cgpa') {
                        echo 'Result Module > Result Sheets &amp; Print > Multi-Year CGPA';
                    } elseif ($page == 'result_question_create') {
                        echo 'Question Management > Create Question';
                    } elseif ($page == 'result_question_list') {
                        echo 'Question Management > Question List';
                    } elseif ($page == 'teacher_questions') {
                        echo 'Question Management > Teacher Questions';
                    } elseif ($page == 'accounts_chart') {
                        echo 'Accounts Module > Chart of Accounts';
                    } elseif (in_array($page, ['accounts_journal_voucher', 'accounts_receipt_voucher', 'accounts_payment_voucher', 'accounts_contra_voucher'], true)) {
                        $ac_voucher_labels = [
                            'accounts_journal_voucher' => 'Journal Voucher', 'accounts_receipt_voucher' => 'Receipt Voucher',
                            'accounts_payment_voucher' => 'Payment Voucher', 'accounts_contra_voucher' => 'Contra Voucher',
                        ];
                        echo 'Accounts Module > Vouchers > ' . $ac_voucher_labels[$page];
                    } elseif (in_array($page, ['accounts_ledger', 'accounts_trial_balance', 'accounts_profit_loss', 'accounts_balance_sheet'], true)) {
                        $ac_report_labels = [
                            'accounts_ledger' => 'General Ledger', 'accounts_trial_balance' => 'Trial Balance',
                            'accounts_profit_loss' => 'Profit & Loss', 'accounts_balance_sheet' => 'Balance Sheet',
                        ];
                        echo 'Accounts Module > Reports > ' . $ac_report_labels[$page];
                    } elseif (in_array($page, ['accounts_vendors', 'accounts_vendor_bills', 'accounts_vendor_payment'], true)) {
                        $ac_ap_labels = [
                            'accounts_vendors' => 'Vendors', 'accounts_vendor_bills' => 'Vendor Bills',
                            'accounts_vendor_payment' => 'Vendor Payment',
                        ];
                        echo 'Accounts Module > Accounts Payable > ' . $ac_ap_labels[$page];
                    } elseif ($page == 'finance_head') {
                        echo 'Finance Module > Accounts Head';
                    } elseif (in_array($page, ['finance_admission_fees', 'finance_monthly_fees', 'finance_student_fees', 'finance_student_waiver', 'finance_quick_collection', 'finance_fees_collection', 'finance_fees_recollection', 'finance_collection_invoice_list', 'finance_online_payments', 'finance_money_receipt_settings'], true)) {
                        $finance_student_labels = [
                            'finance_admission_fees' => 'Admission Fees', 'finance_monthly_fees' => 'Monthly Fees',
                            'finance_student_fees' => 'Students Fees Settings', 'finance_student_waiver' => 'Students Wise Waiver',
                            'finance_quick_collection' => 'Student Fees Collection (Quick)', 'finance_fees_collection' => 'Student Fees Collection',
                            'finance_fees_recollection' => 'Fees Re-collection', 'finance_collection_invoice_list' => 'Money Receipt List',
                            'finance_online_payments' => 'Online Fee Payments', 'finance_money_receipt_settings' => 'Money Receipt Settings',
                        ];
                        echo 'Finance Module > Students Accounts > ' . $finance_student_labels[$page];
                    } elseif (in_array($page, ['finance_receive_voucher', 'finance_payment_voucher', 'finance_vouchers_list'], true)) {
                        $finance_voucher_labels = [
                            'finance_receive_voucher' => 'Receive Voucher (+)', 'finance_payment_voucher' => 'Payment Voucher (-)',
                            'finance_vouchers_list' => 'Vouchers List (+/-)',
                        ];
                        echo 'Finance Module > Accounts Voucher > ' . $finance_voucher_labels[$page];
                    } elseif ($page == 'finance_voucher_print') {
                        echo 'Finance Module > Accounts Voucher > Print Voucher';
                    } elseif (in_array($page, ['finance_daily_collection', 'finance_report_fees_collection', 'finance_income_expense_report', 'finance_students_dues', 'finance_students_ledger', 'finance_report_students_waiver', 'finance_accounts_ledger', 'finance_trial_balance', 'finance_cash_book', 'finance_bank_book', 'finance_balance_sheet', 'finance_payable_receivable'], true)) {
                        $finance_report_labels = [
                            'finance_daily_collection' => 'Daily Collection', 'finance_report_fees_collection' => 'Fees Collection',
                            'finance_income_expense_report' => 'Annual / Period Income & Expense',
                            'finance_students_dues' => 'Students Dues', 'finance_students_ledger' => 'Students Ledger',
                            'finance_report_students_waiver' => 'Students Waiver', 'finance_accounts_ledger' => 'Accounts Ledger',
                            'finance_trial_balance' => 'Trial Balance', 'finance_cash_book' => 'Cash Book',
                            'finance_bank_book' => 'Bank Book', 'finance_balance_sheet' => 'Balance Sheet',
                            'finance_payable_receivable' => 'Payable / Receivable',
                        ];
                        echo 'Finance Module > Finance Reports > ' . $finance_report_labels[$page];
                    } elseif ($page == 'finance_students_due_details') {
                        echo 'Finance Module > Finance Reports > Students Dues > Student Due Details';
                    } elseif ($page == 'finance_student_due_month_details') {
                        echo 'Finance Module > Finance Reports > Students Dues > Month Details';
                    } elseif (in_array($page, ['scholarship_types', 'scholarship_award', 'scholarship_disbursement', 'scholarship_report', 'poor_fund_aid', 'scholarship_applications'], true)) {
                        $scholarship_labels = [
                            'scholarship_types' => 'Scholarship Types', 'scholarship_award' => 'Assign Scholarship',
                            'scholarship_disbursement' => 'Process Disbursement', 'scholarship_report' => 'Scholarship Report',
                            'poor_fund_aid' => 'Poor Fund / Charity Aid', 'scholarship_applications' => 'Scholarship Applications',
                        ];
                        echo 'Finance Module > Scholarship & Welfare > ' . $scholarship_labels[$page];
                    } elseif ($page == 'admission_selection') {
                        echo 'Student Module > Admission Test / Lottery Selection';
                    } elseif (in_array($page, ['admission_settings', 'admission_applicants', 'admission_mark_entry', 'admission_publish', 'admission_seat_plan', 'print_admission_slip'], true)) {
                        $adm_labels = [
                            'admission_settings' => 'Settings', 'admission_applicants' => 'Applied Student List',
                            'admission_mark_entry' => 'Mark Entry', 'admission_publish' => 'Result / Publish',
                            'admission_seat_plan' => 'Seat Plan', 'print_admission_slip' => 'Print Admission Slip',
                        ];
                        echo 'Admission Module > Admission Test / Lottery > ' . ($adm_labels[$page] ?? '');
                    } elseif ($page === 'admission_payment_settings') {
                        echo 'Global Settings > Payment Gateway Settings';
                    } elseif ($page === 'admission_fee_claims') {
                        echo 'Admission Module > Fee Claims / Payments';
                    } elseif (in_array($page, ['payroll_generate_salary_sheet', 'payroll_salary_payment', 'payroll_salary_report', 'payroll_payslip_print'], true)) {
                        $payroll_labels = [
                            'payroll_generate_salary_sheet' => 'Generate Salary Sheet',
                            'payroll_salary_payment' => 'Employee Salary Payment', 'payroll_salary_report' => 'Employee Salary Report',
                            'payroll_payslip_print' => 'Employee Pay Slip Print',
                        ];
                        echo 'Human Resource > Payroll Module > ' . ($payroll_labels[$page] ?? '');
                    } elseif ($page == 'library_categories') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Library Module > Book Categories > ' . ($sv === 'add' ? 'Add Category' : ($sv === 'edit' ? 'Edit Category' : 'Manage Category'));
                    } elseif ($page == 'library_books') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Library Module > Book Management > ' . ($sv === 'add' ? 'Add Book' : ($sv === 'edit' ? 'Edit Book' : 'All Books'));
                    } elseif ($page == 'library_issue') {
                        echo 'Library Module > Issue Book';
                    } elseif ($page == 'library_return') {
                        echo 'Library Module > Return Book & Fine Collection';
                    } elseif ($page == 'library_reports') {
                        echo 'Library Module > Reports';
                    } elseif ($page == 'library_settings') {
                        echo 'Library Module > Settings';
                    } elseif ($page == 'transport_vehicles') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Transport Module > Vehicle Management > ' . ($sv === 'add' ? 'Add Vehicle' : ($sv === 'edit' ? 'Edit Vehicle' : 'All Vehicles'));
                    } elseif ($page == 'transport_routes') {
                        $sv = $_GET['view'] ?? 'list';
                        echo 'Transport Module > Route Management > ' . ($sv === 'add' ? 'Add Route' : ($sv === 'edit' ? 'Edit Route' : 'All Routes'));
                    } elseif ($page == 'transport_stops') {
                        echo 'Transport Module > Route Management > Stops';
                    } elseif ($page == 'transport_assign_student') {
                        echo 'Transport Module > Assign Student';
                    } elseif ($page == 'transport_assign_staff') {
                        echo 'Transport Module > Assign Staff';
                    } elseif ($page == 'transport_fees') {
                        echo 'Transport Module > Fee Collection';
                    } elseif ($page == 'transport_gps_settings') {
                        echo 'Transport Module > GPS Settings';
                    } elseif ($page == 'transport_live_map') {
                        echo 'Transport Module > Live GPS Map';
                    } elseif ($page == 'website_settings') {
                        echo 'Website Module > Website Settings';
                    } elseif ($page == 'website_directory') {
                        echo 'Website Module > Teachers & Staff Categories';
                    } elseif ($page == 'website_notice') {
                        echo 'Website Module > Notice List';
                    } elseif ($page == 'website_slider') {
                        echo 'Website Module > Slider List';
                    } elseif ($page == 'website_message') {
                        echo 'Website Module > Message Corner';
                    } elseif ($page == 'website_gallery') {
                        echo 'Website Module > Gallery List';
                    } elseif ($page == 'website_why_choose') {
                        echo 'Website Module > Why Choose Image';
                    } elseif ($page == 'website_menu') {
                        echo 'Website Module > Menu List';
                    } elseif ($page == 'website_content') {
                        echo 'Website Module > Content List';
                    } elseif ($page == 'website_breaking_news') {
                        echo 'Website Module > Breaking News';
                    } elseif ($page == 'website_album') {
                        echo 'Website Module > Album List';
                    } elseif ($page == 'website_news') {
                        echo 'Website Module > News List';
                    } elseif ($page == 'website_events') {
                        echo 'Website Module > Events List';
                    } elseif ($page == 'website_facilities') {
                        echo 'Website Module > Facilities List';
                    } elseif ($page == 'website_career') {
                        echo 'Website Module > Career List';
                    } elseif ($page == 'website_board_result') {
                        echo 'Website Module > Board Result';
                    } elseif ($page == 'website_useful_links') {
                        echo 'Website Module > Useful Links';
                    } elseif ($page == 'website_social') {
                        echo 'Website Module > Social Media';
                    } elseif ($page == 'website_downloads') {
                        echo 'Website Module > Downloads & Syllabus';
                    } elseif ($page == 'website_inquiries') {
                        echo 'Website Module > Contact Inquiries';
                    } elseif ($page == 'website_govt_apa') {
                        echo 'Website Module > Govt Theme Settings > এপিএ (APA)';
                    } elseif ($page == 'website_govt_suddhachar') {
                        echo 'Website Module > Govt Theme Settings > শুদ্ধাচার কৌশল';
                    } elseif ($page == 'student_import') {
                        echo 'Student Module > Import Students';
                    } elseif ($page == 'student_book_distribution') {
                        echo 'Student Module > Book Distribution Sheet (বই বিতরণ শিট)';
                    } elseif ($page == 'hr_employee_import') {
                        echo 'HR Module > Import Employees';
                    } elseif ($page == 'homework') {
                        echo 'E-Learning Module > Homework';
                    } elseif ($page == 'lesson_plan') {
                        echo 'E-Learning Module > Lesson Plan';
                    } elseif ($page == 'live_class') {
                        echo 'E-Learning Module > Live Class';
                    } elseif ($page == 'live_class_host') {
                        echo 'E-Learning Module > Live Class > Host';
                    } elseif ($page == 'live_class_settings') {
                        echo 'E-Learning Module > Live Class Setting';
                    } elseif ($page == 'recorded_class') {
                        echo 'E-Learning Module > Recorded Class';
                    } elseif ($page == 'live_class_youtube_connect') {
                        echo 'E-Learning Module > Live Class > YouTube Connect';
                    } elseif (in_array($page, ['login_logs', 'security_active_sessions', 'security_settings', 'security_activity_log'], true)) {
                        $security_labels = [
                            'login_logs' => 'Login / Session Log', 'security_active_sessions' => 'Active Sessions',
                            'security_settings' => 'Session Timeout Settings', 'security_activity_log' => 'Activity Log',
                        ];
                        echo 'System & Security > ' . $security_labels[$page];
                    } else {
                        echo htmlspecialchars(ucfirst(str_replace('_', ' ', $page)));
                    }
                    ?>
                </span>
                <span>
                    Branch &raquo; 
                    <?php echo htmlspecialchars(branch_current_name($pdo)); ?>
                </span>
            </div>
        </div>

        <!-- CONTENT BODY (ROUTER) -->
        <div class="content-body">
            <?php if($pass_msg): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fa-solid fa-check-circle me-2"></i> <?php echo htmlspecialchars($pass_msg); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php if($pass_err): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i> <?php echo htmlspecialchars($pass_err); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <?php
            // Modular file routing — SECURITY: শুধুমাত্র whitelist করা page => file
            // ম্যাপিং থেকে include হবে। $_GET['page'] সরাসরি ফাইল পাথ বানাতে
            // ব্যবহার করা হয় না, তাই Local File Inclusion / path traversal সম্ভব না।
            $page_map = [
                'dashboard'  => 'dashboard.php',
                'institute'  => 'institute.php',
                'academic'   => 'dashboard.php',
                'academic_session' => 'academic_session.php',
                'academic_medium'  => 'academic_medium.php',
                'academic_shift'   => 'academic_shift.php',
                'academic_class'   => 'academic_class.php',
                'academic_class_import' => 'academic_class_import.php',
                'academic_section' => 'academic_section.php',
                'academic_group'   => 'academic_group.php',
                'academic_subject' => 'academic_subject.php',
                'academic_subject_import' => 'academic_subject_import.php',
                'academic_calendar' => 'academic_calendar.php',
                'print_academic_calendar' => 'print_academic_calendar.php',
                'academic_transfer_certificate' => 'academic_transfer_certificate.php',
                'inventory'  => 'inventory_items.php',
                'inventory_items' => 'inventory_items.php',
                'inventory_purchase' => 'inventory_purchase.php',
                'inventory_sales' => 'inventory_sales.php',
                'inventory_due' => 'inventory_due.php',
                'inventory_supplier' => 'inventory_supplier.php',
                'inventory_adjustment' => 'inventory_adjustment.php',
                'inventory_reports' => 'inventory_reports.php',
                'inventory_sales_return' => 'inventory_sales_return.php',
                'inventory_settings' => 'inventory_settings.php',
                'canteen_raw_materials'    => 'canteen_raw_materials.php',
                'canteen_purchase'         => 'canteen_purchase.php',
                'canteen_supplier'         => 'canteen_supplier.php',
                'canteen_menu'             => 'canteen_menu.php',
                'canteen_pos'              => 'canteen_pos.php',
                'canteen_due'              => 'canteen_due.php',
                'canteen_stock_adjustment' => 'canteen_stock_adjustment.php',
                'canteen_reports'          => 'canteen_reports.php',
                'canteen_settings'         => 'canteen_settings.php',
                'promo_bulk_sms'           => 'promo_bulk_sms.php',
                'promo_groups'             => 'promo_groups.php',
                'promo_contacts'           => 'promo_contacts.php',
                'promo_import_contacts'    => 'promo_import_contacts.php',
                'promo_send_sms'           => 'promo_send_sms.php',
                'promo_sms_report'         => 'promo_sms_report.php',
                'whatsapp_settings'        => 'whatsapp_settings.php',
                'admissions' => 'admissions.php',
                'admission_selection' => 'admission_selection.php',
                'admission_settings' => 'admission_settings.php',
                'admission_applicants' => 'admission_applicants.php',
                'admission_mark_entry' => 'admission_mark_entry.php',
                'admission_publish' => 'admission_publish.php',
                'admission_seat_plan' => 'admission_seat_plan.php',
                'print_admission_slip' => 'print_admission_slip.php',
                'admission_payment_settings' => 'admission_payment_settings.php',
                'admission_fee_claims' => 'admission_fee_claims.php',
                'current_student_list' => 'student_list.php',
                'student_book_distribution' => 'student_book_distribution.php',
                'archive_student_list' => 'student_list.php',
                'student_promote' => 'student_promote.php',
                'student_admission'          => 'student_admission.php',
                'print_admission_form'       => 'print_admission_form.php',
                'current_student_search'     => 'student_search.php',
                'archive_student_search'     => 'student_search.php',
                'student_switch'             => 'student_switch.php',
                'student_branch_transfer'    => 'student_branch_transfer.php',
                'print_student_id_card'      => 'print_student_id_card.php',
                'student_biometric_export'   => 'student_biometric_export.php',
                'student_migration'          => 'student_migration.php',
                'print_student_testimonial'  => 'print_student_testimonial.php',
                'print_transfer_certificate' => 'print_transfer_certificate.php',
                'print_certificate'          => 'print_certificate.php',
                'branch'     => 'branch.php',
                'sms_settings' => 'sms_settings.php',
                'device_settings' => 'device_settings.php',
                'routine_general' => 'routine_general.php',
                'routine_dynamic' => 'routine_dynamic.php',
                'routine_view'    => 'routine_view.php',
                'routine_auto_generate' => 'routine_auto_generate.php',
                'library_categories' => 'library_categories.php',
                'library_books'      => 'library_books.php',
                'library_issue'      => 'library_issue.php',
                'library_return'     => 'library_return.php',
                'library_reports'    => 'library_reports.php',
                'library_settings'   => 'library_settings.php',
                'transport_vehicles'        => 'transport_vehicles.php',
                'transport_drivers'         => 'hr_employee_list.php',
                'transport_routes'          => 'transport_routes.php',
                'transport_stops'           => 'transport_stops.php',
                'transport_assign_student'  => 'transport_assign_student.php',
                'transport_assign_staff'    => 'transport_assign_staff.php',
                'transport_fees'            => 'transport_fees.php',
                'transport_gps_settings'    => 'transport_gps_settings.php',
                'transport_live_map'        => 'transport_live_map.php',
                'website_settings'  => 'website_settings.php',
                'website_directory' => 'website_directory.php',
                'website_notice'    => 'website.php',
                'website_slider'  => 'website.php',
                'website_message' => 'website_message.php',
                'website_gallery' => 'website.php',
                'website_why_choose'    => 'website_content.php',
                'website_menu'          => 'website_content.php',
                'website_content'       => 'website_content.php',
                'website_breaking_news' => 'website_content.php',
                'website_album'         => 'website_media.php',
                'website_news'          => 'website_media.php',
                'website_events'        => 'website_media.php',
                'website_facilities'    => 'website_facilities.php',
                'website_career'        => 'website_misc.php',
                'website_board_result'  => 'website_misc.php',
                'website_useful_links'  => 'website_misc.php',
                'website_social'        => 'website_misc.php',
                'website_downloads'     => 'website_misc.php',
                'website_inquiries'     => 'website_misc.php',
                'website_govt_apa'         => 'website_govt_theme.php',
                'website_govt_suddhachar'  => 'website_govt_theme.php',
                'student_import'  => 'student_import.php',
                'student_bulk_edit' => 'student_bulk_edit.php',
                'hr_employee_import' => 'hr_employee_import.php',
                'attendance_today'            => 'attendance_today.php',
                'attendance_manual'           => 'attendance_manual.php',
                'attendance_rfid_kiosk'       => 'attendance_rfid_kiosk.php',
                'attendance_absent_list'      => 'attendance_absent_list.php',
                'attendance_details'          => 'attendance_details.php',
                'attendance_daily_summary'    => 'attendance_daily_summary.php',
                'attendance_monthly_summary'  => 'attendance_monthly_summary.php',
                'hr_employee_type'            => 'hr_employee_type.php',
                'hr_designation'              => 'hr_designation.php',
                'hr_working_shift'            => 'hr_working_shift.php',
                'hr_employee_add'             => 'hr_employee_add.php',
                'hr_employee_view'            => 'hr_employee_view.php',
                'hr_employee_list'            => 'hr_employee_list.php',
                'hr_employee_search'          => 'hr_employee_search.php',
                'hr_employee_id_card'         => 'hr_employee_id_card.php',
                'hr_employee_export'          => 'hr_employee_export.php',
                'leave_types'                 => 'leave_types.php',
                'leave_entry'                 => 'leave_entry.php',
                'leave_manage'                => 'leave_manage.php',
                'payroll_head'                => 'payroll_head.php',
                'exam_master_settings'        => 'exam_master_settings.php',
                'exam_models'                 => 'exam_models.php',
                'exam_duty_plan'              => 'exam_duty_plan.php',
                'result_settings'             => 'result_settings.php',
                'result_custom_model'         => 'result_custom_model.php',
                'result_grade_points'         => 'result_grade_points.php',
                'result_exam_terms'           => 'result_exam_terms.php',
                'result_term_settings'        => 'result_term_settings.php',
                'result_exam_parts'           => 'result_exam_parts.php',
                'result_assign_exams'         => 'result_assign_exams.php',
                'result_formative_settings'   => 'result_formative_settings.php',
                'result_merit_tiebreaker'     => 'result_merit_tiebreaker.php',
                'result_assign_subject_teacher' => 'result_assign_subject_teacher.php',
                'result_working_days'         => 'result_working_days.php',
                'result_exam_routine'         => 'result_exam_routine.php',
                'result_exam_eligibility'     => 'result_exam_eligibility.php',
                'result_attendance_subject'   => 'result_attendance_subject.php',
                'result_attendance_exam'      => 'result_attendance_exam.php',
                'result_exam_seat_plan'       => 'result_exam_seat_plan.php',
                'result_exam_fee_settings'    => 'result_exam_fee_settings.php',
                'result_exam_fee_collection'  => 'result_exam_fee_collection.php',
                'result_marks_entry_subject'  => 'result_marks_entry_subject.php',
                'result_formative_entry'      => 'result_formative_entry.php',
                'result_term_attendance_summary' => 'result_term_attendance_summary.php',
                'result_formative_report'     => 'result_formative_report.php',
                'result_marks_entry_exam'     => 'result_marks_entry_exam.php',
                'result_admit_card_customize' => 'result_admit_card_customize.php',
                'result_download_admit_card'  => 'result_download_admit_card.php',
                'result_attendance_blank_sheet' => 'result_attendance_blank_sheet.php',
                'result_marks_entry_blank_sheet' => 'result_marks_entry_blank_sheet.php',
                'result_tabulation_sheet'     => 'result_tabulation_sheet.php',
                'result_students_merit_list'  => 'result_students_merit_list.php',
                'result_final_aggregated_result' => 'result_final_aggregated_result.php',
                'result_summary_report'     => 'result_summary_report.php',
                'result_subject_analysis'     => 'result_subject_analysis.php',
                'result_student_progress'     => 'result_student_progress.php',
                'result_section_comparison'   => 'result_section_comparison.php',
                'result_performer_alert'      => 'result_performer_alert.php',
                'result_marks_pending'        => 'result_marks_pending.php',
                'result_view_marks'           => 'result_view_marks.php',
                'result_bulk_pdf_export'      => 'result_bulk_pdf_export.php',
                'result_multiyear_cgpa'       => 'result_multiyear_cgpa.php',
                'result_lock_control'         => 'result_lock_control.php',
                'result_students_report_card' => 'result_students_report_card.php',
                'result_question_create'      => 'result_question_create.php',
                'result_question_list'        => 'result_question_list.php',
                'teacher_questions'           => 'teacher_questions.php',
                'accounts_chart'                => 'accounts_chart.php',
                'accounts_journal_voucher'      => 'accounts_journal_voucher.php',
                'accounts_receipt_voucher'      => 'accounts_journal_voucher.php',
                'accounts_payment_voucher'      => 'accounts_journal_voucher.php',
                'accounts_contra_voucher'       => 'accounts_journal_voucher.php',
                'accounts_ledger'               => 'accounts_ledger.php',
                'accounts_trial_balance'        => 'accounts_trial_balance.php',
                'accounts_profit_loss'          => 'accounts_profit_loss.php',
                'accounts_balance_sheet'        => 'accounts_balance_sheet.php',
                'accounts_vendors'              => 'accounts_vendors.php',
                'accounts_vendor_bills'         => 'accounts_vendor_bills.php',
                'accounts_vendor_payment'       => 'accounts_vendor_payment.php',
                'finance_head'                 => 'finance_head.php',
                'finance_admission_fees'       => 'finance_admission_fees.php',
                'finance_monthly_fees'         => 'finance_monthly_fees.php',
                'finance_student_fees'         => 'finance_student_fees.php',
                'finance_student_waiver'       => 'finance_student_waiver.php',
                'finance_quick_collection'     => 'finance_quick_collection.php',
                'finance_fees_collection'      => 'finance_fees_collection.php',
                'finance_fees_recollection'    => 'finance_fees_recollection.php',
                'finance_collection_invoice_list' => 'finance_collection_invoice_list.php',
                'finance_money_receipt_settings' => 'finance_money_receipt_settings.php',
                'finance_online_payments'      => 'finance_online_payments.php',
                'finance_receive_voucher'      => 'finance_receive_voucher.php',
                'finance_payment_voucher'      => 'finance_payment_voucher.php',
                'finance_vouchers_list'        => 'finance_vouchers_list.php',
                'scholarship_types'            => 'scholarship_types.php',
                'scholarship_award'            => 'scholarship_award.php',
                'scholarship_disbursement'     => 'scholarship_disbursement.php',
                'scholarship_report'           => 'scholarship_report.php',
                'scholarship_applications'     => 'scholarship_applications.php',
                'poor_fund_aid'                => 'poor_fund_aid.php',
                'finance_voucher_print'        => 'finance_voucher_print.php',
                'finance_daily_collection'     => 'finance_daily_collection.php',
                'finance_report_fees_collection' => 'finance_report_fees_collection.php',
                'finance_income_expense_report'  => 'finance_income_expense_report.php',
                'asset_dashboard'              => 'asset_dashboard.php',
                'asset_campus'                 => 'asset_campus.php',
                'asset_rooms'                  => 'asset_rooms.php',
                'asset_items'                  => 'asset_items.php',
                'asset_transfers'              => 'asset_transfers.php',
                'asset_categories'             => 'asset_categories.php',
                'asset_maintenance'            => 'asset_maintenance.php',
                'asset_audit'                  => 'asset_audit.php',
                'hostel_dashboard'             => 'hostel_dashboard.php',
                'hostel_rooms'                 => 'hostel_rooms.php',
                'hostel_allocations'           => 'hostel_allocations.php',
                'hostel_staff'                 => 'hostel_staff.php',
                'hostel_mess'                  => 'hostel_mess.php',
                'hostel_gatepass'              => 'hostel_gatepass.php',
                'hostel_attendance'            => 'hostel_attendance.php',
                'hostel_fees'                  => 'hostel_fees.php',
                'hostel_accounts'              => 'hostel_accounts.php',
                'finance_students_dues'        => 'finance_students_dues.php',
                'finance_students_due_details' => 'finance_students_due_details.php',
                'finance_student_due_month_details' => 'finance_student_due_month_details.php',
                'finance_students_ledger'      => 'finance_students_ledger.php',
                'finance_report_students_waiver' => 'finance_report_students_waiver.php',
                'finance_accounts_ledger'      => 'finance_accounts_ledger.php',
                'finance_trial_balance'        => 'finance_trial_balance.php',
                'finance_cash_book'            => 'finance_cash_book.php',
                'finance_bank_book'            => 'finance_bank_book.php',
                'finance_balance_sheet'        => 'finance_balance_sheet.php',
                'finance_payable_receivable'   => 'finance_payable_receivable.php',
                'payroll_employee_payscale'   => 'payroll_employee_payscale.php',
                'payroll_salary_chart'        => 'payroll_salary_chart.php',
                'payroll_generate_salary_sheet' => 'payroll_generate_salary_sheet.php',
                'payroll_salary_payment'      => 'payroll_salary_payment.php',
                'payroll_salary_report'       => 'payroll_salary_report.php',
                'payroll_payslip_print'       => 'payroll_payslip_print.php',
                'employee_attendance_today'           => 'employee_attendance_today.php',
                'employee_attendance_manual'          => 'employee_attendance_manual.php',
                'employee_attendance_details'         => 'employee_attendance_details.php',
                'employee_attendance_daily_summary'   => 'employee_attendance_daily_summary.php',
                'employee_attendance_monthly_summary' => 'employee_attendance_monthly_summary.php',
                'users_list' => 'users_list.php',
                'user_permissions' => 'user_permissions.php',
                'sms_users_students' => 'sms_users_students.php',
                'sms_users_employees' => 'sms_users_employees.php',
                'login_logs' => 'login_logs.php',
                'security_active_sessions' => 'security_active_sessions.php',
                'security_settings' => 'security_settings.php',
                'security_activity_log' => 'security_activity_log.php',
                'database_reset' => 'database_reset.php',
                'homework' => 'homework.php',
                'lesson_plan' => 'lesson_plan.php',
                'live_class' => 'live_class.php',
                'live_class_host' => 'live_class_host.php',
                'live_class_settings' => 'live_class_settings.php',
                'recorded_class' => 'recorded_class.php',
                'live_class_youtube_connect' => 'live_class_youtube_connect.php',
            ];

            $target_file = $page_map[$page] ?? 'dashboard.php';
            $policy_blocked_page = ($page !== 'dashboard' && !sp_page_enabled($page));

            // User Permission চেক — Super Admin সবসময় পাস, আর যে user_type-এর জন্য
            // কোনো restriction সেট করা হয়নি সেও পাস (backward compatible)। শুধু
            // Super Admin যাকে specifically restrict করেছে, তাকেই অনুমতি ছাড়া পেজে
            // ঢুকতে না দেওয়া — URL সরাসরি টাইপ করলেও কাজ করবে, শুধু sidebar hide না।
            if ($policy_blocked_page) {
                http_response_code(403);
            } elseif ($page !== 'dashboard' && !perm_page_allowed($pdo, $page)) {
                $target_file = 'access_denied.php';
            }

            // Add/Edit/Delete লেভেল — পেজে ঢোকার অনুমতি থাকলেও কাজের (সেভ/এডিট/ডিলিট) অনুমতি না থাকলে ব্লক
            $perm_denied_kind = null;
            if (!$policy_blocked_page && $target_file !== 'access_denied.php' && $page !== 'dashboard') {
                $perm_kind_now = perm_classify_request();
                if ($perm_kind_now !== null && !perm_action_allowed($pdo, $page, $perm_kind_now)) {
                    $perm_denied_kind = $perm_kind_now;
                    $target_file = 'access_denied_action.php';
                }
            }

            // কোনো পেজ ফাইলে (যেমন পুরনো ডাটাবেসের স্কিমা-মিসম্যাচ) Exception/Fatal হলে আগে কনটেন্ট এরিয়া ফাঁকা সাদা
            // থাকত — এখন এরর মেসেজটা পেজেই দেখাবে, যাতে কারণ সাথে সাথে ধরা যায়
            if ($policy_blocked_page) {
                echo '<div class="card-custom"><div class="alert alert-warning mb-0">'
                    . '<i class="fa-solid fa-ban me-2"></i><b>Module Disabled for this School:</b> '
                    . 'এই মডিউলটি আপনার স্কুলের প্যাকেজে সক্রিয় নয়। চালু করতে চাইলে প্ল্যাটফর্ম সাপোর্টের সাথে যোগাযোগ করুন।'
                    . '</div></div>';
            } else {
                try {
                    include $target_file;
                } catch (Throwable $page_ex) {
                    error_log('[School ERP page error] ' . $page . ': ' . $page_ex->getMessage() . ' in ' . $page_ex->getFile() . ':' . $page_ex->getLine());
                    echo '<div class="alert alert-danger m-3"><b>পেজটি লোড করতে সমস্যা হয়েছে।</b>';
                    if (erp_env('APP_ENV', 'production') === 'local') {
                        echo '<br><code style="white-space:pre-wrap">' . htmlspecialchars($page_ex->getMessage()) . '</code><br>'
                            . '<small class="text-muted">' . htmlspecialchars(basename($page_ex->getFile()) . ':' . $page_ex->getLine()) . '</small>';
                    } else {
                        echo '<br><small class="text-muted">অনুগ্রহ করে পুনরায় চেষ্টা করুন অথবা Administrator-কে জানান।</small>';
                    }
                    echo '</div>';
                }
            }
            include __DIR__ . '/inc/perm_ui.php'; // Restrict ইউজারের sidebar/বোতাম পরিষ্কার
            ?>
        </div>
    </div>

    <!-- CHANGE PASSWORD MODAL -->
    <div class="modal fade" id="changePasswordModal" <?php if (erp_is_demo()) echo 'style="display:none!important"'; ?> tabindex="-1" aria-labelledby="changePasswordModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="modal-header bg-primary text-white">
                        <h5 class="modal-title fs-6" id="changePasswordModalLabel"><i class="fa-solid fa-key me-2"></i> Change Password</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size: 13px;">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size: 13px;">New Password</label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size: 13px;">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="change_password" <?php if (erp_is_demo()) echo 'disabled title="Disabled in public demo"'; ?> class="btn btn-success btn-sm">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- সব পিসিতে/ব্রাউজারে একই তারিখ ফরম্যাট (dd/mm/yyyy): <input type="date"> এর দেখানো ফরম্যাট
         ব্রাউজার/OS-এর ভাষা-সেটিং ঠিক করে (কারো পিসিতে mm/dd/yyyy, কারো dd-----yyyy) — সার্ভার/CSS থেকে
         বদলানো যায় না। তাই flatpickr দিয়ে সব date ফিল্ডে একই dd/mm/yyyy দেখানো হয়; সার্ভারে যায় আগের
         মতোই yyyy-mm-dd, তাই PHP কোডে কোনো পরিবর্তন লাগে না। বন্ধ করতে চাইলে ফিল্ডে data-native-date দিন। -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
    <script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
    <script>
    (function () {
        if (typeof flatpickr === 'undefined') { return; } // CDN না পেলে আগের নেটিভ date ফিল্ডই কাজ করবে
        var valueDesc = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');

        function enhance(el) {
            if (el._fp || el.hasAttribute('data-native-date')) { return; }
            if (el.hasAttribute('data-fp-format')) {
                el._fp = flatpickr(el, {
                    dateFormat: el.getAttribute('data-fp-format') || 'd M Y',
                    enableTime: el.getAttribute('data-fp-time') === '1',
                    time_24hr: false,
                    allowInput: true,
                    disableMobile: true,
                    clickOpens: !el.readOnly
                });
                return;
            }
            if (el.type !== 'date') { return; }
            var busy = false;
            var fp = flatpickr(el, {
                dateFormat: 'Y-m-d',          // সার্ভারে যা যায় (আগের মতোই)
                altInput: true,
                altFormat: 'd/m/Y',           // ইউজার যা দেখে
                altInputClass: el.className,  // Bootstrap form-control স্টাইল অক্ষুণ্ণ
                allowInput: true,
                disableMobile: true,          // মোবাইলেও একই ফরম্যাট
                minDate: el.getAttribute('min') || null,
                maxDate: el.getAttribute('max') || null,
                clickOpens: !el.readOnly,
                onReady: function (sel, str, inst) { if (inst.altInput) { inst.altInput.placeholder = 'dd/mm/yyyy'; } }
            });
            el._fp = fp;
            // JS দিয়ে el.value = '2026-01-05' সেট করলে দেখানো ফিল্ডও যেন আপডেট হয়
            try {
                Object.defineProperty(el, 'value', {
                    configurable: true,
                    get: function () { return valueDesc.get.call(el); },
                    set: function (v) {
                        valueDesc.set.call(el, v);
                        if (busy) { return; }
                        busy = true;
                        try { fp.setDate(v || null, false); } finally { busy = false; }
                    }
                });
            } catch (e) { /* পুরনো ব্রাউজারে বাদ */ }
        }

        function run(root) {
            (root.querySelectorAll ? root.querySelectorAll('input[type="date"], input[data-fp-format]') : []).forEach(enhance);
        }
        run(document);
        // পরে JS দিয়ে যোগ হওয়া (মোডাল/ডাইনামিক) date ফিল্ডও
        new MutationObserver(function (muts) {
            muts.forEach(function (m) {
                m.addedNodes.forEach(function (n) {
                    if (n.nodeType !== 1) { return; }
                    if (n.matches && n.matches('input[type="date"], input[data-fp-format]')) { enhance(n); } else { run(n); }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    })();
    </script>
    <script>
        (function () {
            var sidebar = document.getElementById('sidebar');
            var mainWrapper = document.getElementById('mainWrapper');
            var overlay = document.getElementById('sidebarOverlay');
            var toggleBtn = document.getElementById('toggleSidebar');
            var mobileBtn = document.getElementById('mobileSidebarToggle');
            function isMobile() { return window.innerWidth < 992; }
            function closeMobileDrawer() {
                if (sidebar) sidebar.classList.remove('mobile-open');
                if (overlay) overlay.classList.remove('active');
            }
            function handleSidebarToggle() {
                if (!sidebar) return;
                if (isMobile()) {
                    var open = !sidebar.classList.contains('mobile-open');
                    sidebar.classList.toggle('mobile-open', open);
                    if (overlay) overlay.classList.toggle('active', open);
                } else {
                    sidebar.classList.toggle('collapsed');
                    if (mainWrapper) mainWrapper.classList.toggle('expanded');
                }
            }
            if (toggleBtn) toggleBtn.addEventListener('click', handleSidebarToggle);
            if (mobileBtn) mobileBtn.addEventListener('click', handleSidebarToggle);
            if (overlay) overlay.addEventListener('click', closeMobileDrawer);
            window.addEventListener('resize', function () {
                if (!isMobile()) closeMobileDrawer();
            });
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.register('../sw.js').catch(function () {});
            }
        })();
    </script>
    <script>
        // Mouse Scroll করলে ফোকাসড <input type="number"> এর ভ্যালু যেন ভুলবশত বদলে না যায় —
        // scroll করার সাথে সাথে inputটা blur (ফোকাস সরিয়ে) দেওয়া হচ্ছে, তাতে পেজ স্বাভাবিকভাবে
        // স্ক্রল হবে কিন্তু নাম্বার বদলাবে না। পুরো অ্যাপের সব Number ফিল্ডের জন্য একবারেই কাজ করে,
        // প্রতিটা ইনপুটে আলাদাভাবে কিছু করার দরকার নেই।
        document.addEventListener('wheel', function (e) {
            var el = document.activeElement;
            if (el && el.tagName === 'INPUT' && el.type === 'number') {
                el.blur();
            }
        }, { passive: true });
    </script>
<script>
// যেকোনো পেজে ফিল্টার/সার্চ ফর্ম (GET) Submit করার পর অটো রিপোর্ট/রেজাল্ট কার্ডে স্ক্রল।
// ফর্মের ফিল্ড-নাম URL-এ থাকলে বোঝা যায় ফর্মটাই Submit হয়েছে; তখন ফর্মের কার্ডের ঠিক পরের কার্ডে নামবে।
window.addEventListener('load', function () {
    var params = new URLSearchParams(window.location.search);
    var curPage = params.get('page');
    var keys = [];
    params.forEach(function (v, k) { if (k !== 'page') keys.push(k); });
    if (!curPage || !keys.length) return;

    var body = document.querySelector('.content-body');
    if (!body) return;
    var cards = Array.prototype.slice.call(body.querySelectorAll('.card-custom'));
    var target = null;

    Array.prototype.slice.call(body.querySelectorAll('form')).some(function (form) {
        if ((form.getAttribute('method') || 'get').toLowerCase() !== 'get') return false;
        var pageInput = form.querySelector('input[name="page"]');
        if (!pageInput || pageInput.value !== curPage) return false;

        var names = Array.prototype.slice.call(form.elements).map(function (el) { return el.name; })
            .filter(function (n) { return n && n !== 'page'; });
        var submitted = names.some(function (n) { return keys.indexOf(n) !== -1; });
        if (!submitted) return false;

        var card = form.closest('.card-custom');
        if (!card) return false;
        var idx = cards.indexOf(card);
        var next = idx > -1 ? cards[idx + 1] : null;
        if (next && !card.contains(next)) { target = next; return true; }
        return false;
    });
    if (!target) return;

    var stickyEl = document.querySelector('.sticky-top-area');
    var offset = (stickyEl ? stickyEl.offsetHeight : 0) + 10;
    var top = target.getBoundingClientRect().top + window.pageYOffset - offset;
    if (top > 0) { window.scrollTo({ top: top, behavior: 'smooth' }); }
});
</script>
<?php
// সাইটজুড়ে Class সিলেক্ট করলে শুধু ওই Class-এর Shift ও Section দেখানো — config/class_scope_filter.php
if (isset($pdo)) { include __DIR__ . '/../config/class_scope_filter.php'; }
?>
<?php require_once __DIR__ . '/../config/searchable_select.php'; echo searchable_select_assets(); // বড় ড্রপডাউনে টাইপ করে সার্চ ?>
<?php require_once __DIR__ . '/../config/table_print.php'; echo tprint_assets($pdo, $page ?? 'dashboard', 'admin'); ?>
</body>
</html>