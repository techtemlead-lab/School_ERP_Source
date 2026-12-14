<?php
// admin/asset_audit.php - Asset Management > Physical Audits, Printable Tags & Depreciation Schedule
require_once __DIR__ . '/../config/asset_helpers.php';
require_once __DIR__ . '/../config/table_print.php';
require_once __DIR__ . '/partials/asset_ui.php';

asset_ensure_tables($pdo);

$aa_msg = $_SESSION['aa_msg'] ?? '';
$aa_err = $_SESSION['aa_err'] ?? '';
unset($_SESSION['aa_msg'], $_SESSION['aa_err']);

$canAdd    = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_audit', 'add');
$canEdit   = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_audit', 'edit');
$canDelete = !function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'asset_audit', 'delete');

$tab = (string) ($_GET['tab'] ?? 'audits');
if (!in_array($tab, ['audits', 'tags', 'depreciation'], true)) {
    $tab = 'audits';
}

$branchDisplay = function_exists('branch_current_name') ? branch_current_name($pdo) : '';
$schoolName = 'School ERP';
try {
    $sn = $pdo->query("SELECT institute_name FROM institute_settings WHERE id = 1")->fetchColumn();
    if ($sn) {
        $schoolName = (string) $sn;
    }
} catch (Throwable $e) {}

