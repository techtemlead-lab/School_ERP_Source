<?php
// admin/partials/report_card_modern_emerald.php
// "Modern Emerald & Gold" — Portrait sage/emerald & gold marksheet with pill marks,
// 1st+2nd paper GP/LG pair merge, Optional GPA note, Progress checkboxes & Verification QR.
require_once __DIR__ . '/../../config/modern_print_kit.php';

$me_fmt = static function ($n): string {
    $v = (float) $n;
    return number_format($v, 2);
};
$me_fmt_clean = static function ($n): string {
    $v = (float) $n;
    return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
};
$me_inst = [
    'name'          => (string) ($inst_display_name ?? ($institute['institute_name'] ?? 'Educational Institute')),
    'code'          => (string) ($institute['institute_code'] ?? ''),
    'eiin'          => (string) ($inst_eiin ?? ($institute['eiin'] ?? '')),
    'board'         => (string) ($institute['board_name'] ?? ''),
    'estd'          => (string) ($institute['established_year'] ?? ''),
    'address'       => (string) ($addr_line ?? ($institute['address'] ?? '')),
    'phone'         => (string) ($inst_phone ?? ($institute['phone'] ?? '')),
    'email'         => (string) ($institute['email'] ?? ''),
    'logo'          => (string) ($inst_logo ?? ($institute['logo'] ?? '')),
    'principal_sig' => (string) ($institute['principal_signature'] ?? ($institute['head_signature'] ?? '')),
];
$me_highest = $rep['subject_highest'] ?? ($subject_highest_map ?? []);
$me_stu_id_str = (string) ($student['student_id'] ?? ($student['id'] ?? '0'));
$me_verify_code = mpk_verify_code('EMS', $me_stu_id_str . '|' . (string) ($term_name ?? '') . '|' . (string) ($sheet_session_name ?? ''));
$me_qr_payload = ($me_inst['code'] ? $me_inst['code'] . ':' : '') . $me_verify_code . '|ID:' . $me_stu_id_str . '|ROLL:' . (string) ($student['roll_no'] ?? '');

// Detect active exam parts used by subjects in this marksheet
$me_parts_map = [];
foreach ($all_parts ?? [] as $ap) {
    $me_parts_map[(int) $ap['id']] = trim((string) ($ap['part_short_name'] ?? $ap['part_name']));
}
$me_active_pids = [];
foreach ($subject_rows as $sr_p) {
    $sid_p = (int) ($sr_p['subject_id'] ?? 0);
    if (isset($rc_comp_defs[$sid_p]['parts']) && is_array($rc_comp_defs[$sid_p]['parts'])) {
        foreach ($rc_comp_defs[$sid_p]['parts'] as $pid_p => $pinfo_p) {
            if ((float) ($pinfo_p['full_mark_exam'] ?? 0) > 0) {
                $me_active_pids[(int) $pid_p] = $me_parts_map[(int) $pid_p] ?? ('Part ' . $pid_p);
            }
        }
    }
}
if (!$me_active_pids) {
    $me_active_pids = [0 => 'Marks'];
}
$me_part_count = count($me_active_pids);
$me_comp_marks = $rep['comp_marks'] ?? ($rep['marks_orig'] ?? []);
$me_comp_att   = $rep['att_orig'] ?? [];

// Separate compulsory & optional subjects while detecting 1st + 2nd paper pairs
$me_comp_rows = [];
$me_opt_rows  = [];
foreach ($subject_rows as $sr_item) {
    if (!empty($sr_item['optional'])) {
        $me_opt_rows[] = $sr_item;
    } else {
        $me_comp_rows[] = $sr_item;
    }
}

$me_pair_base = static function (string $name): ?array {
    if (preg_match('/^(.+?)\s+(1st|first|i)\s*paper$/iu', trim($name), $m)) {
        return ['base' => mb_strtolower(trim($m[1])), 'ord' => 1];
    }
    if (preg_match('/^(.+?)\s+(2nd|second|ii)\s*paper$/iu', trim($name), $m)) {
        return ['base' => mb_strtolower(trim($m[1])), 'ord' => 2];
    }
    return null;
};

