<?php
// student/my_teacher.php - My Teachers (assigned via Routines or Subject Assignments)
if (!isset($pdo, $student) || empty($_SESSION['student_logged'])) {
    require_once __DIR__ . '/../config/runtime.php';
    erp_stop(403, 'Open this page from the Student Portal.');
}
function smt_e($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$class_id   = (int) ($student['class_id'] ?? 0);
$section_id = (int) ($student['section_id'] ?? 0);
$shift_id   = (int) ($student['shift_id'] ?? 0);
$branch_id  = isset($student['branch_id']) && $student['branch_id'] !== '' ? (int) $student['branch_id'] : null;

$teachers = [];
try {
    $params = [$class_id];
    $r_extra = '';
    if ($section_id > 0) { $r_extra .= ' AND (r.section_id IS NULL OR r.section_id = 0 OR r.section_id = ?)'; $params[] = $section_id; }
    if ($shift_id > 0)   { $r_extra .= ' AND (r.shift_id IS NULL OR r.shift_id = 0 OR r.shift_id = ?)';     $params[] = $shift_id; }
    if ($branch_id !== null) { $r_extra .= ' AND (r.branch_id IS NULL OR r.branch_id = ?)'; $params[] = $branch_id; }

    $sql1 = "SELECT DISTINCT e.id, e.name, e.mobile, e.email, e.photo_path, d.title AS designation, sub.subject_name
             FROM routines r
             INNER JOIN employees e ON e.id = r.teacher_id AND e.type = 'Teachers' AND e.status = 'Active'
             LEFT JOIN designations d ON d.id = e.designation_id
             LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
             WHERE r.class_id = ? AND r.status = 'Active' $r_extra";
    $st1 = $pdo->prepare($sql1);
    $st1->execute($params);
    $rows = $st1->fetchAll();

    // Also include explicit subject-teacher assignments within branch
    $p2 = [$class_id];
    $b2 = $branch_id !== null ? ' AND (e.branch_id IS NULL OR e.branch_id = ?)' : '';
    if ($branch_id !== null) { $p2[] = $branch_id; }
    try {
        $st2 = $pdo->prepare(
            "SELECT DISTINCT e.id, e.name, e.mobile, e.email, e.photo_path, d.title AS designation, sub.subject_name
             FROM teacher_subject_assignments tsa
             INNER JOIN employees e ON e.id = tsa.employee_id AND e.type = 'Teachers' AND e.status = 'Active'
             LEFT JOIN designations d ON d.id = e.designation_id
             LEFT JOIN academic_subjects sub ON sub.id = tsa.subject_id
             WHERE tsa.class_id = ? $b2"
        );
        $st2->execute($p2);
        $rows = array_merge($rows, $st2->fetchAll());
    } catch (Throwable $e) { /* table optional */ }

    foreach ($rows as $r) {
        $tid = (int) $r['id'];
        if (!isset($teachers[$tid])) {
            $teachers[$tid] = [
                'name' => $r['name'],
                'designation' => $r['designation'] ?? 'Teacher',
                'mobile' => $r['mobile'] ?? '',
                'email' => $r['email'] ?? '',
                'photo_path' => $r['photo_path'] ?? '',
                'subjects' => [],
            ];
        }
        if (!empty($r['subject_name']) && !in_array($r['subject_name'], $teachers[$tid]['subjects'], true)) {
            $teachers[$tid]['subjects'][] = $r['subject_name'];
        }
    }
} catch (Throwable $e) {
    $teachers = [];
}
?>
<div class="card-custom">
    <h6 class="fw-bold mb-3" style="color:#0f766e;"><i class="fa-solid fa-chalkboard-user me-2"></i>My Subject Teachers</h6>
    <?php if (!$teachers): ?>
        <div class="text-center py-4 text-muted">
            <i class="fa-solid fa-users-slash mb-2" style="font-size:38px;color:#14b8a6;"></i>
            <p class="mb-0">আপনার শ্রেণির রুটিনে এখনো কোনো শিক্ষক নির্ধারণ করা হয়নি।</p>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($teachers as $t): ?>
            <div class="col-md-6 col-lg-4">
                <div class="border rounded p-3 h-100 d-flex gap-3 align-items-start bg-light">
                    <?php if (!empty($t['photo_path']) && !preg_match('/^[a-z][a-z0-9+\-.]*:/i', $t['photo_path'])): ?>
                        <img src="../<?php echo smt_e(ltrim($t['photo_path'], '/')); ?>" alt="" class="rounded-circle" style="width:52px;height:52px;object-fit:cover;flex-shrink:0;">
                    <?php else: ?>
                        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold" style="width:52px;height:52px;flex-shrink:0;"><?php echo smt_e(mb_substr($t['name'], 0, 1)); ?></div>
                    <?php endif; ?>
                    <div class="min-w-0">
                        <div class="fw-bold text-dark"><?php echo smt_e($t['name']); ?></div>
                        <div class="small text-muted mb-1"><?php echo smt_e($t['designation']); ?></div>
                        <?php if ($t['subjects']): ?>
                            <div class="small text-primary mb-1"><i class="fa-solid fa-book me-1"></i><?php echo smt_e(implode(', ', $t['subjects'])); ?></div>
                        <?php endif; ?>
                        <?php if ($t['mobile']): ?><div class="small text-muted"><i class="fa-solid fa-phone me-1"></i><?php echo smt_e($t['mobile']); ?></div><?php endif; ?>
                        <?php if ($t['email']): ?><div class="small text-muted"><i class="fa-solid fa-envelope me-1"></i><?php echo smt_e($t['email']); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
