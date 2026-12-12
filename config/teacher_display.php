<?php
/**
 * config/teacher_display.php
 * -----------------------------------------------------------
 * ওয়েবসাইটে (হোমপেজ index.php + teachers.php + staffs.php + committee.php) Teacher/Staff/Committee দেখানোর কমন কোড।
 * Website Module > Website Settings থেকে প্রতিটি ফিল্ড, ক্যাটাগরি এবং স্মার্ট SVG অ্যাভাটার নিয়ন্ত্রণযোগ্য।
 */

require_once __DIR__ . '/avatar_helpers.php';

const TD_ORDER_BY = "FIELD(e.type, 'Board Of Directors', 'Academic Committee', 'Teachers', 'Staffs'), (e.`rank` IS NULL OR e.`rank` = 0), e.`rank` ASC, e.name ASC";

function td_sections_of(array $t): array
{
    $s = trim((string) ($t['section_level'] ?? ''));
    if ($s === 'Both') return ['school', 'college'];
    if ($s === 'School') return ['school'];
    if ($s === 'College') return ['college'];
    // section_level ফাঁকা (পুরনো ডেটা) হলে স্কুল/কলেজ উভয় শাখাতেই দেখাবে যাতে হারিয়ে না যায়
    return ['school', 'college'];
}

function td_role_slug(string $type): string
{
    return match ($type) {
        'Teachers' => 'teacher',
        'Staffs' => 'staff',
        'Board Of Directors' => 'director',
        'Academic Committee' => 'committee',
        default => 'staff',
    };
}

function td_role_label(string $type): string
{
    $isEn = function_exists('current_lang') && current_lang() === 'en';
    return match ($type) {
        'Teachers' => $isEn ? 'Teacher' : 'শিক্ষক',
        'Staffs' => $isEn ? 'Staff' : 'স্টাফ',
        'Board Of Directors' => $isEn ? 'Governing Body' : 'গভর্নিং বডি',
        'Academic Committee' => $isEn ? 'Academic Committee' : 'একাডেমিক কমিটি',
        default => $type,
    };
}