// POST Handlers
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['aa_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=asset_audit&tab=' . urlencode($tab));
        exit();
    }

    if (isset($_POST['create_audit'])) {
        if (!$canAdd) {
            $_SESSION['aa_err'] = 'আপনার নতুন অডিট শুরু করার অনুমতি নেই।';
        } else {
            $title    = trim((string) ($_POST['title'] ?? ''));
            $audDate  = trim((string) ($_POST['audit_date'] ?? date('Y-m-d')));
            $locScope = trim((string) ($_POST['location_scope'] ?? ''));
            $auditor  = trim((string) ($_POST['auditor_name'] ?? ''));
            $remarks  = trim((string) ($_POST['remarks'] ?? ''));

            if ($title === '') {
                $title = 'Annual Physical Verification ' . date('Y');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $audDate)) {
                $audDate = date('Y-m-d');
            }
            $auditCode = asset_generate_audit_code($pdo);
            $bid = branch_id_for_insert();
            $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');

            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    "INSERT INTO asset_audits (branch_id, audit_code, title, audit_date, location_scope, auditor_name, status, remarks, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, 'Open', ?, ?)"
                )->execute([
                    $bid, $auditCode, mb_substr($title, 0, 150), $audDate,
                    ($locScope !== '' ? mb_substr($locScope, 0, 150) : null),
                    ($auditor !== '' ? mb_substr($auditor, 0, 120) : null),
                    ($remarks !== '' ? $remarks : null),
                    $actor
                ]);
                $newAuditId = (int) $pdo->lastInsertId();

                $wIt = ["status = 'Active'"];
                $pIt = [];
                branch_apply_filter($wIt, $pIt, 'branch_id');
                if ($locScope !== '') {
                    $wIt[] = 'location = ?';
                    $pIt[] = $locScope;
                }
                $stIt = $pdo->prepare("SELECT id, location, quantity FROM asset_items WHERE " . implode(' AND ', $wIt) . " ORDER BY id ASC");
                $stIt->execute($pIt);
                $insIt = $pdo->prepare(
                    "INSERT INTO asset_audit_items (audit_id, asset_id, expected_location, expected_qty, verified_status)
                     VALUES (?, ?, ?, ?, 'Pending')"
                );
                $cntItems = 0;
                foreach ($stIt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                    $insIt->execute([$newAuditId, (int) $ar['id'], $ar['location'], $ar['quantity']]);
                    $cntItems++;
                }
                $pdo->commit();
                if (function_exists('sec_log_activity')) {
                    sec_log_activity($pdo, 'Assets', 'Create', "নতুন Asset Audit ({$auditCode}) শুরু করা হয়েছে ({$cntItems}টি সম্পদ)");
                }
                $_SESSION['aa_msg'] = "Audit সেশন ({$auditCode}) তৈরি হয়েছে — {$cntItems}টি সম্পদ যাচাইয়ের জন্য যুক্ত হয়েছে।";
                header('Location: index.php?page=asset_audit&tab=audits&audit_id=' . $newAuditId);
                exit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Create audit error: ' . $e->getMessage());
                $_SESSION['aa_err'] = 'Audit তৈরি করতে সমস্যা হয়েছে।';
            }
        }
        header('Location: index.php?page=asset_audit&tab=audits');
        exit();
    } elseif (isset($_POST['save_audit_items'])) {
        $auditId = (int) ($_POST['audit_id'] ?? 0);
        $audit = asset_scoped_audit($pdo, $auditId);
        if (!$audit || !$canEdit) {
            $_SESSION['aa_err'] = 'অডিট আপডেট করার অনুমতি নেই বা রেকর্ড পাওয়া যায়নি।';
        } else {
            $statuses = $_POST['item_status'] ?? [];
            $foundQtys = $_POST['found_qty'] ?? [];
            $itemNotes = $_POST['item_remarks'] ?? [];
            $actor = (string) ($_SESSION['admin_user'] ?? 'Admin');

            $upd = $pdo->prepare(
                "UPDATE asset_audit_items
                 SET verified_status = ?, found_qty = ?, remarks = ?, verified_by = ?, verified_at = NOW()
                 WHERE id = ? AND audit_id = ?"
            );
            foreach ($statuses as $rowId => $stVal) {
                $rid = (int) $rowId;
                if ($rid <= 0 || !in_array($stVal, asset_audit_statuses(), true)) {
                    continue;
                }
                $fq = isset($foundQtys[$rowId]) && $foundQtys[$rowId] !== '' ? (float) $foundQtys[$rowId] : null;
                $rm = trim((string) ($itemNotes[$rowId] ?? ''));
                $upd->execute([$stVal, $fq, ($rm !== '' ? mb_substr($rm, 0, 255) : null), $actor, $rid, $auditId]);
            }
            if (isset($_POST['complete_audit'])) {
                $pdo->prepare("UPDATE asset_audits SET status = 'Completed', completed_at = NOW() WHERE id = ?")->execute([$auditId]);
                $_SESSION['aa_msg'] = 'Audit যাচাই সংরক্ষণ ও Completed হিসেবে চিহ্নিত করা হয়েছে।';
            } else {
                $_SESSION['aa_msg'] = 'Audit যাচাইয়ের তথ্য সংরক্ষণ করা হয়েছে।';
            }
            header('Location: index.php?page=asset_audit&tab=audits&audit_id=' . $auditId);
            exit();
        }
        header('Location: index.php?page=asset_audit&tab=audits');
        exit();
    } elseif (isset($_POST['delete_audit'])) {
        $auditId = (int) ($_POST['audit_id'] ?? 0);
        $audit = asset_scoped_audit($pdo, $auditId);
        if (!$audit || !$canDelete) {
            $_SESSION['aa_err'] = 'অডিট মুছে ফেলার অনুমতি নেই বা রেকর্ড পাওয়া যায়নি।';
        } else {
            $pdo->prepare("DELETE FROM asset_audit_items WHERE audit_id = ?")->execute([$auditId]);
            $pdo->prepare("DELETE FROM asset_audits WHERE id = ?")->execute([$auditId]);
            $_SESSION['aa_msg'] = 'Audit সেশন মুছে ফেলা হয়েছে।';
        }
        header('Location: index.php?page=asset_audit&tab=audits');
        exit();
    } elseif (isset($_POST['sync_depreciation_values'])) {
        if (!$canEdit) {
            $_SESSION['aa_err'] = 'আপনার মূল্য আপডেট করার অনুমতি নেই।';
        } else {
            $wSync = ["status = 'Active'", "depreciation_method != 'None'"];
            $pSync = [];
            branch_apply_filter($wSync, $pSync, 'branch_id');
            $stSync = $pdo->prepare("SELECT * FROM asset_items WHERE " . implode(' AND ', $wSync));
            $stSync->execute($pSync);
            $updVal = $pdo->prepare("UPDATE asset_items SET current_value = ? WHERE id = ?");
            $synced = 0;
            foreach ($stSync->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $dep = asset_compute_depreciation($row);
                $updVal->execute([$dep['book_value'], (int) $row['id']]);
                $synced++;
            }
            if (function_exists('sec_log_activity')) {
                sec_log_activity($pdo, 'Assets', 'Update', "Depreciation Book Value অনুযায়ী {$synced}টি সম্পদের Current Value সিঙ্ক করা হয়েছে");
            }
            $_SESSION['aa_msg'] = "{$synced}টি সম্পদের Current Value হিসাবকৃত Net Book Value অনুযায়ী আপডেট করা হয়েছে।";
        }
        header('Location: index.php?page=asset_audit&tab=depreciation');
        exit();
    }
}

