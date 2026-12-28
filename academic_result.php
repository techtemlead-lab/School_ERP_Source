<?php
// academic_result.php - পাবলিক পেজ: "ফলাফল > Academic Result"
// Session, Class, Shift, Section, Term ও Roll No / Student ID দিয়ে শিক্ষার্থীর ফলাফল/মার্কশিট অনুসন্ধান।
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/public_result_helpers.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/lang.php';

pr_ensure_result_tables($pdo);
$ws = ws_get($pdo);

$setup_incomplete = false;
$inst = ['institute_name' => 'Your School Name', 'logo_path' => '', 'phone_number' => '', 'eiin_no' => '', 'favicon_path' => ''];
$branches = $sessions = $classes = $shifts = $sections = $terms = $parts = [];
$fallback_class_shifts = [];
try {
    $instRow = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if ($instRow) {
        $inst = $instRow + $inst;
    }
    $branches = $pdo->query("SELECT id, branch_name, address, city, zip_code, phone FROM branches WHERE status = 'Active' ORDER BY branch_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY is_current_session DESC, session_name DESC")->fetchAll(PDO::FETCH_ASSOC);
    $classes  = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY shift_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $secHasBranch = (bool) $pdo->query("SHOW COLUMNS FROM academic_sections LIKE 'branch_id'")->fetch();
    $secSql = $secHasBranch
        ? "SELECT id, section_name, class_id, COALESCE(shift_id, 0) AS shift_id, COALESCE(branch_id, 0) AS branch_id FROM academic_sections WHERE status = 'Active' ORDER BY section_name ASC"
        : "SELECT id, section_name, class_id, COALESCE(shift_id, 0) AS shift_id, 0 AS branch_id FROM academic_sections WHERE status = 'Active' ORDER BY section_name ASC";
    $sections = $pdo->query($secSql)->fetchAll(PDO::FETCH_ASSOC);
    $terms    = $pdo->query("SELECT id, term_name, session_id FROM exam_terms WHERE status = 'Active' AND website_result_publish = 1 ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $parts    = $pdo->query("SELECT id, part_name, session_id FROM exam_parts WHERE status = 'Active' ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

    // যেসব ক্লাসের academic_sections-এ shift_id সেট করা নেই, তাদের জন্য students টেবিল থেকে ফলব্যাক শিফট ম্যাপিং
    $secShiftByClass = [];
    foreach ($sections as $scRow) {
        $scCid = (int) $scRow['class_id'];
        $scSid = (int) $scRow['shift_id'];
        if ($scCid > 0 && $scSid > 0) {
            $secShiftByClass[$scCid][$scSid] = true;
        }
    }
    try {
        $stuShiftRows = $pdo->query("SELECT DISTINCT class_id, shift_id FROM students WHERE status = 'Active' AND class_id > 0 AND shift_id > 0")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($stuShiftRows as $ssr) {
            $scCid = (int) $ssr['class_id'];
            $scSid = (int) $ssr['shift_id'];
            if (empty($secShiftByClass[$scCid])) {
                $fallback_class_shifts[$scCid][$scSid] = $scSid;
            }
        }
        foreach ($fallback_class_shifts as $cidKey => $sidMap) {
            $fallback_class_shifts[$cidKey] = array_values($sidMap);
        }
    } catch (Throwable $ignore) {
        $fallback_class_shifts = [];
    }
} catch (Throwable $e) {
    error_log('academic_result.php setup check failed: ' . $e->getMessage());
    $setup_incomplete = true;
}

function arv($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$f_branch     = (int) ($_GET['branch_id'] ?? 0);
if ($f_branch <= 0 && count($branches) === 1) {
    $f_branch = (int) $branches[0]['id'];
}
$f_session    = (int) ($_GET['session_id'] ?? 0);
if ($f_session <= 0 && count($sessions) === 1) {
    $f_session = (int) $sessions[0]['id'];
}
if ($f_session <= 0 && $sessions) {
    foreach ($sessions as $s_row) {
        if (!empty($s_row['is_current_session'])) {
            $f_session = (int) $s_row['id'];
            break;
        }
    }
}
$f_class      = (int) ($_GET['class_id'] ?? 0);
if ($f_class <= 0 && count($classes) === 1) {
    $f_class = (int) $classes[0]['id'];
}
$f_shift      = (int) ($_GET['shift_id'] ?? 0);
$f_section    = (int) ($_GET['section_id'] ?? 0);
$f_term       = (int) ($_GET['term_id'] ?? 0);
if ($f_term <= 0 && count($terms) === 1) {
    $f_term = (int) $terms[0]['id'];
}
$f_part       = (int) ($_GET['part_id'] ?? 0);
$f_roll       = trim((string) ($_GET['roll_no'] ?? ''));
$f_student_id = (int) ($_GET['student_id'] ?? 0);
$f_view       = (($_GET['view'] ?? 'report_card') === 'summary') ? 'summary' : 'report_card';
$f_autoprint  = !empty($_GET['autoprint']) && (string) $_GET['autoprint'] === '1';
$searched     = isset($_GET['search_result']);

$errors = [];
$results_list = [];
$transcript = null;

if ($searched && !$setup_incomplete) {
    try {
        if (count($branches) > 1 && $f_branch <= 0) {
            $errors['branch'] = t('ar_err_branch') !== 'ar_err_branch' ? t('ar_err_branch') : 'Branch is required';
        }
        if ($f_session <= 0) {
            $errors['session'] = t('ar_err_session') !== 'ar_err_session' ? t('ar_err_session') : 'Session is required';
        }
        if ($f_class <= 0) {
            $errors['class'] = t('ar_err_class') !== 'ar_err_class' ? t('ar_err_class') : 'Class is required';
        }
        if ($f_class > 0) {
            $eligible_shift_ids = [];
            foreach ($sections as $scRow) {
                if ((int) $scRow['class_id'] !== $f_class) {
                    continue;
                }
                if ($f_branch > 0 && (int) $scRow['branch_id'] > 0 && (int) $scRow['branch_id'] !== $f_branch) {
                    continue;
                }
                if ((int) $scRow['shift_id'] > 0) {
                    $eligible_shift_ids[(int) $scRow['shift_id']] = true;
                }
            }
            if (!$eligible_shift_ids && !empty($fallback_class_shifts[$f_class])) {
                foreach ($fallback_class_shifts[$f_class] as $fbSid) {
                    $eligible_shift_ids[(int) $fbSid] = true;
                }
            }
            if ($eligible_shift_ids) {
                if ($f_shift <= 0 || empty($eligible_shift_ids[$f_shift])) {
                    $errors['shift'] = current_lang() === 'en' ? 'Shift is required' : 'শিফট সিলেক্ট করা বাধ্যতামূলক';
                }
            }

            $eligible_section_ids = [];
            foreach ($sections as $scRow) {
                if ((int) $scRow['class_id'] !== $f_class) {
                    continue;
                }
                if ($f_branch > 0 && (int) $scRow['branch_id'] > 0 && (int) $scRow['branch_id'] !== $f_branch) {
                    continue;
                }
                if ($f_shift > 0 && (int) $scRow['shift_id'] > 0 && (int) $scRow['shift_id'] !== $f_shift) {
                    continue;
                }
                if ($eligible_shift_ids && $f_shift <= 0) {
                    continue;
                }
                $eligible_section_ids[(int) $scRow['id']] = true;
            }
            if ($eligible_section_ids) {
                if ($f_section <= 0 || empty($eligible_section_ids[$f_section])) {
                    $errors['section'] = current_lang() === 'en' ? 'Section is required' : 'সেকশন সিলেক্ট করা বাধ্যতামূলক';
                }
            }
        }
        if ($f_term <= 0) {
            $errors['term'] = t('ar_err_term') !== 'ar_err_term' ? t('ar_err_term') : 'Term is required';
        }
        if ($f_student_id <= 0 && $f_roll === '') {
            $errors['roll'] = current_lang() === 'en' ? 'Roll No / Student ID is required' : 'রোল নং / স্টুডেন্ট আইডি দেওয়া বাধ্যতামূলক';
        }

        if (!$errors) {
            $term_check = $pdo->prepare("SELECT id FROM exam_terms WHERE id = ? AND session_id = ? AND website_result_publish = 1 AND status = 'Active'");
            $term_check->execute([$f_term, $f_session]);
            if (!$term_check->fetch()) {
                $errors['term'] = t('ar_term_not_published');
            } else {
                $grade_stmt = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
                $grade_stmt->execute([$f_session]);
                $grade_bands = $grade_stmt->fetchAll(PDO::FETCH_ASSOC);

                $branchSql = $f_branch > 0 ? " AND (s.branch_id = ? OR s.branch_id IS NULL)" : "";

                if ($f_student_id > 0) {
                    $stu_sql = "SELECT s.* FROM students s WHERE s.id = ?{$branchSql}
                                AND ((s.session_id = ? AND s.class_id = ? AND s.status = 'Active')
                                     OR EXISTS (SELECT 1 FROM exam_marks em WHERE em.student_id = s.id AND em.term_id = ? AND em.session_id = ? AND em.class_id = ?))
                                LIMIT 1";
                    $stu_p = [$f_student_id];
                    if ($f_branch > 0) $stu_p[] = $f_branch;
                    array_push($stu_p, $f_session, $f_class, $f_term, $f_session, $f_class);
                    $stu_stmt = $pdo->prepare($stu_sql);
                    $stu_stmt->execute($stu_p);
                    $stu = $stu_stmt->fetch(PDO::FETCH_ASSOC);
                    if ($stu) {
                        $stu['class_id'] = $f_class;
                        $transcript = [
                            'student' => $stu,
                            'calc'    => pr_compute_student_transcript($pdo, $stu, $f_session, $f_term, $f_part, $grade_bands),
                        ];
                    } else {
                        $errors['general'] = t('ar_student_not_found');
                    }
                } else {
                    $where = [
                        "((s.session_id = ? AND s.class_id = ? AND s.status = 'Active')
                          OR EXISTS (SELECT 1 FROM exam_marks em WHERE em.student_id = s.id AND em.term_id = ? AND em.session_id = ? AND em.class_id = ?))"
                    ];
                    $params = [$f_session, $f_class, $f_term, $f_session, $f_class];
                    if ($f_branch > 0) {
                        $where[] = "(s.branch_id = ? OR s.branch_id IS NULL)";
                        $params[] = $f_branch;
                    }
                    if ($f_shift > 0) {
                        $where[] = "s.shift_id = ?";
                        $params[] = $f_shift;
                    }
                    if ($f_section > 0) {
                        $where[] = "s.section_id = ?";
                        $params[] = $f_section;
                    }
                    if ($f_roll !== '') {
                        $where[] = "(s.roll_no = ? OR s.student_id = ?)";
                        $params[] = $f_roll;
                        $params[] = $f_roll;
                    }

                    $stu_stmt = $pdo->prepare(
                        "SELECT s.* FROM students s WHERE " . implode(' AND ', $where) . " ORDER BY (s.roll_no + 0) ASC, s.roll_no ASC, s.id ASC"
                    );
                    $stu_stmt->execute($params);
                    $students = $stu_stmt->fetchAll(PDO::FETCH_ASSOC);

                    if (!$students) {
                        $errors['general'] = t('ar_no_student_found');
                    } elseif ($f_roll !== '' && count($students) === 1) {
                        $stu = $students[0];
                        $stu['class_id'] = $f_class;
                        $transcript = [
                            'student' => $stu,
                            'calc'    => pr_compute_student_transcript($pdo, $stu, $f_session, $f_term, $f_part, $grade_bands),
                        ];
                    } else {
                        foreach ($students as $stu) {
                            $stu['class_id'] = $f_class;
                            $calc = pr_compute_student_transcript($pdo, $stu, $f_session, $f_term, $f_part, $grade_bands);
                            if (empty($calc['has_subjects'])) {
                                continue;
                            }
                            $results_list[] = ['student' => $stu, 'calc' => $calc];
                        }
                        if (!$results_list) {
                            $errors['general'] = t('ar_no_subjects');
                        } else {
                            // মেরিট অনুসারে সাজানো: Pass আগে -> GPA DESC -> Obtained DESC -> Roll ASC
                            usort($results_list, function ($a, $b) {
                                if ($a['calc']['fail'] !== $b['calc']['fail']) {
                                    return $a['calc']['fail'] ? 1 : -1;
                                }
                                if ((float) $b['calc']['gpa'] !== (float) $a['calc']['gpa']) {
                                    return (float) $b['calc']['gpa'] <=> (float) $a['calc']['gpa'];
                                }
                                if ((float) $b['calc']['obtained_total'] !== (float) $a['calc']['obtained_total']) {
                                    return (float) $b['calc']['obtained_total'] <=> (float) $a['calc']['obtained_total'];
                                }
                                return ((int) ($a['student']['roll_no'] ?? 0)) <=> ((int) ($b['student']['roll_no'] ?? 0));
                            });
                        }
                    }
                }
            }
        }
    } catch (Throwable $e) {
        error_log('academic_result.php search failed: ' . $e->getMessage());
        $errors['general'] = t('ar_load_error');
    }
} elseif ($searched && $setup_incomplete) {
    $errors['general'] = t('ar_setup_msg');
}

$qs_base = [
    'branch_id'  => $f_branch,
    'session_id' => $f_session,
    'class_id'   => $f_class,
    'shift_id'   => $f_shift,
    'section_id' => $f_section,
    'term_id'    => $f_term,
    'part_id'    => $f_part,
];
$rcLogoMaxH = max(44, min(80, (int) ($ws['logo_height'] ?? 64)));
$rcLogoRadius = ($ws['logo_shape'] ?? 'auto') === 'circle' ? '50%' : (($ws['logo_shape'] ?? 'auto') === 'rounded' ? '10px' : '0');
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo t('academic_result_title'); ?> - <?php echo arv($inst['institute_name']); ?></title>
<?php if (!empty($inst['favicon_path'])): ?><link rel="icon" href="<?php echo arv($inst['favicon_path']); ?>"><?php endif; ?>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<style>
    :root { --accent: #0d9488; --navy: #0f2942; }
    * { box-sizing: border-box; }
    body { font-family: 'Hind Siliguri', 'Segoe UI', Arial, sans-serif; margin: 0; background: #f4f6f9; color: #1f2937; }
    .ar-banner { background: linear-gradient(135deg, #0f2942, #1e3a5f); color: #fff; text-align: center; padding: 32px 16px 42px; font-size: 26px; font-weight: 700; letter-spacing: .5px; }
    .ar-wrap { max-width: 1120px; margin: -24px auto 48px; padding: 0 16px; }
    .ar-card { background: #fff; border-radius: 12px; box-shadow: 0 6px 24px rgba(15,41,66,0.08); overflow: hidden; border: 1px solid #e2e8f0; }
    .ar-card-head { background: #f8fafc; padding: 15px 22px; font-weight: 700; border-bottom: 1px solid #e2e8f0; color: var(--navy); }
    .ar-card-body { padding: 24px; }
    .ar-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px 22px; }
    @media (max-width: 768px) { .ar-grid { grid-template-columns: 1fr; } }
    .ar-field label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; color: #334155; }
    .ar-field label .req { color: #dc2626; }
    .ar-field select, .ar-field input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; background: #fff; }
    .ar-field select:focus, .ar-field input:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px rgba(13,148,136,.15); }
    .ar-field .err { color: #dc2626; font-size: 12.5px; margin-top: 5px; }
    .ar-search-btn-row { text-align: center; margin-top: 26px; display: flex; justify-content: center; gap: 12px; flex-wrap: wrap; }
    .btn-ar-search { background: linear-gradient(135deg, #0d9488, #0f766e); color: #fff; border: none; padding: 12px 38px; border-radius: 8px; font-weight: 700; font-size: 15px; cursor: pointer; box-shadow: 0 4px 12px rgba(13,148,136,.25); }
    .btn-ar-search:hover { filter: brightness(1.05); }
    .ar-alert { padding: 13px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px; }
    .ar-alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
    .ar-alert-info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; }
    table.ar-list { width: 100%; border-collapse: collapse; margin-top: 8px; }
    table.ar-list th, table.ar-list td { padding: 11px 12px; border-bottom: 1px solid #e5e7eb; text-align: left; font-size: 14px; }
    table.ar-list th { background: #f8fafc; font-weight: 700; color: var(--navy); }
    .badge-pass { color: #15803d; font-weight: 700; }
    .badge-fail { color: #dc2626; font-weight: 700; }
    .btn-view { background: var(--navy); color: #fff; padding: 6px 14px; border-radius: 6px; text-decoration: none; font-size: 13px; font-weight: 600; display: inline-block; }
    .ar-back { display: inline-block; margin-top: 18px; color: var(--navy); text-decoration: none; font-weight: 600; font-size: 14px; }
    .rc-wrap { border: 1px solid #cbd5e1; padding: 24px; background: #fff; border-radius: 8px; }
    .rc-top { display: flex; gap: 20px; align-items: flex-start; border-bottom: 2px solid #0f2942; padding-bottom: 16px; margin-bottom: 16px; flex-wrap: wrap; }
    .rc-center { flex: 1; text-align: center; min-width: 240px; }
    .rc-logo-img { height: <?php echo $rcLogoMaxH; ?>px; width: <?php echo ($ws['logo_shape'] ?? 'auto') === 'circle' ? $rcLogoMaxH . 'px' : 'auto'; ?>; max-width: 220px; object-fit: <?php echo ($ws['logo_shape'] ?? 'auto') === 'circle' ? 'cover' : 'contain'; ?>; border-radius: <?php echo $rcLogoRadius; ?>; margin-bottom: 6px; }
    .rc-center h4 { margin: 4px 0; font-size: 20px; color: var(--navy); }
    .rc-badge { display: inline-block; margin-top: 6px; background: var(--navy); color: #fff; padding: 4px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; }
    .rc-scale table { border-collapse: collapse; font-size: 11.5px; }
    .rc-scale th, .rc-scale td { border: 1px solid #cbd5e1; padding: 4px 8px; text-align: center; }
    .rc-scale th { background: #f8fafc; }
    .rc-info { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 24px; margin-bottom: 16px; background: #f8fafc; padding: 14px 16px; border-radius: 8px; border: 1px solid #e2e8f0; }
    @media (max-width: 640px) { .rc-info { grid-template-columns: 1fr; } }
    .rc-info .row-line { display: flex; gap: 6px; font-size: 14px; }
    .rc-info .lbl { min-width: 135px; font-weight: 600; color: #475569; }
    table.rc-subj-table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
    table.rc-subj-table th, table.rc-subj-table td { border: 1px solid #cbd5e1; padding: 9px 10px; font-size: 13.5px; text-align: center; }
    table.rc-subj-table th { background: #f1f5f9; color: var(--navy); }
    table.rc-subj-table td:nth-child(2) { text-align: left; font-weight: 500; }
    .rc-subj-fail { color: #dc2626; font-weight: 700; }
    .rc-subj-pass { color: #15803d; font-weight: 700; }
    .rc-overall { display: flex; flex-wrap: wrap; justify-content: center; gap: 18px; font-size: 16px; font-weight: 700; margin: 18px 0 4px; padding: 14px; background: #f8fafc; border-radius: 8px; border: 1px solid #e2e8f0; }
    .no-print button { margin-bottom: 14px; background: var(--navy); color: #fff; border: none; padding: 9px 22px; border-radius: 6px; font-weight: 700; cursor: pointer; }
    .ar-rc-toolbar {
        display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap;
        gap: 12px; margin-bottom: 16px; padding: 12px 16px; background: #f8fafc;
        border: 1px solid #cbd5e1; border-radius: 10px;
    }
    .ar-rc-toolbar-group { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
    .ar-view-pill {
        display: inline-flex; align-items: center; gap: 6px; padding: 7px 14px; border-radius: 7px;
        font-size: 13.5px; font-weight: 700; text-decoration: none; border: 1px solid #cbd5e1;
        background: #fff; color: #334155; transition: all .15s ease;
    }
    .ar-view-pill:hover { border-color: var(--accent); color: var(--navy); }
    .ar-view-pill.active { background: var(--accent); border-color: var(--accent); color: #fff; box-shadow: 0 2px 8px rgba(13,148,136,.22); }
    .ar-paper-select {
        padding: 6px 10px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 13px;
        font-weight: 600; background: #fff; color: #1e293b; width: auto;
    }
    .ar-bw-toggle {
        display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border-radius: 7px;
        border: 1px solid #cbd5e1; background: #fff; font-size: 13px; font-weight: 600; color: #334155; cursor: pointer;
    }
    .btn-ar-print {
        margin-bottom: 0 !important; background: linear-gradient(135deg, #0f2942, #1e3a8a) !important;
        color: #fff !important; border: none; padding: 8px 18px !important; border-radius: 7px !important;
        font-weight: 700; font-size: 13.5px; cursor: pointer; display: inline-flex; align-items: center; gap: 7px;
        box-shadow: 0 3px 10px rgba(15,41,66,.2);
    }
    .btn-ar-print:hover { filter: brightness(1.08); }
    .btn-print-inline {
        background: #0d9488; color: #fff; padding: 6px 12px; border-radius: 6px;
        text-decoration: none; font-size: 13px; font-weight: 600; display: inline-block; margin-left: 6px;
    }
    .ar-official-rc-stage { overflow-x: auto; padding: 4px 0; }
    .ar-att-strip {
        display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px;
        margin: 12px 0 16px;
    }
    .ar-att-box {
        background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; text-align: center;
    }
    .ar-att-box small { display: block; color: #64748b; font-size: 12px; margin-bottom: 2px; }
    .ar-att-box strong { font-size: 15px; color: var(--navy); }
    @media print {
        @page { margin: 8mm; }
        .top-bar, .header-brand, #siteHeader, .navbar, #siteNav, .nav-backdrop, #siteNavBackdrop,
        .breaking-news-bar, .hdr-quick-actions, .ar-banner, .no-print, .ar-back,
        footer, .pub-footer, .ps-footer { display: none !important; }
        html, body { background: #fff !important; }
        .ar-wrap { margin: 0 !important; max-width: none !important; width: 100% !important; padding: 0 !important; }
        .ar-card, .ar-card-body, .ar-official-rc-stage {
            box-shadow: none !important; border: none !important; padding: 0 !important;
            margin: 0 !important; overflow: visible !important; background: transparent !important;
        }
    }
</style>
</head>
<body>
    <?php $current_page = 'academic_result'; require __DIR__ . '/site_header.php'; ?>
    <div class="ar-banner"><?php echo t('academic_result_title'); ?></div>

    <div class="ar-wrap">
        <?php if ($transcript): $stu = $transcript['student']; $calc = $transcript['calc'];
            $cls = $pdo->prepare("SELECT class_name FROM academic_classes WHERE id = ?"); $cls->execute([$f_class]); $class_name = $cls->fetchColumn();
            $shf = $pdo->prepare("SELECT shift_name FROM academic_shifts WHERE id = ?"); $shf->execute([$stu['shift_id']]); $shift_name = $shf->fetchColumn();
            $sec = $pdo->prepare("SELECT section_name FROM academic_sections WHERE id = ?"); $sec->execute([$stu['section_id']]); $section_name = $sec->fetchColumn();
            $trm = $pdo->prepare("SELECT term_name FROM exam_terms WHERE id = ?"); $trm->execute([$f_term]); $term_name = $trm->fetchColumn();
            $sess = $pdo->prepare("SELECT session_name FROM academic_sessions WHERE id = ?"); $sess->execute([$f_session]); $session_name = $sess->fetchColumn();
            $qs_stu_view = array_merge($qs_base, [
                'student_id'    => (int) ($stu['id'] ?? 0),
                'roll_no'       => $f_roll,
                'search_result' => 1,
            ]);
            $url_report_card = 'academic_result.php?' . http_build_query(array_merge($qs_stu_view, ['view' => 'report_card']));
            $url_summary     = 'academic_result.php?' . http_build_query(array_merge($qs_stu_view, ['view' => 'summary']));
            $is_en = (current_lang() === 'en');
            $pub_rc_html = '';
            $pub_rc_rendered = false;
            if ($f_view === 'report_card' && !empty($calc['has_subjects'])) {
                $ar_saved_get = $_GET;
                $GLOBALS['PUBLIC_RC_VIEW'] = true;
                $GLOBALS['PUBLIC_RC_BRANCH_ID'] = (int) ($f_branch > 0 ? $f_branch : ($stu['branch_id'] ?? 0));
                $_GET = [
                    'session_id'    => $f_session,
                    'class_id'      => $f_class,
                    'shift_id'      => (int) ($stu['shift_id'] ?? $f_shift),
                    'section_id'    => (int) ($stu['section_id'] ?? $f_section),
                    'group_id'      => (int) ($stu['group_id'] ?? 0),
                    'term_id'       => $f_term,
                    'part_id'       => $f_part,
                    'student_id'    => (int) ($stu['id'] ?? 0),
                    'show_merit'    => '1',
                    'search_result' => '1',
                ];
                ob_start();
                try {
                    include __DIR__ . '/admin/result_students_report_card.php';
                    $pub_rc_html = (string) ob_get_clean();
                } catch (Throwable $rc_ex) {
                    ob_end_clean();
                    error_log('academic_result.php official report card render fallback: ' . $rc_ex->getMessage());
                    $pub_rc_html = '';
                }
                unset($GLOBALS['PUBLIC_RC_VIEW'], $GLOBALS['PUBLIC_RC_BRANCH_ID']);
                $_GET = $ar_saved_get;
                if ($pub_rc_html !== '') {
                    $pub_rc_html = (string) preg_replace(
                        '#(\bsrc\s*=\s*["\']|url\(\s*["\']?)\.\./(?=(?:uploads|assets|images|img)/)#i',
                        '$1',
                        $pub_rc_html
                    );
                    $pub_rc_rendered = (bool) preg_match('/class="[^"]*(?:rc-wrap|cc-sheet|cb-page|sc-sheet|fc-sheet|mc-sheet|mpk-sheet|bt-sheet|mt-sheet|ib-sheet)\b/i', $pub_rc_html);
                }
            }
        ?>
        <div class="ar-card">
            <div class="ar-card-body">
                <div class="ar-rc-toolbar no-print">
                    <div class="ar-rc-toolbar-group">
                        <a class="ar-back" style="margin:0;" href="academic_result.php?<?php echo http_build_query($qs_base); ?>">← <?php echo t('ar_search_again'); ?></a>
                    </div>
                    <?php if (!empty($calc['has_subjects'])): ?>
                    <div class="ar-rc-toolbar-group">
                        <a href="<?php echo arv($url_report_card); ?>" class="ar-view-pill<?php echo $f_view === 'report_card' ? ' active' : ''; ?>">
                            <i class="fa-solid fa-award"></i> <?php echo $is_en ? 'Report Card' : 'অফিসিয়াল রিপোর্ট কার্ড'; ?>
                        </a>
                        <a href="<?php echo arv($url_summary); ?>" class="ar-view-pill<?php echo $f_view === 'summary' ? ' active' : ''; ?>">
                            <i class="fa-solid fa-table-list"></i> <?php echo $is_en ? 'Quick Summary' : 'সংক্ষিপ্ত ফলাফল'; ?>
                        </a>
                        <select id="rcPaperSel" data-ss="off" class="ar-paper-select" onchange="if(window.rcUpdatePrintPage){window.rcUpdatePrintPage();}" title="Paper Size">
                            <option value="A4">A4</option>
                            <option value="legal">Legal</option>
                            <option value="letter">Letter</option>
                        </select>
                        <label class="ar-bw-toggle" title="Grayscale Ink-Saver">
                            <input type="checkbox" onchange="document.body.classList.toggle('rc-grayscale', this.checked)"> B&amp;W
                        </label>
                        <button type="button" class="btn-ar-print" onclick="if(window.rcUpdatePrintPage){window.rcUpdatePrintPage();} window.print();">
                            <i class="fa-solid fa-print"></i> <?php echo $is_en ? 'Print Report Card' : 'রিপোর্ট কার্ড প্রিন্ট করুন'; ?>
                        </button>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if ($pub_rc_rendered): ?>
                    <div class="ar-official-rc-stage">
                        <?php echo $pub_rc_html; ?>
                    </div>
                <?php else: ?>
                <div class="rc-wrap">
                    <div class="rc-top">
                        <div class="rc-center">
                            <?php if (!empty($inst['logo_path'])): ?><img src="<?php echo arv($inst['logo_path']); ?>" alt="Logo" class="rc-logo-img"><br><?php endif; ?>
                            <h4><?php echo arv($inst['institute_name']); ?></h4>
                            <?php if (!empty($inst['eiin_no'])): ?><p style="margin:2px 0;font-size:12.5px;color:#64748b;">EIIN: <?php echo arv($inst['eiin_no']); ?></p><?php endif; ?>
                            <div class="rc-badge"><?php echo t('ar_result_badge'); ?> : <?php echo arv($term_name); ?> — <?php echo arv($session_name); ?></div>
                        </div>
                        <?php if (!empty($calc['grade_bands'])): ?>
                        <div class="rc-scale">
                            <table>
                                <thead><tr><th><?php echo t('ar_grade_th'); ?></th><th>%</th><th><?php echo t('ar_gp_th'); ?></th></tr></thead>
                                <tbody>
                                <?php foreach ($calc['grade_bands'] as $band): ?>
                                    <tr><td><?php echo arv($band['grade_letter']); ?></td><td><?php echo arv(rtrim(rtrim(number_format((float) $band['mark_from'], 2), '0'), '.')); ?>-<?php echo arv(rtrim(rtrim(number_format((float) $band['mark_to'], 2), '0'), '.')); ?></td><td><?php echo arv(rtrim(rtrim(number_format((float) $band['gpa'], 2), '0'), '.')); ?></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="rc-info">
                        <div class="row-line"><div class="lbl"><?php echo t('ar_name_lbl'); ?></div>:&nbsp;<strong><?php echo arv($stu['name_en']); ?></strong></div>
                        <div class="row-line"><div class="lbl"><?php echo t('ar_roll_id_lbl'); ?></div>:&nbsp;<strong><?php echo arv($stu['roll_no']); ?></strong> / <?php echo arv($stu['student_id']); ?></div>
                        <div class="row-line"><div class="lbl"><?php echo t('ar_father_name_lbl'); ?></div>:&nbsp;<?php echo arv($stu['father_name']); ?></div>
                        <div class="row-line"><div class="lbl"><?php echo t('ar_class_lbl'); ?></div>:&nbsp;<?php echo arv($class_name); ?><?php echo $section_name ? ' (' . arv($section_name) . ($shift_name ? ' — ' . arv($shift_name) : '') . ')' : ''; ?></div>
                    </div>
                    <?php if ($calc['has_subjects']): ?>
                    <?php
                    $ar_custom_cols = null;
                    $ar_avail_cols  = [];
                    $ar_resolved    = null;
                    $ar_highest     = [];
                    try {
                        if ($pdo->query("SHOW TABLES LIKE 'exam_result_settings'")->fetch()) {
                            rc_ensure_result_settings_schema($pdo);
                            $ar_rs = $pdo->query("SELECT report_card_template, report_card_columns_json FROM exam_result_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
                            if (($ar_rs['report_card_template'] ?? '') === 'Custom Column Breakdown') {
                                $ar_avail_cols  = rc_available_result_columns($pdo, $f_session, $f_class, $f_term);
                                $ar_custom_cols = !empty($ar_rs['report_card_columns_json'])
                                    ? rc_normalize_selected_columns($ar_rs['report_card_columns_json'], $ar_avail_cols)
                                    : rc_default_custom_columns();
                                $ar_stu_id   = (int) ($stu['id'] ?? 0);
                                $ar_group_id = (int) ($stu['group_id'] ?? 0);
                                $ar_defs_orig = rc_get_subject_defs($pdo, $f_class, $f_term, $f_part, $ar_group_id);
                                $ar_custom_cols = rc_filter_visible_result_columns($pdo, $f_class, $f_term, $ar_defs_orig, $ar_custom_cols);
                                $ar_sids = array_keys($ar_defs_orig);
                                $ar_marks_orig = [];
                                $ar_att_orig = [];
                                if ($ar_sids) {
                                    $in_as = implode(',', array_fill(0, count($ar_sids), '?'));
                                    $amk_sql = "SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND subject_id IN ($in_as) AND student_id = ?";
                                    $amk_p = array_merge([$f_term], $ar_sids, [$ar_stu_id]);
                                    if ($f_part > 0) { $amk_sql .= " AND part_id = ?"; $amk_p[] = $f_part; }
                                    $amk = $pdo->prepare($amk_sql);
                                    $amk->execute($amk_p);
                                    foreach ($amk->fetchAll(PDO::FETCH_ASSOC) as $r) {
                                        $ar_marks_orig[(int) $r['subject_id']][(int) $r['part_id']] = $r['marks_obtained'];
                                    }
                                    $aat_sql = "SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND subject_id IN ($in_as) AND student_id = ?";
                                    $aat = $pdo->prepare($aat_sql . ($f_part > 0 ? " AND part_id = ?" : ''));
                                    $aat->execute($amk_p);
                                    foreach ($aat->fetchAll(PDO::FETCH_ASSOC) as $r) {
                                        $ar_att_orig[(int) $r['subject_id']][(int) $r['part_id']] = $r['status'];
                                    }
                                    if (in_array('highest_marks', $ar_custom_cols, true)) {
                                        $ahi_sql = "SELECT subject_id, MAX(total_m) AS hi FROM (SELECT student_id, subject_id, SUM(marks_obtained) AS total_m FROM exam_marks WHERE term_id = ? AND class_id = ? AND subject_id IN ($in_as)" . ($f_part > 0 ? " AND part_id = ?" : '') . " GROUP BY student_id, subject_id) t GROUP BY subject_id";
                                        $ahi_p = array_merge([$f_term, $f_class], $ar_sids);
                                        if ($f_part > 0) { $ahi_p[] = $f_part; }
                                        $ahi = $pdo->prepare($ahi_sql);
                                        $ahi->execute($ahi_p);
                                        foreach ($ahi->fetchAll(PDO::FETCH_ASSOC) as $r) {
                                            $ar_highest[(int) $r['subject_id']] = (float) $r['hi'];
                                        }
                                    }
                                }
                                $ar_rc_comp = ($f_part === 0) ? rc_term_composition($pdo, $f_term, $f_class) : null;
                                $ar_comp_marks = [];
                                if ($ar_rc_comp) {
                                    [, $ar_cm_all,] = rc_compose_term($pdo, $ar_rc_comp, $f_class, $ar_defs_orig, [$ar_stu_id => $ar_marks_orig], [$ar_stu_id => $ar_att_orig], [$ar_stu_id]);
                                    $ar_comp_marks = $ar_cm_all[$ar_stu_id] ?? [];
                                }
                                $ar_subm_all = ($f_part === 0) ? rc_load_subterm_monthly_marks($pdo, $f_term, $f_class, [$ar_stu_id]) : [];
                                $ar_resolved = rc_resolve_subject_component_cells(
                                    $pdo, $f_session, $f_class, $f_term,
                                    $ar_defs_orig, $ar_marks_orig, $ar_att_orig,
                                    $ar_rc_comp, $ar_comp_marks, $ar_subm_all[$ar_stu_id] ?? [],
                                    $ar_custom_cols
                                );
                            }
                        }
                    } catch (Throwable $e) {
                        $ar_custom_cols = null;
                    }
                    $ar_fmt = static fn($n): string => floor((float) $n) == (float) $n ? number_format((float) $n, 0) : number_format((float) $n, 2);
                    $ar_summary_keys = ['full_marks', 'highest_marks', 'total', 'percentage', 'letter_grade', 'grade_point', 'gpa', 'remarks'];
                    ?>
                    <?php if ($ar_custom_cols !== null): ?>
                    <table class="rc-subj-table">
                        <thead>
                            <tr>
                                <th><?php echo t('ar_sl_th'); ?></th>
                                <th><?php echo t('ar_subject_th'); ?></th>
                                <?php foreach ($ar_custom_cols as $ck):
                                    $lbl = $ar_avail_cols[$ck]['label'] ?? ucfirst(str_replace('_', ' ', $ck));
                                    $hint = (!in_array($ck, $ar_summary_keys, true) && isset($ar_resolved['col_full'][$ck]) && $ar_resolved['col_full'][$ck] !== null)
                                        ? ' (' . $ar_fmt($ar_resolved['col_full'][$ck]) . ')'
                                        : '';
                                ?>
                                    <th><?php echo arv($lbl . $hint); ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                        <?php $ar_n = max(1, count($calc['subject_rows'])); $ar_ri = 0; foreach ($calc['subject_rows'] as $sr):
                            $sid_s = (int) ($sr['subject_id'] ?? 0);
                            $nt = !empty($sr['not_taken']);
                        ?>
                            <tr>
                                <td><?php echo (int) $sr['sl']; ?></td>
                                <td><?php echo arv($sr['name']); ?><?php echo !empty($sr['optional']) ? ' <small style="color:#64748b;">(4th)</small>' : ''; ?></td>
                                <?php foreach ($ar_custom_cols as $ck): ?>
                                    <?php if ($ck === 'full_marks'): ?>
                                        <td><?php echo $nt ? '-' : $ar_fmt($sr['full'] ?? 0); ?></td>
                                    <?php elseif ($ck === 'highest_marks'): ?>
                                        <td><?php echo (!$nt && isset($ar_highest[$sid_s])) ? $ar_fmt($ar_highest[$sid_s]) : '—'; ?></td>
                                    <?php elseif ($ck === 'total'): ?>
                                        <td><strong><?php echo $nt ? '-' : $ar_fmt($sr['obtained'] ?? 0); ?></strong></td>
                                    <?php elseif ($ck === 'percentage'): ?>
                                        <td><?php echo ($nt || ($sr['full'] ?? 0) <= 0) ? '-' : number_format(((float) $sr['obtained'] / (float) $sr['full']) * 100, 1) . '%'; ?></td>
                                    <?php elseif ($ck === 'letter_grade'): ?>
                                        <td class="<?php echo !empty($sr['fail']) ? 'rc-subj-fail' : 'rc-subj-pass'; ?>"><?php echo $nt ? '-' : (!empty($sr['fail']) ? 'F' : arv($sr['gl'])); ?></td>
                                    <?php elseif ($ck === 'grade_point'): ?>
                                        <td><?php echo $nt ? '-' : number_format((float) ($sr['gp'] ?? 0), 2); ?></td>
                                    <?php elseif ($ck === 'gpa'): ?>
                                        <?php if ($ar_ri === 0): ?>
                                            <td rowspan="<?php echo $ar_n; ?>" style="vertical-align:middle;font-weight:700;"><?php echo $calc['fail'] ? '0.00 (F)' : number_format((float) $calc['gpa'], 2) . ' (' . arv($calc['gl']) . ')'; ?></td>
                                        <?php endif; ?>
                                    <?php elseif ($ck === 'remarks'): ?>
                                        <td class="<?php echo !empty($sr['fail']) ? 'rc-subj-fail' : 'rc-subj-pass'; ?>"><?php echo $nt ? 'Not Taken' : (!empty($sr['fail']) ? t('ar_fail') : t('ar_pass')); ?></td>
                                    <?php else: ?>
                                        <?php $cell = $ar_resolved['cells'][$sid_s][$ck] ?? ['value' => null, 'absent' => false, 'applicable' => false, 'full' => 0.0]; ?>
                                        <?php if ($nt || empty($cell['applicable']) || (float) ($cell['full'] ?? 0) <= 0): ?>
                                            <td style="color:#94a3b8;">—</td>
                                        <?php elseif (!empty($cell['absent'])): ?>
                                            <td class="rc-subj-fail">Ab</td>
                                        <?php elseif ($cell['value'] === null): ?>
                                            <td>-</td>
                                        <?php else: ?>
                                            <td><?php echo $ar_fmt($cell['value']); ?></td>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        <?php $ar_ri++; endforeach; ?>
                        </tbody>
                    </table>
                    <?php else: ?>
                    <table class="rc-subj-table">
                        <thead>
                            <tr>
                                <th><?php echo t('ar_sl_th'); ?></th>
                                <th><?php echo t('ar_subject_th'); ?></th>
                                <th>Full Marks</th>
                                <th>Obtained Marks</th>
                                <th><?php echo t('ar_grade_th'); ?></th>
                                <th><?php echo t('ar_gp_th'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($calc['subject_rows'] as $sr): ?>
                            <tr>
                                <td><?php echo (int) $sr['sl']; ?></td>
                                <td><?php echo arv($sr['name']); ?><?php echo !empty($sr['optional']) ? ' <small style="color:#64748b;">(4th)</small>' : ''; ?></td>
                                <td><?php echo !empty($sr['not_taken']) ? '-' : number_format((float) ($sr['full'] ?? 0), 2); ?></td>
                                <td><?php echo !empty($sr['not_taken']) ? '-' : number_format((float) ($sr['obtained'] ?? 0), 2); ?></td>
                                <td class="<?php echo !empty($sr['fail']) ? 'rc-subj-fail' : 'rc-subj-pass'; ?>"><?php echo !empty($sr['not_taken']) ? '-' : (!empty($sr['fail']) ? 'F' : arv($sr['gl'])); ?></td>
                                <td><?php echo !empty($sr['not_taken']) ? '-' : number_format((float) ($sr['gp'] ?? 0), 2); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                    <div class="rc-overall">
                        <span><?php echo t('ar_result_lbl'); ?>: <span class="<?php echo $calc['fail'] ? 'badge-fail' : 'badge-pass'; ?>"><?php echo $calc['fail'] ? t('ar_fail') : t('ar_pass'); ?></span></span>
                        <span>Total: <?php echo number_format((float) $calc['obtained_total'], 2); ?> / <?php echo number_format((float) $calc['full_total'], 2); ?></span>
                        <span>GPA: <?php echo $calc['fail'] ? '0.00' : number_format((float) $calc['gpa'], 2); ?></span>
                        <span><?php echo t('ar_grade_th'); ?>: <?php echo arv($calc['gl']); ?></span>
                    </div>
                    <?php
                    $ar_att = $calc['attendance'] ?? null;
                    if (is_array($ar_att) && ((int) ($ar_att['working_days'] ?? 0) > 0 || (int) ($ar_att['present_days'] ?? 0) > 0 || (int) ($ar_att['absent_days'] ?? 0) > 0)):
                        $ar_wd = (int) ($ar_att['working_days'] ?? 0);
                        $ar_pr = (int) ($ar_att['present_days'] ?? 0);
                        $ar_ab = (int) ($ar_att['absent_days'] ?? 0);
                        $ar_ap = isset($ar_att['percentage']) ? (float) $ar_att['percentage'] : ($ar_wd > 0 ? round(($ar_pr / $ar_wd) * 100, 1) : 0.0);
                    ?>
                    <div class="ar-att-strip">
                        <div class="ar-att-box"><small><?php echo $is_en ? 'Total Working Days' : 'মোট কার্যদিবস'; ?></small><strong><?php echo $ar_wd; ?></strong></div>
                        <div class="ar-att-box"><small><?php echo $is_en ? 'Total Present' : 'উপস্থিতি'; ?></small><strong style="color:#15803d;"><?php echo $ar_pr; ?></strong></div>
                        <div class="ar-att-box"><small><?php echo $is_en ? 'Total Absent' : 'অনুপস্থিতি'; ?></small><strong style="color:#dc2626;"><?php echo $ar_ab; ?></strong></div>
                        <div class="ar-att-box"><small><?php echo $is_en ? 'Attendance %' : 'উপস্থিতির হার'; ?></small><strong><?php echo arv(rtrim(rtrim(number_format($ar_ap, 1), '0'), '.') . '%'); ?></strong></div>
                    </div>
                    <?php endif; ?>
                    <?php else: ?>
                        <p style="text-align:center;color:#b91c1c;"><?php echo t('ar_no_subjects'); ?></p>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <?php if ($f_autoprint && !empty($calc['has_subjects'])): ?>
                <script>
                    window.addEventListener('load', function () {
                        setTimeout(function () {
                            if (window.rcUpdatePrintPage) { window.rcUpdatePrintPage(); }
                            window.print();
                        }, 350);
                    });
                </script>
                <?php endif; ?>
                <a class="ar-back no-print" href="academic_result.php">← <?php echo t('ar_search_again'); ?></a>
            </div>
        </div>
        <?php else: ?>

        <?php if ($setup_incomplete): ?>
        <div class="ar-card">
            <div class="ar-card-body">
                <div class="ar-alert ar-alert-danger"><?php echo t('ar_setup_msg'); ?></div>
            </div>
        </div>
        <a class="ar-back" href="index.php"><i class="fa-solid fa-arrow-left"></i> <?php echo t('ar_back_home'); ?></a>
        <?php else: ?>

        <div class="ar-card">
            <div class="ar-card-head"><i class="fa-solid fa-magnifying-glass"></i> <?php echo t('ar_search_for_result'); ?></div>
            <div class="ar-card-body">
                <?php if (!$terms): ?>
                    <div class="ar-alert ar-alert-info">
                        <i class="fa-solid fa-circle-info"></i>
                        <?php echo current_lang() === 'en'
                            ? 'No exam term has been published to the website yet. Admin can publish terms from Exam Module > Exam Settings > Exam Terms.'
                            : 'এখনো কোনো পরীক্ষার ফলাফল ওয়েবসাইটে প্রকাশ (Website Result Publish) করা হয়নি। অ্যাডমিন প্যানেলের Exam Module > Exam Settings > Exam Terms থেকে প্রকাশ করুন।'; ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($errors['general'])): ?><div class="ar-alert ar-alert-danger"><?php echo arv($errors['general']); ?></div><?php endif; ?>
                <form method="GET" action="academic_result.php" id="arForm" data-no-class-scope>
                    <input type="hidden" name="search_result" value="1">
                    <div class="ar-grid">
                        <?php if ($branches): ?>
                        <div class="ar-field">
                            <label><?php echo t('af_branch'); ?> <span class="req">*</span></label>
                            <select name="branch_id" id="arBranch" <?php echo count($branches) > 1 ? 'required' : ''; ?>>
                                <?php if (count($branches) > 1): ?><option value=""><?php echo t('af_select_branch'); ?></option><?php endif; ?>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?php echo (int) $b['id']; ?>" <?php echo $f_branch === (int) $b['id'] ? 'selected' : ''; ?>><?php echo arv($b['branch_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['branch'])): ?><div class="err"><?php echo arv($errors['branch']); ?></div><?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <div class="ar-field">
                            <label><?php echo t('af_session'); ?> <span class="req">*</span></label>
                            <select name="session_id" id="arSession" required>
                                <option value=""><?php echo t('af_select_session'); ?></option>
                                <?php foreach ($sessions as $s): ?>
                                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>><?php echo arv($s['session_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['session'])): ?><div class="err"><?php echo arv($errors['session']); ?></div><?php endif; ?>
                        </div>
                        <div class="ar-field">
                            <label><?php echo t('af_class'); ?> <span class="req">*</span></label>
                            <select name="class_id" id="arClass" required>
                                <option value=""><?php echo t('af_select_class'); ?></option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo arv($c['class_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['class'])): ?><div class="err"><?php echo arv($errors['class']); ?></div><?php endif; ?>
                        </div>
                        <div class="ar-field">
                            <label><?php echo t('af_shift'); ?> <span class="req" id="arShiftReq">*</span></label>
                            <select name="shift_id" id="arShift" required>
                                <option value=""><?php echo t('af_select_shift'); ?></option>
                                <?php foreach ($shifts as $sh): ?>
                                    <option value="<?php echo (int) $sh['id']; ?>" <?php echo $f_shift === (int) $sh['id'] ? 'selected' : ''; ?>><?php echo arv($sh['shift_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['shift'])): ?><div class="err"><?php echo arv($errors['shift']); ?></div><?php endif; ?>
                        </div>
                        <div class="ar-field">
                            <label><?php echo t('af_section'); ?> <span class="req" id="arSectionReq">*</span></label>
                            <select name="section_id" id="arSection" required>
                                <option value=""><?php echo t('af_select_section'); ?></option>
                                <?php foreach ($sections as $sc): ?>
                                    <option value="<?php echo (int) $sc['id']; ?>" data-class="<?php echo (int) $sc['class_id']; ?>" data-shift="<?php echo (int) $sc['shift_id']; ?>" data-branch="<?php echo (int) $sc['branch_id']; ?>" <?php echo $f_section === (int) $sc['id'] ? 'selected' : ''; ?>><?php echo arv($sc['section_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['section'])): ?><div class="err"><?php echo arv($errors['section']); ?></div><?php endif; ?>
                        </div>
                        <div class="ar-field">
                            <label><?php echo t('ar_term_lbl'); ?> <span class="req">*</span></label>
                            <select name="term_id" id="arTerm" required>
                                <option value=""><?php echo t('ar_select_exam_term'); ?></option>
                                <?php foreach ($terms as $t): ?>
                                    <option value="<?php echo (int) $t['id']; ?>" data-session="<?php echo (int) $t['session_id']; ?>" <?php echo $f_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo arv($t['term_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['term'])): ?><div class="err"><?php echo arv($errors['term']); ?></div><?php endif; ?>
                        </div>
                        <div class="ar-field">
                            <label><?php echo t('ar_part_lbl'); ?></label>
                            <select name="part_id" id="arPart" data-auto-select="off">
                                <option value=""><?php echo t('ar_select_exam_part'); ?></option>
                                <?php foreach ($parts as $p): ?>
                                    <option value="<?php echo (int) $p['id']; ?>" data-session="<?php echo (int) $p['session_id']; ?>" <?php echo $f_part === (int) $p['id'] ? 'selected' : ''; ?>><?php echo arv($p['part_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ar-field">
                            <label><?php echo t('ar_roll_id_lbl'); ?> <span class="req">*</span></label>
                            <input type="text" name="roll_no" id="arRoll" value="<?php echo arv($f_roll); ?>" placeholder="<?php echo t('ar_roll_id_ph'); ?>" required>
                            <?php if (!empty($errors['roll'])): ?><div class="err"><?php echo arv($errors['roll']); ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="ar-search-btn-row">
                        <button type="submit" class="btn-ar-search"><i class="fa-solid fa-magnifying-glass"></i> <?php echo t('ar_search_btn'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($searched && $results_list): ?>
        <div class="ar-card" style="margin-top:22px;">
            <div class="ar-card-head"><?php echo t('ar_result_list_title'); ?> (<?php echo count($results_list); ?> <?php echo t('ar_students_word'); ?>)</div>
            <div class="ar-card-body" style="overflow-x:auto;">
                <table class="ar-list">
                    <thead>
                        <tr>
                            <th>Merit</th>
                            <th><?php echo t('ar_roll_no_th'); ?></th>
                            <th>Student ID</th>
                            <th><?php echo t('ar_name_lbl'); ?></th>
                            <th>Total Marks</th>
                            <th>GPA</th>
                            <th>Grade</th>
                            <th><?php echo t('ar_result_lbl'); ?></th>
                            <th><?php echo t('ar_action_th'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $pos = 1; foreach ($results_list as $row): $s = $row['student']; $c = $row['calc']; ?>
                        <tr>
                            <td><?php echo $c['fail'] ? '-' : $pos++; ?></td>
                            <td><?php echo arv($s['roll_no']); ?></td>
                            <td><?php echo arv($s['student_id']); ?></td>
                            <td><?php echo arv($s['name_en']); ?></td>
                            <td><?php echo number_format((float) $c['obtained_total'], 2); ?> / <?php echo number_format((float) $c['full_total'], 2); ?></td>
                            <td><?php echo $c['fail'] ? '0.00' : number_format((float) $c['gpa'], 2); ?></td>
                            <td><?php echo arv($c['gl']); ?></td>
                            <td><span class="<?php echo $c['fail'] ? 'badge-fail' : 'badge-pass'; ?>"><?php echo $c['fail'] ? t('ar_fail') : t('ar_pass'); ?></span></td>
                            <td>
                                <a class="btn-view" href="academic_result.php?<?php echo http_build_query(array_merge($qs_base, ['student_id' => (int) $s['id'], 'view' => 'report_card', 'search_result' => 1])); ?>">
                                    <i class="fa-solid fa-award"></i> <?php echo current_lang() === 'en' ? 'Report Card' : 'রিপোর্ট কার্ড'; ?>
                                </a>
                                <a class="btn-print-inline" href="academic_result.php?<?php echo http_build_query(array_merge($qs_base, ['student_id' => (int) $s['id'], 'view' => 'report_card', 'autoprint' => 1, 'search_result' => 1])); ?>">
                                    <i class="fa-solid fa-print"></i> <?php echo current_lang() === 'en' ? 'Print' : 'প্রিন্ট'; ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <a class="ar-back" href="index.php"><i class="fa-solid fa-arrow-left"></i> <?php echo t('ar_back_home'); ?></a>
        <?php endif; ?>
        <?php endif; ?>
    </div>

    <?php
    $ar_scope_json = json_encode([
        'shifts'   => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['shift_name']], $shifts),
        'sections' => array_map(static fn($r) => [
            'id'        => (int) $r['id'],
            'name'      => (string) $r['section_name'],
            'class_id'  => (int) $r['class_id'],
            'shift_id'  => (int) $r['shift_id'],
            'branch_id' => (int) $r['branch_id'],
        ], $sections),
        'terms'    => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name'], 'session_id' => (int) $r['session_id']], $terms),
        'parts'    => array_map(static fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name'], 'session_id' => (int) $r['session_id']], $parts),
        'fallbackClassShifts' => $fallback_class_shifts,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    ?>
    <script>
        (function () {
            var SCOPE = <?php echo $ar_scope_json ?: '{}'; ?>;
            var elBranch  = document.getElementById('arBranch');
            var elSession = document.getElementById('arSession');
            var elClass   = document.getElementById('arClass');
            var elShift   = document.getElementById('arShift');
            var elSection = document.getElementById('arSection');
            var elTerm    = document.getElementById('arTerm');
            var elPart    = document.getElementById('arPart');
            var elShiftReq   = document.getElementById('arShiftReq');
            var elSectionReq = document.getElementById('arSectionReq');

            if (!elSession || !elClass) return;

            var phShift   = elShift && elShift.options[0] ? elShift.options[0].textContent : 'Select Shift';
            var phSection = elSection && elSection.options[0] ? elSection.options[0].textContent : 'Select Section';
            var phTerm    = elTerm && elTerm.options[0] ? elTerm.options[0].textContent : 'Select Exam Term';
            var phPart    = elPart && elPart.options[0] ? elPart.options[0].textContent : 'Select Exam Part';

            function notifySS(sel) {
                if (!sel) return;
                try { sel.dispatchEvent(new CustomEvent('ss:refresh', { bubbles: true })); } catch (e) {}
            }

            function rebuildSelect(sel, placeholder, items, autoSelectSingle) {
                if (!sel) return 0;
                var prev = String(sel.value || '');
                sel.innerHTML = '';
                var phOpt = document.createElement('option');
                phOpt.value = '';
                phOpt.textContent = placeholder;
                sel.appendChild(phOpt);

                var foundPrev = false;
                items.forEach(function (it) {
                    var opt = document.createElement('option');
                    opt.value = String(it.id);
                    opt.textContent = it.name;
                    if (String(it.id) === prev && prev !== '') {
                        opt.selected = true;
                        foundPrev = true;
                    }
                    sel.appendChild(opt);
                });

                if (foundPrev) {
                    sel.value = prev;
                } else if (autoSelectSingle && items.length === 1) {
                    sel.value = String(items[0].id);
                } else {
                    sel.value = '';
                }
                notifySS(sel);
                return items.length;
            }

            function syncArFilters() {
                var bid = elBranch ? (Number(elBranch.value) || 0) : 0;
                var sessId = Number(elSession.value) || 0;
                var cid = Number(elClass.value) || 0;

                // 1) Session -> Term & Part (only show terms/parts belonging to selected session)
                var validTerms = sessId > 0
                    ? (SCOPE.terms || []).filter(function (t) { return t.session_id === sessId; })
                    : [];
                rebuildSelect(elTerm, phTerm, validTerms, true);

                var validParts = sessId > 0
                    ? (SCOPE.parts || []).filter(function (p) { return p.session_id === sessId; })
                    : [];
                rebuildSelect(elPart, phPart, validParts, false);

                // 2) Class (+ Branch) -> Shift (strictly only shifts available in that class)
                var validShifts = [];
                if (cid > 0) {
                    var shSet = {};
                    (SCOPE.sections || []).forEach(function (sc) {
                        if (sc.class_id === cid && (!bid || !sc.branch_id || sc.branch_id === bid) && sc.shift_id > 0) {
                            shSet[sc.shift_id] = true;
                        }
                    });
                    if (Object.keys(shSet).length === 0 && SCOPE.fallbackClassShifts && SCOPE.fallbackClassShifts[cid]) {
                        SCOPE.fallbackClassShifts[cid].forEach(function (sidVal) { shSet[sidVal] = true; });
                    }
                    validShifts = (SCOPE.shifts || []).filter(function (sh) { return !!shSet[sh.id]; });
                }
                rebuildSelect(elShift, phShift, validShifts, true);
                var shiftRequired = (cid === 0 || validShifts.length > 0);
                if (elShift) elShift.required = shiftRequired;
                if (elShiftReq) elShiftReq.style.display = shiftRequired ? '' : 'none';

                // 3) Class + Shift (+ Branch) -> Section (strictly only sections under selected class + shift)
                var sid = elShift ? (Number(elShift.value) || 0) : 0;
                var validSections = [];
                if (cid > 0 && (validShifts.length === 0 || sid > 0)) {
                    validSections = (SCOPE.sections || []).filter(function (sc) {
                        if (sc.class_id !== cid) return false;
                        if (bid > 0 && sc.branch_id > 0 && sc.branch_id !== bid) return false;
                        if (sid > 0 && sc.shift_id > 0 && sc.shift_id !== sid) return false;
                        return true;
                    });
                }
                rebuildSelect(elSection, phSection, validSections, true);
                var secRequired = (cid === 0 || validSections.length > 0);
                if (elSection) elSection.required = secRequired;
                if (elSectionReq) elSectionReq.style.display = secRequired ? '' : 'none';
            }

            if (elBranch)  elBranch.addEventListener('change', syncArFilters);
            elSession.addEventListener('change', syncArFilters);
            elClass.addEventListener('change', syncArFilters);
            if (elShift)   elShift.addEventListener('change', syncArFilters);

            syncArFilters();
        })();
    </script>
<?php require_once __DIR__ . '/config/searchable_select.php'; echo searchable_select_assets(); ?>
<?php if (is_file(__DIR__ . '/site_footer.php')) { require __DIR__ . '/site_footer.php'; } ?>
</body>
</html>
