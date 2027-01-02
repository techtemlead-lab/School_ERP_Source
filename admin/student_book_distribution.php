<?php
// admin/student_book_distribution.php - Student Module > Book Distribution Sheet (শিক্ষার্থীদের বই বিতরণ শিট)
// শিক্ষার্থীর যাবতীয় তথ্য, পিতার নাম, মাতার নাম, মোবাইল, ক্লাস/শাখা, মোট বই, কয়টি বই নিল,
// কি কি বই বাকি আছে, বিতরণের তারিখ ও স্বাক্ষর এন্ট্রি, সংরক্ষণ, ফাঁকা/তথ্যসহ প্রিন্ট এবং Excel/CSV ডাউনলোড।

require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/permissions.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/../config/fees_period_resolver.php';
require_once __DIR__ . '/../config/student_schema_helpers.php';
require_once __DIR__ . '/../config/book_distribution_helpers.php';

if (
    !isset($pdo)
    || empty($_SESSION['admin_logged'])
    || !sp_page_enabled('student_book_distribution')
    || !perm_page_allowed($pdo, 'student_book_distribution')
) {
    http_response_code(403);
    include __DIR__ . '/access_denied.php';
    return;
}

erp_student_admission_schema_ensure($pdo);
bds_ensure_schema($pdo);

$bds_perm_key = perm_page_allowed($pdo, 'student_book_distribution') ? 'student_book_distribution' : 'current_student_list';
$bds_can_edit = perm_can_edit($pdo, $bds_perm_key) || perm_can_add($pdo, $bds_perm_key) || perm_can_edit($pdo, 'current_student_list');

$bds_msg = $_SESSION['bds_msg'] ?? '';
$bds_err = $_SESSION['bds_err'] ?? '';
unset($_SESSION['bds_msg'], $_SESSION['bds_err']);

$current_user = (string) ($_SESSION['admin_user'] ?? ($_SESSION['username'] ?? 'admin'));

// -------------------------------------------------------------------------
// Sessions, Classes, Shifts, Sections, Groups
// -------------------------------------------------------------------------
$sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY is_current_session DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$default_session_id = 0;
foreach ($sessions as $s) {
    if (!empty($s['is_current_session'])) {
        $default_session_id = (int) $s['id'];
        break;
    }
}
if ($default_session_id === 0 && !empty($sessions[0]['id'])) {
    $default_session_id = (int) $sessions[0]['id'];
}

$classes = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

$sh_w = []; $sh_p = []; branch_apply_filter($sh_w, $sh_p);
$sh_st = $pdo->prepare("SELECT id, shift_name FROM academic_shifts" . ($sh_w ? ' WHERE ' . implode(' AND ', $sh_w) : '') . " ORDER BY id ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll(PDO::FETCH_ASSOC);

$sec_w = []; $sec_p = []; branch_apply_filter($sec_w, $sec_p, 'academic_sections.branch_id');
$sec_st = $pdo->prepare(
    "SELECT academic_sections.id, academic_sections.section_name, academic_sections.class_id, academic_classes.class_name
     FROM academic_sections
     LEFT JOIN academic_classes ON academic_classes.id = academic_sections.class_id"
    . ($sec_w ? ' WHERE ' . implode(' AND ', $sec_w) : '')
    . " ORDER BY academic_sections.section_name ASC"
);
$sec_st->execute($sec_p);
$sections_all = $sec_st->fetchAll(PDO::FETCH_ASSOC);

$groups_all = [];
try {
    $groups_all = $pdo->query("SELECT id, class_id, TRIM(group_name) AS group_name FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
}

// -------------------------------------------------------------------------
// POST 1: Save Class Book Set Configuration (Default Total Books & Book List for a Class)
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['update_class_book_set']) || isset($_POST['save_class_book_set']))) {
    $return_qs = trim((string) ($_POST['return_qs'] ?? 'page=student_book_distribution'));
    if (!str_contains($return_qs, 'page=student_book_distribution')) {
        $return_qs = 'page=student_book_distribution';
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['bds_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$bds_can_edit) {
        $_SESSION['bds_err'] = 'আপনার বইয়ের সেট কনফিগার করার অনুমতি নেই।';
    } else {
        $cfg_session = (int) ($_POST['cfg_session_id'] ?? $default_session_id);
        $cfg_class   = (int) ($_POST['cfg_class_id'] ?? 0);
        $cfg_total   = max(0, (int) ($_POST['cfg_total_books'] ?? 0));
        $cfg_names   = trim((string) ($_POST['cfg_book_names'] ?? ''));
        if ($cfg_class <= 0) {
            $_SESSION['bds_err'] = 'বইয়ের তালিকা সেভ করতে অনুগ্রহ করে আগে একটি ক্লাস নির্বাচন করুন।';
        } else {
            bds_save_class_book_config($pdo, $cfg_session, $cfg_class, $cfg_total, $cfg_names, $current_user);
            $_SESSION['bds_msg'] = 'নির্বাচিত ক্লাসের মোট বই সংখ্যা ও বইয়ের তালিকা সফলভাবে সংরক্ষিত হয়েছে!';
            sec_log_activity($pdo, 'Student', 'Update', "Class ID {$cfg_class}-এর বই বিতরণ সেট আপডেট করা হয়েছে।");
        }
    }
    header('Location: index.php?' . ltrim($return_qs, '?'));
    exit();
}

// -------------------------------------------------------------------------
// POST 2: Batch Save Student Book Distribution Sheet Rows
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['update_book_distribution']) || isset($_POST['save_book_distribution']))) {
    $return_qs = trim((string) ($_POST['return_qs'] ?? 'page=student_book_distribution'));
    if (!str_contains($return_qs, 'page=student_book_distribution')) {
        $return_qs = 'page=student_book_distribution';
    }
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['bds_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$bds_can_edit) {
        $_SESSION['bds_err'] = 'আপনার বই বিতরণের তথ্য সেভ করার অনুমতি নেই।';
    } else {
        $post_session_id = (int) ($_POST['post_session_id'] ?? 0);
        $payloadRows = [];

        $jsonRaw = trim((string) ($_POST['bds_payload_json'] ?? ''));
        if ($jsonRaw !== '') {
            $decoded = json_decode($jsonRaw, true);
            if (is_array($decoded)) {
                $payloadRows = $decoded;
            }
        }
        if (empty($payloadRows) && !empty($_POST['rows']) && is_array($_POST['rows'])) {
            $payloadRows = $_POST['rows'];
        }

        try {
            $savedCnt = bds_save_distribution_rows($pdo, $post_session_id, $payloadRows, $current_user);
            if ($savedCnt > 0) {
                $_SESSION['bds_msg'] = "সফলভাবে {$savedCnt} জন শিক্ষার্থীর বই বিতরণের তথ্য সংরক্ষিত হয়েছে!";
                sec_log_activity($pdo, 'Student', 'Update', "বই বিতরণ শিট আপডেট করা হয়েছে ({$savedCnt} জন শিক্ষার্থী)।");
            } else {
                $_SESSION['bds_err'] = 'সংরক্ষণ করার মতো কোনো শিক্ষার্থীর তথ্য পাওয়া যায়নি।';
            }
        } catch (Throwable $e) {
            error_log('[student_book_distribution save] ' . $e->getMessage());
            $_SESSION['bds_err'] = 'বই বিতরণের তথ্য সেভ করতে সমস্যা হয়েছে, আবার চেষ্টা করুন।';
        }
    }
    header('Location: index.php?' . ltrim($return_qs, '?'));
    exit();
}

