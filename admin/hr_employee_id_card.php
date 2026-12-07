<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'hr_employee_id_card')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/hr_employee_id_card.php - Human Resource > Employees ID Card
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

function idc_esc($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

function emp_idc_valid_templates(): array
{
    return [
        'general'                => 'Classic Wave (Default)',
        'modern_lanyard'         => 'Modern Lanyard (Curved Gradient & Pill)',
        'executive_stripe'       => 'Executive Stripe (Bold Accent & Emergency)',
        'royal_crest'            => 'Royal Crest (Gold Trim & Watermark)',
        'minimal_tech'           => 'Minimal Tech (High-Contrast & QR)',
        'cambridge_campus_badge' => 'Cambridge Smart Badge (Chip + Lanyard)',
        'madrasah_emerald_crest' => 'Madrasah Emerald Crest (Islamic Arch)',
    ];
}

function emp_idc_normalize_style(?string $style): string
{
    $s = trim((string) ($style ?? 'general'));
    if ($s === 'classic_wave') { $s = 'general'; }
    return array_key_exists($s, emp_idc_valid_templates()) ? $s : 'general';
}

// -----------------------------------------------------------
// Dedicated employee_id_card_settings table (isolated from student id_card_settings)
// + safe column self-healing & one-time migration of legacy custom template paths
// -----------------------------------------------------------
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS employee_id_card_settings (
        id INT PRIMARY KEY DEFAULT 1,
        show_logo TINYINT(1) NOT NULL DEFAULT 1,
        logo_position ENUM('Left','Right') NOT NULL DEFAULT 'Right',
        show_photo TINYINT(1) NOT NULL DEFAULT 1,
        show_qr TINYINT(1) NOT NULL DEFAULT 0,
        qr_side ENUM('Front','Back') NOT NULL DEFAULT 'Back',
        show_school_name_front TINYINT(1) NOT NULL DEFAULT 1,
        show_school_name_back TINYINT(1) NOT NULL DEFAULT 1,
        front_template_path VARCHAR(255) NULL,
        back_template_path VARCHAR(255) NULL,
        accent_color VARCHAR(10) NOT NULL DEFAULT '#1e3a8a',
        signature_label VARCHAR(100) NOT NULL DEFAULT 'Signature of Headmaster',
        orientation VARCHAR(15) NOT NULL DEFAULT 'Portrait',
        template_style VARCHAR(30) NOT NULL DEFAULT 'general',
        show_powered_by TINYINT(1) NOT NULL DEFAULT 1,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$emp_idc_cols = [
    'show_logo'              => 'TINYINT(1) NOT NULL DEFAULT 1',
    'logo_position'          => "ENUM('Left','Right') NOT NULL DEFAULT 'Right'",
    'show_photo'             => 'TINYINT(1) NOT NULL DEFAULT 1',
    'show_qr'                => 'TINYINT(1) NOT NULL DEFAULT 0',
    'qr_side'                => "ENUM('Front','Back') NOT NULL DEFAULT 'Back'",
    'show_school_name_front' => 'TINYINT(1) NOT NULL DEFAULT 1',
    'show_school_name_back'  => 'TINYINT(1) NOT NULL DEFAULT 1',
    'front_template_path'    => 'VARCHAR(255) NULL',
    'back_template_path'     => 'VARCHAR(255) NULL',
    'accent_color'           => "VARCHAR(10) NOT NULL DEFAULT '#1e3a8a'",
    'signature_label'        => "VARCHAR(100) NOT NULL DEFAULT 'Signature of Headmaster'",
    'orientation'            => "VARCHAR(15) NOT NULL DEFAULT 'Portrait'",
    'template_style'         => "VARCHAR(30) NOT NULL DEFAULT 'general'",
    'print_sheet_mode'       => "VARCHAR(20) NOT NULL DEFAULT 'a4_grid'",
    'show_powered_by'        => 'TINYINT(1) NOT NULL DEFAULT 1',
];
foreach ($emp_idc_cols as $col => $def) {
    try {
        $has = $pdo->query("SHOW COLUMNS FROM employee_id_card_settings LIKE '{$col}'")->fetch();
        if (!$has) {
            $pdo->exec("ALTER TABLE employee_id_card_settings ADD COLUMN `{$col}` {$def}");
        }
    } catch (Throwable $e) {}
}

if ((int) $pdo->query("SELECT COUNT(*) FROM employee_id_card_settings")->fetchColumn() === 0) {
    $pdo->exec("INSERT INTO employee_id_card_settings (id) VALUES (1)");
    // Migrate existing front_template_path / back_template_path from legacy id_card_settings if present
    try {
        $has_legacy_tbl = $pdo->query("SHOW TABLES LIKE 'id_card_settings'")->fetch();
        if ($has_legacy_tbl) {
            $legacy_cols = $pdo->query("SHOW COLUMNS FROM id_card_settings")->fetchAll(PDO::FETCH_COLUMN);
            $copy_cols = array_values(array_intersect(
                ['show_logo', 'logo_position', 'show_photo', 'show_school_name_front', 'show_school_name_back', 'front_template_path', 'back_template_path', 'accent_color', 'signature_label'],
                $legacy_cols
            ));
            if (!empty($copy_cols)) {
                $leg_row = $pdo->query("SELECT " . implode(', ', $copy_cols) . " FROM id_card_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
                if ($leg_row) {
                    $sets = [];
                    $vals = [];
                    foreach ($copy_cols as $cc) {
                        if ($leg_row[$cc] !== null) {
                            $sets[] = "`{$cc}` = ?";
                            $vals[] = $leg_row[$cc];
                        }
                    }
                    if (!empty($sets)) {
                        $pdo->prepare("UPDATE employee_id_card_settings SET " . implode(', ', $sets) . " WHERE id = 1")->execute($vals);
                    }
                }
            }
        }
    } catch (Throwable $e) {}
}

$idc_msg = $_SESSION['idc_msg'] ?? '';
$idc_err = $_SESSION['idc_err'] ?? '';
unset($_SESSION['idc_msg'], $_SESSION['idc_err']);

// -----------------------------------------------------------
// টেমপ্লেট ইমেজ আপলোড হেল্পার
// -----------------------------------------------------------
function idc_handle_template_upload(string $field): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) { return ['ok' => false, 'path' => null, 'error' => 'ছবি আপলোডে সমস্যা হয়েছে।']; }
    if ($file['size'] > 1024 * 1024) { return ['ok' => false, 'path' => null, 'error' => 'ছবির সাইজ সর্বোচ্চ 1 MB হতে হবে।']; }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $allowed = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    if (!isset($allowed[$ext])) { return ['ok' => false, 'path' => null, 'error' => 'শুধু jpg/png ব্যবহার করুন।']; }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    if ($mime !== $allowed[$ext]) { return ['ok' => false, 'path' => null, 'error' => 'ছবির কনটেন্ট এক্সটেনশনের সাথে মিলছে না।']; }
    $dir = tenant_upload_abs(__DIR__ . '/..', 'id_card_templates');
    if (!is_dir($dir)) { mkdir($dir, 0755, true); }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . $name)) { return ['ok' => false, 'path' => null, 'error' => 'ছবি সেভ করা যায়নি।']; }
    return ['ok' => true, 'path' => tenant_upload_rel('id_card_templates') . '/' . $name, 'error' => null];
}

