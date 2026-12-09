<?php
if (!isset($pdo) || empty($_SESSION['admin_logged']) || !function_exists('perm_page_allowed') || !perm_page_allowed($pdo, 'print_academic_calendar')) {
    http_response_code(403);
    exit('Access denied.');
}
// admin/print_academic_calendar.php - Academic Calendar এর এন্টারপ্রাইজ প্রিন্ট/PDF ভিউ
require_once __DIR__ . '/../config/document_templates.php';
require_once __DIR__ . '/../config/branding_policy.php';
function pcv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch();
if (!$inst) { $inst = ['institute_name' => 'School Name', 'logo_path' => null]; }
$logo_src = dt_logo_src($inst['logo_path'] ?? '', '../');

$current_session = $pdo->query("SELECT session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch();
$session_name = $current_session['session_name'] ?? date('Y');

$year = (int) ($_GET['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) { $year = (int) date('Y'); }

$layout = trim((string) ($_GET['layout'] ?? 'executive_portrait'));
if (!in_array($layout, ['executive_portrait', 'wall_poster_landscape', 'compact_list_memo'], true)) {
    $layout = 'executive_portrait';
}
$paper = strtoupper(trim((string) ($_GET['paper'] ?? 'A4')));
if (!in_array($paper, ['A4', 'LETTER', 'LEGAL'], true)) { $paper = 'A4'; }
$orient = $layout === 'wall_poster_landscape' ? 'landscape' : 'portrait';
$pac_page_css = dt_page_print_css($paper, $orient, 'narrow');

$pdo->exec(
    "CREATE TABLE IF NOT EXISTS academic_holidays (
        id INT AUTO_INCREMENT PRIMARY KEY,
        holiday_name VARCHAR(150) NOT NULL,
        start_date DATE NOT NULL,
        end_date DATE NOT NULL,
        holiday_type VARCHAR(30) NOT NULL DEFAULT 'General',
        remarks VARCHAR(255) NULL,
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )"
);

$stmt = $pdo->prepare("SELECT * FROM academic_holidays WHERE status='Active' AND start_date <= ? AND end_date >= ? ORDER BY start_date ASC");
$stmt->execute(["$year-12-31", "$year-01-01"]);
$holidays = $stmt->fetchAll();

$type_colors = [
    'General'    => '#1e3a8a',
    'Government' => '#0f766e',
    'Religious'  => '#7c3aed',
    'Exam'       => '#b91c1c',
    'Event'      => '#b45309',
];

$holiday_by_date = [];
foreach ($holidays as $h) {
    $cur = strtotime($h['start_date']);
    $end = strtotime($h['end_date']);
    while ($cur <= $end) {
        $ymd = date('Y-m-d', $cur);
        if ((int) date('Y', $cur) === $year && !isset($holiday_by_date[$ymd])) {
            $holiday_by_date[$ymd] = $h;
        }
        $cur = strtotime('+1 day', $cur);
    }
}

$months = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];
$weekdays = ['Su','Mo','Tu','We','Th','Fr','Sa'];

$pac_bid = function_exists('branch_current_id') ? branch_current_id() : null;
$pac_branch = [];
if ($pac_bid !== null) {
    $bst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bst->execute([$pac_bid]);
    $pac_branch = $bst->fetch() ?: [];
} else {
    $pac_branch = $pdo->query("SELECT * FROM branches WHERE status='Active' ORDER BY id ASC LIMIT 1")->fetch() ?: [];
}
$inst_title = ($pac_branch['branch_name'] ?? '') ?: ($inst['institute_name'] ?? 'Institution Name');
$inst_addr  = trim(implode(', ', array_filter([$pac_branch['address'] ?? '', $pac_branch['city'] ?? ''])));
?>

<style>
    @media print {
        .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer { display: none !important; }
        .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; padding: 0 !important; }
        .content-body { padding: 0 !important; margin: 0 !important; }
        .card-custom { border: none !important; box-shadow: none !important; padding: 0 !important; margin: 0 !important; }
        body { background: #fff !important; margin: 0 !important; }
        <?php echo $pac_page_css; ?>
        @page { margin: 8mm 8mm 14mm 8mm; }
        .pac-month-card { break-inside: avoid; page-break-inside: avoid; }
        .pac-wrap.layout-wall_poster_landscape { zoom: 0.94; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    }
    body.pac-grayscale .pac-wrap { filter: grayscale(100%) contrast(1.06); }
    .pac-wrap { background: #fff; max-width: 1120px; margin: 0 auto; color: #1e293b; }
    .pac-header { display: flex; align-items: center; justify-content: center; gap: 12px; border-bottom: 2px solid #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; text-align: center; }
    .pac-header img { height: 54px; width: auto; object-fit: contain; }
    .pac-header h3 { margin: 0; color: #1e3a8a; font-weight: 800; font-size: 20px; text-transform: uppercase; }
    .pac-header .pac-sub { font-size: 12px; color: #475569; margin-top: 2px; }
    .pac-badge { display: inline-block; margin-top: 5px; background: #1e3a8a; color: #fff; padding: 2px 14px; border-radius: 99px; font-size: 12px; font-weight: 700; letter-spacing: 0.4px; }

    .pac-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
    .pac-wrap.layout-wall_poster_landscape .pac-grid { grid-template-columns: repeat(4, 1fr); gap: 7px; }
    .pac-wrap.layout-wall_poster_landscape .pac-month-card { padding: 5px; }
    .pac-wrap.layout-wall_poster_landscape .pac-month-title { font-size: 11.5px; margin-bottom: 3px; }
    .pac-wrap.layout-wall_poster_landscape table.pac-cal { font-size: 9px; }
    .pac-wrap.layout-wall_poster_landscape table.pac-cal td { height: 15px; padding: 1px; }
    .pac-wrap.layout-wall_poster_landscape .pac-header { margin-bottom: 8px; padding-bottom: 6px; }
    .pac-wrap.layout-wall_poster_landscape .pac-header img { height: 40px; }
    .pac-wrap.layout-wall_poster_landscape .pac-header h3 { font-size: 16px; }

    .pac-month-card { border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px; background: #fff; }
    .pac-month-title { text-align: center; font-weight: 700; color: #1e3a8a; margin-bottom: 6px; font-size: 13.5px; border-bottom: 1px solid #e2e8f0; padding-bottom: 3px; }
    table.pac-cal { width: 100%; border-collapse: collapse; font-size: 10.5px; }
    table.pac-cal th { padding: 2px; color: #475569; font-weight: 700; text-align: center; }
    table.pac-cal td { padding: 2px; text-align: center; height: 21px; vertical-align: middle; }
    .pac-day-off { color: #fff; border-radius: 3px; font-weight: 700; display: inline-block; min-width: 17px; }
    .pac-legend { display: flex; flex-wrap: wrap; gap: 14px; justify-content: center; margin-top: 14px; font-size: 11.5px; }
    .pac-legend span.sw { display: inline-block; width: 11px; height: 11px; border-radius: 2px; margin-right: 4px; vertical-align: middle; }
    .pac-list { margin-top: 18px; font-size: 12px; }
    .pac-list table { width: 100%; border-collapse: collapse; }
    .pac-list th, .pac-list td { border: 1px solid #cbd5e1; padding: 5px 8px; text-align: left; }
    .pac-list th { background: #1e3a8a; color: #fff; font-weight: 700; }
    .pac-memo-bar { display: flex; justify-content: space-between; font-size: 12px; margin-bottom: 10px; border-bottom: 1px dashed #cbd5e1; padding-bottom: 6px; }
</style>

<div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <form method="GET" action="index.php" class="d-flex align-items-center gap-2 flex-wrap">
        <input type="hidden" name="page" value="print_academic_calendar">
        <label class="fw-bold mb-0 small">Year</label>
        <select name="year" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <?php for ($y = (int) date('Y') - 1; $y <= (int) date('Y') + 2; $y++): ?>
                <option value="<?php echo $y; ?>" <?php echo $y === $year ? 'selected' : ''; ?>><?php echo $y; ?></option>
            <?php endfor; ?>
        </select>
        <label class="fw-bold mb-0 small ms-1">Layout</label>
        <select name="layout" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <option value="executive_portrait" <?php echo $layout === 'executive_portrait' ? 'selected' : ''; ?>>Executive Portrait (Grid + Table)</option>
            <option value="wall_poster_landscape" <?php echo $layout === 'wall_poster_landscape' ? 'selected' : ''; ?>>Wall Poster Landscape (4x3 One-Page)</option>
            <option value="compact_list_memo" <?php echo $layout === 'compact_list_memo' ? 'selected' : ''; ?>>Official Notice Circular (Schedule)</option>
        </select>
        <label class="fw-bold mb-0 small ms-1">Paper</label>
        <select name="paper" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <option value="A4" <?php echo $paper === 'A4' ? 'selected' : ''; ?>>A4</option>
            <option value="LEGAL" <?php echo $paper === 'LEGAL' ? 'selected' : ''; ?>>Legal</option>
            <option value="LETTER" <?php echo $paper === 'LETTER' ? 'selected' : ''; ?>>Letter</option>
        </select>
    </form>
    <div class="d-flex align-items-center gap-3">
        <label class="form-check form-switch m-0 small d-flex align-items-center gap-1">
            <input type="checkbox" class="form-check-input" onchange="document.body.classList.toggle('pac-grayscale', this.checked)"> B&amp;W
        </label>
        <button type="button" class="btn btn-primary fw-bold px-4" style="background-color:#1e3a8a;" onclick="window.print()">
            <i class="fa-solid fa-print"></i> Print Calendar
        </button>
    </div>
</div>

<div class="card-custom pac-wrap layout-<?php echo pcv($layout); ?>">
    <div class="pac-header">
        <?php if ($logo_src !== ''): ?><img src="<?php echo pcv($logo_src); ?>" alt="logo"><?php endif; ?>
        <div>
            <h3><?php echo pcv($inst_title); ?></h3>
            <?php if ($inst_addr !== ''): ?><div class="pac-sub"><?php echo pcv($inst_addr); ?></div><?php endif; ?>
            <div class="pac-badge">Academic Calendar — <?php echo $year; ?> (Session: <?php echo pcv($session_name); ?>)</div>
        </div>
    </div>

    <?php if ($layout === 'compact_list_memo'): ?>
        <div class="pac-memo-bar">
            <span><strong>Memo / Ref:</strong> <?php echo pcv(strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $inst_title), 0, 4) ?: 'INST')); ?>/CAL/<?php echo $year; ?></span>
            <span><strong>Published:</strong> <?php echo date('d M, Y'); ?></span>
        </div>
        <p style="font-size:12.5px;margin-bottom:10px;">
            This is to notify all teachers, students, and guardians that the following academic holidays, examinations, and institutional events have been scheduled for the calendar year <strong><?php echo $year; ?></strong>:
        </p>
    <?php else: ?>
        <div class="pac-grid">
            <?php for ($m = 1; $m <= 12; $m++):
                $first_ts = mktime(0, 0, 0, $m, 1, $year);
                $days_in_month = (int) date('t', $first_ts);
                $start_wday = (int) date('w', $first_ts);
            ?>
                <div class="pac-month-card">
                    <div class="pac-month-title"><?php echo $months[$m]; ?> <?php echo $year; ?></div>
                    <table class="pac-cal">
                        <thead><tr><?php foreach ($weekdays as $w): ?><th><?php echo $w; ?></th><?php endforeach; ?></tr></thead>
                        <tbody>
                            <?php
                            $day = 1;
                            $cell = 0;
                            echo '<tr>';
                            for ($i = 0; $i < $start_wday; $i++) { echo '<td></td>'; $cell++; }
                            while ($day <= $days_in_month) {
                                if ($cell > 0 && $cell % 7 === 0) { echo '</tr><tr>'; }
                                $ymd = sprintf('%04d-%02d-%02d', $year, $m, $day);
                                if (isset($holiday_by_date[$ymd])) {
                                    $h = $holiday_by_date[$ymd];
                                    $color = $type_colors[$h['holiday_type']] ?? '#1e3a8a';
                                    echo '<td><span class="pac-day-off" style="background:' . $color . ';padding:1px 3px;" title="' . pcv($h['holiday_name']) . '">' . $day . '</span></td>';
                                } else {
                                    echo '<td>' . $day . '</td>';
                                }
                                $day++; $cell++;
                            }
                            while ($cell % 7 !== 0) { echo '<td></td>'; $cell++; }
                            echo '</tr>';
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php endfor; ?>
        </div>

        <div class="pac-legend">
            <?php foreach ($type_colors as $type => $color): ?>
                <span><span class="sw" style="background:<?php echo $color; ?>;"></span><?php echo pcv($type); ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($layout !== 'wall_poster_landscape'): ?>
    <div class="pac-list">
        <h6 style="color:#1e3a8a;font-weight:800;margin-bottom:6px;">Scheduled Holidays, Exams &amp; Events — <?php echo $year; ?></h6>
        <table>
            <thead><tr><th>#</th><th>Holiday / Event Name</th><th>Start Date</th><th>End Date</th><th>Days</th><th>Category</th><th>Remarks</th></tr></thead>
            <tbody>
                <?php if ($holidays): $i = 1; foreach ($holidays as $h): $days = (int) ((strtotime($h['end_date']) - strtotime($h['start_date'])) / 86400) + 1; ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><strong><?php echo pcv($h['holiday_name']); ?></strong></td>
                        <td><?php echo pcv(date('d M Y', strtotime($h['start_date']))); ?></td>
                        <td><?php echo pcv(date('d M Y', strtotime($h['end_date']))); ?></td>
                        <td><?php echo $days; ?></td>
                        <td><span class="badge" style="background:<?php echo pcv($type_colors[$h['holiday_type']] ?? '#1e3a8a'); ?>;color:#fff;"><?php echo pcv($h['holiday_type']); ?></span></td>
                        <td><?php echo pcv($h['remarks'] ?? '—'); ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="7" class="text-center text-muted">এই বছরে কোনো Holiday যোগ করা হয়নি।</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

    <?php echo dt_render_signature_bar(['Academic Coordinator', 'Principal / Head of Institute'], '#1e3a8a'); ?>
    <?php echo erp_render_powered_by_block(['surface' => 'table_print', 'size' => 'full', 'fixed_print' => true, 'print_only' => true]); ?>
</div>
