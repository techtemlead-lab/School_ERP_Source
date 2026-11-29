<?php
/**
 * config/website_templates.php
 * -----------------------------------------------------------
 * 6 Public Website Templates + 8 Color Palettes + Lock Policy Engine.
 * Supports:
 *  - E-Learning (classic institutional default)
 *  - Standard (VNSC / Rajuk / Notre Dame / Ideal inspired structured academic portal)
 *  - International (ISD / UWCSEA / Tanglin / Eton / Exeter inspired editorial campus)
 *  - Metro (Harrow / Raffles / Dulwich / Glenrich inspired compact magazine & dock)
 *  - Vibrant (Geelong Grammar / DPS STS / Scholastica inspired dynamic bento showcase)
 *  - Govt Theme-1 (National Govt Portal Standard / website_theme_govt1.php)
 */

require_once __DIR__ . '/school_policy.php';

if (!function_exists('wt_catalog')) {
    function wt_catalog(): array
    {
        return [
            'E-Learning' => [
                'key'             => 'E-Learning',
                'name'            => 'E-Learning Digital Academy',
                'tagline'         => 'Digital Academy & Interactive Portal',
                'badge'           => 'Classic Full Site',
                'description'     => 'Traditional top utility strip + crest bar + classic multi-link navbar, full-width hero slider, video lessons, unified staff directory, and 4-column dark footer.',
                'layout_file'     => null, // Native E-Learning homepage in index.php
                'header_shell'    => 'default',
                'footer_shell'    => 'default',
                'directory_mode'  => 'unified',
                'default_palette' => 'default',
                'preview_bg'      => 'linear-gradient(135deg, #004e54 0%, #0f766e 60%, #d97706 100%)',
                'nav_style_lbl'   => 'Top Bar + Brand Crest + Horizontal Menu',
                'page_set_lbl'    => 'Full Standard Pages (About, Why Choose, Unified Teachers, Videos, Careers)',
                'features'        => ['sliders', 'ticker', 'about', 'why_choose', 'messages', 'menus', 'notices', 'events', 'news', 'gallery', 'albums', 'facilities', 'downloads', 'board_results', 'careers', 'useful_links', 'social', 'inquiries', 'videos', 'stats'],
            ],
            'Standard' => [
                'key'             => 'Standard',
                'name'            => 'Polytechnic & Heritage College',
                'tagline'         => 'Institutional Mega-Menu & Separate Directories',
                'badge'           => 'Polytechnic / College',
                'description'     => 'Grand institutional banner header, deep-primary mega-navbar with SEPARATE Teachers & Officers/Staffs & Governing Body pages, Academic Wings, Notice/Tender dock & structured 4-col footer.',
                'layout_file'     => 'templates/home_standard.php',
                'header_shell'    => 'standard',
                'footer_shell'    => 'standard',
                'directory_mode'  => 'split',
                'default_palette' => 'emerald_navy',
                'preview_bg'      => 'linear-gradient(135deg, #065f46 0%, #0f172a 75%, #ca8a04 100%)',
                'nav_style_lbl'   => 'Institutional Crest Banner + Mega-Dropdown Nav',
                'page_set_lbl'    => 'Separate Teachers / Officers & Staffs / Committee, Departments, Syllabus, Notices',
                'features'        => ['sliders', 'ticker', 'about', 'why_choose', 'messages', 'menus', 'notices', 'events', 'news', 'gallery', 'albums', 'facilities', 'downloads', 'board_results', 'careers', 'useful_links', 'social', 'inquiries', 'stats'],
            ],
            'International' => [
                'key'             => 'International',
                'name'            => 'International IB / Cambridge Campus',
                'tagline'         => 'Minimalist Glassmorphic Editorial Website',
                'badge'           => 'Global Editorial',
                'description'     => 'Ultra-clean single-tier glass navbar & editorial magazine header (NO breaking news ticker, NO cluttered About Us/Career links) — focuses on Philosophy, Learning Pathways, Faculty & Campus Life.',
                'layout_file'     => 'templates/home_international.php',
                'header_shell'    => 'international',
                'footer_shell'    => 'international',
                'directory_mode'  => 'unified',
                'default_palette' => 'oxford_gold',
                'preview_bg'      => 'linear-gradient(135deg, #0f172a 0%, #1e3a8a 60%, #b45309 100%)',
                'nav_style_lbl'   => 'Minimalist Glass Bar + Editorial Split Footer',
                'page_set_lbl'    => 'Curated Editorial (Pathways, Faculty, Campus Life, Events, Results — No Ticker/Careers)',
                'features'        => ['sliders', 'messages', 'notices', 'events', 'gallery', 'albums', 'facilities', 'downloads', 'social', 'inquiries', 'videos', 'stats'],
            ],
            'Metro' => [
                'key'             => 'Metro',
                'name'            => 'Metro Tech & Urban Institute',
                'tagline'         => 'Dual-Deck Command Header & Search Dock',
                'badge'           => 'Urban Tech',
                'description'     => 'Dark command-deck top bar with portal chips + compact sticky navbar with inline notice search & separate Faculty / Staffs directories, tabbed Action Dock & modern split footer.',
                'layout_file'     => 'templates/home_metro.php',
                'header_shell'    => 'metro',
                'footer_shell'    => 'metro',
                'directory_mode'  => 'split',
                'default_palette' => 'royal_crimson',
                'preview_bg'      => 'linear-gradient(135deg, #881337 0%, #1e293b 65%, #e11d48 100%)',
                'nav_style_lbl'   => 'Dark Command Deck + Inline Notice Search Nav',
                'page_set_lbl'    => 'Separate Faculty & Staffs, Action Dock, Tabbed News/Events, Board Results (No Why Choose/About)',
                'features'        => ['sliders', 'ticker', 'messages', 'notices', 'events', 'news', 'facilities', 'downloads', 'board_results', 'useful_links', 'social', 'inquiries', 'stats'],
            ],
            'Vibrant' => [
                'key'             => 'Vibrant',
                'name'            => 'Vibrant K-12 Bento Campus',
                'tagline'         => 'Floating Pill Navbar & Rounded Bento Website',
                'badge'           => 'Modern Bento',
                'description'     => 'Floating capsule pill navigation bar, playful K-12 rounded bento sections, Programs & Photo Stories, Parent Helpdesk (omits formal About/Career/Board Result menus) & rounded Bento footer.',
                'layout_file'     => 'templates/home_vibrant.php',
                'header_shell'    => 'vibrant',
                'footer_shell'    => 'vibrant',
                'directory_mode'  => 'unified',
                'default_palette' => 'teal_coral',
                'preview_bg'      => 'linear-gradient(135deg, #0d9488 0%, #0f766e 55%, #f97316 100%)',
                'nav_style_lbl'   => 'Floating Capsule Pill Navbar + Rounded Bento Footer',
                'page_set_lbl'    => 'K-12 Focus (Programs, Educators, Photo Stories, Events, Parent Inquiry — No Formal Career/About Nav)',
                'features'        => ['sliders', 'notices', 'events', 'news', 'gallery', 'albums', 'facilities', 'downloads', 'social', 'inquiries', 'videos', 'stats'],
            ],
            'Govt Theme-1' => [
                'key'             => 'Govt Theme-1',
                'name'            => 'Govt Theme-1 (National Portal)',
                'tagline'         => 'Bangladesh Govt & MPO Standard Portal',
                'badge'           => 'National Portal',
                'description'     => 'Complete Bangladesh National Portal architecture across ALL pages: Official sky/green crest banner, bordered Govt dropdown navbar, Separate Teachers/Staffs, Citizen e-Services, APA & Suddhachar.',
                'layout_file'     => 'website_theme_govt1.php',
                'header_shell'    => 'govt',
                'footer_shell'    => 'govt',
                'directory_mode'  => 'split',
                'default_palette' => 'forest_sage',
                'preview_bg'      => 'linear-gradient(135deg, #166534 0%, #15803d 65%, #dc2626 100%)',
                'nav_style_lbl'   => 'National Portal Banner + Bordered Govt Menu',
                'page_set_lbl'    => 'Full Govt Portal (Separate Teachers/Staffs/Committee, APA, Suddhachar, Ministry Links)',
                'features'        => ['ticker', 'about', 'why_choose', 'messages', 'notices', 'events', 'news', 'gallery', 'albums', 'downloads', 'board_results', 'careers', 'useful_links', 'social', 'inquiries', 'govt_apa', 'stats'],
            ],
        ];
    }
}

