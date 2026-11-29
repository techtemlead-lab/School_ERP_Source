<?php
// academics.php - পাবলিক একাডেমিক তথ্য, সুবিধাসমূহ এবং ডাউনলোড/সিলেবাস কর্নার
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_facilities.php';
require_once __DIR__ . '/config/website_downloads.php';

ws_ensure_schema($pdo);
wd_ensure_schema($pdo);

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: ['institute_name' => 'Your School Name', 'favicon_path' => ''];
$facilities = wf_get_active($pdo);
$dl_categories = wd_download_categories();

$classes = [];
try {
    $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
} catch (PDOException $e) {}
$class_map = [];
foreach ($classes as $c) {
    $class_map[(int)$c['id']] = $c['class_name'];
}

$mediums = [];
try {
    $mediums = $pdo->query("SELECT id, medium_name FROM academic_mediums WHERE status = 'Active' ORDER BY medium_name ASC")->fetchAll();
} catch (PDOException $e) {}

$shifts = [];
try {
    $shifts = $pdo->query("SELECT id, shift_name, start_time, end_time FROM academic_shifts WHERE status = 'Active' ORDER BY shift_name ASC")->fetchAll();
} catch (PDOException $e) {}

$f_cat   = trim((string)($_GET['cat'] ?? ''));
$f_class = (int)($_GET['class_id'] ?? 0);

$where = ['is_active = 1'];
$params = [];
if ($f_cat !== '' && isset($dl_categories[$f_cat])) {
    $where[] = 'category = ?';
    $params[] = $f_cat;
}
if ($f_class > 0) {
    $where[] = '(class_id = ? OR class_id IS NULL)';
    $params[] = $f_class;
}

$downloads = [];
try {
    $st = $pdo->prepare("SELECT * FROM website_downloads WHERE " . implode(' AND ', $where) . " ORDER BY sort_order ASC, id DESC");
    $st->execute($params);
    $downloads = $st->fetchAll();
} catch (PDOException $e) {}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo t('page_academics_title'); ?> - <?php echo htmlspecialchars($inst['institute_name'] ?? 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])): ?>
        <link rel="icon" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>">
    <?php endif; ?>