// -------------------------------------------------------------------------
// Filters (GET)
// -------------------------------------------------------------------------
$f_session     = isset($_GET['f_session']) ? trim((string) $_GET['f_session']) : (string) $default_session_id;
$active_ses_id = ($f_session !== '' && $f_session !== 'All') ? (int) $f_session : $default_session_id;
$f_class       = isset($_GET['f_class']) ? trim((string) $_GET['f_class']) : 'All';
$f_shift       = isset($_GET['f_shift']) ? trim((string) $_GET['f_shift']) : 'All';
$f_section     = isset($_GET['f_section']) ? trim((string) $_GET['f_section']) : 'All';
$f_group       = isset($_GET['f_group']) ? trim((string) $_GET['f_group']) : 'All';
$f_stu_type    = isset($_GET['f_stu_type']) ? trim((string) $_GET['f_stu_type']) : 'All';
if (!in_array($f_stu_type, ['All', 'New', 'Old'], true)) { $f_stu_type = 'All'; }
$f_book_status = isset($_GET['f_book_status']) ? trim((string) $_GET['f_book_status']) : 'All';
if (!in_array($f_book_status, ['All', 'Complete', 'Partial', 'Not Given'], true)) { $f_book_status = 'All'; }
$f_search      = trim((string) ($_GET['f_search'] ?? ''));
$f_extra_cols  = !empty($_GET['f_extra_cols']);

$sections_filtered = $f_class !== 'All'
    ? array_values(array_filter($sections_all, static fn(array $s): bool => (string) $s['class_id'] === $f_class))
    : $sections_all;

$groups_filtered = $f_class !== 'All'
    ? array_values(array_filter($groups_all, static fn(array $g): bool => (string) $g['class_id'] === $f_class))
    : $groups_all;

$class_book_configs = bds_get_class_book_configs($pdo, $active_ses_id);

// -------------------------------------------------------------------------
// Query Active Current Students + Joined Book Distribution State
// -------------------------------------------------------------------------
$stu_cols       = array_keys(erp_student_schema_columns($pdo, 'students'));
$has_bds_table  = erp_student_schema_table_exists($pdo, 'student_book_distributions');
$is_sqlite_drv  = erp_student_schema_driver($pdo) === 'sqlite';
$bds_is_old_sql = fc_student_type_sql_expr('students');

$where  = ["students.is_current = 1", "students.status = 'Active'"];
$params = [];

if ($f_session !== 'All' && $f_session !== '' && (int) $f_session > 0) {
    $where[]  = 'students.session_id = ?';
    $params[] = (int) $f_session;
}
if ($f_class !== 'All' && (int) $f_class > 0) {
    $where[]  = 'students.class_id = ?';
    $params[] = (int) $f_class;
}
if ($f_shift !== 'All' && (int) $f_shift > 0) {
    $where[]  = 'students.shift_id = ?';
    $params[] = (int) $f_shift;
}
if ($f_section !== 'All' && (int) $f_section > 0) {
    $where[]  = 'students.section_id = ?';
    $params[] = (int) $f_section;
}
if ($f_group !== 'All' && (int) $f_group > 0) {
    $where[]  = 'students.group_id = ?';
    $params[] = (int) $f_group;
}
if ($f_stu_type === 'Old') {
    $where[] = $bds_is_old_sql;
} elseif ($f_stu_type === 'New') {
    $where[] = 'NOT ' . $bds_is_old_sql;
}
if ($f_search !== '') {
    $like = '%' . $f_search . '%';
    if ($has_bds_table) {
        $where[] = '(students.name_en LIKE ? OR students.name_bn LIKE ? OR students.student_id LIKE ? OR students.roll_no LIKE ? OR students.father_name LIKE ? OR students.mother_name LIKE ? OR students.guardian_phone LIKE ? OR students.mobile LIKE ? OR COALESCE(bds.pending_books, \'\') LIKE ?)';
        for ($i = 0; $i < 9; $i++) {
            $params[] = $like;
        }
    } else {
        $where[] = '(students.name_en LIKE ? OR students.name_bn LIKE ? OR students.student_id LIKE ? OR students.roll_no LIKE ? OR students.father_name LIKE ? OR students.mother_name LIKE ? OR students.guardian_phone LIKE ? OR students.mobile LIKE ?)';
        for ($i = 0; $i < 8; $i++) {
            $params[] = $like;
        }
    }
}
branch_apply_filter($where, $params, 'students.branch_id');

$joinSessionExpr = ($f_session !== 'All' && (int) $f_session > 0)
    ? ((int) $f_session)
    : 'students.session_id';

$bdsSelectCols = $has_bds_table
    ? "bds.id AS bds_id,
               bds.total_books AS saved_total_books,
               bds.books_received AS saved_books_received,
               bds.received_books_list,
               bds.pending_books,
               bds.distribution_status AS saved_status,
               bds.distribution_date,
               bds.receiver_name_sign,
               bds.remarks"
    : "NULL AS bds_id,
               0 AS saved_total_books,
               0 AS saved_books_received,
               NULL AS received_books_list,
               NULL AS pending_books,
               NULL AS saved_status,
               NULL AS distribution_date,
               NULL AS receiver_name_sign,
               NULL AS remarks";

$bdsJoinClause = $has_bds_table
    ? "LEFT JOIN student_book_distributions bds
               ON bds.student_id = students.id AND bds.session_id = {$joinSessionExpr}"
    : '';

$rollSortExpr = $is_sqlite_drv
    ? 'CAST(students.roll_no AS INTEGER)'
    : 'CAST(students.roll_no AS UNSIGNED)';

$sql = "SELECT students.id, students.student_id, students.roll_no, students.name_en,
               " . (in_array('name_bn', $stu_cols, true) ? 'students.name_bn,' : "'' AS name_bn,") . "
               students.gender, students.dob, students.blood_group,
               " . (in_array('father_name', $stu_cols, true) ? 'students.father_name,' : "'' AS father_name,") . "
               " . (in_array('mother_name', $stu_cols, true) ? 'students.mother_name,' : "'' AS mother_name,") . "
               " . (in_array('guardian_phone', $stu_cols, true) ? 'students.guardian_phone,' : "'' AS guardian_phone,") . "
               " . (in_array('mobile', $stu_cols, true) ? 'students.mobile,' : "'' AS mobile,") . "
               " . (in_array('father_phone', $stu_cols, true) ? 'students.father_phone,' : "'' AS father_phone,") . "
               " . (in_array('mother_phone', $stu_cols, true) ? 'students.mother_phone,' : "'' AS mother_phone,") . "
               " . (in_array('present_address', $stu_cols, true) ? 'students.present_address,' : "'' AS present_address,") . "
               students.session_id, students.class_id, students.shift_id, students.section_id,
               " . (in_array('group_id', $stu_cols, true) ? 'students.group_id,' : 'NULL AS group_id,') . "
               ses.session_name, cls.class_name, shf.shift_name, sec.section_name, grp.group_name,
               {$bds_is_old_sql} AS is_old_student,
               {$bdsSelectCols}
        FROM students
        LEFT JOIN academic_sessions ses ON ses.id = students.session_id
        LEFT JOIN academic_classes cls ON cls.id = students.class_id
        LEFT JOIN academic_shifts shf ON shf.id = students.shift_id
        LEFT JOIN academic_sections sec ON sec.id = students.section_id
        LEFT JOIN academic_groups grp ON grp.id = students.group_id
        {$bdsJoinClause}
        WHERE " . implode(' AND ', $where) . "
        ORDER BY cls.rank ASC, students.class_id ASC, students.section_id ASC, {$rollSortExpr} ASC, students.id ASC
        LIMIT 2500";

$st = $pdo->prepare($sql);
$st->execute($params);
$all_fetched = $st->fetchAll(PDO::FETCH_ASSOC);

// Normalize rows & apply book distribution status filter + compute summary counters
$rows = [];
$stat_total_students    = 0;
$stat_complete_students = 0;
$stat_partial_students  = 0;
$stat_notgiven_students = 0;
$stat_books_given_sum   = 0;
$stat_books_pending_sum = 0;
$filtered_phones_map    = [];

