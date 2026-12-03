<?php
// admin/academic_subject.php - Subject List + Add/Edit (স্ক্রিনশট অনুযায়ী)
$sub_err = $_SESSION['sub_err'] ?? '';
$sub_msg = $_SESSION['sub_msg'] ?? '';
unset($_SESSION['sub_err'], $_SESSION['sub_msg']);

require_once __DIR__ . '/../config/subject_rank.php';
subject_rank_ensure($pdo); // বিষয়ের Rank (sort_order) কলাম নিশ্চিত করা
require_once __DIR__ . '/../config/subject_religion.php';
sr_ensure($pdo); // academic_subjects.religion কলাম (ফাঁকা = সবার জন্য)
require_once __DIR__ . '/../config/class_scope_filter.php';

// optional_count কলাম না থাকলে (পুরনো ডাটাবেস) যোগ করা
try {
    if (!$pdo->query("SHOW COLUMNS FROM academic_subjects LIKE 'optional_count'")->fetch()) {
        $pdo->exec("ALTER TABLE academic_subjects ADD COLUMN optional_count INT NULL");
    }
} catch (PDOException $e) { /* কলাম থাকলে/চেক ব্যর্থ হলে চুপচাপ এগোনো */ }

// result_block কলাম (main | arabic) — আরবি সাবজেক্ট রিপোর্ট কার্ডে আলাদা "Arabic Result" ব্লকে যায়
try {
    if (!$pdo->query("SHOW COLUMNS FROM academic_subjects LIKE 'result_block'")->fetch()) {
        $pdo->exec("ALTER TABLE academic_subjects ADD COLUMN result_block VARCHAR(10) NOT NULL DEFAULT 'main'");
    }
} catch (PDOException $e) { /* চুপচাপ এগোনো */ }

