<?php
// student/report_card.php - My Report Card (Student Portal)
if (!isset($pdo, $student) || empty($_SESSION['student_logged'])) {
    require_once __DIR__ . '/../config/runtime.php';
    erp_stop(403, 'Open this page from the Student Portal.');
}
require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/public_result_helpers.php';
require_once __DIR__ . '/../config/subject_religion.php';
require_once __DIR__ . '/../config/exam_fee_helpers.php';
pr_ensure_result_tables($pdo);

function src_rc_e($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$session_id = (int) ($student['session_id'] ?? 0);
$class_id   = (int) ($student['class_id'] ?? 0);
$terms = [];
$parts = [];
$table_ready = true;
try {
    $t_stmt = $pdo->prepare(
        "SELECT id, term_name, website_result_publish
         FROM exam_terms
         WHERE session_id = ? AND status = 'Active' AND website_result_publish = 1
         ORDER BY rank ASC, id ASC"
    );
    $t_stmt->execute([$session_id]);
    $terms = $t_stmt->fetchAll();

    $p_stmt = $pdo->prepare("SELECT id, part_name, COALESCE(part_short_name, '') AS part_short_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
    $p_stmt->execute([$session_id]);
    $parts = rc_filter_assignable_parts($pdo, $p_stmt->fetchAll(), (int) ($_GET['term_id'] ?? 0), $class_id, 0, true);
} catch (Throwable $e) {
    $table_ready = false;
}

$valid_term_ids = array_map(fn($t) => (int) $t['id'], $terms);
$sel_term = (int) ($_GET['term_id'] ?? ($valid_term_ids[0] ?? 0));
if (!in_array($sel_term, $valid_term_ids, true)) {
    $sel_term = $valid_term_ids[0] ?? 0;
}

$valid_part_ids = array_map(fn($p) => (int) $p['id'], $parts);
$sel_part = (int) ($_GET['part_id'] ?? 0);
if ($sel_part !== 0 && !in_array($sel_part, $valid_part_ids, true)) {
    $sel_part = 0;
}

$eligibility = ['eligible' => true, 'amount' => 0, 'claim' => null];
if ($sel_term > 0) {
    try {
        ef_ensure_columns($pdo);
        $eligibility = ef_is_eligible($pdo, $session_id, $sel_term, $class_id, (int) $student['id']);
    } catch (Throwable $e) {
        $eligibility = ['eligible' => false, 'amount' => 0, 'claim' => null];
    }
} elseif ($sel_term === 0) {
    $eligibility = ['eligible' => false, 'amount' => 0, 'claim' => null];
}

$subject_rows = [];
$overall_gpa = 0.00;
$overall_gl = 'F';
$any_fail = false;
$total_obtained = 0.0;
$total_full = 0.0;
$computed = [];

if ($table_ready && $sel_term > 0 && !empty($eligibility['eligible'])) {
    try {
        $g_st = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
        $g_st->execute([$session_id]);
        $grade_bands = $g_st->fetchAll();

        $computed = pr_compute_student_transcript($pdo, $student, $session_id, $sel_term, $sel_part, $grade_bands);
        $subject_rows   = $computed['subject_rows'] ?? [];
        $overall_gpa    = (float) ($computed['gpa'] ?? 0.00);
        $overall_gl     = (string) ($computed['gl'] ?? 'F');
        $any_fail       = !empty($computed['fail']);
        $total_obtained = (float) ($computed['obtained_total'] ?? 0.0);
        $total_full     = (float) ($computed['full_total'] ?? 0.0);
    } catch (Throwable $e) {
        $subject_rows = [];
    }
}
$official_view = !empty($_GET['official']) && (string) $_GET['official'] === '1';
?>
<style>
.sp-rc-official-stage { overflow-x: auto; padding: 6px 2px; }
@media print {
    .sp-rc-card-shell { border: none !important; box-shadow: none !important; padding: 0 !important; background: transparent !important; }
    <?php if (!$official_view): ?>
    @page { size: A4 portrait; margin: 8mm 8mm 14mm 8mm; }
    .sp-rc-card-shell { padding-bottom: 14mm !important; }
    <?php endif; ?>
}
</style>
<div class="card-custom sp-rc-card-shell">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
        <h6 class="fw-bold mb-0" style="color:#0f766e;"><i class="fa-solid fa-file-lines me-2"></i>My Report Card</h6>
        <?php if ($subject_rows): ?>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($official_view): ?>
                    <a href="index.php?page=report_card&term_id=<?php echo (int) $sel_term; ?>&part_id=<?php echo (int) $sel_part; ?>" class="btn btn-sm btn-outline-secondary">
                        <i class="fa-solid fa-table-list me-1"></i>Summary View
                    </a>
                <?php else: ?>
                    <a href="index.php?page=report_card&term_id=<?php echo (int) $sel_term; ?>&part_id=<?php echo (int) $sel_part; ?>&official=1" class="btn btn-sm btn-success fw-semibold">
                        <i class="fa-solid fa-award me-1"></i>Official Printable Marksheet
                    </a>
                    <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-print me-1"></i>Print</button>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$table_ready || !$terms): ?>
        <div class="text-center py-4 text-muted">
            <i class="fa-solid fa-file-circle-question mb-2" style="font-size:40px;color:#14b8a6;"></i>
            <p class="mb-0">আপনার শ্রেণির প্রকাশিত পরীক্ষার ফলাফল এখনো পাওয়া যায়নি।</p>
        </div>
    <?php else: ?>
        <form method="GET" class="row g-2 mb-3 no-print align-items-end">
            <input type="hidden" name="page" value="report_card">
            <?php if ($official_view): ?><input type="hidden" name="official" value="1"><?php endif; ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Exam Term</label>
                <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo src_rc_e($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($parts): ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Exam Part</label>
                <select name="part_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">-- All Parts (Combined) --</option>
                    <?php foreach ($parts as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo $sel_part === (int) $p['id'] ? 'selected' : ''; ?>><?php echo src_rc_e($p['part_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </form>

        <?php if (empty($eligibility['eligible'])): ?>
            <div class="alert alert-warning mb-0">
                এই পরীক্ষার রিপোর্ট কার্ড দেখতে হলে নির্ধারিত Exam Fee পরিশোধ থাকতে হবে।
                <a href="index.php?page=admit_card&term_id=<?php echo (int) $sel_term; ?>" class="fw-bold ms-1">Admit Card / পেমেন্ট পেজে যান</a>
            </div>
        <?php elseif (!$subject_rows): ?>
            <div class="text-center py-4 text-muted">এই পরীক্ষার মার্কস এখনো এন্ট্রি করা হয়নি।</div>
        <?php elseif ($official_view): ?>
            <?php
            $sp_saved_get     = $_GET;
            $sp_saved_student = $student;
            $GLOBALS['SP_RC_STUDENT_VIEW'] = true;
            $_GET = [
                'session_id'    => $session_id,
                'class_id'      => $class_id,
                'shift_id'      => (int) ($student['shift_id'] ?? 0),
                'section_id'    => (int) ($student['section_id'] ?? 0),
                'group_id'      => (int) ($student['group_id'] ?? 0),
                'term_id'       => $sel_term,
                'part_id'       => $sel_part,
                'student_id'    => (int) $student['id'],
                'show_merit'    => '1',
                'search_result' => '1',
            ];
            echo '<div class="sp-rc-official-stage">';
            include __DIR__ . '/../admin/result_students_report_card.php';
            echo '</div>';
            unset($GLOBALS['SP_RC_STUDENT_VIEW']);
            $_GET    = $sp_saved_get;
            $student = $sp_saved_student;
            ?>
        <?php else: ?>
            <?php
            $sp_rc_show_pow = true;
            $sp_rc_show_attend = true;
            $sp_rc_show_absent = true;
            try {
                $sp_rc_has_settings = false;
                $sp_driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
                if ($sp_driver === 'sqlite') {
                    $sp_rc_has_settings = (bool) $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='exam_result_settings'")->fetchColumn();
                } else {
                    $sp_rc_has_settings = (bool) $pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch();
                }
                if ($sp_rc_has_settings) {
                    rc_ensure_result_settings_schema($pdo);
                    $sp_rc_set = $pdo->query("SELECT show_powered_by, show_working_days_attend_absent, show_absent_count FROM exam_result_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
                    if ($sp_rc_set) {
                        if (isset($sp_rc_set['show_powered_by'])) { $sp_rc_show_pow = ((int) $sp_rc_set['show_powered_by'] === 1); }
                        if (isset($sp_rc_set['show_working_days_attend_absent'])) { $sp_rc_show_attend = ((int) $sp_rc_set['show_working_days_attend_absent'] === 1); }
                        if (isset($sp_rc_set['show_absent_count'])) { $sp_rc_show_absent = ((int) $sp_rc_set['show_absent_count'] === 1); }
                    }
                }
            } catch (Throwable $e) {}
            $att = $computed['attendance'] ?? ['working_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'percentage' => 0.0];
            $att_wd = (int) ($att['working_days'] ?? 0);
            $att_pr = (int) ($att['present_days'] ?? 0);
            $att_ab = (int) ($att['absent_days'] ?? 0);
            $att_pct = isset($att['percentage']) ? (float) $att['percentage'] : ($att_wd > 0 ? round(($att_pr / $att_wd) * 100, 1) : 0.0);
            $att_pct_str = $att_wd > 0 ? (rtrim(rtrim(number_format($att_pct, 1), '0'), '.') . '%') : '0%';
            ?>
            <div class="alert alert-light border d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 px-3 mb-3 no-print">
                <div class="small text-muted">
                    <i class="fa-solid fa-certificate text-success me-1"></i>
                    অফিশিয়াল টেমপ্লেট, গ্রেড স্কেল ও স্বাক্ষরসহ প্রিন্টযোগ্য মার্কশিট দেখতে পাশে বাটনে ক্লিক করুন।
                </div>
                <a href="index.php?page=report_card&term_id=<?php echo (int) $sel_term; ?>&part_id=<?php echo (int) $sel_part; ?>&official=1" class="btn btn-sm btn-success fw-semibold">
                    <i class="fa-solid fa-file-signature me-1"></i>Open Official Marksheet
                </a>
            </div>
            <div class="row g-2 mb-3">
                <div class="col-md-3"><div class="p-2 border rounded bg-light"><small class="text-muted d-block">Total Marks</small><strong><?php echo number_format($total_obtained, 2); ?> / <?php echo number_format($total_full, 2); ?></strong></div></div>
                <div class="col-md-3"><div class="p-2 border rounded bg-light"><small class="text-muted d-block">GPA</small><strong><?php echo number_format($overall_gpa, 2); ?></strong></div></div>
                <div class="col-md-3"><div class="p-2 border rounded bg-light"><small class="text-muted d-block">Grade</small><span class="badge bg-<?php echo $any_fail ? 'danger' : 'success'; ?>"><?php echo src_rc_e($overall_gl); ?></span></div></div>
                <div class="col-md-3"><div class="p-2 border rounded bg-light"><small class="text-muted d-block">Status</small><span class="badge bg-<?php echo $any_fail ? 'danger' : 'success'; ?>"><?php echo $any_fail ? 'Failed' : 'Passed'; ?></span></div></div>
            </div>
            <?php if ($sp_rc_show_attend): ?>
            <div class="row g-2 mb-3">
                <div class="col-6 col-md-<?php echo $sp_rc_show_absent ? '3' : '4'; ?>"><div class="p-2 border rounded bg-white"><small class="text-muted d-block">Total Working Day</small><strong><?php echo $att_wd; ?></strong></div></div>
                <div class="col-6 col-md-<?php echo $sp_rc_show_absent ? '3' : '4'; ?>"><div class="p-2 border rounded bg-white"><small class="text-muted d-block">Total Present</small><strong class="text-success"><?php echo $att_pr; ?></strong></div></div>
                <?php if ($sp_rc_show_absent): ?>
                <div class="col-6 col-md-3"><div class="p-2 border rounded bg-white"><small class="text-muted d-block">Total Absent</small><strong class="text-danger"><?php echo $att_ab; ?></strong></div></div>
                <?php endif; ?>
                <div class="col-6 col-md-<?php echo $sp_rc_show_absent ? '3' : '4'; ?>"><div class="p-2 border rounded bg-white"><small class="text-muted d-block">Attendance Percentage</small><strong><?php echo src_rc_e($att_pct_str); ?></strong></div></div>
            </div>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle">
                    <thead class="table-light">
                        <tr><th>#</th><th>Subject</th><th>Full Marks</th><th>Obtained</th><th>Grade</th><th>GP</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($subject_rows as $i => $sr): ?>
                        <tr>
                            <td><?php echo $i + 1; ?></td>
                            <td>
                                <?php echo src_rc_e($sr['name'] ?? ''); ?>
                                <?php if (!empty($sr['optional'])): ?><span class="badge bg-info text-dark ms-1">4th</span><?php endif; ?>
                            </td>
                            <td><?php echo number_format((float) ($sr['full'] ?? 0), 2); ?></td>
                            <td><?php echo number_format((float) ($sr['obtained'] ?? 0), 2); ?></td>
                            <td><span class="badge bg-<?php echo !empty($sr['fail']) ? 'danger' : 'primary'; ?>"><?php echo src_rc_e($sr['gl'] ?? 'F'); ?></span></td>
                            <td><?php echo number_format((float) ($sr['gp'] ?? 0), 2); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php
            echo erp_render_powered_by_block([
                'surface'     => 'report_card',
                'school_pref' => $sp_rc_show_pow,
                'size'        => 'full',
                'fixed_print' => true,
                'print_only'  => true,
            ]);
            ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