foreach ($all_fetched as $r) {
    $cid = (int) ($r['class_id'] ?? 0);
    $clsCfgTotal = (int) ($class_book_configs[$cid]['total_books'] ?? 0);

    $hasRecord  = !empty($r['bds_id']);
    $totalBooks = $hasRecord && (int) ($r['saved_total_books'] ?? 0) > 0
        ? (int) $r['saved_total_books']
        : $clsCfgTotal;
    $booksRec   = $hasRecord ? max(0, (int) ($r['saved_books_received'] ?? 0)) : 0;
    $pendingTxt = trim((string) ($r['pending_books'] ?? ''));
    $effStatus  = $hasRecord
        ? bds_compute_status($totalBooks, $booksRec, $pendingTxt, '')
        : 'Not Given';

    $pendArr    = bds_parse_book_names($pendingTxt);
    $pendingCnt = count($pendArr) > 0
        ? count($pendArr)
        : (($totalBooks > $booksRec && $booksRec > 0) ? ($totalBooks - $booksRec) : 0);

    // Overall stats before status tab sub-filter so top badges show complete picture
    $stat_total_students++;
    if ($effStatus === 'Complete') {
        $stat_complete_students++;
    } elseif ($effStatus === 'Partial') {
        $stat_partial_students++;
    } else {
        $stat_notgiven_students++;
    }
    $stat_books_given_sum   += $booksRec;
    $stat_books_pending_sum += $pendingCnt;

    if ($f_book_status !== 'All' && $effStatus !== $f_book_status) {
        continue;
    }

    $phInfo = bds_resolve_student_phones($r);
    if ($phInfo['primary'] !== '') {
        $filtered_phones_map[$phInfo['primary']] = true;
    }

    $r['_eff_total_books']    = $totalBooks;
    $r['_eff_books_received'] = $booksRec;
    $r['_eff_pending_books']  = $pendingTxt;
    $r['_eff_status']         = $effStatus;
    $r['_phone_primary']      = $phInfo['primary'];
    $r['_phone_secondary']    = $phInfo['secondary'];
    $r['_phone_display']      = $phInfo['display'];
    $rows[] = $r;
}

$filtered_phones_list = array_keys($filtered_phones_map);

// -------------------------------------------------------------------------
// Export CSV (UTF-8 with BOM so Microsoft Excel displays Bangla cleanly!)
// -------------------------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $fname = 'student_book_distribution_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $fname . '"');
    echo "\xEF\xBB\xBF";
    $out = fopen('php://output', 'w');
    fputcsv($out, [
        'ক্রমিক (SL)',
        'সেশন (Session)',
        'শ্রেণি (Class)',
        'শিফট (Shift)',
        'শাখা (Section)',
        'রোল (Roll)',
        'শিক্ষার্থী আইডি (Student ID)',
        'শিক্ষার্থীর নাম (Student Name)',
        'বাংলা নাম (Bangla Name)',
        'লিঙ্গ (Gender)',
        'ধরন (Type)',
        'পিতার নাম (Father Name)',
        'মাতার নাম (Mother Name)',
        'মোবাইল নম্বর (Mobile)',
        'ঠিকানা (Address)',
        'মোট বই (Total Books)',
        'কয়টি বই নিল (Books Taken)',
        'কি কি বই বাকি আছে (Pending Books)',
        'বিতরণের অবস্থা (Status)',
        'তারিখ (Date)',
        'মন্তব্য / স্বাক্ষর (Remarks)',
    ]);
    $idx = 1;
    foreach ($rows as $row) {
        $stLabel = $row['_eff_status'] === 'Complete'
            ? 'সম্পূর্ণ পেয়েছে'
            : ($row['_eff_status'] === 'Partial' ? 'আংশিক / বাকি আছে' : 'দেওয়া হয়নি');
        fputcsv($out, [
            $idx++,
            (string) ($row['session_name'] ?? ''),
            (string) ($row['class_name'] ?? ''),
            (string) ($row['shift_name'] ?? ''),
            (string) ($row['section_name'] ?? ''),
            (string) ($row['roll_no'] ?? ''),
            (string) ($row['student_id'] ?? ''),
            (string) ($row['name_en'] ?? ''),
            (string) ($row['name_bn'] ?? ''),
            (string) ($row['gender'] ?? ''),
            !empty($row['is_old_student']) ? 'পুরাতন (Old)' : 'নতুন (New)',
            (string) ($row['father_name'] ?? ''),
            (string) ($row['mother_name'] ?? ''),
            (string) ($row['_phone_display'] ?? ''),
            (string) ($row['present_address'] ?? ''),
            (int) $row['_eff_total_books'],
            (int) $row['_eff_books_received'],
            $row['_eff_pending_books'] !== '' ? $row['_eff_pending_books'] : ($row['_eff_status'] === 'Complete' ? 'নাই' : ''),
            $stLabel,
            (string) ($row['distribution_date'] ?? ''),
            (string) ($row['remarks'] ?? ''),
        ]);
    }
    fclose($out);
    exit();
}

// -------------------------------------------------------------------------
// Print Header Metadata
// -------------------------------------------------------------------------
$findName = static function (array $list, string $id, string $col): string {
    foreach ($list as $it) {
        if ((string) ($it['id'] ?? '') === $id) {
            return (string) ($it[$col] ?? '');
        }
    }
    return '';
};
$subParts = [];
if ($f_session !== 'All') { $subParts[] = 'সেশন: ' . ($findName($sessions, $f_session, 'session_name') ?: $f_session); }
if ($f_class !== 'All')   { $subParts[] = 'শ্রেণি: ' . ($findName($classes, $f_class, 'class_name') ?: $f_class); }
if ($f_shift !== 'All')   { $subParts[] = 'শিফট: ' . ($findName($shifts, $f_shift, 'shift_name') ?: $f_shift); }
if ($f_section !== 'All') { $subParts[] = 'শাখা: ' . ($findName($sections_all, $f_section, 'section_name') ?: $f_section); }
if ($f_stu_type !== 'All') { $subParts[] = 'ধরন: ' . ($f_stu_type === 'New' ? 'নতুন ভর্তি' : 'পুরাতন শিক্ষার্থী'); }
if ($f_book_status !== 'All') {
    $stBnMap = ['Complete' => 'সম্পূর্ণ বই পেয়েছে', 'Partial' => 'বই বাকি আছে', 'Not Given' => 'এখনো বই নেয়নি'];
    $subParts[] = 'অবস্থা: ' . ($stBnMap[$f_book_status] ?? $f_book_status);
}
$subParts[] = 'মোট শিক্ষার্থী: ' . count($rows) . ' জন';
$print_subtitle = implode('  |  ', $subParts);

$cur_qs_params = $_GET;
unset($cur_qs_params['export']);
$current_qs = http_build_query($cur_qs_params);
$csv_export_url = 'index.php?' . http_build_query(array_merge($cur_qs_params, ['export' => 'csv']));

$selected_cls_id  = ($f_class !== 'All' && (int) $f_class > 0) ? (int) $f_class : 0;
$selected_cls_cfg = $selected_cls_id > 0
    ? ($class_book_configs[$selected_cls_id] ?? ['total_books' => 0, 'book_names' => [], 'book_names_csv' => '', 'from_config' => false])
    : null;

$js_book_map = [];
foreach ($class_book_configs as $cid_k => $cfg_v) {
    $js_book_map[(int) $cid_k] = [
        'total' => (int) ($cfg_v['total_books'] ?? 0),
        'books' => array_values($cfg_v['book_names'] ?? []),
    ];
}
?>

