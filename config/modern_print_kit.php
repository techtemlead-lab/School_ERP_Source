<?php
/**
 * config/modern_print_kit.php
 * -----------------------------------------------------------------
 * Shared Modern Emerald & Gold Institutional Print Kit.
 * Provides consistent sage/emerald/gold headers, verification QR blocks,
 * pill status badges, KPI strips, signature bars & TechTeam branding footer.
 */

require_once __DIR__ . '/branding_policy.php';

if (!function_exists('mpk_e')) {
    function mpk_e($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('mpk_asset_url')) {
    function mpk_asset_url(?string $path, string $prefix = '../'): string
    {
        $p = str_replace('\\', '/', ltrim(trim((string) ($path ?? '')), '/'));
        if ($p === '' || strpos($p, '..') !== false) {
            return '';
        }
        if (preg_match('#^https?://#i', $p) || strpos($p, 'data:') === 0) {
            return $p;
        }
        return $prefix . $p;
    }
}

if (!function_exists('mpk_initials')) {
    function mpk_initials(string $name, int $max = 2): string
    {
        $words = preg_split('/\s+/u', trim($name)) ?: [];
        $out = '';
        foreach ($words as $w) {
            if ($w === '') {
                continue;
            }
            $out .= mb_strtoupper(mb_substr($w, 0, 1));
            if (mb_strlen($out) >= $max) {
                break;
            }
        }
        return $out !== '' ? $out : 'ST';
    }
}

if (!function_exists('mpk_verify_code')) {
    /**
     * Generates a short deterministic verification code for QR & print headers.
     */
    function mpk_verify_code(string $prefix = 'ERP', string $seed = ''): string
    {
        $raw = strtoupper(substr(hash('sha1', $prefix . '|' . $seed), 0, 8));
        $p = preg_replace('/[^A-Z0-9]/', '', strtoupper($prefix)) ?: 'ERP';
        return $p . '-' . substr($raw, 0, 4) . '-' . substr($raw, 4, 4);
    }
}

if (!function_exists('mpk_fetch_institute')) {
    function mpk_fetch_institute(PDO $pdo): array
    {
        $row = [];
        try {
            $row = $pdo->query('SELECT * FROM institute_settings LIMIT 1')->fetch(PDO::FETCH_ASSOC) ?: [];
        } catch (Throwable $e) {
            $row = [];
        }
        return [
            'name'          => (string) ($row['institute_name'] ?? 'Educational Institute'),
            'code'          => (string) ($row['institute_code'] ?? ''),
            'eiin'          => (string) ($row['eiin'] ?? ''),
            'board'         => (string) ($row['board_name'] ?? ''),
            'estd'          => (string) ($row['established_year'] ?? ''),
            'address'       => (string) ($row['address'] ?? ''),
            'phone'         => (string) ($row['phone'] ?? ''),
            'email'         => (string) ($row['email'] ?? ''),
            'website'       => (string) ($row['website'] ?? ''),
            'logo'          => (string) ($row['logo'] ?? ($row['institute_logo'] ?? '')),
            'principal_sig' => (string) ($row['principal_signature'] ?? ($row['head_signature'] ?? '')),
        ];
    }
}

if (!function_exists('mpk_css')) {
    function mpk_css(string $orientation = 'portrait'): string
    {
        $is_land = (strtolower($orientation) === 'landscape');
        $page_size = $is_land ? 'A4 landscape' : 'A4 portrait';
        $max_w = $is_land ? '281mm' : '194mm';
        return '<style>
:root {
    --mpk-em: #14533c;
    --mpk-em-dark: #0f3f2d;
    --mpk-em-soft: #edf5f1;
    --mpk-em-pill: #dff2e8;
    --mpk-gold: #c59a2d;
    --mpk-gold-line: #b88b26;
    --mpk-ink: #0f172a;
    --mpk-muted: #475569;
    --mpk-border: #cbd5e1;
}
.mpk-sheet {
    width: ' . $max_w . ';
    max-width: 100%;
    margin: 0 auto 14px auto;
    background: #ffffff;
    border: 1.4px solid #1e5f46;
    border-radius: 10px;
    padding: 10px 12px;
    box-sizing: border-box;
    font-family: "Segoe UI", "Inter", "Noto Sans Bengali", Arial, sans-serif;
    color: var(--mpk-ink);
    -webkit-print-color-adjust: exact !important;
    print-color-adjust: exact !important;
}
.mpk-banner {
    background: var(--mpk-em-soft);
    border: 1px solid #d5e5dc;
    border-radius: 10px;
    padding: 10px 14px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    border-bottom: 2.5px solid var(--mpk-em);
}
.mpk-logo-card {
    width: 66px;
    height: 66px;
    border-radius: 10px;
    background: #ffffff;
    border: 1px solid #d6e3dc;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    overflow: hidden;
    padding: 4px;
}
.mpk-logo-card img { max-width: 100%; max-height: 100%; object-fit: contain; }
.mpk-inst-center { flex: 1; text-align: center; min-width: 0; }
.mpk-inst-name {
    font-size: 18px;
    font-weight: 800;
    color: var(--mpk-em-dark);
    letter-spacing: -0.2px;
    line-height: 1.15;
    margin-bottom: 4px;
}
.mpk-meta-pills {
    display: flex;
    flex-wrap: wrap;
    justify-content: center;
    gap: 5px;
    margin-bottom: 4px;
}
.mpk-tag-em {
    background: var(--mpk-em);
    color: #ffffff;
    font-size: 9.5px;
    font-weight: 700;
    padding: 2px 9px;
    border-radius: 999px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}
.mpk-tag-soft {
    background: #ffffff;
    color: var(--mpk-em-dark);
    border: 1px solid #cfe0d6;
    font-size: 9.5px;
    font-weight: 700;
    padding: 2px 9px;
    border-radius: 999px;
}
.mpk-inst-sub {
    font-size: 10.5px;
    color: var(--mpk-muted);
    line-height: 1.35;
}
.mpk-right-slot {
    width: 78px;
    flex-shrink: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
}
.mpk-qr-box {
    background: #ffffff;
    border: 1.4px solid var(--mpk-gold-line);
    border-radius: 8px;
    padding: 4px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}
.mpk-qr-code-txt {
    font-size: 8.5px;
    font-weight: 700;
    color: var(--mpk-em-dark);
    margin-top: 2px;
    letter-spacing: 0.3px;
}
.mpk-title-bar {
    margin: 7px 0 8px 0;
    background: var(--mpk-em-soft);
    border: 1px solid #d5e5dc;
    border-radius: 7px;
    text-align: center;
    padding: 5px 10px;
    font-size: 13px;
    font-weight: 800;
    color: var(--mpk-em-dark);
    letter-spacing: 0.5px;
}
.mpk-kpis {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 10px;
}
.mpk-kpi-card {
    flex: 1 1 110px;
    background: #ffffff;
    border: 1px solid #dbe4de;
    border-radius: 8px;
    padding: 6px 10px;
}
.mpk-kpi-lbl { font-size: 9.5px; color: var(--mpk-muted); font-weight: 600; }
.mpk-kpi-val { font-size: 14px; font-weight: 800; color: var(--mpk-ink); margin-top: 1px; }
.mpk-kpi-val.tone-danger { color: #b91c1c; }
.mpk-kpi-val.tone-amber { color: #b45309; }
.mpk-kpi-val.tone-em { color: var(--mpk-em); }
.mpk-sec-title {
    font-size: 10.5px;
    font-weight: 800;
    color: var(--mpk-em-dark);
    text-transform: uppercase;
    letter-spacing: 0.7px;
    margin: 8px 0 4px 0;
}
.mpk-table {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    border: 1px solid #cbd9d1;
    border-radius: 8px;
    overflow: hidden;
    font-size: 10.5px;
    margin-bottom: 8px;
}
.mpk-table thead th {
    background: var(--mpk-em);
    color: #ffffff;
    font-weight: 700;
    padding: 6px 7px;
    text-align: left;
    font-size: 9.5px;
    letter-spacing: 0.3px;
    border-bottom: 1.5px solid var(--mpk-gold);
}
.mpk-table thead th.tc, .mpk-table tbody td.tc { text-align: center; }
.mpk-table thead th.tr, .mpk-table tbody td.tr { text-align: right; }
.mpk-table tbody td {
    padding: 5px 7px;
    border-bottom: 1px solid #e6ece8;
    vertical-align: middle;
}
.mpk-table tbody tr:last-child td { border-bottom: none; }
.mpk-table tbody tr.mpk-row-soft { background: #fbfdfc; }
.mpk-table tbody tr.mpk-row-alert { background: #fef2f2; }
.mpk-table tbody tr.mpk-row-total td {
    background: var(--mpk-em-soft);
    font-weight: 800;
    border-top: 1.5px solid #bfd2c7;
}
.mpk-pill-green {
    display: inline-block;
    background: #dff2e8;
    color: #0f5132;
    border: 1px solid #bae2cd;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 9.5px;
    font-weight: 700;
    white-space: nowrap;
}
.mpk-pill-emerald-solid {
    display: inline-block;
    background: #14533c;
    color: #ffffff;
    border-radius: 6px;
    padding: 1px 8px;
    font-size: 9.5px;
    font-weight: 800;
    min-width: 24px;
    text-align: center;
}
.mpk-pill-amber {
    display: inline-block;
    background: #fef3c7;
    color: #92400e;
    border: 1px solid #fcd34d;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 9.5px;
    font-weight: 700;
    white-space: nowrap;
}
.mpk-pill-gold-solid {
    display: inline-block;
    background: #facc15;
    color: #422006;
    border-radius: 6px;
    padding: 1px 8px;
    font-size: 9.5px;
    font-weight: 800;
    min-width: 24px;
    text-align: center;
}
.mpk-pill-red {
    display: inline-block;
    background: #fee2e2;
    color: #991b1b;
    border: 1px solid #fca5a5;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 9.5px;
    font-weight: 700;
    white-space: nowrap;
}
.mpk-pill-slate {
    display: inline-block;
    background: #f1f5f9;
    color: #334155;
    border: 1px solid #cbd5e1;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 9.5px;
    font-weight: 700;
    white-space: nowrap;
}
.mpk-sig-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-end;
    gap: 18px;
    margin-top: 16px;
    padding-top: 8px;
}
.mpk-sig-col {
    flex: 1;
    text-align: center;
}
.mpk-sig-img-wrap {
    min-height: 30px;
    display: flex;
    align-items: flex-end;
    justify-content: center;
    margin-bottom: 3px;
}
.mpk-sig-img-wrap img { max-height: 30px; width: auto; }
.mpk-sig-line {
    border-top: 1px solid #64748b;
    padding-top: 4px;
    font-size: 10px;
    font-weight: 700;
    color: #334155;
}
.mpk-meta-bottom {
    display: flex;
    justify-content: space-between;
    font-size: 8.5px;
    color: #64748b;
    margin-top: 6px;
}
@media print {
    @page { size: ' . $page_size . '; margin: 7mm; }
    body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; }
    .no-print, nav, .sidebar, .topbar { display: none !important; }
    .mpk-sheet { margin: 0 auto !important; box-shadow: none !important; page-break-inside: avoid; }
}
</style>';
    }
}

if (!function_exists('mpk_header')) {
    function mpk_header(array $inst, string $title, array $opts = []): string
    {
        $prefix = (string) ($opts['logo_prefix'] ?? '../');
        $logo = mpk_asset_url($inst['logo'] ?? '', $prefix);
        $name = (string) ($inst['name'] ?? 'Educational Institute');
        $subtitle = (string) ($opts['subtitle'] ?? '');
        $badge_text = (string) ($opts['badge'] ?? '');
        $qr_value = (string) ($opts['qr_value'] ?? '');
        $qr_label = (string) ($opts['qr_label'] ?? '');
        $qr_caption = (string) ($opts['qr_caption'] ?? 'Scan to verify');
        $photo_src = mpk_asset_url((string) ($opts['photo'] ?? ''), $prefix);
        $photo_initials = (string) ($opts['photo_initials'] ?? '');

        $logo_html = $logo !== ''
            ? '<img src="' . mpk_e($logo) . '" alt="Logo">'
            : '<div style="font-size:18px;font-weight:800;color:#14533c;">' . mpk_e(mpk_initials($name)) . '</div>';

        $pills = [];
        if ($badge_text !== '') {
            $pills[] = '<span class="mpk-tag-em">' . mpk_e($badge_text) . '</span>';
        }
        if (!empty($inst['estd'])) {
            $pills[] = '<span class="mpk-tag-soft">ESTD. ' . mpk_e($inst['estd']) . '</span>';
        }
        if (!empty($inst['code'])) {
            $pills[] = '<span class="mpk-tag-soft">' . mpk_e($inst['code']) . '</span>';
        }

        $line2_parts = [];
        if (!empty($inst['eiin'])) {
            $line2_parts[] = 'EIIN: <strong>' . mpk_e($inst['eiin']) . '</strong>';
        }
        if (!empty($inst['board'])) {
            $line2_parts[] = 'BOARD: <strong>' . mpk_e($inst['board']) . '</strong>';
        }
        $line3_parts = [];
        if (!empty($inst['phone'])) {
            $line3_parts[] = mpk_e($inst['phone']);
        }
        if (!empty($inst['email'])) {
            $line3_parts[] = mpk_e($inst['email']);
        }

        $right_html = '';
        if ($qr_value !== '') {
            $right_html = '<div class="mpk-right-slot">'
                . '<div class="mpk-qr-box"><div class="mpk-qr" data-qr="' . mpk_e($qr_value) . '" data-size="58"></div></div>'
                . ($qr_label !== '' ? '<div class="mpk-qr-code-txt">' . mpk_e($qr_label) . '</div>' : '')
                . ($qr_caption !== '' ? '<div style="font-size:8px;color:#64748b;">' . mpk_e($qr_caption) . '</div>' : '')
                . '</div>';
        } elseif ($photo_src !== '' || $photo_initials !== '') {
            $inner = $photo_src !== ''
                ? '<img src="' . mpk_e($photo_src) . '" alt="" style="width:100%;height:100%;object-fit:cover;">'
                : '<span style="font-size:13px;font-weight:700;color:#64748b;">' . mpk_e($photo_initials) . '</span>';
            $right_html = '<div class="mpk-right-slot"><div style="width:60px;height:68px;border:1.4px solid #94a3b8;border-radius:8px;background:#ffffff;display:flex;align-items:center;justify-content:center;overflow:hidden;">' . $inner . '</div></div>';
        }

        $html = '<div class="mpk-banner">'
            . '<div class="mpk-logo-card">' . $logo_html . '</div>'
            . '<div class="mpk-inst-center">'
            . '<div class="mpk-inst-name">' . mpk_e($name) . '</div>'
            . ($pills ? '<div class="mpk-meta-pills">' . implode('', $pills) . '</div>' : '')
            . (!empty($inst['address']) ? '<div class="mpk-inst-sub">' . mpk_e($inst['address']) . '</div>' : '')
            . ($line2_parts ? '<div class="mpk-inst-sub">' . implode(' &middot; ', $line2_parts) . '</div>' : '')
            . ($line3_parts ? '<div class="mpk-inst-sub">' . implode(' &middot; ', $line3_parts) . '</div>' : '')
            . '</div>'
            . $right_html
            . '</div>';

        if ($title !== '') {
            $sub = $subtitle !== '' ? '<div style="font-size:10.5px;font-weight:600;color:#475569;margin-top:2px;">' . mpk_e($subtitle) . '</div>' : '';
            $html .= '<div class="mpk-title-bar">' . mpk_e($title) . $sub . '</div>';
        }
        return $html;
    }
}

if (!function_exists('mpk_kpis')) {
    function mpk_kpis(array $items): string
    {
        if (!$items) {
            return '';
        }
        $out = '<div class="mpk-kpis">';
        foreach ($items as $it) {
            $tone = !empty($it['tone']) ? ' tone-' . mpk_e($it['tone']) : '';
            $out .= '<div class="mpk-kpi-card">'
                . '<div class="mpk-kpi-lbl">' . mpk_e($it['label'] ?? '') . '</div>'
                . '<div class="mpk-kpi-val' . $tone . '">' . mpk_e($it['value'] ?? '0') . '</div>'
                . '</div>';
        }
        return $out . '</div>';
    }
}

if (!function_exists('mpk_signatures')) {
    function mpk_signatures(array $cols, string $logo_prefix = '../'): string
    {
        if (!$cols) {
            return '';
        }
        $out = '<div class="mpk-sig-row">';
        foreach ($cols as $c) {
            $sig = !empty($c['img']) ? mpk_asset_url((string) $c['img'], $logo_prefix) : '';
            $img_html = $sig !== '' ? '<img src="' . mpk_e($sig) . '" alt="Signature">' : '';
            $out .= '<div class="mpk-sig-col">'
                . '<div class="mpk-sig-img-wrap">' . $img_html . '</div>'
                . '<div class="mpk-sig-line">' . mpk_e($c['label'] ?? '') . '</div>'
                . '</div>';
        }
        return $out . '</div>';
    }
}

if (!function_exists('mpk_footer')) {
    function mpk_footer(string $surface = 'table_print', bool $school_pref = true, string $left_note = ''): string
    {
        $gen = 'Generated on: ' . date('j M Y');
        $meta = '<div class="mpk-meta-bottom"><span>' . mpk_e($gen) . '</span>'
            . ($left_note !== '' ? '<span>' . mpk_e($left_note) . '</span>' : '')
            . '</div>';
        return erp_render_powered_by_block([
            'surface'     => $surface,
            'school_pref' => $school_pref,
            'size'        => 'full',
            'align'       => 'center',
            'border_top'  => false,
            'logo_prefix' => '../',
        ]) . $meta;
    }
}

if (!function_exists('mpk_qr_script')) {
    function mpk_qr_script(): string
    {
        return '<script>(function(){
function renderAll(){
  if (typeof QRCode === "undefined") return;
  document.querySelectorAll(".mpk-qr[data-qr]").forEach(function(el){
    if (el.dataset.qrDone === "1") return;
    var val = (el.dataset.qr || "").trim();
    var sz  = parseInt(el.dataset.size || "60", 10) || 60;
    if (!val) return;
    el.innerHTML = "";
    try {
      new QRCode(el, { text: val, width: sz, height: sz, colorDark: "#0f3f2d", colorLight: "#ffffff", correctLevel: QRCode.CorrectLevel.M });
      el.dataset.qrDone = "1";
    } catch (e) {}
  });
}
if (typeof QRCode === "undefined") {
  var s = document.createElement("script");
  s.src = "https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js";
  s.onload = renderAll;
  document.head.appendChild(s);
} else {
  renderAll();
}
})();</script>';
    }
}

if (!function_exists('mpk_render_hostel_report')) {
    /**
     * Standalone printable Hostel Report renderer (ready for hostel_dashboard.php print hook).
     */
    function mpk_render_hostel_report(PDO $pdo, array $hostels, array $residents, array $kpis): string
    {
        $inst = mpk_fetch_institute($pdo);
        $code = mpk_verify_code('HST', ($inst['code'] ?: $inst['name']) . date('Ym'));
        $html = mpk_css('portrait')
            . '<div class="mpk-sheet">'
            . mpk_header($inst, 'HOSTEL REPORT', [
                'badge'    => 'HOSTEL & BOARDING',
                'qr_value' => $code,
                'qr_label' => $inst['code'] ?: $code,
                'qr_caption' => '',
            ])
            . mpk_kpis([
                ['label' => 'Hostels', 'value' => (string) ($kpis['hostels'] ?? count($hostels))],
                ['label' => 'Rooms', 'value' => (string) ($kpis['rooms'] ?? 0)],
                ['label' => 'Seats', 'value' => (string) ($kpis['seats'] ?? 0)],
                ['label' => 'Residents', 'value' => (string) ($kpis['residents'] ?? count($residents))],
                ['label' => 'Expected Monthly Fee', 'value' => '৳' . number_format((float) ($kpis['expected_fee'] ?? 0), 0)],
            ])
            . '<div class="mpk-sec-title">Hostels &amp; Rooms</div>'
            . '<table class="mpk-table"><thead><tr>'
            . '<th>Hostel</th><th>Type</th><th>Warden</th><th class="tc">Rooms</th><th class="tc">Seats</th><th class="tc">Residents</th><th class="tc">Occupancy</th><th class="tr">Base Fee</th>'
            . '</tr></thead><tbody>';
        foreach ($hostels as $h) {
            $seats = max(1, (int) ($h['total_seats'] ?? ($h['seats'] ?? 0)));
            $occ = (int) ($h['occupied_seats'] ?? ($h['residents'] ?? 0));
            $pct = (int) round(($occ / $seats) * 100);
            $pill_cls = $pct >= 80 ? 'mpk-pill-green' : ($pct >= 40 ? 'mpk-pill-amber' : 'mpk-pill-red');
            $html .= '<tr>'
                . '<td><strong>' . mpk_e($h['hostel_name'] ?? ($h['name'] ?? '')) . '</strong></td>'
                . '<td>' . mpk_e(strtoupper((string) ($h['hostel_type'] ?? ($h['type'] ?? 'Hostel')))) . '</td>'
                . '<td>' . mpk_e($h['warden_info'] ?? ($h['warden'] ?? '—')) . '</td>'
                . '<td class="tc">' . (int) ($h['total_rooms'] ?? ($h['rooms'] ?? 0)) . '</td>'
                . '<td class="tc">' . (int) ($h['total_seats'] ?? ($h['seats'] ?? 0)) . '</td>'
                . '<td class="tc">' . $occ . '</td>'
                . '<td class="tc"><span class="' . $pill_cls . '">' . $pct . '%</span></td>'
                . '<td class="tr">৳' . number_format((float) ($h['base_fee'] ?? 0), 0) . '</td>'
                . '</tr>';
        }
        if (!$hostels) {
            $html .= '<tr><td colspan="8" class="tc">No hostels configured.</td></tr>';
        }
        $html .= '</tbody></table><div class="mpk-sec-title">Hostel Residents</div>'
            . '<table class="mpk-table"><thead><tr>'
            . '<th>Student</th><th>Roll</th><th>Class</th><th>Hostel</th><th class="tc">Room</th><th class="tc">Bed</th><th class="tr">Monthly Fee</th>'
            . '</tr></thead><tbody>';
        $sum_fee = 0.0;
        foreach ($residents as $idx => $r) {
            $fee = (float) ($r['monthly_fee'] ?? 0);
            $sum_fee += $fee;
            $cls_row = ($idx % 2 === 1) ? ' class="mpk-row-soft"' : '';
            $html .= '<tr' . $cls_row . '>'
                . '<td><strong>' . mpk_e($r['student_name'] ?? '') . '</strong>' . (!empty($r['roll_no']) ? ' (' . mpk_e($r['roll_no']) . ')' : '') . '</td>'
                . '<td>' . mpk_e($r['roll_no'] ?? '—') . '</td>'
                . '<td>' . mpk_e($r['class_name'] ?? '—') . '</td>'
                . '<td>' . mpk_e($r['hostel_name'] ?? '') . '</td>'
                . '<td class="tc">' . mpk_e($r['room_no'] ?? '') . '</td>'
                . '<td class="tc">' . mpk_e($r['bed_no'] ?? '—') . '</td>'
                . '<td class="tr">৳' . number_format($fee, 0) . '</td>'
                . '</tr>';
        }
        if (!$residents) {
            $html .= '<tr><td colspan="7" class="tc">No active residents found.</td></tr>';
        }
        $html .= '<tr class="mpk-row-total"><td colspan="6">Expected Monthly Fee</td><td class="tr">৳' . number_format($sum_fee, 0) . '</td></tr>'
            . '</tbody></table>'
            . mpk_signatures([
                ['label' => 'Prepared By'],
                ['label' => "Principal's Signature", 'img' => $inst['principal_sig'] ?? ''],
            ])
            . mpk_footer('table_print', true, 'Hostel Report')
            . '</div>'
            . mpk_qr_script();
        return $html;
    }
}
