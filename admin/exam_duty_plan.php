<?php
/**
 * admin/exam_duty_plan.php
 * Exam Module > Exam Operations & Fees > Teacher Exam Routine & Duty Plan
 */

require_once __DIR__ . '/../config/exam_duty_helper.php';
require_once __DIR__ . '/../config/modern_print_kit.php';

function edpv($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

edp_ensure_schema($pdo);

$edp_msg = $_SESSION['edp_msg'] ?? '';
$edp_err = $_SESSION['edp_err'] ?? '';
unset($_SESSION['edp_msg'], $_SESSION['edp_err']);

$can_add    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_duty_plan', 'add');
$can_edit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_duty_plan', 'edit');
$can_delete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_duty_plan', 'delete');

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$current_session_id = $current_session ? (int) $current_session['id'] : 0;
$current_session_name = $current_session['session_name'] ?? '—';
$cur_branch_id = branch_current_id();

$roles = edp_roles();

$terms_st = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
$terms_st->execute([$current_session_id]);
$terms = $terms_st->fetchAll(PDO::FETCH_ASSOC);

$parts_st = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
$parts_st->execute([$current_session_id]);
$parts = $parts_st->fetchAll(PDO::FETCH_ASSOC);

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$subjects = $pdo->query("SELECT id, subject_name, class_id FROM academic_subjects WHERE status = 'Active' ORDER BY sort_order ASC, subject_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$emp_w = ["emp.status = 'Active'"];
$emp_p = [];
try {
    if ($pdo->query("SHOW COLUMNS FROM employees LIKE 'branch_id'")->fetch()) {
        branch_apply_filter($emp_w, $emp_p, 'emp.branch_id');
    }
} catch (Throwable $e) {}
$emp_st = $pdo->prepare(
    "SELECT emp.id, emp.name, COALESCE(des.title, '') AS designation, emp.type
     FROM employees emp
     LEFT JOIN designations des ON des.id = emp.designation_id
     WHERE " . implode(' AND ', $emp_w) . "
     ORDER BY (emp.type='Teachers') DESC, emp.name ASC"
);
$emp_st->execute($emp_p);
$employees = $emp_st->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------
// POST Handlers
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['edp_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=exam_duty_plan');
        exit();
    }

    if (isset($_POST['save_duty'])) {
        $duty_id     = (int) ($_POST['duty_id'] ?? 0);
        $term_id     = (int) ($_POST['term_id'] ?? 0);
        $part_id     = (int) ($_POST['part_id'] ?? 0);
        $exam_date   = trim((string) ($_POST['exam_date'] ?? ''));
        $start_time  = trim((string) ($_POST['start_time'] ?? ''));
        $end_time    = trim((string) ($_POST['end_time'] ?? ''));
        $room_no     = mb_substr(trim((string) ($_POST['room_no'] ?? '')), 0, 80);
        $class_id    = (int) ($_POST['class_id'] ?? 0) ?: null;
        $subject_id  = (int) ($_POST['subject_id'] ?? 0) ?: null;
        $employee_id = (int) ($_POST['employee_id'] ?? 0);
        $duty_role   = array_key_exists($_POST['duty_role'] ?? '', $roles) ? (string) $_POST['duty_role'] : 'Invigilator';
        $remarks     = mb_substr(trim((string) ($_POST['remarks'] ?? '')), 0, 255);

        if (($duty_id > 0 && !$can_edit) || ($duty_id === 0 && !$can_add)) {
            $_SESSION['edp_err'] = 'ডিউটি প্ল্যান সংরক্ষণের অনুমতি আপনার নেই।';
        } elseif ($current_session_id <= 0 || $term_id <= 0 || $employee_id <= 0 || $exam_date === '' || $start_time === '' || $end_time === '' || $room_no === '') {
            $_SESSION['edp_err'] = 'Exam Term, Teacher, Date, Start Time, End Time এবং Room আবশ্যক।';
        } elseif ($end_time <= $start_time) {
            $_SESSION['edp_err'] = 'End Time অবশ্যই Start Time-এর পরে হতে হবে।';
        } else {
            $conflict = edp_find_conflict($pdo, $employee_id, $exam_date, $start_time, $end_time, $duty_id);
            if ($conflict) {
                $_SESSION['edp_err'] = sprintf(
                    'সময় সংঘর্ষ (Conflict)! এই শিক্ষকের ইতিমধ্যে %s তারিখে %s–%s সময়ে Room "%s"-এ (%s) ডিউটি নির্ধারিত আছে।',
                    $exam_date,
                    edp_fmt_time($conflict['start_time']),
                    edp_fmt_time($conflict['end_time']),
                    $conflict['room_no'],
                    $conflict['duty_role']
                );
            } else {
                if ($duty_id > 0) {
                    $pdo->prepare(
                        "UPDATE exam_duty_plans
                         SET term_id=?, part_id=?, exam_date=?, start_time=?, end_time=?, room_no=?,
                             class_id=?, subject_id=?, employee_id=?, duty_role=?, remarks=?
                         WHERE id=? AND session_id=?"
                    )->execute([
                        $term_id, $part_id, $exam_date, $start_time, $end_time, $room_no,
                        $class_id, $subject_id, $employee_id, $duty_role, $remarks,
                        $duty_id, $current_session_id,
                    ]);
                    $_SESSION['edp_msg'] = 'ডিউটি অ্যাসাইনমেন্ট আপডেট হয়েছে।';
                } else {
                    $pdo->prepare(
                        "INSERT INTO exam_duty_plans
                            (session_id, branch_id, term_id, part_id, exam_date, start_time, end_time, room_no, class_id, subject_id, employee_id, duty_role, remarks, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                    )->execute([
                        $current_session_id, $cur_branch_id, $term_id, $part_id, $exam_date, $start_time, $end_time,
                        $room_no, $class_id, $subject_id, $employee_id, $duty_role, $remarks,
                    ]);
                    $_SESSION['edp_msg'] = 'নতুন ডিউটি অ্যাসাইনমেন্ট সফলভাবে যুক্ত হয়েছে।';
                }
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Exam', 'DutyPlan', "Teacher ID {$employee_id} -> Room {$room_no} ({$exam_date})");
                }
            }
        }
        header('Location: index.php?page=exam_duty_plan&f_term=' . $term_id);
        exit();
    } elseif (isset($_POST['delete_duty'])) {
        if ($can_delete) {
            $id = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("DELETE FROM exam_duty_plans WHERE id = ? AND session_id = ?")->execute([$id, $current_session_id]);
            $_SESSION['edp_msg'] = 'ডিউটি এন্ট্রি মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=exam_duty_plan&f_term=' . (int) ($_POST['f_term'] ?? 0));
        exit();
    }
}

