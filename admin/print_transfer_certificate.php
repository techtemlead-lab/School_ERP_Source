<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_transfer_certificate')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_transfer_certificate.php - Enterprise Multi-Size Student Transfer Certificate Suite
require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

function tcv($val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function tc_pronouns(?string $gender): array
{
    $g = strtolower(trim((string) ($gender ?? '')));
    if (in_array($g, ['female', 'f', 'girl', 'woman'], true)) {
        return [
            'title' => 'Ms.', 'relation' => 'daughter',
            'subj' => 'she', 'Subj' => 'She',
            'poss' => 'her', 'Poss' => 'Her', 'obj' => 'her',
            'bn_stu' => 'ছাত্রী',
        ];
    }
    if (in_array($g, ['male', 'm', 'boy', 'man'], true)) {
        return [
            'title' => 'Mr.', 'relation' => 'son',
            'subj' => 'he', 'Subj' => 'He',
            'poss' => 'his', 'Poss' => 'His', 'obj' => 'him',
            'bn_stu' => 'ছাত্র',
        ];
    }
    return [
        'title' => 'Mr./Ms.', 'relation' => 'son/daughter',
        'subj' => 'he/she', 'Subj' => 'He/She',
        'poss' => 'his/her', 'Poss' => 'His/Her', 'obj' => 'him/her',
        'bn_stu' => 'ছাত্র/ছাত্রী',
    ];
}

function tc_student_address(array $st): string
{
    $addr = trim((string) ($st['present_address'] ?? ''));
    if ($addr === '') {
        $addr = trim((string) ($st['permanent_address'] ?? ''));
    }
    return preg_replace('/^[,\s]+|[,\s]+$/', '', $addr);
}

function tc_normalize_template(?string $style): string
{
    $s = trim((string) ($style ?? ''));
    $legacy_map = [
        'style1'                     => 'tc_mohakali_flagship',
        'style2'                     => 'tc_madrasah_bilingual',
        'style3'                     => 'tc_counterfoil_split',
        'style4'                     => 'tc_compact_slip',
        'style5'                     => 'tc_landscape_prestige',
        'style6'                     => 'tc_cambridge_intl',
        'style7'                     => 'tc_mohakali_flagship',
        'style8_ribbon_seal'         => 'tc_mohakali_flagship',
        'style9_guilloche_statutory' => 'tc_landscape_prestige',
        'style10_oxford_minimal'     => 'tc_cambridge_intl',
        'blank'                      => 'custom',
    ];
    if (isset($legacy_map[$s])) {
        $s = $legacy_map[$s];
    }
    $valid = dt_tc_templates();
    return array_key_exists($s, $valid) ? $s : 'tc_mohakali_flagship';
}

function tc_get_result_summary(PDO $pdo, array $student): ?array
{
    $session_id = (int) ($student['session_id'] ?? 0);
    $class_id   = (int) ($student['class_id'] ?? 0);
    $student_row_id = (int) ($student['id'] ?? 0);
    if (!$session_id || !$class_id || !$student_row_id) {
        return null;
    }

    $terms_stmt = $pdo->prepare("SELECT id FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
    $terms_stmt->execute([$session_id]);
    $term_ids = $terms_stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!$term_ids) {
        return null;
    }

    $gb_stmt = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
    $gb_stmt->execute([$session_id]);
    $grade_bands = $gb_stmt->fetchAll();
    if (!$grade_bands) {
        return null;
    }

    $agg_type_row = $pdo->query("SELECT aggregate_result_type FROM exam_result_settings WHERE id = 1")->fetchColumn();
    $agg_type = $agg_type_row ?: 'Terms Wise Percentage';

    $agg = rc_aggregate_terms_result($pdo, $student_row_id, $term_ids, $class_id, $agg_type, $grade_bands);
    if (!$agg['per_term']) {
        return null;
    }

    return [
        'gpa'  => $agg['final_gpa'],
        'gl'   => $agg['final_gl'],
        'fail' => $agg['final_fail'],
    ];
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

dt_ensure_doc_settings_table($pdo, 'transfer_certificate_config', 'tc_mohakali_flagship');

// Safe website column check
try {
    $tc_inst_cols = $pdo->query("SHOW COLUMNS FROM institute_settings")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('website', $tc_inst_cols, true)) {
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

$tc_templates = dt_tc_templates();
$view = $_GET['view'] ?? 'config';

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll();
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections ORDER BY section_name ASC")->fetchAll();
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts ORDER BY shift_name ASC")->fetchAll();

$tc_class_shifts = [];
foreach ($sections as $sec) {
    if ($sec['shift_id']) {
        $tc_class_shifts[(int) $sec['shift_id']][] = (int) $sec['class_id'];
    }
}

$default_positions = [
    'header_top' => 0.5, 'header_left' => 0.9, 'header_visible' => 1,
    'title_top'  => 2.1, 'date_top'   => 1.75, 'date_right' => 0.7,
    'body_top'   => 2.7, 'body_left'  => 0.9, 'body_width' => 6.45,
    'sign_top'   => 6.8, 'sign_left'  => 5.4,
];

function tc_handle_upload(string $field): array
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
    $upload_dir = tenant_upload_abs(__DIR__ . '/..', 'certificate_templates');
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $random_name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $random_name)) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইল সেভ করা যায়নি।'];
    }
    return ['ok' => true, 'path' => tenant_upload_rel('certificate_templates') . '/' . $random_name, 'error' => null];
}

// -----------------------------------------------------------
// POST: Save Studio Template Settings
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_template_settings'])) {
    if (!perm_can_edit($pdo, 'print_transfer_certificate')) {
        $_SESSION['tc_err'] = 'আপনার টেমপ্লেট সেটিংস পরিবর্তনের অনুমতি নেই।';
        header('Location: index.php?page=print_transfer_certificate');
        exit();
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=print_transfer_certificate');
        exit();
    }

    $style = tc_normalize_template($_POST['template_style'] ?? 'tc_mohakali_flagship');
    $raw_paper = strtoupper(trim((string) ($_POST['paper_size'] ?? 'A4')));
    $paper_size = in_array($raw_paper, ['A4', 'LETTER', 'LEGAL'], true)
        ? ($raw_paper === 'A4' ? 'A4' : ucfirst(strtolower($raw_paper))) : 'A4';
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
        $up = tc_handle_upload('custom_template');
        if (!$up['ok'] && $up['error']) {
            $_SESSION['tc_err'] = $up['error'];
            header('Location: index.php?page=print_transfer_certificate');
            exit();
        }
        $custom_path = $up['path'];
    }

    $prev_pow = (int) ($pdo->query("SELECT show_powered_by FROM transfer_certificate_config WHERE id = 1")->fetchColumn() ?? 1);
    $show_pow = erp_branding_can_school_toggle('certificate_suite')
        ? (isset($_POST['show_powered_by']) ? 1 : 0)
        : $prev_pow;

    $stmt = $pdo->prepare(
        "UPDATE transfer_certificate_config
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
    $_SESSION['tc_msg'] = 'Transfer Certificate টেমপ্লেট স্টুডিও সেটিংস সেভ করা হয়েছে।';
    sec_log_activity($pdo, 'Print', 'Update', "Transfer Certificate টেমপ্লেট আপডেট ({$style} / {$paper_size} / {$orientation})।");
    header('Location: index.php?page=print_transfer_certificate');
    exit();
}

// Remove Custom Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_tc_custom_template'])) {
    if (perm_can_delete($pdo, 'print_transfer_certificate') && csrf_verify($_POST['csrf_token'] ?? null)) {
        $old = $pdo->query("SELECT custom_template_path FROM transfer_certificate_config WHERE id = 1")->fetch();
        if (!empty($old['custom_template_path'])) {
            $old_abs = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $old['custom_template_path']), '/');
            if (is_file($old_abs)) {
                @unlink($old_abs);
            }
        }
        $pdo->prepare("UPDATE transfer_certificate_config SET custom_template_path = NULL, template_style = IF(template_style='custom','tc_mohakali_flagship',template_style) WHERE id = 1")->execute();
        $_SESSION['tc_msg'] = 'কাস্টম টেমপ্লেট মুছে ফেলা হয়েছে।';
    }
    header('Location: index.php?page=print_transfer_certificate');
    exit();
}

// -----------------------------------------------------------
// POST: Generate (Print)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_certificate'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=print_transfer_certificate');
        exit();
    }
    if ((int) ($_POST['student_row_id'] ?? 0) <= 0) {
        $_SESSION['tc_err'] = 'টিসি বাল্ক আকারে জেনারেট হয় না — অনুগ্রহ করে একজন নির্দিষ্ট শিক্ষার্থী নির্বাচন করুন।';
        header('Location: index.php?page=print_transfer_certificate');
        exit();
    }
    $_SESSION['tc_generate'] = $_POST;
    $_SESSION['tc_last_generate'] = $_POST;
    header('Location: index.php?page=print_transfer_certificate&view=output');
    exit();
}

