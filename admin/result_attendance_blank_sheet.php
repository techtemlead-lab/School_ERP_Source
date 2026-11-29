<?php
// admin/result_attendance_blank_sheet.php - Result Module > Result Reports > Exam Attendance Blank Sheet
// ৪টি বাংলাদেশি সরকারি/বেসরকারি স্ট্যান্ডার্ড টেম্পলেট (Govt/Board Official, Multi-Subject Matrix,
// Photo Verification, Compact Eco Print) ও লাইভ প্রিভিউ/প্রিন্ট কন্ট্রোলসহ প্রিমিয়াম হাজিরা শিট।

require_once __DIR__ . '/../config/exam_blank_sheet_helper.php';

function babv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$bab_err = $_SESSION['bab_err'] ?? '';
unset($_SESSION['bab_err']);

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

$att_templates = ebs_attendance_templates();
$brand_pol     = erp_branding_surface_policy('attendance_blank_sheet');
$can_pow_tog   = ($brand_pol === 'allow');

// -----------------------------------------------------------
// POST: ফর্ম সাবমিট -> ফিল্টার ও টেম্পলেট সেশনে রেখে output ভিউতে রিডাইরেক্ট
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_blank_sheet'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['bab_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=result_attendance_blank_sheet');
        exit();
    }

    $f_session_id = (int) ($_POST['session_id'] ?? 0);
    $f_class_id   = (int) ($_POST['class_id'] ?? 0);
    $f_shift_id   = (int) ($_POST['shift_id'] ?? 0);
    $f_section_id = (int) ($_POST['section_id'] ?? 0);
    $f_term_id    = (int) ($_POST['term_id'] ?? 0);

    if (!$f_session_id || !$f_class_id || !$f_shift_id || !$f_section_id || !$f_term_id) {
        $_SESSION['bab_err'] = 'Session, Class, Group, Shift, Section এবং Term আবশ্যক।';
        header('Location: index.php?page=result_attendance_blank_sheet');
        exit();
    }

    $tpl_in   = (string) ($_POST['template'] ?? 'govt_board');
    $paper_in = (string) ($_POST['paper_size'] ?? 'A4');
    $col_in   = (($_POST['color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';

    $date_formats = ebs_date_formats();
    $sub_dates_in = is_array($_POST['subject_dates'] ?? null) ? $_POST['subject_dates'] : [];
    $cleaned_sub_dates = [];
    foreach ($sub_dates_in as $sid => $dval) {
        $sid = (int) $sid;
        $dval = trim((string) $dval);
        if ($sid > 0 && $dval !== '') {
            $cleaned_sub_dates[$sid] = $dval;
        }
    }

    $_SESSION['bab_generate'] = [
        'session_id'    => $f_session_id,
        'class_id'      => $f_class_id,
        'group_id'      => (int) ($_POST['group_id'] ?? 0),
        'shift_id'      => $f_shift_id,
        'section_id'    => $f_section_id,
        'term_id'       => $f_term_id,
        'part_id'       => (int) ($_POST['part_id'] ?? 0),
        'subject_id'    => (int) ($_POST['subject_id'] ?? 0),
        'room_no'       => trim((string) ($_POST['room_no'] ?? '')),
        'subject_dates' => $cleaned_sub_dates,
        'exam_date'     => (function () use ($pdo, $f_class_id, $f_term_id, $f_shift_id, $f_section_id): string {
            $raw_d = trim((string) ($_POST['exam_date'] ?? ''));
            if ($raw_d !== '' || empty($_POST['subject_id']) || empty($f_term_id)) { return $raw_d; }
            try {
                $er_p_st = $pdo->prepare("SELECT exam_date FROM exam_routines WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active' ORDER BY (shift_id = ?) DESC, (section_id = ?) DESC, id DESC LIMIT 1");
                $er_p_st->execute([$f_class_id, $f_term_id, (int) $_POST['subject_id'], $f_shift_id, $f_section_id]);
                $er_raw = trim((string) ($er_p_st->fetchColumn() ?: ''));
                if ($er_raw !== '' && $er_raw !== '0000-00-00' && strtotime($er_raw) !== false) {
                    return date('d M Y', strtotime($er_raw));
                }
            } catch (Throwable $e) {}
            return '';
        })(),
    ];
    $_SESSION['bab_opts'] = [
        'template'        => isset($att_templates[$tpl_in]) ? $tpl_in : 'govt_board',
        'paper'           => in_array($paper_in, ['A4', 'Legal', 'Letter'], true) ? $paper_in : 'A4',
        'ori'             => 'auto',
        'color_mode'      => $col_in,
        'date_format'     => isset($date_formats[$_POST['date_format'] ?? '']) ? (string) $_POST['date_format'] : 'd M Y',
        'show_powered_by' => 1,
    ];
    header('Location: index.php?page=result_attendance_blank_sheet&view=output');
    exit();
}

$bab_opts = is_array($_SESSION['bab_opts'] ?? null) ? $_SESSION['bab_opts'] : [];
$date_formats = ebs_date_formats();
$opt_tpl  = isset($_GET['template']) && isset($att_templates[$_GET['template']])
    ? (string) $_GET['template']
    : (isset($att_templates[$bab_opts['template'] ?? '']) ? (string) $bab_opts['template'] : 'govt_board');
$opt_paper = isset($_GET['paper_size']) && in_array($_GET['paper_size'], ['A4', 'Legal', 'Letter'], true)
    ? (string) $_GET['paper_size']
    : (in_array($bab_opts['paper'] ?? '', ['A4', 'Legal', 'Letter'], true) ? (string) $bab_opts['paper'] : 'A4');
$opt_ori = isset($_GET['ori']) && in_array($_GET['ori'], ['auto', 'portrait', 'landscape'], true)
    ? (string) $_GET['ori']
    : (in_array($bab_opts['ori'] ?? '', ['auto', 'portrait', 'landscape'], true) ? (string) $bab_opts['ori'] : 'auto');
$opt_col = isset($_GET['color_mode'])
    ? (($_GET['color_mode'] === 'grayscale') ? 'grayscale' : 'color')
    : ((($bab_opts['color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color');
$opt_df = isset($_GET['date_format']) && isset($date_formats[$_GET['date_format']])
    ? (string) $_GET['date_format']
    : (isset($date_formats[$bab_opts['date_format'] ?? '']) ? (string) $bab_opts['date_format'] : 'd M Y');
$opt_pow = $can_pow_tog
    ? (isset($_GET['show_powered_by']) ? (!empty($_GET['show_powered_by']) ? 1 : 0) : (!array_key_exists('show_powered_by', $bab_opts) || !empty($bab_opts['show_powered_by']) ? 1 : 0))
    : 1;
$_SESSION['bab_opts'] = [
    'template'        => $opt_tpl,
    'paper'           => $opt_paper,
    'ori'             => $opt_ori,
    'color_mode'      => $opt_col,
    'date_format'     => $opt_df,
    'show_powered_by' => $opt_pow,
];

$routines_raw = $pdo->query("SELECT class_id, term_id, subject_id, exam_date FROM exam_routines WHERE status = 'Active'")->fetchAll(PDO::FETCH_ASSOC);
$routine_lookup = [];
foreach ($routines_raw as $rr) {
    $r_d = trim((string) ($rr['exam_date'] ?? ''));
    if ($r_d !== '' && $r_d !== '0000-00-00' && strtotime($r_d) !== false) {
        $routine_lookup[$rr['class_id'] . '_' . $rr['term_id'] . '_' . $rr['subject_id']] = date('d M Y', strtotime($r_d));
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
$prev_g = is_array($_SESSION['bab_generate'] ?? null) ? $_SESSION['bab_generate'] : [];
?>

<?php if ($view === 'output'): ?>
    <?php
    $g = $prev_g;
    if (!$g) {
        header('Location: index.php?page=result_attendance_blank_sheet');
        exit();
    }

    $where = ["students.status = 'Active'", 'students.session_id = ?', 'students.class_id = ?', 'students.shift_id = ?', 'students.section_id = ?'];
    $params = [$g['session_id'], $g['class_id'], $g['shift_id'], $g['section_id']];
    if (!empty($g['group_id'])) { $where[] = 'students.group_id = ?'; $params[] = $g['group_id']; }
    branch_apply_filter($where, $params, 'students.branch_id');

    $sql = "SELECT students.id, students.student_id, students.roll_no, students.name_en, students.photo_path, students.religion,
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
    $sess_s = $pdo->prepare("SELECT session_name FROM academic_sessions WHERE id = ?");
    $sess_s->execute([$g['session_id']]);
    $sheet_session_name = $sess_s->fetchColumn() ?: date('Y');

    $prev_sub_id = (int) ($prev_g['subject_id'] ?? 0);
    $active_subject_id = isset($_GET['subject_id']) ? max(0, (int) $_GET['subject_id']) : (int) ($g['subject_id'] ?? 0);
    $subject_switched = isset($_GET['subject_id']) && ($active_subject_id !== $prev_sub_id);
    $g['subject_id'] = $active_subject_id;
    $_SESSION['bab_generate']['subject_id'] = $active_subject_id;

    // Routine exam date lookup for active subject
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
    $_SESSION['bab_generate']['exam_date'] = $active_exam_date;

    $out_sub_st = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
    $out_sub_st->execute([$g['class_id']]);
    $out_subjects = $out_sub_st->fetchAll(PDO::FETCH_ASSOC);

    $subject_name = '';
    $subject_code = '';
    if (!empty($g['subject_id'])) {
        $subs = $pdo->prepare("SELECT subject_name, subject_code FROM academic_subjects WHERE id = ?");
        $subs->execute([$g['subject_id']]);
        $sub_row = $subs->fetch(PDO::FETCH_ASSOC) ?: [];
        $subject_name = trim((string) ($sub_row['subject_name'] ?? ''));
        $subject_code = trim((string) ($sub_row['subject_code'] ?? ''));
        if ($students) {
            require_once __DIR__ . '/../config/subject_religion.php';
            $sub_rel = sr_subject_map($pdo, [(int) $g['subject_id']])[(int) $g['subject_id']] ?? '';
            if ($sub_rel !== '') {
                $students = array_values(array_filter($students, static fn($st) => sr_applicable($sub_rel, $st['religion'] ?? '')));
            }
        }
    }

    // Exam Routine থেকে Multi-Subject Schedule Matrix কলাম লোড
    $routine_cols = [];
    try {
        $er_where = ['er.class_id = ?', 'er.term_id = ?', "er.status = 'Active'"];
        $er_params = [$g['class_id'], $g['term_id']];
        if (!empty($g['part_id'])) { $er_where[] = '(er.part_id = 0 OR er.part_id = ?)'; $er_params[] = $g['part_id']; }
        $er_sql = "SELECT er.subject_id, er.shift_id, er.section_id, er.exam_date, s.subject_name
                   FROM exam_routines er
                   INNER JOIN academic_subjects s ON s.id = er.subject_id
                   WHERE " . implode(' AND ', $er_where) . "
                   ORDER BY (er.shift_id = " . (int) $g['shift_id'] . ") DESC,
                            (er.section_id = " . (int) $g['section_id'] . ") DESC,
                            (er.exam_date IS NULL) ASC, er.exam_date ASC, er.start_time ASC, s.sort_order ASC";
        $er_st = $pdo->prepare($er_sql);
        $er_st->execute($er_params);
        $seen_subs = [];
        foreach ($er_st->fetchAll(PDO::FETCH_ASSOC) as $rrow) {
            $sid = (int) ($rrow['subject_id'] ?? 0);
            if ($sid <= 0 || isset($seen_subs[$sid])) { continue; }
            $seen_subs[$sid] = true;
            $d_raw = !empty($g['subject_dates'][$sid]) ? trim((string) $g['subject_dates'][$sid]) : trim((string) ($rrow['exam_date'] ?? ''));
            $routine_cols[] = ['subject' => trim((string) ($rrow['subject_name'] ?? 'Sub')), 'date' => $d_raw];
            if (count($routine_cols) >= 12) { break; }
        }
        if (empty($routine_cols)) {
            $csubs_st = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
            $csubs_st->execute([$g['class_id']]);
            foreach ($csubs_st->fetchAll(PDO::FETCH_ASSOC) as $csrow) {
                $csid = (int) ($csrow['id'] ?? 0);
                $d_raw = !empty($g['subject_dates'][$csid]) ? trim((string) $g['subject_dates'][$csid]) : '';
                $routine_cols[] = ['subject' => trim((string) ($csrow['subject_name'] ?? 'Sub')), 'date' => $d_raw];
                if (count($routine_cols) >= 12) { break; }
            }
        }
    } catch (Throwable $e) {
        $routine_cols = [];
    }

    $eff_ori = ($opt_ori === 'auto') ? ($att_templates[$opt_tpl]['ori'] ?? 'portrait') : $opt_ori;
    $inst_ctx = ebs_resolve_institute($pdo, $institute, $branch, $fr_bid2);
    ?>
    <?php echo ebs_css($opt_paper, $eff_ori); ?>

    <div class="no-print card-custom py-2 px-3 mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <a href="index.php?page=result_attendance_blank_sheet" class="btn btn-secondary btn-sm"><i class="fa-solid fa-arrow-left me-1"></i> Back</a>
        <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
            <input type="hidden" name="page" value="result_attendance_blank_sheet">
            <input type="hidden" name="view" value="output">
            <label class="small fw-bold mb-0">Template:</label>
            <select name="template" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                <?php foreach ($att_templates as $tk => $tmeta): ?>
                    <option value="<?php echo babv($tk); ?>"<?php echo $opt_tpl === $tk ? ' selected' : ''; ?>><?php echo babv($tmeta['name']); ?> (<?php echo babv($tmeta['badge']); ?>)</option>
                <?php endforeach; ?>
            </select>
            <?php $is_multi_tpl = ($opt_tpl === 'private_matrix' || $opt_tpl === 'private_matrix_photo'); ?>
            <?php if (!$is_multi_tpl): ?>
                <select name="subject_id" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="var ed = this.form.querySelector('input[name=\'exam_date\']'); if (ed) { ed.value = ''; } this.form.submit();" title="Subject">
                    <option value="0">-- Subject: Blank --</option>
                    <?php foreach ($out_subjects as $osub): ?>
                        <option value="<?php echo (int) $osub['id']; ?>"<?php echo $active_subject_id === (int) $osub['id'] ? ' selected' : ''; ?>><?php echo babv($osub['subject_name']); ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="text" name="exam_date" value="<?php echo babv($active_exam_date); ?>" placeholder="Exam Date" data-fp-format="d M Y" autocomplete="off" class="form-control form-control-sm" style="width:130px;" onchange="this.form.submit()" title="Exam Date (প্রিন্ট দেওয়ার আগে চাইলে পরিবর্তন করতে পারেন)">
            <?php else: ?>
                <input type="hidden" name="subject_id" value="<?php echo (int) $active_subject_id; ?>">
                <input type="hidden" name="exam_date" value="<?php echo babv($active_exam_date); ?>">
            <?php endif; ?>
            <select name="paper_size" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Paper Size">
                <?php foreach (['A4', 'Legal', 'Letter'] as $ps): ?>
                    <option value="<?php echo $ps; ?>"<?php echo $opt_paper === $ps ? ' selected' : ''; ?>><?php echo $ps; ?></option>
                <?php endforeach; ?>
            </select>
            <select name="date_format" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Date Format / স্টাইল">
                <?php foreach ($date_formats as $dfk => $dflbl): ?>
                    <option value="<?php echo babv($dfk); ?>"<?php echo $opt_df === $dfk ? ' selected' : ''; ?>><?php echo babv($dflbl); ?></option>
                <?php endforeach; ?>
            </select>
            <select name="ori" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="Orientation">
                <option value="auto"<?php echo $opt_ori === 'auto' ? ' selected' : ''; ?>>Auto (<?php echo ucfirst($att_templates[$opt_tpl]['ori'] ?? 'portrait'); ?>)</option>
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

    <?php echo ebs_render_attendance_sheet([
        'template'        => $opt_tpl,
        'inst'            => $inst_ctx,
        'students'        => $students,
        'routine_cols'    => $routine_cols,
        'session_name'    => $sheet_session_name,
        'class_name'      => $class_name,
        'shift_name'      => $shift_name,
        'section_name'    => $section_name,
        'group_name'      => $group_name,
        'term_name'       => $term_name,
        'part_name'       => $part_name,
        'subject_name'    => $subject_name,
        'subject_code'    => $subject_code,
        'room_no'         => trim((string) ($g['room_no'] ?? '')),
        'exam_date'       => trim((string) ($g['exam_date'] ?? '')),
        'color_mode'      => $opt_col,
        'date_format'     => $opt_df,
        'show_powered_by' => ($opt_pow === 1),
    ]); ?>

<?php else: ?>
    <!-- ================= CONFIG VIEW ================= -->
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center border-bottom pb-2 mb-3 flex-wrap gap-2">
            <div>
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-clipboard-check text-primary me-2"></i>Exam Attendance Blank Sheet</h6>
                <small class="text-muted">ফিল্টার ও সরকারি/প্রাইভেট স্কুল টেম্পলেট বেছে সাবমিট করুন — প্রিন্ট প্রিভিউতেও তাৎক্ষণিক টেম্পলেট বদলানো যাবে।</small>
            </div>
            <?php if ($prev_g): ?>
                <a href="index.php?page=result_attendance_blank_sheet&view=output" class="btn btn-outline-primary btn-sm fw-semibold">
                    <i class="fa-solid fa-eye me-1"></i> সর্বশেষ প্রিভিউ দেখুন
                </a>
            <?php endif; ?>
        </div>

        <?php if ($bab_err): ?><div class="alert alert-danger py-2"><?php echo babv($bab_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=result_attendance_blank_sheet">
            <?php echo csrf_field(); ?>
            <div class="row g-3 mb-4">
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Session <span class="text-danger">*</span></label>
                    <select name="session_id" class="form-select form-select-sm" required>
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $s): ?>
                            <?php $def_sid = !empty($prev_g['session_id']) ? (int) $prev_g['session_id'] : $current_session_id; ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $def_sid ? 'selected' : ''; ?>><?php echo babv($s['session_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="babClassSelect" class="form-select form-select-sm" required onchange="filterBabDependents()">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo (int) ($prev_g['class_id'] ?? 0) === (int) $c['id'] ? 'selected' : ''; ?>><?php echo babv($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Shift <span class="text-danger">*</span></label>
                    <select name="shift_id" id="babShiftSelect" class="form-select form-select-sm" required onchange="filterBabDependents()">
                        <option value="">Select Shift</option>
                        <?php foreach ($shifts as $sh): ?>
                            <option value="<?php echo (int) $sh['id']; ?>" <?php echo (int) ($prev_g['shift_id'] ?? 0) === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo babv($sh['shift_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Section <span class="text-danger">*</span></label>
                    <select name="section_id" id="babSectionSelect" class="form-select form-select-sm" required disabled>
                        <option value="">Select Class first</option>
                        <?php foreach ($sections as $sec): ?>
                            <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" <?php echo (int) ($prev_g['section_id'] ?? 0) === (int) $sec['id'] ? 'selected' : ''; ?> hidden><?php echo babv($sec['section_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Group <span class="text-danger">*</span></label>
                    <select name="group_id" id="babGroupSelect" class="form-select form-select-sm" required>
                        <option value="0">All Group</option>
                        <?php foreach ($groups as $g): ?>
                            <option value="<?php echo (int) $g['id']; ?>" data-class="<?php echo (int) $g['class_id']; ?>" <?php echo (int) ($prev_g['group_id'] ?? 0) === (int) $g['id'] ? 'selected' : ''; ?>><?php echo babv($g['group_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Term <span class="text-danger">*</span></label>
                    <select name="term_id" class="form-select form-select-sm" required onchange="updateBabMultiScheduleDates()">
                        <option value="">Select Term</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) ($prev_g['term_id'] ?? 0) === (int) $t['id'] ? 'selected' : ''; ?>><?php echo babv($t['term_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Part</label>
                    <select name="part_id" class="form-select form-select-sm">
                        <option value="">Select Exam Part</option>
                        <?php foreach ($parts as $p): ?>
                            <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) ($prev_g['part_id'] ?? 0) === (int) $p['id'] ? 'selected' : ''; ?>><?php echo babv($p['part_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Room / Hall No.</label>
                    <input type="text" name="room_no" class="form-control form-control-sm" placeholder="যেমন: 101" value="<?php echo babv($prev_g['room_no'] ?? ''); ?>">
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Choose Template</label>
                    <select name="template" id="babTemplateSelect" data-ss="off" class="form-select form-select-sm" onchange="toggleBabSubjectField()">
                        <?php foreach ($att_templates as $tk => $tmeta): ?>
                            <option value="<?php echo babv($tk); ?>"<?php echo $opt_tpl === $tk ? ' selected' : ''; ?>><?php echo babv($tmeta['name'] . ' — ' . $tmeta['badge']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php $is_multi_selected = ($opt_tpl === 'private_matrix' || $opt_tpl === 'private_matrix_photo'); ?>
                <div class="col-lg-3 col-md-4 col-sm-6" id="babSubjectWrap"<?php echo $is_multi_selected ? ' style="display:none;"' : ''; ?>>
                    <label class="form-label fw-bold small mb-1">Subject (ঐচ্ছিক)</label>
                    <select name="subject_id" id="babSubjectSelect" class="form-select form-select-sm"<?php echo $is_multi_selected ? ' disabled' : ''; ?> onchange="onBabSingleSubjectChange()">
                        <option value="0">-- হাতে লেখার জন্য ফাঁকা (Blank) --</option>
                        <?php foreach ($subjects as $sub): ?>
                            <option value="<?php echo (int) $sub['id']; ?>" data-class="<?php echo (int) $sub['class_id']; ?>" <?php echo (int) ($prev_g['subject_id'] ?? 0) === (int) $sub['id'] ? 'selected' : ''; ?>><?php echo babv($sub['subject_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6" id="babExamDateWrap"<?php echo $is_multi_selected ? ' style="display:none;"' : ''; ?>>
                    <label class="form-label fw-bold small mb-1">Exam Date (ঐচ্ছিক)</label>
                    <input type="text" name="exam_date" id="babExamDateInput" data-fp-format="d M Y" autocomplete="off" class="form-control form-control-sm" placeholder="যেমন: 29 Nov 2026" value="<?php echo babv($prev_g['exam_date'] ?? ''); ?>"<?php echo $is_multi_selected ? ' disabled' : ''; ?>>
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
                            <option value="<?php echo babv($dfk); ?>"<?php echo $opt_df === $dfk ? ' selected' : ''; ?>><?php echo babv($dflbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div id="babMultiScheduleCard" class="card border border-primary-subtle mb-4" style="background:#f8fafc;<?php echo $is_multi_selected ? '' : 'display:none;'; ?>">
                <div id="babScheduleHeader" class="card-header bg-transparent d-flex justify-content-between align-items-center py-2 px-3 flex-wrap gap-2 border-0" style="cursor:pointer; user-select:none;" onclick="toggleBabScheduleCollapse(event)" title="ক্লিক করে বিষয়ভিত্তিক পরীক্ষার তারিখ দেখুন বা পরিবর্তন করুন">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span class="fw-bold text-primary small"><i class="fa-solid fa-calendar-days me-1"></i> Multi-Subject Exam Schedule (বিষয়ভিত্তিক পরীক্ষার তারিখ)</span>
                        <span id="babScheduleStatusBadge" class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:10.5px;">
                            <i class="fa-solid fa-circle-check me-1"></i>রুটিন থেকে তারিখ লোডকৃত
                        </span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold px-2 py-1" id="babScheduleToggleBtn" onclick="toggleBabScheduleCollapse(event)" style="font-size:11.5px;">
                            <span id="babScheduleToggleText">তারিখ দেখুন / পরিবর্তন করুন</span>
                            <i class="fa-solid fa-chevron-down ms-1" id="babScheduleToggleIcon"></i>
                        </button>
                    </div>
                </div>
                <div id="babMultiScheduleBody" class="card-body p-3 pt-0 border-top" style="display:none;">
                    <div class="text-muted mb-2 pt-2" style="font-size:11px;">রুটিন থাকলে তারিখ স্বয়ংক্রিয়ভাবে লোড থাকে — রুটিন না থাকলে নিজস্ব তারিখ যোগ করে দিন।</div>
                    <div class="row g-2" id="babSubjectDateList">
                        <?php foreach ($subjects as $sub): ?>
                            <div class="col-lg-3 col-md-4 col-sm-6 bab-sub-date-item" data-class="<?php echo (int) $sub['class_id']; ?>" data-sub="<?php echo (int) $sub['id']; ?>">
                                <div class="p-2 border rounded bg-white shadow-sm h-100">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="fw-bold small mb-0 text-truncate" title="<?php echo babv($sub['subject_name']); ?>"><?php echo babv($sub['subject_name']); ?></label>
                                        <span class="bab-sub-badge badge bg-secondary-subtle text-secondary border" style="font-size:9px;">Optional</span>
                                    </div>
                                    <input type="text" name="subject_dates[<?php echo (int) $sub['id']; ?>]" data-sub="<?php echo (int) $sub['id']; ?>" class="form-control form-control-sm bab-sub-date-input" data-fp-format="d M Y" autocomplete="off" placeholder="যেমন: 29 Nov 2026" value="<?php echo babv($prev_g['subject_dates'][(int) $sub['id']] ?? ''); ?>" onchange="this.dataset.userEdited='1'">
                                    <div class="bab-sub-status small mt-1" style="font-size:10px;"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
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
        function filterBabDependents() {
            const classId = document.getElementById('babClassSelect').value;
            const shiftId = document.getElementById('babShiftSelect').value;

            const secSelect = document.getElementById('babSectionSelect');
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

            const grpSelect = document.getElementById('babGroupSelect');
            Array.from(grpSelect.options).forEach(opt => {
                if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
                opt.hidden = !!classId && opt.dataset.class !== classId;
            });
            if (grpSelect.value && Array.from(grpSelect.options).find(o => o.value === grpSelect.value)?.hidden) {
                grpSelect.value = '0';
            }

            const subSelect = document.getElementById('babSubjectSelect');
            if (subSelect) {
                Array.from(subSelect.options).forEach(opt => {
                    if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
                    opt.hidden = !!classId && opt.dataset.class !== classId;
                });
                if (subSelect.value && Array.from(subSelect.options).find(o => o.value === subSelect.value)?.hidden) {
                    subSelect.value = '0';
                }
            }
        }
        var BAB_ROUTINES = <?php echo json_encode($routine_lookup); ?>;

        function onBabSingleSubjectChange() {
            var classSelect = document.getElementById('babClassSelect');
            var classId = classSelect ? classSelect.value : '';
            var termSelect = document.querySelector('select[name="term_id"]');
            var termId = termSelect ? termSelect.value : '';
            var subSelect = document.getElementById('babSubjectSelect');
            var subId = subSelect ? subSelect.value : '';
            var dateInput = document.getElementById('babExamDateInput');
            if (!dateInput) { return; }
            var key = classId + '_' + termId + '_' + subId;
            if (BAB_ROUTINES[key]) {
                dateInput.value = BAB_ROUTINES[key];
                if (dateInput._fp) { dateInput._fp.setDate(BAB_ROUTINES[key], true); }
            }
        }

        function toggleBabScheduleCollapse(e) {
            if (e) {
                if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT')) { return; }
            }
            var body = document.getElementById('babMultiScheduleBody');
            var icon = document.getElementById('babScheduleToggleIcon');
            var txt = document.getElementById('babScheduleToggleText');
            if (!body) { return; }
            var isClosed = (body.style.display === 'none');
            body.style.display = isClosed ? '' : 'none';
            if (icon) {
                icon.className = isClosed ? 'fa-solid fa-chevron-up ms-1' : 'fa-solid fa-chevron-down ms-1';
            }
            if (txt) {
                txt.textContent = isClosed ? 'লুকিয়ে রাখুন (সংক্ষেপ করুন)' : 'তারিখ দেখুন / পরিবর্তন করুন';
            }
        }

        function updateBabMultiScheduleDates() {
            var classSelect = document.getElementById('babClassSelect');
            var classId = classSelect ? classSelect.value : '';
            var termSelect = document.querySelector('select[name="term_id"]');
            var termId = termSelect ? termSelect.value : '';
            var items = document.querySelectorAll('.bab-sub-date-item');
            var totalVisible = 0;
            var missingCount = 0;

            items.forEach(function (item) {
                var itemClass = item.dataset.class;
                var subId = item.dataset.sub;
                if (!classId || itemClass !== classId) {
                    item.style.display = 'none';
                    return;
                }
                item.style.display = '';
                totalVisible++;
                var input = item.querySelector('.bab-sub-date-input');
                var badge = item.querySelector('.bab-sub-badge');
                var status = item.querySelector('.bab-sub-status');
                var key = classId + '_' + termId + '_' + subId;
                if (BAB_ROUTINES[key]) {
                    var rawD = BAB_ROUTINES[key];
                    if (!input.dataset.userEdited && !input.value) {
                        input.value = rawD;
                        if (input._fp) { input._fp.setDate(rawD, false); }
                    }
                    badge.className = 'bab-sub-badge badge bg-success-subtle text-success border border-success-subtle';
                    badge.innerHTML = '<i class="fa-solid fa-check me-1"></i>From Routine';
                    status.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>From Exam Routine</span>';
                } else {
                    if (!input.dataset.userEdited && !input.value) {
                        badge.className = 'bab-sub-badge badge bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                        badge.textContent = 'No Routine';
                        status.innerHTML = '<span class="text-danger fw-semibold"><i class="fa-solid fa-circle-exclamation me-1"></i>Routine not found. Add your custom date</span>';
                        missingCount++;
                    }
                }
            });

            var statusBadge = document.getElementById('babScheduleStatusBadge');
            if (statusBadge) {
                if (totalVisible === 0) {
                    statusBadge.style.display = 'none';
                } else {
                    statusBadge.style.display = '';
                    if (missingCount > 0) {
                        statusBadge.className = 'badge bg-warning-subtle text-danger border border-warning-subtle';
                        statusBadge.innerHTML = '<i class="fa-solid fa-triangle-exclamation me-1"></i>' + missingCount + ' টি বিষয়ে রুটিন নেই (কাস্টম তারিখ দিন)';
                    } else {
                        statusBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                        statusBadge.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i>রুটিন থেকে তারিখ লোডকৃত (' + totalVisible + ' টি বিষয়)';
                    }
                }
            }
        }

        function toggleBabSubjectField() {
            const tplSel = document.getElementById('babTemplateSelect');
            const wrap = document.getElementById('babSubjectWrap');
            const subSel = document.getElementById('babSubjectSelect');
            const dateWrap = document.getElementById('babExamDateWrap');
            const dateInput = document.getElementById('babExamDateInput');
            const multiCard = document.getElementById('babMultiScheduleCard');
            if (!tplSel) { return; }
            const isMulti = (tplSel.value === 'private_matrix' || tplSel.value === 'private_matrix_photo');
            if (wrap) { wrap.style.display = isMulti ? 'none' : ''; }
            if (subSel) { subSel.disabled = isMulti; }
            if (dateWrap) { dateWrap.style.display = isMulti ? 'none' : ''; }
            if (dateInput) { dateInput.disabled = isMulti; }
            if (multiCard) { multiCard.style.display = isMulti ? '' : 'none'; }
            if (isMulti) { updateBabMultiScheduleDates(); }
        }
        filterBabDependents();
        toggleBabSubjectField();
        updateBabMultiScheduleDates();
    </script>
<?php endif; ?>
