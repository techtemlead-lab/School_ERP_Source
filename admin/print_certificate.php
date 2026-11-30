<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_certificate')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_certificate.php - Enterprise Multi-Size General Certificate & Bonafide Suite (প্রত্যয়নপত্র ও সনদপত্র)
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

function gcv($val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function gc_pronouns(?string $gender): array
{
    $g = strtolower(trim((string) ($gender ?? '')));
    if (in_array($g, ['female', 'f', 'girl', 'woman'], true)) {
        return ['subj' => 'she', 'Subj' => 'She', 'poss' => 'her', 'Poss' => 'Her', 'obj' => 'her'];
    }
    if (in_array($g, ['male', 'm', 'boy', 'man'], true)) {
        return ['subj' => 'he', 'Subj' => 'He', 'poss' => 'his', 'Poss' => 'His', 'obj' => 'him'];
    }
    return ['subj' => 'he/she', 'Subj' => 'He/She', 'poss' => 'his/her', 'Poss' => 'His/Her', 'obj' => 'him/her'];
}

function gc_normalize_template(?string $style): string
{
    $s = trim((string) ($style ?? ''));
    $legacy_map = [
        'style1'                => 'cert_landscape_merit',
        'style7'                => 'cert_landscape_merit',
        'style9_guilloche_gold' => 'cert_landscape_merit',
        'style2'                => 'cert_landscape_madrasah',
        'style10_emerald_crest' => 'cert_landscape_madrasah',
        'style3'                => 'cert_portrait_bonafide',
        'style8_ribbon_seal'    => 'cert_portrait_bonafide',
        'style4'                => 'cert_landscape_achievement',
        'style5'                => 'cert_portrait_conduct',
        'style6'                => 'cert_appreciation_honors',
        'blank'                 => 'custom',
    ];
    if (isset($legacy_map[$s])) {
        $s = $legacy_map[$s];
    }
    $valid = dt_cert_templates();
    return array_key_exists($s, $valid) ? $s : 'cert_landscape_merit';
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

dt_ensure_doc_settings_table($pdo, 'certificate_config', 'cert_landscape_merit');

try {
    $gc_inst_cols = $pdo->query("SHOW COLUMNS FROM institute_settings")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('website', $gc_inst_cols, true)) {
        $pdo->exec("ALTER TABLE institute_settings ADD COLUMN website VARCHAR(150) NULL");
    }
} catch (Throwable $e) {}

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: [];
$inst_name = (string) ($inst['institute_name'] ?? 'School Name');
$logo_src  = dt_logo_src($inst['logo_path'] ?? '', '../');

$fr_bid2 = branch_current_id();
if ($fr_bid2 !== null) {
    $branch_stmt2 = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $branch_stmt2->execute([$fr_bid2]);
    $branch = $branch_stmt2->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$addr_line = $branch ? implode(', ', array_filter([
    trim((string) ($branch['address'] ?? '')),
    trim((string) ($branch['city'] ?? '')),
    trim((string) ($branch['zip_code'] ?? '')),
])) : '';
$sig_img_src = ($branch && !empty($branch['signature_path'])) ? dt_logo_src((string) $branch['signature_path'], '../') : null;

$cert_templates = dt_cert_templates();
$view = $_GET['view'] ?? 'config';

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll();
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections ORDER BY section_name ASC")->fetchAll();
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts ORDER BY shift_name ASC")->fetchAll();

$gc_class_shifts = [];
foreach ($sections as $sec) {
    if ($sec['shift_id']) {
        $gc_class_shifts[(int) $sec['shift_id']][] = (int) $sec['class_id'];
    }
}

$gc_stu_where = ['students.is_current = 1'];
$gc_stu_params = [];
branch_apply_filter($gc_stu_where, $gc_stu_params, 'students.branch_id');
$gc_stu_stmt = $pdo->prepare(
    "SELECT students.id, students.name_en, students.name_bn, students.student_id, students.roll_no,
            students.class_id, students.section_id, students.shift_id, students.father_name, students.mother_name,
            students.dob, students.gender, students.photo_path,
            academic_classes.class_name, academic_sections.section_name, academic_sessions.session_name
     FROM students
     LEFT JOIN academic_classes ON academic_classes.id = students.class_id
     LEFT JOIN academic_sections ON academic_sections.id = students.section_id
     LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
     WHERE " . implode(' AND ', $gc_stu_where) . " ORDER BY students.name_en ASC LIMIT 2000"
);
$gc_stu_stmt->execute($gc_stu_params);
$all_students = $gc_stu_stmt->fetchAll();

$cert_types = [
    'merit'         => ['label' => 'Certificate of Merit (মেধা সনদ)',
                         'title_en' => 'CERTIFICATE OF MERIT', 'title_bn' => 'মেধা সনদপত্র',
                         'reason_en' => 'outstanding academic performance', 'reason_bn' => 'অসামান্য একাডেমিক ফলাফলের'],
    'achievement'   => ['label' => 'Certificate of Achievement (কৃতিত্ব সনদ)',
                         'title_en' => 'CERTIFICATE OF ACHIEVEMENT', 'title_bn' => 'কৃতিত্ব সনদপত্র',
                         'reason_en' => 'notable achievement in academic and co-curricular activities', 'reason_bn' => 'শিক্ষা ও সহশিক্ষা কার্যক্রমে উল্লেখযোগ্য কৃতিত্বের'],
    'appreciation'  => ['label' => 'Certificate of Appreciation (সম্মাননা সনদ)',
                         'title_en' => 'CERTIFICATE OF APPRECIATION', 'title_bn' => 'সম্মাননা সনদপত্র',
                         'reason_en' => 'valuable contribution and dedication', 'reason_bn' => 'মূল্যবান অবদান ও নিষ্ঠার'],
    'participation' => ['label' => 'Certificate of Participation (অংশগ্রহণ সনদ)',
                         'title_en' => 'CERTIFICATE OF PARTICIPATION', 'title_bn' => 'অংশগ্রহণ সনদপত্র',
                         'reason_en' => 'active participation in the program', 'reason_bn' => 'কর্মসূচিতে সক্রিয় অংশগ্রহণের'],
    'attendance'    => ['label' => 'Perfect Attendance Certificate (উপস্থিতি সনদ)',
                         'title_en' => 'CERTIFICATE OF PERFECT ATTENDANCE', 'title_bn' => 'পরিপূর্ণ উপস্থিতি সনদপত্র',
                         'reason_en' => 'maintaining perfect attendance throughout the academic session', 'reason_bn' => 'শিক্ষাবর্ষ জুড়ে পরিপূর্ণ উপস্থিতি বজায় রাখার'],
    'conduct'       => ['label' => 'Good Conduct Certificate (সদাচরণ সনদ)',
                         'title_en' => 'CERTIFICATE OF GOOD CONDUCT', 'title_bn' => 'সদাচরণ সনদপত্র',
                         'reason_en' => 'exemplary conduct, discipline and moral character', 'reason_bn' => 'অনুকরণীয় আচরণ, শৃঙ্খলা ও নৈতিক চরিত্রের'],
    'bonafide'      => ['label' => 'Bonafide / Study Certificate (অধ্যয়নরত প্রত্যয়নপত্র)',
                         'title_en' => 'BONAFIDE / STUDY CERTIFICATE', 'title_bn' => 'অধ্যয়নরত প্রত্যয়নপত্র',
                         'reason_en' => 'being a bona fide regular student of this institution', 'reason_bn' => 'এই প্রতিষ্ঠানের একজন নিয়মিত শিক্ষার্থী হিসেবে অধ্যয়নরত থাকার'],
    'custom'        => ['label' => 'Custom / Blank Certificate (কাস্টম সনদ)',
                         'title_en' => 'CERTIFICATE', 'title_bn' => 'সনদপত্র',
                         'reason_en' => 'this special recognition', 'reason_bn' => 'এই বিশেষ স্বীকৃতির'],
];

function gc_build_body(string $type, string $lang, array $cert_types, string $name, string $sid, string $class_name, string $section_name, string $session_name, string $reason, string $gender = ''): string
{
    $t = $cert_types[$type] ?? $cert_types['custom'];
    $reason = trim($reason);
    if ($reason === '') {
        $reason = $lang === 'bn' ? $t['reason_bn'] : $t['reason_en'];
    }
    $reason = gcv($reason);
    $name = gcv($name); $sid = gcv($sid); $class_name = gcv($class_name);
    $section_name = gcv($section_name); $session_name = gcv($session_name);
    $pr = gc_pronouns($gender);

    if ($type === 'bonafide') {
        if ($lang === 'bn') {
            return "এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>{$name}</b> (স্টুডেন্ট আইডি: <b>{$sid}</b>), শ্রেণি <b>{$class_name}</b>" . ($section_name !== '' ? ", শাখা <b>{$section_name}</b>" : '') . ", শিক্ষাবর্ষ <b>{$session_name}</b> — {$reason} মর্মে এই প্রত্যয়নপত্র প্রদান করা হলো।"
                 . "<br><br>প্রতিষ্ঠানের নথিপত্র অনুযায়ী সে একজন নিয়মিত ও শৃঙ্খলাপরায়ণ শিক্ষার্থী। আমরা তার সর্বাঙ্গীণ উন্নতি ও সাফল্য কামনা করছি।";
        }
        return "This is to certify that <b>{$name}</b> (Student ID: <b>{$sid}</b>) is a bona fide student of this institution, studying in Class <b>{$class_name}</b>" . ($section_name !== '' ? ", Section <b>{$section_name}</b>" : '') . ", during the academic session <b>{$session_name}</b>. This certificate is issued in recognition of {$reason}."
             . "<br><br>According to institutional records, {$pr['subj']} bears good moral character and regular attendance. We wish {$pr['obj']} every success in future endeavors.";
    }

    if ($type === 'custom') {
        if ($lang === 'bn') {
            return "এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>{$name}</b> (স্টুডেন্ট আইডি: <b>{$sid}</b>), শ্রেণি <b>{$class_name}</b>, শাখা <b>{$section_name}</b>, শিক্ষাবর্ষ <b>{$session_name}</b> — {$reason}।";
        }
        return "This is to certify that <b>{$name}</b> (Student ID: <b>{$sid}</b>) of Class <b>{$class_name}</b>, Section <b>{$section_name}</b>, academic session <b>{$session_name}</b> — {$reason}.";
    }

    if ($lang === 'bn') {
        return "এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>{$name}</b> (স্টুডেন্ট আইডি: <b>{$sid}</b>), শ্রেণি <b>{$class_name}</b>, শাখা <b>{$section_name}</b> — শিক্ষাবর্ষ <b>{$session_name}</b>-এ {$reason} জন্য এই সনদপত্র প্রদান করা হলো।"
             . "<br><br>তার আন্তরিক প্রচেষ্টা ও নিষ্ঠার জন্য আমরা কৃতজ্ঞতা প্রকাশ করছি এবং ভবিষ্যতের সকল কাজে সাফল্য কামনা করছি।";
    }
    return "This is to certify that <b>{$name}</b> (Student ID: <b>{$sid}</b>) of Class <b>{$class_name}</b>, Section <b>{$section_name}</b>, has been awarded this certificate for {$reason} during the academic session <b>{$session_name}</b>."
         . "<br><br>We appreciate {$pr['poss']} sincere effort and dedication, and wish {$pr['obj']} continued success in all future endeavors.";
}

$default_positions = [
    'header_top' => 0.5, 'header_left' => 1.0, 'header_visible' => 1,
    'title_top'  => 2.2, 'date_top' => 1.85, 'date_right' => 0.6,
    'body_top'   => 2.8, 'body_left' => 1.0, 'body_width' => 6.5,
    'sign_top'   => 6.5, 'sign_left' => 5.5,
];

function gc_handle_upload(string $field): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইল আপলোডে সমস্যা হয়েছে।'];
    }
    if ($file['size'] > 3 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইলের সাইজ সর্বোচ্চ 3MB হতে হবে।'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed_mimes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    if (!isset($allowed_mimes[$ext])) {
        return ['ok' => false, 'path' => null, 'error' => 'শুধু jpg/png ছবি আপলোড করা যাবে।'];
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if ($mime !== $allowed_mimes[$ext]) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইলের প্রকৃত কনটেন্ট এক্সটেনশনের সাথে মিলছে না।'];
    }
    $upload_dir = tenant_upload_abs(__DIR__ . '/..', 'general_certificate_templates');
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $random_name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $random_name)) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইল সেভ করা যায়নি।'];
    }
    return ['ok' => true, 'path' => tenant_upload_rel('general_certificate_templates') . '/' . $random_name, 'error' => null];
}

