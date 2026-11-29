<?php
// student/assignment.php - Active Assignments Overview & Quick Submission Status
if (!isset($pdo, $student) || empty($_SESSION['student_logged'])) {
    require_once __DIR__ . '/../config/runtime.php';
    erp_stop(403, 'Open this page from the Student Portal.');
}
require_once __DIR__ . '/../config/branch_scope.php';

function sas_e($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$rows = [];
try {
    branch_ensure_column($pdo, 'elearning_homework');
    $w = ["h.status = 'Active'", 'h.class_id = ?', '(h.section_id IS NULL OR h.section_id = ?)'];
    $p = [(int) $student['id'], (int) $student['class_id'], (int) $student['section_id']];
    branch_apply_filter($w, $p, 'h.branch_id');

    $st = $pdo->prepare(
        "SELECT h.id, h.title, h.description, h.deadline, h.created_at,
                sub.subject_name, e.name AS teacher_name,
                s.id AS submission_id, s.status AS submission_status, s.marks, s.feedback, s.submitted_at
         FROM elearning_homework h
         LEFT JOIN academic_subjects sub ON sub.id = h.subject_id
         LEFT JOIN employees e ON e.id = h.teacher_id
         LEFT JOIN elearning_homework_submissions s ON s.homework_id = h.id AND s.student_id = ?
         WHERE " . implode(' AND ', $w) . "
         ORDER BY h.deadline IS NULL, h.deadline ASC, h.id DESC"
    );
    $st->execute($p);
    $rows = $st->fetchAll();
} catch (Throwable $e) {
    $rows = [];
}
?>
<div class="card-custom">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h6 class="fw-bold mb-0" style="color:#0f766e;"><i class="fa-solid fa-list-check me-2"></i>My Assignments</h6>
        <a href="index.php?page=home_work" class="btn btn-sm btn-primary"><i class="fa-solid fa-upload me-1"></i>Submit / View Homework</a>
    </div>
    <?php if (!$rows): ?>
        <div class="text-center py-4 text-muted">এই মুহূর্তে আপনার শ্রেণির কোনো অ্যাসাইনমেন্ট নেই।</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-bordered table-hover align-middle">
                <thead class="table-light">
                    <tr><th>#</th><th>Title</th><th>Subject</th><th>Teacher</th><th>Deadline</th><th>Status</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $i => $r):
                        $subStatus = $r['submission_status'] ?? '';
                        $expired = !empty($r['deadline']) && strtotime($r['deadline']) < time();
                    ?>
                    <tr>
                        <td><?php echo $i + 1; ?></td>
                        <td>
                            <div class="fw-semibold"><?php echo sas_e($r['title']); ?></div>
                            <?php if (!empty($r['feedback'])): ?><small class="text-muted">Feedback: <?php echo sas_e($r['feedback']); ?></small><?php endif; ?>
                        </td>
                        <td><?php echo sas_e($r['subject_name'] ?? '—'); ?></td>
                        <td><?php echo sas_e($r['teacher_name'] ?? '—'); ?></td>
                        <td>
                            <?php if (!empty($r['deadline'])): ?>
                                <span class="badge bg-<?php echo $expired ? 'danger' : 'light text-dark border'; ?>"><?php echo date('d M Y, h:i A', strtotime($r['deadline'])); ?></span>
                            <?php else: ?>—<?php endif; ?>
                        </td>
                        <td>
                            <?php if ($subStatus === 'Checked'): ?>
                                <span class="badge bg-success">Checked<?php echo $r['marks'] !== null ? ' (' . sas_e($r['marks']) . ')' : ''; ?></span>
                            <?php elseif ($subStatus === 'Submitted'): ?>
                                <span class="badge bg-warning text-dark">Submitted</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Pending</span>
                            <?php endif; ?>
                        </td>
                        <td><a href="index.php?page=home_work" class="btn btn-xs btn-outline-primary btn-sm">Open</a></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