// -----------------------------------------------------------
// POST Handlers (Create / Update / Delete)
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['quick_subject'])) {
    // ডান পাশের প্যানেল থেকে দ্রুত Edit / ওপরে-নিচে (AJAX, JSON রেসপন্স)
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');
    if (!csrf_verify($_POST['csrf_token'] ?? null)) { echo json_encode(['ok' => false, 'msg' => 'সেশন শেষ, পেজ রিলোড করুন']); exit(); }
    $qid = (int) ($_POST['id'] ?? 0);
    $qrow = $pdo->prepare("SELECT * FROM academic_subjects WHERE id = ?");
    $qrow->execute([$qid]);
    $q = $qrow->fetch();
    if (!$q) { echo json_encode(['ok' => false, 'msg' => 'Subject পাওয়া যায়নি']); exit(); }
    $act = $_POST['quick_subject'];
    if ($act === 'save') {
        $nm = trim((string) ($_POST['subject_name'] ?? ''));
        $fm = (int) ($_POST['full_marks'] ?? 0);
        $ty = $_POST['subject_type'] ?? 'Compulsory';
        if (!in_array($ty, ['Compulsory', 'Optional', 'Continuous Assessment'], true)) $ty = 'Compulsory';
        if ($ty === 'Optional' && !csf_class_has_group($pdo, (int) $q['class_id'])) { $ty = 'Compulsory'; }
        if ($nm === '' || $fm <= 0) { echo json_encode(['ok' => false, 'msg' => 'নাম ও পূর্ণমান দিন']); exit(); }
        $dup = $pdo->prepare("SELECT id FROM academic_subjects WHERE class_id <=> ? AND group_id <=> ? AND subject_name = ? AND id <> ?");
        $dup->execute([$q['class_id'], $q['group_id'], $nm, $qid]);
        if ($dup->fetch()) { echo json_encode(['ok' => false, 'msg' => 'এই নামের বিষয় এই Class/Group-এ আগে থেকেই আছে']); exit(); }
        $oc = $ty === 'Optional' ? ($q['optional_count'] !== null ? (int) $q['optional_count'] : 2) : null;
        $pdo->prepare("UPDATE academic_subjects SET subject_name=?, full_marks=?, subject_type=?, optional_count=? WHERE id=?")->execute([$nm, $fm, $ty, $oc, $qid]);
        sec_log_activity($pdo, 'Academic', 'Update', "Subject দ্রুত আপডেট: {$nm}");
        echo json_encode(['ok' => true, 'n' => $nm, 'f' => $fm, 't' => $ty]); exit();
    }
    if ($act === 'up' || $act === 'down') {
        $dir = $act === 'up' ? -1 : 1;
        subject_rank_normalize($pdo, (int) $q['class_id']);
        $sib = $pdo->prepare("SELECT id, sort_order FROM academic_subjects WHERE class_id <=> ? AND group_id <=> ? ORDER BY sort_order ASC, id ASC");
        $sib->execute([$q['class_id'], $q['group_id']]);
        $list = $sib->fetchAll(); $moved = false; $with = 0; $rk_me = 0; $rk_o = 0;
        foreach ($list as $i => $r) {
            if ((int) $r['id'] === $qid && isset($list[$i + $dir])) {
                $o = $list[$i + $dir]; $u = $pdo->prepare("UPDATE academic_subjects SET sort_order = ? WHERE id = ?");
                $u->execute([(int) $o['sort_order'], $qid]); $u->execute([(int) $r['sort_order'], (int) $o['id']]); $moved = true;
                $with = (int) $o['id']; $rk_me = (int) $o['sort_order']; $rk_o = (int) $r['sort_order']; break;
            }
        }
        echo json_encode(['ok' => true, 'moved' => $moved, 'with' => $with, 'rank_me' => $rk_me, 'rank_with' => $rk_o]); exit();
    }
    echo json_encode(['ok' => false, 'msg' => 'অজানা অ্যাকশন']); exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['sub_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=academic_subject');
        exit();
    }

    if (isset($_POST['save_subject'])) {
        $id               = (int) ($_POST['id'] ?? 0);
        $class_ids        = array_map('intval', $_POST['class_ids'] ?? []); // Add ভিউতে একাধিক Class সিলেক্ট করা যায়
        $subject_name     = trim($_POST['subject_name'] ?? '');
        $combined_with_id = (int) ($_POST['combined_with_id'] ?? 0);
        $group_name_sel   = trim($_POST['group_name'] ?? '');           // Edit ভিউ: একটামাত্র Group
        // Add ভিউ: Group চেকবক্স (একাধিক)। '__all__' বা কিছু না এলে = সব Group
        $group_names_sel  = array_values(array_unique(array_filter(array_map('trim', (array) ($_POST['group_names'] ?? [])), 'strlen')));
        $group_all        = empty($group_names_sel) || in_array('__all__', $group_names_sel, true);
        $full_marks       = (int) ($_POST['full_marks'] ?? 100);
        $rank_in          = trim((string) ($_POST['sort_order'] ?? ''));   // Edit ভিউ: Rank (ক্রম) — ফাঁকা থাকলে বদলাবে না
        $subject_type     = $_POST['subject_type'] ?? 'Compulsory';
        $result_block     = ($_POST['result_block'] ?? 'main') === 'arabic' ? 'arabic' : 'main';
        $status           = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        // Optional subject-এ GP থেকে যত বাদ যাবে (ডিফল্ট ২)। Optional না হলে NULL।
        $optional_deduct  = max(0, min(10, (int) (($_POST['optional_count'] ?? '') !== '' ? $_POST['optional_count'] : 2)));

        // Group প্রতিটা Class-এর নিজস্ব আলাদা row (Nine-এর "Science" আর Ten-এর "Science"
        // আলাদা group_id) — তাই একটামাত্র group_id সব Class-এ বসানো ভুল। এর বদলে Group Name
        // দিয়ে প্রতিটা Class-এর নিজের group_id আলাদাভাবে বের করা হচ্ছে।
        $group_lookup = $pdo->prepare("SELECT id FROM academic_groups WHERE class_id=? AND group_name=? AND status='Active'");
        $resolve_group_id = function (int $cid) use ($group_lookup, $group_name_sel) {
            if ($group_name_sel === '') return null;
            $group_lookup->execute([$cid, $group_name_sel]);
            $gid = $group_lookup->fetchColumn();
            return $gid ? (int) $gid : null;
        };

        if (!in_array($subject_type, ['Compulsory', 'Optional', 'Continuous Assessment'], true)) {
            $subject_type = 'Compulsory';
        }
        if ($subject_type === 'Optional') {
            $any_has_group = false;
            foreach ($class_ids as $cid_chk) {
                if (csf_class_has_group($pdo, (int) $cid_chk)) { $any_has_group = true; break; }
            }
            if (!$any_has_group) {
                $subject_type = 'Compulsory';
            }
        }
        $optional_param = $subject_type === 'Optional' ? $optional_deduct : null;
        $religion_param = sr_norm($_POST['religion'] ?? '');       // '' = সবার জন্য
        $religion_param = $religion_param === '' ? null : $religion_param;

        if (empty($class_ids) || $subject_name === '') {
            $_SESSION['sub_err'] = 'Class Name, Subject Name — এই ফিল্ডগুলো আবশ্যক।';
        } else {
            if ($id > 0) {
                // Edit — শুধু একটা Class-এর সাথেই সম্পর্কিত, তাই প্রথম সিলেক্টেড class_id নেওয়া হচ্ছে
                $class_id = $class_ids[0];
                $combined_param = $combined_with_id > 0 ? $combined_with_id : null;
                $group_param = $resolve_group_id($class_id);
                $stmt = $pdo->prepare(
                    "UPDATE academic_subjects SET class_id=?, subject_name=?, combined_with_id=?, group_id=?, full_marks=?, subject_type=?, optional_count=?, status=?, religion=?, result_block=? WHERE id=?"
                );
                $stmt->execute([$class_id, $subject_name, $combined_param, $group_param, $full_marks, $subject_type, $optional_param, $status, $religion_param, $result_block, $id]);
                if ($rank_in !== '' && (int) $rank_in > 0) {
                    // নতুন Rank বসাতে চাইলে: ওই ক্রমে ঢুকিয়ে বাকিদের সরিয়ে দেওয়া (প্রতি Class-এ ১..n)
                    $ids = $pdo->prepare("SELECT id FROM academic_subjects WHERE class_id = ? AND id <> ? ORDER BY sort_order ASC, id ASC");
                    $ids->execute([$class_id, $id]);
                    $order = $ids->fetchAll(PDO::FETCH_COLUMN);
                    array_splice($order, max(0, min(count($order), (int) $rank_in - 1)), 0, [$id]);
                    $upr = $pdo->prepare("UPDATE academic_subjects SET sort_order = ? WHERE id = ?");
                    foreach ($order as $i => $sid) { $upr->execute([$i + 1, (int) $sid]); }
                }
                sec_log_activity($pdo, 'Academic', 'Update', "Subject আপডেট করা হয়েছে: {$subject_name}");
                $_SESSION['sub_msg'] = 'Subject আপডেট করা হয়েছে।';
            } else {
                // Add — একই Subject একাধিক Class-এ একসাথে তৈরি হবে
                // Combined With শুধুমাত্র একটামাত্র Class সিলেক্ট করলেই প্রযোজ্য (একাধিক Class জুড়ে অর্থপূর্ণ না)
                $combined_param = (count($class_ids) === 1 && $combined_with_id > 0) ? $combined_with_id : null;

                // Group Wise Create: যে Class-এ Group আছে (Has Group = Yes) সেখানে "সব Group" সিলেক্ট থাকলে
                // ওই Class-এর প্রতিটা Active Group-এর জন্য আলাদা Subject row তৈরি হয় (Nine/Ten-এর Science,
                // Arts, Commerce সবগুলোতে)। নির্দিষ্ট Group টিক দিলে শুধু সেই নামের Group-এ বসে।
                $has_group_map = [];
                foreach ($pdo->query("SELECT id, has_group FROM academic_classes")->fetchAll() as $hc) {
                    $has_group_map[(int) $hc['id']] = (int) $hc['has_group'];
                }
                $grp_of_class = $pdo->prepare("SELECT id, group_name FROM academic_groups WHERE class_id=? AND status='Active' ORDER BY id ASC");

                // প্রথমে সব (class, group) টার্গেট বের করা হয়
                $targets = [];
                $group_missing = 0;
                foreach (array_unique($class_ids) as $cid) {
                    if ($cid <= 0) continue;
                    if (empty($has_group_map[$cid])) { $targets[] = [$cid, null]; continue; } // Group ছাড়া Class
                    $grp_of_class->execute([$cid]);
                    $cls_groups = $grp_of_class->fetchAll();
                    if (!$cls_groups) { $group_missing++; continue; }
                    if ($group_all) {
                        foreach ($cls_groups as $cg) $targets[] = [$cid, (int) $cg['id']];
                    } else {
                        $found = false;
                        foreach ($cls_groups as $cg) {
                            if (in_array($cg['group_name'], $group_names_sel, true)) { $targets[] = [$cid, (int) $cg['id']]; $found = true; }
                        }
                        if (!$found) $group_missing++;
                    }
                }
                // Combined With শুধু একটামাত্র টার্গেট (এক Class + এক Group) হলেই প্রযোজ্য
                if (count($targets) !== 1) $combined_param = null;

                $chk = $pdo->prepare("SELECT id FROM academic_subjects WHERE class_id=? AND subject_name=? AND (group_id <=> ?)");
                $ins = $pdo->prepare(
                    "INSERT INTO academic_subjects (class_id, subject_name, combined_with_id, group_id, full_marks, subject_type, optional_count, status, sort_order, religion, result_block) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $created = 0;
                $skipped = 0;
                foreach ($targets as [$cid, $gid]) {
                    $chk->execute([$cid, $subject_name, $gid]);
                    if ($chk->fetch()) { $skipped++; continue; } // আগে থেকেই থাকলে বাদ
                    $ins->execute([$cid, $subject_name, $combined_param, $gid, $full_marks, $subject_type, $optional_param, $status, subject_rank_next($pdo, $cid), $religion_param, $result_block]);
                    $created++;
                }
                if ($created > 0) {
                    sec_log_activity($pdo, 'Academic', 'Create', "নতুন Subject যোগ করা হয়েছে: {$subject_name} ({$created} টি Class/Group-এ)");
                    $_SESSION['sub_msg'] = "{$created}টি Class/Group-এ নতুন Subject যোগ করা হয়েছে।"
                        . ($skipped > 0 ? " ({$skipped}টিতে আগে থেকেই ছিল, বাদ দেওয়া হয়েছে।)" : '')
                        . ($group_missing > 0 ? " ({$group_missing}টি Class-এ মিলে যাওয়া কোনো Group পাওয়া যায়নি, বাদ দেওয়া হয়েছে।)" : '');
                } else {
                    $_SESSION['sub_err'] = $group_missing > 0 && $skipped === 0 ? 'নির্বাচিত Class-এ মিলে যাওয়া কোনো Group পাওয়া যায়নি।' : 'নির্বাচিত সব Class/Group-এই এই নামের Subject আগে থেকে আছে।';
                }
            }
        }
    } elseif (isset($_POST['move_subject'])) {
        // ▲▼ — একই Class + Group-এর ওপরের/নিচের বিষয়ের সাথে Rank বদল
        $id = (int) ($_POST['id'] ?? 0);
        $dir = ($_POST['dir'] ?? '') === 'up' ? -1 : 1;
        $me = $pdo->prepare("SELECT class_id, group_id FROM academic_subjects WHERE id = ?");
        $me->execute([$id]);
        $m = $me->fetch();
        if ($m) {
            subject_rank_normalize($pdo, (int) $m['class_id']); // ১..n নিশ্চিত
            $sib = $pdo->prepare("SELECT id, sort_order FROM academic_subjects WHERE class_id <=> ? AND group_id <=> ? ORDER BY sort_order ASC, id ASC");
            $sib->execute([$m['class_id'], $m['group_id']]);
            $list = $sib->fetchAll();
            foreach ($list as $i => $r) {
                if ((int) $r['id'] === $id && isset($list[$i + $dir])) {
                    $o = $list[$i + $dir];
                    $u = $pdo->prepare("UPDATE academic_subjects SET sort_order = ? WHERE id = ?");
                    $u->execute([(int) $o['sort_order'], $id]);
                    $u->execute([(int) $r['sort_order'], (int) $o['id']]);
                    break;
                }
            }
        }
        $q = $_POST['back'] ?? '';
        header('Location: index.php?page=academic_subject' . ($q !== '' ? '&' . preg_replace('/[^A-Za-z0-9_=&%.\-]/', '', $q) : ''));
        exit();
    } elseif (isset($_POST['toggle_status'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $ts_stmt = $pdo->prepare("SELECT subject_name, status FROM academic_subjects WHERE id = ?");
        $ts_stmt->execute([$id]);
        $ts_row = $ts_stmt->fetch();
        if ($ts_row) {
            $new_status = $ts_row['status'] === 'Active' ? 'Inactive' : 'Active';
            $pdo->prepare("UPDATE academic_subjects SET status = ? WHERE id = ?")->execute([$new_status, $id]);
            sec_log_activity($pdo, 'Academic', 'Update', "Subject স্ট্যাটাস পরিবর্তন: " . $ts_row['subject_name'] . " → $new_status");
            $_SESSION['sub_msg'] = 'Subject স্ট্যাটাস ' . $new_status . ' করা হয়েছে।';
        }
    } elseif (isset($_POST['delete_subject'])) {
        $id = (int) ($_POST['id'] ?? 0);
        $del_stmt = $pdo->prepare("SELECT subject_name FROM academic_subjects WHERE id = ?");
        $del_stmt->execute([$id]);
        $del_name = $del_stmt->fetchColumn();
        $pdo->prepare("DELETE FROM academic_subjects WHERE id = ?")->execute([$id]);
        // Subject মুছলে এর সাথে যুক্ত Exam সেটআপ/ডাটাও মুছে ফেলা — নইলে exam_assign_subjects-এ এতিম রেকর্ড থেকে
        // রিপোর্ট কার্ডে নামহীন ব্ল্যাংক সাবজেক্ট দেখা যেত
        foreach (['exam_assign_subjects', 'exam_marks', 'exam_eligibility', 'exam_attendance_subject', 'teacher_subject_assignments', 'result_merit_tiebreakers'] as $_t) {
            try { $pdo->prepare("DELETE FROM `$_t` WHERE subject_id = ?")->execute([$id]); } catch (Throwable $e) { /* টেবিল না থাকলে এড়িয়ে যাওয়া */ }
        }
        sec_log_activity($pdo, 'Academic', 'Delete', "Subject মুছে ফেলা হয়েছে: " . ($del_name ?: "#$id"));
        $_SESSION['sub_msg'] = 'Subject মুছে ফেলা হয়েছে।';
    }

    if (isset($_POST['save_subject']) && (int) ($_POST['id'] ?? 0) === 0) {
        // নতুন Subject তৈরির পর (বা এরর হলে) একই Add ফর্মেই থাকা — সিলেক্ট করা Class বহাল, ডানের তালিকা আপডেট
        $back_sel = implode(',', array_filter(array_map('intval', $_POST['class_ids'] ?? [])));
        header('Location: index.php?page=academic_subject&view=add' . ($back_sel !== '' ? '&sel=' . $back_sel : ''));
        exit();
    }
    header('Location: index.php?page=academic_subject');
    exit();
}

$view = $_GET['view'] ?? 'list';
$classes = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$all_subjects = $pdo->query("SELECT id, subject_name, class_id FROM academic_subjects ORDER BY sort_order ASC, id ASC")->fetchAll();
$groups = $pdo->query("SELECT id, group_name, class_id FROM academic_groups WHERE status = 'Active' ORDER BY group_name ASC")->fetchAll();
// Group ড্রপডাউনে নামের ভিত্তিতে ইউনিক লিস্ট — প্রতিটা নামের সাথে কোন কোন Class-এ এই নামের
// Group আছে তার তালিকা রাখা হচ্ছে (JS ফিল্টারিং আর মাল্টি-ক্লাস রেজোলিউশনের জন্য)
$group_names = [];
foreach ($groups as $g) {
    $gn = $g['group_name'];
    if (!isset($group_names[$gn])) $group_names[$gn] = [];
    $group_names[$gn][] = (int) $g['class_id'];
}

function sjv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
?>

<?php if ($view === 'add' || $view === 'edit'): ?>
    <?php
    // ------------------- ADD / EDIT FORM VIEW -------------------
    $sel_ids = array_filter(array_map('intval', explode(',', (string) ($_GET['sel'] ?? ''))));
    $edit_row = null;
    if ($view === 'edit') {
        $edit_id = (int) ($_GET['id'] ?? 0);
        $stmt = $pdo->prepare("SELECT academic_subjects.*, academic_groups.group_name AS current_group_name FROM academic_subjects LEFT JOIN academic_groups ON academic_groups.id = academic_subjects.group_id WHERE academic_subjects.id = ?");
        $stmt->execute([$edit_id]);
        $edit_row = $stmt->fetch();
    }
    $d = $edit_row ?: [
        'id' => 0, 'class_id' => '', 'subject_name' => '', 'combined_with_id' => '', 'current_group_name' => '',
        'full_marks' => 100, 'subject_type' => 'Compulsory', 'status' => 'Active', 'optional_count' => null, 'religion' => '', 'result_block' => 'main',
    ];
    // ডান পাশের প্যানেলের জন্য: Class অনুযায়ী আগে থেকে তৈরি Subject-গুলো (Group সহ)
    $subj_by_class = [];
    if ($view === 'add') {
        $ps = $pdo->query("SELECT s.id, s.class_id, s.subject_name, s.subject_type, s.full_marks, s.status, g.group_name
                           FROM academic_subjects s LEFT JOIN academic_groups g ON g.id = s.group_id
                           ORDER BY s.class_id ASC, s.group_id ASC, s.sort_order ASC, s.id ASC");
        foreach ($ps->fetchAll() as $pr) {
            $subj_by_class[(int) $pr['class_id']][] = [
                'i' => (int) $pr['id'], 'f' => (int) $pr['full_marks'],
                'n' => $pr['subject_name'], 't' => $pr['subject_type'],
                'g' => $pr['group_name'] ?? '', 'a' => $pr['status'] === 'Active' ? 1 : 0,
            ];
        }
    }
    $class_name_map = [];
    foreach ($classes as $c) { $class_name_map[(int) $c['id']] = $c['class_name']; }
    ?>
    <div class="card-custom">
        <?php if ($sub_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($sub_msg); ?></div><?php endif; ?>
        <?php if ($sub_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($sub_err); ?></div><?php endif; ?>

        <a href="index.php?page=academic_subject" class="d-inline-block bg-warning bg-opacity-75 p-2 mb-4 text-decoration-none" style="width:40px;border-radius:4px;" title="তালিকায় ফিরে যান (Back to List)">
            <i class="fa-solid fa-file-lines text-white"></i>
        </a>

        <div class="subj-layout">
        <div class="subj-layout-main">
        <form method="POST" action="index.php?page=academic_subject" id="subjForm" autocomplete="off" <?php echo $view === 'add' ? 'onsubmit="return document.querySelectorAll(\'.subject-class-input:checked\').length > 0 || (alert(\'অন্তত একটা Class সিলেক্ট করুন।\'), false);"' : ''; ?>>
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" value="<?php echo (int) $d['id']; ?>">

            <div class="row mb-3">
                <label class="col-sm-3 col-form-label fw-bold text-end pt-0">Class Name <span class="text-danger">*</span></label>
                <div class="col-sm-7">
                    <?php if ($view === 'add'): ?>
                        <!-- Add ভিউতে একাধিক Class সিলেক্ট করা যায় — মাল্টি-সিলেক্ট ড্রপডাউন; একই Subject একসাথে সব ক-টা Class-এ তৈরি হবে -->
                        <div class="ms-wrap" id="classMs">
                            <button type="button" class="form-select ms-toggle" id="classMsBtn"><span class="ms-label text-muted">Select Class</span></button>
                            <div class="ms-menu" id="classMsMenu">
                                <div class="ms-actions">
                                    <button type="button" id="subjSelectAllBtn" class="btn btn-sm btn-link p-0 text-decoration-none">সব সিলেক্ট করো</button>
                                    <button type="button" id="subjClearAllBtn" class="btn btn-sm btn-link p-0 text-decoration-none text-muted">ক্লিয়ার করো</button>
                                    <span class="text-muted small ms-auto"><b id="subjSelectedCount">0</b>টি সিলেক্টেড</span>
                                </div>
                                <?php foreach ($classes as $c): ?>
                                    <label class="ms-item" for="subjClass<?php echo (int) $c['id']; ?>">
                                        <input type="checkbox" name="class_ids[]" id="subjClass<?php echo (int) $c['id']; ?>" value="<?php echo (int) $c['id']; ?>" data-has-group="<?php echo (int) $c['has_group']; ?>" data-label="<?php echo sjv($c['class_name']); ?>" class="form-check-input subject-class-input" <?php echo in_array((int) $c['id'], $sel_ids, true) ? 'checked' : ''; ?>>
                                        <span><?php echo sjv($c['class_name']); ?></span>
                                        <?php if ((int) $c['has_group'] === 1): ?><span class="badge bg-light text-secondary border ms-auto">Group</span><?php endif; ?>
                                    </label>
                                <?php endforeach; ?>
                                <div class="ms-footer"><button type="button" class="btn btn-sm btn-primary px-4 ms-ok" style="background-color:#1e3a8a;">OK</button></div>
                            </div>
                        </div>
                        <style>
                            .ms-wrap { position: relative; }
                            .ms-toggle { text-align: left; cursor: pointer; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
                            .ms-menu {
                                display: none; position: absolute; z-index: 1050; left: 0; right: 0; top: calc(100% + 4px);
                                background: #fff; border: 1px solid #d7dae2; border-radius: 8px; padding: 6px 0;
                                box-shadow: 0 8px 24px rgba(15,23,42,.14); max-height: 300px; overflow-y: auto;
                            }
                            .ms-wrap.open .ms-menu { display: block; }
                            .ms-actions { display: flex; align-items: center; gap: 14px; padding: 6px 14px 8px; border-bottom: 1px solid #eef0f4; margin-bottom: 4px; }
                            .ms-item { display: flex; align-items: center; gap: 10px; padding: 7px 14px; margin: 0; cursor: pointer; font-size: 14px; user-select: none; }
                            .ms-item:hover { background: #f1f5ff; }
                            .ms-item input { margin: 0; cursor: pointer; }
                            .ms-item.ms-all { font-weight: 700; border-bottom: 1px solid #eef0f4; margin-bottom: 4px; }
                        </style>
                    <?php else: ?>
                        <!-- Edit ভিউতে একটা Subject একটাই Class-এর সাথে সম্পর্কিত, তাই single select -->
                        <select name="class_ids[]" id="classSelect" class="form-select" required onchange="filterCombinedSubjects(); filterGroupOptions(); if (window.syncSubjectTypeEligibility) window.syncSubjectTypeEligibility();">
                            <option value="">Select Class</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?php echo (int) $c['id']; ?>" data-has-group="<?php echo (int) $c['has_group']; ?>" <?php echo (int) $d['class_id'] === (int) $c['id'] ? 'selected' : ''; ?>><?php echo sjv($c['class_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                    <?php if (!$classes): ?><small class="text-danger d-block mt-1">প্রথমে "All Class List" থেকে একটা Class যোগ করুন।</small><?php endif; ?>
                </div>
            </div>

            <div class="row mb-3 align-items-center" id="subjectGroupRow" style="display:none;">
                <label class="col-sm-3 col-form-label fw-bold text-end">Group</label>
                <div class="col-sm-7">
                    <?php if ($view === 'add'): ?>
                        <!-- Add: "No Group" নেই — মাল্টি-সিলেক্ট ড্রপডাউন, ডিফল্টে সব Group; প্রতিটা Group-এর জন্য আলাদা Subject তৈরি হবে -->
                        <div class="ms-wrap" id="groupMs">
                            <button type="button" class="form-select ms-toggle" id="groupMsBtn"><span class="ms-label">সব Group (All Groups)</span></button>
                            <div class="ms-menu" id="groupChecks">
                                <label class="ms-item ms-all" for="grpAll">
                                    <input class="form-check-input" type="checkbox" name="group_names[]" value="__all__" id="grpAll" checked>
                                    <span>সব Group (All Groups)</span>
                                </label>
                                <?php $gi = 0; foreach ($group_names as $gname => $gclassIds): $gi++; ?>
                                    <label class="ms-item grp-item-wrap" for="grpItem<?php echo $gi; ?>" data-classes="<?php echo sjv(implode(',', $gclassIds)); ?>">
                                        <input class="form-check-input grp-item" type="checkbox" name="group_names[]" value="<?php echo sjv($gname); ?>" id="grpItem<?php echo $gi; ?>" data-label="<?php echo sjv($gname); ?>" checked disabled>
                                        <span><?php echo sjv($gname); ?></span>
                                    </label>
                                <?php endforeach; ?>
                                <div class="ms-footer"><button type="button" class="btn btn-sm btn-primary px-4 ms-ok" style="background-color:#1e3a8a;">OK</button></div>
                            </div>
                        </div>
                        <small class="text-muted d-block mt-1">Group-ওয়ালা Class সিলেক্ট করলে সেই Class-এর সব Group-এ একসাথে Subject তৈরি হবে। নির্দিষ্ট Group চাইলে "সব Group" থেকে টিক তুলে বেছে নিন।</small>
                    <?php else: ?>
                        <select name="group_name" id="groupSelect" class="form-select">
                            <option value="">No Group (All Students)</option>
                            <?php foreach ($group_names as $gname => $gclassIds): ?>
                                <option value="<?php echo sjv($gname); ?>" data-classes="<?php echo sjv(implode(',', $gclassIds)); ?>" <?php echo ((string) $d['current_group_name'] === (string) $gname) ? 'selected' : ''; ?>><?php echo sjv($gname); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">Subject Name <span class="text-danger">*</span></label>
                <div class="col-sm-6"><input type="text" name="subject_name" class="form-control" value="<?php echo sjv($d['subject_name']); ?>" placeholder="e.g. Bangla 1st Paper" required></div>
            </div>

            <?php if ($view === 'edit'): ?>
            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">Rank (ক্রম)</label>
                <div class="col-sm-3">
                    <input type="number" min="1" name="sort_order" class="form-control" value="<?php echo (int) ($d['sort_order'] ?? 0) ?: ''; ?>" placeholder="যেমন ১">
                    <small class="text-muted">মার্কশিট/মার্ক এন্ট্রিতে বিষয় এই ক্রমে দেখাবে (১ = সবার ওপরে)।</small>
                </div>
            </div>
            <?php endif; ?>

            <div class="row mb-3 align-items-center" id="combinedWithRow">
                <label class="col-sm-3 col-form-label fw-bold text-end">Combined With</label>
                <div class="col-sm-6">
                    <select name="combined_with_id" id="combinedSelect" class="form-select">
                        <option value="">Select Subject</option>
                        <?php foreach ($all_subjects as $s): if ((int) $s['id'] === (int) $d['id']) continue; ?>
                            <option value="<?php echo (int) $s['id']; ?>" data-class="<?php echo (int) $s['class_id']; ?>" <?php echo (int) $d['combined_with_id'] === (int) $s['id'] ? 'selected' : ''; ?>><?php echo sjv($s['subject_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted" id="combinedHelpText">একই ক্লাসের ২টা পার্ট (যেমন: বাংলা ১ম পত্র + ২য় পত্র) একসাথে যুক্ত করতে চাইলে বেছে নিন।</small>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">Full Marks <span class="text-danger">*</span></label>
                <div class="col-sm-6"><input type="number" name="full_marks" class="form-control" value="<?php echo (int) $d['full_marks']; ?>" min="1" required></div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">Subject Type</label>
                <div class="col-sm-6 d-flex gap-4 align-items-center">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="subject_type" id="typeCompulsory" value="Compulsory" <?php echo $d['subject_type'] === 'Compulsory' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="typeCompulsory">Compulsory</label>
                    </div>
                    <div class="form-check" id="typeOptionalWrap">
                        <input class="form-check-input" type="radio" name="subject_type" id="typeOptional" value="Optional" <?php echo $d['subject_type'] === 'Optional' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="typeOptional">Optional</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="subject_type" id="typeCA" value="Continuous Assessment" <?php echo $d['subject_type'] === 'Continuous Assessment' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="typeCA">Continuous Assessment</label>
                    </div>
                </div>
            </div>

            <!-- Result Block — আরবি সাবজেক্ট রিপোর্ট কার্ডে মূল টেবিলের বাইরে আলাদা "Arabic Result" ব্লকে দেখায় -->
            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">Result Block</label>
                <div class="col-sm-7 d-flex gap-4 align-items-center">
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="result_block" id="blockMain" value="main" <?php echo ($d['result_block'] ?? 'main') !== 'arabic' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="blockMain">মূল রেজাল্ট (সাধারণ)</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="result_block" id="blockArabic" value="arabic" <?php echo ($d['result_block'] ?? 'main') === 'arabic' ? 'checked' : ''; ?>>
                        <label class="form-check-label" for="blockArabic">আরবি রেজাল্ট (আলাদা ব্লক)</label>
                    </div>
                </div>
            </div>

            <!-- Optional (৪র্থ) Subject সেটিং — শুধু Subject Type = Optional হলে দেখায় -->
            <div class="row mb-3" id="optionalRow" style="display:none;">
                <label class="col-sm-3 col-form-label fw-bold text-end">Optional Count</label>
                <div class="col-sm-7">
                    <div class="input-group" style="max-width:320px;">
                        <span class="input-group-text">GP &minus;</span>
                        <input type="number" name="optional_count" id="optionalDeduct" class="form-control" min="0" max="10" step="1" value="<?php echo $d['optional_count'] !== null ? (int) $d['optional_count'] : 2; ?>">
                        <span class="input-group-text">বাদ যাবে</span>
                    </div>
                    <small class="text-muted d-block mt-1">ডিফল্ট ২ (বাংলাদেশের নিয়ম): এই Subject-এ যত GP পাবে, তার থেকে <b id="optDeductTxt">২</b> বাদ দিয়ে বাকিটা মোট GPA-তে যোগ হবে। কম-বেশি করতে চাইলে সংখ্যাটা বদলান।</small>
                </div>
            </div>

            <div class="row mb-3 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">ধর্ম (Religion)</label>
                <div class="col-sm-6">
                    <select name="religion" class="form-select">
                        <option value="">সবার জন্য (কমন Subject)</option>
                        <?php $cur_rel = sr_norm($d['religion'] ?? ''); foreach (sr_options() as $rk => $rl): ?>
                            <option value="<?php echo $rk; ?>" <?php echo $cur_rel === $rk ? 'selected' : ''; ?>>শুধু <?php echo htmlspecialchars($rl, ENT_QUOTES, 'UTF-8'); ?> শিক্ষার্থীর জন্য</option>
                        <?php endforeach; ?>
                    </select>
                    <small class="text-muted d-block mt-1">ধর্ম শিক্ষার মতো Subject-এ বাছুন (যেমন "ইসলাম শিক্ষা" → Islam, "হিন্দু ধর্ম শিক্ষা" → Hinduism)। মার্কস এন্ট্রি, রেজাল্ট ও রুটিনে শুধু ঐ ধর্মের শিক্ষার্থী আসবে। সব ধর্মের জন্য আলাদা Subject তৈরি করুন; ফাঁকা রাখলে সবার জন্য।</small>
                </div>
            </div>

            <div class="row mb-4 align-items-center">
                <label class="col-sm-3 col-form-label fw-bold text-end">Status <span class="text-danger">*</span></label>
                <div class="col-sm-6">
                    <select name="status" class="form-select">
                        <option value="Active" <?php echo $d['status'] === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Inactive" <?php echo $d['status'] === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <hr>
            <div class="row">
                <div class="col-sm-6 offset-sm-3">
                    <button type="submit" name="save_subject" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;"><?php echo $view === 'edit' ? 'Update' : 'Create'; ?></button>
                    <a href="index.php?page=academic_subject" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                </div>
            </div>
        </form>
        </div><!-- /.subj-layout-main -->
        <?php if ($view === 'add'): ?>
        <!-- ডান পাশ: সিলেক্ট করা Class-গুলোর আগে তৈরি Subject (Class অনুযায়ী) -->
        <aside class="subj-side" id="subjSide" style="display:none;">
            <div class="subj-side-head"><i class="fa-solid fa-book-open"></i> তৈরি করা Subject-সমূহ</div>
            <div id="subjSideBody" class="subj-side-body"></div>
        </aside>
        <?php endif; ?>
        </div><!-- /.subj-layout -->
        <style>
            .subj-layout { display: flex; gap: 20px; align-items: flex-start; flex-wrap: wrap; }
            .subj-layout-main { flex: 1 1 560px; min-width: 0; }
            .subj-side { flex: 0 0 340px; max-width: 100%; position: sticky; top: 12px; border: 1px solid #e3e7ef; border-radius: 10px; background: #fafbfe; overflow: hidden; }
            .subj-side-head { padding: 10px 14px; font-weight: 700; color: #1e3a8a; border-bottom: 1px solid #e3e7ef; background: #f1f5ff; }
            .subj-side-body { max-height: 70vh; overflow-y: auto; padding: 8px 12px 12px; }
            .subj-side-empty { color: #8a93a6; font-size: 13.5px; padding: 14px 4px; }
            .ss-class { margin-top: 10px; }
            .ss-class-name { display: flex; justify-content: space-between; align-items: center; font-weight: 700; font-size: 14px; color: #0f172a; padding: 4px 0; border-bottom: 2px solid #1e3a8a; }
            .ss-class-name .badge { font-weight: 600; }
            .ss-group { font-size: 12px; font-weight: 700; color: #64748b; margin: 8px 0 2px; text-transform: uppercase; letter-spacing: .3px; }
            .ss-item { display: flex; align-items: center; gap: 6px; font-size: 13.5px; padding: 3px 0 3px 6px; border-bottom: 1px dashed #e6e9f0; }
            .ss-item.ss-off { color: #9aa3b5; text-decoration: line-through; }
            .ss-item.ss-dup { background: #fff1f0; color: #b42318; font-weight: 700; border-radius: 4px; }
            .ss-sl { min-width: 24px; color: #64748b; font-weight: 600; font-variant-numeric: tabular-nums; }
            .ss-total { display: flex; justify-content: space-between; font-weight: 700; font-size: 13.5px; color: #1e3a8a; background: #eef2ff; border-radius: 6px; padding: 5px 8px; margin-top: 6px; }
            .ss-total.ss-grand { background: #1e3a8a; color: #fff; margin-top: 12px; }
            .ss-fm { color: #94a3b8; font-size: 12px; }
            .ss-act { display: inline-flex; gap: 2px; }
            .ss-btn { border: 0; background: transparent; color: #64748b; padding: 1px 5px; font-size: 12px; cursor: pointer; border-radius: 4px; }
            .ss-btn:hover { background: #e2e8f0; color: #1e3a8a; }
            .ss-edit { background: #fffbea; border: 1px solid #fde68a; border-radius: 6px; padding: 6px; margin: 3px 0; }
            .ss-err { color: #b42318; font-size: 12px; margin-top: 3px; }
            .ss-none { font-size: 13px; color: #9aa3b5; padding: 4px 6px; }
            .ms-footer { position: sticky; bottom: 0; background: #fff; border-top: 1px solid #eef0f4; padding: 8px 12px 4px; margin-top: 4px; text-align: right; }
        </style>
    </div>

    <script>
        // Subject Type = Optional হলে Optional Count সেটিং দেখানো + লাইভ Preview + has_group=0 হলে Optional লুকানো
        (function () {
            const row = document.getElementById('optionalRow');
            const inp = document.getElementById('optionalDeduct');
            const txt = document.getElementById('optDeductTxt');
            const optWrap = document.getElementById('typeOptionalWrap');
            const optRadio = document.getElementById('typeOptional');
            const compRadio = document.getElementById('typeCompulsory');
            const bn = n => String(n).replace(/[0-9]/g, d => '০১২৩৪৫৬৭৮৯'[d]);
            function render() {
                const isOpt = optRadio && optRadio.checked && !optRadio.disabled;
                row.style.display = isOpt ? '' : 'none';
                inp.disabled = !isOpt; // Optional না হলে সাবমিটে যাবে না
                const ded = Math.max(0, Math.min(10, parseInt(inp.value, 10) || 0));
                txt.textContent = bn(ded);
            }
            window.syncSubjectTypeEligibility = function () {
                let allowOptional = true;
                <?php if ($view === 'edit'): ?>
                    const sel = document.getElementById('classSelect');
                    const opt = sel && sel.options[sel.selectedIndex];
                    allowOptional = !!(opt && opt.value && opt.dataset.hasGroup === '1');
                <?php else: ?>
                    const checked = Array.from(document.querySelectorAll('.subject-class-input:checked'));
                    if (checked.length > 0) {
                        allowOptional = checked.some(i => i.dataset.hasGroup === '1');
                    }
                <?php endif; ?>
                if (optWrap && optRadio) {
                    optWrap.style.display = allowOptional ? '' : 'none';
                    optRadio.disabled = !allowOptional;
                    if (!allowOptional && optRadio.checked && compRadio) {
                        compRadio.checked = true;
                    }
                }
                render();
            };
            document.querySelectorAll('input[name="subject_type"]').forEach(r => r.addEventListener('change', render));
            inp.addEventListener('input', render);
            window.syncSubjectTypeEligibility();
        })();

        // "Combined With" ড্রপডাউনে শুধু একই Class-এর subject-গুলোই দেখানো হয়
        function filterCombinedSubjects() {
            <?php if ($view === 'edit'): ?>
                const classId = document.getElementById('classSelect').value;
            <?php else: ?>
                const checked = document.querySelectorAll('.subject-class-input:checked');
                const classId = checked.length === 1 ? checked[0].value : null;
            <?php endif; ?>
            const select = document.getElementById('combinedSelect');
            Array.from(select.options).forEach(opt => {
                if (!opt.value) { opt.hidden = false; return; }
                opt.hidden = classId && opt.dataset.class !== classId;
            });
        }
        filterCombinedSubjects();

        // Group ফিল্ড শুধু তখনই দেখানো হয় যখন সিলেক্ট করা Class(গুলো)-এর Has Group = Yes
        <?php if ($view === 'edit'): ?>
        function filterGroupOptions() {
            const sel = document.getElementById('classSelect');
            const opt = sel.options[sel.selectedIndex];
            const hasGroup = opt && opt.dataset.hasGroup === '1';
            const classIds = opt && opt.value ? [opt.value] : [];
            const row = document.getElementById('subjectGroupRow');
            const groupSelect = document.getElementById('groupSelect');
            row.style.display = hasGroup ? '' : 'none';
            if (!hasGroup) { groupSelect.value = ''; }
            Array.from(groupSelect.options).forEach(o => {
                if (!o.value) { o.hidden = false; return; }
                const optClasses = (o.dataset.classes || '').split(',').filter(Boolean);
                o.hidden = classIds.length > 0 && !classIds.some(cid => optClasses.includes(cid));
            });
        }
        <?php else: ?>
        // Add ভিউ: Group চেকবক্স — "সব Group" টিক থাকলে বাকিগুলো টিক+লক থাকে (শুধু __all__ সাবমিট হয়)
        function visibleGroupItems() {
            return Array.from(document.querySelectorAll('#groupChecks .grp-item-wrap')).filter(w => w.style.display !== 'none');
        }
        function effectiveGroupCount() {
            const hasGroup = document.getElementById('subjectGroupRow').style.display !== 'none';
            if (!hasGroup) return 1;
            const items = visibleGroupItems();
            if (document.getElementById('grpAll').checked) return items.length;
            return items.filter(w => w.querySelector('.grp-item').checked).length;
        }
        function filterGroupOptions() {
            const checked = Array.from(document.querySelectorAll('.subject-class-input:checked'));
            const hasGroup = checked.length > 0 && checked.every(i => i.dataset.hasGroup === '1');
            const classIds = checked.map(i => i.value);
            const row = document.getElementById('subjectGroupRow');
            const allBox = document.getElementById('grpAll');
            row.style.display = hasGroup ? '' : 'none';
            // Row লুকানো থাকলে কোনো Group ইনপুটই সাবমিট হবে না (Group ছাড়া Class)
            document.querySelectorAll('#groupChecks input').forEach(i => { i.disabled = !hasGroup || (i.classList.contains('grp-item') && allBox.checked); });
            document.querySelectorAll('#groupChecks .grp-item-wrap').forEach(w => {
                const wc = (w.dataset.classes || '').split(',').filter(Boolean);
                w.style.display = (classIds.length === 0 || classIds.some(cid => wc.includes(cid))) ? '' : 'none';
            });
        }
        (function () {
            const allBox = document.getElementById('grpAll');
            const items = () => Array.from(document.querySelectorAll('#groupChecks .grp-item'));
            allBox.addEventListener('change', function () {
                items().forEach(i => { i.checked = allBox.checked; i.disabled = allBox.checked; });
                if (typeof refreshCombinedState === 'function') refreshCombinedState();
            });
            items().forEach(i => i.addEventListener('change', function () {
                const vis = items().filter(x => x.closest('.grp-item-wrap').style.display !== 'none');
                if (vis.length && vis.every(x => x.checked)) { allBox.checked = true; items().forEach(x => { x.disabled = true; }); }
                if (typeof refreshCombinedState === 'function') refreshCombinedState();
            }));
            document.getElementById('subjForm').addEventListener('submit', function (e) {
                const rowVisible = document.getElementById('subjectGroupRow').style.display !== 'none';
                if (rowVisible && !allBox.checked && !items().some(i => i.checked && !i.disabled && i.closest('.grp-item-wrap').style.display !== 'none')) {
                    e.preventDefault(); alert('অন্তত একটা Group সিলেক্ট করুন।');
                }
            });
        })();
        <?php endif; ?>
        filterGroupOptions();

        <?php if ($view === 'add'): ?>
        // ------------------- Add ভিউ: Class পিল-পিকার -------------------
        (function () {
            const inputs = Array.from(document.querySelectorAll('.subject-class-input'));
            const countEl = document.getElementById('subjSelectedCount');
            const combinedRow = document.getElementById('combinedWithRow');
            const combinedHelp = document.getElementById('combinedHelpText');

            function refresh() {
                const checked = inputs.filter(i => i.checked);
                countEl.textContent = checked.length;
                filterCombinedSubjects();
                filterGroupOptions();
                refreshCombinedState();
                if (typeof window.syncSubjectTypeEligibility === 'function') window.syncSubjectTypeEligibility();
                if (typeof updateMsLabels === 'function') updateMsLabels();
                if (typeof renderSide === 'function') renderSide();
            }
            // একাধিক Class বা একাধিক Group-এ একসাথে বানালে Combined With অর্থহীন — তখন disable/হালকা করে দেওয়া হয়
            window.refreshCombinedState = function () {
                const checked = inputs.filter(i => i.checked);
                if (checked.length === 1 && effectiveGroupCount() <= 1) {
                    combinedRow.classList.remove('opacity-50');
                    document.getElementById('combinedSelect').disabled = false;
                    combinedHelp.textContent = 'একই ক্লাসের ২টা পার্ট (যেমন: বাংলা ১ম পত্র + ২য় পত্র) একসাথে যুক্ত করতে চাইলে বেছে নিন।';
                } else {
                    combinedRow.classList.add('opacity-50');
                    document.getElementById('combinedSelect').disabled = true;
                    document.getElementById('combinedSelect').value = '';
                    combinedHelp.textContent = 'একাধিক Class বা একাধিক Group সিলেক্ট করা থাকলে Combined With প্রযোজ্য না — শুধু একটা Class ও একটা Group সিলেক্ট করলে এটা কাজ করবে।';
                }
            };
            inputs.forEach(i => i.addEventListener('change', refresh));

            // ---- মাল্টি-সিলেক্ট ড্রপডাউন: খোলা/বন্ধ + বাটনের লেখা ----
            const msWraps = Array.from(document.querySelectorAll('.ms-wrap'));
            msWraps.forEach(w => {
                w.querySelector('.ms-toggle').addEventListener('click', function (e) {
                    e.stopPropagation();
                    const willOpen = !w.classList.contains('open');
                    msWraps.forEach(x => x.classList.remove('open'));
                    if (willOpen) w.classList.add('open');
                });
                w.querySelector('.ms-menu').addEventListener('click', e => e.stopPropagation());
                w.querySelector('.ms-ok').addEventListener('click', () => w.classList.remove('open'));
            });
            document.addEventListener('click', () => msWraps.forEach(x => x.classList.remove('open')));
            document.addEventListener('keydown', e => { if (e.key === 'Escape') msWraps.forEach(x => x.classList.remove('open')); });

            function summarize(labels, emptyText) {
                if (labels.length === 0) return [emptyText, true];
                if (labels.length <= 3) return [labels.join(', '), false];
                return [labels.slice(0, 2).join(', ') + ' +' + (labels.length - 2) + ' আরও (' + labels.length + 'টি)', false];
            }
            function updateMsLabels() {
                const cl = inputs.filter(i => i.checked).map(i => i.dataset.label);
                const [ct, cEmpty] = summarize(cl, 'Select Class');
                const cEl = document.querySelector('#classMsBtn .ms-label');
                cEl.textContent = ct; cEl.classList.toggle('text-muted', cEmpty);

                const gEl = document.querySelector('#groupMsBtn .ms-label');
                if (document.getElementById('grpAll').checked) {
                    gEl.textContent = 'সব Group (All Groups)'; gEl.classList.remove('text-muted');
                } else {
                    const gl = Array.from(document.querySelectorAll('#groupChecks .grp-item'))
                        .filter(i => i.checked && i.closest('.grp-item-wrap').style.display !== 'none').map(i => i.dataset.label);
                    const [gt, gEmpty] = summarize(gl, 'Select Group');
                    gEl.textContent = gt; gEl.classList.toggle('text-muted', gEmpty);
                }
            }
            document.getElementById('subjForm').addEventListener('change', updateMsLabels);

            // ---- ডান পাশের প্যানেল: সিলেক্ট করা Class-গুলোর আগে তৈরি Subject (Class অনুযায়ী) ----
            const SUBJ_BY_CLASS = <?php echo json_encode($subj_by_class, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
            const CLASS_NAMES = <?php echo json_encode($class_name_map, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?>;
            const CLASS_HAS_GROUP = <?php echo json_encode(array_column(array_map(fn($c) => ['id' => (int) $c['id'], 'hg' => (int) $c['has_group']], $classes), 'hg', 'id')); ?>;
            const sideBody = document.getElementById('subjSideBody');
            const nameInput = document.querySelector('#subjForm input[name="subject_name"]');
            function el(tag, cls, text) { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }
            let editingId = null;
            const CSRF = <?php echo json_encode(csrf_token()); ?>;
            function post(data) {
                const fd = new FormData(); fd.append('csrf_token', CSRF);
                Object.keys(data).forEach(k => fd.append(k, data[k]));
                return fetch('index.php?page=academic_subject', {method: 'POST', body: fd, credentials: 'same-origin'}).then(r => r.json());
            }
            function moveSub(cid, sb, d) {
                const list = SUBJ_BY_CLASS[cid] || [], i = list.indexOf(sb), j = i + d;
                if (j < 0 || j >= list.length || (list[j].g || '') !== (sb.g || '')) return; // শুধু একই Group-এর ভেতরে
                post({quick_subject: d < 0 ? 'up' : 'down', id: sb.i}).then(r => {
                    if (r.ok) { list[i] = list[j]; list[j] = sb; renderSide(); } else { alert(r.msg || 'সম্ভব হয়নি'); }
                }).catch(() => alert('নেটওয়ার্ক সমস্যা'));
            }
            function editorRow(sb, cid) {
                const row = el('div', 'ss-edit');
                const nm = el('input', 'form-control form-control-sm'); nm.value = sb.n; nm.maxLength = 150;
                const fm = el('input', 'form-control form-control-sm'); fm.type = 'number'; fm.min = 1; fm.value = sb.f; fm.title = 'Full Marks';
                const ty = el('select', 'form-select form-select-sm');
                const allowOpt = !!CLASS_HAS_GROUP[cid] || sb.t === 'Optional';
                const tyOpts = allowOpt ? [['Compulsory', 'Compulsory'], ['Optional', 'Optional'], ['Continuous Assessment', 'CA']] : [['Compulsory', 'Compulsory'], ['Continuous Assessment', 'CA']];
                tyOpts.forEach(o => { const op = el('option', '', o[1]); op.value = o[0]; if (o[0] === sb.t) op.selected = true; ty.appendChild(op); });
                const msg = el('div', 'ss-err');
                const bs = el('button', 'btn btn-sm btn-success', 'Save'); bs.type = 'button';
                const bc = el('button', 'btn btn-sm btn-outline-secondary', 'Cancel'); bc.type = 'button';
                bc.addEventListener('click', () => { editingId = null; renderSide(); });
                bs.addEventListener('click', () => {
                    bs.disabled = true;
                    post({quick_subject: 'save', id: sb.i, subject_name: nm.value, full_marks: fm.value, subject_type: ty.value}).then(r => {
                        if (r.ok) { sb.n = r.n; sb.f = r.f; sb.t = r.t; editingId = null; renderSide(); }
                        else { msg.textContent = r.msg || 'সেভ হয়নি'; bs.disabled = false; }
                    }).catch(() => { msg.textContent = 'নেটওয়ার্ক সমস্যা'; bs.disabled = false; });
                });
                const r2 = el('div', 'd-flex gap-1'); r2.appendChild(fm); r2.appendChild(ty);
                const r3 = el('div', 'd-flex gap-1 mt-1'); r3.appendChild(bs); r3.appendChild(bc);
                row.appendChild(nm); row.appendChild(r2); row.appendChild(r3); row.appendChild(msg);
                return row;
            }
            function renderSide() {
                const typed = nameInput.value.trim().toLowerCase();
                const checked = inputs.filter(i => i.checked);
                sideBody.textContent = '';
                // Class সিলেক্ট না থাকলে প্যানেলটাই দেখানো হয় না
                document.getElementById('subjSide').style.display = checked.length ? '' : 'none';
                if (!checked.length) { return; }
                let grandTotal = 0;
                checked.forEach(inp => {
                    const cid = inp.value, list = SUBJ_BY_CLASS[cid] || [];
                    const box = el('div', 'ss-class');
                    const head = el('div', 'ss-class-name');
                    head.appendChild(el('span', '', CLASS_NAMES[cid] || ('Class #' + cid)));
                    head.appendChild(el('span', 'badge bg-primary', list.length + ' টি'));
                    box.appendChild(head);
                    if (!list.length) {
                        box.appendChild(el('div', 'ss-none', 'এখনো কোনো Subject নেই।'));
                    } else {
                        let lastGroup = null, serial = 0;
                        list.forEach(sb => {
                            const g = sb.g || '';
                            if (g !== lastGroup) { box.appendChild(el('div', 'ss-group', g ? g : 'No Group')); lastGroup = g; }
                            const row = el('div', 'ss-item' + (sb.a ? '' : ' ss-off') + (typed && sb.n.trim().toLowerCase() === typed ? ' ss-dup' : ''));
                            serial++;
                            if (editingId === sb.i) { box.appendChild(editorRow(sb, cid)); return; }
                            row.appendChild(el('span', 'ss-sl', serial + '.'));
                            row.appendChild(el('span', 'ss-nm', sb.n));
                            row.appendChild(el('span', 'ss-fm', '(' + sb.f + ')'));
                            if (sb.t === 'Optional') row.appendChild(el('span', 'badge bg-warning text-dark', 'Optional'));
                            else if (sb.t === 'Continuous Assessment') row.appendChild(el('span', 'badge bg-info text-dark', 'CA'));
                            const act = el('span', 'ss-act ms-auto');
                            [['fa-arrow-up', 'ওপরে নিন', () => moveSub(cid, sb, -1)], ['fa-arrow-down', 'নিচে নিন', () => moveSub(cid, sb, 1)], ['fa-pen', 'Edit', () => { editingId = sb.i; renderSide(); }]].forEach(a => {
                                const b = el('button', 'ss-btn'); b.type = 'button'; b.title = a[1];
                                const ic = el('i', 'fa-solid ' + a[0]); b.appendChild(ic); b.addEventListener('click', a[2]); act.appendChild(b);
                            });
                            row.appendChild(act);
                            box.appendChild(row);
                        });
                        const act = list.filter(x => x.a).length;
                        const foot = el('div', 'ss-total');
                        foot.appendChild(el('span', '', 'মোট Subject'));
                        const tm = list.reduce((t, x) => t + (x.a ? (+x.f || 0) : 0), 0);
                        foot.appendChild(el('span', '', list.length + ' টি' + (act !== list.length ? ' (সক্রিয় ' + act + ')' : '') + ' · মোট নম্বর ' + tm));
                        box.appendChild(foot);
                    }
                    grandTotal += list.length;
                    sideBody.appendChild(box);
                });
                if (checked.length > 1) {
                    const gt = el('div', 'ss-total ss-grand');
                    gt.appendChild(el('span', '', 'সব Class মিলিয়ে মোট (' + checked.length + 'টি Class)'));
                    gt.appendChild(el('span', '', grandTotal + ' টি'));
                    sideBody.appendChild(gt);
                }
            }
            document.getElementById('subjForm').addEventListener('change', renderSide);
            nameInput.addEventListener('input', renderSide);

            document.getElementById('subjSelectAllBtn').addEventListener('click', function () {
                inputs.forEach(i => { i.checked = true; });
                refresh();
            });
            document.getElementById('subjClearAllBtn').addEventListener('click', function () {
                inputs.forEach(i => { i.checked = false; });
                refresh();
            });
            refresh();
            updateMsLabels();
            renderSide();
        })();
        <?php endif; ?>
    </script>

<?php else: ?>
    <?php
    // ------------------- LIST VIEW -------------------
    $f_class  = $_GET['f_class'] ?? 'All';
    $f_name   = trim($_GET['f_name'] ?? '');
    $f_group  = $_GET['f_group'] ?? 'All';
    $f_type   = $_GET['f_type'] ?? 'All';
    $f_status = $_GET['f_status'] ?? 'All';

    $f_class_id = ($f_class !== 'All' && ctype_digit((string) $f_class) && (int) $f_class > 0) ? (int) $f_class : 0;
    if ($f_class_id === 0) { $f_class = 'All'; }
    $f_class_has_group = $f_class_id > 0 ? csf_class_has_group($pdo, $f_class_id) : null;

    // নির্বাচিত Class অনুযায়ী প্রযোজ্য Group লিস্ট (has_group = 0 হলে কোনো Group অপশন নয়)
    $group_names_visible = [];
    if ($f_class_id === 0) {
        $group_names_visible = $group_names;
    } elseif ($f_class_has_group) {
        foreach ($group_names as $gname => $gclassIds) {
            if (in_array($f_class_id, $gclassIds, true)) {
                $group_names_visible[$gname] = $gclassIds;
            }
        }
    }
    if ($f_group !== 'All' && $f_group !== 'None' && !isset($group_names_visible[$f_group])) {
        $f_group = 'All';
    }

    // নির্বাচিত Class/Group/Status অনুযায়ী DB-তে বিদ্যমান ও প্রযোজ্য Subject Type
    $eligible_types = csf_eligible_subject_types($pdo, [
        'class_id'   => $f_class_id,
        'group_name' => $f_group,
        'status'     => $f_status,
    ]);
    if ($f_type !== 'All' && !in_array($f_type, $eligible_types, true)) {
        $f_type = 'All';
    }

    $where = [];
    $params = [];
    if ($f_class_id > 0) { $where[] = 'academic_subjects.class_id = ?'; $params[] = $f_class_id; }
    if ($f_name !== '')  { $where[] = 'academic_subjects.subject_name LIKE ?'; $params[] = "%$f_name%"; }
    if ($f_group !== 'All') {
        // Group নামের ভিত্তিতে ফিল্টার — Nine-এর Science আর Ten-এর Science দুটোই একসাথে আসবে
        if ($f_group === 'None') { $where[] = 'academic_subjects.group_id IS NULL'; }
        else { $where[] = 'academic_groups.group_name = ?'; $params[] = $f_group; }
    }
    if ($f_type !== 'All')   { $where[] = 'academic_subjects.subject_type = ?'; $params[] = $f_type; }
    if ($f_status !== 'All') { $where[] = 'academic_subjects.status = ?'; $params[] = $f_status; }

    $sql = "SELECT academic_subjects.*, academic_classes.class_name, academic_groups.group_name FROM academic_subjects
            LEFT JOIN academic_classes ON academic_classes.id = academic_subjects.class_id
            LEFT JOIN academic_groups ON academic_groups.id = academic_subjects.group_id";
    if ($where) $sql .= " WHERE " . implode(' AND ', $where);
    // Class অনুযায়ী সিরিয়াল (Class-এর rank অনুযায়ী: Three, Four, Five...), প্রতিটা Class-এর ভেতরে যে ক্রমে সাবজেক্ট যোগ হয়েছে সেই ক্রমে
    // Class → Group (No Group আগে, তারপর Group তৈরির ক্রমে) → Subject যোগ হওয়ার ক্রমে
    $sql .= " ORDER BY academic_classes.rank ASC, academic_classes.class_name ASC, academic_subjects.class_id ASC, academic_subjects.group_id ASC, academic_subjects.sort_order ASC, academic_subjects.id ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    ?>
    <div class="card-custom">
        <?php if ($sub_msg): ?><div class="alert alert-success py-2"><?php echo htmlspecialchars($sub_msg); ?></div><?php endif; ?>
        <?php if ($sub_err): ?><div class="alert alert-danger py-2"><?php echo htmlspecialchars($sub_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-start mb-3">
            <a href="index.php?page=academic_subject&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
            <div class="text-end">
                <a href="index.php?page=academic_subject_import" class="btn btn-outline-primary btn-sm">
                    <i class="fa-solid fa-file-import"></i> Import Subject
                </a>
                <div class="text-muted small mt-1">Showing 1-<?php echo count($rows); ?> of <?php echo count($rows); ?> items.</div>
            </div>
        </div>

        <form method="GET" action="index.php">
            <input type="hidden" name="page" value="academic_subject">
            <div class="table-responsive">
                <table class="table table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Srl.</th>
                            <th>Rank (ক্রম)</th>
                            <th>Class Name</th>
                            <th>Subject Name</th>
                            <th>Full Marks</th>
                            <th>Group</th>
                            <th>Subject Type</th>
                            <th>Optional Count (GP &minus; বাদ)</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        <tr>
                            <th></th>
                            <th></th>
                            <th>
                                <select name="f_class" id="sjFilterClass" class="form-select form-select-sm" onchange="sjFilterClassChanged(this.form)">
                                    <option value="All">All</option>
                                    <?php foreach ($classes as $c): ?>
                                        <option value="<?php echo (int) $c['id']; ?>" data-has-group="<?php echo (int) $c['has_group']; ?>" <?php echo (string) $f_class === (string) $c['id'] ? 'selected' : ''; ?>><?php echo sjv($c['class_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th><input type="text" name="f_name" class="form-control form-control-sm" value="<?php echo sjv($f_name); ?>"></th>
                            <th></th>
                            <th>
                                <select name="f_group" id="sjFilterGroup" class="form-select form-select-sm" onchange="sjFilterGroupChanged(this.form)" <?php echo ($f_class_id > 0 && !$f_class_has_group) ? 'disabled' : ''; ?>>
                                    <option value="All"><?php echo ($f_class_id > 0 && !$f_class_has_group) ? 'No Group' : 'All'; ?></option>
                                    <?php if ($f_class_id === 0 || $f_class_has_group): ?>
                                        <option value="None" <?php echo $f_group === 'None' ? 'selected' : ''; ?>>No Group</option>
                                        <?php foreach ($group_names_visible as $gname => $gclassIds): ?>
                                            <option value="<?php echo sjv($gname); ?>" data-classes="<?php echo sjv(implode(',', $gclassIds)); ?>" <?php echo (string) $f_group === (string) $gname ? 'selected' : ''; ?>><?php echo sjv($gname); ?></option>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </th>
                            <th>
                                <select name="f_type" id="sjFilterType" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_type === 'All' ? 'selected' : ''; ?>>All</option>
                                    <?php foreach ($eligible_types as $et): ?>
                                        <option value="<?php echo sjv($et); ?>" <?php echo $f_type === $et ? 'selected' : ''; ?>><?php echo sjv($et); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </th>
                            <th></th>
                            <th>
                                <select name="f_status" class="form-select form-select-sm" onchange="this.form.submit()">
                                    <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
                                    <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="Inactive" <?php echo $f_status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                            </th>
                            <th><button type="submit" class="btn btn-sm btn-outline-primary">Filter</button></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($rows): $srl = 1; $prev_key = null;
                            // প্রতিটা (Class + Group)-এর subject count আগে বের করা, হেডার সারিতে দেখানোর জন্য
                            $grp_counts = [];
                            $grp_marks = []; $grand_marks = 0;
                            foreach ($rows as $r0) { $k0 = (int) $r0['class_id'] . '|' . (int) $r0['group_id']; $grp_counts[$k0] = ($grp_counts[$k0] ?? 0) + 1; $grp_marks[$k0] = ($grp_marks[$k0] ?? 0) + (int) $r0['full_marks']; $grand_marks += (int) $r0['full_marks']; }
                            foreach ($rows as $row):
                                $cur_key = (int) $row['class_id'] . '|' . (int) $row['group_id'];
                                if ($cur_key !== $prev_key): $prev_key = $cur_key; ?>
                            <tr class="table-secondary">
                                <td colspan="10" class="fw-bold">
                                    <i class="fa-solid fa-layer-group me-1"></i>
                                    <?php echo sjv($row['class_name'] ?? '-'); ?> &mdash; <?php echo $row['group_name'] ? sjv($row['group_name']) : 'No Group (সব শিক্ষার্থী)'; ?>
                                    <span class="badge bg-dark ms-2"><?php echo (int) $grp_counts[$cur_key]; ?> Subject</span>
                                    <span class="badge bg-primary ms-1">মোট নম্বর: <?php echo (int) $grp_marks[$cur_key]; ?></span>
                                </td>
                            </tr>
                            <?php endif; ?>
                            <tr data-sid="<?php echo (int) $row['id']; ?>" data-grp="<?php echo sjv($cur_key); ?>">
                                <td class="sj-srl"><?php echo $srl++; ?></td>
                                <td class="text-nowrap">
                                    <span class="badge bg-primary me-1 sj-rank"><?php echo (int) $row['sort_order']; ?></span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" title="ওপরে নিন" onclick="sjMove(<?php echo (int) $row['id']; ?>,'up')"><i class="fa-solid fa-arrow-up"></i></button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-1" title="নিচে নিন" onclick="sjMove(<?php echo (int) $row['id']; ?>,'down')"><i class="fa-solid fa-arrow-down"></i></button>
                                </td>
                                <td><?php echo sjv($row['class_name'] ?? '-'); ?></td>
                                <td><?php echo sjv($row['subject_name']); ?></td>
                                <td><?php echo (int) $row['full_marks']; ?></td>
                                <td><?php echo $row['group_name'] ? sjv($row['group_name']) : 'No Group'; ?></td>
                                <td><?php echo sjv($row['subject_type']); ?><?php echo (($row['result_block'] ?? 'main') === 'arabic') ? ' <span class="badge bg-success">আরবি</span>' : ''; ?><?php if (sr_norm($row['religion'] ?? '') !== ''): ?> <span class="badge bg-info text-dark"><?php echo htmlspecialchars(sr_norm($row['religion']), ENT_QUOTES, 'UTF-8'); ?></span><?php endif; ?></td>
                                <td><?php echo ($row['subject_type'] === 'Optional') ? 'GP − ' . ($row['optional_count'] !== null ? (int) $row['optional_count'] : 2) : '-'; ?></td>
                                <td><?php
                                    $st_active = $row['status'] === 'Active';
                                    $st_cls = $st_active ? 'bg-success' : 'bg-secondary';
                                    $st_lbl = $st_active ? 'Active' : 'Inactive';
                                    if (perm_can_edit($pdo, 'academic_subject')): ?>
                                    <button type="button" class="badge border-0 <?php echo $st_cls; ?>" title="Click to make <?php echo $st_active ? 'Inactive' : 'Active'; ?>" onclick="return sjToggleRow(<?php echo (int) $row['id']; ?>, 'স্ট্যাটাস <?php echo $st_active ? 'Inactive' : 'Active'; ?> করবেন?');"><?php echo $st_lbl; ?></button>
                                    <?php else: ?><span class="badge <?php echo $st_cls; ?>"><?php echo $st_lbl; ?></span><?php endif; ?></td>
                                <td class="text-nowrap">
                                    <a href="index.php?page=academic_subject&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-secondary" title="View / Edit"><i class="fa-solid fa-eye"></i></a>
                                    <a href="index.php?page=academic_subject&view=edit&id=<?php echo (int) $row['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                    <button type="button" class="btn btn-sm btn-outline-danger" title="Delete" onclick="sjDeleteRow(<?php echo (int) $row['id']; ?>)"><i class="fa-solid fa-trash"></i></button>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="10" class="text-center text-muted py-3">No data found</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if ($rows): ?>
                    <tfoot>
                        <tr class="table-primary fw-bold">
                            <td colspan="4" class="text-end">সর্বমোট (<?php echo count($rows); ?> টি Subject)</td>
                            <td><?php echo (int) $grand_marks; ?></td>
                            <td colspan="5"><?php echo count($grp_marks) > 1 ? 'মোট Full Marks — ' . count($grp_marks) . 'টি Class/Group মিলিয়ে' : 'মোট Full Marks'; ?></td>
                        </tr>
                    </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </form>

        <!-- ডিলিটের জন্য আলাদা, ফিল্টার ফর্মের বাইরে একটা শেয়ার্ড হিডেন ফর্ম — টেবিলের
             সারি-ভিত্তিক ফর্ম আগে ফিল্টার ফর্মের ভেতরে নেস্টেড থাকায় ব্রাউজার সেটাকে
             ইনভ্যালিড HTML ধরে নিয়ে বাদ দিয়ে দিচ্ছিল, তাই ডিলিট কাজ করছিল না — সেটার ফিক্স -->
        <form method="POST" action="index.php?page=academic_subject" id="sjDeleteForm" class="d-none">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" id="sjDeleteId">
            <input type="hidden" name="delete_subject" value="1">
        </form>
        <form method="POST" action="index.php?page=academic_subject" id="sjToggleForm" class="d-none">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" id="sjToggleId">
            <input type="hidden" name="toggle_status" value="1">
        </form>
        <script>
            function sjToggleRow(id, msg) {
                if (!confirm(msg)) return false;
                document.getElementById('sjToggleId').value = id;
                document.getElementById('sjToggleForm').submit();
                return false;
            }
        </script>
        <form method="POST" action="index.php?page=academic_subject" id="sjMoveForm" class="d-none">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="id" id="sjMoveId">
            <input type="hidden" name="dir" id="sjMoveDir">
            <input type="hidden" name="back" value="<?php echo sjv(http_build_query(array_filter(['f_class' => $f_class !== 'All' ? $f_class : '', 'f_name' => $f_name, 'f_group' => $f_group !== 'All' ? $f_group : '', 'f_type' => $f_type !== 'All' ? $f_type : '', 'f_status' => $f_status !== 'All' ? $f_status : ''], 'strlen'))); ?>">
            <input type="hidden" name="move_subject" value="1">
        </form>
        <script>
            function sjFilterClassChanged(form) {
                var grp = document.getElementById('sjFilterGroup');
                var typ = document.getElementById('sjFilterType');
                if (grp) { grp.value = 'All'; }
                if (typ) { typ.value = 'All'; }
                form.submit();
            }
            function sjFilterGroupChanged(form) {
                var typ = document.getElementById('sjFilterType');
                if (typ) { typ.value = 'All'; }
                form.submit();
            }
            function sjMove(id, dir) {
                // রিলোড ছাড়াই (AJAX): সারি অদলবদল + Rank/Srl. আপডেট; কিছু ভুল হলে পুরনো পদ্ধতিতে রিলোড
                const tr = document.querySelector('tr[data-sid="' + id + '"]');
                const fallback = function () {
                    document.getElementById('sjMoveId').value = id;
                    document.getElementById('sjMoveDir').value = dir;
                    document.getElementById('sjMoveForm').submit();
                };
                if (!tr) { fallback(); return; }
                const fd = new FormData();
                fd.append('csrf_token', document.querySelector('#sjMoveForm input[name="csrf_token"]').value);
                fd.append('quick_subject', dir); fd.append('id', id);
                fetch('index.php?page=academic_subject', {method: 'POST', body: fd, credentials: 'same-origin'})
                    .then(function (r) { return r.json(); })
                    .then(function (r) {
                        if (!r.ok) { fallback(); return; }
                        if (!r.moved) { return; } // সবার ওপরে/নিচে — কিছু বদলায়নি
                        const other = document.querySelector('tr[data-sid="' + r.with + '"]');
                        if (!other || other.dataset.grp !== tr.dataset.grp) { location.reload(); return; } // ফিল্টারের কারণে প্রতিবেশী দেখা যাচ্ছে না
                        const up = dir === 'up';
                        if (up) { other.parentNode.insertBefore(tr, other); } else { other.parentNode.insertBefore(other, tr); }
                        tr.querySelector('.sj-rank').textContent = r.rank_me;
                        other.querySelector('.sj-rank').textContent = r.rank_with;
                        let n = 0;
                        document.querySelectorAll('tr[data-sid] .sj-srl').forEach(function (td) { td.textContent = ++n; });
                        tr.style.transition = 'background .6s'; tr.style.background = '#fff3cd';
                        setTimeout(function () { tr.style.background = ''; }, 700);
                    })
                    .catch(fallback);
            }
            function sjDeleteRow(id) {
                if (!confirm('মুছে ফেলবেন?')) return;
                document.getElementById('sjDeleteId').value = id;
                document.getElementById('sjDeleteForm').submit();
            }
        </script>
    </div>
<?php endif; ?>