// -----------------------------------------------------------
// Settings সেভ হ্যান্ডলার
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_id_card_settings'])) {
    if (!perm_can_edit($pdo, 'hr_employee_id_card') && !perm_can_add($pdo, 'hr_employee_id_card')) {
        $_SESSION['idc_err'] = 'আপনার Employee ID Card সেটিংস পরিবর্তনের অনুমতি নেই।';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['idc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $front = idc_handle_template_upload('front_template');
        $back  = idc_handle_template_upload('back_template');
        if (!$front['ok'] || !$back['ok']) {
            $_SESSION['idc_err'] = $front['error'] ?: $back['error'];
        } else {
            $cur_row = $pdo->query("SELECT * FROM employee_id_card_settings WHERE id = 1")->fetch() ?: [];
            $accent = trim((string) ($_POST['accent_color'] ?? '#1e3a8a'));
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $accent)) { $accent = '#1e3a8a'; }
            $sig_label = trim((string) ($_POST['signature_label'] ?? 'Signature of Headmaster'));
            if ($sig_label === '') { $sig_label = 'Signature of Headmaster'; }
            $show_pow = erp_branding_can_school_toggle('id_card')
                ? (isset($_POST['show_powered_by']) ? 1 : 0)
                : (int) ($cur_row['show_powered_by'] ?? 1);

            $set = [
                'show_logo'              => isset($_POST['show_logo']) ? 1 : 0,
                'logo_position'          => ($_POST['logo_position'] ?? 'Right') === 'Left' ? 'Left' : 'Right',
                'show_photo'             => isset($_POST['show_photo']) ? 1 : 0,
                'show_qr'                => isset($_POST['show_qr']) ? 1 : 0,
                'qr_side'                => ($_POST['qr_side'] ?? 'Back') === 'Front' ? 'Front' : 'Back',
                'show_school_name_front' => isset($_POST['show_school_name_front']) ? 1 : 0,
                'show_school_name_back'  => isset($_POST['show_school_name_back']) ? 1 : 0,
                'accent_color'           => $accent,
                'signature_label'        => substr($sig_label, 0, 100),
                'orientation'            => ($_POST['orientation'] ?? 'Portrait') === 'Landscape' ? 'Landscape' : 'Portrait',
                'template_style'         => emp_idc_normalize_style($_POST['template_style'] ?? 'general'),
                'print_sheet_mode'       => ($_POST['print_sheet_mode'] ?? 'a4_grid') === 'pvc_cr80_direct' ? 'pvc_cr80_direct' : 'a4_grid',
                'show_powered_by'        => $show_pow,
            ];
            if ($front['path']) { $set['front_template_path'] = $front['path']; }
            if ($back['path'])  { $set['back_template_path'] = $back['path']; }
            if (isset($_POST['remove_front_template'])) { $set['front_template_path'] = null; }
            if (isset($_POST['remove_back_template']))  { $set['back_template_path'] = null; }

            $set_sql = implode(', ', array_map(fn($k) => "`{$k}` = ?", array_keys($set)));
            $pdo->prepare("UPDATE employee_id_card_settings SET {$set_sql} WHERE id = 1")->execute(array_values($set));
            $_SESSION['idc_msg'] = 'Employee ID Card Settings সেভ করা হয়েছে।';
            sec_log_activity($pdo, 'HR', 'Update', 'Employee ID Card Settings আপডেট করা হয়েছে');
        }
    }
    header('Location: index.php?page=hr_employee_id_card&tab=settings');
    exit();
}

$settings = $pdo->query("SELECT * FROM employee_id_card_settings WHERE id = 1")->fetch() ?: [];

// -----------------------------------------------------------
// Search ফিল্টার
// -----------------------------------------------------------
require_once __DIR__ . '/../config/class_scope_filter.php';
$employee_form_types = csf_hr_role_types();

$f_type  = trim($_GET['f_type'] ?? ($_GET['f_role_type'] ?? 'ALL'));
if ($f_type !== 'ALL' && !in_array($f_type, $employee_form_types, true)) {
    $f_type = 'ALL';
}
$f_shift = (int) ($_GET['f_shift'] ?? 0);
$f_emp   = (int) ($_GET['f_emp'] ?? 0);
$searched = isset($_GET['search']);

$eff_style = isset($_GET['f_tpl']) && $_GET['f_tpl'] !== ''
    ? emp_idc_normalize_style($_GET['f_tpl'])
    : emp_idc_normalize_style($settings['template_style'] ?? 'general');
$eff_orientation = isset($_GET['f_ori']) && in_array($_GET['f_ori'], ['Portrait', 'Landscape'], true)
    ? $_GET['f_ori']
    : (($settings['orientation'] ?? 'Portrait') === 'Landscape' ? 'Landscape' : 'Portrait');
$eff_sheet_mode = isset($_GET['f_sheet']) && in_array($_GET['f_sheet'], ['a4_grid', 'pvc_cr80_direct'], true)
    ? $_GET['f_sheet']
    : (($settings['print_sheet_mode'] ?? 'a4_grid') === 'pvc_cr80_direct' ? 'pvc_cr80_direct' : 'a4_grid');
$emp_page_css = dt_page_print_css(
    $eff_sheet_mode === 'pvc_cr80_direct' ? ($eff_orientation === 'Portrait' ? 'CR80_PORTRAIT' : 'CR80_LANDSCAPE') : 'A4',
    $eff_sheet_mode === 'pvc_cr80_direct' ? strtolower($eff_orientation) : 'portrait',
    $eff_sheet_mode === 'pvc_cr80_direct' ? 'none' : 'narrow'
);