// -----------------------------------------------------------
// POST: Save Studio Template Settings
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_template_settings'])) {
    if (!perm_can_edit($pdo, 'print_certificate')) {
        $_SESSION['gc_err'] = 'আপনার টেমপ্লেট সেটিংস পরিবর্তনের অনুমতি নেই।';
        header('Location: index.php?page=print_certificate');
        exit();
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['gc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=print_certificate');
        exit();
    }

    $style = gc_normalize_template($_POST['template_style'] ?? 'cert_landscape_merit');
    $raw_paper = strtoupper(trim((string) ($_POST['paper_size'] ?? 'A4')));
    $paper_size = in_array($raw_paper, ['A4', 'LETTER', 'LEGAL'], true) ? $raw_paper : 'A4';
    if ($paper_size === 'LETTER') { $paper_size = 'Letter'; }
    if ($paper_size === 'LEGAL') { $paper_size = 'Legal'; }
    $raw_ori = trim((string) ($_POST['orientation'] ?? 'auto'));
    $orientation = in_array($raw_ori, ['auto', 'portrait', 'landscape'], true) ? $raw_ori : 'auto';
    $color_mode = ($_POST['color_mode'] ?? 'color') === 'grayscale' ? 'grayscale' : 'color';
    $raw_margin = trim((string) ($_POST['page_margin'] ?? 'normal'));
    $page_margin = in_array($raw_margin, ['normal', 'narrow', 'wide', 'none'], true) ? $raw_margin : 'normal';
    $show_photo = isset($_POST['show_student_photo']) ? 1 : 0;
    $show_qr    = isset($_POST['show_qr_code']) ? 1 : 0;
    $show_wm    = isset($_POST['show_watermark']) ? 1 : 0;
    $sig_count  = max(1, min(3, (int) ($_POST['signature_count'] ?? 2)));

    $positions = $default_positions;
    foreach (array_keys($default_positions) as $key) {
        if ($key === 'header_visible') {
            $positions[$key] = isset($_POST['pos_header_visible']) ? 1 : 0;
        } else {
            $positions[$key] = (float) ($_POST['pos_' . $key] ?? $default_positions[$key]);
        }
    }

    $custom_path = null;
    if ($style === 'custom') {
        $up = gc_handle_upload('custom_template');
        if (!$up['ok'] && $up['error']) {
            $_SESSION['gc_err'] = $up['error'];
            header('Location: index.php?page=print_certificate');
            exit();
        }
        $custom_path = $up['path'];
    }

    $prev_pow = (int) ($pdo->query("SELECT show_powered_by FROM certificate_config WHERE id = 1")->fetchColumn() ?? 1);
    $show_pow = erp_branding_can_school_toggle('certificate_suite')
        ? (isset($_POST['show_powered_by']) ? 1 : 0)
        : $prev_pow;

    $stmt = $pdo->prepare(
        "UPDATE certificate_config
         SET template_style = ?, paper_size = ?, orientation = ?, color_mode = ?, page_margin = ?,
             show_student_photo = ?, show_qr_code = ?, show_watermark = ?, signature_count = ?,
             custom_template_path = COALESCE(?, custom_template_path), positions_json = ?, show_powered_by = ?
         WHERE id = 1"
    );
    $stmt->execute([
        $style, $paper_size, $orientation, $color_mode, $page_margin,
        $show_photo, $show_qr, $show_wm, $sig_count,
        $custom_path, json_encode($positions), $show_pow,
    ]);
    $_SESSION['gc_msg'] = 'Certificate Studio সেটিংস সেভ করা হয়েছে।';
    sec_log_activity($pdo, 'Print', 'Update', "Certificate টেমপ্লেট সেটিংস আপডেট ({$style} / {$paper_size})।");
    header('Location: index.php?page=print_certificate');
    exit();
}

// Remove Custom Template
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_certificate_template'])) {
    if (!perm_can_delete($pdo, 'print_certificate')) {
        $_SESSION['gc_err'] = 'আপনার কাস্টম টেমপ্লেট মুছে ফেলার অনুমতি নেই।';
    } elseif (csrf_verify($_POST['csrf_token'] ?? null)) {
        $old = $pdo->query("SELECT custom_template_path FROM certificate_config WHERE id = 1")->fetch();
        if (!empty($old['custom_template_path'])) {
            $old_abs = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $old['custom_template_path']), '/');
            if (is_file($old_abs)) { @unlink($old_abs); }
        }
        $pdo->prepare("UPDATE certificate_config SET custom_template_path = NULL, template_style = IF(template_style = 'custom', 'cert_landscape_merit', template_style) WHERE id = 1")->execute();
        $_SESSION['gc_msg'] = 'কাস্টম টেমপ্লেট মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Print', 'Delete', 'কাস্টম সার্টিফিকেট টেমপ্লেট মুছে ফেলা হয়েছে।');
    }
    header('Location: index.php?page=print_certificate');
    exit();
}

// POST: Generate
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_certificate'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['gc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=print_certificate');
        exit();
    }
    $_SESSION['gc_generate'] = $_POST;
    $_SESSION['gc_last_generate'] = $_POST;
    header('Location: index.php?page=print_certificate&view=output');
    exit();
}

