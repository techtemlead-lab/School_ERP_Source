<?php
require_once __DIR__ . '/config/runtime.php';
if (erp_host() === erp_primary_host()) { define('ERP_LANDING_ENTRY', true); require __DIR__ . '/landing/index.php'; exit; }
$rawPath = rawurldecode((string) (explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]));
$reqSegments = [];
foreach (explode('/', (string) preg_replace('#/+#', '/', $rawPath)) as $seg) {
    if ($seg === '' || $seg === '.') {
        continue;
    }
    if ($seg === '..') {
        array_pop($reqSegments);
        continue;
    }
    $reqSegments[] = $seg;
}
$reqPath = '/' . implode('/', $reqSegments);
if (in_array($reqPath, ['/features', '/plans', '/why-us', '/download', '/contact'], true)) {
    erp_stop(404, 'Not found.');
}

erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/sms.php';
require_once __DIR__ . '/config/teacher_display.php';
require_once __DIR__ . '/config/website_facilities.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_templates.php';
require_once __DIR__ . '/config/website_downloads.php';
require_once __DIR__ . '/config/public_result_helpers.php';
require_once __DIR__ . '/config/lang.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/map_embed.php';
require_once __DIR__ . '/config/home_messages.php';

sms_ensure_schema($pdo);
ws_ensure_schema($pdo);
wd_ensure_schema($pdo);
hm_ensure_schema($pdo);

