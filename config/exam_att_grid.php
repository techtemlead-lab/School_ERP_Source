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
 * Load read-only Monthly Exam column(s) for a main Exam Term:
 *   1) Direct Additive Mode: when Full Marks (e.g. 50) > Sum of Assigned Parts (e.g. Written 40),
 *      auto-fetches Monthly Exam marks (out of remaining 10, scaled if Monthly raw full differs),
 *      read-only & badged "From Monthly Exam", with fallback 0 / Pending if not entered yet.
 *   2) Linked Sub-Term Composition Mode: when rc_term_composition() has sub-terms with weight_pct > 0,
 *      auto-fetches read-only scaled Monthly marks from those sub-terms with fallback 0 / Pending.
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

    // 1) Direct Additive Monthly Mode (e.g. Full Marks = 50, Written = 40 -> Monthly = 10)
    if ($gap > 0) {
        $m_terms = rc_discover_monthly_source_terms($pdo, $term_id, $class_id);
        $m_tids  = array_map(static fn($r) => (int) $r['id'], $m_terms);
        $first_mtid = $m_tids ? (int) $m_tids[0] : 0;
        $m_name = (count($m_terms) === 1 && trim((string) $m_terms[0]['name']) !== '')
            ? (string) $m_terms[0]['name']
            : 'Monthly Exam';

        $raw_full = 0.0;
        $part_count = 0;
        foreach ($m_tids as $mtid) {
            try {
                $st = $pdo->prepare(
                    "SELECT eas.part_id, eas.full_mark_exam
                     FROM exam_assign_subjects eas
                     INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                     WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0"
                );
                $st->execute([$class_id, $mtid, $subject_id]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                    $raw_full += (float) ($rr['full_mark_exam'] ?? 0);
                    $part_count++;
                }
            } catch (Throwable $e) {}
        }

        $entered_raw = [];
        if ($m_tids && $student_ids) {
            $in_t = implode(',', array_fill(0, count($m_tids), '?'));
            $in_s = implode(',', array_fill(0, count($student_ids), '?'));
            try {
                $ms = $pdo->prepare(
                    "SELECT student_id, SUM(marks_obtained) AS total_obt, COUNT(marks_obtained) AS cnt
                     FROM exam_marks
                     WHERE term_id IN ($in_t) AND subject_id=? AND student_id IN ($in_s)
                     GROUP BY student_id"
                );
                $ms->execute(array_merge($m_tids, [$subject_id], $student_ids));
                foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    if ((int) ($mr['cnt'] ?? 0) > 0 && $mr['total_obt'] !== null) {
                        $entered_raw[(int) $mr['student_id']] = (float) $mr['total_obt'];
                    }
                }
            } catch (Throwable $e) {}
        }

        $values = [];
        $pending = [];
        foreach ($student_ids as $stid) {
            if (array_key_exists($stid, $entered_raw)) {
                $ro = $entered_raw[$stid];
                if ($raw_full > 0 && abs($raw_full - $gap) > 0.009) {
                    $values[$stid] = round(($ro / $raw_full) * $gap, 2);
                } else {
                    $values[$stid] = min($gap, max(0.0, round($ro, 2)));
                }
                $pending[$stid] = false;
            } else {
                $values[$stid] = 0.0;
                $pending[$stid] = true;
            }
        }

        return [[
            'term_id'           => $first_mtid,
            'name'              => $m_name,
            'weight'            => $fms_val > 0 ? round(($gap / $fms_val) * 100.0, 2) : 0.0,
            'sub_full_marks'    => $fms_val,
            'scaled_full'       => $gap,
            'raw_full'          => $raw_full > 0 ? $raw_full : $gap,
            'max'               => $gap,
            'scale'             => 1.0,
            'part_count'        => $part_count,
            'target_part_id'    => 0,
            'editable'          => false,
            'from_monthly_exam' => true,
            'direct_additive'   => true,
            'values'            => $values,
            'pending'           => $pending,
        ]];
    }

    // 2) Legacy Linked Sub-Term Weight Composition Mode (read-only from Monthly Exam)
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

        $rows = [];
        try {
            $st = $pdo->prepare(
                "SELECT eas.part_id, eas.full_mark_exam
                 FROM exam_assign_subjects eas
                 INNER JOIN exam_parts p ON p.id = eas.part_id AND p.status = 'Active'
                 WHERE eas.class_id=? AND eas.term_id=? AND eas.subject_id=? AND eas.status='Active' AND eas.full_mark_exam > 0
                 ORDER BY p.rank ASC, p.id ASC"
            );
            $st->execute([$class_id, $sub_tid, $subject_id]);
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $rows = [];
        }

        $part_count = count($rows);
        $part_ids = [];
        $raw_full = 0.0;
        foreach ($rows as $r) {
            $part_ids[] = (int) $r['part_id'];
            $raw_full += (float) $r['full_mark_exam'];
        }
        if ($raw_full <= 0) {
            $raw_full = $scaled_full;
        }

        $entered = [];
        if ($student_ids) {
            $in_s = implode(',', array_fill(0, count($student_ids), '?'));
            if ($part_ids) {
                $in_p = implode(',', array_fill(0, count($part_ids), '?'));
                $ms = $pdo->prepare(
                    "SELECT student_id, SUM(marks_obtained) AS total_obt, COUNT(marks_obtained) AS cnt
                     FROM exam_marks
                     WHERE term_id=? AND subject_id=? AND part_id IN ($in_p) AND student_id IN ($in_s)
                     GROUP BY student_id"
                );
                $ms->execute(array_merge([$sub_tid, $subject_id], $part_ids, $student_ids));
            } else {
                $ms = $pdo->prepare(
                    "SELECT student_id, SUM(marks_obtained) AS total_obt, COUNT(marks_obtained) AS cnt
                     FROM exam_marks
                     WHERE term_id=? AND subject_id=? AND student_id IN ($in_s)
                     GROUP BY student_id"
                );
                $ms->execute(array_merge([$sub_tid, $subject_id], $student_ids));
            }
            foreach ($ms->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                if ((int) ($mr['cnt'] ?? 0) > 0 && $mr['total_obt'] !== null) {
                    $entered[(int) $mr['student_id']] = ($raw_full > 0)
                        ? round(((float) $mr['total_obt'] / $raw_full) * $scaled_full, 2)
                        : 0.0;
                }
            }
        }

        $values = [];
        $pending = [];
        foreach ($student_ids as $stid) {
            if (array_key_exists($stid, $entered)) {
                $values[$stid] = $entered[$stid];
                $pending[$stid] = false;
            } else {
                $values[$stid] = 0.0;
                $pending[$stid] = true;
            }
        }

        $out[] = [
            'term_id'           => $sub_tid,
            'name'              => (string) ($sub['name'] ?? ('Sub-Term #' . $sub_tid)),
            'weight'            => $weight,
            'sub_full_marks'    => $sub_full_marks,
            'scaled_full'       => $scaled_full,
            'raw_full'          => $raw_full,
            'max'               => $scaled_full,
            'scale'             => 1.0,
            'part_count'        => $part_count,
            'target_part_id'    => 0,
            'editable'          => false,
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
    if (!$is_admin) {
        foreach ($assigned_parts as $ap) {
            $pid = (int) $ap['part_id'];
            $gates[$pid] = ea_mark_states($pdo, $sel_class, $sel_shift, $sel_section, $sel_term, $pid, $stids, [$sel_subject]);
        }
        foreach ($subterm_cols as $sc) {
            if (!empty($sc['editable']) && (int) $sc['part_count'] === 1 && (int) $sc['target_part_id'] > 0) {
                $sub_gates[(int) $sc['term_id']] = ea_mark_states(
                    $pdo,
                    $sel_class,
                    $sel_shift,
                    $sel_section,
                    (int) $sc['term_id'],
                    (int) $sc['target_part_id'],
                    $stids,
                    [$sel_subject]
                );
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
                $sg = $sub_gates[(int) $sc['term_id']] ?? null;
                if ($sg && !empty($sg['has_att'])) {
                    foreach ($stids as $stid) {
                        if (($sg['state'][$stid][$sel_subject] ?? '') === 'open') {
                            $any_open = true;
                            break 2;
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
                                    <span class="badge bg-info text-dark ms-1" style="font-size:9.5px;" title="Fetched automatically from Monthly Exam (Read-only)">From Monthly Exam</span>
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
                            $sv = $sc['values'][$stid] ?? 0.0;
                            $is_pend = !empty($sc['pending'][$stid]);
                            $sc_factor = !empty($sc['editable']) ? (float) $sc['scale'] : 1.0;
                            $row_sum += ((float) $sv) * $sc_factor;
                            if (!$is_pend && $sv !== null) {
                                $has_any = true;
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
                                $sv = $sc['values'][$stid] ?? 0.0;
                                $is_pend = !empty($sc['pending'][$stid]);
                                $is_ed = !empty($sc['editable']);
                                if ($is_ed) {
                                    if ($is_admin) {
                                        $sub_st = 'open';
                                    } elseif ((int) $sc['part_count'] === 1 && !empty($sub_gates[$sub_tid]['has_att'])) {
                                        $sub_st = $sub_gates[$sub_tid]['state'][$stid][$sel_subject] ?? 'noelig';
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
                                                   value="<?php echo $h($fmt($sv !== null ? $sv : 0)); ?>"
                                                   readonly
                                                   disabled
                                                   tabindex="-1"
                                                   title="<?php echo $is_pend ? 'Pending in Monthly Exam — fallback 0' : ('From Monthly Exam (' . $h($sc['name']) . ')'); ?>">
                                            <?php if ($is_pend): ?>
                                                <span class="badge bg-warning-subtle text-dark border border-warning-subtle" style="font-size:9px;" title="Monthly Exam marks not entered yet; fallback 0">Pending</span>
                                            <?php else: ?>
                                                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:9px;" title="Fetched automatically from <?php echo $h($sc['name']); ?>">From Monthly Exam</span>
                                            <?php endif; ?>
                                        </div>
                                    <?php elseif ($sub_st === 'open'): ?>
                                        <input type="number" step="0.01" min="0" max="<?php echo $h($sc['max']); ?>"
                                               name="marks_subterm[<?php echo $stid; ?>][<?php echo $sub_tid; ?>]"
                                               class="form-control form-control-sm text-end mp-mark-inp"
                                               data-row="<?php echo $stid; ?>"
                                               data-scale="<?php echo $h(number_format((float) $sc['scale'], 6, '.', '')); ?>"
                                               value="<?php echo $sv !== null ? $h($fmt($sv)) : ''; ?>"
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
