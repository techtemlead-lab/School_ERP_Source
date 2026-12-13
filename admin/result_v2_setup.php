<?php
// admin/result_v2_setup.php - Result Module > Exam & Mark Setup Hub (5 Tabs)
require_once __DIR__ . '/../config/result_v2_engine.php';
require_once __DIR__ . '/partials/result_v2_ui.php';

rv2_ensure_schema($pdo);
$current_session = $pdo->query("SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$sid = $current_session ? (int) $current_session['id'] : 0;
$sname = $current_session['session_name'] ?? 'No Active Session';
if ($sid > 0) {
    rv2_seed_defaults($pdo, $sid);
}

function rv2s($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function rv2s_num($n): string { return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'); }

$msg = $_SESSION['rv2s_msg'] ?? '';
$err = $_SESSION['rv2s_err'] ?? '';
unset($_SESSION['rv2s_msg'], $_SESSION['rv2s_err']);

$valid_tabs = ['blueprint', 'terms', 'components', 'grades', 'teachers'];
$tab = in_array($_GET['tab'] ?? 'blueprint', $valid_tabs, true) ? (string) $_GET['tab'] : 'blueprint';

$sel_term_id  = (int) ($_POST['term_id'] ?? $_GET['term_id'] ?? 0);
$sel_class_id = (int) ($_POST['class_id'] ?? $_GET['class_id'] ?? 0);

// ---------------------------------------------------------------
// POST Handlers
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_tab = in_array($_POST['tab'] ?? $tab, $valid_tabs, true) ? (string) ($_POST['tab'] ?? $tab) : 'blueprint';
    $redir = 'index.php?page=result_v2_setup&tab=' . urlencode($post_tab)
        . ($sel_term_id > 0 ? '&term_id=' . $sel_term_id : '')
        . ($sel_class_id > 0 ? '&class_id=' . $sel_class_id : '');

    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['rv2s_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: ' . $redir);
        exit();
    }

    if ($sid <= 0) {
        $_SESSION['rv2s_err'] = 'কোনো Active Session সেট করা নেই।';
        header('Location: ' . $redir);
        exit();
    }

    // 1) Exam Types CRUD
    if (isset($_POST['save_exam_type'])) {
        $tid_pk   = (int) ($_POST['et_id'] ?? 0);
        $tkey     = preg_replace('/[^a-z0-9_]+/', '_', strtolower(trim((string) ($_POST['type_key'] ?? ''))));
        $tname    = trim((string) ($_POST['type_name'] ?? ''));
        $tname_bn = trim((string) ($_POST['type_name_bn'] ?? ''));
        $tord     = max(1, (int) ($_POST['sort_order'] ?? 1));
        $tstatus  = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($tname === '') {
            $_SESSION['rv2s_err'] = 'Exam Type Name দিন।';
        } else {
            if ($tkey === '') { $tkey = preg_replace('/[^a-z0-9_]+/', '_', strtolower($tname)) ?: ('type_' . time()); }
            if ($tid_pk > 0) {
                $pdo->prepare("UPDATE result_v2_exam_types SET type_name=?, type_name_bn=?, sort_order=?, status=? WHERE id=? AND session_id=?")
                    ->execute([$tname, $tname_bn ?: null, $tord, $tstatus, $tid_pk, $sid]);
                $_SESSION['rv2s_msg'] = 'Exam Type আপডেট হয়েছে।';
            } else {
                $pdo->prepare(
                    "INSERT INTO result_v2_exam_types (session_id, type_key, type_name, type_name_bn, sort_order, status)
                     VALUES (?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE type_name=VALUES(type_name), type_name_bn=VALUES(type_name_bn), sort_order=VALUES(sort_order), status=VALUES(status)"
                )->execute([$sid, $tkey, $tname, $tname_bn ?: null, $tord, $tstatus]);
                $_SESSION['rv2s_msg'] = 'Exam Type যোগ করা হয়েছে।';
            }
            sec_log_activity($pdo, 'Result', 'Update', "Exam Type সংরক্ষণ: {$tname}");
        }
    }
    // 2) Exam Terms CRUD
    elseif (isset($_POST['save_term'])) {
        $id       = (int) ($_POST['term_pk'] ?? 0);
        $name     = trim((string) ($_POST['term_name'] ?? ''));
        $rank     = max(1, (int) ($_POST['rank'] ?? 1));
        $is_final = !empty($_POST['is_final_term']) ? 1 : 0;
        $is_agg   = !empty($_POST['is_aggregated_result']) ? 1 : 0;
        $web_pub  = !empty($_POST['website_result_publish']) ? 1 : 0;
        $ad_rout  = !empty($_POST['admit_card_with_routine']) ? 1 : 0;
        $status   = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';
        if ($name === '') {
            $_SESSION['rv2s_err'] = 'Term Name আবশ্যক।';
        } else {
            if ($id > 0) {
                $pdo->prepare("UPDATE exam_terms SET term_name=?, rank=?, is_final_term=?, is_aggregated_result=?, website_result_publish=?, admit_card_with_routine=?, status=? WHERE id=? AND session_id=?")
                    ->execute([$name, $rank, $is_final, $is_agg, $web_pub, $ad_rout, $status, $id, $sid]);
                $_SESSION['rv2s_msg'] = 'Exam Term আপডেট হয়েছে।';
            } else {
                $pdo->prepare("INSERT INTO exam_terms (session_id, term_name, rank, is_final_term, is_aggregated_result, website_result_publish, admit_card_with_routine, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
                    ->execute([$sid, $name, $rank, $is_final, $is_agg, $web_pub, $ad_rout, $status]);
                $_SESSION['rv2s_msg'] = 'নতুন Exam Term তৈরি হয়েছে।';
            }
            sec_log_activity($pdo, 'Result', 'Update', "Exam Term সংরক্ষণ: {$name}");
        }
    }
    elseif (isset($_POST['toggle_term_publish'])) {
        $id = (int) ($_POST['term_pk'] ?? 0);
        if ($id > 0) {
            $pdo->prepare("UPDATE exam_terms SET website_result_publish = IF(website_result_publish=1, 0, 1) WHERE id=? AND session_id=?")->execute([$id, $sid]);
            $_SESSION['rv2s_msg'] = 'Website Publish স্ট্যাটাস পরিবর্তন হয়েছে।';
        }
    }
    // 3) Components (Mark Columns) CRUD
    elseif (isset($_POST['save_component'])) {
        $cid      = (int) ($_POST['comp_id'] ?? 0);
        $ckey     = preg_replace('/[^a-z0-9_]+/', '_', strtolower(trim((string) ($_POST['comp_key'] ?? ''))));
        $len      = trim((string) ($_POST['label_en'] ?? ''));
        $lbn      = trim((string) ($_POST['label_bn'] ?? ''));
        $stype    = in_array($_POST['source_type'] ?? 'manual', ['manual', 'auto_exam_pct', 'auto_exam_exact', 'auto_exam_avg'], true) ? (string) $_POST['source_type'] : 'manual';
        $spct     = max(0.0, min(100.0, round((float) ($_POST['default_source_pct'] ?? 50), 2)));
        $ord      = max(1, (int) ($_POST['sort_order'] ?? 1));
        $cstatus  = ($_POST['status'] ?? 'Active') === 'Inactive' ? 'Inactive' : 'Active';

        if ($len === '') {
            $_SESSION['rv2s_err'] = 'Component Label (English) আবশ্যক।';
        } else {
            if ($ckey === '') {
                $ckey = trim(preg_replace('/[^a-z0-9_]+/', '_', strtolower($len)), '_');
                if ($ckey === '') { $ckey = 'comp_' . time(); }
            }
            if ($cid > 0) {
                $pdo->prepare("UPDATE result_v2_components SET label_en=?, label_bn=?, source_type=?, default_source_pct=?, sort_order=?, status=? WHERE id=? AND session_id=?")
                    ->execute([$len, $lbn ?: null, $stype, $spct, $ord, $cstatus, $cid, $sid]);
                $_SESSION['rv2s_msg'] = 'Mark Component আপডেট হয়েছে।';
            } else {
                $pdo->prepare(
                    "INSERT INTO result_v2_components (session_id, comp_key, label_en, label_bn, source_type, default_source_pct, sort_order, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE label_en=VALUES(label_en), label_bn=VALUES(label_bn), source_type=VALUES(source_type), default_source_pct=VALUES(default_source_pct), sort_order=VALUES(sort_order), status=VALUES(status)"
                )->execute([$sid, $ckey, $len, $lbn ?: null, $stype, $spct, $ord, $cstatus]);
                $_SESSION['rv2s_msg'] = 'নতুন Mark Component যোগ হয়েছে।';
            }
            sec_log_activity($pdo, 'Result', 'Update', "Mark Component সংরক্ষণ: {$len}");
        }
    }
    elseif (isset($_POST['toggle_component'])) {
        $cid = (int) ($_POST['comp_id'] ?? 0);
        if ($cid > 0) {
            $pdo->prepare("UPDATE result_v2_components SET status = IF(status='Active', 'Inactive', 'Active') WHERE id=? AND session_id=?")->execute([$cid, $sid]);
            $_SESSION['rv2s_msg'] = 'Component স্ট্যাটাস আপডেট হয়েছে।';
        }
    }
    // 4) Apply Preset (1-click multi-class)
    elseif (isset($_POST['apply_preset'])) {
        $p_term   = (int) ($_POST['preset_term_id'] ?? 0);
        $p_key    = trim((string) ($_POST['preset_key'] ?? ''));
        $p_classes = array_map('intval', (array) ($_POST['preset_class_ids'] ?? []));
        $p_sources = array_map('intval', (array) ($_POST['preset_source_term_ids'] ?? []));
        $res = rv2_apply_preset($pdo, $sid, $p_term, $p_classes, $p_key, $p_sources);
        if ($res['ok']) {
            $_SESSION['rv2s_msg'] = $res['msg'];
            sec_log_activity($pdo, 'Result', 'Create', "Result v2 Preset ({$p_key}) প্রয়োগ: {$res['msg']}");
            if ($p_classes) {
                $redir = 'index.php?page=result_v2_setup&tab=blueprint&term_id=' . $p_term . '&class_id=' . $p_classes[0];
            }
        } else {
            $_SESSION['rv2s_err'] = $res['msg'];
        }
    }
    // 5) Copy Blueprint
    elseif (isset($_POST['copy_blueprint'])) {
        $src_bp_id = (int) ($_POST['copy_from_bp_id'] ?? 0);
        $dst_term  = (int) ($_POST['term_id'] ?? 0);
        $dst_class = (int) ($_POST['class_id'] ?? 0);
        if ($src_bp_id <= 0 || $dst_term <= 0 || $dst_class <= 0) {
            $_SESSION['rv2s_err'] = 'উৎস Blueprint এবং লক্ষ্য Term ও Class নির্বাচন করুন।';
        } else {
            $sb = $pdo->prepare("SELECT * FROM result_v2_blueprints WHERE id = ? AND session_id = ? LIMIT 1");
            $sb->execute([$src_bp_id, $sid]);
            $src_bp = $sb->fetch(PDO::FETCH_ASSOC);
            if ($src_bp) {
                $pdo->prepare(
                    "INSERT INTO result_v2_blueprints (session_id, term_id, class_id, exam_type_key, blueprint_name, arabic_mode, merit_tiebreak_json, source_term_ids_json, source_calc_mode, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
                     ON DUPLICATE KEY UPDATE exam_type_key=VALUES(exam_type_key), arabic_mode=VALUES(arabic_mode), source_term_ids_json=VALUES(source_term_ids_json), status='Active'"
                )->execute([$sid, $dst_term, $dst_class, $src_bp['exam_type_key'], $src_bp['blueprint_name'] . ' (Copy)', $src_bp['arabic_mode'], null, $src_bp['source_term_ids_json'], $src_bp['source_calc_mode']]);
                $find_bp = $pdo->prepare("SELECT id FROM result_v2_blueprints WHERE session_id=? AND term_id=? AND class_id=? LIMIT 1");
                $find_bp->execute([$sid, $dst_term, $dst_class]);
                $new_bp_id = (int) $find_bp->fetchColumn();

                // Map subjects by name if copying across different classes, or direct subject_id if same class
                $src_items = $pdo->prepare("SELECT i.*, s.subject_name FROM result_v2_blueprint_items i JOIN academic_subjects s ON s.id = i.subject_id WHERE i.blueprint_id = ?");
                $src_items->execute([$src_bp_id]);
                $dst_subjs = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active'");
                $dst_subjs->execute([$dst_class]);
                $dst_by_name = [];
                foreach ($dst_subjs->fetchAll(PDO::FETCH_ASSOC) as $ds) {
                    $dst_by_name[mb_strtolower(trim($ds['subject_name']), 'UTF-8')] = (int) $ds['id'];
                }

                $pdo->prepare("DELETE FROM result_v2_blueprint_items WHERE blueprint_id = ?")->execute([$new_bp_id]);
                $ins_it = $pdo->prepare(
                    "INSERT INTO result_v2_blueprint_items (blueprint_id, subject_id, component_id, max_mark, pass_mark, source_type, source_term_ids_json, source_pct, pass_individual, fail_on_absent, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                );
                $copied = 0;
                foreach ($src_items->fetchAll(PDO::FETCH_ASSOC) as $si) {
                    $target_sid = ((int) $src_bp['class_id'] === $dst_class)
                        ? (int) $si['subject_id']
                        : ($dst_by_name[mb_strtolower(trim((string) $si['subject_name']), 'UTF-8')] ?? 0);
                    if ($target_sid <= 0) { continue; }
                    $ins_it->execute([
                        $new_bp_id, $target_sid, (int) $si['component_id'], (float) $si['max_mark'], (float) $si['pass_mark'],
                        $si['source_type'], $si['source_term_ids_json'], (float) $si['source_pct'], (int) $si['pass_individual'], (int) $si['fail_on_absent'], (int) $si['sort_order'],
                    ]);
                    $copied++;
                }
                rv2_sync_blueprint_to_legacy($pdo, $new_bp_id);
                $_SESSION['rv2s_msg'] = "Blueprint কপি ও সিঙ্ক হয়েছে ({$copied}টি আইটেম)।";
            }
        }
    }
    // 6) Save Blueprint Matrix
    elseif (isset($_POST['save_blueprint'])) {
        $bp_term     = (int) ($_POST['term_id'] ?? 0);
        $bp_class    = (int) ($_POST['class_id'] ?? 0);
        $exam_type   = trim((string) ($_POST['exam_type_key'] ?? 'term'));
        $arabic_mode = in_array($_POST['arabic_mode'] ?? 'separate', ['separate', 'merged', 'exclude'], true) ? (string) $_POST['arabic_mode'] : 'separate';
        $src_terms   = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['source_term_ids'] ?? [])))));
        $active_cids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['active_comp_ids'] ?? [])))));
        $max_post    = (array) ($_POST['max_mark'] ?? []);
        $pass_post   = (array) ($_POST['pass_mark'] ?? []);
        $spct_post   = (array) ($_POST['source_pct'] ?? []);
        $pind_post   = (array) ($_POST['pass_individual'] ?? []);
        $fabs_post   = (array) ($_POST['fail_on_absent'] ?? []);

        $tie_list = [];
        foreach ((array) ($_POST['tiebreak_subject_id'] ?? []) as $tb_sid) {
            $tb_sid = (int) $tb_sid;
            if ($tb_sid > 0) {
                $tie_list[] = ['type' => 'subject', 'subject_id' => $tb_sid];
            }
        }

        if ($bp_term <= 0 || $bp_class <= 0) {
            $_SESSION['rv2s_err'] = 'Exam Term ও Class সিলেক্ট করুন।';
        } elseif (!$active_cids) {
            $_SESSION['rv2s_err'] = 'অন্তত একটি Mark Component (Column) নির্বাচন করুন।';
        } else {
            $tname_st = $pdo->prepare("SELECT term_name FROM exam_terms WHERE id=?"); $tname_st->execute([$bp_term]);
            $cname_st = $pdo->prepare("SELECT class_name FROM academic_classes WHERE id=?"); $cname_st->execute([$bp_class]);
            $bp_name  = ($tname_st->fetchColumn() ?: 'Term') . ' - ' . ($cname_st->fetchColumn() ?: 'Class');

            $pdo->prepare(
                "INSERT INTO result_v2_blueprints (session_id, term_id, class_id, exam_type_key, blueprint_name, arabic_mode, merit_tiebreak_json, source_term_ids_json, source_calc_mode, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pct', 'Active')
                 ON DUPLICATE KEY UPDATE
                    exam_type_key = VALUES(exam_type_key),
                    blueprint_name = VALUES(blueprint_name),
                    arabic_mode = VALUES(arabic_mode),
                    merit_tiebreak_json = VALUES(merit_tiebreak_json),
                    source_term_ids_json = VALUES(source_term_ids_json),
                    status = 'Active'"
            )->execute([
                $sid, $bp_term, $bp_class, $exam_type, $bp_name, $arabic_mode,
                $tie_list ? json_encode($tie_list) : null,
                json_encode($src_terms),
            ]);
            $find_bp = $pdo->prepare("SELECT id FROM result_v2_blueprints WHERE session_id=? AND term_id=? AND class_id=? LIMIT 1");
            $find_bp->execute([$sid, $bp_term, $bp_class]);
            $bp_id = (int) $find_bp->fetchColumn();

            $comps_map = [];
            foreach (rv2_get_components($pdo, $sid, false) as $c) {
                $comps_map[(int) $c['id']] = $c;
            }

            $pdo->prepare("DELETE FROM result_v2_blueprint_items WHERE blueprint_id = ?")->execute([$bp_id]);
            $ins_it = $pdo->prepare(
                "INSERT INTO result_v2_blueprint_items (blueprint_id, subject_id, component_id, max_mark, pass_mark, source_type, source_term_ids_json, source_pct, pass_individual, fail_on_absent, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $src_json = json_encode($src_terms);
            $saved_cnt = 0;
            foreach ($max_post as $subj_id => $comp_vals) {
                $subj_id = (int) $subj_id;
                if ($subj_id <= 0 || !is_array($comp_vals)) { continue; }
                $ord = 1;
                foreach ($active_cids as $cid) {
                    if (!isset($comps_map[$cid])) { continue; }
                    $mm = round(max(0.0, (float) ($comp_vals[$cid] ?? 0)), 2);
                    if ($mm <= 0) { continue; }
                    $pm = round(max(0.0, min($mm, (float) ($pass_post[$subj_id][$cid] ?? 0))), 2);
                    $stype = (string) ($comps_map[$cid]['source_type'] ?? 'manual');
                    $spct  = isset($spct_post[$subj_id][$cid]) ? (float) $spct_post[$subj_id][$cid] : (float) ($comps_map[$cid]['default_source_pct'] ?? 50);
                    $p_ind = !empty($pind_post[$subj_id][$cid]) ? 1 : 0;
                    $f_abs = isset($fabs_post[$subj_id]) ? (!empty($fabs_post[$subj_id]) ? 1 : 0) : 1;

                    $ins_it->execute([$bp_id, $subj_id, $cid, $mm, $pm, $stype, $src_json, $spct, $p_ind, $f_abs, $ord++]);
                    $saved_cnt++;
                }
            }

            $sync_res = rv2_sync_blueprint_to_legacy($pdo, $bp_id);
            sec_log_activity($pdo, 'Result', 'Update', "Blueprint সেভ: {$bp_name} ({$saved_cnt} items)");
            $_SESSION['rv2s_msg'] = "Blueprint সফলভাবে সংরক্ষণ ও সিঙ্ক হয়েছে ({$sync_res['synced']}টি কম্পোনেন্ট অ্যাসাইন)।";
        }
    }
    // 7) Grade Points (Seed BD / Add / Delete)
    elseif (isset($_POST['seed_bd_grades'])) {
        $pdo->prepare("DELETE FROM exam_grade_points WHERE session_id = ?")->execute([$sid]);
        $cnt = rv2_seed_bd_grades($pdo, $sid);
        $_SESSION['rv2s_msg'] = "{$cnt}টি বাংলাদেশ স্ট্যান্ডার্ড Grade Point (A+ থেকে F) লোড হয়েছে।";
    }
    elseif (isset($_POST['save_grade_band'])) {
        $gl   = trim((string) ($_POST['grade_letter'] ?? ''));
        $gpa  = (float) ($_POST['gpa'] ?? 0);
        $from = (float) ($_POST['mark_from'] ?? 0);
        $to   = (float) ($_POST['mark_to'] ?? 0);
        $rem  = trim((string) ($_POST['remarks'] ?? ''));
        if ($gl === '') {
            $_SESSION['rv2s_err'] = 'Grade Letter দিন।';
        } else {
            $pdo->prepare("INSERT INTO exam_grade_points (session_id, grade_letter, gpa, mark_from, mark_to, remarks) VALUES (?, ?, ?, ?, ?, ?)")
                ->execute([$sid, $gl, $gpa, $from, $to, $rem]);
            $_SESSION['rv2s_msg'] = "Grade '{$gl}' যোগ হয়েছে।";
        }
    }
    elseif (isset($_POST['delete_grade_band'])) {
        $gid = (int) ($_POST['grade_id'] ?? 0);
        if ($gid > 0) {
            $pdo->prepare("DELETE FROM exam_grade_points WHERE id = ? AND session_id = ?")->execute([$gid, $sid]);
            $_SESSION['rv2s_msg'] = 'Grade Point ডিলিট করা হয়েছে।';
        }
    }

    header('Location: ' . $redir);
    exit();
}

