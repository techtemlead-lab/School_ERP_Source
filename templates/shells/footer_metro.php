<?php
/**
 * templates/shells/footer_metro.php
 * Metro — Compact Corporate Dock Footer
 */
?>
<style>
.mtr-site-footer {
    background: #111827; color: #d1d5db; margin-top: 52px; border-top: 4px solid var(--pub-accent);
}
.mtr-ftr-inner {
    max-width: 1220px; margin: 0 auto; padding: 36px 20px 26px;
    display: grid; grid-template-columns: 1.4fr 1fr 1fr; gap: 28px; align-items: start;
}
.mtr-ftr-chips { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
.mtr-ftr-chip {
    background: rgba(255,255,255,0.08); color: #f8fafc; text-decoration: none; padding: 7px 12px;
    border-radius: 8px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px;
}
.mtr-ftr-chip:hover { background: var(--pub-primary); color: var(--pub-on-primary); }
.mtr-ftr-bottom {
    background: #090d16; padding: 13px 20px; text-align: center; font-size: 12.5px; color: #9ca3af;
}
@media (max-width: 820px) { .mtr-ftr-inner { grid-template-columns: 1fr; } }
</style>

<footer class="mtr-site-footer">
    <div class="mtr-ftr-inner">
        <div>
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px;">
                <?php if ($ftr_logo !== ''): ?>
                    <img src="<?php echo $ftr_logo; ?>" alt="<?php echo $ftr_name; ?>" class="ws-logo" style="max-height:50px;" data-logo-shape="<?php echo $ftr_logo_shape; ?>">
                <?php endif; ?>
                <div>
                    <div style="font-size:17px;font-weight:800;color:#ffffff;"><?php echo $ftr_name; ?></div>
                    <?php if ($ftr_slogan !== ''): ?><div style="font-size:12px;color:#9ca3af;"><?php echo $ftr_slogan; ?></div><?php endif; ?>
                </div>
            </div>
            <p style="font-size:13px;color:#9ca3af;margin:0 0 8px;"><i class="fa-solid fa-location-dot" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_addr; ?></p>
            <p style="font-size:13px;color:#d1d5db;margin:0;"><i class="fa-solid fa-phone" style="color:var(--pub-accent);margin-right:6px;"></i><?php echo $ftr_phone; ?></p>
        </div>

        <div>
            <h4 style="color:#ffffff;font-size:14px;font-weight:800;margin:0 0 8px;"><?php echo t('quick_links'); ?></h4>
            <div class="mtr-ftr-chips">
                <a href="teachers.php" class="mtr-ftr-chip"><?php echo t('nav_only_teachers'); ?></a>
                <a href="staffs.php" class="mtr-ftr-chip"><?php echo t('nav_only_staffs'); ?></a>
                <a href="academics.php#downloads" class="mtr-ftr-chip"><?php echo t('nav_syllabus_downloads'); ?></a>
                <a href="notices.php" class="mtr-ftr-chip"><?php echo t('nav_notice'); ?></a>
                <a href="news.php" class="mtr-ftr-chip"><?php echo t('nav_news'); ?></a>
                <a href="contact.php" class="mtr-ftr-chip"><?php echo t('nav_contact'); ?></a>
            </div>
        </div>

        <div>
            <h4 style="color:#ffffff;font-size:14px;font-weight:800;margin:0 0 8px;"><?php echo t('quick_portals_title'); ?></h4>
            <div class="mtr-ftr-chips">
                <?php if ($ftr_admission_on): ?>
                    <a href="admission_form.php" class="mtr-ftr-chip" style="background:var(--pub-accent);color:var(--pub-on-accent);"><?php echo t('admission_apply_btn'); ?></a>
                <?php endif; ?>
                <a href="academic_result.php" class="mtr-ftr-chip"><?php echo t('nav_result_academic'); ?></a>
                <a href="result_statistics.php" class="mtr-ftr-chip"><?php echo t('nav_result_stats'); ?></a>
                <a href="<?php echo erp_is_demo() ? '/student/' : 'student/login.php'; ?>" class="mtr-ftr-chip"><?php echo t('student_short'); ?></a>
                <a href="<?php echo erp_is_demo() ? '/teacher/' : 'teacher/login.php'; ?>" class="mtr-ftr-chip"><?php echo t('teacher_short'); ?></a>
                <a href="admin/index.php" class="mtr-ftr-chip"><?php echo t('admin_short'); ?></a>
            </div>
        </div>
    </div>
    <div class="mtr-ftr-bottom" style="display:flex;justify-content:center;align-items:center;flex-wrap:wrap;gap:10px 18px;">
        <span>&copy; <?php echo date('Y'); ?> <?php echo $ftr_name; ?> — <?php echo t('all_rights_reserved'); ?> | <?php echo t('eiin_label'); ?>: <?php echo htmlspecialchars(!empty($inst['eiin_no']) ? (string) $inst['eiin_no'] : '123456', ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($inst['emis_no'])): ?> | <?php echo t('emis_label'); ?>: <?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></span>
        <?php echo erp_render_agency_footer_credit('dark'); ?>
    </div>
</footer>
