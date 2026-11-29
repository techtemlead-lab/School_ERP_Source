<?php
// ══════════════════════════════════════════════════════════════
// School SaaS — Master Panel — নতুন ৩টা ফিচারের self-healing
// migration হেল্পার (ensureBillingTables()-এর মতোই প্যাটার্ন):
//   ১) Trash — tenants ডিলিট করলে সরাসরি না মুছে soft-delete
//   ২) tenants.status এ 'Blocked' যোগ (Active/Suspended/Cancelled এর পাশে)
//   ৩) Domain Tracker — ডোমেইনের মেয়াদ/রিনিউয়াল তথ্য রাখার নতুন টেবিল
// যে পেজে যেটা লাগবে, সেই পেজের শুরুতে require_once করে কল করলেই
// প্রথমবার ভিজিটেই টেবিল/কলাম নিজে থেকে তৈরি হয়ে যাবে।
// ══════════════════════════════════════════════════════════════

function ensureTenantTrashColumns($pdo) {
    static $done = false;
    if ($done) return;

    $ensureCol = function (PDO $pdo, string $table, string $column, string $definition) {
        $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE " . $pdo->quote($column));
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    };
    $ensureCol($pdo, 'tenants', 'deleted_at', 'DATETIME NULL DEFAULT NULL');
    $ensureCol($pdo, 'tenants', 'deleted_by', 'INT NULL DEFAULT NULL');

    $done = true;
}

/** Ensures per-tenant branding_policy_json column exists on tenants table. */
function ensureTenantBrandingPolicyColumn($pdo) {
    static $done = false;
    if ($done) return;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `tenants` LIKE 'branding_policy_json'");
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE `tenants` ADD COLUMN `branding_policy_json` TEXT NULL DEFAULT NULL AFTER `contact_email`");
        }
    } catch (Exception $e) { /* নিরাপদে উপেক্ষা */ }
    $done = true;
}

/** Ensures per-tenant school_policy_json column exists on tenants table. */
function ensureTenantSchoolPolicyColumn($pdo) {
    static $done = false;
    if ($done) return;
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM `tenants` LIKE 'school_policy_json'");
        if (!$stmt->fetch()) {
            $hasBranding = (bool) $pdo->query("SHOW COLUMNS FROM `tenants` LIKE 'branding_policy_json'")->fetch();
            $after = $hasBranding ? ' AFTER `branding_policy_json`' : '';
            $pdo->exec("ALTER TABLE `tenants` ADD COLUMN `school_policy_json` LONGTEXT NULL DEFAULT NULL{$after}");
        }
    } catch (Throwable $e) { /* নিরাপদে উপেক্ষা */ }
    $done = true;
}

require_once __DIR__ . '/../config/school_policy.php';
require_once __DIR__ . '/../config/website_templates.php';

/** Parse Master form POST into normalized school_policy array. */
function master_policy_from_post(array $post, ?array $existing = null): array {
    $base = $existing !== null ? sp_parse_policy($existing) : sp_default_policy();
    if (empty($post['policy_submitted'])) {
        return $base;
    }

    $postedMods = is_array($post['modules'] ?? null) ? $post['modules'] : [];
    foreach (sp_modules_catalog() as $k => $_meta) {
        $base['modules'][$k] = !empty($postedMods[$k]);
    }

    $mode = trim((string) ($post['website_template_mode'] ?? $base['website_template_mode']));
    if (array_key_exists($mode, sp_template_modes())) {
        $base['website_template_mode'] = $mode;
    }

    $themeRaw = trim((string) ($post['website_theme'] ?? ''));
    $base['website_theme'] = $themeRaw !== '' ? wt_normalize_theme($themeRaw) : '';

    $palRaw = trim((string) ($post['website_palette'] ?? ''));
    $palettes = wt_palettes();
    $base['website_palette'] = ($palRaw !== '' && isset($palettes[$palRaw])) ? $palRaw : '';

    $pc = strtoupper(trim((string) ($post['primary_color'] ?? '')));
    $ac = strtoupper(trim((string) ($post['accent_color'] ?? '')));
    $base['primary_color'] = preg_match('/^#[0-9A-F]{6}$/', $pc) ? $pc : '';
    $base['accent_color']  = preg_match('/^#[0-9A-F]{6}$/', $ac) ? $ac : '';

    if (!empty($post['unlock_website_template'])) {
        $base['template_unlock_epoch'] = max(1, (int) ($base['template_unlock_epoch'] ?? 1)) + 1;
        if ($base['website_template_mode'] === 'master_locked') {
            $base['website_template_mode'] = 'first_save_lock';
        }
    }

    return sp_parse_policy($base);
}