// Map paired rows: index => ['rowspan' => 2|0, 'gp' => ..., 'gl' => ..., 'fail' => ...]
$me_pair_meta = [];
$me_n_comp = count($me_comp_rows);
for ($i = 0; $i < $me_n_comp; $i++) {
    if (isset($me_pair_meta[$i])) {
        continue;
    }
    $p1 = $me_pair_base((string) ($me_comp_rows[$i]['name'] ?? ''));
    if ($p1 && $p1['ord'] === 1 && $i + 1 < $me_n_comp) {
        $p2 = $me_pair_base((string) ($me_comp_rows[$i + 1]['name'] ?? ''));
        if ($p2 && $p2['ord'] === 2 && $p1['base'] === $p2['base']) {
            $comb_obt  = (float) $me_comp_rows[$i]['obtained'] + (float) $me_comp_rows[$i + 1]['obtained'];
            $comb_full = (float) $me_comp_rows[$i]['full'] + (float) $me_comp_rows[$i + 1]['full'];
            $comb_pct  = $comb_full > 0 ? ($comb_obt / $comb_full) * 100 : 0.0;
            $comb_fail = (!empty($me_comp_rows[$i]['fail']) || !empty($me_comp_rows[$i + 1]['fail']));
            $comb_gl   = 'F';
            $comb_gp   = 0.00;
            if (!$comb_fail && !empty($grade_bands)) {
                $mb = rc_match_grade_band($comb_pct, $grade_bands);
                if ($mb) {
                    $comb_gl = (string) $mb['grade_letter'];
                    $comb_gp = (float) $mb['gpa'];
                }
                if ($comb_gl === 'F') {
                    $comb_fail = true;
                }
            }
            $me_pair_meta[$i]     = ['rowspan' => 2, 'gl' => $comb_gl, 'gp' => $comb_gp, 'fail' => $comb_fail];
            $me_pair_meta[$i + 1] = ['rowspan' => 0];
            continue;
        }
    }
    $me_pair_meta[$i] = [
        'rowspan' => 1,
        'gl'      => !empty($me_comp_rows[$i]['fail']) ? 'F' : (string) $me_comp_rows[$i]['gl'],
        'gp'      => !empty($me_comp_rows[$i]['fail']) ? 0.00 : (float) $me_comp_rows[$i]['gp'],
        'fail'    => !empty($me_comp_rows[$i]['fail']),
    ];
}

