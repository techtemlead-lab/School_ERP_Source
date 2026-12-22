<?php
// admin/website_settings.php - Website Module > Full Website Template, Theme Baker, Smart Avatars & Privacy Controls
require_once __DIR__ . '/../config/portal_access.php';
erp_portal_require_role($pdo, 'admin', 'website_settings');

require_once __DIR__ . '/../config/website_settings.php';
require_once __DIR__ . '/../config/website_templates.php';
require_once __DIR__ . '/../config/avatar_helpers.php';
require_once __DIR__ . '/../config/html_security.php';
ws_ensure_schema($pdo);
$wt_state = wt_resolve_state($pdo);
$ws_can_edit = function_exists('perm_action_allowed') ? perm_action_allowed($pdo, 'website_settings', 'edit') : true;

$ws_msg = $_SESSION['ws_msg'] ?? '';
$ws_err = $_SESSION['ws_err'] ?? '';
unset($_SESSION['ws_msg'], $_SESSION['ws_err']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_website_template'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ws_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } elseif (!$ws_can_edit) {
        $_SESSION['ws_err'] = 'আপনার ওয়েবসাইট টেম্পলেট পরিবর্তন করার অনুমতি নেই।';
    } else {
        $actor = (string) ($_SESSION['admin_user'] ?? ($_SESSION['username'] ?? 'admin'));
        $res = wt_apply_school_choice($pdo, $_POST, null, $actor);
        if (empty($res['ok'])) {
            $_SESSION['ws_err'] = $res['error'] ?? 'Website template is locked.';
        } else {
            $newSt = $res['state'];
            sec_log_activity($pdo, 'Website', 'Update', "Website Template ও Theme Baker আপডেট করা হয়েছে ({$newSt['active_theme']} / {$newSt['active_palette']})");
            $_SESSION['ws_msg'] = !empty($res['locked_after'])
                ? 'Website template & Theme Baker saved and automatically locked!'
                : 'Website template & Theme Baker সফলভাবে সেভ হয়েছে!';
        }
    }
    header('Location: index.php?page=website_settings');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_website_settings'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['ws_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=website_settings');
        exit();
    }

    $logo_shape = trim((string) ($_POST['logo_shape'] ?? 'auto'));
    if (!array_key_exists($logo_shape, ws_logo_shapes())) {
        $logo_shape = 'auto';
    }
    $logo_height = max(40, min(100, (int) ($_POST['logo_height'] ?? 64)));
    $logo_bg = trim((string) ($_POST['logo_bg'] ?? 'transparent'));
    if (!array_key_exists($logo_bg, ws_logo_bgs())) {
        $logo_bg = 'transparent';
    }

    $currentWs = ws_get($pdo);
    $presentFields = (isset($_POST['ws_present_fields']) && is_array($_POST['ws_present_fields']))
        ? array_flip(array_map('strval', $_POST['ws_present_fields']))
        : null;

    $bools = [
        'show_teachers_page', 'show_teachers_home', 'show_type_teachers', 'show_type_staffs',
        'show_type_directors', 'show_type_committee', 'show_section_filter',
        'show_emp_photo', 'show_emp_name', 'show_emp_designation', 'show_emp_department',
        'show_emp_qualification', 'show_emp_mobile', 'show_emp_email', 'show_emp_address',
        'show_emp_blood_group', 'show_emp_joining_date',
        'show_count_home', 'show_video_home', 'show_gallery_home',
        'show_notices_home', 'show_events_home', 'show_edu_links_home',
    ];
    $vals = [];
    foreach ($bools as $bk) {
        if ($presentFields !== null && !isset($presentFields[$bk])) {
            $vals[$bk] = !empty($currentWs[$bk]) ? 1 : 0;
        } else {
            $vals[$bk] = isset($_POST[$bk]) ? 1 : 0;
        }
    }

    if ($presentFields !== null && !isset($presentFields['breaking_news_position']) && !isset($_POST['breaking_news_position'])) {
        $breaking_pos = (($currentWs['breaking_news_position'] ?? 'above_hero') === 'below_hero') ? 'below_hero' : 'above_hero';
    } else {
        $breaking_pos = (($_POST['breaking_news_position'] ?? 'above_hero') === 'below_hero') ? 'below_hero' : 'above_hero';
    }
    $custom_pass  = ($presentFields !== null && !isset($presentFields['custom_pass_rate']) && !isset($_POST['custom_pass_rate']))
        ? mb_substr(trim((string) ($currentWs['custom_pass_rate'] ?? '')), 0, 30)
        : mb_substr(trim((string) ($_POST['custom_pass_rate'] ?? '')), 0, 30);
    $founded_year = ($presentFields !== null && !isset($presentFields['founded_year']) && !isset($_POST['founded_year']))
        ? mb_substr(trim((string) ($currentWs['founded_year'] ?? '')), 0, 20)
        : mb_substr(trim((string) ($_POST['founded_year'] ?? '')), 0, 20);
    if ($presentFields !== null && !isset($presentFields['eiin_portal_url']) && !isset($_POST['eiin_portal_url'])) {
        $eiin_raw = trim((string) ($currentWs['eiin_portal_url'] ?? ''));
    } else {
        $eiin_raw = trim((string) ($_POST['eiin_portal_url'] ?? ''));
    }
    $eiin_url     = $eiin_raw !== '' ? erp_safe_url($eiin_raw, false) : '';

    if ($eiin_raw !== '' && $eiin_url === '') {
        $_SESSION['ws_err'] = 'EIIN / Board Portal Link-এ বৈধ http:// বা https:// URL দিন।';
        header('Location: index.php?page=website_settings');
        exit();
    }

    try {
        $pdo->prepare("UPDATE institute_settings SET logo_shape = ?, logo_height = ?, logo_bg = ? WHERE id = 1")
            ->execute([$logo_shape, $logo_height, $logo_bg]);

        $sets = [];
        $args = [];
        foreach ($vals as $col => $v) {
            $sets[] = "{$col} = ?";
            $args[] = $v;
        }
        $sets[] = "breaking_news_position = ?";
        $args[] = $breaking_pos;
        $sets[] = "custom_pass_rate = ?";
        $args[] = $custom_pass !== '' ? $custom_pass : null;
        $sets[] = "founded_year = ?";
        $args[] = $founded_year !== '' ? $founded_year : null;
        $sets[] = "eiin_portal_url = ?";
        $args[] = $eiin_url !== '' ? $eiin_url : null;

        // Smart Avatars & Directory Split Mode (preserve existing values on legacy POSTs omitting these fields)
        if (isset($_POST['avatar_settings_submitted']) || isset($_POST['avatar_preset']) || isset($_POST['avatar_mode']) || isset($_POST['directory_split_mode'])) {
            $currentWs = ws_get($pdo);
            $avPreset = trim((string) ($_POST['avatar_preset'] ?? $currentWs['avatar_preset']));
            if (!array_key_exists($avPreset, av_presets())) {
                $avPreset = 'general';
            }
            $avMode = trim((string) ($_POST['avatar_mode'] ?? $currentWs['avatar_mode']));
            if (!array_key_exists($avMode, av_modes())) {
                $avMode = 'serial';
            }
            $dirSplit = trim((string) ($_POST['directory_split_mode'] ?? $currentWs['directory_split_mode']));
            if (!in_array($dirSplit, ['template', 'split', 'unified'], true)) {
                $dirSplit = 'template';
            }

            $cat = av_catalog();
            $malePoolPost = $_POST['avatar_male_pool'] ?? null;
            $femalePoolPost = $_POST['avatar_female_pool'] ?? null;
            if (isset($_POST['avatar_settings_submitted']) || is_array($malePoolPost)) {
                $mIds = array_values(array_filter(av_parse_pool_ids($malePoolPost ?? []), fn($id) => ($cat[$id]['gender'] ?? '') === 'Male'));
                $malePoolStr = implode(',', $mIds);
            } else {
                // Switching preset cleanly resets stale pool unless explicitly submitted
                $malePoolStr = ($avPreset === $currentWs['avatar_preset']) ? $currentWs['avatar_male_pool'] : '';
            }
            if (isset($_POST['avatar_settings_submitted']) || is_array($femalePoolPost)) {
                $fIds = array_values(array_filter(av_parse_pool_ids($femalePoolPost ?? []), fn($id) => ($cat[$id]['gender'] ?? '') === 'Female'));
                $femalePoolStr = implode(',', $fIds);
            } else {
                $femalePoolStr = ($avPreset === $currentWs['avatar_preset']) ? $currentWs['avatar_female_pool'] : '';
            }

            $sets[] = "avatar_preset = ?";
            $args[] = $avPreset;
            $sets[] = "avatar_mode = ?";
            $args[] = $avMode;
            $sets[] = "avatar_male_pool = ?";
            $args[] = $malePoolStr;
            $sets[] = "avatar_female_pool = ?";
            $args[] = $femalePoolStr;
            $sets[] = "directory_split_mode = ?";
            $args[] = $dirSplit;
        }

        $pdo->prepare("UPDATE website_settings SET " . implode(', ', $sets) . " WHERE id = 1")->execute($args);

        $syncPayload = $vals;
        $syncPayload['breaking_news_position'] = $breaking_pos;
        ws_sync_to_sms($pdo, $syncPayload);

        sec_log_activity($pdo, 'Website', 'Update', "Website Settings আপডেট করা হয়েছে (Logo: {$logo_shape})");
        $_SESSION['ws_msg'] = 'Website Settings সফলভাবে সেভ হয়েছে!';

        if (isset($_POST['website_theme']) || isset($_POST['website_palette']) || isset($_POST['website_primary_color']) || isset($_POST['website_accent_color'])) {
            if (!empty($wt_state['is_locked'])) {
                $attemptedChange = (isset($_POST['website_theme']) && wt_normalize_theme($_POST['website_theme']) !== $wt_state['active_theme'])
                    || (isset($_POST['website_palette']) && trim((string) $_POST['website_palette']) !== $wt_state['active_palette']);
                if ($attemptedChange) {
                    $_SESSION['ws_err'] = $wt_state['lock_reason'] === 'master_locked'
                        ? 'Website template & color theme locked by Super Admin. Contact platform support to re-enable. Other settings were saved.'
                        : 'Website template & color theme locked after selection. Contact platform support to re-enable. Other settings were saved.';
                }
            } else {
                $actor = (string) ($_SESSION['admin_user'] ?? ($_SESSION['username'] ?? 'admin'));
                wt_apply_school_choice($pdo, $_POST, null, $actor);
            }
        }
    } catch (Throwable $e) {
        error_log('website_settings save failed: ' . $e->getMessage());
        $_SESSION['ws_err'] = 'সেটিংস সেভ করতে সমস্যা হয়েছে।';
    }

    header('Location: index.php?page=website_settings');
    exit();
}

