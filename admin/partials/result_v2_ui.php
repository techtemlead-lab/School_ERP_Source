<?php
/**
 * admin/partials/result_v2_ui.php
 * -----------------------------------------------------------
 * Result Engine v2-এর ইউনিফাইড প্রিমিয়াম হেডার, স্টেপার নেভিগেশন ও স্টাইল।
 */

if (!function_exists('rv2_render_top_nav')) {
function rv2_render_top_nav(string $active_page, string $session_name = '', array $opts = []): void
{
    $h = static fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    $is_teacher = !empty($opts['is_teacher']);
    $strict_gate = !empty($opts['strict_gate']);
    $show_gate_badge = array_key_exists('strict_gate', $opts) && $active_page !== 'result_v2_marks_entry';

    static $css_printed = false;
    if (!$css_printed) {
        $css_printed = true;
        echo '<style>
        .rv2-hero-nav{background:linear-gradient(135deg,#0f2942 0%,#134e4a 100%);color:#fff;border-radius:14px;padding:16px 20px;margin-bottom:18px;box-shadow:0 8px 24px rgba(15,41,66,0.12);}
        .rv2-hero-nav .rv2-title{font-size:1.15rem;font-weight:800;letter-spacing:-.2px;margin:0;color:#fff;}
        .rv2-hero-nav .rv2-sub{font-size:.82rem;color:rgba(255,255,255,.78);margin:2px 0 0;}
        .rv2-pill{display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:.76rem;font-weight:700;background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.18);}
        .rv2-step-pills{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;padding-top:12px;border-top:1px solid rgba(255,255,255,.14);}
        .rv2-step-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 13px;border-radius:9px;font-size:.8rem;font-weight:600;color:rgba(255,255,255,.86);background:rgba(255,255,255,.08);text-decoration:none;border:1px solid transparent;transition:all .15s ease;}
        .rv2-step-pill:hover{background:rgba(255,255,255,.18);color:#fff;}
        .rv2-step-pill.active{background:#fff;color:#0f2942;border-color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.15);}
        .rv2-kpi-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px 16px;height:100%;transition:transform .15s ease,box-shadow .15s ease;}
        .rv2-kpi-card:hover{transform:translateY(-2px);box-shadow:0 8px 20px rgba(15,23,42,.06);}
        .rv2-kpi-icon{width:40px;height:40px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;font-size:1.05rem;}
        .rv2-step-card{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:16px;height:100%;display:flex;flex-direction:column;justify-content:space-between;transition:border-color .15s ease,box-shadow .15s ease;}
        .rv2-step-card:hover{border-color:#0d9488;box-shadow:0 6px 18px rgba(13,148,136,.08);}
        .rv2-action-card{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px;height:100%;transition:all .16s ease;position:relative;}
        .rv2-action-card:hover{border-color:#0d9488;transform:translateY(-2px);box-shadow:0 8px 20px rgba(15,41,66,.08);}
        .rv2-action-icon{width:38px;height:38px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;}
        .rv2-sticky-save{position:sticky;bottom:10px;z-index:20;background:rgba(255,255,255,.95);backdrop-filter:blur(6px);border:1px solid #cbd5e1;border-radius:12px;padding:10px 16px;box-shadow:0 10px 25px rgba(15,23,42,.12);}
        .rv2-grid-wrap{max-height:66vh;overflow:auto;border:1px solid #dee2e6;border-radius:10px;}
        .rv2-grid-wrap thead th{position:sticky;top:0;z-index:5;background:#f1f5f9;box-shadow:inset 0 -1px 0 #cbd5e1;}
        .rv2-preview-sheet{border:1px solid #cbd5e1;border-radius:10px;background:#fff;overflow:hidden;box-shadow:0 6px 18px rgba(15,23,42,.06);}
        </style>';
    }

    $nav = [
        ['page' => 'result_v2_dashboard',            'icon' => 'fa-gauge-high',     'label' => 'Result Studio'],
        ['page' => 'result_v2_setup',                'icon' => 'fa-sliders',        'label' => '1. Exam & Mark Setup'],
        ['page' => 'result_marks_entry_blank_sheet', 'icon' => 'fa-file-pen',       'label' => '2. Blank Marks Sheet'],
        ['page' => 'result_v2_marks_entry',          'icon' => 'fa-pen-to-square',  'label' => '3. Unified Marks Entry'],
        ['page' => 'result_v2_operations',           'icon' => 'fa-clipboard-check','label' => '4. Exam Operations'],
        ['page' => 'result_v2_reports',              'icon' => 'fa-print',          'label' => '5. Reports & Print'],
        ['page' => 'result_v2_theme',                'icon' => 'fa-palette',        'label' => 'Theme & Settings'],
    ];

    echo '<div class="rv2-hero-nav no-print d-print-none">';
    echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2">';
    echo '<div>';
    echo '<h4 class="rv2-title"><i class="fa-solid fa-award me-2"></i>Result Studio — Unified Exam &amp; Result Engine</h4>';
    echo '<p class="rv2-sub">ডিজাইন, মার্কস এন্ট্রি, অটো-পুল, অপারেশন ও প্রিন্ট — সব এক প্ল্যাটফর্মে</p>';
    echo '</div>';
    echo '<div class="d-flex flex-wrap align-items-center gap-2">';
    if ($session_name !== '') {
        echo '<span class="rv2-pill"><i class="fa-regular fa-calendar-check"></i> Session: ' . $h($session_name) . '</span>';
    }
    if ($show_gate_badge) {
        if ($strict_gate) {
            echo '<span class="rv2-pill" style="background:rgba(245,158,11,.25);border-color:rgba(245,158,11,.45);"><i class="fa-solid fa-shield-halved"></i> Strict Gate ON</span>';
        } else {
            echo '<span class="rv2-pill" style="background:rgba(16,185,129,.22);border-color:rgba(16,185,129,.45);"><i class="fa-solid fa-bolt"></i> Direct Entry Mode</span>';
        }
    }
    echo '</div></div>';

    if (!$is_teacher) {
        echo '<div class="rv2-step-pills">';
        foreach ($nav as $item) {
            $cls = 'rv2-step-pill' . ($active_page === $item['page'] ? ' active' : '');
            echo '<a href="index.php?page=' . $h($item['page']) . '" class="' . $cls . '"><i class="fa-solid ' . $h($item['icon']) . '"></i><span>' . $h($item['label']) . '</span></a>';
        }
        echo '</div>';
    }
    echo '</div>';
}
}
