<?php
// news.php - পাবলিক সংবাদ তালিকা ও বিস্তারিত
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => ''];

$news_id = (int) ($_GET['id'] ?? 0);
$single_news = null;
$news_list = [];
$f_q = trim($_GET['q'] ?? '');

try {
    $hasNews = (bool) $pdo->query("SHOW TABLES LIKE 'website_news'")->fetch();
    if ($hasNews) {
        if ($news_id > 0) {
            $st = $pdo->prepare("SELECT * FROM website_news WHERE id = ? AND is_active = 1");
            $st->execute([$news_id]);
            $single_news = $st->fetch() ?: null;
            if (!$single_news) http_response_code(404);
        } else {
            $where = ['is_active = 1'];
            $params = [];
            if ($f_q !== '') {
                $where[] = '(title LIKE ? OR content LIKE ?)';
                $params[] = "%$f_q%";
                $params[] = "%$f_q%";
            }
            $st = $pdo->prepare("SELECT * FROM website_news WHERE " . implode(' AND ', $where) . " ORDER BY news_date DESC, id DESC LIMIT 60");
            $st->execute($params);
            $news_list = $st->fetchAll();
        }
    } elseif ($news_id > 0) {
        http_response_code(404);
    }
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $single_news ? htmlspecialchars($single_news['title']) . ' - ' : ''; ?><?php echo t('page_news_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'news'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <?php if ($news_id > 0): ?><a href="news.php"><?php echo t('page_news_title'); ?></a> <span>/</span> <span><?php echo htmlspecialchars($single_news['title'] ?? t('recent_news')); ?></span><?php else: ?><span><?php echo t('page_news_title'); ?></span><?php endif; ?></div>
            <h1><?php echo $single_news ? htmlspecialchars($single_news['title']) : t('page_news_title'); ?></h1>
            <p><?php echo t('page_news_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if ($news_id > 0): ?>
            <?php if (!$single_news): ?>
                <div class="pub-empty"><?php echo t('no_news_found') ?: 'সংবাদটি খুঁজে পাওয়া যায়নি।'; ?></div>
            <?php else: ?>
                <article class="pub-card" style="max-width:860px;margin:0 auto;">
                    <?php if (!empty($single_news['image_path'])): ?>
                        <img src="<?php echo htmlspecialchars($single_news['image_path']); ?>" alt="<?php echo htmlspecialchars($single_news['title']); ?>" style="width:100%;max-height:420px;object-fit:cover;border-radius:10px;margin-bottom:20px;">
                    <?php endif; ?>
                    <span class="pub-pill" style="margin-bottom:12px;"><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($single_news['news_date']); ?></span>
                    <h2 style="font-size:24px;color:var(--pub-primary);margin:0 0 14px;"><?php echo htmlspecialchars($single_news['title']); ?></h2>
                    <div style="font-size:15.5px;line-height:1.9;color:#334155;">
                        <?php echo nl2br(htmlspecialchars($single_news['content'] ?? '')); ?>
                    </div>
                </article>
            <?php endif; ?>
            <div style="max-width:860px;margin:20px auto 0;">
                <a href="news.php" class="pub-btn pub-btn-outline">&larr; <?php echo t('back_to_news'); ?></a>
            </div>
        <?php else: ?>
            <form method="GET" action="news.php" class="pub-filter-bar">
                <input type="text" name="q" class="pub-input" style="flex:1;min-width:220px;" placeholder="<?php echo htmlspecialchars(t('search_btn')); ?>..." value="<?php echo htmlspecialchars($f_q); ?>">
                <button type="submit" class="pub-btn"><i class="fa-solid fa-magnifying-glass"></i> <?php echo t('search_btn'); ?></button>
            </form>
            <?php if (!$news_list): ?>
                <div class="pub-empty"><i class="fa-regular fa-newspaper fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i><?php echo t('page_news_sub'); ?></div>
            <?php else: ?>
                <div class="pub-grid-3">
                    <?php foreach ($news_list as $nw): ?>
                    <article class="pub-card pub-card-hover" style="padding:0;overflow:hidden;display:flex;flex-direction:column;">
                        <?php if (!empty($nw['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($nw['image_path']); ?>" alt="<?php echo htmlspecialchars($nw['title']); ?>" style="width:100%;height:190px;object-fit:cover;">
                        <?php endif; ?>
                        <div style="padding:20px;flex:1;display:flex;flex-direction:column;justify-content:space-between;">
                            <div>
                                <span class="pub-pill" style="margin-bottom:10px;"><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($nw['news_date']); ?></span>
                                <h3 style="font-size:18px;font-weight:700;margin:0 0 10px;color:var(--pub-primary);"><?php echo htmlspecialchars($nw['title']); ?></h3>
                                <p style="font-size:13.5px;color:#475569;line-height:1.65;margin:0 0 14px;"><?php echo htmlspecialchars(mb_strimwidth($nw['content'] ?? '', 0, 150, '...')); ?></p>
                            </div>
                            <a href="news.php?id=<?php echo (int)$nw['id']; ?>" class="pub-btn pub-btn-outline" style="align-self:flex-start;padding:7px 14px;font-size:13px;"><?php echo t('read_full_story'); ?></a>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
