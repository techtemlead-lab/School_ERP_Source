<?php
// admin/result_assign_exams.php - Exam Module > Exam Settings > Assign Exam
// Unified (Class + Exam Term) multi-part matrix: auto-detects active Exam Parts
// (Written, Oral, Formative, MCQ, etc.) and lets admins toggle parts & edit all
// Full/Pass marks in a single clean table.
require_once __DIR__ . '/../config/report_card_helpers.php';

$ae_err = $_SESSION['ae_err'] ?? '';
$ae_msg = $_SESSION['ae_msg'] ?? '';
unset($_SESSION['ae_err'], $_SESSION['ae_msg']);

// ---------------------------------------------------------------
// টেবিল না থাকলে অটো তৈরি
// ---------------------------------------------------------------
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS exam_assign_subjects (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        class_id INT NOT NULL,
        term_id INT NOT NULL,
        part_id INT NOT NULL,
        subject_id INT NOT NULL,
        full_mark_subject DECIMAL(6,2) NOT NULL DEFAULT 100,
        pass_mark_subject DECIMAL(6,2) NULL DEFAULT NULL,
        mark_for_term_percent DECIMAL(6,2) NOT NULL DEFAULT 100,
        full_mark_exam DECIMAL(6,2) NOT NULL DEFAULT 100,
        pass_mark_exam DECIMAL(6,2) NOT NULL DEFAULT 33,
        pass_individual TINYINT(1) NOT NULL DEFAULT 1,
        fail_on_absent TINYINT(1) NOT NULL DEFAULT 1,
        status VARCHAR(20) NOT NULL DEFAULT 'Active',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_assign (term_id, part_id, subject_id),
        KEY idx_class (class_id), KEY idx_session (session_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);
rc_ensure_assign_pass_mark_column($pdo);

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;

if (!function_exists('aev')) {
    function aev($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }
}
if (!function_exists('ae_fmt_num')) {
    function ae_fmt_num($v): string {
        $n = (float) $v;
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}

// -----------------------------------------------------------
// POST Handler - একসাথে সব Subject ও Active Parts সেভ / Delete
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ae_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=result_assign_exams');
        exit();
    }

    if (isset($_POST['save_assign_matrix'])) {
        $class_id = (int) ($_POST['class_id'] ?? 0);
        $term_id  = (int) ($_POST['term_id'] ?? 0);
        $subject_ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['subject_id'] ?? [])))));

        $sess_part_stmt = $pdo->prepare("SELECT id, part_name, COALESCE(part_short_name, '') AS part_short_name FROM exam_parts WHERE session_id=? AND status='Active'");
        $sess_part_stmt->execute([$current_session_id]);
        $all_sess_parts = $sess_part_stmt->fetchAll(PDO::FETCH_ASSOC);
        $all_sess_part_ids = array_map(static fn($r) => (int) $r['id'], $all_sess_parts);
        $part_key_map = [];
        foreach ($all_sess_parts as $sp) {
            $part_key_map[(int) $sp['id']] = rc_match_component_key((string) ($sp['part_name'] ?? ''), (string) ($sp['part_short_name'] ?? ''));
        }
        $assignable_parts = rc_filter_assignable_parts($pdo, $all_sess_parts, $term_id);
        $assignable_part_ids = array_map(static fn($r) => (int) $r['id'], $assignable_parts);

        $posted_parts = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['active_parts'] ?? [])))));
        $active_parts = array_values(array_intersect($posted_parts, $assignable_part_ids));

        if ($class_id <= 0 || $term_id <= 0 || !$subject_ids) {
            $_SESSION['ae_err'] = 'Class এবং Exam Term সিলেক্ট করুন এবং অন্তত একটা Subject থাকতে হবে।';
            header('Location: index.php?page=result_assign_exams&view=add&class_id=' . $class_id . '&term_id=' . $term_id);
            exit();
        }
        if (!$active_parts) {
            $_SESSION['ae_err'] = 'অন্তত একটি Exam Part সিলেক্ট করুন।';
            header('Location: index.php?page=result_assign_exams&view=add&class_id=' . $class_id . '&term_id=' . $term_id);
            exit();
        }

        // Server-side total & Pass Mark check across all checked parts
        $nm_stmt = $pdo->prepare("SELECT subject_name FROM academic_subjects WHERE id=?");
        $over = [];
        $bad_pass = [];
        foreach ($subject_ids as $sid0) {
            $fms = round((float) ($_POST['full_mark_subject'][$sid0] ?? 100), 2);
            $pms_raw = trim((string) ($_POST['pass_mark_subject'][$sid0] ?? ''));
            $pms = ($pms_raw !== '' && is_numeric($pms_raw)) ? round((float) $pms_raw, 2) : 0.0;
            if ($pms < 0 || $pms > $fms + 0.0001) {
                $nm_stmt->execute([$sid0]);
                $bad_pass[] = ($nm_stmt->fetchColumn() ?: "#$sid0") . ": Pass Mark " . ae_fmt_num($pms) . " (0 থেকে Full Mark " . ae_fmt_num($fms) . "-এর মধ্যে হতে হবে)";
            }
            $sum = 0.0;
            foreach ($active_parts as $pid0) {
                $val = round((float) ($_POST['part_full'][$sid0][$pid0] ?? 0), 2);
                if ($val > 0) {
                    $sum += $val;
                }
            }
            if ($sum > $fms + 0.0001) {
                $nm_stmt->execute([$sid0]);
                $over[] = ($nm_stmt->fetchColumn() ?: "#$sid0") . ": মোট " . ae_fmt_num($sum) . " (Full Mark " . ae_fmt_num($fms) . "-এর বেশি)";
            }
        }
        if ($bad_pass) {
            $_SESSION['ae_err'] = 'সেভ হয়নি — সঠিক Pass Mark দিন: ' . implode(' | ', $bad_pass);
            header('Location: index.php?page=result_assign_exams&view=add&class_id=' . $class_id . '&term_id=' . $term_id);
            exit();
        }
        if ($over) {
            $_SESSION['ae_err'] = 'সেভ হয়নি — Full Mark-এর চেয়ে বেশি নম্বর দেওয়া যাবে না: ' . implode(' | ', $over);
            header('Location: index.php?page=result_assign_exams&view=add&class_id=' . $class_id . '&term_id=' . $term_id);
            exit();
        }

        $pdo->beginTransaction();
        try {
            $inact_part_stmt = $pdo->prepare(
                "UPDATE exam_assign_subjects SET status='Inactive' WHERE session_id=? AND class_id=? AND term_id=? AND part_id=?"
            );
            foreach ($all_sess_part_ids as $pid_all) {
                if (!in_array($pid_all, $active_parts, true)) {
                    $inact_part_stmt->execute([$current_session_id, $class_id, $term_id, $pid_all]);
                }
            }

            $up_stmt = $pdo->prepare(
                "INSERT INTO exam_assign_subjects
                    (session_id, class_id, term_id, part_id, subject_id, full_mark_subject, pass_mark_subject, mark_for_term_percent, full_mark_exam, pass_mark_exam, pass_individual, fail_on_absent, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
                 ON DUPLICATE KEY UPDATE
                    session_id=VALUES(session_id),
                    class_id=VALUES(class_id),
                    full_mark_subject=VALUES(full_mark_subject),
                    pass_mark_subject=VALUES(pass_mark_subject),
                    mark_for_term_percent=VALUES(mark_for_term_percent),
                    full_mark_exam=VALUES(full_mark_exam),
                    pass_mark_exam=VALUES(pass_mark_exam),
                    pass_individual=VALUES(pass_individual),
                    fail_on_absent=VALUES(fail_on_absent),
                    status='Active'"
            );
            $inact_sub_stmt = $pdo->prepare(
                "UPDATE exam_assign_subjects SET status='Inactive' WHERE session_id=? AND class_id=? AND term_id=? AND part_id=? AND subject_id=?"
            );

            $saved_pairs = 0;
            foreach ($subject_ids as $sid) {
                $full_mark_subject = round((float) ($_POST['full_mark_subject'][$sid] ?? 100), 2);
                $pms_raw           = trim((string) ($_POST['pass_mark_subject'][$sid] ?? ''));
                $pass_mark_subject = ($pms_raw !== '' && is_numeric($pms_raw))
                    ? max(0.0, min($full_mark_subject, round((float) $pms_raw, 2)))
                    : round($full_mark_subject * 0.33, 2);
                $mark_for_term     = round((float) ($_POST['mark_for_term_percent'][$sid] ?? 100), 2);
                $pass_individual   = 0;
                $fail_on_absent    = (isset($_POST['fail_on_absent'][$sid]) && $_POST['fail_on_absent'][$sid] === '1') ? 1 : 0;

                foreach ($active_parts as $pid) {
                    $fme = round((float) ($_POST['part_full'][$sid][$pid] ?? 0), 2);
                    if ($fme > 0) {
                        $up_stmt->execute([
                            $current_session_id, $class_id, $term_id, $pid, $sid,
                            $full_mark_subject, $pass_mark_subject, $mark_for_term, $fme, 0.0,
                            $pass_individual, $fail_on_absent,
                        ]);
                        $saved_pairs++;
                    } else {
                        $inact_sub_stmt->execute([$current_session_id, $class_id, $term_id, $pid, $sid]);
                    }
                }
            }

            $pdo->commit();
            sec_log_activity($pdo, 'Result', 'Update', "ক্লাস আইডি {$class_id}, টার্ম আইডি {$term_id} এর Assign Exam Matrix (" . count($active_parts) . " পার্ট, {$saved_pairs} এন্ট্রি) সেভ করা হয়েছে");
            $_SESSION['ae_msg'] = 'Assign Exam সফলভাবে সেভ হয়েছে (' . count($active_parts) . ' টি Part, ' . $saved_pairs . ' টি এন্ট্রি)।';
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['ae_err'] = 'সেভ করতে সমস্যা হয়েছে: ' . $e->getMessage();
        }
        header('Location: index.php?page=result_assign_exams&view=add&class_id=' . $class_id . '&term_id=' . $term_id);
        exit();
    } elseif (isset($_POST['delete_assign'])) {
        $class_id = (int) ($_POST['class_id'] ?? 0);
        $term_id  = (int) ($_POST['term_id'] ?? 0);
        $part_id  = (int) ($_POST['part_id'] ?? 0);
        if ($term_id <= 0) {
            $_SESSION['ae_err'] = 'মুছে ফেলার জন্য সঠিক Exam Term সিলেক্ট করুন।';
        } else {
            $del_sql = 'DELETE FROM exam_assign_subjects WHERE session_id=? AND term_id=?';
            $del_params = [$current_session_id, $term_id];
            if ($class_id > 0) { $del_sql .= ' AND class_id=?'; $del_params[] = $class_id; }
            if ($part_id > 0)  { $del_sql .= ' AND part_id=?';  $del_params[] = $part_id; }
            $del_stmt = $pdo->prepare($del_sql);
            $del_stmt->execute($del_params);
            $del_cnt = (int) $del_stmt->rowCount();
            $scope_txt = "টার্ম আইডি {$term_id}"
                . ($class_id > 0 ? ", ক্লাস আইডি {$class_id}" : ', সব ক্লাস')
                . ($part_id > 0 ? ", পার্ট আইডি {$part_id}" : ', সব পার্ট');
            sec_log_activity($pdo, 'Result', 'Delete', "{$scope_txt} এর Assign Exam ({$del_cnt} টি সাবজেক্ট রো) মুছে ফেলা হয়েছে");
            $_SESSION['ae_msg'] = $del_cnt > 0
                ? "Assign Exam মুছে ফেলা হয়েছে ({$del_cnt} টি সাবজেক্ট এন্ট্রি)।"
                : 'নির্বাচিত কম্বিনেশনে কোনো Assign Exam পাওয়া যায়নি।';
        }
        header('Location: index.php?page=result_assign_exams');
        exit();
    }
}

