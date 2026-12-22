<?php
// config/branding_policy.php - Per-tenant & per-surface "Powered by TechTeam" branding policy engine.
// Pure helper with zero master DB dependencies (safe inside ERP_ROLE=tenant isolated runtimes).

if (!function_exists('erp_branding_surfaces')) {
    function erp_branding_surfaces(): array
    {
        return [
            'admit_1full_modern' => [
                'label' => 'Admit Card — Template 2 (1-Page Modern & QR)',
                'group' => 'Admit Card',
                'desc'  => '১-পেজ আধুনিক অ্যাডমিট কার্ড (General ও Admission)',
            ],
            'admit_1full_classic' => [
                'label' => 'Admit Card — Template 1 (1-Page Classic Grid)',
                'group' => 'Admit Card',
                'desc'  => '১-পেজ ক্লাসিক অফিসিয়াল অ্যাডমিট কার্ড',
            ],
            'seat_plan' => [
                'label' => 'Exam Seat Plan (Admin ও Student)',
                'group' => 'Exam Seat Plan',
                'desc'  => 'পরীক্ষার সিট প্ল্যান কার্ড',
            ],
            'attendance_blank_sheet' => [
                'label' => 'Exam Attendance Blank Sheet',
                'group' => 'Result Reports',
                'desc'  => 'পরীক্ষার হাজিরা ব্ল্যাংক শিট',
            ],
            'marks_blank_sheet' => [
                'label' => 'Marks Entry Blank Sheet',
                'group' => 'Result Reports',
                'desc'  => 'নম্বর ফর্দ / মার্কস এন্ট্রি ব্ল্যাংক শিট',
            ],
            'report_card' => [
                'label' => 'Student Report Card / Marksheet',
                'group' => 'Result Reports',
                'desc'  => 'রিপোর্ট কার্ড / মার্কশিট প্রিন্ট',
            ],
            'certificate_suite' => [
                'label' => 'Testimonials, TC & Certificates',
                'group' => 'Certificates',
                'desc'  => 'টেস্টোমোনিয়াল, টিসি ও প্রত্যয়নপত্র',
            ],
            'id_card' => [
                'label' => 'Student & Employee ID Cards',
                'group' => 'ID Cards',
                'desc'  => 'আইডি কার্ড জেনারেটর',
            ],
            'money_receipt' => [
                'label' => 'Fee Money Receipt & Payslip',
                'group' => 'Finance & Payroll',
                'desc'  => 'মানি রিসিট ও পে-স্লিপ প্রিন্ট',
            ],
            'table_print' => [
                'label' => 'General Reports & Table Print Footer',
                'group' => 'Reports & Tables',
                'desc'  => 'সকল প্রিন্টযোগ্য রিপোর্ট ও টেবিলের নিচে Powered by TechTeam ফুটার',
            ],
            'public_website_footer' => [
                'label' => 'Public School Website Footer Credit & Agency Tooltip',
                'group' => 'Public Website',
                'desc'  => 'পাবলিক ওয়েবসাইটের ফুটারে Powered / Developed by TechTeamLead ও হোভার পপআপ কার্ড',
            ],
        ];
    }
}

if (!function_exists('erp_branding_policies')) {
    function erp_branding_policies(): array
    {
        return [
            'allow'     => 'Allow School Toggle (স্কুল অন/অফ করতে পারবে)',
            'force_on'  => 'Force ON (সবসময় দেখাবে — লকড)',
            'force_off' => 'Force OFF (বন্ধ / White-label)',
        ];
    }
}

if (!function_exists('erp_branding_valid_policy')) {
    function erp_branding_valid_policy(?string $policy): string
    {
        $p = trim((string) ($policy ?? ''));
        return in_array($p, ['allow', 'force_on', 'force_off'], true) ? $p : 'allow';
    }
}

if (!function_exists('erp_branding_decode_policy')) {
    function erp_branding_decode_policy($raw): array
    {
        $data = [];
        if (is_array($raw)) {
            $data = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $dec = json_decode($raw, true);
            if (is_array($dec)) {
                $data = $dec;
            }
        }
        $default = erp_branding_valid_policy(isset($data['default']) ? (string) $data['default'] : 'allow');
        $out = ['default' => $default];
        foreach (erp_branding_surfaces() as $key => $_meta) {
            $out[$key] = erp_branding_valid_policy(isset($data[$key]) ? (string) $data[$key] : $default);
        }
        return $out;
    }
}

