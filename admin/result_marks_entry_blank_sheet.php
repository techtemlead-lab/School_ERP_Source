<?php
// admin/result_marks_entry_blank_sheet.php - Result Module > Result Reports > Marks Entry Blank Sheet
// ৪টি বাংলাদেশি সরকারি/প্রাইভেট স্ট্যান্ডার্ড টেম্পলেট (NCTB CQ/MCQ/Practical, Private CA/CT,
// Figure & Words Mark Foil, Dual-Column High Capacity) ও লাইভ প্রিভিউ/প্রিন্ট কন্ট্রোলসহ নম্বর ফর্দ।

require_once __DIR__ . '/../config/exam_blank_sheet_helper.php';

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
$brand_pol       = erp_branding_surface_policy('marks_blank_sheet');
$can_pow_tog     = ($brand_pol === 'allow');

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
        'session_id'    => $f_session_id,
        'class_id'      => $f_class_id,
        'group_id'      => (int) ($_POST['group_id'] ?? 0),
        'shift_id'      => $f_shift_id,
        'section_id'    => $f_section_id,
        'term_id'       => $f_term_id,
        'part_id'       => (int) ($_POST['part_id'] ?? 0),
        'subject_id'    => $f_subject_id,
        'examiner_name' => trim((string) ($_POST['examiner_name'] ?? '')),
        'exam_date'     => (function () use ($pdo, $f_class_id, $f_term_id, $f_shift_id, $f_section_id, $f_subject_id): string {
            $raw_d = trim((string) ($_POST['exam_date'] ?? ''));
            if ($raw_d !== '' || empty($f_subject_id) || empty($f_term_id)) { return $raw_d; }
            try {
                $er_p_st = $pdo->prepare("SELECT exam_date FROM exam_routines WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active' ORDER BY (shift_id = ?) DESC, (section_id = ?) DESC, id DESC LIMIT 1");
                $er_p_st->execute([$f_class_id, $f_term_id, $f_subject_id, $f_shift_id, $f_section_id]);
                $er_raw = trim((string) ($er_p_st->fetchColumn() ?: ''));
                if ($er_raw !== '' && $er_raw !== '0000-00-00' && strtotime($er_raw) !== false) {
                    return date('d M Y', strtotime($er_raw));
                }
            } catch (Throwable $e) {}
            return '';
        })(),
    ];
    $_SESSION['mb_opts'] = [
        'template'        => isset($marks_templates[$tpl_in]) ? $tpl_in : 'nctb_board',
        'paper'           => in_array($paper_in, ['A4', 'Legal', 'Letter'], true) ? $paper_in : 'A4',
        'ori'             => 'auto',
        'color_mode'      => $col_in,
        'date_format'     => isset($date_formats[$_POST['date_format'] ?? '']) ? (string) $_POST['date_format'] : 'd M Y',
        'show_powered_by' => 1,
    ];
    header('Location: index.php?page=result_marks_entry_blank_sheet&view=output');
    exit();
}

$mb_opts = is_array($_SESSION['mb_opts'] ?? null) ? $_SESSION['mb_opts'] : [];
$date_formats = ebs_date_formats();
$opt_tpl = isset($_GET['template']) && isset($marks_templates[$_GET['template']])
    ? (string) $_GET['template']
    : (isset($marks_templates[$mb_opts['template'] ?? '']) ? (string) $mb_opts['template'] : 'nctb_board');
$opt_paper = isset($_GET['paper_size']) && in_array($_GET['paper_size'], ['A4', 'Legal', 'Letter'], true)
    ? (string) $_GET['paper_size']
    : (in_array($mb_opts['paper'] ?? '', ['A4', 'Legal', 'Letter'], true) ? (string) $mb_opts['paper'] : 'A4');
$opt_ori = isset($_GET['ori']) && in_array($_GET['ori'], ['auto', 'portrait', 'landscape'], true)
    ? (string) $_GET['ori']
    : (in_array($mb_opts['ori'] ?? '', ['auto', 'portrait', 'landscape'], true) ? (string) $mb_opts['ori'] : 'auto');
