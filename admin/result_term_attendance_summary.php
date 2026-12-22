<?php
// admin/result_term_attendance_summary.php - Result Module > Marks Entry > Term Attendance Summary
// Class + Shift + Section + Exam Term অনুযায়ী শিক্ষার্থীদের Term-ভিত্তিক উপস্থিতির সারসংক্ষেপ
// (Total Working Days, Total Present, Total Absent, Attendance %) এন্ট্রি ও সংরক্ষণ।
// Report Card / Tabulation / Student Portal / Mobile API তে exam_term_attendance_summary-কে
// student_daily_attendance-এর চেয়ে অগ্রাধিকার দেওয়া হয়।

if (!defined('TAS_LIB_ONLY') && !isset($pdo)) {
    http_response_code(403);
    exit('Forbidden');
}

if (!function_exists('rc_ensure_working_days_table') || !function_exists('rc_ensure_term_attendance_summary_table') || !function_exists('rc_get_working_days_for_class_term')) {
    require_once __DIR__ . '/../config/report_card_helpers.php';
}
require_once __DIR__ . '/../config/branch_scope.php';
require_once __DIR__ . '/../config/result_scope.php';

if (!function_exists('tas_h')) {
    function tas_h($val): string
    {
        return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('tas_render_grid')) {
    function tas_render_grid(PDO $pdo, int $class_id, int $shift_id, int $section_id, int $term_id, bool $can_write = true): void
    {
        if (!function_exists('rc_ensure_working_days_table') || !function_exists('rc_ensure_term_attendance_summary_table') || !function_exists('rc_get_working_days_for_class_term')) {
            require_once __DIR__ . '/../config/report_card_helpers.php';
        }
        rc_ensure_working_days_table($pdo);
        rc_ensure_term_attendance_summary_table($pdo);

        if ($class_id <= 0 || $shift_id <= 0 || $section_id <= 0 || $term_id <= 0) {
            echo '<div class="text-center text-muted py-4">উপরে Class, Shift, Section এবং Exam Term সিলেক্ট করুন — তাহলে শিক্ষার্থীদের Term Attendance Summary তালিকা এখানে দেখাবে।</div>';
            return;
        }

        $term_chk = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE id = ? AND status = 'Active' LIMIT 1");
        $term_chk->execute([$term_id]);
        $term_row = $term_chk->fetch(PDO::FETCH_ASSOC);
        if (!$term_row) {
            echo '<div class="alert alert-warning text-center py-3 mb-0">নির্বাচিত Exam Term পাওয়া যায়নি বা নিষ্ক্রিয়।</div>';
            return;
        }

        $where  = ['class_id = ?', 'shift_id = ?', 'section_id = ?', "status = 'Active'", 'is_current = 1'];
        $params = [$class_id, $shift_id, $section_id];
        branch_apply_filter($where, $params);
        $stu_stmt = $pdo->prepare(
            "SELECT id, student_id, roll_no, name_en
             FROM students
             WHERE " . implode(' AND ', $where) . "
             ORDER BY (roll_no + 0) ASC, roll_no ASC, name_en ASC"
        );
        $stu_stmt->execute($params);
        $students = $stu_stmt->fetchAll(PDO::FETCH_ASSOC);

        if (!$students) {
            echo '<div class="text-center text-muted py-4">এই Class/Shift/Section-এ কোনো Active Student পাওয়া যায়নি।</div>';
            return;
        }

        $stids = array_map(static fn($r) => (int) $r['id'], $students);
        $in_ph = implode(',', array_fill(0, count($stids), '?'));

        $saved_map = [];
        $sum_stmt = $pdo->prepare(
            "SELECT student_id, working_days, present_days, absent_days
             FROM exam_term_attendance_summary
             WHERE term_id = ? AND student_id IN ($in_ph)"
        );
        $sum_stmt->execute(array_merge([$term_id], $stids));
        foreach ($sum_stmt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $saved_map[(int) $sr['student_id']] = $sr;
        }

        $ewd_val = rc_get_working_days_for_class_term($pdo, $term_id, $class_id);
        $top_wd  = '';
        if ($ewd_val !== null) {
            $top_wd = (string) $ewd_val;
        } else {
            $max_saved_wd = 0;
            foreach ($saved_map as $sr) {
                $w = (int) ($sr['working_days'] ?? 0);
                if ($w > $max_saved_wd) {
                    $max_saved_wd = $w;
                }
            }
            if ($max_saved_wd > 0) {
                $top_wd = (string) $max_saved_wd;
            }
        }
        $wd_num = ($top_wd !== '' && (int) $top_wd > 0) ? (int) $top_wd : 0;

        $daily_map     = [];
        $missing_stids = array_values(array_filter($stids, static fn($id) => !isset($saved_map[$id])));
        if ($missing_stids) {
            try {
                $in_m = implode(',', array_fill(0, count($missing_stids), '?'));
                $dq   = $pdo->prepare(
                    "SELECT student_id, status, COUNT(*) AS cnt
                     FROM student_daily_attendance
                     WHERE student_id IN ($in_m)
                     GROUP BY student_id, status"
                );
                $dq->execute($missing_stids);
                foreach ($dq->fetchAll(PDO::FETCH_ASSOC) as $dr) {
                    $sid_d = (int) $dr['student_id'];
                    $st_d  = (string) ($dr['status'] ?? '');
                    $cnt_d = (int) ($dr['cnt'] ?? 0);
                    if (!isset($daily_map[$sid_d])) {
                        $daily_map[$sid_d] = ['present' => 0, 'absent' => 0];
                    }
                    if ($st_d === 'Present' || $st_d === 'Late') {
                        $daily_map[$sid_d]['present'] += $cnt_d;
                    } elseif ($st_d === 'Absent') {
                        $daily_map[$sid_d]['absent'] += $cnt_d;
                    }
                }
            } catch (Throwable $e) {
                $daily_map = [];
            }
        }
        ?>
        <?php if (!$can_write): ?>
            <div class="alert alert-info py-2 small">
                <i class="fa-solid fa-eye me-1"></i> Read-only mode: আপনার শুধু দেখার অনুমতি আছে, পরিবর্তন/সেভ করার অনুমতি নেই।
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php?page=result_term_attendance_summary" id="tasGridForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="class_id" value="<?php echo $class_id; ?>">
            <input type="hidden" name="shift_id" value="<?php echo $shift_id; ?>">
            <input type="hidden" name="section_id" value="<?php echo $section_id; ?>">
            <input type="hidden" name="term_id" value="<?php echo $term_id; ?>">

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 p-3 mb-3 rounded border bg-light">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <label for="tas_working_days" class="fw-bold mb-0 text-dark">Total Working Days <span class="text-danger">*</span></label>
                    <input type="number" name="working_days" id="tas_working_days" class="form-control form-control-sm fw-bold text-center"
                           style="width:120px;" min="0" step="1" placeholder="e.g. 97"
                           value="<?php echo tas_h($top_wd); ?>" <?php echo $can_write ? '' : 'readonly'; ?>>
                    <span class="badge <?php echo $ewd_val !== null ? 'bg-primary bg-opacity-10 text-primary border border-primary-subtle' : 'bg-secondary bg-opacity-10 text-secondary border'; ?>">
                        <?php echo $ewd_val !== null ? 'Synced with Working Days' : 'Not set in Working Days yet'; ?>
                    </span>
                </div>
                <div class="small text-muted">
                    সেভ করলে <strong>Working Days</strong>-এও আপডেট হবে। খালি ঘর সেভ করলে পুরনো সারাংশ মুছে যাবে।
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle m-0" id="tasTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:55px;" class="text-center">SL</th>
                            <th style="width:85px;" class="text-center">Roll No</th>
                            <th style="width:130px;">Student ID</th>
                            <th>Student Name</th>
                            <th style="width:140px;" class="text-center">Total Present</th>
                            <th style="width:140px;" class="text-center">Total Absent</th>
                            <th style="width:120px;" class="text-center">Attendance %</th>
                            <th style="width:105px;" class="text-center">Source</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $srl = 1;
                        foreach ($students as $stu):
                            $stid = (int) $stu['id'];
                            $p_val = '';
                            $a_val = '';
                            $pct_text = '—';
                            $source_label = '—';
                            $source_cls = 'bg-secondary bg-opacity-25 text-dark';

                            if (isset($saved_map[$stid])) {
                                $srow = $saved_map[$stid];
                                $p_int = max(0, (int) $srow['present_days']);
                                $a_int = max(0, (int) $srow['absent_days']);
                                $p_val = (string) $p_int;
                                $a_val = (string) $a_int;
                                $row_wd = $wd_num > 0 ? $wd_num : max(0, (int) $srow['working_days']);
                                $pct_text = $row_wd > 0 ? (round(($p_int / $row_wd) * 100) . '%') : '—';
                                $source_label = 'Saved';
                                $source_cls = 'bg-success';
                            } elseif (isset($daily_map[$stid]) && ($daily_map[$stid]['present'] + $daily_map[$stid]['absent']) > 0) {
                                $dp = (int) $daily_map[$stid]['present'];
                                $da = (int) $daily_map[$stid]['absent'];
                                $p_val = (string) $dp;
                                $a_val = (string) ($da > 0 ? $da : ($wd_num > 0 ? max(0, $wd_num - $dp) : 0));
                                $pct_text = $wd_num > 0 ? (round(($dp / $wd_num) * 100) . '%') : '—';
                                $source_label = 'Daily';
                                $source_cls = 'bg-info text-dark';
                            }
                        ?>
                            <tr>
                                <td class="text-center"><?php echo $srl++; ?></td>
                                <td class="text-center fw-semibold"><?php echo tas_h($stu['roll_no']); ?></td>
                                <td class="text-primary fw-semibold"><?php echo tas_h($stu['student_id']); ?></td>
                                <td class="fw-semibold"><?php echo tas_h($stu['name_en']); ?></td>
                                <td>
                                    <input type="number" min="0" step="1"
                                           name="present[<?php echo $stid; ?>]"
                                           class="form-control form-control-sm text-end tas-present"
                                           value="<?php echo tas_h($p_val); ?>"
                                           placeholder="—" <?php echo $can_write ? '' : 'readonly'; ?>>
                                </td>
                                <td>
                                    <input type="number" min="0" step="1"
                                           name="absent[<?php echo $stid; ?>]"
                                           class="form-control form-control-sm text-end tas-absent"
                                           data-manual="0"
                                           value="<?php echo tas_h($a_val); ?>"
                                           placeholder="—" <?php echo $can_write ? '' : 'readonly'; ?>>
                                </td>
                                <td class="text-center fw-bold tas-pct"><?php echo tas_h($pct_text); ?></td>
                                <td class="text-center">
                                    <span class="badge <?php echo $source_cls; ?>"><?php echo tas_h($source_label); ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
                <span class="text-muted small">মোট শিক্ষার্থী: <strong><?php echo count($students); ?></strong> জন · Total Present ঘরে Enter চাপলে পরের সারিতে যাবে।</span>
                <?php if ($can_write): ?>
                    <button type="submit" name="save_term_attendance" value="1" id="tas_save_btn" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Attendance Summary
                    </button>
                <?php else: ?>
                    <button type="button" class="btn btn-secondary px-4 fw-bold" disabled title="Read-only mode">
                        <i class="fa-solid fa-lock me-1"></i> Save Disabled (Read-Only)
                    </button>
                <?php endif; ?>
            </div>
        </form>
        <?php
    }
}

if (defined('TAS_LIB_ONLY')) {
    return;
}

if (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'result_term_attendance_summary')) {
    echo '<div class="alert alert-danger m-3">এই পেজ দেখার অনুমতি নেই।</div>';
    return;
}

