<?php
/**
 * admin/result_custom_model.php
 * Result Module > Result Settings > Custom Model Builder
 * Allows each school to compose its own per-class result calculation model:
 * Session -> Multi-Class -> Target Exam Term -> Source Exams (%) + Formative (%) -> Subjects & Parts.
 */

require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/custom_exam_model_helper.php';

function cemv($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

cem_ensure_schema($pdo);

$cem_msg = $_SESSION['cem_msg'] ?? '';
$cem_err = $_SESSION['cem_err'] ?? '';
unset($_SESSION['cem_msg'], $_SESSION['cem_err']);

$can_edit = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'result_custom_model', 'edit');

$sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY is_current_session DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$cur_sess_id = 0;
foreach ($sessions as $s) {
    if (!empty($s['is_current_session'])) {
        $cur_sess_id = (int) $s['id'];
        break;
    }
}
if ($cur_sess_id <= 0 && $sessions) {
    $cur_sess_id = (int) $sessions[0]['id'];
}
$sel_session_id = (int) ($_GET['session_id'] ?? $cur_sess_id);

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$class_names = [];
foreach ($classes as $c) {
    $class_names[(int) $c['id']] = $c['class_name'];
}

$terms_st = $pdo->prepare("SELECT id, term_name, parent_term_id, weight_pct, formative_weight_pct FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
$terms_st->execute([$sel_session_id]);
$terms = $terms_st->fetchAll(PDO::FETCH_ASSOC);
$term_names = [];
foreach ($terms as $t) {
    $term_names[(int) $t['id']] = $t['term_name'];
}

$parts_st = $pdo->prepare("SELECT id, part_name, COALESCE(part_short_name, '') AS part_short_name FROM exam_parts WHERE session_id = ? AND status = 'Active' AND LOWER(part_name) <> 'formative' ORDER BY rank ASC, id ASC");
$parts_st->execute([$sel_session_id]);
$exam_parts = rc_filter_assignable_parts($pdo, $parts_st->fetchAll(PDO::FETCH_ASSOC), 0);

$all_subjects = $pdo->query("SELECT id, class_id, subject_name, COALESCE(full_marks, 100) AS full_marks FROM academic_subjects WHERE status = 'Active' ORDER BY class_id ASC, sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------
// POST Handlers
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['cem_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=result_custom_model&session_id=' . $sel_session_id);
        exit();
    }

    if (isset($_POST['save_custom_model'])) {
        $model_id       = (int) ($_POST['model_id'] ?? 0);
        $post_sess_id   = (int) ($_POST['session_id'] ?? $cur_sess_id);
        $model_name     = mb_substr(trim((string) ($_POST['model_name'] ?? '')), 0, 150);
        $target_term_id = (int) ($_POST['target_term_id'] ?? 0);
        $class_ids      = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['class_ids'] ?? [])))));
        $has_formative  = !empty($_POST['has_formative']) ? 1 : 0;
        $formative_pct  = $has_formative ? round((float) ($_POST['formative_pct'] ?? 0), 2) : 0.0;
        $apply_now      = !empty($_POST['apply_now']);

        $source_exams = [];
        $src_checked  = array_map('intval', (array) ($_POST['src_term_ids'] ?? []));
        $src_weights  = (array) ($_POST['src_weights'] ?? []);
        foreach ($src_checked as $stid) {
            if ($stid > 0 && $stid !== $target_term_id) {
                $w = round((float) ($src_weights[$stid] ?? 0), 2);
                if ($w > 0) {
                    $source_exams[] = ['term_id' => $stid, 'weight_pct' => $w];
                }
            }
        }

        if (!$can_edit) {
            $_SESSION['cem_err'] = 'Custom Model সেভ করার অনুমতি আপনার নেই।';
            header('Location: index.php?page=result_custom_model&session_id=' . $post_sess_id);
            exit();
        }
        if ($model_name === '' || $target_term_id <= 0 || !$class_ids) {
            $_SESSION['cem_err'] = 'Model Name, Target Exam Term এবং কমপক্ষে ১টি Class সিলেক্ট করুন।';
            header('Location: index.php?page=result_custom_model&session_id=' . $post_sess_id);
            exit();
        }

        $w_chk = cem_validate_weights($source_exams, (bool) $has_formative, $formative_pct);
        if (!$w_chk['ok']) {
            $_SESSION['cem_err'] = $w_chk['error'];
            header('Location: index.php?page=result_custom_model&session_id=' . $post_sess_id);
            exit();
        }

        $exam_pct = $w_chk['exam_pct'];
        $inc_subs = array_map('intval', (array) ($_POST['inc_sub'] ?? []));
        $fm_arr   = (array) ($_POST['sub_fm'] ?? []);
        $pm_arr   = (array) ($_POST['sub_pm'] ?? []);
        $cid_arr  = (array) ($_POST['sub_cid'] ?? []);
        $part_arr = (array) ($_POST['sub_parts'] ?? []);

        $subjects_cfg = [];
        $errors = [];
        foreach ($inc_subs as $sid) {
            $cid = (int) ($cid_arr[$sid] ?? 0);
            if ($sid <= 0 || !in_array($cid, $class_ids, true)) {
                continue;
            }
            $fm = round((float) ($fm_arr[$sid] ?? 0), 2);
            $pm = round((float) ($pm_arr[$sid] ?? ($fm * 0.33)), 2);
            $target_exam_mark = round($fm * ($exam_pct / 100.0), 2);

            $p_sum = 0.0;
            $p_clean = [];
            foreach ((array) ($part_arr[$sid] ?? []) as $pid_raw => $pval_raw) {
                $pid = (int) $pid_raw;
                $pval = round((float) $pval_raw, 2);
                if ($pid > 0 && $pval > 0) {
                    $p_clean[$pid] = $pval;
                    $p_sum += $pval;
                }
            }
            $p_sum = round($p_sum, 2);
            if ($fm <= 0) {
                $errors[] = "Subject ID {$sid}: Full Mark অবশ্যই ০-এর বেশি হতে হবে।";
                continue;
            }
            if (!$p_clean || abs($p_sum - $target_exam_mark) > 0.05) {
                $errors[] = sprintf('Subject ID %d: পার্টগুলোর যোগফল %.2f হতে হবে মূল পরীক্ষার অংশ %.2f (%.2f%% of %.2f)-এর সমান।', $sid, $p_sum, $target_exam_mark, $exam_pct, $fm);
                continue;
            }
            $subjects_cfg[] = [
                'class_id'       => $cid,
                'subject_id'     => $sid,
                'full_mark'      => $fm,
                'pass_mark'      => $pm,
                'parts'          => $p_clean,
                'fail_on_absent' => 1,
            ];
        }

        if ($errors) {
            $_SESSION['cem_err'] = 'মডেল সেভ হয়নি: ' . implode(' | ', array_slice($errors, 0, 5));
            header('Location: index.php?page=result_custom_model&session_id=' . $post_sess_id);
            exit();
        }
        if (!$subjects_cfg) {
            $_SESSION['cem_err'] = 'কমপক্ষে ১টি বৈধ Subject নির্বাচন করুন।';
            header('Location: index.php?page=result_custom_model&session_id=' . $post_sess_id);
            exit();
        }

        $c_json = json_encode($class_ids, JSON_UNESCAPED_UNICODE);
        $s_json = json_encode($source_exams, JSON_UNESCAPED_UNICODE);
        $sub_json = json_encode($subjects_cfg, JSON_UNESCAPED_UNICODE);

        if ($model_id > 0) {
            $pdo->prepare(
                "UPDATE result_custom_models
                 SET session_id=?, model_name=?, target_term_id=?, class_ids_json=?, source_exams_json=?,
                     has_formative=?, formative_pct=?, exam_pct=?, subjects_json=?
                 WHERE id=?"
            )->execute([$post_sess_id, $model_name, $target_term_id, $c_json, $s_json, $has_formative, $formative_pct, $exam_pct, $sub_json, $model_id]);
            $saved_id = $model_id;
        } else {
            $pdo->prepare(
                "INSERT INTO result_custom_models
                    (session_id, model_name, target_term_id, class_ids_json, source_exams_json, has_formative, formative_pct, exam_pct, subjects_json, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
            )->execute([$post_sess_id, $model_name, $target_term_id, $c_json, $s_json, $has_formative, $formative_pct, $exam_pct, $sub_json]);
            $saved_id = (int) $pdo->lastInsertId();
        }

        if ($apply_now) {
            $res = cem_apply_custom_model($pdo, $saved_id);
            if ($res['ok']) {
                $_SESSION['cem_msg'] = "Custom Model '{$model_name}' সেভ হয়েছে! " . $res['msg'];
            } else {
                $_SESSION['cem_err'] = "মডেল সেভ হয়েছে কিন্তু প্রয়োগ হয়নি: " . $res['msg'];
            }
        } else {
            $_SESSION['cem_msg'] = "Custom Model '{$model_name}' সফলভাবে সেভ হয়েছে।";
        }
        if (function_exists('sec_log_activity')) {
            sec_log_activity($pdo, 'Result', 'CustomModel', "Custom Model saved: {$model_name}");
        }
        header('Location: index.php?page=result_custom_model&session_id=' . $post_sess_id);
        exit();
    } elseif (isset($_POST['apply_custom_model'])) {
        $mid = (int) ($_POST['model_id'] ?? 0);
        if ($can_edit && $mid > 0) {
            $res = cem_apply_custom_model($pdo, $mid);
            $_SESSION[$res['ok'] ? 'cem_msg' : 'cem_err'] = $res['msg'];
        }
        header('Location: index.php?page=result_custom_model&session_id=' . $sel_session_id);
        exit();
    } elseif (isset($_POST['delete_custom_model'])) {
        $mid = (int) ($_POST['model_id'] ?? 0);
        if ($can_edit && $mid > 0) {
            $pdo->prepare("DELETE FROM result_custom_models WHERE id = ?")->execute([$mid]);
            $_SESSION['cem_msg'] = 'Custom Model মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=result_custom_model&session_id=' . $sel_session_id);
        exit();
    }
}

