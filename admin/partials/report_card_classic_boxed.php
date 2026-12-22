<?php
/**
 * admin/partials/report_card_classic_boxed.php
 * "Classic Boxed Progress Report" — Monochrome bordered A4 portrait Progress Report
 * featuring Student Info + Grade Scale, Full/Highest/Monthly/Formative/Exam/Total/LG/GP,
 * Result & Attendance summary boxes, QR verification, large Teacher Comment box & signatures.
 */

$cb_logo = (!empty($inst_logo_path) && file_exists(__DIR__ . '/../../' . ltrim($inst_logo_path, '/')))
    ? '../' . ltrim($inst_logo_path, '/')
    : '';
$cb_has_logo = $cb_logo !== '';
$cb_is_custom_grp = !empty($rc_custom_group_name);
$cb_is_ar_only = ($arabic_mode === 'arabic_only');
$cb_term_clean = trim((string) ($term_name ?? ''));
$cb_part_clean = trim((string) ($part_name ?? ''));
$cb_year_clean = trim((string) ($rc_year_label ?? ''));
$cb_subtitle = $cb_term_clean;
if ($cb_part_clean !== '' && $cb_part_clean !== '()' && !preg_match('/^\(\s*\)$/', $cb_part_clean)) {
    $cb_subtitle .= ' (' . trim($cb_part_clean, "() \t\n\r\0\x0B") . ')';
}
if ($cb_year_clean !== '' && strpos($cb_term_clean, $cb_year_clean) === false) {
    $cb_subtitle .= ' ' . $cb_year_clean;
}
if ($cb_is_ar_only) {
    $cb_subtitle .= ' — Arabic Result';
} elseif ($cb_is_custom_grp) {
    $cb_subtitle .= ' — ' . $rc_custom_group_name;
}
$cb_logo_pos = in_array((string) ($rc_settings['report_card_logo_position'] ?? 'left'), ['left', 'center', 'right'], true)
    ? (string) $rc_settings['report_card_logo_position']
    : 'left';

$cb_full_total = (float) ($rep['full_total'] ?? ($full_total ?? ($result['full_total'] ?? 0)));
$cb_obt_total  = (float) ($rep['obtained_total'] ?? ($obtained_total ?? ($result['obtained_total'] ?? 0)));
$cb_pct        = $cb_full_total > 0 ? round(($cb_obt_total / $cb_full_total) * 100) : 0;
$cb_att_pct    = $working_days > 0 ? round(($present_days / $working_days) * 100) : 0;
$cb_remark_txt = trim((string) ($overall_remarks ?? ''));

