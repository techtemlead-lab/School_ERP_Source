<?php
// student/index.php - School ERP Student/Guardian Portal (Dashboard শেল + রাউটার)
require_once __DIR__ . '/_bootstrap.php';
require_once __DIR__ . '/../config/school_policy.php';
if (!function_exists('sp_student_portal_page_enabled')) {
    function sp_student_portal_page_enabled(string $page): bool
    {
        static $mod_map = [
            'academic_calendar' => 'academic',
            'my_syllabus'       => 'academic',
            'live_class'        => 'elearning',
            'recorded_class'    => 'elearning',
            'home_work'         => 'elearning',
            'assignment'        => 'elearning',
            'lesson_plan'       => 'elearning',
            'my_attendance'     => 'attendance',
            'class_routine'     => 'routine',
            'exam_routine'      => 'result',
            'seat_plan'         => 'result',
            'admit_card'        => 'result',
            'report_card'       => 'result',
            'my_dues'           => 'finance',
            'scholarship_apply' => 'scholarship',
        ];
        if (isset($mod_map[$page])) {
            return sp_module_enabled($mod_map[$page]);
        }
        return sp_page_enabled($page);
    }
}
ob_start(); // admin/index.php এর মতোই — include হওয়া পেজ থেকে header('Location: ...') redirect
            // করলে যাতে "headers already sent" warning না আসে
sp_require_login();

// Logout (শুধু Student পোর্টাল লগআউট — অন্য পোর্টাল লগইন থাকলে সেগুলো সচল থাকবে)
function sp_clear_portal_session(): void
{
    foreach (['student_logged', 'student_pk', 'student_code', 'student_name', 's_login_attempts', 's_login_locked_until'] as $sk) {
        unset($_SESSION[$sk]);
    }
    if (!empty($_SESSION['admin_logged']) || !empty($_SESSION['teacher_logged'])) {
        session_regenerate_id(true);
    } else {
        $_SESSION = [];
        session_destroy();
    }
}
if (isset($_GET['logout'])) {
    sp_clear_portal_session();
    header('Location: login.php');
    exit();
}

// প্রতিটা রিকোয়েস্টে নিজের সবশেষ তথ্য DB থেকে রিফ্রেশ
$stmt = $pdo->prepare('SELECT * FROM students WHERE id = ? LIMIT 1');
$stmt->execute([$_SESSION['student_pk']]);
$student = $stmt->fetch();
if (!$student || $student['status'] !== 'Active') {
    sp_clear_portal_session();
    header('Location: login.php');
    exit();
}

