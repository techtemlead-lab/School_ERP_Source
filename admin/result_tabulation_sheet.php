<?php
// admin/result_tabulation_sheet.php - Result Module > Result Reports > Tabulation Sheet
// Class/Term (+ ঐচ্ছিক Session/Group/Shift/Section/Part) সিলেক্ট করলে পুরো ক্লাসের সব শিক্ষার্থীর সব Subject-এর
// মার্ক একটা বড় টেবিলে (রোল অনুযায়ী) দেখায় — সাথে প্রতি Subject-এর Full/Pass Mark, প্রতিটা Subject-এর
// Grade Letter, Total, %, GPA, Grade, Result (Pass/Fail) ও Merit Position। নিচে প্রতি Subject-এর Highest মার্ক,
// Pass/Fail সংখ্যা এবং স্বাক্ষরের ঘর থাকে; A4 Landscape-এ প্রিন্ট হয়।
// হিসাব Students Report Card-এর সাথে হুবহু এক — config/report_card_helpers.php এর শেয়ার্ড ফাংশন দিয়ে
// (Part সিলেক্ট না করলে Term-এর সব Part যোগ হয়ে Combined রেজাল্ট)।

require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/class_scope_filter.php';
require_once __DIR__ . '/../config/result_separate_groups_helper.php';
rc_ensure_arabic_student_columns($pdo);
rsg_ensure_schema($pdo);

