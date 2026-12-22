<?php
// admission_slip.php - Register করার পর রিডাইরেক্ট হয়ে আসা প্রিন্টযোগ্য Admission Slip
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/admission_fee_helpers.php';
require_once __DIR__ . '/config/document_templates.php';
require_once __DIR__ . '/config/branding_policy.php';
af_ensure_tables($pdo);

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');

function asv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$as_layouts = [
    'classic'              => 'Classic Layout',
    'modern_executive'     => 'Modern Executive (Pill + QR)',
    'dual_counterfoil'     => 'Dual 2-Up (Applicant + Office Copy)',
    'compact_a5_landscape' => 'Compact A5 Landscape Card',
];
$as_layout = isset($as_layouts[$_GET['layout'] ?? '']) ? (string) $_GET['layout'] : 'classic';
$as_color  = (($_GET['color'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$show_powered = erp_branding_resolve_show('certificate_suite', true);
$is_compact_or_2up = in_array($as_layout, ['dual_counterfoil', 'compact_a5_landscape'], true);

// institute_settings এ website কলাম না থাকলে নিরাপদে যোগ করে দেওয়া হচ্ছে
$col_chk = $pdo->query(
    "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'institute_settings' AND COLUMN_NAME = 'website'"
)->fetchColumn();
if (!$col_chk) {
    $pdo->exec("ALTER TABLE institute_settings ADD COLUMN website VARCHAR(255) NULL");
}

$token = trim($_GET['token'] ?? '');
$student = null;
$db_pay_status = '';
if ($token !== '') {
    $stmt = $pdo->prepare(
        "SELECT s.*, c.class_name, sh.shift_name, sec.section_name, ses.session_name, g.group_name, m.medium_name
         FROM students s
         LEFT JOIN academic_classes c ON c.id = s.class_id
         LEFT JOIN academic_shifts sh ON sh.id = s.shift_id
         LEFT JOIN academic_sections sec ON sec.id = s.section_id
         LEFT JOIN academic_sessions ses ON ses.id = s.session_id
         LEFT JOIN academic_groups g ON g.id = s.group_id
         LEFT JOIN academic_mediums m ON m.id = c.medium_id
         WHERE s.admission_slip_token = ?"
    );
    $stmt->execute([$token]);
    $student = $stmt->fetch();
    if ($student) {
        $cl_q = $pdo->prepare("SELECT status, method FROM admission_fee_claims WHERE student_pk = ? ORDER BY id DESC LIMIT 1");
        $cl_q->execute([$student['id']]);
        $db_claim = $cl_q->fetch();
        if ($db_claim) {
            if ($db_claim['status'] === 'Approved') {
                $db_pay_status = 'success';
            } elseif ($db_claim['status'] === 'Pending') {
                $db_pay_status = ($db_claim['method'] === 'AutoGateway') ? 'failed' : 'pending';
            } else {
                $db_pay_status = 'failed';
            }
        }
    }
}

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch();
if (!$inst) { $inst = ['institute_name' => '', 'phone_number' => '', 'logo_path' => null, 'website' => '']; }
$branch = null;
if ($student && !empty($student['branch_id'])) {
    $b_q = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $b_q->execute([(int) $student['branch_id']]);
    $branch = $b_q->fetch();
}
if (!$branch) {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admission Slip</title>
<style>
    * { box-sizing: border-box; }
    body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f4f6f8; margin: 0; padding: 20px; }
    .as-wrap { max-width: 760px; margin: 0 auto; }
    .as-banner { background: #d7f3e3; color: #1b5e20; padding: 12px 18px; border-radius: 6px; font-size: 14px; margin-bottom: 16px; }
    .as-print-btn-row { display: flex; justify-content: space-between; align-items: center; margin-bottom: 14px; gap: 10px; flex-wrap: wrap; }
    .as-layout-select { padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 5px; font-size: 13.5px; background: #fff; color: #0f172a; }
    .as-print-btn { background: #1565c0; color: #fff; border: none; padding: 10px 20px; border-radius: 5px; font-weight: 700; font-size: 14px; cursor: pointer; }
    .as-card { background: #fff; border: 1px solid #e0e4e8; border-radius: 6px; padding: <?php echo $as_layout === 'dual_counterfoil' ? '14px 20px' : '24px 28px'; ?>; position: relative; display: flex; flex-direction: column; min-height: <?php echo $as_layout === 'compact_a5_landscape' ? '128mm' : '134mm'; ?>; page-break-inside: avoid; break-inside: avoid; }
    .as-wrap .dt-cut-line { margin: 6px 0 !important; }
    .as-header { text-align: center; }
    .as-logo { position: absolute; left: 24px; top: 24px; max-width: 60px; max-height: 60px; }
    .as-photo { position: absolute; right: 24px; top: 24px; width: 70px; height: 80px; border: 1px solid #ccc; object-fit: cover; background: #eee; }
    .as-photo-placeholder { position: absolute; right: 24px; top: 24px; width: 70px; height: 80px; border: 1px solid #ccc; background: #eee; display: flex; align-items: center; justify-content: center; color: #aaa; font-size: 30px; }
    .as-school-name { color: #0a2540; font-weight: 800; font-size: 21px; margin: 4px 0 2px; }
    .as-school-meta { font-size: 12.5px; color: #555; margin: 2px 0; }
    .as-slip-title { margin-top: 14px; font-weight: 700; text-decoration: underline; font-size: 15px; }
    table.as-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 14px; }
    table.as-table td { border: 1px solid #d7dde3; padding: 10px 14px; }
    table.as-table td.as-label { background: #f1f6fb; font-weight: 700; width: 25%; }
    .as-sign { text-align: center; margin-top: <?php echo $is_compact_or_2up ? '36px' : '46px'; ?>; padding-top: 6px; border-top: 1px solid #333; width: 220px; margin-left: auto; font-size: 12.5px; color: #333; }

    /* --- Modern Executive Layout --- */
    .as-card.tpl-modern_executive {
        border: 1px solid #cbd5e1; border-top: 6px solid #1e3a8a; border-radius: 10px;
        box-shadow: 0 4px 18px rgba(15, 23, 42, 0.08);
    }
    .as-card.tpl-modern_executive .as-photo,
    .as-card.tpl-modern_executive .as-photo-placeholder {
        border-radius: 10px; border: 2px solid #1e3a8a; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.12);
    }
    .as-card.tpl-modern_executive table.as-table td.as-label {
        background: #eff6ff; color: #1e3a8a;
    }
    .as-card.tpl-classic .as-exec-only { display: none !important; }
    .as-card:not(.tpl-classic) .as-classic-only { display: none !important; }
    .as-card.tpl-dual_counterfoil, .as-card.tpl-compact_a5_landscape {
        border: 1.5px solid #cbd5e1; border-top: 6px solid #1e3a8a; border-radius: 10px; box-shadow: 0 4px 18px rgba(15, 23, 42, 0.08);
    }
    .as-wrap.dt-grayscale { filter: grayscale(100%) contrast(108%); }
    .as-footer-row { display: flex; justify-content: space-between; align-items: flex-end; margin-top: auto; padding-top: 10px; page-break-inside: avoid; break-inside: avoid; }
    <?php echo dt_page_print_css($as_layout === 'compact_a5_landscape' ? 'A5' : 'A4', $as_layout === 'compact_a5_landscape' ? 'landscape' : 'portrait', $as_layout === 'dual_counterfoil' ? 'narrow' : 'normal'); ?>
    @media print {
        * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        body { background: #fff; padding: 0; }
        .as-print-btn-row, .as-banner { display: none !important; }
        .as-card { border: none; box-shadow: none !important; }
        .as-card.tpl-modern_executive { border-top: 6px solid #1e3a8a !important; }
    }
</style>
</head>
<body>
<div class="as-wrap <?php echo $as_color === 'grayscale' ? 'dt-grayscale' : ''; ?>">
<?php if (!$student): ?>
    <div class="as-banner" style="background:#fdecea;color:#b71c1c;">Admission Slip খুঁজে পাওয়া যায়নি। লিংকটা সঠিক কিনা যাচাই করুন।</div>
<?php else: ?>
    <?php if ($student['status'] === 'Pending'): ?>
        <div class="as-banner">Your Admission process is completed &amp; pending for admin approval, please print admission slip for further uses.</div>
    <?php endif; ?>
    <?php if ($db_pay_status === 'pending'): ?>
        <div class="as-banner" style="background:#fff8e1;color:#8a6d00;">আপনার Admission Fee পেমেন্ট তথ্য জমা হয়েছে — Admin যাচাই করে Approve করার পর তা নিশ্চিত হবে।</div>
    <?php elseif ($db_pay_status === 'success'): ?>
        <div class="as-banner" style="background:#e8f5e9;color:#1b5e20;">আপনার Admission Fee পেমেন্ট সফল হয়েছে — ধন্যবাদ।</div>
    <?php elseif ($db_pay_status === 'failed'): ?>
        <div class="as-banner" style="background:#fdecea;color:#b71c1c;">পেমেন্ট সম্পন্ন হয়নি — Admission আবেদন জমা হয়ে গেছে, তবে ফি এখনো বাকি আছে। স্কুলে যোগাযোগ করে ম্যানুয়ালি পরিশোধ করতে পারবেন।</div>
    <?php endif; ?>

    <?php $as_qr_payload = 'ADMS|' . ($student['student_id'] ?? '') . '|S:' . ($student['session_name'] ?? ''); ?>
    <div class="as-print-btn-row">
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <select id="asLayoutSelect" class="as-layout-select" onchange="asNav('layout', this.value)">
                <?php foreach ($as_layouts as $lk => $ll): ?>
                    <option value="<?php echo asv($lk); ?>" <?php echo $as_layout === $lk ? 'selected' : ''; ?>><?php echo asv($ll); ?></option>
                <?php endforeach; ?>
            </select>
            <select class="as-layout-select" onchange="asNav('color', this.value)">
                <option value="color" <?php echo $as_color === 'color' ? 'selected' : ''; ?>>Full Color</option>
                <option value="grayscale" <?php echo $as_color === 'grayscale' ? 'selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
        </div>
        <button type="button" class="as-print-btn" onclick="window.print()"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" style="vertical-align:-2px;margin-right:4px;"><path d="M19 8H5c-1.66 0-3 1.34-3 3v6h4v4h12v-4h4v-6c0-1.66-1.34-3-3-3zm-3 11H8v-5h8v5zm3-7c-.55 0-1-.45-1-1s.45-1 1-1 1 .45 1 1-.45 1-1 1zm-1-9H6v4h12V3z"/></svg>Print</button>
    </div>
    <script>
        function asNav(k, v) {
            const u = new URL(window.location.href);
            u.searchParams.set(k, v);
            window.location.href = u.toString();
        }
    </script>

    <?php
    $as_render_card = static function (string $copy_lbl = '') use ($as_layout, $inst, $branch, $student, $as_qr_payload, $show_powered, $is_compact_or_2up): string {
        ob_start(); ?>
        <div class="as-card tpl-<?php echo asv($as_layout); ?>">
            <?php if (!empty($inst['logo_path'])): ?><img src="<?php echo asv($inst['logo_path']); ?>" class="as-logo"><?php endif; ?>
            <?php if (!empty($student['photo_path'])): ?>
                <img src="<?php echo asv($student['photo_path']); ?>" class="as-photo">
            <?php else: ?>
                <div class="as-photo-placeholder">&#128100;</div>
            <?php endif; ?>

            <div class="as-header">
                <div class="as-school-name"><?php echo asv($inst['institute_name']); ?></div>
                <?php if ($branch && !empty($branch['address'])): ?>
                    <div class="as-school-meta">(<?php echo asv($branch['address']); ?><?php echo $branch['city'] ? ', ' . asv($branch['city']) : ''; ?><?php echo $branch['zip_code'] ? '-' . asv($branch['zip_code']) : ''; ?>)</div>
                <?php endif; ?>
                <?php $phone = $inst['phone_number'] ?: ($branch['phone'] ?? ''); ?>
                <?php if ($phone): ?><div class="as-school-meta">Phone: <?php echo asv($phone); ?></div><?php endif; ?>
                <?php if (!empty($inst['website'])): ?><div class="as-school-meta" style="color:#1565c0;"><?php echo asv($inst['website']); ?></div><?php endif; ?>
                <div class="as-slip-title as-classic-only">Admission Slip for Session : <?php echo asv($student['session_name']); ?></div>
                <div class="as-exec-only" style="margin-top:12px;">
                    <?php echo dt_ribbon_badge('Admission Slip — Session ' . ($student['session_name'] ?? '') . ($copy_lbl ? ' (' . $copy_lbl . ')' : ''), 'linear-gradient(135deg, #1d4ed8, #1e3a8a)'); ?>
                </div>
            </div>

            <table class="as-table">
                <tr>
                    <td class="as-label">Student ID</td><td><?php echo asv($student['student_id']); ?></td>
                    <td class="as-label">Student Name</td><td><?php echo asv($student['name_en']); ?></td>
                </tr>
                <tr>
                    <td class="as-label">Medium</td><td><?php echo asv($student['medium_name'] ?: 'N/A'); ?></td>
                    <td class="as-label">Shift</td><td><?php echo asv($student['shift_name']); ?></td>
                </tr>
                <tr>
                    <td class="as-label">Class</td><td><?php echo asv($student['class_name']); ?></td>
                    <td class="as-label">Roll No</td><td><?php echo $student['roll_no'] !== '' ? asv($student['roll_no']) : 'পরে জানানো হবে (মেধাক্রম/লটারি অনুযায়ী)'; ?></td>
                </tr>
                <tr>
                    <td class="as-label">Section</td><td><?php echo asv($student['section_name']); ?></td>
                    <td class="as-label">Group</td><td><?php echo asv($student['group_name'] ?: 'N/A'); ?></td>
                </tr>
            </table>

            <div class="as-footer-row">
                <div class="as-exec-only" style="text-align:center;">
                    <?php echo dt_qr_img($as_qr_payload, 64); ?>
                    <div style="font-size:9.5px;color:#64748b;margin-top:2px;">Verify Slip</div>
                </div>
                <div class="as-sign">Signature of Authority</div>
            </div>
            <?php
            $as_pow_html = erp_render_powered_by_block(['surface' => 'certificate_suite', 'school_pref' => $show_powered, 'size' => ($is_compact_or_2up ? 'half' : 'full'), 'logo_prefix' => '']);
            if ($as_pow_html !== ''):
            ?>
                <div style="margin-top:8px;"><?php echo $as_pow_html; ?></div>
            <?php endif; ?>
        </div>
        <?php return (string) ob_get_clean();
    };
    if ($as_layout === 'dual_counterfoil') {
        echo $as_render_card('Applicant Copy');
        echo dt_counterfoil_cut_line_svg('CUT HERE — OFFICE COPY BELOW');
        echo $as_render_card('Office Copy');
    } else {
        echo $as_render_card();
    }
    ?>
    <?php echo dt_qr_script(); ?>
    <script>
        function switchAsLayout(layout) {
            const card = document.getElementById('asCard');
            if (!card) return;
            card.classList.remove('tpl-classic', 'tpl-modern_executive');
            card.classList.add('tpl-' + (layout === 'modern_executive' ? 'modern_executive' : 'classic'));
            try {
                const u = new URL(window.location.href);
                u.searchParams.set('layout', layout);
                window.history.replaceState({}, '', u.toString());
            } catch (e) {}
        }
    </script>
<?php endif; ?>
</div>
</body>
</html>
