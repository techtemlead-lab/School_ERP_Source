<?php
// admin/result_v2_marks_entry.php - Unified Marks Entry (Admin & Teacher Portal)
require_once __DIR__ . '/../config/portal_access.php';
$result_portal_role = erp_portal_controller_role(['admin', 'teacher']);
erp_portal_require_role($pdo, $result_portal_role, 'result_marks_entry_subject');

require_once __DIR__ . '/../config/result_v2_engine.php';
require_once __DIR__ . '/../config/exam_att_grid.php';
require_once __DIR__ . '/../config/subject_religion.php';
require_once __DIR__ . '/partials/result_v2_ui.php';

rv2_ensure_schema($pdo);
$is_teacher_ctx = ($result_portal_role === 'teacher');
$me_teacher_id  = $is_teacher_ctx ? (int) ($_SESSION['teacher_id'] ?? 0) : 0;

if (!function_exists('rv2_teacher_allowed_class_subjects')) {
function rv2_teacher_allowed_class_subjects(PDO $pdo, int $teacher_id): array
{
    $stmt = $pdo->prepare(
        "SELECT class_id, subject_id FROM teacher_subject_assignments WHERE employee_id = ?
         UNION
         SELECT class_id, subject_id FROM routines WHERE teacher_id = ? AND status = 'Active' AND class_id IS NOT NULL"
    );
    $stmt->execute([$teacher_id, $teacher_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
}

function rv2m($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function rv2m_num($v): string { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); }

$current_session = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$sid = $current_session ? (int) $current_session['id'] : 0;
if ($sid > 0) {
    rv2_seed_defaults($pdo, $sid);
}

$msg = $_SESSION['rv2m_msg'] ?? '';
$err = $_SESSION['rv2m_err'] ?? '';
unset($_SESSION['rv2m_msg'], $_SESSION['rv2m_err']);

$sel_class   = (int) ($_POST['class_id'] ?? $_GET['class_id'] ?? 0);
$sel_shift   = (int) ($_POST['shift_id'] ?? $_GET['shift_id'] ?? 0);
$sel_section = (int) ($_POST['section_id'] ?? $_GET['section_id'] ?? 0);
$sel_term    = (int) ($_POST['term_id'] ?? $_GET['term_id'] ?? 0);
$sel_subject = (int) ($_POST['subject_id'] ?? $_GET['subject_id'] ?? 0);
$sel_group   = (int) ($_POST['group_id'] ?? $_GET['group_id'] ?? 0);
$sel_ar_dept = trim((string) ($_POST['arabic_department'] ?? $_GET['arabic_department'] ?? ''));

$mg_groups = $sel_class > 0 ? ee_groups_of_class($pdo, $sel_class) : [];
if (!$mg_groups || !isset($mg_groups[$sel_group])) { $sel_group = 0; }

// ---------------------------------------------------------------
// POST Handler: Save Unified Marks + Auto-Sync + Inline Absent
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['save_unified_marks']) || isset($_POST['sync_auto_marks']))) {
    $redir = 'index.php?page=result_v2_marks_entry&class_id=' . $sel_class
        . '&shift_id=' . $sel_shift
        . '&section_id=' . $sel_section
        . '&term_id=' . $sel_term
        . '&subject_id=' . $sel_subject
        . ($sel_group > 0 ? '&group_id=' . $sel_group : '')
        . ($sel_ar_dept !== '' ? '&arabic_department=' . urlencode($sel_ar_dept) : '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['rv2m_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: ' . $redir);
        exit();
    }

    $t_not_assigned = false;
    if ($is_teacher_ctx) {
        $allowed = rv2_teacher_allowed_class_subjects($pdo, $me_teacher_id);
        $t_not_assigned = true;
        foreach ($allowed as $a) {
            if ((int) $a['class_id'] === $sel_class && (int) $a['subject_id'] === $sel_subject) {
                $t_not_assigned = false;
                break;
            }
        }
    }

    if (!$sel_class || !$sel_shift || !$sel_section || !$sel_term || !$sel_subject) {
        $_SESSION['rv2m_err'] = 'Class, Shift, Section, Exam Term এবং Subject সিলেক্ট করুন।';
    } elseif ($t_not_assigned) {
        $_SESSION['rv2m_err'] = 'এই Class/Subject আপনাকে এসাইন করা হয়নি।';
    } elseif (rc_is_result_locked($pdo, $sid, $sel_class, $sel_term)) {
        $_SESSION['rv2m_err'] = 'এই Class ও Term-এর রেজাল্ট Lock করা আছে, তাই মার্ক এন্ট্রি/পরিবর্তন করা যাবে না।';
    } else {
        // Resolve blueprint or legacy parts for (term, class, subject)
        $bp_st = $pdo->prepare("SELECT * FROM result_v2_blueprints WHERE session_id = ? AND term_id = ? AND class_id = ? AND status = 'Active' LIMIT 1");
        $bp_st->execute([$sid, $sel_term, $sel_class]);
        $bp = $bp_st->fetch(PDO::FETCH_ASSOC);

        $columns = []; // [part_id => ['part_id'=>, 'max_mark'=>, 'source_type'=>, 'comp_id'=>]]
        if ($bp) {
            $it_st = $pdo->prepare(
                "SELECT i.*, c.comp_key, c.label_en, c.linked_part_id, c.source_type AS comp_source_type
                 FROM result_v2_blueprint_items i
                 JOIN result_v2_components c ON c.id = i.component_id
                 WHERE i.blueprint_id = ? AND i.subject_id = ? AND i.max_mark > 0
                 ORDER BY i.sort_order ASC, i.id ASC"
            );
            $it_st->execute([(int) $bp['id'], $sel_subject]);
            foreach ($it_st->fetchAll(PDO::FETCH_ASSOC) as $it) {
                $pid = rv2_ensure_linked_part($pdo, $sid, [
                    'id' => (int) $it['component_id'],
                    'comp_key' => $it['comp_key'],
                    'label_en' => $it['label_en'],
                    'linked_part_id' => $it['linked_part_id'],
                ]);
                $columns[$pid] = [
                    'part_id'     => $pid,
                    'comp_id'     => (int) $it['component_id'],
                    'max_mark'    => (float) $it['max_mark'],
                    'source_type' => (string) $it['source_type'],
                ];
            }
        } else {
            $eas = $pdo->prepare(
                "SELECT eas.part_id, eas.full_mark_exam FROM exam_assign_subjects eas
                 JOIN exam_parts ep ON ep.id = eas.part_id
                 WHERE eas.term_id = ? AND eas.class_id = ? AND eas.subject_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0
                 ORDER BY ep.rank ASC, eas.part_id ASC"
            );
            $eas->execute([$sel_term, $sel_class, $sel_subject]);
            foreach ($eas->fetchAll(PDO::FETCH_ASSOC) as $er) {
                $pid = (int) $er['part_id'];
                $columns[$pid] = [
                    'part_id'     => $pid,
                    'comp_id'     => 0,
                    'max_mark'    => (float) $er['full_mark_exam'],
                    'source_type' => 'manual',
                ];
            }
        }

        if (!$columns) {
            $_SESSION['rv2m_err'] = 'এই Subject-এর জন্য এখনো কোনো Mark Blueprint বা Assign Exam সেট করা হয়নি।';
            header('Location: ' . $redir);
            exit();
        }

        // Scope students
        $posted_stids = array_map('intval', (array) ($_POST['student_ids'] ?? []));
        $scoped_stids = result_scope_students($pdo, $posted_stids, $sel_class, $sel_shift, $sel_section);
        $scoped_map   = array_flip($scoped_stids);

        if (isset($_POST['sync_auto_marks'])) {
            if ($bp && $scoped_stids) {
                rv2_compute_auto_marks($pdo, (int) $bp['id'], $sel_class, $sel_shift, $sel_section, $scoped_stids, [$sel_subject], true);
                $_SESSION['rv2m_msg'] = 'Source পরীক্ষা থেকে অটো মার্কস সিঙ্ক করা হয়েছে।';
            } else {
                $_SESSION['rv2m_msg'] = 'সিঙ্ক করার মতো কোনো Auto-Pull কলাম পাওয়া যায়নি।';
            }
            header('Location: ' . $redir);
            exit();
        }

        $absent_post = (array) ($_POST['absent'] ?? []);
        $marks_post  = (array) ($_POST['marks'] ?? []); // marks[student_id][part_id] = val
        $strict_gate = rc_strict_elig_att_gate($pdo);

        // Pre-check gate per part if strict gate is ON
        $part_gates = [];
        foreach (array_keys($columns) as $pid) {
            $part_gates[$pid] = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $pid, $scoped_stids, [$sel_subject]);
        }

        $upsert_att = $pdo->prepare(
            "INSERT INTO exam_attendance_subject (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status)"
        );
        $upsert_mk = $pdo->prepare(
            "INSERT INTO exam_marks (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained)"
        );

        $saved = 0;
        $bad_range = 0;
        $blocked = 0;

        $pdo->beginTransaction();
        try {
            foreach ($scoped_stids as $stid) {
                $is_abs = !empty($absent_post[$stid]);
                foreach ($columns as $pid => $col) {
                    $g_state = $part_gates[$pid]['state'][$stid][$sel_subject] ?? 'open';
                    if ($g_state === 'norel' || $g_state === 'noelig') {
                        $blocked++;
                        continue;
                    }
                    if ($strict_gate && $g_state !== 'open') {
                        $blocked++;
                        continue;
                    }

                    // Sync attendance only when strict gate is OFF (or preserve existing Present/Absent)
                    if (!$strict_gate) {
                        $upsert_att->execute([$sid, $sel_term, $pid, $sel_subject, $sel_class, $sel_shift, $sel_section, $stid, $is_abs ? 'Absent' : 'Present']);
                    }

                    if ($is_abs) {
                        $upsert_mk->execute([$sid, $sel_term, $pid, $sel_subject, $sel_class, $sel_shift, $sel_section, $stid, null]);
                        continue;
                    }

                    if ($col['source_type'] !== 'manual') {
                        // Auto-pull columns will be refreshed cleanly after loop via rv2_compute_auto_marks
                        continue;
                    }

                    $raw = trim((string) ($marks_post[$stid][$pid] ?? ''));
                    if ($raw === '') {
                        $upsert_mk->execute([$sid, $sel_term, $pid, $sel_subject, $sel_class, $sel_shift, $sel_section, $stid, null]);
                        $saved++;
                        continue;
                    }
                    if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > $col['max_mark']) {
                        $bad_range++;
                        continue;
                    }
                    $upsert_mk->execute([$sid, $sel_term, $pid, $sel_subject, $sel_class, $sel_shift, $sel_section, $stid, round((float) $raw, 2)]);
                    $saved++;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $_SESSION['rv2m_err'] = 'মার্ক সংরক্ষণে ত্রুটি হয়েছে, আবার চেষ্টা করুন।';
            header('Location: ' . $redir);
            exit();
        }

        // Persist auto-pull columns cleanly too
        if ($bp && $scoped_stids) {
            rv2_compute_auto_marks($pdo, (int) $bp['id'], $sel_class, $sel_shift, $sel_section, $scoped_stids, [$sel_subject], true);
        }

        sec_log_activity($pdo, 'Result', 'Update', "Unified Marks Entry সংরক্ষণ: Class {$sel_class}, Term {$sel_term}, Subject {$sel_subject}");
        $_SESSION['rv2m_msg'] = "সফলভাবে মার্ক সংরক্ষণ করা হয়েছে ({$saved}টি ইনপুট)।"
            . ($bad_range ? " ({$bad_range}টি সীমার বাইরে থাকায় বাদ)" : '')
            . ($blocked ? " ({$blocked}টি ঘর ব্লক ছিল)" : '');
    }

    header('Location: ' . $redir);
    exit();
}

