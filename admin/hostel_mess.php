<?php
// admin/hostel_mess.php - Hostel Management > Mess & Meal Plans (Weekly Menu + Dining Headcount & Guest Meals)
require_once __DIR__ . '/../config/hostel_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/hostel_ui.php';

hostel_ensure_tables($pdo);

$hm_msg = $_SESSION['hm_msg'] ?? '';
$hm_err = $_SESSION['hm_err'] ?? '';
unset($_SESSION['hm_msg'], $_SESSION['hm_err']);

$canAdd  = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_mess', 'add');
$canEdit = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'hostel_mess', 'edit');

$tab = (string) ($_GET['tab'] ?? 'menu');
if (!in_array($tab, ['menu', 'logs'], true)) { $tab = 'menu'; }
$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['hm_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে।';
        header('Location: index.php?page=hostel_mess&tab=' . urlencode($tab));
        exit();
    }

    if (isset($_POST['save_menu'])) {
        if (!$canEdit && !$canAdd) {
            $_SESSION['hm_err'] = 'মেস মেনু পরিবর্তনের অনুমতি নেই।';
        } else {
            $bf = $_POST['breakfast'] ?? [];
            $ln = $_POST['lunch'] ?? [];
            $sn = $_POST['snacks'] ?? [];
            $dn = $_POST['dinner'] ?? [];
            $upd = $pdo->prepare("UPDATE hostel_mess_menu SET breakfast=?, lunch=?, snacks=?, dinner=? WHERE id=?");
            foreach ($bf as $id => $val) {
                $rid = (int) $id;
                if ($rid <= 0) continue;
                $upd->execute([
                    mb_substr(trim((string) $val), 0, 255),
                    mb_substr(trim((string) ($ln[$id] ?? '')), 0, 255),
                    mb_substr(trim((string) ($sn[$id] ?? '')), 0, 255),
                    mb_substr(trim((string) ($dn[$id] ?? '')), 0, 255),
                    $rid
                ]);
            }
            $_SESSION['hm_msg'] = 'সাপ্তাহিক মেস মেনু সংরক্ষণ করা হয়েছে।';
        }
        header('Location: index.php?page=hostel_mess&tab=menu');
        exit();
    } elseif (isset($_POST['add_mess_log'])) {
        if (!$canAdd) {
            $_SESSION['hm_err'] = 'মেস লগ যোগ করার অনুমতি নেই।';
        } else {
            $logDate   = trim((string) ($_POST['log_date'] ?? date('Y-m-d')));
            $slot      = (string) ($_POST['meal_slot'] ?? 'Lunch');
            $boarders  = max(0, (int) ($_POST['boarders_count'] ?? 0));
            $guests    = max(0, (int) ($_POST['guest_count'] ?? 0));
            $guestFee  = max(0.0, round((float) ($_POST['guest_fee_total'] ?? 0), 2));
            $remarks   = trim((string) ($_POST['remarks'] ?? ''));

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) { $logDate = date('Y-m-d'); }
            if (!in_array($slot, ['Breakfast', 'Lunch', 'Snacks', 'Dinner'], true)) { $slot = 'Lunch'; }
            $bid = branch_id_for_insert();
            $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');

            $pdo->prepare(
                "INSERT INTO hostel_mess_logs (branch_id, log_date, meal_slot, boarders_count, guest_count, guest_fee_total, remarks, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$bid, $logDate, $slot, $boarders, $guests, $guestFee, ($remarks ?: null), $actor]);
            $_SESSION['hm_msg'] = 'দৈনিক ডাইনিং ও অতিথি খাবার লগ সংরক্ষণ হয়েছে।';
        }
        header('Location: index.php?page=hostel_mess&tab=logs');
        exit();
    }
}

// Meal plan summary
$wMp = ["status = 'Active'"]; $pMp = [];
branch_apply_filter($wMp, $pMp, 'branch_id');
$stMp = $pdo->prepare("SELECT meal_plan, COUNT(*) AS cnt FROM hostel_allocations WHERE " . implode(' AND ', $wMp) . " GROUP BY meal_plan");
$stMp->execute($pMp);
$planCounts = ['Full Board' => 0, 'Veg Only' => 0, 'Special Diet' => 0, 'No Mess' => 0];
$totalMessBoarders = 0;
foreach ($stMp->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $planCounts[$r['meal_plan']] = (int) $r['cnt'];
    if ($r['meal_plan'] !== 'No Mess') {
        $totalMessBoarders += (int) $r['cnt'];
    }
}

