<?php
// admin/partials/report_card_custom_columns.php
// "Custom Column Breakdown" — Dynamic marksheet with selectable mark components & summary columns.
$cc_fmt = static function ($n): string {
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$cc_cols      = $selected_cols ?? rc_default_custom_columns();
$cc_avail     = $rc_avail_cols ?? [];
$cc_cells     = $cc_resolved['cells'] ?? [];
$cc_col_full  = $cc_resolved['col_full'] ?? [];
$cc_highest   = $rep['subject_highest'] ?? ($subject_highest_map ?? []);
$cc_landscape = count($cc_cols) > 10;

$cc_inst_color = !empty($rc_settings['institute_name_color']) ? (string) $rc_settings['institute_name_color'] : '#1e3a8a';
$cc_tbl_head   = !empty($rc_settings['table_header_color']) ? (string) $rc_settings['table_header_color'] : '#1e3a8a';
$cc_tbl_foot   = !empty($rc_settings['table_footer_color']) ? (string) $rc_settings['table_footer_color'] : '#eff6ff';
$cc_fail_color = !empty($rc_settings['fail_letter_grade_color']) ? (string) $rc_settings['fail_letter_grade_color'] : '#dc2626';
$cc_body_fs    = max(10, min(16, (int) ($rc_settings['body_font_size'] ?? 12)));
$cc_show_pow   = isset($rc_show_powered) ? (bool) $rc_show_powered : true;

$cc_failed_names = [];
foreach ($subject_rows as $sr_item) {
    if (!empty($sr_item['fail']) && empty($sr_item['optional'])) {
        $cc_failed_names[] = $sr_item['name'];
    }
}
$cc_remark_txt = trim((string) ($overall_remarks ?? ''));
if ($cc_remark_txt === '') {
    if ($overall_fail) {
        $cc_remark_txt = 'Needs improvement in failed subject(s).';
    } elseif ($percentage >= 80) {
        $cc_remark_txt = 'Excellent academic performance.';
    } elseif ($percentage >= 70) {
        $cc_remark_txt = 'Very good academic progress.';
    } elseif ($percentage >= 60) {
        $cc_remark_txt = 'Good and steady performance.';
    } elseif ($percentage >= 50) {
        $cc_remark_txt = 'Satisfactory. More effort recommended.';
    } else {
        $cc_remark_txt = 'Fair performance. Needs additional practice.';
    }
}

$cc_summary_keys = ['full_marks', 'highest_marks', 'total', 'percentage', 'letter_grade', 'grade_point', 'gpa', 'remarks'];
$cc_comp_totals = [];
$cc_comp_fulls  = [];
foreach ($cc_cols as $ck) {
    if (in_array($ck, $cc_summary_keys, true)) { continue; }
    $cc_comp_totals[$ck] = 0.0;
    $cc_comp_fulls[$ck]  = 0.0;
    foreach ($subject_rows as $sr_item) {
        if (!empty($sr_item['not_taken']) || !empty($sr_item['optional'])) { continue; }
        $c = $cc_cells[(int) $sr_item['subject_id']][$ck] ?? null;
        if ($c && !empty($c['applicable'])) {
            $cc_comp_fulls[$ck] += (float) ($c['full'] ?? 0);
            if ($c['value'] !== null && empty($c['absent'])) {
                $cc_comp_totals[$ck] += (float) $c['value'];
            }
        }
    }
}
$cc_n_rows = max(1, count($subject_rows));
?>
<style>
    .cc-sheet {
        width: <?php echo $cc_landscape ? '280mm' : '194mm'; ?>;
        max-width: 100%;
        min-height: <?php echo $cc_landscape ? '191mm' : '278mm'; ?>;
        margin: 0 auto 20px;
        background: #ffffff;
        position: relative;
        padding: 9mm 10mm 8mm;
        box-sizing: border-box;
        font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif;
        color: #1e293b;
        border: 2px solid #1e3a8a;
        outline: 1px solid #94a3b8;
        outline-offset: -6px;
        display: flex;
        flex-direction: column;
    }
    .cc-content { position: relative; z-index: 2; display: flex; flex-direction: column; flex: 1 1 auto; }
    .cc-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 10px; }
    .cc-photo-col { width: 88px; flex: 0 0 88px; text-align: center; }
    .cc-photo-box {
        width: 78px; height: 92px; margin: 0 auto; border: 1.5px solid #1e3a8a; border-radius: 4px;
        padding: 2px; background: #fff; display: flex; align-items: center; justify-content: center;
        overflow: hidden; font-size: 10px; color: #94a3b8;
    }
    .cc-photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .cc-qr-wrap { margin-top: 5px; display: flex; justify-content: center; }
    .cc-qr-wrap canvas, .cc-qr-wrap img { width: 52px !important; height: 52px !important; }
    .cc-center { flex: 1; min-width: 0; text-align: center; padding: 0 4px; }
    .cc-crest { max-height: 54px; max-width: 72px; object-fit: contain; margin-bottom: 4px; }
    .cc-banner { width: 100%; max-height: 66px; object-fit: contain; margin-bottom: 4px; }
    .cc-center h2 { margin: 0; font-size: 18px; font-weight: 800; line-height: 1.18; }
    .cc-addr { font-size: 11px; color: #475569; margin-top: 2px; line-height: 1.25; }
    .cc-pill-wrap { margin-top: 7px; }
    .cc-scale { flex: 0 0 132px; }
    .cc-scale table { width: 100%; border-collapse: collapse; font-size: 9.5px; background: #fff; }
    .cc-scale th { background: #1e3a8a; color: #fff; padding: 2px 4px; border: 1px solid #1e3a8a; font-weight: 700; text-align: center; }
    .cc-scale td { border: 1px solid #cbd5e1; padding: 1.5px 4px; text-align: center; font-weight: 600; }
    .cc-info-box {
        margin: 0 0 10px; border: 1.2px solid #cbd5e1; border-radius: 5px; background: #f8fafc;
        padding: 7px 11px; display: grid; grid-template-columns: 1.35fr 1fr; gap: 6px 16px;
    }
    .cc-kv { width: 100%; border-collapse: collapse; }
    .cc-kv td { padding: 2px 3px; vertical-align: top; line-height: 1.3; }
    .cc-kv td.cc-k { width: 106px; font-weight: 700; color: #334155; white-space: nowrap; }
    .cc-kv td.cc-c { width: 8px; font-weight: 700; }
    .cc-kv td.cc-v { font-weight: 600; color: #0f172a; }
    .cc-marks { width: 100%; border-collapse: collapse; margin-bottom: 10px; background: #fff; }
    .cc-marks th { color: #fff; padding: 6px 5px; font-size: 10.8px; font-weight: 700; border: 1px solid #334155; text-align: center; }
    .cc-marks td { border: 1px solid #cbd5e1; padding: 5px 5px; text-align: center; font-size: 11.2px; }
    .cc-marks td.cc-sub { text-align: left; font-weight: 600; }
    .cc-marks tbody tr:nth-child(even) { background: #f8fafc; }
    .cc-marks tr.cc-total-row td {
        border-top: 2px solid #1e3a8a; border-bottom: 2px solid #1e3a8a;
        font-weight: 800; color: #0f172a; font-size: 11.5px;
    }
    .cc-bottom { display: grid; grid-template-columns: 1.2fr 1fr; gap: 12px; margin-bottom: 10px; }
    .cc-stat-box, .cc-comm-box {
        border: 1.2px solid #cbd5e1; border-radius: 5px; padding: 7px 10px; background: #f8fafc; font-size: 11px;
    }
    .cc-box-title {
        font-size: 10.5px; font-weight: 800; color: #1e3a8a; text-transform: uppercase; letter-spacing: .4px;
        border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; margin-bottom: 5px;
    }
    .cc-stat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 10px; }
    .cc-stat-grid div span { color: #64748b; font-size: 10px; display: block; }
    .cc-stat-grid div b { color: #0f172a; font-size: 11.5px; }
    .cc-bottom-dock { margin-top: auto; padding-top: 10px; break-inside: avoid; page-break-inside: avoid; }
    .cc-sigs { display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; }
    .cc-sig { flex: 1; text-align: center; font-size: 11px; }
    .cc-sig-line { margin-top: 52px; border-top: 1.2px solid #334155; padding-top: 4px; font-weight: 700; color: #1e293b; }
    .cc-foot-meta {
        margin-top: 8px; padding-top: 5px; border-top: 1px dashed #cbd5e1;
        display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; font-size: 10px; color: #64748b;
    }
    @media print {
        .cc-sheet {
            width: 100% !important; max-width: none !important;
            min-height: <?php echo $cc_landscape ? '191mm' : '278mm'; ?> !important;
            box-shadow: none !important; margin: 0 auto !important;
            display: flex !important; flex-direction: column !important;
            page-break-inside: avoid; break-inside: avoid;
        }
        .cc-sig-line { margin-top: 52px !important; }
    }
    body.rc-printing .cc-sheet {
        width: 100% !important; min-height: <?php echo $cc_landscape ? '191mm' : '278mm'; ?> !important;
        display: flex !important; flex-direction: column !important;
    }
    body.rc-printing .cc-sig-line { margin-top: 52px !important; }
</style>

<div class="cc-sheet" style="font-size:<?php echo $cc_body_fs; ?>px;<?php echo ($rc_idx < count($reports) - 1) ? 'page-break-after: always;' : ''; ?>">
    <?php if (!empty($RC_WATERMARK)): ?>
        <?php echo dt_watermark_html(!empty($inst_logo) ? '../' . ltrim((string) $inst_logo, '/') : null, (string) ($inst_display_name ?? ''), 0.05); ?>
    <?php endif; ?>

    <div class="cc-content">
        <div class="cc-top">
            <div class="cc-photo-col">
                <?php if ($RC_PHOTO_QR): ?>
                <div class="cc-photo-box">
                    <?php if (!empty($student['photo_path'])): ?>
                        <img src="../<?php echo rcv($student['photo_path']); ?>" alt="Photo">
                    <?php else: ?>
                        Photo
                    <?php endif; ?>
                </div>
                <div class="cc-qr-wrap">
                    <div id="rcQrBox_<?php echo (int) $rc_idx; ?>"></div>
                </div>
                <?php endif; ?>
            </div>

            <div class="cc-center">
                <?php if (!empty($RC_BANNER) && !empty($inst_banner)): ?>
                    <img class="cc-banner" src="../<?php echo rcv($inst_banner); ?>" alt="Banner">
                <?php elseif (!empty($inst_logo)): ?>
                    <img class="cc-crest" src="../<?php echo rcv($inst_logo); ?>" alt="Crest"><br>
                <?php endif; ?>
                <h2 style="color:<?php echo rcv($cc_inst_color); ?>;"><?php echo rcv($inst_display_name); ?></h2>
                <?php if ($addr_line !== '' || $inst_eiin !== ''): ?>
                    <div class="cc-addr"><?php echo rcv($addr_line); ?><?php echo ($addr_line !== '' && $inst_eiin !== '') ? ' | ' : ''; ?><?php echo $inst_eiin !== '' ? 'EIIN: ' . rcv($inst_eiin) : ''; ?></div>
                <?php endif; ?>
                <?php if ($inst_phone !== '' || !empty($institute['website'])): ?>
                    <div class="cc-addr"><?php echo $inst_phone !== '' ? 'Phone: ' . rcv($inst_phone) : ''; ?><?php echo ($inst_phone !== '' && !empty($institute['website'])) ? ' | ' : ''; ?><?php echo !empty($institute['website']) ? rcv($institute['website']) : ''; ?></div>
                <?php endif; ?>
                <div class="cc-pill-wrap">
                    <?php echo dt_ribbon_badge('Academic Transcript : ' . $term_name . ' ' . $sheet_session_name, 'linear-gradient(135deg, #1e3a8a, #0f766e)'); ?>
                </div>
            </div>

            <div class="cc-scale">
                <table>
                    <thead><tr><th>Interval</th><th>Grade</th><th>GP</th></tr></thead>
                    <tbody>
                        <?php foreach ($grade_bands as $band): ?>
                            <tr>
                                <td><?php echo rcv($cc_fmt($band['mark_from'])); ?>-<?php echo rcv($cc_fmt($band['mark_to'])); ?></td>
                                <td><strong><?php echo rcv($band['grade_letter']); ?></strong></td>
                                <td><?php echo rcv(number_format((float) $band['gpa'], 2)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php
                        $cc_has_f = false;
                        foreach ($grade_bands as $gb) { if (strtoupper((string) ($gb['grade_letter'] ?? '')) === 'F') { $cc_has_f = true; break; } }
                        if (!$cc_has_f):
                            $cc_f_to = $grade_bands ? max(0, (float) end($grade_bands)['mark_from'] - 1) : 32;
                        ?>
                            <tr><td>0-<?php echo rcv($cc_fmt($cc_f_to)); ?></td><td><strong>F</strong></td><td>0.00</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="cc-info-box" style="font-size:<?php echo $cc_body_fs; ?>px;">
            <table class="cc-kv">
                <tr><td class="cc-k">Student's Name</td><td class="cc-c">:</td><td class="cc-v"><strong><?php echo rcv($student['name_en']); ?></strong></td></tr>
                <tr><td class="cc-k">Father's Name</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['father_name'] ?? '—'); ?></td></tr>
                <tr><td class="cc-k">Mother's Name</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['mother_name'] ?? '—'); ?></td></tr>
                <?php if ($RC_ROLL): ?>
                <tr><td class="cc-k">Roll No.</td><td class="cc-c">:</td><td class="cc-v"><strong><?php echo rcv($student['roll_no']); ?></strong></td></tr>
                <?php endif; ?>
                <tr><td class="cc-k">Student's ID</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['student_id']); ?></td></tr>
            </table>
            <table class="cc-kv">
                <tr><td class="cc-k">Class</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['class_name']); ?><?php echo !empty($student['group_name']) ? ' (' . rcv($student['group_name']) . ')' : ''; ?></td></tr>
                <tr><td class="cc-k">Section</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['section_name'] ?: '—'); ?></td></tr>
                <tr><td class="cc-k">Shift</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['shift_name'] ?: '—'); ?></td></tr>
                <?php if ($RC_MEDIUM): ?>
                <tr><td class="cc-k">Medium</td><td class="cc-c">:</td><td class="cc-v"><?php echo rcv($student['medium_name'] ?? '—'); ?></td></tr>
                <?php endif; ?>
                <tr><td class="cc-k">Exam / Session</td><td class="cc-c">:</td><td class="cc-v"><strong><?php echo rcv($term_name); ?> - <?php echo rcv($sheet_session_name); ?></strong></td></tr>
            </table>
        </div>

        <table class="cc-marks">
            <thead>
                <tr style="background:<?php echo rcv($cc_tbl_head); ?>;">
                    <th style="width:34px;">Sl.</th>
                    <th style="text-align:left;">Name of Subjects</th>
                    <?php foreach ($cc_cols as $ck):
                        $clbl = $cc_avail[$ck]['label'] ?? ucfirst(str_replace('_', ' ', $ck));
                        $chint = (!in_array($ck, $cc_summary_keys, true) && isset($cc_col_full[$ck]) && $cc_col_full[$ck] !== null)
                            ? ' (' . $cc_fmt($cc_col_full[$ck]) . ')'
                            : '';
                    ?>
                        <th><?php echo rcv($clbl); ?><?php if ($chint !== ''): ?><br><small style="font-weight:500;opacity:0.9;"><?php echo rcv($chint); ?></small><?php endif; ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php $cc_row_idx = 0; foreach ($subject_rows as $sr):
                    $sid = (int) $sr['subject_id'];
                    $not_taken = !empty($sr['not_taken']);
                ?>
                <tr>
                    <td><?php echo (int) $sr['sl']; ?></td>
                    <td class="cc-sub"><?php echo rcv($sr['name']); ?><?php if (!empty($sr['optional'])): ?> <small class="text-muted">(Optional)</small><?php endif; ?></td>
                    <?php foreach ($cc_cols as $ck): ?>
                        <?php if ($ck === 'full_marks'): ?>
                            <td><?php echo $not_taken ? '—' : rcv($cc_fmt($sr['full'])); ?></td>
                        <?php elseif ($ck === 'highest_marks'): ?>
                            <?php $hi_val = $cc_highest[$sid] ?? null; ?>
                            <td><?php echo (!$not_taken && $hi_val !== null) ? rcv($cc_fmt($hi_val)) : '—'; ?></td>
                        <?php elseif ($ck === 'total'): ?>
                            <td><strong><?php echo $not_taken ? '—' : rcv($cc_fmt($sr['obtained'])); ?></strong></td>
                        <?php elseif ($ck === 'percentage'): ?>
                            <?php $spct = ($sr['full'] > 0) ? (($sr['obtained'] / $sr['full']) * 100) : 0.0; ?>
                            <td><?php echo ($not_taken || $sr['full'] <= 0) ? '—' : number_format($spct, 1) . '%'; ?></td>
                        <?php elseif ($ck === 'letter_grade'): ?>
                            <td style="font-weight:700;color:<?php echo !empty($sr['fail']) ? rcv($cc_fail_color) : '#15803d'; ?>;">
                                <?php echo $not_taken ? '—' : (!empty($sr['fail']) ? 'F' : rcv($sr['gl'])); ?>
                            </td>
                        <?php elseif ($ck === 'grade_point'): ?>
                            <td><?php echo $not_taken ? '—' : number_format((float) $sr['gp'], 2); ?></td>
                        <?php elseif ($ck === 'gpa'): ?>
                            <?php if ($cc_row_idx === 0): ?>
                                <td rowspan="<?php echo $cc_n_rows; ?>" style="vertical-align:middle;font-weight:800;font-size:14px;">
                                    <?php echo $overall_fail ? '0.00' : number_format((float) $overall_gpa, 2); ?>
                                    <div style="font-size:11px;font-weight:700;color:<?php echo $overall_fail ? rcv($cc_fail_color) : '#15803d'; ?>;">
                                        <?php echo $overall_fail ? 'F' : rcv($overall_gl); ?>
                                    </div>
                                </td>
                            <?php endif; ?>
                        <?php elseif ($ck === 'remarks'): ?>
                            <td style="font-weight:600;color:<?php echo !empty($sr['fail']) ? rcv($cc_fail_color) : ($not_taken ? '#64748b' : '#15803d'); ?>;">
                                <?php echo $not_taken ? 'Not Taken' : (!empty($sr['fail']) ? 'Fail' : 'Pass'); ?>
                            </td>
                        <?php else: ?>
                            <?php
                            $cell = $cc_cells[$sid][$ck] ?? ['value' => null, 'absent' => false, 'applicable' => false, 'full' => 0.0];
                            if ($not_taken || empty($cell['applicable']) || (float) ($cell['full'] ?? 0) <= 0):
                            ?>
                                <td class="text-muted">—</td>
                            <?php elseif (!empty($cell['absent'])): ?>
                                <td style="color:<?php echo rcv($cc_fail_color); ?>;font-weight:700;">Ab</td>
                            <?php elseif ($cell['value'] === null): ?>
                                <td>-</td>
                            <?php else: ?>
                                <td><?php echo rcv($cc_fmt($cell['value'])); ?></td>
                            <?php endif; ?>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
                <?php $cc_row_idx++; endforeach; ?>

                <tr class="cc-total-row" style="background:<?php echo rcv($cc_tbl_foot); ?>;">
                    <td colspan="2" style="text-align:right;">Total / Summary :</td>
                    <?php foreach ($cc_cols as $ck): ?>
                        <?php if ($ck === 'full_marks'): ?>
                            <td><?php echo rcv($cc_fmt($full_total)); ?></td>
                        <?php elseif ($ck === 'highest_marks'): ?>
                            <td>—</td>
                        <?php elseif ($ck === 'total'): ?>
                            <td><?php echo rcv($cc_fmt($obtained_total)); ?></td>
                        <?php elseif ($ck === 'percentage'): ?>
                            <td><?php echo number_format((float) $percentage, 1); ?>%</td>
                        <?php elseif ($ck === 'letter_grade'): ?>
                            <td style="color:<?php echo $overall_fail ? rcv($cc_fail_color) : '#15803d'; ?>;">
                                <?php echo $RC_FINAL_GL_GP ? ($overall_fail ? 'F' : rcv($overall_gl)) : '—'; ?>
                            </td>
                        <?php elseif ($ck === 'grade_point' || $ck === 'gpa'): ?>
                            <td><?php echo $RC_FINAL_GL_GP ? ($overall_fail ? '0.00' : number_format((float) $overall_gpa, 2)) : '—'; ?></td>
                        <?php elseif ($ck === 'remarks'): ?>
                            <td style="color:<?php echo $overall_fail ? rcv($cc_fail_color) : '#15803d'; ?>;"><?php echo $overall_fail ? 'Fail' : 'Pass'; ?></td>
                        <?php else: ?>
                            <td><?php echo ($cc_comp_fulls[$ck] ?? 0) > 0 ? rcv($cc_fmt($cc_comp_totals[$ck] ?? 0)) : '—'; ?></td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </tr>
            </tbody>
        </table>
        <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

        <div class="cc-bottom">
            <div class="cc-stat-box">
                <div class="cc-box-title">Result Summary &amp; Attendance</div>
                <div class="cc-stat-grid">
                    <div><span>Result Status</span><b style="color:<?php echo $overall_fail ? rcv($cc_fail_color) : '#15803d'; ?>;"><?php echo $overall_fail ? 'Failed' : 'Passed'; ?></b></div>
                    <?php if ($show_merit && $class_position !== null): ?>
                    <div><span>Class Position</span><b><?php echo (int) $class_position; ?><?php echo isset($class_total_count) ? ' / ' . (int) $class_total_count : ''; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_PART_PERCENT): ?>
                    <div><span>Obtained / Full</span><b><?php echo rcv($cc_fmt($obtained_total)); ?> / <?php echo rcv($cc_fmt($full_total)); ?> (<?php echo number_format((float) $percentage, 1); ?>%)</b></div>
                    <?php endif; ?>
                    <?php if ($RC_FINAL_GL_GP): ?>
                    <div><span>GPA / Grade</span><b><?php echo $overall_fail ? '0.00 (F)' : number_format((float) $overall_gpa, 2) . ' (' . rcv($overall_gl) . ')'; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_FAIL_COUNT): ?>
                    <div><span>Failed Subject(s)</span><b><?php echo (int) $fail_subject_count; ?><?php echo $cc_failed_names ? ' (' . rcv(implode(', ', array_slice($cc_failed_names, 0, 3))) . ')' : ''; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_ATTEND): ?>
                    <div><span>Working / Present</span><b><?php echo (int) $working_days; ?> / <?php echo (int) $present_days; ?><?php if ($RC_SHOW_ABSENT): ?> (Abs: <?php echo (int) $absent_days; ?>)<?php endif; ?></b></div>
                    <?php endif; ?>
                </div>
                <?php if ($RC_PASS_FAIL_SUM && $show_merit && isset($class_total_count)): ?>
                <div style="margin-top:5px;font-size:10px;color:#475569;border-top:1px dashed #cbd5e1;padding-top:3px;">
                    Class Summary — Total: <b><?php echo (int) $class_total_count; ?></b> | Pass: <b><?php echo (int) $class_pass_count; ?></b> | Fail: <b><?php echo (int) $class_fail_count; ?></b>
                </div>
                <?php endif; ?>
            </div>

            <div class="cc-comm-box">
                <div class="cc-box-title">Comments &amp; Remarks</div>
                <?php if ($RC_REMARKS): ?>
                <div style="margin-bottom:6px;line-height:1.35;color:<?php echo $overall_fail ? rcv($cc_fail_color) : '#14532d'; ?>;">
                    <?php echo rcv($cc_remark_txt); ?>
                </div>
                <?php endif; ?>
                <?php if ($RC_DISCIPLINE): ?>
                <div style="font-size:10px;color:#475569;margin-top:4px;">Discipline &amp; Cleanliness: ______________________</div>
                <?php endif; ?>
                <?php if ($RC_INTERPRET): ?>
                <div style="font-size:10px;color:#475569;margin-top:4px;">Interpretation: _________________________________</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="cc-bottom-dock">
            <div class="cc-sigs">
                <div class="cc-sig"><div class="cc-sig-line"><?php echo rcv($rc_settings['left_signature'] ?? 'Signature of Teacher'); ?></div></div>
                <div class="cc-sig"><div class="cc-sig-line"><?php echo rcv($rc_settings['middle_signature'] ?? 'Signature of Coordinator'); ?></div></div>
                <div class="cc-sig"><div class="cc-sig-line"><?php echo rcv($rc_settings['right_signature'] ?? 'Signature of Headmaster'); ?></div></div>
            </div>

            <div class="cc-foot-meta">
                <span>Published Date: <strong><?php echo date('d M, Y'); ?></strong></span>
                <div style="flex:1;"><?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => $cc_show_pow, 'size' => 'full']); ?></div>
            </div>
        </div>
    </div>
</div>