<?php echo tprint_page_css('landscape', 9); ?>
<style>
    .bds-stat-card {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 10px 14px;
        background: #ffffff;
        transition: all 0.14s ease;
        height: 100%;
    }
    .bds-table th {
        font-size: 12px;
        vertical-align: middle;
        white-space: nowrap;
        background: #f1f5f9;
        color: #0f172a;
    }
    .bds-table td {
        font-size: 12.5px;
        vertical-align: middle;
    }
    .bds-num-inp {
        width: 66px;
        text-align: center;
        font-weight: 700;
        font-variant-numeric: tabular-nums;
    }
    .bds-book-chip {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #1e293b;
        border-radius: 6px;
        padding: 3px 8px;
        font-size: 12px;
        cursor: pointer;
        user-select: none;
        margin: 2px;
    }
    .bds-book-chip:hover {
        border-color: #ef4444;
        background: #fef2f2;
    }
    .bds-book-chip.active-pending {
        border-color: #dc2626;
        background: #fee2e2;
        color: #b91c1c;
        font-weight: 700;
    }
    .bds-print-only {
        display: none;
    }
    .bds-sign-footer {
        display: none;
    }

    @media print {
        @page {
            margin: 8mm 7mm 12mm 7mm;
        }
        .no-print {
            display: none !important;
        }
        .bds-screen-only {
            display: none !important;
        }
        .bds-print-only {
            display: inline !important;
        }
        .bds-print-block {
            display: block !important;
        }
        .card-custom {
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        .bds-table {
            width: 100% !important;
            border-collapse: collapse !important;
        }
        .bds-table th,
        .bds-table td {
            border: 1px solid #1e293b !important;
            padding: 4px 5px !important;
            font-size: 9.5pt !important;
            color: #000000 !important;
        }
        .bds-table thead {
            display: table-header-group;
        }
        .bds-table tr {
            break-inside: avoid;
            page-break-inside: avoid;
        }
        /* ফাঁকা শিট প্রিন্ট মোড (হাতে কলমে লেখার জন্য) */
        body.bds-blank-print-mode .bds-filled-val {
            display: none !important;
        }
        body.bds-blank-print-mode .bds-blank-cell {
            display: block !important;
            min-height: 22px;
        }
        .bds-sign-col {
            min-width: 78px;
        }
        .bds-sign-footer {
            display: flex !important;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: 38px;
            padding: 0 14px;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .bds-sign-line {
            width: 175px;
            border-top: 1px solid #0f172a;
            text-align: center;
            padding-top: 4px;
            font-size: 9.5pt;
            font-weight: 700;
            color: #000;
        }
    }
</style>

<!-- Top Bar & Quick Actions (Screen Only) -->
<div class="card-custom mb-3 py-3 px-3 no-print">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-1 text-dark">
                <i class="fa-solid fa-book-open-reader text-primary me-2"></i>শিক্ষার্থীদের বই বিতরণ শিট (Student Book Distribution Sheet)
            </h5>
            <div class="small text-muted">
                শিক্ষার্থীর নাম, আইডি/রোল, পিতার নাম, মাতার নাম, মোবাইল, ক্লাস/শাখা, কয়টি বই নিল এবং কী কী বই বাকি আছে — এন্ট্রি, প্রিন্ট ও ডাউনলোড।
            </div>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($filtered_phones_list): ?>
            <button type="button" class="btn btn-sm btn-outline-primary fw-bold" id="bdsCopyPhonesBtn" onclick="bdsCopyFilteredPhones(this)">
                <i class="fa-regular fa-copy me-1"></i> মোবাইল নম্বর কপি (<?php echo count($filtered_phones_list); ?> টি)
            </button>
            <?php endif; ?>
            <a href="<?php echo bds_e($csv_export_url); ?>" class="btn btn-sm btn-outline-success fw-bold">
                <i class="fa-solid fa-file-excel me-1"></i> Excel / CSV ডাউনলোড
            </a>
            <button type="button" class="btn btn-sm btn-outline-dark fw-bold" onclick="bdsPrintSheet(true)" title="বই বিতরণের টেবিলে হাতে লিখে স্বাক্ষর নেওয়ার জন্য ফাঁকা শিট প্রিন্ট করুন">
                <i class="fa-regular fa-file-lines me-1"></i> ফাঁকা শিট প্রিন্ট
            </button>
            <button type="button" class="btn btn-sm btn-primary fw-bold" style="background-color:#1e3a8a;" onclick="bdsPrintSheet(false)">
                <i class="fa-solid fa-print me-1"></i> তথ্যসহ প্রিন্ট করুন
            </button>
        </div>
    </div>

    <!-- Summary KPI Strip -->
    <div class="row g-2 mt-2 pt-2 border-top">
        <div class="col-6 col-md-2">
            <div class="bds-stat-card py-2">
                <div class="text-muted" style="font-size:11px;">মোট শিক্ষার্থী</div>
                <div class="fw-bold text-dark fs-6"><?php echo number_format($stat_total_students); ?> জন</div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="bds-stat-card py-2" style="border-color:#bbf7d0;background:#f0fdf4;">
                <div class="text-success" style="font-size:11px;">সম্পূর্ণ বই পেয়েছে</div>
                <div class="fw-bold text-success fs-6"><?php echo number_format($stat_complete_students); ?> জন</div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="bds-stat-card py-2" style="border-color:#fde68a;background:#fffbeb;">
                <div class="text-warning-emphasis" style="font-size:11px;">আংশিক / বই বাকি আছে</div>
                <div class="fw-bold text-danger fs-6"><?php echo number_format($stat_partial_students); ?> জন</div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="bds-stat-card py-2">
                <div class="text-muted" style="font-size:11px;">এখনো বই নেয়নি</div>
                <div class="fw-bold text-secondary fs-6"><?php echo number_format($stat_notgiven_students); ?> জন</div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="bds-stat-card py-2">
                <div class="text-muted" style="font-size:11px;">মোট বিতরণকৃত বই</div>
                <div class="fw-bold text-primary fs-6"><?php echo number_format($stat_books_given_sum); ?> টি</div>
            </div>
        </div>
        <div class="col-6 col-md-2">
            <div class="bds-stat-card py-2">
                <div class="text-muted" style="font-size:11px;">মোট বাকি থাকা বই</div>
                <div class="fw-bold text-danger fs-6"><?php echo number_format($stat_books_pending_sum); ?> টি</div>
            </div>
        </div>
    </div>
</div>

<?php if ($bds_msg): ?>
    <div class="alert alert-success py-2 no-print"><i class="fa-solid fa-circle-check me-1"></i><?php echo bds_e($bds_msg); ?></div>
<?php endif; ?>
<?php if ($bds_err): ?>
    <div class="alert alert-danger py-2 no-print"><i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo bds_e($bds_err); ?></div>
<?php endif; ?>

<!-- Filter Card (Screen Only) -->
<div class="card-custom mb-3 py-3 px-3 no-print">
    <form method="GET" action="index.php" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="student_book_distribution">
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">সেশন (Session)</label>
            <select name="f_session" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="All" <?php echo $f_session === 'All' ? 'selected' : ''; ?>>All Sessions</option>
                <?php foreach ($sessions as $s): ?>
                    <option value="<?php echo (int) $s['id']; ?>" <?php echo (string) $f_session === (string) $s['id'] ? 'selected' : ''; ?>>
                        <?php echo bds_e($s['session_name']); ?><?php echo !empty($s['is_current_session']) ? ' (Current)' : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">শ্রেণি (Class)</label>
            <select name="f_class" class="form-select form-select-sm" onchange="if(this.form.f_section){this.form.f_section.value='All';} if(this.form.f_group){this.form.f_group.value='All';} this.form.submit()">
                <option value="All">সকল ক্লাস (All Classes)</option>
                <?php foreach ($classes as $c): ?>
                    <option value="<?php echo (int) $c['id']; ?>" <?php echo (string) $f_class === (string) $c['id'] ? 'selected' : ''; ?>>
                        <?php echo bds_e($c['class_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">শিফট (Shift)</label>
            <select name="f_shift" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="All">সকল শিফট</option>
                <?php foreach ($shifts as $sh): ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo (string) $f_shift === (string) $sh['id'] ? 'selected' : ''; ?>>
                        <?php echo bds_e($sh['shift_name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">শাখা (Section)</label>
            <select name="f_section" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="All">সকল শাখা</option>
                <?php foreach ($sections_filtered as $sec): ?>
                    <option value="<?php echo (int) $sec['id']; ?>" <?php echo (string) $f_section === (string) $sec['id'] ? 'selected' : ''; ?>>
                        <?php echo bds_e($sec['section_name']); ?><?php echo ($f_class === 'All' && !empty($sec['class_name'])) ? (' (' . bds_e($sec['class_name']) . ')') : ''; ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">বই বিতরণের অবস্থা</label>
            <select name="f_book_status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="All" <?php echo $f_book_status === 'All' ? 'selected' : ''; ?>>সব শিক্ষার্থী (All)</option>
                <option value="Partial" <?php echo $f_book_status === 'Partial' ? 'selected' : ''; ?>>বই বাকি আছে (Pending)</option>
                <option value="Complete" <?php echo $f_book_status === 'Complete' ? 'selected' : ''; ?>>সম্পূর্ণ পেয়েছে (Complete)</option>
                <option value="Not Given" <?php echo $f_book_status === 'Not Given' ? 'selected' : ''; ?>>এখনো নেয়নি (Not Given)</option>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-bold mb-1">শিক্ষার্থীর ধরন</label>
            <select name="f_stu_type" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="All" <?php echo $f_stu_type === 'All' ? 'selected' : ''; ?>>সব (New + Old)</option>
                <option value="New" <?php echo $f_stu_type === 'New' ? 'selected' : ''; ?>>নতুন ভর্তি (New)</option>
                <option value="Old" <?php echo $f_stu_type === 'Old' ? 'selected' : ''; ?>>পুরাতন (Old)</option>
            </select>
        </div>
        <div class="col-12 col-md-5">
            <label class="form-label small fw-bold mb-1">খুঁজুন (নাম / আইডি / রোল / মোবাইল / বাকি বইয়ের নাম)</label>
            <input type="text" name="f_search" class="form-control form-control-sm" value="<?php echo bds_e($f_search); ?>"
                   placeholder="শিক্ষার্থীর নাম, রোল, মোবাইল অথবা বাকি থাকা বইয়ের নাম লিখে খুঁজুন...">
        </div>
        <div class="col-6 col-md-4 d-flex align-items-center pt-3">
            <div class="form-check mb-0">
                <input class="form-check-input" type="checkbox" name="f_extra_cols" value="1" id="bdsExtraColsChk"
                       <?php echo $f_extra_cols ? 'checked' : ''; ?> onchange="this.form.submit()">
                <label class="form-check-label small fw-semibold" for="bdsExtraColsChk">
                    ঠিকানা ও জন্ম তারিখ কলামও দেখান (Show Address &amp; DOB)
                </label>
            </div>
        </div>
        <div class="col-6 col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-sm btn-primary fw-bold flex-grow-1" style="background-color:#1e3a8a;">
                <i class="fa-solid fa-magnifying-glass me-1"></i> ফিল্টার করুন
            </button>
            <a href="index.php?page=student_book_distribution" class="btn btn-sm btn-outline-secondary">রিসেট</a>
        </div>
    </form>

    <?php if ($selected_cls_id > 0 && $bds_can_edit): ?>
    <!-- Class-specific Book Set Setup Bar -->
    <div class="mt-3 pt-2 border-top">
        <details <?php echo empty($selected_cls_cfg['from_config']) ? '' : ''; ?>>
            <summary class="small fw-bold text-primary" style="cursor:pointer;">
                <i class="fa-solid fa-sliders me-1"></i>
                <?php echo bds_e($findName($classes, (string) $selected_cls_id, 'class_name')); ?> ক্লাসের মোট বই সংখ্যা ও বইয়ের তালিকা সেট করুন
                <span class="badge bg-primary-subtle text-primary border ms-1">
                    বর্তমানে মোট <?php echo (int) ($selected_cls_cfg['total_books'] ?? 0); ?> টি বই
                </span>
            </summary>
            <form method="POST" action="index.php?page=student_book_distribution" class="row g-2 align-items-end mt-2 p-2 rounded bg-light border">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="return_qs" value="<?php echo bds_e($current_qs); ?>">
                <input type="hidden" name="cfg_session_id" value="<?php echo (int) $active_ses_id; ?>">
                <input type="hidden" name="cfg_class_id" value="<?php echo (int) $selected_cls_id; ?>">
                <div class="col-sm-3 col-md-2">
                    <label class="form-label small fw-bold mb-1">এই ক্লাসের মোট বই সংখ্যা</label>
                    <input type="number" name="cfg_total_books" min="0" max="50" class="form-control form-control-sm fw-bold"
                           value="<?php echo (int) ($selected_cls_cfg['total_books'] ?? 0); ?>">
                </div>
                <div class="col-sm-6 col-md-8">
                    <label class="form-label small fw-bold mb-1">বইসমূহের নাম (কমা দিয়ে আলাদা করুন — বাকি বই টিক দিয়ে বাছাই করতে সুবিধা হবে)</label>
                    <input type="text" name="cfg_book_names" class="form-control form-control-sm"
                           value="<?php echo bds_e($selected_cls_cfg['book_names_csv'] ?? ''); ?>"
                           placeholder="যেমন: বাংলা, ইংরেজি, গণিত, আরবি, কুরআন মাজীদ, সাধারণ জ্ঞান, ড্রয়িং">
                </div>
                <div class="col-sm-3 col-md-2">
                    <button type="submit" name="update_class_book_set" class="btn btn-sm btn-success fw-bold w-100">
                        <i class="fa-solid fa-check me-1"></i> বইয়ের সেট সেভ
                    </button>
                </div>
            </form>
        </details>
    </div>
    <?php endif; ?>
</div>

<!-- Main Book Distribution Sheet Card -->
<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'শিক্ষার্থীদের বই বিতরণ শিট (Student Book Distribution Sheet)', $print_subtitle); ?>

    <?php if ($bds_can_edit && $rows): ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 p-2 rounded border bg-light no-print">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="small fw-bold text-dark">
                <i class="fa-solid fa-wand-magic-sparkles text-primary me-1"></i> কুইক অ্যাকশন:
            </span>
            <button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="bdsMarkAllFullSet()">
                <i class="fa-solid fa-check-double me-1"></i> তালিকার সবাইকে সম্পূর্ণ বই দিন
            </button>
            <div class="input-group input-group-sm" style="width:auto;">
                <span class="input-group-text">সবার মোট বই:</span>
                <input type="number" id="bdsBulkTotalInp" class="form-control text-center fw-bold" style="width:65px;" min="0" max="50"
                       value="<?php echo $selected_cls_cfg ? (int) $selected_cls_cfg['total_books'] : ''; ?>" placeholder="সংখ্যা">
                <button type="button" class="btn btn-outline-primary fw-semibold" onclick="bdsApplyBulkTotalBooks()">বসান</button>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="small text-muted d-none d-md-inline">পরিবর্তন করার পর ডানপাশের বাটনে চাপুন &rarr;</span>
            <button type="button" class="btn btn-sm btn-success fw-bold px-3 shadow-sm" onclick="bdsSubmitAllRows()">
                <i class="fa-solid fa-floppy-disk me-1"></i> সকল তথ্য সেভ করুন (Save Sheet)
            </button>
        </div>
    </div>
    <?php endif; ?>

    <form method="POST" action="index.php?page=student_book_distribution" id="bdsSaveForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="update_book_distribution" value="1">
        <input type="hidden" name="return_qs" value="<?php echo bds_e($current_qs); ?>">
        <input type="hidden" name="post_session_id" value="<?php echo (int) $active_ses_id; ?>">
        <input type="hidden" name="bds_payload_json" id="bdsPayloadJson" value="">

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 bds-table">
                <thead>
                    <tr>
                        <th class="text-center" style="width:40px;">ক্রমিক</th>
                        <th class="text-center" style="width:88px;">আইডি ও রোল</th>
                        <th style="min-width:155px;">শিক্ষার্থীর নাম</th>
                        <th style="min-width:105px;">শ্রেণি ও শাখা</th>
                        <th style="min-width:130px;">পিতার নাম</th>
                        <th style="min-width:130px;">মাতার নাম</th>
                        <th style="min-width:108px;">মোবাইল নম্বর</th>
                        <?php if ($f_extra_cols): ?>
                        <th style="min-width:140px;">ঠিকানা ও জন্ম তারিখ</th>
                        <?php endif; ?>
                        <th class="text-center" style="width:74px;">মোট বই</th>
                        <th class="text-center" style="width:88px;">কয়টি বই নিল</th>
                        <th style="min-width:190px;">কি কি বই বাকি আছে</th>
                        <th class="text-center" style="width:108px;">অবস্থা ও তারিখ</th>
                        <th class="bds-sign-col" style="min-width:125px;">মন্তব্য / স্বাক্ষর</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows):
                        $sl = 1;
                        foreach ($rows as $row):
                            $sid         = (int) $row['id'];
                            $cid         = (int) ($row['class_id'] ?? 0);
                            $totBooks    = (int) $row['_eff_total_books'];
                            $recBooks    = (int) $row['_eff_books_received'];
                            $pendBooks   = (string) $row['_eff_pending_books'];
                            $effStatus   = (string) $row['_eff_status'];
                            $distDate    = (string) ($row['distribution_date'] ?? '');
                            $remarksTxt  = (string) ($row['remarks'] ?? '');
                            $clsBooks    = $class_book_configs[$cid]['book_names'] ?? [];

                            $stBadgeCls = $effStatus === 'Complete'
                                ? 'bg-success'
                                : ($effStatus === 'Partial' ? 'bg-warning text-dark' : 'bg-secondary');
                            $stBadgeTxt = $effStatus === 'Complete'
                                ? 'সম্পূর্ণ'
                                : ($effStatus === 'Partial' ? 'বাকি আছে' : 'নেয়নি');
                    ?>
                    <tr data-bds-row="<?php echo $sid; ?>" data-cls-id="<?php echo $cid; ?>">
                        <td class="text-center fw-semibold"><?php echo $sl++; ?></td>
                        <td class="text-center">
                            <div class="fw-bold text-dark">রোল: <?php echo bds_e($row['roll_no'] ?: '-'); ?></div>
                            <div class="text-muted" style="font-size:11px;">ID: <?php echo bds_e($row['student_id']); ?></div>
                        </td>
                        <td>
                            <div class="fw-bold text-dark"><?php echo bds_e($row['name_en']); ?></div>
                            <?php if (!empty($row['name_bn'])): ?>
                                <div class="small text-muted"><?php echo bds_e($row['name_bn']); ?></div>
                            <?php endif; ?>
                            <div class="mt-1" style="font-size:10.5px;">
                                <span class="badge <?php echo !empty($row['is_old_student']) ? 'bg-warning-subtle text-dark border' : 'bg-primary-subtle text-primary border'; ?>">
                                    <?php echo !empty($row['is_old_student']) ? 'পুরাতন' : 'নতুন'; ?>
                                </span>
                                <?php if (!empty($row['gender'])): ?>
                                    <span class="text-muted ms-1"><?php echo bds_e($row['gender']); ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <div class="fw-bold text-primary"><?php echo bds_e($row['class_name'] ?? '-'); ?></div>
                            <div class="small text-muted">
                                <?php
                                $csMeta = array_filter([
                                    !empty($row['section_name']) ? ('শাখা: ' . $row['section_name']) : '',
                                    !empty($row['shift_name']) ? $row['shift_name'] : '',
                                    !empty($row['group_name']) ? $row['group_name'] : '',
                                ]);
                                echo $csMeta ? bds_e(implode(' · ', $csMeta)) : '';
                                ?>
                            </div>
                        </td>
                        <td><?php echo $row['father_name'] !== '' ? bds_e($row['father_name']) : '<span class="text-muted">—</span>'; ?></td>
                        <td><?php echo $row['mother_name'] !== '' ? bds_e($row['mother_name']) : '<span class="text-muted">—</span>'; ?></td>
                        <td class="text-nowrap font-monospace" style="font-size:12px;">
                            <?php if ($row['_phone_primary'] !== ''): ?>
                                <div class="fw-semibold text-dark"><?php echo bds_e($row['_phone_primary']); ?></div>
                                <?php if ($row['_phone_secondary'] !== ''): ?>
                                    <div class="text-muted" style="font-size:11px;"><?php echo bds_e($row['_phone_secondary']); ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($f_extra_cols): ?>
                        <td>
                            <?php if (!empty($row['present_address'])): ?>
                                <div class="small text-break"><?php echo bds_e($row['present_address']); ?></div>
                            <?php endif; ?>
                            <?php if (!empty($row['dob']) && $row['dob'] !== '0000-00-00'): ?>
                                <div class="text-muted" style="font-size:11px;">DOB: <?php echo bds_e($row['dob']); ?></div>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>

                        <!-- মোট বই -->
                        <td class="text-center">
                            <?php if ($bds_can_edit): ?>
                                <input type="number" min="0" max="99"
                                       class="form-control form-control-sm mx-auto bds-num-inp bds-inp-total bds-screen-only"
                                       value="<?php echo $totBooks; ?>"
                                       onchange="bdsOnRowChange(<?php echo $sid; ?>)">
                            <?php endif; ?>
                            <span class="<?php echo $bds_can_edit ? 'bds-print-only' : ''; ?> fw-bold">
                                <?php echo $totBooks > 0 ? $totBooks : '—'; ?>
                            </span>
                        </td>

                        <!-- কয়টি বই নিল -->
                        <td class="text-center">
                            <?php if ($bds_can_edit): ?>
                                <div class="d-flex align-items-center justify-content-center gap-1 bds-screen-only">
                                    <input type="number" min="0" max="99"
                                           class="form-control form-control-sm bds-num-inp bds-inp-received"
                                           value="<?php echo $recBooks; ?>"
                                           oninput="bdsOnRowChange(<?php echo $sid; ?>)">
                                    <button type="button" class="btn btn-outline-success btn-sm py-0 px-1"
                                            title="সব বই পেয়েছে মার্ক করুন"
                                            onclick="bdsMarkRowFull(<?php echo $sid; ?>)">
                                        <i class="fa-solid fa-check"></i>
                                    </button>
                                </div>
                            <?php endif; ?>
                            <span class="<?php echo $bds_can_edit ? 'bds-print-only' : ''; ?> bds-filled-val fw-bold fs-6 bds-print-rec">
                                <?php echo ($recBooks > 0 || $effStatus === 'Complete') ? $recBooks : ''; ?>
                            </span>
                            <span class="bds-blank-cell" style="display:none;"></span>
                        </td>

                        <!-- কি কি বই বাকি আছে -->
                        <td>
                            <?php if ($bds_can_edit): ?>
                                <div class="d-flex gap-1 align-items-center bds-screen-only">
                                    <input type="text"
                                           class="form-control form-control-sm bds-inp-pending"
                                           value="<?php echo bds_e($pendBooks); ?>"
                                           placeholder="<?php echo $effStatus === 'Complete' ? 'বাকি নেই' : 'বাকি বইয়ের নাম লিখুন...'; ?>"
                                           oninput="bdsOnRowChange(<?php echo $sid; ?>)">
                                    <?php if (!empty($clsBooks)): ?>
                                    <button type="button" class="btn btn-outline-danger btn-sm py-1 px-2 text-nowrap"
                                            title="ক্লাসের বইয়ের তালিকা থেকে বাকি বই টিক দিয়ে বাছুন"
                                            onclick="bdsOpenBookPicker(<?php echo $sid; ?>, <?php echo $cid; ?>, <?php echo bds_e(json_encode((string) $row['name_en'], JSON_UNESCAPED_UNICODE)); ?>)">
                                        <i class="fa-solid fa-list-check"></i>
                                    </button>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <span class="<?php echo $bds_can_edit ? 'bds-print-only' : ''; ?> bds-filled-val bds-print-pend <?php echo $pendBooks !== '' ? 'text-danger fw-semibold' : 'text-success'; ?>">
                                <?php
                                if ($pendBooks !== '') {
                                    echo bds_e($pendBooks);
                                } elseif ($effStatus === 'Complete') {
                                    echo 'বাকি নেই (সম্পূর্ণ)';
                                } elseif ($totBooks > $recBooks && $recBooks > 0) {
                                    echo ($totBooks - $recBooks) . ' টি বাকি';
                                } else {
                                    echo '';
                                }
                                ?>
                            </span>
                            <span class="bds-blank-cell" style="display:none;"></span>
                        </td>

                        <!-- অবস্থা ও তারিখ -->
                        <td class="text-center">
                            <div class="bds-filled-val">
                                <span class="badge <?php echo $stBadgeCls; ?> bds-status-badge"><?php echo $stBadgeTxt; ?></span>
                                <?php if ($bds_can_edit): ?>
                                    <input type="date" class="form-control form-control-sm mt-1 bds-inp-date bds-screen-only"
                                           style="font-size:11px;padding:1px 4px;"
                                           value="<?php echo bds_e($distDate); ?>">
                                <?php endif; ?>
                                <div class="<?php echo $bds_can_edit ? 'bds-print-only' : ''; ?> small text-muted bds-print-date">
                                    <?php echo $distDate !== '' ? bds_e(date('d/m/Y', strtotime($distDate))) : ''; ?>
                                </div>
                            </div>
                            <span class="bds-blank-cell" style="display:none;"></span>
                        </td>

                        <!-- মন্তব্য / গ্রহীতার স্বাক্ষর -->
                        <td class="bds-sign-col">
                            <?php if ($bds_can_edit): ?>
                                <input type="text" class="form-control form-control-sm bds-inp-remarks bds-screen-only"
                                       value="<?php echo bds_e($remarksTxt); ?>"
                                       placeholder="মন্তব্য / গ্রহীতা...">
                            <?php endif; ?>
                            <span class="<?php echo $bds_can_edit ? 'bds-print-only' : ''; ?> bds-filled-val small bds-print-rem">
                                <?php echo bds_e($remarksTxt); ?>
                            </span>
                            <span class="bds-blank-cell" style="display:none;"></span>
                        </td>
                    </tr>
                    <?php endforeach; else: ?>
                    <tr>
                        <td colspan="<?php echo $f_extra_cols ? 13 : 12; ?>" class="text-center text-muted py-4">
                            নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if ($bds_can_edit && $rows): ?>
        <div class="d-flex justify-content-end mt-3 no-print">
            <button type="button" class="btn btn-success fw-bold px-4 py-2 shadow-sm" onclick="bdsSubmitAllRows()">
                <i class="fa-solid fa-floppy-disk me-1"></i> সকল তথ্য সেভ করুন (Save Book Distribution Sheet)
            </button>
        </div>
        <?php endif; ?>
    </form>

    <!-- Official Print Signature Footer -->
    <div class="bds-sign-footer">
        <div class="bds-sign-line">শ্রেণি শিক্ষকের স্বাক্ষর</div>
        <div class="bds-sign-line">বই বিতরণকারীর স্বাক্ষর</div>
        <div class="bds-sign-line">প্রধান শিক্ষক / অধ্যক্ষ</div>
    </div>
</div>

<!-- Quick Pending Book Picker Modal (Screen Only) -->
<div class="modal fade no-print" id="bdsBookPickerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title fw-bold text-dark">
                    <i class="fa-solid fa-book text-danger me-1"></i> যে বইগুলো <u>বাকি আছে</u> সেগুলোতে ক্লিক করুন
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="small text-muted mb-2">শিক্ষার্থী: <b class="text-dark" id="bdsModalStudentName"></b></div>
                <div id="bdsModalChipsWrap" class="mb-2"></div>
                <div class="small text-muted mt-2">
                    <i class="fa-solid fa-circle-info me-1"></i> যে বইগুলো বাকি আছে সেগুলো লাল রঙের হবে এবং মোট বই থেকে বাকি বই বাদ দিয়ে <b>কয়টি বই নিল</b> ঘরটি স্বয়ংক্রিয়ভাবে হিসাব হবে।
                </div>
            </div>
            <div class="modal-footer py-2 d-flex justify-content-between">
                <button type="button" class="btn btn-sm btn-outline-success fw-bold" onclick="bdsModalClearAllPending()">
                    <i class="fa-solid fa-check me-1"></i> কোনো বই বাকি নেই (সব পেয়েছে)
                </button>
                <button type="button" class="btn btn-sm btn-primary fw-bold" data-bs-dismiss="modal">সম্পন্ন</button>
            </div>
        </div>
    </div>
</div>

<script>
const bdsClassBookMap   = <?php echo json_encode($js_book_map, JSON_UNESCAPED_UNICODE); ?>;
const bdsFilteredPhones = <?php echo json_encode($filtered_phones_list); ?>;
const bdsTodayIso       = <?php echo json_encode(date('Y-m-d')); ?>;

let bdsActivePickerSid = 0;
let bdsActivePickerCid = 0;

function bdsSplitBooks(raw) {
    if (!raw || !raw.trim()) return [];
    return raw.split(/[,;|\r\n]+/).map(function (s) { return s.trim(); }).filter(function (s) {
        return s !== '' && ['নাই', 'নেই', 'none', 'nil', '-'].indexOf(s.toLowerCase()) === -1;
    });
}

function bdsOnRowChange(sid) {
    const tr = document.querySelector('tr[data-bds-row="' + sid + '"]');
    if (!tr) return;
    const totInp  = tr.querySelector('.bds-inp-total');
    const recInp  = tr.querySelector('.bds-inp-received');
    const pendInp = tr.querySelector('.bds-inp-pending');
    const dateInp = tr.querySelector('.bds-inp-date');
    const badge   = tr.querySelector('.bds-status-badge');
    const prtRec  = tr.querySelector('.bds-print-rec');
    const prtPend = tr.querySelector('.bds-print-pend');

    const tot  = Math.max(0, parseInt(totInp ? totInp.value : '0', 10) || 0);
    const rec  = Math.max(0, parseInt(recInp ? recInp.value : '0', 10) || 0);
    const pendList = bdsSplitBooks(pendInp ? pendInp.value : '');

    let status = 'Not Given';
    if (rec <= 0 && pendList.length === 0) {
        status = 'Not Given';
    } else if (pendList.length > 0 || (tot > 0 && rec < tot)) {
        status = 'Partial';
    } else if (rec > 0) {
        status = 'Complete';
    }

    if ((status === 'Complete' || (status === 'Partial' && rec > 0)) && dateInp && !dateInp.value) {
        dateInp.value = bdsTodayIso;
    }

    if (badge) {
        badge.className = 'badge bds-status-badge ' + (status === 'Complete' ? 'bg-success' : (status === 'Partial' ? 'bg-warning text-dark' : 'bg-secondary'));
        badge.textContent = status === 'Complete' ? 'সম্পূর্ণ' : (status === 'Partial' ? 'বাকি আছে' : 'নেয়নি');
    }
    if (prtRec) {
        prtRec.textContent = (rec > 0 || status === 'Complete') ? String(rec) : '';
    }
    if (prtPend) {
        prtPend.textContent = pendList.length > 0 ? pendList.join(', ') : (status === 'Complete' ? 'বাকি নেই (সম্পূর্ণ)' : '');
    }
}

function bdsMarkRowFull(sid) {
    const tr = document.querySelector('tr[data-bds-row="' + sid + '"]');
    if (!tr) return;
    const cid     = parseInt(tr.getAttribute('data-cls-id') || '0', 10);
    const totInp  = tr.querySelector('.bds-inp-total');
    const recInp  = tr.querySelector('.bds-inp-received');
    const pendInp = tr.querySelector('.bds-inp-pending');
    const dateInp = tr.querySelector('.bds-inp-date');

    let tot = parseInt(totInp ? totInp.value : '0', 10) || 0;
    if (tot <= 0 && bdsClassBookMap[cid] && bdsClassBookMap[cid].total > 0) {
        tot = bdsClassBookMap[cid].total;
        if (totInp) totInp.value = tot;
    }
    if (tot <= 0) {
        tot = 1;
        if (totInp) totInp.value = 1;
    }
    if (recInp) recInp.value = tot;
    if (pendInp) pendInp.value = '';
    if (dateInp && !dateInp.value) dateInp.value = bdsTodayIso;
    bdsOnRowChange(sid);
}

function bdsMarkAllFullSet() {
    const rows = document.querySelectorAll('tr[data-bds-row]');
    if (!rows.length) return;
    if (!confirm('তালিকার সকল শিক্ষার্থীর জন্য "সম্পূর্ণ বই পেয়েছে" বসানো হবে। এরপর নিচে Save বাটনে ক্লিক করে সংরক্ষণ করবেন। নিশ্চিত?')) {
        return;
    }
    rows.forEach(function (tr) {
        const sid = parseInt(tr.getAttribute('data-bds-row'), 10);
        bdsMarkRowFull(sid);
    });
}

function bdsApplyBulkTotalBooks() {
    const inp = document.getElementById('bdsBulkTotalInp');
    const val = parseInt(inp ? inp.value : '', 10);
    if (isNaN(val) || val < 0) {
        alert('অনুগ্রহ করে মোট বই সংখ্যা লিখুন।');
        return;
    }
    document.querySelectorAll('tr[data-bds-row]').forEach(function (tr) {
        const totInp = tr.querySelector('.bds-inp-total');
        if (totInp) totInp.value = val;
        bdsOnRowChange(parseInt(tr.getAttribute('data-bds-row'), 10));
    });
}

function bdsOpenBookPicker(sid, cid, stuName) {
    bdsActivePickerSid = sid;
    bdsActivePickerCid = cid;
    document.getElementById('bdsModalStudentName').textContent = stuName || '';

    const tr = document.querySelector('tr[data-bds-row="' + sid + '"]');
    const pendInp = tr ? tr.querySelector('.bds-inp-pending') : null;
    const currentPending = bdsSplitBooks(pendInp ? pendInp.value : '');
    const lowerSet = new Set(currentPending.map(function (b) { return b.toLowerCase(); }));

    const books = (bdsClassBookMap[cid] && bdsClassBookMap[cid].books) ? bdsClassBookMap[cid].books : [];
    const wrap = document.getElementById('bdsModalChipsWrap');
    wrap.innerHTML = '';

    books.forEach(function (bName) {
        const btn = document.createElement('span');
        const isPend = lowerSet.has(bName.toLowerCase());
        btn.className = 'bds-book-chip' + (isPend ? ' active-pending' : '');
        btn.setAttribute('data-book-name', bName);
        btn.innerHTML = (isPend ? '<i class="fa-solid fa-circle-exclamation"></i> ' : '<i class="fa-regular fa-square"></i> ') + bName;
        btn.addEventListener('click', function () {
            bdsToggleModalBookChip(btn);
        });
        wrap.appendChild(btn);
    });

    if (window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('bdsBookPickerModal')).show();
    }
}

function bdsToggleModalBookChip(chipEl) {
    const isNowPend = !chipEl.classList.contains('active-pending');
    const bName = chipEl.getAttribute('data-book-name');
    chipEl.classList.toggle('active-pending', isNowPend);
    chipEl.innerHTML = (isNowPend ? '<i class="fa-solid fa-circle-exclamation"></i> ' : '<i class="fa-regular fa-square"></i> ') + bName;
    bdsSyncPickerToRow();
}

function bdsModalClearAllPending() {
    document.querySelectorAll('#bdsModalChipsWrap .bds-book-chip').forEach(function (chip) {
        const bName = chip.getAttribute('data-book-name');
        chip.classList.remove('active-pending');
        chip.innerHTML = '<i class="fa-regular fa-square"></i> ' + bName;
    });
    bdsMarkRowFull(bdsActivePickerSid);
    if (window.bootstrap && window.bootstrap.Modal) {
        window.bootstrap.Modal.getOrCreateInstance(document.getElementById('bdsBookPickerModal')).hide();
    }
}

function bdsSyncPickerToRow() {
    const tr = document.querySelector('tr[data-bds-row="' + bdsActivePickerSid + '"]');
    if (!tr) return;
    const selectedPending = [];
    document.querySelectorAll('#bdsModalChipsWrap .bds-book-chip.active-pending').forEach(function (c) {
        selectedPending.push(c.getAttribute('data-book-name'));
    });

    const totInp  = tr.querySelector('.bds-inp-total');
    const recInp  = tr.querySelector('.bds-inp-received');
    const pendInp = tr.querySelector('.bds-inp-pending');

    if (pendInp) {
        pendInp.value = selectedPending.join(', ');
    }
    let tot = parseInt(totInp ? totInp.value : '0', 10) || 0;
    if (tot <= 0 && bdsClassBookMap[bdsActivePickerCid] && bdsClassBookMap[bdsActivePickerCid].total > 0) {
        tot = bdsClassBookMap[bdsActivePickerCid].total;
        if (totInp) totInp.value = tot;
    }
    if (tot > 0 && recInp) {
        recInp.value = Math.max(0, tot - selectedPending.length);
    }
    bdsOnRowChange(bdsActivePickerSid);
}

function bdsSubmitAllRows() {
    const form = document.getElementById('bdsSaveForm');
    const jsonField = document.getElementById('bdsPayloadJson');
    if (!form || !jsonField) return;

    const payload = {};
    document.querySelectorAll('tr[data-bds-row]').forEach(function (tr) {
        const sid = tr.getAttribute('data-bds-row');
        const totInp  = tr.querySelector('.bds-inp-total');
        const recInp  = tr.querySelector('.bds-inp-received');
        const pendInp = tr.querySelector('.bds-inp-pending');
        const dateInp = tr.querySelector('.bds-inp-date');
        const remInp  = tr.querySelector('.bds-inp-remarks');

        payload[sid] = {
            student_id: parseInt(sid, 10),
            total_books: totInp ? (parseInt(totInp.value, 10) || 0) : 0,
            books_received: recInp ? (parseInt(recInp.value, 10) || 0) : 0,
            pending_books: pendInp ? pendInp.value.trim() : '',
            distribution_date: dateInp ? dateInp.value : '',
            remarks: remInp ? remInp.value.trim() : ''
        };
    });

    jsonField.value = JSON.stringify(payload);
    form.submit();
}

function bdsPrintSheet(blankMode) {
    if (blankMode) {
        document.body.classList.add('bds-blank-print-mode');
    } else {
        document.body.classList.remove('bds-blank-print-mode');
    }
    window.print();
    setTimeout(function () {
        document.body.classList.remove('bds-blank-print-mode');
    }, 600);
}

function bdsCopyFilteredPhones(btn) {
    if (!bdsFilteredPhones || !bdsFilteredPhones.length) return;
    const txt = bdsFilteredPhones.join(', ');
    const done = function () {
        const orig = btn.getAttribute('data-orig') || btn.innerHTML;
        if (!btn.getAttribute('data-orig')) btn.setAttribute('data-orig', orig);
        btn.classList.replace('btn-outline-primary', 'btn-success');
        btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> কপি হয়েছে (' + bdsFilteredPhones.length + ' টি)!';
        setTimeout(function () {
            btn.classList.replace('btn-success', 'btn-outline-primary');
            btn.innerHTML = orig;
        }, 2300);
    };
    const fallback = function () {
        const ta = document.createElement('textarea');
        ta.value = txt;
        ta.style.position = 'fixed';
        ta.style.top = '-9999px';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
        done();
    };
    if (navigator.clipboard && navigator.clipboard.writeText && window.isSecureContext) {
        navigator.clipboard.writeText(txt).then(done).catch(fallback);
    } else {
        fallback();
    }
}

// Enter key navigation down the "কয়টি বই নিল" or "কি কি বই বাকি আছে" columns (spreadsheet feel)
document.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return;
    const t = e.target;
    if (!t || (!t.classList.contains('bds-inp-received') && !t.classList.contains('bds-inp-pending') && !t.classList.contains('bds-inp-remarks'))) {
        return;
    }
    e.preventDefault();
    const cls = t.classList.contains('bds-inp-received')
        ? '.bds-inp-received'
        : (t.classList.contains('bds-inp-pending') ? '.bds-inp-pending' : '.bds-inp-remarks');
    const all = Array.from(document.querySelectorAll(cls));
    const idx = all.indexOf(t);
    if (idx !== -1 && idx + 1 < all.length) {
        all[idx + 1].focus();
        if (all[idx + 1].select) all[idx + 1].select();
    }
});
</script>
