<?php
// admin/promo_bulk_sms.php - Promotional Module > Bulk SMS (All Classes / Class-wise One-Click Broadcast)
// মেসেজ লিখে বা কপি-পেস্ট করে এক ক্লিকে স্কুলের সকল ক্লাসে অথবা নির্বাচিত এক/একাধিক ক্লাসে (ক্লাস-ওয়াইজ)
// এবং ঐচ্ছিকভাবে শিক্ষক-স্টাফ ও অতিরিক্ত নম্বরে দ্রুত বাল্ক SMS পাঠানোর সিস্টেম।

require_once __DIR__ . '/../config/school_policy.php';
if (
    !isset($pdo)
    || empty($_SESSION['admin_logged'])
    || !sp_module_enabled('promotional')
    || (!perm_page_allowed($pdo, 'promo_bulk_sms') && !perm_page_allowed($pdo, 'promo_send_sms'))
) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../config/sms.php';
require_once __DIR__ . '/../config/whatsapp.php';
sms_ensure_schema($pdo);
try {
    wa_ensure_schema($pdo);
} catch (Throwable $e) {
}

function pbs_e(mixed $v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * শিক্ষার্থীর প্রোফাইল থেকে প্রথম বৈধ মোবাইল নম্বরটি (Guardian -> Student -> Father -> Mother) রিটার্ন করে।
 */
function pbs_resolve_student_phone(array $row): string
{
    foreach (['guardian_phone', 'mobile', 'father_phone', 'mother_phone'] as $field) {
        $raw = trim((string) ($row[$field] ?? ''));
        if ($raw === '') {
            continue;
        }
        $norm = sms_normalize_bd_phone($raw);
        if ($norm !== '') {
            return $norm;
        }
    }
    return '';
}

$pbs_perm_key = perm_page_allowed($pdo, 'promo_bulk_sms') ? 'promo_bulk_sms' : 'promo_send_sms';
$pbs_can_send = perm_can_add($pdo, $pbs_perm_key) || perm_can_edit($pdo, $pbs_perm_key) || perm_can_add($pdo, 'promo_send_sms');

$pbs_msg = $_SESSION['pbs_msg'] ?? '';
$pbs_err = $_SESSION['pbs_err'] ?? '';
unset($_SESSION['pbs_msg'], $_SESSION['pbs_err']);

$pbs_gw = sms_get_gateway_settings($pdo);
$pbs_gw_ready = sms_integrations_disabled() || ($pbs_gw['enabled'] && $pbs_gw['url'] !== '');
$pbs_gw_issue = '';
if (!$pbs_gw_ready) {
    if (!$pbs_gw['enabled'] && $pbs_gw['url'] === '') {
        $pbs_gw_issue = 'SMS Gateway এখনো চালু (Enable) করা হয়নি এবং API URL বসানো হয়নি।';
    } elseif (!$pbs_gw['enabled']) {
        $pbs_gw_issue = 'SMS Settings পেজে SMS Gateway সচল (Enable) করা নেই।';
    } else {
        $pbs_gw_issue = 'SMS Settings পেজে SMS Gateway API URL বসানো হয়নি।';
    }
}

$inst_row = $pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$school_name = trim((string) ($inst_row['institute_name'] ?? ($GLOBALS['tenant']['school_name'] ?? 'School')));

// -------------------------------------------------------------------------
// POST Handler: Manual Live Gateway Balance & g_api Stats Refresh
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['refresh_gateway_stats'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['pbs_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $chk = sms_check_balance($pdo);
        if (!empty($chk['simulated'])) {
            $_SESSION['pbs_msg'] = 'DEMO মোড: সিমুলেটেড ব্যালেন্স দেখানো হচ্ছে।';
        } elseif (!empty($chk['success'])) {
            $_SESSION['pbs_msg'] = 'লাইভ গেটওয়ে স্ট্যাটাস আপডেট হয়েছে — ' . ($chk['response'] ?? '');
        } else {
            $_SESSION['pbs_err'] = 'লাইভ ব্যালেন্স রিফ্রেশ করা যায়নি — ' . ($chk['response'] ?? 'অজানা ত্রুটি');
        }
    }
    header('Location: index.php?page=promo_bulk_sms');
    exit();
}

// -------------------------------------------------------------------------
// POST Handler: Dismiss Saved Retry Payload
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_retry_payload'])) {
    if (csrf_verify($_POST['csrf_token'] ?? null)) {
        unset($_SESSION['pbs_retry_payload']);
    }
    header('Location: index.php?page=promo_bulk_sms');
    exit();
}