function td_initials(string $name): string
{
    $clean = trim(preg_replace('/\(.*?\)/u', '', $name));
    $parts = preg_split('/[\s&,\-]+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $out = '';
    foreach ($parts as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
        if (mb_strlen($out) >= 2) break;
    }
    return $out !== '' ? $out : 'TR';
}

function td_card(array $t, array $o, bool $with_badge): string
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $role = td_role_slug((string) ($t['type'] ?? 'Teachers'));
    $secs = trim((string) ($t['section_level'] ?? '')) !== '' ? td_sections_of($t) : [];
    $showPhoto  = $o['show_photo'] ?? true;
    $showName   = $o['show_name'] ?? true;
    $showDesg   = $o['show_designation'] ?? true;
    $showDept   = $o['show_department'] ?? false;
    $showQual   = $o['show_qualification'] ?? false;
    $showMob    = $o['show_mobile'] ?? false;
    $showEmail  = $o['show_email'] ?? false;
    $showAddr   = $o['show_address'] ?? false;
    $showBlood  = $o['show_blood_group'] ?? false;
    $showJoin   = $o['show_joining_date'] ?? false;

    $rawName = (string) ($t['name'] ?? '');
    $ws = is_array($o['ws'] ?? null) ? $o['ws'] : ['avatar_preset' => 'general', 'avatar_mode' => 'serial'];
    $av = av_resolve_photo($t, $ws, (bool) $showPhoto);
    $avatarMode = (string) ($o['avatar_mode'] ?? ($ws['avatar_mode'] ?? 'serial'));

    $branchAttr = $h((string) ($t['branch_id'] ?? ''));
    $desigRaw   = trim((string) ($t['designation_title'] ?? ''));
    $deptRaw    = trim((string) ($t['major_subject'] ?? ''));
    $desigAttr  = $h(mb_strtolower($desigRaw, 'UTF-8'));
    $deptAttr   = $h(mb_strtolower($deptRaw, 'UTF-8'));
    $searchBlob = $h(mb_strtolower(trim($rawName . ' ' . $desigRaw . ' ' . $deptRaw . ' ' . ($t['qualification'] ?? '')), 'UTF-8'));
    $altLabel   = ($showName && $rawName !== '') ? $rawName : td_role_label((string) ($t['type'] ?? 'Teachers'));
    $wrapClass  = 'td-avatar-wrap' . (!$showPhoto ? ' td-avatar-compact' : '') . (!empty($av['is_avatar']) ? ' is-svg-avatar' : '');
    $poolAttr   = ($avatarMode === 'auto_rotate' && !empty($av['is_avatar']) && count($av['pool']) > 1)
        ? ' data-av-pool="' . $h(json_encode(array_values($av['pool']))) . '"'
        : '';

    $out = '<div class="teacher-card" data-role="' . $role . '" data-branch="' . $branchAttr . '" data-desig="' . $desigAttr . '" data-dept="' . $deptAttr . '" data-gender="' . $h(strtolower($av['gender'])) . '" data-search="' . $searchBlob . '">';
    $out .= '<div class="' . $wrapClass . '"><img src="' . $h($av['src']) . '" alt="' . $h($altLabel) . '"' . $poolAttr . ' onerror="this.onerror=null;this.src=\'' . $h($av['fallback']) . '\';"></div>';

    if ($showName && $rawName !== '') {
        $out .= '<h5>' . $h($rawName) . '</h5>';
    }
    if ($showDesg && $desigRaw !== '') {
        $out .= '<p class="designation">' . $h($desigRaw) . '</p>';
    }
    if ($showDept && $deptRaw !== '') {
        $out .= '<p class="teacher-dept"><i class="fa-solid fa-book-open"></i> ' . $h($deptRaw) . '</p>';
    }
    if ($showQual && !empty($t['qualification'])) {
        $out .= '<p class="teacher-qual"><i class="fa-solid fa-graduation-cap"></i> ' . $h($t['qualification']) . '</p>';
    }
    if ($with_badge && $secs) {
        $lbl = count($secs) === 2 ? t('sec_school_branch') . ' + ' . t('sec_college_branch')
            : ($secs[0] === 'school' ? t('sec_school_branch') : t('sec_college_branch'));
        $out .= '<p class="teacher-meta"><span class="sec-badge">' . $h($lbl) . '</span></p>';
    }
    if ($showMob && !empty($t['mobile'])) {
        $out .= '<p class="teacher-meta"><i class="fa-solid fa-phone"></i> <a href="tel:' . $h($t['mobile']) . '">' . $h($t['mobile']) . '</a></p>';
    }
    if ($showEmail && !empty($t['email'])) {
        $out .= '<p class="teacher-meta"><i class="fa-solid fa-envelope"></i> <a href="mailto:' . $h($t['email']) . '">' . $h($t['email']) . '</a></p>';
    }
    if ($showAddr && !empty($t['present_address'])) {
        $out .= '<p class="teacher-meta"><i class="fa-solid fa-location-dot"></i> ' . $h($t['present_address']) . '</p>';
    }
    if ($showBlood && !empty($t['blood_group'])) {
        $out .= '<p class="teacher-meta"><i class="fa-solid fa-droplet"></i> ' . $h($t['blood_group']) . '</p>';
    }
    if ($showJoin && !empty($t['joining_date'])) {
        $out .= '<p class="teacher-meta"><i class="fa-regular fa-calendar"></i> ' . $h($t['joining_date']) . '</p>';
    }
    return $out . '</div>';
}

