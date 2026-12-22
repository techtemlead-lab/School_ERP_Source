<?php
/**
 * config/document_templates.php
 * -----------------------------------------------------------
 * Reusable premium vector SVG frames, ornate filigree corners, dynamic watermarks,
 * title ribbons, QR badge wrappers & typography helpers for official School ERP documents:
 *  - Testimonials, Transfer Certificates (TC), Bonafide/Merit/Conduct Certificates
 *  - CR80 Student & Employee ID Cards, Admit Cards, Seat Plans, Report Cards & Receipts
 */

if (!function_exists('dt_e')) {
    function dt_e($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('dt_logo_src')) {
    function dt_logo_src(?string $path, string $prefix = '../'): string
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

if (!function_exists('dt_guilloche_frame_svg')) {
    /**
     * Generates a crisp vector Guilloche security border + 4 corner rosettes as an SVG overlay.
     */
    function dt_guilloche_frame_svg(string $primary = '#1e3a8a', string $accent = '#b45309'): string
    {
        static $uid = 0;
        $uid++;
        $wh = 'dtWaveH_' . $uid;
        $wv = 'dtWaveV_' . $uid;
        $p = preg_match('/^#[0-9a-fA-F]{3,8}$/', $primary) ? $primary : '#1e3a8a';
        $a = preg_match('/^#[0-9a-fA-F]{3,8}$/', $accent) ? $accent : '#b45309';
        return '<svg class="dt-guilloche-svg" viewBox="0 0 1000 1400" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:10px;width:calc(100% - 20px);height:calc(100% - 20px);pointer-events:none;z-index:0;">'
            . '<defs>'
            . '<pattern id="' . $wh . '" width="40" height="16" patternUnits="userSpaceOnUse">'
            . '<path d="M0 8 Q10 0 20 8 T40 8" fill="none" stroke="' . $p . '" stroke-width="1.1" stroke-opacity="0.55"/>'
            . '<path d="M0 8 Q10 16 20 8 T40 8" fill="none" stroke="' . $a . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '</pattern>'
            . '<pattern id="' . $wv . '" width="16" height="40" patternUnits="userSpaceOnUse">'
            . '<path d="M8 0 Q0 10 8 20 T8 40" fill="none" stroke="' . $p . '" stroke-width="1.1" stroke-opacity="0.55"/>'
            . '<path d="M8 0 Q16 10 8 20 T8 40" fill="none" stroke="' . $a . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '</pattern>'
            . '</defs>'
            . '<rect x="2" y="2" width="996" height="1396" fill="none" stroke="' . $p . '" stroke-width="3"/>'
            . '<rect x="18" y="18" width="964" height="1364" fill="none" stroke="' . $a . '" stroke-width="1.5"/>'
            . '<rect x="2" y="2" width="996" height="16" fill="url(#' . $wh . ')"/>'
            . '<rect x="2" y="1382" width="996" height="16" fill="url(#' . $wh . ')"/>'
            . '<rect x="2" y="2" width="16" height="1396" fill="url(#' . $wv . ')"/>'
            . '<rect x="982" y="2" width="16" height="1396" fill="url(#' . $wv . ')"/>'
            . '<circle cx="18" cy="18" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="18" cy="18" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '<circle cx="982" cy="18" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="982" cy="18" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '<circle cx="18" cy="1382" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="18" cy="1382" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '<circle cx="982" cy="1382" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="982" cy="1382" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '</svg>';
    }
}

if (!function_exists('dt_ornate_corners_svg')) {
    /**
     * Ornate classical filigree border & center edge medallions (inspired by heritage admit/certificate frames).
     */
    function dt_ornate_corners_svg(string $gold = '#a16207', string $accent = '#1e293b'): string
    {
        $g = preg_match('/^#[0-9a-fA-F]{3,8}$/', $gold) ? $gold : '#a16207';
        $ac = preg_match('/^#[0-9a-fA-F]{3,8}$/', $accent) ? $accent : '#1e293b';
        return '<svg class="dt-ornate-svg" viewBox="0 0 1000 700" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:4px;width:calc(100% - 8px);height:calc(100% - 8px);pointer-events:none;z-index:0;">'
            . '<rect x="10" y="10" width="980" height="680" rx="6" fill="none" stroke="' . $g . '" stroke-width="2.4"/>'
            . '<rect x="16" y="16" width="968" height="668" rx="4" fill="none" stroke="' . $ac . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '<path d="M10 42 C10 18 18 10 42 10 M10 26 Q28 26 26 10" fill="none" stroke="' . $g . '" stroke-width="2.5"/>'
            . '<path d="M990 42 C990 18 982 10 958 10 M990 26 Q972 26 974 10" fill="none" stroke="' . $g . '" stroke-width="2.5"/>'
            . '<path d="M10 658 C10 682 18 690 42 690 M10 674 Q28 674 26 690" fill="none" stroke="' . $g . '" stroke-width="2.5"/>'
            . '<path d="M990 658 C990 682 982 690 958 690 M990 674 Q972 674 974 690" fill="none" stroke="' . $g . '" stroke-width="2.5"/>'
            . '<ellipse cx="500" cy="10" rx="22" ry="7" fill="#fff" stroke="' . $g . '" stroke-width="2"/>'
            . '<ellipse cx="500" cy="690" rx="22" ry="7" fill="#fff" stroke="' . $g . '" stroke-width="2"/>'
            . '</svg>';
    }
}

if (!function_exists('dt_watermark_html')) {
    /**
     * Renders a faint centered institutional crest watermark or monochrome monogram seal.
     */
    function dt_watermark_html(?string $logo_src, string $inst_name, float $opacity = 0.065): string
    {
        $op = max(0.02, min(0.18, $opacity));
        if ($logo_src !== null && trim($logo_src) !== '') {
            return '<div class="dt-watermark" aria-hidden="true" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;z-index:0;">'
                . '<img src="' . dt_e($logo_src) . '" alt="" style="width:52%;max-width:340px;max-height:340px;object-fit:contain;opacity:' . $op . ';filter:grayscale(30%);">'
                . '</div>';
        }
        $initials = '';
        foreach (preg_split('/\s+/', trim($inst_name)) as $w) {
            if ($w !== '') {
                $initials .= mb_strtoupper(mb_substr($w, 0, 1));
            }
            if (mb_strlen($initials) >= 3) {
                break;
            }
        }
        if ($initials === '') {
            $initials = 'ERP';
        }
        return '<div class="dt-watermark" aria-hidden="true" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;pointer-events:none;z-index:0;">'
            . '<div style="width:260px;height:260px;border-radius:50%;border:6px double rgba(15,23,42,' . $op . ');display:flex;align-items:center;justify-content:center;font-size:52px;font-weight:900;letter-spacing:4px;color:rgba(15,23,42,' . $op . ');transform:rotate(-16deg);">'
            . dt_e($initials)
            . '</div></div>';
    }
}

if (!function_exists('dt_ribbon_badge')) {
    function dt_ribbon_badge(string $title, string $gradient = 'linear-gradient(135deg, #0d9488, #0f766e)'): string
    {
        return '<span class="dt-ribbon-pill" style="display:inline-block;padding:5px 28px;border-radius:7px;background:' . dt_e($gradient) . ';color:#fff;font-weight:700;font-size:15px;letter-spacing:0.4px;box-shadow:0 2px 6px rgba(15,23,42,0.12);">'
            . dt_e($title) . '</span>';
    }
}

if (!function_exists('dt_qr_img')) {
    /**
     * Renders a privacy-safe QR container rendered client-side via qrcodejs (with crisp SVG fallback),
     * avoiding leaking student/financial data to third-party QR image APIs.
     */
    function dt_qr_img(string $payload, int $size = 76): string
    {
        $sz = max(44, min(160, $size));
        return '<span class="dt-qr" data-qr="' . dt_e($payload) . '" data-size="' . $sz . '" '
            . 'style="display:inline-flex;align-items:center;justify-content:center;width:' . $sz . 'px;height:' . $sz . 'px;border:1px solid #cbd5e1;padding:2px;background:#fff;border-radius:4px;">'
            . '<svg viewBox="0 0 24 24" width="' . ($sz - 6) . '" height="' . ($sz - 6) . '" aria-hidden="true">'
            . '<rect x="2" y="2" width="7" height="7" fill="none" stroke="#1e293b" stroke-width="2"/>'
            . '<rect x="15" y="2" width="7" height="7" fill="none" stroke="#1e293b" stroke-width="2"/>'
            . '<rect x="2" y="15" width="7" height="7" fill="none" stroke="#1e293b" stroke-width="2"/>'
            . '<path d="M12 4v4m0 4v4m0 4v2M4 12h4m4 0h4m4 0h2M15 15h3v3h-3zM19 19h3v3h-3z" stroke="#1e293b" stroke-width="2" fill="none"/>'
            . '</svg></span>';
    }
}

if (!function_exists('dt_qr_script')) {
    function dt_qr_script(): string
    {
        return '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>'
            . '<script>(function(){if(typeof QRCode==="undefined")return;'
            . 'document.querySelectorAll(".dt-qr[data-qr]").forEach(function(el){'
            . 'if(el.dataset.dtRendered)return;el.dataset.dtRendered="1";'
            . 'var sz=parseInt(el.dataset.size||"72",10)-6;el.innerHTML="";'
            . 'try{new QRCode(el,{text:el.dataset.qr,width:sz,height:sz,colorDark:"#0f172a",colorLight:"#ffffff",correctLevel:QRCode.CorrectLevel.M});}catch(e){}'
            . '});})();</script>';
    }
}

if (!function_exists('dt_guilloche_frame_landscape_svg')) {
    /**
     * Generates a landscape Guilloche security wave border (1400x1000) with rosettes & inner hairline.
     */
    function dt_guilloche_frame_landscape_svg(string $primary = '#1e3a8a', string $accent = '#b45309'): string
    {
        static $uid = 0;
        $uid++;
        $wh = 'dtWaveHL_' . $uid;
        $wv = 'dtWaveVL_' . $uid;
        $p = preg_match('/^#[0-9a-fA-F]{3,8}$/', $primary) ? $primary : '#1e3a8a';
        $a = preg_match('/^#[0-9a-fA-F]{3,8}$/', $accent) ? $accent : '#b45309';
        return '<svg class="dt-guilloche-landscape-svg" viewBox="0 0 1400 1000" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:8px;width:calc(100% - 16px);height:calc(100% - 16px);pointer-events:none;z-index:0;">'
            . '<defs>'
            . '<pattern id="' . $wh . '" width="40" height="16" patternUnits="userSpaceOnUse">'
            . '<path d="M0 8 Q10 0 20 8 T40 8" fill="none" stroke="' . $p . '" stroke-width="1.1" stroke-opacity="0.55"/>'
            . '<path d="M0 8 Q10 16 20 8 T40 8" fill="none" stroke="' . $a . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '</pattern>'
            . '<pattern id="' . $wv . '" width="16" height="40" patternUnits="userSpaceOnUse">'
            . '<path d="M8 0 Q0 10 8 20 T8 40" fill="none" stroke="' . $p . '" stroke-width="1.1" stroke-opacity="0.55"/>'
            . '<path d="M8 0 Q16 10 8 20 T8 40" fill="none" stroke="' . $a . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '</pattern>'
            . '</defs>'
            . '<rect x="2" y="2" width="1396" height="996" fill="none" stroke="' . $p . '" stroke-width="3"/>'
            . '<rect x="18" y="18" width="1364" height="964" fill="none" stroke="' . $a . '" stroke-width="1.5"/>'
            . '<rect x="2" y="2" width="1396" height="16" fill="url(#' . $wh . ')"/>'
            . '<rect x="2" y="982" width="1396" height="16" fill="url(#' . $wh . ')"/>'
            . '<rect x="2" y="2" width="16" height="996" fill="url(#' . $wv . ')"/>'
            . '<rect x="1382" y="2" width="16" height="996" fill="url(#' . $wv . ')"/>'
            . '<circle cx="18" cy="18" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="18" cy="18" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '<circle cx="1382" cy="18" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="1382" cy="18" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '<circle cx="18" cy="982" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="18" cy="982" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '<circle cx="1382" cy="982" r="14" fill="#fff" stroke="' . $a . '" stroke-width="2.2"/><circle cx="1382" cy="982" r="7" fill="none" stroke="' . $p . '" stroke-width="1.5"/>'
            . '</svg>';
    }
}

if (!function_exists('dt_gold_seal_svg')) {
    /**
     * Renders a golden embossed authority seal with starburst medal & ribbon tails.
     */
    function dt_gold_seal_svg(string $text = 'OFFICIAL SEAL', int $size = 88): string
    {
        static $uid = 0;
        $uid++;
        $gid = 'dtGoldGrad_' . $uid;
        $sz = max(60, min(140, $size));
        $txt = dt_e(mb_strtoupper(trim($text)));
        return '<svg viewBox="0 0 100 105" width="' . $sz . '" height="' . $sz . '" aria-hidden="true" style="filter:drop-shadow(0 2px 5px rgba(180,83,9,0.25));">'
            . '<defs>'
            . '<linearGradient id="' . $gid . '" x1="0%" y1="0%" x2="100%" y2="100%">'
            . '<stop offset="0%" stop-color="#fbbf24"/>'
            . '<stop offset="45%" stop-color="#d97706"/>'
            . '<stop offset="70%" stop-color="#b45309"/>'
            . '<stop offset="100%" stop-color="#f59e0b"/>'
            . '</linearGradient>'
            . '</defs>'
            . '<polygon points="50,2 54,12 65,5 65,17 77,13 74,25 86,24 80,35 92,38 83,48 94,52 83,60 92,67 80,71 86,81 74,81 77,91 65,88 65,99 54,93 50,103 46,93 35,99 35,88 23,91 26,81 14,81 20,71 8,67 17,60 6,52 17,48 8,38 20,35 14,24 26,25 23,13 35,17 35,5 46,12" fill="url(#' . $gid . ')"/>'
            . '<circle cx="50" cy="52" r="34" fill="#fff9eb" stroke="#b45309" stroke-width="1.8"/>'
            . '<circle cx="50" cy="52" r="29" fill="none" stroke="#d97706" stroke-width="1" stroke-dasharray="2,2"/>'
            . '<polygon points="50,38 53,46 61,46 55,51 57,59 50,54 43,59 45,51 39,46 47,46" fill="#b45309"/>'
            . '<text x="50" y="68" text-anchor="middle" font-size="6.5" font-weight="800" fill="#92400e" letter-spacing="0.8" font-family="Arial,sans-serif">' . $txt . '</text>'
            . '</svg>';
    }
}

if (!function_exists('dt_islamic_arch_frame_svg')) {
    /**
     * Generates an Islamic geometric arch & arabesque corner frame for Madrasah documents.
     */
    function dt_islamic_arch_frame_svg(string $primary = '#065f46', string $gold = '#d97706', bool $landscape = false): string
    {
        static $uid = 0;
        $uid++;
        $pid = 'dtIslTile_' . $uid;
        $p = preg_match('/^#[0-9a-fA-F]{3,8}$/', $primary) ? $primary : '#065f46';
        $g = preg_match('/^#[0-9a-fA-F]{3,8}$/', $gold) ? $gold : '#d97706';
        $w = $landscape ? 1400 : 1000;
        $h = $landscape ? 1000 : 1400;
        $cx = $w / 2;
        return '<svg class="dt-islamic-arch-svg" viewBox="0 0 ' . $w . ' ' . $h . '" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:8px;width:calc(100% - 16px);height:calc(100% - 16px);pointer-events:none;z-index:0;">'
            . '<defs>'
            . '<pattern id="' . $pid . '" width="24" height="24" patternUnits="userSpaceOnUse">'
            . '<path d="M12 2 L22 12 L12 22 L2 12 Z" fill="none" stroke="' . $p . '" stroke-width="0.9" stroke-opacity="0.35"/>'
            . '<circle cx="12" cy="12" r="2.2" fill="' . $g . '" fill-opacity="0.35"/>'
            . '</pattern>'
            . '</defs>'
            . '<rect x="3" y="3" width="' . ($w - 6) . '" height="' . ($h - 6) . '" rx="10" fill="none" stroke="' . $p . '" stroke-width="3.2"/>'
            . '<rect x="13" y="13" width="' . ($w - 26) . '" height="' . ($h - 26) . '" rx="6" fill="url(#' . $pid . ')" stroke="' . $g . '" stroke-width="1.6"/>'
            . '<rect x="24" y="24" width="' . ($w - 48) . '" height="' . ($h - 48) . '" rx="4" fill="#ffffff" stroke="' . $p . '" stroke-width="1.2"/>'
            . '<path d="M' . ($cx - 110) . ' 24 Q' . ($cx - 45) . ' 6 ' . $cx . ' 4 Q' . ($cx + 45) . ' 6 ' . ($cx + 110) . ' 24" fill="#fffbeb" stroke="' . $g . '" stroke-width="2"/>'
            . '<polygon points="24,24 66,24 24,66" fill="' . $p . '" fill-opacity="0.14" stroke="' . $g . '" stroke-width="1.2"/>'
            . '<polygon points="' . ($w - 24) . ',24 ' . ($w - 66) . ',24 ' . ($w - 24) . ',66" fill="' . $p . '" fill-opacity="0.14" stroke="' . $g . '" stroke-width="1.2"/>'
            . '<polygon points="24,' . ($h - 24) . ' 66,' . ($h - 24) . ' 24,' . ($h - 66) . '" fill="' . $p . '" fill-opacity="0.14" stroke="' . $g . '" stroke-width="1.2"/>'
            . '<polygon points="' . ($w - 24) . ',' . ($h - 24) . ' ' . ($w - 66) . ',' . ($h - 24) . ' ' . ($w - 24) . ',' . ($h - 66) . '" fill="' . $p . '" fill-opacity="0.14" stroke="' . $g . '" stroke-width="1.2"/>'
            . '</svg>';
    }
}

if (!function_exists('dt_laurel_wreath_svg')) {
    /**
     * Renders academic laurel wreaths for honors & merit diplomas.
     */
    function dt_laurel_wreath_svg(string $gold = '#d97706', int $width = 90, int $height = 70): string
    {
        $g = preg_match('/^#[0-9a-fA-F]{3,8}$/', $gold) ? $gold : '#d97706';
        return '<svg viewBox="0 0 100 80" width="' . $width . '" height="' . $height . '" aria-hidden="true">'
            . '<path d="M50 72 C35 72 20 60 18 36 C17 24 22 14 26 8 C24 16 26 26 31 34 C36 42 42 48 50 50" fill="none" stroke="' . $g . '" stroke-width="1.8"/>'
            . '<path d="M50 72 C65 72 80 60 82 36 C83 24 78 14 74 8 C76 16 74 26 69 34 C64 42 58 48 50 50" fill="none" stroke="' . $g . '" stroke-width="1.8"/>'
            . '<ellipse cx="23" cy="18" rx="4" ry="7" transform="rotate(-30 23 18)" fill="' . $g . '"/>'
            . '<ellipse cx="21" cy="30" rx="4" ry="7" transform="rotate(-15 21 30)" fill="' . $g . '"/>'
            . '<ellipse cx="24" cy="44" rx="4" ry="7" transform="rotate(10 24 44)" fill="' . $g . '"/>'
            . '<ellipse cx="32" cy="56" rx="4" ry="7" transform="rotate(35 32 56)" fill="' . $g . '"/>'
            . '<ellipse cx="77" cy="18" rx="4" ry="7" transform="rotate(30 77 18)" fill="' . $g . '"/>'
            . '<ellipse cx="79" cy="30" rx="4" ry="7" transform="rotate(15 79 30)" fill="' . $g . '"/>'
            . '<ellipse cx="76" cy="44" rx="4" ry="7" transform="rotate(-10 76 44)" fill="' . $g . '"/>'
            . '<ellipse cx="68" cy="56" rx="4" ry="7" transform="rotate(-35 68 56)" fill="' . $g . '"/>'
            . '<circle cx="50" cy="72" r="3" fill="' . $g . '"/>'
            . '</svg>';
    }
}

if (!function_exists('dt_bismillah_calligraphy_svg')) {
    /**
     * Renders Arabic Bismillah calligraphy header text for Islamic / Madrasah documents.
     */
    function dt_bismillah_calligraphy_svg(string $color = '#065f46'): string
    {
        $c = preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) ? $color : '#065f46';
        return '<div class="dt-bismillah-wrap" style="text-align:center;margin-bottom:8px;">'
            . '<div style="font-family:\'Amiri\',\'Traditional Arabic\',\'Noto Naskh Arabic\',serif;font-size:23px;font-weight:700;color:' . $c . ';letter-spacing:1px;line-height:1.2;" dir="rtl">'
            . 'بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ'
            . '</div>'
            . '<div style="font-size:11px;color:#64748b;font-weight:600;letter-spacing:0.5px;margin-top:2px;">In the name of Allah, Most Gracious, Most Merciful</div>'
            . '</div>';
    }
}

if (!function_exists('dt_counterfoil_cut_line_svg')) {
    /**
     * Renders a crisp scissor perforated cut line separating Office Counterfoil & Student Copy.
     */
    function dt_counterfoil_cut_line_svg(string $label = 'CUT HERE / কাটিং লাইন'): string
    {
        return '<div class="dt-cut-line" style="position:relative;margin:22px 0;text-align:center;user-select:none;">'
            . '<div style="border-top:2px dashed #94a3b8;width:100%;position:absolute;top:50%;left:0;transform:translateY(-50%);z-index:1;"></div>'
            . '<span style="position:relative;z-index:2;background:#fff;padding:2px 14px;border:1px solid #cbd5e1;border-radius:12px;font-size:11px;color:#475569;font-weight:700;letter-spacing:0.8px;display:inline-flex;align-items:center;gap:6px;">'
            . '✂ ' . dt_e($label)
            . '</span>'
            . '</div>';
    }
}

if (!function_exists('dt_page_print_css')) {
    /**
     * Generates exact @page rule for A4, A5, Letter, Legal, 80mm Thermal, or CR80 PVC cards.
     */
    function dt_page_print_css(string $paper = 'A4', string $orientation = 'portrait', string $margin = 'normal'): string
    {
        $p = strtoupper(trim($paper));
        if ($p === '80MM') {
            return '@page { size: 80mm auto; margin: 2mm; }';
        }
        if ($p === 'CR80_PORTRAIT') {
            return '@page { size: 54mm 85.6mm; margin: 0; }';
        }
        if ($p === 'CR80_LANDSCAPE') {
            return '@page { size: 85.6mm 54mm; margin: 0; }';
        }
        $p = in_array($p, ['A4', 'A5', 'LETTER', 'LEGAL'], true) ? $p : 'A4';
        $p_css = $p === 'LETTER' ? 'letter' : ($p === 'LEGAL' ? 'legal' : $p);
        $o = strtolower($orientation) === 'landscape' ? 'landscape' : 'portrait';
        $margin_map = [
            'none'   => '0mm',
            'narrow' => '5mm',
            'normal' => '8mm',
            'wide'   => '14mm',
        ];
        $m = $margin_map[strtolower($margin)] ?? '8mm';

        return '@page { size: ' . $p_css . ' ' . $o . '; margin: ' . $m . '; }';
    }
}

if (!function_exists('dt_paper_dims_mm')) {
    /**
     * Returns physical paper dimensions in millimeters for responsive preview & print wrapping.
     */
    function dt_paper_dims_mm(string $paper = 'A4', string $orientation = 'portrait'): array
    {
        $map = [
            'A4'     => [210.0, 297.0],
            'A5'     => [148.0, 210.0],
            'LETTER' => [215.9, 279.4],
            'LEGAL'  => [215.9, 355.6],
        ];
        $base = $map[strtoupper(trim($paper))] ?? $map['A4'];
        $is_land = strtolower(trim($orientation)) === 'landscape';
        $w = $is_land ? $base[1] : $base[0];
        $h = $is_land ? $base[0] : $base[1];
        return ['w' => $w, 'h' => $h, 'aspect' => round($w / $h, 4)];
    }
}

if (!function_exists('dt_print_content_min_height_mm')) {
    /**
     * Returns safe printable content min-height (mm) for 1-page framed documents
     * (paper height minus top+bottom margins minus 2.5mm subpixel overflow buffer).
     */
    function dt_print_content_min_height_mm(string $paper = 'A4', string $orientation = 'portrait', string $margin = 'normal'): float
    {
        $dims = dt_paper_dims_mm($paper, $orientation);
        $margin_mm_map = [
            'none'   => 0.0,
            'narrow' => 5.0,
            'normal' => 8.0,
            'wide'   => 14.0,
        ];
        $m = $margin_mm_map[strtolower(trim($margin))] ?? 8.0;
        return max(80.0, round($dims['h'] - (2.0 * $m) - 2.5, 1));
    }
}

if (!function_exists('dt_render_signature_bar')) {
    /**
     * Renders 1, 2, or 3 authority signature blocks with optional scanned principal signature image.
     */
    function dt_render_signature_bar(array $labels, string $accent = '#334155', ?string $principal_sig_src = null, bool $compact = false): string
    {
        $labels = array_values(array_filter(array_map('trim', $labels), static fn($v) => $v !== ''));
        if (!$labels) {
            return '';
        }
        $ac = preg_match('/^#[0-9a-fA-F]{3,8}$/', $accent) ? $accent : '#334155';
        $n = count($labels);
        $justify = $n === 1 ? 'flex-end' : 'space-between';
        $pad_top = $compact ? '22px' : '34px';
        $spacer_h = $compact ? '36px' : '48px';
        $img_pad_top = $compact ? '18px' : '28px';
        $has_sig_img = ($principal_sig_src !== null && trim($principal_sig_src) !== '');
        $html = '<div class="dt-sign-bar" style="display:flex;justify-content:' . $justify . ';align-items:flex-end;gap:18px;margin-top:auto;padding-top:' . ($has_sig_img ? $img_pad_top : $pad_top) . ';page-break-inside:avoid;break-inside:avoid;">';
        foreach ($labels as $idx => $lbl) {
            $is_last = ($idx === $n - 1);
            $html .= '<div class="dt-sign-box" style="text-align:center;min-width:155px;font-size:12px;color:#1e293b;">';
            if ($is_last && $has_sig_img) {
                $html .= '<img src="' . dt_e($principal_sig_src) . '" alt="" style="max-height:38px;max-width:130px;object-fit:contain;display:block;margin:0 auto 5px;">';
            } else {
                $html .= '<div style="height:' . $spacer_h . ';"></div>';
            }
            $html .= '<div style="border-top:1px dashed ' . $ac . ';padding-top:5px;font-weight:600;">' . dt_e($lbl) . '</div>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }
}

if (!function_exists('dt_tc_templates')) {
    /**
     * Complete registry of Transfer Certificate (TC) architectural templates.
     */
    function dt_tc_templates(): array
    {
        return [
            'tc_mohakali_flagship' => [
                'name'        => 'Mohakhali High School Flagship',
                'badge'       => 'National Model (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Double gold & navy border, school crest, curved title ribbon, serial/date row, crest watermark, full parental lineage, dues clearance, and Headmaster signature.',
            ],
            'tc_counterfoil_split' => [
                'name'        => 'Official 2-Part Archive Counterfoil',
                'badge'       => 'Cadet / Govt Split (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Top Office Archive Counterfoil (অফিস কপি) with stub serial & clearance verification + Perforated cut line (✂) + Bottom Student Copy (মূল ছাত্র কপি).',
            ],
            'tc_landscape_prestige' => [
                'name'        => 'Prestigious Education Board Diploma',
                'badge'       => 'Board Wide Diploma (Landscape A4)',
                'orientation' => 'landscape',
                'paper'       => 'A4',
                'desc'        => 'Wide landscape prestige diploma format with Guilloche security wave border, 4 corner rosettes, embossed gold seal, academic record matrix, and dual authority signatures.',
            ],
            'tc_madrasah_bilingual' => [
                'name'        => 'Islamic & Madrasah Education Board',
                'badge'       => 'Bilingual Arabic/English (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Arabic Bismillah calligraphy header, emerald green and burnished gold border, Madrasah Alia/Qawmi/Hifz track info, dues clearance, and Principal (অধ্যক্ষ/মুহতামিম) authorization.',
            ],
            'tc_cambridge_intl' => [
                'name'        => 'International School Leaving & Migration',
                'badge'       => 'Cambridge / IB English Medium',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'International English medium format with school badge, student photo frame, subject progression table, conduct assessment, verified QR code, and academic coordinator seal.',
            ],
            'tc_compact_slip' => [
                'name'        => 'Compact Dual Transfer Slip',
                'badge'       => '2-Up High Efficiency (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Two complete transfer certificates per A4 sheet, optimized for rapid batch student clearance with minimal paper waste.',
            ],
            'custom' => [
                'name'        => 'Custom Pre-Printed Stationery',
                'badge'       => 'Institutional Pre-Printed Paper',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Upload your institution\'s custom letterhead or pre-printed physical certificate background image with millimeter-accurate positioning.',
            ],
        ];
    }
}

if (!function_exists('dt_tst_templates')) {
    /**
     * Complete registry of Student Testimonial (প্রশংসাপত্র) architectural templates.
     */
    function dt_tst_templates(): array
    {
        return [
            'tst_mohakali_flagship' => [
                'name'        => 'Mohakhali High School Testimonial',
                'badge'       => 'National Model (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Exact Mohakhali Model High School layout with double border, school crest, blue curved ribbon title, Serial No. & Date, watermarked school crest, exam standing, DOB, and Headmaster signature.',
            ],
            'tst_cadet_academic' => [
                'name'        => 'Cadet College & Board Examination Honors',
                'badge'       => 'Board Result Matrix (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Cadet College / Education Board format with tabular examination result matrix: Roll, Reg, Session, Group, GPA, Letter Grade, and dual authority signatures.',
            ],
            'tst_landscape_cambridge' => [
                'name'        => 'Cambridge Academic Laurels Diploma',
                'badge'       => 'International Diploma (Landscape A4)',
                'orientation' => 'landscape',
                'paper'       => 'A4',
                'desc'        => 'International Cambridge / Oxford Academic Laurels with double gold Guilloche security wave border, embossed gold seal SVG, academic laurels wreath, and dual signatures.',
            ],
            'tst_madrasah_emerald' => [
                'name'        => 'Islamic / Madrasah Model Testimonial',
                'badge'       => 'Bilingual Arabic/English (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Jannatul Ma\'wa / Manar Madrasah style with Arabic Bismillah calligraphy header, emerald green and gold accents, and Islamic conduct commendation.',
            ],
            'tst_modern_corporate' => [
                'name'        => 'Modern STEM & Polytechnic Academy',
                'badge'       => 'Modern Tech (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Modern STEM Academy layout with left accent sidebar, student photo frame, verified digital QR code, and official signature block.',
            ],
            'tst_duo_half_page' => [
                'name'        => 'Dual Half-Page Testimonials',
                'badge'       => '2-Up Cost Saver (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Two complete student testimonials per A4 sheet, cutting paper usage in half.',
            ],
            'custom' => [
                'name'        => 'Custom Pre-Printed Stationery',
                'badge'       => 'Institutional Pre-Printed Paper',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Upload your institution\'s custom letterhead or pre-printed physical testimonial background image.',
            ],
        ];
    }
}

if (!function_exists('dt_cert_templates')) {
    /**
     * Complete registry of General Certificate (মেধা, স্বীকৃতি, কৃতিত্ব, সম্মাননা, Bonafide) architectural templates.
     */
    function dt_cert_templates(): array
    {
        return [
            'cert_landscape_merit' => [
                'name'        => 'Presidential Merit Award Diploma',
                'badge'       => 'Royal Merit (Landscape A4)',
                'orientation' => 'landscape',
                'paper'       => 'A4',
                'desc'        => 'Prestigious landscape diploma with royal Guilloche wave security border, 4 corner rosettes, academic laurels wreath seal, and award citation.',
            ],
            'cert_landscape_achievement' => [
                'name'        => 'Excellence & Achievement Award',
                'badge'       => 'Sapphire & Gold (Landscape A4)',
                'orientation' => 'landscape',
                'paper'       => 'A4',
                'desc'        => 'Modern sapphire & gold accents with diagonal geometric ribbons, suitable for sports, science, cultural, debate, and co-curricular accolades.',
            ],
            'cert_portrait_bonafide' => [
                'name'        => 'Official Bonafide / Study Certificate',
                'badge'       => 'Institutional Letterhead (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Standard official study certificate required by Passport Office, Banks, Embassies, and Scholarship Boards with student photo frame and verification seal.',
            ],
            'cert_landscape_madrasah' => [
                'name'        => 'Islamic Sanad / Hifz Award',
                'badge'       => 'Arabic Calligraphy Sanad (Landscape A4)',
                'orientation' => 'landscape',
                'paper'       => 'A4',
                'desc'        => 'Islamic Sanad / Quran & Hifz Completion Certificate with Arabic Bismillah calligraphy, ornate arabesque border, and recitation award citation.',
            ],
            'cert_portrait_conduct' => [
                'name'        => 'Character & Good Conduct Certificate',
                'badge'       => 'Moral Standing (Portrait A4)',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Formal institutional testimonial specifically verifying exemplary discipline, regular attendance, and moral character.',
            ],
            'cert_appreciation_honors' => [
                'name'        => 'Certificate of Appreciation',
                'badge'       => 'Heritage Filigree (Landscape A4)',
                'orientation' => 'landscape',
                'paper'       => 'A4',
                'desc'        => 'Certificate of Appreciation with golden filigree frame, centered crest medallion, and dual honors signatures.',
            ],
            'custom' => [
                'name'        => 'Custom Pre-Printed Stationery',
                'badge'       => 'Institutional Pre-Printed Paper',
                'orientation' => 'portrait',
                'paper'       => 'A4',
                'desc'        => 'Upload your institution\'s custom letterhead or pre-printed physical certificate background image.',
            ],
        ];
    }
}

if (!function_exists('dt_ensure_doc_settings_table')) {
    /**
     * Auto-migrates and heals document configuration tables (transfer_certificate_config, testimonial_settings, certificate_config).
     */
    function dt_ensure_doc_settings_table(PDO $pdo, string $table, string $default_style): void
    {
        $allowed_tables = ['transfer_certificate_config', 'testimonial_settings', 'certificate_config'];
        if (!in_array($table, $allowed_tables, true)) {
            throw new InvalidArgumentException('Invalid document settings table: ' . $table);
        }
        if (!preg_match('/^[a-z0-9_]{2,45}$/', $default_style)) {
            throw new InvalidArgumentException('Invalid default template style');
        }
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'dt_doc_cfg_' . $table)) {
            return;
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `{$table}` (
                id INT PRIMARY KEY DEFAULT 1,
                template_style VARCHAR(50) NOT NULL DEFAULT '{$default_style}',
                paper_size VARCHAR(10) NOT NULL DEFAULT 'A4',
                orientation VARCHAR(10) NOT NULL DEFAULT 'auto',
                color_mode VARCHAR(10) NOT NULL DEFAULT 'color',
                page_margin VARCHAR(10) NOT NULL DEFAULT 'normal',
                show_student_photo TINYINT(1) NOT NULL DEFAULT 1,
                show_qr_code TINYINT(1) NOT NULL DEFAULT 1,
                show_watermark TINYINT(1) NOT NULL DEFAULT 1,
                signature_count INT NOT NULL DEFAULT 2,
                custom_template_path VARCHAR(255) NULL,
                positions_json TEXT NULL,
                show_powered_by TINYINT(1) NOT NULL DEFAULT 1,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        try {
            $col_tpl = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'template_style'")->fetch();
            if ($col_tpl) {
                $tstr = strtolower((string) ($col_tpl['Type'] ?? ''));
                if (preg_match('/varchar\((\d+)\)/', $tstr, $m) && (int) $m[1] < 50) {
                    $pdo->exec("ALTER TABLE `{$table}` MODIFY COLUMN `template_style` VARCHAR(50) NOT NULL DEFAULT '{$default_style}'");
                }
            }
            $col_ori = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE 'orientation'")->fetch();
            if ($col_ori && stripos((string) ($col_ori['Type'] ?? ''), 'varchar(10)') === false) {
                $pdo->exec("ALTER TABLE `{$table}` MODIFY COLUMN `orientation` VARCHAR(10) NOT NULL DEFAULT 'auto'");
            }
        } catch (Throwable $e) {}

        $cols_needed = [
            'template_style'       => "VARCHAR(50) NOT NULL DEFAULT '{$default_style}'",
            'paper_size'           => "VARCHAR(10) NOT NULL DEFAULT 'A4'",
            'orientation'          => "VARCHAR(10) NOT NULL DEFAULT 'auto'",
            'color_mode'           => "VARCHAR(10) NOT NULL DEFAULT 'color'",
            'page_margin'          => "VARCHAR(10) NOT NULL DEFAULT 'normal'",
            'show_student_photo'   => "TINYINT(1) NOT NULL DEFAULT 1",
            'show_qr_code'         => "TINYINT(1) NOT NULL DEFAULT 1",
            'show_watermark'       => "TINYINT(1) NOT NULL DEFAULT 1",
            'signature_count'      => "INT NOT NULL DEFAULT 2",
            'custom_template_path' => "VARCHAR(255) NULL",
            'positions_json'       => "TEXT NULL",
            'show_powered_by'      => "TINYINT(1) NOT NULL DEFAULT 1",
        ];

        foreach ($cols_needed as $col => $def) {
            try {
                $check = $pdo->query("SHOW COLUMNS FROM `{$table}` LIKE '{$col}'")->fetch();
                if (!$check) {
                    $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$col}` {$def}");
                }
            } catch (Throwable $e) {}
        }

        if ((int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn() === 0) {
            $pdo->exec("INSERT INTO `{$table}` (id, template_style) VALUES (1, '{$default_style}')");
        }
    }
}
