<?php
// admin/result_v2_theme.php - Custom Result Theme & Settings Studio
require_once __DIR__ . '/../config/result_v2_engine.php';
require_once __DIR__ . '/partials/result_v2_ui.php';

rv2_ensure_schema($pdo);
$current_session = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$sid = $current_session ? (int) $current_session['id'] : 0;
if ($sid > 0) {
    rv2_seed_defaults($pdo, $sid);
}

function rv2t($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$msg = $_SESSION['rv2t_msg'] ?? '';
$err = $_SESSION['rv2t_err'] ?? '';
unset($_SESSION['rv2t_msg'], $_SESSION['rv2t_err']);

$templates = rc_report_card_templates();
$agg_types = [
    'Terms Wise Percentage', 'Terms Wise Average', 'Terms & Subjects Wise Average', 'Terms, Subjects & Part Wise Average',
    'Percentage Model 1', 'Percentage Model 2', 'Percentage Model 3', 'Percentage Model 4', 'Average Model 1',
];
$font_styles = ['Normal', 'Bold', 'Italic', 'Bold Italic'];
$font_sizes  = [10, 11, 12, 13, 14, 15, 16, 18, 20];

$toggle_keys = [
    'show_medium_name', 'show_student_roll_no', 'show_student_picture_qr', 'add_watermark_background',
    'show_banner_instead_logo', 'pass_fail_summary_merit_list', 'merit_list_with_subjects',
    'show_final_grade_letter_point', 'show_subject_grade_letter', 'show_subject_grade_point',
    'show_result_remarks', 'show_working_days_attend_absent', 'show_absent_count',
    'write_manual_attendance_count', 'show_discipline_cleanliness', 'show_interpretation',
    'show_total_subject_fail_count', 'show_part_marks_calculation', 'calculate_merit_position_by_marks',
    'enable_merit_tiebreaker', 'show_powered_by',
];
$text_keys = [
    'left_signature', 'middle_signature', 'right_signature',
    'body_font_color', 'institute_name_color', 'table_header_color', 'fail_letter_grade_color',
    'gpa_color', 'remarks_progress_color', 'table_footer_color', 'fail_part_marks_color',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_result_theme'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['rv2t_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $tpl = trim((string) ($_POST['report_card_template'] ?? 'Custom Column Breakdown'));
        if (!array_key_exists($tpl, $templates)) { $tpl = 'Custom Column Breakdown'; }

        $agg = trim((string) ($_POST['aggregate_result_type'] ?? 'Terms Wise Percentage'));
        if (!in_array($agg, $agg_types, true)) { $agg = 'Terms Wise Percentage'; }

        // Column order + selected state
        $ordered_all = (array) ($_POST['col_order'] ?? []);
        $checked_map = array_flip(array_map('strval', (array) ($_POST['selected_columns'] ?? [])));
        $selected_cols = [];
        foreach ($ordered_all as $ck) {
            $ck = trim((string) $ck);
            if ($ck !== '' && isset($checked_map[$ck])) {
                $selected_cols[] = $ck;
            }
        }
        if (!$selected_cols) {
            foreach (array_keys($checked_map) as $ck) { $selected_cols[] = $ck; }
        }

        $cfg = [
            'report_card_template'  => $tpl,
            'aggregate_result_type' => $agg,
            'columns'               => $selected_cols,
            'strict_elig_att_gate'  => !empty($_POST['strict_elig_att_gate']) ? 1 : 0,
            'body_font_style'       => in_array($_POST['body_font_style'] ?? 'Normal', $font_styles, true) ? (string) $_POST['body_font_style'] : 'Normal',
            'body_font_size'        => (int) ($_POST['body_font_size'] ?? 12),
            'theme' => [
                'layout_style'        => $tpl,
                'arabic_default_mode' => in_array($_POST['arabic_default_mode'] ?? 'separate', ['separate', 'merged', 'exclude'], true) ? (string) $_POST['arabic_default_mode'] : 'separate',
                'compact_density'     => ($_POST['compact_density'] ?? 'normal') === 'compact' ? 'compact' : 'normal',
                'show_merit_badge'    => !empty($_POST['show_merit_badge']) ? 1 : 0,
                'show_grade_scale'    => !empty($_POST['show_grade_scale']) ? 1 : 0,
            ],
        ];
        foreach ($toggle_keys as $tk) {
            $cfg[$tk] = !empty($_POST[$tk]) ? 1 : 0;
        }
        foreach ($text_keys as $txk) {
            if (isset($_POST[$txk])) {
                $cfg[$txk] = trim((string) $_POST[$txk]);
            }
        }

        rv2_save_theme_config($pdo, $cfg);
        sec_log_activity($pdo, 'Result', 'Update', 'Custom Result Theme & Settings আপডেট করা হয়েছে');
        $_SESSION['rv2t_msg'] = 'কাস্টম রেজাল্ট থিম ও সেটিংস সফলভাবে সেভ হয়েছে। এখন সব রিপোর্ট কার্ড, ট্যাবুলেশন ও প্রিন্টে এটি প্রয়োগ হবে।';
    }
    header('Location: index.php?page=result_v2_theme');
    exit();
}

