<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_admission_slip')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_admission_slip.php - Enterprise Multi-Size Admission Slip (4 Layouts)
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

function apsv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$aps_layouts = [
    'classic'              => 'Classic Formal Slip (Portrait A4)',
    'modern_executive'     => 'Modern Executive (Pill + QR)',
    'dual_counterfoil'     => 'Dual 2-Up (Office Copy + Applicant Copy)',
    'compact_a5_landscape' => 'Compact A5 Landscape Card',
];
$aps_layout = isset($aps_layouts[$_GET['layout'] ?? '']) ? (string) $_GET['layout'] : 'classic';
$aps_color  = (($_GET['color'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$show_powered = erp_branding_resolve_show('certificate_suite', true);

try {
    $aps_col_chk = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'institute_settings' AND COLUMN_NAME = 'website'"
    );
    $aps_col_chk->execute();
    if (!$aps_col_chk->fetch()) {
        $pdo->exec("ALTER TABLE institute_settings ADD COLUMN website VARCHAR(255) NULL");
    }
} catch (Throwable $e) {}

$id = (int) ($_GET['id'] ?? 0);
$student = null;
if ($id > 0) {
    $aps_where = ['s.id = ?'];
    $aps_params = [$id];
    branch_apply_filter($aps_where, $aps_params, 's.branch_id');
    $stmt = $pdo->prepare(
        "SELECT s.*, c.class_name, sh.shift_name, sec.section_name, ses.session_name, g.group_name, m.medium_name
         FROM students s
         LEFT JOIN academic_classes c ON c.id = s.class_id
         LEFT JOIN academic_shifts sh ON sh.id = s.shift_id
         LEFT JOIN academic_sections sec ON sec.id = s.section_id
         LEFT JOIN academic_sessions ses ON ses.id = s.session_id
         LEFT JOIN academic_groups g ON g.id = s.group_id
         LEFT JOIN academic_mediums m ON m.id = c.medium_id
         WHERE " . implode(' AND ', $aps_where)
    );
    $stmt->execute($aps_params);
    $student = $stmt->fetch();
}

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch();
if (!$inst) { $inst = ['institute_name' => '', 'phone_number' => '', 'logo_path' => null, 'website' => '']; }
$fr_bid2 = branch_current_id();
if ($fr_bid2 !== null) {
    $branch_stmt2 = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $branch_stmt2->execute([$fr_bid2]);
    $branch = $branch_stmt2->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$aps_paper = $aps_layout === 'compact_a5_landscape' ? 'A5' : 'A4';
$aps_ori   = $aps_layout === 'compact_a5_landscape' ? 'landscape' : 'portrait';
$is_compact_or_2up = in_array($aps_layout, ['dual_counterfoil', 'compact_a5_landscape'], true);
?>
<style>
    <?php echo dt_page_print_css($aps_paper, $aps_ori, $aps_layout === 'dual_counterfoil' ? 'narrow' : 'normal'); ?>
    @media print {
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        body { background: #fff !important; }
        .aps-card { box-shadow: none !important; }
    }
    .aps-wrap { max-width: <?php echo $aps_layout === 'compact_a5_landscape' ? '200mm' : '820px'; ?>; margin: 0 auto; }
    .aps-wrap.dt-grayscale { filter: grayscale(100%) contrast(108%); }
    .aps-card { background: #fff; border: 1px solid #e0e4e8; border-radius: 6px; padding: <?php echo $aps_layout === 'dual_counterfoil' ? '14px 20px' : '24px 28px'; ?>; position: relative; display: flex; flex-direction: column; box-sizing: border-box; min-height: <?php echo $aps_layout === 'compact_a5_landscape' ? '128mm' : '134mm'; ?>; page-break-inside: avoid; break-inside: avoid; }
    .aps-wrap .dt-cut-line { margin: 6px 0 !important; }
    .aps-header { text-align: center; }
    .aps-logo { position: absolute; left: 20px; top: 18px; max-width: 56px; max-height: 56px; object-fit: contain; }
    .aps-photo { position: absolute; right: 20px; top: 18px; width: 66px; height: 76px; border: 1px solid #ccc; object-fit: cover; background: #eee; }
    .aps-photo-placeholder { position: absolute; right: 20px; top: 18px; width: 66px; height: 76px; border: 1px solid #ccc; background: #eee; display: flex; align-items: center; justify-content: center; color: #aaa; font-size: 26px; }
    .aps-school-name { color: #0a2540; font-weight: 800; font-size: 20px; margin: 2px 0; }
    .aps-school-meta { font-size: 12px; color: #555; margin: 1px 0; }
    .aps-slip-title { margin-top: 12px; font-weight: 700; text-decoration: underline; font-size: 15px; }
    table.aps-table { width: 100%; border-collapse: collapse; margin-top: 14px; font-size: 13px; }
    table.aps-table td { border: 1px solid #d7dde3; padding: <?php echo $aps_layout === 'dual_counterfoil' ? '6px 10px' : '9px 13px'; ?>; }
    table.aps-table td.aps-label { background: #f1f6fb; font-weight: 700; width: 22%; }
    .aps-sign { text-align: center; margin-top: <?php echo $is_compact_or_2up ? '36px' : '46px'; ?>; padding-top: 5px; border-top: 1px solid #333; width: 210px; margin-left: auto; font-size: 12px; color: #333; }
    .aps-card.tpl-modern_executive, .aps-card.tpl-dual_counterfoil, .aps-card.tpl-compact_a5_landscape {
        border: 1.5px solid #cbd5e1; border-top: 5px solid #1e3a8a; border-radius: 8px; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.08);
    }
    .aps-card.tpl-modern_executive table.aps-table td.aps-label,
    .aps-card.tpl-compact_a5_landscape table.aps-table td.aps-label { background: #eff6ff; color: #1e3a8a; }
    .aps-footer-row { display: flex; justify-content: space-between; align-items: flex-end; margin-top: auto; padding-top: 10px; page-break-inside: avoid; break-inside: avoid; }
</style>

<div class="aps-wrap <?php echo $aps_color === 'grayscale' ? 'dt-grayscale' : ''; ?>">
<?php if (!$student): ?>
    <div class="alert alert-danger">Applicant খুঁজে পাওয়া যায়নি।</div>
    <a href="index.php?page=admission_applicants" class="btn btn-outline-secondary btn-sm no-print"><i class="fa-solid fa-arrow-left"></i> Applicant List</a>
<?php else:
    $aps_qr_payload = 'ADMS|' . ($student['student_id'] ?? $id) . '|S:' . ($student['session_name'] ?? '');
    $render_slip_card = static function (string $copy_lbl = '') use ($aps_layout, $inst, $branch, $student, $aps_qr_payload, $show_powered, $is_compact_or_2up): string {
        $is_classic = ($aps_layout === 'classic');
        ob_start(); ?>
        <div class="aps-card tpl-<?php echo apsv($aps_layout); ?>">
            <?php if (!empty($inst['logo_path'])): ?><img src="../<?php echo apsv($inst['logo_path']); ?>" class="aps-logo" alt=""><?php endif; ?>
            <?php if (!empty($student['photo_path'])): ?>
                <img src="../<?php echo apsv($student['photo_path']); ?>" class="aps-photo" alt="">
            <?php else: ?>
                <div class="aps-photo-placeholder">&#128100;</div>
            <?php endif; ?>

            <div class="aps-header">
                <div class="aps-school-name"><?php echo apsv($inst['institute_name']); ?></div>
                <?php if ($branch && !empty($branch['address'])): ?>
                    <div class="aps-school-meta">(<?php echo apsv($branch['address']); ?><?php echo $branch['city'] ? ', ' . apsv($branch['city']) : ''; ?><?php echo $branch['zip_code'] ? '-' . apsv($branch['zip_code']) : ''; ?>)</div>
                <?php endif; ?>
                <?php $phone = $inst['phone_number'] ?: ($branch['phone'] ?? ''); ?>
                <?php if ($phone): ?><div class="aps-school-meta">Phone: <?php echo apsv($phone); ?></div><?php endif; ?>
                <?php if ($is_classic): ?>
                    <div class="aps-slip-title">Admission Slip for Session : <?php echo apsv($student['session_name']); ?></div>
                <?php else: ?>
                    <div class="mt-2"><?php echo dt_ribbon_badge('Admission Slip — Session ' . ($student['session_name'] ?? '') . ($copy_lbl ? ' (' . $copy_lbl . ')' : ''), 'linear-gradient(135deg, #1d4ed8, #1e3a8a)'); ?></div>
                <?php endif; ?>
            </div>

            <table class="aps-table">
                <tr>
                    <td class="aps-label">Applicant ID</td><td><strong><?php echo apsv($student['student_id']); ?></strong></td>
                    <td class="aps-label">Applicant Name</td><td><strong><?php echo apsv($student['name_en']); ?></strong></td>
                </tr>
                <tr>
                    <td class="aps-label">Medium / Shift</td><td><?php echo apsv(($student['medium_name'] ?: 'N/A') . ' / ' . ($student['shift_name'] ?: '-')); ?></td>
                    <td class="aps-label">Class / Roll</td><td><?php echo apsv($student['class_name'] ?? '-'); ?> &bull; <?php echo $student['roll_no'] !== '' ? apsv($student['roll_no']) : 'Pending'; ?></td>
                </tr>
                <tr>
                    <td class="aps-label">Section / Group</td><td><?php echo apsv(($student['section_name'] ?: '-') . ' / ' . ($student['group_name'] ?: 'N/A')); ?></td>
                    <td class="aps-label">Mobile / Status</td><td><?php echo apsv(($student['mobile'] ?: $student['guardian_phone']) . ' — ' . $student['status']); ?></td>
                </tr>
            </table>

            <div class="aps-footer-row">
                <div>
                    <?php if (!$is_classic): ?>
                        <?php echo dt_qr_img($aps_qr_payload, 56); ?>
                        <div style="font-size:9px;color:#64748b;margin-top:2px;">Verify Slip</div>
                    <?php endif; ?>
                </div>
                <div class="aps-sign">Signature of Authority</div>
            </div>
            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $show_powered, 'size' => ($is_compact_or_2up ? 'half' : 'full'), 'class' => 'mt-2']); ?>
        </div>
        <?php return (string) ob_get_clean();
    };
?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print flex-wrap gap-2">
        <a href="index.php?page=admission_applicants" class="btn btn-outline-secondary btn-sm"><i class="fa-solid fa-arrow-left"></i> Applicant List</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select id="apsLayoutSelect" class="form-select form-select-sm" style="width:auto;" onchange="apsNav('layout', this.value)">
                <?php foreach ($aps_layouts as $lk => $ll): ?>
                    <option value="<?php echo apsv($lk); ?>" <?php echo $aps_layout === $lk ? 'selected' : ''; ?>><?php echo apsv($ll); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="apsNav('color', this.value)">
                <option value="color" <?php echo $aps_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $aps_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <button type="button" class="btn btn-primary btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
        </div>
    </div>
    <script>
        function apsNav(k, v) {
            const u = new URL(window.location.href);
            u.searchParams.set(k, v);
            window.location.href = u.toString();
        }
    </script>

    <?php if ($aps_layout === 'dual_counterfoil'): ?>
        <?php echo $render_slip_card('Applicant Copy'); ?>
        <?php echo dt_counterfoil_cut_line_svg('CUT HERE — OFFICE ADMISSION ARCHIVE STUB BELOW'); ?>
        <?php echo $render_slip_card('Office Copy'); ?>
    <?php else: ?>
        <?php echo $render_slip_card(); ?>
    <?php endif; ?>
    <?php echo dt_qr_script(); ?>
<?php endif; ?>
</div>
