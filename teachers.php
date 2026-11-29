<?php
// teachers.php - পাবলিক পেজ: শিক্ষক (Split মোডে আলাদা Teachers ও staffs.php আলাদা, আর Unified মোডে সব একসাথে)
// Website Module > Website Settings থেকে show_teachers_page, ক্যাটাগরি, অ্যাভাটার এবং প্রতিটি ফিল্ডের প্রাইভেসি নিয়ন্ত্রিত।
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/teacher_display.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_templates.php';
require_once __DIR__ . '/config/lang.php';

ws_ensure_schema($pdo);
$ws = ws_get($pdo);
$wtState = wt_resolve_state($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => ''];

$split_mode = wt_directory_is_split($wtState['active_theme'], $ws) && (($_GET['view'] ?? '') !== 'all');
$show_page = !empty($ws['show_teachers_page']);
$only_types = $split_mode ? ['Teachers'] : null;
$teachers = $show_page ? ws_query_public_employees($pdo, $ws, null, $only_types) : [];
$branches = [];
try {
    $branches = $pdo->query("SELECT id, branch_name, short_name FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {}

$sec_req = $_GET['section'] ?? 'all';
$init_sec = in_array($sec_req, ['all', 'school', 'college'], true) ? $sec_req : 'all';
$extra_opts = ['init_section' => $init_sec];
if ($split_mode) {
    $extra_opts['show_staffs'] = false;
    $extra_opts['has_directors'] = false;
    $extra_opts['has_committee'] = false;
}
$td_opts = td_options_from_ws($ws, $teachers, $extra_opts);
$page_title = $split_mode ? t('page_teachers_only_title') : t('page_teachers_title');
$page_sub   = $split_mode ? t('page_teachers_only_sub') : t('page_teachers_sub');
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'teachers'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo $page_title; ?></span></div>
            <h1><?php echo $page_title; ?></h1>
            <p><?php echo $page_sub; ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if ($split_mode || !empty($ws['show_type_staffs']) || !empty($ws['show_type_directors']) || !empty($ws['show_type_committee'])): ?>
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:20px;">
                <a href="teachers.php" class="pub-btn" style="padding:8px 16px;font-size:13.5px;"><i class="fa-solid fa-chalkboard-user"></i> <?php echo t('nav_only_teachers'); ?></a>
                <?php if (!empty($ws['show_type_staffs'])): ?>
                    <a href="staffs.php" class="pub-btn pub-btn-outline" style="padding:8px 16px;font-size:13.5px;"><i class="fa-solid fa-user-tie"></i> <?php echo t('nav_only_staffs'); ?></a>
                <?php endif; ?>
                <?php if (!empty($ws['show_type_directors']) || !empty($ws['show_type_committee'])): ?>
                    <a href="committee.php" class="pub-btn pub-btn-outline" style="padding:8px 16px;font-size:13.5px;"><i class="fa-solid fa-users-gear"></i> <?php echo t('nav_committee'); ?></a>
                <?php endif; ?>
                <?php if ($split_mode): ?>
                    <a href="teachers.php?view=all" class="pub-btn pub-btn-outline" style="padding:8px 16px;font-size:13.5px;"><i class="fa-solid fa-layer-group"></i> <?php echo t('all_directory_pill'); ?></a>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <?php if (!$show_page): ?>
            <div class="pub-empty">
                <i class="fa-solid fa-user-lock fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i>
                <?php echo t('no_teacher_staff'); ?>
            </div>
        <?php else: ?>
            <?php
            echo td_polytechnic_filter_bar($teachers, $branches, ['show_dept' => !empty($ws['show_emp_department'])]);
            if (!$split_mode || !empty($td_opts['section_mode'])) {
                echo td_filters($td_opts);
            }
            echo td_grids($teachers, $td_opts);
            ?>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
