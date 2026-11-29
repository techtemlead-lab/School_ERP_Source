<?php
// videos.php - পাবলিক ভিডিও ক্লাস লাইব্রেরি
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => ''];

function vid_embed_url(string $url, string $type): string
{
    $url = trim($url);
    if ($type === 'youtube') {
        if (preg_match('~youtu\.be/([A-Za-z0-9_-]+)~', $url, $m)
            || preg_match('~[?&]v=([A-Za-z0-9_-]+)~', $url, $m)
            || preg_match('~youtube\.com/embed/([A-Za-z0-9_-]+)~', $url, $m)) {
            return 'https://www.youtube.com/embed/' . $m[1];
        }
    } elseif ($type === 'vimeo') {
        if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
            return 'https://player.vimeo.com/video/' . $m[1];
        }
    }
    return '';
}

$f_class = (int) ($_GET['class_id'] ?? 0);
$f_q     = trim($_GET['q'] ?? '');

$classes = [];
try {
    $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
} catch (PDOException $e) {}

$videos = [];
try {
    $hasRc = (bool) $pdo->query("SHOW TABLES LIKE 'elearning_recorded_classes'")->fetch();
    if ($hasRc) {
        $where = ["rc.status = 'Active'"];
        $params = [];
        if ($f_class > 0) {
            $where[] = 'rc.class_id = ?';
            $params[] = $f_class;
        }
        if ($f_q !== '') {
            $where[] = '(rc.title LIKE ? OR rc.description LIKE ?)';
            $params[] = "%$f_q%";
            $params[] = "%$f_q%";
        }
        $sql = "SELECT rc.*, ac.class_name, s.subject_name
                FROM elearning_recorded_classes rc
                LEFT JOIN academic_classes ac ON ac.id = rc.class_id
                LEFT JOIN academic_subjects s ON s.id = rc.subject_id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY rc.id DESC LIMIT 60";
        $st = $pdo->prepare($sql);
        $st->execute($params);
        $videos = $st->fetchAll();
    }
} catch (PDOException $e) {
    $videos = [];
}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_videos_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'videos'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_videos_title'); ?></span></div>
            <h1><?php echo t('page_videos_title'); ?></h1>
            <p><?php echo t('page_videos_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <form method="GET" action="videos.php" class="pub-filter-bar">
            <input type="text" name="q" class="pub-input" style="flex:1;min-width:200px;" placeholder="<?php echo htmlspecialchars(t('search_btn')); ?>..." value="<?php echo htmlspecialchars($f_q); ?>">
            <?php if ($classes): ?>
            <select name="class_id" class="pub-select" onchange="this.form.submit()">
                <option value="0"><?php echo t('rs_all_classes'); ?></option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int)$c['id']; ?>" <?php echo $f_class === (int)$c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
            <?php endif; ?>
            <button type="submit" class="pub-btn"><i class="fa-solid fa-magnifying-glass"></i> <?php echo t('search_btn'); ?></button>
        </form>

        <?php if (!$videos): ?>
            <div class="pub-empty"><i class="fa-solid fa-circle-play fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i><?php echo t('no_videos_found'); ?></div>
        <?php else: ?>
            <div class="pub-grid-2">
                <?php foreach ($videos as $v):
                    $embed = vid_embed_url((string)$v['video_url'], (string)$v['video_type']);
                    $safeWatch = erp_safe_url((string)$v['video_url'], false);
                ?>
                    <article class="pub-card pub-card-hover" style="padding:0;overflow:hidden;">
                        <?php if ($embed !== ''): ?>
                            <div style="position:relative;padding-top:56.25%;background:#0f172a;">
                                <iframe src="<?php echo htmlspecialchars($embed, ENT_QUOTES, 'UTF-8'); ?>" title="<?php echo htmlspecialchars($v['title'], ENT_QUOTES, 'UTF-8'); ?>" style="position:absolute;inset:0;width:100%;height:100%;border:0;" allowfullscreen loading="lazy"></iframe>
                            </div>
                        <?php endif; ?>
                        <div style="padding:20px;">
                            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                                <?php if (!empty($v['class_name'])): ?><span class="pub-pill"><?php echo htmlspecialchars($v['class_name']); ?></span><?php endif; ?>
                                <?php if (!empty($v['subject_name'])): ?><span class="pub-pill"><?php echo htmlspecialchars($v['subject_name']); ?></span><?php endif; ?>
                            </div>
                            <h2 style="font-size:18px;font-weight:700;margin:0 0 8px;color:var(--pub-primary);"><?php echo htmlspecialchars($v['title']); ?></h2>
                            <?php if (!empty($v['description'])): ?>
                                <p style="font-size:14px;color:var(--pub-muted);line-height:1.65;margin:0 0 12px;"><?php echo nl2br(htmlspecialchars($v['description'])); ?></p>
                            <?php endif; ?>
                            <?php if ($safeWatch !== ''): ?>
                                <a href="<?php echo htmlspecialchars($safeWatch, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><i class="fa-solid fa-up-right-from-square"></i> Watch</a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