$hr_opts = csf_hr_options_for_role($pdo, $f_type === 'ALL' ? '' : $f_type);
$shifts  = $hr_opts['shifts'];
if ($f_type !== 'ALL' && $f_shift > 0 && !in_array($f_shift, array_map('intval', array_column($shifts, 'id')), true)) {
    $f_shift = 0;
}

$emp_where = ["e.is_current = 1", "e.status = 'Active'"];
$emp_params = [];
if ($f_type !== 'ALL') { $emp_where[] = 'e.type = ?'; $emp_params[] = $f_type; }
if ($f_shift > 0) { $emp_where[] = 'e.shift_id = ?'; $emp_params[] = $f_shift; }
branch_apply_filter($emp_where, $emp_params, 'e.branch_id');
$emp_list_stmt = $pdo->prepare("SELECT id, name, employee_id, type, shift_id FROM employees e WHERE " . implode(' AND ', $emp_where) . " ORDER BY e.name ASC");
$emp_list_stmt->execute($emp_params);
$employee_options = $emp_list_stmt->fetchAll();

if ($f_emp > 0 && !in_array($f_emp, array_map('intval', array_column($employee_options, 'id')), true)) {
    $f_emp = 0;
}

$cards = [];
if ($searched) {
    $where = $emp_where;
    $params = $emp_params;
    if ($f_emp > 0) { $where[] = 'e.id = ?'; $params[] = $f_emp; }

    $sql = "SELECT e.*, dg.title AS designation_title
            FROM employees e LEFT JOIN designations dg ON dg.id = e.designation_id
            WHERE " . implode(' AND ', $where) . " ORDER BY e.name ASC LIMIT 60";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $cards = $stmt->fetchAll();
}