if (!function_exists('erp_branding_encode_policy')) {
    function erp_branding_encode_policy(array $in): string
    {
        $default = erp_branding_valid_policy(isset($in['default']) ? (string) $in['default'] : 'allow');
        $out = ['default' => $default];
        foreach (erp_branding_surfaces() as $key => $_meta) {
            $out[$key] = erp_branding_valid_policy(isset($in[$key]) ? (string) $in[$key] : $default);
        }
        return (string) json_encode($out, JSON_UNESCAPED_UNICODE);
    }
}

if (!function_exists('erp_branding_surface_policy')) {
    function erp_branding_surface_policy(string $surface, ?array $tenant = null): string
    {
        $t = $tenant ?? (is_array($GLOBALS['tenant'] ?? null) ? $GLOBALS['tenant'] : null);
        $raw = is_array($t) ? ($t['branding_policy_json'] ?? ($t['branding_policy'] ?? null)) : null;
        $map = erp_branding_decode_policy($raw);
        return $map[$surface] ?? $map['default'] ?? 'allow';
    }
}

if (!function_exists('erp_branding_can_school_toggle')) {
    function erp_branding_can_school_toggle(string $surface, ?array $tenant = null): bool
    {
        return erp_branding_surface_policy($surface, $tenant) === 'allow';
    }
}

if (!function_exists('erp_branding_resolve_show')) {
    function erp_branding_resolve_show(string $surface, bool $school_pref = true, ?array $tenant = null): bool
    {
        $pol = erp_branding_surface_policy($surface, $tenant);
        if ($pol === 'force_on') {
            return true;
        }
        if ($pol === 'force_off') {
            return false;
        }
        return $school_pref;
    }
}

if (!function_exists('erp_branding_summary')) {
    function erp_branding_summary(array $policy_map): array
    {
        $surfaces = array_keys(erp_branding_surfaces());
        $total = count($surfaces);
        $counts = ['allow' => 0, 'force_on' => 0, 'force_off' => 0];
        foreach ($surfaces as $k) {
            $st = erp_branding_valid_policy(isset($policy_map[$k]) ? (string) $policy_map[$k] : ($policy_map['default'] ?? 'allow'));
            $counts[$st]++;
        }
        if ($counts['allow'] === $total) {
            return ['label' => 'All Allowed', 'badge' => 'bg-success'];
        }
        if ($counts['force_on'] === $total) {
            return ['label' => 'All Locked ON', 'badge' => 'bg-warning text-dark'];
        }
        if ($counts['force_off'] === $total) {
            return ['label' => 'White-label (OFF)', 'badge' => 'bg-info text-dark'];
        }
        $locked_cnt = $counts['force_on'] + $counts['force_off'];
        return ['label' => "Custom ({$locked_cnt}/{$total} Locked)", 'badge' => 'bg-primary'];
    }
}

