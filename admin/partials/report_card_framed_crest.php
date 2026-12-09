<?php
// admin/partials/report_card_framed_crest.php
// "Framed Crest & Highest Marks" — Portrait double olive/gold border frame marksheet.
$fc_fmt = static function ($n): string {
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$fc_inst_color = !empty($rc_settings['institute_name_color']) ? (string) $rc_settings['institute_name_color'] : '#3f4f1d';
$fc_tbl_head   = !empty($rc_settings['table_header_color']) ? (string) $rc_settings['table_header_color'] : '#3f4f1d';
$fc_fail_color = !empty($rc_settings['fail_letter_grade_color']) ? (string) $rc_settings['fail_letter_grade_color'] : '#dc2626';
$fc_body_fs    = max(10, min(16, (int) ($rc_settings['body_font_size'] ?? 12)));
$fc_highest    = $rep['subject_highest'] ?? ($subject_highest_map ?? []);
$fc_failed_names = [];
foreach ($subject_rows as $sr_item) {
    if (!empty($sr_item['fail']) && empty($sr_item['optional'])) {
        $fc_failed_names[] = $sr_item['name'];
    }
}
$fc_remark_txt = trim((string) ($overall_remarks ?? ''));
if ($fc_remark_txt === '') {
    if ($overall_fail) {
        $fc_remark_txt = 'Needs improvement in failed subject(s).';
    } elseif ($percentage >= 80) {
        $fc_remark_txt = 'Excellent performance! Keep up the great work.';
    } elseif ($percentage >= 70) {
        $fc_remark_txt = 'Very good academic progress.';
    } elseif ($percentage >= 60) {
        $fc_remark_txt = 'Good and steady performance.';
    } elseif ($percentage >= 50) {
        $fc_remark_txt = 'Satisfactory. More focused effort recommended.';
    } else {
        $fc_remark_txt = 'Fair performance. Needs additional practice.';
    }
}
$fc_pub_date = trim((string) ($published_date ?? date('d M, Y')));
?>
<style>
    .fc-sheet {
        width: 194mm; max-width: 100%; min-height: 278mm; margin: 0 auto 20px; background: #fffef9;
        position: relative; padding: 9mm 10mm 8mm; box-sizing: border-box;
        font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #1e293b;
        border: 3px solid #4d5d2b; outline: 1.5px solid #a16207; outline-offset: -7px;
        display: flex; flex-direction: column;
    }
    .fc-inner-frame {
        position: absolute; inset: 4.5px; border: 1.5px solid #b45309; pointer-events: none; z-index: 0;
    }
    .fc-corner { position: absolute; width: 14px; height: 14px; border: 2.5px solid #a16207; z-index: 1; pointer-events: none; }
    .fc-corner.tl { top: 8px; left: 8px; border-right: 0; border-bottom: 0; }
    .fc-corner.tr { top: 8px; right: 8px; border-left: 0; border-bottom: 0; }
    .fc-corner.bl { bottom: 8px; left: 8px; border-right: 0; border-top: 0; }
    .fc-corner.br { bottom: 8px; right: 8px; border-left: 0; border-top: 0; }
    .fc-content { position: relative; z-index: 2; display: flex; flex-direction: column; flex: 1 1 auto; }
    .fc-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
    .fc-photo-col { width: 92px; flex: 0 0 92px; text-align: center; }
    .fc-photo-box {
        width: 82px; height: 96px; margin: 0 auto; border: 1.5px solid #4d5d2b; padding: 2px; background: #fff;
        display: flex; align-items: center; justify-content: center; overflow: hidden; font-size: 10px; color: #94a3b8;
    }
    .fc-photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .fc-qr-wrap { margin-top: 5px; display: flex; justify-content: center; }
    .fc-qr-wrap canvas, .fc-qr-wrap img { width: 52px !important; height: 52px !important; }
    .fc-center { flex: 1; min-width: 0; text-align: center; padding: 0 4px; }
    .fc-crest { max-height: 54px; max-width: 72px; object-fit: contain; margin-bottom: 4px; }
    .fc-banner { width: 100%; max-height: 68px; object-fit: contain; margin-bottom: 4px; }
    .fc-center h2 { margin: 0; font-size: 18px; font-weight: 800; line-height: 1.18; text-transform: uppercase; }
    .fc-addr { font-size: 11px; color: #475569; margin-top: 2px; line-height: 1.25; }
    .fc-pill-wrap { margin-top: 8px; }
    .fc-scale { flex: 0 0 132px; }
    .fc-scale table { width: 100%; border-collapse: collapse; font-size: 9.5px; background: #fff; }
    .fc-scale th { background: #4d5d2b; color: #fff; padding: 2px 4px; border: 1px solid #3f4f1d; font-weight: 700; text-align: center; }
    .fc-scale td { border: 1px solid #cbd5e1; padding: 1.5px 4px; text-align: center; font-weight: 600; }
    .fc-info-box {
        margin: 10px 0 9px; border: 1.2px solid #cbd5e1; border-radius: 5px; background: #ffffffd8;
        padding: 7px 11px; display: grid; grid-template-columns: 1.35fr 1fr; gap: 6px 16px;
    }
    .fc-kv { width: 100%; border-collapse: collapse; }
    .fc-kv td { padding: 2px 3px; vertical-align: top; line-height: 1.3; }
    .fc-kv td.fc-k { width: 104px; font-weight: 700; color: #334155; white-space: nowrap; }
    .fc-kv td.fc-c { width: 8px; font-weight: 700; }
    .fc-kv td.fc-v { font-weight: 600; color: #0f172a; }
    .fc-marks { width: 100%; border-collapse: collapse; margin-bottom: 10px; background: #fff; }
    .fc-marks th {
        color: #fff; padding: 6px 6px; font-size: 11px; font-weight: 700; border: 1px solid #334155; text-align: center;
    }
    .fc-marks td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: center; font-size: 11.5px; }
    .fc-marks td.fc-sub { text-align: left; font-weight: 600; }
    .fc-marks tbody tr:nth-child(even) { background: #f8fafc; }
    .fc-marks tr.fc-total-row td {
        background: #dcfce7 !important; border-top: 2px solid #15803d; border-bottom: 2px solid #15803d;
        font-weight: 800; color: #14532d; font-size: 12px;
    }
    .fc-bottom { display: grid; grid-template-columns: 1.2fr 1fr; gap: 12px; margin-bottom: 10px; }
    .fc-stat-box, .fc-comm-box {
        border: 1.2px solid #cbd5e1; border-radius: 5px; padding: 7px 10px; background: #ffffffdc; font-size: 11px;
    }
    .fc-box-title {
        font-size: 11px; font-weight: 800; color: #4d5d2b; text-transform: uppercase; letter-spacing: .4px;
        border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; margin-bottom: 5px;
    }
    .fc-stat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 10px; }
    .fc-stat-grid div span { color: #64748b; font-size: 10px; display: block; }
    .fc-stat-grid div b { color: #0f172a; font-size: 11.5px; }
    .fc-bottom-dock { margin-top: auto; padding-top: 8px; break-inside: avoid; page-break-inside: avoid; }
    .fc-sigs {
        margin-top: 0; display: flex; justify-content: space-between; align-items: flex-end; gap: 18px;
    }
    .fc-sig { flex: 1; text-align: center; font-size: 11px; }
    .fc-sig-line { margin-top: 52px; border-top: 1.2px solid #334155; padding-top: 4px; font-weight: 700; color: #1e293b; }
    .fc-foot-meta {
        margin-top: 8px; padding-top: 5px; border-top: 1px dashed #cbd5e1;
        display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; font-size: 10px; color: #64748b;
    }
    @media print {
        .fc-sheet { width: 100% !important; max-width: none !important; min-height: 278mm !important; box-shadow: none !important; margin: 0 auto !important; display: flex !important; flex-direction: column !important; page-break-inside: avoid; break-inside: avoid; }
        .fc-sig-line { margin-top: 52px !important; }
    }
    body.rc-printing .fc-sheet { width: 100% !important; min-height: 278mm !important; display: flex !important; flex-direction: column !important; }
    body.rc-printing .fc-sig-line { margin-top: 52px !important; }
</style>

<div class="fc-sheet" style="font-size:<?php echo $fc_body_fs; ?>px;<?php echo ($rc_idx < count($reports) - 1) ? 'page-break-after: always;' : ''; ?>">
    <div class="fc-inner-frame"></div>
    <div class="fc-corner tl"></div><div class="fc-corner tr"></div><div class="fc-corner bl"></div><div class="fc-corner br"></div>
    <?php if (!empty($RC_WATERMARK)): ?>
        <?php echo dt_watermark_html(!empty($inst_logo) ? '../' . ltrim((string) $inst_logo, '/') : null, (string) ($inst_display_name ?? ''), 0.055); ?>
    <?php endif; ?>

    <div class="fc-content">
        <div class="fc-top">
            <div class="fc-photo-col">
                <?php if ($RC_PHOTO_QR): ?>
                <div class="fc-photo-box">
                    <?php if (!empty($student['photo_path'])): ?>
                        <img src="../<?php echo rcv($student['photo_path']); ?>" alt="Photo">
                    <?php else: ?>
                        Photo
                    <?php endif; ?>
                </div>
                <div class="fc-qr-wrap">
                    <div id="rcQrBox_<?php echo (int) $rc_idx; ?>"></div>
                </div>
                <?php endif; ?>
            </div>

            <div class="fc-center">
                <?php if (!empty($RC_BANNER) && !empty($inst_banner)): ?>
                    <img class="fc-banner" src="../<?php echo rcv($inst_banner); ?>" alt="Banner">
                <?php elseif (!empty($inst_logo)): ?>
                    <img class="fc-crest" src="../<?php echo rcv($inst_logo); ?>" alt="Crest"><br>
                <?php endif; ?>
                <h2 style="color:<?php echo rcv($fc_inst_color); ?>;"><?php echo rcv($inst_display_name); ?></h2>
                <?php if ($addr_line !== '' || $inst_eiin !== ''): ?>
                    <div class="fc-addr"><?php echo rcv($addr_line); ?><?php echo ($addr_line !== '' && $inst_eiin !== '') ? ' | ' : ''; ?><?php echo $inst_eiin !== '' ? 'EIIN: ' . rcv($inst_eiin) : ''; ?></div>
                <?php endif; ?>
                <?php if ($inst_phone !== '' || !empty($institute['website'])): ?>
                    <div class="fc-addr"><?php echo $inst_phone !== '' ? 'Phone: ' . rcv($inst_phone) : ''; ?><?php echo ($inst_phone !== '' && !empty($institute['website'])) ? ' | ' : ''; ?><?php echo !empty($institute['website']) ? rcv($institute['website']) : ''; ?></div>
                <?php endif; ?>
                <div class="fc-pill-wrap">
                    <?php echo dt_ribbon_badge('Marks Sheet', 'linear-gradient(135deg, #0d9488, #0f766e)'); ?>
                </div>
            </div>

            <div class="fc-scale">
                <table>
                    <thead><tr><th>Interval</th><th>Grade</th><th>GP</th></tr></thead>
                    <tbody>
                        <?php foreach ($grade_bands as $band): ?>
                            <tr>
                                <td><?php echo rcv($fc_fmt($band['mark_from'])); ?>-<?php echo rcv($fc_fmt($band['mark_to'])); ?></td>
                                <td><strong><?php echo rcv($band['grade_letter']); ?></strong></td>
                                <td><?php echo rcv(number_format((float) $band['gpa'], 2)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php
                        $fc_has_f = false;
                        foreach ($grade_bands as $gb) { if (strtoupper((string) ($gb['grade_letter'] ?? '')) === 'F') { $fc_has_f = true; break; } }
                        if (!$fc_has_f):
                            $fc_f_to = $grade_bands ? max(0, (float) end($grade_bands)['mark_from'] - 1) : 32;
                        ?>
                            <tr><td>0-<?php echo rcv($fc_fmt($fc_f_to)); ?></td><td><strong>F</strong></td><td>0.00</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="fc-info-box" style="font-size:<?php echo $fc_body_fs; ?>px;">
            <table class="fc-kv">
                <tr><td class="fc-k">Student's Name</td><td class="fc-c">:</td><td class="fc-v"><strong><?php echo rcv($student['name_en']); ?></strong></td></tr>
                <tr><td class="fc-k">Father's Name</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['father_name'] ?? '—'); ?></td></tr>
                <tr><td class="fc-k">Mother's Name</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['mother_name'] ?? '—'); ?></td></tr>
                <?php if ($RC_ROLL): ?>
                <tr><td class="fc-k">Roll No.</td><td class="fc-c">:</td><td class="fc-v"><strong><?php echo rcv($student['roll_no']); ?></strong></td></tr>
                <?php endif; ?>
                <tr><td class="fc-k">Student's ID</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['student_id']); ?></td></tr>
                <tr><td class="fc-k">Class</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['class_name']); ?><?php echo !empty($student['group_name']) ? ' (' . rcv($student['group_name']) . ')' : ''; ?></td></tr>
            </table>
            <table class="fc-kv">
                <tr><td class="fc-k">Exam</td><td class="fc-c">:</td><td class="fc-v"><strong><?php echo rcv($term_name); ?> - <?php echo rcv($sheet_session_name); ?></strong></td></tr>
                <tr><td class="fc-k">Section</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['section_name'] ?: '—'); ?></td></tr>
                <?php if ($RC_MEDIUM): ?>
                <tr><td class="fc-k">Medium</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['medium_name'] ?? '—'); ?></td></tr>
                <?php endif; ?>
                <tr><td class="fc-k">Shift</td><td class="fc-c">:</td><td class="fc-v"><?php echo rcv($student['shift_name'] ?: '—'); ?></td></tr>
            </table>
        </div>

        <table class="fc-marks">
            <thead>
                <tr style="background:<?php echo rcv($fc_tbl_head); ?>;">
                    <th style="width:36px;">Sl.</th>
                    <th style="text-align:left;">Name of Subjects</th>
                    <th style="width:76px;">Full Marks</th>
                    <th style="width:86px;">Highest Marks</th>
                    <th style="width:82px;">Total Marks</th>
                    <?php if ($RC_SUBJ_GL): ?><th style="width:78px;">Letter Grade</th><?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?><th style="width:78px;">Grade Point</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subject_rows as $sr):
                    $hi_val = $fc_highest[$sr['subject_id']] ?? null;
                ?>
                <tr>
                    <td><?php echo (int) $sr['sl']; ?></td>
                    <td class="fc-sub"><?php echo rcv($sr['name']); ?><?php if (!empty($sr['optional'])): ?> <small class="text-muted">(Optional)</small><?php endif; ?></td>
                    <td><?php echo rcv($fc_fmt($sr['full'])); ?></td>
                    <td><?php echo $hi_val !== null ? rcv($fc_fmt($hi_val)) : '—'; ?></td>
                    <td><strong><?php echo !empty($sr['not_taken']) ? '—' : rcv($fc_fmt($sr['obtained'])); ?></strong></td>
                    <?php if ($RC_SUBJ_GL): ?>
                    <td style="font-weight:700;color:<?php echo $sr['fail'] ? rcv($fc_fail_color) : '#15803d'; ?>;"><?php echo $sr['fail'] ? 'F' : rcv($sr['gl']); ?></td>
                    <?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?>
                    <td><?php echo !empty($sr['not_taken']) ? '—' : number_format((float) $sr['gp'], 2); ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                <tr class="fc-total-row">
                    <td colspan="2" style="text-align:right;">Obtained Marks &amp; GPA :</td>
                    <td><?php echo rcv($fc_fmt($full_total)); ?></td>
                    <td>—</td>
                    <td>
                        <?php echo rcv($fc_fmt($obtained_total)); ?>
                        <?php if ($RC_PART_PERCENT): ?><small> (<?php echo number_format((float) $percentage, 1); ?>%)</small><?php endif; ?>
                    </td>
                    <?php if ($RC_SUBJ_GL): ?>
                    <td><?php echo $RC_FINAL_GL_GP ? ($overall_fail ? 'F' : rcv($overall_gl)) : '—'; ?></td>
                    <?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?>
                    <td><?php echo $RC_FINAL_GL_GP ? ($overall_fail ? '0.00' : number_format((float) $overall_gpa, 2)) : '—'; ?></td>
                    <?php endif; ?>
                </tr>
            </tbody>
        </table>
        <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

        <div class="fc-bottom">
            <div class="fc-stat-box">
                <div class="fc-box-title">Result Summary</div>
                <div class="fc-stat-grid">
                    <div><span>Result Status</span><b style="color:<?php echo $overall_fail ? rcv($fc_fail_color) : '#15803d'; ?>;"><?php echo $overall_fail ? 'Failed' : 'Passed'; ?></b></div>
                    <?php if ($show_merit && $class_position !== null): ?>
                    <div><span>Class Position</span><b><?php echo (int) $class_position; ?><?php echo isset($class_total_count) ? ' / ' . (int) $class_total_count : ''; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_FINAL_GL_GP): ?>
                    <div><span>GPA</span><b><?php echo $overall_fail ? '0.00 (F)' : number_format((float) $overall_gpa, 2) . ' (' . rcv($overall_gl) . ')'; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_FAIL_COUNT): ?>
                    <div><span>Failed Subject(s)</span><b><?php echo (int) $fail_subject_count; ?><?php echo $fc_failed_names ? ' (' . rcv(implode(', ', array_slice($fc_failed_names, 0, 3))) . ')' : ''; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_ATTEND): ?>
                    <div><span>Working Days</span><b><?php echo (int) $working_days; ?></b></div>
                    <div><span>Present Days</span><b><?php echo (int) $present_days; ?></b></div>
                    <?php if ($RC_SHOW_ABSENT): ?>
                    <div><span>Absent Days</span><b><?php echo (int) $absent_days; ?></b></div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php if ($RC_PASS_FAIL_SUM && $show_merit && isset($class_total_count)): ?>
                <div style="margin-top:5px;font-size:10px;color:#475569;border-top:1px dashed #e2e8f0;padding-top:3px;">
                    Class Summary — Total: <b><?php echo (int) $class_total_count; ?></b> | Pass: <b><?php echo (int) $class_pass_count; ?></b> | Fail: <b><?php echo (int) $class_fail_count; ?></b>
                </div>
                <?php endif; ?>
            </div>

            <div class="fc-comm-box">
                <div class="fc-box-title">Comments</div>
                <?php if ($RC_REMARKS): ?>
                <div style="margin-bottom:6px;line-height:1.35;color:<?php echo $overall_fail ? rcv($fc_fail_color) : '#14532d'; ?>;">
                    <?php echo rcv($fc_remark_txt); ?>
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

        <div class="fc-bottom-dock">
            <div class="fc-sigs">
                <div class="fc-sig"><div class="fc-sig-line">Guardian's Signature</div></div>
                <div class="fc-sig"><div class="fc-sig-line"><?php echo rcv($rc_settings['left_signature'] ?? "Class Teacher's Signature"); ?></div></div>
                <div class="fc-sig"><div class="fc-sig-line"><?php echo rcv($rc_settings['right_signature'] ?? "Principal's Signature"); ?></div></div>
            </div>

            <div class="fc-foot-meta">
                <span>Published Date: <strong><?php echo rcv($fc_pub_date); ?></strong></span>
                <div style="flex:1;"><?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => $rc_show_powered ?? true, 'size' => 'full']); ?></div>
            </div>
        </div>
    </div>
</div>