$can_write = (function_exists('perm_can_add') && function_exists('perm_can_edit'))
    ? (perm_can_add($pdo, 'result_term_attendance_summary') || perm_can_edit($pdo, 'result_term_attendance_summary'))
    : true;

$tas_err = $_SESSION['tas_err'] ?? '';
$tas_msg = $_SESSION['tas_msg'] ?? '';
unset($_SESSION['tas_err'], $_SESSION['tas_msg']);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS exam_terms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        term_name VARCHAR(100) NOT NULL,
        rank INT NOT NULL DEFAULT 1,
        is_final_term TINYINT(1) NOT NULL DEFAULT 0,
        is_aggregated_result TINYINT(1) NOT NULL DEFAULT 0,
        admit_card_with_routine TINYINT(1) NOT NULL DEFAULT 0,
        admit_card_with_instruction TINYINT(1) NOT NULL DEFAULT 0,
        exam_routine_with_instruction TINYINT(1) NOT NULL DEFAULT 0,
        website_result_publish TINYINT(1) NOT NULL DEFAULT 0,
        status VARCHAR(20) NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        KEY idx_session (session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

rc_ensure_working_days_table($pdo);
rc_ensure_term_attendance_summary_table($pdo);

$current_session    = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;

// -----------------------------------------------------------
// POST Handler - Term Attendance Summary Save + Working Days Sync
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_term_attendance'])) {
    $class_id   = (int) ($_POST['class_id'] ?? 0);
    $shift_id   = (int) ($_POST['shift_id'] ?? 0);
    $section_id = (int) ($_POST['section_id'] ?? 0);
    $term_id    = (int) ($_POST['term_id'] ?? 0);

    $redirect_url = 'index.php?page=result_term_attendance_summary'
        . '&class_id=' . $class_id
        . '&shift_id=' . $shift_id
        . '&section_id=' . $section_id
        . '&term_id=' . $term_id;

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tas_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: ' . $redirect_url);
        exit();
    }

    if (!$can_write) {
        $_SESSION['tas_err'] = 'আপনার এই পেজে সেভ বা পরিবর্তনের অনুমতি নেই।';
        header('Location: ' . $redirect_url);
        exit();
    }

    if ($class_id <= 0 || $shift_id <= 0 || $section_id <= 0 || $term_id <= 0) {
        $_SESSION['tas_err'] = 'Class, Shift, Section এবং Exam Term সিলেক্ট করুন।';
        header('Location: ' . $redirect_url);
        exit();
    }

    $term_stmt = $pdo->prepare("SELECT id, session_id FROM exam_terms WHERE id = ? AND status = 'Active' LIMIT 1");
    $term_stmt->execute([$term_id]);
    $term_row = $term_stmt->fetch(PDO::FETCH_ASSOC);
    if (!$term_row) {
        $_SESSION['tas_err'] = 'অবৈধ বা নিষ্ক্রিয় Exam Term সিলেক্ট করা হয়েছে।';
        header('Location: ' . $redirect_url);
        exit();
    }
    $term_session_id = (int) $term_row['session_id'];

    $present_post   = (array) ($_POST['present'] ?? []);
    $absent_post    = (array) ($_POST['absent'] ?? []);
    $all_posted_ids = array_unique(array_merge(array_keys($present_post), array_keys($absent_post)));
    $scoped_stids   = result_scope_students($pdo, $all_posted_ids, $class_id, $shift_id, $section_id);

    $raw_wd = trim((string) ($_POST['working_days'] ?? ''));

    $has_non_empty_row = false;
    foreach ($scoped_stids as $stid) {
        $rp = trim((string) ($present_post[$stid] ?? ''));
        $ra = trim((string) ($absent_post[$stid] ?? ''));
        if ($rp !== '' || $ra !== '') {
            $has_non_empty_row = true;
            break;
        }
    }

    if ($raw_wd === '' && $has_non_empty_row) {
        $_SESSION['tas_err'] = 'উপস্থিতি সেভ করতে হলে Total Working Days অবশ্যই দিতে হবে।';
        header('Location: ' . $redirect_url);
        exit();
    }

    if ($raw_wd !== '' && !preg_match('/^\d+$/', $raw_wd)) {
        $_SESSION['tas_err'] = 'Total Working Days অবশ্যই ০ বা ধনাত্মক পূর্ণ সংখ্যা হতে হবে।';
        header('Location: ' . $redirect_url);
        exit();
    }

    $working_days = ($raw_wd !== '') ? (int) $raw_wd : 0;

    $saved   = 0;
    $cleared = 0;
    $bad     = 0;

    $pdo->beginTransaction();
    try {
        if ($raw_wd !== '') {
            $ewd_stmt = $pdo->prepare(
                "INSERT INTO exam_working_days (session_id, term_id, class_id, start_date, end_date, total_working_days, status)
                 VALUES (?, ?, ?, NULL, NULL, ?, 'Active')
                 ON DUPLICATE KEY UPDATE
                    session_id = VALUES(session_id),
                    total_working_days = VALUES(total_working_days),
                    status = 'Active'"
            );
            $ewd_stmt->execute([$term_session_id, $term_id, $class_id, $working_days]);
        }

        $del_stmt = $pdo->prepare("DELETE FROM exam_term_attendance_summary WHERE term_id = ? AND student_id = ?");
        $ups_stmt = $pdo->prepare(
            "INSERT INTO exam_term_attendance_summary
                (session_id, term_id, class_id, shift_id, section_id, student_id, working_days, present_days, absent_days)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                session_id = VALUES(session_id),
                class_id = VALUES(class_id),
                shift_id = VALUES(shift_id),
                section_id = VALUES(section_id),
                working_days = VALUES(working_days),
                present_days = VALUES(present_days),
                absent_days = VALUES(absent_days)"
        );

        foreach ($scoped_stids as $stid) {
            $raw_p = trim((string) ($present_post[$stid] ?? ''));
            $raw_a = trim((string) ($absent_post[$stid] ?? ''));

            if ($raw_p === '' && $raw_a === '') {
                $del_stmt->execute([$term_id, $stid]);
                $cleared++;
                continue;
            }
            if ($raw_p === '' && $raw_a !== '') {
                $bad++;
                continue;
            }
            if (!preg_match('/^\d+$/', $raw_p)) {
                $bad++;
                continue;
            }
            $p_days = (int) $raw_p;
            if ($raw_a !== '') {
                if (!preg_match('/^\d+$/', $raw_a)) {
                    $bad++;
                    continue;
                }
                $a_days = (int) $raw_a;
            } else {
                $a_days = max(0, $working_days - $p_days);
            }

            $ups_stmt->execute([
                $term_session_id,
                $term_id,
                $class_id,
                $shift_id,
                $section_id,
                $stid,
                $working_days,
                $p_days,
                $a_days,
            ]);
            $saved++;
        }

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['tas_err'] = 'Term Attendance Summary সংরক্ষণে ত্রুটি হয়েছে, আবার চেষ্টা করুন।';
        header('Location: ' . $redirect_url);
        exit();
    }

    if (function_exists('sec_log_activity')) {
        $wd_note = $raw_wd !== '' ? "Working Days: {$working_days}" : 'Working Days: unchanged';
        sec_log_activity($pdo, 'Result', 'Update', "Class {$class_id}, Shift {$shift_id}, Section {$section_id}, Term {$term_id}: Term Attendance Summary ({$saved} saved, {$cleared} cleared, {$wd_note})");
    }

    if ($saved === 0 && $cleared === 0 && $bad > 0) {
        $_SESSION['tas_err'] = "সঠিক সংখ্যা না থাকায় {$bad} জন শিক্ষার্থীর তথ্য সেভ হয়নি।";
    } else {
        $parts = [];
        if ($saved > 0) {
            $parts[] = "{$saved} জন শিক্ষার্থীর Term Attendance Summary সেভ হয়েছে";
        }
        if ($cleared > 0) {
            $parts[] = "{$cleared} জনের খালি সারি ক্লিয়ার করা হয়েছে";
        }
        if ($raw_wd !== '' && $saved === 0 && $cleared === 0) {
            $parts[] = "Total Working Days ({$working_days} দিন) সেভ হয়েছে";
        }
        if (!$parts) {
            $parts[] = 'কোনো পরিবর্তন হয়নি';
        }
        $_SESSION['tas_msg'] = implode(', ', $parts) . '।'
            . ($bad > 0 ? " ({$bad} টি অবৈধ সারি বাদ দেওয়া হয়েছে।)" : '');
    }

    header('Location: ' . $redirect_url);
    exit();
}

