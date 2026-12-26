<?php
/**
 * admin/result_view_marks.php
 * Result Module > Marks Entry > View Marks
 * Bulk read-only viewer for entered marks across all active subjects & exam parts
 * for a selected Class / Shift / Section / Exam Term. Highlights missing (not entered)
 * cells in warm amber and Absent students in soft red.
 */

if (!function_exists('vm_e')) {
    function vm_e($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('vm_fmt_num')) {
    function vm_fmt_num($v): string
    {
        $n = (float) $v;
        return rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}

// Auto-create exam_attendance_subject safely if not created yet
try {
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
} catch (Throwable $e) {
    // non-fatal
}

$sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY is_current_session DESC, id DESC")->fetchAll(PDO::FETCH_ASSOC);
$default_session_id = 0;
foreach ($sessions as $ss) {
    if (!empty($ss['is_current_session'])) {
        $default_session_id = (int) $ss['id'];
        break;
    }
}
if ($default_session_id <= 0 && $sessions) {
    $default_session_id = (int) $sessions[0]['id'];
}

$f_session_id = isset($_GET['session_id']) && (int) $_GET['session_id'] > 0 ? (int) $_GET['session_id'] : $default_session_id;
$f_class_id   = (int) ($_GET['class_id'] ?? 0);
$f_shift_id   = (int) ($_GET['shift_id'] ?? 0);
$f_section_id = (int) ($_GET['section_id'] ?? 0);
$f_term_id    = (int) ($_GET['term_id'] ?? 0);
$f_subject_id = (int) ($_GET['subject_id'] ?? 0);
$f_part_id    = (int) ($_GET['part_id'] ?? 0);
$do_view      = isset($_GET['view_marks']) || ($f_class_id > 0 && $f_shift_id > 0 && $f_section_id > 0 && $f_term_id > 0);

// Dropdown data
$classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$shifts  = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status='Active' ORDER BY shift_name ASC")->fetchAll(PDO::FETCH_ASSOC);

$sections = [];
if ($f_class_id > 0 && $f_shift_id > 0) {
    $sec_w = ['class_id=?', 'shift_id=?', "status='Active'"];
    $sec_p = [$f_class_id, $f_shift_id];
    if (function_exists('branch_apply_filter')) {
        branch_apply_filter($sec_w, $sec_p);
    }
    $sec_stmt = $pdo->prepare("SELECT id, section_name FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
    $sec_stmt->execute($sec_p);
    $sections = $sec_stmt->fetchAll(PDO::FETCH_ASSOC);
}
if ($f_section_id > 0 && !in_array($f_section_id, array_map(static fn($r) => (int) $r['id'], $sections), true)) {
    $f_section_id = 0;
}

$terms_stmt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id=? AND status='Active' ORDER BY rank ASC, id ASC");
$terms_stmt->execute([$f_session_id]);
$terms = $terms_stmt->fetchAll(PDO::FETCH_ASSOC);
if ($f_term_id > 0 && !in_array($f_term_id, array_map(static fn($r) => (int) $r['id'], $terms), true)) {
    $f_term_id = 0;
}

require_once __DIR__ . '/../config/report_card_helpers.php';

$parts_stmt = $pdo->prepare("SELECT id, part_name, COALESCE(part_short_name, '') AS part_short_name FROM exam_parts WHERE session_id=? AND status='Active' ORDER BY rank ASC, id ASC");
$parts_stmt->execute([$f_session_id]);
$parts_raw = $parts_stmt->fetchAll(PDO::FETCH_ASSOC);
$parts = rc_filter_assignable_parts($pdo, $parts_raw, $f_term_id, $f_class_id, $f_subject_id, ($f_class_id > 0 && $f_term_id > 0));
if ($f_part_id > 0 && !in_array($f_part_id, array_map(static fn($r) => (int) $r['id'], $parts), true)) {
    $f_part_id = 0;
}

$subjects_dd = [];
if ($f_class_id > 0) {
    $sub_stmt = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id=? AND status='Active' ORDER BY sort_order ASC, id ASC");
    $sub_stmt->execute([$f_class_id]);
    $subjects_dd = $sub_stmt->fetchAll(PDO::FETCH_ASSOC);
}
if ($f_subject_id > 0 && !in_array($f_subject_id, array_map(static fn($r) => (int) $r['id'], $subjects_dd), true)) {
    $f_subject_id = 0;
}

// Lookup display labels
$lbl_session = '';
foreach ($sessions as $ss) { if ((int) $ss['id'] === $f_session_id) { $lbl_session = (string) $ss['session_name']; break; } }
$lbl_class = '';
foreach ($classes as $cc) { if ((int) $cc['id'] === $f_class_id) { $lbl_class = (string) $cc['class_name']; break; } }
$lbl_shift = '';
foreach ($shifts as $sh) { if ((int) $sh['id'] === $f_shift_id) { $lbl_shift = (string) $sh['shift_name']; break; } }
$lbl_section = '';
foreach ($sections as $sc) { if ((int) $sc['id'] === $f_section_id) { $lbl_section = (string) $sc['section_name']; break; } }
$lbl_term = '';
foreach ($terms as $tt) { if ((int) $tt['id'] === $f_term_id) { $lbl_term = (string) $tt['term_name']; break; } }

// Load matrix data
$ready = ($do_view && $f_session_id > 0 && $f_class_id > 0 && $f_shift_id > 0 && $f_section_id > 0 && $f_term_id > 0);
$students = [];
$matrix_subjects = []; // [subject_id => ['name' => ..., 'parts' => [part_id => ['name'=>..., 'full'=>...]]]]
$marks_map = [];       // [$student_id][$subject_id][$part_id] => float
$att_map = [];         // [$student_id][$subject_id][$part_id] => string
$kpi = ['students' => 0, 'slots' => 0, 'entered' => 0, 'missing' => 0, 'absent' => 0];

if ($ready) {
    // Active assigned subjects & parts for (class, term)
    $as_sql = "SELECT eas.subject_id, s.subject_name, eas.part_id, p.part_name, COALESCE(p.part_short_name, '') AS part_short_name, eas.full_mark_exam
               FROM exam_assign_subjects eas
               INNER JOIN academic_subjects s ON s.id = eas.subject_id AND s.status = 'Active'
               INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
               WHERE eas.session_id = ? AND eas.class_id = ? AND eas.term_id = ?
                 AND eas.status = 'Active' AND eas.full_mark_exam > 0";
    $as_params = [$f_session_id, $f_class_id, $f_term_id];
    if ($f_subject_id > 0) {
        $as_sql .= ' AND eas.subject_id = ?';
        $as_params[] = $f_subject_id;
    }
    if ($f_part_id > 0) {
        $as_sql .= ' AND eas.part_id = ?';
        $as_params[] = $f_part_id;
    }
    $as_sql .= ' ORDER BY s.sort_order ASC, s.id ASC, p.rank ASC, p.id ASC';
    $as_stmt = $pdo->prepare($as_sql);
    $as_stmt->execute($as_params);
    $is_monthly_vm = rc_term_is_monthly($pdo, $f_term_id);
    foreach ($as_stmt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
        if (!$is_monthly_vm && rc_match_component_key((string) ($ar['part_name'] ?? ''), (string) ($ar['part_short_name'] ?? '')) === 'monthly') {
            continue;
        }
        $sid = (int) $ar['subject_id'];
        $pid = (int) $ar['part_id'];
        if (!isset($matrix_subjects[$sid])) {
            $matrix_subjects[$sid] = ['name' => (string) $ar['subject_name'], 'parts' => []];
        }
        $matrix_subjects[$sid]['parts'][$pid] = [
            'name' => (string) $ar['part_name'],
            'full' => (float) $ar['full_mark_exam'],
        ];
    }

    // Active (or promoted-archive) students in (session, class, shift, section)
    $stu_w = ['session_id=?', 'class_id=?', 'shift_id=?', 'section_id=?', rc_student_active_or_promoted_sql()];
    $stu_p = [$f_session_id, $f_class_id, $f_shift_id, $f_section_id];
    if (function_exists('branch_apply_filter')) {
        branch_apply_filter($stu_w, $stu_p);
    }
    $stu_stmt = $pdo->prepare(
        "SELECT id, name_en, roll_no
         FROM students
         WHERE " . implode(' AND ', $stu_w) . "
         ORDER BY CAST(roll_no AS UNSIGNED) ASC, roll_no ASC, id ASC"
    );
    $stu_stmt->execute($stu_p);
    $students = $stu_stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($students && $matrix_subjects) {
        $stu_ids = array_map(static fn($r) => (int) $r['id'], $students);
        $sub_ids = array_keys($matrix_subjects);
        $in_stu = implode(',', array_fill(0, count($stu_ids), '?'));
        $in_sub = implode(',', array_fill(0, count($sub_ids), '?'));

        $m_sql = "SELECT student_id, subject_id, part_id, marks_obtained
                  FROM exam_marks
                  WHERE term_id = ? AND student_id IN ($in_stu) AND subject_id IN ($in_sub)";
        $m_params = array_merge([$f_term_id], $stu_ids, $sub_ids);
        if ($f_part_id > 0) {
            $m_sql .= ' AND part_id = ?';
            $m_params[] = $f_part_id;
        }
        $m_stmt = $pdo->prepare($m_sql);
        $m_stmt->execute($m_params);
        foreach ($m_stmt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
            if ($mr['marks_obtained'] !== null) {
                $marks_map[(int) $mr['student_id']][(int) $mr['subject_id']][(int) $mr['part_id']] = (float) $mr['marks_obtained'];
            }
        }

        try {
            $a_sql = "SELECT student_id, subject_id, part_id, status
                      FROM exam_attendance_subject
                      WHERE term_id = ? AND student_id IN ($in_stu) AND subject_id IN ($in_sub)";
            $a_params = array_merge([$f_term_id], $stu_ids, $sub_ids);
            if ($f_part_id > 0) {
                $a_sql .= ' AND part_id = ?';
                $a_params[] = $f_part_id;
            }
            $a_stmt = $pdo->prepare($a_sql);
            $a_stmt->execute($a_params);
            foreach ($a_stmt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                $att_map[(int) $ar['student_id']][(int) $ar['subject_id']][(int) $ar['part_id']] = (string) $ar['status'];
            }
        } catch (Throwable $e) {
            // table may not exist in an isolated edge schema
        }

        $kpi['students'] = count($students);
        foreach ($students as $st) {
            $st_id = (int) $st['id'];
            foreach ($matrix_subjects as $sub_id => $sinfo) {
                foreach ($sinfo['parts'] as $pid => $pinfo) {
                    $kpi['slots']++;
                    $val = $marks_map[$st_id][$sub_id][$pid] ?? null;
                    $att = $att_map[$st_id][$sub_id][$pid] ?? '';
                    if ($val !== null) {
                        $kpi['entered']++;
                    } elseif ($att === 'Absent') {
                        $kpi['absent']++;
                    } else {
                        $kpi['missing']++;
                    }
                }
            }
        }
    }
}
$pct_complete = $kpi['slots'] > 0 ? round((($kpi['entered'] + $kpi['absent']) / $kpi['slots']) * 100, 1) : 0;
?>

<style>
.vm-kpi-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
    gap: 10px;
    margin-bottom: 14px;
}
.vm-kpi-card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 10px 12px;
    background: #fff;
    text-align: center;
}
.vm-kpi-val { font-size: 20px; font-weight: 800; line-height: 1.15; }
.vm-kpi-lbl { font-size: 11.5px; color: #64748b; margin-top: 2px; font-weight: 600; }
.vm-table-wrap { max-height: 70vh; overflow: auto; border: 1px solid #cbd5e1; border-radius: 6px; }
.vm-table { margin-bottom: 0; font-size: 12px; border-collapse: separate; border-spacing: 0; }
.vm-table th, .vm-table td {
    border-right: 1px solid #cbd5e1;
    border-bottom: 1px solid #cbd5e1;
    padding: 5px 7px;
    white-space: nowrap;
}
.vm-table thead th {
    background: #f1f5f9;
    position: sticky;
    top: 0;
    z-index: 3;
    text-align: center;
    vertical-align: middle;
}
.vm-table thead tr.vm-subhdr th { top: 30px; z-index: 3; font-size: 11px; }
.vm-sticky-roll { position: sticky; left: 0; z-index: 2; background: #fff; text-align: center; min-width: 52px; font-weight: 700; }
.vm-sticky-name { position: sticky; left: 52px; z-index: 2; background: #fff; text-align: left; min-width: 175px; max-width: 220px; overflow: hidden; text-overflow: ellipsis; }
.vm-table thead th.vm-sticky-roll,
.vm-table thead th.vm-sticky-name { z-index: 5; background: #e2e8f0; }
.vm-cell-ok { text-align: center; font-weight: 700; color: #0f172a; background: #fff; }
.vm-cell-miss {
    text-align: center;
    background: #fff3cd !important;
    color: #856404 !important;
    font-weight: 700;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
.vm-cell-abs {
    text-align: center;
    background: #f8d7da !important;
    color: #842029 !important;
    font-weight: 700;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
.vm-legend-swatch { display: inline-block; width: 14px; height: 14px; border-radius: 3px; border: 1px solid #cbd5e1; vertical-align: middle; margin-right: 4px; }
@media print {
    .no-print { display: none !important; }
    .vm-table-wrap { max-height: none !important; overflow: visible !important; border: none !important; }
    .vm-table thead th { position: static !important; }
    .vm-sticky-roll, .vm-sticky-name { position: static !important; }
    .vm-print-head { display: block !important; }
    @page { size: landscape; margin: 8mm; }
}
.vm-print-head { display: none; text-align: center; margin-bottom: 10px; }
</style>

<div class="card-custom">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
        <div>
            <h5 class="fw-bold mb-0"><i class="fa-solid fa-table-cells text-primary me-2"></i>View Marks (Bulk Matrix)</h5>
            <div class="small text-muted">ক্লাস, শিফট, সেকশন ও এক্সাম টার্ম সিলেক্ট করে সব সাবজেক্ট ও পার্টের এন্ট্রি করা মার্কস একসাথে দেখুন।</div>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=result_marks_entry_subject" class="btn btn-sm btn-outline-primary">
                <i class="fa-solid fa-pen-to-square me-1"></i> Marks Entry (Subject)
            </a>
            <?php if ($ready && $students && $matrix_subjects): ?>
                <button type="button" class="btn btn-sm btn-dark" onclick="window.print();">
                    <i class="fa-solid fa-print me-1"></i> Print
                </button>
            <?php endif; ?>
        </div>
    </div>

    <form method="GET" action="index.php" class="row g-2 align-items-end mb-3 p-3 border rounded bg-light no-print" id="vmFilterForm">
        <input type="hidden" name="page" value="result_view_marks">
        <div class="col-md-2 col-sm-6">
            <label for="vm_session" class="form-label small fw-bold mb-1">Session</label>
            <select name="session_id" id="vm_session" class="form-select form-select-sm" onchange="document.getElementById('vmFilterForm').submit();">
                <?php foreach ($sessions as $ss): ?>
                    <option value="<?php echo (int) $ss['id']; ?>" <?php echo $f_session_id === (int) $ss['id'] ? 'selected' : ''; ?>><?php echo vm_e($ss['session_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-sm-6">
            <label for="vm_class" class="form-label small fw-bold mb-1">Class <span class="text-danger">*</span></label>
            <select name="class_id" id="vm_class" class="form-select form-select-sm" onchange="document.getElementById('vmFilterForm').submit();">
                <option value="0">-- Class --</option>
                <?php foreach ($classes as $cc): ?>
                    <option value="<?php echo (int) $cc['id']; ?>" <?php echo $f_class_id === (int) $cc['id'] ? 'selected' : ''; ?>><?php echo vm_e($cc['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-1 col-sm-6">
            <label for="vm_shift" class="form-label small fw-bold mb-1">Shift <span class="text-danger">*</span></label>
            <select name="shift_id" id="vm_shift" class="form-select form-select-sm" onchange="document.getElementById('vmFilterForm').submit();">
                <option value="0">--</option>
                <?php foreach ($shifts as $sh): ?>
                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift_id === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo vm_e($sh['shift_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-sm-6">
            <label for="vm_section" class="form-label small fw-bold mb-1">Section <span class="text-danger">*</span></label>
            <select name="section_id" id="vm_section" class="form-select form-select-sm">
                <option value="0">-- Section --</option>
                <?php foreach ($sections as $sc): ?>
                    <option value="<?php echo (int) $sc['id']; ?>" <?php echo $f_section_id === (int) $sc['id'] ? 'selected' : ''; ?>><?php echo vm_e($sc['section_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-sm-6">
            <label for="vm_term" class="form-label small fw-bold mb-1">Exam Term <span class="text-danger">*</span></label>
            <select name="term_id" id="vm_term" class="form-select form-select-sm">
                <option value="0">-- Term --</option>
                <?php foreach ($terms as $tt): ?>
                    <option value="<?php echo (int) $tt['id']; ?>" <?php echo $f_term_id === (int) $tt['id'] ? 'selected' : ''; ?>><?php echo vm_e($tt['term_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 col-sm-6">
            <label for="vm_subject" class="form-label small fw-bold mb-1">Subject <span class="text-muted fw-normal">(Optional)</span></label>
            <select name="subject_id" id="vm_subject" class="form-select form-select-sm">
                <option value="0">All Subjects</option>
                <?php foreach ($subjects_dd as $sd): ?>
                    <option value="<?php echo (int) $sd['id']; ?>" <?php echo $f_subject_id === (int) $sd['id'] ? 'selected' : ''; ?>><?php echo vm_e($sd['subject_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-1 col-sm-6">
            <label for="vm_part" class="form-label small fw-bold mb-1">Part</label>
            <select name="part_id" id="vm_part" class="form-select form-select-sm">
                <option value="0">All</option>
                <?php foreach ($parts as $pp): ?>
                    <option value="<?php echo (int) $pp['id']; ?>" <?php echo $f_part_id === (int) $pp['id'] ? 'selected' : ''; ?>><?php echo vm_e($pp['part_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 d-flex gap-2 mt-2">
            <button type="submit" name="view_marks" value="1" class="btn btn-primary btn-sm px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">
                <i class="fa-solid fa-eye me-1"></i> View Marks
            </button>
            <a href="index.php?page=result_view_marks" class="btn btn-outline-secondary btn-sm px-3">Reset</a>
        </div>
    </form>

    <?php if (!$ready): ?>
        <div class="text-center text-muted py-5">
            <i class="fa-solid fa-magnifying-glass fa-2x mb-2 opacity-50 d-block"></i>
            উপরে <strong>Class, Shift, Section</strong> এবং <strong>Exam Term</strong> সিলেক্ট করে <strong>View Marks</strong> বাটনে ক্লিক করুন —
            তাহলে রোল অনুযায়ী সবার রিটেন, ওরাল, ফরমেটিভসহ সকল মার্কস একসাথে দেখাবে।
        </div>
    <?php elseif (!$matrix_subjects): ?>
        <div class="alert alert-warning mb-0">
            এই Class/Term-এর জন্য কোনো Active Exam Assignment পাওয়া যায়নি। আগে <a href="index.php?page=result_assign_exams" class="alert-link">Assign Exam</a> থেকে সেটআপ করুন।
        </div>
    <?php elseif (!$students): ?>
        <div class="alert alert-info mb-0">এই Class / Shift / Section-এ কোনো Active Student পাওয়া যায়নি।</div>
    <?php else: ?>
        <div class="vm-print-head">
            <h4 style="margin:0;font-weight:800;">Bulk Marks Sheet — <?php echo vm_e($lbl_term); ?> (<?php echo vm_e($lbl_session); ?>)</h4>
            <div style="font-size:12px;">Class: <strong><?php echo vm_e($lbl_class); ?></strong> | Shift: <strong><?php echo vm_e($lbl_shift); ?></strong> | Section: <strong><?php echo vm_e($lbl_section); ?></strong></div>
        </div>

        <div class="vm-kpi-grid no-print">
            <div class="vm-kpi-card">
                <div class="vm-kpi-val text-dark"><?php echo $kpi['students']; ?></div>
                <div class="vm-kpi-lbl">Total Students</div>
            </div>
            <div class="vm-kpi-card">
                <div class="vm-kpi-val text-primary"><?php echo $kpi['slots']; ?></div>
                <div class="vm-kpi-lbl">Total Mark Slots</div>
            </div>
            <div class="vm-kpi-card">
                <div class="vm-kpi-val text-success"><?php echo $kpi['entered']; ?></div>
                <div class="vm-kpi-lbl">Entered</div>
            </div>
            <div class="vm-kpi-card" style="background:#fffbeb;border-color:#fde68a;">
                <div class="vm-kpi-val" style="color:#92400e;"><?php echo $kpi['missing']; ?></div>
                <div class="vm-kpi-lbl" style="color:#92400e;">Missing (Not Entered)</div>
            </div>
            <div class="vm-kpi-card" style="background:#fef2f2;border-color:#fecaca;">
                <div class="vm-kpi-val text-danger"><?php echo $kpi['absent']; ?></div>
                <div class="vm-kpi-lbl text-danger">Absent</div>
            </div>
            <div class="vm-kpi-card">
                <div class="vm-kpi-val text-info"><?php echo $pct_complete; ?>%</div>
                <div class="vm-kpi-lbl">Completed</div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-3 align-items-center small mb-2">
            <span><span class="vm-legend-swatch" style="background:#fff;"></span>Entered Mark</span>
            <span><span class="vm-legend-swatch" style="background:#fff3cd;border-color:#f59e0b;"></span><strong>—</strong> Missing / মার্ক এন্ট্রি হয়নি</span>
            <span><span class="vm-legend-swatch" style="background:#f8d7da;border-color:#dc3545;"></span><strong class="text-danger">Ab</strong> Absent (অনুপস্থিত)</span>
        </div>

        <div class="vm-table-wrap">
            <table class="table table-sm vm-table">
                <thead>
                    <tr>
                        <th rowspan="2" class="vm-sticky-roll">Roll</th>
                        <th rowspan="2" class="vm-sticky-name">Student Name</th>
                        <?php foreach ($matrix_subjects as $sub_id => $sinfo): ?>
                            <th colspan="<?php echo count($sinfo['parts']); ?>"><?php echo vm_e($sinfo['name']); ?></th>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="vm-subhdr">
                        <?php foreach ($matrix_subjects as $sub_id => $sinfo): ?>
                            <?php foreach ($sinfo['parts'] as $pid => $pinfo): ?>
                                <th>
                                    <?php echo vm_e($pinfo['name']); ?>
                                    <div class="text-muted fw-normal">(<?php echo vm_e(vm_fmt_num($pinfo['full'])); ?>)</div>
                                </th>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($students as $st):
                        $st_id = (int) $st['id'];
                    ?>
                        <tr>
                            <td class="vm-sticky-roll"><?php echo vm_e($st['roll_no']); ?></td>
                            <td class="vm-sticky-name" title="<?php echo vm_e($st['name_en']); ?>"><?php echo vm_e($st['name_en']); ?></td>
                            <?php foreach ($matrix_subjects as $sub_id => $sinfo): ?>
                                <?php foreach ($sinfo['parts'] as $pid => $pinfo):
                                    $val = $marks_map[$st_id][$sub_id][$pid] ?? null;
                                    $att = $att_map[$st_id][$sub_id][$pid] ?? '';
                                ?>
                                    <?php if ($val !== null): ?>
                                        <td class="vm-cell-ok"><?php echo vm_e(vm_fmt_num($val)); ?></td>
                                    <?php elseif ($att === 'Absent'): ?>
                                        <td class="vm-cell-abs" title="অনুপস্থিত (Absent)"><span class="badge bg-danger">Ab</span></td>
                                    <?php else: ?>
                                        <td class="vm-cell-miss" title="মার্ক এন্ট্রি হয়নি">—</td>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
