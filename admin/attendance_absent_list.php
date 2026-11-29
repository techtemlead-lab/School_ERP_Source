<?php
// admin/attendance_absent_list.php - Attendance Module > Student Attendance > Absent Student List
require_once __DIR__ . '/../config/sms.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('attendance')) {
    echo '<div class="alert alert-warning">Attendance মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'attendance_absent_list');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'attendance_absent_list')) {
    include __DIR__ . '/access_denied.php';
    return;
}
$al_can_sms = (function_exists('perm_can_add') ? perm_can_add($pdo, 'attendance_absent_list') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'attendance_absent_list', 'add')))
           || (function_exists('perm_can_edit') ? perm_can_edit($pdo, 'attendance_absent_list') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'attendance_absent_list', 'edit')));

sms_ensure_schema($pdo);

function al_esc($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS student_daily_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        class_id INT NULL,
        section_id INT NULL,
        shift_id INT NULL,
        attendance_date DATE NOT NULL,
        status ENUM('Present','Absent') NOT NULL DEFAULT 'Absent',
        marked_by VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_student_date (student_id, attendance_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS sms_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NULL,
        phone VARCHAR(20) NOT NULL,
        purpose VARCHAR(50) NOT NULL DEFAULT 'absent',
        message TEXT NULL,
        status ENUM('Sent','Failed') NOT NULL DEFAULT 'Failed',
        response TEXT NULL,
        sent_by VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

$al_msg = $_SESSION['al_msg'] ?? '';
$al_err = $_SESSION['al_err'] ?? '';
unset($_SESSION['al_msg'], $_SESSION['al_err']);

// -----------------------------------------------------------
// Send SMS Handler
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_sms'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['al_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$al_can_sms) {
        $_SESSION['al_err'] = 'আপনার SMS পাঠানোর অনুমতি নেই।';
    } else {
        $ids = array_filter(array_map('intval', (array) ($_POST['student_ids'] ?? [])));
        if (!$ids) {
            $_SESSION['al_err'] = 'কোনো শিক্ষার্থী সিলেক্ট করা হয়নি।';
        } else {
            $template = sms_template_get($pdo, 'absent');
            $school = $pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetch()['institute_name'] ?? '';

            $in = implode(',', array_fill(0, count($ids), '?'));
            [$bf_sql, $bf_p] = branch_sql_and('branch_id');
            $stmt = $pdo->prepare("SELECT id, name_en, guardian_phone FROM students WHERE id IN ($in) AND status = 'Active'{$bf_sql}");
            $stmt->execute(array_merge($ids, $bf_p));
            $target_students = $stmt->fetchAll();

            $log_stmt = $pdo->prepare(
                "INSERT INTO sms_logs (student_id, phone, purpose, message, status, response, sent_by) VALUES (?, ?, 'absent', ?, ?, ?, ?)"
            );
            $sent_by = $_SESSION['admin_user'] ?? 'admin';
            $sent = 0; $failed = 0;

            foreach ($target_students as $stu) {
                if (empty($stu['guardian_phone'])) { $failed++; continue; }
                $name_parts = explode(' ', trim($stu['name_en']), 2);
                $message = sms_apply_template($template, [
                    'FIRST_NAME'  => $name_parts[0] ?? '',
                    'LAST_NAME'   => $name_parts[1] ?? '',
                    'SCHOOL_NAME' => $school,
                    'DATE'        => date('d/m/Y'),
                ]);
                $result = send_sms($pdo, $stu['guardian_phone'], $message);
                $log_stmt->execute([$stu['id'], $stu['guardian_phone'], $message, $result['success'] ? 'Sent' : 'Failed', $result['response'], $sent_by]);
                $result['success'] ? $sent++ : $failed++;
            }

            if ($sent > 0) {
                sec_log_activity($pdo, 'Attendance', 'Create', "Absent শিক্ষার্থীদের অভিভাবকদের SMS পাঠানো হয়েছে: {$sent} জন সফল" . ($failed ? ", {$failed} জন ব্যর্থ" : ''));
                $_SESSION['al_msg'] = "{$sent} জনকে SMS পাঠানো হয়েছে।" . ($failed ? " {$failed} জনকে পাঠানো যায়নি।" : '');
            } else {
                $_SESSION['al_err'] = "কোনো SMS পাঠানো যায়নি। ({$failed} জন ফেইল) — SMS গেটওয়ে কনফিগার করা আছে কিনা config/sms.php ফাইলে চেক করুন।";
            }
        }
    }
    $qs = [];
    foreach (['session_id', 'medium_id', 'shift_id', 'class_id', 'group_id', 'section_id', 'q'] as $k) {
        if (!empty($_GET[$k])) { $qs[$k] = $_GET[$k]; }
    }
    header('Location: index.php?page=attendance_absent_list' . ($qs ? '&' . http_build_query($qs) : ''));
    exit();
}