</head>
<body>
    <?php $current_page = 'academics'; require __DIR__ . '/site_header.php'; ?>

    <section class="pub-page-hero">
        <div class="pub-hero-inner">
            <div class="pub-breadcrumb"><a href="index.php"><?php echo t('nav_home'); ?></a> <span>/</span> <span><?php echo t('page_academics_title'); ?></span></div>
            <h1><?php echo t('page_academics_title'); ?></h1>
            <p><?php echo t('page_academics_sub'); ?></p>
        </div>
    </section>

    <main class="pub-container">
        <?php if ($classes || $mediums || $shifts): ?>
        <section style="margin-bottom:44px;">
            <div class="pub-section-head"><h2><?php echo t('nav_curriculum'); ?></h2></div>
            <div class="pub-grid-3">
                <div class="pub-card">
                    <h3 style="margin:0 0 12px;font-size:17px;color:var(--pub-primary);"><i class="fa-solid fa-layer-group" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo t('af_class'); ?></h3>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;">
                        <?php foreach ($classes as $c): ?>
                            <span class="pub-pill"><?php echo htmlspecialchars($c['class_name']); ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="pub-card">
                    <h3 style="margin:0 0 12px;font-size:17px;color:var(--pub-primary);"><i class="fa-solid fa-language" style="color:var(--pub-accent);margin-right:8px;"></i>Medium / Version</h3>
                    <div style="display:flex;flex-wrap:wrap;gap:8px;">
                        <?php if ($mediums): foreach ($mediums as $m): ?>
                            <span class="pub-pill"><?php echo htmlspecialchars($m['medium_name']); ?></span>
                        <?php endforeach; else: ?>
                            <span style="color:var(--pub-muted);font-size:14px;">—</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="pub-card">
                    <h3 style="margin:0 0 12px;font-size:17px;color:var(--pub-primary);"><i class="fa-regular fa-clock" style="color:var(--pub-accent);margin-right:8px;"></i><?php echo t('af_shift'); ?></h3>
                    <div style="display:grid;gap:8px;">
                        <?php if ($shifts): foreach ($shifts as $sh): ?>
                            <div style="font-size:14px;"><strong><?php echo htmlspecialchars($sh['shift_name']); ?></strong><?php if (!empty($sh['start_time'])): ?> <span style="color:var(--pub-muted);font-size:12.5px;">(<?php echo htmlspecialchars(substr($sh['start_time'], 0, 5)); ?> – <?php echo htmlspecialchars(substr((string)$sh['end_time'], 0, 5)); ?>)</span><?php endif; ?></div>
                        <?php endforeach; else: ?>
                            <span style="color:var(--pub-muted);font-size:14px;">—</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($facilities): ?>
        <section style="margin-bottom:44px;">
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
        </section>
        <?php endif; ?>

        <section id="downloads">
            <div class="pub-section-head"><h2><?php echo t('downloads_heading'); ?></h2></div>
            <form method="GET" action="academics.php#downloads" class="pub-filter-bar">
                <select name="cat" class="pub-select" onchange="this.form.submit()">
                    <option value=""><?php echo t('all_categories'); ?></option>
                    <?php foreach ($dl_categories as $catKey => $catLbl): ?>
                        <option value="<?php echo htmlspecialchars($catKey); ?>" <?php echo $f_cat === $catKey ? 'selected' : ''; ?>><?php echo htmlspecialchars($catLbl); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php if ($classes): ?>
                <select name="class_id" class="pub-select" onchange="this.form.submit()">
                    <option value="0"><?php echo t('rs_all_classes'); ?></option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int)$c['id']; ?>" <?php echo $f_class === (int)$c['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
                <button type="submit" class="pub-btn"><?php echo t('search_btn'); ?></button>
            </form>

            <?php if (!$downloads): ?>
                <div class="pub-empty"><i class="fa-solid fa-file-arrow-down fa-2x" style="display:block;margin-bottom:10px;opacity:0.45;"></i><?php echo t('no_downloads_found'); ?></div>
            <?php else: ?>
                <div class="pub-grid-2">
                    <?php foreach ($downloads as $dl):
                        $dlHref = !empty($dl['file_path']) ? $dl['file_path'] : erp_safe_url((string)($dl['external_url'] ?? ''), true);
                        $cid = (int)($dl['class_id'] ?? 0);
                    ?>
                    <article class="pub-card pub-card-hover" style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap;">
                        <div style="flex:1;min-width:200px;">
                            <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px;">
                                <span class="pub-pill"><?php echo htmlspecialchars($dl['category']); ?></span>
                                <?php if ($cid > 0 && isset($class_map[$cid])): ?><span class="pub-pill"><?php echo htmlspecialchars($class_map[$cid]); ?></span><?php endif; ?>
                            </div>
                            <h3 style="font-size:17px;font-weight:700;margin:0 0 4px;color:var(--pub-primary);"><?php echo htmlspecialchars($dl['title']); ?></h3>
                            <?php if (!empty($dl['description'])): ?><p style="font-size:13.5px;color:var(--pub-muted);margin:0;"><?php echo htmlspecialchars($dl['description']); ?></p><?php endif; ?>
                            <?php if (!empty($dl['publish_date'])): ?><div style="font-size:12px;color:var(--pub-muted);margin-top:6px;"><i class="fa-regular fa-calendar"></i> <?php echo htmlspecialchars($dl['publish_date']); ?></div><?php endif; ?>
                        </div>
                        <?php if ($dlHref): ?>
                            <a href="<?php echo htmlspecialchars($dlHref, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer" class="pub-btn"><i class="fa-solid fa-download"></i> <?php echo t('download_file'); ?></a>
                        <?php endif; ?>
                    </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <?php require __DIR__ . '/site_footer.php'; ?>
</body>
</html>
