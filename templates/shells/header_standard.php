<?php
/**
 * templates/shells/header_standard.php
 * Standard — Polytechnic & Heritage College Full Website Shell
 * Features: Institutional top strip (EIIN + Founded + Portals + Lang),
 * Grand Crest Banner, Deep-Primary Mega-Navbar with SEPARATE Teachers / Staffs / Committee,
 * and Structured Heritage Page Hero overrides.
 */
$std_founded_yr = trim((string) ($ws['founded_year'] ?? ''));
$std_show_staffs = !empty($ws['show_type_staffs']);
$std_show_comm   = !empty($ws['show_type_directors']) || !empty($ws['show_type_committee']);
?>
<style>
/* Standard / Polytechnic Heritage Shell */
.std-site-header { background: #ffffff; position: relative; z-index: 1005; box-shadow: 0 4px 18px rgba(15,23,42,0.06); }
.std-top-strip {
    background: #0f172a; color: #e2e8f0; padding: 7px 5%; font-size: 13px;
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
    border-bottom: 2px solid var(--pub-accent);
}
.std-top-strip-left, .std-top-strip-right { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
.std-top-strip a { color: #f8fafc; text-decoration: none; font-weight: 600; transition: color 0.2s; }
.std-top-strip a:hover { color: var(--pub-accent); }
.std-lang-pills { display: inline-flex; background: rgba(255,255,255,0.1); border-radius: 6px; padding: 2px; gap: 2px; }
.std-lang-pills a { padding: 3px 9px; border-radius: 4px; font-size: 12px; color: #cbd5e1; }
.std-lang-pills a.active { background: var(--pub-accent); color: var(--pub-on-accent); font-weight: 700; }

.std-crest-banner {
    padding: 16px 5%; background: linear-gradient(180deg, #ffffff 0%, var(--pub-surface, #f8fafc) 100%);
    display: flex; justify-content: space-between; align-items: center; gap: 18px; flex-wrap: wrap;
    border-bottom: 1px solid #e2e8f0;
}
.std-brand-lockup { display: flex; align-items: center; gap: 16px; text-decoration: none; min-width: 0; }
.std-brand-titles h1 { margin: 0; font-size: clamp(19px, 2.2vw, 26px); font-weight: 800; color: var(--pub-primary); line-height: 1.2; letter-spacing: -0.2px; }
.std-brand-titles p { margin: 3px 0 0; font-size: 13.5px; color: #475569; font-weight: 600; }
.std-banner-img { height: 74px; width: auto; max-width: 100%; object-fit: contain; }
.std-hdr-actions { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
.std-btn-apply {
    background: var(--pub-accent); color: var(--pub-on-accent); padding: 10px 18px; border-radius: 6px;
    text-decoration: none; font-weight: 800; font-size: 13.5px; display: inline-flex; align-items: center; gap: 8px;
}
.std-portal-dd { position: relative; }
.std-portal-btn {
    background: var(--pub-primary); color: var(--pub-on-primary); border: none; padding: 10px 18px;
    border-radius: 6px; font-weight: 700; font-size: 13.5px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; font-family: inherit;
}
.std-dd-panel {
    display: none; position: absolute; right: 0; top: 100%; margin-top: 4px; min-width: 195px;
    background: #ffffff; border: 1px solid #cbd5e1; border-radius: 8px; box-shadow: 0 12px 28px rgba(15,23,42,0.16); z-index: 2100; overflow: hidden;
}
.std-dd-panel a {
    display: block; padding: 10px 14px; color: #1e293b; text-decoration: none; font-size: 13.5px; font-weight: 600;
    border-bottom: 1px solid #f1f5f9;
}
.std-dd-panel a:last-child { border-bottom: none; }
.std-dd-panel a:hover, .std-dd-panel a.active { background: var(--pub-surface); color: var(--pub-primary); }
.std-portal-dd.open .std-dd-panel, .std-nav-dd.open .std-dd-panel { display: block; }
@media (hover: hover) and (min-width: 992px) {
    .std-portal-dd:hover .std-dd-panel, .std-nav-dd:hover .std-dd-panel { display: block; }
}

.std-mega-nav {
    background: var(--pub-primary); color: var(--pub-on-primary); padding: 0 5%;
    position: sticky; top: 0; z-index: 1000; border-bottom: 3px solid var(--pub-primary-dark);
}
.std-nav-list {
    list-style: none; margin: 0; padding: 0; display: flex; flex-wrap: wrap; align-items: stretch; gap: 2px;
}
.std-nav-list > li { position: relative; }
.std-nav-list > li > a {
    display: flex; align-items: center; gap: 6px; padding: 13px 14px; color: var(--pub-on-primary);
    text-decoration: none; font-size: 14px; font-weight: 700; white-space: nowrap; transition: background 0.18s;
}
.std-nav-list > li > a:hover, .std-nav-list > li > a.active {
    background: var(--pub-primary-dark); color: #ffffff; box-shadow: inset 0 -3px 0 var(--pub-accent);
}
.std-nav-dd .std-dd-panel { left: 0; right: auto; min-width: 220px; margin-top: 0; border-radius: 0 0 8px 8px; }

.std-mob-toggle {
    display: none; background: var(--pub-primary); color: var(--pub-on-primary); border: none; border-radius: 8px;
    width: 42px; height: 42px; font-size: 18px; cursor: pointer; align-items: center; justify-content: center;
}
@media (max-width: 991.98px) {
    .std-top-strip { padding: 6px 14px; font-size: 12px; }
    .std-crest-banner { padding: 10px 14px; }
    .std-hdr-actions { display: none; }
    .std-mob-toggle { display: inline-flex; }
    .std-mega-nav { display: none; position: static; padding: 10px 14px; }
    .std-mega-nav.is-open { display: block; }
    .std-nav-list { flex-direction: column; }
    .std-nav-list > li > a { padding: 10px 12px; border-bottom: 1px solid rgba(255,255,255,0.1); }
    .std-nav-dd .std-dd-panel { position: static; box-shadow: none; background: rgba(0,0,0,0.16); border: none; }
    .std-nav-dd .std-dd-panel a { color: #f8fafc; border-color: rgba(255,255,255,0.08); padding-left: 24px; }
}

/* Inner-page hero distinction for Standard / Polytechnic */
body.theme-standard .pub-page-hero {
    background: linear-gradient(125deg, #0f172a 0%, var(--pub-primary-dark) 50%, var(--pub-primary) 100%);
    padding: 30px 20px; border-bottom: 4px solid var(--pub-accent); text-align: left;
}
body.theme-standard .pub-page-hero h1 { font-size: clamp(22px, 2.8vw, 31px); letter-spacing: -0.2px; }
</style>

<header class="std-site-header" id="siteHeader">
    <div class="std-top-strip">
        <div class="std-top-strip-left">
            <span><i class="fa-solid fa-landmark" style="color:var(--pub-accent);"></i> <?php echo t('eiin_label'); ?>: <strong><?php echo site_val($inst['eiin_no'] ?? '', '123456'); ?></strong></span>
            <?php if (!empty($inst['emis_no'])): ?>
                <span><i class="fa-solid fa-id-card" style="color:var(--pub-accent);"></i> <?php echo t('emis_label'); ?>: <strong><?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?></strong></span>
            <?php endif; ?>
            <?php if ($std_founded_yr !== ''): ?>
                <span><i class="fa-solid fa-award" style="color:var(--pub-accent);"></i> <?php echo t('founded_lbl'); ?>: <strong><?php echo htmlspecialchars($std_founded_yr, ENT_QUOTES, 'UTF-8'); ?></strong></span>
            <?php endif; ?>
            <?php if ($hdr_phone_link !== ''): ?>
                <a href="tel:<?php echo $hdr_phone_link; ?>"><i class="fa-solid fa-phone"></i> <?php echo $hdr_phone_text; ?></a>
            <?php endif; ?>
        </div>
        <div class="std-top-strip-right">
            <a href="<?php echo htmlspecialchars($hdr_eiin_portal, ENT_QUOTES, 'UTF-8'); ?>"><i class="fa-solid fa-circle-info"></i> <?php echo t('eiin_portal'); ?></a>
            <div class="std-lang-pills">
                <a href="<?php echo lang_switch_url('bn'); ?>" class="<?php echo current_lang() === 'bn' ? 'active' : ''; ?>">বাংলা</a>
                <a href="<?php echo lang_switch_url('en'); ?>" class="<?php echo current_lang() === 'en' ? 'active' : ''; ?>">EN</a>
            </div>
        </div>
    </div>

    <div class="std-crest-banner">
        <a href="index.php" class="std-brand-lockup">
            <?php if (!empty($inst['banner_path'])): ?>
                <img src="<?php echo htmlspecialchars($inst['banner_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $hdr_name; ?>" class="std-banner-img">
            <?php else: ?>
                <img src="<?php echo $hdr_logo; ?>" alt="<?php echo $hdr_name; ?> Logo" class="site-logo" onerror="<?php echo $hdr_logo_fallback; ?>">
                <div class="std-brand-titles">
                    <h1><?php echo $hdr_name; ?></h1>
                    <p><?php echo site_val($inst['slogan'] ?? '', 'Heritage & Technical Education'); ?></p>
                </div>
            <?php endif; ?>
        </a>
        <div class="std-hdr-actions">
            <?php if ($hdr_admission_on): ?>
                <a href="admission_form.php" class="std-btn-apply"><i class="fa-solid fa-file-signature"></i> <?php echo t('admission_apply_btn'); ?></a>
            <?php endif; ?>
            <div class="std-portal-dd">
                <button type="button" class="std-portal-btn" aria-haspopup="true" aria-expanded="false">
                    <i class="fa-solid fa-right-to-bracket"></i> <?php echo t('login_label'); ?> <i class="fa-solid fa-chevron-down" style="font-size:11px;"></i>
                </button>
                <div class="std-dd-panel">
                    <?php foreach ($hdr_login_links as $ll): ?>
                        <a href="<?php echo $ll['href']; ?>"><i class="fa-solid <?php echo $ll['icon']; ?> me-2"></i> <?php echo $ll['label']; ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <button type="button" class="std-mob-toggle" id="stdNavToggle" aria-label="Menu" aria-expanded="false">
            <i class="fa-solid fa-bars"></i>
        </button>
    </div>
</header>

<nav class="std-mega-nav" id="stdSiteNav" aria-label="Polytechnic Navigation">
    <ul class="std-nav-list">
        <li><a href="index.php" class="<?php echo $current_page === 'home' ? 'active' : ''; ?>"><i class="fa-solid fa-house"></i> <?php echo t('nav_home'); ?></a></li>
        <li class="std-nav-dd">
            <a href="about.php" class="<?php echo in_array($current_page, ['about', 'why_choose', 'messages', 'branches'], true) ? 'active' : ''; ?>"><?php echo t('nav_about'); ?> <i class="fa-solid fa-caret-down"></i></a>
            <div class="std-dd-panel">
                <a href="about.php"><?php echo t('nav_about'); ?></a>
                <a href="why_choose.php"><?php echo t('nav_why_choose'); ?></a>
                <a href="messages.php"><?php echo t('nav_messages'); ?></a>
                <a href="branches.php"><?php echo t('nav_branches'); ?></a>
            </div>
        </li>
        <li><a href="teachers.php" class="<?php echo $current_page === 'teachers' ? 'active' : ''; ?>"><?php echo t('nav_only_teachers'); ?></a></li>
        <?php if ($std_show_staffs): ?>
            <li><a href="staffs.php" class="<?php echo $current_page === 'staffs' ? 'active' : ''; ?>"><?php echo t('nav_only_staffs'); ?></a></li>
        <?php endif; ?>
        <?php if ($std_show_comm): ?>
            <li><a href="committee.php" class="<?php echo $current_page === 'committee' ? 'active' : ''; ?>"><?php echo t('nav_committee'); ?></a></li>
        <?php endif; ?>
        <li class="std-nav-dd">
            <a href="academics.php" class="<?php echo in_array($current_page, ['academics', 'events'], true) ? 'active' : ''; ?>"><?php echo t('nav_academic'); ?> <i class="fa-solid fa-caret-down"></i></a>
            <div class="std-dd-panel">
                <a href="academics.php"><?php echo t('nav_curriculum'); ?></a>
                <a href="academics.php#downloads"><?php echo t('nav_syllabus_downloads'); ?></a>
                <a href="events.php"><?php echo t('nav_events'); ?></a>
            </div>
        </li>
        <li class="std-nav-dd">
            <a href="academic_result.php" class="<?php echo $hdr_is_result_pg ? 'active' : ''; ?>"><?php echo t('nav_result'); ?> <i class="fa-solid fa-caret-down"></i></a>
            <div class="std-dd-panel">
                <a href="academic_result.php"><?php echo t('nav_result_academic'); ?></a>
                <a href="result_statistics.php"><?php echo t('nav_result_stats'); ?></a>
                <?php foreach ($hdr_board_results as $br): $brSafe = erp_safe_url($br['result_link'], true); if (!$brSafe) continue; ?>
                    <a href="<?php echo htmlspecialchars($brSafe, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><?php echo htmlspecialchars($br['title']); ?></a>
                <?php endforeach; ?>
            </div>
        </li>
        <li><a href="notices.php" class="<?php echo $current_page === 'notices' ? 'active' : ''; ?>"><?php echo t('nav_notice'); ?></a></li>
        <li><a href="gallery.php" class="<?php echo $current_page === 'gallery' ? 'active' : ''; ?>"><?php echo t('nav_gallery'); ?></a></li>
        <li><a href="careers.php" class="<?php echo $current_page === 'careers' ? 'active' : ''; ?>"><?php echo t('nav_career'); ?></a></li>
        <li><a href="contact.php" class="<?php echo $current_page === 'contact' ? 'active' : ''; ?>"><?php echo t('nav_contact'); ?></a></li>
    </ul>
</nav>

<?php if ($hdr_breaking_news_position === 'above_hero' || $hdr_breaking_news_position === 'below_navbar'):
    site_render_breaking_news_bar($hdr_breaking_news);
endif; ?>

<script>
(function(){
    var tog = document.getElementById('stdNavToggle');
    var nav = document.getElementById('stdSiteNav');
    if (tog && nav) {
        tog.addEventListener('click', function(){
            var open = nav.classList.toggle('is-open');
            tog.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }
    document.addEventListener('click', function(e){
        var pb = e.target.closest ? e.target.closest('.std-portal-btn') : null;
        if (pb) {
            pb.closest('.std-portal-dd').classList.toggle('open');
            return;
        }
        var dda = e.target.closest ? e.target.closest('.std-nav-dd > a') : null;
        if (dda && window.innerWidth < 992) {
            e.preventDefault();
            dda.closest('.std-nav-dd').classList.toggle('open');
            return;
        }
        if (!e.target.closest || !e.target.closest('.std-portal-dd')) {
            document.querySelectorAll('.std-portal-dd.open').forEach(function(el){ el.classList.remove('open'); });
        }
    });
})();
</script>
