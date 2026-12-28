<?php
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_templates.php';
require_once __DIR__ . '/config/website_downloads.php';
require_once __DIR__ . '/config/agency_credit.php';
wd_ensure_schema($pdo);
$ws = $ws ?? ws_get($pdo);
$wtState = $wtState ?? wt_resolve_state($pdo);
$gt_admission_on = sp_module_enabled('admission');
$gt_custom_pal = !in_array($wtState['active_palette'] ?? 'default', ['default', 'forest_sage'], true);

// website_theme_govt1.php - Website Module > Website Theme = "Govt Theme-1"
// index.php থেকে include হয়।
$gt_useful_links = $site_useful_links ?? [];

try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_breaking_news (
            id INT AUTO_INCREMENT PRIMARY KEY,
            news_text VARCHAR(500) NOT NULL,
            link VARCHAR(255) NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $gt_breaking_news = $pdo->query("SELECT news_text, link FROM website_breaking_news WHERE is_active = 1 ORDER BY sort_order ASC, id DESC")->fetchAll();
} catch (PDOException $e) {
    $gt_breaking_news = [];
}

try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_govt_documents (
            id INT AUTO_INCREMENT PRIMARY KEY,
            doc_type ENUM('APA','Suddhachar') NOT NULL DEFAULT 'APA',
            title VARCHAR(200) NOT NULL,
            doc_year VARCHAR(20) NULL,
            doc_link VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $gt_apa_docs = $pdo->query("SELECT title, doc_year, doc_link FROM website_govt_documents WHERE doc_type = 'APA' AND is_active = 1 ORDER BY sort_order ASC, id DESC")->fetchAll();
    $gt_suddhachar_docs = $pdo->query("SELECT title, doc_year, doc_link FROM website_govt_documents WHERE doc_type = 'Suddhachar' AND is_active = 1 ORDER BY sort_order ASC, id DESC")->fetchAll();
} catch (PDOException $e) {
    $gt_apa_docs = [];
    $gt_suddhachar_docs = [];
}

$gt_downloads = [];
try {
    $gt_downloads = $pdo->query("SELECT id, category, title, file_path, external_url, publish_date FROM website_downloads WHERE is_active = 1 ORDER BY sort_order ASC, id DESC LIMIT 8")->fetchAll();
} catch (PDOException $e) {
    $gt_downloads = [];
}

$gt_name   = site_val($inst['institute_name'] ?? '', 'Your School Name');
$gt_slogan = site_val($inst['slogan'] ?? '', '');
$gt_eiin   = site_val($inst['eiin_no'] ?? '', '123456');
$gt_phone  = site_val($inst['phone_number'] ?? '', '');

$gt_class_counts = [];
try {
    $gt_class_counts = $pdo->query(
        "SELECT ac.class_name, COUNT(s.id) AS total
         FROM academic_classes ac
         LEFT JOIN students s ON s.class_id = ac.id AND s.status = 'Active'
         WHERE ac.status = 'Active'
         GROUP BY ac.id, ac.class_name
         ORDER BY ac.rank ASC, ac.class_name ASC"
    )->fetchAll();
} catch (PDOException $e) {
    $gt_class_counts = [];
}