if (!function_exists('wt_template_features')) {
    function wt_template_features(string $theme): array
    {
        $cat = wt_catalog();
        $key = wt_normalize_theme($theme);
        return $cat[$key]['features'] ?? ($cat['E-Learning']['features'] ?? []);
    }
}

if (!function_exists('wt_template_has')) {
    function wt_template_has(string $theme, string $feature): bool
    {
        return in_array($feature, wt_template_features($theme), true);
    }
}

if (!function_exists('wt_homepage_has')) {
    /**
     * Checks whether a specific homepage control/field in Website Settings is relevant
     * to the active Website Template so unused controls can be hidden cleanly in CMS.
     */
    function wt_homepage_has(string $theme, string $control): bool
    {
        $t = wt_normalize_theme($theme);
        switch ($control) {
            case 'show_notices_home':
                return wt_template_has($t, 'notices');
            case 'show_events_home':
                return wt_template_has($t, 'events') && $t !== 'Govt Theme-1';
            case 'show_count_home':
            case 'founded_year':
            case 'custom_pass_rate':
                return wt_template_has($t, 'stats');
            case 'show_edu_links_home':
            case 'eiin_portal_url':
                return in_array($t, ['E-Learning', 'Standard', 'Metro', 'Govt Theme-1'], true);
            case 'show_video_home':
                return wt_template_has($t, 'videos');
            case 'show_gallery_home':
                return in_array($t, ['E-Learning', 'Standard', 'International', 'Vibrant'], true);
            case 'show_teachers_home':
                return $t !== 'Govt Theme-1';
            case 'breaking_news_position':
                return in_array($t, ['E-Learning', 'Standard', 'Metro'], true);
            default:
                return true;
        }
    }
}

