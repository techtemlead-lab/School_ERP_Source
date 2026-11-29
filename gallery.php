<?php
// gallery.php - পাবলিক পেজ: অ্যালবাম ফিল্টার ও লাইটবক্সসহ ফটো গ্যালারি
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_downloads.php';

ws_ensure_schema($pdo);
wd_ensure_schema($pdo);

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => '', 'logo_path' => ''];

$f_album = (int)($_GET['album'] ?? 0);
$albums = [];
try {
    if ($pdo->query("SHOW TABLES LIKE 'website_albums'")->fetch()) {
        $albums = $pdo->query("SELECT * FROM website_albums WHERE is_active = 1 ORDER BY sort_order ASC, id DESC")->fetchAll();
    }
} catch (PDOException $e) {}

$album_map = [];
foreach ($albums as $al) {
    $album_map[(int)$al['id']] = $al['title'];
}

$gallery = [];
try {
    if ($f_album > 0) {
        $st = $pdo->prepare("SELECT * FROM gallery_items WHERE is_active = 1 AND album_id = ? ORDER BY sort_order ASC, id ASC");
        $st->execute([$f_album]);
        $gallery = $st->fetchAll();
    } else {
        $gallery = $pdo->query("SELECT * FROM gallery_items WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
    }
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_gallery_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
    <style>
        .gal-tabs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 24px; }
        .gal-tab { padding: 8px 16px; border-radius: 999px; border: 1.5px solid #cbd5e1; background: #fff; color: var(--pub-primary); font-weight: 700; font-size: 13.5px; text-decoration: none; transition: all 0.2s; }
        .gal-tab.active, .gal-tab:hover { background: var(--pub-accent); color: #fff; border-color: var(--pub-accent); }
        .gal-card { background: #fff; border: 1px solid var(--pub-border); border-radius: 12px; overflow: hidden; cursor: pointer; box-shadow: var(--pub-shadow); transition: transform 0.2s; }
        .gal-card:hover { transform: translateY(-4px); }
        .gal-card img { width: 100%; height: 210px; object-fit: cover; display: block; }
        .gal-lb { position: fixed; inset: 0; background: rgba(15,23,42,0.88); z-index: 9999; display: none; align-items: center; justify-content: center; padding: 20px; }
        .gal-lb.open { display: flex; }
        .gal-lb-box { max-width: 900px; width: 100%; text-align: center; position: relative; }
        .gal-lb-box img { max-width: 100%; max-height: 78vh; border-radius: 10px; margin: 0 auto; }
        .gal-lb-cap { color: #f8fafc; font-size: 15px; font-weight: 600; margin-top: 12px; }
        .gal-lb-close { position: absolute; top: -14px; right: -6px; width: 38px; height: 38px; border-radius: 50%; border: none; background: #fff; color: #0f172a; font-size: 20px; font-weight: 700; cursor: pointer; }
    </style>
</head>
<body>
    <?php $current_page = 'gallery'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_gallery_title'); ?></span></div>
            <h1><?php echo t('page_gallery_title'); ?></h1>
            <p><?php echo t('page_gallery_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if ($albums): ?>
        <div class="gal-tabs">
            <a href="gallery.php" class="gal-tab <?php echo $f_album === 0 ? 'active' : ''; ?>"><?php echo t('all_albums_opt'); ?></a>
            <?php foreach ($albums as $al): ?>
                <a href="gallery.php?album=<?php echo (int)$al['id']; ?>" class="gal-tab <?php echo $f_album === (int)$al['id'] ? 'active' : ''; ?>"><?php echo htmlspecialchars($al['title']); ?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!$gallery): ?>
            <div class="pub-empty"><i class="fa-solid fa-images fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i><?php echo t('page_gallery_sub'); ?></div>
        <?php else: ?>
            <div class="pub-grid-4">
                <?php foreach ($gallery as $g):
                    $aid = (int)($g['album_id'] ?? 0);
                    $src = htmlspecialchars($g['image_path'], ENT_QUOTES, 'UTF-8');
                    $cap = htmlspecialchars($g['caption'] ?? '', ENT_QUOTES, 'UTF-8');
                ?>
                    <div class="gal-card" onclick="openGalLb('<?php echo $src; ?>', '<?php echo $cap; ?>')">
                        <img src="<?php echo $src; ?>" alt="<?php echo $cap; ?>" loading="lazy">
                        <div style="padding:12px 14px;">
                            <div style="font-size:14px;font-weight:700;color:var(--pub-primary);"><?php echo $cap; ?></div>
                            <?php if ($aid > 0 && isset($album_map[$aid])): ?>
                                <div style="margin-top:6px;"><span class="pub-pill"><?php echo htmlspecialchars($album_map[$aid]); ?></span></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <div class="gal-lb" id="galLb" onclick="if(event.target===this)closeGalLb()">
        <div class="gal-lb-box">
            <button type="button" class="gal-lb-close" onclick="closeGalLb()" aria-label="Close">&times;</button>
            <img id="galLbImg" src="" alt="">
            <div id="galLbCap" class="gal-lb-cap"></div>
        </div>
    </div>

    <script>
        function openGalLb(src, cap) {
            document.getElementById('galLbImg').src = src;
            document.getElementById('galLbCap').textContent = cap || '';
            document.getElementById('galLb').classList.add('open');
        }
        function closeGalLb() {
            document.getElementById('galLb').classList.remove('open');
        }
        document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeGalLb(); });
    </script>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
