<?php
// admin/finance_money_receipt_settings.php - Finance Module > Money Receipt Settings
// Money Receipt প্রিন্ট করার সময় কোন টেম্পলেট, কোন কপি (Student/Office/Bank), কোন পেপার সাইজ
// (A4 Portrait/Landscape/Half), Due দেখাবে কিনা ইত্যাদি এখান থেকে কন্ট্রোল হয় —
// এই একটা সেটিং পুরো সফটওয়্যারের সবগুলো Money Receipt প্রিন্ট বাটন ও SMS লিংকের জন্য প্রযোজ্য।

require_once __DIR__ . '/../config/money_receipt_render.php';
require_once __DIR__ . '/../config/branding_policy.php';

function mrs_e($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

mr_ensure_settings_schema($pdo);

$mrs_templates = mr_valid_templates();
$mrs_copy_types = [
    'student'       => 'শুধু Student Copy',
    'office_student' => 'Office Copy + Student Copy',
    'office_bank_student' => 'Office Copy + Bank Copy + Student Copy',
];
$mrs_paper_sizes = [
    'a4_portrait'  => 'A4 Portrait (সিলেক্ট করা সবগুলো কপি একই A4 পেজে প্রিন্ট হবে)',
    'a4_landscape' => 'A4 Landscape (সিলেক্ট করা সবগুলো কপি একই A4 পেজে পাশাপাশি, লম্বালম্বি)',
    'a5'           => 'A5 (প্রতিটা কপি আলাদা আলাদা A5 সাইজের পেজে আলাদাভাবে প্রিন্ট হবে)',
];

$mrs_brand_pol = erp_branding_surface_policy('money_receipt');
$mrs_brand_can_toggle = erp_branding_can_school_toggle('money_receipt');

// -----------------------------------------------------------
// সেভ
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_mr_settings'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['mrs_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=finance_money_receipt_settings');
        exit();
    }

    $receipt_template = trim((string) ($_POST['receipt_template'] ?? 'classic_stamp'));
    if (!isset($mrs_templates[$receipt_template])) { $receipt_template = 'classic_stamp'; }

    $copy_type = $_POST['copy_type'] ?? 'student';
    if (!isset($mrs_copy_types[$copy_type])) { $copy_type = 'student'; }

    $paper_size = $_POST['paper_size'] ?? 'a4_portrait';
    if (!isset($mrs_paper_sizes[$paper_size])) { $paper_size = 'a4_portrait'; }
    $color_mode = ($_POST['color_mode'] ?? 'color') === 'grayscale' ? 'grayscale' : 'color';

    $show_due = isset($_POST['show_due']) ? 1 : 0;
    $show_waiver = isset($_POST['show_waiver']) ? 1 : 0;
    $show_waiver_student = isset($_POST['show_waiver_student']) ? 1 : 0;
    $allow_instant_waiver = isset($_POST['allow_instant_waiver']) ? 1 : 0;
    $show_logo = isset($_POST['show_logo']) ? 1 : 0;
    $show_signature = isset($_POST['show_signature']) ? 1 : 0;
    $cur_row = $pdo->query("SELECT show_powered_by FROM finance_money_receipt_settings WHERE id = 1")->fetch();
    $show_powered_by = $mrs_brand_can_toggle
        ? (isset($_POST['show_powered_by']) ? 1 : 0)
        : (int) ($cur_row['show_powered_by'] ?? 1);
    $footer_note = trim($_POST['footer_note'] ?? '');
    if (mb_strlen($footer_note) > 255) { $footer_note = mb_substr($footer_note, 0, 255); }

    $stmt = $pdo->prepare(
        "UPDATE finance_money_receipt_settings
         SET receipt_template = ?, copy_type = ?, paper_size = ?, color_mode = ?, show_due = ?, show_waiver = ?, show_waiver_student = ?, allow_instant_waiver = ?, show_logo = ?, show_signature = ?, show_powered_by = ?, footer_note = ?
         WHERE id = 1"
    );
    $stmt->execute([$receipt_template, $copy_type, $paper_size, $color_mode, $show_due, $show_waiver, $show_waiver_student, $allow_instant_waiver, $show_logo, $show_signature, $show_powered_by, $footer_note ?: null]);

    sec_log_activity($pdo, 'Finance', 'Update', 'Money Receipt Settings আপডেট করা হয়েছে (' . $receipt_template . ').');
    $_SESSION['mrs_msg'] = 'Money Receipt Settings সেভ করা হয়েছে।';
    header('Location: index.php?page=finance_money_receipt_settings');
    exit();
}