// Shared data
$categories = $pdo->query("SELECT id, name FROM asset_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
$locations = [];
try {
    $lw = ["NULLIF(TRIM(location), '') IS NOT NULL"];
    $lp = [];
    branch_apply_filter($lw, $lp, 'branch_id');
    $stL = $pdo->prepare("SELECT DISTINCT location FROM asset_items WHERE " . implode(' AND ', $lw) . " ORDER BY location ASC");
    $stL->execute($lp);
    $locations = $stL->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {}

// CSV Export for Depreciation Schedule
if ($tab === 'depreciation' && isset($_GET['export']) && $_GET['export'] === 'csv') {
    $wD = ["i.status = 'Active'"];
    $pD = [];
    branch_apply_filter($wD, $pD, 'i.branch_id');
    $stD = $pdo->prepare(
        "SELECT i.*, c.name AS category_name FROM asset_items i LEFT JOIN asset_categories c ON c.id = i.category_id WHERE " . implode(' AND ', $wD) . " ORDER BY i.asset_code ASC"
    );
    $stD->execute($pD);
    $rows = [];
    foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $it) {
        $dep = asset_compute_depreciation($it);
        $rows[] = [
            $it['asset_code'],
            $it['name'],
            $it['category_name'] ?? '',
            $it['purchase_date'] ?? '',
            $dep['method'],
            $dep['age_years'],
            number_format($dep['purchase_cost'], 2, '.', ''),
            number_format($dep['annual_depreciation'], 2, '.', ''),
            number_format($dep['accumulated_depreciation'], 2, '.', ''),
            number_format($dep['book_value'], 2, '.', ''),
        ];
    }
    asset_export_csv(
        'asset_depreciation_schedule_' . date('Y-m-d') . '.csv',
        ['Code', 'Asset Name', 'Category', 'Purchase Date', 'Method', 'Age (Yrs)', 'Purchase Cost', 'Annual Dep', 'Accumulated Dep', 'Net Book Value'],
        $rows
    );
}
?>
<?php echo tprint_page_css('landscape', 10); ?>

<?php asset_render_top_nav('asset_audit', $branchDisplay); ?>

<div class="card-custom mb-3 no-print">
    <?php if ($aa_msg): ?><div class="alert alert-success py-2"><?php echo asset_e($aa_msg); ?></div><?php endif; ?>
    <?php if ($aa_err): ?><div class="alert alert-danger py-2"><?php echo asset_e($aa_err); ?></div><?php endif; ?>

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <div>
            <h5 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-qrcode text-primary me-2"></i>Audit, QR/Barcode Tags &amp; Depreciation</h5>
            <p class="text-muted mb-0" style="font-size:13px;">ভৌত সম্পদ যাচাই (Physical Verification), স্টিকার ট্যাগ প্রিন্ট এবং বার্ষিক অবচয় তালিকা।</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="index.php?page=asset_audit&amp;tab=audits" class="ast-chip <?php echo $tab === 'audits' ? 'active' : ''; ?>">
                <i class="fa-solid fa-clipboard-check"></i> Physical Audits
            </a>
            <a href="index.php?page=asset_audit&amp;tab=tags" class="ast-chip <?php echo $tab === 'tags' ? 'active' : ''; ?>">
                <i class="fa-solid fa-barcode"></i> Printable Asset Tags
            </a>
            <a href="index.php?page=asset_audit&amp;tab=depreciation" class="ast-chip <?php echo $tab === 'depreciation' ? 'active' : ''; ?>">
                <i class="fa-solid fa-chart-line"></i> Depreciation Schedule
            </a>
        </div>
    </div>
</div>

<?php if ($tab === 'audits'): ?>
    <?php
    $selectedAuditId = (int) ($_GET['audit_id'] ?? 0);
    $activeAudit = $selectedAuditId > 0 ? asset_scoped_audit($pdo, $selectedAuditId) : null;

    $wAu = [];
    $pAu = [];
    branch_apply_filter($wAu, $pAu, 'a.branch_id');
    $stAu = $pdo->prepare(
        "SELECT a.*,
                COUNT(ai.id) AS total_items,
                SUM(CASE WHEN ai.verified_status != 'Pending' THEN 1 ELSE 0 END) AS verified_items,
                SUM(CASE WHEN ai.verified_status = 'Missing' THEN 1 ELSE 0 END) AS missing_items
         FROM asset_audits a
         LEFT JOIN asset_audit_items ai ON ai.audit_id = a.id"
        . ($wAu ? ' WHERE ' . implode(' AND ', $wAu) : '')
        . " GROUP BY a.id ORDER BY a.audit_date DESC, a.id DESC"
    );
    $stAu->execute($pAu);
    $audits = $stAu->fetchAll(PDO::FETCH_ASSOC);
    ?>

    <?php if ($activeAudit): ?>
        <?php
        $stItems = $pdo->prepare(
            "SELECT ai.*, i.asset_code, i.name AS asset_name, i.unit, i.assigned_to, c.name AS category_name
             FROM asset_audit_items ai
             INNER JOIN asset_items i ON i.id = ai.asset_id
             LEFT JOIN asset_categories c ON c.id = i.category_id
             WHERE ai.audit_id = ?
             ORDER BY ai.expected_location ASC, i.asset_code ASC"
        );
        $stItems->execute([(int) $activeAudit['id']]);
        $auditItems = $stItems->fetchAll(PDO::FETCH_ASSOC);
        $verCnt = 0;
        foreach ($auditItems as $ait) {
            if ($ait['verified_status'] !== 'Pending') { $verCnt++; }
        }
        $pctDone = count($auditItems) > 0 ? round(($verCnt / count($auditItems)) * 100) : 0;
        ?>
        <div class="card-custom">
            <?php echo tprint_header_html($pdo, 'Physical Asset Audit Sheet — ' . $activeAudit['audit_code'], $activeAudit['title'] . ' | Date: ' . $activeAudit['audit_date']); ?>
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
                <div>
                    <h6 class="fw-bold mb-1">
                        <?php echo asset_e($activeAudit['audit_code'] . ' — ' . $activeAudit['title']); ?>
                        <?php echo asset_audit_status_badge((string) $activeAudit['status']); ?>
                    </h6>
                    <div class="small text-muted">
                        Date: <?php echo asset_e($activeAudit['audit_date']); ?>
                        &bull; Scope: <?php echo asset_e($activeAudit['location_scope'] ?: 'All Locations'); ?>
                        &bull; Auditor: <?php echo asset_e($activeAudit['auditor_name'] ?: '-'); ?>
                        &bull; Verified: <strong><?php echo $verCnt; ?>/<?php echo count($auditItems); ?></strong> (<?php echo $pctDone; ?>%)
                    </div>
                </div>
                <div class="d-flex gap-2">
                    <a href="index.php?page=asset_audit&amp;tab=audits" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-arrow-left me-1"></i> All Audits</a>
                    <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
                </div>
            </div>

            <div class="progress mb-3 no-print" style="height:8px;">
                <div class="progress-bar bg-success" style="width:<?php echo $pctDone; ?>%"></div>
            </div>

            <!-- Quick Barcode / Asset Code Scanner & Discrepancy Filter -->
            <div class="row g-2 mb-3 align-items-center no-print">
                <div class="col-md-5">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-dark text-white"><i class="fa-solid fa-barcode"></i></span>
                        <input type="text" id="aaScanInput" class="form-control" placeholder="Scan / type Asset Code (e.g. AST-0001) &amp; press Enter...">
                        <button type="button" id="aaScanMarkBtn" class="btn btn-success fw-semibold">Verify Found</button>
                    </div>
                </div>
                <div class="col-md-4 d-flex gap-2 align-items-center">
                    <div class="form-check form-switch mb-0">
                        <input class="form-check-input" type="checkbox" id="aaDiscrepancyOnly">
                        <label class="form-check-label small fw-semibold text-danger" for="aaDiscrepancyOnly">Show Discrepancies Only (Missing / Damaged / Repair)</label>
                    </div>
                </div>
                <div class="col-md-3 text-md-end small text-muted" id="aaScanStatus"></div>
            </div>

            <form method="POST" action="index.php?page=asset_audit&amp;tab=audits">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="audit_id" value="<?php echo (int) $activeAudit['id']; ?>">
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-3" style="font-size:12.5px;">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Code &amp; Asset</th>
                                <th>Expected Location</th>
                                <th class="text-end">Expected Qty</th>
                                <th style="width:160px;">Verification Status</th>
                                <th style="width:110px;">Found Qty</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($auditItems): foreach ($auditItems as $idx => $ai): ?>
                                <tr class="aa-audit-row" data-code="<?php echo asset_e(strtoupper((string) $ai['asset_code'])); ?>" data-name="<?php echo asset_e(strtolower((string) $ai['asset_name'])); ?>" data-status="<?php echo asset_e($ai['verified_status']); ?>">
                                    <td><?php echo $idx + 1; ?></td>
                                    <td>
                                        <div class="fw-semibold"><?php echo asset_e($ai['asset_code'] . ' — ' . $ai['asset_name']); ?></div>
                                        <div class="text-muted small"><?php echo asset_e(($ai['category_name'] ?: '') . ($ai['assigned_to'] ? ' · ' . $ai['assigned_to'] : '')); ?></div>
                                    </td>
                                    <td><?php echo asset_e($ai['expected_location'] ?: '-'); ?></td>
                                    <td class="text-end"><?php echo asset_qty_fmt($ai['expected_qty']) . ' ' . asset_e($ai['unit']); ?></td>
                                    <td>
                                        <select name="item_status[<?php echo (int) $ai['id']; ?>]" class="form-select form-select-sm" <?php echo !$canEdit ? 'disabled' : ''; ?>>
                                            <?php foreach (asset_audit_statuses() as $st): ?>
                                                <option value="<?php echo asset_e($st); ?>" <?php echo $ai['verified_status'] === $st ? 'selected' : ''; ?>><?php echo asset_e($st); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td>
                                        <input type="number" step="0.01" min="0" name="found_qty[<?php echo (int) $ai['id']; ?>]" class="form-control form-control-sm"
                                               value="<?php echo asset_e($ai['found_qty'] ?? $ai['expected_qty']); ?>" <?php echo !$canEdit ? 'disabled' : ''; ?>>
                                    </td>
                                    <td>
                                        <input type="text" name="item_remarks[<?php echo (int) $ai['id']; ?>]" class="form-control form-control-sm"
                                               value="<?php echo asset_e($ai['remarks'] ?? ''); ?>" placeholder="Audit note..." <?php echo !$canEdit ? 'disabled' : ''; ?>>
                                    </td>
                                </tr>
                            <?php endforeach; else: ?>
                                <tr><td colspan="7" class="text-center text-muted py-3">এই অডিটে কোনো সম্পদ যুক্ত নেই।</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($canEdit && $auditItems): ?>
                <div class="d-flex flex-wrap gap-2 no-print">
                    <button type="submit" name="save_audit_items" value="1" class="btn btn-primary fw-semibold" style="background:#1e3a8a;">
                        <i class="fa-solid fa-floppy-disk me-1"></i> Save Progress
                    </button>
                    <?php if ($activeAudit['status'] !== 'Completed'): ?>
                    <button type="submit" name="save_audit_items" value="1" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=complete_audit value=1>')" class="btn btn-success fw-semibold">
                        <i class="fa-solid fa-circle-check me-1"></i> Save &amp; Mark Audit Completed
                    </button>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </form>
            <?php echo asset_print_signature_bar(); ?>
        </div>
        <script>
        (function(){
            var scanInp = document.getElementById('aaScanInput');
            var scanBtn = document.getElementById('aaScanMarkBtn');
            var scanMsg = document.getElementById('aaScanStatus');
            var discChk = document.getElementById('aaDiscrepancyOnly');
            var rows = Array.prototype.slice.call(document.querySelectorAll('.aa-audit-row'));
            function filterRows(){
                var q = (scanInp ? scanInp.value.trim().toLowerCase() : '');
                var onlyDisc = !!(discChk && discChk.checked);
                rows.forEach(function(tr){
                    var sel = tr.querySelector('select');
                    var curSt = sel ? sel.value : (tr.getAttribute('data-status') || '');
                    var isDisc = (curSt === 'Missing' || curSt === 'Damaged' || curSt === 'Needs Repair');
                    var matchQ = !q || (tr.getAttribute('data-code') || '').toLowerCase().indexOf(q) !== -1 || (tr.getAttribute('data-name') || '').indexOf(q) !== -1;
                    tr.style.display = ((!onlyDisc || isDisc) && matchQ) ? '' : 'none';
                });
            }
            function markFound(){
                if (!scanInp) return;
                var code = scanInp.value.trim().toUpperCase();
                if (!code) return;
                var hit = rows.find(function(tr){ return (tr.getAttribute('data-code') || '') === code; });
                if (!hit) { if (scanMsg) scanMsg.textContent = 'Not found: ' + code; return; }
                var sel = hit.querySelector('select');
                if (sel && !sel.disabled) { sel.value = 'Found'; }
                hit.classList.add('table-success');
                if (scanMsg) scanMsg.textContent = 'Marked Found: ' + code + ' (click Save Progress)';
                scanInp.value = '';
                filterRows();
                hit.scrollIntoView({behavior:'smooth',block:'center'});
            }
            if (scanInp) {
                scanInp.addEventListener('input', filterRows);
                scanInp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); markFound(); } });
            }
            if (scanBtn) { scanBtn.addEventListener('click', markFound); }
            if (discChk) { discChk.addEventListener('change', filterRows); }
        })();
        </script>
    <?php else: ?>
        <?php if ($canAdd): ?>
        <div class="card-custom mb-3 no-print">
            <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-plus-circle text-success me-1"></i> Start New Physical Verification Audit</h6>
            <form method="POST" action="index.php?page=asset_audit&amp;tab=audits" class="row g-2">
                <?php echo csrf_field(); ?>
                <div class="col-md-4">
                    <label class="form-label small fw-bold mb-1">Audit Title <span class="text-danger">*</span></label>
                    <input type="text" name="title" class="form-control form-control-sm" required placeholder="যেমন: Annual Campus Audit <?php echo date('Y'); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Audit Date</label>
                    <input type="date" name="audit_date" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Location Scope</label>
                    <select name="location_scope" class="form-select form-select-sm">
                        <option value="">All Campus Locations</option>
                        <?php foreach ($locations as $lc): ?>
                            <option value="<?php echo asset_e($lc); ?>"><?php echo asset_e($lc); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Auditor / Committee</label>
                    <input type="text" name="auditor_name" class="form-control form-control-sm" placeholder="Audit Committee">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" name="create_audit" class="btn btn-sm btn-primary fw-bold w-100" style="background:#1e3a8a;">
                        <i class="fa-solid fa-clipboard-check me-1"></i> Start Audit
                    </button>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <div class="card-custom">
            <h6 class="fw-bold mb-3 text-dark"><i class="fa-solid fa-list-check text-primary me-1"></i> Audit Sessions (<?php echo count($audits); ?>)</h6>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13px;">
                    <thead class="table-light">
                        <tr>
                            <th>Code</th>
                            <th>Title</th>
                            <th>Date</th>
                            <th>Location Scope</th>
                            <th>Auditor</th>
                            <th class="text-center">Progress</th>
                            <th class="text-center">Missing</th>
                            <th class="text-center">Status</th>
                            <th class="text-center" style="width:150px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($audits): foreach ($audits as $au): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo asset_e($au['audit_code']); ?></td>
                                <td class="fw-semibold"><?php echo asset_e($au['title']); ?></td>
                                <td class="text-nowrap"><?php echo asset_e($au['audit_date']); ?></td>
                                <td><?php echo asset_e($au['location_scope'] ?: 'All Locations'); ?></td>
                                <td><?php echo asset_e($au['auditor_name'] ?: '-'); ?></td>
                                <td class="text-center fw-semibold"><?php echo (int) $au['verified_items']; ?> / <?php echo (int) $au['total_items']; ?></td>
                                <td class="text-center">
                                    <?php if ((int) $au['missing_items'] > 0): ?>
                                        <span class="badge bg-danger"><?php echo (int) $au['missing_items']; ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">0</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center"><?php echo asset_audit_status_badge((string) $au['status']); ?></td>
                                <td class="text-center text-nowrap">
                                    <a href="index.php?page=asset_audit&amp;tab=audits&amp;audit_id=<?php echo (int) $au['id']; ?>" class="btn btn-sm btn-outline-primary">
                                        <i class="fa-solid fa-folder-open me-1"></i> Open
                                    </a>
                                    <?php if ($canDelete): ?>
                                        <form method="POST" action="index.php?page=asset_audit&amp;tab=audits" class="d-inline" onsubmit="return confirm('এই Audit সেশনটি মুছে ফেলতে চান?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="audit_id" value="<?php echo (int) $au['id']; ?>">
                                            <button type="submit" name="delete_audit" class="btn btn-sm btn-outline-danger"><i class="fa-solid fa-trash"></i></button>
                                        </form>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; else: ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">এখনো কোনো ভৌত অডিট সেশন তৈরি হয়নি। উপরের ফর্ম থেকে নতুন অডিট শুরু করুন।</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