$me_gl_pill = static function (string $gl, bool $fail): string {
    if ($fail || strtoupper($gl) === 'F') {
        return '<span class="mpk-pill-red">F</span>';
    }
    if (in_array(strtoupper($gl), ['A+', 'A'], true)) {
        return '<span class="mpk-pill-green">' . mpk_e($gl) . '</span>';
    }
    if (in_array(strtoupper($gl), ['A-', 'B'], true)) {
        return '<span class="mpk-pill-amber">' . mpk_e($gl) . '</span>';
    }
    return '<span class="mpk-pill-slate">' . mpk_e($gl) . '</span>';
};
?>
<?php echo mpk_css('portrait'); ?>
<style>
.me-stu-row {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 10px;
}
.me-stu-card {
    flex: 1;
    min-width: 0;
}
.me-name-banner {
    background: #edf5f1;
    border-left: 3.5px solid #c59a2d;
    border-right: 3.5px solid #c59a2d;
    border-radius: 5px;
    padding: 5px 10px;
    text-align: center;
    font-size: 13.5px;
    font-weight: 800;
    color: #0f3f2d;
    margin-bottom: 4px;
}
.me-parent-bar {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 5px;
    padding: 3.5px 10px;
    text-align: center;
    font-size: 10.5px;
    color: #334155;
    margin-bottom: 7px;
}
.me-meta-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 3px 16px;
    font-size: 11px;
    padding: 0 4px;
}
.me-meta-grid div span { color: #64748b; }
.me-meta-grid div strong { color: #0f172a; margin-left: 4px; }
.me-scale-box table {
    border-collapse: collapse;
    font-size: 8.5px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    overflow: hidden;
}
.me-scale-box th {
    background: #edf5f1;
    color: #0f3f2d;
    padding: 2px 5px;
    border: 1px solid #d5e5dc;
    text-align: center;
    font-weight: 700;
}
.me-scale-box td {
    padding: 1.5px 5px;
    border: 1px solid #e2e8f0;
    text-align: center;
}
.me-mark-pair {
    display: inline-flex;
    align-items: center;
    background: #ffffff;
    border: 1px solid #cfe3d8;
    border-radius: 999px;
    overflow: hidden;
    font-size: 9.5px;
    font-weight: 700;
}
.me-mark-pair .obt {
    background: #e3f3eb;
    color: #0f5132;
    padding: 1px 6px;
}
.me-mark-pair .full {
    background: #f8fafc;
    color: #475569;
    padding: 1px 6px;
    border-left: 1px solid #cfe3d8;
}
.me-opt-note td {
    background: #f8fafc !important;
    color: #64748b;
    font-size: 9.5px;
    font-style: italic;
    text-align: center;
    padding: 4px 8px !important;
}
.me-sum-table {
    width: 100%;
    border-collapse: collapse;
    border: 1px solid #cbd9d1;
    border-radius: 8px;
    overflow: hidden;
    font-size: 10.5px;
    margin-bottom: 6px;
}
.me-sum-table td {
    border: 1px solid #e2e8f0;
    padding: 4px 8px;
    text-align: center;
}
.me-sum-table td.me-lbl-cell {
    width: 155px;
    background: #f8fafc;
    font-weight: 700;
    color: #0f3f2d;
}
.me-prog-chk {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    margin: 0 8px;
    font-weight: 600;
    color: #1e293b;
}
.me-prog-box {
    display: inline-block;
    width: 11px;
    height: 11px;
    border: 1.2px solid #475569;
    border-radius: 2px;
}
@media print {
    .mpk-sheet.me-page-break { page-break-after: always; break-after: page; }
}
</style>

<div class="mpk-sheet<?php echo ($rc_idx < count($reports) - 1) ? ' me-page-break' : ''; ?>">
    <?php
    $me_title = 'Result Sheet — ' . ($sheet_session_name ?? date('Y'));
    echo mpk_header($me_inst, $me_title, [
        'photo'          => !empty($RC_PHOTO_QR) ? (string) ($student['photo_path'] ?? '') : '',
        'photo_initials' => !empty($RC_PHOTO_QR) ? mpk_initials((string) ($student['name_en'] ?? 'ST')) : '',
    ]);
    ?>

    <div class="me-stu-row">
        <div class="me-stu-card">
            <div class="me-name-banner"><?php echo mpk_e($student['name_en'] ?? ''); ?></div>
            <div class="me-parent-bar">
                Father: <strong><?php echo mpk_e($student['father_name'] ?: '—'); ?></strong>
                &nbsp;&middot;&nbsp;
                Mother: <strong><?php echo mpk_e($student['mother_name'] ?: '—'); ?></strong>
            </div>
            <div class="me-meta-grid">
                <?php if ($RC_ROLL): ?><div><span>Roll</span><strong><?php echo mpk_e($student['roll_no'] ?? '—'); ?></strong></div><?php endif; ?>
                <div><span>Class</span><strong><?php echo mpk_e($student['class_name'] ?? '—'); ?><?php echo !empty($student['group_name']) ? ' (' . mpk_e($student['group_name']) . ')' : ''; ?></strong></div>
                <div><span>Section</span><strong><?php echo mpk_e($student['section_name'] ?: '—'); ?></strong></div>
                <div><span>Shift</span><strong><?php echo mpk_e($student['shift_name'] ?: '—'); ?></strong></div>
                <div><span>Session</span><strong><?php echo mpk_e($sheet_session_name ?? date('Y')); ?></strong></div>
                <div><span>ID</span><strong><?php echo mpk_e($student['student_id'] ?? '—'); ?></strong></div>
            </div>
        </div>

        <div class="me-scale-box">
            <table>
                <thead><tr><th>Grade</th><th>Marks (%)</th><th>GP</th></tr></thead>
                <tbody>
                    <?php foreach ($grade_bands as $gb): ?>
                    <tr>
                        <td><strong><?php echo mpk_e($gb['grade_letter']); ?></strong></td>
                        <td><?php echo mpk_e($me_fmt_clean($gb['mark_from'])); ?>-<?php echo mpk_e($me_fmt_clean($gb['mark_to'])); ?></td>
                        <td><?php echo number_format((float) $gb['gpa'], 1); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="mpk-right-slot" style="width:84px;">
            <div class="mpk-qr-box">
                <div class="mpk-qr" data-qr="<?php echo mpk_e($me_qr_payload); ?>" data-size="60"></div>
            </div>
            <div style="font-size:8px;color:#64748b;margin-top:3px;">Scan to verify</div>
            <div class="mpk-qr-code-txt"><?php echo mpk_e($me_verify_code); ?></div>
        </div>
    </div>

    <table class="mpk-table">
        <thead>
            <tr>
                <th rowspan="2" style="min-width:130px;">Subject</th>
                <th colspan="<?php echo $me_part_count; ?>" class="tc"><?php echo mpk_e($term_name ?: 'Examination'); ?></th>
                <th rowspan="2" class="tc">Marks</th>
                <th rowspan="2" class="tc">Highest</th>
                <?php if ($RC_SUBJ_GP): ?><th rowspan="2" class="tc">Grade Point</th><?php endif; ?>
                <?php if ($RC_SUBJ_GL): ?><th rowspan="2" class="tc">Letter Grade</th><?php endif; ?>
            </tr>
            <tr>
                <?php foreach ($me_active_pids as $plbl): ?>
                    <th class="tc" style="background:#0f3f2d;"><?php echo mpk_e($plbl); ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($me_comp_rows as $idx => $sr):
                $sid = (int) $sr['subject_id'];
                $hi_val = $me_highest[$sid] ?? null;
                $pm = $me_pair_meta[$idx] ?? ['rowspan' => 1, 'gl' => $sr['gl'], 'gp' => $sr['gp'], 'fail' => !empty($sr['fail'])];
            ?>
            <tr<?php echo ($idx % 2 === 1) ? ' class="mpk-row-soft"' : ''; ?>>
                <td><strong><?php echo mpk_e($sr['name']); ?></strong></td>
                <?php foreach ($me_active_pids as $pid => $_pl):
                    $pdef = $rc_comp_defs[$sid]['parts'][$pid] ?? null;
                    $pfull = (float) ($pdef['full_mark_exam'] ?? 0);
                    $is_abs = (($me_comp_att[$sid][$pid] ?? 'Present') === 'Absent');
                    $mval = $me_comp_marks[$sid][$pid] ?? null;
                ?>
                    <td class="tc">
                        <?php if ($pid === 0 && $me_part_count === 1): ?>
                            <span class="me-mark-pair"><span class="obt"><?php echo $me_fmt($sr['obtained']); ?></span><span class="full"><?php echo $me_fmt_clean($sr['full']); ?></span></span>
                        <?php elseif ($pfull <= 0): ?>
                            <span class="text-muted">—</span>
                        <?php elseif ($is_abs): ?>
                            <span class="mpk-pill-red">Ab</span>
                        <?php elseif ($mval === null): ?>
                            <span class="text-muted">—</span>
                        <?php else: ?>
                            <span class="me-mark-pair"><span class="obt"><?php echo $me_fmt($mval); ?></span><span class="full"><?php echo $me_fmt_clean($pfull); ?></span></span>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
                <td class="tc"><strong><?php echo $me_fmt($sr['obtained']); ?></strong></td>
                <td class="tc"><?php echo $hi_val !== null ? $me_fmt($hi_val) : '—'; ?></td>
                <?php if ($pm['rowspan'] > 0): ?>
                    <?php if ($RC_SUBJ_GP): ?>
                    <td class="tc" <?php echo $pm['rowspan'] > 1 ? 'rowspan="' . (int) $pm['rowspan'] . '"' : ''; ?>>
                        <strong><?php echo number_format((float) $pm['gp'], 2); ?></strong>
                    </td>
                    <?php endif; ?>
                    <?php if ($RC_SUBJ_GL): ?>
                    <td class="tc" <?php echo $pm['rowspan'] > 1 ? 'rowspan="' . (int) $pm['rowspan'] . '"' : ''; ?>>
                        <?php echo $me_gl_pill((string) $pm['gl'], !empty($pm['fail'])); ?>
                    </td>
                    <?php endif; ?>
                <?php endif; ?>
            </tr>
            <?php endforeach; ?>

            <?php foreach ($me_opt_rows as $osr):
                $osid = (int) $osr['subject_id'];
                $ohi  = $me_highest[$osid] ?? null;
                $obonus = (float) ($osr['opt_gp_add'] ?? max(0.0, (float) $osr['gp'] - 2.0));
            ?>
            <tr class="me-opt-note">
                <td colspan="<?php echo 3 + $me_part_count + ($RC_SUBJ_GP ? 1 : 0) + ($RC_SUBJ_GL ? 1 : 0); ?>">
                    GPA logic: only the optional subject's points above 2.00 count — <?php echo mpk_e($osr['name']); ?>: <?php echo number_format((float) $osr['gp'], 2); ?> &minus; 2.00 = <?php echo number_format($obonus, 2); ?> added to the GPA
                </td>
            </tr>
            <tr>
                <td>
                    <strong><?php echo mpk_e($osr['name']); ?></strong>
                    <span class="mpk-pill-amber" style="font-size:8px;margin-left:3px;">OPTIONAL</span>
                </td>
                <?php foreach ($me_active_pids as $pid => $_pl):
                    $pdef = $rc_comp_defs[$osid]['parts'][$pid] ?? null;
                    $pfull = (float) ($pdef['full_mark_exam'] ?? 0);
                    $is_abs = (($me_comp_att[$osid][$pid] ?? 'Present') === 'Absent');
                    $mval = $me_comp_marks[$osid][$pid] ?? null;
                ?>
                    <td class="tc">
                        <?php if (!empty($osr['not_taken'])): ?>
                            —
                        <?php elseif ($pid === 0 && $me_part_count === 1): ?>
                            <span class="me-mark-pair"><span class="obt"><?php echo $me_fmt($osr['obtained']); ?></span><span class="full"><?php echo $me_fmt_clean($osr['full']); ?></span></span>
                        <?php elseif ($pfull <= 0 || $mval === null): ?>
                            —
                        <?php elseif ($is_abs): ?>
                            <span class="mpk-pill-red">Ab</span>
                        <?php else: ?>
                            <span class="me-mark-pair"><span class="obt"><?php echo $me_fmt($mval); ?></span><span class="full"><?php echo $me_fmt_clean($pfull); ?></span></span>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
                <td class="tc"><strong><?php echo !empty($osr['not_taken']) ? '—' : $me_fmt($osr['obtained']); ?></strong></td>
                <td class="tc"><?php echo $ohi !== null ? $me_fmt($ohi) : '—'; ?></td>
                <?php if ($RC_SUBJ_GP): ?><td class="tc"><strong><?php echo !empty($osr['not_taken']) ? '—' : number_format((float) $osr['gp'], 2); ?></strong></td><?php endif; ?>
                <?php if ($RC_SUBJ_GL): ?><td class="tc"><?php echo !empty($osr['not_taken']) ? '—' : $me_gl_pill((string) $osr['gl'], !empty($osr['fail'])); ?></td><?php endif; ?>
            </tr>
            <?php endforeach; ?>

            <tr class="mpk-row-total">
                <td colspan="<?php echo 1 + $me_part_count; ?>" class="tc">Total</td>
                <td class="tc"><?php echo $me_fmt($obtained_total); ?></td>
                <td class="tc">—</td>
                <?php if ($RC_SUBJ_GP): ?>
                <td class="tc"><?php echo $RC_FINAL_GL_GP ? ($overall_fail ? '0.00' : number_format((float) $overall_gpa, 2)) : '—'; ?></td>
                <?php endif; ?>
                <?php if ($RC_SUBJ_GL): ?>
                <td class="tc"><?php echo $RC_FINAL_GL_GP ? $me_gl_pill($overall_fail ? 'F' : (string) $overall_gl, (bool) $overall_fail) : '—'; ?></td>
                <?php endif; ?>
            </tr>
        </tbody>
    </table>

    <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

    <table class="me-sum-table">
        <tr>
            <td class="me-lbl-cell"><span class="mpk-pill-slate">Merit</span></td>
            <td>
                <span class="mpk-pill-slate"><?php echo ($show_merit && $class_position !== null) ? (int) $class_position : '—'; ?></span>
                &nbsp;|&nbsp;
                <span style="color:#64748b;font-weight:700;">Failed</span>
                <span class="<?php echo $fail_subject_count > 0 ? 'mpk-pill-red' : 'mpk-pill-green'; ?>"><?php echo (int) $fail_subject_count; ?></span>
            </td>
        </tr>
        <?php if (!isset($RC_ATTEND) || $RC_ATTEND): ?>
        <tr>
            <td class="me-lbl-cell"><span class="mpk-pill-green">Academic Day</span></td>
            <td><span class="mpk-pill-slate"><?php echo (int) ($working_days ?? 0); ?></span></td>
        </tr>
        <tr>
            <td class="me-lbl-cell"><span class="mpk-pill-green">Present</span></td>
            <td><span class="mpk-pill-green"><?php echo (int) ($present_days ?? 0); ?></span></td>
        </tr>
        <?php if (!isset($RC_SHOW_ABSENT) || $RC_SHOW_ABSENT): ?>
        <tr>
            <td class="me-lbl-cell"><span class="mpk-pill-red">Absent</span></td>
            <td><span class="mpk-pill-red"><?php echo (int) ($absent_days ?? 0); ?></span></td>
        </tr>
        <?php endif; ?>
        <?php endif; ?>
        <tr>
            <td class="me-lbl-cell">Progress</td>
            <td>
                <span class="me-prog-chk"><span class="me-prog-box"></span> Good</span>
                <span class="me-prog-chk"><span class="me-prog-box"></span> Need Improvement</span>
                <span class="me-prog-chk"><span class="me-prog-box"></span> Bad</span>
            </td>
        </tr>
    </table>

    <table class="me-sum-table">
        <tr>
            <td rowspan="2" class="me-lbl-cell" style="vertical-align:middle;">Authorization</td>
            <td style="font-weight:700;background:#f8fafc;">Teacher's Signature</td>
            <td style="font-weight:700;background:#f8fafc;">Guardian's Signature</td>
            <td style="font-weight:700;background:#f8fafc;">Principal's Signature</td>
        </tr>
        <tr>
            <td style="height:44px;vertical-align:bottom;color:#64748b;">------------------------</td>
            <td style="height:44px;vertical-align:bottom;color:#64748b;">------------------------</td>
            <td style="height:44px;vertical-align:bottom;">
                <?php if (!empty($me_inst['principal_sig'])): ?>
                    <img src="<?php echo mpk_e(mpk_asset_url($me_inst['principal_sig'])); ?>" alt="Principal" style="max-height:30px;width:auto;">
                <?php else: ?>
                    <span style="color:#64748b;">------------------------</span>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <?php echo mpk_footer('report_card', $rc_show_powered ?? true, ''); ?>
</div>
<?php echo mpk_qr_script(); ?>
