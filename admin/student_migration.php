<?php
// admin/student_migration.php - Student Migration Process (Bulk Batch Migration)
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('student')) {
    echo '<div class="alert alert-warning">Student মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'student_migration');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'student_migration')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$mg_can_edit = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'student_migration') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'student_migration', 'edit'));
$mg_can_add  = function_exists('perm_can_add') ? perm_can_add($pdo, 'student_migration') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'student_migration', 'add'));

$mg_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_current', $mg_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN is_current TINYINT(1) NOT NULL DEFAULT 1");
}
if (!in_array('promoted_from_id', $mg_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN promoted_from_id INT NULL DEFAULT NULL AFTER is_current");
}
if (!in_array('group_id', $mg_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN group_id INT NULL AFTER section_id");
}
if (!in_array('optional_subject_id', $mg_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN optional_subject_id INT NULL AFTER group_id");
}

$mg_idx = $pdo->query(
    "SELECT NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND INDEX_NAME = 'uniq_student_id' LIMIT 1"
)->fetchColumn();
if ($mg_idx !== false && (int) $mg_idx === 0) {
    $pdo->exec("ALTER TABLE students DROP INDEX uniq_student_id, ADD INDEX idx_student_id (student_id)");
}

$mg_err = $_SESSION['mg_err'] ?? '';
$mg_msg = $_SESSION['mg_msg'] ?? '';
unset($_SESSION['mg_err'], $_SESSION['mg_msg']);

function mgv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

function mg_resolve_target_group_and_opt(PDO $pdo, int $to_class_id, int $to_has_group, ?int $old_group_id, ?int $old_opt_id, array $old_group_names, array $target_groups_by_name): array
{
    $new_group_id = null;
    if ($to_has_group === 1 && $old_group_id) {
        $gname = $old_group_names[$old_group_id] ?? '';
        if ($gname !== '') {
            $key = mb_strtolower(trim($gname));
            if (isset($target_groups_by_name[$key])) {
                $new_group_id = $target_groups_by_name[$key];
            }
        }
    }

    $new_opt_id = null;
    if ($old_opt_id) {
        $os = $pdo->prepare("SELECT TRIM(subject_name) FROM academic_subjects WHERE id = ? LIMIT 1");
        $os->execute([$old_opt_id]);
        $os_name = $os->fetchColumn();
        if ($os_name) {
            if ($new_group_id !== null) {
                $ms = $pdo->prepare(
                    "SELECT id FROM academic_subjects
                     WHERE class_id = ? AND subject_type = 'Optional' AND status = 'Active'
                       AND LOWER(TRIM(subject_name)) = LOWER(?) AND (group_id = ? OR group_id IS NULL)
                     ORDER BY (group_id IS NOT NULL) DESC LIMIT 1"
                );
                $ms->execute([$to_class_id, $os_name, $new_group_id]);
            } else {
                $ms = $pdo->prepare(
                    "SELECT id FROM academic_subjects
                     WHERE class_id = ? AND subject_type = 'Optional' AND status = 'Active'
                       AND LOWER(TRIM(subject_name)) = LOWER(?) AND group_id IS NULL
                     LIMIT 1"
                );
                $ms->execute([$to_class_id, $os_name]);
            }
            $mapped = $ms->fetchColumn();
            if ($mapped) { $new_opt_id = (int) $mapped; }
        }
    }

    return [$new_group_id, $new_opt_id];
}

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll();
$mg_sw = []; $mg_sp = []; branch_apply_filter($mg_sw, $mg_sp);
$mg_sst = $pdo->prepare("SELECT id, section_name, class_id FROM academic_sections" . ($mg_sw ? ' WHERE ' . implode(' AND ', $mg_sw) : '') . " ORDER BY section_name ASC");
$mg_sst->execute($mg_sp);
$sections = $mg_sst->fetchAll();

$mg_shw = []; $mg_shp = []; branch_apply_filter($mg_shw, $mg_shp);
$mg_shst = $pdo->prepare("SELECT id, shift_name FROM academic_shifts" . ($mg_shw ? ' WHERE ' . implode(' AND ', $mg_shw) : '') . " ORDER BY shift_name ASC");
$mg_shst->execute($mg_shp);
$shifts = $mg_shst->fetchAll();

// -----------------------------------------------------------
// ধাপ ১ → ধাপ ২: "Review Migration"
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['review_migration'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['mg_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_migration');
        exit();
    }

    $from_session = (int) ($_POST['from_session_id'] ?? 0);
    $from_class   = (int) ($_POST['from_class_id'] ?? 0);
    $from_shift   = (int) ($_POST['from_shift_id'] ?? 0);
    $from_section = (int) ($_POST['from_section_id'] ?? 0);
    $to_session   = (int) ($_POST['to_session_id'] ?? 0);
    $to_class     = (int) ($_POST['to_class_id'] ?? 0);
    $to_shift     = (int) ($_POST['to_shift_id'] ?? 0);
    $to_section   = (int) ($_POST['to_section_id'] ?? 0);

    if (!$from_session || !$from_class || !$from_shift || !$from_section || !$to_session || !$to_class || !$to_shift || !$to_section) {
        $_SESSION['mg_err'] = 'Migrated From ও Migrated To — দুই পাশের সবগুলো ফিল্ডই আবশ্যক।';
        header('Location: index.php?page=student_migration');
        exit();
    }

    if ($from_session === $to_session && $from_class === $to_class && $from_shift === $to_shift && $from_section === $to_section) {
        $_SESSION['mg_err'] = 'Migrated From ও Migrated To একই Session/Class/Shift/Section হতে পারবে না — অন্তত একটা আলাদা করে সিলেক্ট করুন।';
        header('Location: index.php?page=student_migration');
        exit();
    }

    $_SESSION['mg_criteria'] = [
        'from_session_id' => $from_session, 'from_class_id' => $from_class, 'from_shift_id' => $from_shift, 'from_section_id' => $from_section,
        'to_session_id'   => $to_session,   'to_class_id'   => $to_class,   'to_shift_id'   => $to_shift,   'to_section_id'   => $to_section,
    ];
    header('Location: index.php?page=student_migration&view=review');
    exit();
}

// -----------------------------------------------------------
// ধাপ ৩: "Confirm Migration"
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_migration'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['mg_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_migration');
        exit();
    }
    if (!$mg_can_edit && !$mg_can_add) {
        $_SESSION['mg_err'] = 'আপনার মাইগ্রেশন করার অনুমতি নেই।';
        header('Location: index.php?page=student_migration');
        exit();
    }

    $to_session = (int) ($_POST['to_session_id'] ?? 0);
    $to_class   = (int) ($_POST['to_class_id'] ?? 0);
    $to_shift   = (int) ($_POST['to_shift_id'] ?? 0);
    $to_section = (int) ($_POST['to_section_id'] ?? 0);
    $student_ids = $_POST['student_id'] ?? [];
    $roll_nos    = $_POST['roll_no'] ?? [];

    if (!$to_session || !$to_class || !$to_shift || !$to_section || !$student_ids) {
        $_SESSION['mg_err'] = 'মাইগ্রেশনের তথ্য অসম্পূর্ণ, আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_migration');
        exit();
    }

    // Check target class has_group & prepare group lookup maps
    $tc_st = $pdo->prepare("SELECT has_group FROM academic_classes WHERE id = ? LIMIT 1");
    $tc_st->execute([$to_class]);
    $to_has_group = (int) $tc_st->fetchColumn();

    $old_group_names = [];
    foreach ($pdo->query("SELECT id, group_name FROM academic_groups")->fetchAll() as $gr) {
        $old_group_names[(int) $gr['id']] = (string) $gr['group_name'];
    }
    $target_groups_by_name = [];
    if ($to_has_group === 1) {
        $tg_st = $pdo->prepare("SELECT id, group_name FROM academic_groups WHERE class_id = ? AND status = 'Active'");
        $tg_st->execute([$to_class]);
        foreach ($tg_st->fetchAll() as $tg) {
            $target_groups_by_name[mb_strtolower(trim((string) $tg['group_name']))] = (int) $tg['id'];
        }
    }

    $migrated_count = 0;
    $skipped_count = 0;

    try {
        $pdo->beginTransaction();

        foreach ($student_ids as $idx => $old_id) {
            $old_id = (int) $old_id;
            $new_roll = trim($roll_nos[$idx] ?? '');
            if (!$old_id || $new_roll === '') continue;

            if (!branch_student_ok($pdo, $old_id)) { $skipped_count++; continue; }
            $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ? AND is_current = 1");
            $stmt->execute([$old_id]);
            $old = $stmt->fetch();
            if (!$old) { $skipped_count++; continue; }

            $chk = $pdo->prepare("SELECT id FROM students WHERE student_id = ? AND session_id = ?");
            $chk->execute([$old['student_id'], $to_session]);
            if ($chk->fetch()) { $skipped_count++; continue; }

            [$resolved_group_id, $resolved_opt_id] = mg_resolve_target_group_and_opt(
                $pdo,
                $to_class,
                $to_has_group,
                !empty($old['group_id']) ? (int) $old['group_id'] : null,
                !empty($old['optional_subject_id']) ? (int) $old['optional_subject_id'] : null,
                $old_group_names,
                $target_groups_by_name
            );

            $pdo->prepare("UPDATE students SET is_current = 0 WHERE id = ?")->execute([$old_id]);

            $new_data = $old;
            unset($new_data['id'], $new_data['created_at'], $new_data['updated_at']);
            $new_data['session_id']          = $to_session;
            $new_data['class_id']            = $to_class;
            $new_data['shift_id']            = $to_shift;
            $new_data['section_id']          = $to_section;
            $new_data['group_id']            = $resolved_group_id;
            $new_data['optional_subject_id'] = $resolved_opt_id;
            $new_data['roll_no']             = $new_roll;
            $new_data['is_current']          = 1;
            $new_data['promoted_from_id']    = $old_id;

            $cols = implode(', ', array_keys($new_data));
            $placeholders = implode(', ', array_fill(0, count($new_data), '?'));
            $pdo->prepare("INSERT INTO students ($cols) VALUES ($placeholders)")->execute(array_values($new_data));

            $migrated_count++;
        }

        $pdo->commit();
        $_SESSION['mg_msg'] = "$migrated_count জন শিক্ষার্থীকে সফলভাবে migrate করা হয়েছে।" . ($skipped_count ? " ($skipped_count জন স্কিপ হয়েছে — আগে থেকেই migrate করা ছিল)" : '');
        sec_log_activity($pdo, 'Student', 'Update', "{$migrated_count} জন শিক্ষার্থীকে নতুন Session/Class-এ Migrate করা হয়েছে" . ($skipped_count ? " ({$skipped_count} জন স্কিপ)" : '') . "।");
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log('Bulk migration failed: ' . $e->getMessage());
        $_SESSION['mg_err'] = 'মাইগ্রেশন ব্যর্থ হয়েছে, আবার চেষ্টা করুন।';
    }

    unset($_SESSION['mg_criteria']);
    header('Location: index.php?page=student_migration');
    exit();
}

