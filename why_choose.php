<?php
// why_choose.php - পাবলিক পেজ: কেন আমাদের প্রতিষ্ঠান সেরা
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => '', 'why_choose_institute' => ''];

$why_items = [];
try {
    if ($pdo->query("SHOW TABLES LIKE 'website_why_choose'")->fetch()) {
        $why_items = $pdo->query("SELECT * FROM website_why_choose WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
    }
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('why_choose_us'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'why_choose'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <a href="about.php"><?php echo t('nav_about'); ?></a> <span>/</span> <span><?php echo t('why_choose_us'); ?></span></div>
            <h1><?php echo t('why_choose_us'); ?></h1>
            <p><?php echo t('page_about_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if (!empty($inst['why_choose_institute'])): ?>
            <div class="pub-card" style="margin-bottom:28px;font-size:15.5px;line-height:1.9;color:#334155;">
                <?php echo erp_sanitize_html((string)$inst['why_choose_institute']); ?>
            </div>
        <?php endif; ?>

        <?php if ($why_items): ?>
            <div class="pub-grid-2">
                <?php foreach ($why_items as $wi): ?>
                    <div class="pub-card pub-card-hover" style="display:flex;gap:16px;align-items:center;">
                        <?php if (!empty($wi['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($wi['image_path']); ?>" alt="<?php echo htmlspecialchars($wi['title']); ?>" style="width:92px;height:92px;border-radius:12px;object-fit:cover;flex-shrink:0;">
                        <?php endif; ?>
                        <div>
                            <h3 style="font-size:17px;font-weight:700;color:var(--pub-primary);margin:0 0 6px;"><?php echo htmlspecialchars($wi['title']); ?></h3>
                            <?php if (!empty($wi['description'])): ?><p style="font-size:14px;color:var(--pub-muted);margin:0;"><?php echo htmlspecialchars($wi['description']); ?></p><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php elseif (empty($inst['why_choose_institute'])): ?>
            <div class="pub-empty"><?php echo t('why_choose_intro'); ?></div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
