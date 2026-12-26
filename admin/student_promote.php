<?php
// admin/student_promote.php - Student Promotion (এক ক্লাস/সেশন থেকে পরের ক্লাস/সেশনে উত্তীর্ণ করা)
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('student')) {
    echo '<div class="alert alert-warning">Student মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'student_promote');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'student_promote')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$sp_can_edit = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'student_promote') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'student_promote', 'edit'));
$sp_can_add  = function_exists('perm_can_add') ? perm_can_add($pdo, 'student_promote') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'student_promote', 'add'));

// Self-heal required columns & index on students
$sp_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_current', $sp_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN is_current TINYINT(1) NOT NULL DEFAULT 1");
}
if (!in_array('promoted_from_id', $sp_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN promoted_from_id INT NULL DEFAULT NULL AFTER is_current");
}
if (!in_array('group_id', $sp_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN group_id INT NULL AFTER section_id");
}
if (!in_array('optional_subject_id', $sp_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN optional_subject_id INT NULL AFTER group_id");
}

$prm_idx = $pdo->query(
    "SELECT NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND INDEX_NAME = 'uniq_student_id' LIMIT 1"
)->fetchColumn();
if ($prm_idx !== false && (int) $prm_idx === 0) {
    $pdo->exec("ALTER TABLE students DROP INDEX uniq_student_id, ADD INDEX idx_student_id (student_id)");
}

$prm_err = $_SESSION['prm_err'] ?? '';
unset($_SESSION['prm_err']);

$student_id_param = (int) ($_GET['id'] ?? $_POST['old_id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
$stmt->execute([$student_id_param]);
$old = $stmt->fetch();
if ($old && !branch_student_ok($pdo, (int) $old['id'])) {
    $old = false;
}

if (!$old) {
    echo '<div class="card-custom"><div class="alert alert-danger">শিক্ষার্থী পাওয়া যায়নি।</div></div>';
    return;
}

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE status = 'Active' ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$sp_w = ["status = 'Active'"]; $sp_p = []; branch_apply_filter($sp_w, $sp_p);
$sp_st = $pdo->prepare("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE " . implode(' AND ', $sp_w) . " ORDER BY section_name ASC");
$sp_st->execute($sp_p);
$sections = $sp_st->fetchAll();

$sh_w = ["status = 'Active'"]; $sh_p = []; branch_apply_filter($sh_w, $sh_p);
$sh_st = $pdo->prepare("SELECT id, shift_name FROM academic_shifts WHERE " . implode(' AND ', $sh_w) . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();

$groups = $pdo->query("SELECT id, class_id, group_name FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();

function pmv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

/**
 * Resolve target group_id and optional_subject_id cleanly for the destination class.
 * Only sets group_id when target class has_group == 1; otherwise forces NULL.
 */
function sp_resolve_target_group_and_opt(PDO $pdo, int $target_class_id, ?int $old_group_id, ?int $posted_group_id, ?int $old_opt_id): array
{
    $c_st = $pdo->prepare("SELECT has_group FROM academic_classes WHERE id = ? LIMIT 1");
    $c_st->execute([$target_class_id]);
    $has_group = (int) $c_st->fetchColumn();

    $target_group_id = null;
    if ($has_group === 1) {
        if ($posted_group_id) {
            $vg = $pdo->prepare("SELECT id FROM academic_groups WHERE id = ? AND class_id = ? AND status = 'Active' LIMIT 1");
            $vg->execute([$posted_group_id, $target_class_id]);
            $found = $vg->fetchColumn();
            if ($found) { $target_group_id = (int) $found; }
        }
        if ($target_group_id === null && $old_group_id) {
            $og = $pdo->prepare("SELECT TRIM(group_name) FROM academic_groups WHERE id = ? LIMIT 1");
            $og->execute([$old_group_id]);
            $og_name = $og->fetchColumn();
            if ($og_name) {
                $mg = $pdo->prepare("SELECT id FROM academic_groups WHERE class_id = ? AND LOWER(TRIM(group_name)) = LOWER(?) AND status = 'Active' LIMIT 1");
                $mg->execute([$target_class_id, $og_name]);
                $mapped = $mg->fetchColumn();
                if ($mapped) { $target_group_id = (int) $mapped; }
            }
        }
    }

    $target_opt_id = null;
    if ($old_opt_id) {
        $os = $pdo->prepare("SELECT TRIM(subject_name) FROM academic_subjects WHERE id = ? LIMIT 1");
        $os->execute([$old_opt_id]);
        $os_name = $os->fetchColumn();
        if ($os_name) {
            if ($target_group_id !== null) {
                $ms = $pdo->prepare(
                    "SELECT id FROM academic_subjects
                     WHERE class_id = ? AND subject_type = 'Optional' AND status = 'Active'
                       AND LOWER(TRIM(subject_name)) = LOWER(?) AND (group_id = ? OR group_id IS NULL)
                     ORDER BY (group_id IS NOT NULL) DESC LIMIT 1"
                );
                $ms->execute([$target_class_id, $os_name, $target_group_id]);
            } else {
                $ms = $pdo->prepare(
                    "SELECT id FROM academic_subjects
                     WHERE class_id = ? AND subject_type = 'Optional' AND status = 'Active'
                       AND LOWER(TRIM(subject_name)) = LOWER(?) AND group_id IS NULL
                     LIMIT 1"
                );
                $ms->execute([$target_class_id, $os_name]);
            }
            $mapped_opt = $ms->fetchColumn();
            if ($mapped_opt) { $target_opt_id = (int) $mapped_opt; }
        }
    }

    return [$target_group_id, $target_opt_id];
}

// -----------------------------------------------------------
// POST — প্রমোশন সম্পন্ন করা
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['do_promote'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['prm_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_promote&id=' . $student_id_param);
        exit();
    }
    if (!$sp_can_edit && !$sp_can_add) {
        $_SESSION['prm_err'] = 'আপনার শিক্ষার্থী প্রমোট করার অনুমতি নেই।';
        header('Location: index.php?page=student_promote&id=' . $student_id_param);
        exit();
    }

    $new_session_id = (int) ($_POST['new_session_id'] ?? 0);
    $new_class_id   = (int) ($_POST['new_class_id'] ?? 0);
    $new_section_id = (int) ($_POST['new_section_id'] ?? 0);
    $new_shift_id   = (int) ($_POST['new_shift_id'] ?? 0);
    $posted_group_id = !empty($_POST['new_group_id']) ? (int) $_POST['new_group_id'] : null;
    $new_roll_no    = trim($_POST['new_roll_no'] ?? '');

    if (!$new_session_id || !$new_class_id || !$new_section_id || !$new_shift_id || $new_roll_no === '') {
        $_SESSION['prm_err'] = 'নতুন Session, Class, Section, Shift এবং Roll No — সবগুলো আবশ্যক।';
        header('Location: index.php?page=student_promote&id=' . $student_id_param);
        exit();
    }

    $chk = $pdo->prepare("SELECT id FROM students WHERE student_id = ? AND session_id = ?");
    $chk->execute([$old['student_id'], $new_session_id]);
    if ($chk->fetch()) {
        $_SESSION['prm_err'] = 'এই শিক্ষার্থী এই Session-এ ইতিমধ্যে প্রমোট করা হয়ে গেছে।';
        header('Location: index.php?page=student_promote&id=' . $student_id_param);
        exit();
    }

    [$resolved_group_id, $resolved_opt_id] = sp_resolve_target_group_and_opt(
        $pdo,
        $new_class_id,
        !empty($old['group_id']) ? (int) $old['group_id'] : null,
        $posted_group_id,
        !empty($old['optional_subject_id']) ? (int) $old['optional_subject_id'] : null
    );

    try {
        $pdo->beginTransaction();

        $pdo->prepare("UPDATE students SET status = 'Inactive', is_current = 0 WHERE id = ?")->execute([$old['id']]);

        $new_data = $old;
        unset($new_data['id'], $new_data['created_at'], $new_data['updated_at']);
        $new_data['session_id']          = $new_session_id;
        $new_data['class_id']            = $new_class_id;
        $new_data['section_id']          = $new_section_id;
        $new_data['shift_id']            = $new_shift_id;
        $new_data['group_id']            = $resolved_group_id;
        $new_data['optional_subject_id'] = $resolved_opt_id;
        $new_data['roll_no']             = $new_roll_no;
        $new_data['status']              = 'Active';
        $new_data['is_current']          = 1;
        $new_data['promoted_from_id']    = $old['id'];

        $cols = implode(', ', array_keys($new_data));
        $placeholders = implode(', ', array_fill(0, count($new_data), '?'));
        $pdo->prepare("INSERT INTO students ($cols) VALUES ($placeholders)")->execute(array_values($new_data));

        $pdo->commit();
        $_SESSION['stl_msg'] = htmlspecialchars($old['name_en']) . ' কে সফলভাবে প্রমোট করা হয়েছে। পুরনো রেকর্ড এখন Archive Student List-এ পাওয়া যাবে।';
        sec_log_activity($pdo, 'Student', 'Update', "শিক্ষার্থী প্রমোট করা হয়েছে: {$old['name_en']} ({$old['student_id']}) - নতুন Roll: {$new_roll_no}");
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Student promotion failed: ' . $e->getMessage());
        $_SESSION['prm_err'] = 'প্রমোশন ব্যর্থ হয়েছে, আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_promote&id=' . $student_id_param);
        exit();
    }

    header('Location: index.php?page=student_migration');
    exit();
}
?>

<div class="card-custom">
    <h4 class="fw-bold mb-4 text-dark"><i class="fa-solid fa-arrow-up-right-from-square"></i> Student Promotion</h4>

    <?php if ($prm_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($prm_err); ?></div><?php endif; ?>

    <div class="alert alert-secondary py-2">
        <strong><?php echo pmv($old['name_en']); ?></strong> (Student ID: <?php echo pmv($old['student_id']); ?>) —
        বর্তমানে Roll <?php echo pmv($old['roll_no']); ?>। প্রমোট করলে এই রেকর্ডটা <strong>Archive</strong>-এ চলে যাবে
        এবং নিচে দেওয়া তথ্য দিয়ে একটা নতুন <strong>Current</strong> রেকর্ড তৈরি হবে।
    </div>

    <form method="POST" action="index.php?page=student_promote">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="old_id" value="<?php echo (int) $old['id']; ?>">

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">নতুন Session <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="new_session_id" class="form-select" required>
                    <option value="">Select Session</option>
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>"><?php echo pmv($s['session_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">নতুন Class <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="new_class_id" id="promoteClassSelect" class="form-select" required onchange="filterPromoteCascade()">
                    <option value="">Select Class</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" data-has-group="<?php echo (int) $c['has_group']; ?>"><?php echo pmv($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">নতুন Shift <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="new_shift_id" class="form-select" required>
                    <option value="">Select Shift</option>
                    <?php foreach ($shifts as $sh): ?>
                        <option value="<?php echo (int) $sh['id']; ?>"><?php echo pmv($sh['shift_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">নতুন Section <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="new_section_id" id="promoteSectionSelect" class="form-select" required disabled>
                    <option value="">Select Class first</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" hidden><?php echo pmv($sec['section_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row mb-3 align-items-center" id="promoteGroupRow" style="display:none;">
            <label class="col-sm-3 col-form-label fw-bold text-end">নতুন Group</label>
            <div class="col-sm-6">
                <select name="new_group_id" id="promoteGroupSelect" class="form-select">
                    <option value="">-- Auto-map / Select Group --</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo (int) $g['id']; ?>" data-class="<?php echo (int) $g['class_id']; ?>" hidden><?php echo pmv($g['group_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="row mb-4 align-items-center">
            <label class="col-sm-3 col-form-label fw-bold text-end">নতুন Roll No <span class="text-danger">*</span></label>
            <div class="col-sm-6"><input type="text" name="new_roll_no" class="form-control" required></div>
        </div>

        <hr>
        <div class="text-center">
            <?php if ($sp_can_edit || $sp_can_add): ?>
                <button type="submit" name="do_promote" class="btn btn-success px-5 fw-bold" onclick="return confirm('নিশ্চিত? এই ছাত্রকে প্রমোট করা হবে।');">Promote</button>
            <?php endif; ?>
            <a href="index.php?page=student_migration" class="btn btn-secondary px-4 ms-2">Cancel</a>
        </div>
    </form>
</div>

<script>
    function filterPromoteCascade() {
        const clsSel = document.getElementById('promoteClassSelect');
        const classId = clsSel.value;
        const hasGroup = clsSel.options[clsSel.selectedIndex]?.dataset.hasGroup === '1';

        const secSel = document.getElementById('promoteSectionSelect');
        secSel.disabled = !classId;
        Array.from(secSel.options).forEach(opt => {
            if (!opt.value) { opt.hidden = false; return; }
            opt.hidden = !classId || opt.dataset.class !== classId;
        });
        secSel.options[0].textContent = classId ? 'Select Section' : 'Select Class first';
        if (secSel.value && secSel.options[secSel.selectedIndex]?.hidden) {
            secSel.value = '';
        }

        const grpRow = document.getElementById('promoteGroupRow');
        const grpSel = document.getElementById('promoteGroupSelect');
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
    filterPromoteCascade();
</script>
