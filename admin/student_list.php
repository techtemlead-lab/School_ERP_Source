<?php
// admin/student_list.php - Current + Archive Student List (একই ফাইল, is_current দিয়ে আলাদা হয়)
// current_student_list  => is_current = 1 (এই মুহূর্তে যে ক্লাসে পড়ছে)
// archive_student_list  => is_current = 0 (প্রমোশনের পর আগের ক্লাসের ইতিহাস)
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/fees_period_resolver.php';
require_once __DIR__ . '/../config/sms.php';
if (!sp_module_enabled('student')) {
    echo '<div class="alert alert-warning">Student মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}

$is_archive = ($page === 'archive_student_list');
$list_page_slug = $is_archive ? 'archive_student_list' : 'current_student_list';

if (function_exists('perm_require_page')) {
    perm_require_page($pdo, $list_page_slug);
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, $list_page_slug)) {
    include __DIR__ . '/access_denied.php';
    return;
}

$stl_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, $list_page_slug) : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, $list_page_slug, 'add'));
$stl_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, $list_page_slug) : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, $list_page_slug, 'edit'));
$stl_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, $list_page_slug) : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, $list_page_slug, 'delete'));

// Self-heal required columns on students
$stl_cols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
if (!in_array('is_current', $stl_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN is_current TINYINT(1) NOT NULL DEFAULT 1");
}
if (!in_array('promoted_from_id', $stl_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN promoted_from_id INT NULL DEFAULT NULL AFTER is_current");
}
if (!in_array('group_id', $stl_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN group_id INT NULL AFTER section_id");
}
if (!in_array('optional_subject_id', $stl_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN optional_subject_id INT NULL AFTER group_id");
}
$sl_has_hostel = function_exists('sp_module_enabled') && sp_module_enabled('hostel');
if ($sl_has_hostel) {
    require_once __DIR__ . '/../config/hostel_helpers.php';
    hostel_ensure_tables($pdo);
} elseif (!in_array('is_hostel_student', $stl_cols, true)) {
    $pdo->exec("ALTER TABLE students ADD COLUMN is_hostel_student TINYINT(1) NOT NULL DEFAULT 0");
}

$stl_err = $_SESSION['stl_err'] ?? '';
$stl_msg = $_SESSION['stl_msg'] ?? '';
unset($_SESSION['stl_err'], $_SESSION['stl_msg']);

// -----------------------------------------------------------
// Delete Handler
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_student'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['stl_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$stl_can_delete) {
        $_SESSION['stl_err'] = 'আপনার শিক্ষার্থী মুছে ফেলার অনুমতি নেই।';
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !branch_student_ok($pdo, $id)) {
            $_SESSION['stl_err'] = 'শিক্ষার্থী আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $del_stu_row = $pdo->prepare("SELECT name_en, student_id, roll_no FROM students WHERE id = ?");
            $del_stu_row->execute([$id]);
            $del_stu = $del_stu_row->fetch();
            $pdo->prepare("DELETE FROM students WHERE id = ?")->execute([$id]);
            $_SESSION['stl_msg'] = 'শিক্ষার্থীর তথ্য মুছে ফেলা হয়েছে।';
            if ($del_stu) {
                sec_log_activity($pdo, 'Student', 'Delete', "শিক্ষার্থী মুছে ফেলা হয়েছে: {$del_stu['name_en']} ({$del_stu['student_id']}, Roll: {$del_stu['roll_no']})");
            }
        }
    }
    header('Location: index.php?page=' . $list_page_slug);
    exit();
}

// Batch Update Rolls Handler (Inline editable Roll No + Auto Serial Roll on Student List)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_bulk_rolls'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['stl_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$stl_can_edit) {
        $_SESSION['stl_err'] = 'আপনার শিক্ষার্থীর রোল পরিবর্তন করার অনুমতি নেই।';
    } else {
        $posted_rolls = (array) ($_POST['rolls'] ?? []);
        $updated_rolls = 0;
        if ($posted_rolls) {
            try {
                $pdo->beginTransaction();
                $upd_roll_st = $pdo->prepare("UPDATE students SET roll_no = ? WHERE id = ?");
                foreach ($posted_rolls as $sid_raw => $rval) {
                    $sid = (int) $sid_raw;
                    $roll_clean = trim((string) $rval);
                    if ($sid <= 0 || $roll_clean === '' || !branch_student_ok($pdo, $sid)) {
                        continue;
                    }
                    $upd_roll_st->execute([mb_substr($roll_clean, 0, 20), $sid]);
                    $updated_rolls++;
                }
                $pdo->commit();
                if ($updated_rolls > 0) {
                    $_SESSION['stl_msg'] = "{$updated_rolls} জন শিক্ষার্থীর রোল সফলভাবে আপডেট করা হয়েছে।";
                    sec_log_activity($pdo, 'Student', 'Update', "Student List থেকে {$updated_rolls} জন শিক্ষার্থীর Roll No বাল্ক আপডেট করা হয়েছে।");
                } else {
                    $_SESSION['stl_err'] = 'কোনো রোল আপডেট করা হয়নি (রোল ঘর খালি রাখা যাবে না)।';
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[student_list update_bulk_rolls] ' . $e->getMessage());
                $_SESSION['stl_err'] = 'রোল আপডেট করতে সমস্যা হয়েছে, আবার চেষ্টা করুন।';
            }
        }
    }
    $redir = 'index.php?page=' . $list_page_slug;
    $return_qs = trim((string) ($_POST['return_qs'] ?? ''));
    if ($return_qs !== '' && strpos($return_qs, 'page=' . $list_page_slug) !== false) {
        $redir = 'index.php?' . ltrim($return_qs, '?');
    } elseif (!empty($_SERVER['HTTP_REFERER'])) {
        $refQuery = parse_url((string) $_SERVER['HTTP_REFERER'], PHP_URL_QUERY);
        if (is_string($refQuery) && strpos($refQuery, 'page=' . $list_page_slug) !== false) {
            $redir = 'index.php?' . $refQuery;
        }
    }
    header('Location: ' . $redir);
    exit();
}

