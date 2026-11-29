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

if (isset($_GET['reset'])) {
    unset($_SESSION['bab_generate'], $_SESSION['bab_opts']);
    header('Location: index.php?page=result_attendance_blank_sheet');
    exit();
}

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
    $f_part_id    = (int) ($_POST['part_id'] ?? 0);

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
        if ($sid > 0) {
            // খালি স্ট্রিংও সংরক্ষণ করা হচ্ছে যাতে ইউজার ডিফল্ট তারিখ মুছে দিলে সেটি ফাঁকাই থাকে
            $cleaned_sub_dates[$sid] = trim((string) $dval);
        }
    }

    $_SESSION['bab_generate'] = [
        'session_id'    => $f_session_id,
        'class_id'      => $f_class_id,
        'group_id'      => (int) ($_POST['group_id'] ?? 0),
        'shift_id'      => $f_shift_id,
        'section_id'    => $f_section_id,
        'term_id'       => $f_term_id,
        'part_id'       => $f_part_id,
        'subject_id'    => (int) ($_POST['subject_id'] ?? 0),
        'room_no'       => trim((string) ($_POST['room_no'] ?? '')),
        'subject_dates'    => $cleaned_sub_dates,
        'exam_date_manual' => (($_POST['exam_date_manual'] ?? '') === '1') ? 1 : 0,
        'exam_date'        => (function () use ($pdo, $f_session_id, $f_class_id, $f_term_id, $f_part_id, $f_shift_id, $f_section_id): string {
            $raw_d = trim((string) ($_POST['exam_date'] ?? ''));
            if ($raw_d !== '') { return $raw_d; }
            if (($_POST['exam_date_manual'] ?? '') === '1') { return ''; }
            if (empty($_POST['subject_id']) || empty($f_term_id)) { return ''; }
            try {
                $er_p_st = $pdo->prepare(
                    "SELECT exam_date FROM exam_routines
                     WHERE class_id = ? AND term_id = ? AND subject_id = ? AND status = 'Active'
                     ORDER BY (session_id = ?) DESC, (shift_id = ?) DESC, (section_id = ?) DESC, (part_id = ?) DESC, id DESC LIMIT 1"
                );
                $er_p_st->execute([$f_class_id, $f_term_id, (int) $_POST['subject_id'], $f_session_id, $f_shift_id, $f_section_id, $f_part_id]);
                $er_raw = trim((string) ($er_p_st->fetchColumn() ?: ''));
                if ($er_raw !== '' && $er_raw !== '0000-00-00' && strtotime($er_raw) !== false) {
                    return date('d M Y', strtotime($er_raw));
                }
            } catch (Throwable $e) {}
            return '';
        })(),
    ];
    $rpp_in = (string) ($_POST['rows_per_page'] ?? '12');
    if (!in_array($rpp_in, ['10', '12', '13', '15', '20', 'all', 'auto'], true)) {
        $rpp_in = '12';
    }

    $_SESSION['bab_opts'] = [
        'template'        => isset($att_templates[$tpl_in]) ? $tpl_in : 'govt_board',
        'paper'           => in_array($paper_in, ['A4', 'Legal', 'Letter'], true) ? $paper_in : 'A4',
        'ori'             => 'auto',
        'color_mode'      => $col_in,
        'date_format'     => isset($date_formats[$_POST['date_format'] ?? '']) ? (string) $_POST['date_format'] : 'd M Y',
        'rows_per_page'   => $rpp_in,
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
$opt_rpp = isset($_GET['rows_per_page']) && in_array($_GET['rows_per_page'], ['10', '12', '13', '15', '20', 'all', 'auto'], true)
    ? (string) $_GET['rows_per_page']
    : (in_array($bab_opts['rows_per_page'] ?? '', ['10', '12', '13', '15', '20', 'all', 'auto'], true) ? (string) $bab_opts['rows_per_page'] : '12');
$opt_pow = $can_pow_tog
    ? (isset($_GET['show_powered_by']) ? (!empty($_GET['show_powered_by']) ? 1 : 0) : (!array_key_exists('show_powered_by', $bab_opts) || !empty($bab_opts['show_powered_by']) ? 1 : 0))
    : 1;
$_SESSION['bab_opts'] = [
    'template'        => $opt_tpl,
    'paper'           => $opt_paper,
    'ori'             => $opt_ori,
    'color_mode'      => $opt_col,
    'date_format'     => $opt_df,
    'rows_per_page'   => $opt_rpp,
    'show_powered_by' => $opt_pow,
];

$routine_rows = [];
try {
    $routines_raw = $pdo->query("SELECT session_id, class_id, shift_id, section_id, term_id, part_id, subject_id, exam_date FROM exam_routines WHERE status = 'Active'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($routines_raw as $rr) {
        $r_d = trim((string) ($rr['exam_date'] ?? ''));
        if ($r_d !== '' && $r_d !== '0000-00-00' && strtotime($r_d) !== false) {
            $routine_rows[] = [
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
    $routine_rows = [];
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
            $_SESSION['bab_generate']['exam_date_manual'] = ($active_exam_date === '') ? 1 : 0;
        } else {
            $active_exam_date = $routine_exam_date;
            $_SESSION['bab_generate']['exam_date_manual'] = 0;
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
    $_SESSION['bab_generate']['exam_date'] = $active_exam_date;

    $out_sub_sql = "SELECT id, subject_name, subject_code FROM academic_subjects WHERE class_id = ? AND status = 'Active'";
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

    // Exam Routine থেকে Multi-Subject Schedule Matrix / Docket কলাম লোড (সব Active বিষয়, কাস্টম/ফাঁকা তারিখসহ)
    $routine_cols = [];
    try {
        $er_map = [];
        try {
            $er_where = ['er.class_id = ?', 'er.term_id = ?', "er.status = 'Active'"];
            $er_params = [$g['class_id'], $g['term_id']];
            if (!empty($g['part_id'])) {
                $er_where[] = '(er.part_id = 0 OR er.part_id = ?)';
                $er_params[] = $g['part_id'];
            }
            $er_sql = "SELECT er.subject_id, er.exam_date
                       FROM exam_routines er
                       WHERE " . implode(' AND ', $er_where) . "
                       ORDER BY (er.session_id = " . (int) ($g['session_id'] ?? 0) . ") DESC,
                                (er.shift_id = " . (int) ($g['shift_id'] ?? 0) . ") DESC,
                                (er.section_id = " . (int) ($g['section_id'] ?? 0) . ") DESC,
                                (er.part_id = " . (int) ($g['part_id'] ?? 0) . ") DESC,
                                er.id DESC";
            $er_st = $pdo->prepare($er_sql);
            $er_st->execute($er_params);
            foreach ($er_st->fetchAll(PDO::FETCH_ASSOC) as $rrow) {
                $rsid = (int) ($rrow['subject_id'] ?? 0);
                if ($rsid > 0 && !isset($er_map[$rsid])) {
                    $rd = trim((string) ($rrow['exam_date'] ?? ''));
                    if ($rd !== '' && $rd !== '0000-00-00' && strtotime($rd) !== false) {
                        $er_map[$rsid] = date('d M Y', strtotime($rd));
                    }
                }
            }
        } catch (Throwable $e) {
            $er_map = [];
        }

        $sub_dates_saved = is_array($g['subject_dates'] ?? null) ? $g['subject_dates'] : [];
        foreach ($out_subjects as $idx => $csrow) {
            $csid = (int) ($csrow['id'] ?? 0);
            if ($csid <= 0) { continue; }
            if (array_key_exists($csid, $sub_dates_saved)) {
                $d_raw = trim((string) $sub_dates_saved[$csid]);
            } else {
                $d_raw = $er_map[$csid] ?? '';
            }
            $ts = ($d_raw !== '' && strtotime($d_raw) !== false) ? strtotime($d_raw) : PHP_INT_MAX;
            $routine_cols[] = [
                'subject_id'   => $csid,
                'subject'      => trim((string) ($csrow['subject_name'] ?? 'Sub')),
                'subject_code' => trim((string) ($csrow['subject_code'] ?? '')),
                'date'         => $d_raw,
                '_ts'          => $ts,
                '_idx'         => (int) $idx,
            ];
        }
        usort($routine_cols, static function (array $a, array $b): int {
            if ($a['_ts'] !== $b['_ts']) {
                return ($a['_ts'] < $b['_ts']) ? -1 : 1;
            }
            return $a['_idx'] <=> $b['_idx'];
        });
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
            <?php $is_multi_tpl = ($opt_tpl === 'private_matrix' || $opt_tpl === 'private_matrix_photo' || $opt_tpl === 'single_student_diploma'); ?>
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
            <?php if ($opt_tpl !== 'single_student_diploma'): ?>
                <label class="small fw-bold mb-0">Rows/Page:</label>
                <select name="rows_per_page" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()" title="প্রতি পৃষ্ঠায় শিক্ষার্থীর সংখ্যা (CMS Settings)">
                    <option value="12"<?php echo $opt_rpp === '12' ? ' selected' : ''; ?>>12 Rows (Default)</option>
                    <option value="10"<?php echo $opt_rpp === '10' ? ' selected' : ''; ?>>10 Rows (Spacious)</option>
                    <option value="13"<?php echo $opt_rpp === '13' ? ' selected' : ''; ?>>13 Rows (Standard)</option>
                    <option value="15"<?php echo $opt_rpp === '15' ? ' selected' : ''; ?>>15 Rows</option>
                    <option value="20"<?php echo $opt_rpp === '20' ? ' selected' : ''; ?>>20 Rows</option>
                    <option value="all"<?php echo $opt_rpp === 'all' ? ' selected' : ''; ?>>All (Single Flow)</option>
                </select>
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
        'rows_per_page'   => $opt_rpp,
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
            <div class="d-flex align-items-center gap-2">
                <?php if ($prev_g): ?>
                    <a href="index.php?page=result_attendance_blank_sheet&reset=1" class="btn btn-outline-secondary btn-sm fw-semibold" title="সব ফিল্টার ও ডিফল্ট মান রিসেট করুন">
                        <i class="fa-solid fa-rotate-left me-1"></i> রিসেট
                    </a>
                    <a href="index.php?page=result_attendance_blank_sheet&view=output" class="btn btn-outline-primary btn-sm fw-semibold">
                        <i class="fa-solid fa-eye me-1"></i> সর্বশেষ প্রিভিউ দেখুন
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($bab_err): ?><div class="alert alert-danger py-2"><?php echo babv($bab_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=result_attendance_blank_sheet" data-no-class-scope>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="exam_date_manual" id="babExamDateManual" value="0">
            <div class="row g-3 mb-4">
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Session <span class="text-danger">*</span></label>
                    <select name="session_id" id="babSessionSelect" class="form-select form-select-sm" required onchange="onBabSessionChange()">
                        <option value="">Select Session</option>
                        <?php $def_sid = $current_session_id; ?>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo (int) $s['id'] === $def_sid ? 'selected' : ''; ?>><?php echo babv($s['session_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="babClassSelect" class="form-select form-select-sm" required onchange="onBabClassChange()">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>"><?php echo babv($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Shift <span class="text-danger">*</span></label>
                    <select name="shift_id" id="babShiftSelect" class="form-select form-select-sm" required onchange="onBabShiftChange()">
                        <option value="">Select Class first</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Section <span class="text-danger">*</span></label>
                    <select name="section_id" id="babSectionSelect" class="form-select form-select-sm" required onchange="onBabSectionChange()">
                        <option value="">Select Shift first</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Group <span class="text-danger">*</span></label>
                    <select name="group_id" id="babGroupSelect" class="form-select form-select-sm" required onchange="onBabGroupChange()">
                        <option value="0">All Group</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Term <span class="text-danger">*</span></label>
                    <select name="term_id" id="babTermSelect" class="form-select form-select-sm" required onchange="onBabTermChange()">
                        <option value="">Select Term</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Exam Part</label>
                    <select name="part_id" id="babPartSelect" class="form-select form-select-sm" onchange="onBabPartChange()">
                        <option value="">Select Exam Part</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Room / Hall No.</label>
                    <input type="text" name="room_no" class="form-control form-control-sm" placeholder="যেমন: 101" value="">
                </div>
                <?php $cfg_tpl = 'govt_board'; $cfg_paper = 'A4'; $cfg_col = 'color'; $cfg_df = 'd M Y'; $is_multi_selected = false; ?>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Choose Template</label>
                    <select name="template" id="babTemplateSelect" data-ss="off" class="form-select form-select-sm" onchange="toggleBabSubjectField()">
                        <?php foreach ($att_templates as $tk => $tmeta): ?>
                            <option value="<?php echo babv($tk); ?>"<?php echo $cfg_tpl === $tk ? ' selected' : ''; ?>><?php echo babv($tmeta['name'] . ' — ' . $tmeta['badge']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6" id="babSubjectWrap">
                    <label class="form-label fw-bold small mb-1">Subject (ঐচ্ছিক)</label>
                    <select name="subject_id" id="babSubjectSelect" class="form-select form-select-sm" onchange="onBabSingleSubjectChange()">
                        <option value="0">-- হাতে লেখার জন্য ফাঁকা (Blank) --</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6" id="babExamDateWrap">
                    <label class="form-label fw-bold small mb-1">Exam Date (ঐচ্ছিক)</label>
                    <div class="input-group input-group-sm">
                        <input type="text" name="exam_date" id="babExamDateInput" data-fp-format="d M Y" autocomplete="off" class="form-control form-control-sm" placeholder="যেমন: 29 Nov 2026" value="">
                        <button type="button" class="btn btn-outline-secondary" onclick="clearBabSingleDate()" title="তারিখ মুছুন"><i class="fa-solid fa-xmark"></i></button>
                    </div>
                </div>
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
                            <option value="<?php echo babv($dfk); ?>"<?php echo $cfg_df === $dfk ? ' selected' : ''; ?>><?php echo babv($dflbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-lg-3 col-md-4 col-sm-6">
                    <label class="form-label fw-bold small mb-1">Rows per Page (CMS Option)</label>
                    <select name="rows_per_page" data-ss="off" class="form-select form-select-sm" title="প্রতি পাতায় শিক্ষার্থীর সংখ্যা নির্ধারণ করুন">
                        <option value="12" selected>১২ জন / পাতা (ডিফল্ট - স্ট্যান্ডার্ড)</option>
                        <option value="10">১০ জন / পাতা (প্রশস্ত / কমফোর্ট)</option>
                        <option value="13">১৩ জন / পাতা (১২–১৩ জন রিকমেন্ডেড)</option>
                        <option value="15">১৫ জন / পাতা</option>
                        <option value="20">২০ জন / পাতা (মাঝারি)</option>
                        <option value="all">সব শিক্ষার্থী এক ফ্লো-তে (অটো)</option>
                    </select>
                </div>
            </div>

            <div id="babMultiScheduleCard" class="card border border-primary-subtle mb-4" style="background:#f8fafc;<?php echo $is_multi_selected ? '' : 'display:none;'; ?>">
                <div id="babScheduleHeader" class="card-header bg-transparent d-flex justify-content-between align-items-center py-2 px-3 flex-wrap gap-2 border-0" style="cursor:pointer; user-select:none;" onclick="toggleBabScheduleCollapse(event)" title="ক্লিক করে বিষয়ভিত্তিক পরীক্ষার তারিখ দেখুন বা পরিবর্তন করুন">
                    <div class="d-flex align-items-center flex-wrap gap-2">
                        <span class="fw-bold text-primary small"><i class="fa-solid fa-calendar-days me-1"></i> Multi-Subject Exam Schedule (বিষয়ভিত্তিক পরীক্ষার তারিখ)</span>
                        <span id="babScheduleStatusBadge" class="badge bg-secondary-subtle text-secondary border" style="font-size:10.5px;">ক্লাস নির্বাচন করুন</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <button type="button" class="btn btn-sm btn-outline-primary fw-semibold px-2 py-1" id="babScheduleToggleBtn" onclick="toggleBabScheduleCollapse(event)" style="font-size:11.5px;">
                            <span id="babScheduleToggleText">তারিখ দেখুন / পরিবর্তন করুন</span>
                            <i class="fa-solid fa-chevron-down ms-1" id="babScheduleToggleIcon"></i>
                        </button>
                    </div>
                </div>
                <div id="babMultiScheduleBody" class="card-body p-3 pt-0 border-top" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 pt-2">
                        <span class="text-muted" style="font-size:11px;">রুটিন থাকলে তারিখ স্বয়ংক্রিয়ভাবে লোড হয় — চাইলে নির্দিষ্ট বিষয়ের তারিখ পরিবর্তন বা রিমুভ করতে পারেন।</span>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" style="font-size:11px;" onclick="reloadBabMultiFromRoutine()"><i class="fa-solid fa-arrows-rotate me-1"></i>রুটিন থেকে রিলোড</button>
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:11px;" onclick="clearBabMultiDates()"><i class="fa-solid fa-eraser me-1"></i>সব তারিখ মুছুন</button>
                        </div>
                    </div>
                    <div class="row g-2" id="babSubjectDateList"></div>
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
    $bab_payload = [
        'shifts'   => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['shift_name']], $shifts),
        'sections' => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['section_name'], 'class_id' => (int) $r['class_id'], 'shift_id' => (int) $r['shift_id']], $sections),
        'groups'   => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['group_name'], 'class_id' => (int) $r['class_id']], $groups),
        'subjects' => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['subject_name'], 'class_id' => (int) $r['class_id'], 'group_id' => (int) ($r['group_id'] ?? 0)], $subjects),
        'terms'    => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name'], 'session_id' => (int) $r['session_id']], $terms),
        'parts'    => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name'], 'session_id' => (int) $r['session_id']], $parts),
        'routines' => $routine_rows,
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
            'subject_dates'    => new stdClass(),
        ],
    ];
    ?>
    <script>
        var BAB_DATA = <?php echo json_encode($bab_payload, JSON_UNESCAPED_UNICODE); ?>;

        function babEsc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function babSetFpInput(el, val) {
            if (!el) { return; }
            var v = val ? String(val) : '';
            el.value = v;
            if (el._fp) {
                if (v) { el._fp.setDate(v, false); }
                else { el._fp.clear(); }
            }
        }

        function babRebuildSelect(sel, items, placeholderText, selectedVal, isDisabled) {
            if (!sel) { return ''; }
            sel.innerHTML = '';
            var ph = document.createElement('option');
            ph.value = (placeholderText && placeholderText.indexOf('--') === 0) ? '0' : (sel.id === 'babGroupSelect' ? '0' : '');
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

        function babGetIds() {
            return {
                sessionId: Number(document.getElementById('babSessionSelect')?.value || 0),
                classId:   Number(document.getElementById('babClassSelect')?.value || 0),
                shiftId:   Number(document.getElementById('babShiftSelect')?.value || 0),
                sectionId: Number(document.getElementById('babSectionSelect')?.value || 0),
                groupId:   Number(document.getElementById('babGroupSelect')?.value || 0),
                termId:    Number(document.getElementById('babTermSelect')?.value || 0),
                partId:    Number(document.getElementById('babPartSelect')?.value || 0),
                subjectId: Number(document.getElementById('babSubjectSelect')?.value || 0)
            };
        }

        function babClassShifts(classId) {
            if (!classId) { return []; }
            var allowedIds = {};
            var anySec = false;
            BAB_DATA.sections.forEach(function (sec) {
                if (sec.class_id === classId) {
                    anySec = true;
                    if (sec.shift_id > 0) { allowedIds[sec.shift_id] = true; }
                }
            });
            if (!anySec || Object.keys(allowedIds).length === 0) {
                return BAB_DATA.shifts.slice();
            }
            return BAB_DATA.shifts.filter(function (sh) { return !!allowedIds[sh.id]; });
        }

        function babClassShiftSections(classId, shiftId) {
            if (!classId) { return []; }
            return BAB_DATA.sections.filter(function (sec) {
                if (sec.class_id !== classId) { return false; }
                if (shiftId > 0 && sec.shift_id > 0 && sec.shift_id !== shiftId) { return false; }
                return true;
            });
        }

        function babClassGroups(classId) {
            if (!classId) { return []; }
            return BAB_DATA.groups.filter(function (g) { return g.class_id === classId; });
        }

        function babClassSubjects(classId, groupId) {
            if (!classId) { return []; }
            return BAB_DATA.subjects.filter(function (s) {
                if (s.class_id !== classId) { return false; }
                if (groupId > 0 && s.group_id > 0 && s.group_id !== groupId) { return false; }
                return true;
            });
        }

        function babSessionTerms(sessionId) {
            if (!sessionId) { return BAB_DATA.terms.slice(); }
            return BAB_DATA.terms.filter(function (t) { return !t.session_id || t.session_id === sessionId; });
        }

        function babSessionParts(sessionId) {
            if (!sessionId) { return BAB_DATA.parts.slice(); }
            return BAB_DATA.parts.filter(function (p) { return !p.session_id || p.session_id === sessionId; });
        }

        function findBabRoutineDate(ids, subId) {
            if (!ids.classId || !ids.termId || !subId) { return ''; }
            var bestScore = -1;
            var bestDate = '';
            BAB_DATA.routines.forEach(function (r) {
                // [session_id, class_id, shift_id, section_id, term_id, part_id, subject_id, dateStr]
                if (r[1] !== ids.classId || r[4] !== ids.termId || r[6] !== subId) { return; }
                if (ids.partId > 0 && r[5] > 0 && r[5] !== ids.partId) { return; }
                if (ids.shiftId > 0 && r[2] > 0 && r[2] !== ids.shiftId) { return; }
                if (ids.sectionId > 0 && r[3] > 0 && r[3] !== ids.sectionId) { return; }
                if (ids.sessionId > 0 && r[0] > 0 && r[0] !== ids.sessionId) { return; }
                var score = 0;
                if (r[0] === ids.sessionId && ids.sessionId > 0) { score += 8; }
                if (r[2] === ids.shiftId && ids.shiftId > 0) { score += 4; }
                if (r[3] === ids.sectionId && ids.sectionId > 0) { score += 4; }
                if (r[5] === ids.partId && ids.partId > 0) { score += 2; }
                if (score > bestScore) {
                    bestScore = score;
                    bestDate = r[7];
                }
            });
            return bestDate;
        }

        function syncBabSingleDateFromRoutine(force) {
            var ids = babGetIds();
            var dateInput = document.getElementById('babExamDateInput');
            var manualEl = document.getElementById('babExamDateManual');
            if (!dateInput) { return; }
            if (!force && manualEl && manualEl.value === '1') { return; }
            if (force && manualEl) { manualEl.value = '0'; }
            var found = findBabRoutineDate(ids, ids.subjectId);
            babSetFpInput(dateInput, found);
        }

        function clearBabSingleDate() {
            var dateInput = document.getElementById('babExamDateInput');
            var manualEl = document.getElementById('babExamDateManual');
            if (manualEl) { manualEl.value = '1'; }
            babSetFpInput(dateInput, '');
        }

        function rebuildBabScheduleCards(useSavedDates, forceFromRoutine) {
            var listEl = document.getElementById('babSubjectDateList');
            var statusBadge = document.getElementById('babScheduleStatusBadge');
            if (!listEl) { return; }
            var ids = babGetIds();
            var subs = babClassSubjects(ids.classId, ids.groupId);
            listEl.innerHTML = '';

            if (!ids.classId || subs.length === 0) {
                if (statusBadge) {
                    statusBadge.className = 'badge bg-secondary-subtle text-secondary border';
                    statusBadge.textContent = ids.classId ? 'এই ক্লাসে কোনো Active বিষয় নেই' : 'প্রথমে Class ও Exam Term নির্বাচন করুন';
                }
                listEl.innerHTML = '<div class="col-12 text-muted small py-2">' + (ids.classId ? 'এই ক্লাসের কোনো Active বিষয় পাওয়া যায়নি।' : 'প্রথমে উপরে থেকে Class ও Exam Term নির্বাচন করুন।') + '</div>';
                return;
            }

            var savedMap = (useSavedDates && BAB_DATA.prev && BAB_DATA.prev.subject_dates) ? BAB_DATA.prev.subject_dates : null;
            var missingCount = 0;

            subs.forEach(function (sub) {
                var routineD = findBabRoutineDate(ids, sub.id);
                var val = routineD;
                var userEdited = false;
                if (savedMap && Object.prototype.hasOwnProperty.call(savedMap, String(sub.id))) {
                    val = String(savedMap[String(sub.id)] || '');
                    userEdited = true;
                } else if (!forceFromRoutine && !useSavedDates) {
                    val = routineD;
                }

                var col = document.createElement('div');
                col.className = 'col-lg-3 col-md-4 col-sm-6 bab-sub-date-item';
                col.dataset.sub = String(sub.id);

                var badgeHtml = '';
                var statusHtml = '';
                if (routineD && val === routineD) {
                    badgeHtml = '<span class="bab-sub-badge badge bg-success-subtle text-success border border-success-subtle" style="font-size:9px;"><i class="fa-solid fa-check me-1"></i>From Routine</span>';
                    statusHtml = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>From Exam Routine</span>';
                } else if (val !== '') {
                    badgeHtml = '<span class="bab-sub-badge badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:9px;">Custom Date</span>';
                    statusHtml = '<span class="text-primary"><i class="fa-solid fa-pen me-1"></i>Custom Exam Date</span>';
                } else {
                    badgeHtml = '<span class="bab-sub-badge badge bg-warning-subtle text-warning-emphasis border border-warning-subtle" style="font-size:9px;">No Routine</span>';
                    statusHtml = '<span class="text-danger fw-semibold"><i class="fa-solid fa-circle-exclamation me-1"></i>Routine not found. Add custom date</span>';
                    missingCount++;
                }

                col.innerHTML =
                    '<div class="p-2 border rounded bg-white shadow-sm h-100">' +
                        '<div class="d-flex justify-content-between align-items-center mb-1 gap-1">' +
                            '<label class="fw-bold small mb-0 text-truncate" title="' + babEsc(sub.name) + '">' + babEsc(sub.name) + '</label>' +
                            badgeHtml +
                        '</div>' +
                        '<div class="input-group input-group-sm">' +
                            '<input type="text" name="subject_dates[' + sub.id + ']" data-sub="' + sub.id + '" class="form-control form-control-sm bab-sub-date-input" data-fp-format="d M Y" autocomplete="off" placeholder="ফাঁকা / তারিখ দিন">' +
                            '<button type="button" class="btn btn-outline-secondary bab-sub-clear" title="তারিখ মুছুন"><i class="fa-solid fa-xmark"></i></button>' +
                        '</div>' +
                        '<div class="bab-sub-status small mt-1" style="font-size:10px;">' + statusHtml + '</div>' +
                    '</div>';

                listEl.appendChild(col);
                var inp = col.querySelector('.bab-sub-date-input');
                var clr = col.querySelector('.bab-sub-clear');
                if (userEdited) { inp.dataset.userEdited = '1'; }
                inp.value = val;
                if (typeof window.flatpickr === 'function') {
                    inp._fp = window.flatpickr(inp, { dateFormat: 'd M Y', allowInput: true, disableMobile: true });
                    if (val) { inp._fp.setDate(val, false); }
                }

                function markEdited() {
                    inp.dataset.userEdited = '1';
                    var badgeEl = col.querySelector('.bab-sub-badge');
                    var statusEl = col.querySelector('.bab-sub-status');
                    var curV = (inp.value || '').trim();
                    if (curV === '') {
                        badgeEl.className = 'bab-sub-badge badge bg-secondary-subtle text-secondary border';
                        badgeEl.textContent = 'Blank';
                        statusEl.innerHTML = '<span class="text-muted">Cleared (Blank on sheet)</span>';
                    } else if (routineD && curV === routineD) {
                        badgeEl.className = 'bab-sub-badge badge bg-success-subtle text-success border border-success-subtle';
                        badgeEl.innerHTML = '<i class="fa-solid fa-check me-1"></i>From Routine';
                        statusEl.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>From Exam Routine</span>';
                    } else {
                        badgeEl.className = 'bab-sub-badge badge bg-info-subtle text-info-emphasis border border-info-subtle';
                        badgeEl.textContent = 'Custom Date';
                        statusEl.innerHTML = '<span class="text-primary"><i class="fa-solid fa-pen me-1"></i>Custom Exam Date</span>';
                    }
                    refreshBabScheduleSummaryBadge();
                }

                inp.addEventListener('change', markEdited);
                clr.addEventListener('click', function () {
                    babSetFpInput(inp, '');
                    markEdited();
                });
            });

            refreshBabScheduleSummaryBadge();
        }

        function refreshBabScheduleSummaryBadge() {
            var statusBadge = document.getElementById('babScheduleStatusBadge');
            if (!statusBadge) { return; }
            var items = document.querySelectorAll('#babSubjectDateList .bab-sub-date-item');
            var total = items.length;
            if (total === 0) {
                statusBadge.className = 'badge bg-secondary-subtle text-secondary border';
                statusBadge.textContent = 'ক্লাস নির্বাচন করুন';
                return;
            }
            var filled = 0;
            items.forEach(function (item) {
                var inp = item.querySelector('.bab-sub-date-input');
                if (inp && (inp.value || '').trim() !== '') { filled++; }
            });
            var missing = total - filled;
            if (missing > 0) {
                statusBadge.className = 'badge bg-warning-subtle text-danger border border-warning-subtle';
                statusBadge.innerHTML = '<i class="fa-solid fa-triangle-exclamation me-1"></i>' + filled + '/' + total + ' টি বিষয়ে তারিখ আছে (' + missing + ' টি ফাঁকা)';
            } else {
                statusBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                statusBadge.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i>সবগুলো বিষয়ের তারিখ সেট আছে (' + total + ' টি বিষয়)';
            }
        }

        function refreshBabNonEditedScheduleDates(forceOverwrite) {
            var ids = babGetIds();
            var items = document.querySelectorAll('#babSubjectDateList .bab-sub-date-item');
            if (items.length === 0) {
                rebuildBabScheduleCards(false, true);
                return;
            }
            items.forEach(function (item) {
                var subId = Number(item.dataset.sub || 0);
                var inp = item.querySelector('.bab-sub-date-input');
                var badgeEl = item.querySelector('.bab-sub-badge');
                var statusEl = item.querySelector('.bab-sub-status');
                if (!inp) { return; }
                if (!forceOverwrite && inp.dataset.userEdited === '1') { return; }
                if (forceOverwrite) { delete inp.dataset.userEdited; }
                var routineD = findBabRoutineDate(ids, subId);
                babSetFpInput(inp, routineD);
                if (routineD) {
                    badgeEl.className = 'bab-sub-badge badge bg-success-subtle text-success border border-success-subtle';
                    badgeEl.innerHTML = '<i class="fa-solid fa-check me-1"></i>From Routine';
                    statusEl.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>From Exam Routine</span>';
                } else {
                    badgeEl.className = 'bab-sub-badge badge bg-warning-subtle text-warning-emphasis border border-warning-subtle';
                    badgeEl.textContent = 'No Routine';
                    statusEl.innerHTML = '<span class="text-danger fw-semibold"><i class="fa-solid fa-circle-exclamation me-1"></i>Routine not found. Add custom date</span>';
                }
            });
            refreshBabScheduleSummaryBadge();
        }

        function reloadBabMultiFromRoutine() {
            refreshBabNonEditedScheduleDates(true);
        }

        function clearBabMultiDates() {
            var items = document.querySelectorAll('#babSubjectDateList .bab-sub-date-item');
            items.forEach(function (item) {
                var inp = item.querySelector('.bab-sub-date-input');
                var badgeEl = item.querySelector('.bab-sub-badge');
                var statusEl = item.querySelector('.bab-sub-status');
                if (!inp) { return; }
                babSetFpInput(inp, '');
                inp.dataset.userEdited = '1';
                badgeEl.className = 'bab-sub-badge badge bg-secondary-subtle text-secondary border';
                badgeEl.textContent = 'Blank';
                statusEl.innerHTML = '<span class="text-muted">Cleared (Blank on sheet)</span>';
            });
            refreshBabScheduleSummaryBadge();
        }

        // ---- Strict Top-to-Bottom Cascading Handlers ----
        function onBabSessionChange() {
            var sessionId = Number(document.getElementById('babSessionSelect')?.value || 0);
            var clsSel = document.getElementById('babClassSelect');
            if (clsSel) { clsSel.value = ''; }
            babRebuildSelect(document.getElementById('babShiftSelect'), [], 'Select Class first', '', true);
            babRebuildSelect(document.getElementById('babSectionSelect'), [], 'Select Shift first', '', true);
            babRebuildSelect(document.getElementById('babGroupSelect'), [], 'All Group', '0', false);
            babRebuildSelect(document.getElementById('babTermSelect'), babSessionTerms(sessionId), 'Select Term', '', false);
            babRebuildSelect(document.getElementById('babPartSelect'), babSessionParts(sessionId), 'Select Exam Part', '', false);
            babRebuildSelect(document.getElementById('babSubjectSelect'), [], '-- হাতে লেখার জন্য ফাঁকা (Blank) --', '0', true);
            clearBabSingleDate();
            var manualEl = document.getElementById('babExamDateManual');
            if (manualEl) { manualEl.value = '0'; }
            rebuildBabScheduleCards(false, true);
        }

        function onBabClassChange() {
            var classId = Number(document.getElementById('babClassSelect')?.value || 0);
            var shSel = document.getElementById('babShiftSelect');
            var secSel = document.getElementById('babSectionSelect');
            var grpSel = document.getElementById('babGroupSelect');
            var subSel = document.getElementById('babSubjectSelect');
            var tplSel = document.getElementById('babTemplateSelect');
            var isMulti = tplSel && (tplSel.value === 'private_matrix' || tplSel.value === 'private_matrix_photo' || tplSel.value === 'single_student_diploma');

            var availShifts = babClassShifts(classId);
            babRebuildSelect(shSel, availShifts, classId ? 'Select Shift' : 'Select Class first', '', !classId);
            babRebuildSelect(secSel, [], classId ? 'Select Shift first' : 'Select Class first', '', true);
            babRebuildSelect(grpSel, babClassGroups(classId), 'All Group', '0', false);
            babRebuildSelect(subSel, babClassSubjects(classId, 0), '-- হাতে লেখার জন্য ফাঁকা (Blank) --', '0', isMulti || !classId);

            var manualEl = document.getElementById('babExamDateManual');
            if (manualEl) { manualEl.value = '0'; }
            babSetFpInput(document.getElementById('babExamDateInput'), '');
            rebuildBabScheduleCards(false, true);
        }

        function onBabShiftChange() {
            var ids = babGetIds();
            var secSel = document.getElementById('babSectionSelect');
            var availSecs = (ids.classId && ids.shiftId) ? babClassShiftSections(ids.classId, ids.shiftId) : [];
            babRebuildSelect(secSel, availSecs, ids.shiftId ? 'Select Section' : 'Select Shift first', '', !(ids.classId && ids.shiftId));
            syncBabSingleDateFromRoutine(false);
            refreshBabNonEditedScheduleDates(false);
        }

        function onBabSectionChange() {
            syncBabSingleDateFromRoutine(false);
            refreshBabNonEditedScheduleDates(false);
        }

        function onBabGroupChange() {
            var ids = babGetIds();
            var tplSel = document.getElementById('babTemplateSelect');
            var isMulti = tplSel && (tplSel.value === 'private_matrix' || tplSel.value === 'private_matrix_photo' || tplSel.value === 'single_student_diploma');
            babRebuildSelect(
                document.getElementById('babSubjectSelect'),
                babClassSubjects(ids.classId, ids.groupId),
                '-- হাতে লেখার জন্য ফাঁকা (Blank) --',
                '0',
                isMulti || !ids.classId
            );
            var manualEl = document.getElementById('babExamDateManual');
            if (manualEl) { manualEl.value = '0'; }
            babSetFpInput(document.getElementById('babExamDateInput'), '');
            rebuildBabScheduleCards(false, true);
        }

        function onBabTermChange() {
            syncBabSingleDateFromRoutine(true);
            refreshBabNonEditedScheduleDates(true);
        }

        function onBabPartChange() {
            syncBabSingleDateFromRoutine(false);
            refreshBabNonEditedScheduleDates(false);
        }

        function onBabSingleSubjectChange() {
            syncBabSingleDateFromRoutine(true);
        }

        function toggleBabScheduleCollapse(e) {
            if (e && e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT')) { return; }
            var body = document.getElementById('babMultiScheduleBody');
            var icon = document.getElementById('babScheduleToggleIcon');
            var txt = document.getElementById('babScheduleToggleText');
            if (!body) { return; }
            var isClosed = (body.style.display === 'none');
            body.style.display = isClosed ? '' : 'none';
            if (icon) { icon.className = isClosed ? 'fa-solid fa-chevron-up ms-1' : 'fa-solid fa-chevron-down ms-1'; }
            if (txt) { txt.textContent = isClosed ? 'লুকিয়ে রাখুন (সংক্ষেপ করুন)' : 'তারিখ দেখুন / পরিবর্তন করুন'; }
        }

        function toggleBabSubjectField() {
            var tplSel = document.getElementById('babTemplateSelect');
            var wrap = document.getElementById('babSubjectWrap');
            var subSel = document.getElementById('babSubjectSelect');
            var dateWrap = document.getElementById('babExamDateWrap');
            var dateInput = document.getElementById('babExamDateInput');
            var multiCard = document.getElementById('babMultiScheduleCard');
            if (!tplSel) { return; }
            var isMulti = (tplSel.value === 'private_matrix' || tplSel.value === 'private_matrix_photo' || tplSel.value === 'single_student_diploma');
            var classId = Number(document.getElementById('babClassSelect')?.value || 0);
            if (wrap) { wrap.style.display = isMulti ? 'none' : ''; }
            if (subSel) { subSel.disabled = isMulti || !classId; }
            if (dateWrap) { dateWrap.style.display = isMulti ? 'none' : ''; }
            if (dateInput) { dateInput.disabled = isMulti; }
            if (multiCard) { multiCard.style.display = isMulti ? '' : 'none'; }
        }

        (function initBabForm() {
            var p = BAB_DATA.prev || {};
            var sid = Number(p.session_id || 0);
            var cid = Number(p.class_id || 0);
            var shid = Number(p.shift_id || 0);
            var secid = Number(p.section_id || 0);
            var gid = Number(p.group_id || 0);
            var tid = Number(p.term_id || 0);
            var pid = Number(p.part_id || 0);
            var subid = Number(p.subject_id || 0);

            var sessSel = document.getElementById('babSessionSelect');
            if (sessSel && sid > 0) { sessSel.value = String(sid); }
            babRebuildSelect(document.getElementById('babTermSelect'), babSessionTerms(sid), 'Select Term', tid > 0 ? String(tid) : '', false);
            babRebuildSelect(document.getElementById('babPartSelect'), babSessionParts(sid), 'Select Exam Part', pid > 0 ? String(pid) : '', false);

            var clsSel = document.getElementById('babClassSelect');
            if (clsSel) { clsSel.value = cid > 0 ? String(cid) : ''; }

            var availShifts = babClassShifts(cid);
            var chosenShift = babRebuildSelect(document.getElementById('babShiftSelect'), availShifts, cid ? 'Select Shift' : 'Select Class first', shid > 0 ? String(shid) : '', !cid);
            var activeShiftId = Number(chosenShift || 0);

            var availSecs = (cid && activeShiftId) ? babClassShiftSections(cid, activeShiftId) : [];
            babRebuildSelect(document.getElementById('babSectionSelect'), availSecs, activeShiftId ? 'Select Section' : (cid ? 'Select Shift first' : 'Select Class first'), secid > 0 ? String(secid) : '', !(cid && activeShiftId));

            var chosenGrp = babRebuildSelect(document.getElementById('babGroupSelect'), babClassGroups(cid), 'All Group', gid > 0 ? String(gid) : '0', false);
            var activeGrpId = Number(chosenGrp || 0);

            babRebuildSelect(document.getElementById('babSubjectSelect'), babClassSubjects(cid, activeGrpId), '-- হাতে লেখার জন্য ফাঁকা (Blank) --', subid > 0 ? String(subid) : '0', !cid);

            var dateInput = document.getElementById('babExamDateInput');
            var manualEl = document.getElementById('babExamDateManual');
            if (dateInput) {
                dateInput.addEventListener('change', function () {
                    if (manualEl) { manualEl.value = '1'; }
                });
                dateInput.addEventListener('input', function () {
                    if (manualEl) { manualEl.value = '1'; }
                });
            }

            toggleBabSubjectField();
            rebuildBabScheduleCards(true, false);
        })();
    </script>
<?php endif; ?>
