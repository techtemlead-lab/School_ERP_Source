<?php
/**
 * site_footer.php - Shared multi-page institutional public footer
 * Expects $pdo (and optionally $inst, $ws) to be defined by the parent page.
 */
if (!isset($pdo)) {
    return;
}
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/website_templates.php';
require_once __DIR__ . '/config/school_policy.php';
require_once __DIR__ . '/config/map_embed.php';
require_once __DIR__ . '/config/html_security.php';
require_once __DIR__ . '/config/agency_credit.php';
$ftr_admission_on = sp_module_enabled('admission');

if (!isset($inst) || !is_array($inst)) {
    $inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: [];
}
if (!isset($ws) || !is_array($ws)) {
    $ws = ws_get($pdo);
}
$wtState = $wtState ?? wt_resolve_state($pdo);
if (!isset($sms_settings_hdr) || !is_array($sms_settings_hdr)) {
    $sms_settings_hdr = $pdo->query("SELECT * FROM sms_settings WHERE id = 1")->fetch() ?: [];
}

$ftr_name   = htmlspecialchars(!empty($inst['institute_name']) ? $inst['institute_name'] : 'Your School Name', ENT_QUOTES, 'UTF-8');
$ftr_slogan = htmlspecialchars(!empty($inst['slogan']) ? $inst['slogan'] : '', ENT_QUOTES, 'UTF-8');
$ftr_addr   = htmlspecialchars(!empty($inst['address']) ? $inst['address'] : t('default_address'), ENT_QUOTES, 'UTF-8');
$ftr_phone  = htmlspecialchars(!empty($inst['phone_number']) ? $inst['phone_number'] : '01700000000', ENT_QUOTES, 'UTF-8');
$ftr_email  = htmlspecialchars(!empty($inst['email']) ? $inst['email'] : '', ENT_QUOTES, 'UTF-8');
$ftr_logo   = !empty($inst['logo_path']) ? htmlspecialchars($inst['logo_path'], ENT_QUOTES, 'UTF-8') : '';
$ftr_logo_shape = htmlspecialchars($ws['logo_shape'] ?? 'auto', ENT_QUOTES, 'UTF-8');

$ftr_useful = $pdo->query("SHOW TABLES LIKE 'website_useful_links'")->fetch()
    ? $pdo->query("SELECT title, url FROM website_useful_links WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 6")->fetchAll()
    : [];
$ftr_social = $pdo->query("SHOW TABLES LIKE 'website_social_media'")->fetch()
    ? $pdo->query("SELECT platform, url FROM website_social_media WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 8")->fetchAll()
    : [];
$ftr_fb = !empty($inst['facebook_page']) ? erp_safe_url($inst['facebook_page'], false) : '';

$ftr_social_icons = [
    'Facebook'    => 'fa-brands fa-facebook-f',
    'YouTube'     => 'fa-brands fa-youtube',
    'Twitter / X' => 'fa-brands fa-x-twitter',
    'Instagram'   => 'fa-brands fa-instagram',
    'LinkedIn'    => 'fa-brands fa-linkedin-in',
    'WhatsApp'    => 'fa-brands fa-whatsapp',
    'TikTok'      => 'fa-brands fa-tiktok',
];

