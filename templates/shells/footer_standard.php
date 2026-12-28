<?php
/**
 * templates/shells/footer_standard.php
 * Standard — Polytechnic & Heritage Institutional Directory Footer
 */
?>
<style>
.std-site-footer {
    background: #0b1623; color: #cbd5e1; margin-top: 56px; border-top: 5px solid var(--pub-primary);
}
.std-ftr-grid {
    max-width: 1200px; margin: 0 auto; padding: 44px 20px 32px;
    display: grid; grid-template-columns: 1.3fr 1fr 1fr 1.1fr; gap: 28px;
}
.std-ftr-col h4 {
    color: #ffffff; font-size: 15.5px; font-weight: 800; margin: 0 0 14px;
    padding-bottom: 8px; border-bottom: 2px solid var(--pub-accent); display: inline-block;
}
.std-ftr-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 8px; }
.std-ftr-list a { color: #cbd5e1; text-decoration: none; font-size: 13.5px; display: inline-flex; align-items: center; gap: 8px; }
.std-ftr-list a:hover { color: #fde68a; text-decoration: underline; }
.std-ftr-bottom {
    background: #060d15; padding: 14px 20px; text-align: center; font-size: 13px; color: #94a3b8;
    border-top: 1px solid rgba(255,255,255,0.08);
}
@media (max-width: 900px) { .std-ftr-grid { grid-template-columns: repeat(2, 1fr); } }
@media (max-width: 580px) { .std-ftr-grid { grid-template-columns: 1fr; } }
</style>

<footer class="std-site-footer">
    <div class="std-ftr-grid">
        <div class="std-ftr-col">
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:14px;">
                <?php if ($ftr_logo !== ''): ?>
                    <img src="<?php echo $ftr_logo; ?>" alt="<?php echo $ftr_name; ?>" class="ws-logo" style="max-height:56px;" data-logo-shape="<?php echo $ftr_logo_shape; ?>">
                <?php endif; ?>
                <div>
                    <div style="font-size:17px;font-weight:800;color:#ffffff;"><?php echo $ftr_name; ?></div>
                    <div style="font-size:12px;color:#94a3b8;"><?php echo t('eiin_label'); ?>: <?php echo htmlspecialchars(!empty($inst['eiin_no']) ? (string) $inst['eiin_no'] : '123456', ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($inst['emis_no'])): ?> &bull; <?php echo t('emis_label'); ?>: <?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></div>
                </div>
            </div>
            <?php if ($ftr_slogan !== ''): ?>
                <p style="font-size:13.5px;line-height:1.7;color:#cbd5e1;margin:0 0 12px;"><?php echo $ftr_slogan; ?></p>
            <?php endif; ?>
            <div class="pub-social-row">
                <?php if ($ftr_social): foreach ($ftr_social as $sm):
                    $smUrl = erp_safe_url($sm['url'], false);
                    if ($smUrl === '') continue;
                    $ico = $ftr_social_icons[$sm['platform']] ?? 'fa-solid fa-globe';
                ?>
                    <a href="<?php echo htmlspecialchars($smUrl, ENT_QUOTES, 'UTF-8'); ?>" class="pub-social-btn" target="_blank" rel="noopener noreferrer"><i class="<?php echo $ico; ?>"></i></a>
                <?php endforeach; elseif ($ftr_fb !== ''): ?>
                    <a href="<?php echo htmlspecialchars($ftr_fb, ENT_QUOTES, 'UTF-8'); ?>" class="pub-social-btn" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-facebook-f"></i></a>
                <?php endif; ?>
            </div>
        </div>

        <div class="std-ftr-col">
            <h4><?php echo t('nav_only_teachers'); ?> &amp; <?php echo t('nav_about'); ?></h4>
            <ul class="std-ftr-list">
                <li><a href="teachers.php"><i class="fa-solid fa-chalkboard-user"></i> <?php echo t('nav_only_teachers'); ?></a></li>
                <li><a href="staffs.php"><i class="fa-solid fa-user-tie"></i> <?php echo t('nav_only_staffs'); ?></a></li>
                <li><a href="committee.php"><i class="fa-solid fa-users-gear"></i> <?php echo t('nav_committee'); ?></a></li>
                <li><a href="about.php"><i class="fa-solid fa-building-columns"></i> <?php echo t('nav_about'); ?></a></li>
                <li><a href="notices.php"><i class="fa-solid fa-bullhorn"></i> <?php echo t('nav_notice'); ?></a></li>
                <li><a href="careers.php"><i class="fa-solid fa-briefcase"></i> <?php echo t('nav_career'); ?></a></li>
            </ul>
        </div>

        <div class="std-ftr-col">
            <h4><?php echo t('portals_label'); ?></h4>
            <ul class="std-ftr-list">
                <?php if ($ftr_admission_on): ?>
                    <li><a href="admission_form.php"><i class="fa-solid fa-file-signature"></i> <?php echo t('admission_apply_btn'); ?></a></li>
                <?php endif; ?>
                <li><a href="academics.php#downloads"><i class="fa-solid fa-file-arrow-down"></i> <?php echo t('nav_syllabus_downloads'); ?></a></li>
                <li><a href="academic_result.php"><i class="fa-solid fa-square-poll-vertical"></i> <?php echo t('nav_result_academic'); ?></a></li>
                <li><a href="result_statistics.php"><i class="fa-solid fa-chart-column"></i> <?php echo t('nav_result_stats'); ?></a></li>
                <li><a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>"><i class="fa-solid fa-user-graduate"></i> <?php echo t('login_student'); ?></a></li>
                <li><a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>"><i class="fa-solid fa-chalkboard"></i> <?php echo t('login_teacher'); ?></a></li>
                <li><a href="admin/index.php"><i class="fa-solid fa-user-shield"></i> <?php echo t('login_admin'); ?></a></li>
            </ul>
        </div>

        <div class="std-ftr-col">
            <h4><?php echo t('address_heading'); ?></h4>
            <p style="font-size:13.5px;line-height:1.7;margin:0 0 8px;"><i class="fa-solid fa-location-dot" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_addr; ?></p>
            <p style="font-size:13.5px;margin:0 0 8px;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_phone; ?></p>
            <?php if ($ftr_email !== ''): ?>
                <p style="font-size:13.5px;margin:0 0 10px;"><i class="fa-solid fa-envelope" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_email; ?></p>
            <?php endif; ?>
            <div style="display:flex;gap:12px;flex-wrap:wrap;">
                <a href="branches.php" style="color:#fde68a;font-size:13px;font-weight:700;text-decoration:none;"><i class="fa-solid fa-sitemap"></i> <?php echo t('nav_branches'); ?></a>
                <a href="contact.php" style="color:#fde68a;font-size:13px;font-weight:700;text-decoration:none;"><i class="fa-solid fa-paper-plane"></i> <?php echo t('nav_contact'); ?></a>
            </div>
        </div>
    </div>
    <div class="std-ftr-bottom" style="display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:10px 18px;">
        <span>&copy; <?php echo date('Y'); ?> <?php echo $ftr_name; ?> — <?php echo t('all_rights_reserved'); ?> | Polytechnic &amp; Institutional Portal</span>
        <?php echo erp_render_agency_footer_credit('dark'); ?>
    </div>
</footer>