$settings = $pdo->query("SELECT * FROM finance_money_receipt_settings WHERE id = 1")->fetch();
$active_tpl = isset($mrs_templates[$settings['receipt_template'] ?? '']) ? (string) $settings['receipt_template'] : 'classic_stamp';
$eff_powered = erp_branding_resolve_show('money_receipt', !isset($settings['show_powered_by']) || !empty($settings['show_powered_by']));
$mrs_msg = $_SESSION['mrs_msg'] ?? '';
$mrs_err = $_SESSION['mrs_err'] ?? '';
unset($_SESSION['mrs_msg'], $_SESSION['mrs_err']);
?>

<div class="card-custom" style="max-width: 860px;">
    <h5 class="fw-bold mb-3"><i class="fa-solid fa-receipt"></i> Money Receipt Settings</h5>
    <p class="text-muted small">এই সেটিংস অনুযায়ীই Student Fees Collection, Quick Collection, Fees Re-collection,
        Money Receipt List এবং অভিভাবকের SMS রিসিট লিংক (<code>mr.php</code> / <code>money_receipt.php</code>) রেন্ডার হবে।</p>

    <?php if ($mrs_msg): ?><div class="alert alert-success py-2"><?php echo mrs_e($mrs_msg); ?></div><?php endif; ?>
    <?php if ($mrs_err): ?><div class="alert alert-danger py-2"><?php echo mrs_e($mrs_err); ?></div><?php endif; ?>

    <form method="POST" action="index.php?page=finance_money_receipt_settings">
        <?php echo csrf_field(); ?>

        <label class="form-label fw-bold">Money Receipt টেম্পলেট (৬টি প্রিমিয়াম স্টাইল)</label>
        <div class="row g-2 mb-4">
            <?php foreach ($mrs_templates as $tkey => $tmeta): ?>
                <div class="col-md-6">
                    <label class="border rounded p-3 d-flex align-items-start gap-2 h-100 <?php echo $active_tpl === $tkey ? 'border-primary bg-primary bg-opacity-10' : 'bg-light bg-opacity-50'; ?>" style="cursor:pointer;">
                        <input class="form-check-input mt-1" type="radio" name="receipt_template" value="<?php echo mrs_e($tkey); ?>" <?php echo $active_tpl === $tkey ? 'checked' : ''; ?>>
                        <span>
                            <span class="fw-bold d-block"><?php echo mrs_e($tmeta['label']); ?></span>
                            <?php if (!empty($tmeta['badge'])): ?><span class="badge bg-white text-secondary border mb-1" style="font-size:10px;"><?php echo mrs_e($tmeta['badge']); ?></span><?php endif; ?>
                            <span class="text-muted small d-block"><?php echo mrs_e($tmeta['desc']); ?></span>
                        </span>
                    </label>
                </div>
            <?php endforeach; ?>
        </div>

        <label class="form-label fw-bold">রিসিটে কোন কোন কপি প্রিন্ট হবে?</label>
        <div class="mb-4">
            <?php foreach ($mrs_copy_types as $key => $label): ?>
                <div class="form-check mb-1">
                    <input class="form-check-input" type="radio" name="copy_type" id="ct_<?php echo $key; ?>" value="<?php echo $key; ?>" <?php echo $settings['copy_type'] === $key ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="ct_<?php echo $key; ?>"><?php echo mrs_e($label); ?></label>
                </div>
            <?php endforeach; ?>
        </div>

        <label class="form-label fw-bold">পেপার সাইজ / লেআউট</label>
        <div class="mb-3">
            <?php foreach ($mrs_paper_sizes as $key => $label): ?>
                <div class="form-check mb-1">
                    <input class="form-check-input" type="radio" name="paper_size" id="ps_<?php echo $key; ?>" value="<?php echo $key; ?>" <?php echo $settings['paper_size'] === $key ? 'checked' : ''; ?>>
                    <label class="form-check-label" for="ps_<?php echo $key; ?>"><?php echo mrs_e($label); ?></label>
                </div>
            <?php endforeach; ?>
        </div>

        <label class="form-label fw-bold">প্রিন্ট কালার মোড</label>
        <div class="mb-4 d-flex gap-3">
            <?php $cur_cm = ($settings['color_mode'] ?? 'color') === 'grayscale' ? 'grayscale' : 'color'; ?>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="color_mode" id="cm_color" value="color" <?php echo $cur_cm === 'color' ? 'checked' : ''; ?>>
                <label class="form-check-label" for="cm_color">Full Color</label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="color_mode" id="cm_gray" value="grayscale" <?php echo $cur_cm === 'grayscale' ? 'checked' : ''; ?>>
                <label class="form-check-label" for="cm_gray">Ink-Saver Grayscale (B&amp;W)</label>
            </div>
        </div>

        <label class="form-label fw-bold">অন্যান্য অপশন</label>
        <div class="mb-4">
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="show_due" name="show_due" <?php echo $settings['show_due'] ? 'checked' : ''; ?>>
                <label class="form-check-label" for="show_due">রিসিটে বকেয়া (Due) দেখাবে</label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="show_waiver" name="show_waiver" <?php echo !empty($settings['show_waiver']) ? 'checked' : ''; ?>>
                <label class="form-check-label" for="show_waiver">Office Copy ও Bank Copy-তে Fee, Waiver ও Paid আলাদা দেখাবে</label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="show_waiver_student" name="show_waiver_student" <?php echo !empty($settings['show_waiver_student']) ? 'checked' : ''; ?>>
                <label class="form-check-label" for="show_waiver_student">Student Copy-তে Fee, Waiver ও Paid আলাদা দেখাবে <span class="text-muted small">(বন্ধ থাকলে শুধু Paid অঙ্ক দেখাবে)</span></label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="allow_instant_waiver" name="allow_instant_waiver" <?php echo !empty($settings['allow_instant_waiver']) ? 'checked' : ''; ?>>
                <label class="form-check-label" for="allow_instant_waiver">Fees Collection পেজগুলোতে Instant Waiver দেওয়ার অপশন চালু <span class="text-muted small">(চালু করলে Student Fees Collection ও Quick Collection পেজে Waiver ঘর দেখাবে, যেটা Waiver Report-এ যোগ হবে)</span></label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="show_logo" name="show_logo" <?php echo $settings['show_logo'] ? 'checked' : ''; ?>>
                <label class="form-check-label" for="show_logo">প্রতিষ্ঠানের লোগো দেখাবে</label>
            </div>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="show_signature" name="show_signature" <?php echo $settings['show_signature'] ? 'checked' : ''; ?>>
                <label class="form-check-label" for="show_signature">স্বাক্ষরের ঘর (Account/Principal/Officer) দেখাবে</label>
            </div>
            <?php if ($mrs_brand_can_toggle): ?>
            <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" role="switch" id="show_powered_by" name="show_powered_by" <?php echo $eff_powered ? 'checked' : ''; ?>>
                <label class="form-check-label" for="show_powered_by">রিসিট ফুটারে "Powered by TechTeam" দেখাবে</label>
            </div>
            <?php elseif ($mrs_brand_pol === 'force_on'): ?>
                <div class="mb-2"><span class="badge bg-light text-secondary border"><i class="fa-solid fa-lock me-1"></i>Powered by TechTeam: Locked ON</span></div>
            <?php elseif ($mrs_brand_pol === 'force_off'): ?>
                <div class="mb-2"><span class="badge bg-light text-secondary border">White-label (Powered by OFF)</span></div>
            <?php endif; ?>
        </div>

        <div class="mb-4">
            <label class="form-label fw-bold" for="footer_note">ফুটার নোট (ঐচ্ছিক)</label>
            <input type="text" class="form-control" id="footer_note" name="footer_note" maxlength="255" placeholder="যেমনঃ ধন্যবাদান্তে, রশিদ ছাড়া টাকা ফেরত/দাবি গ্রহণযোগ্য নয়।" value="<?php echo mrs_e($settings['footer_note']); ?>">
        </div>

        <button type="submit" name="save_mr_settings" class="btn btn-primary fw-bold px-4"><i class="fa-solid fa-floppy-disk"></i> সেভ করুন</button>
    </form>
</div>
