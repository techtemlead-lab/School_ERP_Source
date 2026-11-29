<?php
// message_view.php - পাবলিক পেজ: একটি বাণীর পূর্ণ বিবরণ
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/home_messages.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$msg = hm_get_message($pdo, (int)($_GET['id'] ?? 0));
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => ''];
if (!$msg) { http_response_code(404); }
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $msg ? htmlspecialchars($msg['name']) . ' - ' : ''; ?><?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
    <style>
        .mv-head { display: flex; gap: 22px; align-items: center; margin-bottom: 22px; padding-bottom: 20px; border-bottom: 1px solid var(--pub-border); }
        .mv-head img, .mv-photo-empty { width: 120px; height: 140px; object-fit: cover; border-radius: 10px; border: 3px solid var(--pub-accent); flex-shrink: 0; }
        .mv-photo-empty { background: #f1f5f9; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 34px; }
        @media (max-width: 600px) { .mv-head { flex-direction: column; text-align: center; } }
    </style>
</head>
<body>
    <?php $current_page = 'messages'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <a href="messages.php"><?php echo t('all_messages'); ?></a> <span>/</span> <span><?php echo $msg ? htmlspecialchars($msg['designation']) : t('message_page_label'); ?></span></div>
            <h1><?php echo $msg ? htmlspecialchars($msg['designation']) : t('message_page_label'); ?></h1>
            <p><?php echo $msg ? htmlspecialchars($msg['name']) : ''; ?></p>
        </div>
    </section>

    <main class="pub-container" style="max-width:860px;">
        <?php if (!$msg): ?>
            <div class="pub-empty"><?php echo t('message_not_found'); ?></div>
        <?php else: ?>
            <article class="pub-card">
                <div class="mv-head">
                    <?php if (!empty($msg['photo_path'])): ?>
                        <img src="<?php echo htmlspecialchars($msg['photo_path']); ?>" alt="<?php echo htmlspecialchars($msg['name']); ?>">
                    <?php else: ?>
                        <div class="mv-photo-empty"><i class="fa-solid fa-user"></i></div>
                    <?php endif; ?>
                    <div>
                        <h2 style="font-size:22px;font-weight:800;color:var(--pub-primary);margin:0 0 4px;"><?php echo htmlspecialchars($msg['name']); ?></h2>
                        <div style="font-size:14px;font-weight:700;color:var(--pub-accent-dark);"><?php echo htmlspecialchars($msg['designation']); ?></div>
                    </div>
                </div>
                <div style="font-size:15.5px;line-height:1.95;color:#334155;">
                    <?php echo nl2br(htmlspecialchars($msg['message'])); ?>
                </div>
            </article>
        <?php endif; ?>
        <div style="margin-top:20px;">
            <a href="messages.php" class="pub-btn pub-btn-outline">&larr; <?php echo t('back_to_all_messages'); ?></a>
        </div>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