function site_table_exists(PDO $pdo, string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    try {
        $pdo->query("SELECT 1 FROM `$table` LIMIT 1");
        return $cache[$table] = true;
    } catch (PDOException $e) {
        return $cache[$table] = false;
    }
}
function site_val($v, $fallback = '') { return !empty($v) ? htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8') : $fallback; }

// Self-heal notices table
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS notices (
        id INT AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(255) NOT NULL,
        notice_date DATE NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
$notices_cols = $pdo->query("SHOW COLUMNS FROM notices")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('branch_id', $notices_cols, true)) {
    $pdo->exec("ALTER TABLE notices ADD COLUMN branch_id INT NULL AFTER notice_date");
}

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch();
if (!$inst) {
    $inst = [
        'institute_name' => 'Your School Name', 'phone_number' => '', 'email' => '',
        'facebook_page' => '', 'logo_path' => '', 'favicon_path' => '', 'banner_path' => '',
        'short_description' => '', 'why_choose_institute' => '', 'website_theme' => 'E-Learning',
    ];
}

$ws = ws_get($pdo);
$wtState = wt_resolve_state($pdo);
$website_theme = $wtState['active_theme'];
$admission_enabled = sp_module_enabled('admission');
$show_teachers_home  = !empty($ws['show_teachers_home']);
$show_section_filter = !empty($ws['show_section_filter']);
$show_count_home     = !empty($ws['show_count_home']);
$show_video_home     = !empty($ws['show_video_home']);
$show_gallery_home   = !empty($ws['show_gallery_home']);
$show_notices_home   = !empty($ws['show_notices_home']);
$show_events_home    = !empty($ws['show_events_home']);
$show_edu_links_home = !empty($ws['show_edu_links_home']);

$site_sliders = site_table_exists($pdo, 'sliders')
    ? $pdo->query("SELECT * FROM sliders WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll()
    : [];
$site_notices = $pdo->query("SELECT notices.*, branches.short_name AS branch_short_name FROM notices LEFT JOIN branches ON branches.id = notices.branch_id WHERE notices.is_active = 1 ORDER BY notice_date DESC, notices.id DESC LIMIT 6")->fetchAll();
$site_gallery = site_table_exists($pdo, 'gallery_items')
    ? $pdo->query("SELECT * FROM gallery_items WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 8")->fetchAll()
    : [];
$site_why_choose = site_table_exists($pdo, 'website_why_choose')
    ? $pdo->query("SELECT * FROM website_why_choose WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 4")->fetchAll()
    : [];
$site_messages_all = hm_get_messages($pdo);
$site_messages     = array_slice($site_messages_all, 0, 3);
$site_message      = $site_messages[0] ?? false;
$site_events = site_table_exists($pdo, 'website_events')
    ? $pdo->query("SELECT * FROM website_events WHERE is_active = 1 ORDER BY (event_date >= CURDATE()) DESC, event_date DESC, id DESC LIMIT 4")->fetchAll()
    : [];
$site_facilities = wf_get_active($pdo);
$site_useful_links = site_table_exists($pdo, 'website_useful_links')
    ? $pdo->query("SELECT * FROM website_useful_links WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll()
    : [];
$site_social_media = site_table_exists($pdo, 'website_social_media')
    ? $pdo->query("SELECT * FROM website_social_media WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll()
    : [];
$site_board_results = site_table_exists($pdo, 'website_board_results')
    ? $pdo->query("SELECT * FROM website_board_results WHERE is_active = 1 ORDER BY sort_order ASC, id DESC")->fetchAll()
    : [];
$site_news = site_table_exists($pdo, 'website_news')
    ? $pdo->query("SELECT * FROM website_news WHERE is_active = 1 ORDER BY news_date DESC, id DESC LIMIT 3")->fetchAll()
    : [];
$site_careers = site_table_exists($pdo, 'website_careers')
    ? $pdo->query("SELECT * FROM website_careers WHERE is_active = 1 ORDER BY id DESC LIMIT 3")->fetchAll()
    : [];
$site_albums = site_table_exists($pdo, 'website_albums')
    ? $pdo->query("SELECT * FROM website_albums WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 4")->fetchAll()
    : [];
$site_about_content = [];
if (site_table_exists($pdo, 'website_contents')) {
    try {
        $site_about_content = $pdo->query("SELECT * FROM website_contents WHERE is_active = 1 AND menu_id = 0 ORDER BY sort_order ASC, id ASC")->fetchAll();
    } catch (PDOException $e) {
        $site_about_content = $pdo->query("SELECT * FROM website_contents WHERE is_active = 1 ORDER BY sort_order ASC, id ASC")->fetchAll();
    }
}
$site_branches = [];
try {
    $site_branches = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
} catch (PDOException $e) {
    $site_branches = [];
}

$site_teachers = $show_teachers_home ? ws_query_public_employees($pdo, $ws) : [];
try {
    $teacher_count = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE type = 'Teachers' AND status = 'Active' AND is_current = 1")->fetchColumn();
    $staff_count   = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE type = 'Staffs' AND status = 'Active' AND is_current = 1")->fetchColumn();
} catch (PDOException $e) {
    $teacher_count = 0;
    $staff_count   = 0;
}
$student_count = (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'")->fetchColumn();

$site_downloads = [];
if (site_table_exists($pdo, 'website_downloads')) {
    try {
        $site_downloads = $pdo->query("SELECT id, category, title, description, file_path, external_url, publish_date FROM website_downloads WHERE is_active = 1 ORDER BY sort_order ASC, id DESC LIMIT 8")->fetchAll();
    } catch (PDOException $e) {
        $site_downloads = [];
    }
}

$pass_rate_display = trim((string) ($ws['custom_pass_rate'] ?? '')) !== ''
    ? htmlspecialchars((string) $ws['custom_pass_rate'], ENT_QUOTES, 'UTF-8')
    : (($pr_calc = pr_overall_pass_rate($pdo)) !== null ? number_format($pr_calc, 1) . '%' : '—');

if ($website_theme === 'Govt Theme-1') {
    include __DIR__ . '/website_theme_govt1.php';
    exit();
}

$site_videos = [];
if ($show_video_home && site_table_exists($pdo, 'elearning_recorded_classes')) {
    try {
        $site_videos = $pdo->query(
            "SELECT rc.id, rc.title, rc.video_type, rc.video_url, rc.created_at, ac.class_name, s.subject_name
             FROM elearning_recorded_classes rc
             LEFT JOIN academic_classes ac ON ac.id = rc.class_id
             LEFT JOIN academic_subjects s ON s.id = rc.subject_id
             WHERE rc.status = 'Active'
             ORDER BY rc.id DESC LIMIT 4"
        )->fetchAll();
    } catch (PDOException $e) {
        $site_videos = [];
    }
}

function site_bn_date(string $ymd): string
{
    $months_bn = ['', 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    $months_en = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    $bn_digits = ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯'];
    $t = strtotime($ymd);
    if (!$t) return htmlspecialchars($ymd);
    $is_en = function_exists('current_lang') && current_lang() === 'en';
    $day = $is_en ? (string)(int)date('d', $t) : strtr((string)(int)date('d', $t), $bn_digits);
    $year = $is_en ? date('Y', $t) : strtr(date('Y', $t), $bn_digits);
    $month = $is_en ? $months_en[(int)date('n', $t)] : $months_bn[(int)date('n', $t)];
    return $day . ' ' . $month . ', ' . $year;
}
function site_bn_day_month(string $ymd): array
{
    $months_bn = ['', 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
    $months_en = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $bn_digits = ['0'=>'০','1'=>'১','2'=>'২','3'=>'৩','4'=>'৪','5'=>'৫','6'=>'৬','7'=>'৭','8'=>'৮','9'=>'৯'];
    $t = strtotime($ymd);
    if (!$t) return ['', ''];
    $is_en = function_exists('current_lang') && current_lang() === 'en';
    $day = $is_en ? (string)(int)date('d', $t) : strtr((string)(int)date('d', $t), $bn_digits);
    $month = $is_en ? $months_en[(int)date('n', $t)] : $months_bn[(int)date('n', $t)];
    return [$day, $month];
}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo site_val($inst['institute_name'] ?? '', 'Your School Name'); ?></title>
    <?php if (!empty($inst['favicon_path'])):
        $fav_ext = strtolower(pathinfo($inst['favicon_path'], PATHINFO_EXTENSION));
        $fav_mime = ['ico' => 'image/x-icon', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][$fav_ext] ?? 'image/x-icon';
        $fav_ver = @filemtime(__DIR__ . '/' . $inst['favicon_path']) ?: time();
    ?>
        <link rel="icon" type="<?php echo $fav_mime; ?>" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>?v=<?php echo $fav_ver; ?>">
    <?php endif; ?>
    <style>
        .hm-hero { position: relative; width: 100%; height: 470px; overflow: hidden; background: var(--pub-hero-bg); }
        .hm-slide { position: absolute; inset: 0; opacity: 0; transition: opacity 0.7s ease; display: flex; align-items: center; }
        .hm-slide.active { opacity: 1; z-index: 2; }
        .hm-slide-bg { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; }
        .hm-slide-overlay { position: absolute; inset: 0; background: linear-gradient(95deg, rgba(10,37,64,0.86) 0%, rgba(10,37,64,0.58) 55%, rgba(10,37,64,0.25) 100%); }
        .hm-slide-inner { position: relative; z-index: 2; max-width: 1200px; width: 100%; margin: 0 auto; padding: 0 24px; color: #fff; }
        .hm-slide-inner h2 { font-size: clamp(26px, 3.6vw, 44px); font-weight: 800; line-height: 1.22; margin: 0 0 12px; max-width: 700px; }
        .hm-slide-inner p { font-size: 16px; line-height: 1.65; color: rgba(255,255,255,0.9); max-width: 620px; margin: 0 0 22px; }
        .hm-hero-dots { position: absolute; bottom: 18px; left: 50%; transform: translateX(-50%); z-index: 5; display: flex; gap: 8px; }
        .hm-dot { width: 10px; height: 10px; border-radius: 50%; border: none; background: rgba(255,255,255,0.45); cursor: pointer; }
        .hm-dot.active { width: 26px; border-radius: 999px; background: var(--pub-accent); }

        .hm-quick-strip { max-width: 1200px; margin: -28px auto 0; padding: 0 20px; position: relative; z-index: 8; }
        .hm-quick-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; }
        .hm-quick-item { background: #fff; border: 1px solid var(--pub-border); border-radius: 12px; padding: 16px 14px; text-decoration: none; color: var(--pub-primary); box-shadow: 0 10px 26px rgba(15,41,74,0.08); display: flex; align-items: center; gap: 12px; font-weight: 700; font-size: 14px; transition: transform 0.2s, border-color 0.2s; }
        .hm-quick-item:hover { transform: translateY(-3px); border-color: var(--pub-primary); color: var(--pub-primary-dark); }
        .hm-quick-ico { width: 42px; height: 42px; border-radius: 10px; background: var(--pub-surface); color: var(--pub-primary); display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }

        .hm-sec { max-width: 1200px; margin: 0 auto; padding: 42px 20px 0; }
        .hm-stats-band { background: var(--pub-hero-bg); border-radius: 16px; padding: 28px 24px; color: #fff; display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 20px; text-align: center; box-shadow: var(--pub-shadow); }
        .hm-stat-val { font-size: clamp(26px, 3vw, 36px); font-weight: 800; color: #fff; line-height: 1.15; }
        .hm-stat-lbl { font-size: 13.5px; color: rgba(255,255,255,0.88); margin-top: 6px; font-weight: 600; }

        .hm-notice-row { display: flex; align-items: center; gap: 14px; padding: 12px 0; border-bottom: 1px solid #f1f5f9; }
        .hm-notice-row:last-child { border-bottom: none; }
        .hm-date-badge { min-width: 56px; padding: 6px 8px; border-radius: 10px; background: var(--pub-surface); color: var(--pub-primary); text-align: center; flex-shrink: 0; }
        .hm-date-badge strong { display: block; font-size: 18px; line-height: 1.1; }
        .hm-date-badge span { font-size: 11px; color: var(--pub-muted); font-weight: 700; }

        .hm-msg-card { background: #fff; border: 1px solid var(--pub-border); border-radius: 14px; padding: 20px; box-shadow: var(--pub-shadow); display: flex; flex-direction: column; justify-content: space-between; }
        .hm-msg-head { display: flex; align-items: center; gap: 14px; margin-bottom: 12px; }
        .hm-msg-head img { width: 64px; height: 72px; border-radius: 10px; object-fit: cover; border: 2px solid var(--pub-accent); flex-shrink: 0; }

        @media (max-width: 992px) {
            .hm-quick-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .hm-stats-band { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .hm-hero { height: 370px; }
            .hm-quick-strip { margin-top: 16px; }
            .hm-quick-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <?php $current_page = 'home'; require __DIR__ . '/site_header.php'; ?>
    <?php
    $wtLayoutFile = (string) ($wtState['meta']['layout_file'] ?? '');
    if ($website_theme !== 'E-Learning' && $wtLayoutFile !== '' && is_file(__DIR__ . '/' . $wtLayoutFile)):
        include __DIR__ . '/' . $wtLayoutFile;
    else:
    ?>

    <section class="hm-hero" id="heroSlider">
        <?php if ($site_sliders): foreach ($site_sliders as $idx => $s):
            $sBtnLink = !empty($s['button_link']) ? erp_safe_url($s['button_link'], true) : '';
            if (!$admission_enabled && $sBtnLink !== '' && stripos($sBtnLink, 'admission') !== false) {
                $sBtnLink = '';
            }
        ?>
            <div class="hm-slide <?php echo $idx === 0 ? 'active' : ''; ?>">
                <img src="<?php echo htmlspecialchars($s['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($s['title'], ENT_QUOTES, 'UTF-8'); ?>" class="hm-slide-bg">
                <div class="hm-slide-overlay"></div>
                <div class="hm-slide-inner">
                    <span class="pub-pill" style="margin-bottom:12px;"><i class="fa-solid fa-graduation-cap"></i> <?php echo site_val($inst['institute_name'] ?? '', 'Your School Name'); ?></span>
                    <h2><?php echo htmlspecialchars($s['title'], ENT_QUOTES, 'UTF-8'); ?></h2>
                    <?php if (!empty($s['subtitle'])): ?><p><?php echo htmlspecialchars($s['subtitle'], ENT_QUOTES, 'UTF-8'); ?></p><?php endif; ?>
                    <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <?php if ($sBtnLink !== '' && !empty($s['button_text'])): ?>
                            <a href="<?php echo htmlspecialchars($sBtnLink, ENT_QUOTES, 'UTF-8'); ?>" class="pub-btn"><?php echo htmlspecialchars($s['button_text'], ENT_QUOTES, 'UTF-8'); ?> <i class="fa-solid fa-arrow-right"></i></a>
                        <?php endif; ?>
                        <?php if ($admission_enabled): ?>
                            <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature"></i> <?php echo t('admission_apply_btn'); ?></a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; else: ?>
            <div class="hm-slide active">
                <div class="hm-slide-inner">
                    <span class="pub-pill" style="margin-bottom:12px;"><i class="fa-solid fa-building-columns"></i> <?php echo t('eiin_label'); ?>: <?php echo site_val($inst['eiin_no'] ?? '', '123456'); ?></span>
                    <h2><?php echo site_val($inst['institute_name'] ?? '', 'Your School Name'); ?></h2>
                    <p><?php echo site_val($inst['slogan'] ?? '', t('about_default_text')); ?></p>
                    <div style="display:flex;gap:12px;flex-wrap:wrap;">
                        <?php if ($admission_enabled): ?>
                            <a href="admission_form.php" class="pub-btn pub-btn-accent"><i class="fa-solid fa-file-signature"></i> <?php echo t('admission_apply_btn'); ?></a>
                        <?php endif; ?>
                        <a href="about.php" class="pub-btn pub-btn-outline" style="color:#fff;border-color:rgba(255,255,255,0.55);"><?php echo t('nav_about'); ?> <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
        <?php if (count($site_sliders) > 1): ?>
            <div class="hm-hero-dots" id="hmHeroDots">
                <?php foreach ($site_sliders as $idx => $s): ?>
                    <button type="button" class="hm-dot <?php echo $idx === 0 ? 'active' : ''; ?>" aria-label="Slide <?php echo $idx + 1; ?>" data-slide="<?php echo $idx; ?>"></button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <?php if (isset($hdr_breaking_news_position) && $hdr_breaking_news_position === 'below_hero'):
        site_render_breaking_news_bar($hdr_breaking_news ?? []);
    endif; ?>

    <!-- Quick Institutional Access Strip -->
    <div class="hm-quick-strip">
        <div class="hm-quick-grid">
            <?php if ($admission_enabled): ?>
                <a href="admission_form.php" class="hm-quick-item"><span class="hm-quick-ico"><i class="fa-solid fa-file-signature"></i></span><span><?php echo t('admission_apply_btn'); ?></span></a>
            <?php endif; ?>
            <a href="academic_result.php" class="hm-quick-item"><span class="hm-quick-ico"><i class="fa-solid fa-square-poll-vertical"></i></span><span><?php echo t('nav_result_academic'); ?></span></a>
            <a href="notices.php" class="hm-quick-item"><span class="hm-quick-ico"><i class="fa-solid fa-bullhorn"></i></span><span><?php echo t('all_notices'); ?></span></a>
            <a href="academics.php#downloads" class="hm-quick-item"><span class="hm-quick-ico"><i class="fa-solid fa-file-arrow-down"></i></span><span><?php echo t('nav_syllabus_downloads'); ?></span></a>
            <a href="contact.php" class="hm-quick-item"><span class="hm-quick-ico"><i class="fa-solid fa-envelope-open-text"></i></span><span><?php echo t('nav_contact'); ?></span></a>
        </div>
    </div>

    <!-- About & Leadership Messages -->
    <section class="hm-sec" id="about">
        <div class="pub-grid-2" style="align-items:stretch;">
            <div class="pub-card" style="display:flex;flex-direction:column;justify-content:space-between;">
                <div>
                    <div class="pub-section-head"><h2><?php echo t('about_heading'); ?></h2></div>
                    <p style="font-size:15px;line-height:1.85;color:#334155;">
                        <?php
                        $aboutSummary = '';
                        if (!empty($site_about_content[0]['content'])) {
                            $aboutSummary = mb_strimwidth(strip_tags((string)$site_about_content[0]['content']), 0, 420, '...');
                        } elseif (!empty($inst['short_description'])) {
                            $aboutSummary = (string)$inst['short_description'];
                        } else {
                            $aboutSummary = t('about_default_text');
                        }
                        echo nl2br(htmlspecialchars($aboutSummary, ENT_QUOTES, 'UTF-8'));
                        ?>
                    </p>
                </div>
                <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:20px;">
                    <a href="about.php" class="pub-btn"><?php echo t('read_more'); ?> <i class="fa-solid fa-arrow-right"></i></a>
                    <a href="why_choose.php" class="pub-btn pub-btn-outline"><?php echo t('why_choose_us'); ?></a>
                </div>
            </div>

            <div>
                <div class="pub-section-head">
                    <h2><?php echo t('nav_messages'); ?></h2>
                    <?php if (count($site_messages_all) > 1): ?>
                        <a href="messages.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('all_messages'); ?></a>
                    <?php endif; ?>
                </div>
                <?php if ($site_messages): ?>
                    <div style="display:grid;gap:16px;">
                        <?php foreach (array_slice($site_messages, 0, 2) as $hm): ?>
                            <div class="hm-msg-card">
                                <div class="hm-msg-head">
                                    <?php $hmAv = av_resolve_photo($hm, $ws, true); ?>
                                    <img src="<?php echo htmlspecialchars($hmAv['src'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($hm['name'], ENT_QUOTES, 'UTF-8'); ?>" onerror="this.onerror=null;this.src='<?php echo htmlspecialchars($hmAv['fallback'], ENT_QUOTES, 'UTF-8'); ?>';">
                                    <div>
                                        <div style="font-size:16px;font-weight:800;color:var(--pub-primary);"><?php echo htmlspecialchars($hm['name'], ENT_QUOTES, 'UTF-8'); ?></div>
                                        <div style="font-size:13px;font-weight:700;color:var(--pub-accent-dark);margin-top:2px;"><?php echo htmlspecialchars($hm['designation'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    </div>
                                </div>
                                <p style="font-size:13.5px;color:#475569;line-height:1.7;margin:0 0 10px;"><?php echo nl2br(htmlspecialchars(hm_excerpt($hm['message'], 165), ENT_QUOTES, 'UTF-8')); ?></p>
                                <a href="message_view.php?id=<?php echo (int) $hm['id']; ?>" style="font-size:13px;font-weight:700;color:var(--pub-accent-dark);text-decoration:none;"><?php echo t('read_more'); ?> &rarr;</a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="pub-empty"><?php echo t('no_message_found'); ?></div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <?php if ($show_count_home): ?>
    <section class="hm-sec">
        <div class="hm-stats-band">
            <div><div class="hm-stat-val"><?php echo (int) $student_count; ?>+</div><div class="hm-stat-lbl"><?php echo t('students_label'); ?></div></div>
            <div><div class="hm-stat-val"><?php echo (int) $teacher_count; ?>+</div><div class="hm-stat-lbl"><?php echo t('teachers_label'); ?></div></div>
            <div><div class="hm-stat-val"><?php echo max(1, count($site_branches)); ?></div><div class="hm-stat-lbl"><?php echo t('open_branches_lbl'); ?></div></div>
            <div><div class="hm-stat-val"><?php echo $pass_rate_display; ?></div><div class="hm-stat-lbl"><?php echo t('pass_rate_lbl'); ?></div></div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Notices & Upcoming Events -->
    <?php if ($show_notices_home || $show_events_home): ?>
    <section class="hm-sec">
        <div class="pub-grid-2">
            <?php if ($show_notices_home): ?>
            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('latest_notices_heading'); ?></h2>
                    <a href="notices.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
                </div>
                <?php if ($site_notices): foreach ($site_notices as $n): [$nday, $nmon] = site_bn_day_month($n['notice_date']); ?>
                    <div class="hm-notice-row">
                        <div class="hm-date-badge"><strong><?php echo $nday; ?></strong><span><?php echo $nmon; ?></span></div>
                        <div style="min-width:0;flex:1;">
                            <a href="notice_view.php?id=<?php echo (int) $n['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;"><?php echo htmlspecialchars($n['title'], ENT_QUOTES, 'UTF-8'); ?></a>
                            <?php if (!empty($n['branch_short_name'])): ?><span class="pub-pill" style="margin-top:4px;font-size:11px;"><?php echo htmlspecialchars($n['branch_short_name'], ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <div class="pub-empty"><?php echo t('no_notice_found'); ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if ($show_events_home): ?>
            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('upcoming_events_heading'); ?></h2>
                    <a href="events.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
                </div>
                <?php if ($site_events): foreach ($site_events as $ev): [$eday, $emon] = site_bn_day_month($ev['event_date']); ?>
                    <div class="hm-notice-row">
                        <div class="hm-date-badge"><strong><?php echo $eday; ?></strong><span><?php echo $emon; ?></span></div>
                        <div style="min-width:0;flex:1;">
                            <a href="events.php?id=<?php echo (int) $ev['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;display:block;"><?php echo htmlspecialchars($ev['title'], ENT_QUOTES, 'UTF-8'); ?></a>
                            <?php if (!empty($ev['location'])): ?><div style="font-size:12.5px;color:var(--pub-muted);margin-top:2px;"><i class="fa-solid fa-location-dot"></i> <?php echo htmlspecialchars($ev['location'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <div class="pub-empty"><?php echo t('no_events_found'); ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Facilities Preview -->
    <?php if ($site_facilities): ?>
    <section class="hm-sec">
        <div class="pub-section-head">
            <h2><?php echo t('nav_facilities'); ?></h2>
            <a href="academics.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
        </div>
        <div class="pub-grid-3">
            <?php foreach (array_slice($site_facilities, 0, 6) as $fac):
                $facTitle = function_exists('wf_text') ? wf_text($fac, 'title', current_lang()) : ($fac['title'] ?? '');
                $facDesc  = function_exists('wf_text') ? wf_text($fac, 'description', current_lang()) : ($fac['description'] ?? '');
                $facIcon  = !empty($fac['icon']) ? (string) $fac['icon'] : 'fa-star';
            ?>
                <div class="pub-card pub-card-hover">
                    <div style="width:46px;height:46px;border-radius:12px;background:var(--pub-surface);color:var(--pub-primary);display:flex;align-items:center;justify-content:center;font-size:20px;margin-bottom:12px;">
                        <i class="fa-solid <?php echo htmlspecialchars($facIcon, ENT_QUOTES, 'UTF-8'); ?>"></i>
                    </div>
                    <h3 style="margin:0 0 6px;font-size:16px;font-weight:700;color:var(--pub-primary);"><?php echo htmlspecialchars($facTitle, ENT_QUOTES, 'UTF-8'); ?></h3>
                    <p style="margin:0;font-size:13.5px;color:var(--pub-muted);line-height:1.6;"><?php echo htmlspecialchars($facDesc, ENT_QUOTES, 'UTF-8'); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- Faculty Spotlight (Privacy-Enforced) -->
    <?php if ($show_teachers_home): ?>
    <section class="hm-sec" id="teachers">
        <div class="pub-section-head">
            <h2><?php echo t('page_teachers_title'); ?></h2>
            <a href="teachers.php" id="tdSeeAll" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
        </div>
        <?php
        $hm_td_opts = td_options_from_ws($ws, $site_teachers, ['limit' => 8]);
        echo td_filters($hm_td_opts);
        echo td_grids($site_teachers, $hm_td_opts);
        ?>
    </section>
    <?php endif; ?>

    <!-- Video Class Preview (only real active records, never fake placeholders) -->
    <?php if ($show_video_home && $site_videos): ?>
    <section class="hm-sec" id="videos">
        <div class="pub-section-head">
            <h2><?php echo t('page_videos_title'); ?></h2>
            <a href="videos.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
        </div>
        <div class="pub-grid-4">
            <?php foreach ($site_videos as $vid): ?>
                <div class="pub-card pub-card-hover">
                    <span class="pub-pill" style="margin-bottom:10px;"><?php echo htmlspecialchars($vid['class_name'] ?? t('video_lessons'), ENT_QUOTES, 'UTF-8'); ?></span>
                    <h3 style="font-size:15px;font-weight:700;margin:0 0 8px;color:var(--pub-primary);"><?php echo htmlspecialchars($vid['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                    <?php if (!empty($vid['subject_name'])): ?><div style="font-size:12.5px;color:var(--pub-muted);margin-bottom:12px;"><?php echo htmlspecialchars($vid['subject_name'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                    <a href="videos.php" class="pub-btn" style="padding:7px 14px;font-size:12.5px;"><i class="fa-solid fa-circle-play"></i> <?php echo t('video_lessons'); ?></a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

    <!-- News & Career Preview -->
    <?php if ($site_news || $site_careers): ?>
    <section class="hm-sec">
        <div class="pub-grid-2">
            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('recent_news'); ?></h2>
                    <a href="news.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
                </div>
                <?php if ($site_news): foreach ($site_news as $nw): ?>
                    <div class="hm-notice-row">
                        <div style="flex:1;">
                            <a href="news.php?id=<?php echo (int) $nw['id']; ?>" style="font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo htmlspecialchars($nw['title'], ENT_QUOTES, 'UTF-8'); ?></a>
                            <div style="font-size:12px;color:var(--pub-muted);margin-top:3px;"><?php echo site_bn_date((string)$nw['news_date']); ?></div>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <p style="color:var(--pub-muted);font-size:14px;"><?php echo t('page_news_sub'); ?></p>
                <?php endif; ?>
            </div>
            <div class="pub-card">
                <div class="pub-section-head">
                    <h2><?php echo t('career_notice'); ?></h2>
                    <a href="careers.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
                </div>
                <?php if ($site_careers): foreach ($site_careers as $cr): ?>
                    <div class="hm-notice-row">
                        <div style="flex:1;">
                            <a href="careers.php" style="font-weight:700;color:var(--pub-primary);text-decoration:none;"><?php echo htmlspecialchars($cr['position_title'], ENT_QUOTES, 'UTF-8'); ?></a>
                            <?php if (!empty($cr['deadline_date'])): ?><div style="font-size:12px;color:var(--pub-muted);margin-top:3px;"><?php echo t('deadline_label'); ?> <?php echo htmlspecialchars($cr['deadline_date'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; else: ?>
                    <p style="color:var(--pub-muted);font-size:14px;"><?php echo t('no_careers_found'); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Photo Gallery Preview -->
    <?php if ($show_gallery_home && $site_gallery): ?>
    <section class="hm-sec" id="gallery">
        <div class="pub-section-head">
            <h2><?php echo t('page_gallery_title'); ?></h2>
            <a href="gallery.php" class="pub-btn pub-btn-outline" style="padding:7px 14px;font-size:13px;"><?php echo t('view_all'); ?></a>
        </div>
        <div class="pub-grid-4">
            <?php foreach (array_slice($site_gallery, 0, 4) as $g): ?>
                <a href="gallery.php" class="pub-card pub-card-hover" style="padding:0;overflow:hidden;text-decoration:none;">
                    <img src="<?php echo htmlspecialchars($g['image_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($g['caption'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" style="width:100%;height:175px;object-fit:cover;display:block;">
                    <div style="padding:10px 14px;font-size:13px;font-weight:700;color:var(--pub-primary);"><?php echo htmlspecialchars($g['caption'] ?? '', ENT_QUOTES, 'UTF-8'); ?></div>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>
    <?php endif; ?>

    <?php require __DIR__ . '/site_footer.php'; ?>

    <script>
    (function(){
        var slides = document.querySelectorAll('#heroSlider .hm-slide');
        var dots = document.querySelectorAll('#hmHeroDots .hm-dot');
        if (slides.length > 1) {
            var cur = 0;
            function go(i) {
                slides[cur].classList.remove('active');
                if (dots[cur]) dots[cur].classList.remove('active');
                cur = (i + slides.length) % slides.length;
                slides[cur].classList.add('active');
                if (dots[cur]) dots[cur].classList.add('active');
            }
            dots.forEach(function(d){ d.addEventListener('click', function(){ go(parseInt(d.getAttribute('data-slide'), 10)); }); });
            setInterval(function(){ go(cur + 1); }, 5500);
        }
    })();
    </script>
</body>
</html>
