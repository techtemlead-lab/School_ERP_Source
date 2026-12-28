<?php
// teacher/leave_applications.php - Teacher Self-Service Official Bangla Leave Application ("ছুটির জন্য আবেদন পত্র")
if (empty($_SESSION['teacher_logged']) || empty($teacher['id'])) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('hr')) {
    echo '<div class="card-custom"><div class="alert alert-warning mb-0">HR / Leave মডিউলটি বর্তমানে সক্রিয় নয়।</div></div>';
    return;
}
require_once __DIR__ . '/../config/leave_application_helpers.php';
la_ensure_schema($pdo);
la_ensure_default_leave_types($pdo);

$emp_id        = (int) $teacher['id'];
$emp_type_id   = (int) ($teacher['employee_type_id'] ?? 0);
$emp_branch_id = !empty($teacher['branch_id']) ? (int) $teacher['branch_id'] : null;

// Resolve teacher designation & employee type title
$emp_desig_title = '';
$emp_type_title  = 'একাডেমিক বিভাগ';
try {
    if (!empty($teacher['designation_id'])) {
        $dg_st = $pdo->prepare("SELECT title FROM designations WHERE id = ? LIMIT 1");
        $dg_st->execute([(int) $teacher['designation_id']]);
        $emp_desig_title = (string) ($dg_st->fetchColumn() ?: '');
    }
    if ($emp_type_id > 0) {
        $et_st = $pdo->prepare("SELECT name FROM employee_types WHERE id = ? LIMIT 1");
        $et_st->execute([$emp_type_id]);
        $et_name = (string) ($et_st->fetchColumn() ?: '');
        if ($et_name !== '') {
            $emp_type_title = $et_name;
        }
    }
} catch (Throwable $e) {
}

$default_addr_phone = implode(', ', array_filter([
    trim((string) ($teacher['present_address'] ?? '')),
    trim((string) ($teacher['mobile'] ?? '')),
]));

$tla_msg = $_SESSION['tla_msg'] ?? '';
$tla_err = $_SESSION['tla_err'] ?? '';
unset($_SESSION['tla_msg'], $_SESSION['tla_err']);

