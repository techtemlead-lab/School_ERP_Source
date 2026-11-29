<?php
// admin/attendance_rfid_kiosk.php - Attendance Module > Student Attendance > RFID / Card Live Kiosk
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('attendance')) {
    echo '<div class="alert alert-warning">Attendance মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'attendance_rfid_kiosk');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'attendance_rfid_kiosk')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$kiosk_can_add  = function_exists('perm_can_add') ? perm_can_add($pdo, 'attendance_rfid_kiosk') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'attendance_rfid_kiosk', 'add'));
$kiosk_can_edit = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'attendance_rfid_kiosk') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'attendance_rfid_kiosk', 'edit'));

// Self-heal required tables & columns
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
foreach (['check_in_time' => 'DATETIME NULL', 'check_out_time' => 'DATETIME NULL'] as $col => $def) {
    try {
        if (!$pdo->query("SHOW COLUMNS FROM student_daily_attendance LIKE " . $pdo->quote($col))->fetch()) {
            $pdo->exec("ALTER TABLE student_daily_attendance ADD COLUMN `$col` $def");
        }
    } catch (Throwable $e) {
    }
}

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS employee_daily_attendance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        employee_id INT NOT NULL,
        attendance_date DATE NOT NULL,
        check_in_time DATETIME NULL,
        check_out_time DATETIME NULL,
        status ENUM('Present','Absent') NOT NULL DEFAULT 'Present',
        marked_by VARCHAR(100) NULL,
        source VARCHAR(30) NOT NULL DEFAULT 'device',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_employee_date (employee_id, attendance_date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
foreach (['check_in_time' => 'DATETIME NULL', 'check_out_time' => 'DATETIME NULL', 'source' => "VARCHAR(30) NOT NULL DEFAULT 'device'"] as $col => $def) {
    try {
        if (!$pdo->query("SHOW COLUMNS FROM employee_daily_attendance LIKE " . $pdo->quote($col))->fetch()) {
            $pdo->exec("ALTER TABLE employee_daily_attendance ADD COLUMN `$col` $def");
        }
    } catch (Throwable $e) {
    }
}

foreach (['students', 'employees'] as $tbl) {
    try {
        if (!$pdo->query("SHOW COLUMNS FROM `$tbl` LIKE 'rfid_card_no'")->fetch()) {
            $pdo->exec("ALTER TABLE `$tbl` ADD COLUMN rfid_card_no VARCHAR(60) NULL");
        }
    } catch (Throwable $e) {
    }
}

if (!function_exists('kiosk_esc')) {
    function kiosk_esc($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function kiosk_send_guardian_sms(PDO $pdo, array $stu, string $action, string $punchTime): bool
{
    try {
        if (empty($stu['guardian_phone']) || (isset($stu['attendance_sms']) && (int) $stu['attendance_sms'] === 0)) {
            return false;
        }
        require_once __DIR__ . '/../config/sms.php';
        sms_ensure_schema($pdo);
        $sms_row = $pdo->query("SELECT * FROM sms_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
        $gw_enabled = !empty($sms_row['api_enabled']);
        if (!$gw_enabled) {
            return false;
        }
        $tpl_key = ($action === 'CHECK-OUT') ? 'punch_out' : 'punch_in';
        $toggle_on = !empty($sms_row['attendance_sms_enabled'])
            || !empty($sms_row['sms_attendance'])
            || ($action === 'CHECK-OUT' ? !empty($sms_row['sms_punch_out']) : !empty($sms_row['sms_punch_in']));
        if (!$toggle_on) {
            return false;
        }
        $school_name = (string) ($pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetchColumn() ?: 'School ERP');
        $parts = explode(' ', trim((string) ($stu['name_en'] ?? '')), 2);
        $msg = function_exists('sms_template_render')
            ? sms_template_render($pdo, $tpl_key, [
                'FIRST_NAME'  => $parts[0] ?? '',
                'LAST_NAME'   => $parts[1] ?? '',
                'SCHOOL_NAME' => $school_name,
                'TIME'        => date('h:i A', strtotime($punchTime)),
            ])
            : ($stu['name_en'] . ' ' . ($action === 'CHECK-OUT' ? 'checked out' : 'checked in') . ' at ' . date('h:i A', strtotime($punchTime)) . ' - ' . $school_name);
        $res = send_sms($pdo, (string) $stu['guardian_phone'], $msg);
        return !empty($res['success']);
    } catch (Throwable $e) {
        error_log('[kiosk-sms] ' . $e->getMessage());
        return false;
    }
}

// AJAX Punch Handler (?ajax=1 POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        echo json_encode(['status' => 'error', 'message' => 'Session expired. Please reload the page.']);
        exit();
    }

    $code = trim((string) ($_POST['rfid_code'] ?? ''));
    $want_sms = !empty($_POST['send_sms']);
    if ($code === '') {
        echo json_encode(['status' => 'not_found', 'message' => 'Please scan or enter a Card / ID number.']);
        exit();
    }

    $today = date('Y-m-d');
    $now   = date('Y-m-d H:i:s');
    $marked_by = $_SESSION['admin_user'] ?? 'Kiosk';

    // 1. Lookup student (branch-scoped)
    $sw = ["s.status = 'Active'", "s.is_current = 1", "(s.rfid_card_no = ? OR s.student_id = ?)"];
    $sp = [$code, $code];
    branch_apply_filter($sw, $sp, 's.branch_id');
    $stu_st = $pdo->prepare(
        "SELECT s.id, s.student_id, s.name_en, s.roll_no, s.class_id, s.section_id, s.shift_id,
                s.photo_path, s.guardian_phone, s.attendance_sms,
                ac.class_name, asec.section_name
         FROM students s
         LEFT JOIN academic_classes ac ON ac.id = s.class_id
         LEFT JOIN academic_sections asec ON asec.id = s.section_id
         WHERE " . implode(' AND ', $sw) . "
         ORDER BY s.id DESC LIMIT 1"
    );
    $stu_st->execute($sp);
    $stu = $stu_st->fetch(PDO::FETCH_ASSOC);

    if ($stu) {
        $chk = $pdo->prepare("SELECT id, check_in_time, check_out_time FROM student_daily_attendance WHERE student_id = ? AND attendance_date = ? LIMIT 1");
        $chk->execute([(int) $stu['id'], $today]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            if (!$kiosk_can_add) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not have permission to mark check-in.']);
                exit();
            }
            $pdo->prepare(
                "INSERT INTO student_daily_attendance (student_id, class_id, section_id, shift_id, attendance_date, status, marked_by, check_in_time)
                 VALUES (?, ?, ?, ?, ?, 'Present', ?, ?)"
            )->execute([
                (int) $stu['id'],
                $stu['class_id'] ?: null,
                $stu['section_id'] ?: null,
                $stu['shift_id'] ?: null,
                $today,
                $marked_by,
                $now,
            ]);
            $action = 'CHECK-IN';
        } elseif (empty($existing['check_in_time'])) {
            if (!$kiosk_can_edit && !$kiosk_can_add) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not have permission to mark check-in.']);
                exit();
            }
            $pdo->prepare(
                "UPDATE student_daily_attendance SET status = 'Present', check_in_time = ?, marked_by = ? WHERE id = ?"
            )->execute([$now, $marked_by, (int) $existing['id']]);
            $action = 'CHECK-IN';
        } else {
            if (!$kiosk_can_edit) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not have permission to mark check-out.']);
                exit();
            }
            $pdo->prepare(
                "UPDATE student_daily_attendance SET status = 'Present', check_out_time = ?, marked_by = ? WHERE id = ?"
            )->execute([$now, $marked_by, (int) $existing['id']]);
            $action = 'CHECK-OUT';
        }

        $sms_sent = false;
        if ($want_sms) {
            $sms_sent = kiosk_send_guardian_sms($pdo, $stu, $action, $now);
        }

        $cls_lbl = trim(($stu['class_name'] ?? '') . (!empty($stu['section_name']) ? ' - ' . $stu['section_name'] : ''));
        if ($cls_lbl === '') {
            $cls_lbl = 'Student';
        }

        echo json_encode([
            'status'         => 'ok',
            'person_type'    => 'student',
            'name'           => $stu['name_en'],
            'code'           => $stu['student_id'],
            'class_or_desig' => $cls_lbl,
            'photo'          => !empty($stu['photo_path']) ? '../' . ltrim((string) $stu['photo_path'], '/') : '',
            'action'         => $action,
            'time'           => date('h:i:s A', strtotime($now)),
            'sms_sent'       => $sms_sent,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    }

    // 2. Lookup employee (branch-scoped)
    $ew = ["e.status = 'Active'", "e.is_current = 1", "(e.rfid_card_no = ? OR e.employee_id = ?)"];
    $ep = [$code, $code];
    branch_apply_filter($ew, $ep, 'e.branch_id');
    $emp_st = $pdo->prepare(
        "SELECT e.id, e.employee_id, e.name, e.type, e.photo_path, d.title AS designation_title
         FROM employees e
         LEFT JOIN designations d ON d.id = e.designation_id
         WHERE " . implode(' AND ', $ew) . "
         ORDER BY e.id DESC LIMIT 1"
    );
    $emp_st->execute($ep);
    $emp = $emp_st->fetch(PDO::FETCH_ASSOC);

    if ($emp) {
        $chk = $pdo->prepare("SELECT id, check_in_time, check_out_time FROM employee_daily_attendance WHERE employee_id = ? AND attendance_date = ? LIMIT 1");
        $chk->execute([(int) $emp['id'], $today]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            if (!$kiosk_can_add) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not have permission to mark check-in.']);
                exit();
            }
            $pdo->prepare(
                "INSERT INTO employee_daily_attendance (employee_id, attendance_date, check_in_time, status, marked_by, source)
                 VALUES (?, ?, ?, 'Present', ?, 'kiosk')"
            )->execute([(int) $emp['id'], $today, $now, $marked_by]);
            $action = 'CHECK-IN';
        } elseif (empty($existing['check_in_time'])) {
            if (!$kiosk_can_edit && !$kiosk_can_add) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not have permission to mark check-in.']);
                exit();
            }
            $pdo->prepare(
                "UPDATE employee_daily_attendance SET status = 'Present', check_in_time = ?, marked_by = ?, source = 'kiosk' WHERE id = ?"
            )->execute([$now, $marked_by, (int) $existing['id']]);
            $action = 'CHECK-IN';
        } else {
            if (!$kiosk_can_edit) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You do not have permission to mark check-out.']);
                exit();
            }
            $pdo->prepare(
                "UPDATE employee_daily_attendance SET status = 'Present', check_out_time = ?, marked_by = ?, source = 'kiosk' WHERE id = ?"
            )->execute([$now, $marked_by, (int) $existing['id']]);
            $action = 'CHECK-OUT';
        }

        $desig_lbl = trim((string) ($emp['designation_title'] ?: $emp['type'] ?: 'Staff'));
        echo json_encode([
            'status'         => 'ok',
            'person_type'    => 'employee',
            'name'           => $emp['name'],
            'code'           => $emp['employee_id'],
            'class_or_desig' => $desig_lbl,
            'photo'          => !empty($emp['photo_path']) ? '../' . ltrim((string) $emp['photo_path'], '/') : '',
            'action'         => $action,
            'time'           => date('h:i:s A', strtotime($now)),
            'sms_sent'       => false,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    }

    echo json_encode([
        'status'  => 'not_found',
        'message' => 'No active student or employee matched card/ID: ' . $code,
    ], JSON_UNESCAPED_UNICODE);
    exit();
}

