<?php
// admin/hr_employee_export.php - HR Module > Employee Export (CSV)
require_once __DIR__ . '/../config/html_security.php';
require_once __DIR__ . '/../config/branch_scope.php';

function hre_v($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }

$f_type   = trim((string) ($_GET['type'] ?? ''));
$f_status = trim((string) ($_GET['status'] ?? 'Active'));
if (!in_array($f_status, ['Active', 'Inactive', 'All'], true)) { $f_status = 'Active'; }

$where = ['e.is_current = 1'];
$params = [];
if ($f_type !== '') { $where[] = 'e.type = ?'; $params[] = $f_type; }
if ($f_status !== 'All') { $where[] = 'e.status = ?'; $params[] = $f_status; }
branch_apply_filter($where, $params, 'e.branch_id');

$st = $pdo->prepare(
    "SELECT e.employee_id, e.name, e.type, d.title AS designation, e.mobile, e.email,
            e.gender, e.joining_date, e.device_serial, e.status
     FROM employees e
     LEFT JOIN designations d ON d.id = e.designation_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY e.type ASC, e.`rank` ASC, e.name ASC"
);
$st->execute($params);
$rows = $st->fetchAll();

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    while (ob_get_level() > 0) { ob_end_clean(); }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hr_employees_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputs($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Employee ID', 'Name', 'Category', 'Designation', 'Mobile', 'Email', 'Gender', 'Joining Date', 'Device Serial', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, erp_csv_safe_row([
            $r['employee_id'],
            $r['name'],
            $r['type'],
            $r['designation'] ?? '',
            $r['mobile'] ?? '',
            $r['email'] ?? '',
            $r['gender'] ?? '',
            $r['joining_date'] ?? '',
            $r['device_serial'] ?? '',
            $r['status'],
        ]));
    }
    fclose($out);
    exit();
}
?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h4 class="fw-bold mb-0"><i class="fa-solid fa-file-export text-primary"></i> HR Employee Export</h4>
        <a href="index.php?page=hr_employee_export&type=<?php echo urlencode($f_type); ?>&status=<?php echo urlencode($f_status); ?>&export=csv" class="btn btn-success btn-sm">
            <i class="fa-solid fa-file-csv"></i> Export CSV (<?php echo count($rows); ?>)
        </a>
    </div>
    <form method="GET" action="index.php" class="row g-2 mb-3 align-items-end">
        <input type="hidden" name="page" value="hr_employee_export">
        <div class="col-md-4">
            <label class="form-label small fw-bold mb-1">Category</label>
            <select name="type" class="form-select form-select-sm">
                <option value="">-- All Categories --</option>
                <?php foreach (['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'] as $t): ?>
                <option value="<?php echo hre_v($t); ?>" <?php echo $f_type === $t ? 'selected' : ''; ?>><?php echo hre_v($t); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <label class="form-label small fw-bold mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="Active" <?php echo $f_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                <option value="Inactive" <?php echo $f_status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                <option value="All" <?php echo $f_status === 'All' ? 'selected' : ''; ?>>All</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="submit" class="btn btn-primary btn-sm w-100"><i class="fa-solid fa-filter"></i> Filter</button>
        </div>
    </form>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover align-middle">
            <thead class="table-light">
                <tr><th>#</th><th>ID</th><th>Name</th><th>Category</th><th>Designation</th><th>Mobile</th><th>Status</th></tr>
            </thead>
            <tbody>
            <?php if (!$rows): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">কোনো কর্মচারী পাওয়া যায়নি।</td></tr>
            <?php else: foreach ($rows as $idx => $r): ?>
                <tr>
                    <td><?php echo $idx + 1; ?></td>
                    <td><code><?php echo hre_v($r['employee_id']); ?></code></td>
                    <td><?php echo hre_v($r['name']); ?></td>
                    <td><?php echo hre_v($r['type']); ?></td>
                    <td><?php echo hre_v($r['designation'] ?? '—'); ?></td>
                    <td><?php echo hre_v($r['mobile'] ?? '—'); ?></td>
                    <td><span class="badge bg-<?php echo $r['status'] === 'Active' ? 'success' : 'secondary'; ?>"><?php echo hre_v($r['status']); ?></span></td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