// -------------------------------------------------------------------------
// POST Handlers: Submit Official Leave Application / Cancel Pending Request
// -------------------------------------------------------------------------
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

        $app_date          = trim((string) ($_POST['application_date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $app_date)) {
            $app_date = date('Y-m-d');
        }
        $recipient_desig   = trim((string) ($_POST['recipient_designation'] ?? 'অধ্যক্ষ')) ?: 'অধ্যক্ষ';
        $applicant_name    = trim((string) ($_POST['applicant_name_snapshot'] ?? ($teacher['name'] ?? ''))) ?: (string) ($teacher['name'] ?? '');
        $desig_snap        = trim((string) ($_POST['designation_snapshot'] ?? $emp_desig_title));
        $dept_office       = trim((string) ($_POST['department_office'] ?? $emp_type_title));
        $leave_time_txt    = trim((string) ($_POST['leave_time_text'] ?? ''));
        $addr_phone        = trim((string) ($_POST['leave_address_phone'] ?? $default_addr_phone));
        $reliever_info     = trim((string) ($_POST['reliever_info'] ?? ''));
        $cat_box           = trim((string) ($_POST['leave_category_box'] ?? ''));
        $pay_box           = trim((string) ($_POST['pay_category_box'] ?? ''));
        $rejoin_txt        = trim((string) ($_POST['rejoining_date_text'] ?? ''));
        $leave_due_txt     = trim((string) ($_POST['leave_due_text'] ?? ''));

        $lt_st = $pdo->prepare("SELECT id, title, short_title, employee_type_id FROM leave_types WHERE id = ? AND status = 'Active' LIMIT 1");
        $lt_st->execute([$leave_type_id]);
        $lt_row = $lt_st->fetch(PDO::FETCH_ASSOC);

        if (!$lt_row || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from_date) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to_date)) {
            $_SESSION['tla_err'] = 'ছুটির ধরণ (Leave Type), শুরুর তারিখ এবং শেষ তারিখ সঠিকভাবে দিন।';
        } elseif (strtotime($to_date) < strtotime($from_date)) {
            $_SESSION['tla_err'] = 'শেষ তারিখ অবশ্যই শুরুর তারিখের সমান বা পরে হতে হবে।';
        } elseif ($reason === '') {
            $_SESSION['tla_err'] = '৫ নং ঘরে ছুটি ভোগের কারণ উল্লেখ করা আবশ্যক।';
        } else {
            $total_days = (int) ((strtotime($to_date) - strtotime($from_date)) / 86400) + 1;
            $eff_type_id = $emp_type_id > 0 ? $emp_type_id : (!empty($lt_row['employee_type_id']) ? (int) $lt_row['employee_type_id'] : null);

            if ($cat_box === '' || !in_array($cat_box, la_category_boxes(), true)) {
                $cat_box = la_infer_category_box((string) $lt_row['title'], (string) ($lt_row['short_title'] ?? ''));
            }
            if ($pay_box !== '' && !in_array($pay_box, ['বৈতনিক', 'অবৈতনিক'], true)) {
                $pay_box = '';
            }
            if ($leave_time_txt === '') {
                $fBn = la_format_bn_date($from_date);
                $tBn = la_format_bn_date($to_date);
                $dBn = la_bn_digits((string) $total_days);
                $leave_time_txt = ($from_date === $to_date)
                    ? "{$fBn} তারিখ (মোট {$dBn} দিন)"
                    : "{$fBn} হইতে {$tBn} পর্যন্ত (মোট {$dBn} দিন)";
            }
            if ($rejoin_txt === '') {
                $rejoin_txt = la_format_bn_date(date('Y-m-d', strtotime($to_date) + 86400));
            }

            $ins = $pdo->prepare(
                "INSERT INTO leave_registers (
                    branch_id, employee_type_id, employee_id, leave_type_id,
                    from_date, to_date, total_days, status, approval_status, reason, applied_by_teacher,
                    application_date, recipient_designation, applicant_name_snapshot, designation_snapshot,
                    department_office, leave_time_text, leave_address_phone, reliever_info,
                    leave_category_box, pay_category_box, rejoining_date_text, leave_due_text
                 ) VALUES (
                    ?, ?, ?, ?,
                    ?, ?, ?, 'Active', 'Pending', ?, 1,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?
                 )"
            );
            $ins->execute([
                $emp_branch_id, $eff_type_id, $emp_id, $leave_type_id,
                $from_date, $to_date, $total_days, mb_substr($reason, 0, 1000),
                $app_date,
                mb_substr($recipient_desig, 0, 100),
                mb_substr($applicant_name, 0, 180),
                mb_substr($desig_snap, 0, 180),
                mb_substr($dept_office, 0, 180),
                mb_substr($leave_time_txt, 0, 220),
                mb_substr($addr_phone, 0, 255),
                mb_substr($reliever_info, 0, 255),
                mb_substr($cat_box, 0, 60),
                $pay_box !== '' ? mb_substr($pay_box, 0, 40) : null,
                mb_substr($rejoin_txt, 0, 100),
                mb_substr($leave_due_txt, 0, 180),
            ]);
            sec_log_activity($pdo, 'Leave', 'Create', "শিক্ষক ছুটির আবেদনপত্র জমা দিয়েছেন: {$teacher['name']} ({$lt_row['title']}, {$from_date} - {$to_date}, {$total_days} দিন)");
            $_SESSION['tla_msg'] = 'আপনার ছুটির আবেদনপত্র সফলভাবে অ্যাডমিন প্যানেলে জমা হয়েছে (রিভিউ ও অনুমোদনের অপেক্ষায়)।';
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
            $_SESSION['tla_err'] = 'শুধুমাত্র নিজের অপেক্ষমাণ (Pending) আবেদন বাতিল করা যাবে।';
        } else {
            $pdo->prepare("DELETE FROM leave_registers WHERE id = ? AND employee_id = ? AND approval_status = 'Pending'")->execute([$leave_id, $emp_id]);
            sec_log_activity($pdo, 'Leave', 'Delete', "শিক্ষক Pending ছুটির আবেদন বাতিল করেছেন: {$teacher['name']} ({$row['from_date']} - {$row['to_date']})");
            $_SESSION['tla_msg'] = 'ছুটির আবেদনটি বাতিল করা হয়েছে।';
        }
        header('Location: index.php?page=leave_applications');
        exit();
    }
}

$school_hdr = la_resolve_school_header($pdo, '../');
$view = trim((string) ($_GET['view'] ?? 'form'));

