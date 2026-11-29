<?php
// about.php - পাবলিক পেজ: আমাদের সম্পর্কে (প্রতিষ্ঠানের পূর্ণ পরিচিতি ও সুবিধাসমূহ)
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_facilities.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => '', 'short_description' => ''];

$about_contents = [];
try {
    if ($pdo->query("SHOW TABLES LIKE 'website_contents'")->fetch()) {
        $about_contents = $pdo->query("SELECT * FROM website_contents WHERE is_active = 1 AND menu_id = 0 ORDER BY sort_order ASC, id ASC")->fetchAll();
    }
} catch (PDOException $e) {}

$facilities = wf_get_active($pdo);
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('nav_about'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'about'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('nav_about'); ?></span></div>
            <h1><?php echo t('about_heading'); ?></h1>
            <p><?php echo t('page_about_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <div class="pub-card" style="margin-bottom:32px;">
            <div style="font-size:15.5px;line-height:1.95;color:#334155;">
                <?php if (!empty($inst['short_description'])): ?>
                    <p style="margin:0 0 14px;"><?php echo nl2br(htmlspecialchars($inst['short_description'])); ?></p>
                <?php elseif (!$about_contents): ?>
                    <p style="margin:0;color:var(--pub-muted);"><?php echo t('about_default_text'); ?></p>
                <?php endif; ?>
                <?php foreach ($about_contents as $ac): ?>
                    <div style="margin-top:20px;padding-top:18px;border-top:1px solid var(--pub-border);">
                        <h3 style="font-size:19px;font-weight:700;color:var(--pub-primary);margin:0 0 8px;"><?php echo htmlspecialchars($ac['title']); ?></h3>
                        <div><?php echo nl2br(htmlspecialchars($ac['content'])); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:24px;padding-top:18px;border-top:1px solid var(--pub-border);">
                <a href="why_choose.php" class="pub-btn"><?php echo t('why_choose_us'); ?></a>
                <a href="messages.php" class="pub-btn pub-btn-outline"><?php echo t('nav_messages'); ?></a>
                <a href="branches.php" class="pub-btn pub-btn-outline"><?php echo t('nav_branches'); ?></a>
            </div>
        </div>

        <?php if ($facilities): ?>
        <div class="pub-section-head"><h2><?php echo t('nav_facilities'); ?></h2></div>
        <div class="pub-grid-3">
            <?php foreach ($facilities as $fac): ?>
                <div class="pub-card pub-card-hover">
                    <div style="width:44px;height:44px;border-radius:10px;background:rgba(16,185,129,0.12);color:var(--pub-accent-dark);display:flex;align-items:center;justify-content:center;font-size:18px;margin-bottom:10px;">
                        <i class="fa-solid <?php echo htmlspecialchars($fac['icon'] ?: 'fa-star', ENT_QUOTES, 'UTF-8'); ?>"></i>
                    </div>
                    <h3 style="font-size:16px;font-weight:700;color:var(--pub-primary);margin:0 0 6px;"><?php echo htmlspecialchars($fac['title']); ?></h3>
                    <p style="font-size:13.5px;color:var(--pub-muted);line-height:1.65;margin:0;"><?php echo htmlspecialchars($fac['description'] ?? ''); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