// Change Password Handler
$pass_msg = '';
$pass_err = '';
if (!erp_is_demo() && isset($_POST['change_password'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $pass_err = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $current_pass = $_POST['current_password'] ?? '';
        $new_pass     = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';

        if (strlen($new_pass) < 12) {
            $pass_err = 'নতুন পাসওয়ার্ড কমপক্ষে ১২ ক্যারেক্টার হতে হবে!';
        } elseif ($new_pass !== $confirm_pass) {
            $pass_err = 'New password and confirm password do not match!';
        } elseif (!password_verify($current_pass, $student['password'] ?? '')) {
            $pass_err = 'Current password is incorrect!';
        } else {
            $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
            $pdo->prepare('UPDATE students SET password = ?, must_change_password = 0 WHERE id = ?')
                ->execute([$hashed, $student['id']]);
            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $student['must_change_password'] = 0;
            $pass_msg = 'Password changed successfully!';
        }
    }
}

$page = $_GET['page'] ?? 'dashboard';
if(!erp_is_demo() && !empty($student['must_change_password']) && ($page!=='dashboard' || (($_SERVER['REQUEST_METHOD']??'GET')==='POST' && !isset($_POST['change_password']))))erp_stop(403,'Change your initial password from the portal dashboard before using other features.');

$page_map = [
    'dashboard'       => __DIR__ . '/dashboard.php',
    'academic_calendar' => __DIR__ . '/academic_calendar.php',
    'my_profile'      => __DIR__ . '/my_profile.php',
    'update_profile'  => __DIR__ . '/update_profile.php',
    'live_class'      => __DIR__ . '/live_class.php',
    'recorded_class'  => __DIR__ . '/recorded_class.php',
    'home_work'       => __DIR__ . '/home_work.php',
    'assignment'      => __DIR__ . '/assignment.php',
    'lesson_plan'     => __DIR__ . '/lesson_plan.php',
    'scholarship_apply' => __DIR__ . '/scholarship_apply.php',
    'my_teacher'      => __DIR__ . '/my_teacher.php',
    'my_syllabus'     => __DIR__ . '/my_syllabus.php',
    'my_attendance'   => __DIR__ . '/my_attendance.php',
    'class_routine'   => __DIR__ . '/class_routine.php',
    'exam_routine'    => __DIR__ . '/exam_routine.php',
    'seat_plan'       => __DIR__ . '/seat_plan.php',
    'admit_card'      => __DIR__ . '/admit_card.php',
    'report_card'     => __DIR__ . '/report_card.php',
    'my_dues'         => __DIR__ . '/my_dues.php',
];

$breadcrumb_labels = [
    'dashboard'       => 'Dashboard',
    'academic_calendar' => 'Academic Calendar',
    'my_profile'      => 'My Profile',
    'update_profile'  => 'Update Profile',
    'live_class'      => 'My Live Class',
    'recorded_class'  => 'My Recorded Class',
    'home_work'       => 'My Home Work',
    'assignment'      => 'My Assignment',
    'lesson_plan'     => 'My Lesson Plan',
    'scholarship_apply' => 'Scholarship Apply (শিক্ষাবৃত্তি আবেদন)',
    'my_teacher'      => 'My Teacher',
    'my_syllabus'     => 'My Syllabus',
    'my_attendance'   => 'My Attendance',
    'class_routine'   => 'My Class Routine',
    'exam_routine'    => 'My Exam Routine',
    'seat_plan'       => 'My Seat Plan',
    'admit_card'      => 'My Admit Card',
    'report_card'     => 'My Report Card',
    'my_dues'         => 'My Dues (Monthly)',
];

$target_file = $page_map[$page] ?? __DIR__ . '/dashboard.php';
if (!isset($page_map[$page])) { $page = 'dashboard'; }
$sp_policy_blocked = ($page !== 'dashboard' && !sp_student_portal_page_enabled($page));
if ($sp_policy_blocked) {
    http_response_code(403);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Portal - <?php echo sp_e($GLOBALS['tenant']['school_name'] ?? 'School ERP'); ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <style>
        :root {
            --primary: #0f172a;
            --accent: #14b8a6;
            --sidebar-width: 260px;
            --sidebar-collapsed-width: 80px;
        }
        body { background-color: #f1f5f9; font-family: 'Segoe UI', Tahoma, sans-serif; overflow-x: hidden; }

        .sidebar {
            position: fixed; top: 0; left: 0;
            width: var(--sidebar-width); height: 100vh;
            background: #0f172a; border-right: 1px solid #1e293b;
            z-index: 1000; display: flex; flex-direction: column;
            overflow-y: auto; overflow-x: hidden; transition: all 0.3s ease-in-out;
        }
        .sidebar.collapsed { width: var(--sidebar-collapsed-width); }
        .sidebar.collapsed .brand-text,
        .sidebar.collapsed .menu-text { display: none !important; }
        .sidebar.collapsed .sidebar-menu li a { justify-content: center; padding: 12px 0; }
        .sidebar.collapsed .sidebar-menu li a i.menu-icon {
            font-size: 18px; width: 40px; height: 40px; background: #1e293b;
            color: #94a3b8; border-radius: 50%; display: flex; align-items: center;
            justify-content: center; border: 1px solid #334155; transition: all 0.2s;
        }

        .sidebar-brand {
            background: #090d16; color: white; padding: 15px 20px;
            font-size: 17px; font-weight: 800; white-space: nowrap; height: 60px; border-bottom: 1px solid #1e293b;
            display: flex; align-items: center; justify-content: space-between;
        }

        .sidebar-menu { list-style: none; padding: 10px 0; margin: 0; white-space: nowrap; }
        .sidebar-menu li a {
            color: #cbd5e1; text-decoration: none; display: flex;
            align-items: center; gap: 10px; padding: 10px 20px;
            font-size: 13.5px; font-weight: 600; transition: all 0.2s; border-left: 4px solid transparent;
        }
        .sidebar-menu li a:hover, .sidebar-menu li a.active {
            background: #1e293b; color: #2dd4bf; border-left-color: #2dd4bf;
        }
        .sidebar-menu li a i.menu-icon { width: 22px; text-align: center; color: #94a3b8; }
        .sidebar-menu li a.active i.menu-icon, .sidebar-menu li a:hover i.menu-icon { color: #2dd4bf; }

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
            background: var(--primary); color: white; padding: 0px 20px; height: 60px;
            display: flex; justify-content: space-between; align-items: center;
        }
        .breadcrumb-bar {
            background: #ffffff; padding: 10px 30px; font-size: 13px; color: #64748b;
            border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center;
        }
        .breadcrumb-bar b { color: var(--primary); }

        .content-body { padding: 25px 30px; flex: 1; }
        .card-custom {
            background: white; border-radius: 10px; border: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02); padding: 22px; margin-bottom: 22px;
        }
    </style>
</head>
<body>
<?php if (erp_is_demo()) require __DIR__ . '/../demo/banner.php'; ?>

    <!-- SIDEBAR -->
    <?php include 'sidebar.php'; ?>

    <!-- MAIN WRAPPER -->
    <div class="main-wrapper" id="mainWrapper">

        <div class="sticky-top-area">
            <div class="top-navbar">
                <div class="d-flex align-items-center gap-2">
                    <i class="fa-solid fa-bars fs-5 text-white" id="toggleSidebar" style="cursor:pointer;"></i>
                    <span class="badge" style="background:#14b8a6;color:#0f172a;font-weight:700;">Student Portal</span>
                </div>
                <div class="nav-icons">
                    <div class="dropdown">
                        <a href="#" class="d-flex align-items-center gap-1 text-decoration-none dropdown-toggle text-white" data-bs-toggle="dropdown" aria-expanded="false">
                            <?php if (!empty($student['photo_path'])): ?>
                                <img src="../<?php echo sp_e($student['photo_path']); ?>" style="width:26px;height:26px;border-radius:50%;object-fit:cover;">
                            <?php else: ?>
                                <i class="fa-solid fa-circle-user fs-5"></i>
                            <?php endif; ?>
                            <span class="fs-6"><?php echo sp_e($student['name_en']); ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 mt-2" style="font-size:13.5px;">
                            <li><a class="dropdown-item py-2" href="index.php?page=my_profile"><i class="fa-solid fa-id-card text-primary me-2"></i> My Profile</a></li>
                            <?php if (!erp_is_demo()): ?><li><a class="dropdown-item py-2" href="#" data-bs-toggle="modal" data-bs-target="#changePasswordModal"><i class="fa-solid fa-key text-primary me-2"></i> Change Password</a></li><?php endif; ?>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li><a class="dropdown-item text-danger fw-bold py-2" href="index.php?logout=true"><i class="fa-solid fa-power-off me-2"></i> Logout</a></li>
                        </ul>
                    </div>
                </div>
            </div>

            <div class="breadcrumb-bar">
                <span>Home &gt; Student Portal &gt; <b><?php echo sp_e($breadcrumb_labels[$page] ?? 'Dashboard'); ?></b></span>
                <span class="text-muted">ID: <?php echo sp_e($student['student_id']); ?></span>
            </div>
        </div>

        <div class="content-body">
            <?php if (!erp_is_demo() && !empty($student['must_change_password'])): ?>
                <div class="alert alert-warning d-flex justify-content-between align-items-center py-2">
                    <span><i class="fa-solid fa-triangle-exclamation me-1"></i> আপনি এখনো ডিফল্ট পাসওয়ার্ড ব্যবহার করছেন। নিরাপত্তার জন্য পাসওয়ার্ড পরিবর্তন করে নিন।</span>
                    <a href="#" class="btn btn-sm btn-warning fw-bold" data-bs-toggle="modal" data-bs-target="#changePasswordModal">Change Now</a>
                </div>
            <?php endif; ?>
            <?php if ($pass_msg): ?><div class="alert alert-success py-2"><?php echo sp_e($pass_msg); ?></div><?php endif; ?>
            <?php if ($pass_err): ?><div class="alert alert-danger py-2"><?php echo sp_e($pass_err); ?></div><?php endif; ?>

            <?php
            if (!empty($sp_policy_blocked)) {
                echo '<div class="card-custom"><div class="alert alert-warning mb-0">'
                    . '<i class="fa-solid fa-ban me-2"></i><b>Module Disabled:</b> এই মডিউলটি আপনার স্কুলের জন্য সক্রিয় নেই।'
                    . '</div></div>';
            } else {
                try {
                    include $target_file;
                } catch (\Throwable $e_page) {
                    error_log('[student-portal] ' . $page . ': ' . $e_page->getMessage());
                    echo '<div class="alert alert-warning m-3"><b>এই পেজটি লোড করতে সমস্যা হয়েছে।</b>';
                    if (erp_env('APP_ENV', 'production') === 'local') {
                        echo '<br><code style="white-space:pre-wrap">' . htmlspecialchars($e_page->getMessage()) . '</code><br>'
                            . '<small class="text-muted">' . htmlspecialchars(basename($e_page->getFile()) . ':' . $e_page->getLine()) . '</small>';
                    } else {
                        echo '<br><small class="text-muted">অনুগ্রহ করে পুনরায় চেষ্টা করুন অথবা Administrator-কে জানান।</small>';
                    }
                    echo '</div>';
                }
            }
            ?>
        </div>
    </div>

    <!-- CHANGE PASSWORD MODAL -->
    <div class="modal fade" id="changePasswordModal" <?php if (erp_is_demo()) echo 'style="display:none!important"'; ?> tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <?php echo csrf_field(); ?>
                    <div class="modal-header" style="background:#0f172a;color:#fff;">
                        <h5 class="modal-title fs-6"><i class="fa-solid fa-key me-2"></i> Change Password</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:13px;">Current Password</label>
                            <input type="password" name="current_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:13px;">New Password</label>
                            <input type="password" name="new_password" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-bold" style="font-size:13px;">Confirm New Password</label>
                            <input type="password" name="confirm_password" class="form-control" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" name="change_password" <?php if (erp_is_demo()) echo 'disabled title="Disabled in public demo"'; ?> class="btn btn-sm text-white" style="background:#0f766e;">Update Password</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('toggleSidebar').addEventListener('click', function () {
            document.getElementById('sidebar').classList.toggle('collapsed');
            document.getElementById('mainWrapper').classList.toggle('expanded');
        });
    </script>
    <script>
        // Mouse Scroll করলে ফোকাসড <input type="number"> এর ভ্যালু যেন ভুলবশত বদলে না যায় —
        // scroll করার সাথে সাথে inputটা blur করে দেওয়া হচ্ছে, তাতে পেজ স্বাভাবিকভাবে স্ক্রল হবে
        // কিন্তু নাম্বার বদলাবে না।
        document.addEventListener('wheel', function (e) {
            var el = document.activeElement;
            if (el && el.tagName === 'INPUT' && el.type === 'number') {
                el.blur();
            }
        }, { passive: true });
    </script>
<?php require_once __DIR__ . '/../config/searchable_select.php'; echo searchable_select_assets(); // বড় ড্রপডাউনে টাইপ করে সার্চ ?>
<?php require_once __DIR__ . '/../config/table_print.php'; echo tprint_assets($pdo, $page ?? 'dashboard', 'student'); ?>
</body>
</html>