$ftr_shell = $wtState['meta']['footer_shell'] ?? 'default';
if ($ftr_shell !== 'default' && is_file(__DIR__ . '/templates/shells/footer_' . $ftr_shell . '.php')) {
    include __DIR__ . '/templates/shells/footer_' . $ftr_shell . '.php';
    return;
}
?>
<footer class="pub-footer">
    <div class="pub-footer-grid">
        <div>
            <div style="display:flex;align-items:center;gap:14px;margin-bottom:14px;">
                <?php if ($ftr_logo !== ''): ?>
                    <img src="<?php echo $ftr_logo; ?>" alt="<?php echo $ftr_name; ?>" class="ws-logo" style="max-height:60px;" data-logo-shape="<?php echo $ftr_logo_shape; ?>">
                <?php endif; ?>
                <div>
                    <div style="font-size:17px;font-weight:800;color:#fff;line-height:1.3;"><?php echo $ftr_name; ?></div>
                    <?php if ($ftr_slogan !== ''): ?>
                        <div style="font-size:12.5px;color:#94a3b8;margin-top:2px;"><?php echo $ftr_slogan; ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php if (!empty($inst['short_description'])): ?>
                <p style="font-size:13.5px;line-height:1.7;color:#cbd5e1;margin:0 0 14px;">
                    <?php echo htmlspecialchars(mb_strimwidth(strip_tags((string) $inst['short_description']), 0, 170, '...'), ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>
            <div class="pub-social-row">
                <?php if ($ftr_social): foreach ($ftr_social as $sm):
                    $smUrl = erp_safe_url($sm['url'], false);
                    if ($smUrl === '') continue;
                    $ico = $ftr_social_icons[$sm['platform']] ?? 'fa-solid fa-globe';
                ?>
                    <a href="<?php echo htmlspecialchars($smUrl, ENT_QUOTES, 'UTF-8'); ?>" class="pub-social-btn" target="_blank" rel="noopener noreferrer" title="<?php echo htmlspecialchars($sm['platform'], ENT_QUOTES, 'UTF-8'); ?>"><i class="<?php echo $ico; ?>"></i></a>
                <?php endforeach; elseif ($ftr_fb !== ''): ?>
                    <a href="<?php echo htmlspecialchars($ftr_fb, ENT_QUOTES, 'UTF-8'); ?>" class="pub-social-btn" target="_blank" rel="noopener noreferrer" title="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
                <?php endif; ?>
            </div>
        </div>

        <div>
            <h4><?php echo t('quick_links'); ?></h4>
            <ul class="pub-footer-links">
                <li><a href="about.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_about'); ?></a></li>
                <li><a href="academics.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_academics'); ?></a></li>
                <li><a href="teachers.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_teachers'); ?></a></li>
                <li><a href="notices.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_notice'); ?></a></li>
                <li><a href="events.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_events'); ?></a></li>
                <li><a href="news.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_news_label'); ?></a></li>
                <li><a href="careers.php"><i class="fa-solid fa-angle-right"></i> <?php echo t('nav_career'); ?></a></li>
            </ul>
        </div>

        <div>
            <h4><?php echo t('portals_label'); ?></h4>
            <ul class="pub-footer-links">
                <?php if ($ftr_admission_on): ?>
                <li><a href="admission_form.php"><i class="fa-solid fa-file-signature"></i> <?php echo t('admission_apply_btn'); ?></a></li>
                <?php endif; ?>
                <li><a href="academic_result.php"><i class="fa-solid fa-square-poll-vertical"></i> <?php echo t('nav_result_academic'); ?></a></li>
                <li><a href="result_statistics.php"><i class="fa-solid fa-chart-column"></i> <?php echo t('nav_result_stats'); ?></a></li>
                <li><a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>"><i class="fa-solid fa-user-graduate"></i> <?php echo t('login_student'); ?></a></li>
                <li><a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>"><i class="fa-solid fa-chalkboard-user"></i> <?php echo t('login_teacher'); ?></a></li>
                <li><a href="admin/index.php"><i class="fa-solid fa-user-shield"></i> <?php echo t('login_admin'); ?></a></li>
                <?php foreach ($ftr_useful as $ul):
                    $uHref = erp_safe_url($ul['url'], true);
                    if ($uHref === '') continue;
                ?>
                    <li><a href="<?php echo htmlspecialchars($uHref, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square"></i> <?php echo htmlspecialchars($ul['title'], ENT_QUOTES, 'UTF-8'); ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>

        <div>
            <h4><?php echo t('address_heading'); ?></h4>
            <p style="font-size:13.5px;line-height:1.7;margin:0 0 10px;"><i class="fa-solid fa-location-dot" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_addr; ?></p>
            <p style="font-size:13.5px;margin:0 0 8px;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_phone; ?></p>
            <?php if ($ftr_email !== ''): ?>
                <p style="font-size:13.5px;margin:0 0 12px;"><i class="fa-solid fa-envelope" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_email; ?></p>
            <?php endif; ?>
            <div style="display:flex;gap:12px;flex-wrap:wrap;margin-top:8px;">
                <a href="branches.php" style="color:#a7f3d0;font-size:13px;font-weight:700;text-decoration:none;"><i class="fa-solid fa-sitemap"></i> <?php echo t('nav_branches'); ?></a>
                <a href="contact.php" style="color:#a7f3d0;font-size:13px;font-weight:700;text-decoration:none;"><i class="fa-solid fa-paper-plane"></i> <?php echo t('nav_contact'); ?></a>
            </div>
            <?php
            $ftr_map = !empty($inst['google_map']) ? map_embed_html($inst['google_map'], t('our_location_map')) : '';
            if ($ftr_map !== ''):
            ?>
                <div style="margin-top:12px;border-radius:10px;overflow:hidden;border:1px solid rgba(255,255,255,0.12);height:130px;">
                    <?php echo $ftr_map; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="pub-footer-bottom" style="display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:10px 18px;">
        <span>&copy; <?php echo date('Y'); ?> <?php echo $ftr_name; ?> — <?php echo t('all_rights_reserved'); ?> | <?php echo t('eiin_label'); ?>: <?php echo htmlspecialchars(!empty($inst['eiin_no']) ? (string) $inst['eiin_no'] : '123456', ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($inst['emis_no'])): ?> | <?php echo t('emis_label'); ?>: <?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></span>
        <?php echo erp_render_agency_footer_credit('dark'); ?>
    </div>
</footer>
