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
        $p = preg_match('/^#[0-9a-fA-F]{3,8}$/', $primary) ? $primary : '#1e3a8a';
        $a = preg_match('/^#[0-9a-fA-F]{3,8}$/', $accent) ? $accent : '#b45309';
        return '<svg class="dt-guilloche-svg" viewBox="0 0 1000 1400" preserveAspectRatio="none" aria-hidden="true" style="position:absolute;inset:10px;width:calc(100% - 20px);height:calc(100% - 20px);pointer-events:none;z-index:0;">'
            . '<defs>'
            . '<pattern id="dtWaveH" width="40" height="16" patternUnits="userSpaceOnUse">'
            . '<path d="M0 8 Q10 0 20 8 T40 8" fill="none" stroke="' . $p . '" stroke-width="1.1" stroke-opacity="0.55"/>'
            . '<path d="M0 8 Q10 16 20 8 T40 8" fill="none" stroke="' . $a . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '</pattern>'
            . '<pattern id="dtWaveV" width="16" height="40" patternUnits="userSpaceOnUse">'
            . '<path d="M8 0 Q0 10 8 20 T8 40" fill="none" stroke="' . $p . '" stroke-width="1.1" stroke-opacity="0.55"/>'
            . '<path d="M8 0 Q16 10 8 20 T8 40" fill="none" stroke="' . $a . '" stroke-width="0.9" stroke-opacity="0.5"/>'
            . '</pattern>'
            . '</defs>'
            . '<rect x="2" y="2" width="996" height="1396" fill="none" stroke="' . $p . '" stroke-width="3"/>'
            . '<rect x="18" y="18" width="964" height="1364" fill="none" stroke="' . $a . '" stroke-width="1.5"/>'
            . '<rect x="2" y="2" width="996" height="16" fill="url(#dtWaveH)"/>'
            . '<rect x="2" y="1382" width="996" height="16" fill="url(#dtWaveH)"/>'
            . '<rect x="2" y="2" width="16" height="1396" fill="url(#dtWaveV)"/>'
            . '<rect x="982" y="2" width="16" height="1396" fill="url(#dtWaveV)"/>'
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