// Toggle Hostel Student Mark Handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_hostel_student'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['stl_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$stl_can_edit) {
        $_SESSION['stl_err'] = 'আপনার শিক্ষার্থীর তথ্য পরিবর্তন করার অনুমতি নেই।';
    } else {
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id || !branch_student_ok($pdo, $id)) {
            $_SESSION['stl_err'] = 'শিক্ষার্থী আপনার Branch-এ পাওয়া যায়নি।';
        } else {
            $curSt = $pdo->prepare("SELECT name_en, COALESCE(is_hostel_student, 0) AS is_hostel_student FROM students WHERE id = ? LIMIT 1");
            $curSt->execute([$id]);
            $stuRow = $curSt->fetch(PDO::FETCH_ASSOC);
            if ($stuRow) {
                $nextFlag = ((int) $stuRow['is_hostel_student'] === 1) ? 0 : 1;
                $pdo->prepare("UPDATE students SET is_hostel_student = ? WHERE id = ?")->execute([$nextFlag, $id]);
                $_SESSION['stl_msg'] = $stuRow['name_en'] . ($nextFlag ? ' কে Hostel শিক্ষার্থী হিসেবে মার্ক করা হয়েছে।' : ' কে Hostel তালিকা থেকে সরানো হয়েছে।');
            }
        }
    }
    $redir = 'index.php?page=' . $list_page_slug;
    if (!empty($_SERVER['HTTP_REFERER'])) {
        $refQuery = parse_url((string) $_SERVER['HTTP_REFERER'], PHP_URL_QUERY);
        if (is_string($refQuery) && strpos($refQuery, 'page=' . $list_page_slug) !== false) {
            $redir = 'index.php?' . $refQuery;
        }
    }
    header('Location: ' . $redir);
    exit();
}

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name, has_group FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll();
$class_has_group_map = [];
foreach ($classes as $c) { $class_has_group_map[(int) $c['id']] = (int) ($c['has_group'] ?? 0); }

$groups_all = $pdo->query("SELECT id, class_id, TRIM(group_name) AS group_name FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();
$groups     = $pdo->query("SELECT MIN(id) AS id, TRIM(group_name) AS group_name FROM academic_groups WHERE status = 'Active' GROUP BY TRIM(group_name) ORDER BY group_name ASC")->fetchAll();

$sh_w = []; $sh_p = []; branch_apply_filter($sh_w, $sh_p);
$sh_st = $pdo->prepare("SELECT id, shift_name FROM academic_shifts" . ($sh_w ? ' WHERE ' . implode(' AND ', $sh_w) : '') . " ORDER BY shift_name ASC");
$sh_st->execute($sh_p);
$shifts = $sh_st->fetchAll();

$sec_w = []; $sec_p = []; branch_apply_filter($sec_w, $sec_p, 'academic_sections.branch_id');
$sec_st = $pdo->prepare(
    "SELECT academic_sections.id, academic_sections.section_name, academic_sections.class_id, academic_classes.class_name
     FROM academic_sections
     LEFT JOIN academic_classes ON academic_classes.id = academic_sections.class_id"
    . ($sec_w ? ' WHERE ' . implode(' AND ', $sec_w) : '')
    . " ORDER BY academic_sections.section_name ASC"
);
$sec_st->execute($sec_p);
$sections_all = $sec_st->fetchAll();

function slv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

// -----------------------------------------------------------
// Filters
// -----------------------------------------------------------
$f_session = $_GET['f_session'] ?? 'All';
$f_class   = $_GET['f_class'] ?? 'All';
$f_group   = $_GET['f_group'] ?? 'All';
$f_shift   = $_GET['f_shift'] ?? 'All';
$f_section = $_GET['f_section'] ?? 'All';
$f_name    = trim($_GET['f_name'] ?? '');
$f_sid     = trim($_GET['f_sid'] ?? '');
$f_roll    = trim($_GET['f_roll'] ?? '');
$f_device  = trim($_GET['f_device'] ?? '');
$f_finger  = trim($_GET['f_finger'] ?? '');
$f_phone   = trim($_GET['f_phone'] ?? '');
$f_dob      = trim($_GET['f_dob'] ?? '');
$f_status   = $_GET['f_status'] ?? 'All';
$f_stu_type = $_GET['f_stu_type'] ?? 'All';
if (!in_array($f_stu_type, ['All', 'New', 'Old'], true)) { $f_stu_type = 'All'; }
$f_hostel   = $_GET['f_hostel'] ?? 'All';

// Section ড্রপডাউন — academic_sections-এ প্রতিটা Class-এর জন্য আলাদা রো থাকে,
// তাই একই নামের Section (যেমন "Tista") একাধিক Class-এ থাকলে আগে ড্রপডাউনে
// অনেকবার একই নামে দেখাত, কোনটা কোন Class বোঝার উপায় ছিল না। এখন থেকে:
// একটা নির্দিষ্ট Class ফিল্টার করা থাকলে শুধু সেই Class-এর Section-গুলোই
// দেখাবে (তখন ডুপ্লিকেট নামও আসবে না); "All" থাকলে প্রতিটার পাশে Class-এর
// নাম বসিয়ে দেওয়া হয়, যাতে একই নাম হলেও আলাদা করে চেনা যায়।
if ($f_class !== 'All') {
    $sections = array_values(array_filter($sections_all, fn($s) => (string) $s['class_id'] === (string) $f_class));
    $f_class_has_group = !empty($class_has_group_map[(int) $f_class]);
    if (!$f_class_has_group) {
        $f_group = 'All';
        $groups_for_filter = [];
    } else {
        $groups_for_filter = array_values(array_filter($groups_all, fn($g) => (string) $g['class_id'] === (string) $f_class));
    }
} else {
    $sections = $sections_all;
    $f_class_has_group = true;
    $groups_for_filter = $groups;
}

$where = [];
$params = [];
$where[] = 'students.is_current = ?';
$params[] = $is_archive ? 0 : 1;
if ($f_session !== 'All') { $where[] = 'students.session_id = ?'; $params[] = (int) $f_session; }
if ($f_class !== 'All')   { $where[] = 'students.class_id = ?'; $params[] = (int) $f_class; }
if ($f_group !== 'All') {
    // f_group = গ্রুপের নাম (আগের লিংকে সংখ্যা/id থাকলে সেটা থেকে নাম বের করা হয়) — ওই নামের সব Class-এর গ্রুপ id ধরে ফিল্টার
    $fg_name = $f_group;
    if (ctype_digit((string) $f_group)) {
        $fg_q = $pdo->prepare("SELECT TRIM(group_name) FROM academic_groups WHERE id = ?");
        $fg_q->execute([(int) $f_group]);
        $fg_name = (string) ($fg_q->fetchColumn() ?: '');
    }
    if ($f_class !== 'All') {
        $fg_ids = $pdo->prepare("SELECT id FROM academic_groups WHERE TRIM(group_name) = ? AND class_id = ?");
        $fg_ids->execute([$fg_name, (int) $f_class]);
    } else {
        $fg_ids = $pdo->prepare("SELECT id FROM academic_groups WHERE TRIM(group_name) = ?");
        $fg_ids->execute([$fg_name]);
    }
    $fg_ids = array_map('intval', $fg_ids->fetchAll(PDO::FETCH_COLUMN));
    if ($fg_ids) {
        $where[] = 'students.group_id IN (' . implode(',', $fg_ids) . ')';
    } else {
        $where[] = '1 = 0';
    }
    $f_group = $fg_name;
}
if ($f_shift !== 'All')   { $where[] = 'students.shift_id = ?'; $params[] = (int) $f_shift; }
if ($f_section !== 'All') { $where[] = 'students.section_id = ?'; $params[] = (int) $f_section; }
if ($f_name !== '')   { $where[] = 'students.name_en LIKE ?'; $params[] = "%$f_name%"; }
if ($f_sid !== '')    { $where[] = 'students.student_id LIKE ?'; $params[] = "%$f_sid%"; }
if ($f_roll !== '')   { $where[] = 'students.roll_no LIKE ?'; $params[] = "%$f_roll%"; }
if ($f_device !== '') { $where[] = 'students.device_serial LIKE ?'; $params[] = "%$f_device%"; }
if ($f_finger !== '') { $where[] = 'students.tracking_id LIKE ?'; $params[] = "%$f_finger%"; }
if ($f_phone !== '')  { $where[] = 'students.guardian_phone LIKE ?'; $params[] = "%$f_phone%"; }
if ($f_dob !== '')    { $where[] = 'students.dob = ?'; $params[] = $f_dob; }
$stl_is_old_sql = fc_student_type_sql_expr('students');
if ($f_status !== 'All') { $where[] = 'students.status = ?'; $params[] = $f_status; }
if ($f_stu_type === 'New') {
    $where[] = "NOT {$stl_is_old_sql}";
} elseif ($f_stu_type === 'Old') {
    $where[] = $stl_is_old_sql;
}
if ($sl_has_hostel && $f_hostel === 'Hostel') {
    $where[] = "(COALESCE(students.is_hostel_student, 0) = 1 OR EXISTS (SELECT 1 FROM hostel_allocations ha WHERE ha.student_id = students.id AND ha.status = 'Active'))";
} elseif ($sl_has_hostel && $f_hostel === 'Non-Hostel') {
    $where[] = "(COALESCE(students.is_hostel_student, 0) = 0 AND NOT EXISTS (SELECT 1 FROM hostel_allocations ha WHERE ha.student_id = students.id AND ha.status = 'Active'))";
}
branch_apply_filter($where, $params, 'students.branch_id'); // লগইন করা branch অনুযায়ী স্টুডেন্ট ফিল্টার

$hostelSelectCol = $sl_has_hostel
    ? ", (SELECT CONCAT(hb.name, ' · R-', hr.room_no, ' · ', hbd.bed_label)
          FROM hostel_allocations ha
          LEFT JOIN hostel_buildings hb ON hb.id = ha.building_id
          LEFT JOIN hostel_rooms hr ON hr.id = ha.room_id
          LEFT JOIN hostel_beds hbd ON hbd.id = ha.bed_id
          WHERE ha.student_id = students.id AND ha.status = 'Active' LIMIT 1) AS hostel_seat_label"
    : ", NULL AS hostel_seat_label";

