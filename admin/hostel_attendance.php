<?php
// admin/hostel_attendance.php - Hostel Management > Night Roll Call
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hat_msg = $_SESSION['hat_msg'] ?? '';
$hat_err = $_SESSION['hat_err'] ?? '';
unset($_SESSION['hat_msg'], $_SESSION['hat_err']);

$canAdd = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_attendance', 'add');
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

$wB = []; $pB = [];
branch_apply_filter($wB, $pB, 'branch_id');
$stB = $pdo->prepare("SELECT id, name FROM hostel_buildings" . ($wB ? ' WHERE ' . implode(' AND ', $wB) : '') . " ORDER BY name ASC");
$stB->execute($pB);
$buildings = $stB->fetchAll(PDO::FETCH_ASSOC);

$fBuildingId = (int) ($_GET['building_id'] ?? ($buildings[0]['id'] ?? 0));
$fDate       = trim((string) ($_GET['date'] ?? date('Y-m-d')));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDate)) { $fDate = date('Y-m-d'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_rollcall'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hat_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
    } elseif (!$canAdd) {
        $_SESSION['hat_err'] = 'নৈশ হাজিরা সংরক্ষণের অনুমতি নেই।';
    } else {
        $bId   = (int) ($_POST['building_id'] ?? 0);
        $aDate = trim((string) ($_POST['attendance_date'] ?? date('Y-m-d')));
        $statuses = $_POST['att_status'] ?? [];
        $remarks  = $_POST['att_remarks'] ?? [];
        $actor    = (string) ($_SESSION['admin_user'] ?? 'Admin');
        $bldg     = hostel_scoped_row($pdo, 'hostel_buildings', $bId);
        if (!$bldg || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $aDate)) {
            $_SESSION['hat_err'] = 'সঠিক ভবন ও তারিখ নির্বাচন করুন।';
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO hostel_attendance (branch_id, attendance_date, building_id, student_id, status, remarks, marked_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE building_id=VALUES(building_id), status=VALUES(status), remarks=VALUES(remarks), marked_by=VALUES(marked_by)"
            );
            $bid = $bldg['branch_id'] ?? branch_id_for_insert();
            $cnt = 0;
            foreach ($statuses as $stuId => $stVal) {
                $sid = (int) $stuId;
                if ($sid <= 0 || !in_array($stVal, ['Present', 'On Gate Pass', 'Absent', 'Sick'], true)) continue;
                $rm = trim((string) ($remarks[$stuId] ?? ''));
                $ins->execute([$bid, $aDate, $bId, $sid, $stVal, ($rm !== '' ? mb_substr($rm, 0, 150) : null), $actor]);
                $cnt++;
            }
            $_SESSION['hat_msg'] = "{$cnt} জন আবাসিক শিক্ষার্থীর নৈশ হাজিরা ({$aDate}) সংরক্ষণ করা হয়েছে।";
        }
    }
    header('Location: index.php?page=hostel_attendance&building_id=' . (int) ($_POST['building_id'] ?? $fBuildingId) . '&date=' . urlencode((string) ($_POST['attendance_date'] ?? $fDate)));
    exit();
}

// Active boarders in selected building + existing attendance + checked-out gate passes
$boarders = [];
if ($fBuildingId > 0) {
    $wBo = ["a.status = 'Active'", "a.building_id = ?"]; $pBo = [$fBuildingId];
    branch_apply_filter($wBo, $pBo, 'a.branch_id');
    $stBo = $pdo->prepare(
        "SELECT a.student_id, s.student_id AS student_code, s.name_en, s.roll_no, ac.class_name,
                r.room_no, bd.bed_label,
                ha.status AS marked_status, ha.remarks AS marked_remarks,
                (SELECT gp.pass_no FROM hostel_gate_passes gp WHERE gp.student_id = a.student_id AND gp.status = 'Checked Out' LIMIT 1) AS active_pass_no
         FROM hostel_allocations a
         INNER JOIN students s ON s.id = a.student_id
         LEFT JOIN academic_classes ac ON ac.id = s.class_id
         LEFT JOIN hostel_rooms r ON r.id = a.room_id
         LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
         LEFT JOIN hostel_attendance ha ON ha.student_id = a.student_id AND ha.attendance_date = ?
         WHERE " . implode(' AND ', $wBo) . "
         ORDER BY r.room_no ASC, bd.bed_label ASC"
    );
    $stBo->execute(array_merge([$fDate], $pBo));
    $boarders = $stBo->fetchAll(PDO::FETCH_ASSOC);
}
?>
<?php echo tprint_page_css('portrait', 10); ?>