/** পলিটেকনিক-স্টাইল ডিপার্টমেন্ট, পদবি, ব্রাঞ্চ ও সার্চ ফিল্টার বার */
function td_polytechnic_filter_bar(array $items, array $branches = [], array $opts = []): string
{
    $h = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $depts = [];
    $desigs = [];
    foreach ($items as $it) {
        $dpt = trim((string) ($it['major_subject'] ?? ''));
        if ($dpt !== '') {
            $depts[mb_strtolower($dpt, 'UTF-8')] = $dpt;
        }
        $dsg = trim((string) ($it['designation_title'] ?? ''));
        if ($dsg !== '') {
            $desigs[mb_strtolower($dsg, 'UTF-8')] = $dsg;
        }
    }
    asort($depts, SORT_NATURAL | SORT_FLAG_CASE);
    asort($desigs, SORT_NATURAL | SORT_FLAG_CASE);

    $allDeptLbl  = function_exists('t') ? t('all_departments') : 'All Departments / Subjects';
    $allDesigLbl = function_exists('t') ? t('all_designations') : 'All Designations';
    $searchPh    = function_exists('t') ? (t('search_btn') . '...') : 'Search...';
    $showDeptSel = $opts['show_dept'] ?? true;

    $html = '<div class="pub-filter-bar td-poly-filter">';
    $html .= '<input type="search" id="tdSearchInput" class="pub-input" style="flex:1.4;min-width:200px;" placeholder="' . $h($searchPh) . '" oninput="window.__tdApplyFilters && window.__tdApplyFilters()">';
    if ($showDeptSel && $depts) {
        $html .= '<select id="tdDeptSelect" class="pub-select" onchange="window.__tdApplyFilters && window.__tdApplyFilters()">';
        $html .= '<option value="">' . $h($allDeptLbl) . '</option>';
        foreach ($depts as $k => $lbl) {
            $html .= '<option value="' . $h($k) . '">' . $h($lbl) . '</option>';
        }
        $html .= '</select>';
    }
    if ($desigs) {
        $html .= '<select id="tdDesigSelect" class="pub-select" onchange="window.__tdApplyFilters && window.__tdApplyFilters()">';
        $html .= '<option value="">' . $h($allDesigLbl) . '</option>';
        foreach ($desigs as $k => $lbl) {
            $html .= '<option value="' . $h($k) . '">' . $h($lbl) . '</option>';
        }
        $html .= '</select>';
    }
    if (count($branches) > 1) {
        $html .= '<select id="tdBranchSelect" class="pub-select" onchange="window.__tdApplyFilters && window.__tdApplyFilters()">';
        $html .= '<option value="">' . $h(function_exists('t') ? t('all_branch') : 'All Branches') . '</option>';
        foreach ($branches as $br) {
            $html .= '<option value="' . (int) $br['id'] . '">' . $h($br['branch_name']) . '</option>';
        }
        $html .= '</select>';
    }
    $html .= '<button type="button" class="pub-btn pub-btn-outline" style="padding:8px 14px;" onclick="window.__tdResetFilters && window.__tdResetFilters()"><i class="fa-solid fa-rotate-left"></i></button>';
    $html .= '</div>';
    return $html;
}

/** ফিল্টার বাটনের সারি */
function td_filters(array $o): string
{
    $init = $o['init_section'] ?? 'all';
    if (!empty($o['section_mode'])) {
        $b = fn($key, $label) => '<button type="button" class="filter-btn' . ($init === $key ? ' active' : '') . '" onclick="tdFilter(\'' . $key . '\', this)">' . htmlspecialchars($label) . '</button>';
        return '<div class="teacher-filter-btns">' . $b('all', t('filter_all')) . $b('school', t('sec_school_branch')) . $b('college', t('sec_college_branch')) . '</div>';
    }
    $b = fn($key, $label) => '<button type="button" class="filter-btn' . ($key === 'all' ? ' active' : '') . '" onclick="tdFilter(\'' . $key . '\', this)">' . htmlspecialchars($label) . '</button>';
    $btns = $b('all', t('filter_all'));
    if ($o['show_teachers'] ?? true) $btns .= $b('teacher', t('filter_teacher'));
    if ($o['show_staffs'] ?? true) $btns .= $b('staff', t('filter_staff'));
    if (!empty($o['has_directors'])) $btns .= $b('director', td_role_label('Board Of Directors'));
    if (!empty($o['has_committee'])) $btns .= $b('committee', td_role_label('Academic Committee'));
    return '<div class="teacher-filter-btns">' . $btns . '</div>';
}