$tab     = (($_GET['tab'] ?? 'duty') === 'teacher_routine') ? 'teacher_routine' : 'duty';
$f_term  = (int) ($_GET['f_term'] ?? ($terms[0]['id'] ?? 0));
$f_part  = (int) ($_GET['f_part'] ?? 0);
$f_date  = trim((string) ($_GET['f_date'] ?? ''));
$f_room  = trim((string) ($_GET['f_room'] ?? ''));
$f_emp   = (int) ($_GET['f_emp'] ?? 0);
$print_mode = (string) ($_GET['print'] ?? '');

$duty_w = ['dp.session_id = ?', "dp.status = 'Active'"];
$duty_p = [$current_session_id];
if ($f_term > 0) { $duty_w[] = 'dp.term_id = ?'; $duty_p[] = $f_term; }
if ($f_part > 0) { $duty_w[] = 'dp.part_id = ?'; $duty_p[] = $f_part; }
if ($f_date !== '') { $duty_w[] = 'dp.exam_date = ?'; $duty_p[] = $f_date; }
if ($f_room !== '') { $duty_w[] = 'dp.room_no LIKE ?'; $duty_p[] = "%{$f_room}%"; }
if ($f_emp > 0)  { $duty_w[] = 'dp.employee_id = ?'; $duty_p[] = $f_emp; }