// Initial Recent Punches (Today, branch-scoped)
$recent_punches = [];
try {
    $today = date('Y-m-d');
    $r_sw = ["sda.attendance_date = ?", "sda.status = 'Present'"];
    $r_sp = [$today];
    branch_apply_filter($r_sw, $r_sp, 's.branch_id');
    $st_rec = $pdo->prepare(
        "SELECT 'student' AS person_type, s.name_en AS name, s.student_id AS code,
                CONCAT(COALESCE(ac.class_name, ''), IF(asec.section_name IS NOT NULL AND asec.section_name != '', CONCAT(' - ', asec.section_name), '')) AS info,
                s.photo_path, sda.check_in_time, sda.check_out_time,
                COALESCE(sda.check_out_time, sda.check_in_time, sda.updated_at) AS event_time
         FROM student_daily_attendance sda
         JOIN students s ON s.id = sda.student_id
         LEFT JOIN academic_classes ac ON ac.id = s.class_id
         LEFT JOIN academic_sections asec ON asec.id = s.section_id
         WHERE " . implode(' AND ', $r_sw) . "
         ORDER BY event_time DESC LIMIT 12"
    );
    $st_rec->execute($r_sp);
    $stu_punches = $st_rec->fetchAll(PDO::FETCH_ASSOC);

    $r_ew = ["eda.attendance_date = ?", "eda.status = 'Present'"];
    $r_ep = [$today];
    branch_apply_filter($r_ew, $r_ep, 'e.branch_id');
    $emp_rec = $pdo->prepare(
        "SELECT 'employee' AS person_type, e.name AS name, e.employee_id AS code,
                COALESCE(d.title, e.type, 'Staff') AS info,
                e.photo_path, eda.check_in_time, eda.check_out_time,
                COALESCE(eda.check_out_time, eda.check_in_time, eda.updated_at) AS event_time
         FROM employee_daily_attendance eda
         JOIN employees e ON e.id = eda.employee_id
         LEFT JOIN designations d ON d.id = e.designation_id
         WHERE " . implode(' AND ', $r_ew) . "
         ORDER BY event_time DESC LIMIT 8"
    );
    $emp_rec->execute($r_ep);
    $emp_punches = $emp_rec->fetchAll(PDO::FETCH_ASSOC);

    $recent_punches = array_merge($stu_punches, $emp_punches);
    usort($recent_punches, fn($a, $b) => strcmp((string) ($b['event_time'] ?? ''), (string) ($a['event_time'] ?? '')));
    $recent_punches = array_slice($recent_punches, 0, 15);
} catch (Throwable $e) {
    $recent_punches = [];
}