/** Render reusable Module Entitlements & Website Template Policy card for Master create/edit tenant. */
function master_render_policy_card(array $policy, array $options = []): void {
    $policy = sp_parse_policy($policy);
    $is_edit = !empty($options['is_edit']);
    $catalog = sp_modules_catalog();
    $modes = sp_template_modes();
    $templates = wt_catalog();
    $palettes = wt_palettes();
    $enabledCnt = count(array_filter($policy['modules']));
    $totalCnt = count($catalog);
    $standardKeys = [
        'academic', 'admission', 'student', 'routine', 'attendance', 'hr',
        'result', 'question_management', 'elearning', 'finance', 'scholarship',
        'library', 'website', 'sms_whatsapp',
    ];
    ?>
    <div id="schoolPolicy" class="p-3 rounded mb-4" style="background: var(--sidebar-bg); border: 1px solid var(--sidebar-border);">
        <input type="hidden" name="policy_submitted" value="1">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <div>
                <h6 class="fw-bold mb-0" style="color: var(--body-text);">
                    <i class="fa-solid fa-cubes me-1 text-info"></i> স্কুল ফিচার মডিউল এনটাইটেলমেন্ট
                    <span id="spModuleCountBadge" class="badge bg-info text-dark ms-1"><?php echo $enabledCnt; ?>/<?php echo $totalCnt; ?> Modules</span>
                </h6>
            </div>
            <div class="d-flex flex-wrap gap-1">
                <button type="button" class="btn btn-sm btn-outline-success" onclick="spSelectPreset('full')">Full ERP (All <?php echo $totalCnt; ?>)</button>
                <button type="button" class="btn btn-sm btn-outline-primary" onclick="spSelectPreset('standard')">Standard School</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" onclick="spSelectPreset('none')">Clear All</button>
            </div>
        </div>
        <p class="small mb-3" style="color: var(--sidebar-text);">
            এই স্কুলটি কোন কোন মডিউল ব্যবহার করতে পারবে তা নির্ধারণ করুন। Core Settings (Institute, Branch, User Management, Security) সবসময় সক্রিয় থাকে।
        </p>

        <div class="row g-2 mb-4">
            <?php foreach ($catalog as $mKey => $mMeta):
                $checked = !empty($policy['modules'][$mKey]);
            ?>
            <div class="col-md-6">
                <label class="d-flex align-items-start gap-2 p-2 rounded h-100" style="cursor:pointer; border:1px solid var(--sidebar-border); background: rgba(255,255,255,0.02);">
                    <input type="checkbox" class="form-check-input mt-1 sp-mod-chk" name="modules[<?php echo htmlspecialchars($mKey); ?>]" value="1" <?php echo $checked ? 'checked' : ''; ?>>
                    <span>
                        <span class="d-block small fw-semibold" style="color: var(--body-text);">
                            <i class="fa-solid <?php echo htmlspecialchars($mMeta['icon']); ?> me-1 text-info"></i>
                            <?php echo htmlspecialchars($mMeta['label']); ?>
                        </span>
                        <span class="d-block" style="font-size:11px; color: var(--sidebar-text);"><?php echo htmlspecialchars($mMeta['desc']); ?></span>
                    </span>
                </label>
            </div>
            <?php endforeach; ?>
        </div>

        <hr style="border-color: var(--sidebar-border);">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2 mt-3">
            <h6 class="fw-bold mb-0" style="color: var(--body-text);">
                <i class="fa-solid fa-palette me-1 text-warning"></i> ওয়েবসাইট টেম্পলেট ও থিম বেকার (Full Website Template &amp; Theme Baker Policy)
            </h6>
            <span class="badge bg-secondary">Unlock Epoch #<?php echo (int) $policy['template_unlock_epoch']; ?></span>
        </div>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label small fw-bold">Full Website Template Control Mode</label>
                <select name="website_template_mode" class="form-select form-select-sm">
                    <?php foreach ($modes as $modeKey => $modeLabel): ?>
                    <option value="<?php echo htmlspecialchars($modeKey); ?>" <?php echo $policy['website_template_mode'] === $modeKey ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($modeLabel); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold">Full Website Template (Header, Nav, Pages &amp; Footer)</label>
                <select name="website_theme" class="form-select form-select-sm">
                    <option value="">-- School Chooses (Default) --</option>
                    <?php foreach ($templates as $tKey => $tMeta): ?>
                    <option value="<?php echo htmlspecialchars($tKey); ?>" <?php echo $policy['website_theme'] === $tKey ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($tMeta['name'] . ' (' . $tMeta['badge'] . ')'); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold">Theme Baker — Color Palette</label>
                <select name="website_palette" class="form-select form-select-sm">
                    <option value="">-- Template Default --</option>
                    <?php foreach ($palettes as $pKey => $pMeta): ?>
                    <option value="<?php echo htmlspecialchars($pKey); ?>" <?php echo $policy['website_palette'] === $pKey ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($pMeta['label']); ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold">Optional Custom Primary Hex</label>
                <div class="input-group input-group-sm">
                    <input type="color" class="form-control form-control-color" value="<?php echo htmlspecialchars($policy['primary_color'] ?: '#004E54'); ?>" oninput="this.nextElementSibling.value=this.value.toUpperCase();">
                    <input type="text" name="primary_color" class="form-control" placeholder="#004E54" value="<?php echo htmlspecialchars($policy['primary_color']); ?>">
                </div>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold">Optional Custom Accent Hex</label>
                <div class="input-group input-group-sm">
                    <input type="color" class="form-control form-control-color" value="<?php echo htmlspecialchars($policy['accent_color'] ?: '#D97706'); ?>" oninput="this.nextElementSibling.value=this.value.toUpperCase();">
                    <input type="text" name="accent_color" class="form-control" placeholder="#D97706" value="<?php echo htmlspecialchars($policy['accent_color']); ?>">
                </div>
            </div>
            <?php if ($is_edit): ?>
            <div class="col-12 pt-1">
                <button type="submit" name="unlock_website_template" value="1" class="btn btn-sm btn-warning fw-bold"
                        onclick="return confirm('স্কুল অ্যাডমিনের জন্য ওয়েবসাইট টেম্পলেট নির্বাচন পুনরায় আনলক করবেন?');">
                    <i class="fa-solid fa-unlock me-1"></i> Unlock Website Template for School (Re-enable Selection)
                </button>
                <div class="small mt-1" style="color: var(--sidebar-text);">
                    এটি চাপলে `template_unlock_epoch` (+১) বাড়বে এবং স্কুল অ্যাডমিন আবার নিজের ড্যাশবোর্ড থেকে টেম্পলেট ও কালার পছন্দ করতে পারবেন।
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <script>
    (function () {
        var stdKeys = <?php echo json_encode($standardKeys); ?>;
        var total = <?php echo (int) $totalCnt; ?>;
        function updateCount() {
            var n = document.querySelectorAll('.sp-mod-chk:checked').length;
            var b = document.getElementById('spModuleCountBadge');
            if (b) b.textContent = n + '/' + total + ' Modules';
        }
        window.spSelectPreset = function (mode) {
            document.querySelectorAll('.sp-mod-chk').forEach(function (chk) {
                var m = (chk.name.match(/^modules\[([^\]]+)\]$/) || [])[1] || '';
                if (mode === 'full') chk.checked = true;
                else if (mode === 'none') chk.checked = false;
                else if (mode === 'standard') chk.checked = stdKeys.indexOf(m) !== -1;
            });
            updateCount();
        };
        document.querySelectorAll('.sp-mod-chk').forEach(function (chk) {
            chk.addEventListener('change', updateCount);
        });
    })();
    </script>
    <?php
}

