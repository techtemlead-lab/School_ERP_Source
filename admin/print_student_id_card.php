<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_student_id_card')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_student_id_card.php - Print Students ID Card (কনফিগারেশন + টেমপ্লেট আপলোড + জেনারেট)
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

$idc_err = $_SESSION['idc_err'] ?? '';
$idc_msg = $_SESSION['idc_msg'] ?? '';
unset($_SESSION['idc_err'], $_SESSION['idc_msg']);

function icv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

function idc_valid_templates(): array
{
    return [
        'general'                => 'Classic Wave (Default)',
        'modern_lanyard'         => 'Modern Lanyard (Curved Gradient & Pill)',
        'executive_stripe'       => 'Executive Stripe (Bold Accent & Emergency)',
        'royal_crest'            => 'Royal Crest (Gold Trim & Watermark)',
        'minimal_tech'           => 'Minimal Tech (High-Contrast & QR)',
        'cambridge_campus_badge'   => 'Cambridge Smart Badge (Chip + Lanyard)',
        'madrasah_emerald_crest'   => 'Madrasah Emerald Crest (Islamic Arch)',
        'minimal_gold_frame'       => 'Minimal Gold Frame (Portrait)',
        'minimal_sidebar_landscape'=> 'Minimal Vertical Ribbon (Landscape)',
        'minimal_soft_portrait'    => 'Minimal Soft Header (Portrait)',
        'minimal_clean_landscape'  => 'Minimal Clean Card (Landscape)',
        'qr_attendance_card'       => 'QR Attendance Card (Portrait Navy)',
    ];
}

function idc_normalize_style(?string $style): string
{
    $s = trim((string) ($style ?? 'general'));
    if ($s === 'classic_wave') { $s = 'general'; }
    return array_key_exists($s, idc_valid_templates()) ? $s : 'general';
}

// -----------------------------------------------------------
// টেবিল না থাকলে অটো-তৈরি (id_card_templates)
// -----------------------------------------------------------
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS id_card_templates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(150) NOT NULL,
        side ENUM('front','back') NOT NULL DEFAULT 'front',
        image_path VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// -----------------------------------------------------------
// আগেরবার Submit করা সেটিংস (Show Session/Roll/... টগল, Front/Back Part, Orientation,
// Top/Bottom Color, Establishment) মনে রাখার টেবিল — একটাই রো (id=1), যাতে কনফিগ ফর্মে
// ফিরে এলে যা ON করা ছিল তা ON-ই থাকে, নিজে থেকে OFF হয়ে না যায়
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS id_card_settings (
        id INT PRIMARY KEY DEFAULT 1,
        show_session TINYINT(1) NOT NULL DEFAULT 0,
        show_class_section TINYINT(1) NOT NULL DEFAULT 0,
        show_shift TINYINT(1) NOT NULL DEFAULT 0,
        show_group TINYINT(1) NOT NULL DEFAULT 0,
        show_roll TINYINT(1) NOT NULL DEFAULT 0,
        show_dob TINYINT(1) NOT NULL DEFAULT 0,
        show_blood TINYINT(1) NOT NULL DEFAULT 0,
        show_parent_photo TINYINT(1) NOT NULL DEFAULT 0,
        show_parent_phone TINYINT(1) NOT NULL DEFAULT 0,
        front_part VARCHAR(20) NOT NULL DEFAULT 'general',
        back_part VARCHAR(20) NOT NULL DEFAULT 'general',
        orientation VARCHAR(15) NOT NULL DEFAULT 'Portrait',
        top_color VARCHAR(10) NOT NULL DEFAULT '#ef4444',
        bottom_color VARCHAR(10) NOT NULL DEFAULT '#1e293b',
        establishment VARCHAR(50) NULL,
        show_qr TINYINT(1) NOT NULL DEFAULT 0,
        qr_side VARCHAR(10) NOT NULL DEFAULT 'Back',
        template_style VARCHAR(30) NOT NULL DEFAULT 'general',
        show_powered_by TINYINT(1) NOT NULL DEFAULT 1,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
// টেবিলটা আগে থেকেই (পুরনো/আংশিক অবস্থায়) থাকলে — "CREATE TABLE IF NOT EXISTS" নতুন করে
// কলাম যোগ করে না, তাই প্রতিটা দরকারি কলাম নিজে থেকে আছে কিনা চেক করে, না থাকলে ALTER
// করে যোগ করে দেওয়া হচ্ছে (self-healing) — এই একই প্যাটার্ন device_settings.php-তেও আছে
foreach ([
    'show_session' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_class_section' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_shift' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_group' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_roll' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_dob' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_blood' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_parent_photo' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'show_parent_phone' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'front_part' => "VARCHAR(20) NOT NULL DEFAULT 'general'",
    'back_part' => "VARCHAR(20) NOT NULL DEFAULT 'general'",
    'orientation' => "VARCHAR(15) NOT NULL DEFAULT 'Portrait'",
    'top_color' => "VARCHAR(10) NOT NULL DEFAULT '#ef4444'",
    'bottom_color' => "VARCHAR(10) NOT NULL DEFAULT '#1e293b'",
    'establishment' => 'VARCHAR(50) NULL',
    'show_qr' => 'TINYINT(1) NOT NULL DEFAULT 0',
    'qr_side' => "VARCHAR(10) NOT NULL DEFAULT 'Back'",
    'template_style' => "VARCHAR(30) NOT NULL DEFAULT 'general'",
    'print_sheet_mode' => "VARCHAR(20) NOT NULL DEFAULT 'a4_grid'",
    'show_powered_by' => 'TINYINT(1) NOT NULL DEFAULT 1',
] as $idc_col => $idc_def) {
    $idc_has = $pdo->query("SHOW COLUMNS FROM id_card_settings LIKE '$idc_col'")->fetch();
    if (!$idc_has) {
        try { $pdo->exec("ALTER TABLE id_card_settings ADD COLUMN `$idc_col` $idc_def"); } catch (Throwable $e) {}
    }
}
$idc_settings = $pdo->query("SELECT * FROM id_card_settings WHERE id = 1")->fetch();
if (!$idc_settings) {
    $pdo->exec("INSERT INTO id_card_settings (id) VALUES (1)");
    $idc_settings = $pdo->query("SELECT * FROM id_card_settings WHERE id = 1")->fetch();
}

// -----------------------------------------------------------
// টেমপ্লেট আপলোড হেল্পার
// -----------------------------------------------------------
function idc_handle_upload(string $field): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'error' => 'কোনো ফাইল আপলোড করা হয়নি।'];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইল আপলোডে সমস্যা হয়েছে।'];
    }
    if ($file['size'] > 2 * 1024 * 1024) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইলের সাইজ সর্বোচ্চ 2MB হতে হবে।'];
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
    $upload_dir = tenant_upload_abs(__DIR__ . '/..', 'id_card_templates');
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $random_name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $random_name)) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইল সেভ করা যায়নি।'];
    }
    return ['ok' => true, 'path' => tenant_upload_rel('id_card_templates') . '/' . $random_name, 'error' => null];
}