$gt_logo_h = max(44, min(100, (int) ($ws['logo_height'] ?? 76)));
$gt_logo_shape = $ws['logo_shape'] ?? 'auto';
$gt_logo_bg = $ws['logo_bg'] ?? 'transparent';
$gt_crest_bg = $gt_logo_bg === 'white' ? '#ffffff' : ($gt_logo_bg === 'soft' ? '#f8fafc' : 'transparent');
$gt_crest_pad = $gt_logo_bg === 'transparent' ? '0' : '5px';
$gt_crest_border = $gt_logo_bg === 'transparent' ? 'none' : '1px solid rgba(255,255,255,0.65)';
if ($gt_logo_shape === 'circle') {
    $gt_crest_css = "width:{$gt_logo_h}px;height:{$gt_logo_h}px;border-radius:50%;";
    $gt_img_css = "width:100%;height:100%;object-fit:cover;border-radius:50%;";
} elseif ($gt_logo_shape === 'square') {
    $gt_crest_css = "width:{$gt_logo_h}px;height:{$gt_logo_h}px;border-radius:6px;";
    $gt_img_css = "width:100%;height:100%;object-fit:contain;border-radius:4px;";
} elseif ($gt_logo_shape === 'rounded') {
    $gt_crest_css = "height:{$gt_logo_h}px;width:auto;max-width:" . ($gt_logo_h * 3) . "px;border-radius:10px;";
    $gt_img_css = "height:100%;width:auto;max-width:100%;object-fit:contain;border-radius:8px;";
} else {
    $gt_crest_css = "height:{$gt_logo_h}px;width:auto;max-width:" . ($gt_logo_h * 3) . "px;border-radius:0;";
    $gt_img_css = "height:100%;width:auto;max-width:100%;object-fit:contain;border-radius:0;";
}
$gt_banner_bg = !empty($inst['banner_path'])
    ? "linear-gradient(180deg, rgba(0,0,0,0.12) 0%, rgba(0,0,0,0.62) 100%), url('" . htmlspecialchars($inst['banner_path'], ENT_QUOTES, 'UTF-8') . "') center/cover no-repeat"
    : "linear-gradient(180deg, rgba(0,0,0,0.05) 0%, rgba(0,0,0,0.55) 100%), linear-gradient(120deg, #bcd9ea 0%, #9fc7de 18%, #7fae86 42%, #5c8f63 58%, #45785a 72%, #3a6659 100%)";
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo $gt_name; ?></title>
<?php if (!empty($inst['favicon_path'])):
    $gt_fav_ext = strtolower(pathinfo($inst['favicon_path'], PATHINFO_EXTENSION));
    $gt_fav_mime = $gt_fav_ext === 'png' ? 'image/png' : ($gt_fav_ext === 'svg' ? 'image/svg+xml' : 'image/x-icon');
    $gt_fav_ver = @filemtime(__DIR__ . '/' . $inst['favicon_path']) ?: time();
