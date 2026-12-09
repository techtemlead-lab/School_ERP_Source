<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_student_testimonial')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_student_testimonial.php - Enterprise Multi-Size Student Testimonial Suite
require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

function tsv($val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function tst_pronouns(?string $gender): array
{
    $g = strtolower(trim((string) ($gender ?? '')));
    if (in_array($g, ['female', 'f', 'girl', 'woman'], true)) {
        return [
            'title' => 'Ms.', 'relation' => 'daughter',
            'subj' => 'she', 'Subj' => 'She',
            'poss' => 'her', 'Poss' => 'Her', 'obj' => 'her',
            'bn_title' => 'জনাবা', 'bn_stu' => 'ছাত্রী', 'bn_child' => 'কন্যা',
        ];
    }
    if (in_array($g, ['male', 'm', 'boy', 'man'], true)) {
        return [
            'title' => 'Mr.', 'relation' => 'son',
            'subj' => 'he', 'Subj' => 'He',
            'poss' => 'his', 'Poss' => 'His', 'obj' => 'him',
            'bn_title' => 'জনাব', 'bn_stu' => 'ছাত্র', 'bn_child' => 'পুত্র',
        ];
    }
    return [
        'title' => 'Mr./Ms.', 'relation' => 'son/daughter',
        'subj' => 'he/she', 'Subj' => 'He/She',
        'poss' => 'his/her', 'Poss' => 'His/Her', 'obj' => 'him/her',
        'bn_title' => 'জনাব/জনাবা', 'bn_stu' => 'ছাত্র/ছাত্রী', 'bn_child' => 'সন্তান',
    ];
}

function tst_normalize_template(?string $style): string
{
    $s = trim((string) ($style ?? ''));
    $legacy_map = [
        'classic'              => 'tst_mohakali_flagship',
        'institutional_ribbon' => 'tst_mohakali_flagship',
        'modern'               => 'tst_modern_corporate',
        'elegant'              => 'tst_cadet_academic',
        'royal_guilloche'      => 'tst_cadet_academic',
        'cambridge_serif'      => 'tst_landscape_cambridge',
    ];
    if (isset($legacy_map[$s])) {
        $s = $legacy_map[$s];
    }
    $valid = dt_tst_templates();
    return array_key_exists($s, $valid) ? $s : 'tst_mohakali_flagship';
}

function tst_result_badge(PDO $pdo, array $student): ?array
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
    $agg_type = $pdo->query("SELECT aggregate_result_type FROM exam_result_settings WHERE id = 1")->fetchColumn() ?: 'Terms Wise Percentage';
    $agg = rc_aggregate_terms_result($pdo, $student_row_id, $term_ids, $class_id, $agg_type, $grade_bands);
    if (!$agg['per_term']) {
        return null;
    }
    return ['gpa' => $agg['final_gpa'], 'gl' => $agg['final_gl'], 'fail' => $agg['final_fail']];
}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

dt_ensure_doc_settings_table($pdo, 'testimonial_settings', 'tst_mohakali_flagship');
foreach ([
    'show_header' => 'TINYINT(1) NOT NULL DEFAULT 1',
    'show_footer' => 'TINYINT(1) NOT NULL DEFAULT 1',
] as $ex_col => $ex_def) {
    try {
        if (!$pdo->query("SHOW COLUMNS FROM testimonial_settings LIKE '{$ex_col}'")->fetch()) {
            $pdo->exec("ALTER TABLE testimonial_settings ADD COLUMN `{$ex_col}` {$ex_def}");
        }
    } catch (Throwable $e) {}
}

$tst_templates = dt_tst_templates();
$view = $_GET['view'] ?? 'config';

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll();
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections ORDER BY section_name ASC")->fetchAll();
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts ORDER BY shift_name ASC")->fetchAll();

$tst_class_shifts = [];
foreach ($sections as $sec) {
    if ($sec['shift_id']) {
        $tst_class_shifts[(int) $sec['shift_id']][] = (int) $sec['class_id'];
    }
}

$tst_stu_where = ['students.is_current = 1'];
$tst_stu_params = [];
branch_apply_filter($tst_stu_where, $tst_stu_params, 'students.branch_id');
$tst_stu_stmt = $pdo->prepare(
    "SELECT students.id, students.name_en, students.student_id, students.roll_no, students.class_id,
            students.section_id, students.shift_id, students.father_name, students.mother_name,
            students.dob, students.gender, academic_classes.class_name, academic_sessions.session_name
     FROM students
     LEFT JOIN academic_classes ON academic_classes.id = students.class_id
     LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
     WHERE " . implode(' AND ', $tst_stu_where) . " ORDER BY students.name_en ASC LIMIT 2000"
);
$tst_stu_stmt->execute($tst_stu_params);
$all_students = $tst_stu_stmt->fetchAll();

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

function tst_handle_template_upload(string $field): array
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'path' => null, 'error' => 'কোনো ফাইল আপলোড করা হয়নি।'];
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
    $upload_dir = tenant_upload_abs(__DIR__ . '/..', 'testimonial_templates');
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $random_name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $upload_dir . $random_name)) {
        return ['ok' => false, 'path' => null, 'error' => 'ফাইল সেভ করা যায়নি।'];
    }
    return ['ok' => true, 'path' => tenant_upload_rel('testimonial_templates') . '/' . $random_name, 'error' => null];
}