// -----------------------------------------------------------
// Cascading Filter Options: Session -> Medium -> Shift -> Class -> Group -> Section
// -----------------------------------------------------------
$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE status = 'Active' ORDER BY id DESC")->fetchAll();
$mediums  = $pdo->query("SELECT id, medium_name FROM academic_mediums WHERE status = 'Active' ORDER BY id ASC")->fetchAll();

$sh_w = ["status = 'Active'"]; $sh_p = [];
branch_apply_filter($sh_w, $sh_p, 'branch_id');
$sh_st = $pdo->prepare("SELECT id, medium_id, shift_name FROM academic_shifts WHERE " . implode(' AND ', $sh_w) . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();

$all_classes = $pdo->query("SELECT id, medium_id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$groups_all  = $pdo->query("SELECT id, class_id, group_name FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();

$sec_w = ["status = 'Active'"]; $sec_p = [];
branch_apply_filter($sec_w, $sec_p, 'branch_id');
$sec_st = $pdo->prepare("SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
$sec_st->execute($sec_p);
$sections_all = $sec_st->fetchAll();

$shift_class_map = [];
foreach ($sections_all as $sr) {
    $shift_class_map[(int) $sr['shift_id']][(int) $sr['class_id']] = true;
}

$f_session = (int) ($_GET['session_id'] ?? 0);
$f_medium  = (int) ($_GET['medium_id'] ?? 0);
$f_shift   = (int) ($_GET['shift_id'] ?? 0);
$f_class   = (int) ($_GET['class_id'] ?? 0);
$f_group   = (int) ($_GET['group_id'] ?? 0);
$f_section = (int) ($_GET['section_id'] ?? 0);
$f_q       = trim($_GET['q'] ?? '');

// Reset incompatible child filters
$filtered_shifts = array_values(array_filter($shifts, fn($s) => !$f_medium || (int) ($s['medium_id'] ?? 0) === $f_medium));
$filtered_classes = array_values(array_filter($all_classes, function ($c) use ($f_medium, $f_shift, $shift_class_map) {
    if ($f_medium > 0 && (int) ($c['medium_id'] ?? 0) !== $f_medium) return false;
    if ($f_shift > 0 && !empty($shift_class_map[$f_shift]) && empty($shift_class_map[$f_shift][(int) $c['id']])) return false;
    return true;
}));

$selected_class_has_group = false;
foreach ($all_classes as $c) {
    if ((int) $c['id'] === $f_class) {
        $selected_class_has_group = ((int) ($c['has_group'] ?? 0) === 1);
        break;
    }
}
if (!$selected_class_has_group) { $f_group = 0; }
$filtered_groups = ($f_class > 0 && $selected_class_has_group)
    ? array_values(array_filter($groups_all, fn($g) => (int) $g['class_id'] === $f_class))
    : [];
$filtered_sections = array_values(array_filter($sections_all, function ($sec) use ($f_class, $f_shift) {
    if ($f_class > 0 && (int) $sec['class_id'] !== $f_class) return false;
    if ($f_shift > 0 && (int) ($sec['shift_id'] ?? 0) !== $f_shift) return false;
    return true;
}));

// -----------------------------------------------------------
// Data: আজকের Absent Active স্টুডেন্ট লিস্ট, প্রতি ক্লাসের কাউন্টসহ
// -----------------------------------------------------------
$today = date('Y-m-d');

$present_condition = "
    NOT EXISTS (
        SELECT 1 FROM device_attendance_logs dl
        WHERE dl.person_type = 'student' AND dl.punch_type = 'in' AND DATE(dl.punch_time) = ?
          AND (dl.person_uid = s.rfid_card_no OR dl.person_uid = s.student_id OR dl.person_uid = s.tracking_id OR dl.person_uid = s.device_serial)
    )
    AND NOT EXISTS (
        SELECT 1 FROM student_daily_attendance sda
        WHERE sda.student_id = s.id AND sda.attendance_date = ? AND sda.status = 'Present'
    )
";

// প্রতি ক্লাসের Absent কাউন্ট — strictly status = 'Active' (Pending/DEMO-P%/Inactive বাদ)
$class_counts = [];
try {
    $bf_where = ["s.status = 'Active'"];
    $bf_params = [];
    if ($f_session > 0) { $bf_where[] = 's.session_id = ?'; $bf_params[] = $f_session; }
    if ($f_shift > 0)   { $bf_where[] = 's.shift_id = ?';   $bf_params[] = $f_shift; }
    branch_apply_filter($bf_where, $bf_params, 's.branch_id');
    $join_extra = ' AND ' . implode(' AND ', $bf_where);

    $ac_w = ["ac.status = 'Active'"]; $ac_p = [];
    if ($f_medium > 0) { $ac_w[] = 'ac.medium_id = ?'; $ac_p[] = $f_medium; }

    $sql_counts = "SELECT ac.id, ac.class_name, COUNT(s.id) AS absent_count
        FROM academic_classes ac
        LEFT JOIN students s ON s.class_id = ac.id AND s.is_current = 1 AND $present_condition$join_extra
        WHERE " . implode(' AND ', $ac_w) . "
        GROUP BY ac.id, ac.class_name
        ORDER BY ac.rank ASC, ac.class_name ASC";
    $stmt = $pdo->prepare($sql_counts);
    $stmt->execute(array_merge([$today, $today], $bf_params, $ac_p));
    $class_counts = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('attendance_absent_list class_counts failed: ' . $e->getMessage());
}

$grand_total = array_sum(array_column($class_counts, 'absent_count'));

if ($f_class <= 0 && $class_counts) { $f_class = (int) $class_counts[0]['id']; }

$absent_students = [];
if ($f_class > 0) {
    try {
        $sql = "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.photo_path, s.guardian_phone,
                       ash.shift_name, asec.section_name, agrp.group_name
                FROM students s
                LEFT JOIN academic_classes ac ON ac.id = s.class_id
                LEFT JOIN academic_shifts ash ON ash.id = s.shift_id
                LEFT JOIN academic_sections asec ON asec.id = s.section_id
                LEFT JOIN academic_groups agrp ON agrp.id = s.group_id
                WHERE s.class_id = ? AND s.is_current = 1 AND s.status = 'Active' AND $present_condition";
        $params = [$f_class, $today, $today];
        $al_bf_where = []; $al_bf_params = [];
        branch_apply_filter($al_bf_where, $al_bf_params, 's.branch_id');
        if ($al_bf_where) { $sql .= ' AND ' . implode(' AND ', $al_bf_where); $params = array_merge($params, $al_bf_params); }
        if ($f_session > 0) { $sql .= " AND s.session_id = ?"; $params[] = $f_session; }
        if ($f_medium > 0)  { $sql .= " AND ac.medium_id = ?"; $params[] = $f_medium; }
        if ($f_shift > 0)   { $sql .= " AND s.shift_id = ?";   $params[] = $f_shift; }
        if ($f_group > 0)   { $sql .= " AND s.group_id = ?";   $params[] = $f_group; }
        if ($f_section > 0) { $sql .= " AND s.section_id = ?"; $params[] = $f_section; }
        if ($f_q !== '') {
            $sql .= " AND (s.name_en LIKE ? OR s.roll_no LIKE ? OR s.student_id LIKE ?)";
            $like = '%' . $f_q . '%';
            $params[] = $like; $params[] = $like; $params[] = $like;
        }
        $sql .= " ORDER BY (s.roll_no + 0) ASC, s.roll_no ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $absent_students = $stmt->fetchAll();
    } catch (PDOException $e) {
        error_log('attendance_absent_list students failed: ' . $e->getMessage());
    }
}

$display_date = date('F j, Y', strtotime($today));
$sel_class_name = '';
foreach ($class_counts as $cc) {
    if ((int) $cc['id'] === $f_class) { $sel_class_name = (string) $cc['class_name']; break; }
}

$base_qs = array_filter([
    'page' => 'attendance_absent_list',
    'session_id' => $f_session ?: null,
    'medium_id' => $f_medium ?: null,
    'shift_id' => $f_shift ?: null,
    'group_id' => $f_group ?: null,
    'section_id' => $f_section ?: null,
    'q' => $f_q !== '' ? $f_q : null,
]);
?>
<?php echo tprint_page_css('portrait', 11); ?>
<style>
    .absent-class-item {
        display: flex; justify-content: space-between; align-items: center;
        padding: 12px 16px; border-left: 4px solid transparent; cursor: pointer;
        text-decoration: none; color: #334155; border-bottom: 1px solid #f1f5f9;
    }
    .absent-class-item:hover { background: #f8fafc; }
    .absent-class-item.active { border-left-color: #ef4444; background: #fef2f2; color: #0f172a; font-weight: 700; }
    .absent-count-badge {
        background: #ef4444; color: #fff; font-size: 11.5px; font-weight: 700;
        border-radius: 20px; padding: 2px 9px; min-width: 26px; text-align: center;
    }
    .absent-count-badge.zero { background: #cbd5e1; color: #475569; }
    @media print {
        .absent-table-col { width: 100% !important; flex: 0 0 100% !important; max-width: 100% !important; }
        .absent-wrap { border: none !important; }
    }
</style>

<?php if ($al_msg): ?>
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-check-circle me-2"></i> <?php echo al_esc($al_msg); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>
<?php if ($al_err): ?>
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <i class="fa-solid fa-triangle-exclamation me-2"></i> <?php echo al_esc($al_err); ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="card-custom mb-3 no-print">
    <form method="GET" action="index.php" class="row g-2 align-items-end" id="alFilterForm">
        <input type="hidden" name="page" value="attendance_absent_list">
        <div class="col-sm-2">
            <label class="form-label small fw-bold mb-1">Session</label>
            <select name="session_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">-- All Session --</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>><?php echo al_esc($s['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-2">
            <label class="form-label small fw-bold mb-1">Medium</label>
            <select name="medium_id" id="alMedium" class="form-select form-select-sm" onchange="alResetAfter('medium'); this.form.submit()">
                <option value="">-- All Medium --</option>
                <?php foreach ($mediums as $m): ?>
                    <option value="<?php echo (int) $m['id']; ?>" <?php echo $f_medium === (int) $m['id'] ? 'selected' : ''; ?>><?php echo al_esc($m['medium_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-2">
            <label class="form-label small fw-bold mb-1">Shift</label>
            <select name="shift_id" id="alShift" class="form-select form-select-sm" onchange="alResetAfter('shift'); this.form.submit()">
                <option value="">-- All Shift --</option>
                <?php foreach ($filtered_shifts as $sh): ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo al_esc($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-2">
            <label class="form-label small fw-bold mb-1">Class</label>
            <select name="class_id" id="alClass" class="form-select form-select-sm" onchange="alResetAfter('class'); this.form.submit()">
                <option value="">-- Select Class --</option>
                <?php foreach ($filtered_classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo al_esc($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-2">
            <label class="form-label small fw-bold mb-1">Group</label>
            <select name="group_id" id="alGroup" class="form-select form-select-sm" <?php echo !$selected_class_has_group ? 'disabled' : ''; ?> onchange="this.form.submit()">
                <option value=""><?php echo $selected_class_has_group ? '-- All Group --' : 'N/A'; ?></option>
                <?php foreach ($filtered_groups as $g): ?>
                    <option value="<?php echo (int) $g['id']; ?>" <?php echo $f_group === (int) $g['id'] ? 'selected' : ''; ?>><?php echo al_esc($g['group_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-sm-2">
            <label class="form-label small fw-bold mb-1">Section</label>
            <select name="section_id" id="alSection" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">-- All Section --</option>
                <?php foreach ($filtered_sections as $sec): ?>
                    <option value="<?php echo (int) $sec['id']; ?>" <?php echo $f_section === (int) $sec['id'] ? 'selected' : ''; ?>><?php echo al_esc($sec['section_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>
<script>
function alResetAfter(lvl) {
    if (lvl === 'medium') { var sh = document.getElementById('alShift'); if (sh) sh.value = ''; }
    if (lvl === 'medium' || lvl === 'shift') { var cl = document.getElementById('alClass'); if (cl) cl.value = ''; }
    var gr = document.getElementById('alGroup'); if (gr) gr.value = '';
    var sc = document.getElementById('alSection'); if (sc) sc.value = '';
}
</script>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Absent Student List (' . $display_date . ')', 'Class: ' . ($sel_class_name ?: 'All') . ' | Absent: ' . count($absent_students)); ?>
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h6 class="fw-bold text-dark m-0 d-print-none">
            <i class="fa-solid fa-user-xmark text-danger"></i>
            Today Students Absent <span class="text-danger">(<?php echo al_esc($display_date); ?>)</span>
        </h6>
        <form method="GET" class="flex-grow-1 mx-3 no-print" style="max-width:400px;">
            <input type="hidden" name="page" value="attendance_absent_list">
            <input type="hidden" name="session_id" value="<?php echo (int) $f_session; ?>">
            <input type="hidden" name="medium_id" value="<?php echo (int) $f_medium; ?>">
            <input type="hidden" name="shift_id" value="<?php echo (int) $f_shift; ?>">
            <input type="hidden" name="class_id" value="<?php echo (int) $f_class; ?>">
            <input type="hidden" name="group_id" value="<?php echo (int) $f_group; ?>">
            <input type="hidden" name="section_id" value="<?php echo (int) $f_section; ?>">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search by ID, Roll or Name" value="<?php echo al_esc($f_q); ?>">
        </form>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="fw-bold text-danger fs-6">Total : <?php echo (int) $grand_total; ?></div>
            <?php echo tprint_controls(['orient' => 'portrait', 'wrap' => false]); ?>
        </div>
    </div>

    <div class="row g-0 border rounded overflow-hidden absent-wrap">
        <div class="col-md-3 border-end no-print" style="background:#fff;">
            <?php if ($class_counts): foreach ($class_counts as $c):
                $link_qs = $base_qs;
                $link_qs['class_id'] = (int) $c['id'];
                unset($link_qs['group_id'], $link_qs['section_id']);
            ?>
                <a href="index.php?<?php echo al_esc(http_build_query($link_qs)); ?>"
                   class="absent-class-item <?php echo (int) $c['id'] === $f_class ? 'active' : ''; ?>">
                    <span><?php echo al_esc($c['class_name']); ?> <span class="text-muted small">(Combined)</span></span>
                    <span class="absent-count-badge <?php echo (int) $c['absent_count'] === 0 ? 'zero' : ''; ?>"><?php echo (int) $c['absent_count']; ?></span>
                </a>
            <?php endforeach; else: ?>
                <div class="p-3 text-muted small">কোনো ক্লাস পাওয়া যায়নি</div>
            <?php endif; ?>
        </div>

        <div class="col-md-9 absent-table-col">
            <form method="POST" action="index.php?<?php echo al_esc(http_build_query($base_qs + ['class_id' => $f_class])); ?>" id="smsForm">
                <?php echo csrf_field(); ?>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle m-0" style="font-size: 13.5px;">
                        <thead class="table-light">
                            <tr>
                                <th class="no-print" style="width:40px;"><input type="checkbox" id="checkAll" onclick="toggleAllChecks(this)"></th>
                                <th>ID</th>
                                <th style="width:70px;">Roll</th>
                                <th>Shift</th>
                                <th>Section</th>
                                <th>Name</th>
                                <th class="d-none d-print-table-cell">Guardian Phone</th>
                                <th class="no-print" style="width:150px;">
                                    <?php if ($al_can_sms): ?>
                                    <button type="submit" name="send_sms" class="btn btn-success btn-sm fw-bold w-100" onclick="return checkAllBeforeSubmit()">
                                        <i class="fa-solid fa-paper-plane"></i> Send SMS(All)
                                    </button>
                                    <?php endif; ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($absent_students): foreach ($absent_students as $st): ?>
                                <tr>
                                    <td class="no-print"><input type="checkbox" name="student_ids[]" value="<?php echo (int) $st['id']; ?>" class="row-check" <?php echo empty($st['guardian_phone']) ? 'disabled' : ''; ?>></td>
                                    <td><?php echo al_esc($st['student_id']); ?></td>
                                    <td><?php echo al_esc($st['roll_no']); ?></td>
                                    <td><?php echo al_esc($st['shift_name'] ?: '-'); ?></td>
                                    <td><?php echo al_esc($st['section_name'] ?: '-'); ?></td>
                                    <td>
                                        <img src="<?php echo $st['photo_path'] ? '../' . al_esc($st['photo_path']) : 'data:image/svg+xml;charset=UTF-8,%3Csvg xmlns=%27http://www.w3.org/2000/svg%27 width=%2728%27 height=%2728%27%3E%3Crect width=%2728%27 height=%2728%27 fill=%27%23e2e8f0%27/%3E%3C/svg%3E'; ?>" style="width:28px;height:28px;border-radius:50%;object-fit:cover;margin-right:8px;border:1px solid #e2e8f0;">
                                        <?php echo al_esc($st['name_en']); ?>
                                    </td>
                                    <td class="d-none d-print-table-cell"><?php echo al_esc($st['guardian_phone'] ?: '-'); ?></td>
                                    <td class="no-print">
                                        <?php if ($al_can_sms): ?>
                                        <button type="submit" name="send_sms" class="btn btn-primary btn-sm w-100 fw-bold"
                                            onclick="return selectOnly(this, <?php echo (int) $st['id']; ?>)"
                                            <?php echo empty($st['guardian_phone']) ? 'disabled title="Guardian মোবাইল নেই"' : ''; ?>>
                                            Send SMS
                                        </button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="8" class="text-center text-muted py-4">
                                    <i class="fa-solid fa-circle-check text-success"></i> আজকে এই ক্লাসে কোনো শিক্ষার্থী Absent নেই
                                </td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleAllChecks(master) {
    document.querySelectorAll('.row-check').forEach(function (c) { c.checked = master.checked; });
}
function checkAllBeforeSubmit() {
    var checks = document.querySelectorAll('.row-check:not(:disabled)');
    if (!checks.length) { alert('পাঠানোর মতো কোনো শিক্ষার্থী নেই।'); return false; }
    checks.forEach(function (c) { c.checked = true; });
    return confirm(checks.length + ' জন অভিভাবককে SMS পাঠাতে চান?');
}
function selectOnly(btn, id) {
    document.querySelectorAll('.row-check').forEach(function (c) { c.checked = (parseInt(c.value) === id); });
    return confirm('এই শিক্ষার্থীর অভিভাবককে SMS পাঠাতে চান?');
}
</script>