$emp_bid = branch_current_id();
if ($emp_bid !== null) {
    $bst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bst->execute([$emp_bid]);
    $branch = $bst->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$institute = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch() ?: [];
$inst_name = (string) ($institute['institute_name'] ?? '');
$logo_src = dt_logo_src($institute['logo_path'] ?? '', '../');
$accent = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($settings['accent_color'] ?? '')) ? $settings['accent_color'] : '#1e3a8a';
$school_pow = !isset($settings['show_powered_by']) || !empty($settings['show_powered_by']);
$show_powered = erp_branding_resolve_show('id_card', $school_pow);
$can_edit_settings = perm_can_edit($pdo, 'hr_employee_id_card') || perm_can_add($pdo, 'hr_employee_id_card');
?>
<style>
    .idc-pair { display: inline-flex; flex-wrap: wrap; gap: 3mm; vertical-align: top; margin: 0 4mm 6mm 0; page-break-inside: avoid; }
    .idc-card {
        width: 85.6mm; height: 54mm; border: 0.4pt solid #cbd5e1; border-radius: 3mm;
        overflow: hidden; background: #fff; font-size: 7pt; position: relative;
        display: flex; flex-direction: column; box-sizing: border-box;
        font-family: 'Segoe UI', Arial, sans-serif; box-shadow: 0 2px 8px rgba(15,23,42,0.14);
        background-size: cover; background-position: center; text-align: left;
    }
    .idc-card.idc-portrait { width: 54mm; height: 85.6mm; }

    .emp-wm {
        position: absolute; top: 52%; left: 50%; transform: translate(-50%, -50%);
        width: 58%; max-height: 58%; object-fit: contain; opacity: 0.08; z-index: 0; pointer-events: none;
    }
    .idc-card-front-header { text-align: center; padding: 1.5mm 2.5mm 0.5mm; position: relative; z-index: 2; }
    .idc-card-front-header .idc-title { color: <?php echo idc_esc($accent); ?>; font-weight: 800; text-decoration: underline; font-size: 7.8pt; letter-spacing: 0.3px; }
    .idc-photo-logo-row { display: flex; justify-content: space-between; align-items: center; padding: 1mm 2.8mm; position: relative; z-index: 2; gap: 2mm; }
    .idc-card.idc-portrait .idc-photo-logo-row { justify-content: center; flex-direction: column; align-items: center; padding: 1.2mm 2.5mm; }
    .idc-photo { width: 16mm; height: 19mm; object-fit: cover; border: 1.2pt solid #fff; box-shadow: 0 1px 3px rgba(0,0,0,0.2); border-radius: 1.5mm; background: #e2e8f0; flex-shrink: 0; }
    .idc-logo { width: 11mm; height: 11mm; object-fit: contain; flex-shrink: 0; }
    .idc-card.idc-portrait .idc-logo { width: 9mm; height: 9mm; }

    .idc-body-wrap { padding: 0.5mm 2.8mm; flex: 1; min-height: 0; position: relative; z-index: 2; }
    .idc-card:not(.idc-portrait) .idc-front-grid { display: flex; gap: 2.5mm; padding: 1.2mm 2.8mm; align-items: flex-start; flex: 1; min-height: 0; position: relative; z-index: 2; }
    .idc-name { color: <?php echo idc_esc($accent); ?>; font-weight: 800; font-size: 8.4pt; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .idc-card.idc-portrait .idc-name { text-align: center; }
    .idc-desig { font-size: 6.7pt; font-weight: 600; color: #475569; margin-bottom: 0.8mm; }
    .idc-card.idc-portrait .idc-desig { text-align: center; }
    .idc-info { font-size: 6.6pt; line-height: 1.32; color: #1e293b; }
    .idc-banner { background-color: <?php echo idc_esc($accent); ?>; color: #fff; text-align: center; font-weight: 700; padding: 0.8mm 2mm; font-size: 6.8pt; line-height: 1.15; position: relative; z-index: 2; }
    .idc-sig-wrap { margin-top: auto; position: relative; z-index: 2; }
    .idc-sig-space { height: 4.8mm; }
    .idc-sig { text-align: center; padding: 0.7mm 2mm; font-size: 6pt; border-top: 0.4pt solid #94a3b8; color: #334155; font-weight: 600; position: relative; z-index: 2; }

    /* Design 2: Modern Lanyard */
    .idc-card.tpl-modern_lanyard .ml-hero {
        background: linear-gradient(135deg, <?php echo idc_esc($accent); ?>, #0f172a);
        color: #fff; padding: 1.6mm 2.5mm 2.2mm; text-align: center; position: relative; z-index: 2;
        border-bottom-left-radius: 50% 2.5mm; border-bottom-right-radius: 50% 2.5mm;
    }
    .idc-card.tpl-modern_lanyard .ml-inst { font-size: 7.2pt; font-weight: 800; line-height: 1.15; }
    .idc-card.tpl-modern_lanyard .ml-pill { display: inline-block; background: rgba(255,255,255,0.22); border: 0.4pt solid rgba(255,255,255,0.5); border-radius: 99px; font-size: 5.6pt; font-weight: 700; padding: 0.3mm 2.2mm; margin-top: 0.5mm; text-transform: uppercase; letter-spacing: 0.4px; }
    .idc-card.tpl-modern_lanyard .idc-photo { border-radius: 50%; width: 16.5mm; height: 16.5mm; border: 1.8pt solid <?php echo idc_esc($accent); ?>; }

    /* Design 3: Executive Stripe */
    .idc-card.tpl-executive_stripe::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 3mm; background: <?php echo idc_esc($accent); ?>; z-index: 2; }
    .idc-card.tpl-executive_stripe .idc-card-front-header,
    .idc-card.tpl-executive_stripe .idc-photo-logo-row,
    .idc-card.tpl-executive_stripe .idc-front-grid,
    .idc-card.tpl-executive_stripe .idc-body-wrap { padding-left: 4.6mm; }
    .es-callout-row { display: flex; flex-wrap: wrap; gap: 1mm; margin-top: 0.8mm; }
    .idc-card.idc-portrait .es-callout-row { justify-content: center; }
    .es-tag { font-size: 5.8pt; font-weight: 700; padding: 0.3mm 1.5mm; border-radius: 1mm; background: #fee2e2; color: #991b1b; border: 0.4pt solid #fca5a5; }
    .es-tag.es-emg { background: #fef3c7; color: #92400e; border-color: #fcd34d; }

    /* Design 4: Royal Crest */
    .idc-card.tpl-royal_crest { border: 1.2pt solid #b45309; background: linear-gradient(180deg, #fffdf5 0%, #ffffff 100%); }
    .idc-card.tpl-royal_crest .rc-top-strip { height: 1.5mm; background: linear-gradient(90deg, #b45309, #eab308, #b45309); flex-shrink: 0; position: relative; z-index: 2; }
    .idc-card.tpl-royal_crest .rc-head { display: flex; align-items: center; justify-content: center; gap: 1.5mm; padding: 1.2mm 2.5mm; border-bottom: 0.6pt solid #eab308; color: #78350f; font-weight: 800; font-size: 7.4pt; position: relative; z-index: 2; }
    .idc-card.tpl-royal_crest .rc-head img { height: 4.5mm; width: auto; }
    .idc-card.tpl-royal_crest .idc-sig { border-top: 0.4pt dashed #d97706; color: #78350f; background: #fefce8; }

    /* Design 5: Minimal Tech */
    .idc-card.tpl-minimal_tech { border: 1pt solid #0f172a; }
    .idc-card.tpl-minimal_tech .mt-head { background: #0f172a; color: #f8fafc; padding: 1.4mm 2.5mm; display: flex; justify-content: space-between; align-items: center; font-weight: 800; font-size: 7.2pt; position: relative; z-index: 2; }
    .idc-card.tpl-minimal_tech .mt-badge { background: <?php echo idc_esc($accent); ?>; color: #fff; font-size: 5.8pt; padding: 0.3mm 1.6mm; border-radius: 1mm; }

    /* Design 6: Cambridge Smart Badge */
    .idc-card.tpl-cambridge_campus_badge { border: 0.8pt solid #1e293b; background: linear-gradient(160deg, #f8fafc 0%, #eff6ff 100%); }
    .idc-card.tpl-cambridge_campus_badge .cb-head {
        background: linear-gradient(90deg, #0f172a 0%, <?php echo idc_esc($accent); ?> 100%);
        color: #fff; padding: 2.2mm 2.6mm 1.5mm; display: flex; align-items: center; justify-content: space-between; gap: 1.5mm; position: relative; z-index: 2;
    }
    .idc-card.tpl-cambridge_campus_badge .cb-slot {
        position: absolute; top: 0.7mm; left: 50%; transform: translateX(-50%);
        width: 8mm; height: 1.1mm; border-radius: 99px; background: rgba(255,255,255,0.85); border: 0.3pt solid #475569;
    }
    .idc-card.tpl-cambridge_campus_badge .cb-chip {
        position: absolute; bottom: 2.6mm; left: 2.6mm; width: 6mm; height: 4.3mm; border-radius: 0.9mm;
        background: linear-gradient(135deg, #fde68a, #d97706); border: 0.4pt solid #92400e; z-index: 2; opacity: 0.88;
    }
    .idc-card.tpl-cambridge_campus_badge .idc-photo { border: 1.5pt solid <?php echo idc_esc($accent); ?>; border-radius: 2mm; }
    .idc-card.tpl-cambridge_campus_badge .idc-sig { background: #0f172a; color: #f8fafc; border-top: none; }

    /* Design 7: Madrasah Emerald Crest */
    .idc-card.tpl-madrasah_emerald_crest { border: 1pt solid #065f46; background: linear-gradient(180deg, #ecfdf5 0%, #ffffff 55%, #f0fdf4 100%); }
    .idc-card.tpl-madrasah_emerald_crest .me-head {
        background: linear-gradient(135deg, #064e3b 0%, #047857 100%);
        color: #fff; text-align: center; padding: 1.2mm 2.2mm 1.6mm;
        border-bottom: 1pt solid #d97706; position: relative; z-index: 2;
        border-bottom-left-radius: 45% 2mm; border-bottom-right-radius: 45% 2mm;
    }
    .idc-card.tpl-madrasah_emerald_crest .me-bismillah { font-size: 5.5pt; color: #fde68a; letter-spacing: 0.2px; line-height: 1.1; }
    .idc-card.tpl-madrasah_emerald_crest .me-inst { font-size: 7.1pt; font-weight: 800; line-height: 1.15; margin-top: 0.2mm; }
    .idc-card.tpl-madrasah_emerald_crest .idc-photo { border: 1.4pt solid #059669; border-radius: 1.8mm; }
    .idc-card.tpl-madrasah_emerald_crest .idc-sig { border-top: 0.5pt solid #d97706; color: #064e3b; background: #ecfdf5; }

    /* Back Side */
    .idc-back { padding: 2mm 2.8mm; text-align: center; font-size: 6.4pt; line-height: 1.3; flex: 1; display: flex; flex-direction: column; position: relative; z-index: 2; }
    .idc-back .idc-underline { text-decoration: underline; font-weight: 700; color: #0f172a; }
    .idc-back-logo { width: 8mm; height: 8mm; object-fit: contain; margin: 1mm auto; display: block; }
    .idc-qr-wrap { position: absolute; bottom: 2mm; right: 2mm; z-index: 3; background: #fff; border-radius: 1mm; line-height: 0; }
    body.emp-idc-grayscale .idc-card { filter: grayscale(100%) contrast(1.08); }

    @media print {
        .no-print { display: none !important; }
        .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; padding: 0 !important; }
        body { background: #fff !important; margin: 0 !important; }
        <?php echo $emp_page_css; ?>
        .idc-pair { page-break-inside: avoid; margin: 2mm !important; }
        .idc-pair.pvc-direct-pair { display: block !important; margin: 0 !important; page-break-inside: auto !important; }
        .idc-card { box-shadow: none !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .idc-card.pvc-direct { page-break-after: always; break-after: page; margin: 0 !important; border: none !important; border-radius: 0 !important; }
    }
</style>

<!-- ============ Tab Buttons (no page reload, pure JS toggle) ============ -->
<?php $active_tab = ($_GET['tab'] ?? 'idcard') === 'settings' ? 'settings' : 'idcard'; ?>
<div class="d-flex gap-2 mb-3 no-print">
    <button type="button" id="tabBtnSettings" class="btn fw-bold px-4" onclick="showTab('settings')">
        <i class="fa-solid fa-gear"></i> Settings
    </button>
    <button type="button" id="tabBtnIdCard" class="btn fw-bold px-4" onclick="showTab('idcard')">
        <i class="fa-solid fa-id-card"></i> ID Card
    </button>
</div>

<!-- ============ Settings Panel ============ -->
<div class="card-custom no-print" id="settingsPanel" style="display:none;">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold text-dark m-0"><i class="fa-solid fa-gear"></i> Employee ID Card Settings (CR80: 85.6mm &times; 54mm)</h6>
    </div>
    <?php if ($idc_msg): ?><div class="alert alert-success py-2"><?php echo idc_esc($idc_msg); ?></div><?php endif; ?>
    <?php if ($idc_err): ?><div class="alert alert-danger py-2"><?php echo idc_esc($idc_err); ?></div><?php endif; ?>

    <form method="POST" action="index.php?page=hr_employee_id_card" enctype="multipart/form-data">
        <?php echo csrf_field(); ?>
        <div class="row g-3">
            <div class="col-md-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_logo" id="showLogo" <?php echo !empty($settings['show_logo']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="showLogo">Show Logo</label>
                </div>
                <select name="logo_position" class="form-select form-select-sm mt-1">
                    <option value="Left" <?php echo ($settings['logo_position'] ?? 'Right') === 'Left' ? 'selected' : ''; ?>>Logo বসবে বামে</option>
                    <option value="Right" <?php echo ($settings['logo_position'] ?? 'Right') === 'Right' ? 'selected' : ''; ?>>Logo বসবে ডানে</option>
                </select>
            </div>
            <div class="col-md-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_photo" id="showPhoto" <?php echo !empty($settings['show_photo']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="showPhoto">Show Employee Photo</label>
                </div>
                <small class="text-muted">ছবি সবসময় বামে (স্ট্যান্ডার্ড ID card লেআউট)</small>
            </div>
            <div class="col-md-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_qr" id="showQr" <?php echo !empty($settings['show_qr']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="showQr">Show QR Code</label>
                </div>
                <select name="qr_side" class="form-select form-select-sm mt-1">
                    <option value="Front" <?php echo ($settings['qr_side'] ?? 'Back') === 'Front' ? 'selected' : ''; ?>>QR বসবে সামনে</option>
                    <option value="Back" <?php echo ($settings['qr_side'] ?? 'Back') === 'Back' ? 'selected' : ''; ?>>QR বসবে পেছনে</option>
                </select>
            </div>

            <div class="col-md-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_school_name_front" id="ssnf" <?php echo !empty($settings['show_school_name_front']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="ssnf">সামনে স্কুলের নাম দেখাও (ব্যানারে)</label>
                </div>
            </div>
            <div class="col-md-4">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_school_name_back" id="ssnb" <?php echo !empty($settings['show_school_name_back']) ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="ssnb">পেছনে স্কুলের নাম দেখাও</label>
                </div>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Card Accent Color</label>
                <input type="color" name="accent_color" class="form-control form-control-color" value="<?php echo idc_esc($accent); ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Orientation</label>
                <select name="orientation" class="form-select">
                    <option value="Portrait" <?php echo ($settings['orientation'] ?? 'Portrait') === 'Portrait' ? 'selected' : ''; ?>>Portrait (54mm &times; 85.6mm)</option>
                    <option value="Landscape" <?php echo ($settings['orientation'] ?? 'Portrait') === 'Landscape' ? 'selected' : ''; ?>>Landscape (85.6mm &times; 54mm)</option>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Built-in CR80 Design</label>
                <select name="template_style" class="form-select">
                    <?php $cur_emp_tpl = emp_idc_normalize_style($settings['template_style'] ?? 'general'); ?>
                    <?php foreach (emp_idc_valid_templates() as $k => $lbl): ?>
                        <option value="<?php echo idc_esc($k); ?>" <?php echo $cur_emp_tpl === $k ? 'selected' : ''; ?>><?php echo idc_esc($lbl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Signature Label</label>
                <input type="text" name="signature_label" class="form-control" value="<?php echo idc_esc($settings['signature_label'] ?? 'Signature of Headmaster'); ?>">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Print Sheet Mode</label>
                <select name="print_sheet_mode" class="form-select">
                    <option value="a4_grid" <?php echo ($settings['print_sheet_mode'] ?? 'a4_grid') === 'a4_grid' ? 'selected' : ''; ?>>A4 Grid Sheet (Cut-Out)</option>
                    <option value="pvc_cr80_direct" <?php echo ($settings['print_sheet_mode'] ?? 'a4_grid') === 'pvc_cr80_direct' ? 'selected' : ''; ?>>Direct CR80 PVC Printer (1/Page)</option>
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-bold mb-1">Front Template (কাস্টম ব্যাকগ্রাউন্ড, ঐচ্ছিক)</label>
                <input type="file" name="front_template" class="form-control" accept=".jpg,.jpeg,.png">
                <?php if (!empty($settings['front_template_path'])): ?>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="remove_front_template" id="rmFront">
                        <label class="form-check-label small" for="rmFront">বর্তমান Front Template সরিয়ে দাও (<a href="../<?php echo idc_esc($settings['front_template_path']); ?>" target="_blank">দেখুন</a>)</label>
                    </div>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold mb-1">Back Template (কাস্টম ব্যাকগ্রাউন্ড, ঐচ্ছিক)</label>
                <input type="file" name="back_template" class="form-control" accept=".jpg,.jpeg,.png">
                <?php if (!empty($settings['back_template_path'])): ?>
                    <div class="form-check mt-1">
                        <input class="form-check-input" type="checkbox" name="remove_back_template" id="rmBack">
                        <label class="form-check-label small" for="rmBack">বর্তমান Back Template সরিয়ে দাও (<a href="../<?php echo idc_esc($settings['back_template_path']); ?>" target="_blank">দেখুন</a>)</label>
                    </div>
                <?php endif; ?>
            </div>

            <?php $emp_pow_can = erp_branding_can_school_toggle('id_card'); ?>
            <div class="col-12">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="show_powered_by" id="empShowPowered" <?php echo $show_powered ? 'checked' : ''; ?> <?php echo !$emp_pow_can ? 'disabled' : ''; ?>>
                    <label class="form-check-label small" for="empShowPowered">Powered by TechTeam দেখাও<?php echo !$emp_pow_can ? ' (Policy Locked)' : ''; ?></label>
                </div>
            </div>
        </div>

        <?php if ($can_edit_settings): ?>
        <div class="mt-3">
            <button type="submit" name="save_id_card_settings" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">Save Settings</button>
        </div>
        <?php endif; ?>
    </form>
</div>

<!-- ============ ID Card Panel (Search + Results) ============ -->
<div id="idCardPanel">

<!-- ============ Search Panel ============ -->
<div class="card-custom no-print">
    <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">Employees ID Card</h6>
    <form method="GET" action="index.php">
        <input type="hidden" name="page" value="hr_employee_id_card">
        <input type="hidden" name="search" value="1">

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label text-end">Employee Type <span class="text-danger">*</span></label>
            <div class="col-sm-6">
                <select name="f_type" class="form-select" data-server-scoped="<?php echo $f_type !== 'ALL' ? idc_esc($f_type) : ''; ?>" onchange="if(this.dataset.serverScoped && this.dataset.serverScoped!==this.value){ this.form.submit(); }">
                    <option value="ALL" <?php echo $f_type === 'ALL' ? 'selected' : ''; ?>>ALL</option>
                    <?php foreach ($employee_form_types as $t): ?>
                        <option value="<?php echo idc_esc($t); ?>" <?php echo $f_type === $t ? 'selected' : ''; ?>><?php echo idc_esc($t); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label text-end">Shift</label>
            <div class="col-sm-6">
                <select name="f_shift" class="form-select" data-server-scoped="<?php echo $f_shift > 0 ? (int) $f_shift : ''; ?>" onchange="if(this.dataset.serverScoped && this.dataset.serverScoped!==this.value){ this.form.submit(); }">
                    <option value="0">Select Shift</option>
                    <?php foreach ($shifts as $sh): ?>
                        <option value="<?php echo (int) $sh['id']; ?>" data-role-types="<?php echo idc_esc(implode(',', $sh['role_types'] ?? [])); ?>" <?php echo $f_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo idc_esc($sh['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-3 align-items-center">
            <label class="col-sm-3 col-form-label text-end">Employee</label>
            <div class="col-sm-6">
                <select name="f_emp" class="form-select">
                    <option value="0">Select Employee (খালি রাখলে সবগুলো কার্ড দেখাবে)</option>
                    <?php foreach ($employee_options as $eo): ?>
                        <option value="<?php echo (int) $eo['id']; ?>" data-role-type="<?php echo idc_esc($eo['type'] ?? ''); ?>" data-shift="<?php echo (int) ($eo['shift_id'] ?? 0); ?>" <?php echo $f_emp === (int) $eo['id'] ? 'selected' : ''; ?>><?php echo idc_esc($eo['employee_id'] . ' - ' . $eo['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="row mb-4 align-items-center">
            <label class="col-sm-3 col-form-label text-end">CR80 Design &amp; Orientation</label>
            <div class="col-sm-3">
                <select name="f_tpl" class="form-select">
                    <?php foreach (emp_idc_valid_templates() as $k => $lbl): ?>
                        <option value="<?php echo idc_esc($k); ?>" <?php echo $eff_style === $k ? 'selected' : ''; ?>><?php echo idc_esc($lbl); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-2">
                <select name="f_ori" class="form-select">
                    <option value="Portrait" <?php echo $eff_orientation === 'Portrait' ? 'selected' : ''; ?>>Portrait (54mm &times; 85.6mm)</option>
                    <option value="Landscape" <?php echo $eff_orientation === 'Landscape' ? 'selected' : ''; ?>>Landscape (85.6mm &times; 54mm)</option>
                </select>
            </div>
            <div class="col-sm-2">
                <select name="f_sheet" class="form-select">
                    <option value="a4_grid" <?php echo $eff_sheet_mode === 'a4_grid' ? 'selected' : ''; ?>>A4 Grid Sheet</option>
                    <option value="pvc_cr80_direct" <?php echo $eff_sheet_mode === 'pvc_cr80_direct' ? 'selected' : ''; ?>>Direct PVC CR80</option>
                </select>
            </div>
        </div>

        <div class="row">
            <div class="col-sm-6 offset-sm-3 text-end">
                <button type="submit" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">Search</button>
            </div>
        </div>
    </form>
</div>

<?php if ($searched): ?>
    <div class="d-flex justify-content-between align-items-center mb-2 no-print flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-info text-dark">CR80 (85.6mm &times; 54mm) &bull; <?php echo idc_esc(emp_idc_valid_templates()[$eff_style] ?? $eff_style); ?></span>
            <span class="badge bg-secondary"><?php echo $eff_sheet_mode === 'pvc_cr80_direct' ? 'Direct PVC CR80 (1/Page)' : 'A4 Grid Sheet'; ?></span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <label class="form-check form-switch m-0 small d-flex align-items-center gap-1">
                <input type="checkbox" class="form-check-input" onchange="document.body.classList.toggle('emp-idc-grayscale', this.checked)"> B&amp;W
            </label>
            <button type="button" class="btn btn-primary fw-bold" style="background-color:#1e3a8a;" onclick="window.print()">
                <i class="fa-solid fa-print"></i> Print
            </button>
        </div>
    </div>

    <div class="card-custom">
        <?php if (!$cards): ?>
            <div class="text-muted text-center py-4">এই ফিল্টারে কোনো Employee পাওয়া যায়নি।</div>
        <?php endif; ?>
        <?php foreach ($cards as $emp):
            $qr_payload = 'EMP|' . ($emp['employee_id'] ?? '') . '|R:' . ($emp['type'] ?? '');
            $is_port = ($eff_orientation === 'Portrait');
            $pvc_cls = $eff_sheet_mode === 'pvc_cr80_direct' ? ' pvc-direct' : '';
            $photo_src = !empty($emp['photo_path']) ? '../' . idc_esc($emp['photo_path']) : "data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='64' height='76'%3E%3Crect width='64' height='76' fill='%23e2e8f0'/%3E%3Ctext x='50%25' y='52%25' text-anchor='middle' fill='%2364748b' font-size='10'%3EPhoto%3C/text%3E%3C/svg%3E";
        ?>
            <div class="idc-pair<?php echo $eff_sheet_mode === 'pvc_cr80_direct' ? ' pvc-direct-pair' : ''; ?>">
                <!-- FRONT -->
                <div class="idc-card tpl-<?php echo idc_esc($eff_style); ?><?php echo $is_port ? ' idc-portrait' : ''; ?><?php echo $pvc_cls; ?>" style="<?php echo !empty($settings['front_template_path']) ? "background-image:url('../" . idc_esc($settings['front_template_path']) . "');" : ''; ?>">
                    <?php if ($logo_src !== '' && (in_array($eff_style, ['royal_crest', 'madrasah_emerald_crest'], true) || empty($settings['front_template_path']))): ?>
                        <img class="emp-wm" src="<?php echo idc_esc($logo_src); ?>" alt="">
                    <?php endif; ?>

                    <?php if ($eff_style === 'royal_crest'): ?>
                        <div class="rc-top-strip"></div>
                        <div class="rc-head">
                            <?php if (!empty($settings['show_logo']) && $logo_src !== ''): ?><img src="<?php echo idc_esc($logo_src); ?>" alt=""><?php endif; ?>
                            <span><?php echo idc_esc($inst_name ?: ($branch['branch_name'] ?? 'Identity Card')); ?></span>
                        </div>
                    <?php elseif ($eff_style === 'modern_lanyard'): ?>
                        <div class="ml-hero">
                            <div class="ml-inst"><?php echo idc_esc($inst_name ?: ($branch['branch_name'] ?? '')); ?></div>
                            <span class="ml-pill"><?php echo idc_esc($emp['type'] ?: 'STAFF'); ?></span>
                        </div>
                    <?php elseif ($eff_style === 'minimal_tech'): ?>
                        <div class="mt-head">
                            <span style="max-width:65%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo idc_esc($inst_name ?: ($branch['branch_name'] ?? '')); ?></span>
                            <span class="mt-badge">ID: <?php echo idc_esc($emp['employee_id']); ?></span>
                        </div>
                    <?php elseif ($eff_style === 'cambridge_campus_badge'): ?>
                        <div class="cb-head">
                            <span class="cb-slot"></span>
                            <div style="min-width:0;flex:1;">
                                <div style="font-size:6.8pt;font-weight:800;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?php echo idc_esc($inst_name ?: ($branch['branch_name'] ?? '')); ?></div>
                                <div style="font-size:5pt;opacity:0.85;letter-spacing:0.6px;text-transform:uppercase;"><?php echo idc_esc($emp['type'] ?: 'STAFF PASS'); ?></div>
                            </div>
                            <?php if (!empty($settings['show_logo']) && $logo_src !== ''): ?><img src="<?php echo idc_esc($logo_src); ?>" style="height:5mm;width:auto;background:#fff;border-radius:1mm;padding:0.3mm;" alt=""><?php endif; ?>
                        </div>
                        <div class="cb-chip" aria-hidden="true"></div>
                    <?php elseif ($eff_style === 'madrasah_emerald_crest'): ?>
                        <div class="me-head">
                            <div class="me-bismillah">&#1576;&#1587;&#1605; &#1575;&#1604;&#1604;&#1607; &#1575;&#1604;&#1585;&#1581;&#1605;&#1606; &#1575;&#1604;&#1585;&#1581;&#1610;&#1605;</div>
                            <div class="me-inst"><?php echo idc_esc($inst_name ?: ($branch['branch_name'] ?? '')); ?></div>
                        </div>
                    <?php else: ?>
                        <div class="idc-card-front-header"><span class="idc-title">Identity Card</span></div>
                    <?php endif; ?>

                    <?php if ($is_port): ?>
                        <div class="idc-photo-logo-row" style="<?php echo ($settings['logo_position'] ?? 'Right') === 'Left' ? 'flex-direction:column-reverse;' : ''; ?>">
                            <?php if (!empty($settings['show_photo'])): ?>
                                <img class="idc-photo" src="<?php echo $photo_src; ?>" alt="">
                            <?php endif; ?>
                            <?php if (!empty($settings['show_logo']) && $logo_src !== '' && $eff_style !== 'royal_crest'): ?>
                                <img class="idc-logo" src="<?php echo idc_esc($logo_src); ?>" alt="">
                            <?php endif; ?>
                        </div>
                        <div class="idc-body-wrap">
                            <div class="idc-name"><?php echo idc_esc($emp['name']); ?></div>
                            <div class="idc-desig"><?php echo idc_esc($emp['designation_title'] ?: ($emp['type'] ?? '')); ?></div>
                            <div class="idc-info">
                                <?php if ($eff_style !== 'minimal_tech'): ?><div><b>ID No</b> : <?php echo idc_esc($emp['employee_id']); ?></div><?php endif; ?>
                                <?php if (!empty($emp['major_subject'])): ?><div><b>Subject</b> : <?php echo idc_esc($emp['major_subject']); ?></div><?php endif; ?>
                                <?php if ($eff_style !== 'executive_stripe'): ?><div><b>Blood</b> : <?php echo idc_esc($emp['blood_group'] ?: '-'); ?></div><?php endif; ?>
                            </div>
                            <?php if ($eff_style === 'executive_stripe'): ?>
                                <div class="es-callout-row">
                                    <?php if (!empty($emp['blood_group'])): ?><span class="es-tag">Blood: <?php echo idc_esc($emp['blood_group']); ?></span><?php endif; ?>
                                    <?php if (!empty($emp['mobile'])): ?><span class="es-tag es-emg">Emg: <?php echo idc_esc($emp['mobile']); ?></span><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="idc-front-grid" style="<?php echo ($settings['logo_position'] ?? 'Right') === 'Left' ? 'flex-direction:row-reverse;' : ''; ?>">
                            <?php if (!empty($settings['show_photo'])): ?>
                                <img class="idc-photo" src="<?php echo $photo_src; ?>" alt="">
                            <?php endif; ?>
                            <div class="flex-grow-1" style="min-width:0;">
                                <div class="idc-name"><?php echo idc_esc($emp['name']); ?></div>
                                <div class="idc-desig"><?php echo idc_esc($emp['designation_title'] ?: ($emp['type'] ?? '')); ?></div>
                                <div class="idc-info">
                                    <?php if ($eff_style !== 'minimal_tech'): ?><div><b>ID No</b> : <?php echo idc_esc($emp['employee_id']); ?></div><?php endif; ?>
                                    <?php if (!empty($emp['major_subject'])): ?><div><b>Subject</b> : <?php echo idc_esc($emp['major_subject']); ?></div><?php endif; ?>
                                    <?php if ($eff_style !== 'executive_stripe'): ?><div><b>Blood</b> : <?php echo idc_esc($emp['blood_group'] ?: '-'); ?></div><?php endif; ?>
                                </div>
                                <?php if ($eff_style === 'executive_stripe'): ?>
                                    <div class="es-callout-row">
                                        <?php if (!empty($emp['blood_group'])): ?><span class="es-tag">Blood: <?php echo idc_esc($emp['blood_group']); ?></span><?php endif; ?>
                                        <?php if (!empty($emp['mobile'])): ?><span class="es-tag es-emg">Emg: <?php echo idc_esc($emp['mobile']); ?></span><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($settings['show_logo']) && $logo_src !== '' && !in_array($eff_style, ['royal_crest', 'minimal_tech'], true)): ?>
                                <img class="idc-logo" src="<?php echo idc_esc($logo_src); ?>" alt="">
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="idc-sig-wrap">
                        <div class="idc-sig-space"></div>
                        <div class="idc-sig"><?php echo idc_esc($settings['signature_label'] ?? 'Signature of Headmaster'); ?></div>
                    </div>
                    <?php if (!empty($settings['show_school_name_front']) && !in_array($eff_style, ['modern_lanyard', 'minimal_tech'], true)): ?>
                        <div class="idc-banner">
                            <?php echo idc_esc($branch['branch_name'] ?? $inst_name); ?>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($settings['show_qr']) && ($settings['qr_side'] ?? 'Back') === 'Front'): ?>
                        <div class="idc-qr-wrap"><?php echo dt_qr_img($qr_payload, 44); ?></div>
                    <?php endif; ?>
                </div>

                <!-- BACK -->
                <div class="idc-card tpl-<?php echo idc_esc($eff_style); ?><?php echo $is_port ? ' idc-portrait' : ''; ?><?php echo $pvc_cls; ?>" style="<?php echo !empty($settings['back_template_path']) ? "background-image:url('../" . idc_esc($settings['back_template_path']) . "');" : 'background:#f8fafc;'; ?>">
                    <?php if ($logo_src !== ''): ?><img class="emp-wm" src="<?php echo idc_esc($logo_src); ?>" alt=""><?php endif; ?>
                    <div class="idc-back">
                        <div class="fw-bold" style="color:#0f172a;">Personal Information :</div>
                        <div>Joining Date : <?php echo !empty($emp['joining_date']) ? idc_esc(date('d-M-Y', strtotime($emp['joining_date']))) : '-'; ?></div>
                        <div>Contact : <?php echo idc_esc($emp['mobile'] ?? '-'); ?></div>
                        <?php if (!empty($emp['permanent_address'])): ?>
                            <div class="idc-underline mt-1">Address :</div>
                            <div style="font-size:6pt;"><?php echo idc_esc(mb_strimwidth(str_replace(["\r", "\n"], ' ', (string) $emp['permanent_address']), 0, 75, '...')); ?></div>
                        <?php endif; ?>

                        <?php if (!empty($settings['show_logo']) && $logo_src !== ''): ?><img class="idc-back-logo" src="<?php echo idc_esc($logo_src); ?>" alt=""><?php endif; ?>
                        <div class="idc-underline">In case of lost please inform or return it to</div>

                        <?php if (!empty($settings['show_school_name_back'])): ?>
                            <div class="fw-bold mt-1" style="color:#0f172a;"><?php echo idc_esc($branch['branch_name'] ?? $inst_name); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($branch['address'])): ?><div><?php echo idc_esc($branch['address']); ?></div><?php endif; ?>
                        <?php if (!empty($branch['phone'])): ?><div>Phone : <?php echo idc_esc($branch['phone']); ?></div><?php endif; ?>
                        <?php if (!empty($institute['email'])): ?><div>Email : <?php echo idc_esc($institute['email']); ?></div><?php endif; ?>
                        <?php if (!empty($institute['website'])): ?><div>Web : <?php echo idc_esc($institute['website']); ?></div><?php endif; ?>
                        <?php
                        $emp_pow_html = erp_render_powered_by_block(['surface' => 'id_card', 'school_pref' => $school_pow, 'size' => 'micro', 'align' => 'center']);
                        if ($emp_pow_html !== ''):
                        ?>
                            <div style="margin-top:auto;padding-top:0.5mm;"><?php echo $emp_pow_html; ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($settings['show_qr']) && ($settings['qr_side'] ?? 'Back') === 'Back'): ?>
                        <div class="idc-qr-wrap"><?php echo dt_qr_img($qr_payload, 44); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <?php if (!empty($settings['show_qr']) && $cards): ?>
        <?php echo dt_qr_script(); ?>
    <?php endif; ?>
<?php endif; ?>

</div><!-- /#idCardPanel -->

<style>
    #tabBtnSettings, #tabBtnIdCard { background: #e2e8f0; color: #334155; border: none; }
    #tabBtnSettings.active, #tabBtnIdCard.active { background-color: #1e3a8a; color: #fff; }
</style>
<script>
    function showTab(tab) {
        const settingsPanel = document.getElementById('settingsPanel');
        const idCardPanel = document.getElementById('idCardPanel');
        const btnSettings = document.getElementById('tabBtnSettings');
        const btnIdCard = document.getElementById('tabBtnIdCard');
        if (tab === 'settings') {
            settingsPanel.style.display = '';
            idCardPanel.style.display = 'none';
            btnSettings.classList.add('active');
            btnIdCard.classList.remove('active');
        } else {
            settingsPanel.style.display = 'none';
            idCardPanel.style.display = '';
            btnIdCard.classList.add('active');
            btnSettings.classList.remove('active');
        }
    }
    showTab('<?php echo $active_tab; ?>');
</script>
