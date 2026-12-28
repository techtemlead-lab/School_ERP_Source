<?php
/**
 * templates/shells/header_metro.php
 * Metro — Dual-Deck Command Header, Inline Notice Search & Separate Faculty/Staffs
 * Intentionally omits traditional About Us / Why Choose / Careers links from primary navbar.
 */
$mtr_show_staffs = !empty($ws['show_type_staffs']);
?>
<style>
.mtr-site-header { position: sticky; top: 0; z-index: 1020; box-shadow: 0 6px 22px rgba(15,23,42,0.08); }
.mtr-command-bar {
    background: #0f172a; color: #e2e8f0; padding: 6px 5%; font-size: 12.5px;
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;
}
.mtr-cmd-chips { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.mtr-chip {
    background: rgba(255,255,255,0.1); color: #ffffff; text-decoration: none;
    padding: 3px 10px; border-radius: 6px; font-weight: 600; font-size: 12px; display: inline-flex; align-items: center; gap: 5px;
}
.mtr-chip:hover { background: var(--pub-primary); color: var(--pub-on-primary); }
.mtr-main-deck {
    background: #ffffff; padding: 10px 5%; border-bottom: 2px solid var(--pub-primary);
    display: flex; align-items: center; justify-content: space-between; gap: 16px;
}
.mtr-brand { display: flex; align-items: center; gap: 12px; text-decoration: none; min-width: 0; }
.mtr-brand h1 { margin: 0; font-size: clamp(17px, 1.9vw, 21px); font-weight: 800; color: #0f172a; line-height: 1.2; }
.mtr-brand p { margin: 2px 0 0; font-size: 12px; color: #64748b; font-weight: 600; }

.mtr-nav-row { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
.mtr-nav-links { list-style: none; margin: 0; padding: 0; display: flex; align-items: center; gap: 14px; }
.mtr-nav-links a {
    text-decoration: none; color: #1e293b; font-weight: 700; font-size: 13.5px; padding: 8px 4px;
    border-bottom: 2px solid transparent; transition: color 0.18s, border-color 0.18s; white-space: nowrap;
}
.mtr-nav-links a:hover, .mtr-nav-links a.active { color: var(--pub-primary); border-bottom-color: var(--pub-accent); }
.mtr-search-box {
    display: flex; align-items: center; background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 8px; padding: 2px 4px 2px 10px;
}
.mtr-search-box input {
    border: none; background: transparent; outline: none; font-size: 12.5px; width: 130px; color: #0f172a;
}
.mtr-search-box button {
    border: none; background: var(--pub-primary); color: var(--pub-on-primary); border-radius: 6px;
    padding: 5px 9px; cursor: pointer; font-size: 12px;
}
.mtr-mob-btn {
    display: none; border: none; background: var(--pub-primary); color: var(--pub-on-primary);
    width: 40px; height: 40px; border-radius: 8px; cursor: pointer; font-size: 17px; align-items: center; justify-content: center;
}
@media (max-width: 1080px) {
    .mtr-search-box { display: none; }
}
@media (max-width: 991.98px) {
    .mtr-nav-row { display: none; position: fixed; top: 96px; left: 12px; right: 12px; background: #ffffff; border: 1px solid #cbd5e1; border-radius: 12px; padding: 14px; box-shadow: 0 18px 40px rgba(15,23,42,0.2); z-index: 2200; }
    .mtr-nav-row.is-open { display: block; }
    .mtr-nav-links { flex-direction: column; align-items: stretch; gap: 4px; }
    .mtr-nav-links a { display: block; padding: 9px 10px; border-bottom: 1px solid #f1f5f9; }
    .mtr-mob-btn { display: inline-flex; }
}

/* Metro inner page split hero */
body.theme-metro .pub-page-hero {
    background: linear-gradient(90deg, #0f172a 0%, var(--pub-primary-dark) 100%);
    padding: 26px 5%; border-bottom: 3px solid var(--pub-accent); text-align: left;
}
body.theme-metro .pub-page-hero h1 { font-size: clamp(22px, 2.6vw, 30px); }
</style>

<header class="mtr-site-header" id="siteHeader">
    <div class="mtr-command-bar">
        <div class="mtr-cmd-chips">
            <span><i class="fa-solid fa-bolt" style="color:var(--pub-accent);"></i> <?php echo t('eiin_label'); ?>: <strong><?php echo site_val($inst['eiin_no'] ?? '', '123456'); ?></strong></span>
            <?php if (!empty($inst['emis_no'])): ?>
                <span><i class="fa-solid fa-id-card" style="color:var(--pub-accent);"></i> <?php echo t('emis_label'); ?>: <strong><?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?></strong></span>
            <?php endif; ?>
            <?php if ($hdr_phone_link !== ''): ?>
                <a href="tel:<?php echo $hdr_phone_link; ?>" class="mtr-chip"><i class="fa-solid fa-phone"></i> <?php echo $hdr_phone_text; ?></a>
            <?php endif; ?>
        </div>
        <div class="mtr-cmd-chips">
            <?php foreach ($hdr_login_links as $ll): ?>
                <a href="<?php echo $ll['href']; ?>" class="mtr-chip"><i class="fa-solid <?php echo $ll['icon']; ?>"></i> <?php echo $ll['short']; ?></a>
            <?php endforeach; ?>
            <?php if ($hdr_admission_on): ?>
                <a href="admission_form.php" class="mtr-chip" style="background:var(--pub-accent);color:var(--pub-on-accent);"><i class="fa-solid fa-file-signature"></i> <?php echo t('admission_apply_btn'); ?></a>
            <?php endif; ?>
            <a href="<?php echo lang_switch_url('bn'); ?>" class="mtr-chip" style="<?php echo current_lang() === 'bn' ? 'background:var(--pub-primary);' : ''; ?>">BN</a>
            <a href="<?php echo lang_switch_url('en'); ?>" class="mtr-chip" style="<?php echo current_lang() === 'en' ? 'background:var(--pub-primary);' : ''; ?>">EN</a>
        </div>
    </div>

    <div class="mtr-main-deck">
        <a href="index.php" class="mtr-brand">
            <?php if (!empty($inst['banner_path'])): ?>
                <img src="<?php echo htmlspecialchars($inst['banner_path'], ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo $hdr_name; ?>" style="height:54px;width:auto;object-fit:contain;">
            <?php else: ?>
                <img src="<?php echo $hdr_logo; ?>" alt="<?php echo $hdr_name; ?> Logo" class="site-logo" onerror="<?php echo $hdr_logo_fallback; ?>">
                <div>
                    <h1><?php echo $hdr_name; ?></h1>
                    <p><?php echo site_val($inst['slogan'] ?? '', 'Metro Institute'); ?></p>
                </div>
            <?php endif; ?>
        </a>

        <div class="mtr-nav-row" id="mtrSiteNav">
            <ul class="mtr-nav-links">
                <li><a href="index.php" class="<?php echo $current_page === 'home' ? 'active' : ''; ?>"><?php echo t('nav_home'); ?></a></li>
                <li><a href="academics.php" class="<?php echo $current_page === 'academics' ? 'active' : ''; ?>"><?php echo t('nav_academic'); ?></a></li>
                <li><a href="teachers.php" class="<?php echo $current_page === 'teachers' ? 'active' : ''; ?>"><?php echo t('nav_only_teachers'); ?></a></li>
                <?php if ($mtr_show_staffs): ?>
                    <li><a href="staffs.php" class="<?php echo $current_page === 'staffs' ? 'active' : ''; ?>"><?php echo t('nav_only_staffs'); ?></a></li>
                <?php endif; ?>
                <li><a href="notices.php" class="<?php echo $current_page === 'notices' ? 'active' : ''; ?>"><?php echo t('nav_notice'); ?></a></li>
                <li><a href="events.php" class="<?php echo $current_page === 'events' ? 'active' : ''; ?>"><?php echo t('nav_events'); ?></a></li>
                <li><a href="news.php" class="<?php echo $current_page === 'news' ? 'active' : ''; ?>"><?php echo t('nav_news'); ?></a></li>
                <li><a href="academic_result.php" class="<?php echo $hdr_is_result_pg ? 'active' : ''; ?>"><?php echo t('nav_result'); ?></a></li>
                <li><a href="contact.php" class="<?php echo $current_page === 'contact' ? 'active' : ''; ?>"><?php echo t('nav_contact'); ?></a></li>
            </ul>
            <form method="GET" action="notices.php" class="mtr-search-box">
                <input type="text" name="q" placeholder="<?php echo htmlspecialchars(t('quick_notice_search'), ENT_QUOTES, 'UTF-8'); ?>" aria-label="Search notices">
                <button type="submit" aria-label="Search"><i class="fa-solid fa-magnifying-glass"></i></button>
            </form>
        </div>

        <button type="button" class="mtr-mob-btn" id="mtrMobBtn" aria-label="Menu"><i class="fa-solid fa-bars"></i></button>
    </div>
</header>

<?php if ($hdr_breaking_news_position === 'above_hero' || $hdr_breaking_news_position === 'below_navbar'):
    site_render_breaking_news_bar($hdr_breaking_news);
endif; ?>

<script>
(function(){
    var b = document.getElementById('mtrMobBtn'), n = document.getElementById('mtrSiteNav');
    if (b && n) b.addEventListener('click', function(){ n.classList.toggle('is-open'); });
})();
</script>
