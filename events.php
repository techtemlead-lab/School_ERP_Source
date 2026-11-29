<?php
// events.php - পাবলিক ইভেন্টস তালিকা ও বিস্তারিত
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/website_settings.php';

ws_ensure_schema($pdo);
$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => ''];

$event_id = (int) ($_GET['id'] ?? 0);
$single_event = null;
$upcoming = [];
$past = [];

try {
    $hasEvents = (bool) $pdo->query("SHOW TABLES LIKE 'website_events'")->fetch();
    if ($hasEvents) {
        if ($event_id > 0) {
            $st = $pdo->prepare("SELECT * FROM website_events WHERE id = ? AND is_active = 1");
            $st->execute([$event_id]);
            $single_event = $st->fetch() ?: null;
            if (!$single_event) http_response_code(404);
        } else {
            $all = $pdo->query("SELECT * FROM website_events WHERE is_active = 1 ORDER BY event_date DESC, id DESC")->fetchAll();
            $today = date('Y-m-d');
            foreach ($all as $ev) {
                if (($ev['event_date'] ?? '') >= $today) $upcoming[] = $ev;
                else $past[] = $ev;
            }
            usort($upcoming, fn($a, $b) => strcmp((string)$a['event_date'], (string)$b['event_date']));
        }
    } elseif ($event_id > 0) {
        http_response_code(404);
    }
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $single_event ? htmlspecialchars($single_event['title']) . ' - ' : ''; ?><?php echo t('page_events_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'events'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <?php if ($event_id > 0): ?><a href="events.php"><?php echo t('page_events_title'); ?></a> <span>/</span> <span><?php echo htmlspecialchars($single_event['title'] ?? t('nav_events')); ?></span><?php else: ?><span><?php echo t('page_events_title'); ?></span><?php endif; ?></div>
            <h1><?php echo $single_event ? htmlspecialchars($single_event['title']) : t('page_events_title'); ?></h1>
            <p><?php echo t('page_events_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if ($event_id > 0): ?>
            <?php if (!$single_event): ?>
                <div class="pub-empty"><?php echo t('no_events_found'); ?></div>
            <?php else: ?>
                <article class="pub-card" style="max-width:860px;margin:0 auto;">
                    <?php if (!empty($single_event['image_path'])): ?>
                        <img src="<?php echo htmlspecialchars($single_event['image_path']); ?>" alt="<?php echo htmlspecialchars($single_event['title']); ?>" style="width:100%;max-height:420px;object-fit:cover;border-radius:10px;margin-bottom:20px;">
                    <?php endif; ?>
                    <div style="display:flex;gap:16px;flex-wrap:wrap;margin-bottom:14px;color:var(--pub-muted);font-size:14px;">
                        <span><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($single_event['event_date']); ?></span>
                        <?php if (!empty($single_event['location'])): ?><span><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($single_event['location']); ?></span><?php endif; ?>
                    </div>
                    <h2 style="font-size:24px;color:var(--pub-primary);margin:0 0 14px;"><?php echo htmlspecialchars($single_event['title']); ?></h2>
                    <div style="font-size:15.5px;line-height:1.85;color:#334155;">
                        <?php echo nl2br(htmlspecialchars($single_event['description'] ?? '')); ?>
                    </div>
                </article>
            <?php endif; ?>
            <div style="max-width:860px;margin:20px auto 0;">
                <a href="events.php" class="pub-btn pub-btn-outline">&larr; <?php echo t('page_events_title'); ?></a>
            </div>
        <?php else: ?>
            <?php if (!$upcoming && !$past): ?>
                <div class="pub-empty"><i class="fa-regular fa-calendar-xmark fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i><?php echo t('no_events_found'); ?></div>
            <?php else: ?>
                <?php if ($upcoming): ?>
                <div class="pub-section-head"><h2><?php echo t('upcoming_events'); ?></h2></div>
                <div class="pub-grid-3" style="margin-bottom:40px;">
                    <?php foreach ($upcoming as $ev): ?>
                    <article class="pub-card pub-card-hover" style="padding:0;overflow:hidden;display:flex;flex-direction:column;">
                        <?php if (!empty($ev['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($ev['image_path']); ?>" alt="<?php echo htmlspecialchars($ev['title']); ?>" style="width:100%;height:190px;object-fit:cover;">
                        <?php endif; ?>
                        <div style="padding:20px;flex:1;display:flex;flex-direction:column;justify-content:space-between;">
                            <div>
                                <span class="pub-pill" style="margin-bottom:10px;"><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($ev['event_date']); ?></span>
                                <h3 style="font-size:18px;font-weight:700;margin:0 0 8px;color:var(--pub-primary);"><?php echo htmlspecialchars($ev['title']); ?></h3>
                                <?php if (!empty($ev['location'])): ?><div style="font-size:13px;color:var(--pub-muted);margin-bottom:8px;"><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($ev['location']); ?></div><?php endif; ?>
                                <?php if (!empty($ev['description'])): ?><p style="font-size:13.5px;color:#475569;line-height:1.65;margin:0 0 14px;"><?php echo htmlspecialchars(mb_strimwidth($ev['description'], 0, 140, '...')); ?></p><?php endif; ?>
                            </div>
                            <a href="events.php?id=<?php echo (int)$ev['id']; ?>" class="pub-btn pub-btn-outline" style="align-self:flex-start;padding:7px 14px;font-size:13px;"><?php echo t('read_more'); ?></a>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <?php if ($past): ?>
                <div class="pub-section-head"><h2><?php echo t('past_events'); ?></h2></div>
                <div class="pub-grid-3">
                    <?php foreach ($past as $ev): ?>
                    <article class="pub-card pub-card-hover" style="padding:0;overflow:hidden;display:flex;flex-direction:column;">
                        <?php if (!empty($ev['image_path'])): ?>
                            <img src="<?php echo htmlspecialchars($ev['image_path']); ?>" alt="<?php echo htmlspecialchars($ev['title']); ?>" style="width:100%;height:190px;object-fit:cover;">
                        <?php endif; ?>
                        <div style="padding:20px;flex:1;display:flex;flex-direction:column;justify-content:space-between;">
                            <div>
                                <span class="pub-pill" style="margin-bottom:10px;"><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($ev['event_date']); ?></span>
                                <h3 style="font-size:18px;font-weight:700;margin:0 0 8px;color:var(--pub-primary);"><?php echo htmlspecialchars($ev['title']); ?></h3>
                                <?php if (!empty($ev['location'])): ?><div style="font-size:13px;color:var(--pub-muted);margin-bottom:8px;"><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($ev['location']); ?></div><?php endif; ?>
                                <?php if (!empty($ev['description'])): ?><p style="font-size:13.5px;color:#475569;line-height:1.65;margin:0 0 14px;"><?php echo htmlspecialchars(mb_strimwidth($ev['description'], 0, 140, '...')); ?></p><?php endif; ?>
                            </div>
                            <a href="events.php?id=<?php echo (int)$ev['id']; ?>" class="pub-btn pub-btn-outline" style="align-self:flex-start;padding:7px 14px;font-size:13px;"><?php echo t('read_more'); ?></a>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
