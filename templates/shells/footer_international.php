<?php
/**
 * templates/shells/footer_international.php
 * International — Editorial Minimalist Split CTA & Campus Footer
 */
?>
<style>
.intl-site-footer { background: #0f172a; color: #cbd5e1; margin-top: 64px; }
.intl-ftr-cta-band {
    background: var(--pub-primary); color: var(--pub-on-primary); padding: 34px 5%;
}
.intl-ftr-cta-inner {
    max-width: 1200px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 18px;
}
.intl-ftr-cols {
    max-width: 1200px; margin: 0 auto; padding: 42px 20px 30px;
    display: grid; grid-template-columns: 1.5fr 1fr 1fr; gap: 32px;
}
.intl-ftr-cols h4 { color: #ffffff; font-size: 13px; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 14px; }
.intl-ftr-cols ul { list-style: none; padding: 0; margin: 0; display: grid; gap: 9px; }
.intl-ftr-cols a { color: #cbd5e1; text-decoration: none; font-size: 13.5px; }
.intl-ftr-cols a:hover { color: #ffffff; text-decoration: underline; }
.intl-ftr-bar { max-width: 1200px; margin: 0 auto; padding: 16px 20px 26px; border-top: 1px solid rgba(255,255,255,0.1); display: flex; justify-content: space-between; flex-wrap: wrap; gap: 10px; font-size: 12.5px; color: #94a3b8; }
@media (max-width: 820px) { .intl-ftr-cols { grid-template-columns: 1fr; } }
</style>

<footer class="intl-site-footer">
    <div class="intl-ftr-cta-band">
        <div class="intl-ftr-cta-inner">
            <div>
                <h3 style="margin:0 0 4px;font-size:21px;font-weight:800;"><?php echo t('admissions_cta_title'); ?></h3>
                <p style="margin:0;font-size:14px;opacity:0.9;"><?php echo t('admissions_cta_desc'); ?></p>
            </div>
            <div style="display:flex;gap:12px;flex-wrap:wrap;">
                <?php if ($ftr_admission_on): ?>
                    <a href="admission_form.php" class="pub-btn pub-btn-accent"><?php echo t('admission_apply_btn'); ?></a>
                <?php endif; ?>
                <a href="contact.php" class="pub-btn" style="background:rgba(255,255,255,0.16);color:#ffffff;"><?php echo t('contact_office_btn'); ?></a>
            </div>
        </div>
    </div>

    <div class="intl-ftr-cols">
        <div>
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                <?php if ($ftr_logo !== ''): ?>
                    <img src="<?php echo $ftr_logo; ?>" alt="<?php echo $ftr_name; ?>" class="ws-logo" style="max-height:52px;" data-logo-shape="<?php echo $ftr_logo_shape; ?>">
                <?php endif; ?>
                <strong style="font-size:18px;color:#ffffff;"><?php echo $ftr_name; ?></strong>
            </div>
            <p style="font-size:13.5px;line-height:1.75;color:#94a3b8;margin:0 0 12px;"><?php echo $ftr_addr; ?></p>
            <p style="font-size:13.5px;margin:0;"><?php echo $ftr_phone; ?><?php echo $ftr_email !== '' ? ' · ' . $ftr_email : ''; ?></p>
        </div>
        <div>
            <h4><?php echo t('nav_discover'); ?></h4>
            <ul>
                <li><a href="academics.php"><?php echo t('nav_programs'); ?></a></li>
                <li><a href="teachers.php"><?php echo t('nav_only_teachers'); ?></a></li>
                <li><a href="gallery.php"><?php echo t('nav_campus_life'); ?></a></li>
                <li><a href="events.php"><?php echo t('nav_events'); ?></a></li>
                <li><a href="notices.php"><?php echo t('nav_notice'); ?></a></li>
            </ul>
        </div>
        <div>
            <h4><?php echo t('portals_label'); ?></h4>
            <ul>
                <li><a href="academic_result.php"><?php echo t('nav_result_academic'); ?></a></li>
                <li><a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>"><?php echo t('login_student'); ?></a></li>
                <li><a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>"><?php echo t('login_teacher'); ?></a></li>
                <li><a href="admin/index.php"><?php echo t('login_admin'); ?></a></li>
                <li><a href="branches.php"><?php echo t('nav_branches'); ?></a></li>
            </ul>
        </div>
    </div>
    <div class="intl-ftr-bar" style="align-items:center;">
        <span>&copy; <?php echo date('Y'); ?> <?php echo $ftr_name; ?> — <?php echo t('all_rights_reserved'); ?> | <?php echo t('eiin_label'); ?>: <?php echo htmlspecialchars(!empty($inst['eiin_no']) ? (string) $inst['eiin_no'] : '123456', ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($inst['emis_no'])): ?> | <?php echo t('emis_label'); ?>: <?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></span>
        <?php echo erp_render_agency_footer_credit('dark'); ?>
    </div>
</footer>
