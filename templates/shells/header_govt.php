<?php
/**
 * templates/shells/header_govt.php
 * Govt Theme-1 — Full Multi-Page Bangladesh National Portal Header & Nav Shell
 * Ensures inner pages (teachers.php, staffs.php, notices.php, academic_result.php, etc.)
 * share the exact National Portal design as website_theme_govt1.php.
 */
$gt_custom_pal = !in_array($wtState['active_palette'] ?? 'default', ['default', 'forest_sage'], true);
$gt_logo_h     = max(44, min(100, (int) ($ws['logo_height'] ?? 72)));
$gt_logo_shape = $ws['logo_shape'] ?? 'auto';
$gt_logo_bg    = $ws['logo_bg'] ?? 'transparent';
$gt_crest_bg   = $gt_logo_bg === 'white' ? '#ffffff' : ($gt_logo_bg === 'soft' ? '#f8fafc' : 'transparent');
$gt_crest_pad  = $gt_logo_bg === 'transparent' ? '0' : '5px';
$gt_crest_bdr  = $gt_logo_bg === 'transparent' ? 'none' : '1px solid rgba(255,255,255,0.65)';
$gt_banner_bg  = !empty($inst['banner_path'])
    ? "linear-gradient(180deg, rgba(0,0,0,0.14) 0%, rgba(0,0,0,0.64) 100%), url('" . htmlspecialchars($inst['banner_path'], ENT_QUOTES, 'UTF-8') . "') center/cover no-repeat"
    : "linear-gradient(180deg, rgba(0,0,0,0.06) 0%, rgba(0,0,0,0.56) 100%), linear-gradient(120deg, #bcd9ea 0%, #9fc7de 18%, #7fae86 42%, #5c8f63 58%, #45785a 72%, #3a6659 100%)";