$saved_models_st = $pdo->prepare("SELECT * FROM result_custom_models WHERE session_id = ? ORDER BY id DESC");
$saved_models_st->execute([$sel_session_id]);
$saved_models = $saved_models_st->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card-custom">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
        <div>
            <h5 class="mb-1 fw-bold" style="color:#1e3a8a;">
                <i class="fa-solid fa-wand-magic-sparkles me-1"></i> Custom Result Model Builder
            </h5>
            <div class="small text-muted">
                নিজের স্কুলের ক্লাস অনুযায়ী <strong>অন্য পরীক্ষা (%) + Formative (%) + মূল পরীক্ষা (%)</strong> এবং সাবজেক্টভিত্তিক পার্ট মার্ক সাজিয়ে ১-ক্লিকে কনফিগার করুন।
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=result_settings#templates" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-arrow-left me-1"></i> Result Master Settings</a>
            <a href="index.php?page=result_exam_terms" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-calendar-check me-1"></i> Exam Terms</a>
        </div>
    </div>

    <?php if ($cem_msg): ?><div class="alert alert-success py-2"><?php echo cemv($cem_msg); ?></div><?php endif; ?>
    <?php if ($cem_err): ?><div class="alert alert-danger py-2"><?php echo cemv($cem_err); ?></div><?php endif; ?>

    <form method="POST" action="index.php?page=result_custom_model&session_id=<?php echo $sel_session_id; ?>" id="cemForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="model_id" value="0">

        <!-- Step 1: Session, Name, Target Term & Multi-Class -->
        <div class="border rounded p-3 mb-3 bg-light">
            <h6 class="fw-bold mb-3" style="color:#1e3a8a;">ধাপ ১: সেশন, টার্গেট পরীক্ষা ও ক্লাস নির্বাচন</h6>
            <div class="row g-3 mb-3">
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Academic Session *</label>
                    <select name="session_id" class="form-select form-select-sm" onchange="location.href='index.php?page=result_custom_model&session_id='+this.value;">
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo $sel_session_id === (int) $s['id'] ? 'selected' : ''; ?>><?php echo cemv($s['session_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold mb-1">Model Name *</label>
                    <input type="text" name="model_name" class="form-control form-control-sm" placeholder="যেমন: Play-KG Annual 2026 (10% Monthly + 10% Formative + 80% Exam)" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold mb-1">Target Main Exam Term *</label>
                    <select name="target_term_id" id="cemTargetTerm" class="form-select form-select-sm" required onchange="cemSyncWeights()">
                        <option value="">-- Select Target Term --</option>
                        <?php foreach ($terms as $t): ?>
                            <option value="<?php echo (int) $t['id']; ?>"><?php echo cemv($t['term_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div>
                <label class="form-label small fw-bold mb-1">ক্লাস নির্বাচন করুন (একসাথে একাধিক ক্লাস টিক দেওয়া যাবে) *</label>
                <div class="d-flex flex-wrap gap-2 bg-white border rounded p-2">
                    <?php foreach ($classes as $c): ?>
                        <label class="form-check form-check-inline m-0 border rounded px-2 py-1 bg-light">
                            <input type="checkbox" class="form-check-input cem-cls-chk" name="class_ids[]" value="<?php echo (int) $c['id']; ?>" onchange="cemFilterSubjects()">
                            <span class="form-check-label small fw-semibold"><?php echo cemv($c['class_name']); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Step 2: Percentage Weight Builder -->
        <div class="border rounded p-3 mb-3 bg-light">
            <h6 class="fw-bold mb-2" style="color:#1e3a8a;">ধাপ ২: অন্যান্য পরীক্ষা ও Formative ওয়েট (% আকারে)</h6>
            <div class="small text-muted mb-3">পার্সেন্টেজ (%) আকারে দিলে ৫০ ও ১০০ মার্ক উভয় সাবজেক্টেই অটো স্কেল হয়ে যাবে (যেমন ১০% = ১০০-এ ১০ এবং ৫০-এ ৫)।</div>

            <div class="row g-3">
                <div class="col-md-7">
                    <label class="form-label small fw-bold mb-1">অন্যান্য পরীক্ষা যোগ করুন (যেমন Monthly / Tutorial):</label>
                    <div class="bg-white border rounded p-2">
                        <?php if (!$terms): ?>
                            <div class="small text-muted">কোনো Exam Term পাওয়া যায়নি।</div>
                        <?php else: foreach ($terms as $t): $tid = (int) $t['id']; ?>
                            <div class="d-flex align-items-center gap-2 mb-1 cem-src-row" data-tid="<?php echo $tid; ?>">
                                <input type="checkbox" class="form-check-input cem-src-chk" name="src_term_ids[]" value="<?php echo $tid; ?>" id="cemSrc_<?php echo $tid; ?>" onchange="cemSyncWeights()">
                                <label class="small flex-grow-1 mb-0" for="cemSrc_<?php echo $tid; ?>"><?php echo cemv($t['term_name']); ?></label>
                                <div class="input-group input-group-sm" style="width:125px;">
                                    <input type="number" step="0.01" min="0" max="99" name="src_weights[<?php echo $tid; ?>]" class="form-control cem-src-w" value="10" oninput="cemSyncWeights()">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                        <?php endforeach; endif; ?>
                    </div>
                </div>

                <div class="col-md-5">
                    <label class="form-label small fw-bold mb-1">Formative Mark:</label>
                    <div class="bg-white border rounded p-2 mb-2">
                        <div class="d-flex align-items-center gap-2">
                            <input type="checkbox" class="form-check-input" name="has_formative" id="cemHasForm" value="1" checked onchange="cemSyncWeights()">
                            <label class="small flex-grow-1 mb-0 fw-semibold" for="cemHasForm">Formative Mark থাকবে</label>
                            <div class="input-group input-group-sm" style="width:125px;">
                                <input type="number" step="0.01" min="0" max="99" name="formative_pct" id="cemFormPct" class="form-control" value="10" oninput="cemSyncWeights()">
                                <span class="input-group-text">%</span>
                            </div>
                        </div>
                    </div>

                    <div class="border rounded p-2 bg-white small" id="cemWeightPreview">
                        <div class="fw-bold text-success">মূল পরীক্ষার জন্য বাকি: <span id="cemExamPctLbl">90</span>%</div>
                        <div class="text-muted mt-1" id="cemScaleHint">১০০ মার্ক = ... | ৫০ মার্ক = ...</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Step 3: Subject & Parts Matrix -->
        <div class="border rounded p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h6 class="fw-bold mb-0" style="color:#1e3a8a;">ধাপ ৩: সাবজেক্টের ফুল মার্ক ও পরীক্ষার পার্ট নির্বাচন</h6>
                <button type="button" class="btn btn-sm btn-outline-success" onclick="cemAutoFillFirstPart()">
                    <i class="fa-solid fa-magic me-1"></i> ১ম পার্টে অটো-ফিল (Exam %)
                </button>
            </div>
            <div class="table-responsive" style="max-height:380px;overflow-y:auto;">
                <table class="table table-bordered table-sm align-middle mb-0" id="cemSubTable">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th style="width:36px;" class="text-center"><input type="checkbox" class="form-check-input" id="cemCheckAll" checked onchange="cemToggleAllSubs(this.checked)"></th>
                            <th>Class</th>
                            <th>Subject</th>
                            <th style="width:92px;">Full Mark</th>
                            <th style="width:90px;">Pass Mark</th>
                            <th style="width:96px;" class="text-center">Target Exam</th>
                            <?php foreach ($exam_parts as $ep): ?>
                                <th style="width:92px;" class="text-center"><?php echo cemv($ep['part_name']); ?></th>
                            <?php endforeach; ?>
                            <th style="width:110px;" class="text-center">Sum Check</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_subjects as $sb):
                            $sid = (int) $sb['id'];
                            $cid = (int) $sb['class_id'];
                            $fm  = (float) $sb['full_marks'];
                            if ($fm <= 0) { $fm = 100; }
                            $pm = round($fm * 0.33, 2);
                        ?>
                            <tr class="cem-sub-row" data-class-id="<?php echo $cid; ?>" style="display:none;">
                                <td class="text-center">
                                    <input type="hidden" name="sub_cid[<?php echo $sid; ?>]" value="<?php echo $cid; ?>">
                                    <input type="checkbox" class="form-check-input cem-inc-chk" name="inc_sub[]" value="<?php echo $sid; ?>" checked onchange="cemSyncWeights()">
                                </td>
                                <td class="small text-muted"><?php echo cemv($class_names[$cid] ?? ''); ?></td>
                                <td class="fw-semibold small"><?php echo cemv($sb['subject_name']); ?></td>
                                <td><input type="number" step="0.01" min="1" name="sub_fm[<?php echo $sid; ?>]" class="form-control form-control-sm cem-fm" value="<?php echo cemv($fm); ?>" oninput="cemSyncWeights()"></td>
                                <td><input type="number" step="0.01" min="0" name="sub_pm[<?php echo $sid; ?>]" class="form-control form-control-sm cem-pm" value="<?php echo cemv($pm); ?>"></td>
                                <td class="text-center small fw-bold text-primary cem-target-lbl">—</td>
                                <?php foreach ($exam_parts as $p_idx => $ep): $pid = (int) $ep['id']; ?>
                                    <td><input type="number" step="0.01" min="0" name="sub_parts[<?php echo $sid; ?>][<?php echo $pid; ?>]" class="form-control form-control-sm text-center cem-part" data-first="<?php echo $p_idx === 0 ? '1' : '0'; ?>" value="<?php echo $p_idx === 0 ? cemv($fm) : '0'; ?>" oninput="cemSyncWeights()"></td>
                                <?php endforeach; ?>
                                <td class="text-center"><span class="badge bg-secondary cem-sum-badge">—</span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="small text-muted mt-2" id="cemEmptyClsHint">উপরে ধাপ ১ থেকে কমপক্ষে ১টি ক্লাস সিলেক্ট করলে ঐ ক্লাসের সব সাবজেক্ট এখানে দেখাবে।</div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
            <label class="form-check mb-0">
                <input type="checkbox" class="form-check-input" name="apply_now" value="1" checked>
                <span class="form-check-label small fw-semibold">সেভ করার সাথে সাথে Exam Terms, Formative ও Assign Exams-এ অটো প্রয়োগ করুন</span>
            </label>
            <div class="d-flex gap-2">
                <span id="cemSaveErr" class="small text-danger fw-semibold align-self-center"></span>
                <?php if ($can_edit): ?>
                    <button type="submit" name="save_custom_model" id="cemSaveBtn" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save &amp; Apply Custom Model
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <!-- Saved Custom Models -->
    <hr class="my-4">
    <h6 class="fw-bold mb-2" style="color:#1e3a8a;"><i class="fa-solid fa-list-check me-1"></i> সেভ করা Custom Models</h6>
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle">
            <thead class="table-light">
                <tr><th>Model Name</th><th>Target Term</th><th>Classes</th><th>Weights</th><th>Actions</th></tr>
            </thead>
            <tbody>
                <?php if (!$saved_models): ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">এখনো কোনো Custom Model সেভ করা হয়নি।</td></tr>
                <?php else: foreach ($saved_models as $sm):
                    $cids = json_decode((string) $sm['class_ids_json'], true) ?: [];
                    $clbls = array_map(static fn($id) => $class_names[(int) $id] ?? ('#' . $id), $cids);
                    $s_ex = json_decode((string) $sm['source_exams_json'], true) ?: [];
                    $wt = [];
                    foreach ($s_ex as $se) {
                        $wt[] = ($term_names[(int) ($se['term_id'] ?? 0)] ?? 'Sub') . ' ' . (float) ($se['weight_pct'] ?? 0) . '%';
                    }
                    if (!empty($sm['has_formative']) && (float) $sm['formative_pct'] > 0) {
                        $wt[] = 'Formative ' . (float) $sm['formative_pct'] . '%';
                    }
                    $wt[] = 'Exam ' . (float) $sm['exam_pct'] . '%';
                ?>
                    <tr>
                        <td class="fw-bold"><?php echo cemv($sm['model_name']); ?></td>
                        <td><?php echo cemv($term_names[(int) $sm['target_term_id']] ?? '—'); ?></td>
                        <td class="small"><?php echo cemv(implode(', ', $clbls)); ?></td>
                        <td class="small"><?php echo cemv(implode(' + ', $wt)); ?></td>
                        <td class="text-nowrap">
                            <?php if ($can_edit): ?>
                                <form method="POST" action="index.php?page=result_custom_model&session_id=<?php echo $sel_session_id; ?>" class="d-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="model_id" value="<?php echo (int) $sm['id']; ?>">
                                    <button type="submit" name="apply_custom_model" class="btn btn-sm btn-outline-success"><i class="fa-solid fa-bolt"></i> Re-Apply</button>
                                </form>
                                <form method="POST" action="index.php?page=result_custom_model&session_id=<?php echo $sel_session_id; ?>" class="d-inline" onsubmit="return confirm('এই Custom Model মুছে ফেলবেন?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="model_id" value="<?php echo (int) $sm['id']; ?>">
                                    <button type="submit" name="delete_custom_model" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
function cemGetExamPct() {
    var tgt = document.getElementById('cemTargetTerm').value;
    var sum = 0;
    document.querySelectorAll('.cem-src-row').forEach(function (row) {
        var tid = row.getAttribute('data-tid');
        var chk = row.querySelector('.cem-src-chk');
        var isTarget = (tid === tgt && tgt !== '');
        row.style.opacity = isTarget ? '0.4' : '1';
        if (isTarget) chk.checked = false;
        chk.disabled = isTarget;
        if (!isTarget && chk.checked) {
            sum += parseFloat(row.querySelector('.cem-src-w').value) || 0;
        }
    });
    var hf = document.getElementById('cemHasForm').checked;
    var fp = hf ? (parseFloat(document.getElementById('cemFormPct').value) || 0) : 0;
    return { source: Math.round(sum * 100) / 100, form: Math.round(fp * 100) / 100, exam: Math.round((100 - sum - fp) * 100) / 100 };
}

function cemFilterSubjects() {
    var sel = {};
    document.querySelectorAll('.cem-cls-chk:checked').forEach(function (c) { sel[c.value] = true; });
    var visible = 0;
    document.querySelectorAll('.cem-sub-row').forEach(function (tr) {
        var show = !!sel[tr.getAttribute('data-class-id')];
        tr.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    document.getElementById('cemEmptyClsHint').style.display = visible > 0 ? 'none' : '';
    cemSyncWeights();
}

function cemAutoFillFirstPart() {
    var w = cemGetExamPct();
    if (w.exam <= 0) return;
    document.querySelectorAll('.cem-sub-row').forEach(function (tr) {
        if (tr.style.display === 'none') return;
        var fm = parseFloat(tr.querySelector('.cem-fm').value) || 0;
        var target = Math.round(fm * (w.exam / 100) * 100) / 100;
        tr.querySelectorAll('.cem-part').forEach(function (inp) {
            inp.value = inp.getAttribute('data-first') === '1' ? target : '0';
        });
    });
    cemSyncWeights();
}

function cemToggleAllSubs(checked) {
    document.querySelectorAll('.cem-sub-row').forEach(function (tr) {
        if (tr.style.display !== 'none') tr.querySelector('.cem-inc-chk').checked = checked;
    });
    cemSyncWeights();
}

function cemSyncWeights() {
    var w = cemGetExamPct();
    var lbl = document.getElementById('cemExamPctLbl');
    var hint = document.getElementById('cemScaleHint');
    lbl.textContent = w.exam;
    lbl.parentElement.className = w.exam > 0 ? 'fw-bold text-success' : 'fw-bold text-danger';
    hint.textContent = '১০০ মার্ক = ' + w.source + ' + ' + w.form + ' + ' + w.exam + ' | ৫০ মার্ক = ' + (w.source/2) + ' + ' + (w.form/2) + ' + ' + (w.exam/2);

    var bad = 0, inc = 0;
    document.querySelectorAll('.cem-sub-row').forEach(function (tr) {
        if (tr.style.display === 'none') return;
        var isInc = tr.querySelector('.cem-inc-chk').checked;
        var fm = parseFloat(tr.querySelector('.cem-fm').value) || 0;
        var target = Math.round(fm * (w.exam / 100) * 100) / 100;
        tr.querySelector('.cem-target-lbl').textContent = target;
        var badge = tr.querySelector('.cem-sum-badge');
        if (!isInc) {
            badge.className = 'badge bg-light text-muted border cem-sum-badge';
            badge.textContent = 'Skipped';
            return;
        }
        inc++;
        var psum = 0;
        tr.querySelectorAll('.cem-part').forEach(function (inp) { psum += parseFloat(inp.value) || 0; });
        psum = Math.round(psum * 100) / 100;
        if (w.exam > 0 && fm > 0 && Math.abs(psum - target) <= 0.05) {
            badge.className = 'badge bg-success cem-sum-badge';
            badge.textContent = psum + ' = ' + target + ' ✓';
        } else {
            badge.className = 'badge bg-danger cem-sum-badge';
            badge.textContent = psum + ' ≠ ' + target;
            bad++;
        }
    });

    var btn = document.getElementById('cemSaveBtn');
    var err = document.getElementById('cemSaveErr');
    if (btn) {
        btn.disabled = (w.exam <= 0 || bad > 0 || inc === 0);
    }
    if (err) {
        err.textContent = w.exam <= 0 ? 'মোট ওয়েট ১০০% এর কম হতে হবে।' : (bad > 0 ? bad + ' টি সাবজেক্টে পার্ট যোগফল মিলেনি (Auto-Fill বাটনে ক্লিক করুন)।' : '');
    }
}

cemSyncWeights();
</script>