$view = $_GET['view'] ?? 'config';
?>

<?php if ($view === 'review' && !empty($_SESSION['mg_criteria'])): ?>
    <?php
    $cr = $_SESSION['mg_criteria'];

    $mg_rw = ['students.is_current = 1', 'students.session_id = ?', 'students.class_id = ?', 'students.shift_id = ?', 'students.section_id = ?'];
    $mg_rp = [$cr['from_session_id'], $cr['from_class_id'], $cr['from_shift_id'], $cr['from_section_id']];
    branch_apply_filter($mg_rw, $mg_rp, 'students.branch_id');
    $stmt = $pdo->prepare(
        "SELECT students.*, academic_classes.class_name, academic_groups.group_name FROM students
         LEFT JOIN academic_classes ON academic_classes.id = students.class_id
         LEFT JOIN academic_groups ON academic_groups.id = students.group_id
         WHERE " . implode(' AND ', $mg_rw) . "
         ORDER BY (students.roll_no + 0) ASC, students.roll_no ASC, students.name_en ASC"
    );
    $stmt->execute($mg_rp);
    $students = $stmt->fetchAll();

    $to_session_row = array_values(array_filter($sessions, fn($s) => (int) $s['id'] === (int) $cr['to_session_id']))[0] ?? null;
    $to_class_row   = array_values(array_filter($classes, fn($c) => (int) $c['id'] === (int) $cr['to_class_id']))[0] ?? null;
    ?>
    <div class="card-custom">
        <h5 class="fw-bold mb-3">Review Migration</h5>
        <p class="text-muted small">
            গন্তব্য: <strong><?php echo mgv($to_session_row['session_name'] ?? ''); ?></strong> সেশনের
            <strong><?php echo mgv($to_class_row['class_name'] ?? ''); ?></strong> ক্লাসে —
            মোট <strong><?php echo count($students); ?></strong> জন শিক্ষার্থী পাওয়া গেছে।
            <?php if (!empty($to_class_row['has_group'])): ?>
                (নতুন ক্লাসের Group স্বয়ংক্রিয়ভাবে নাম অনুযায়ী ম্যাপ হবে)
            <?php else: ?>
                (নতুন ক্লাসে Group না থাকায় group_id NULL হবে)
            <?php endif; ?>
        </p>

        <?php if (!$students): ?>
            <div class="alert alert-warning">এই Session/Class/Shift/Section-এ কোনো active শিক্ষার্থী পাওয়া যায়নি।</div>
            <a href="index.php?page=student_migration" class="btn btn-secondary">Back</a>
        <?php else: ?>
            <form method="POST" action="index.php?page=student_migration">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="to_session_id" value="<?php echo (int) $cr['to_session_id']; ?>">
                <input type="hidden" name="to_class_id" value="<?php echo (int) $cr['to_class_id']; ?>">
                <input type="hidden" name="to_shift_id" value="<?php echo (int) $cr['to_shift_id']; ?>">
                <input type="hidden" name="to_section_id" value="<?php echo (int) $cr['to_section_id']; ?>">

                <div class="table-responsive">
                    <table class="table table-bordered align-middle">
                        <thead class="table-dark">
                            <tr><th>Student ID</th><th>Name</th><th>Current Class</th><th>Current Group</th><th>Current Roll</th><th>নতুন Roll No</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $i => $st): ?>
                                <tr>
                                    <td><?php echo mgv($st['student_id']); ?></td>
                                    <td><?php echo mgv($st['name_en']); ?></td>
                                    <td><?php echo mgv($st['class_name'] ?? '-'); ?></td>
                                    <td><?php echo mgv($st['group_name'] ?? 'N/A'); ?></td>
                                    <td><?php echo mgv($st['roll_no']); ?></td>
                                    <td style="max-width:120px;">
                                        <input type="hidden" name="student_id[]" value="<?php echo (int) $st['id']; ?>">
                                        <input type="text" name="roll_no[]" class="form-control form-control-sm" value="<?php echo $i + 1; ?>" required>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="text-center mt-3">
                    <?php if ($mg_can_edit || $mg_can_add): ?>
                        <button type="submit" name="confirm_migration" class="btn btn-success px-5 fw-bold" onclick="return confirm('নিশ্চিত? এই সবাইকে migrate করা হবে।');">Confirm Migration</button>
                    <?php endif; ?>
                    <a href="index.php?page=student_migration" class="btn btn-secondary px-4 ms-2">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
    </div>