$config = $pdo->query("SELECT * FROM transfer_certificate_config WHERE id = 1")->fetch() ?: [];
$active_style = tc_normalize_template($config['template_style'] ?? 'tc_mohakali_flagship');
$saved_positions = !empty($config['positions_json']) ? json_decode($config['positions_json'], true) : $default_positions;
$saved_positions = array_merge($default_positions, $saved_positions ?: []);
?>
<script>
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) { window.location.reload(); }
    });
</script>

<?php
$use_last_gen = ($view === 'output' && empty($_SESSION['tc_generate']) && !empty($_GET['use_last']) && !empty($_SESSION['tc_last_generate']));
if ($view === 'output' && (!empty($_SESSION['tc_generate']) || $use_last_gen)):
    if (!empty($_SESSION['tc_generate'])) {
        $g = $_SESSION['tc_generate'];
        $_SESSION['tc_last_generate'] = $g;
        unset($_SESSION['tc_generate']);
    } else {
        $g = $_SESSION['tc_last_generate'];
    }

    $g_session = (int) ($g['session_id'] ?? 0);
    $g_class   = (int) ($g['class_id'] ?? 0);
    $g_shift   = (int) ($g['shift_id'] ?? 0);
    $g_section = (int) ($g['section_id'] ?? 0);
    $g_student = (int) ($g['student_row_id'] ?? 0);
    $g_lang    = ($g['language'] ?? 'en') === 'bn' ? 'bn' : 'en';

    $where = ['students.is_current = 1'];
    $params = [];
    if ($g_session) { $where[] = 'students.session_id = ?'; $params[] = $g_session; }
    if ($g_class)   { $where[] = 'students.class_id = ?'; $params[] = $g_class; }
    if ($g_shift)   { $where[] = 'students.shift_id = ?'; $params[] = $g_shift; }
    if ($g_section) { $where[] = 'students.section_id = ?'; $params[] = $g_section; }
    if ($g_student) { $where[] = 'students.id = ?'; $params[] = $g_student; }
    branch_apply_filter($where, $params, 'students.branch_id');

    $sql = "SELECT students.*, academic_sessions.session_name, academic_classes.class_name,
                   academic_sections.section_name, prev_c.class_name AS prev_class_name
            FROM students
            LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
            LEFT JOIN academic_classes ON academic_classes.id = students.class_id
            LEFT JOIN academic_sections ON academic_sections.id = students.section_id
            LEFT JOIN academic_classes prev_c ON prev_c.id = students.prev_class_id
            WHERE " . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    // Active output settings (allow quick GET override on output toolbar)
    $style = isset($_GET['tpl']) ? tc_normalize_template((string) $_GET['tpl']) : $active_style;
    $tpl_meta = $tc_templates[$style] ?? $tc_templates['tc_mohakali_flagship'];
    $paper_sz = isset($_GET['paper']) && in_array(strtoupper((string) $_GET['paper']), ['A4', 'LETTER', 'LEGAL'], true)
        ? strtoupper((string) $_GET['paper'])
        : strtoupper((string) ($config['paper_size'] ?? 'A4'));
    $raw_ori = $_GET['ori'] ?? ($config['orientation'] ?? 'auto');
    $eff_ori = in_array($raw_ori, ['portrait', 'landscape'], true) ? $raw_ori : ($tpl_meta['orientation'] ?? 'portrait');
    $color_mode = (($_GET['color'] ?? ($config['color_mode'] ?? 'color')) === 'grayscale') ? 'grayscale' : 'color';
    $margin_mode = (string) ($config['page_margin'] ?? 'normal');

    $show_photo = !isset($config['show_student_photo']) || !empty($config['show_student_photo']);
    $show_qr    = !isset($config['show_qr_code']) || !empty($config['show_qr_code']);
    $show_wm    = !isset($config['show_watermark']) || !empty($config['show_watermark']);
    $sig_count  = max(1, min(3, (int) ($config['signature_count'] ?? 2)));
    $pos        = $saved_positions;
    $school_pow = !isset($config['show_powered_by']) || !empty($config['show_powered_by']);
    $show_powered = erp_branding_resolve_show('certificate_suite', $school_pow);

    $paper_dims = dt_paper_dims_mm($paper_sz, $eff_ori);
    $is_landscape = $eff_ori === 'landscape';

    // Signature labels based on count & language
    $sign_pool_en = ['Prepared By / Office', 'Class Teacher', 'Headmaster / Principal'];
    $sign_pool_bn = ['প্রস্তুতকারী / অফিস', 'শ্রেণি শিক্ষক', 'প্রধান শিক্ষক / অধ্যক্ষ'];
    if ($style === 'tc_madrasah_bilingual') {
        $sign_pool_en[2] = 'Principal / Muhtamim';
        $sign_pool_bn[2] = 'অধ্যক্ষ / মুহতামিম';
    } elseif ($style === 'tc_cambridge_intl') {
        $sign_pool_en = ['Registrar', 'Academic Coordinator', 'Head of School'];
    }
    $pool = $g_lang === 'bn' ? $sign_pool_bn : $sign_pool_en;
    $active_signs = $sig_count === 1 ? [$pool[2]] : ($sig_count === 2 ? [$pool[0], $pool[2]] : $pool);
    ?>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800&family=Noto+Sans+Bengali:wght@400;600;700&display=swap');
        <?php echo dt_page_print_css($paper_sz, $eff_ori, $margin_mode); ?>
        @media print {
            .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay { display: none !important; }
            html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
            .main-wrapper, .main-wrapper.expanded, .content-body { margin: 0 !important; padding: 0 !important; width: 100% !important; min-height: 0 !important; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .tc-sheet {
                margin: 0 auto !important;
                box-shadow: none !important;
                width: 100% !important;
                max-width: none !important;
                min-height: <?php echo dt_print_content_min_height_mm($paper_sz, $eff_ori, $margin_mode); ?>mm !important;
                page-break-inside: avoid;
                break-inside: avoid;
                page-break-after: always;
                break-after: page;
            }
            .tc-sheet.tc-2up-sheet { min-height: 0 !important; }
            .tc-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
        }
        .tc-sheet {
            width: <?php echo $paper_dims['w']; ?>mm;
            min-height: <?php echo dt_print_content_min_height_mm($paper_sz, $eff_ori, $margin_mode); ?>mm;
            margin: 0 auto 24px;
            background: #fff;
            position: relative;
            display: flex;
            flex-direction: column;
            box-shadow: 0 4px 20px rgba(15, 23, 42, 0.14);
            box-sizing: border-box;
            overflow: hidden;
            font-family: <?php echo $g_lang === 'bn' ? "'Noto Sans Bengali', Georgia, serif" : "Georgia, 'Noto Sans Bengali', serif"; ?>;
            color: #1e293b;
        }
        .tc-sheet.tc-2up-sheet { min-height: 0; }
        .tc-sheet.dt-grayscale { filter: grayscale(100%) contrast(108%); }
        .tc-inner { position: relative; z-index: 2; padding: <?php echo $is_landscape ? '12mm 16mm' : '15mm 16mm'; ?>; display: flex; flex-direction: column; flex: 1; box-sizing: border-box; }
        .tc-head { text-align: center; position: relative; }
        .tc-head h3 { font-family: 'Playfair Display', Georgia, serif; font-weight: 800; margin: 4px 0 2px; font-size: <?php echo $is_landscape ? '22px' : '21px'; ?>; color: #0f172a; }
        .tc-head p { font-size: 11.5px; color: #475569; margin: 1px 0; }
        .tc-photo-frame { width: 78px; height: 92px; border: 1.5px solid #94a3b8; border-radius: 5px; overflow: hidden; background: #f8fafc; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .tc-photo-frame img { width: 100%; height: 100%; object-fit: cover; }
        .tc-meta-strip { display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; font-weight: 700; color: #1e293b; margin: 12px 0 14px; padding: 6px 10px; border-bottom: 1px solid #cbd5e1; }
        .tc-narrative { font-size: <?php echo $is_landscape ? '13.5px' : '14.5px'; ?>; line-height: 1.95; text-align: justify; color: #1e293b; }

        /* Mohakhali Flagship */
        .tc-mohakali-box { border: 3px solid #a16207; box-shadow: inset 0 0 0 5px #fff, inset 0 0 0 7px #cbd5e1, inset 0 0 0 10px #eab308; }

        /* Counterfoil Split */
        .tc-stub-box { border: 1.5px solid #334155; border-radius: 6px; padding: 10px 14px; background: #f8fafc; }
        .tc-stub-table { width: 100%; border-collapse: collapse; font-size: 11.5px; margin-top: 6px; }
        .tc-stub-table th, .tc-stub-table td { border: 1px solid #cbd5e1; padding: 4px 7px; }
        .tc-stub-table th { background: #e2e8f0; color: #0f172a; font-weight: 700; width: 18%; text-align: left; }
        .tc-main-copy-box { border: 2px solid #1e3a8a; border-radius: 6px; padding: 14px 18px; position: relative; flex: 1; display: flex; flex-direction: column; }

        /* Landscape Prestige */
        .tc-land-grid { display: grid; grid-template-columns: 220px 1fr; gap: 18px; margin-top: 10px; align-items: start; }
        .tc-land-side { background: #f8fafc; border: 1px solid #cbd5e1; border-top: 3px solid #1e3a8a; border-radius: 6px; padding: 10px; text-align: center; font-size: 11.5px; }
        .tc-stat-table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 12px; }
        .tc-stat-table th, .tc-stat-table td { border: 1px solid #cbd5e1; padding: 5px 8px; vertical-align: middle; }
        .tc-stat-table th { width: 38%; background: #f1f5f9; color: #0f172a; font-weight: 700; text-align: left; }

        /* Cambridge Intl */
        .tc-cam-top { background: #0f172a; color: #fff; padding: 12px 16px; border-bottom: 4px solid #b45309; display: flex; justify-content: space-between; align-items: center; gap: 14px; border-radius: 4px 4px 0 0; }
        .tc-cam-top h3 { color: #fff; margin: 0; font-size: 19px; }
        .tc-cam-top p { color: #cbd5e1; margin: 2px 0 0; font-size: 11px; }

        /* Compact 2-Up */
        .tc-2up-card { border: 1.5px solid #1e3a8a; border-radius: 6px; padding: 7mm 10mm; position: relative; overflow: hidden; min-height: 134mm; display: flex; flex-direction: column; box-sizing: border-box; }
        .tc-2up-sheet .dt-cut-line { margin: 4px 0 !important; }
    </style>

    <div class="no-print card-custom mb-3 py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <a href="index.php?page=print_transfer_certificate" class="btn btn-sm btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to Studio</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select class="form-select form-select-sm" style="width:auto;" onchange="tcOutNav('tpl', this.value)">
                <?php foreach ($tc_templates as $tk => $tm): ?>
                    <option value="<?php echo tcv($tk); ?>" <?php echo $style === $tk ? 'selected' : ''; ?>><?php echo tcv($tm['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="tcOutNav('paper', this.value)">
                <?php foreach (['A4', 'LETTER', 'LEGAL'] as $pk): ?>
                    <option value="<?php echo $pk; ?>" <?php echo $paper_sz === $pk ? 'selected' : ''; ?>><?php echo $pk; ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="tcOutNav('ori', this.value)">
                <option value="portrait" <?php echo $eff_ori === 'portrait' ? 'selected' : ''; ?>>Portrait</option>
                <option value="landscape" <?php echo $eff_ori === 'landscape' ? 'selected' : ''; ?>>Landscape</option>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="tcOutNav('color', this.value)">
                <option value="color" <?php echo $color_mode === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $color_mode === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <button type="button" class="btn btn-sm btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print TC</button>
        </div>
    </div>
    <script>
        function tcOutNav(param, val) {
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
        // Build reusable per-student context closure
        $build_ctx = static function (array $st) use ($pdo, $inst_name, $g_lang): array {
            $tc_res = tc_get_result_summary($pdo, $st);
            $pr = tc_pronouns($st['gender'] ?? '');
            $stu_addr = tc_student_address($st);
            $serial_no = 'TC/' . date('Y') . '/' . str_pad((string) $st['id'], 4, '0', STR_PAD_LEFT);
            $qr_payload = 'TC|' . $serial_no . '|ID:' . ($st['student_id'] ?? '') . '|S:' . ($st['session_name'] ?? '') . '|' . date('Y-m-d');
            $stu_photo = dt_logo_src($st['photo_path'] ?? '', '../');

            if ($g_lang === 'bn') {
                $res_sent = $tc_res
                    ? ($tc_res['fail'] ? ' সর্বশেষ পরীক্ষায় সে অকৃতকার্য হয়েছিল।' : ' সর্বশেষ পরীক্ষায় সে জিপিএ <b>' . tcv(number_format($tc_res['gpa'], 2)) . '</b> (গ্রেড <b>' . tcv($tc_res['gl']) . '</b>) নিয়ে কৃতকার্য হয়েছে।')
                    : '';
                $addr_cl = $stu_addr !== '' ? ', ঠিকানা: <b>' . tcv($stu_addr) . '</b>' : '';
                $body = "এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>" . tcv($st['name_en']) . ($st['name_bn'] ? ' (' . tcv($st['name_bn']) . ')' : '') . "</b>, পিতা: <b>" . tcv($st['father_name']) . "</b>, মাতা: <b>" . tcv($st['mother_name']) . "</b>" . $addr_cl . " — <b>" . tcv($inst_name) . "</b>-এর একজন নিয়মিত " . tcv($pr['bn_stu']) . " ছিল, শিক্ষাবর্ষ <b>" . tcv($st['session_name'] ?? '') . "</b>, শ্রেণি <b>" . tcv($st['class_name'] ?? '') . "</b> (আইডি নং: <b>" . tcv($st['student_id']) . "</b>, রোল: <b>" . tcv($st['roll_no'] ?? '-') . "</b>)। ভর্তি রেজিস্টার অনুযায়ী তার জন্ম তারিখ <b>" . tcv($st['dob'] ?? '-') . "</b>। প্রতিষ্ঠানের সকল পাওনা পরিশোধ করা হয়েছে।" . $res_sent . "<br><br>আমার জানামতে, প্রতিষ্ঠানে অবস্থানকালীন সময়ে সে রাষ্ট্র বা আইনবিরোধী কোনো কর্মকাণ্ডে জড়িত ছিল না। তার নৈতিক চরিত্র ভালো। আমি তার উজ্জ্বল ভবিষ্যৎ ও সর্বাঙ্গীণ সাফল্য কামনা করছি।";
                $title = 'স্থানান্তর সনদপত্র (Transfer Certificate)';
            } else {
                $res_sent = $tc_res
                    ? ($tc_res['fail'] ? ' ' . tcv($pr['Subj']) . ' was unsuccessful in the last examination held at this institution.' : ' ' . tcv($pr['Subj']) . ' passed the last examination securing GPA <b>' . tcv(number_format($tc_res['gpa'], 2)) . '</b> (Grade <b>' . tcv($tc_res['gl']) . '</b>).')
                    : '';
                $addr_cl = $stu_addr !== '' ? ', resident of <b>' . tcv($stu_addr) . '</b>' : '';
                $body = "This is to certify that " . tcv($pr['title']) . " <b>" . tcv($st['name_en']) . ($st['name_bn'] ? ' (' . tcv($st['name_bn']) . ')' : '') . "</b>, " . tcv($pr['relation']) . " of Mr. <b>" . tcv($st['father_name']) . "</b> and Mrs. <b>" . tcv($st['mother_name']) . "</b>" . $addr_cl . ", was a regular student of <b>" . tcv($inst_name) . "</b> in Class <b>" . tcv($st['class_name'] ?? '') . "</b>, Session <b>" . tcv($st['session_name'] ?? '') . "</b> (ID No: <b>" . tcv($st['student_id']) . "</b>, Roll: <b>" . tcv($st['roll_no'] ?? '-') . "</b>). According to the admission register, " . tcv($pr['poss']) . " date of birth is <b>" . tcv($st['dob'] ?? '-') . "</b>. " . tcv($pr['Subj']) . " has cleared all institutional dues and left after completing/discontinuing studies." . $res_sent . "<br><br>" . tcv($pr['Subj']) . " is a citizen of Bangladesh by birth. To the best of my knowledge, " . tcv($pr['subj']) . " was not involved in any anti-state or unlawful activities. " . tcv($pr['Poss']) . " moral character is good. I wish " . tcv($pr['obj']) . " a bright future and all-round well-being.";
                $title = 'Transfer Certificate';
            }
            return compact('tc_res', 'pr', 'stu_addr', 'serial_no', 'qr_payload', 'stu_photo', 'body', 'title');
        };

        $render_header = static function (string $accent = '#1e3a8a') use ($logo_src, $inst_name, $addr_line, $inst): string {
            $bits = [];
            if (!empty($inst['phone_number'])) { $bits[] = 'Phone: ' . tcv($inst['phone_number']); }
            if (!empty($inst['email'])) { $bits[] = 'Email: ' . tcv($inst['email']); }
            if (!empty($inst['eiin_no'])) { $bits[] = 'EIIN: ' . tcv($inst['eiin_no']); }
            $h = '<div class="tc-head">';
            if ($logo_src !== '') {
                $h .= '<img src="' . tcv($logo_src) . '" alt="" style="max-height:62px;max-width:90px;object-fit:contain;margin-bottom:4px;"><br>';
            }
            $h .= '<h3 style="color:' . $accent . ';">' . tcv($inst_name) . '</h3>';
            if ($addr_line !== '') { $h .= '<p>' . tcv($addr_line) . '</p>'; }
            if ($bits) { $h .= '<p>' . implode(' &bull; ', $bits) . '</p>'; }
            $h .= '</div>';
            return $h;
        };

        $gs_cls = $color_mode === 'grayscale' ? 'dt-grayscale' : '';

        if ($style === 'tc_compact_slip'):
            foreach (array_chunk($students, 2) as $pair): ?>
                <div class="tc-sheet tc-2up-sheet <?php echo $gs_cls; ?>">
                    <div class="tc-inner" style="padding:0 4mm;justify-content:space-between;gap:2px;">
                        <?php foreach ($pair as $pi => $st):
                            $ctx = $build_ctx($st);
                            if ($pi === 1) { echo dt_counterfoil_cut_line_svg(); }
                            ?>
                            <div class="tc-2up-card">
                                <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                                <div style="position:relative;z-index:2;display:flex;flex-direction:column;flex:1;">
                                    <div class="d-flex justify-content-between align-items-center gap-2 border-bottom pb-2 mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if ($logo_src !== ''): ?><img src="<?php echo tcv($logo_src); ?>" style="height:40px;object-fit:contain;"><?php endif; ?>
                                            <div>
                                                <div style="font-weight:800;font-size:15px;color:#1e3a8a;"><?php echo tcv($inst_name); ?></div>
                                                <div style="font-size:10px;color:#475569;"><?php echo tcv($addr_line); ?></div>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <?php echo dt_ribbon_badge($g_lang === 'bn' ? 'স্থানান্তর সনদ' : 'Transfer Certificate', 'linear-gradient(135deg,#1d4ed8,#1e3a8a)'); ?>
                                            <div style="font-size:10.5px;color:#475569;margin-top:2px;"><?php echo tcv($ctx['serial_no']); ?> &bull; <?php echo date('d/m/Y'); ?></div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-3 align-items-start">
                                        <div class="tc-narrative" style="font-size:11.8px;line-height:1.65;flex:1;"><?php echo $ctx['body']; ?></div>
                                        <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?>
                                            <div class="tc-photo-frame" style="width:62px;height:74px;"><img src="<?php echo tcv($ctx['stu_photo']); ?>" alt=""></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-auto pt-2">
                                        <div class="d-flex justify-content-between align-items-end">
                                            <?php if ($show_qr): ?><div><?php echo dt_qr_img($ctx['qr_payload'], 48); ?></div><?php endif; ?>
                                            <div class="flex-grow-1"><?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src, true); ?></div>
                                        </div>
                                        <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'half', 'class' => 'mt-1']); ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach;
        else:
            foreach ($students as $st):
                $ctx = $build_ctx($st);
                $admit_date = !empty($st['created_at']) ? date('d M, Y', strtotime((string) $st['created_at'])) : '-';
                $first_class = trim((string) ($st['prev_class_name'] ?? '')) ?: ($st['class_name'] ?? '-');
                $exam_res_str = $ctx['tc_res']
                    ? ($ctx['tc_res']['fail'] ? 'Unsuccessful (GPA ' . number_format($ctx['tc_res']['gpa'], 2) . ')' : 'Passed — GPA ' . number_format($ctx['tc_res']['gpa'], 2) . ' (' . $ctx['tc_res']['gl'] . ')')
                    : 'As per institutional record';
                ?>
                <div class="tc-sheet <?php echo $style === 'tc_mohakali_flagship' ? 'tc-mohakali-box' : ''; ?> <?php echo $gs_cls; ?>">
                    <?php if ($style === 'tc_mohakali_flagship'): ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.06); } ?>
                        <div class="tc-inner">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div style="width:78px;"><?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 64); endif; ?></div>
                                <div class="flex-grow-1"><?php echo $render_header('#1e3a8a'); ?></div>
                                <div style="width:78px;">
                                    <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?>
                                        <div class="tc-photo-frame"><img src="<?php echo tcv($ctx['stu_photo']); ?>" alt=""></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="text-center mt-2">
                                <?php echo dt_ribbon_badge($ctx['title'], 'linear-gradient(135deg, #1d4ed8, #1e3a8a)'); ?>
                            </div>
                            <div class="tc-meta-strip">
                                <span><?php echo $g_lang === 'bn' ? 'ক্রমিক নং' : 'Serial No.'; ?>: <?php echo tcv($ctx['serial_no']); ?></span>
                                <span><?php echo $g_lang === 'bn' ? 'তারিখ' : 'Date'; ?>: <?php echo date('d/m/Y'); ?></span>
                            </div>
                            <div class="tc-narrative my-2"><?php echo $ctx['body']; ?></div>
                            <?php echo dt_render_signature_bar($active_signs, '#334155', $sig_img_src); ?>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => 'mt-2']); ?>
                        </div>

                    <?php elseif ($style === 'tc_counterfoil_split'): ?>
                        <div class="tc-inner" style="padding:11mm 14mm;">
                            <!-- Top Office Counterfoil -->
                            <div class="tc-stub-box">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong style="font-size:13px;color:#0f172a;"><?php echo tcv($inst_name); ?> — OFFICE COUNTERFOIL (অফিস সংরক্ষণ কপি)</strong>
                                    <span style="font-size:11.5px;font-weight:700;color:#1e3a8a;"><?php echo tcv($ctx['serial_no']); ?> | <?php echo date('d/m/Y'); ?></span>
                                </div>
                                <table class="tc-stub-table">
                                    <tr><th>Student Name</th><td><b><?php echo tcv($st['name_en']); ?></b></td><th>Student ID</th><td><?php echo tcv($st['student_id']); ?></td></tr>
                                    <tr><th>Father / Mother</th><td><?php echo tcv(($st['father_name'] ?? '-') . ' / ' . ($st['mother_name'] ?? '-')); ?></td><th>Class / Session</th><td><?php echo tcv(($st['class_name'] ?? '-') . ' (' . ($st['session_name'] ?? '-') . ')'); ?></td></tr>
                                    <tr><th>Dues Clearance</th><td>&#10004; All Dues Cleared</td><th>Guardian Sign</th><td style="height:24px;"></td></tr>
                                </table>
                            </div>
                            <?php echo dt_counterfoil_cut_line_svg('CUT ALONG DOTTED LINE — STUDENT ORIGINAL COPY BELOW / কাটিং লাইন'); ?>
                            <!-- Bottom Student Copy -->
                            <div class="tc-main-copy-box">
                                <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                                <div style="position:relative;z-index:2;display:flex;flex-direction:column;flex:1;">
                                    <div class="d-flex justify-content-between align-items-start gap-2">
                                        <div style="width:68px;"><?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 58); endif; ?></div>
                                        <div class="flex-grow-1"><?php echo $render_header('#1e3a8a'); ?></div>
                                        <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?>
                                            <div class="tc-photo-frame" style="width:68px;height:80px;"><img src="<?php echo tcv($ctx['stu_photo']); ?>" alt=""></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="text-center mt-2">
                                        <?php echo dt_ribbon_badge($ctx['title'] . ' (Student Copy)', 'linear-gradient(135deg,#0f766e,#0d9488)'); ?>
                                    </div>
                                    <div class="tc-meta-strip" style="margin:8px 0 10px;">
                                        <span>Serial: <?php echo tcv($ctx['serial_no']); ?></span>
                                        <span>Issue Date: <?php echo date('d F, Y'); ?></span>
                                    </div>
                                    <div class="tc-narrative" style="font-size:13px;line-height:1.78;"><?php echo $ctx['body']; ?></div>
                                    <?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src); ?>
                                </div>
                            </div>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => 'mt-2']); ?>
                        </div>

                    <?php elseif ($style === 'tc_landscape_prestige'): ?>
                        <?php echo dt_guilloche_frame_landscape_svg('#1e3a8a', '#b45309'); ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                        <div class="tc-inner">
                            <div class="d-flex justify-content-between align-items-center gap-3 pb-2 border-bottom" style="border-color:#b45309 !important;">
                                <div class="d-flex align-items-center gap-3">
                                    <?php if ($logo_src !== ''): ?><img src="<?php echo tcv($logo_src); ?>" style="max-height:58px;object-fit:contain;"><?php endif; ?>
                                    <div>
                                        <h3 style="font-family:'Playfair Display',Georgia,serif;color:#1e3a8a;margin:0;font-size:21px;font-weight:800;"><?php echo tcv($inst_name); ?></h3>
                                        <div style="font-size:11px;color:#475569;"><?php echo tcv($addr_line); ?><?php echo !empty($inst['eiin_no']) ? ' &bull; EIIN: ' . tcv($inst['eiin_no']) : ''; ?></div>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <?php echo dt_ribbon_badge($ctx['title'], 'linear-gradient(135deg,#1e3a8a,#b45309)'); ?>
                                    <div style="font-size:11px;font-weight:700;color:#334155;margin-top:3px;"><?php echo tcv($ctx['serial_no']); ?> &bull; <?php echo date('d F, Y'); ?></div>
                                </div>
                            </div>
                            <div class="tc-land-grid">
                                <div class="tc-land-side">
                                    <?php if ($show_photo): ?>
                                        <div class="tc-photo-frame mx-auto mb-2" style="width:86px;height:102px;">
                                            <?php echo $ctx['stu_photo'] !== '' ? '<img src="' . tcv($ctx['stu_photo']) . '" alt="">' : '<span class="small text-muted">Photo</span>'; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="fw-bold text-dark"><?php echo tcv($st['name_en']); ?></div>
                                    <div class="text-muted mb-2">ID: <?php echo tcv($st['student_id']); ?></div>
                                    <?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 72); endif; ?>
                                    <div style="font-size:9.5px;color:#64748b;margin-top:4px;">Digital Registry Verification</div>
                                </div>
                                <div>
                                    <div class="tc-narrative" style="font-size:12.8px;line-height:1.75;"><?php echo $ctx['body']; ?></div>
                                    <table class="tc-stat-table">
                                        <tr><th>Admission Date &amp; Initial Class</th><td><?php echo tcv($admit_date . ' (' . $first_class . ')'); ?></td><th>Last Examination</th><td><?php echo tcv($exam_res_str); ?></td></tr>
                                        <tr><th>Institutional Dues</th><td>Fully Cleared</td><th>Conduct &amp; Character</th><td>Good &amp; Exemplary</td></tr>
                                    </table>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-end mt-auto pt-2">
                                <div><?php echo dt_gold_seal_svg('OFFICIAL SEAL', 74); ?></div>
                                <div class="flex-grow-1 ps-4"><?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src); ?></div>
                            </div>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => 'mt-2']); ?>
                        </div>

                    <?php elseif ($style === 'tc_madrasah_bilingual'): ?>
                        <?php echo dt_islamic_arch_frame_svg('#065f46', '#d97706', $is_landscape); ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.055); } ?>
                        <div class="tc-inner" style="padding:16mm 18mm;">
                            <?php echo dt_bismillah_calligraphy_svg('#065f46'); ?>
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div style="width:74px;"><?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 60); endif; ?></div>
                                <div class="flex-grow-1"><?php echo $render_header('#065f46'); ?></div>
                                <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?>
                                    <div class="tc-photo-frame"><img src="<?php echo tcv($ctx['stu_photo']); ?>" alt=""></div>
                                <?php endif; ?>
                            </div>
                            <div class="text-center mt-2">
                                <?php echo dt_ribbon_badge($g_lang === 'bn' ? 'মাদ্রাসা স্থানান্তর ও ছাড়পত্র' : 'Transfer Certificate (ছাড়পত্র)', 'linear-gradient(135deg,#065f46,#059669)'); ?>
                            </div>
                            <div class="tc-meta-strip" style="border-color:#a7f3d0;">
                                <span><?php echo $g_lang === 'bn' ? 'রেজিঃ/ক্রমিক নং' : 'Serial No.'; ?>: <?php echo tcv($ctx['serial_no']); ?></span>
                                <span><?php echo $g_lang === 'bn' ? 'তারিখ' : 'Date'; ?>: <?php echo date('d F, Y'); ?></span>
                            </div>
                            <div class="tc-narrative my-2"><?php echo $ctx['body']; ?></div>
                            <div class="d-flex justify-content-between align-items-end mt-auto">
                                <div><?php echo dt_gold_seal_svg('MADRASAH SEAL', 72); ?></div>
                                <div class="flex-grow-1 ps-3"><?php echo dt_render_signature_bar($active_signs, '#065f46', $sig_img_src); ?></div>
                            </div>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => 'mt-2']); ?>
                        </div>

                    <?php elseif ($style === 'tc_cambridge_intl'): ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.04); } ?>
                        <div class="tc-inner" style="padding:12mm 15mm;">
                            <div class="tc-cam-top">
                                <div class="d-flex align-items-center gap-3">
                                    <?php if ($logo_src !== ''): ?><img src="<?php echo tcv($logo_src); ?>" style="max-height:54px;background:#fff;padding:4px;border-radius:6px;object-fit:contain;"><?php endif; ?>
                                    <div>
                                        <h3><?php echo tcv($inst_name); ?></h3>
                                        <p><?php echo tcv($addr_line); ?><?php echo !empty($inst['eiin_no']) ? ' | Reg/Code: ' . tcv($inst['eiin_no']) : ''; ?></p>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div style="font-size:12px;font-weight:800;letter-spacing:1.2px;color:#fbbf24;">LEAVING &amp; MIGRATION</div>
                                    <div style="font-size:11px;color:#cbd5e1;"><?php echo tcv($ctx['serial_no']); ?></div>
                                </div>
                            </div>
                            <div class="d-flex justify-content-between align-items-center my-3 gap-3">
                                <div>
                                    <h4 class="fw-bold mb-1" style="color:#0f172a;font-family:'Playfair Display',Georgia,serif;"><?php echo tcv($ctx['title']); ?></h4>
                                    <div class="small text-muted">Issued on <?php echo date('d F, Y'); ?> &bull; Academic Session <?php echo tcv($st['session_name'] ?? '-'); ?></div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 60); endif; ?>
                                    <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?>
                                        <div class="tc-photo-frame" style="width:66px;height:78px;"><img src="<?php echo tcv($ctx['stu_photo']); ?>" alt=""></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php
                            $stat_rows = [
                                ['1. Candidate Full Name', trim(($st['name_en'] ?? '') . ($st['name_bn'] ? ' (' . $st['name_bn'] . ')' : ''))],
                                ['2. Student ID / Roll No.', ($st['student_id'] ?? '-') . ' / Roll: ' . ($st['roll_no'] ?? '-')],
                                ['3. Father & Mother Name', ($st['father_name'] ?? '-') . ' & ' . ($st['mother_name'] ?? '-')],
                                ['4. Date of Birth & Nationality', ($st['dob'] ?? '-') . ' / ' . ($st['nationality'] ?? 'Bangladeshi')],
                                ['5. Entry Date & Initial Grade', $admit_date . ' (Class: ' . $first_class . ')'],
                                ['6. Last Grade & Section', ($st['class_name'] ?? '-') . (!empty($st['section_name']) ? ' — ' . $st['section_name'] : '')],
                                ['7. Examination Performance', $exam_res_str],
                                ['8. Financial Dues & Conduct', 'Cleared in Full — Conduct: Exemplary'],
                            ];
                            ?>
                            <table class="tc-stat-table mb-3">
                                <?php foreach ($stat_rows as $sr): ?>
                                    <tr><th><?php echo tcv($sr[0]); ?></th><td><?php echo tcv(strip_tags((string) $sr[1])); ?></td></tr>
                                <?php endforeach; ?>
                            </table>
                            <div class="tc-narrative" style="font-size:13px;line-height:1.8;"><?php echo $ctx['body']; ?></div>
                            <?php echo dt_render_signature_bar($active_signs, '#0f172a', $sig_img_src); ?>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => 'mt-2']); ?>
                        </div>

                    <?php else: /* custom pre-printed stationery */ ?>
                        <?php if (!empty($config['custom_template_path'])): ?>
                            <img src="../<?php echo tcv($config['custom_template_path']); ?>" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;">
                        <?php endif; ?>
                        <div style="position:relative;z-index:2;width:100%;height:100%;min-height:inherit;">
                            <?php if (!empty($pos['header_visible'])): ?>
                                <div style="position:absolute;top:<?php echo (float) $pos['header_top']; ?>in;left:<?php echo (float) $pos['header_left']; ?>in;right:<?php echo (float) $pos['header_left']; ?>in;text-align:center;">
                                    <?php echo $render_header('#1e3a8a'); ?>
                                </div>
                            <?php endif; ?>
                            <div style="position:absolute;top:<?php echo (float) $pos['title_top']; ?>in;left:0;right:0;text-align:center;font-size:18px;font-weight:800;text-decoration:underline;"><?php echo tcv($ctx['title']); ?></div>
                            <div style="position:absolute;top:<?php echo (float) $pos['date_top']; ?>in;right:<?php echo (float) $pos['date_right']; ?>in;font-size:12px;">Serial: <?php echo tcv($ctx['serial_no']); ?> | Date: <?php echo date('d F, Y'); ?></div>
                            <div style="position:absolute;top:<?php echo (float) $pos['body_top']; ?>in;left:<?php echo (float) $pos['body_left']; ?>in;width:<?php echo (float) $pos['body_width']; ?>in;" class="tc-narrative"><?php echo $ctx['body']; ?></div>
                            <div style="position:absolute;top:<?php echo (float) $pos['sign_top']; ?>in;left:<?php echo (float) $pos['sign_left']; ?>in;text-align:center;font-size:12px;">
                                <div style="border-top:1px solid #333;width:185px;padding-top:4px;"><?php echo tcv($active_signs[count($active_signs) - 1]); ?></div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach;
        endif;
    endif;
    if (!empty($students) && $show_qr) {
        echo dt_qr_script();
    }
    ?>