// tenants.status এনামে 'Blocked' যোগ করে। পুরনো ভ্যালু (Active/Suspended/
// Cancelled) এবং পুরনো ডেটা কিছুই বদলায় না/মুছে না — শুধু নতুন একটা
// অপশন এলাউড লিস্টে যুক্ত হয়, তাই এটা সম্পূর্ণ নিরাপদ/non-destructive।
function ensureTenantBlockedStatus($pdo) {
    static $done = false;
    if ($done) return;
    try {
        $col = $pdo->query("SHOW COLUMNS FROM tenants LIKE 'status'")->fetch();
        if ($col && stripos($col['Type'], "'Blocked'") === false) {
            $pdo->exec("ALTER TABLE tenants MODIFY status ENUM('Active','Suspended','Cancelled','Blocked') NOT NULL DEFAULT 'Active'");
        }
    } catch (Exception $e) { /* সমস্যা হলে পুরনো এনাম দিয়েই চলবে, ক্র্যাশ করবে না */ }
    $done = true;
}

function ensureDomainsTable($pdo) {
    static $done = false;
    if ($done) return;
    $pdo->exec("CREATE TABLE IF NOT EXISTS domain_tracker (
        id             INT AUTO_INCREMENT PRIMARY KEY,
        domain_name    VARCHAR(150) NOT NULL UNIQUE,
        tenant_id      INT NULL,
        registrar      VARCHAR(100) NULL,
        purchased_at   DATE NULL,
        expires_at     DATE NULL,
        renewal_cost   DECIMAL(10,2) NULL,
        auto_renew     TINYINT(1) NOT NULL DEFAULT 0,
        dns_provider   VARCHAR(100) NULL,
        nameservers    VARCHAR(255) NULL,
        notes          VARCHAR(255) NULL,
        created_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

// Domain expiry তারিখ থেকে স্ট্যাটাস বের করে: Active / Expiring Soon / Expired / Unknown
function domainCalcStatus(?string $expiresAt): string {
    if (!$expiresAt) return 'Unknown';
    $today = new DateTime('today');
    $exp   = DateTime::createFromFormat('Y-m-d', $expiresAt) ?: new DateTime($expiresAt);
    $exp->setTime(0, 0, 0);
    if ($exp < $today) return 'Expired';
    $daysLeft = (int) $today->diff($exp)->format('%a');
    return $daysLeft <= 30 ? 'Expiring Soon' : 'Active';
}

function domainDaysLeft(?string $expiresAt): ?int {
    if (!$expiresAt) return null;
    $today = new DateTime('today');
    $exp   = DateTime::createFromFormat('Y-m-d', $expiresAt) ?: new DateTime($expiresAt);
    $exp->setTime(0, 0, 0);
    return (int) $today->diff($exp)->format('%r%a');
}