// exam_attendance_subject টেবিল এখনো তৈরি না হয়ে থাকলে যেন পেজ ক্র্যাশ না করে
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS exam_attendance_subject (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        term_id INT NOT NULL,
        part_id INT NOT NULL,
        subject_id INT NOT NULL,
        class_id INT NOT NULL,
        shift_id INT NOT NULL,
        section_id INT NOT NULL,
        student_id INT NOT NULL,
        status ENUM('Present','Absent') NOT NULL DEFAULT 'Absent',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_att (term_id, part_id, subject_id, student_id),
        KEY idx_lookup (class_id, shift_id, section_id, term_id, part_id, subject_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

function tsv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
function ts_num($n): string {
    $n = (float) $n;
    return floor($n) == $n ? number_format($n, 0) : number_format($n, 2);
}

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;

$institute = $pdo->query("SELECT institute_name, logo_path, phone_number FROM institute_settings WHERE id = 1")->fetch();
$ts_bid = branch_current_id();
if ($ts_bid !== null) {
    $bs = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bs->execute([$ts_bid]);
    $branch = $bs->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$addr_line = $branch ? trim(($branch['address'] ?? '') . (!empty($branch['city']) ? ', ' . $branch['city'] : '') . (!empty($branch['zip_code']) ? '-' . $branch['zip_code'] : '')) : '';
$inst_display_name = ($branch['branch_name'] ?? null) ?: ($institute['institute_name'] ?? '');
$inst_phone = $branch['phone'] ?? ($institute['phone_number'] ?? '');

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY shift_name ASC")->fetchAll();
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE status = 'Active' ORDER BY section_name ASC")->fetchAll();
$groups   = $pdo->query("SELECT id, group_name, class_id FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();
$all_terms = $pdo->query("SELECT id, session_id, term_name FROM exam_terms WHERE status = 'Active' ORDER BY rank ASC")->fetchAll();
$all_parts = $pdo->query("SELECT id, session_id, part_name FROM exam_parts WHERE status = 'Active' ORDER BY rank ASC")->fetchAll();
$terms = array_values(array_filter($all_terms, fn($t) => (int) $t['session_id'] === $current_session_id));
$parts = array_values(array_filter($all_parts, fn($p) => (int) $p['session_id'] === $current_session_id));


// Class Teacher স্কোপ (Teacher Portal > My Class): শুধু নিজের Class/Section, শুধু Publish হওয়া Term
if (function_exists('ct_scope_active') && ct_scope_active()) {
    $classes  = ct_scope_filter_classes($classes);
    $sections = ct_scope_filter_sections($sections);
    $terms    = ct_scope_published_terms($pdo, $terms);
    ct_scope_sanitize_get(array_map(fn($t) => (int) $t['id'], $terms));
}

// part_id => part_name (Rank অনুযায়ী অর্ডার) — সাবজেক্টের Part সাব-কলাম হেডার বানাতে লাগবে
$part_name_map = [];
foreach ($parts as $p) { $part_name_map[(int) $p['id']] = $p['part_name']; }

// একটা সাবজেক্টের Part গুলোকে Exam Parts পেজের Rank অনুযায়ী সাজানো ক্রমে ফেরত দেয়
// ($def['parts'] key = part_id, কিন্তু rc_get_subject_defs() এটা part_id ASC ক্রমে জমা করে —
// সেটা সবসময় Rank ক্রম নাও হতে পারে, তাই এখানে $parts (Rank-ordered) অনুযায়ী re-sort করা হলো)
function ts_ordered_part_ids(array $def_parts, array $parts_rank_order): array
{
    foreach (array_keys($def_parts) as $k) {
        if ((int) $k < 0) {
            return array_keys($def_parts);
        }
    }
    $rank_pos = [];
    foreach ($parts_rank_order as $i => $p) { $rank_pos[(int) $p['id']] = $i; }
    $ids = array_keys($def_parts);
    usort($ids, fn($a, $b) => ($rank_pos[$a] ?? 999) <=> ($rank_pos[$b] ?? 999));
    return $ids;
}

// -----------------------------------------------------------
// ফিল্টার (GET)
// -----------------------------------------------------------
$searched     = isset($_GET['search_result']);
$f_session_id = (int) ($_GET['session_id'] ?? $current_session_id);
$f_class_id   = (int) ($_GET['class_id'] ?? 0);
$f_group_id   = (int) ($_GET['group_id'] ?? 0);
if ($f_class_id > 0 && !csf_class_has_group($pdo, $f_class_id)) { $f_group_id = 0; }
$f_shift_id   = (int) ($_GET['shift_id'] ?? 0);
$f_section_id = (int) ($_GET['section_id'] ?? 0);
$f_term_id    = (int) ($_GET['term_id'] ?? 0);
$f_part_id    = (int) ($_GET['part_id'] ?? 0);
$show_merit   = $searched ? isset($_GET['show_merit']) : true;
$f_layout     = in_array(($_GET['layout'] ?? 'detailed'), ['detailed', 'compact_rotated', 'custom_columns'], true) ? (string) ($_GET['layout'] ?? 'detailed') : 'detailed';
$ts_arabic_modes = rsg_picker_options($pdo, $f_session_id ?: $current_session_id, $f_class_id, true, [
    'separate'    => 'মূল রেজাল্ট (আরবি আলাদা)',
    'merged'      => 'আরবি সহ (একসাথে)',
    'arabic_only' => 'শুধু আরবি রেজাল্ট (Arabic Result)',
]);
$arabic_mode    = array_key_exists($_GET['arabic_mode'] ?? '', $ts_arabic_modes) ? (string) $_GET['arabic_mode'] : 'separate';
$ts_custom_grp_id = rsg_parse_group_id($arabic_mode);
$ts_custom_grp = $ts_custom_grp_id > 0 ? rsg_find_group($pdo, $ts_custom_grp_id) : null;
$ts_custom_grp_name = $ts_custom_grp ? (string) $ts_custom_grp['group_name'] : '';
$f_arabic_dept  = trim((string) ($_GET['arabic_department'] ?? ''));
$f_arabic_class = trim((string) ($_GET['arabic_class'] ?? ''));
$arabic_dept_options = rc_arabic_department_options();
$arabic_class_options = [];
try {
    $arabic_class_options = $pdo->query("SELECT DISTINCT TRIM(arabic_class) FROM students WHERE arabic_class IS NOT NULL AND TRIM(arabic_class) != '' ORDER BY arabic_class ASC")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

// Custom Selectable Columns catalog for Tabulation Sheet
$ts_rc_avail = rc_available_result_columns($pdo, $f_session_id ?: $current_session_id, $f_class_id, $f_term_id);
$ts_avail_cols = [];
foreach ($ts_rc_avail as $tk => $tmeta) {
    if ($tmeta['group'] === 'component') {
        $ts_avail_cols[$tk] = $tmeta['label'];
    }
}
$ts_avail_cols['subj_total']     = 'Subject Total';
$ts_avail_cols['subj_gp']        = 'Subject GP';
$ts_avail_cols['subj_grade']     = 'Subject Grade';
$ts_avail_cols['overall_total']  = 'Total';
$ts_avail_cols['overall_pct']    = '%';
$ts_avail_cols['overall_gpa']    = 'GPA';
$ts_avail_cols['overall_grade']  = 'Grade';
$ts_avail_cols['overall_result'] = 'Result';
$ts_avail_cols['overall_merit']  = 'Merit';

$ts_default_cols = ['formative', 'written', 'oral', 'monthly', 'subj_total', 'subj_gp', 'subj_grade', 'overall_total', 'overall_pct', 'overall_gpa', 'overall_grade', 'overall_result', 'overall_merit'];
$ts_selected_cols = $ts_default_cols;
if (isset($_GET['ts_cols_present']) || (isset($_GET['ts_cols']) && is_array($_GET['ts_cols']))) {
    $picked = [];
    foreach ((array) ($_GET['ts_cols'] ?? []) as $tck) {
        $tck = trim((string) $tck);
        if ($tck !== '' && isset($ts_avail_cols[$tck]) && !in_array($tck, $picked, true)) {
            $picked[] = $tck;
        }
    }
    $ts_selected_cols = $picked ?: ['subj_total', 'overall_total', 'overall_gpa', 'overall_grade', 'overall_result'];
}
$ts_comp_keys = [];
$ts_subj_cols = [];
$ts_overall_cols = [];
$ts_overall_key_set = ['overall_total', 'overall_pct', 'overall_gpa', 'overall_grade', 'overall_result', 'overall_merit'];
foreach ($ts_selected_cols as $tck) {
    if (in_array($tck, $ts_overall_key_set, true)) {
        $ts_overall_cols[] = $tck;
    } else {
        $ts_subj_cols[] = $tck;
        if (!in_array($tck, ['subj_total', 'subj_gp', 'subj_grade'], true)) {
            $ts_comp_keys[] = $tck;
        }
    }
}
if (!$ts_subj_cols) {
    $ts_subj_cols = ['subj_total'];
}
if ($f_session_id > 0 && $f_session_id !== $current_session_id) {
    $terms = array_values(array_filter($all_terms, fn($t) => (int) $t['session_id'] === $f_session_id));
    $parts = array_values(array_filter($all_parts, fn($p) => (int) $p['session_id'] === $f_session_id));
    if (function_exists('ct_scope_active') && ct_scope_active()) {
        $terms = ct_scope_published_terms($pdo, $terms);
    }
}

$class_name = $medium_name = $shift_name = $section_name = $group_name = $term_name = $part_name = $sheet_session_name = '';
$defs = [];
$rows = [];
$subj_stats = [];
$total_pass = 0; $total_fail = 0;
$no_subjects_assigned = false;

if ($searched && $f_class_id && $f_term_id) {
    $one = function (string $sql, int $id) use ($pdo) { $s = $pdo->prepare($sql); $s->execute([$id]); return $s->fetchColumn() ?: ''; };
    $class_name   = $one("SELECT class_name FROM academic_classes WHERE id = ?", $f_class_id);
    try {
        $medium_name = $one("SELECT COALESCE(am.medium_name, '') FROM academic_classes ac LEFT JOIN academic_mediums am ON am.id = ac.medium_id WHERE ac.id = ?", $f_class_id);
    } catch (Throwable $e) {
        $medium_name = '';
    }
    $shift_name   = $f_shift_id ? $one("SELECT shift_name FROM academic_shifts WHERE id = ?", $f_shift_id) : '';
    $section_name = $f_section_id ? $one("SELECT section_name FROM academic_sections WHERE id = ?", $f_section_id) : '';
    $group_name   = $f_group_id ? $one("SELECT group_name FROM academic_groups WHERE id = ?", $f_group_id) : '';
    $term_name    = $one("SELECT term_name FROM exam_terms WHERE id = ?", $f_term_id);
    $part_name    = $f_part_id ? $one("SELECT part_name FROM exam_parts WHERE id = ?", $f_part_id) : '';
    $sheet_session_name = $one("SELECT session_name FROM academic_sessions WHERE id = ?", $f_session_id) ?: date('Y');

    $defs_orig_all = rc_get_subject_defs($pdo, $f_class_id, $f_term_id, $f_part_id, $f_group_id);
    [$main_orig, $ar_orig] = rc_split_defs($defs_orig_all);
    $defs_orig = $ts_custom_grp !== null ? rsg_filter_defs($defs_orig_all, $ts_custom_grp) : (($arabic_mode === 'arabic_only') ? $ar_orig : (($arabic_mode === 'merged') ? $defs_orig_all : $main_orig));
    $defs = $defs_orig;
    $subject_ids = array_keys($defs_orig);
    $all_subject_ids = array_keys($defs_orig_all);

    $gs = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
    $gs->execute([$f_session_id]);
    $grade_bands = $gs->fetchAll();

    if (!$subject_ids) {
        $no_subjects_assigned = true;
    } else {
        $where = [rc_student_active_or_promoted_sql('s'), 's.session_id = ?', 's.class_id = ?'];
        $params = [$f_session_id, $f_class_id];
        if ($f_shift_id)   { $where[] = 's.shift_id = ?';   $params[] = $f_shift_id; }
        if ($f_section_id) { $where[] = 's.section_id = ?'; $params[] = $f_section_id; }
        if ($f_group_id)   { $where[] = 's.group_id = ?';   $params[] = $f_group_id; }
        if ($arabic_mode === 'arabic_only') {
            if ($f_arabic_dept !== '')  { $where[] = 's.arabic_department = ?'; $params[] = $f_arabic_dept; }
            if ($f_arabic_class !== '') { $where[] = 's.arabic_class = ?';      $params[] = $f_arabic_class; }
        }
        branch_apply_filter($where, $params, 's.branch_id');
        if (function_exists('ct_scope_active') && ct_scope_active()) { ct_scope_apply_where($where, 's'); }
        $st = $pdo->prepare(
            "SELECT s.id, s.student_id, s.roll_no, s.name_en,
                    COALESCE(NULLIF(TRIM(s.arabic_department), ''), '') AS arabic_department,
                    COALESCE(NULLIF(TRIM(s.arabic_class), ''), '') AS arabic_class
             FROM students s WHERE " . implode(' AND ', $where) . "
             ORDER BY (s.roll_no + 0) ASC, s.roll_no ASC, s.name_en ASC"
        );
        $st->execute($params);
        $students = $st->fetchAll();

        if ($students) {
            $stu_ids = array_column($students, 'id');
            $in_subj = implode(',', array_fill(0, count($all_subject_ids), '?'));
            $in_stu  = implode(',', array_fill(0, count($stu_ids), '?'));

            $mk_sql = "SELECT student_id, subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND subject_id IN ($in_subj) AND student_id IN ($in_stu)";
            $mk_params = array_merge([$f_term_id], $all_subject_ids, $stu_ids);
            if ($f_part_id) { $mk_sql .= " AND part_id = ?"; $mk_params[] = $f_part_id; }
            $mk = $pdo->prepare($mk_sql); $mk->execute($mk_params);
            $marks_all = [];
            foreach ($mk->fetchAll() as $r) { $marks_all[$r['student_id']][$r['subject_id']][$r['part_id']] = $r['marks_obtained']; }

            $at_sql = "SELECT student_id, subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND subject_id IN ($in_subj) AND student_id IN ($in_stu)";
            $at_params = array_merge([$f_term_id], $all_subject_ids, $stu_ids);
            if ($f_part_id) { $at_sql .= " AND part_id = ?"; $at_params[] = $f_part_id; }
            $at = $pdo->prepare($at_sql); $at->execute($at_params);
            $att_all = [];
            foreach ($at->fetchAll() as $r) { $att_all[$r['student_id']][$r['subject_id']][$r['part_id']] = $r['status']; }

            foreach ($subject_ids as $sid) { $subj_stats[$sid] = ['highest' => null, 'pass' => 0, 'fail' => 0]; }

            $marks_orig = $marks_all;
            $att_orig   = $att_all;
            if ($f_layout === 'custom_columns') {
                $ts_subj_cols = rc_filter_visible_result_columns($pdo, (int) $f_class_id, (int) $f_term_id, $defs_orig, $ts_subj_cols);
                $ts_comp_keys = array_values(array_filter($ts_subj_cols, static fn($k) => !in_array($k, ['subj_total', 'subj_gp', 'subj_grade'], true)));
            }
            $ts_prep = rc_apply_term_monthly_and_composition(
                $pdo,
                (int) $f_class_id,
                (int) $f_term_id,
                (int) $f_part_id,
                $defs_orig_all,
                $marks_orig,
                $att_orig,
                array_map('intval', $stu_ids)
            );
            $defs_comp_all  = $ts_prep['defs'];
            $marks_all      = $ts_prep['marks'];
            $att_all        = $ts_prep['att'];
            $rc_comp        = $ts_prep['comp'];
            $comp_marks_all = $rc_comp ? $marks_all : [];
            [$main_comp, $ar_comp] = rc_split_defs($defs_comp_all);
            $defs = $ts_custom_grp !== null ? rsg_filter_defs($defs_comp_all, $ts_custom_grp) : (($arabic_mode === 'arabic_only') ? $ar_comp : (($arabic_mode === 'merged') ? $defs_comp_all : $main_comp));
            foreach (($ts_prep['part_labels'] ?? []) as $lk => $ll) {
                $part_name_map[(int) $lk] = (string) $ll;
            }
            $subterm_monthly_all = ($f_layout === 'custom_columns' && $f_part_id === 0)
                ? rc_load_subterm_monthly_marks($pdo, (int) $f_term_id, (int) $f_class_id, array_map('intval', $stu_ids))
                : [];
            $ts_col_full = [];

            foreach ($students as $stu) {
                $sid_stu = (int) $stu['id'];
                if ($arabic_mode === 'arabic_only' || $ts_custom_grp !== null) {
                    $res = rc_student_result($defs, $marks_all[$sid_stu] ?? [], $att_all[$sid_stu] ?? [], $grade_bands, rc_excluded_subjects($pdo, $defs, (int) $f_term_id, $sid_stu));
                } else {
                    $res = rc_student_result_mode($defs_comp_all, $marks_all[$sid_stu] ?? [], $att_all[$sid_stu] ?? [], $grade_bands, $arabic_mode, rc_excluded_subjects($pdo, $defs_comp_all, (int) $f_term_id, $sid_stu));
                }

                // rc_student_result সাবজেক্ট-রো $defs এর ক্রমেই দেয় — subject_id দিয়ে ম্যাপ করা হলো
                $by_subj = [];
                $tie_subj_marks = [];
                $sr_map = array_column($res['subject_rows'], null, 'subject_id');
                foreach ($defs as $subj_id => $def) {
                    $sr = $sr_map[$subj_id] ?? null;
                    if ($sr === null) { // এই শিক্ষার্থীর Group-এর নয় / Not Eligible — হিসাবে ধরা হবে না
                        $by_subj[$subj_id] = ['sl' => 0, 'subject_id' => (int) $subj_id, 'name' => $def['name'], 'gl' => '-', 'gp' => 0.00, 'fail' => false, 'absent' => false, 'obtained' => 0.0, 'full' => 0.0, 'optional' => false, 'not_taken' => true, 'opt_gp_add' => 0.0];
                        continue;
                    }
                    $absent = false;
                    foreach ((array) ($att_all[$sid_stu][$subj_id] ?? []) as $ast) { if ($ast === 'Absent') { $absent = true; } }
                    $sr['absent'] = $absent;
                    $by_subj[$subj_id] = $sr;
                    $tie_subj_marks[$subj_id] = (float) ($sr['obtained'] ?? 0);

                    if (!$absent) {
                        if ($subj_stats[$subj_id]['highest'] === null || $sr['obtained'] > $subj_stats[$subj_id]['highest']) {
                            $subj_stats[$subj_id]['highest'] = $sr['obtained'];
                        }
                    }
                    if ($sr['fail']) { $subj_stats[$subj_id]['fail']++; } else { $subj_stats[$subj_id]['pass']++; }
                }
                if (!empty($res['arabic']['rows'])) {
                    foreach ($res['arabic']['rows'] as $ar_sr) {
                        if (empty($ar_sr['not_taken'])) {
                            $tie_subj_marks[(int) $ar_sr['subject_id']] = (float) ($ar_sr['obtained'] ?? 0);
                        }
                    }
                }

                if ($res['overall_fail']) { $total_fail++; } else { $total_pass++; }

                $comp_cells = [];
                if ($f_layout === 'custom_columns' && $ts_comp_keys) {
                    $resolved = rc_resolve_subject_component_cells(
                        $pdo,
                        $f_session_id,
                        $f_class_id,
                        $f_term_id,
                        $defs_orig,
                        $marks_orig[$sid_stu] ?? [],
                        $att_orig[$sid_stu] ?? [],
                        $rc_comp,
                        $comp_marks_all[$sid_stu] ?? [],
                        $subterm_monthly_all[$sid_stu] ?? [],
                        $ts_comp_keys
                    );
                    $comp_cells = $resolved['cells'];
                    if (!$ts_col_full) {
                        $ts_col_full = $resolved['col_full'];
                    }
                }

                $rows[] = [
                    'id' => $sid_stu, 'roll_no' => $stu['roll_no'], 'name' => $stu['name_en'], 'student_code' => $stu['student_id'],
                    'arabic_department' => $stu['arabic_department'] ?? '', 'arabic_class' => $stu['arabic_class'] ?? '',
                    'subjects' => $by_subj, 'tie_subject_marks' => $tie_subj_marks,
                    'total' => $res['obtained_total'], 'full_total' => $res['full_total'],
                    'pct' => $res['percentage'], 'gpa' => $res['overall_gpa'], 'gl' => $res['overall_gl'],
                    'fail' => $res['overall_fail'], 'fail_count' => $res['fail_subject_count'], 'merit' => '-',
                    // প্রতি Subject-এর প্রতিটা Part-এর আলাদা মার্ক/Absent — টেবুলেশন শীটে Part ভাঙা কলাম দেখানোর জন্য
                    'part_marks'  => $marks_all[$sid_stu] ?? [],
                    'part_absent' => array_map(
                        fn($by_part) => array_map(fn($st) => $st === 'Absent', $by_part),
                        $att_all[$sid_stu] ?? []
                    ),
                    'comp_cells' => $comp_cells,
                ];
            }

            // Merit: GPA -> Total -> Class-Specific Tie-Breakers (Report Card ও Merit List-এর সাথে হুবহু এক)
            if ($show_merit) {
                $passed = array_values(array_filter($rows, fn($r) => !$r['fail']));
                if ($arabic_mode === 'arabic_only') {
                    $ar_buckets = [];
                    foreach ($passed as $p) {
                        $bkey = (($p['arabic_class'] ?? '') !== '' ? $p['arabic_class'] : 'ALL') . '|' . (($p['arabic_department'] ?? '') !== '' ? $p['arabic_department'] : 'ALL');
                        $ar_buckets[$bkey][] = ['id' => $p['id'], 'gpa' => (float) $p['gpa'], 'total' => (float) $p['total'], 'subject_marks' => $p['tie_subject_marks']];
                    }
                    $merit_map = [];
                    foreach ($ar_buckets as $bucket_students) {
                        $merit_map += rc_build_merit_map($pdo, $bucket_students, $f_session_id, $f_class_id);
                    }
                } else {
                    $students_for_merit = [];
                    foreach ($passed as $p) {
                        $students_for_merit[] = ['id' => $p['id'], 'gpa' => (float) $p['gpa'], 'total' => (float) $p['total'], 'subject_marks' => $p['tie_subject_marks']];
                    }
                    $merit_map = rc_build_merit_map($pdo, $students_for_merit, $f_session_id, $f_class_id);
                }
                foreach ($rows as &$r) { if (isset($merit_map[$r['id']])) { $r['merit'] = $merit_map[$r['id']]; } }
                unset($r);
            }
        }
    }
}

$total_students = count($rows);
$pass_pct = $total_students > 0 ? round(($total_pass / $total_students) * 100) : 0;
$fail_pct = $total_students > 0 ? round(($total_fail / $total_students) * 100) : 0;
?>
<style>
    @media print {
        @page { size: A4 landscape; margin: 8mm 8mm 14mm 8mm; }
        html, body { background: #fff !important; }
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, .alert, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { box-shadow: none !important; border: none !important; padding: 0 0 14mm 0 !important; margin: 0 !important; }
        .table-responsive { overflow: visible !important; }
        .ts-table { width: 100% !important; font-size: 9px !important; }
        .ts-table th, .ts-table td { padding: 2px 3px !important; }
        .ts-table thead { display: table-header-group; }
        .ts-table tr { page-break-inside: avoid; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
    .ts-header { text-align: center; margin-bottom: 10px; }
    .ts-header h4 { font-weight: bold; color: #1e3a8a; margin-bottom: 4px; }
    .ts-header .addr, .ts-header .phone { color: #444; font-size: 13px; margin-bottom: 2px; }
    .ts-header .meta1 { font-size: 15px; font-weight: 600; margin: 4px 0 2px; }
    .ts-header .meta2 { font-size: 13px; color: #444; margin-bottom: 6px; }
    .ts-header .stats { font-size: 14px; margin-bottom: 8px; }
    .ts-header .stats .pass { color: #16a34a; font-weight: 600; }
    .ts-header .stats .fail { color: #dc2626; font-weight: 600; }
    .ts-badge { display: inline-block; font-weight: bold; font-size: 14px; border: 1.5px solid #333; border-radius: 3px; padding: 4px 18px; margin-bottom: 10px; }
    .ts-table th, .ts-table td { white-space: nowrap; font-size: 12px; text-align: center; vertical-align: middle; }
    .ts-table td.ts-left, .ts-table th.ts-left { text-align: left; }
    .ts-table .ts-sub-th { white-space: normal; min-width: 62px; }
    .ts-table .ts-mini { display: block; font-size: 10px; color: #64748b; font-weight: 400; }
    .ts-mark-pass { color: #1e40af; font-weight: 600; }
    .ts-mark-fail { color: #dc2626; font-weight: 700; }
    .ts-res-pass { color: #16a34a; font-weight: 700; }
    .ts-res-fail { color: #dc2626; font-weight: 700; }
    .ts-sign { display: flex; justify-content: space-around; margin-top: 14px; font-size: 13px; break-inside: avoid; page-break-inside: avoid; }
    .ts-sign div { margin-top: 56px; border-top: 1px solid #333; padding-top: 4px; min-width: 150px; text-align: center; }

    /* Compact Rotated (Class Wise Result) */
    .ts-compact-top { display: flex; align-items: center; justify-content: center; gap: 12px; margin-bottom: 6px; text-align: center; }
    .ts-compact-top img { max-height: 54px; width: auto; }
    .ts-compact-meta { width: 100%; border-collapse: collapse; margin: 6px 0 8px; font-size: 12px; }
    .ts-compact-meta td { border: 1px solid #cbd5e1; padding: 4px 8px; background: #f8fafc; }
    .ts-compact-meta .lbl { font-weight: 700; color: #334155; }
    .ts-compact-table th, .ts-compact-table td { font-size: 11px; padding: 4px 4px; text-align: center; vertical-align: middle; border: 1px solid #94a3b8; }
    .ts-compact-table td.ts-left, .ts-compact-table th.ts-left { text-align: left; white-space: nowrap; }
    .ts-rot-th { height: 118px; vertical-align: bottom !important; padding: 6px 3px !important; min-width: 34px; max-width: 44px; background: #f1f5f9 !important; }
    .ts-rot-inner { writing-mode: vertical-rl; transform: rotate(180deg); white-space: nowrap; display: inline-block; font-weight: 700; font-size: 11px; line-height: 1.15; text-align: left; max-height: 106px; overflow: hidden; text-overflow: ellipsis; }
    .ts-rot-full { display: block; font-size: 9px; color: #64748b; font-weight: 500; margin-top: 2px; }
    @media print {
        .ts-compact-table th, .ts-compact-table td { font-size: 9.5px !important; padding: 2px 3px !important; }
        .ts-rot-th { height: 96px !important; }
        .ts-rot-inner { font-size: 9.5px !important; max-height: 86px !important; }
    }
</style>

<div class="card-custom no-print ts-filter-card">
    <form method="GET" action="index.php" id="tsFilterForm">
        <input type="hidden" name="page" value="result_tabulation_sheet">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-bold">Session <span class="text-danger">*</span></label>
                <select name="session_id" class="form-select">
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session_id === (int) $s['id'] ? 'selected' : ''; ?>><?php echo tsv($s['session_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Class <span class="text-danger">*</span></label>
                <select name="class_id" id="tsClass" class="form-select" required onchange="tsFilterDependents()">
                    <option value="">Select Class</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class_id === (int) $c['id'] ? 'selected' : ''; ?>><?php echo tsv($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Term <span class="text-danger">*</span></label>
                <select name="term_id" class="form-select" required>
                    <option value="">Select Term</option>
                    <?php $term_src = (function_exists('ct_scope_active') && ct_scope_active()) ? $terms : $all_terms;
                    foreach ($term_src as $t): $t_sid = (int) ($t['session_id'] ?? $f_session_id); ?>
                        <option value="<?php echo (int) $t['id']; ?>" data-session="<?php echo $t_sid; ?>" <?php echo $f_term_id === (int) $t['id'] ? 'selected' : ''; ?> <?php echo ($f_session_id > 0 && $t_sid !== $f_session_id) ? 'hidden' : ''; ?>><?php echo tsv($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Part</label>
                <select name="part_id" class="form-select" data-assigned-only="1">
                    <option value="0">All Parts (Combined)</option>
                    <?php foreach ($all_parts as $p): $p_sid = (int) $p['session_id']; ?>
                        <option value="<?php echo (int) $p['id']; ?>" data-session="<?php echo $p_sid; ?>" <?php echo $f_part_id === (int) $p['id'] ? 'selected' : ''; ?> <?php echo ($f_session_id > 0 && $p_sid !== $f_session_id) ? 'hidden' : ''; ?>><?php echo tsv($p['part_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Shift</label>
                <select name="shift_id" id="tsShift" class="form-select" onchange="tsFilterDependents()">
                    <option value="0">All Shifts</option>
                    <?php foreach ($shifts as $sh): ?>
                        <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift_id === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo tsv($sh['shift_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Section</label>
                <select name="section_id" id="tsSection" class="form-select">
                    <option value="0">All Sections</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" <?php echo $f_section_id === (int) $sec['id'] ? 'selected' : ''; ?>><?php echo tsv($sec['section_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Group</label>
                <select name="group_id" id="tsGroup" class="form-select">
                    <option value="0">All Groups</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?php echo (int) $g['id']; ?>" data-class="<?php echo (int) $g['class_id']; ?>" <?php echo $f_group_id === (int) $g['id'] ? 'selected' : ''; ?>><?php echo tsv($g['group_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Layout</label>
                <select name="layout" id="tsLayoutSel" class="form-select" onchange="document.getElementById('tsFilterColsBox').style.display=this.value==='custom_columns'?'':'none'">
                    <option value="detailed" <?php echo $f_layout === 'detailed' ? 'selected' : ''; ?>>Detailed Sheet</option>
                    <option value="compact_rotated" <?php echo $f_layout === 'compact_rotated' ? 'selected' : ''; ?>>Class Wise Result (Compact Rotated)</option>
                    <option value="custom_columns" <?php echo $f_layout === 'custom_columns' ? 'selected' : ''; ?>>Custom Selectable Columns</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Arabic Mode</label>
                <select name="arabic_mode" id="tsArabicMode" class="form-select" onchange="tsToggleArabicFilters()">
                    <?php foreach ($ts_arabic_modes as $am_k => $am_l): ?>
                        <option value="<?php echo tsv($am_k); ?>" <?php echo $arabic_mode === $am_k ? 'selected' : ''; ?>><?php echo tsv($am_l); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 ts-ar-subfilter" style="<?php echo $arabic_mode === 'arabic_only' ? '' : 'display:none;'; ?>">
                <label class="form-label fw-bold">Arabic Dept</label>
                <select name="arabic_department" class="form-select">
                    <option value="">All Departments</option>
                    <?php foreach ($arabic_dept_options as $ad): ?>
                        <option value="<?php echo tsv($ad); ?>" <?php echo $f_arabic_dept === $ad ? 'selected' : ''; ?>><?php echo tsv($ad); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 ts-ar-subfilter" style="<?php echo $arabic_mode === 'arabic_only' ? '' : 'display:none;'; ?>">
                <label class="form-label fw-bold">Arabic Class</label>
                <input type="text" name="arabic_class" list="tsArabicClassList" class="form-control" value="<?php echo tsv($f_arabic_class); ?>" placeholder="All Arabic Classes">
                <datalist id="tsArabicClassList">
                    <?php foreach ($arabic_class_options as $ac): ?>
                        <option value="<?php echo tsv($ac); ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-3 d-flex align-items-end">
                <div class="form-check pb-2">
                    <input type="checkbox" class="form-check-input" id="tsShowMerit" name="show_merit" value="1" <?php echo $show_merit ? 'checked' : ''; ?>>
                    <label class="form-check-label fw-bold" for="tsShowMerit">Show Merit</label>
                </div>
            </div>
            <div class="col-12" id="tsFilterColsBox" style="<?php echo $f_layout === 'custom_columns' ? '' : 'display:none;'; ?>">
                <input type="hidden" name="ts_cols_present" value="1">
                <div class="border rounded p-2 px-3 bg-light">
                    <div class="small fw-bold text-primary mb-2"><i class="fa-solid fa-table-columns me-1"></i> Select Tabulation Columns (কলাম নির্বাচন)</div>
                    <div class="d-flex flex-wrap gap-3">
                        <?php foreach ($ts_avail_cols as $tck => $tclbl): ?>
                            <div class="form-check form-check-inline m-0">
                                <input class="form-check-input" type="checkbox" name="ts_cols[]" id="ts_fcol_<?php echo tsv($tck); ?>" value="<?php echo tsv($tck); ?>" <?php echo in_array($tck, $ts_selected_cols, true) ? 'checked' : ''; ?>>
                                <label class="form-check-label small" for="ts_fcol_<?php echo tsv($tck); ?>"><?php echo tsv($tclbl); ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
        <hr>
        <div class="text-end">
            <button type="submit" name="search_result" value="1" class="btn btn-primary fw-bold" style="background-color:#1e3a8a;"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
            <a href="index.php?page=result_tabulation_sheet" class="btn btn-danger fw-bold"><i class="fa-solid fa-xmark"></i> Cancel</a>
        </div>
    </form>
</div>

<?php if (!$terms): ?>
    <div class="alert alert-warning mt-3 no-print">
        এই সেশনের জন্য কোনো <strong>Exam Term</strong> সেট করা নেই। আগে
        <a href="index.php?page=result_exam_terms">Exam Terms</a> পেজ থেকে একটা Term যোগ করুন।
    </div>
<?php endif; ?>

<?php if ($searched): ?>
    <?php if ($no_subjects_assigned): ?>
        <div class="alert alert-warning mt-3 no-print">
            এই Class/Term-এর জন্য কোনো Subject Assign করা নেই। আগে
            <a href="index.php?page=result_assign_exams">Assign Exam</a> পেজ থেকে Subject Assign করুন।
        </div>
    <?php elseif (empty($grade_bands)): ?>
        <div class="alert alert-warning mt-3 no-print">
            এই সেশনের জন্য কোনো <strong>Grade Point</strong> সেট করা নেই, তাই মার্ক যাই হোক না কেন সবাইকে
            <strong>Fail (F)</strong> দেখাবে। আগে
            <a href="index.php?page=result_grade_points">Grade Points</a> পেজ থেকে Grade Point (A+, A, A- ...) সেটআপ করুন।
        </div>
    <?php elseif ($rows): ?>
        <?php
            $ts_switch_params = $_GET;
            unset($ts_switch_params['layout']);
            $ts_base_qs = 'index.php?' . http_build_query($ts_switch_params);
        ?>
        <div class="card-custom mt-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
                <div class="btn-group btn-group-sm" role="group" aria-label="Tabulation Layout">
                    <a href="<?php echo tsv($ts_base_qs . '&layout=detailed'); ?>" class="btn <?php echo $f_layout === 'detailed' ? 'btn-primary fw-bold' : 'btn-outline-primary'; ?>">
                        <i class="fa-solid fa-table me-1"></i>Detailed Sheet
                    </a>
                    <a href="<?php echo tsv($ts_base_qs . '&layout=compact_rotated'); ?>" class="btn <?php echo $f_layout === 'compact_rotated' ? 'btn-primary fw-bold' : 'btn-outline-primary'; ?>">
                        <i class="fa-solid fa-table-columns me-1"></i>Class Wise Result (Compact Rotated)
                    </a>
                    <a href="<?php echo tsv($ts_base_qs . '&layout=custom_columns'); ?>" class="btn <?php echo $f_layout === 'custom_columns' ? 'btn-primary fw-bold' : 'btn-outline-primary'; ?>">
                        <i class="fa-solid fa-sliders me-1"></i>Custom Selectable Columns
                    </a>
                </div>
                <button type="button" class="btn btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
            </div>
            <?php if ($f_layout === 'custom_columns'): ?>
            <div class="no-print border rounded p-2 px-3 mb-3 bg-light">
                <form method="GET" action="index.php">
                    <?php foreach ($_GET as $gk => $gv): if ($gk === 'ts_cols' || $gk === 'ts_cols_present' || is_array($gv)) continue; ?>
                        <input type="hidden" name="<?php echo tsv($gk); ?>" value="<?php echo tsv($gv); ?>">
                    <?php endforeach; ?>
                    <input type="hidden" name="layout" value="custom_columns">
                    <input type="hidden" name="ts_cols_present" value="1">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="small fw-bold text-primary"><i class="fa-solid fa-table-columns me-1"></i> Custom Tabulation Columns</span>
                        <button type="submit" class="btn btn-primary btn-sm py-0 px-3 fw-bold" style="background:#1e3a8a;">Apply</button>
                    </div>
                    <div class="d-flex flex-wrap gap-3">
                        <?php foreach ($ts_avail_cols as $tck => $tclbl): ?>
                            <div class="form-check form-check-inline m-0">
                                <input class="form-check-input" type="checkbox" name="ts_cols[]" id="ts_ocol_<?php echo tsv($tck); ?>" value="<?php echo tsv($tck); ?>" <?php echo in_array($tck, $ts_selected_cols, true) ? 'checked' : ''; ?>>
                                <label class="form-check-label small" for="ts_ocol_<?php echo tsv($tck); ?>"><?php echo tsv($tclbl); ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($f_layout === 'compact_rotated'): ?>
            <div class="ts-header">
                <div class="ts-compact-top">
                    <?php if (!empty($institute['logo_path'])): ?>
                        <img src="../<?php echo tsv($institute['logo_path']); ?>" alt="Logo">
                    <?php endif; ?>
                    <div>
                        <h4 style="margin-bottom:2px;"><?php echo tsv($inst_display_name); ?></h4>
                        <?php if ($addr_line !== ''): ?><p class="addr" style="margin:0;"><?php echo tsv($addr_line); ?></p><?php endif; ?>
                        <?php if ($inst_phone !== ''): ?><p class="phone" style="margin:0;">Phone: <?php echo tsv($inst_phone); ?></p><?php endif; ?>
                    </div>
                </div>
                <div class="my-1"><?php echo dt_ribbon_badge('Class Wise Result', '#0f766e', '#ffffff'); ?></div>
                <p class="stats" style="margin-top:4px;">
                    Total Student : <?php echo (int) $total_students; ?>,
                    <span class="pass">Total Pass : <?php echo (int) $total_pass; ?> (<?php echo $pass_pct; ?>%)</span>,
                    <span class="fail">Total Fail : <?php echo (int) $total_fail; ?> (<?php echo $fail_pct; ?>%)</span>
                </p>
            </div>

            <table class="ts-compact-meta">
                <tr>
                    <td><span class="lbl">Shift :</span> <?php echo $shift_name !== '' ? tsv($shift_name) : 'All'; ?></td>
                    <td><span class="lbl">Medium :</span> <?php echo $medium_name !== '' ? tsv($medium_name) : '—'; ?></td>
                    <td><span class="lbl">Class :</span> <?php echo tsv($class_name); ?><?php echo $group_name !== '' ? ' (' . tsv($group_name) . ')' : ''; ?></td>
                    <td><span class="lbl">Section :</span> <?php echo $section_name !== '' ? tsv($section_name) : 'All'; ?></td>
                    <?php if ($arabic_mode === 'arabic_only'): ?>
                        <td><span class="lbl">Arabic Dept :</span> <?php echo $f_arabic_dept !== '' ? tsv($f_arabic_dept) : 'All'; ?></td>
                        <td><span class="lbl">Arabic Class :</span> <?php echo $f_arabic_class !== '' ? tsv($f_arabic_class) : 'All'; ?></td>
                    <?php endif; ?>
                    <td><span class="lbl">Exam :</span> <?php echo tsv($term_name); ?><?php echo $part_name !== '' ? ' (' . tsv($part_name) . ')' : ''; ?></td>
                    <td><span class="lbl">Year Session :</span> <?php echo tsv($sheet_session_name); ?></td>
                </tr>
            </table>

            <div class="table-responsive">
                <table class="table table-bordered align-middle m-0 ts-compact-table">
                    <thead class="table-light">
                        <tr>
                            <th style="width:32px;">Sl.</th>
                            <th style="width:48px;">Roll</th>
                            <th style="width:88px;">Username / ID</th>
                            <th class="ts-left" style="min-width:130px;">Name</th>
                            <?php if ($arabic_mode === 'arabic_only'): ?>
                                <th>Arabic Dept</th>
                                <th>Arabic Class</th>
                            <?php endif; ?>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php
                                    $subj_full = 0.0;
                                    foreach ((array) ($def['parts'] ?? []) as $pinfo) { $subj_full += (float) ($pinfo['full_mark_exam'] ?? 0); }
                                ?>
                                <th class="ts-rot-th" title="<?php echo tsv($def['name']); ?>">
                                    <div class="ts-rot-inner">
                                        <?php echo tsv($def['name']); ?>
                                        <span style="font-weight:500;color:#64748b;">(<?php echo ts_num($subj_full); ?>)</span>
                                    </div>
                                </th>
                            <?php endforeach; ?>
                            <th style="width:58px;">Total Marks<span class="ts-mini">(<?php echo ts_num($rows[0]['full_total']); ?>)</span></th>
                            <th style="width:46px;">Letter Grade</th>
                            <th style="width:44px;">GPA</th>
                            <?php if ($show_merit): ?><th style="width:48px;">Merit Position</th><?php endif; ?>
                            <th style="width:76px;">Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $srl = 1; foreach ($rows as $r): ?>
                            <tr>
                                <td><?php echo $srl++; ?></td>
                                <td><?php echo tsv($r['roll_no']); ?></td>
                                <td style="font-family:monospace;font-size:10.5px;"><?php echo tsv($r['student_code']); ?></td>
                                <td class="ts-left fw-semibold"><?php echo tsv($r['name']); ?></td>
                                <?php if ($arabic_mode === 'arabic_only'): ?>
                                    <td><?php echo tsv($r['arabic_department'] !== '' ? $r['arabic_department'] : '-'); ?></td>
                                    <td><?php echo tsv($r['arabic_class'] !== '' ? $r['arabic_class'] : '-'); ?></td>
                                <?php endif; ?>
                                <?php foreach ($defs as $subj_id => $def): $sm = $r['subjects'][$subj_id]; ?>
                                    <?php if (!empty($sm['not_taken'])): ?>
                                        <td class="text-muted">—</td>
                                    <?php else: ?>
                                        <td class="<?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>">
                                            <?php echo $sm['absent'] ? 'Ab' : ts_num($sm['obtained']); ?>
                                        </td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <td class="fw-bold"><?php echo ts_num($r['total']); ?></td>
                                <td class="<?php echo $r['fail'] ? 'ts-res-fail' : 'ts-res-pass'; ?>"><?php echo $r['fail'] ? 'F' : tsv($r['gl']); ?></td>
                                <td class="fw-bold"><?php echo number_format($r['gpa'], 2); ?></td>
                                <?php if ($show_merit): ?><td class="fw-bold"><?php echo tsv($r['merit']); ?></td><?php endif; ?>
                                <td class="<?php echo $r['fail'] ? 'ts-res-fail' : 'ts-res-pass'; ?>">
                                    <?php echo $r['fail'] ? 'Fail' . ($r['fail_count'] > 0 ? ' (' . (int) $r['fail_count'] . ')' : '') : 'Pass'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr class="fw-bold">
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 6 : 4; ?>" class="text-end">Highest Marks</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <td><?php echo $subj_stats[$subj_id]['highest'] !== null ? ts_num($subj_stats[$subj_id]['highest']) : '-'; ?></td>
                            <?php endforeach; ?>
                            <td colspan="<?php echo $show_merit ? 5 : 4; ?>"></td>
                        </tr>
                        <tr>
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 6 : 4; ?>" class="text-end fw-bold">Pass / Fail</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <td style="font-size:10px;">
                                    <span class="ts-res-pass"><?php echo (int) $subj_stats[$subj_id]['pass']; ?></span>/<span class="ts-res-fail"><?php echo (int) $subj_stats[$subj_id]['fail']; ?></span>
                                </td>
                            <?php endforeach; ?>
                            <td colspan="<?php echo $show_merit ? 5 : 4; ?>"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="ts-sign">
                <div>Class Teacher</div>
                <div>Exam Controller</div>
                <div>Head Master / Principal</div>
            </div>
            <?php elseif ($f_layout === 'custom_columns'): ?>
            <div class="ts-header">
                <h4><?php echo tsv($inst_display_name); ?></h4>
                <?php if ($addr_line !== ''): ?><p class="addr">(<?php echo tsv($addr_line); ?>)</p><?php endif; ?>
                <?php if ($inst_phone !== ''): ?><p class="phone">Phone: <?php echo tsv($inst_phone); ?></p><?php endif; ?>
                <p class="meta1"><?php echo $group_name !== '' ? tsv($group_name) : 'Combined'; ?> (<?php echo tsv($class_name); ?>)</p>
                <p class="meta2">(Shift : <?php echo $shift_name !== '' ? tsv($shift_name) : 'All'; ?>, Section : <?php echo $section_name !== '' ? tsv($section_name) : 'All'; ?><?php echo $arabic_mode === 'arabic_only' && $f_arabic_dept !== '' ? ', Arabic Dept : ' . tsv($f_arabic_dept) : ''; ?><?php echo $arabic_mode === 'arabic_only' && $f_arabic_class !== '' ? ', Arabic Class : ' . tsv($f_arabic_class) : ''; ?>)</p>
                <p class="stats">
                    Total Student : <?php echo (int) $total_students; ?>,
                    <span class="pass">Total Pass : <?php echo (int) $total_pass; ?> (<?php echo $pass_pct; ?>%)</span>,
                    <span class="fail">Total Fail : <?php echo (int) $total_fail; ?> (<?php echo $fail_pct; ?>%)</span>
                </p>
                <div class="ts-badge">
                    <?php echo $arabic_mode === 'arabic_only' ? 'Arabic Tabulation Sheet (Custom Columns)' : 'Tabulation Sheet (Custom Columns)'; ?> : <?php echo tsv($term_name); ?><?php echo $part_name !== '' ? ' (' . tsv($part_name) . ')' : ''; ?> <?php echo tsv($sheet_session_name); ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle m-0 ts-table">
                    <thead class="table-light">
                        <tr>
                            <th rowspan="2" style="width:40px;">Sl.</th>
                            <th rowspan="2" style="width:55px;">Roll</th>
                            <th rowspan="2" class="ts-left">Name</th>
                            <?php if ($arabic_mode === 'arabic_only'): ?>
                                <th rowspan="2">Arabic Dept</th>
                                <th rowspan="2">Arabic Class</th>
                            <?php endif; ?>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <th class="ts-sub-th" colspan="<?php echo count($ts_subj_cols); ?>"><?php echo tsv($def['name']); ?></th>
                            <?php endforeach; ?>
                            <?php foreach ($ts_overall_cols as $ock): ?>
                                <?php if ($ock === 'overall_merit' && !$show_merit) continue; ?>
                                <?php if ($ock === 'overall_total'): ?>
                                    <th rowspan="2">Total<span class="ts-mini">(<?php echo ts_num($rows[0]['full_total']); ?>)</span></th>
                                <?php else: ?>
                                    <th rowspan="2"><?php echo tsv($ts_avail_cols[$ock]); ?></th>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                        <tr>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php foreach ($ts_subj_cols as $sck):
                                    $short_lbl = $sck === 'subj_total' ? 'Total' : ($sck === 'subj_gp' ? 'GP' : ($sck === 'subj_grade' ? 'Grade' : ($ts_avail_cols[$sck] ?? $sck)));
                                    $hint = (!in_array($sck, ['subj_total', 'subj_gp', 'subj_grade'], true) && isset($ts_col_full[$sck]) && $ts_col_full[$sck] !== null)
                                        ? '(' . ts_num($ts_col_full[$sck]) . ')'
                                        : '';
                                ?>
                                    <th class="text-muted" style="font-weight:400;font-size:10px;">
                                        <?php echo tsv($short_lbl); ?>
                                        <?php if ($hint !== ''): ?><span class="ts-mini"><?php echo tsv($hint); ?></span><?php endif; ?>
                                    </th>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $srl = 1; foreach ($rows as $r): ?>
                            <tr>
                                <td><?php echo $srl++; ?></td>
                                <td><?php echo tsv($r['roll_no']); ?></td>
                                <td class="ts-left"><?php echo tsv($r['name']); ?></td>
                                <?php if ($arabic_mode === 'arabic_only'): ?>
                                    <td><?php echo tsv($r['arabic_department'] !== '' ? $r['arabic_department'] : '-'); ?></td>
                                    <td><?php echo tsv($r['arabic_class'] !== '' ? $r['arabic_class'] : '-'); ?></td>
                                <?php endif; ?>
                                <?php foreach ($defs as $subj_id => $def):
                                    $sm = $r['subjects'][$subj_id];
                                    $nt = !empty($sm['not_taken']);
                                ?>
                                    <?php foreach ($ts_subj_cols as $sck): ?>
                                        <?php if ($sck === 'subj_total'): ?>
                                            <td class="fw-bold <?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>"><?php echo $nt ? '—' : ($sm['absent'] ? 'Ab' : ts_num($sm['obtained'])); ?></td>
                                        <?php elseif ($sck === 'subj_gp'): ?>
                                            <td class="<?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>"><?php echo $nt ? '—' : ($sm['fail'] ? '-' : number_format($sm['gp'], 2)); ?></td>
                                        <?php elseif ($sck === 'subj_grade'): ?>
                                            <td class="<?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>"><?php echo $nt ? '—' : ($sm['fail'] ? 'F' : tsv($sm['gl'])); ?></td>
                                        <?php else: ?>
                                            <?php $cc = $r['comp_cells'][$subj_id][$sck] ?? ['value' => null, 'absent' => false, 'applicable' => false, 'full' => 0.0]; ?>
                                            <?php if ($nt || empty($cc['applicable']) || (float) ($cc['full'] ?? 0) <= 0): ?>
                                                <td class="text-muted">—</td>
                                            <?php elseif (!empty($cc['absent'])): ?>
                                                <td class="ts-mark-fail">Ab</td>
                                            <?php elseif ($cc['value'] === null): ?>
                                                <td>-</td>
                                            <?php else: ?>
                                                <td class="ts-mark-pass"><?php echo ts_num($cc['value']); ?></td>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                                <?php foreach ($ts_overall_cols as $ock): ?>
                                    <?php if ($ock === 'overall_merit' && !$show_merit) continue; ?>
                                    <?php if ($ock === 'overall_total'): ?>
                                        <td class="fw-bold"><?php echo ts_num($r['total']); ?></td>
                                    <?php elseif ($ock === 'overall_pct'): ?>
                                        <td><?php echo number_format($r['pct'], 2); ?></td>
                                    <?php elseif ($ock === 'overall_gpa'): ?>
                                        <td><?php echo number_format($r['gpa'], 2); ?></td>
                                    <?php elseif ($ock === 'overall_grade'): ?>
                                        <td class="<?php echo $r['fail'] ? 'ts-res-fail' : 'ts-res-pass'; ?>"><?php echo $r['fail'] ? 'F' : tsv($r['gl']); ?></td>
                                    <?php elseif ($ock === 'overall_result'): ?>
                                        <td class="<?php echo $r['fail'] ? 'ts-res-fail' : 'ts-res-pass'; ?>"><?php echo $r['fail'] ? 'Fail' . ($r['fail_count'] > 0 ? ' (' . (int) $r['fail_count'] . ')' : '') : 'Pass'; ?></td>
                                    <?php elseif ($ock === 'overall_merit'): ?>
                                        <td class="fw-bold"><?php echo tsv($r['merit']); ?></td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <?php
                        $ts_ov_cnt = 0;
                        foreach ($ts_overall_cols as $ock) {
                            if ($ock === 'overall_merit' && !$show_merit) continue;
                            $ts_ov_cnt++;
                        }
                        ?>
                        <tr class="fw-bold">
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 5 : 3; ?>" class="text-end">Highest</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <td colspan="<?php echo count($ts_subj_cols); ?>"><?php echo $subj_stats[$subj_id]['highest'] !== null ? ts_num($subj_stats[$subj_id]['highest']) : '-'; ?></td>
                            <?php endforeach; ?>
                            <?php if ($ts_ov_cnt > 0): ?><td colspan="<?php echo $ts_ov_cnt; ?>"></td><?php endif; ?>
                        </tr>
                        <tr>
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 5 : 3; ?>" class="text-end fw-bold">Pass / Fail</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <td colspan="<?php echo count($ts_subj_cols); ?>" style="font-size:10px;"><span class="ts-res-pass"><?php echo (int) $subj_stats[$subj_id]['pass']; ?></span>/<span class="ts-res-fail"><?php echo (int) $subj_stats[$subj_id]['fail']; ?></span></td>
                            <?php endforeach; ?>
                            <?php if ($ts_ov_cnt > 0): ?><td colspan="<?php echo $ts_ov_cnt; ?>"></td><?php endif; ?>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="ts-sign">
                <div>Class Teacher</div>
                <div>Exam Controller</div>
                <div>Head Master / Principal</div>
            </div>
            <?php else: ?>
            <div class="ts-header">
                <h4><?php echo tsv($inst_display_name); ?></h4>
                <?php if ($addr_line !== ''): ?><p class="addr">(<?php echo tsv($addr_line); ?>)</p><?php endif; ?>
                <?php if ($inst_phone !== ''): ?><p class="phone">Phone: <?php echo tsv($inst_phone); ?></p><?php endif; ?>
                <p class="meta1"><?php echo $group_name !== '' ? tsv($group_name) : 'Combined'; ?> (<?php echo tsv($class_name); ?>)</p>
                <p class="meta2">(Shift : <?php echo $shift_name !== '' ? tsv($shift_name) : 'All'; ?>, Section : <?php echo $section_name !== '' ? tsv($section_name) : 'All'; ?><?php echo $arabic_mode === 'arabic_only' && $f_arabic_dept !== '' ? ', Arabic Dept : ' . tsv($f_arabic_dept) : ''; ?><?php echo $arabic_mode === 'arabic_only' && $f_arabic_class !== '' ? ', Arabic Class : ' . tsv($f_arabic_class) : ''; ?>)</p>
                <p class="stats">
                    Total Student : <?php echo (int) $total_students; ?>,
                    <span class="pass">Total Pass : <?php echo (int) $total_pass; ?> (<?php echo $pass_pct; ?>%)</span>,
                    <span class="fail">Total Fail : <?php echo (int) $total_fail; ?> (<?php echo $total_fail_pct = $fail_pct; ?>%)</span>
                </p>
                <div class="ts-badge">
                    <?php echo $arabic_mode === 'arabic_only' ? 'Arabic Tabulation Sheet' : 'Tabulation Sheet'; ?> : <?php echo tsv($term_name); ?><?php echo $part_name !== '' ? ' (' . tsv($part_name) . ')' : ''; ?> <?php echo tsv($sheet_session_name); ?>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered align-middle m-0 ts-table">
                    <thead class="table-light">
                        <tr>
                            <th rowspan="2" style="width:40px;">Sl.</th>
                            <th rowspan="2" style="width:55px;">Roll</th>
                            <th rowspan="2" class="ts-left">Name</th>
                            <?php if ($arabic_mode === 'arabic_only'): ?>
                                <th rowspan="2">Arabic Dept</th>
                                <th rowspan="2">Arabic Class</th>
                            <?php endif; ?>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php
                                    $sub_part_ids = ts_ordered_part_ids($def['parts'], $parts);
                                    $sub_colspan  = count($sub_part_ids) + 3; // + Total + GPA + Grade
                                ?>
                                <th class="ts-sub-th" colspan="<?php echo $sub_colspan; ?>"><?php echo tsv($def['name']); ?></th>
                            <?php endforeach; ?>
                            <th rowspan="2">Total<span class="ts-mini">(<?php echo ts_num($rows[0]['full_total']); ?>)</span></th>
                            <th rowspan="2">%</th>
                            <th rowspan="2">GPA</th>
                            <th rowspan="2">Grade</th>
                            <th rowspan="2">Result</th>
                            <?php if ($show_merit): ?><th rowspan="2">Merit</th><?php endif; ?>
                        </tr>
                        <tr>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php $sub_part_ids = ts_ordered_part_ids($def['parts'], $parts); ?>
                                <?php foreach ($sub_part_ids as $pid): $pinfo = $def['parts'][$pid]; ?>
                                    <th class="text-muted" style="font-weight:400;font-size:10px;">
                                        <?php echo tsv($part_name_map[$pid] ?? ('Part ' . $pid)); ?>
                                        <span class="ts-mini">(<?php echo ts_num($pinfo['full_mark_exam']); ?>)</span>
                                    </th>
                                <?php endforeach; ?>
                                <th class="text-muted" style="font-weight:400;font-size:10px;">Total</th>
                                <th class="text-muted" style="font-weight:400;font-size:10px;">GPA</th>
                                <th class="text-muted" style="font-weight:400;font-size:10px;">Grade</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $srl = 1; foreach ($rows as $r): ?>
                            <tr>
                                <td><?php echo $srl++; ?></td>
                                <td><?php echo tsv($r['roll_no']); ?></td>
                                <td class="ts-left"><?php echo tsv($r['name']); ?></td>
                                <?php if ($arabic_mode === 'arabic_only'): ?>
                                    <td><?php echo tsv($r['arabic_department'] !== '' ? $r['arabic_department'] : '-'); ?></td>
                                    <td><?php echo tsv($r['arabic_class'] !== '' ? $r['arabic_class'] : '-'); ?></td>
                                <?php endif; ?>
                                <?php foreach ($defs as $subj_id => $def): $sm = $r['subjects'][$subj_id]; ?>
                                    <?php $sub_part_ids = ts_ordered_part_ids($def['parts'], $parts); ?>
                                    <?php foreach ($sub_part_ids as $pid): ?>
                                        <?php
                                            $part_mark = $r['part_marks'][$subj_id][$pid] ?? null;
                                            $part_absent = $r['part_absent'][$subj_id][$pid] ?? false;
                                        ?>
                                        <td class="<?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>">
                                            <?php echo $part_absent ? 'Ab' : ($part_mark !== null ? ts_num($part_mark) : '-'); ?>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="fw-bold <?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>">
                                        <?php echo $sm['absent'] ? 'Ab' : ts_num($sm['obtained']); ?>
                                    </td>
                                    <td class="<?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>"><?php echo $sm['fail'] ? '-' : number_format($sm['gp'], 2); ?></td>
                                    <td class="<?php echo $sm['fail'] ? 'ts-mark-fail' : 'ts-mark-pass'; ?>"><?php echo $sm['fail'] ? 'F' : tsv($sm['gl']); ?></td>
                                <?php endforeach; ?>
                                <td class="fw-bold"><?php echo ts_num($r['total']); ?></td>
                                <td><?php echo number_format($r['pct'], 2); ?></td>
                                <td><?php echo number_format($r['gpa'], 2); ?></td>
                                <td class="<?php echo $r['fail'] ? 'ts-res-fail' : 'ts-res-pass'; ?>"><?php echo $r['fail'] ? 'F' : tsv($r['gl']); ?></td>
                                <td class="<?php echo $r['fail'] ? 'ts-res-fail' : 'ts-res-pass'; ?>">
                                    <?php echo $r['fail'] ? 'Fail' . ($r['fail_count'] > 0 ? ' (' . (int) $r['fail_count'] . ')' : '') : 'Pass'; ?>
                                </td>
                                <?php if ($show_merit): ?><td class="fw-bold"><?php echo tsv($r['merit']); ?></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr class="fw-bold">
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 5 : 3; ?>" class="text-end">Highest</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php $sub_colspan = count(ts_ordered_part_ids($def['parts'], $parts)) + 3; ?>
                                <td colspan="<?php echo $sub_colspan; ?>"><?php echo $subj_stats[$subj_id]['highest'] !== null ? ts_num($subj_stats[$subj_id]['highest']) : '-'; ?></td>
                            <?php endforeach; ?>
                            <td colspan="<?php echo $show_merit ? 6 : 5; ?>"></td>
                        </tr>
                        <tr>
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 5 : 3; ?>" class="text-end fw-bold">Pass</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php $sub_colspan = count(ts_ordered_part_ids($def['parts'], $parts)) + 3; ?>
                                <td colspan="<?php echo $sub_colspan; ?>" class="ts-res-pass"><?php echo (int) $subj_stats[$subj_id]['pass']; ?></td>
                            <?php endforeach; ?>
                            <td colspan="<?php echo $show_merit ? 6 : 5; ?>"></td>
                        </tr>
                        <tr>
                            <td colspan="<?php echo $arabic_mode === 'arabic_only' ? 5 : 3; ?>" class="text-end fw-bold">Fail</td>
                            <?php foreach ($defs as $subj_id => $def): ?>
                                <?php $sub_colspan = count(ts_ordered_part_ids($def['parts'], $parts)) + 3; ?>
                                <td colspan="<?php echo $sub_colspan; ?>" class="ts-res-fail"><?php echo (int) $subj_stats[$subj_id]['fail']; ?></td>
                            <?php endforeach; ?>
                            <td colspan="<?php echo $show_merit ? 6 : 5; ?>"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="ts-sign">
                <div>Class Teacher</div>
                <div>Exam Controller</div>
                <div>Head Master / Principal</div>
            </div>
            <?php endif; ?>
            <?php
            $ts_show_pow = true;
            try {
                if ($pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch()) {
                    rc_ensure_result_settings_schema($pdo);
                    $v = $pdo->query("SELECT show_powered_by FROM exam_result_settings WHERE id = 1")->fetchColumn();
                    if ($v !== false) { $ts_show_pow = ((int) $v === 1); }
                }
            } catch (Throwable $e) {}
            echo erp_render_powered_by_block([
                'surface'     => 'report_card',
                'school_pref' => $ts_show_pow,
                'size'        => 'full',
                'fixed_print' => true,
                'print_only'  => true,
            ]);
            ?>
        </div>
    <?php else: ?>
        <div class="card-custom mt-3">
            <p class="text-muted text-center m-0">নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।</p>
        </div>
    <?php endif; ?>
<?php endif; ?>

<script>
    // Class/Shift বদলালে Section ও Group এর তালিকা সেই অনুযায়ী ছোট করা
    function tsFilterDependents() {
        const classId = document.getElementById('tsClass').value;
        const shiftId = document.getElementById('tsShift').value;
        const sec = document.getElementById('tsSection');
        Array.from(sec.options).forEach(opt => {
            if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
            const classOk = !classId || opt.dataset.class === classId;
            const shiftOk = !shiftId || shiftId === '0' || !opt.dataset.shift || opt.dataset.shift === '0' || opt.dataset.shift === shiftId;
            opt.hidden = !(classOk && shiftOk);
        });
        if (sec.value && sec.value !== '0' && Array.from(sec.options).find(o => o.value === sec.value)?.hidden) { sec.value = '0'; }

        const grp = document.getElementById('tsGroup');
        Array.from(grp.options).forEach(opt => {
            if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
            opt.hidden = !!classId && opt.dataset.class !== classId;
        });
        if (grp.value && grp.value !== '0' && Array.from(grp.options).find(o => o.value === grp.value)?.hidden) { grp.value = '0'; }
    }
    function tsToggleArabicFilters() {
        const mode = document.getElementById('tsArabicMode')?.value || 'separate';
        document.querySelectorAll('.ts-ar-subfilter').forEach(el => {
            el.style.display = mode === 'arabic_only' ? '' : 'none';
        });
    }
    tsToggleArabicFilters();
    tsFilterDependents();
</script>
