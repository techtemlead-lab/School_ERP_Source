<?php
// admin/student_bulk_edit.php - Student Module > Bulk Quick Edit (Spreadsheet)
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('student')) {
    echo '<div class="alert alert-warning">Student মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'student_bulk_edit');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'student_bulk_edit')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$sbe_can_edit = function_exists('perm_can_edit')
    ? perm_can_edit($pdo, 'student_bulk_edit')
    : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'student_bulk_edit', 'edit'));

// Self-heal required columns on students
$sbe_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_current', $sbe_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN is_current TINYINT(1) NOT NULL DEFAULT 1");
}
if (!in_array('rfid_card_no', $sbe_cols, true)) {
    try {
        $pdo->exec("ALTER TABLE students ADD COLUMN rfid_card_no VARCHAR(60) NULL");
    } catch (Throwable $e) {
    }
}

if (!function_exists('sbe_esc')) {
    function sbe_esc($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

$sbe_msg = $_SESSION['sbe_msg'] ?? '';
$sbe_err = $_SESSION['sbe_err'] ?? '';
unset($_SESSION['sbe_msg'], $_SESSION['sbe_err']);

$sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions WHERE status = 'Active' ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$sh_w = ["status = 'Active'"];
$sh_p = [];
branch_apply_filter($sh_w, $sh_p);
$sh_st = $pdo->prepare("SELECT id, shift_name FROM academic_shifts WHERE " . implode(' AND ', $sh_w) . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll(PDO::FETCH_ASSOC);

$sec_w = ["status = 'Active'"];
$sec_p = [];
branch_apply_filter($sec_w, $sec_p);
$sec_st = $pdo->prepare("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
$sec_st->execute($sec_p);
$sections = $sec_st->fetchAll(PDO::FETCH_ASSOC);

$default_session = 0;
foreach ($sessions as $s) {
    if (!empty($s['is_current_session'])) {
        $default_session = (int) $s['id'];
        break;
    }
}
if ($default_session === 0 && $sessions) {
    $default_session = (int) $sessions[0]['id'];
}

$f_session = (int) ($_GET['f_session'] ?? ($_POST['f_session'] ?? $default_session));
$f_shift   = (int) ($_GET['f_shift']   ?? ($_POST['f_shift']   ?? 0));
$f_class   = (int) ($_GET['f_class']   ?? ($_POST['f_class']   ?? 0));
$f_section = (int) ($_GET['f_section'] ?? ($_POST['f_section'] ?? 0));

$redirect_qs = 'index.php?page=student_bulk_edit&f_session=' . $f_session . '&f_shift=' . $f_shift . '&f_class=' . $f_class . '&f_section=' . $f_section;

// Batch Save Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bulk_edit'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sbe_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: ' . $redirect_qs);
        exit();
    }
    if (!$sbe_can_edit) {
        $_SESSION['sbe_err'] = 'আপনার শিক্ষার্থী তথ্য এডিট করার অনুমতি নেই।';
        header('Location: ' . $redirect_qs);
        exit();
    }

    $posted_rows = (array) ($_POST['rows'] ?? []);
    if ($f_class <= 0 || !$posted_rows) {
        $_SESSION['sbe_err'] = 'অনুগ্রহ করে Class সিলেক্ট করুন এবং অন্তত ১ জন শিক্ষার্থীর তথ্য দিন।';
        header('Location: ' . $redirect_qs);
        exit();
    }

    // Re-query authorized student IDs within current branch and filter scope
    $aw = ["status = 'Active'", "is_current = 1", "class_id = ?"];
    $ap = [$f_class];
    if ($f_session > 0) { $aw[] = 'session_id = ?'; $ap[] = $f_session; }
    if ($f_shift > 0)   { $aw[] = 'shift_id = ?';   $ap[] = $f_shift; }
    if ($f_section > 0) { $aw[] = 'section_id = ?'; $ap[] = $f_section; }
    branch_apply_filter($aw, $ap);
    $ast = $pdo->prepare("SELECT id FROM students WHERE " . implode(' AND ', $aw));
    $ast->execute($ap);
    $allowed_sids = array_flip(array_map('intval', $ast->fetchAll(PDO::FETCH_COLUMN)));

    $upd_where = "id = ?";
    $upd_bf_w = [];
    $upd_bf_p = [];
    branch_apply_filter($upd_bf_w, $upd_bf_p);
    if ($upd_bf_w) {
        $upd_where .= ' AND ' . implode(' AND ', $upd_bf_w);
    }

    $upd_stmt = $pdo->prepare(
        "UPDATE students
         SET roll_no = ?, name_en = ?, name_bn = ?, rfid_card_no = ?, guardian_phone = ?, blood_group = ?, religion = ?
         WHERE {$upd_where}"
    );

    $updated = 0;
    $skipped = 0;
    $pdo->beginTransaction();
    try {
        foreach ($posted_rows as $sid_raw => $r) {
            $sid = (int) $sid_raw;
            if ($sid <= 0 || !isset($allowed_sids[$sid]) || !is_array($r)) {
                continue;
            }
            $roll_no        = trim((string) ($r['roll_no'] ?? ''));
            $name_en        = trim((string) ($r['name_en'] ?? ''));
            $name_bn        = trim((string) ($r['name_bn'] ?? ''));
            $rfid_card_no   = trim((string) ($r['rfid_card_no'] ?? ''));
            $guardian_phone = trim((string) ($r['guardian_phone'] ?? ''));
            $blood_group    = trim((string) ($r['blood_group'] ?? ''));
            $religion       = trim((string) ($r['religion'] ?? ''));

            if ($name_en === '') {
                $skipped++;
                continue;
            }

            $params = [
                $roll_no,
                mb_substr($name_en, 0, 150),
                $name_bn !== '' ? mb_substr($name_bn, 0, 150) : null,
                $rfid_card_no !== '' ? mb_substr($rfid_card_no, 0, 60) : null,
                mb_substr($guardian_phone, 0, 30),
                mb_substr($blood_group, 0, 10),
                mb_substr($religion, 0, 40),
                $sid,
            ];
            if ($upd_bf_p) {
                $params = array_merge($params, $upd_bf_p);
            }
            $upd_stmt->execute($params);
            $updated++;
        }
        $pdo->commit();
        sec_log_activity($pdo, 'Student', 'Update', "Bulk Quick Edit: {$updated} জন শিক্ষার্থীর তথ্য আপডেট করা হয়েছে (Class ID: {$f_class})।");
        $_SESSION['sbe_msg'] = "{$updated} জন শিক্ষার্থীর তথ্য সফলভাবে আপডেট করা হয়েছে।" . ($skipped ? " ({$skipped} টি সারি নাম খালি থাকায় বাদ দেওয়া হয়েছে)" : '');
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('[student_bulk_edit] ' . $e->getMessage());
        $_SESSION['sbe_err'] = 'আপডেট করতে সমস্যা হয়েছে (ডুপ্লিকেট RFID Card No অথবা অবৈধ ডাটা হতে পারে)।';
    }

    header('Location: ' . $redirect_qs);
    exit();
}

// Fetch matching students when Class is selected
$students = [];
if ($f_class > 0) {
    $sw = ["s.status = 'Active'", "s.is_current = 1", "s.class_id = ?"];
    $sp = [$f_class];
    if ($f_session > 0) { $sw[] = 's.session_id = ?'; $sp[] = $f_session; }
    if ($f_shift > 0)   { $sw[] = 's.shift_id = ?';   $sp[] = $f_shift; }
    if ($f_section > 0) { $sw[] = 's.section_id = ?'; $sp[] = $f_section; }
    branch_apply_filter($sw, $sp, 's.branch_id');

    $st = $pdo->prepare(
        "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.rfid_card_no,
                s.guardian_phone, s.blood_group, s.religion
         FROM students s
         WHERE " . implode(' AND ', $sw) . "
         ORDER BY (s.roll_no + 0) ASC, s.roll_no ASC, s.id ASC"
    );
    $st->execute($sp);
    $students = $st->fetchAll(PDO::FETCH_ASSOC);
}

$blood_options = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown'];
$religion_options = ['Islam', 'Hinduism', 'Christianity', 'Buddhism', 'Other'];
?>

<div class="card-custom">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-0"><i class="fa-solid fa-table-cells text-primary me-2"></i>Student Bulk Quick Edit (Spreadsheet)</h5>
            <small class="text-muted">Roll No, Name, RFID Card, Guardian Phone, Blood Group ও Religion একসাথে এডিট করে সেভ করুন</small>
        </div>
        <span class="badge bg-light text-dark border">Branch: <?php echo sbe_esc(branch_current_name($pdo)); ?></span>
    </div>

    <?php if ($sbe_msg): ?><div class="alert alert-success py-2"><?php echo sbe_esc($sbe_msg); ?></div><?php endif; ?>
    <?php if ($sbe_err): ?><div class="alert alert-danger py-2"><?php echo sbe_esc($sbe_err); ?></div><?php endif; ?>

    <form method="GET" action="index.php" class="row g-2 align-items-end mb-4 p-3 bg-light rounded border">
        <input type="hidden" name="page" value="student_bulk_edit">
        <div class="col-6 col-md-3">
            <label class="form-label small fw-bold mb-1">Session</label>
            <select name="f_session" class="form-select form-select-sm">
                <option value="0">All Sessions</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>><?php echo sbe_esc($s['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">Shift</label>
            <select name="f_shift" id="sbeShiftSelect" class="form-select form-select-sm" onchange="sbeFilterSections()">
                <option value="0">All Shifts</option>
                <?php foreach ($shifts as $sh): ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo sbe_esc($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label small fw-bold mb-1">Class <span class="text-danger">*</span></label>
            <select name="f_class" id="sbeClassSelect" class="form-select form-select-sm" required onchange="sbeFilterSections()">
                <option value="0">-- Select Class --</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo sbe_esc($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">Section</label>
            <select name="f_section" id="sbeSectionSelect" class="form-select form-select-sm">
                <option value="0">All Sections</option>
                <?php foreach ($sections as $sec): ?>
                    <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>" data-shift="<?php echo (int) $sec['shift_id']; ?>" <?php echo $f_section === (int) $sec['id'] ? 'selected' : ''; ?>>
                        <?php echo sbe_esc($sec['section_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm flex-fill fw-bold"><i class="fa-solid fa-magnifying-glass me-1"></i> Load</button>
        </div>
    </form>

    <?php if ($f_class <= 0): ?>
        <div class="alert alert-info mb-0">শিক্ষার্থীদের তালিকা লোড করতে উপরে <b>Class</b> সিলেক্ট করে <b>Load</b> চাপুন।</div>
    <?php elseif (!$students): ?>
        <div class="alert alert-warning mb-0">সিলেক্ট করা ফিল্টারে কোনো সক্রিয় শিক্ষার্থী পাওয়া যায়নি।</div>
    <?php else: ?>
        <form method="POST" action="<?php echo sbe_esc($redirect_qs); ?>">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="f_session" value="<?php echo (int) $f_session; ?>">
            <input type="hidden" name="f_shift" value="<?php echo (int) $f_shift; ?>">
            <input type="hidden" name="f_class" value="<?php echo (int) $f_class; ?>">
            <input type="hidden" name="f_section" value="<?php echo (int) $f_section; ?>">

            <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2 p-2 bg-light border rounded">
                <span class="small text-muted">মোট <b><?php echo count($students); ?></b> জন শিক্ষার্থী</span>
                <?php if ($sbe_can_edit): ?>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <label class="small fw-bold mb-0">শুরুর রোল:</label>
                        <input type="number" id="sbeSerialStart" class="form-control form-control-sm text-center" value="1" min="1" style="width:72px;">
                        <button type="button" class="btn btn-outline-primary btn-sm fw-bold" onclick="sbeFillSerialRolls()">
                            <i class="fa-solid fa-list-ol me-1"></i> সিরিয়ালি রোল বসান (1, 2, 3...)
                        </button>
                        <button type="submit" name="save_bulk_edit" class="btn btn-success btn-sm fw-bold">
                            <i class="fa-solid fa-floppy-disk me-1"></i> Save All Changes
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;min-width:980px;">
                    <thead class="table-dark">
                        <tr>
                            <th style="width:45px;">#</th>
                            <th style="width:110px;">Student ID</th>
                            <th style="width:85px;">Roll No</th>
                            <th style="min-width:170px;">Name (EN) *</th>
                            <th style="min-width:160px;">Name (BN)</th>
                            <th style="width:140px;">RFID Card No</th>
                            <th style="width:140px;">Guardian Phone</th>
                            <th style="width:105px;">Blood Group</th>
                            <th style="width:125px;">Religion</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $idx = 1; foreach ($students as $st):
                            $sid = (int) $st['id'];
                            $cur_bg = trim((string) ($st['blood_group'] ?? ''));
                            $cur_rel = trim((string) ($st['religion'] ?? ''));
                        ?>
                        <tr>
                            <td class="text-center text-muted"><?php echo $idx++; ?></td>
                            <td class="fw-bold text-nowrap"><?php echo sbe_esc($st['student_id']); ?></td>
                            <td>
                                <input type="text" name="rows[<?php echo $sid; ?>][roll_no]" class="form-control form-control-sm text-center fw-bold sbe-roll-input"
                                       value="<?php echo sbe_esc($st['roll_no']); ?>" required>
                            </td>
                            <td>
                                <input type="text" name="rows[<?php echo $sid; ?>][name_en]" class="form-control form-control-sm"
                                       value="<?php echo sbe_esc($st['name_en']); ?>" required>
                            </td>
                            <td>
                                <input type="text" name="rows[<?php echo $sid; ?>][name_bn]" class="form-control form-control-sm"
                                       value="<?php echo sbe_esc($st['name_bn']); ?>">
                            </td>
                            <td>
                                <input type="text" name="rows[<?php echo $sid; ?>][rfid_card_no]" class="form-control form-control-sm"
                                       value="<?php echo sbe_esc($st['rfid_card_no']); ?>" placeholder="Card No">
                            </td>
                            <td>
                                <input type="text" name="rows[<?php echo $sid; ?>][guardian_phone]" class="form-control form-control-sm"
                                       value="<?php echo sbe_esc($st['guardian_phone']); ?>">
                            </td>
                            <td>
                                <select name="rows[<?php echo $sid; ?>][blood_group]" class="form-select form-select-sm">
                                    <option value="">--</option>
                                    <?php if ($cur_bg !== '' && !in_array($cur_bg, $blood_options, true)): ?>
                                        <option value="<?php echo sbe_esc($cur_bg); ?>" selected><?php echo sbe_esc($cur_bg); ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($blood_options as $bg): ?>
                                        <option value="<?php echo sbe_esc($bg); ?>" <?php echo $cur_bg === $bg ? 'selected' : ''; ?>><?php echo sbe_esc($bg); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <select name="rows[<?php echo $sid; ?>][religion]" class="form-select form-select-sm">
                                    <option value="">--</option>
                                    <?php if ($cur_rel !== '' && !in_array($cur_rel, $religion_options, true)): ?>
                                        <option value="<?php echo sbe_esc($cur_rel); ?>" selected><?php echo sbe_esc($cur_rel); ?></option>
                                    <?php endif; ?>
                                    <?php foreach ($religion_options as $rel): ?>
                                        <option value="<?php echo sbe_esc($rel); ?>" <?php echo $cur_rel === $rel ? 'selected' : ''; ?>><?php echo sbe_esc($rel); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($sbe_can_edit): ?>
            <div class="mt-3 text-end">
                <button type="submit" name="save_bulk_edit" class="btn btn-success fw-bold px-4">
                    <i class="fa-solid fa-floppy-disk me-1"></i> Save All Changes
                </button>
            </div>
            <?php endif; ?>
        </form>
    <?php endif; ?>
</div>

<script>
function sbeFilterSections() {
    var classId = document.getElementById('sbeClassSelect').value;
    var shiftId = document.getElementById('sbeShiftSelect').value;
    var secSel = document.getElementById('sbeSectionSelect');
    if (!secSel) return;
    Array.from(secSel.options).forEach(function (opt) {
        if (opt.value === '0') { opt.hidden = false; return; }
        var classOk = !classId || classId === '0' || opt.dataset.class === classId;
        var shiftOk = !shiftId || shiftId === '0' || !opt.dataset.shift || opt.dataset.shift === '0' || opt.dataset.shift === shiftId;
        opt.hidden = !(classOk && shiftOk);
    });
    if (secSel.value !== '0' && secSel.options[secSel.selectedIndex] && secSel.options[secSel.selectedIndex].hidden) {
        secSel.value = '0';
    }
}
sbeFilterSections();

function sbeFillSerialRolls() {
    var startEl = document.getElementById('sbeSerialStart');
    var nextRoll = Math.max(1, parseInt(startEl && startEl.value ? startEl.value : '1', 10) || 1);
    document.querySelectorAll('.sbe-roll-input').forEach(function (inp) {
        inp.value = String(nextRoll++);
    });
}

document.querySelectorAll('.sbe-roll-input').forEach(function (inp, idx, list) {
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (idx + 1 < list.length) {
                list[idx + 1].focus();
                list[idx + 1].select();
            }
        }
    });
});
</script>