if (!function_exists('erp_powered_by_css')) {
    /**
     * Emits idempotent CSS for responsive, stacked Powered by TechTeam footers across all print sizes.
     */
    function erp_powered_by_css(): string
    {
        static $emitted = false;
        if ($emitted) {
            return '';
        }
        $emitted = true;
        return '<style>
.erp-pow-wrap { display: block; width: 100%; box-sizing: border-box; font-family: Arial, "Noto Sans Bengali", sans-serif; break-inside: avoid; page-break-inside: avoid; }
.erp-pow-inner { display: inline-flex; flex-direction: column; line-height: 1.1; }
.erp-pow-top { display: inline-flex; align-items: center; gap: 4px; line-height: 1.1; }
.erp-pow-lbl { font-style: italic; color: #64748b; white-space: nowrap; }
.erp-pow-logo { display: inline-block; width: auto; height: 13px; vertical-align: middle; flex-shrink: 0; }
.erp-pow-url { display: block; font-weight: 600; color: #16285B; line-height: 1.15; margin-top: 1px; letter-spacing: 0.1px; }
.erp-pow-right { text-align: right; }
.erp-pow-right .erp-pow-inner { align-items: flex-end; text-align: right; }
.erp-pow-center { text-align: center; }
.erp-pow-center .erp-pow-inner { align-items: center; text-align: center; }
.erp-pow-left { text-align: left; }
.erp-pow-left .erp-pow-inner { align-items: flex-start; text-align: left; }
.erp-pow-border { border-top: 1px dashed #cbd5e1; padding-top: 4px; margin-top: 6px; }
.erp-pow-sz-full .erp-pow-lbl { font-size: 8.5px; }
.erp-pow-sz-full .erp-pow-logo { height: 13px; }
.erp-pow-sz-full .erp-pow-url { font-size: 8px; }
.erp-pow-sz-half .erp-pow-lbl { font-size: 7.2px; }
.erp-pow-sz-half .erp-pow-logo { height: 9.5px; }
.erp-pow-sz-half .erp-pow-url { font-size: 6.8px; }
.erp-pow-sz-split .erp-pow-lbl { font-size: 6.8px; }
.erp-pow-sz-split .erp-pow-logo { height: 8.5px; }
.erp-pow-sz-split .erp-pow-url { font-size: 6.5px; }
.erp-pow-sz-pos .erp-pow-lbl { font-size: 6.2px; }
.erp-pow-sz-pos .erp-pow-logo { height: 7.5px; }
.erp-pow-sz-pos .erp-pow-url { font-size: 6px; }
.erp-pow-sz-micro .erp-pow-lbl { font-size: 4.6pt; }
.erp-pow-sz-micro .erp-pow-logo { height: 6px; }
.erp-pow-sz-micro .erp-pow-url { font-size: 4.4pt; }
.erp-pow-print-only { display: none; }
@media print {
    .erp-pow-print-only { display: block !important; }
    .erp-pow-fixed-print {
        display: block !important;
        position: fixed !important;
        bottom: 0 !important;
        left: 0 !important;
        right: 0 !important;
        background: #ffffff !important;
        border-top: 1px solid #cbd5e1 !important;
        padding: 3px 2px 0 !important;
        margin: 0 !important;
        z-index: 9999 !important;
    }
}
</style>';
    }
}

if (!function_exists('erp_render_powered_by_block')) {
    /**
     * Renders responsive "Powered by [TechTeam]" with techteamlead.com always stacked underneath.
     * Enforces Master branding_policy_json white-label rules for the given surface.
     */
    function erp_render_powered_by_block(array $opts = []): string
    {
        $surface     = trim((string) ($opts['surface'] ?? 'report_card'));
        $school_pref = array_key_exists('school_pref', $opts) ? (bool) $opts['school_pref'] : true;
        if (!erp_branding_resolve_show($surface, $school_pref)) {
            return '';
        }

        $logo_prefix = (string) ($opts['logo_prefix'] ?? '../');
        if ($logo_prefix !== '' && substr($logo_prefix, -1) !== '/') {
            $logo_prefix .= '/';
        }

        $size_map = [
            'full'  => ['lbl' => '8.5px', 'img' => '13px',  'url' => '8px'],
            'half'  => ['lbl' => '7.2px', 'img' => '9.5px', 'url' => '6.8px'],
            'split' => ['lbl' => '6.8px', 'img' => '8.5px', 'url' => '6.5px'],
            'pos'   => ['lbl' => '6.2px', 'img' => '7.5px', 'url' => '6px'],
            'micro' => ['lbl' => '4.6pt', 'img' => '6px',   'url' => '4.4pt'],
        ];
        $size = strtolower(trim((string) ($opts['size'] ?? 'full')));
        if (!isset($size_map[$size])) {
            $size = 'full';
        }
        $sz = $size_map[$size];

        $align = strtolower(trim((string) ($opts['align'] ?? 'right')));
        if (!in_array($align, ['right', 'center', 'left'], true)) {
            $align = 'right';
        }
        $flex_align = $align === 'center' ? 'center' : ($align === 'left' ? 'flex-start' : 'flex-end');

        $border_top  = !empty($opts['border_top']);
        $fixed_print = !empty($opts['fixed_print']);
        $print_only  = !empty($opts['print_only']);
        $include_css = !array_key_exists('include_css', $opts) || !empty($opts['include_css']);
        $extra_class = trim((string) ($opts['class'] ?? ''));

        $site_url = trim((string) (getenv('ERP_AGENCY_URL') ?: 'https://techteamlead.com'));
        $site_host = (string) (parse_url($site_url, PHP_URL_HOST) ?: 'techteamlead.com');
        if ($site_host === '') {
            $site_host = 'techteamlead.com';
        }

        $esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $classes = [
            'erp-pow-wrap',
            'erp-pow-' . $align,
            'erp-pow-sz-' . $size,
        ];
        if ($border_top) {
            $classes[] = 'erp-pow-border';
        }
        if ($fixed_print) {
            $classes[] = 'erp-pow-fixed-print';
        }
        if ($print_only) {
            $classes[] = 'erp-pow-print-only';
        }
        if ($extra_class !== '') {
            $classes[] = $extra_class;
        }

        $wrap_style = 'text-align:' . $align . ';width:100%;box-sizing:border-box;';
        if ($border_top) {
            $wrap_style .= 'border-top:1px dashed #cbd5e1;padding-top:4px;margin-top:6px;';
        }

        $html = $include_css ? erp_powered_by_css() : '';
        $html .= '<div class="' . $esc(implode(' ', $classes)) . '" style="' . $esc($wrap_style) . '">'
            . '<div class="erp-pow-inner" style="display:inline-flex;flex-direction:column;align-items:' . $flex_align . ';text-align:' . $align . ';line-height:1.1;">'
            . '<div class="erp-pow-top" style="display:inline-flex;align-items:center;gap:4px;line-height:1.1;">'
            . '<span class="erp-pow-lbl" style="font-size:' . $sz['lbl'] . ';font-style:italic;color:#64748b;">Powered by</span>'
            . '<img class="erp-pow-logo" src="' . $esc($logo_prefix . 'assets/techteam-logo.svg') . '" alt="TechTeam" style="height:' . $sz['img'] . ';width:auto;display:inline-block;vertical-align:middle;">'
            . '</div>'
            . '<div class="erp-pow-url" style="font-size:' . $sz['url'] . ';font-weight:600;color:#16285B;line-height:1.15;margin-top:1px;">' . $esc($site_host) . '</div>'
            . '</div>'
            . '</div>';
        return $html;
    }
}

if (!function_exists('erp_mpdf_powered_footer_html')) {
    /**
     * Generates mPDF-compatible footer HTML with stacked techteamlead.com directly below Powered by TechTeam.
     */
    function erp_mpdf_powered_footer_html(string $left_text = '', string $surface = 'report_card', bool $school_pref = true): string
    {
        $esc = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $show_pow = erp_branding_resolve_show($surface, $school_pref);
        if (!$show_pow && trim($left_text) === '') {
            return '';
        }
        $right_cell = '';
        if ($show_pow) {
            $svg_path = str_replace('\\', '/', realpath(__DIR__ . '/../assets/techteam-logo.svg') ?: (__DIR__ . '/../assets/techteam-logo.svg'));
            $brand_mark = is_file($svg_path)
                ? '<img src="' . $esc($svg_path) . '" style="height:11px;width:auto;vertical-align:middle;" alt="TechTeam">'
                : '<span style="font-weight:700;color:#16285B;">TechTeam</span>';
            $right_cell = '<div style="font-size:7.5pt;color:#64748b;line-height:1.15;">'
                . '<span style="font-style:italic;">Powered by</span> ' . $brand_mark
                . '</div>'
                . '<div style="font-size:7pt;font-weight:bold;color:#16285B;line-height:1.15;margin-top:1px;">techteamlead.com</div>';
        }
        return '<table width="100%" style="border-top:1px solid #cbd5e1;padding-top:3px;font-family:freeserif,sans-serif;">'
            . '<tr>'
            . '<td style="text-align:left;font-size:7.5pt;color:#64748b;vertical-align:bottom;">' . $esc($left_text) . '</td>'
            . '<td style="text-align:right;vertical-align:bottom;">' . $right_cell . '</td>'
            . '</tr>'
            . '</table>';
    }
}