if (!function_exists('wt_directory_is_split')) {
    function wt_directory_is_split(string $theme, array $ws = []): bool
    {
        $override = trim((string) ($ws['directory_split_mode'] ?? 'template'));
        if ($override === 'split') {
            return true;
        }
        if ($override === 'unified') {
            return false;
        }
        $cat = wt_catalog();
        $key = wt_normalize_theme($theme);
        return (($cat[$key]['directory_mode'] ?? 'unified') === 'split');
    }
}

if (!function_exists('wt_normalize_theme')) {
    function wt_normalize_theme(?string $theme): string
    {
        $raw = trim((string) ($theme ?? ''));
        if ($raw === '') {
            return 'E-Learning';
        }
        $cat = wt_catalog();
        if (isset($cat[$raw])) {
            return $raw;
        }
        $lower = strtolower($raw);
        foreach ($cat as $key => $meta) {
            if (strtolower($key) === $lower || strtolower($meta['name']) === $lower) {
                return $key;
            }
        }
        return 'E-Learning';
    }
}

if (!function_exists('wt_palettes')) {
    function wt_palettes(): array
    {
        return [
            'default' => [
                'label'        => 'Classic Deep Teal & Amber',
                'primary'      => '#004e54',
                'primary_dark' => '#003236',
                'accent'       => '#d97706',
                'surface'      => '#f0fdfa',
            ],
            'emerald_navy' => [
                'label'        => 'Emerald & Navy Heritage',
                'primary'      => '#065f46',
                'primary_dark' => '#022c22',
                'accent'       => '#ca8a04',
                'surface'      => '#ecfdf5',
            ],
            'royal_crimson' => [
                'label'        => 'Royal Crimson & Slate',
                'primary'      => '#881337',
                'primary_dark' => '#4c0519',
                'accent'       => '#e11d48',
                'surface'      => '#fff1f2',
            ],
            'oxford_gold' => [
                'label'        => 'Oxford Navy & Burnished Gold',
                'primary'      => '#0f172a',
                'primary_dark' => '#020617',
                'accent'       => '#b45309',
                'surface'      => '#f8fafc',
            ],
            'forest_sage' => [
                'label'        => 'Forest Green & Heritage Red',
                'primary'      => '#166534',
                'primary_dark' => '#14532d',
                'accent'       => '#dc2626',
                'surface'      => '#f0fdf4',
            ],
            'teal_coral' => [
                'label'        => 'Ocean Teal & Coral Orange',
                'primary'      => '#0f766e',
                'primary_dark' => '#115e59',
                'accent'       => '#ea580c',
                'surface'      => '#f0fdfa',
            ],
            'plum_violet' => [
                'label'        => 'Academic Indigo & Violet',
                'primary'      => '#3730a3',
                'primary_dark' => '#1e1b4b',
                'accent'       => '#c026d3',
                'surface'      => '#eef2ff',
            ],
            'custom' => [
                'label'        => 'Custom Brand Colors',
                'primary'      => '#004e54',
                'primary_dark' => '#003236',
                'accent'       => '#d97706',
                'surface'      => '#f8fafc',
            ],
        ];
    }
}

