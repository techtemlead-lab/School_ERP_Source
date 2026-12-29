<?php
declare(strict_types=1);

/**
 * config/app_release.php
 * -----------------------------------------------------------
 * Single source of truth for School ERP Android & Windows standalone app releases.
 * Controls:
 *   - Landing page download links & version badge
 *   - Public GET /api/v1/app-version manifest (on primary + all tenant domains)
 *   - Mandatory old-version enforcement (HTTP 426 APP_UPDATE_REQUIRED)
 */

function erp_app_release_abs_url(string $url): string
{
    $u = trim($url);
    if ($u === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $u)) {
        return $u;
    }
    return rtrim(erp_primary_url(), '/') . '/' . ltrim($u, '/');
}

function erp_app_release_info(): array
{
    $latestVer = trim((string) erp_env('ERP_APP_VERSION', '0.2.8')) ?: '0.2.8';
    $latestCode = max(1, (int) erp_env('ERP_APP_VERSION_CODE', '10'));

    // Default minimum supported version = latest version so every new release locks older versions
    $minVer = trim((string) erp_env('ERP_APP_MIN_VERSION', $latestVer)) ?: $latestVer;
    $minCode = max(1, (int) erp_env('ERP_APP_MIN_VERSION_CODE', (string) $latestCode));
    $forceUpdate = !in_array(strtolower(trim((string) erp_env('ERP_APP_FORCE_UPDATE', '1'))), ['0', 'false', 'off', 'no'], true);

    $notes = trim((string) erp_env(
        'ERP_APP_RELEASE_NOTES',
        'ওয়েবসাইট-সমমানের অ্যাডমিন ড্যাশবোর্ড, ইউজার ও RBAC পারমিশন ম্যানেজমেন্ট, সাজানো ক্লাস ও পরীক্ষার রুটিন, আইডি কার্ডের Front+Back প্রিন্ট, খাতওয়ারি বকেয়া ফি আদায়, পূর্ণাঙ্গ মোবাইল হোস্টেল ও স্কুল বাস এডিট এবং যোগাযোগ অটো-রিফ্রেশ যুক্ত করা হয়েছে।'
    ));

    $apkRel = (string) erp_env('ERP_APP_DOWNLOAD_ANDROID_URL', '/downloads/School-ERP-Android-' . $latestVer . '.apk');
    $winSetupRel = (string) erp_env('ERP_APP_DOWNLOAD_WIN_SETUP_URL', '/downloads/School-ERP-Setup-' . $latestVer . '-x64.exe');
    $winPortRel = (string) erp_env('ERP_APP_DOWNLOAD_WIN_PORTABLE_URL', '/downloads/School-ERP-Portable-' . $latestVer . '-x64.exe');

    return [
        'latest_version' => $latestVer,
        'latest_version_code' => $latestCode,
        'min_supported_version' => $minVer,
        'min_supported_version_code' => $minCode,
        'force_update' => $forceUpdate,
        'release_notes' => $notes,
        'downloads' => [
            'android' => erp_app_release_abs_url($apkRel),
            'windows_setup' => erp_app_release_abs_url($winSetupRel),
            'windows_portable' => erp_app_release_abs_url($winPortRel),
            'landing' => rtrim(erp_primary_url(), '/') . '/#download',
        ],
        'relative_downloads' => [
            'android' => $apkRel,
            'windows_setup' => $winSetupRel,
            'windows_portable' => $winPortRel,
        ],
    ];
}

function erp_is_app_outdated(string $clientVer, int $clientCode, array $release): bool
{
    $minCode = (int) ($release['min_supported_version_code'] ?? 0);
    $minVer = trim((string) ($release['min_supported_version'] ?? ''));

    if ($clientCode > 0 && $minCode > 0) {
        return $clientCode < $minCode;
    }
    if ($clientVer !== '' && $minVer !== '') {
        return version_compare($clientVer, $minVer, '<');
    }
    return false;
}

/**
 * Enforces mandatory minimum app version on /api/v1/ endpoints.
 * - Any app sending X-ERP-App-Version or X-ERP-App-Code older than min_supported_* gets HTTP 426.
 * - In production, legacy mobile/desktop apps (v0.2.0–v0.2.4) that predate version headers
 *   are also blocked with HTTP 426 so they cannot continue running without updating.
 */
function erp_enforce_app_version_headers(): void
{
    $rel = erp_app_release_info();
    if (empty($rel['force_update'])) {
        return;
    }

    $clientVer = trim((string) ($_SERVER['HTTP_X_ERP_APP_VERSION'] ?? ''));
    $clientCode = (int) ($_SERVER['HTTP_X_ERP_APP_CODE'] ?? 0);

    if ($clientCode > 0 || $clientVer !== '') {
        if (erp_is_app_outdated($clientVer, $clientCode, $rel)) {
            api_err(
                "অ্যাপটির নতুন ভার্সন (v{$rel['latest_version']}) এসেছে। পুরানো ভার্সনটি বন্ধ করা হয়েছে — অনুগ্রহ করে এখনই আপডেট করুন।",
                426,
                'APP_UPDATE_REQUIRED',
                ['data' => $rel]
            );
        }
        return;
    }

    // Production guard for legacy installed standalone apps (v0.2.0–v0.2.4) without version headers
    if (erp_env('APP_ENV', 'production') === 'production') {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $isLegacyApp = (bool) preg_match('/Dalvik|Capacitor|Electron/i', $ua)
            || in_array($origin, ['https://localhost', 'capacitor://localhost', 'ionic://localhost'], true);
        if ($isLegacyApp) {
            api_err(
                "অ্যাপটির নতুন ভার্সন (v{$rel['latest_version']}) এসেছে। পুরানো ভার্সনটি বন্ধ করা হয়েছে — অনুগ্রহ করে {$rel['downloads']['landing']} থেকে নতুন ভার্সন ইনস্টল করুন।",
                426,
                'APP_UPDATE_REQUIRED',
                ['data' => $rel]
            );
        }
    }
}