// ---------------------------------------------------------------
// Load data for rendering
// ---------------------------------------------------------------
$exam_types = $sid > 0 ? rv2_get_exam_types($pdo, $sid, false) : [];
$components = $sid > 0 ? rv2_get_components($pdo, $sid, false) : [];
$active_components = array_values(array_filter($components, static fn($c) => ($c['status'] ?? '') === 'Active'));

$terms = [];
if ($sid > 0) {
    $st = $pdo->prepare("SELECT * FROM exam_terms WHERE session_id = ? ORDER BY rank ASC, id ASC");
    $st->execute([$sid]);
    $terms = $st->fetchAll(PDO::FETCH_ASSOC);
}
$classes = $pdo->query("SELECT id, class_name, has_group FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$grades  = [];
if ($sid > 0) {
    $st = $pdo->prepare("SELECT * FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
    $st->execute([$sid]);
    $grades = $st->fetchAll(PDO::FETCH_ASSOC);
}
$all_bps = [];
if ($sid > 0) {
    $st = $pdo->prepare(
        "SELECT b.id, b.term_id, b.class_id, t.term_name, c.class_name
         FROM result_v2_blueprints b
         JOIN exam_terms t ON t.id = b.term_id
         JOIN academic_classes c ON c.id = b.class_id
         WHERE b.session_id = ? ORDER BY t.rank ASC, c.rank ASC"
    );
    $st->execute([$sid]);
    $all_bps = $st->fetchAll(PDO::FETCH_ASSOC);
}

// Blueprint Designer data
$bp_row = null;
$bp_items_map = []; // [subject_id][component_id] = item row
$bp_active_cids = [];
$bp_subjects = [];
$bp_tiebreaks = [];
$bp_src_terms = [];
if ($tab === 'blueprint' && $sid > 0 && $sel_term_id > 0 && $sel_class_id > 0) {
    $bst = $pdo->prepare("SELECT * FROM result_v2_blueprints WHERE session_id = ? AND term_id = ? AND class_id = ? LIMIT 1");
    $bst->execute([$sid, $sel_term_id, $sel_class_id]);
    $bp_row = $bst->fetch(PDO::FETCH_ASSOC) ?: null;

    $sst = $pdo->prepare("SELECT id, subject_name, subject_type, result_block FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
    $sst->execute([$sel_class_id]);
    $bp_subjects = $sst->fetchAll(PDO::FETCH_ASSOC);

    if ($bp_row) {
        $ist = $pdo->prepare("SELECT * FROM result_v2_blueprint_items WHERE blueprint_id = ?");
        $ist->execute([(int) $bp_row['id']]);
        foreach ($ist->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $bp_items_map[(int) $it['subject_id']][(int) $it['component_id']] = $it;
            if ((float) $it['max_mark'] > 0) {
                $bp_active_cids[(int) $it['component_id']] = true;
            }
        }
        $bp_src_terms = json_decode((string) ($bp_row['source_term_ids_json'] ?? '[]'), true) ?: [];
        $tb_dec = json_decode((string) ($bp_row['merit_tiebreak_json'] ?? '[]'), true) ?: [];
        foreach ($tb_dec as $tb) {
            if (!empty($tb['subject_id'])) { $bp_tiebreaks[] = (int) $tb['subject_id']; }
        }
    } else {
        // Fallback: load from legacy exam_assign_subjects if blueprint doesn't exist yet
        $eas = $pdo->prepare("SELECT * FROM exam_assign_subjects WHERE term_id = ? AND class_id = ? AND status = 'Active'");
        $eas->execute([$sel_term_id, $sel_class_id]);
        $comp_by_part = [];
        foreach ($components as $c) {
            if (!empty($c['linked_part_id'])) { $comp_by_part[(int) $c['linked_part_id']] = (int) $c['id']; }
        }
        foreach ($eas->fetchAll(PDO::FETCH_ASSOC) as $er) {
            $cid = $comp_by_part[(int) $er['part_id']] ?? 0;
            if ($cid > 0) {
                $bp_items_map[(int) $er['subject_id']][$cid] = [
                    'max_mark' => $er['full_mark_exam'],
                    'pass_mark' => $er['pass_mark_exam'],
                    'pass_individual' => $er['pass_individual'],
                    'fail_on_absent' => $er['fail_on_absent'],
                    'source_pct' => 50,
                ];
                $bp_active_cids[$cid] = true;
            }
        }
        if (!$bp_active_cids && $active_components) {
            // Default checked columns for fresh blueprint: Exam Mark, Written, Oral, Formative
            foreach ($active_components as $ac) {
                if (in_array($ac['comp_key'], ['monthly_carry', 'formative', 'exam_mark'], true)) {
                    $bp_active_cids[(int) $ac['id']] = true;
                }
            }
        }
        // Load tiebreakers from result_merit_tiebreakers if set
        $tbq = $pdo->prepare("SELECT subject_id FROM result_merit_tiebreakers WHERE session_id = ? AND class_id = ? AND criterion_type = 'subject' AND status = 'Active' ORDER BY priority_order ASC");
        $tbq->execute([$sid, $sel_class_id]);
        $bp_tiebreaks = array_map('intval', $tbq->fetchAll(PDO::FETCH_COLUMN));
    }
}
?>
<?php rv2_render_top_nav('result_v2_setup', $sname); ?>
<div class="card-custom mb-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-sliders me-2 text-primary"></i>Exam &amp; Mark Setup Hub</h5>
            <div class="text-muted small">Active Session: <strong><?php echo rv2s($sname); ?></strong> · প্রিসেট বা কাস্টম কলাম সেটআপ করুন</div>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=result_v2_marks_entry" class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-pen-to-square me-1"></i>Marks Entry</a>
        </div>
    </div>

    <?php if ($msg): ?><div class="alert alert-success py-2"><?php echo rv2s($msg); ?></div><?php endif; ?>
    <?php if ($err): ?><div class="alert alert-danger py-2"><?php echo rv2s($err); ?></div><?php endif; ?>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'blueprint' ? 'active fw-bold' : ''; ?>" href="index.php?page=result_v2_setup&tab=blueprint">
                <i class="fa-solid fa-table-cells me-1"></i>1. Blueprint Designer (Marks &amp; Presets)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'terms' ? 'active fw-bold' : ''; ?>" href="index.php?page=result_v2_setup&tab=terms">
                <i class="fa-solid fa-calendar-check me-1"></i>2. Exam Types &amp; Terms
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'components' ? 'active fw-bold' : ''; ?>" href="index.php?page=result_v2_setup&tab=components">
                <i class="fa-solid fa-puzzle-piece me-1"></i>3. Mark Columns (Components)
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'grades' ? 'active fw-bold' : ''; ?>" href="index.php?page=result_v2_setup&tab=grades">
                <i class="fa-solid fa-graduation-cap me-1"></i>4. Grade Points
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?php echo $tab === 'teachers' ? 'active fw-bold' : ''; ?>" href="index.php?page=result_v2_setup&tab=teachers">
                <i class="fa-solid fa-chalkboard-user me-1"></i>5. Teachers &amp; Working Days
            </a>
        </li>
    </ul>

    <?php if ($tab === 'blueprint'): ?>
        <!-- Quick 1-Click Preset Launcher -->
        <div class="border rounded-3 p-3 mb-4 bg-light">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <h6 class="fw-bold text-primary mb-0"><i class="fa-solid fa-wand-magic-sparkles me-1"></i>1-Click Exam Preset (দ্রুত একাধিক ক্লাসে প্রয়োগ)</h6>
                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#presetBox">Toggle Preset Panel</button>
            </div>
            <div class="collapse <?php echo (!$sel_term_id || !$sel_class_id) ? 'show' : ''; ?>" id="presetBox">
                <form method="POST" action="index.php?page=result_v2_setup&tab=blueprint" class="row g-3 mt-1">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="tab" value="blueprint">
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Target Exam Term <span class="text-danger">*</span></label>
                        <select name="preset_term_id" class="form-select form-select-sm" required>
                            <option value="">-- Select Term --</option>
                            <?php foreach ($terms as $t): ?>
                                <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term_id === (int) $t['id'] ? 'selected' : ''; ?>><?php echo rv2s($t['term_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" style="font-size:11px;">যে পরীক্ষার মার্ক কাঠামো সেট করবেন (যেমন: Annual Exam 2026)</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold">Preset Template <span class="text-danger">*</span></label>
                        <select name="preset_key" class="form-select form-select-sm" required>
                            <option value="annual_2026_junior">Annual 2026 Junior (Play/Nursery/KG — 50: Monthly 50% [5] + Formative [5] + Exam [40])</option>
                            <option value="annual_2026_primary">Annual 2026 Primary (Class 1-5 — Core 100 [10+10+80] / Minor 50 [5+5+40] + Arabic Separate)</option>
                            <option value="monthly_full_components">Monthly Multi-Component (Written 30 + Oral 10 + Formative 5 + Physical 5 = 50)</option>
                            <option value="standard_board">Board Pattern (Written 70 + MCQ 30 = 100)</option>
                            <option value="simple_single">Simple Single Mark (Exam Mark 100)</option>
                        </select>
                        <div class="form-text" style="font-size:11px;">প্রতিষ্ঠানের ধরন অনুযায়ী রেডিমেড টেম্পলেট বেছে নিন</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-bold">Source Exam (for Auto Monthly %)</label>
                        <div class="border rounded bg-white p-2" style="max-height:92px;overflow:auto;">
                            <?php foreach ($terms as $t): ?>
                                <label class="d-block small mb-1">
                                    <input type="checkbox" name="preset_source_term_ids[]" value="<?php echo (int) $t['id']; ?>">
                                    <?php echo rv2s($t['term_name']); ?>
                                </label>
                            <?php endforeach; ?>
                            <?php if (!$terms): ?><span class="text-muted small">আগে Exam Term তৈরি করুন</span><?php endif; ?>
                        </div>
                        <div class="form-text" style="font-size:11px;">মাসিক পরীক্ষার ৫০% অটো আনতে চাইলে সোর্স টার্মে টিক দিন</div>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" name="apply_preset" class="btn btn-primary btn-sm w-100 fw-bold"><i class="fa-solid fa-bolt me-1"></i>Apply Preset</button>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold mb-1">Select Classes <span class="text-danger">*</span></label>
                        <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($classes as $c): ?>
                                <label class="small form-check-label">
                                    <input type="checkbox" class="form-check-input me-1" name="preset_class_ids[]" value="<?php echo (int) $c['id']; ?>">
                                    <?php echo rv2s($c['class_name']); ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Blueprint Selector -->
        <form method="GET" action="index.php" class="row g-2 align-items-end mb-4">
            <input type="hidden" name="page" value="result_v2_setup">
            <input type="hidden" name="tab" value="blueprint">
            <div class="col-md-4">
                <label class="form-label small fw-bold">Exam Term <span class="text-danger">*</span></label>
                <select name="term_id" class="form-select" required>
                    <option value="">-- Select Exam Term --</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $sel_term_id === (int) $t['id'] ? 'selected' : ''; ?>><?php echo rv2s($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-bold">Class <span class="text-danger">*</span></label>
                <select name="class_id" class="form-select" required>
                    <option value="">-- Select Class --</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $sel_class_id === (int) $c['id'] ? 'selected' : ''; ?>><?php echo rv2s($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-primary w-100 fw-bold"><i class="fa-solid fa-magnifying-glass me-1"></i>Load Matrix</button>
            </div>
        </form>

        <?php if ($sel_term_id > 0 && $sel_class_id > 0): ?>
            <?php if ($all_bps): ?>
                <form method="POST" action="index.php?page=result_v2_setup&tab=blueprint" class="d-flex flex-wrap align-items-center gap-2 mb-3 p-2 border rounded bg-light">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="tab" value="blueprint">
                    <input type="hidden" name="term_id" value="<?php echo $sel_term_id; ?>">
                    <input type="hidden" name="class_id" value="<?php echo $sel_class_id; ?>">
                    <span class="small fw-bold text-muted"><i class="fa-regular fa-copy me-1"></i>Copy marks from existing Blueprint:</span>
                    <select name="copy_from_bp_id" class="form-select form-select-sm" style="width:auto;min-width:240px;">
                        <option value="">-- Choose Blueprint --</option>
                        <?php foreach ($all_bps as $abp): ?>
                            <option value="<?php echo (int) $abp['id']; ?>"><?php echo rv2s($abp['term_name'] . ' — ' . $abp['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" name="copy_blueprint" class="btn btn-sm btn-outline-secondary">Copy &amp; Sync</button>
                </form>
            <?php endif; ?>

            <?php if (!$bp_subjects): ?>
                <div class="alert alert-warning">এই ক্লাসে কোনো Active Subject নেই। আগে Academic &gt; Subjects থেকে Subject যোগ করুন।</div>
            <?php else: ?>
                <form method="POST" action="index.php?page=result_v2_setup&tab=blueprint" id="bpForm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="tab" value="blueprint">
                    <input type="hidden" name="term_id" value="<?php echo $sel_term_id; ?>">
                    <input type="hidden" name="class_id" value="<?php echo $sel_class_id; ?>">

                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Exam Type</label>
                            <select name="exam_type_key" class="form-select form-select-sm">
                                <?php $cur_et = $bp_row['exam_type_key'] ?? 'term'; foreach ($exam_types as $et): if ($et['status'] !== 'Active') continue; ?>
                                    <option value="<?php echo rv2s($et['type_key']); ?>" <?php echo $cur_et === $et['type_key'] ? 'selected' : ''; ?>>
                                        <?php echo rv2s($et['type_name'] . ($et['type_name_bn'] ? ' (' . $et['type_name_bn'] . ')' : '')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold">Arabic Result Mode</label>
                            <?php $cur_am = $bp_row['arabic_mode'] ?? 'separate'; ?>
                            <select name="arabic_mode" class="form-select form-select-sm">
                                <option value="separate" <?php echo $cur_am === 'separate' ? 'selected' : ''; ?>>Separate Block (আরবি আলাদা)</option>
                                <option value="merged" <?php echo $cur_am === 'merged' ? 'selected' : ''; ?>>Merged (মূল রেজাল্টের সাথে একসাথে)</option>
                                <option value="exclude" <?php echo $cur_am === 'exclude' ? 'selected' : ''; ?>>Exclude (আরবি ছাড়া)</option>
                            </select>
                            <div class="form-text" style="font-size:11px;">নুরানি/নাজেরা/হিফজ আলাদা GPA রাখতে Separate বেছে নিন</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Auto-Pull Source Exam(s) <span class="text-muted fw-normal">(যেমন Monthly পরীক্ষা থেকে ৫০% অটো নিতে)</span></label>
                            <div class="d-flex flex-wrap gap-3 border rounded p-2 bg-light">
                                <?php foreach ($terms as $t): if ((int) $t['id'] === $sel_term_id) continue; ?>
                                    <label class="small">
                                        <input type="checkbox" name="source_term_ids[]" value="<?php echo (int) $t['id']; ?>" <?php echo in_array((int) $t['id'], $bp_src_terms, true) ? 'checked' : ''; ?>>
                                        <?php echo rv2s($t['term_name']); ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Component Column Picker -->
                    <div class="border rounded p-3 mb-3 bg-light">
                        <div class="small fw-bold mb-2"><i class="fa-solid fa-columns me-1"></i>Select Mark Columns for This Exam (কী কী কলাম থাকবে):</div>
                        <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($active_components as $ac):
                                $cid = (int) $ac['id'];
                                $checked = !empty($bp_active_cids[$cid]);
                            ?>
                                <label class="small border rounded px-2 py-1 bg-white">
                                    <input type="checkbox" class="bp-comp-toggle me-1" name="active_comp_ids[]" value="<?php echo $cid; ?>" data-cid="<?php echo $cid; ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                    <strong><?php echo rv2s($ac['label_en']); ?></strong>
                                    <?php if ($ac['source_type'] !== 'manual'): ?>
                                        <span class="badge bg-info text-dark ms-1">Auto</span>
                                    <?php endif; ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Merit Tie-Breaker Priority -->
                    <div class="border rounded p-3 mb-3">
                        <div class="small fw-bold mb-2"><i class="fa-solid fa-ranking-star me-1 text-primary"></i>Class Merit Tie-Breaker Order (GPA ও Total সমান হলে কোন সাবজেক্টের মার্ক আগে দেখবে):</div>
                        <div class="row g-2">
                            <?php for ($p = 0; $p < 4; $p++): $cur_tb = $bp_tiebreaks[$p] ?? 0; ?>
                                <div class="col-md-3">
                                    <select name="tiebreak_subject_id[]" class="form-select form-select-sm">
                                        <option value="0">-- Priority #<?php echo $p + 1; ?> (Optional) --</option>
                                        <?php foreach ($bp_subjects as $sub): ?>
                                            <option value="<?php echo (int) $sub['id']; ?>" <?php echo $cur_tb === (int) $sub['id'] ? 'selected' : ''; ?>><?php echo rv2s($sub['subject_name']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endfor; ?>
                        </div>
                    </div>

                    <!-- Subject Matrix -->
                    <div class="table-responsive mb-3">
                        <table class="table table-bordered align-middle mb-0" id="bpMatrix">
                            <thead class="table-light">
                                <tr>
                                    <th>Subject</th>
                                    <?php foreach ($active_components as $ac):
                                        $cid = (int) $ac['id'];
                                        $vis = !empty($bp_active_cids[$cid]);
                                    ?>
                                        <th class="text-center bp-col bp-col-<?php echo $cid; ?>" style="<?php echo $vis ? '' : 'display:none;'; ?>min-width:130px;">
                                            <?php echo rv2s($ac['label_en']); ?>
                                            <?php if ($ac['source_type'] !== 'manual'): ?>
                                                <div class="small text-info fw-normal"><?php echo rv2s($ac['source_type']); ?> (<?php echo rv2s_num($ac['default_source_pct']); ?>%)</div>
                                            <?php else: ?>
                                                <div class="small text-muted fw-normal">Max / Pass</div>
                                            <?php endif; ?>
                                        </th>
                                    <?php endforeach; ?>
                                    <th class="text-center" style="width:90px;">Total</th>
                                    <th class="text-center" style="width:90px;">Fail Absent?</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bp_subjects as $sub):
                                    $sub_id = (int) $sub['id'];
                                    $row_fabs = 1;
                                    foreach (($bp_items_map[$sub_id] ?? []) as $it0) { $row_fabs = (int) ($it0['fail_on_absent'] ?? 1); break; }
                                ?>
                                    <tr data-sid="<?php echo $sub_id; ?>">
                                        <td>
                                            <span class="fw-bold"><?php echo rv2s($sub['subject_name']); ?></span>
                                            <?php if (($sub['result_block'] ?? 'main') === 'arabic'): ?><span class="badge bg-success ms-1">Arabic Block</span><?php endif; ?>
                                            <?php if (($sub['subject_type'] ?? '') === 'Optional'): ?><span class="badge bg-secondary ms-1">Optional</span><?php endif; ?>
                                        </td>
                                        <?php $row_tot = 0.0; foreach ($active_components as $ac):
                                            $cid = (int) $ac['id'];
                                            $vis = !empty($bp_active_cids[$cid]);
                                            $it  = $bp_items_map[$sub_id][$cid] ?? null;
                                            $mm  = $it ? (float) $it['max_mark'] : 0.0;
                                            $pm  = $it ? (float) $it['pass_mark'] : 0.0;
                                            $sp  = $it ? (float) $it['source_pct'] : (float) $ac['default_source_pct'];
                                            $pi  = $it ? (int) $it['pass_individual'] : 0;
                                            if ($vis) { $row_tot += $mm; }
                                        ?>
                                            <td class="bp-col bp-col-<?php echo $cid; ?>" style="<?php echo $vis ? '' : 'display:none;'; ?>">
                                                <div class="input-group input-group-sm mb-1">
                                                    <span class="input-group-text">Max</span>
                                                    <input type="number" step="0.01" min="0" class="form-control text-end bp-max-input" data-cid="<?php echo $cid; ?>"
                                                           name="max_mark[<?php echo $sub_id; ?>][<?php echo $cid; ?>]" value="<?php echo $mm > 0 ? rv2s_num($mm) : '0'; ?>">
                                                </div>
                                                <?php if ($ac['source_type'] === 'auto_exam_pct'): ?>
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text">%</span>
                                                        <input type="number" step="0.01" min="1" max="100" class="form-control text-end"
                                                               name="source_pct[<?php echo $sub_id; ?>][<?php echo $cid; ?>]" value="<?php echo rv2s_num($sp); ?>">
                                                    </div>
                                                <?php else: ?>
                                                    <div class="d-flex align-items-center gap-1">
                                                        <input type="number" step="0.01" min="0" class="form-control form-control-sm text-end" placeholder="Pass" title="Pass Mark"
                                                               name="pass_mark[<?php echo $sub_id; ?>][<?php echo $cid; ?>]" value="<?php echo $pm > 0 ? rv2s_num($pm) : '0'; ?>">
                                                        <label class="small text-nowrap" title="Pass Individual?">
                                                            <input type="checkbox" name="pass_individual[<?php echo $sub_id; ?>][<?php echo $cid; ?>]" value="1" <?php echo $pi ? 'checked' : ''; ?>> Ind
                                                        </label>
                                                    </div>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                        <td class="text-center fw-bold text-primary bp-row-total"><?php echo rv2s_num($row_tot); ?></td>
                                        <td class="text-center">
                                            <input type="checkbox" name="fail_on_absent[<?php echo $sub_id; ?>]" value="1" <?php echo $row_fabs ? 'checked' : ''; ?>>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end gap-2">
                        <button type="submit" name="save_blueprint" class="btn btn-primary px-4 fw-bold"><i class="fa-solid fa-save me-1"></i>Save &amp; Sync Blueprint</button>
                    </div>
                </form>

                <script>
                (function() {
                    function recalcRows() {
                        document.querySelectorAll('#bpMatrix tbody tr').forEach(function(tr) {
                            var tot = 0;
                            tr.querySelectorAll('.bp-max-input').forEach(function(inp) {
                                var td = inp.closest('td');
                                if (td && td.style.display !== 'none') {
                                    tot += parseFloat(inp.value || '0') || 0;
                                }
                            });
                            var cell = tr.querySelector('.bp-row-total');
                            if (cell) cell.textContent = (Math.round(tot * 100) / 100);
                        });
                    }
                    document.querySelectorAll('.bp-comp-toggle').forEach(function(cb) {
                        cb.addEventListener('change', function() {
                            var cid = this.getAttribute('data-cid');
                            document.querySelectorAll('.bp-col-' + cid).forEach(function(el) {
                                el.style.display = cb.checked ? '' : 'none';
                            });
                            recalcRows();
                        });
                    });
                    document.querySelectorAll('.bp-max-input').forEach(function(inp) {
                        inp.addEventListener('input', recalcRows);
                    });
                })();
                </script>
            <?php endif; ?>
        <?php endif; ?>

    <?php elseif ($tab === 'terms'): ?>
        <div class="row g-4">
            <div class="col-md-5">
                <div class="border rounded p-3 mb-3">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-tags me-1 text-primary"></i>Exam Types (পরীক্ষার ধরন)</h6>
                    <form method="POST" action="index.php?page=result_v2_setup&tab=terms" class="row g-2 mb-3">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="tab" value="terms">
                        <div class="col-md-5"><input type="text" name="type_name" class="form-control form-control-sm" placeholder="Type Name (e.g. Monthly)" required></div>
                        <div class="col-md-4"><input type="text" name="type_name_bn" class="form-control form-control-sm" placeholder="বাংলা নাম"></div>
                        <div class="col-md-3"><button type="submit" name="save_exam_type" class="btn btn-sm btn-primary w-100">Add Type</button></div>
                    </form>
                    <table class="table table-sm table-bordered mb-0">
                        <thead class="table-light"><tr><th>Key</th><th>Name</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($exam_types as $et): ?>
                                <tr>
                                    <td class="small text-muted"><?php echo rv2s($et['type_key']); ?></td>
                                    <td><?php echo rv2s($et['type_name'] . ($et['type_name_bn'] ? ' (' . $et['type_name_bn'] . ')' : '')); ?></td>
                                    <td><span class="badge <?php echo $et['status'] === 'Active' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo rv2s($et['status']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="col-md-7">
                <div class="border rounded p-3">
                    <h6 class="fw-bold mb-3"><i class="fa-solid fa-calendar-days me-1 text-primary"></i>Exam Terms &amp; Website Publish</h6>
                    <form method="POST" action="index.php?page=result_v2_setup&tab=terms" class="row g-2 mb-3 align-items-end">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="tab" value="terms">
                        <div class="col-md-4"><label class="form-label small mb-1">Term Name *</label><input type="text" name="term_name" class="form-control form-control-sm" placeholder="e.g. Annual Exam 2026" required></div>
                        <div class="col-md-2"><label class="form-label small mb-1">Rank</label><input type="number" name="rank" min="1" value="<?php echo count($terms) + 1; ?>" class="form-control form-control-sm"></div>
                        <div class="col-md-4">
                            <label class="small d-block"><input type="checkbox" name="is_final_term" value="1"> Final Term</label>
                            <label class="small d-block"><input type="checkbox" name="website_result_publish" value="1" checked> Publish on Website</label>
                        </div>
                        <div class="col-md-2"><button type="submit" name="save_term" class="btn btn-sm btn-success w-100 fw-bold">Add Term</button></div>
                    </form>
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light"><tr><th>Rank</th><th>Term Name</th><th>Final</th><th>Website Publish</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($terms as $t): ?>
                                <tr>
                                    <td><?php echo (int) $t['rank']; ?></td>
                                    <td class="fw-bold"><?php echo rv2s($t['term_name']); ?></td>
                                    <td><?php echo !empty($t['is_final_term']) ? '<span class="badge bg-info text-dark">Yes</span>' : 'No'; ?></td>
                                    <td>
                                        <form method="POST" action="index.php?page=result_v2_setup&tab=terms" class="d-inline">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="tab" value="terms">
                                            <input type="hidden" name="term_pk" value="<?php echo (int) $t['id']; ?>">
                                            <button type="submit" name="toggle_term_publish" class="btn btn-sm <?php echo !empty($t['website_result_publish']) ? 'btn-success' : 'btn-outline-secondary'; ?>">
                                                <?php echo !empty($t['website_result_publish']) ? 'Published' : 'Hidden'; ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td><span class="badge <?php echo $t['status'] === 'Active' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo rv2s($t['status']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php elseif ($tab === 'components'): ?>
        <div class="border rounded p-3 mb-3 bg-light">
            <h6 class="fw-bold mb-2"><i class="fa-solid fa-plus-circle me-1 text-primary"></i>Add Custom Mark Column (যেমন: Written, Oral, Formative, Physical, Monthly Auto)</h6>
            <form method="POST" action="index.php?page=result_v2_setup&tab=components" class="row g-2 align-items-end">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="tab" value="components">
                <div class="col-md-3">
                    <label class="form-label small mb-1">Column Name (EN) *</label>
                    <input type="text" name="label_en" class="form-control form-control-sm" placeholder="e.g. Physical Activity" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Bangla Label</label>
                    <input type="text" name="label_bn" class="form-control form-control-sm" placeholder="e.g. শারীরিক কার্যক্রম">
                </div>
                <div class="col-md-3">
                    <label class="form-label small mb-1">Source Mode</label>
                    <select name="source_type" class="form-select form-select-sm">
                        <option value="manual">Manual Input (শিক্ষক ইনপুট দেবেন)</option>
                        <option value="auto_exam_pct">Auto Pull % from Source Exam</option>
                        <option value="auto_exam_exact">Auto Pull Exact from Source Exam</option>
                        <option value="auto_exam_avg">Auto Pull Average from Source Exams</option>
                    </select>
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-1">Auto %</label>
                    <input type="number" step="0.01" name="default_source_pct" value="50" class="form-control form-control-sm">
                </div>
                <div class="col-md-1">
                    <label class="form-label small mb-1">Order</label>
                    <input type="number" name="sort_order" value="<?php echo count($components) + 1; ?>" class="form-control form-control-sm">
                </div>
                <div class="col-md-1">
                    <button type="submit" name="save_component" class="btn btn-sm btn-primary w-100 fw-bold">Add</button>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0">
                <thead class="table-light"><tr><th>Order</th><th>Key</th><th>Label (EN)</th><th>Label (BN)</th><th>Source Type</th><th>Default %</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($components as $c): ?>
                        <tr>
                            <td><?php echo (int) $c['sort_order']; ?></td>
                            <td class="small text-muted"><code><?php echo rv2s($c['comp_key']); ?></code></td>
                            <td class="fw-bold"><?php echo rv2s($c['label_en']); ?></td>
                            <td><?php echo rv2s($c['label_bn']); ?></td>
                            <td><span class="badge <?php echo $c['source_type'] === 'manual' ? 'bg-light text-dark border' : 'bg-info text-dark'; ?>"><?php echo rv2s($c['source_type']); ?></span></td>
                            <td><?php echo rv2s_num($c['default_source_pct']); ?>%</td>
                            <td><span class="badge <?php echo $c['status'] === 'Active' ? 'bg-success' : 'bg-secondary'; ?>"><?php echo rv2s($c['status']); ?></span></td>
                            <td>
                                <form method="POST" action="index.php?page=result_v2_setup&tab=components" class="d-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="tab" value="components">
                                    <input type="hidden" name="comp_id" value="<?php echo (int) $c['id']; ?>">
                                    <button type="submit" name="toggle_component" class="btn btn-sm btn-outline-secondary">Toggle</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

    <?php elseif ($tab === 'grades'): ?>
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold mb-0">Grade Points Scale (<?php echo rv2s($sname); ?>)</h6>
            <form method="POST" action="index.php?page=result_v2_setup&tab=grades">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="tab" value="grades">
                <button type="submit" name="seed_bd_grades" class="btn btn-sm btn-warning fw-bold" onclick="return confirm('বিদ্যমান গ্রেডগুলো BD স্ট্যান্ডার্ড (A+..F) দিয়ে রিপ্লেস করবেন?')">
                    <i class="fa-solid fa-wand-magic-sparkles me-1"></i>Load BD Standard Grading (A+ to F)
                </button>
            </form>
        </div>

        <form method="POST" action="index.php?page=result_v2_setup&tab=grades" class="row g-2 mb-3 align-items-end">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="tab" value="grades">
            <div class="col-md-2"><label class="form-label small mb-1">Grade Letter *</label><input type="text" name="grade_letter" class="form-control form-control-sm" placeholder="A+" required></div>
            <div class="col-md-2"><label class="form-label small mb-1">GPA *</label><input type="number" step="0.01" name="gpa" class="form-control form-control-sm" placeholder="5.00" required></div>
            <div class="col-md-2"><label class="form-label small mb-1">Mark From (%)</label><input type="number" step="0.01" name="mark_from" class="form-control form-control-sm" placeholder="80" required></div>
            <div class="col-md-2"><label class="form-label small mb-1">Mark To (%)</label><input type="number" step="0.01" name="mark_to" class="form-control form-control-sm" placeholder="100" required></div>
            <div class="col-md-2"><label class="form-label small mb-1">Remarks</label><input type="text" name="remarks" class="form-control form-control-sm" placeholder="Outstanding"></div>
            <div class="col-md-2"><button type="submit" name="save_grade_band" class="btn btn-sm btn-primary w-100 fw-bold">Add Grade</button></div>
        </form>

        <table class="table table-sm table-bordered align-middle mb-0">
            <thead class="table-light"><tr><th>Grade Letter</th><th>GPA</th><th>From (%)</th><th>To (%)</th><th>Remarks</th><th class="text-end">Action</th></tr></thead>
            <tbody>
                <?php foreach ($grades as $g): ?>
                    <tr>
                        <td class="fw-bold"><?php echo rv2s($g['grade_letter']); ?></td>
                        <td><?php echo number_format((float) $g['gpa'], 2); ?></td>
                        <td><?php echo rv2s_num($g['mark_from']); ?></td>
                        <td><?php echo rv2s_num($g['mark_to']); ?></td>
                        <td><?php echo rv2s($g['remarks']); ?></td>
                        <td class="text-end">
                            <form method="POST" action="index.php?page=result_v2_setup&tab=grades" class="d-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="tab" value="grades">
                                <input type="hidden" name="grade_id" value="<?php echo (int) $g['id']; ?>">
                                <button type="submit" name="delete_grade_band" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

    <?php elseif ($tab === 'teachers'): ?>
        <div class="row g-3">
            <div class="col-md-6">
                <div class="border rounded p-4 h-100 bg-light">
                    <h6 class="fw-bold"><i class="fa-solid fa-user-check me-2 text-primary"></i>Assign Subject to Teacher</h6>
                    <p class="small text-muted">কোন শিক্ষক কোন ক্লাস ও সাবজেক্টের মার্কস এন্ট্রি করবেন তা নির্ধারণ করুন।</p>
                    <a href="index.php?page=result_assign_subject_teacher" class="btn btn-primary btn-sm">Open Assign Subject to Teacher</a>
                </div>
            </div>
            <div class="col-md-6">
                <div class="border rounded p-4 h-100 bg-light">
                    <h6 class="fw-bold"><i class="fa-solid fa-calendar-week me-2 text-primary"></i>Working Days Setup</h6>
                    <p class="small text-muted">প্রতি টার্মে মোট কার্যদিবস (Working Days) সেট করুন, যা রিপোর্ট কার্ডে উপস্থিতির সাথে দেখাবে।</p>
                    <a href="index.php?page=result_working_days" class="btn btn-primary btn-sm">Open Working Days</a>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