// -----------------------------------------------------------
// POST Handlers
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['idc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=print_student_id_card');
        exit();
    }

    // ---- নতুন টেমপ্লেট আপলোড ----
    if (isset($_POST['upload_template'])) {
        if (!perm_can_add($pdo, 'print_student_id_card')) {
            $_SESSION['idc_err'] = 'আপনার টেমপ্লেট আপলোডের অনুমতি নেই।';
        } else {
            $tname = trim($_POST['template_name'] ?? '');
            $tside = ($_POST['template_side'] ?? 'front') === 'back' ? 'back' : 'front';

            if ($tname === '') {
                $_SESSION['idc_err'] = 'টেমপ্লেটের নাম দিন।';
            } else {
                $up = idc_handle_upload('template_image');
                if (!$up['ok']) {
                    $_SESSION['idc_err'] = $up['error'];
                } else {
                    $pdo->prepare("INSERT INTO id_card_templates (name, side, image_path) VALUES (?, ?, ?)")
                        ->execute([$tname, $tside, $up['path']]);
                    $_SESSION['idc_msg'] = 'নতুন টেমপ্লেট আপলোড করা হয়েছে।';
                    sec_log_activity($pdo, 'Print', 'Create', "ID Card টেমপ্লেট আপলোড করা হয়েছে: {$tname} ({$tside})");
                }
            }
        }
        header('Location: index.php?page=print_student_id_card');
        exit();
    }

    // ---- টেমপ্লেট ডিলিট ----
    if (isset($_POST['delete_template'])) {
        if (!perm_can_delete($pdo, 'print_student_id_card')) {
            $_SESSION['idc_err'] = 'আপনার টেমপ্লেট মুছে ফেলার অনুমতি নেই।';
        } else {
            $tid = (int) ($_POST['id'] ?? 0);
            $tstmt = $pdo->prepare("SELECT image_path FROM id_card_templates WHERE id = ?");
            $tstmt->execute([$tid]);
            $trow = $tstmt->fetch();
            $pdo->prepare("DELETE FROM id_card_templates WHERE id = ?")->execute([$tid]);
            if ($trow && !empty($trow['image_path'])) {
                $abs = __DIR__ . '/../' . $trow['image_path'];
                if (is_file($abs)) @unlink($abs);
            }
            $_SESSION['idc_msg'] = 'টেমপ্লেট মুছে ফেলা হয়েছে।';
            sec_log_activity($pdo, 'Print', 'Delete', "ID Card টেমপ্লেট মুছে ফেলা হয়েছে: #{$tid}");
        }
        header('Location: index.php?page=print_student_id_card');
        exit();
    }

    // ---- ID Card জেনারেট (Submit) ----
    if (isset($_POST['generate_cards'])) {
        $_SESSION['idc_generate'] = $_POST; // পরের ধাপে (print view) ব্যবহারের জন্য সেশনে রাখা হচ্ছে

        // যা যা টগল/অপশন এবার সিলেক্ট করা হলো সেটা সেভ করে রাখা হচ্ছে (শুধু edit অনুমতি থাকলে)
        if (perm_can_edit($pdo, 'print_student_id_card')) {
            $tpl_style = idc_normalize_style($_POST['template_style'] ?? 'general');
            $sheet_mode = ($_POST['print_sheet_mode'] ?? 'a4_grid') === 'pvc_cr80_direct' ? 'pvc_cr80_direct' : 'a4_grid';
            $top_color = trim((string) ($_POST['top_color'] ?? '#ef4444'));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $top_color)) { $top_color = '#ef4444'; }
            $bot_color = trim((string) ($_POST['bottom_color'] ?? '#1e293b'));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $bot_color)) { $bot_color = '#1e293b'; }
            $show_pow = erp_branding_can_school_toggle('id_card')
                ? (isset($_POST['show_powered_by']) ? 1 : 0)
                : (int) ($idc_settings['show_powered_by'] ?? 1);

            $pdo->prepare(
                "UPDATE id_card_settings SET
                    show_session = ?, show_class_section = ?, show_shift = ?, show_group = ?,
                    show_roll = ?, show_dob = ?, show_blood = ?, show_parent_photo = ?, show_parent_phone = ?,
                    front_part = ?, back_part = ?, orientation = ?, top_color = ?, bottom_color = ?, establishment = ?,
                    show_qr = ?, qr_side = ?, template_style = ?, print_sheet_mode = ?, show_powered_by = ?
                 WHERE id = 1"
            )->execute([
                isset($_POST['show_session']) ? 1 : 0,
                isset($_POST['show_class_section']) ? 1 : 0,
                isset($_POST['show_shift']) ? 1 : 0,
                isset($_POST['show_group']) ? 1 : 0,
                isset($_POST['show_roll']) ? 1 : 0,
                isset($_POST['show_dob']) ? 1 : 0,
                isset($_POST['show_blood']) ? 1 : 0,
                isset($_POST['show_parent_photo']) ? 1 : 0,
                isset($_POST['show_parent_phone']) ? 1 : 0,
                ($_POST['front_part'] ?? 'general') === 'general' ? 'general' : 'general',
                ($_POST['back_part'] ?? 'general') === 'parents' ? 'parents' : 'general',
                ($_POST['orientation'] ?? 'Portrait') === 'Landscape' ? 'Landscape' : 'Portrait',
                $top_color,
                $bot_color,
                trim($_POST['establishment'] ?? '') ?: null,
                isset($_POST['show_qr']) ? 1 : 0,
                ($_POST['qr_side'] ?? 'Back') === 'Front' ? 'Front' : 'Back',
                $tpl_style,
                $sheet_mode,
                $show_pow,
            ]);
            sec_log_activity($pdo, 'Print', 'Update', 'ID Card সেটিংস আপডেট করা হয়েছে।');
        }

        header('Location: index.php?page=print_student_id_card&view=output');
        exit();
    }
}

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll();
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections ORDER BY section_name ASC")->fetchAll();
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts ORDER BY shift_name ASC")->fetchAll();

$front_templates = $pdo->query("SELECT * FROM id_card_templates WHERE side = 'front' ORDER BY id DESC")->fetchAll();
$back_templates  = $pdo->query("SELECT * FROM id_card_templates WHERE side = 'back' ORDER BY id DESC")->fetchAll();

// ID Card ফর্মে Class সিলেক্ট করার পর Shift/Section/Student — সবকটাই সেই Class অনুযায়ী
// ফিল্টার হয়ে দেখানোর জন্য (client-side, নতুন কোনো পেজ-রিলোড ছাড়াই) সব Current Student-এর
// একটা হালকা লিস্ট (id, নাম, আইডি, রোল, class/section/shift) JSON আকারে পাঠানো হচ্ছে।
$idc_where = ['is_current = 1'];
$idc_params = [];
branch_apply_filter($idc_where, $idc_params, 'branch_id');
$idc_students_stmt = $pdo->prepare(
    "SELECT id, name_en, student_id, roll_no, class_id, section_id, shift_id
     FROM students WHERE " . implode(' AND ', $idc_where) . " ORDER BY name_en ASC"
);
$idc_students_stmt->execute($idc_params);
$idc_all_students = $idc_students_stmt->fetchAll();

// একটা Class-এ কোন কোন Shift আছে সেটা academic_sections (class_id + shift_id) থেকে বের করা —
// Shift ড্রপডাউন এখন থেকে সিলেক্ট করা Class অনুযায়ী ফিল্টার হবে
$idc_class_shifts = []; // shift_id => [class_id, class_id, ...]
foreach ($sections as $sec) {
    if ($sec['shift_id']) {
        $idc_class_shifts[(int) $sec['shift_id']][] = (int) $sec['class_id'];
    }
}

$view = $_GET['view'] ?? 'config';
?>

