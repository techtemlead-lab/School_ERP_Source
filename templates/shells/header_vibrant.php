<?php
/**
 * templates/shells/header_vibrant.php
 * Vibrant — Modern K-12 Floating Capsule Pill Navbar & Bento Website Shell
 * Intentionally omits top bar, breaking news ticker, About Us & Careers links in nav.
 */
?>
<style>
.vib-site-header {
    padding: 12px 20px 6px; position: sticky; top: 0; z-index: 1020; pointer-events: none;
}
.vib-pill-nav {
    pointer-events: auto; max-width: 1220px; margin: 0 auto;
    background: rgba(255,255,255,0.96); backdrop-filter: blur(12px);
    border: 1px solid #e2e8f0; border-radius: 999px;
    padding: 8px 18px; box-shadow: 0 10px 30px rgba(15,23,42,0.10);
    display: flex; align-items: center; justify-content: space-between; gap: 14px;
}
.vib-brand { display: flex; align-items: center; gap: 10px; text-decoration: none; min-width: 0; }
.vib-brand h1 { margin: 0; font-size: clamp(15px, 1.7vw, 18.5px); font-weight: 800; color: var(--pub-primary); line-height: 1.2; }
.vib-brand span { display: block; font-size: 11px; color: #64748b; font-weight: 700; }

.vib-links { list-style: none; margin: 0; padding: 0; display: flex; align-items: center; gap: 6px; }
.vib-links a {
    text-decoration: none; color: #334155; font-size: 13.5px; font-weight: 700;
    padding: 8px 13px; border-radius: 999px; transition: background 0.18s, color 0.18s; white-space: nowrap;
}
.vib-links a:hover, .vib-links a.active { background: var(--pub-surface); color: var(--pub-primary); }

.vib-right { display: flex; align-items: center; gap: 8px; }
.vib-lang-badge {
    background: #f1f5f9; color: #0f172a; text-decoration: none; font-size: 12px; font-weight: 800;
    padding: 7px 11px; border-radius: 999px;
}
.vib-cta-pill {
    background: var(--pub-accent); color: var(--pub-on-accent); text-decoration: none;
    padding: 8px 16px; border-radius: 999px; font-size: 13px; font-weight: 800; white-space: nowrap;
}
.vib-login-btn {
    background: var(--pub-primary); color: var(--pub-on-primary); border: none;
    padding: 8px 15px; border-radius: 999px; font-size: 13px; font-weight: 700; cursor: pointer; font-family: inherit;
}
.vib-dd-wrap { position: relative; }
.vib-dd-panel {
    display: none; position: absolute; right: 0; top: 100%; margin-top: 8px; min-width: 175px;
    background: #ffffff; border: 1px solid #e2e8f0; border-radius: 16px; box-shadow: 0 14px 32px rgba(15,23,42,0.16); overflow: hidden; z-index: 2100;
}
.vib-dd-panel a { display: block; padding: 10px 16px; color: #0f172a; text-decoration: none; font-size: 13px; font-weight: 700; border-bottom: 1px solid #f1f5f9; }
.vib-dd-panel a:hover { background: var(--pub-surface); color: var(--pub-primary); }
.vib-dd-wrap.open .vib-dd-panel { display: block; }

.vib-mob-btn {
    display: none; width: 40px; height: 40px; border-radius: 50%; border: none;
    background: var(--pub-primary); color: var(--pub-on-primary); font-size: 16px; cursor: pointer; align-items: center; justify-content: center;
}
.vib-mob-drawer {
    display: none; pointer-events: auto; max-width: 1220px; margin: 8px auto 0;
    background: #ffffff; border-radius: 20px; border: 1px solid #e2e8f0; padding: 16px;
    box-shadow: 0 14px 36px rgba(15,23,42,0.16);
}
.vib-mob-drawer.is-open { display: grid; gap: 8px; }
.vib-mob-drawer a { padding: 9px 12px; border-radius: 12px; text-decoration: none; color: #0f172a; font-weight: 700; background: #f8fafc; }

@media (max-width: 1060px) {
    .vib-links, .vib-right { display: none; }
    .vib-mob-btn { display: inline-flex; }
}

/* Vibrant Bento Hero on inner pages */
body.theme-vibrant .pub-page-hero {
    max-width: 1220px; margin: 12px auto 0; border-radius: 24px; padding: 38px 28px;
    border-bottom: none; box-shadow: 0 14px 34px rgba(15,23,42,0.12);
}
</style>

<header class="vib-site-header" id="siteHeader">
    <nav class="vib-pill-nav" aria-label="Vibrant Pill Menu">
        <a href="index.php" class="vib-brand">
            <?php if (!empty($inst['banner_path'])): ?>
                <img src="<?php echo htmlspecialchars($inst['banner_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $hdr_name; ?>" style="height:44px;width:auto;object-fit:contain;">
            <?php else: ?>
                <img src="<?php echo $hdr_logo; ?>" alt="<?php echo $hdr_name; ?> Logo" class="site-logo" style="max-height:44px;" onerror="<?php echo $hdr_logo_fallback; ?>">
                <div>
                    <h1><?php echo $hdr_name; ?></h1>
                    <span><?php echo t('eiin_label'); ?>: <?php echo site_val($inst['eiin_no'] ?? '', '123456'); ?><?php if (!empty($inst['emis_no'])): ?> &bull; <?php echo t('emis_label'); ?>: <?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></span>
                </div>
            <?php endif; ?>
        </a>

        <ul class="vib-links">
            <li><a href="index.php" class="<?php echo $current_page === 'home' ? 'active' : ''; ?>"><?php echo t('nav_home'); ?></a></li>
            <li><a href="academics.php" class="<?php echo $current_page === 'academics' ? 'active' : ''; ?>"><?php echo t('nav_programs'); ?></a></li>
            <li><a href="teachers.php" class="<?php echo $current_page === 'teachers' ? 'active' : ''; ?>"><?php echo t('nav_only_teachers'); ?></a></li>
            <li><a href="gallery.php" class="<?php echo $current_page === 'gallery' ? 'active' : ''; ?>"><?php echo t('nav_gallery'); ?></a></li>
            <li><a href="events.php" class="<?php echo $current_page === 'events' ? 'active' : ''; ?>"><?php echo t('nav_events'); ?></a></li>
            <li><a href="notices.php" class="<?php echo $current_page === 'notices' ? 'active' : ''; ?>"><?php echo t('nav_notice'); ?></a></li>
            <li><a href="contact.php" class="<?php echo $current_page === 'contact' ? 'active' : ''; ?>"><?php echo t('nav_contact'); ?></a></li>
        </ul>

        <div class="vib-right">
            <a href="<?php echo current_lang() === 'bn' ? lang_switch_url('en') : lang_switch_url('bn'); ?>" class="vib-lang-badge">
                <?php echo current_lang() === 'bn' ? 'EN' : 'বাং'; ?>
            </a>
            <?php if ($hdr_admission_on): ?>
                <a href="admission_form.php" class="vib-cta-pill"><?php echo t('admission_apply_btn'); ?></a>
            <?php endif; ?>
            <div class="vib-dd-wrap">
                <button type="button" class="vib-login-btn" id="vibLoginBtn"><?php echo t('login_label'); ?></button>
                <div class="vib-dd-panel">
                    <?php foreach ($hdr_login_links as $ll): ?>
                        <a href="<?php echo $ll['href']; ?>"><?php echo $ll['label']; ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <button type="button" class="vib-mob-btn" id="vibMobBtn" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    </nav>

    <div class="vib-mob-drawer" id="vibMobDrawer">
        <a href="index.php"><?php echo t('nav_home'); ?></a>
        <a href="academics.php"><?php echo t('nav_programs'); ?></a>
        <a href="teachers.php"><?php echo t('nav_only_teachers'); ?></a>
        <a href="gallery.php"><?php echo t('nav_gallery'); ?></a>
        <a href="events.php"><?php echo t('nav_events'); ?></a>
        <a href="notices.php"><?php echo t('nav_notice'); ?></a>
        <a href="contact.php"><?php echo t('nav_contact'); ?></a>
        <?php if ($hdr_admission_on): ?>
            <a href="admission_form.php" style="background:var(--pub-accent);color:var(--pub-on-accent);"><?php echo t('admission_apply_btn'); ?></a>
        <?php endif; ?>
        <div style="display:flex;gap:8px;">
            <a href="<?php echo lang_switch_url('bn'); ?>" style="flex:1;text-align:center;">বাংলা</a>
            <a href="<?php echo lang_switch_url('en'); ?>" style="flex:1;text-align:center;">English</a>
        </div>
    </div>
</header>

<script>
(function(){
    var b = document.getElementById('vibMobBtn'), d = document.getElementById('vibMobDrawer');
    if (b && d) b.addEventListener('click', function(){ d.classList.toggle('is-open'); });
    var lb = document.getElementById('vibLoginBtn');
    if (lb) lb.addEventListener('click', function(e){
        e.stopPropagation();
        lb.closest('.vib-dd-wrap').classList.toggle('open');
    });
    document.addEventListener('click', function(e){
        if (!e.target.closest || !e.target.closest('.vib-dd-wrap')) {
            document.querySelectorAll('.vib-dd-wrap.open').forEach(function(el){ el.classList.remove('open'); });
        }
    });
})();
</script>
