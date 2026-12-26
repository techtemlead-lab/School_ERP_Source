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

    $from_session = (int) ($_POST['from_session_id'] ?? ($_SESSION['mg_criteria']['from_session_id'] ?? 0));
    $to_session = (int) ($_POST['to_session_id'] ?? 0);
    $to_class   = (int) ($_POST['to_class_id'] ?? 0);
    $to_shift   = (int) ($_POST['to_shift_id'] ?? 0);
    $to_section = (int) ($_POST['to_section_id'] ?? 0);
    $student_ids  = (array) ($_POST['student_id'] ?? []);
    $selected_ids = array_flip(array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['selected_ids'] ?? [])), static fn(int $v): bool => $v > 0))));
    $roll_nos     = (array) ($_POST['roll_no'] ?? []);

    if (!$to_session || !$to_class || !$to_shift || !$to_section || !$student_ids) {
        $_SESSION['mg_err'] = 'মাইগ্রেশনের তথ্য অসম্পূর্ণ, আবার চেষ্টা করুন।';
        header('Location: index.php?page=student_migration');
        exit();
    }
    if (!$selected_ids) {
        $_SESSION['mg_err'] = 'মাইগ্রেট করার জন্য অন্তত ১ জন শিক্ষার্থীর চেকবক্স সিলেক্ট করুন।';
        header('Location: index.php?page=student_migration&view=review');
        exit();
    }

    // Ensure every checked student has a non-empty roll_no before starting transaction
    foreach ($student_ids as $idx => $chk_old_id) {
        $chk_old_id = (int) $chk_old_id;
        if ($chk_old_id > 0 && isset($selected_ids[$chk_old_id])) {
            $chk_roll = is_array($roll_nos) && array_key_exists($chk_old_id, $roll_nos)
                ? trim((string) $roll_nos[$chk_old_id])
                : trim((string) ($roll_nos[$idx] ?? ''));
            if ($chk_roll === '') {
                $_SESSION['mg_err'] = 'সিলেক্ট করা সব শিক্ষার্থীর নতুন Roll No দেওয়া আবশ্যক।';
                header('Location: index.php?page=student_migration&view=review');
                exit();
            }
        }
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
            if (!$old_id || !isset($selected_ids[$old_id])) {
                continue;
            }
            $new_roll = array_key_exists($old_id, $roll_nos)
                ? trim((string) $roll_nos[$old_id])
                : trim((string) ($roll_nos[$idx] ?? ''));
            if ($new_roll === '') continue;

            if (!branch_student_ok($pdo, $old_id)) { $skipped_count++; continue; }
            $stmt = $pdo->prepare(
                $from_session > 0
                    ? "SELECT * FROM students WHERE id = ? AND session_id = ? LIMIT 1"
                    : "SELECT * FROM students WHERE id = ? LIMIT 1"
            );
            $stmt->execute($from_session > 0 ? [$old_id, $from_session] : [$old_id]);
            $old = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$old) { $skipped_count++; continue; }

            $chk = $pdo->prepare("SELECT id FROM students WHERE student_id = ? AND session_id = ? LIMIT 1");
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

            // Copy (never cut/delete): keep previous session record intact in DB as Inactive + Archive (is_current = 0),
            // and insert a brand-new Active + Current (is_current = 1) copy in the target session.
            $pdo->prepare("UPDATE students SET status = 'Inactive', is_current = 0 WHERE id = ?")->execute([$old_id]);

            $new_data = $old;
            unset($new_data['id'], $new_data['created_at'], $new_data['updated_at']);
            $new_data['session_id']          = $to_session;
            $new_data['class_id']            = $to_class;
            $new_data['shift_id']            = $to_shift;
            $new_data['section_id']          = $to_section;
            $new_data['group_id']            = $resolved_group_id;
            $new_data['optional_subject_id'] = $resolved_opt_id;
            $new_data['roll_no']             = $new_roll;
            $new_data['status']              = 'Active';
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

    $mg_rw = ['students.session_id = ?', 'students.class_id = ?', 'students.shift_id = ?', 'students.section_id = ?'];
    $mg_rp = [$cr['from_session_id'], $cr['from_class_id'], $cr['from_shift_id'], $cr['from_section_id']];
    branch_apply_filter($mg_rw, $mg_rp, 'students.branch_id');
    $stmt = $pdo->prepare(
        "SELECT students.*, academic_classes.class_name, academic_groups.group_name,
                EXISTS (
                    SELECT 1 FROM students s2
                    WHERE s2.student_id = students.student_id AND s2.session_id = ?
                ) AS already_migrated
         FROM students
         LEFT JOIN academic_classes ON academic_classes.id = students.class_id
         LEFT JOIN academic_groups ON academic_groups.id = students.group_id
         WHERE " . implode(' AND ', $mg_rw) . "
         ORDER BY (students.roll_no + 0) ASC, students.roll_no ASC, students.name_en ASC"
    );
    $stmt->execute(array_merge([(int) $cr['to_session_id']], $mg_rp));
    $students = $stmt->fetchAll();

    $from_session_row = array_values(array_filter($sessions, fn($s) => (int) $s['id'] === (int) $cr['from_session_id']))[0] ?? null;
    $to_session_row = array_values(array_filter($sessions, fn($s) => (int) $s['id'] === (int) $cr['to_session_id']))[0] ?? null;
    $to_class_row   = array_values(array_filter($classes, fn($c) => (int) $c['id'] === (int) $cr['to_class_id']))[0] ?? null;
    ?>
    <div class="card-custom">
        <?php if ($mg_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($mg_msg); ?></div><?php endif; ?>
        <?php if ($mg_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($mg_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h5 class="fw-bold mb-0">Review &amp; Select Students for Migration</h5>
            <span class="badge bg-info-subtle text-dark border">
                Copy Mode: পূর্বের সেশন (<?php echo mgv($from_session_row['session_name'] ?? ''); ?>)-এ <b>Inactive</b> থাকবে &rarr; নতুন সেশন (<?php echo mgv($to_session_row['session_name'] ?? ''); ?>)-এ <b>Active</b> কপি তৈরি হবে
            </span>
        </div>
        <p class="text-muted small mb-3">
            গন্তব্য: <strong><?php echo mgv($to_session_row['session_name'] ?? ''); ?></strong> সেশনের
            <strong><?php echo mgv($to_class_row['class_name'] ?? ''); ?></strong> ক্লাসে —
            মোট <strong><?php echo count($students); ?></strong> জন শিক্ষার্থী পাওয়া গেছে। যেসব শিক্ষার্থীর পাশে চেকবক্স টিক দেওয়া থাকবে শুধু তারাই মাইগ্রেট হবে (পূর্বের সেশনের সব রেজাল্ট ও তথ্য অক্ষুণ্ণ থাকবে)।
            <?php if (!empty($to_class_row['has_group'])): ?>
                (নতুন ক্লাসের Group স্বয়ংক্রিয়ভাবে নাম অনুযায়ী ম্যাপ হবে)
            <?php else: ?>
                (নতুন ক্লাসে Group না থাকায় group_id NULL হবে)
            <?php endif; ?>
        </p>

        <?php if (!$students): ?>
            <div class="alert alert-warning">এই Session/Class/Shift/Section-এ কোনো শিক্ষার্থী পাওয়া যায়নি।</div>
            <a href="index.php?page=student_migration" class="btn btn-secondary">Back</a>
        <?php else: ?>
            <form method="POST" action="index.php?page=student_migration" id="mgConfirmForm" onsubmit="return mgValidateConfirm()">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="from_session_id" value="<?php echo (int) $cr['from_session_id']; ?>">
                <input type="hidden" name="to_session_id" value="<?php echo (int) $cr['to_session_id']; ?>">
                <input type="hidden" name="to_class_id" value="<?php echo (int) $cr['to_class_id']; ?>">
                <input type="hidden" name="to_shift_id" value="<?php echo (int) $cr['to_shift_id']; ?>">
                <input type="hidden" name="to_section_id" value="<?php echo (int) $cr['to_section_id']; ?>">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 p-2 bg-light border rounded">
                    <div class="d-flex align-items-center gap-3 flex-wrap">
                        <label class="form-check-label fw-bold d-flex align-items-center gap-2 mb-0" style="cursor:pointer;">
                            <input type="checkbox" class="form-check-input mt-0" id="mgCheckAll" checked onchange="mgToggleAll(this.checked)">
                            <span>সবাই সিলেক্ট / আনসিলেক্ট</span>
                        </label>
                        <span class="badge bg-primary" id="mgSelectedBadge">সিলেক্টেড: 0 জন</span>
                    </div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <label class="small fw-bold mb-0">শুরুর রোল:</label>
                        <input type="number" id="mgSerialStart" class="form-control form-control-sm text-center" value="1" min="1" style="width:75px;">
                        <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="mgFillSerialRolls()">
                            <i class="fa-solid fa-list-ol me-1"></i> সিলেক্টেডদের সিরিয়ালি রোল বসান
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="mgKeepCurrentRolls()">
                            পূর্বের রোল বহাল রাখুন
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle" id="mgReviewTable">
                        <thead class="table-dark">
                            <tr>
                                <th style="width:48px;" class="text-center">
                                    <input type="checkbox" class="form-check-input" id="mgCheckAllHead" checked onchange="mgToggleAll(this.checked)" title="Select All">
                                </th>
                                <th style="width:55px;" class="text-center">SL</th>
                                <th>Student ID</th>
                                <th>Name</th>
                                <th>Current Class</th>
                                <th>Current Group</th>
                                <th class="text-center">Current Status</th>
                                <th class="text-center">Current Roll</th>
                                <th style="width:150px;">নতুন Roll No</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $elig_roll = 1; foreach ($students as $i => $st):
                                $sid_row = (int) $st['id'];
                                $is_already = !empty($st['already_migrated']);
                                $default_new_roll = $is_already ? (string) $st['roll_no'] : (string) ($elig_roll++);
                            ?>
                                <tr class="<?php echo $is_already ? 'table-secondary text-muted' : ''; ?>" data-old-roll="<?php echo mgv($st['roll_no']); ?>">
                                    <td class="text-center">
                                        <input type="hidden" name="student_id[]" value="<?php echo $sid_row; ?>">
                                        <?php if ($is_already): ?>
                                            <input type="checkbox" class="form-check-input" disabled title="ইতিমধ্যে এই সেশনে মাইগ্রেট করা হয়েছে">
                                        <?php else: ?>
                                            <input type="checkbox" name="selected_ids[]" value="<?php echo $sid_row; ?>" class="form-check-input mg-row-chk" checked onchange="mgSyncSelection()">
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center"><?php echo $i + 1; ?></td>
                                    <td class="fw-bold"><?php echo mgv($st['student_id']); ?></td>
                                    <td>
                                        <?php echo mgv($st['name_en']); ?>
                                        <?php if ($is_already): ?>
                                            <span class="badge bg-success ms-1">ইতিমধ্যে Migrated</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo mgv($st['class_name'] ?? '-'); ?></td>
                                    <td><?php echo mgv($st['group_name'] ?? 'N/A'); ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-<?php echo ($st['status'] ?? '') === 'Active' ? 'success' : 'secondary'; ?>"><?php echo mgv($st['status'] ?? '-'); ?></span>
                                    </td>
                                    <td class="text-center fw-bold"><?php echo mgv($st['roll_no']); ?></td>
                                    <td style="max-width:150px;">
                                        <input type="text" name="roll_no[<?php echo $sid_row; ?>]" class="form-control form-control-sm mg-roll-input text-center fw-bold" value="<?php echo mgv($default_new_roll); ?>" <?php echo $is_already ? 'disabled' : ''; ?>>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="text-center mt-3">
                    <?php if ($mg_can_edit || $mg_can_add): ?>
                        <button type="submit" name="confirm_migration" id="mgSubmitBtn" class="btn btn-success px-5 fw-bold">
                            <i class="fa-solid fa-copy me-1"></i> Confirm Migration (Selected Only)
                        </button>
                    <?php endif; ?>
                    <a href="index.php?page=student_migration" class="btn btn-secondary px-4 ms-2">Cancel</a>
                </div>
            </form>
            <script>
            function mgToggleAll(checked) {
                document.querySelectorAll('.mg-row-chk').forEach(function (cb) {
                    cb.checked = checked;
                });
                mgSyncSelection();
            }
            function mgSyncSelection() {
                var boxes = Array.from(document.querySelectorAll('.mg-row-chk'));
                var checkedCount = 0;
                boxes.forEach(function (cb) {
                    var tr = cb.closest('tr');
                    var inp = tr ? tr.querySelector('.mg-roll-input') : null;
                    if (cb.checked) {
                        checkedCount++;
                        if (inp) { inp.disabled = false; inp.required = true; }
                        if (tr) { tr.classList.remove('opacity-50'); }
                    } else {
                        if (inp) { inp.disabled = true; inp.required = false; }
                        if (tr) { tr.classList.add('opacity-50'); }
                    }
                });
                var allChecked = boxes.length > 0 && checkedCount === boxes.length;
                var c1 = document.getElementById('mgCheckAll');
                var c2 = document.getElementById('mgCheckAllHead');
                if (c1) c1.checked = allChecked;
                if (c2) c2.checked = allChecked;
                var badge = document.getElementById('mgSelectedBadge');
                if (badge) badge.textContent = 'সিলেক্টেড: ' + checkedCount + ' জন';
                var btn = document.getElementById('mgSubmitBtn');
                if (btn) btn.disabled = (checkedCount === 0);
            }
            function mgFillSerialRolls() {
                var startEl = document.getElementById('mgSerialStart');
                var nextRoll = Math.max(1, parseInt(startEl && startEl.value ? startEl.value : '1', 10) || 1);
                document.querySelectorAll('.mg-row-chk').forEach(function (cb) {
                    if (!cb.checked) return;
                    var tr = cb.closest('tr');
                    var inp = tr ? tr.querySelector('.mg-roll-input') : null;
                    if (inp) { inp.value = String(nextRoll++); }
                });
            }
            function mgKeepCurrentRolls() {
                document.querySelectorAll('.mg-row-chk').forEach(function (cb) {
                    if (!cb.checked) return;
                    var tr = cb.closest('tr');
                    var inp = tr ? tr.querySelector('.mg-roll-input') : null;
                    if (tr && inp && tr.dataset.oldRoll) {
                        inp.value = tr.dataset.oldRoll;
                    }
                });
            }
            function mgValidateConfirm() {
                var checked = Array.from(document.querySelectorAll('.mg-row-chk')).filter(function (cb) { return cb.checked; });
                if (checked.length === 0) {
                    alert('মাইগ্রেট করার জন্য অন্তত ১ জন শিক্ষার্থীর চেকবক্স সিলেক্ট করুন।');
                    return false;
                }
                for (var i = 0; i < checked.length; i++) {
                    var tr = checked[i].closest('tr');
                    var inp = tr ? tr.querySelector('.mg-roll-input') : null;
                    if (!inp || inp.value.trim() === '') {
                        alert('সিলেক্ট করা সব শিক্ষার্থীর নতুন Roll No দিন।');
                        if (inp) inp.focus();
                        return false;
                    }
                }
                return confirm('নিশ্চিত? সিলেক্ট করা ' + checked.length + ' জন শিক্ষার্থীকে নতুন সেশনে কপি করে Active করা হবে এবং পূর্বের সেশনে তারা Inactive হিসেবে সংরক্ষিত থাকবে।');
            }
            // Enter key moves to next roll box cleanly without prematurely submitting form
            document.querySelectorAll('.mg-roll-input').forEach(function (inp, idx, list) {
                inp.addEventListener('keydown', function (e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        for (var j = idx + 1; j < list.length; j++) {
                            if (!list[j].disabled) { list[j].focus(); list[j].select(); break; }
                        }
                    }
                });
            });
            mgSyncSelection();
            </script>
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
