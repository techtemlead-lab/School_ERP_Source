<?php
// messages.php - পাবলিক পেজ: সকল বাণী
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/home_messages.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$messages = hm_get_messages($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => ''];
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('all_messages'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
    <style>
        .ml-row { display: flex; gap: 22px; align-items: flex-start; }
        .ml-row img, .ml-empty-img { width: 120px; height: 140px; border-radius: 10px; object-fit: cover; border: 3px solid var(--pub-accent); flex-shrink: 0; }
        .ml-empty-img { background: #f1f5f9; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 34px; }
        @media (max-width: 600px) { .ml-row { flex-direction: column; align-items: center; text-align: center; } }
    </style>
</head>
<body>
    <?php $current_page = 'messages'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('all_messages'); ?></span></div>
            <h1><?php echo t('all_messages'); ?></h1>
            <p><?php echo t('page_about_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container" style="max-width:940px;">
        <?php if (!$messages): ?>
            <div class="pub-empty"><?php echo t('no_message_found'); ?></div>
        <?php else: ?>
            <div style="display:grid;gap:20px;">
                <?php foreach ($messages as $m): ?>
                    <article class="pub-card pub-card-hover ml-row">
                        <?php if (!empty($m['photo_path'])): ?>
                            <img src="<?php echo htmlspecialchars($m['photo_path']); ?>" alt="<?php echo htmlspecialchars($m['name']); ?>">
                        <?php else: ?>
                            <div class="ml-empty-img"><i class="fa-solid fa-user"></i></div>
                        <?php endif; ?>
                        <div>
                            <h2 style="font-size:19px;font-weight:800;color:var(--pub-primary);margin:0 0 4px;"><?php echo htmlspecialchars($m['name']); ?></h2>
                            <div style="font-size:13.5px;font-weight:700;color:var(--pub-accent-dark);margin-bottom:10px;"><?php echo htmlspecialchars($m['designation']); ?></div>
                            <p style="font-size:14.5px;line-height:1.8;color:#475569;margin:0 0 14px;"><?php echo nl2br(htmlspecialchars(hm_excerpt($m['message'], 420))); ?></p>
                            <a href="message_view.php?id=<?php echo (int)$m['id']; ?>" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('read_more'); ?></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
