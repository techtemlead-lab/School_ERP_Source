<?php
/**
 * teacher/exam_duty_plan.php
 * Read-only Teacher Portal view showing the logged-in teacher's
 * personal Exam Invigilation Duty Plan and assigned Subject Exam Routine.
 */

if (!isset($pdo) || empty($_SESSION['teacher_logged'])) {
    require_once __DIR__ . '/../config/runtime.php';
    erp_stop(403, 'Open this feature from the Teacher Portal.');
}
require_once __DIR__ . '/../config/portal_access.php';
erp_portal_require_role($pdo, 'teacher', 'teacher_exam_duty_plan');
require_once __DIR__ . '/../config/exam_duty_helper.php';
require_once __DIR__ . '/../config/modern_print_kit.php';

function tedp_e($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

edp_ensure_schema($pdo);

$teacher_id = (int) ($_SESSION['teacher_id'] ?? 0);
$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$current_session_id = $current_session ? (int) $current_session['id'] : 0;
$current_session_name = $current_session['session_name'] ?? '—';

$terms_st = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
$terms_st->execute([$current_session_id]);
$terms = $terms_st->fetchAll(PDO::FETCH_ASSOC);
$f_term = (int) ($_GET['term_id'] ?? 0);

$dw = ['dp.session_id = ?', 'dp.employee_id = ?', "dp.status = 'Active'"];
$dp = [$current_session_id, $teacher_id];
if ($f_term > 0) {
    $dw[] = 'dp.term_id = ?';
    $dp[] = $f_term;
}

$duties_st = $pdo->prepare(
    "SELECT dp.*, t.term_name, p.part_name, c.class_name, sub.subject_name
     FROM exam_duty_plans dp
     LEFT JOIN exam_terms t ON t.id = dp.term_id
     LEFT JOIN exam_parts p ON p.id = dp.part_id
     LEFT JOIN academic_classes c ON c.id = dp.class_id
     LEFT JOIN academic_subjects sub ON sub.id = dp.subject_id
     WHERE " . implode(' AND ', $dw) . "
     ORDER BY dp.exam_date ASC, dp.start_time ASC"
);
$duties_st->execute($dp);
$duties = $duties_st->fetchAll(PDO::FETCH_ASSOC);

$my_routine = edp_teacher_exam_routine($pdo, $current_session_id, $teacher_id, $f_term);
?>

<div class="card-custom">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom no-print">
        <div>
            <h5 class="mb-1 fw-bold" style="color:#0f766e;">
                <i class="fa-solid fa-user-clock me-1"></i> My Exam Duty Plan &amp; Routine
            </h5>
            <div class="small text-muted">Session: <?php echo tedp_e($current_session_name); ?> — আপনার নির্ধারিত হল ডিউটি ও সাবজেক্ট ভিত্তিক পরীক্ষার সময়সূচি</div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            <form method="GET" action="index.php" class="d-flex gap-2">
                <input type="hidden" name="page" value="teacher_exam_duty_plan">
                <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="0">All Terms</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $f_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo tedp_e($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </form>
            <button type="button" class="btn btn-sm btn-success fw-semibold" onclick="window.print()"><i class="fa-solid fa-print me-1"></i> Print</button>
        </div>
    </div>

    <h6 class="fw-bold mb-2" style="color:#0f766e;"><i class="fa-solid fa-clipboard-check me-1"></i> My Exam Hall Duties</h6>
    <div class="table-responsive mb-4">
        <table class="table table-bordered table-sm align-middle">
            <thead class="table-light">
                <tr><th>Date</th><th>Time</th><th>Room</th><th>Duty Role</th><th>Term</th><th>Class / Subject</th><th>Remarks</th></tr>
            </thead>
            <tbody>
                <?php if (!$duties): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3">বর্তমানে আপনার কোনো পরীক্ষার হল ডিউটি নির্ধারিত নেই।</td></tr>
                <?php else: foreach ($duties as $d): ?>
                    <tr>
                        <td><?php echo tedp_e(date('d M Y (D)', strtotime($d['exam_date']))); ?></td>
                        <td><?php echo tedp_e(edp_fmt_time($d['start_time']) . ' – ' . edp_fmt_time($d['end_time'])); ?></td>
                        <td class="fw-bold"><?php echo tedp_e($d['room_no']); ?></td>
                        <td><span class="badge bg-info text-dark"><?php echo tedp_e($d['duty_role']); ?></span></td>
                        <td><?php echo tedp_e($d['term_name'] ?? '—'); ?></td>
                        <td><?php echo tedp_e(trim(($d['class_name'] ?? '') . (!empty($d['subject_name']) ? ' — ' . $d['subject_name'] : '')) ?: '—'); ?></td>
                        <td class="small text-muted"><?php echo tedp_e($d['remarks'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <h6 class="fw-bold mb-2" style="color:#0f766e;"><i class="fa-solid fa-calendar-days me-1"></i> My Assigned Subjects Exam Routine</h6>
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle">
            <thead class="table-light">
                <tr><th>Date</th><th>Time</th><th>Class / Section</th><th>Subject</th><th>Term / Part</th></tr>
            </thead>
            <tbody>
                <?php if (!$my_routine): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">আপনার নির্ধারিত বিষয়গুলোর জন্য এখনো কোনো Exam Routine পাওয়া যায়নি।</td></tr>
                <?php else: foreach ($my_routine as $rr): ?>
                    <tr>
                        <td><?php echo tedp_e($rr['exam_date'] ? date('d M Y (D)', strtotime($rr['exam_date'])) : '—'); ?></td>
                        <td><?php echo tedp_e(edp_fmt_time($rr['start_time']) . ' – ' . edp_fmt_time($rr['end_time'])); ?></td>
                        <td><?php echo tedp_e(trim(($rr['class_name'] ?? '') . ' ' . ($rr['section_name'] ?? ''))); ?></td>
                        <td class="fw-semibold"><?php echo tedp_e($rr['subject_name']); ?></td>
                        <td><?php echo tedp_e(trim(($rr['term_name'] ?? '') . (!empty($rr['part_name']) ? ' (' . $rr['part_name'] . ')' : ''))); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
