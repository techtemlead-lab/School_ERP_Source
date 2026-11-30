<?php
/**
 * templates/shells/header_international.php
 * International — Global IB / Cambridge Minimalist Glassmorphic Shell
 * Intentionally omits utility top-bar, breaking news ticker, and cluttered nav links (no About Us / Careers in nav).
 */
?>
<style>
.intl-site-header {
    background: rgba(255, 255, 255, 0.96);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-bottom: 1px solid rgba(15, 23, 42, 0.08);
    position: sticky; top: 0; z-index: 1020;
    padding: 10px clamp(14px, 2.2vw, 34px);
}
.intl-hdr-inner {
    max-width: 1640px; margin: 0 auto;
    display: flex; align-items: center; justify-content: space-between;
    gap: clamp(12px, 1.5vw, 24px);
}
.intl-brand {
    display: flex; align-items: center; gap: 10px;
    text-decoration: none; min-width: 0; flex: 0 1 auto;
}
.intl-brand .site-logo {
    height: 46px; width: auto; max-height: 48px;
    flex-shrink: 0; object-fit: contain;
}
.intl-brand-text { min-width: 0; }
.intl-brand-text h1 {
    margin: 0;
    font-size: clamp(13.5px, 1.08vw, 17px);
    font-weight: 800; color: var(--pub-primary);
    letter-spacing: -0.25px; line-height: 1.22;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.intl-brand-text p {
    margin: 2px 0 0;
    font-size: clamp(9.5px, 0.72vw, 11px);
    text-transform: uppercase; letter-spacing: 0.45px;
    color: #64748b; font-weight: 700; line-height: 1.2;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
}
.intl-nav-links {
    list-style: none; margin: 0; padding: 0;
    display: flex; align-items: center;
    gap: clamp(10px, 1.25vw, 22px);
    flex-shrink: 0;
}
.intl-nav-links li { flex-shrink: 0; }
.intl-nav-links a {
    display: inline-block;
    text-decoration: none; color: #1e293b;
    font-size: clamp(12.5px, 0.92vw, 14px); font-weight: 600;
    padding: 6px 0; position: relative; transition: color 0.2s;
    white-space: nowrap;
}
.intl-nav-links a::after {
    content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 2px;
    background: var(--pub-accent); transform: scaleX(0); transition: transform 0.2s;
}
.intl-nav-links a:hover, .intl-nav-links a.active { color: var(--pub-primary); }
.intl-nav-links a:hover::after, .intl-nav-links a.active::after { transform: scaleX(1); }

.intl-right-tools { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
.intl-lang-btn {
    border: 1px solid #cbd5e1; border-radius: 999px;
    padding: 6px 11px; font-size: 12px; font-weight: 700;
    color: var(--pub-primary); text-decoration: none; background: #f8fafc;
    white-space: nowrap; transition: border-color 0.2s, background 0.2s;
}
.intl-lang-btn:hover { border-color: var(--pub-primary); background: #ffffff; }
.intl-apply-pill {
    background: var(--pub-primary); color: var(--pub-on-primary);
    padding: 8px 15px; border-radius: 999px;
    text-decoration: none; font-size: 12.5px; font-weight: 700;
    white-space: nowrap; transition: filter 0.18s;
}
.intl-apply-pill:hover { filter: brightness(1.08); }
.intl-portal-btn {
    background: transparent; border: 1.5px solid var(--pub-primary); color: var(--pub-primary);
    padding: 7px 13px; border-radius: 999px; font-size: 12.5px; font-weight: 700;
    cursor: pointer; font-family: inherit; white-space: nowrap;
    transition: background 0.18s, color 0.18s;
}
.intl-portal-btn:hover { background: var(--pub-primary); color: var(--pub-on-primary); }
.intl-dd-wrap { position: relative; }
.intl-dd-menu {
    display: none; position: absolute; right: 0; top: 100%; margin-top: 8px; min-width: 185px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px;
    box-shadow: 0 18px 40px rgba(15,23,42,0.14); overflow: hidden; z-index: 2100;
}
.intl-dd-menu a { display: block; padding: 11px 16px; color: #0f172a; text-decoration: none; font-size: 13.5px; font-weight: 600; border-bottom: 1px solid #f1f5f9; }
.intl-dd-menu a:last-child { border-bottom: none; }
.intl-dd-menu a:hover { background: var(--pub-surface); color: var(--pub-primary); }
.intl-dd-wrap.open .intl-dd-menu { display: block; }

.intl-mob-actions { display: none; align-items: center; gap: 8px; flex-shrink: 0; }
.intl-menu-btn {
    display: inline-flex; background: var(--pub-primary); color: var(--pub-on-primary); border: none;
    width: 40px; height: 40px; border-radius: 50%; cursor: pointer;
    align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;
}
.intl-drawer {
    display: none; background: #0f172a; color: #f8fafc; padding: 18px clamp(16px, 4vw, 32px) 22px;
    border-top: 1px solid rgba(255,255,255,0.1);
}
.intl-drawer.is-open { display: grid; gap: 6px; }
.intl-drawer a {
    color: #f8fafc; text-decoration: none; font-size: 15px; font-weight: 600;
    padding: 10px 4px; border-bottom: 1px solid rgba(255,255,255,0.08);
}
.intl-drawer-cta {
    margin-top: 8px; display: flex; flex-wrap: wrap; gap: 8px;
}
.intl-drawer-cta a {
    border: none; border-radius: 999px; padding: 9px 16px; font-size: 13.5px; font-weight: 700;
    background: rgba(255,255,255,0.12); color: #ffffff;
}
.intl-drawer-cta a.is-primary {
    background: var(--pub-accent); color: var(--pub-on-accent);
}

@media (max-width: 1360px) {
    .intl-hdr-inner { gap: 12px; }
    .intl-brand { gap: 8px; }
    .intl-brand .site-logo { height: 42px; }
    .intl-nav-links { gap: 11px; }
    .intl-nav-links a { font-size: 12.5px; }
    .intl-apply-pill { padding: 7px 12px; font-size: 12px; }
    .intl-portal-btn { padding: 6px 11px; font-size: 12px; }
    .intl-lang-btn { padding: 5px 9px; font-size: 11.5px; }
}
@media (max-width: 1180px) {
    .intl-nav-links, .intl-right-tools { display: none; }
    .intl-mob-actions { display: inline-flex; }
    .intl-brand-text h1 { font-size: clamp(15px, 2.2vw, 18px); }
    .intl-brand-text p { font-size: 10.5px; }
}
@media (max-width: 560px) {
    .intl-site-header { padding: 8px 12px; }
    .intl-brand .site-logo { height: 38px; }
    .intl-brand-text h1 {
        font-size: 13.5px; white-space: normal;
        display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical;
    }
    .intl-brand-text p { font-size: 9.5px; letter-spacing: 0.25px; }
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

        <div class="intl-mob-actions">
            <a href="<?php echo current_lang() === 'bn' ? lang_switch_url('en') : lang_switch_url('bn'); ?>" class="intl-lang-btn">
                <?php echo current_lang() === 'bn' ? 'EN' : 'বাংলা'; ?>
            </a>
            <button type="button" class="intl-menu-btn" id="intlDrawerBtn" aria-label="Menu" aria-expanded="false"><i class="fa-solid fa-bars"></i></button>
        </div>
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
    <div class="intl-drawer-cta">
        <?php if ($hdr_admission_on): ?>
            <a href="admission_form.php" class="is-primary"><?php echo t('admission_apply_btn'); ?></a>
        <?php endif; ?>
        <?php foreach ($hdr_login_links as $ll): ?>
            <a href="<?php echo $ll['href']; ?>"><?php echo $ll['label']; ?></a>
        <?php endforeach; ?>
    </div>
</div>

<script>
(function(){
    var db = document.getElementById('intlDrawerBtn'), dw = document.getElementById('intlDrawer');
    if (db && dw) db.addEventListener('click', function(){
        var open = dw.classList.toggle('is-open');
        db.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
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
