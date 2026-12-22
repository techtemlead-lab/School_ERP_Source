<?php
require_once __DIR__ . '/result_scope.php';
// config/exam_att_grid.php — Attendance (Exam) গ্রিড: result_attendance_exam.php ও ajax/result_attendance_exam_ajax.php-এর শেয়ার্ড অংশ
//
// নিয়ম:
//  ১) নির্বাচিত Exam Part-এ যে Subject Assign করা নেই (Result > Exam Settings > Assign Exams), সেই Subject-এর কলামই আসে না।
//  ২) Exam Eligibility-তে যে শিক্ষার্থী যে Subject-এ Eligible নয় (বা Eligibility দেওয়াই হয়নি), তার ঘর নিষ্ক্রিয় — Attendance দেওয়া যায় না।
//     সার্ভারও সেভের সময় একই নিয়ম মানে (ব্রাউজার এড়িয়ে পাঠালেও আটকে যায়)।

require_once __DIR__ . '/exam_elig_grid.php';
if (!function_exists('ea_h')) { function ea_h($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); } }

if (!function_exists('ea_part_subjects')) {
// এই Class+Term+Part-এ Assign করা Subject (Full Mark (Exam) > 0), Rank অনুযায়ী
function ea_part_subjects(PDO $pdo, int $class_id, int $term_id, int $part_id, int $group_id = 0): array
{
    require_once __DIR__ . '/subject_rank.php'; subject_rank_ensure($pdo);
    try {
        $s = $pdo->prepare(
            "SELECT s.id, s.subject_name, s.group_id FROM exam_assign_subjects eas
             JOIN academic_subjects s ON s.id = eas.subject_id
             WHERE eas.class_id=? AND eas.term_id=? AND eas.part_id=? AND eas.status='Active' AND eas.full_mark_exam > 0 AND s.status='Active'
             ORDER BY s.sort_order ASC, s.id ASC"
        );
        $s->execute([$class_id, $term_id, $part_id]);
        $rows = $s->fetchAll();
        if ($group_id > 0) { $rows = array_values(array_filter($rows, function ($r) use ($group_id) { $g = (int) ($r['group_id'] ?? 0); return $g === 0 || $g === $group_id; })); }
        return $rows;
    } catch (Throwable $e) { return []; }
}
}

if (!function_exists('ea_eligibility_map')) {
// [student_id][subject_id] = 0/1 (রেকর্ড না থাকলে কী নেই) এবং রেকর্ডের মোট সংখ্যা
function ea_eligibility_map(PDO $pdo, int $term_id, int $class_id, int $shift_id, int $section_id): array
{
    $map = [];
    try {
        $s = $pdo->prepare("SELECT student_id, subject_id, is_eligible FROM exam_eligibility WHERE term_id=? AND class_id=? AND shift_id=? AND section_id=?");
        $s->execute([$term_id, $class_id, $shift_id, $section_id]);
        foreach ($s->fetchAll() as $r) { $map[(int) $r['student_id']][(int) $r['subject_id']] = (int) $r['is_eligible']; }
    } catch (Throwable $e) {}
    return $map;
}
}

if (!function_exists('ea_save')) {
// ফেরত: [শিক্ষার্থী সংখ্যা, সেভ হওয়া এন্ট্রি, বাদ পড়া (Eligible নয়/Assign নেই) ঘর]
function ea_save(PDO $pdo, int $session_id, int $term_id, int $part_id, int $class_id, int $shift_id, int $section_id, array $student_ids, array $subject_ids, array $present_map): array
{
    $student_ids = result_scope_students($pdo, $student_ids, $class_id, $shift_id, $section_id);
    $subject_ids = result_scope_subjects($pdo, $subject_ids, $class_id);
    $assigned = [];
    foreach (ea_part_subjects($pdo, $class_id, $term_id, $part_id) as $s) { $assigned[(int) $s['id']] = true; }
    $elig = ea_eligibility_map($pdo, $term_id, $class_id, $shift_id, $section_id);
    require_once __DIR__ . '/subject_religion.php';
    $sub_rel = sr_subject_map($pdo, $subject_ids);
    $stu_rel = sr_student_religion($pdo, $student_ids);

    $ins = $pdo->prepare(
        "INSERT INTO exam_attendance_subject (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status = VALUES(status)"
    );
    $del = $pdo->prepare("DELETE FROM exam_attendance_subject WHERE term_id=? AND part_id=? AND subject_id=? AND student_id=?");
    $count = 0; $blocked = 0;
    foreach ($student_ids as $stid) {
        foreach (array_unique(array_map('intval', $subject_ids)) as $sid) {
            if (empty($assigned[$sid]) || empty($elig[$stid][$sid]) || !sr_applicable($sub_rel[$sid] ?? '', $stu_rel[$stid] ?? '')) { $del->execute([$term_id, $part_id, $sid, $stid]); $blocked++; continue; }
            $status = (isset($present_map[$stid][$sid]) && $present_map[$stid][$sid] === '1') ? 'Present' : 'Absent';
            $ins->execute([$session_id, $term_id, $part_id, $sid, $class_id, $shift_id, $section_id, $stid, $status]);
            $count++;
        }
    }
    return [count($student_ids), $count, $blocked];
}
}

if (!function_exists('ea_render_grid')) {
function ea_render_grid(PDO $pdo, int $sel_class, int $sel_shift, int $sel_section, int $sel_term, int $sel_part, int $sel_group = 0): void
{
    if (!($sel_class > 0 && $sel_shift > 0 && $sel_section > 0 && $sel_term > 0 && $sel_part > 0)) {
        echo '<div class="text-center text-muted py-4">উপরে Class, Shift, Section, Exam Term এবং Exam Part সিলেক্ট করুন — তাহলে স্টুডেন্ট লিস্ট এখানে দেখাবে।</div>';
        return;
    }
    $groups = ee_groups_of_class($pdo, $sel_class);
    if ($groups && $sel_group <= 0) { echo ea_group_need_msg(); return; }
    if ($groups && !isset($groups[$sel_group])) { echo ea_group_need_msg(); return; }
    $subjects = ea_part_subjects($pdo, $sel_class, $sel_term, $sel_part, $groups ? $sel_group : 0);
    if (!$subjects) {
        echo '<div class="alert alert-warning text-center py-3 mb-0">এই Exam Part-এ এই ক্লাসের কোনো Subject <b>Assign করা নেই</b> — তাই Attendance দেওয়া যাবে না।<br><span class="small">আগে Result Module &gt; Exam Settings &gt; <b>Assign Exams</b> থেকে এই Class + Term + Part-এ Subject Assign করুন।</span></div>';
        return;
    }

    $where = ['class_id=?', 'shift_id=?', 'section_id=?', "status='Active'", 'is_current=1'];
    $params = [$sel_class, $sel_shift, $sel_section];
    if ($groups) { $where[] = 'group_id=?'; $params[] = $sel_group; }
    branch_apply_filter($where, $params);
    $stu_stmt = $pdo->prepare("SELECT id, roll_no, name_en, religion FROM students WHERE " . implode(' AND ', $where) . " ORDER BY (roll_no + 0) ASC, roll_no ASC");
    $stu_stmt->execute($params);
    $students = $stu_stmt->fetchAll();
    if (!$students) { echo '<div class="text-center text-muted py-4">এই Class/Shift/Section এ কোনো Active Student পাওয়া যায়নি।</div>'; return; }
    require_once __DIR__ . '/subject_religion.php';
    $sub_rel = sr_subject_map($pdo, array_column($subjects, 'id'));

    $elig = ea_eligibility_map($pdo, $sel_term, $sel_class, $sel_shift, $sel_section);
    $elig_saved = !empty($elig);

    $existing = [];
    $ex = $pdo->prepare("SELECT student_id, subject_id, status FROM exam_attendance_subject WHERE term_id=? AND part_id=? AND class_id=? AND shift_id=? AND section_id=?");
    $ex->execute([$sel_term, $sel_part, $sel_class, $sel_shift, $sel_section]);
    foreach ($ex->fetchAll() as $r) { $existing[(int) $r['student_id']][(int) $r['subject_id']] = $r['status']; }

    // এই গ্রিডে অন্তত একটা ঘর খোলা আছে কি
    $any_open = false;
    foreach ($students as $stu) { foreach ($subjects as $sub) { if (!empty($elig[(int) $stu['id']][(int) $sub['id']]) && sr_applicable($sub_rel[(int) $sub['id']] ?? '', $stu['religion'] ?? '')) { $any_open = true; break 2; } } }
    ?>
    <?php if (!$elig_saved): ?>
        <div class="alert alert-danger py-2 small"><b>Exam Eligibility সেভ করা নেই।</b> Eligibility ছাড়া Attendance দেওয়া যায় না — আগে Result Module &gt; Exam Procedure &gt; <b>Exam Eligibility</b> থেকে এই Class/Shift/Section ও Term-এর Eligibility সেভ করুন।</div>
    <?php elseif (!$any_open): ?>
        <div class="alert alert-warning py-2 small">এই Part-এর কোনো Subject-এ কোনো শিক্ষার্থী Eligible নয় — তাই Attendance দেওয়ার মতো ঘর নেই।</div>
    <?php else: ?>
        <div class="small text-muted mb-2">ধূসর "—" ঘর = ঐ Subject-এ শিক্ষার্থী Eligible নয় (Exam Eligibility অনুযায়ী), তাই Attendance দেওয়া যাবে না।</div>
    <?php endif; ?>

    <form method="POST" action="index.php?page=result_attendance_exam">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $sel_shift; ?>">
        <input type="hidden" name="section_id" value="<?php echo $sel_section; ?>">
        <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
        <input type="hidden" name="part_id" value="<?php echo $sel_part; ?>">
        <input type="hidden" name="group_id" value="<?php echo (int) $sel_group; ?>">
        <?php foreach ($subjects as $sub): ?>
            <input type="hidden" name="grid_subject_id[]" value="<?php echo (int) $sub['id']; ?>">
        <?php endforeach; ?>

        <div class="table-responsive">
            <table class="table table-bordered align-middle text-center">
                <thead class="table-light">
                    <tr>
                        <th>Sl.</th>
                        <th>Roll</th>
                        <th class="text-start">Name</th>
                        <?php foreach ($subjects as $sub): ?>
                            <th>
                                <div class="small text-muted mb-1">All</div>
                                <input type="checkbox" class="form-check-input axcol-all" data-subject="<?php echo (int) $sub['id']; ?>" onclick="toggleAxColumn(<?php echo (int) $sub['id']; ?>, this)">
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $srl = 1; foreach ($students as $stu): $stid = (int) $stu['id']; ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td><?php echo ea_h($stu['roll_no']); ?></td>
                            <td class="text-start"><?php echo ea_h($stu['name_en']); ?></td>
                            <input type="hidden" name="student_id[]" value="<?php echo $stid; ?>">
                            <?php foreach ($subjects as $sub):
                                $sid = (int) $sub['id'];
                                $open = !empty($elig[$stid][$sid]) && sr_applicable($sub_rel[$sid] ?? '', $stu['religion'] ?? '');
                                $checked = $open && (($existing[$stid][$sid] ?? 'Absent') === 'Present');
                            ?>
                                <?php if ($open): ?>
                                    <td>
                                        <div class="small text-muted mb-1"><?php echo ea_h($sub['subject_name']); ?></div>
                                        <input type="checkbox" class="form-check-input ax-cb ax-col-<?php echo $sid; ?>" name="present[<?php echo $stid; ?>][<?php echo $sid; ?>]" value="1" <?php echo $checked ? 'checked' : ''; ?>>
                                    </td>
                                <?php else: ?>
                                    <td class="bg-light text-muted" title="Exam Eligibility নেই — Attendance দেওয়া যাবে না">
                                        <div class="small mb-1" style="opacity:.55;text-decoration:line-through;"><?php echo ea_h($sub['subject_name']); ?></div>
                                        <span>—</span>
                                    </td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-center mt-4">
            <button type="submit" name="save_attendance" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;" <?php echo $any_open ? '' : 'disabled'; ?>>Save Attendance</button>
        </div>
    </form>
    <?php
}
}