$opt_col = isset($_GET['color_mode'])
    ? (($_GET['color_mode'] === 'grayscale') ? 'grayscale' : 'color')
    : ((($mb_opts['color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color');
$opt_df = isset($_GET['date_format']) && isset($date_formats[$_GET['date_format']])
    ? (string) $_GET['date_format']
    : (isset($date_formats[$mb_opts['date_format'] ?? '']) ? (string) $mb_opts['date_format'] : 'd M Y');
$opt_pow = $can_pow_tog
    ? (isset($_GET['show_powered_by']) ? (!empty($_GET['show_powered_by']) ? 1 : 0) : (!array_key_exists('show_powered_by', $mb_opts) || !empty($mb_opts['show_powered_by']) ? 1 : 0))
    : 1;
$_SESSION['mb_opts'] = [
    'template'        => $opt_tpl,
    'paper'           => $opt_paper,
    'ori'             => $opt_ori,
    'color_mode'      => $opt_col,
    'date_format'     => $opt_df,
    'show_powered_by' => $opt_pow,
];

$mb_routines_raw = $pdo->query("SELECT class_id, term_id, subject_id, exam_date FROM exam_routines WHERE status = 'Active'")->fetchAll(PDO::FETCH_ASSOC);
$mb_routine_lookup = [];
foreach ($mb_routines_raw as $rr) {
    $r_d = trim((string) ($rr['exam_date'] ?? ''));
    if ($r_d !== '' && $r_d !== '0000-00-00' && strtotime($r_d) !== false) {
        $mb_routine_lookup[$rr['class_id'] . '_' . $rr['term_id'] . '_' . $rr['subject_id']] = date('d M Y', strtotime($r_d));
    }
}

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY shift_name ASC")->fetchAll();
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE status = 'Active' ORDER BY section_name ASC")->fetchAll();
$groups   = $pdo->query("SELECT id, group_name, class_id FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();
$subjects = $pdo->query("SELECT id, subject_name, class_id FROM academic_subjects WHERE status = 'Active' ORDER BY sort_order ASC, id ASC")->fetchAll();
$terms    = $current_session_id
    ? $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC")
    : null;
if ($terms) { $terms->execute([$current_session_id]); $terms = $terms->fetchAll(); } else { $terms = []; }
$parts = $current_session_id
    ? $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC")
    : null;
if ($parts) { $parts->execute([$current_session_id]); $parts = $parts->fetchAll(); } else { $parts = []; }

$view = $_GET['view'] ?? 'config';
$prev_g = is_array($_SESSION['mb_generate'] ?? null) ? $_SESSION['mb_generate'] : [];
?>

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
            $er_one_st = $pdo->prepare("SELECT exam_date FROM exam_routines WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active' ORDER BY (shift_id = ?) DESC, (section_id = ?) DESC, id DESC LIMIT 1");
            $er_one_st->execute([$g['class_id'], $g['term_id'], $active_subject_id, (int) ($g['shift_id'] ?? 0), (int) ($g['section_id'] ?? 0)]);
            $er_raw_d = trim((string) ($er_one_st->fetchColumn() ?: ''));
            if ($er_raw_d !== '' && $er_raw_d !== '0000-00-00' && strtotime($er_raw_d) !== false) {
                $routine_exam_date = date('d M Y', strtotime($er_raw_d));
            }
        } catch (Throwable $e) {}
    }

    if (isset($_GET['exam_date']) && trim((string) $_GET['exam_date']) !== '' && !$subject_switched) {
        $active_exam_date = trim((string) $_GET['exam_date']);
    } else {
        $active_exam_date = $routine_exam_date !== '' ? $routine_exam_date : ($subject_switched ? '' : trim((string) ($g['exam_date'] ?? '')));
    }
    $g['exam_date'] = $active_exam_date;
    $_SESSION['mb_generate']['exam_date'] = $active_exam_date;

    $out_sub_st = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
    $out_sub_st->execute([$g['class_id']]);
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

    // exam_assign_subjects থেকে Full Marks এবং Pass Marks লোড
    $full_marks = $subject_full_marks;
    $pass_marks = null;
    if (!empty($g['term_id']) && !empty($g['subject_id'])) {
        try {
            $fm_stmt = $pdo->prepare("SELECT full_mark_exam, full_mark_subject, pass_mark_exam FROM exam_assign_subjects WHERE class_id = ? AND term_id = ? AND part_id = ? AND subject_id = ? AND status = 'Active' LIMIT 1");
            $fm_stmt->execute([$g['class_id'], $g['term_id'], (int) ($g['part_id'] ?? 0), $g['subject_id']]);
            $fm_row = $fm_stmt->fetch(PDO::FETCH_ASSOC);
            if (!$fm_row && empty($g['part_id'])) {
                $fm_stmt2 = $pdo->prepare("SELECT full_mark_exam, full_mark_subject, pass_mark_exam FROM exam_assign_subjects WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active' LIMIT 1");
                $fm_stmt2->execute([$g['class_id'], $g['term_id'], $g['subject_id']]);
                $fm_row = $fm_stmt2->fetch(PDO::FETCH_ASSOC);
            }
            if ($fm_row) {
                $cand_fm = ($fm_row['full_mark_exam'] ?? null) ?: ($fm_row['full_mark_subject'] ?? null);
                if ($cand_fm !== null) { $full_marks = (float) $cand_fm; }
                if (isset($fm_row['pass_mark_exam']) && $fm_row['pass_mark_exam'] !== null) {
                    $pass_marks = (float) $fm_row['pass_mark_exam'];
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
            <button type="button" class="btn btn-primary btn-sm fw-bold px-3" style="background:#1e3a8a;" onclick="window.print()">
                <i class="fa-solid fa-print me-1"></i> Print / Save PDF
            </button>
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
    ]); ?>

<?php else: ?>
    <!-- ================= CONFIG VIEW ================= -->
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3 flex-wrap gap-2">
            <div>
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-file-pen text-primary me-2"></i>Marks Entry Blank Sheet</h6>
                <small class="text-muted">ফিল্টার ও NCTB/প্রাইভেট নম্বর ফর্দ টেম্পলেট নির্বাচন করুন — প্রিভিউ পেজ থেকেও সব টেম্পলেট যাচাই করে প্রিন্ট দিতে পারবেন।</small>
            </div>
            <?php if ($prev_g): ?>
                <a href="index.php?page=result_marks_entry_blank_sheet&view=output" class="btn btn-outline-primary btn-sm fw-semibold">
                    <i class="fa-solid fa-eye me-1"></i> সর্বশেষ প্রিভিউ দেখুন
                </a>
            <?php endif; ?>
        </div>

        <?php if ($mb_err): ?><div class="alert alert-danger py-2"><?php echo mbv($mb_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=result_marks_entry_blank_sheet">
            <?php echo csrf_field(); ?>
            <div class="row g-3 mb-4">
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Session <span class="text-danger">*</span></label>
                    <select name="session_id" class="form-select form-select-sm" required>
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $s): ?>
                            <?php $def_sid = !empty($prev_g['session_id']) ? (int) $prev_g['session_id'] : $current_session_id; ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $def_sid ? 'selected' : ''; ?>><?php echo mbv($s['session_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="mbbClassSelect" class="form-select form-select-sm" required onchange="filterMbbDependents()">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) ($prev_g['class_id'] ?? 0) === (int) $c['id'] ? 'selected' : ''; ?>><?php echo mbv($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Shift <span class="text-danger">*</span></label>
                    <select name="shift_id" id="mbbShiftSelect" class="form-select form-select-sm" required onchange="filterMbbDependents()">
                        <option value="">Select Shift</option>
                        <?php foreach ($shifts as $sh): ?>
                            <option value="<?php echo (int) $sh['id']; ?>" <?php echo (int) ($prev_g['shift_id'] ?? 0) === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo mbv($sh['shift_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Section <span class="text-danger">*</span></label>
                    <select name="section_id" id="mbbSectionSelect" class="form-select form-select-sm" required disabled>
                        <option value="">Select Class first</option>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" <?php echo (int) ($prev_g['section_id'] ?? 0) === (int) $sec['id'] ? 'selected' : ''; ?> hidden><?php echo mbv($sec['section_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Group <span class="text-danger">*</span></label>
                    <select name="group_id" id="mbbGroupSelect" class="form-select form-select-sm" required>
                        <option value="0">All Group</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo (int) $g['id']; ?>" data-class="<?php echo (int) $g['class_id']; ?>" <?php echo (int) ($prev_g['group_id'] ?? 0) === (int) $g['id'] ? 'selected' : ''; ?>><?php echo mbv($g['group_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Term <span class="text-danger">*</span></label>
                    <select name="term_id" class="form-select form-select-sm" required>
                        <option value="">Select Term</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) ($prev_g['term_id'] ?? 0) === (int) $t['id'] ? 'selected' : ''; ?>><?php echo mbv($t['term_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Part</label>
                    <select name="part_id" class="form-select form-select-sm">
                        <option value="">Select Exam Part</option>
                        <?php foreach ($parts as $p): ?>
                            <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) ($prev_g['part_id'] ?? 0) === (int) $p['id'] ? 'selected' : ''; ?>><?php echo mbv($p['part_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="mbbSubjectSelect" class="form-select form-select-sm" required onchange="onMbSubjectChange()">
                        <option value="">Select Subject</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['id']; ?>" data-class="<?php echo (int) $sub['class_id']; ?>" <?php echo (int) ($prev_g['subject_id'] ?? 0) === (int) $sub['id'] ? 'selected' : ''; ?>><?php echo mbv($sub['subject_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Examiner Name (ঐচ্ছিক)</label>
                    <input type="text" name="examiner_name" class="form-control form-control-sm" placeholder="পরীক্ষকের নাম" value="<?php echo mbv($prev_g['examiner_name'] ?? ''); ?>">
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Date (ঐচ্ছিক)</label>
                    <input type="text" name="exam_date" id="mbbExamDateInput" data-fp-format="d M Y" autocomplete="off" class="form-control form-control-sm" placeholder="যেমন: 29 Nov 2026" value="<?php echo mbv($prev_g['exam_date'] ?? ''); ?>">
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Paper Size</label>
                    <select name="paper_size" data-ss="off" class="form-select form-select-sm">
                        <?php foreach (['A4', 'Legal', 'Letter'] as $ps): ?>
                            <option value="<?php echo $ps; ?>"<?php echo $opt_paper === $ps ? ' selected' : ''; ?>><?php echo $ps; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Print Mode</label>
                    <select name="color_mode" data-ss="off" class="form-select form-select-sm">
                        <option value="color"<?php echo $opt_col === 'color' ? ' selected' : ''; ?>>Color (রঙিন)</option>
                        <option value="grayscale"<?php echo $opt_col === 'grayscale' ? ' selected' : ''; ?>>Grayscale (সাদা-কালো B&amp;W)</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Date Format (স্টাইল)</label>
                    <select name="date_format" data-ss="off" class="form-select form-select-sm">
                        <?php foreach ($date_formats as $dfk => $dflbl): ?>
                            <option value="<?php echo mbv($dfk); ?>"<?php echo $opt_df === $dfk ? ' selected' : ''; ?>><?php echo mbv($dflbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Choose Template</label>
                    <select name="template" data-ss="off" class="form-select form-select-sm">
                        <?php foreach ($marks_templates as $tk => $tmeta): ?>
                            <option value="<?php echo mbv($tk); ?>"<?php echo $opt_tpl === $tk ? ' selected' : ''; ?>><?php echo mbv($tmeta['name'] . ' — ' . $tmeta['badge']); ?></option>
                        <?php endforeach; ?>
                    </select>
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
            এই সেশনের জন্য কোনো <strong>Exam Term</strong> সেট করা নেই। ব্ল্যাংক শিট জেনারেট করার আগে
            <a href="index.php?page=result_exam_terms">Exam Terms</a> পেজ থেকে একটা Term যোগ করুন।
        </div>
    <?php endif; ?>

    <script>
        function filterMbbDependents() {
            const classId = document.getElementById('mbbClassSelect').value;
            const shiftId = document.getElementById('mbbShiftSelect').value;

            const secSelect = document.getElementById('mbbSectionSelect');
            secSelect.disabled = !classId;
            Array.from(secSelect.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classOk = !!classId && opt.dataset.class === classId;
                const shiftOk = !shiftId || !opt.dataset.shift || opt.dataset.shift === '0' || opt.dataset.shift === shiftId;
                opt.hidden = !(classOk && shiftOk);
            });
            secSelect.options[0].textContent = classId ? 'Select Section' : 'Select Class first';
            if (secSelect.value && Array.from(secSelect.options).find(o => o.value === secSelect.value)?.hidden) {
                secSelect.value = '';
            }

            const grpSelect = document.getElementById('mbbGroupSelect');
            Array.from(grpSelect.options).forEach(opt => {
                if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
                opt.hidden = !!classId && opt.dataset.class !== classId;
            });
            if (grpSelect.value && Array.from(grpSelect.options).find(o => o.value === grpSelect.value)?.hidden) {
                grpSelect.value = '0';
            }

            const subSelect = document.getElementById('mbbSubjectSelect');
            Array.from(subSelect.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = !!classId && opt.dataset.class !== classId;
            });
            if (subSelect.value && Array.from(subSelect.options).find(o => o.value === subSelect.value)?.hidden) {
                subSelect.value = '';
            }
        }
        var MB_ROUTINES = <?php echo json_encode($mb_routine_lookup); ?>;
        function onMbSubjectChange() {
            var classSelect = document.getElementById('mbbClassSelect');
            var classId = classSelect ? classSelect.value : '';
            var termSelect = document.querySelector('select[name="term_id"]');
            var termId = termSelect ? termSelect.value : '';
            var subSelect = document.getElementById('mbbSubjectSelect');
            var subId = subSelect ? subSelect.value : '';
            var dateInput = document.getElementById('mbbExamDateInput');
            if (!dateInput) { return; }
            var key = classId + '_' + termId + '_' + subId;
            if (MB_ROUTINES[key]) {
                dateInput.value = MB_ROUTINES[key];
                if (dateInput._fp) { dateInput._fp.setDate(MB_ROUTINES[key], true); }
            }
        }
        filterMbbDependents();
    </script>
<?php endif; ?>