if (!function_exists('wt_hex_or_default')) {
    function wt_hex_or_default(?string $hex, string $fallback): string
    {
        $h = strtoupper(trim((string) ($hex ?? '')));
        return preg_match('/^#[0-9A-F]{6}$/', $h) ? $h : $fallback;
    }
}

if (!function_exists('wt_darken_hex')) {
    function wt_darken_hex(string $hex, int $amount = 28): string
    {
        $h = ltrim(wt_hex_or_default($hex, '#004E54'), '#');
        $r = max(0, hexdec(substr($h, 0, 2)) - $amount);
        $g = max(0, hexdec(substr($h, 2, 2)) - $amount);
        $b = max(0, hexdec(substr($h, 4, 2)) - $amount);
        return sprintf('#%02X%02X%02X', $r, $g, $b);
    }
}

if (!function_exists('wt_ensure_schema')) {
    function wt_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $dbKey = spl_object_id($pdo) . ':' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        if (isset($done[$dbKey])) {
            return;
        }
        $done[$dbKey] = true;

        try {
            $cols = $pdo->query("SHOW COLUMNS FROM institute_settings")->fetchAll(PDO::FETCH_COLUMN);
            $alter = [
                'website_theme'            => "ALTER TABLE institute_settings ADD COLUMN website_theme VARCHAR(40) NOT NULL DEFAULT 'E-Learning'",
                'website_palette'          => "ALTER TABLE institute_settings ADD COLUMN website_palette VARCHAR(40) NOT NULL DEFAULT 'default'",
                'website_primary_color'    => "ALTER TABLE institute_settings ADD COLUMN website_primary_color VARCHAR(20) NOT NULL DEFAULT ''",
                'website_accent_color'     => "ALTER TABLE institute_settings ADD COLUMN website_accent_color VARCHAR(20) NOT NULL DEFAULT ''",
                'website_theme_locked'     => "ALTER TABLE institute_settings ADD COLUMN website_theme_locked TINYINT(1) NOT NULL DEFAULT 0",
                'website_theme_lock_epoch' => "ALTER TABLE institute_settings ADD COLUMN website_theme_lock_epoch INT NOT NULL DEFAULT 0",
                'website_theme_locked_at'  => "ALTER TABLE institute_settings ADD COLUMN website_theme_locked_at DATETIME NULL DEFAULT NULL",
                'website_theme_locked_by'  => "ALTER TABLE institute_settings ADD COLUMN website_theme_locked_by VARCHAR(80) NOT NULL DEFAULT ''",
            ];
            foreach ($alter as $col => $ddl) {
                if (!in_array($col, $cols, true)) {
                    try {
                        $pdo->exec($ddl);
                    } catch (Throwable $e) {
                    }
                }
            }
        } catch (Throwable $e) {
            // Skip if institute_settings does not exist yet
        }
    }
}

