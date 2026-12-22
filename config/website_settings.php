<?php
/**
 * config/website_settings.php
 * -----------------------------------------------------------
 * পাবলিক ওয়েবসাইটের কেন্দ্রীয় CMS সেটিংস ইঞ্জিন:
 *  - লোগোর আকার ও রেন্ডারিং স্টাইল (auto / rounded / circle / square + height + bg)
 *  - শিক্ষক, স্টাফ, বোর্ড অব ডিরেক্টরস ও একাডেমিক কমিটির দৃশ্যমানতা এবং
 *    প্রতিটি ফিল্ডের (ছবি, নাম, পদবি, বিষয়, যোগ্যতা, মোবাইল, ইমেইল, ঠিকানা, ব্লাড গ্রুপ, যোগদান তারিখ)
 *    প্রাইভেসি কন্ট্রোল (বন্ধ থাকলে HTML-এই রেন্ডার হবে না)
 *  - হোমপেজ সেকশন টগল ও প্রাতিষ্ঠানিক তথ্য (Founded Year, EIIN Portal Link, Custom Pass Rate)
 */

require_once __DIR__ . '/avatar_helpers.php';
require_once __DIR__ . '/website_directory_categories.php';

if (!function_exists('ws_e')) {
    function ws_e($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

function ws_logo_shapes(): array
{
    return [
        'auto'    => 'স্বাভাবিক / Original Fit (আয়তাকার ও কাস্টম লোগোর জন্য সেরা)',
        'rounded' => 'Rounded Box (হালকা গোল কোণা)',
        'square'  => 'Square Box (চৌকো ফ্রেম)',
        'circle'  => 'Circular / Round (বৃত্তাকার)',
    ];
}

function ws_logo_bgs(): array
{
    return [
        'transparent' => 'স্বচ্ছ (কোনো ব্যাকগ্রাউন্ড নেই)',
        'white'       => 'সাদা কার্ড (হালকা বর্ডারসহ)',
        'soft'        => 'হালকা টিল/স্লেট ফ্রেম',
    ];
}

function ws_defaults(): array
{
    return [
        'logo_shape'             => 'auto',
        'logo_height'            => 64,
        'logo_bg'                => 'transparent',
        'show_teachers_page'     => 1,
        'show_teachers_home'     => 1,
        'show_type_teachers'     => 1,
        'show_type_staffs'       => 1,
        'show_type_directors'    => 1,
        'show_type_committee'    => 1,
        'show_section_filter'    => 0,
        'show_emp_photo'         => 1,
        'show_emp_name'          => 1,
        'show_emp_designation'   => 1,
        'show_emp_department'    => 1,
        'show_emp_qualification' => 1,
        'show_emp_mobile'        => 1,
        'show_emp_email'         => 1,
        'show_emp_address'       => 0,
        'show_emp_blood_group'   => 0,
        'show_emp_joining_date'  => 0,
        'show_count_home'        => 1,
        'show_video_home'        => 1,
        'show_gallery_home'      => 1,
        'show_notices_home'      => 1,
        'show_events_home'       => 1,
        'show_edu_links_home'    => 1,
        'breaking_news_position' => 'above_hero',
        'custom_pass_rate'       => '',
        'founded_year'           => '',
        'eiin_portal_url'        => '',
        'avatar_preset'          => 'general',
        'avatar_mode'            => 'serial',
        'avatar_male_pool'       => '',
        'avatar_female_pool'     => '',
        'directory_split_mode'   => 'template',
    ];
}

function ws_ensure_schema(PDO $pdo): void
{
    static $done = [];
    $dbKey = spl_object_id($pdo) . ':' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if (isset($done[$dbKey])) {
        return;
    }

    try {
        $instCols = $pdo->query("SHOW COLUMNS FROM institute_settings")->fetchAll(PDO::FETCH_COLUMN);
        $instAlter = [
            'logo_shape'  => "ALTER TABLE institute_settings ADD COLUMN logo_shape VARCHAR(20) NOT NULL DEFAULT 'auto'",
            'logo_height' => "ALTER TABLE institute_settings ADD COLUMN logo_height INT NOT NULL DEFAULT 64",
            'logo_bg'     => "ALTER TABLE institute_settings ADD COLUMN logo_bg VARCHAR(20) NOT NULL DEFAULT 'transparent'",
        ];
        foreach ($instAlter as $col => $ddl) {
            if (!in_array($col, $instCols, true)) {
                try { $pdo->exec($ddl); } catch (Throwable $e) {}
            }
        }
    } catch (Throwable $e) {
        // institute_settings না থাকলে চুপচাপ স্কিপ
    }

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS website_settings (
                id INT PRIMARY KEY,
                show_teachers_page TINYINT(1) NOT NULL DEFAULT 1,
                show_teachers_home TINYINT(1) NOT NULL DEFAULT 1,
                show_type_teachers TINYINT(1) NOT NULL DEFAULT 1,
                show_type_staffs TINYINT(1) NOT NULL DEFAULT 1,
                show_type_directors TINYINT(1) NOT NULL DEFAULT 1,
                show_type_committee TINYINT(1) NOT NULL DEFAULT 1,
                show_section_filter TINYINT(1) NOT NULL DEFAULT 0,
                show_emp_photo TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_name TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_designation TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_department TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_qualification TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_mobile TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_email TINYINT(1) NOT NULL DEFAULT 1,
                show_emp_address TINYINT(1) NOT NULL DEFAULT 0,
                show_emp_blood_group TINYINT(1) NOT NULL DEFAULT 0,
                show_emp_joining_date TINYINT(1) NOT NULL DEFAULT 0,
                show_count_home TINYINT(1) NOT NULL DEFAULT 1,
                show_video_home TINYINT(1) NOT NULL DEFAULT 1,
                show_gallery_home TINYINT(1) NOT NULL DEFAULT 1,
                show_notices_home TINYINT(1) NOT NULL DEFAULT 1,
                show_events_home TINYINT(1) NOT NULL DEFAULT 1,
                show_edu_links_home TINYINT(1) NOT NULL DEFAULT 1,
                breaking_news_position VARCHAR(20) NOT NULL DEFAULT 'above_hero',
                custom_pass_rate VARCHAR(30) NULL,
                founded_year VARCHAR(20) NULL,
                eiin_portal_url VARCHAR(255) NULL,
                avatar_preset VARCHAR(30) NOT NULL DEFAULT 'general',
                avatar_mode VARCHAR(30) NOT NULL DEFAULT 'serial',
                avatar_male_pool TEXT NULL,
                avatar_female_pool TEXT NULL,
                directory_split_mode VARCHAR(20) NOT NULL DEFAULT 'template',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $wsCols = $pdo->query("SHOW COLUMNS FROM website_settings")->fetchAll(PDO::FETCH_COLUMN);
        $wsAlter = [
            'avatar_preset'        => "ALTER TABLE website_settings ADD COLUMN avatar_preset VARCHAR(30) NOT NULL DEFAULT 'general'",
            'avatar_mode'          => "ALTER TABLE website_settings ADD COLUMN avatar_mode VARCHAR(30) NOT NULL DEFAULT 'serial'",
            'avatar_male_pool'     => "ALTER TABLE website_settings ADD COLUMN avatar_male_pool TEXT NULL",
            'avatar_female_pool'   => "ALTER TABLE website_settings ADD COLUMN avatar_female_pool TEXT NULL",
            'directory_split_mode' => "ALTER TABLE website_settings ADD COLUMN directory_split_mode VARCHAR(20) NOT NULL DEFAULT 'template'",
        ];
        foreach ($wsAlter as $col => $ddl) {
            if (!in_array($col, $wsCols, true)) {
                try { $pdo->exec($ddl); } catch (Throwable $e) {}
            }
        }

        $exists = (int) $pdo->query("SELECT COUNT(*) FROM website_settings WHERE id = 1")->fetchColumn();
        if ($exists === 0) {
            $sms = [];
            try {
                $sms = $pdo->query("SELECT * FROM sms_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
            } catch (Throwable $e) {
                $sms = [];
            }
            $st = $pdo->prepare(
                "INSERT INTO website_settings (
                    id, show_teachers_page, show_teachers_home, show_section_filter,
                    show_emp_mobile, show_emp_email, show_emp_address,
                    show_count_home, show_video_home, show_gallery_home,
                    show_notices_home, show_events_home, show_edu_links_home,
                    breaking_news_position
                ) VALUES (1, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $st->execute([
                isset($sms['show_teachers_home']) ? (int) (bool) $sms['show_teachers_home'] : 1,
                isset($sms['show_section_filter']) ? (int) (bool) $sms['show_section_filter'] : 0,
                isset($sms['show_teachers_mobile']) ? (int) (bool) $sms['show_teachers_mobile'] : 1,
                isset($sms['show_teachers_email']) ? (int) (bool) $sms['show_teachers_email'] : 1,
                isset($sms['show_teachers_address']) ? (int) (bool) $sms['show_teachers_address'] : 1,
                isset($sms['show_count_home']) ? (int) (bool) $sms['show_count_home'] : 1,
                isset($sms['show_video_home']) ? (int) (bool) $sms['show_video_home'] : 1,
                isset($sms['show_gallery_home']) ? (int) (bool) $sms['show_gallery_home'] : 1,
                isset($sms['show_notices_home']) ? (int) (bool) $sms['show_notices_home'] : 1,
                isset($sms['show_events_home']) ? (int) (bool) $sms['show_events_home'] : 1,
                isset($sms['show_edu_links_home']) ? (int) (bool) $sms['show_edu_links_home'] : 1,
                (($sms['breaking_news_position'] ?? 'above_hero') === 'below_hero') ? 'below_hero' : 'above_hero',
            ]);
        }
    } catch (Throwable $e) {
        error_log('ws_ensure_schema error: ' . $e->getMessage());
    }

    wdc_ensure_schema($pdo);
    $done[$dbKey] = true;
}

function ws_get(PDO $pdo): array
{
    ws_ensure_schema($pdo);
    $d = ws_defaults();

    try {
        $wsRow = $pdo->query("SELECT * FROM website_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        if (is_array($wsRow)) {
            foreach ($wsRow as $k => $v) {
                if (array_key_exists($k, $d)) {
                    $d[$k] = $v ?? $d[$k];
                }
            }
        }
    } catch (Throwable $e) {}

    try {
        $instRow = $pdo->query("SELECT logo_shape, logo_height, logo_bg FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        if (is_array($instRow)) {
            $shape = trim((string) ($instRow['logo_shape'] ?? 'auto'));
            if (array_key_exists($shape, ws_logo_shapes())) {
                $d['logo_shape'] = $shape;
            }
            $lh = (int) ($instRow['logo_height'] ?? 64);
            $d['logo_height'] = max(40, min(100, $lh > 0 ? $lh : 64));
            $lbg = trim((string) ($instRow['logo_bg'] ?? 'transparent'));
            if (array_key_exists($lbg, ws_logo_bgs())) {
                $d['logo_bg'] = $lbg;
            }
        }
    } catch (Throwable $e) {}

    foreach ($d as $k => $v) {
        if (str_starts_with($k, 'show_')) {
            $d[$k] = (int) (bool) $v;
        }
    }
    $d['breaking_news_position'] = ($d['breaking_news_position'] === 'below_hero') ? 'below_hero' : 'above_hero';
    $d['custom_pass_rate'] = trim((string) $d['custom_pass_rate']);
    $d['founded_year'] = trim((string) $d['founded_year']);
    $d['eiin_portal_url'] = trim((string) $d['eiin_portal_url']);
    $d['avatar_preset'] = array_key_exists((string) $d['avatar_preset'], av_presets()) ? (string) $d['avatar_preset'] : 'general';
    $d['avatar_mode'] = array_key_exists((string) $d['avatar_mode'], av_modes()) ? (string) $d['avatar_mode'] : 'serial';
    $d['avatar_male_pool'] = trim((string) ($d['avatar_male_pool'] ?? ''));
    $d['avatar_female_pool'] = trim((string) ($d['avatar_female_pool'] ?? ''));
    $d['directory_split_mode'] = in_array((string) ($d['directory_split_mode'] ?? 'template'), ['template', 'split', 'unified'], true)
        ? (string) $d['directory_split_mode'] : 'template';

    return $d;
}

/** Home Page Settings (sms_settings) থেকে সেভ করলে website_settings আপডেট রাখা */
function ws_sync_from_sms(PDO $pdo, array $post): void
{
    ws_ensure_schema($pdo);
    try {
        $st = $pdo->prepare(
            "UPDATE website_settings SET
                show_teachers_home = ?,
                show_section_filter = ?,
                show_emp_mobile = ?,
                show_emp_email = ?,
                show_emp_address = ?,
                show_count_home = ?,
                show_video_home = ?,
                show_gallery_home = ?,
                show_notices_home = ?,
                show_events_home = ?,
                show_edu_links_home = ?,
                breaking_news_position = ?
             WHERE id = 1"
        );
        $st->execute([
            isset($post['show_teachers_home']) ? 1 : 0,
            isset($post['show_section_filter']) ? 1 : 0,
            isset($post['show_teachers_mobile']) ? 1 : 0,
            isset($post['show_teachers_email']) ? 1 : 0,
            isset($post['show_teachers_address']) ? 1 : 0,
            isset($post['show_count_home']) ? 1 : 0,
            isset($post['show_video_home']) ? 1 : 0,
            isset($post['show_gallery_home']) ? 1 : 0,
            isset($post['show_notices_home']) ? 1 : 0,
            isset($post['show_events_home']) ? 1 : 0,
            isset($post['show_edu_links_home']) ? 1 : 0,
            (($post['breaking_news_position'] ?? 'above_hero') === 'below_hero') ? 'below_hero' : 'above_hero',
        ]);
    } catch (Throwable $e) {
        error_log('ws_sync_from_sms failed: ' . $e->getMessage());
    }
}

/** website_settings থেকে সেভ করলে পুরনো sms_settings-ও সিঙ্ক রাখা */
function ws_sync_to_sms(PDO $pdo, array $ws): void
{
    try {
        $st = $pdo->prepare(
            "UPDATE sms_settings SET
                show_teachers_home = ?,
                show_section_filter = ?,
                show_teachers_mobile = ?,
                show_teachers_email = ?,
                show_teachers_address = ?,
                show_count_home = ?,
                show_video_home = ?,
                show_gallery_home = ?,
                show_notices_home = ?,
                show_events_home = ?,
                show_edu_links_home = ?,
                breaking_news_position = ?
             WHERE id = 1"
        );
        $st->execute([
            (int) $ws['show_teachers_home'],
            (int) $ws['show_section_filter'],
            (int) $ws['show_emp_mobile'],
            (int) $ws['show_emp_email'],
            (int) $ws['show_emp_address'],
            (int) $ws['show_count_home'],
            (int) $ws['show_video_home'],
            (int) $ws['show_gallery_home'],
            (int) $ws['show_notices_home'],
            (int) $ws['show_events_home'],
            (int) $ws['show_edu_links_home'],
            $ws['breaking_news_position'] === 'below_hero' ? 'below_hero' : 'above_hero',
        ]);
    } catch (Throwable $e) {
        error_log('ws_sync_to_sms failed: ' . $e->getMessage());
    }
}

/** নির্বাচিত logo_shape + logo_height + logo_bg অনুযায়ী CSS */
function ws_logo_css(array $ws): string
{
    $shape = $ws['logo_shape'] ?? 'auto';
    $h = max(40, min(100, (int) ($ws['logo_height'] ?? 64)));
    $bg = $ws['logo_bg'] ?? 'transparent';

    $bgCss = 'background: transparent; border: none; padding: 0;';
    if ($bg === 'white') {
        $bgCss = 'background: #ffffff; border: 1px solid #e2e8f0; padding: 4px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);';
    } elseif ($bg === 'soft') {
        $bgCss = 'background: #f8fafc; border: 1px solid #cbd5e1; padding: 4px;';
    }

    if ($shape === 'circle') {
        $shapeCss = "width: {$h}px; height: {$h}px; border-radius: 50%; object-fit: cover;";
    } elseif ($shape === 'square') {
        $shapeCss = "width: {$h}px; height: {$h}px; border-radius: 6px; object-fit: contain;";
    } elseif ($shape === 'rounded') {
        $shapeCss = "height: {$h}px; width: auto; max-width: " . ($h * 3) . "px; border-radius: 10px; object-fit: contain;";
    } else {
        // auto: প্রকৃত অনুপাত ঠিক রেখে ক্লিপ না করে রেন্ডার
        $shapeCss = "height: {$h}px; width: auto; max-width: " . ($h * 3) . "px; border-radius: 0; object-fit: contain;";
    }

    $mobH = max(36, min(52, (int) round($h * 0.72)));
    $mobCss = ($shape === 'circle' || $shape === 'square')
        ? "width: {$mobH}px; height: {$mobH}px;"
        : "height: {$mobH}px; width: auto; max-width: " . ($mobH * 3) . "px;";

    return "
    .site-logo, .ws-logo {
        display: block; flex-shrink: 0; transition: transform 0.25s ease;
        {$shapeCss}
        {$bgCss}
    }
    .site-logo:hover, .ws-logo:hover { transform: scale(1.03); }
    @media screen and (max-width: 991.98px) {
        .site-logo, .ws-logo { {$mobCss} }
    }";
}

function ws_initials(string $name): string
{
    $clean = trim(preg_replace('/\(.*?\)/u', '', $name));
    $parts = preg_split('/[\s&,\-]+/u', $clean, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $out = '';
    foreach ($parts as $p) {
        $out .= mb_strtoupper(mb_substr($p, 0, 1));
        if (mb_strlen($out) >= 2) {
            break;
        }
    }
    return $out !== '' ? $out : 'EM';
}

/**
 * পাবলিক ওয়েবসাইটের জন্য সক্রিয় শিক্ষক, স্টাফ ও কমিটির তালিকা —
 * CMS-এ যে ক্যাটাগরি ও যে যে ফিল্ড চালু আছে, সার্ভার থেকেই শুধু সেগুলোই রিটার্ন করে।
 */
function ws_query_public_employees(PDO $pdo, array $ws, ?int $branch_id = null, ?array $only_types = null): array
{
    $enabledTypes = [];
    if (!empty($ws['show_type_teachers'])) { $enabledTypes[] = 'Teachers'; }
    if (!empty($ws['show_type_staffs'])) { $enabledTypes[] = 'Staffs'; }
    if (!empty($ws['show_type_directors'])) { $enabledTypes[] = 'Board Of Directors'; }
    if (!empty($ws['show_type_committee'])) { $enabledTypes[] = 'Academic Committee'; }
    if ($only_types !== null) {
        $enabledTypes = array_values(array_intersect($enabledTypes, $only_types));
    }
    if (!$enabledTypes) {
        return [];
    }

    try {
        if ($pdo->query("SHOW TABLES LIKE 'employees'")->fetch() && !$pdo->query("SHOW COLUMNS FROM employees LIKE 'section_level'")->fetch()) {
            $pdo->exec("ALTER TABLE employees ADD COLUMN section_level VARCHAR(10) NULL");
        }
    } catch (Throwable $e) {}

    try {
        $in = implode(',', array_fill(0, count($enabledTypes), '?'));
        $params = $enabledTypes;
        $branchSql = '';
        if ($branch_id !== null && $branch_id > 0) {
            $branchSql = " AND (e.branch_id = ? OR e.branch_id IS NULL)";
            $params[] = $branch_id;
        }
        $hasEdu = (bool) $pdo->query("SHOW TABLES LIKE 'employee_educations'")->fetch();
        $hasBranches = (bool) $pdo->query("SHOW TABLES LIKE 'branches'")->fetch();

        $eduJoin = $hasEdu
            ? "LEFT JOIN (SELECT employee_id, GROUP_CONCAT(DISTINCT NULLIF(TRIM(degree), '') ORDER BY id ASC SEPARATOR ', ') AS edu_degrees FROM employee_educations GROUP BY employee_id) ed ON ed.employee_id = e.id"
            : "";
        $eduCol = $hasEdu ? "ed.edu_degrees" : "NULL AS edu_degrees";
        $brJoin = $hasBranches ? "LEFT JOIN branches br ON br.id = e.branch_id" : "";
        $brCol = $hasBranches ? "br.branch_name AS branch_name" : "NULL AS branch_name";

        $sql = "SELECT e.id, e.name, e.gender, e.mobile, e.email, e.present_address, e.photo_path, e.type, e.section_level,
                       e.major_subject, e.extra_qualification, e.blood_group, e.joining_date, e.branch_id,
                       e.website_category_id, e.website_cat_order,
                       wc.category_name, wc.category_name_bn, wc.layout_style AS category_layout, wc.sort_order AS category_sort_order,
                       d.title AS designation_title, {$eduCol}, {$brCol}
                FROM employees e
                LEFT JOIN designations d ON d.id = e.designation_id
                LEFT JOIN website_staff_categories wc ON wc.id = e.website_category_id AND wc.is_active = 1
                {$eduJoin}
                {$brJoin}
                WHERE e.status = 'Active' AND e.is_current = 1 AND e.type IN ({$in}) {$branchSql}
                ORDER BY (wc.id IS NULL), wc.sort_order ASC, wc.id ASC,
                         (e.website_cat_order IS NULL OR e.website_cat_order = 0), e.website_cat_order ASC,
                         FIELD(e.type, 'Board Of Directors', 'Academic Committee', 'Teachers', 'Staffs'),
                         (e.`rank` IS NULL OR e.`rank` = 0), e.`rank` ASC, e.name ASC";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return [];
    }

    // প্রাইভেসি ফিল্ড স্যানিটাইজেশন — বন্ধ করা ফিল্ডগুলোর ডেটা সার্ভার থেকেই বাদ দেওয়া
    $showName  = !empty($ws['show_emp_name']);
    $showPhoto = !empty($ws['show_emp_photo']);
    $showDesg  = !empty($ws['show_emp_designation']);
    $showDept  = !empty($ws['show_emp_department']);
    $showQual  = !empty($ws['show_emp_qualification']);
    $showMob   = !empty($ws['show_emp_mobile']);
    $showEmail = !empty($ws['show_emp_email']);
    $showAddr  = !empty($ws['show_emp_address']);
    $showBlood = !empty($ws['show_emp_blood_group']);
    $showJoin  = !empty($ws['show_emp_joining_date']);

    $out = [];
    foreach ($rows as $r) {
        $qual = trim((string) ($r['extra_qualification'] ?? ''));
        $eduDeg = trim((string) ($r['edu_degrees'] ?? ''));
        $fullQual = trim($eduDeg . ($eduDeg && $qual ? ' · ' : '') . $qual);
        $resolvedGender = av_detect_gender([
            'gender' => $r['gender'] ?? '',
            'name' => $r['name'] ?? '',
            'designation_title' => $r['designation_title'] ?? '',
        ]);

        $out[] = [
            'id'                => (int) $r['id'],
            'type'              => $r['type'],
            'section_level'     => $r['section_level'] ?? '',
            'branch_id'         => $r['branch_id'] !== null ? (int) $r['branch_id'] : null,
            'branch_name'       => $r['branch_name'] ?? '',
            'gender'            => $resolvedGender,
            'name'              => $showName ? (string) $r['name'] : '',
            'photo_path'        => $showPhoto ? (string) ($r['photo_path'] ?? '') : '',
            'designation_title' => $showDesg ? (string) ($r['designation_title'] ?? '') : '',
            'major_subject'     => $showDept ? (string) ($r['major_subject'] ?? '') : '',
            'qualification'     => $showQual ? $fullQual : '',
            'mobile'            => $showMob ? (string) ($r['mobile'] ?? '') : '',
            'email'             => $showEmail ? (string) ($r['email'] ?? '') : '',
            'present_address'   => $showAddr ? (string) ($r['present_address'] ?? '') : '',
            'blood_group'         => $showBlood ? (string) ($r['blood_group'] ?? '') : '',
            'joining_date'        => $showJoin ? (string) ($r['joining_date'] ?? '') : '',
            'website_category_id' => !empty($r['website_category_id']) ? (int) $r['website_category_id'] : 0,
            'website_cat_order'   => !empty($r['website_cat_order']) ? (int) $r['website_cat_order'] : 0,
            'category_name'       => (string) ($r['category_name'] ?? ''),
            'category_name_bn'    => (string) ($r['category_name_bn'] ?? ''),
            'category_layout'     => (string) ($r['category_layout'] ?? 'grid'),
            'category_sort_order' => !empty($r['category_sort_order']) ? (int) $r['category_sort_order'] : 9999,
        ];
    }
    return $out;
}
