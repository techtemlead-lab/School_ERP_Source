<?php
// careers.php - পাবলিক নিয়োগ বিজ্ঞপ্তি
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => ''];

$careers = [];
try {
    if ($pdo->query("SHOW TABLES LIKE 'website_careers'")->fetch()) {
        $careers = $pdo->query("SELECT * FROM website_careers WHERE is_active = 1 ORDER BY id DESC")->fetchAll();
    }
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_careers_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'careers'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_careers_title'); ?></span></div>
            <h1><?php echo t('page_careers_title'); ?></h1>
            <p><?php echo t('page_careers_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <div class="pub-section-head"><h2><?php echo t('open_positions'); ?></h2></div>
        <?php if (!$careers): ?>
            <div class="pub-empty"><i class="fa-solid fa-briefcase fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i><?php echo t('no_careers_found'); ?></div>
        <?php else: ?>
            <div class="pub-grid-2">
                <?php foreach ($careers as $cr):
                    $applySafe = !empty($cr['apply_link']) ? erp_safe_url((string)$cr['apply_link'], true) : '';
                    $applyHref = $applySafe !== '' ? $applySafe : ('contact.php?subject=' . urlencode('Application: ' . $cr['position_title']));
                    $isExternal = $applySafe !== '' && preg_match('~^https?://~i', $applySafe);
                ?>
                <article class="pub-card pub-card-hover" style="display:flex;flex-direction:column;justify-content:space-between;">
                    <div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px;">
                            <?php if (!empty($cr['department'])): ?><span class="pub-pill"><?php echo htmlspecialchars($cr['department']); ?></span><?php endif; ?>
                            <?php if (!empty($cr['deadline_date'])): ?><span class="pub-pill" style="background:#fef3c7;color:#92400e;"><i class="fa-regular fa-clock"></i> <?php echo t('deadline_label'); ?> <?php echo htmlspecialchars($cr['deadline_date']); ?></span><?php endif; ?>
                        </div>
                        <h3 style="font-size:20px;font-weight:800;margin:0 0 10px;color:var(--pub-primary);"><?php echo htmlspecialchars($cr['position_title']); ?></h3>
                        <?php if (!empty($cr['description'])): ?>
                            <div style="font-size:14.5px;color:#475569;line-height:1.75;margin-bottom:16px;"><?php echo nl2br(htmlspecialchars($cr['description'])); ?></div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <a href="<?php echo htmlspecialchars($applyHref, ENT_QUOTES, 'UTF-8'); ?>" class="pub-btn" <?php echo $isExternal ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>><i class="fa-solid fa-paper-plane"></i> <?php echo t('apply_now'); ?></a>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