function td_render_categorized(array $list, array $o, bool $with_badge, string $id = ''): string
{
    $empty = '<div class="tl-empty" style="grid-column:1/-1;text-align:center;color:#94a3b8;">' . htmlspecialchars(t('no_teacher_staff')) . '</div>';
    if (!$list) {
        return '<div class="teachers-grid"' . ($id ? ' id="' . $id . '"' : '') . '>' . $empty . '</div>';
    }
    $hasCats = false;
    foreach ($list as $t) {
        if (!empty($t['website_category_id']) && trim((string) ($t['category_name'] ?? '')) !== '') {
            $hasCats = true;
            break;
        }
    }
    if (!$hasCats) {
        $html = '<div class="teachers-grid"' . ($id ? ' id="' . $id . '"' : '') . '>';
        foreach ($list as $t) $html .= td_card($t, $o, $with_badge);
        return $html . '</div>';
    }

    $groups = [];
    foreach ($list as $idx => $t) {
        $cid = (!empty($t['website_category_id']) && trim((string) ($t['category_name'] ?? '')) !== '')
            ? (int) $t['website_category_id']
            : 0;
        if (!isset($groups[$cid])) {
            $groups[$cid] = [
                'id'         => $cid,
                'sort_order' => $cid > 0 ? (int) ($t['category_sort_order'] ?? 9999) : 999999,
                'name'       => (string) ($t['category_name'] ?? ''),
                'name_bn'    => (string) ($t['category_name_bn'] ?? ''),
                'layout'     => (string) ($t['category_layout'] ?? 'grid'),
                'items'      => [],
            ];
        }
        $t['_orig_idx'] = $idx;
        $groups[$cid]['items'][] = $t;
    }

    uasort($groups, function (array $a, array $b): int {
        return ($a['sort_order'] <=> $b['sort_order']) ?: ($a['id'] <=> $b['id']);
    });

    $isBn = function_exists('current_lang') && current_lang() === 'bn';
    $out = '<div class="td-categorized-wrap"' . ($id ? ' id="' . $id . '"' : '') . '>';
    foreach ($groups as $g) {
        usort($g['items'], function (array $a, array $b): int {
            $ao = (int) ($a['website_cat_order'] ?? 0);
            $bo = (int) ($b['website_cat_order'] ?? 0);
            $ac = $ao > 0 ? 0 : 1;
            $bc = $bo > 0 ? 0 : 1;
            return ($ac <=> $bc) ?: ($ao <=> $bo) ?: ($a['_orig_idx'] <=> $b['_orig_idx']);
        });
        $title = $g['id'] > 0
            ? (($isBn && trim($g['name_bn']) !== '') ? $g['name_bn'] : $g['name'])
            : ($isBn ? 'অন্যান্য সদস্যবৃন্দ' : 'Other Members');
        $gridCls = 'teachers-grid' . ($g['layout'] === 'spotlight' ? ' td-spotlight-row' : '');
        $out .= '<section class="td-cat-section" data-cat-id="' . (int) $g['id'] . '">';
        $out .= '<h4 class="td-cat-title">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h4>';
        $out .= '<div class="' . $gridCls . '">';
        foreach ($g['items'] as $t) {
            $out .= td_card($t, $o, $with_badge);
        }
        $out .= '</div></section>';
    }
    return $out . '</div>';
}