// -------------------------------------------------------------------------
// POST Handler: 1-Click Retry Failed Numbers (From Session OR Recent History Row)
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['retry_failed_session']) || isset($_POST['retry_failed_log_batch']))) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['pbs_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }
    if (!$pbs_can_send) {
        $_SESSION['pbs_err'] = 'আপনার বাল্ক SMS পাঠানোর অনুমতি নেই।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }
    if (!$pbs_gw_ready) {
        $_SESSION['pbs_err'] = 'SMS পাঠানো যায়নি: ' . $pbs_gw_issue;
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }

    $retryRecipients = [];
    $retryMessage    = '';

    if (isset($_POST['retry_failed_session'])) {
        $payload = $_SESSION['pbs_retry_payload'] ?? null;
        if (is_array($payload) && !empty($payload['phones']) && !empty($payload['message'])) {
            $retryMessage = trim((string) $payload['message']);
            foreach ((array) $payload['phones'] as $fp) {
                $norm = sms_normalize_bd_phone((string) $fp);
                if ($norm !== '') {
                    $retryRecipients[] = ['phone' => $norm, 'student_id' => null];
                }
            }
        }
    } else {
        $batchTime = trim((string) ($_POST['batch_time'] ?? ''));
        $batchMsg  = trim((string) ($_POST['batch_message'] ?? ''));
        if ($batchTime !== '' && $batchMsg !== '') {
            $retryMessage = $batchMsg;
            $stRetry = $pdo->prepare(
                "SELECT l.phone, MAX(l.student_id) AS student_id
                 FROM sms_logs l
                 WHERE l.purpose IN ('bulk_sms', 'promo')
                   AND l.status <> 'Sent'
                   AND DATE_FORMAT(l.created_at, '%Y-%m-%d %H:%i') = ?
                   AND l.message = ?
                   AND NOT EXISTS (
                       SELECT 1 FROM sms_logs s2
                       WHERE s2.purpose IN ('bulk_sms', 'promo')
                         AND s2.status = 'Sent'
                         AND s2.phone = l.phone
                         AND s2.message = l.message
                         AND DATE_FORMAT(s2.created_at, '%Y-%m-%d %H:%i') >= ?
                   )
                 GROUP BY l.phone"
            );
            $stRetry->execute([$batchTime, $batchMsg, $batchTime]);
            foreach ($stRetry->fetchAll(PDO::FETCH_ASSOC) as $rRow) {
                $norm = sms_normalize_bd_phone((string) ($rRow['phone'] ?? ''));
                if ($norm !== '') {
                    $retryRecipients[] = [
                        'phone'      => $norm,
                        'student_id' => !empty($rRow['student_id']) ? (int) $rRow['student_id'] : null,
                    ];
                }
            }
        }
    }

    if (empty($retryRecipients) || $retryMessage === '') {
        unset($_SESSION['pbs_retry_payload']);
        $_SESSION['pbs_err'] = 'পুনরায় পাঠানোর মতো কোনো ব্যর্থ নম্বর বাকি নেই (অথবা ইতোমধ্যে সফলভাবে পাঠানো হয়েছে)।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }

    $retryRes = send_sms_bulk($pdo, $retryRecipients, $retryMessage, [
        'deduplicate' => true,
        'purpose'     => 'bulk_sms',
    ]);

    $rSent   = (int) $retryRes['sent'];
    $rFailed = (int) $retryRes['failed'];

    if ($rSent > 0) {
        $_SESSION['pbs_msg'] = "সফলভাবে বাকি {$rSent} টি ব্যর্থ নম্বরে বাল্ক SMS পাঠানো সম্পন্ন হয়েছে!";
    }
    if ($rFailed > 0) {
        $rReason = !empty($retryRes['reasons']) ? implode(' | ', array_slice($retryRes['reasons'], 0, 3)) : 'গেটওয়ে সমস্যা';
        $_SESSION['pbs_err'] = ($rSent === 0 ? '0 টি নম্বরে SMS পাঠানো হয়েছে। ' : '')
            . "এখনো {$rFailed} টি নম্বরে পাঠানো ব্যর্থ হয়েছে — কারণ: {$rReason}";
        if (!empty($retryRes['failed_phones'])) {
            $_SESSION['pbs_retry_payload'] = [
                'phones'      => $retryRes['failed_phones'],
                'message'     => $retryMessage,
                'target_desc' => 'বাকি ব্যর্থ নম্বর',
                'saved_at'    => date('d M Y, h:i A'),
            ];
        }
    } else {
        unset($_SESSION['pbs_retry_payload']);
    }

    sec_log_activity($pdo, 'Promotional', 'Send', "Bulk SMS Retry: {$rSent} টি সফল" . ($rFailed > 0 ? ", {$rFailed} টি ব্যর্থ" : ''));
    header('Location: index.php?page=promo_bulk_sms');
    exit();
}

// -------------------------------------------------------------------------
// POST Handler: 1-Click Send Bulk SMS (All Classes / Class-wise / Optional Teachers & Extra Numbers)
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_bulk_sms'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['pbs_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }
    if (!$pbs_can_send) {
        $_SESSION['pbs_err'] = 'আপনার বাল্ক SMS পাঠানোর অনুমতি নেই।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }
    if (!$pbs_gw_ready) {
        $_SESSION['pbs_err'] = 'SMS পাঠানো যায়নি: ' . $pbs_gw_issue . ' আগে SMS Gateway Settings কনফিগার করুন।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }

    $target_mode      = trim((string) ($_POST['target_mode'] ?? 'all_classes'));
    if (!in_array($target_mode, ['all_classes', 'class_wise', 'only_extra'], true)) {
        $target_mode = 'all_classes';
    }
    $session_id       = (int) ($_POST['session_id'] ?? 0);
    $shift_id         = (int) ($_POST['shift_id'] ?? 0);
    $section_id       = (int) ($_POST['section_id'] ?? 0);
    $class_ids_raw    = $_POST['class_ids'] ?? [];
    $class_ids        = array_values(array_unique(array_filter(array_map('intval', is_array($class_ids_raw) ? $class_ids_raw : [$class_ids_raw]), static fn(int $id): bool => $id > 0)));
    $include_teachers = !empty($_POST['include_teachers']);
    $include_staffs   = !empty($_POST['include_staffs']);
    $deduplicate      = !empty($_POST['deduplicate']);
    $extra_numbers    = trim((string) ($_POST['extra_numbers'] ?? ''));
    $sms_body         = trim((string) ($_POST['sms_body'] ?? ''));

    // Replace {SCHOOL_NAME} tag if used
    if ($sms_body !== '' && str_contains($sms_body, '{SCHOOL_NAME}')) {
        $sms_body = str_replace('{SCHOOL_NAME}', $school_name, $sms_body);
    }

    if ($sms_body === '') {
        $_SESSION['pbs_err'] = 'অনুগ্রহ করে SMS মেসেজ বক্সে মেসেজ লিখুন বা কপি করে পেস্ট করুন।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }
    if (mb_strlen($sms_body) > 1071) {
        $_SESSION['pbs_err'] = 'মেসেজের দৈর্ঘ্য সর্বোচ্চ ১০৭১ অক্ষরের মধ্যে হতে হবে।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }
    if ($target_mode === 'class_wise' && empty($class_ids) && !$include_teachers && !$include_staffs && $extra_numbers === '') {
        $_SESSION['pbs_err'] = 'ক্লাস-ওয়াইজ পাঠানোর জন্য কমপক্ষে একটি ক্লাসে টিক (Check) দিন।';
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }

    $recipients = [];
    $missing_phone_students = 0;

    // 1. Collect Student Recipients (All Classes OR Selected Classes)
    if ($target_mode === 'all_classes' || ($target_mode === 'class_wise' && !empty($class_ids))) {
        $sw = ["students.status = 'Active'", "students.is_current = 1"];
        $sp = [];
        if ($session_id > 0) {
            $sw[] = 'students.session_id = ?';
            $sp[] = $session_id;
        }
        if ($target_mode === 'class_wise') {
            $ph = implode(',', array_fill(0, count($class_ids), '?'));
            $sw[] = "students.class_id IN ({$ph})";
            $sp = array_merge($sp, $class_ids);
            if ($shift_id > 0) {
                $sw[] = 'students.shift_id = ?';
                $sp[] = $shift_id;
            }
            if (count($class_ids) === 1 && $section_id > 0) {
                $sw[] = 'students.section_id = ?';
                $sp[] = $section_id;
            }
        }
        branch_apply_filter($sw, $sp, 'students.branch_id');

        // Safe column check for father_phone / mother_phone
        $stu_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
        $sel_cols = ['students.id', 'students.guardian_phone', 'students.mobile'];
        if (in_array('father_phone', $stu_cols, true)) { $sel_cols[] = 'students.father_phone'; }
        if (in_array('mother_phone', $stu_cols, true)) { $sel_cols[] = 'students.mother_phone'; }

        $stu_sql = "SELECT " . implode(', ', $sel_cols) . " FROM students WHERE " . implode(' AND ', $sw);
        $stu_st  = $pdo->prepare($stu_sql);
        $stu_st->execute($sp);
        foreach ($stu_st->fetchAll(PDO::FETCH_ASSOC) as $srow) {
            $norm = pbs_resolve_student_phone($srow);
            if ($norm === '') {
                $missing_phone_students++;
                continue;
            }
            $recipients[] = [
                'phone'      => $norm,
                'student_id' => (int) $srow['id'],
            ];
        }
    }

    // 2. Optional Active Teachers / Staffs
    if ($include_teachers || $include_staffs) {
        $ew = ["employees.status = 'Active'"];
        $ep = [];
        if ($include_teachers && !$include_staffs) {
            $ew[] = "employees.type = 'Teachers'";
        } elseif (!$include_teachers && $include_staffs) {
            $ew[] = "employees.type <> 'Teachers'";
        }
        branch_apply_filter($ew, $ep, 'employees.branch_id');
        $emp_st = $pdo->prepare("SELECT mobile FROM employees WHERE " . implode(' AND ', $ew));
        $emp_st->execute($ep);
        foreach ($emp_st->fetchAll(PDO::FETCH_COLUMN) as $emob) {
            $norm = sms_normalize_bd_phone((string) $emob);
            if ($norm !== '') {
                $recipients[] = ['phone' => $norm, 'student_id' => null];
            }
        }
    }

    // 3. Optional Extra Pasted Phone Numbers
    if ($extra_numbers !== '') {
        $rawParts = preg_split('/[\r\n,;|]+/', $extra_numbers, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($rawParts as $rp) {
            foreach (preg_split('/\s+/', trim($rp), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $tok) {
                $norm = sms_normalize_bd_phone($tok);
                if ($norm !== '') {
                    $recipients[] = ['phone' => $norm, 'student_id' => null];
                }
            }
        }
    }

    if (empty($recipients)) {
        $_SESSION['pbs_err'] = 'নির্বাচিত ক্লাস/ফিল্টারে কোনো বৈধ মোবাইল নম্বর পাওয়া যায়নি'
            . ($missing_phone_students > 0 ? " ({$missing_phone_students} জন শিক্ষার্থীর প্রোফাইলে মোবাইল নম্বর দেওয়া নেই)।" : '।');
        header('Location: index.php?page=promo_bulk_sms');
        exit();
    }

    $bulkRes = send_sms_bulk($pdo, $recipients, $sms_body, [
        'deduplicate' => $deduplicate,
        'purpose'     => 'bulk_sms',
    ]);

    $sent   = (int) $bulkRes['sent'];
    $failed = (int) $bulkRes['failed'];
    $dups   = (int) $bulkRes['duplicate_merged'];

    $target_desc = $target_mode === 'all_classes'
        ? 'সকল ক্লাস'
        : ($target_mode === 'class_wise' ? (count($class_ids) . 'টি নির্বাচিত ক্লাস') : 'কাস্টম নম্বর');

    if ($sent > 0) {
        $notes = [];
        if ($dups > 0) { $notes[] = "একই নম্বর ডুপ্লিকেট বাদ: {$dups} টি"; }
        if ($missing_phone_students > 0) { $notes[] = "নম্বর না থাকায় বাদ: {$missing_phone_students} জন"; }
        if (!empty($bulkRes['simulated'])) { $notes[] = 'DEMO Mode Simulated'; }
        $_SESSION['pbs_msg'] = "সফলভাবে {$target_desc}-এর মোট {$sent} টি মোবাইল নম্বরে বাল্ক SMS পাঠানো হয়েছে!"
            . ($notes ? ' (' . implode(' | ', $notes) . ')' : '');
    }

    if ($failed > 0) {
        $reasonStr = !empty($bulkRes['reasons']) ? implode(' | ', array_slice($bulkRes['reasons'], 0, 3)) : 'গেটওয়ে সমস্যা';
        $_SESSION['pbs_err'] = ($sent === 0 ? '0 টি নম্বরে SMS পাঠানো হয়েছে। ' : '')
            . "{$failed} টি নম্বরে বাল্ক SMS পাঠানো ব্যর্থ হয়েছে — কারণ: {$reasonStr}";
        if (!empty($bulkRes['failed_phones'])) {
            $_SESSION['pbs_retry_payload'] = [
                'phones'      => $bulkRes['failed_phones'],
                'message'     => $sms_body,
                'target_desc' => $target_desc,
                'saved_at'    => date('d M Y, h:i A'),
            ];
        }
    } else {
        unset($_SESSION['pbs_retry_payload']);
    }

    sec_log_activity($pdo, 'Promotional', 'Send', "Bulk SMS ({$target_desc}): {$sent} টি সফল" . ($failed > 0 ? ", {$failed} টি ব্যর্থ" : ''));
    header('Location: index.php?page=promo_bulk_sms');
    exit();
}

// -------------------------------------------------------------------------
// Auto-Sync Live Gateway Balance & g_api Stats (90s TTL so balance is never stale)
// -------------------------------------------------------------------------
$pbs_sync        = sms_sync_live_balance($pdo, false, 90);
$pbs_live        = $pbs_sync['stats'];
$cached_sms_bal  = (int) ($pbs_live['sms_balance'] ?? 0);
$cached_taka_bal = (float) ($pbs_live['sms_balance_taka'] ?? 0.0);
$pbs_sms_rate    = $pbs_live['sms_rate'] ?? null;
$pbs_sms_expiry  = trim((string) ($pbs_live['sms_expiry'] ?? ''));
$pbs_retry_box   = $_SESSION['pbs_retry_payload'] ?? null;

// -------------------------------------------------------------------------
// GET View Data: Sessions, Classes, Shifts, Sections & Live Student/Phone Matrix
// -------------------------------------------------------------------------
$sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections WHERE status = 'Active' ORDER BY section_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Load all current active students' lightweight phone & class/session/shift/section map for instant live counter in JS!
$stu_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
$sel_cols = ['students.id', 'students.session_id', 'students.class_id', 'students.shift_id', 'students.section_id', 'students.guardian_phone', 'students.mobile'];
if (in_array('father_phone', $stu_cols, true)) { $sel_cols[] = 'students.father_phone'; }
if (in_array('mother_phone', $stu_cols, true)) { $sel_cols[] = 'students.mother_phone'; }

$mw = ["students.status = 'Active'", "students.is_current = 1"];
$mp = [];
branch_apply_filter($mw, $mp, 'students.branch_id');
$mst = $pdo->prepare("SELECT " . implode(', ', $sel_cols) . " FROM students WHERE " . implode(' AND ', $mw));
$mst->execute($mp);
$raw_students = $mst->fetchAll(PDO::FETCH_ASSOC);

// Build compact JS dataset with normalized 11-digit BD phone numbers so admin can both see exact live counts
// AND copy all numbers of any class / selected classes / all classes in 1 click!
$js_students = [];
$js_class_names = [];
$class_summary = [];
foreach ($classes as $c) {
    $cid_k = (int) $c['id'];
    $js_class_names[$cid_k] = (string) $c['class_name'];
    $class_summary[$cid_k] = ['students' => 0, 'valid_phones' => 0, 'unique_map' => []];
}

foreach ($raw_students as $rs) {
    $cid  = (int) ($rs['class_id'] ?? 0);
    $norm = pbs_resolve_student_phone($rs);
    $local11 = $norm !== '' ? sms_phone_to_local11($norm) : '';
    $js_students[] = [
        's'  => (int) ($rs['session_id'] ?? 0),
        'c'  => $cid,
        'sh' => (int) ($rs['shift_id'] ?? 0),
        'sc' => (int) ($rs['section_id'] ?? 0),
        'p'  => $local11,
    ];
    if (isset($class_summary[$cid])) {
        $class_summary[$cid]['students']++;
        if ($local11 !== '') {
            $class_summary[$cid]['valid_phones']++;
            $class_summary[$cid]['unique_map'][$local11] = true;
        }
    }
}

// Load active Teachers & Staffs 11-digit phone numbers for live counter & 1-click copy
$ew = ["employees.status = 'Active'"];
$ep = [];
branch_apply_filter($ew, $ep, 'employees.branch_id');
$est = $pdo->prepare("SELECT type, mobile FROM employees WHERE " . implode(' AND ', $ew));
$est->execute($ep);
$js_teacher_phones = [];
$js_staff_phones   = [];
foreach ($est->fetchAll(PDO::FETCH_ASSOC) as $er) {
    $elocal = sms_phone_to_local11((string) ($er['mobile'] ?? ''));
    if ($elocal === '') { continue; }
    if (($er['type'] ?? '') === 'Teachers') {
        $js_teacher_phones[] = $elocal;
    } else {
        $js_staff_phones[] = $elocal;
    }
}

// Recent Bulk SMS Broadcast History (grouped from sms_logs)
$recent_broadcasts = [];
try {
    if ($pdo->query("SHOW TABLES LIKE 'sms_logs'")->fetch()) {
        $recent_broadcasts = $pdo->query(
            "SELECT DATE_FORMAT(created_at, '%Y-%m-%d %H:%i') AS batch_time,
                    message,
                    sent_by,
                    SUM(CASE WHEN status = 'Sent' THEN 1 ELSE 0 END) AS sent_cnt,
                    SUM(CASE WHEN status <> 'Sent' THEN 1 ELSE 0 END) AS fail_cnt
             FROM sms_logs
             WHERE purpose IN ('bulk_sms', 'promo')
             GROUP BY DATE_FORMAT(created_at, '%Y-%m-%d %H:%i'), message, sent_by
             ORDER BY MAX(id) DESC
             LIMIT 8"
        )->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
}
?>

<style>
    .pbs-mode-card {
        border: 2px solid #e2e8f0;
        border-radius: 10px;
        padding: 13px 15px;
        cursor: pointer;
        background: #ffffff;
        transition: all 0.16s ease;
        display: block;
        height: 100%;
    }
    .pbs-mode-card:hover {
        border-color: #93c5fd;
        background: #f8fafc;
    }
    .pbs-mode-radio:checked + .pbs-mode-card {
        border-color: #1d4ed8;
        background: #eff6ff;
        box-shadow: 0 3px 12px rgba(29, 78, 216, 0.1);
    }
    .pbs-class-tile {
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        padding: 9px 11px;
        cursor: pointer;
        background: #ffffff;
        transition: all 0.14s ease;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        user-select: none;
    }
    .pbs-class-tile:hover {
        border-color: #60a5fa;
        background: #f8fafc;
    }
    .pbs-class-chk:checked + .pbs-class-tile {
        border-color: #16a34a;
        background: #f0fdf4;
        box-shadow: 0 2px 8px rgba(22, 163, 74, 0.12);
    }
    .pbs-stat-pill {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 8px;
        padding: 8px 12px;
    }
    .pbs-copy-chip {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #1e293b;
        border-radius: 7px;
        padding: 4px 9px;
        font-size: 12px;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.14s ease;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }
    .pbs-copy-chip:hover {
        border-color: #2563eb;
        background: #eff6ff;
        color: #1d4ed8;
    }
    .pbs-copy-chip.copied {
        border-color: #16a34a;
        background: #dcfce7;
        color: #15803d;
    }
</style>

<!-- Top Header & Quick Mode Switch -->
<div class="card-custom mb-3 py-3 px-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-1 text-dark">
                <i class="fa-solid fa-paper-plane text-primary me-2"></i>এক ক্লিকে বাল্ক এসএমএস (Bulk SMS — All Classes &amp; Class-wise)
            </h5>
            <div class="small text-muted">
                যেকোনো নোটিশ বা মেসেজ লিখে অথবা কপি-পেস্ট করে এক ক্লিকে স্কুলের সকল ক্লাসে কিংবা নির্বাচিত ক্লাসসমূহে পাঠান।
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge <?php echo $cached_sms_bal > 50 ? 'bg-info-subtle text-dark border-info-subtle' : 'bg-danger-subtle text-danger border-danger-subtle'; ?> border px-3 py-2">
                <i class="fa-solid fa-wallet text-primary me-1"></i>
                লাইভ ব্যালেন্স: <b><?php echo number_format($cached_sms_bal); ?> SMS</b>
                (<?php echo number_format($cached_taka_bal, 2); ?> BDT)
            </span>
            <form method="POST" action="index.php?page=promo_bulk_sms" class="d-inline m-0">
                <?php echo csrf_field(); ?>
                <button type="submit" name="refresh_gateway_stats" class="btn btn-sm btn-outline-info text-dark fw-bold" title="গেটওয়ে থেকে এখনই লাইভ ব্যালেন্স, রেট ও মেয়াদ রিফ্রেশ করুন">
                    <i class="fa-solid fa-rotate me-1"></i> ব্যালেন্স রিফ্রেশ
                </button>
            </form>
            <a href="index.php?page=promo_send_sms" class="btn btn-sm btn-outline-secondary fw-bold">
                <i class="fa-solid fa-address-book me-1"></i> কাস্টম গ্রুপ / একক SMS
            </a>
            <a href="index.php?page=promo_sms_report" class="btn btn-sm btn-outline-primary fw-bold">
                <i class="fa-solid fa-list-check me-1"></i> SMS রিপোর্ট
            </a>
        </div>
    </div>

    <?php if (!empty($pbs_live['can_check_live']) || !empty($pbs_live['balance_checked_at'])): ?>
    <!-- Live GreenWeb / BDBulkSMS g_api.php Telemetry Strip -->
    <div class="row g-2 mt-2 pt-2 border-top" style="font-size:12.5px;">
        <div class="col-6 col-md-2">
            <div class="pbs-stat-pill py-1 px-2">
                <div class="text-muted" style="font-size:11px;">বর্তমান ব্যালেন্স</div>
                <div class="fw-bold text-primary"><?php echo number_format($cached_sms_bal); ?> SMS <span class="text-dark fw-normal">(<?php echo number_format($cached_taka_bal, 2); ?> ৳)</span></div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="pbs-stat-pill py-1 px-2">
                <div class="text-muted" style="font-size:11px;">প্রতি SMS রেট</div>
                <div class="fw-bold text-dark"><?php echo ($pbs_sms_rate !== null && $pbs_sms_rate > 0) ? (rtrim(rtrim(number_format((float) $pbs_sms_rate, 4, '.', ''), '0'), '.') . ' BDT') : '—'; ?></div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="pbs-stat-pill py-1 px-2">
                <div class="text-muted" style="font-size:11px;">SMS মেয়াদ (Expiry)</div>
                <div class="fw-bold text-danger"><?php echo $pbs_sms_expiry !== '' ? pbs_e($pbs_sms_expiry) : '—'; ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="pbs-stat-pill py-1 px-2">
                <div class="text-muted" style="font-size:11px;">চলতি মাসে পাঠানো (Token / মোট অ্যাকাউন্ট)</div>
                <div class="fw-bold text-success"><?php echo number_format((int) ($pbs_live['sms_token_monthly_sent'] ?? 0)); ?> / <?php echo number_format((int) ($pbs_live['sms_account_monthly_sent'] ?? 0)); ?> SMS</div>
            </div>
        </div>
        <div class="col-12 col-md-3">
            <div class="pbs-stat-pill py-1 px-2">
                <div class="text-muted" style="font-size:11px;">সর্বমোট পাঠানো (Token / মোট অ্যাকাউন্ট)</div>
                <div class="fw-bold text-dark"><?php echo number_format((int) ($pbs_live['sms_token_sent'] ?? 0)); ?> / <?php echo number_format((int) ($pbs_live['sms_account_total_sent'] ?? 0)); ?> SMS</div>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php if ($pbs_msg): ?>
    <div class="alert alert-success py-2"><i class="fa-solid fa-circle-check me-1"></i><?php echo pbs_e($pbs_msg); ?></div>
<?php endif; ?>
<?php if ($pbs_err): ?>
    <div class="alert alert-danger py-2"><i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo pbs_e($pbs_err); ?></div>
<?php endif; ?>

<?php if ($pbs_can_send && is_array($pbs_retry_box) && !empty($pbs_retry_box['phones']) && !empty($pbs_retry_box['message'])):
    $retryCnt = count($pbs_retry_box['phones']);
?>
<div class="alert alert-warning border-warning shadow-sm py-2 px-3 mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <div class="fw-bold text-dark">
                <i class="fa-solid fa-rotate-right text-danger me-1"></i>
                বাকি থাকা <?php echo (int) $retryCnt; ?> টি ব্যর্থ নম্বরে ১ ক্লিকে পুনরায় পাঠান (ডুপ্লিকেট যাবে না)
            </div>
            <div class="small text-muted">
                ব্যালেন্স শেষ হওয়ায় যেসব নম্বরে মেসেজ যায়নি সেগুলো সংরক্ষিত আছে। রিচার্জ করার পর ডানপাশের বাটনে ক্লিক করলে <b>আগের সফল নম্বরে দ্বিতীয়বার না পাঠিয়ে</b> শুধুমাত্র বাকি <?php echo (int) $retryCnt; ?> টি নম্বরে যাবে।
            </div>
        </div>
        <div class="d-flex gap-2">
            <form method="POST" action="index.php?page=promo_bulk_sms" class="m-0"
                  onsubmit="return confirm('শুধুমাত্র ব্যর্থ হওয়া <?php echo (int) $retryCnt; ?> টি নম্বরে একই মেসেজ পাঠানো হবে। আপনি কি নিশ্চিত?');">
                <?php echo csrf_field(); ?>
                <button type="submit" name="retry_failed_session" class="btn btn-sm btn-danger fw-bold">
                    <i class="fa-solid fa-paper-plane me-1"></i> বাকি <?php echo (int) $retryCnt; ?> টি নম্বরে এখনই পাঠান
                </button>
            </form>
            <form method="POST" action="index.php?page=promo_bulk_sms" class="m-0">
                <?php echo csrf_field(); ?>
                <button type="submit" name="dismiss_retry_payload" class="btn btn-sm btn-outline-secondary">বাতিল</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?php if (!$pbs_gw_ready): ?>
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2 py-2 mb-3">
        <div>
            <i class="fa-solid fa-triangle-exclamation me-1"></i>
            <strong>SMS Gateway কনফিগার করা নেই:</strong> <?php echo pbs_e($pbs_gw_issue); ?>
        </div>
        <a href="index.php?page=sms_settings&tab=api" class="btn btn-sm btn-primary fw-bold">
            <i class="fa-solid fa-gear me-1"></i> SMS Gateway Settings
        </a>
    </div>
<?php endif; ?>

<form method="POST" action="index.php?page=promo_bulk_sms" id="pbsBulkForm">
    <?php echo csrf_field(); ?>

    <div class="row g-3">
        <!-- LEFT COLUMN: Target Selection (All Classes vs Class-wise) -->
        <div class="col-lg-7">
            <div class="card-custom h-100 mb-0">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 pb-2 border-bottom">
                    <h6 class="fw-bold mb-0 text-primary">
                        <i class="fa-solid fa-users-viewfinder me-1"></i> ধাপ ১: কাদের কাছে পাঠাবেন নির্বাচন করুন
                    </h6>
                    <div class="d-flex align-items-center gap-2">
                        <label class="small fw-bold text-muted mb-0">সেশন:</label>
                        <select name="session_id" id="pbsSessionSelect" class="form-select form-select-sm" style="width:auto;min-width:190px;">
                            <option value="0">সকল বর্তমান সেশন (All Current)</option>
                            <?php foreach ($sessions as $ses): ?>
                                <option value="<?php echo (int) $ses['id']; ?>">
                                    Session <?php echo pbs_e($ses['session_name']); ?><?php echo !empty($ses['is_current_session']) ? ' (Current)' : ''; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Target Mode Radio Cards -->
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <input type="radio" name="target_mode" id="pbsModeAll" value="all_classes" class="d-none pbs-mode-radio" checked>
                        <label for="pbsModeAll" class="pbs-mode-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="fw-bold text-dark" style="font-size:14.5px;">
                                    <i class="fa-solid fa-school text-primary me-1"></i> সকল ক্লাসে এক ক্লিকে
                                </div>
                                <span class="badge bg-primary" id="pbsAllClassesBadge">সব ক্লাস</span>
                            </div>
                            <div class="small text-muted mt-1">
                                স্কুলের যত ক্লাস আছে (Play থেকে সর্বোচ্চ ক্লাস পর্যন্ত) সব বর্তমান শিক্ষার্থীর অভিভাবকের নম্বরে যাবে।
                            </div>
                        </label>
                    </div>
                    <div class="col-md-6">
                        <input type="radio" name="target_mode" id="pbsModeClassWise" value="class_wise" class="d-none pbs-mode-radio">
                        <label for="pbsModeClassWise" class="pbs-mode-card">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="fw-bold text-dark" style="font-size:14.5px;">
                                    <i class="fa-solid fa-layer-group text-success me-1"></i> ক্লাস-ওয়াইজ পাঠান
                                </div>
                                <span class="badge bg-success" id="pbsSelectedClassesBadge">পছন্দের ক্লাস</span>
                            </div>
                            <div class="small text-muted mt-1">
                                নিচের তালিকা থেকে যেকোনো ১টি বা একাধিক নির্দিষ্ট ক্লাস টিক দিয়ে শুধুমাত্র সেই ক্লাসগুলোতে পাঠান।
                            </div>
                        </label>
                    </div>
                </div>

                <!-- Class-wise Selection Panel (Shown when Class-wise is selected) -->
                <div id="pbsClassWisePanel" class="p-3 rounded border bg-light mb-3" style="display:none;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <span class="small fw-bold text-dark">
                            <i class="fa-solid fa-square-check text-success me-1"></i> যে যে ক্লাসে পাঠাতে চান টিক (&#10003;) দিন:
                        </span>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 fw-semibold" onclick="pbsToggleAllClasses(true)">সব ক্লাস সিলেক্ট</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="pbsToggleAllClasses(false)">সব আনসিলেক্ট</button>
                        </div>
                    </div>

                    <div class="row g-2 mb-2">
                        <?php foreach ($classes as $cls):
                            $cid = (int) $cls['id'];
                        ?>
                        <div class="col-sm-6 col-md-4">
                            <input type="checkbox" name="class_ids[]" value="<?php echo $cid; ?>" id="pbsCls<?php echo $cid; ?>" class="d-none pbs-class-chk">
                            <label for="pbsCls<?php echo $cid; ?>" class="pbs-class-tile">
                                <span class="fw-bold text-dark small text-truncate">
                                    <i class="fa-regular fa-circle-check text-success me-1"></i><?php echo pbs_e($cls['class_name']); ?>
                                </span>
                                <span class="d-inline-flex align-items-center gap-1">
                                    <span class="badge bg-secondary-subtle text-dark border" data-cls-count="<?php echo $cid; ?>">0 জন</span>
                                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-1"
                                            style="font-size:11px;line-height:1.35;"
                                            title="<?php echo pbs_e($cls['class_name']); ?> ক্লাসের সকল নম্বর কপি করুন"
                                            onclick="event.preventDefault(); event.stopPropagation(); pbsCopySingleClass(<?php echo $cid; ?>, this);">
                                        <i class="fa-regular fa-copy"></i>
                                    </button>
                                </span>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Optional Shift / Section Sub-filter -->
                    <div class="row g-2 mt-2 pt-2 border-top">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold mb-1">Shift ফিল্টার (ঐচ্ছিক)</label>
                            <select name="shift_id" id="pbsShiftSelect" class="form-select form-select-sm">
                                <option value="0">সকল শিফট (All Shifts)</option>
                                <?php foreach ($shifts as $sh): ?>
                                    <option value="<?php echo (int) $sh['id']; ?>"><?php echo pbs_e($sh['shift_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold mb-1">Section ফিল্টার (১টি ক্লাস হলে ঐচ্ছিক)</label>
                            <select name="section_id" id="pbsSectionSelect" class="form-select form-select-sm" disabled>
                                <option value="0">সকল সেকশন (All Sections)</option>
                                <?php foreach ($sections as $sec): ?>
                                    <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>"><?php echo pbs_e($sec['section_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- 1-Click Class-wise Phone Number Copy Panel (Always Accessible) -->
                <div class="p-3 rounded border mb-3" style="background:#f8fafc; border-color:#bfdbfe !important;">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div>
                            <div class="small fw-bold text-primary">
                                <i class="fa-regular fa-copy me-1"></i> এক ক্লিকে ক্লাস-ওয়াইজ সকল মোবাইল নম্বর কপি করুন
                            </div>
                            <div class="text-muted" style="font-size:11.5px;">
                                যেকোনো ক্লাসের বাটনে ১ ক্লিক করলেই ওই ক্লাসের সব অভিভাবকের মোবাইল নম্বর কপি হয়ে যাবে।
                            </div>
                        </div>
                        <div class="d-flex align-items-center gap-1 flex-wrap">
                            <select id="pbsCopySep" class="form-select form-select-sm py-0 px-2" style="width:auto;font-size:11.5px;height:26px;" title="নম্বর আলাদা করার ধরন">
                                <option value=", ">কমা দিয়ে (017.., 018..)</option>
                                <option value="\n">প্রতি লাইনে ১টি</option>
                            </select>
                            <select id="pbsCopyFmt" class="form-select form-select-sm py-0 px-2" style="width:auto;font-size:11.5px;height:26px;" title="নম্বরের ফরম্যাট">
                                <option value="11">01XXXXXXXXX (১১ ডিজিট)</option>
                                <option value="88">8801XXXXXXXXX (৮৮ সহ)</option>
                            </select>
                            <button type="button" class="btn btn-primary btn-sm py-0 px-2 fw-bold" style="font-size:11.5px;height:26px;"
                                    id="pbsCopyAllClassesBtn" onclick="pbsCopyAllClasses(this)">
                                <i class="fa-solid fa-copy me-1"></i> সব ক্লাসের নম্বর কপি
                            </button>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-1" id="pbsClassCopyBar">
                        <?php foreach ($classes as $cls):
                            $cid = (int) $cls['id'];
                        ?>
                        <button type="button" class="pbs-copy-chip" data-copy-cls="<?php echo $cid; ?>"
                                onclick="pbsCopySingleClass(<?php echo $cid; ?>, this)">
                            <i class="fa-regular fa-copy text-primary"></i>
                            <span><?php echo pbs_e($cls['class_name']); ?></span>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle" data-copy-cls-cnt="<?php echo $cid; ?>">0</span>
                        </button>
                        <?php endforeach; ?>
                    </div>

                    <div id="pbsCopyFeedback" class="alert alert-success py-1 px-2 small mt-2 mb-0 d-flex justify-content-between align-items-center flex-wrap gap-2" style="display:none !important;">
                        <span id="pbsCopyFeedbackText"></span>
                        <button type="button" class="btn btn-link btn-sm p-0 text-success fw-bold text-decoration-none" onclick="pbsToggleCopiedPreview()">
                            নম্বরগুলো দেখুন
                        </button>
                    </div>
                    <div id="pbsCopiedPreviewWrap" class="mt-2" style="display:none;">
                        <textarea id="pbsCopiedPreviewBox" class="form-control form-control-sm font-monospace" rows="3" readonly onclick="this.select()"></textarea>
                    </div>
                </div>

                <!-- Optional Teachers/Staffs & Extra Numbers -->
                <div class="p-3 rounded border bg-white">
                    <div class="small fw-bold text-secondary mb-2">অতিরিক্ত প্রাপক ও ডুপ্লিকেট সেটিংস (ঐচ্ছিক):</div>
                    <div class="d-flex flex-wrap gap-3 mb-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="include_teachers" value="1" id="pbsIncTeachers">
                            <label class="form-check-label small fw-semibold" for="pbsIncTeachers">
                                সকল শিক্ষকদের নম্বরেও পাঠান (<span id="pbsTeacherCnt"><?php echo count($js_teacher_phones); ?></span> জন)
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="include_staffs" value="1" id="pbsIncStaffs">
                            <label class="form-check-label small fw-semibold" for="pbsIncStaffs">
                                সকল স্টাফদের নম্বরেও পাঠান (<span id="pbsStaffCnt"><?php echo count($js_staff_phones); ?></span> জন)
                            </label>
                        </div>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="deduplicate" value="1" id="pbsDeduplicate" checked>
                        <label class="form-check-label small text-success fw-semibold" for="pbsDeduplicate">
                            একই অভিভাবকের নম্বরে একাধিকবার ডুপ্লিকেট SMS যাওয়া বন্ধ রাখুন (SMS ব্যালেন্স সাশ্রয় করে)
                        </label>
                    </div>
                    <details class="mt-2">
                        <summary class="small fw-semibold text-primary" style="cursor:pointer;">
                            + তালিকার বাইরে অতিরিক্ত মোবাইল নম্বর যোগ করতে চাইলে ক্লিক করুন (ঐচ্ছিক)
                        </summary>
                        <textarea name="extra_numbers" id="pbsExtraNumbers" class="form-control form-control-sm mt-2" rows="2"
                                  placeholder="কমা বা নতুন লাইনে মোবাইল নম্বর লিখুন বা পেস্ট করুন, যেমন: 01711xxxxxx, 01812xxxxxx"></textarea>
                    </details>
                </div>
            </div>
        </div>

        <!-- RIGHT COLUMN: Compose / Paste Message + Live Cost Preview + 1-Click Send -->
        <div class="col-lg-5">
            <div class="card-custom h-100 mb-0 d-flex flex-direction-column flex-column">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 pb-2 border-bottom">
                    <h6 class="fw-bold mb-0 text-success">
                        <i class="fa-solid fa-comment-dots me-1"></i> ধাপ ২: SMS লিখুন বা কপি করে বসান
                    </h6>
                    <div class="d-flex gap-1">
                        <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 fw-semibold" id="pbsPasteBtn" title="ক্লিপবোর্ড থেকে পেস্ট করুন">
                            <i class="fa-regular fa-clipboard me-1"></i> Paste
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" id="pbsInsertSchoolBtn" title="স্কুলের নাম বসান">
                            + স্কুলের নাম
                        </button>
                        <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" id="pbsClearBtn">
                            মুছুন
                        </button>
                    </div>
                </div>

                <textarea name="sms_body" id="pbsSmsBody" class="form-control mb-2" rows="8" maxlength="1071" required
                          placeholder="আপনার নোটিশ বা মেসেজটি এখানে লিখুন অথবা অন্য কোথাও থেকে কপি করে সরাসরি এখানে পেস্ট (Ctrl+V বা Paste বাটন) করুন..."
                          style="font-size:14.5px; line-height:1.6;"></textarea>

                <!-- Live Metrics Summary -->
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <div class="pbs-stat-pill">
                            <div class="text-muted" style="font-size:11px;">অক্ষর ও মেসেজ টাইপ</div>
                            <div class="fw-bold text-dark small"><span id="pbsCharCount">0</span> অক্ষর (<span id="pbsEncodingLbl">English</span>)</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="pbs-stat-pill">
                            <div class="text-muted" style="font-size:11px;">প্রতি জনে SMS পার্ট</div>
                            <div class="fw-bold text-primary small"><span id="pbsSmsParts">0</span> SMS / জন</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="pbs-stat-pill d-flex justify-content-between align-items-center gap-1">
                            <div>
                                <div class="text-muted" style="font-size:11px;">মোট বৈধ প্রাপক নম্বর</div>
                                <div class="fw-bold text-success" style="font-size:15px;"><span id="pbsRecipientCount">0</span> টি নম্বর</div>
                            </div>
                            <button type="button" class="btn btn-outline-success btn-sm py-0 px-2 fw-bold" style="font-size:11px;"
                                    id="pbsCopyActiveSelectionBtn" onclick="pbsCopyActiveSelection(this)" title="বর্তমানে নির্বাচিত সকল প্রাপকের নম্বর এক ক্লিকে কপি করুন">
                                <i class="fa-regular fa-copy"></i> কপি
                            </button>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="pbs-stat-pill">
                            <div class="text-muted" style="font-size:11px;">আনুমানিক মোট SMS খরচ</div>
                            <div class="fw-bold text-danger" style="font-size:15px;">
                                <span id="pbsTotalSmsCost">0</span> SMS
                                <span class="small text-dark fw-semibold" id="pbsTotalBdtCost" style="font-size:11.5px;"></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Live Pre-Send Insufficient Balance Warning -->
                <div id="pbsBalanceWarnBox" class="alert alert-danger py-2 px-3 small mb-2" style="display:none;"></div>

                <div class="small text-muted mb-3" style="font-size:11.5px;">
                    <i class="fa-solid fa-circle-info me-1"></i>
                    বাংলা (Unicode) মেসেজে ৭০ অক্ষরে ১টি SMS (বড় মেসেজে প্রতি ৬৭ অক্ষরে ১টি) এবং ইংরেজি (ASCII) মেসেজে ১৬০ অক্ষরে ১টি SMS হিসাব হয়।
                </div>

                <div class="mt-auto">
                    <?php if ($pbs_can_send): ?>
                    <button type="submit" name="send_bulk_sms" id="pbsSubmitBtn"
                            class="btn btn-success w-100 py-2 fw-bold fs-6 shadow-sm"
                            <?php echo !$pbs_gw_ready ? 'disabled' : ''; ?>>
                        <i class="fa-solid fa-paper-plane me-1"></i> এক ক্লিকে বাল্ক SMS পাঠান (Send Now)
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</form>

<?php if ($recent_broadcasts): ?>
<div class="card-custom mt-3">
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-clock-rotate-left text-primary me-1"></i> সাম্প্রতিক পাঠানো বাল্ক SMS হিস্ট্রি</h6>
        <a href="index.php?page=promo_sms_report" class="small fw-bold text-decoration-none">বিস্তারিত রিপোর্ট দেখুন &rarr;</a>
    </div>
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle mb-0" style="font-size:12.5px;">
            <thead class="table-light">
                <tr>
                    <th style="width:140px;">তারিখ ও সময়</th>
                    <th>মেসেজ</th>
                    <th style="width:100px;" class="text-center">সফল (Sent)</th>
                    <th style="width:100px;" class="text-center">ব্যর্থ (Failed)</th>
                    <th style="width:110px;">প্রেরক</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($recent_broadcasts as $rb): ?>
                <tr>
                    <td class="text-nowrap text-muted"><?php echo pbs_e($rb['batch_time']); ?></td>
                    <td>
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="text-break"><?php echo pbs_e(mb_strimwidth((string) $rb['message'], 0, 140, '...')); ?></span>
                            <button type="button" class="btn btn-link btn-sm p-0 text-nowrap text-decoration-none"
                                    data-reuse-msg="<?php echo pbs_e((string) $rb['message']); ?>"
                                    onclick="pbsReuseMessage(this.getAttribute('data-reuse-msg'))">
                                <i class="fa-regular fa-copy"></i> আবার ব্যবহার
                            </button>
                        </div>
                    </td>
                    <td class="text-center"><span class="badge bg-success"><?php echo (int) $rb['sent_cnt']; ?></span></td>
                    <td class="text-center">
                        <?php if ((int) $rb['fail_cnt'] > 0): ?>
                            <span class="badge bg-danger"><?php echo (int) $rb['fail_cnt']; ?></span>
                            <?php if ($pbs_can_send): ?>
                            <form method="POST" action="index.php?page=promo_bulk_sms" class="mt-1 m-0"
                                  onsubmit="return confirm('রিচার্জ সম্পন্ন হয়ে থাকলে এই ব্যাচের ব্যর্থ হওয়া <?php echo (int) $rb['fail_cnt']; ?> টি নম্বরে পুনরায় পাঠানো হবে (সফল নম্বরে ডুপ্লিকেট যাবে না)। নিশ্চিত?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="batch_time" value="<?php echo pbs_e((string) $rb['batch_time']); ?>">
                                <input type="hidden" name="batch_message" value="<?php echo pbs_e((string) $rb['message']); ?>">
                                <button type="submit" name="retry_failed_log_batch" class="btn btn-outline-danger btn-sm py-0 px-1" style="font-size:11px;">
                                    <i class="fa-solid fa-rotate-right"></i> ব্যর্থগুলোতে পাঠান
                                </button>
                            </form>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="text-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo pbs_e($rb['sent_by'] ?: '-'); ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<script>
const pbsStudents      = <?php echo json_encode($js_students); ?>;
const pbsClassNames    = <?php echo json_encode($js_class_names, JSON_UNESCAPED_UNICODE); ?>;
const pbsTeacherPhones = <?php echo json_encode($js_teacher_phones); ?>;
const pbsStaffPhones   = <?php echo json_encode($js_staff_phones); ?>;
const pbsSchoolName    = <?php echo json_encode($school_name, JSON_UNESCAPED_UNICODE); ?>;
const pbsLiveBalance   = <?php echo (int) $cached_sms_bal; ?>;
const pbsLiveTaka      = <?php echo json_encode(round($cached_taka_bal, 2)); ?>;
const pbsSmsRate       = <?php echo json_encode($pbs_sms_rate !== null ? (float) $pbs_sms_rate : 0.0); ?>;
const pbsHasLiveSync   = <?php echo json_encode(!empty($pbs_live['balance_checked_at']) || !empty($pbs_live['can_check_live'])); ?>;

function pbsToggleAllClasses(checked) {
    document.querySelectorAll('.pbs-class-chk').forEach(function (c) {
        c.checked = !!checked;
    });
    pbsRecalculate();
}

function pbsReuseMessage(msg) {
    const box = document.getElementById('pbsSmsBody');
    if (!box) return;
    box.value = msg || '';
    box.focus();
    pbsRecalculate();
}

function pbsCountExtraValidNumbers(raw) {
    if (!raw || !raw.trim()) return [];
    const mapBn = {'০':'0','১':'1','২':'2','৩':'3','৪':'4','৫':'5','৬':'6','৭':'7','৮':'8','৯':'9'};
    const clean = raw.replace(/[০-৯]/g, function (d) { return mapBn[d] || d; });
    const tokens = clean.split(/[\r\n,;|/\s]+/).filter(Boolean);
    const out = [];
    tokens.forEach(function (t) {
        let d = t.replace(/[^0-9]/g, '');
        if (d.length === 15 && d.indexOf('008801') === 0) d = d.slice(4);
        else if (d.length === 14 && d.indexOf('08801') === 0) d = d.slice(3);
        else if (d.length === 13 && d.indexOf('8801') === 0) d = d.slice(2);
        else if (d.length === 10 && /^1[3-9][0-9]{8}$/.test(d)) d = '0' + d;
        if (d.length >= 10 && !/^0+$/.test(d)) {
            out.push(d);
        }
    });
    return out;
}

let pbsLatestActivePool = [];

function pbsFormatPhoneList(rawPhones) {
    const dedup = document.getElementById('pbsDeduplicate') ? document.getElementById('pbsDeduplicate').checked : true;
    const fmtEl = document.getElementById('pbsCopyFmt');
    const sepEl = document.getElementById('pbsCopySep');
    const use88 = fmtEl && fmtEl.value === '88';
    const sep   = (sepEl && sepEl.value === '\\n') ? '\n' : ', ';

    const list = dedup ? Array.from(new Set(rawPhones)) : rawPhones.slice();
    const formatted = list.map(function (p) {
        if (use88) {
            return (p.length === 11 && p.indexOf('01') === 0) ? ('88' + p) : p;
        }
        return (p.length === 13 && p.indexOf('8801') === 0) ? p.slice(2) : p;
    });
    return { count: formatted.length, text: formatted.join(sep) };
}

function pbsWriteClipboard(text) {
    if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
        return navigator.clipboard.writeText(text).catch(function () {
            return pbsFallbackCopy(text);
        });
    }
    return pbsFallbackCopy(text);
}

function pbsFallbackCopy(text) {
    return new Promise(function (resolve, reject) {
        try {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            ta.setSelectionRange(0, text.length);
            const ok = document.execCommand('copy');
            document.body.removeChild(ta);
            if (ok) resolve();
            else reject(new Error('copy_failed'));
        } catch (err) {
            reject(err);
        }
    });
}

function pbsShowCopyFeedback(label, count, text, btnEl) {
    const fbBox  = document.getElementById('pbsCopyFeedback');
    const fbText = document.getElementById('pbsCopyFeedbackText');
    const pvBox  = document.getElementById('pbsCopiedPreviewBox');
    if (pvBox) {
        pvBox.value = text;
    }
    if (fbBox && fbText) {
        fbText.innerHTML = '<i class="fa-solid fa-circle-check me-1"></i><b>' + label + '</b>-এর মোট <b>' + count + ' টি</b> মোবাইল নম্বর ক্লিপবোর্ডে কপি হয়েছে! এখন যেকোনো জায়গায় Paste (Ctrl+V) করতে পারবেন।';
        fbBox.style.setProperty('display', 'flex', 'important');
    }
    if (btnEl) {
        const origHtml = btnEl.getAttribute('data-orig-html') || btnEl.innerHTML;
        if (!btnEl.getAttribute('data-orig-html')) {
            btnEl.setAttribute('data-orig-html', origHtml);
        }
        btnEl.classList.add('copied');
        btnEl.innerHTML = '<i class="fa-solid fa-check text-success"></i> কপি হয়েছে (' + count + ')';
        setTimeout(function () {
            btnEl.classList.remove('copied');
            btnEl.innerHTML = origHtml;
        }, 2200);
    }
}

function pbsToggleCopiedPreview() {
    const wrap = document.getElementById('pbsCopiedPreviewWrap');
    const box  = document.getElementById('pbsCopiedPreviewBox');
    if (!wrap) return;
    const nextShow = wrap.style.display === 'none';
    wrap.style.display = nextShow ? 'block' : 'none';
    if (nextShow && box) {
        box.focus();
        box.select();
    }
}

function pbsCopySingleClass(classId, btnEl) {
    const sessionId = parseInt(document.getElementById('pbsSessionSelect').value || '0', 10);
    const shiftEl   = document.getElementById('pbsShiftSelect');
    const modeAll   = document.getElementById('pbsModeAll').checked;
    const shiftId   = (!modeAll && shiftEl) ? parseInt(shiftEl.value || '0', 10) : 0;

    const phones = [];
    pbsStudents.forEach(function (st) {
        if (st.c !== classId || !st.p) return;
        if (sessionId > 0 && st.s !== sessionId) return;
        if (shiftId > 0 && st.sh !== shiftId) return;
        phones.push(st.p);
    });

    const cname = pbsClassNames[classId] || ('Class #' + classId);
    const res = pbsFormatPhoneList(phones);
    if (res.count === 0) {
        alert(cname + ' ক্লাসে বর্তমান ফিল্টারে কোনো মোবাইল নম্বর পাওয়া যায়নি।');
        return;
    }
    pbsWriteClipboard(res.text).then(function () {
        pbsShowCopyFeedback(cname + ' ক্লাস', res.count, res.text, btnEl);
    }).catch(function () {
        pbsShowCopyFeedback(cname + ' ক্লাস', res.count, res.text, btnEl);
        pbsToggleCopiedPreview();
    });
}

function pbsCopyAllClasses(btnEl) {
    const sessionId = parseInt(document.getElementById('pbsSessionSelect').value || '0', 10);
    const phones = [];
    pbsStudents.forEach(function (st) {
        if (!st.p) return;
        if (sessionId > 0 && st.s !== sessionId) return;
        phones.push(st.p);
    });
    const res = pbsFormatPhoneList(phones);
    if (res.count === 0) {
        alert('কোনো বৈধ মোবাইল নম্বর পাওয়া যায়নি।');
        return;
    }
    pbsWriteClipboard(res.text).then(function () {
        pbsShowCopyFeedback('সকল ক্লাস', res.count, res.text, btnEl);
    }).catch(function () {
        pbsShowCopyFeedback('সকল ক্লাস', res.count, res.text, btnEl);
        pbsToggleCopiedPreview();
    });
}

function pbsCopyActiveSelection(btnEl) {
    pbsRecalculate();
    const res = pbsFormatPhoneList(pbsLatestActivePool);
    if (res.count === 0) {
        alert('নির্বাচিত ক্লাস/ফিল্টারে কপি করার মতো কোনো মোবাইল নম্বর নেই।');
        return;
    }
    const modeAll = document.getElementById('pbsModeAll').checked;
    const selCnt  = document.querySelectorAll('.pbs-class-chk:checked').length;
    const label   = modeAll ? 'নির্বাচিত সকল প্রাপক' : (selCnt > 0 ? (selCnt + ' টি নির্বাচিত ক্লাস') : 'নির্বাচিত প্রাপক');
    pbsWriteClipboard(res.text).then(function () {
        pbsShowCopyFeedback(label, res.count, res.text, btnEl);
    }).catch(function () {
        pbsShowCopyFeedback(label, res.count, res.text, btnEl);
        pbsToggleCopiedPreview();
    });
}

function pbsRecalculate() {
    const sessionId = parseInt(document.getElementById('pbsSessionSelect').value || '0', 10);
    const modeAll   = document.getElementById('pbsModeAll').checked;
    const shiftId   = parseInt(document.getElementById('pbsShiftSelect').value || '0', 10);
    const secSelect = document.getElementById('pbsSectionSelect');
    const dedup     = document.getElementById('pbsDeduplicate').checked;
    const incTeach  = document.getElementById('pbsIncTeachers').checked;
    const incStaff  = document.getElementById('pbsIncStaffs').checked;

    const panel = document.getElementById('pbsClassWisePanel');
    panel.style.display = modeAll ? 'none' : 'block';

    // Selected class IDs
    const selectedClassIds = [];
    document.querySelectorAll('.pbs-class-chk:checked').forEach(function (c) {
        selectedClassIds.push(parseInt(c.value, 10));
    });

    // Enable section filter only when exactly 1 class is selected in class-wise mode
    if (!modeAll && selectedClassIds.length === 1) {
        secSelect.disabled = false;
        const onlyCid = String(selectedClassIds[0]);
        Array.from(secSelect.options).forEach(function (opt) {
            if (opt.value === '0') { opt.hidden = false; return; }
            opt.hidden = opt.getAttribute('data-class') !== onlyCid;
        });
        if (secSelect.value !== '0' && secSelect.selectedOptions[0] && secSelect.selectedOptions[0].hidden) {
            secSelect.value = '0';
        }
    } else {
        secSelect.value = '0';
        secSelect.disabled = true;
    }
    const sectionId = parseInt(secSelect.value || '0', 10);

    // Update per-class counts (both total valid & unique per class) for selected session (& shift)
    const perClassValid = {};
    const perClassPools = {};
    const allModePhones = [];
    const clsModePhones = [];

    pbsStudents.forEach(function (st) {
        if (sessionId > 0 && st.s !== sessionId) return;
        if (!st.p) return;

        if (modeAll || shiftId === 0 || st.sh === shiftId) {
            perClassValid[st.c] = (perClassValid[st.c] || 0) + 1;
            if (!perClassPools[st.c]) perClassPools[st.c] = [];
            perClassPools[st.c].push(st.p);
        }
        allModePhones.push(st.p);

        if (!modeAll && selectedClassIds.indexOf(st.c) !== -1) {
            if (shiftId > 0 && st.sh !== shiftId) return;
            if (selectedClassIds.length === 1 && sectionId > 0 && st.sc !== sectionId) return;
            clsModePhones.push(st.p);
        }
    });

    document.querySelectorAll('[data-cls-count]').forEach(function (badge) {
        const cid = parseInt(badge.getAttribute('data-cls-count'), 10);
        const pool = perClassPools[cid] || [];
        const cnt  = dedup ? Array.from(new Set(pool)).length : pool.length;
        badge.textContent = cnt + ' টি';
    });
    document.querySelectorAll('[data-copy-cls-cnt]').forEach(function (badge) {
        const cid = parseInt(badge.getAttribute('data-copy-cls-cnt'), 10);
        const pool = perClassPools[cid] || [];
        const cnt  = dedup ? Array.from(new Set(pool)).length : pool.length;
        badge.textContent = cnt;
    });

    let activePool = modeAll ? allModePhones.slice() : clsModePhones.slice();
    if (incTeach) activePool = activePool.concat(pbsTeacherPhones);
    if (incStaff) activePool = activePool.concat(pbsStaffPhones);
    activePool = activePool.concat(pbsCountExtraValidNumbers(document.getElementById('pbsExtraNumbers').value));
    pbsLatestActivePool = activePool;

    const finalRecipients = dedup ? Array.from(new Set(activePool)).length : activePool.length;
    const allUniqueCount  = Array.from(new Set(allModePhones)).length;

    document.getElementById('pbsAllClassesBadge').textContent = allUniqueCount + ' টি নম্বর';
    document.getElementById('pbsSelectedClassesBadge').textContent = selectedClassIds.length > 0
        ? (selectedClassIds.length + ' টি ক্লাস')
        : 'ক্লাস বাছুন';

    // SMS Body length & segment calculation
    const text = document.getElementById('pbsSmsBody').value;
    const trimmedLen = text.trim().length;
    const len = text.length;
    const isUnicode = /[^\x00-\x7F]/.test(text);
    const singleLimit = isUnicode ? 70 : 160;
    const multiLimit  = isUnicode ? 67 : 153;
    const parts = trimmedLen === 0 ? 0 : (len <= singleLimit ? 1 : Math.ceil(len / multiLimit));

    const totalCost = finalRecipients * (parts || 1);
    document.getElementById('pbsCharCount').textContent = len;
    document.getElementById('pbsEncodingLbl').textContent = isUnicode ? 'বাংলা / Unicode' : 'English / ASCII';
    document.getElementById('pbsSmsParts').textContent = parts;
    document.getElementById('pbsRecipientCount').textContent = finalRecipients;
    document.getElementById('pbsTotalSmsCost').textContent = totalCost;

    const bdtEl = document.getElementById('pbsTotalBdtCost');
    if (bdtEl) {
        bdtEl.textContent = (pbsSmsRate > 0 && totalCost > 0)
            ? ('(≈ ' + (totalCost * pbsSmsRate).toFixed(2) + ' BDT)')
            : '';
    }

    const warnBox = document.getElementById('pbsBalanceWarnBox');
    if (warnBox) {
        if (pbsHasLiveSync && parts > 0 && finalRecipients > 0 && totalCost > pbsLiveBalance) {
            const needMoreSms = totalCost - pbsLiveBalance;
            const bdtNeedTxt  = pbsSmsRate > 0 ? (' (প্রয়োজন ≈ ' + (totalCost * pbsSmsRate).toFixed(2) + ' BDT, ব্যালেন্স আছে ' + Number(pbsLiveTaka).toFixed(2) + ' BDT)') : '';
            const canDeliver  = parts > 0 ? Math.floor(pbsLiveBalance / parts) : 0;
            warnBox.style.display = 'block';
            warnBox.innerHTML = '<i class="fa-solid fa-triangle-exclamation me-1"></i>'
                + '<b>অপর্যাপ্ত SMS ব্যালেন্স সতর্কতা:</b> এই মেসেজটি <b>' + parts + ' SMS পার্ট</b> হওয়ায় '
                + finalRecipients + ' টি নম্বরে মোট <b>' + totalCost + ' SMS</b> লাগবে, কিন্তু আপনার বর্তমান ব্যালেন্স আছে <b>'
                + pbsLiveBalance + ' SMS</b>' + bdtNeedTxt + ' — আরও <b>' + needMoreSms + ' SMS</b> ঘাটতি আছে! '
                + '(বর্তমান ব্যালেন্সে সর্বোচ্চ <b>' + canDeliver + ' টি নম্বরে</b> যাবে, বাকিগুলো ব্যর্থ হবে। আগে রিচার্জ করুন অথবা মেসেজ ছোট করুন।)';
        } else {
            warnBox.style.display = 'none';
            warnBox.innerHTML = '';
        }
    }
}

(function () {
    ['pbsSessionSelect', 'pbsModeAll', 'pbsModeClassWise', 'pbsShiftSelect', 'pbsSectionSelect',
     'pbsIncTeachers', 'pbsIncStaffs', 'pbsDeduplicate'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.addEventListener('change', pbsRecalculate);
    });
    document.querySelectorAll('.pbs-class-chk').forEach(function (c) {
        c.addEventListener('change', pbsRecalculate);
    });
    const bodyEl = document.getElementById('pbsSmsBody');
    const extraEl = document.getElementById('pbsExtraNumbers');
    if (bodyEl) bodyEl.addEventListener('input', pbsRecalculate);
    if (extraEl) extraEl.addEventListener('input', pbsRecalculate);

    // Clipboard Paste Button
    const pasteBtn = document.getElementById('pbsPasteBtn');
    if (pasteBtn && bodyEl) {
        pasteBtn.addEventListener('click', function () {
            if (navigator.clipboard && navigator.clipboard.readText) {
                navigator.clipboard.readText().then(function (clipText) {
                    if (clipText) {
                        const start = bodyEl.selectionStart || bodyEl.value.length;
                        const end   = bodyEl.selectionEnd || start;
                        bodyEl.value = bodyEl.value.slice(0, start) + clipText + bodyEl.value.slice(end);
                        bodyEl.focus();
                        pbsRecalculate();
                    }
                }).catch(function () {
                    bodyEl.focus();
                    alert('সরাসরি বক্সে কার্সর রেখে Ctrl + V (অথবা মাউসের রাইট ক্লিক করে Paste) চাপুন।');
                });
            } else {
                bodyEl.focus();
                alert('সরাসরি বক্সে কার্সর রেখে Ctrl + V চাপুন।');
            }
        });
    }

    const schoolBtn = document.getElementById('pbsInsertSchoolBtn');
    if (schoolBtn && bodyEl) {
        schoolBtn.addEventListener('click', function () {
            const sep = (bodyEl.value && !bodyEl.value.endsWith('\n') && !bodyEl.value.endsWith(' ')) ? '\n- ' : '';
            bodyEl.value = bodyEl.value + sep + pbsSchoolName;
            bodyEl.focus();
            pbsRecalculate();
        });
    }

    const clearBtn = document.getElementById('pbsClearBtn');
    if (clearBtn && bodyEl) {
        clearBtn.addEventListener('click', function () {
            if (bodyEl.value && !confirm('লেখা মেসেজটি মুছে ফেলবেন?')) return;
            bodyEl.value = '';
            bodyEl.focus();
            pbsRecalculate();
        });
    }

    const form = document.getElementById('pbsBulkForm');
    if (form) {
        form.addEventListener('submit', function (e) {
            pbsRecalculate();
            const modeAll = document.getElementById('pbsModeAll').checked;
            const selectedCls = document.querySelectorAll('.pbs-class-chk:checked').length;
            const recips  = parseInt(document.getElementById('pbsRecipientCount').textContent || '0', 10);
            const parts   = parseInt(document.getElementById('pbsSmsParts').textContent || '0', 10);
            const cost    = recips * Math.max(1, parts);

            if (!modeAll && selectedCls === 0 && !document.getElementById('pbsIncTeachers').checked && !document.getElementById('pbsIncStaffs').checked && !extraEl.value.trim()) {
                e.preventDefault();
                alert('ক্লাস-ওয়াইজ পাঠানোর জন্য অনুগ্রহ করে কমপক্ষে ১টি ক্লাস টিক দিয়ে সিলেক্ট করুন।');
                return;
            }
            if (recips <= 0) {
                e.preventDefault();
                alert('নির্বাচিত ফিল্টারে কোনো বৈধ মোবাইল নম্বর পাওয়া যায়নি।');
                return;
            }
            const targetName = modeAll ? 'সকল ক্লাসের' : (selectedCls + ' টি নির্বাচিত ক্লাসের');
            let confirmMsg = targetName + ' মোট ' + recips + ' টি মোবাইল নম্বরে বাল্ক SMS পাঠানো হবে (প্রতি জনে ' + Math.max(1, parts) + ' পার্ট = মোট খরচ: ' + cost + ' SMS'
                + (pbsSmsRate > 0 ? ', আনুমানিক ' + (cost * pbsSmsRate).toFixed(2) + ' BDT' : '') + ')।';
            if (pbsHasLiveSync && cost > pbsLiveBalance) {
                const maxGo = Math.floor(pbsLiveBalance / Math.max(1, parts));
                confirmMsg += '\n\n⚠️ সতর্কতা: আপনার বর্তমান ব্যালেন্স (' + pbsLiveBalance + ' SMS) প্রয়োজনের তুলনায় কম! বর্তমান ব্যালেন্সে আনুমানিক ' + maxGo + ' টি নম্বরে যাবে এবং বাকি নম্বর ব্যর্থ হবে।';
            }
            confirmMsg += '\n\nআপনি কি নিশ্চিত?';
            if (!window.confirm(confirmMsg)) {
                e.preventDefault();
                return;
            }
            const btn = document.getElementById('pbsSubmitBtn');
            if (btn) {
                setTimeout(function () {
                    btn.disabled = true;
                    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> SMS পাঠানো হচ্ছে... অনুগ্রহ করে অপেক্ষা করুন';
                }, 20);
            }
        });
    }

    pbsRecalculate();
})();
</script>
