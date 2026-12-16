<?php
/**
 * admin/exam_master_settings.php
 * Exam Module > Exam Settings > Exam Master Settings
 */

require_once __DIR__ . '/../config/exam_master_settings_helper.php';

function emsv($val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ems_render_yn(string $name, string $label, int $val, string $hint = ''): void
{
    $is_yes = ((int) $val === 1);
    $cls = $is_yes ? 'yn-yes' : 'yn-no';
    $txt = $is_yes ? 'Yes' : 'No';
    echo '<div class="row mb-3 align-items-center yn-row">
        <div class="col-auto">
            <input type="hidden" name="' . emsv($name) . '" id="' . emsv($name) . '_h" value="' . ($is_yes ? '1' : '0') . '">
            <button type="button" class="yn-btn ' . $cls . '" data-target="' . emsv($name) . '_h" onclick="emsYnToggle(this)">' . $txt . '</button>
        </div>
        <div class="col">
            <div class="fw-semibold text-dark">' . emsv($label) . '</div>';
    if ($hint !== '') {
        echo '<div class="small text-muted">' . emsv($hint) . '</div>';
    }
    echo '</div></div>';
}

$ems_msg = $_SESSION['ems_msg'] ?? '';
$ems_err = $_SESSION['ems_err'] ?? '';
unset($_SESSION['ems_msg'], $_SESSION['ems_err']);

$ems_can_edit = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_master_settings', 'edit');

ems_ensure_schema($pdo);

$admit_layouts   = ems_admit_layout_options();
$seat_templates  = sc_seat_templates();
$blank_templates = ebs_marks_templates();
$paper_sizes     = ['A4' => 'A4 (Standard)', 'Legal' => 'Legal (Long)', 'Letter' => 'US Letter'];
$color_modes     = ['color' => 'Color Print (Recommended)', 'grayscale' => 'Black & White / Grayscale (Ink Saver)'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_exam_master_settings'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ems_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=exam_master_settings');
        exit();
    }
    if (!$ems_can_edit) {
        $_SESSION['ems_err'] = 'Exam Master Settings পরিবর্তনের অনুমতি আপনার নেই।';
        header('Location: index.php?page=exam_master_settings');
        exit();
    }

    $defs = ems_defaults();

    $default_admit_layout = ac_normalize_layout_key($_POST['default_admit_layout'] ?? $defs['default_admit_layout']);
    $default_seat_template = sc_normalize_seat_template($_POST['default_seat_template'] ?? $defs['default_seat_template']);
    $default_blank_sheet_template = (string) ($_POST['default_blank_sheet_template'] ?? $defs['default_blank_sheet_template']);
    if (!isset($blank_templates[$default_blank_sheet_template])) {
        $default_blank_sheet_template = $defs['default_blank_sheet_template'];
    }
    $default_blank_sheet_paper = (string) ($_POST['default_blank_sheet_paper'] ?? 'A4');
    if (!isset($paper_sizes[$default_blank_sheet_paper])) {
        $default_blank_sheet_paper = 'A4';
    }
    $default_print_color_mode = (($_POST['default_print_color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';

    $seat_plan_show_photo_default    = (($_POST['seat_plan_show_photo_default'] ?? '0') === '1') ? 1 : 0;
    $require_routine_for_admit       = (($_POST['require_routine_for_admit'] ?? '0') === '1') ? 1 : 0;
    $strict_eligibility_gate         = (($_POST['strict_eligibility_gate'] ?? '0') === '1') ? 1 : 0;
    $auto_sync_exam_date_blank_sheet = (($_POST['auto_sync_exam_date_blank_sheet'] ?? '0') === '1') ? 1 : 0;

    $default_exam_start_time = mb_substr(trim((string) ($_POST['default_exam_start_time'] ?? $defs['default_exam_start_time'])), 0, 30) ?: $defs['default_exam_start_time'];
    $default_exam_end_time   = mb_substr(trim((string) ($_POST['default_exam_end_time'] ?? $defs['default_exam_end_time'])), 0, 30) ?: $defs['default_exam_end_time'];
    $reporting_minutes_before = max(0, min(180, (int) ($_POST['reporting_minutes_before'] ?? 30)));

    $exam_left_signature   = mb_substr(trim((string) ($_POST['exam_left_signature'] ?? $defs['exam_left_signature'])), 0, 120);
    $exam_middle_signature = mb_substr(trim((string) ($_POST['exam_middle_signature'] ?? $defs['exam_middle_signature'])), 0, 120);
    $exam_right_signature  = mb_substr(trim((string) ($_POST['exam_right_signature'] ?? $defs['exam_right_signature'])), 0, 120);
    $default_exam_instructions = trim((string) ($_POST['default_exam_instructions'] ?? ''));

    $stmt = $pdo->prepare(
        "UPDATE exam_master_settings SET
            default_admit_layout = ?,
            default_seat_template = ?,
            default_blank_sheet_template = ?,
            default_blank_sheet_paper = ?,
            default_print_color_mode = ?,
            seat_plan_show_photo_default = ?,
            default_exam_start_time = ?,
            default_exam_end_time = ?,
            reporting_minutes_before = ?,
            require_routine_for_admit = ?,
            strict_eligibility_gate = ?,
            auto_sync_exam_date_blank_sheet = ?,
            exam_left_signature = ?,
            exam_middle_signature = ?,
            exam_right_signature = ?,
            default_exam_instructions = ?
         WHERE id = 1"
    );
    $stmt->execute([
        $default_admit_layout,
        $default_seat_template,
        $default_blank_sheet_template,
        $default_blank_sheet_paper,
        $default_print_color_mode,
        $seat_plan_show_photo_default,
        $default_exam_start_time,
        $default_exam_end_time,
        $reporting_minutes_before,
        $require_routine_for_admit,
        $strict_eligibility_gate,
        $auto_sync_exam_date_blank_sheet,
        $exam_left_signature,
        $exam_middle_signature,
        $exam_right_signature,
        $default_exam_instructions,
    ]);

    if (function_exists('sec_log_activity')) {
        sec_log_activity($pdo, 'Exam', 'Update', 'Exam Master Settings আপডেট করা হয়েছে');
    }
    $_SESSION['ems_msg'] = 'Exam Master Settings সফলভাবে সেভ হয়েছে!';
    header('Location: index.php?page=exam_master_settings');
    exit();
}

$ems = ems_load_settings($pdo);
?>

<style>
.yn-btn { border: none; border-radius: 4px; color: #fff; font-weight: 700; font-size: 12px; padding: 5px 18px; min-width: 60px; }
.yn-yes { background-color: #1e3a8a; }
.yn-no  { background-color: #e0533f; }
.section-heading { color: #1e3a8a; font-weight: 700; border-bottom: 2px solid #e9ecef; padding-bottom: 8px; margin: 0 0 18px; }
.rs-tabs { flex-wrap: wrap; border-bottom: 2px solid #e9ecef; }
.rs-tabs .nav-link { color: #475569; font-weight: 600; font-size: 14px; border: none; border-bottom: 3px solid transparent; margin-bottom: -2px; }
.rs-tabs .nav-link:hover { color: #1e3a8a; }
.rs-tabs .nav-link.active { color: #1e3a8a; background: transparent; border-bottom-color: #1e3a8a; }
.yn-2col { column-count: 2; column-gap: 30px; }
.yn-2col .yn-row { break-inside: avoid; -webkit-column-break-inside: avoid; }
@media (max-width: 767px) { .yn-2col { column-count: 1; } }
</style>

<div class="card-custom">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
        <div>
            <h5 class="mb-1 fw-bold" style="color:#1e3a8a;">
                <i class="fa-solid fa-file-pen me-1"></i> Exam Master Settings
            </h5>
            <div class="small text-muted">পরীক্ষা পরিচালনা, অ্যাডমিট কার্ড, সিট প্ল্যান ও ব্ল্যাঙ্ক শিট ডিফল্ট সেটিংস</div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <?php if (!function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'result_settings')): ?>
            <a href="index.php?page=result_settings" class="btn btn-sm btn-outline-primary fw-semibold">
                <i class="fa-solid fa-award me-1"></i> Result Master Settings &rarr;
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php if (!function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'result_exam_terms')): ?>
            <a href="index.php?page=result_exam_terms" class="btn btn-sm btn-light border"><i class="fa-solid fa-calendar-check me-1 text-primary"></i> Exam Terms</a>
        <?php endif; ?>
        <?php if (!function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'result_exam_parts')): ?>
            <a href="index.php?page=result_exam_parts" class="btn btn-sm btn-light border"><i class="fa-solid fa-layer-group me-1 text-primary"></i> Exam Parts</a>
        <?php endif; ?>
        <?php if (!function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'result_assign_exams')): ?>
            <a href="index.php?page=result_assign_exams" class="btn btn-sm btn-light border"><i class="fa-solid fa-list-check me-1 text-primary"></i> Assign Exams</a>
        <?php endif; ?>
        <?php if (!function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'result_admit_card_customize')): ?>
            <a href="index.php?page=result_admit_card_customize" class="btn btn-sm btn-light border"><i class="fa-solid fa-id-card me-1 text-primary"></i> Customize Admit Card</a>
        <?php endif; ?>
        <?php if (!function_exists('perm_page_allowed') || perm_page_allowed($pdo, 'result_exam_fee_settings')): ?>
            <a href="index.php?page=result_exam_fee_settings" class="btn btn-sm btn-light border"><i class="fa-solid fa-money-check-dollar me-1 text-primary"></i> Exam Fee Gateway</a>
        <?php endif; ?>
    </div>

    <?php if ($ems_msg): ?><div class="alert alert-success py-2"><?php echo emsv($ems_msg); ?></div><?php endif; ?>
    <?php if ($ems_err): ?><div class="alert alert-danger py-2"><?php echo emsv($ems_err); ?></div><?php endif; ?>

    <ul class="nav nav-tabs rs-tabs mb-4" id="emsTabs" role="tablist">
        <li class="nav-item"><a href="#defaults" class="nav-link active" data-ems-tab="defaults"><i class="fa-solid fa-print"></i> Print &amp; Document Defaults</a></li>
        <li class="nav-item"><a href="#operations" class="nav-link" data-ems-tab="operations"><i class="fa-solid fa-sliders"></i> Exam Operations &amp; Policy</a></li>
        <li class="nav-item"><a href="#signatures" class="nav-link" data-ems-tab="signatures"><i class="fa-solid fa-signature"></i> Signatures &amp; Instructions</a></li>
    </ul>

    <form method="POST" action="index.php?page=exam_master_settings">
        <?php echo csrf_field(); ?>

        <!-- Tab 1: Print & Document Defaults -->
        <div class="ems-pane" data-ems-pane="defaults">
            <h5 class="section-heading"><i class="fa-solid fa-print"></i> Print &amp; Document Defaults</h5>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Admit Card Layout</label>
                <div class="col-sm-6">
                    <select name="default_admit_layout" class="form-select">
                        <?php foreach ($admit_layouts as $k => $lbl): ?>
                            <option value="<?php echo emsv($k); ?>" <?php echo ($ems['default_admit_layout'] === $k) ? 'selected' : ''; ?>><?php echo emsv($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Seat Plan Template</label>
                <div class="col-sm-6">
                    <select name="default_seat_template" class="form-select">
                        <?php foreach ($seat_templates as $k => $lbl): ?>
                            <option value="<?php echo emsv($k); ?>" <?php echo ($ems['default_seat_template'] === $k) ? 'selected' : ''; ?>><?php echo emsv($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Blank Marks Sheet</label>
                <div class="col-sm-6">
                    <select name="default_blank_sheet_template" class="form-select">
                        <?php foreach ($blank_templates as $k => $meta): ?>
                            <option value="<?php echo emsv($k); ?>" <?php echo ($ems['default_blank_sheet_template'] === $k) ? 'selected' : ''; ?>>
                                <?php echo emsv(($meta['name'] ?? $k) . (!empty($meta['badge']) ? ' (' . $meta['badge'] . ')' : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Blank Sheet Paper Size</label>
                <div class="col-sm-6">
                    <select name="default_blank_sheet_paper" class="form-select">
                        <?php foreach ($paper_sizes as $k => $lbl): ?>
                            <option value="<?php echo emsv($k); ?>" <?php echo ($ems['default_blank_sheet_paper'] === $k) ? 'selected' : ''; ?>><?php echo emsv($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Print Color Mode</label>
                <div class="col-sm-6">
                    <select name="default_print_color_mode" class="form-select">
                        <?php foreach ($color_modes as $k => $lbl): ?>
                            <option value="<?php echo emsv($k); ?>" <?php echo ($ems['default_print_color_mode'] === $k) ? 'selected' : ''; ?>><?php echo emsv($lbl); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="mt-4">
                <?php ems_render_yn('seat_plan_show_photo_default', 'Show Student Photo on Seat Plan Cards by Default', (int) $ems['seat_plan_show_photo_default'], 'Exam Seat Plan ওপেন করলে ডিফল্টভাবে ছবি অন/অফ নির্ধারণ করবে'); ?>
            </div>
        </div>

        <!-- Tab 2: Exam Operations & Policy -->
        <div class="ems-pane d-none" data-ems-pane="operations">
            <h5 class="section-heading"><i class="fa-solid fa-sliders"></i> Exam Operations &amp; Policy</h5>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Exam Start Time</label>
                <div class="col-sm-4">
                    <input type="text" name="default_exam_start_time" class="form-control" value="<?php echo emsv($ems['default_exam_start_time']); ?>" placeholder="10:00 AM">
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Exam End Time</label>
                <div class="col-sm-4">
                    <input type="text" name="default_exam_end_time" class="form-control" value="<?php echo emsv($ems['default_exam_end_time']); ?>" placeholder="01:00 PM">
                </div>
            </div>

            <div class="row mb-4 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Reporting Time (Minutes Before)</label>
                <div class="col-sm-4">
                    <div class="input-group">
                        <input type="number" name="reporting_minutes_before" class="form-control" min="0" max="180" value="<?php echo (int) $ems['reporting_minutes_before']; ?>">
                        <span class="input-group-text">minutes</span>
                    </div>
                </div>
            </div>

            <div class="yn-2col">
                <?php
                ems_render_yn('require_routine_for_admit', 'Require Exam Routine for Detailed Admit Card', (int) $ems['require_routine_for_admit'], 'বিস্তারিত অ্যাডমিট কার্ডের আগে Exam Routine সেট করা থাকা বাধ্যতামূলক করবে');
                ems_render_yn('strict_eligibility_gate', 'Strict Exam Eligibility & Attendance Gate', (int) $ems['strict_eligibility_gate'], 'অযোগ্য শিক্ষার্থীদের Admit Card ও Exam Attendance ব্লক করতে সহায়ক');
                ems_render_yn('auto_sync_exam_date_blank_sheet', 'Auto-Sync Exam Date on Marks Entry Blank Sheet', (int) $ems['auto_sync_exam_date_blank_sheet'], 'Exam Routine অনুযায়ী Blank Sheet-এ পরীক্ষার তারিখ অটো বসাবে');
                ?>
            </div>
        </div>

        <!-- Tab 3: Signatures & Instructions -->
        <div class="ems-pane d-none" data-ems-pane="signatures">
            <h5 class="section-heading"><i class="fa-solid fa-signature"></i> Exam Signatures &amp; Default Instructions</h5>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Left Signature Label</label>
                <div class="col-sm-6">
                    <input type="text" name="exam_left_signature" class="form-control" value="<?php echo emsv($ems['exam_left_signature']); ?>">
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Middle Signature Label</label>
                <div class="col-sm-6">
                    <input type="text" name="exam_middle_signature" class="form-control" value="<?php echo emsv($ems['exam_middle_signature']); ?>">
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Right Signature Label</label>
                <div class="col-sm-6">
                    <input type="text" name="exam_right_signature" class="form-control" value="<?php echo emsv($ems['exam_right_signature']); ?>">
                </div>
            </div>

            <div class="row mb-3 align-items-start">
                <label class="col-sm-3 col-form-label text-sm-end fw-semibold">Default Exam Hall Instructions</label>
                <div class="col-sm-7">
                    <textarea name="default_exam_instructions" rows="5" class="form-control"><?php echo emsv($ems['default_exam_instructions']); ?></textarea>
                    <div class="form-text">প্রতিটি নিয়ম নতুন লাইনে লিখুন — অ্যাডমিট কার্ড ও রুটিনের ডিফল্ট নির্দেশনা হিসেবে রেফারেন্স থাকবে।</div>
                </div>
            </div>
        </div>

        <hr>
        <div class="row">
            <div class="col-sm-6 offset-sm-3">
                <?php if ($ems_can_edit): ?>
                    <button type="submit" name="save_exam_master_settings" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">Save Exam Settings</button>
                <?php else: ?>
                    <span class="badge bg-secondary">Read-only mode</span>
                <?php endif; ?>
                <a href="index.php?page=dashboard" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    var tabs = document.querySelectorAll('[data-ems-tab]');
    var panes = document.querySelectorAll('[data-ems-pane]');
    function show(name) {
        if (!document.querySelector('[data-ems-pane="' + name + '"]')) name = 'defaults';
        tabs.forEach(function (t) { t.classList.toggle('active', t.getAttribute('data-ems-tab') === name); });
        panes.forEach(function (p) { p.classList.toggle('d-none', p.getAttribute('data-ems-pane') !== name); });
        try { history.replaceState(null, '', '#' + name); } catch (e) {}
    }
    tabs.forEach(function (t) {
        t.addEventListener('click', function (e) { e.preventDefault(); show(t.getAttribute('data-ems-tab')); });
    });
    show((location.hash || '').replace('#', '') || 'defaults');
    document.querySelectorAll('form[action*="page=exam_master_settings"]').forEach(function (f) {
        f.addEventListener('submit', function () {
            var act = document.querySelector('[data-ems-tab].active');
            if (act) f.setAttribute('action', f.getAttribute('action').split('#')[0] + '#' + act.getAttribute('data-ems-tab'));
        });
    });
})();

function emsYnToggle(btn) {
    var hidden = document.getElementById(btn.getAttribute('data-target'));
    var isYes = hidden.value === '1';
    hidden.value = isYes ? '0' : '1';
    btn.classList.toggle('yn-yes', !isYes);
    btn.classList.toggle('yn-no', isYes);
    btn.textContent = isYes ? 'No' : 'Yes';
}
</script>
