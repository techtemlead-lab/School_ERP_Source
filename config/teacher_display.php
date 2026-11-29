<?php
/**
 * config/teacher_display.php
 * -----------------------------------------------------------
 * ওয়েবসাইটে (হোমপেজ index.php + teachers.php) Teacher/Staff/Committee দেখানোর কমন কোড।
 * Website Module > Website Settings থেকে প্রতিটি ফিল্ড ও ক্যাটাগরি নিয়ন্ত্রণযোগ্য।
 */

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
    $initials = td_initials($rawName !== '' ? $rawName : td_role_label((string) ($t['type'] ?? 'Teachers')));
    $photo = $showPhoto ? trim((string) ($t['photo_path'] ?? '')) : '';

    $branchAttr = $h((string) ($t['branch_id'] ?? ''));
    $searchBlob = $h(mb_strtolower(trim($rawName . ' ' . ($t['designation_title'] ?? '') . ' ' . ($t['major_subject'] ?? '') . ' ' . ($t['qualification'] ?? ''))));

    $out = '<div class="teacher-card" data-role="' . $role . '" data-branch="' . $branchAttr . '" data-search="' . $searchBlob . '">';
    if ($showPhoto) {
        if ($photo !== '') {
            $out .= '<div class="td-avatar-wrap"><img src="' . $h($photo) . '" alt="' . $h($showName ? $rawName : 'Staff Photo') . '" onerror="this.style.display=\'none\';if(this.nextElementSibling)this.nextElementSibling.style.display=\'flex\';"><div class="td-avatar-fallback" style="display:none;">' . $h($initials) . '</div></div>';
        } else {
            $out .= '<div class="td-avatar-wrap"><div class="td-avatar-fallback">' . $h($initials) . '</div></div>';
        }
    } else {
        $out .= '<div class="td-avatar-wrap td-avatar-compact"><div class="td-avatar-fallback">' . $h($initials) . '</div></div>';
    }

    if ($showName && $rawName !== '') {
        $out .= '<h5>' . $h($rawName) . '</h5>';
    }
    if ($showDesg && !empty($t['designation_title'])) {
        $out .= '<p class="designation">' . $h($t['designation_title']) . '</p>';
    }
    if ($showDept && !empty($t['major_subject'])) {
        $out .= '<p class="teacher-dept"><i class="fa-solid fa-book-open"></i> ' . $h($t['major_subject']) . '</p>';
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

/** গ্রিড(গুলো) + JS */
function td_grids(array $teachers, array $o): string
{
    $limit = (int) ($o['limit'] ?? 0);
    $cut = fn(array $a) => $limit > 0 ? array_slice($a, 0, $limit) : $a;
    $empty = '<div class="tl-empty" style="grid-column:1/-1;text-align:center;color:#94a3b8;">' . htmlspecialchars(t('no_teacher_staff')) . '</div>';
    $grid = function (array $list, string $id = '') use ($o, $cut, $empty) {
        $list = $cut($list);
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
        var role = window.__tdRole || "all";
        document.querySelectorAll(".teacher-card").forEach(function (c) {
            var okRole = (role === "all" || c.getAttribute("data-role") === role);
            var okBranch = (!br || c.getAttribute("data-branch") === br);
            var okQ = (!q || (c.getAttribute("data-search") || "").indexOf(q) !== -1);
            c.style.display = (okRole && okBranch && okQ) ? "" : "none";
        });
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
    .td-panel .teachers-grid { margin-bottom: 8px; }
    .td-avatar-wrap { width: 100%; height: 185px; border-radius: 8px; overflow: hidden; margin-bottom: 12px; background: #f1f5f9; display: flex; align-items: center; justify-content: center; }
    .td-avatar-wrap.td-avatar-compact { height: 92px; background: linear-gradient(135deg, #e0f2fe, #ecfdf5); }
    .td-avatar-wrap img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .td-avatar-fallback { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 30px; font-weight: 800; color: #0f2942; background: linear-gradient(135deg, #dbeafe, #ccfbf1); letter-spacing: 1px; }
    .teacher-dept, .teacher-qual { font-size: 12px; color: #0f766e; font-weight: 600; margin: 4px 0 0; }
    .teacher-card .teacher-meta a { color: inherit; text-decoration: none; }
    .teacher-card .teacher-meta a:hover { text-decoration: underline; }
    @media (max-width: 768px) { .td-avatar-wrap { height: 110px; } .td-avatar-wrap.td-avatar-compact { height: 68px; } .td-avatar-fallback { font-size: 20px; } }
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