$order_by = $print_mode === 'teacher_roster'
    ? 'emp.name ASC, dp.exam_date ASC, dp.start_time ASC'
    : 'dp.exam_date ASC, dp.start_time ASC, dp.room_no ASC, dp.duty_role ASC';

$duties_st = $pdo->prepare(
    "SELECT dp.*, emp.name AS teacher_name, COALESCE(des.title, '') AS designation,
            t.term_name, p.part_name, c.class_name, sub.subject_name
     FROM exam_duty_plans dp
     LEFT JOIN employees emp ON emp.id = dp.employee_id
     LEFT JOIN designations des ON des.id = emp.designation_id
     LEFT JOIN exam_terms t ON t.id = dp.term_id
     LEFT JOIN exam_parts p ON p.id = dp.part_id
     LEFT JOIN academic_classes c ON c.id = dp.class_id
     LEFT JOIN academic_subjects sub ON sub.id = dp.subject_id
     WHERE " . implode(' AND ', $duty_w) . "
     ORDER BY {$order_by}"
);
$duties_st->execute($duty_p);
$duties = $duties_st->fetchAll(PDO::FETCH_ASSOC);

// Edit row
$edit_duty = null;
if (!empty($_GET['edit_id'])) {
    $es = $pdo->prepare("SELECT * FROM exam_duty_plans WHERE id = ? AND session_id = ? LIMIT 1");
    $es->execute([(int) $_GET['edit_id'], $current_session_id]);
    $edit_duty = $es->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Routine slots for quick auto-fill
$slot_rows = [];
try {
    $sl_st = $pdo->prepare(
        "SELECT DISTINCT er.exam_date, er.start_time, er.end_time, er.class_id, er.subject_id,
                         c.class_name, sub.subject_name
         FROM exam_routines er
         LEFT JOIN academic_classes c ON c.id = er.class_id
         LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
         WHERE er.session_id = ? AND er.term_id = ? AND er.status = 'Active' AND er.exam_date IS NOT NULL
         ORDER BY er.exam_date ASC, er.start_time ASC, c.rank ASC
         LIMIT 200"
    );
    $sl_st->execute([$current_session_id, $f_term]);
    $slot_rows = $sl_st->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $slot_rows = [];
}

// Teacher Routine tab data
$teacher_routine = [];
if ($tab === 'teacher_routine' || $print_mode === 'teacher_routine') {
    $teacher_routine = edp_teacher_exam_routine($pdo, $current_session_id, $f_emp, $f_term);
}

$term_label = 'All Terms';
foreach ($terms as $tr) {
    if ((int) $tr['id'] === $f_term) {
        $term_label = $tr['term_name'];
        break;
    }
}

// ---------------------------------------------------------------
// Printable Modes (Modern Emerald & Gold Kit)
// ---------------------------------------------------------------
if (in_array($print_mode, ['master_roster', 'teacher_roster', 'teacher_routine'], true)):
    $inst = mpk_fetch_institute($pdo);
    $print_title = $print_mode === 'master_roster'
        ? 'Master Exam Duty & Invigilation Roster'
        : ($print_mode === 'teacher_roster' ? 'Teacher-Wise Exam Duty Schedule' : 'Teacher Exam Routine & Invigilation Schedule');
    $subtitle = $term_label . ' — Session ' . $current_session_name;
    echo mpk_css('landscape');
    ?>
    <div class="no-print d-flex justify-content-between align-items-center mb-3">
        <a href="index.php?page=exam_duty_plan&tab=<?php echo edpv($tab); ?>&f_term=<?php echo $f_term; ?>&f_emp=<?php echo $f_emp; ?>" class="btn btn-sm btn-secondary"><i class="fa-solid fa-arrow-left me-1"></i> Back</a>
        <button type="button" class="btn btn-sm btn-success fw-bold" onclick="window.print()"><i class="fa-solid fa-print me-1"></i> Print</button>
    </div>
    <div class="mpk-sheet">
        <?php echo mpk_header($inst, $print_title, ['subtitle' => $subtitle, 'badge' => 'Official Exam Schedule']); ?>
        <?php if ($print_mode === 'teacher_routine'): ?>
            <h6 class="fw-bold mt-2 mb-2" style="color:#14533c;">1. Assigned Subject Exam Routine</h6>
            <table class="mpk-table mb-3">
                <thead>
                    <tr>
                        <th>Date</th><th>Time</th><th>Teacher</th><th>Class / Section</th><th>Subject</th><th>Term / Part</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$teacher_routine): ?>
                        <tr><td colspan="6" style="text-align:center;">No assigned subject exam routine rows found.</td></tr>
                    <?php else: foreach ($teacher_routine as $rr): ?>
                        <tr>
                            <td><?php echo edpv($rr['exam_date'] ? date('d M Y (D)', strtotime($rr['exam_date'])) : '—'); ?></td>
                            <td><?php echo edpv(edp_fmt_time($rr['start_time']) . ' – ' . edp_fmt_time($rr['end_time'])); ?></td>
                            <td><strong><?php echo edpv($rr['teacher_name']); ?></strong><?php if (!empty($rr['designation'])): ?><br><small><?php echo edpv($rr['designation']); ?></small><?php endif; ?></td>
                            <td><?php echo edpv(trim(($rr['class_name'] ?? '') . ' ' . ($rr['section_name'] ?? ''))); ?></td>
                            <td><?php echo edpv($rr['subject_name']); ?></td>
                            <td><?php echo edpv(trim(($rr['term_name'] ?? '') . (!empty($rr['part_name']) ? ' (' . $rr['part_name'] . ')' : ''))); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
            <h6 class="fw-bold mt-3 mb-2" style="color:#14533c;">2. Examination Hall Duty Assignments</h6>
        <?php endif; ?>
        <table class="mpk-table">
            <thead>
                <tr>
                    <th>SL</th>
                    <th>Date</th>
                    <th>Time</th>
                    <th>Room</th>
                    <th>Teacher / Staff</th>
                    <th>Duty Role</th>
                    <th>Class / Subject</th>
                    <th>Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$duties): ?>
                    <tr><td colspan="8" style="text-align:center;">No exam duty assignments found for the selected filter.</td></tr>
                <?php else: $sl = 1; foreach ($duties as $d): ?>
                    <tr>
                        <td><?php echo $sl++; ?></td>
                        <td><?php echo edpv(date('d M Y (D)', strtotime($d['exam_date']))); ?></td>
                        <td><?php echo edpv(edp_fmt_time($d['start_time']) . ' – ' . edp_fmt_time($d['end_time'])); ?></td>
                        <td><strong><?php echo edpv($d['room_no']); ?></strong></td>
                        <td><strong><?php echo edpv($d['teacher_name'] ?? '—'); ?></strong><?php if (!empty($d['designation'])): ?><br><small><?php echo edpv($d['designation']); ?></small><?php endif; ?></td>
                        <td><span class="mpk-pill-info"><?php echo edpv($d['duty_role']); ?></span></td>
                        <td><?php echo edpv(trim(($d['class_name'] ?? '') . (!empty($d['subject_name']) ? ' — ' . $d['subject_name'] : '')) ?: '—'); ?></td>
                        <td><?php echo edpv($d['remarks'] ?? ''); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
        <?php echo mpk_signatures([
            ['label' => 'Prepared By'],
            ['label' => 'Controller of Examinations'],
            ['label' => 'Head of Institute', 'img' => $inst['principal_sig'] ?? ''],
        ]); ?>
        <?php echo mpk_footer('table_print', true, $subtitle); ?>
    </div>
    <?php
    return;