<?php hostel_render_top_nav('hostel_attendance', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hat_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hat_msg); ?></div><?php endif; ?>
    <?php if ($hat_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hat_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-moon text-success me-2"></i>Night Roll Call &amp; Curfew Attendance</h5>
            <p class="text-muted mb-0" style="font-size:13px;">রুমভিত্তিক রাতের হাজিরা নিন। গেট পাস নিয়ে বাইরে থাকা শিক্ষার্থীরা স্বয়ংক্রিয়ভাবে 'On Gate Pass' চিহ্নিত হবে।</p>
        </div>
    </div>

    <form method="GET" action="index.php" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="hostel_attendance">
        <div class="col-md-4">
            <label class="form-label small fw-bold mb-1">Hostel Building</label>
            <select name="building_id" class="form-select form-select-sm">
                <?php if ($buildings): foreach ($buildings as $b): ?>
                    <option value="<?php echo (int) $b['id']; ?>" <?php echo $fBuildingId === (int) $b['id'] ? 'selected' : ''; ?>><?php echo hostel_e($b['name']); ?></option>
                <?php endforeach; else: ?><option value="0">No Buildings</option><?php endif; ?>
            </select>
        </div>
        <div class="col-md-3"><label class="form-label small fw-bold mb-1">Roll Call Date</label><input type="date" name="date" class="form-control form-control-sm" value="<?php echo hostel_e($fDate); ?>"></div>
        <div class="col-md-2"><button type="submit" class="btn btn-sm btn-success fw-semibold w-100"><i class="fa-solid fa-magnifying-glass me-1"></i> Load Boarders</button></div>
    </form>
</div>

<div class="card-custom">
    <?php echo tprint_header_html($pdo, 'Hostel Night Roll Call Sheet', 'Date: ' . $fDate . ' | Boarders: ' . count($boarders)); ?>
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <button type="button" id="hatMarkAllBtn" class="btn btn-sm btn-outline-success fw-semibold"><i class="fa-solid fa-check-double me-1"></i> Mark Present (All In-Campus)</button>
        <?php echo tprint_controls(['orient' => 'portrait', 'wrap' => false]); ?>
    </div>

    <form method="POST" action="index.php?page=hostel_attendance">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="building_id" value="<?php echo $fBuildingId; ?>">
        <input type="hidden" name="attendance_date" value="<?php echo hostel_e($fDate); ?>">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-3" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Room / Bed</th><th>Student</th><th>Status</th><th>Remarks</th></tr></thead>
                <tbody>
                    <?php if ($boarders): foreach ($boarders as $bo):
                        $defStatus = $bo['marked_status'] ?: ($bo['active_pass_no'] ? 'On Gate Pass' : 'Present');
                    ?>
                        <tr>
                            <td class="fw-semibold text-nowrap">Room <?php echo hostel_e($bo['room_no']); ?> &bull; <?php echo hostel_e($bo['bed_label']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo hostel_e($bo['name_en']); ?></div>
                                <div class="small text-muted">
                                    <?php echo hostel_e($bo['student_code'] . ($bo['class_name'] ? ' · ' . $bo['class_name'] : '')); ?>
                                    <?php if ($bo['active_pass_no']): ?><span class="badge bg-info text-dark ms-1">Gate Pass: <?php echo hostel_e($bo['active_pass_no']); ?></span><?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <select name="att_status[<?php echo (int) $bo['student_id']; ?>]" class="form-select form-select-sm hat-status-sel" data-has-pass="<?php echo $bo['active_pass_no'] ? '1' : '0'; ?>">
                                    <?php foreach (['Present', 'On Gate Pass', 'Absent', 'Sick'] as $st): ?>
                                        <option value="<?php echo hostel_e($st); ?>" <?php echo $defStatus === $st ? 'selected' : ''; ?>><?php echo hostel_e($st); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td><input type="text" name="att_remarks[<?php echo (int) $bo['student_id']; ?>]" class="form-control form-control-sm" value="<?php echo hostel_e($bo['marked_remarks'] ?? ''); ?>" placeholder="Note..."></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">এই ভবনে কোনো Active আবাসিক শিক্ষার্থী পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php if ($canAdd && $boarders): ?>
            <button type="submit" name="save_rollcall" class="btn btn-success fw-bold px-4 no-print"><i class="fa-solid fa-floppy-disk me-1"></i> Save Night Roll Call</button>
        <?php endif; ?>
    </form>
    <?php echo hostel_print_signature_bar(); ?>
</div>

<script>
(function(){
    var btn = document.getElementById('hatMarkAllBtn');
    if (btn) {
        btn.addEventListener('click', function(){
            document.querySelectorAll('.hat-status-sel').forEach(function(sel){
                sel.value = (sel.getAttribute('data-has-pass') === '1') ? 'On Gate Pass' : 'Present';
            });
        });
    }
})();
</script>