<?php elseif ($tab === 'tags'): ?>
    <?php
    $fTagCat   = (int) ($_GET['category_id'] ?? 0);
    $fTagLoc   = trim((string) ($_GET['location'] ?? ''));
    $fTagAsset = (int) ($_GET['asset_id'] ?? 0);
    $cols      = ((int) ($_GET['cols'] ?? 3) === 2) ? 2 : 3;

    $wTag = ["i.status = 'Active'"];
    $pTag = [];
    branch_apply_filter($wTag, $pTag, 'i.branch_id');
    if ($fTagAsset > 0) { $wTag[] = 'i.id = ?'; $pTag[] = $fTagAsset; }
    if ($fTagCat > 0)   { $wTag[] = 'i.category_id = ?'; $pTag[] = $fTagCat; }
    if ($fTagLoc !== '') { $wTag[] = 'i.location = ?'; $pTag[] = $fTagLoc; }

    $stTag = $pdo->prepare(
        "SELECT i.*, c.name AS category_name FROM asset_items i LEFT JOIN asset_categories c ON c.id = i.category_id
         WHERE " . implode(' AND ', $wTag) . " ORDER BY i.asset_code ASC LIMIT 120"
    );
    $stTag->execute($pTag);
    $tagItems = $stTag->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <div class="card-custom mb-3 no-print">
        <form method="GET" action="index.php" class="row g-2 align-items-end">
            <input type="hidden" name="page" value="asset_audit">
            <input type="hidden" name="tab" value="tags">
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="0">All Categories</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>" <?php echo $fTagCat === (int) $c['id'] ? 'selected' : ''; ?>><?php echo asset_e($c['name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-bold mb-1">Location / Room</label>
                <select name="location" class="form-select form-select-sm">
                    <option value="">All Locations</option>
                    <?php foreach ($locations as $lc): ?>
                        <option value="<?php echo asset_e($lc); ?>" <?php echo $fTagLoc === $lc ? 'selected' : ''; ?>><?php echo asset_e($lc); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Sticker Grid</label>
                <select name="cols" class="form-select form-select-sm">
                    <option value="3" <?php echo $cols === 3 ? 'selected' : ''; ?>>3 Stickers / Row</option>
                    <option value="2" <?php echo $cols === 2 ? 'selected' : ''; ?>>2 Stickers / Row</option>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-primary fw-semibold"><i class="fa-solid fa-filter me-1"></i> Load Tags</button>
                <a href="index.php?page=asset_audit&amp;tab=tags" class="btn btn-sm btn-outline-secondary">Reset</a>
                <button type="button" onclick="window.print()" class="btn btn-sm btn-dark fw-semibold ms-auto"><i class="fa-solid fa-print me-1"></i> Print Asset Stickers</button>
            </div>
        </form>
    </div>

    <div class="card-custom">
        <?php if ($tagItems): ?>
            <div class="ast-tag-grid <?php echo $cols === 2 ? 'cols-2' : ''; ?>">
                <?php foreach ($tagItems as $ti): ?>
                    <div class="ast-tag-card">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div class="small fw-bold text-primary text-truncate" style="max-width:75%;"><?php echo asset_e($schoolName); ?></div>
                            <span class="badge bg-dark" style="font-size:10px;"><?php echo asset_e($ti['asset_code']); ?></span>
                        </div>
                        <div class="fw-bold text-dark text-truncate" style="font-size:13px;"><?php echo asset_e($ti['name']); ?></div>
                        <div class="text-muted mb-2" style="font-size:11px;">
                            <?php echo asset_e($ti['category_name'] ?: 'Asset'); ?>
                            <?php if (!empty($ti['location'])): ?> &bull; <?php echo asset_e($ti['location']); ?><?php endif; ?>
                        </div>
                        <?php echo asset_barcode_svg((string) $ti['asset_code'], 30); ?>
                        <div class="d-flex justify-content-between text-muted mt-1" style="font-size:10px;">
                            <span>Code: <strong><?php echo asset_e($ti['asset_code']); ?></strong></span>
                            <span><?php echo !empty($ti['purchase_date']) ? 'Acq: ' . asset_e(substr($ti['purchase_date'], 0, 4)) : ''; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="text-center text-muted py-4 mb-0">ট্যাগ প্রিন্ট করার জন্য কোনো Active Asset পাওয়া যায়নি।</p>
        <?php endif; ?>
    </div>

