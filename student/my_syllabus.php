<?php
// student/my_syllabus.php - My Class Subjects & Approved Lesson Plan / Syllabus Topics
if (!isset($pdo, $student) || empty($_SESSION['student_logged'])) {
    require_once __DIR__ . '/../config/runtime.php';
    erp_stop(403, 'Open this page from the Student Portal.');
}
require_once __DIR__ . '/../config/subject_religion.php';
require_once __DIR__ . '/../config/lesson_plan_helpers.php';

function smsyl_e($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$class_id = (int) ($student['class_id'] ?? 0);
$group_id = (int) ($student['group_id'] ?? 0);

$subjects = [];
try {
    sr_ensure($pdo);
    $st = $pdo->prepare(
        "SELECT id, subject_name, subject_code, subject_type, full_marks, pass_marks, group_id, religion
         FROM academic_subjects
         WHERE class_id = ? AND status = 'Active'
         ORDER BY sort_order ASC, id ASC"
    );
    $st->execute([$class_id]);
    foreach ($st->fetchAll() as $sub) {
        $sg = (int) ($sub['group_id'] ?? 0);
        if ($group_id > 0 && $sg > 0 && $sg !== $group_id) { continue; }
        if (!sr_applicable($sub['religion'] ?? '', $student['religion'] ?? '')) { continue; }
        $subjects[] = $sub;
    }
} catch (Throwable $e) {
    $subjects = [];
}

$plans_by_subject = [];
try {
    lp_ensure_tables($pdo);
    [$scope_sql, $scope_params] = lp_plan_scope($pdo, 'student', 'p');
    $pst = $pdo->prepare(
        "SELECT p.id, p.subject_id, p.title, p.lesson_date, p.objectives, p.activities
         FROM elearning_lesson_plans p
         WHERE $scope_sql
         ORDER BY p.lesson_date ASC, p.id ASC"
    );
    $pst->execute($scope_params);
    foreach ($pst->fetchAll() as $pl) {
        $plans_by_subject[(int) $pl['subject_id']][] = $pl;
    }
} catch (Throwable $e) {
    $plans_by_subject = [];
}
?>
<div class="card-custom">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h6 class="fw-bold mb-0" style="color:#0f766e;"><i class="fa-solid fa-book-open me-2"></i>My Syllabus &amp; Subjects</h6>
        <a href="index.php?page=lesson_plan" class="btn btn-sm btn-outline-primary">Full Lesson Plans</a>
    </div>
    <?php if (!$subjects): ?>
        <div class="text-center py-4 text-muted">আপনার শ্রেণির জন্য এখনো কোনো সক্রিয় সাবজেক্ট বা সিলেবাস পাওয়া যায়নি।</div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($subjects as $sub): $sid = (int) $sub['id']; $topics = $plans_by_subject[$sid] ?? []; ?>
            <div class="col-md-6">
                <div class="border rounded p-3 h-100 bg-light">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <div class="fw-bold text-dark"><?php echo smsyl_e($sub['subject_name']); ?></div>
                            <small class="text-muted">Code: <?php echo smsyl_e($sub['subject_code'] ?: '—'); ?> · Full: <?php echo (int) $sub['full_marks']; ?> · Pass: <?php echo (int) $sub['pass_marks']; ?></small>
                        </div>
                        <span class="badge bg-<?php echo ($sub['subject_type'] ?? 'Compulsory') === 'Optional' ? 'info text-dark' : 'primary'; ?>"><?php echo smsyl_e($sub['subject_type'] ?? 'Compulsory'); ?></span>
                    </div>
                    <?php if ($topics): ?>
                        <ul class="list-group list-group-flush small mt-2">
                            <?php foreach (array_slice($topics, 0, 5) as $tp): ?>
                                <li class="list-group-item px-0 bg-transparent d-flex justify-content-between">
                                    <span><?php echo smsyl_e($tp['title']); ?></span>
                                    <span class="text-muted"><?php echo !empty($tp['lesson_date']) ? date('d M', strtotime($tp['lesson_date'])) : ''; ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <div class="small text-muted mt-2">এই বিষয়ের অনুমোদিত সিলেবাস/লেসন প্ল্যান এখনো যুক্ত হয়নি।</div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
