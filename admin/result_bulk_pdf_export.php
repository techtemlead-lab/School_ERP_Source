<?php
// admin/result_bulk_pdf_export.php - Result Module > Result Reports > Bulk Result PDF Export
// Class + Term (+ Part) সিলেক্ট করে একসাথে ঐ ক্লাসের সব Active স্টুডেন্টের রেজাল্ট শিট PDF
// আকারে জেনারেট করে একটা ZIP ফাইলে ডাউনলোড করা যায় — প্রতিটা স্টুডেন্টের জন্য আলাদা PDF,
// ফাইলের নাম Roll No + নাম অনুযায়ী, যাতে সহজে খুঁজে বের করা যায়।
//
// PDF তৈরির জন্য mPDF লাইব্রেরি ব্যবহার হচ্ছে (config/pdf_lib/ এ ভেন্ডর করা, Composer লাগে
// না)। প্রথমে Dompdf দিয়ে ট্রাই করা হয়েছিল, কিন্তু Dompdf বাংলা যুক্তাক্ষর ঠিকভাবে আঁকতে
// পারে না বলে mPDF-এ পরিবর্তন করা হয়েছে (FreeSerif ফন্ট, যেটা mPDF নিজেই বাংলার জন্য
// রেকমেন্ড করে ও যেটাতে বাংলার Complex Script শেপিং ইঞ্জিন কাজ করে) — real-tested & confirmed।

