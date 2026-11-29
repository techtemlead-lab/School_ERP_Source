<?php
/**
 * templates/shells/footer_vibrant.php
 * Vibrant — Rounded Bento Card Campus Footer
 */
?>
<style>
.vib-site-footer { padding: 40px 20px 28px; margin-top: 32px; }
.vib-bento-footer {
    max-width: 1220px; margin: 0 auto; background: #0f172a; color: #cbd5e1;
    border-radius: 26px; padding: 36px 30px 24px; box-shadow: 0 18px 42px rgba(15,23,42,0.16);
}
.vib-ftr-grid { display: grid; grid-template-columns: 1.4fr 1fr 1fr; gap: 26px; }
.vib-ftr-card { background: rgba(255,255,255,0.06); border-radius: 18px; padding: 18px; }
.vib-ftr-card h4 { margin: 0 0 12px; color: #ffffff; font-size: 15px; font-weight: 800; }
.vib-ftr-card ul { list-style: none; padding: 0; margin: 0; display: grid; gap: 8px; }
.vib-ftr-card a { color: #e2e8f0; text-decoration: none; font-size: 13.5px; font-weight: 600; }
.vib-ftr-card a:hover { color: var(--pub-accent); }
.vib-ftr-copy { margin-top: 22px; padding-top: 16px; border-top: 1px solid rgba(255,255,255,0.1); text-align: center; font-size: 12.5px; color: #94a3b8; }
@media (max-width: 840px) { .vib-ftr-grid { grid-template-columns: 1fr; } }
</style>

<footer class="vib-site-footer">
    <div class="vib-bento-footer">
        <div class="vib-ftr-grid">
            <div>
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                    <?php if ($ftr_logo !== ''): ?>
                        <img src="<?php echo $ftr_logo; ?>" alt="<?php echo $ftr_name; ?>" class="ws-logo" style="max-height:54px;" data-logo-shape="<?php echo $ftr_logo_shape; ?>">
                    <?php endif; ?>
                    <div>
                        <div style="font-size:18px;font-weight:800;color:#ffffff;"><?php echo $ftr_name; ?></div>
                        <?php if ($ftr_slogan !== ''): ?><div style="font-size:12.5px;color:#94a3b8;"><?php echo $ftr_slogan; ?></div><?php endif; ?>
                    </div>
                </div>
                <p style="font-size:13.5px;line-height:1.7;color:#94a3b8;margin:0 0 10px;"><?php echo $ftr_addr; ?></p>
                <p style="font-size:13.5px;color:#e2e8f0;margin:0;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_phone; ?></p>
            </div>
            <div class="vib-ftr-card">
                <h4><?php echo t('nav_campus_life'); ?></h4>
                <ul>
                    <li><a href="academics.php"><?php echo t('nav_programs'); ?></a></li>
                    <li><a href="teachers.php"><?php echo t('nav_only_teachers'); ?></a></li>
                    <li><a href="gallery.php"><?php echo t('nav_gallery'); ?></a></li>
                    <li><a href="events.php"><?php echo t('nav_events'); ?></a></li>
                    <li><a href="contact.php"><?php echo t('nav_contact'); ?></a></li>
                </ul>
            </div>
            <div class="vib-ftr-card">
                <h4><?php echo t('quick_portals_title'); ?></h4>
                <ul>
                    <?php if ($ftr_admission_on): ?>
                        <li><a href="admission_form.php"><?php echo t('admission_apply_btn'); ?></a></li>
                    <?php endif; ?>
                    <li><a href="academic_result.php"><?php echo t('nav_result_academic'); ?></a></li>
                    <li><a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>"><?php echo t('login_student'); ?></a></li>
                    <li><a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>"><?php echo t('login_teacher'); ?></a></li>
                    <li><a href="admin/index.php"><?php echo t('login_admin'); ?></a></li>
                </ul>
            </div>
        </div>
        <div class="vib-ftr-copy" style="display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:10px 18px;">
            <span>&copy; <?php echo date('Y'); ?> <?php echo $ftr_name; ?> — <?php echo t('all_rights_reserved'); ?></span>
            <?php echo erp_render_agency_footer_credit('dark'); ?>
        </div>
    </div>
</footer>