// =========================================================================
// VIEW: PRINT / PREVIEW SINGLE LEAVE APPLICATION SHEET
// =========================================================================
if ($view === 'print') {
    $print_id = (int) ($_GET['id'] ?? 0);
    $pst = $pdo->prepare(
        "SELECT lr.*, lt.title AS leave_type_title, lt.short_title,
                e.name AS employee_name, dg.title AS designation_title, et.name AS employee_type_name
         FROM leave_registers lr
         LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id
         LEFT JOIN employees e ON e.id = lr.employee_id
         LEFT JOIN designations dg ON dg.id = e.designation_id
         LEFT JOIN employee_types et ON et.id = lr.employee_type_id
         WHERE lr.id = ? AND lr.employee_id = ?
         LIMIT 1"
    );
    $pst->execute([$print_id, $emp_id]);
    $prow = $pst->fetch(PDO::FETCH_ASSOC);
    if (!$prow) {
        echo '<div class="card-custom"><div class="alert alert-danger mb-2">আবেদনপত্র খুঁজে পাওয়া যায়নি।</div>'
            . '<a href="index.php?page=leave_applications" class="btn btn-sm btn-secondary">ফিরে যান</a></div>';
        return;
    }
    $ap_st = $prow['approval_status'] ?? 'Pending';
    $ap_cls = $ap_st === 'Approved' ? 'bg-success' : ($ap_st === 'Rejected' ? 'bg-danger' : 'bg-warning text-dark');
    $ap_lbl = $ap_st === 'Approved' ? 'মঞ্জুরকৃত (Approved)' : ($ap_st === 'Rejected' ? 'নামঞ্জুর (Rejected)' : 'বিবেচনাধীন (Pending Review)');
    echo '<style>' . la_official_form_css(true) . '</style>';
    ?>
    <div class="no-print card-custom mb-3 py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <a href="index.php?page=leave_applications" class="btn btn-sm btn-outline-secondary fw-bold">
                <i class="fa-solid fa-arrow-left me-1"></i> আবেদনের ফরমে ফিরে যান
            </a>
            <span class="badge <?php echo $ap_cls; ?> px-2 py-1"><?php echo tp_e($ap_lbl); ?></span>
        </div>
        <button type="button" class="btn btn-sm btn-primary fw-bold px-3" onclick="window.print()">
            <i class="fa-solid fa-print me-1"></i> আবেদনপত্র প্রিন্ট / সংরক্ষণ করুন
        </button>
    </div>
    <div class="pb-4" style="overflow-x:auto;">
        <?php echo la_render_official_leave_form_html($prow, $school_hdr); ?>
    </div>
    <?php
    return;
}