function bpev($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

require_once __DIR__ . '/../config/report_card_helpers.php';
require_once __DIR__ . '/../config/pdf_autoload.php';

$current_session = $pdo->query("SELECT * FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$current_session_id = $current_session ? (int) $current_session['id'] : 0;

$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll();
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll();

$f_session_id = (int) ($_GET['session_id'] ?? $current_session_id);
$f_class_id   = (int) ($_GET['class_id'] ?? 0);
$f_term_id    = (int) ($_GET['term_id'] ?? 0);
$f_part_id    = (int) ($_GET['part_id'] ?? 0);
$do_export    = isset($_GET['export']) && $_GET['export'] == '1';

$terms = [];
if ($f_session_id) {
    $t = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
    $t->execute([$f_session_id]);
    $terms = $t->fetchAll();
}
if ($f_term_id && !in_array($f_term_id, array_map(fn($r) => (int) $r['id'], $terms), true)) {
    $f_term_id = 0;
    $f_part_id = 0;
}
$parts = [];
if ($f_term_id && $f_class_id) {
    // exam_parts টেবিল Term-ভিত্তিক না, Session-ভিত্তিক — একটা নির্দিষ্ট Term-এ আসলে কোন
    // কোন Part অ্যাসাইন করা আছে সেটা exam_assign_subjects থেকে DISTINCT করে বের করতে হয়
    // (result_marks_entry_exam.php-এর মতো একই প্যাটার্ন)
    $p = $pdo->prepare(
        "SELECT DISTINCT ep.id, ep.part_name, COALESCE(ep.part_short_name, '') AS part_short_name
         FROM exam_assign_subjects eas
         JOIN exam_parts ep ON ep.id = eas.part_id
         WHERE eas.class_id = ? AND eas.term_id = ? AND eas.status = 'Active' AND eas.full_mark_exam > 0
         ORDER BY ep.rank ASC, ep.id ASC"
    );
    $p->execute([$f_class_id, $f_term_id]);
    $parts = rc_filter_assignable_parts($pdo, $p->fetchAll(), $f_term_id);
}
if ($f_part_id && !in_array($f_part_id, array_map(fn($r) => (int) $r['id'], $parts), true)) {
    $f_part_id = 0;
}

// grade bands (remarks কলামসহ — Auto Remark ফিচারের জন্য দরকার)
$grade_bands = [];
if ($f_session_id) {
    $gb = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
    $gb->execute([$f_session_id]);
    $grade_bands = $gb->fetchAll();
}

$institute = $pdo->query("SELECT institute_name, logo_path FROM institute_settings WHERE id = 1")->fetch();
$fr_bid = function_exists('branch_current_id') ? branch_current_id() : null;
if ($fr_bid !== null) {
    $bs = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bs->execute([$fr_bid]);
    $branch = $bs->fetch();
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$inst_name = ($branch['branch_name'] ?? null) ?: ($institute['institute_name'] ?? 'School');
$inst_addr = $branch ? trim(($branch['address'] ?? '') . ', ' . ($branch['city'] ?? '') . '-' . ($branch['zip_code'] ?? ''), ', -') : '';

// -----------------------------------------------------------------
// একটা স্টুডেন্টের জন্য সাধারণ, পরিষ্কার রেজাল্ট শিট HTML — মূল Report Card পেজের মতো
// পুরোপুরি কাস্টমাইজড (ওয়াটারমার্ক/QR/স্বাক্ষর ইত্যাদি) না, কিন্তু দরকারি সবকিছু (নাম,
// রোল, ক্লাস, সাবজেক্ট-ভিত্তিক মার্ক/GPA, ফলাফল, Remarks) স্পষ্টভাবে দেখায়।
// -----------------------------------------------------------------
function bpe_build_html(array $student, array $result, string $inst_name, string $inst_addr, string $term_name, string $session_name, string $class_name, ?array $custom_col_ctx = null, array $sig_labels = [], ?array $attendance = null): string
{
    $fmt_num = static function ($n): string {
        $v = (float) $n;
        return floor($v) == $v ? number_format($v, 0) : number_format($v, 2);
    };

    $thead_html = '<tr><th>SL</th><th>Subject</th><th>Marks (Obtained/Full)</th><th>Grade</th><th>GP</th><th>Status</th></tr>';
    $rows = '';
    if ($custom_col_ctx !== null) {
        $cols     = $custom_col_ctx['cols'] ?? [];
        $avail    = $custom_col_ctx['avail'] ?? [];
        $cells    = $custom_col_ctx['cells'] ?? [];
        $col_full = $custom_col_ctx['col_full'] ?? [];
        $highest  = $custom_col_ctx['highest'] ?? [];
        $summary_keys = ['full_marks', 'highest_marks', 'total', 'percentage', 'letter_grade', 'grade_point', 'gpa', 'remarks'];

        $thead_html = '<tr><th>SL</th><th>Subject</th>';
        foreach ($cols as $ck) {
            $lbl = $avail[$ck]['label'] ?? ucfirst(str_replace('_', ' ', $ck));
            $hint = (!in_array($ck, $summary_keys, true) && isset($col_full[$ck]) && $col_full[$ck] !== null)
                ? ' (' . $fmt_num($col_full[$ck]) . ')'
                : '';
            $thead_html .= '<th>' . bpev($lbl . $hint) . '</th>';
        }
        $thead_html .= '</tr>';

        $n_rows = max(1, count($result['subject_rows']));
        $ri = 0;
        foreach ($result['subject_rows'] as $sr) {
            $sid = (int) $sr['subject_id'];
            $not_taken = !empty($sr['not_taken']);
            $rows .= '<tr><td>' . bpev($sr['sl']) . '</td><td style="text-align:left;">' . bpev($sr['name']) . '</td>';
            foreach ($cols as $ck) {
                if ($ck === 'full_marks') {
                    $rows .= '<td>' . ($not_taken ? '—' : bpev($fmt_num($sr['full']))) . '</td>';
                } elseif ($ck === 'highest_marks') {
                    $hi = $highest[$sid] ?? null;
                    $rows .= '<td>' . (!$not_taken && $hi !== null ? bpev($fmt_num($hi)) : '—') . '</td>';
                } elseif ($ck === 'total') {
                    $rows .= '<td><b>' . ($not_taken ? '—' : bpev($fmt_num($sr['obtained']))) . '</b></td>';
                } elseif ($ck === 'percentage') {
                    $spct = $sr['full'] > 0 ? (($sr['obtained'] / $sr['full']) * 100) : 0.0;
                    $rows .= '<td>' . ($not_taken || $sr['full'] <= 0 ? '—' : number_format($spct, 1) . '%') . '</td>';
                } elseif ($ck === 'letter_grade') {
                    $rows .= '<td style="font-weight:bold;color:' . (!empty($sr['fail']) ? '#c0392b' : '#1e7e34') . ';">'
                        . ($not_taken ? '—' : (!empty($sr['fail']) ? 'F' : bpev($sr['gl']))) . '</td>';
                } elseif ($ck === 'grade_point') {
                    $rows .= '<td>' . ($not_taken ? '—' : number_format((float) $sr['gp'], 2)) . '</td>';
                } elseif ($ck === 'gpa') {
                    if ($ri === 0) {
                        $rows .= '<td rowspan="' . $n_rows . '" style="font-weight:bold;">'
                            . ($result['overall_fail'] ? '0.00 (F)' : number_format((float) $result['overall_gpa'], 2) . ' (' . bpev($result['overall_gl']) . ')')
                            . '</td>';
                    }
                } elseif ($ck === 'remarks') {
                    $rows .= '<td>' . ($not_taken ? 'Not Taken' : (!empty($sr['fail']) ? '<span style="color:#c0392b;font-weight:bold;">Fail</span>' : '<span style="color:#1e7e34;">Pass</span>')) . '</td>';
                } else {
                    $c = $cells[$sid][$ck] ?? ['value' => null, 'absent' => false, 'applicable' => false, 'full' => 0.0];
                    if ($not_taken || empty($c['applicable']) || (float) ($c['full'] ?? 0) <= 0) {
                        $rows .= '<td>—</td>';
                    } elseif (!empty($c['absent'])) {
                        $rows .= '<td style="color:#c0392b;font-weight:bold;">Ab</td>';
                    } elseif ($c['value'] === null) {
                        $rows .= '<td>-</td>';
                    } else {
                        $rows .= '<td>' . bpev($fmt_num($c['value'])) . '</td>';
                    }
                }
            }
            $rows .= '</tr>';
            $ri++;
        }
    } else {
        foreach ($result['subject_rows'] as $sr) {
            $status = $sr['fail'] ? '<span style="color:#c0392b;font-weight:bold;">Fail</span>' : '<span style="color:#1e7e34;">Pass</span>';
            $rows .= '<tr>'
                . '<td>' . bpev($sr['sl']) . '</td>'
                . '<td style="text-align:left;">' . bpev($sr['name']) . '</td>'
                . '<td>' . bpev(number_format($sr['obtained'], 2)) . ' / ' . bpev(number_format($sr['full'], 2)) . '</td>'
                . '<td>' . bpev($sr['gl']) . '</td>'
                . '<td>' . bpev(number_format($sr['gp'], 2)) . '</td>'
                . '<td>' . $status . '</td>'
                . '</tr>';
        }
    }

    // শাখা/আরবি বিভাগ অনুযায়ী আলাদা "Arabic Result" ব্লক (থাকলে)
    $arabic_html = '';
    if (!empty($result['arabic'])) {
        $ab = $result['arabic'];
        $fmt = function ($n) { return rtrim(rtrim(number_format((float) $n, 2), '0'), '.'); };
        $names = implode(', ', array_map(function ($r) { return $r['name']; }, $ab['rows']));
        $ab_dept = trim((string) ($student['arabic_department'] ?? ''));
        if ($ab_dept === '') { $ab_dept = trim((string) ($student['group_name'] ?? '')); }
        $ab_ar_cls = trim((string) ($student['arabic_class'] ?? ''));
        $arabic_html = '<table class="marks"><tr><th>Arabic Result</th><th>Department</th>'
            . ($ab_ar_cls !== '' ? '<th>Arabic Class</th>' : '')
            . '<th>Total</th><th>Grade</th><th>GP</th></tr>'
            . '<tr><td style="text-align:left;">' . bpev($names) . '</td>'
            . '<td>' . bpev($ab_dept !== '' ? $ab_dept : '-') . '</td>'
            . ($ab_ar_cls !== '' ? '<td>' . bpev($ab_ar_cls) . '</td>' : '')
            . '<td>' . bpev($fmt($ab['obtained_total'])) . ' / ' . bpev($fmt($ab['full_total'])) . '</td>'
            . '<td>' . ($ab['fail'] ? '<span style="color:#c0392b;font-weight:bold;">F</span>' : bpev($ab['gl'])) . '</td>'
            . '<td>' . bpev(number_format($ab['fail'] ? 0 : $ab['gp'], 2)) . '</td></tr></table>';
    }

    $overall_color = $result['overall_fail'] ? '#c0392b' : '#1e7e34';
    $overall_text  = $result['overall_fail'] ? 'Fail' : 'Pass';
    $remark_text = trim((string) ($result['overall_remarks'] ?? ''));
    if ($remark_text === '') {
        $pct = $result['percentage'];
        if ($result['overall_fail']) { $remark_text = 'উন্নতি প্রয়োজন'; }
        elseif ($pct >= 80) { $remark_text = 'চমৎকার ফলাফল'; }
        elseif ($pct >= 60) { $remark_text = 'ভালো ফলাফল'; }
        else { $remark_text = 'সন্তোষজনক'; }
    }

    $attendance_html = '';
    if ($attendance !== null && (!isset($attendance['show_attend']) || !empty($attendance['show_attend']))) {
        $att_wd = (int) ($attendance['working_days'] ?? 0);
        $att_pr = (int) ($attendance['present_days'] ?? 0);
        $att_ab = (int) ($attendance['absent_days'] ?? 0);
        $att_pct = isset($attendance['percentage'])
            ? (float) $attendance['percentage']
            : ($att_wd > 0 ? round(($att_pr / $att_wd) * 100, 1) : 0.0);
        $att_pct_str = $att_wd > 0 ? (rtrim(rtrim(number_format($att_pct, 1), '0'), '.') . '%') : '0%';
        $att_show_abs = !isset($attendance['show_absent']) || !empty($attendance['show_absent']);
        $attendance_html = '<table class="att-summary" width="100%"><tr>'
            . '<td><b>Total Working Day:</b> ' . $att_wd . '</td>'
            . '<td><b>Total Present:</b> ' . $att_pr . '</td>'
            . ($att_show_abs ? '<td><b>Total Absent:</b> ' . $att_ab . '</td>' : '')
            . '<td><b>Attendance Percentage:</b> ' . bpev($att_pct_str) . '</td>'
            . '</tr></table>';
    }

    return '<html><head><meta charset="utf-8"><style>
        body { font-family: freeserif; font-size: 11pt; color: #222; }
        .header { text-align: center; border-bottom: 2px solid #1e3a8a; padding-bottom: 6px; margin-bottom: 10px; }
        .inst-name { font-size: 16pt; font-weight: bold; color: #1e3a8a; }
        .inst-addr { font-size: 9pt; color: #555; }
        .title { text-align:center; font-size: 12pt; font-weight: bold; margin: 6px 0 10px 0; text-decoration: underline; }
        table.info td { padding: 2px 4px; font-size: 10pt; }
        table.marks { border-collapse: collapse; width: 100%; margin-top: 8px; }
        table.marks th, table.marks td { border: 1px solid #444; padding: 4px 6px; font-size: 10pt; text-align: center; }
        table.marks th { background: #eef2ff; }
        .summary { margin-top: 10px; font-size: 10.5pt; }
        .summary td { padding: 3px 6px; }
        table.att-summary { border-collapse: collapse; margin-top: 6px; font-size: 10pt; border: 1px solid #cbd5e1; background: #f8fafc; }
        table.att-summary td { padding: 4px 8px; border: 1px solid #cbd5e1; }
        .remarks-box { margin-top: 12px; border: 1px dashed #888; padding: 6px 10px; font-size: 10pt; }
        .footer { margin-top: 48px; }
        .sign-td { width: 33.3%; text-align: center; vertical-align: bottom; }
        .sign-line { width: 78%; margin: 52px auto 0; border-top: 1px solid #333; padding-top: 5px; font-size: 9pt; }
    </style></head><body>
        <div class="header">
            <div class="inst-name">' . bpev($inst_name) . '</div>
            <div class="inst-addr">' . bpev($inst_addr) . '</div>
        </div>
        <div class="title">একাডেমিক ফলাফল বিবরণী / Academic Result Sheet — ' . bpev($term_name) . ' (' . bpev($session_name) . ')</div>
        <table class="info" width="100%">
            <tr>
                <td width="50%"><b>Student Name:</b> ' . bpev($student['name_en']) . '</td>
                <td width="50%"><b>ID:</b> ' . bpev($student['student_id']) . '</td>
            </tr>
            <tr>
                <td><b>Class:</b> ' . bpev($class_name) . '</td>
                <td><b>Roll No:</b> ' . bpev($student['roll_no']) . '</td>
            </tr>
        </table>
        <table class="marks">
            ' . $thead_html . '
            ' . $rows . '
        </table>
        ' . $arabic_html . '
        <table class="summary" width="100%">
            <tr>
                <td><b>Total:</b> ' . bpev(number_format($result['obtained_total'], 2)) . ' / ' . bpev(number_format($result['full_total'], 2)) . '</td>
                <td><b>Percentage:</b> ' . bpev(number_format($result['percentage'], 2)) . '%</td>
                <td><b>GPA:</b> ' . bpev(number_format($result['overall_gpa'], 2)) . ' (' . bpev($result['overall_gl']) . ')</td>
                <td><b>Result:</b> <span style="color:' . $overall_color . ';font-weight:bold;">' . $overall_text . '</span></td>
            </tr>
        </table>
        ' . $attendance_html . '
        <div class="remarks-box"><b>মন্তব্য / Remarks:</b> ' . bpev($remark_text) . '</div>
        <div class="footer">
            <table width="100%"><tr>
                <td class="sign-td"><div class="sign-line">' . bpev($sig_labels['left'] ?? 'Class Teacher') . '</div></td>
                <td class="sign-td"><div class="sign-line">' . bpev($sig_labels['middle'] ?? 'Guardian') . '</div></td>
                <td class="sign-td"><div class="sign-line">' . bpev($sig_labels['right'] ?? 'Head Teacher') . '</div></td>
            </tr></table>
        </div>
    </body></html>';
}

// -----------------------------------------------------------------
// Export চাপলে — Class-এর সব Active স্টুডেন্টের PDF জেনারেট করে ZIP বানিয়ে ডাউনলোড
// -----------------------------------------------------------------
if ($do_export && $f_session_id && $f_class_id && $f_term_id) {
    @set_time_limit(0);
    $bpe_redir_url = 'index.php?page=result_bulk_pdf_export&session_id=' . (int) $f_session_id
        . '&class_id=' . (int) $f_class_id
        . '&term_id=' . (int) $f_term_id
        . '&part_id=' . (int) $f_part_id;
    $class_row = $pdo->prepare("SELECT class_name FROM academic_classes WHERE id = ?");
    $class_row->execute([$f_class_id]);
    $class_name = $class_row->fetchColumn() ?: '';
    $term_row = $pdo->prepare("SELECT term_name FROM exam_terms WHERE id = ?");
    $term_row->execute([$f_term_id]);
    $term_name = $term_row->fetchColumn() ?: '';
    $sess_row = $pdo->prepare("SELECT session_name FROM academic_sessions WHERE id = ?");
    $sess_row->execute([$f_session_id]);
    $session_name = $sess_row->fetchColumn() ?: ($current_session['session_name'] ?? '');

    rc_ensure_arabic_student_columns($pdo);
    $stu_where = [rc_student_active_or_promoted_sql('students'), "session_id = ?", "class_id = ?"];
    $stu_params = [$f_session_id, $f_class_id];
    if (function_exists('branch_apply_filter')) { branch_apply_filter($stu_where, $stu_params); }
    $stu_stmt = $pdo->prepare("SELECT id, student_id, name_en, roll_no, group_id, arabic_department, arabic_class, (SELECT group_name FROM academic_groups WHERE academic_groups.id = students.group_id) AS group_name FROM students WHERE " . implode(' AND ', $stu_where) . " ORDER BY CAST(roll_no AS UNSIGNED) ASC, name_en ASC");
    $stu_stmt->execute($stu_params);
    $students = $stu_stmt->fetchAll();

    if (!$students) {
        $_SESSION['bpe_err'] = 'এই ক্লাসে কোনো Active স্টুডেন্ট পাওয়া যায়নি।';
        header('Location: ' . $bpe_redir_url);
        exit();
    }

    $defs = rc_get_subject_defs($pdo, $f_class_id, $f_term_id, $f_part_id);
    if (!$defs) {
        $_SESSION['bpe_err'] = 'এই Class/Term/Part-এ কোনো Subject Assign করা নেই।';
        header('Location: ' . $bpe_redir_url);
        exit();
    }
    $subject_ids = array_keys($defs);
    $in_subj = implode(',', array_fill(0, count($subject_ids), '?'));
    $stu_ids = array_map('intval', array_column($students, 'id'));
    $in_stu  = implode(',', array_fill(0, count($stu_ids), '?'));

    $marks_all = [];
    $mk_st = $pdo->prepare(
        "SELECT student_id, subject_id, part_id, marks_obtained FROM exam_marks
         WHERE term_id = ? AND student_id IN ($in_stu) AND subject_id IN ($in_subj)" . ($f_part_id ? " AND part_id = ?" : '')
    );
    $mk_p = array_merge([$f_term_id], $stu_ids, $subject_ids);
    if ($f_part_id) { $mk_p[] = $f_part_id; }
    $mk_st->execute($mk_p);
    foreach ($mk_st->fetchAll() as $r) {
        $marks_all[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['part_id']] = $r['marks_obtained'];
    }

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

    $att_all = [];
    $at_st = $pdo->prepare(
        "SELECT student_id, subject_id, part_id, status FROM exam_attendance_subject
         WHERE term_id = ? AND student_id IN ($in_stu) AND subject_id IN ($in_subj)" . ($f_part_id ? " AND part_id = ?" : '')
    );
    $at_st->execute($mk_p);
    foreach ($at_st->fetchAll() as $r) {
        $att_all[(int) $r['student_id']][(int) $r['subject_id']][(int) $r['part_id']] = $r['status'];
    }

    rc_pdf_autoload_register();

    $zip_path = sys_get_temp_dir() . '/result_pdf_export_' . bin2hex(random_bytes(8)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        $_SESSION['bpe_err'] = 'ZIP ফাইল তৈরি করা যায়নি।';
        header('Location: ' . $bpe_redir_url);
        exit();
    }

    try {
        $rc_settings = [];
        try {
            if ($pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch()) {
                rc_ensure_result_settings_schema($pdo);
                $rc_settings = $pdo->query("SELECT * FROM exam_result_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
            }
        } catch (Throwable $e) {
            $rc_settings = [];
        }
        $rc_template     = $rc_settings['report_card_template'] ?? 'Govt. / MPO';
        $RC_ATTEND       = !isset($rc_settings['show_working_days_attend_absent']) || (int) $rc_settings['show_working_days_attend_absent'] === 1;
        $RC_SHOW_ABSENT  = !isset($rc_settings['show_absent_count']) || (int) $rc_settings['show_absent_count'] === 1;
        $rc_show_powered = erp_branding_resolve_show('report_card', !isset($rc_settings['show_powered_by']) || (int) $rc_settings['show_powered_by'] === 1);
        $sig_labels      = [
            'left'   => trim((string) ($rc_settings['left_signature'] ?? '')) ?: 'Class Teacher',
            'middle' => trim((string) ($rc_settings['middle_signature'] ?? '')) ?: 'Guardian',
            'right'  => trim((string) ($rc_settings['right_signature'] ?? '')) ?: 'Head Teacher',
        ];
        $use_custom_cols = ($rc_template === 'Custom Column Breakdown');
        $bpe_avail_cols  = $use_custom_cols ? rc_available_result_columns($pdo, $f_session_id, $f_class_id, $f_term_id) : [];
        $bpe_sel_cols    = $use_custom_cols
            ? (!empty($rc_settings['report_card_columns_json'])
                ? rc_normalize_selected_columns($rc_settings['report_card_columns_json'], $bpe_avail_cols)
                : rc_default_custom_columns())
            : [];

        $used_names = [];
        $defs_orig  = $defs;
        $marks_orig = $marks_all;
        $att_orig   = $att_all;
        if ($use_custom_cols) {
            $bpe_sel_cols = rc_filter_visible_result_columns($pdo, (int) $f_class_id, (int) $f_term_id, $defs_orig, $bpe_sel_cols);
        }
        $bpe_prep = rc_apply_term_monthly_and_composition(
            $pdo,
            (int) $f_class_id,
            (int) $f_term_id,
            (int) $f_part_id,
            $defs_orig,
            $marks_orig,
            $att_orig,
            $stu_ids
        );
        $rc_comp_b    = $bpe_prep['comp'];
        $composed_all = [$bpe_prep['defs'], $bpe_prep['marks'], $bpe_prep['att']];
        $subterm_monthly_all = ($use_custom_cols && $f_part_id === 0)
            ? rc_load_subterm_monthly_marks($pdo, (int) $f_term_id, (int) $f_class_id, $stu_ids)
            : [];

        $stu_results = [];
        $subject_highest_map = [];
        foreach ($students as $student) {
            $sid = (int) $student['id'];
            if ($composed_all) {
                $defs_use = $composed_all[0];
                $marks_map = $composed_all[1][$sid] ?? [];
                $att_map = $composed_all[2][$sid] ?? [];
            } else {
                $defs_use = $defs_orig;
                $marks_map = $marks_orig[$sid] ?? [];
                $att_map = $att_orig[$sid] ?? [];
            }
            $result = rc_student_result_mode($defs_use, $marks_map, $att_map, $grade_bands, 'separate', rc_excluded_subjects($pdo, $defs_use, (int) $f_term_id, (int) $sid));
            $stu_results[$sid] = ['result' => $result, 'comp_marks' => $composed_all ? $marks_map : []];
            if ($use_custom_cols && in_array('highest_marks', $bpe_sel_cols, true)) {
                foreach ($result['subject_rows'] as $sr) {
                    if (!empty($sr['not_taken'])) { continue; }
                    $csid = (int) $sr['subject_id'];
                    $cobt = (float) ($sr['obtained'] ?? 0);
                    if (!isset($subject_highest_map[$csid]) || $cobt > $subject_highest_map[$csid]) {
                        $subject_highest_map[$csid] = $cobt;
                    }
                }
            }
        }

        $bpe_att_map = ($RC_ATTEND && $stu_ids)
            ? rc_resolve_students_attendance_map($pdo, $stu_ids, (int) $f_term_id, (int) $f_class_id)
            : [];

        $mpdf_footer = erp_mpdf_powered_footer_html('Official Academic Transcript', 'report_card', $rc_show_powered);
        foreach ($students as $student) {
            $sid = (int) $student['id'];
            $result = $stu_results[$sid]['result'];
            $custom_col_ctx = null;
            if ($use_custom_cols) {
                $resolved = rc_resolve_subject_component_cells(
                    $pdo,
                    $f_session_id,
                    $f_class_id,
                    $f_term_id,
                    $defs_orig,
                    $marks_orig[$sid] ?? [],
                    $att_orig[$sid] ?? [],
                    $rc_comp_b,
                    $stu_results[$sid]['comp_marks'],
                    $subterm_monthly_all[$sid] ?? [],
                    $bpe_sel_cols
                );
                $custom_col_ctx = [
                    'cols'     => $bpe_sel_cols,
                    'avail'    => $bpe_avail_cols,
                    'cells'    => $resolved['cells'],
                    'col_full' => $resolved['col_full'],
                    'highest'  => $subject_highest_map,
                ];
            }
            $stu_att = $bpe_att_map[$sid] ?? ['working_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'percentage' => 0.0];
            $bpe_attendance = [
                'working_days' => (int) ($stu_att['working_days'] ?? 0),
                'present_days' => (int) ($stu_att['present_days'] ?? 0),
                'absent_days'  => (int) ($stu_att['absent_days'] ?? 0),
                'percentage'   => (float) ($stu_att['percentage'] ?? 0.0),
                'show_attend'  => $RC_ATTEND,
                'show_absent'  => $RC_SHOW_ABSENT,
            ];
            $html = bpe_build_html($student, $result, $inst_name, $inst_addr, $term_name, $session_name, $class_name, $custom_col_ctx, $sig_labels, $bpe_attendance);

            $mpdf = new \Mpdf\Mpdf([
                'mode' => 'utf-8',
                'format' => ($use_custom_cols && count($bpe_sel_cols) > 10) ? 'A4-L' : 'A4',
                'default_font' => 'freeserif',
                'tempDir' => erp_pdf_temp_dir(),
                'fontDir' => [__DIR__ . '/../config/pdf_lib/mpdf_ttfonts'],
                'margin_top' => 12, 'margin_bottom' => 16, 'margin_left' => 14, 'margin_right' => 14,
            ]);
            if ($mpdf_footer !== '') {
                $mpdf->SetHTMLFooter($mpdf_footer);
            }
            $mpdf->WriteHTML($html);
            $pdf_bytes = $mpdf->Output('', \Mpdf\Output\Destination::STRING_RETURN);

            $safe_name = preg_replace('/[^A-Za-z0-9\x{0980}-\x{09FF}\- ]/u', '', $student['name_en']);
            $safe_roll = preg_replace('/[^A-Za-z0-9\-_]/', '', (string) ($student['roll_no'] ?? ''));
            $file_name = ($safe_roll !== '' ? $safe_roll : $sid) . '_' . trim($safe_name) . '.pdf';
            if (isset($used_names[$file_name])) {
                $used_names[$file_name]++;
                $file_name = pathinfo($file_name, PATHINFO_FILENAME) . '_' . $used_names[$file_name] . '.pdf';
            } else {
                $used_names[$file_name] = 1;
            }

            $zip->addFromString($file_name, $pdf_bytes);
            unset($mpdf, $pdf_bytes, $html);
            gc_collect_cycles();
        }
        $zip->close();

        $zip_download_name = 'result_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $class_name) . '_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $term_name) . '.zip';

        while (ob_get_level() > 0) { ob_end_clean(); }

        @ini_set('zlib.output_compression', 'Off');
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zip_download_name . '"');
        header('Content-Length: ' . filesize($zip_path));
        readfile($zip_path);
        exit();
    } finally {
        if (is_file($zip_path)) { @unlink($zip_path); }
    }
}

$bpe_err = $_SESSION['bpe_err'] ?? '';
unset($_SESSION['bpe_err']);
?>
<style>
    .bpe-header h4 { color: #1e3a8a; font-weight: bold; }
</style>

<?php if ($bpe_err): ?><div class="alert alert-danger py-2"><?php echo bpev($bpe_err); ?></div><?php endif; ?>

<div class="card-custom">
    <div class="bpe-header mb-2"><h4><i class="fa-solid fa-file-zipper"></i> Bulk Result PDF Export</h4></div>
    <p class="text-muted">একটা ক্লাসের সব Active স্টুডেন্টের রেজাল্ট শিট একসাথে PDF আকারে জেনারেট করে একটা ZIP ফাইলে ডাউনলোড করতে পারবেন — প্রতিটা স্টুডেন্টের জন্য আলাদা PDF ফাইল থাকবে (Roll No + নাম অনুযায়ী)।</p>

    <form method="GET" action="index.php" id="bpeForm">
        <input type="hidden" name="page" value="result_bulk_pdf_export">
        <div class="row g-3">
            <div class="col-md-3">
                <label class="form-label fw-bold">Session</label>
                <select name="session_id" class="form-select" onchange="this.form.term_id.value='';this.form.part_id.value='';this.form.submit()">
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session_id === (int) $s['id'] ? 'selected' : ''; ?>><?php echo bpev($s['session_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Class</label>
                <select name="class_id" class="form-select" onchange="this.form.part_id.value='';this.form.submit()">
                    <option value="">-- Select --</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class_id === (int) $c['id'] ? 'selected' : ''; ?>><?php echo bpev($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Term</label>
                <select name="term_id" class="form-select" onchange="this.form.part_id.value='';this.form.submit()">
                    <option value="">-- Select --</option>
                    <?php foreach ($terms as $t): ?>
                        <option value="<?php echo (int) $t['id']; ?>" <?php echo $f_term_id === (int) $t['id'] ? 'selected' : ''; ?>><?php echo bpev($t['term_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-bold">Part <small class="text-muted">(না দিলে Combined)</small></label>
                <select name="part_id" class="form-select">
                    <option value="">-- Combined (সব Part) --</option>
                    <?php foreach ($parts as $p): ?>
                        <option value="<?php echo (int) $p['id']; ?>" <?php echo $f_part_id === (int) $p['id'] ? 'selected' : ''; ?>><?php echo bpev($p['part_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </form>

    <?php if ($f_session_id && $f_class_id && $f_term_id): ?>
        <div class="mt-3">
            <a href="index.php?page=result_bulk_pdf_export&session_id=<?php echo (int) $f_session_id; ?>&class_id=<?php echo (int) $f_class_id; ?>&term_id=<?php echo (int) $f_term_id; ?>&part_id=<?php echo (int) $f_part_id; ?>&export=1" class="btn btn-primary fw-bold">
                <i class="fa-solid fa-download"></i> সব স্টুডেন্টের PDF ZIP ডাউনলোড করুন
            </a>
            <div class="form-text">ক্লাসে অনেক স্টুডেন্ট থাকলে জেনারেট হতে কিছুটা সময় লাগতে পারে — বাটনে ক্লিক করার পর পেজ লোড হতে থাকা অবস্থায় অপেক্ষা করুন।</div>
        </div>
    <?php else: ?>
        <div class="alert alert-info mt-3">Session, Class ও Term সিলেক্ট করুন।</div>
    <?php endif; ?>
</div>