if (!function_exists('wt_resolve_state')) {
    function wt_resolve_state(PDO $pdo, ?array $tenant = null): array
    {
        wt_ensure_schema($pdo);
        $policy = sp_get_policy($tenant);
        $isDemo = sp_is_demo($tenant);
        $mode   = $policy['website_template_mode'];
        $epoch  = (int) $policy['template_unlock_epoch'];

        $inst = [];
        try {
            $row = $pdo->query("SELECT * FROM institute_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $inst = $row;
            }
        } catch (Throwable $e) {
        }

        $dbTheme   = wt_normalize_theme($inst['website_theme'] ?? 'E-Learning');
        $palettes  = wt_palettes();
        $dbPalette = trim((string) ($inst['website_palette'] ?? 'default'));
        if (!isset($palettes[$dbPalette])) {
            $dbPalette = 'default';
        }

        $masterTheme   = $policy['website_theme'] !== '' ? wt_normalize_theme($policy['website_theme']) : '';
        $masterPalette = ($policy['website_palette'] !== '' && isset($palettes[$policy['website_palette']]))
            ? $policy['website_palette'] : '';

        $activeTheme   = $dbTheme;
        $activePalette = $dbPalette;
        $primaryColor  = wt_hex_or_default($inst['website_primary_color'] ?? '', '');
        $accentColor   = wt_hex_or_default($inst['website_accent_color'] ?? '', '');

        if (!$isDemo && $mode === 'master_locked') {
            if ($masterTheme !== '') {
                $activeTheme = $masterTheme;
            }
            if ($masterPalette !== '') {
                $activePalette = $masterPalette;
            }
            if ($policy['primary_color'] !== '') {
                $primaryColor = $policy['primary_color'];
            }
            if ($policy['accent_color'] !== '') {
                $accentColor = $policy['accent_color'];
            }
        }

        $palMeta = $palettes[$activePalette] ?? $palettes['default'];
        $finalPrimary = $activePalette === 'custom'
            ? wt_hex_or_default($primaryColor, $palMeta['primary'])
            : ($primaryColor !== '' && !$isDemo && $mode === 'master_locked' ? $primaryColor : $palMeta['primary']);
        $finalAccent = $activePalette === 'custom'
            ? wt_hex_or_default($accentColor, $palMeta['accent'])
            : ($accentColor !== '' && !$isDemo && $mode === 'master_locked' ? $accentColor : $palMeta['accent']);

        if ($activePalette !== 'custom' && $primaryColor !== '' && $masterPalette === '' && $policy['primary_color'] !== '' && !$isDemo && $mode === 'master_locked') {
            $finalPrimary = $policy['primary_color'];
        }
        $finalDark = $activePalette === 'custom' ? wt_darken_hex($finalPrimary, 32) : $palMeta['primary_dark'];
        $finalSurface = $palMeta['surface'];

        $dbLocked = !empty($inst['website_theme_locked']);
        $dbEpoch  = (int) ($inst['website_theme_lock_epoch'] ?? 0);

        $isLocked = false;
        $lockReason = '';
        if (!$isDemo) {
            if ($mode === 'master_locked') {
                $isLocked = true;
                $lockReason = 'master_locked';
            } elseif ($mode === 'first_save_lock' && $dbLocked && $dbEpoch >= $epoch) {
                $isLocked = true;
                $lockReason = 'first_save_locked';
            }
        }

        return [
            'is_demo'        => $isDemo,
            'mode'           => $mode,
            'unlock_epoch'   => $epoch,
            'is_locked'      => $isLocked,
            'lock_reason'    => $lockReason,
            'locked_at'      => (string) ($inst['website_theme_locked_at'] ?? ''),
            'locked_by'      => (string) ($inst['website_theme_locked_by'] ?? ''),
            'active_theme'   => $activeTheme,
            'active_palette' => $activePalette,
            'primary_color'  => $finalPrimary,
            'primary_dark'   => $finalDark,
            'accent_color'   => $finalAccent,
            'surface_color'  => $finalSurface,
            'meta'           => wt_catalog()[$activeTheme] ?? wt_catalog()['E-Learning'],
        ];
    }
}

