<?php
// result_statistics.php - পাবলিক পেজ: "ফলাফল > Result Statistics"
require_once __DIR__ . '/config/runtime.php';
erp_session_start();
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/public_result_helpers.php';
require_once __DIR__ . '/config/website_settings.php';
require_once __DIR__ . '/config/lang.php';

pr_ensure_result_tables($pdo);
$ws = ws_get($pdo);

$setup_incomplete = false;
$inst = ['institute_name' => 'Your School Name', 'logo_path' => '', 'favicon_path' => ''];
$branches = $sessions = $classes = $terms = $parts = [];
try {
    $inst_row = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
    if ($inst_row) { $inst = $inst_row + $inst; }
    $branches = $pdo->query("SELECT id, branch_name FROM branches WHERE status = 'Active' ORDER BY branch_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $sessions = $pdo->query("SELECT id, session_name, is_current_session FROM academic_sessions ORDER BY is_current_session DESC, session_name DESC")->fetchAll(PDO::FETCH_ASSOC);
    $classes  = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    $terms    = $pdo->query("SELECT id, term_name, session_id FROM exam_terms WHERE status = 'Active' AND website_result_publish = 1 ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $parts    = $pdo->query("SELECT id, part_name, session_id FROM exam_parts WHERE status = 'Active' ORDER BY rank ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    $setup_incomplete = true;
}

function stv($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$f_branch  = (int) ($_GET['branch_id'] ?? 0);
if ($f_branch <= 0 && count($branches) === 1) {
    $f_branch = (int) $branches[0]['id'];
}
$f_session = (int) ($_GET['session_id'] ?? 0);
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
$f_class   = (int) ($_GET['class_id'] ?? 0);
$f_term    = (int) ($_GET['term_id'] ?? 0);
if ($f_term <= 0 && count($terms) === 1) {
    $f_term = (int) $terms[0]['id'];
}
$f_part    = (int) ($_GET['part_id'] ?? 0);
$searched  = isset($_GET['search_result']);

$errors = [];
$stats = null;

if ($searched && !$setup_incomplete) {
    try {
        if ($f_session <= 0) $errors['session'] = t('rs_select_session_err');
        if ($f_term <= 0)    $errors['term']    = t('rs_select_term_err');

        if (!$errors) {
            $term_check = $pdo->prepare("SELECT id FROM exam_terms WHERE id = ? AND session_id = ? AND website_result_publish = 1 AND status = 'Active'");
            $term_check->execute([$f_term, $f_session]);
            if (!$term_check->fetch()) {
                $errors['term'] = t('ar_term_not_published');
            } else {
                $where = [
                    "((s.session_id = ? AND s.status = 'Active')
                      OR EXISTS (SELECT 1 FROM exam_marks em WHERE em.student_id = s.id AND em.term_id = ? AND em.session_id = ?))"
                ];
                $params = [$f_session, $f_term, $f_session];
                if ($f_class > 0) {
                    $where[] = "s.class_id = ?";
                    $params[] = $f_class;
                }
                if ($f_branch > 0) {
                    $where[] = "(s.branch_id = ? OR s.branch_id IS NULL)";
                    $params[] = $f_branch;
                }
                $stu_stmt = $pdo->prepare(
                    "SELECT s.id, s.class_id, s.group_id, s.religion, ac.class_name
                     FROM students s
                     LEFT JOIN academic_classes ac ON ac.id = s.class_id
                     WHERE " . implode(' AND ', $where)
                );
                $stu_stmt->execute($params);
                $students = $stu_stmt->fetchAll(PDO::FETCH_ASSOC);

                $grade_stmt = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
                $grade_stmt->execute([$f_session]);
                $grade_bands = $grade_stmt->fetchAll(PDO::FETCH_ASSOC);

                $appeared = 0;
                $passed = 0;
                $failed = 0;
                $grade_counts = [];
                foreach ($grade_bands as $band) {
                    $gl = trim((string) ($band['grade_letter'] ?? ''));
                    if ($gl !== '') {
                        $grade_counts[$gl] = 0;
                    }
                }
                $grade_counts['F'] = 0;
                $class_breakdown = [];

                foreach ($students as $stu) {
                    $r = pr_compute_student_transcript($pdo, $stu, $f_session, $f_term, $f_part, $grade_bands);
                    if (empty($r['has_subjects'])) continue;
                    $appeared++;
                    $cname = trim((string) ($stu['class_name'] ?? '')) ?: ('Class #' . (int) $stu['class_id']);
                    if (!isset($class_breakdown[$cname])) {
                        $class_breakdown[$cname] = ['appeared' => 0, 'passed' => 0, 'failed' => 0];
                    }
                    $class_breakdown[$cname]['appeared']++;
                    if ($r['fail']) {
                        $failed++;
                        $class_breakdown[$cname]['failed']++;
                        $grade_counts['F'] = ($grade_counts['F'] ?? 0) + 1;
                    } else {
                        $passed++;
                        $class_breakdown[$cname]['passed']++;
                        $gkey = trim((string) ($r['gl'] ?? ''));
                        if ($gkey !== '') {
                            $grade_counts[$gkey] = ($grade_counts[$gkey] ?? 0) + 1;
                        }
                    }
                }

                $pass_rate = $appeared > 0 ? round(($passed / $appeared) * 100, 2) : 0;
                $max_count = max(array_merge([1], array_values($grade_counts)));
                $stats = compact('appeared', 'passed', 'failed', 'pass_rate', 'grade_counts', 'max_count', 'class_breakdown');
            }
        }
    } catch (Throwable $e) {
        error_log('result_statistics.php failed: ' . $e->getMessage());
        $errors['general'] = t('ar_load_error');
    }
} elseif ($searched && $setup_incomplete) {
    $errors['general'] = t('ar_setup_msg');
}
?>
<!DOCTYPE html>
<html lang="<?php echo current_lang(); ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo t('result_statistics_title'); ?> - <?php echo stv($inst['institute_name']); ?></title>
<?php if (!empty($inst['favicon_path'])): ?><link rel="icon" href="<?php echo stv($inst['favicon_path']); ?>"><?php endif; ?>
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
<style>
    :root { --accent: #0d9488; --navy: #0f2942; }
    * { box-sizing: border-box; }
    body { font-family: 'Hind Siliguri', 'Segoe UI', Arial, sans-serif; margin: 0; background: #f4f6f9; color: #1f2937; }
    .rs-banner { background: linear-gradient(135deg, #0f2942, #1e3a5f); color: #fff; text-align: center; padding: 32px 16px 42px; font-size: 26px; font-weight: 700; letter-spacing: .5px; }
    .rs-wrap { max-width: 980px; margin: -24px auto 48px; padding: 0 16px; }
    .rs-card { background: #fff; border-radius: 12px; box-shadow: 0 6px 24px rgba(15,41,66,0.08); overflow: hidden; margin-bottom: 22px; border: 1px solid #e2e8f0; }
    .rs-card-head { background: #f8fafc; padding: 15px 22px; font-weight: 700; border-bottom: 1px solid #e2e8f0; color: var(--navy); display: flex; justify-content: space-between; align-items: center; }
    .rs-card-body { padding: 24px; }
    .rs-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px 22px; }
    @media (max-width: 768px) { .rs-grid { grid-template-columns: 1fr; } }
    .rs-field label { display: block; font-weight: 600; font-size: 14px; margin-bottom: 6px; color: #334155; }
    .rs-field label .req { color: #dc2626; }
    .rs-field select { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 14px; background: #fff; }
    .rs-field .err { color: #dc2626; font-size: 12.5px; margin-top: 5px; }
    .rs-search-btn-row { text-align: center; margin-top: 26px; }
    .btn-rs-search { background: linear-gradient(135deg, #0d9488, #0f766e); color: #fff; border: none; padding: 12px 38px; border-radius: 8px; font-weight: 700; font-size: 15px; cursor: pointer; }
    .rs-alert-danger { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px; }
    .rs-alert-info { background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; padding: 12px 16px; border-radius: 8px; margin-bottom: 18px; font-size: 14px; }
    .rs-summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
    @media (max-width: 700px) { .rs-summary { grid-template-columns: repeat(2, 1fr); } }
    .rs-stat-box { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 18px; text-align: center; }
    .rs-stat-box .num { font-size: 28px; font-weight: 800; color: var(--navy); }
    .rs-stat-box.pass .num { color: #15803d; }
    .rs-stat-box.fail .num { color: #dc2626; }
    .rs-stat-box .lbl { font-size: 13px; color: #64748b; margin-top: 4px; font-weight: 600; }
    .rs-bar-row { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
    .rs-bar-row .gl { width: 46px; font-weight: 700; }
    .rs-bar-track { flex: 1; background: #f1f5f9; border-radius: 6px; overflow: hidden; height: 22px; }
    .rs-bar-fill { height: 100%; background: linear-gradient(90deg, #0d9488, #14b8a6); border-radius: 6px; }
    .rs-bar-fill.f { background: linear-gradient(90deg, #f87171, #dc2626); }
    .rs-bar-count { width: 46px; text-align: right; font-weight: 700; }
    table.rs-table { width: 100%; border-collapse: collapse; }
    table.rs-table th, table.rs-table td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; font-size: 14px; }
    table.rs-table th { background: #f8fafc; color: var(--navy); }
    .rs-back { display: inline-block; margin-top: 4px; color: var(--navy); text-decoration: none; font-weight: 600; font-size: 14px; }
    @media print {
        @page { margin: 8mm 8mm 14mm 8mm; }
        .top-bar, .header-brand, .navbar, .breaking-news-bar, .hdr-quick-actions, .rs-banner, .rs-back, .no-print, footer, .ps-footer { display: none !important; }
        .rs-wrap { margin: 0; max-width: 100%; padding-bottom: 14mm !important; }
    }
</style>
</head>
<body>
    <?php $current_page = 'result_statistics'; require __DIR__ . '/site_header.php'; ?>
    <div class="rs-banner"><?php echo t('result_statistics_title'); ?></div>

    <div class="rs-wrap">
        <div class="rs-card no-print">
            <div class="rs-card-head"><span><i class="fa-solid fa-chart-column"></i> <?php echo t('rs_filter_title'); ?></span></div>
            <div class="rs-card-body">
                <?php if (!$terms): ?>
                    <div class="rs-alert-info">
                        <i class="fa-solid fa-circle-info"></i>
                        <?php echo current_lang() === 'en'
                            ? 'No exam term has been published yet.'
                            : 'এখনো কোনো পরীক্ষার ফলাফল ওয়েবসাইটে প্রকাশ করা হয়নি।'; ?>
                    </div>
                <?php endif; ?>
                <?php if (!empty($errors['general'])): ?><div class="rs-alert-danger"><?php echo stv($errors['general']); ?></div><?php endif; ?>
                <form method="GET" action="result_statistics.php">
                    <input type="hidden" name="search_result" value="1">
                    <div class="rs-grid">
                        <?php if ($branches): ?>
                        <div class="rs-field">
                            <label><?php echo t('af_branch'); ?></label>
                            <select name="branch_id" data-auto-select="<?php echo count($branches) === 1 ? 'on' : 'off'; ?>">
                                <?php if (count($branches) > 1): ?><option value="0"><?php echo t('all_branch'); ?></option><?php endif; ?>
                                <?php foreach ($branches as $b): ?>
                                    <option value="<?php echo (int) $b['id']; ?>" <?php echo $f_branch === (int) $b['id'] ? 'selected' : ''; ?>><?php echo stv($b['branch_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="rs-field">
                            <label><?php echo t('af_session'); ?> <span class="req">*</span></label>
                            <select name="session_id" id="rsSession" onchange="filterRsDependents()" required>
                                <option value=""><?php echo t('af_select_session'); ?></option>
                                <?php foreach ($sessions as $s): ?>
                                    <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (int) $s['id'] ? 'selected' : ''; ?>><?php echo stv($s['session_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['session'])): ?><div class="err"><?php echo stv($errors['session']); ?></div><?php endif; ?>
                        </div>
                        <div class="rs-field">
                            <label><?php echo t('af_class'); ?> <span style="font-weight:400;color:#888;">(<?php echo t('rs_class_hint'); ?>)</span></label>
                            <select name="class_id" data-auto-select="off">
                                <option value=""><?php echo t('rs_all_classes'); ?></option>
                                <?php foreach ($classes as $c): ?>
                                    <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo stv($c['class_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="rs-field">
                            <label><?php echo t('ar_term_lbl'); ?> <span class="req">*</span></label>
                            <select name="term_id" id="rsTerm" required>
                                <option value=""><?php echo t('ar_select_exam_term'); ?></option>
                                <?php foreach ($terms as $t): ?>
                                    <option value="<?php echo (int) $t['id']; ?>" data-session="<?php echo (int) $t['session_id']; ?>" <?php echo $f_term === (int) $t['id'] ? 'selected' : ''; ?>><?php echo stv($t['term_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (!empty($errors['term'])): ?><div class="err"><?php echo stv($errors['term']); ?></div><?php endif; ?>
                        </div>
                        <div class="rs-field">
                            <label><?php echo t('ar_part_lbl'); ?></label>
                            <select name="part_id" id="rsPart" data-auto-select="off">
                                <option value=""><?php echo t('ar_select_exam_part'); ?></option>
                                <?php foreach ($parts as $p): ?>
                                    <option value="<?php echo (int) $p['id']; ?>" data-session="<?php echo (int) $p['session_id']; ?>" <?php echo $f_part === (int) $p['id'] ? 'selected' : ''; ?>><?php echo stv($p['part_name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="rs-search-btn-row">
                        <button type="submit" class="btn-rs-search"><i class="fa-solid fa-magnifying-glass"></i> <?php echo t('rs_show_stats_btn'); ?></button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($searched && $stats): ?>
            <div class="rs-card">
                <div class="rs-card-head">
                    <span><?php echo t('result_statistics_title'); ?></span>
                    <button type="button" class="no-print" onclick="window.print()" style="background:var(--navy);color:#fff;border:none;padding:6px 14px;border-radius:6px;cursor:pointer;font-size:13px;"><i class="fa-solid fa-print"></i> <?php echo t('ar_print_btn'); ?></button>
                </div>
                <div class="rs-card-body">
                    <div class="rs-summary">
                        <div class="rs-stat-box"><div class="num"><?php echo (int) $stats['appeared']; ?></div><div class="lbl"><?php echo t('rs_appeared'); ?></div></div>
                        <div class="rs-stat-box pass"><div class="num"><?php echo (int) $stats['passed']; ?></div><div class="lbl"><?php echo t('rs_passed'); ?></div></div>
                        <div class="rs-stat-box fail"><div class="num"><?php echo (int) $stats['failed']; ?></div><div class="lbl"><?php echo t('rs_failed'); ?></div></div>
                        <div class="rs-stat-box"><div class="num"><?php echo stv($stats['pass_rate']); ?>%</div><div class="lbl"><?php echo t('rs_pass_rate'); ?></div></div>
                    </div>
                </div>
            </div>

            <?php if ($stats['appeared'] > 0): ?>
            <div class="rs-card">
                <div class="rs-card-head"><span><?php echo t('rs_grade_distribution'); ?></span></div>
                <div class="rs-card-body">
                    <?php foreach ($stats['grade_counts'] as $gl => $cnt): ?>
                        <div class="rs-bar-row">
                            <div class="gl"><?php echo stv($gl); ?></div>
                            <div class="rs-bar-track">
                                <div class="rs-bar-fill<?php echo $gl === 'F' ? ' f' : ''; ?>" style="width: <?php echo $stats['max_count'] > 0 ? round(($cnt / $stats['max_count']) * 100) : 0; ?>%;"></div>
                            </div>
                            <div class="rs-bar-count"><?php echo (int) $cnt; ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php if (!empty($stats['class_breakdown']) && count($stats['class_breakdown']) > 1): ?>
            <div class="rs-card">
                <div class="rs-card-head"><span>Class-wise Summary</span></div>
                <div class="rs-card-body" style="overflow-x:auto;">
                    <table class="rs-table">
                        <thead><tr><th>Class</th><th>Appeared</th><th>Passed</th><th>Failed</th><th>Pass Rate</th></tr></thead>
                        <tbody>
                        <?php foreach ($stats['class_breakdown'] as $cn => $cb): $pr = $cb['appeared'] > 0 ? round(($cb['passed'] / $cb['appeared']) * 100, 1) : 0; ?>
                            <tr>
                                <td><strong><?php echo stv($cn); ?></strong></td>
                                <td><?php echo (int) $cb['appeared']; ?></td>
                                <td style="color:#15803d;font-weight:700;"><?php echo (int) $cb['passed']; ?></td>
                                <td style="color:#dc2626;font-weight:700;"><?php echo (int) $cb['failed']; ?></td>
                                <td><?php echo stv($pr); ?>%</td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endif; ?>
            <?php else: ?>
                <div class="rs-alert-danger"><?php echo t('rs_no_result_found'); ?></div>
            <?php endif; ?>
        <?php endif; ?>

        <a class="rs-back" href="index.php"><i class="fa-solid fa-arrow-left"></i> <?php echo t('ar_back_home'); ?></a>
    </div>

    <script>
        function filterRsDependents() {
            const sid = document.getElementById('rsSession')?.value || '';
            [document.getElementById('rsTerm'), document.getElementById('rsPart')].forEach(sel => {
                if (!sel) return;
                Array.from(sel.options).forEach(opt => {
                    if (!opt.value) { opt.hidden = false; opt.disabled = false; return; }
                    const hide = Boolean(sid && opt.dataset.session !== sid);
                    opt.hidden = hide;
                    opt.disabled = hide;
                    if (hide && opt.selected) { sel.value = ''; }
                });
            });
        }
        filterRsDependents();
    </script>
<?php require_once __DIR__ . '/config/searchable_select.php'; echo searchable_select_assets(); ?>
<?php if (is_file(__DIR__ . '/site_footer.php')) { require __DIR__ . '/site_footer.php'; } ?>
</body>
</html>