// ---- Save Testimonial Studio Settings ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_testimonial_settings'])) {
    if (!perm_can_edit($pdo, 'print_student_testimonial')) {
        $_SESSION['tst_err'] = 'আপনার টেস্টিমোনিয়াল সেটিংস পরিবর্তনের অনুমতি নেই।';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tst_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $tpl = tst_normalize_template($_POST['template_style'] ?? 'tst_mohakali_flagship');
        $existing = $pdo->query("SELECT custom_template_path, show_powered_by FROM testimonial_settings WHERE id = 1")->fetch();
        $uploaded_custom = null;
        if ($tpl === 'custom' && isset($_FILES['custom_template_image']) && $_FILES['custom_template_image']['error'] !== UPLOAD_ERR_NO_FILE) {
            $up = tst_handle_template_upload('custom_template_image');
            if ($up['ok']) {
                $uploaded_custom = $up['path'];
            } else {
                $_SESSION['tst_err'] = $up['error'];
                header('Location: index.php?page=print_student_testimonial');
                exit();
            }
        }
        if ($tpl === 'custom' && empty($existing['custom_template_path']) && !$uploaded_custom) {
            $tpl = 'tst_mohakali_flagship';
        }
        $paper_size = in_array(strtoupper((string) ($_POST['paper_size'] ?? 'A4')), ['A4', 'LETTER', 'LEGAL'], true)
            ? strtoupper((string) $_POST['paper_size']) : 'A4';
        if ($paper_size === 'LETTER') { $paper_size = 'Letter'; }
        if ($paper_size === 'LEGAL') { $paper_size = 'Legal'; }
        $orientation = in_array($_POST['orientation'] ?? 'auto', ['auto', 'portrait', 'landscape'], true)
            ? (string) $_POST['orientation'] : 'auto';
        $color_mode = ($_POST['color_mode'] ?? 'color') === 'grayscale' ? 'grayscale' : 'color';
        $page_margin = in_array($_POST['page_margin'] ?? 'normal', ['normal', 'narrow', 'wide', 'none'], true)
            ? (string) $_POST['page_margin'] : 'normal';
        $show_photo = isset($_POST['show_student_photo']) ? 1 : 0;
        $show_qr    = isset($_POST['show_qr_code']) ? 1 : 0;
        $show_wm    = isset($_POST['show_watermark']) ? 1 : 0;
        $sig_count  = max(1, min(3, (int) ($_POST['signature_count'] ?? 2)));
        $show_pow   = erp_branding_can_school_toggle('certificate_suite')
            ? (isset($_POST['show_powered_by']) ? 1 : 0)
            : (int) ($existing['show_powered_by'] ?? 1);

        $pdo->prepare(
            "UPDATE testimonial_settings
             SET show_header = ?, show_footer = ?, orientation = ?, template_style = ?,
                 paper_size = ?, color_mode = ?, page_margin = ?,
                 show_student_photo = ?, show_qr_code = ?, show_watermark = ?, signature_count = ?,
                 custom_template_path = COALESCE(?, custom_template_path), show_powered_by = ?
             WHERE id = 1"
        )->execute([
            isset($_POST['show_header']) ? 1 : 0,
            isset($_POST['show_footer']) ? 1 : 0,
            $orientation, $tpl,
            $paper_size, $color_mode, $page_margin,
            $show_photo, $show_qr, $show_wm, $sig_count,
            $uploaded_custom, $show_pow,
        ]);
        $_SESSION['tst_msg'] = 'Testimonial Studio সেটিংস সংরক্ষণ করা হয়েছে।';
        sec_log_activity($pdo, 'Print', 'Update', "টেস্টিমোনিয়াল সেটিংস আপডেট ({$tpl} / {$paper_size})।");
    }
    header('Location: index.php?page=print_student_testimonial');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_testimonial_template'])) {
    if (!perm_can_add($pdo, 'print_student_testimonial') && !perm_can_edit($pdo, 'print_student_testimonial')) {
        $_SESSION['tst_err'] = 'আপনার টেমপ্লেট আপলোডের অনুমতি নেই।';
    } elseif (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tst_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $up = tst_handle_template_upload('custom_template_image');
        if (!$up['ok']) {
            $_SESSION['tst_err'] = $up['error'];
        } else {
            $old = $pdo->query("SELECT custom_template_path FROM testimonial_settings WHERE id = 1")->fetch();
            if (!empty($old['custom_template_path'])) {
                $old_abs = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $old['custom_template_path']), '/');
                if (is_file($old_abs)) { @unlink($old_abs); }
            }
            $pdo->prepare("UPDATE testimonial_settings SET custom_template_path = ?, template_style = 'custom' WHERE id = 1")->execute([$up['path']]);
            $_SESSION['tst_msg'] = 'কাস্টম টেমপ্লেট আপলোড করে সিলেক্ট করা হয়েছে।';
            sec_log_activity($pdo, 'Print', 'Update', 'কাস্টম টেস্টিমোনিয়াল টেমপ্লেট আপলোড করা হয়েছে।');
        }
    }
    header('Location: index.php?page=print_student_testimonial');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_testimonial_template'])) {
    if (!perm_can_delete($pdo, 'print_student_testimonial')) {
        $_SESSION['tst_err'] = 'আপনার কাস্টম টেমপ্লেট মুছে ফেলার অনুমতি নেই।';
    } elseif (csrf_verify($_POST['csrf_token'] ?? null)) {
        $old = $pdo->query("SELECT custom_template_path FROM testimonial_settings WHERE id = 1")->fetch();
        if (!empty($old['custom_template_path'])) {
            $old_abs = __DIR__ . '/../' . ltrim(str_replace('\\', '/', $old['custom_template_path']), '/');
            if (is_file($old_abs)) { @unlink($old_abs); }
        }
        $pdo->prepare("UPDATE testimonial_settings SET custom_template_path = NULL, template_style = IF(template_style = 'custom', 'tst_mohakali_flagship', template_style) WHERE id = 1")->execute();
        $_SESSION['tst_msg'] = 'কাস্টম টেমপ্লেট মুছে ফেলা হয়েছে।';
        sec_log_activity($pdo, 'Print', 'Delete', 'কাস্টম টেস্টিমোনিয়াল টেমপ্লেট মুছে ফেলা হয়েছে।');
    }
    header('Location: index.php?page=print_student_testimonial');
    exit();
}

$tst_settings = $pdo->query("SELECT * FROM testimonial_settings WHERE id = 1")->fetch() ?: [];
$active_style = tst_normalize_template($tst_settings['template_style'] ?? 'tst_mohakali_flagship');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_testimonial'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tst_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=print_student_testimonial');
        exit();
    }
    $_SESSION['tst_generate'] = $_POST;
    $_SESSION['tst_last_generate'] = $_POST;
    header('Location: index.php?page=print_student_testimonial&view=output');
    exit();
}
?>
<script>
    window.addEventListener('pageshow', function (event) {
        if (event.persisted) { window.location.reload(); }
    });
</script>

