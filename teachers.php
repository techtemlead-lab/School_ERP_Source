<?php
// teachers.php - পাবলিক পেজ: সকল শিক্ষক, স্টাফ, পরিচালনা পর্ষদ ও একাডেমিক কমিটি
// Website Module > Website Settings থেকে show_teachers_page, ক্যাটাগরি এবং প্রতি ফিল্ডের প্রাইভেসি নিয়ন্ত্রিত।
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/teacher_display.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/lang.php';

ws_ensure_schema($pdo);
$ws = ws_get($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => ''];

$show_page = !empty($ws['show_teachers_page']);
$teachers = $show_page ? ws_query_public_employees($pdo, $ws) : [];
$branches = [];
try {
    $branches = $pdo->query("SELECT id, branch_name, short_name FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {}

$sec_req = $_GET['section'] ?? 'all';
$init_sec = in_array($sec_req, ['all', 'school', 'college'], true) ? $sec_req : 'all';
$td_opts = td_options_from_ws($ws, $teachers, ['init_section' => $init_sec]);
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_teachers_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'teachers'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_teachers_title'); ?></span></div>
            <h1><?php echo t('page_teachers_title'); ?></h1>
            <p><?php echo t('page_teachers_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if (!$show_page): ?>
            <div class="pub-empty">
                <i class="fa-solid fa-user-lock fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i>
                <?php echo t('no_teacher_staff'); ?>
            </div>
        <?php else: ?>
            <div class="pub-filter-bar">
                <input type="search" id="tdSearchInput" class="pub-input" style="flex:1;min-width:210px;" placeholder="<?php echo htmlspecialchars(t('search_btn')); ?>..." oninput="window.__tdApplyFilters && window.__tdApplyFilters()">
                <?php if (count($branches) > 1): ?>
                    <select id="tdBranchSelect" class="pub-select" onchange="window.__tdApplyFilters && window.__tdApplyFilters()">
                        <option value=""><?php echo t('all_branch'); ?></option>
                        <?php foreach ($branches as $br): ?>
                            <option value="<?php echo (int)$br['id']; ?>"><?php echo htmlspecialchars($br['branch_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <?php
            echo td_filters($td_opts);
            echo td_grids($teachers, $td_opts);
            ?>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
