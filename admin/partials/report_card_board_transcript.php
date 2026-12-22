<?php
// admin/partials/report_card_board_transcript.php
// "Bangladesh Board Transcript" — Official double-bordered Academic Transcript layout
// matching Bangladesh Board of Intermediate and Secondary Education mark sheets.
require_once __DIR__ . '/../../config/branding_policy.php';

$bt_e = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
$bt_fmt_clean = static function ($n): string {
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$bt_board = trim((string) ($institute['board_name'] ?? 'DHAKA'));
$bt_board_title = strtoupper('BOARD OF INTERMEDIATE AND SECONDARY EDUCATION, ' . ($bt_board !== '' ? $bt_board : 'DHAKA'));
$bt_code = trim((string) ($institute['institute_code'] ?? ($inst_eiin ?? 'SC-100')));
$bt_serial = ($bt_code !== '' ? $bt_code . ' ' : '') . ($student['roll_no'] ?? $student['student_id'] ?? '');
$bt_comp_rows = [];
$bt_opt_rows  = [];
foreach ($subject_rows as $sr_item) {
    if (!empty($sr_item['optional'])) {
        $bt_opt_rows[] = $sr_item;
    } else {
        $bt_comp_rows[] = $sr_item;
    }
}

// Compute GPA without optional subjects (for official column 5)
$bt_comp_gp_sum = 0.0;
$bt_comp_cnt = 0;
$bt_comp_fail = false;
foreach ($bt_comp_rows as $cr) {
    $bt_comp_cnt++;
    if (!empty($cr['fail'])) {
        $bt_comp_fail = true;
    } else {
        $bt_comp_gp_sum += (float) $cr['gp'];
    }
}
$bt_gpa_no_opt = ($bt_comp_fail || $bt_comp_cnt <= 0) ? 0.00 : min(5.00, $bt_comp_gp_sum / $bt_comp_cnt);
$bt_pub_date = trim((string) ($published_date ?? date('j F Y')));
$bt_use_detailed = !empty($rc_settings['report_card_columns_json']) || !empty($rc_cols_custom);
?>
<style>
.bt-sheet {
    width: 194mm;
    max-width: 100%;
    min-height: 276mm;
    margin: 0 auto 20px;
    background: #ffffff;
    border: 2.5px solid #64748b;
    padding: 4px;
    box-sizing: border-box;
    font-family: "Segoe UI", "Noto Sans Bengali", Arial, sans-serif;
    color: #0f172a;
    display: flex;
    flex-direction: column;
}
.bt-inner {
    border: 1.2px solid #94a3b8;
    padding: 12mm 12mm 10mm;
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    position: relative;
}
.bt-board-head {
    text-align: center;
    margin-bottom: 10px;
}
.bt-board-head h2 {
    margin: 0;
    font-size: 16.5px;
    font-weight: 800;
    letter-spacing: 0.3px;
    color: #0f172a;
}
.bt-board-head h3 {
    margin: 2px 0 4px;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 0.6px;
}
.bt-exam-sub {
    color: #3b5978;
    font-size: 13px;
    font-weight: 700;
}
.bt-mid-row {
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: start;
    gap: 10px;
    margin-bottom: 12px;
}
.bt-serial {
    font-size: 11.5px;
    padding-top: 12px;
}
.bt-crest-wrap {
    text-align: center;
}
.bt-crest-wrap img {
    max-height: 52px;
    width: auto;
    margin-bottom: 6px;
}
.bt-transcript-lbl {
    font-size: 13px;
    font-weight: 700;
    color: #64748b;
    letter-spacing: 1.4px;
    text-transform: uppercase;
}
.bt-scale-tbl {
    border-collapse: collapse;
    font-size: 9.5px;
    margin-left: auto;
}
.bt-scale-tbl th, .bt-scale-tbl td {
    border: 1px solid #334155;
    padding: 2px 7px;
    text-align: center;
}
.bt-scale-tbl th {
    background: #f1f5f9;
    font-weight: 700;
}
.bt-meta-tbl {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 12px;
    font-size: 12px;
}
.bt-meta-tbl td {
    padding: 3px 4px;
    vertical-align: top;
}
.bt-meta-tbl td.bt-k { width: 175px; color: #1e293b; }
.bt-meta-tbl td.bt-c { width: 10px; font-weight: 700; }
.bt-meta-tbl td.bt-v { font-style: italic; font-weight: 700; color: #0f172a; }
.bt-marks-tbl {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
    margin-bottom: 16px;
}
.bt-marks-tbl th {
    border: 1px solid #334155;
    background: #f8fafc;
    padding: 6px 8px;
    text-align: center;
    font-weight: 600;
    color: #1e293b;
}
.bt-marks-tbl th.tl, .bt-marks-tbl td.tl { text-align: left; }
.bt-marks-tbl td {
    border: 1px solid #334155;
    padding: 6px 8px;
    text-align: center;
}
.bt-add-hdr td {
    text-align: left !important;
    font-weight: 800;
    padding: 5px 8px;
    background: #ffffff;
}
.bt-gpa-big {
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
}
.bt-foot-sigs {
    margin-top: auto;
    padding-top: 22px;
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 18px;
    font-size: 11px;
}
.bt-sig-col {
    flex: 1;
    text-align: center;
}
.bt-sig-line {
    border-top: 1px solid #334155;
    margin-top: 30px;
    padding-top: 4px;
    color: #1e293b;
}
.bt-det-head { text-align: center; margin-bottom: 10px; }
.bt-det-head-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
.bt-det-head-logo { width: 72px; flex: 0 0 72px; text-align: center; }
.bt-det-head-logo img { max-height: 62px; max-width: 72px; width: auto; object-fit: contain; display: block; margin: 0 auto; }
.bt-det-head-spacer { width: 72px; flex: 0 0 72px; }
.bt-det-head-center { flex: 1 1 auto; text-align: center; }
.bt-det-head-center h2, .bt-det-head h2 { margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; }
.bt-det-head-center .bt-det-addr, .bt-det-head .bt-det-addr { font-size: 11.5px; color: #334155; margin-top: 2px; }
.bt-det-head img { max-height: 52px; width: auto; object-fit: contain; margin: 6px auto; display: block; }
.bt-det-head-center .bt-det-sub, .bt-det-head .bt-det-sub { font-size: 13.5px; font-weight: 800; color: #1e293b; margin-top: 4px; line-height: 1.3; }
.bt-det-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; margin-bottom: 12px; }
.bt-det-info { width: 64%; border-collapse: collapse; font-size: 11.2px; }
.bt-det-info th, .bt-det-info td { border: 1px solid #334155; padding: 3.5px 7px; text-align: left; }
.bt-det-info th { width: 36%; font-weight: 700; background: #f1f5f9; }
.bt-det-mid { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 12px; }
.bt-det-box { flex: 1 1 0; border-collapse: collapse; font-size: 11px; }
.bt-det-box th, .bt-det-box td { border: 1px solid #334155; padding: 4px 7px; }
.bt-det-box thead th { background: #f1f5f9; text-align: center; font-weight: 700; }
.bt-det-box tbody th { text-align: left; font-weight: 600; width: 64%; }
.bt-det-box tbody td { text-align: center; font-weight: 700; }
.bt-det-qr { width: 110px; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.bt-det-comment { border: 1px solid #334155; min-height: 68px; padding: 6px 9px; margin-bottom: 14px; font-size: 11px; }
.bt-det-comment strong { display: block; margin-bottom: 3px; }
@media print {
    .bt-sheet { margin: 0 auto !important; width: 100% !important; max-width: none !important; min-height: 276mm !important; }
    .bt-sheet.bt-page-break { page-break-after: always; break-after: page; }
}
</style>

<div class="bt-sheet<?php echo ($rc_idx < count($reports) - 1) ? ' bt-page-break' : ''; ?>">
    <div class="bt-inner">
        <?php if ($bt_use_detailed): ?>
            <?php
            $bt_cols_all = is_array($selected_cols ?? null) && $selected_cols
                ? $selected_cols
                : ['full_marks', 'highest_marks', 'monthly', 'formative', 'written', 'total', 'letter_grade', 'grade_point'];
            $bt_col_labels = [
                'full_marks'    => 'Full Marks',
                'full_mark'     => 'Full Marks',
                'highest_marks' => 'Highest Marks',
                'highest'       => 'Highest Marks',
                'monthly'       => 'Monthly Mark',
                'formative'     => 'Formative Mark',
                'written'       => 'Exam Mark',
                'oral'          => 'Oral',
                'mcq'           => 'MCQ',
                'practical'     => 'Practical',
                'total'         => 'Total',
                'letter_grade'  => 'Letter Grade',
                'grade'         => 'Letter Grade',
                'grade_point'   => 'Grade Point',
                'gpa'           => 'Grade Point',
            ];
            $bt_active_cols = [];
            foreach ($bt_cols_all as $ck) {
                $ck = (string) $ck;
                if (isset($bt_col_labels[$ck])) { $bt_active_cols[] = $ck; }
            }
            if (!$bt_active_cols) {
                $bt_active_cols = ['full_marks', 'highest_marks', 'monthly', 'formative', 'written', 'total', 'letter_grade', 'grade_point'];
            }
            $bt_has_sep_oral = in_array('oral', $bt_active_cols, true);
            $bt_has_sep_mcq  = in_array('mcq', $bt_active_cols, true);
            $bt_has_sep_prac = in_array('practical', $bt_active_cols, true);
            $bt_cc_cells = is_array($cc_resolved['cells'] ?? null) ? $cc_resolved['cells'] : (is_array($cc_resolved ?? null) ? $cc_resolved : []);
            $bt_highest  = $rep['subject_highest'] ?? ($subject_highest_map ?? []);
            $bt_cell_val = static function (array $srow, string $key): ?float {
                $c = $srow[$key] ?? ($srow['components'][$key] ?? null);
                if (!is_array($c)) { return null; }
                if (array_key_exists('applicable', $c) && empty($c['applicable'])) { return null; }
                if (!empty($c['absent'])) { return null; }
                $raw = array_key_exists('value', $c) ? $c['value'] : ($c['val'] ?? null);
                if ($raw === null || $raw === '') { return null; }
                return is_numeric($raw) ? (float) $raw : null;
            };
            $bt_fmt_opt = static function (?float $v): string {
                if ($v === null) { return '—'; }
                return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
            };
            $bt_full_tot = (float) ($rep['full_total'] ?? ($full_total ?? ($result['full_total'] ?? 0)));
            $bt_obt_tot  = (float) ($rep['obtained_total'] ?? ($obtained_total ?? ($result['obtained_total'] ?? 0)));
            $bt_pct      = $bt_full_tot > 0 ? round(($bt_obt_tot / $bt_full_tot) * 100) : 0;
            $bt_att_pct  = $working_days > 0 ? round(($present_days / $working_days) * 100) : 0;
            $bt_term_clean = trim((string) ($term_name ?? '')) ?: 'Annual Examination';
            $bt_part_clean = trim((string) ($part_name ?? ''));
            $bt_year_clean = trim((string) ($sheet_session_name ?? date('Y')));
            $bt_sub_title = $bt_term_clean;
            if ($bt_part_clean !== '' && $bt_part_clean !== '()' && !preg_match('/^\(\s*\)$/', $bt_part_clean)) {
                $bt_sub_title .= ' (' . trim($bt_part_clean, "() \t\n\r\0\x0B") . ')';
            }
            if ($bt_year_clean !== '' && strpos($bt_term_clean, $bt_year_clean) === false) {
                $bt_sub_title .= ' ' . $bt_year_clean;
            }
            if (($arabic_mode ?? '') === 'arabic_only') { $bt_sub_title .= ' — Arabic Result'; }
            elseif (!empty($rc_custom_group_name)) { $bt_sub_title .= ' — ' . $rc_custom_group_name; }
            $bt_logo_pos = in_array((string) ($rc_settings['report_card_logo_position'] ?? 'left'), ['left', 'center', 'right'], true)
                ? (string) $rc_settings['report_card_logo_position']
                : 'left';
            $bt_rows_src = !empty($rep['subject_rows']) ? $rep['subject_rows'] : (!empty($subject_rows) ? $subject_rows : ($result['subject_rows'] ?? []));
            $bt_fail_cnt = 0;
            foreach ($bt_rows_src as $fchk) {
                if (empty($fchk['not_taken']) && empty($fchk['optional']) && !empty($fchk['fail'])) { $bt_fail_cnt++; }
            }
            $bt_tot_span = 1;
            foreach ($bt_active_cols as $ck) {
                if (in_array($ck, ['total', 'letter_grade', 'grade', 'grade_point', 'gpa'], true)) { break; }
                $bt_tot_span++;
            }
            $bt_logo_src = '';
            if (!empty($inst_logo)) { $bt_logo_src = '../' . ltrim((string) $inst_logo, '/'); }
            elseif (!empty($inst_logo_path)) { $bt_logo_src = '../' . ltrim((string) $inst_logo_path, '/'); }
            $bt_remark_txt = trim((string) ($overall_remarks ?? ''));
            $bt_left_sig_lbl = trim((string) ($RC_LEFT_SIG ?? '')) ?: 'Class Teacher';
            $bt_right_sig_lbl = trim((string) ($RC_RIGHT_SIG ?? '')) ?: 'Vice Principal';
            ?>
            <?php if ($bt_logo_pos === 'center'): ?>
            <div class="bt-det-head">
                <h2><?php echo $bt_e($inst_display_name); ?></h2>
                <?php if (!empty($addr_line)): ?><div class="bt-det-addr"><?php echo $bt_e($addr_line); ?></div><?php endif; ?>
                <?php if ($bt_logo_src !== ''): ?><img src="<?php echo $bt_e($bt_logo_src); ?>" alt="Logo"><?php endif; ?>
                <div class="bt-det-sub"><?php echo $bt_e($bt_sub_title); ?><br>Progress Report</div>
            </div>
            <?php else: ?>
            <div class="bt-det-head-row">
                <?php if ($bt_logo_pos === 'left'): ?>
                    <div class="bt-det-head-logo"><?php if ($bt_logo_src !== ''): ?><img src="<?php echo $bt_e($bt_logo_src); ?>" alt="Logo"><?php endif; ?></div>
                <?php else: ?>
                    <div class="bt-det-head-spacer"></div>
                <?php endif; ?>
                <div class="bt-det-head-center">
                    <h2><?php echo $bt_e($inst_display_name); ?></h2>
                    <?php if (!empty($addr_line)): ?><div class="bt-det-addr"><?php echo $bt_e($addr_line); ?></div><?php endif; ?>
                    <div class="bt-det-sub"><?php echo $bt_e($bt_sub_title); ?><br>Progress Report</div>
                </div>
                <?php if ($bt_logo_pos === 'right'): ?>
                    <div class="bt-det-head-logo"><?php if ($bt_logo_src !== ''): ?><img src="<?php echo $bt_e($bt_logo_src); ?>" alt="Logo"><?php endif; ?></div>
                <?php else: ?>
                    <div class="bt-det-head-spacer"></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="bt-det-top">
                <table class="bt-det-info">
                    <tr><th>Name of Student</th><td style="font-weight:700;"><?php echo $bt_e($student['name_en'] ?? '—'); ?></td></tr>
                    <tr><th>Class</th><td><?php echo $bt_e($student['class_name'] ?? '—'); ?></td></tr>
                    <tr><th>Roll</th><td><?php echo $bt_e($student['roll_no'] ?? '—'); ?></td></tr>
                    <tr><th>Section / Shift</th><td><?php echo $bt_e(trim(($student['section_name'] ?? '') . (!empty($student['shift_name']) ? ' / ' . $student['shift_name'] : '')) ?: '—'); ?></td></tr>
                    <?php if (($arabic_mode ?? '') === 'arabic_only' && (!empty($student['arabic_department']) || !empty($student['arabic_class']))): ?>
                        <tr><th>Arabic Dept / Class</th><td><?php echo $bt_e(trim(($student['arabic_department'] ?? '') . (!empty($student['arabic_class']) ? ' — ' . $student['arabic_class'] : ''))); ?></td></tr>
                    <?php endif; ?>
                    <tr><th>Session</th><td><?php echo $bt_e($sheet_session_name ?? date('Y')); ?></td></tr>
                </table>

                <table class="bt-scale-tbl">
                    <thead><tr><th>Range</th><th>Grade</th><th>GPA</th></tr></thead>
                    <tbody>
                        <?php foreach ($grade_bands as $gb): ?>
                        <tr>
                            <td><?php echo $bt_e($bt_fmt_clean($gb['mark_from'])); ?>-<?php echo $bt_e($bt_fmt_clean($gb['mark_to'])); ?></td>
                            <td><strong><?php echo $bt_e($gb['grade_letter']); ?></strong></td>
                            <td><?php echo $bt_e($bt_fmt_clean($gb['gpa'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <table class="bt-marks-tbl" style="font-size:11px;">
                <thead>
                    <tr>
                        <th class="tl" style="min-width:130px;">Subject Title</th>
                        <?php foreach ($bt_active_cols as $ck): ?>
                            <th><?php echo $bt_e($bt_col_labels[$ck]); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bt_rows_src as $sr):
                        if (!empty($sr['not_taken'])) { continue; }
                        $sid = (int) ($sr['subject_id'] ?? 0);
                        $hi = $bt_highest[$sid] ?? null;
                        $cc_sr = $bt_cc_cells[$sid] ?? [];
                        $m_val = $bt_cell_val($cc_sr, 'monthly');
                        $f_val = $bt_cell_val($cc_sr, 'formative');
                        $e_val = $bt_cell_val($cc_sr, 'written');
                        if (!$bt_has_sep_oral) { $ov = $bt_cell_val($cc_sr, 'oral'); if ($ov !== null) { $e_val = ($e_val ?? 0.0) + $ov; } }
                        if (!$bt_has_sep_mcq)  { $mv = $bt_cell_val($cc_sr, 'mcq');  if ($mv !== null) { $e_val = ($e_val ?? 0.0) + $mv; } }
                        if (!$bt_has_sep_prac) { $pv = $bt_cell_val($cc_sr, 'practical'); if ($pv !== null) { $e_val = ($e_val ?? 0.0) + $pv; } }
                        $xv = $bt_cell_val($cc_sr, 'exam');
                        if ($xv !== null) { $e_val = ($e_val ?? 0.0) + $xv; }
                        if ($e_val === null && $m_val === null && $f_val === null && !$bt_has_sep_oral && !$bt_has_sep_mcq && !$bt_has_sep_prac) {
                            $e_val = (float) ($sr['obtained'] ?? 0);
                        }
                    ?>
                    <tr>
                        <td class="tl" style="font-weight:600;"><?php echo $bt_e($sr['name'] ?? '—'); ?></td>
                        <?php foreach ($bt_active_cols as $ck): ?>
                            <?php if ($ck === 'full_marks' || $ck === 'full_mark'): ?>
                                <td><?php echo $bt_fmt_opt((float) ($sr['full'] ?? 0)); ?></td>
                            <?php elseif ($ck === 'highest_marks' || $ck === 'highest'): ?>
                                <td><?php echo $hi !== null ? $bt_fmt_opt((float) $hi) : '—'; ?></td>
                            <?php elseif ($ck === 'monthly'): ?>
                                <td><?php echo $bt_fmt_opt($m_val); ?></td>
                            <?php elseif ($ck === 'formative'): ?>
                                <td><?php echo $bt_fmt_opt($f_val); ?></td>
                            <?php elseif ($ck === 'written'): ?>
                                <td><?php echo $bt_fmt_opt($e_val); ?></td>
                            <?php elseif ($ck === 'oral'): ?>
                                <td><?php echo $bt_fmt_opt($bt_cell_val($cc_sr, 'oral')); ?></td>
                            <?php elseif ($ck === 'mcq'): ?>
                                <td><?php echo $bt_fmt_opt($bt_cell_val($cc_sr, 'mcq')); ?></td>
                            <?php elseif ($ck === 'practical'): ?>
                                <td><?php echo $bt_fmt_opt($bt_cell_val($cc_sr, 'practical')); ?></td>
                            <?php elseif ($ck === 'total'): ?>
                                <td style="font-weight:700;"><?php echo $bt_fmt_opt((float) ($sr['obtained'] ?? 0)); ?></td>
                            <?php elseif ($ck === 'letter_grade' || $ck === 'grade'): ?>
                                <td style="font-weight:700;"><?php echo !empty($sr['fail']) ? 'F' : $bt_e($sr['gl'] ?? '—'); ?></td>
                            <?php elseif ($ck === 'grade_point' || $ck === 'gpa'): ?>
                                <td><?php echo !empty($sr['fail']) ? '0' : $bt_e($bt_fmt_clean($sr['gp'] ?? 0)); ?></td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                    <tr style="background:#f1f5f9;font-weight:800;">
                        <td colspan="<?php echo $bt_tot_span; ?>" style="text-align:right;padding-right:10px;">Total</td>
                        <?php foreach ($bt_active_cols as $cidx => $ck): if ($cidx + 1 < $bt_tot_span) { continue; } ?>
                            <?php if ($ck === 'total'): ?>
                                <td><?php echo $bt_fmt_opt($bt_obt_tot); ?></td>
                            <?php elseif ($ck === 'letter_grade' || $ck === 'grade'): ?>
                                <td><?php echo $bt_e($rep['overall_gl'] ?? ($overall_gl ?? ($result['overall_gl'] ?? ($overall_fail ? 'F' : '—')))); ?></td>
                            <?php elseif ($ck === 'grade_point' || $ck === 'gpa'): ?>
                                <td><?php echo number_format((float) ($rep['overall_gpa'] ?? ($overall_gpa ?? ($result['overall_gpa'] ?? 0))), 2); ?></td>
                            <?php else: ?>
                                <td>—</td>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </tr>
                </tbody>
            </table>
            <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

            <div class="bt-det-mid">
                <table class="bt-det-box">
                    <thead><tr><th colspan="2">Result</th></tr></thead>
                    <tbody>
                        <tr><th>Result Status</th><td><?php echo !empty($rep['overall_fail'] ?? ($overall_fail ?? ($result['overall_fail'] ?? false))) ? 'Failed' : 'Passed'; ?></td></tr>
                        <tr><th>Section Position</th><td><?php echo $class_position !== null ? (int) $class_position : '—'; ?></td></tr>
                        <tr><th>Failed Subject(s)</th><td><?php echo $bt_fail_cnt; ?></td></tr>
                        <tr><th>Mark Percentage</th><td><?php echo (int) $bt_pct; ?>%</td></tr>
                    </tbody>
                </table>

                <?php if (!empty($RC_ATTEND)): ?>
                <table class="bt-det-box">
                    <thead><tr><th colspan="2">Attendance</th></tr></thead>
                    <tbody>
                        <tr><th>Total Working Day</th><td><?php echo (int) $working_days; ?></td></tr>
                        <tr><th>Total Present</th><td><?php echo (int) $present_days; ?></td></tr>
                        <?php if (!isset($RC_SHOW_ABSENT) || $RC_SHOW_ABSENT): ?>
                        <tr><th>Total Absent</th><td><?php echo (int) $absent_days; ?></td></tr>
                        <?php endif; ?>
                        <tr><th>Attendance Percentage</th><td><?php echo (int) $bt_att_pct; ?>%</td></tr>
                    </tbody>
                </table>
                <?php endif; ?>

                <?php if (!empty($RC_PHOTO_QR)): ?>
                <div class="bt-det-qr">
                    <div id="rcQrBox_<?php echo (int) $rc_idx; ?>"></div>
                </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($RC_REMARKS)): ?>
            <div class="bt-det-comment">
                <strong>Teacher Comment:</strong>
                <?php if ($bt_remark_txt !== ''): ?><div><?php echo $bt_e($bt_remark_txt); ?></div><?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="bt-foot-sigs" style="padding:18px 24px 4px;">
                <div class="bt-sig-col"><div class="bt-sig-line"><?php echo $bt_e($bt_left_sig_lbl); ?></div></div>
                <div class="bt-sig-col"><div class="bt-sig-line"><?php echo $bt_e($bt_right_sig_lbl); ?></div></div>
            </div>

            <div style="margin-top:8px;">
                <?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => !empty($RC_SHOW_POWERED), 'size' => 'full', 'align' => 'center']); ?>
            </div>
        <?php else: ?>
        <div class="bt-board-head">
            <h2><?php echo $bt_e($bt_board_title); ?></h2>
            <h3>BANGLADESH</h3>
            <div class="bt-exam-sub"><?php echo $bt_e($term_name ?: 'Annual Examination'); ?> &mdash; <?php echo $bt_e($sheet_session_name ?? date('Y')); ?></div>
        </div>

        <div class="bt-mid-row">
            <div class="bt-serial">Serial No. <strong><?php echo $bt_e($bt_serial); ?></strong></div>
            <div class="bt-crest-wrap">
                <?php if (!empty($inst_logo)): ?>
                    <img src="../<?php echo $bt_e($inst_logo); ?>" alt="Crest"><br>
                <?php endif; ?>
                <div class="bt-transcript-lbl">Academic Transcript</div>
            </div>
            <div>
                <table class="bt-scale-tbl">
                    <thead><tr><th>Letter Grade</th><th>Class Interval</th><th>Grade Point</th></tr></thead>
                    <tbody>
                        <?php foreach ($grade_bands as $gb): ?>
                        <tr>
                            <td><?php echo $bt_e($gb['grade_letter']); ?></td>
                            <td><?php echo $bt_e($bt_fmt_clean($gb['mark_from'])); ?>-<?php echo $bt_e($bt_fmt_clean($gb['mark_to'])); ?></td>
                            <td><?php echo $bt_e($bt_fmt_clean($gb['gpa'])); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <table class="bt-meta-tbl">
            <tr><td class="bt-k">Name of Student</td><td class="bt-c">:</td><td class="bt-v"><?php echo $bt_e($student['name_en'] ?? ''); ?></td></tr>
            <tr><td class="bt-k">Father's Name</td><td class="bt-c">:</td><td class="bt-v"><?php echo $bt_e($student['father_name'] ?: '—'); ?></td></tr>
            <tr><td class="bt-k">Mother's Name</td><td class="bt-c">:</td><td class="bt-v"><?php echo $bt_e($student['mother_name'] ?: '—'); ?></td></tr>
            <tr><td class="bt-k">Name of Institution</td><td class="bt-c">:</td><td class="bt-v"><?php echo $bt_e($inst_display_name); ?><?php echo $bt_code !== '' ? ' [ ' . $bt_e($bt_code) . ' ]' : ''; ?></td></tr>
            <tr><td class="bt-k">Name of Centre</td><td class="bt-c">:</td><td class="bt-v"><?php echo $bt_e($addr_line ?: $inst_display_name); ?></td></tr>
            <tr>
                <td class="bt-k">Roll No.</td><td class="bt-c">:</td>
                <td class="bt-v">
                    <?php echo $bt_e($student['roll_no'] ?? '—'); ?>
                    <span style="font-style:normal;margin-left:24px;color:#1e293b;">Registration No. :</span>
                    <strong><?php echo $bt_e($student['student_id'] ?? '—'); ?></strong>
                </td>
            </tr>
            <tr><td class="bt-k">Class / Session</td><td class="bt-c">:</td><td class="bt-v"><?php echo $bt_e($student['class_name'] ?? '—'); ?> (<?php echo $bt_e($sheet_session_name ?? date('Y')); ?>)</td></tr>
            <tr><td class="bt-k">Type of Student</td><td class="bt-c">:</td><td class="bt-v">Regular</td></tr>
        </table>

        <table class="bt-marks-tbl">
            <thead>
                <tr>
                    <th style="width:48px;">Sl.<br>No.</th>
                    <th class="tl">Name of Subjects</th>
                    <th style="width:68px;">Letter<br>Grade</th>
                    <th style="width:64px;">Grade<br>Point</th>
                    <th style="width:110px;">GPA<br><small>(Without Additional Subject)</small></th>
                    <th style="width:66px;">GPA</th>
                </tr>
            </thead>
            <tbody>
                <?php
                $bt_total_comp = max(1, count($bt_comp_rows));
                $bt_has_opt = !empty($bt_opt_rows);
                foreach ($bt_comp_rows as $cidx => $cr):
                ?>
                <tr>
                    <td><?php echo $cidx + 1; ?></td>
                    <td class="tl"><?php echo $bt_e($cr['name']); ?></td>
                    <td><?php echo !empty($cr['fail']) ? 'F' : $bt_e($cr['gl']); ?></td>
                    <td><?php echo !empty($cr['fail']) ? '0' : $bt_e($bt_fmt_clean($cr['gp'])); ?></td>
                    <?php if ($cidx === 0): ?>
                        <td rowspan="<?php echo $bt_total_comp; ?>" class="bt-gpa-big" style="vertical-align:middle;">
                            <?php echo number_format($bt_gpa_no_opt, 2); ?>
                        </td>
                        <td rowspan="<?php echo $bt_total_comp + ($bt_has_opt ? 1 : 0); ?>" class="bt-gpa-big" style="vertical-align:middle;">
                            <?php echo $overall_fail ? '0.00' : number_format((float) $overall_gpa, 2); ?>
                        </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>

                <?php if ($bt_has_opt): ?>
                    <tr class="bt-add-hdr"><td colspan="5">Additional Subject:</td></tr>
                    <?php foreach ($bt_opt_rows as $oidx => $orow):
                        $ogp_above = max(0.0, (float) $orow['gp'] - 2.0);
                    ?>
                    <tr>
                        <td><?php echo count($bt_comp_rows) + $oidx + 1; ?></td>
                        <td class="tl"><?php echo $bt_e($orow['name']); ?></td>
                        <td><?php echo !empty($orow['not_taken']) ? '—' : $bt_e($orow['gl']); ?></td>
                        <td><?php echo !empty($orow['not_taken']) ? '—' : $bt_e($bt_fmt_clean($orow['gp'])); ?></td>
                        <td colspan="2" style="padding:3px 6px;">
                            <div style="font-size:10.5px;border-bottom:1px solid #334155;padding-bottom:2px;margin-bottom:2px;">GP Above 2</div>
                            <strong><?php echo !empty($orow['not_taken']) ? '0.0' : number_format($ogp_above, 1); ?></strong>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
        <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

        <div class="bt-foot-sigs">
            <div style="flex:1.1;text-align:left;">
                <div style="color:#334155;margin-bottom:2px;">Date of Publication of Results</div>
                <strong style="font-size:12px;"><?php echo $bt_e($bt_pub_date); ?>.</strong>
            </div>
            <div class="bt-sig-col"><div class="bt-sig-line">Written by</div></div>
            <div class="bt-sig-col"><div class="bt-sig-line">Compared by</div></div>
            <div class="bt-sig-col"><div class="bt-sig-line">Controller of Examinations</div></div>
        </div>

        <div style="margin-top:8px;">
            <?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => $rc_show_powered ?? true, 'size' => 'full', 'align' => 'center']); ?>
        </div>
        <?php endif; ?>
    </div>
</div>
