<?php
// admin/admission_mark_entry.php - Admission Module > Admission Test/Lottery > Mark Entry
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('admission')) {
    echo '<div class="alert alert-warning">Admission মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'admission_mark_entry');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'admission_mark_entry')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$adme_can_add  = function_exists('perm_can_add') ? perm_can_add($pdo, 'admission_mark_entry') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admission_mark_entry', 'add'));
$adme_can_edit = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'admission_mark_entry') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admission_mark_entry', 'edit'));

function adme_v($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS admission_settings (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        class_id INT NOT NULL,
        branch_id INT NOT NULL DEFAULT 0,
        method ENUM('None','Test','Lottery') NOT NULL DEFAULT 'None',
        total_seats INT NULL,
        full_marks INT NULL,
        pass_marks INT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_session_class_branch (session_id, class_id, branch_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

try {
    $admTypeColumn = $pdo->query("SHOW COLUMNS FROM institute_settings LIKE 'admission_type'")->fetch();
    if (!$admTypeColumn) {
        $pdo->exec("ALTER TABLE institute_settings ADD COLUMN admission_type VARCHAR(20) NOT NULL DEFAULT 'General'");
    }
    $asBranchCol = $pdo->query("SHOW COLUMNS FROM admission_settings LIKE 'branch_id'")->fetch();
    if (!$asBranchCol) {
        $pdo->exec("ALTER TABLE admission_settings ADD COLUMN branch_id INT NOT NULL DEFAULT 0 AFTER class_id");
    }
    if (!function_exists('erp_once_per_pdo') || erp_once_per_pdo($pdo, 'adm_settings_branch_idx')) {
        $old_idx = $pdo->query("SHOW INDEX FROM admission_settings WHERE Key_name = 'uniq_session_class'")->fetchAll();
        if ($old_idx) {
            $cols = array_column($old_idx, 'Column_name');
            if (!in_array('branch_id', $cols, true)) {
                $pdo->exec("ALTER TABLE admission_settings DROP INDEX uniq_session_class, ADD UNIQUE KEY uniq_session_class_branch (session_id, class_id, branch_id)");
            }
        }
    }
} catch (Throwable $e) {
}

$cur_bid = (int) (branch_current_id() ?? 0);

$am_msg = $_SESSION['am_msg'] ?? '';
$am_err = $_SESSION['am_err'] ?? '';
unset($_SESSION['am_msg'], $_SESSION['am_err']);

$global_admission_type = $pdo->query("SELECT admission_type FROM institute_settings WHERE id = 1")->fetch()['admission_type'] ?? 'General';
$method = ['General' => 'None', 'Admission Test' => 'Test', 'Lottery' => 'Lottery'][$global_admission_type] ?? 'None';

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

$classes = array_values(array_filter($all_classes, function ($c) use ($f_medium, $f_shift, $shift_class_map) {
    if ($f_medium > 0 && (int) ($c['medium_id'] ?? 0) !== $f_medium) {
        return false;
    }
    if ($f_shift > 0 && !empty($shift_class_map[$f_shift]) && empty($shift_class_map[$f_shift][(int) $c['id']])) {
        return false;
    }
    return true;
}));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_marks'])) {
    $p_session = (int) ($_POST['session_id'] ?? 0);
    $p_class   = (int) ($_POST['class_id'] ?? 0);
    $p_medium  = (int) ($_POST['medium_id'] ?? 0);
    $p_shift   = (int) ($_POST['shift_id'] ?? 0);

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['am_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$adme_can_edit && !$adme_can_add) {
        $_SESSION['am_err'] = 'আপনার মার্ক সেভ করার অনুমতি নেই।';
    } else {
        [$bf_sql, $bf_p] = branch_sql_and('branch_id');
        $marks = $_POST['marks'] ?? [];
        $upd = $pdo->prepare("UPDATE students SET test_marks = ? WHERE id = ? AND session_id = ? AND class_id = ? AND status = 'Pending'{$bf_sql}");
        $done = 0;
        foreach ($marks as $sid => $mark) {
            $sid = (int) $sid;
            $mark = trim((string) $mark);
            $upd->execute(array_merge([$mark === '' ? null : (float) $mark, $sid, $p_session, $p_class], $bf_p));
            $done++;
        }
        if ($done > 0) {
            sec_log_activity($pdo, 'Admission', 'Update', "{$done} জন শিক্ষার্থীর Admission Test Marks সেভ করা হয়েছে (Branch: {$cur_bid}, Session: {$p_session}, Class: {$p_class})");
        }
        $_SESSION['am_msg'] = "{$done} জন শিক্ষার্থীর মার্ক সেভ করা হয়েছে।";
    }
    $url = 'index.php?page=admission_mark_entry&f_session=' . $p_session . '&f_class=' . $p_class;
    if ($p_medium > 0) { $url .= '&f_medium=' . $p_medium; }
    if ($p_shift > 0) { $url .= '&f_shift=' . $p_shift; }
    header('Location: ' . $url);
    exit();
}

$setting = null;
$pending_students = [];
if ($f_session && $f_class) {
    $s = $pdo->prepare("SELECT * FROM admission_settings WHERE session_id = ? AND class_id = ? AND branch_id = ?");
    $s->execute([$f_session, $f_class, $cur_bid]);
    $setting = $s->fetch();

    $pw = ["s.session_id = ?", "s.class_id = ?", "s.status = 'Pending'"];
    $pp = [$f_session, $f_class];
    branch_apply_filter($pw, $pp, 's.branch_id');
    if ($f_shift > 0) { $pw[] = 's.shift_id = ?'; $pp[] = $f_shift; }

    $stmt = $pdo->prepare(
        "SELECT s.id, s.student_id, s.name_en, s.roll_no, s.test_marks, s.admission_result
         FROM students s WHERE " . implode(' AND ', $pw) . "
         ORDER BY (s.test_marks IS NULL) ASC, s.test_marks DESC, s.id ASC"
    );
    $stmt->execute($pp);
    $pending_students = $stmt->fetchAll();
}
?>
<div class="card-custom mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=admission_settings" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-sliders"></i> Settings</a>
        <a href="index.php?page=admission_applicants" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-list-check"></i> Applied Student List</a>
        <a href="index.php?page=admission_mark_entry" class="btn btn-primary btn-sm"><i class="fa-solid fa-pen-to-square"></i> Mark Entry</a>
        <a href="index.php?page=admission_publish" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-bullhorn"></i> Result / Publish</a>
        <a href="index.php?page=admission_seat_plan" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-chair"></i> Seat Plan</a>
    </div>
</div>

<div class="card-custom mb-3">
    <h6 class="fw-bold text-secondary mb-3">Admission — Mark Entry (Class Wise)</h6>
    <?php if ($am_msg): ?><div class="alert alert-success py-2"><?php echo adme_v($am_msg); ?></div><?php endif; ?>
    <?php if ($am_err): ?><div class="alert alert-danger py-2"><?php echo adme_v($am_err); ?></div><?php endif; ?>

    <form method="GET" action="index.php" class="row g-3">
        <input type="hidden" name="page" value="admission_mark_entry">
        <div class="col-sm-3">
            <label class="form-label fw-bold">Session <span class="text-danger">*</span></label>
            <select name="f_session" class="form-select" required onchange="this.form.submit()">
                <option value="">Select Session</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>><?php echo adme_v($s['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Medium</label>
            <select name="f_medium" id="admeMedium" class="form-select" onchange="admeResetAfter('medium'); this.form.submit()">
                <option value="">-- All Medium --</option>
                <?php foreach ($mediums as $m): ?>
                    <option value="<?php echo (int) $m['id']; ?>" <?php echo $f_medium === (int) $m['id'] ? 'selected' : ''; ?>><?php echo adme_v($m['medium_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Shift</label>
            <select name="f_shift" id="admeShift" class="form-select" onchange="admeResetAfter('shift'); this.form.submit()">
                <option value="">-- All Shift --</option>
                <?php foreach ($shifts as $sh):
                    if ($f_medium > 0 && (int) ($sh['medium_id'] ?? 0) !== $f_medium) { continue; }
                ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo adme_v($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-3">
            <label class="form-label fw-bold">Class <span class="text-danger">*</span></label>
            <select name="f_class" id="admeClass" class="form-select" required onchange="this.form.submit()">
                <option value="">Select Class</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo adme_v($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<script>
function admeResetAfter(lvl) {
    if (lvl === 'medium') {
        var sh = document.getElementById('admeShift'); if (sh) sh.value = '';
    }
    var cl = document.getElementById('admeClass'); if (cl) cl.value = '';
}
</script>

<?php if ($f_session && $f_class): ?>
    <?php if ($method !== 'Test'): ?>
        <div class="alert alert-info">বর্তমান Admission Type <strong>"<?php echo adme_v($method === 'Lottery' ? 'Lottery' : 'General'); ?>"</strong> — Mark Entry শুধু <strong>Admission Test</strong> টাইপের জন্য প্রযোজ্য। টাইপ বদলাতে <a href="index.php?page=institute">Global Settings &raquo; Admission Settings</a> এ যান।</div>
    <?php else: ?>
    <div class="card-custom">
        <h6 class="fw-bold text-secondary mb-3">Test Marks Entry (Full Marks: <?php echo adme_v($setting['full_marks'] ?? '—'); ?>)</h6>
        <form method="POST" action="index.php?page=admission_mark_entry">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="session_id" value="<?php echo $f_session; ?>">
            <input type="hidden" name="class_id" value="<?php echo $f_class; ?>">
            <input type="hidden" name="medium_id" value="<?php echo $f_medium; ?>">
            <input type="hidden" name="shift_id" value="<?php echo $f_shift; ?>">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light"><tr><th>ID</th><th>Name</th><th>App. No</th><th style="width:160px;">Marks</th><th>Result</th></tr></thead>
                    <tbody>
                        <?php if ($pending_students): foreach ($pending_students as $st): ?>
                            <tr>
                                <td><?php echo adme_v($st['student_id']); ?></td>
                                <td><?php echo adme_v($st['name_en']); ?></td>
                                <td><?php echo adme_v($st['roll_no']); ?></td>
                                <td><input type="number" step="0.01" min="0" name="marks[<?php echo (int) $st['id']; ?>]" class="form-control form-control-sm" value="<?php echo adme_v($st['test_marks']); ?>" <?php echo (!$adme_can_edit && !$adme_can_add) ? 'readonly' : ''; ?>></td>
                                <td><?php echo adme_v($st['admission_result'] ?: '—'); ?></td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">এই Session+Class এ কোনো Pending স্টুডেন্ট নেই।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pending_students): ?>
                <?php if ($adme_can_edit || $adme_can_add): ?>
                    <button type="submit" name="save_marks" class="btn btn-primary px-4"><i class="fa-solid fa-floppy-disk"></i> Save Marks</button>
                <?php endif; ?>
                <a href="index.php?page=admission_publish&f_session=<?php echo $f_session; ?>&f_class=<?php echo $f_class; ?><?php echo $f_medium ? '&f_medium=' . $f_medium : ''; ?><?php echo $f_shift ? '&f_shift=' . $f_shift : ''; ?>" class="btn btn-outline-success px-4">পরবর্তী ধাপ: Result Publish &raquo;</a>
            <?php endif; ?>
        </form>
    </div>
    <?php endif; ?>
<?php else: ?>
    <p class="text-muted">Mark Entry শুরু করতে প্রথমে Session ও Class সিলেক্ট করুন।</p>
<?php endif; ?>