if (!function_exists('wt_apply_school_choice')) {
    function wt_apply_school_choice(PDO $pdo, array $post, ?array $tenant = null, string $actor = 'school_admin'): array
    {
        $state = wt_resolve_state($pdo, $tenant);
        if (!empty($state['is_locked'])) {
            return [
                'ok'     => false,
                'locked' => true,
                'error'  => $state['lock_reason'] === 'master_locked'
                    ? 'Website template & color theme are assigned and locked by Super Admin. Contact support to request a change.'
                    : 'Website template was locked after your first selection. Request Super Admin unlock to change it again.',
                'state'  => $state,
            ];
        }

        $cat = wt_catalog();
        $pal = wt_palettes();

        $reqTheme = wt_normalize_theme($post['website_theme'] ?? $state['active_theme']);
        if (!isset($cat[$reqTheme])) {
            $reqTheme = 'E-Learning';
        }

        $reqPalette = trim((string) ($post['website_palette'] ?? $state['active_palette']));
        if (!isset($pal[$reqPalette])) {
            $reqPalette = 'default';
        }

        $reqPrimary = wt_hex_or_default($post['website_primary_color'] ?? '', '');
        $reqAccent  = wt_hex_or_default($post['website_accent_color'] ?? '', '');

        $shouldLock = (!$state['is_demo'] && $state['mode'] === 'first_save_lock') ? 1 : 0;
        $lockEpoch  = $shouldLock ? (int) $state['unlock_epoch'] : (int) ($state['unlock_epoch']);
        $lockedAt   = $shouldLock ? date('Y-m-d H:i:s') : null;
        $lockedBy   = $shouldLock ? substr(trim($actor), 0, 80) : '';

        $stmt = $pdo->prepare(
            "UPDATE institute_settings
             SET website_theme = ?,
                 website_palette = ?,
                 website_primary_color = ?,
                 website_accent_color = ?,
                 website_theme_locked = ?,
                 website_theme_lock_epoch = ?,
                 website_theme_locked_at = ?,
                 website_theme_locked_by = ?
             WHERE id = 1"
        );
        $stmt->execute([
            $reqTheme,
            $reqPalette,
            $reqPrimary,
            $reqAccent,
            $shouldLock,
            $shouldLock ? $lockEpoch : 0,
            $lockedAt,
            $lockedBy,
        ]);

        return [
            'ok'           => true,
            'locked_after' => (bool) $shouldLock,
            'state'        => wt_resolve_state($pdo, $tenant),
        ];
    }
}

if (!function_exists('wt_palette_css_vars')) {
    function wt_palette_css_vars(array $state): string
    {
        $p  = wt_hex_or_default($state['primary_color'] ?? '', '#004E54');
        $pd = wt_hex_or_default($state['primary_dark'] ?? '', '#003236');
        $a  = wt_hex_or_default($state['accent_color'] ?? '', '#D97706');
        $s  = wt_hex_or_default($state['surface_color'] ?? '', '#F0FDFA');
        return ":root{--pub-primary:{$p};--pub-primary-dark:{$pd};--pub-accent:{$a};--pub-surface:{$s};}";
    }
}