<?php else: ?>
    <?php
    $tc_err = $_SESSION['tc_err'] ?? '';
    $tc_msg = $_SESSION['tc_msg'] ?? '';
    unset($_SESSION['tc_err'], $_SESSION['tc_msg']);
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
        <?php if ($tc_msg): ?><div class="alert alert-success py-2"><?php echo tcv($tc_msg); ?></div><?php endif; ?>
        <?php if ($tc_err): ?><div class="alert alert-danger py-2"><?php echo tcv($tc_err); ?></div><?php endif; ?>
        <div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 py-2 mb-3">
            <div class="small">
                <i class="fa-solid fa-file-pen me-1"></i>
                <strong>১৮-পয়েন্ট এডিটেবল অফিশিয়াল TC ও টিসি প্রাপ্তদের সংরক্ষিত তালিকা:</strong> একজন করে শিক্ষার্থীর সকল তথ্য এডিট করে টিসি সেভ ও প্রিন্ট করতে Academic Module ব্যবহার করুন।
            </div>
            <div class="d-flex gap-2">
                <a href="index.php?page=academic_transfer_certificate&view=create" class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-plus me-1"></i> নতুন এডিটেবল টিসি</a>
                <a href="index.php?page=academic_transfer_certificate&view=list" class="btn btn-sm btn-primary fw-bold"><i class="fa-solid fa-table-list me-1"></i> টিসি প্রাপ্তদের তালিকা</a>
            </div>
        </div>

        <form method="POST" action="index.php?page=print_transfer_certificate" id="certConfigForm">
            <?php echo csrf_field(); ?>
            <div class="row g-2">
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Session <span class="text-danger">*</span></label>
                    <select name="session_id" id="lpSession" class="form-select" required onchange="updateLivePreview()">
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo tcv($s['session_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="tcClassSelect" class="form-select" required onchange="filterTcSections(); filterTcShifts(); updateLivePreview();">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo tcv($c['class_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Shift <span class="text-danger">*</span></label>
                    <select name="shift_id" id="tcShiftSelect" class="form-select" required disabled onchange="filterTcSections();">
                        <option value="">Select Class first</option>
                        <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>" data-classes="<?php echo tcv(implode(',', $tc_class_shifts[$sh['id']] ?? [])); ?>" hidden><?php echo tcv($sh['shift_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Section <span class="text-danger">*</span></label>
                    <select name="section_id" id="tcSectionSelect" class="form-select" required disabled>
                        <option value="">Select Class first</option>
                        <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" hidden><?php echo tcv($sec['section_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Student <span class="text-danger">*</span></label>
                    <div class="position-relative">
                        <input type="text" id="tcStudentSearch" class="form-control" placeholder="একজন সিলেক্ট করুন (ID/Name/Roll)" autocomplete="off" value="">
                        <input type="hidden" name="student_row_id" id="lpStudent" value="">
                        <div id="tcStudentDropdown" class="list-group position-absolute w-100" style="z-index:1000; max-height:240px; overflow-y:auto; display:none; top:100%;"></div>
                    </div>
                    <?php
                    $tc_stu_where = ['students.is_current = 1'];
                    $tc_stu_params = [];
                    branch_apply_filter($tc_stu_where, $tc_stu_params, 'students.branch_id');
                    $tc_stu_stmt = $pdo->prepare(
                        "SELECT students.id, students.name_en, students.name_bn, students.student_id, students.roll_no,
                                students.class_id, students.section_id, students.shift_id, students.father_name,
                                students.mother_name, students.dob, students.gender, students.present_address, students.permanent_address,
                                academic_classes.class_name, academic_sessions.session_name
                         FROM students
                         LEFT JOIN academic_classes ON academic_classes.id = students.class_id
                         LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
                         WHERE " . implode(' AND ', $tc_stu_where) . " ORDER BY students.name_en ASC LIMIT 2000"
                    );
                    $tc_stu_stmt->execute($tc_stu_params);
                    $all_students = $tc_stu_stmt->fetchAll();
                    ?>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Language / ভাষা</label>
                    <select name="language" id="lpLanguage" class="form-select" onchange="updateLivePreview()">
                        <option value="en">English (ইংরেজি)</option>
                        <option value="bn">বাংলা (Bangla)</option>
                    </select>
                </div>
            </div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-outline-secondary" onclick="toggleTemplatePanel()"><i class="fa-solid fa-sliders"></i> Studio Options</button>
                <button type="submit" name="generate_certificate" class="btn btn-primary fw-bold" style="background-color:#1e3a8a;"><i class="fa-solid fa-print"></i> Generate &amp; Print</button>
            </div>
        </form>

        <div class="row mt-4 g-3">
            <div class="col-lg-7">
                <style>
                    .live-preview-wrap { display:flex; justify-content:center; align-items:center; background:#eef1f5; padding:22px; border-radius:10px; min-height:460px; }
                    #livePreviewPage {
                        width: 100%; max-width: 480px; aspect-ratio: 0.707; background:#fff; position:relative;
                        box-shadow: 0 4px 18px rgba(15,23,42,0.16); font-family: Georgia, serif; overflow:hidden; transition: all .25s ease;
                    }
                    #livePreviewPage.lp-landscape { max-width: 640px; aspect-ratio: 1.414; }
                    #livePreviewPage.lp-grayscale { filter: grayscale(100%) contrast(108%); }
                    #livePreviewPage .lp-watermark { position:absolute; top:52%; left:50%; transform:translate(-50%,-50%); max-width:38%; max-height:38%; opacity:0.08; object-fit:contain; pointer-events:none; }
                    #livePreviewPage .lp-content { position:relative; z-index:2; padding: 7%; height:100%; display:flex; flex-direction:column; box-sizing:border-box; }
                    #livePreviewPage .lp-header { text-align:center; }
                    #livePreviewPage .lp-header h5 { font-weight:800; color:#1e3a8a; margin:3px 0 0; font-size:14px; }
                    #livePreviewPage .lp-header p { font-size:9.5px; color:#64748b; margin:0; }
                    #livePreviewPage .lp-ribbon { display:inline-block; padding:3px 16px; border-radius:6px; background:linear-gradient(135deg,#1d4ed8,#1e3a8a); color:#fff; font-weight:700; font-size:11px; margin:8px auto 6px; }
                    #livePreviewPage .lp-body { font-size:10.5px; line-height:1.75; color:#1e293b; text-align:justify; margin-top:6px; }
                    #livePreviewPage .lp-sign { margin-top:auto; display:flex; justify-content:space-between; font-size:9.5px; padding-top:16px; }
                    #livePreviewPage .lp-sign div { border-top:1px dashed #334155; padding-top:3px; min-width:85px; text-align:center; }
                </style>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted"><i class="fa-solid fa-eye"></i> লাইভ আর্কিটেকচার প্রিভিউ</span>
                    <span id="lpFormatBadge" class="badge bg-primary-subtle text-primary border border-primary-subtle">Portrait A4</span>
                </div>
                <div class="live-preview-wrap">
                    <div id="livePreviewPage">
                        <div id="lpBorderLayer"></div>
                        <?php if ($logo_src !== ''): ?><img src="<?php echo tcv($logo_src); ?>" class="lp-watermark" id="lpWatermark"><?php endif; ?>
                        <div class="lp-content">
                            <div class="lp-header" id="lpHeader">
                                <?php if ($logo_src !== ''): ?><img src="<?php echo tcv($logo_src); ?>" style="max-height:32px;object-fit:contain;"><br><?php endif; ?>
                                <h5><?php echo tcv($inst_name); ?></h5>
                                <p><?php echo tcv($addr_line); ?></p>
                            </div>
                            <div class="text-center"><span class="lp-ribbon" id="lpTitle">Transfer Certificate</span></div>
                            <div class="d-flex justify-content-between small text-muted" style="font-size:9.5px;">
                                <span>Serial: TC/<?php echo date('Y'); ?>/0001</span>
                                <span>Date: <?php echo date('d/m/Y'); ?></span>
                            </div>
                            <div class="lp-body" id="lpBody">শিক্ষার্থী নির্বাচন করুন প্রিভিউ দেখতে...</div>
                            <div class="lp-sign">
                                <div>Office / Class Teacher</div>
                                <div id="lpSignLabel">Headmaster / Principal</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5" id="templateOptionsPanel">
                <div class="card-custom">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-palette me-1 text-primary"></i> Transfer Certificate Studio</h6>
                    <form method="POST" action="index.php?page=print_transfer_certificate" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <style>
                            .tpl-card { display:flex; align-items:flex-start; gap:10px; padding:9px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:8px; cursor:pointer; background:#fff; }
                            .tpl-card:hover { border-color:#93c5fd; background:#f8fafc; }
                            .tpl-card.tpl-selected { border-color:#1d4ed8; border-width:2px; background:#eff6ff; }
                            .tpl-mini { width:54px; height:42px; border:1px solid #cbd5e1; border-radius:4px; background:#fff; position:relative; flex-shrink:0; overflow:hidden; }
                            .tpl-mini.mini-port { width:36px; height:48px; margin:0 9px; }
                        </style>

                        <div style="max-height:320px; overflow-y:auto; padding-right:4px;" class="mb-3">
                        <?php foreach ($tc_templates as $tkey => $tmeta):
                            $sel = $active_style === $tkey;
                            $is_l = ($tmeta['orientation'] ?? 'portrait') === 'landscape';
                            ?>
                            <label class="tpl-card <?php echo $sel ? 'tpl-selected' : ''; ?>">
                                <input type="radio" class="mt-1" name="template_style" value="<?php echo tcv($tkey); ?>" <?php echo $sel ? 'checked' : ''; ?>
                                    onclick="document.querySelectorAll('.tpl-card').forEach(c=>c.classList.remove('tpl-selected'));this.closest('.tpl-card').classList.add('tpl-selected');tcUpdatePreviewMode('<?php echo tcv($tkey); ?>','<?php echo tcv($tmeta['orientation']); ?>');">
                                <div class="tpl-mini <?php echo $is_l ? '' : 'mini-port'; ?>">
                                    <?php if ($tkey === 'tc_mohakali_flagship'): ?>
                                        <div style="position:absolute;inset:2px;border:1.5px solid #b45309;"></div>
                                        <div style="position:absolute;top:12px;left:5px;right:5px;height:4px;background:#1d4ed8;border-radius:2px;"></div>
                                    <?php elseif ($tkey === 'tc_counterfoil_split'): ?>
                                        <div style="position:absolute;top:2px;left:2px;right:2px;height:11px;border:1px solid #334155;background:#f1f5f9;"></div>
                                        <div style="position:absolute;top:16px;left:0;right:0;border-top:1px dashed #64748b;"></div>
                                        <div style="position:absolute;top:20px;left:2px;right:2px;bottom:2px;border:1px solid #1e3a8a;"></div>
                                    <?php elseif ($tkey === 'tc_landscape_prestige'): ?>
                                        <div style="position:absolute;inset:2px;border:2px solid #1e3a8a;outline:1px solid #b45309;outline-offset:-3px;"></div>
                                        <div style="position:absolute;top:12px;left:5px;width:12px;height:20px;background:#e2e8f0;"></div>
                                    <?php elseif ($tkey === 'tc_madrasah_bilingual'): ?>
                                        <div style="position:absolute;inset:2px;border:2px solid #065f46;"></div>
                                        <div style="position:absolute;top:6px;left:8px;right:8px;height:3px;background:#d97706;"></div>
                                    <?php elseif ($tkey === 'tc_cambridge_intl'): ?>
                                        <div style="position:absolute;top:0;left:0;right:0;height:8px;background:#0f172a;border-bottom:1.5px solid #b45309;"></div>
                                    <?php elseif ($tkey === 'tc_compact_slip'): ?>
                                        <div style="position:absolute;top:2px;left:2px;right:2px;height:18px;border:1px solid #1e3a8a;"></div>
                                        <div style="position:absolute;bottom:2px;left:2px;right:2px;height:18px;border:1px solid #1e3a8a;"></div>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <div class="small fw-bold text-dark"><?php echo tcv($tmeta['name']); ?></div>
                                    <span class="badge bg-light text-secondary border" style="font-size:10px;"><?php echo tcv($tmeta['badge']); ?></span>
                                    <div class="text-muted" style="font-size:10.5px;line-height:1.35;margin-top:2px;"><?php echo tcv($tmeta['desc']); ?></div>
                                </div>
                            </label>
                        <?php endforeach; ?>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small fw-bold mb-0">Paper Size</label>
                                <select name="paper_size" id="tcPaperSelect" class="form-select form-select-sm" onchange="tcSyncOrientationPreview()">
                                    <?php foreach (['A4', 'Letter', 'Legal'] as $ps): ?>
                                        <option value="<?php echo $ps; ?>" <?php echo strtoupper($cur_paper) === strtoupper($ps) ? 'selected' : ''; ?>><?php echo $ps; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-bold mb-0">Orientation</label>
                                <select name="orientation" id="tcOriSelect" class="form-select form-select-sm" onchange="tcSyncOrientationPreview()">
                                    <option value="auto" <?php echo $cur_ori === 'auto' ? 'selected' : ''; ?>>Template Default (Auto)</option>
                                    <option value="portrait" <?php echo $cur_ori === 'portrait' ? 'selected' : ''; ?>>Portrait</option>
                                    <option value="landscape" <?php echo $cur_ori === 'landscape' ? 'selected' : ''; ?>>Landscape</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-bold mb-0">Color Mode</label>
                                <select name="color_mode" id="tcColorSelect" class="form-select form-select-sm" onchange="tcSyncOrientationPreview()">
                                    <option value="color" <?php echo $cur_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                                    <option value="grayscale" <?php echo $cur_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-bold mb-0">Margins</label>
                                <select name="page_margin" class="form-select form-select-sm">
                                    <?php foreach (['normal' => 'Normal (8mm)', 'narrow' => 'Narrow (5mm)', 'wide' => 'Wide (14mm)', 'none' => 'None (0mm)'] as $mk => $ml): ?>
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
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tcShowPhoto" name="show_student_photo" <?php echo $cur_photo ? 'checked' : ''; ?>><label class="form-check-label small" for="tcShowPhoto">Photo</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tcShowQr" name="show_qr_code" <?php echo $cur_qr ? 'checked' : ''; ?>><label class="form-check-label small" for="tcShowQr">QR Verify</label></div>
                            <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tcShowWm" name="show_watermark" <?php echo $cur_wm ? 'checked' : ''; ?> onchange="tcSyncOrientationPreview()"><label class="form-check-label small" for="tcShowWm">Watermark</label></div>
                        </div>

                        <?php
                        $tc_pow_can = erp_branding_can_school_toggle('certificate_suite');
                        $tc_pow_eff = erp_branding_resolve_show('certificate_suite', !isset($config['show_powered_by']) || !empty($config['show_powered_by']));
                        ?>
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="tcShowPowered" name="show_powered_by" <?php echo $tc_pow_eff ? 'checked' : ''; ?> <?php echo !$tc_pow_can ? 'disabled' : ''; ?>>
                            <label class="form-check-label small" for="tcShowPowered">Powered by TechTeam দেখাও<?php echo !$tc_pow_can ? ' (Locked)' : ''; ?></label>
                        </div>

                        <div class="mb-2">
                            <label class="form-label small mb-1">Custom Stationery Image (jpg/png, max 3MB)</label>
                            <div class="d-flex gap-2">
                                <input type="file" name="custom_template" class="form-control form-control-sm" accept=".jpg,.jpeg,.png">
                                <?php if (!empty($config['custom_template_path']) && perm_can_delete($pdo, 'print_transfer_certificate')): ?>
                                    <button type="submit" name="remove_tc_custom_template" class="btn btn-sm btn-outline-danger" onclick="return confirm('কাস্টম টেমপ্লেট মুছতে চান?');">Remove</button>
                                <?php endif; ?>
                            </div>
                        </div>

                        <details class="mb-2">
                            <summary class="small fw-bold" style="cursor:pointer;">Custom Stationery Positions (ইঞ্চিতে)</summary>
                            <div class="form-check form-switch mt-2 mb-2">
                                <input class="form-check-input" type="checkbox" id="posHeaderVisible" name="pos_header_visible" <?php echo $saved_positions['header_visible'] ? 'checked' : ''; ?>>
                                <label class="form-check-label small" for="posHeaderVisible">Header প্রিন্ট করুন</label>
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
                                        <input type="number" step="0.05" name="pos_<?php echo $key; ?>" class="form-control form-control-sm" value="<?php echo tcv($saved_positions[$key]); ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>

                        <?php if (perm_can_edit($pdo, 'print_transfer_certificate')): ?>
                        <div class="text-center mt-3">
                            <button type="submit" name="save_template_settings" class="btn btn-success btn-sm px-4 fw-bold"><i class="fa-solid fa-floppy-disk me-1"></i> Save Studio Settings</button>
                        </div>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

    <script>
        const tcTplDefaultOri = <?php echo json_encode(array_map(static fn($m) => $m['orientation'], $tc_templates)); ?>;
        let tcCurStyle = <?php echo json_encode($active_style); ?>;

        function filterTcSections() {
            const classId = document.getElementById('tcClassSelect').value;
            const shiftId = document.getElementById('tcShiftSelect').value;
            const select = document.getElementById('tcSectionSelect');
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
        function filterTcShifts() {
            const classId = document.getElementById('tcClassSelect').value;
            const select = document.getElementById('tcShiftSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classesList = (opt.dataset.classes || '').split(',').filter(Boolean);
                opt.hidden = !!classId && classesList.length > 0 && !classesList.includes(classId);
            });
            select.options[0].textContent = classId ? 'Select Shift' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) { select.value = ''; }
        }
        filterTcSections();
        filterTcShifts();

        function toggleTemplatePanel() {
            const panel = document.getElementById('templateOptionsPanel');
            panel.style.display = (panel.style.display === 'none') ? '' : 'none';
        }

        const tcAllStudents = <?php echo json_encode(array_map(function ($s) {
            return [
                'id' => (int) $s['id'], 'name_en' => $s['name_en'], 'name_bn' => $s['name_bn'],
                'sid' => $s['student_id'], 'roll' => $s['roll_no'],
                'class_id' => (int) $s['class_id'], 'section_id' => (int) $s['section_id'], 'shift_id' => (int) $s['shift_id'],
                'father' => $s['father_name'], 'mother' => $s['mother_name'], 'dob' => $s['dob'],
                'gender' => $s['gender'] ?? '', 'addr' => tc_student_address($s),
                'class' => $s['class_name'], 'session' => $s['session_name'],
            ];
        }, $all_students), JSON_UNESCAPED_UNICODE); ?>;
        let tcSelectedStudent = null;
        const tcSearchInput = document.getElementById('tcStudentSearch');
        const tcHiddenId = document.getElementById('lpStudent');
        const tcDropdown = document.getElementById('tcStudentDropdown');
        const tcClassSelect = document.getElementById('tcClassSelect');
        const tcSectionSelect = document.getElementById('tcSectionSelect');
        const tcShiftSelect = document.getElementById('tcShiftSelect');

        function tcEsc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }
        function tcMatchingStudents() {
            const cid = tcClassSelect.value, sid = tcSectionSelect.value, shid = tcShiftSelect.value;
            const q = tcSearchInput.value.trim().toLowerCase();
            return tcAllStudents.filter(s => (!cid || String(s.class_id) === cid) && (!sid || String(s.section_id) === sid) && (!shid || String(s.shift_id) === shid)
                && (q === '' || (s.name_en || '').toLowerCase().includes(q) || (s.name_bn || '').toLowerCase().includes(q) || (s.sid || '').toLowerCase().includes(q) || (s.roll || '').toLowerCase().includes(q)));
        }
        function tcRenderDropdown() {
            const m = tcMatchingStudents().slice(0, 50);
            let h = '';
            if (!m.length) {
                h = '<div class="list-group-item text-muted small">কোনো শিক্ষার্থী পাওয়া যায়নি</div>';
            }
            m.forEach(s => {
                const lbl = tcEsc(s.sid) + ' — ' + tcEsc(s.name_en);
                h += '<button type="button" class="list-group-item list-group-item-action" data-id="' + s.id + '" data-label="' + lbl.replace(/"/g, '&quot;') + '">' + lbl + (s.roll ? ' (Roll: ' + tcEsc(s.roll) + ')' : '') + '</button>';
            });
            tcDropdown.innerHTML = h; tcDropdown.style.display = 'block';
        }
        tcSearchInput.addEventListener('focus', () => { tcRenderDropdown(); });
        tcSearchInput.addEventListener('input', tcRenderDropdown);
        [tcClassSelect, tcSectionSelect, tcShiftSelect].forEach(el => el.addEventListener('change', () => { tcHiddenId.value = ''; tcSelectedStudent = null; tcSearchInput.value = ''; updateLivePreview(); }));
        tcDropdown.addEventListener('click', e => {
            const btn = e.target.closest('button[data-id]'); if (!btn) return;
            const id = btn.dataset.id; tcHiddenId.value = id;
            tcSelectedStudent = id === '' ? null : (tcAllStudents.find(s => String(s.id) === id) || null);
            tcSearchInput.value = id === '' ? '' : btn.dataset.label;
            tcDropdown.style.display = 'none'; updateLivePreview();
        });
        document.addEventListener('click', e => { if (!tcDropdown.contains(e.target) && e.target !== tcSearchInput) tcDropdown.style.display = 'none'; });

        function tcPronounsJs(g) {
            const v = (g || '').trim().toLowerCase();
            if (v === 'female' || v === 'f') return { title: 'Ms.', rel: 'daughter', s: 'she', S: 'She', p: 'her', P: 'Her', o: 'her', bn: 'ছাত্রী' };
            if (v === 'male' || v === 'm') return { title: 'Mr.', rel: 'son', s: 'he', S: 'He', p: 'his', P: 'His', o: 'him', bn: 'ছাত্র' };
            return { title: 'Mr./Ms.', rel: 'son/daughter', s: 'he/she', S: 'He/She', p: 'his/her', P: 'His/Her', o: 'him/her', bn: 'ছাত্র/ছাত্রী' };
        }
        function updateLivePreview() {
            const lang = document.getElementById('lpLanguage').value;
            document.getElementById('lpTitle').textContent = lang === 'bn' ? 'স্থানান্তর সনদপত্র' : 'Transfer Certificate';
            document.getElementById('lpSignLabel').textContent = lang === 'bn' ? 'প্রধান শিক্ষকের স্বাক্ষর' : 'Headmaster / Principal';
            if (!tcSelectedStudent) {
                document.getElementById('lpBody').textContent = lang === 'bn' ? 'শিক্ষার্থী নির্বাচন করুন প্রিভিউ দেখতে...' : 'Select a student to preview...';
                return;
            }
            const s = tcSelectedStudent, pr = tcPronounsJs(s.gender);
            const addr = s.addr ? (lang === 'bn' ? `, ঠিকানা: <b>${tcEsc(s.addr)}</b>` : `, resident of <b>${tcEsc(s.addr)}</b>`) : '';
            document.getElementById('lpBody').innerHTML = lang === 'bn'
                ? `এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>${tcEsc(s.name_en)}</b>, পিতা: <b>${tcEsc(s.father)}</b>, মাতা: <b>${tcEsc(s.mother)}</b>${addr} — এই প্রতিষ্ঠানের শ্রেণি <b>${tcEsc(s.class)}</b>, শিক্ষাবর্ষ <b>${tcEsc(s.session)}</b>-এর নিয়মিত ${pr.bn} ছিল (আইডি: <b>${tcEsc(s.sid)}</b>, জন্ম তারিখ: <b>${tcEsc(s.dob)}</b>)। সকল পাওনা পরিশোধিত।`
                : `This is to certify that ${pr.title} <b>${tcEsc(s.name_en)}</b>, ${pr.rel} of Mr. <b>${tcEsc(s.father)}</b> and Mrs. <b>${tcEsc(s.mother)}</b>${addr}, was a regular student of Class <b>${tcEsc(s.class)}</b>, Session <b>${tcEsc(s.session)}</b> (ID: <b>${tcEsc(s.sid)}</b>, DOB: <b>${tcEsc(s.dob)}</b>). ${pr.S} has cleared all dues and bears good moral character.`;
        }

        function tcUpdatePreviewMode(style, defaultOri) {
            tcCurStyle = style;
            tcSyncOrientationPreview();
        }

        function tcSyncOrientationPreview() {
            const page = document.getElementById('livePreviewPage');
            const layer = document.getElementById('lpBorderLayer');
            const wm = document.getElementById('lpWatermark');
            const badge = document.getElementById('lpFormatBadge');
            const paper = document.getElementById('tcPaperSelect').value;
            const oriSel = document.getElementById('tcOriSelect').value;
            const colorSel = document.getElementById('tcColorSelect').value;
            const wmChecked = document.getElementById('tcShowWm').checked;

            const effOri = oriSel === 'auto' ? (tcTplDefaultOri[tcCurStyle] || 'portrait') : oriSel;
            page.classList.toggle('lp-landscape', effOri === 'landscape');
            page.classList.toggle('lp-grayscale', colorSel === 'grayscale');
            if (wm) wm.style.display = (wmChecked && tcCurStyle !== 'custom') ? '' : 'none';
            badge.textContent = (effOri === 'landscape' ? 'Landscape' : 'Portrait') + ' ' + paper;

            let html = '';
            if (tcCurStyle === 'tc_mohakali_flagship') {
                html = '<div style="position:absolute;inset:3%;border:2.5px solid #a16207;"></div><div style="position:absolute;inset:5%;border:1px solid #eab308;"></div>';
            } else if (tcCurStyle === 'tc_counterfoil_split') {
                html = '<div style="position:absolute;top:3%;left:4%;right:4%;height:20%;border:1px solid #334155;background:#f8fafc;"></div><div style="position:absolute;top:27%;left:4%;right:4%;border-top:1.5px dashed #64748b;"></div><div style="position:absolute;top:31%;left:4%;right:4%;bottom:3%;border:1.5px solid #1e3a8a;"></div>';
            } else if (tcCurStyle === 'tc_landscape_prestige') {
                html = '<div style="position:absolute;inset:3%;border:3px solid #1e3a8a;"></div><div style="position:absolute;inset:5%;border:1px dashed #b45309;"></div>';
            } else if (tcCurStyle === 'tc_madrasah_bilingual') {
                html = '<div style="position:absolute;inset:3%;border:2.5px solid #065f46;border-radius:6px;"></div><div style="position:absolute;inset:5%;border:1px solid #d97706;"></div>';
            } else if (tcCurStyle === 'tc_cambridge_intl') {
                html = '<div style="position:absolute;top:0;left:0;right:0;height:10%;background:#0f172a;border-bottom:3px solid #b45309;"></div>';
            } else if (tcCurStyle === 'tc_compact_slip') {
                html = '<div style="position:absolute;top:3%;left:4%;right:4%;height:44%;border:1px solid #1e3a8a;"></div><div style="position:absolute;top:50%;left:4%;right:4%;border-top:1.5px dashed #64748b;"></div><div style="position:absolute;bottom:3%;left:4%;right:4%;height:44%;border:1px solid #1e3a8a;"></div>';
            }
            layer.innerHTML = html;
        }

        tcSyncOrientationPreview();
        updateLivePreview();
    </script>
    </div>
<?php endif; ?>
