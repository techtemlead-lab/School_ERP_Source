<?php
// admin/library_reports.php - Library Module > Reports
require_once __DIR__ . '/../config/table_print.php';
function lv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$tab = $_GET['tab'] ?? 'overdue';
$today = date('Y-m-d');
$from = $_GET['from'] ?? date('Y-m-01');
$to   = $_GET['to'] ?? date('Y-m-d');

$lr_titles = [
    'overdue' => 'Overdue Books Report',
    'history' => 'Book Return History',
    'fine'    => 'Library Fine Collection Report',
    'popular' => 'Most Popular Books (Top 20)',
];
$lr_title = $lr_titles[$tab] ?? 'Library Report';
$lr_sub   = $tab === 'history' ? ('Period: ' . $from . ' to ' . $to) : ('As of: ' . $today);

if (($_GET['print_report'] ?? '') === '1'):
    require_once __DIR__ . '/../config/modern_print_kit.php';
    $lr_inst = mpk_fetch_institute($pdo);
    $lr_books = []; $lr_issues = []; $lr_fine_collected = 0.0;
    try {
        $lr_books = $pdo->query(
            "SELECT lb.title, COALESCE(lb.author, '—') AS author, COALESCE(lc.category_name, 'General') AS category_name,
                    COALESCE(lb.shelf_no, '—') AS shelf_no, lb.total_copies, lb.available_copies, lb.price
             FROM library_books lb
             LEFT JOIN library_categories lc ON lc.id = lb.category_id
             WHERE lb.status = 'Active'
             ORDER BY lb.title ASC"
        )->fetchAll(PDO::FETCH_ASSOC);
        $lr_issues = $pdo->query(
            "SELECT li.issue_date, li.due_date, lb.title, s.name_en, s.student_id AS stu_code, s.roll_no,
                    COALESCE(ac.class_name, '—') AS class_name
             FROM library_issues li
             JOIN library_books lb ON lb.id = li.book_id
             JOIN students s ON s.id = li.student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             WHERE li.status = 'Issued'
             ORDER BY li.due_date ASC LIMIT 60"
        )->fetchAll(PDO::FETCH_ASSOC);
        $lr_fine_collected = (float) $pdo->query("SELECT COALESCE(SUM(fine_amount), 0) FROM library_issues WHERE fine_paid = 1")->fetchColumn();
    } catch (Throwable $e) {}
    $lr_copies = 0; $lr_avail = 0; $lr_stock_val = 0.0; $lr_overdue = 0;
    foreach ($lr_books as $b) {
        $tc = (int) $b['total_copies']; $av = (int) $b['available_copies'];
        $lr_copies += $tc; $lr_avail += $av; $lr_stock_val += $tc * (float) $b['price'];
    }
    $lr_issued_cnt = max(0, $lr_copies - $lr_avail);
    foreach ($lr_issues as $is) {
        if ((string) $is['due_date'] < $today) { $lr_overdue++; }
    }
    $lr_code = mpk_verify_code('LIB', ($lr_inst['code'] ?: $lr_inst['name']) . date('Ym'));
    echo mpk_css('portrait');
?>
<div class="no-print d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <a href="index.php?page=library_reports" class="btn btn-secondary btn-sm fw-bold"><i class="fa-solid fa-arrow-left me-1"></i> Back to Library Reports</a>
    <button type="button" class="btn btn-success btn-sm fw-bold" onclick="window.print()"><i class="fa-solid fa-print me-1"></i> Print Library Report</button>