<?php else: ?>
    <?php
    $wDep = ["i.status = 'Active'"];
    $pDep = [];
    branch_apply_filter($wDep, $pDep, 'i.branch_id');
    $stDep = $pdo->prepare(
        "SELECT i.*, c.name AS category_name FROM asset_items i LEFT JOIN asset_categories c ON c.id = i.category_id
         WHERE " . implode(' AND ', $wDep) . " ORDER BY i.total_cost DESC, i.asset_code ASC"
    );
    $stDep->execute($pDep);
    $depItems = $stDep->fetchAll(PDO::FETCH_ASSOC);
    $sumPur = 0.0; $sumAnn = 0.0; $sumAcc = 0.0; $sumBook = 0.0;
    ?>
    <div class="card-custom">
        <?php echo tprint_header_html($pdo, 'Fixed Asset Depreciation & Valuation Schedule', 'As of ' . date('Y-m-d')); ?>
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 no-print">
            <div>
                <h6 class="fw-bold mb-0 text-dark"><i class="fa-solid fa-chart-line text-primary me-1"></i> Fixed Asset Depreciation Schedule</h6>
                <div class="small text-muted">Straight-Line এবং Reducing-Balance পদ্ধতিতে সম্পদের বর্তমান নেট বুক ভ্যালু।</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <?php if ($canEdit): ?>
                <form method="POST" action="index.php?page=asset_audit&amp;tab=depreciation" class="d-inline" onsubmit="return confirm('অবচয় হিসাবকৃত Book Value অনুযায়ী প্রতিটি সম্পদের Current Value আপডেট করতে চান?');">
                    <?php echo csrf_field(); ?>
                    <button type="submit" name="sync_depreciation_values" class="btn btn-sm btn-outline-primary fw-semibold">
                        <i class="fa-solid fa-arrows-rotate me-1"></i> Sync Book Value to Current Value
                    </button>
                </form>
                <?php endif; ?>
                <a href="index.php?page=asset_audit&amp;tab=depreciation&amp;export=csv" class="btn btn-sm btn-outline-success fw-semibold">
                    <i class="fa-solid fa-file-csv me-1"></i> Export CSV
                </a>
                <?php echo tprint_controls(['orient' => 'landscape', 'wrap' => false]); ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:12.5px;">
                <thead class="table-light">
                    <tr>
                        <th>Code</th>
                        <th>Asset Name</th>
                        <th>Category</th>
                        <th>Purchase Date</th>
                        <th>Method</th>
                        <th class="text-end">Age (Yrs)</th>
                        <th class="text-end">Purchase Cost</th>
                        <th class="text-end">Annual Dep.</th>
                        <th class="text-end">Accumulated Dep.</th>
                        <th class="text-end">Net Book Value</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($depItems): foreach ($depItems as $di):
                        $dep = asset_compute_depreciation($di);
                        $sumPur += $dep['purchase_cost'];
                        $sumAnn += $dep['annual_depreciation'];
                        $sumAcc += $dep['accumulated_depreciation'];
                        $sumBook += $dep['book_value'];
                    ?>
                        <tr>
                            <td class="fw-semibold"><?php echo asset_e($di['asset_code']); ?></td>
                            <td class="fw-semibold"><?php echo asset_e($di['name']); ?></td>
                            <td><?php echo asset_e($di['category_name'] ?: '-'); ?></td>
                            <td class="text-nowrap"><?php echo asset_e($di['purchase_date'] ?: '-'); ?></td>
                            <td>
                                <span class="badge bg-light text-dark border"><?php echo asset_e($dep['method']); ?></span>
                            </td>
                            <td class="text-end"><?php echo number_format($dep['age_years'], 1); ?></td>
                            <td class="text-end"><?php echo asset_money($dep['purchase_cost']); ?></td>
                            <td class="text-end text-muted"><?php echo asset_money($dep['annual_depreciation']); ?></td>
                            <td class="text-end text-danger"><?php echo asset_money($dep['accumulated_depreciation']); ?></td>
                            <td class="text-end fw-bold" style="color:#4338ca;"><?php echo asset_money($dep['book_value']); ?></td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">কোনো Active Asset পাওয়া যায়নি।</td></tr>
                    <?php endif; ?>
                </tbody>
                <?php if ($depItems): ?>
                <tfoot>
                    <tr class="table-light fw-bold">
                        <td colspan="6">Total Valuation (<?php echo count($depItems); ?> assets)</td>
                        <td class="text-end"><?php echo asset_money($sumPur); ?></td>
                        <td class="text-end"><?php echo asset_money($sumAnn); ?></td>
                        <td class="text-end text-danger"><?php echo asset_money($sumAcc); ?></td>
                        <td class="text-end" style="color:#4338ca;"><?php echo asset_money($sumBook); ?></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
        <?php echo asset_print_signature_bar(); ?>
    </div>
<?php endif; ?>
