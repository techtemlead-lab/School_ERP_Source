<?php
/**
 * templates/shells/header_international.php
 * International — Global IB / Cambridge Minimalist Glassmorphic Shell
 * Intentionally omits utility top-bar, breaking news ticker, and cluttered nav links (no About Us / Careers in nav).
 */
?>
<style>
.intl-site-header {
    background: rgba(255, 255, 255, 0.94);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid rgba(15, 23, 42, 0.08);
    position: sticky; top: 0; z-index: 1020; padding: 10px 5%;
}
.intl-hdr-inner {
    max-width: 1240px; margin: 0 auto; display: flex; align-items: center; justify-content: space-between; gap: 18px;
}
.intl-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; min-width: 0; }
.intl-brand-text h1 {
    margin: 0; font-size: clamp(16px, 1.8vw, 20px); font-weight: 800; color: var(--pub-primary);
    letter-spacing: -0.3px; line-height: 1.2;
}
.intl-brand-text p { margin: 2px 0 0; font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.9px; color: #64748b; font-weight: 700; }
.intl-nav-links {
    list-style: none; margin: 0; padding: 0; display: flex; align-items: center; gap: 22px;
}
.intl-nav-links a {
    text-decoration: none; color: #1e293b; font-size: 14px; font-weight: 600;
    padding: 6px 0; position: relative; transition: color 0.2s;
}
.intl-nav-links a::after {
    content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 2px;
    background: var(--pub-accent); transform: scaleX(0); transition: transform 0.2s;
}
.intl-nav-links a:hover, .intl-nav-links a.active { color: var(--pub-primary); }
.intl-nav-links a:hover::after, .intl-nav-links a.active::after { transform: scaleX(1); }

.intl-right-tools { display: flex; align-items: center; gap: 10px; }
.intl-lang-btn {
    border: 1px solid #cbd5e1; border-radius: 999px; padding: 5px 12px; font-size: 12px; font-weight: 700;
    color: var(--pub-primary); text-decoration: none; background: #f8fafc;
}
.intl-apply-pill {
    background: var(--pub-primary); color: var(--pub-on-primary); padding: 9px 18px; border-radius: 999px;
    text-decoration: none; font-size: 13px; font-weight: 700; white-space: nowrap;
}
.intl-portal-btn {
    background: transparent; border: 1.5px solid var(--pub-primary); color: var(--pub-primary);
    padding: 8px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit;
}
.intl-dd-wrap { position: relative; }
.intl-dd-menu {
    display: none; position: absolute; right: 0; top: 100%; margin-top: 8px; min-width: 180px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 18px 40px rgba(15,23,42,0.14); overflow: hidden; z-index: 2100;
}
.intl-dd-menu a { display: block; padding: 11px 16px; color: #0f172a; text-decoration: none; font-size: 13.5px; font-weight: 600; border-bottom: 1px solid #f1f5f9; }
.intl-dd-menu a:last-child { border-bottom: none; }
.intl-dd-menu a:hover { background: var(--pub-surface); color: var(--pub-primary); }
.intl-dd-wrap.open .intl-dd-menu { display: block; }

.intl-menu-btn {
    display: none; background: var(--pub-primary); color: var(--pub-on-primary); border: none;
    width: 40px; height: 40px; border-radius: 50%; cursor: pointer; align-items: center; justify-content: center; font-size: 16px;
}
.intl-drawer {
    display: none; background: #0f172a; color: #f8fafc; padding: 20px 5%; border-top: 1px solid rgba(255,255,255,0.1);
}
.intl-drawer.is-open { display: grid; gap: 10px; }
.intl-drawer a { color: #f8fafc; text-decoration: none; font-size: 15px; font-weight: 600; padding: 8px 0; border-bottom: 1px solid rgba(255,255,255,0.08); }

@media (max-width: 1024px) {
    .intl-nav-links, .intl-right-tools { display: none; }
    .intl-menu-btn { display: inline-flex; }
}

/* Inner-page Hero Editorial Aesthetic */
body.theme-international .pub-page-hero {
    background: #ffffff; color: var(--pub-primary); border-bottom: 1px solid #e2e8f0;
    padding: 46px 5% 34px; text-align: left;
}
body.theme-international .pub-page-hero::after { display: none; }
body.theme-international .pub-page-hero h1 { font-size: clamp(28px, 3.6vw, 42px); font-weight: 900; color: var(--pub-primary); letter-spacing: -0.6px; }
body.theme-international .pub-page-hero p { color: #475569; font-size: 16px; }
body.theme-international .pub-breadcrumb { color: #64748b; }
body.theme-international .pub-breadcrumb a { color: var(--pub-accent-ink); }
</style>

<header class="intl-site-header" id="siteHeader">
    <div class="intl-hdr-inner">
        <a href="index.php" class="intl-brand">
            <?php if (!empty($inst['banner_path'])): ?>
                <img src="<?php echo htmlspecialchars($inst['banner_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $hdr_name; ?>" style="height:56px;width:auto;object-fit:contain;">
            <?php else: ?>
                <img src="<?php echo $hdr_logo; ?>" alt="<?php echo $hdr_name; ?> Logo" class="site-logo" onerror="<?php echo $hdr_logo_fallback; ?>">
                <div class="intl-brand-text">
                    <h1><?php echo $hdr_name; ?></h1>
                    <p><?php echo site_val($inst['slogan'] ?? '', 'Global Learning Community'); ?></p>
                </div>
            <?php endif; ?>
        </a>

        <ul class="intl-nav-links">
            <li><a href="index.php" class="<?php echo $current_page === 'home' ? 'active' : ''; ?>"><?php echo t('nav_home'); ?></a></li>
            <li><a href="academics.php" class="<?php echo $current_page === 'academics' ? 'active' : ''; ?>"><?php echo t('nav_programs'); ?></a></li>
            <li><a href="teachers.php" class="<?php echo $current_page === 'teachers' ? 'active' : ''; ?>"><?php echo t('nav_only_teachers'); ?></a></li>
            <li><a href="gallery.php" class="<?php echo $current_page === 'gallery' ? 'active' : ''; ?>"><?php echo t('nav_campus_life'); ?></a></li>
            <li><a href="events.php" class="<?php echo $current_page === 'events' ? 'active' : ''; ?>"><?php echo t('nav_events'); ?></a></li>
            <li><a href="academic_result.php" class="<?php echo $hdr_is_result_pg ? 'active' : ''; ?>"><?php echo t('nav_result'); ?></a></li>
            <li><a href="contact.php" class="<?php echo $current_page === 'contact' ? 'active' : ''; ?>"><?php echo t('nav_contact'); ?></a></li>
        </ul>

        <div class="intl-right-tools">
            <a href="<?php echo current_lang() === 'bn' ? lang_switch_url('en') : lang_switch_url('bn'); ?>" class="intl-lang-btn">
                <?php echo current_lang() === 'bn' ? 'EN' : 'বাংলা'; ?>
            </a>
            <?php if ($hdr_admission_on): ?>
                <a href="admission_form.php" class="intl-apply-pill"><?php echo t('admission_apply_btn'); ?></a>
            <?php endif; ?>
            <div class="intl-dd-wrap">
                <button type="button" class="intl-portal-btn" id="intlPortalBtn"><?php echo t('login_label'); ?></button>
                <div class="intl-dd-menu">
                    <?php foreach ($hdr_login_links as $ll): ?>
                        <a href="<?php echo $ll['href']; ?>"><?php echo $ll['label']; ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <button type="button" class="intl-menu-btn" id="intlDrawerBtn" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    </div>
</header>

<div class="intl-drawer" id="intlDrawer">
    <a href="index.php"><?php echo t('nav_home'); ?></a>
    <a href="academics.php"><?php echo t('nav_programs'); ?></a>
    <a href="teachers.php"><?php echo t('nav_only_teachers'); ?></a>
    <a href="gallery.php"><?php echo t('nav_campus_life'); ?></a>
    <a href="events.php"><?php echo t('nav_events'); ?></a>
    <a href="academic_result.php"><?php echo t('nav_result'); ?></a>
    <a href="contact.php"><?php echo t('nav_contact'); ?></a>
    <?php if ($hdr_admission_on): ?>
        <a href="admission_form.php" style="color:var(--pub-accent);"><?php echo t('admission_apply_btn'); ?></a>
    <?php endif; ?>
    <div style="display:flex;gap:10px;padding-top:8px;">
        <a href="<?php echo lang_switch_url('bn'); ?>" style="border:none;">বাংলা</a>
        <a href="<?php echo lang_switch_url('en'); ?>" style="border:none;">English</a>
    </div>
</div>

<script>
(function(){
    var db = document.getElementById('intlDrawerBtn'), dw = document.getElementById('intlDrawer');
    if (db && dw) db.addEventListener('click', function(){ dw.classList.toggle('is-open'); });
    var pb = document.getElementById('intlPortalBtn');
    if (pb) pb.addEventListener('click', function(e){
        e.stopPropagation();
        pb.closest('.intl-dd-wrap').classList.toggle('open');
    });
    document.addEventListener('click', function(e){
        if (!e.target.closest || !e.target.closest('.intl-dd-wrap')) {
            document.querySelectorAll('.intl-dd-wrap.open').forEach(function(el){ el.classList.remove('open'); });
        }
    });
})();
</script>
