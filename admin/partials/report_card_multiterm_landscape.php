<?php
// admin/partials/report_card_multiterm_landscape.php
// "Multi-Term Grand Final" — Wide landscape multi-term marksheet grouping exam terms side by side
// plus bottom Exam Comparison Summary Table. Shared by result_students_report_card.php & result_final_aggregated_result.php.
$mt_fmt = static function ($n): string {
    if ($n === null || $n === '-' || $n === 'Ab') { return (string) ($n ?? '-'); }
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$mt_e = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$mt_terms = $mt_data['terms'] ?? [];
$mt_subjects = $mt_data['subjects'] ?? [];
$mt_grand = $mt_data['grand'] ?? ['obtained_total' => 0, 'full_total' => 0, 'percentage' => 0, 'gl' => 'F', 'gpa' => 0, 'fail' => true];
$mt_total_sheets = isset($reports) ? count($reports) : (int) ($mt_total_count ?? 1);
$mt_idx = (int) ($rc_idx ?? 0);

$mt_inst_color = !empty($rc_settings['institute_name_color']) ? (string) $rc_settings['institute_name_color'] : '#1e3a8a';
$mt_tbl_head   = !empty($rc_settings['table_header_color']) ? (string) $rc_settings['table_header_color'] : '#0f172a';
$mt_fail_color = !empty($rc_settings['fail_letter_grade_color']) ? (string) $rc_settings['fail_letter_grade_color'] : '#dc2626';
$mt_grand_fail = !empty($mt_grand['fail']);
$mt_grand_pct  = (float) ($mt_grand['percentage'] ?? 0);
$mt_remark = $mt_grand_fail
    ? 'Needs focused support in weak / failed subject(s).'
    : ($mt_grand_pct >= 80 ? 'Outstanding multi-term consistency and excellence.'
        : ($mt_grand_pct >= 65 ? 'Commendable steady performance across terms.'
            : 'Satisfactory overall progress; keep working steadily.'));
?>
<style>
    .mt-sheet {
        width: 280mm; max-width: 100%; min-height: 191mm; margin: 0 auto 20px; background: #fff;
        position: relative; padding: 8mm 9mm; box-sizing: border-box;
        font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a;
        border: 2px solid #1e3a8a; outline: 1px solid #94a3b8; outline-offset: -5px;
        display: flex; flex-direction: column;
    }
    .mt-content { position: relative; z-index: 1; display: flex; flex-direction: column; flex: 1 1 auto; }
    .mt-head {
        display: flex; justify-content: space-between; align-items: center; gap: 12px;
        border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 7px;
    }
    .mt-brand { display: flex; align-items: center; gap: 10px; }
    .mt-logo { max-height: 48px; max-width: 56px; object-fit: contain; }
    .mt-inst h2 { margin: 0; font-size: 17px; font-weight: 800; line-height: 1.15; }
    .mt-inst small { display: block; font-size: 10.5px; color: #475569; margin-top: 1px; }
    .mt-title-area { text-align: center; }
    .mt-title-sub { font-size: 11px; font-weight: 700; color: #334155; margin-top: 3px; }
    .mt-photo-box {
        width: 58px; height: 68px; border: 1.5px solid #1e3a8a; border-radius: 4px; background: #f8fafc;
        overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 9px; color: #94a3b8; flex: 0 0 58px;
    }
    .mt-photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .mt-stu-bar {
        display: flex; flex-wrap: wrap; gap: 4px 16px; background: #f8fafc; border: 1px solid #cbd5e1;
        border-radius: 4px; padding: 5px 10px; margin-bottom: 7px; font-size: 10.8px;
    }
    .mt-stu-bar span { color: #64748b; font-weight: 600; }
    .mt-stu-bar strong { color: #0f172a; }
    .mt-tbl { width: 100%; border-collapse: collapse; font-size: 9.8px; margin-bottom: 8px; }
    .mt-tbl th { color: #fff; border: 1px solid #334155; padding: 3.5px 4px; text-align: center; font-weight: 700; }
    .mt-tbl th.mt-sub-hdr { background: #1e293b; font-size: 8.8px; }
    .mt-tbl th.mt-grand-hdr { background: #0f766e !important; }
    .mt-tbl td { border: 1px solid #cbd5e1; padding: 3px 4px; text-align: center; }
    .mt-tbl td.mt-subj { text-align: left; font-weight: 600; white-space: nowrap; }
    .mt-tbl tbody tr:nth-child(even) { background: #f8fafc; }
    .mt-tbl td.mt-gf-cell { background: #f0fdfa; font-weight: 700; }
    .mt-bottom-grid { display: grid; grid-template-columns: 1.55fr 1fr; gap: 10px; align-items: start; margin-bottom: 8px; }
    .mt-cmp-tbl { width: 100%; border-collapse: collapse; font-size: 9.8px; }
    .mt-cmp-tbl th { background: #e2e8f0; color: #0f172a; border: 1px solid #94a3b8; padding: 3.5px 5px; text-align: center; font-weight: 700; }
    .mt-cmp-tbl td { border: 1px solid #cbd5e1; padding: 3px 5px; text-align: center; }
    .mt-cmp-tbl tr.mt-cmp-grand td { background: #dcfce7; font-weight: 800; color: #14532d; border-top: 1.5px solid #15803d; }
    .mt-side-box { border: 1px solid #cbd5e1; border-radius: 4px; padding: 6px 9px; background: #f8fafc; font-size: 10px; }
    .mt-side-box h6 { margin: 0 0 4px; font-size: 10.5px; font-weight: 800; color: #1e3a8a; border-bottom: 1px solid #e2e8f0; padding-bottom: 2px; }
    .mt-bottom-dock { margin-top: auto; padding-top: 6px; break-inside: avoid; page-break-inside: avoid; }
    .mt-sigs { margin-top: 0; display: flex; justify-content: space-between; gap: 22px; font-size: 10.5px; }
    .mt-sig { flex: 1; text-align: center; }
    .mt-sig-line { margin-top: 44px; border-top: 1px solid #334155; padding-top: 3px; font-weight: 700; color: #1e293b; }
    .mt-foot { margin-top: 6px; padding-top: 4px; border-top: 1px dashed #cbd5e1; display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; font-size: 8.5px; color: #64748b; }
    @media print {
        @page { size: A4 landscape; margin: 6mm; }
        .mt-sheet { width: 100% !important; max-width: none !important; min-height: 191mm !important; box-shadow: none !important; margin: 0 auto !important; display: flex !important; flex-direction: column !important; page-break-inside: avoid; break-inside: avoid; }
        .mt-sig-line { margin-top: 44px !important; }
    }
    body.rc-printing .mt-sheet { width: 100% !important; min-height: 191mm !important; display: flex !important; flex-direction: column !important; }
    body.rc-printing .mt-sig-line { margin-top: 44px !important; }
</style>

<div class="mt-sheet"<?php echo ($mt_idx < $mt_total_sheets - 1) ? ' style="page-break-after: always;"' : ''; ?>>
    <?php if (!empty($RC_WATERMARK)): ?>
        <?php echo dt_watermark_html(!empty($inst_logo) ? '../' . ltrim((string) $inst_logo, '/') : null, (string) ($inst_display_name ?? ''), 0.05); ?>
    <?php endif; ?>

    <div class="mt-content">
        <div class="mt-head">
            <div class="mt-brand">
                <?php if (!empty($inst_logo)): ?><img class="mt-logo" src="../<?php echo $mt_e($inst_logo); ?>" alt="Logo"><?php endif; ?>
                <div class="mt-inst">
                    <h2 style="color:<?php echo $mt_e($mt_inst_color); ?>;"><?php echo $mt_e($inst_display_name); ?></h2>
                    <?php if (!empty($addr_line)): ?><small><?php echo $mt_e($addr_line); ?><?php echo !empty($inst_eiin) ? ' | EIIN: ' . $mt_e($inst_eiin) : ''; ?></small><?php endif; ?>
                </div>
            </div>
            <div class="mt-title-area">
                <?php echo dt_ribbon_badge('Multi-Term Grand Final Marksheet', 'linear-gradient(135deg, #1e3a8a, #0f766e)'); ?>
                <div class="mt-title-sub">Academic Session : <?php echo $mt_e($sheet_session_name ?? date('Y')); ?></div>
            </div>
            <?php if (!empty($RC_PHOTO_QR)): ?>
            <div class="mt-photo-box">
                <?php if (!empty($student['photo_path'])): ?>
                    <img src="../<?php echo $mt_e($student['photo_path']); ?>" alt="Photo">
                <?php else: ?>
                    Photo
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <div class="mt-stu-bar">
            <div><span>Name:</span> <strong><?php echo $mt_e($student['name_en'] ?? ''); ?></strong></div>
            <div><span>ID:</span> <strong><?php echo $mt_e($student['student_id'] ?? ''); ?></strong></div>
            <?php if (!isset($RC_ROLL) || $RC_ROLL): ?><div><span>Roll:</span> <strong><?php echo $mt_e($student['roll_no'] ?? ''); ?></strong></div><?php endif; ?>
            <div><span>Class:</span> <strong><?php echo $mt_e($student['class_name'] ?? ''); ?></strong></div>
            <?php if (!empty($student['group_name'])): ?><div><span>Group:</span> <strong><?php echo $mt_e($student['group_name']); ?></strong></div><?php endif; ?>
            <div><span>Section:</span> <strong><?php echo $mt_e($student['section_name'] ?? '—'); ?></strong></div>
            <div><span>Shift:</span> <strong><?php echo $mt_e($student['shift_name'] ?? '—'); ?></strong></div>
            <?php if (!empty($RC_MEDIUM) && !empty($student['medium_name'])): ?><div><span>Medium:</span> <strong><?php echo $mt_e($student['medium_name']); ?></strong></div><?php endif; ?>
        </div>

        <table class="mt-tbl">
            <thead>
                <tr style="background:<?php echo $mt_e($mt_tbl_head); ?>;">
                    <th rowspan="2" style="width:26px;">Sl.</th>
                    <th rowspan="2" style="text-align:left;min-width:130px;">Name of Subjects</th>
                    <?php foreach ($mt_terms as $tid => $tmeta): ?>
                        <?php $p_cnt = count($tmeta['parts']); ?>
                        <th colspan="<?php echo $p_cnt + 3; ?>"><?php echo $mt_e($tmeta['name']); ?></th>
                    <?php endforeach; ?>
                    <th colspan="3" class="mt-grand-hdr">Grand Final</th>
                </tr>
                <tr>
                    <?php foreach ($mt_terms as $tid => $tmeta): ?>
                        <?php foreach ($tmeta['parts'] as $pid => $plbl): ?>
                            <th class="mt-sub-hdr"><?php echo $mt_e($plbl); ?></th>
                        <?php endforeach; ?>
                        <th class="mt-sub-hdr">Tot</th>
                        <th class="mt-sub-hdr">LG</th>
                        <th class="mt-sub-hdr">GP</th>
                    <?php endforeach; ?>
                    <th class="mt-sub-hdr mt-grand-hdr">Total</th>
                    <th class="mt-sub-hdr mt-grand-hdr">LG</th>
                    <th class="mt-sub-hdr mt-grand-hdr">GP</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($mt_subjects as $sidx => $sub): ?>
                <tr>
                    <td><?php echo $sidx + 1; ?></td>
                    <td class="mt-subj"><?php echo $mt_e($sub['name']); ?><?php if (!empty($sub['optional'])): ?> <small class="text-muted">(4th)</small><?php endif; ?></td>
                    <?php foreach ($mt_terms as $tid => $tmeta):
                        $st_term = $sub['terms'][$tid] ?? null;
                    ?>
                        <?php foreach ($tmeta['parts'] as $pid => $plbl): ?>
                            <td><?php echo $st_term ? $mt_e($mt_fmt($st_term['parts'][$pid] ?? '-')) : '-'; ?></td>
                        <?php endforeach; ?>
                        <td><strong><?php echo $st_term && empty($st_term['not_taken']) ? $mt_e($mt_fmt($st_term['obtained'])) : '-'; ?></strong></td>
                        <td style="font-weight:700;color:<?php echo ($st_term && !empty($st_term['fail'])) ? $mt_e($mt_fail_color) : '#15803d'; ?>;"><?php echo $st_term ? $mt_e($st_term['gl']) : '-'; ?></td>
                        <td><?php echo $st_term && empty($st_term['not_taken']) ? number_format((float) $st_term['gp'], 2) : '-'; ?></td>
                    <?php endforeach; ?>
                    <?php $gr = $sub['grand'] ?? ['obtained' => 0, 'gl' => '-', 'gp' => 0, 'fail' => false]; ?>
                    <td class="mt-gf-cell"><?php echo $mt_e($mt_fmt($gr['obtained'])); ?></td>
                    <td class="mt-gf-cell" style="color:<?php echo !empty($gr['fail']) ? $mt_e($mt_fail_color) : '#0f766e'; ?>;"><?php echo $mt_e($gr['gl']); ?></td>
                    <td class="mt-gf-cell"><?php echo number_format((float) $gr['gp'], 2); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <div class="mt-bottom-grid">
            <div>
                <table class="mt-cmp-tbl">
                    <thead>
                        <tr>
                            <th style="text-align:left;">Exam Name</th>
                            <th>Total Marks</th>
                            <th>Letter Grade</th>
                            <th>Grade Point</th>
                            <th>Result Status</th>
                            <th>Position</th>
                            <th>Failed Subject(s)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mt_terms as $tid => $tmeta): $ts = $tmeta['summary']; ?>
                        <tr>
                            <td style="text-align:left;font-weight:600;"><?php echo $mt_e($tmeta['name']); ?></td>
                            <td><?php echo $mt_e($mt_fmt($ts['obtained_total'])); ?> / <?php echo $mt_e($mt_fmt($ts['full_total'])); ?></td>
                            <td style="font-weight:700;color:<?php echo !empty($ts['fail']) ? $mt_e($mt_fail_color) : '#15803d'; ?>;"><?php echo $mt_e($ts['gl']); ?></td>
                            <td><?php echo number_format((float) $ts['gpa'], 2); ?></td>
                            <td style="font-weight:700;color:<?php echo !empty($ts['fail']) ? $mt_e($mt_fail_color) : '#15803d'; ?>;"><?php echo !empty($ts['fail']) ? 'Fail' : 'Pass'; ?></td>
                            <td><?php echo $ts['position'] !== null ? $mt_e($ts['position']) : '—'; ?></td>
                            <td><?php echo (int) ($ts['fail_count'] ?? 0); ?></td>
                        </tr>
                        <?php endforeach; ?>
                        <tr class="mt-cmp-grand">
                            <td style="text-align:left;">Grand Final (Aggregated)</td>
                            <td><?php echo $mt_e($mt_fmt($mt_grand['obtained_total'])); ?> / <?php echo $mt_e($mt_fmt($mt_grand['full_total'])); ?></td>
                            <td><?php echo $mt_e($mt_grand['gl']); ?></td>
                            <td><?php echo number_format((float) $mt_grand['gpa'], 2); ?></td>
                            <td><?php echo $mt_grand_fail ? 'Fail' : 'Pass'; ?></td>
                            <td><?php echo isset($mt_grand_position) && $mt_grand_position !== null ? $mt_e($mt_grand_position) : '—'; ?></td>
                            <td>—</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="mt-side-box">
                <h6>Attendance &amp; Comments</h6>
                <?php if (!isset($RC_ATTEND) || $RC_ATTEND): ?>
                <div style="margin-bottom:4px;">
                    Working Days: <strong><?php echo (int) ($working_days ?? 0); ?></strong> &nbsp;|&nbsp;
                    Present: <strong><?php echo (int) ($present_days ?? 0); ?></strong>
                    <?php if (!isset($RC_SHOW_ABSENT) || $RC_SHOW_ABSENT): ?>
                        &nbsp;|&nbsp; Absent: <strong><?php echo (int) ($absent_days ?? 0); ?></strong>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if (!isset($RC_REMARKS) || $RC_REMARKS): ?>
                <div style="color:<?php echo $mt_grand_fail ? $mt_e($mt_fail_color) : '#14532d'; ?>;font-weight:600;">
                    Comments: <?php echo $mt_e($mt_remark); ?>
                </div>
                <?php endif; ?>
                <?php if (!empty($RC_DISCIPLINE)): ?>
                <div style="margin-top:4px;color:#475569;">Discipline &amp; Cleanliness: ___________________</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="mt-bottom-dock">
            <div class="mt-sigs">
                <div class="mt-sig"><div class="mt-sig-line">Guardian's Signature</div></div>
                <div class="mt-sig"><div class="mt-sig-line"><?php echo $mt_e($rc_settings['left_signature'] ?? "Class Teacher's Signature"); ?></div></div>
                <div class="mt-sig"><div class="mt-sig-line"><?php echo $mt_e($rc_settings['right_signature'] ?? "Principal's Signature"); ?></div></div>
            </div>

            <div class="mt-foot">
                <span>Generated on <?php echo date('d M, Y'); ?></span>
                <div style="flex:1;"><?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => $rc_show_powered ?? true, 'size' => 'full']); ?></div>
            </div>
        </div>
    </div>
</div>
