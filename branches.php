<?php
// branches.php - পাবলিক পেজ: সকল শাখার ঠিকানা ও ম্যাপ
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/map_embed.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => ''];

$branches = [];
try {
    $branches = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_branches_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'branches'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_branches_title'); ?></span></div>
            <h1><?php echo t('page_branches_title'); ?></h1>
            <p><?php echo t('page_branches_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if (!$branches): ?>
            <div class="pub-card" style="max-width:720px;margin:0 auto;">
                <h2 style="font-size:20px;color:var(--pub-primary);margin:0 0 12px;"><?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></h2>
                <p style="font-size:15px;margin:0 0 8px;"><i class="fa-solid fa-location-dot" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($inst['address'] ?? t('default_address')); ?></p>
                <?php if (!empty($inst['phone_number'])): ?><p style="font-size:14.5px;margin:0 0 8px;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($inst['phone_number']); ?></p><?php endif; ?>
                <?php if (!empty($inst['email'])): ?><p style="font-size:14.5px;margin:0;"><i class="fa-solid fa-envelope" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($inst['email']); ?></p><?php endif; ?>
            </div>
        <?php else: ?>
            <div class="pub-grid-2">
                <?php foreach ($branches as $idx => $b):
                    $bMap = !empty($b['google_map']) ? map_embed_html($b['google_map'], $b['branch_name'] . ' Map') : '';
                ?>
                    <article class="pub-card pub-card-hover">
                        <span class="pub-pill" style="margin-bottom:10px;"><?php echo htmlspecialchars($b['short_name'] ?: ('Branch ' . ($idx + 1))); ?></span>
                        <h2 style="font-size:20px;font-weight:800;color:var(--pub-primary);margin:0 0 12px;"><?php echo htmlspecialchars($b['branch_name']); ?></h2>
                        <?php if (!empty($b['address'])): ?><p style="font-size:14.5px;color:#334155;margin:0 0 8px;"><i class="fa-solid fa-location-dot" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($b['address']); ?></p><?php endif; ?>
                        <?php if (!empty($b['phone'])): ?><p style="font-size:14px;color:var(--pub-muted);margin:0 0 6px;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($b['phone']); ?></p><?php endif; ?>
                        <?php if (!empty($b['email'])): ?><p style="font-size:14px;color:var(--pub-muted);margin:0 0 12px;"><i class="fa-solid fa-envelope" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo htmlspecialchars($b['email']); ?></p><?php endif; ?>
                        <?php if ($bMap !== ''): ?>
                            <div style="margin-top:12px;border-radius:10px;overflow:hidden;border:1px solid var(--pub-border);height:200px;">
                                <?php echo $bMap; ?>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