// ---------------------------------------------------------------
// Filter Dropdown Data
// ---------------------------------------------------------------
$allowed_class_ids = [];
$allowed_subj_by_class = [];
if ($is_teacher_ctx) {
    foreach (rv2_teacher_allowed_class_subjects($pdo, $me_teacher_id) as $p) {
        $allowed_class_ids[(int) $p['class_id']] = true;
        $allowed_subj_by_class[(int) $p['class_id']][(int) $p['subject_id']] = true;
    }
}

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
if ($is_teacher_ctx) {
    $classes = array_values(array_filter($classes, static fn($c) => !empty($allowed_class_ids[(int) $c['id']])));
}

$shifts = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status='Active' ORDER BY shift_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$sections = [];
if ($sel_class > 0 && $sel_shift > 0) {
    $sec_w = ['class_id = ?', 'shift_id = ?', "status = 'Active'"];
    $sec_p = [$sel_class, $sel_shift];
    branch_apply_filter($sec_w, $sec_p);
    $st = $pdo->prepare("SELECT id, section_name FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
    $st->execute($sec_p);
    $sections = $st->fetchAll(PDO::FETCH_ASSOC);
}
if ($sel_section > 0 && !in_array($sel_section, array_map(static fn($r) => (int) $r['id'], $sections), true)) {
    $sel_section = 0;
}

$terms = [];
if ($sid > 0) {
    $st = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
    $st->execute([$sid]);
    $terms = $st->fetchAll(PDO::FETCH_ASSOC);
}

$subjects = [];
$sel_subject_row = null;
if ($sel_class > 0) {
    $st = $pdo->prepare("SELECT id, subject_name, group_id, result_block FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
    $st->execute([$sel_class]);
    $subjects = $st->fetchAll(PDO::FETCH_ASSOC);
    if ($mg_groups && $sel_group > 0) {
        $subjects = array_values(array_filter($subjects, static fn($r) => (int) ($r['group_id'] ?? 0) === 0 || (int) $r['group_id'] === $sel_group));
    }
    if ($is_teacher_ctx) {
        $subjects = array_values(array_filter($subjects, static fn($r) => !empty($allowed_subj_by_class[$sel_class][(int) $r['id']])));
    }
    foreach ($subjects as $sr) {
        if ((int) $sr['id'] === $sel_subject) { $sel_subject_row = $sr; break; }
    }
}

$ar_depts = rc_arabic_department_options();
$show_ar_filter = $sel_subject_row && ($sel_subject_row['result_block'] ?? 'main') === 'arabic';

// ---------------------------------------------------------------
// Load Grid Data when filters selected
// ---------------------------------------------------------------
$all_selected = ($sel_class > 0 && $sel_shift > 0 && $sel_section > 0 && $sel_term > 0 && $sel_subject > 0 && (!$mg_groups || $sel_group > 0));
$grid_cols = []; // [part_id => ['part_id'=>, 'label'=>, 'max_mark'=>, 'source_type'=>, 'comp_id'=>, 'source_pct'=>]]
$students  = [];
$marks_map = []; // [student_id][part_id] = float|null
$abs_map   = []; // [student_id] = bool
$auto_preview = [];
$grade_bands  = [];
$is_locked = false;
$strict_gate = rc_strict_elig_att_gate($pdo);
$gate_blocked_msg = '';

if ($all_selected) {
    $is_locked = rc_is_result_locked($pdo, $sid, $sel_class, $sel_term);

    $bp_st = $pdo->prepare("SELECT * FROM result_v2_blueprints WHERE session_id = ? AND term_id = ? AND class_id = ? AND status = 'Active' LIMIT 1");
    $bp_st->execute([$sid, $sel_term, $sel_class]);
    $bp = $bp_st->fetch(PDO::FETCH_ASSOC);

    if ($bp) {
        $it_st = $pdo->prepare(
            "SELECT i.*, c.comp_key, c.label_en, c.label_bn, c.linked_part_id
             FROM result_v2_blueprint_items i
             JOIN result_v2_components c ON c.id = i.component_id
             WHERE i.blueprint_id = ? AND i.subject_id = ? AND i.max_mark > 0
             ORDER BY i.sort_order ASC, i.id ASC"
        );
        $it_st->execute([(int) $bp['id'], $sel_subject]);
        foreach ($it_st->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $pid = rv2_ensure_linked_part($pdo, $sid, [
                'id' => (int) $it['component_id'],
                'comp_key' => $it['comp_key'],
                'label_en' => $it['label_en'],
                'linked_part_id' => $it['linked_part_id'],
            ]);
            $grid_cols[$pid] = [
                'part_id'     => $pid,
                'comp_id'     => (int) $it['component_id'],
                'label'       => $it['label_en'],
                'label_bn'    => $it['label_bn'],
                'max_mark'    => (float) $it['max_mark'],
                'source_type' => (string) $it['source_type'],
                'source_pct'  => (float) ($it['source_pct'] ?? 50),
            ];
        }
    } else {
        $eas = $pdo->prepare(
            "SELECT eas.part_id, eas.full_mark_exam, ep.part_name
             FROM exam_assign_subjects eas
             JOIN exam_parts ep ON ep.id = eas.part_id
             WHERE eas.term_id = ? AND eas.class_id = ? AND eas.subject_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0
             ORDER BY ep.rank ASC, eas.part_id ASC"
        );
        $eas->execute([$sel_term, $sel_class, $sel_subject]);
        foreach ($eas->fetchAll(PDO::FETCH_ASSOC) as $er) {
            $pid = (int) $er['part_id'];
            $grid_cols[$pid] = [
                'part_id'     => $pid,
                'comp_id'     => 0,
                'label'       => $er['part_name'],
                'label_bn'    => '',
                'max_mark'    => (float) $er['full_mark_exam'],
                'source_type' => 'manual',
                'source_pct'  => 50,
            ];
        }
    }

    $w = ['class_id = ?', 'shift_id = ?', 'section_id = ?', "status = 'Active'", 'is_current = 1'];
    $p = [$sel_class, $sel_shift, $sel_section];
    if ($mg_groups && $sel_group > 0) { $w[] = 'group_id = ?'; $p[] = $sel_group; }
    if ($show_ar_filter && $sel_ar_dept !== '') { $w[] = 'arabic_department = ?'; $p[] = $sel_ar_dept; }
    branch_apply_filter($w, $p);

    $stu_st = $pdo->prepare("SELECT id, student_id, roll_no, name_en, photo_path, arabic_department, arabic_class FROM students WHERE " . implode(' AND ', $w) . " ORDER BY (roll_no + 0) ASC, roll_no ASC");
    $stu_st->execute($p);
    $students = $stu_st->fetchAll(PDO::FETCH_ASSOC);

    if ($students && $grid_cols) {
        $stids = array_map(static fn($r) => (int) $r['id'], $students);
        $sub_rel = sr_subject_map($pdo, [$sel_subject])[$sel_subject] ?? '';
        $stu_rel = $sub_rel !== '' ? sr_student_religion($pdo, $stids) : [];
        if ($sub_rel !== '') {
            $students = array_values(array_filter($students, static fn($r) => sr_applicable($sub_rel, $stu_rel[(int) $r['id']] ?? '')));
            $stids = array_map(static fn($r) => (int) $r['id'], $students);
        }

        if ($stids) {
            $in_u = implode(',', array_fill(0, count($stids), '?'));
            $in_p = implode(',', array_fill(0, count($grid_cols), '?'));
            $pids = array_keys($grid_cols);

            $mk = $pdo->prepare("SELECT student_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND subject_id = ? AND part_id IN ($in_p) AND student_id IN ($in_u)");
            $mk->execute(array_merge([$sel_term, $sel_subject], $pids, $stids));
            foreach ($mk->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $marks_map[(int) $r['student_id']][(int) $r['part_id']] = $r['marks_obtained'];
            }

            $at = $pdo->prepare("SELECT student_id, status FROM exam_attendance_subject WHERE term_id = ? AND subject_id = ? AND part_id IN ($in_p) AND student_id IN ($in_u)");
            $at->execute(array_merge([$sel_term, $sel_subject], $pids, $stids));
            foreach ($at->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if ($r['status'] === 'Absent') {
                    $abs_map[(int) $r['student_id']] = true;
                }
            }

            if ($bp) {
                // Auto-pull preview (and auto-populate empty auto cells)
                $auto_preview = rv2_compute_auto_marks($pdo, (int) $bp['id'], $sel_class, $sel_shift, $sel_section, $stids, [$sel_subject], false);
            }

            if ($strict_gate) {
                $first_pid = $pids[0];
                $g = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $first_pid, $stids, [$sel_subject]);
                if (!$g['has_elig']) {
                    $gate_blocked_msg = 'Strict Gate চালু আছে: আগে Exam Eligibility সেভ করুন।';
                } elseif (!$g['has_att']) {
                    $gate_blocked_msg = 'Strict Gate চালু আছে: আগে Exam Attendance সেভ করুন।';
                }
            }
        }
    }

    $gst = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
    $gst->execute([$sid]);
    $grade_bands = $gst->fetchAll(PDO::FETCH_ASSOC);
}

$total_max = 0.0;
$has_auto_col = false;
foreach ($grid_cols as $gc) {
    $total_max += $gc['max_mark'];
    if ($gc['source_type'] !== 'manual') { $has_auto_col = true; }
}
?>
<?php rv2_render_top_nav('result_v2_marks_entry', $current_session['session_name'] ?? '', ['is_teacher' => $is_teacher_ctx]); ?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-pen-to-square me-2 text-success"></i>Unified Marks Entry</h5>
            <div class="text-muted small">একই স্ক্রিনে সব কম্পোনেন্ট (Written/Oral/Formative/Monthly Auto) এন্ট্রি · Enter বা ↑/↓ দিয়ে পরের শিক্ষার্থীতে যান</div>
        </div>
        <?php if (!$is_teacher_ctx): ?>
            <div class="d-flex flex-wrap gap-2">
                <a href="index.php?page=result_marks_entry_blank_sheet" class="btn btn-sm btn-outline-info text-dark fw-semibold"><i class="fa-solid fa-file-pen me-1"></i>Print Blank Marks Sheet</a>
                <a href="index.php?page=result_marks_pending" class="btn btn-sm btn-outline-warning text-dark"><i class="fa-solid fa-hourglass-half me-1"></i>Pending Status</a>
                <a href="index.php?page=result_lock_control" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-lock me-1"></i>Lock / Unlock</a>
                <a href="index.php?page=result_v2_setup&tab=blueprint" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-sliders me-1"></i>Edit Blueprint</a>
            </div>
        <?php else: ?>
            <div class="d-flex flex-wrap gap-2">
                <a href="index.php?page=result_marks_entry_blank_sheet" class="btn btn-sm btn-outline-info text-dark fw-semibold"><i class="fa-solid fa-file-pen me-1"></i>Print Blank Marks Sheet</a>
            </div>
        <?php endif; ?>
    </div>

    <div class="alert alert-light border py-2 px-3 small mb-3">
        <i class="fa-solid fa-circle-info text-primary me-1"></i>
        <strong>নম্বর ইনপুটের নিয়ম:</strong>
        (১) নিচ থেকে <b>Class, Shift, Section, Exam Term ও Subject</b> সিলেক্ট করে <b>Load Grid</b> চাপুন &rarr;
        (২) প্রতিটি শিক্ষার্থীর ঘরে নম্বর লিখুন (অনুপস্থিত হলে <b>Absent</b> টিক দিন; <i>Auto</i> কলাম স্বয়ংক্রিয়ভাবে হিসাব হবে) &rarr;
        (৩) নিচে <b>Save Unified Marks</b> বাটনে ক্লিক করুন।
    </div>

    <?php if ($msg): ?><div class="alert alert-success py-2"><?php echo rv2m($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger py-2"><?php echo rv2m($err); ?></div><?php endif; ?>

    <!-- Filter Form -->
    <form method="GET" action="index.php" class="row g-2 align-items-end mb-4 p-3 border rounded bg-light" id="rv2MarksFilter">
        <input type="hidden" name="page" value="result_v2_marks_entry">
        <div class="col-md-2">
            <label class="form-label small fw-bold">Class *</label>
            <select name="class_id" class="form-select form-select-sm" required onchange="this.form.submit()">
                <option value="">-- Class --</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $sel_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo rv2m($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold">Shift *</label>
            <select name="shift_id" class="form-select form-select-sm" required onchange="this.form.submit()">
                <option value="">-- Shift --</option>
                <?php foreach ($shifts as $sh): ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $sel_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo rv2m($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold">Section *</label>
            <select name="section_id" class="form-select form-select-sm" required>
                <option value="">-- Section --</option>
                <?php foreach ($sections as $sc): ?>
                    <option value="<?php echo (int) $sc['id']; ?>" <?php echo $sel_section === (int) $sc['id'] ? 'selected' : ''; ?>><?php echo rv2m($sc['section_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($mg_groups): ?>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Group *</label>
                <select name="group_id" class="form-select form-select-sm" required onchange="this.form.submit()">
                    <option value="">-- Group --</option>
                    <?php foreach ($mg_groups as $gid => $gn): ?>
                        <option value="<?php echo (int) $gid; ?>" <?php echo $sel_group === (int) $gid ? 'selected' : ''; ?>><?php echo rv2m($gn); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2">
            <label class="form-label small fw-bold">Exam Term *</label>
            <select name="term_id" class="form-select form-select-sm" required>
                <option value="">-- Term --</option>
                <?php foreach ($terms as $t): ?>
                    <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo rv2m($t['term_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label small fw-bold">Subject *</label>
            <select name="subject_id" class="form-select form-select-sm" required>
                <option value="">-- Subject --</option>
                <?php foreach ($subjects as $sb): ?>
                    <option value="<?php echo (int) $sb['id']; ?>" <?php echo $sel_subject === (int) $sb['id'] ? 'selected' : ''; ?>><?php echo rv2m($sb['subject_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($show_ar_filter): ?>
            <div class="col-md-2">
                <label class="form-label small fw-bold">Arabic Dept.</label>
                <select name="arabic_department" class="form-select form-select-sm">
                    <option value="">All Departments</option>
                    <?php foreach ($ar_depts as $ad): ?>
                        <option value="<?php echo rv2m($ad); ?>" <?php echo $sel_ar_dept === $ad ? 'selected' : ''; ?>><?php echo rv2m($ad); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary btn-sm w-100 fw-bold"><i class="fa-solid fa-table me-1"></i>Load Grid</button>
        </div>
    </form>

    <?php if (!$all_selected): ?>
        <div class="text-center text-muted py-5">
            উপরে থেকে <strong>Class, Shift, Section, Exam Term এবং Subject</strong> সিলেক্ট করে <strong>Load Grid</strong> চাপুন।
        </div>
    <?php elseif ($is_locked): ?>
        <div class="alert alert-danger">এই Class ও Exam Term-এর রেজাল্ট <b>Lock</b> করা আছে। এডিট করতে হলে Result Lock/Unlock পেজ থেকে Unlock করুন।</div>
    <?php elseif ($gate_blocked_msg !== ''): ?>
        <div class="alert alert-danger"><?php echo rv2m($gate_blocked_msg); ?></div>
    <?php elseif (!$grid_cols): ?>
        <div class="alert alert-warning">
            এই Subject-এর জন্য এখনো কোনো Mark Blueprint বা Full Mark সেট করা হয়নি।
            <?php if (!$is_teacher_ctx): ?>
                <a href="index.php?page=result_v2_setup&tab=blueprint&term_id=<?php echo $sel_term; ?>&class_id=<?php echo $sel_class; ?>" class="fw-bold">এখনই Blueprint সেট করুন</a>
            <?php endif; ?>
        </div>
    <?php elseif (!$students): ?>
        <div class="alert alert-info">নির্বাচিত ফিল্টারে কোনো সক্রিয় শিক্ষার্থী পাওয়া যায়নি।</div>
    <?php else: ?>
        <form method="POST" action="index.php?page=result_v2_marks_entry" id="rv2UnifiedForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
            <input type="hidden" name="shift_id" value="<?php echo $sel_shift; ?>">
            <input type="hidden" name="section_id" value="<?php echo $sel_section; ?>">
            <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
            <input type="hidden" name="subject_id" value="<?php echo $sel_subject; ?>">
            <input type="hidden" name="group_id" value="<?php echo $sel_group; ?>">
            <input type="hidden" name="arabic_department" value="<?php echo rv2m($sel_ar_dept); ?>">

            <div class="d-flex flex-wrap justify-content-between align-items-center mb-2 gap-2">
                <div class="small text-muted">
                    Total Students: <strong><?php echo count($students); ?></strong>
                    &nbsp;|&nbsp; Subject Full Mark: <strong><?php echo rv2m_num($total_max); ?></strong>
                    <span id="rv2DirtyBadge" class="badge bg-warning text-dark ms-2 d-none">Unsaved Changes</span>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <input type="search" id="rv2StuSearch" class="form-control form-control-sm" style="width:200px;" placeholder="Roll বা নাম খুঁজুন...">
                    <?php if ($has_auto_col): ?>
                        <button type="submit" name="sync_auto_marks" class="btn btn-sm btn-outline-info text-dark fw-bold">
                            <i class="fa-solid fa-rotate me-1"></i>Sync Auto-Pull Marks Now
                        </button>
                    <?php endif; ?>
                </div>
            </div>

            <div class="rv2-grid-wrap">
                <table class="table table-bordered table-hover align-middle mb-0" id="rv2EntryTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:45px;">Sl</th>
                            <th style="width:70px;">Roll</th>
                            <th>Student Name</th>
                            <th style="width:70px;" class="text-center">Absent</th>
                            <?php foreach ($grid_cols as $pid => $gc): ?>
                                <th class="text-center" style="min-width:125px;">
                                    <?php echo rv2m($gc['label']); ?>
                                    <div class="small text-primary">(Max: <?php echo rv2m_num($gc['max_mark']); ?>)</div>
                                    <?php if ($gc['source_type'] !== 'manual'): ?>
                                        <span class="badge bg-info text-dark">Auto <?php echo rv2m_num($gc['source_pct']); ?>%</span>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                            <th class="text-center" style="width:85px;">Total<br><span class="small text-muted">(<?php echo rv2m_num($total_max); ?>)</span></th>
                            <th class="text-center" style="width:70px;">Grade</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $sl = 1; foreach ($students as $stu):
                            $stid = (int) $stu['id'];
                            $is_abs = !empty($abs_map[$stid]);
                            $row_tot = 0.0;
                            $has_any = false;
                        ?>
                            <tr data-stid="<?php echo $stid; ?>" class="<?php echo $is_abs ? 'table-danger' : ''; ?>">
                                <td>
                                    <?php echo $sl++; ?>
                                    <input type="hidden" name="student_ids[]" value="<?php echo $stid; ?>">
                                </td>
                                <td class="fw-bold"><?php echo rv2m($stu['roll_no']); ?></td>
                                <td>
                                    <div class="fw-bold"><?php echo rv2m($stu['name_en']); ?></div>
                                    <div class="small text-muted">
                                        <?php echo rv2m($stu['student_id']); ?>
                                        <?php if (!empty($stu['arabic_department'])): ?> · <span class="badge bg-light text-dark border"><?php echo rv2m($stu['arabic_department']); ?></span><?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input rv2-absent-cb" name="absent[<?php echo $stid; ?>]" value="1" <?php echo $is_abs ? 'checked' : ''; ?>>
                                </td>
                                <?php foreach ($grid_cols as $pid => $gc):
                                    $cid = (int) $gc['comp_id'];
                                    $saved_val = $marks_map[$stid][$pid] ?? null;
                                    $is_auto = ($gc['source_type'] !== 'manual');
                                    $auto_info = ($is_auto && $cid > 0) ? ($auto_preview[$stid][$sel_subject][$cid] ?? null) : null;
                                    $disp_val = $is_auto && $auto_info && $auto_info['value'] !== null ? $auto_info['value'] : $saved_val;
                                    if (!$is_abs && $disp_val !== null && $disp_val !== '') {
                                        $row_tot += (float) $disp_val;
                                        $has_any = true;
                                    }
                                ?>
                                    <td>
                                        <?php if ($is_auto): ?>
                                            <input type="number" step="0.01" readonly
                                                   class="form-control form-control-sm text-end bg-light rv2-mark-inp"
                                                   value="<?php echo $disp_val !== null ? rv2m(rv2m_num($disp_val)) : ''; ?>"
                                                   placeholder="Auto"
                                                   title="<?php echo ($auto_info && $auto_info['source_raw'] !== null) ? 'Source raw: ' . rv2m_num($auto_info['source_raw']) : 'Auto-pulled from source exam'; ?>">
                                        <?php else: ?>
                                            <input type="number" step="0.01" min="0" max="<?php echo rv2m($gc['max_mark']); ?>"
                                                   name="marks[<?php echo $stid; ?>][<?php echo $pid; ?>]"
                                                   class="form-control form-control-sm text-end rv2-mark-inp"
                                                   value="<?php echo $saved_val !== null ? rv2m(rv2m_num($saved_val)) : ''; ?>"
                                                   <?php echo $is_abs ? 'disabled' : ''; ?>
                                                   placeholder="0">
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center fw-bold rv2-row-tot"><?php echo $is_abs ? '<span class="badge bg-danger">AB</span>' : ($has_any ? rv2m_num($row_tot) : '—'); ?></td>
                                <td class="text-center fw-bold rv2-row-grade">
                                    <?php
                                    if ($is_abs) {
                                        echo '<span class="text-danger">F</span>';
                                    } elseif ($has_any && $total_max > 0 && $grade_bands) {
                                        $pct = ($row_tot / $total_max) * 100.0;
                                        $mb = rc_match_grade_band($pct, $grade_bands);
                                        echo rv2m($mb ? $mb['grade_letter'] : '-');
                                    } else {
                                        echo '—';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="rv2-sticky-save d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                <div class="small text-muted">
                    <i class="fa-regular fa-keyboard me-1"></i> টিপস: <strong>Enter</strong> বা <strong>↓ / ↑</strong> চেপে দ্রুত নিচের শিক্ষার্থীর ঘরে যান।
                </div>
                <button type="submit" name="save_unified_marks" class="btn btn-primary px-5 fw-bold">
                    <i class="fa-solid fa-floppy-disk me-1"></i>Save Unified Marks
                </button>
            </div>
        </form>

        <script>
        (function() {
            var totalMax = <?php echo json_encode((float) $total_max); ?>;
            var bands = <?php echo json_encode(array_map(static fn($b) => ['gl' => $b['grade_letter'], 'from' => (float) $b['mark_from'], 'to' => (float) $b['mark_to']], $grade_bands)); ?>;
            var dirtyBadge = document.getElementById('rv2DirtyBadge');
            function markDirty() { if (dirtyBadge) dirtyBadge.classList.remove('d-none'); }
            function findGrade(pct) {
                for (var i = 0; i < bands.length; i++) {
                    if (pct >= bands[i].from && pct <= bands[i].to) return bands[i].gl;
                }
                var r = Math.round(pct);
                for (var j = 0; j < bands.length; j++) {
                    if (r >= bands[j].from && r <= bands[j].to) return bands[j].gl;
                }
                return '-';
            }
            function updateRow(tr) {
                var cb = tr.querySelector('.rv2-absent-cb');
                var totCell = tr.querySelector('.rv2-row-tot');
                var grCell  = tr.querySelector('.rv2-row-grade');
                var inps = tr.querySelectorAll('.rv2-mark-inp');
                if (cb && cb.checked) {
                    tr.classList.add('table-danger');
                    inps.forEach(function(i) { if (!i.readOnly) i.disabled = true; });
                    totCell.innerHTML = '<span class="badge bg-danger">AB</span>';
                    grCell.innerHTML = '<span class="text-danger">F</span>';
                    return;
                }
                tr.classList.remove('table-danger');
                var sum = 0, any = false;
                inps.forEach(function(i) {
                    if (!i.readOnly) i.disabled = false;
                    var v = i.value.trim();
                    if (v !== '' && !isNaN(v)) { sum += parseFloat(v); any = true; }
                });
                totCell.textContent = any ? (Math.round(sum * 100) / 100) : '—';
                grCell.textContent = (any && totalMax > 0 && bands.length) ? findGrade((sum / totalMax) * 100) : '—';
            }
            var rows = Array.prototype.slice.call(document.querySelectorAll('#rv2EntryTable tbody tr'));
            rows.forEach(function(tr, rIdx) {
                var cb = tr.querySelector('.rv2-absent-cb');
                if (cb) cb.addEventListener('change', function() { updateRow(tr); markDirty(); });
                var colInps = Array.prototype.slice.call(tr.querySelectorAll('.rv2-mark-inp'));
                colInps.forEach(function(inp, cIdx) {
                    if (inp.readOnly) return;
                    inp.addEventListener('input', function() { updateRow(tr); markDirty(); });
                    inp.addEventListener('keydown', function(e) {
                        if (e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                            e.preventDefault();
                            var step = (e.key === 'ArrowUp') ? -1 : 1;
                            for (var nr = rIdx + step; nr >= 0 && nr < rows.length; nr += step) {
                                if (rows[nr].style.display === 'none') continue;
                                var target = rows[nr].querySelectorAll('.rv2-mark-inp')[cIdx];
                                if (target && !target.disabled && !target.readOnly) { target.focus(); target.select(); break; }
                            }
                        }
                    });
                });
            });
            var searchInp = document.getElementById('rv2StuSearch');
            if (searchInp) {
                searchInp.addEventListener('input', function() {
                    var q = searchInp.value.toLowerCase().trim();
                    rows.forEach(function(tr) {
                        var txt = (tr.textContent || '').toLowerCase();
                        tr.style.display = (!q || txt.indexOf(q) !== -1) ? '' : 'none';
                    });
                });
            }
        })();
        </script>
    <?php endif; ?>
</div>
