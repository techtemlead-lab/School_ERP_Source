<?php
// admin/admission_settings.php - Admission Module > Admission Test/Lottery > Settings
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('admission')) {
    echo '<div class="alert alert-warning">Admission মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'admission_settings');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'admission_settings')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$as_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'admission_settings') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admission_settings', 'add'));
$as_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'admission_settings') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admission_settings', 'edit'));
$as_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'admission_settings') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admission_settings', 'delete'));

function adset_v($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

require_once __DIR__ . '/../config/admission_fee_helpers.php';
af_ensure_columns($pdo);

function adset_ensure_column(PDO $pdo, string $table, string $column, string $definition): void
{
    $chk = $pdo->prepare(
        "SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?"
    );
    $chk->execute([$table, $column]);
    if (!$chk->fetch()) { $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition"); }
}
adset_ensure_column($pdo, 'students', 'test_marks', "DECIMAL(6,2) NULL");
adset_ensure_column($pdo, 'students', 'admission_result', "VARCHAR(20) NULL");
adset_ensure_column($pdo, 'students', 'result_published_at', "TIMESTAMP NULL");
adset_ensure_column($pdo, 'institute_settings', 'admission_type', "VARCHAR(20) NOT NULL DEFAULT 'General'");
adset_ensure_column($pdo, 'admission_settings', 'branch_id', "INT NOT NULL DEFAULT 0 AFTER class_id");

// Ensure branch-scoped unique index on admission_settings
if (!function_exists('erp_once_per_pdo') || erp_once_per_pdo($pdo, 'adm_settings_branch_idx')) {
    try {
        $old_idx = $pdo->query("SHOW INDEX FROM admission_settings WHERE Key_name = 'uniq_session_class'")->fetchAll();
        if ($old_idx) {
            $cols = array_column($old_idx, 'Column_name');
            if (!in_array('branch_id', $cols, true)) {
                $pdo->exec("ALTER TABLE admission_settings DROP INDEX uniq_session_class, ADD UNIQUE KEY uniq_session_class_branch (session_id, class_id, branch_id)");
            }
        }
    } catch (Throwable $e) { /* index already updated */ }
}

$cur_bid = (int) (branch_current_id() ?? 0);

// Global Settings > Admission Settings এ যা সেট করা আছে সেটাই এখানকার সিলেকশন পদ্ধতি ঠিক করে দেয়
$global_admission_type = $pdo->query("SELECT admission_type FROM institute_settings WHERE id = 1")->fetch()['admission_type'] ?? 'General';
$method = ['General' => 'None', 'Admission Test' => 'Test', 'Lottery' => 'Lottery'][$global_admission_type] ?? 'None';
$method_label = ['None' => 'General (কোনো Test/Lottery নেই)', 'Test' => 'Admission Test', 'Lottery' => 'Lottery'][$method];

$as_msg = $_SESSION['as_msg'] ?? '';
$as_err = $_SESSION['as_err'] ?? '';
unset($_SESSION['as_msg'], $_SESSION['as_err']);

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE status = 'Active' ORDER BY id DESC")->fetchAll();
$mediums  = $pdo->query("SELECT id, medium_name FROM academic_mediums WHERE status = 'Active' ORDER BY id ASC")->fetchAll();

$sh_w = ["status = 'Active'"]; $sh_p = [];
branch_apply_filter($sh_w, $sh_p, 'branch_id');
$sh_st = $pdo->prepare("SELECT id, medium_id, shift_name FROM academic_shifts WHERE " . implode(' AND ', $sh_w) . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();

$all_classes = $pdo->query("SELECT id, medium_id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();

$sec_w = ["status = 'Active'"]; $sec_p = [];
branch_apply_filter($sec_w, $sec_p, 'branch_id');
$sec_st = $pdo->prepare("SELECT DISTINCT class_id, shift_id FROM academic_sections WHERE " . implode(' AND ', $sec_w));
$sec_st->execute($sec_p);
$shift_class_map = [];
foreach ($sec_st->fetchAll() as $sr) {
    $shift_class_map[(int) $sr['shift_id']][(int) $sr['class_id']] = true;
}

$current_session = $pdo->query("SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();

$f_session = (int) ($_GET['f_session'] ?? ($current_session['id'] ?? 0));
$f_medium  = (int) ($_GET['f_medium'] ?? 0);
$f_shift   = (int) ($_GET['f_shift'] ?? 0);
$f_class   = (int) ($_GET['f_class'] ?? 0);

// Filter classes by selected medium/shift for server-side consistency
$classes = array_values(array_filter($all_classes, function ($c) use ($f_medium, $f_shift, $shift_class_map) {
    if ($f_medium > 0 && (int) ($c['medium_id'] ?? 0) !== $f_medium) {
        return false;
    }
    if ($f_shift > 0 && !empty($shift_class_map[$f_shift]) && empty($shift_class_map[$f_shift][(int) $c['id']])) {
        return false;
    }
    return true;
}));

function adset_redirect(int $session_id, int $class_id, int $medium_id = 0, int $shift_id = 0): void
{
    $url = 'index.php?page=admission_settings&f_session=' . $session_id . '&f_class=' . $class_id;
    if ($medium_id > 0) { $url .= '&f_medium=' . $medium_id; }
    if ($shift_id > 0) { $url .= '&f_shift=' . $shift_id; }
    header('Location: ' . $url);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $p_session = (int) ($_POST['session_id'] ?? 0);
    $p_class   = (int) ($_POST['class_id'] ?? 0);
    $p_medium  = (int) ($_POST['medium_id'] ?? 0);
    $p_shift   = (int) ($_POST['shift_id'] ?? 0);

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['as_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        adset_redirect($f_session, $f_class, $f_medium, $f_shift);
    }

    // ---- সেটিংস সেভ (Total Seats / Full Marks / Pass Marks) ----
    if (isset($_POST['save_settings'])) {
        if (!$as_can_add && !$as_can_edit) {
            $_SESSION['as_err'] = 'আপনার Admission Settings সেভ করার অনুমতি নেই।';
            adset_redirect($p_session, $p_class, $p_medium, $p_shift);
        }
        $total_seats = (int) ($_POST['total_seats'] ?? 0) ?: null;
        $full_marks = (int) ($_POST['full_marks'] ?? 0) ?: null;
        $pass_marks = (int) ($_POST['pass_marks'] ?? 0) ?: null;
        $admission_fee = (float) ($_POST['admission_fee'] ?? 0) ?: null;

        $stmt = $pdo->prepare(
            "INSERT INTO admission_settings (session_id, class_id, branch_id, method, total_seats, full_marks, pass_marks, admission_fee)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE method = VALUES(method), total_seats = VALUES(total_seats), full_marks = VALUES(full_marks), pass_marks = VALUES(pass_marks), admission_fee = VALUES(admission_fee)"
        );
        $stmt->execute([$p_session, $p_class, $cur_bid, $method, $total_seats, $full_marks, $pass_marks, $admission_fee]);
        sec_log_activity($pdo, 'Admission', 'Update', "Admission Settings সেভ করা হয়েছে (Branch: {$cur_bid}, Session: {$p_session}, Class: {$p_class})");
        $_SESSION['as_msg'] = 'সিলেকশন সেটিংস সেভ করা হয়েছে।';
        adset_redirect($p_session, $p_class, $p_medium, $p_shift);
    }

    // ---- একাধিক Class-এ একসাথে সেটিংস প্রয়োগ ----
    if (isset($_POST['bulk_apply_settings'])) {
        if (!$as_can_add && !$as_can_edit) {
            $_SESSION['as_err'] = 'আপনার Admission Settings সেভ করার অনুমতি নেই।';
            adset_redirect($p_session, $f_class, $p_medium, $p_shift);
        }
        $class_ids = array_filter(array_map('intval', (array) ($_POST['bulk_class_ids'] ?? [])));
        $total_seats = (int) ($_POST['bulk_total_seats'] ?? 0) ?: null;
        $full_marks = (int) ($_POST['bulk_full_marks'] ?? 0) ?: null;
        $pass_marks = (int) ($_POST['bulk_pass_marks'] ?? 0) ?: null;
        $bulk_admission_fee = (float) ($_POST['bulk_admission_fee'] ?? 0) ?: null;

        if (!$class_ids) {
            $_SESSION['as_err'] = 'কমপক্ষে একটা Class সিলেক্ট করুন।';
        } else {
            $stmt = $pdo->prepare(
                "INSERT INTO admission_settings (session_id, class_id, branch_id, method, total_seats, full_marks, pass_marks, admission_fee)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE method = VALUES(method), total_seats = VALUES(total_seats), full_marks = VALUES(full_marks), pass_marks = VALUES(pass_marks), admission_fee = VALUES(admission_fee)"
            );
            foreach ($class_ids as $cid) {
                $stmt->execute([$p_session, $cid, $cur_bid, $method, $total_seats, $full_marks, $pass_marks, $bulk_admission_fee]);
            }
            sec_log_activity($pdo, 'Admission', 'Update', count($class_ids) . 'টা Class-এ Admission Settings একসাথে প্রয়োগ করা হয়েছে (Branch: ' . $cur_bid . ', Session: ' . $p_session . ')');
            $_SESSION['as_msg'] = count($class_ids) . 'টা Class-এ একসাথে সেটিংস প্রয়োগ করা হয়েছে।';
        }
        adset_redirect($p_session, $f_class, $p_medium, $p_shift);
    }

    // ---- রিসেট (মার্ক + রেজাল্ট মুছে আবার নতুন করে শুরু) ----
    if (isset($_POST['reset_selection'])) {
        if (!$as_can_edit && !$as_can_delete) {
            $_SESSION['as_err'] = 'আপনার Selection রিসেট করার অনুমতি নেই।';
            adset_redirect($p_session, $p_class, $p_medium, $p_shift);
        }
        [$bf_sql, $bf_p] = branch_sql_and('branch_id');
        $pdo->prepare("UPDATE students SET test_marks = NULL, admission_result = NULL, result_published_at = NULL WHERE session_id = ? AND class_id = ? AND status = 'Pending'{$bf_sql}")
            ->execute(array_merge([$p_session, $p_class], $bf_p));
        sec_log_activity($pdo, 'Admission', 'Update', "Admission Selection রিসেট করা হয়েছে (Branch: {$cur_bid}, Session: {$p_session}, Class: {$p_class})");
        $_SESSION['as_msg'] = 'সিলেকশন রিসেট করা হয়েছে — সবাই আবার আনপ্রসেসড অবস্থায় ফিরে গেছে।';
        adset_redirect($p_session, $p_class, $p_medium, $p_shift);
    }
}

// -----------------------------------------------------------
// ডেটা লোড (ভিউ)
// -----------------------------------------------------------
$setting = null;
if ($f_session && $f_class) {
    $s = $pdo->prepare("SELECT * FROM admission_settings WHERE session_id = ? AND class_id = ? AND branch_id = ?");
    $s->execute([$f_session, $f_class, $cur_bid]);
    $setting = $s->fetch();
}

$existing_class_settings = [];
$applied_counts = [];
if ($f_session) {
    $es = $pdo->prepare("SELECT * FROM admission_settings WHERE session_id = ? AND branch_id = ?");
    $es->execute([$f_session, $cur_bid]);
    foreach ($es->fetchAll() as $row) { $existing_class_settings[(int) $row['class_id']] = $row; }

    $ac_w = ["session_id = ?", "status = 'Pending'"];
    $ac_p = [$f_session];
    branch_apply_filter($ac_w, $ac_p, 'branch_id');
    if ($f_shift > 0) { $ac_w[] = 'shift_id = ?'; $ac_p[] = $f_shift; }
    $ac = $pdo->prepare("SELECT class_id, COUNT(*) AS cnt FROM students WHERE " . implode(' AND ', $ac_w) . " GROUP BY class_id");
    $ac->execute($ac_p);
    foreach ($ac->fetchAll() as $row) { $applied_counts[(int) $row['class_id']] = (int) $row['cnt']; }
}
?>
<div class="card-custom mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=admission_settings" class="btn btn-primary btn-sm"><i class="fa-solid fa-sliders"></i> Settings</a>
        <a href="index.php?page=admission_applicants" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-list-check"></i> Applied Student List</a>
        <a href="index.php?page=admission_mark_entry" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-pen-to-square"></i> Mark Entry</a>
        <a href="index.php?page=admission_publish" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-bullhorn"></i> Result / Publish</a>
        <a href="index.php?page=admission_seat_plan" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-chair"></i> Seat Plan</a>
        <a href="index.php?page=admission_payment_settings" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-credit-card"></i> Online Payment Settings</a>
        <a href="index.php?page=admission_fee_claims" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-receipt"></i> Fee Claims / Payments</a>
    </div>
</div>

<div class="card-custom mb-3">
    <h6 class="fw-bold text-secondary mb-3">Admission Test / Lottery — Settings</h6>
    <?php if ($as_msg): ?><div class="alert alert-success py-2"><?php echo adset_v($as_msg); ?></div><?php endif; ?>
    <?php if ($as_err): ?><div class="alert alert-danger py-2"><?php echo adset_v($as_err); ?></div><?php endif; ?>
    <div class="alert alert-secondary py-2 small mb-3">
        বর্তমান Admission Type: <strong><?php echo adset_v($method_label); ?></strong>
        <a href="index.php?page=institute" class="ms-2">(বদলাতে চাইলে Global Settings &raquo; Admission Settings)</a>
    </div>

    <form method="GET" action="index.php" class="row g-3" id="adsetFilterForm">
        <input type="hidden" name="page" value="admission_settings">
        <div class="col-sm-3">
            <label class="form-label fw-bold">Session <span class="text-danger">*</span></label>
            <select name="f_session" class="form-select" required onchange="this.form.submit()">
                <option value="">Select Session</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>><?php echo adset_v($s['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Medium</label>
            <select name="f_medium" id="adsetMedium" class="form-select" onchange="adsetResetAfter('medium'); this.form.submit()">
                <option value="">-- All Medium --</option>
                <?php foreach ($mediums as $m): ?>
                    <option value="<?php echo (int) $m['id']; ?>" <?php echo $f_medium === (int) $m['id'] ? 'selected' : ''; ?>><?php echo adset_v($m['medium_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Shift</label>
            <select name="f_shift" id="adsetShift" class="form-select" onchange="adsetResetAfter('shift'); this.form.submit()">
                <option value="">-- All Shift --</option>
                <?php foreach ($shifts as $sh):
                    if ($f_medium > 0 && (int) ($sh['medium_id'] ?? 0) !== $f_medium) { continue; }
                ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo adset_v($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Class <span class="text-danger">*</span></label>
            <select name="f_class" id="adsetClass" class="form-select" required onchange="this.form.submit()">
                <option value="">Select Class</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo adset_v($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<script>
function adsetResetAfter(lvl) {
    if (lvl === 'medium') {
        var sh = document.getElementById('adsetShift'); if (sh) sh.value = '';
    }
    var cl = document.getElementById('adsetClass'); if (cl) cl.value = '';
}
</script>

<?php if ($f_session && $method !== 'None' && ($as_can_add || $as_can_edit)): ?>
<div class="card-custom mb-3">
    <h6 class="fw-bold text-secondary mb-1">একাধিক Class-এ একসাথে সেটিংস প্রয়োগ করুন</h6>
    <p class="text-muted small mb-3">যেসব Class-এর Total Seats/Full Marks/Pass Marks একই রকম, সেগুলো একসাথে টিক দিয়ে একবারে সেভ করুন — প্রতিটার জন্য আলাদা করে করতে হবে না।</p>
    <form method="POST" action="index.php?page=admission_settings" class="row g-3 align-items-end">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="session_id" value="<?php echo $f_session; ?>">
        <input type="hidden" name="medium_id" value="<?php echo $f_medium; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $f_shift; ?>">
        <div class="col-12">
            <label class="form-label fw-bold d-block">Class সিলেক্ট করুন</label>
            <div class="d-flex flex-wrap gap-3">
                <?php foreach ($classes as $c):
                    $cid = (int) $c['id'];
                    $existing = $existing_class_settings[$cid] ?? null;
                ?>
                    <div class="form-check border rounded px-3 py-2">
                        <input class="form-check-input" type="checkbox" name="bulk_class_ids[]" value="<?php echo $cid; ?>" id="bulkClass<?php echo $cid; ?>">
                        <label class="form-check-label" for="bulkClass<?php echo $cid; ?>">
                            <?php echo adset_v($c['class_name']); ?>
                            <?php if ($existing && $existing['total_seats']): ?>
                                <br><small class="text-muted">বর্তমান: Seats <?php echo adset_v($existing['total_seats']); ?><?php echo $existing['full_marks'] ? ', Full Marks ' . adset_v($existing['full_marks']) : ''; ?></small>
                            <?php endif; ?>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Total Seats</label>
            <input type="number" min="0" name="bulk_total_seats" class="form-control">
        </div>
        <?php if ($method === 'Test'): ?>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Full Marks</label>
            <input type="number" min="0" name="bulk_full_marks" class="form-control">
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Pass Marks (ঐচ্ছিক)</label>
            <input type="number" min="0" name="bulk_pass_marks" class="form-control">
        </div>
        <?php endif; ?>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Admission Fee (ঐচ্ছিক)</label>
            <input type="number" min="0" step="0.01" name="bulk_admission_fee" class="form-control" placeholder="0 = অনলাইন পেমেন্ট লাগবে না">
        </div>
        <div class="col-12">
            <button type="submit" name="bulk_apply_settings" class="btn btn-success px-4">Apply to Selected Classes</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php if ($f_session && $f_class): ?>
<div class="card-custom mb-3">
    <h6 class="fw-bold text-secondary mb-3">এই Class-এর সেটিংস</h6>
    <form method="POST" action="index.php?page=admission_settings" class="row g-3 align-items-end">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="session_id" value="<?php echo $f_session; ?>">
        <input type="hidden" name="class_id" value="<?php echo $f_class; ?>">
        <input type="hidden" name="medium_id" value="<?php echo $f_medium; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $f_shift; ?>">
        <div class="col-sm-3">
            <label class="form-label fw-bold">Total Seats</label>
            <input type="number" min="0" name="total_seats" class="form-control" value="<?php echo adset_v($setting['total_seats'] ?? ''); ?>" <?php echo (!$as_can_add && !$as_can_edit) ? 'readonly' : ''; ?>>
        </div>
        <?php if ($method === 'Test'): ?>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Full Marks</label>
            <input type="number" min="0" name="full_marks" class="form-control" value="<?php echo adset_v($setting['full_marks'] ?? ''); ?>" <?php echo (!$as_can_add && !$as_can_edit) ? 'readonly' : ''; ?>>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Pass Marks (ঐচ্ছিক)</label>
            <input type="number" min="0" name="pass_marks" class="form-control" value="<?php echo adset_v($setting['pass_marks'] ?? ''); ?>" <?php echo (!$as_can_add && !$as_can_edit) ? 'readonly' : ''; ?>>
        </div>
        <?php endif; ?>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Admission Fee (ঐচ্ছিক)</label>
            <input type="number" min="0" step="0.01" name="admission_fee" class="form-control" value="<?php echo adset_v($setting['admission_fee'] ?? ''); ?>" placeholder="0 = অনলাইন পেমেন্ট লাগবে না" <?php echo (!$as_can_add && !$as_can_edit) ? 'readonly' : ''; ?>>
            <small class="text-muted">খালি/0 রাখলে Online Admission Form-এ এই ক্লাসের জন্য কোনো Payment ধাপ দেখাবে না — <a href="index.php?page=admission_payment_settings">Payment Method কনফিগার করুন</a></small>
        </div>
        <div class="col-12">
            <?php if ($as_can_add || $as_can_edit): ?>
                <button type="submit" name="save_settings" class="btn btn-primary px-4">Save Settings</button>
            <?php endif; ?>
            <?php if ($as_can_edit || $as_can_delete): ?>
                <button type="submit" name="reset_selection" class="btn btn-outline-danger px-4" onclick="return confirm('সব মার্ক ও রেজাল্ট মুছে রিসেট করা হবে। নিশ্চিত?');">Reset Selection</button>
            <?php endif; ?>
        </div>
    </form>
</div>
<?php if ($method === 'None'): ?>
    <div class="alert alert-info">কোনো Test/Lottery সেট করা নেই — Applied Student List থেকে Pending স্টুডেন্টদের দেখে সরাসরি Result/Publish পেজ থেকে Selected মার্ক করে Confirm করতে পারবেন।</div>
<?php endif; ?>
<?php endif; ?>

<?php if ($f_session): ?>
<div class="card-custom">
    <h6 class="fw-bold text-secondary mb-3">এই Session-এর সব Class — সংক্ষিপ্ত ওভারভিউ</h6>
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light">
                <tr><th>Class</th><th>Total Seats</th><th>Full Marks</th><th>Pass Marks</th><th>Admission Fee</th><th>Applied (Pending)</th></tr>
            </thead>
            <tbody>
                <?php foreach ($classes as $c): $cid = (int) $c['id']; $es = $existing_class_settings[$cid] ?? null; ?>
                    <tr>
                        <td><?php echo adset_v($c['class_name']); ?></td>
                        <td><?php echo adset_v($es['total_seats'] ?? '—'); ?></td>
                        <td><?php echo $method === 'Test' ? adset_v($es['full_marks'] ?? '—') : '—'; ?></td>
                        <td><?php echo $method === 'Test' ? adset_v($es['pass_marks'] ?? '—') : '—'; ?></td>
                        <td><?php echo !empty($es['admission_fee']) ? number_format((float) $es['admission_fee'], 2) : '—'; ?></td>
                        <td><?php echo (int) ($applied_counts[$cid] ?? 0); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
