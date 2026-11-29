<?php
// teacher/leave_applications.php - Teacher Self-Service Leave Workflow
if (empty($_SESSION['teacher_logged']) || empty($teacher['id'])) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="card-custom"><div class="alert alert-warning mb-0">HR / Leave মডিউলটি বর্তমানে সক্রিয় নয়।</div></div>';
    return;
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS leave_types (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_type_id INT NULL,
        title VARCHAR(150) NOT NULL,
        short_title VARCHAR(30) NOT NULL,
        leave_days INT NOT NULL DEFAULT 0,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS leave_registers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        branch_id INT NULL DEFAULT NULL,
        employee_type_id INT NULL,
        employee_id INT NOT NULL,
        leave_type_id INT NULL,
        from_date DATE NOT NULL,
        to_date DATE NOT NULL,
        total_days INT NOT NULL DEFAULT 0,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
branch_ensure_column($pdo, 'leave_registers');

$lr_cols = $pdo->query("SHOW COLUMNS FROM leave_registers")->fetchAll(PDO::FETCH_COLUMN);
foreach ([
    'approval_status'    => "ENUM('Approved','Pending','Rejected') NOT NULL DEFAULT 'Approved'",
    'reason'             => "TEXT NULL",
    'applied_by_teacher' => "TINYINT(1) NOT NULL DEFAULT 0",
    'reviewed_by'        => "VARCHAR(100) NULL",
    'reviewed_at'        => "DATETIME NULL",
] as $col => $def) {
    if (!in_array($col, $lr_cols, true)) {
        try {
            $pdo->exec("ALTER TABLE leave_registers ADD COLUMN `$col` $def");
        } catch (Throwable $e) {
        }
    }
}

$emp_id        = (int) $teacher['id'];
$emp_type_id   = (int) ($teacher['employee_type_id'] ?? 0);
$emp_branch_id = !empty($teacher['branch_id']) ? (int) $teacher['branch_id'] : null;

$tla_msg = $_SESSION['tla_msg'] ?? '';
$tla_err = $_SESSION['tla_err'] ?? '';
unset($_SESSION['tla_msg'], $_SESSION['tla_err']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['tla_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=leave_applications');
        exit();
    }

    if (isset($_POST['submit_leave'])) {
        $leave_type_id = (int) ($_POST['leave_type_id'] ?? 0);
        $from_date     = trim((string) ($_POST['from_date'] ?? ''));
        $to_date       = trim((string) ($_POST['to_date'] ?? ''));
        $reason        = trim((string) ($_POST['reason'] ?? ''));

        $lt_st = $pdo->prepare("SELECT id, title, employee_type_id FROM leave_types WHERE id = ? AND status = 'Active' LIMIT 1");
        $lt_st->execute([$leave_type_id]);
        $lt_row = $lt_st->fetch(PDO::FETCH_ASSOC);

        if (!$lt_row || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
            $_SESSION['tla_err'] = 'Leave Type, From Date এবং To Date সঠিকভাবে দিন।';
        } elseif (strtotime($to_date) < strtotime($from_date)) {
            $_SESSION['tla_err'] = 'To Date অবশ্যই From Date-এর সমান বা পরে হতে হবে।';
        } elseif ($reason === '') {
            $_SESSION['tla_err'] = 'ছুটির কারণ (Reason) উল্লেখ করা আবশ্যক।';
        } else {
            $total_days = (int) ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;
            $eff_type_id = $emp_type_id > 0 ? $emp_type_id : (!empty($lt_row['employee_type_id']) ? (int) $lt_row['employee_type_id'] : null);
            $ins = $pdo->prepare(
                "INSERT INTO leave_registers
                    (branch_id, employee_type_id, employee_id, leave_type_id, from_date, to_date, total_days, status, approval_status, reason, applied_by_teacher)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', 'Pending', ?, 1)"
            );
            $ins->execute([$emp_branch_id, $eff_type_id, $emp_id, $leave_type_id, $from_date, $to_date, $total_days, mb_substr($reason, 0, 1000)]);
            sec_log_activity($pdo, 'Leave', 'Create', "শিক্ষক ছুটির আবেদন করেছেন: {$teacher['name']} ({$lt_row['title']}, {$from_date} - {$to_date}, {$total_days} দিন)");
            $_SESSION['tla_msg'] = 'আপনার ছুটির আবেদন সফলভাবে জমা হয়েছে (Approval Pending)।';
        }
        header('Location: index.php?page=leave_applications');
        exit();
    }

    if (isset($_POST['cancel_leave'])) {
        $leave_id = (int) ($_POST['leave_id'] ?? 0);
        $chk = $pdo->prepare("SELECT id, from_date, to_date FROM leave_registers WHERE id = ? AND employee_id = ? AND approval_status = 'Pending' LIMIT 1");
        $chk->execute([$leave_id, $emp_id]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            $_SESSION['tla_err'] = 'শুধুমাত্র নিজের Pending আবেদন বাতিল করা যাবে।';
        } else {
            $pdo->prepare("DELETE FROM leave_registers WHERE id = ? AND employee_id = ? AND approval_status = 'Pending'")->execute([$leave_id, $emp_id]);
            sec_log_activity($pdo, 'Leave', 'Delete', "শিক্ষক Pending ছুটির আবেদন বাতিল করেছেন: {$teacher['name']} ({$row['from_date']} - {$row['to_date']})");
            $_SESSION['tla_msg'] = 'ছুটির আবেদন বাতিল করা হয়েছে।';
        }
        header('Location: index.php?page=leave_applications');
        exit();
    }
}