<?php if ($view === 'output'): ?>
    <?php
    // ================= OUTPUT VIEW: আসল কার্ড জেনারেট করা =================
    $g = $_SESSION['idc_generate'] ?? [];
    unset($_SESSION['idc_generate']);

    $g_session = (int) ($g['session_id'] ?? 0);
    $g_class   = (int) ($g['class_id'] ?? 0);
    $g_section = (int) ($g['section_id'] ?? 0);
    $g_shift   = (int) ($g['shift_id'] ?? 0);
    $g_student = (int) ($g['student_id_row'] ?? 0);
    $g_template_front = (int) ($g['template_front_id'] ?? 0);
    $g_template_back  = (int) ($g['template_back_id'] ?? 0);
    $g_top_color    = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($g['top_color'] ?? '')) ? $g['top_color'] : '#ef4444';
    $g_bottom_color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($g['bottom_color'] ?? '')) ? $g['bottom_color'] : '#1e293b';
    $g_establishment = icv($g['establishment'] ?? '');
    $g_validation_date = icv($g['validation_date'] ?? '');
    $g_orientation = ($g['orientation'] ?? 'Portrait') === 'Landscape' ? 'Landscape' : 'Portrait';
    $g_tpl_style = idc_normalize_style($g['template_style'] ?? ($idc_settings['template_style'] ?? 'general'));
    if (in_array($g_tpl_style, ['minimal_gold_frame', 'minimal_soft_portrait', 'qr_attendance_card'], true)) {
        $g_orientation = 'Portrait';
    } elseif (in_array($g_tpl_style, ['minimal_sidebar_landscape', 'minimal_clean_landscape'], true)) {
        $g_orientation = 'Landscape';
    }
    $g_sheet_mode = ($g['print_sheet_mode'] ?? ($idc_settings['print_sheet_mode'] ?? 'a4_grid')) === 'pvc_cr80_direct' ? 'pvc_cr80_direct' : 'a4_grid';
    $idc_page_css = dt_page_print_css(
        $g_sheet_mode === 'pvc_cr80_direct' ? ($g_orientation === 'Portrait' ? 'CR80_PORTRAIT' : 'CR80_LANDSCAPE') : 'A4',
        $g_sheet_mode === 'pvc_cr80_direct' ? strtolower($g_orientation) : 'portrait',
        $g_sheet_mode === 'pvc_cr80_direct' ? 'none' : 'narrow'
    );
    $g_show_qr = isset($g['show_qr']);
    $g_qr_side = ($g['qr_side'] ?? 'Back') === 'Front' ? 'Front' : 'Back';
    $school_pow = erp_branding_can_school_toggle('id_card')
        ? (array_key_exists('show_powered_by', $g) ? !empty($g['show_powered_by']) : (!isset($idc_settings['show_powered_by']) || !empty($idc_settings['show_powered_by'])))
        : (!isset($idc_settings['show_powered_by']) || !empty($idc_settings['show_powered_by']));
    $show_powered = erp_branding_resolve_show('id_card', $school_pow);

    $toggles = [
        'show_session' => isset($g['show_session']), 'show_group' => isset($g['show_group']),
        'show_class_section' => isset($g['show_class_section']), 'show_roll' => isset($g['show_roll']),
        'show_shift' => isset($g['show_shift']), 'show_dob' => isset($g['show_dob']),
        'show_blood' => isset($g['show_blood']), 'show_parent_photo' => isset($g['show_parent_photo']),
        'show_parent_phone' => isset($g['show_parent_phone']),
    ];

    $where = ['students.is_current = 1'];
    $params = [];
    if ($g_session) { $where[] = 'students.session_id = ?'; $params[] = $g_session; }
    if ($g_class)   { $where[] = 'students.class_id = ?'; $params[] = $g_class; }
    if ($g_section) { $where[] = 'students.section_id = ?'; $params[] = $g_section; }
    if ($g_shift)   { $where[] = 'students.shift_id = ?'; $params[] = $g_shift; }
    if ($g_student) { $where[] = 'students.id = ?'; $params[] = $g_student; }
    branch_apply_filter($where, $params, 'students.branch_id');

    $sql = "SELECT students.*, academic_sessions.session_name, academic_classes.class_name,
                   academic_sections.section_name, academic_shifts.shift_name, academic_groups.group_name
            FROM students
            LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
            LEFT JOIN academic_classes ON academic_classes.id = students.class_id
            LEFT JOIN academic_sections ON academic_sections.id = students.section_id
            LEFT JOIN academic_shifts ON academic_shifts.id = students.shift_id
            LEFT JOIN academic_groups ON academic_groups.id = students.group_id
            WHERE " . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $front_tpl = null;
    if ($g_template_front) {
        $ts = $pdo->prepare("SELECT * FROM id_card_templates WHERE id = ?");
        $ts->execute([$g_template_front]);
        $front_tpl = $ts->fetch();
    }
    $back_tpl = null;
    if ($g_template_back) {
        $ts2 = $pdo->prepare("SELECT * FROM id_card_templates WHERE id = ?");
        $ts2->execute([$g_template_back]);
        $back_tpl = $ts2->fetch();
    }
    $g_back_part = ($g['back_part'] ?? 'general') === 'parents' ? 'parents' : 'general';
    $inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: [];
    $inst_name = (string) ($inst['institute_name'] ?? '');
    $logo_src = dt_logo_src($inst['logo_path'] ?? '', '../');
    // ব্যাক পার্টের "In case of lost..." লাইনে দেখানোর জন্য ব্রাঞ্চের ঠিকানা —
    // institute_settings-এ আলাদা address ফিল্ড নেই, তাই branches টেবিল থেকে টানা হচ্ছে
    $idc_bid = branch_current_id();
    if ($idc_bid !== null) {
        $idc_branch_stmt = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
        $idc_branch_stmt->execute([$idc_bid]);
        $idc_branch = $idc_branch_stmt->fetch();
    } else {
        $idc_branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
    }
    ?>
    <style>
        @media print {
            .no-print { display: none !important; }
            .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
            .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; padding: 0 !important; }
            body { background: #fff !important; margin: 0 !important; }
            <?php echo $idc_page_css; ?>
            .idcard { margin: <?php echo $g_sheet_mode === 'pvc_cr80_direct' ? '0' : '2.5mm'; ?> !important; box-shadow: none !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .idcard.pvc-direct { page-break-after: always; break-after: page; margin: 0 !important; border: none !important; border-radius: 0 !important; }
            .idc-page-break { page-break-before: always; }
        }
        body.idc-grayscale .idcard { filter: grayscale(100%) contrast(1.08); }
        .idc-section { text-align: center; }
        .idc-page-break { height: 0; }

        /* CR80 Standard: 85.6mm x 54mm (Landscape) | 54mm x 85.6mm (Portrait) */
        .idcard {
            width: 85.6mm; height: 54mm; border-radius: 3mm; overflow: hidden; position: relative;
            display: inline-flex; flex-direction: column; margin: 6px; vertical-align: top;
            box-shadow: 0 2px 8px rgba(15,23,42,0.18); border: 0.4pt solid #cbd5e1;
            background-color: #ffffff; background-size: cover; background-position: center;
            font-family: 'Segoe UI', Arial, sans-serif; box-sizing: border-box;
            page-break-inside: avoid; text-align: left;
        }
        .idcard.idcard-portrait { width: 54mm; height: 85.6mm; }

        .idc-watermark {
            position: absolute; top: 52%; left: 50%; transform: translate(-50%, -50%);
            width: 62%; max-height: 62%; object-fit: contain; opacity: 0.11; z-index: 0; pointer-events: none;
        }
        .idcard .top-bar { height: 2.5mm; background: <?php echo icv($g_top_color); ?>; flex-shrink: 0; position: relative; z-index: 2; }
        .idcard .bottom-bar { height: 2.2mm; background: <?php echo icv($g_bottom_color); ?>; flex-shrink: 0; margin-top: auto; position: relative; z-index: 2; }
        .idcard .header { text-align: center; font-size: 7.8pt; font-weight: 800; padding: 1.5mm 2.5mm 0.8mm; color: #0f172a; line-height: 1.15; position: relative; z-index: 2; }
        .idcard .content { display: flex; padding: 1.8mm 2.8mm; gap: 2.4mm; flex: 1; min-height: 0; position: relative; z-index: 2; align-items: flex-start; }
        .idcard.idcard-portrait .content { flex-direction: column; align-items: center; text-align: center; padding: 1.5mm 2.5mm; gap: 1.4mm; }

        .idcard .photo { width: 16.5mm; height: 20mm; object-fit: cover; border: 1.5px solid #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.2); border-radius: 1.5mm; background: #e2e8f0; flex-shrink: 0; }
        .idcard.idcard-portrait .photo { width: 17mm; height: 20mm; }
        .idcard .info { font-size: 6.9pt; color: #1e293b; line-height: 1.32; flex: 1; min-width: 0; }
        .idcard.idcard-portrait .info { width: 100%; }
        .idcard .info strong.idc-name { display: block; font-size: 8.2pt; font-weight: 800; color: #0f172a; margin-bottom: 1mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .idcard.idcard-portrait .info strong.idc-name { text-align: center; }

        .idcard .info-table { display: table; width: 100%; }
        .idcard.idcard-portrait .info-table { margin: 0 auto; width: auto; max-width: 100%; }
        .idcard .info-table .idc-row { display: table-row; }
        .idcard .info-table .idc-label,
        .idcard .info-table .idc-colon,
        .idcard .info-table .idc-value { display: table-cell; vertical-align: top; padding: 0.2mm 0; }
        .idcard .info-table .idc-label { white-space: nowrap; padding-right: 1mm; font-weight: 600; color: #475569; text-align: left; }
        .idcard .info-table .idc-colon { white-space: nowrap; padding-right: 1mm; text-align: left; }
        .idcard .info-table .idc-value { text-align: left; word-break: break-word; }

        /* --- Design 2: Modern Lanyard --- */
        .idcard.tpl-modern_lanyard .top-bar { display: none; }
        .idcard.tpl-modern_lanyard .ml-hero {
            background: linear-gradient(135deg, <?php echo icv($g_top_color); ?>, <?php echo icv($g_bottom_color); ?>);
            color: #fff; padding: 2mm 2.8mm 2.4mm; text-align: center; position: relative; z-index: 2;
            border-bottom-left-radius: 50% 2.5mm; border-bottom-right-radius: 50% 2.5mm;
        }
        .idcard.tpl-modern_lanyard .ml-hero .ml-inst { font-size: 7.5pt; font-weight: 800; line-height: 1.15; }
        .idcard.tpl-modern_lanyard .ml-pill {
            display: inline-block; background: rgba(255,255,255,0.22); color: #fff; border: 0.5pt solid rgba(255,255,255,0.5);
            border-radius: 99px; font-size: 5.8pt; font-weight: 700; letter-spacing: 0.6px; padding: 0.3mm 2.2mm; margin-top: 0.6mm;
        }
        .idcard.tpl-modern_lanyard .photo { border-radius: 50%; width: 17mm; height: 17mm; border: 2px solid <?php echo icv($g_top_color); ?>; }

        /* --- Design 3: Executive Stripe --- */
        .idcard.tpl-executive_stripe .top-bar { display: none; }
        .idcard.tpl-executive_stripe::before {
            content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3.2mm;
            background: <?php echo icv($g_top_color); ?>; z-index: 2;
        }
        .idcard.tpl-executive_stripe .header,
        .idcard.tpl-executive_stripe .content { padding-left: 5mm; }
        .idcard.tpl-executive_stripe .es-badge-row { display: flex; flex-wrap: wrap; gap: 1.2mm; margin-top: 1mm; justify-content: flex-start; }
        .idcard.tpl-executive_stripe.idcard-portrait .es-badge-row { justify-content: center; }
        .es-callout { display: inline-block; font-size: 6pt; font-weight: 700; padding: 0.3mm 1.6mm; border-radius: 1mm; background: #fee2e2; color: #991b1b; border: 0.4pt solid #fca5a5; }
        .es-callout.es-emg { background: #fef3c7; color: #92400e; border-color: #fcd34d; }

        /* --- Design 4: Royal Crest --- */
        .idcard.tpl-royal_crest { border: 1.2pt solid #b45309; background: linear-gradient(180deg, #fffdf5 0%, #ffffff 100%); }
        .idcard.tpl-royal_crest .top-bar { height: 1.5mm; background: linear-gradient(90deg, #b45309, #eab308, #b45309); }
        .idcard.tpl-royal_crest .header { color: #78350f; border-bottom: 0.6pt solid #eab308; padding-bottom: 1mm; display: flex; align-items: center; justify-content: center; gap: 1.5mm; }
        .idcard.tpl-royal_crest .header img.rc-crest { height: 4.5mm; width: auto; }
        .idcard.tpl-royal_crest .rc-sig-strip { font-size: 5.8pt; color: #78350f; font-weight: 700; text-align: right; padding: 5mm 2.8mm 0.8mm; margin-top: auto; position: relative; z-index: 2; }
        .idcard.tpl-royal_crest .rc-sig-rule { display: inline-block; border-top: 0.4pt dashed #d97706; padding-top: 0.5mm; min-width: 24mm; text-align: center; }
        .idcard.tpl-royal_crest .bottom-bar { background: #78350f; height: 1.8mm; }

        /* --- Design 5: Minimal Tech --- */
        .idcard.tpl-minimal_tech { border: 1pt solid #0f172a; background: #ffffff; }
        .idcard.tpl-minimal_tech .top-bar { height: 1.5mm; background: #0f172a; }
        .idcard.tpl-minimal_tech .header { background: #0f172a; color: #f8fafc; padding: 1.4mm 2.5mm; text-align: left; display: flex; justify-content: space-between; align-items: center; }
        .idcard.tpl-minimal_tech .mt-id-pill { background: <?php echo icv($g_top_color); ?>; color: #fff; font-size: 6.2pt; font-weight: 800; padding: 0.4mm 1.8mm; border-radius: 1mm; letter-spacing: 0.3px; }
        .idcard.tpl-minimal_tech .bottom-bar { background: #0f172a; height: 1.5mm; }

        /* --- Design 6: Cambridge Smart Badge --- */
        .idcard.tpl-cambridge_campus_badge { border: 0.8pt solid #1e293b; background: linear-gradient(160deg, #f8fafc 0%, #eff6ff 100%); }
        .idcard.tpl-cambridge_campus_badge .top-bar { display: none; }
        .idcard.tpl-cambridge_campus_badge .cb-head {
            background: linear-gradient(90deg, #0f172a 0%, <?php echo icv($g_top_color); ?> 100%);
            color: #fff; padding: 2.2mm 2.6mm 1.6mm; display: flex; align-items: center; justify-content: space-between; gap: 1.5mm; position: relative; z-index: 2;
        }
        .idcard.tpl-cambridge_campus_badge .cb-slot {
            position: absolute; top: 0.7mm; left: 50%; transform: translateX(-50%);
            width: 8mm; height: 1.1mm; border-radius: 99px; background: rgba(255,255,255,0.85); border: 0.3pt solid #475569;
        }
        .idcard.tpl-cambridge_campus_badge .cb-chip {
            position: absolute; bottom: 2.8mm; left: 2.8mm; width: 6.2mm; height: 4.5mm; border-radius: 0.9mm;
            background: linear-gradient(135deg, #fde68a, #d97706); border: 0.4pt solid #92400e; z-index: 2; opacity: 0.88;
        }
        .idcard.tpl-cambridge_campus_badge .photo { border: 1.5pt solid <?php echo icv($g_top_color); ?>; border-radius: 2mm; }
        .idcard.tpl-cambridge_campus_badge .bottom-bar { background: #0f172a; height: 2mm; }

        /* --- Design 7: Madrasah Emerald Crest --- */
        .idcard.tpl-madrasah_emerald_crest { border: 1pt solid #065f46; background: linear-gradient(180deg, #ecfdf5 0%, #ffffff 55%, #f0fdf4 100%); }
        .idcard.tpl-madrasah_emerald_crest .top-bar { height: 1.3mm; background: linear-gradient(90deg, #065f46, #d97706, #065f46); }
        .idcard.tpl-madrasah_emerald_crest .me-head {
            background: linear-gradient(135deg, #064e3b 0%, #047857 100%);
            color: #fff; text-align: center; padding: 1.2mm 2.2mm 1.6mm;
            border-bottom: 1pt solid #d97706; position: relative; z-index: 2;
            border-bottom-left-radius: 45% 2mm; border-bottom-right-radius: 45% 2mm;
        }
        .idcard.tpl-madrasah_emerald_crest .me-bismillah { font-size: 5.5pt; color: #fde68a; letter-spacing: 0.2px; line-height: 1.1; }
        .idcard.tpl-madrasah_emerald_crest .me-inst { font-size: 7.1pt; font-weight: 800; line-height: 1.15; margin-top: 0.2mm; }
        .idcard.tpl-madrasah_emerald_crest .photo { border: 1.4pt solid #059669; border-radius: 1.8mm; }
        .idcard.tpl-madrasah_emerald_crest .bottom-bar { background: linear-gradient(90deg, #064e3b, #047857); border-top: 0.7pt solid #d97706; height: 2.1mm; }

        /* --- Design 8: Minimal Gold Frame (Portrait) --- */
        .idcard.tpl-minimal_gold_frame { border: 1.6pt solid #ca8a04; outline: 0.7pt solid #881337; outline-offset: -1.6mm; background: #fff; }
        .idcard.tpl-minimal_gold_frame .top-bar, .idcard.tpl-minimal_gold_frame .bottom-bar { display: none; }
        .idcard.tpl-minimal_gold_frame .mgf-head {
            margin: 1.4mm 1.4mm 0; padding: 2mm 2.2mm 1.6mm; background: #f7f3eb; border-bottom: 0.6pt solid #ca8a04;
            text-align: center; position: relative; z-index: 2;
        }
        .idcard.tpl-minimal_gold_frame .mgf-inst { font-size: 7.4pt; font-weight: 800; color: #581c28; line-height: 1.15; margin-top: 0.8mm; }
        .idcard.tpl-minimal_gold_frame .mgf-sub { font-size: 5pt; font-weight: 700; color: #854d0e; letter-spacing: 1.2px; }
        .idcard.tpl-minimal_gold_frame .photo { border-radius: 50%; width: 15.5mm; height: 15.5mm; border: 1.5pt solid #ca8a04; margin-top: 0.5mm; }
        .idcard.tpl-minimal_gold_frame .idc-name { border-bottom: 0.5pt solid #d4a348; padding-bottom: 1mm; margin-bottom: 1.2mm; }

        /* --- Design 9: Minimal Vertical Ribbon (Landscape) --- */
        .idcard.tpl-minimal_sidebar_landscape { border: 0.6pt solid #cbd5e1; background: #fff; flex-direction: row !important; }
        .idcard.tpl-minimal_sidebar_landscape .top-bar, .idcard.tpl-minimal_sidebar_landscape .bottom-bar { display: none; }
        .idcard.tpl-minimal_sidebar_landscape .msl-rail {
            width: 11.5mm; background: #f3ecee; border-right: 1pt solid #881337; display: flex; flex-direction: column;
            align-items: center; justify-content: space-between; padding: 2.2mm 1mm; flex-shrink: 0; position: relative; z-index: 2;
        }
        .idcard.tpl-minimal_sidebar_landscape .msl-dot { width: 4.5mm; height: 4.5mm; border-radius: 50%; background: #881337; }
        .idcard.tpl-minimal_sidebar_landscape .msl-vtext {
            writing-mode: vertical-rl; text-orientation: mixed; font-size: 5.5pt; font-weight: 800; color: #881337;
            letter-spacing: 0.9px; text-transform: uppercase; max-height: 30mm; overflow: hidden;
        }
        .idcard.tpl-minimal_sidebar_landscape .msl-main { flex: 1; padding: 2.5mm 3mm; display: flex; flex-direction: column; min-width: 0; }
        .idcard.tpl-minimal_sidebar_landscape .msl-tag { font-size: 5.5pt; font-weight: 800; color: #881337; letter-spacing: 1px; margin-bottom: 1.2mm; }
        .idcard.tpl-minimal_sidebar_landscape .content { padding: 0; gap: 2.4mm; }
        .idcard.tpl-minimal_sidebar_landscape .photo { border-radius: 2mm; width: 14mm; height: 15mm; }

        /* --- Design 10: Minimal Soft Header (Portrait) --- */
        .idcard.tpl-minimal_soft_portrait { border: 0.6pt solid #cbd5e1; background: #fff; }
        .idcard.tpl-minimal_soft_portrait .top-bar { display: none; }
        .idcard.tpl-minimal_soft_portrait .msp-head {
            background: #f1e9eb; border-bottom: 1.2pt solid #881337; padding: 2mm 2mm 4.5mm; text-align: center; position: relative; z-index: 2;
        }
        .idcard.tpl-minimal_soft_portrait .msp-inst { font-size: 7.4pt; font-weight: 800; color: #581c28; line-height: 1.15; margin-top: 0.8mm; }
        .idcard.tpl-minimal_soft_portrait .msp-sub { font-size: 5pt; font-weight: 700; color: #881337; letter-spacing: 1px; }
        .idcard.tpl-minimal_soft_portrait .photo {
            border-radius: 50%; width: 15.5mm; height: 15.5mm; border: 2pt solid #fff; margin-top: -6mm;
            box-shadow: 0 1px 4px rgba(0,0,0,0.18); position: relative; z-index: 3;
        }
        .idcard.tpl-minimal_soft_portrait .bottom-bar { background: #881337; height: 0.8mm; margin: auto 3mm 3mm; border-radius: 99px; }

        /* --- Design 11: Minimal Clean Card (Landscape) --- */
        .idcard.tpl-minimal_clean_landscape { border: 0.6pt solid #cbd5e1; background: #fff; }
        .idcard.tpl-minimal_clean_landscape .top-bar { display: none; }
        .idcard.tpl-minimal_clean_landscape .mcl-head {
            background: #f3ecee; border-bottom: 1pt solid #881337; padding: 2mm 3mm; display: flex; align-items: center; gap: 2mm; position: relative; z-index: 2;
        }
        .idcard.tpl-minimal_clean_landscape .mcl-inst { font-size: 8pt; font-weight: 800; color: #581c28; line-height: 1.1; }
        .idcard.tpl-minimal_clean_landscape .mcl-sub { font-size: 5.2pt; font-weight: 700; color: #881337; letter-spacing: 0.9px; }
        .idcard.tpl-minimal_clean_landscape .photo { border-radius: 50%; width: 18mm; height: 18mm; border: 1.2pt solid #a77482; }
        .idcard.tpl-minimal_clean_landscape .bottom-bar { background: #881337; height: 2mm; }

        /* --- Design 12: QR Attendance Card (Portrait Navy) --- */
        .idcard.tpl-qr_attendance_card { border: 0.8pt solid #cbd5e1; background: #fff; }
        .idcard.tpl-qr_attendance_card .top-bar { display: none; }
        .idcard.tpl-qr_attendance_card .qac-head {
            background: #eef0f6; border-bottom: 1.2pt solid #312e81; padding: 1.8mm 2.4mm; position: relative; z-index: 2;
        }
        .idcard.tpl-qr_attendance_card .qac-inst { font-size: 7.2pt; font-weight: 800; color: #1e1b4b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .idcard.tpl-qr_attendance_card .qac-sub { font-size: 5pt; font-weight: 700; color: #4338ca; letter-spacing: 0.8px; }
        .idcard.tpl-qr_attendance_card .qac-top { display: flex; align-items: center; gap: 2mm; padding: 1.8mm 2.4mm 1mm; position: relative; z-index: 2; }
        .idcard.tpl-qr_attendance_card .qac-top .photo { border-radius: 50%; width: 11mm; height: 11mm; border: 1.2pt solid #6366f1; }
        .idcard.tpl-qr_attendance_card .qac-qr-box {
            margin: 0.8mm auto 1.4mm; padding: 1.5mm; border: 1pt solid #312e81; border-radius: 2mm; background: #fff;
            display: inline-flex; flex-direction: column; align-items: center; position: relative; z-index: 2;
        }
        .idcard.tpl-qr_attendance_card .qac-qr-lbl { font-size: 4.8pt; font-weight: 800; color: #312e81; letter-spacing: 0.5px; margin-top: 0.8mm; line-height: 1.15; text-align: center; }
        .idcard.tpl-qr_attendance_card .bottom-bar { background: #312e81; height: 0.9mm; margin: auto 3mm 2.6mm; border-radius: 99px; }

        /* --- Back Side & QR --- */
        .idcard.idcard-back .content { flex-direction: column; justify-content: flex-start; text-align: center; padding: 2mm 3mm; gap: 1mm; }
        .idcard.idcard-back .parent-photo-row { display: flex; gap: 2mm; justify-content: center; margin-bottom: 1mm; }
        .idcard.idcard-back .parent-photo { width: 9mm; height: 10.5mm; object-fit: cover; border: 1px solid #cbd5e1; border-radius: 1mm; background: #eee; flex-shrink: 0; }
        .idc-back-footer { text-align: center; margin-top: auto; padding-bottom: 1mm; position: relative; z-index: 2; }
        .idc-back-footer img.idc-bf-logo { width: 5.5mm; height: 5.5mm; object-fit: contain; margin-bottom: 0.4mm; }
        .idc-back-footer .idc-lost-line { font-size: 6pt; color: #475569; padding: 0 1.5mm; line-height: 1.25; }
        .idc-back-footer .idc-lost-title { font-weight: 700; text-decoration: underline; margin-bottom: 0.3mm; color: #0f172a; }
        .idc-back-footer .idc-lost-inst { font-weight: 700; color: #0f172a; font-size: 6.5pt; }
        .idc-back-footer .idc-web-link { color: #1d4ed8; font-weight: 700; }
        .idc-qr-wrap { position: absolute; bottom: 2.6mm; right: 2mm; z-index: 3; background: #fff; border-radius: 1mm; line-height: 0; }
        .idb-sign { border-top: 0.6pt solid #64748b; padding-top: 0.8mm; width: 30mm; margin: 5mm auto 0; font-size: 6.2pt; font-weight: 700; }
    </style>

    <div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <a href="index.php?page=print_student_id_card" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-info text-dark">CR80 (85.6mm &times; 54mm) &bull; <?php echo icv(idc_valid_templates()[$g_tpl_style] ?? $g_tpl_style); ?></span>
            <span class="badge bg-secondary"><?php echo $g_sheet_mode === 'pvc_cr80_direct' ? 'Direct PVC CR80 (1/Page)' : 'A4 Grid Sheet'; ?></span>
            <label class="form-check form-switch m-0 small d-flex align-items-center gap-1">
                <input type="checkbox" class="form-check-input" onchange="document.body.classList.toggle('idc-grayscale', this.checked)"> B&amp;W
            </label>
            <button type="button" class="btn btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
        </div>
    </div>

    <?php if (!$students): ?>
        <div class="card-custom"><p class="text-muted mb-0">নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।</p></div>
    <?php else: ?>
        <div class="no-print"><h6 class="text-muted mb-2">Front Side (সব স্টুডেন্ট)</h6></div>
        <div class="text-center idc-section">
            <?php foreach ($students as $st):
                $qr_payload = 'STU|' . ($st['student_id'] ?? '') . '|C:' . ($st['class_name'] ?? '') . '|S:' . ($st['session_name'] ?? '');
                $emg_phone = trim((string) ($st['guardian_phone'] ?: ($st['father_phone'] ?: ($st['mobile'] ?? ''))));
                $pvc_cls = $g_sheet_mode === 'pvc_cr80_direct' ? ' pvc-direct' : '';
            ?>
                <div class="idcard tpl-<?php echo icv($g_tpl_style); ?><?php echo $g_orientation === 'Portrait' ? ' idcard-portrait' : ''; ?><?php echo $pvc_cls; ?>" style="<?php echo $front_tpl ? "background-image:url('../" . icv($front_tpl['image_path']) . "');" : ''; ?>">
                    <?php
                    $idc_photo_box = !empty($st['photo_path'])
                        ? '<img class="photo" src="../' . icv($st['photo_path']) . '" alt="">'
                        : '<div class="photo d-flex align-items-center justify-content-center text-muted" style="font-size:7pt;">Photo</div>';
                    $idc_rows = [];
                    if ($g_tpl_style !== 'minimal_tech') {
                        $idc_rows[] = ['ID', $st['student_id']];
                    }
                    if ($toggles['show_class_section']) {
                        $idc_rows[] = ['Class', ($st['class_name'] ?? '-') . (!empty($st['section_name']) ? ' (' . $st['section_name'] . ')' : '')];
                    }
                    if ($toggles['show_roll'])   { $idc_rows[] = ['Roll', $st['roll_no']]; }
                    if ($toggles['show_shift'])  { $idc_rows[] = ['Shift', $st['shift_name'] ?? '-']; }
                    if ($toggles['show_session']) { $idc_rows[] = ['Session', $st['session_name'] ?? '-']; }
                    if ($toggles['show_group'] && $st['group_name']) { $idc_rows[] = ['Group', $st['group_name']]; }
                    if ($toggles['show_dob'] && $st['dob']) { $idc_rows[] = ['DOB', $st['dob']]; }
                    if ($toggles['show_blood'] && $st['blood_group'] && $g_tpl_style !== 'executive_stripe') {
                        $idc_rows[] = ['Blood', $st['blood_group']];
                    }
                    ?>
                    <?php if ($g_tpl_style === 'minimal_sidebar_landscape'): ?>
                        <div class="msl-rail">
                            <span class="msl-dot"></span>
                            <div class="msl-vtext"><?php echo icv($inst_name); ?></div>
                            <span style="font-size:5pt;font-weight:700;color:#881337;">ID</span>
                        </div>
                        <div class="msl-main">
                            <div class="msl-tag">STUDENT ID CARD</div>
                            <div class="content">
                                <?php echo $idc_photo_box; ?>
                                <div class="info">
                                    <strong class="idc-name"><?php echo icv($st['name_en']); ?></strong>
                                    <div class="info-table">
                                        <?php foreach ($idc_rows as $idc_row): ?>
                                            <div class="idc-row"><div class="idc-label"><?php echo icv($idc_row[0]); ?></div><div class="idc-colon">:</div><div class="idc-value"><?php echo icv($idc_row[1]); ?></div></div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php elseif ($g_tpl_style === 'qr_attendance_card'): ?>
                        <div class="qac-head">
                            <div class="qac-inst"><?php echo icv($inst_name); ?></div>
                            <div class="qac-sub">STUDENT ID CARD</div>
                        </div>
                        <div class="qac-top">
                            <?php echo $idc_photo_box; ?>
                            <div style="min-width:0;flex:1;"><strong style="font-size:7.6pt;color:#0f172a;display:block;line-height:1.15;"><?php echo icv($st['name_en']); ?></strong></div>
                        </div>
                        <div class="qac-qr-box">
                            <?php echo dt_qr_img($qr_payload, 58); ?>
                            <div class="qac-qr-lbl">SCAN FOR<br>ATTENDANCE</div>
                        </div>
                        <div class="content" style="padding:0.5mm 2.8mm;">
                            <div class="info">
                                <div class="info-table" style="width:100%;">
                                    <?php foreach ($idc_rows as $idc_row): ?>
                                        <div class="idc-row"><div class="idc-label"><?php echo icv($idc_row[0]); ?></div><div class="idc-colon">:</div><div class="idc-value"><?php echo icv($idc_row[1]); ?></div></div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <div class="bottom-bar"></div>
                    <?php else: ?>
                    <div class="top-bar"></div>
                    <?php if ($logo_src !== '' && (in_array($g_tpl_style, ['royal_crest', 'madrasah_emerald_crest'], true) || !$front_tpl)): ?>
                        <img class="idc-watermark" src="<?php echo icv($logo_src); ?>" alt="">
                    <?php endif; ?>

                    <?php if ($g_tpl_style === 'minimal_gold_frame'): ?>
                        <div class="mgf-head">
                            <?php if ($logo_src !== ''): ?><img src="<?php echo icv($logo_src); ?>" style="height:5mm;width:auto;" alt=""><?php endif; ?>
                            <div class="mgf-inst"><?php echo icv($inst_name); ?></div>
                            <div class="mgf-sub">STUDENT ID CARD</div>
                        </div>
                    <?php elseif ($g_tpl_style === 'minimal_soft_portrait'): ?>
                        <div class="msp-head">
                            <?php if ($logo_src !== ''): ?><img src="<?php echo icv($logo_src); ?>" style="height:5mm;width:auto;" alt=""><?php endif; ?>
                            <div class="msp-inst"><?php echo icv($inst_name); ?></div>
                            <div class="msp-sub">STUDENT ID CARD</div>
                        </div>
                    <?php elseif ($g_tpl_style === 'minimal_clean_landscape'): ?>
                        <div class="mcl-head">
                            <?php if ($logo_src !== ''): ?><img src="<?php echo icv($logo_src); ?>" style="height:6mm;width:auto;border-radius:1mm;background:#fff;padding:0.3mm;" alt=""><?php endif; ?>
                            <div><div class="mcl-inst"><?php echo icv($inst_name); ?></div><div class="mcl-sub">STUDENT ID CARD</div></div>
                        </div>
                    <?php elseif ($g_tpl_style === 'modern_lanyard'): ?>
                        <div class="ml-hero">
                            <div class="ml-inst"><?php echo icv($inst_name); ?></div>
                            <span class="ml-pill">STUDENT ID</span>
                        </div>
                    <?php elseif ($g_tpl_style === 'royal_crest'): ?>
                        <div class="header">
                            <?php if ($logo_src !== ''): ?><img class="rc-crest" src="<?php echo icv($logo_src); ?>" alt=""><?php endif; ?>
                            <span><?php echo icv($inst_name); ?></span>
                        </div>
                    <?php elseif ($g_tpl_style === 'minimal_tech'): ?>
                        <div class="header">
                            <span style="max-width:65%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo icv($inst_name); ?></span>
                            <span class="mt-id-pill">ID: <?php echo icv($st['student_id']); ?></span>
                        </div>
                    <?php elseif ($g_tpl_style === 'cambridge_campus_badge'): ?>
                        <div class="cb-head">
                            <span class="cb-slot"></span>
                            <div style="min-width:0;flex:1;">
                                <div style="font-size:6.9pt;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo icv($inst_name); ?></div>
                                <div style="font-size:5.1pt;opacity:0.85;letter-spacing:0.6px;text-transform:uppercase;">SMART STUDENT PASS</div>
                            </div>
                            <?php if ($logo_src !== ''): ?><img src="<?php echo icv($logo_src); ?>" style="height:5mm;width:auto;background:#fff;border-radius:1mm;padding:0.3mm;" alt=""><?php endif; ?>
                        </div>
                        <div class="cb-chip" aria-hidden="true"></div>
                    <?php elseif ($g_tpl_style === 'madrasah_emerald_crest'): ?>
                        <div class="me-head">
                            <div class="me-bismillah">&#1576;&#1587;&#1605; &#1575;&#1604;&#1604;&#1607; &#1575;&#1604;&#1585;&#1581;&#1605;&#1606; &#1575;&#1604;&#1585;&#1581;&#1610;&#1605;</div>
                            <div class="me-inst"><?php echo icv($inst_name); ?></div>
                        </div>
                    <?php else: ?>
                        <div class="header"><?php echo icv($inst_name); ?></div>
                    <?php endif; ?>

                    <div class="content">
                        <?php echo $idc_photo_box; ?>
                        <div class="info">
                            <strong class="idc-name"><?php echo icv($st['name_en']); ?></strong>
                            <div class="info-table">
                                <?php foreach ($idc_rows as $idc_row): ?>
                                    <div class="idc-row">
                                        <div class="idc-label"><?php echo icv($idc_row[0]); ?></div>
                                        <div class="idc-colon">:</div>
                                        <div class="idc-value"><?php echo icv($idc_row[1]); ?></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($g_tpl_style === 'executive_stripe' && (!empty($st['blood_group']) || $emg_phone !== '')): ?>
                                <div class="es-badge-row">
                                    <?php if (!empty($st['blood_group'])): ?><span class="es-callout">Blood: <?php echo icv($st['blood_group']); ?></span><?php endif; ?>
                                    <?php if ($emg_phone !== ''): ?><span class="es-callout es-emg">Emg: <?php echo icv($emg_phone); ?></span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($g_show_qr && $g_qr_side === 'Front'): ?>
                        <div class="idc-qr-wrap"><?php echo dt_qr_img($qr_payload, 44); ?></div>
                    <?php endif; ?>

                    <?php if ($g_tpl_style === 'royal_crest'): ?>
                        <div class="rc-sig-strip"><span class="rc-sig-rule">Principal / Authority</span></div>
                    <?php endif; ?>
                    <div class="bottom-bar"></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="idc-page-break"></div>
        <div class="no-print"><h6 class="text-muted mb-2 mt-3">Back Side (সব স্টুডেন্ট — একই ক্রমে, ফ্রন্টের সাথে মিলিয়ে ডাবল-সাইড প্রিন্ট করা যাবে)</h6></div>
        <div class="text-center idc-section">
            <?php foreach ($students as $st):
                $qr_payload = 'STU|' . ($st['student_id'] ?? '') . '|C:' . ($st['class_name'] ?? '') . '|S:' . ($st['session_name'] ?? '');
            ?>
                <div class="idcard idcard-back tpl-<?php echo icv($g_tpl_style); ?><?php echo $g_orientation === 'Portrait' ? ' idcard-portrait' : ''; ?><?php echo $g_sheet_mode === 'pvc_cr80_direct' ? ' pvc-direct' : ''; ?>" style="<?php echo $back_tpl ? "background-image:url('../" . icv($back_tpl['image_path']) . "');" : 'background:#f8fafc;'; ?>">
                    <div class="top-bar"></div>
                    <?php if ($logo_src !== ''): ?><img class="idc-watermark" src="<?php echo icv($logo_src); ?>" alt=""><?php endif; ?>
                    <div class="content">
                        <?php if ($g_back_part === 'parents'): ?>
                            <div class="info">
                                <?php if ($toggles['show_parent_photo'] && (!empty($st['father_photo_path']) || !empty($st['mother_photo_path']))): ?>
                                    <div class="parent-photo-row">
                                        <?php if (!empty($st['father_photo_path'])): ?><img class="parent-photo" src="../<?php echo icv($st['father_photo_path']); ?>" alt=""><?php endif; ?>
                                        <?php if (!empty($st['mother_photo_path'])): ?><img class="parent-photo" src="../<?php echo icv($st['mother_photo_path']); ?>" alt=""><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <?php
                                $idc_back_rows = [['Father', $st['father_name'] ?? '-']];
                                if ($toggles['show_parent_phone']) { $idc_back_rows[] = ['Phone', $st['father_phone'] ?? '-']; }
                                $idc_back_rows[] = ['Mother', $st['mother_name'] ?? '-'];
                                if ($toggles['show_parent_phone']) { $idc_back_rows[] = ['Phone', $st['mother_phone'] ?? '-']; }
                                if ($toggles['show_parent_phone'] && !empty($st['guardian_phone'])) { $idc_back_rows[] = ['Guardian', $st['guardian_phone']]; }
                                if (!empty($st['present_address'])) { $idc_back_rows[] = ['Address', $st['present_address']]; }
                                ?>
                                <div class="info-table">
                                    <?php foreach ($idc_back_rows as $idc_row): ?>
                                        <div class="idc-row">
                                            <div class="idc-label"><?php echo icv($idc_row[0]); ?></div>
                                            <div class="idc-colon">:</div>
                                            <div class="idc-value"><?php echo icv($idc_row[1]); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="info" style="text-align:center;">
                                <?php if ($g_establishment): ?><div>Established: <strong><?php echo $g_establishment; ?></strong></div><?php endif; ?>
                                <?php if ($g_validation_date): ?><div>Valid Until: <strong><?php echo $g_validation_date; ?></strong></div><?php endif; ?>
                                <div class="idb-sign">Authority Signature</div>
                            </div>
                        <?php endif; ?>

                        <div class="idc-back-footer">
                            <?php if ($logo_src !== ''): ?><img class="idc-bf-logo" src="<?php echo icv($logo_src); ?>" alt=""><br><?php endif; ?>
                            <div class="idc-lost-line">
                                <div class="idc-lost-title">In case of lost, please inform or return it to</div>
                                <div class="idc-lost-inst"><?php echo icv($inst_name); ?><?php if (!empty($idc_branch['city'])): ?>, <?php echo icv($idc_branch['city']); ?><?php endif; ?></div>
                                <?php if (!empty($idc_branch['address'])): ?>
                                    <div><?php echo icv($idc_branch['address']); ?><?php if (!empty($idc_branch['city'])): ?>, <?php echo icv($idc_branch['city']); ?><?php endif; ?><?php if (!empty($idc_branch['zip_code'])): ?>, <?php echo icv($idc_branch['zip_code']); ?><?php endif; ?></div>
                                <?php endif; ?>
                                <?php if (!empty($inst['phone_number'])): ?><div>Phone: <?php echo icv($inst['phone_number']); ?></div><?php endif; ?>
                                <?php if (!empty($inst['email'])): ?><div>Email: <?php echo icv($inst['email']); ?></div><?php endif; ?>
                                <?php if (!empty($inst['website'])): ?><div class="idc-web-link">Web: <?php echo icv($inst['website']); ?></div><?php endif; ?>
                            </div>
                            <?php echo erp_render_powered_by_block(['surface' => 'id_card', 'school_pref' => $school_pow, 'size' => 'micro', 'align' => 'center']); ?>
                        </div>
                    </div>
                    <?php if ($g_show_qr && $g_qr_side === 'Back'): ?>
                        <div class="idc-qr-wrap"><?php echo dt_qr_img($qr_payload, 44); ?></div>
                    <?php endif; ?>
                    <div class="bottom-bar"></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (($g_show_qr || $g_tpl_style === 'qr_attendance_card') && $students): ?>
        <?php echo dt_qr_script(); ?>
    <?php endif; ?>

<?php else: ?>
    <!-- ================= CONFIG VIEW ================= -->
    <div class="card-custom">
        <?php if ($idc_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($idc_msg); ?></div><?php endif; ?>
        <?php if ($idc_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($idc_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=print_student_id_card">
            <?php echo csrf_field(); ?>
            <div class="row">
                <div class="col-md-4">
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Session <span class="text-danger">*</span></label>
                        <div class="col-sm-8">
                            <select name="session_id" class="form-select" required>
                                <option value="">Select Session</option>
                                <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo icv($s['session_name']); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Section</label>
                        <div class="col-sm-8">
                            <select name="section_id" id="idcSectionSelect" class="form-select" disabled onchange="filterIdcStudents()">
                                <option value="">Select Class first</option>
                                <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" hidden><?php echo icv($sec['section_name']); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Establishment</label>
                        <div class="col-sm-8"><input type="text" name="establishment" class="form-control" placeholder="i.e : 1951" value="<?php echo icv($idc_settings['establishment'] ?? ''); ?>"></div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Class <span class="text-danger">*</span></label>
                        <div class="col-sm-8">
                            <select name="class_id" id="idcClassSelect" class="form-select" required onchange="filterIdcSections(); filterIdcShifts(); filterIdcStudents();">
                                <option value="">Select Class</option>
                                <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo icv($c['class_name']); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Student</label>
                        <div class="col-sm-8 position-relative">
                            <input type="hidden" name="student_id_row" id="idcStudentIdInput" value="">
                            <input type="text" id="idcStudentSearchInput" class="form-control" placeholder="সবাই (Bulk) — অথবা Name/ID/Roll লিখে একজনকে খুঁজুন" autocomplete="off" disabled>
                            <div id="idcStudentSuggestions" class="list-group shadow-sm" style="position:absolute; z-index:20; width:100%; max-height:220px; overflow-y:auto; display:none;"></div>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-5 col-form-label fw-bold text-end">Front Part</label>
                        <div class="col-sm-7 pt-2">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="front_part" value="general" checked>
                                <label class="form-check-label">General</label>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-5 col-form-label fw-bold text-end">Orientation</label>
                        <div class="col-sm-7 pt-2">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="orientation" value="Portrait" <?php echo ($idc_settings['orientation'] ?? 'Portrait') === 'Portrait' ? 'checked' : ''; ?>>
                                <label class="form-check-label">Portrait</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="orientation" value="Landscape" <?php echo ($idc_settings['orientation'] ?? 'Portrait') === 'Landscape' ? 'checked' : ''; ?>>
                                <label class="form-check-label">Landscape</label>
                            </div>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-5 col-form-label fw-bold text-end">QR Code</label>
                        <div class="col-sm-7 pt-2">
                            <div class="form-check form-switch d-inline-block me-3">
                                <input class="form-check-input" type="checkbox" name="show_qr" id="idcShowQr" <?php echo !empty($idc_settings['show_qr']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="idcShowQr">Show QR</label>
                            </div>
                            <select name="qr_side" class="form-select form-select-sm d-inline-block" style="width:auto;">
                                <option value="Front" <?php echo ($idc_settings['qr_side'] ?? 'Back') === 'Front' ? 'selected' : ''; ?>>QR বসবে সামনে</option>
                                <option value="Back" <?php echo ($idc_settings['qr_side'] ?? 'Back') === 'Back' ? 'selected' : ''; ?>>QR বসবে পেছনে</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Shift</label>
                        <div class="col-sm-8">
                            <select name="shift_id" id="idcShiftSelect" class="form-select" disabled onchange="filterIdcSections(); filterIdcStudents();">
                                <option value="">Select Class first</option>
                                <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>" data-classes="<?php echo icv(implode(',', $idc_class_shifts[$sh['id']] ?? [])); ?>" hidden><?php echo icv($sh['shift_name']); ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-4 col-form-label fw-bold text-end">Validation Date <span class="text-danger">*</span></label>
                        <div class="col-sm-8"><input type="date" name="validation_date" class="form-control" required></div>
                    </div>
                    <div class="row mb-3 align-items-center">
                        <label class="col-sm-5 col-form-label fw-bold text-end">Back Part</label>
                        <div class="col-sm-7 pt-2">
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="back_part" value="general" <?php echo ($idc_settings['back_part'] ?? 'general') === 'general' ? 'checked' : ''; ?>>
                                <label class="form-check-label">General</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="back_part" value="parents" <?php echo ($idc_settings['back_part'] ?? 'general') === 'parents' ? 'checked' : ''; ?>>
                                <label class="form-check-label">Parent's Info</label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row mt-2">
                <div class="col-md-4">
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_session" id="tSession" <?php echo !empty($idc_settings['show_session']) ? 'checked' : ''; ?>><label class="form-check-label" for="tSession">Show Session</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_class_section" id="tClassSec" <?php echo !empty($idc_settings['show_class_section']) ? 'checked' : ''; ?>><label class="form-check-label" for="tClassSec">Show Class &amp; Section</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_shift" id="tShift" <?php echo !empty($idc_settings['show_shift']) ? 'checked' : ''; ?>><label class="form-check-label" for="tShift">Show Shift</label></div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_group" id="tGroup" <?php echo !empty($idc_settings['show_group']) ? 'checked' : ''; ?>><label class="form-check-label" for="tGroup">Show Group</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_roll" id="tRoll" <?php echo !empty($idc_settings['show_roll']) ? 'checked' : ''; ?>><label class="form-check-label" for="tRoll">Show Roll No.</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_dob" id="tDob" <?php echo !empty($idc_settings['show_dob']) ? 'checked' : ''; ?>><label class="form-check-label" for="tDob">Date of Birth</label></div>
                </div>
                <div class="col-md-4">
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_blood" id="tBlood" <?php echo !empty($idc_settings['show_blood']) ? 'checked' : ''; ?>><label class="form-check-label" for="tBlood">Blood Group</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_parent_photo" id="tPPhoto" <?php echo !empty($idc_settings['show_parent_photo']) ? 'checked' : ''; ?>><label class="form-check-label" for="tPPhoto">Show Parent's Picture</label></div>
                    <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" name="show_parent_phone" id="tPPhone" <?php echo !empty($idc_settings['show_parent_phone']) ? 'checked' : ''; ?>><label class="form-check-label" for="tPPhone">Show parent's Phone</label></div>
                </div>
            </div>

            <div class="row mt-3 align-items-center">
                <label class="col-sm-2 col-form-label fw-bold">Built-in CR80 Design</label>
                <div class="col-sm-10">
                    <?php $cur_tpl_style = idc_normalize_style($idc_settings['template_style'] ?? 'general'); ?>
                    <div class="row g-2">
                        <?php foreach (idc_valid_templates() as $tpl_key => $tpl_label): ?>
                            <div class="col-6 col-md-4 col-lg-2">
                                <input type="radio" class="btn-check" name="template_style" id="idcTpl_<?php echo icv($tpl_key); ?>" value="<?php echo icv($tpl_key); ?>" <?php echo $cur_tpl_style === $tpl_key ? 'checked' : ''; ?>>
                                <label class="btn btn-outline-primary btn-sm w-100 h-100 d-flex align-items-center justify-content-center text-center" for="idcTpl_<?php echo icv($tpl_key); ?>"><?php echo icv($tpl_label); ?></label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="row mt-3 align-items-center">
                <label class="col-sm-2 col-form-label fw-bold">Custom Front Background</label>
                <div class="col-sm-10">
                    <div class="d-flex gap-3 flex-wrap align-items-center">
                        <label class="text-center">
                            <input type="radio" name="template_front_id" value="0" checked class="d-block mx-auto mb-1">
                            <div style="width:110px;height:70px;border:2px dashed #cbd5e1;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:11px;color:#64748b;">Built-in Design</div>
                            <div class="small text-muted">None (Built-in)</div>
                        </label>
                        <?php if ($front_templates): foreach ($front_templates as $t): ?>
                            <label class="text-center">
                                <input type="radio" name="template_front_id" value="<?php echo (int) $t['id']; ?>" class="d-block mx-auto mb-1">
                                <img src="../<?php echo icv($t['image_path']); ?>" style="width:110px;height:70px;object-fit:cover;border:2px solid #ddd;border-radius:6px;">
                                <div class="small text-muted"><?php echo icv($t['name']); ?></div>
                            </label>
                        <?php endforeach; endif; ?>
                    </div>
                </div>
            </div>

            <?php if ($back_templates): ?>
            <div class="row mt-3 align-items-center">
                <label class="col-sm-2 col-form-label fw-bold">Custom Back Background</label>
                <div class="col-sm-10">
                    <div class="d-flex gap-3 flex-wrap align-items-center">
                        <label class="text-center">
                            <input type="radio" name="template_back_id" value="0" checked class="d-block mx-auto mb-1">
                            <div style="width:110px;height:70px;border:2px dashed #cbd5e1;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:11px;color:#64748b;">Default Back</div>
                            <div class="small text-muted">Default</div>
                        </label>
                        <?php foreach ($back_templates as $t): ?>
                            <label class="text-center">
                                <input type="radio" name="template_back_id" value="<?php echo (int) $t['id']; ?>" class="d-block mx-auto mb-1">
                                <img src="../<?php echo icv($t['image_path']); ?>" style="width:110px;height:70px;object-fit:cover;border:2px solid #ddd;border-radius:6px;">
                                <div class="small text-muted"><?php echo icv($t['name']); ?></div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="row mt-3 align-items-center">
                <label class="col-sm-2 col-form-label fw-bold">Top / Bottom Color</label>
                <div class="col-sm-10 d-flex gap-4 align-items-center flex-wrap">
                    <label>Top: <input type="color" name="top_color" value="<?php echo icv($idc_settings['top_color'] ?? '#ef4444'); ?>"></label>
                    <label>Bottom: <input type="color" name="bottom_color" value="<?php echo icv($idc_settings['bottom_color'] ?? '#1e293b'); ?>"></label>
                    <div class="d-flex align-items-center gap-2">
                        <span class="small fw-bold">Print Sheet:</span>
                        <select name="print_sheet_mode" class="form-select form-select-sm" style="width:auto;">
                            <option value="a4_grid" <?php echo ($idc_settings['print_sheet_mode'] ?? 'a4_grid') === 'a4_grid' ? 'selected' : ''; ?>>A4 Grid Sheet (Cut-Out)</option>
                            <option value="pvc_cr80_direct" <?php echo ($idc_settings['print_sheet_mode'] ?? 'a4_grid') === 'pvc_cr80_direct' ? 'selected' : ''; ?>>Direct CR80 PVC Printer (1/Page)</option>
                        </select>
                    </div>
                    <?php
                    $idc_pow_can = erp_branding_can_school_toggle('id_card');
                    $idc_pow_eff = erp_branding_resolve_show('id_card', !isset($idc_settings['show_powered_by']) || !empty($idc_settings['show_powered_by']));
                    ?>
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" name="show_powered_by" id="idcShowPowered" <?php echo $idc_pow_eff ? 'checked' : ''; ?> <?php echo !$idc_pow_can ? 'disabled' : ''; ?>>
                        <label class="form-check-label small" for="idcShowPowered">Powered by TechTeam দেখাও<?php echo !$idc_pow_can ? ' (Locked)' : ''; ?></label>
                    </div>
                </div>
            </div>

            <hr>
            <div class="text-center">
                <button type="submit" name="generate_cards" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;">Submit</button>
            </div>
        </form>
    </div>

    <!-- ================= টেমপ্লেট আপলোড / ম্যানেজমেন্ট ================= -->
    <div class="card-custom mt-3">
        <h6 class="fw-bold mb-3"><i class="fa-solid fa-upload"></i> নতুন ID Card Template আপলোড করুন</h6>
        <form method="POST" action="index.php?page=print_student_id_card" enctype="multipart/form-data" class="row g-2 align-items-end">
            <?php echo csrf_field(); ?>
            <div class="col-md-3">
                <label class="form-label small">Template Name</label>
                <input type="text" name="template_name" class="form-control" required>
            </div>
            <div class="col-md-2">
                <label class="form-label small">Side</label>
                <select name="template_side" class="form-select">
                    <option value="front">Front</option>
                    <option value="back">Back</option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small">Template Image (jpg/png, max 2MB)</label>
                <input type="file" name="template_image" class="form-control" accept=".jpg,.jpeg,.png" required>
            </div>
            <?php if (perm_can_add($pdo, 'print_student_id_card')): ?>
            <div class="col-md-3">
                <button type="submit" name="upload_template" class="btn btn-success w-100">Upload Template</button>
            </div>
            <?php endif; ?>
        </form>

        <?php if ($front_templates || $back_templates): ?>
            <hr>
            <h6 class="fw-bold mb-2">বর্তমান টেমপ্লেট সমূহ</h6>
            <div class="d-flex gap-3 flex-wrap">
                <?php foreach (array_merge($front_templates, $back_templates) as $t): $csrf = htmlspecialchars(csrf_token()); ?>
                    <div class="text-center border rounded p-2" style="width:130px;">
                        <img src="../<?php echo icv($t['image_path']); ?>" style="width:110px;height:70px;object-fit:cover;border-radius:4px;">
                        <div class="small mt-1"><?php echo icv($t['name']); ?> <span class="badge bg-secondary"><?php echo icv($t['side']); ?></span></div>
                        <?php if (perm_can_delete($pdo, 'print_student_id_card')): ?>
                        <form method="POST" action="index.php?page=print_student_id_card" onsubmit="return confirm('মুছে ফেলবেন?');">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                            <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>">
                            <button type="submit" name="delete_template" class="btn btn-sm btn-outline-danger mt-1">Delete</button>
                        </form>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
        // student_id, name_en, roll_no, class_id, section_id, shift_id সহ Current সব স্টুডেন্টের হালকা লিস্ট —
        // Class/Section/Shift সিলেক্ট করলে এখান থেকেই client-side ফিল্টার হয়ে Student সার্চে দেখানো হবে,
        // কোনো পেজ-রিলোড লাগবে না।
        const idcAllStudents = <?php echo json_encode(array_map(function ($s) {
            return [
                'id' => (int) $s['id'], 'name' => $s['name_en'], 'sid' => $s['student_id'],
                'roll' => $s['roll_no'], 'class_id' => (int) $s['class_id'],
                'section_id' => (int) $s['section_id'], 'shift_id' => (int) $s['shift_id'],
            ];
        }, $idc_all_students), JSON_UNESCAPED_UNICODE); ?>;

        // Class সিলেক্ট না করা পর্যন্ত Section/Shift/Student — তিনটাই বন্ধ থাকবে,
        // যাতে ভুল ক্লাসের সেকশন/শিফট/স্টুডেন্ট দেখা না যায় ও একই নামের সেকশন বারবার না আসে
        function filterIdcSections() {
            const classId = document.getElementById('idcClassSelect').value;
            const shiftId = document.getElementById('idcShiftSelect').value;
            const select = document.getElementById('idcSectionSelect');
            select.disabled = !classId;
            let visibleCount = 0;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classOk = !!classId && opt.dataset.class === classId;
                const shiftOk = !shiftId || !opt.dataset.shift || opt.dataset.shift === '0' || opt.dataset.shift === shiftId;
                opt.hidden = !(classOk && shiftOk);
                if (!opt.hidden) visibleCount++;
            });
            select.options[0].textContent = classId ? 'Select Section' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) {
                select.value = '';
            }
        }

        function filterIdcShifts() {
            const classId = document.getElementById('idcClassSelect').value;
            const select = document.getElementById('idcShiftSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classes = (opt.dataset.classes || '').split(',').filter(Boolean);
                // এই Shift-টা যদি কোনো Section-এর সাথে এখনো লিংক করা না থাকে (data-classes ফাঁকা),
                // নিরাপদ থাকার জন্য সেটাকে সব Class-এর জন্যই দেখানো হবে — বাদ দেওয়া হবে না
                opt.hidden = !!classId && classes.length > 0 && !classes.includes(classId);
            });
            select.options[0].textContent = classId ? 'Select Shift' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) {
                select.value = '';
            }
        }

        function idcRenderStudentList(query) {
            const classId  = document.getElementById('idcClassSelect').value;
            const sectionId = document.getElementById('idcSectionSelect').value;
            const shiftId  = document.getElementById('idcShiftSelect').value;
            const box = document.getElementById('idcStudentSuggestions');
            const q = (query || '').trim().toLowerCase();

            if (!classId) { box.style.display = 'none'; box.innerHTML = ''; return; }

            const matches = idcAllStudents.filter(s =>
                String(s.class_id) === classId
                && (!sectionId || String(s.section_id) === sectionId)
                && (!shiftId || String(s.shift_id) === shiftId)
                && (
                    q === '' ||
                    (s.name || '').toLowerCase().includes(q)
                    || (s.sid || '').toLowerCase().includes(q)
                    || (s.roll || '').toLowerCase().includes(q)
                )
            ).slice(0, 100);

            if (matches.length === 0) {
                box.innerHTML = '<div class="list-group-item text-muted small">এই Class/Section-এ কোনো স্টুডেন্ট পাওয়া যায়নি</div>';
                box.style.display = 'block';
                return;
            }
            box.innerHTML = matches.map(s =>
                `<button type="button" class="list-group-item list-group-item-action small idc-suggest-item" data-id="${s.id}" data-label="${(s.name || '').replace(/"/g, '&quot;')} (${s.sid || ''})">
                    ${s.name} <span class="text-muted">— ID: ${s.sid || '-'}, Roll: ${s.roll || '-'}</span>
                 </button>`
            ).join('');
            box.style.display = 'block';
        }

        function filterIdcStudents() {
            const classId  = document.getElementById('idcClassSelect').value;
            const searchInput = document.getElementById('idcStudentSearchInput');
            searchInput.disabled = !classId;
            // Class/Section/Shift বদলালে আগের সিলেক্ট করা Student রিসেট হয়ে যাবে (Bulk-এ ফিরে যাবে)
            document.getElementById('idcStudentIdInput').value = '';
            searchInput.value = '';
            searchInput.placeholder = classId
                ? 'সবাই (Bulk) — নিচে Class/Section অনুযায়ী লিস্ট, অথবা Name/ID/Roll দিয়ে খুঁজুন'
                : 'আগে Class সিলেক্ট করুন';
            // Class সিলেক্ট করলেই ওই Class/Section-এর স্টুডেন্ট লিস্ট সাথে সাথে দেখাবে (সার্চ করা বাধ্যতামূলক না)
            idcRenderStudentList('');
        }

        document.getElementById('idcStudentSearchInput').addEventListener('input', function () {
            document.getElementById('idcStudentIdInput').value = ''; // নতুন করে টাইপ করলে আগের সিলেকশন ক্লিয়ার
            idcRenderStudentList(this.value);
        });

        document.getElementById('idcStudentSearchInput').addEventListener('focus', function () {
            if (!this.disabled) idcRenderStudentList(this.value);
        });

        document.getElementById('idcStudentSuggestions').addEventListener('click', function (e) {
            const item = e.target.closest('.idc-suggest-item');
            if (!item) return;
            document.getElementById('idcStudentIdInput').value = item.dataset.id;
            document.getElementById('idcStudentSearchInput').value = item.dataset.label;
            this.style.display = 'none';
        });

        document.addEventListener('click', function (e) {
            const box = document.getElementById('idcStudentSuggestions');
            if (!e.target.closest('#idcStudentSearchInput') && !e.target.closest('#idcStudentSuggestions')) {
                box.style.display = 'none';
            }
        });

        filterIdcSections();
        filterIdcShifts();
        filterIdcStudents();
    </script>
<?php endif; ?>