$sql = "SELECT students.*, academic_sessions.session_name, academic_classes.class_name, academic_groups.group_name,
               academic_shifts.shift_name, academic_sections.section_name, opt_sub.subject_name AS optional_subject_name,
               {$stl_is_old_sql} AS is_old_student
               $hostelSelectCol
        FROM students
        LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
        LEFT JOIN academic_classes ON academic_classes.id = students.class_id
        LEFT JOIN academic_groups ON academic_groups.id = students.group_id
        LEFT JOIN academic_shifts ON academic_shifts.id = students.shift_id
        LEFT JOIN academic_sections ON academic_sections.id = students.section_id
        LEFT JOIN academic_subjects opt_sub ON opt_sub.id = students.optional_subject_id";
if ($where) $sql .= " WHERE " . implode(' AND ', $where);
// আগে "সর্বশেষ যোগ করা স্টুডেন্ট আগে" (students.id DESC) সাজানো হতো, তাই Roll No
// কলামে ১, ২, ৩... ক্রমানুসারে না এসে এলোমেলো দেখাত। এখন Class > Section > Roll No
// (সংখ্যা হিসেবে, টেক্সট হিসেবে না — নাহলে "10" আসত "2"-এর আগে) অনুযায়ী সাজানো হয়,
// যাতে প্রতিটা Class/Section-এর মধ্যে Roll ক্রমানুসারে দেখা যায়।
$sql .= " ORDER BY students.class_id ASC, students.section_id ASC, CAST(students.roll_no AS UNSIGNED) ASC, students.id ASC";

// Pagination — আগে শুধু প্রথম ৫০ জন দেখাত, পরের পেজে যাওয়ার উপায় ছিল না
$is_print_all = tprint_is_print_all();
$per_page_opts = [25, 50, 100, 200];
$per_page = (int) ($_GET['per'] ?? 50);
if (!in_array($per_page, $per_page_opts, true)) $per_page = 50;
$cur_page = max(1, (int) ($_GET['p'] ?? 1));

// টোটাল গণনা (একই ফিল্টার সহ, কিন্তু LIMIT ছাড়া)
$hostelCountExpr = $sl_has_hostel
    ? "SUM(CASE WHEN COALESCE(is_hostel_student, 0) = 1 OR EXISTS (SELECT 1 FROM hostel_allocations ha WHERE ha.student_id = students.id AND ha.status = 'Active') THEN 1 ELSE 0 END) AS hostel_count,"
    : "0 AS hostel_count,";
$count_sql = "SELECT
        SUM(CASE WHEN gender = 'Male' THEN 1 ELSE 0 END) AS male_count,
        SUM(CASE WHEN gender = 'Female' THEN 1 ELSE 0 END) AS female_count,
        SUM(CASE WHEN {$stl_is_old_sql} THEN 1 ELSE 0 END) AS old_count,
        SUM(CASE WHEN NOT {$stl_is_old_sql} THEN 1 ELSE 0 END) AS new_count,
        $hostelCountExpr
        COUNT(*) AS total_count
    FROM students";
if ($where) $count_sql .= " WHERE " . implode(' AND ', $where);
$count_stmt = $pdo->prepare($count_sql);
$count_stmt->execute($params);
$counts = $count_stmt->fetch();
$total_count = (int) ($counts['total_count'] ?? 0);
$total_pages = max(1, (int) ceil($total_count / $per_page));
if ($cur_page > $total_pages) $cur_page = $total_pages;
$offset = $is_print_all ? 0 : (($cur_page - 1) * $per_page);

