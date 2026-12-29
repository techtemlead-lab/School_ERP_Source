<?php
declare(strict_types=1);

class PublicController
{
    public static function schoolInfo(PDO $pdo): never
    {
        require_once __DIR__ . '/../../../config/website_templates.php';
        $tenant = $GLOBALS['tenant'] ?? [];

        $inst = [
            'institute_name' => $tenant['school_name'] ?? 'School Management ERP',
            'short_name' => '',
            'address' => '',
            'phone' => '',
            'email' => '',
            'logo_path' => '',
        ];
        try {
            $row = $pdo->query("SELECT * FROM institute_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $inst = array_merge($inst, $row);
            }
        } catch (Throwable $e) {
        }

        $branches = [];
        try {
            $branches = $pdo->query("SELECT id, branch_name FROM branches WHERE status = 'Active' ORDER BY branch_name ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($branches as &$b) {
                $b['id'] = (int) $b['id'];
            }
            unset($b);
        } catch (Throwable $e) {
        }

        $wt = ['primary_color' => '#16285B', 'accent_color' => '#1DB5AC', 'active_theme' => 'E-Learning', 'active_palette' => 'default'];
        $palettes = [];
        try {
            $resolvedWt = wt_resolve_state($pdo);
            if (!empty($resolvedWt['primary_color'])) {
                $wt['primary_color'] = (string) $resolvedWt['primary_color'];
            }
            if (!empty($resolvedWt['accent_color'])) {
                $wt['accent_color'] = (string) $resolvedWt['accent_color'];
            }
            if (!empty($resolvedWt['active_theme'])) {
                $wt['active_theme'] = (string) $resolvedWt['active_theme'];
            }
            if (!empty($resolvedWt['active_palette'])) {
                $wt['active_palette'] = (string) $resolvedWt['active_palette'];
            }
            if (function_exists('wt_palettes')) {
                foreach (wt_palettes() as $pk => $pv) {
                    $palettes[] = [
                        'key' => (string) $pk,
                        'name' => (string) ($pv['name'] ?? $pk),
                        'primary_color' => (string) ($pv['primary'] ?? $pv['primary_color'] ?? '#16285B'),
                        'accent_color' => (string) ($pv['accent'] ?? $pv['accent_color'] ?? '#1DB5AC'),
                    ];
                }
            }
        } catch (Throwable $e) {
        }

        $modules = [];
        foreach (array_keys(sp_modules_catalog()) as $modKey) {
            $modules[$modKey] = sp_module_enabled($modKey);
        }

        $logoPath = trim((string) ($inst['logo_path'] ?? ''));
        $schoolLogoUrl = ($logoPath !== '' && is_file(__DIR__ . '/../../../' . ltrim($logoPath, '/')))
            ? api_abs_url($logoPath)
            : null;

        require_once __DIR__ . '/../../../config/app_release.php';
        $appRelease = erp_app_release_info();

        api_ok([
            'erp_verified' => true,
            'api_version' => '1.0',
            'school_code' => (string) ($tenant['school_code'] ?? ''),
            'school_name' => (string) ($inst['institute_name'] ?: ($tenant['school_name'] ?? 'School ERP')),
            'short_name' => (string) ($inst['short_name'] ?? ''),
            'address' => (string) ($inst['address'] ?? ''),
            'phone' => (string) ($inst['phone_number'] ?? $inst['phone'] ?? ''),
            'email' => (string) ($inst['email'] ?? ''),
            'school_logo_url' => $schoolLogoUrl,
            'erp_logo_url' => api_abs_url('assets/erp-mark.svg'),
            'primary_color' => $wt['primary_color'],
            'accent_color' => $wt['accent_color'],
            'active_theme' => $wt['active_theme'],
            'active_palette' => $wt['active_palette'],
            'theme_palettes' => $palettes,
            'branches' => $branches,
            'single_branch_id' => count($branches) === 1 ? (int) $branches[0]['id'] : 0,
            'enabled_modules' => $modules,
            'is_demo' => erp_is_demo(),
            'min_app_version' => (int) ($appRelease['min_supported_version_code'] ?? 1),
            'app_release' => $appRelease,
        ]);
    }
}