$ws = ws_get($pdo);
$inst = $pdo->query("SELECT institute_name, logo_path FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: ['institute_name' => 'Your School Name', 'logo_path' => ''];
$logoPreviewUrl = !empty($inst['logo_path']) ? '../' . ltrim((string) $inst['logo_path'], '/') : '../assets/erp-mark.svg';
if (!is_file(__DIR__ . '/../' . ltrim((string) ($inst['logo_path'] ?? ''), '/')) && is_file(__DIR__ . '/../logo.png')) {
    $logoPreviewUrl = '../logo.png';
}

$av_catalog = av_catalog();
$av_presets = av_presets();
$av_modes   = av_modes();
$av_cur_preset = $ws['avatar_preset'] ?? 'general';
$av_cur_mode   = $ws['avatar_mode'] ?? 'serial';
$av_cur_male   = av_parse_pool_ids($ws['avatar_male_pool'] ?? '');
if (!$av_cur_male || ($av_cur_preset !== 'custom' && !array_intersect($av_cur_male, $av_presets[$av_cur_preset]['male']))) {
    $av_cur_male = $av_presets[$av_cur_preset]['male'];
}
$av_cur_female = av_parse_pool_ids($ws['avatar_female_pool'] ?? '');
if (!$av_cur_female || ($av_cur_preset !== 'custom' && !array_intersect($av_cur_female, $av_presets[$av_cur_preset]['female']))) {
    $av_cur_female = $av_presets[$av_cur_preset]['female'];
}

function wsv($v): string
{
    return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function ws_switch(string $name, string $label, string $hint, $checked): void
{
    $chk = $checked ? 'checked' : '';
    echo '<div class="form-check form-switch mb-3">'
        . '<input type="hidden" name="ws_present_fields[]" value="' . wsv($name) . '">'
        . '<input class="form-check-input" type="checkbox" role="switch" id="ws_' . wsv($name) . '" name="' . wsv($name) . '" value="1" ' . $chk . '>'
        . '<label class="form-check-label fw-semibold" for="ws_' . wsv($name) . '">' . wsv($label) . '</label>'
        . ($hint !== '' ? '<div class="text-muted small">' . wsv($hint) . '</div>' : '')
        . '</div>';
}
$wt_active = $wt_state['active_theme'] ?? 'E-Learning';
?>

<style>
.ws-av-card {
    border: 2px solid #e2e8f0; border-radius: 10px; padding: 6px; text-align: center; cursor: pointer;
    transition: border-color 0.15s, background 0.15s, transform 0.15s; background: #fff; user-select: none;
}
.ws-av-card:hover { border-color: #0d9488; transform: translateY(-2px); }
.ws-av-card.selected { border-color: #0f766e; background: #f0fdfa; box-shadow: 0 4px 12px rgba(15,118,110,0.14); }
.ws-av-card img { width: 58px; height: 64px; object-fit: contain; margin: 0 auto 4px; display: block; border-radius: 8px; }
</style>

<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-dark"><i class="fa-solid fa-sliders me-2 text-primary"></i>Website Studio — Templates, Theme Baker &amp; Smart Avatars</h4>
            <p class="text-muted small mb-0">এখান থেকে সম্পূর্ণ ওয়েবসাইটের স্ট্রাকচার (Full Website Template), থিম বেকার (রঙ ও লোগো) এবং শিক্ষক/স্টাফদের স্মার্ট জেন্ডার ও মাদ্রাসা অ্যাভাটার নিয়ন্ত্রণ করুন।</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="index.php?page=website_directory" class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-people-group me-1"></i>Teacher &amp; Staff Categories</a>
            <a href="index.php?page=institute" class="btn btn-sm btn-outline-secondary"><i class="fa-solid fa-image me-1"></i>লোগো আপলোড</a>
            <a href="../index.php" target="_blank" class="btn btn-sm btn-primary"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>লাইভ ওয়েবসাইট দেখুন</a>
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-4 pb-2 border-bottom">
        <a href="#wsTemplatesCard" class="btn btn-sm btn-outline-primary rounded-pill"><i class="fa-solid fa-browser me-1"></i>১. Full Website Templates (৬টি সাইট)</a>
        <a href="#wsThemeBakerBox" class="btn btn-sm btn-outline-dark rounded-pill"><i class="fa-solid fa-palette me-1"></i>২. Theme Baker (কালার ও স্টাইল)</a>
        <a href="#wsLogoCard" class="btn btn-sm btn-outline-secondary rounded-pill"><i class="fa-solid fa-shapes me-1"></i>৩. লোগো প্রদর্শন</a>
        <a href="#wsAvatarStudioCard" class="btn btn-sm btn-outline-success rounded-pill"><i class="fa-solid fa-user-astronaut me-1"></i>৪. Smart Avatars (জেন্ডার/মাদ্রাসা)</a>
        <a href="#wsPrivacyCard" class="btn btn-sm btn-outline-info rounded-pill"><i class="fa-solid fa-user-shield me-1"></i>৫. ডিরেক্টরি ও প্রাইভেসি</a>
    </div>

    <?php if ($ws_msg): ?><div class="alert alert-success py-2"><?php echo wsv($ws_msg); ?></div><?php endif; ?>
    <?php if ($ws_err): ?><div class="alert alert-danger py-2"><?php echo wsv($ws_err); ?></div><?php endif; ?>

    <!-- ০. ৬টি ফুল ওয়েবসাইট টেম্পলেট ও থিম বেকার -->
    <?php
        $wt_catalog = wt_catalog();
        $wt_palettes = wt_palettes();
        $wt_locked = !empty($wt_state['is_locked']);
        $wt_dis = ($wt_locked || !$ws_can_edit) ? 'disabled' : '';
    ?>
    <form method="POST" action="index.php?page=website_settings" class="mb-4" id="wsTemplatesCard">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="save_website_template" value="1">
        <div class="card border">
            <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold"><i class="fa-solid fa-layer-group me-2 text-primary"></i>1. Full Website Templates (৬টি সম্পূর্ণ আলাদা ওয়েবসাইট স্ট্রাকচার)</span>
                <span class="badge <?php echo $wt_locked ? 'bg-danger' : ($wt_state['is_demo'] ? 'bg-info text-dark' : 'bg-success'); ?>">
                    <?php echo $wt_locked ? 'Locked' : ($wt_state['is_demo'] ? 'Demo Preview' : 'Unlocked'); ?>
                </span>
            </div>
            <div class="card-body">
                <?php if ($wt_state['is_demo']): ?>
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="fa-solid fa-wand-magic-sparkles me-1"></i>
                        <strong>Demo Mode: previewing all 6 Full Website Templates &amp; Theme Baker palettes.</strong>
                    </div>
                <?php elseif ($wt_locked): ?>
                    <div class="alert alert-warning py-2 small mb-3">
                        <i class="fa-solid fa-lock me-1"></i>
                        <?php if ($wt_state['lock_reason'] === 'master_locked'): ?>
                            <strong>Website template &amp; color theme locked by Super Admin.</strong> Contact platform support to re-enable.
                        <?php else: ?>
                            <strong>Website template &amp; color theme locked after selection.</strong> Contact platform support to re-enable.
                            <?php if ($wt_state['locked_at'] !== ''): ?>
                                <span class="text-muted ms-1">(Locked: <?php echo wsv($wt_state['locked_at']); ?><?php echo $wt_state['locked_by'] !== '' ? ' by ' . wsv($wt_state['locked_by']) : ''; ?>)</span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                <?php elseif ($wt_state['mode'] === 'first_save_lock'): ?>
                    <div class="alert alert-warning py-2 small mb-3">
                        <i class="fa-solid fa-triangle-exclamation me-1"></i>
                        <strong>First-Time Selection:</strong> Once you save your template &amp; color theme, it will automatically lock.
                    </div>
                <?php endif; ?>

                <p class="small text-muted mb-3">প্রতিটি টেমপ্লেট সম্পূর্ণ আলাদা ওয়েবসাইট — আলাদা হেডার, আলাদা ন্যাববার, আলাদা পেজ সেট, এবং আলাদা ফুটারসহ সব পেজে রেন্ডার হয়।</p>

                <div class="row g-3 mb-4">
                    <?php foreach ($wt_catalog as $tKey => $tMeta):
                        $isAct = ($wt_state['active_theme'] === $tKey);
                        $isSplitTpl = (($tMeta['directory_mode'] ?? 'unified') === 'split');
                    ?>
                    <div class="col-md-4 col-sm-6">
                        <label class="card h-100 border-2 <?php echo $isAct ? 'border-primary shadow-sm' : 'border-light-subtle'; ?>" style="cursor:<?php echo $wt_locked ? 'not-allowed' : 'pointer'; ?>; overflow:hidden; opacity:<?php echo ($wt_locked && !$isAct) ? '0.68' : '1'; ?>;">
                            <div style="height:66px; background:<?php echo wsv($tMeta['preview_bg']); ?>; position:relative; padding:10px 12px; color:#fff;">
                                <span class="badge bg-dark bg-opacity-50" style="font-size:10px;"><?php echo wsv($tMeta['badge']); ?></span>
                                <span class="badge <?php echo $isSplitTpl ? 'bg-warning text-dark' : 'bg-light text-dark'; ?> ms-1" style="font-size:9.5px;">
                                    <?php echo $isSplitTpl ? 'Separate Teachers/Staff' : 'Unified Directory'; ?>
                                </span>
                                <?php if ($isAct): ?>
                                    <span class="badge bg-light text-primary position-absolute top-0 end-0 m-2"><i class="fa-solid fa-check"></i> Active</span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body p-2">
                                <div class="form-check mb-1">
                                    <input class="form-check-input" type="radio" name="website_theme" id="ws_tpl_<?php echo wsv(preg_replace('/[^a-z0-9_]/i', '_', $tKey)); ?>" value="<?php echo wsv($tKey); ?>" <?php echo $isAct ? 'checked' : ''; ?> <?php echo $wt_dis; ?>>
                                    <span class="form-check-label fw-bold small text-dark"><?php echo wsv($tMeta['name']); ?></span>
                                </div>
                                <div class="text-muted mb-1" style="font-size:11.5px; line-height:1.35;"><?php echo wsv($tMeta['description']); ?></div>
                                <div class="small text-primary fw-semibold" style="font-size:10.5px;"><i class="fa-solid fa-compass me-1"></i><?php echo wsv($tMeta['nav_style_lbl'] ?? ''); ?></div>
                            </div>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div id="wsThemeBakerBox" class="p-3 rounded border bg-light-subtle mb-3">
                    <h6 class="fw-bold small text-uppercase text-primary mb-2"><i class="fa-solid fa-palette me-1"></i> 2. Theme Baker (থিম বেকার — Brand Color Palette &amp; Custom Hex)</h6>
                    <p class="small text-muted mb-3">যেকোনো ওয়েবসাইট টেমপ্লেটের উপর আপনার প্রতিষ্ঠানের ব্র্যান্ড কালার বা থিম এখান থেকে মিক্স করুন।</p>
                    <div class="row g-2 mb-3">
                        <?php foreach ($wt_palettes as $pKey => $pMeta):
                            $pAct = ($wt_state['active_palette'] === $pKey);
                        ?>
                        <div class="col-md-3 col-sm-6">
                            <label class="d-flex align-items-center gap-2 p-2 border rounded h-100 <?php echo $pAct ? 'border-primary bg-primary bg-opacity-10' : 'bg-white'; ?>" style="cursor:<?php echo $wt_locked ? 'not-allowed' : 'pointer'; ?>;">
                                <input class="form-check-input m-0 ws-pal-radio" type="radio" name="website_palette" value="<?php echo wsv($pKey); ?>" <?php echo $pAct ? 'checked' : ''; ?> <?php echo $wt_dis; ?>>
                                <span class="d-inline-flex gap-1">
                                    <span style="width:14px;height:14px;border-radius:3px;background:<?php echo wsv($pMeta['primary']); ?>;display:inline-block;"></span>
                                    <span style="width:14px;height:14px;border-radius:3px;background:<?php echo wsv($pMeta['accent']); ?>;display:inline-block;"></span>
                                </span>
                                <span class="small fw-semibold text-dark" style="font-size:12px; line-height:1.2;"><?php echo wsv($pMeta['label']); ?></span>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="row g-3 align-items-end" id="wsCustomColorsBox">
                        <div class="col-sm-4">
                            <label class="form-label fw-bold small mb-1">Custom Primary Color</label>
                            <div class="input-group input-group-sm">
                                <input type="color" class="form-control form-control-color" value="<?php echo wsv($wt_state['primary_color'] ?: '#004E54'); ?>" oninput="document.getElementById('wsPrimHex').value=this.value.toUpperCase();" <?php echo $wt_dis; ?>>
                                <input type="text" id="wsPrimHex" name="website_primary_color" class="form-control" value="<?php echo wsv($wt_state['primary_color']); ?>" placeholder="#004E54" <?php echo $wt_dis; ?>>
                            </div>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-bold small mb-1">Custom Accent Color</label>
                            <div class="input-group input-group-sm">
                                <input type="color" class="form-control form-control-color" value="<?php echo wsv($wt_state['accent_color'] ?: '#D97706'); ?>" oninput="document.getElementById('wsAccHex').value=this.value.toUpperCase();" <?php echo $wt_dis; ?>>
                                <input type="text" id="wsAccHex" name="website_accent_color" class="form-control" value="<?php echo wsv($wt_state['accent_color']); ?>" placeholder="#D97706" <?php echo $wt_dis; ?>>
                            </div>
                        </div>
                        <div class="col-sm-4 text-muted small">
                            <strong>Custom Brand Colors</strong> সিলেক্ট করলে আপনার নিজস্ব Primary ও Accent hex কোড কার্যকর হবে।
                        </div>
                    </div>
                </div>

                <?php if (!$wt_locked && $ws_can_edit): ?>
                <button type="submit" class="btn btn-primary fw-bold px-4" style="background-color:#0f766e;border-color:#0f766e;">
                    <i class="fa-solid fa-check-double me-1"></i> Save Template &amp; Theme Baker
                </button>
                <?php endif; ?>
            </div>
        </div>
    </form>

    <form method="POST" action="index.php?page=website_settings">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="save_website_settings" value="1">
        <input type="hidden" name="avatar_settings_submitted" value="1">

        <!-- ৩. লোগো প্রদর্শন ও কাস্টম শেপ -->
        <div class="card border mb-4" id="wsLogoCard">
            <div class="card-header bg-light fw-bold"><i class="fa-solid fa-shapes me-2 text-primary"></i>লোগো প্রদর্শন (Logo Shape &amp; Display)</div>
            <div class="card-body">
                <div class="row g-4 align-items-center">
                    <div class="col-md-4">
                        <label class="form-label fw-bold small">Logo Shape / Style</label>
                        <select name="logo_shape" id="wsLogoShape" class="form-select">
                            <?php foreach (ws_logo_shapes() as $k => $lbl): ?>
                                <option value="<?php echo wsv($k); ?>" <?php echo $ws['logo_shape'] === $k ? 'selected' : ''; ?>><?php echo wsv($lbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">রাউন্ড নয় এমন (আয়তাকার/শিল্ড/ক্রেস্ট) লোগোর জন্য <b>Original Fit</b> বেছে নিন।</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Logo Height (px)</label>
                        <input type="number" name="logo_height" id="wsLogoHeight" class="form-control" min="40" max="100" value="<?php echo (int) $ws['logo_height']; ?>">
                        <div class="form-text">৪০px থেকে ১০০px (ডিফল্ট ৬৪px)</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-bold small">Logo Frame / Background</label>
                        <select name="logo_bg" id="wsLogoBg" class="form-select">
                            <?php foreach (ws_logo_bgs() as $k => $lbl): ?>
                                <option value="<?php echo wsv($k); ?>" <?php echo $ws['logo_bg'] === $k ? 'selected' : ''; ?>><?php echo wsv($lbl); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 text-center">
                        <div class="small text-muted mb-1">লাইভ প্রিভিউ</div>
                        <div class="d-inline-flex align-items-center justify-content-center p-2 border rounded bg-white" style="min-height:84px;min-width:84px;">
                            <img id="wsLogoPreview" src="<?php echo wsv($logoPreviewUrl); ?>" alt="Logo Preview">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ৪. স্মার্ট জেন্ডার ও মাদ্রাসা অ্যাভাটার স্টুডিও -->
        <div class="card border mb-4" id="wsAvatarStudioCard">
            <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold"><i class="fa-solid fa-user-tie me-2 text-success"></i>স্মার্ট অ্যাভাটার কন্ট্রোল (Gender, Hijab &amp; Madrasah Burqa/Niqab CMS)</span>
                <span class="badge bg-success bg-opacity-10 text-success border border-success-subtle">No "MM/MR" Initials</span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">যেসব শিক্ষক বা স্টাফের ছবি আপলোড করা নেই, সেখানে টেক্সট অক্ষরের (<code>MM/MR</code>) বদলে স্বয়ংক্রিয়ভাবে Male/Female ও প্রতিষ্ঠানের ধরন (জেনারেল / ইসলামিক হিজাব / মাদ্রাসা বোরকা-নিকাব) অনুযায়ী ভেক্টর অ্যাভাটার দেখাবে।</p>

                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">প্রতিষ্ঠানের ধরন / অ্যাভাটার প্রিসেট (Avatar Preset)</label>
                        <select name="avatar_preset" id="wsAvatarPreset" class="form-select">
                            <?php foreach ($av_presets as $pk => $pm): ?>
                                <option value="<?php echo wsv($pk); ?>" <?php echo $av_cur_preset === $pk ? 'selected' : ''; ?>><?php echo wsv($pm['label_bn'] . ' — ' . $pm['label']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-bold small">অ্যাভাটার অ্যাসাইনমেন্ট মোড (Assignment Mode)</label>
                        <select name="avatar_mode" id="wsAvatarMode" class="form-select">
                            <?php foreach ($av_modes as $mk => $ml): ?>
                                <option value="<?php echo wsv($mk); ?>" <?php echo $av_cur_mode === $mk ? 'selected' : ''; ?>><?php echo wsv($ml); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-6">
                        <h6 class="fw-bold text-primary mb-2"><i class="fa-solid fa-mars me-1"></i> Male Educator Avatars (পুরুষ শিক্ষক/স্টাফ)</h6>
                        <div class="row g-2" id="wsMaleAvGrid">
                            <?php foreach ($av_catalog as $avId => $av):
                                if ($av['gender'] !== 'Male') continue;
                                $chk = in_array($avId, $av_cur_male, true);
                            ?>
                            <div class="col-4 col-sm-3">
                                <label class="ws-av-card d-block <?php echo $chk ? 'selected' : ''; ?>">
                                    <input type="checkbox" class="form-check-input d-none ws-av-chk" data-gender="male" name="avatar_male_pool[]" value="<?php echo wsv($avId); ?>" <?php echo $chk ? 'checked' : ''; ?>>
                                    <img src="../<?php echo wsv($av['file']); ?>" alt="<?php echo wsv($av['label']); ?>">
                                    <div class="small fw-semibold text-dark" style="font-size:10.5px;line-height:1.2;"><?php echo wsv($av['label_bn']); ?></div>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="col-lg-6">
                        <h6 class="fw-bold text-danger mb-2"><i class="fa-solid fa-venus me-1"></i> Female Educator Avatars (মহিলা / হিজাব / বোরকা-নিকাব)</h6>
                        <div class="row g-2" id="wsFemaleAvGrid">
                            <?php foreach ($av_catalog as $avId => $av):
                                if ($av['gender'] !== 'Female') continue;
                                $chk = in_array($avId, $av_cur_female, true);
                            ?>
                            <div class="col-4 col-sm-3">
                                <label class="ws-av-card d-block <?php echo $chk ? 'selected' : ''; ?>">
                                    <input type="checkbox" class="form-check-input d-none ws-av-chk" data-gender="female" name="avatar_female_pool[]" value="<?php echo wsv($avId); ?>" <?php echo $chk ? 'checked' : ''; ?>>
                                    <img src="../<?php echo wsv($av['file']); ?>" alt="<?php echo wsv($av['label']); ?>">
                                    <div class="small fw-semibold text-dark" style="font-size:10.5px;line-height:1.2;"><?php echo wsv($av['label_bn']); ?></div>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ৫. শিক্ষক, স্টাফ ও কমিটির ডিরেক্টরি ও প্রাইভেসি কন্ট্রোল -->
        <div class="card border mb-4" id="wsPrivacyCard">
            <div class="card-header bg-light fw-bold"><i class="fa-solid fa-user-shield me-2 text-success"></i>শিক্ষক, স্টাফ ও কমিটির ডিরেক্টরি ও প্রাইভেসি কন্ট্রোল</div>
            <div class="card-body">
                <div class="mb-3 pb-3 border-bottom row g-3 align-items-center">
                    <div class="col-md-5">
                        <label class="form-label fw-bold small mb-1">পাবলিক ডিরেক্টরি পেজ স্ট্রাকচার (Teachers vs Staffs)</label>
                        <select name="directory_split_mode" class="form-select form-select-sm">
                            <option value="template" <?php echo ($ws['directory_split_mode'] ?? 'template') === 'template' ? 'selected' : ''; ?>>টেমপ্লেট অনুযায়ী অটো (Polytechnic/Metro/Govt = আলাদা পেজ)</option>
                            <option value="split" <?php echo ($ws['directory_split_mode'] ?? '') === 'split' ? 'selected' : ''; ?>>সবসময় আলাদা পেজ (Teachers, Staffs ও Committee আলাদা)</option>
                            <option value="unified" <?php echo ($ws['directory_split_mode'] ?? '') === 'unified' ? 'selected' : ''; ?>>এক পেজে সমন্বিত ট্যাব (teachers.php)</option>
                        </select>
                    </div>
                    <div class="col-md-7 text-muted small pt-md-3">
                        Polytechnic / College মডেলে Teachers (<code>teachers.php</code>), Officers &amp; Staffs (<code>staffs.php</code>) এবং Committee (<code>committee.php</code>) আলাদা পেজে বিভাগ/পদবি সার্চ ফিল্টারসহ দেখায়।
                    </div>
                </div>

                <div class="row g-4">
                    <div class="col-lg-4 border-end">
                        <h6 class="fw-bold text-primary mb-3">সেকশন ও ক্যাটাগরি</h6>
                        <?php
                        ws_switch('show_teachers_page', 'Teachers & Staffs ডিরেক্টরি পেজ চালু রাখুন', 'teachers.php ও staffs.php পেজে তালিকা দেখাবে', $ws['show_teachers_page']);
                        if (wt_homepage_has($wt_active, 'show_teachers_home')) {
                            ws_switch('show_teachers_home', 'হোমপেজে টিচার্স স্পটলাইট দেখান', 'হোমপেজে বাছাইকৃত শিক্ষক/স্টাফ কার্ড দেখাবে', $ws['show_teachers_home']);
                        }
                        ws_switch('show_type_teachers', 'Teachers দেখান', '', $ws['show_type_teachers']);
                        ws_switch('show_type_staffs', 'Staffs দেখান', '', $ws['show_type_staffs']);
                        ws_switch('show_type_directors', 'Board Of Directors / গভর্নিং বডি দেখান', '', $ws['show_type_directors']);
                        ws_switch('show_type_committee', 'Academic Committee দেখান', '', $ws['show_type_committee']);
                        ws_switch('show_section_filter', 'School / College সেকশন ফিল্টার দেখান', 'প্রতিষ্ঠানে স্কুল ও কলেজ শাখা আলাদা থাকলে চালু করুন', $ws['show_section_filter']);
                        ?>
                    </div>
                    <div class="col-lg-8">
                        <h6 class="fw-bold text-primary mb-2">কোন কোন তথ্য ওয়েবসাইটে শো করবে (বন্ধ করলে HTML সোর্সেও যাবে না)</h6>
                        <p class="text-muted small mb-3">যে তথ্যগুলো প্রতিষ্ঠান প্রকাশ করতে চায় না (যেমন মোবাইল নম্বর, ব্যক্তিগত ঠিকানা, ছবি বা রক্তের গ্রুপ), সেগুলো আনচেক করুন।</p>
                        <div class="row">
                            <div class="col-sm-6">
                                <?php
                                ws_switch('show_emp_photo', 'ছবি (Photo)', 'ছবি না থাকলে বা বন্ধ রাখলে স্মার্ট SVG অ্যাভাটার দেখাবে', $ws['show_emp_photo']);
                                ws_switch('show_emp_name', 'নাম (Name)', '', $ws['show_emp_name']);
                                ws_switch('show_emp_designation', 'পদবি (Designation)', '', $ws['show_emp_designation']);
                                ws_switch('show_emp_department', 'বিষয় / বিভাগ (Major Subject)', '', $ws['show_emp_department']);
                                ws_switch('show_emp_qualification', 'শিক্ষাগত যোগ্যতা (Qualification)', '', $ws['show_emp_qualification']);
                                ?>
                            </div>
                            <div class="col-sm-6">
                                <?php
                                ws_switch('show_emp_mobile', 'মোবাইল নম্বর (Phone / Mobile)', '', $ws['show_emp_mobile']);
                                ws_switch('show_emp_email', 'ইমেইল (Email)', '', $ws['show_emp_email']);
                                ws_switch('show_emp_address', 'বর্তমান ঠিকানা (Address)', '', $ws['show_emp_address']);
                                ws_switch('show_emp_blood_group', 'রক্তের গ্রুপ (Blood Group)', '', $ws['show_emp_blood_group']);
                                ws_switch('show_emp_joining_date', 'যোগদানের তারিখ (Joining Date)', '', $ws['show_emp_joining_date']);
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ৬. হোমপেজ সেকশন ও প্রাতিষ্ঠানিক তথ্য -->
        <div class="card border mb-4" id="wsHomepageSectionsCard">
            <div class="card-header bg-light d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="fw-bold"><i class="fa-solid fa-layer-group me-2 text-info"></i>হোমপেজ সেকশন ও প্রাতিষ্ঠানিক বিবরণ</span>
                <span class="badge bg-info bg-opacity-10 text-dark border border-info-subtle">Active: <?php echo wsv($wt_state['meta']['name'] ?? $wt_active); ?></span>
            </div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <?php if (wt_homepage_has($wt_active, 'show_notices_home')): ?>
                    <div class="col-sm-6 col-lg-4"><?php ws_switch('show_notices_home', 'হোমপেজে নোটিশ সেকশন দেখান', '', $ws['show_notices_home']); ?></div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'show_events_home')): ?>
                    <div class="col-sm-6 col-lg-4"><?php ws_switch('show_events_home', 'হোমপেজে আসন্ন ইভেন্ট দেখান', '', $ws['show_events_home']); ?></div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'show_count_home')): ?>
                    <div class="col-sm-6 col-lg-4"><?php ws_switch('show_count_home', 'হোমপেজে পরিসংখ্যান (Stats) দেখান', '', $ws['show_count_home']); ?></div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'show_edu_links_home')): ?>
                    <div class="col-sm-6 col-lg-4"><?php ws_switch('show_edu_links_home', 'কুইক একাডেমিক সার্ভিস কার্ড দেখান', '', $ws['show_edu_links_home']); ?></div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'show_video_home')): ?>
                    <div class="col-sm-6 col-lg-4"><?php ws_switch('show_video_home', 'ভিডিও ক্লাস সেকশন দেখান', '', $ws['show_video_home']); ?></div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'show_gallery_home')): ?>
                    <div class="col-sm-6 col-lg-4"><?php ws_switch('show_gallery_home', 'ফটো গ্যালারি সেকশন দেখান', '', $ws['show_gallery_home']); ?></div>
                    <?php endif; ?>
                </div>
                <?php
                $has_extra_hp = wt_homepage_has($wt_active, 'breaking_news_position')
                    || wt_homepage_has($wt_active, 'founded_year')
                    || wt_homepage_has($wt_active, 'custom_pass_rate')
                    || wt_homepage_has($wt_active, 'eiin_portal_url');
                if ($has_extra_hp):
                ?>
                <hr>
                <div class="row g-3">
                    <?php if (wt_homepage_has($wt_active, 'breaking_news_position')): ?>
                    <div class="col-md-3">
                        <input type="hidden" name="ws_present_fields[]" value="breaking_news_position">
                        <label class="form-label fw-bold small">Breaking News Position</label>
                        <select name="breaking_news_position" class="form-select">
                            <option value="above_hero" <?php echo $ws['breaking_news_position'] === 'above_hero' ? 'selected' : ''; ?>>হিরো/স্লাইডারের উপরে</option>
                            <option value="below_hero" <?php echo $ws['breaking_news_position'] === 'below_hero' ? 'selected' : ''; ?>>হিরো/স্লাইডারের নিচে</option>
                        </select>
                    </div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'founded_year')): ?>
                    <div class="col-md-3">
                        <input type="hidden" name="ws_present_fields[]" value="founded_year">
                        <label class="form-label fw-bold small">প্রতিষ্ঠাকাল (Founded Year)</label>
                        <input type="text" name="founded_year" class="form-control" placeholder="যেমন: 1995" value="<?php echo wsv($ws['founded_year']); ?>">
                    </div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'custom_pass_rate')): ?>
                    <div class="col-md-3">
                        <input type="hidden" name="ws_present_fields[]" value="custom_pass_rate">
                        <label class="form-label fw-bold small">কাস্টম পাসের হার (ঐচ্ছিক)</label>
                        <input type="text" name="custom_pass_rate" class="form-control" placeholder="খালি রাখলে প্রকাশিত রেজাল্ট থেকে অটো হিসাব" value="<?php echo wsv($ws['custom_pass_rate']); ?>">
                    </div>
                    <?php endif; ?>
                    <?php if (wt_homepage_has($wt_active, 'eiin_portal_url')): ?>
                    <div class="col-md-3">
                        <input type="hidden" name="ws_present_fields[]" value="eiin_portal_url">
                        <label class="form-label fw-bold small">EIIN / Board Portal Link (ঐচ্ছিক)</label>
                        <input type="url" name="eiin_portal_url" class="form-control" placeholder="https://..." value="<?php echo wsv($ws['eiin_portal_url']); ?>">
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($ws_can_edit): ?>
        <button type="submit" class="btn btn-primary px-4 fw-bold" style="background-color:#1e3a8a;border-color:#1e3a8a;">
            <i class="fa-solid fa-floppy-disk me-1"></i> Save Website Settings &amp; Avatars
        </button>
        <?php endif; ?>
    </form>