$days = hostel_days_of_week();
$menuRows = $pdo->query("SELECT * FROM hostel_mess_menu ORDER BY day_of_week ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);

$wLogs = []; $pLogs = [];
branch_apply_filter($wLogs, $pLogs, 'branch_id');
$stLogs = $pdo->prepare("SELECT * FROM hostel_mess_logs" . ($wLogs ? ' WHERE ' . implode(' AND ', $wLogs) : '') . " ORDER BY log_date DESC, id DESC LIMIT 40");
$stLogs->execute($pLogs);
$messLogs = $stLogs->fetchAll(PDO::FETCH_ASSOC);
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php hostel_render_top_nav('hostel_mess', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($hm_msg): ?><div class="alert alert-success py-2"><?php echo hostel_e($hm_msg); ?></div><?php endif; ?>
    <?php if ($hm_err): ?><div class="alert alert-danger py-2"><?php echo hostel_e($hm_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-utensils text-success me-2"></i>Mess &amp; Meal Plans</h5>
            <p class="text-muted mb-0" style="font-size:13px;">সাপ্তাহিক ডাইনিং রুটিন, শিক্ষার্থীর মিল প্ল্যান এবং দৈনিক মেস ও অতিথি খাবার হিসাব।</p>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=hostel_mess&amp;tab=menu" class="hst-chip <?php echo $tab === 'menu' ? 'active' : ''; ?>"><i class="fa-solid fa-calendar-week"></i> Weekly Mess Menu</a>
            <a href="index.php?page=hostel_mess&amp;tab=logs" class="hst-chip <?php echo $tab === 'logs' ? 'active' : ''; ?>"><i class="fa-solid fa-clipboard-list"></i> Daily Meal &amp; Guest Logs</a>
        </div>
    </div>

    <div class="row g-2">
        <div class="col-6 col-md-3"><div class="hst-kpi p-3"><div class="ast-kpi-label">Active Mess Diners</div><div class="fs-5 fw-bold text-success mt-1"><?php echo $totalMessBoarders; ?></div></div></div>
        <div class="col-6 col-md-3"><div class="hst-kpi p-3"><div class="ast-kpi-label">Full Board</div><div class="fs-5 fw-bold text-primary mt-1"><?php echo $planCounts['Full Board']; ?></div></div></div>
        <div class="col-6 col-md-3"><div class="hst-kpi p-3"><div class="ast-kpi-label">Veg / Special Diet</div><div class="fs-5 fw-bold text-dark mt-1"><?php echo $planCounts['Veg Only'] + $planCounts['Special Diet']; ?></div></div></div>
        <div class="col-6 col-md-3"><div class="hst-kpi p-3"><div class="ast-kpi-label">No Mess (Seat Only)</div><div class="fs-5 fw-bold text-muted mt-1"><?php echo $planCounts['No Mess']; ?></div></div></div>
    </div>
</div>

<?php if ($tab === 'menu'): ?>
    <div class="card-custom">
        <?php echo tprint_header_html($pdo, 'Weekly Hostel Mess & Dining Menu', 'Active Mess Diners: ' . $totalMessBoarders); ?>
        <div class="d-flex justify-content-between align-items-center mb-3 no-print">
            <h6 class="fw-bold mb-0"><i class="fa-solid fa-bowl-rice text-success me-1"></i> Weekly Dining Schedule</h6>
            <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
        </div>
        <form method="POST" action="index.php?page=hostel_mess&amp;tab=menu">
            <?php echo csrf_field(); ?>
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-3" style="font-size:12.5px;">
                    <thead class="table-light">
                        <tr>
                            <th style="width:130px;">Day</th>
                            <th>Breakfast (সকাল)</th>
                            <th>Lunch (দুপুর)</th>
                            <th>Evening Snacks (বিকাল)</th>
                            <th>Dinner (রাত)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($menuRows as $mr):
                            $dInfo = $days[(int) $mr['day_of_week']] ?? ['en' => 'Day', 'bn' => ''];
                        ?>
                        <tr>
                            <td class="fw-bold">
                                <?php echo hostel_e($dInfo['en']); ?>
                                <div class="small text-muted fw-normal"><?php echo hostel_e($dInfo['bn']); ?></div>
                            </td>
                            <td><input type="text" name="breakfast[<?php echo (int) $mr['id']; ?>]" class="form-control form-control-sm" value="<?php echo hostel_e($mr['breakfast']); ?>"></td>
                            <td><input type="text" name="lunch[<?php echo (int) $mr['id']; ?>]" class="form-control form-control-sm" value="<?php echo hostel_e($mr['lunch']); ?>"></td>
                            <td><input type="text" name="snacks[<?php echo (int) $mr['id']; ?>]" class="form-control form-control-sm" value="<?php echo hostel_e($mr['snacks']); ?>"></td>
                            <td><input type="text" name="dinner[<?php echo (int) $mr['id']; ?>]" class="form-control form-control-sm" value="<?php echo hostel_e($mr['dinner']); ?>"></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($canEdit || $canAdd): ?>
                <button type="submit" name="save_menu" class="btn btn-success fw-bold px-4 no-print"><i class="fa-solid fa-floppy-disk me-1"></i> Save Weekly Menu</button>
            <?php endif; ?>
        </form>
        <?php echo hostel_print_signature_bar(); ?>
    </div>
<?php else: ?>
    <?php if ($canAdd): ?>
    <div class="card-custom mb-3 no-print">
        <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> Log Daily Meal Count &amp; Guest Meals</h6>
        <form method="POST" action="index.php?page=hostel_mess&amp;tab=logs" class="row g-2">
            <?php echo csrf_field(); ?>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Date</label><input type="date" name="log_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required></div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Meal Slot</label>
                <select name="meal_slot" class="form-select form-select-sm">
                    <option value="Breakfast">Breakfast</option><option value="Lunch" selected>Lunch</option><option value="Snacks">Snacks</option><option value="Dinner">Dinner</option>
                </select>
            </div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Boarders Served</label><input type="number" min="0" name="boarders_count" class="form-control form-control-sm" value="<?php echo $totalMessBoarders; ?>"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Guest Meals</label><input type="number" min="0" name="guest_count" class="form-control form-control-sm" value="0"></div>
            <div class="col-md-2"><label class="form-label small fw-bold mb-1">Guest Fee (৳)</label><input type="number" step="0.01" min="0" name="guest_fee_total" class="form-control form-control-sm" value="0"></div>
            <div class="col-md-2 d-flex align-items-end"><button type="submit" name="add_mess_log" class="btn btn-sm btn-success fw-bold w-100">Save Log</button></div>
            <div class="col-12"><input type="text" name="remarks" class="form-control form-control-sm" placeholder="Remarks / Special dish or guest details..."></div>
        </form>
    </div>
    <?php endif; ?>

    <div class="card-custom">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light"><tr><th>Date</th><th>Meal Slot</th><th class="text-end">Boarders</th><th class="text-end">Guests</th><th class="text-end">Guest Fee</th><th>Remarks</th><th>Logged By</th></tr></thead>
                <tbody>
                    <?php if ($messLogs): foreach ($messLogs as $ml): ?>
                        <tr>
                            <td><?php echo hostel_e($ml['log_date']); ?></td>
                            <td><span class="badge bg-light text-dark border"><?php echo hostel_e($ml['meal_slot']); ?></span></td>
                            <td class="text-end fw-semibold"><?php echo (int) $ml['boarders_count']; ?></td>
                            <td class="text-end"><?php echo (int) $ml['guest_count']; ?></td>
                            <td class="text-end fw-semibold"><?php echo hostel_money($ml['guest_fee_total']); ?></td>
                            <td><?php echo hostel_e($ml['remarks'] ?: '-'); ?></td>
                            <td><?php echo hostel_e($ml['created_by'] ?: '-'); ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">কোনো দৈনিক মেস লগ পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
