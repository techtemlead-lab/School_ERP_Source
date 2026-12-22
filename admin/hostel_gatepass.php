<?php
// admin/hostel_gatepass.php - Hostel Management > Gate Pass, Guard Desk & Visitor Log
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hg_msg = $_SESSION['hg_msg'] ?? '';
$hg_err = $_SESSION['hg_err'] ?? '';
unset($_SESSION['hg_msg'], $_SESSION['hg_err']);

$canAdd  = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_gatepass', 'add');
$canEdit = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_gatepass', 'edit');

$tab = (string) ($_GET['tab'] ?? 'gatepass');
if (!in_array($tab, ['gatepass', 'visitors', 'complaints'], true)) { $tab = 'gatepass'; }
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hg_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=hostel_gatepass&tab=' . urlencode($tab));
        exit();
    }

    if (isset($_POST['issue_gatepass'])) {
        if (!$canAdd) {
            $_SESSION['hg_err'] = 'গেট পাস ইস্যু করার অনুমতি নেই।';
        } else {
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $passType  = (string) ($_POST['pass_type'] ?? 'Home Visit');
            $outDt     = str_replace('T', ' ', trim((string) ($_POST['out_datetime'] ?? date('Y-m-d H:i'))));
            $retDt     = str_replace('T', ' ', trim((string) ($_POST['expected_return'] ?? date('Y-m-d 18:00'))));
            $escName   = trim((string) ($_POST['escort_name'] ?? ''));
            $escRel    = trim((string) ($_POST['escort_relation'] ?? ''));
            $escPhone  = trim((string) ($_POST['escort_phone'] ?? ''));
            $reason    = trim((string) ($_POST['reason'] ?? ''));
            $autoApp   = !empty($_POST['auto_approve']);

            if (!in_array($passType, hostel_pass_types(), true)) { $passType = 'Home Visit'; }
            if ($studentId <= 0) {
                $_SESSION['hg_err'] = 'সঠিক শিক্ষার্থী নির্বাচন করুন।';
            } else {
                $stAl = $pdo->prepare("SELECT id, branch_id FROM hostel_allocations WHERE student_id = ? AND status = 'Active' LIMIT 1");
                $stAl->execute([$studentId]);
                $al = $stAl->fetch(PDO::FETCH_ASSOC);
                $passNo = hostel_generate_pass_no($pdo);
                $bid = $al ? $al['branch_id'] : branch_id_for_insert();
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                $initStatus = $autoApp ? 'Approved' : 'Pending';
                $pdo->prepare(
                    "INSERT INTO hostel_gate_passes
                     (branch_id, pass_no, student_id, allocation_id, pass_type, out_datetime, expected_return, escort_name, escort_relation, escort_phone, reason, status, requested_by, approved_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([
                    $bid, $passNo, $studentId, ($al ? (int) $al['id'] : null), $passType, $outDt, $retDt,
                    ($escName ?: null), ($escRel ?: null), ($escPhone ?: null), ($reason ?: null),
                    $initStatus, $actor, ($autoApp ? $actor : null)
                ]);
                $_SESSION['hg_msg'] = "গেট পাস ({$passNo}) তৈরি হয়েছে।";
            }
        }
        header('Location: index.php?page=hostel_gatepass&tab=gatepass');
        exit();
    } elseif (isset($_POST['gatepass_action'])) {
        $gpId = (int) ($_POST['id'] ?? 0);
        $act  = (string) ($_POST['gatepass_action'] ?? '');
        $gp   = hostel_scoped_row($pdo, 'hostel_gate_passes', $gpId);
        if (!$gp || !$canEdit) {
            $_SESSION['hg_err'] = 'গেট পাস আপডেট করার অনুমতি নেই বা রেকর্ড পাওয়া যায়নি।';
        } else {
            $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
            if ($act === 'approve') {
                $pdo->prepare("UPDATE hostel_gate_passes SET status='Approved', approved_by=? WHERE id=?")->execute([$actor, $gpId]);
                $_SESSION['hg_msg'] = "{$gp['pass_no']} অনুমোদন (Approved) করা হয়েছে।";
            } elseif ($act === 'reject') {
                $pdo->prepare("UPDATE hostel_gate_passes SET status='Rejected', approved_by=? WHERE id=?")->execute([$actor, $gpId]);
                $_SESSION['hg_msg'] = "{$gp['pass_no']} বাতিল (Rejected) করা হয়েছে।";
            } elseif ($act === 'checkout') {
                $pdo->prepare("UPDATE hostel_gate_passes SET status='Checked Out', actual_out_at=NOW() WHERE id=?")->execute([$gpId]);
                $_SESSION['hg_msg'] = "{$gp['pass_no']} গেট দিয়ে বের হয়েছে (Checked Out)।";
            } elseif ($act === 'return') {
                $pdo->prepare("UPDATE hostel_gate_passes SET status='Returned', actual_return_at=NOW() WHERE id=?")->execute([$gpId]);
                $_SESSION['hg_msg'] = "{$gp['pass_no']} হোস্টেলে ফিরে এসেছে (Returned)।";
            }
        }
        header('Location: index.php?page=hostel_gatepass&tab=gatepass');
        exit();
    } elseif (isset($_POST['log_visitor'])) {
        if (!$canAdd) {
            $_SESSION['hg_err'] = 'ভিজিটর এন্ট্রি করার অনুমতি নেই।';
        } else {
            $studentId = (int) ($_POST['student_id'] ?? 0);
            $vName     = trim((string) ($_POST['visitor_name'] ?? ''));
            $rel       = trim((string) ($_POST['relation'] ?? ''));
            $phone     = trim((string) ($_POST['phone'] ?? ''));
            $idProof   = trim((string) ($_POST['id_proof_no'] ?? ''));
            $purpose   = trim((string) ($_POST['purpose'] ?? ''));
            if ($studentId <= 0 || $vName === '') {
                $_SESSION['hg_err'] = 'শিক্ষার্থী এবং ভিজিটরের নাম আবশ্যক।';
            } else {
                $bid = branch_id_for_insert();
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                $pdo->prepare(
                    "INSERT INTO hostel_visitors (branch_id, student_id, visitor_name, relation, phone, id_proof_no, purpose, check_in_at, logged_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), ?)"
                )->execute([$bid, $studentId, mb_substr($vName, 0, 120), ($rel ?: null), ($phone ?: null), ($idProof ?: null), ($purpose ?: null), $actor]);
                $_SESSION['hg_msg'] = "ভিজিটর ({$vName}) চেক-ইন সম্পন্ন হয়েছে।";
            }
        }
        header('Location: index.php?page=hostel_gatepass&tab=visitors');
        exit();
    } elseif (isset($_POST['checkout_visitor'])) {
        $vid = (int) ($_POST['id'] ?? 0);
        $v = hostel_scoped_row($pdo, 'hostel_visitors', $vid);
        if ($v && $canEdit) {
            $pdo->prepare("UPDATE hostel_visitors SET check_out_at = NOW() WHERE id = ?")->execute([$vid]);
            $_SESSION['hg_msg'] = "ভিজিটর {$v['visitor_name']} চেক-আউট করা হয়েছে।";
        }
        header('Location: index.php?page=hostel_gatepass&tab=visitors');
        exit();
    } elseif (isset($_POST['save_complaint'])) {
        if (!$canAdd) {
            $_SESSION['hg_err'] = 'অভিযোগ / মেইনটেন্যান্স টিকেট তৈরি করার অনুমতি নেই।';
        } else {
            $studentId = (int) ($_POST['student_id'] ?? 0) ?: null;
            $cat       = trim((string) ($_POST['category'] ?? 'Electrical'));
            $priority  = trim((string) ($_POST['priority'] ?? 'Normal'));
            $subject   = trim((string) ($_POST['subject'] ?? ''));
            $desc      = trim((string) ($_POST['description'] ?? ''));
            $assigned  = trim((string) ($_POST['assigned_to'] ?? ''));
            if (!in_array($priority, hostel_complaint_priorities(), true)) { $priority = 'Normal'; }
            if ($subject === '') {
                $_SESSION['hg_err'] = 'সমস্যার শিরোনাম (Subject) অবশ্যই লিখতে হবে।';
            } else {
                $allocRow = null;
                if ($studentId) {
                    $stAlC = $pdo->prepare("SELECT id, branch_id, building_id, room_id FROM hostel_allocations WHERE student_id = ? AND status = 'Active' LIMIT 1");
                    $stAlC->execute([$studentId]);
                    $allocRow = $stAlC->fetch(PDO::FETCH_ASSOC) ?: null;
                }
                $ticketNo = hostel_generate_ticket_no($pdo);
                $bid = $allocRow ? $allocRow['branch_id'] : branch_id_for_insert();
                $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');
                $pdo->prepare(
                    "INSERT INTO hostel_complaints
                     (branch_id, ticket_no, student_id, allocation_id, building_id, room_id, category, priority, subject, description, status, assigned_to, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?, ?)"
                )->execute([
                    $bid,
                    $ticketNo,
                    $studentId,
                    $allocRow ? (int) $allocRow['id'] : null,
                    $allocRow ? (int) $allocRow['building_id'] : null,
                    $allocRow ? (int) $allocRow['room_id'] : null,
                    mb_substr($cat, 0, 60),
                    $priority,
                    mb_substr($subject, 0, 160),
                    $desc !== '' ? $desc : null,
                    $assigned !== '' ? mb_substr($assigned, 0, 120) : null,
                    $actor,
                ]);
                $_SESSION['hg_msg'] = "মেইনটেন্যান্স টিকেট ({$ticketNo}) তৈরি করা হয়েছে।";
            }
        }
        header('Location: index.php?page=hostel_gatepass&tab=complaints');
        exit();
    } elseif (isset($_POST['update_complaint'])) {
        $cid = (int) ($_POST['id'] ?? 0);
        $cmp = hostel_scoped_row($pdo, 'hostel_complaints', $cid);
        if (!$cmp || !$canEdit) {
            $_SESSION['hg_err'] = 'টিকেট আপডেট করার অনুমতি নেই বা রেকর্ড পাওয়া যায়নি।';
        } else {
            $nextSt   = trim((string) ($_POST['status'] ?? 'In Progress'));
            $assigned = trim((string) ($_POST['assigned_to'] ?? ''));
            $resNote  = trim((string) ($_POST['resolution_note'] ?? ''));
            if (!in_array($nextSt, ['Open', 'In Progress', 'Resolved', 'Closed'], true)) { $nextSt = 'Open'; }
            $resAt = in_array($nextSt, ['Resolved', 'Closed'], true) ? date('Y-m-d H:i:s') : null;
            $pdo->prepare(
                "UPDATE hostel_complaints SET status = ?, assigned_to = ?, resolution_note = ?, resolved_at = ? WHERE id = ?"
            )->execute([
                $nextSt,
                $assigned !== '' ? mb_substr($assigned, 0, 120) : $cmp['assigned_to'],
                $resNote !== '' ? mb_substr($resNote, 0, 255) : $cmp['resolution_note'],
                $resAt,
                $cid,
            ]);
            $_SESSION['hg_msg'] = "{$cmp['ticket_no']} স্ট্যাটাস '{$nextSt}' করা হয়েছে।";
        }
        header('Location: index.php?page=hostel_gatepass&tab=complaints');
        exit();
    }
}

// Printable Gate Pass Slip
$printPassId = (int) ($_GET['print_pass'] ?? 0);
if ($printPassId > 0) {
    $gpRow = hostel_scoped_row($pdo, 'hostel_gate_passes', $printPassId);
    if ($gpRow) {
        $stP = $pdo->prepare(
            "SELECT gp.*, s.name_en, s.student_id AS stu_code, s.roll_no, ac.class_name,
                    b.name AS building_name, r.room_no, bd.bed_label
             FROM hostel_gate_passes gp
             LEFT JOIN students s ON s.id = gp.student_id
             LEFT JOIN academic_classes ac ON ac.id = s.class_id
             LEFT JOIN hostel_allocations a ON a.id = gp.allocation_id
             LEFT JOIN hostel_buildings b ON b.id = a.building_id
             LEFT JOIN hostel_rooms r ON r.id = a.room_id
             LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
             WHERE gp.id = ?"
        );
        $stP->execute([$printPassId]);
        $p = $stP->fetch(PDO::FETCH_ASSOC);
        if ($p) {
            echo tprint_page_css('portrait', 12);
            hostel_render_top_nav('hostel_gatepass', $branchDisplay);
            ?>
            <div class="card-custom" style="max-width:680px;margin:0 auto;">
                <?php echo tprint_header_html($pdo, 'Hostel Gate Pass / Outpass', 'Pass No: ' . $p['pass_no'] . ' | Status: ' . $p['status']); ?>
                <div class="d-flex justify-content-end gap-2 mb-3 no-print">
                    <a href="index.php?page=hostel_gatepass" class="btn btn-sm btn-outline-secondary">Back</a>
                    <button type="button" onclick="window.print()" class="btn btn-sm btn-dark"><i class="fa-solid fa-print me-1"></i> Print Gate Pass</button>
                </div>
                <table class="table table-bordered table-sm mb-3" style="font-size:13px;">
                    <tr><th>Pass No</th><td><strong><?php echo hostel_e($p['pass_no']); ?></strong></td><th>Pass Type</th><td><?php echo hostel_e($p['pass_type']); ?></td></tr>
                    <tr><th>Student</th><td><strong><?php echo hostel_e($p['name_en']); ?></strong></td><th>ID / Class</th><td><?php echo hostel_e($p['stu_code'] . ($p['class_name'] ? ' · ' . $p['class_name'] : '')); ?></td></tr>
                    <tr><th>Hostel Seat</th><td colspan="3"><?php echo hostel_e(($p['building_name'] ?: '-') . ($p['room_no'] ? ' · Room ' . $p['room_no'] . ' · ' . $p['bed_label'] : '')); ?></td></tr>
                    <tr><th>Out Date/Time</th><td><?php echo hostel_e($p['out_datetime']); ?></td><th>Expected Return</th><td><?php echo hostel_e($p['expected_return']); ?></td></tr>
                    <tr><th>Escort / Guardian</th><td><?php echo hostel_e(($p['escort_name'] ?: '-') . ($p['escort_relation'] ? ' (' . $p['escort_relation'] . ')' : '')); ?></td><th>Phone</th><td><?php echo hostel_e($p['escort_phone'] ?: '-'); ?></td></tr>
                    <tr><th>Reason</th><td colspan="3"><?php echo hostel_e($p['reason'] ?: '-'); ?></td></tr>
                    <tr><th>Approved By</th><td><?php echo hostel_e($p['approved_by'] ?: 'Pending'); ?></td><th>Actual Out / In</th><td><?php echo hostel_e(($p['actual_out_at'] ?: '-') . ' / ' . ($p['actual_return_at'] ?: '-')); ?></td></tr>
                </table>
                <?php echo hostel_print_signature_bar(); ?>
            </div>
            <?php
            return;
        }
    }
}

// Active boarders dropdown
$wBd = ["a.status = 'Active'"]; $pBd = [];
branch_apply_filter($wBd, $pBd, 'a.branch_id');
$stBoarders = $pdo->prepare(
    "SELECT s.id, s.student_id, s.name_en, b.name AS building_name, r.room_no
     FROM hostel_allocations a
     INNER JOIN students s ON s.id = a.student_id
     LEFT JOIN hostel_buildings b ON b.id = a.building_id
     LEFT JOIN hostel_rooms r ON r.id = a.room_id
     WHERE " . implode(' AND ', $wBd) . " ORDER BY s.name_en ASC"
);
$stBoarders->execute($pBd);
$boarders = $stBoarders->fetchAll(PDO::FETCH_ASSOC);

// Gate Pass list
$wGp = []; $pGp = [];
branch_apply_filter($wGp, $pGp, 'gp.branch_id');
$stGps = $pdo->prepare(
    "SELECT gp.*, s.name_en AS student_name, s.student_id AS student_code, r.room_no, b.name AS building_name
     FROM hostel_gate_passes gp
     LEFT JOIN students s ON s.id = gp.student_id
     LEFT JOIN hostel_allocations a ON a.id = gp.allocation_id
     LEFT JOIN hostel_rooms r ON r.id = a.room_id
     LEFT JOIN hostel_buildings b ON b.id = a.building_id"
    . ($wGp ? ' WHERE ' . implode(' AND ', $wGp) : '')
    . " ORDER BY gp.id DESC LIMIT 60"
);
$stGps->execute($pGp);
$passes = $stGps->fetchAll(PDO::FETCH_ASSOC);

// Visitors list
$wVis = []; $pVis = [];
branch_apply_filter($wVis, $pVis, 'v.branch_id');
$stVis = $pdo->prepare(
    "SELECT v.*, s.name_en AS student_name, s.student_id AS student_code
     FROM hostel_visitors v
     LEFT JOIN students s ON s.id = v.student_id"
    . ($wVis ? ' WHERE ' . implode(' AND ', $wVis) : '')
    . " ORDER BY v.check_out_at IS NULL DESC, v.check_in_at DESC LIMIT 60"
);
$stVis->execute($pVis);
$visitors = $stVis->fetchAll(PDO::FETCH_ASSOC);

// Maintenance & Complaints Tickets
$fCmpStatus = trim((string) ($_GET['cmp_status'] ?? ''));
$wCmp = []; $pCmp = [];
branch_apply_filter($wCmp, $pCmp, 'c.branch_id');
if (in_array($fCmpStatus, ['Open', 'In Progress', 'Resolved', 'Closed'], true)) {
    $wCmp[] = 'c.status = ?';
    $pCmp[] = $fCmpStatus;
}
$stCmp = $pdo->prepare(
    "SELECT c.*, s.name_en AS student_name, s.student_id AS student_code, b.name AS building_name, r.room_no
     FROM hostel_complaints c
     LEFT JOIN students s ON s.id = c.student_id
     LEFT JOIN hostel_buildings b ON b.id = c.building_id
     LEFT JOIN hostel_rooms r ON r.id = c.room_id"
    . ($wCmp ? ' WHERE ' . implode(' AND ', $wCmp) : '')
    . " ORDER BY FIELD(c.status,'Open','In Progress','Resolved','Closed'), FIELD(c.priority,'Urgent','High','Normal','Low'), c.id DESC LIMIT 80"
);
$stCmp->execute($pCmp);
$complaints = $stCmp->fetchAll(PDO::FETCH_ASSOC);
$openCmpCnt = 0;
foreach ($complaints as $cm) { if (in_array($cm['status'], ['Open', 'In Progress'], true)) $openCmpCnt++; }
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_gatepass', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hg_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hg_msg); ?></div><?php endif; ?>
    <?php if ($hg_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hg_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-id-badge text-success me-2"></i>Gate Pass &amp; Visitor Security Desk</h5>
            <p class="text-muted mb-0" style="font-size:13px;">আবাসিক শিক্ষার্থীদের ডিজিটাল ছুটি/গেট পাস অনুমোদন, গার্ড চেক-আউট/ইন এবং অভিভাবক-ভিজিটর লগ।</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="index.php?page=hostel_gatepass&amp;tab=gatepass" class="hst-chip <?php echo $tab === 'gatepass' ? 'active' : ''; ?>"><i class="fa-solid fa-id-card-clip"></i> Gate Passes (<?php echo count($passes); ?>)</a>
            <a href="index.php?page=hostel_gatepass&amp;tab=visitors" class="hst-chip <?php echo $tab === 'visitors' ? 'active' : ''; ?>"><i class="fa-solid fa-user-check"></i> Visitor Log (<?php echo count($visitors); ?>)</a>
            <a href="index.php?page=hostel_gatepass&amp;tab=complaints" class="hst-chip <?php echo $tab === 'complaints' ? 'active' : ''; ?>"><i class="fa-solid fa-screwdriver-wrench"></i> Room Complaints &amp; Maintenance (<?php echo $openCmpCnt; ?> Open)</a>
        </div>
    </div>
</div>

<?php if ($tab === 'gatepass'): ?>
    <?php if ($canAdd): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> Issue Hostel Gate Pass</h6>
        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=gatepass" class="row g-2">
            <?php echo csrf_field(); ?>
            <div class="col-md-4">
                <label class="form-label small fw-bold mb-1">Hostel Student <span class="text-danger">*</span></label>
                <select name="student_id" class="form-select form-select-sm" required>
                    <option value="">-- Choose Resident Student --</option>
                    <?php foreach ($boarders as $bd): ?>
                        <option value="<?php echo (int) $bd['id']; ?>"><?php echo hostel_e($bd['student_id'] . ' — ' . $bd['name_en'] . ' (' . $bd['building_name'] . ' R-' . $bd['room_no'] . ')'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Pass Type</label>
                <select name="pass_type" class="form-select form-select-sm">
                    <?php foreach (hostel_pass_types() as $pt): ?><option value="<?php echo hostel_e($pt); ?>"><?php echo hostel_e($pt); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Out Date/Time</label><input type="datetime-local" name="out_datetime" class="form-control form-control-sm" value="<?php echo date('Y-m-d\TH:i'); ?>" required></div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Expected Return</label><input type="datetime-local" name="expected_return" class="form-control form-control-sm" value="<?php echo date('Y-m-d\T18:00', strtotime('+1 day')); ?>" required></div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Escort / Guardian Name</label><input type="text" name="escort_name" class="form-control form-control-sm" placeholder="কে নিয়ে যাচ্ছেন"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Relation</label><input type="text" name="escort_relation" class="form-control form-control-sm" placeholder="Father / Uncle"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Phone</label><input type="text" name="escort_phone" class="form-control form-control-sm" placeholder="017..."></div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Reason</label><input type="text" name="reason" class="form-control form-control-sm" placeholder="কারণ..."></div>
            <div class="col-md-2 d-flex flex-column justify-content-end gap-1">
                <label class="small"><input type="checkbox" name="auto_approve" value="1" checked> Auto-Approve</label>
                <button type="submit" name="issue_gatepass" class="btn btn-sm btn-success fw-bold w-100">Issue Pass</button>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card-custom">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Pass No</th><th>Student</th><th>Type</th><th>Out &rarr; Expected Return</th><th>Escort</th><th>Status</th><th class="text-center no-print" style="width:220px;">Guard / Warden Actions</th></tr></thead>
                <tbody>
                    <?php if ($passes): foreach ($passes as $gp): ?>
                        <tr>
                            <td class="fw-bold text-nowrap"><?php echo hostel_e($gp['pass_no']); ?></td>
                            <td>
                                <div class="fw-semibold"><?php echo hostel_e($gp['student_name'] ?: ('#' . $gp['student_id'])); ?></div>
                                <div class="small text-muted"><?php echo hostel_e(($gp['student_code'] ?: '') . ($gp['room_no'] ? ' · Room ' . $gp['room_no'] : '')); ?></div>
                            </td>
                            <td><?php echo hostel_e($gp['pass_type']); ?></td>
                            <td class="small text-nowrap">
                                <div>Out: <?php echo hostel_e(substr((string) $gp['out_datetime'], 0, 16)); ?></div>
                                <div>Due: <strong><?php echo hostel_e(substr((string) $gp['expected_return'], 0, 16)); ?></strong></div>
                            </td>
                            <td class="small"><?php echo hostel_e(($gp['escort_name'] ?: '-') . ($gp['escort_phone'] ? ' · ' . $gp['escort_phone'] : '')); ?></td>
                            <td>
                                <?php echo hostel_pass_badge((string) $gp['status']); ?>
                                <?php if ($gp['status'] === 'Checked Out' && strtotime((string) $gp['expected_return']) < time()): ?>
                                    <span class="badge bg-danger ms-1">Overdue</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center no-print text-nowrap">
                                <a href="index.php?page=hostel_gatepass&amp;print_pass=<?php echo (int) $gp['id']; ?>" class="btn btn-sm btn-outline-dark" title="Print Pass"><i class="fa-solid fa-print"></i></a>
                                <?php if ($canEdit): ?>
                                    <?php if ($gp['status'] === 'Pending'): ?>
                                        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=gatepass" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $gp['id']; ?>"><button type="submit" name="gatepass_action" value="approve" class="btn btn-sm btn-success">Approve</button></form>
                                        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=gatepass" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $gp['id']; ?>"><button type="submit" name="gatepass_action" value="reject" class="btn btn-sm btn-outline-danger">Reject</button></form>
                                    <?php elseif ($gp['status'] === 'Approved'): ?>
                                        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=gatepass" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $gp['id']; ?>"><button type="submit" name="gatepass_action" value="checkout" class="btn btn-sm btn-primary">Check Out</button></form>
                                    <?php elseif ($gp['status'] === 'Checked Out'): ?>
                                        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=gatepass" class="d-inline"><?php echo csrf_field(); ?><input type="hidden" name="id" value="<?php echo (int) $gp['id']; ?>"><button type="submit" name="gatepass_action" value="return" class="btn btn-sm btn-success">Mark Returned</button></form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">কোনো গেট পাস রেকর্ড নেই।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php elseif ($tab === 'visitors'): ?>
    <?php if ($canAdd): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-user-plus text-success me-1"></i> Log Campus / Hostel Visitor</h6>
        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=visitors" class="row g-2">
            <?php echo csrf_field(); ?>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Student Visiting <span class="text-danger">*</span></label>
                <select name="student_id" class="form-select form-select-sm" required>
                    <option value="">-- Choose Resident --</option>
                    <?php foreach ($boarders as $bd): ?><option value="<?php echo (int) $bd['id']; ?>"><?php echo hostel_e($bd['student_id'] . ' — ' . $bd['name_en']); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Visitor Name <span class="text-danger">*</span></label><input type="text" name="visitor_name" class="form-control form-control-sm" required></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Relation</label><input type="text" name="relation" class="form-control form-control-sm" placeholder="Father / Mother"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Phone</label><input type="text" name="phone" class="form-control form-control-sm" placeholder="017..."></div>
            <div class="col-md-1"><label class="form-label small fw-bold mb-1">NID/ID</label><input type="text" name="id_proof_no" class="form-control form-control-sm"></div>
            <div class="col-md-2 d-flex align-items-end"><button type="submit" name="log_visitor" class="btn btn-sm btn-success fw-bold w-100">Check In Visitor</button></div>
            <div class="col-12"><input type="text" name="purpose" class="form-control form-control-sm" placeholder="Purpose of visit..."></div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card-custom">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Visitor</th><th>Relation &amp; Phone</th><th>Meeting Student</th><th>Check In</th><th>Check Out</th><th>Purpose</th><th class="text-center no-print">Action</th></tr></thead>
                <tbody>
                    <?php if ($visitors): foreach ($visitors as $v): ?>
                        <tr>
                            <td class="fw-semibold"><?php echo hostel_e($v['visitor_name']); ?><?php if ($v['id_proof_no']): ?><div class="small text-muted">ID: <?php echo hostel_e($v['id_proof_no']); ?></div><?php endif; ?></td>
                            <td class="small"><?php echo hostel_e(($v['relation'] ?: '-') . ($v['phone'] ? ' · ' . $v['phone'] : '')); ?></td>
                            <td><?php echo hostel_e(($v['student_name'] ?: ('#' . $v['student_id'])) . ($v['student_code'] ? ' (' . $v['student_code'] . ')' : '')); ?></td>
                            <td class="text-nowrap small"><?php echo hostel_e(substr((string) $v['check_in_at'], 0, 16)); ?></td>
                            <td class="text-nowrap small"><?php echo $v['check_out_at'] ? hostel_e(substr((string) $v['check_out_at'], 0, 16)) : '<span class="badge bg-warning text-dark">Inside Campus</span>'; ?></td>
                            <td class="small"><?php echo hostel_e($v['purpose'] ?: '-'); ?></td>
                            <td class="text-center no-print">
                                <?php if (!$v['check_out_at'] && $canEdit): ?>
                                    <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=visitors" class="d-inline">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $v['id']; ?>">
                                        <button type="submit" name="checkout_visitor" class="btn btn-sm btn-outline-primary">Check Out</button>
                                    </form>
                                <?php elseif ($tab === 'visitors'): ?>
                                    <span class="text-muted small">Done</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">কোনো ভিজিটর লগ পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <?php if ($canAdd): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-screwdriver-wrench text-success me-1"></i> Log Hostel Room Complaint / Maintenance Ticket</h6>
        <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=complaints" class="row g-2">
            <?php echo csrf_field(); ?>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Resident Student (Optional)</label>
                <select name="student_id" class="form-select form-select-sm">
                    <option value="">-- General / Hostel Office --</option>
                    <?php foreach ($boarders as $bd): ?><option value="<?php echo (int) $bd['id']; ?>"><?php echo hostel_e($bd['student_id'] . ' — ' . $bd['name_en'] . ' (R-' . $bd['room_no'] . ')'); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Category</label>
                <select name="category" class="form-select form-select-sm">
                    <?php foreach (hostel_complaint_categories() as $cc): ?><option value="<?php echo hostel_e($cc); ?>"><?php echo hostel_e($cc); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Priority</label>
                <select name="priority" class="form-select form-select-sm">
                    <?php foreach (hostel_complaint_priorities() as $cp): ?><option value="<?php echo hostel_e($cp); ?>" <?php echo $cp === 'Normal' ? 'selected' : ''; ?>><?php echo hostel_e($cp); ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3"><label class="form-label small fw-bold mb-1">Issue / Subject <span class="text-danger">*</span></label><input type="text" name="subject" class="form-control form-control-sm" required placeholder="যেমন: ফ্যান নষ্ট / পানির ট্যাপ লিক"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Assign Staff</label><input type="text" name="assigned_to" class="form-control form-control-sm" placeholder="Technician / Caretaker"></div>
            <div class="col-md-10"><input type="text" name="description" class="form-control form-control-sm" placeholder="বিস্তারিত বিবরণ..."></div>
            <div class="col-md-2"><button type="submit" name="save_complaint" class="btn btn-sm btn-success fw-bold w-100">Create Ticket</button></div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
            <h6 class="fw-bold mb-0 text-dark">Hostel Maintenance &amp; Complaint Tickets (<?php echo count($complaints); ?>)</h6>
            <div class="d-flex gap-1 flex-wrap">
                <?php foreach (['' => 'All', 'Open' => 'Open', 'In Progress' => 'In Progress', 'Resolved' => 'Resolved', 'Closed' => 'Closed'] as $sk => $sl): ?>
                    <a href="index.php?page=hostel_gatepass&amp;tab=complaints<?php echo $sk !== '' ? '&amp;cmp_status=' . urlencode($sk) : ''; ?>" class="hst-chip <?php echo $fCmpStatus === $sk ? 'active' : ''; ?>"><?php echo hostel_e($sl); ?></a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Ticket</th><th>Room / Resident</th><th>Category &amp; Priority</th><th>Subject &amp; Details</th><th>Status</th><th class="no-print" style="width:270px;">Resolve / Update</th></tr></thead>
                <tbody>
                    <?php if ($complaints): foreach ($complaints as $cm):
                        $priCls = $cm['priority'] === 'Urgent' ? 'bg-danger text-white' : ($cm['priority'] === 'High' ? 'bg-warning text-dark' : 'bg-light text-dark border');
                        $stCls = $cm['status'] === 'Resolved' || $cm['status'] === 'Closed' ? 'bg-success-subtle text-success border border-success-subtle' : ($cm['status'] === 'In Progress' ? 'bg-info-subtle text-info-emphasis border border-info-subtle' : 'bg-danger-subtle text-danger border border-danger-subtle');
                    ?>
                        <tr>
                            <td class="fw-bold text-primary text-nowrap"><?php echo hostel_e($cm['ticket_no']); ?><div class="small text-muted fw-normal"><?php echo hostel_e(substr((string) $cm['created_at'], 0, 10)); ?></div></td>
                            <td class="small">
                                <strong><?php echo hostel_e($cm['student_name'] ?: 'General Hostel'); ?></strong>
                                <?php if ($cm['building_name'] || $cm['room_no']): ?><div class="text-muted"><?php echo hostel_e(($cm['building_name'] ?: '') . ($cm['room_no'] ? ' · R-' . $cm['room_no'] : '')); ?></div><?php endif; ?>
                            </td>
                            <td class="small">
                                <span class="badge bg-light text-dark border"><?php echo hostel_e($cm['category']); ?></span>
                                <span class="badge <?php echo $priCls; ?>"><?php echo hostel_e($cm['priority']); ?></span>
                            </td>
                            <td class="small">
                                <div class="fw-semibold"><?php echo hostel_e($cm['subject']); ?></div>
                                <?php if ($cm['description']): ?><div class="text-muted"><?php echo hostel_e($cm['description']); ?></div><?php endif; ?>
                                <?php if ($cm['resolution_note']): ?><div class="text-success">Resolution: <?php echo hostel_e($cm['resolution_note']); ?></div><?php endif; ?>
                            </td>
                            <td>
                                <span class="badge rounded-pill <?php echo $stCls; ?>"><?php echo hostel_e($cm['status']); ?></span>
                                <?php if ($cm['assigned_to']): ?><div class="small text-muted mt-1">Tech: <?php echo hostel_e($cm['assigned_to']); ?></div><?php endif; ?>
                            </td>
                            <td class="no-print">
                                <?php if ($canEdit): ?>
                                    <form method="POST" action="index.php?page=hostel_gatepass&amp;tab=complaints" class="row g-1 align-items-center">
                                        <?php echo csrf_field(); ?>
                                        <input type="hidden" name="id" value="<?php echo (int) $cm['id']; ?>">
                                        <div class="col-6">
                                            <select name="status" class="form-select form-select-sm" data-ss="off">
                                                <?php foreach (['Open', 'In Progress', 'Resolved', 'Closed'] as $ost): ?><option value="<?php echo $ost; ?>" <?php echo $cm['status'] === $ost ? 'selected' : ''; ?>><?php echo $ost; ?></option><?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-6"><input type="text" name="assigned_to" class="form-control form-control-sm" value="<?php echo hostel_e($cm['assigned_to'] ?? ''); ?>" placeholder="Staff"></div>
                                        <div class="col-8"><input type="text" name="resolution_note" class="form-control form-control-sm" value="<?php echo hostel_e($cm['resolution_note'] ?? ''); ?>" placeholder="Resolution note"></div>
                                        <div class="col-4"><button type="submit" name="update_complaint" class="btn btn-sm btn-primary w-100">Save</button></div>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">কোনো মেইনটেন্যান্স টিকেট পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