/**
 * Attendance (Subject) gate: returns ['assigned'=>bool,'has_elig'=>bool,'ids'=>[eligible student ids]]
 */
function ea_subject_gate(PDO $pdo, int $class, int $term, int $part, int $subject, int $shift, int $section): array
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND part_id=? AND subject_id=? AND full_mark_exam > 0");
    $st->execute([$class, $term, $part, $subject]);
    $assigned = ((int) $st->fetchColumn()) > 0;
    $st = $pdo->prepare("SELECT student_id, is_eligible FROM exam_eligibility WHERE term_id=? AND class_id=? AND shift_id=? AND section_id=? AND subject_id=?");
    $st->execute([$term, $class, $shift, $section, $subject]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $ids = [];
    require_once __DIR__ . '/subject_religion.php';
    $sub_rel = sr_subject_map($pdo, [$subject])[$subject] ?? '';
    $cand = [];
    foreach ($rows as $r) { if ((int) $r['is_eligible'] === 1) $cand[] = (int) $r['student_id']; }
    $stu_rel = $sub_rel !== '' ? sr_student_religion($pdo, $cand) : [];
    foreach ($cand as $c) { if (sr_applicable($sub_rel, $stu_rel[$c] ?? '')) $ids[$c] = true; } // ভিন্ন ধর্মের শিক্ষার্থী বাদ
    return ['assigned' => $assigned, 'has_elig' => count($rows) > 0, 'ids' => $ids];
}

function ea_subject_msg(array $gate): string
{
    if (!$gate['assigned']) return '<div class="alert alert-warning m-0">এই Subject এই Exam Part-এ <b>Assign Exams</b>-এ দেওয়া নেই — তাই Attendance নেওয়া যাবে না।</div>';
    if (!$gate['has_elig']) return '<div class="alert alert-danger m-0">এই Subject-এর জন্য <b>Exam Eligibility</b> সেভ করা নেই — Eligibility ছাড়া Attendance নেওয়া যাবে না।</div>';
    return '<div class="alert alert-warning m-0">এই Subject-এ কোনো শিক্ষার্থী Eligible নয় — Attendance নেওয়ার কেউ নেই।</div>';
}

if (!function_exists('ea_group_need_msg')) {
function ea_group_need_msg(string $what = 'Attendance'): string
{
    return '<div class="alert alert-warning text-center py-3 mb-0">এই ক্লাসে <b>Group</b> আছে — উপরে থেকে <b>Group সিলেক্ট করুন</b>, তাহলে ঐ Group-এর শিক্ষার্থীদের ' . $what . ' দেওয়া যাবে।</div>';
}
}

// ---------------------------------------------------------------------------
// Marks Entry গেট (Exam + Subject দুই পেজ ও Import শেয়ার করে)
// নিয়ম: একজন শিক্ষার্থীর একটা Subject-এ মার্ক এন্ট্রি তখনই খোলা যখন
//   (১) Exam Eligibility-তে ঐ Subject-এ Eligible, এবং
//   (২) Exam Attendance নেওয়া হয়েছে এবং Present।
// Eligibility বা Attendance না দেওয়া থাকলে ঘর বন্ধ ('noelig' / 'noatt'), Absent হলে 'absent'।
// ---------------------------------------------------------------------------
if (!function_exists('ea_mark_states')) {
/**
 * @return array ['has_elig'=>bool, 'has_att'=>bool, 'state'=>[student_id][subject_id] => 'open'|'noelig'|'noatt'|'absent']
 */
function ea_mark_states(PDO $pdo, int $class_id, int $shift_id, int $section_id, int $term_id, int $part_id, array $student_ids, array $subject_ids): array
{
    $student_ids = result_scope_students($pdo, $student_ids, $class_id, $shift_id, $section_id);
    $subject_ids = result_scope_subjects($pdo, $subject_ids, $class_id);
    $elig = ea_eligibility_map($pdo, $term_id, $class_id, $shift_id, $section_id);
    $att = [];
    try {
        $s = $pdo->prepare("SELECT student_id, subject_id, status FROM exam_attendance_subject WHERE term_id=? AND part_id=? AND class_id=? AND shift_id=? AND section_id=?");
        $s->execute([$term_id, $part_id, $class_id, $shift_id, $section_id]);
        foreach ($s->fetchAll() as $r) { $att[(int) $r['student_id']][(int) $r['subject_id']] = $r['status']; }
    } catch (Throwable $e) {}

    // ধর্মভিত্তিক Subject: ভিন্ন ধর্মের শিক্ষার্থীর ঘর সবসময় বন্ধ (Eligibility সেভ না থাকলেও)
    require_once __DIR__ . '/subject_religion.php';
    $sub_rel = sr_subject_map($pdo, $subject_ids);
    $stu_rel = sr_student_religion($pdo, $student_ids);

    $state = []; $has_att = false;
    foreach ($student_ids as $stid) {
        $stid = (int) $stid;
        foreach ($subject_ids as $sid) {
            $sid = (int) $sid;
            if (!sr_applicable($sub_rel[$sid] ?? '', $stu_rel[$stid] ?? '')) { $state[$stid][$sid] = 'norel'; continue; }
            if (empty($elig[$stid][$sid])) { $state[$stid][$sid] = 'noelig'; continue; }
            if (!isset($att[$stid][$sid])) { $state[$stid][$sid] = 'noatt'; continue; }
            $has_att = true;
            $state[$stid][$sid] = ($att[$stid][$sid] === 'Present') ? 'open' : 'absent';
        }
    }
    return ['has_elig' => !empty($elig), 'has_att' => $has_att, 'state' => $state];
}
}

if (!function_exists('ea_mark_state_label')) {
function ea_mark_state_label(string $st): string
{
    switch ($st) {
        case 'norel':  return 'ভিন্ন ধর্ম (N/A)';
        case 'noelig': return 'Eligible নয়';
        case 'noatt':  return 'Attendance নেই';
        case 'absent': return 'Absent';
    }
    return '';
}
}

if (!function_exists('mx_render_exam_form')) {
// Marks Entry (Exam) ফর্ম — result_marks_entry_exam.php ও ajax/result_marks_entry_exam_ajax.php দুটোই এটা ব্যবহার করে
function mx_render_exam_form(PDO $pdo, int $sel_class, int $sel_shift, int $sel_section, int $sel_term, int $sel_part, int $sel_group, array $subjects_list, array $students, array $marks_map): void
{
    $h = function ($v) { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); };
    $num = function ($v) { return rtrim(rtrim(number_format((float) $v, 2), '0'), '.'); };

    $none_assigned = true;
    foreach ($subjects_list as $sub) { if ($sub['is_assigned']) { $none_assigned = false; break; } }
    if ($none_assigned) {
        echo '<div class="alert alert-warning py-2">এই Term/Part-এর জন্য এখনো কোনো Subject-এ Full Mark সেট করা হয়নি, তাই মার্ক এন্ট্রি করা যাবে না। আগে <a href="index.php?page=result_assign_exams">Assign Exam</a> পেজ থেকে সাবজেক্টগুলোর Full Mark সেট করুন।</div>';
        return;
    }

    // যে সাবজেক্টগুলো এই Term/Part-এ অ্যাসাইন করা নেই (বা Full Mark ০) সেগুলোর কলাম লুকানো থাকবে
    $subjects_list = array_values(array_filter($subjects_list, static fn($s) => !empty($s['is_assigned'])));

    $stids = array_map(function ($r) { return (int) $r['id']; }, $students);
    $sids  = array_map(function ($r) { return (int) $r['id']; }, $subjects_list);
    $gate  = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $sel_part, $stids, $sids);

    // Eligibility সেভ না থাকলে বা Attendance একদমই নেওয়া না হলে মার্ক এন্ট্রি ফর্মই দেখাবে না
    if (!$gate['has_elig']) {
        echo '<div class="alert alert-danger py-3 mb-0"><b>Exam Eligibility সেভ করা নেই।</b> Eligibility ও Attendance না দিয়ে মার্ক এন্ট্রি করা যায় না — আগে Result Module &gt; Exam Procedure &gt; <b>Exam Eligibility</b> থেকে এই Class/Shift/Section ও Term-এর Eligibility সেভ করুন, তারপর <b>Attendance (Exam)</b> দিন।</div>';
        return;
    }
    if (!$gate['has_att']) {
        echo '<div class="alert alert-danger py-3 mb-0"><b>Exam Attendance নেওয়া হয়নি।</b> Attendance ছাড়া মার্ক এন্ট্রি করা যায় না — আগে Result Module &gt; Exam Procedure &gt; <b>Attendance (Exam)</b> থেকে এই Class/Shift/Section, Term ও Part-এর Attendance সেভ করুন।</div>';
        return;
    }

    $any_open = false;
    foreach ($gate['state'] as $row) { foreach ($row as $st) { if ($st === 'open') { $any_open = true; break 2; } } }
    ?>
    <div class="small text-muted mb-2">ধূসর ঘর = Eligible নয় / Attendance নেওয়া হয়নি / Absent — এসব ঘরে মার্ক দেওয়া যাবে না। শুধু Eligible + Present শিক্ষার্থীর ঘর খোলা।</div>

    <form method="POST" action="index.php?page=result_marks_entry_exam" id="marksForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $sel_shift; ?>">
        <input type="hidden" name="section_id" value="<?php echo $sel_section; ?>">
        <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
        <input type="hidden" name="part_id" value="<?php echo $sel_part; ?>">
        <input type="hidden" name="group_id" value="<?php echo (int) $sel_group; ?>">

        <div class="table-responsive">
            <table class="table table-bordered align-middle m-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;">Sl.</th>
                        <th>Name</th>
                        <th style="width:70px;">Roll</th>
                        <?php foreach ($subjects_list as $sub): ?>
                            <th class="text-center">
                                <?php echo $h($sub['subject_name']); ?><br>
                                <span class="text-warning fw-bold small">(<?php echo $h($num($sub['full_mark'])); ?>/<?php echo $h($num($sub['full_mark'])); ?>)</span>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $srl = 1; foreach ($students as $stu): ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td class="text-primary fw-bold"><?php echo $h($stu['name_en']); ?></td>
                            <td><?php echo $h($stu['roll_no']); ?></td>
                            <?php foreach ($subjects_list as $sub):
                                $sid = (int) $sub['id'];
                                $stid = (int) $stu['id'];
                                $st = $gate['state'][$stid][$sid] ?? 'noelig';
                                $open = ($st === 'open') && !empty($sub['is_assigned']);
                                $existing = $marks_map[$sid][$stid] ?? null;
                            ?>
                                <?php if ($open): ?>
                                    <td>
                                        <input type="number" step="0.01" min="0" max="<?php echo $h($sub['full_mark']); ?>"
                                               name="marks[<?php echo $sid; ?>][<?php echo $stid; ?>]"
                                               class="form-control form-control-sm text-end mxe-input"
                                               value="<?php echo $existing !== null ? $h($num($existing)) : ''; ?>"
                                               placeholder="0">
                                    </td>
                                <?php else: ?>
                                    <td class="bg-light text-center text-muted small" title="<?php echo $h(ea_mark_state_label($st)); ?> — মার্ক দেওয়া যাবে না">
                                        <?php echo $st === 'absent' ? '<span class="badge bg-danger">Absent</span>' : '<span>— ' . $h(ea_mark_state_label($st)) . '</span>'; ?>
                                    </td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-center mt-4">
            <button type="submit" name="save_marks" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;" <?php echo $any_open ? '' : 'disabled'; ?>>Save Marks</button>
        </div>
    </form>
    <?php
}
}

