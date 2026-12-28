<?php
/**
 * templates/shells/footer_govt.php
 * Govt Theme-1 — Bangladesh National Portal Standard Footer
 */
?>
<style>
.gt-site-footer { border-top: 3px solid var(--pub-primary); background: #f8fafc; padding: 26px 16px; margin-top: 44px; color: #334155; }
.gt-ftr-grid { max-width: 1160px; margin: 0 auto; display: flex; justify-content: space-between; gap: 24px; flex-wrap: wrap; font-size: 13.5px; }
.gt-ftr-col { flex: 1; min-width: 240px; }
.gt-ftr-col.right { text-align: right; }
.gt-ftr-col a { color: #1a5fa8; text-decoration: none; font-weight: 600; }
.gt-ftr-col a:hover { text-decoration: underline; }
@media (max-width: 768px) { .gt-ftr-col.right { text-align: left; } }
</style>

<footer class="gt-site-footer">
    <div class="gt-ftr-grid">
        <div class="gt-ftr-col">
            <strong><?php echo t('address_heading'); ?>:</strong>
            <p style="margin:4px 0;"><?php echo $ftr_addr; ?></p>
            <p style="margin:4px 0;"><?php echo t('helpline_colon'); ?> <?php echo $ftr_phone; ?></p>
            <?php if ($ftr_email !== ''): ?>
                <p style="margin:4px 0;"><?php echo t('email_colon'); ?> <a href="mailto:<?php echo $ftr_email; ?>"><?php echo $ftr_email; ?></a></p>
            <?php endif; ?>
        </div>
        <div class="gt-ftr-col right">
            <strong><?php echo $ftr_name; ?></strong>
            <p style="margin:6px 0;">
                <a href="teachers.php"><?php echo t('nav_only_teachers'); ?></a> |
                <a href="staffs.php"><?php echo t('nav_only_staffs'); ?></a> |
                <a href="notices.php"><?php echo t('nav_notice'); ?></a> |
                <a href="branches.php"><?php echo t('nav_branches'); ?></a> |
                <a href="contact.php"><?php echo t('nav_contact'); ?></a>
            </p>
            <p style="margin:4px 0;color:#64748b;"><?php echo t('all_rights_reserved'); ?> &copy; <?php echo date('Y'); ?> | <?php echo t('eiin_label'); ?>: <?php echo htmlspecialchars(!empty($inst['eiin_no']) ? (string) $inst['eiin_no'] : '123456', ENT_QUOTES, 'UTF-8'); ?><?php if (!empty($inst['emis_no'])): ?> | <?php echo t('emis_label'); ?>: <?php echo htmlspecialchars((string) $inst['emis_no'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?></p>
            <div style="margin-top:8px;"><?php echo erp_render_agency_footer_credit('light'); ?></div>
        </div>
    </div>
</footer>
