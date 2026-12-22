<?php
// admin/ajax/result_working_days_ajax.php
// Result Module > Exam Settings > Working Days (Add ফর্ম) এর Exam Term / Classes /
// Start Date / End Date বদলালে (পেজ রিলোড ছাড়াই) Total Working Days লাইভ প্রিভিউ ক্যালকুলেট করে।
// Action: action=preview (GET term_id, class_id[], start_date, end_date) -> JSON {success, total}
require_once __DIR__ . '/../../config/runtime.php';
erp_session_start();

header('Content-Type: application/json; charset=utf-8');

if (!isset($_SESSION['admin_logged'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Session শেষ হয়ে গেছে, আবার লগইন করুন।']);
    exit();
}

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/portal_access.php';
require_once __DIR__ . '/../../config/security_helpers.php';
erp_portal_require_role($pdo, 'admin', 'result_working_days');
sec_enforce_session($pdo, 'admin');
require_once __DIR__ . '/../../config/permissions.php';
require_once __DIR__ . '/../../config/academic_calendar_helpers.php';
require_once __DIR__ . '/../../config/report_card_helpers.php';

if (!perm_page_allowed($pdo, 'result_working_days')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'এই পেজ দেখার অনুমতি নেই।']);
    exit();
}
perm_write_guard($pdo, 'result_working_days'); // Read-only ইউজারের সেভ আটকায়
rc_ensure_working_days_table($pdo);

$action = $_GET['action'] ?? '';
if ($action !== 'preview') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid action']);
    exit();
}

// result_working_days.php এর মূল ফাইলের সাথে হুবহু calculation লজিক
function calculate_working_days(PDO $pdo, string $start, string $end, array $weekly_holidays): int
{
    $s = strtotime($start);
    $e = strtotime($end);
    if (!$s || !$e || $e < $s) return 0;
    if (($e - $s) > 1830 * 86400) return 0;

    // শুধু "ছুটি ধরা হবে" Category-র এন্ট্রি বাদ যাবে (Exam/Event ইত্যাদি কাজের দিন থেকে যাবে)
    $holiday_ranges = ac_holiday_ranges($pdo, $start, $end);

    $total = 0;
    for ($t = $s; $t <= $e; $t += 86400) {
        $day_name = date('l', $t);
        if (in_array($day_name, $weekly_holidays, true)) continue;

        $ymd = date('Y-m-d', $t);
        $is_holiday = false;
        foreach ($holiday_ranges as $hr) {
            if ($ymd >= $hr['start_date'] && $ymd <= $hr['end_date']) { $is_holiday = true; break; }
        }
        if ($is_holiday) continue;

        $total++;
    }
    return $total;
}

$term_id    = (int) ($_GET['term_id'] ?? 0);
$class_ids  = array_values(array_filter(array_map('intval', (array) ($_GET['class_id'] ?? [])), static fn(int $v): bool => $v > 0));
$start_date = trim((string) ($_GET['start_date'] ?? ''));
$end_date   = trim((string) ($_GET['end_date'] ?? ''));

$s_ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) ? strtotime($start_date) : false;
$e_ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date) ? strtotime($end_date) : false;
$valid = ($term_id > 0 && $class_ids && $s_ts !== false && $e_ts !== false && $e_ts >= $s_ts && ($e_ts - $s_ts) <= 1830 * 86400);

$total = null;
if ($valid) {
    $weekly_holidays = ac_weekly_holidays($pdo);
    $total = calculate_working_days($pdo, $start_date, $end_date, $weekly_holidays);
}

echo json_encode(['success' => true, 'valid' => $valid, 'total' => $total], JSON_UNESCAPED_UNICODE);