$config = $pdo->query("SELECT * FROM certificate_config WHERE id = 1")->fetch() ?: [];
$active_style = gc_normalize_template($config['template_style'] ?? 'cert_landscape_merit');
$saved_positions = !empty($config['positions_json']) ? json_decode($config['positions_json'], true) : $default_positions;
$saved_positions = array_merge($default_positions, $saved_positions ?: []);
?>
<script>
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) { window.location.reload(); }
    });
</script>

<?php
$use_last_gen = ($view === 'output' && empty($_SESSION['gc_generate']) && !empty($_GET['use_last']) && !empty($_SESSION['gc_last_generate']));
if ($view === 'output' && (!empty($_SESSION['gc_generate']) || $use_last_gen)):
    if (!empty($_SESSION['gc_generate'])) {
        $g = $_SESSION['gc_generate'];
        $_SESSION['gc_last_generate'] = $g;
        unset($_SESSION['gc_generate']);
    } else {
        $g = $_SESSION['gc_last_generate'];
    }

    $g_session = (int) ($g['session_id'] ?? 0);
    $g_class   = (int) ($g['class_id'] ?? 0);
    $g_shift   = (int) ($g['shift_id'] ?? 0);
    $g_section = (int) ($g['section_id'] ?? 0);
    $g_student = (int) ($g['student_row_id'] ?? 0);
    $g_lang    = ($g['language'] ?? 'en') === 'bn' ? 'bn' : 'en';
    $g_type    = array_key_exists($g['cert_type'] ?? '', $cert_types) ? $g['cert_type'] : 'merit';
    $g_reason  = trim((string) ($g['reason'] ?? ''));
    $g_date    = !empty($g['cert_date']) ? $g['cert_date'] : date('Y-m-d');

    $where = ['students.is_current = 1'];
    $params = [];
    if ($g_session) { $where[] = 'students.session_id = ?'; $params[] = $g_session; }
    if ($g_class)   { $where[] = 'students.class_id = ?'; $params[] = $g_class; }
    if ($g_shift)   { $where[] = 'students.shift_id = ?'; $params[] = $g_shift; }
    if ($g_section) { $where[] = 'students.section_id = ?'; $params[] = $g_section; }
    if ($g_student) { $where[] = 'students.id = ?'; $params[] = $g_student; }
    branch_apply_filter($where, $params, 'students.branch_id');

    $sql = "SELECT students.*, academic_sessions.session_name, academic_classes.class_name, academic_sections.section_name
            FROM students
            LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
            LEFT JOIN academic_classes ON academic_classes.id = students.class_id
            LEFT JOIN academic_sections ON academic_sections.id = students.section_id
            WHERE " . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $style = isset($_GET['tpl']) ? gc_normalize_template((string) $_GET['tpl']) : $active_style;
    $tpl_meta = $cert_templates[$style] ?? $cert_templates['cert_landscape_merit'];
    $paper_sz = isset($_GET['paper']) && in_array(strtoupper((string) $_GET['paper']), ['A4', 'LETTER', 'LEGAL'], true)
        ? strtoupper((string) $_GET['paper'])
        : strtoupper((string) ($config['paper_size'] ?? 'A4'));
    $raw_ori = $_GET['ori'] ?? ($config['orientation'] ?? 'auto');
    $eff_ori = in_array($raw_ori, ['portrait', 'landscape'], true) ? $raw_ori : ($tpl_meta['orientation'] ?? 'landscape');
    $color_mode = (($_GET['color'] ?? ($config['color_mode'] ?? 'color')) === 'grayscale') ? 'grayscale' : 'color';
    $margin_mode = (string) ($config['page_margin'] ?? 'normal');

    $show_photo = !isset($config['show_student_photo']) || !empty($config['show_student_photo']);
    $show_qr    = !isset($config['show_qr_code']) || !empty($config['show_qr_code']);
    $show_wm    = !isset($config['show_watermark']) || !empty($config['show_watermark']);
    $sig_count  = max(1, min(3, (int) ($config['signature_count'] ?? 2)));
    $pos        = $saved_positions;
    $t          = $cert_types[$g_type];
    $title      = $g_lang === 'bn' ? $t['title_bn'] : $t['title_en'];
    $school_pow = !isset($config['show_powered_by']) || !empty($config['show_powered_by']);
    $show_powered = erp_branding_resolve_show('certificate_suite', $school_pow);

    $paper_dims = dt_paper_dims_mm($paper_sz, $eff_ori);
    $is_landscape = $eff_ori === 'landscape';

    $sign_pool_en = ['Class Teacher', 'Exam Controller / Coordinator', 'Principal / Headmaster'];
    $sign_pool_bn = ['শ্রেণি শিক্ষক', 'সমন্বয়ক / পরীক্ষক', 'অধ্যক্ষ / প্রধান শিক্ষক'];
    if ($style === 'cert_landscape_madrasah') {
        $sign_pool_en[2] = 'Principal / Muhtamim';
        $sign_pool_bn[2] = 'অধ্যক্ষ / মুহতামিম';
    }
    $pool = $g_lang === 'bn' ? $sign_pool_bn : $sign_pool_en;
    $active_signs = $sig_count === 1 ? [$pool[2]] : ($sig_count === 2 ? [$pool[0], $pool[2]] : $pool);
    ?>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800&family=Great+Vibes&family=Noto+Sans+Bengali:wght@400;600;700&display=swap');
        <?php echo dt_page_print_css($paper_sz, $eff_ori, $margin_mode); ?>
        @media print {
            .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay { display: none !important; }
            html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
            .main-wrapper, .main-wrapper.expanded, .content-body { margin: 0 !important; padding: 0 !important; width: 100% !important; min-height: 0 !important; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .gc-sheet {
                margin: 0 auto !important;
                box-shadow: none !important;
                width: 100% !important;
                max-width: none !important;
                min-height: 0 !important;
                page-break-inside: avoid;
                break-inside: avoid;
                page-break-after: always;
                break-after: page;
            }
            .gc-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
        }
        .gc-sheet {
            width: <?php echo $paper_dims['w']; ?>mm;
            min-height: <?php echo round($paper_dims['h'] - 16, 1); ?>mm;
            margin: 0 auto 24px;
            background: #fff;
            position: relative;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.14);
            box-sizing: border-box;
            overflow: hidden;
            font-family: <?php echo $g_lang === 'bn' ? "'Noto Sans Bengali', Georgia, serif" : "Georgia, 'Noto Sans Bengali', serif"; ?>;
            color: #1e293b;
        }
        .gc-sheet.dt-grayscale { filter: grayscale(100%) contrast(108%); }
        .gc-inner { position: relative; z-index: 2; padding: <?php echo $is_landscape ? '13mm 18mm' : '15mm 16mm'; ?>; display: flex; flex-direction: column; min-height: inherit; box-sizing: border-box; }
        .gc-recipient { font-family: 'Great Vibes', 'Playfair Display', Georgia, serif; font-size: <?php echo $is_landscape ? '36px' : '30px'; ?>; color: #1e3a8a; text-align: center; margin: 4px 0 8px; line-height: 1.15; }
        .gc-body { font-size: <?php echo $is_landscape ? '14px' : '14.5px'; ?>; line-height: 1.9; text-align: justify; color: #1e293b; }
        .gc-photo-frame { width: 76px; height: 90px; border: 1.5px solid #94a3b8; border-radius: 5px; overflow: hidden; background: #f8fafc; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .gc-photo-frame img { width: 100%; height: 100%; object-fit: cover; }

        /* Sapphire Achievement Corner Accents */
        .gc-ach-corner-tl { position: absolute; top: 0; left: 0; width: 140px; height: 140px; background: linear-gradient(135deg, #1d4ed8 0%, #1e3a8a 48%, transparent 50%); z-index: 1; }
        .gc-ach-corner-br { position: absolute; bottom: 0; right: 0; width: 140px; height: 140px; background: linear-gradient(315deg, #d97706 0%, #b45309 48%, transparent 50%); z-index: 1; }

        /* Parchment Appreciation */
        .gc-parchment { background: #faf6ea !important; }

        /* Bonafide Grid */
        .gc-bonafide-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 8px; background: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #0d9488; padding: 10px 14px; border-radius: 4px; margin: 12px 0; font-size: 12.5px; }

        .gc-powered-footer { margin-top: 8px; text-align: right; font-size: 9.5px; color: #64748b; display: flex; align-items: center; justify-content: flex-end; gap: 5px; }
        .gc-powered-footer img { height: 12px; width: auto; }
    </style>

    <div class="no-print card-custom mb-3 py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <a href="index.php?page=print_certificate" class="btn btn-sm btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to Studio</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select class="form-select form-select-sm" style="width:auto;" onchange="gcOutNav('tpl', this.value)">
                <?php foreach ($cert_templates as $tk => $tm): ?>
                    <option value="<?php echo gcv($tk); ?>" <?php echo $style === $tk ? 'selected' : ''; ?>><?php echo gcv($tm['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="gcOutNav('paper', this.value)">
                <?php foreach (['A4', 'LETTER', 'LEGAL'] as $pk): ?>
                    <option value="<?php echo $pk; ?>" <?php echo $paper_sz === $pk ? 'selected' : ''; ?>><?php echo $pk; ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="gcOutNav('ori', this.value)">
                <option value="portrait" <?php echo $eff_ori === 'portrait' ? 'selected' : ''; ?>>Portrait</option>
                <option value="landscape" <?php echo $eff_ori === 'landscape' ? 'selected' : ''; ?>>Landscape</option>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="gcOutNav('color', this.value)">
                <option value="color" <?php echo $color_mode === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $color_mode === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <button type="button" class="btn btn-sm btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Certificate</button>
        </div>
    </div>
    <script>
        function gcOutNav(param, val) {
            const u = new URL(window.location.href);
            u.searchParams.set('use_last', '1');
            u.searchParams.set(param, val);
            if (param === 'tpl') u.searchParams.delete('ori');
            window.location.href = u.toString();
        }
    </script>

    <?php if (!$students): ?>
        <div class="card-custom"><p class="text-muted mb-0">নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।</p></div>
    <?php else:
        $gs_cls = $color_mode === 'grayscale' ? 'dt-grayscale' : '';
        foreach ($students as $st):
            $body = gc_build_body(
                $g_type, $g_lang, $cert_types,
                $st['name_en'] ?? '', $st['student_id'] ?? '',
                $st['class_name'] ?? '', $st['section_name'] ?? '',
                $st['session_name'] ?? '', $g_reason, $st['gender'] ?? ''
            );
            $cert_date_fmt = date('d F, Y', strtotime($g_date));
            $ref_no = 'CERT/' . strtoupper(substr($g_type, 0, 3)) . '/' . date('Y', strtotime($g_date)) . '/' . str_pad((string) $st['id'], 4, '0', STR_PAD_LEFT);
            $qr_payload = 'CERT|' . $ref_no . '|ID:' . ($st['student_id'] ?? '') . '|T:' . $g_type . '|D:' . $g_date;
            $stu_photo = dt_logo_src($st['photo_path'] ?? '', '../');
            $render_head = static function (string $accent = '#1e3a8a') use ($logo_src, $inst_name, $addr_line, $inst): string {
                $h = '<div class="text-center">';
                if ($logo_src !== '') { $h .= '<img src="' . gcv($logo_src) . '" style="max-height:54px;object-fit:contain;margin-bottom:3px;"><br>'; }
                $h .= '<h3 style="font-family:\'Playfair Display\',Georgia,serif;font-weight:800;margin:2px 0;font-size:21px;color:' . $accent . ';">' . gcv($inst_name) . '</h3>';
                if ($addr_line !== '') { $h .= '<p class="mb-0" style="font-size:11px;color:#475569;">' . gcv($addr_line) . (!empty($inst['eiin_no']) ? ' &bull; EIIN: ' . gcv($inst['eiin_no']) : '') . '</p>'; }
                $h .= '</div>';
                return $h;
            };
            ?>
            <div class="gc-sheet <?php echo $style === 'cert_appreciation_honors' ? 'gc-parchment' : ''; ?> <?php echo $gs_cls; ?>">
                <?php if ($style === 'cert_landscape_merit'): ?>
                    <?php echo $is_landscape ? dt_guilloche_frame_landscape_svg('#1e3a8a', '#b45309') : dt_guilloche_frame_svg('#1e3a8a', '#b45309'); ?>
                    <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                    <div class="gc-inner">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="width:74px;"><?php if ($show_qr): echo dt_qr_img($qr_payload, 58); endif; ?></div>
                            <div class="flex-grow-1"><?php echo $render_head('#1e3a8a'); ?></div>
                            <div style="width:74px;"><?php if ($show_photo && $stu_photo !== ''): ?><div class="gc-photo-frame" style="width:70px;height:82px;"><img src="<?php echo gcv($stu_photo); ?>" alt=""></div><?php endif; ?></div>
                        </div>
                        <div class="text-center my-1 d-flex align-items-center justify-content-center gap-2">
                            <?php echo dt_laurel_wreath_svg('#b45309', 48, 36); ?>
                            <span style="font-family:'Playfair Display',Georgia,serif;font-size:22px;font-weight:800;letter-spacing:1.8px;color:#1e3a8a;border-bottom:2px solid #b45309;padding-bottom:2px;"><?php echo gcv($title); ?></span>
                            <?php echo dt_laurel_wreath_svg('#b45309', 48, 36); ?>
                        </div>
                        <div class="gc-recipient"><?php echo gcv($st['name_en']); ?></div>
                        <div class="d-flex justify-content-between small text-muted mb-2" style="border-bottom:1px solid #e2e8f0;padding-bottom:4px;">
                            <span>Ref: <b><?php echo gcv($ref_no); ?></b></span>
                            <span>Award Date: <b><?php echo gcv($cert_date_fmt); ?></b></span>
                        </div>
                        <div class="gc-body"><?php echo $body; ?></div>
                        <div class="d-flex justify-content-between align-items-end mt-auto pt-2">
                            <div><?php echo dt_gold_seal_svg('MERIT HONOR', 76); ?></div>
                            <div class="flex-grow-1 ps-4"><?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src); ?></div>
                        </div>
                        <?php if ($show_powered): ?><div class="gc-powered-footer"><span>Powered by</span><img src="../assets/techteam-logo.svg" alt="TechTeam"><span>TechTeam</span></div><?php endif; ?>
                    </div>

                <?php elseif ($style === 'cert_landscape_achievement'): ?>
                    <div class="gc-ach-corner-tl"></div>
                    <div class="gc-ach-corner-br"></div>
                    <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.045); } ?>
                    <div class="gc-inner" style="border:2px solid #cbd5e1;margin:9mm;padding:10mm 14mm;">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="width:72px;"></div>
                            <div class="flex-grow-1"><?php echo $render_head('#1d4ed8'); ?></div>
                            <div style="width:72px;"><?php if ($show_photo && $stu_photo !== ''): ?><div class="gc-photo-frame" style="width:68px;height:80px;"><img src="<?php echo gcv($stu_photo); ?>" alt=""></div><?php endif; ?></div>
                        </div>
                        <div class="text-center mt-2">
                            <?php echo dt_ribbon_badge($title, 'linear-gradient(135deg,#1d4ed8,#0f172a)'); ?>
                        </div>
                        <div class="gc-recipient" style="color:#b45309;"><?php echo gcv($st['name_en']); ?></div>
                        <div class="gc-body"><?php echo $body; ?></div>
                        <div class="d-flex justify-content-between align-items-end mt-auto pt-2">
                            <div class="d-flex align-items-end gap-3">
                                <?php if ($show_qr): echo dt_qr_img($qr_payload, 58); endif; ?>
                                <?php echo dt_gold_seal_svg('EXCELLENCE', 72); ?>
                            </div>
                            <div class="flex-grow-1 ps-3"><?php echo dt_render_signature_bar($active_signs, '#1d4ed8', $sig_img_src); ?></div>
                        </div>
                        <?php if ($show_powered): ?><div class="gc-powered-footer"><span>Powered by</span><img src="../assets/techteam-logo.svg" alt="TechTeam"><span>TechTeam</span></div><?php endif; ?>
                    </div>

                <?php elseif ($style === 'cert_portrait_bonafide'): ?>
                    <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                    <div class="gc-inner" style="border:3px double #0f766e;margin:9mm;padding:13mm 15mm;">
                        <div class="d-flex justify-content-between align-items-start gap-2 border-bottom pb-2" style="border-color:#0f766e !important;">
                            <div style="width:74px;"><?php if ($show_qr): echo dt_qr_img($qr_payload, 62); endif; ?></div>
                            <div class="flex-grow-1"><?php echo $render_head('#0f766e'); ?></div>
                            <div style="width:74px;">
                                <?php if ($show_photo): ?>
                                    <div class="gc-photo-frame"><?php echo $stu_photo !== '' ? '<img src="' . gcv($stu_photo) . '" alt="">' : '<span class="small text-muted">Photo</span>'; ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="text-center mt-3">
                            <?php echo dt_ribbon_badge($title, 'linear-gradient(135deg,#0d9488,#0f766e)'); ?>
                        </div>
                        <div class="d-flex justify-content-between small fw-bold text-secondary my-2">
                            <span>Ref No.: <?php echo gcv($ref_no); ?></span>
                            <span>Issue Date: <?php echo gcv($cert_date_fmt); ?></span>
                        </div>
                        <div class="gc-bonafide-grid">
                            <div><span class="text-muted">Student Name:</span> <b><?php echo gcv($st['name_en']); ?></b></div>
                            <div><span class="text-muted">Student ID / Roll:</span> <b><?php echo gcv(($st['student_id'] ?? '-') . ' / ' . ($st['roll_no'] ?? '-')); ?></b></div>
                            <div><span class="text-muted">Father's Name:</span> <b><?php echo gcv($st['father_name'] ?? '-'); ?></b></div>
                            <div><span class="text-muted">Mother's Name:</span> <b><?php echo gcv($st['mother_name'] ?? '-'); ?></b></div>
                            <div><span class="text-muted">Class / Section:</span> <b><?php echo gcv(($st['class_name'] ?? '-') . (!empty($st['section_name']) ? ' (' . $st['section_name'] . ')' : '')); ?></b></div>
                            <div><span class="text-muted">Academic Session:</span> <b><?php echo gcv($st['session_name'] ?? '-'); ?></b></div>
                        </div>
                        <div class="gc-body mt-2"><?php echo $body; ?></div>
                        <?php echo dt_render_signature_bar($active_signs, '#0f766e', $sig_img_src); ?>
                        <?php if ($show_powered): ?><div class="gc-powered-footer"><span>Powered by</span><img src="../assets/techteam-logo.svg" alt="TechTeam"><span>TechTeam</span></div><?php endif; ?>
                    </div>

                <?php elseif ($style === 'cert_landscape_madrasah'): ?>
                    <?php echo dt_islamic_arch_frame_svg('#065f46', '#d97706', $is_landscape); ?>
                    <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.055); } ?>
                    <div class="gc-inner" style="padding:14mm 18mm;">
                        <?php echo dt_bismillah_calligraphy_svg('#065f46'); ?>
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="width:72px;"><?php if ($show_qr): echo dt_qr_img($qr_payload, 58); endif; ?></div>
                            <div class="flex-grow-1"><?php echo $render_head('#065f46'); ?></div>
                            <div style="width:72px;"><?php if ($show_photo && $stu_photo !== ''): ?><div class="gc-photo-frame" style="width:68px;height:80px;"><img src="<?php echo gcv($stu_photo); ?>" alt=""></div><?php endif; ?></div>
                        </div>
                        <div class="text-center mt-2">
                            <?php echo dt_ribbon_badge($title, 'linear-gradient(135deg,#065f46,#059669)'); ?>
                        </div>
                        <div class="d-flex justify-content-between small text-muted my-2" style="border-bottom:1px solid #a7f3d0;padding-bottom:4px;">
                            <span>Sanad Ref: <b><?php echo gcv($ref_no); ?></b></span>
                            <span>Date: <b><?php echo gcv($cert_date_fmt); ?></b></span>
                        </div>
                        <div class="gc-body"><?php echo $body; ?></div>
                        <div class="d-flex justify-content-between align-items-end mt-auto pt-2">
                            <div><?php echo dt_gold_seal_svg('SANAD SEAL', 74); ?></div>
                            <div class="flex-grow-1 ps-3"><?php echo dt_render_signature_bar($active_signs, '#065f46', $sig_img_src); ?></div>
                        </div>
                        <?php if ($show_powered): ?><div class="gc-powered-footer"><span>Powered by</span><img src="../assets/techteam-logo.svg" alt="TechTeam"><span>TechTeam</span></div><?php endif; ?>
                    </div>

                <?php elseif ($style === 'cert_portrait_conduct'): ?>
                    <?php echo $is_landscape ? dt_guilloche_frame_landscape_svg('#1e3a8a', '#64748b') : dt_guilloche_frame_svg('#1e3a8a', '#64748b'); ?>
                    <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                    <div class="gc-inner">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="width:74px;"><?php if ($show_qr): echo dt_qr_img($qr_payload, 60); endif; ?></div>
                            <div class="flex-grow-1"><?php echo $render_head('#1e3a8a'); ?></div>
                            <div style="width:74px;"><?php if ($show_photo && $stu_photo !== ''): ?><div class="gc-photo-frame"><img src="<?php echo gcv($stu_photo); ?>" alt=""></div><?php endif; ?></div>
                        </div>
                        <div class="text-center mt-3">
                            <span style="display:inline-block;padding:5px 26px;border-top:2px solid #1e3a8a;border-bottom:2px solid #1e3a8a;font-size:17px;font-weight:800;letter-spacing:1.4px;color:#1e3a8a;"><?php echo gcv($title); ?></span>
                        </div>
                        <div class="d-flex justify-content-between small fw-bold text-secondary my-3" style="border-bottom:1px solid #cbd5e1;padding-bottom:5px;">
                            <span>Ref: <?php echo gcv($ref_no); ?></span>
                            <span>Date: <?php echo gcv($cert_date_fmt); ?></span>
                        </div>
                        <div class="gc-body"><?php echo $body; ?></div>
                        <?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src); ?>
                        <?php if ($show_powered): ?><div class="gc-powered-footer"><span>Powered by</span><img src="../assets/techteam-logo.svg" alt="TechTeam"><span>TechTeam</span></div><?php endif; ?>
                    </div>

                <?php elseif ($style === 'cert_appreciation_honors'): ?>
                    <?php echo dt_ornate_corners_svg('#a16207', '#1e293b'); ?>
                    <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.045); } ?>
                    <div class="gc-inner" style="padding:14mm 18mm;">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <div style="width:70px;"><?php if ($show_qr): echo dt_qr_img($qr_payload, 56); endif; ?></div>
                            <div class="flex-grow-1"><?php echo $render_head('#7a5c17'); ?></div>
                            <div style="width:70px;"><?php if ($show_photo && $stu_photo !== ''): ?><div class="gc-photo-frame" style="width:66px;height:78px;border-color:#b45309;"><img src="<?php echo gcv($stu_photo); ?>" alt=""></div><?php endif; ?></div>
                        </div>
                        <div class="text-center mt-1">
                            <?php echo dt_ribbon_badge($title, 'linear-gradient(135deg,#a16207,#78350f)'); ?>
                        </div>
                        <div class="gc-recipient" style="color:#78350f;"><?php echo gcv($st['name_en']); ?></div>
                        <div class="gc-body"><?php echo $body; ?></div>
                        <div class="d-flex justify-content-between align-items-end mt-auto pt-2">
                            <div><?php echo dt_gold_seal_svg('HONORS SEAL', 76); ?></div>
                            <div class="flex-grow-1 ps-4"><?php echo dt_render_signature_bar($active_signs, '#92400e', $sig_img_src); ?></div>
                        </div>
                        <?php if ($show_powered): ?><div class="gc-powered-footer"><span>Powered by</span><img src="../assets/techteam-logo.svg" alt="TechTeam"><span>TechTeam</span></div><?php endif; ?>
                    </div>

                <?php else: /* custom pre-printed stationery */ ?>
                    <?php if (!empty($config['custom_template_path'])): ?>
                        <img src="../<?php echo gcv($config['custom_template_path']); ?>" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;">
                    <?php endif; ?>
                    <div style="position:relative;z-index:2;width:100%;height:100%;min-height:inherit;">
                        <?php if (!empty($pos['header_visible'])): ?>
                            <div style="position:absolute;top:<?php echo (float) $pos['header_top']; ?>in;left:<?php echo (float) $pos['header_left']; ?>in;right:<?php echo (float) $pos['header_left']; ?>in;text-align:center;">
                                <?php echo $render_head('#1e3a8a'); ?>
                            </div>
                        <?php endif; ?>
                        <div style="position:absolute;top:<?php echo (float) $pos['title_top']; ?>in;left:0;right:0;text-align:center;font-size:18px;font-weight:800;text-decoration:underline;"><?php echo gcv($title); ?></div>
                        <div style="position:absolute;top:<?php echo (float) $pos['date_top']; ?>in;right:<?php echo (float) $pos['date_right']; ?>in;font-size:12px;">Date: <?php echo gcv($cert_date_fmt); ?></div>
                        <div style="position:absolute;top:<?php echo (float) $pos['body_top']; ?>in;left:<?php echo (float) $pos['body_left']; ?>in;width:<?php echo (float) $pos['body_width']; ?>in;" class="gc-body"><?php echo $body; ?></div>
                        <div style="position:absolute;top:<?php echo (float) $pos['sign_top']; ?>in;left:<?php echo (float) $pos['sign_left']; ?>in;text-align:center;font-size:12px;">
                            <div style="border-top:1px solid #333;width:185px;padding-top:4px;"><?php echo gcv($active_signs[count($active_signs) - 1]); ?></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach;
    endif;
    if (!empty($students) && $show_qr) {
        echo dt_qr_script();
    }
    ?>

<?php else: ?>
    <?php
    $gc_err = $_SESSION['gc_err'] ?? '';
    $gc_msg = $_SESSION['gc_msg'] ?? '';
    unset($_SESSION['gc_err'], $_SESSION['gc_msg']);
    $cur_paper  = strtoupper((string) ($config['paper_size'] ?? 'A4'));
    $cur_ori    = (string) ($config['orientation'] ?? 'auto');
    $cur_color  = (string) ($config['color_mode'] ?? 'color');
    $cur_margin = (string) ($config['page_margin'] ?? 'normal');
    $cur_photo  = !isset($config['show_student_photo']) || !empty($config['show_student_photo']);
    $cur_qr     = !isset($config['show_qr_code']) || !empty($config['show_qr_code']);
    $cur_wm     = !isset($config['show_watermark']) || !empty($config['show_watermark']);
    $cur_sigs   = max(1, min(3, (int) ($config['signature_count'] ?? 2)));
    ?>
    <div class="card-custom">
        <?php if ($gc_msg): ?><div class="alert alert-success py-2"><?php echo gcv($gc_msg); ?></div><?php endif; ?>
        <?php if ($gc_err): ?><div class="alert alert-danger py-2"><?php echo gcv($gc_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=print_certificate" id="gcConfigForm">
            <?php echo csrf_field(); ?>
            <div class="row g-2">
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Session</label>
                    <select name="session_id" id="gcSession" class="form-select" onchange="updateGcPreview()">
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo gcv($s['session_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="gcClassSelect" class="form-select" required onchange="filterGcSections(); filterGcShifts(); updateGcPreview();">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo gcv($c['class_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Shift</label>
                    <select name="shift_id" id="gcShiftSelect" class="form-select" disabled onchange="filterGcSections();">
                        <option value="">Select Class first</option>
                        <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>" data-classes="<?php echo gcv(implode(',', $gc_class_shifts[$sh['id']] ?? [])); ?>" hidden><?php echo gcv($sh['shift_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Section</label>
                    <select name="section_id" id="gcSectionSelect" class="form-select" disabled>
                        <option value="">Select Class first</option>
                        <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" hidden><?php echo gcv($sec['section_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Student</label>
                    <div class="position-relative">
                        <input type="text" id="gcStudentSearch" class="form-control" placeholder="সবাই (Bulk) — ID/Name/Roll" autocomplete="off" value="সবাই (Bulk)">
                        <input type="hidden" name="student_row_id" id="gcStudentRowId" value="">
                        <div id="gcStudentDropdown" class="list-group position-absolute w-100" style="z-index:1000; max-height:240px; overflow-y:auto; display:none; top:100%;"></div>
                    </div>
                </div>
            </div>

            <div class="row g-2 mt-1">
                <div class="col-md-3">
                    <label class="form-label small fw-bold">Certificate Type <span class="text-danger">*</span></label>
                    <select name="cert_type" id="gcCertType" class="form-select" required onchange="applyGcTypeDefaults(); updateGcPreview();">
                        <?php foreach ($cert_types as $key => $t): ?>
                            <option value="<?php echo gcv($key); ?>" data-reason-en="<?php echo gcv($t['reason_en']); ?>" data-reason-bn="<?php echo gcv($t['reason_bn']); ?>"><?php echo gcv($t['label']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold">Reason / Achievement Details</label>
                    <input type="text" name="reason" id="gcReason" class="form-control" placeholder="যেমন: বার্ষিক বিজ্ঞান মেলায় ১ম স্থান অর্জনের" oninput="updateGcPreview()">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Language / ভাষা</label>
                    <select name="language" id="gcLanguage" class="form-select" onchange="applyGcTypeDefaults(); updateGcPreview();">
                        <option value="en">English (ইংরেজি)</option>
                        <option value="bn">বাংলা (Bangla)</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Certificate Date</label>
                    <input type="date" name="cert_date" id="gcDate" class="form-control" value="<?php echo date('Y-m-d'); ?>" onchange="updateGcPreview()">
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-outline-secondary" onclick="toggleGcTemplatePanel()"><i class="fa-solid fa-sliders"></i> Studio Options</button>
                <button type="submit" name="generate_certificate" class="btn btn-primary fw-bold" style="background-color:#1e3a8a;"><i class="fa-solid fa-print"></i> Generate &amp; Print</button>
            </div>
        </form>

        <div class="row mt-4 g-3">
            <div class="col-lg-7">
                <style>
                    .gc-live-preview-wrap { display:flex; justify-content:center; align-items:center; background:#eef1f5; padding:22px; border-radius:10px; min-height:430px; }
                    #gcLivePreviewPage { width:100%; max-width:460px; aspect-ratio:0.707; background:#fff; position:relative; box-shadow:0 4px 18px rgba(15,23,42,0.16); font-family:Georgia,serif; overflow:hidden; transition:all .25s ease; }
                    #gcLivePreviewPage.lp-landscape { max-width:630px; aspect-ratio:1.414; }
                    #gcLivePreviewPage.lp-parchment { background:#faf6ea; }
                    #gcLivePreviewPage.lp-grayscale { filter:grayscale(100%) contrast(108%); }
                    #gcLivePreviewPage .lp-watermark { position:absolute; top:52%; left:50%; transform:translate(-50%,-50%); max-width:36%; opacity:0.08; pointer-events:none; }
                    #gcLivePreviewPage .lp-content { position:relative; z-index:2; padding:7%; height:100%; display:flex; flex-direction:column; box-sizing:border-box; }
                </style>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted"><i class="fa-solid fa-eye"></i> লাইভ আর্কিটেকচার প্রিভিউ</span>
                    <span id="gcFormatBadge" class="badge bg-primary-subtle text-primary border border-primary-subtle">Landscape A4</span>
                </div>
                <div class="gc-live-preview-wrap">
                    <div id="gcLivePreviewPage">
                        <div id="gcBorderLayer"></div>
                        <?php if ($logo_src !== ''): ?><img src="<?php echo gcv($logo_src); ?>" class="lp-watermark" id="gcWatermark"><?php endif; ?>
                        <div class="lp-content">
                            <div class="text-center">
                                <?php if ($logo_src !== ''): ?><img src="<?php echo gcv($logo_src); ?>" style="max-height:30px;object-fit:contain;"><br><?php endif; ?>
                                <h6 class="fw-bold text-primary mb-0"><?php echo gcv($inst_name); ?></h6>
                                <div style="font-size:9px;color:#64748b;"><?php echo gcv($addr_line); ?></div>
                                <div class="mt-1"><span id="gcTitle" style="display:inline-block;padding:2px 14px;border-radius:5px;background:#1e3a8a;color:#fff;font-size:10.5px;font-weight:700;">CERTIFICATE OF MERIT</span></div>
                            </div>
                            <div class="d-flex justify-content-between small text-muted my-1" style="font-size:9px;">
                                <span>Ref: CERT/MER/<?php echo date('Y'); ?>/0001</span>
                                <span id="gcDatePreview">Date: <?php echo date('d F, Y'); ?></span>
                            </div>
                            <div id="gcBody" style="font-size:10.5px;line-height:1.75;text-align:justify;">শিক্ষার্থী নির্বাচন করুন প্রিভিউ দেখতে...</div>
                            <div style="margin-top:auto;display:flex;justify-content:space-between;font-size:9.5px;padding-top:14px;">
                                <div style="border-top:1px dashed #334155;padding-top:3px;min-width:80px;text-align:center;">Class Teacher</div>
                                <div id="gcSignLabel" style="border-top:1px dashed #334155;padding-top:3px;min-width:95px;text-align:center;">Signature of Principal</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5" id="gcTemplateOptionsPanel">
                <div class="card-custom">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-palette me-1 text-primary"></i> Certificate Studio</h6>
                    <form method="POST" action="index.php?page=print_certificate" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <style>
                            .gc-tpl-card { display:flex; align-items:flex-start; gap:10px; padding:9px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:8px; cursor:pointer; background:#fff; }
                            .gc-tpl-card:hover { border-color:#93c5fd; background:#f8fafc; }
                            .gc-tpl-card.gc-tpl-selected { border:2px solid #1d4ed8; background:#eff6ff; }
                            .gc-mini { width:54px; height:40px; border:1px solid #cbd5e1; border-radius:4px; background:#fff; position:relative; flex-shrink:0; overflow:hidden; }
                            .gc-mini.mini-port { width:34px; height:46px; margin:0 10px; }
                        </style>
                        <div style="max-height:320px; overflow-y:auto; padding-right:4px;" class="mb-3">
                        <?php foreach ($cert_templates as $tkey => $tmeta):
                            $sel = $active_style === $tkey;
                            $is_l = ($tmeta['orientation'] ?? 'portrait') === 'landscape';
                            ?>
                            <label class="gc-tpl-card <?php echo $sel ? 'gc-tpl-selected' : ''; ?>">
                                <input type="radio" class="mt-1" name="template_style" value="<?php echo gcv($tkey); ?>" <?php echo $sel ? 'checked' : ''; ?>
                                    onclick="document.querySelectorAll('.gc-tpl-card').forEach(c=>c.classList.remove('gc-tpl-selected'));this.closest('.gc-tpl-card').classList.add('gc-tpl-selected');gcUpdatePreviewMode('<?php echo gcv($tkey); ?>','<?php echo gcv($tmeta['orientation']); ?>');">
                                <div class="gc-mini <?php echo $is_l ? '' : 'mini-port'; ?>">
                                    <?php if ($tkey === 'cert_landscape_merit'): ?>
                                        <div style="position:absolute;inset:2px;border:2px solid #1e3a8a;outline:1px solid #b45309;outline-offset:-3px;"></div>
                                    <?php elseif ($tkey === 'cert_landscape_achievement'): ?>
                                        <div style="position:absolute;top:0;left:0;width:16px;height:16px;background:linear-gradient(135deg,#1d4ed8 50%,transparent 50%);"></div>
                                        <div style="position:absolute;bottom:0;right:0;width:16px;height:16px;background:linear-gradient(315deg,#d97706 50%,transparent 50%);"></div>
                                    <?php elseif ($tkey === 'cert_portrait_bonafide'): ?>
                                        <div style="position:absolute;inset:2px;border:2px double #0f766e;"></div>
                                    <?php elseif ($tkey === 'cert_landscape_madrasah'): ?>
                                        <div style="position:absolute;inset:2px;border:2px solid #065f46;border-radius:4px;"></div>
                                        <div style="position:absolute;top:5px;left:10px;right:10px;height:3px;background:#d97706;"></div>
                                    <?php elseif ($tkey === 'cert_portrait_conduct'): ?>
                                        <div style="position:absolute;inset:2px;border:2px solid #1e3a8a;"></div>
                                    <?php elseif ($tkey === 'cert_appreciation_honors'): ?>
                                        <div style="position:absolute;inset:0;background:#faf6ea;"></div>
                                        <div style="position:absolute;inset:2px;border:1.5px solid #a16207;"></div>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="small fw-bold text-dark"><?php echo gcv($tmeta['name']); ?></div>
                                    <span class="badge bg-light text-secondary border" style="font-size:10px;"><?php echo gcv($tmeta['badge']); ?></span>
                                    <div class="text-muted" style="font-size:10.5px;line-height:1.35;margin-top:2px;"><?php echo gcv($tmeta['desc']); ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-bold mb-0">Paper Size</label>
                                <select name="paper_size" id="gcPaperSelect" class="form-select form-select-sm" onchange="gcSyncPreviewMode()">
                                    <?php foreach (['A4', 'Letter', 'Legal'] as $ps): ?>
                                        <option value="<?php echo $ps; ?>" <?php echo strtoupper($cur_paper) === strtoupper($ps) ? 'selected' : ''; ?>><?php echo $ps; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold mb-0">Orientation</label>
                                <select name="orientation" id="gcOriSelect" class="form-select form-select-sm" onchange="gcSyncPreviewMode()">
                                    <option value="auto" <?php echo $cur_ori === 'auto' ? 'selected' : ''; ?>>Template Default (Auto)</option>
                                    <option value="portrait" <?php echo $cur_ori === 'portrait' ? 'selected' : ''; ?>>Portrait</option>
                                    <option value="landscape" <?php echo $cur_ori === 'landscape' ? 'selected' : ''; ?>>Landscape</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-bold mb-0">Color Mode</label>
                                <select name="color_mode" id="gcColorSelect" class="form-select form-select-sm" onchange="gcSyncPreviewMode()">
                                    <option value="color" <?php echo $cur_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                                    <option value="grayscale" <?php echo $cur_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-bold mb-0">Margins</label>
                                <select name="page_margin" class="form-select form-select-sm">
                                    <?php foreach (['normal' => 'Normal', 'narrow' => 'Narrow', 'wide' => 'Wide', 'none' => 'None'] as $mk => $ml): ?>
                                        <option value="<?php echo $mk; ?>" <?php echo $cur_margin === $mk ? 'selected' : ''; ?>><?php echo $ml; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-bold mb-0">Signatures</label>
                                <select name="signature_count" class="form-select form-select-sm">
                                    <option value="1" <?php echo $cur_sigs === 1 ? 'selected' : ''; ?>>1 Signature</option>
                                    <option value="2" <?php echo $cur_sigs === 2 ? 'selected' : ''; ?>>2 Signatures</option>
                                    <option value="3" <?php echo $cur_sigs === 3 ? 'selected' : ''; ?>>3 Signatures</option>
                                </select>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-3 my-2">
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="gcShowPhoto" name="show_student_photo" <?php echo $cur_photo ? 'checked' : ''; ?>><label class="form-check-label small" for="gcShowPhoto">Photo</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="gcShowQr" name="show_qr_code" <?php echo $cur_qr ? 'checked' : ''; ?>><label class="form-check-label small" for="gcShowQr">QR Verify</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="gcShowWm" name="show_watermark" <?php echo $cur_wm ? 'checked' : ''; ?> onchange="gcSyncPreviewMode()"><label class="form-check-label small" for="gcShowWm">Watermark</label></div>
                        </div>

                        <?php
                        $gc_pow_can = erp_branding_can_school_toggle('certificate_suite');
                        $gc_pow_eff = erp_branding_resolve_show('certificate_suite', !isset($config['show_powered_by']) || !empty($config['show_powered_by']));
                        ?>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="gcShowPowered" name="show_powered_by" <?php echo $gc_pow_eff ? 'checked' : ''; ?> <?php echo !$gc_pow_can ? 'disabled' : ''; ?>>
                            <label class="form-check-label small" for="gcShowPowered">Powered by TechTeam দেখাও<?php echo !$gc_pow_can ? ' (Locked)' : ''; ?></label>
                        </div>

                        <div class="mb-2">
                            <label class="form-label small mb-1">Custom Stationery Image (jpg/png, max 3MB)</label>
                            <div class="d-flex gap-2">
                                <input type="file" name="custom_template" class="form-control form-control-sm" accept=".jpg,.jpeg,.png">
                                <?php if (!empty($config['custom_template_path']) && perm_can_delete($pdo, 'print_certificate')): ?>
                                    <button type="submit" name="remove_certificate_template" class="btn btn-sm btn-outline-danger" onclick="return confirm('কাস্টম টেমপ্লেট মুছে ফেলতে চান?');">Remove</button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <details class="mb-2">
                            <summary class="small fw-bold" style="cursor:pointer;">Custom Stationery Positions (ইঞ্চিতে)</summary>
                            <div class="form-check form-switch mt-2 mb-2">
                                <input class="form-check-input" type="checkbox" id="gcPosHeaderVisible" name="pos_header_visible" <?php echo $saved_positions['header_visible'] ? 'checked' : ''; ?>>
                                <label class="form-check-label small" for="gcPosHeaderVisible">Header প্রিন্ট করুন</label>
                            </div>
                            <div class="row g-2">
                                <?php
                                $field_labels = [
                                    'header_top' => 'Header Top', 'header_left' => 'Header Margin',
                                    'title_top'  => 'Title Top', 'date_top' => 'Date Top', 'date_right' => 'Date Right',
                                    'body_top'   => 'Body Top', 'body_left' => 'Body Left', 'body_width' => 'Body Width',
                                    'sign_top'   => 'Sign Top', 'sign_left' => 'Sign Left',
                                ];
                                foreach ($field_labels as $key => $label): ?>
                                    <div class="col-6">
                                        <label class="form-label small mb-0"><?php echo $label; ?></label>
                                        <input type="number" step="0.05" name="pos_<?php echo $key; ?>" class="form-control form-control-sm" value="<?php echo gcv($saved_positions[$key]); ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>

                        <?php if (perm_can_edit($pdo, 'print_certificate')): ?>
                        <div class="text-center mt-3">
                            <button type="submit" name="save_template_settings" class="btn btn-success btn-sm px-4 fw-bold"><i class="fa-solid fa-floppy-disk me-1"></i> Save Studio Settings</button>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

    <script>
        const gcTplOri = <?php echo json_encode(array_map(static fn($m) => $m['orientation'], $cert_templates)); ?>;
        let gcCurStyle = <?php echo json_encode($active_style); ?>;

        function filterGcSections() {
            const classId = document.getElementById('gcClassSelect').value;
            const shiftId = document.getElementById('gcShiftSelect').value;
            const select = document.getElementById('gcSectionSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classOk = !!classId && opt.dataset.class === classId;
                const shiftOk = !shiftId || !opt.dataset.shift || opt.dataset.shift === '0' || opt.dataset.shift === shiftId;
                opt.hidden = !(classOk && shiftOk);
            });
            select.options[0].textContent = classId ? 'Select Section' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) { select.value = ''; }
        }
        function filterGcShifts() {
            const classId = document.getElementById('gcClassSelect').value;
            const select = document.getElementById('gcShiftSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classesList = (opt.dataset.classes || '').split(',').filter(Boolean);
                opt.hidden = !!classId && classesList.length > 0 && !classesList.includes(classId);
            });
            select.options[0].textContent = classId ? 'Select Shift' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) { select.value = ''; }
        }
        filterGcSections();
        filterGcShifts();

        function toggleGcTemplatePanel() {
            const panel = document.getElementById('gcTemplateOptionsPanel');
            panel.style.display = (panel.style.display === 'none') ? '' : 'none';
        }

        const gcAllStudents = <?php echo json_encode(array_map(function ($s) {
            return [
                'id' => (int) $s['id'], 'name_en' => $s['name_en'], 'name_bn' => $s['name_bn'],
                'sid' => $s['student_id'], 'roll' => $s['roll_no'], 'gender' => $s['gender'] ?? '',
                'class_id' => (int) $s['class_id'], 'section_id' => (int) $s['section_id'], 'shift_id' => (int) $s['shift_id'],
                'class' => $s['class_name'], 'section' => $s['section_name'], 'session' => $s['session_name'],
            ];
        }, $all_students), JSON_UNESCAPED_UNICODE); ?>;

        let gcSelectedStudent = null;
        const gcSearchInput = document.getElementById('gcStudentSearch');
        const gcHiddenId = document.getElementById('gcStudentRowId');
        const gcDropdown = document.getElementById('gcStudentDropdown');
        const gcClassSelect = document.getElementById('gcClassSelect');
        const gcSectionSelect = document.getElementById('gcSectionSelect');
        const gcShiftSelect = document.getElementById('gcShiftSelect');

        function gcEsc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }
        function gcMatchingStudents() {
            const cid = gcClassSelect.value, sid = gcSectionSelect.value, shid = gcShiftSelect.value;
            const q = gcSearchInput.value.trim().toLowerCase(), bulk = gcSearchInput.value.trim() === 'সবাই (Bulk)';
            return gcAllStudents.filter(s => (!cid || String(s.class_id) === cid) && (!sid || String(s.section_id) === sid) && (!shid || String(s.shift_id) === shid)
                && (q === '' || bulk || (s.name_en || '').toLowerCase().includes(q) || (s.name_bn || '').toLowerCase().includes(q) || (s.sid || '').toLowerCase().includes(q) || (s.roll || '').toLowerCase().includes(q)));
        }
        function gcRenderDropdown() {
            const m = gcMatchingStudents().slice(0, 50);
            let h = '<button type="button" class="list-group-item list-group-item-action fw-bold" data-id="">সবাই (Bulk)</button>';
            m.forEach(s => {
                const lbl = gcEsc(s.sid) + ' — ' + gcEsc(s.name_en);
                h += '<button type="button" class="list-group-item list-group-item-action" data-id="' + s.id + '" data-label="' + lbl.replace(/"/g, '&quot;') + '">' + lbl + (s.roll ? ' (Roll: ' + gcEsc(s.roll) + ')' : '') + '</button>';
            });
            gcDropdown.innerHTML = h; gcDropdown.style.display = 'block';
        }
        gcSearchInput.addEventListener('focus', () => { gcRenderDropdown(); if (gcSearchInput.value.trim() === 'সবাই (Bulk)') gcSearchInput.select(); });
        gcSearchInput.addEventListener('input', gcRenderDropdown);
        [gcClassSelect, gcSectionSelect, gcShiftSelect].forEach(el => el.addEventListener('change', () => { gcHiddenId.value = ''; gcSelectedStudent = null; gcSearchInput.value = 'সবাই (Bulk)'; updateGcPreview(); }));
        gcDropdown.addEventListener('click', e => {
            const btn = e.target.closest('button[data-id]'); if (!btn) return;
            const id = btn.dataset.id; gcHiddenId.value = id;
            gcSelectedStudent = id === '' ? null : (gcAllStudents.find(s => String(s.id) === id) || null);
            gcSearchInput.value = id === '' ? 'সবাই (Bulk)' : btn.dataset.label;
            gcDropdown.style.display = 'none'; updateGcPreview();
        });
        document.addEventListener('click', e => { if (!gcDropdown.contains(e.target) && e.target !== gcSearchInput) gcDropdown.style.display = 'none'; });

        const gcCertTitles = <?php echo json_encode(array_map(fn($t) => ['en' => $t['title_en'], 'bn' => $t['title_bn']], $cert_types)); ?>;
        function applyGcTypeDefaults() {
            const sel = document.getElementById('gcCertType');
            const opt = sel.options[sel.selectedIndex];
            const lang = document.getElementById('gcLanguage').value;
            const r = document.getElementById('gcReason');
            if (!r.dataset.userEdited || r.value.trim() === '') {
                r.value = lang === 'bn' ? (opt.dataset.reasonBn || '') : (opt.dataset.reasonEn || '');
            }
        }
        document.getElementById('gcReason').addEventListener('input', function () { this.dataset.userEdited = this.value.trim() !== '' ? '1' : ''; });

        function updateGcPreview() {
            const lang = document.getElementById('gcLanguage').value;
            const type = document.getElementById('gcCertType').value;
            const reason = document.getElementById('gcReason').value.trim();
            const dVal = document.getElementById('gcDate').value;
            document.getElementById('gcTitle').textContent = (gcCertTitles[type] || gcCertTitles.merit)[lang];
            document.getElementById('gcSignLabel').textContent = lang === 'bn' ? 'অধ্যক্ষ / প্রধান শিক্ষক' : 'Signature of Principal';
            if (dVal) {
                const dt = new Date(dVal + 'T00:00:00');
                document.getElementById('gcDatePreview').textContent = 'Date: ' + dt.toLocaleDateString('en-GB', { day: '2-digit', month: 'long', year: 'numeric' });
            }
            if (!gcSelectedStudent) {
                document.getElementById('gcBody').textContent = lang === 'bn' ? 'শিক্ষার্থী নির্বাচন করুন প্রিভিউ দেখতে...' : 'Select a student to preview...';
                return;
            }
            const s = gcSelectedStudent;
            document.getElementById('gcBody').innerHTML = lang === 'bn'
                ? `এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>${gcEsc(s.name_en)}</b> (আইডি: <b>${gcEsc(s.sid)}</b>), শ্রেণি <b>${gcEsc(s.class)}</b>, শিক্ষাবর্ষ <b>${gcEsc(s.session)}</b> — ${gcEsc(reason)} জন্য এই সনদপত্র প্রদান করা হলো।`
                : `This is to certify that <b>${gcEsc(s.name_en)}</b> (ID: <b>${gcEsc(s.sid)}</b>) of Class <b>${gcEsc(s.class)}</b>, session <b>${gcEsc(s.session)}</b>, has been awarded this certificate for ${gcEsc(reason)}.`;
        }

        function gcUpdatePreviewMode(style, defaultOri) {
            gcCurStyle = style;
            gcSyncPreviewMode();
        }
        function gcSyncPreviewMode() {
            const page = document.getElementById('gcLivePreviewPage');
            const layer = document.getElementById('gcBorderLayer');
            const wm = document.getElementById('gcWatermark');
            const badge = document.getElementById('gcFormatBadge');
            const paper = document.getElementById('gcPaperSelect').value;
            const oriSel = document.getElementById('gcOriSelect').value;
            const colorSel = document.getElementById('gcColorSelect').value;
            const wmChecked = document.getElementById('gcShowWm').checked;

            const effOri = oriSel === 'auto' ? (gcTplOri[gcCurStyle] || 'landscape') : oriSel;
            page.classList.toggle('lp-landscape', effOri === 'landscape');
            page.classList.toggle('lp-parchment', gcCurStyle === 'cert_appreciation_honors');
            page.classList.toggle('lp-grayscale', colorSel === 'grayscale');
            if (wm) wm.style.display = (wmChecked && gcCurStyle !== 'custom') ? '' : 'none';
            badge.textContent = (effOri === 'landscape' ? 'Landscape ' : 'Portrait ') + paper;

            let html = '';
            if (gcCurStyle === 'cert_landscape_merit') {
                html = '<div style="position:absolute;inset:3%;border:3px solid #1e3a8a;"></div><div style="position:absolute;inset:5%;border:1px dashed #b45309;"></div>';
            } else if (gcCurStyle === 'cert_landscape_achievement') {
                html = '<div style="position:absolute;top:0;left:0;width:65px;height:65px;background:linear-gradient(135deg,#1d4ed8 50%,transparent 50%);"></div><div style="position:absolute;bottom:0;right:0;width:65px;height:65px;background:linear-gradient(315deg,#d97706 50%,transparent 50%);"></div>';
            } else if (gcCurStyle === 'cert_portrait_bonafide') {
                html = '<div style="position:absolute;inset:4%;border:3px double #0f766e;"></div>';
            } else if (gcCurStyle === 'cert_landscape_madrasah') {
                html = '<div style="position:absolute;inset:3%;border:2.5px solid #065f46;border-radius:6px;"></div><div style="position:absolute;inset:5%;border:1px solid #d97706;"></div>';
            } else if (gcCurStyle === 'cert_portrait_conduct') {
                html = '<div style="position:absolute;inset:3%;border:2px solid #1e3a8a;"></div><div style="position:absolute;inset:5%;border:1px solid #64748b;"></div>';
            } else if (gcCurStyle === 'cert_appreciation_honors') {
                html = '<div style="position:absolute;inset:3%;border:2px solid #a16207;border-radius:4px;"></div>';
            }
            layer.innerHTML = html;
        }
        applyGcTypeDefaults();
        gcSyncPreviewMode();
        updateGcPreview();
    </script>
    </div>
<?php endif; ?>
