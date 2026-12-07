<?php
// admin/admission_seat_plan.php - Admission Module > Admission Test/Lottery > Seat Plan
require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/seat_card_helper.php';
if (!sp_module_enabled('admission')) {
    echo '<div class="alert alert-warning">Admission মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'admission_seat_plan');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'admission_seat_plan')) {
    include __DIR__ . '/access_denied.php';
    return;
}

function adsp_v($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS admission_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        class_id INT NOT NULL,
        branch_id INT NOT NULL DEFAULT 0,
        method ENUM('None','Test','Lottery') NOT NULL DEFAULT 'None',
        total_seats INT NULL,
        full_marks INT NULL,
        pass_marks INT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_session_class_branch (session_id, class_id, branch_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
try {
    $asBranchCol = $pdo->query("SHOW COLUMNS FROM admission_settings LIKE 'branch_id'")->fetch();
    if (!$asBranchCol) {
        $pdo->exec("ALTER TABLE admission_settings ADD COLUMN branch_id INT NOT NULL DEFAULT 0 AFTER class_id");
    }
    if (!function_exists('erp_once_per_pdo') || erp_once_per_pdo($pdo, 'adm_settings_branch_idx')) {
        $old_idx = $pdo->query("SHOW INDEX FROM admission_settings WHERE Key_name = 'uniq_session_class'")->fetchAll();
        if ($old_idx) {
            $cols = array_column($old_idx, 'Column_name');
            if (!in_array('branch_id', $cols, true)) {
                $pdo->exec("ALTER TABLE admission_settings DROP INDEX uniq_session_class, ADD UNIQUE KEY uniq_session_class_branch (session_id, class_id, branch_id)");
            }
        }
    }
} catch (Throwable $e) {
}

$cur_bid = (int) (branch_current_id() ?? 0);

$institute = $pdo->query("SELECT institute_name, logo_path FROM institute_settings WHERE id = 1")->fetch();
if ($cur_bid > 0) {
    $adsp_br_st = $pdo->prepare("SELECT branch_name FROM branches WHERE id = ? LIMIT 1");
    $adsp_br_st->execute([$cur_bid]);
    $adsp_branch = $adsp_br_st->fetch();
} else {
    $adsp_branch = $pdo->query("SELECT branch_name FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$adsp_ac_settings = ac_load_settings($pdo, $cur_bid > 0 ? $cur_bid : null, 'admission');
$adsp_inst_name = trim((string) ($adsp_ac_settings['custom_institute_name'] ?? ''))
    ?: (trim((string) ($adsp_branch['branch_name'] ?? '')) ?: trim((string) ($institute['institute_name'] ?? '')));
$adsp_logo_path = trim((string) ($adsp_ac_settings['logo_path'] ?? ''))
    ?: trim((string) ($institute['logo_path'] ?? ''));
$adsp_school_pow = !isset($adsp_ac_settings['show_powered_by_seat']) || !empty($adsp_ac_settings['show_powered_by_seat']);
$adsp_show_powered = erp_branding_resolve_show('seat_plan', $adsp_school_pow);
$adsp_templates = [
    'modern_card' => 'Modern Card (QR + Photo)',
    'ribbon_10up' => 'Ribbon Compact (2×5 — 10 Cards/Page)',
];
$sessions  = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE status = 'Active' ORDER BY id DESC")->fetchAll();
$mediums   = $pdo->query("SELECT id, medium_name FROM academic_mediums WHERE status = 'Active' ORDER BY id ASC")->fetchAll();

$sh_w = ["status = 'Active'"]; $sh_p = [];
branch_apply_filter($sh_w, $sh_p, 'branch_id');
$sh_st = $pdo->prepare("SELECT id, medium_id, shift_name FROM academic_shifts WHERE " . implode(' AND ', $sh_w) . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();

$classes   = $pdo->query("SELECT id, medium_id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();

$sec_w = ["status = 'Active'"]; $sec_p = [];
branch_apply_filter($sec_w, $sec_p, 'branch_id');
$sec_st = $pdo->prepare("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
$sec_st->execute($sec_p);
$sections = $sec_st->fetchAll();

$current_session = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();

$sp_err = $_SESSION['sp_err'] ?? '';
unset($_SESSION['sp_err']);

// ---------------------------------------------------------------
// Exam Room Seat Plan ফর্ম সাবমিট -> সেশনে রেখে output ভিউতে রিডাইরেক্ট
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_seat_plan'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sp_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=admission_seat_plan');
        exit();
    }
    $f_session_id = (int) ($_POST['session_id'] ?? 0);
    $f_class_id   = (int) ($_POST['class_id'] ?? 0);

    if ($f_session_id <= 0 || $f_class_id <= 0) {
        $_SESSION['sp_err'] = 'Session এবং Class আবশ্যক।';
        header('Location: index.php?page=admission_seat_plan');
        exit();
    }

    $adsp_tpl = (($_POST['template'] ?? 'modern_card') === 'ribbon_10up') ? 'ribbon_10up' : 'modern_card';
    $_SESSION['adsp_generate'] = [
        'session_id' => $f_session_id,
        'medium_id'  => (int) ($_POST['medium_id'] ?? 0),
        'shift_id'   => (int) ($_POST['shift_id'] ?? 0),
        'class_id'   => $f_class_id,
        'section_id' => (int) ($_POST['section_id'] ?? 0),
        'room'       => trim($_POST['room'] ?? ''),
        'exam_date'  => trim($_POST['exam_date'] ?? ''),
        'template'   => $adsp_tpl,
        'color_mode' => (($_POST['color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color',
        'show_photo' => array_key_exists('show_photo', $_POST) ? (!empty($_POST['show_photo']) ? 1 : 0) : 1,
    ];
    header('Location: index.php?page=admission_seat_plan&view=cards');
    exit();
}

$view = $_GET['view'] ?? 'plan';

// =================================================================
// VIEW: exam room seat কার্ড আউটপুট
// =================================================================
if ($view === 'cards'):
    $g = $_SESSION['adsp_generate'] ?? [];
    if (!$g) { header('Location: index.php?page=admission_seat_plan'); exit(); }

    $card_tpl = isset($_GET['template'])
        ? (($_GET['template'] === 'ribbon_10up') ? 'ribbon_10up' : 'modern_card')
        : (($g['template'] ?? 'modern_card') === 'ribbon_10up' ? 'ribbon_10up' : 'modern_card');
    $card_color = isset($_GET['color_mode'])
        ? (($_GET['color_mode'] === 'grayscale') ? 'grayscale' : 'color')
        : (($g['color_mode'] ?? 'color') === 'grayscale' ? 'grayscale' : 'color');
    $card_photo = isset($_GET['show_photo'])
        ? (!empty($_GET['show_photo']) ? 1 : 0)
        : (array_key_exists('show_photo', $g) ? (int) $g['show_photo'] : 1);
    $_SESSION['adsp_generate']['template'] = $card_tpl;
    $_SESSION['adsp_generate']['color_mode'] = $card_color;
    $_SESSION['adsp_generate']['show_photo'] = $card_photo;

    $where = ["students.session_id = ?", "students.class_id = ?", "students.status = 'Pending'", "students.admission_result IS NULL"];
    $params = [$g['session_id'], $g['class_id']];
    branch_apply_filter($where, $params, 'students.branch_id');
    if (!empty($g['shift_id']))   { $where[] = 'students.shift_id = ?';   $params[] = $g['shift_id']; }
    if (!empty($g['section_id'])) { $where[] = 'students.section_id = ?'; $params[] = $g['section_id']; }

    $sql = "SELECT students.*, academic_classes.class_name, academic_sections.section_name, academic_shifts.shift_name, academic_groups.group_name
            FROM students
            LEFT JOIN academic_classes ON academic_classes.id = students.class_id
            LEFT JOIN academic_sections ON academic_sections.id = students.section_id
            LEFT JOIN academic_shifts ON academic_shifts.id = students.shift_id
            LEFT JOIN academic_groups ON academic_groups.id = students.group_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY (students.roll_no + 0) ASC, students.roll_no ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $cand_students = $stmt->fetchAll();
    $room = trim((string) ($g['room'] ?? ''));
    $exam_date = trim((string) ($g['exam_date'] ?? ''));
    ?>
    <?php if ($card_tpl === 'ribbon_10up'): ?>
        <?php echo sc_css('ribbon_10up'); ?>
    <?php else: ?>
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff; } }
        .seatcard {
            width: 330px; border: 1px solid #333; border-radius: 4px; padding: 12px 14px;
            display: inline-block; vertical-align: top; margin: 6px; font-family: Arial, sans-serif;
            page-break-inside: avoid; background: #fff; text-align: left;
        }
        .seatcard .sc-top { display: flex; justify-content: space-between; align-items: flex-start; }
        .seatcard .sc-qr { width: 60px; height: 60px; }
        .seatcard .sc-photo { width: 55px; height: 65px; object-fit: cover; border: 1px solid #999; border-radius: 3px; background: #eee; }
        .seatcard .sc-inst { flex: 1; text-align: center; font-size: 13px; font-weight: bold; color: #1e3a8a; padding: 0 6px; }
        .seatcard .sc-inst small { display: block; font-weight: normal; color: #2563eb; font-size: 10.5px; }
        .seatcard .sc-title { text-align: center; font-weight: bold; font-size: 13px; margin-top: 6px; }
        .seatcard .sc-badge {
            display: block; text-align: center; font-weight: bold; font-size: 12px; margin: 6px auto 8px;
            background: #eef2ff; border: 1px solid #c7d2fe; border-radius: 3px; padding: 3px 0; width: 80%;
        }
        .seatcard .sc-info { font-size: 12.5px; line-height: 1.9; }
        .seatcard .sc-info .row2 { display: flex; justify-content: space-between; }
        .adsp-gray img, .adsp-gray canvas { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
    </style>
    <?php endif; ?>

    <div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <a href="index.php?page=admission_seat_plan" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <form method="GET" class="d-flex align-items-center gap-2 flex-wrap">
                <input type="hidden" name="page" value="admission_seat_plan">
                <input type="hidden" name="view" value="cards">
                <select name="template" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <?php foreach ($adsp_templates as $tk => $tlbl): ?>
                        <option value="<?php echo adsp_v($tk); ?>"<?php echo $card_tpl === $tk ? ' selected' : ''; ?>><?php echo adsp_v($tlbl); ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="color_mode" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="color"<?php echo $card_color === 'color' ? ' selected' : ''; ?>>Color</option>
                    <option value="grayscale"<?php echo $card_color === 'grayscale' ? ' selected' : ''; ?>>Grayscale (B&amp;W)</option>
                </select>
                <select name="show_photo" data-ss="off" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
                    <option value="1"<?php echo $card_photo === 1 ? ' selected' : ''; ?>>With Photo</option>
                    <option value="0"<?php echo $card_photo === 0 ? ' selected' : ''; ?>>Without Photo</option>
                </select>
            </form>
            <button type="button" class="btn btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-download"></i> Print / Download PDF</button>
        </div>
    </div>

    <?php if (!$cand_students): ?>
        <div class="card-custom"><p class="text-muted mb-0">নির্বাচিত ফিল্টারে কোনো Pending আবেদনকারী পাওয়া যায়নি।</p></div>
    <?php elseif ($card_tpl === 'ribbon_10up'): ?>
        <?php
        $adsp_cards = [];
        foreach ($cand_students as $st) {
            $adsp_cards[] = [
                'institute'       => $adsp_inst_name,
                'logo'            => $adsp_logo_path,
                'room'            => $room,
                'term'            => 'Admission Test' . ($exam_date !== '' ? ' (' . $exam_date . ')' : ''),
                'part'            => '',
                'year'            => date('Y'),
                'name'            => $st['name_en'],
                'class'           => $st['class_name'] ?? '',
                'shift'           => $st['shift_name'] ?? '',
                'section'         => $st['section_name'] ?? '',
                'group'           => $st['group_name'] ?? '',
                'roll'            => $st['roll_no'],
                'student_id'      => $st['student_id'],
                'photo'           => $st['photo_path'] ?? '',
                'show_photo'      => ($card_photo === 1),
                'show_powered_by' => $adsp_show_powered,
                'is_admission'    => true,
            ];
        }
        echo sc_render_seat_plan($adsp_cards, [
            'template'        => 'ribbon_10up',
            'color_mode'      => $card_color,
            'institute'       => $adsp_inst_name,
            'logo'            => $adsp_logo_path,
            'show_photo'      => ($card_photo === 1),
            'show_powered_by' => $adsp_show_powered,
        ]);
        ?>
    <?php else: ?>
        <div class="text-center<?php echo $card_color === 'grayscale' ? ' adsp-gray' : ''; ?>">
            <?php foreach ($cand_students as $i => $st): ?>
                <div class="seatcard">
                    <div class="sc-top">
                        <div class="sc-qr" id="adspqr-<?php echo (int) $i; ?>"></div>
                        <div class="sc-inst">
                            <?php echo adsp_v($adsp_inst_name); ?>
                            <?php if ($room !== ''): ?><small>Room : <?php echo adsp_v($room); ?></small><?php endif; ?>
                        </div>
                        <?php if ($card_photo === 1): ?>
                            <?php if (!empty($st['photo_path'])): ?>
                                <img class="sc-photo" src="../<?php echo adsp_v($st['photo_path']); ?>">
                            <?php else: ?>
                                <div class="sc-photo d-flex align-items-center justify-content-center text-muted" style="font-size:9px;">Photo</div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>

                    <div class="sc-title">Admission Test<?php echo $exam_date !== '' ? ' — ' . adsp_v($exam_date) : ''; ?></div>
                    <div class="sc-badge">Exam Seat Layout</div>

                    <div class="sc-info">
                        <div><strong>Name :</strong> <?php echo adsp_v($st['name_en']); ?></div>
                        <div class="row2">
                            <span><strong>Class :</strong> <?php echo adsp_v($st['class_name'] ?? '-'); ?></span>
                            <span><strong>Section :</strong> <?php echo adsp_v($st['section_name'] ?? '-'); ?></span>
                        </div>
                        <div class="row2">
                            <span><strong>App. No :</strong> <?php echo adsp_v($st['roll_no']); ?></span>
                            <span><strong>Applicant ID :</strong> <?php echo adsp_v($st['student_id']); ?></span>
                        </div>
                    </div>
                    <?php
                    echo erp_render_powered_by_block([
                        'surface'     => 'seat_plan',
                        'school_pref' => $adsp_school_pow,
                        'size'        => 'pos',
                        'align'       => 'right',
                        'border_top'  => true,
                    ]);
                    ?>
                </div>
            <?php endforeach; ?>
        </div>

        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
        <script>
            <?php foreach ($cand_students as $i => $st): ?>
                (function () {
                    var el = document.getElementById('adspqr-<?php echo (int) $i; ?>');
                    if (el && window.QRCode) {
                        new QRCode(el, { text: <?php echo json_encode((string) $st['student_id']); ?>, width: 60, height: 60 });
                    }
                })();
            <?php endforeach; ?>
        </script>
    <?php endif; ?>

<?php else: ?>
<div class="card-custom mb-3 no-print">
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=admission_settings" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-sliders"></i> Settings</a>
        <a href="index.php?page=admission_applicants" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-list-check"></i> Applied Student List</a>
        <a href="index.php?page=admission_mark_entry" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-pen-to-square"></i> Mark Entry</a>
        <a href="index.php?page=admission_publish" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-bullhorn"></i> Result / Publish</a>
        <a href="index.php?page=admission_seat_plan" class="btn btn-primary btn-sm"><i class="fa-solid fa-chair"></i> Seat Plan</a>
    </div>
</div>

<?php
$sr_session_id = (int) ($_GET['sr_session'] ?? ($current_session['id'] ?? 0));
$summary_rows = [];
if ($sr_session_id) {
    $es = $pdo->prepare("SELECT * FROM admission_settings WHERE session_id = ? AND branch_id = ?");
    $es->execute([$sr_session_id, $cur_bid]);
    $settings_by_class = [];
    foreach ($es->fetchAll() as $row) { $settings_by_class[(int) $row['class_id']] = $row; }

    $csw = ["session_id = ?", "(status = 'Pending' OR admission_result IS NOT NULL)"];
    $csp = [$sr_session_id];
    branch_apply_filter($csw, $csp, 'branch_id');

    $cs = $pdo->prepare(
        "SELECT class_id,
            SUM(CASE WHEN status = 'Pending' AND admission_result IS NULL THEN 1 ELSE 0 END) AS pending_cnt,
            SUM(CASE WHEN admission_result = 'Selected' THEN 1 ELSE 0 END) AS selected_cnt,
            SUM(CASE WHEN admission_result = 'Waitlisted' THEN 1 ELSE 0 END) AS waitlisted_cnt,
            SUM(CASE WHEN admission_result = 'Rejected' THEN 1 ELSE 0 END) AS rejected_cnt
         FROM students WHERE " . implode(' AND ', $csw) . "
         GROUP BY class_id"
    );
    $cs->execute($csp);
    $counts_by_class = [];
    foreach ($cs->fetchAll() as $row) { $counts_by_class[(int) $row['class_id']] = $row; }

    foreach ($classes as $c) {
        $cid = (int) $c['id'];
        $set = $settings_by_class[$cid] ?? null;
        $cnt = $counts_by_class[$cid] ?? null;
        $total_seats = $set['total_seats'] ?? null;
        $selected = (int) ($cnt['selected_cnt'] ?? 0);
        $summary_rows[] = [
            'class_name' => $c['class_name'],
            'total_seats' => $total_seats,
            'applied' => (int) ($cnt['pending_cnt'] ?? 0) + $selected + (int) ($cnt['waitlisted_cnt'] ?? 0) + (int) ($cnt['rejected_cnt'] ?? 0),
            'selected' => $selected,
            'waitlisted' => (int) ($cnt['waitlisted_cnt'] ?? 0),
            'vacant' => $total_seats !== null ? max(0, (int) $total_seats - $selected) : null,
        ];
    }
}
?>

<div class="card-custom mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-secondary mb-0">১) Seat Summary Report</h6>
        <?php if ($summary_rows): ?>
            <button type="button" class="btn btn-outline-secondary btn-sm no-print" onclick="window.print()"><i class="fa-solid fa-download"></i> Print / Download</button>
        <?php endif; ?>
    </div>
    <form method="GET" action="index.php" class="row g-3 align-items-end mb-3 no-print">
        <input type="hidden" name="page" value="admission_seat_plan">
        <div class="col-sm-4">
            <label class="form-label fw-bold">Session</label>
            <select name="sr_session" class="form-select" onchange="this.form.submit()">
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $sr_session_id === (int) $s['id'] ? 'selected' : ''; ?>><?php echo adsp_v($s['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <?php if (!$summary_rows): ?>
        <p class="text-muted mb-0">এই Session-এর জন্য কোনো ডেটা পাওয়া যায়নি।</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr><th>Class</th><th>Total Seats</th><th>Applied</th><th>Selected</th><th>Waitlisted</th><th>Vacant Seats</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($summary_rows as $r): ?>
                        <tr>
                            <td><?php echo adsp_v($r['class_name']); ?></td>
                            <td><?php echo adsp_v($r['total_seats'] ?? '—'); ?></td>
                            <td><?php echo adsp_v($r['applied']); ?></td>
                            <td><?php echo adsp_v($r['selected']); ?></td>
                            <td><?php echo adsp_v($r['waitlisted']); ?></td>
                            <td><?php echo $r['vacant'] === null ? '—' : ('<span class="badge ' . ($r['vacant'] > 0 ? 'bg-success' : 'bg-secondary') . '">' . $r['vacant'] . '</span>'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="card-custom no-print">
    <h6 class="fw-bold text-secondary mb-3">২) Exam Room Seat Plan (প্রিন্টযোগ্য সিট কার্ড)</h6>
    <?php if ($sp_err): ?><div class="alert alert-danger py-2"><?php echo adsp_v($sp_err); ?></div><?php endif; ?>

    <form method="POST" action="index.php?page=admission_seat_plan">
        <?php echo csrf_field(); ?>
        <div class="row">
            <div class="col-md-4">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Session <span class="text-danger">*</span></label>
                    <div class="col-sm-8">
                        <select name="session_id" class="form-select" required>
                            <option value="">Select Session</option>
                            <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>" <?php echo (int) ($current_session['id'] ?? 0) === (int) $s['id'] ? 'selected' : ''; ?>><?php echo adsp_v($s['session_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Medium</label>
                    <div class="col-sm-8">
                        <select name="medium_id" id="adspMediumSelect" class="form-select" onchange="adspCascade('medium')">
                            <option value="">-- All Medium --</option>
                            <?php foreach ($mediums as $m): ?><option value="<?php echo (int) $m['id']; ?>"><?php echo adsp_v($m['medium_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Shift</label>
                    <div class="col-sm-8">
                        <select name="shift_id" id="adspShiftSelect" class="form-select" onchange="adspCascade('shift')">
                            <option value="">-- All Shift --</option>
                            <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>" data-medium="<?php echo (int) ($sh['medium_id'] ?? 0); ?>"><?php echo adsp_v($sh['shift_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Class <span class="text-danger">*</span></label>
                    <div class="col-sm-8">
                        <select name="class_id" id="adspClassSelect" class="form-select" required onchange="adspCascade('class')">
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>" data-medium="<?php echo (int) ($c['medium_id'] ?? 0); ?>"><?php echo adsp_v($c['class_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Section</label>
                    <div class="col-sm-8">
                        <select name="section_id" id="adspSectionSelect" class="form-select" disabled>
                            <option value="">Select Class first</option>
                            <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) ($sec['shift_id'] ?? 0); ?>" hidden><?php echo adsp_v($sec['section_name']); ?></option><?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Exam Date</label>
                    <div class="col-sm-8"><input type="date" name="exam_date" class="form-control"></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Room</label>
                    <div class="col-sm-8"><input type="text" name="room" class="form-control" placeholder="যেমন: 101"></div>
                </div>
                <div class="row mb-3 align-items-center">
                    <label class="col-sm-4 col-form-label fw-bold text-end">Template</label>
                    <div class="col-sm-8">
                        <select name="template" class="form-select">
                            <?php foreach ($adsp_templates as $tk => $tlbl): ?>
                                <option value="<?php echo adsp_v($tk); ?>"><?php echo adsp_v($tlbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <p class="text-muted small">শুধু ঐ Session+Class-এর <strong>Pending</strong> আবেদনকারীদের জন্য কার্ড তৈরি হবে (এখনো ফলাফল/ভর্তি নিশ্চিত হয়নি এমন সবাই)।</p>
        <hr>
        <div class="text-end">
            <button type="submit" name="generate_seat_plan" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;">Generate Seat Cards</button>
        </div>
    </form>
</div>

<script>
    function adspCascade(level) {
        const medId = document.getElementById('adspMediumSelect').value;
        const shSel = document.getElementById('adspShiftSelect');
        const clSel = document.getElementById('adspClassSelect');
        const secSel = document.getElementById('adspSectionSelect');

        if (level === 'medium') {
            Array.from(shSel.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = !!medId && opt.dataset.medium !== medId;
            });
            if (shSel.value && shSel.options[shSel.selectedIndex]?.hidden) { shSel.value = ''; }
            Array.from(clSel.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = !!medId && opt.dataset.medium !== medId;
            });
            if (clSel.value && clSel.options[clSel.selectedIndex]?.hidden) { clSel.value = ''; }
        }

        const shiftId = shSel.value;
        const classId = clSel.value;
        secSel.disabled = !classId;
        Array.from(secSel.options).forEach(opt => {
            if (!opt.value) { opt.hidden = false; return; }
            const okClass = !classId || opt.dataset.class === classId;
            const okShift = !shiftId || !opt.dataset.shift || opt.dataset.shift === shiftId;
            opt.hidden = !(okClass && okShift);
        });
        secSel.options[0].textContent = classId ? '-- সব Section --' : 'Select Class first';
        if (secSel.value && secSel.options[secSel.selectedIndex]?.hidden) {
            secSel.value = '';
        }
    }
    adspCascade('medium');
</script>
<?php endif; ?>
