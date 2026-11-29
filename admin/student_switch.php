<?php
// admin/student_switch.php - Student Switch Process (একই সেশনে সরাসরি Class/Shift/Section/Group বদল)
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('student')) {
    echo '<div class="alert alert-warning">Student মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'student_switch');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'student_switch')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$sw_can_edit = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'student_switch') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'student_switch', 'edit'));

// Self-heal group_id and optional_subject_id columns
$sw_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('group_id', $sw_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN group_id INT NULL AFTER section_id");
}
if (!in_array('optional_subject_id', $sw_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN optional_subject_id INT NULL AFTER group_id");
}

$sw_err = $_SESSION['sw_err'] ?? '';
$sw_msg = $_SESSION['sw_msg'] ?? '';
unset($_SESSION['sw_err'], $_SESSION['sw_msg']);

$current_session = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();

$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$sh_w = ["status = 'Active'"]; $sh_p = []; branch_apply_filter($sh_w, $sh_p);
$sh_st = $pdo->prepare("SELECT id, shift_name FROM academic_shifts WHERE " . implode(' AND ', $sh_w) . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();

$sec_w = ["status = 'Active'"]; $sec_p = []; branch_apply_filter($sec_w, $sec_p);
$sec_st = $pdo->prepare("SELECT id, section_name, class_id FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
$sec_st->execute($sec_p);
$sections = $sec_st->fetchAll();

$groups = $pdo->query("SELECT id, class_id, group_name FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();

function swv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

// -----------------------------------------------------------
// POST — সুইচ কনফার্ম করা
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_switch'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sw_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_switch');
        exit();
    }
    if (!$sw_can_edit) {
        $_SESSION['sw_err'] = 'আপনার শিক্ষার্থী সুইচ করার অনুমতি নেই।';
        header('Location: index.php?page=student_switch');
        exit();
    }

    $row_id          = (int) ($_POST['row_id'] ?? 0);
    $new_class       = (int) ($_POST['new_class_id'] ?? 0);
    $new_shift       = (int) ($_POST['new_shift_id'] ?? 0);
    $new_section     = (int) ($_POST['new_section_id'] ?? 0);
    $posted_group_id = !empty($_POST['new_group_id']) ? (int) $_POST['new_group_id'] : null;
    $sid_lookup      = trim($_POST['student_id_lookup'] ?? '');

    if (!$row_id || !$new_class || !$new_shift || !$new_section) {
        $_SESSION['sw_err'] = 'Class, Shift, Section — সবগুলো বাছাই করা আবশ্যক।';
        header('Location: index.php?page=student_switch&sid=' . urlencode($sid_lookup));
        exit();
    }

    if (!branch_student_ok($pdo, $row_id)) {
        $_SESSION['sw_err'] = 'শিক্ষার্থী আপনার Branch-এ পাওয়া যায়নি।';
        header('Location: index.php?page=student_switch');
        exit();
    }

    $sw_stu_row = $pdo->prepare("SELECT name_en, student_id, roll_no, group_id, optional_subject_id FROM students WHERE id = ?");
    $sw_stu_row->execute([$row_id]);
    $sw_stu = $sw_stu_row->fetch();
    if (!$sw_stu) {
        $_SESSION['sw_err'] = 'শিক্ষার্থী পাওয়া যায়নি।';
        header('Location: index.php?page=student_switch');
        exit();
    }

    // Resolve group_id strictly by target class's has_group & academic_groups
    $tc_st = $pdo->prepare("SELECT has_group FROM academic_classes WHERE id = ? LIMIT 1");
    $tc_st->execute([$new_class]);
    $target_has_group = (int) $tc_st->fetchColumn();

    $new_group_id = null;
    if ($target_has_group === 1) {
        if ($posted_group_id) {
            $vg = $pdo->prepare("SELECT id FROM academic_groups WHERE id = ? AND class_id = ? AND status = 'Active' LIMIT 1");
            $vg->execute([$posted_group_id, $new_class]);
            $fg = $vg->fetchColumn();
            if ($fg) { $new_group_id = (int) $fg; }
        }
        if ($new_group_id === null && !empty($sw_stu['group_id'])) {
            $og = $pdo->prepare("SELECT TRIM(group_name) FROM academic_groups WHERE id = ? LIMIT 1");
            $og->execute([(int) $sw_stu['group_id']]);
            $og_name = $og->fetchColumn();
            if ($og_name) {
                $mg = $pdo->prepare("SELECT id FROM academic_groups WHERE class_id = ? AND LOWER(TRIM(group_name)) = LOWER(?) AND status = 'Active' LIMIT 1");
                $mg->execute([$new_class, $og_name]);
                $mapped = $mg->fetchColumn();
                if ($mapped) { $new_group_id = (int) $mapped; }
            }
        }
    }

    // Remap or clear optional_subject_id so it never remains stale for the new class/group
    $new_opt_id = null;
    if (!empty($sw_stu['optional_subject_id'])) {
        $os = $pdo->prepare("SELECT TRIM(subject_name) FROM academic_subjects WHERE id = ? LIMIT 1");
        $os->execute([(int) $sw_stu['optional_subject_id']]);
        $os_name = $os->fetchColumn();
        if ($os_name) {
            if ($new_group_id !== null) {
                $ms = $pdo->prepare(
                    "SELECT id FROM academic_subjects
                     WHERE class_id = ? AND subject_type = 'Optional' AND status = 'Active'
                       AND LOWER(TRIM(subject_name)) = LOWER(?) AND (group_id = ? OR group_id IS NULL)
                     ORDER BY (group_id IS NOT NULL) DESC LIMIT 1"
                );
                $ms->execute([$new_class, $os_name, $new_group_id]);
            } else {
                $ms = $pdo->prepare(
                    "SELECT id FROM academic_subjects
                     WHERE class_id = ? AND subject_type = 'Optional' AND status = 'Active'
                       AND LOWER(TRIM(subject_name)) = LOWER(?) AND group_id IS NULL
                     LIMIT 1"
                );
                $ms->execute([$new_class, $os_name]);
            }
            $mapped_opt = $ms->fetchColumn();
            if ($mapped_opt) { $new_opt_id = (int) $mapped_opt; }
        }
    }

    $pdo->prepare("UPDATE students SET class_id = ?, shift_id = ?, section_id = ?, group_id = ?, optional_subject_id = ? WHERE id = ?")
        ->execute([$new_class, $new_shift, $new_section, $new_group_id, $new_opt_id, $row_id]);

    $_SESSION['sw_msg'] = 'শিক্ষার্থীকে সফলভাবে সুইচ করা হয়েছে।';
    sec_log_activity($pdo, 'Student', 'Update', "শিক্ষার্থীর Class/Shift/Section সুইচ করা হয়েছে: {$sw_stu['name_en']} ({$sw_stu['student_id']}, Roll: {$sw_stu['roll_no']})");
    header('Location: index.php?page=student_switch');
    exit();
}

// -----------------------------------------------------------
// GET — Student ID দিয়ে খুঁজে বের করা
// -----------------------------------------------------------
$sid_lookup = trim($_GET['sid'] ?? '');
$found = null;

if ($sid_lookup !== '' && $current_session) {
    [$bf_sql, $bf_p] = branch_sql_and('students.branch_id');
    $stmt = $pdo->prepare(
        "SELECT students.*, academic_mediums.medium_name, academic_classes.class_name,
                academic_shifts.shift_name, academic_sections.section_name, academic_groups.group_name
         FROM students
         LEFT JOIN academic_classes ON academic_classes.id = students.class_id
         LEFT JOIN academic_mediums ON academic_mediums.id = academic_classes.medium_id
         LEFT JOIN academic_shifts ON academic_shifts.id = students.shift_id
         LEFT JOIN academic_sections ON academic_sections.id = students.section_id
         LEFT JOIN academic_groups ON academic_groups.id = students.group_id
         WHERE students.student_id = ? AND students.session_id = ? AND students.is_current = 1{$bf_sql}
         LIMIT 1"
    );
    $stmt->execute(array_merge([$sid_lookup, $current_session['id']], $bf_p));
    $found = $stmt->fetch();

    if (!$found) {
        $sw_err = 'এই Student ID দিয়ে চলতি সেশনে আপনার Branch-এ কোনো active শিক্ষার্থী পাওয়া যায়নি।';
    }
}
?>

<div class="card-custom">
    <div class="d-flex justify-content-end mb-2">
        <?php if ($current_session): ?>
            <span class="text-primary fw-bold">{Session : <?php echo swv($current_session['session_name']); ?>}</span>
        <?php endif; ?>
    </div>

    <?php if ($sw_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($sw_msg); ?></div><?php endif; ?>
    <?php if ($sw_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($sw_err); ?></div><?php endif; ?>

    <form method="GET" action="index.php" class="row mb-4 justify-content-center">
        <input type="hidden" name="page" value="student_switch">
        <label class="col-sm-2 col-form-label fw-bold text-end">Student ID <span class="text-danger">*</span></label>
        <div class="col-sm-4">
            <input type="text" name="sid" class="form-control" value="<?php echo swv($sid_lookup); ?>" placeholder="Student ID লিখে Enter চাপুন" required>
        </div>
        <div class="col-sm-2">
            <button type="submit" class="btn btn-outline-primary">Find</button>
        </div>
    </form>

    <?php if ($found): ?>
        <form method="POST" action="index.php?page=student_switch">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="row_id" value="<?php echo (int) $found['id']; ?>">
            <input type="hidden" name="student_id_lookup" value="<?php echo swv($sid_lookup); ?>">

            <div class="row">
                <div class="col-md-6">
                    <h6 class="text-center fw-bold mb-3"><i class="fa-solid fa-circle-arrow-left"></i> Switch From</h6>
                    <div class="row g-0">
                        <div class="col-6">
                            <table class="table table-bordered mb-0">
                                <tr><td class="fw-bold">Medium</td><td><?php echo swv($found['medium_name'] ?? '-'); ?></td></tr>
                                <tr><td class="fw-bold">Class Name</td><td><?php echo swv($found['class_name'] ?? '-'); ?></td></tr>
                                <tr><td class="fw-bold">Group</td><td><?php echo swv($found['group_name'] ?? 'N/A'); ?></td></tr>
                                <tr><td class="fw-bold">Shift</td><td><?php echo swv($found['shift_name'] ?? '-'); ?></td></tr>
                                <tr><td class="fw-bold">Section Name</td><td><?php echo swv($found['section_name'] ?? '-'); ?></td></tr>
                            </table>
                        </div>
                        <div class="col-6">
                            <table class="table table-bordered mb-0">
                                <tr><td class="fw-bold">Name</td><td><?php echo swv($found['name_en']); ?></td></tr>
                                <tr><td class="fw-bold">Student ID</td><td><?php echo swv($found['student_id']); ?></td></tr>
                                <tr><td class="fw-bold">Roll</td><td><?php echo swv($found['roll_no']); ?></td></tr>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <h6 class="text-center fw-bold mb-3"><i class="fa-solid fa-circle-arrow-right"></i> Switch To</h6>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Class Name <span class="text-danger">*</span></label>
                        <div class="col-sm-8">
                            <select name="new_class_id" id="switchClassSelect" class="form-select" required onchange="filterSwitchCascade()">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>" data-has-group="<?php echo (int) $c['has_group']; ?>"><?php echo swv($c['class_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center" id="switchGroupRow" style="display:none;">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Group</label>
                        <div class="col-sm-8">
                            <select name="new_group_id" id="switchGroupSelect" class="form-select">
                                <option value="">-- Auto-map / Select Group --</option>
                                <?php foreach ($groups as $g): ?>
                                    <option value="<?php echo (int) $g['id']; ?>" data-class="<?php echo (int) $g['class_id']; ?>" hidden><?php echo swv($g['group_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Shift <span class="text-danger">*</span></label>
                        <div class="col-sm-8">
                            <select name="new_shift_id" class="form-select" required>
                                <option value="">Select Shift</option>
                                <?php foreach ($shifts as $sh): ?>
                                    <option value="<?php echo (int) $sh['id']; ?>"><?php echo swv($sh['shift_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Section Name <span class="text-danger">*</span></label>
                        <div class="col-sm-8">
                            <select name="new_section_id" id="switchSectionSelect" class="form-select" required disabled>
                                <option value="">Select Class first</option>
                                <?php foreach ($sections as $sec): ?>
                                    <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" hidden><?php echo swv($sec['section_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <hr>
            <div class="text-center">
                <?php if ($sw_can_edit): ?>
                    <button type="submit" name="do_switch" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;" onclick="return confirm('নিশ্চিত? এই শিক্ষার্থীকে সুইচ করা হবে।');">Submit</button>
                <?php endif; ?>
            </div>
        </form>
    <?php endif; ?>
</div>

<script>
    function filterSwitchCascade() {
        const clsSel = document.getElementById('switchClassSelect');
        if (!clsSel) return;
        const classId = clsSel.value;
        const hasGroup = clsSel.options[clsSel.selectedIndex]?.dataset.hasGroup === '1';

        const secSel = document.getElementById('switchSectionSelect');
        secSel.disabled = !classId;
        Array.from(secSel.options).forEach(opt => {
            if (!opt.value) { opt.hidden = false; return; }
            opt.hidden = !classId || opt.dataset.class !== classId;
        });
        secSel.options[0].textContent = classId ? 'Select Section' : 'Select Class first';
        if (secSel.value && secSel.options[secSel.selectedIndex]?.hidden) {
            secSel.value = '';
        }

        const grpRow = document.getElementById('switchGroupRow');
        const grpSel = document.getElementById('switchGroupSelect');
        let anyGrp = false;
        Array.from(grpSel.options).forEach(opt => {
            if (!opt.value) { opt.hidden = false; return; }
            const ok = hasGroup && classId && opt.dataset.class === classId;
            opt.hidden = !ok;
            if (ok) anyGrp = true;
        });
        if (hasGroup && anyGrp) {
            grpRow.style.display = '';
            if (grpSel.value && grpSel.options[grpSel.selectedIndex]?.hidden) { grpSel.value = ''; }
        } else {
            grpRow.style.display = 'none';
            grpSel.value = '';
        }
    }
    filterSwitchCascade();
</script>