// Fetch leave types for teacher's employee_type_id (fallback to all active if none specific)
$leave_types = [];
if ($emp_type_id > 0) {
    $ltq = $pdo->prepare("SELECT id, title, short_title, leave_days FROM leave_types WHERE status = 'Active' AND (employee_type_id = ? OR employee_type_id IS NULL) ORDER BY title ASC");
    $ltq->execute([$emp_type_id]);
    $leave_types = $ltq->fetchAll(PDO::FETCH_ASSOC);
}
if (!$leave_types) {
    $leave_types = $pdo->query("SELECT id, title, short_title, leave_days FROM leave_types WHERE status = 'Active' ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
}

// Used & Pending days in current year per leave_type_id
$cur_year = (int) date('Y');
$usage_st = $pdo->prepare(
    "SELECT leave_type_id,
            SUM(CASE WHEN approval_status = 'Approved' AND status = 'Active' THEN total_days ELSE 0 END) AS used_days,
            SUM(CASE WHEN approval_status = 'Pending'  AND status = 'Active' THEN total_days ELSE 0 END) AS pending_days
     FROM leave_registers
     WHERE employee_id = ? AND YEAR(from_date) = ?
     GROUP BY leave_type_id"
);
$usage_st->execute([$emp_id, $cur_year]);
$usage_map = [];
foreach ($usage_st->fetchAll(PDO::FETCH_ASSOC) as $ur) {
    $usage_map[(int) $ur['leave_type_id']] = [
        'used'    => (int) $ur['used_days'],
        'pending' => (int) $ur['pending_days'],
    ];
}

// Leave request history for this teacher
$hist_st = $pdo->prepare(
    "SELECT lr.*, lt.title AS leave_type_title, lt.short_title
     FROM leave_registers lr
     LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id
     WHERE lr.employee_id = ?
     ORDER BY lr.id DESC LIMIT 50"
);
$hist_st->execute([$emp_id]);
$applications = $hist_st->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="row g-3 mb-3">
    <?php if ($leave_types): foreach ($leave_types as $lt):
        $lid     = (int) $lt['id'];
        $quota   = (int) $lt['leave_days'];
        $used    = $usage_map[$lid]['used'] ?? 0;
        $pending = $usage_map[$lid]['pending'] ?? 0;
        $rem     = max(0, $quota - $used);
        $pct     = $quota > 0 ? min(100, round(($used / $quota) * 100)) : 0;
    ?>
    <div class="col-sm-6 col-lg-3">
        <div class="card-custom h-100 mb-0 p-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="fw-bold text-dark" style="font-size:13.5px;"><?php echo tp_e($lt['title']); ?></span>
                <span class="badge bg-primary bg-opacity-10 text-primary"><?php echo tp_e($lt['short_title']); ?></span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>Used: <b><?php echo $used; ?></b> / <?php echo $quota; ?>d</span>
                <span>Left: <b class="text-success"><?php echo $rem; ?>d</b></span>
            </div>
            <div class="progress" style="height:6px;">
                <div class="progress-bar <?php echo $pct >= 90 ? 'bg-danger' : 'bg-success'; ?>" style="width:<?php echo $pct; ?>%;"></div>
            </div>
            <?php if ($pending > 0): ?>
                <div class="small text-warning fw-semibold mt-1"><i class="fa-regular fa-clock me-1"></i><?php echo $pending; ?> day(s) pending</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; else: ?>
    <div class="col-12">
        <div class="alert alert-info mb-0">কোনো Leave Type এখনো কনফিগার করা হয়নি। Administrator-কে Leave Types যোগ করতে বলুন।</div>
    </div>
    <?php endif; ?>
</div>

<?php if ($tla_msg): ?><div class="alert alert-success py-2"><?php echo tp_e($tla_msg); ?></div><?php endif; ?>
<?php if ($tla_err): ?><div class="alert alert-danger py-2"><?php echo tp_e($tla_err); ?></div><?php endif; ?>

<div class="row g-3">
    <div class="col-lg-4">
        <div class="card-custom h-100 mb-0">
            <h5 class="fw-bold mb-3" style="font-size:16px;"><i class="fa-solid fa-paper-plane text-primary me-2"></i>Apply for Leave</h5>
            <form method="POST" action="index.php?page=leave_applications">
                <?php echo csrf_field(); ?>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Leave Type <span class="text-danger">*</span></label>
                    <select name="leave_type_id" class="form-select form-select-sm" required>
                        <option value="">Select Leave Type</option>
                        <?php foreach ($leave_types as $lt): ?>
                            <option value="<?php echo (int) $lt['id']; ?>">
                                <?php echo tp_e($lt['title']); ?> (<?php echo (int) $lt['leave_days']; ?> days/yr)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-bold">From Date <span class="text-danger">*</span></label>
                        <input type="date" name="from_date" id="tlaFrom" class="form-control form-control-sm" required onchange="tlaCalcDays()">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-bold">To Date <span class="text-danger">*</span></label>
                        <input type="date" name="to_date" id="tlaTo" class="form-control form-control-sm" required onchange="tlaCalcDays()">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Total Days</label>
                    <input type="text" id="tlaDays" class="form-control form-control-sm bg-light" readonly placeholder="Auto-calculated">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold">Reason <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control form-control-sm" rows="3" maxlength="1000" placeholder="ছুটির কারণ লিখুন..." required></textarea>
                </div>
                <button type="submit" name="submit_leave" class="btn btn-primary btn-sm w-100 fw-bold" <?php echo !$leave_types ? 'disabled' : ''; ?>>
                    <i class="fa-solid fa-check me-1"></i> Submit Application
                </button>
            </form>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card-custom h-100 mb-0">
            <h5 class="fw-bold mb-3" style="font-size:16px;"><i class="fa-solid fa-list-check text-primary me-2"></i>My Leave Applications</h5>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13px;">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Leave Type</th>
                            <th>Dates</th>
                            <th>Days</th>
                            <th>Reason</th>
                            <th>Approval</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($applications): $i = 1; foreach ($applications as $app):
                            $ap_st = $app['approval_status'] ?? 'Approved';
                            $ap_badge = match ($ap_st) {
                                'Pending'  => 'bg-warning text-dark',
                                'Rejected' => 'bg-danger',
                                default    => 'bg-success',
                            };
                        ?>
                        <tr>
                            <td><?php echo $i++; ?></td>
                            <td class="fw-semibold"><?php echo tp_e($app['leave_type_title'] ?: '—'); ?></td>
                            <td class="text-nowrap">
                                <?php echo tp_e(date('d M Y', strtotime($app['from_date']))); ?>
                                <?php if ($app['to_date'] !== $app['from_date']): ?>
                                    - <?php echo tp_e(date('d M Y', strtotime($app['to_date']))); ?>
                                <?php endif; ?>
                            </td>
                            <td class="text-center fw-bold"><?php echo (int) $app['total_days']; ?></td>
                            <td><?php echo tp_e($app['reason'] ?: '—'); ?></td>
                            <td>
                                <span class="badge <?php echo $ap_badge; ?>"><?php echo tp_e($ap_st); ?></span>
                                <?php if (!empty($app['reviewed_by'])): ?>
                                    <div class="small text-muted mt-1" style="font-size:11px;">by <?php echo tp_e($app['reviewed_by']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <?php if ($ap_st === 'Pending'): ?>
                                    <form method="POST" action="index.php?page=leave_applications" class="d-inline" onsubmit="return confirm('এই ছুটির আবেদন বাতিল করবেন?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="leave_id" value="<?php echo (int) $app['id']; ?>">
                                        <button type="submit" name="cancel_leave" class="btn btn-sm btn-outline-danger py-0 px-2">
                                            <i class="fa-solid fa-xmark"></i> Cancel
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">এখনো কোনো ছুটির আবেদন নেই।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
function tlaCalcDays() {
    var f = document.getElementById('tlaFrom').value;
    var t = document.getElementById('tlaTo').value;
    var out = document.getElementById('tlaDays');
    if (f && t) {
        var diff = Math.round((new Date(t) - new Date(f)) / 86400000) + 1;
        out.value = diff > 0 ? diff + ' day(s)' : '';
    } else {
        out.value = '';
    }
}
</script>
