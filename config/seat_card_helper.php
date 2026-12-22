<?php
// config/seat_card_helper.php - Exam Seat Plan কার্ডের ডিজাইন (Admin + Student পোর্টাল দুই জায়গায় একই)
require_once __DIR__ . '/branding_policy.php';
require_once __DIR__ . '/document_templates.php';
if (!function_exists('sc_e')) {
    function sc_e($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8'); }
}

if (!function_exists('sc_seat_templates')) {
    function sc_seat_templates(): array
    {
        return [
            'modern_card'          => 'Modern Card (Default 2×4)',
            'ribbon_10up'          => 'Ribbon Compact (2×5 — 10 Cards/Page)',
            'bench_bold_8up'       => 'Bench Bold Desk Label (2×4 — 8 Cards/Page)',
            'room_matrix'          => 'Notice-Board Room Matrix',
            'modern_emerald_8up'   => 'Modern Emerald Seat Card (2×4 — 8 Cards/Page)',
            'modern_emerald_roster'=> 'Modern Emerald Room Roster (3-Column)',
        ];
    }
}

if (!function_exists('sc_normalize_seat_template')) {
    function sc_normalize_seat_template(?string $tpl): string
    {
        $t = trim((string) ($tpl ?? ''));
        $valid = array_keys(sc_seat_templates());
        return in_array($t, $valid, true) ? $t : 'modern_card';
    }
}

if (!function_exists('sc_css')) {
    function sc_css(string $template = 'modern_card'): string
    {
        $tpl = sc_normalize_seat_template($template);
        $page_css = in_array($tpl, ['room_matrix', 'modern_emerald_roster'], true)
            ? '@page { size: A4 portrait; margin: 8mm 8mm 14mm 8mm; }'
            : '@page { size: A4 portrait; margin: 0; }';
        $css = '<style>' . "\n" . $page_css . "\n" . <<<'CSS'
@media print {
    /* অ্যাডমিন/স্টুডেন্ট লেআউট ও ব্রাউজার হেডার-ফুটার প্রিন্টে বাদ — শুধু সিট কার্ড ছাপা হবে */
    .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay { display: none !important; }
    html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
    .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; padding: 0 !important; }
    .content-body { padding: 0 !important; margin: 0 !important; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .sc-grid { display: grid !important; grid-template-columns: repeat(2, 93mm); justify-content: center; gap: 5mm !important; padding: 8mm !important; }
    .sc-grid .seatcard { width: 93mm !important; box-shadow: none !important; }
    .sc-page-10up, .sc-page-8up { margin: 0 !important; border: none !important; box-shadow: none !important; min-height: 0 !important; height: auto !important; page-break-inside: avoid; break-inside: avoid; page-break-after: always; break-after: page; }
    .sc-page-10up:last-child, .sc-page-8up:last-child { page-break-after: auto; break-after: auto; }
    .sc-room-block { box-shadow: none !important; border: 1px solid #94a3b8 !important; page-break-inside: avoid; break-inside: avoid; }
    .sc-room-block + .sc-room-block { page-break-before: always; break-before: page; }
    .sc-rm-foot { position: fixed !important; bottom: 0 !important; left: 0 !important; right: 0 !important; background: #ffffff !important; border-top: 1px solid #cbd5e1 !important; padding: 3px 2px 0 !important; margin: 0 !important; z-index: 9999 !important; }
}
.sc-grid { display: flex; flex-wrap: wrap; justify-content: center; align-items: stretch; gap: 16px; }
.seatcard {
    position: relative; width: 390px; max-width: 100%; background: #fff; overflow: hidden;
    border: 1.4px solid #cbd5e1; border-radius: 10px; padding: 14px 16px 12px;
    display: flex; flex-direction: column; box-sizing: border-box;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #111827;
    box-shadow: 0 3px 14px rgba(15,23,42,.08); page-break-inside: avoid; break-inside: avoid; text-align: left;
}
.seatcard .sc-head {
    display: flex; align-items: center; gap: 12px; margin-bottom: 10px;
}
.seatcard .sc-logo {
    width: 62px; height: 62px; flex: 0 0 62px;
    display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.seatcard .sc-logo img { max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; image-rendering: -webkit-optimize-contrast; }
.seatcard .sc-logo span {
    width: 50px; height: 50px; border-radius: 50%; border: 2px solid #1e3a8a; color: #1e3a8a;
    font-weight: 800; font-size: 21px; display: flex; align-items: center; justify-content: center;
}
.seatcard .sc-inst { flex: 1; min-width: 0; text-align: center; }
.seatcard .sc-inst b { display: block; font-size: 15.5px; font-weight: 800; color: #1e3a8a; line-height: 1.2; letter-spacing: .15px; overflow-wrap: break-word; }
.seatcard .sc-inst small { display: block; font-size: 12.5px; font-weight: 500; color: #475569; margin-top: 3px; line-height: 1.25; }
.seatcard .sc-room-pill {
    display: inline-block; margin-top: 4px; padding: 1px 9px; border-radius: 999px;
    background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a;
    font-size: 10.5px; font-weight: 700; letter-spacing: .3px;
}
.seatcard .sc-ribbon {
    text-align: center; font-weight: 800; font-size: 13.5px; letter-spacing: 1px;
    text-transform: uppercase; color: #1e293b; padding: 2px 4px 10px;
}
.seatcard .sc-ribbon em { font-style: normal; color: #0f766e; }
.seatcard .sc-body {
    flex: 1 1 auto; display: flex; align-items: flex-start; justify-content: center; gap: 14px; padding: 2px 8px 10px;
}
.seatcard .sc-body.sc-no-photo .sc-info { width: 100%; max-width: 260px; margin: 0 auto; }
.seatcard .sc-photo {
    width: 76px; height: 92px; flex: 0 0 76px; object-fit: cover; border: 1.5px solid #cbd5e1; border-radius: 6px; background: #f8fafc;
    display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 10.5px;
}
.seatcard .sc-info { flex: 1; min-width: 0; }
.seatcard .sc-name { font-size: 16.5px; font-weight: 800; color: #0f172a; margin-bottom: 9px; line-height: 1.2; word-break: break-word; }
.seatcard .sc-body.sc-with-photo .sc-name { font-size: 15.5px; margin-bottom: 7px; }
.seatcard .sc-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 18px; }
.seatcard .sc-grid2 div { min-width: 0; }
.seatcard .sc-grid2 span { display: block; font-size: 9.5px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; line-height: 1.2; }
.seatcard .sc-grid2 b { display: block; color: #0f172a; font-size: 14px; font-weight: 800; line-height: 1.25; margin-top: 1px; overflow-wrap: break-word; }
.seatcard .sc-foot {
    margin-top: auto; display: flex; align-items: flex-end; justify-content: space-between; gap: 10px;
    padding-top: 8px; border-top: 1px solid #f1f5f9;
}
.seatcard .sc-sid span { display: block; font-size: 9.5px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: .5px; line-height: 1.2; }
.seatcard .sc-sid b { display: block; font-size: 17px; font-weight: 800; color: #1e3a8a; letter-spacing: .4px; line-height: 1.15; margin-top: 1px; }
.seatcard .sc-brand { text-align: right; line-height: 1.1; flex: 0 0 auto; }
.seatcard .sc-pow-lbl { display: block; font-size: 7.5px; font-style: italic; color: #64748b; }
.seatcard .sc-pow-logo { height: 15px; width: auto; display: block; margin: 2px 0 0 auto; }

/* ====== Ribbon 10-Up Compact Seat Plan (2x5 = 10 per A4 Portrait) ====== */
.sc-pages-wrap { display: flex; flex-direction: column; align-items: center; gap: 18px; }
.sc-page-10up {
    width: 210mm; min-height: 292mm; padding: 6mm 6mm; box-sizing: border-box; background: #fff;
    display: grid; grid-template-columns: repeat(2, 97mm); grid-auto-rows: 54.5mm; justify-content: space-between; align-content: start; gap: 3mm 4mm;
    border: 1px dashed #cbd5e1;
}
.sc-rib-card {
    position: relative; width: 97mm; height: 54.5mm; box-sizing: border-box; background: #fff;
    border: 1.2px dashed #94a3b8; border-radius: 6px; padding: 6px 8px 5px;
    display: flex; flex-direction: column; font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a;
    overflow: hidden; page-break-inside: avoid; break-inside: avoid; text-align: left;
}
.sc-rib-card::before {
    content: ""; position: absolute; inset: 2.5px; border: 1px solid #cbd5e1; border-radius: 4px; pointer-events: none;
}
.sc-rib-top { display: flex; align-items: flex-start; gap: 7px; position: relative; z-index: 1; }
.sc-rib-logo { width: 32px; height: 32px; flex: 0 0 32px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.sc-rib-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.sc-rib-logo span { width: 28px; height: 28px; border-radius: 50%; border: 1.5px solid #0f766e; color: #0f766e; font-weight: 800; font-size: 13px; display: flex; align-items: center; justify-content: center; }
.sc-rib-head { flex: 1; min-width: 0; text-align: center; }
.sc-rib-inst { font-size: 10.5px; font-weight: 800; color: #0f172a; line-height: 1.15; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sc-rib-exam { font-size: 8.5px; color: #475569; font-weight: 600; line-height: 1.2; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sc-rib-pill-wrap { margin-top: 2px; display: flex; align-items: center; justify-content: center; gap: 5px; }
.sc-rib-banner {
    display: inline-block; padding: 1.5px 12px; border-radius: 999px;
    background: linear-gradient(135deg, #0d9488, #0f766e); color: #fff;
    font-size: 8.5px; font-weight: 800; letter-spacing: .5px; text-transform: uppercase;
}
.sc-rib-room {
    display: inline-block; padding: 1px 7px; border-radius: 999px;
    background: #fef3c7; border: 1px solid #f59e0b; color: #92400e; font-size: 8.5px; font-weight: 800;
}
.sc-rib-photo {
    width: 38px; height: 44px; flex: 0 0 38px; border: 1px solid #94a3b8; border-radius: 4px; background: #f8fafc;
    overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 7.5px; color: #94a3b8;
}
.sc-rib-photo img { width: 100%; height: 100%; object-fit: cover; }
.sc-rib-grid {
    position: relative; z-index: 1; margin-top: 5px; display: grid; grid-template-columns: 1.15fr 1fr; gap: 2px 8px;
    font-size: 9px; line-height: 1.28; flex: 1 1 auto; align-content: center;
}
.sc-rib-kv { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sc-rib-kv span { color: #64748b; font-weight: 600; }
.sc-rib-kv b { color: #0f172a; font-weight: 700; }
.sc-rib-foot {
    position: relative; z-index: 1; margin-top: auto; padding-top: 3px; border-top: 1px dashed #e2e8f0;
    display: flex; justify-content: space-between; align-items: center; font-size: 7.5px; color: #64748b;
}
.sc-rib-pow { display: inline-flex; align-items: center; gap: 3px; }
.sc-rib-pow img { height: 10px; width: auto; }

/* ====== Bench Bold Desk Label (2x4 = 8 per A4 Portrait) ====== */
.sc-page-8up {
    width: 210mm; min-height: 292mm; padding: 7mm 7mm; box-sizing: border-box; background: #fff;
    display: grid; grid-template-columns: repeat(2, 95mm); grid-auto-rows: 67.5mm; justify-content: space-between; align-content: start; gap: 4mm;
    border: 1px dashed #cbd5e1;
}
.sc-bench-card {
    position: relative; width: 95mm; height: 67.5mm; box-sizing: border-box; background: #fff;
    border: 2.5px solid #0f172a; border-radius: 6px; padding: 7px 10px;
    display: flex; flex-direction: column; font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a;
    overflow: hidden; page-break-inside: avoid; break-inside: avoid; text-align: left;
}
.sc-bench-top {
    display: flex; justify-content: space-between; align-items: center; gap: 8px;
    border-bottom: 2px solid #0f172a; padding-bottom: 4px; margin-bottom: 6px;
}
.sc-bench-inst { font-size: 10.5px; font-weight: 800; color: #0f172a; text-transform: uppercase; line-height: 1.15; flex: 1; min-width: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sc-bench-term { font-size: 8.5px; color: #475569; font-weight: 600; }
.sc-bench-room { background: #0f172a; color: #fff; padding: 2px 9px; border-radius: 4px; font-size: 11px; font-weight: 900; letter-spacing: .3px; white-space: nowrap; }
.sc-bench-mid { display: flex; align-items: center; gap: 10px; flex: 1 1 auto; }
.sc-bench-rollbox {
    flex: 0 0 auto; min-width: 78px; border: 2px solid #1e3a8a; border-radius: 6px; text-align: center; padding: 4px 8px; background: #eff6ff;
}
.sc-bench-rollbox span { display: block; font-size: 8px; font-weight: 800; text-transform: uppercase; color: #1e3a8a; letter-spacing: .5px; }
.sc-bench-rollbox b { display: block; font-size: 24px; font-weight: 900; color: #0f172a; line-height: 1.05; }
.sc-bench-meta { flex: 1; min-width: 0; }
.sc-bench-name { font-size: 13px; font-weight: 800; color: #0f172a; line-height: 1.2; margin-bottom: 4px; }
.sc-bench-sub { font-size: 10px; color: #334155; font-weight: 600; line-height: 1.35; }
.sc-bench-photo { width: 46px; height: 56px; flex: 0 0 46px; border: 1.5px solid #0f172a; border-radius: 4px; overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 8px; color: #94a3b8; }
.sc-bench-photo img { width: 100%; height: 100%; object-fit: cover; }
.sc-bench-foot {
    margin-top: auto; padding-top: 4px; border-top: 1px solid #cbd5e1; display: flex; justify-content: space-between; align-items: center;
    font-size: 9px; font-weight: 700; color: #1e293b;
}

/* ====== Notice-Board Room Matrix ====== */
.sc-matrix-wrap { max-width: 980px; margin: 0 auto; display: flex; flex-direction: column; gap: 18px; }
.sc-room-block {
    background: #fff; border: 1.5px solid #1e3a8a; border-radius: 8px; padding: 14px 16px;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a;
    box-shadow: 0 2px 10px rgba(15,23,42,.06);
}
.sc-rm-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; border-bottom: 2px solid #1e3a8a; padding-bottom: 8px; margin-bottom: 10px; }
.sc-rm-brand { display: flex; align-items: center; gap: 10px; }
.sc-rm-brand img { max-height: 44px; max-width: 44px; object-fit: contain; }
.sc-rm-title h5 { margin: 0; font-size: 16px; font-weight: 800; color: #1e3a8a; }
.sc-rm-title small { color: #475569; font-weight: 600; font-size: 11.5px; }
.sc-rm-pill { background: #1e3a8a; color: #fff; padding: 5px 14px; border-radius: 6px; font-weight: 800; font-size: 13px; text-align: right; }
.sc-rm-pill small { display: block; font-size: 10px; font-weight: 500; opacity: .88; }
.sc-rm-tbl { width: 100%; border-collapse: collapse; font-size: 11.5px; }
.sc-rm-tbl th { background: #f1f5f9; color: #0f172a; font-weight: 700; border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
.sc-rm-tbl td { border: 1px solid #cbd5e1; padding: 4px 7px; vertical-align: middle; }
.sc-rm-tbl tbody tr:nth-child(even) { background: #f8fafc; }
.sc-rm-foot { margin-top: 10px; display: flex; justify-content: space-between; align-items: center; font-size: 10px; color: #64748b; }

/* ====== Grayscale Print Mode (.sc-grid.sc-gray / .sc-pages-wrap.sc-gray / .sc-matrix-wrap.sc-gray) ====== */
.sc-grid.sc-gray img, .sc-pages-wrap.sc-gray img, .sc-matrix-wrap.sc-gray img { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
.sc-grid.sc-gray .seatcard,
.sc-pages-wrap.sc-gray .sc-rib-card,
.sc-pages-wrap.sc-gray .sc-bench-card,
.sc-matrix-wrap.sc-gray .sc-room-block { border-color: #1f2937 !important; }
.sc-grid.sc-gray .seatcard .sc-logo span,
.sc-grid.sc-gray .seatcard .sc-inst b,
.sc-grid.sc-gray .seatcard .sc-ribbon,
.sc-grid.sc-gray .seatcard .sc-ribbon em,
.sc-grid.sc-gray .seatcard .sc-sid b,
.sc-pages-wrap.sc-gray .sc-rib-logo span,
.sc-pages-wrap.sc-gray .sc-bench-rollbox span,
.sc-matrix-wrap.sc-gray .sc-rm-title h5 { color: #111827 !important; border-color: #111827 !important; }
.sc-grid.sc-gray .seatcard .sc-room-pill,
.sc-pages-wrap.sc-gray .sc-rib-room,
.sc-pages-wrap.sc-gray .sc-bench-rollbox { background: #f3f4f6 !important; border-color: #4b5563 !important; color: #111827 !important; }
.sc-pages-wrap.sc-gray .sc-rib-banner,
.sc-pages-wrap.sc-gray .sc-bench-room,
.sc-matrix-wrap.sc-gray .sc-rm-pill { background: #1f2937 !important; color: #fff !important; }
.sc-grid.sc-gray .seatcard .sc-photo,
.sc-pages-wrap.sc-gray .sc-rib-photo,
.sc-pages-wrap.sc-gray .sc-bench-photo { border-color: #374151 !important; }

/* ====== Modern Emerald Seat Card (2x4 = 8 Cards/Page) ====== */
.sc-me-card {
    width: 95mm; height: 67.5mm; box-sizing: border-box; background: #ffffff;
    border: 1.5px solid #14533c; border-radius: 9px; padding: 7px 9px;
    display: flex; flex-direction: column; font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a;
    overflow: hidden; page-break-inside: avoid; break-inside: avoid; text-align: left;
}
.sc-me-head {
    background: #edf5f1; border-bottom: 1.5px solid #14533c; border-radius: 6px; padding: 5px 8px;
    display: flex; align-items: center; justify-content: space-between; gap: 6px; margin-bottom: 5px;
}
.sc-me-logo { width: 26px; height: 26px; border-radius: 6px; background: #fff; border: 1px solid #cfe0d6; display: flex; align-items: center; justify-content: center; overflow: hidden; flex: 0 0 26px; }
.sc-me-logo img { width: 100%; height: 100%; object-fit: contain; }
.sc-me-inst { font-size: 10px; font-weight: 800; color: #0f3f2d; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sc-me-addr { font-size: 7.5px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.sc-me-tag { font-size: 7.8px; font-weight: 800; color: #14533c; letter-spacing: .3px; white-space: nowrap; }
.sc-me-exam {
    background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; padding: 3px 7px;
    display: flex; align-items: center; justify-content: space-between; gap: 6px; font-size: 8.5px; margin-bottom: 6px;
}
.sc-me-body { display: flex; align-items: center; gap: 7px; flex: 1 1 auto; }
.sc-me-init {
    width: 40px; height: 40px; border-radius: 50%; background: #edf5f1; color: #14533c; border: 1px solid #cfe0d6;
    display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 13px; flex: 0 0 40px; overflow: hidden;
}
.sc-me-init img { width: 100%; height: 100%; object-fit: cover; }
.sc-me-stu { flex: 1.1; border: 1px solid #e2e8f0; border-radius: 6px; padding: 5px 7px; min-width: 0; }
.sc-me-stu .lbl { font-size: 7px; color: #64748b; text-transform: uppercase; font-weight: 700; }
.sc-me-stu .roll { font-size: 14px; font-weight: 800; color: #0f172a; line-height: 1.1; margin-bottom: 2px; }
.sc-me-stu .nm { font-size: 9px; font-weight: 700; color: #1e293b; line-height: 1.2; }
.sc-me-seat { flex: 0.9; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 5px 7px; text-align: center; }
.sc-me-seat .lbl { font-size: 7.5px; color: #64748b; }
.sc-me-seat .rm { font-size: 11px; font-weight: 800; color: #0f172a; margin-bottom: 2px; }
.sc-me-seat .num { font-size: 16px; font-weight: 800; color: #14533c; line-height: 1.05; }

/* ====== Modern Emerald Room Roster (3-Col) ====== */
.sc-er-block {
    background: #ffffff; border: 1.4px solid #cbd9d1; border-radius: 10px; padding: 12px 14px;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a; page-break-inside: avoid; break-inside: avoid;
}
.sc-er-head {
    background: #edf5f1; border-radius: 8px; padding: 9px 12px; display: flex; justify-content: space-between; align-items: center; gap: 10px; margin-bottom: 10px;
}
.sc-er-room-bar {
    background: #f1f5f9; border: 1px solid #cbd5e1; border-radius: 6px; padding: 4px 10px;
    display: flex; justify-content: space-between; font-size: 11px; font-weight: 700; color: #0f3f2d; margin-bottom: 6px;
}
.sc-er-grid3 {
    display: grid; grid-template-columns: repeat(3, 1fr); gap: 3px 10px; font-size: 10px;
    border: 1px solid #e2e8f0; border-radius: 6px; padding: 6px 8px; background: #fff;
}
.sc-er-item { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; padding: 2px 3px; border-bottom: 1px solid #f1f5f9; }
</style>
CSS;
        return $css;
    }
}

/**
 * একটা Seat Card এর HTML রিটার্ন করে।
 * $d: institute, logo, room, term, part, year, name, class, shift, section, roll, student_id, photo, show_photo
 */
if (!function_exists('sc_card')) {
    function sc_card(array $d): string
    {
        $logo = ac_asset_url($d['logo'] ?? '');
        $photo = ac_asset_url($d['photo'] ?? '');
        $inst = trim((string) ($d['institute'] ?? ''));
        $room = trim((string) ($d['room'] ?? ''));
        $part = trim((string) ($d['part'] ?? ''));
        $is_adm = !empty($d['is_admission']);
        $show_photo = !empty($d['show_photo']);
        $school_pow = !array_key_exists('show_powered_by', $d) || !empty($d['show_powered_by']);
        $show_powered = erp_branding_resolve_show('seat_plan', $school_pow);
        ob_start(); ?>
        <div class="seatcard">
            <div class="sc-head">
                <div class="sc-logo">
                    <?php if ($logo !== ''): ?><img src="<?php echo sc_e($logo); ?>" alt="Logo">
                    <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <div class="sc-inst">
                    <b><?php echo sc_e($inst); ?></b>
                    <small><?php echo sc_e($d['term'] ?? ''); ?></small>
                    <?php if ($room !== ''): ?>
                        <div class="sc-room-pill">Room: <?php echo sc_e($room); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="sc-ribbon"><?php echo $is_adm ? 'Admission Seat Layout' : 'Seat Layout'; ?> - <?php echo sc_e($d['year'] ?? ''); ?><?php echo $part !== '' ? ' <em>(' . sc_e($part) . ')</em>' : ''; ?></div>
            <div class="sc-body <?php echo $show_photo ? 'sc-with-photo' : 'sc-no-photo'; ?>">
                <?php if ($show_photo): ?>
                    <?php if ($photo !== ''): ?>
                        <img class="sc-photo" src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>
                        <div class="sc-photo">Photo</div>
                    <?php endif; ?>
                <?php endif; ?>
                <div class="sc-info">
                    <div class="sc-name"><?php echo sc_e($d['name'] ?? ''); ?></div>
                    <div class="sc-grid2">
                        <div><span>Class</span><b><?php echo sc_e(($d['class'] ?? '') !== '' ? $d['class'] : '-'); ?></b></div>
                        <div><span><?php echo $is_adm ? 'App. No' : 'Roll No'; ?></span><b><?php echo sc_e(($d['roll'] ?? '') !== '' ? $d['roll'] : '-'); ?></b></div>
                        <div><span>Shift</span><b><?php echo sc_e(($d['shift'] ?? '') !== '' ? $d['shift'] : '-'); ?></b></div>
                        <div><span>Section</span><b><?php echo sc_e(($d['section'] ?? '') !== '' ? $d['section'] : '-'); ?></b></div>
                    </div>
                </div>
            </div>
            <div class="sc-foot">
                <div class="sc-sid"><span><?php echo $is_adm ? 'Applicant ID' : 'Student ID'; ?></span><b><?php echo sc_e($d['student_id'] ?? ''); ?></b></div>
                <?php
                $sc_pow_html = erp_render_powered_by_block(['surface' => 'seat_plan', 'school_pref' => $school_pow, 'size' => 'pos', 'align' => 'right']);
                if ($sc_pow_html !== ''):
                ?>
                <div style="flex:0 0 auto;"><?php echo $sc_pow_html; ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('sc_card_ribbon_10up')) {
    function sc_card_ribbon_10up(array $d): string
    {
        $logo = ac_asset_url($d['logo'] ?? '');
        $photo = ac_asset_url($d['photo'] ?? '');
        $inst = trim((string) ($d['institute'] ?? ''));
        $room = trim((string) ($d['room'] ?? ''));
        $part = trim((string) ($d['part'] ?? ''));
        $is_adm = !empty($d['is_admission']);
        $show_photo = !empty($d['show_photo']);
        $school_pow = !array_key_exists('show_powered_by', $d) || !empty($d['show_powered_by']);
        $show_powered = erp_branding_resolve_show('seat_plan', $school_pow);
        $exam_lbl = trim((string) ($d['term'] ?? '')) . ($part !== '' ? ' (' . $part . ')' : '') . (trim((string) ($d['year'] ?? '')) !== '' ? ' - ' . trim((string) $d['year']) : '');
        ob_start(); ?>
        <div class="sc-rib-card">
            <div class="sc-rib-top">
                <div class="sc-rib-logo">
                    <?php if ($logo !== ''): ?><img src="<?php echo sc_e($logo); ?>" alt="Crest">
                    <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <div class="sc-rib-head">
                    <div class="sc-rib-inst"><?php echo sc_e($inst); ?></div>
                    <?php if ($exam_lbl !== ''): ?><div class="sc-rib-exam"><?php echo sc_e($exam_lbl); ?></div><?php endif; ?>
                    <div class="sc-rib-pill-wrap">
                        <span class="sc-rib-banner"><?php echo $is_adm ? 'Admission Seat Plan' : 'Seat Plan'; ?></span>
                        <?php if ($room !== ''): ?><span class="sc-rib-room">Room: <?php echo sc_e($room); ?></span><?php endif; ?>
                    </div>
                </div>
                <?php if ($show_photo): ?>
                <div class="sc-rib-photo">
                    <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>Photo<?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="sc-rib-grid">
                <div class="sc-rib-kv"><span>Name: </span><b><?php echo sc_e(($d['name'] ?? '') ?: '-'); ?></b></div>
                <div class="sc-rib-kv"><span><?php echo $is_adm ? 'App. ID' : 'ID No'; ?>: </span><b><?php echo sc_e(($d['student_id'] ?? '') ?: '-'); ?></b></div>
                <div class="sc-rib-kv"><span>Class: </span><b><?php echo sc_e(($d['class'] ?? '') ?: '-'); ?></b></div>
                <div class="sc-rib-kv"><span>Group: </span><b><?php echo sc_e(($d['group'] ?? '') ?: '-'); ?></b></div>
                <div class="sc-rib-kv"><span><?php echo $is_adm ? 'App. No' : 'Roll'; ?>: </span><b><?php echo sc_e(($d['roll'] ?? '') ?: '-'); ?></b></div>
                <div class="sc-rib-kv"><span>Section: </span><b><?php echo sc_e(($d['section'] ?? '') ?: '-'); ?></b></div>
            </div>
            <div class="sc-rib-foot" style="align-items:flex-end;">
                <span>Shift: <strong><?php echo sc_e(($d['shift'] ?? '') ?: '—'); ?></strong></span>
                <?php
                $sc_pow_html = erp_render_powered_by_block(['surface' => 'seat_plan', 'school_pref' => $school_pow, 'size' => 'pos', 'align' => 'right']);
                if ($sc_pow_html !== ''):
                ?>
                <span style="flex:0 0 auto;"><?php echo $sc_pow_html; ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('sc_card_bench_bold_8up')) {
    function sc_card_bench_bold_8up(array $d): string
    {
        $photo = ac_asset_url($d['photo'] ?? '');
        $inst = trim((string) ($d['institute'] ?? ''));
        $room = trim((string) ($d['room'] ?? ''));
        $part = trim((string) ($d['part'] ?? ''));
        $is_adm = !empty($d['is_admission']);
        $show_photo = !empty($d['show_photo']);
        $school_pow = !array_key_exists('show_powered_by', $d) || !empty($d['show_powered_by']);
        $show_powered = erp_branding_resolve_show('seat_plan', $school_pow);
        $exam_lbl = trim((string) ($d['term'] ?? '')) . ($part !== '' ? ' (' . $part . ')' : '') . (trim((string) ($d['year'] ?? '')) !== '' ? ' - ' . trim((string) $d['year']) : '');
        ob_start(); ?>
        <div class="sc-bench-card">
            <div class="sc-bench-top">
                <div style="min-width:0;flex:1;">
                    <div class="sc-bench-inst"><?php echo sc_e($inst); ?></div>
                    <?php if ($exam_lbl !== ''): ?><div class="sc-bench-term"><?php echo sc_e($exam_lbl); ?></div><?php endif; ?>
                </div>
                <div class="sc-bench-room"><?php echo $room !== '' ? 'ROOM: ' . sc_e($room) : 'SEAT LABEL'; ?></div>
            </div>
            <div class="sc-bench-mid">
                <div class="sc-bench-rollbox">
                    <span><?php echo $is_adm ? 'App. No' : 'Roll No'; ?></span>
                    <b><?php echo sc_e(($d['roll'] ?? '') !== '' ? $d['roll'] : '-'); ?></b>
                </div>
                <div class="sc-bench-meta">
                    <div class="sc-bench-name"><?php echo sc_e(($d['name'] ?? '') ?: '—'); ?></div>
                    <div class="sc-bench-sub">
                        Class: <strong><?php echo sc_e(($d['class'] ?? '') ?: '-'); ?></strong>
                        <?php if (trim((string) ($d['section'] ?? '')) !== ''): ?> | Sec: <strong><?php echo sc_e($d['section']); ?></strong><?php endif; ?>
                        <br>
                        Shift: <strong><?php echo sc_e(($d['shift'] ?? '') ?: '-'); ?></strong>
                        <?php if (trim((string) ($d['group'] ?? '')) !== ''): ?> | Grp: <strong><?php echo sc_e($d['group']); ?></strong><?php endif; ?>
                    </div>
                </div>
                <?php if ($show_photo): ?>
                <div class="sc-bench-photo">
                    <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>Photo<?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="sc-bench-foot" style="align-items:flex-end;">
                <span>ID: <?php echo sc_e(($d['student_id'] ?? '') ?: '—'); ?></span>
                <?php
                $sc_pow_html = erp_render_powered_by_block(['surface' => 'seat_plan', 'school_pref' => $school_pow, 'size' => 'pos', 'align' => 'right']);
                if ($sc_pow_html !== ''):
                ?>
                <span style="flex:0 0 auto;"><?php echo $sc_pow_html; ?></span>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('sc_render_seat_plan')) {
    function sc_render_seat_plan(array $cards, array $opts = []): string
    {
        $tpl = sc_normalize_seat_template($opts['template'] ?? 'modern_card');
        $gray = (($opts['color_mode'] ?? 'color') === 'grayscale');
        $gray_cls = $gray ? ' sc-gray' : '';
        if ($tpl === 'modern_emerald_8up') {
            $html = '<div class="sc-pages-wrap' . $gray_cls . '">';
            foreach (array_chunk($cards, 8) as $chunk) {
                $html .= '<div class="sc-page-8up">';
                foreach ($chunk as $idx => $c) {
                    $inst = trim((string) ($c['institute'] ?? ''));
                    $addr = trim((string) ($c['address'] ?? ''));
                    $logo = !empty($c['logo']) ? ac_asset_url($c['logo']) : '';
                    $ph = !empty($c['show_photo']) && !empty($c['photo']) ? ac_asset_url($c['photo']) : '';
                    $nm = trim((string) ($c['name'] ?? 'Student'));
                    $init = mb_strtoupper(mb_substr($nm, 0, 2));
                    $term = trim((string) ($c['term'] ?? ''));
                    $cls_sec = trim(implode(' · ', array_filter([trim((string) ($c['class'] ?? '')), trim((string) ($c['section'] ?? ''))])));
                    $rm = trim((string) ($c['room'] ?? '')) ?: 'TBA';
                    $seat = trim((string) ($c['seat_no'] ?? ($c['bench'] ?? ($idx + 1))));
                    $html .= '<div class="sc-me-card">'
                        . '<div class="sc-me-head">'
                        . '<div style="display:flex;align-items:center;gap:6px;min-width:0;flex:1;">'
                        . '<div class="sc-me-logo">' . ($logo !== '' ? '<img src="' . sc_e($logo) . '" alt="">' : '<span style="font-weight:800;color:#14533c;font-size:10px;">' . sc_e(mb_substr($inst ?: 'S', 0, 1)) . '</span>') . '</div>'
                        . '<div style="min-width:0;"><div class="sc-me-inst">' . sc_e($inst ?: 'School') . '</div>' . ($addr !== '' ? '<div class="sc-me-addr">' . sc_e($addr) . '</div>' : '') . '</div>'
                        . '</div>'
                        . '<div class="sc-me-tag">EXAM SEAT CARD</div>'
                        . '</div>'
                        . '<div class="sc-me-exam"><strong style="color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' . sc_e($term ?: 'Examination') . '</strong><span style="color:#475569;white-space:nowrap;">' . sc_e($cls_sec) . '</span></div>'
                        . '<div class="sc-me-body">'
                        . '<div class="sc-me-init">' . ($ph !== '' ? '<img src="' . sc_e($ph) . '" alt="">' : sc_e($init)) . '</div>'
                        . '<div class="sc-me-stu"><div class="lbl">ROLL</div><div class="roll">' . sc_e(($c['roll'] ?? '') ?: '—') . '</div><div class="lbl">NAME</div><div class="nm">' . sc_e($nm) . '</div></div>'
                        . '<div class="sc-me-seat"><div class="lbl">Room</div><div class="rm">' . sc_e($rm) . '</div><div class="lbl">Seat</div><div class="num">' . sc_e($seat) . '</div></div>'
                        . '</div></div>';
                }
                $html .= '</div>';
            }
            return $html . '</div>';
        }
        if ($tpl === 'modern_emerald_roster') {
            $groups = [];
            foreach ($cards as $c) {
                $rk = trim((string) ($c['room'] ?? ''));
                $groups[$rk !== '' ? $rk : 'General Room'][] = $c;
            }
            $first = $cards[0] ?? [];
            $inst = trim((string) ($opts['institute'] ?? ($first['institute'] ?? '')));
            $logo = ac_asset_url($opts['logo'] ?? ($first['logo'] ?? ''));
            $term = trim((string) ($opts['term'] ?? ($first['term'] ?? '')));
            $year = trim((string) ($opts['year'] ?? ($first['year'] ?? '')));
            $school_pow = !array_key_exists('show_powered_by', $opts) || !empty($opts['show_powered_by']);
            $html = '<div class="sc-matrix-wrap' . $gray_cls . '"><div class="sc-er-block">'
                . '<div class="sc-er-head">'
                . '<div style="display:flex;align-items:center;gap:10px;">'
                . ($logo !== '' ? '<img src="' . sc_e($logo) . '" style="max-height:40px;max-width:40px;border-radius:6px;">' : '')
                . '<div><h5 style="margin:0;font-weight:800;color:#0f3f2d;">' . sc_e($inst) . '</h5>'
                . '<small style="color:#475569;font-weight:600;">Exam Seat Plan — ' . sc_e($term) . ($year !== '' ? ' · ' . sc_e($year) : '') . '</small></div>'
                . '</div>'
                . '<div style="font-size:11px;font-weight:700;color:#0f3f2d;">Students: ' . count($cards) . ' · Rooms: ' . count($groups) . '</div>'
                . '</div>';
            foreach ($groups as $rname => $list) {
                $html .= '<div class="sc-er-room-bar"><span>Room: ' . sc_e($rname) . '</span><span>Seat 1–' . count($list) . ' (' . count($list) . ')</span></div>'
                    . '<div class="sc-er-grid3">';
                foreach ($list as $idx => $c) {
                    $seat = trim((string) ($c['seat_no'] ?? ($idx + 1)));
                    $html .= '<div class="sc-er-item"><strong style="color:#14533c;">#' . sc_e($seat) . '</strong> · <strong>' . sc_e(($c['roll'] ?? '') ?: '—') . '</strong> — ' . sc_e($c['name'] ?? '') . '</div>';
                }
                $html .= '</div><div style="height:8px;"></div>';
            }
            $html .= '<div style="margin-top:6px;">' . erp_render_powered_by_block(['surface' => 'seat_plan', 'school_pref' => $school_pow, 'size' => 'full', 'align' => 'center']) . '</div></div></div>';
            return $html;
        }
        if ($tpl === 'ribbon_10up') {
            $html = '<div class="sc-pages-wrap' . $gray_cls . '">';
            foreach (array_chunk($cards, 10) as $chunk) {
                $html .= '<div class="sc-page-10up">';
                foreach ($chunk as $c) { $html .= sc_card_ribbon_10up($c); }
                $html .= '</div>';
            }
            return $html . '</div>';
        }
        if ($tpl === 'bench_bold_8up') {
            $html = '<div class="sc-pages-wrap' . $gray_cls . '">';
            foreach (array_chunk($cards, 8) as $chunk) {
                $html .= '<div class="sc-page-8up">';
                foreach ($chunk as $c) { $html .= sc_card_bench_bold_8up($c); }
                $html .= '</div>';
            }
            return $html . '</div>';
        }
        if ($tpl === 'room_matrix') {
            $groups = [];
            foreach ($cards as $c) {
                $rk = trim((string) ($c['room'] ?? ''));
                $rlabel = $rk !== '' ? $rk : 'All / General Room';
                $groups[$rlabel][] = $c;
            }
            $first = $cards[0] ?? [];
            $inst = trim((string) ($opts['institute'] ?? ($first['institute'] ?? '')));
            $logo = ac_asset_url($opts['logo'] ?? ($first['logo'] ?? ''));
            $term = trim((string) ($opts['term'] ?? ($first['term'] ?? '')));
            $part = trim((string) ($opts['part'] ?? ($first['part'] ?? '')));
            $year = trim((string) ($opts['year'] ?? ($first['year'] ?? '')));
            $show_photo = !empty($opts['show_photo']);
            $school_pow = !array_key_exists('show_powered_by', $opts) || !empty($opts['show_powered_by']);
            $show_powered = erp_branding_resolve_show('seat_plan', $school_pow);

            $html = '<div class="sc-matrix-wrap' . $gray_cls . '">';
            foreach ($groups as $rname => $list) {
                $html .= '<div class="sc-room-block">';
                $html .= '<div class="sc-rm-head"><div class="sc-rm-brand">';
                if ($logo !== '') { $html .= '<img src="' . sc_e($logo) . '" alt="Logo">'; }
                $html .= '<div class="sc-rm-title"><h5>' . sc_e($inst) . '</h5>';
                $html .= '<small>Exam Seat Plan Notice — ' . sc_e($term) . ($part !== '' ? ' (' . sc_e($part) . ')' : '') . ($year !== '' ? ' | ' . sc_e($year) : '') . '</small></div></div>';
                $html .= '<div class="sc-rm-pill">Room: ' . sc_e($rname) . '<small>Total Candidates: ' . count($list) . '</small></div></div>';
                $html .= '<table class="sc-rm-tbl"><thead><tr><th style="width:36px;">SL</th>';
                if ($show_photo) { $html .= '<th style="width:40px;">Photo</th>'; }
                $html .= '<th style="width:70px;">Roll No</th><th style="width:110px;">Student ID</th><th>Student Name</th><th>Class</th><th>Section / Group</th><th>Shift</th></tr></thead><tbody>';
                foreach ($list as $idx => $c) {
                    $ph = ac_asset_url($c['photo'] ?? '');
                    $sec_grp = trim(implode(' / ', array_filter([trim((string) ($c['section'] ?? '')), trim((string) ($c['group'] ?? ''))], static fn($v) => $v !== '')));
                    $html .= '<tr><td>' . ($idx + 1) . '</td>';
                    if ($show_photo) {
                        $html .= '<td>' . ($ph !== '' ? '<img src="' . sc_e($ph) . '" style="width:28px;height:32px;object-fit:cover;border-radius:3px;">' : '—') . '</td>';
                    }
                    $html .= '<td><strong>' . sc_e(($c['roll'] ?? '') ?: '-') . '</strong></td>'
                        . '<td>' . sc_e(($c['student_id'] ?? '') ?: '-') . '</td>'
                        . '<td><strong>' . sc_e(($c['name'] ?? '') ?: '-') . '</strong></td>'
                        . '<td>' . sc_e(($c['class'] ?? '') ?: '-') . '</td>'
                        . '<td>' . sc_e($sec_grp !== '' ? $sec_grp : '-') . '</td>'
                        . '<td>' . sc_e(($c['shift'] ?? '') ?: '-') . '</td></tr>';
                }
                $html .= '</tbody></table>';
                $html .= '<div class="sc-rm-foot"><span>Printed: ' . sc_e(date('d/m/Y')) . '</span>';
                $rm_pow_html = erp_render_powered_by_block(['surface' => 'seat_plan', 'school_pref' => $school_pow, 'size' => 'full', 'align' => 'right']);
                if ($rm_pow_html !== '') {
                    $html .= '<div style="flex:0 0 auto;">' . $rm_pow_html . '</div>';
                }
                $html .= '</div></div>';
            }
            return $html . '</div>';
        }
        // default: modern_card
        $html = '<div class="sc-grid' . $gray_cls . '">';
        foreach ($cards as $c) { $html .= sc_card($c); }
        return $html . '</div>';
    }
}

// পেজের নিচে একবার কল করলে সব .sc-qr এ QR তৈরি হয়
if (!function_exists('sc_qr_script')) {
    function sc_qr_script(): string
    {
        return <<<'JS'
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
document.querySelectorAll('.sc-qr[data-qr], .ad-qr[data-qr]').forEach(function (el) {
    if (window.QRCode) {
        var txt = el.getAttribute('data-qr') || '';
        var lvl = txt.length > 80 ? QRCode.CorrectLevel.L : QRCode.CorrectLevel.M;
        new QRCode(el, { text: txt, width: 120, height: 120, correctLevel: lvl });
    }
});
</script>
JS;
    }
}


if (!function_exists('ac_asset_url')) {
    function ac_asset_url(?string $path): string
    {
        $p = trim((string) ($path ?? ''));
        if ($p === '') {
            return '';
        }
        if (preg_match('#^https?://#i', $p) || preg_match('#^data:image/(?:png|jpe?g|gif|webp);base64,[a-z0-9+/=]+$#i', $p)) {
            return $p;
        }
        if (preg_match('/^[a-z][a-z0-9+\-.]*:/i', $p) || str_starts_with($p, '//')) {
            return '';
        }
        if (str_starts_with($p, '../')) {
            return $p;
        }
        return '../' . ltrim($p, '/');
    }
}

if (!function_exists('ac_fmt_date')) {
    function ac_fmt_date(?string $raw, string $fallback = '—', string $fmt = 'd/m/Y'): string
    {
        $v = trim((string) ($raw ?? ''));
        if ($v === '' || $v === '0000-00-00') {
            return $fallback;
        }
        $ts = strtotime($v);
        return $ts !== false ? date($fmt, $ts) : $v;
    }
}

if (!function_exists('ac_calc_age')) {
    function ac_calc_age(?string $dob): string
    {
        $v = trim((string) ($dob ?? ''));
        if ($v === '' || $v === '0000-00-00') {
            return '—';
        }
        try {
            $b = new DateTime($v);
            $now = new DateTime('today');
            if ($b > $now) {
                return '—';
            }
            $diff = $b->diff($now);
            return $diff->y . ' years ' . $diff->m . ' months';
        } catch (Throwable $e) {
            return '—';
        }
    }
}

if (!function_exists('ac_format_phone')) {
    /**
     * অ্যাডমিট কার্ডে প্রদর্শিত প্রতিটি ফোন/মোবাইল নম্বরের আগে স্বয়ংক্রিয়ভাবে +88 যুক্ত করে (ডাবল না করে)।
     */
    function ac_format_phone(?string $raw): string
    {
        $s = trim((string) ($raw ?? ''));
        if ($s === '' || $s === '—' || $s === '-') {
            return '';
        }
        $parts = preg_split('/\s*([,|\/])\s*/', $s, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return '';
        }
        $out = '';
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '') {
                continue;
            }
            if ($p === ',' || $p === '|' || $p === '/') {
                $out .= ($p === ',' ? ', ' : ' ' . $p . ' ');
                continue;
            }
            $compact = preg_replace('/[\s\-\(\)]+/', '', $p);
            if (preg_match('/^\+88(.+)$/', $compact, $m)) {
                $out .= '+88' . $m[1];
            } elseif (strpos($compact, '+') === 0) {
                $out .= $compact;
            } elseif (preg_match('/^880\d+$/', $compact)) {
                $out .= '+' . $compact;
            } elseif (preg_match('/^0\d+$/', $compact)) {
                $out .= '+88' . $compact;
            } elseif (preg_match('/^1\d{9}$/', $compact)) {
                $out .= '+880' . $compact;
            } else {
                $out .= '+88' . $compact;
            }
        }
        return trim($out);
    }
}

if (!function_exists('ac_bn_word_to_latin')) {
    /**
     * Converts a single Bengali script word into readable Latin script for address transliteration.
     */
    function ac_bn_word_to_latin(string $word): string
    {
        if ($word === '' || !preg_match('/[\x{0980}-\x{09FF}]/u', $word)) {
            return $word;
        }
        $vowels = [
            'অ' => 'o',  'আ' => 'a',  'ই' => 'i',  'ঈ' => 'i',
            'উ' => 'u',  'ঊ' => 'u',  'ঋ' => 'ri', 'এ' => 'e',
            'ঐ' => 'oi', 'ও' => 'o',  'ঔ' => 'ou',
        ];
        $matras = [
            'া' => 'a',  'ি' => 'i',  'ী' => 'i',  'ু' => 'u',
            'ূ' => 'u',  'ৃ' => 'ri', 'ে' => 'e',  'ৈ' => 'oi',
            'ো' => 'o',  'ৌ' => 'ou',
        ];
        $cons = [
            'ক' => 'k',  'খ' => 'kh', 'গ' => 'g',  'ঘ' => 'gh', 'ঙ' => 'ng',
            'চ' => 'ch', 'ছ' => 'chh','জ' => 'j',  'ঝ' => 'jh', 'ঞ' => 'n',
            'ট' => 't',  'ঠ' => 'th', 'ড' => 'd',  'ঢ' => 'dh', 'ণ' => 'n',
            'ত' => 't',  'থ' => 'th', 'দ' => 'd',  'ধ' => 'dh', 'ন' => 'n',
            'প' => 'p',  'ফ' => 'f',  'ব' => 'b',  'ভ' => 'bh', 'ম' => 'm',
            'য' => 'j',  'র' => 'r',  'ল' => 'l',  'শ' => 'sh', 'ষ' => 'sh',
            'স' => 's',  'হ' => 'h',  'ড়' => 'r',  'ঢ়' => 'rh', 'য়' => 'y',
            'ৎ' => 't',
        ];
        $signs = ['ং' => 'ng', 'ঃ' => 'h', 'ঁ' => 'n', 'ঽ' => ''];

        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $n = count($chars);
        $out = '';
        for ($i = 0; $i < $n; $i++) {
            $ch = $chars[$i];
            if (isset($vowels[$ch])) {
                $out .= $vowels[$ch];
                continue;
            }
            if (isset($signs[$ch])) {
                $out .= $signs[$ch];
                continue;
            }
            if ($ch === '্') {
                continue;
            }
            if (!isset($cons[$ch])) {
                $out .= $ch;
                continue;
            }

            $nxt = $chars[$i + 1] ?? '';
            if ($ch === 'ক' && $nxt === '্' && ($chars[$i + 2] ?? '') === 'ষ') {
                $out .= ($i === 0) ? 'kh' : 'ksh';
                $i += 2;
                $nxt = $chars[$i + 1] ?? '';
                if (isset($matras[$nxt])) {
                    $out .= $matras[$nxt];
                    $i++;
                } elseif ($nxt !== '্' && $i + 1 < $n) {
                    $out .= 'a';
                }
                continue;
            }
            if ($ch === 'জ' && $nxt === '্' && ($chars[$i + 2] ?? '') === 'ঞ') {
                $out .= ($i === 0) ? 'g' : 'gg';
                $i += 2;
                $nxt = $chars[$i + 1] ?? '';
                if (isset($matras[$nxt])) {
                    $out .= $matras[$nxt];
                    $i++;
                } elseif ($nxt !== '্' && $i + 1 < $n) {
                    $out .= 'a';
                }
                continue;
            }

            $out .= $cons[$ch];
            if (isset($matras[$nxt])) {
                $out .= $matras[$nxt];
                $i++;
            } elseif ($nxt === '্') {
                $i++;
                if (($chars[$i + 1] ?? '') === 'য' && isset($cons[$chars[$i + 2] ?? '']) === false) {
                    // C + ্য handled naturally via 'y'
                }
            } elseif (isset($signs[$nxt])) {
                $out .= ($nxt === 'ং' || $nxt === 'ঃ') ? 'a' : '';
            } elseif ($ch !== 'ৎ' && $i + 1 < $n && isset($cons[$nxt])) {
                $out .= 'a';
            }
        }
        return ucfirst($out);
    }
}

if (!function_exists('ac_address_to_english')) {
    /**
     * Ensures Bengali script addresses (school or student) render cleanly in English on Admit Cards.
     */
    function ac_address_to_english(?string $text): string
    {
        $s = trim((string) ($text ?? ''));
        if ($s === '' || !preg_match('/[\x{0980}-\x{09FF}]/u', $s)) {
            return $s;
        }

        // Normalize decomposed nukta characters & numerals/punctuation
        $s = strtr($s, [
            "ড\u{09BC}" => 'ড়',
            "ঢ\u{09BC}" => 'ঢ়',
            "য\u{09BC}" => 'য়',
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
            '।' => ', ', '—' => '-', '–' => '-',
        ]);

        // Postposition: "<Place> সংলগ্ন" -> "Adjacent to <Place>"
        $s = preg_replace('/([^(,;\n]+?)\s+সংলগ্ন(?![\x{0980}-\x{09FF}])/u', 'Adjacent to $1', $s) ?? $s;

        // Longest-first Bangladesh administrative & address phrase dictionary
        $dict = [
            'পলিটেকনিক ইনস্টিটিউট' => 'Polytechnic Institute',
            'সিটি কর্পোরেশন'       => 'City Corporation',
            'সিটি করপোরেশন'        => 'City Corporation',
            'জাতীয় বিশ্ববিদ্যালয়'   => 'National University',
            'জাতীয় বিশ্ববিদ্যালয়'   => 'National University',
            'মেডিকেল কলেজ'         => 'Medical College',
            'উচ্চ বিদ্যালয়'        => 'High School',
            'উচ্চ বিদ্যালয়'        => 'High School',
            'মডেল হাই স্কুল'       => 'Model High School',
            'রংপুর সদর'            => 'Rangpur Sadar',
            'পোস্ট অফিস'           => 'Post Office',
            'ডাকঘর'                => 'Post Office',
            'আবাসিক এলাকা'         => 'Residential Area',
            'বাস স্ট্যান্ড'        => 'Bus Stand',
            'বাসস্ট্যান্ড'         => 'Bus Stand',
            'রেলওয়ে স্টেশন'        => 'Railway Station',
            'রেলওয়ে স্টেশন'        => 'Railway Station',
            'ময়মনসিংহ'             => 'Mymensingh',
            'ময়মনসিংহ'             => 'Mymensingh',
            'কক্সবাজার'            => "Cox's Bazar",
            'চট্টগ্রাম'            => 'Chattogram',
            'নারায়ণগঞ্জ'           => 'Narayanganj',
            'নারায়ণগঞ্জ'           => 'Narayanganj',
            'ব্রাহ্মণবাড়িয়া'       => 'Brahmanbaria',
            'ব্রাহ্মণবাড়িয়া'       => 'Brahmanbaria',
            'চাঁপাইনবাবগঞ্জ'       => 'Chapainawabganj',
            'মৌলভীবাজার'           => 'Moulvibazar',
            'কিশোরগঞ্জ'            => 'Kishoreganj',
            'সাতক্ষীরা'            => 'Satkhira',
            'ঠাকুরগাঁও'            => 'Thakurgaon',
            'পঞ্চগড়'               => 'Panchagarh',
            'পঞ্চগড়'               => 'Panchagarh',
            'লালমনিরহাট'           => 'Lalmonirhat',
            'নীলফামারী'            => 'Nilphamari',
            'কুড়িগ্রাম'            => 'Kurigram',
            'কুড়িগ্রাম'            => 'Kurigram',
            'গাইবান্ধা'            => 'Gaibandha',
            'দিনাজপুর'             => 'Dinajpur',
            'জয়পুরহাট'             => 'Joypurhat',
            'জয়পুরহাট'             => 'Joypurhat',
            'সিরাজগঞ্জ'            => 'Sirajganj',
            'রাজশাহী'              => 'Rajshahi',
            'নওগাঁ'                => 'Naogaon',
            'নাটোর'                => 'Natore',
            'পাবনা'                => 'Pabna',
            'বগুড়া'                => 'Bogura',
            'বগুড়া'                => 'Bogura',
            'রংপুর'                => 'Rangpur',
            'খুলনা'                => 'Khulna',
            'যশোর'                 => 'Jashore',
            'কুষ্টিয়া'             => 'Kushtia',
            'কুষ্টিয়া'             => 'Kushtia',
            'ঝিনাইদহ'              => 'Jhenaidah',
            'মাগুরা'               => 'Magura',
            'নড়াইল'                => 'Narail',
            'নড়াইল'                => 'Narail',
            'বাগেরহাট'             => 'Bagerhat',
            'চুয়াডাঙ্গা'           => 'Chuadanga',
            'চুয়াডাঙ্গা'           => 'Chuadanga',
            'মেহেরপুর'             => 'Meherpur',
            'বরিশাল'               => 'Barishal',
            'পটুয়াখালী'            => 'Patuakhali',
            'পটুয়াখালী'            => 'Patuakhali',
            'ভোলা'                 => 'Bhola',
            'পিরোজপুর'             => 'Pirojpur',
            'ঝালকাঠি'              => 'Jhalokati',
            'বরগুনা'               => 'Barguna',
            'সিলেট'                => 'Sylhet',
            'হবিগঞ্জ'              => 'Habiganj',
            'সুনামগঞ্জ'            => 'Sunamganj',
            'কুমিল্লা'             => 'Cumilla',
            'চাঁদপুর'              => 'Chandpur',
            'নোয়াখালী'             => 'Noakhali',
            'নোয়াখালী'             => 'Noakhali',
            'লক্ষ্মীপুর'           => 'Lakshmipur',
            'ফেনী'                 => 'Feni',
            'রাঙ্গামাটি'           => 'Rangamati',
            'বান্দরবান'            => 'Bandarban',
            'খাগড়াছড়ি'             => 'Khagrachhari',
            'খাগড়াছড়ি'             => 'Khagrachhari',
            'ঢাকা'                 => 'Dhaka',
            'গাজীপুর'              => 'Gazipur',
            'টাঙ্গাইল'             => 'Tangail',
            'মানিকগঞ্জ'            => 'Manikganj',
            'মুন্সিগঞ্জ'           => 'Munshiganj',
            'নরসিংদী'              => 'Narsingdi',
            'ফরিদপুর'              => 'Faridpur',
            'মাদারীপুর'            => 'Madaripur',
            'গোপালগঞ্জ'            => 'Gopalganj',
            'শরীয়তপুর'             => 'Shariatpur',
            'শরীয়তপুর'             => 'Shariatpur',
            'রাজবাড়ী'              => 'Rajbari',
            'রাজবাড়ি'              => 'Rajbari',
            'জামালপুর'             => 'Jamalpur',
            'শেরপুর'               => 'Sherpur',
            'নেত্রকোণা'            => 'Netrokona',
            'নেত্রকোনা'            => 'Netrokona',
            'সদর'                  => 'Sadar',
            'উপজেলা'               => 'Upazila',
            'থানা'                 => 'Thana',
            'জেলা'                 => 'District',
            'বিভাগ'                => 'Division',
            'পৌরসভা'               => 'Pourashava',
            'ইউনিয়ন'               => 'Union',
            'ইউনিয়ন'               => 'Union',
            'ওয়ার্ড'               => 'Ward',
            'ওয়ার্ড'               => 'Ward',
            'গ্রাম'                => 'Village',
            'মহল্লা'               => 'Mahalla',
            'সেক্টর'               => 'Sector',
            'ব্লক'                 => 'Block',
            'লেন'                  => 'Lane',
            'সড়ক'                  => 'Road',
            'সড়ক'                  => 'Road',
            'রোড'                  => 'Road',
            'বাড়ি'                 => 'House',
            'বাড়ি'                 => 'House',
            'বাসা'                 => 'House',
            'প্লট'                 => 'Plot',
            'ফ্ল্যাট'              => 'Flat',
            'বাজার'                => 'Bazar',
            'মোড়'                  => 'More',
            'মোড়'                  => 'More',
            'চত্বর'                => 'Chattar',
            'পাড়া'                 => 'Para',
            'পাড়া'                 => 'Para',
            'স্কুল'                => 'School',
            'কলেজ'                 => 'College',
            'মাদ্রাসা'             => 'Madrasah',
            'বিশ্ববিদ্যালয়'        => 'University',
            'বিশ্ববিদ্যালয়'        => 'University',
            'ইনস্টিটিউট'           => 'Institute',
            'পলিটেকনিক'            => 'Polytechnic',
            'হাসপাতাল'             => 'Hospital',
            'মসজিদ'                => 'Mosque',
            'মন্দির'               => 'Temple',
            'পার্ক'                => 'Park',
            'স্টেশন'               => 'Station',
            'মার্কেট'              => 'Market',
            'উত্তর'                => 'North',
            'দক্ষিণ'               => 'South',
            'পূর্ব'                => 'East',
            'পশ্চিম'               => 'West',
            'সংলগ্ন'               => 'Adjacent',
            'নিকট'                 => 'Near',
            'পাশে'                 => 'Beside',
            'সামনে'                => 'Opposite',
            'বাংলাদেশ'             => 'Bangladesh',
        ];
        uksort($dict, static fn(string $a, string $b): int => mb_strlen($b, 'UTF-8') <=> mb_strlen($a, 'UTF-8'));
        foreach ($dict as $bn => $en) {
            $s = preg_replace('/(?<![\x{0980}-\x{09FF}])' . preg_quote($bn, '/') . '(?![\x{0980}-\x{09FF}])/u', $en, $s) ?? $s;
        }

        // Phonetic transliteration fallback for any remaining Bengali tokens (e.g. local neighborhood names)
        if (preg_match('/[\x{0980}-\x{09FF}]/u', $s)) {
            $s = preg_replace_callback('/[\x{0980}-\x{09FF}]+/u', static fn(array $m): string => ac_bn_word_to_latin($m[0]), $s) ?? $s;
        }

        // Cleanup punctuation & collapse duplicate "City, City-ZIP"
        $s = preg_replace('/\s*,\s*(?:,\s*)+/', ', ', $s) ?? $s;
        $s = preg_replace('/\s+([,)])/', '$1', $s) ?? $s;
        $s = preg_replace('/\(\s+/', '(', $s) ?? $s;
        $s = preg_replace('/\s{2,}/', ' ', $s) ?? $s;
        $s = preg_replace('/\b([A-Za-z][A-Za-z\s\'\-]{1,30}),\s*\1(?=-\d{4}\b)/i', '$1', $s) ?? $s;
        return trim($s, " ,\t\n\r\0\x0B");
    }
}

if (!function_exists('ac_format_website')) {
    /**
     * Normalizes a school website URL so it always displays with an explicit https:// scheme.
     */
    function ac_format_website(?string $url): string
    {
        $u = trim((string) ($url ?? ''));
        if ($u === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $u)) {
            $u = 'https://' . ltrim($u, '/');
        }
        return $u;
    }
}

if (!function_exists('ac_student_info_fields')) {
    /**
     * Ordered registry of candidate info fields for 1-column / 2-column Admit Card layout.
     */
    function ac_student_info_fields(): array
    {
        return [
            'name'              => ['label' => 'Student Name',    'toggle' => null,                     'default_col' => 1],
            'father_name'       => ['label' => "Father's Name",   'toggle' => 'show_father_name',       'default_col' => 1],
            'mother_name'       => ['label' => "Mother's Name",   'toggle' => 'show_mother_name',       'default_col' => 1],
            'dob'               => ['label' => 'Date of Birth',   'toggle' => 'show_dob',               'default_col' => 1],
            'age'               => ['label' => 'Age / বয়স',       'toggle' => 'show_age',               'default_col' => 2],
            'birth_reg'         => ['label' => 'Birth Reg. No.',  'toggle' => 'show_birth_reg',         'default_col' => 1],
            'gender'            => ['label' => 'Gender',          'toggle' => 'show_gender',            'default_col' => 2],
            'mobile'            => ['label' => 'Mobile',          'toggle' => 'show_student_mobile',    'default_col' => 1],
            'present_address'   => ['label' => 'Present Address', 'toggle' => 'show_student_address',   'default_col' => 1],
            'permanent_address' => ['label' => 'Permanent Address','toggle' => 'show_permanent_address','default_col' => 2],
        ];
    }
}

if (!function_exists('ac_normalize_type')) {
    function ac_normalize_type(?string $type): string
    {
        return trim((string) ($type ?? '')) === 'admission' ? 'admission' : 'general';
    }
}

if (!function_exists('ac_layout_labels')) {
    function ac_layout_labels(): array
    {
        return [
            '1full_modern'            => '১ টা / পাতা — টেম্পলেট ২ (Modern Routine & QR)',
            '1full_classic'           => '১ টা / পাতা — টেম্পলেট ১ (Classic Official Grid)',
            'modern_emerald_detailed' => '১ টা / পাতা — Modern Emerald Detailed (Routine & QR)',
            'modern_emerald_minimal'  => '২ টা / পাতা — Modern Emerald Minimal (Compact)',
            '2ornate_filigree'        => '২ টা / পাতা — Ornate Filigree & Subjects (Heritage)',
            '2modern_qr'              => '২ টা / পাতা — Modern Executive (Routine & QR)',
            '2half'                   => '২ টা / পাতা — Half Page',
            '3rect'                   => '৩ টা / পাতা — Rectangular',
            '4rect'                   => '৪ টা / পাতা — Rectangular',
            '4sq'                     => '৪ টা / পাতা — Square',
            'custom'                  => 'Custom Layout (নিজে সাইজ ও অপশন বসাব)',
        ];
    }
}

if (!function_exists('ac_normalize_layout_key')) {
    function ac_normalize_layout_key(?string $layout, ?string $full_template = 'modern'): string
    {
        $l = trim((string) ($layout ?? ''));
        if ($l === '1full') {
            return trim((string) ($full_template ?? 'modern')) === 'classic' ? '1full_classic' : '1full_modern';
        }
        $valid = ['1full_modern', '1full_classic', 'modern_emerald_detailed', 'modern_emerald_minimal', '2ornate_filigree', '2modern_qr', '2half', '3rect', '4rect', '4sq', 'custom'];
        return in_array($l, $valid, true) ? $l : '1full_modern';
    }
}

if (!function_exists('ac_normalize_layout')) {
    function ac_normalize_layout(?string $layout, ?string $full_template = 'modern'): string
    {
        return ac_normalize_layout_key($layout, $full_template);
    }
}

if (!function_exists('ac_default_instructions')) {
    /**
     * পরীক্ষার ধরন (general / admission) অনুযায়ী ডিফল্ট নির্দেশাবলী।
     */
    function ac_default_instructions(string $admit_type = 'general'): array
    {
        $type = ac_normalize_type($admit_type);
        if ($type === 'admission') {
            $rules = implode("\n", [
                '১) নির্ধারিত তারিখ ও সময়ে ভর্তি পরীক্ষা অনুষ্ঠিত হবে। ভর্তি পরীক্ষা সংক্রান্ত তথ্যাদি প্রতিষ্ঠানের ওয়েবসাইট ও নোটিশ বোর্ডে জানিয়ে দেওয়া হবে।',
                '২) ভর্তি পরীক্ষায় উত্তীর্ণ শিক্ষার্থীদের নির্ধারিত তারিখের মধ্যে ভর্তি ফি পরিশোধ করে ভর্তি সম্পন্ন করতে হবে।',
                '৩) ভর্তি পরীক্ষা গ্রহণের সময় শিক্ষার্থীর সাথে অভিভাবক হিসেবে অবশ্যই পিতা/মাতাকে (যেকোনো একজন) প্রয়োজনীয় কাগজপত্রসহ উপস্থিত থাকতে হবে।',
                '৪) অবশ্যই প্রবেশপত্র সাথে নিয়ে পরীক্ষার হলে প্রবেশ করতে হবে (অনলাইন কপি)।',
                '৫) জন্ম সনদ ও পিতা-মাতার জাতীয় পরিচয়পত্র অনুযায়ী (আবেদন ফরমসহ) যাবতীয় সঠিক তথ্য প্রদান করতে হবে।',
            ]);

            return [
                'note_text'   => '',
                'heading'     => 'নির্দেশিকা:',
                'rules_text'  => $rules,
                'carry_text'  => '',
                'barred_text' => '',
                'is_custom'   => false,
            ];
        }

        $rules = implode("\n", [
            '১) পরীক্ষা শুরুর কমপক্ষে ৩০ মিনিট পূর্বে নির্ধারিত পরীক্ষা কক্ষে উপস্থিত হয়ে আসন গ্রহণ করতে হবে।',
            '২) অবশ্যই মূল প্রবেশপত্র (Admit Card) সাথে নিয়ে পরীক্ষার হলে প্রবেশ করতে হবে। প্রবেশপত্র ব্যতীত পরীক্ষায় অংশগ্রহণ করা যাবে না।',
            '৩) পরীক্ষা চলাকালীন মোবাইল ফোন, স্মার্টওয়াচ বা যেকোনো ইলেকট্রনিক ডিভাইস ও অননুমোদিত কাগজপত্র সাথে রাখা সম্পূর্ণ নিষিদ্ধ।',
            '৪) উত্তরপত্রে রোল নম্বর, আইডি নম্বর ও অন্যান্য তথ্য সঠিকভাবে লিখতে হবে এবং কোনো প্রকার অসদুপায় অবলম্বন করা যাবে না।',
            '৫) পরীক্ষা সংক্রান্ত যাবতীয় নির্দেশনা ও তথ্য প্রতিষ্ঠানের নোটিশ বোর্ড এবং ওয়েবসাইটে জানিয়ে দেওয়া হবে।',
        ]);

        return [
            'note_text'   => '',
            'heading'     => 'নির্দেশিকা:',
            'rules_text'  => $rules,
            'carry_text'  => '',
            'barred_text' => '',
            'is_custom'   => false,
        ];
    }
}

if (!function_exists('ac_ensure_instructions_table')) {
    function ac_ensure_instructions_table(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'ac_instructions_table')) { return; }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS admit_card_instructions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NOT NULL DEFAULT 0,
                admit_type VARCHAR(20) NOT NULL DEFAULT 'general',
                note_text TEXT NULL,
                heading VARCHAR(255) NULL,
                rules_text MEDIUMTEXT NULL,
                carry_text TEXT NULL,
                barred_text TEXT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_branch_type (branch_id, admit_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        try {
            $col = $pdo->query("SHOW COLUMNS FROM admit_card_instructions LIKE 'admit_type'")->fetch();
            if (!$col) {
                $pdo->exec("ALTER TABLE admit_card_instructions ADD COLUMN admit_type VARCHAR(20) NOT NULL DEFAULT 'general' AFTER branch_id");
            }
            $idx_new = $pdo->query("SHOW INDEX FROM admit_card_instructions WHERE Key_name = 'uniq_branch_type'")->fetch();
            if (!$idx_new) {
                $idx_old = $pdo->query("SHOW INDEX FROM admit_card_instructions WHERE Key_name = 'uniq_branch'")->fetch();
                if ($idx_old) {
                    $pdo->exec("ALTER TABLE admit_card_instructions DROP INDEX uniq_branch, ADD UNIQUE KEY uniq_branch_type (branch_id, admit_type)");
                } else {
                    $pdo->exec("ALTER TABLE admit_card_instructions ADD UNIQUE KEY uniq_branch_type (branch_id, admit_type)");
                }
            }
        } catch (Throwable $e) {
            // মাইগ্রেশন এরর হলে উপেক্ষা
        }
    }
}

if (!function_exists('ac_load_instructions')) {
    function ac_load_instructions(PDO $pdo, ?int $branch_id = null, string $admit_type = 'general'): array
    {
        $bid = $branch_id !== null ? max(0, (int) $branch_id) : 0;
        $type = ac_normalize_type($admit_type);
        try {
            ac_ensure_instructions_table($pdo);
            $stmt = $pdo->prepare("SELECT * FROM admit_card_instructions WHERE branch_id = ? AND admit_type = ? LIMIT 1");
            $stmt->execute([$bid, $type]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row && $bid > 0) {
                $stmt->execute([0, $type]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            if ($row) {
                return [
                    'note_text'       => (string) ($row['note_text'] ?? ''),
                    'heading'         => (string) ($row['heading'] ?? ''),
                    'rules_text'      => (string) ($row['rules_text'] ?? ''),
                    'carry_text'      => (string) ($row['carry_text'] ?? ''),
                    'barred_text'     => (string) ($row['barred_text'] ?? ''),
                    'is_custom'       => true,
                    'scope_branch_id' => (int) ($row['branch_id'] ?? $bid),
                    'admit_type'      => $type,
                ];
            }
        } catch (Throwable $e) {
            // DB সমস্যা হলে নিরাপদে ডিফল্ট রিটার্ন করবে
        }
        $def = ac_default_instructions($type);
        try {
            $ems_row = $pdo->query("SELECT default_exam_instructions FROM exam_master_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            $ems_rules = trim((string) ($ems_row['default_exam_instructions'] ?? ''));
            if ($ems_rules !== '') {
                $def['rules_text'] = $ems_rules;
            }
        } catch (Throwable $e) {
            // exam_master_settings table may not exist yet on fresh DBs
        }
        $def['scope_branch_id'] = $bid;
        $def['admit_type'] = $type;
        return $def;
    }
}

if (!function_exists('ac_save_instructions')) {
    function ac_save_instructions(PDO $pdo, ?int $branch_id, array $data, string $admit_type = 'general'): void
    {
        ac_ensure_instructions_table($pdo);
        $bid = $branch_id !== null ? max(0, (int) $branch_id) : 0;
        $type = ac_normalize_type($admit_type);
        $note   = trim((string) ($data['note_text'] ?? ''));
        $head   = mb_substr(trim((string) ($data['heading'] ?? '')), 0, 255);
        $rules  = trim((string) ($data['rules_text'] ?? ''));
        $carry  = trim((string) ($data['carry_text'] ?? ''));
        $barred = trim((string) ($data['barred_text'] ?? ''));

        $stmt = $pdo->prepare(
            "INSERT INTO admit_card_instructions (branch_id, admit_type, note_text, heading, rules_text, carry_text, barred_text)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                note_text = VALUES(note_text),
                heading = VALUES(heading),
                rules_text = VALUES(rules_text),
                carry_text = VALUES(carry_text),
                barred_text = VALUES(barred_text)"
        );
        $stmt->execute([$bid, $type, $note, $head, $rules, $carry, $barred]);
    }
}

if (!function_exists('ac_reset_instructions')) {
    function ac_reset_instructions(PDO $pdo, ?int $branch_id = null, string $admit_type = 'general'): void
    {
        ac_ensure_instructions_table($pdo);
        $bid = $branch_id !== null ? max(0, (int) $branch_id) : 0;
        $type = ac_normalize_type($admit_type);
        $stmt = $pdo->prepare("DELETE FROM admit_card_instructions WHERE branch_id = ? AND admit_type = ?");
        $stmt->execute([$bid, $type]);
    }
}

if (!function_exists('ac_default_settings')) {
    /**
     * হোয়াইট-লেবেল অ্যাডমিট কার্ড কাস্টমাইজেশনের ডিফল্ট সেটিংস (ডিফল্ট: ১-পেজ Modern + QR, Color মোড)।
     */
    function ac_default_settings(string $admit_type = 'general'): array
    {
        $type = ac_normalize_type($admit_type);
        return [
            'admit_type'            => $type,
            'default_layout'        => '1full_modern',
            'default_ori'           => 'portrait',
            'default_w'             => 94.0,
            'default_h'             => 135.0,
            'default_gap'           => 4.0,
            'full_template'         => 'modern',
            'default_color_mode'    => 'color',

            'card_title'            => $type === 'admission' ? 'Admission Admit Card' : 'Admit Card',
            'show_nb_note'          => 1,
            'nb_note_text'          => 'N.B: This Admit Card must be carried in the exam hall. Without this card no one will be allowed to sit for the exam.',
            'show_compact_note'     => 1,
            'compact_note_text'     => 'পরীক্ষার হলে এই কার্ডটি অবশ্যই সঙ্গে আনতে হবে।',
            'show_powered_by_modern'  => 1,
            'show_powered_by_classic' => 1,
            'show_powered_by_seat'    => 1,

            'show_logo'             => 1,
            'logo_path'             => '',
            'show_institute_name'   => 1,
            'custom_institute_name' => '',
            'show_slogan'           => 1,
            'custom_slogan'         => '',
            'slogan_position'       => 'below',
            'show_address'          => 1,
            'show_address_half'     => 0,
            'custom_address'        => '',
            'address_english_only'  => 1,
            'show_phone'            => 1,
            'custom_phone'          => '',
            'show_email'            => 1,
            'custom_email'          => '',
            'show_website'          => 1,
            'custom_website'        => '',
            'show_eiin'             => 1,
            'custom_eiin'           => '',
            'show_issue_date'       => 1,

            'show_sig_principal'    => 1,
            'sig_principal_path'    => '',
            'sig_principal_name'    => '',
            'sig_principal_label'   => '',
            'show_sig_secondary'    => 1,
            'sig_secondary_path'    => '',
            'sig_secondary_name'    => '',
            'sig_secondary_label'   => '',
            'show_sig_candidate'    => 1,
            'sig_candidate_label'   => 'Signature of the Candidate',

            'show_photo'            => 1,
            'show_qr'               => 1,
            'show_student_id'       => 1,
            'show_roll'             => 1,
            'show_class'            => 1,
            'show_group'            => 1,
            'show_shift'            => 1,
            'show_section'          => 1,
            'show_branch'           => 1,
            'show_session'          => 1,
            'show_dob'              => 1,
            'show_father_name'      => 1,
            'show_mother_name'      => 1,
            'show_student_address'  => 1,
            'show_gender'           => 1,
            'show_religion'         => 1,
            'show_blood_group'      => 1,
            'show_exam_schedule'    => 1,
            'show_instructions'     => 1,

            'show_version'           => 1,
            'custom_version'         => '',
            'show_category'          => 1,
            'custom_category'        => 'General',
            'show_age'               => 1,
            'show_birth_reg'         => 1,
            'show_student_mobile'    => 1,
            'show_permanent_address' => 1,
            'student_info_cols'      => 1,
            'student_info_col_map'   => [
                'name'              => 1,
                'father_name'       => 1,
                'mother_name'       => 1,
                'dob'               => 1,
                'age'               => 2,
                'birth_reg'         => 1,
                'gender'            => 2,
                'mobile'            => 1,
                'present_address'   => 1,
                'permanent_address' => 2,
            ],
            'show_routine'           => $type === 'admission' ? 0 : 1,
            'routine_cols'           => 2,
            'routine_mode'           => 'auto_db',
            'custom_routine_rows'    => [],
            'schedule_exam_date'     => '',
            'schedule_result_date'   => '',

            'is_custom'             => false,
            'scope_branch_id'       => 0,
        ];
    }
}

if (!function_exists('ac_ensure_settings_table')) {
    function ac_ensure_settings_table(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'ac_settings_table')) { return; }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS admit_card_settings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NOT NULL DEFAULT 0,
                admit_type VARCHAR(20) NOT NULL DEFAULT 'general',
                default_layout VARCHAR(30) NOT NULL DEFAULT '1full_modern',
                default_ori VARCHAR(15) NOT NULL DEFAULT 'portrait',
                default_w DECIMAL(5,1) NOT NULL DEFAULT 94.0,
                default_h DECIMAL(5,1) NOT NULL DEFAULT 135.0,
                full_template VARCHAR(30) NOT NULL DEFAULT 'modern',
                logo_path VARCHAR(255) NULL,
                sig_principal_path VARCHAR(255) NULL,
                sig_secondary_path VARCHAR(255) NULL,
                config_json MEDIUMTEXT NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_branch_type (branch_id, admit_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        try {
            $col = $pdo->query("SHOW COLUMNS FROM admit_card_settings LIKE 'admit_type'")->fetch();
            if (!$col) {
                $pdo->exec("ALTER TABLE admit_card_settings ADD COLUMN admit_type VARCHAR(20) NOT NULL DEFAULT 'general' AFTER branch_id");
            }
            $idx_new = $pdo->query("SHOW INDEX FROM admit_card_settings WHERE Key_name = 'uniq_branch_type'")->fetch();
            if (!$idx_new) {
                $idx_old = $pdo->query("SHOW INDEX FROM admit_card_settings WHERE Key_name = 'uniq_branch'")->fetch();
                if ($idx_old) {
                    $pdo->exec("ALTER TABLE admit_card_settings DROP INDEX uniq_branch, ADD UNIQUE KEY uniq_branch_type (branch_id, admit_type)");
                } else {
                    $pdo->exec("ALTER TABLE admit_card_settings ADD UNIQUE KEY uniq_branch_type (branch_id, admit_type)");
                }
            }
        } catch (Throwable $e) {
            // মাইগ্রেশন এরর হলে উপেক্ষা
        }
    }
}

if (!function_exists('ac_is_asset_in_use')) {
    function ac_is_asset_in_use(PDO $pdo, string $path, int $exclude_bid, string $exclude_type): bool
    {
        $p = trim($path);
        if ($p === '') {
            return false;
        }
        try {
            $q = $pdo->prepare(
                "SELECT COUNT(*) FROM admit_card_settings
                 WHERE (logo_path = ? OR sig_principal_path = ? OR sig_secondary_path = ?)
                   AND NOT (branch_id = ? AND admit_type = ?)"
            );
            $q->execute([$p, $p, $p, $exclude_bid, $exclude_type]);
            return (int) $q->fetchColumn() > 0;
        } catch (Throwable $e) {
            return true;
        }
    }
}

if (!function_exists('ac_load_settings')) {
    function ac_load_settings(PDO $pdo, ?int $branch_id = null, string $admit_type = 'general'): array
    {
        $type = ac_normalize_type($admit_type);
        $def = ac_default_settings($type);
        $bid = $branch_id !== null ? max(0, (int) $branch_id) : 0;
        try {
            ac_ensure_settings_table($pdo);
            $stmt = $pdo->prepare("SELECT * FROM admit_card_settings WHERE branch_id = ? AND admit_type = ? LIMIT 1");
            $stmt->execute([$bid, $type]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$row && $bid > 0) {
                $stmt->execute([0, $type]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            if ($row) {
                $extra = json_decode((string) ($row['config_json'] ?? ''), true);
                $cfg = is_array($extra) ? array_merge($def, $extra) : $def;
                $raw_layout = (string) ($row['default_layout'] ?? $def['default_layout']);
                $raw_ft     = (string) ($row['full_template'] ?? $def['full_template']);
                $norm_layout = ac_normalize_layout_key($raw_layout, $raw_ft);
                $cfg['admit_type']         = $type;
                $cfg['default_layout']     = $norm_layout;
                $cfg['default_ori']        = (($row['default_ori'] ?? 'portrait') === 'landscape') ? 'landscape' : 'portrait';
                $cfg['default_w']          = (float) ($row['default_w'] ?? $def['default_w']);
                $cfg['default_h']          = (float) ($row['default_h'] ?? $def['default_h']);
                $cfg['default_gap']        = max(0.0, min(30.0, (float) ($cfg['default_gap'] ?? $def['default_gap'])));
                $cfg['full_template']      = $norm_layout === '1full_classic' ? 'classic' : ($norm_layout === '1full_modern' ? 'modern' : ($raw_ft === 'classic' ? 'classic' : 'modern'));
                $cfg['default_color_mode'] = (($cfg['default_color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
                $cfg['slogan_position']    = (($cfg['slogan_position'] ?? 'below') === 'above') ? 'above' : 'below';
                $cfg['student_info_cols']  = ((int) ($cfg['student_info_cols'] ?? 1) === 2) ? 2 : 1;
                $raw_cmap = is_array($cfg['student_info_col_map'] ?? null) ? $cfg['student_info_col_map'] : [];
                $norm_cmap = [];
                foreach (ac_student_info_fields() as $fk => $fm) {
                    $norm_cmap[$fk] = ((int) ($raw_cmap[$fk] ?? $fm['default_col']) === 2) ? 2 : 1;
                }
                $cfg['student_info_col_map'] = $norm_cmap;
                $cfg['routine_cols']       = ((int) ($cfg['routine_cols'] ?? 2) === 1) ? 1 : 2;
                $cfg['logo_path']          = (string) ($row['logo_path'] ?? '');
                $cfg['sig_principal_path'] = (string) ($row['sig_principal_path'] ?? '');
                $cfg['sig_secondary_path'] = (string) ($row['sig_secondary_path'] ?? '');
                $cfg['is_custom']          = true;
                $cfg['scope_branch_id']    = (int) ($row['branch_id'] ?? $bid);
                return $cfg;
            }
            // Admission টাইপের নিজস্ব সেভ করা সেটিংস না থাকলে General থেকে ব্র্যান্ডিং/লোগো/হেডার/সিগনেচার উত্তরাধিকার নেবে
            if ($type === 'admission') {
                $gen = ac_load_settings($pdo, $branch_id, 'general');
                $shared_keys = [
                    'default_layout', 'default_ori', 'default_w', 'default_h', 'default_gap',
                    'full_template', 'default_color_mode',
                    'show_logo', 'logo_path', 'show_institute_name', 'custom_institute_name',
                    'show_slogan', 'custom_slogan', 'slogan_position', 'show_address', 'show_address_half', 'custom_address', 'address_english_only',
                    'show_phone', 'custom_phone', 'show_email', 'custom_email', 'show_website', 'custom_website',
                    'show_eiin', 'custom_eiin', 'show_issue_date',
                    'show_sig_principal', 'sig_principal_path', 'sig_principal_name', 'sig_principal_label',
                    'show_sig_secondary', 'sig_secondary_path', 'sig_secondary_name', 'sig_secondary_label',
                    'show_sig_candidate', 'sig_candidate_label',
                    'show_powered_by_modern', 'show_powered_by_classic', 'show_powered_by_seat',
                ];
                foreach ($shared_keys as $sk) {
                    if (array_key_exists($sk, $gen)) {
                        $def[$sk] = $gen[$sk];
                    }
                }
            }
        } catch (Throwable $e) {
            // DB সমস্যা হলে নিরাপদ ডিফল্ট রিটার্ন করবে
        }
        // Fallback to Exam Master Settings when no custom admit_card_settings row is saved yet
        try {
            $ems_row = $pdo->query("SELECT default_admit_layout, default_print_color_mode, require_routine_for_admit, exam_left_signature, exam_middle_signature, exam_right_signature FROM exam_master_settings WHERE id = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if (is_array($ems_row)) {
                $ems_layout = ac_normalize_layout_key($ems_row['default_admit_layout'] ?? null);
                $def['default_layout'] = $ems_layout;
                $def['full_template'] = $ems_layout === '1full_classic' ? 'classic' : 'modern';
                $def['default_color_mode'] = (($ems_row['default_print_color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
                $def['show_routine'] = !empty($ems_row['require_routine_for_admit']) ? 1 : 0;
                $ls = trim((string) ($ems_row['exam_left_signature'] ?? ''));
                $ms = trim((string) ($ems_row['exam_middle_signature'] ?? ''));
                $rs = trim((string) ($ems_row['exam_right_signature'] ?? ''));
                if ($ls !== '') { $def['sig_candidate_label'] = $ls; }
                if ($ms !== '') { $def['sig_secondary_label'] = $ms; }
                if ($rs !== '') { $def['sig_principal_label'] = $rs; }
            }
        } catch (Throwable $e) {
            // exam_master_settings table may not exist yet on fresh DBs
        }
        $def['scope_branch_id'] = $bid;
        return $def;
    }
}

if (!function_exists('ac_save_settings')) {
    function ac_save_settings(PDO $pdo, ?int $branch_id, array $in, string $admit_type = 'general'): void
    {
        ac_ensure_settings_table($pdo);
        $type = ac_normalize_type($admit_type);
        $def = ac_default_settings($type);
        $bid = $branch_id !== null ? max(0, (int) $branch_id) : 0;

        $dl = ac_normalize_layout_key((string) ($in['default_layout'] ?? $def['default_layout']), (string) ($in['full_template'] ?? 'modern'));
        $ft = $dl === '1full_classic' ? 'classic' : 'modern';
        $ori = (($in['default_ori'] ?? 'portrait') === 'landscape') ? 'landscape' : 'portrait';
        $dw = max(50.0, min(287.0, (float) ($in['default_w'] ?? 94.0)));
        $dh = max(40.0, min(287.0, (float) ($in['default_h'] ?? 135.0)));

        $logo = trim((string) ($in['logo_path'] ?? ''));
        $sig_p = trim((string) ($in['sig_principal_path'] ?? ''));
        $sig_s = trim((string) ($in['sig_secondary_path'] ?? ''));

        $payload = [];
        foreach ($def as $k => $v) {
            if (in_array($k, ['admit_type', 'default_layout', 'default_ori', 'default_w', 'default_h', 'full_template', 'logo_path', 'sig_principal_path', 'sig_secondary_path', 'is_custom', 'scope_branch_id'], true)) {
                continue;
            }
            if ($k === 'default_color_mode') {
                $payload[$k] = (($in[$k] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
            } elseif ($k === 'slogan_position') {
                $payload[$k] = (($in[$k] ?? 'below') === 'above') ? 'above' : 'below';
            } elseif ($k === 'student_info_cols') {
                $payload[$k] = ((int) ($in[$k] ?? 1) === 2) ? 2 : 1;
            } elseif ($k === 'routine_cols') {
                $payload[$k] = ((int) ($in[$k] ?? 2) === 1) ? 1 : 2;
            } elseif ($k === 'student_info_col_map') {
                $cmap_in = is_array($in[$k] ?? null) ? $in[$k] : [];
                $cmap_out = [];
                foreach (ac_student_info_fields() as $fk => $fm) {
                    $cmap_out[$fk] = ((int) ($cmap_in[$fk] ?? $fm['default_col']) === 2) ? 2 : 1;
                }
                $payload[$k] = $cmap_out;
            } elseif ($k === 'default_gap') {
                $payload[$k] = max(0.0, min(30.0, (float) ($in[$k] ?? 4.0)));
            } elseif ($k === 'routine_mode') {
                $rm = trim((string) ($in[$k] ?? 'auto_db'));
                $payload[$k] = in_array($rm, ['auto_db', 'custom_table', 'admission_schedule'], true) ? $rm : 'auto_db';
            } elseif (is_array($v)) {
                $rows_in = is_array($in[$k] ?? null) ? $in[$k] : [];
                $clean_rows = [];
                foreach ($rows_in as $rr) {
                    if (!is_array($rr)) { continue; }
                    $r_date  = mb_substr(trim((string) ($rr['date'] ?? '')), 0, 100);
                    $r_time  = mb_substr(trim((string) ($rr['time'] ?? '')), 0, 100);
                    $r_subj  = mb_substr(trim((string) ($rr['subject'] ?? '')), 0, 120);
                    $r_marks = mb_substr(trim((string) ($rr['full_marks'] ?? '')), 0, 40);
                    if ($r_date === '' && $r_time === '' && $r_subj === '' && $r_marks === '') { continue; }
                    $clean_rows[] = ['date' => $r_date, 'time' => $r_time, 'subject' => $r_subj, 'full_marks' => $r_marks];
                    if (count($clean_rows) >= 20) { break; }
                }
                $payload[$k] = $clean_rows;
            } elseif (is_int($v)) {
                $payload[$k] = !empty($in[$k]) ? 1 : 0;
            } else {
                $payload[$k] = mb_substr(trim((string) ($in[$k] ?? $v)), 0, 500);
            }
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $stmt = $pdo->prepare(
            "INSERT INTO admit_card_settings
                (branch_id, admit_type, default_layout, default_ori, default_w, default_h, full_template, logo_path, sig_principal_path, sig_secondary_path, config_json)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                default_layout = VALUES(default_layout),
                default_ori = VALUES(default_ori),
                default_w = VALUES(default_w),
                default_h = VALUES(default_h),
                full_template = VALUES(full_template),
                logo_path = VALUES(logo_path),
                sig_principal_path = VALUES(sig_principal_path),
                sig_secondary_path = VALUES(sig_secondary_path),
                config_json = VALUES(config_json)"
        );
        $stmt->execute([$bid, $type, $dl, $ori, $dw, $dh, $ft, $logo ?: null, $sig_p ?: null, $sig_s ?: null, $json]);
    }
}

if (!function_exists('ac_save_seat_branding')) {
    /**
     * Exam Seat Plan কার্ডের "Powered by TechTeam" প্রদর্শনের স্কুল-স্তরের পছন্দ সংরক্ষণ করে।
     */
    function ac_save_seat_branding(PDO $pdo, ?int $branch_id, bool $show): void
    {
        $cfg = ac_load_settings($pdo, $branch_id, 'general');
        $cfg['show_powered_by_seat'] = $show ? 1 : 0;
        ac_save_settings($pdo, $branch_id, $cfg, 'general');
    }
}

if (!function_exists('ac_reset_settings')) {
    /**
     * কাস্টম সেটিংস মুছে কেবল অন্য টাইপে ব্যবহৃত হচ্ছে না এমন ইমেজ পাথগুলো রিটার্ন করে।
     */
    function ac_reset_settings(PDO $pdo, ?int $branch_id = null, string $admit_type = 'general'): array
    {
        ac_ensure_settings_table($pdo);
        $bid = $branch_id !== null ? max(0, (int) $branch_id) : 0;
        $type = ac_normalize_type($admit_type);
        $q = $pdo->prepare("SELECT logo_path, sig_principal_path, sig_secondary_path FROM admit_card_settings WHERE branch_id = ? AND admit_type = ? LIMIT 1");
        $q->execute([$bid, $type]);
        $old = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        $del = $pdo->prepare("DELETE FROM admit_card_settings WHERE branch_id = ? AND admit_type = ?");
        $del->execute([$bid, $type]);
        $cands = array_values(array_filter([
            $old['logo_path'] ?? '',
            $old['sig_principal_path'] ?? '',
            $old['sig_secondary_path'] ?? '',
        ], static fn($v) => trim((string) $v) !== ''));
        return array_values(array_filter($cands, static fn($p) => !ac_is_asset_in_use($pdo, (string) $p, $bid, $type)));
    }
}

if (!function_exists('ac_cfg')) {
    function ac_cfg(array $d): array
    {
        $type = ac_normalize_type($d['admit_type'] ?? ($d['settings']['admit_type'] ?? 'general'));
        $def = ac_default_settings($type);
        $in = is_array($d['settings'] ?? null) ? $d['settings'] : [];
        return array_merge($def, $in);
    }
}

if (!function_exists('ac_resolve_header')) {
    function ac_resolve_header(array $d, array $S): array
    {
        $custom_inst = trim((string) ($S['custom_institute_name'] ?? ''));
        $inst = $custom_inst !== '' ? $custom_inst : trim((string) ($d['institute'] ?? ''));

        $custom_logo = trim((string) ($S['logo_path'] ?? ''));
        $logo = ac_asset_url($custom_logo !== '' ? $custom_logo : ($d['logo'] ?? ''));

        $custom_slogan = trim((string) ($S['custom_slogan'] ?? ''));
        $slogan = $custom_slogan !== '' ? $custom_slogan : trim((string) ($d['slogan'] ?? ''));

        $custom_addr = trim((string) ($S['custom_address'] ?? ''));
        $address = $custom_addr !== '' ? $custom_addr : trim((string) ($d['address'] ?? ''));
        if (!isset($S['address_english_only']) || !empty($S['address_english_only'])) {
            $address = ac_address_to_english($address);
        }

        $custom_phone = trim((string) ($S['custom_phone'] ?? ''));
        $phone_raw = $custom_phone !== '' ? $custom_phone : trim((string) ($d['phone'] ?? ''));
        $phone = ac_format_phone($phone_raw);

        $custom_email = trim((string) ($S['custom_email'] ?? ''));
        $email = $custom_email !== '' ? $custom_email : trim((string) ($d['email'] ?? ''));

        $custom_web = trim((string) ($S['custom_website'] ?? ''));
        $website = ac_format_website($custom_web !== '' ? $custom_web : trim((string) ($d['website'] ?? '')));

        $custom_eiin = trim((string) ($S['custom_eiin'] ?? ''));
        $eiin = $custom_eiin !== '' ? $custom_eiin : trim((string) ($d['eiin'] ?? ''));

        $p_path = trim((string) ($S['sig_principal_path'] ?? ''));
        $sig_p_img = ac_asset_url($p_path !== '' ? $p_path : ($d['branch_signature'] ?? ''));
        $sig_p_name = trim((string) ($S['sig_principal_name'] ?? ''));
        $sig_p_label = trim((string) ($S['sig_principal_label'] ?? '')) ?: trim((string) ($d['sig_right_label'] ?? ''));

        $s_path = trim((string) ($S['sig_secondary_path'] ?? ''));
        $sig_s_img = ac_asset_url($s_path !== '' ? $s_path : ($d['secondary_signature'] ?? ''));
        $sig_s_name = trim((string) ($S['sig_secondary_name'] ?? ''));
        $sig_s_label = trim((string) ($S['sig_secondary_label'] ?? '')) ?: trim((string) ($d['sig_left_label'] ?? ''));

        $card_title = trim((string) ($S['card_title'] ?? '')) ?: 'Admit Card';

        return compact(
            'inst', 'logo', 'slogan', 'address', 'phone', 'email', 'website', 'eiin',
            'sig_p_img', 'sig_p_name', 'sig_p_label',
            'sig_s_img', 'sig_s_name', 'sig_s_label',
            'card_title'
        );
    }
}

// ------------------------------------------------------------------
// Admit Card ডিজাইন (Result > Download Admit Card)
// ------------------------------------------------------------------
if (!function_exists('ac_layout')) {
    /**
     * Admit Card লেআউট: preset (1full_modern | 1full_classic | 2half | 3rect | 4rect | 4sq | custom),
     * paper (A4 | Letter | Legal), margin (normal | narrow | wide | none) এবং custom ori/w/h/gap।
     */
    function ac_layout(array $in = []): array
    {
        $presets = [
            '1full_modern'            => ['portrait', 193, 278],
            '1full_classic'           => ['portrait', 193, 278],
            'modern_emerald_detailed' => ['portrait', 193, 278],
            'modern_emerald_minimal'  => ['portrait', 194, 132],
            '2ornate_filigree'        => ['portrait', 194, 132],
            '2modern_qr'              => ['portrait', 194, 132],
            '2half'                   => ['portrait', 193, 118],
            '3rect'                   => ['portrait', 194, 90],
            '4rect'                   => ['portrait', 94, 135],
            '4sq'                     => ['portrait', 94, 94],
        ];
        $preset = ac_normalize_layout_key((string) ($in['preset'] ?? '1full_modern'), (string) ($in['full_template'] ?? 'modern'));
        if ($preset === 'custom') {
            $ori = (($in['ori'] ?? 'portrait') === 'landscape') ? 'landscape' : 'portrait';
            $w = (float) ($in['w'] ?? 94);
            $h = (float) ($in['h'] ?? 135);
            $gap = max(0.0, min(30.0, (float) ($in['gap'] ?? 4)));
        } else {
            [$ori, $w, $h] = $presets[$preset];
            if ($preset === '2half') {
                $gap = 28.0;
            } elseif (in_array($preset, ['2ornate_filigree', '2modern_qr', 'modern_emerald_minimal'], true)) {
                $gap = 10.0;
            } else {
                $gap = 4.0;
            }
        }

        $paper_in = (string) ($in['paper'] ?? 'A4');
        $paper = in_array($paper_in, ['A4', 'Letter', 'Legal'], true) ? $paper_in : 'A4';
        $paper_dims = [
            'A4'     => [210.0, 297.0],
            'Letter' => [215.9, 279.4],
            'Legal'  => [215.9, 355.6],
        ];
        [$raw_w, $raw_h] = $paper_dims[$paper];
        $page_w = ($ori === 'landscape') ? $raw_h : $raw_w;
        $page_h = ($ori === 'landscape') ? $raw_w : $raw_h;

        $margin_in = (string) ($in['margin'] ?? 'normal');
        $margin = in_array($margin_in, ['normal', 'narrow', 'wide', 'none'], true) ? $margin_in : 'normal';
        $is_2up = in_array($preset, ['2ornate_filigree', '2modern_qr', 'modern_emerald_minimal'], true);
        if (in_array($preset, ['1full_modern', 'modern_emerald_detailed'], true)) {
            $margin_map = [
                'normal' => [16, 16],
                'narrow' => [10, 10],
                'wide'   => [22, 20],
                'none'   => [4, 4],
            ];
        } elseif ($is_2up) {
            $margin_map = [
                'normal' => [8, 10],
                'narrow' => [5, 7],
                'wide'   => [12, 13],
                'none'   => [3, 5],
            ];
        } else {
            $margin_map = [
                'normal' => [8, $preset === '2half' ? 14 : 8],
                'narrow' => [4, $preset === '2half' ? 10 : 4],
                'wide'   => [14, $preset === '2half' ? 18 : 14],
                'none'   => [0, $preset === '2half' ? 8 : 0],
            ];
        }
        [$margin_x, $margin_y] = $margin_map[$margin];

        $pw = max(60.0, $page_w - 2 * $margin_x);
        // Subtract 2.0mm print safety buffer so exact grid height never overflows A4/Letter/Legal onto a blank extra page
        $ph = max(60.0, $page_h - 2 * $margin_y - 2.0);
        if (in_array($preset, ['1full_modern', 'modern_emerald_detailed'], true)) {
            $w = $pw;
            $h = $ph;
        } elseif ($preset === '2half') {
            $h = min($h, max(95.0, floor(($ph - $gap) / 2)));
        } elseif ($is_2up) {
            $w = $pw;
            $h = min($h, max(105.0, floor(($ph - $gap) / 2)));
        }
        $w = max(50.0, min((float) $pw, $w));
        $h = max(40.0, min((float) $ph, $h));
        $cols = max(1, (int) floor(($pw + $gap + 0.01) / ($w + $gap)));
        $rows = max(1, (int) floor(($ph + $gap + 0.01) / ($h + $gap)));
        $aspect = $w / $h;
        // কার্ডের ভেতরের কনটেন্টের ন্যূনতম ডিজাইন-উচ্চতা (H0) ও চওড়া (minDw) অনুযায়ী dw; যাতে কিছু কাটা না পড়ে
        if ($aspect >= 1.6)      { $mode = 'wide'; $h0 = 340; $min_dw = 760; }
        elseif ($aspect >= 1.2)  { $mode = 'std';  $h0 = 300; $min_dw = 400; }
        else                     { $mode = 'tall'; $h0 = 380; $min_dw = 300; }
        $dw = (int) ceil(max($min_dw, $h0 * $aspect));
        $k = ($w * 3.7795) / $dw;
        return [
            'preset' => $preset, 'paper' => $paper, 'margin' => $margin,
            'ori' => $ori, 'w' => round($w, 1), 'h' => round($h, 1),
            'cols' => $cols, 'rows' => $rows, 'per' => $cols * $rows, 'gap' => round($gap, 1),
            'mx' => $margin_x, 'my' => $margin_y,
            'mode' => $mode, 'dw' => $dw, 'k' => $k, 'dh' => ($h * 3.7795) / $k,
        ];
    }
}

if (!function_exists('ac_css')) {
    function ac_css(?array $L = null): string
    {
        $L = $L ?: ac_layout();
        $css = <<<'CSS'
<style>
@media print {
    .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay { display: none !important; }
    html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
    .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; padding: 0 !important; }
    .content-body { padding: 0 !important; margin: 0 !important; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .ac-page { margin: 0 !important; border: none !important; box-sizing: border-box !important; width: 100% !important; min-height: 0 !important; page-break-inside: avoid; break-inside: avoid; page-break-after: always; break-after: page; }
    .ac-page:last-child { page-break-after: auto; break-after: auto; }
    .ac-pages { overflow: visible !important; }
    .ac-cell .admitcard2, .ac-cell .admit-half, .ac-cell .admit-full { box-shadow: none !important; }
}
.ac-pages { display: block; overflow-x: auto; }
.ac-page { display: grid; justify-content: center; align-content: start; margin: 0 auto 18px; padding: 8px; border: 1px dashed #cbd5e1; }
.ac-cell { position: relative; overflow: hidden; border-radius: 10px; }
.ac-cell.ac-cell-half, .ac-cell.ac-cell-full { border-radius: 0; overflow: hidden; }
.admitcard2 {
    position: absolute; top: 0; left: 0; transform-origin: top left; display: flex; flex-direction: column;
    background: #fff; overflow: hidden; text-align: left; box-sizing: border-box;
    border: 1.5px solid #0f766e; border-radius: 10px; font-family: 'Segoe UI', Arial, sans-serif;
    box-shadow: 0 2px 10px rgba(15,118,110,.15); page-break-inside: avoid; break-inside: avoid;
}
.admitcard2 .ad-head {
    display: flex; align-items: center; gap: 9px; padding: 9px 11px; color: #fff;
    background: linear-gradient(135deg, #0f3d3e 0%, #0f766e 100%);
}
.admitcard2 .ad-logo {
    min-width: 48px; max-width: 96px; height: 48px; flex: 0 0 auto; border-radius: 8px; background: #fff; padding: 3px 5px;
    display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.admitcard2 .ad-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.admitcard2 .ad-logo span { color: #0f766e; font-weight: 800; font-size: 19px; }
.admitcard2 .ad-inst { flex: 1; min-width: 0; text-align: center; }
.admitcard2 .ad-inst b { display: block; font-size: 14px; line-height: 1.25; }
.admitcard2 .ad-inst small { display: block; font-size: 9.5px; opacity: .92; margin-top: 2px; line-height: 1.3; }
.admitcard2 .ad-inst .web { color: #fde68a; }
.admitcard2 .ad-title {
    display: flex; align-items: center; justify-content: center; gap: 8px;
    background: #f0fdfa; border-bottom: 1px dashed #5eead4; padding: 5px 8px;
}
.admitcard2 .ad-title .pill {
    background: #fbbf24; color: #1e293b; font-weight: 800; font-size: 12px; letter-spacing: 1.5px;
    padding: 2px 12px; border-radius: 20px;
}
.admitcard2 .ad-title .term { font-weight: 700; font-size: 12px; color: #0f3d3e; }
.admitcard2 .ad-body { display: flex; align-items: center; flex: 1 1 auto; gap: 11px; padding: 11px; position: relative; }
.admitcard2 .ad-body::before {
    content: ''; position: absolute; inset: 0; background: var(--ad-wm) center/50% no-repeat; opacity: .06; pointer-events: none;
}
.admitcard2 .ad-photo {
    width: 80px; height: 96px; flex: 0 0 80px; object-fit: cover; border: 2px solid #0f766e; border-radius: 6px; background: #f1f5f9;
    display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 11px;
}
.admitcard2 .ad-info { flex: 1; min-width: 0; position: relative; }
.admitcard2 .ad-name { font-size: 15px; font-weight: 800; color: #0f172a; line-height: 1.25; margin-bottom: 5px; word-break: break-word; }
.admitcard2 .ad-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 3px 10px; }
.admitcard2 .ad-grid span { display: block; font-size: 9px; color: #64748b; text-transform: uppercase; letter-spacing: .4px; line-height: 1.2; }
.admitcard2 .ad-grid b { font-size: 12.5px; color: #0f172a; line-height: 1.3; }
.admitcard2 .ad-qr { width: 66px; height: 66px; flex: 0 0 66px; background: #fff; padding: 2px; border: 1px solid #cbd5e1; border-radius: 6px; }
.admitcard2 .ad-qr img, .admitcard2 .ad-qr canvas { width: 100% !important; height: 100% !important; }
.admitcard2 .ad-foot {
    display: flex; justify-content: space-between; align-items: flex-end; gap: 10px;
    padding: 6px 14px 6px; background: #f8fafc;
}
.admitcard2 .ad-sign { flex: 1; text-align: center; font-size: 9.5px; color: #475569; }
.admitcard2 .ad-sign-img { height: 28px; display: flex; align-items: flex-end; justify-content: center; margin-bottom: 2px; }
.admitcard2 .ad-sign-img img { max-height: 25px; max-width: 90px; object-fit: contain; }
.admitcard2 .ad-sign-line { border-top: 1px solid #64748b; padding-top: 2px; }
.admitcard2 .ad-sign-name { font-weight: 700; color: #0f172a; font-size: 9.5px; line-height: 1.15; }
.admitcard2 .ad-note { text-align: center; font-size: 8.5px; color: #64748b; padding: 0 8px 6px; background: #f8fafc; }
/* wide (চওড়া কার্ড): বড় ফন্ট/ছবি */
.admitcard2.ac-wide .ad-photo { width: 110px; height: 132px; flex-basis: 110px; }
.admitcard2.ac-wide .ad-qr { width: 90px; height: 90px; flex-basis: 90px; }
.admitcard2.ac-wide .ad-name { font-size: 22px; }
.admitcard2.ac-wide .ad-grid b { font-size: 16px; }
.admitcard2.ac-wide .ad-inst b { font-size: 20px; }
.admitcard2.ac-wide .ad-inst small { font-size: 12px; }
/* tall/square: ছবি+তথ্য ওপরে, QR নিচে মাঝে */
.admitcard2.ac-tall .ad-body { flex-wrap: wrap; justify-content: center; align-content: center; }
.admitcard2.ac-tall .ad-info { flex: 1 1 150px; }
.admitcard2.ac-tall .ad-qr { margin: 0 auto; }

/* ====== ২ টা / পাতা — Half Page (Image #2 style, 193mm x 118mm) ====== */
.admit-half {
    width: 100%; height: 100%; box-sizing: border-box; background: #fff; border: 1.5px solid #1e293b;
    display: flex; flex-direction: column; font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif;
    color: #111827; text-align: left; page-break-inside: avoid; break-inside: avoid;
}
.admit-half .ah-head {
    display: flex; align-items: center; gap: 8px; padding: 6px 12px 5px; border-bottom: 1.3px solid #334155;
}
.admit-half .ah-logo {
    width: 50px; height: 50px; flex: 0 0 50px; display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.admit-half .ah-head-spacer { width: 12px; flex: 0 0 12px; }
.admit-half .ah-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.admit-half .ah-logo span {
    width: 44px; height: 44px; border-radius: 50%; border: 2px solid #1e3a8a; color: #1e3a8a;
    font-weight: 900; font-size: 19px; display: flex; align-items: center; justify-content: center;
}
.admit-half .ah-inst { flex: 1; text-align: center; min-width: 0; }
.admit-half .ah-inst-name {
    font-size: 16.5px; font-weight: 900; color: #1e3a8a; letter-spacing: .25px; line-height: 1.15;
    text-transform: uppercase; white-space: nowrap;
}
.admit-half .ah-inst-sub {
    font-size: 12px; color: #334155; font-style: italic; font-family: Georgia, 'Times New Roman', serif;
    margin-top: 2px; line-height: 1.2; overflow-wrap: break-word;
}
.admit-half .ah-inst-sub.ah-sub-top { margin-top: 0; margin-bottom: 2px; }
.admit-half .ah-inst-addr {
    font-size: 10px; color: #475569; margin-top: 1px; line-height: 1.2; overflow-wrap: break-word;
}
.admit-half .ah-inst-contact {
    font-size: 10.5px; color: #1e293b; font-weight: 600; margin-top: 2px; line-height: 1.2;
}
.admit-half .ah-title-row { position: relative; text-align: center; padding: 5px 14px 2px; }
.admit-half .ah-card-box {
    display: inline-block; border: 1.4px solid #111827; padding: 2px 36px;
    font-size: 15px; font-weight: 800; color: #0f172a; line-height: 1.25;
}
.admit-half .ah-term {
    font-size: 13px; font-weight: 700; text-decoration: underline; text-underline-offset: 2px;
    color: #111827; margin-top: 3px;
}
.admit-half .ah-issue { position: absolute; right: 14px; top: 7px; font-size: 11px; color: #111827; }
.admit-half .ah-body {
    flex: 1 1 auto; display: flex; align-items: flex-start; gap: 12px; padding: 10px 16px 2px; min-height: 0;
}
.admit-half .ah-info-wrap {
    flex: 1; min-width: 0; display: grid; grid-template-columns: 1.35fr 1fr; gap: 0 14px; align-items: end;
}
.admit-half .ah-kv { width: 100%; border-collapse: collapse; }
.admit-half .ah-kv td { padding: 3px 2px; font-size: 12.5px; color: #111827; vertical-align: top; line-height: 1.3; }
.admit-half .ah-kv td.ah-lbl { width: 82px; font-weight: 700; white-space: nowrap; }
.admit-half .ah-kv td.ah-col { width: 10px; font-weight: 700; text-align: center; }
.admit-half .ah-kv td.ah-val { font-weight: 500; overflow-wrap: break-word; }
.admit-half .ah-photo {
    width: 106px; height: 118px; flex: 0 0 106px; border: 1.5px solid #111827; background: #f8fafc;
    overflow: hidden; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 11px;
}
.admit-half .ah-photo img { width: 100%; height: 100%; object-fit: cover; }
.admit-half .ah-sigs {
    display: flex; justify-content: space-between; align-items: flex-end; gap: 36px; padding: 2px 32px 6px;
}
.admit-half .ah-sig { width: 40%; text-align: center; }
.admit-half .ah-sig-img { height: 34px; display: flex; align-items: flex-end; justify-content: center; margin-bottom: 2px; }
.admit-half .ah-sig-img img { max-height: 30px; max-width: 140px; object-fit: contain; }
.admit-half .ah-sig-line {
    border-top: 1.2px solid #111827; padding-top: 3px; font-size: 11.5px; font-weight: 600; color: #111827;
}
.admit-half .ah-sig-name { font-size: 11px; font-weight: 700; color: #0f172a; margin-top: 2px; line-height: 1.15; }
.admit-half .ah-sig-role { font-size: 10.5px; font-weight: 500; color: #334155; line-height: 1.15; }
.admit-half .ah-nb {
    margin: 0 14px 8px; border: 1px solid #475569; padding: 4px 8px;
    font-size: 10.5px; font-weight: 700; line-height: 1.3; color: #111827;
}

/* ====== ১ টা / পাতা — Full Page (Image #1 style, 193mm x 278mm) ====== */
.admit-full {
    width: 100%; height: 100%; box-sizing: border-box; background: #fff; border: 1.2px solid #4b5563;
    display: flex; flex-direction: column; font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif;
    color: #111827; text-align: left; overflow: hidden; page-break-inside: avoid; break-inside: avoid;
}
.admit-full .af-head {
    display: flex; align-items: center; gap: 10px; padding: 7px 12px; border-bottom: 1px solid #6b7280;
}
.admit-full .af-logo, .admit-full .af-head-spacer {
    width: 50px; height: 50px; flex: 0 0 50px; display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.admit-full .af-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.admit-full .af-logo span {
    width: 44px; height: 44px; border-radius: 50%; border: 2px solid #1e3a8a; color: #1e3a8a;
    font-weight: 800; font-size: 18px; display: flex; align-items: center; justify-content: center;
}
.admit-full .af-head-text { flex: 1; text-align: center; min-width: 0; }
.admit-full .af-inst {
    font-size: 15.5px; font-weight: 800; color: #1e293b; text-transform: uppercase;
    letter-spacing: .3px; line-height: 1.2;
}
.admit-full .af-title {
    font-size: 13px; font-weight: 700; color: #111827; text-transform: uppercase; margin-top: 2px; line-height: 1.2;
}
.admit-full .af-sub { font-size: 10px; color: #475569; margin-top: 1px; }
.admit-full .af-slogan { font-size: 10px; font-style: italic; color: #334155; margin-top: 1px; }
.admit-full .af-slogan.af-slogan-top { margin-top: 0; margin-bottom: 2px; }
.admit-full .af-upper {
    display: grid; grid-template-columns: 40% 36% 24%; border-bottom: 1px solid #6b7280;
}
.admit-full .af-col-left { border-right: 1px solid #9ca3af; display: flex; flex-direction: column; min-width: 0; }
.admit-full .af-lrow {
    display: grid; grid-template-columns: 38% 62%; border-bottom: 1px solid #cbd5e1;
    padding: 4px 6px; font-size: 10px; line-height: 1.3; align-items: start;
}
.admit-full .af-lrow.af-grow { flex: 1 1 auto; }
.admit-full .af-lrow:last-child { border-bottom: 0; }
.admit-full .af-lk { color: #374151; font-weight: 600; padding-right: 4px; }
.admit-full .af-lv { color: #0f172a; font-weight: 700; overflow-wrap: break-word; }
.admit-full .af-lv-reg { font-weight: 500; }
.admit-full .af-col-mid { border-right: 1px solid #9ca3af; display: flex; flex-direction: column; min-width: 0; }
.admit-full .af-mgrid2 { display: grid; grid-template-columns: 1fr 1fr; }
.admit-full .af-mgrid3 { display: grid; grid-template-columns: 1fr 1fr 1fr; }
.admit-full .af-mcell { border-right: 1px solid #cbd5e1; border-bottom: 1px solid #9ca3af; min-width: 0; }
.admit-full .af-mcell:last-child { border-right: 0; }
.admit-full .af-mlbl {
    background: #f8fafc; font-size: 8.5px; color: #374151; font-weight: 600;
    text-align: center; padding: 2px 4px; border-bottom: 1px solid #cbd5e1; line-height: 1.2;
}
.admit-full .af-mval {
    font-size: 10.5px; font-weight: 700; color: #0f172a; text-align: center;
    padding: 4px; line-height: 1.25; overflow-wrap: break-word;
}
.admit-full .af-mval-lg { font-size: 12px; }
.admit-full .af-mband-title {
    background: #f1f5f9; font-size: 8.5px; font-weight: 700; color: #1e293b; text-align: center;
    padding: 2px 4px; border-bottom: 1px solid #cbd5e1; text-transform: uppercase; letter-spacing: .3px;
}
.admit-full .af-msig {
    flex: 1 1 auto; display: flex; flex-direction: column; align-items: center; justify-content: flex-end;
    padding: 8px 6px 5px; text-align: center; min-height: 54px;
}
.admit-full .af-msig img { max-height: 26px; max-width: 120px; object-fit: contain; margin-bottom: 2px; }
.admit-full .af-msig-rule { border-top: 1px dashed #334155; padding-top: 3px; min-width: 130px; margin-top: 2px; }
.admit-full .af-msig-name { font-size: 9.5px; font-weight: 700; color: #0f172a; line-height: 1.15; }
.admit-full .af-msig-lbl { font-size: 9.5px; font-weight: 700; color: #1f2937; }
.admit-full .af-col-right { display: flex; flex-direction: column; min-width: 0; }
.admit-full .af-roll-box { border-bottom: 1px solid #9ca3af; text-align: center; }
.admit-full .af-roll-lbl {
    background: #f8fafc; font-size: 9px; font-weight: 700; color: #374151;
    padding: 2px 4px; border-bottom: 1px solid #cbd5e1;
}
.admit-full .af-roll-val { font-size: 16px; font-weight: 800; color: #0f172a; padding: 4px; line-height: 1.2; }
.admit-full .af-photo-wrap {
    flex: 1 1 auto; display: flex; align-items: center; justify-content: center;
    padding: 7px; border-bottom: 1px solid #9ca3af;
}
.admit-full .af-photo {
    width: 112px; height: 132px; border: 1px solid #6b7280; background: #f8fafc; overflow: hidden;
    display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 11px;
}
.admit-full .af-photo img { width: 100%; height: 100%; object-fit: cover; }
.admit-full .af-cand-sig {
    height: 70px; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; padding: 4px 6px 5px;
}
.admit-full .af-cand-sig-lbl {
    font-size: 9.5px; color: #1f2937; font-weight: 600; border-top: 1px dashed #cbd5e1;
    width: 92%; text-align: center; padding-top: 2px;
}
.admit-full .af-rules-sec {
    flex: 1 1 auto; padding: 5px 10px 5px; display: flex; flex-direction: column; gap: 3px;
    overflow: hidden; font-size: 9px; line-height: 1.3; color: #1f2937;
}
.admit-full .af-note { color: #b91c1c; font-size: 8.8px; line-height: 1.28; text-align: justify; }
.admit-full .af-rules-title { font-size: 9.6px; font-weight: 800; color: #111827; margin-top: 1px; }
.admit-full .af-rule-item { margin-bottom: 1.5px; text-align: justify; }
.admit-full .af-rules-ol { margin: 0; padding-left: 16px; }
.admit-full .af-rules-ol li { margin-bottom: 1.5px; text-align: justify; }
.admit-full .af-strip { font-size: 8.8px; line-height: 1.28; text-align: justify; }
.admit-full .af-strip-lbl { color: #b91c1c; font-weight: 800; }
.admit-full .af-foot {
    margin-top: auto; flex-shrink: 0; border-top: 1px solid #cbd5e1; padding: 4px 10px 5px;
    display: flex; justify-content: space-between; align-items: flex-end; gap: 10px;
    font-size: 9px; color: #374151; background: #fff;
}
.admit-full .af-foot-left { text-align: left; line-height: 1.3; }
.admit-full .af-foot-right { text-align: right; line-height: 1.1; }
.admit-full .af-pow-lbl { font-size: 8px; font-style: italic; color: #475569; }
.admit-full .af-pow-logo { height: 15px; width: auto; display: block; margin: 1px 0 1px auto; }
.admit-full .af-pow-url { font-size: 8px; font-weight: 600; color: #16285B; }

/* ====== ১ টা / পাতা — Template 2: Modern Routine & QR ====== */
.admit-modern {
    width: 100%; height: 100%; box-sizing: border-box; background: #fff;
    padding: 0; display: flex; flex-direction: column;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif;
    color: #111827; text-align: left; overflow: hidden; page-break-inside: avoid; break-inside: avoid;
}
.admit-modern .am-head {
    display: flex; align-items: center; gap: 14px; margin-bottom: 6px;
}
.admit-modern .am-logo {
    width: 74px; height: 74px; flex: 0 0 74px; display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.admit-modern .am-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.admit-modern .am-logo span {
    width: 62px; height: 62px; border-radius: 50%; border: 2px solid #16285B; color: #16285B;
    font-weight: 800; font-size: 24px; display: flex; align-items: center; justify-content: center;
}
.admit-modern .am-inst { flex: 1; min-width: 0; }
.admit-modern .am-inst-name { font-size: 20px; font-weight: 600; color: #111827; line-height: 1.2; margin-bottom: 3px; }
.admit-modern .am-inst-slogan { font-size: 11px; font-style: italic; color: #374151; line-height: 1.25; }
.admit-modern .am-inst-slogan.am-slogan-top { margin-bottom: 2px; }
.admit-modern .am-inst-addr { font-size: 10.5px; color: #374151; line-height: 1.3; }
.admit-modern .am-inst-contact { font-size: 10.5px; color: #1f2937; line-height: 1.3; margin-top: 1px; }
.admit-modern .am-qr-box { flex: 0 0 74px; text-align: center; }
.admit-modern .am-qr-box .ad-qr { width: 68px; height: 68px; margin: 0 auto; padding: 2px; background: #fff; border: 1px solid #cbd5e1; }
.admit-modern .am-qr-box .ad-qr img, .admit-modern .am-qr-box .ad-qr canvas { width: 100% !important; height: 100% !important; }
.admit-modern .am-qr-cap { font-size: 8px; color: #64748b; margin-top: 2px; }
.admit-modern .am-title { text-align: center; font-size: 17px; font-weight: 800; color: #0f172a; letter-spacing: .2px; margin: 12px 0 9px; }
.admit-modern .am-exam-box {
    border: 1.1px solid #374151; background: #f3f4f6; padding: 7px 12px 8px; margin-bottom: 12px;
}
.admit-modern .am-exam-banner { text-align: center; font-size: 13.5px; font-weight: 700; color: #0f172a; margin-bottom: 5px; }
.admit-modern .am-meta-grid { width: 100%; border-collapse: collapse; font-size: 11.2px; }
.admit-modern .am-meta-grid td { padding: 2.5px 4px; vertical-align: top; line-height: 1.3; }
.admit-modern .am-mk { font-weight: 700; color: #1f2937; white-space: nowrap; width: 12%; }
.admit-modern .am-mv { color: #111827; font-weight: 500; width: 21%; overflow-wrap: break-word; }
.admit-modern .am-cand-wrap {
    display: flex; align-items: flex-start; gap: 14px; background: #f8fafc; padding: 9px 12px;
    margin-bottom: 14px; border: 1px solid #e5e7eb;
}
.admit-modern .am-cand-tbl { flex: 1; width: 100%; border-collapse: collapse; font-size: 11.2px; }
.admit-modern .am-cand-tbl td { padding: 2.8px 4px; vertical-align: top; line-height: 1.32; }
.admit-modern .am-cand-grid2 { flex: 1; min-width: 0; display: grid; grid-template-columns: 1fr 1fr; gap: 0 14px; align-items: start; }
.admit-modern .am-cand-grid2 .am-cand-tbl { width: 100%; }
.admit-modern .am-cand-grid2 .am-ck { width: 104px; }
.admit-modern .am-ck { font-weight: 700; color: #1f2937; width: 116px; white-space: nowrap; }
.admit-modern .am-ck2 { font-weight: 700; color: #1f2937; width: 58px; white-space: nowrap; padding-left: 10px; }
.admit-modern .am-photo {
    width: 96px; height: 112px; flex: 0 0 96px; border: 1px solid #cbd5e1; background: #fff;
    overflow: hidden; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 11px;
}
.admit-modern .am-photo img { width: 100%; height: 100%; object-fit: cover; }
.admit-modern .am-routine-box {
    border: 1.1px solid #374151; background: #f8fafc; padding: 8px 11px; margin-bottom: 14px;
}
.admit-modern .am-routine-title { text-align: center; font-size: 12.5px; font-weight: 700; color: #0f172a; margin-bottom: 5px; }
.admit-modern .am-routine-grid2 { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; align-items: start; }
.admit-modern .am-routine-tbl { width: 100%; border-collapse: collapse; font-size: 10.2px; background: #fff; }
.admit-modern .am-routine-tbl th, .admit-modern .am-routine-tbl td { border: 1px solid #9ca3af; padding: 3px 5px; text-align: left; }
.admit-modern .am-routine-tbl th { background: #e5e7eb; font-weight: 700; color: #111827; }
.admit-modern .am-routine-grid2 .am-routine-tbl { font-size: 8.6px; }
.admit-modern .am-routine-grid2 .am-routine-tbl th,
.admit-modern .am-routine-grid2 .am-routine-tbl td { padding: 2.4px 4px; line-height: 1.25; }
.admit-modern .am-routine-tbl .am-rc { text-align: center; }
.admit-modern .am-routine-empty { min-height: 32px; }
.admit-modern .am-sched-row {
    display: flex; justify-content: space-around; align-items: center; gap: 12px; font-size: 11.2px; padding: 3px 0; flex-wrap: wrap;
}
.admit-modern .am-rules { flex: 0 1 auto; font-size: 10.6px; line-height: 1.42; color: #111827; margin-bottom: 8px; }
.admit-modern .am-rules-head { font-weight: 700; font-size: 11.8px; margin-bottom: 4px; color: #0f172a; }
.admit-modern .am-rules-note { color: #b91c1c; font-size: 9.8px; margin-bottom: 4px; text-align: left; }
.admit-modern .am-rule-item { margin-bottom: 3px; text-align: left; }
.admit-modern .am-rules-ol { margin: 0; padding-left: 18px; }
.admit-modern .am-rules-ol li { margin-bottom: 3px; text-align: left; }
.admit-modern .am-rules-strip { font-size: 9.8px; margin-top: 4px; text-align: left; }
.admit-modern .am-sig-row {
    display: flex; justify-content: flex-end; margin-top: auto; padding-top: 16px; margin-bottom: 12px; padding-right: 10px;
}
.admit-modern .am-sig-box { width: 155px; text-align: center; }
.admit-modern .am-sig-img { height: 34px; display: flex; align-items: flex-end; justify-content: center; margin-bottom: 2px; }
.admit-modern .am-sig-img img { max-height: 32px; max-width: 145px; object-fit: contain; }
.admit-modern .am-sig-line { border-top: 1.2px solid #111827; padding-top: 2px; font-size: 11px; font-weight: 700; color: #0f172a; }
.admit-modern .am-sig-name { font-size: 10.5px; font-weight: 700; color: #0f172a; line-height: 1.15; }
.admit-modern .am-sig-role { font-size: 10px; font-weight: 600; color: #374151; line-height: 1.15; }
.admit-modern .am-foot {
    margin-top: auto; border-top: 1px solid #cbd5e1; padding-top: 6px;
    display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; font-size: 9.5px; color: #374151;
}
.admit-modern .am-sig-row + .am-foot { margin-top: 0; }
.admit-modern .am-foot-left { text-align: left; line-height: 1.35; }
.admit-modern .am-foot-right { text-align: right; line-height: 1.15; }
.admit-modern .am-pow-lbl { font-size: 8.5px; font-style: italic; color: #475569; }
.admit-modern .am-pow-logo { height: 16px; width: auto; display: block; margin: 2px 0 1px auto; }
.admit-modern .am-pow-url { font-size: 8.5px; font-weight: 600; color: #16285B; }
/* Auto compact spacing for high subject counts (> 8 rows) */
.admit-modern.am-dense .am-head { margin-bottom: 4px; gap: 10px; }
.admit-modern.am-dense .am-title { margin: 6px 0 5px; font-size: 15.5px; }
.admit-modern.am-dense .am-exam-box { padding: 5px 10px 6px; margin-bottom: 7px; }
.admit-modern.am-dense .am-cand-wrap { padding: 6px 10px; margin-bottom: 8px; gap: 10px; }
.admit-modern.am-dense .am-cand-tbl td { padding: 1.8px 4px; font-size: 10.5px; }
.admit-modern.am-dense .am-routine-box { padding: 6px 9px; margin-bottom: 8px; }
.admit-modern.am-dense .am-routine-tbl th,
.admit-modern.am-dense .am-routine-tbl td { padding: 1.8px 4px; font-size: 8.2px; }
.admit-modern.am-dense .am-rules { font-size: 9.8px; line-height: 1.32; margin-bottom: 4px; }
.admit-modern.am-dense .am-sig-row { padding-top: 8px; margin-bottom: 6px; }

/* ====== ২ টা / পাতা — Cut Line Divider ====== */
.ac-cell.ac-cell-2up { border-radius: 0; overflow: visible; }
.ac-cell.ac-cell-2up:nth-child(odd):not(:last-child)::after {
    content: "\2702  ----------------------------------------------------------------------------------------------------";
    position: absolute; left: 0; right: 0; bottom: -5.2mm;
    text-align: center; font-size: 10px; color: #94a3b8; letter-spacing: 1px;
    border-top: 1px dashed #94a3b8; line-height: 0; padding-top: 0; pointer-events: none;
    overflow: hidden; white-space: nowrap;
}

/* ====== ২ টা / পাতা — Ornate Filigree & Subjects (2ornate_filigree) ====== */
.admit-ornate {
    position: relative; width: 100%; height: 100%; box-sizing: border-box; background: #fffdf7;
    padding: 13px 16px 10px; display: flex; flex-direction: column; overflow: hidden;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Georgia, serif; color: #0f172a; text-align: left;
    page-break-inside: avoid; break-inside: avoid;
}
.admit-ornate .ao-inner { position: relative; z-index: 1; display: flex; flex-direction: column; flex: 1 1 auto; min-height: 0; }
.admit-ornate .ao-head { display: flex; align-items: center; gap: 10px; padding-bottom: 5px; border-bottom: 1.5px solid #a16207; }
.admit-ornate .ao-crest {
    width: 52px; height: 52px; flex: 0 0 52px; border-radius: 50%; border: 2px solid #a16207;
    background: #fff; padding: 2px; display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.admit-ornate .ao-crest img { max-width: 100%; max-height: 100%; object-fit: contain; border-radius: 50%; }
.admit-ornate .ao-crest span { font-weight: 900; font-size: 20px; color: #a16207; }
.admit-ornate .ao-inst { flex: 1; min-width: 0; text-align: center; }
.admit-ornate .ao-inst-name { font-size: 15.5px; font-weight: 900; color: #1e293b; text-transform: uppercase; letter-spacing: .3px; line-height: 1.15; }
.admit-ornate .ao-inst-slogan { font-size: 9.5px; font-style: italic; color: #475569; margin-top: 1px; }
.admit-ornate .ao-inst-addr { font-size: 9.5px; color: #475569; margin-top: 1px; line-height: 1.2; }
.admit-ornate .ao-qr-corner { flex: 0 0 48px; text-align: center; }
.admit-ornate .ao-qr-corner .ad-qr { width: 46px; height: 46px; padding: 2px; border: 1px solid #cbd5e1; background: #fff; border-radius: 4px; }
.admit-ornate .ao-qr-corner .ad-qr img, .admit-ornate .ao-qr-corner .ad-qr canvas { width: 100% !important; height: 100% !important; }
.admit-ornate .ao-pill-bar { display: flex; align-items: center; justify-content: center; gap: 12px; margin: 6px 0 5px; }
.admit-ornate .ao-exam-lbl { font-size: 11.5px; font-weight: 700; color: #0f172a; }
.admit-ornate .ao-main { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 6px; }
.admit-ornate .ao-left { flex: 1.25; min-width: 0; }
.admit-ornate .ao-kv { width: 100%; border-collapse: collapse; font-size: 10.8px; }
.admit-ornate .ao-kv td { padding: 2px 3px; vertical-align: top; line-height: 1.28; }
.admit-ornate .ao-kv td.ao-k { width: 96px; font-weight: 700; color: #334155; white-space: nowrap; }
.admit-ornate .ao-kv td.ao-c { width: 8px; font-weight: 700; }
.admit-ornate .ao-kv td.ao-v { font-weight: 600; color: #0f172a; overflow-wrap: break-word; }
.admit-ornate .ao-right { display: flex; gap: 8px; align-items: flex-start; flex: 0 0 auto; }
.admit-ornate .ao-box-grid {
    display: grid; grid-template-columns: 1fr 1fr; border: 1.2px solid #94a3b8; border-radius: 4px; overflow: hidden; background: #fff;
    min-width: 170px;
}
.admit-ornate .ao-bcell { padding: 3px 6px; border-right: 1px solid #cbd5e1; border-bottom: 1px solid #cbd5e1; font-size: 9.5px; }
.admit-ornate .ao-bcell:nth-child(2n) { border-right: 0; }
.admit-ornate .ao-bcell:nth-last-child(-n+2) { border-bottom: 0; }
.admit-ornate .ao-bcell span { display: block; font-size: 8px; text-transform: uppercase; color: #64748b; font-weight: 700; line-height: 1.1; }
.admit-ornate .ao-bcell b { display: block; font-size: 11px; color: #0f172a; font-weight: 800; line-height: 1.2; margin-top: 1px; }
.admit-ornate .ao-photo {
    width: 68px; height: 80px; flex: 0 0 68px; border: 1.5px solid #a16207; border-radius: 4px; background: #f8fafc;
    overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 9.5px; color: #94a3b8;
}
.admit-ornate .ao-photo img { width: 100%; height: 100%; object-fit: cover; }
.admit-ornate .ao-subj-box {
    border: 1px solid #cbd5e1; border-radius: 4px; background: #ffffffcc; padding: 4px 7px; margin-bottom: 5px;
}
.admit-ornate .ao-subj-title { font-size: 9.5px; font-weight: 800; color: #0f766e; text-transform: uppercase; letter-spacing: .4px; margin-bottom: 3px; border-bottom: 1px dashed #cbd5e1; padding-bottom: 2px; }
.admit-ornate .ao-subj-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 2px 8px; font-size: 9.2px; line-height: 1.25; }
.admit-ornate .ao-subj-item { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; color: #1e293b; }
.admit-ornate .ao-subj-code { font-weight: 800; color: #a16207; margin-right: 3px; }
.admit-ornate .ao-foot {
    margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; gap: 18px; padding-top: 4px;
}
.admit-ornate .ao-sig { width: 155px; text-align: center; }
.admit-ornate .ao-sig-img { height: 34px; display: flex; align-items: flex-end; justify-content: center; margin-bottom: 2px; }
.admit-ornate .ao-sig-img img { max-height: 30px; max-width: 110px; object-fit: contain; }
.admit-ornate .ao-sig-line { border-top: 1.1px solid #334155; padding-top: 2px; font-size: 9.5px; font-weight: 700; color: #1e293b; }
.admit-ornate .ao-sig-name { font-size: 9px; font-weight: 700; color: #0f172a; line-height: 1.1; }
.admit-ornate .ao-pow { text-align: center; font-size: 7.5px; color: #64748b; }
.admit-ornate .ao-pow img { height: 12px; width: auto; display: block; margin: 1px auto 0; }
.admit-ornate.ao-dense { padding: 9px 14px 7px; }
.admit-ornate.ao-dense .ao-head { padding-bottom: 3px; }
.admit-ornate.ao-dense .ao-crest { width: 44px; height: 44px; flex: 0 0 44px; }
.admit-ornate.ao-dense .ao-pill-bar { margin: 4px 0 3px; }
.admit-ornate.ao-dense .ao-main { margin-bottom: 4px; }
.admit-ornate.ao-dense .ao-kv td { padding: 1.2px 3px; font-size: 10px; line-height: 1.2; }
.admit-ornate.ao-dense .ao-subj-box { padding: 3px 6px; margin-bottom: 3px; }
.admit-ornate.ao-dense .ao-subj-grid { font-size: 8.5px; line-height: 1.18; gap: 1.5px 6px; }
.admit-ornate.ao-dense .ao-foot { padding-top: 2px; }

/* ====== ২ টা / পাতা — Modern Executive with Routine & QR (2modern_qr) ====== */
.admit-m2 {
    position: relative; width: 100%; height: 100%; box-sizing: border-box; background: #fff;
    border: 1.5px solid #1e3a8a; border-radius: 6px; padding: 9px 13px 8px;
    display: flex; flex-direction: column; overflow: hidden;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a; text-align: left;
    page-break-inside: avoid; break-inside: avoid;
}
.admit-m2 .am2-head {
    display: flex; align-items: center; gap: 10px; background: linear-gradient(135deg, #0f172a 0%, #1e3a8a 100%);
    color: #fff; padding: 6px 10px; border-radius: 4px; margin-bottom: 6px;
}
.admit-m2 .am2-logo {
    width: 42px; height: 42px; flex: 0 0 42px; background: #fff; border-radius: 6px; padding: 2px;
    display: flex; align-items: center; justify-content: center; overflow: hidden;
}
.admit-m2 .am2-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.admit-m2 .am2-logo span { font-weight: 800; font-size: 17px; color: #1e3a8a; }
.admit-m2 .am2-inst { flex: 1; min-width: 0; }
.admit-m2 .am2-inst-name { font-size: 14px; font-weight: 800; line-height: 1.15; }
.admit-m2 .am2-inst-sub { font-size: 9px; opacity: .9; line-height: 1.2; margin-top: 1px; }
.admit-m2 .am2-qr { width: 46px; height: 46px; flex: 0 0 46px; background: #fff; padding: 2px; border-radius: 4px; }
.admit-m2 .am2-qr .ad-qr { width: 42px; height: 42px; }
.admit-m2 .am2-qr .ad-qr img, .admit-m2 .am2-qr .ad-qr canvas { width: 100% !important; height: 100% !important; }
.admit-m2 .am2-banner {
    display: flex; justify-content: space-between; align-items: center; gap: 8px;
    background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 4px; padding: 3px 10px; margin-bottom: 6px;
}
.admit-m2 .am2-badge { background: #0f766e; color: #fff; font-weight: 800; font-size: 10.5px; padding: 1.5px 10px; border-radius: 4px; letter-spacing: .5px; text-transform: uppercase; }
.admit-m2 .am2-exam { font-size: 11px; font-weight: 700; color: #1e3a8a; }
.admit-m2 .am2-top { display: flex; gap: 10px; align-items: flex-start; margin-bottom: 5px; }
.admit-m2 .am2-info { flex: 1; min-width: 0; display: grid; grid-template-columns: repeat(3, 1fr); gap: 3px 8px; font-size: 9.8px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 5px 8px; }
.admit-m2 .am2-info .am2-span2 { grid-column: span 2; }
.admit-m2 .am2-info span { display: block; font-size: 8px; color: #64748b; text-transform: uppercase; font-weight: 700; line-height: 1.1; }
.admit-m2 .am2-info b { display: block; color: #0f172a; font-size: 10.2px; font-weight: 700; line-height: 1.2; overflow-wrap: break-word; }
.admit-m2 .am2-photo {
    width: 64px; height: 74px; flex: 0 0 64px; border: 1.5px solid #1e3a8a; border-radius: 4px; background: #f8fafc;
    overflow: hidden; display: flex; align-items: center; justify-content: center; font-size: 9px; color: #94a3b8;
}
.admit-m2 .am2-photo img { width: 100%; height: 100%; object-fit: cover; }
.admit-m2 .am2-rt-wrap { flex: 1 1 auto; min-height: 0; overflow: hidden; margin-bottom: 4px; }
.admit-m2 .am2-rt-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
.admit-m2 .am2-rt-tbl { width: 100%; border-collapse: collapse; font-size: 8.3px; }
.admit-m2 .am2-rt-tbl th, .admit-m2 .am2-rt-tbl td { border: 1px solid #cbd5e1; padding: 2px 4px; text-align: left; line-height: 1.2; }
.admit-m2 .am2-rt-tbl th { background: #e2e8f0; color: #0f172a; font-weight: 700; }
.admit-m2 .am2-foot {
    margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; gap: 12px;
    padding-top: 4px;
}
.admit-m2 .am2-sig { width: 135px; text-align: center; }
.admit-m2 .am2-sig-img { height: 34px; display: flex; align-items: flex-end; justify-content: center; margin-bottom: 1px; }
.admit-m2 .am2-sig-img img { max-height: 30px; max-width: 100px; object-fit: contain; }
.admit-m2 .am2-sig-line { border-top: 1px solid #334155; padding-top: 2px; font-size: 9px; font-weight: 700; color: #0f172a; }
.admit-m2 .am2-pow { text-align: center; font-size: 7.5px; color: #64748b; }
.admit-m2 .am2-pow img { height: 12px; width: auto; display: block; margin: 1px auto 0; }
.admit-m2.am2-dense { padding: 6px 11px 6px; }
.admit-m2.am2-dense .am2-head { padding: 4px 8px; margin-bottom: 4px; }
.admit-m2.am2-dense .am2-banner { padding: 2px 8px; margin-bottom: 4px; }
.admit-m2.am2-dense .am2-top { margin-bottom: 3px; gap: 8px; }
.admit-m2.am2-dense .am2-info { padding: 3px 7px; gap: 2px 6px; }
.admit-m2.am2-dense .am2-photo { width: 56px; height: 64px; flex: 0 0 56px; }
.admit-m2.am2-dense .am2-rt-tbl { font-size: 7.8px; }
.admit-m2.am2-dense .am2-rt-tbl th,
.admit-m2.am2-dense .am2-rt-tbl td { padding: 1.5px 3px; line-height: 1.15; }
.admit-m2.am2-dense .am2-foot { padding-top: 2px; }

/* ====== Grayscale / B&W Print Mode (.ac-pages.ac-gray) ====== */
.ac-pages.ac-gray img,
.ac-pages.ac-gray canvas { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
.ac-pages.ac-gray .admitcard2 { border-color: #111827 !important; box-shadow: none !important; }
.ac-pages.ac-gray .admitcard2 .ad-head { background: #fff !important; color: #111827 !important; border-bottom: 1.5px solid #111827 !important; }
.ac-pages.ac-gray .admitcard2 .ad-logo { border: 1px solid #cbd5e1; }
.ac-pages.ac-gray .admitcard2 .ad-logo span,
.ac-pages.ac-gray .admitcard2 .ad-inst .web,
.ac-pages.ac-gray .admitcard2 .ad-title .term { color: #111827 !important; }
.ac-pages.ac-gray .admitcard2 .ad-title { background: #f3f4f6 !important; border-bottom-color: #6b7280 !important; }
.ac-pages.ac-gray .admitcard2 .ad-title .pill { background: #fff !important; color: #111827 !important; border: 1px solid #111827 !important; }
.ac-pages.ac-gray .admitcard2 .ad-photo { border-color: #374151 !important; }
.ac-pages.ac-gray .admit-half .ah-inst-name,
.ac-pages.ac-gray .admit-half .ah-logo span,
.ac-pages.ac-gray .admit-full .af-logo span,
.ac-pages.ac-gray .admit-full .af-note,
.ac-pages.ac-gray .admit-full .af-strip-lbl,
.ac-pages.ac-gray .admit-full .af-pow-url,
.ac-pages.ac-gray .admit-modern .am-logo span,
.ac-pages.ac-gray .admit-modern .am-rules-note,
.ac-pages.ac-gray .admit-modern .am-pow-url,
.ac-pages.ac-gray .admit-ornate .ao-crest span,
.ac-pages.ac-gray .admit-ornate .ao-subj-code,
.ac-pages.ac-gray .admit-ornate .ao-subj-title,
.ac-pages.ac-gray .admit-m2 .am2-exam { color: #111827 !important; border-color: #111827 !important; }
.ac-pages.ac-gray .admit-m2, .ac-pages.ac-gray .admit-ornate { border-color: #111827 !important; background: #fff !important; }
.ac-pages.ac-gray .admit-m2 .am2-head { background: #fff !important; color: #111827 !important; border-bottom: 1.5px solid #111827; }
.ac-pages.ac-gray .admit-m2 .am2-badge,
.ac-pages.ac-gray .admit-ornate .dt-ribbon-pill { background: #1f2937 !important; color: #fff !important; }

/* ====== Modern Emerald Detailed & Minimal Admit Cards ====== */
.admit-me-card {
    width: 100%; height: 100%; background: #ffffff; border: 1.5px solid #14533c; border-radius: 10px;
    padding: 12px 14px 10px; box-sizing: border-box; display: flex; flex-direction: column;
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #0f172a; text-align: left;
}
.admit-me-head {
    background: #edf5f1; border-bottom: 1.5px solid #14533c; border-radius: 8px; padding: 8px 12px;
    display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px;
}
.admit-me-logo { width: 42px; height: 42px; border-radius: 8px; background: #fff; border: 1px solid #cfe0d6; display: flex; align-items: center; justify-content: center; overflow: hidden; flex: 0 0 42px; }
.admit-me-logo img { width: 100%; height: 100%; object-fit: contain; }
.admit-me-stu {
    background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; padding: 9px 12px;
    display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 9px;
}
.admit-me-photo { width: 58px; height: 70px; border: 1px dashed #94a3b8; border-radius: 6px; background: #fff; display: flex; align-items: center; justify-content: center; font-size: 9px; color: #64748b; flex: 0 0 58px; overflow: hidden; }
.admit-me-photo img { width: 100%; height: 100%; object-fit: cover; }
.admit-me-fields { flex: 1; display: grid; grid-template-columns: repeat(5, 1fr); gap: 4px 10px; font-size: 10.5px; }
.admit-me-fields span { display: block; font-size: 8.5px; color: #64748b; }
.admit-me-fields strong { display: block; font-size: 11px; color: #0f172a; line-height: 1.25; }
.admit-me-qr { width: 66px; text-align: center; flex: 0 0 66px; }
.admit-me-qr .ad-qr { width: 58px; height: 58px; margin: 0 auto; border: 1px solid #14533c; padding: 2px; border-radius: 5px; background: #fff; }
.admit-me-qr .ad-qr canvas, .admit-me-qr .ad-qr img { width: 100% !important; height: 100% !important; }
.admit-me-rt { width: 100%; border-collapse: collapse; font-size: 10px; border: 1px solid #cbd5e1; border-radius: 6px; overflow: hidden; margin-bottom: 10px; }
.admit-me-rt th { background: #edf5f1; color: #0f3f2d; padding: 4px 7px; border-bottom: 1px solid #cbd5e1; text-align: left; font-weight: 700; }
.admit-me-rt td { padding: 3.5px 7px; border-bottom: 1px solid #f1f5f9; }
.admit-me-instr { background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 6px; padding: 7px 11px; font-size: 9.5px; color: #475569; margin-bottom: 10px; }
.admit-me-sigs { margin-top: auto; display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; font-size: 10px; color: #475569; padding-top: 8px; }
.admit-me-foot { margin-top: 6px; padding-top: 4px; border-top: 1px solid #e2e8f0; }
</style>
CSS;
        $my = (float) ($L['my'] ?? 8);
        $mx = (float) ($L['mx'] ?? 8);
        $paper = in_array($L['paper'] ?? 'A4', ['A4', 'Letter', 'Legal'], true) ? (string) $L['paper'] : 'A4';
        $page = '@page { size: ' . $paper . ' ' . $L['ori'] . '; margin: 0; }';
        $page_pad = in_array($L['preset'], ['2half', '1full_modern', 'modern_emerald_detailed', 'modern_emerald_minimal', '2ornate_filigree', '2modern_qr'], true)
            ? 'padding: ' . $my . 'mm ' . $mx . 'mm; width: fit-content; background: #fff;'
            : '';
        $dyn  = '.ac-page { grid-template-columns: repeat(' . (int) $L['cols'] . ', ' . $L['w'] . 'mm); gap: ' . (float) $L['gap'] . 'mm;' . $page_pad . ' }'
              . '.ac-cell { width: ' . $L['w'] . 'mm; height: ' . $L['h'] . 'mm; }'
              . '.admitcard2 { width: ' . $L['dw'] . 'px; height: ' . round($L['dh'], 2) . 'px; transform: scale(' . round($L['k'], 5) . '); }';
        $print_pad = '@media print { .ac-page { padding: ' . $my . 'mm ' . $mx . 'mm 0 ' . $mx . 'mm !important; } }';
        return str_replace(['<style>', '</style>'], ['<style>' . $page, $dyn . $print_pad . '</style>'], $css);
    }
}

if (!function_exists('ac_card_half')) {
    function ac_card_half(array $d): string
    {
        $S = ac_cfg($d);
        $H = ac_resolve_header($d, $S);
        $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';
        $inst = $H['inst'];

        $contact_parts = [];
        if (!empty($S['show_phone']) && $H['phone'] !== '') { $contact_parts[] = 'Mobile: ' . $H['phone']; }
        if (!empty($S['show_email']) && $H['email'] !== '') { $contact_parts[] = 'Email: ' . $H['email']; }
        if (!empty($S['show_website']) && $H['website'] !== '') { $contact_parts[] = $H['website']; }

        $inst_len = mb_strlen($inst);
        if ($inst_len <= 22)      { $inst_fs = '21px'; }
        elseif ($inst_len <= 32)  { $inst_fs = '18.5px'; }
        elseif ($inst_len <= 45)  { $inst_fs = '16.5px'; }
        elseif ($inst_len <= 56)  { $inst_fs = '14.5px'; }
        else                      { $inst_fs = '13px'; }

        $term = trim((string) ($d['term'] ?? ''));
        $part = trim((string) ($d['part'] ?? ''));
        $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));
        $exam_banner = trim($term . ($part !== '' ? ' (' . $part . ')' : '') . ($session !== '' ? ' - ' . $session : ''), ' -');
        $issue_date = trim((string) ($d['issue_date'] ?? '')) ?: date('d/m/Y');

        $show_head_logo = !empty($S['show_logo']);
        $show_head_name = !empty($S['show_institute_name']) && $inst !== '';
        $show_head_sub  = !empty($S['show_slogan']) && $H['slogan'] !== '';
        $show_head_addr = !empty($S['show_address']) && !empty($S['show_address_half']) && $H['address'] !== '';
        $show_header = $show_head_logo || $show_head_name || $show_head_sub || $show_head_addr || !empty($contact_parts);

        $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
        $is_admission = ($admit_type === 'admission');

        $qr_lines = ['[VERIFIED]'];
        if ($inst !== '') { $qr_lines[] = 'School: ' . $inst; }
        if ($exam_banner !== '') { $qr_lines[] = 'Exam: ' . $exam_banner; }
        $qr_lines[] = 'Type: ' . ($is_admission ? 'Admission' : 'General');
        if (trim((string) ($d['name'] ?? '')) !== '') { $qr_lines[] = 'Name: ' . trim((string) ($d['name'] ?? '')); }
        if (trim((string) ($d['student_id'] ?? '')) !== '') { $qr_lines[] = 'ID: ' . trim((string) ($d['student_id'] ?? '')); }
        if (trim((string) ($d['class'] ?? '')) !== '') { $qr_lines[] = 'Class: ' . trim((string) ($d['class'] ?? '')); }
        if (trim((string) ($d['roll'] ?? '')) !== '') { $qr_lines[] = 'Roll: ' . trim((string) ($d['roll'] ?? '')); }
        if (trim((string) ($d['shift'] ?? '')) !== '') { $qr_lines[] = 'Shift: ' . trim((string) ($d['shift'] ?? '')); }
        if (trim((string) ($d['section'] ?? '')) !== '') { $qr_lines[] = 'Section: ' . trim((string) ($d['section'] ?? '')); }
        if ($session !== '') { $qr_lines[] = 'Session: ' . $session; }
        $qr_payload = implode("\n", $qr_lines);
        $roll_lbl = $is_admission ? 'Admission Roll' : 'Roll No';

        $left_rows = [['Name', trim((string) ($d['name'] ?? '')) ?: '—']];
        if (!empty($S['show_student_id'])) { $left_rows[] = ['Student ID', trim((string) ($d['student_id'] ?? '')) ?: '—']; }
        if (!empty($S['show_roll']))       { $left_rows[] = [$roll_lbl,    trim((string) ($d['roll'] ?? '')) ?: '—']; }
        if (!empty($S['show_class']))      { $left_rows[] = ['Class',      trim((string) ($d['class'] ?? '')) ?: '—']; }
        if (!empty($S['show_group']))      { $left_rows[] = ['Group',      trim((string) ($d['group'] ?? '')) ?: 'None']; }
        if (!empty($S['show_section']))    { $left_rows[] = ['Section',    trim((string) ($d['section'] ?? '')) ?: '—']; }

        $mid_rows = [];
        if (!empty($S['show_branch']))  { $mid_rows[] = ['Branch',  trim((string) ($d['branch_name'] ?? '')) ?: ($inst ?: '—')]; }
        if (!empty($S['show_shift']))   { $mid_rows[] = ['Shift',   trim((string) ($d['shift'] ?? '')) ?: '—']; }
        if (!empty($S['show_session'])) { $mid_rows[] = ['Session', trim((string) ($d['session'] ?? '')) ?: (trim((string) ($d['year'] ?? '')) ?: '—')]; }

        $sigs = [];
        if (!empty($S['show_sig_principal'])) {
            $sigs[] = ['img' => $H['sig_p_img'], 'name' => $H['sig_p_name'], 'label' => $H['sig_p_label'] ?: 'Principal'];
        }
        if (!empty($S['show_sig_secondary'])) {
            $sigs[] = ['img' => $H['sig_s_img'], 'name' => $H['sig_s_name'], 'label' => $H['sig_s_label'] ?: 'Class Teacher'];
        }
        $nb_text = (!empty($S['show_nb_note'])) ? trim((string) ($S['nb_note_text'] ?? '')) : '';

        ob_start(); ?>
        <div class="ac-cell ac-cell-half"><div class="admit-half">
            <?php if ($show_header): ?>
            <div class="ah-head">
                <?php if ($show_head_logo): ?>
                <div class="ah-logo">
                    <?php if ($H['logo'] !== ''): ?><img src="<?php echo sc_e($H['logo']); ?>" alt="Logo">
                    <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="ah-inst">
                    <?php $slogan_above = (($S['slogan_position'] ?? 'below') === 'above'); ?>
                    <?php if ($show_head_sub && $slogan_above): ?><div class="ah-inst-sub ah-sub-top"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                    <?php if ($show_head_name): ?><div class="ah-inst-name" style="font-size:<?php echo $inst_fs; ?>;"><?php echo sc_e($inst); ?></div><?php endif; ?>
                    <?php if ($show_head_sub && !$slogan_above): ?><div class="ah-inst-sub"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                    <?php if ($show_head_addr): ?><div class="ah-inst-addr"><?php echo sc_e($H['address']); ?></div><?php endif; ?>
                    <?php if ($contact_parts): ?><div class="ah-inst-contact"><?php echo sc_e(implode('  |  ', $contact_parts)); ?></div><?php endif; ?>
                </div>
                <?php if ($show_head_logo): ?><div class="ah-head-spacer"></div><?php endif; ?>
            </div>
            <?php endif; ?>
            <div class="ah-title-row">
                <span class="ah-card-box"><?php echo sc_e($H['card_title']); ?></span>
                <?php if ($term !== ''): ?><div class="ah-term"><?php echo sc_e($term); ?></div><?php endif; ?>
                <?php if (!empty($S['show_issue_date'])): ?><div class="ah-issue"><strong>Issue Date:</strong> <?php echo sc_e($issue_date); ?></div><?php endif; ?>
            </div>
            <div class="ah-body">
                <div class="ah-info-wrap"<?php echo empty($mid_rows) ? ' style="grid-template-columns:1fr;"' : ''; ?>>
                    <table class="ah-kv">
                        <?php foreach ($left_rows as [$k, $v]): ?>
                        <tr>
                            <td class="ah-lbl"><?php echo sc_e($k); ?></td>
                            <td class="ah-col">:</td>
                            <td class="ah-val"><?php echo sc_e($v); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                    <?php if ($mid_rows): ?>
                    <table class="ah-kv">
                        <?php foreach ($mid_rows as [$k, $v]): ?>
                        <tr>
                            <td class="ah-lbl"><?php echo sc_e($k); ?></td>
                            <td class="ah-col">:</td>
                            <td class="ah-val"><?php echo sc_e($v); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                    <?php endif; ?>
                </div>
                <?php if (!empty($S['show_photo'])): ?>
                <div class="ah-photo">
                    <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>Photo<?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($sigs): ?>
            <div class="ah-sigs"<?php echo count($sigs) === 1 ? ' style="justify-content:flex-end;"' : ''; ?>>
                <?php foreach ($sigs as $sg): ?>
                <div class="ah-sig">
                    <div class="ah-sig-img">
                        <?php if ($sg['img'] !== ''): ?><img src="<?php echo sc_e($sg['img']); ?>" alt="Signature"><?php endif; ?>
                    </div>
                    <?php if ($sg['name'] !== ''): ?>
                        <div class="ah-sig-line">
                            <div class="ah-sig-name"><?php echo sc_e($sg['name']); ?></div>
                            <div class="ah-sig-role"><?php echo sc_e($sg['label']); ?></div>
                        </div>
                    <?php else: ?>
                        <div class="ah-sig-line"><?php echo sc_e($sg['label']); ?></div>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php
            $school_pow_half = (!isset($S['show_powered_by_classic']) || !empty($S['show_powered_by_classic'])) && (!isset($S['show_powered_by']) || !empty($S['show_powered_by']));
            $ah_pow_html = erp_render_powered_by_block(['surface' => 'admit_1full_classic', 'school_pref' => $school_pow_half, 'size' => 'half', 'align' => 'right']);
            ?>
            <?php if ($nb_text !== ''): ?><div class="ah-nb"<?php echo $ah_pow_html !== '' ? ' style="margin-bottom:4px;"' : ''; ?>><?php echo sc_e($nb_text); ?></div><?php endif; ?>
            <?php if ($ah_pow_html !== ''): ?><div style="padding:0 12px 5px;<?php echo (!$sigs && $nb_text === '') ? 'margin-top:auto;' : ''; ?>"><?php echo $ah_pow_html; ?></div><?php endif; ?>
        </div></div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('ac_card_full_modern')) {
    function ac_card_full_modern(array $d): string
    {
        $S = ac_cfg($d);
        $H = ac_resolve_header($d, $S);
        $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';
        $inst = $H['inst'];
        $term = trim((string) ($d['term'] ?? ''));
        $part = trim((string) ($d['part'] ?? ''));
        $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));

        $show_head_logo = !empty($S['show_logo']);
        $show_head_name = !empty($S['show_institute_name']) && $inst !== '';
        $show_head_slogan = !empty($S['show_slogan']) && $H['slogan'] !== '';
        $show_head_addr = !empty($S['show_address']) && $H['address'] !== '';
        $show_qr = !empty($S['show_qr']);
        $qr_id = trim((string) ($d['qr_id'] ?? '')) ?: 'acqr-m';
        $qr_val = trim((string) ($d['student_id'] ?? '')) ?: trim((string) ($d['roll'] ?? ''));

        $contact_spans = [];
        if (!empty($S['show_phone']) && $H['phone'] !== '') {
            $contact_spans[] = 'Phone <strong>' . sc_e($H['phone']) . '</strong>';
        }
        if (!empty($S['show_email']) && $H['email'] !== '') {
            $contact_spans[] = 'Email <strong>' . sc_e($H['email']) . '</strong>';
        }
        if (!empty($S['show_website']) && $H['website'] !== '') {
            $contact_spans[] = 'Website <strong>' . sc_e($H['website']) . '</strong>';
        }

        $exam_banner_parts = [];
        if ($term !== '') { $exam_banner_parts[] = $term; }
        if ($part !== '') { $exam_banner_parts[] = '(' . $part . ')'; }
        $exam_banner = implode(' ', $exam_banner_parts);
        if ($session !== '') {
            $exam_banner .= ($exam_banner !== '' ? ' - ' : '') . $session;
        }

        $ver_custom = trim((string) ($S['custom_version'] ?? ''));
        $version_val = $ver_custom !== '' ? $ver_custom : (trim((string) ($d['version'] ?? '')) ?: 'All');
        $cat_val = trim((string) ($S['custom_category'] ?? '')) ?: 'General';

        $meta_cells = [];
        if (!empty($S['show_class']))    { $meta_cells[] = ['Class',    trim((string) ($d['class'] ?? '')) ?: '—']; }
        if (!empty($S['show_version']))  { $meta_cells[] = ['Version',  $version_val]; }
        if (!empty($S['show_category'])) { $meta_cells[] = ['Category', $cat_val]; }
        if (!empty($S['show_session']))  { $meta_cells[] = ['Session',  $session ?: '—']; }
        if (!empty($S['show_shift']))    { $meta_cells[] = ['Shift',    trim((string) ($d['shift'] ?? '')) ?: '—']; }
        if (!empty($S['show_group']))    { $meta_cells[] = ['Group',    trim((string) ($d['group'] ?? '')) ?: '—']; }
        $meta_rows = array_chunk($meta_cells, 3);

        $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
        $is_admission = ($admit_type === 'admission');

        $qr_lines = ['[VERIFIED]'];
        if ($inst !== '') { $qr_lines[] = 'School: ' . $inst; }
        if ($exam_banner !== '') { $qr_lines[] = 'Exam: ' . $exam_banner; }
        $qr_lines[] = 'Type: ' . ($is_admission ? 'Admission' : 'General');
        if (trim((string) ($d['name'] ?? '')) !== '') { $qr_lines[] = 'Name: ' . trim((string) ($d['name'] ?? '')); }
        if (trim((string) ($d['student_id'] ?? '')) !== '') { $qr_lines[] = 'ID: ' . trim((string) ($d['student_id'] ?? '')); }
        if (trim((string) ($d['class'] ?? '')) !== '') { $qr_lines[] = 'Class: ' . trim((string) ($d['class'] ?? '')); }
        if (trim((string) ($d['roll'] ?? '')) !== '') { $qr_lines[] = 'Roll: ' . trim((string) ($d['roll'] ?? '')); }
        if (trim((string) ($d['shift'] ?? '')) !== '') { $qr_lines[] = 'Shift: ' . trim((string) ($d['shift'] ?? '')); }
        if (trim((string) ($d['section'] ?? '')) !== '') { $qr_lines[] = 'Section: ' . trim((string) ($d['section'] ?? '')); }
        if ($session !== '') { $qr_lines[] = 'Session: ' . $session; }
        $qr_payload = implode("\n", $qr_lines);

        $dob_fmt = ac_fmt_date($d['dob'] ?? '', '—', 'F j, Y');
        $age_str = ac_calc_age($d['dob'] ?? '');
        $breg_val = trim((string) ($d['birth_reg_no'] ?? '')) ?: '—';
        $gender_val = trim((string) ($d['gender'] ?? '')) ?: '—';
        $mob_val = ac_format_phone($d['student_mobile'] ?? '') ?: '—';
        $addr_en_only = !isset($S['address_english_only']) || !empty($S['address_english_only']);
        $pres_raw = trim((string) ($d['present_address'] ?? ''));
        $perm_raw = trim((string) ($d['permanent_address'] ?? ''));
        if ($addr_en_only) {
            if ($pres_raw !== '') { $pres_raw = ac_address_to_english($pres_raw); }
            if ($perm_raw !== '') { $perm_raw = ac_address_to_english($perm_raw); }
        }
        $pres_addr = $pres_raw !== '' ? $pres_raw : '—';
        $perm_addr = $perm_raw !== '' ? $perm_raw : '—';

        $adm_exam_date = trim((string) ($d['admission_exam_date'] ?? ''));
        $adm_venue = trim((string) ($d['admission_venue'] ?? ''));
        $adm_result_date = trim((string) ($d['admission_result_date'] ?? ''));

        $routine_rows_to_show = (!$is_admission && !empty($S['show_routine']) && is_array($d['routine_rows'] ?? null))
            ? $d['routine_rows']
            : [];

        $instr = is_array($d['instructions'] ?? null) ? $d['instructions'] : ac_default_instructions($admit_type);
        $note_text = trim((string) ($instr['note_text'] ?? ''));
        $heading_text = trim((string) ($instr['heading'] ?? ''));
        $rules_raw = trim((string) ($instr['rules_text'] ?? ''));
        $carry_text = trim((string) ($instr['carry_text'] ?? ''));
        $barred_text = trim((string) ($instr['barred_text'] ?? ''));
        $rules_lines = $rules_raw !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rules_raw) ?: []), static fn($l) => $l !== ''))
            : [];
        $has_prefix = false;
        foreach ($rules_lines as $rl) {
            if (preg_match('/^(?:[\d০-৯]+[\.\)\-:]|[•\-\*])\s*/u', $rl)) {
                $has_prefix = true;
                break;
            }
        }

        $sig_principal_lbl = $H['sig_p_label'] ?: 'Principal';
        $print_date = date('d-m-Y');

        $am_dense_cls = count($routine_rows_to_show) > 8 ? ' am-dense' : '';
        ob_start(); ?>
        <div class="ac-cell ac-cell-full"><div class="admit-modern<?php echo $am_dense_cls; ?>">
            <div class="am-head">
                <?php if ($show_head_logo): ?>
                <div class="am-logo">
                    <?php if ($H['logo'] !== ''): ?><img src="<?php echo sc_e($H['logo']); ?>" alt="Logo">
                    <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="am-inst">
                    <?php $slogan_above = (($S['slogan_position'] ?? 'below') === 'above'); ?>
                    <?php if ($show_head_slogan && $slogan_above): ?><div class="am-inst-slogan am-slogan-top"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                    <?php if ($show_head_name): ?><div class="am-inst-name"><?php echo sc_e($inst); ?></div><?php endif; ?>
                    <?php if ($show_head_slogan && !$slogan_above): ?><div class="am-inst-slogan"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                    <?php if ($show_head_addr): ?><div class="am-inst-addr"><?php echo sc_e($H['address']); ?></div><?php endif; ?>
                    <?php if ($contact_spans): ?><div class="am-inst-contact"><?php echo implode(', ', $contact_spans); ?></div><?php endif; ?>
                </div>
                <?php if ($show_qr && $qr_val !== ''): ?>
                <div class="am-qr-box">
                    <div class="ad-qr" id="<?php echo sc_e($qr_id); ?>" data-qr="<?php echo sc_e($qr_payload); ?>"></div>
                    <div class="am-qr-cap">[VERIFIED] Scan to verify</div>
                </div>
                <?php endif; ?>
            </div>

            <div class="am-title"><?php echo sc_e($H['card_title']); ?></div>

            <div class="am-exam-box">
                <?php if ($exam_banner !== ''): ?><div class="am-exam-banner"><?php echo sc_e($exam_banner); ?></div><?php endif; ?>
                <table class="am-meta-grid">
                    <?php if (!empty($S['show_roll']) || !empty($S['show_student_id'])): ?>
                    <tr>
                        <?php if (!empty($S['show_roll'])): ?>
                            <td class="am-mk"><?php echo $is_admission ? 'Admission Roll' : 'Roll'; ?></td>
                            <td class="am-mv"><strong><?php echo sc_e(trim((string) ($d['roll'] ?? '')) ?: '—'); ?></strong></td>
                        <?php endif; ?>
                        <?php if (!empty($S['show_student_id'])): ?>
                            <td class="am-mk">Student ID</td>
                            <td class="am-mv"<?php echo empty($S['show_roll']) ? ' colspan="5"' : ' colspan="3"'; ?>><?php echo sc_e(trim((string) ($d['student_id'] ?? '')) ?: '—'); ?></td>
                        <?php elseif (!empty($S['show_roll'])): ?>
                            <td colspan="4"></td>
                        <?php endif; ?>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($meta_rows as $mr): ?>
                    <tr>
                        <?php foreach ($mr as [$mk, $mv]): ?>
                            <td class="am-mk"><?php echo sc_e($mk); ?></td>
                            <td class="am-mv"><?php echo sc_e($mv); ?></td>
                        <?php endforeach; ?>
                        <?php for ($pad = count($mr); $pad < 3; $pad++): ?>
                            <td class="am-mk"></td><td class="am-mv"></td>
                        <?php endfor; ?>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <?php
            $stu_cols = ((int) ($S['student_info_cols'] ?? 1) === 2) ? 2 : 1;
            $col_map = is_array($S['student_info_col_map'] ?? null) ? $S['student_info_col_map'] : [];
            $cand_items = [
                'name'              => ['Name',              trim((string) ($d['name'] ?? '')) ?: '—',        true,  1],
                'father_name'       => ["Father's Name",     trim((string) ($d['father_name'] ?? '')) ?: '—', false, 1],
                'mother_name'       => ["Mother's Name",     trim((string) ($d['mother_name'] ?? '')) ?: '—', false, 1],
                'dob'               => ['Date of Birth',     $dob_fmt,                                        false, 1],
                'age'               => ['Age',               $age_str,                                        false, 2],
                'birth_reg'         => ['Birth Reg. No.',    $breg_val,                                       false, 1],
                'gender'            => ['Gender',            $gender_val,                                     false, 2],
                'mobile'            => ['Mobile',            $mob_val,                                        false, 1],
                'present_address'   => ['Present Address',   $pres_addr,                                      false, 1],
                'permanent_address' => ['Permanent Address', $perm_addr,                                      false, 2],
            ];
            $toggle_map = [
                'father_name'       => 'show_father_name',
                'mother_name'       => 'show_mother_name',
                'dob'               => 'show_dob',
                'age'               => 'show_age',
                'birth_reg'         => 'show_birth_reg',
                'gender'            => 'show_gender',
                'mobile'            => 'show_student_mobile',
                'present_address'   => 'show_student_address',
                'permanent_address' => 'show_permanent_address',
            ];
            $col1_rows = [];
            $col2_rows = [];
            foreach ($cand_items as $fk => [$flbl, $fval, $fbold, $fdef_col]) {
                if (isset($toggle_map[$fk]) && empty($S[$toggle_map[$fk]])) {
                    continue;
                }
                $assigned_col = ($stu_cols === 2) ? (((int) ($col_map[$fk] ?? $fdef_col) === 2) ? 2 : 1) : 1;
                if ($assigned_col === 2) {
                    $col2_rows[] = [$flbl, $fval, $fbold];
                } else {
                    $col1_rows[] = [$flbl, $fval, $fbold];
                }
            }
            ?>
            <div class="am-cand-wrap">
                <?php if ($stu_cols === 2 && $col1_rows && $col2_rows): ?>
                <div class="am-cand-grid2">
                    <table class="am-cand-tbl">
                        <?php foreach ($col1_rows as [$rlbl, $rval, $rbold]): ?>
                        <tr>
                            <td class="am-ck"><?php echo sc_e($rlbl); ?></td>
                            <td><?php echo $rbold ? '<strong>' . sc_e($rval) . '</strong>' : sc_e($rval); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                    <table class="am-cand-tbl">
                        <?php foreach ($col2_rows as [$rlbl, $rval, $rbold]): ?>
                        <tr>
                            <td class="am-ck"><?php echo sc_e($rlbl); ?></td>
                            <td><?php echo $rbold ? '<strong>' . sc_e($rval) . '</strong>' : sc_e($rval); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
                <?php else: ?>
                <table class="am-cand-tbl">
                    <?php foreach (array_merge($col1_rows, $col2_rows) as [$rlbl, $rval, $rbold]): ?>
                    <tr>
                        <td class="am-ck"><?php echo sc_e($rlbl); ?></td>
                        <td><?php echo $rbold ? '<strong>' . sc_e($rval) . '</strong>' : sc_e($rval); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <?php endif; ?>
                <?php if (!empty($S['show_photo'])): ?>
                <div class="am-photo">
                    <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>Photo<?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($is_admission && ($adm_exam_date !== '' || $adm_venue !== '' || $adm_result_date !== '')): ?>
            <div class="am-routine-box">
                <div class="am-routine-title">Admission Exam Schedule</div>
                <div class="am-sched-row">
                    <?php if ($adm_exam_date !== ''): ?><div>Exam Date &amp; Time: <strong><?php echo sc_e($adm_exam_date); ?></strong></div><?php endif; ?>
                    <?php if ($adm_venue !== ''): ?><div>Venue / Centre: <strong><?php echo sc_e($adm_venue); ?></strong></div><?php endif; ?>
                    <?php if ($adm_result_date !== ''): ?><div>Result Date: <strong><?php echo sc_e($adm_result_date); ?></strong></div><?php endif; ?>
                </div>
            </div>
            <?php elseif (!$is_admission && !empty($S['show_routine'])): ?>
            <div class="am-routine-box">
                <div class="am-routine-title">Exam Routine</div>
                <?php if ($routine_rows_to_show): ?>
                    <?php
                    $r_cols = ((int) ($S['routine_cols'] ?? 2) === 1) ? 1 : 2;
                    if ($r_cols === 2 && count($routine_rows_to_show) > 1):
                        $half_n = (int) ceil(count($routine_rows_to_show) / 2);
                        $r_chunks = [
                            array_slice($routine_rows_to_show, 0, $half_n),
                            array_slice($routine_rows_to_show, $half_n),
                        ];
                    ?>
                    <div class="am-routine-grid2">
                        <?php foreach ($r_chunks as $rc): ?>
                        <table class="am-routine-tbl">
                            <thead>
                                <tr>
                                    <th style="width:28%;">Date</th>
                                    <th style="width:26%;">Time</th>
                                    <th>Subject</th>
                                    <th class="am-rc" style="width:13%;">Marks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($rc as $rr): ?>
                                <tr>
                                    <td><?php echo sc_e($rr['date'] ?? '—'); ?></td>
                                    <td><?php echo sc_e($rr['time'] ?? '—'); ?></td>
                                    <td><?php echo sc_e($rr['subject'] ?? '—'); ?></td>
                                    <td class="am-rc"><?php echo sc_e(($rr['full_marks'] ?? '') !== '' ? $rr['full_marks'] : '—'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endforeach; ?>
                    </div>
                    <?php else: ?>
                    <table class="am-routine-tbl">
                        <thead>
                            <tr>
                                <th style="width:22%;">Date</th>
                                <th style="width:22%;">Time</th>
                                <th>Subject</th>
                                <th class="am-rc" style="width:13%;">Full Marks</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($routine_rows_to_show as $rr): ?>
                            <tr>
                                <td><?php echo sc_e($rr['date'] ?? '—'); ?></td>
                                <td><?php echo sc_e($rr['time'] ?? '—'); ?></td>
                                <td><?php echo sc_e($rr['subject'] ?? '—'); ?></td>
                                <td class="am-rc"><?php echo sc_e(($rr['full_marks'] ?? '') !== '' ? $rr['full_marks'] : '—'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                <?php else: ?>
                <div class="am-routine-empty"></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($S['show_instructions'])): ?>
            <div class="am-rules">
                <div class="am-rules-head"><?php echo sc_e($heading_text !== '' ? $heading_text : 'নির্দেশিকা:'); ?></div>
                <?php if ($note_text !== ''): ?><div class="am-rules-note"><?php echo nl2br(sc_e($note_text)); ?></div><?php endif; ?>
                <?php if ($rules_lines): ?>
                    <?php if ($has_prefix): ?>
                        <?php foreach ($rules_lines as $rl): ?><div class="am-rule-item"><?php echo sc_e($rl); ?></div><?php endforeach; ?>
                    <?php else: ?>
                        <ol class="am-rules-ol"><?php foreach ($rules_lines as $rl): ?><li><?php echo sc_e($rl); ?></li><?php endforeach; ?></ol>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($carry_text !== ''): ?><div class="am-rules-strip"><strong>সঙ্গে আনতে হবে:</strong> <?php echo sc_e($carry_text); ?></div><?php endif; ?>
                <?php if ($barred_text !== ''): ?><div class="am-rules-strip"><strong>নিষিদ্ধ সামগ্রী:</strong> <?php echo sc_e($barred_text); ?></div><?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($S['show_sig_principal'])): ?>
            <div class="am-sig-row">
                <div class="am-sig-box">
                    <div class="am-sig-img">
                        <?php if ($H['sig_p_img'] !== ''): ?><img src="<?php echo sc_e($H['sig_p_img']); ?>" alt="Principal Signature"><?php endif; ?>
                    </div>
                    <?php if ($H['sig_p_name'] !== ''): ?>
                        <div class="am-sig-line">
                            <div class="am-sig-name"><?php echo sc_e($H['sig_p_name']); ?></div>
                            <div class="am-sig-role"><?php echo sc_e($sig_principal_lbl); ?></div>
                        </div>
                    <?php else: ?>
                        <div class="am-sig-line"><?php echo sc_e($sig_principal_lbl); ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div class="am-foot">
                <div class="am-foot-left">
                    <div>Printing Date: <strong><?php echo sc_e($print_date); ?></strong></div>
                    <?php if ($inst !== ''): ?><div style="font-style:italic;">This admit card is the official property of <?php echo sc_e($inst); ?></div><?php endif; ?>
                </div>
                <?php
                $school_pow_mod = (!isset($S['show_powered_by_modern']) || !empty($S['show_powered_by_modern'])) && (!isset($S['show_powered_by']) || !empty($S['show_powered_by']));
                $am_pow_html = erp_render_powered_by_block(['surface' => 'admit_1full_modern', 'school_pref' => $school_pow_mod, 'size' => 'full', 'align' => 'right']);
                if ($am_pow_html !== ''):
                ?>
                <div style="flex:0 0 auto;"><?php echo $am_pow_html; ?></div>
                <?php endif; ?>
            </div>
        </div></div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('ac_card_full')) {
    function ac_card_full(array $d): string
    {
        $S = ac_cfg($d);
        $req_preset = ac_normalize_layout_key((string) ($d['layout']['preset'] ?? ''), (string) ($S['full_template'] ?? 'classic'));
        if (($d['layout']['preset'] ?? '') === '1full' && $req_preset === '1full_modern') {
            return ac_card_full_modern($d);
        }
        $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
        $is_admission = ($admit_type === 'admission');

        $H = ac_resolve_header($d, $S);
        $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';
        $inst = $H['inst'];
        $term = trim((string) ($d['term'] ?? ''));
        $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));
        $exam_banner = trim($term . ($session !== '' ? ' - ' . $session : ''), ' -');

        $qr_lines = ['[VERIFIED]'];
        if ($inst !== '') { $qr_lines[] = 'School: ' . $inst; }
        if ($exam_banner !== '') { $qr_lines[] = 'Exam: ' . $exam_banner; }
        $qr_lines[] = 'Type: ' . ($is_admission ? 'Admission' : 'General');
        if (trim((string) ($d['name'] ?? '')) !== '') { $qr_lines[] = 'Name: ' . trim((string) ($d['name'] ?? '')); }
        if (trim((string) ($d['student_id'] ?? '')) !== '') { $qr_lines[] = 'ID: ' . trim((string) ($d['student_id'] ?? '')); }
        if (trim((string) ($d['class'] ?? '')) !== '') { $qr_lines[] = 'Class: ' . trim((string) ($d['class'] ?? '')); }
        if (trim((string) ($d['roll'] ?? '')) !== '') { $qr_lines[] = 'Roll: ' . trim((string) ($d['roll'] ?? '')); }
        if (trim((string) ($d['shift'] ?? '')) !== '') { $qr_lines[] = 'Shift: ' . trim((string) ($d['shift'] ?? '')); }
        if (trim((string) ($d['section'] ?? '')) !== '') { $qr_lines[] = 'Section: ' . trim((string) ($d['section'] ?? '')); }
        if ($session !== '') { $qr_lines[] = 'Session: ' . $session; }
        $qr_payload = implode("\n", $qr_lines);

        $subtitle_parts = array_filter([
            !empty($S['show_address']) ? $H['address'] : '',
            (!empty($S['show_phone']) && $H['phone'] !== '') ? 'Mobile: ' . $H['phone'] : '',
            (!empty($S['show_email']) && $H['email'] !== '') ? 'Email: ' . $H['email'] : '',
            !empty($S['show_website']) ? $H['website'] : '',
        ], static fn($v) => $v !== '');

        $eiin = $H['eiin'] !== '' ? $H['eiin'] : (trim((string) ($d['branch_short'] ?? '')) ?: '—');
        $centre_name = trim((string) ($d['branch_name'] ?? '')) ?: ($inst ?: '—');
        $addr_en_only = !isset($S['address_english_only']) || !empty($S['address_english_only']);
        $centre_addr_raw = trim((string) ($d['branch_address'] ?? ''));
        $centre_addr = $centre_addr_raw !== ''
            ? ($addr_en_only ? ac_address_to_english($centre_addr_raw) : $centre_addr_raw)
            : $H['address'];
        $cand_addr_raw = trim((string) ($d['present_address'] ?? '')) ?: trim((string) ($d['permanent_address'] ?? ''));
        if ($addr_en_only && $cand_addr_raw !== '') {
            $cand_addr_raw = ac_address_to_english($cand_addr_raw);
        }
        $cand_addr = $cand_addr_raw !== '' ? $cand_addr_raw : '—';
        $dob_fmt = ac_fmt_date($d['dob'] ?? '', '—');
        $exam_date = trim((string) ($d['exam_date'] ?? '')) ?: (trim((string) ($d['issue_date'] ?? '')) ?: date('d/m/Y'));
        $exam_time = trim((string) ($d['exam_time'] ?? '')) ?: (trim((string) ($d['shift'] ?? '')) ?: '—');
        $sig_principal_lbl = $H['sig_p_label'] ?: 'Head of Institute';
        $print_date = date('d-m-Y');

        $show_head_logo = !empty($S['show_logo']);
        $show_head_name = !empty($S['show_institute_name']) && $inst !== '';
        $show_head_slogan = !empty($S['show_slogan']) && $H['slogan'] !== '';
        $show_right_col = !empty($S['show_roll']) || !empty($S['show_photo']) || !empty($S['show_sig_candidate']);

        $band1 = [];
        if (!empty($S['show_student_id'])) { $band1[] = ['Student ID / Reg. No.', trim((string) ($d['student_id'] ?? '')) ?: '—', true]; }
        if (!empty($S['show_dob']))        { $band1[] = ['Date of Birth', $dob_fmt, false]; }

        $band2 = [];
        if (!empty($S['show_gender']))      { $band2[] = ['Gender', trim((string) ($d['gender'] ?? '')) ?: '—', false]; }
        if (!empty($S['show_religion']))    { $band2[] = ['Religion', trim((string) ($d['religion'] ?? '')) ?: '—', false]; }
        if (!empty($S['show_blood_group'])) { $band2[] = ['Blood Group', trim((string) ($d['blood_group'] ?? '')) ?: '—', false]; }

        $band3 = [];
        if (!empty($S['show_class'])) { $band3[] = ['Class', trim((string) ($d['class'] ?? '')) ?: '—', false]; }
        if (!empty($S['show_group'])) { $band3[] = ['Group', trim((string) ($d['group'] ?? '')) ?: 'N/A', false]; }

        $band4 = [];
        if (!empty($S['show_shift']))   { $band4[] = ['Shift', trim((string) ($d['shift'] ?? '')) ?: '—', false]; }
        if (!empty($S['show_section'])) { $band4[] = ['Section', trim((string) ($d['section'] ?? '')) ?: '—', false]; }

        $band5 = [];
        if (!empty($S['show_session']))       { $band5[] = ['Session', $session ?: '—', false]; }
        if (!empty($S['show_exam_schedule'])) { $band5[] = ['Exam Part', trim((string) ($d['part'] ?? '')) ?: ($is_admission ? 'Admission Test' : 'Regular'), false]; }

        $band6 = [];
        if (!empty($S['show_exam_schedule'])) {
            $band6[] = ['Exam Date', $exam_date, false];
            $band6[] = ['Term', $term ?: '—', false];
            $band6[] = ['Timings', $exam_time, false];
        }

        $render_band = static function (array $cells): string {
            if (!$cells) { return ''; }
            $cols = count($cells);
            $out = '<div class="af-mgrid2" style="grid-template-columns:repeat(' . $cols . ',minmax(0,1fr));">';
            foreach ($cells as [$lbl, $val, $lg]) {
                $out .= '<div class="af-mcell"><div class="af-mlbl">' . sc_e($lbl) . '</div>'
                      . '<div class="af-mval' . ($lg ? ' af-mval-lg' : '') . '">' . sc_e($val) . '</div></div>';
            }
            return $out . '</div>';
        };

        $instr = is_array($d['instructions'] ?? null) ? $d['instructions'] : ac_default_instructions($admit_type);
        $note_text = trim((string) ($instr['note_text'] ?? ''));
        $heading_text = trim((string) ($instr['heading'] ?? ''));
        $rules_raw = trim((string) ($instr['rules_text'] ?? ''));
        $carry_text = trim((string) ($instr['carry_text'] ?? ''));
        $barred_text = trim((string) ($instr['barred_text'] ?? ''));

        $rules_lines = $rules_raw !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', $rules_raw) ?: []), static fn($l) => $l !== ''))
            : [];
        $has_prefix = false;
        foreach ($rules_lines as $rl) {
            if (preg_match('/^(?:[\d০-৯]+[\.\)\-:]|[•\-\*])\s*/u', $rl)) {
                $has_prefix = true;
                break;
            }
        }

        ob_start(); ?>
        <div class="ac-cell ac-cell-full"><div class="admit-full">
            <div class="af-head">
                <?php if ($show_head_logo): ?>
                <div class="af-logo">
                    <?php if ($H['logo'] !== ''): ?><img src="<?php echo sc_e($H['logo']); ?>" alt="Logo">
                    <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="af-head-text">
                    <?php $slogan_above = (($S['slogan_position'] ?? 'below') === 'above'); ?>
                    <?php if ($show_head_slogan && $slogan_above): ?><div class="af-slogan af-slogan-top"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                    <?php if ($show_head_name): ?><div class="af-inst"><?php echo sc_e($inst); ?></div><?php endif; ?>
                    <?php if ($show_head_slogan && !$slogan_above): ?><div class="af-slogan"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                    <div class="af-title"><?php echo sc_e(mb_strtoupper($H['card_title'])); ?><?php echo $term !== '' ? ' — ' . sc_e($term) : ''; ?><?php echo (!empty($S['show_session']) && $session !== '') ? ' (' . sc_e($session) . ')' : ''; ?></div>
                    <?php if ($subtitle_parts): ?><div class="af-sub"><?php echo sc_e(implode(' | ', $subtitle_parts)); ?></div><?php endif; ?>
                </div>
                <?php if ($show_head_logo): ?><div class="af-head-spacer"></div><?php endif; ?>
            </div>

            <div class="af-upper"<?php echo !$show_right_col ? ' style="grid-template-columns:52% 48%;"' : ''; ?>>
                <div class="af-col-left">
                    <?php if (!empty($S['show_eiin'])): ?>
                    <div class="af-lrow">
                        <div class="af-lk">EIIN / Code :</div>
                        <div class="af-lv"><?php echo sc_e($eiin); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($S['show_branch'])): ?>
                    <div class="af-lrow af-grow">
                        <div class="af-lk">Centre / Institute :</div>
                        <div class="af-lv"><?php echo sc_e($centre_name); ?><?php if (!empty($S['show_address']) && $centre_addr !== ''): ?><br><span class="af-lv-reg"><?php echo nl2br(sc_e($centre_addr)); ?></span><?php endif; ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($S['show_student_address'])): ?>
                    <div class="af-lrow af-grow">
                        <div class="af-lk">Candidate's Address :</div>
                        <div class="af-lv af-lv-reg"><?php echo nl2br(sc_e($cand_addr)); ?></div>
                    </div>
                    <?php endif; ?>
                    <div class="af-lrow">
                        <div class="af-lk">Candidate's Name :</div>
                        <div class="af-lv" style="text-transform:uppercase;"><?php echo sc_e(trim((string) ($d['name'] ?? '')) ?: '—'); ?></div>
                    </div>
                    <?php if (!empty($S['show_father_name'])): ?>
                    <div class="af-lrow">
                        <div class="af-lk">Father's Name :</div>
                        <div class="af-lv" style="text-transform:uppercase;"><?php echo sc_e(trim((string) ($d['father_name'] ?? '')) ?: '—'); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($S['show_mother_name'])): ?>
                    <div class="af-lrow">
                        <div class="af-lk">Mother's Name :</div>
                        <div class="af-lv" style="text-transform:uppercase;"><?php echo sc_e(trim((string) ($d['mother_name'] ?? '')) ?: '—'); ?></div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="af-col-mid"<?php echo !$show_right_col ? ' style="border-right:0;"' : ''; ?>>
                    <?php echo $render_band($band1); ?>
                    <?php echo $render_band($band2); ?>
                    <?php echo $render_band($band3); ?>
                    <?php echo $render_band($band4); ?>
                    <?php if ($band5 || $band6): ?>
                        <div class="af-mband-title">Academic &amp; Examination Details</div>
                        <?php echo $render_band($band5); ?>
                        <?php echo $render_band($band6); ?>
                    <?php endif; ?>
                    <?php if (!empty($S['show_sig_principal'])): ?>
                    <div class="af-msig">
                        <?php if ($H['sig_p_img'] !== ''): ?><img src="<?php echo sc_e($H['sig_p_img']); ?>" alt="Authority Signature"><?php else: ?><div style="height:28px;"></div><?php endif; ?>
                        <div class="af-msig-rule">
                            <?php if ($H['sig_p_name'] !== ''): ?><div class="af-msig-name"><?php echo sc_e($H['sig_p_name']); ?></div><?php endif; ?>
                            <div class="af-msig-lbl"><?php echo sc_e($sig_principal_lbl); ?></div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($show_right_col): ?>
                <div class="af-col-right">
                    <?php if (!empty($S['show_roll'])): ?>
                    <div class="af-roll-box">
                        <div class="af-roll-lbl"><?php echo $is_admission ? 'Admission Roll No.' : 'Roll No.'; ?></div>
                        <div class="af-roll-val"><?php echo sc_e(trim((string) ($d['roll'] ?? '')) ?: '—'); ?></div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($S['show_photo'])): ?>
                    <div class="af-photo-wrap">
                        <div class="af-photo">
                            <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                            <?php else: ?>Photo<?php endif; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if (!empty($S['show_sig_candidate'])): ?>
                    <div class="af-cand-sig">
                        <div class="af-cand-sig-lbl"><?php echo sc_e(trim((string) ($S['sig_candidate_label'] ?? '')) ?: 'Signature of the Candidate'); ?></div>
                    </div>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($S['show_instructions'])): ?>
            <div class="af-rules-sec">
                <?php if ($note_text !== ''): ?>
                    <div class="af-note"><strong>বিশেষ দ্রষ্টব্য (NOTE):</strong> <?php echo nl2br(sc_e($note_text)); ?></div>
                <?php endif; ?>
                <?php if ($heading_text !== ''): ?>
                    <div class="af-rules-title"><?php echo sc_e($heading_text); ?></div>
                <?php endif; ?>
                <?php if ($rules_lines): ?>
                    <?php if ($has_prefix): ?>
                        <div class="af-rules-list">
                            <?php foreach ($rules_lines as $rl): ?>
                                <div class="af-rule-item"><?php echo sc_e($rl); ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <ol class="af-rules-ol">
                            <?php foreach ($rules_lines as $rl): ?>
                                <li><?php echo sc_e($rl); ?></li>
                            <?php endforeach; ?>
                        </ol>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($carry_text !== ''): ?>
                    <div class="af-strip"><strong class="af-strip-lbl">সঙ্গে আনতে হবে (MUST CARRY):</strong> <?php echo sc_e($carry_text); ?></div>
                <?php endif; ?>
                <?php if ($barred_text !== ''): ?>
                    <div class="af-strip"><strong class="af-strip-lbl">নিষিদ্ধ সামগ্রী (BARRED ITEMS):</strong> <?php echo sc_e($barred_text); ?></div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="af-foot">
                <div class="af-foot-left">
                    <div>Printing Date: <strong><?php echo sc_e($print_date); ?></strong></div>
                    <?php if ($inst !== ''): ?><div style="font-style:italic;">This admit card is the official property of <?php echo sc_e($inst); ?></div><?php endif; ?>
                </div>
                <?php
                $school_pow_cls = (!isset($S['show_powered_by_classic']) || !empty($S['show_powered_by_classic'])) && (!isset($S['show_powered_by']) || !empty($S['show_powered_by']));
                $af_pow_html = erp_render_powered_by_block(['surface' => 'admit_1full_classic', 'school_pref' => $school_pow_cls, 'size' => 'full', 'align' => 'right']);
                if ($af_pow_html !== ''):
                ?>
                <div style="flex:0 0 auto;"><?php echo $af_pow_html; ?></div>
                <?php endif; ?>
            </div>
        </div></div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('ac_card_ornate_filigree')) {
    function ac_card_ornate_filigree(array $d): string
    {
        $S = ac_cfg($d);
        $H = ac_resolve_header($d, $S);
        $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
        $is_admission = ($admit_type === 'admission');
        $inst = $H['inst'];
        $logo = !empty($S['show_logo']) ? $H['logo'] : '';
        $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';
        $term = trim((string) ($d['term'] ?? ''));
        $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));
        $year_lbl = trim((string) ($d['year'] ?? '')) ?: $session;
        $exam_lbl = trim($term . ($year_lbl !== '' ? ' - ' . $year_lbl : ''), ' -');

        $username = trim((string) ($d['username'] ?? '')) ?: (trim((string) ($d['student_id'] ?? '')) ?: '—');
        $ver_custom = trim((string) ($S['custom_version'] ?? ''));
        $medium_ver = $ver_custom !== '' ? $ver_custom : (trim((string) ($d['version'] ?? '')) ?: '—');
        $roll_lbl = $is_admission ? 'Adm. Roll' : 'Roll No';

        $show_qr = !empty($S['show_qr']);
        $qr_id = trim((string) ($d['qr_id'] ?? '')) ?: 'acqr-o';
        $qr_payload = implode("\n", array_filter([
            '[VERIFIED]',
            $inst !== '' ? 'School: ' . $inst : '',
            $exam_lbl !== '' ? 'Exam: ' . $exam_lbl : '',
            'Name: ' . trim((string) ($d['name'] ?? '')),
            'ID: ' . trim((string) ($d['student_id'] ?? '')),
            'Class: ' . trim((string) ($d['class'] ?? '')),
            'Roll: ' . trim((string) ($d['roll'] ?? '')),
        ], static fn($v) => $v !== ''));

        // Build 3-column Subject Code & Name list
        $subjects = is_array($d['subject_list'] ?? null) ? $d['subject_list'] : [];
        if (!$subjects && is_array($d['routine_rows'] ?? null)) {
            $seen = [];
            foreach ($d['routine_rows'] as $rr) {
                $sn = trim((string) ($rr['subject'] ?? ''));
                if ($sn !== '' && !isset($seen[$sn])) {
                    $seen[$sn] = true;
                    $subjects[] = ['code' => trim((string) ($rr['subject_code'] ?? '')), 'name' => $sn];
                }
            }
        }

        $sig_sec_lbl = $H['sig_s_label'] ?: "Class Teacher's Signature";
        $sig_pri_lbl = $H['sig_p_label'] ?: "Headmaster's / Principal Signature";
        $school_pow = (!isset($S['show_powered_by_classic']) || !empty($S['show_powered_by_classic'])) && (!isset($S['show_powered_by']) || !empty($S['show_powered_by']));

        $ao_dense_cls = count($subjects) > 9 ? ' ao-dense' : '';
        ob_start(); ?>
        <div class="ac-cell ac-cell-2up"><div class="admit-ornate<?php echo $ao_dense_cls; ?>">
            <?php echo dt_ornate_corners_svg('#a16207', '#1e293b'); ?>
            <?php echo dt_watermark_html($logo !== '' ? $logo : null, $inst, 0.05); ?>
            <div class="ao-inner">
                <div class="ao-head">
                    <?php if (!empty($S['show_logo'])): ?>
                    <div class="ao-crest">
                        <?php if ($logo !== ''): ?><img src="<?php echo sc_e($logo); ?>" alt="Crest">
                        <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <div class="ao-inst">
                        <?php $slogan_above = (($S['slogan_position'] ?? 'below') === 'above'); ?>
                        <?php if (!empty($S['show_slogan']) && $H['slogan'] !== '' && $slogan_above): ?><div class="ao-inst-slogan"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                        <?php if (!empty($S['show_institute_name']) && $inst !== ''): ?><div class="ao-inst-name"><?php echo sc_e($inst); ?></div><?php endif; ?>
                        <?php if (!empty($S['show_slogan']) && $H['slogan'] !== '' && !$slogan_above): ?><div class="ao-inst-slogan"><?php echo sc_e($H['slogan']); ?></div><?php endif; ?>
                        <?php if (!empty($S['show_address']) && $H['address'] !== ''): ?><div class="ao-inst-addr"><?php echo sc_e($H['address']); ?></div><?php endif; ?>
                    </div>
                    <?php if ($show_qr && trim((string) ($d['student_id'] ?? '')) !== ''): ?>
                    <div class="ao-qr-corner">
                        <div class="ad-qr" id="<?php echo sc_e($qr_id); ?>" data-qr="<?php echo sc_e($qr_payload); ?>"></div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="ao-pill-bar">
                    <?php echo dt_ribbon_badge($H['card_title'], 'linear-gradient(135deg, #0d9488, #0f766e)'); ?>
                    <?php if ($exam_lbl !== ''): ?>
                        <div class="ao-exam-lbl">Exam : <?php echo sc_e($exam_lbl); ?></div>
                    <?php endif; ?>
                </div>

                <div class="ao-main">
                    <div class="ao-left">
                        <table class="ao-kv">
                            <tr><td class="ao-k">Name</td><td class="ao-c">:</td><td class="ao-v"><strong><?php echo sc_e(trim((string) ($d['name'] ?? '')) ?: '—'); ?></strong></td></tr>
                            <?php if (!empty($S['show_student_id'])): ?>
                            <tr><td class="ao-k">Username / ID</td><td class="ao-c">:</td><td class="ao-v"><?php echo sc_e($username); ?></td></tr>
                            <?php endif; ?>
                            <?php if (!empty($S['show_version'])): ?>
                            <tr><td class="ao-k">Medium / Version</td><td class="ao-c">:</td><td class="ao-v"><?php echo sc_e($medium_ver); ?></td></tr>
                            <?php endif; ?>
                            <?php if (!empty($S['show_shift'])): ?>
                            <tr><td class="ao-k">Shift</td><td class="ao-c">:</td><td class="ao-v"><?php echo sc_e(trim((string) ($d['shift'] ?? '')) ?: '—'); ?></td></tr>
                            <?php endif; ?>
                            <?php if (!empty($S['show_father_name']) && trim((string) ($d['father_name'] ?? '')) !== ''): ?>
                            <tr><td class="ao-k">Father's Name</td><td class="ao-c">:</td><td class="ao-v"><?php echo sc_e($d['father_name']); ?></td></tr>
                            <?php endif; ?>
                        </table>
                    </div>
                    <div class="ao-right">
                        <div class="ao-box-grid">
                            <div class="ao-bcell"><span><?php echo sc_e($roll_lbl); ?></span><b><?php echo sc_e(!empty($S['show_roll']) ? (trim((string) ($d['roll'] ?? '')) ?: '—') : '—'); ?></b></div>
                            <div class="ao-bcell"><span>Class</span><b><?php echo sc_e(!empty($S['show_class']) ? (trim((string) ($d['class'] ?? '')) ?: '—') : '—'); ?></b></div>
                            <div class="ao-bcell"><span>Group</span><b><?php echo sc_e(!empty($S['show_group']) ? (trim((string) ($d['group'] ?? '')) ?: 'None') : '—'); ?></b></div>
                            <div class="ao-bcell"><span>Section</span><b><?php echo sc_e(!empty($S['show_section']) ? (trim((string) ($d['section'] ?? '')) ?: '—') : '—'); ?></b></div>
                        </div>
                        <?php if (!empty($S['show_photo'])): ?>
                        <div class="ao-photo">
                            <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                            <?php else: ?>Photo<?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ($subjects): ?>
                <div class="ao-subj-box">
                    <div class="ao-subj-title">Subject Code and Name</div>
                    <div class="ao-subj-grid">
                        <?php foreach (array_slice($subjects, 0, 15) as $idx_s => $sub): ?>
                            <?php
                            $scode = trim((string) ($sub['code'] ?? ''));
                            $sname = trim((string) ($sub['name'] ?? ''));
                            ?>
                            <div class="ao-subj-item">
                                <span class="ao-subj-code"><?php echo $scode !== '' ? sc_e($scode) : sprintf('%02d', $idx_s + 1); ?></span>
                                <span><?php echo sc_e($sname); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="ao-foot">
                    <?php if (!empty($S['show_sig_secondary'])): ?>
                    <div class="ao-sig">
                        <div class="ao-sig-img"><?php if ($H['sig_s_img'] !== ''): ?><img src="<?php echo sc_e($H['sig_s_img']); ?>" alt="Signature"><?php endif; ?></div>
                        <div class="ao-sig-line">
                            <?php if ($H['sig_s_name'] !== ''): ?><div class="ao-sig-name"><?php echo sc_e($H['sig_s_name']); ?></div><?php endif; ?>
                            <?php echo sc_e($sig_sec_lbl); ?>
                        </div>
                    </div>
                    <?php else: ?><div></div><?php endif; ?>

                    <?php
                    $ao_pow_html = erp_render_powered_by_block(['surface' => 'admit_1full_classic', 'school_pref' => $school_pow, 'size' => 'half', 'align' => 'center']);
                    if ($ao_pow_html !== ''):
                    ?>
                    <div style="flex:0 0 auto;"><?php echo $ao_pow_html; ?></div>
                    <?php endif; ?>

                    <?php if (!empty($S['show_sig_principal'])): ?>
                    <div class="ao-sig">
                        <div class="ao-sig-img"><?php if ($H['sig_p_img'] !== ''): ?><img src="<?php echo sc_e($H['sig_p_img']); ?>" alt="Signature"><?php endif; ?></div>
                        <div class="ao-sig-line">
                            <?php if ($H['sig_p_name'] !== ''): ?><div class="ao-sig-name"><?php echo sc_e($H['sig_p_name']); ?></div><?php endif; ?>
                            <?php echo sc_e($sig_pri_lbl); ?>
                        </div>
                    </div>
                    <?php else: ?><div></div><?php endif; ?>
                </div>
            </div>
        </div></div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('ac_card_modern_qr_2up')) {
    function ac_card_modern_qr_2up(array $d): string
    {
        $S = ac_cfg($d);
        $H = ac_resolve_header($d, $S);
        $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
        $is_admission = ($admit_type === 'admission');
        $inst = $H['inst'];
        $logo = !empty($S['show_logo']) ? $H['logo'] : '';
        $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';
        $term = trim((string) ($d['term'] ?? ''));
        $part = trim((string) ($d['part'] ?? ''));
        $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));
        $exam_lbl = trim($term . ($part !== '' ? ' (' . $part . ')' : '') . ($session !== '' ? ' - ' . $session : ''), ' -');

        $show_qr = !empty($S['show_qr']);
        $qr_id = trim((string) ($d['qr_id'] ?? '')) ?: 'acqr-m2';
        $qr_payload = implode("\n", array_filter([
            '[VERIFIED]',
            $inst !== '' ? 'School: ' . $inst : '',
            $exam_lbl !== '' ? 'Exam: ' . $exam_lbl : '',
            'Name: ' . trim((string) ($d['name'] ?? '')),
            'ID: ' . trim((string) ($d['student_id'] ?? '')),
            'Class: ' . trim((string) ($d['class'] ?? '')),
            'Roll: ' . trim((string) ($d['roll'] ?? '')),
        ], static fn($v) => $v !== ''));

        $contact = implode(' | ', array_filter([
            (!empty($S['show_address']) && $H['address'] !== '') ? $H['address'] : '',
            (!empty($S['show_phone']) && $H['phone'] !== '') ? $H['phone'] : '',
            (!empty($S['show_website']) && $H['website'] !== '') ? $H['website'] : '',
        ], static fn($v) => $v !== ''));

        $routine_rows = (!$is_admission && !empty($S['show_routine']) && is_array($d['routine_rows'] ?? null))
            ? array_slice($d['routine_rows'], 0, 12)
            : [];
        $subjects = is_array($d['subject_list'] ?? null) ? array_slice($d['subject_list'], 0, 12) : [];

        $sig_sec_lbl = $H['sig_s_label'] ?: 'Class Teacher';
        $sig_pri_lbl = $H['sig_p_label'] ?: 'Principal';
        $school_pow = (!isset($S['show_powered_by_modern']) || !empty($S['show_powered_by_modern'])) && (!isset($S['show_powered_by']) || !empty($S['show_powered_by']));

        $am2_dense_cls = count($routine_rows) > 8 ? ' am2-dense' : '';
        ob_start(); ?>
        <div class="ac-cell ac-cell-2up"><div class="admit-m2<?php echo $am2_dense_cls; ?>">
            <div class="am2-head">
                <?php if (!empty($S['show_logo'])): ?>
                <div class="am2-logo">
                    <?php if ($logo !== ''): ?><img src="<?php echo sc_e($logo); ?>" alt="Logo">
                    <?php else: ?><span><?php echo sc_e(mb_substr($inst !== '' ? $inst : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="am2-inst">
                    <?php if (!empty($S['show_institute_name']) && $inst !== ''): ?><div class="am2-inst-name"><?php echo sc_e($inst); ?></div><?php endif; ?>
                    <?php if ($contact !== ''): ?><div class="am2-inst-sub"><?php echo sc_e($contact); ?></div><?php endif; ?>
                </div>
                <?php if ($show_qr && trim((string) ($d['student_id'] ?? '')) !== ''): ?>
                <div class="am2-qr"><div class="ad-qr" id="<?php echo sc_e($qr_id); ?>" data-qr="<?php echo sc_e($qr_payload); ?>"></div></div>
                <?php endif; ?>
            </div>

            <div class="am2-banner">
                <span class="am2-badge"><?php echo sc_e($H['card_title']); ?></span>
                <span class="am2-exam"><?php echo sc_e($exam_lbl); ?></span>
                <span style="font-size:9.5px;color:#475569;font-weight:600;">Issue: <?php echo sc_e(trim((string) ($d['issue_date'] ?? '')) ?: date('d/m/Y')); ?></span>
            </div>

            <div class="am2-top">
                <div class="am2-info">
                    <div class="am2-span2"><span>Candidate Name</span><b><?php echo sc_e(trim((string) ($d['name'] ?? '')) ?: '—'); ?></b></div>
                    <?php if (!empty($S['show_student_id'])): ?><div><span>Student ID</span><b><?php echo sc_e(trim((string) ($d['student_id'] ?? '')) ?: '—'); ?></b></div><?php endif; ?>
                    <?php if (!empty($S['show_roll'])): ?><div><span><?php echo $is_admission ? 'Adm. Roll' : 'Roll No'; ?></span><b><?php echo sc_e(trim((string) ($d['roll'] ?? '')) ?: '—'); ?></b></div><?php endif; ?>
                    <?php if (!empty($S['show_class'])): ?><div><span>Class</span><b><?php echo sc_e(trim((string) ($d['class'] ?? '')) ?: '—'); ?></b></div><?php endif; ?>
                    <?php if (!empty($S['show_section'])): ?><div><span>Section</span><b><?php echo sc_e(trim((string) ($d['section'] ?? '')) ?: '—'); ?></b></div><?php endif; ?>
                    <?php if (!empty($S['show_shift'])): ?><div><span>Shift</span><b><?php echo sc_e(trim((string) ($d['shift'] ?? '')) ?: '—'); ?></b></div><?php endif; ?>
                    <?php if (!empty($S['show_group'])): ?><div><span>Group</span><b><?php echo sc_e(trim((string) ($d['group'] ?? '')) ?: 'None'); ?></b></div><?php endif; ?>
                </div>
                <?php if (!empty($S['show_photo'])): ?>
                <div class="am2-photo">
                    <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>Photo<?php endif; ?>
                </div>
                <?php endif; ?>
            </div>

            <div class="am2-rt-wrap">
                <?php if ($routine_rows): ?>
                    <?php $half = (int) ceil(count($routine_rows) / 2); $chunks = count($routine_rows) > 1 ? [array_slice($routine_rows, 0, $half), array_slice($routine_rows, $half)] : [$routine_rows]; ?>
                    <div class="am2-rt-grid"<?php echo count($chunks) === 1 ? ' style="grid-template-columns:1fr;"' : ''; ?>>
                        <?php foreach ($chunks as $ck): ?>
                        <table class="am2-rt-tbl">
                            <thead><tr><th>Date</th><th>Time</th><th>Subject</th></tr></thead>
                            <tbody>
                                <?php foreach ($ck as $rr): ?>
                                <tr>
                                    <td><?php echo sc_e($rr['date'] ?? '—'); ?></td>
                                    <td><?php echo sc_e($rr['time'] ?? '—'); ?></td>
                                    <td><?php echo sc_e($rr['subject'] ?? '—'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php endforeach; ?>
                    </div>
                <?php elseif ($subjects): ?>
                    <div style="font-size:8.8px;color:#334155;border:1px solid #e2e8f0;border-radius:4px;padding:4px 7px;background:#f8fafc;">
                        <strong style="color:#0f172a;">Subjects:</strong>
                        <?php echo sc_e(implode(' • ', array_map(static fn($s) => ($s['code'] !== '' ? '[' . $s['code'] . '] ' : '') . $s['name'], $subjects))); ?>
                    </div>
                <?php elseif ($is_admission && trim((string) ($d['admission_exam_date'] ?? '')) !== ''): ?>
                    <div style="font-size:9.5px;border:1px solid #e2e8f0;border-radius:4px;padding:5px 8px;background:#f8fafc;">
                        Exam Date: <strong><?php echo sc_e($d['admission_exam_date']); ?></strong>
                        <?php if (trim((string) ($d['admission_venue'] ?? '')) !== ''): ?> &nbsp;|&nbsp; Venue: <strong><?php echo sc_e($d['admission_venue']); ?></strong><?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <div class="am2-foot">
                <?php if (!empty($S['show_sig_secondary'])): ?>
                <div class="am2-sig">
                    <div class="am2-sig-img"><?php if ($H['sig_s_img'] !== ''): ?><img src="<?php echo sc_e($H['sig_s_img']); ?>" alt="Signature"><?php endif; ?></div>
                    <div class="am2-sig-line"><?php echo sc_e($sig_sec_lbl); ?></div>
                </div>
                <?php else: ?><div></div><?php endif; ?>

                <?php
                $am2_pow_html = erp_render_powered_by_block(['surface' => 'admit_1full_modern', 'school_pref' => $school_pow, 'size' => 'half', 'align' => 'center']);
                if ($am2_pow_html !== ''):
                ?>
                <div style="flex:0 0 auto;"><?php echo $am2_pow_html; ?></div>
                <?php endif; ?>

                <?php if (!empty($S['show_sig_principal'])): ?>
                <div class="am2-sig">
                    <div class="am2-sig-img"><?php if ($H['sig_p_img'] !== ''): ?><img src="<?php echo sc_e($H['sig_p_img']); ?>" alt="Signature"><?php endif; ?></div>
                    <div class="am2-sig-line"><?php echo sc_e($sig_pri_lbl); ?></div>
                </div>
                <?php else: ?><div></div><?php endif; ?>
            </div>
        </div></div>
        <?php
        return ob_get_clean();
    }
}

/**
 * $d: institute, logo, address, website, term, year, name, class, shift, section, roll, student_id, photo, qr_id
 */
if (!function_exists('ac_card')) {
    function ac_card(array $d): string
    {
        $L = $d['layout'] ?? ac_layout();
        $S = ac_cfg($d);
        $preset = ac_normalize_layout_key((string) ($L['preset'] ?? ''), (string) ($S['full_template'] ?? 'modern'));
        if (in_array($preset, ['modern_emerald_detailed', 'modern_emerald_minimal'], true)) {
            $is_min = ($preset === 'modern_emerald_minimal');
            $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
            $is_admission = ($admit_type === 'admission');
            $H = ac_resolve_header($d, $S);
            $inst = $H['inst'];
            $logo = !empty($S['show_logo']) ? $H['logo'] : '';
            $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';
            $term = trim((string) ($d['term'] ?? ''));
            $part = trim((string) ($d['part'] ?? ''));
            $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));
            $cls_sec = trim(implode(' · ', array_filter([trim((string) ($d['class'] ?? '')), trim((string) ($d['section'] ?? ''))])));
            $exam_line = trim($term . ($part !== '' ? ' (' . $part . ')' : ''), ' ') . ($cls_sec !== '' ? ' — ' . $cls_sec : '');
            $contact = implode(' · ', array_filter([
                (!empty($S['show_address']) && $H['address'] !== '') ? $H['address'] : '',
                (!empty($S['show_phone']) && $H['phone'] !== '') ? $H['phone'] : '',
            ]));
            $qr_id = trim((string) ($d['qr_id'] ?? '')) ?: ('acqr-me-' . ($is_min ? 'min' : 'det'));
            $stu_id_str = trim((string) ($d['student_id'] ?? ($d['roll'] ?? '0')));
            $vcode = 'ERP-' . strtoupper(substr(hash('sha1', $stu_id_str . '|' . $term), 0, 4)) . '-' . strtoupper(substr(hash('sha1', $inst . '|' . $stu_id_str), 0, 4));
            $qr_payload = '[VERIFIED] ' . $vcode . "\n" . $inst . "\nID: " . $stu_id_str . "\nRoll: " . trim((string) ($d['roll'] ?? ''));
            $routine_rows = (!$is_min && !$is_admission && is_array($d['routine_rows'] ?? null)) ? $d['routine_rows'] : [];
            $date_span = trim((string) ($d['exam_date'] ?? ''));
            if ($date_span === '' && $routine_rows) {
                $first_d = trim((string) ($routine_rows[0]['date'] ?? ''));
                $last_d  = trim((string) ($routine_rows[count($routine_rows) - 1]['date'] ?? ''));
                $date_span = ($first_d && $last_d && $first_d !== $last_d) ? ($first_d . ' → ' . $last_d) : ($first_d ?: $last_d);
            }
            $instr = is_array($d['instructions'] ?? null) ? $d['instructions'] : ac_default_instructions($admit_type);
            $rules_lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', trim((string) ($instr['rules_text'] ?? ''))) ?: [])));
            $school_pow = !isset($S['show_powered_by']) || !empty($S['show_powered_by']);
            ob_start(); ?>
            <div class="ac-cell <?php echo $is_min ? 'ac-cell-2up' : 'ac-cell-full'; ?>">
                <div class="admit-me-card">
                    <div class="admit-me-head">
                        <div style="display:flex;align-items:center;gap:10px;min-width:0;flex:1;">
                            <?php if (!empty($S['show_logo'])): ?>
                            <div class="admit-me-logo">
                                <?php if ($logo !== ''): ?><img src="<?php echo sc_e($logo); ?>" alt="Logo">
                                <?php else: ?><strong style="color:#14533c;"><?php echo sc_e(mb_substr($inst ?: 'S', 0, 1)); ?></strong><?php endif; ?>
                            </div>
                            <?php endif; ?>
                            <div style="min-width:0;">
                                <div style="font-size:14.5px;font-weight:800;color:#0f3f2d;line-height:1.15;"><?php echo sc_e($inst); ?></div>
                                <?php if ($contact !== ''): ?><div style="font-size:9.5px;color:#475569;margin-top:2px;"><?php echo sc_e($contact); ?></div><?php endif; ?>
                            </div>
                        </div>
                        <div style="text-align:right;white-space:nowrap;">
                            <div style="font-size:11.5px;font-weight:800;color:#0f3f2d;"><?php echo sc_e($H['card_title']); ?></div>
                            <div style="font-size:9.5px;color:#14533c;font-weight:600;"><?php echo $is_min ? 'Minimal' : 'Detailed'; ?></div>
                        </div>
                    </div>

                    <div style="font-size:12px;font-weight:800;color:#14533c;margin-bottom:8px;"><?php echo sc_e($exam_line); ?></div>

                    <div class="admit-me-stu">
                        <?php if (!empty($S['show_photo'])): ?>
                        <div class="admit-me-photo">
                            <?php if ($photo !== ''): ?><img src="<?php echo sc_e($photo); ?>" alt="Photo"><?php else: ?>Photo<?php endif; ?>
                        </div>
                        <?php endif; ?>
                        <div class="admit-me-fields">
                            <div><span>Roll</span><strong><?php echo sc_e(trim((string) ($d['roll'] ?? '')) ?: '—'); ?></strong></div>
                            <div><span>Name</span><strong><?php echo sc_e(trim((string) ($d['name'] ?? '')) ?: '—'); ?></strong></div>
                            <div><span>Class</span><strong><?php echo sc_e(trim((string) ($d['class'] ?? '')) ?: '—'); ?></strong></div>
                            <div><span>Section</span><strong><?php echo sc_e(trim((string) ($d['section'] ?? '')) ?: '—'); ?></strong></div>
                            <div><span>Student ID</span><strong><?php echo sc_e($stu_id_str ?: '—'); ?></strong></div>
                        </div>
                        <?php if (!empty($S['show_qr'])): ?>
                        <div class="admit-me-qr">
                            <div class="ad-qr" id="<?php echo sc_e($qr_id); ?>" data-qr="<?php echo sc_e($qr_payload); ?>"></div>
                            <div style="font-size:7.5px;font-weight:800;color:#0f3f2d;margin-top:2px;"><?php echo sc_e($vcode); ?></div>
                            <div style="font-size:7px;color:#64748b;">Scan to verify</div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($date_span !== ''): ?>
                    <div style="font-size:10.5px;margin-bottom:6px;"><strong>Date:</strong> <?php echo sc_e($date_span); ?></div>
                    <?php endif; ?>

                    <?php if (!$is_min && $routine_rows): ?>
                    <table class="admit-me-rt">
                        <thead><tr><th>Subject</th><th>Date</th><th>Time</th><th>Room</th><th>Marks (Full / Pass)</th></tr></thead>
                        <tbody>
                            <?php foreach (array_slice($routine_rows, 0, 18) as $rr): ?>
                            <tr>
                                <td><strong><?php echo sc_e($rr['subject'] ?? '—'); ?></strong></td>
                                <td><?php echo sc_e($rr['date'] ?? '—'); ?></td>
                                <td><?php echo sc_e($rr['time'] ?? '—'); ?></td>
                                <td><?php echo sc_e(($rr['room'] ?? '') ?: '—'); ?></td>
                                <td><?php echo sc_e(($rr['marks'] ?? '') ?: '100'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>

                    <?php if (!$is_min && $rules_lines): ?>
                    <div class="admit-me-instr">
                        <strong style="display:block;color:#0f3f2d;margin-bottom:3px;">Instructions:</strong>
                        <?php foreach (array_slice($rules_lines, 0, 4) as $rl): ?>
                            <div><?php echo sc_e($rl); ?></div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>

                    <div class="admit-me-sigs">
                        <div>Signature (Student): _______________________</div>
                        <div>Signature (Invigilator): _______________________</div>
                    </div>
                    <div class="admit-me-foot">
                        <?php echo erp_render_powered_by_block(['surface' => 'admit_1full_modern', 'school_pref' => $school_pow, 'size' => 'full', 'align' => 'center']); ?>
                    </div>
                </div>
            </div>
            <?php return ob_get_clean();
        }
        if ($preset === '2ornate_filigree') {
            return ac_card_ornate_filigree($d);
        }
        if ($preset === '2modern_qr') {
            return ac_card_modern_qr_2up($d);
        }
        if ($preset === '2half') {
            return ac_card_half($d);
        }
        if ($preset === '1full_classic') {
            return ac_card_full($d);
        }
        if ($preset === '1full_modern') {
            return ac_card_full_modern($d);
        }

        $admit_type = ac_normalize_type($d['admit_type'] ?? ($S['admit_type'] ?? 'general'));
        $is_admission = ($admit_type === 'admission');

        $H = ac_resolve_header($d, $S);
        $inst = $H['inst'];
        $term = trim((string) ($d['term'] ?? ''));
        $session = trim((string) ($d['session'] ?? '')) ?: trim((string) ($d['year'] ?? ''));
        $exam_banner = trim($term . ($session !== '' ? ' - ' . $session : ''), ' -');

        $qr_lines = ['[VERIFIED]'];
        if ($inst !== '') { $qr_lines[] = 'School: ' . $inst; }
        if ($exam_banner !== '') { $qr_lines[] = 'Exam: ' . $exam_banner; }
        $qr_lines[] = 'Type: ' . ($is_admission ? 'Admission' : 'General');
        if (trim((string) ($d['name'] ?? '')) !== '') { $qr_lines[] = 'Name: ' . trim((string) ($d['name'] ?? '')); }
        if (trim((string) ($d['student_id'] ?? '')) !== '') { $qr_lines[] = 'ID: ' . trim((string) ($d['student_id'] ?? '')); }
        if (trim((string) ($d['class'] ?? '')) !== '') { $qr_lines[] = 'Class: ' . trim((string) ($d['class'] ?? '')); }
        if (trim((string) ($d['roll'] ?? '')) !== '') { $qr_lines[] = 'Roll: ' . trim((string) ($d['roll'] ?? '')); }
        if (trim((string) ($d['shift'] ?? '')) !== '') { $qr_lines[] = 'Shift: ' . trim((string) ($d['shift'] ?? '')); }
        if (trim((string) ($d['section'] ?? '')) !== '') { $qr_lines[] = 'Section: ' . trim((string) ($d['section'] ?? '')); }
        if ($session !== '') { $qr_lines[] = 'Session: ' . $session; }
        $qr_payload = implode("\n", $qr_lines);
        $logo = !empty($S['show_logo']) ? $H['logo'] : '';
        $wm = $logo !== '' ? "--ad-wm:url('" . sc_e($logo) . "');" : '';
        $photo = !empty($S['show_photo']) ? ac_asset_url($d['photo'] ?? '') : '';

        $sigs = [];
        if (!empty($S['show_sig_secondary'])) {
            $sigs[] = ['img' => $H['sig_s_img'], 'name' => $H['sig_s_name'], 'label' => $H['sig_s_label'] ?: 'Class Teacher'];
        }
        if (!empty($S['show_sig_principal'])) {
            $sigs[] = ['img' => $H['sig_p_img'], 'name' => $H['sig_p_name'], 'label' => $H['sig_p_label'] ?: 'Head of Institute'];
        }
        $has_sig_img = false;
        foreach ($sigs as $sg) { if ($sg['img'] !== '') { $has_sig_img = true; break; } }
        $compact_note = (!empty($S['show_compact_note'])) ? trim((string) ($S['compact_note_text'] ?? '')) : '';

        ob_start(); ?>
        <div class="ac-cell"><div class="admitcard2 ac-<?php echo sc_e($L['mode']); ?>">
            <div class="ad-head">
                <?php if (!empty($S['show_logo'])): ?>
                <div class="ad-logo">
                    <?php if ($logo !== ''): ?><img src="<?php echo sc_e($logo); ?>" alt="Logo">
                    <?php else: ?><span><?php echo sc_e(mb_substr($H['inst'] !== '' ? $H['inst'] : 'A', 0, 1)); ?></span><?php endif; ?>
                </div>
                <?php endif; ?>
                <div class="ad-inst">
                    <?php $slogan_above = (($S['slogan_position'] ?? 'below') === 'above'); ?>
                    <?php if (!empty($S['show_slogan']) && $H['slogan'] !== '' && $slogan_above): ?><small><?php echo sc_e($H['slogan']); ?></small><?php endif; ?>
                    <?php if (!empty($S['show_institute_name']) && $H['inst'] !== ''): ?><b><?php echo sc_e($H['inst']); ?></b><?php endif; ?>
                    <?php if (!empty($S['show_slogan']) && $H['slogan'] !== '' && !$slogan_above): ?><small><?php echo sc_e($H['slogan']); ?></small><?php endif; ?>
                    <?php if (!empty($S['show_address']) && $H['address'] !== ''): ?><small><?php echo sc_e($H['address']); ?></small><?php endif; ?>
                    <?php if (!empty($S['show_website']) && $H['website'] !== ''): ?><small class="web"><?php echo sc_e($H['website']); ?></small><?php endif; ?>
                </div>
            </div>
            <div class="ad-title">
                <span class="pill"><?php echo sc_e(mb_strtoupper($H['card_title'])); ?></span>
                <span class="term"><?php echo sc_e(trim($d['term'] . ' - ' . $d['year'], ' -')); ?></span>
            </div>
            <div class="ad-body" style="<?php echo $wm; ?>">
                <?php if (!empty($S['show_photo'])): ?>
                    <?php if ($photo !== ''): ?>
                        <img class="ad-photo" src="<?php echo sc_e($photo); ?>" alt="Photo">
                    <?php else: ?>
                        <div class="ad-photo">Photo</div>
                    <?php endif; ?>
                <?php endif; ?>
                <div class="ad-info">
                    <div class="ad-name"><?php echo sc_e($d['name']); ?></div>
                    <div class="ad-grid">
                        <?php if (!empty($S['show_student_id'])): ?><div><span>Student ID</span><b><?php echo sc_e($d['student_id']); ?></b></div><?php endif; ?>
                        <?php if (!empty($S['show_roll'])): ?><div><span><?php echo $is_admission ? 'Adm. Roll' : 'Roll No'; ?></span><b><?php echo sc_e($d['roll'] ?: '-'); ?></b></div><?php endif; ?>
                        <?php if (!empty($S['show_class'])): ?><div><span>Class</span><b><?php echo sc_e($d['class'] ?: '-'); ?></b></div><?php endif; ?>
                        <?php if (!empty($S['show_shift'])): ?><div><span>Shift</span><b><?php echo sc_e($d['shift'] ?: '-'); ?></b></div><?php endif; ?>
                        <?php if (!empty($S['show_section'])): ?><div><span>Section</span><b><?php echo sc_e($d['section'] ?: '-'); ?></b></div><?php endif; ?>
                    </div>
                </div>
                <?php if (!empty($S['show_qr'])): ?>
                <div class="ad-qr" id="<?php echo sc_e($d['qr_id']); ?>" data-qr="<?php echo sc_e($d['student_id']); ?>"></div>
                <?php endif; ?>
            </div>
            <?php if ($sigs): ?>
            <div class="ad-foot<?php echo $has_sig_img ? ' has-sig-img' : ''; ?>">
                <?php foreach ($sigs as $sg): ?>
                <div class="ad-sign">
                    <div class="ad-sign-img"><?php if ($sg['img'] !== ''): ?><img src="<?php echo sc_e($sg['img']); ?>" alt="Signature"><?php endif; ?></div>
                    <div class="ad-sign-line">
                        <?php if ($sg['name'] !== ''): ?><div class="ad-sign-name"><?php echo sc_e($sg['name']); ?></div><?php endif; ?>
                        <?php echo sc_e($sg['label']); ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <?php if ($compact_note !== ''): ?><div class="ad-note"><?php echo sc_e($compact_note); ?></div><?php endif; ?>
            <?php
            $school_pow_multi = (!isset($S['show_powered_by_modern']) || !empty($S['show_powered_by_modern'])) && (!isset($S['show_powered_by']) || !empty($S['show_powered_by']));
            $ad_pow_html = erp_render_powered_by_block(['surface' => 'admit_1full_modern', 'school_pref' => $school_pow_multi, 'size' => 'pos', 'align' => 'right']);
            if ($ad_pow_html !== ''):
            ?>
            <div style="padding:2px 8px 4px;background:#f8fafc;<?php echo (!$sigs && $compact_note === '') ? 'margin-top:auto;' : ''; ?>"><?php echo $ad_pow_html; ?></div>
            <?php endif; ?>
        </div></div>
        <?php
        return ob_get_clean();
    }
}
