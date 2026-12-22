<?php
// admin/partials/report_card_international.php
// "International (IB / Cambridge)" — Corporate Navy/Slate executive transcript with percentage bars,
// QR verification (dt_qr_img), grading legend & Registrar/Principal signatures.
$ib_fmt = static function ($n): string {
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$ib_inst_color = !empty($rc_settings['institute_name_color']) ? (string) $rc_settings['institute_name_color'] : '#0f172a';
$ib_fail_color = !empty($rc_settings['fail_letter_grade_color']) ? (string) $rc_settings['fail_letter_grade_color'] : '#dc2626';
$ib_qr_payload = implode("\n", array_filter([
    'VERIFIED TRANSCRIPT',
    'School: ' . (string) ($inst_display_name ?? ''),
    'Term: ' . (string) ($term_name ?? '') . ' (' . (string) ($sheet_session_name ?? '') . ')',
    'Student: ' . (string) ($student['name_en'] ?? ''),
    'ID: ' . (string) ($student['student_id'] ?? ''),
    'GPA: ' . ($overall_fail ? '0.00' : number_format((float) $overall_gpa, 2)) . ' (' . ($overall_fail ? 'F' : (string) $overall_gl) . ')',
], static fn($v) => $v !== ''));
$ib_remark = trim((string) ($overall_remarks ?? ''));
if ($ib_remark === '') {
    $ib_remark = $overall_fail
        ? 'Academic support recommended in failed subject(s).'
        : ($percentage >= 80 ? 'Distinction — Exceptional mastery across subjects.'
            : ($percentage >= 70 ? 'Merit — Strong analytical and academic performance.'
                : ($percentage >= 60 ? 'Credit — Consistent achievement across assessments.'
                    : 'Pass — Satisfactory completion of term objectives.')));
}
?>
<style>
    .ib-sheet {
        width: 194mm; max-width: 100%; min-height: 278mm; margin: 0 auto 20px; background: #fff;
        position: relative; padding: 9mm 10mm 8mm; box-sizing: border-box;
        font-family: 'Segoe UI', 'Inter', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a;
        border: 1.5px solid #cbd5e1; border-top: 6px solid #0f172a;
        display: flex; flex-direction: column;
    }
    .ib-content { position: relative; z-index: 1; display: flex; flex-direction: column; flex: 1 1 auto; }
    .ib-head {
        display: flex; justify-content: space-between; align-items: flex-start; gap: 14px;
        padding-bottom: 10px; border-bottom: 2px solid #0f172a; margin-bottom: 12px;
    }
    .ib-brand { display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0; }
    .ib-logo { max-height: 58px; max-width: 68px; object-fit: contain; }
    .ib-banner { max-height: 60px; max-width: 240px; object-fit: contain; }
    .ib-inst h2 { margin: 0; font-size: 18px; font-weight: 800; letter-spacing: .3px; line-height: 1.15; }
    .ib-inst p { margin: 2px 0 0; font-size: 11px; color: #475569; line-height: 1.3; }
    .ib-doc-box { text-align: right; flex: 0 0 auto; }
    .ib-doc-pill {
        display: inline-block; background: #0f172a; color: #fff; font-size: 10.5px; font-weight: 800;
        letter-spacing: 1.2px; text-transform: uppercase; padding: 4px 12px; border-radius: 3px;
    }
    .ib-doc-term { font-size: 12px; font-weight: 700; color: #1e3a8a; margin-top: 4px; }
    .ib-doc-sess { font-size: 10.5px; color: #64748b; }
    .ib-profile {
        display: flex; gap: 14px; align-items: stretch; margin-bottom: 12px;
        background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 6px; padding: 10px 12px;
    }
    .ib-stu-grid {
        flex: 1; display: grid; grid-template-columns: repeat(3, 1fr); gap: 7px 14px; font-size: 11.5px;
    }
    .ib-stu-grid div span { display: block; font-size: 9px; text-transform: uppercase; letter-spacing: .6px; color: #64748b; font-weight: 700; }
    .ib-stu-grid div b { display: block; color: #0f172a; font-weight: 700; margin-top: 1px; }
    .ib-media { display: flex; align-items: center; gap: 8px; flex: 0 0 auto; }
    .ib-photo {
        width: 68px; height: 82px; border: 1.5px solid #cbd5e1; border-radius: 4px; background: #fff;
        overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 9px; color: #94a3b8;
    }
    .ib-photo img { width: 100%; height: 100%; object-fit: cover; }
    .ib-kpis { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin-bottom: 12px; }
    .ib-kpi {
        background: #fff; border: 1px solid #e2e8f0; border-left: 3.5px solid #1e3a8a; border-radius: 4px; padding: 6px 10px;
    }
    .ib-kpi span { display: block; font-size: 9px; text-transform: uppercase; letter-spacing: .5px; color: #64748b; font-weight: 700; }
    .ib-kpi b { display: block; font-size: 15px; font-weight: 800; color: #0f172a; margin-top: 1px; }
    .ib-tbl { width: 100%; border-collapse: collapse; font-size: 11.5px; margin-bottom: 12px; }
    .ib-tbl th {
        background: #0f172a; color: #f8fafc; font-weight: 700; font-size: 10px; text-transform: uppercase;
        letter-spacing: .5px; padding: 7px 8px; border: 1px solid #1e293b; text-align: center;
    }
    .ib-tbl td { padding: 6px 8px; border: 1px solid #e2e8f0; text-align: center; vertical-align: middle; }
    .ib-tbl td.ib-sub { text-align: left; font-weight: 600; color: #0f172a; }
    .ib-tbl tbody tr:nth-child(even) { background: #f8fafc; }
    .ib-bar-wrap { display: flex; align-items: center; gap: 6px; justify-content: center; }
    .ib-bar { width: 64px; height: 7px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
    .ib-bar > span { display: block; height: 100%; background: linear-gradient(90deg, #1e3a8a, #0d9488); border-radius: 999px; }
    .ib-bar.ib-bar-fail > span { background: #dc2626; }
    .ib-badge {
        display: inline-block; min-width: 26px; padding: 1px 7px; border-radius: 4px; font-weight: 800; font-size: 11px;
        background: #eff6ff; color: #1e3a8a; border: 1px solid #bfdbfe;
    }
    .ib-badge.ib-fail { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
    .ib-lower { display: grid; grid-template-columns: 1.35fr 1fr; gap: 12px; margin-bottom: 12px; }
    .ib-panel { border: 1px solid #e2e8f0; border-radius: 5px; padding: 8px 11px; background: #f8fafc; font-size: 11px; }
    .ib-panel h6 { margin: 0 0 5px; font-size: 10.5px; font-weight: 800; text-transform: uppercase; letter-spacing: .5px; color: #1e3a8a; }
    .ib-legend { display: flex; flex-wrap: wrap; gap: 4px 10px; font-size: 10px; color: #334155; }
    .ib-legend span { background: #fff; border: 1px solid #cbd5e1; border-radius: 3px; padding: 1px 6px; }
    .ib-bottom-dock { margin-top: auto; padding-top: 8px; break-inside: avoid; page-break-inside: avoid; }
    .ib-sigs { margin-top: 0; display: flex; justify-content: space-between; gap: 22px; font-size: 11px; }
    .ib-sig { flex: 1; text-align: center; }
    .ib-sig-line { margin-top: 52px; border-top: 1.2px solid #0f172a; padding-top: 4px; font-weight: 700; color: #0f172a; }
    .ib-foot {
        margin-top: 8px; padding-top: 6px; border-top: 1px solid #e2e8f0;
        display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; font-size: 9.5px; color: #64748b;
    }
    @media print {
        .ib-sheet { width: 100% !important; max-width: none !important; min-height: 278mm !important; border-color: #cbd5e1 !important; box-shadow: none !important; margin: 0 auto !important; display: flex !important; flex-direction: column !important; page-break-inside: avoid; break-inside: avoid; }
        .ib-sig-line { margin-top: 52px !important; }
    }
    body.rc-printing .ib-sheet { width: 100% !important; min-height: 278mm !important; display: flex !important; flex-direction: column !important; }
    body.rc-printing .ib-sig-line { margin-top: 52px !important; }
</style>

<div class="ib-sheet"<?php echo ($rc_idx < count($reports) - 1) ? ' style="page-break-after: always;"' : ''; ?>>
    <?php if (!empty($RC_WATERMARK)): ?>
        <?php echo dt_watermark_html(!empty($inst_logo) ? '../' . ltrim((string) $inst_logo, '/') : null, (string) ($inst_display_name ?? ''), 0.05); ?>
    <?php endif; ?>

    <div class="ib-content">
        <div class="ib-head">
            <div class="ib-brand">
                <?php if (!empty($RC_BANNER) && !empty($inst_banner)): ?>
                    <img class="ib-banner" src="../<?php echo rcv($inst_banner); ?>" alt="Banner">
                <?php elseif (!empty($inst_logo)): ?>
                    <img class="ib-logo" src="../<?php echo rcv($inst_logo); ?>" alt="Crest">
                <?php endif; ?>
                <div class="ib-inst">
                    <h2 style="color:<?php echo rcv($ib_inst_color); ?>;"><?php echo rcv($inst_display_name); ?></h2>
                    <?php if ($addr_line !== ''): ?><p><?php echo rcv($addr_line); ?></p><?php endif; ?>
                    <?php if ($inst_phone !== '' || !empty($institute['website']) || $inst_eiin !== ''): ?>
                    <p>
                        <?php echo implode(' &bull; ', array_filter([
                            $inst_phone !== '' ? 'Tel: ' . rcv($inst_phone) : '',
                            !empty($institute['website']) ? rcv($institute['website']) : '',
                            $inst_eiin !== '' ? 'EIIN: ' . rcv($inst_eiin) : '',
                        ])); ?>
                    </p>
                    <?php endif; ?>
                </div>
            </div>
            <div class="ib-doc-box">
                <div class="ib-doc-pill">Academic Transcript</div>
                <div class="ib-doc-term"><?php echo rcv($term_name); ?></div>
                <div class="ib-doc-sess">Session: <?php echo rcv($sheet_session_name); ?></div>
            </div>
        </div>

        <div class="ib-profile">
            <div class="ib-stu-grid">
                <div><span>Candidate Name</span><b><?php echo rcv($student['name_en']); ?></b></div>
                <div><span>Student ID</span><b><?php echo rcv($student['student_id']); ?></b></div>
                <?php if ($RC_ROLL): ?><div><span>Roll No.</span><b><?php echo rcv($student['roll_no']); ?></b></div><?php endif; ?>
                <div><span>Class / Level</span><b><?php echo rcv($student['class_name']); ?><?php echo !empty($student['group_name']) ? ' (' . rcv($student['group_name']) . ')' : ''; ?></b></div>
                <div><span>Section &amp; Shift</span><b><?php echo rcv(($student['section_name'] ?: '—') . ' / ' . ($student['shift_name'] ?: '—')); ?></b></div>
                <?php if ($RC_MEDIUM): ?><div><span>Curriculum / Medium</span><b><?php echo rcv($student['medium_name'] ?? 'General'); ?></b></div><?php endif; ?>
                <div><span>Father's Name</span><b><?php echo rcv($student['father_name'] ?? '—'); ?></b></div>
                <div><span>Mother's Name</span><b><?php echo rcv($student['mother_name'] ?? '—'); ?></b></div>
                <div><span>Date of Birth</span><b><?php echo !empty($student['dob']) ? rcv(date('d M Y', strtotime($student['dob']))) : '—'; ?></b></div>
            </div>
            <?php if ($RC_PHOTO_QR): ?>
            <div class="ib-media">
                <div class="ib-photo">
                    <?php if (!empty($student['photo_path'])): ?>
                        <img src="../<?php echo rcv($student['photo_path']); ?>" alt="Photo">
                    <?php else: ?>
                        Photo
                    <?php endif; ?>
                </div>
                <?php echo dt_qr_img($ib_qr_payload, 72); ?>
            </div>
            <?php endif; ?>
        </div>

        <div class="ib-kpis">
            <?php if ($RC_PART_PERCENT): ?>
            <div class="ib-kpi"><span>Total Score</span><b><?php echo rcv($ib_fmt($obtained_total)); ?> / <?php echo rcv($ib_fmt($full_total)); ?></b></div>
            <div class="ib-kpi" style="border-left-color:#0d9488;"><span>Overall Percentage</span><b><?php echo number_format((float) $percentage, 2); ?>%</b></div>
            <?php endif; ?>
            <?php if ($RC_FINAL_GL_GP): ?>
            <div class="ib-kpi" style="border-left-color:#0f172a;"><span>GPA &amp; Grade</span><b><?php echo $overall_fail ? '0.00 (F)' : number_format((float) $overall_gpa, 2) . ' (' . rcv($overall_gl) . ')'; ?></b></div>
            <?php endif; ?>
            <div class="ib-kpi" style="border-left-color:<?php echo $overall_fail ? rcv($ib_fail_color) : '#16a34a'; ?>;">
                <span>Standing / Rank</span>
                <b style="color:<?php echo $overall_fail ? rcv($ib_fail_color) : '#16a34a'; ?>;">
                    <?php echo $overall_fail ? 'Failed' : 'Passed'; ?><?php echo ($show_merit && $class_position !== null) ? ' (#' . (int) $class_position . ')' : ''; ?>
                </b>
            </div>
        </div>

        <table class="ib-tbl">
            <thead>
                <tr>
                    <th style="width:34px;">#</th>
                    <th style="text-align:left;">Subject / Course</th>
                    <th style="width:70px;">Max</th>
                    <th style="width:74px;">Obtained</th>
                    <th style="width:125px;">Achievement (%)</th>
                    <?php if ($RC_SUBJ_GL): ?><th style="width:68px;">Grade</th><?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?><th style="width:62px;">GP</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($subject_rows as $sr):
                    $spct = $sr['full'] > 0 ? min(100, max(0, ($sr['obtained'] / $sr['full']) * 100)) : 0;
                ?>
                <tr>
                    <td><?php echo (int) $sr['sl']; ?></td>
                    <td class="ib-sub"><?php echo rcv($sr['name']); ?><?php if (!empty($sr['optional'])): ?> <small class="text-muted">(Additional)</small><?php endif; ?></td>
                    <td><?php echo rcv($ib_fmt($sr['full'])); ?></td>
                    <td><strong><?php echo !empty($sr['not_taken']) ? '—' : rcv($ib_fmt($sr['obtained'])); ?></strong></td>
                    <td>
                        <?php if (!empty($sr['not_taken'])): ?>
                            —
                        <?php else: ?>
                        <div class="ib-bar-wrap">
                            <div class="ib-bar<?php echo !empty($sr['fail']) ? ' ib-bar-fail' : ''; ?>"><span style="width:<?php echo round($spct, 1); ?>%;"></span></div>
                            <span style="font-size:10px;font-weight:600;width:34px;text-align:right;"><?php echo number_format($spct, 0); ?>%</span>
                        </div>
                        <?php endif; ?>
                    </td>
                    <?php if ($RC_SUBJ_GL): ?>
                    <td><span class="ib-badge<?php echo !empty($sr['fail']) ? ' ib-fail' : ''; ?>"><?php echo !empty($sr['fail']) ? 'F' : rcv($sr['gl']); ?></span></td>
                    <?php endif; ?>
                    <?php if ($RC_SUBJ_GP): ?>
                    <td><?php echo !empty($sr['not_taken']) ? '—' : number_format((float) $sr['gp'], 2); ?></td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

        <div class="ib-lower">
            <div class="ib-panel">
                <h6>Assessment &amp; Attendance</h6>
                <?php if ($RC_REMARKS): ?>
                <div style="margin-bottom:5px;color:<?php echo $overall_fail ? rcv($ib_fail_color) : '#0f172a'; ?>;">
                    <strong>Advisor Remarks:</strong> <?php echo rcv($ib_remark); ?>
                </div>
                <?php endif; ?>
                <?php if ($RC_ATTEND): ?>
                <div style="margin-bottom:4px;">
                    <strong>Attendance:</strong> Working Days: <b><?php echo (int) $working_days; ?></b> | Present: <b><?php echo (int) $present_days; ?></b>
                    <?php if ($RC_SHOW_ABSENT): ?> | Absent: <b><?php echo (int) $absent_days; ?></b><?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($RC_FAIL_COUNT): ?>
                <div><strong>Failed Courses:</strong> <?php echo (int) $fail_subject_count; ?></div>
                <?php endif; ?>
                <?php if ($RC_PASS_FAIL_SUM && $show_merit && isset($class_total_count)): ?>
                <div style="color:#475569;font-size:10px;margin-top:3px;">Cohort: <?php echo (int) $class_total_count; ?> students &bull; Passed: <?php echo (int) $class_pass_count; ?> &bull; Failed: <?php echo (int) $class_fail_count; ?></div>
                <?php endif; ?>
                <?php if ($RC_DISCIPLINE): ?><div style="margin-top:4px;font-size:10px;color:#475569;">Conduct &amp; Discipline: _______________________</div><?php endif; ?>
                <?php if ($RC_INTERPRET): ?><div style="margin-top:3px;font-size:10px;color:#475569;">Registrar Note: ______________________________</div><?php endif; ?>
            </div>

            <div class="ib-panel">
                <h6>Grading Legend</h6>
                <div class="ib-legend">
                    <?php foreach ($grade_bands as $band): ?>
                    <span><strong><?php echo rcv($band['grade_letter']); ?></strong> (<?php echo rcv($ib_fmt($band['mark_from'])); ?>-<?php echo rcv($ib_fmt($band['mark_to'])); ?>% = <?php echo number_format((float) $band['gpa'], 2); ?>)</span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="ib-bottom-dock">
            <div class="ib-sigs">
                <div class="ib-sig"><div class="ib-sig-line"><?php echo rcv($rc_settings['left_signature'] ?? 'Class Advisor / Teacher'); ?></div></div>
                <div class="ib-sig"><div class="ib-sig-line"><?php echo rcv($rc_settings['middle_signature'] ?? 'Academic Registrar'); ?></div></div>
                <div class="ib-sig"><div class="ib-sig-line"><?php echo rcv($rc_settings['right_signature'] ?? 'Principal / Head of School'); ?></div></div>
            </div>

            <div class="ib-foot">
                <span>Official Transcript &bull; Issued: <?php echo date('d M Y'); ?></span>
                <div style="flex:1;"><?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => $rc_show_powered ?? true, 'size' => 'full']); ?></div>
            </div>
        </div>
    </div>
</div>