$cb_cc_cells = is_array($cc_resolved['cells'] ?? null) ? $cc_resolved['cells'] : (is_array($cc_resolved ?? null) ? $cc_resolved : []);
$cb_highest  = $rep['subject_highest'] ?? ($subject_highest_map ?? []);
$cb_cell_val = static function (array $srow, string $key): ?float {
    $c = $srow[$key] ?? ($srow['components'][$key] ?? null);
    if (!is_array($c)) {
        return null;
    }
    if (array_key_exists('applicable', $c) && empty($c['applicable'])) {
        return null;
    }
    if (!empty($c['absent'])) {
        return null;
    }
    $raw = array_key_exists('value', $c) ? $c['value'] : ($c['val'] ?? null);
    if ($raw === null || $raw === '') {
        return null;
    }
    return is_numeric($raw) ? (float) $raw : null;
};
$cb_fmt = static function (?float $v): string {
    if ($v === null) {
        return '—';
    }
    return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
};
?>
<?php if ($rc_idx === 0): ?>
<style>
.cb-page {
    width: 100%;
    max-width: 196mm;
    margin: 0 auto 14px;
    padding: 14px 16px 12px;
    background: #fff;
    border: 1.5px solid #111;
    color: #111;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif;
    font-size: 11.5px;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
}
.cb-head { text-align: center; margin-bottom: 10px; }
.cb-head-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 10px; }
.cb-head-logo { width: 70px; flex: 0 0 70px; text-align: center; }
.cb-head-logo img { height: 58px; max-width: 70px; width: auto; object-fit: contain; display: block; margin: 0 auto; }
.cb-head-spacer { width: 70px; flex: 0 0 70px; }
.cb-head-center { flex: 1 1 auto; text-align: center; }
.cb-head h2, .cb-head-center h2 { margin: 0; font-size: 21px; font-weight: 800; color: #000; letter-spacing: .2px; }
.cb-head .cb-addr, .cb-head-center .cb-addr { font-size: 12px; color: #222; margin-top: 2px; }
.cb-head .cb-logo { height: 54px; width: auto; object-fit: contain; margin: 6px auto; display: block; }
.cb-head .cb-title, .cb-head-center .cb-title { font-size: 15px; font-weight: 800; margin-top: 4px; line-height: 1.3; }
.cb-top-grid { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 12px; }
.cb-info-tbl { width: 64%; border-collapse: collapse; font-size: 11.2px; }
.cb-info-tbl th, .cb-info-tbl td { border: 1px solid #222; padding: 3.5px 7px; text-align: left; }
.cb-info-tbl th { width: 34%; font-weight: 700; background: #f8f9fa; }
.cb-grade-tbl { width: 32%; border-collapse: collapse; font-size: 10.5px; text-align: center; }
.cb-grade-tbl th, .cb-grade-tbl td { border: 1px solid #222; padding: 2.2px 4px; text-align: center; }
.cb-grade-tbl th { font-weight: 700; background: #f8f9fa; }
.cb-marks-tbl { width: 100%; border-collapse: collapse; font-size: 11px; margin-bottom: 12px; }
.cb-marks-tbl th, .cb-marks-tbl td { border: 1px solid #222; padding: 4.5px 5px; text-align: center; }
.cb-marks-tbl th { font-weight: 700; background: #f8f9fa; }
.cb-marks-tbl td.cb-subj { text-align: left; font-weight: 600; padding-left: 7px; }
.cb-marks-tbl tr.cb-total td { font-weight: 800; background: #f8f9fa; }
.cb-mid-grid { display: flex; justify-content: space-between; align-items: center; gap: 14px; margin-bottom: 12px; }
.cb-box-tbl { width: 35%; border-collapse: collapse; font-size: 11px; }
.cb-box-tbl th, .cb-box-tbl td { border: 1px solid #222; padding: 4px 7px; }
.cb-box-tbl thead th { background: #f8f9fa; text-align: center; font-weight: 700; }
.cb-box-tbl tbody th { text-align: left; font-weight: 600; width: 64%; }
.cb-box-tbl tbody td { text-align: center; font-weight: 700; }
.cb-qr-wrap { width: 24%; text-align: center; display: flex; flex-direction: column; align-items: center; justify-content: center; }
.cb-comment-box { border: 1px solid #222; min-height: 82px; padding: 6px 9px; margin-bottom: 16px; font-size: 11px; }
.cb-comment-box strong { display: block; margin-bottom: 4px; }
.cb-sig-row { display: flex; justify-content: space-between; align-items: flex-end; gap: 24px; margin-top: auto; padding: 26px 24px 4px; }
.cb-sig-item { text-align: center; min-width: 150px; }
.cb-sig-item .cb-sig-line { border-top: 1px solid #222; padding-top: 4px; font-weight: 700; font-size: 11.2px; }
@media print {
    @page { size: A4 portrait; margin: 7mm 7mm 12mm 7mm; }
    .cb-page { margin: 0 auto; max-width: 100%; min-height: 270mm; page-break-inside: avoid; break-inside: avoid; }
    .cb-page + .cb-page { page-break-before: always; break-before: page; }
}
</style>
<?php endif; ?>

<div class="cb-page">
    <?php if ($cb_logo_pos === 'center'): ?>
    <div class="cb-head">
        <h2><?php echo rcv($inst_name); ?></h2>
        <?php if (!empty($inst_address)): ?><div class="cb-addr"><?php echo rcv($inst_address); ?></div><?php endif; ?>
        <?php if ($cb_has_logo): ?><img src="<?php echo rcv($cb_logo); ?>" alt="Logo" class="cb-logo"><?php endif; ?>
        <div class="cb-title">
            <?php echo rcv($cb_subtitle); ?><br>Progress Report
        </div>
    </div>
    <?php else: ?>
    <div class="cb-head-row">
        <?php if ($cb_logo_pos === 'left'): ?>
            <div class="cb-head-logo"><?php if ($cb_has_logo): ?><img src="<?php echo rcv($cb_logo); ?>" alt="Logo"><?php endif; ?></div>
        <?php else: ?>
            <div class="cb-head-spacer"></div>
        <?php endif; ?>
        <div class="cb-head-center">
            <h2><?php echo rcv($inst_name); ?></h2>
            <?php if (!empty($inst_address)): ?><div class="cb-addr"><?php echo rcv($inst_address); ?></div><?php endif; ?>
            <div class="cb-title">
                <?php echo rcv($cb_subtitle); ?><br>Progress Report
            </div>
        </div>
        <?php if ($cb_logo_pos === 'right'): ?>
            <div class="cb-head-logo"><?php if ($cb_has_logo): ?><img src="<?php echo rcv($cb_logo); ?>" alt="Logo"><?php endif; ?></div>
        <?php else: ?>
            <div class="cb-head-spacer"></div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="cb-top-grid">
        <table class="cb-info-tbl">
            <tr><th>Name of Student</th><td class="fw-bold"><?php echo rcv($student['name_en'] ?? '—'); ?></td></tr>
            <tr><th>Class</th><td><?php echo rcv($student['class_name'] ?? '—'); ?></td></tr>
            <tr><th>Roll</th><td><?php echo rcv($student['roll_no'] ?? '—'); ?></td></tr>
            <tr><th>Section</th><td><?php echo rcv($student['section_name'] ?? '—'); ?></td></tr>
            <?php if ($cb_is_ar_only && (!empty($student['arabic_department']) || !empty($student['arabic_class']))): ?>
                <tr><th>Arabic Dept / Class</th><td><?php echo rcv(trim(($student['arabic_department'] ?? '') . (!empty($student['arabic_class']) ? ' — ' . $student['arabic_class'] : ''))); ?></td></tr>
            <?php endif; ?>
            <tr><th>Year</th><td><?php echo rcv($rc_year_label); ?></td></tr>
        </table>

        <table class="cb-grade-tbl">
            <thead><tr><th>Range</th><th>Grade</th><th>GPA</th></tr></thead>
            <tbody>
                <?php foreach ($grade_bands as $gb): ?>
                    <tr>
                        <td><?php echo rcv(rtrim(rtrim((string) $gb['mark_from'], '0'), '.') . ' - ' . rtrim(rtrim((string) $gb['mark_to'], '0'), '.')); ?></td>
                        <td><strong><?php echo rcv($gb['grade_letter']); ?></strong></td>
                        <td><?php echo rcv(rtrim(rtrim((string) $gb['gpa'], '0'), '.')); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <table class="cb-marks-tbl">
        <thead>
            <tr>
                <th style="text-align:left;min-width:140px;">Subject Title</th>
                <th>Full Marks</th>
                <th>Highest Marks</th>
                <th>Monthly Mark</th>
                <th>Formative Mark</th>
                <th>Exam Mark</th>
                <th>Total</th>
                <th>Letter Grade</th>
                <th>Grade Point</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $cb_rows_src = !empty($rep['subject_rows']) ? $rep['subject_rows'] : (!empty($subject_rows) ? $subject_rows : ($result['subject_rows'] ?? []));
            foreach ($cb_rows_src as $sr):
                if (!empty($sr['not_taken'])) { continue; }
                $cb_sid = (int) ($sr['subject_id'] ?? 0);
                $cb_hi  = $cb_highest[$cb_sid] ?? null;
                $cc_sr  = $cb_cc_cells[$cb_sid] ?? [];
                $m_val  = $cb_cell_val($cc_sr, 'monthly');
                $f_val  = $cb_cell_val($cc_sr, 'formative');
                $e_val  = null;
                foreach (['written', 'oral', 'mcq', 'practical', 'exam'] as $ek) {
                    $ev = $cb_cell_val($cc_sr, $ek);
                    if ($ev !== null) {
                        $e_val = ($e_val ?? 0.0) + $ev;
                    }
                }
                if ($e_val === null && $m_val === null && $f_val === null) {
                    $e_val = (float) ($sr['obtained'] ?? 0);
                }
            ?>
                <tr>
                    <td class="cb-subj"><?php echo rcv($sr['name'] ?? '—'); ?></td>
                    <td><?php echo $cb_fmt((float) ($sr['full'] ?? 0)); ?></td>
                    <td><?php echo $cb_hi !== null ? $cb_fmt((float) $cb_hi) : '—'; ?></td>
                    <td><?php echo $cb_fmt($m_val); ?></td>
                    <td><?php echo $cb_fmt($f_val); ?></td>
                    <td><?php echo $cb_fmt($e_val); ?></td>
                    <td class="fw-bold"><?php echo $cb_fmt((float) ($sr['obtained'] ?? 0)); ?></td>
                    <td class="fw-bold"><?php echo rcv($sr['gl'] ?? '—'); ?></td>
                    <td><?php echo rcv(rtrim(rtrim(number_format((float) ($sr['gp'] ?? 0), 2, '.', ''), '0'), '.')); ?></td>
                </tr>
            <?php endforeach; ?>
            <tr class="cb-total">
                <td colspan="6" style="text-align:right;padding-right:10px;">Total</td>
                <td><?php echo $cb_fmt($cb_obt_total); ?></td>
                <td><?php echo rcv($rep['overall_gl'] ?? ($overall_gl ?? ($result['overall_gl'] ?? '—'))); ?></td>
                <td><?php echo rcv(number_format((float) ($rep['overall_gpa'] ?? ($overall_gpa ?? ($result['overall_gpa'] ?? 0))), 2)); ?></td>
            </tr>
        </tbody>
    </table>
    <?php include __DIR__ . '/report_card_arabic_block.php'; ?>

    <div class="cb-mid-grid">
        <table class="cb-box-tbl">
            <thead><tr><th colspan="2">Result</th></tr></thead>
            <tbody>
                <tr><th>Result Status</th><td><?php echo !empty($rep['overall_fail'] ?? ($overall_fail ?? ($result['overall_fail'] ?? false))) ? 'Failed' : 'Passed'; ?></td></tr>
                <tr><th>Section Position</th><td><?php echo $class_position !== null ? (int) $class_position : '—'; ?></td></tr>
                <tr><th>Failed Subject(s)</th><td><?php echo (int) ($rep['fail_subject_count'] ?? ($fail_subject_count ?? ($result['fail_subject_count'] ?? ($result['failed_subjects'] ?? 0)))); ?></td></tr>
                <tr><th>Mark Percentage</th><td><?php echo (int) $cb_pct; ?>%</td></tr>
            </tbody>
        </table>

        <?php if (!isset($RC_ATTEND) || $RC_ATTEND): ?>
        <table class="cb-box-tbl">
            <thead><tr><th colspan="2">Attendance</th></tr></thead>
            <tbody>
                <tr><th>Total Working Day</th><td><?php echo (int) $working_days; ?></td></tr>
                <tr><th>Total Present</th><td><?php echo (int) $present_days; ?></td></tr>
                <?php if (!isset($RC_SHOW_ABSENT) || $RC_SHOW_ABSENT): ?>
                <tr><th>Total Absent</th><td><?php echo (int) $absent_days; ?></td></tr>
                <?php endif; ?>
                <tr><th>Attendance Percentage</th><td><?php echo (int) $cb_att_pct; ?>%</td></tr>
            </tbody>
        </table>
        <?php endif; ?>

        <div class="cb-qr-wrap">
            <div id="rcQrBox_<?php echo (int) $rc_idx; ?>"></div>
        </div>
    </div>

    <div class="cb-comment-box">
        <strong>Teacher Comment:</strong>
        <?php if ($RC_REMARKS && $cb_remark_txt !== ''): ?>
            <div><?php echo rcv($cb_remark_txt); ?></div>
        <?php endif; ?>
    </div>

    <div class="cb-sig-row">
        <div class="cb-sig-item"><div class="cb-sig-line"><?php echo rcv($RC_LEFT_SIG ?: 'Class Teacher'); ?></div></div>
        <div class="cb-sig-item"><div class="cb-sig-line"><?php echo rcv($RC_RIGHT_SIG ?: 'Vice Principal'); ?></div></div>
    </div>
    <?php echo erp_render_powered_by_block(['surface' => 'report_card', 'school_pref' => !empty($RC_SHOW_POWERED), 'size' => 'full', 'fixed_print' => true]); ?>
</div>