// -----------------------------------------------------------
// Filter dropdown ডাটা
// -----------------------------------------------------------
$sel_class   = (int) ($_GET['class_id'] ?? 0);
$sel_shift   = (int) ($_GET['shift_id'] ?? 0);
$sel_section = (int) ($_GET['section_id'] ?? 0);
$sel_term    = (int) ($_GET['term_id'] ?? 0);

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$shifts  = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status='Active' ORDER BY shift_name ASC")->fetchAll();

$sections = [];
if ($sel_class > 0 && $sel_shift > 0) {
    $sec_w = ['class_id = ?', 'shift_id = ?', "status = 'Active'"];
    $sec_p = [$sel_class, $sel_shift];
    branch_apply_filter($sec_w, $sec_p);
    $sec_stmt = $pdo->prepare("SELECT id, section_name FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
    $sec_stmt->execute($sec_p);
    $sections = $sec_stmt->fetchAll();
}
if ($sel_section > 0 && !in_array($sel_section, array_map(static fn($r) => (int) $r['id'], $sections), true)) {
    $sel_section = 0;
}

$terms_stmt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
$terms_stmt->execute([$current_session_id]);
$terms = $terms_stmt->fetchAll();
if ($sel_term > 0 && !in_array($sel_term, array_map(static fn($r) => (int) $r['id'], $terms), true)) {
    $sel_term = 0;
}

$all_selected = ($sel_class > 0 && $sel_shift > 0 && $sel_section > 0 && $sel_term > 0);
?>

<style>
.tas-present, .tas-absent { width: 115px; margin: 0 auto; }
</style>

<div class="card-custom">
    <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
        <div>
            <h5 class="mb-0 fw-bold text-dark"><i class="fa-solid fa-calendar-check text-primary me-2"></i>Term Attendance Summary</h5>
            <small class="text-muted">টার্ম অনুযায়ী প্রতি শিক্ষার্থীর মোট উপস্থিতি ও অনুপস্থিতি (Report Card ও Result-এ সরাসরি ব্যবহৃত হয়)</small>
        </div>
    </div>

    <?php if ($tas_msg): ?><div class="alert alert-success py-2"><?php echo tas_h($tas_msg); ?></div><?php endif; ?>
    <?php if ($tas_err): ?><div class="alert alert-danger py-2"><?php echo tas_h($tas_err); ?></div><?php endif; ?>

    <form method="GET" action="index.php" id="tasFilterForm">
        <input type="hidden" name="page" value="result_term_attendance_summary">

        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-bold mb-1">Class <span class="text-danger">*</span></label>
                <select name="class_id" id="tas_class" class="form-select">
                    <option value="0">-- Select --</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $sel_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo tas_h($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-bold mb-1">Shift <span class="text-danger">*</span></label>
                <select name="shift_id" id="tas_shift" class="form-select">
                    <option value="0">-- Select --</option>
                    <?php foreach ($shifts as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $sel_shift === (int) $s['id'] ? 'selected' : ''; ?>><?php echo tas_h($s['shift_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-3">
                <label class="form-label fw-bold mb-1">Section <span class="text-danger">*</span></label>
                <select name="section_id" id="tas_section" class="form-select">
                    <option value="0">-- Select --</option>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $sel_section === (int) $s['id'] ? 'selected' : ''; ?>><?php echo tas_h($s['section_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="tas_section_hint" class="text-danger small" <?php echo ($sel_class > 0 && $sel_shift > 0) ? 'style="display:none;"' : ''; ?>>আগে Class ও Shift সিলেক্ট করুন</div>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-bold mb-1">Exam Term <span class="text-danger">*</span></label>
                <select name="term_id" id="tas_term" class="form-select">
                    <option value="0">-- Select --</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo tas_h($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-2 text-end">
                <button type="submit" class="btn btn-primary w-100 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">Submit</button>
            </div>
        </div>
    </form>
</div>

<div class="card-custom mt-3">
    <div class="d-flex align-items-center gap-2 mb-3">
        <i class="fa-solid fa-users text-primary"></i>
        <h6 class="mb-0">Students Term Attendance Summary</h6>
    </div>

    <div id="tas_result_wrap">
        <?php tas_render_grid($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $can_write); ?>
    </div>
</div>

<script>
(function () {
    var elClass   = document.getElementById('tas_class');
    var elShift   = document.getElementById('tas_shift');
    var elSection = document.getElementById('tas_section');
    var elTerm    = document.getElementById('tas_term');
    var elHint    = document.getElementById('tas_section_hint');
    var elWrap    = document.getElementById('tas_result_wrap');

    function tasAjaxUrl(action, extra) {
        var p = new URLSearchParams(extra || {});
        return 'ajax/result_term_attendance_summary_ajax.php?action=' + encodeURIComponent(action) + '&' + p.toString();
    }

    function clearTable() {
        elWrap.innerHTML = '<div class="text-center text-muted py-4">উপরে Class, Shift, Section এবং Exam Term সিলেক্ট করুন — তাহলে শিক্ষার্থীদের Term Attendance Summary তালিকা এখানে দেখাবে।</div>';
    }

    function loadSections() {
        var classId = elClass.value, shiftId = elShift.value;
        elSection.innerHTML = '<option value="0">-- Select --</option>';
        try { elSection.dispatchEvent(new CustomEvent('ss:refresh', { bubbles: true })); } catch (e) {}
        clearTable();

        if (!classId || classId === '0' || !shiftId || shiftId === '0') {
            if (elHint) elHint.style.display = '';
            return;
        }
        if (elHint) elHint.style.display = 'none';

        fetch(tasAjaxUrl('sections', { class_id: classId, shift_id: shiftId }))
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (!data.success) return;
                (data.sections || []).forEach(function (s) {
                    var opt = document.createElement('option');
                    opt.value = s.id;
                    opt.textContent = s.name;
                    elSection.appendChild(opt);
                });
                try { elSection.dispatchEvent(new CustomEvent('ss:refresh', { bubbles: true })); } catch (e) {}
            })
            .catch(function () {});
    }

    function loadTable() {
        var classId = elClass.value, shiftId = elShift.value, sectionId = elSection.value, termId = elTerm.value;
        if (!classId || classId === '0' || !shiftId || shiftId === '0' || !sectionId || sectionId === '0' || !termId || termId === '0') {
            clearTable();
            return;
        }

        elWrap.innerHTML = '<div class="text-center text-muted py-4"><i class="fa-solid fa-spinner fa-spin me-2"></i>লোড হচ্ছে...</div>';
        fetch(tasAjaxUrl('table', { class_id: classId, shift_id: shiftId, section_id: sectionId, term_id: termId }))
            .then(function (r) { return r.text(); })
            .then(function (html) { elWrap.innerHTML = html; })
            .catch(function () {
                elWrap.innerHTML = '<div class="text-center text-danger py-4">ডাটা লোড করতে সমস্যা হয়েছে, আবার চেষ্টা করুন।</div>';
            });
    }

    function getWorkingDays() {
        var wdEl = document.getElementById('tas_working_days');
        if (!wdEl) return null;
        var raw = String(wdEl.value || '').trim();
        if (!/^\d+$/.test(raw)) return null;
        return parseInt(raw, 10);
    }

    function recalcRow(tr, wd) {
        var pInp  = tr.querySelector('.tas-present');
        var aInp  = tr.querySelector('.tas-absent');
        var pctEl = tr.querySelector('.tas-pct');
        if (!pInp || !aInp || !pctEl) return;

        var pRaw = String(pInp.value || '').trim();
        if (pRaw === '') {
            if (aInp.dataset.manual !== '1') {
                aInp.value = '';
            }
            pctEl.textContent = '—';
            return;
        }

        if (!/^\d+$/.test(pRaw)) {
            pctEl.textContent = '—';
            return;
        }

        var p = parseInt(pRaw, 10);
        if (aInp.dataset.manual !== '1') {
            var wdNum = wd !== null ? wd : 0;
            aInp.value = String(Math.max(0, wdNum - p));
        }
        pctEl.textContent = (wd !== null && wd > 0) ? (Math.round((p / wd) * 100) + '%') : '—';
    }

    elClass.addEventListener('change', loadSections);
    elShift.addEventListener('change', loadSections);
    elSection.addEventListener('change', loadTable);
    elTerm.addEventListener('change', loadTable);

    elWrap.addEventListener('input', function (e) {
        var t = e.target;
        if (!t) return;
        if (t.id === 'tas_working_days') {
            var wd = getWorkingDays();
            elWrap.querySelectorAll('#tasTable tbody tr').forEach(function (tr) {
                recalcRow(tr, wd);
            });
        } else if (t.classList && t.classList.contains('tas-present')) {
            var tr = t.closest('tr');
            if (tr) recalcRow(tr, getWorkingDays());
        } else if (t.classList && t.classList.contains('tas-absent')) {
            t.dataset.manual = String(t.value || '').trim() === '' ? '0' : '1';
        }
    });

    elWrap.addEventListener('keydown', function (e) {
        var t = e.target;
        if (e.key === 'Enter' && t && t.classList && t.classList.contains('tas-present')) {
            e.preventDefault();
            var list = Array.prototype.slice.call(elWrap.querySelectorAll('#tasTable .tas-present'));
            var idx  = list.indexOf(t);
            if (idx > -1 && idx + 1 < list.length) {
                list[idx + 1].focus();
                list[idx + 1].select();
            } else {
                var saveBtn = elWrap.querySelector('button[name="save_term_attendance"]');
                if (saveBtn && !saveBtn.disabled) {
                    saveBtn.focus();
                }
            }
        }
    });

    elWrap.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.id !== 'tasGridForm') return;

        var wdEl  = form.querySelector('#tas_working_days');
        var wdRaw = wdEl ? String(wdEl.value || '').trim() : '';
        var rows  = Array.prototype.slice.call(form.querySelectorAll('#tasTable tbody tr'));
        var hasAnyRow = false;

        for (var i = 0; i < rows.length; i++) {
            var pInp = rows[i].querySelector('.tas-present');
            var aInp = rows[i].querySelector('.tas-absent');
            var pRaw = pInp ? String(pInp.value || '').trim() : '';
            var aRaw = aInp ? String(aInp.value || '').trim() : '';

            if (pRaw !== '' || aRaw !== '') {
                hasAnyRow = true;
            }
            if (pRaw === '' && aRaw !== '') {
                e.preventDefault();
                alert('Total Absent দেওয়া থাকলে Total Present-ও দিতে হবে।');
                if (pInp) pInp.focus();
                return;
            }
            if (pRaw !== '' && !/^\d+$/.test(pRaw)) {
                e.preventDefault();
                alert('Total Present অবশ্যই ০ বা ধনাত্মক পূর্ণ সংখ্যা হতে হবে।');
                if (pInp) pInp.focus();
                return;
            }
            if (aRaw !== '' && !/^\d+$/.test(aRaw)) {
                e.preventDefault();
                alert('Total Absent অবশ্যই ০ বা ধনাত্মক পূর্ণ সংখ্যা হতে হবে।');
                if (aInp) aInp.focus();
                return;
            }
        }

        if (wdRaw === '' && hasAnyRow) {
            e.preventDefault();
            alert('উপস্থিতি সেভ করতে হলে Total Working Days অবশ্যই দিতে হবে।');
            if (wdEl) wdEl.focus();
            return;
        }
        if (wdRaw !== '' && !/^\d+$/.test(wdRaw)) {
            e.preventDefault();
            alert('Total Working Days অবশ্যই ০ বা ধনাত্মক পূর্ণ সংখ্যা হতে হবে।');
            if (wdEl) wdEl.focus();
        }
    });
})();
</script>
