<?php
/**
 * admin/exam_models.php
 * Exam Module > Exam Settings > Exam Models
 * Create unlimited reusable Exam Models per Class with STRICT equal-total validation
 * (sum of active Exam Part marks === Subject Full Mark) and 1-click Apply to Exam Term.
 */

require_once __DIR__ . '/../config/exam_models_helper.php';

function emv($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

em_ensure_schema($pdo);
em_ensure_term_column($pdo);

$em_msg = $_SESSION['em_msg'] ?? '';
$em_err = $_SESSION['em_err'] ?? '';
unset($_SESSION['em_msg'], $_SESSION['em_err']);

$can_add    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_models', 'add');
$can_edit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_models', 'edit');
$can_delete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'exam_models', 'delete');

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$current_session_id = $current_session ? (int) $current_session['id'] : 0;
$current_session_name = $current_session['session_name'] ?? '—';

$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$parts_stmt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
$parts_stmt->execute([$current_session_id]);
$exam_parts = $parts_stmt->fetchAll(PDO::FETCH_ASSOC);

$terms_stmt = $pdo->prepare("SELECT id, term_name, status, exam_model_id FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
$terms_stmt->execute([$current_session_id]);
$exam_terms = $terms_stmt->fetchAll(PDO::FETCH_ASSOC);

// ---------------------------------------------------------------
// POST Handlers
// ---------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['em_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=exam_models');
        exit();
    }

    if (isset($_POST['save_exam_model'])) {
        $model_id    = (int) ($_POST['model_id'] ?? 0);
        $class_id    = (int) ($_POST['class_id'] ?? 0);
        $model_name  = mb_substr(trim((string) ($_POST['model_name'] ?? '')), 0, 150);
        $description = mb_substr(trim((string) ($_POST['description'] ?? '')), 0, 255);
        $status      = (($_POST['status'] ?? 'Active') === 'Inactive') ? 'Inactive' : 'Active';

        if (($model_id > 0 && !$can_edit) || ($model_id === 0 && !$can_add)) {
            $_SESSION['em_err'] = 'Exam Model সেভ করার অনুমতি আপনার নেই।';
            header('Location: index.php?page=exam_models');
            exit();
        }
        if ($current_session_id <= 0 || $class_id <= 0 || $model_name === '') {
            $_SESSION['em_err'] = 'Current Session, Class এবং Model Name আবশ্যক।';
            header('Location: index.php?page=exam_models&view=' . ($model_id > 0 ? 'edit&id=' . $model_id : 'add&class_id=' . $class_id));
            exit();
        }

        $included_ids = array_map('intval', (array) ($_POST['include_sub'] ?? []));
        $full_marks   = (array) ($_POST['full_mark'] ?? []);
        $pass_marks   = (array) ($_POST['pass_mark'] ?? []);
        $pass_ind_arr = (array) ($_POST['pass_individual'] ?? []);
        $fail_abs_arr = (array) ($_POST['fail_on_absent'] ?? []);
        $part_matrix  = (array) ($_POST['parts'] ?? []);

        if (!$included_ids) {
            $_SESSION['em_err'] = 'কমপক্ষে ১টি Subject নির্বাচন করুন।';
            header('Location: index.php?page=exam_models&view=' . ($model_id > 0 ? 'edit&id=' . $model_id : 'add&class_id=' . $class_id));
            exit();
        }

        // Fetch subject names for clear validation errors
        $sub_names = [];
        $sn_st = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ?");
        $sn_st->execute([$class_id]);
        foreach ($sn_st->fetchAll(PDO::FETCH_ASSOC) as $sr) {
            $sub_names[(int) $sr['id']] = $sr['subject_name'];
        }

        $validated_rows = [];
        $errors = [];
        foreach ($included_ids as $sid) {
            if ($sid <= 0 || !isset($sub_names[$sid])) {
                continue;
            }
            $fm = round((float) ($full_marks[$sid] ?? 0), 2);
            $pm = round((float) ($pass_marks[$sid] ?? 0), 2);
            if ($pm < 0 || $pm > $fm) {
                $errors[] = "{$sub_names[$sid]}: Pass Mark ({$pm}) অবশ্যই 0 থেকে Full Mark ({$fm})-এর মধ্যে হতে হবে।";
                continue;
            }
            $clean_parts = [];
            $sub_parts = is_array($part_matrix[$sid] ?? null) ? $part_matrix[$sid] : [];
            foreach ($exam_parts as $ep) {
                $pid = (int) $ep['id'];
                $val = round((float) ($sub_parts[$pid] ?? 0), 2);
                if ($val != 0.0) {
                    $clean_parts[$pid] = $val;
                }
            }
            $chk = em_validate_subject_parts($fm, $clean_parts);
            if (!$chk['ok']) {
                $errors[] = "{$sub_names[$sid]}: {$chk['error']}";
                continue;
            }
            $validated_rows[] = [
                'subject_id'      => $sid,
                'full_mark'       => $fm,
                'pass_mark'       => $pm,
                'pass_individual' => !empty($pass_ind_arr[$sid]) ? 1 : 0,
                'fail_on_absent'  => !empty($fail_abs_arr[$sid]) ? 1 : 0,
                'parts_json'      => json_encode($clean_parts, JSON_UNESCAPED_UNICODE),
            ];
        }

        if ($errors) {
            $_SESSION['em_err'] = 'মডেল সেভ হয়নি — Equal Total যাচাইয়ে ত্রুটি পাওয়া গেছে: ' . implode(' | ', $errors);
            header('Location: index.php?page=exam_models&view=' . ($model_id > 0 ? 'edit&id=' . $model_id : 'add&class_id=' . $class_id));
            exit();
        }
        if (!$validated_rows) {
            $_SESSION['em_err'] = 'কোনো বৈধ Subject পাওয়া যায়নি।';
            header('Location: index.php?page=exam_models&view=' . ($model_id > 0 ? 'edit&id=' . $model_id : 'add&class_id=' . $class_id));
            exit();
        }

        $pdo->beginTransaction();
        try {
            if ($model_id > 0) {
                $pdo->prepare("UPDATE exam_models SET class_id=?, model_name=?, description=?, status=? WHERE id=? AND session_id=?")
                    ->execute([$class_id, $model_name, $description, $status, $model_id, $current_session_id]);
                $pdo->prepare("DELETE FROM exam_model_subjects WHERE model_id = ?")->execute([$model_id]);
            } else {
                $pdo->prepare("INSERT INTO exam_models (session_id, class_id, model_name, description, status) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$current_session_id, $class_id, $model_name, $description, $status]);
                $model_id = (int) $pdo->lastInsertId();
            }
            $ins = $pdo->prepare(
                "INSERT INTO exam_model_subjects (model_id, subject_id, full_mark, pass_mark, pass_individual, fail_on_absent, parts_json)
                 VALUES (?, ?, ?, ?, ?, ?, ?)"
            );
            foreach ($validated_rows as $vr) {
                $ins->execute([
                    $model_id,
                    $vr['subject_id'],
                    $vr['full_mark'],
                    $vr['pass_mark'],
                    $vr['pass_individual'],
                    $vr['fail_on_absent'],
                    $vr['parts_json'],
                ]);
            }
            $pdo->commit();
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Exam', 'Save', "Exam Model সংরক্ষণ করা হয়েছে: {$model_name} (" . count($validated_rows) . " subjects)");
            }
            $_SESSION['em_msg'] = "Exam Model '{$model_name}' সফলভাবে সেভ হয়েছে (" . count($validated_rows) . " টি সাবজেক্ট যাচাইকৃত)।";
            header('Location: index.php?page=exam_models');
            exit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['em_err'] = 'সংরক্ষণ ব্যর্থ হয়েছে: ' . $e->getMessage();
            header('Location: index.php?page=exam_models');
            exit();
        }
    } elseif (isset($_POST['apply_model_to_term'])) {
        if (!$can_edit) {
            $_SESSION['em_err'] = 'Exam Model প্রয়োগ করার অনুমতি আপনার নেই।';
        } else {
            $mid = (int) ($_POST['model_id'] ?? 0);
            $tid = (int) ($_POST['term_id'] ?? 0);
            if ($mid <= 0 || $tid <= 0) {
                $_SESSION['em_err'] = 'Model এবং Exam Term নির্বাচন করুন।';
            } else {
                $res = em_apply_model_to_term($pdo, $mid, $tid);
                if ($res['ok']) {
                    $pdo->prepare("UPDATE exam_terms SET exam_model_id = ? WHERE id = ?")->execute([$mid, $tid]);
                    if (function_exists('sec_log_activity')) {
                        sec_log_activity($pdo, 'Exam', 'Apply', "Exam Model ID {$mid} -> Term ID {$tid} প্রয়োগ করা হয়েছে");
                    }
                    $_SESSION['em_msg'] = $res['msg'];
                } else {
                    $_SESSION['em_err'] = $res['msg'];
                }
            }
        }
        header('Location: index.php?page=exam_models');
        exit();
    } elseif (isset($_POST['duplicate_model'])) {
        if (!$can_add) {
            $_SESSION['em_err'] = 'Exam Model কপি করার অনুমতি আপনার নেই।';
        } else {
            $mid = (int) ($_POST['id'] ?? 0);
            $ms = $pdo->prepare("SELECT * FROM exam_models WHERE id = ? LIMIT 1");
            $ms->execute([$mid]);
            $orig = $ms->fetch(PDO::FETCH_ASSOC);
            if ($orig) {
                $pdo->beginTransaction();
                try {
                    $new_name = mb_substr($orig['model_name'] . ' (Copy)', 0, 150);
                    $pdo->prepare("INSERT INTO exam_models (session_id, class_id, model_name, description, status) VALUES (?, ?, ?, ?, 'Active')")
                        ->execute([(int) $orig['session_id'], (int) $orig['class_id'], $new_name, $orig['description']]);
                    $new_id = (int) $pdo->lastInsertId();
                    $ss = $pdo->prepare("SELECT subject_id, full_mark, pass_mark, pass_individual, fail_on_absent, parts_json FROM exam_model_subjects WHERE model_id = ?");
                    $ss->execute([$mid]);
                    $ins = $pdo->prepare("INSERT INTO exam_model_subjects (model_id, subject_id, full_mark, pass_mark, pass_individual, fail_on_absent, parts_json) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    foreach ($ss->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                        $ins->execute([$new_id, $sr['subject_id'], $sr['full_mark'], $sr['pass_mark'], $sr['pass_individual'], $sr['fail_on_absent'], $sr['parts_json']]);
                    }
                    $pdo->commit();
                    $_SESSION['em_msg'] = "Model কপি করা হয়েছে: {$new_name}";
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $_SESSION['em_err'] = 'কপি করা যায়নি: ' . $e->getMessage();
                }
            }
        }
        header('Location: index.php?page=exam_models');
        exit();
    } elseif (isset($_POST['toggle_model_status'])) {
        if ($can_edit) {
            $mid = (int) ($_POST['id'] ?? 0);
            $st = $pdo->prepare("SELECT status FROM exam_models WHERE id = ? LIMIT 1");
            $st->execute([$mid]);
            $cur = $st->fetchColumn();
            if ($cur !== false) {
                $nxt = $cur === 'Active' ? 'Inactive' : 'Active';
                $pdo->prepare("UPDATE exam_models SET status = ? WHERE id = ?")->execute([$nxt, $mid]);
                $_SESSION['em_msg'] = "Model স্ট্যাটাস {$nxt} করা হয়েছে।";
            }
        }
        header('Location: index.php?page=exam_models');
        exit();
    } elseif (isset($_POST['delete_model'])) {
        if (!$can_delete) {
            $_SESSION['em_err'] = 'Exam Model ডিলিট করার অনুমতি আপনার নেই।';
        } else {
            $mid = (int) ($_POST['id'] ?? 0);
            $pdo->prepare("UPDATE exam_terms SET exam_model_id = NULL WHERE exam_model_id = ?")->execute([$mid]);
            $pdo->prepare("DELETE FROM exam_model_subjects WHERE model_id = ?")->execute([$mid]);
            $pdo->prepare("DELETE FROM exam_models WHERE id = ?")->execute([$mid]);
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Exam', 'Delete', "Exam Model ডিলিট করা হয়েছে: ID {$mid}");
            }
            $_SESSION['em_msg'] = 'Exam Model মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=exam_models');
        exit();
    }
}

