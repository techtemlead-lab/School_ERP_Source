<?php
// admin/result_summary_report.php - Result Module > Result Reports > Result Summary Report
// School-wide Class & Gender-wise Grade Distribution Summary:
// Class | Total (All/Boys/Girls) | Present (All/Boys/Girls) | Absent (All/Boys/Girls) | A+ | A | A- | B | C | D | F | Remark

require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('result')) {
    echo '<div class="alert alert-warning mt-3">Result module is disabled for this institution.</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'result_summary_report');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'result_summary_report')) {
    include __DIR__ . '/access_denied.php';
    return;
}

require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/class_scope_filter.php';

// Safe auto-create exam_attendance_subject if not yet visited
$pdo->exec(
    "CREATE TABLE IF NOT EXISTS exam_attendance_subject (
        id INT AUTO_INCREMENT PRIMARY KEY,
        session_id INT NOT NULL,
        term_id INT NOT NULL,
        part_id INT NOT NULL,
        subject_id INT NOT NULL,
        class_id INT NOT NULL,
        shift_id INT NOT NULL,
        section_id INT NOT NULL,
        student_id INT NOT NULL,
        status ENUM('Present','Absent') NOT NULL DEFAULT 'Absent',
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_att (term_id, part_id, subject_id, student_id),
        KEY idx_lookup (class_id, shift_id, section_id, term_id, part_id, subject_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

function rsr_e($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

function rsr_empty_bucket(): array
{
    $b = [];
    foreach (['total', 'present', 'absent', 'A+', 'A', 'A-', 'B', 'C', 'D', 'F'] as $k) {
        $b[$k] = ['all' => 0, 'boys' => 0, 'girls' => 0];
    }
    return $b;
}

function rsr_inc(array &$bucket, string $key, string $gender_key): void
{
    if (!isset($bucket[$key])) {
        return;
    }
    $bucket[$key]['all']++;
    if ($gender_key === 'boys' || $gender_key === 'girls') {
        $bucket[$key][$gender_key]++;
    }
}

$current_session    = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;

$institute = $pdo->query("SELECT institute_name, logo_path, phone_number FROM institute_settings WHERE id = 1")->fetch();
$rsr_bid   = branch_current_id();
if ($rsr_bid !== null) {
    $bs = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bs->execute([$rsr_bid]);
    $branch = $bs->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$addr_line = $branch
    ? trim(($branch['address'] ?? '') . (!empty($branch['city']) ? ', ' . $branch['city'] : '') . (!empty($branch['zip_code']) ? '-' . $branch['zip_code'] : ''))
    : '';
$inst_display_name = ($branch['branch_name'] ?? null) ?: ($institute['institute_name'] ?? '');
$inst_phone        = $branch['phone'] ?? ($institute['phone_number'] ?? '');

$sessions  = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$shifts    = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY shift_name ASC")->fetchAll();
$all_terms = $pdo->query("SELECT id, session_id, term_name FROM exam_terms WHERE status = 'Active' ORDER BY rank ASC")->fetchAll();
$all_parts = $pdo->query("SELECT id, session_id, part_name FROM exam_parts WHERE status = 'Active' ORDER BY rank ASC")->fetchAll();

try {
    $mediums = $pdo->query("SELECT id, medium_name FROM academic_mediums WHERE status = 'Active' ORDER BY id ASC")->fetchAll();
} catch (Throwable $e) {
    $mediums = [];
}

try {
    $classes = $pdo->query(
        "SELECT id, class_name, has_group, COALESCE(medium_id, 0) AS medium_id
         FROM academic_classes
         WHERE status = 'Active'
         ORDER BY rank ASC, class_name ASC"
    )->fetchAll();
} catch (Throwable $e) {
    $classes = $pdo->query(
        "SELECT id, class_name, has_group, 0 AS medium_id
         FROM academic_classes
         WHERE status = 'Active'
         ORDER BY rank ASC, class_name ASC"
    )->fetchAll();
}

if (function_exists('ct_scope_active') && ct_scope_active()) {
    $classes   = ct_scope_filter_classes($classes);
    $all_terms = ct_scope_published_terms($pdo, $all_terms);
}

$searched     = isset($_GET['search_result']);
$f_session_id = (int) ($_GET['session_id'] ?? $current_session_id);
$f_term_id    = (int) ($_GET['term_id'] ?? 0);
$f_part_id    = (int) ($_GET['part_id'] ?? 0);
$f_shift_id   = (int) ($_GET['shift_id'] ?? 0);
$f_medium_id  = (int) ($_GET['medium_id'] ?? 0);

$terms = array_values(array_filter($all_terms, fn($t) => (int) $t['session_id'] === $f_session_id));
$parts = array_values(array_filter($all_parts, fn($p) => (int) $p['session_id'] === $f_session_id));
if (function_exists('ct_scope_active') && ct_scope_active()) {
    ct_scope_sanitize_get(array_map(fn($t) => (int) $t['id'], $terms));
}

$session_name = '';
$term_name    = '';
$part_name    = '';
$shift_name   = 'All Shifts';
$medium_name  = 'All Mediums';
$summary_rows = [];
$grand_totals = rsr_empty_bucket();
$grade_bands  = [];

if ($searched && $f_session_id > 0 && $f_term_id > 0) {
    $one = function (string $sql, int $id) use ($pdo) {
        $s = $pdo->prepare($sql);
        $s->execute([$id]);
        return $s->fetchColumn() ?: '';
    };
    $session_name = $one("SELECT session_name FROM academic_sessions WHERE id = ?", $f_session_id) ?: date('Y');
    $term_name    = $one("SELECT term_name FROM exam_terms WHERE id = ?", $f_term_id);
    $part_name    = $f_part_id ? $one("SELECT part_name FROM exam_parts WHERE id = ?", $f_part_id) : '';
    if ($f_shift_id > 0) {
        $shift_name = $one("SELECT shift_name FROM academic_shifts WHERE id = ?", $f_shift_id) ?: 'All Shifts';
    }
    if ($f_medium_id > 0) {
        try {
            $medium_name = $one("SELECT medium_name FROM academic_mediums WHERE id = ?", $f_medium_id) ?: 'All Mediums';
        } catch (Throwable $e) {
            $medium_name = 'All Mediums';
        }
    }

    $gs = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
    $gs->execute([$f_session_id]);
    $grade_bands = $gs->fetchAll();

    $target_classes = $f_medium_id > 0
        ? array_values(array_filter($classes, fn($c) => (int) ($c['medium_id'] ?? 0) === $f_medium_id))
        : $classes;

    $metrics = ['total', 'present', 'absent', 'A+', 'A', 'A-', 'B', 'C', 'D', 'F'];

    foreach ($target_classes as $cls) {
        $cid = (int) $cls['id'];
        $has_group = !empty($cls['has_group']);

        $where  = [rc_student_active_or_promoted_sql('s'), 's.session_id = ?', 's.class_id = ?'];
        $params = [$f_session_id, $cid];
        if ($f_shift_id > 0) {
            $where[]  = 's.shift_id = ?';
            $params[] = $f_shift_id;
        }
        branch_apply_filter($where, $params, 's.branch_id');
        if (function_exists('ct_scope_active') && ct_scope_active()) {
            ct_scope_apply_where($where, 's');
        }

        $st = $pdo->prepare(
            "SELECT s.id, COALESCE(s.group_id, 0) AS group_id, s.gender, s.religion
             FROM students s
             WHERE " . implode(' AND ', $where)
        );
        $st->execute($params);
        $stu_list = $st->fetchAll();
        if (!$stu_list) {
            continue;
        }

        // Cache subject definitions per group_id within this class
        $defs_by_group = [];
        $all_subj_ids  = [];
        $group_ids = $has_group
            ? array_values(array_unique(array_map(fn($s) => (int) $s['group_id'], $stu_list)))
            : [0];
        if (!in_array(0, $group_ids, true)) {
            $group_ids[] = 0;
        }
        foreach ($group_ids as $gid) {
            $defs = rc_get_subject_defs($pdo, $cid, $f_term_id, $f_part_id, $gid);
            $defs_by_group[$gid] = $defs;
            foreach (array_keys($defs) as $sid) {
                $all_subj_ids[$sid] = (int) $sid;
            }
        }
        $all_subj_ids = array_values($all_subj_ids);

        $marks_all = [];
        $att_all   = [];
        if ($all_subj_ids) {
            $stu_ids = array_column($stu_list, 'id');
            $in_subj = implode(',', array_fill(0, count($all_subj_ids), '?'));
            $in_stu  = implode(',', array_fill(0, count($stu_ids), '?'));

            $mk_sql    = "SELECT student_id, subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND subject_id IN ($in_subj) AND student_id IN ($in_stu)";
            $mk_params = array_merge([$f_term_id], $all_subj_ids, $stu_ids);
            if ($f_part_id > 0) {
                $mk_sql    .= " AND part_id = ?";
                $mk_params[] = $f_part_id;
            }
            $mk = $pdo->prepare($mk_sql);
            $mk->execute($mk_params);
            foreach ($mk->fetchAll() as $r) {
                $marks_all[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['part_id']] = $r['marks_obtained'];
            }

            $at_sql    = "SELECT student_id, subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND subject_id IN ($in_subj) AND student_id IN ($in_stu)";
            $at_params = array_merge([$f_term_id], $all_subj_ids, $stu_ids);
            if ($f_part_id > 0) {
                $at_sql    .= " AND part_id = ?";
                $at_params[] = $f_part_id;
            }
            $at = $pdo->prepare($at_sql);
            $at->execute($at_params);
            foreach ($at->fetchAll() as $r) {
                $att_all[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['part_id']] = $r['status'];
            }

            if ((int) $f_part_id === 0 && !empty($defs_by_group[0])) {
                $rsr_prep = rc_apply_term_monthly_and_composition(
                    $pdo,
                    (int) $cid,
                    (int) $f_term_id,
                    0,
                    $defs_by_group[0],
                    $marks_all,
                    $att_all,
                    array_map('intval', $stu_ids)
                );
                $marks_all = $rsr_prep['marks'];
                $att_all   = $rsr_prep['att'];
                foreach ($group_ids as $gid_p) {
                    $defs_by_group[$gid_p] = rc_filter_defs_by_group($rsr_prep['defs'], (int) $gid_p);
                }
            }
        }

        $bucket = rsr_empty_bucket();
        $has_any_defs = false;

        foreach ($stu_list as $stu) {
            $sid_stu = (int) $stu['id'];
            $gid     = $has_group ? (int) $stu['group_id'] : 0;
            $defs    = !empty($defs_by_group[$gid]) ? $defs_by_group[$gid] : ($defs_by_group[0] ?? []);
            if ($defs) {
                $has_any_defs = true;
            }

            $g_raw = strtolower(trim((string) ($stu['gender'] ?? '')));
            if (in_array($g_raw, ['male', 'm', 'boy', 'boys'], true)) {
                $g_key = 'boys';
            } elseif (in_array($g_raw, ['female', 'f', 'girl', 'girls'], true)) {
                $g_key = 'girls';
            } else {
                $g_key = 'other';
            }

            rsr_inc($bucket, 'total', $g_key);

            $stu_marks = $marks_all[$sid_stu] ?? [];
            $stu_att   = $att_all[$sid_stu] ?? [];

            // Determine Present vs Absent: Present if at least 1 main mark recorded or at least 1 main Present attendance
            $has_mark = false;
            foreach ($stu_marks as $by_part) {
                foreach ($by_part as $mp_id => $val) {
                    if ((int) $mp_id <= -1000) { continue; }
                    if ($val !== null && $val !== '') {
                        $has_mark = true;
                        break 2;
                    }
                }
            }
            $has_present_att = false;
            foreach ($stu_att as $by_part) {
                foreach ($by_part as $mp_id => $st_val) {
                    if ((int) $mp_id <= -1000) { continue; }
                    if ($st_val === 'Present') {
                        $has_present_att = true;
                        break 2;
                    }
                }
            }

            if (!$defs || (!$has_mark && !$has_present_att)) {
                rsr_inc($bucket, 'absent', $g_key);
                continue;
            }

            rsr_inc($bucket, 'present', $g_key);

            $excl = rc_excluded_subjects($pdo, $defs, $f_term_id, $sid_stu);
            $res  = rc_student_result($defs, $stu_marks, $stu_att, $grade_bands, $excl);

            if (!empty($res['overall_fail'])) {
                rsr_inc($bucket, 'F', $g_key);
            } else {
                $gl = strtoupper(trim((string) ($res['overall_gl'] ?? 'F')));
                if (!isset($bucket[$gl])) {
                    $gl = 'F';
                }
                rsr_inc($bucket, $gl, $g_key);
            }
        }

        $pass_cnt = $bucket['present']['all'] - $bucket['F']['all'];
        $pass_pct = $bucket['present']['all'] > 0 ? round(($pass_cnt / $bucket['present']['all']) * 100, 1) : 0.0;
        $remark   = !$has_any_defs
            ? 'No subjects assigned'
            : ($bucket['present']['all'] === 0 ? 'No marks' : ('Pass: ' . $pass_cnt . ' (' . $pass_pct . '%)'));

        $summary_rows[] = [
            'class_name' => $cls['class_name'],
            'bucket'     => $bucket,
            'remark'     => $remark,
        ];

        foreach ($metrics as $mk_key) {
            $grand_totals[$mk_key]['all']   += $bucket[$mk_key]['all'];
            $grand_totals[$mk_key]['boys']  += $bucket[$mk_key]['boys'];
            $grand_totals[$mk_key]['girls'] += $bucket[$mk_key]['girls'];
        }
    }
}

$grade_cols = [
    'total'   => ['label' => 'Total',   'bg' => '#e2e8f0'],
    'present' => ['label' => 'Present', 'bg' => '#dbeafe'],
    'absent'  => ['label' => 'Absent',  'bg' => '#fef3c7'],
    'A+'      => ['label' => 'A+',      'bg' => '#dcfce7'],
    'A'       => ['label' => 'A',       'bg' => '#dcfce7'],
    'A-'      => ['label' => 'A-',      'bg' => '#ecfccb'],
    'B'       => ['label' => 'B',       'bg' => '#f0fdf4'],
    'C'       => ['label' => 'C',       'bg' => '#f8fafc'],
    'D'       => ['label' => 'D',       'bg' => '#fff7ed'],
    'F'       => ['label' => 'F',       'bg' => '#fee2e2'],
];
?>
<style>
    @media print {
        @page { size: A4 landscape; margin: 7mm 7mm 14mm 7mm; }
        html, body { background: #fff !important; }
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, .alert, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { box-shadow: none !important; border: none !important; padding: 0 0 14mm 0 !important; margin: 0 !important; }
        .table-responsive { overflow: visible !important; }
        .rsr-table th, .rsr-table td { font-size: 9px !important; padding: 2px 3px !important; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
    .rsr-header { text-align: center; margin-bottom: 10px; }
    .rsr-header-brand { display: inline-flex; align-items: center; gap: 12px; justify-content: center; }
    .rsr-header-brand img { max-height: 54px; width: auto; }
    .rsr-header h4 { font-weight: 800; color: #14532d; margin-bottom: 2px; }
    .rsr-header p { margin: 0; font-size: 12.5px; color: #475569; }
    .rsr-meta-bar { width: 100%; border-collapse: collapse; margin: 8px 0 10px; font-size: 12.5px; }
    .rsr-meta-bar td { border: 1px solid #cbd5e1; padding: 5px 10px; background: #f8fafc; text-align: center; }
    .rsr-meta-bar .lbl { font-weight: 700; color: #1e293b; }
    .rsr-table th, .rsr-table td { font-size: 11px; text-align: center; vertical-align: middle; border: 1px solid #94a3b8; padding: 4px 4px; white-space: nowrap; }
    .rsr-table td.rsr-class { text-align: left; font-weight: 700; color: #0f172a; padding-left: 7px; }
    .rsr-table td.rsr-sub-g { color: #475569; font-size: 10.5px; }
    .rsr-table td.rsr-all { font-weight: 700; color: #0f172a; }
    .rsr-sign { display: flex; justify-content: space-around; margin-top: 12px; font-size: 13px; break-inside: avoid; page-break-inside: avoid; }
    .rsr-sign div { margin-top: 54px; border-top: 1px solid #333; padding-top: 4px; min-width: 170px; text-align: center; }
</style>

<div class="card-custom no-print">
    <form method="GET" action="index.php">
        <input type="hidden" name="page" value="result_summary_report">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-bold">Session <span class="text-danger">*</span></label>
                <select name="session_id" id="rsrSession" class="form-select" required onchange="rsrFilterBySession()">
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session_id === (int) $s['id'] ? 'selected' : ''; ?>><?php echo rsr_e($s['session_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Exam Term <span class="text-danger">*</span></label>
                <select name="term_id" id="rsrTerm" class="form-select" required>
                    <option value="">Select Term</option>
                    <?php foreach ($all_terms as $t): $t_sid = (int) ($t['session_id'] ?? $f_session_id); ?>
                        <option value="<?php echo (int) $t['id']; ?>" data-session="<?php echo $t_sid; ?>" <?php echo $f_term_id === (int) $t['id'] ? 'selected' : ''; ?> <?php echo ($f_session_id > 0 && $t_sid !== $f_session_id) ? 'hidden' : ''; ?>>
                            <?php echo rsr_e($t['term_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Part</label>
                <select name="part_id" id="rsrPart" class="form-select">
                    <option value="0">All Parts</option>
                    <?php foreach ($all_parts as $p): $p_sid = (int) $p['session_id']; ?>
                        <option value="<?php echo (int) $p['id']; ?>" data-session="<?php echo $p_sid; ?>" <?php echo $f_part_id === (int) $p['id'] ? 'selected' : ''; ?> <?php echo ($f_session_id > 0 && $p_sid !== $f_session_id) ? 'hidden' : ''; ?>>
                            <?php echo rsr_e($p['part_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Shift</label>
                <select name="shift_id" class="form-select">
                    <option value="0">All Shifts</option>
                    <?php foreach ($shifts as $sh): ?>
                        <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift_id === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo rsr_e($sh['shift_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-bold">Medium</label>
                <select name="medium_id" class="form-select">
                    <option value="0">All Mediums</option>
                    <?php foreach ($mediums as $m): ?>
                        <option value="<?php echo (int) $m['id']; ?>" <?php echo $f_medium_id === (int) $m['id'] ? 'selected' : ''; ?>><?php echo rsr_e($m['medium_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <hr>
        <div class="text-end">
            <button type="submit" name="search_result" value="1" class="btn btn-success fw-bold"><i class="fa-solid fa-magnifying-glass me-1"></i>Generate Summary</button>
            <a href="index.php?page=result_summary_report" class="btn btn-outline-danger fw-bold"><i class="fa-solid fa-xmark me-1"></i>Reset</a>
        </div>
    </form>
</div>

<?php if ($searched && $f_term_id > 0): ?>
    <?php if (empty($grade_bands)): ?>
        <div class="alert alert-warning mt-3 no-print">
            No Grade Points configured for this session. Please configure <a href="index.php?page=result_grade_points">Grade Points</a> first.
        </div>
    <?php elseif (empty($summary_rows)): ?>
        <div class="card-custom mt-3">
            <p class="text-muted text-center m-0">No active students found for the selected filter criteria.</p>
        </div>
    <?php else: ?>
        <?php
            $gt_pass = $grand_totals['present']['all'] - $grand_totals['F']['all'];
            $gt_pct  = $grand_totals['present']['all'] > 0 ? round(($gt_pass / $grand_totals['present']['all']) * 100, 1) : 0.0;
        ?>
        <div class="card-custom mt-3">
            <div class="d-flex justify-content-end mb-2 no-print">
                <button type="button" class="btn btn-primary fw-bold" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print Result Summary</button>
            </div>

            <div class="rsr-header">
                <div class="rsr-header-brand">
                    <?php if (!empty($institute['logo_path'])): ?>
                        <img src="../<?php echo rsr_e($institute['logo_path']); ?>" alt="School Crest">
                    <?php endif; ?>
                    <div>
                        <h4><?php echo rsr_e($inst_display_name); ?></h4>
                        <?php if ($addr_line !== ''): ?><p><?php echo rsr_e($addr_line); ?></p><?php endif; ?>
                        <?php if ($inst_phone !== ''): ?><p>Phone: <?php echo rsr_e($inst_phone); ?></p><?php endif; ?>
                    </div>
                </div>
                <div class="mt-2">
                    <?php echo dt_ribbon_badge('Result Summary', '#15803d', '#ffffff'); ?>
                </div>
            </div>

            <table class="rsr-meta-bar">
                <tr>
                    <td><span class="lbl">Shift :</span> <?php echo rsr_e($shift_name); ?></td>
                    <td><span class="lbl">Medium :</span> <?php echo rsr_e($medium_name); ?></td>
                    <td><span class="lbl">Exam :</span> <?php echo rsr_e($term_name); ?><?php echo $part_name !== '' ? ' (' . rsr_e($part_name) . ')' : ''; ?></td>
                    <td><span class="lbl">Year :</span> <?php echo rsr_e($session_name); ?></td>
                </tr>
            </table>

            <div class="table-responsive">
                <table class="table table-bordered align-middle m-0 rsr-table">
                    <thead>
                        <tr>
                            <th rowspan="2" style="background:#e2e8f0;min-width:95px;">Class</th>
                            <?php foreach ($grade_cols as $gk => $gmeta): ?>
                                <th colspan="3" style="background:<?php echo rsr_e($gmeta['bg']); ?>;"><?php echo rsr_e($gmeta['label']); ?></th>
                            <?php endforeach; ?>
                            <th rowspan="2" style="background:#e2e8f0;min-width:110px;">Remark</th>
                        </tr>
                        <tr>
                            <?php foreach ($grade_cols as $gk => $gmeta): ?>
                                <th style="background:<?php echo rsr_e($gmeta['bg']); ?>;">All</th>
                                <th style="background:<?php echo rsr_e($gmeta['bg']); ?>;">Boys</th>
                                <th style="background:<?php echo rsr_e($gmeta['bg']); ?>;">Girls</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary_rows as $sr): $b = $sr['bucket']; ?>
                            <tr>
                                <td class="rsr-class"><?php echo rsr_e($sr['class_name']); ?></td>
                                <?php foreach ($grade_cols as $gk => $gmeta): ?>
                                    <td class="rsr-all"><?php echo (int) $b[$gk]['all']; ?></td>
                                    <td class="rsr-sub-g"><?php echo (int) $b[$gk]['boys']; ?></td>
                                    <td class="rsr-sub-g"><?php echo (int) $b[$gk]['girls']; ?></td>
                                <?php endforeach; ?>
                                <td class="text-start small fw-semibold"><?php echo rsr_e($sr['remark']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold" style="background:#f1f5f9;">
                            <td class="text-end">Grand Total</td>
                            <?php foreach ($grade_cols as $gk => $gmeta): ?>
                                <td><?php echo (int) $grand_totals[$gk]['all']; ?></td>
                                <td><?php echo (int) $grand_totals[$gk]['boys']; ?></td>
                                <td><?php echo (int) $grand_totals[$gk]['girls']; ?></td>
                            <?php endforeach; ?>
                            <td class="text-start small">Pass: <?php echo (int) $gt_pass; ?> (<?php echo $gt_pct; ?>%)</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="rsr-sign">
                <div>Exam Controller</div>
                <div>Head Master / Principal</div>
            </div>
            <?php
            $rsr_show_pow = true;
            try {
                if ($pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch()) {
                    rc_ensure_result_settings_schema($pdo);
                    $v = $pdo->query("SELECT show_powered_by FROM exam_result_settings WHERE id = 1")->fetchColumn();
                    if ($v !== false) { $rsr_show_pow = ((int) $v === 1); }
                }
            } catch (Throwable $e) {}
            echo erp_render_powered_by_block([
                'surface'     => 'report_card',
                'school_pref' => $rsr_show_pow,
                'size'        => 'full',
                'fixed_print' => true,
                'print_only'  => true,
            ]);
            ?>
        </div>
    <?php endif; ?>
<?php endif; ?>
<script>
function rsrFilterBySession() {
    var sid = document.getElementById('rsrSession').value;
    ['rsrTerm', 'rsrPart'].forEach(function (id) {
        var sel = document.getElementById(id);
        if (!sel) return;
        Array.from(sel.options).forEach(function (opt) {
            if (!opt.value || opt.value === '0') { opt.hidden = false; return; }
            opt.hidden = !!sid && opt.dataset.session !== sid;
        });
        var cur = sel.options[sel.selectedIndex];
        if (cur && cur.hidden) { sel.value = id === 'rsrPart' ? '0' : ''; }
    });
}
rsrFilterBySession();
</script>
