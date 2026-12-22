<?php
/**
 * admin/partials/hostel_ui.php
 * -----------------------------------------------------------
 * Hostel & Boarding Management — Unified Premium Shell,
 * Visual Bed Matrix & Design Tokens.
 */

if (!function_exists('hostel_render_top_nav')) {
function hostel_render_top_nav(string $active_key, string $branch_name = '', array $opts = []): void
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
    $canAlloc = !($db instanceof PDO) || !function_exists('perm_action_allowed') || perm_action_allowed($db, 'hostel_allocations', 'add');

    static $css_printed = false;
    if (!$css_printed) {
        $css_printed = true;
        echo '<style>
        .hst-hero-nav{background:linear-gradient(135deg,#0f172a 0%,#065f46 58%,#0d9488 100%);color:#fff;border-radius:16px;padding:18px 22px;margin-bottom:18px;box-shadow:0 12px 30px rgba(6,95,70,.16);position:relative;overflow:hidden;}
        .hst-hero-nav::after{content:"";position:absolute;right:-35px;top:-35px;width:190px;height:190px;border-radius:50%;background:radial-gradient(circle,rgba(52,211,153,.2) 0%,transparent 70%);pointer-events:none;}
        .hst-hero-nav .hst-title{font-size:1.2rem;font-weight:800;margin:0;color:#fff;letter-spacing:-.01em;}
        .hst-hero-nav .hst-sub{font-size:.82rem;color:rgba(240,253,250,.85);margin:3px 0 0;}
        .hst-pill{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:.76rem;font-weight:700;background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.22);}
        .hst-cta-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 14px;border-radius:10px;font-size:.8rem;font-weight:700;background:#fff;color:#065f46;text-decoration:none;box-shadow:0 4px 12px rgba(0,0,0,.15);transition:all .15s ease;}
        .hst-cta-btn:hover{background:#ecfdf5;color:#064e3b;transform:translateY(-1px);}
        .hst-nav-pills{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.16);}
        .hst-nav-pill{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:10px;font-size:.81rem;font-weight:600;color:rgba(248,250,252,.92);background:rgba(255,255,255,.09);text-decoration:none;border:1px solid rgba(255,255,255,.06);transition:all .16s ease;}
        .hst-nav-pill:hover{background:rgba(255,255,255,.2);color:#fff;}
        .hst-nav-pill.active{background:#fff;color:#064e3b;border-color:#fff;box-shadow:0 4px 14px rgba(0,0,0,.18);font-weight:700;}
        .hst-kpi{background:#fff;border:1px solid #e2e8f0;border-top:3px solid #0d9488;border-radius:14px;padding:15px 17px;height:100%;min-width:0;transition:transform .15s ease,box-shadow .15s ease;}
        .hst-kpi:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(15,23,42,.06);}
        .hst-kpi-icon{width:38px;height:38px;border-radius:11px;display:inline-flex;align-items:center;justify-content:center;font-size:.95rem;flex-shrink:0;}
        .hst-kpi-label{font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:#64748b;line-height:1.3;}
        .hst-kpi-val{font-size:1.45rem;font-weight:800;color:#0f172a;line-height:1.2;margin-top:4px;}
        .hst-kpi-foot{font-size:.77rem;color:#64748b;margin-top:8px;line-height:1.4;}
        .hst-sec-card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:18px 20px;margin-bottom:16px;box-shadow:0 1px 3px rgba(15,23,42,.03);}
        .hst-chip{display:inline-flex;align-items:center;gap:6px;padding:5px 12px;border-radius:999px;font-size:.78rem;font-weight:600;border:1px solid #cbd5e1;background:#f8fafc;color:#334155;text-decoration:none;transition:all .14s;}
        .hst-chip:hover,.hst-chip.active{background:#065f46;border-color:#065f46;color:#fff;}
        .hst-bed-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(145px,1fr));gap:10px;}
        .hst-bed-tile{border-radius:11px;padding:10px 12px;border:1.5px solid #cbd5e1;background:#f8fafc;font-size:.78rem;transition:all .15s ease;}
        .hst-bed-tile.is-available{background:#ecfdf5;border-color:#6ee7b7;color:#065f46;}
        .hst-bed-tile.is-occupied{background:#eff6ff;border-color:#93c5fd;color:#1e3a8a;}
        .hst-bed-tile.is-reserved{background:#fffbeb;border-color:#fcd34d;color:#92400e;}
        .hst-bed-tile.is-maintenance{background:#fef2f2;border-color:#fca5a5;color:#991b1b;}
        @media (max-width:767px){.hst-hero-nav{padding:14px 15px;border-radius:12px;}.hst-hero-nav .hst-title{font-size:1.05rem;}.hst-nav-pill{padding:6px 10px;font-size:.76rem;}}
        @media print{.hst-kpi{box-shadow:none !important;border:1px solid #cbd5e1 !important;}}
        </style>';
    }

    $items = [
        ['key' => 'hostel_dashboard',   'page' => 'hostel_dashboard',   'href' => 'index.php?page=hostel_dashboard',   'icon' => 'fa-chart-pie',         'label' => 'Overview & Occupancy'],
        ['key' => 'hostel_rooms',       'page' => 'hostel_rooms',       'href' => 'index.php?page=hostel_rooms',       'icon' => 'fa-building',          'label' => 'Buildings & Rooms'],
        ['key' => 'hostel_allocations', 'page' => 'hostel_allocations', 'href' => 'index.php?page=hostel_allocations', 'icon' => 'fa-bed',               'label' => 'Resident Allocation'],
        ['key' => 'hostel_staff',       'page' => 'hostel_staff',       'href' => 'index.php?page=hostel_staff',       'icon' => 'fa-user-tie',          'label' => 'Staff & Wardens'],
        ['key' => 'hostel_mess',        'page' => 'hostel_mess',        'href' => 'index.php?page=hostel_mess',        'icon' => 'fa-utensils',          'label' => 'Mess & Meal Plans'],
        ['key' => 'hostel_gatepass',    'page' => 'hostel_gatepass',    'href' => 'index.php?page=hostel_gatepass',    'icon' => 'fa-id-badge',          'label' => 'Gate Pass & Visitors'],
        ['key' => 'hostel_attendance',  'page' => 'hostel_attendance',  'href' => 'index.php?page=hostel_attendance',  'icon' => 'fa-moon',              'label' => 'Night Roll Call'],
        ['key' => 'hostel_fees',        'page' => 'hostel_fees',        'href' => 'index.php?page=hostel_fees',        'icon' => 'fa-file-invoice-dollar','label' => 'Hostel Fees & Billing'],
        ['key' => 'hostel_accounts',    'page' => 'hostel_accounts',    'href' => 'index.php?page=hostel_accounts',    'icon' => 'fa-scale-balanced',    'label' => 'Expenses & Accounts'],
    ];

    echo '<div class="hst-hero-nav no-print d-print-none">';
    echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">';
    echo '<div>';
    echo '<h4 class="hst-title"><i class="fa-solid fa-hotel me-2 text-warning"></i>Hostel Management — আবাসিক ছাত্রাবাস ব্যবস্থাপনা</h4>';
    echo '<p class="hst-sub">ভবন ও বেড ম্যাট্রিক্স, সিট বরাদ্দ, ডাইনিং ও মেস, গেট পাস, ভিজিটর লগ, নৈশ হাজিরা ও হোস্টেল ফি</p>';
    echo '</div>';
    echo '<div class="d-flex flex-wrap align-items-center gap-2">';
    if ($branch_name !== '') {
        echo '<span class="hst-pill"><i class="fa-solid fa-code-branch"></i> ' . $h($branch_name) . '</span>';
    }
    if ($can('hostel_allocations') && $canAlloc) {
        echo '<a href="index.php?page=hostel_allocations&amp;view=add" class="hst-cta-btn"><i class="fa-solid fa-bed"></i> Allocate Bed</a>';
    }
    echo '</div>';
    echo '</div>';
    echo '<div class="hst-nav-pills">';
    foreach ($items as $it) {
        if (!$can($it['page'])) {
            continue;
        }
        $cls = 'hst-nav-pill' . ($active_key === $it['key'] ? ' active' : '');
        echo '<a href="' . $h($it['href']) . '" class="' . $cls . '"><i class="fa-solid ' . $h($it['icon']) . '"></i><span>' . $h($it['label']) . '</span></a>';
    }
    echo '</div></div>';
}
}