$view = $_GET['view'] ?? 'list';

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$terms_stmt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id=? AND status='Active' ORDER BY rank ASC");
$terms_stmt->execute([$current_session_id]);
$terms = $terms_stmt->fetchAll();
$parts_stmt = $pdo->prepare("SELECT id, part_name, COALESCE(part_short_name, '') AS part_short_name, main_part_id FROM exam_parts WHERE session_id=? AND status='Active' ORDER BY rank ASC, id ASC");
$parts_stmt->execute([$current_session_id]);
$all_parts_raw = $parts_stmt->fetchAll();
$parts = rc_filter_assignable_parts($pdo, $all_parts_raw, (int) ($_GET['term_id'] ?? 0));
?>

<style>
.yn-btn3 { border: none; border-radius: 4px; color: #fff; font-weight: 700; font-size: 11px; padding: 3px 10px; min-width: 44px; }
.yn-yes3 { background-color: #1e3a8a; }
.yn-no3  { background-color: #e0533f; }
.ae-part-chip {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 5px 12px; border: 1px solid #cbd5e1; border-radius: 999px;
    background: #fff; cursor: pointer; font-size: 13px; font-weight: 600;
    color: #334155; user-select: none; transition: all .15s ease;
}
.ae-part-chip input { margin: 0; cursor: pointer; }
.ae-part-chip.active {
    background: #eff6ff; border-color: #1e3a8a; color: #1e3a8a;
}
.ae-part-inputs { display: flex; gap: 4px; align-items: center; justify-content: center; }
.ae-part-inputs input { width: 62px; text-align: center; padding: 3px 4px; }
.ae-part-sep { color: #94a3b8; font-size: 12px; font-weight: 700; }
.ae-matrix-tbl th, .ae-matrix-tbl td { vertical-align: middle; }
</style>

<?php if ($view === 'add'): ?>
    <?php
    $sel_class = (int) ($_GET['class_id'] ?? 0);
    $sel_term  = (int) ($_GET['term_id'] ?? 0);
    $is_monthly_term = $sel_term > 0 ? rc_term_is_monthly($pdo, $sel_term) : false;
    $assignable_pid_map = array_flip(array_map(static fn($r) => (int) $r['id'], $parts));

    $subjects = [];
    $existing = []; // [$subject_id][$part_id] => row
    $auto_active_part_ids = [];

    if ($sel_class > 0) {
        $sstmt = $pdo->prepare("SELECT id, subject_name, subject_code, full_marks FROM academic_subjects WHERE class_id=? AND status='Active' ORDER BY sort_order ASC, id ASC");
        $sstmt->execute([$sel_class]);
        $subjects = $sstmt->fetchAll();
    }

    if ($sel_class > 0 && $sel_term > 0) {
        $estmt = $pdo->prepare("SELECT * FROM exam_assign_subjects WHERE session_id=? AND class_id=? AND term_id=? AND status='Active' AND full_mark_exam > 0");
        $estmt->execute([$current_session_id, $sel_class, $sel_term]);
        foreach ($estmt->fetchAll() as $er) {
            $esid = (int) $er['subject_id'];
            $epid = (int) $er['part_id'];
            if (!isset($assignable_pid_map[$epid])) {
                continue;
            }
            $existing[$esid][$epid] = $er;
            if ((float) $er['full_mark_exam'] > 0 && !in_array($epid, $auto_active_part_ids, true)) {
                $auto_active_part_ids[] = $epid;
            }
        }
    }

    // ---- অন্য Class থেকে সব Part সহ Assign কপি ----
    $copy_from = (int) ($_GET['copy_from'] ?? 0);
    $copy_src_list = []; $copy_default = 0; $copy_note = '';
    if ($sel_class > 0 && $sel_term > 0) {
        $cl = $pdo->prepare(
            "SELECT DISTINCT eas.class_id, c.class_name, c.rank
             FROM exam_assign_subjects eas
             JOIN academic_classes c ON c.id = eas.class_id
             WHERE eas.session_id=? AND eas.term_id=? AND eas.class_id<>? AND eas.status='Active' AND eas.full_mark_exam > 0
             ORDER BY c.rank ASC"
        );
        $cl->execute([$current_session_id, $sel_term, $sel_class]);
        $copy_src_list = $cl->fetchAll();
        $rk = $pdo->prepare("SELECT rank FROM academic_classes WHERE id=?");
        $rk->execute([$sel_class]);
        $my_rank = (int) $rk->fetchColumn();
        foreach ($copy_src_list as $cs0) { if ((int) $cs0['rank'] < $my_rank) { $copy_default = (int) $cs0['class_id']; } }
        if (!$copy_default && $copy_src_list) { $copy_default = (int) $copy_src_list[0]['class_id']; }

        if ($copy_from > 0 && $subjects) {
            $cs = $pdo->prepare(
                "SELECT eas.*, s.subject_name, s.subject_code
                 FROM exam_assign_subjects eas
                 JOIN academic_subjects s ON s.id = eas.subject_id
                 WHERE eas.session_id=? AND eas.class_id=? AND eas.term_id=? AND eas.status='Active' AND eas.full_mark_exam > 0"
            );
            $cs->execute([$current_session_id, $copy_from, $sel_term]);
            $by_name = []; $by_code = [];
            $src_parts = [];
            foreach ($cs->fetchAll() as $r0) {
                $nk = mb_strtolower(trim((string) $r0['subject_name']));
                $ck = mb_strtolower(trim((string) $r0['subject_code']));
                $pid0 = (int) $r0['part_id'];
                $by_name[$nk][$pid0] = $r0;
                if ($ck !== '') { $by_code[$ck][$pid0] = $r0; }
                if ((float) $r0['full_mark_exam'] > 0 && !in_array($pid0, $src_parts, true)) {
                    $src_parts[] = $pid0;
                }
            }
            $matched = 0; $missed = [];
            foreach ($subjects as $sub0) {
                $k1 = mb_strtolower(trim((string) $sub0['subject_name']));
                $k2 = mb_strtolower(trim((string) $sub0['subject_code']));
                $hit_map = $by_name[$k1] ?? ($k2 !== '' ? ($by_code[$k2] ?? null) : null);
                if ($hit_map) {
                    $existing[(int) $sub0['id']] = $hit_map;
                    $matched++;
                } else {
                    $missed[] = $sub0['subject_name'];
                }
            }
            if ($src_parts) {
                $auto_active_part_ids = $src_parts;
            }
            $copy_note = $matched . ' টি Subject-এর সব Part একসাথে কপি হয়েছে।' . ($missed ? ' মিলেনি (ডিফল্ট মান বসেছে): ' . implode(', ', $missed) . '।' : '') . ' প্রয়োজনে পরিবর্তন করে "Save Assign Exam" চাপুন।';
        }
    }

    // নতুন (খালি) অ্যাসাইনমেন্ট হলে অটো ডিফল্ট পার্ট নির্ধারণ (Oral আনচেক থাকবে যতক্ষণ না অ্যাডমিন সেট করেন)
    if ($sel_class > 0 && $sel_term > 0 && !$auto_active_part_ids && $parts) {
        $f_pid = 0;
        try {
            if ($pdo->query("SHOW TABLES LIKE 'formative_settings'")->fetch()) {
                $fst = $pdo->prepare("SELECT part_id FROM formative_settings WHERE session_id=? AND class_id=? AND term_id=? AND status='Active' AND part_id>0 LIMIT 1");
                $fst->execute([$current_session_id, $sel_class, $sel_term]);
                $f_pid = (int) ($fst->fetchColumn() ?: 0);
            }
        } catch (Throwable $e) {
            $f_pid = 0;
        }
        $written_pid = 0;
        foreach ($parts as $p) {
            if (rc_match_component_key((string) ($p['part_name'] ?? ''), (string) ($p['part_short_name'] ?? '')) === 'written') {
                $written_pid = (int) $p['id'];
                break;
            }
        }
        if ($written_pid > 0) {
            $auto_active_part_ids[] = $written_pid;
        } else {
            $auto_active_part_ids[] = (int) $parts[0]['id'];
        }
        if ($f_pid > 0 && isset($assignable_pid_map[$f_pid]) && !in_array($f_pid, $auto_active_part_ids, true)) {
            $auto_active_part_ids[] = $f_pid;
        }
    }
    $auto_active_part_ids = array_values(array_intersect(array_unique(array_map('intval', $auto_active_part_ids)), array_keys($assignable_pid_map)));
    ?>
    <div class="card-custom">
        <?php if ($ae_err): ?><div class="alert alert-danger py-2"><?php echo aev($ae_err); ?></div><?php endif; ?>
        <?php if ($ae_msg): ?><div class="alert alert-success py-2"><?php echo aev($ae_msg); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <a href="index.php?page=result_assign_exams" class="btn btn-sm btn-warning text-white fw-bold">
                <i class="fa-solid fa-arrow-left me-1"></i> Assign List
            </a>
            <span class="text-muted small">Class ও Exam Term সিলেক্ট করুন — সব Exam Part এক টেবিলেই সেট করা যাবে।</span>
        </div>

        <form method="GET" action="index.php" class="mb-3">
            <input type="hidden" name="page" value="result_assign_exams">
            <input type="hidden" name="view" value="add">

            <div class="row g-3 justify-content-center align-items-end">
                <div class="col-md-4 col-sm-6">
                    <label for="ae_class" class="form-label fw-bold small mb-1">Class <span class="text-danger">*</span></label>
                    <select name="class_id" id="ae_class" class="form-select">
                        <option value="0">-- Select Class --</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo $sel_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo aev($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-5 col-sm-6">
                    <label for="ae_term" class="form-label fw-bold small mb-1">Exam Term <span class="text-danger">*</span></label>
                    <select name="term_id" id="ae_term" class="form-select">
                        <option value="0">-- Select Exam Term --</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo aev($t['term_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </form>

        <?php if ($copy_src_list): ?>
        <form method="GET" action="index.php" class="row g-2 align-items-center justify-content-center mb-3">
            <input type="hidden" name="page" value="result_assign_exams">
            <input type="hidden" name="view" value="add">
            <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
            <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
            <div class="col-auto fw-bold small">Copy from Class</div>
            <div class="col-auto">
                <select name="copy_from" class="form-select form-select-sm">
                    <?php foreach ($copy_src_list as $cs1): $cid1 = (int) $cs1['class_id']; ?>
                        <option value="<?php echo $cid1; ?>" <?php echo ($copy_from ?: $copy_default) === $cid1 ? 'selected' : ''; ?>><?php echo aev($cs1['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto"><button type="submit" class="btn btn-warning btn-sm fw-bold"><i class="fa-solid fa-copy me-1"></i> Copy All Parts</button></div>
        </form>
        <?php if ($copy_note): ?><div class="alert alert-info py-2 small"><?php echo aev($copy_note); ?></div><?php endif; ?>
        <?php endif; ?>

        <div id="ae_result_wrap">
        <?php if ($sel_class <= 0 || $sel_term <= 0): ?>
            <?php
            $ae_quick_classes = [];
            if ($sel_term > 0) {
                $qc_stmt = $pdo->prepare(
                    "SELECT DISTINCT eas.class_id, c.class_name
                     FROM exam_assign_subjects eas
                     LEFT JOIN academic_classes c ON c.id = eas.class_id
                     INNER JOIN academic_subjects asb ON asb.id = eas.subject_id
                     WHERE eas.session_id = ? AND eas.term_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0
                     ORDER BY c.rank ASC, c.class_name ASC"
                );
                $qc_stmt->execute([$current_session_id, $sel_term]);
                $ae_quick_classes = $qc_stmt->fetchAll();
            }
            ?>
            <?php if ($ae_quick_classes): ?>
                <div class="border rounded bg-light p-3 mb-3">
                    <div class="small fw-bold text-muted mb-2"><i class="fa-solid fa-bolt text-warning me-1"></i> এই Exam Term-এর অ্যাসাইন করা Class-গুলো (এক ক্লিকে এডিট করুন):</div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($ae_quick_classes as $qc): ?>
                            <a href="index.php?page=result_assign_exams&view=add&term_id=<?php echo $sel_term; ?>&class_id=<?php echo (int) $qc['class_id']; ?>"
                               class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-semibold">
                                <?php echo aev($qc['class_name'] ?: ('Class #' . (int) $qc['class_id'])); ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            <div class="text-center text-muted py-4">উপরে Class এবং Exam Term সিলেক্ট করুন — তাহলে ঐ ক্লাসের সব Subject ও সক্রিয় Exam Part এক টেবিলেই দেখাবে।</div>
        <?php elseif (!$subjects): ?>
            <div class="text-center text-muted py-4">এই ক্লাসের জন্য কোনো Subject পাওয়া যায়নি। প্রথমে Academic Module &gt; Subject থেকে Subject যোগ করুন।</div>
        <?php elseif (!$parts): ?>
            <div class="text-center text-muted py-4">এই সেশনে কোনো Active Exam Part পাওয়া যায়নি। প্রথমে <a href="index.php?page=result_exam_parts">Exam Parts</a> থেকে পার্ট তৈরি করুন।</div>
        <?php else: ?>
            <form method="POST" action="index.php?page=result_assign_exams" id="aeMatrixForm">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
                <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">

                <div class="border rounded bg-light p-3 mb-3">
                    <div class="small fw-bold text-dark mb-2">
                        <i class="fa-solid fa-layer-group text-primary me-1"></i> এই পরীক্ষায় যে Exam Part-গুলো থাকবে (টিক দিন/তুলে দিন — কলাম অটো অ্যাডজাস্ট হবে):
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($parts as $p):
                            $pid = (int) $p['id'];
                            $checked = in_array($pid, $auto_active_part_ids, true);
                        ?>
                            <label class="ae-part-chip <?php echo $checked ? 'active' : ''; ?>">
                                <input type="checkbox" class="ae-part-toggle" name="active_parts[]" value="<?php echo $pid; ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                <span><?php echo aev($p['part_name']); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div id="aeNoPartWarn" class="text-danger small fw-bold mt-2" style="display:none;">অন্তত একটি Exam Part সিলেক্ট করুন।</div>
                    <?php if (!$is_monthly_term): ?>
                        <div class="small text-muted mt-2">
                            <i class="fa-solid fa-wand-magic-sparkles text-info me-1"></i>
                            <strong>Monthly Exam:</strong> এখানে আলাদা কোনো ম্যানুয়াল Monthly ঘর যোগ করার প্রয়োজন নেই — <strong>Monthly Exam</strong> মডিউল/টার্ম থেকে মার্কস Marks Entry ও Result-এ স্বয়ংক্রিয়ভাবে যুক্ত হবে (যেমন Full Mark <code>50</code>, Written <code>40</code> হলে বাকি <code>10</code> Monthly Exam থেকে আসবে)।
                        </div>
                    <?php endif; ?>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle ae-matrix-tbl" data-is-monthly-term="<?php echo $is_monthly_term ? '1' : '0'; ?>">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width:150px;">Subject</th>
                                <th class="text-center" style="width:92px;">Full Mark</th>
                                <th class="text-center" style="width:92px;">Pass Mark<div class="small fw-normal text-muted" style="font-size:10px;">Overall</div></th>
                                <?php foreach ($parts as $p):
                                    $pid = (int) $p['id'];
                                    $vis = in_array($pid, $auto_active_part_ids, true);
                                ?>
                                    <th class="text-center ae-part-col" data-part-col="<?php echo $pid; ?>" style="min-width:105px;<?php echo $vis ? '' : 'display:none;'; ?>">
                                        <?php echo aev($p['part_name']); ?>
                                        <div class="small fw-normal text-muted">Max Mark</div>
                                    </th>
                                <?php endforeach; ?>
                                <th class="text-center" style="width:118px;">Parts Total</th>
                                <th class="text-center" style="width:82px;">Fail Absent?</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($subjects as $sub):
                                $sid = (int) $sub['id'];
                                $sub_ex_map = $existing[$sid] ?? [];
                                $first_ex = $sub_ex_map ? reset($sub_ex_map) : null;
                                $full_mark_subject = ($first_ex && isset($first_ex['full_mark_subject'])) ? (float) $first_ex['full_mark_subject'] : (float) $sub['full_marks'];
                                if ($first_ex && array_key_exists('pass_mark_subject', $first_ex) && $first_ex['pass_mark_subject'] !== null && $first_ex['pass_mark_subject'] !== '') {
                                    $pass_mark_subject = (float) $first_ex['pass_mark_subject'];
                                } else {
                                    $pass_mark_subject = round($full_mark_subject * 0.33, 2);
                                }
                                $mark_for_term_percent = ($first_ex && isset($first_ex['mark_for_term_percent'])) ? (float) $first_ex['mark_for_term_percent'] : 100.0;
                                $fail_on_absent  = ($first_ex && isset($first_ex['fail_on_absent'])) ? (int) $first_ex['fail_on_absent'] : 0;
                                $fa_hid = 'fa_' . $sid;
                            ?>
                                <tr data-sub-row="<?php echo $sid; ?>">
                                    <td>
                                        <input type="hidden" name="subject_id[]" value="<?php echo $sid; ?>">
                                        <input type="hidden" name="mark_for_term_percent[<?php echo $sid; ?>]" value="<?php echo aev(ae_fmt_num($mark_for_term_percent)); ?>">
                                        <input type="hidden" name="pass_individual[<?php echo $sid; ?>]" value="0">
                                        <strong><?php echo aev($sub['subject_name']); ?></strong>
                                        <?php if ($sub['subject_code']): ?><span class="text-muted small">(<?php echo aev($sub['subject_code']); ?>)</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" name="full_mark_subject[<?php echo $sid; ?>]" class="form-control form-control-sm text-center ae-fm" data-sid="<?php echo $sid; ?>" value="<?php echo aev(ae_fmt_num($full_mark_subject)); ?>" title="Overall Subject Full Marks">
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" name="pass_mark_subject[<?php echo $sid; ?>]" class="form-control form-control-sm text-center ae-pm" data-sid="<?php echo $sid; ?>" value="<?php echo aev(ae_fmt_num($pass_mark_subject)); ?>" title="Overall Subject Pass Marks">
                                    </td>
                                    <?php foreach ($parts as $p):
                                        $pid = (int) $p['id'];
                                        $vis = in_array($pid, $auto_active_part_ids, true);
                                        $pex = $sub_ex_map[$pid] ?? null;
                                        $pf_val = $pex ? ae_fmt_num($pex['full_mark_exam']) : '';
                                    ?>
                                        <td class="ae-part-col" data-part-col="<?php echo $pid; ?>" style="<?php echo $vis ? '' : 'display:none;'; ?>">
                                            <div class="ae-part-inputs">
                                                <input type="number" step="0.01" min="0" name="part_full[<?php echo $sid; ?>][<?php echo $pid; ?>]" class="form-control form-control-sm ae-pf" data-sid="<?php echo $sid; ?>" data-pid="<?php echo $pid; ?>" placeholder="Max" value="<?php echo aev($pf_val); ?>" title="<?php echo aev($p['part_name']); ?> Max Mark" style="width:78px;">
                                            </div>
                                        </td>
                                    <?php endforeach; ?>
                                    <td class="text-center">
                                        <span class="badge bg-success-subtle text-success ae-row-sum">0 / <?php echo aev(ae_fmt_num($full_mark_subject)); ?></span>
                                        <div class="small text-info fw-semibold ae-monthly-hint" style="display:none;font-size:10px;"></div>
                                        <div class="small text-danger fw-bold ae-err" style="display:none;font-size:10.5px;"></div>
                                    </td>
                                    <td class="text-center">
                                        <input type="hidden" name="fail_on_absent[<?php echo $sid; ?>]" id="<?php echo $fa_hid; ?>" value="<?php echo $fail_on_absent ? '1' : '0'; ?>">
                                        <button type="button" class="yn-btn3 <?php echo $fail_on_absent ? 'yn-yes3' : 'yn-no3'; ?>" data-target="<?php echo $fa_hid; ?>" onclick="ynToggle3(this)"><?php echo $fail_on_absent ? 'Yes' : 'No'; ?></button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="small text-muted mb-3">
                    <i class="fa-solid fa-circle-info text-primary me-1"></i> যেকোনো সাবজেক্টের কোনো পার্ট না থাকলে তার ঘর ফাঁকা বা <code>0</code> রাখুন। সেভ করলে ওই পার্টের পুরোনো মার্কস মুছে না গিয়ে শুধু <code>Inactive</code> হবে।
                </div>

                <hr>
                <div class="text-center">
                    <div id="aeTotalWarn" class="alert alert-danger py-2 mb-3 text-start" style="display:none"></div>
                    <button type="submit" id="aeSaveBtn" name="save_assign_matrix" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Assign Exam
                    </button>
                    <a href="index.php?page=result_assign_exams" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                </div>
            </form>
        <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <?php
    // ------------------- LIST VIEW: grouped by Exam Term -------------------
    $f_class = (int) ($_GET['f_class'] ?? 0);
    $f_term  = (int) ($_GET['f_term'] ?? 0);
    $f_part  = (int) ($_GET['f_part'] ?? 0);
    $f_sql = '';
    $f_params = [];
    if ($f_class > 0) { $f_sql .= ' AND eas.class_id = ?'; $f_params[] = $f_class; }
    if ($f_term > 0)  { $f_sql .= ' AND eas.term_id = ?';  $f_params[] = $f_term; }
    if ($f_part > 0)  { $f_sql .= ' AND eas.part_id = ?';  $f_params[] = $f_part; }
    $sql = "SELECT DISTINCT eas.term_id, eas.class_id, eas.part_id, eas.subject_id,
                   c.class_name, t.term_name, p.part_name
            FROM exam_assign_subjects eas
            LEFT JOIN academic_classes c ON c.id = eas.class_id
            LEFT JOIN exam_terms t ON t.id = eas.term_id
            LEFT JOIN exam_parts p ON p.id = eas.part_id
            INNER JOIN academic_subjects asb ON asb.id = eas.subject_id
            WHERE eas.session_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0" . $f_sql . "
            ORDER BY t.rank ASC, t.id ASC, c.rank ASC, c.class_name ASC, p.rank ASC, p.part_name ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$current_session_id], $f_params));
    $raw_rows = $stmt->fetchAll();

    $grouped_rows = [];
    foreach ($raw_rows as $r) {
        $tid = (int) $r['term_id'];
        $cid = (int) $r['class_id'];
        $pid = (int) $r['part_id'];
        $sid = (int) $r['subject_id'];
        if (!isset($grouped_rows[$tid])) {
            $grouped_rows[$tid] = [
                'term_id' => $tid,
                'term_name' => (string) ($r['term_name'] ?: ('Term #' . $tid)),
                'classes' => [],
                'parts' => [],
                'class_subject_counts' => [],
            ];
        }
        $cname = (string) ($r['class_name'] ?: ('Class #' . $cid));
        $pname = (string) ($r['part_name'] ?: ('Part #' . $pid));
        $grouped_rows[$tid]['classes'][$cid] = $cname;
        $grouped_rows[$tid]['parts'][$pid] = $pname;
        if (!isset($grouped_rows[$tid]['class_subject_counts'][$cid])) {
            $grouped_rows[$tid]['class_subject_counts'][$cid] = ['name' => $cname, 'sub_ids' => []];
        }
        $grouped_rows[$tid]['class_subject_counts'][$cid]['sub_ids'][$sid] = true;
    }
    ?>
    <div class="card-custom">
        <?php if ($ae_msg): ?><div class="alert alert-success py-2"><?php echo aev($ae_msg); ?></div><?php endif; ?>
        <?php if ($ae_err): ?><div class="alert alert-danger py-2"><?php echo aev($ae_err); ?></div><?php endif; ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <a href="index.php?page=result_assign_exams&view=add" class="btn btn-success"><i class="fa-solid fa-plus"></i></a>
            <span class="text-muted small">Showing <?php echo $grouped_rows ? 1 : 0; ?>-<?php echo count($grouped_rows); ?> of <?php echo count($grouped_rows); ?> item.</span>
        </div>

        <form method="GET" action="index.php" class="row g-2 align-items-end mb-3">
            <input type="hidden" name="page" value="result_assign_exams">
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold mb-1">Class</label>
                <select name="f_class" class="form-select form-select-sm">
                    <option value="0">All</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo aev($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold mb-1">Exam Term</label>
                <select name="f_term" class="form-select form-select-sm">
                    <option value="0">All</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $f_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo aev($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-bold mb-1">Exam Part</label>
                <select name="f_part" class="form-select form-select-sm" data-assigned-only="1">
                    <option value="0">All</option>
                    <?php foreach ($parts as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo $f_part === (int) $p['id'] ? 'selected' : ''; ?>><?php echo aev($p['part_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 col-sm-6 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm px-3"><i class="fa-solid fa-filter me-1"></i> Filter</button>
                <a href="index.php?page=result_assign_exams" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width:60px;">Srl.</th>
                        <th>Exam Term</th>
                        <th>Classes</th>
                        <th>Exam Parts</th>
                        <th>Subjects Assigned</th>
                        <th style="width:110px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($grouped_rows): $srl = 1; foreach ($grouped_rows as $g):
                        $edit_url = 'index.php?page=result_assign_exams&view=add&term_id=' . (int) $g['term_id']
                            . ($f_class > 0 ? '&class_id=' . $f_class : '');
                        $cls_json = [];
                        foreach ($g['classes'] as $cid0 => $cname0) { $cls_json[] = ['id' => (int) $cid0, 'name' => $cname0]; }
                        $prt_json = [];
                        foreach ($g['parts'] as $pid0 => $pname0) { $prt_json[] = ['id' => (int) $pid0, 'name' => $pname0]; }
                    ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td class="fw-bold"><?php echo aev($g['term_name']); ?></td>
                            <td><?php echo aev(implode(', ', $g['classes'])); ?></td>
                            <td><?php echo aev(implode(', ', $g['parts'])); ?></td>
                            <td>
                                <?php
                                $sub_links = [];
                                foreach ($g['class_subject_counts'] as $cid1 => $info) {
                                    $cnt1 = count($info['sub_ids']);
                                    $href = 'index.php?page=result_assign_exams&view=add&term_id=' . (int) $g['term_id'] . '&class_id=' . (int) $cid1;
                                    $sub_links[] = '<a href="' . aev($href) . '" class="text-decoration-none fw-semibold" title="Edit ' . aev($info['name']) . '">' . aev($info['name']) . '-' . $cnt1 . '</a>';
                                }
                                echo implode(', ', $sub_links);
                                ?>
                            </td>
                            <td class="text-nowrap">
                                <a href="<?php echo aev($edit_url); ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                <button type="button" class="btn btn-sm btn-outline-danger ae-del-btn"
                                    title="Delete"
                                    data-bs-toggle="modal"
                                    data-bs-target="#aeDeleteModal"
                                    data-term-id="<?php echo (int) $g['term_id']; ?>"
                                    data-term-name="<?php echo aev($g['term_name']); ?>"
                                    data-classes="<?php echo aev(json_encode($cls_json, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>"
                                    data-parts="<?php echo aev(json_encode($prt_json, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT)); ?>">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No data found</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="modal fade" id="aeDeleteModal" tabindex="-1" aria-labelledby="aeDeleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="index.php?page=result_assign_exams" class="modal-content" id="aeDeleteForm">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="term_id" id="aeDelTermId" value="0">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="aeDeleteModalLabel">Assign Exam মুছুন</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-3">Exam Term: <strong id="aeDelTermName"></strong></p>
                    <div class="mb-3">
                        <label for="aeDelClassId" class="form-label fw-bold small">Class</label>
                        <select name="class_id" id="aeDelClassId" class="form-select form-select-sm"></select>
                    </div>
                    <div class="mb-3">
                        <label for="aeDelPartId" class="form-label fw-bold small">Exam Part</label>
                        <select name="part_id" id="aeDelPartId" class="form-select form-select-sm"></select>
                    </div>
                    <div id="aeDelWarn" class="alert alert-warning py-2 small mb-0" style="display:none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="delete_assign" class="btn btn-danger btn-sm fw-bold">
                        <i class="fa-solid fa-trash me-1"></i> Delete
                    </button>
                </div>
            </form>
        </div>
    </div>
    <script>
    (function () {
        var modalEl = document.getElementById('aeDeleteModal');
        var termIdEl = document.getElementById('aeDelTermId');
        var termNameEl = document.getElementById('aeDelTermName');
        var clsSel = document.getElementById('aeDelClassId');
        var prtSel = document.getElementById('aeDelPartId');
        var warnEl = document.getElementById('aeDelWarn');
        var formEl = document.getElementById('aeDeleteForm');
        if (!modalEl || !clsSel || !prtSel || !formEl) return;

        function updateWarn() {
            var allCls = clsSel.value === '0';
            var allPrt = prtSel.value === '0';
            if (allCls && allPrt) {
                warnEl.style.display = 'block';
                warnEl.textContent = 'সতর্কতা: এই Exam Term-এর সব Class ও সব Exam Part-এর Assign Exam মুছে যাবে।';
            } else if (allCls) {
                warnEl.style.display = 'block';
                warnEl.textContent = 'সতর্কতা: নির্বাচিত Exam Part-এর সব Class-এর Assign Exam মুছে যাবে।';
            } else if (allPrt) {
                warnEl.style.display = 'block';
                warnEl.textContent = 'সতর্কতা: নির্বাচিত Class-এর সব Exam Part-এর Assign Exam মুছে যাবে।';
            } else {
                warnEl.style.display = 'none';
                warnEl.textContent = '';
            }
        }

        function fillSelect(sel, items, allLabel) {
            sel.innerHTML = '';
            items.forEach(function (it, idx) {
                var opt = document.createElement('option');
                opt.value = String(it.id);
                opt.textContent = it.name;
                if (idx === 0) opt.selected = true;
                sel.appendChild(opt);
            });
            var allOpt = document.createElement('option');
            allOpt.value = '0';
            allOpt.textContent = allLabel;
            sel.appendChild(allOpt);
        }

        modalEl.addEventListener('show.bs.modal', function (ev) {
            var btn = ev.relatedTarget;
            if (!btn) return;
            termIdEl.value = btn.getAttribute('data-term-id') || '0';
            termNameEl.textContent = btn.getAttribute('data-term-name') || '';
            var clsList = [], prtList = [];
            try { clsList = JSON.parse(btn.getAttribute('data-classes') || '[]'); } catch (e) {}
            try { prtList = JSON.parse(btn.getAttribute('data-parts') || '[]'); } catch (e) {}
            fillSelect(clsSel, clsList, 'All Classes (সব ক্লাস)');
            fillSelect(prtSel, prtList, 'All Parts (সব পার্ট)');
            updateWarn();
        });
        clsSel.addEventListener('change', updateWarn);
        prtSel.addEventListener('change', updateWarn);
        formEl.addEventListener('submit', function (e) {
            var cText = clsSel.options[clsSel.selectedIndex] ? clsSel.options[clsSel.selectedIndex].text : '';
            var pText = prtSel.options[prtSel.selectedIndex] ? prtSel.options[prtSel.selectedIndex].text : '';
            var msg = termNameEl.textContent + ' — ' + cText + ' / ' + pText + '\nনিশ্চিতভাবে মুছে ফেলবেন?';
            if (!confirm(msg)) { e.preventDefault(); }
        });
    })();
    </script>
<?php endif; ?>

<script>
function ynToggle3(btn) {
    var hidden = document.getElementById(btn.getAttribute('data-target'));
    var isYes = hidden.value === '1';
    hidden.value = isYes ? '0' : '1';
    btn.classList.toggle('yn-yes3', !isYes);
    btn.classList.toggle('yn-no3', isYes);
    btn.textContent = isYes ? 'No' : 'Yes';
}

(function () {
    var elClass = document.getElementById('ae_class');
    var elTerm  = document.getElementById('ae_term');
    if (!elClass || !elTerm) return;

    function loadTable() {
        var classId = elClass.value, termId = elTerm.value;
        if (classId === '0' && termId === '0') {
            window.location.href = 'index.php?page=result_assign_exams&view=add';
            return;
        }
        var url = 'index.php?page=result_assign_exams&view=add';
        if (classId !== '0') url += '&class_id=' + encodeURIComponent(classId);
        if (termId !== '0')  url += '&term_id=' + encodeURIComponent(termId);
        window.location.href = url;
    }

    elClass.addEventListener('change', loadTable);
    elTerm.addEventListener('change', loadTable);
})();

(function () {
    var form = document.getElementById('aeMatrixForm');
    if (!form) return;

    function num(v) { var n = parseFloat(v); return isNaN(n) ? 0 : n; }
    function fmt(n) { return (Math.round(n * 100) / 100).toString(); }

    function getActivePartIds() {
        var ids = {};
        form.querySelectorAll('input.ae-part-toggle').forEach(function (cb) {
            var pid = cb.value;
            var chip = cb.closest('.ae-part-chip');
            if (chip) chip.classList.toggle('active', cb.checked);
            if (cb.checked) ids[pid] = true;
        });
        return ids;
    }

    function syncColumnsAndValidate() {
        var active = getActivePartIds();
        var activeCount = Object.keys(active).length;

        form.querySelectorAll('.ae-part-col').forEach(function (el) {
            var pid = el.getAttribute('data-part-col');
            el.style.display = active[pid] ? '' : 'none';
        });

        var noPartWarn = document.getElementById('aeNoPartWarn');
        if (noPartWarn) noPartWarn.style.display = activeCount === 0 ? 'block' : 'none';

        var bad = [];
        var tbl = form.querySelector('.ae-matrix-tbl');
        var isMonthlyTerm = tbl && tbl.getAttribute('data-is-monthly-term') === '1';
        form.querySelectorAll('tr[data-sub-row]').forEach(function (tr) {
            var fmInp = tr.querySelector('input.ae-fm');
            var pmInp = tr.querySelector('input.ae-pm');
            var sumEl = tr.querySelector('.ae-row-sum');
            var mHintEl = tr.querySelector('.ae-monthly-hint');
            var errEl = tr.querySelector('.ae-err');
            var full = fmInp ? num(fmInp.value) : 0;
            var passM = pmInp ? num(pmInp.value) : 0;
            var total = 0;

            tr.querySelectorAll('input.ae-pf').forEach(function (pf) {
                var pid = pf.getAttribute('data-pid');
                if (active[pid]) {
                    var val = num(pf.value);
                    if (val > 0) total += val;
                }
            });

            var over = total > full + 0.0001;
            var passBad = pmInp && (passM < 0 || passM > full + 0.0001);
            var gap = (!isMonthlyTerm && total > 0 && full > total + 0.009) ? (full - total) : 0;

            if (fmInp) fmInp.classList.toggle('is-invalid', over);
            if (pmInp) pmInp.classList.toggle('is-invalid', Boolean(passBad));
            tr.querySelectorAll('input.ae-pf').forEach(function (pf) {
                var pid = pf.getAttribute('data-pid');
                pf.classList.toggle('is-invalid', Boolean(active[pid] && over));
            });

            if (sumEl) {
                sumEl.textContent = fmt(total) + ' / ' + fmt(full);
                sumEl.classList.toggle('bg-danger', over);
                sumEl.classList.toggle('text-white', over);
                sumEl.classList.toggle('bg-success-subtle', !over);
                sumEl.classList.toggle('text-success', !over);
            }
            if (mHintEl) {
                mHintEl.style.display = gap > 0 ? 'block' : 'none';
                mHintEl.textContent = gap > 0 ? ('+ ' + fmt(gap) + ' Monthly (Auto)') : '';
            }
            if (errEl) {
                var showErr = over || passBad;
                errEl.style.display = showErr ? 'block' : 'none';
                errEl.textContent = over ? ('+' + fmt(total - full) + ' বেশি') : (passBad ? 'Pass > Full!' : '');
            }
            if (over || passBad) {
                var sname = (tr.cells[0] ? tr.cells[0].textContent : '').trim().replace(/\s+/g, ' ');
                bad.push(sname + (over ? (' — Parts ' + fmt(total) + ' > Full ' + fmt(full)) : (' — Pass ' + fmt(passM) + ' > Full ' + fmt(full))));
            }
        });

        var w = document.getElementById('aeTotalWarn');
        var btn = document.getElementById('aeSaveBtn');
        if (w) {
            w.style.display = bad.length ? 'block' : 'none';
            w.innerHTML = bad.length
                ? '<b>Full Mark / Pass Mark সীমা যাচাই করুন:</b><br>' + bad.map(function (x) { return '• ' + x.replace(/</g, '&lt;'); }).join('<br>')
                : '';
        }
        if (btn) {
            btn.disabled = (bad.length > 0 || activeCount === 0);
        }
        return bad.length === 0 && activeCount > 0;
    }

    form.addEventListener('change', function (e) {
        if (e.target.matches && e.target.matches('input.ae-part-toggle')) {
            syncColumnsAndValidate();
        }
    });
    form.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('input.ae-pf, input.ae-fm, input.ae-pm')) {
            syncColumnsAndValidate();
        }
    });
    form.addEventListener('submit', function (e) {
        if (!syncColumnsAndValidate()) {
            e.preventDefault();
        }
    });
    syncColumnsAndValidate();
})();
</script>