if (!function_exists('mes_render_subject_form')) {
// Marks Entry (Subject) ফর্ম — result_marks_entry_subject.php ও ajax/result_marks_entry_subject_ajax.php শেয়ার করে
function mes_render_subject_form(PDO $pdo, int $sel_class, int $sel_shift, int $sel_section, int $sel_term, int $sel_part, int $sel_subject, int $sel_group, float $full_mark_exam, array $students): void
{
    $h = function ($v) { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); };
    $fm = rtrim(rtrim(number_format($full_mark_exam, 2), '0'), '.');

    $stids = array_map(function ($r) { return (int) $r['id']; }, $students);
    $gate = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $sel_part, $stids, [$sel_subject]);

    if (!$gate['has_elig']) {
        echo '<div class="alert alert-danger py-3 mb-0"><b>Exam Eligibility সেভ করা নেই।</b> Eligibility ও Attendance না দিয়ে মার্ক এন্ট্রি করা যায় না — আগে Result Module &gt; Exam Procedure &gt; <b>Exam Eligibility</b> সেভ করুন, তারপর <b>Attendance (Subject/Exam)</b> দিন।</div>';
        return;
    }
    if (!$gate['has_att']) {
        echo '<div class="alert alert-danger py-3 mb-0"><b>এই Subject-এর Exam Attendance নেওয়া হয়নি।</b> Attendance ছাড়া মার্ক এন্ট্রি করা যায় না — আগে Result Module &gt; Exam Procedure &gt; <b>Attendance (Subject)</b> বা <b>Attendance (Exam)</b> সেভ করুন।</div>';
        return;
    }
    $any_open = false;
    foreach ($students as $stu) { if (($gate['state'][(int) $stu['id']][$sel_subject] ?? '') === 'open') { $any_open = true; break; } }
    ?>
    <div class="small text-muted mb-2">ধূসর ঘর = Eligible নয় / Attendance নেওয়া হয়নি / Absent — এসব ঘরে মার্ক দেওয়া যাবে না।</div>
    <form method="POST" action="index.php?page=result_marks_entry_subject" id="marksForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $sel_shift; ?>">
        <input type="hidden" name="section_id" value="<?php echo $sel_section; ?>">
        <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
        <input type="hidden" name="part_id" value="<?php echo $sel_part; ?>">
        <input type="hidden" name="subject_id" value="<?php echo $sel_subject; ?>">
        <input type="hidden" name="group_id" value="<?php echo (int) $sel_group; ?>">
        <input type="hidden" name="full_mark_exam" value="<?php echo $h($full_mark_exam); ?>">

        <div class="table-responsive">
            <table class="table table-bordered align-middle m-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;">Sl.</th>
                        <th>Student ID</th>
                        <th>Name</th>
                        <th style="width:90px;">Roll</th>
                        <th style="width:150px;" class="text-end">
                            Mark<br>
                            <span class="text-warning fw-bold small">(<?php echo $h($fm); ?>/<?php echo $h($fm); ?>)</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php $srl = 1; foreach ($students as $stu):
                        $st = $gate['state'][(int) $stu['id']][$sel_subject] ?? 'noelig';
                        if ($st === 'norel') { continue; } // ভিন্ন ধর্মের শিক্ষার্থী এই Subject-এর তালিকায় আসবে না
                    ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td class="text-primary fw-bold"><?php echo $h($stu['student_id']); ?></td>
                            <td>
                                <?php if (!empty($stu['photo_path'])): ?>
                                    <img src="../<?php echo $h($stu['photo_path']); ?>" style="width:26px;height:26px;object-fit:cover;border-radius:50%;margin-right:6px;">
                                <?php endif; ?>
                                <?php echo $h($stu['name_en']); ?>
                                <?php if ($st === 'absent'): ?><span class="badge bg-danger ms-1">Absent</span><?php endif; ?>
                            </td>
                            <td><?php echo $h($stu['roll_no']); ?></td>
                            <td>
                                <?php if ($st === 'open'): ?>
                                    <input type="number" step="0.01" min="0" max="<?php echo $h($full_mark_exam); ?>"
                                           name="marks[<?php echo (int) $stu['id']; ?>]" class="form-control form-control-sm text-end"
                                           value="<?php echo $stu['saved_mark'] !== null ? $h(rtrim(rtrim(number_format((float) $stu['saved_mark'], 2), '0'), '.')) : ''; ?>"
                                           placeholder="0">
                                <?php else: ?>
                                    <div class="bg-light text-center text-muted small rounded py-1" title="<?php echo $h(ea_mark_state_label($st)); ?> — মার্ক দেওয়া যাবে না">— <?php echo $h(ea_mark_state_label($st)); ?></div>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-center mt-4">
            <button type="submit" name="save_marks" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;" <?php echo $any_open ? '' : 'disabled'; ?>>Save Marks</button>
        </div>
    </form>
    <?php
}
}

