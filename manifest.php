<?php
require_once __DIR__ . '/config/runtime.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/website_templates.php';

$inst_name = 'School Management ERP';
$short_name = 'School ERP';
$logo_path = 'assets/erp-mark.svg';
$theme_color = '#004E54';

try {
    $row = $pdo->query("SELECT institute_name, logo_path FROM institute_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        if (!empty($row['institute_name'])) {
            $inst_name = (string) $row['institute_name'];
            $short_name = mb_substr($inst_name, 0, 24);
        }
        if (!empty($row['logo_path'])) {
            $logo_path = ltrim(str_replace('\\', '/', (string) $row['logo_path']), '/');
        }
    }
    $wt = wt_resolve_state($pdo);
    if (!empty($wt['primary_color'])) {
        $theme_color = $wt['primary_color'];
    }
} catch (Throwable $e) {
}

$manifest = [
    'name'             => $inst_name,
    'short_name'       => $short_name,
    'description'      => $inst_name . ' — School ERP Portal',
    'start_url'        => './',
    'scope'            => './',
    'display'          => 'standalone',
    'orientation'      => 'any',
    'background_color' => '#ffffff',
    'theme_color'      => $theme_color,
    'icons'            => [
        [
            'src'     => './' . $logo_path,
            'sizes'   => 'any',
            'type'    => preg_match('/\.png$/i', $logo_path) ? 'image/png' : (preg_match('/\.jpe?g$/i', $logo_path) ? 'image/jpeg' : 'image/svg+xml'),
            'purpose' => 'any',
        ],
    ],
];

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=300');
echo json_encode($manifest, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