/** গ্রিড(গুলো) + JS */
function td_grids(array $teachers, array $o): string
{
    av_reset_serial();
    $limit = (int) ($o['limit'] ?? 0);
    $cut = fn(array $a) => $limit > 0 ? array_slice($a, 0, $limit) : $a;
    $empty = '<div class="tl-empty" style="grid-column:1/-1;text-align:center;color:#94a3b8;">' . htmlspecialchars(t('no_teacher_staff')) . '</div>';
    $grid = function (array $list, string $id = '') use ($o, $cut, $limit, $empty) {
        $list = $cut($list);
        if ($limit === 0) {
            return td_render_categorized($list, $o, !empty($o['section_mode']), $id);
        }
        $html = '<div class="teachers-grid"' . ($id ? ' id="' . $id . '"' : '') . '>';
        foreach ($list as $t) $html .= td_card($t, $o, !empty($o['section_mode']));
        return $html . ($list ? '' : $empty) . '</div>';
    };

    if (empty($o['section_mode'])) {
        return '<div id="tdFlat">' . $grid($teachers, 'teachersGrid') . '</div>' . td_script(false, 'all');
    }

    $out = '<div class="td-panel" data-panel="all"' . (($o['init_section'] ?? 'all') === 'all' ? '' : ' style="display:none"') . '>' . $grid($teachers, 'teachersGrid') . '</div>';
    foreach (['school' => 'sec_school_branch', 'college' => 'sec_college_branch'] as $key => $lbl) {
        $in = array_values(array_filter($teachers, fn($t) => in_array($key, td_sections_of($t), true)));
        $tch = array_values(array_filter($in, fn($t) => ($t['type'] ?? '') === 'Teachers'));
        $stf = array_values(array_filter($in, fn($t) => ($t['type'] ?? '') === 'Staffs'));
        $dir = array_values(array_filter($in, fn($t) => in_array(($t['type'] ?? ''), ['Board Of Directors', 'Academic Committee'], true)));
        $out .= '<div class="td-panel" data-panel="' . $key . '"' . (($o['init_section'] ?? 'all') === $key ? '' : ' style="display:none"') . '>';
        if (!$in) {
            $out .= $empty;
        } else {
            if ($tch) $out .= '<h4 class="td-group-title">' . htmlspecialchars(t('filter_teacher')) . '</h4>' . $grid($tch);
            if ($stf) $out .= '<h4 class="td-group-title">' . htmlspecialchars(t('filter_staff')) . '</h4>' . $grid($stf);
            if ($dir) $out .= '<h4 class="td-group-title">' . htmlspecialchars(td_role_label('Board Of Directors')) . '</h4>' . $grid($dir);
        }
        $out .= '</div>';
    }
    return $out . td_script(true, $o['init_section'] ?? 'all');
}