// Fetch active leave types for this teacher
$leave_types = [];
if ($emp_type_id > 0) {
    $ltq = $pdo->prepare("SELECT id, title, short_title, leave_days FROM leave_types WHERE status = 'Active' AND (employee_type_id = ? OR employee_type_id IS NULL) ORDER BY id ASC");
    $ltq->execute([$emp_type_id]);
    $leave_types = $ltq->fetchAll(PDO::FETCH_ASSOC);
}
if (!$leave_types) {
    $leave_types = $pdo->query("SELECT id, title, short_title, leave_days FROM leave_types WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
}

// Used & Pending days in current year per leave_type_id
$cur_year = (int) date('Y');
$usage_st = $pdo->prepare(
    "SELECT leave_type_id,
            SUM(CASE WHEN approval_status = 'Approved' AND status = 'Active' THEN total_days ELSE 0 END) AS used_days,
            SUM(CASE WHEN approval_status = 'Pending' THEN total_days ELSE 0 END) AS pending_days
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

// Colleagues list for item #7 quick-fill (Reliever / Substitute teacher)
$colleagues = [];
try {
    $cw = ["employees.status = 'Active'", "employees.id <> ?"];
    $cp = [$emp_id];
    if ($emp_branch_id !== null) {
        $cw[] = '(employees.branch_id = ? OR employees.branch_id IS NULL)';
        $cp[] = $emp_branch_id;
    }
    $cst = $pdo->prepare(
        "SELECT employees.name, designations.title AS desig_title
         FROM employees
         LEFT JOIN designations ON designations.id = employees.designation_id
         WHERE " . implode(' AND ', $cw) . "
         ORDER BY employees.name ASC LIMIT 200"
    );
    $cst->execute($cp);
    $colleagues = $cst->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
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

// Prepare JS metadata for leave balance auto-fill (item #10) & category box sync (item #8)
$lt_js_meta = [];
foreach ($leave_types as $lt) {
    $lid   = (int) $lt['id'];
    $quota = (int) $lt['leave_days'];
    $used  = $usage_map[$lid]['used'] ?? 0;
    $rem   = max(0, $quota - $used);
    $box   = la_infer_category_box((string) $lt['title'], (string) ($lt['short_title'] ?? ''));
    $lt_js_meta[$lid] = [
        'box'      => $box,
        'due_text' => la_bn_digits("বার্ষিক মোট {$quota} দিনের মধ্যে অবশিষ্ট {$rem} দিন"),
    ];
}
?>

<style>
    .tla-paper-card {
        background: #ffffff;
        border: 1.5px solid #cbd5e1;
        border-radius: 10px;
        box-shadow: 0 6px 24px rgba(15, 23, 42, 0.08);
        padding: 24px 28px;
        font-family: 'Noto Sans Bengali', 'Plus Jakarta Sans', sans-serif;
    }
    .tla-letterhead {
        display: flex;
        align-items: center;
        gap: 16px;
        padding-bottom: 12px;
        border-bottom: 3px solid #0f172a;
    }
    .tla-letterhead img {
        max-width: 78px;
        max-height: 78px;
        object-fit: contain;
    }
    .tla-dotted-input {
        border: none;
        border-bottom: 1.6px dotted #334155;
        border-radius: 0;
        padding: 3px 8px;
        background: #f8fafc;
        font-weight: 600;
        color: #0f172a;
    }
    .tla-dotted-input:focus {
        background: #eff6ff;
        border-bottom: 2px solid #1d4ed8;
        box-shadow: none;
        outline: none;
    }
    .tla-cat-grid {
        width: 100%;
        border-collapse: collapse;
    }
    .tla-cat-grid td {
        border: 1.3px solid #1e293b;
        padding: 0;
        text-align: center;
        width: 14.285%;
    }
    .tla-cat-label {
        display: block;
        padding: 7px 4px;
        cursor: pointer;
        font-size: 13.5px;
        font-weight: 600;
        margin: 0;
        user-select: none;
        transition: all 0.15s ease;
    }
    .tla-cat-label:hover {
        background: #f1f5f9;
    }
    .tla-cat-chk:checked + .tla-cat-label {
        background: #dcfce7;
        color: #166534;
        font-weight: 800;
    }
</style>

<!-- Leave Balance Summary Cards -->
<div class="row g-3 mb-3">
    <?php foreach ($leave_types as $lt):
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
                <span class="fw-bold text-dark" style="font-size:13px;"><?php echo tp_e($lt['title']); ?></span>
                <span class="badge bg-primary bg-opacity-10 text-primary"><?php echo tp_e($lt['short_title']); ?></span>
            </div>
            <div class="d-flex justify-content-between small text-muted mb-1">
                <span>ভোগকৃত: <b><?php echo $used; ?></b> / <?php echo $quota; ?> দিন</span>
                <span>পাওনা: <b class="text-success"><?php echo $rem; ?> দিন</b></span>
            </div>
            <div class="progress" style="height:6px;">
                <div class="progress-bar <?php echo $pct >= 90 ? 'bg-danger' : 'bg-success'; ?>" style="width:<?php echo $pct; ?>%;"></div>
            </div>
            <?php if ($pending > 0): ?>
                <div class="small text-warning fw-semibold mt-1"><i class="fa-regular fa-clock me-1"></i><?php echo $pending; ?> দিন অনুমোদনের অপেক্ষায়</div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php if ($tla_msg): ?><div class="alert alert-success py-2"><i class="fa-solid fa-circle-check me-1"></i><?php echo tp_e($tla_msg); ?></div><?php endif; ?>
<?php if ($tla_err): ?><div class="alert alert-danger py-2"><i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo tp_e($tla_err); ?></div><?php endif; ?>

<!-- Official Bangla Paper-Style Leave Application Form ("ছুটির জন্য আবেদন পত্র") -->
<div class="tla-paper-card mb-4">
    <form method="POST" action="index.php?page=leave_applications" id="tlaOfficialForm">
        <?php echo csrf_field(); ?>

        <!-- School Letterhead -->
        <div class="tla-letterhead">
            <?php if ($school_hdr['logo_src'] !== ''): ?>
                <div><img src="<?php echo tp_e($school_hdr['logo_src']); ?>" alt="Logo"></div>
            <?php endif; ?>
            <div class="flex-grow-1 text-center">
                <h4 class="fw-bold mb-1 text-dark" style="font-size:22px;"><?php echo tp_e($school_hdr['school_name_bn']); ?></h4>
                <?php if ($school_hdr['address_bn'] !== ''): ?>
                    <div class="fw-semibold text-dark" style="font-size:13px;"><?php echo tp_e($school_hdr['address_bn']); ?></div>
                <?php endif; ?>
                <div class="small text-muted">
                    <?php if ($school_hdr['phone_bn'] !== ''): ?>মোবাইলঃ <?php echo tp_e($school_hdr['phone_bn']); ?><?php endif; ?>
                    <?php if ($school_hdr['email'] !== ''): ?> &bull; E-mail &ndash; <?php echo tp_e($school_hdr['email']); ?><?php endif; ?>
                    <?php if ($school_hdr['website'] !== ''): ?> &bull; <?php echo tp_e($school_hdr['website']); ?><?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Date & Salutation -->
        <div class="d-flex flex-wrap justify-content-between align-items-start mt-3 gap-2">
            <div style="font-size:14px; line-height:1.6;">
                <div>বরাবর</div>
                <div class="d-flex align-items-center gap-1">
                    <input type="text" name="recipient_designation" value="অধ্যক্ষ" class="form-control form-control-sm tla-dotted-input fw-bold" style="width:140px;">
                </div>
                <div><?php echo tp_e($school_hdr['school_name_bn']); ?>।</div>
                <?php if ($school_hdr['address_bn'] !== ''): ?>
                    <div class="text-muted small"><?php echo tp_e($school_hdr['address_bn']); ?></div>
                <?php endif; ?>
            </div>
            <div class="d-flex align-items-center gap-2">
                <label class="small fw-bold mb-0">তারিখ ঃ</label>
                <input type="date" name="application_date" value="<?php echo date('Y-m-d'); ?>" class="form-control form-control-sm tla-dotted-input" style="width:155px;">
            </div>
        </div>

        <!-- Centered Form Title -->
        <div class="text-center my-3">
            <span class="fw-bold text-dark" style="font-size:19px; border-bottom:2px solid #0f172a; padding-bottom:2px;">
                ছুটির জন্য আবেদন পত্র
            </span>
        </div>

        <!-- 10 Numbered Fields Matching the Official Sample Form -->
        <div class="row g-3 align-items-center">
            <!-- ১. আবেদনকারীর নাম -->
            <div class="col-md-4 fw-bold small">১. আবেদনকারীর নাম <span class="text-danger">*</span></div>
            <div class="col-md-8">
                <input type="text" name="applicant_name_snapshot" class="form-control form-control-sm tla-dotted-input"
                       value="<?php echo tp_e($teacher['name'] ?? ''); ?>" required>
            </div>

            <!-- ২. পদবী -->
            <div class="col-md-4 fw-semibold small">২. পদবী</div>
            <div class="col-md-8">
                <input type="text" name="designation_snapshot" class="form-control form-control-sm tla-dotted-input"
                       value="<?php echo tp_e($emp_desig_title); ?>" placeholder="যেমন: সহকারী শিক্ষক">
            </div>

            <!-- ৩. বিভাগ/অফিস -->
            <div class="col-md-4 fw-semibold small">৩. বিভাগ/অফিস</div>
            <div class="col-md-8">
                <input type="text" name="department_office" class="form-control form-control-sm tla-dotted-input"
                       value="<?php echo tp_e($emp_type_title); ?>" placeholder="যেমন: একাডেমিক বিভাগ / স্কুল শাখা">
            </div>

            <!-- ৪. ছুটির সময় -->
            <div class="col-md-4 fw-semibold small">৪. ছুটির সময় <span class="text-danger">*</span></div>
            <div class="col-md-8">
                <div class="row g-2 align-items-center">
                    <div class="col-sm-4">
                        <label class="form-label mb-0 text-muted" style="font-size:11px;">হইতে (From Date) *</label>
                        <input type="date" name="from_date" id="tlaFrom" class="form-control form-control-sm" required onchange="tlaCalcLeaveDates()">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label mb-0 text-muted" style="font-size:11px;">পর্যন্ত (To Date) *</label>
                        <input type="date" name="to_date" id="tlaTo" class="form-control form-control-sm" required onchange="tlaCalcLeaveDates()">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label mb-0 text-muted" style="font-size:11px;">মোট দিন</label>
                        <input type="text" id="tlaDays" class="form-control form-control-sm bg-light fw-bold" readonly placeholder="Auto">
                    </div>
                    <div class="col-12">
                        <input type="text" name="leave_time_text" id="tlaLeaveTimeText" class="form-control form-control-sm tla-dotted-input"
                               placeholder="তারিখ সিলেক্ট করলে স্বয়ংক্রিয়ভাবে পূরণ হবে (প্রয়োজনে এডিট করা যাবে)">
                    </div>
                </div>
            </div>

            <!-- ৫. ছুটি ভোগের কারণ -->
            <div class="col-md-4 fw-semibold small">৫. ছুটি ভোগের কারণ <span class="text-danger">*</span></div>
            <div class="col-md-8">
                <input type="text" name="reason" class="form-control form-control-sm tla-dotted-input"
                       maxlength="1000" placeholder="ছুটি ভোগের সুনির্দিষ্ট কারণ লিখুন..." required>
            </div>

            <!-- ৬. ছুটিকালীন ঠিকানা ও টেলিফোন নম্বর -->
            <div class="col-md-4 fw-semibold small">৬. ছুটিকালীন ঠিকানা ও টেলিফোন নম্বর <span class="text-muted fw-normal">(যদি থাকে)</span></div>
            <div class="col-md-8">
                <input type="text" name="leave_address_phone" class="form-control form-control-sm tla-dotted-input"
                       value="<?php echo tp_e($default_addr_phone); ?>" placeholder="ছুটিকালীন ঠিকানা ও মোবাইল নম্বর">
            </div>

            <!-- ৭. দায়িত্ব পালনকারীর নাম, পদবী ও বিভাগ -->
            <div class="col-md-4 fw-semibold small">৭. দায়িত্ব পালনকারীর নাম, পদবী ও বিভাগ</div>
            <div class="col-md-8">
                <div class="row g-2">
                    <div class="col-sm-7">
                        <input type="text" name="reliever_info" id="tlaRelieverInput" class="form-control form-control-sm tla-dotted-input"
                               placeholder="বিকল্প দায়িত্ব পালনকারী শিক্ষকের নাম, পদবী ও বিভাগ">
                    </div>
                    <?php if ($colleagues): ?>
                    <div class="col-sm-5">
                        <select class="form-select form-select-sm" onchange="if(this.value){document.getElementById('tlaRelieverInput').value=this.value;}">
                            <option value="">-- সহকর্মী থেকে বাছাই করুন (ঐচ্ছিক) --</option>
                            <?php foreach ($colleagues as $col):
                                $c_lbl = trim($col['name'] . (!empty($col['desig_title']) ? ', ' . $col['desig_title'] : ''));
                            ?>
                                <option value="<?php echo tp_e($c_lbl); ?>"><?php echo tp_e($c_lbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ৮. ছুটির ধরণ (Dropdown + 7-Box Official Grid) -->
            <div class="col-md-4 fw-semibold small">৮. ছুটির ধরণ <span class="text-danger">*</span></div>
            <div class="col-md-8">
                <select name="leave_type_id" id="tlaLeaveTypeSelect" class="form-select form-select-sm mb-2" required onchange="tlaSyncLeaveType()">
                    <option value="">-- ছুটির কোটা / ধরণ নির্বাচন করুন --</option>
                    <?php foreach ($leave_types as $lt): ?>
                        <option value="<?php echo (int) $lt['id']; ?>">
                            <?php echo tp_e($lt['title']); ?> (বার্ষিক <?php echo (int) $lt['leave_days']; ?> দিন)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="col-12">
                <div class="table-responsive">
                    <table class="tla-cat-grid">
                        <tr>
                            <?php foreach (['নৈমিত্তিক', 'অর্জিত', 'শিক্ষা', 'চিকিৎসা', 'মাতৃত্বজনিত'] as $idx => $bx): ?>
                            <td>
                                <input type="radio" name="leave_category_box" id="tlaBox<?php echo $idx; ?>" value="<?php echo tp_e($bx); ?>"
                                       class="d-none tla-cat-chk" <?php echo $idx === 0 ? 'checked' : ''; ?>>
                                <label for="tlaBox<?php echo $idx; ?>" class="tla-cat-label">&#10003; <?php echo tp_e($bx); ?></label>
                            </td>
                            <?php endforeach; ?>
                            <?php foreach (['অবৈতনিক', 'বৈতনিক'] as $pidx => $pbx): ?>
                            <td>
                                <input type="radio" name="pay_category_box" id="tlaPayBox<?php echo $pidx; ?>" value="<?php echo tp_e($pbx); ?>"
                                       class="d-none tla-cat-chk" <?php echo $pbx === 'বৈতনিক' ? 'checked' : ''; ?>>
                                <label for="tlaPayBox<?php echo $pidx; ?>" class="tla-cat-label">&#10003; <?php echo tp_e($pbx); ?></label>
                            </td>
                            <?php endforeach; ?>
                        </tr>
                    </table>
                </div>
            </div>

            <!-- ৯. ছুটি ভোগের পরে যোগদানের তারিখ -->
            <div class="col-md-4 fw-semibold small">৯. ছুটি ভোগের পরে যোগদানের তারিখ ঃ</div>
            <div class="col-md-8">
                <input type="text" name="rejoining_date_text" id="tlaRejoinText" class="form-control form-control-sm tla-dotted-input"
                       placeholder="ছুটি শেষ হওয়ার পরের কার্যদিবসের তারিখ (স্বয়ংক্রিয়ভাবে বসবে, এডিটযোগ্য)">
            </div>

            <!-- ১০. ছুটি পাওনা -->
            <div class="col-md-4 fw-semibold small">১০. ছুটি পাওনা ঃ</div>
            <div class="col-md-8">
                <input type="text" name="leave_due_text" id="tlaLeaveDueText" class="form-control form-control-sm tla-dotted-input"
                       placeholder="ছুটির ধরণ সিলেক্ট করলে অবশিষ্ট ছুটি স্বয়ংক্রিয়ভাবে বসবে">
            </div>
        </div>

        <!-- Notice about Admin Review / Sanction Order -->
        <div class="alert alert-light border mt-4 mb-3 py-2 px-3 small text-muted">
            <i class="fa-solid fa-building-shield text-primary me-1"></i>
            <b>ছুটি মঞ্জুরের আদেশ:</b> আবেদনটি সাবমিট করার পর তা সরাসরি <b>Admin Panel (Leave Module &gt; Manage Leaves)</b>-এ যাবে। কর্তৃপক্ষ রিভিউ করে <b>Accept (Approve)</b> করলেই কেবল ছুটি কার্যকর ও মঞ্জুরকৃত আবেদনপত্র প্রিন্টযোগ্য হবে; নামঞ্জুর (Reject) করলে ছুটি কার্যকর হবে না।
        </div>

        <div class="d-flex justify-content-end">
            <button type="submit" name="submit_leave" class="btn btn-primary fw-bold px-4" <?php echo !$leave_types ? 'disabled' : ''; ?>>
                <i class="fa-solid fa-paper-plane me-1"></i> ছুটির আবেদন সাবমিট করুন (Submit Application)
            </button>
        </div>
    </form>
</div>

<!-- Submitted Leave Applications List -->
<div class="card-custom mb-0">
    <h5 class="fw-bold mb-3" style="font-size:16px;">
        <i class="fa-solid fa-list-check text-primary me-2"></i>আমার দাখিলকৃত ছুটির আবেদনসমূহ (My Leave Applications)
    </h5>
    <div class="table-responsive">
        <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13px;">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th>ছুটির ধরণ</th>
                    <th>ছুটির তারিখ</th>
                    <th>মোট দিন</th>
                    <th>কারণ</th>
                    <th>অ্যাডমিন অনুমোদন স্ট্যাটাস</th>
                    <th>অ্যাকশন / আবেদনপত্র প্রিন্ট</th>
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
                    $ap_text = match ($ap_st) {
                        'Pending'  => 'Pending (রিভিউয়ের অপেক্ষায়)',
                        'Rejected' => 'Rejected (নামঞ্জুর)',
                        default    => 'Approved (মঞ্জুরকৃত)',
                    };
                ?>
                <tr>
                    <td><?php echo $i++; ?></td>
                    <td>
                        <div class="fw-semibold"><?php echo tp_e($app['leave_type_title'] ?: '—'); ?></div>
                        <?php if (!empty($app['leave_category_box'])): ?>
                            <span class="badge bg-light text-dark border" style="font-size:11px;"><?php echo tp_e($app['leave_category_box']); ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap">
                        <?php echo tp_e(date('d M Y', strtotime($app['from_date']))); ?>
                        <?php if ($app['to_date'] !== $app['from_date']): ?>
                            - <?php echo tp_e(date('d M Y', strtotime($app['to_date']))); ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-center fw-bold"><?php echo (int) $app['total_days']; ?></td>
                    <td><?php echo tp_e($app['reason'] ?: '—'); ?></td>
                    <td>
                        <span class="badge <?php echo $ap_badge; ?>"><?php echo tp_e($ap_text); ?></span>
                        <?php if ($ap_st === 'Approved' && !empty($app['sanction_pay_type'])): ?>
                            <div class="small text-success fw-semibold mt-1" style="font-size:11px;"><?php echo tp_e($app['sanction_pay_type']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($app['admin_review_note'])): ?>
                            <div class="small text-muted mt-1" style="font-size:11px;">মন্তব্য: <?php echo tp_e($app['admin_review_note']); ?></div>
                        <?php endif; ?>
                        <?php if (!empty($app['reviewed_by'])): ?>
                            <div class="small text-muted mt-1" style="font-size:11px;">by <?php echo tp_e($app['reviewed_by']); ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-nowrap">
                        <a href="index.php?page=leave_applications&view=print&id=<?php echo (int) $app['id']; ?>"
                           class="btn btn-sm btn-outline-primary py-0 px-2 me-1" title="আবেদনপত্র দেখুন ও প্রিন্ট করুন">
                            <i class="fa-solid fa-print"></i> ফরম / প্রিন্ট
                        </a>
                        <?php if ($ap_st === 'Pending'): ?>
                            <form method="POST" action="index.php?page=leave_applications" class="d-inline" onsubmit="return confirm('এই অপেক্ষমাণ ছুটির আবেদনটি বাতিল করবেন?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="leave_id" value="<?php echo (int) $app['id']; ?>">
                                <button type="submit" name="cancel_leave" class="btn btn-sm btn-outline-danger py-0 px-2">
                                    <i class="fa-solid fa-xmark"></i> Cancel
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; else: ?>
                <tr><td colspan="7" class="text-center text-muted py-4">এখনো কোনো ছুটির আবেদন জমা দেওয়া হয়নি।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
const tlaLeaveMeta = <?php echo json_encode($lt_js_meta, JSON_UNESCAPED_UNICODE); ?>;

function tlaToBnDigits(s) {
    const map = {'0':'০','1':'১','2':'২','3':'৩','4':'৪','5':'৫','6':'৬','7':'৭','8':'৮','9':'৯'};
    return String(s).replace(/[0-9]/g, function (d) { return map[d] || d; });
}

function tlaFormatBnIso(iso) {
    if (!iso || !/^\d{4}-\d{2}-\d{2}$/.test(iso)) return '';
    const p = iso.split('-');
    return tlaToBnDigits(p[2] + '/' + p[1] + '/' + p[0]);
}

function tlaCalcLeaveDates() {
    const f = document.getElementById('tlaFrom').value;
    const t = document.getElementById('tlaTo').value;
    const daysOut = document.getElementById('tlaDays');
    const timeOut = document.getElementById('tlaLeaveTimeText');
    const rejOut  = document.getElementById('tlaRejoinText');

    if (f && t) {
        const d1 = new Date(f + 'T00:00:00');
        const d2 = new Date(t + 'T00:00:00');
        const diff = Math.round((d2 - d1) / 86400000) + 1;
        if (diff > 0) {
            daysOut.value = tlaToBnDigits(diff) + ' দিন';
            const fBn = tlaFormatBnIso(f);
            const tBn = tlaFormatBnIso(t);
            const dBn = tlaToBnDigits(diff);
            timeOut.value = (f === t)
                ? (fBn + ' তারিখ (মোট ' + dBn + ' দিন)')
                : (fBn + ' হইতে ' + tBn + ' পর্যন্ত (মোট ' + dBn + ' দিন)');

            const nextDay = new Date(d2.getTime() + 86400000);
            const ny = nextDay.getFullYear();
            const nm = String(nextDay.getMonth() + 1).padStart(2, '0');
            const nd = String(nextDay.getDate()).padStart(2, '0');
            rejOut.value = tlaFormatBnIso(ny + '-' + nm + '-' + nd);
        } else {
            daysOut.value = '';
        }
    } else {
        daysOut.value = '';
    }
}

function tlaSyncLeaveType() {
    const sel = document.getElementById('tlaLeaveTypeSelect');
    const id  = sel.value;
    const meta = tlaLeaveMeta[id];
    if (!meta) return;

    const dueOut = document.getElementById('tlaLeaveDueText');
    if (dueOut) {
        dueOut.value = meta.due_text || '';
    }
    document.querySelectorAll('input[name="leave_category_box"]').forEach(function (r) {
        if (r.value === meta.box) {
            r.checked = true;
        }
    });
    if (meta.box === 'অবৈতনিক') {
        document.querySelectorAll('input[name="pay_category_box"]').forEach(function (r) {
            if (r.value === 'অবৈতনিক') r.checked = true;
        });
    }
}
</script>