</div>
<div class="mpk-sheet">
    <?php echo mpk_header($lr_inst, 'LIBRARY REPORT', ['badge' => 'LIBRARY STOCK & ISSUES', 'qr_value' => $lr_code, 'qr_label' => $lr_inst['code'] ?: $lr_code, 'qr_caption' => '']); ?>
    <?php echo mpk_kpis([
        ['label' => 'Titles', 'value' => (string) count($lr_books)],
        ['label' => 'Copies', 'value' => (string) $lr_copies],
        ['label' => 'Available', 'value' => (string) $lr_avail, 'tone' => 'em'],
        ['label' => 'Issued', 'value' => (string) $lr_issued_cnt],
        ['label' => 'Overdue', 'value' => (string) $lr_overdue, 'tone' => 'danger'],
        ['label' => 'Fine Collected', 'value' => '৳' . number_format($lr_fine_collected, 0)],
    ]); ?>
    <div class="mpk-sec-title">Book Stock</div>
    <table class="mpk-table">
        <thead><tr><th>BOOK</th><th>AUTHOR</th><th>CATEGORY</th><th class="tc">SHELF</th><th class="tc">COPIES</th><th class="tc">AVAILABLE</th><th class="tc">ISSUED</th><th class="tr">PRICE</th><th class="tr">STOCK VALUE</th></tr></thead>
        <tbody>
            <?php if ($lr_books): foreach ($lr_books as $idx => $b):
                $tc = (int) $b['total_copies']; $av = (int) $b['available_copies']; $iss = max(0, $tc - $av);
                $pr = (float) $b['price']; $sv = $tc * $pr;
            ?>
            <tr<?php echo ($idx % 2 === 1) ? ' class="mpk-row-soft"' : ''; ?>>
                <td><strong><?php echo mpk_e($b['title']); ?></strong></td>
                <td><?php echo mpk_e($b['author']); ?></td>
                <td><?php echo mpk_e($b['category_name']); ?></td>
                <td class="tc"><?php echo mpk_e($b['shelf_no']); ?></td>
                <td class="tc"><?php echo $tc; ?></td>
                <td class="tc"><?php echo $av; ?></td>
                <td class="tc"><?php echo $iss; ?></td>
                <td class="tr">৳<?php echo number_format($pr, 0); ?></td>
                <td class="tr"><strong>৳<?php echo number_format($sv, 0); ?></strong></td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="9" class="tc">No books found in catalog.</td></tr>
            <?php endif; ?>
            <tr class="mpk-row-total"><td colspan="8">Total Stock Value</td><td class="tr">৳<?php echo number_format($lr_stock_val, 0); ?></td></tr>
        </tbody>
    </table>

    <div class="mpk-sec-title">Currently Issued / Overdue</div>
    <table class="mpk-table">
        <thead><tr><th>BOOK</th><th>MEMBER</th><th>CLASS</th><th class="tc">ROLL</th><th class="tc">ISSUED ON</th><th class="tc">DUE DATE</th><th class="tc">STATUS</th></tr></thead>
        <tbody>
            <?php if ($lr_issues): foreach ($lr_issues as $is):
                $is_od = ((string) $is['due_date'] < $today);
            ?>
            <tr<?php echo $is_od ? ' class="mpk-row-alert"' : ''; ?>>
                <td><strong><?php echo mpk_e($is['title']); ?></strong></td>
                <td><?php echo mpk_e($is['name_en']); ?> (<?php echo mpk_e($is['stu_code']); ?>)</td>
                <td><?php echo mpk_e($is['class_name']); ?></td>
                <td class="tc"><?php echo mpk_e($is['roll_no'] ?: '—'); ?></td>
                <td class="tc"><?php echo mpk_e(date('j M Y', strtotime($is['issue_date']))); ?></td>
                <td class="tc"><?php echo mpk_e(date('j M Y', strtotime($is['due_date']))); ?></td>
                <td class="tc"><?php echo $is_od ? '<span class="mpk-pill-red">Overdue</span>' : '<span class="mpk-pill-amber">Issued</span>'; ?></td>
            </tr>
            <?php endforeach; else: ?>
            <tr><td colspan="7" class="tc">No active book issues.</td></tr>
            <?php endif; ?>
        </tbody>
    </table>
    <?php echo mpk_signatures([['label' => 'Prepared By'], ['label' => "Principal's Signature", 'img' => $lr_inst['principal_sig'] ?? '']]); ?>
    <?php echo mpk_footer('table_print', true, 'Library Report'); ?>
</div>
<?php echo mpk_qr_script(); ?>
<?php else: ?>
<?php echo tprint_page_css('portrait', 11); ?>

<ul class="nav nav-tabs mb-3 no-print">
    <li class="nav-item"><a class="nav-link <?php echo $tab === 'overdue' ? 'active' : ''; ?>" href="index.php?page=library_reports&tab=overdue">Overdue Books</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $tab === 'history' ? 'active' : ''; ?>" href="index.php?page=library_reports&tab=history">Return History</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $tab === 'fine' ? 'active' : ''; ?>" href="index.php?page=library_reports&tab=fine">Fine Collection</a></li>
    <li class="nav-item"><a class="nav-link <?php echo $tab === 'popular' ? 'active' : ''; ?>" href="index.php?page=library_reports&tab=popular">Most Popular Books</a></li>
    <li class="nav-item ms-auto"><a class="btn btn-success btn-sm fw-bold" href="index.php?page=library_reports&print_report=1"><i class="fa-solid fa-file-invoice me-1"></i> Modern Emerald Report</a></li>
</ul>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, $lr_title, $lr_sub); ?>
    <?php echo tprint_controls(['orient' => 'portrait']); ?>

