<?php
/**
 * admin/partials/asset_ui.php
 * -----------------------------------------------------------
 * Asset Management Module-এর ইউনিফাইড হেডার ও নেভিগেশন।
 */

if (!function_exists('asset_render_top_nav')) {
function asset_render_top_nav(string $active_key, string $branch_name = '', array $opts = []): void
{
    $h = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    static $css_printed = false;
    if (!$css_printed) {
        $css_printed = true;
        echo '<style>
        .ast-hero-nav{background:linear-gradient(135deg,#1e3a8a 0%,#0f766e 100%);color:#fff;border-radius:14px;padding:16px 20px;margin-bottom:18px;box-shadow:0 8px 24px rgba(30,58,138,.14);}
        .ast-hero-nav .ast-title{font-size:1.15rem;font-weight:800;margin:0;color:#fff;}
        .ast-hero-nav .ast-sub{font-size:.82rem;color:rgba(255,255,255,.8);margin:2px 0 0;}
        .ast-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:.76rem;font-weight:700;background:rgba(255,255,255,.16);color:#fff;border:1px solid rgba(255,255,255,.2);}
        .ast-nav-pills{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.15);}
        .ast-nav-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:9px;font-size:.8rem;font-weight:600;color:rgba(255,255,255,.88);background:rgba(255,255,255,.09);text-decoration:none;border:1px solid transparent;transition:all .15s ease;}
        .ast-nav-pill:hover{background:rgba(255,255,255,.2);color:#fff;}
        .ast-nav-pill.active{background:#fff;color:#1e3a8a;border-color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.15);}
        .ast-sec-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:16px 18px;margin-bottom:16px;}
        .ast-sec-head{font-size:.95rem;font-weight:800;color:#1e3a8a;margin-bottom:12px;padding-bottom:8px;border-bottom:1px solid #f1f5f9;display:flex;align-items:center;gap:8px;}
        </style>';
    }

    $items = [
        ['key' => 'asset_dashboard',   'href' => 'index.php?page=asset_dashboard',        'icon' => 'fa-gauge-high',         'label' => 'Dashboard'],
        ['key' => 'asset_items',       'href' => 'index.php?page=asset_items',            'icon' => 'fa-list-check',         'label' => 'Asset Register'],
        ['key' => 'asset_add',         'href' => 'index.php?page=asset_items&view=add',   'icon' => 'fa-plus-circle',        'label' => '+ Add Asset'],
        ['key' => 'asset_categories',  'href' => 'index.php?page=asset_categories',       'icon' => 'fa-tags',               'label' => 'Categories'],
        ['key' => 'asset_maintenance', 'href' => 'index.php?page=asset_maintenance',      'icon' => 'fa-screwdriver-wrench', 'label' => 'Maintenance Log'],
    ];

    echo '<div class="ast-hero-nav no-print d-print-none">';
    echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">';
    echo '<div>';
    echo '<h4 class="ast-title"><i class="fa-solid fa-boxes-stacked me-2"></i>Asset Management — স্থায়ী সম্পদ ব্যবস্থাপনা</h4>';
    echo '<p class="ast-sub">জমি, ভবন, শ্রেণিকক্ষ, আসবাবপত্র, আইটি সরঞ্জাম, ওয়ারেন্টি ও মেরামতের সম্পূর্ণ হিসাব</p>';
    echo '</div>';
    if ($branch_name !== '') {
        echo '<span class="ast-pill"><i class="fa-solid fa-code-branch"></i> Scope: ' . $h($branch_name) . '</span>';
    }
    echo '</div>';
    echo '<div class="ast-nav-pills">';
    foreach ($items as $it) {
        $cls = 'ast-nav-pill' . ($active_key === $it['key'] ? ' active' : '');
        echo '<a href="' . $h($it['href']) . '" class="' . $cls . '"><i class="fa-solid ' . $h($it['icon']) . '"></i><span>' . $h($it['label']) . '</span></a>';
    }
    echo '</div></div>';
}
}