$sms_ready = false;
try {
    $sr = $pdo->query("SELECT * FROM sms_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: [];
    $sms_ready = !empty($sr['api_enabled']) && (!empty($sr['attendance_sms_enabled']) || !empty($sr['sms_attendance']) || !empty($sr['sms_punch_in']) || !empty($sr['sms_punch_out']));
} catch (Throwable $e) {
}
?>
<style>
    .kiosk-terminal {
        background: linear-gradient(135deg, #0f172a 0%, #134e4a 100%);
        color: #f8fafc;
        border-radius: 14px;
        padding: 24px;
        box-shadow: 0 12px 30px rgba(15, 23, 42, 0.18);
    }
    .kiosk-clock {
        font-family: 'Consolas', 'Courier New', monospace;
        font-size: 1.5rem;
        font-weight: 700;
        color: #5eead4;
    }
    .kiosk-scan-input {
        font-size: 1.25rem;
        font-weight: 700;
        letter-spacing: 0.5px;
        padding: 14px 16px;
        border: 2px solid #2dd4bf;
        border-radius: 10px;
        background: #0f172a;
        color: #ffffff;
    }
    .kiosk-scan-input:focus {
        background: #090d16;
        color: #ffffff;
        border-color: #5eead4;
        box-shadow: 0 0 0 0.25rem rgba(45, 212, 191, 0.25);
    }
    .kiosk-scan-input::placeholder { color: #94a3b8; font-weight: 500; }
    .kiosk-preview-card {
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.15);
        border-radius: 12px;
        padding: 20px;
        min-height: 170px;
        display: flex;
        align-items: center;
        gap: 18px;
    }
    .kiosk-avatar {
        width: 92px; height: 92px; border-radius: 12px; object-fit: cover;
        background: #1e293b; border: 2px solid #2dd4bf; flex-shrink: 0;
        display: flex; align-items: center; justify-content: center; font-size: 36px; color: #94a3b8;
    }
</style>

<div class="row g-3">
    <div class="col-lg-7">
        <div class="kiosk-terminal mb-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <span class="badge bg-info text-dark fw-bold mb-1"><i class="fa-solid fa-id-card-clip me-1"></i> Gate Terminal</span>
                    <h4 class="fw-bold mb-0 text-white">RFID / Smart Card Live Kiosk</h4>
                    <small class="text-white-50">Branch: <?php echo kiosk_esc(branch_current_name($pdo)); ?> &middot; <?php echo date('d M Y'); ?></small>
                </div>
                <div class="text-end">
                    <div class="kiosk-clock" id="kioskLiveClock"><?php echo date('h:i:s A'); ?></div>
                    <small class="text-white-50">Auto-Focus Ready</small>
                </div>
            </div>

            <form id="kioskScanForm" autocomplete="off" class="mb-3">
                <input type="hidden" name="csrf_token" id="kioskCsrf" value="<?php echo kiosk_esc(csrf_token()); ?>">
                <div class="input-group input-group-lg">
                    <input type="text" id="rfidCodeInput" name="rfid_code" class="form-control kiosk-scan-input"
                           placeholder="Tap RFID Card or Enter Student / Employee ID & press Enter..." autofocus autocomplete="off">
                    <button type="submit" class="btn btn-teal fw-bold px-4" style="background:#14b8a6;color:#0f172a;border:none;" <?php echo (!$kiosk_can_add && !$kiosk_can_edit) ? 'disabled' : ''; ?>>
                        <i class="fa-solid fa-barcode me-1"></i> Scan
                    </button>
                </div>
                <div class="d-flex justify-content-between align-items-center mt-2 flex-wrap gap-2">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" id="kioskSendSms" <?php echo $sms_ready ? 'checked' : ''; ?>>
                        <label class="form-check-label small text-white-50" for="kioskSendSms">
                            Send Guardian Attendance SMS <?php echo $sms_ready ? '<span class="badge bg-success ms-1">Configured</span>' : '<span class="badge bg-secondary ms-1">Gateway/Toggle Off</span>'; ?>
                        </label>
                    </div>
                    <span class="small text-white-50"><i class="fa-solid fa-circle-info me-1"></i> 1st tap = Check-In, 2nd+ tap = Check-Out</span>
                </div>
            </form>

            <div id="kioskStatusBanner" class="alert py-2 mb-3 d-none"></div>

            <div class="kiosk-preview-card" id="kioskPreviewCard">
                <div class="kiosk-avatar" id="kioskPreviewPhoto"><i class="fa-solid fa-address-card"></i></div>
                <div class="flex-grow-1">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div>
                            <div class="text-white-50 small text-uppercase" id="kioskPreviewType">Waiting for scan</div>
                            <h4 class="fw-bold mb-1 text-white" id="kioskPreviewName">Ready at Gate Terminal</h4>
                            <div class="text-info small" id="kioskPreviewMeta">Scan an RFID card or enter Student ID / Employee ID</div>
                        </div>
                        <span class="badge bg-secondary fs-6 px-3 py-2" id="kioskPreviewBadge">IDLE</span>
                    </div>
                    <div class="mt-2 small text-white-50" id="kioskPreviewTime"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card-custom h-100 mb-0">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-clock-rotate-left text-primary me-1"></i> Today's Recent Punches</h6>
                <span class="badge bg-light text-dark border" id="kioskPunchCount"><?php echo count($recent_punches); ?></span>
            </div>
            <div class="table-responsive" style="max-height:420px;overflow-y:auto;">
                <table class="table table-sm table-hover align-middle mb-0" style="font-size:12.5px;">
                    <thead class="table-light">
                        <tr>
                            <th>Person</th>
                            <th>Role / Class</th>
                            <th>Status</th>
                            <th>Time</th>
                        </tr>
                    </thead>
                    <tbody id="kioskRecentBody">
                        <?php if ($recent_punches): foreach ($recent_punches as $rp):
                            $is_out = !empty($rp['check_out_time']);
                            $badge_cls = $is_out ? 'bg-info text-dark' : 'bg-success';
                            $act_lbl = $is_out ? 'CHECK-OUT' : 'CHECK-IN';
                            $t_disp = $rp['event_time'] ? date('h:i:s A', strtotime($rp['event_time'])) : '—';
                        ?>
                        <tr>
                            <td>
                                <div class="fw-bold"><?php echo kiosk_esc($rp['name']); ?></div>
                                <small class="text-muted"><?php echo kiosk_esc($rp['code']); ?></small>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border"><?php echo kiosk_esc(ucfirst($rp['person_type'])); ?></span>
                                <div class="small text-muted"><?php echo kiosk_esc($rp['info']); ?></div>
                            </td>
                            <td><span class="badge <?php echo $badge_cls; ?>"><?php echo $act_lbl; ?></span></td>
                            <td class="text-nowrap"><?php echo kiosk_esc($t_disp); ?></td>
                        </tr>
                        <?php endforeach; else: ?>
                        <tr id="kioskEmptyRow"><td colspan="4" class="text-center text-muted py-4">No punches recorded yet today.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var input = document.getElementById('rfidCodeInput');
    var form = document.getElementById('kioskScanForm');
    var clockEl = document.getElementById('kioskLiveClock');
    var banner = document.getElementById('kioskStatusBanner');
    var tbody = document.getElementById('kioskRecentBody');
    var countBadge = document.getElementById('kioskPunchCount');

    function updateClock() {
        if (!clockEl) return;
        clockEl.textContent = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
    setInterval(updateClock, 1000);

    function focusInput() {
        if (input && document.activeElement !== input && document.activeElement.tagName !== 'INPUT') {
            input.focus();
        }
    }
    if (input) input.focus();

    function showBanner(type, text) {
        banner.className = 'alert py-2 mb-3 ' + (type === 'ok' ? 'alert-success' : 'alert-danger');
        banner.textContent = text;
        banner.classList.remove('d-none');
    }

    function escHtml(s) {
        var d = document.createElement('div');
        d.textContent = s || '';
        return d.innerHTML;
    }

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var code = (input.value || '').trim();
            if (!code) { input.focus(); return; }

            var body = new URLSearchParams();
            body.set('csrf_token', document.getElementById('kioskCsrf').value);
            body.set('rfid_code', code);
            if (document.getElementById('kioskSendSms').checked) {
                body.set('send_sms', '1');
            }

            input.value = '';
            input.focus();

            fetch('index.php?page=attendance_rfid_kiosk&ajax=1', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString()
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.status === 'ok') {
                    var isOut = data.action === 'CHECK-OUT';
                    showBanner('ok', data.action + ': ' + data.name + ' (' + data.code + ') at ' + data.time + (data.sms_sent ? ' · SMS Sent' : ''));
                    document.getElementById('kioskPreviewType').textContent = (data.person_type || '').toUpperCase();
                    document.getElementById('kioskPreviewName').textContent = data.name || '';
                    document.getElementById('kioskPreviewMeta').textContent = (data.code || '') + ' · ' + (data.class_or_desig || '');
                    document.getElementById('kioskPreviewTime').textContent = 'Recorded at ' + (data.time || '') + (data.sms_sent ? ' · Guardian SMS delivered' : '');

                    var badge = document.getElementById('kioskPreviewBadge');
                    badge.className = 'badge fs-6 px-3 py-2 ' + (isOut ? 'bg-info text-dark' : 'bg-success');
                    badge.textContent = data.action;

                    var photoBox = document.getElementById('kioskPreviewPhoto');
                    if (data.photo) {
                        photoBox.innerHTML = '<img src="' + escHtml(data.photo) + '" alt="" style="width:100%;height:100%;object-fit:cover;border-radius:10px;">';
                    } else {
                        photoBox.innerHTML = '<i class="fa-solid ' + (data.person_type === 'employee' ? 'fa-user-tie' : 'fa-user-graduate') + '"></i>';
                    }

                    var emptyRow = document.getElementById('kioskEmptyRow');
                    if (emptyRow) emptyRow.remove();

                    var tr = document.createElement('tr');
                    tr.innerHTML =
                        '<td><div class="fw-bold">' + escHtml(data.name) + '</div><small class="text-muted">' + escHtml(data.code) + '</small></td>' +
                        '<td><span class="badge bg-light text-dark border">' + escHtml((data.person_type || '').replace(/^./, function (c) { return c.toUpperCase(); })) + '</span><div class="small text-muted">' + escHtml(data.class_or_desig) + '</div></td>' +
                        '<td><span class="badge ' + (isOut ? 'bg-info text-dark' : 'bg-success') + '">' + escHtml(data.action) + '</span></td>' +
                        '<td class="text-nowrap">' + escHtml(data.time) + '</td>';
                    tbody.insertBefore(tr, tbody.firstChild);
                    while (tbody.rows.length > 15) { tbody.deleteRow(tbody.rows.length - 1); }
                    if (countBadge) countBadge.textContent = tbody.rows.length;
                } else {
                    showBanner('err', data.message || 'Card/ID not found.');
                    var badge = document.getElementById('kioskPreviewBadge');
                    badge.className = 'badge fs-6 px-3 py-2 bg-danger';
                    badge.textContent = 'NOT FOUND';
                }
            })
            .catch(function () {
                showBanner('err', 'Network or server error while recording scan.');
            });
        });
    }
    setTimeout(focusInput, 100);
})();
</script>