if ($is_print_all) {
    $stmt = $pdo->prepare($sql . " LIMIT 5000 OFFSET 0");
} else {
    $stmt = $pdo->prepare($sql . " LIMIT " . (int) $per_page . " OFFSET " . (int) $offset);
}
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Fallback: fetch Optional subjects from exam_eligibility when students.optional_subject_id is not set
$opt_elig_map = [];
$missing_opt_ids = [];
foreach ($rows as $r) {
    if (empty($r['optional_subject_name'])) {
        $missing_opt_ids[] = (int) $r['id'];
    }
}
if ($missing_opt_ids) {
    try {
        $in_m = implode(',', array_unique($missing_opt_ids));
        $oe_st = $pdo->query(
            "SELECT DISTINCT ee.student_id, sub.subject_name
             FROM exam_eligibility ee
             INNER JOIN academic_subjects sub ON sub.id = ee.subject_id
             WHERE ee.student_id IN ($in_m) AND ee.is_eligible = 1 AND sub.subject_type = 'Optional'
             ORDER BY sub.subject_name ASC"
        );
        foreach ($oe_st->fetchAll() as $oe) {
            $opt_elig_map[(int) $oe['student_id']][] = $oe['subject_name'];
        }
    } catch (Throwable $e) { /* exam_eligibility table may not exist yet */ }
}

// ফিল্টারকৃত সকল শিক্ষার্থীর বৈধ মোবাইল নম্বর (সব পেজ মিলিয়ে, এক ক্লিকে ক্লাস-ওয়াইজ বা ফিল্টার-ওয়াইজ কপি করার জন্য)
$stl_copy_phones = [];
try {
    $stl_ph_cols = ['students.guardian_phone', 'students.mobile'];
    if (in_array('father_phone', $stl_cols, true)) { $stl_ph_cols[] = 'students.father_phone'; }
    if (in_array('mother_phone', $stl_cols, true)) { $stl_ph_cols[] = 'students.mother_phone'; }
    $stl_ph_sql = "SELECT " . implode(', ', $stl_ph_cols) . " FROM students" . ($where ? (' WHERE ' . implode(' AND ', $where)) : '')
        . " ORDER BY students.class_id ASC, students.section_id ASC, CAST(students.roll_no AS UNSIGNED) ASC, students.id ASC LIMIT 5000";
    $stl_ph_st = $pdo->prepare($stl_ph_sql);
    $stl_ph_st->execute($params);
    $stl_seen_ph = [];
    foreach ($stl_ph_st->fetchAll(PDO::FETCH_ASSOC) as $prow) {
        foreach (['guardian_phone', 'mobile', 'father_phone', 'mother_phone'] as $pf) {
            $loc11 = sms_phone_to_local11((string) ($prow[$pf] ?? ''));
            if ($loc11 !== '') {
                $stl_seen_ph[$loc11] = true;
                break;
            }
        }
    }
    $stl_copy_phones = array_keys($stl_seen_ph);
} catch (Throwable $e) {
    $stl_copy_phones = [];
}

// প্রিন্ট হেডারের জন্য সক্রিয় ফিল্টারের সারাংশ
$stl_find = function (array $list, $id, string $col): string {
    foreach ($list as $item) {
        if ((string) $item['id'] === (string) $id) { return (string) $item[$col]; }
    }
    return '';
};
$stl_parts = [];
if ($f_session !== 'All') { $stl_parts[] = 'Session: ' . ($stl_find($sessions, $f_session, 'session_name') ?: $f_session); }
if ($f_class !== 'All')   { $stl_parts[] = 'Class: ' . ($stl_find($classes, $f_class, 'class_name') ?: $f_class); }
if ($f_group !== 'All')   { $stl_parts[] = 'Group: ' . $f_group; }
if ($f_shift !== 'All')   { $stl_parts[] = 'Shift: ' . ($stl_find($shifts, $f_shift, 'shift_name') ?: $f_shift); }
if ($f_section !== 'All') { $stl_parts[] = 'Section: ' . ($stl_find($sections_all, $f_section, 'section_name') ?: $f_section); }
if ($f_name !== '')       { $stl_parts[] = 'Name: ' . $f_name; }
if ($f_sid !== '')        { $stl_parts[] = 'ID: ' . $f_sid; }
if ($f_roll !== '')       { $stl_parts[] = 'Roll: ' . $f_roll; }
if ($f_phone !== '')      { $stl_parts[] = 'Phone: ' . $f_phone; }
if ($f_dob !== '')        { $stl_parts[] = 'DOB: ' . $f_dob; }
if ($f_status !== 'All')  { $stl_parts[] = 'Status: ' . $f_status; }
if ($f_stu_type === 'New') {
    $stl_parts[] = 'Type: New Student (নতুন ভর্তি)';
} elseif ($f_stu_type === 'Old') {
    $stl_parts[] = 'Type: Old Student (পুরাতন)';
}
$stl_parts[] = 'Total: ' . $total_count
    . ' (New: ' . (int) ($counts['new_count'] ?? 0) . ', Old: ' . (int) ($counts['old_count'] ?? 0)
    . ' | Male: ' . (int) ($counts['male_count'] ?? 0) . ', Female: ' . (int) ($counts['female_count'] ?? 0) . ')';
$stl_sub = implode(' | ', $stl_parts);