<?php if ($tab === 'overdue'): ?>
    <?php
    $lr_where = ["li.status = 'Issued'", "li.due_date < '$today'"]; $lr_params = [];
    branch_apply_filter($lr_where, $lr_params, 'students.branch_id');
    $stmt = $pdo->prepare("SELECT li.*, lb.title, lb.book_code, students.student_id AS stu_code, students.name_en,
                                 academic_classes.class_name, academic_sections.section_name,
                                 DATEDIFF('$today', li.due_date) AS days_late
                          FROM library_issues li
                          JOIN library_books lb ON lb.id = li.book_id
                          JOIN students ON students.id = li.student_id
                          LEFT JOIN academic_classes ON academic_classes.id = students.class_id
                          LEFT JOIN academic_sections ON academic_sections.id = students.section_id
                          WHERE " . implode(' AND ', $lr_where) . "
                          ORDER BY days_late DESC");
    $stmt->execute($lr_params);
    $rows = $stmt->fetchAll();
    $settings = $pdo->query("SELECT * FROM library_settings WHERE id=1")->fetch();
    $fine_per_day = $settings ? (float) $settings['fine_per_day'] : 5;
    ?>
    <h5 class="fw-normal mb-3">মেয়াদ উত্তীর্ণ বইসমূহ (<?php echo count($rows); ?>)</h5>
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>Student</th><th>Class</th><th>Book</th><th>Due Date</th><th>Days Late</th><th>Est. Fine</th></tr></thead>
            <tbody>
                <?php if ($rows): foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo lv($r['name_en']); ?> <span class="text-muted small">(<?php echo lv($r['stu_code']); ?>)</span></td>
                        <td><?php echo lv($r['class_name']); ?> <?php echo $r['section_name'] ? '/ ' . lv($r['section_name']) : ''; ?></td>
                        <td><?php echo lv($r['title']); ?> <span class="text-muted small">(<?php echo lv($r['book_code']); ?>)</span></td>
                        <td><?php echo lv($r['due_date']); ?></td>
                        <td><span class="badge bg-danger"><?php echo (int) $r['days_late']; ?> দিন</span></td>
                        <td class="fw-bold">৳<?php echo number_format((int) $r['days_late'] * $fine_per_day, 2); ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">কোনো Overdue বই নেই — চমৎকার!</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'history'): ?>
    <?php
    $from = $_GET['from'] ?? date('Y-m-01');
    $to   = $_GET['to'] ?? date('Y-m-d');
    $lrh_where = ["li.status = 'Returned'", 'li.return_date BETWEEN ? AND ?']; $lrh_params = [$from, $to];
    branch_apply_filter($lrh_where, $lrh_params, 'students.branch_id');
    $stmt = $pdo->prepare("SELECT li.*, lb.title, lb.book_code, students.student_id AS stu_code, students.name_en
                            FROM library_issues li
                            JOIN library_books lb ON lb.id = li.book_id
                            JOIN students ON students.id = li.student_id
                            WHERE " . implode(' AND ', $lrh_where) . "
                            ORDER BY li.return_date DESC");
    $stmt->execute($lrh_params);
    $rows = $stmt->fetchAll();
    ?>
    <form method="GET" action="index.php" class="row g-2 mb-3 no-print">
        <input type="hidden" name="page" value="library_reports"><input type="hidden" name="tab" value="history">
        <div class="col-md-3"><label class="form-label small">From</label><input type="date" name="from" class="form-control" value="<?php echo lv($from); ?>"></div>
        <div class="col-md-3"><label class="form-label small">To</label><input type="date" name="to" class="form-control" value="<?php echo lv($to); ?>"></div>
        <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-primary w-100">Filter</button></div>
    </form>
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>Student</th><th>Book</th><th>Issue Date</th><th>Return Date</th><th>Fine</th><th>Fine Paid</th></tr></thead>
            <tbody>
                <?php if ($rows): foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo lv($r['name_en']); ?> <span class="text-muted small">(<?php echo lv($r['stu_code']); ?>)</span></td>
                        <td><?php echo lv($r['title']); ?> <span class="text-muted small">(<?php echo lv($r['book_code']); ?>)</span></td>
                        <td><?php echo lv($r['issue_date']); ?></td>
                        <td><?php echo lv($r['return_date']); ?></td>
                        <td><?php echo (float) $r['fine_amount'] > 0 ? '৳' . number_format((float) $r['fine_amount'], 2) : '-'; ?></td>
                        <td><?php echo (float) $r['fine_amount'] == 0 ? '<span class="text-muted">N/A</span>' : ($r['fine_paid'] ? '<span class="badge bg-success">Paid</span>' : '<span class="badge bg-danger">Due</span>'); ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="6" class="text-center text-muted py-3">এই সময়সীমায় কোনো রিটার্ন রেকর্ড নেই</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'fine'): ?>
    <?php
    $lt_where = ['li.fine_amount > 0']; $lt_params = [];
    branch_apply_filter($lt_where, $lt_params, 'students.branch_id');
    $lt = $pdo->prepare("SELECT COALESCE(SUM(CASE WHEN li.fine_paid = 1 THEN li.fine_amount END),0) AS collected,
                                COALESCE(SUM(CASE WHEN li.fine_paid = 0 THEN li.fine_amount END),0) AS due
                         FROM library_issues li JOIN students ON students.id = li.student_id
                         WHERE " . implode(' AND ', $lt_where));
    $lt->execute($lt_params);
    $lt_row = $lt->fetch();
    $total_collected = (float) $lt_row['collected'];
    $total_due       = (float) $lt_row['due'];
    ?>
    <div class="row mb-4">
        <div class="col-md-6">
            <div class="top-stat-box" style="background:#10b981;">
                <div><h3>৳<?php echo number_format($total_collected, 2); ?></h3><p>মোট আদায়কৃত জরিমানা</p></div>
                <div class="top-stat-icon"><i class="fa-solid fa-sack-dollar"></i></div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="top-stat-box" style="background:#dc2626;">
                <div><h3>৳<?php echo number_format($total_due, 2); ?></h3><p>বাকি থাকা জরিমানা</p></div>
                <div class="top-stat-icon"><i class="fa-solid fa-hourglass-half"></i></div>
            </div>
        </div>
    </div>
    <?php
    $lf_where = ['li.fine_amount > 0']; $lf_params = [];
    branch_apply_filter($lf_where, $lf_params, 'students.branch_id');
    $stmt = $pdo->prepare("SELECT li.*, lb.title, students.student_id AS stu_code, students.name_en
                          FROM library_issues li JOIN library_books lb ON lb.id=li.book_id JOIN students ON students.id=li.student_id
                          WHERE " . implode(' AND ', $lf_where) . " ORDER BY li.return_date DESC LIMIT 50");
    $stmt->execute($lf_params);
    $rows = $stmt->fetchAll();
    ?>
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>Student</th><th>Book</th><th>Return Date</th><th>Fine</th><th>Status</th></tr></thead>
            <tbody>
                <?php if ($rows): foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo lv($r['name_en']); ?> (<?php echo lv($r['stu_code']); ?>)</td>
                        <td><?php echo lv($r['title']); ?></td>
                        <td><?php echo lv($r['return_date']); ?></td>
                        <td>৳<?php echo number_format((float) $r['fine_amount'], 2); ?></td>
                        <td><?php echo $r['fine_paid'] ? '<span class="badge bg-success">Paid</span>' : '<span class="badge bg-danger">Due</span>'; ?></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="5" class="text-center text-muted py-3">কোনো জরিমানার রেকর্ড নেই</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'popular'): ?>
    <?php
    $lp_where = ['1=1']; $lp_params = [];
    branch_apply_filter($lp_where, $lp_params, 'students.branch_id');
    $stmt = $pdo->prepare("SELECT lb.title, lb.book_code, lb.author, COUNT(li.id) AS issue_count
                          FROM library_issues li JOIN library_books lb ON lb.id = li.book_id
                          JOIN students ON students.id = li.student_id
                          WHERE " . implode(' AND ', $lp_where) . "
                          GROUP BY li.book_id ORDER BY issue_count DESC LIMIT 20");
    $stmt->execute($lp_params);
    $rows = $stmt->fetchAll();
    ?>
    <h5 class="fw-normal mb-3">সবচেয়ে বেশি পঠিত বই (Top 20)</h5>
    <div class="table-responsive">
        <table class="table table-bordered align-middle">
            <thead class="table-light"><tr><th>Srl.</th><th>Book</th><th>Author</th><th>Times Issued</th></tr></thead>
            <tbody>
                <?php if ($rows): $srl = 1; foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo $srl++; ?></td>
                        <td><?php echo lv($r['title']); ?> <span class="text-muted small">(<?php echo lv($r['book_code']); ?>)</span></td>
                        <td><?php echo lv($r['author']); ?></td>
                        <td><span class="badge bg-primary"><?php echo (int) $r['issue_count']; ?></span></td>
                    </tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="4" class="text-center text-muted py-3">এখনো কোনো বই ইস্যু হয়নি</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

</div>
<?php endif; ?>
