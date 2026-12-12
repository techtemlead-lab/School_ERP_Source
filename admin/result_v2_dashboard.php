<?php
// admin/result_v2_dashboard.php - Result Module > Result Studio (4-Step Guided Hub)
require_once __DIR__ . '/../config/result_v2_engine.php';
require_once __DIR__ . '/partials/result_v2_ui.php';

rv2_ensure_schema($pdo);
$current_session = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$sid = $current_session ? (int) $current_session['id'] : 0;
$sname = $current_session['session_name'] ?? 'No Active Session';
if ($sid > 0) {
    rv2_seed_defaults($pdo, $sid);
}

function rv2d($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$stats = [
    'terms'       => 0,
    'published'   => 0,
    'blueprints'  => 0,
    'components'  => 0,
    'grades'      => 0,
    'marks_count' => 0,
];
if ($sid > 0) {
    try {
        $st = $pdo->prepare("SELECT COUNT(*) AS tot, SUM(CASE WHEN website_result_publish=1 THEN 1 ELSE 0 END) AS pub FROM exam_terms WHERE session_id = ? AND status = 'Active'");
        $st->execute([$sid]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        $stats['terms'] = (int) ($r['tot'] ?? 0);
        $stats['published'] = (int) ($r['pub'] ?? 0);

        $st = $pdo->prepare("SELECT COUNT(*) FROM result_v2_blueprints WHERE session_id = ? AND status = 'Active'");
        $st->execute([$sid]);
        $stats['blueprints'] = (int) $st->fetchColumn();

        $st = $pdo->prepare("SELECT COUNT(*) FROM result_v2_components WHERE session_id = ? AND status = 'Active'");
        $st->execute([$sid]);
        $stats['components'] = (int) $st->fetchColumn();

        $st = $pdo->prepare("SELECT COUNT(*) FROM exam_grade_points WHERE session_id = ?");
        $st->execute([$sid]);
        $stats['grades'] = (int) $st->fetchColumn();

        $st = $pdo->prepare("SELECT COUNT(*) FROM exam_marks WHERE session_id = ? AND marks_obtained IS NOT NULL");
        $st->execute([$sid]);
        $stats['marks_count'] = (int) $st->fetchColumn();
    } catch (Throwable $e) {}
}

$theme_cfg = rv2_get_theme_config($pdo);
$strict_gate = !empty($theme_cfg['strict_elig_att_gate']);
$active_tpl  = (string) ($theme_cfg['settings']['report_card_template'] ?? 'Custom Column Breakdown');

// Recent blueprints overview
$blueprints = [];
if ($sid > 0) {
    try {
        $bst = $pdo->prepare(
            "SELECT b.*, t.term_name, c.class_name,
                    (SELECT COUNT(DISTINCT subject_id) FROM result_v2_blueprint_items i WHERE i.blueprint_id = b.id AND i.max_mark > 0) AS subj_cnt
             FROM result_v2_blueprints b
             JOIN exam_terms t ON t.id = b.term_id
             JOIN academic_classes c ON c.id = b.class_id
             WHERE b.session_id = ? AND b.status = 'Active'
             ORDER BY t.rank ASC, c.rank ASC LIMIT 20"
        );
        $bst->execute([$sid]);
        $blueprints = $bst->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}
}
?>
<?php rv2_render_top_nav('result_v2_dashboard', $sname, ['strict_gate' => $strict_gate]); ?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="rv2-kpi-card d-flex align-items-center gap-3">
            <span class="rv2-kpi-icon" style="background:#dbeafe;color:#1d4ed8;"><i class="fa-solid fa-calendar-days"></i></span>
            <div>
                <div class="small text-muted">Active Terms</div>
                <div class="fs-4 fw-bold text-dark"><?php echo $stats['terms']; ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="rv2-kpi-card d-flex align-items-center gap-3">
            <span class="rv2-kpi-icon" style="background:#ccfbf1;color:#0f766e;"><i class="fa-solid fa-diagram-project"></i></span>
            <div>
                <div class="small text-muted">Exam Blueprints</div>
                <div class="fs-4 fw-bold text-dark"><?php echo $stats['blueprints']; ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="rv2-kpi-card d-flex align-items-center gap-3">
            <span class="rv2-kpi-icon" style="background:#dcfce7;color:#15803d;"><i class="fa-solid fa-check-to-slot"></i></span>
            <div>
                <div class="small text-muted">Marks Saved</div>
                <div class="fs-4 fw-bold text-dark"><?php echo number_format($stats['marks_count']); ?></div>
            </div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="rv2-kpi-card d-flex align-items-center gap-3">
            <span class="rv2-kpi-icon" style="background:#fef3c7;color:#b45309;"><i class="fa-solid fa-globe"></i></span>
            <div>
                <div class="small text-muted">Published Terms</div>
                <div class="fs-4 fw-bold text-dark"><?php echo $stats['published']; ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card-custom mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-1"><i class="fa-solid fa-route me-2 text-primary"></i>4-Step Guided Result Workflow</h5>
            <div class="text-muted small">
                Active Theme: <span class="badge bg-info text-dark"><?php echo rv2d($active_tpl); ?></span>
                &nbsp;|&nbsp; Components: <span class="badge bg-secondary"><?php echo $stats['components']; ?></span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php?page=result_v2_setup&tab=blueprint" class="btn btn-primary btn-sm fw-bold"><i class="fa-solid fa-sliders me-1"></i> Configure Exam Blueprint</a>
            <a href="index.php?page=result_v2_marks_entry" class="btn btn-success btn-sm fw-bold"><i class="fa-solid fa-pen-to-square me-1"></i> Enter Marks</a>
            <a href="index.php?page=result_v2_theme" class="btn btn-outline-primary btn-sm fw-bold"><i class="fa-solid fa-palette me-1"></i> Custom Theme</a>
        </div>
    </div>

    <!-- 4-Step Guided Workflow -->
    <div class="row g-3 mt-1">
        <div class="col-md-3">
            <div class="rv2-step-card">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge rounded-pill bg-primary">Step 1</span>
                        <span class="badge <?php echo $stats['blueprints'] > 0 ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-dark'; ?>">
                            <?php echo $stats['blueprints'] > 0 ? 'Configured' : 'Pending'; ?>
                        </span>
                    </div>
                    <h6 class="fw-bold mb-1">Exam &amp; Mark Setup</h6>
                    <p class="small text-muted mb-3">টার্ম, কাস্টম কলাম (Written/Oral/Formative/Monthly Auto) এবং প্রিসেট বা কাস্টম মার্ক বণ্টন সেট করুন।</p>
                </div>
                <a href="index.php?page=result_v2_setup" class="btn btn-sm btn-outline-primary w-100 fw-semibold">Open Setup Hub</a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="rv2-step-card">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge rounded-pill bg-success">Step 2</span>
                        <span class="badge <?php echo $stats['marks_count'] > 0 ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-dark'; ?>">
                            <?php echo $stats['marks_count']; ?> Saved
                        </span>
                    </div>
                    <h6 class="fw-bold mb-1">Unified Marks Entry</h6>
                    <p class="small text-muted mb-3">একই গ্রিডে সব কম্পোনেন্টের মার্ক এন্ট্রি, অটো-মাসিক ৫০% সিঙ্ক ও সরাসরি Absent মার্কিং।</p>
                </div>
                <a href="index.php?page=result_v2_marks_entry" class="btn btn-sm btn-outline-success w-100 fw-semibold">Open Marks Entry</a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="rv2-step-card">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge rounded-pill bg-info text-dark">Step 3</span>
                        <span class="badge bg-light text-dark border">Admit / Seat</span>
                    </div>
                    <h6 class="fw-bold mb-1">Exam Operations</h6>
                    <p class="small text-muted mb-3">রুটিন, অ্যাডমিট কার্ড, সিট প্ল্যান, ব্ল্যাংক শিট এবং ঐচ্ছিক Eligibility/Attendance ও Exam Fee।</p>
                </div>
                <a href="index.php?page=result_v2_operations" class="btn btn-sm btn-outline-info text-dark w-100 fw-semibold">Open Operations</a>
            </div>
        </div>
        <div class="col-md-3">
            <div class="rv2-step-card">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="badge rounded-pill bg-dark">Step 4</span>
                        <span class="badge <?php echo $stats['published'] > 0 ? 'bg-success-subtle text-success' : 'bg-light text-dark border'; ?>">
                            <?php echo $stats['published']; ?> Published
                        </span>
                    </div>
                    <h6 class="fw-bold mb-1">Reports, Theme &amp; Publish</h6>
                    <p class="small text-muted mb-3">কাস্টম রেজাল্ট থিম, রিপোর্ট কার্ড, ট্যাবুলেশন শিট, মেরিট লিস্ট (আরবি আলাদা সহ) ও Bulk PDF।</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="index.php?page=result_v2_reports" class="btn btn-sm btn-outline-dark flex-fill fw-semibold">Reports</a>
                    <a href="index.php?page=result_v2_theme" class="btn btn-sm btn-outline-secondary flex-fill fw-semibold">Theme</a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($stats['grades'] === 0 && $sid > 0): ?>
<div class="alert alert-warning d-flex justify-content-between align-items-center">
    <div><i class="fa-solid fa-triangle-exclamation me-2"></i>বর্তমান সেশনে এখনো কোনো <b>Grade Points</b> সেট করা নেই।</div>
    <a href="index.php?page=result_v2_setup&tab=grades" class="btn btn-sm btn-warning fw-bold">1-Click BD Grading Seed</a>
</div>
<?php endif; ?>

<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h5 class="fw-bold mb-0"><i class="fa-solid fa-diagram-project me-2 text-primary"></i>Configured Exam Blueprints (<?php echo rv2d($sname); ?>)</h5>
        <div class="d-flex gap-2 align-items-center">
            <input type="search" id="rv2BpSearch" class="form-control form-control-sm" style="width:200px;" placeholder="Term বা Class খুঁজুন...">
            <a href="index.php?page=result_v2_setup&tab=blueprint" class="btn btn-sm btn-primary fw-bold">+ New / Edit Blueprint</a>
        </div>
    </div>
    <?php if (!$blueprints): ?>
        <div class="text-center text-muted py-4">
            এখনো কোনো Exam Blueprint তৈরি করা হয়নি। <a href="index.php?page=result_v2_setup&tab=blueprint" class="fw-bold">Exam &amp; Mark Setup &gt; Blueprint Designer</a> থেকে ১-ক্লিক প্রিসেট বা কাস্টম মার্ক কাঠামো তৈরি করুন।
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" id="rv2BpTable">
                <thead class="table-light">
                    <tr>
                        <th>Exam Term</th>
                        <th>Class</th>
                        <th>Exam Type</th>
                        <th>Subjects</th>
                        <th>Arabic Mode</th>
                        <th class="text-end">Quick Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($blueprints as $bp):
                        $bpBlob = mb_strtolower($bp['term_name'] . ' ' . $bp['class_name'] . ' ' . $bp['exam_type_key'], 'UTF-8');
                    ?>
                        <tr data-search="<?php echo rv2d($bpBlob); ?>">
                            <td class="fw-bold"><?php echo rv2d($bp['term_name']); ?></td>
                            <td><?php echo rv2d($bp['class_name']); ?></td>
                            <td><span class="badge bg-secondary"><?php echo rv2d($bp['exam_type_key']); ?></span></td>
                            <td><?php echo (int) $bp['subj_cnt']; ?> Subjects</td>
                            <td><span class="badge bg-light text-dark border"><?php echo rv2d($bp['arabic_mode']); ?></span></td>
                            <td class="text-end text-nowrap">
                                <a href="index.php?page=result_v2_setup&tab=blueprint&term_id=<?php echo (int) $bp['term_id']; ?>&class_id=<?php echo (int) $bp['class_id']; ?>" class="btn btn-sm btn-outline-primary">Edit Marks</a>
                                <a href="index.php?page=result_v2_marks_entry&term_id=<?php echo (int) $bp['term_id']; ?>&class_id=<?php echo (int) $bp['class_id']; ?>" class="btn btn-sm btn-outline-success">Enter Marks</a>
                                <a href="index.php?page=result_tabulation_sheet&term_id=<?php echo (int) $bp['term_id']; ?>&class_id=<?php echo (int) $bp['class_id']; ?>" class="btn btn-sm btn-outline-info text-dark">Tabulation</a>
                                <a href="index.php?page=result_students_report_card&term_id=<?php echo (int) $bp['term_id']; ?>&class_id=<?php echo (int) $bp['class_id']; ?>" class="btn btn-sm btn-outline-dark">Report Card</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <script>
        (function(){
            var s = document.getElementById('rv2BpSearch');
            if (!s) return;
            s.addEventListener('input', function(){
                var q = s.value.toLowerCase().trim();
                document.querySelectorAll('#rv2BpTable tbody tr').forEach(function(tr){
                    tr.style.display = (!q || (tr.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
                });
            });
        })();
        </script>
    <?php endif; ?>
</div>