$theme_cfg = rv2_get_theme_config($pdo);
$s         = $theme_cfg['settings'];
$t         = $theme_cfg['theme'];
$sel_cols  = $theme_cfg['columns'];
$avail     = $theme_cfg['available_columns'];

// Order available columns: selected first in saved order, then unselected
$ordered_cols = [];
$seen = [];
foreach ($sel_cols as $ck) {
    if (isset($avail[$ck])) {
        $ordered_cols[$ck] = $avail[$ck];
        $seen[$ck] = true;
    }
}
foreach ($avail as $ck => $meta) {
    if (!isset($seen[$ck])) {
        $ordered_cols[$ck] = $meta;
    }
}
$sel_set = array_flip($sel_cols);
?>
<?php rv2_render_top_nav('result_v2_theme', $current_session['session_name'] ?? '', ['strict_gate' => !empty($s['strict_elig_att_gate'])]); ?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-palette me-2 text-primary"></i>Custom Result Theme &amp; Settings Studio</h5>
            <div class="text-muted small">প্রতিষ্ঠানের নিজস্ব চাহিদা অনুযায়ী কলাম, থিম, গ্রেডিং, আরবি ব্লক ও ফিচার On/Off কাস্টমাইজ করুন</div>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=result_students_report_card" class="btn btn-sm btn-outline-dark fw-bold"><i class="fa-solid fa-file-lines me-1"></i>Preview Report Card</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert alert-success py-2"><?php echo rv2t($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger py-2"><?php echo rv2t($err); ?></div><?php endif; ?>

    <form method="POST" action="index.php?page=result_v2_theme">
        <?php echo csrf_field(); ?>

        <div class="row g-4">
            <!-- Left: Layout, Column Picker & Live Preview -->
            <div class="col-lg-7">
                <div class="border rounded p-3 mb-3 bg-light">
                    <h6 class="fw-bold text-primary mb-2">1. Layout Style &amp; Workflow Mode</h6>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Report Card Theme Template</label>
                            <select name="report_card_template" class="form-select form-select-sm" id="rv2TplSelect">
                                <?php $cur_tpl = $s['report_card_template'] ?? 'Custom Column Breakdown'; foreach ($templates as $tkey => $tdesc): ?>
                                    <option value="<?php echo rv2t($tkey); ?>" <?php echo $cur_tpl === $tkey ? 'selected' : ''; ?>><?php echo rv2t($tkey); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text small"><strong>Custom Column Breakdown</strong> ব্যবহার করলে নিচের সিলেক্ট করা সব কলাম রিপোর্ট কার্ড ও ট্যাবুলেশনে দেখাবে।</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Default Arabic Result Mode</label>
                            <?php $cur_am = $t['arabic_default_mode'] ?? 'separate'; ?>
                            <select name="arabic_default_mode" class="form-select form-select-sm">
                                <option value="separate" <?php echo $cur_am === 'separate' ? 'selected' : ''; ?>>Separate Arabic Block (আরবি আলাদা)</option>
                                <option value="merged" <?php echo $cur_am === 'merged' ? 'selected' : ''; ?>>Merged with Main Result</option>
                                <option value="exclude" <?php echo $cur_am === 'exclude' ? 'selected' : ''; ?>>Exclude Arabic Block</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Multi-Term Aggregation Formula</label>
                            <?php $cur_agg = $s['aggregate_result_type'] ?? 'Terms Wise Percentage'; ?>
                            <select name="aggregate_result_type" class="form-select form-select-sm">
                                <?php foreach ($agg_types as $at): ?>
                                    <option value="<?php echo rv2t($at); ?>" <?php echo $cur_agg === $at ? 'selected' : ''; ?>><?php echo rv2t($at); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 d-flex align-items-center pt-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="strictGateSwitch" name="strict_elig_att_gate" value="1" <?php echo !empty($s['strict_elig_att_gate']) ? 'checked' : ''; ?>>
                                <label class="form-check-label small fw-bold" for="strictGateSwitch">
                                    Strict Eligibility &amp; Attendance Gate (ON করলে Eligibility/Attendance ছাড়া মার্ক এন্ট্রি বন্ধ থাকবে)
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Column Picker -->
                <div class="border rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h6 class="fw-bold text-primary mb-0">2. Select &amp; Order Result Columns (রিপোর্ট কার্ড ও ট্যাবুলেশনের কলাম)</h6>
                        <span class="small text-muted">চেকবক্স দিয়ে অন/অফ এবং তীর দিয়ে ক্রম সাজান</span>
                    </div>
                    <div class="list-group mb-3" id="rv2ColList" style="max-height:360px;overflow:auto;">
                        <?php foreach ($ordered_cols as $ck => $meta): $checked = isset($sel_set[$ck]); ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center py-2">
                                <label class="mb-0 d-flex align-items-center gap-2 flex-fill">
                                    <input type="hidden" name="col_order[]" value="<?php echo rv2t($ck); ?>">
                                    <input type="checkbox" class="form-check-input rv2-col-cb" name="selected_columns[]" value="<?php echo rv2t($ck); ?>" data-label="<?php echo rv2t($meta['label']); ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                    <span class="fw-semibold"><?php echo rv2t($meta['label']); ?></span>
                                    <span class="badge <?php echo $meta['group'] === 'component' ? 'bg-info text-dark' : 'bg-secondary'; ?>"><?php echo rv2t($meta['group']); ?></span>
                                </label>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-outline-secondary rv2-move-up" title="Move Up"><i class="fa-solid fa-arrow-up"></i></button>
                                    <button type="button" class="btn btn-outline-secondary rv2-move-dn" title="Move Down"><i class="fa-solid fa-arrow-down"></i></button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Live Mini Report Card Preview -->
                    <div class="small fw-bold mb-1">Live Mini Report Card Preview:</div>
                    <div class="rv2-preview-sheet p-2">
                        <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                            <div>
                                <div class="fw-bold" id="rv2PrevInst" style="font-size:13px;color:<?php echo rv2t($s['institute_name_color'] ?? '#1e3a8a'); ?>;">Your School Name</div>
                                <div class="text-muted" id="rv2PrevTpl" style="font-size:11px;"><?php echo rv2t($s['report_card_template'] ?? 'Custom Column Breakdown'); ?></div>
                            </div>
                            <span class="badge bg-success-subtle text-success border border-success-subtle" id="rv2PrevGpa" style="color:<?php echo rv2t($s['gpa_color'] ?? '#0f766e'); ?> !important;">GPA: 5.00 (A+)</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered mb-0 text-center" id="rv2PreviewTbl" style="font-size:12px;">
                                <thead id="rv2PreviewHead" style="background:<?php echo rv2t($s['table_header_color'] ?? '#1e3a8a'); ?>;color:#fff;">
                                    <tr id="rv2PreviewRow">
                                        <th>Sl</th>
                                        <th>Subject</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>1</td>
                                        <td class="text-start">Bangla</td>
                                        <td colspan="12" class="text-muted small">Selected columns update live</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right: Feature ON/OFF Toggles + Signatures & Colors -->
            <div class="col-lg-5">
                <div class="border rounded p-3 mb-3">
                    <h6 class="fw-bold text-primary mb-2">3. Result Feature Toggles (On / Off)</h6>
                    <div class="row g-2 small" style="max-height:380px;overflow:auto;">
                        <?php
                        $toggle_labels = [
                            'show_medium_name'                  => 'Show Medium / Version Name',
                            'show_student_roll_no'              => 'Show Student Roll No',
                            'show_student_picture_qr'           => 'Show Student Photo & QR Code',
                            'add_watermark_background'          => 'Add Crest Watermark Background',
                            'show_banner_instead_logo'          => 'Show Banner Instead of Logo',
                            'pass_fail_summary_merit_list'      => 'Pass/Fail Summary on Merit List',
                            'merit_list_with_subjects'          => 'Show Subject Marks on Merit List',
                            'show_final_grade_letter_point'     => 'Show Final GPA & Grade Letter',
                            'show_subject_grade_letter'         => 'Show Subject Grade Letter',
                            'show_subject_grade_point'          => 'Show Subject Grade Point (GP)',
                            'show_result_remarks'               => 'Show Result Remarks',
                            'show_working_days_attend_absent'   => 'Show Working Days & Attendance',
                            'show_absent_count'                 => 'Show Absent Days Count',
                            'write_manual_attendance_count'     => 'Manual Attendance Box',
                            'show_discipline_cleanliness'       => 'Show Discipline / Cleanliness Box',
                            'show_interpretation'               => 'Show Grade Scale Interpretation',
                            'show_total_subject_fail_count'     => 'Show Total Failed Subjects Count',
                            'show_part_marks_calculation'       => 'Show Part Marks Breakdown',
                            'calculate_merit_position_by_marks' => 'Rank Merit by Total Marks First (otherwise GPA First)',
                            'enable_merit_tiebreaker'           => 'Enable Class-Specific Merit Tie-Breaker',
                            'show_powered_by'                   => 'Show Agency Footer Credit',
                        ];
                        foreach ($toggle_labels as $tk => $tl): $on = !isset($s[$tk]) || ((int) $s[$tk] === 1); ?>
                            <div class="col-12">
                                <label class="form-check form-switch mb-0">
                                    <input class="form-check-input" type="checkbox" name="<?php echo rv2t($tk); ?>" value="1" <?php echo $on ? 'checked' : ''; ?>>
                                    <span class="form-check-label"><?php echo rv2t($tl); ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="border rounded p-3">
                    <h6 class="fw-bold text-primary mb-2">4. Signatures, Typography &amp; Colors</h6>
                    <div class="row g-2 small">
                        <div class="col-md-4">
                            <label class="form-label mb-1">Left Signature</label>
                            <input type="text" name="left_signature" class="form-control form-control-sm" value="<?php echo rv2t($s['left_signature'] ?? 'Signature of Teacher'); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">Middle Signature</label>
                            <input type="text" name="middle_signature" class="form-control form-control-sm" value="<?php echo rv2t($s['middle_signature'] ?? 'Signature of Coordinator'); ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label mb-1">Right Signature</label>
                            <input type="text" name="right_signature" class="form-control form-control-sm" value="<?php echo rv2t($s['right_signature'] ?? 'Signature of Headmaster'); ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label mb-1">Font Size</label>
                            <select name="body_font_size" class="form-select form-select-sm">
                                <?php $cfs = (int) ($s['body_font_size'] ?? 12); foreach ($font_sizes as $fs): ?>
                                    <option value="<?php echo $fs; ?>" <?php echo $cfs === $fs ? 'selected' : ''; ?>><?php echo $fs; ?>px</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label mb-1">Font Style</label>
                            <select name="body_font_style" class="form-select form-select-sm">
                                <?php $cfst = $s['body_font_style'] ?? 'Normal'; foreach ($font_styles as $fst): ?>
                                    <option value="<?php echo rv2t($fst); ?>" <?php echo $cfst === $fst ? 'selected' : ''; ?>><?php echo rv2t($fst); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php
                        $color_labels = [
                            'institute_name_color'    => 'Institute Color',
                            'table_header_color'      => 'Header Color',
                            'table_footer_color'      => 'Footer Color',
                            'gpa_color'               => 'GPA Color',
                            'fail_letter_grade_color' => 'Fail Grade Color',
                            'fail_part_marks_color'   => 'Fail Mark Color',
                            'body_font_color'         => 'Body Text',
                            'remarks_progress_color'  => 'Remarks Color',
                        ];
                        foreach ($color_labels as $ck => $cl): ?>
                            <div class="col-md-3">
                                <label class="form-label mb-1"><?php echo rv2t($cl); ?></label>
                                <input type="color" name="<?php echo rv2t($ck); ?>" class="form-control form-control-color form-control-sm w-100" value="<?php echo rv2t($s[$ck] ?? '#1e3a8a'); ?>">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-end mt-4">
            <button type="submit" name="save_result_theme" class="btn btn-primary px-5 fw-bold">
                <i class="fa-solid fa-save me-1"></i>Save Custom Result Theme
            </button>
        </div>
    </form>
</div>

<script>
(function() {
    var list = document.getElementById('rv2ColList');
    var pRow = document.getElementById('rv2PreviewRow');
    function refreshPreview() {
        var html = '<th>Sl</th><th>Subject</th>';
        list.querySelectorAll('.rv2-col-cb:checked').forEach(function(cb) {
            var span = document.createElement('span');
            span.textContent = cb.getAttribute('data-label') || cb.value;
            html += '<th>' + span.innerHTML + '</th>';
        });
        pRow.innerHTML = html;
    }
    list.addEventListener('click', function(e) {
        var up = e.target.closest('.rv2-move-up');
        var dn = e.target.closest('.rv2-move-dn');
        if (up) {
            var item = up.closest('.list-group-item');
            if (item && item.previousElementSibling) {
                list.insertBefore(item, item.previousElementSibling);
                refreshPreview();
            }
        } else if (dn) {
            var item2 = dn.closest('.list-group-item');
            if (item2 && item2.nextElementSibling) {
                list.insertBefore(item2.nextElementSibling, item2);
                refreshPreview();
            }
        }
    });
    list.addEventListener('change', refreshPreview);
    var tplSel = document.getElementById('rv2TplSelect');
    var pTpl = document.getElementById('rv2PrevTpl');
    var pHead = document.getElementById('rv2PreviewHead');
    var pInst = document.getElementById('rv2PrevInst');
    var hdrInp = document.querySelector('input[name="table_header_color"]');
    var instInp = document.querySelector('input[name="institute_name_color"]');
    if (tplSel && pTpl) tplSel.addEventListener('change', function() { pTpl.textContent = tplSel.value; });
    if (hdrInp && pHead) hdrInp.addEventListener('input', function() { pHead.style.background = hdrInp.value; });
    if (instInp && pInst) instInp.addEventListener('input', function() { pInst.style.color = instInp.value; });
    refreshPreview();
})();
</script>