</div>

<script>
(function () {
    // Logo Live Preview
    var sh = document.getElementById('wsLogoShape');
    var ht = document.getElementById('wsLogoHeight');
    var bg = document.getElementById('wsLogoBg');
    var pv = document.getElementById('wsLogoPreview');
    if (sh && ht && bg && pv) {
        function updatePreview() {
            var shape = sh.value || 'auto';
            var h = Math.max(40, Math.min(100, parseInt(ht.value || '64', 10) || 64));
            var frame = bg.value || 'transparent';
            pv.style.height = h + 'px';
            pv.style.padding = (frame === 'transparent') ? '0' : '4px';
            pv.style.background = (frame === 'white') ? '#ffffff' : (frame === 'soft' ? '#f8fafc' : 'transparent');
            pv.style.border = (frame === 'transparent') ? 'none' : '1px solid #cbd5e1';

            if (shape === 'circle') {
                pv.style.width = h + 'px'; pv.style.borderRadius = '50%'; pv.style.objectFit = 'cover';
            } else if (shape === 'square') {
                pv.style.width = h + 'px'; pv.style.borderRadius = '6px'; pv.style.objectFit = 'contain';
            } else if (shape === 'rounded') {
                pv.style.width = 'auto'; pv.style.maxWidth = (h * 3) + 'px'; pv.style.borderRadius = '10px'; pv.style.objectFit = 'contain';
            } else {
                pv.style.width = 'auto'; pv.style.maxWidth = (h * 3) + 'px'; pv.style.borderRadius = '0'; pv.style.objectFit = 'contain';
            }
        }
        [sh, ht, bg].forEach(function (el) { el.addEventListener('input', updatePreview); el.addEventListener('change', updatePreview); });
        updatePreview();
    }

    // Smart Avatar Studio Preset & Checkbox Sync
    var presetSel = document.getElementById('wsAvatarPreset');
    var presetPools = <?php echo json_encode($av_presets, JSON_UNESCAPED_UNICODE); ?>;
    var chks = document.querySelectorAll('.ws-av-chk');

    function refreshAvCardStates() {
        chks.forEach(function (c) {
            var card = c.closest('.ws-av-card');
            if (card) card.classList.toggle('selected', c.checked);
        });
    }

    chks.forEach(function (c) {
        c.addEventListener('change', function () {
            if (presetSel && presetSel.value !== 'custom') {
                presetSel.value = 'custom';
            }
            refreshAvCardStates();
        });
    });

    if (presetSel) {
        presetSel.addEventListener('change', function () {
            var k = presetSel.value;
            var def = presetPools[k];
            if (!def) return;
            var allowed = (def.male || []).concat(def.female || []);
            chks.forEach(function (c) {
                c.checked = allowed.indexOf(c.value) !== -1;
            });
            refreshAvCardStates();
        });
    }
    refreshAvCardStates();
})();
</script>
