<?php
/**
 * admin/partials/asset_ui.php
 * -----------------------------------------------------------
 * Enterprise Asset Management — Unified Premium Shell & Design Tokens.
 */

if (!function_exists('asset_render_top_nav')) {
function asset_render_top_nav(string $active_key, string $branch_name = '', array $opts = []): void
{
    $h = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    global $pdo;
    $db = $opts['pdo'] ?? ($pdo ?? null);
    $can = static function (string $pageKey) use ($db): bool {
        if ($db instanceof PDO && function_exists('perm_page_allowed')) {
            return perm_page_allowed($db, $pageKey);
        }
        return true;
    };
    $canAdd = !($db instanceof PDO) || !function_exists('perm_action_allowed') || perm_action_allowed($db, 'asset_items', 'add');

    static $css_printed = false;
    if (!$css_printed) {
        $css_printed = true;
        echo '<style>
        .ast-hero-nav{background:linear-gradient(135deg,#0f172a 0%,#1e3a8a 52%,#0f766e 100%);color:#fff;border-radius:16px;padding:18px 22px;margin-bottom:18px;box-shadow:0 12px 30px rgba(15,23,42,.16);position:relative;overflow:hidden;}
        .ast-hero-nav::after{content:"";position:absolute;right:-40px;top:-40px;width:190px;height:190px;border-radius:50%;background:radial-gradient(circle,rgba(45,212,191,.18) 0%,transparent 70%);pointer-events:none;}
        .ast-hero-nav .ast-title{font-size:1.2rem;font-weight:800;margin:0;color:#fff;letter-spacing:-.01em;}
        .ast-hero-nav .ast-sub{font-size:.82rem;color:rgba(241,245,249,.82);margin:3px 0 0;}
        .ast-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:.76rem;font-weight:700;background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.22);backdrop-filter:blur(4px);}
        .ast-cta-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:10px;font-size:.8rem;font-weight:700;background:#10b981;color:#fff;text-decoration:none;border:1px solid rgba(255,255,255,.22);box-shadow:0 4px 12px rgba(16,185,129,.28);transition:all .15s ease;}
        .ast-cta-btn:hover{background:#059669;color:#fff;transform:translateY(-1px);}
        .ast-nav-pills{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.14);}
        .ast-nav-pill{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:10px;font-size:.81rem;font-weight:600;color:rgba(248,250,252,.9);background:rgba(255,255,255,.08);text-decoration:none;border:1px solid rgba(255,255,255,.06);transition:all .16s ease;}
        .ast-nav-pill:hover{background:rgba(255,255,255,.18);color:#fff;}
        .ast-nav-pill.active{background:#fff;color:#0f172a;border-color:#fff;box-shadow:0 4px 14px rgba(0,0,0,.18);font-weight:700;}
        .ast-kpi{background:#fff;border:1px solid #e2e8f0;border-top:3px solid #1e3a8a;border-radius:14px;padding:15px 17px;height:100%;min-width:0;transition:transform .15s ease,box-shadow .15s ease;position:relative;overflow:hidden;}
        .ast-kpi:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(15,23,42,.06);}
        .ast-kpi-icon{width:38px;height:38px;border-radius:11px;display:inline-flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0;}
        .ast-kpi-label{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:#64748b;line-height:1.3;}
        .ast-kpi-val{font-size:1.45rem;font-weight:800;color:#0f172a;line-height:1.2;margin-top:4px;}
        .ast-kpi-foot{font-size:.77rem;color:#64748b;margin-top:8px;line-height:1.4;}
        .ast-sec-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;margin-bottom:16px;box-shadow:0 1px 3px rgba(15,23,42,.03);}
        .ast-sec-head{font-size:.95rem;font-weight:800;color:#0f172a;margin-bottom:14px;padding-bottom:9px;border-bottom:1px solid #f1f5f9;display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;}
        .ast-chip{display:inline-flex;align-items:center;gap:5px;padding:5px 11px;border-radius:999px;font-size:.77rem;font-weight:600;border:1px solid #cbd5e1;background:#f8fafc;color:#334155;text-decoration:none;transition:all .14s;}
        .ast-chip:hover,.ast-chip.active{background:#1e3a8a;border-color:#1e3a8a;color:#fff;}
        .ast-progress{height:8px;border-radius:999px;background:#e2e8f0;overflow:hidden;}
        .ast-tag-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;}
        .ast-tag-grid.cols-2{grid-template-columns:repeat(2,minmax(0,1fr));}
        .ast-tag-card{border:1.5px dashed #94a3b8;border-radius:10px;padding:12px 14px;background:#fff;page-break-inside:avoid;}
        @media (max-width:991px){.ast-tag-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
        @media (max-width:767px){.ast-hero-nav{padding:14px 15px;border-radius:12px;}.ast-hero-nav .ast-title{font-size:1.05rem;}.ast-nav-pill{padding:6px 10px;font-size:.76rem;}}
        @media (max-width:575px){.ast-tag-grid,.ast-tag-grid.cols-2{grid-template-columns:1fr;}}
        @media print{.ast-kpi{box-shadow:none !important;border:1px solid #cbd5e1 !important;}}
        </style>';
    }

    $items = [
        ['key' => 'asset_dashboard',   'page' => 'asset_dashboard',   'href' => 'index.php?page=asset_dashboard',      'icon' => 'fa-chart-pie',         'label' => 'Overview & Analytics'],
        ['key' => 'asset_campus',      'page' => 'asset_campus',      'href' => 'index.php?page=asset_campus',         'icon' => 'fa-landmark',          'label' => 'Campus, Land & Rent'],
        ['key' => 'asset_rooms',       'page' => 'asset_rooms',       'href' => 'index.php?page=asset_rooms',          'icon' => 'fa-door-open',         'label' => 'Classrooms & Rooms'],
        ['key' => 'asset_items',       'page' => 'asset_items',       'href' => 'index.php?page=asset_items',          'icon' => 'fa-boxes-stacked',     'label' => 'Asset Register'],
        ['key' => 'asset_transfers',   'page' => 'asset_transfers',   'href' => 'index.php?page=asset_transfers',      'icon' => 'fa-people-arrows',     'label' => 'Custody & Transfers'],
        ['key' => 'asset_maintenance', 'page' => 'asset_maintenance', 'href' => 'index.php?page=asset_maintenance',    'icon' => 'fa-screwdriver-wrench','label' => 'Maintenance & Disposal'],
        ['key' => 'asset_audit',       'page' => 'asset_audit',       'href' => 'index.php?page=asset_audit',          'icon' => 'fa-qrcode',            'label' => 'Audit & QR Tags'],
        ['key' => 'asset_categories',  'page' => 'asset_categories',  'href' => 'index.php?page=asset_categories',     'icon' => 'fa-tags',              'label' => 'Categories'],
    ];

    echo '<div class="ast-hero-nav no-print d-print-none">';
    echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">';
    echo '<div>';
    echo '<h4 class="ast-title"><i class="fa-solid fa-boxes-stacked me-2 text-info"></i>Asset Management — স্থায়ী সম্পদ ও অবচয় ব্যবস্থাপনা</h4>';
    echo '<p class="ast-sub">জমি, ভবন, আসবাব, আইটি সরঞ্জাম, জিম্মা হস্তান্তর (Transfer), অবচয় (Depreciation), অডিট ও QR ট্যাগ</p>';
    echo '</div>';
    echo '<div class="d-flex flex-wrap align-items-center gap-2">';
    if ($branch_name !== '') {
        echo '<span class="ast-pill"><i class="fa-solid fa-code-branch"></i> ' . $h($branch_name) . '</span>';
    }
    if ($can('asset_items') && $canAdd) {
        echo '<a href="index.php?page=asset_items&amp;view=add" class="ast-cta-btn"><i class="fa-solid fa-plus"></i> Register Asset</a>';
    }
    echo '</div>';
    echo '</div>';
    echo '<div class="ast-nav-pills">';
    foreach ($items as $it) {
        if (!$can($it['page'])) {
            continue;
        }
        $isActive = ($active_key === $it['key']) || ($active_key === 'asset_add' && $it['key'] === 'asset_items');
        $cls = 'ast-nav-pill' . ($isActive ? ' active' : '');
        echo '<a href="' . $h($it['href']) . '" class="' . $cls . '"><i class="fa-solid ' . $h($it['icon']) . '"></i><span>' . $h($it['label']) . '</span></a>';
    }
    echo '</div></div>';
}
}
