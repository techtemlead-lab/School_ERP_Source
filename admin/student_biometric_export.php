<?php
// admin/student_biometric_export.php - Student Bio Metric Export (CSV/DAT for ZKTeco / Attendance Devices)
require_once __DIR__ . '/../config/html_security.php';
require_once __DIR__ . '/../config/branch_scope.php';

function sbe_v($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$classes  = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status='Active' ORDER BY rank ASC, class_name ASC")->fetchAll();
$sec_w = ["status='Active'"]; $sec_p = [];
branch_apply_filter($sec_w, $sec_p);
$sec_st = $pdo->prepare("SELECT id, section_name, class_id FROM academic_sections WHERE " . implode(' AND ', $sec_w) . " ORDER BY section_name ASC");
$sec_st->execute($sec_p);
$sections = $sec_st->fetchAll();

$f_class   = (int) ($_GET['class_id'] ?? 0);
$f_section = (int) ($_GET['section_id'] ?? 0);

$where = ["s.status = 'Active'", 's.is_current = 1'];
$params = [];
if ($f_class > 0) { $where[] = 's.class_id = ?'; $params[] = $f_class; }
if ($f_section > 0) { $where[] = 's.section_id = ?'; $params[] = $f_section; }
branch_apply_filter($where, $params, 's.branch_id');

$st = $pdo->prepare(
    "SELECT s.student_id, s.roll_no, s.name_en, s.device_serial, ac.class_name, asec.section_name
     FROM students s
     LEFT JOIN academic_classes ac ON ac.id = s.class_id
     LEFT JOIN academic_sections asec ON asec.id = s.section_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY ac.rank ASC, (s.roll_no + 0) ASC, s.student_id ASC"
);
$st->execute($params);
$rows = $st->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="student_biometric_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Pin/Student ID', 'Name', 'Device Serial / User ID', 'Class', 'Section', 'Roll No']);
    foreach ($rows as $r) {
        fputcsv($out, erp_csv_safe_row([
            $r['student_id'],
            $r['name_en'],
            $r['device_serial'] ?: $r['student_id'],
            $r['class_name'] ?? '',
            $r['section_name'] ?? '',
            $r['roll_no'] ?? '',
        ]));
    }
    fclose($out);
    exit();
}
?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h4 class="fw-bold mb-0"><i class="fa-solid fa-fingerprint text-primary"></i> Student Bio Metric Export</h4>
        <a href="index.php?page=student_biometric_export&class_id=<?php echo $f_class; ?>&section_id=<?php echo $f_section; ?>&export=csv" class="btn btn-success btn-sm">
            <i class="fa-solid fa-file-csv"></i> Download Biometric CSV (<?php echo count($rows); ?>)
        </a>
    </div>
    <form method="GET" action="index.php" class="row g-2 mb-3 align-items-end">
        <input type="hidden" name="page" value="student_biometric_export">
        <div class="col-md-4">
            <label class="form-label small fw-bold mb-1">Class</label>
            <select name="class_id" class="form-select form-select-sm">
                <option value="0">-- All Classes --</option>
                <?php foreach ($classes as $c): ?>
                <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (int) $c['id'] ? 'selected' : ''; ?>><?php echo sbe_v($c['class_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label class="form-label small fw-bold mb-1">Section</label>
            <select name="section_id" class="form-select form-select-sm">
                <option value="0">-- All Sections --</option>
                <?php foreach ($sections as $sec): ?>
                <option value="<?php echo (int) $sec['id']; ?>" <?php echo $f_section === (int) $sec['id'] ? 'selected' : ''; ?>><?php echo sbe_v($sec['section_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fa-solid fa-filter"></i> Filter</button>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover align-middle">
            <thead class="table-light">
                <tr><th>#</th><th>Student ID (PIN)</th><th>Name</th><th>Device Serial</th><th>Class</th><th>Section</th><th>Roll</th></tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">কোনো সক্রিয় শিক্ষার্থী পাওয়া যায়নি।</td></tr>
            <?php else: foreach ($rows as $idx => $r): ?>
                <tr>
                    <td><?php echo $idx + 1; ?></td>
                    <td><code><?php echo sbe_v($r['student_id']); ?></code></td>
                    <td><?php echo sbe_v($r['name_en']); ?></td>
                    <td><?php echo sbe_v($r['device_serial'] ?: $r['student_id']); ?></td>
                    <td><?php echo sbe_v($r['class_name'] ?? '—'); ?></td>
                    <td><?php echo sbe_v($r['section_name'] ?? '—'); ?></td>
                    <td><?php echo sbe_v($r['roll_no'] ?? '—'); ?></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
