<?php
// admin/partials/report_card_modern_multiterm.php
// "Modern Emerald Multi-Term" — Landscape A4 multi-term comparison & weighted final marksheet.
require_once __DIR__ . '/../../config/modern_print_kit.php';

$mm_fmt = static function ($n): string {
    if ($n === null || $n === '-' || $n === 'Ab') {
        return (string) ($n ?? '-');
    }
    return number_format((float) $n, 2);
};
$mm_terms = $mt_data['terms'] ?? [];
$mm_subjects = $mt_data['subjects'] ?? [];
$mm_grand = $mt_data['grand'] ?? ['obtained_total' => 0, 'full_total' => 0, 'percentage' => 0, 'gl' => 'F', 'gpa' => 0, 'fail' => true];
$mm_total_sheets = isset($reports) ? count($reports) : (int) ($mt_total_count ?? 1);
$mm_idx = (int) ($rc_idx ?? 0);
$mm_inst = [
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
$mm_code = mpk_verify_code('MT', (string) ($student['student_id'] ?? '0') . '|' . (string) ($sheet_session_name ?? ''));
$mm_term_cnt = max(1, count($mm_terms));
$mm_gl_pill = static function (string $gl, bool $fail): string {
    if ($fail || strtoupper($gl) === 'F') {
        return '<span class="mpk-pill-red">F</span>';
    }
    if (in_array(strtoupper($gl), ['A+', 'A'], true)) {
        return '<span class="mpk-pill-emerald-solid">' . mpk_e($gl) . '</span>';
    }
    if (in_array(strtoupper($gl), ['A-', 'B'], true)) {
        return '<span class="mpk-pill-gold-solid">' . mpk_e($gl) . '</span>';
    }
    return '<span class="mpk-pill-slate">' . mpk_e($gl) . '</span>';
};
?>
<?php echo mpk_css('landscape'); ?>
<style>
.mm-top-grid {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 8px;
}
.mm-stu-box {
    flex: 1;
}
.mm-name-pill {
    background: #edf5f1;
    border-left: 3px solid #c59a2d;
    border-right: 3px solid #c59a2d;
    border-radius: 5px;
    padding: 4px 10px;
    text-align: center;
    font-weight: 800;
    color: #0f3f2d;
    font-size: 13px;
    margin-bottom: 3px;
}
.mm-parent-pill {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 4px;
    padding: 2.5px 8px;
    text-align: center;
    font-size: 10px;
    margin-bottom: 5px;
}
.mm-stu-kv {
    display: flex;
    flex-wrap: wrap;
    gap: 4px 16px;
    font-size: 10.5px;
}
.mm-stu-kv span { color: #64748b; }
.mm-stu-kv strong { color: #0f172a; }
.mm-scale {
    border-collapse: collapse;
    font-size: 8px;
}
.mm-scale th { background: #edf5f1; color: #0f3f2d; border: 1px solid #cbd5e1; padding: 1.5px 4px; }
.mm-scale td { border: 1px solid #e2e8f0; padding: 1px 4px; text-align: center; }
.mm-tbl { font-size: 9.2px !important; }
.mm-tbl th, .mm-tbl td { padding: 3.5px 4px !important; }
@media print {
    .mpk-sheet.mm-page-break { page-break-after: always; break-after: page; }
}
</style>

<div class="mpk-sheet<?php echo ($mm_idx < $mm_total_sheets - 1) ? ' mm-page-break' : ''; ?>">
    <?php echo mpk_header($mm_inst, 'Result Sheet — ' . ($sheet_session_name ?? date('Y')), [
        'photo'          => !empty($RC_PHOTO_QR) ? (string) ($student['photo_path'] ?? '') : '',
        'photo_initials' => !empty($RC_PHOTO_QR) ? mpk_initials((string) ($student['name_en'] ?? 'ST')) : '',
    ]); ?>

    <div class="mm-top-grid">
        <div class="mm-stu-box">
            <div class="mm-name-pill"><?php echo mpk_e($student['name_en'] ?? ''); ?></div>
            <div class="mm-parent-pill">
                Father: <strong><?php echo mpk_e($student['father_name'] ?: '—'); ?></strong>
                &nbsp;&middot;&nbsp;
                Mother: <strong><?php echo mpk_e($student['mother_name'] ?: '—'); ?></strong>
            </div>
            <div class="mm-stu-kv">
                <div><span>Roll</span> <strong><?php echo mpk_e($student['roll_no'] ?? '—'); ?></strong></div>
                <div><span>Class</span> <strong><?php echo mpk_e($student['class_name'] ?? '—'); ?></strong></div>
                <div><span>Section</span> <strong><?php echo mpk_e($student['section_name'] ?: '—'); ?></strong></div>
                <div><span>Shift</span> <strong><?php echo mpk_e($student['shift_name'] ?: '—'); ?></strong></div>
                <div><span>Session</span> <strong><?php echo mpk_e($sheet_session_name ?? date('Y')); ?></strong></div>
            </div>
        </div>
        <div>
            <table class="mm-scale">
                <thead><tr><th colspan="3">Grading Scale</th></tr><tr><th>Grade</th><th>Marks (%)</th><th>GP</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($grade_bands, 0, 7) as $gb): ?>
                    <tr><td><strong><?php echo mpk_e($gb['grade_letter']); ?></strong></td><td><?php echo (int) $gb['mark_from']; ?>-<?php echo (int) $gb['mark_to']; ?>%</td><td><?php echo number_format((float) $gb['gpa'], 1); ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="mpk-right-slot" style="width:76px;">
            <div class="mpk-qr-box"><div class="mpk-qr" data-qr="<?php echo mpk_e($mm_code); ?>" data-size="54"></div></div>
            <div style="font-size:7.5px;color:#64748b;margin-top:2px;">Scan to verify</div>
            <div class="mpk-qr-code-txt"><?php echo mpk_e($mm_code); ?></div>
        </div>
    </div>

    <table class="mpk-table mm-tbl">
        <thead>
            <tr>
                <th rowspan="2" style="min-width:115px;">Subject</th>
                <?php foreach ($mm_terms as $tid => $tmeta):
                    $pcnt = count($tmeta['parts']);
                ?>
                    <th colspan="<?php echo $pcnt + 2; ?>" class="tc"><?php echo mpk_e($tmeta['name']); ?></th>
                <?php endforeach; ?>
                <th colspan="3" class="tc" style="background:#0f3f2d;">Final Result</th>
            </tr>
            <tr>
                <?php foreach ($mm_terms as $tid => $tmeta): ?>
                    <?php foreach ($tmeta['parts'] as $plbl): ?>
                        <th class="tc" style="background:#1c6449;"><?php echo mpk_e($plbl); ?></th>
                    <?php endforeach; ?>
                    <th class="tc" style="background:#1c6449;">Marks</th>
                    <th class="tc" style="background:#1c6449;">LG</th>
                <?php endforeach; ?>
                <th class="tc" style="background:#0f3f2d;">Total Marks</th>
                <th class="tc" style="background:#0f3f2d;">GP</th>
                <th class="tc" style="background:#0f3f2d;">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($mm_subjects as $sidx => $sub): ?>
            <tr<?php echo ($sidx % 2 === 1) ? ' class="mpk-row-soft"' : ''; ?>>
                <td><strong><?php echo mpk_e($sub['name']); ?></strong></td>
                <?php foreach ($mm_terms as $tid => $tmeta):
                    $st_term = $sub['terms'][$tid] ?? null;
                ?>
                    <?php foreach ($tmeta['parts'] as $pid => $_pl): ?>
                        <td class="tc"><?php echo $st_term ? mpk_e($mm_fmt($st_term['parts'][$pid] ?? '-')) : '—'; ?></td>
                    <?php endforeach; ?>
                    <td class="tc"><strong><?php echo ($st_term && empty($st_term['not_taken'])) ? mpk_e($mm_fmt($st_term['obtained'])) : '—'; ?></strong></td>
                    <td class="tc"><?php echo $st_term ? mpk_e($st_term['gl']) : '—'; ?></td>
                <?php endforeach; ?>
                <?php $gr = $sub['grand'] ?? ['obtained' => 0, 'gl' => '-', 'gp' => 0, 'fail' => false]; ?>
                <td class="tc"><strong><?php echo mpk_e($mm_fmt($gr['obtained'])); ?></strong></td>
                <td class="tc"><?php echo number_format((float) $gr['gp'], 2); ?></td>
                <td class="tc"><?php echo $mm_gl_pill((string) $gr['gl'], !empty($gr['fail'])); ?></td>
            </tr>
            <?php endforeach; ?>

            <tr class="mpk-row-total">
                <td>Total</td>
                <?php foreach ($mm_terms as $tid => $tmeta):
                    $pcnt = count($tmeta['parts']);
                    $ts = $tmeta['summary'];
                ?>
                    <td colspan="<?php echo $pcnt; ?>" class="tc">—</td>
                    <td class="tc"><?php echo mpk_e($mm_fmt($ts['obtained_total'])); ?></td>
                    <td class="tc"><?php echo mpk_e($ts['gl']); ?></td>
                <?php endforeach; ?>
                <td class="tc"><?php echo mpk_e($mm_fmt($mm_grand['obtained_total'])); ?></td>
                <td class="tc"><?php echo number_format((float) $mm_grand['gpa'], 2); ?></td>
                <td class="tc"><?php echo $mm_gl_pill((string) $mm_grand['gl'], !empty($mm_grand['fail'])); ?></td>
            </tr>
        </tbody>
    </table>

    <table class="mpk-table mm-tbl" style="margin-bottom:6px;">
        <tr>
            <td style="width:120px;font-weight:700;background:#f8fafc;"><?php echo (!isset($RC_ATTEND) || $RC_ATTEND) ? 'Attendance &amp; Merit' : 'Merit &amp; Progress'; ?></td>
            <?php if (!isset($RC_ATTEND) || $RC_ATTEND): ?>
            <td>Academic Day: <strong><?php echo (int) ($working_days ?? 0); ?></strong></td>
            <td>Present: <span class="mpk-pill-green"><?php echo (int) ($present_days ?? 0); ?></span></td>
            <?php if (!isset($RC_SHOW_ABSENT) || $RC_SHOW_ABSENT): ?>
            <td>Absent: <span class="mpk-pill-red"><?php echo (int) ($absent_days ?? 0); ?></span></td>
            <?php endif; ?>
            <?php endif; ?>
            <td>Merit: <strong><?php echo isset($mt_grand_position) && $mt_grand_position !== null ? mpk_e($mt_grand_position) : (($show_merit && isset($class_position) && $class_position !== null) ? (int) $class_position : '—'); ?></strong></td>
            <td>Progress: &#9744; Good &nbsp; &#9744; Need Improvement &nbsp; &#9744; Bad</td>
        </tr>
    </table>

    <?php echo mpk_signatures([
        ['label' => "Teacher's Signature"],
        ['label' => "Guardian's Signature"],
        ['label' => "Principal's Signature", 'img' => $mm_inst['principal_sig'] ?? ''],
    ]); ?>
    <?php echo mpk_footer('report_card', $rc_show_powered ?? true, ''); ?>
</div>
<?php echo mpk_qr_script(); ?>