<?php
$direct_get_out = ($view === 'output' && empty($_SESSION['tst_generate']) && (!empty($_GET['student_id']) || (!empty($_GET['use_last']) && !empty($_SESSION['tst_last_generate']))));
if ($view === 'output' && (!empty($_SESSION['tst_generate']) || $direct_get_out)):
    if (!empty($_SESSION['tst_generate'])) {
        $g = $_SESSION['tst_generate'];
        $_SESSION['tst_last_generate'] = $g;
        unset($_SESSION['tst_generate']);
    } elseif (!empty($_GET['use_last']) && !empty($_SESSION['tst_last_generate'])) {
        $g = $_SESSION['tst_last_generate'];
    } else {
        $g = [
            'student_row_id' => (int) ($_GET['student_id'] ?? 0),
            'language'       => $_GET['lang'] ?? 'en',
            'conduct'        => $_GET['conduct'] ?? 'Good',
            'preview_template' => $_GET['tpl'] ?? '',
        ];
    }

    $g_session = (int) ($g['session_id'] ?? 0);
    $g_class   = (int) ($g['class_id'] ?? 0);
    $g_shift   = (int) ($g['shift_id'] ?? 0);
    $g_section = (int) ($g['section_id'] ?? 0);
    $g_student = (int) (($g['student_row_id'] ?? 0) ?: ($g['student_id'] ?? 0));
    $g_lang    = (($g['language'] ?? ($g['lang'] ?? 'en')) === 'bn') ? 'bn' : 'en';
    $g_conduct = (string) ($g['conduct'] ?? 'Good');
    $conduct_map_bn = ['Good' => 'ভালো', 'Very Good' => 'অতি উত্তম', 'Excellent' => 'চমৎকার'];

    $where = ['students.is_current = 1'];
    $params = [];
    if ($g_session) { $where[] = 'students.session_id = ?'; $params[] = $g_session; }
    if ($g_class)   { $where[] = 'students.class_id = ?'; $params[] = $g_class; }
    if ($g_shift)   { $where[] = 'students.shift_id = ?'; $params[] = $g_shift; }
    if ($g_section) { $where[] = 'students.section_id = ?'; $params[] = $g_section; }
    if ($g_student) { $where[] = 'students.id = ?'; $params[] = $g_student; }
    branch_apply_filter($where, $params, 'students.branch_id');

    $sql = "SELECT students.*, academic_sessions.session_name, academic_classes.class_name,
                   academic_sections.section_name, academic_groups.group_name
            FROM students
            LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
            LEFT JOIN academic_classes ON academic_classes.id = students.class_id
            LEFT JOIN academic_sections ON academic_sections.id = students.section_id
            LEFT JOIN academic_groups ON academic_groups.id = students.group_id
            WHERE " . implode(' AND ', $where);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();

    $tpl_raw = $_GET['tpl'] ?? (!empty($g['preview_template']) ? $g['preview_template'] : $active_style);
    $tpl_style = tst_normalize_template((string) $tpl_raw);
    $tpl_meta = $tst_templates[$tpl_style] ?? $tst_templates['tst_mohakali_flagship'];

    $paper_sz = isset($_GET['paper']) && in_array(strtoupper((string) $_GET['paper']), ['A4', 'LETTER', 'LEGAL'], true)
        ? strtoupper((string) $_GET['paper'])
        : strtoupper((string) ($tst_settings['paper_size'] ?? 'A4'));
    $raw_ori = $_GET['ori'] ?? ($tst_settings['orientation'] ?? 'auto');
    $eff_ori = in_array($raw_ori, ['portrait', 'landscape'], true) ? $raw_ori : ($tpl_meta['orientation'] ?? 'portrait');
    $color_mode = (($_GET['color'] ?? ($tst_settings['color_mode'] ?? 'color')) === 'grayscale') ? 'grayscale' : 'color';
    $margin_mode = (string) ($tst_settings['page_margin'] ?? 'normal');

    $show_hdr   = !isset($tst_settings['show_header']) || !empty($tst_settings['show_header']);
    $show_ftr   = !isset($tst_settings['show_footer']) || !empty($tst_settings['show_footer']);
    $show_photo = !isset($tst_settings['show_student_photo']) || !empty($tst_settings['show_student_photo']);
    $show_qr    = !isset($tst_settings['show_qr_code']) || !empty($tst_settings['show_qr_code']);
    $show_wm    = !isset($tst_settings['show_watermark']) || !empty($tst_settings['show_watermark']);
    $sig_count  = max(1, min(3, (int) ($tst_settings['signature_count'] ?? 2)));
    $school_pow = !isset($tst_settings['show_powered_by']) || !empty($tst_settings['show_powered_by']);
    $show_powered = erp_branding_resolve_show('certificate_suite', $school_pow);

    $paper_dims = dt_paper_dims_mm($paper_sz, $eff_ori);
    $is_landscape = $eff_ori === 'landscape';

    $sign_pool_en = ['Office / Verified By', 'Class Teacher', "Headmaster's (In Charge) Signature"];
    $sign_pool_bn = ['প্রস্তুতকারী / অফিস', 'শ্রেণি শিক্ষক', 'প্রধান শিক্ষক / অধ্যক্ষের স্বাক্ষর'];
    if ($tpl_style === 'tst_landscape_cambridge') {
        $sign_pool_en = ['Registrar', 'Academic Dean', 'Principal / Head of School'];
    } elseif ($tpl_style === 'tst_madrasah_emerald') {
        $sign_pool_en[2] = 'Principal / Muhtamim';
        $sign_pool_bn[2] = 'অধ্যক্ষ / মুহতামিম';
    }
    $pool = $g_lang === 'bn' ? $sign_pool_bn : $sign_pool_en;
    $active_signs = $sig_count === 1 ? [$pool[2]] : ($sig_count === 2 ? [$pool[1], $pool[2]] : $pool);
    ?>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800&family=Noto+Sans+Bengali:wght@400;600;700&display=swap');
        <?php echo dt_page_print_css($paper_sz, $eff_ori, $margin_mode); ?>
        @media print {
            .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay { display: none !important; }
            html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
            .main-wrapper, .main-wrapper.expanded, .content-body { margin: 0 !important; padding: 0 !important; width: 100% !important; min-height: 0 !important; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
            .tst-sheet {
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
            .tst-sheet.tst-2up-sheet { min-height: 0 !important; }
            .tst-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
        }
        .tst-sheet {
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
        .tst-sheet.tst-2up-sheet { min-height: 0; }
        .tst-sheet.dt-grayscale { filter: grayscale(100%) contrast(108%); }
        .tst-inner { position: relative; z-index: 2; padding: <?php echo $is_landscape ? '12mm 16mm' : '15mm 16mm'; ?>; display: flex; flex-direction: column; flex: 1; box-sizing: border-box; }
        .tst-mohakali-box { border: 3px solid #a16207; box-shadow: inset 0 0 0 5px #fff, inset 0 0 0 7px #cbd5e1, inset 0 0 0 10px #eab308; }
        .tst-photo-frame { width: 78px; height: 92px; border: 1.5px solid #94a3b8; border-radius: 5px; overflow: hidden; background: #f8fafc; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .tst-photo-frame img { width: 100%; height: 100%; object-fit: cover; }
        .tst-meta-strip { display: flex; justify-content: space-between; align-items: center; font-size: 12.5px; font-weight: 700; color: #1e293b; margin: 12px 0 14px; padding: 6px 10px; border-bottom: 1px solid #cbd5e1; }
        .tst-body { font-size: <?php echo $is_landscape ? '13.5px' : '15px'; ?>; line-height: 1.98; text-align: justify; color: #1e293b; }
        .tst-cadet-table { width: 100%; border-collapse: collapse; margin: 14px 0; font-size: 12.5px; }
        .tst-cadet-table th, .tst-cadet-table td { border: 1px solid #cbd5e1; padding: 6px 10px; text-align: left; }
        .tst-cadet-table th { background: #f1f5f9; color: #0f172a; font-weight: 700; width: 22%; }
        .tst-corp-wrap { display: grid; grid-template-columns: 205px 1fr; flex: 1; }
        .tst-corp-side { background: #0f172a; color: #f8fafc; padding: 14mm 12px; display: flex; flex-direction: column; align-items: center; text-align: center; border-right: 4px solid #b45309; }
        .tst-corp-main { padding: 14mm 16mm; display: flex; flex-direction: column; position: relative; }
        .tst-2up-card { border: 2px solid #0d9488; border-radius: 6px; padding: 7mm 10mm; position: relative; overflow: hidden; min-height: 134mm; display: flex; flex-direction: column; box-sizing: border-box; }
        .tst-2up-sheet .dt-cut-line { margin: 4px 0 !important; }
    </style>

    <div class="no-print card-custom mb-3 py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <a href="index.php?page=print_student_testimonial" class="btn btn-sm btn-secondary"><i class="fa-solid fa-arrow-left"></i> Back to Studio</a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <select class="form-select form-select-sm" style="width:auto;" onchange="tstOutNav('tpl', this.value)">
                <?php foreach ($tst_templates as $tk => $tm): ?>
                    <option value="<?php echo tsv($tk); ?>" <?php echo $tpl_style === $tk ? 'selected' : ''; ?>><?php echo tsv($tm['name']); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="tstOutNav('paper', this.value)">
                <?php foreach (['A4', 'LETTER', 'LEGAL'] as $pk): ?>
                    <option value="<?php echo $pk; ?>" <?php echo $paper_sz === $pk ? 'selected' : ''; ?>><?php echo $pk; ?></option>
                <?php endforeach; ?>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="tstOutNav('ori', this.value)">
                <option value="portrait" <?php echo $eff_ori === 'portrait' ? 'selected' : ''; ?>>Portrait</option>
                <option value="landscape" <?php echo $eff_ori === 'landscape' ? 'selected' : ''; ?>>Landscape</option>
            </select>
            <select class="form-select form-select-sm" style="width:auto;" onchange="tstOutNav('color', this.value)">
                <option value="color" <?php echo $color_mode === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $color_mode === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
            <button type="button" class="btn btn-sm btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Testimonial</button>
        </div>
    </div>
    <script>
        function tstOutNav(param, val) {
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
        $build_ctx = static function (array $st) use ($pdo, $inst_name, $g_lang, $g_conduct, $conduct_map_bn): array {
            $pr = tst_pronouns($st['gender'] ?? '');
            $res = tst_result_badge($pdo, $st);
            $serial_no = 'TST/' . date('Y') . '/' . str_pad((string) $st['id'], 4, '0', STR_PAD_LEFT);
            $qr_payload = 'TST|' . $serial_no . '|ID:' . ($st['student_id'] ?? '') . '|S:' . ($st['session_name'] ?? '') . '|' . date('Y-m-d');
            $stu_photo = dt_logo_src($st['photo_path'] ?? '', '../');
            $cond_bn = $conduct_map_bn[$g_conduct] ?? $g_conduct;
            $exam_year = trim((string) ($st['session_name'] ?? date('Y')));

            if ($g_lang === 'bn') {
                $gpa_clause = $res && empty($res['fail'])
                    ? " উক্ত পরীক্ষায় সে জিপিএ <b>" . tsv(number_format($res['gpa'], 2)) . "</b> (লেটার গ্রেড <b>" . tsv($res['gl']) . "</b>) অর্জন করে কৃতিত্বের সাথে উত্তীর্ণ হয়েছে।"
                    : "";
                $body = "এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>" . tsv($st['name_en']) . ($st['name_bn'] ? ' (' . tsv($st['name_bn']) . ')' : '') . "</b>, পিতা: <b>" . tsv($st['father_name']) . "</b>, মাতা: <b>" . tsv($st['mother_name']) . "</b> — অত্র প্রতিষ্ঠানের শ্রেণি <b>" . tsv($st['class_name'] ?? '-') . "</b>, শিক্ষাবর্ষ <b>" . tsv($exam_year) . "</b>-এর একজন নিয়মিত " . tsv($pr['bn_stu']) . " ছিল (রোল নং: <b>" . tsv($st['roll_no'] ?? '-') . "</b>, আইডি নং: <b>" . tsv($st['student_id']) . "</b>, জন্ম তারিখ: <b>" . tsv($st['dob'] ?? '-') . "</b>)।" . $gpa_clause . "<br><br>সে জন্মসূত্রে বাংলাদেশী নাগরিক। আমার জানামতে, প্রতিষ্ঠানে অধ্যয়নকালে সে কোনো রাষ্ট্রবিরোধী বা শৃঙ্খলা পরিপন্থী কর্মকাণ্ডে জড়িত ছিল না। তার স্বভাব-চরিত্র <b>" . tsv($cond_bn) . "</b>। আমি তার উজ্জ্বল ভবিষ্যৎ ও সার্বিক মঙ্গল কামনা করি।";
                $title = 'প্রশংসাপত্র (Testimonial)';
            } else {
                $gpa_clause = $res && empty($res['fail'])
                    ? " In the year <b>" . tsv($exam_year) . "</b>, " . tsv($pr['subj']) . " appeared in the examination from this institution and passed with distinction, obtaining Letter Grade <b>" . tsv($res['gl']) . "</b> and GPA <b>" . tsv(number_format($res['gpa'], 2)) . "</b>."
                    : " " . tsv($pr['Subj']) . " studied diligently during the academic session <b>" . tsv($exam_year) . "</b>.";
                $body = "It is hereby certified that <b>" . tsv($st['name_en']) . "</b>, " . tsv($pr['relation']) . " of Mr. <b>" . tsv($st['father_name']) . "</b> and Mrs. <b>" . tsv($st['mother_name']) . "</b>, was a student of Class <b>" . tsv($st['class_name'] ?? '-') . "</b> of this institution." . $gpa_clause . " " . tsv($pr['Poss']) . " Roll Number is <b>" . tsv($st['roll_no'] ?? '-') . "</b> (ID No: <b>" . tsv($st['student_id']) . "</b>) and date of birth is <b>" . tsv($st['dob'] ?? '-') . "</b>.<br><br>" . tsv($pr['Subj']) . " is a Bangladeshi by birth. To the best of my knowledge, " . tsv($pr['subj']) . " has not been involved in any anti-state activities. " . tsv($pr['Poss']) . " moral character and conduct are <b>" . tsv($g_conduct) . "</b>. I wish " . tsv($pr['obj']) . " a bright future and all-round well-being.";
                $title = 'Testimonial';
            }
            return compact('pr', 'res', 'serial_no', 'qr_payload', 'stu_photo', 'body', 'title', 'exam_year');
        };

        $gs_cls = $color_mode === 'grayscale' ? 'dt-grayscale' : '';
        $render_header = static function (string $accent = '#1e3a8a') use ($show_hdr, $logo_src, $inst_name, $addr_line, $inst): string {
            if (!$show_hdr) { return ''; }
            $bits = [];
            if (!empty($inst['phone_number'])) { $bits[] = 'Phone: ' . tsv($inst['phone_number']); }
            if (!empty($inst['email'])) { $bits[] = 'Email: ' . tsv($inst['email']); }
            if (!empty($inst['eiin_no'])) { $bits[] = 'EIIN: ' . tsv($inst['eiin_no']); }
            $h = '<div class="text-center">';
            if ($logo_src !== '') { $h .= '<img src="' . tsv($logo_src) . '" alt="" style="max-height:60px;max-width:85px;object-fit:contain;margin-bottom:4px;"><br>'; }
            $h .= '<h3 style="font-family:\'Playfair Display\',Georgia,serif;font-weight:800;margin:2px 0;font-size:21px;color:' . $accent . ';">' . tsv($inst_name) . '</h3>';
            if ($addr_line !== '') { $h .= '<p class="mb-0" style="font-size:11.5px;color:#475569;">' . tsv($addr_line) . '</p>'; }
            if ($bits) { $h .= '<p class="mb-0" style="font-size:11px;color:#64748b;">' . implode(' &bull; ', $bits) . '</p>'; }
            $h .= '</div>';
            return $h;
        };

        if ($tpl_style === 'tst_duo_half_page'):
            foreach (array_chunk($students, 2) as $pair): ?>
                <div class="tst-sheet tst-2up-sheet <?php echo $gs_cls; ?>">
                    <div class="tst-inner" style="padding:0 4mm;justify-content:space-between;gap:2px;">
                        <?php foreach ($pair as $pi => $st):
                            $ctx = $build_ctx($st);
                            if ($pi === 1) { echo dt_counterfoil_cut_line_svg(); }
                            ?>
                            <div class="tst-2up-card">
                                <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.05); } ?>
                                <div style="position:relative;z-index:2;display:flex;flex-direction:column;flex:1;">
                                    <div class="d-flex justify-content-between align-items-center gap-2 border-bottom pb-2 mb-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if ($show_hdr && $logo_src !== ''): ?><img src="<?php echo tsv($logo_src); ?>" style="height:40px;object-fit:contain;"><?php endif; ?>
                                            <div>
                                                <?php if ($show_hdr): ?><div style="font-weight:800;font-size:15px;color:#0f766e;"><?php echo tsv($inst_name); ?></div><?php endif; ?>
                                                <div style="font-size:10px;color:#475569;"><?php echo tsv($addr_line); ?></div>
                                            </div>
                                        </div>
                                        <div class="text-end">
                                            <?php echo dt_ribbon_badge($ctx['title'], 'linear-gradient(135deg,#0d9488,#0f766e)'); ?>
                                            <div style="font-size:10px;color:#475569;margin-top:2px;"><?php echo tsv($ctx['serial_no']); ?> &bull; <?php echo date('d/m/Y'); ?></div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-3 align-items-start">
                                        <div class="tst-body" style="font-size:12px;line-height:1.68;flex:1;"><?php echo $ctx['body']; ?></div>
                                        <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?>
                                            <div class="tst-photo-frame" style="width:62px;height:74px;"><img src="<?php echo tsv($ctx['stu_photo']); ?>" alt=""></div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="mt-auto pt-2">
                                        <?php if ($show_ftr): ?>
                                            <div class="d-flex justify-content-between align-items-end">
                                                <?php if ($show_qr): ?><div><?php echo dt_qr_img($ctx['qr_payload'], 48); ?></div><?php endif; ?>
                                                <div class="flex-grow-1"><?php echo dt_render_signature_bar($active_signs, '#0f766e', $sig_img_src, true); ?></div>
                                            </div>
                                        <?php endif; ?>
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
                ?>
                <div class="tst-sheet <?php echo $tpl_style === 'tst_mohakali_flagship' ? 'tst-mohakali-box' : ''; ?> <?php echo $gs_cls; ?>">
                    <?php if ($tpl_style === 'tst_mohakali_flagship'): ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.06); } ?>
                        <div class="tst-inner">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div style="width:76px;"><?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 62); endif; ?></div>
                                <div class="flex-grow-1"><?php echo $render_header('#0f172a'); ?></div>
                                <div style="width:76px;">
                                    <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?><div class="tst-photo-frame"><img src="<?php echo tsv($ctx['stu_photo']); ?>" alt=""></div><?php endif; ?>
                                </div>
                            </div>
                            <div class="text-center mt-2">
                                <?php echo dt_ribbon_badge($ctx['title'], 'linear-gradient(135deg,#0d9488,#0284c7)'); ?>
                            </div>
                            <div class="tst-meta-strip">
                                <span>Serial No.: <?php echo tsv($ctx['serial_no']); ?></span>
                                <span>Date: <?php echo date('d/m/Y'); ?></span>
                            </div>
                            <div class="tst-body my-2"><?php echo $ctx['body']; ?></div>
                            <?php if ($show_ftr) { echo dt_render_signature_bar($active_signs, '#334155', $sig_img_src); } ?>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => ($show_ftr ? 'mt-2' : 'mt-auto pt-2')]); ?>
                        </div>

                    <?php elseif ($tpl_style === 'tst_cadet_academic'): ?>
                        <?php echo dt_guilloche_frame_svg('#1e3a8a', '#b45309'); ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.055); } ?>
                        <div class="tst-inner">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div style="width:74px;"><?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 60); endif; ?></div>
                                <div class="flex-grow-1"><?php echo $render_header('#1e3a8a'); ?></div>
                                <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?><div class="tst-photo-frame"><img src="<?php echo tsv($ctx['stu_photo']); ?>" alt=""></div><?php endif; ?>
                            </div>
                            <div class="text-center mt-2">
                                <span style="display:inline-block;padding:4px 24px;border-top:2px solid #b45309;border-bottom:2px solid #b45309;font-size:17px;font-weight:800;letter-spacing:1.4px;color:#1e3a8a;">ACADEMIC TESTIMONIAL</span>
                            </div>
                            <table class="tst-cadet-table">
                                <tr><th>Student Name</th><td><b><?php echo tsv($st['name_en']); ?></b></td><th>Student ID</th><td><?php echo tsv($st['student_id']); ?></td></tr>
                                <tr><th>Class &amp; Section</th><td><?php echo tsv(($st['class_name'] ?? '-') . (!empty($st['section_name']) ? ' (' . $st['section_name'] . ')' : '')); ?></td><th>Roll &amp; Session</th><td><?php echo tsv(($st['roll_no'] ?? '-') . ' / ' . $ctx['exam_year']); ?></td></tr>
                                <tr><th>Result / GPA</th><td><?php echo $ctx['res'] ? 'GPA ' . tsv(number_format($ctx['res']['gpa'], 2)) . ' (' . tsv($ctx['res']['gl']) . ')' : 'Passed with Merit'; ?></td><th>Moral Conduct</th><td><b><?php echo tsv($g_conduct); ?></b></td></tr>
                            </table>
                            <div class="tst-body" style="font-size:14px;line-height:1.85;"><?php echo $ctx['body']; ?></div>
                            <?php if ($show_ftr): ?>
                                <div class="d-flex justify-content-between align-items-end mt-auto pt-2">
                                    <div><?php echo dt_gold_seal_svg('VERIFIED', 72); ?></div>
                                    <div class="flex-grow-1 ps-3"><?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => ($show_ftr ? 'mt-2' : 'mt-auto pt-2')]); ?>
                        </div>

                    <?php elseif ($tpl_style === 'tst_landscape_cambridge'): ?>
                        <?php echo dt_guilloche_frame_landscape_svg('#1e3a8a', '#b45309'); ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.045); } ?>
                        <div class="tst-inner">
                            <div class="d-flex justify-content-between align-items-center gap-3 pb-2 border-bottom" style="border-color:#b45309 !important;">
                                <div class="d-flex align-items-center gap-3">
                                    <?php if ($show_hdr && $logo_src !== ''): ?><img src="<?php echo tsv($logo_src); ?>" style="max-height:56px;object-fit:contain;"><?php endif; ?>
                                    <?php if ($show_hdr): ?>
                                        <div>
                                            <h3 style="font-family:'Playfair Display',Georgia,serif;color:#1e3a8a;margin:0;font-size:21px;font-weight:800;"><?php echo tsv($inst_name); ?></h3>
                                            <div style="font-size:11px;color:#475569;"><?php echo tsv($addr_line); ?></div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <?php echo dt_laurel_wreath_svg('#b45309', 56, 44); ?>
                                    <div class="text-end">
                                        <div style="font-family:'Playfair Display',Georgia,serif;font-size:17px;font-weight:800;color:#1e3a8a;letter-spacing:1px;">ACADEMIC TESTIMONIAL</div>
                                        <div style="font-size:10.5px;color:#64748b;"><?php echo tsv($ctx['serial_no']); ?> &bull; <?php echo date('d F, Y'); ?></div>
                                    </div>
                                </div>
                            </div>
                            <div class="d-flex gap-4 my-3 align-items-start">
                                <div class="tst-body flex-grow-1" style="font-size:13.8px;line-height:1.85;"><?php echo $ctx['body']; ?></div>
                                <?php if ($show_photo || $show_qr): ?>
                                    <div class="d-flex flex-column align-items-center gap-2" style="width:92px;flex-shrink:0;">
                                        <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?><div class="tst-photo-frame"><img src="<?php echo tsv($ctx['stu_photo']); ?>" alt=""></div><?php endif; ?>
                                        <?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 64); endif; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <?php if ($show_ftr): ?>
                                <div class="d-flex justify-content-between align-items-end mt-auto">
                                    <div><?php echo dt_gold_seal_svg('CAMBRIDGE HONORS', 76); ?></div>
                                    <div class="flex-grow-1 ps-4"><?php echo dt_render_signature_bar($active_signs, '#1e3a8a', $sig_img_src); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => ($show_ftr ? 'mt-2' : 'mt-auto pt-2')]); ?>
                        </div>

                    <?php elseif ($tpl_style === 'tst_madrasah_emerald'): ?>
                        <?php echo dt_islamic_arch_frame_svg('#065f46', '#d97706', $is_landscape); ?>
                        <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.055); } ?>
                        <div class="tst-inner" style="padding:16mm 18mm;">
                            <?php echo dt_bismillah_calligraphy_svg('#065f46'); ?>
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div style="width:74px;"><?php if ($show_qr): echo dt_qr_img($ctx['qr_payload'], 60); endif; ?></div>
                                <div class="flex-grow-1"><?php echo $render_header('#065f46'); ?></div>
                                <?php if ($show_photo && $ctx['stu_photo'] !== ''): ?><div class="tst-photo-frame"><img src="<?php echo tsv($ctx['stu_photo']); ?>" alt=""></div><?php endif; ?>
                            </div>
                            <div class="text-center mt-2">
                                <?php echo dt_ribbon_badge($g_lang === 'bn' ? 'মাদ্রাসা প্রশংসাপত্র' : 'Testimonial (প্রশংসাপত্র)', 'linear-gradient(135deg,#065f46,#059669)'); ?>
                            </div>
                            <div class="tst-meta-strip" style="border-color:#a7f3d0;">
                                <span>Serial No.: <?php echo tsv($ctx['serial_no']); ?></span>
                                <span>Date: <?php echo date('d F, Y'); ?></span>
                            </div>
                            <div class="tst-body my-2"><?php echo $ctx['body']; ?></div>
                            <?php if ($show_ftr): ?>
                                <div class="d-flex justify-content-between align-items-end mt-auto">
                                    <div><?php echo dt_gold_seal_svg('MADRASAH SEAL', 72); ?></div>
                                    <div class="flex-grow-1 ps-3"><?php echo dt_render_signature_bar($active_signs, '#065f46', $sig_img_src); ?></div>
                                </div>
                            <?php endif; ?>
                            <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => ($show_ftr ? 'mt-2' : 'mt-auto pt-2')]); ?>
                        </div>

                    <?php elseif ($tpl_style === 'tst_modern_corporate'): ?>
                        <div class="tst-corp-wrap">
                            <div class="tst-corp-side">
                                <?php if ($show_hdr && $logo_src !== ''): ?><img src="<?php echo tsv($logo_src); ?>" style="max-height:66px;background:#fff;padding:5px;border-radius:8px;margin-bottom:12px;object-fit:contain;"><?php endif; ?>
                                <?php if ($show_photo): ?>
                                    <div class="tst-photo-frame mb-2" style="width:94px;height:112px;border:2px solid #fbbf24;">
                                        <?php echo $ctx['stu_photo'] !== '' ? '<img src="' . tsv($ctx['stu_photo']) . '" alt="">' : '<span class="small text-muted">Photo</span>'; ?>
                                    </div>
                                <?php endif; ?>
                                <div class="fw-bold small text-white mb-1"><?php echo tsv($st['name_en']); ?></div>
                                <div style="font-size:11px;color:#cbd5e1;" class="mb-2">ID: <?php echo tsv($st['student_id']); ?></div>
                                <div class="w-100 text-start p-2 rounded mb-3" style="background:rgba(255,255,255,0.08);font-size:11px;color:#e2e8f0;">
                                    <div><b>Class:</b> <?php echo tsv($st['class_name'] ?? '-'); ?></div>
                                    <div><b>Roll:</b> <?php echo tsv($st['roll_no'] ?? '-'); ?></div>
                                    <div><b>Session:</b> <?php echo tsv($ctx['exam_year']); ?></div>
                                    <div><b>Conduct:</b> <?php echo tsv($g_conduct); ?></div>
                                </div>
                                <?php if ($show_qr): ?>
                                    <div class="mt-auto">
                                        <?php echo dt_qr_img($ctx['qr_payload'], 72); ?>
                                        <div style="font-size:9px;color:#94a3b8;margin-top:4px;">Scan to Verify</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="tst-corp-main">
                                <?php if ($show_wm) { echo dt_watermark_html($logo_src ?: null, $inst_name, 0.045); } ?>
                                <div style="position:relative;z-index:2;display:flex;flex-direction:column;flex:1;">
                                    <?php if ($show_hdr): ?>
                                        <h3 style="font-family:'Playfair Display',Georgia,serif;color:#0f172a;font-weight:800;margin:0;"><?php echo tsv($inst_name); ?></h3>
                                        <p class="small text-muted mb-3"><?php echo tsv($addr_line); ?></p>
                                    <?php endif; ?>
                                    <div class="d-flex justify-content-between align-items-center border-top border-bottom py-2 mb-3" style="border-color:#0d9488 !important;">
                                        <span style="font-size:17px;font-weight:800;color:#0d9488;letter-spacing:1px;"><?php echo tsv($ctx['title']); ?></span>
                                        <span class="small fw-bold text-secondary"><?php echo tsv($ctx['serial_no']); ?> &bull; <?php echo date('d M Y'); ?></span>
                                    </div>
                                    <div class="tst-body"><?php echo $ctx['body']; ?></div>
                                    <?php if ($show_ftr) { echo dt_render_signature_bar($active_signs, '#0d9488', $sig_img_src); } ?>
                                    <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $school_pow, 'size' => 'full', 'class' => ($show_ftr ? 'mt-2' : 'mt-auto pt-2')]); ?>
                                </div>
                            </div>
                        </div>

                    <?php else: /* custom pre-printed stationery */ ?>
                        <?php if (!empty($tst_settings['custom_template_path'])): ?>
                            <img src="../<?php echo tsv($tst_settings['custom_template_path']); ?>" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;z-index:0;">
                        <?php endif; ?>
                        <div class="tst-inner">
                            <?php echo $render_header('#1e3a8a'); ?>
                            <div class="text-center mt-3"><h4 class="fw-bold text-decoration-underline"><?php echo tsv($ctx['title']); ?></h4></div>
                            <div class="tst-meta-strip"><span><?php echo tsv($ctx['serial_no']); ?></span><span>Date: <?php echo date('d F, Y'); ?></span></div>
                            <div class="tst-body"><?php echo $ctx['body']; ?></div>
                            <?php if ($show_ftr) { echo dt_render_signature_bar($active_signs, '#334155', $sig_img_src); } ?>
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
    $tst_err = $_SESSION['tst_err'] ?? '';
    $tst_msg = $_SESSION['tst_msg'] ?? '';
    unset($_SESSION['tst_err'], $_SESSION['tst_msg']);
    $cur_paper  = strtoupper((string) ($tst_settings['paper_size'] ?? 'A4'));
    $cur_ori    = (string) ($tst_settings['orientation'] ?? 'auto');
    $cur_color  = (string) ($tst_settings['color_mode'] ?? 'color');
    $cur_margin = (string) ($tst_settings['page_margin'] ?? 'normal');
    $cur_photo  = !isset($tst_settings['show_student_photo']) || !empty($tst_settings['show_student_photo']);
    $cur_qr     = !isset($tst_settings['show_qr_code']) || !empty($tst_settings['show_qr_code']);
    $cur_wm     = !isset($tst_settings['show_watermark']) || !empty($tst_settings['show_watermark']);
    $cur_sigs   = max(1, min(3, (int) ($tst_settings['signature_count'] ?? 2)));
    ?>
    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-award text-primary me-1"></i> Print Student Testimonial</h5>
            <button type="button" class="btn btn-outline-primary btn-sm fw-bold" data-bs-toggle="modal" data-bs-target="#tstSettingsModal">
                <i class="fa-solid fa-sliders me-1"></i> Testimonial Studio Settings
            </button>
        </div>
        <?php if ($tst_msg): ?><div class="alert alert-success py-2"><?php echo tsv($tst_msg); ?></div><?php endif; ?>
        <?php if ($tst_err): ?><div class="alert alert-danger py-2"><?php echo tsv($tst_err); ?></div><?php endif; ?>

        <form method="POST" action="index.php?page=print_student_testimonial">
            <?php echo csrf_field(); ?>
            <div class="row g-2">
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Session <span class="text-danger">*</span></label>
                    <select name="session_id" class="form-select" required>
                        <option value="">Select Session</option>
                        <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>"><?php echo tsv($s['session_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="tstClassSelect" class="form-select" required onchange="filterTstSections(); filterTstShifts();">
                        <option value="">Select Class</option>
                        <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>"><?php echo tsv($c['class_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Shift <span class="text-danger">*</span></label>
                    <select name="shift_id" id="tstShiftSelect" class="form-select" required disabled onchange="filterTstSections();">
                        <option value="">Select Class first</option>
                        <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>" data-classes="<?php echo tsv(implode(',', $tst_class_shifts[$sh['id']] ?? [])); ?>" hidden><?php echo tsv($sh['shift_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Section</label>
                    <select name="section_id" id="tstSectionSelect" class="form-select" disabled>
                        <option value="">Select Class first</option>
                        <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" hidden><?php echo tsv($sec['section_name']); ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold">Student</label>
                    <div class="position-relative">
                        <input type="text" id="tstStudentSearch" class="form-control" placeholder="সবাই (Bulk) — ID/Name/Roll" autocomplete="off" value="সবাই (Bulk)">
                        <input type="hidden" name="student_row_id" id="tstStudentRowId" value="">
                        <div id="tstStudentDropdown" class="list-group position-absolute w-100" style="z-index:1000; max-height:240px; overflow-y:auto; display:none; top:100%;"></div>
                    </div>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-bold">Lang</label>
                    <select name="language" id="tstLangSelect" class="form-select" onchange="tstUpdateLivePreview()">
                        <option value="en">EN</option>
                        <option value="bn">বাংলা</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small fw-bold">Conduct</label>
                    <select name="conduct" id="tstConductSelect" class="form-select" onchange="tstUpdateLivePreview()">
                        <option value="Good">Good</option>
                        <option value="Very Good">Very Good</option>
                        <option value="Excellent">Excellent</option>
                    </select>
                </div>
            </div>
            <div class="text-end mt-3">
                <button type="submit" name="generate_testimonial" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><i class="fa-solid fa-print me-1"></i> Generate &amp; Print</button>
            </div>
        </form>

        <!-- Live Studio Preview + Template Switcher -->
        <div class="row mt-4 g-3">
            <div class="col-lg-7">
                <style>
                    .tst-prev-wrap { display:flex; justify-content:center; align-items:center; background:#eef1f5; padding:22px; border-radius:10px; min-height:430px; }
                    #tstPreviewBox { width:100%; max-width:460px; aspect-ratio:0.707; background:#fff; position:relative; box-shadow:0 4px 18px rgba(15,23,42,0.16); font-family:Georgia,serif; overflow:hidden; transition:all .25s ease; }
                    #tstPreviewBox.lp-landscape { max-width:620px; aspect-ratio:1.414; }
                    #tstPreviewBox.lp-grayscale { filter:grayscale(100%) contrast(108%); }
                    .tpl-tst-card { display:flex; align-items:flex-start; gap:10px; padding:8px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:8px; cursor:pointer; background:#fff; }
                    .tpl-tst-card.selected { border:2px solid #1d4ed8; background:#eff6ff; }
                </style>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted"><i class="fa-solid fa-eye"></i> লাইভ টেস্টিমোনিয়াল প্রিভিউ</span>
                    <span id="tstPreviewBadge" class="badge bg-primary-subtle text-primary border border-primary-subtle">Portrait A4</span>
                </div>
                <div class="tst-prev-wrap">
                    <div id="tstPreviewBox">
                        <div id="tstPrevBorder"></div>
                        <?php if ($logo_src !== ''): ?><img src="<?php echo tsv($logo_src); ?>" id="tstPrevWm" style="position:absolute;top:52%;left:50%;transform:translate(-50%,-50%);max-width:36%;opacity:0.08;"><?php endif; ?>
                        <div style="position:relative;z-index:2;padding:7%;height:100%;display:flex;flex-direction:column;">
                            <div class="text-center">
                                <?php if ($logo_src !== ''): ?><img src="<?php echo tsv($logo_src); ?>" style="max-height:30px;object-fit:contain;"><br><?php endif; ?>
                                <h6 class="fw-bold text-primary mb-0"><?php echo tsv($inst_name); ?></h6>
                                <div style="font-size:9px;color:#64748b;"><?php echo tsv($addr_line); ?></div>
                                <span style="display:inline-block;padding:2px 14px;border-radius:5px;background:linear-gradient(135deg,#0d9488,#0284c7);color:#fff;font-size:10px;font-weight:700;margin-top:6px;">Testimonial</span>
                            </div>
                            <div id="tstPrevBody" style="font-size:10.5px;line-height:1.75;margin-top:12px;text-align:justify;">Select a student or template to preview...</div>
                            <div style="margin-top:auto;display:flex;justify-content:space-between;font-size:9.5px;padding-top:14px;">
                                <div style="border-top:1px dashed #334155;padding-top:3px;min-width:80px;text-align:center;">Class Teacher</div>
                                <div style="border-top:1px dashed #334155;padding-top:3px;min-width:95px;text-align:center;">Headmaster Signature</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-5">
                <div class="border rounded p-3 bg-light bg-opacity-50">
                    <h6 class="fw-bold mb-2">Active Studio Template</h6>
                    <div style="max-height:380px;overflow-y:auto;">
                        <?php foreach ($tst_templates as $tkey => $tmeta):
                            $sel = $active_style === $tkey;
                            ?>
                            <div class="tpl-tst-card <?php echo $sel ? 'selected' : ''; ?>" onclick="tstLiveSelect('<?php echo tsv($tkey); ?>', '<?php echo tsv($tmeta['orientation']); ?>', this)">
                                <div style="flex-grow:1;">
                                    <div class="small fw-bold text-dark"><?php echo tsv($tmeta['name']); ?></div>
                                    <span class="badge bg-white text-secondary border" style="font-size:10px;"><?php echo tsv($tmeta['badge']); ?></span>
                                    <div class="text-muted" style="font-size:10.5px;line-height:1.35;margin-top:2px;"><?php echo tsv($tmeta['desc']); ?></div>
                                </div>
                                <?php if ($sel): ?><span class="badge bg-primary">Active</span><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="mt-2 text-end">
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#tstSettingsModal">Change &amp; Save Settings</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================== Testimonial Studio Settings Modal ========================== -->
    <div class="modal fade" id="tstSettingsModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold"><i class="fa-solid fa-sliders text-primary me-1"></i> Testimonial Studio Settings</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="index.php?page=print_student_testimonial" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tstShowHeader" name="show_header" <?php echo !empty($tst_settings['show_header']) ? 'checked' : ''; ?>><label class="form-check-label small" for="tstShowHeader">Show Header</label></div></div>
                            <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tstShowFooter" name="show_footer" <?php echo !empty($tst_settings['show_footer']) ? 'checked' : ''; ?>><label class="form-check-label small" for="tstShowFooter">Show Signatures</label></div></div>
                            <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tstShowPhoto" name="show_student_photo" <?php echo $cur_photo ? 'checked' : ''; ?>><label class="form-check-label small" for="tstShowPhoto">Student Photo</label></div></div>
                            <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tstShowQr" name="show_qr_code" <?php echo $cur_qr ? 'checked' : ''; ?>><label class="form-check-label small" for="tstShowQr">QR Verification</label></div></div>
                            <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tstShowWm" name="show_watermark" <?php echo $cur_wm ? 'checked' : ''; ?>><label class="form-check-label small" for="tstShowWm">Crest Watermark</label></div></div>
                            <?php
                            $tst_pow_can = erp_branding_can_school_toggle('certificate_suite');
                            $tst_pow_eff = erp_branding_resolve_show('certificate_suite', !isset($tst_settings['show_powered_by']) || !empty($tst_settings['show_powered_by']));
                            ?>
                            <div class="col-md-4"><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tstShowPowered" name="show_powered_by" <?php echo $tst_pow_eff ? 'checked' : ''; ?> <?php echo !$tst_pow_can ? 'disabled' : ''; ?>><label class="form-check-label small" for="tstShowPowered">Powered by TechTeam</label></div></div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-0">Paper Size</label>
                                <select name="paper_size" class="form-select form-select-sm">
                                    <?php foreach (['A4', 'Letter', 'Legal'] as $ps): ?>
                                        <option value="<?php echo $ps; ?>" <?php echo strtoupper($cur_paper) === strtoupper($ps) ? 'selected' : ''; ?>><?php echo $ps; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold mb-0">Orientation</label>
                                <select name="orientation" class="form-select form-select-sm">
                                    <option value="auto" <?php echo $cur_ori === 'auto' ? 'selected' : ''; ?>>Auto (Per Template)</option>
                                    <option value="portrait" <?php echo $cur_ori === 'portrait' ? 'selected' : ''; ?>>Portrait</option>
                                    <option value="landscape" <?php echo $cur_ori === 'landscape' ? 'selected' : ''; ?>>Landscape</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold mb-0">Color Mode</label>
                                <select name="color_mode" class="form-select form-select-sm">
                                    <option value="color" <?php echo $cur_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                                    <option value="grayscale" <?php echo $cur_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold mb-0">Margin</label>
                                <select name="page_margin" class="form-select form-select-sm">
                                    <?php foreach (['normal' => 'Normal', 'narrow' => 'Narrow', 'wide' => 'Wide', 'none' => 'None'] as $mk => $ml): ?>
                                        <option value="<?php echo $mk; ?>" <?php echo $cur_margin === $mk ? 'selected' : ''; ?>><?php echo $ml; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold mb-0">Signatures</label>
                                <select name="signature_count" class="form-select form-select-sm">
                                    <option value="1" <?php echo $cur_sigs === 1 ? 'selected' : ''; ?>>1</option>
                                    <option value="2" <?php echo $cur_sigs === 2 ? 'selected' : ''; ?>>2</option>
                                    <option value="3" <?php echo $cur_sigs === 3 ? 'selected' : ''; ?>>3</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="fw-bold d-block mb-2">Template Architecture (7 Enterprise Formats)</label>
                            <div class="row g-2">
                                <?php foreach ($tst_templates as $tkey => $tmeta): ?>
                                    <div class="col-md-6">
                                        <input type="radio" class="btn-check" name="template_style" id="tpl_<?php echo tsv($tkey); ?>" value="<?php echo tsv($tkey); ?>"
                                            <?php echo $active_style === $tkey ? 'checked' : ''; ?>
                                            <?php echo ($tkey === 'custom' && empty($tst_settings['custom_template_path'])) ? 'disabled' : ''; ?>>
                                        <label class="btn btn-outline-primary w-100 text-start py-2" for="tpl_<?php echo tsv($tkey); ?>">
                                            <span class="fw-bold d-block small"><?php echo tsv($tmeta['name']); ?></span>
                                            <span class="text-muted" style="font-size:10px;"><?php echo tsv($tmeta['badge']); ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <?php if (perm_can_edit($pdo, 'print_student_testimonial')): ?>
                        <div class="text-end">
                            <button type="submit" name="save_testimonial_settings" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;">Save Settings</button>
                        </div>
                        <?php endif; ?>
                    </form>

                    <hr>
                    <h6 class="fw-bold mb-2">কাস্টম টেমপ্লেট (Background/Letterhead ছবি)</h6>
                    <?php if (!empty($tst_settings['custom_template_path'])): ?>
                        <div class="d-flex align-items-center gap-3 mb-3 p-2 border rounded">
                            <img src="../<?php echo tsv($tst_settings['custom_template_path']); ?>" style="max-height:70px; border:1px solid #ddd;" alt="Custom Template">
                            <div class="flex-grow-1 small text-muted">বর্তমান কাস্টম টেমপ্লেট</div>
                            <?php if (perm_can_delete($pdo, 'print_student_testimonial')): ?>
                            <form method="POST" action="index.php?page=print_student_testimonial" onsubmit="return confirm('কাস্টম টেমপ্লেট মুছে ফেলতে চান?');">
                                <?php echo csrf_field(); ?>
                                <button type="submit" name="remove_testimonial_template" class="btn btn-sm btn-outline-danger">Remove</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if (perm_can_add($pdo, 'print_student_testimonial') || perm_can_edit($pdo, 'print_student_testimonial')): ?>
                    <form method="POST" action="index.php?page=print_student_testimonial" enctype="multipart/form-data" class="d-flex gap-2">
                        <?php echo csrf_field(); ?>
                        <input type="file" name="custom_template_image" accept=".jpg,.jpeg,.png" class="form-control form-control-sm" required>
                        <button type="submit" name="upload_testimonial_template" class="btn btn-sm btn-success text-nowrap">Upload</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        const tstAllStudents = <?php echo json_encode(array_map(function ($s) {
            return [
                'id' => (int) $s['id'], 'name' => $s['name_en'], 'sid' => $s['student_id'],
                'roll' => $s['roll_no'], 'class_id' => (int) $s['class_id'], 'section_id' => (int) $s['section_id'],
                'father' => $s['father_name'], 'mother' => $s['mother_name'], 'dob' => $s['dob'],
                'class' => $s['class_name'], 'session' => $s['session_name'],
            ];
        }, $all_students), JSON_UNESCAPED_UNICODE); ?>;
        const tstTplOri = <?php echo json_encode(array_map(static fn($m) => $m['orientation'], $tst_templates)); ?>;
        let tstCurStyle = <?php echo json_encode($active_style); ?>;
        let tstSelected = null;

        function filterTstSections() {
            const classId = document.getElementById('tstClassSelect').value;
            const shiftId = document.getElementById('tstShiftSelect').value;
            const select = document.getElementById('tstSectionSelect');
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
        function filterTstShifts() {
            const classId = document.getElementById('tstClassSelect').value;
            const select = document.getElementById('tstShiftSelect');
            select.disabled = !classId;
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                const classesList = (opt.dataset.classes || '').split(',').filter(Boolean);
                opt.hidden = !!classId && classesList.length > 0 && !classesList.includes(classId);
            });
            select.options[0].textContent = classId ? 'Select Shift' : 'Select Class first';
            if (select.value && Array.from(select.options).find(o => o.value === select.value)?.hidden) { select.value = ''; }
        }
        filterTstSections();
        filterTstShifts();

        const tstSearchInput = document.getElementById('tstStudentSearch');
        const tstHiddenId = document.getElementById('tstStudentRowId');
        const tstDropdown = document.getElementById('tstStudentDropdown');
        const tstClassSelect = document.getElementById('tstClassSelect');
        const tstSectionSelect = document.getElementById('tstSectionSelect');

        function tstEsc(s) { const d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }
        function tstMatchingStudents() {
            const cid = tstClassSelect.value, sid = tstSectionSelect.value;
            const q = tstSearchInput.value.trim().toLowerCase(), bulk = tstSearchInput.value.trim() === 'সবাই (Bulk)';
            return tstAllStudents.filter(s => (!cid || String(s.class_id) === cid) && (!sid || String(s.section_id) === sid)
                && (q === '' || bulk || (s.name || '').toLowerCase().includes(q) || (s.sid || '').toLowerCase().includes(q) || (s.roll || '').toLowerCase().includes(q)));
        }
        function tstRenderDropdown() {
            const m = tstMatchingStudents().slice(0, 50);
            let h = '<button type="button" class="list-group-item list-group-item-action fw-bold" data-id="">সবাই (Bulk)</button>';
            m.forEach(s => {
                const lbl = tstEsc(s.name) + ' (' + tstEsc(s.sid) + ')';
                h += '<button type="button" class="list-group-item list-group-item-action" data-id="' + s.id + '" data-label="' + lbl.replace(/"/g, '&quot;') + '">' + lbl + '</button>';
            });
            tstDropdown.innerHTML = h; tstDropdown.style.display = 'block';
        }
        tstSearchInput.addEventListener('focus', () => { tstRenderDropdown(); if (tstSearchInput.value.trim() === 'সবাই (Bulk)') tstSearchInput.select(); });
        tstSearchInput.addEventListener('input', tstRenderDropdown);
        [tstClassSelect, tstSectionSelect].forEach(el => el.addEventListener('change', () => { tstHiddenId.value = ''; tstSelected = null; tstSearchInput.value = 'সবাই (Bulk)'; tstUpdateLivePreview(); }));
        tstDropdown.addEventListener('click', e => {
            const btn = e.target.closest('button[data-id]'); if (!btn) return;
            tstHiddenId.value = btn.dataset.id;
            tstSelected = btn.dataset.id === '' ? null : (tstAllStudents.find(s => String(s.id) === btn.dataset.id) || null);
            tstSearchInput.value = btn.dataset.id === '' ? 'সবাই (Bulk)' : btn.dataset.label;
            tstDropdown.style.display = 'none'; tstUpdateLivePreview();
        });
        document.addEventListener('click', e => { if (!tstDropdown.contains(e.target) && e.target !== tstSearchInput) tstDropdown.style.display = 'none'; });

        function tstLiveSelect(key, ori, el) {
            tstCurStyle = key;
            document.querySelectorAll('.tpl-tst-card').forEach(c => c.classList.remove('selected'));
            if (el) el.classList.add('selected');
            const box = document.getElementById('tstPreviewBox');
            const badge = document.getElementById('tstPreviewBadge');
            const border = document.getElementById('tstPrevBorder');
            box.classList.toggle('lp-landscape', ori === 'landscape');
            badge.textContent = (ori === 'landscape' ? 'Landscape ' : 'Portrait ') + <?php echo json_encode($cur_paper); ?>;
            let bhtml = '<div style="position:absolute;inset:3%;border:2px solid #a16207;"></div>';
            if (key === 'tst_madrasah_emerald') bhtml = '<div style="position:absolute;inset:3%;border:2.5px solid #065f46;border-radius:6px;"></div>';
            else if (key === 'tst_modern_corporate') bhtml = '<div style="position:absolute;top:0;bottom:0;left:0;width:24%;background:#0f172a;border-right:3px solid #b45309;"></div>';
            else if (key === 'tst_duo_half_page') bhtml = '<div style="position:absolute;top:3%;left:4%;right:4%;height:44%;border:1.5px solid #0d9488;"></div><div style="position:absolute;top:50%;left:4%;right:4%;border-top:1px dashed #64748b;"></div><div style="position:absolute;bottom:3%;left:4%;right:4%;height:44%;border:1.5px solid #0d9488;"></div>';
            else if (key === 'tst_landscape_cambridge' || key === 'tst_cadet_academic') bhtml = '<div style="position:absolute;inset:3%;border:3px solid #1e3a8a;"></div><div style="position:absolute;inset:5%;border:1px dashed #b45309;"></div>';
            border.innerHTML = bhtml;
        }

        function tstUpdateLivePreview() {
            const lang = document.getElementById('tstLangSelect').value;
            const cond = document.getElementById('tstConductSelect').value;
            const bodyEl = document.getElementById('tstPrevBody');
            if (!tstSelected) {
                bodyEl.textContent = lang === 'bn' ? 'শিক্ষার্থী নির্বাচন করুন প্রশংসাপত্র প্রিভিউ দেখতে...' : 'It is hereby certified that [Student Name], student of Class [Class] of this institution, bears ' + cond + ' moral character...';
                return;
            }
            const s = tstSelected;
            bodyEl.innerHTML = lang === 'bn'
                ? `এই মর্মে প্রত্যয়ন করা যাচ্ছে যে, <b>${tstEsc(s.name)}</b> (আইডি: <b>${tstEsc(s.sid)}</b>, রোল: <b>${tstEsc(s.roll)}</b>), শ্রেণি <b>${tstEsc(s.class)}</b>, শিক্ষাবর্ষ <b>${tstEsc(s.session)}</b>-এর নিয়মিত শিক্ষার্থী। তার আচরণ ও চরিত্র <b>${tstEsc(cond)}</b>।`
                : `It is hereby certified that <b>${tstEsc(s.name)}</b>, student of Class <b>${tstEsc(s.class)}</b>, Roll <b>${tstEsc(s.roll)}</b> (ID: <b>${tstEsc(s.sid)}</b>), Session <b>${tstEsc(s.session)}</b>, bears <b>${tstEsc(cond)}</b> moral character and exemplary conduct.`;
        }
        tstLiveSelect(tstCurStyle, <?php echo json_encode(($cur_ori === 'auto' ? ($tst_templates[$active_style]['orientation'] ?? 'portrait') : $cur_ori)); ?>, null);
        tstUpdateLivePreview();
    </script>
<?php endif; ?>
