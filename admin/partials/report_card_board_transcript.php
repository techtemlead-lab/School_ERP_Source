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
@media print {
    .bt-sheet { margin: 0 auto !important; width: 100% !important; max-width: none !important; min-height: 276mm !important; }
    .bt-sheet.bt-page-break { page-break-after: always; break-after: page; }
}
</style>

<div class="bt-sheet<?php echo ($rc_idx < count($reports) - 1) ? ' bt-page-break' : ''; ?>">
    <div class="bt-inner">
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
    </div>
</div>
