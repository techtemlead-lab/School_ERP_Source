<?php
// admin/partials/report_card_madrasah.php
// "Madrasah Bilingual Crest" — Portrait A4 Emerald & Gold Islamic Arch Transcript.
$mc_fmt = static function ($n): string {
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$mc_inst_color = !empty($rc_settings['institute_name_color']) ? (string) $rc_settings['institute_name_color'] : '#065f46';
$mc_tbl_head   = !empty($rc_settings['table_header_color']) ? (string) $rc_settings['table_header_color'] : '#064e3b';
$mc_fail_color = !empty($rc_settings['fail_letter_grade_color']) ? (string) $rc_settings['fail_letter_grade_color'] : '#dc2626';
$mc_body_fs    = max(10, min(16, (int) ($rc_settings['body_font_size'] ?? 12)));
$mc_highest    = $rep['subject_highest'] ?? ($subject_highest_map ?? []);
$mc_failed_names = [];
foreach ($subject_rows as $sr_item) {
    if (!empty($sr_item['fail']) && empty($sr_item['optional'])) {
        $mc_failed_names[] = $sr_item['name'];
    }
}
$mc_remark_txt = trim((string) ($overall_remarks ?? ''));
if ($mc_remark_txt === '') {
    if ($overall_fail) {
        $mc_remark_txt = 'Needs focused revision in failed subject(s).';
    } elseif ($percentage >= 80) {
        $mc_remark_txt = 'Mumtaz! Outstanding academic excellence and noble conduct.';
    } elseif ($percentage >= 70) {
        $mc_remark_txt = 'Jayyid Jiddan! Very good progress across core & Arabic studies.';
    } elseif ($percentage >= 60) {
        $mc_remark_txt = 'Jayyid! Good and steady academic progress.';
    } elseif ($percentage >= 50) {
        $mc_remark_txt = 'Maqbul. Consistent effort recommended.';
    } else {
        $mc_remark_txt = 'Needs additional practice and regular attendance.';
    }
}
$mc_pub_date = trim((string) ($published_date ?? date('d M, Y')));
?>
<style>
    .mc-sheet {
        width: 194mm; max-width: 100%; min-height: 278mm; margin: 0 auto 20px; background: #fbfefc;
        position: relative; padding: 10mm 11mm 9mm; box-sizing: border-box;
        font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #1e293b;
        display: flex; flex-direction: column; box-shadow: 0 4px 16px rgba(6, 95, 70, 0.1);
    }
    .mc-arch-bg {
        position: absolute; inset: 2mm; pointer-events: none; z-index: 0; overflow: hidden;
    }
    .mc-arch-bg svg { width: 100%; height: 100%; display: block; }
    .mc-content { position: relative; z-index: 2; display: flex; flex-direction: column; flex: 1 1 auto; }
    .mc-bismillah { text-align: center; margin-bottom: 3px; color: #065f46; line-height: 1; }
    .mc-bismillah svg { height: 22px; width: auto; max-width: 190px; }
    .mc-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
    .mc-photo-col { width: 90px; flex: 0 0 90px; text-align: center; }
    .mc-photo-box {
        width: 80px; height: 94px; margin: 0 auto; border: 1.5px solid #065f46; border-radius: 4px;
        padding: 2px; background: #fff; display: flex; align-items: center; justify-content: center;
        overflow: hidden; font-size: 10px; color: #94a3b8;
    }
    .mc-photo-box img { width: 100%; height: 100%; object-fit: cover; }
    .mc-qr-wrap { margin-top: 5px; display: flex; justify-content: center; }
    .mc-qr-wrap canvas, .mc-qr-wrap img { width: 52px !important; height: 52px !important; }
    .mc-center { flex: 1; min-width: 0; text-align: center; padding: 0 4px; }
    .mc-crest { max-height: 52px; max-width: 70px; object-fit: contain; margin-bottom: 3px; }
    .mc-banner { width: 100%; max-height: 64px; object-fit: contain; margin-bottom: 3px; }
    .mc-center h2 { margin: 0; font-size: 17.5px; font-weight: 800; line-height: 1.18; text-transform: uppercase; letter-spacing: 0.3px; }
    .mc-addr { font-size: 11px; color: #475569; margin-top: 2px; line-height: 1.25; }
    .mc-pill-wrap { margin-top: 7px; }
    .mc-scale { flex: 0 0 132px; }
    .mc-scale table { width: 100%; border-collapse: collapse; font-size: 9.5px; background: #fff; }
    .mc-scale th { background: #064e3b; color: #fde68a; padding: 2px 4px; border: 1px solid #065f46; font-weight: 700; text-align: center; }
    .mc-scale td { border: 1px solid #cbd5e1; padding: 1.5px 4px; text-align: center; font-weight: 600; }
    .mc-info-box {
        margin: 9px 0 9px; border: 1.2px solid #86efac; border-left: 3.5px solid #065f46;
        border-radius: 5px; background: #ffffffeb; padding: 7px 11px;
        display: grid; grid-template-columns: 1.35fr 1fr; gap: 6px 16px;
    }
    .mc-kv { width: 100%; border-collapse: collapse; }
    .mc-kv td { padding: 2px 3px; vertical-align: top; line-height: 1.3; }
    .mc-kv td.mc-k { width: 104px; font-weight: 700; color: #064e3b; white-space: nowrap; }
    .mc-kv td.mc-c { width: 8px; font-weight: 700; }
    .mc-kv td.mc-v { font-weight: 600; color: #0f172a; }
    .mc-marks { width: 100%; border-collapse: collapse; margin-bottom: 10px; background: #fff; }
    .mc-marks th {
        color: #fefce8; padding: 6px 6px; font-size: 11px; font-weight: 700; border: 1px solid #064e3b; text-align: center;
    }
    .mc-marks td { border: 1px solid #cbd5e1; padding: 5px 6px; text-align: center; font-size: 11.5px; }
    .mc-marks td.mc-sub { text-align: left; font-weight: 600; }
    .mc-marks tbody tr:nth-child(even) { background: #f0fdf4; }
    .mc-marks tr.mc-total-row td {
        background: #d1fae5 !important; border-top: 2px solid #065f46; border-bottom: 2px solid #065f46;
        font-weight: 800; color: #064e3b; font-size: 12px;
    }
    .mc-bottom { display: grid; grid-template-columns: 1.2fr 1fr; gap: 12px; margin-bottom: 10px; }
    .mc-stat-box, .mc-comm-box {
        border: 1.2px solid #a7f3d0; border-radius: 5px; padding: 7px 10px; background: #ffffffeb; font-size: 11px;
    }
    .mc-box-title {
        font-size: 11px; font-weight: 800; color: #065f46; text-transform: uppercase; letter-spacing: .4px;
        border-bottom: 1px solid #d1fae5; padding-bottom: 3px; margin-bottom: 5px;
    }
    .mc-stat-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 10px; }
    .mc-stat-grid div span { color: #64748b; font-size: 10px; display: block; }
    .mc-stat-grid div b { color: #0f172a; font-size: 11.5px; }
    .mc-bottom-dock { margin-top: auto; padding-top: 8px; break-inside: avoid; page-break-inside: avoid; }
    .mc-sigs {
        margin-top: 0; display: flex; justify-content: space-between; align-items: flex-end; gap: 18px;
    }
    .mc-sig { flex: 1; text-align: center; font-size: 11px; }
    .mc-sig-line { margin-top: 52px; border-top: 1.2px solid #065f46; padding-top: 4px; font-weight: 700; color: #064e3b; }
    .mc-foot-meta {
        margin-top: 8px; padding-top: 5px; border-top: 1px dashed #a7f3d0;
        display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; font-size: 10px; color: #64748b;
    }
    @media print {
        .mc-sheet { width: 100% !important; max-width: none !important; min-height: 278mm !important; box-shadow: none !important; margin: 0 auto !important; display: flex !important; flex-direction: column !important; page-break-inside: avoid; break-inside: avoid; }
        .mc-sig-line { margin-top: 52px !important; }
    }
    body.rc-printing .mc-sheet { width: 100% !important; min-height: 278mm !important; display: flex !important; flex-direction: column !important; }
    body.rc-printing .mc-sig-line { margin-top: 52px !important; }
</style>

<div class="mc-sheet" style="font-size:<?php echo $mc_body_fs; ?>px;<?php echo ($rc_idx < count($reports) - 1) ? 'page-break-after: always;' : ''; ?>">
    <div class="mc-arch-bg" aria-hidden="true">
        <?php echo function_exists('dt_islamic_arch_frame_svg') ? dt_islamic_arch_frame_svg('#065f46', '#d97706') : ''; ?>
    </div>
    <?php if (!empty($RC_WATERMARK)): ?>
        <?php echo dt_watermark_html(!empty($inst_logo) ? '../' . ltrim((string) $inst_logo, '/') : null, (string) ($inst_display_name ?? ''), 0.055); ?>
    <?php endif; ?>

    <div class="mc-content">
        <div class="mc-bismillah">
            <?php echo function_exists('dt_bismillah_calligraphy_svg') ? dt_bismillah_calligraphy_svg('#065f46') : '<span>&#1576;&#1587;&#1605; &#1575;&#1604;&#1604;&#1607; &#1575;&#1604;&#1585;&#1581;&#1605;&#1606; &#1575;&#1604;&#1585;&#1581;&#1610;&#1605;</span>'; ?>
        </div>

        <div class="mc-top">
            <div class="mc-photo-col">
                <?php if ($RC_PHOTO_QR): ?>
                <div class="mc-photo-box">
                    <?php if (!empty($student['photo_path'])): ?>
                        <img src="../<?php echo rcv($student['photo_path']); ?>" alt="Photo">
                    <?php else: ?>
                        Photo
                    <?php endif; ?>
                </div>
                <div class="mc-qr-wrap">
                    <div id="rcQrBox_<?php echo (int) $rc_idx; ?>"></div>
                </div>
                <?php endif; ?>
            </div>

            <div class="mc-center">
                <?php if (!empty($RC_BANNER) && !empty($inst_banner)): ?>
                    <img class="mc-banner" src="../<?php echo rcv($inst_banner); ?>" alt="Banner">
                <?php elseif (!empty($inst_logo)): ?>
                    <img class="mc-crest" src="../<?php echo rcv($inst_logo); ?>" alt="Crest"><br>
                <?php endif; ?>
                <h2 style="color:<?php echo rcv($mc_inst_color); ?>;"><?php echo rcv($inst_display_name); ?></h2>
                <?php if ($addr_line !== '' || $inst_eiin !== ''): ?>
                    <div class="mc-addr"><?php echo rcv($addr_line); ?><?php echo ($addr_line !== '' && $inst_eiin !== '') ? ' | ' : ''; ?><?php echo $inst_eiin !== '' ? 'EIIN: ' . rcv($inst_eiin) : ''; ?></div>
                <?php endif; ?>
                <?php if ($inst_phone !== '' || !empty($institute['website'])): ?>
                    <div class="mc-addr"><?php echo $inst_phone !== '' ? 'Phone: ' . rcv($inst_phone) : ''; ?><?php echo ($inst_phone !== '' && !empty($institute['website'])) ? ' | ' : ''; ?><?php echo !empty($institute['website']) ? rcv($institute['website']) : ''; ?></div>
                <?php endif; ?>
                <div class="mc-pill-wrap">
                    <?php echo dt_ribbon_badge('Academic Transcript / Marks Sheet', 'linear-gradient(135deg, #065f46, #047857)'); ?>
                </div>
            </div>

            <div class="mc-scale">
                <table>
                    <thead><tr><th>Interval</th><th>Grade</th><th>GP</th></tr></thead>
                    <tbody>
                        <?php foreach ($grade_bands as $band): ?>
                            <tr>
                                <td><?php echo rcv($mc_fmt($band['mark_from'])); ?>-<?php echo rcv($mc_fmt($band['mark_to'])); ?></td>
                                <td><strong><?php echo rcv($band['grade_letter']); ?></strong></td>
                                <td><?php echo rcv(number_format((float) $band['gpa'], 2)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php
                        $mc_has_f = false;
                        foreach ($grade_bands as $gb) { if (strtoupper((string) ($gb['grade_letter'] ?? '')) === 'F') { $mc_has_f = true; break; } }
                        if (!$mc_has_f):
                            $mc_f_to = $grade_bands ? max(0, (float) end($grade_bands)['mark_from'] - 1) : 32;
                        ?>
                            <tr><td>0-<?php echo rcv($mc_fmt($mc_f_to)); ?></td><td><strong>F</strong></td><td>0.00</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="mc-info-box" style="font-size:<?php echo $mc_body_fs; ?>px;">
            <table class="mc-kv">
                <tr><td class="mc-k">Student's Name</td><td class="mc-c">:</td><td class="mc-v"><strong><?php echo rcv($student['name_en']); ?></strong></td></tr>
                <tr><td class="mc-k">Father's Name</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['father_name'] ?? '—'); ?></td></tr>
                <tr><td class="mc-k">Mother's Name</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['mother_name'] ?? '—'); ?></td></tr>
                <?php if ($RC_ROLL): ?>
                <tr><td class="mc-k">Roll No.</td><td class="mc-c">:</td><td class="mc-v"><strong><?php echo rcv($student['roll_no']); ?></strong></td></tr>
                <?php endif; ?>
                <tr><td class="mc-k">Student's ID</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['student_id']); ?></td></tr>
                <tr><td class="mc-k">Class</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['class_name']); ?><?php echo !empty($student['group_name']) ? ' (' . rcv($student['group_name']) . ')' : ''; ?></td></tr>
            </table>
            <table class="mc-kv">
                <tr><td class="mc-k">Exam</td><td class="mc-c">:</td><td class="mc-v"><strong><?php echo rcv($term_name); ?> - <?php echo rcv($sheet_session_name); ?></strong></td></tr>
                <tr><td class="mc-k">Section</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['section_name'] ?: '—'); ?></td></tr>
                <?php if ($RC_MEDIUM): ?>
                <tr><td class="mc-k">Medium</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['medium_name'] ?? '—'); ?></td></tr>
                <?php endif; ?>
                <tr><td class="mc-k">Shift</td><td class="mc-c">:</td><td class="mc-v"><?php echo rcv($student['shift_name'] ?: '—'); ?></td></tr>
            </table>
        </div>

        <table class="mc-marks">
            <thead>
                <tr style="background:<?php echo rcv($mc_tbl_head); ?>;">
                    <th style="width:36px;">Sl.</th>
                    <th style="text-align:left;">Name of Subjects</th>
                    <th style="width:76px;">Full Marks</th>
                    <th style="width:86px;">Highest Marks</th>
                    <th style="width:82px;">Obtained</th>
                    <?php if ($RC_SUBJ_GL): ?><th style="width:78px;">Letter Grade</th><?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?><th style="width:78px;">Grade Point</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subject_rows as $sr):
                    $hi_val = $mc_highest[$sr['subject_id']] ?? null;
                ?>
                <tr>
                    <td><?php echo (int) $sr['sl']; ?></td>
                    <td class="mc-sub"><?php echo rcv($sr['name']); ?><?php if (!empty($sr['optional'])): ?> <small class="text-muted">(Optional)</small><?php endif; ?></td>
                    <td><?php echo rcv($mc_fmt($sr['full'])); ?></td>
                    <td><?php echo $hi_val !== null ? rcv($mc_fmt($hi_val)) : '—'; ?></td>
                    <td><strong><?php echo !empty($sr['not_taken']) ? '—' : rcv($mc_fmt($sr['obtained'])); ?></strong></td>
                    <?php if ($RC_SUBJ_GL): ?>
                    <td style="font-weight:700;color:<?php echo $sr['fail'] ? rcv($mc_fail_color) : '#047857'; ?>;"><?php echo $sr['fail'] ? 'F' : rcv($sr['gl']); ?></td>
                    <?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?>
                    <td><?php echo !empty($sr['not_taken']) ? '—' : number_format((float) $sr['gp'], 2); ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
                <tr class="mc-total-row">
                    <td colspan="2" style="text-align:right;">Total Marks &amp; GPA :</td>
                    <td><?php echo rcv($mc_fmt($full_total)); ?></td>
                    <td>—</td>
                    <td>
                        <?php echo rcv($mc_fmt($obtained_total)); ?>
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

        <div class="mc-bottom">
            <div class="mc-stat-box">
                <div class="mc-box-title">Result Summary &amp; Attendance</div>
                <div class="mc-stat-grid">
                    <div><span>Result Status</span><b style="color:<?php echo $overall_fail ? rcv($mc_fail_color) : '#047857'; ?>;"><?php echo $overall_fail ? 'Failed' : 'Passed'; ?></b></div>
                    <?php if ($show_merit && $class_position !== null): ?>
                    <div><span>Class Position</span><b><?php echo (int) $class_position; ?><?php echo isset($class_total_count) ? ' / ' . (int) $class_total_count : ''; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_FINAL_GL_GP): ?>
                    <div><span>GPA</span><b><?php echo $overall_fail ? '0.00 (F)' : number_format((float) $overall_gpa, 2) . ' (' . rcv($overall_gl) . ')'; ?></b></div>
                    <?php endif; ?>
                    <?php if ($RC_FAIL_COUNT): ?>
                    <div><span>Failed Subject(s)</span><b><?php echo (int) $fail_subject_count; ?><?php echo $mc_failed_names ? ' (' . rcv(implode(', ', array_slice($mc_failed_names, 0, 3))) . ')' : ''; ?></b></div>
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
                <div style="margin-top:5px;font-size:10px;color:#475569;border-top:1px dashed #d1fae5;padding-top:3px;">
                    Class Summary — Total: <b><?php echo (int) $class_total_count; ?></b> | Pass: <b><?php echo (int) $class_pass_count; ?></b> | Fail: <b><?php echo (int) $class_fail_count; ?></b>
                </div>
                <?php endif; ?>
            </div>

            <div class="mc-comm-box">
                <div class="mc-box-title">Principal / Muhtamim Remarks</div>
                <?php if ($RC_REMARKS): ?>
                <div style="margin-bottom:6px;line-height:1.35;color:<?php echo $overall_fail ? rcv($mc_fail_color) : '#065f46'; ?>;">
                    <?php echo rcv($mc_remark_txt); ?>
                </div>
                <?php endif; ?>
                <?php if ($RC_DISCIPLINE): ?>
                <div style="font-size:10px;color:#475569;margin-top:4px;">Character &amp; Tahzeeb: _______________________</div>
                <?php endif; ?>
                <?php if ($RC_INTERPRET): ?>
                <div style="font-size:10px;color:#475569;margin-top:4px;">Guardian Note: ________________________________</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="mc-bottom-dock">
            <div class="mc-sigs">
                <div class="mc-sig"><div class="mc-sig-line">Guardian's Signature</div></div>
                <div class="mc-sig"><div class="mc-sig-line"><?php echo rcv($rc_settings['left_signature'] ?? "Class Teacher's Signature"); ?></div></div>
                <div class="mc-sig"><div class="mc-sig-line"><?php echo rcv($rc_settings['right_signature'] ?? "Principal / Muhtamim"); ?></div></div>
            </div>

            <div class="mc-foot-meta">
                <span>Published Date: <strong><?php echo rcv($mc_pub_date); ?></strong></span>
                <div style="flex:1;"><?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => $rc_show_powered ?? true, 'size' => 'full']); ?></div>
            </div>
        </div>
    </div>
</div>