// পেজ লিংকে বর্তমান ফিল্টারগুলো ধরে রাখা
function stl_page_url(int $pg): string {
    $q = $_GET;
    unset($q['print_all'], $q['print_orient']);
    $q['p'] = $pg;
    return 'index.php?' . htmlspecialchars(http_build_query($q), ENT_QUOTES, 'UTF-8');
}
function stl_type_url(string $type): string {
    $q = $_GET;
    unset($q['print_all'], $q['print_orient'], $q['p']);
    $q['page'] = $q['page'] ?? 'current_student_list';
    $q['f_stu_type'] = $type;
    return 'index.php?' . htmlspecialchars(http_build_query($q), ENT_QUOTES, 'UTF-8');
}
?>
<?php echo tprint_page_css('landscape', 9); ?>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, $is_archive ? 'Archive Student List' : 'Current Student List', $stl_sub); ?>
    <?php if ($stl_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($stl_msg); ?></div><?php endif; ?>
    <?php if ($stl_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($stl_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <?php if (!$is_archive && $stl_can_add): ?>
            <a href="index.php?page=student_admission" class="btn btn-success no-print"><i class="fa-solid fa-plus"></i></a>
        <?php else: ?>
            <span class="no-print"></span>
        <?php endif; ?>
        <div class="d-flex gap-3 flex-wrap align-items-center">
            <span class="text-primary fw-bold"><i class="fa-solid fa-user-plus"></i> নতুন ভর্তি (New) : <?php echo (int) ($counts['new_count'] ?? 0); ?></span>
            <span class="text-warning-emphasis fw-bold"><i class="fa-solid fa-user-clock"></i> পুরাতন (Old) : <?php echo (int) ($counts['old_count'] ?? 0); ?></span>
            <span class="text-info fw-bold"><i class="fa-solid fa-person"></i> Total Male : <?php echo (int) ($counts['male_count'] ?? 0); ?></span>
            <span class="text-success fw-bold"><i class="fa-solid fa-person-dress"></i> Total Female : <?php echo (int) ($counts['female_count'] ?? 0); ?></span>
            <?php if ($sl_has_hostel): ?>
                <span class="text-primary fw-bold"><i class="fa-solid fa-bed"></i> Total Hostel : <?php echo (int) ($counts['hostel_count'] ?? 0); ?></span>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if (!$is_archive && sp_page_enabled('student_book_distribution') && perm_page_allowed($pdo, 'student_book_distribution')):
                $bdsLinkQs = ['page' => 'student_book_distribution'];
                if ($f_session !== 'All') { $bdsLinkQs['f_session'] = $f_session; }
                if ($f_class !== 'All')   { $bdsLinkQs['f_class']   = $f_class; }
                if ($f_shift !== 'All')   { $bdsLinkQs['f_shift']   = $f_shift; }
                if ($f_section !== 'All') { $bdsLinkQs['f_section'] = $f_section; }
            ?>
            <a href="index.php?<?php echo slv(http_build_query($bdsLinkQs)); ?>" class="btn btn-sm btn-outline-success fw-bold no-print"
               title="নির্বাচিত ক্লাসের বই বিতরণ শিট ওপেন করুন">
                <i class="fa-solid fa-book-open-reader me-1"></i> বই বিতরণ শিট
            </a>
            <?php endif; ?>
            <?php if ($stl_copy_phones): ?>
            <button type="button" class="btn btn-sm btn-outline-primary fw-bold no-print" id="stlCopyPhonesBtn"
                    onclick="stlCopyFilteredPhones(this)"
                    title="বর্তমান ক্লাস/ফিল্টারের সকল শিক্ষার্থীর অভিভাবকের মোবাইল নম্বর এক ক্লিকে কপি করুন">
                <i class="fa-regular fa-copy me-1"></i> সকল নম্বর কপি (<?php echo count($stl_copy_phones); ?> টি)
            </button>
            <script>
            const stlFilteredPhonesList = <?php echo json_encode($stl_copy_phones); ?>;
            function stlCopyFilteredPhones(btn) {
                if (!stlFilteredPhonesList || !stlFilteredPhonesList.length) return;
                const txt = stlFilteredPhonesList.join(', ');
                const done = function () {
                    const orig = btn.getAttribute('data-orig') || btn.innerHTML;
                    if (!btn.getAttribute('data-orig')) btn.setAttribute('data-orig', orig);
                    btn.classList.remove('btn-outline-primary');
                    btn.classList.add('btn-success');
                    btn.innerHTML = '<i class="fa-solid fa-check me-1"></i> কপি হয়েছে (' + stlFilteredPhonesList.length + ' টি)!';
                    setTimeout(function () {
                        btn.classList.remove('btn-success');
                        btn.classList.add('btn-outline-primary');
                        btn.innerHTML = orig;
                    }, 2400);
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
            </script>
            <?php endif; ?>
            <span class="text-muted small no-print">Showing <?php echo $total_count ? ($offset + 1) : 0; ?>-<?php echo $offset + count($rows); ?> of <?php echo $total_count; ?> items.</span>
            <?php echo tprint_controls([
                'orient'        => 'landscape',
                'wrap'          => false,
                'print_all_url' => tprint_all_url(),
                'total_count'   => $total_count,
                'shown_count'   => count($rows),
                'is_print_all'  => $is_print_all,
                'font_px'       => 9,
            ]); ?>
        </div>
    </div>

        <!-- সারিওয়ারি Delete বাটন আগে প্রতিটা নিজের ছোট্ট &lt;form&gt;-এ মোড়ানো ছিল, আর সেই ফর্মগুলো
         থাকত নিচের টেবিলটা মোড়ানো GET ফিল্টার ফর্মের ভেতরে — অর্থাৎ ফর্মের ভেতরে ফর্ম। HTML-এ
         নেস্টেড &lt;form&gt; বৈধ না, তাই ব্রাউজার ভেতরের ফর্মটাকে বাতিল করে তার ইনপুট/বাটনগুলো
         বাইরের GET ফিল্টার ফর্মেই বসিয়ে দিত। ফলে Delete-এ ক্লিক করলে আসল POST ডিলিট রিকোয়েস্টের
         বদলে ফিল্টার ফর্মটাই (GET, action=index.php) সাবমিট হয়ে যেত — কিছুই ডিলিট হতো না।
         সমাধানঃ একটামাত্র শেয়ার্ড হিডেন ফর্ম, GET ফিল্টার ফর্মের বাইরে রাখা — প্রতিটা Delete
         বাটন এখন আলাদা ফর্ম না বানিয়ে শুধু এটাকেই JS দিয়ে সাবমিট করে। -->
    <form method="POST" id="wcRowActionForm" style="display:none">
        <input type="hidden" name="csrf_token" id="wcRowActionCsrf" value="<?php echo htmlspecialchars(csrf_token()); ?>">
        <input type="hidden" name="id" id="wcRowActionId" value="">
    </form>
    <script>
    function wcRowAction(url, field, id, confirmMsg) {
        if (confirmMsg && !window.confirm(confirmMsg)) return false;
        var f = document.getElementById('wcRowActionForm');
        f.setAttribute('action', url);
        document.getElementById('wcRowActionId').value = id;
        var old = f.querySelector('input[data-dyn-field]');
        if (old) old.parentNode.removeChild(old);
        var fld = document.createElement('input');
        fld.type = 'hidden'; fld.name = field; fld.value = '1'; fld.setAttribute('data-dyn-field', '1');
        f.appendChild(fld);
        f.submit();
        return false;
    }
    </script>
    <form method="POST" id="stlBulkRollForm" action="index.php?page=<?php echo $list_page_slug; ?>" style="display:none">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="update_bulk_rolls" value="1">
        <input type="hidden" name="return_qs" value="<?php echo slv(http_build_query($_GET)); ?>">
    </form>
    <?php if (!$is_archive): ?>
    <div class="d-flex align-items-center flex-wrap gap-2 mb-2 no-print">
        <span class="small fw-bold text-secondary"><i class="fa-solid fa-filter me-1"></i> শিক্ষার্থীর ধরন (Student Type):</span>
        <a href="<?php echo stl_type_url('All'); ?>" class="btn btn-sm <?php echo $f_stu_type === 'All' ? 'btn-dark fw-bold' : 'btn-outline-secondary'; ?>">
            সব শিক্ষার্থী (All)
        </a>
        <a href="<?php echo stl_type_url('New'); ?>" class="btn btn-sm <?php echo $f_stu_type === 'New' ? 'btn-primary fw-bold' : 'btn-outline-primary'; ?>">
            <i class="fa-solid fa-user-plus me-1"></i> নতুন ভর্তি (New Student)
        </a>
        <a href="<?php echo stl_type_url('Old'); ?>" class="btn btn-sm <?php echo $f_stu_type === 'Old' ? 'btn-warning text-dark fw-bold' : 'btn-outline-warning text-dark'; ?>">
            <i class="fa-solid fa-user-clock me-1"></i> পুরাতন / মাইগ্রেটেড (Old Student)
        </a>
    </div>
    <?php endif; ?>
    <?php if ($stl_can_edit && $rows && !$is_print_all): ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 p-2 bg-light border rounded no-print">
        <div class="small text-muted">
            <i class="fa-solid fa-pen-to-square text-primary me-1"></i>
            <strong>Quick Roll Update:</strong> যেকোনো সময় নিচের <b>Roll No.</b> ঘরে রোল পরিবর্তন করুন অথবা এক ক্লিকে সিরিয়ালি বসিয়ে <b>Update Rolls</b> চাপুন।
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <label class="small fw-bold mb-0">শুরুর রোল:</label>
            <input type="number" id="stlSerialStart" class="form-control form-control-sm text-center" value="<?php echo (int) ($offset + 1); ?>" min="1" style="width:72px;">
            <button type="button" class="btn btn-sm btn-outline-primary fw-bold" onclick="stlFillSerialRolls()">
                <i class="fa-solid fa-list-ol me-1"></i> সিরিয়ালি রোল বসান
            </button>
            <button type="button" class="btn btn-sm btn-success fw-bold" onclick="stlSubmitBulkRolls()">
                <i class="fa-solid fa-floppy-disk me-1"></i> Update Rolls
            </button>
        </div>
    </div>
    <?php endif; ?>
<form method="GET" action="index.php">
        <input type="hidden" name="page" value="<?php echo $list_page_slug; ?>">
        <div class="table-responsive">
            <table class="table table-bordered align-middle" style="font-size: 13px;">
                <thead class="table-light">
                    <tr>
                        <th>Srl.</th>
                        <th>Session</th>
                        <th>Class</th>
                        <th>Group</th>
                        <th>Shift</th>
                        <th>Section</th>
                        <th>Optional Subjects</th>
                        <th>Name</th>
                        <th>Student ID</th>
                        <th>Roll No.</th>
                        <th>Device Serial / MAC</th>
                        <th>Finger ID</th>
                        <th>Guardian's Phone</th>
                        <th>Date of Birth</th>
                        <th>Student Type</th>
                        <th>Status</th>
                        <?php if ($sl_has_hostel): ?><th>Hostel</th><?php endif; ?>
                        <th class="no-print">Actions</th>
                    </tr>
                    <tr class="no-print">
                        <th></th>
                        <th>
                            <select name="f_session" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="All">All</option>
                                <?php foreach ($sessions as $s): ?><option value="<?php echo (int) $s['id']; ?>" <?php echo (string) $f_session === (string) $s['id'] ? 'selected' : ''; ?>><?php echo slv($s['session_name']); ?></option><?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <select name="f_class" class="form-select form-select-sm" onchange="if(this.form.f_group){this.form.f_group.value='All';} this.form.submit()">
                                <option value="All">All</option>
                                <?php foreach ($classes as $c): ?><option value="<?php echo (int) $c['id']; ?>" <?php echo (string) $f_class === (string) $c['id'] ? 'selected' : ''; ?>><?php echo slv($c['class_name']); ?></option><?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <select name="f_group" class="form-select form-select-sm" <?php echo !$f_class_has_group ? 'disabled' : ''; ?> onchange="this.form.submit()">
                                <option value="All"><?php echo $f_class_has_group ? 'All' : 'N/A'; ?></option>
                                <?php foreach ($groups_for_filter as $g): ?><option value="<?php echo slv($g['group_name']); ?>" <?php echo (string) $f_group === (string) $g['group_name'] ? 'selected' : ''; ?>><?php echo slv($g['group_name']); ?></option><?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <select name="f_shift" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="All">All</option>
                                <?php foreach ($shifts as $sh): ?><option value="<?php echo (int) $sh['id']; ?>" <?php echo (string) $f_shift === (string) $sh['id'] ? 'selected' : ''; ?>><?php echo slv($sh['shift_name']); ?></option><?php endforeach; ?>
                            </select>
                        </th>
                        <th>
                            <select name="f_section" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="All">All</option>
                                <?php foreach ($sections as $sec): ?><option value="<?php echo (int) $sec['id']; ?>" <?php echo (string) $f_section === (string) $sec['id'] ? 'selected' : ''; ?>><?php echo slv($sec['section_name']); ?><?php echo $f_class === 'All' && $sec['class_name'] ? ' (' . slv($sec['class_name']) . ')' : ''; ?></option><?php endforeach; ?>
                            </select>
                        </th>
                        <th></th>
                        <th><input type="text" name="f_name" class="form-control form-control-sm" value="<?php echo slv($f_name); ?>"></th>
                        <th><input type="text" name="f_sid" class="form-control form-control-sm" value="<?php echo slv($f_sid); ?>"></th>
                        <th><input type="text" name="f_roll" class="form-control form-control-sm" value="<?php echo slv($f_roll); ?>"></th>
                        <th><input type="text" name="f_device" class="form-control form-control-sm" value="<?php echo slv($f_device); ?>"></th>
                        <th><input type="text" name="f_finger" class="form-control form-control-sm" value="<?php echo slv($f_finger); ?>"></th>
                        <th><input type="tel" name="f_phone" class="form-control form-control-sm phone-11" inputmode="numeric" maxlength="11" value="<?php echo slv($f_phone); ?>"></th>
                        <th><input type="text" name="f_dob" id="listDobFilter" class="form-control form-control-sm" placeholder="yyyy-mm-dd" autocomplete="off" value="<?php echo slv($f_dob); ?>"></th>
                        <th>
                            <select name="f_stu_type" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="All" <?php echo $f_stu_type === 'All' ? 'selected' : ''; ?>>All</option>
                                <option value="New" <?php echo $f_stu_type === 'New' ? 'selected' : ''; ?>>New (নতুন)</option>
                                <option value="Old" <?php echo $f_stu_type === 'Old' ? 'selected' : ''; ?>>Old (পুরাতন)</option>
                            </select>
                        </th>
                        <th>
                            <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                <option value="Pending" <?php echo $f_status === 'Pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                <option value="Inactive" <?php echo $f_status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                <option value="Transfer" <?php echo $f_status === 'Transfer' ? 'selected' : ''; ?>>Transfer</option>
                            </select>
                        </th>
                        <?php if ($sl_has_hostel): ?>
                        <th>
                            <select name="f_hostel" class="form-select form-select-sm" onchange="this.form.submit()">
                                <option value="All" <?php echo $f_hostel === 'All' ? 'selected' : ''; ?>>All</option>
                                <option value="Hostel" <?php echo $f_hostel === 'Hostel' ? 'selected' : ''; ?>>Hostel</option>
                                <option value="Non-Hostel" <?php echo $f_hostel === 'Non-Hostel' ? 'selected' : ''; ?>>Non-Hostel</option>
                            </select>
                        </th>
                        <?php endif; ?>
                        <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($rows): $srl = $offset + 1; foreach ($rows as $row): $csrf = htmlspecialchars(csrf_token()); ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td><?php echo slv($row['session_name'] ?? '-'); ?></td>
                            <td><?php echo slv($row['class_name'] ?? '-'); ?></td>
                            <td><?php echo $row['group_name'] ? slv($row['group_name']) : 'N/A'; ?></td>
                            <td><?php echo slv($row['shift_name'] ?? '-'); ?></td>
                            <td><?php echo slv($row['section_name'] ?? '-'); ?></td>
                            <td><?php
                                $opt_display = $row['optional_subject_name'] ?? '';
                                if ($opt_display === '' && !empty($opt_elig_map[(int) $row['id']])) {
                                    $opt_display = implode(', ', $opt_elig_map[(int) $row['id']]);
                                }
                                echo $opt_display !== '' ? slv($opt_display) : '<span class="text-muted">-</span>';
                            ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($row['photo_path'])): ?>
                                        <img src="../<?php echo slv($row['photo_path']); ?>" style="width:28px;height:28px;border-radius:50%;object-fit:cover;">
                                    <?php else: ?>
                                        <i class="fa-solid fa-circle-user text-secondary" style="font-size:22px;"></i>
                                    <?php endif; ?>
                                    <span><?php echo slv($row['name_en']); ?></span>
                                </div>
                            </td>
                            <td><?php echo slv($row['student_id']); ?></td>
                            <td>
                                <?php if ($stl_can_edit && !$is_print_all): ?>
                                    <span class="d-none d-print-inline"><?php echo slv($row['roll_no']); ?></span>
                                    <input type="text" class="form-control form-control-sm text-center fw-bold stl-roll-input no-print"
                                           data-sid="<?php echo (int) $row['id']; ?>"
                                           value="<?php echo slv($row['roll_no']); ?>"
                                           style="min-width:64px;max-width:82px;">
                                <?php else: ?>
                                    <?php echo slv($row['roll_no']); ?>
                                <?php endif; ?>
                            </td>
                            <td><?php echo slv($row['device_serial']); ?></td>
                            <td><?php echo $row['tracking_id'] ? slv($row['tracking_id']) : '<span class="text-danger fst-italic">(not set)</span>'; ?></td>
                            <td><?php echo slv($row['guardian_phone']); ?></td>
                            <td><?php echo slv($row['dob']); ?></td>
                            <td class="text-nowrap"><?php
                                if (!empty($row['is_old_student'])) {
                                    echo '<span class="badge bg-warning-subtle text-dark border border-warning-subtle">Old (পুরাতন)</span>';
                                } else {
                                    echo '<span class="badge bg-primary-subtle text-primary border border-primary-subtle">New (নতুন)</span>';
                                }
                            ?></td>
                            <td><?php
                                $status_badges = ['Active' => 'success', 'Pending' => 'warning', 'Transfer' => 'info', 'Inactive' => 'secondary'];
                                $badge_class = $status_badges[$row['status']] ?? 'secondary';
                                echo '<span class="badge bg-' . $badge_class . '">' . slv($row['status']) . '</span>';
                            ?></td>
                            <?php if ($sl_has_hostel):
                                $isHst = !empty($row['is_hostel_student']) || !empty($row['hostel_seat_label']);
                            ?>
                            <td class="text-nowrap">
                                <?php if (!empty($row['hostel_seat_label'])): ?>
                                    <span class="badge bg-success-subtle text-success border border-success-subtle"><i class="fa-solid fa-bed me-1"></i>Hostel</span>
                                    <div class="small text-muted" style="font-size:10.5px;"><?php echo slv($row['hostel_seat_label']); ?></div>
                                <?php elseif ($isHst): ?>
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Hostel (No Bed)</span>
                                    <?php if (!$is_archive): ?>
                                        <div><a href="index.php?page=hostel_allocations&amp;view=add&amp;student_id=<?php echo (int) $row['id']; ?>" class="small text-decoration-none no-print">Assign Bed &rarr;</a></div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted small">Day Scholar</span>
                                <?php endif; ?>
                                <?php if ($stl_can_edit && empty($row['hostel_seat_label'])): ?>
                                    <div class="no-print mt-1">
                                        <button type="button" class="btn btn-link p-0 small text-decoration-none" style="font-size:11px;"
                                                onclick="return wcRowAction('index.php?page=<?php echo $list_page_slug; ?>', 'toggle_hostel_student', <?php echo (int) $row['id']; ?>);">
                                            <?php echo $isHst ? 'Unmark Hostel' : '+ Mark Hostel'; ?>
                                        </button>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                            <td class="text-nowrap no-print">
                                <a href="index.php?page=print_admission_form&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-secondary" title="Print"><i class="fa-solid fa-print"></i></a>
                                <a href="index.php?page=student_admission&view=view&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-info" title="View"><i class="fa-solid fa-eye"></i></a>
                                <?php if ($stl_can_edit): ?>
                                    <a href="index.php?page=student_admission&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                <?php endif; ?>
                                <?php if ($stl_can_delete): ?>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="return wcRowAction('index.php?page=<?php echo $list_page_slug; ?>', 'delete_student', <?php echo (int) $row['id']; ?>, 'মুছে ফেলবেন?');"><i class="fa-solid fa-trash"></i></button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="<?php echo $sl_has_hostel ? 18 : 17; ?>" class="text-center text-muted py-3">No students found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </form>

    <?php if (!$is_print_all): ?>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2 no-print">
        <form method="GET" action="index.php" class="d-flex align-items-center gap-2 mb-0">
            <?php foreach ($_GET as $gk => $gv): if (in_array($gk, ['per', 'p', 'print_all', 'print_orient'], true) || is_array($gv)) continue; ?>
                <input type="hidden" name="<?php echo slv($gk); ?>" value="<?php echo slv($gv); ?>">
            <?php endforeach; ?>
            <label class="small text-muted mb-0">Per page</label>
            <select name="per" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                <?php foreach ($per_page_opts as $po): ?><option value="<?php echo $po; ?>" <?php echo $po === $per_page ? 'selected' : ''; ?>><?php echo $po; ?></option><?php endforeach; ?>
            </select>
        </form>
        <?php if ($total_pages > 1):
            $win_s = max(1, $cur_page - 2); $win_e = min($total_pages, $cur_page + 2); ?>
        <nav aria-label="Student pages">
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?php echo $cur_page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo stl_page_url(1); ?>">&laquo;</a></li>
                <li class="page-item <?php echo $cur_page <= 1 ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo stl_page_url(max(1, $cur_page - 1)); ?>">Previous</a></li>
                <?php if ($win_s > 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                <?php for ($i = $win_s; $i <= $win_e; $i++): ?>
                    <li class="page-item <?php echo $i === $cur_page ? 'active' : ''; ?>"><a class="page-link" href="<?php echo stl_page_url($i); ?>"><?php echo $i; ?></a></li>
                <?php endfor; ?>
                <?php if ($win_e < $total_pages): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
                <li class="page-item <?php echo $cur_page >= $total_pages ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo stl_page_url(min($total_pages, $cur_page + 1)); ?>">Next</a></li>
                <li class="page-item <?php echo $cur_page >= $total_pages ? 'disabled' : ''; ?>"><a class="page-link" href="<?php echo stl_page_url($total_pages); ?>">&raquo;</a></li>
            </ul>
        </nav>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>

<link href="https://cdn.jsdelivr.net/npm/air-datepicker@3.6.0/air-datepicker.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/air-datepicker@3.6.0/air-datepicker.js"></script>
<script>
    // Date of Birth ফিল্টারেও একই ভালো ক্যালেন্ডার (Student Admission ফর্মের
    // মতোই) — ব্রাউজারের ডিফল্ট date picker-এর বদলে
    (function () {
        const el = document.getElementById('listDobFilter');
        if (!el || typeof AirDatepicker === 'undefined') return;
        const enLocale = {
            days: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
            daysShort: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
            daysMin: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
            months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
            monthsShort: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
            today: 'Today', clear: 'Clear', dateFormat: 'yyyy-MM-dd', timeFormat: 'hh:mm aa', firstDay: 0,
        };
        new AirDatepicker('#listDobFilter', {
            locale: enLocale,
            dateFormat: 'yyyy-MM-dd',
            maxDate: new Date(),
            startDate: el.value ? new Date(el.value) : new Date(2015, 0, 1),
            autoClose: true,
        });
    })();

// ফোন নম্বর ফিল্ড (.phone-11 ক্লাস): টাইপ করার সাথে সাথেই সংখ্যা ছাড়া অন্য কিছু নেয় না,
// ১১ ডিজিটের বেশি হলে কেটে দেয়, ১১ ডিজিট না হওয়া পর্যন্ত নিচে লাল মেসেজ দেখায় (রিলোড ছাড়া),
// ১১ ডিজিট হয়ে গেলেই মেসেজ সাথে সাথে সরে যায়
document.querySelectorAll('.phone-11').forEach(function (input) {
    let errEl = input.nextElementSibling;
    if (!errEl || !errEl.classList.contains('phone11-err')) {
        errEl = document.createElement('div');
        errEl.className = 'small text-danger mt-1 d-none phone11-err';
        errEl.textContent = 'মোবাইল নম্বর অবশ্যই ১১ ডিজিটের হতে হবে।';
        input.insertAdjacentElement('afterend', errEl);
    }
    function checkPhone11() {
        let digits = input.value.replace(/\D/g, '');
        if (digits.length > 11) digits = digits.slice(0, 11);
        input.value = digits;
        const invalid = digits.length > 0 && digits.length !== 11;
        errEl.classList.toggle('d-none', !invalid);
        input.classList.toggle('is-invalid', invalid);
    }
    input.addEventListener('input', checkPhone11);
    input.addEventListener('blur', checkPhone11);
});

function stlFillSerialRolls() {
    var startEl = document.getElementById('stlSerialStart');
    var nextRoll = Math.max(1, parseInt(startEl && startEl.value ? startEl.value : '1', 10) || 1);
    document.querySelectorAll('.stl-roll-input').forEach(function (inp) {
        inp.value = String(nextRoll++);
        inp.classList.add('border-primary');
    });
}

function stlSubmitBulkRolls() {
    var form = document.getElementById('stlBulkRollForm');
    if (!form) return;
    var inputs = Array.from(document.querySelectorAll('.stl-roll-input'));
    if (!inputs.length) return;
    form.querySelectorAll('input[data-roll-clone]').forEach(function (el) { el.remove(); });
    for (var i = 0; i < inputs.length; i++) {
        var val = inputs[i].value.trim();
        if (val === '') {
            alert('রোল নম্বর খালি রাখা যাবে না। অনুগ্রহ করে সব শিক্ষার্থীর রোল দিন।');
            inputs[i].focus();
            return;
        }
        var sid = inputs[i].getAttribute('data-sid');
        var hid = document.createElement('input');
        hid.type = 'hidden';
        hid.name = 'rolls[' + sid + ']';
        hid.value = val;
        hid.setAttribute('data-roll-clone', '1');
        form.appendChild(hid);
    }
    form.submit();
}

document.querySelectorAll('.stl-roll-input').forEach(function (inp, idx, list) {
    inp.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            if (idx + 1 < list.length) {
                list[idx + 1].focus();
                list[idx + 1].select();
            } else {
                stlSubmitBulkRolls();
            }
        }
    });
});
</script>
