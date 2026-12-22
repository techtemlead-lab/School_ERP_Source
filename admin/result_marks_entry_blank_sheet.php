<?php
// admin/result_marks_entry_blank_sheet.php - Result Module > Result Reports > Marks Entry Blank Sheet
// ৪টি বাংলাদেশি সরকারি/প্রাইভেট স্ট্যান্ডার্ড টেম্পলেট (NCTB CQ/MCQ/Practical, Private CA/CT,
// Figure & Words Mark Foil, Dual-Column High Capacity) ও লাইভ প্রিভিউ/প্রিন্ট কন্ট্রোলসহ নম্বর ফর্দ।

require_once __DIR__ . '/../config/exam_blank_sheet_helper.php';
require_once __DIR__ . '/../config/exam_master_settings_helper.php';
$ems_cfg = ems_load_settings($pdo);

function mbv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$mb_err = $_SESSION['mb_err'] ?? '';
unset($_SESSION['mb_err']);

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;

$institute = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: [];
$fr_bid2 = branch_current_id();
if ($fr_bid2 !== null) {
    $branch_stmt2 = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $branch_stmt2->execute([$fr_bid2]);
    $branch = $branch_stmt2->fetch() ?: null;
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch() ?: null;
}

$marks_templates = ebs_marks_templates();
$mb_col_catalog  = ebs_marks_column_catalog($pdo, $current_session_id);
$brand_pol       = erp_branding_surface_policy('marks_blank_sheet');
$can_pow_tog     = ($brand_pol === 'allow');

if (isset($_GET['reset'])) {
    unset($_SESSION['mb_generate'], $_SESSION['mb_opts']);
    header('Location: index.php?page=result_marks_entry_blank_sheet');
    exit();
}