?>
<style>
:root {
    --gt-blue: <?php echo $gt_custom_pal ? 'var(--pub-primary)' : '#2196c9'; ?>;
    --gt-blue-dark: <?php echo $gt_custom_pal ? 'var(--pub-primary-dark)' : '#125d82'; ?>;
    --gt-maroon: <?php echo $gt_custom_pal ? 'var(--pub-primary)' : '#7a2418'; ?>;
    --gt-red-arrow: <?php echo $gt_custom_pal ? 'var(--pub-accent)' : '#d63b1f'; ?>;
}
.gt-wrap { max-width: 1160px; margin: 0 auto; position: relative; z-index: 1; }
.gt-topbar { background: var(--gt-blue-dark); color: #e6f4fa; font-size: 12.5px; padding: 6px 14px; }
.gt-topbar .gt-wrap { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; }
.gt-topbar a { color: #ffffff; font-weight: 600; text-decoration: none; }
.gt-topbar-links { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }

.gt-banner { position: relative; min-height: 185px; overflow: hidden; background: <?php echo $gt_banner_bg; ?>; }
.gt-banner-inner { max-width: 1160px; margin: 0 auto; min-height: 185px; padding: 16px; display: flex; align-items: center; gap: 18px; flex-wrap: wrap; }
.gt-crest-box {
    display: inline-flex; align-items: center; justify-content: center;
    background: <?php echo $gt_crest_bg; ?>; padding: <?php echo $gt_crest_pad; ?>; border: <?php echo $gt_crest_bdr; ?>;
}
.gt-banner-text { color: #ffffff; text-shadow: 0 2px 6px rgba(0,0,0,0.7); }
.gt-banner-text h1 { margin: 0 0 3px; font-size: clamp(20px, 2.5vw, 28px); font-weight: 800; }
.gt-banner-text p { margin: 0; font-size: 14px; font-weight: 500; opacity: 0.95; }

.gt-nav { background: #ffffff; border-bottom: 2px solid var(--gt-blue); position: sticky; top: 0; z-index: 1000; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
.gt-nav-list { list-style: none; display: flex; flex-wrap: wrap; margin: 0; padding: 0; }
.gt-nav-item { position: relative; border-right: 1px solid #dcdcdc; }
.gt-nav-item:last-child { border-right: none; }
.gt-nav-link { display: block; padding: 11px 13px; color: #222222; font-size: 13.5px; font-weight: 700; text-decoration: none; white-space: nowrap; }
.gt-nav-item:hover > .gt-nav-link, .gt-nav-link.active { background: #f0f9ff; color: var(--gt-blue-dark); }
.gt-submenu {
    list-style: none; margin: 0; padding: 0; display: none; position: absolute; top: 100%; left: 0;
    background: #ffffff; min-width: 220px; box-shadow: 0 8px 18px rgba(0,0,0,0.16); border: 1px solid #dcdcdc; z-index: 2050;
}
.gt-nav-item.has-dd:hover > .gt-submenu, .gt-nav-item.has-dd.open > .gt-submenu { display: block; }
.gt-submenu a { display: block; padding: 9px 14px; font-size: 13px; border-bottom: 1px solid #f1f5f9; color: #1a5fa8; text-decoration: none; font-weight: 600; }
.gt-submenu a:hover { background: #f5f9fc; }

.gt-mob-btn { display: none; background: var(--gt-blue-dark); color: #ffffff; border: none; padding: 8px 14px; font-size: 13.5px; font-weight: 700; cursor: pointer; margin: 6px 12px; border-radius: 4px; }
@media (max-width: 900px) {
    .gt-mob-btn { display: inline-flex; align-items: center; gap: 6px; }
    .gt-nav-list { display: none; flex-direction: column; }
    .gt-nav-list.is-open { display: flex; }
    .gt-nav-item { border-right: none; border-bottom: 1px solid #dcdcdc; }
    .gt-submenu { position: static; box-shadow: none; border: none; background: #f8fafc; }
    .gt-nav-item.has-dd:hover > .gt-submenu { display: none; }
    .gt-nav-item.has-dd.open > .gt-submenu { display: block; }
}

/* Govt Theme inner-page hero matches National Portal gbox style */
body.theme-govt .pub-page-hero {
    background: #ececec; color: #1e293b; border-bottom: 2px solid var(--gt-blue); padding: 22px 16px;
}
body.theme-govt .pub-page-hero::after { display: none; }
body.theme-govt .pub-page-hero h1 { color: var(--gt-maroon); font-size: 24px; }
body.theme-govt .pub-page-hero p { color: #475569; }
body.theme-govt .pub-breadcrumb, body.theme-govt .pub-breadcrumb a { color: #1a5fa8; }
</style>

<div class="gt-topbar" id="siteHeader">
    <div class="gt-wrap">
        <div>
            <?php echo t('eiin_label'); ?>: <strong><?php echo site_val($inst['eiin_no'] ?? '', '123456'); ?></strong><?php if (!empty($inst['emis_no'])): ?> &nbsp;|&nbsp; <?php echo t('emis_label'); ?>: <strong><?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?></strong><?php endif; ?>
            <?php if ($hdr_phone_link !== ''): ?>
                &nbsp;|&nbsp; <?php echo t('helpline_label'); ?> <a href="tel:<?php echo $hdr_phone_link; ?>"><?php echo $hdr_phone_text; ?></a>
            <?php endif; ?>
        </div>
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

<div class="gt-banner">
    <div class="gt-banner-inner">
        <a href="index.php" class="gt-crest-box">
            <img src="<?php echo $hdr_logo; ?>" alt="<?php echo $hdr_name; ?> Logo" class="site-logo" onerror="<?php echo $hdr_logo_fallback; ?>">
        </a>
        <div class="gt-banner-text">
            <h1><?php echo $hdr_name; ?></h1>
            <p><?php echo site_val($inst['slogan'] ?? '', t('govt_ministry_notice')); ?></p>
        </div>
    </div>
</div>

<nav class="gt-nav" aria-label="National Portal Navigation">
    <div class="gt-wrap">
        <button type="button" class="gt-mob-btn" id="gtMobBtn"><i class="fa-solid fa-bars"></i> মেনু / Menu</button>
        <ul class="gt-nav-list" id="gtNavList">
            <li class="gt-nav-item"><a href="index.php" class="gt-nav-link <?php echo $current_page === 'home' ? 'active' : ''; ?>"><?php echo t('nav_home'); ?></a></li>
            <li class="gt-nav-item has-dd">
                <a href="about.php" class="gt-nav-link <?php echo in_array($current_page, ['about', 'why_choose', 'messages', 'branches'], true) ? 'active' : ''; ?>"><?php echo t('nav_about'); ?> ▾</a>
                <ul class="gt-submenu">
                    <li><a href="about.php"><?php echo t('nav_about'); ?></a></li>
                    <li><a href="why_choose.php"><?php echo t('nav_why_choose'); ?></a></li>
                    <li><a href="messages.php"><?php echo t('nav_messages'); ?></a></li>
                    <li><a href="branches.php"><?php echo t('nav_branches'); ?></a></li>
                </ul>
            </li>
            <li class="gt-nav-item has-dd">
                <a href="academics.php" class="gt-nav-link <?php echo in_array($current_page, ['academics', 'events', 'videos'], true) ? 'active' : ''; ?>"><?php echo t('nav_academic'); ?> ▾</a>
                <ul class="gt-submenu">
                    <li><a href="academics.php"><?php echo t('nav_curriculum'); ?></a></li>
                    <li><a href="academics.php#downloads"><?php echo t('nav_syllabus_downloads'); ?></a></li>
                    <li><a href="events.php"><?php echo t('nav_events'); ?></a></li>
                    <li><a href="videos.php"><?php echo t('nav_video'); ?></a></li>
                </ul>
            </li>
            <li class="gt-nav-item"><a href="teachers.php" class="gt-nav-link <?php echo $current_page === 'teachers' ? 'active' : ''; ?>"><?php echo t('nav_only_teachers'); ?></a></li>
            <?php if (!empty($ws['show_type_staffs'])): ?>
                <li class="gt-nav-item"><a href="staffs.php" class="gt-nav-link <?php echo $current_page === 'staffs' ? 'active' : ''; ?>"><?php echo t('nav_only_staffs'); ?></a></li>
            <?php endif; ?>
            <?php if (!empty($ws['show_type_directors']) || !empty($ws['show_type_committee'])): ?>
                <li class="gt-nav-item"><a href="committee.php" class="gt-nav-link <?php echo $current_page === 'committee' ? 'active' : ''; ?>"><?php echo t('nav_committee'); ?></a></li>
            <?php endif; ?>
            <li class="gt-nav-item"><a href="notices.php" class="gt-nav-link <?php echo $current_page === 'notices' ? 'active' : ''; ?>"><?php echo t('nav_notice'); ?></a></li>
            <li class="gt-nav-item has-dd">
                <a href="academic_result.php" class="gt-nav-link <?php echo $hdr_is_result_pg ? 'active' : ''; ?>"><?php echo t('nav_result'); ?> ▾</a>
                <ul class="gt-submenu">
                    <li><a href="academic_result.php"><?php echo t('nav_result_academic'); ?></a></li>
                    <li><a href="result_statistics.php"><?php echo t('nav_result_stats'); ?></a></li>
                    <?php if ($hdr_board_results): foreach ($hdr_board_results as $br): $brSafe = erp_safe_url($br['result_link'], true); if (!$brSafe) continue; ?>
                        <li><a href="<?php echo htmlspecialchars($brSafe, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($br['title']); ?></a></li>
                    <?php endforeach; else: ?>
                        <li><a href="https://www.educationboardresults.gov.bd/" target="_blank" rel="noopener noreferrer"><?php echo t('nav_result_board'); ?></a></li>
                    <?php endif; ?>
                </ul>
            </li>
            <li class="gt-nav-item"><a href="gallery.php" class="gt-nav-link <?php echo $current_page === 'gallery' ? 'active' : ''; ?>"><?php echo t('nav_gallery'); ?></a></li>
            <?php if ($hdr_admission_on): ?>
                <li class="gt-nav-item"><a href="admission_form.php" class="gt-nav-link" style="color:#b91c1c;"><?php echo t('admission_apply_btn'); ?></a></li>
            <?php endif; ?>
            <li class="gt-nav-item"><a href="contact.php" class="gt-nav-link <?php echo $current_page === 'contact' ? 'active' : ''; ?>"><?php echo t('nav_contact'); ?></a></li>
        </ul>
    </div>
</nav>

<?php if ($hdr_breaking_news_position === 'above_hero' || $hdr_breaking_news_position === 'below_navbar'):
    site_render_breaking_news_bar($hdr_breaking_news);
endif; ?>

<script>
(function(){
    var b = document.getElementById('gtMobBtn'), l = document.getElementById('gtNavList');
    if (b && l) b.addEventListener('click', function(){ l.classList.toggle('is-open'); });
    document.querySelectorAll('.gt-nav-item.has-dd > .gt-nav-link').forEach(function(el){
        el.addEventListener('click', function(e){
            if (window.innerWidth <= 900) { e.preventDefault(); el.parentElement.classList.toggle('open'); }
        });
    });
})();
</script>