?>
<link rel="icon" type="<?php echo $gt_fav_mime; ?>" href="<?php echo htmlspecialchars($inst['favicon_path']); ?>?v=<?php echo $gt_fav_ver; ?>">
<?php endif; ?>
<link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;500;600;700&display=swap" rel="stylesheet">
<style><?php echo wt_palette_css_vars($wtState); ?></style>
<style>
  :root{
    --blue:<?php echo $gt_custom_pal ? 'var(--pub-primary)' : '#2196c9'; ?>;
    --blue-dark:<?php echo $gt_custom_pal ? 'var(--pub-primary-dark)' : '#1a7ba8'; ?>;
    --maroon:<?php echo $gt_custom_pal ? 'var(--pub-primary)' : '#7a2418'; ?>;
    --red-arrow:<?php echo $gt_custom_pal ? 'var(--pub-accent)' : '#d63b1f'; ?>;
    --link-blue:<?php echo $gt_custom_pal ? 'var(--pub-primary)' : '#1a5fa8'; ?>;
    --box-bg:<?php echo $gt_custom_pal ? 'var(--pub-surface)' : '#ececec'; ?>;
    --page-bg:#ffffff; --border:#dcdcdc; --text:#222; --muted:#555;
  }
  *{box-sizing:border-box;margin:0;padding:0;}
  body{font-family:'Hind Siliguri',sans-serif; color:var(--text); background:#fff; font-size:14px; line-height:1.6;}
  a{color:var(--link-blue); text-decoration:none;}
  a:hover{text-decoration:underline;}
  img{max-width:100%; display:block;}
  .wrap{max-width:1160px; margin:0 auto; position:relative; z-index:1;}

  .gt-topbar{background:<?php echo $gt_custom_pal ? 'var(--blue-dark)' : '#125d82'; ?>; color:#e6f4fa; font-size:12.5px; padding:6px 14px;}
  .gt-topbar .wrap{display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;}
  .gt-topbar a{color:#fff; font-weight:600;}
  .gt-topbar-links{display:flex; align-items:center; gap:12px; flex-wrap:wrap;}

  .banner{position:relative; min-height:220px; overflow:hidden; background:<?php echo $gt_banner_bg; ?>;}
  .banner-inner{max-width:1160px; margin:0 auto; min-height:220px; padding:18px 16px; display:flex; flex-direction:column; justify-content:space-between;}
  .banner-crest{display:inline-flex; align-items:center; justify-content:center; align-self:flex-start; background:<?php echo $gt_crest_bg; ?>; padding:<?php echo $gt_crest_pad; ?>; border:<?php echo $gt_crest_border; ?>; <?php echo $gt_crest_css; ?>}
  .banner-crest img{<?php echo $gt_img_css; ?>}
  .banner-crest-fallback{width:84px; height:84px; border-radius:6px; background:#3a8f3a; border:2px solid #fff; box-shadow:0 3px 10px rgba(0,0,0,0.35); display:flex; align-items:center; justify-content:center; color:#fff; font-size:1.8rem;}
  .banner-text{color:#fff; text-shadow:0 2px 6px rgba(0,0,0,0.7);}
  .banner-text h1{font-size:1.85rem; font-weight:700; margin-bottom:2px;}
  .banner-text p{font-size:.98rem; font-weight:500;}

  nav{background:#fff; border-bottom:1px solid var(--border); position:relative; z-index:30;}
  .nav-list{list-style:none; display:flex; flex-wrap:wrap; margin:0; padding:0;}
  .nav-item{position:relative; border-right:1px solid var(--border); white-space:nowrap;}
  .nav-item:last-child{border-right:none;}
  .nav-link{display:block; padding:12px 15px; color:#333; font-size:.9rem; font-weight:600; cursor:pointer; line-height:1.2; text-decoration:none;}
  .nav-item:hover > .nav-link{background:#f3f3f3; color:var(--blue-dark);}
  .submenu{list-style:none; margin:0; padding:0; display:none; position:absolute; top:100%; left:0; background:#fff; min-width:240px; box-shadow:0 8px 16px rgba(0,0,0,0.15); z-index:40; border:1px solid var(--border);}
  .nav-item.has-dropdown:hover .submenu, .nav-item.has-dropdown.open .submenu{display:block;}
  .submenu-link{display:block; padding:10px 15px; font-size:.86rem; border-bottom:1px solid #f0f0f0; color:var(--link-blue); text-decoration:none;}
  .submenu-item:last-child .submenu-link{border-bottom:none;}
  .submenu-link:hover{background:#f5f9fc;}

  .main-layout{display:grid; grid-template-columns:1fr 270px; gap:18px; padding:16px 12px 26px;}
  .gbox{background:var(--box-bg); border:1px solid #e0e0e0; padding:16px; margin-bottom:16px; border-radius:2px;}
  .gbox-head{display:flex; align-items:center; gap:12px; margin-bottom:12px;}
  .gbox-icon{width:42px; height:42px; border-radius:50%; background:var(--blue); color:#fff; display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:1.15rem;}
  .gbox h2{font-size:1.05rem; font-weight:700; color:#222;}
  .notice-list{list-style:none;}
  .notice-list li{padding:5px 0; font-size:.9rem; display:flex; gap:8px; align-items:flex-start;}
  .notice-list li::before{content:"›"; color:var(--red-arrow); font-weight:700; font-size:1rem; line-height:1.4;}
  .notice-list a{color:var(--link-blue);}
  .gbox-foot{display:flex; justify-content:flex-end; margin-top:10px;}
  .btn-all{background:#e2e2e2; border:1px solid #cfcfcf; padding:4px 12px; font-size:.82rem; border-radius:2px; cursor:pointer; color:#333; text-decoration:none; display:inline-block;}
  .btn-all:hover{background:#d4d4d4; text-decoration:none;}
  .gbox-flex{display:flex; gap:14px; align-items:flex-start;}
  .gbox-photo{width:170px; height:120px; border-radius:3px; overflow:hidden; border:1px solid #cfcfcf; flex-shrink:0; background:#dce8ef;}
  .gbox-title{font-size:1rem; font-weight:700; margin-bottom:6px;}

  .news-bar{background:#f2f2f2; border:1px solid #e1e1e1; padding:8px 12px; margin-bottom:16px; display:flex; align-items:center; justify-content:space-between; gap:10px;}
  .news-bar .label{font-weight:700; color:#222; white-space:nowrap;}
  .news-bar .news-text{flex-grow:1; color:#222; font-size:.9rem; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;}

  .dl-list{list-style:none;}
  .dl-list li{padding:7px 0; border-bottom:1px solid #dedede; font-size:.9rem; display:flex; justify-content:space-between; gap:8px;}
  .dl-list li:last-child{border-bottom:none;}
  .dl-list a{color:var(--link-blue);}

  .sbox{margin-bottom:16px; border:1px solid var(--border); background:#fff;}
  .sbox-head{background:var(--maroon); color:#fff; padding:9px 14px; font-weight:700; font-size:.95rem;}
  .sbox-body{background:#fff; padding:14px;}
  .ht-photo{width:110px; height:120px; margin:0 auto 10px; background:#dfe7ef; border-radius:2px; overflow:hidden; display:flex; align-items:center; justify-content:center; font-size:2.4rem;}
  .ht-name{text-align:center; color:var(--link-blue); font-weight:700; font-size:.95rem;}
  .side-list{list-style:none;}
  .side-list li{padding:6px 0; font-size:.88rem; display:flex; gap:6px;}
  .side-list li::before{content:"›"; color:var(--red-arrow); font-weight:700;}
  .side-list a.highlight{color:#cc2200; font-weight:700;}

  footer{border-top:2px solid var(--blue); padding:22px 12px; background:#f8fafc;}
  .footer-grid{display:flex; justify-content:space-between; gap:24px; flex-wrap:wrap; font-size:.86rem;}
  .footer-grid .col{flex:1; min-width:240px;}
  .footer-grid .col.right{text-align:right;}

  @media (max-width:900px){
    .main-layout{grid-template-columns:1fr;}
    .gbox-flex{flex-direction:column;}
    .footer-grid .col.right{text-align:left;}
    .nav-list{flex-direction:column;}
    .nav-item{border-right:none; border-bottom:1px solid var(--border);}
    .submenu{position:static; box-shadow:none; border:none; display:none;}
    .nav-item.has-dropdown:hover .submenu{display:none;}
    .nav-item.has-dropdown.open .submenu{display:block;}
    .banner-text h1{font-size:1.3rem;}
  }
</style>
</head>
<body>
<?php if (function_exists('erp_is_demo') && erp_is_demo() && is_file(__DIR__ . '/demo/banner.php')) require __DIR__ . '/demo/banner.php'; ?>

<div class="gt-topbar">
  <div class="wrap">
    <div><?php echo t('eiin_label'); ?>: <strong><?php echo $gt_eiin; ?></strong><?php if (!empty($inst['emis_no'])): ?> &nbsp;|&nbsp; <?php echo t('emis_label'); ?>: <strong><?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?></strong><?php endif; ?><?php if ($gt_phone): ?> &nbsp;|&nbsp; <?php echo t('helpline_label'); ?> <a href="tel:<?php echo $gt_phone; ?>"><?php echo $gt_phone; ?></a><?php endif; ?></div>
    <div class="gt-topbar-links">
      <a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>"><?php echo t('student_short'); ?> <?php echo t('login_label'); ?></a>
      <span>|</span>
      <a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>"><?php echo t('teacher_short'); ?></a>
      <span>|</span>
      <a href="admin/index.php"><?php echo t('admin_short'); ?></a>
      <span>|</span>
      <a href="<?php echo lang_switch_url('bn'); ?>" style="<?php echo current_lang() === 'bn' ? 'text-decoration:underline;' : 'opacity:.8;'; ?>">বাংলা</a>
      <a href="<?php echo lang_switch_url('en'); ?>" style="<?php echo current_lang() === 'en' ? 'text-decoration:underline;' : 'opacity:.8;'; ?>">English</a>
    </div>
  </div>
</div>

<div class="banner">
  <div class="banner-inner">
    <div>
      <?php if (!empty($inst['logo_path'])): ?>
        <div class="banner-crest"><img src="<?php echo htmlspecialchars($inst['logo_path']); ?>" alt="<?php echo $gt_name; ?> Logo"></div>
      <?php else: ?>
        <div class="banner-crest-fallback">🛡️</div>
      <?php endif; ?>
    </div>
    <div class="banner-text">
      <h1><?php echo $gt_name; ?></h1>
      <?php if ($gt_slogan): ?><p><?php echo $gt_slogan; ?></p><?php endif; ?>
    </div>
  </div>
</div>

<nav>
  <div class="wrap">
    <ul class="nav-list">
      <li class="nav-item"><a href="index.php" class="nav-link"><?php echo t('nav_home'); ?></a></li>
      <li class="nav-item has-dropdown">
        <a href="about.php" class="nav-link"><?php echo t('nav_about'); ?> ▾</a>
        <ul class="submenu">
          <li class="submenu-item"><a href="about.php" class="submenu-link"><?php echo t('nav_about'); ?></a></li>
          <li class="submenu-item"><a href="why_choose.php" class="submenu-link"><?php echo t('nav_why_choose'); ?></a></li>
          <li class="submenu-item"><a href="messages.php" class="submenu-link"><?php echo t('nav_messages'); ?></a></li>
          <li class="submenu-item"><a href="branches.php" class="submenu-link"><?php echo t('nav_branches'); ?></a></li>
        </ul>
      </li>
      <li class="nav-item has-dropdown">
        <a href="academics.php" class="nav-link"><?php echo t('nav_academics'); ?> ▾</a>
        <ul class="submenu">
          <li class="submenu-item"><a href="academics.php" class="submenu-link"><?php echo t('nav_curriculum'); ?></a></li>
          <li class="submenu-item"><a href="academics.php#downloads" class="submenu-link"><?php echo t('nav_syllabus_downloads'); ?></a></li>
          <li class="submenu-item"><a href="events.php" class="submenu-link"><?php echo t('nav_events'); ?></a></li>
          <li class="submenu-item"><a href="videos.php" class="submenu-link"><?php echo t('nav_video'); ?></a></li>
        </ul>
      </li>
      <li class="nav-item"><a href="teachers.php" class="nav-link"><?php echo t('nav_only_teachers'); ?></a></li>
      <?php if (!empty($ws['show_type_staffs'])): ?>
      <li class="nav-item"><a href="staffs.php" class="nav-link"><?php echo t('nav_only_staffs'); ?></a></li>
      <?php endif; ?>
      <?php if (!empty($ws['show_type_directors']) || !empty($ws['show_type_committee'])): ?>
      <li class="nav-item"><a href="committee.php" class="nav-link"><?php echo t('nav_committee'); ?></a></li>
      <?php endif; ?>
      <li class="nav-item"><a href="notices.php" class="nav-link"><?php echo t('nav_notice'); ?></a></li>
      <li class="nav-item has-dropdown">
        <a href="academic_result.php" class="nav-link"><?php echo t('nav_result'); ?> ▾</a>
        <ul class="submenu">
          <li class="submenu-item"><a href="academic_result.php" class="submenu-link"><?php echo t('nav_result_academic'); ?></a></li>
          <li class="submenu-item"><a href="result_statistics.php" class="submenu-link"><?php echo t('nav_result_stats'); ?></a></li>
          <li class="submenu-item"><a href="https://www.educationboardresults.gov.bd/" target="_blank" rel="noopener noreferrer" class="submenu-link"><?php echo t('nav_result_board'); ?></a></li>
        </ul>
      </li>
      <li class="nav-item"><a href="news.php" class="nav-link"><?php echo t('nav_news'); ?></a></li>
      <li class="nav-item"><a href="gallery.php" class="nav-link"><?php echo t('nav_gallery'); ?></a></li>
      <li class="nav-item"><a href="careers.php" class="nav-link"><?php echo t('nav_career'); ?></a></li>
      <?php if ($gt_admission_on): ?>
      <li class="nav-item"><a href="admission_form.php" class="nav-link" style="color:#b91c1c;"><?php echo t('admission_apply_btn'); ?></a></li>
      <?php endif; ?>
      <li class="nav-item"><a href="contact.php" class="nav-link"><?php echo t('nav_contact'); ?></a></li>
    </ul>
  </div>
</nav>

<div class="wrap main-layout">
  <div>
    <?php $gt_latest_photo = $site_gallery[0] ?? null; ?>
    <div class="gbox">
      <div class="gbox-flex">
        <div class="gbox-photo">
          <?php if ($gt_latest_photo && !empty($gt_latest_photo['image_path'])): ?>
            <img src="<?php echo htmlspecialchars($gt_latest_photo['image_path']); ?>" alt="<?php echo htmlspecialchars($gt_latest_photo['caption'] ?? ''); ?>" style="width:100%;height:100%;object-fit:cover;">
          <?php endif; ?>
        </div>
        <div style="flex-grow:1;">
          <div class="gbox-title"><?php echo $gt_latest_photo ? htmlspecialchars($gt_latest_photo['caption'] ?? t('page_gallery_title')) : t('page_gallery_title'); ?></div>
          <a href="gallery.php" class="gbox-link"><?php echo t('page_gallery_title'); ?></a>
        </div>
      </div>
      <div class="gbox-foot"><a href="gallery.php" class="btn-all"><?php echo t('view_all'); ?></a></div>
    </div>

    <?php if ($show_notices_home): ?>
    <div class="gbox">
      <div class="gbox-head">
        <div class="gbox-icon">📝</div>
        <h2><?php echo t('latest_notices_heading'); ?></h2>
      </div>
      <ul class="notice-list">
        <?php if ($site_notices): foreach ($site_notices as $n): ?>
          <li><a href="notice_view.php?id=<?php echo (int) $n['id']; ?>"><?php echo htmlspecialchars($n['title']); ?><?php if (!empty($n['branch_short_name'])): ?> <span style="font-size:11px;padding:1px 6px;border-radius:8px;background:#eef2ff;color:#3730a3;"><?php echo htmlspecialchars($n['branch_short_name']); ?></span><?php endif; ?></a></li>
        <?php endforeach; else: ?>
          <li><?php echo t('no_notice_found'); ?></li>
        <?php endif; ?>
      </ul>
      <div class="gbox-foot"><a href="notices.php" class="btn-all"><?php echo t('view_all'); ?></a></div>
    </div>
    <?php endif; ?>

    <?php if ($gt_breaking_news && ($ws['breaking_news_position'] ?? 'above_hero') !== 'hidden'): ?>
    <div class="news-bar">
      <span class="label"><?php echo t('breaking_news_label'); ?></span>
      <span class="news-text"><?php echo implode('    •    ', array_map(fn($n) => htmlspecialchars($n['news_text']), $gt_breaking_news)); ?></span>
      <a href="news.php" class="btn-all"><?php echo t('view_all'); ?></a>
    </div>
    <?php endif; ?>

    <div class="gbox" id="downloads">
      <div class="gbox-head">
        <div class="gbox-icon">⬇️</div>
        <h2><?php echo t('downloads_heading'); ?></h2>
      </div>
      <ul class="dl-list">
        <?php if ($gt_downloads): foreach ($gt_downloads as $dl):
          $dlHref = !empty($dl['file_path']) ? $dl['file_path'] : erp_safe_url((string) ($dl['external_url'] ?? ''), true);
          if (!$dlHref) continue;
        ?>
          <li>
            <a href="<?php echo htmlspecialchars($dlHref, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer">[<?php echo htmlspecialchars($dl['category']); ?>] <?php echo htmlspecialchars($dl['title']); ?></a>
            <?php if (!empty($dl['publish_date'])): ?><span style="font-size:12px;color:var(--muted);"><?php echo htmlspecialchars($dl['publish_date']); ?></span><?php endif; ?>
          </li>
        <?php endforeach; endif; ?>
        <?php if ($site_board_results): foreach ($site_board_results as $br):
          $brUrl = erp_safe_url($br['result_link'], true);
          if (!$brUrl) continue;
        ?>
          <li><a href="<?php echo htmlspecialchars($brUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($br['title']); ?> (<?php echo htmlspecialchars($br['exam_year']); ?>)</a></li>
        <?php endforeach; endif; ?>
        <?php if (!$gt_downloads && !$site_board_results): ?>
          <li><?php echo t('no_downloads_found'); ?></li>
        <?php endif; ?>
      </ul>
      <div class="gbox-foot"><a href="academics.php#downloads" class="btn-all"><?php echo t('view_all'); ?></a></div>
    </div>

    <div class="gbox" id="about">
      <div class="gbox-head">
        <div class="gbox-icon">🏫</div>
        <h2><?php echo t('nav_about'); ?></h2>
      </div>
      <?php if ($site_about_content): foreach (array_slice($site_about_content, 0, 2) as $aci => $ac): ?>
        <div style="<?php echo $aci > 0 ? 'margin-top:12px;padding-top:12px;border-top:1px solid #ddd;' : ''; ?>">
          <div style="font-weight:700;color:#1a4f7a;margin-bottom:4px;font-size:.95rem;"><?php echo htmlspecialchars($ac['title']); ?></div>
          <div style="font-size:.88rem;color:var(--text);"><?php echo nl2br(htmlspecialchars(mb_strimwidth(strip_tags((string)$ac['content']), 0, 320, '...'))); ?></div>
        </div>
      <?php endforeach; else: ?>
        <p style="font-size:.88rem;color:var(--muted);"><?php echo !empty($inst['short_description']) ? nl2br(htmlspecialchars($inst['short_description'])) : t('about_default_text'); ?></p>
      <?php endif; ?>
      <div class="gbox-foot"><a href="about.php" class="btn-all"><?php echo t('read_more'); ?></a></div>
    </div>

    <?php if ($show_teachers_home): ?>
    <div class="gbox" id="staff">
      <div class="gbox-head">
        <div class="gbox-icon">👥</div>
        <h2><?php echo t('page_teachers_title'); ?></h2>
      </div>
      <?php if ($site_teachers): ?>
        <ul class="notice-list">
          <?php foreach (array_slice($site_teachers, 0, 10) as $t):
            $parts = [];
            if (!empty($ws['show_emp_name']) && !empty($t['name'])) $parts[] = htmlspecialchars($t['name']);
            if (!empty($ws['show_emp_designation']) && !empty($t['designation_title'])) $parts[] = htmlspecialchars($t['designation_title']);
            if (!empty($ws['show_emp_department']) && !empty($t['major_subject'])) $parts[] = htmlspecialchars($t['major_subject']);
            if (!empty($ws['show_emp_mobile']) && !empty($t['mobile'])) $parts[] = htmlspecialchars($t['mobile']);
            if (!empty($ws['show_emp_email']) && !empty($t['email'])) $parts[] = htmlspecialchars($t['email']);
          ?>
            <li><?php echo $parts ? implode(' — ', $parts) : htmlspecialchars(td_role_label((string) ($t['type'] ?? 'Teachers'))); ?></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <p style="font-size:.88rem;color:var(--muted);"><?php echo t('no_teacher_staff'); ?></p>
      <?php endif; ?>
      <div class="gbox-foot"><a href="teachers.php" class="btn-all"><?php echo t('view_all'); ?></a></div>
    </div>
    <?php endif; ?>

    <div class="gbox" id="students">
      <div class="gbox-head">
        <div class="gbox-icon">🎓</div>
        <h2><?php echo t('students_label'); ?> (<?php echo (int) $student_count; ?>)</h2>
      </div>
      <?php if ($gt_class_counts): ?>
        <table style="width:100%;font-size:.88rem;border-collapse:collapse;">
          <thead><tr style="border-bottom:1px solid #ccc;"><th style="text-align:left;padding:5px 0;"><?php echo t('af_class'); ?></th><th style="text-align:right;padding:5px 0;"><?php echo t('students_label'); ?></th></tr></thead>
          <tbody>
            <?php foreach ($gt_class_counts as $cc): ?>
              <tr style="border-bottom:1px solid #eee;">
                <td style="padding:5px 0;"><?php echo htmlspecialchars($cc['class_name']); ?></td>
                <td style="padding:5px 0;text-align:right;font-weight:600;"><?php echo (int) $cc['total']; ?></td>
              </tr>
            <?php endforeach; ?>
            <tr><td style="padding:8px 0;font-weight:700;">মোট / Total</td><td style="padding:8px 0;text-align:right;font-weight:700;"><?php echo (int) $student_count; ?></td></tr>
          </tbody>
        </table>
      <?php else: ?>
        <p style="font-size:.88rem;color:var(--muted);"><?php echo t('students_label'); ?>: <?php echo (int) $student_count; ?></p>
      <?php endif; ?>
    </div>

    <?php if ($gt_apa_docs): ?>
    <div class="gbox" id="apa">
      <div class="gbox-head">
        <div class="gbox-icon">📄</div>
        <h2>এপিএ (APA)</h2>
      </div>
      <ul class="dl-list">
        <?php foreach ($gt_apa_docs as $ad): $au = erp_safe_url($ad['doc_link'], true); if (!$au) continue; ?>
          <li><a href="<?php echo htmlspecialchars($au, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($ad['title']); ?><?php if (!empty($ad['doc_year'])): ?> (<?php echo htmlspecialchars($ad['doc_year']); ?>)<?php endif; ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>

    <?php if ($gt_suddhachar_docs): ?>
    <div class="gbox" id="suddhachar">
      <div class="gbox-head">
        <div class="gbox-icon">📄</div>
        <h2>শুদ্ধাচার কৌশল</h2>
      </div>
      <ul class="dl-list">
        <?php foreach ($gt_suddhachar_docs as $sd): $su = erp_safe_url($sd['doc_link'], true); if (!$su) continue; ?>
          <li><a href="<?php echo htmlspecialchars($su, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($sd['title']); ?><?php if (!empty($sd['doc_year'])): ?> (<?php echo htmlspecialchars($sd['doc_year']); ?>)<?php endif; ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>

  <div>
    <?php if ($site_messages): foreach ($site_messages as $gt_msg): ?>
    <div class="sbox">
      <div class="sbox-head"><?php echo htmlspecialchars($gt_msg['designation']); ?></div>
      <div class="sbox-body">
        <div class="ht-photo">
          <?php $gtAv = av_resolve_photo($gt_msg, $ws, true); ?>
          <img src="<?php echo htmlspecialchars($gtAv['src'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars($gt_msg['name']); ?>" style="width:100%;height:100%;object-fit:cover;" onerror="this.onerror=null;this.src='<?php echo htmlspecialchars($gtAv['fallback'], ENT_QUOTES, 'UTF-8'); ?>';">
        </div>
        <div class="ht-name"><?php echo htmlspecialchars($gt_msg['name']); ?></div>
        <?php if (!empty($gt_msg['message'])): ?>
          <p style="font-size:.8rem;color:var(--muted);margin-top:8px;text-align:center;"><?php echo nl2br(htmlspecialchars(hm_excerpt($gt_msg['message'], 140))); ?></p>
        <?php endif; ?>
        <div style="text-align:center;margin-top:8px;"><a href="message_view.php?id=<?php echo (int) $gt_msg['id']; ?>" class="btn-all"><?php echo t('read_more'); ?> ➔</a></div>
      </div>
    </div>
    <?php endforeach; ?>
    <div style="text-align:center;margin-bottom:14px;"><a href="messages.php" class="btn-all"><?php echo t('all_messages'); ?> ➔</a></div>
    <?php endif; ?>

    <div class="sbox">
      <div class="sbox-head">অভ্যন্তরীণ ই-সেবা</div>
      <div class="sbox-body">
        <ul class="side-list">
          <li><a href="academic_result.php"><?php echo t('nav_result_academic'); ?></a></li>
          <li><a href="result_statistics.php"><?php echo t('nav_result_stats'); ?></a></li>
          <li><a href="academics.php"><?php echo t('nav_syllabus_downloads'); ?></a></li>
          <li><a href="contact.php"><?php echo t('nav_contact'); ?></a></li>
          <?php if ($gt_admission_on): ?>
          <li><a href="admission_form.php" class="highlight"><?php echo t('admission_apply_btn'); ?></a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>

    <div class="sbox">
      <div class="sbox-head"><?php echo t('edu_links_title'); ?></div>
      <div class="sbox-body">
        <ul class="side-list">
          <?php if ($gt_useful_links): foreach ($gt_useful_links as $l): $lu = erp_safe_url($l['url'], true); if (!$lu) continue; ?>
            <li><a href="<?php echo htmlspecialchars($lu, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($l['title']); ?></a></li>
          <?php endforeach; else: ?>
            <li><a href="https://moedu.gov.bd/" target="_blank" rel="noopener noreferrer"><?php echo t('ministry_of_edu'); ?></a></li>
            <li><a href="https://dshe.gov.bd/" target="_blank" rel="noopener noreferrer"><?php echo t('dshe_link'); ?></a></li>
            <li><a href="https://nctb.gov.bd/" target="_blank" rel="noopener noreferrer"><?php echo t('nctb_link'); ?></a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>

    <div class="sbox">
      <div class="sbox-head"><?php echo t('portals_label'); ?></div>
      <div class="sbox-body">
        <ul class="side-list">
          <li><a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>"><?php echo t('login_student'); ?></a></li>
          <li><a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>"><?php echo t('login_teacher'); ?></a></li>
          <li><a href="admin/index.php"><?php echo t('login_admin'); ?></a></li>
        </ul>
      </div>
    </div>
  </div>
</div>

<footer id="contact" class="gt-site-footer">
  <div class="wrap footer-grid">
    <div class="col">
      <strong><?php echo t('address_heading'); ?>:</strong>
      <p><?php echo site_val($inst['address'] ?? '', t('default_address')); ?></p>
      <?php if ($gt_phone): ?><p><?php echo t('helpline_colon'); ?> <?php echo $gt_phone; ?></p><?php endif; ?>
      <?php if (!empty($inst['email'])): ?><p><?php echo t('email_colon'); ?> <a href="mailto:<?php echo htmlspecialchars($inst['email']); ?>"><?php echo site_val($inst['email']); ?></a></p><?php endif; ?>
    </div>
    <div class="col right">
      <strong><?php echo $gt_name; ?></strong>
      <p><?php echo t('all_rights_reserved'); ?> © <?php echo date('Y'); ?> | <a href="branches.php"><?php echo t('nav_branches'); ?></a> | <a href="contact.php"><?php echo t('nav_contact'); ?></a></p>
      <div style="margin-top:8px;"><?php echo erp_render_agency_footer_credit('light'); ?></div>
    </div>
  </div>
</footer>

<script>
  document.querySelectorAll('.nav-item.has-dropdown > .nav-link').forEach(function(el){
    el.addEventListener('click', function(e){
      if(window.innerWidth <= 900){
        e.preventDefault();
        this.parentElement.classList.toggle('open');
      }
    });
  });
</script>
</body>
</html>