$view = $_GET['view'] ?? 'list';
?>

<?php if ($view === 'add' || $view === 'edit'): ?>
    <?php
    $edit_id = $view === 'edit' ? (int) ($_GET['id'] ?? 0) : 0;
    $model_row = null;
    $saved_subs = [];
    if ($edit_id > 0) {
        $ms = $pdo->prepare("SELECT * FROM exam_models WHERE id = ? LIMIT 1");
        $ms->execute([$edit_id]);
        $model_row = $ms->fetch(PDO::FETCH_ASSOC);
        if ($model_row) {
            $ss = $pdo->prepare("SELECT * FROM exam_model_subjects WHERE model_id = ?");
            $ss->execute([$edit_id]);
            foreach ($ss->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $sr['parts'] = json_decode((string) ($sr['parts_json'] ?? '{}'), true) ?: [];
                $saved_subs[(int) $sr['subject_id']] = $sr;
            }
        }
    }
    $sel_class_id = $model_row ? (int) $model_row['class_id'] : (int) ($_GET['class_id'] ?? ($classes[0]['id'] ?? 0));
    $subjects = [];
    if ($sel_class_id > 0) {
        $sub_st = $pdo->prepare("SELECT id, subject_name, subject_code FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
        $sub_st->execute([$sel_class_id]);
        $subjects = $sub_st->fetchAll(PDO::FETCH_ASSOC);
    }
    ?>
    <div class="card-custom">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
            <div>
                <h5 class="mb-1 fw-bold" style="color:#1e3a8a;">
                    <i class="fa-solid fa-cubes me-1"></i> <?php echo $model_row ? 'Edit Exam Model' : 'Create New Exam Model'; ?>
                </h5>
                <div class="small text-muted">প্রতিটি নির্বাচিত Subject-এর সকল Exam Part-এর যোগফল <strong>অবশ্যই Full Mark-এর সমান</strong> হতে হবে — না হলে সেভ হবে না।</div>
            </div>
            <a href="index.php?page=exam_models" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> Back to Models</a>
        </div>

        <?php if ($em_err): ?><div class="alert alert-danger py-2"><?php echo emv($em_err); ?></div><?php endif; ?>
        <?php if (!$exam_parts): ?>
            <div class="alert alert-warning py-2">
                কোনো Active <strong>Exam Part</strong> পাওয়া যায়নি (যেমন Written, MCQ, Oral, Practical)। আগে
                <a href="index.php?page=result_exam_parts" class="fw-bold">Exam Parts</a> পেজ থেকে পার্ট যোগ করুন।
            </div>
        <?php endif; ?>

        <form method="POST" action="index.php?page=exam_models" id="emForm">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="model_id" value="<?php echo $model_row ? (int) $model_row['id'] : 0; ?>">

            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label fw-bold">Class <span class="text-danger">*</span></label>
                    <select name="class_id" class="form-select" id="emClassSelect" required <?php echo $model_row ? 'onchange="if(confirm(\'Class বদলালে Subject তালিকা রিলোড হবে।\')){location.href=\'index.php?page=exam_models&view=edit&id=' . (int) $model_row['id'] . '&class_id=\'+this.value;}"' : 'onchange="location.href=\'index.php?page=exam_models&view=add&class_id=\'+this.value;"'; ?>>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo $sel_class_id === (int) $c['id'] ? 'selected' : ''; ?>><?php echo emv($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold">Model Name <span class="text-danger">*</span></label>
                    <input type="text" name="model_name" class="form-control" value="<?php echo emv($model_row['model_name'] ?? ''); ?>" placeholder="যেমন: Class 10 Standard (Written 70 + MCQ 30)" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-bold">Description</label>
                    <input type="text" name="description" class="form-control" value="<?php echo emv($model_row['description'] ?? ''); ?>" placeholder="ঐচ্ছিক নোট">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-bold">Status</label>
                    <select name="status" class="form-select">
                        <option value="Active" <?php echo ($model_row['status'] ?? 'Active') === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Inactive" <?php echo ($model_row['status'] ?? 'Active') === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle" id="emSubTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width:42px;" class="text-center">
                                <input type="checkbox" class="form-check-input" id="emCheckAll" title="Select all">
                            </th>
                            <th style="min-width:170px;">Subject</th>
                            <th style="width:95px;">Full Mark</th>
                            <th style="width:90px;">Pass Mark</th>
                            <?php foreach ($exam_parts as $ep): ?>
                                <th style="width:92px;" class="text-center"><?php echo emv($ep['part_name']); ?></th>
                            <?php endforeach; ?>
                            <th style="width:125px;" class="text-center">Sum Check</th>
                            <th style="width:72px;" class="text-center">Pass Ind.</th>
                            <th style="width:72px;" class="text-center">Fail Abs.</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!$subjects): ?>
                            <tr><td colspan="<?php echo 7 + count($exam_parts); ?>" class="text-center text-muted py-4">এই ক্লাসে কোনো Active Subject পাওয়া যায়নি।</td></tr>
                        <?php else: foreach ($subjects as $sub):
                            $sid = (int) $sub['id'];
                            $sv = $saved_subs[$sid] ?? null;
                            $is_checked = $model_row ? ($sv !== null) : true;
                            $fm_val = $sv ? (float) $sv['full_mark'] : 100;
                            $pm_val = $sv ? (float) $sv['pass_mark'] : 33;
                            $pi_chk = $sv ? !empty($sv['pass_individual']) : true;
                            $fa_chk = $sv ? !empty($sv['fail_on_absent']) : true;
                        ?>
                            <tr class="em-row" data-sid="<?php echo $sid; ?>">
                                <td class="text-center">
                                    <input type="checkbox" class="form-check-input em-inc" name="include_sub[]" value="<?php echo $sid; ?>" <?php echo $is_checked ? 'checked' : ''; ?>>
                                </td>
                                <td class="fw-semibold">
                                    <?php echo emv($sub['subject_name']); ?>
                                    <?php if (!empty($sub['subject_code'])): ?><span class="text-muted small">(<?php echo emv($sub['subject_code']); ?>)</span><?php endif; ?>
                                </td>
                                <td><input type="number" step="0.01" min="0" name="full_mark[<?php echo $sid; ?>]" class="form-control form-control-sm em-fm" value="<?php echo emv($fm_val); ?>"></td>
                                <td><input type="number" step="0.01" min="0" name="pass_mark[<?php echo $sid; ?>]" class="form-control form-control-sm em-pm" value="<?php echo emv($pm_val); ?>"></td>
                                <?php foreach ($exam_parts as $ep):
                                    $pid = (int) $ep['id'];
                                    $pv = ($sv && isset($sv['parts'][$pid])) ? (float) $sv['parts'][$pid] : 0;
                                ?>
                                    <td><input type="number" step="0.01" min="0" name="parts[<?php echo $sid; ?>][<?php echo $pid; ?>]" class="form-control form-control-sm text-center em-part" value="<?php echo emv($pv); ?>"></td>
                                <?php endforeach; ?>
                                <td class="text-center"><span class="badge bg-secondary em-status">—</span></td>
                                <td class="text-center"><input type="checkbox" class="form-check-input" name="pass_individual[<?php echo $sid; ?>]" value="1" <?php echo $pi_chk ? 'checked' : ''; ?>></td>
                                <td class="text-center"><input type="checkbox" class="form-check-input" name="fail_on_absent[<?php echo $sid; ?>]" value="1" <?php echo $fa_chk ? 'checked' : ''; ?>></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-3">
                <div id="emSummary" class="small fw-semibold"></div>
                <div>
                    <button type="submit" name="save_exam_model" id="emSaveBtn" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Exam Model
                    </button>
                    <a href="index.php?page=exam_models" class="btn btn-danger px-4 fw-bold ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>

    <script>
    (function () {
        var checkAll = document.getElementById('emCheckAll');
        var saveBtn  = document.getElementById('emSaveBtn');
        var summary  = document.getElementById('emSummary');

        function recalcRow(tr) {
            var inc = tr.querySelector('.em-inc').checked;
            var badge = tr.querySelector('.em-status');
            if (!inc) {
                tr.classList.add('table-light', 'text-muted');
                badge.className = 'badge bg-light text-muted border em-status';
                badge.textContent = 'Skipped';
                return { inc: false, ok: true };
            }
            tr.classList.remove('table-light', 'text-muted');
            var fm = parseFloat(tr.querySelector('.em-fm').value) || 0;
            var sum = 0;
            var hasNeg = false;
            var hasPos = false;
            tr.querySelectorAll('.em-part').forEach(function (inp) {
                var v = parseFloat(inp.value) || 0;
                if (v < 0) hasNeg = true;
                if (v > 0) hasPos = true;
                sum += v;
            });
            sum = Math.round(sum * 100) / 100;
            fm = Math.round(fm * 100) / 100;
            var ok = (!hasNeg && hasPos && fm > 0 && Math.abs(sum - fm) <= 0.001);
            if (ok) {
                badge.className = 'badge bg-success em-status';
                badge.textContent = sum + ' = ' + fm + ' ✓';
            } else {
                badge.className = 'badge bg-danger em-status';
                badge.textContent = sum + ' ≠ ' + fm;
            }
            return { inc: true, ok: ok };
        }

        function recalcAll() {
            var incCount = 0, badCount = 0;
            document.querySelectorAll('#emSubTable .em-row').forEach(function (tr) {
                var r = recalcRow(tr);
                if (r.inc) {
                    incCount++;
                    if (!r.ok) badCount++;
                }
            });
            if (incCount === 0) {
                summary.innerHTML = '<span class="text-danger">কমপক্ষে ১টি Subject নির্বাচন করুন।</span>';
            } else if (badCount > 0) {
                summary.innerHTML = '<span class="text-danger"><i class="fa-solid fa-triangle-exclamation me-1"></i>' + badCount + ' টি Subject-এ পার্টগুলোর যোগফল Full Mark-এর সমান নয় — মিলিয়ে তারপর সেভ করুন।</span>';
            } else {
                summary.innerHTML = '<span class="text-success"><i class="fa-solid fa-circle-check me-1"></i>' + incCount + ' টি Subject যাচাইকৃত (Total = Full Mark)!</span>';
            }
            if (saveBtn) {
                saveBtn.disabled = (incCount === 0 || badCount > 0);
            }
        }

        document.querySelectorAll('#emSubTable input').forEach(function (inp) {
            inp.addEventListener('input', recalcAll);
            inp.addEventListener('change', recalcAll);
        });
        if (checkAll) {
            checkAll.addEventListener('change', function () {
                document.querySelectorAll('#emSubTable .em-inc').forEach(function (chk) { chk.checked = checkAll.checked; });
                recalcAll();
            });
        }
        recalcAll();
    })();
    </script>

<?php else: ?>
    <?php
    $models_st = $pdo->prepare(
        "SELECT m.*, c.class_name,
                (SELECT COUNT(*) FROM exam_model_subjects ms WHERE ms.model_id = m.id) AS subject_count,
                (SELECT COUNT(*) FROM exam_terms t WHERE t.exam_model_id = m.id) AS term_count
         FROM exam_models m
         LEFT JOIN academic_classes c ON c.id = m.class_id
         WHERE m.session_id = ?
         ORDER BY c.rank ASC, m.id DESC"
    );
    $models_st->execute([$current_session_id]);
    $models = $models_st->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <div class="card-custom">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
            <div>
                <h5 class="mb-1 fw-bold" style="color:#1e3a8a;">
                    <i class="fa-solid fa-cubes me-1"></i> Exam Models (Session: <?php echo emv($current_session_name); ?>)
                </h5>
                <div class="small text-muted">অসংখ্য রিসিউজেবল Exam Model তৈরি করুন — প্রতিটি Subject-এ পার্টগুলোর যোগফল Full Mark-এর সমান হলেই সেভ হবে।</div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="index.php?page=result_exam_terms" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-calendar-check me-1"></i> Exam Terms</a>
                <?php if ($can_add): ?>
                    <a href="index.php?page=exam_models&view=add" class="btn btn-sm btn-success fw-semibold"><i class="fa-solid fa-plus me-1"></i> Create Exam Model</a>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($em_msg): ?><div class="alert alert-success py-2"><?php echo emv($em_msg); ?></div><?php endif; ?>
        <?php if ($em_err): ?><div class="alert alert-danger py-2"><?php echo emv($em_err); ?></div><?php endif; ?>

        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;">SL</th>
                        <th>Model Name</th>
                        <th>Class</th>
                        <th class="text-center">Subjects</th>
                        <th class="text-center">Assigned Terms</th>
                        <th class="text-center">Status</th>
                        <th style="min-width:240px;">Apply to Term (1-Click Sync)</th>
                        <th style="width:155px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$models): ?>
                        <tr>
                            <td colspan="8" class="text-center text-muted py-4">
                                এখনো কোনো Exam Model তৈরি হয়নি। উপরে <strong>Create Exam Model</strong> বাটনে ক্লিক করে প্রথম মডেলটি তৈরি করুন।
                            </td>
                        </tr>
                    <?php else: $i = 1; foreach ($models as $m): ?>
                        <tr>
                            <td><?php echo $i++; ?></td>
                            <td>
                                <div class="fw-bold"><?php echo emv($m['model_name']); ?></div>
                                <?php if (!empty($m['description'])): ?><div class="small text-muted"><?php echo emv($m['description']); ?></div><?php endif; ?>
                            </td>
                            <td><span class="badge bg-info text-dark"><?php echo emv($m['class_name'] ?? '—'); ?></span></td>
                            <td class="text-center"><span class="badge bg-success"><?php echo (int) $m['subject_count']; ?> Verified</span></td>
                            <td class="text-center"><?php echo (int) $m['term_count']; ?></td>
                            <td class="text-center">
                                <span class="badge <?php echo $m['status'] === 'Active' ? 'bg-primary' : 'bg-secondary'; ?>"><?php echo emv($m['status']); ?></span>
                            </td>
                            <td>
                                <?php if ($can_edit && $exam_terms): ?>
                                    <form method="POST" action="index.php?page=exam_models" class="d-flex gap-1">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="model_id" value="<?php echo (int) $m['id']; ?>">
                                        <select name="term_id" class="form-select form-select-sm" required>
                                            <option value="">-- Term --</option>
                                            <?php foreach ($exam_terms as $et): ?>
                                                <option value="<?php echo (int) $et['id']; ?>"><?php echo emv($et['term_name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="apply_model_to_term" class="btn btn-sm btn-outline-success text-nowrap" onclick="return confirm('এই Model-এর সাবজেক্ট ও মার্কস নির্বাচিত Term-এর Assign Exams-এ সিঙ্ক হবে। চালিয়ে যাবেন?');">
                                            <i class="fa-solid fa-bolt"></i> Apply
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap">
                                <?php if ($can_edit): ?>
                                    <a href="index.php?page=exam_models&view=edit&id=<?php echo (int) $m['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit"><i class="fa-solid fa-pen"></i></a>
                                <?php endif; ?>
                                <?php if ($can_add): ?>
                                    <form method="POST" action="index.php?page=exam_models" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                                        <button type="submit" name="duplicate_model" class="btn btn-sm btn-outline-secondary" title="Duplicate"><i class="fa-solid fa-copy"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($can_edit): ?>
                                    <form method="POST" action="index.php?page=exam_models" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                                        <button type="submit" name="toggle_model_status" class="btn btn-sm btn-outline-warning" title="Toggle Status"><i class="fa-solid fa-power-off"></i></button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($can_delete): ?>
                                    <form method="POST" action="index.php?page=exam_models" class="d-inline" onsubmit="return confirm('এই Exam Model মুছে ফেলবেন?');">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $m['id']; ?>">
                                        <button type="submit" name="delete_model" class="btn btn-sm btn-outline-danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
