<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_admission_form')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_admission_form.php - ভর্তি ফরম প্রিন্ট
// - id প্যারামিটার ছাড়া ওপেন হলে (Sidebar > Admission Module > Print Admission Form): ফাঁকা ফরম টেমপ্লেট
// - id প্যারামিটার সহ ওপেন হলে (Student List / Student Admission > Print বাটন): ওই শিক্ষার্থীর তথ্য ভরা ফরম
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch();
if (!$inst) {
    $inst = ['institute_name' => 'School Name', 'phone_number' => '', 'email' => '', 'logo_path' => null];
}

function pv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$pf_layouts = [
    'classic'               => 'Classic Formal Form',
    'modern_executive'      => 'Modern Executive (Pill + QR)',
    'international_dossier' => 'International IB / Cambridge Dossier',
    'compact_single_page'   => 'Compact 1-Page + Tear-Off Slip',
];
$pf_layout = isset($pf_layouts[$_GET['layout'] ?? '']) ? (string) $_GET['layout'] : 'classic';
$pf_paper  = isset($_GET['paper']) && in_array(strtoupper((string) $_GET['paper']), ['A4', 'LETTER', 'LEGAL'], true)
    ? strtoupper((string) $_GET['paper']) : 'A4';
$pf_color  = (($_GET['color'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$show_powered = erp_branding_resolve_show('certificate_suite', true);

// institute address ফিল্ড আলাদা নেই institute_settings-এ, তাই branches টেবিলের প্রথম active branch থেকে ঠিকানা টানার চেষ্টা করা হচ্ছে
$fr_bid2 = branch_current_id();
if ($fr_bid2 !== null) {
    $branch_stmt2 = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $branch_stmt2->execute([$fr_bid2]);
    $branch = $branch_stmt2->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}

// ------- Student লোড করা (id দেওয়া থাকলে) -------
$pf_id = (int) ($_GET['id'] ?? 0);
$stu = null;
if ($pf_id > 0) {
    $pf_where = ['s.id = ?'];
    $pf_params = [$pf_id];
    branch_apply_filter($pf_where, $pf_params, 's.branch_id');
    $stmt = $pdo->prepare(
        "SELECT s.*, ses.session_name, sh.shift_name, c.class_name, c.medium_id,
                m.medium_name, sec.section_name, g.group_name, pc.class_name AS prev_class_name
         FROM students s
         LEFT JOIN academic_sessions ses ON ses.id = s.session_id
         LEFT JOIN academic_shifts sh ON sh.id = s.shift_id
         LEFT JOIN academic_classes c ON c.id = s.class_id
         LEFT JOIN academic_mediums m ON m.id = c.medium_id
         LEFT JOIN academic_sections sec ON sec.id = s.section_id
         LEFT JOIN academic_groups g ON g.id = s.group_id
         LEFT JOIN academic_classes pc ON pc.id = s.prev_class_id
         WHERE " . implode(' AND ', $pf_where)
    );
    $stmt->execute($pf_params);
    $stu = $stmt->fetch();
}

if ($stu) {
    $session_name = $stu['session_name'] ?? '';
} else {
    $current_session = $pdo->query("SELECT session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
    $session_name = $current_session['session_name'] ?? date('Y');
}

// ফরমের একটা লাইন প্রিন্ট করার হেল্পার — student ডেটা থাকলে ভরা মান দেখাবে, না থাকলে ফাঁকা ড্যাশড লাইন
function pf_field(string $label_en, string $label_bn, ?string $value = null): void {
    echo '<div class="pf-field"><span class="pf-label" data-en="' . pv($label_en) . '" data-bn="' . pv($label_bn) . '"></span>'
       . '<span class="pf-blank">' . pv($value) . '</span></div>';
}

// Yes/No বা Male/Female টাইপ চেকবক্স গ্রুপ প্রিন্ট করার হেল্পার — student ডেটা থাকলে সঠিক অপশনটা টিক দেখাবে
function pf_check(string $label_en, string $label_bn, array $options, ?string $selected = null): void {
    echo '<div class="pf-field"><span class="pf-label" data-en="' . pv($label_en) . '" data-bn="' . pv($label_bn) . '"></span><div class="pf-checkbox-group">';
    foreach ($options as $opt_en => $opt_bn) {
        $checked = ($selected !== null && strcasecmp($selected, $opt_en) === 0) ? 'checked' : '';
        echo '<label><input type="checkbox" disabled ' . $checked . '> <span data-en="' . pv($opt_en) . '" data-bn="' . pv($opt_bn) . '"></span></label>';
    }
    echo '</div></div>';
}
?>

<style>
    <?php echo dt_page_print_css($pf_paper, 'portrait', $pf_layout === 'compact_single_page' ? 'narrow' : 'normal'); ?>
    @page { margin-bottom: 14mm; }
    @media print {
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        .no-print { display: none !important; }
        .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        body { background: #fff !important; }
        .print-form-wrap { box-shadow: none !important; border: none !important; padding: 0 !important; max-width: 100% !important; }
    }
    .print-form-wrap.dt-grayscale { filter: grayscale(100%) contrast(108%); }
    .print-form-wrap { background: #fff; max-width: 950px; margin: 0 auto; padding: 30px; border: 1px solid #ddd; }
    .pf-section-title { background: #f1f1f1; padding: 6px 12px; font-weight: bold; font-size: 14px; border: 1px solid #ddd; margin-top: 18px; margin-bottom: 12px; }
    .pf-row { display: flex; flex-wrap: wrap; margin-bottom: 10px; font-size: 13.5px; }
    .pf-field { width: 50%; display: flex; align-items: baseline; gap: 8px; margin-bottom: 8px; padding-right: 15px; }
    .pf-label { white-space: nowrap; color: #333; }
    .pf-blank { flex: 1; border-bottom: 1px dashed #94a3b8; min-width: 60px; font-weight: 600; color: #0a2540; padding-bottom: 1px; }
    .pf-checkbox-group { display: flex; gap: 15px; flex-wrap: wrap; }
    .pf-checkbox-group label { display: flex; align-items: center; gap: 4px; white-space: nowrap; font-size: 13.5px; }
    .pf-signature { border-top: 1px solid #333; width: 200px; text-align: center; padding-top: 4px; font-size: 12px; }

    /* --- Modern Executive Layout --- */
    .print-form-wrap.tpl-modern_executive {
        border: 1px solid #cbd5e1; border-top: 6px solid #1e3a8a; border-radius: 10px;
        box-shadow: 0 4px 18px rgba(15, 23, 42, 0.08);
    }
    .print-form-wrap.tpl-modern_executive .pf-section-title {
        background: #eff6ff; color: #1e3a8a; border: none; border-left: 4px solid #1e3a8a; border-radius: 4px;
    }
    .print-form-wrap.tpl-modern_executive .pf-photo-box {
        border-radius: 10px !important; border: 2px solid #1e3a8a !important; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.12);
    }

    /* --- International IB/Cambridge Dossier --- */
    .print-form-wrap.tpl-international_dossier {
        border: 2px solid #0f172a; border-top: 8px solid #0f172a; box-shadow: 0 6px 24px rgba(15,23,42,.1);
    }
    .print-form-wrap.tpl-international_dossier .pf-section-title {
        background: #0f172a; color: #fbbf24; border: none; border-radius: 3px; letter-spacing: 0.4px; text-transform: uppercase; font-size: 12.5px;
    }
    .print-form-wrap.tpl-international_dossier .pf-photo-box { border: 2px solid #b45309 !important; }

    /* --- Compact Single Page + Tear-off --- */
    .print-form-wrap.tpl-compact_single_page { padding: 14px 18px; }
    .print-form-wrap.tpl-compact_single_page .pf-section-title { margin-top: 8px; margin-bottom: 6px; padding: 3px 10px; font-size: 12.5px; background: #f8fafc; border-left: 3px solid #0f766e; }
    .print-form-wrap.tpl-compact_single_page .pf-row { margin-bottom: 4px; font-size: 12px; }
    .print-form-wrap.tpl-compact_single_page .pf-field { margin-bottom: 4px; }

    .print-form-wrap.tpl-classic .pf-exec-only { display: none !important; }
    .print-form-wrap:not(.tpl-classic) .pf-classic-only { display: none !important; }
    .print-form-wrap:not(.tpl-international_dossier) .pf-intl-only { display: none !important; }
    .print-form-wrap:not(.tpl-compact_single_page) .pf-tearoff-only { display: none !important; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div class="d-flex align-items-center gap-2 flex-wrap">
        <select id="pfLang" class="form-select form-select-sm" style="width:auto;" onchange="switchPfLang()">
            <option value="en" selected>English</option>
            <option value="bn">Bangla (বাংলা)</option>
        </select>
        <select id="pfLayoutSelect" class="form-select form-select-sm" style="width:auto;" onchange="pfNav('layout', this.value)">
            <?php foreach ($pf_layouts as $lk => $ll): ?>
                <option value="<?php echo pv($lk); ?>" <?php echo $pf_layout === $lk ? 'selected' : ''; ?>><?php echo pv($ll); ?></option>
            <?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" style="width:auto;" onchange="pfNav('paper', this.value)">
            <?php foreach (['A4', 'LETTER', 'LEGAL'] as $pk): ?>
                <option value="<?php echo $pk; ?>" <?php echo $pf_paper === $pk ? 'selected' : ''; ?>><?php echo $pk; ?></option>
            <?php endforeach; ?>
        </select>
        <select class="form-select form-select-sm" style="width:auto;" onchange="pfNav('color', this.value)">
            <option value="color" <?php echo $pf_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
            <option value="grayscale" <?php echo $pf_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
        </select>
    </div>
    <button type="button" class="btn btn-primary btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
</div>
<script>
    function pfNav(k, v) {
        const u = new URL(window.location.href);
        u.searchParams.set(k, v);
        window.location.href = u.toString();
    }
</script>

<?php
$pf_qr_payload = 'ADMF|' . ($stu ? ($stu['student_id'] ?? $pf_id) : 'BLANK') . '|S:' . $session_name;
?>
<div id="pfWrap" class="print-form-wrap tpl-<?php echo pv($pf_layout); ?> <?php echo $pf_color === 'grayscale' ? 'dt-grayscale' : ''; ?>">
    <div class="d-flex justify-content-between align-items-start gap-2">
        <div style="width:95px;">
            <?php if (!empty($inst['logo_path'])): ?>
                <img src="../<?php echo pv($inst['logo_path']); ?>" style="max-width:90px;max-height:90px;">
            <?php endif; ?>
        </div>
        <div class="text-center flex-grow-1">
            <h4 class="fw-bold text-primary mb-1"><?php echo pv($inst['institute_name']); ?></h4>
            <p class="mb-0 small text-muted">
                <?php if ($branch): ?>(<?php echo pv($branch['address']); ?>, <?php echo pv($branch['city']); ?>-<?php echo pv($branch['zip_code']); ?>)<br><?php endif; ?>
                <?php if (!empty($inst['phone_number'])): ?>Phone: <?php echo pv($inst['phone_number']); ?><br><?php endif; ?>
                <?php if (!empty($inst['facebook_page'])): ?><span class="text-primary"><?php echo pv($inst['facebook_page']); ?></span><br><?php endif; ?>
                <?php if (!empty($inst['phone_number'])): ?>Mobile: <?php echo pv($inst['phone_number']); ?><?php endif; ?>
            </p>
        </div>
        <div class="d-flex align-items-start gap-2">
            <div class="pf-exec-only text-center">
                <?php echo dt_qr_img($pf_qr_payload, 62); ?>
            </div>
            <?php if ($stu && !empty($stu['photo_path'])): ?>
                <img src="../<?php echo pv($stu['photo_path']); ?>" class="pf-photo-box" style="width:100px;height:100px;object-fit:cover;border:1px solid #999;">
            <?php else: ?>
                <div class="pf-photo-box" style="width:100px;height:100px;border:1px solid #999;display:flex;align-items:center;justify-content:center;color:#999;font-size:12px;">Photo</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="text-center mt-2 mb-3">
        <span class="pf-classic-only border px-3 py-1 d-inline-block" data-en="Admission Form for Session" data-bn="ভর্তি ফরম, শিক্ষাবর্ষ"> - <?php echo pv($session_name); ?></span>
        <span class="pf-exec-only">
            <?php echo dt_ribbon_badge('Admission Form — Session ' . $session_name, 'linear-gradient(135deg, #1d4ed8, #1e3a8a)'); ?>
        </span>
    </div>

    <div class="pf-section-title" data-en="Academic Information (For office use only)" data-bn="একাডেমিক তথ্য (শুধু অফিসের ব্যবহারের জন্য)"></div>
    <div class="pf-row">
        <?php
        pf_field('Session', 'সেশন', $stu['session_name'] ?? null);
        pf_field('Medium', 'মাধ্যম', $stu['medium_name'] ?? null);
        pf_field('Shift', 'শিফট', $stu['shift_name'] ?? null);
        pf_field('Class', 'শ্রেণি', $stu['class_name'] ?? null);
        pf_field('Group', 'গ্রুপ', $stu['group_name'] ?? null);
        pf_field('Section', 'শাখা', $stu['section_name'] ?? null);
        pf_field('Student ID', 'স্টুডেন্ট আইডি', $stu['student_id'] ?? null);
        pf_field('Roll', 'রোল', $stu['roll_no'] ?? null);
        pf_field('Registration No.', 'রেজিস্ট্রেশন নং', null); // এই ফিল্ড এই সিস্টেমে ট্র্যাক করা হয় না, অফিস হাতে লিখবে
        pf_check('HSP Stipend Holder', 'উপবৃত্তি প্রাপ্ত', ['Yes' => 'হ্যাঁ', 'No' => 'না'], null); // এই সিস্টেমে ট্র্যাক করা হয় না
        ?>
    </div>

    <div class="pf-section-title" data-en="Personal Information" data-bn="ব্যক্তিগত তথ্য"></div>
    <div class="pf-row">
        <?php
        pf_field('Name (English)', 'নাম (ইংরেজি)', $stu['name_en'] ?? null);
        pf_field('Email', 'ইমেইল', $stu['email'] ?? null);
        pf_field('Name (Bangla)', 'নাম (বাংলা)', $stu['name_bn'] ?? null);
        pf_field('Mobile', 'মোবাইল', $stu['mobile'] ?? null);
        pf_field('Date of Birth', 'জন্ম তারিখ', $stu['dob'] ?? null);
        pf_field('Blood Group', 'রক্তের গ্রুপ', $stu['blood_group'] ?? null);
        pf_field('Birth Registration No.', 'জন্ম নিবন্ধন নং', $stu['birth_reg_no'] ?? null);
        pf_field('Religion', 'ধর্ম', $stu['religion'] ?? null);
        pf_check('Gender', 'লিঙ্গ', ['Male' => 'পুরুষ', 'Female' => 'মহিলা'], $stu['gender'] ?? null);
        pf_field('Nationality', 'জাতীয়তা', $stu['nationality'] ?? null);
        pf_check('Orphan', 'এতিম', ['Yes' => 'হ্যাঁ', 'No' => 'না'], $stu['orphan'] ?? null);
        pf_field('Disability Status', 'প্রতিবন্ধিতা', $stu['disability_status'] ?? null);
        pf_check('Working Student', 'কর্মজীবী শিক্ষার্থী', ['Yes' => 'হ্যাঁ', 'No' => 'না'], $stu['working_student'] ?? null);
        pf_field('Member of the Family', 'পরিবারের সদস্য সংখ্যা', null); // এই ফিল্ড এই সিস্টেমে ট্র্যাক করা হয় না
        ?>
    </div>

    <div class="pf-section-title" data-en="Previous School Information" data-bn="পূর্ববর্তী বিদ্যালয়ের তথ্য"></div>
    <div class="pf-row">
        <?php
        pf_field('Previous School Name', 'পূর্ববর্তী বিদ্যালয়ের নাম', $stu['prev_school_name'] ?? null);
        pf_field('Previous Class', 'পূর্ববর্তী শ্রেণি', $stu['prev_class_name'] ?? null);
        pf_field('Previous Section', 'পূর্ববর্তী শাখা', $stu['prev_section'] ?? null);
        pf_field('Previous Result', 'পূর্ববর্তী ফলাফল', $stu['prev_result'] ?? null);
        pf_field('Previous Roll', 'পূর্ববর্তী রোল', $stu['prev_roll'] ?? null);
        ?>
    </div>

    <div class="pf-section-title" data-en="Parents Information" data-bn="অভিভাবকের তথ্য"></div>
    <div class="pf-row">
        <?php
        pf_field("Father's Name", 'পিতার নাম', $stu['father_name'] ?? null);
        pf_field("Mother's Name", 'মাতার নাম', $stu['mother_name'] ?? null);
        pf_field("Father's NID", 'পিতার এনআইডি', $stu['father_nid'] ?? null);
        pf_field("Mother's NID", 'মাতার এনআইডি', $stu['mother_nid'] ?? null);
        pf_field("Father's Profession", 'পিতার পেশা', $stu['father_profession'] ?? null);
        pf_field("Mother's Profession", 'মাতার পেশা', $stu['mother_profession'] ?? null);
        pf_field("Father's Phone", 'পিতার ফোন', $stu['father_phone'] ?? null);
        pf_field("Mother's Phone", 'মাতার ফোন', $stu['mother_phone'] ?? null);
        pf_field('Yearly Income', 'বাৎসরিক আয়', $stu['yearly_income'] ?? null);
        pf_check('Land Less', 'ভূমিহীন', ['Yes' => 'হ্যাঁ', 'No' => 'না'], $stu['landless'] ?? null);
        ?>
    </div>

    <div class="pf-section-title" data-en="Guardian's Information" data-bn="অভিভাবক/গার্ডিয়ানের তথ্য"></div>
    <div class="pf-row">
        <?php
        pf_field("Guardian's Name", 'গার্ডিয়ানের নাম', $stu['guardian_name'] ?? null);
        pf_field("Guardian's Phone", 'গার্ডিয়ানের ফোন', $stu['guardian_phone'] ?? null);
        pf_field('Relation With Student', 'শিক্ষার্থীর সাথে সম্পর্ক', $stu['guardian_relation'] ?? null);
        pf_field("Guardian's Profession", 'গার্ডিয়ানের পেশা', $stu['guardian_profession'] ?? null);
        ?>
    </div>

    <div class="pf-section-title" data-en="Contact Information" data-bn="যোগাযোগের তথ্য"></div>
    <div class="pf-row">
        <?php
        pf_field('Present Address', 'বর্তমান ঠিকানা', $stu['present_address'] ?? null);
        pf_field('Permanent Address', 'স্থায়ী ঠিকানা', $stu['permanent_address'] ?? null);
        ?>
    </div>

    <div class="pf-section-title" data-en="Comment" data-bn="মন্তব্য"></div>
    <div style="border:1px solid #ddd;height:70px;margin-bottom:25px;padding:6px 10px;font-size:13px;"><?php echo pv($stu['comments'] ?? ''); ?></div>

    <div class="pf-intl-only border rounded p-2 mt-3 bg-light" style="font-size:11.5px;">
        <strong>Guardian Declaration &amp; Medical/Document Checklist:</strong>
        I certify that all details supplied above are accurate to the best of my knowledge and agree to abide by institutional rules.
        <span class="ms-2">[ ] Birth Reg &nbsp; [ ] Prev Marksheet/TC &nbsp; [ ] 2x Photos &nbsp; [ ] Medical Fit</span>
    </div>

    <div class="d-flex justify-content-between mt-5" style="page-break-inside:avoid;break-inside:avoid;">
        <div class="pf-signature" data-en="Signature of Student" data-bn="শিক্ষার্থীর স্বাক্ষর"></div>
        <div class="pf-signature" data-en="Signature of Guardian" data-bn="অভিভাবকের স্বাক্ষর"></div>
        <div class="pf-signature" data-en="Signature of Teacher" data-bn="শিক্ষকের স্বাক্ষর"></div>
    </div>

    <div class="pf-tearoff-only mt-3" style="page-break-inside:avoid;break-inside:avoid;">
        <?php echo dt_counterfoil_cut_line_svg('TEAR OFF — APPLICANT ACKNOWLEDGEMENT SLIP'); ?>
        <div class="border rounded p-2 d-flex justify-content-between align-items-center small bg-light">
            <div>
                <strong><?php echo pv($inst['institute_name']); ?></strong> &bull; Session: <?php echo pv($session_name); ?><br>
                Applicant: <strong><?php echo pv($stu['name_en'] ?? '______________________'); ?></strong> &bull; ID: <strong><?php echo pv($stu['student_id'] ?? '__________'); ?></strong>
            </div>
            <div class="text-end">
                <div style="border-top:1px solid #333;width:150px;margin-top:40px;padding-top:2px;font-size:11px;text-align:center;">Receiving Officer</div>
            </div>
        </div>
    </div>
    <?php echo erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $show_powered, 'size' => 'full', 'fixed_print' => true, 'class' => 'mt-3']); ?>
</div>

<?php echo dt_qr_script(); ?>
<script>
function switchPfLang() {
    const lang = document.getElementById('pfLang').value || 'en';
    document.querySelectorAll('[data-en]').forEach(el => {
        el.textContent = el.dataset[lang] || el.dataset.en;
    });
}
function switchPfLayout(layout) {
    const wrap = document.getElementById('pfWrap');
    if (!wrap) return;
    wrap.classList.remove('tpl-classic', 'tpl-modern_executive');
    wrap.classList.add('tpl-' + (layout === 'modern_executive' ? 'modern_executive' : 'classic'));
    try {
        const u = new URL(window.location.href);
        u.searchParams.set('layout', layout);
        window.history.replaceState({}, '', u.toString());
    } catch (e) {}
}
switchPfLang();
</script>