function td_script(bool $section_mode, string $init): string
{
    return '<script>
    window.__tdRole = "all";
    window.__tdApplyFilters = function () {
        var q = (document.getElementById("tdSearchInput")?.value || "").toLowerCase().trim();
        var br = document.getElementById("tdBranchSelect")?.value || "";
        var desig = (document.getElementById("tdDesigSelect")?.value || "").toLowerCase().trim();
        var dept = (document.getElementById("tdDeptSelect")?.value || "").toLowerCase().trim();
        var role = window.__tdRole || "all";
        document.querySelectorAll(".teacher-card").forEach(function (c) {
            var okRole = (role === "all" || c.getAttribute("data-role") === role);
            var okBranch = (!br || c.getAttribute("data-branch") === br);
            var okDesig = (!desig || (c.getAttribute("data-desig") || "") === desig);
            var okDept = (!dept || (c.getAttribute("data-dept") || "") === dept);
            var okQ = (!q || (c.getAttribute("data-search") || "").indexOf(q) !== -1);
            c.style.display = (okRole && okBranch && okDesig && okDept && okQ) ? "" : "none";
        });
        document.querySelectorAll(".td-cat-section").forEach(function (sec) {
            var cards = sec.querySelectorAll(".teacher-card");
            var anyVis = false;
            cards.forEach(function (c) { if (c.style.display !== "none") anyVis = true; });
            sec.style.display = anyVis ? "" : "none";
        });
    };
    window.__tdResetFilters = function () {
        ["tdSearchInput", "tdBranchSelect", "tdDesigSelect", "tdDeptSelect"].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.value = "";
        });
        window.__tdApplyFilters();
    };
    function tdFilter(key, btn) {
        document.querySelectorAll(".teacher-filter-btns .filter-btn").forEach(function (b) { b.classList.remove("active"); });
        if (btn) btn.classList.add("active");
        ' . ($section_mode ? '
        document.querySelectorAll(".td-panel").forEach(function (p) { p.style.display = p.getAttribute("data-panel") === key ? "" : "none"; });
        var more = document.getElementById("tdSeeAll");
        if (more) more.href = "teachers.php" + (key === "all" ? "" : "?section=" + key);
        window.__tdApplyFilters();
        ' : '
        window.__tdRole = key;
        window.__tdApplyFilters();
        ') . '
    }
    </script>
    <style>
    .td-group-title { margin: 18px 0 10px; font-size: 16px; font-weight: 700; color: #0f2942; border-left: 4px solid #0d9488; padding-left: 10px; }
    .td-cat-section { margin: 22px 0 28px; }
    .td-cat-title { margin: 0 0 14px; font-size: 17px; font-weight: 800; color: #0f2942; border-left: 4px solid #0d9488; padding: 2px 0 2px 12px; display: flex; align-items: center; gap: 8px; }
    .teachers-grid.td-spotlight-row { display: flex; flex-wrap: wrap; justify-content: center; gap: 22px; }
    .teachers-grid.td-spotlight-row .teacher-card { flex: 0 1 285px; max-width: 300px; border-top: 3px solid #0d9488; box-shadow: 0 8px 24px rgba(15,41,66,0.08); }
    @media (max-width: 640px) { .teachers-grid.td-spotlight-row .teacher-card { flex: 1 1 100%; max-width: 100%; } }
    .td-panel .teachers-grid { margin-bottom: 8px; }
    .td-avatar-wrap { width: 100%; height: 185px; border-radius: 10px; overflow: hidden; margin-bottom: 12px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; }
    .td-avatar-wrap.td-avatar-compact { height: 128px; background: linear-gradient(135deg, #e0f2fe, #ecfdf5); }
    .td-avatar-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .td-avatar-wrap.is-svg-avatar img { object-fit: contain; object-position: center bottom; background: transparent; }
    .teacher-dept, .teacher-qual { font-size: 12px; color: #0f766e; font-weight: 600; margin: 4px 0 0; }
    .teacher-card .teacher-meta a { color: inherit; text-decoration: none; }
    .teacher-card .teacher-meta a:hover { text-decoration: underline; }
    @media (max-width: 768px) { .td-avatar-wrap { height: 128px; } .td-avatar-wrap.td-avatar-compact { height: 92px; } }
    </style>';
}

/** website_settings + fetched employees থেকে td_card/td_filters/td_grids-এর অপশন অ্যারে তৈরি করে */
function td_options_from_ws(array $ws, array $teachers, array $extra = []): array
{
    $has_directors = false;
    $has_committee = false;
    foreach ($teachers as $t) {
        if (($t['type'] ?? '') === 'Board Of Directors') $has_directors = true;
        if (($t['type'] ?? '') === 'Academic Committee') $has_committee = true;
    }
    return array_merge([
        'ws'                 => $ws,
        'avatar_mode'        => $ws['avatar_mode'] ?? 'serial',
        'show_photo'         => !empty($ws['show_emp_photo']),
        'show_name'          => !empty($ws['show_emp_name']),
        'show_designation'   => !empty($ws['show_emp_designation']),
        'show_department'    => !empty($ws['show_emp_department']),
        'show_qualification' => !empty($ws['show_emp_qualification']),
        'show_mobile'        => !empty($ws['show_emp_mobile']),
        'show_email'         => !empty($ws['show_emp_email']),
        'show_address'       => !empty($ws['show_emp_address']),
        'show_blood_group'   => !empty($ws['show_emp_blood_group']),
        'show_joining_date'  => !empty($ws['show_emp_joining_date']),
        'section_mode'       => !empty($ws['show_section_filter']),
        'show_teachers'      => !empty($ws['show_type_teachers']),
        'show_staffs'        => !empty($ws['show_type_staffs']),
        'has_directors'      => $has_directors && !empty($ws['show_type_directors']),
        'has_committee'      => $has_committee && !empty($ws['show_type_committee']),
    ], $extra);
}
