<?php
// teacher/exam_routine.php - Read-only, branch-scoped Exam Routine view for Teachers
if (!isset($pdo) || empty($_SESSION['teacher_logged'])) {
    require_once __DIR__ . '/../config/runtime.php';
    erp_stop(403, 'Open this feature from the Teacher Portal.');
}
require_once __DIR__ . '/../config/portal_access.php';
erp_portal_require_role($pdo, 'teacher', 'result_exam_routine');
require_once __DIR__ . '/../config/branch_scope.php';

function ter_e($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;
$current_session_name = $current_session['session_name'] ?? '—';

$sel_class   = (int) ($_GET['class_id'] ?? 0);
$sel_shift   = (int) ($_GET['shift_id'] ?? 0);
$sel_section = (int) ($_GET['section_id'] ?? 0);
$sel_term    = (int) ($_GET['term_id'] ?? 0);
$sel_part    = (int) ($_GET['part_id'] ?? 0);

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll();

// Branch-scoped shifts (+ ক্লাস সিলেক্ট থাকলে ঐ ক্লাসের section-এ থাকা Shift গুলোই শুধু)
$sh_w = ["sh.status = 'Active'"];
$sh_p = [];
try {
    if ($pdo->query("SHOW COLUMNS FROM academic_shifts LIKE 'branch_id'")->fetch()) {
        branch_apply_filter($sh_w, $sh_p, 'sh.branch_id');
    }
} catch (Throwable $e) {}
if ($sel_class > 0) {
    $sec_sh_w = ["sec.class_id = ?", "sec.status = 'Active'"];
    $sec_sh_p = [$sel_class];
    branch_apply_filter($sec_sh_w, $sec_sh_p, 'sec.branch_id');
    $sh_w[] = "EXISTS (SELECT 1 FROM academic_sections sec WHERE sec.shift_id = sh.id AND " . implode(' AND ', $sec_sh_w) . ")";
    $sh_p = array_merge($sh_p, $sec_sh_p);
}
$sh_st = $pdo->prepare("SELECT sh.id, sh.shift_name FROM academic_shifts sh WHERE " . implode(' AND ', $sh_w) . " ORDER BY sh.shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();
if ($sel_shift > 0 && !in_array($sel_shift, array_map(fn($r) => (int) $r['id'], $shifts), true)) {
    $sel_shift = 0;
}

$sections = [];
if ($sel_class > 0 && $sel_shift > 0) {
    $sw = ['class_id = ?', 'shift_id = ?', "status = 'Active'"];
    $sp = [$sel_class, $sel_shift];
    branch_apply_filter($sw, $sp);
    $sec_st = $pdo->prepare("SELECT id, section_name FROM academic_sections WHERE " . implode(' AND ', $sw) . " ORDER BY section_name ASC");
    $sec_st->execute($sp);
    $sections = $sec_st->fetchAll();
}
if ($sel_section > 0 && !in_array($sel_section, array_map(fn($r) => (int) $r['id'], $sections), true)) {
    $sel_section = 0;
}

$terms = [];
$parts = [];
if ($current_session_id > 0) {
    try {
        $tst = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
        $tst->execute([$current_session_id]);
        $terms = $tst->fetchAll();

        $pst = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
        $pst->execute([$current_session_id]);
        $parts = $pst->fetchAll();
    } catch (Throwable $e) {
        $terms = [];
        $parts = [];
    }
}

$routine_rows = [];
$all_selected = ($sel_class > 0 && $sel_shift > 0 && $sel_section > 0 && $sel_term > 0 && $sel_part > 0);
if ($all_selected) {
    try {
        // Verify selected section belongs to current branch
        $chk_w = ['id = ?', 'class_id = ?', 'shift_id = ?', "status = 'Active'"];
        $chk_p = [$sel_section, $sel_class, $sel_shift];
        branch_apply_filter($chk_w, $chk_p);
        $chk_st = $pdo->prepare("SELECT id FROM academic_sections WHERE " . implode(' AND ', $chk_w) . " LIMIT 1");
        $chk_st->execute($chk_p);
        if ($chk_st->fetchColumn()) {
            $er_st = $pdo->prepare(
                "SELECT er.*, sub.subject_name, sub.subject_code
                 FROM exam_routines er
                 JOIN academic_subjects sub ON sub.id = er.subject_id
                 WHERE er.class_id = ? AND er.shift_id = ? AND er.section_id = ?
                   AND er.term_id = ? AND er.part_id = ? AND er.status = 'Active'
                 ORDER BY er.exam_date IS NULL, er.exam_date ASC, er.start_time ASC, sub.sort_order ASC"
            );
            $er_st->execute([$sel_class, $sel_shift, $sel_section, $sel_term, $sel_part]);
            $routine_rows = $er_st->fetchAll();
        }
    } catch (Throwable $e) {
        $routine_rows = [];
    }
}
?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2 no-print">
        <h5 class="fw-bold mb-0 text-primary"><i class="fa-solid fa-calendar-check me-2"></i>Exam Routine (Read-Only)</h5>
        <?php if ($routine_rows): ?>
            <button type="button" onclick="window.print()" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-print me-1"></i>Print Routine</button>
        <?php endif; ?>
    </div>

    <form method="GET" action="index.php" class="row g-2 mb-4 no-print align-items-end">
        <input type="hidden" name="page" value="result_exam_routine">
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Class</label>
            <select name="class_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">-- Class --</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $sel_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo ter_e($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Shift</label>
            <select name="shift_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">-- Shift --</option>
                <?php foreach ($shifts as $sh): ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $sel_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo ter_e($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Section</label>
            <select name="section_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">-- Section --</option>
                <?php foreach ($sections as $sc): ?>
                    <option value="<?php echo (int) $sc['id']; ?>" <?php echo $sel_section === (int) $sc['id'] ? 'selected' : ''; ?>><?php echo ter_e($sc['section_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Exam Term</label>
            <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">-- Term --</option>
                <?php foreach ($terms as $t): ?>
                    <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo ter_e($t['term_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold mb-1">Exam Part</label>
            <select name="part_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">-- Part --</option>
                <?php foreach ($parts as $pt): ?>
                    <option value="<?php echo (int) $pt['id']; ?>" <?php echo $sel_part === (int) $pt['id'] ? 'selected' : ''; ?>><?php echo ter_e($pt['part_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fa-solid fa-search me-1"></i>দেখুন</button>
        </div>
    </form>

    <?php if (!$all_selected): ?>
        <div class="text-center text-muted py-4">উপরে Class, Shift, Section, Exam Term ও Exam Part সিলেক্ট করুন (Session: <?php echo ter_e($current_session_name); ?>)।</div>
    <?php elseif (!$routine_rows): ?>
        <div class="text-center text-muted py-4">এই ক্লাস ও পরীক্ষার জন্য এখনো কোনো সক্রিয় Exam Routine সেট করা হয়নি।</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle">
                <thead class="table-light">
                    <tr><th>#</th><th>Subject</th><th>Exam Date</th><th>Day</th><th>Time</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($routine_rows as $idx => $r): ?>
                        <tr>
                            <td><?php echo $idx + 1; ?></td>
                            <td>
                                <strong><?php echo ter_e($r['subject_name']); ?></strong>
                                <?php if (!empty($r['subject_code'])): ?><small class="text-muted">(<?php echo ter_e($r['subject_code']); ?>)</small><?php endif; ?>
                            </td>
                            <td><?php echo !empty($r['exam_date']) ? date('d M Y', strtotime($r['exam_date'])) : '—'; ?></td>
                            <td><?php echo !empty($r['exam_date']) ? date('l', strtotime($r['exam_date'])) : '—'; ?></td>
                            <td>
                                <?php
                                $st = !empty($r['start_time']) ? date('h:i A', strtotime($r['start_time'])) : '';
                                $en = !empty($r['end_time']) ? date('h:i A', strtotime($r['end_time'])) : '';
                                echo ($st || $en) ? ter_e(trim($st . ($en ? ' – ' . $en : ''))) : '—';
                                ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