if (!function_exists('mes_load_subterm_columns')) {
/**
 * Load Monthly Exam column(s) for a main Exam Term:
 *   1) Direct Additive Mode: when Full Marks (e.g. 50) > Sum of Assigned Parts (e.g. Written 40),
 *      loads Monthly Exam marks (raw scale, with scale factor to remaining share),
 *      editable & badged "From Monthly Exam", with null for missing marks (preserving 0.0).
 *   2) Linked Sub-Term Composition Mode: when rc_term_composition() has sub-terms with weight_pct > 0,
 *      loads editable Monthly Exam columns (raw scale, with scale factor to weighted share).
 */
function mes_load_subterm_columns(PDO $pdo, int $class_id, int $term_id, int $subject_id, array $student_ids): array
{
    if ($class_id <= 0 || $term_id <= 0 || $subject_id <= 0) {
        return [];
    }
    require_once __DIR__ . '/report_card_helpers.php';
    if (rc_term_is_monthly($pdo, $term_id)) {
        return [];
    }
    rc_ensure_assign_pass_mark_column($pdo);

    $student_ids = array_values(array_unique(array_filter(array_map('intval', $student_ids))));

    // Load main term subject Full Marks & Sum of Assigned Parts (excluding any legacy manual Monthly part)
    $fms_val = 0.0;
    $assigned_sum = 0.0;
    try {
        $eas_cols = rc_table_column_names($pdo, 'exam_assign_subjects');
        $sel_fms = in_array('full_mark_subject', $eas_cols, true) ? 'eas.full_mark_subject' : 'eas.full_mark_exam AS full_mark_subject';
        $st_main = $pdo->prepare(
            "SELECT eas.part_id, {$sel_fms}, eas.full_mark_exam, p.part_name, COALESCE(p.part_short_name, '') AS part_short_name
             FROM exam_assign_subjects eas
             INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
             WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0"
        );
        $st_main->execute([$class_id, $term_id, $subject_id]);
        foreach ($st_main->fetchAll(PDO::FETCH_ASSOC) as $mr) {
            $ck = rc_match_component_key((string) ($mr['part_name'] ?? ''), (string) ($mr['part_short_name'] ?? ''));
            if ($ck === 'monthly') {
                continue;
            }
            $fms_r = (float) ($mr['full_mark_subject'] ?? 0);
            if ($fms_r > $fms_val) {
                $fms_val = $fms_r;
            }
            $assigned_sum += (float) ($mr['full_mark_exam'] ?? 0);
        }
    } catch (Throwable $e) {}

    $gap = ($fms_val > $assigned_sum + 0.009 && $assigned_sum > 0) ? round($fms_val - $assigned_sum, 2) : 0.0;

    $load_parts_meta = static function (int $mtid) use ($pdo, $class_id, $subject_id): array {
        $part_ids = [];
        $part_fulls = [];
        $raw_full = 0.0;
        if ($mtid <= 0) {
            return [$part_ids, $part_fulls, $raw_full];
        }
        try {
            $st = $pdo->prepare(
                "SELECT eas.part_id, eas.full_mark_exam
                 FROM exam_assign_subjects eas
                 INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                 WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0
                 ORDER BY p.rank ASC, p.id ASC"
            );
            $st->execute([$class_id, $mtid, $subject_id]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                $pid = (int) ($rr['part_id'] ?? 0);
                $pf  = (float) ($rr['full_mark_exam'] ?? 0);
                if ($pid > 0 && $pf > 0) {
                    $part_ids[] = $pid;
                    $part_fulls[$pid] = $pf;
                    $raw_full += $pf;
                }
            }
        } catch (Throwable $e) {}
        return [$part_ids, $part_fulls, round($raw_full, 2)];
    };

    $load_raw_marks = static function (int $mtid) use ($pdo, $subject_id, $student_ids): array {
        $entered_raw = [];
        if ($mtid <= 0 || !$student_ids) {
            return $entered_raw;
        }
        $in_s = implode(',', array_fill(0, count($student_ids), '?'));
        try {
            $ms = $pdo->prepare(
                "SELECT student_id, SUM(marks_obtained) AS total_obt, COUNT(marks_obtained) AS cnt
                 FROM exam_marks
                 WHERE term_id IN (?) AND subject_id=? AND student_id IN ($in_s)
                 GROUP BY student_id"
            );
            $ms->execute(array_merge([$mtid, $subject_id], $student_ids));
            foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                if ((int) ($mr['cnt'] ?? 0) > 0 && $mr['total_obt'] !== null) {
                    $entered_raw[(int) $mr['student_id']] = round((float) $mr['total_obt'], 2);
                }
            }
        } catch (Throwable $e) {}
        return $entered_raw;
    };

    $build_values_pending = static function (array $entered_raw) use ($student_ids): array {
        $values = [];
        $pending = [];
        foreach ($student_ids as $stid) {
            if (array_key_exists($stid, $entered_raw)) {
                $values[$stid] = (float) $entered_raw[$stid];
                $pending[$stid] = false;
            } else {
                $values[$stid] = null;
                $pending[$stid] = true;
            }
        }
        return [$values, $pending];
    };

    // 1) Direct Additive Monthly Mode (e.g. Full Marks = 50, Written = 40 -> Monthly = 10)
    if ($gap > 0) {
        $m_terms = rc_discover_monthly_source_terms($pdo, $term_id, $class_id);
        $cnt_m = count($m_terms);

        if ($cnt_m === 0) {
            [$values, $pending] = $build_values_pending([]);
            return [[
                'term_id'           => 0,
                'name'              => 'Monthly Exam',
                'weight'            => $fms_val > 0 ? round(($gap / $fms_val) * 100.0, 2) : 0.0,
                'sub_full_marks'    => $fms_val,
                'scaled_full'       => $gap,
                'raw_full'          => $gap,
                'max'               => $gap,
                'scale'             => 1.0,
                'part_count'        => 0,
                'target_part_id'    => 0,
                'part_ids'          => [],
                'part_fulls'        => [],
                'editable'          => true,
                'from_monthly_exam' => true,
                'direct_additive'   => true,
                'values'            => $values,
                'pending'           => $pending,
            ]];
        }

        if ($cnt_m === 1) {
            $mtid = (int) ($m_terms[0]['id'] ?? 0);
            $m_name = trim((string) ($m_terms[0]['name'] ?? '')) !== ''
                ? (string) $m_terms[0]['name']
                : 'Monthly Exam';
            [$part_ids, $part_fulls, $raw_full] = $load_parts_meta($mtid);
            $part_count = count($part_ids);
            if ($raw_full <= 0) {
                $raw_full = $gap;
            }
            $scale = $raw_full > 0 ? ($gap / $raw_full) : 1.0;
            $entered_raw = $load_raw_marks($mtid);
            [$values, $pending] = $build_values_pending($entered_raw);

            return [[
                'term_id'           => $mtid,
                'name'              => $m_name,
                'weight'            => $fms_val > 0 ? round(($gap / $fms_val) * 100.0, 2) : 0.0,
                'sub_full_marks'    => $fms_val,
                'scaled_full'       => $gap,
                'raw_full'          => $raw_full,
                'max'               => $raw_full,
                'scale'             => $scale,
                'part_count'        => $part_count,
                'target_part_id'    => $part_count === 1 ? (int) $part_ids[0] : 0,
                'part_ids'          => $part_ids,
                'part_fulls'        => $part_fulls,
                'editable'          => true,
                'from_monthly_exam' => true,
                'direct_additive'   => true,
                'values'            => $values,
                'pending'           => $pending,
            ]];
        }

        // > 1 linked sub-terms: emit separate editable columns (never collapse into $m_tids[0])
        $sub_metas = [];
        $total_raw_full = 0.0;
        foreach ($m_terms as $mt) {
            $mtid = (int) ($mt['id'] ?? 0);
            if ($mtid <= 0) { continue; }
            [$part_ids, $part_fulls, $raw_full] = $load_parts_meta($mtid);
            $total_raw_full = round($total_raw_full + $raw_full, 2);
            $sub_metas[] = [
                'term_id'    => $mtid,
                'name'       => trim((string) ($mt['name'] ?? '')) !== '' ? (string) $mt['name'] : ('Monthly #' . $mtid),
                'part_ids'   => $part_ids,
                'part_fulls' => $part_fulls,
                'raw_full'   => $raw_full,
            ];
        }

        $has_assigned_subset = ($total_raw_full > 0);
        $emit_metas = $has_assigned_subset
            ? array_values(array_filter($sub_metas, static fn($sm) => $sm['raw_full'] > 0))
            : $sub_metas;

        $out = [];
        $n_emit = count($emit_metas);
        $running_scaled = 0.0;
        $allocated = [];
        foreach ($emit_metas as $idx => $sm) {
            $is_last = ($idx === $n_emit - 1);
            if ($is_last) {
                $scaled_full = round($gap - $running_scaled, 2);
            } elseif ($has_assigned_subset && $total_raw_full > 0) {
                $scaled_full = round($gap * ($sm['raw_full'] / $total_raw_full), 2);
            } else {
                $scaled_full = round($gap / $n_emit, 2);
            }
            $running_scaled = round($running_scaled + $scaled_full, 2);
            $allocated[$idx] = $scaled_full;
        }

        $sibling_unassigned_terms = [];
        if (!$has_assigned_subset) {
            foreach ($emit_metas as $idx => $sm) {
                $sibling_unassigned_terms[] = [
                    'term_id'  => (int) $sm['term_id'],
                    'raw_full' => (float) $allocated[$idx],
                ];
            }
        }

        foreach ($emit_metas as $idx => $sm) {
            $mtid = $sm['term_id'];
            $scaled_full = (float) $allocated[$idx];
            $raw_full = $sm['raw_full'] > 0 ? $sm['raw_full'] : $scaled_full;
            $scale = $raw_full > 0 ? ($scaled_full / $raw_full) : 1.0;
            $part_ids = $sm['part_ids'];
            $part_count = count($part_ids);
            $entered_raw = $load_raw_marks($mtid);
            [$values, $pending] = $build_values_pending($entered_raw);

            $out[] = [
                'term_id'                  => $mtid,
                'name'                     => $sm['name'],
                'weight'                   => $fms_val > 0 ? round(($scaled_full / $fms_val) * 100.0, 2) : 0.0,
                'sub_full_marks'           => $fms_val,
                'scaled_full'              => $scaled_full,
                'raw_full'                 => $raw_full,
                'max'                      => $raw_full,
                'scale'                    => $scale,
                'part_count'               => $part_count,
                'target_part_id'           => $part_count === 1 ? (int) $part_ids[0] : 0,
                'part_ids'                 => $part_ids,
                'part_fulls'               => $sm['part_fulls'],
                'sibling_unassigned_terms' => $sibling_unassigned_terms,
                'editable'                 => true,
                'from_monthly_exam'        => true,
                'direct_additive'          => true,
                'values'                   => $values,
                'pending'                  => $pending,
            ];
        }
        return $out;
    }

    // 2) Linked Sub-Term Weight Composition Mode (editable, synced with Monthly Exam)
    $comp = rc_term_composition($pdo, $term_id, $class_id);
    if (!$comp || empty($comp['subs'])) {
        return [];
    }

    $fm_map = rc_subject_full_marks_map($pdo, [$subject_id]);
    $sub_full_marks = isset($fm_map[$subject_id]) && (float) $fm_map[$subject_id] > 0 ? (float) $fm_map[$subject_id] : 0.0;
    if ($fms_val > 0 && $sub_full_marks <= 0) {
        $sub_full_marks = $fms_val;
    }
    if ($sub_full_marks <= 0) {
        try {
            $mp_st = $pdo->prepare("SELECT part_id, full_mark_exam FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND subject_id=? AND status='Active' AND full_mark_exam > 0");
            $mp_st->execute([$class_id, $term_id, $subject_id]);
            $fpid = (int) ($comp['fpart'][$subject_id] ?? ($comp['fpart'][0] ?? 0));
            $t_parts = []; $f_parts = [];
            foreach ($mp_st->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                if ((float) $comp['formative_w'] > 0 && $fpid > 0 && (int) $mr['part_id'] === $fpid) {
                    $f_parts[] = $mr;
                } else {
                    $t_parts[] = $mr;
                }
            }
            $inferred_scale = rc_compose_subject_scale(null, $t_parts, $f_parts, (float) $comp['own_w'], (float) $comp['formative_w']);
            $sub_full_marks = round($inferred_scale * 100.0, 2);
        } catch (Throwable $e) {
            $sub_full_marks = 100.0;
        }
    }
    if ($sub_full_marks <= 0) {
        $sub_full_marks = 100.0;
    }

    $out = [];
    foreach ($comp['subs'] as $sub) {
        $sub_tid = (int) ($sub['id'] ?? 0);
        $weight = (float) ($sub['weight'] ?? 0);
        if ($sub_tid <= 0 || $weight <= 0) {
            continue;
        }
        $scaled_full = round($sub_full_marks * ($weight / 100.0), 2);
        if ($scaled_full <= 0) {
            continue;
        }

        [$part_ids, $part_fulls, $raw_full] = $load_parts_meta($sub_tid);
        $part_count = count($part_ids);
        if ($raw_full <= 0) {
            $raw_full = $scaled_full;
        }
        $scale = $raw_full > 0 ? ($scaled_full / $raw_full) : 1.0;

        $entered_raw = $load_raw_marks($sub_tid);
        [$values, $pending] = $build_values_pending($entered_raw);

        $out[] = [
            'term_id'           => $sub_tid,
            'name'              => (string) ($sub['name'] ?? ('Sub-Term #' . $sub_tid)),
            'weight'            => $weight,
            'sub_full_marks'    => $sub_full_marks,
            'scaled_full'       => $scaled_full,
            'raw_full'          => $raw_full,
            'max'               => $raw_full,
            'scale'             => $scale,
            'part_count'        => $part_count,
            'target_part_id'    => $part_count === 1 ? (int) $part_ids[0] : 0,
            'part_ids'          => $part_ids,
            'part_fulls'        => $part_fulls,
            'editable'          => true,
            'from_monthly_exam' => true,
            'direct_additive'   => false,
            'values'            => $values,
            'pending'           => $pending,
        ];
    }
    return $out;
}
}