<?php else: ?>
    <div class="card-custom">
        <?php if ($mg_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($mg_msg); ?></div><?php endif; ?>
        <?php if ($mg_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($mg_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=student_migration" onsubmit="return migCheckSameClass()">
            <?php echo csrf_field(); ?>
            <div class="row">
                <div class="col-md-6">
                    <fieldset class="border rounded p-4" style="border-color:#38bdf8 !important;">
                        <legend class="float-none w-auto px-2 text-info fs-6">Migrated From</legend>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-4 col-form-label fw-bold">Session <span class="text-danger">*</span></label>
                            <div class="col-sm-8">
                                <select name="from_session_id" class="form-select" required>
                                    <option value="">Select Session</option>
                                    <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo mgv($s['session_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-4 col-form-label fw-bold">Class <span class="text-danger">*</span></label>
                            <div class="col-sm-8">
                                <select name="from_class_id" id="fromClassSelect" class="form-select" required onchange="filterFromSections()">
                                    <option value="">Select Class</option>
                                    <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo mgv($c['class_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-4 col-form-label fw-bold">Shift <span class="text-danger">*</span></label>
                            <div class="col-sm-8">
                                <select name="from_shift_id" class="form-select" required>
                                    <option value="">Select Shift</option>
                                    <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>"><?php echo mgv($sh['shift_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-4 col-form-label fw-bold">Section <span class="text-danger">*</span></label>
                            <div class="col-sm-8">
                                <select name="from_section_id" id="fromSectionSelect" class="form-select" required disabled>
                                    <option value="">Select Class first</option>
                                    <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" hidden><?php echo mgv($sec['section_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                </div>

                <div class="col-md-6">
                    <fieldset class="border rounded p-4" style="border-color:#38bdf8 !important;">
                        <legend class="float-none w-auto px-2 text-info fs-6">Migrated To</legend>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-5 col-form-label fw-bold">Migrated Session <span class="text-danger">*</span></label>
                            <div class="col-sm-7">
                                <select name="to_session_id" class="form-select" required>
                                    <option value="">Select Migrated Session</option>
                                    <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo mgv($s['session_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-5 col-form-label fw-bold">Migrated Class <span class="text-danger">*</span></label>
                            <div class="col-sm-7">
                                <select name="to_class_id" id="toClassSelect" class="form-select" required onchange="filterToSections()">
                                    <option value="">Select Migrated Class</option>
                                    <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo mgv($c['class_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-5 col-form-label fw-bold">Migrated Shift <span class="text-danger">*</span></label>
                            <div class="col-sm-7">
                                <select name="to_shift_id" class="form-select" required>
                                    <option value="">Select Migrated Shift</option>
                                    <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>"><?php echo mgv($sh['shift_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row mb-3 align-items-center">
                            <label class="col-sm-5 col-form-label fw-bold">Migrated Section <span class="text-danger">*</span></label>
                            <div class="col-sm-7">
                                <select name="to_section_id" id="toSectionSelect" class="form-select" required disabled>
                                    <option value="">Select Class first</option>
                                    <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" hidden><?php echo mgv($sec['section_name']); ?></option><?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </fieldset>
                </div>
            </div>

            <div class="text-center mt-4">
                <button type="submit" name="review_migration" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;">Review Migration</button>
            </div>
        </form>
    </div>

    <script>
        function filterFromSections() {
            const classId = document.getElementById('fromClassSelect').value;
            const select = document.getElementById('fromSectionSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = !classId || opt.dataset.class !== classId;
            });
            select.options[0].textContent = classId ? 'Select Section' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) {
                select.value = '';
            }
        }
        function filterToSections() {
            const classId = document.getElementById('toClassSelect').value;
            const select = document.getElementById('toSectionSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = !classId || opt.dataset.class !== classId;
            });
            select.options[0].textContent = classId ? 'Select Migrated Section' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) {
                select.value = '';
            }
        }
        filterFromSections();
        filterToSections();

        function migCheckSameClass() {
            const f = document.querySelector('[name="from_session_id"]').value;
            const fc = document.getElementById('fromClassSelect').value;
            const fsh = document.querySelector('[name="from_shift_id"]').value;
            const fsec = document.getElementById('fromSectionSelect').value;
            const t = document.querySelector('[name="to_session_id"]').value;
            const tc = document.getElementById('toClassSelect').value;
            const tsh = document.querySelector('[name="to_shift_id"]').value;
            const tsec = document.getElementById('toSectionSelect').value;

            if (f && fc && fsh && fsec && f === t && fc === tc && fsh === tsh && fsec === tsec) {
                alert('Migrated From ও Migrated To একই Session/Class/Shift/Section হতে পারবে না — অন্তত একটা আলাদা করে সিলেক্ট করুন।');
                return false;
            }
            return true;
        }
    </script>
<?php endif; ?>