// -----------------------------------------------------------
// POST: ফর্ম সাবমিট -> ফিল্টার ও টেম্পলেট সেশনে রেখে output ভিউতে রিডাইরেক্ট
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_blank_sheet'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['mb_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=result_marks_entry_blank_sheet');
        exit();
    }

    $f_session_id = (int) ($_POST['session_id'] ?? 0);
    $f_class_id   = (int) ($_POST['class_id'] ?? 0);
    $f_shift_id   = (int) ($_POST['shift_id'] ?? 0);
    $f_section_id = (int) ($_POST['section_id'] ?? 0);
    $f_term_id    = (int) ($_POST['term_id'] ?? 0);
    $f_part_id    = (int) ($_POST['part_id'] ?? 0);
    $f_subject_id = (int) ($_POST['subject_id'] ?? 0);

    if (!$f_session_id || !$f_class_id || !$f_shift_id || !$f_section_id || !$f_term_id || !$f_subject_id) {
        $_SESSION['mb_err'] = 'Session, Class, Group, Shift, Section, Term এবং Subject আবশ্যক।';
        header('Location: index.php?page=result_marks_entry_blank_sheet');
        exit();
    }

    $tpl_in   = (string) ($_POST['template'] ?? 'nctb_board');
    $paper_in = (string) ($_POST['paper_size'] ?? 'A4');
    $col_in   = (($_POST['color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';

    $date_formats = ebs_date_formats();
    $_SESSION['mb_generate'] = [
        'session_id'       => $f_session_id,
        'class_id'         => $f_class_id,
        'group_id'         => (int) ($_POST['group_id'] ?? 0),
        'shift_id'         => $f_shift_id,
        'section_id'       => $f_section_id,
        'term_id'          => $f_term_id,
        'part_id'          => $f_part_id,
        'subject_id'       => $f_subject_id,
        'examiner_name'    => trim((string) ($_POST['examiner_name'] ?? '')),
        'exam_date_manual' => (($_POST['exam_date_manual'] ?? '') === '1') ? 1 : 0,
        'exam_date'        => (function () use ($pdo, $f_session_id, $f_class_id, $f_term_id, $f_part_id, $f_shift_id, $f_section_id, $f_subject_id): string {
            $raw_d = trim((string) ($_POST['exam_date'] ?? ''));
            if ($raw_d !== '') { return $raw_d; }
            if (($_POST['exam_date_manual'] ?? '') === '1') { return ''; }
            if (empty($f_subject_id) || empty($f_term_id)) { return ''; }
            try {
                $er_p_st = $pdo->prepare(
                    "SELECT exam_date FROM exam_routines
                     WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active'
                     ORDER BY (session_id = ?) DESC, (shift_id = ?) DESC, (section_id = ?) DESC, (part_id = ?) DESC, id DESC LIMIT 1"
                );
                $er_p_st->execute([$f_class_id, $f_term_id, $f_subject_id, $f_session_id, $f_shift_id, $f_section_id, $f_part_id]);
                $er_raw = trim((string) ($er_p_st->fetchColumn() ?: ''));
                if ($er_raw !== '' && $er_raw !== '0000-00-00' && strtotime($er_raw) !== false) {
                    return date('d M Y', strtotime($er_raw));
                }
            } catch (Throwable $e) {}
            return '';
        })(),
    ];
    $post_col_catalog = ebs_marks_column_catalog($pdo, $f_session_id ?: $current_session_id);
    $post_cols = ebs_normalize_marks_columns($_POST['mb_cols'] ?? ebs_default_marks_columns(), $post_col_catalog);
    $_SESSION['mb_opts'] = [
        'template'        => isset($marks_templates[$tpl_in]) ? $tpl_in : 'nctb_board',
        'paper'           => in_array($paper_in, ['A4', 'Legal', 'Letter'], true) ? $paper_in : 'A4',
        'ori'             => 'auto',
        'color_mode'      => $col_in,
        'date_format'     => isset($date_formats[$_POST['date_format'] ?? '']) ? (string) $_POST['date_format'] : 'd M Y',
        'show_powered_by' => 1,
        'custom_columns'  => $post_cols,
    ];
    header('Location: index.php?page=result_marks_entry_blank_sheet&view=output');
    exit();
}

$mb_opts = is_array($_SESSION['mb_opts'] ?? null) ? $_SESSION['mb_opts'] : [];
$date_formats = ebs_date_formats();
$def_mb_tpl = isset($marks_templates[$ems_cfg['default_blank_sheet_template'] ?? '']) ? (string) $ems_cfg['default_blank_sheet_template'] : 'nctb_board';
$def_mb_paper = in_array($ems_cfg['default_blank_sheet_paper'] ?? '', ['A4', 'Legal', 'Letter'], true) ? (string) $ems_cfg['default_blank_sheet_paper'] : 'A4';
$def_mb_color = (($ems_cfg['default_print_color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$opt_tpl = isset($_GET['template']) && isset($marks_templates[$_GET['template']])
    ? (string) $_GET['template']
    : (isset($marks_templates[$mb_opts['template'] ?? '']) ? (string) $mb_opts['template'] : $def_mb_tpl);
$opt_paper = isset($_GET['paper_size']) && in_array($_GET['paper_size'], ['A4', 'Legal', 'Letter'], true)
    ? (string) $_GET['paper_size']
    : (in_array($mb_opts['paper'] ?? '', ['A4', 'Legal', 'Letter'], true) ? (string) $mb_opts['paper'] : $def_mb_paper);
$opt_ori = isset($_GET['ori']) && in_array($_GET['ori'], ['auto', 'portrait', 'landscape'], true)
    ? (string) $_GET['ori']
    : (in_array($mb_opts['ori'] ?? '', ['auto', 'portrait', 'landscape'], true) ? (string) $mb_opts['ori'] : 'auto');
$opt_col = isset($_GET['color_mode'])
    ? (($_GET['color_mode'] === 'grayscale') ? 'grayscale' : 'color')
    : ((($mb_opts['color_mode'] ?? $def_mb_color) === 'grayscale') ? 'grayscale' : 'color');
$opt_df = isset($_GET['date_format']) && isset($date_formats[$_GET['date_format']])
    ? (string) $_GET['date_format']
    : (isset($date_formats[$mb_opts['date_format'] ?? '']) ? (string) $mb_opts['date_format'] : 'd M Y');
$opt_pow = $can_pow_tog
    ? (isset($_GET['show_powered_by']) ? (!empty($_GET['show_powered_by']) ? 1 : 0) : (!array_key_exists('show_powered_by', $mb_opts) || !empty($mb_opts['show_powered_by']) ? 1 : 0))
    : 1;
$prev_sess_id = (int) (($_SESSION['mb_generate']['session_id'] ?? 0) ?: $current_session_id);
$mb_out_catalog = ebs_marks_column_catalog($pdo, $prev_sess_id);
$opt_cols = isset($_GET['mb_cols_present'])
    ? ebs_normalize_marks_columns($_GET['mb_cols'] ?? [], $mb_out_catalog)
    : ebs_normalize_marks_columns($mb_opts['custom_columns'] ?? ebs_default_marks_columns(), $mb_out_catalog);
if (isset($_GET['mb_cols_present']) && !isset($_GET['template'])) {
    $opt_tpl = 'custom_columns';
}
$_SESSION['mb_opts'] = [
    'template'        => $opt_tpl,
    'paper'           => $opt_paper,
    'ori'             => $opt_ori,
    'color_mode'      => $opt_col,
    'date_format'     => $opt_df,
    'show_powered_by' => $opt_pow,
    'custom_columns'  => $opt_cols,
];

$mb_routine_rows = [];
try {
    $mb_routines_raw = $pdo->query("SELECT session_id, class_id, shift_id, section_id, term_id, part_id, subject_id, exam_date FROM exam_routines WHERE status = 'Active'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($mb_routines_raw as $rr) {
        $r_d = trim((string) ($rr['exam_date'] ?? ''));
        if ($r_d !== '' && $r_d !== '0000-00-00' && strtotime($r_d) !== false) {
            $mb_routine_rows[] = [
                (int) ($rr['session_id'] ?? 0),
                (int) ($rr['class_id'] ?? 0),
                (int) ($rr['shift_id'] ?? 0),
                (int) ($rr['section_id'] ?? 0),
                (int) ($rr['term_id'] ?? 0),
                (int) ($rr['part_id'] ?? 0),
                (int) ($rr['subject_id'] ?? 0),
                date('d M Y', strtotime($r_d)),
            ];
        }
    }
} catch (Throwable $e) {
    $mb_routine_rows = [];
}

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY shift_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE status = 'Active' ORDER BY section_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$groups   = $pdo->query("SELECT id, group_name, class_id FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$subjects = $pdo->query("SELECT id, subject_name, class_id, COALESCE(group_id, 0) AS group_id FROM academic_subjects WHERE status = 'Active' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$terms    = $pdo->query("SELECT id, term_name, session_id FROM exam_terms WHERE status = 'Active' ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$parts    = $pdo->query("SELECT id, part_name, session_id FROM exam_parts WHERE status = 'Active' ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

$view = $_GET['view'] ?? 'config';
$prev_g = is_array($_SESSION['mb_generate'] ?? null) ? $_SESSION['mb_generate'] : [];
?>
<script>
function mbApplyColPreset(containerId, keys, autoSubmit) {
    var root = document.getElementById(containerId);
    if (!root) { return; }
    var set = {};
    keys.forEach(function (k) { set[k] = true; });
    root.querySelectorAll('.mb-col-chk').forEach(function (chk) {
        chk.checked = !!set[chk.value];
    });
    if (autoSubmit && root.tagName === 'FORM') {
        root.submit();
    }
}
</script>

<?php if ($view === 'output'): ?>
    <?php
    $g = $prev_g;
    if (!$g) {
        header('Location: index.php?page=result_marks_entry_blank_sheet');
        exit();
    }

    $where = ["students.status = 'Active'", 'students.session_id = ?', 'students.class_id = ?', 'students.shift_id = ?', 'students.section_id = ?'];
    $params = [$g['session_id'], $g['class_id'], $g['shift_id'], $g['section_id']];
    if (!empty($g['group_id'])) { $where[] = 'students.group_id = ?'; $params[] = $g['group_id']; }
    branch_apply_filter($where, $params, 'students.branch_id');

    $sql = "SELECT students.id, students.student_id, students.roll_no, students.name_en, students.religion,
                   academic_classes.class_name, academic_shifts.shift_name, academic_sections.section_name,
                   academic_groups.group_name
            FROM students
            LEFT JOIN academic_classes ON academic_classes.id = students.class_id
            LEFT JOIN academic_shifts ON academic_shifts.id = students.shift_id
            LEFT JOIN academic_sections ON academic_sections.id = students.section_id
            LEFT JOIN academic_groups ON academic_groups.id = students.group_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY (students.roll_no + 0) ASC, students.roll_no ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $head = $students[0] ?? null;
    $class_name   = $head['class_name'] ?? '';
    $shift_name   = $head['shift_name'] ?? '';
    $section_name = $head['section_name'] ?? '';
    if ($class_name === '')   { $cs = $pdo->prepare("SELECT class_name FROM academic_classes WHERE id = ?");     $cs->execute([$g['class_id']]);   $class_name   = $cs->fetchColumn() ?: '-'; }
    if ($shift_name === '')   { $ss = $pdo->prepare("SELECT shift_name FROM academic_shifts WHERE id = ?");      $ss->execute([$g['shift_id']]);   $shift_name   = $ss->fetchColumn() ?: '-'; }
    if ($section_name === '') { $sc = $pdo->prepare("SELECT section_name FROM academic_sections WHERE id = ?"); $sc->execute([$g['section_id']]); $section_name = $sc->fetchColumn() ?: '-'; }

    $group_name = '';
    if (!empty($g['group_id'])) {
        $gs = $pdo->prepare("SELECT group_name FROM academic_groups WHERE id = ?");
        $gs->execute([$g['group_id']]);
        $group_name = $gs->fetchColumn() ?: '';
    }

    $term_name = '';
    if (!empty($g['term_id'])) {
        $ts = $pdo->prepare("SELECT term_name FROM exam_terms WHERE id = ?");
        $ts->execute([$g['term_id']]);
        $term_name = $ts->fetchColumn() ?: '';
    }
    $part_name = '';
    if (!empty($g['part_id'])) {
        $ps = $pdo->prepare("SELECT part_name FROM exam_parts WHERE id = ?");
        $ps->execute([$g['part_id']]);
        $part_name = $ps->fetchColumn() ?: '';
    }
    $prev_sub_id = (int) ($prev_g['subject_id'] ?? 0);
    $active_subject_id = (isset($_GET['subject_id']) && (int) $_GET['subject_id'] > 0) ? (int) $_GET['subject_id'] : (int) ($g['subject_id'] ?? 0);
    $subject_switched = isset($_GET['subject_id']) && ($active_subject_id !== $prev_sub_id);
    $g['subject_id'] = $active_subject_id;
    $_SESSION['mb_generate']['subject_id'] = $active_subject_id;

    $routine_exam_date = '';
    if ($active_subject_id > 0 && !empty($g['term_id'])) {
        try {
            $er_one_st = $pdo->prepare(
                "SELECT exam_date FROM exam_routines
                 WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active'
                 ORDER BY (session_id = ?) DESC, (shift_id = ?) DESC, (section_id = ?) DESC, (part_id = ?) DESC, id DESC LIMIT 1"
            );
            $er_one_st->execute([
                $g['class_id'],
                $g['term_id'],
                $active_subject_id,
                (int) ($g['session_id'] ?? 0),
                (int) ($g['shift_id'] ?? 0),
                (int) ($g['section_id'] ?? 0),
                (int) ($g['part_id'] ?? 0),
            ]);
            $er_raw_d = trim((string) ($er_one_st->fetchColumn() ?: ''));
            if ($er_raw_d !== '' && $er_raw_d !== '0000-00-00' && strtotime($er_raw_d) !== false) {
                $routine_exam_date = date('d M Y', strtotime($er_raw_d));
            }
        } catch (Throwable $e) {}
    }

    if (isset($_GET['exam_date'])) {
        if (!$subject_switched) {
            $active_exam_date = trim((string) $_GET['exam_date']);
            $_SESSION['mb_generate']['exam_date_manual'] = ($active_exam_date === '') ? 1 : 0;
        } else {
            $active_exam_date = $routine_exam_date;
            $_SESSION['mb_generate']['exam_date_manual'] = 0;
        }
    } else {
        $sess_date = trim((string) ($g['exam_date'] ?? ''));
        if (!empty($g['exam_date_manual']) || $sess_date !== '') {
            $active_exam_date = $sess_date;
        } else {
            $active_exam_date = $routine_exam_date;
        }
    }
    $g['exam_date'] = $active_exam_date;
    $_SESSION['mb_generate']['exam_date'] = $active_exam_date;

    $out_sub_sql = "SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active'";
    $out_sub_params = [$g['class_id']];
    if (!empty($g['group_id'])) {
        $out_sub_sql .= " AND (group_id IS NULL OR group_id = 0 OR group_id = ?)";
        $out_sub_params[] = (int) $g['group_id'];
    }
    $out_sub_sql .= " ORDER BY sort_order ASC, id ASC";
    $out_sub_st = $pdo->prepare($out_sub_sql);
    $out_sub_st->execute($out_sub_params);
    $out_subjects = $out_sub_st->fetchAll(PDO::FETCH_ASSOC);

    $subject_name = '';
    $subject_code = '';
    $subject_full_marks = null;
    if (!empty($g['subject_id'])) {
        $subs = $pdo->prepare("SELECT subject_name, subject_code, full_marks FROM academic_subjects WHERE id = ?");
        $subs->execute([$g['subject_id']]);
        $sub_row = $subs->fetch(PDO::FETCH_ASSOC) ?: [];
        $subject_name = trim((string) ($sub_row['subject_name'] ?? ''));
        $subject_code = trim((string) ($sub_row['subject_code'] ?? ''));
        if (isset($sub_row['full_marks']) && $sub_row['full_marks'] !== null && $sub_row['full_marks'] !== '') {
            $subject_full_marks = (float) $sub_row['full_marks'];
        }
        if ($students) {
            require_once __DIR__ . '/../config/subject_religion.php';
            $sub_rel = sr_subject_map($pdo, [(int) $g['subject_id']])[(int) $g['subject_id']] ?? '';
            if ($sub_rel !== '') {
                $students = array_values(array_filter($students, static fn($st) => sr_applicable($sub_rel, $st['religion'] ?? '')));
            }
        }
    }

    // exam_assign_subjects থেকে Full Marks এবং Pass Marks লোড (part_id না থাকলে Subject-level Full/Pass Mark)
    $full_marks = $subject_full_marks;
    $pass_marks = null;
    $mb_hide_oral = false;
    if (!empty($g['term_id']) && !empty($g['class_id'])) {
        require_once __DIR__ . '/../config/report_card_helpers.php';
        rc_ensure_assign_pass_mark_column($pdo);
        try {
            $or_sql = "SELECT eas.part_id, p.part_name, COALESCE(p.part_short_name, '') AS part_short_name
                       FROM exam_assign_subjects eas
                       INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                       WHERE eas.class_id = ? AND eas.term_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0";
            $or_params = [(int) $g['class_id'], (int) $g['term_id']];
            if (!empty($g['subject_id'])) {
                $or_sql .= ' AND eas.subject_id = ?';
                $or_params[] = (int) $g['subject_id'];
            }
            $or_st = $pdo->prepare($or_sql);
            $or_st->execute($or_params);
            $has_oral_bs = false;
            foreach ($or_st->fetchAll(PDO::FETCH_ASSOC) as $or_r) {
                if (rc_match_component_key((string) ($or_r['part_name'] ?? ''), (string) ($or_r['part_short_name'] ?? '')) === 'oral') {
                    $has_oral_bs = true;
                    break;
                }
            }
            $mb_hide_oral = !$has_oral_bs;
        } catch (Throwable $e) {}
    }
    if (!empty($g['term_id']) && !empty($g['subject_id'])) {
        try {
            $sel_pid_bs = (int) ($g['part_id'] ?? 0);
            if ($sel_pid_bs > 0) {
                $fm_stmt = $pdo->prepare("SELECT full_mark_exam, full_mark_subject, pass_mark_subject, pass_mark_exam FROM exam_assign_subjects WHERE class_id = ? AND term_id = ? AND part_id = ? AND subject_id = ? AND status = 'Active' AND full_mark_exam > 0 LIMIT 1");
                $fm_stmt->execute([$g['class_id'], $g['term_id'], $sel_pid_bs, $g['subject_id']]);
                $fm_row = $fm_stmt->fetch(PDO::FETCH_ASSOC);
                if ($fm_row) {
                    $cand_fm = ($fm_row['full_mark_exam'] ?? null) ?: ($fm_row['full_mark_subject'] ?? null);
                    if ($cand_fm !== null) { $full_marks = (float) $cand_fm; }
                    if (isset($fm_row['pass_mark_exam']) && $fm_row['pass_mark_exam'] !== null && (float) $fm_row['pass_mark_exam'] > 0) {
                        $pass_marks = (float) $fm_row['pass_mark_exam'];
                    } elseif (isset($fm_row['pass_mark_subject']) && $fm_row['pass_mark_subject'] !== null) {
                        $pass_marks = (float) $fm_row['pass_mark_subject'];
                    }
                }
            } else {
                $fm_stmt2 = $pdo->prepare("SELECT MAX(full_mark_subject) AS full_mark_subject, MAX(pass_mark_subject) AS pass_mark_subject, SUM(full_mark_exam) AS sum_exam FROM exam_assign_subjects WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active' AND full_mark_exam > 0");
                $fm_stmt2->execute([$g['class_id'], $g['term_id'], $g['subject_id']]);
                $fm_row = $fm_stmt2->fetch(PDO::FETCH_ASSOC);
                if ($fm_row && ((float) ($fm_row['full_mark_subject'] ?? 0) > 0 || (float) ($fm_row['sum_exam'] ?? 0) > 0)) {
                    $cand_fm = ((float) ($fm_row['full_mark_subject'] ?? 0) > 0) ? (float) $fm_row['full_mark_subject'] : (float) $fm_row['sum_exam'];
                    $full_marks = $cand_fm;
                    if ($fm_row['pass_mark_subject'] !== null && $fm_row['pass_mark_subject'] !== '') {
                        $pass_marks = (float) $fm_row['pass_mark_subject'];
                    }
                }
            }
        } catch (Throwable $e) {
            // exam_assign_subjects না থাকলে বিষয়ভিত্তিক পূর্ণমান ব্যবহার
        }
    }

    $sess_s = $pdo->prepare("SELECT session_name FROM academic_sessions WHERE id = ?");
    $sess_s->execute([$g['session_id']]);
    $sheet_session_name = $sess_s->fetchColumn() ?: date('Y');

    $eff_ori = ($opt_ori === 'auto') ? ($marks_templates[$opt_tpl]['ori'] ?? 'portrait') : $opt_ori;
    $inst_ctx = ebs_resolve_institute($pdo, $institute, $branch, $fr_bid2);
    ?>
    <?php echo ebs_css($opt_paper, $eff_ori); ?>

    <div class="no-print card-custom py-2 px-3 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <a href="index.php?page=result_marks_entry_blank_sheet" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left me-1"></i> Back</a>
        <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="page" value="result_marks_entry_blank_sheet">
            <input type="hidden" name="view" value="output">
            <label class="small fw-bold mb-0">Template:</label>
            <select name="template" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($marks_templates as $tk => $tmeta): ?>
                    <option value="<?php echo mbv($tk); ?>"<?php echo $opt_tpl === $tk ? ' selected' : ''; ?>><?php echo mbv($tmeta['name']); ?> (<?php echo mbv($tmeta['badge']); ?>)</option>
                <?php endforeach; ?>
            </select>
            <select name="subject_id" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="var ed = this.form.querySelector('input[name=\'exam_date\']'); if (ed) { ed.value = ''; } this.form.submit();" title="Subject">
                <?php foreach ($out_subjects as $osub): ?>
                    <option value="<?php echo (int) $osub['id']; ?>"<?php echo $active_subject_id === (int) $osub['id'] ? ' selected' : ''; ?>><?php echo mbv($osub['subject_name']); ?></option>
                <?php endforeach; ?>
            </select>
            <input type="text" name="exam_date" value="<?php echo mbv($active_exam_date); ?>" placeholder="Exam Date" data-fp-format="d M Y" autocomplete="off" class="form-control form-control-sm" style="width:130px;" onchange="this.form.submit()" title="Exam Date (প্রিন্ট দেওয়ার আগে চাইলে পরিবর্তন করতে পারেন)">
            <select name="paper_size" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Paper Size">
                <?php foreach (['A4', 'Legal', 'Letter'] as $ps): ?>
                    <option value="<?php echo $ps; ?>"<?php echo $opt_paper === $ps ? ' selected' : ''; ?>><?php echo $ps; ?></option>
                <?php endforeach; ?>
            </select>
            <select name="date_format" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Date Format / স্টাইল">
                <?php foreach ($date_formats as $dfk => $dflbl): ?>
                    <option value="<?php echo mbv($dfk); ?>"<?php echo $opt_df === $dfk ? ' selected' : ''; ?>><?php echo mbv($dflbl); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="ori" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Orientation">
                <option value="auto"<?php echo $opt_ori === 'auto' ? ' selected' : ''; ?>>Auto (<?php echo ucfirst($marks_templates[$opt_tpl]['ori'] ?? 'portrait'); ?>)</option>
                <option value="portrait"<?php echo $opt_ori === 'portrait' ? ' selected' : ''; ?>>Portrait</option>
                <option value="landscape"<?php echo $opt_ori === 'landscape' ? ' selected' : ''; ?>>Landscape</option>
            </select>
            <select name="color_mode" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Color Mode">
                <option value="color"<?php echo $opt_col === 'color' ? ' selected' : ''; ?>>Color</option>
                <option value="grayscale"<?php echo $opt_col === 'grayscale' ? ' selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <?php if ($can_pow_tog): ?>
                <select name="show_powered_by" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Powered by TechTeam">
                    <option value="1"<?php echo $opt_pow === 1 ? ' selected' : ''; ?>>Powered by: ON</option>
                    <option value="0"<?php echo $opt_pow === 0 ? ' selected' : ''; ?>>Powered by: OFF</option>
                </select>
            <?php elseif ($brand_pol === 'force_on'): ?>
                <span class="badge bg-light text-secondary border"><i class="fa-solid fa-lock me-1"></i>Powered by: Locked ON</span>
            <?php endif; ?>
            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" onclick="var p=document.getElementById('mbOutColsPanel'); if(p){p.style.display=p.style.display==='none'?'':'none';}">
                <i class="fa-solid fa-table-columns me-1"></i> Select Columns
            </button>
            <button type="button" class="btn btn-primary btn-sm fw-bold px-3" style="background:#1e3a8a;" onclick="window.print()">
                <i class="fa-solid fa-print me-1"></i> Print / Save PDF
            </button>
        </form>
    </div>
    <div id="mbOutColsPanel" class="no-print card-custom py-2 px-3 mb-3 bg-light" style="<?php echo $opt_tpl === 'custom_columns' ? '' : 'display:none;'; ?>">
        <form method="GET" action="index.php" id="mbOutColsForm">
            <input type="hidden" name="page" value="result_marks_entry_blank_sheet">
            <input type="hidden" name="view" value="output">
            <input type="hidden" name="template" value="custom_columns">
            <input type="hidden" name="mb_cols_present" value="1">
            <input type="hidden" name="subject_id" value="<?php echo (int) $active_subject_id; ?>">
            <input type="hidden" name="exam_date" value="<?php echo mbv($active_exam_date); ?>">
            <input type="hidden" name="paper_size" value="<?php echo mbv($opt_paper); ?>">
            <input type="hidden" name="date_format" value="<?php echo mbv($opt_df); ?>">
            <input type="hidden" name="ori" value="<?php echo mbv($opt_ori); ?>">
            <input type="hidden" name="color_mode" value="<?php echo mbv($opt_col); ?>">
            <?php if ($can_pow_tog): ?><input type="hidden" name="show_powered_by" value="<?php echo (int) $opt_pow; ?>"><?php endif; ?>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <span class="fw-bold small text-primary"><i class="fa-solid fa-table-columns me-1"></i> Custom Blank Sheet Columns (কলাম নির্বাচন)</span>
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size:11px;" onclick="mbApplyColPreset('mbOutColsForm',['formative','written','oral','monthly','total'],true)">Client Preset (Formative, Written, Oral, Monthly, Total)</button>
                    <button type="submit" class="btn btn-primary btn-sm py-0 px-3 fw-bold" style="background:#1e3a8a;">Apply Columns</button>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($mb_out_catalog as $ck => $cmeta): ?>
                    <div class="form-check form-check-inline m-0">
                        <input class="form-check-input mb-col-chk" type="checkbox" name="mb_cols[]" id="mb_ocol_<?php echo mbv($ck); ?>" value="<?php echo mbv($ck); ?>" <?php echo in_array($ck, $opt_cols, true) ? 'checked' : ''; ?>>
                        <label class="form-check-label small" for="mb_ocol_<?php echo mbv($ck); ?>"><?php echo mbv($cmeta['label']); ?></label>
                    </div>
                <?php endforeach; ?>
            </div>
        </form>
    </div>

    <?php echo ebs_render_marks_sheet([
        'template'        => $opt_tpl,
        'inst'            => $inst_ctx,
        'students'        => $students,
        'session_name'    => $sheet_session_name,
        'class_name'      => $class_name,
        'shift_name'      => $shift_name,
        'section_name'    => $section_name,
        'group_name'      => $group_name,
        'term_name'       => $term_name,
        'part_name'       => $part_name,
        'subject_name'    => $subject_name,
        'subject_code'    => $subject_code,
        'full_marks'      => $full_marks,
        'pass_marks'      => $pass_marks,
        'examiner_name'   => trim((string) ($g['examiner_name'] ?? '')),
        'exam_date'       => trim((string) ($g['exam_date'] ?? '')),
        'date_format'     => $opt_df,
        'color_mode'      => $opt_col,
        'show_powered_by' => ($opt_pow === 1),
        'custom_columns'  => $opt_cols,
        'custom_catalog'  => $mb_out_catalog,
        'hide_oral'       => $mb_hide_oral,
    ]); ?>

<?php else: ?>
    <!-- ================= CONFIG VIEW ================= -->
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3 flex-wrap gap-2">
            <div>
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-file-pen text-primary me-2"></i>Marks Entry Blank Sheet</h6>
                <small class="text-muted">ফিল্টার ও NCTB/প্রাইভেট নম্বর ফর্দ টেম্পলেট নির্বাচন করুন — প্রিভিউ পেজ থেকেও সব টেম্পলেট যাচাই করে প্রিন্ট দিতে পারবেন।</small>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if ($prev_g): ?>
                    <a href="index.php?page=result_marks_entry_blank_sheet&reset=1" class="btn btn-outline-secondary btn-sm fw-semibold" title="সব ফিল্টার ও ডিফল্ট মান রিসেট করুন">
                        <i class="fa-solid fa-rotate-left me-1"></i> রিসেট
                    </a>
                    <a href="index.php?page=result_marks_entry_blank_sheet&view=output" class="btn btn-outline-primary btn-sm fw-semibold">
                        <i class="fa-solid fa-eye me-1"></i> সর্বশেষ প্রিভিউ দেখুন
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($mb_err): ?><div class="alert alert-danger py-2"><?php echo mbv($mb_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=result_marks_entry_blank_sheet" data-no-class-scope>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="exam_date_manual" id="mbbExamDateManual" value="0">
            <div class="row g-3 mb-4">
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Session <span class="text-danger">*</span></label>
                    <select name="session_id" id="mbbSessionSelect" class="form-select form-select-sm" required onchange="onMbbSessionChange()">
                        <option value="">Select Session</option>
                        <?php $def_sid = $current_session_id; ?>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $def_sid ? 'selected' : ''; ?>><?php echo mbv($s['session_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="mbbClassSelect" class="form-select form-select-sm" required onchange="onMbbClassChange()">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo mbv($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Shift <span class="text-danger">*</span></label>
                    <select name="shift_id" id="mbbShiftSelect" class="form-select form-select-sm" required onchange="onMbbShiftChange()">
                        <option value="">Select Class first</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Section <span class="text-danger">*</span></label>
                    <select name="section_id" id="mbbSectionSelect" class="form-select form-select-sm" required onchange="onMbbSectionChange()">
                        <option value="">Select Shift first</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Group <span class="text-danger">*</span></label>
                    <select name="group_id" id="mbbGroupSelect" class="form-select form-select-sm" required onchange="onMbbGroupChange()">
                        <option value="0">All Group</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Term <span class="text-danger">*</span></label>
                    <select name="term_id" id="mbbTermSelect" class="form-select form-select-sm" required onchange="onMbbTermChange()">
                        <option value="">Select Term</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Part</label>
                    <select name="part_id" id="mbbPartSelect" class="form-select form-select-sm" onchange="onMbbPartChange()">
                        <option value="">Select Exam Part</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="mbbSubjectSelect" class="form-select form-select-sm" required onchange="onMbSubjectChange()">
                        <option value="">Select Subject</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Examiner Name (ঐচ্ছিক)</label>
                    <input type="text" name="examiner_name" class="form-control form-control-sm" placeholder="পরীক্ষকের নাম" value="">
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Date (ঐচ্ছিক)</label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="exam_date" id="mbbExamDateInput" data-fp-format="d M Y" autocomplete="off" class="form-control form-control-sm" placeholder="যেমন: 29 Nov 2026" value="">
                        <button type="button" class="btn btn-outline-secondary" onclick="clearMbbDate()" title="তারিখ মুছুন"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </div>
                <?php $cfg_tpl = 'nctb_board'; $cfg_paper = 'A4'; $cfg_col = 'color'; $cfg_df = 'd M Y'; ?>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Paper Size</label>
                    <select name="paper_size" data-ss="off" class="form-select form-select-sm">
                        <?php foreach (['A4', 'Legal', 'Letter'] as $ps): ?>
                            <option value="<?php echo $ps; ?>"<?php echo $cfg_paper === $ps ? ' selected' : ''; ?>><?php echo $ps; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Print Mode</label>
                    <select name="color_mode" data-ss="off" class="form-select form-select-sm">
                        <option value="color"<?php echo $cfg_col === 'color' ? ' selected' : ''; ?>>Color (রঙিন)</option>
                        <option value="grayscale"<?php echo $cfg_col === 'grayscale' ? ' selected' : ''; ?>>Grayscale (সাদা-কালো B&amp;W)</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Date Format (স্টাইল)</label>
                    <select name="date_format" data-ss="off" class="form-select form-select-sm">
                        <?php foreach ($date_formats as $dfk => $dflbl): ?>
                            <option value="<?php echo mbv($dfk); ?>"<?php echo $cfg_df === $dfk ? ' selected' : ''; ?>><?php echo mbv($dflbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Choose Template</label>
                    <select name="template" id="mbbTplSelect" data-ss="off" class="form-select form-select-sm" onchange="document.getElementById('mbbCustomColsBox').style.display=this.value==='custom_columns'?'':'none'">
                        <?php foreach ($marks_templates as $tk => $tmeta): ?>
                            <option value="<?php echo mbv($tk); ?>"<?php echo $cfg_tpl === $tk ? ' selected' : ''; ?>><?php echo mbv($tmeta['name'] . ' — ' . $tmeta['badge']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="mbbCustomColsBox" class="border rounded p-3 mb-3 bg-light" style="<?php echo $cfg_tpl === 'custom_columns' ? '' : 'display:none;'; ?>">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                    <span class="fw-bold small text-primary"><i class="fa-solid fa-table-columns me-1"></i> Custom Blank Sheet Columns (কলাম নির্বাচন)</span>
                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2" style="font-size:11px;" onclick="mbApplyColPreset('mbbCustomColsBox',['formative','written','oral','monthly','total'],false)">
                        Client Preset (Formative, Written, Oral, Monthly, Total)
                    </button>
                </div>
                <div class="d-flex flex-wrap gap-3">
                    <?php $cfg_cols = ebs_normalize_marks_columns($mb_opts['custom_columns'] ?? ebs_default_marks_columns(), $mb_col_catalog);
                    foreach ($mb_col_catalog as $ck => $cmeta): ?>
                        <div class="form-check form-check-inline m-0">
                            <input class="form-check-input mb-col-chk" type="checkbox" name="mb_cols[]" id="mb_ccol_<?php echo mbv($ck); ?>" value="<?php echo mbv($ck); ?>" <?php echo in_array($ck, $cfg_cols, true) ? 'checked' : ''; ?>>
                            <label class="form-check-label small" for="mb_ccol_<?php echo mbv($ck); ?>"><?php echo mbv($cmeta['label']); ?></label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="text-end">
                <button type="submit" name="generate_blank_sheet" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;">
                    <i class="fa-solid fa-eye me-1"></i> Preview &amp; Generate
                </button>
            </div>
        </form>
    </div>

    <?php if (!$terms): ?>
        <div class="alert alert-warning mt-3">
            কোনো <strong>Exam Term</strong> সেট করা নেই। ব্ল্যাংক শিট জেনারেট করার আগে
            <a href="index.php?page=result_exam_terms">Exam Terms</a> পেজ থেকে একটা Term যোগ করুন।
        </div>
    <?php endif; ?>

    <?php
    $mbb_payload = [
        'shifts'   => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['shift_name']], $shifts),
        'sections' => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['section_name'], 'class_id' => (int) $r['class_id'], 'shift_id' => (int) $r['shift_id']], $sections),
        'groups'   => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['group_name'], 'class_id' => (int) $r['class_id']], $groups),
        'subjects' => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['subject_name'], 'class_id' => (int) $r['class_id'], 'group_id' => (int) ($r['group_id'] ?? 0)], $subjects),
        'terms'    => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name'], 'session_id' => (int) $r['session_id']], $terms),
        'parts'    => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name'], 'session_id' => (int) $r['session_id']], $parts),
        'routines' => $mb_routine_rows,
        'prev'     => [
            'session_id'       => $current_session_id,
            'class_id'         => 0,
            'shift_id'         => 0,
            'section_id'       => 0,
            'group_id'         => 0,
            'term_id'          => 0,
            'part_id'          => 0,
            'subject_id'       => 0,
            'exam_date'        => '',
            'exam_date_manual' => false,
        ],
    ];
    ?>
    <script>
        var MBB_DATA = <?php echo json_encode($mbb_payload, JSON_UNESCAPED_UNICODE); ?>;

        function mbbSetFpInput(el, val) {
            if (!el) { return; }
            var v = val ? String(val) : '';
            el.value = v;
            if (el._fp) {
                if (v) { el._fp.setDate(v, false); }
                else { el._fp.clear(); }
            }
        }

        function mbbRebuildSelect(sel, items, placeholderText, selectedVal, isDisabled) {
            if (!sel) { return ''; }
            sel.innerHTML = '';
            var ph = document.createElement('option');
            ph.value = (sel.id === 'mbbGroupSelect') ? '0' : '';
            ph.textContent = placeholderText || 'Select';
            sel.appendChild(ph);
            var target = selectedVal != null ? String(selectedVal) : '';
            var found = false;
            items.forEach(function (it) {
                var opt = document.createElement('option');
                opt.value = String(it.id);
                opt.textContent = it.name;
                if (opt.value === target) {
                    opt.selected = true;
                    found = true;
                }
                sel.appendChild(opt);
            });
            sel.disabled = !!isDisabled;
            sel.value = found ? target : ph.value;
            return sel.value;
        }

        function mbbGetIds() {
            return {
                sessionId: Number(document.getElementById('mbbSessionSelect')?.value || 0),
                classId:   Number(document.getElementById('mbbClassSelect')?.value || 0),
                shiftId:   Number(document.getElementById('mbbShiftSelect')?.value || 0),
                sectionId: Number(document.getElementById('mbbSectionSelect')?.value || 0),
                groupId:   Number(document.getElementById('mbbGroupSelect')?.value || 0),
                termId:    Number(document.getElementById('mbbTermSelect')?.value || 0),
                partId:    Number(document.getElementById('mbbPartSelect')?.value || 0),
                subjectId: Number(document.getElementById('mbbSubjectSelect')?.value || 0)
            };
        }

        function mbbClassShifts(classId) {
            if (!classId) { return []; }
            var allowedIds = {}, anySec = false;
            MBB_DATA.sections.forEach(function (sec) {
                if (sec.class_id === classId) {
                    anySec = true;
                    if (sec.shift_id > 0) { allowedIds[sec.shift_id] = true; }
                }
            });
            if (!anySec || Object.keys(allowedIds).length === 0) { return MBB_DATA.shifts.slice(); }
            return MBB_DATA.shifts.filter(function (sh) { return !!allowedIds[sh.id]; });
        }

        function mbbClassShiftSections(classId, shiftId) {
            if (!classId) { return []; }
            return MBB_DATA.sections.filter(function (sec) {
                if (sec.class_id !== classId) { return false; }
                if (shiftId > 0 && sec.shift_id > 0 && sec.shift_id !== shiftId) { return false; }
                return true;
            });
        }

        function mbbClassGroups(classId) {
            if (!classId) { return []; }
            return MBB_DATA.groups.filter(function (g) { return g.class_id === classId; });
        }

        function mbbClassSubjects(classId, groupId) {
            if (!classId) { return []; }
            return MBB_DATA.subjects.filter(function (s) {
                if (s.class_id !== classId) { return false; }
                if (groupId > 0 && s.group_id > 0 && s.group_id !== groupId) { return false; }
                return true;
            });
        }

        function mbbSessionTerms(sessionId) {
            if (!sessionId) { return MBB_DATA.terms.slice(); }
            return MBB_DATA.terms.filter(function (t) { return !t.session_id || t.session_id === sessionId; });
        }

        function mbbSessionParts(sessionId) {
            if (!sessionId) { return MBB_DATA.parts.slice(); }
            return MBB_DATA.parts.filter(function (p) { return !p.session_id || p.session_id === sessionId; });
        }

        function findMbbRoutineDate(ids) {
            if (!ids.classId || !ids.termId || !ids.subjectId) { return ''; }
            var bestScore = -1, bestDate = '';
            MBB_DATA.routines.forEach(function (r) {
                if (r[1] !== ids.classId || r[4] !== ids.termId || r[6] !== ids.subjectId) { return; }
                if (ids.partId > 0 && r[5] > 0 && r[5] !== ids.partId) { return; }
                if (ids.shiftId > 0 && r[2] > 0 && r[2] !== ids.shiftId) { return; }
                if (ids.sectionId > 0 && r[3] > 0 && r[3] !== ids.sectionId) { return; }
                if (ids.sessionId > 0 && r[0] > 0 && r[0] !== ids.sessionId) { return; }
                var score = 0;
                if (r[0] === ids.sessionId && ids.sessionId > 0) { score += 8; }
                if (r[2] === ids.shiftId && ids.shiftId > 0) { score += 4; }
                if (r[3] === ids.sectionId && ids.sectionId > 0) { score += 4; }
                if (r[5] === ids.partId && ids.partId > 0) { score += 2; }
                if (score > bestScore) { bestScore = score; bestDate = r[7]; }
            });
            return bestDate;
        }

        function syncMbbDateFromRoutine(force) {
            var ids = mbbGetIds();
            var dateInput = document.getElementById('mbbExamDateInput');
            var manualEl = document.getElementById('mbbExamDateManual');
            if (!dateInput) { return; }
            if (!force && manualEl && manualEl.value === '1') { return; }
            if (force && manualEl) { manualEl.value = '0'; }
            mbbSetFpInput(dateInput, findMbbRoutineDate(ids));
        }

        function clearMbbDate() {
            var manualEl = document.getElementById('mbbExamDateManual');
            if (manualEl) { manualEl.value = '1'; }
            mbbSetFpInput(document.getElementById('mbbExamDateInput'), '');
        }

        function onMbbSessionChange() {
            var sessionId = Number(document.getElementById('mbbSessionSelect')?.value || 0);
            var clsSel = document.getElementById('mbbClassSelect');
            if (clsSel) { clsSel.value = ''; }
            mbbRebuildSelect(document.getElementById('mbbShiftSelect'), [], 'Select Class first', '', true);
            mbbRebuildSelect(document.getElementById('mbbSectionSelect'), [], 'Select Shift first', '', true);
            mbbRebuildSelect(document.getElementById('mbbGroupSelect'), [], 'All Group', '0', false);
            mbbRebuildSelect(document.getElementById('mbbTermSelect'), mbbSessionTerms(sessionId), 'Select Term', '', false);
            mbbRebuildSelect(document.getElementById('mbbPartSelect'), mbbSessionParts(sessionId), 'Select Exam Part', '', false);
            mbbRebuildSelect(document.getElementById('mbbSubjectSelect'), [], 'Select Class first', '', true);
            mbbSetFpInput(document.getElementById('mbbExamDateInput'), '');
            var manualEl = document.getElementById('mbbExamDateManual');
            if (manualEl) { manualEl.value = '0'; }
        }

        function onMbbClassChange() {
            var classId = Number(document.getElementById('mbbClassSelect')?.value || 0);
            mbbRebuildSelect(document.getElementById('mbbShiftSelect'), mbbClassShifts(classId), classId ? 'Select Shift' : 'Select Class first', '', !classId);
            mbbRebuildSelect(document.getElementById('mbbSectionSelect'), [], classId ? 'Select Shift first' : 'Select Class first', '', true);
            mbbRebuildSelect(document.getElementById('mbbGroupSelect'), mbbClassGroups(classId), 'All Group', '0', false);
            mbbRebuildSelect(document.getElementById('mbbSubjectSelect'), mbbClassSubjects(classId, 0), classId ? 'Select Subject' : 'Select Class first', '', !classId);
            var manualEl = document.getElementById('mbbExamDateManual');
            if (manualEl) { manualEl.value = '0'; }
            mbbSetFpInput(document.getElementById('mbbExamDateInput'), '');
        }

        function onMbbShiftChange() {
            var ids = mbbGetIds();
            var availSecs = (ids.classId && ids.shiftId) ? mbbClassShiftSections(ids.classId, ids.shiftId) : [];
            mbbRebuildSelect(document.getElementById('mbbSectionSelect'), availSecs, ids.shiftId ? 'Select Section' : 'Select Shift first', '', !(ids.classId && ids.shiftId));
            syncMbbDateFromRoutine(false);
        }

        function onMbbSectionChange() {
            syncMbbDateFromRoutine(false);
        }

        function onMbbGroupChange() {
            var ids = mbbGetIds();
            mbbRebuildSelect(document.getElementById('mbbSubjectSelect'), mbbClassSubjects(ids.classId, ids.groupId), ids.classId ? 'Select Subject' : 'Select Class first', '', !ids.classId);
            var manualEl = document.getElementById('mbbExamDateManual');
            if (manualEl) { manualEl.value = '0'; }
            mbbSetFpInput(document.getElementById('mbbExamDateInput'), '');
        }

        function onMbbTermChange() {
            syncMbbDateFromRoutine(true);
        }

        function onMbbPartChange() {
            syncMbbDateFromRoutine(false);
        }

        function onMbSubjectChange() {
            syncMbbDateFromRoutine(true);
        }

        (function initMbbForm() {
            var p = MBB_DATA.prev || {};
            var sid = Number(p.session_id || 0);
            var cid = Number(p.class_id || 0);
            var shid = Number(p.shift_id || 0);
            var secid = Number(p.section_id || 0);
            var gid = Number(p.group_id || 0);
            var tid = Number(p.term_id || 0);
            var pid = Number(p.part_id || 0);
            var subid = Number(p.subject_id || 0);

            var sessSel = document.getElementById('mbbSessionSelect');
            if (sessSel && sid > 0) { sessSel.value = String(sid); }
            mbbRebuildSelect(document.getElementById('mbbTermSelect'), mbbSessionTerms(sid), 'Select Term', tid > 0 ? String(tid) : '', false);
            mbbRebuildSelect(document.getElementById('mbbPartSelect'), mbbSessionParts(sid), 'Select Exam Part', pid > 0 ? String(pid) : '', false);

            var clsSel = document.getElementById('mbbClassSelect');
            if (clsSel) { clsSel.value = cid > 0 ? String(cid) : ''; }

            var chosenShift = mbbRebuildSelect(document.getElementById('mbbShiftSelect'), mbbClassShifts(cid), cid ? 'Select Shift' : 'Select Class first', shid > 0 ? String(shid) : '', !cid);
            var activeShiftId = Number(chosenShift || 0);

            var availSecs = (cid && activeShiftId) ? mbbClassShiftSections(cid, activeShiftId) : [];
            mbbRebuildSelect(document.getElementById('mbbSectionSelect'), availSecs, activeShiftId ? 'Select Section' : (cid ? 'Select Shift first' : 'Select Class first'), secid > 0 ? String(secid) : '', !(cid && activeShiftId));

            var chosenGrp = mbbRebuildSelect(document.getElementById('mbbGroupSelect'), mbbClassGroups(cid), 'All Group', gid > 0 ? String(gid) : '0', false);
            var activeGrpId = Number(chosenGrp || 0);

            mbbRebuildSelect(document.getElementById('mbbSubjectSelect'), mbbClassSubjects(cid, activeGrpId), cid ? 'Select Subject' : 'Select Class first', subid > 0 ? String(subid) : '', !cid);

            var dateInput = document.getElementById('mbbExamDateInput');
            var manualEl = document.getElementById('mbbExamDateManual');
            if (dateInput) {
                dateInput.addEventListener('change', function () {
                    if (manualEl) { manualEl.value = '1'; }
                });
                dateInput.addEventListener('input', function () {
                    if (manualEl) { manualEl.value = '1'; }
                });
            }
        })();
    </script>
<?php endif; ?>