if (!function_exists('mes_render_multipart_subject_form')) {
/**
 * Dynamic multi-part Marks Entry form: renders one column per active assigned exam_part
 * (e.g., Written, Oral, Formative, MCQ, Practical, or any custom part) + optional dynamic
 * Monthly / Sub-Term columns (from rc_term_composition) + live row Total.
 * Admin ($is_admin = true) always has full edit access; Teachers obey ea_mark_states per part.
 */
function mes_render_multipart_subject_form(
    PDO $pdo,
    int $sel_class,
    int $sel_shift,
    int $sel_section,
    int $sel_term,
    int $sel_subject,
    int $sel_group,
    array $assigned_parts,
    array $students,
    array $marks_map,
    array $att_map,
    bool $is_admin = false,
    array $subterm_cols = []
): void {
    $h = static function ($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); };
    $fmt = static function ($v): string { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };

    $stids = array_map(static function ($r) { return (int) $r['id']; }, $students);
    $gates = [];
    $sub_gates = [];
    $sub_has_att = [];
    if (!$is_admin) {
        foreach ($assigned_parts as $ap) {
            $pid = (int) $ap['part_id'];
            $gates[$pid] = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $pid, $stids, [$sel_subject]);
        }
        foreach ($subterm_cols as $sc) {
            if (!empty($sc['editable']) && (int) ($sc['part_count'] ?? 0) >= 1) {
                $sub_tid = (int) $sc['term_id'];
                $pids = !empty($sc['part_ids'])
                    ? array_values(array_filter(array_map('intval', (array) $sc['part_ids'])))
                    : ((int) ($sc['target_part_id'] ?? 0) > 0 ? [(int) $sc['target_part_id']] : []);
                if (!$pids) { continue; }
                $sub_gates[$sub_tid] = [];
                $sub_has_att[$sub_tid] = false;
                foreach ($pids as $pid) {
                    $g = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sub_tid, $pid, $stids, [$sel_subject]);
                    $sub_gates[$sub_tid][$pid] = $g;
                    if (!empty($g['has_att'])) {
                        $sub_has_att[$sub_tid] = true;
                    }
                }
            }
        }
    }
    $total_full = 0.0;
    foreach ($assigned_parts as $ap) {
        $total_full += (float) $ap['full_mark_exam'];
    }
    foreach ($subterm_cols as $sc) {
        $total_full += (float) $sc['scaled_full'];
    }
    $pass_mark_subject = null;
    try {
        rc_ensure_assign_pass_mark_column($pdo);
        $eas_cols = rc_table_column_names($pdo, 'exam_assign_subjects');
        if (in_array('pass_mark_subject', $eas_cols, true)) {
            $pm_st = $pdo->prepare("SELECT MAX(pass_mark_subject) FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND subject_id=? AND status='Active' AND full_mark_exam > 0");
            $pm_st->execute([$sel_class, $sel_term, $sel_subject]);
            $pm_raw = $pm_st->fetchColumn();
            if ($pm_raw !== false && $pm_raw !== null && $pm_raw !== '') {
                $pass_mark_subject = (float) $pm_raw;
            }
        }
    } catch (Throwable $e) {}

    $any_open = $is_admin;
    if (!$is_admin) {
        foreach ($assigned_parts as $ap) {
            $pid = (int) $ap['part_id'];
            foreach ($stids as $stid) {
                if (($gates[$pid]['state'][$stid][$sel_subject] ?? '') === 'open') {
                    $any_open = true;
                    break 2;
                }
            }
        }
        if (!$any_open) {
            foreach ($subterm_cols as $sc) {
                $sub_tid = (int) $sc['term_id'];
                if (empty($sub_has_att[$sub_tid])) { continue; }
                foreach (($sub_gates[$sub_tid] ?? []) as $g) {
                    if (empty($g['has_att'])) { continue; }
                    foreach ($stids as $stid) {
                        if (($g['state'][$stid][$sel_subject] ?? '') === 'open') {
                            $any_open = true;
                            break 3;
                        }
                    }
                }
            }
        }
    }
    ?>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <div class="small text-muted">
            <?php if ($is_admin): ?>
                <span class="badge bg-success-subtle text-success me-1">Admin Full Access</span> সব অ্যাসাইন করা Exam Part একসাথে এন্ট্রি/এডিট করতে পারবেন (Enter চাপলে নিচের ঘরে যাবে)।
            <?php else: ?>
                ধূসর ঘর = Eligible নয় / Attendance নেওয়া হয়নি / Absent — এসব ঘরে মার্ক দেওয়া যাবে না।
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-primary-subtle text-primary">Total Full Mark: <?php echo $h($fmt($total_full)); ?></span>
            <?php if ($pass_mark_subject !== null): ?>
                <span class="badge bg-warning-subtle text-dark border border-warning-subtle">Overall Pass Mark: <?php echo $h($fmt($pass_mark_subject)); ?></span>
            <?php endif; ?>
        </div>
    </div>
    <form method="POST" action="index.php?page=result_marks_entry_subject" id="marksForm" data-pass-mark="<?php echo $pass_mark_subject !== null ? $h(number_format($pass_mark_subject, 4, '.', '')) : ''; ?>">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $sel_shift; ?>">
        <input type="hidden" name="section_id" value="<?php echo $sel_section; ?>">
        <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
        <input type="hidden" name="part_id" value="0">
        <input type="hidden" name="subject_id" value="<?php echo $sel_subject; ?>">
        <input type="hidden" name="group_id" value="<?php echo (int) $sel_group; ?>">

        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle m-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:48px;" class="text-center">Sl.</th>
                        <th style="width:100px;">Student ID</th>
                        <th style="min-width:165px;">Name</th>
                        <th style="width:65px;" class="text-center">Roll</th>
                        <?php foreach ($assigned_parts as $ap): ?>
                            <th style="min-width:125px;" class="text-center">
                                <?php echo $h($ap['part_name']); ?><br>
                                <span class="text-warning fw-bold small">(Max: <?php echo $h($fmt($ap['full_mark_exam'])); ?>)</span>
                            </th>
                        <?php endforeach; ?>
                        <?php foreach ($subterm_cols as $sc):
                            $show_conv = !empty($sc['editable']) && abs((float) $sc['raw_full'] - (float) $sc['scaled_full']) > 0.001;
                        ?>
                            <th style="min-width:155px;" class="text-center bg-info-subtle">
                                <?php echo $h($sc['name']); ?>
                                <?php if (!empty($sc['from_monthly_exam']) || empty($sc['editable'])): ?>
                                    <span class="badge bg-info text-dark ms-1" style="font-size:9.5px;" title="Synced with Monthly Exam">From Monthly Exam</span>
                                <?php endif; ?><br>
                                <span class="text-warning fw-bold small">
                                    (Full: <?php echo $h($fmt($sc['max'])); ?><?php if ($show_conv): ?> &rarr; <?php echo $h($fmt($sc['scaled_full'])); ?><?php endif; ?>)
                                </span>
                            </th>
                        <?php endforeach; ?>
                        <th style="width:110px;" class="text-center">
                            Total<br>
                            <span class="text-muted fw-normal small">(<?php echo $h($fmt($total_full)); ?><?php echo $pass_mark_subject !== null ? ' / Pass ' . $h($fmt($pass_mark_subject)) : ''; ?>)</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php $srl = 1; foreach ($students as $stu):
                        $stid = (int) $stu['id'];
                        $row_sum = 0.0;
                        $has_any = false;
                        $is_abs_any = false;
                        $stu_open_any = false;
                        foreach ($assigned_parts as $ap) {
                            $pid = (int) $ap['part_id'];
                            if (($att_map[$stid][$pid] ?? '') === 'Absent') {
                                $is_abs_any = true;
                            }
                            if (!$is_admin && ($gates[$pid]['state'][$stid][$sel_subject] ?? '') === 'open') {
                                $stu_open_any = true;
                            }
                            if (isset($marks_map[$stid][$pid]) && $marks_map[$stid][$pid] !== null) {
                                $row_sum += (float) $marks_map[$stid][$pid];
                                $has_any = true;
                            }
                        }
                        foreach ($subterm_cols as $sc) {
                            $sv = $sc['values'][$stid] ?? null;
                            $is_pend = !empty($sc['pending'][$stid]);
                            if ($sv !== null) {
                                $sc_factor = !empty($sc['editable']) ? (float) $sc['scale'] : 1.0;
                                $row_sum += ((float) $sv) * $sc_factor;
                                if (!$is_pend) {
                                    $has_any = true;
                                }
                            }
                        }
                        $row_passed = ($pass_mark_subject !== null && $has_any) ? (($row_sum + 0.0001) >= $pass_mark_subject) : null;
                    ?>
                        <tr data-mp-row="<?php echo $stid; ?>">
                            <td class="text-center"><?php echo $srl++; ?></td>
                            <td class="text-primary fw-bold small"><?php echo $h($stu['student_id']); ?></td>
                            <td>
                                <?php if (!empty($stu['photo_path'])): ?>
                                    <img src="../<?php echo $h($stu['photo_path']); ?>" style="width:24px;height:24px;object-fit:cover;border-radius:50%;margin-right:6px;">
                                <?php endif; ?>
                                <?php echo $h($stu['name_en']); ?>
                                <?php if ($is_abs_any): ?><span class="badge bg-danger ms-1" style="font-size:10px;">Ab</span><?php endif; ?>
                            </td>
                            <td class="text-center fw-bold"><?php echo $h($stu['roll_no']); ?></td>
                            <?php foreach ($assigned_parts as $ap):
                                $pid = (int) $ap['part_id'];
                                $fm_p = (float) $ap['full_mark_exam'];
                                $val = $marks_map[$stid][$pid] ?? null;
                                $att = $att_map[$stid][$pid] ?? '';
                                $st = $is_admin ? 'open' : ($gates[$pid]['state'][$stid][$sel_subject] ?? 'noelig');
                            ?>
                                <td>
                                    <?php if ($st === 'open'): ?>
                                        <div class="d-flex align-items-center gap-1">
                                            <input type="number" step="0.01" min="0" max="<?php echo $h($fm_p); ?>"
                                                   name="marks_multi[<?php echo $stid; ?>][<?php echo $pid; ?>]"
                                                   class="form-control form-control-sm text-end mp-mark-inp"
                                                   data-row="<?php echo $stid; ?>"
                                                   data-scale="1"
                                                   data-editable="1"
                                                   value="<?php echo $val !== null ? $h($fmt($val)) : ''; ?>"
                                                   placeholder="—">
                                            <?php if ($is_admin && $att === 'Absent'): ?>
                                                <span class="badge bg-danger-subtle text-danger" style="font-size:9px;" title="মার্ক সেভ করলে Present হবে">Ab</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <div class="bg-light text-center text-muted small rounded py-1" title="<?php echo $h(ea_mark_state_label($st)); ?>">—</div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <?php foreach ($subterm_cols as $sc):
                                $sub_tid = (int) $sc['term_id'];
                                $sv = $sc['values'][$stid] ?? null;
                                $is_pend = !empty($sc['pending'][$stid]);
                                $is_ed = !empty($sc['editable']);
                                $cell_max = (float) $sc['max'];
                                if ($is_ed) {
                                    if ($is_admin) {
                                        $sub_st = 'open';
                                    } elseif ((int) ($sc['part_count'] ?? 0) >= 1 && !empty($sub_has_att[$sub_tid])) {
                                        $open_pids = [];
                                        $fallback_st = null;
                                        foreach (($sub_gates[$sub_tid] ?? []) as $pid_g => $g) {
                                            if (empty($g['has_att'])) { continue; }
                                            $st_p = $g['state'][$stid][$sel_subject] ?? 'noelig';
                                            if ($st_p === 'open') {
                                                $open_pids[] = (int) $pid_g;
                                            } elseif ($fallback_st === null || $st_p === 'absent') {
                                                $fallback_st = $st_p;
                                            }
                                        }
                                        if ($open_pids) {
                                            $sub_st = 'open';
                                            $all_pids = !empty($sc['part_ids'])
                                                ? array_values(array_filter(array_map('intval', (array) $sc['part_ids'])))
                                                : [];
                                            $pfulls = is_array($sc['part_fulls'] ?? null) ? $sc['part_fulls'] : [];
                                            if ($all_pids && count($open_pids) < count($all_pids) && $pfulls) {
                                                $open_max = 0.0;
                                                foreach ($open_pids as $opid) {
                                                    $open_max += (float) ($pfulls[$opid] ?? 0.0);
                                                }
                                                $cell_max = round($open_max, 2);
                                            }
                                        } else {
                                            $sub_st = $fallback_st ?? 'noelig';
                                        }
                                    } else {
                                        $sub_st = $stu_open_any ? 'open' : 'noelig';
                                    }
                                }
                            ?>
                                <td class="<?php echo $is_ed ? '' : 'bg-light'; ?>">
                                    <?php if (!$is_ed): ?>
                                        <div class="d-flex align-items-center justify-content-end gap-1">
                                            <input type="number" step="0.01"
                                                   class="form-control form-control-sm text-end mp-mark-inp bg-light text-muted"
                                                   style="max-width:76px;"
                                                   data-row="<?php echo $stid; ?>"
                                                   data-scale="1"
                                                   data-auto-monthly="1"
                                                   data-pending="<?php echo $is_pend ? '1' : '0'; ?>"
                                                   value="<?php echo $sv !== null ? $h($fmt($sv)) : ''; ?>"
                                                   placeholder="—"
                                                   title="<?php echo $h($sc['name']); ?>">
                                        </div>
                                    <?php elseif ($sub_st === 'open'): ?>
                                        <input type="number" step="0.01" min="0" max="<?php echo $h($cell_max); ?>"
                                               name="marks_subterm[<?php echo $stid; ?>][<?php echo $sub_tid; ?>]"
                                               class="form-control form-control-sm text-end mp-mark-inp"
                                               data-row="<?php echo $stid; ?>"
                                               data-scale="<?php echo $h(number_format((float) $sc['scale'], 6, '.', '')); ?>"
                                               data-editable="1"
                                               data-monthly-input="1"
                                               value="<?php echo $sv !== null ? $h($fmt($sv)) : ''; ?>"
                                               <?php if ($cell_max < (float) $sc['max'] - 0.001): ?>title="Partial Monthly parts open (Max: <?php echo $h($fmt($cell_max)); ?>)"<?php endif; ?>
                                               placeholder="—">
                                    <?php else: ?>
                                        <div class="bg-light text-center text-muted small rounded py-1" title="<?php echo $h(ea_mark_state_label($sub_st)); ?>">—</div>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="text-center fw-bold">
                                <span class="mp-row-total" data-row-total="<?php echo $stid; ?>"><?php echo $has_any ? $h($fmt($row_sum)) : '—'; ?></span>
                                <?php if ($pass_mark_subject !== null): ?>
                                    <span class="badge ms-1 mp-row-status <?php echo $row_passed === null ? 'd-none' : ($row_passed ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger'); ?>"
                                          data-row-status="<?php echo $stid; ?>"
                                          style="font-size:9.5px;"><?php echo $row_passed === null ? '' : ($row_passed ? 'Pass' : 'Fail'); ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-center mt-4">
            <button type="submit" name="save_marks_multi" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;" <?php echo $any_open ? '' : 'disabled'; ?>>
                <i class="fa-solid fa-floppy-disk me-1"></i> Save All Parts Marks
            </button>
        </div>
    </form>
    <?php
}
}