endif;
?>

<div class="card-custom">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
        <div>
            <h5 class="mb-1 fw-bold" style="color:#1e3a8a;">
                <i class="fa-solid fa-user-clock me-1"></i> Teacher Exam Routine &amp; Duty Plan
            </h5>
            <div class="small text-muted">শিক্ষকদের আলাদা পরীক্ষার রুটিন এবং হল/রুম ভিত্তিক ডিউটি প্ল্যান সেট ও প্রিন্ট করুন (সময় সংঘর্ষ অটো চেকসহ)।</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php?page=result_exam_routine" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-calendar-days me-1"></i> Student Exam Routine</a>
            <a href="index.php?page=exam_duty_plan&print=master_roster&f_term=<?php echo $f_term; ?>&f_part=<?php echo $f_part; ?>&f_date=<?php echo urlencode($f_date); ?>&f_room=<?php echo urlencode($f_room); ?>&f_emp=<?php echo $f_emp; ?>" class="btn btn-sm btn-success"><i class="fa-solid fa-print me-1"></i> Print Master Roster</a>
            <a href="index.php?page=exam_duty_plan&print=teacher_roster&f_term=<?php echo $f_term; ?>&f_emp=<?php echo $f_emp; ?>" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-print me-1"></i> Teacher-Wise Duty</a>
        </div>
    </div>

    <?php if ($edp_msg): ?><div class="alert alert-success py-2"><?php echo edpv($edp_msg); ?></div><?php endif; ?>
    <?php if ($edp_err): ?><div class="alert alert-danger py-2"><?php echo edpv($edp_err); ?></div><?php endif; ?>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'duty' ? 'active fw-bold' : ''; ?>" href="index.php?page=exam_duty_plan&tab=duty&f_term=<?php echo $f_term; ?>">
                <i class="fa-solid fa-clipboard-list me-1"></i> Duty Plan &amp; Invigilation Roster
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'teacher_routine' ? 'active fw-bold' : ''; ?>" href="index.php?page=exam_duty_plan&tab=teacher_routine&f_term=<?php echo $f_term; ?>&f_emp=<?php echo $f_emp; ?>">
                <i class="fa-solid fa-chalkboard-user me-1"></i> Teacher Exam Routine (Separate)
            </a>
        </li>
    </ul>

    <?php if ($tab === 'teacher_routine'): ?>
        <form method="GET" action="index.php" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="page" value="exam_duty_plan">
            <input type="hidden" name="tab" value="teacher_routine">
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Exam Term</label>
                <select name="f_term" class="form-select form-select-sm">
                    <option value="0">All Terms</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $f_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo edpv($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Teacher</label>
                <select name="f_emp" class="form-select form-select-sm">
                    <option value="0">All Teachers</option>
                    <?php foreach ($employees as $em): ?>
                        <option value="<?php echo (int) $em['id']; ?>" <?php echo $f_emp === (int) $em['id'] ? 'selected' : ''; ?>><?php echo edpv($em['name'] . (!empty($em['designation']) ? ' — ' . $em['designation'] : '')); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-5 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fa-solid fa-filter me-1"></i> Filter</button>
                <a href="index.php?page=exam_duty_plan&tab=teacher_routine&print=teacher_routine&f_term=<?php echo $f_term; ?>&f_emp=<?php echo $f_emp; ?>" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-print me-1"></i> Print Teacher Exam Routine</a>
            </div>
        </form>

        <h6 class="fw-bold text-primary mb-2">Subject-Wise Teacher Exam Routine</h6>
        <div class="table-responsive mb-4">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light">
                    <tr><th>Date</th><th>Time</th><th>Teacher</th><th>Class / Section</th><th>Subject</th><th>Term / Part</th></tr>
                </thead>
                <tbody>
                    <?php if (!$teacher_routine): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">কোনো টিচার এক্সাম রুটিন পাওয়া যায়নি। (আগে Assign Subject to Teacher ও Exam Routine সেট করা থাকতে হবে।)</td></tr>
                    <?php else: foreach ($teacher_routine as $rr): ?>
                        <tr>
                            <td><?php echo edpv($rr['exam_date'] ? date('d M Y (D)', strtotime($rr['exam_date'])) : '—'); ?></td>
                            <td><?php echo edpv(edp_fmt_time($rr['start_time']) . ' – ' . edp_fmt_time($rr['end_time'])); ?></td>
                            <td class="fw-semibold"><?php echo edpv($rr['teacher_name']); ?></td>
                            <td><?php echo edpv(trim(($rr['class_name'] ?? '') . ' ' . ($rr['section_name'] ?? ''))); ?></td>
                            <td><?php echo edpv($rr['subject_name']); ?></td>
                            <td><?php echo edpv(trim(($rr['term_name'] ?? '') . (!empty($rr['part_name']) ? ' (' . $rr['part_name'] . ')' : ''))); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <h6 class="fw-bold text-primary mb-2">Hall Duty Assignments</h6>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light">
                    <tr><th>Date</th><th>Time</th><th>Room</th><th>Teacher</th><th>Duty Role</th><th>Class / Subject</th></tr>
                </thead>
                <tbody>
                    <?php if (!$duties): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">কোনো ডিউটি অ্যাসাইনমেন্ট নেই।</td></tr>
                    <?php else: foreach ($duties as $d): ?>
                        <tr>
                            <td><?php echo edpv(date('d M Y (D)', strtotime($d['exam_date']))); ?></td>
                            <td><?php echo edpv(edp_fmt_time($d['start_time']) . ' – ' . edp_fmt_time($d['end_time'])); ?></td>
                            <td class="fw-bold"><?php echo edpv($d['room_no']); ?></td>
                            <td><?php echo edpv($d['teacher_name'] ?? '—'); ?></td>
                            <td><span class="badge bg-info text-dark"><?php echo edpv($d['duty_role']); ?></span></td>
                            <td><?php echo edpv(trim(($d['class_name'] ?? '') . (!empty($d['subject_name']) ? ' — ' . $d['subject_name'] : '')) ?: '—'); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

    <?php else: ?>
        <?php if ($can_add || ($edit_duty && $can_edit)): ?>
            <div class="border rounded p-3 mb-4 bg-light">
                <h6 class="fw-bold mb-3" style="color:#1e3a8a;">
                    <i class="fa-solid <?php echo $edit_duty ? 'fa-pen' : 'fa-plus-circle'; ?> me-1"></i>
                    <?php echo $edit_duty ? 'Edit Duty Assignment' : 'Assign New Exam Hall Duty'; ?>
                </h6>

                <?php if ($slot_rows && !$edit_duty): ?>
                    <div class="row g-2 mb-3 align-items-center">
                        <div class="col-md-3 small fw-semibold text-muted">Quick Fill from Exam Routine:</div>
                        <div class="col-md-9">
                            <select class="form-select form-select-sm" id="edpSlotPicker" onchange="edpApplySlot(this)">
                                <option value="">-- রুটিন থেকে তারিখ/সময়/বিষয় অটো-ফিল করুন (ঐচ্ছিক) --</option>
                                <?php foreach ($slot_rows as $sr): ?>
                                    <option value="<?php echo edpv(json_encode($sr, JSON_UNESCAPED_UNICODE)); ?>">
                                        <?php echo edpv($sr['exam_date'] . ' | ' . substr($sr['start_time'], 0, 5) . '-' . substr($sr['end_time'], 0, 5) . ' | ' . ($sr['class_name'] ?? '') . ' - ' . ($sr['subject_name'] ?? '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <form method="POST" action="index.php?page=exam_duty_plan" class="row g-2 align-items-end">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="duty_id" value="<?php echo $edit_duty ? (int) $edit_duty['id'] : 0; ?>">
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Exam Term *</label>
                        <select name="term_id" class="form-select form-select-sm" required>
                            <?php foreach ($terms as $t): ?>
                                <option value="<?php echo (int) $t['id']; ?>" <?php echo ((int) ($edit_duty['term_id'] ?? $f_term) === (int) $t['id']) ? 'selected' : ''; ?>><?php echo edpv($t['term_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Exam Part</label>
                        <select name="part_id" class="form-select form-select-sm">
                            <option value="0">-- All --</option>
                            <?php foreach ($parts as $p): ?>
                                <option value="<?php echo (int) $p['id']; ?>" <?php echo ((int) ($edit_duty['part_id'] ?? 0) === (int) $p['id']) ? 'selected' : ''; ?>><?php echo edpv($p['part_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Exam Date *</label>
                        <input type="date" name="exam_date" id="edp_date" class="form-control form-control-sm" value="<?php echo edpv($edit_duty['exam_date'] ?? ''); ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Start Time *</label>
                        <input type="time" name="start_time" id="edp_start" class="form-control form-control-sm" value="<?php echo edpv(isset($edit_duty['start_time']) ? substr($edit_duty['start_time'], 0, 5) : '10:00'); ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">End Time *</label>
                        <input type="time" name="end_time" id="edp_end" class="form-control form-control-sm" value="<?php echo edpv(isset($edit_duty['end_time']) ? substr($edit_duty['end_time'], 0, 5) : '13:00'); ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Room / Hall *</label>
                        <input type="text" name="room_no" class="form-control form-control-sm" value="<?php echo edpv($edit_duty['room_no'] ?? ''); ?>" placeholder="Room 101" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold mb-1">Teacher / Invigilator *</label>
                        <select name="employee_id" class="form-select form-select-sm" required>
                            <option value="">-- Select Teacher --</option>
                            <?php foreach ($employees as $em): ?>
                                <option value="<?php echo (int) $em['id']; ?>" <?php echo ((int) ($edit_duty['employee_id'] ?? 0) === (int) $em['id']) ? 'selected' : ''; ?>><?php echo edpv($em['name'] . (!empty($em['designation']) ? ' (' . $em['designation'] . ')' : '')); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Duty Role</label>
                        <select name="duty_role" class="form-select form-select-sm">
                            <?php foreach ($roles as $rk => $rl): ?>
                                <option value="<?php echo edpv($rk); ?>" <?php echo (($edit_duty['duty_role'] ?? 'Invigilator') === $rk) ? 'selected' : ''; ?>><?php echo edpv($rl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Class (Optional)</label>
                        <select name="class_id" id="edp_class" class="form-select form-select-sm">
                            <option value="0">-- Any --</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?php echo (int) $c['id']; ?>" <?php echo ((int) ($edit_duty['class_id'] ?? 0) === (int) $c['id']) ? 'selected' : ''; ?>><?php echo edpv($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-bold mb-1">Subject (Optional)</label>
                        <select name="subject_id" id="edp_subject" class="form-select form-select-sm">
                            <option value="0">-- Any --</option>
                            <?php foreach ($subjects as $s): ?>
                                <option value="<?php echo (int) $s['id']; ?>" <?php echo ((int) ($edit_duty['subject_id'] ?? 0) === (int) $s['id']) ? 'selected' : ''; ?>><?php echo edpv($s['subject_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <input type="text" name="remarks" class="form-control form-control-sm" value="<?php echo edpv($edit_duty['remarks'] ?? ''); ?>" placeholder="Remarks (optional)">
                        <button type="submit" name="save_duty" class="btn btn-sm btn-primary fw-bold text-nowrap" style="background-color:#1e3a8a;border-color:#1e3a8a;"><?php echo $edit_duty ? 'Update' : 'Assign'; ?></button>
                        <?php if ($edit_duty): ?>
                            <a href="index.php?page=exam_duty_plan&f_term=<?php echo $f_term; ?>" class="btn btn-sm btn-secondary">Cancel</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
            <script>
            function edpApplySlot(sel) {
                if (!sel.value) return;
                try {
                    var s = JSON.parse(sel.value);
                    if (s.exam_date) document.getElementById('edp_date').value = s.exam_date;
                    if (s.start_time) document.getElementById('edp_start').value = s.start_time.substring(0, 5);
                    if (s.end_time) document.getElementById('edp_end').value = s.end_time.substring(0, 5);
                    if (s.class_id) document.getElementById('edp_class').value = s.class_id;
                    if (s.subject_id) document.getElementById('edp_subject').value = s.subject_id;
                } catch (e) {}
            }
            </script>
        <?php endif; ?>

        <!-- Filter Bar -->
        <form method="GET" action="index.php" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="page" value="exam_duty_plan">
            <input type="hidden" name="tab" value="duty">
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Term</label>
                <select name="f_term" class="form-select form-select-sm">
                    <option value="0">All Terms</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $f_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo edpv($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Date</label>
                <input type="date" name="f_date" class="form-control form-control-sm" value="<?php echo edpv($f_date); ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Room</label>
                <input type="text" name="f_room" class="form-control form-control-sm" value="<?php echo edpv($f_room); ?>" placeholder="Room 101">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Teacher</label>
                <select name="f_emp" class="form-select form-select-sm">
                    <option value="0">All Teachers</option>
                    <?php foreach ($employees as $em): ?>
                        <option value="<?php echo (int) $em['id']; ?>" <?php echo $f_emp === (int) $em['id'] ? 'selected' : ''; ?>><?php echo edpv($em['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary"><i class="fa-solid fa-filter me-1"></i> Filter</button>
                <a href="index.php?page=exam_duty_plan" class="btn btn-sm btn-outline-secondary">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Date</th><th>Time</th><th>Room</th><th>Teacher</th><th>Duty Role</th><th>Class / Subject</th><th>Remarks</th><th style="width:95px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$duties): ?>
                        <tr><td colspan="8" class="text-center text-muted py-4">কোনো Exam Duty নির্ধারিত নেই। উপরের ফর্ম থেকে ডিউটি যোগ করুন।</td></tr>
                    <?php else: foreach ($duties as $d): ?>
                        <tr>
                            <td><?php echo edpv(date('d M Y (D)', strtotime($d['exam_date']))); ?></td>
                            <td><?php echo edpv(edp_fmt_time($d['start_time']) . ' – ' . edp_fmt_time($d['end_time'])); ?></td>
                            <td class="fw-bold"><?php echo edpv($d['room_no']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo edpv($d['teacher_name'] ?? '—'); ?></div>
                                <?php if (!empty($d['designation'])): ?><div class="small text-muted"><?php echo edpv($d['designation']); ?></div><?php endif; ?>
                            </td>
                            <td><span class="badge bg-info text-dark"><?php echo edpv($d['duty_role']); ?></span></td>
                            <td><?php echo edpv(trim(($d['class_name'] ?? '') . (!empty($d['subject_name']) ? ' — ' . $d['subject_name'] : '')) ?: '—'); ?></td>
                            <td class="small text-muted"><?php echo edpv($d['remarks'] ?? ''); ?></td>
                            <td class="text-nowrap">
                                <?php if ($can_edit): ?>
                                    <a href="index.php?page=exam_duty_plan&f_term=<?php echo $f_term; ?>&edit_id=<?php echo (int) $d['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                <?php endif; ?>
                                <?php if ($can_delete): ?>
                                    <form method="POST" action="index.php?page=exam_duty_plan" class="d-inline" onsubmit="return confirm('এই ডিউটি এন্ট্রি মুছে ফেলবেন?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">
                                        <input type="hidden" name="f_term" value="<?php echo $f_term; ?>">
                                        <button type="submit" name="delete_duty" class="btn btn-sm btn-outline-danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