if (!function_exists('mes_save_subterm_marks')) {
/**
 * Shared two-way Monthly Exam save & sync engine.
 *
 * $opts keys:
 *   - session_id (int)
 *   - class_id (int)
 *   - shift_id (int)
 *   - section_id (int)
 *   - term_id (int) : Main exam term ID
 *   - subject_id (int)
 *   - marks_subterm (array) : [student_id => [sub_term_id => raw_input]]
 *   - scoped_stids (array, optional) : pre-scoped student IDs
 *   - is_teacher_ctx (bool, optional, default false)
 *   - stu_open_main (array, optional) : [student_id => bool] main-term open eligibility map
 *   - resolved_monthly_term_id (int, optional) : shared Monthly Exam term ID across subjects
 *   - in_transaction (bool, optional, default false) : true when caller already opened a transaction
 *
 * Returns:
 *   [
 *     'count' => int,
 *     'deleted' => int,
 *     'bad_range' => int,
 *     'blocked' => int,
 *     'sub_locked_skip' => int,
 *     'main_locked' => bool,
 *     'resolved_monthly_term_id' => int,
 *     'touched_terms' => int[],
 *   ]
 */
function mes_save_subterm_marks(PDO $pdo, array $opts): array
{
    require_once __DIR__ . '/report_card_helpers.php';

    $session_id               = (int) ($opts['session_id'] ?? 0);
    $class_id                 = (int) ($opts['class_id'] ?? 0);
    $shift_id                 = (int) ($opts['shift_id'] ?? 0);
    $section_id               = (int) ($opts['section_id'] ?? 0);
    $term_id                  = (int) ($opts['term_id'] ?? 0);
    $subject_id               = (int) ($opts['subject_id'] ?? 0);
    $marks_subterm            = (array) ($opts['marks_subterm'] ?? []);
    $is_teacher_ctx           = !empty($opts['is_teacher_ctx']);
    $stu_open_main            = (array) ($opts['stu_open_main'] ?? []);
    $resolved_monthly_term_id = (int) ($opts['resolved_monthly_term_id'] ?? 0);
    $in_transaction           = !empty($opts['in_transaction']);

    $res = [
        'count'                    => 0,
        'deleted'                  => 0,
        'bad_range'                => 0,
        'blocked'                  => 0,
        'sub_locked_skip'          => 0,
        'main_locked'              => false,
        'resolved_monthly_term_id' => $resolved_monthly_term_id,
        'touched_terms'            => [],
    ];

    if ($class_id <= 0 || $term_id <= 0 || $subject_id <= 0 || !$marks_subterm) {
        return $res;
    }

    // Pre-transaction DDL safety
    if (!$in_transaction) {
        rc_pct_ensure_term_columns($pdo);
        rc_ensure_assign_pass_mark_column($pdo);
        rc_lock_ensure_tables($pdo);
    }

    if (rc_is_result_locked($pdo, $session_id, $class_id, $term_id)) {
        $res['main_locked'] = true;
        return $res;
    }

    $posted_stids = array_values(array_unique(array_filter(array_map('intval', array_keys($marks_subterm)), static fn($id) => $id > 0)));
    if (isset($opts['scoped_stids']) && is_array($opts['scoped_stids'])) {
        $scoped_stids = array_values(array_unique(array_filter(array_map('intval', $opts['scoped_stids']), static fn($id) => $id > 0)));
    } else {
        $scoped_stids = result_scope_students($pdo, $posted_stids, $class_id, $shift_id, $section_id);
    }
    if (!$scoped_stids) {
        return $res;
    }
    $scoped_map = array_flip($scoped_stids);

    $subterm_cols = mes_load_subterm_columns($pdo, $class_id, $term_id, $subject_id, $scoped_stids);
    if (!$subterm_cols) {
        return $res;
    }

    $subterm_by_id = [];
    foreach ($subterm_cols as $sc0) {
        $subterm_by_id[(int) $sc0['term_id']] = $sc0;
    }

    // Group posted sub-term inputs by sub_term_id (mapping key 0 to resolved/single direct-additive Monthly term when needed)
    $by_sub_term = [];
    foreach ($marks_subterm as $stid_raw => $sub_vals) {
        $stid = (int) $stid_raw;
        if ($stid <= 0 || !isset($scoped_map[$stid]) || !is_array($sub_vals)) {
            continue;
        }
        foreach ($sub_vals as $sub_tid_raw => $m_raw) {
            $sub_tid = (int) $sub_tid_raw;
            if (!isset($subterm_by_id[$sub_tid]) && $sub_tid === 0) {
                if ($resolved_monthly_term_id > 0 && isset($subterm_by_id[$resolved_monthly_term_id])) {
                    $sub_tid = $resolved_monthly_term_id;
                } elseif (count($subterm_cols) === 1 && !empty($subterm_cols[0]['direct_additive'])) {
                    $sub_tid = (int) $subterm_cols[0]['term_id'];
                }
            }
            if (!isset($subterm_by_id[$sub_tid]) || empty($subterm_by_id[$sub_tid]['editable'])) {
                continue;
            }
            $by_sub_term[$sub_tid][$stid] = trim((string) $m_raw);
        }
    }
    if (!$by_sub_term) {
        return $res;
    }

    // Build Teacher main-term fallback open eligibility if not provided by caller
    if ($is_teacher_ctx && !$stu_open_main) {
        try {
            $ap_st = $pdo->prepare(
                "SELECT eas.part_id, p.part_name, COALESCE(p.part_short_name, '') AS part_short_name
                 FROM exam_assign_subjects eas
                 INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                 WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0"
            );
            $ap_st->execute([$class_id, $term_id, $subject_id]);
            foreach ($ap_st->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                if (rc_match_component_key((string) ($ar['part_name'] ?? ''), (string) ($ar['part_short_name'] ?? '')) === 'monthly') {
                    continue;
                }
                $g_main = ea_mark_states($pdo, $class_id, $shift_id, $section_id, $term_id, (int) $ar['part_id'], $scoped_stids, [$subject_id]);
                foreach ($scoped_stids as $st0) {
                    if (($g_main['state'][$st0][$subject_id] ?? '') === 'open') {
                        $stu_open_main[$st0] = true;
                    }
                }
            }
        } catch (Throwable $e) {}
    }

    // Preload Teacher gates across ALL part_ids when part_count >= 1
    $sub_gates = [];
    $sub_has_att = [];
    if ($is_teacher_ctx) {
        foreach (array_keys($by_sub_term) as $sub_tid) {
            $sc = $subterm_by_id[$sub_tid];
            $pids = !empty($sc['part_ids'])
                ? array_values(array_filter(array_map('intval', (array) $sc['part_ids'])))
                : ((int) ($sc['target_part_id'] ?? 0) > 0 ? [(int) $sc['target_part_id']] : []);
            $sub_gates[$sub_tid] = [];
            $sub_has_att[$sub_tid] = false;
            foreach ($pids as $pid) {
                $g = ea_mark_states($pdo, $class_id, $shift_id, $section_id, $sub_tid, $pid, $scoped_stids, [$subject_id]);
                $sub_gates[$sub_tid][$pid] = $g;
                if (!empty($g['has_att'])) {
                    $sub_has_att[$sub_tid] = true;
                }
            }
        }
    }

    $up_mark = $pdo->prepare(
        "INSERT INTO exam_marks
            (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained)"
    );
    $del_mark = $pdo->prepare(
        "DELETE FROM exam_marks WHERE term_id=? AND part_id=? AND subject_id=? AND student_id=?"
    );
    $up_att_present = $pdo->prepare(
        "UPDATE exam_attendance_subject SET status='Present'
         WHERE term_id=? AND part_id=? AND subject_id=? AND student_id=? AND status='Absent'"
    );
    $up_sub_assign = $pdo->prepare(
        "INSERT INTO exam_assign_subjects
            (session_id, class_id, term_id, part_id, subject_id, full_mark_subject, pass_mark_subject, mark_for_term_percent, full_mark_exam, pass_mark_exam, pass_individual, fail_on_absent, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, 100, ?, 0, 0, 0, 'Active')
         ON DUPLICATE KEY UPDATE
            class_id = VALUES(class_id),
            full_mark_subject = VALUES(full_mark_subject),
            pass_mark_subject = VALUES(pass_mark_subject),
            full_mark_exam = VALUES(full_mark_exam),
            status = 'Active'"
    );

    $default_part_id = null;
    $touched = [];

    if (!$in_transaction) {
        $pdo->beginTransaction();
    }
    try {
        foreach ($by_sub_term as $sub_tid => $stu_vals) {
            $sc = $subterm_by_id[$sub_tid];
            $max_allowed = (float) $sc['max'];
            $monthly_term_id = (int) $sub_tid;

            $has_valid_numeric = false;
            foreach ($stu_vals as $m_str) {
                if ($m_str !== '' && is_numeric($m_str) && (float) $m_str >= 0 && (float) $m_str <= $max_allowed) {
                    $has_valid_numeric = true;
                    break;
                }
            }

            // No Monthly Exam term exists yet (direct_additive mode with sub_tid === 0)
            if ($monthly_term_id === 0) {
                if (!$has_valid_numeric) {
                    continue;
                }
                if ($resolved_monthly_term_id > 0) {
                    $monthly_term_id = $resolved_monthly_term_id;
                } else {
                    $recheck = rc_discover_monthly_source_terms($pdo, $term_id, $class_id);
                    if ($recheck) {
                        $monthly_term_id = (int) ($recheck[0]['id'] ?? 0);
                    }
                    if ($monthly_term_id <= 0) {
                        $mr_st = $pdo->prepare("SELECT rank FROM exam_terms WHERE id = ? LIMIT 1");
                        $mr_st->execute([$term_id]);
                        $main_rank = (int) ($mr_st->fetchColumn() ?: 0);
                        $new_rank = $main_rank - 1;
                        $ins_term = $pdo->prepare("INSERT INTO exam_terms (session_id, term_name, rank, status) VALUES (?, ?, ?, 'Active')");
                        $ins_term->execute([$session_id, 'Monthly Exam', $new_rank]);
                        $monthly_term_id = (int) $pdo->lastInsertId();
                        if ($monthly_term_id <= 0) {
                            $fb_t = $pdo->prepare("SELECT id FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
                            $fb_t->execute([$session_id]);
                            $monthly_term_id = (int) ($fb_t->fetchColumn() ?: 0);
                        }
                    }
                }
                if ($monthly_term_id <= 0) {
                    continue;
                }
                $resolved_monthly_term_id = $monthly_term_id;
                $res['resolved_monthly_term_id'] = $monthly_term_id;
            }

            if (rc_is_result_locked($pdo, $session_id, $class_id, $monthly_term_id)) {
                $res['sub_locked_skip']++;
                continue;
            }

            $part_ids = !empty($sc['part_ids'])
                ? array_values(array_filter(array_map('intval', (array) $sc['part_ids'])))
                : ((int) ($sc['target_part_id'] ?? 0) > 0 ? [(int) $sc['target_part_id']] : []);
            $part_fulls = is_array($sc['part_fulls'] ?? null) ? $sc['part_fulls'] : [];

            // If term was just created or reused from resolved_monthly_term_id, check existing parts on $monthly_term_id
            if (!$part_ids) {
                $chk_p = $pdo->prepare(
                    "SELECT eas.part_id, eas.full_mark_exam
                     FROM exam_assign_subjects eas
                     INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                     WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0
                     ORDER BY p.rank ASC, p.id ASC"
                );
                $chk_p->execute([$class_id, $monthly_term_id, $subject_id]);
                foreach ($chk_p->fetchAll(PDO::FETCH_ASSOC) as $cpr) {
                    $cpid = (int) $cpr['part_id'];
                    $cpf  = (float) $cpr['full_mark_exam'];
                    if ($cpid > 0 && $cpf > 0) {
                        $part_ids[] = $cpid;
                        $part_fulls[$cpid] = $cpf;
                    }
                }
            }

            // Auto-create exam_assign_subjects when 0 parts exist AND at least one valid numeric mark is posted
            if (!$part_ids && $has_valid_numeric) {
                if ($default_part_id === null) {
                    $dp = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id=? AND status='Active' ORDER BY rank ASC, id ASC");
                    $dp->execute([$session_id]);
                    $ep_rows = $dp->fetchAll(PDO::FETCH_ASSOC);
                    $default_part_id = 0;
                    foreach ($ep_rows as $epr) {
                        if (stripos((string) ($epr['part_name'] ?? ''), 'formative') === false) {
                            $default_part_id = (int) $epr['id'];
                            break;
                        }
                    }
                    if ($default_part_id <= 0 && !empty($ep_rows)) {
                        $default_part_id = (int) $ep_rows[0]['id'];
                    }
                }
                if ($default_part_id > 0) {
                    $assign_full = !empty($sc['direct_additive']) ? (float) $sc['raw_full'] : (float) $sc['scaled_full'];
                    $assign_pass = round($assign_full * 0.33, 2);
                    $up_sub_assign->execute([
                        $session_id,
                        $class_id,
                        $monthly_term_id,
                        $default_part_id,
                        $subject_id,
                        $assign_full,
                        $assign_pass,
                        $assign_full,
                    ]);
                    $part_ids = [$default_part_id];
                    $part_fulls[$default_part_id] = $assign_full;

                    if (!empty($sc['sibling_unassigned_terms']) && is_array($sc['sibling_unassigned_terms'])) {
                        $sib_chk = $pdo->prepare(
                            "SELECT eas.part_id
                             FROM exam_assign_subjects eas
                             INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                             WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0
                             ORDER BY p.rank ASC, p.id ASC"
                        );
                        foreach ($sc['sibling_unassigned_terms'] as $sib) {
                            $sib_tid = (int) ($sib['term_id'] ?? 0);
                            $sib_raw = (float) ($sib['raw_full'] ?? 0.0);
                            if ($sib_tid <= 0 || $sib_tid === $monthly_term_id || $sib_raw <= 0) {
                                continue;
                            }
                            if (rc_is_result_locked($pdo, $session_id, $class_id, $sib_tid)) {
                                continue;
                            }
                            $sib_chk->execute([$class_id, $sib_tid, $subject_id]);
                            if (!$sib_chk->fetchAll(PDO::FETCH_ASSOC)) {
                                $sib_pass = round($sib_raw * 0.33, 2);
                                $up_sub_assign->execute([
                                    $session_id,
                                    $class_id,
                                    $sib_tid,
                                    $default_part_id,
                                    $subject_id,
                                    $sib_raw,
                                    $sib_pass,
                                    $sib_raw,
                                ]);
                            }
                        }
                    }
                }
            }

            if (!$part_ids) {
                continue;
            }

            $touched[$monthly_term_id] = true;

            foreach ($stu_vals as $stid => $m_str) {
                $write_pids = $part_ids;
                $eff_max = $max_allowed;
                if ($is_teacher_ctx) {
                    if (!empty($sub_has_att[$sub_tid])) {
                        $open_pids = [];
                        foreach ($part_ids as $pid_chk) {
                            $g = $sub_gates[$sub_tid][$pid_chk] ?? null;
                            if ($g && !empty($g['has_att']) && ($g['state'][$stid][$subject_id] ?? '') === 'open') {
                                $open_pids[] = $pid_chk;
                            }
                        }
                        if (!$open_pids) {
                            $res['blocked']++;
                            continue;
                        }
                        $write_pids = $open_pids;
                        if (count($write_pids) < count($part_ids) && $part_fulls) {
                            $eff_max = 0.0;
                            foreach ($write_pids as $wpid) {
                                $eff_max += (float) ($part_fulls[$wpid] ?? 0.0);
                            }
                            $eff_max = round($eff_max, 2);
                        }
                    } elseif (empty($stu_open_main[$stid])) {
                        $res['blocked']++;
                        continue;
                    }
                }

                if ($m_str === '') {
                    foreach ($write_pids as $wpid) {
                        $del_mark->execute([$monthly_term_id, $wpid, $subject_id, $stid]);
                    }
                    $res['deleted']++;
                    continue;
                }

                if (!is_numeric($m_str) || (float) $m_str < 0 || (float) $m_str > $eff_max + 0.0001) {
                    $res['bad_range']++;
                    continue;
                }

                $val = round((float) $m_str, 2);
                if (count($write_pids) === 1) {
                    $wpid = (int) $write_pids[0];
                    $up_mark->execute([$session_id, $monthly_term_id, $wpid, $subject_id, $class_id, $shift_id, $section_id, $stid, $val]);
                    if (!$is_teacher_ctx) {
                        $up_att_present->execute([$monthly_term_id, $wpid, $subject_id, $stid]);
                    }
                } else {
                    $total_pfull = 0.0;
                    foreach ($write_pids as $wpid) {
                        $total_pfull += (float) ($part_fulls[$wpid] ?? 0.0);
                    }
                    $rem_cap = $total_pfull;
                    $running = 0.0;
                    $last_idx = count($write_pids) - 1;
                    foreach ($write_pids as $idx => $wpid) {
                        $pf = (float) ($part_fulls[$wpid] ?? 0.0);
                        $rem_cap = round($rem_cap - $pf, 2);
                        if ($idx === $last_idx) {
                            $part_val = round($val - $running, 2);
                        } else {
                            $raw_p = ($total_pfull > 0) ? round($val * ($pf / $total_pfull), 2) : 0.0;
                            $lo = max(0.0, round(($val - $running) - $rem_cap, 2));
                            $hi = min($pf > 0 ? $pf : $val, round($val - $running, 2));
                            if ($hi < $lo) {
                                $hi = $lo;
                            }
                            $part_val = max($lo, min($hi, $raw_p));
                        }
                        $part_val = max(0.0, min($pf > 0 ? $pf : $val, $part_val));
                        $running = round($running + $part_val, 2);
                        $up_mark->execute([$session_id, $monthly_term_id, $wpid, $subject_id, $class_id, $shift_id, $section_id, $stid, $part_val]);
                        if (!$is_teacher_ctx) {
                            $up_att_present->execute([$monthly_term_id, $wpid, $subject_id, $stid]);
                        }
                    }
                }
                $res['count']++;
            }
        }
        if (!$in_transaction) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if (!$in_transaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $res['touched_terms'] = array_keys($touched);
    return $res;
}
}

if (!function_exists('mxe_virtual_monthly_parts')) {
/**
 * Returns virtual Monthly Exam part options for Marks Entry (Exam) when a non-Monthly term
 * has Monthly Exam column(s) across active subjects of the selected class:
 *   - 1 distinct Monthly column -> [['id' => -1, 'part_name' => '<name> (Auto-Sync)', 'monthly_term_id' => $mtid]]
 *   - >1 distinct Monthly sub-terms -> [['id' => -(1000 + $mtid), 'part_name' => '<name> (Auto-Sync)', 'monthly_term_id' => $mtid], ...]
 */
function mxe_virtual_monthly_parts(PDO $pdo, int $class_id, int $term_id): array
{
    if ($class_id <= 0 || $term_id <= 0) {
        return [];
    }
    require_once __DIR__ . '/report_card_helpers.php';
    if (rc_term_is_monthly($pdo, $term_id)) {
        return [];
    }

    $subj_ids = [];
    try {
        $st = $pdo->prepare("SELECT id FROM academic_subjects WHERE class_id=? AND status='Active' ORDER BY sort_order ASC, id ASC");
        $st->execute([$class_id]);
        $subj_ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) {
        return [];
    }
    if (!$subj_ids) {
        return [];
    }

    $cols_by_tid = [];
    foreach ($subj_ids as $sid) {
        foreach (mes_load_subterm_columns($pdo, $class_id, $term_id, $sid, []) as $sc) {
            if (empty($sc['editable'])) {
                continue;
            }
            $mtid = (int) ($sc['term_id'] ?? 0);
            if (!isset($cols_by_tid[$mtid])) {
                $cols_by_tid[$mtid] = [
                    'monthly_term_id' => $mtid,
                    'name'            => trim((string) ($sc['name'] ?? '')) !== '' ? (string) $sc['name'] : 'Monthly Exam',
                ];
            }
        }
    }
    if (!$cols_by_tid) {
        return [];
    }

    if (count($cols_by_tid) === 1) {
        $only = reset($cols_by_tid);
        return [[
            'id'              => -1,
            'part_name'       => $only['name'] . ' (Auto-Sync)',
            'monthly_term_id' => (int) $only['monthly_term_id'],
        ]];
    }

    $out = [];
    foreach ($cols_by_tid as $c) {
        $mtid = (int) $c['monthly_term_id'];
        $out[] = [
            'id'              => -(1000 + $mtid),
            'part_name'       => $c['name'] . ' (Auto-Sync)',
            'monthly_term_id' => $mtid,
        ];
    }
    return $out;
}
}

if (!function_exists('mxe_resolve_virtual_monthly_term')) {
/**
 * Resolves a negative virtual part_id (-1 or -(1000 + $mtid)) to its descriptor
 * ['id' => int, 'part_name' => string, 'monthly_term_id' => int], or null if invalid.
 */
function mxe_resolve_virtual_monthly_term(PDO $pdo, int $class_id, int $term_id, int $part_id): ?array
{
    if ($part_id >= 0 || $class_id <= 0 || $term_id <= 0) {
        return null;
    }
    foreach (mxe_virtual_monthly_parts($pdo, $class_id, $term_id) as $vp) {
        if ((int) ($vp['id'] ?? 0) === $part_id) {
            return $vp;
        }
    }
    return null;
}
}

if (!function_exists('mx_render_exam_monthly_form')) {
/**
 * Marks Entry (Exam) matrix form for virtual Monthly Exam parts (part_id < 0).
 * Uses Admin Full Access model, hides subjects without a matching Monthly column,
 * and posts marks under marks_subterm[subject_id][student_id][monthly_term_id].
 */
function mx_render_exam_monthly_form(
    PDO $pdo,
    int $sel_class,
    int $sel_shift,
    int $sel_section,
    int $sel_term,
    int $sel_part,
    int $sel_group,
    array $subjects_list,
    array $students,
    array $vpart
): void {
    $h = static function ($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); };
    $fmt = static function ($v): string { return rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.'); };

    $stids = array_map(static fn($r) => (int) $r['id'], $students);
    $target_mtid = (int) ($vpart['monthly_term_id'] ?? 0);

    $filtered_subjects = [];
    $sub_cols = [];
    foreach ($subjects_list as $sub) {
        $sid = (int) ($sub['id'] ?? 0);
        if ($sid <= 0) { continue; }
        $cols = mes_load_subterm_columns($pdo, $sel_class, $sel_term, $sid, $stids);
        $matched = null;
        foreach ($cols as $c) {
            if (empty($c['editable'])) { continue; }
            if ((int) ($c['term_id'] ?? 0) === $target_mtid) {
                $matched = $c;
                break;
            }
        }
        if ($matched === null && $sel_part === -1 && count($cols) === 1 && !empty($cols[0]['editable'])) {
            $matched = $cols[0];
        }
        if ($matched !== null) {
            $filtered_subjects[] = $sub;
            $sub_cols[$sid] = $matched;
        }
    }

    if (!$filtered_subjects) {
        echo '<div class="alert alert-warning py-2">এই Term-এ এই ক্লাসের কোনো Subject-এ Monthly অংশ নেই, তাই Monthly মার্ক এন্ট্রি করার কিছু নেই।</div>';
        return;
    }

    require_once __DIR__ . '/subject_religion.php';
    $sub_rel = sr_subject_map($pdo, array_keys($sub_cols));
    $stu_rel = sr_student_religion($pdo, $stids);
    ?>
    <div class="small text-muted mb-2">
        <span class="badge bg-success-subtle text-success me-1">Admin Full Access</span>
        <span><?php echo $h($vpart['part_name'] ?? 'Monthly Exam (Auto-Sync)'); ?> — এখান থেকে সেভ করলে স্বয়ংক্রিয়ভাবে Monthly Exam ও মেইন টার্ম রেজাল্টে সিঙ্ক হবে।</span>
    </div>

    <form method="POST" action="index.php?page=result_marks_entry_exam" id="marksForm">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="class_id" value="<?php echo $sel_class; ?>">
        <input type="hidden" name="shift_id" value="<?php echo $sel_shift; ?>">
        <input type="hidden" name="section_id" value="<?php echo $sel_section; ?>">
        <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
        <input type="hidden" name="part_id" value="<?php echo $sel_part; ?>">
        <input type="hidden" name="group_id" value="<?php echo (int) $sel_group; ?>">

        <div class="table-responsive">
            <table class="table table-bordered align-middle m-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;">Sl.</th>
                        <th>Name</th>
                        <th style="width:70px;">Roll</th>
                        <?php foreach ($filtered_subjects as $sub):
                            $sid = (int) $sub['id'];
                            $sc = $sub_cols[$sid];
                            $show_conv = abs((float) $sc['raw_full'] - (float) $sc['scaled_full']) > 0.001;
                        ?>
                            <th class="text-center bg-info-subtle">
                                <?php echo $h($sub['subject_name']); ?>
                                <span class="badge bg-info text-dark ms-1" style="font-size:9.5px;" title="Synced with Monthly Exam">From Monthly Exam</span><br>
                                <span class="text-warning fw-bold small">(Full: <?php echo $h($fmt($sc['max'])); ?><?php if ($show_conv): ?> &rarr; <?php echo $h($fmt($sc['scaled_full'])); ?><?php endif; ?>)</span>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $srl = 1; foreach ($students as $stu):
                        $stid = (int) $stu['id'];
                    ?>
                        <tr>
                            <td><?php echo $srl++; ?></td>
                            <td class="text-primary fw-bold"><?php echo $h($stu['name_en']); ?></td>
                            <td><?php echo $h($stu['roll_no']); ?></td>
                            <?php foreach ($filtered_subjects as $sub):
                                $sid = (int) $sub['id'];
                                $sc = $sub_cols[$sid];
                                $sub_tid = (int) $sc['term_id'];
                                $app = sr_applicable($sub_rel[$sid] ?? '', $stu_rel[$stid] ?? '');
                                $sv = $sc['values'][$stid] ?? null;
                            ?>
                                <?php if ($app): ?>
                                    <td>
                                        <input type="number" step="0.01" min="0" max="<?php echo $h($sc['max']); ?>"
                                               name="marks_subterm[<?php echo $sid; ?>][<?php echo $stid; ?>][<?php echo $sub_tid; ?>]"
                                               class="form-control form-control-sm text-end mxe-input"
                                               data-scale="<?php echo $h(number_format((float) $sc['scale'], 6, '.', '')); ?>"
                                               data-editable="1"
                                               data-monthly-input="1"
                                               value="<?php echo $sv !== null ? $h($fmt($sv)) : ''; ?>"
                                               placeholder="—">
                                    </td>
                                <?php else: ?>
                                    <td class="bg-light text-center text-muted small" title="ভিন্ন ধর্ম (N/A) — মার্ক দেওয়া যাবে না">—</td>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="d-flex justify-content-center mt-4">
            <button type="submit" name="save_marks" class="btn btn-primary px-5 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">Save Marks</button>
        </div>
    </form>
    <?php
}
}
