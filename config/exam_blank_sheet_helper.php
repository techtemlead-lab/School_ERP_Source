<?php
// config/exam_blank_sheet_helper.php - Exam Attendance & Marks Entry Blank Sheets (4+4 BD Govt & Private Templates)
require_once __DIR__ . '/branding_policy.php';
require_once __DIR__ . '/seat_card_helper.php';

if (!function_exists('ebs_e')) {
    function ebs_e($v): string
    {
        return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('ebs_attendance_templates')) {
    function ebs_attendance_templates(): array
    {
        return [
            'govt_board' => [
                'name'  => 'Govt. / Board Official',
                'badge' => 'সরকারি / বোর্ড স্ট্যান্ডার্ড',
                'ori'   => 'portrait',
                'desc'  => 'রোল, আইডি, উত্তরপত্র/OMR সিরিয়াল, শিক্ষার্থী স্বাক্ষর, মন্তব্য ও হল সামারি বক্স',
            ],
            'single_student_diploma' => [
                'name'  => 'Single-Student Docket (CHSC / ডিপ্লোমা স্টাইল)',
                'badge' => '১ জন শিক্ষার্থী / পেজ',
                'ori'   => 'portrait',
                'desc'  => 'প্রতি পৃষ্ঠায় ১ জন শিক্ষার্থীর ছবি, বিষয়ভিত্তিক পরীক্ষার তারিখ, উত্তরপত্র নং ও শিক্ষার্থীর স্বাক্ষরসহ ডিপ্লোমা/বোর্ড স্ট্যান্ডার্ড হাজিরা ডকেট',
            ],
            'private_matrix' => [
                'name'  => 'Multi-Subject Matrix (ফটো ছাড়া)',
                'badge' => 'প্রাইভেট / ইংলিশ মিডিয়াম',
                'ori'   => 'landscape',
                'desc'  => 'Exam Routine থেকে অটো সব বিষয় ও তারিখ নিয়ে এক পাতায় পুরো পরীক্ষার হাজিরা শিট (ফটো ছাড়া)',
            ],
            'private_matrix_photo' => [
                'name'  => 'Multi-Subject Matrix (ফটোসহ)',
                'badge' => 'ক্যাডেট / ফটো ভেরিফিকেশন',
                'ori'   => 'landscape',
                'desc'  => 'শিক্ষার্থীর ছবিসহ Exam Routine-এর সব বিষয় ও তারিখ নিয়ে এক পাতায় মাল্টি-সাবজেক্ট হাজিরা শিট',
            ],
            'photo_verify' => [
                'name'  => 'Photo Verification Sheet',
                'badge' => 'ক্যাডেট / টপ প্রাইভেট স্টাইল',
                'ori'   => 'portrait',
                'desc'  => 'প্রতিটি শিক্ষার্থীর ছবিসহ প্রক্সি-প্রতিরোধী প্রিমিয়াম হাজিরা শিট',
            ],
            'compact_clean' => [
                'name'  => 'Compact Eco Print',
                'badge' => 'কমপ্যাক্ট ও কালি-সাশ্রয়ী',
                'ori'   => 'portrait',
                'desc'  => 'প্রতি A4 পাতায় ৩৫–৪০ জন শিক্ষার্থীর সাশ্রয়ী ও পরিচ্ছন্ন হাজিরা শিট',
            ],
        ];
    }
}

if (!function_exists('ebs_marks_templates')) {
    function ebs_marks_templates(): array
    {
        return [
            'nctb_board' => [
                'name'  => 'NCTB / Board Breakdown',
                'badge' => 'সরকারি / বোর্ড স্ট্যান্ডার্ড',
                'ori'   => 'portrait',
                'desc'  => 'CQ / Written, MCQ, Practical / CA, Total ও Grade কলামসহ পূর্ণাঙ্গ নম্বর ফর্দ',
            ],
            'private_ca' => [
                'name'  => 'Private / Continuous Assessment',
                'badge' => 'প্রাইভেট / ইংলিশ মিডিয়াম',
                'ori'   => 'portrait',
                'desc'  => 'CT / SBA, Written, Oral / Practical ও Total কলামসহ আধুনিক ফরম্যাট',
            ],
            'formative_oral_monthly' => [
                'name'  => 'Formative / Written / Oral / Monthly',
                'badge' => 'স্কুল স্ট্যান্ডার্ড (No MCQ)',
                'ori'   => 'portrait',
                'desc'  => 'Formative, Written, Oral, Monthly ও Total কলামসহ নম্বর ফর্দ (MCQ ছাড়া)',
            ],
            'custom_columns' => [
                'name'  => 'Custom Selectable Columns (পছন্দমতো কলাম)',
                'badge' => 'চেকমার্ক অনুযায়ী কলাম',
                'ori'   => 'portrait',
                'desc'  => 'চেকমার্ক দিয়ে পছন্দমতো কলাম (Formative, Written, Oral, Monthly, MCQ, Practical, Total, Words, Grade, Remarks) নির্বাচন করুন',
            ],
            'main_words' => [
                'name'  => 'Official Mark Foil (Figure & Words)',
                'badge' => 'অঙ্কে ও কথায় নম্বর ফর্দ',
                'ori'   => 'portrait',
                'desc'  => 'প্রাপ্ত নম্বর অঙ্কে (In Figure) ও কথায় (In Words) লেখার নিরাপদ অফিশিয়াল ফর্দ',
            ],
            'dual_compact' => [
                'name'  => 'Dual-Column High Capacity',
                'badge' => '২-কলাম সাশ্রয়ী (৫০+ শিক্ষার্থী)',
                'ori'   => 'portrait',
                'desc'  => 'পাশাপাশি ২ কলামে বড় ক্লাসের ৫০+ শিক্ষার্থীর নম্বর এন্ট্রি এক পাতায়',
            ],
        ];
    }
}

if (!function_exists('ebs_marks_column_catalog')) {
    function ebs_marks_column_catalog(?PDO $pdo = null, int $session_id = 0): array
    {
        $cols = [
            'formative' => ['label' => 'Formative',      'width' => '72px'],
            'written'   => ['label' => 'Written',        'width' => '76px'],
            'oral'      => ['label' => 'Oral',           'width' => '68px'],
            'monthly'   => ['label' => 'Monthly',        'width' => '70px'],
            'mcq'       => ['label' => 'MCQ',            'width' => '64px'],
            'practical' => ['label' => 'Practical / CA', 'width' => '78px'],
            'ct_sba'    => ['label' => 'CT / SBA',       'width' => '70px'],
            'total'     => ['label' => 'Total',          'width' => '76px'],
            'in_words'  => ['label' => 'In Words',       'width' => '145px'],
            'grade'     => ['label' => 'Grade',          'width' => '62px'],
            'remarks'   => ['label' => 'Remarks',        'width' => '76px'],
        ];
        if ($pdo instanceof PDO && $session_id > 0) {
            try {
                $st = $pdo->prepare("SELECT id, part_name, COALESCE(NULLIF(part_short_name, ''), part_name) AS short_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC, id ASC");
                $st->execute([$session_id]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $ep) {
                    $pn = strtolower(trim((string) ($ep['part_name'] ?? '')));
                    $ps = strtolower(trim((string) ($ep['short_name'] ?? '')));
                    $matched = false;
                    foreach ([$pn, $ps] as $s) {
                        if ($s === '') { continue; }
                        if (str_contains($s, 'formative') || $s === 'ca' || $s === 'sba' || str_contains($s, 'written') || $s === 'cq'
                            || str_contains($s, 'oral') || str_contains($s, 'viva') || str_contains($s, 'monthly')
                            || str_contains($s, 'mcq') || str_contains($s, 'practical') || $s === 'prac'
                            || preg_match('/\bct\b/', $s) || str_contains($s, 'tutorial') || str_contains($s, 'assignment')) {
                            $matched = true;
                            break;
                        }
                    }
                    if (!$matched && trim((string) $ep['part_name']) !== '') {
                        $cols['part_' . (int) $ep['id']] = ['label' => trim((string) $ep['part_name']), 'width' => '74px'];
                    }
                }
            } catch (Throwable $e) {}
            try {
                if ($pdo->query("SHOW TABLES LIKE 'result_v2_components'")->fetchColumn()) {
                    $vc = $pdo->prepare("SELECT comp_key, label_en, linked_part_id FROM result_v2_components WHERE session_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
                    $vc->execute([$session_id]);
                    foreach ($vc->fetchAll(PDO::FETCH_ASSOC) as $c) {
                        $ckey = trim((string) ($c['comp_key'] ?? ''));
                        $clab = trim((string) ($c['label_en'] ?? ''));
                        $lpid = (int) ($c['linked_part_id'] ?? 0);
                        if ($ckey === '' || $clab === '') continue;
                        $low = strtolower($clab);
                        if (str_contains($low, 'formative') || str_contains($low, 'written') || str_contains($low, 'oral')
                            || str_contains($low, 'monthly') || str_contains($low, 'mcq') || str_contains($low, 'practical')
                            || $ckey === 'ct_sba' || $ckey === 'exam_mark') {
                            continue;
                        }
                        if ($lpid > 0 && isset($cols['part_' . $lpid])) continue;
                        $cols['comp_' . $ckey] = ['label' => $clab, 'width' => '74px'];
                    }
                }
            } catch (Throwable $e) {}
        }
        return $cols;
    }
}

if (!function_exists('ebs_default_marks_columns')) {
    function ebs_default_marks_columns(): array
    {
        return ['formative', 'written', 'oral', 'monthly', 'total'];
    }
}

if (!function_exists('ebs_normalize_marks_columns')) {
    function ebs_normalize_marks_columns($raw, array $catalog): array
    {
        if (!is_array($raw)) {
            return ebs_default_marks_columns();
        }
        $out = [];
        $seen = [];
        foreach ($raw as $k) {
            $key = trim((string) $k);
            if ($key !== '' && isset($catalog[$key]) && !isset($seen[$key])) {
                $seen[$key] = true;
                $out[] = $key;
            }
        }
        return $out ?: ['total'];
    }
}

if (!function_exists('ebs_date_formats')) {
    function ebs_date_formats(): array
    {
        return [
            'd M Y' => '29 Nov 2026 (টেক্সট / টেক্সট ফরম্যাট)',
            'd/m/Y' => '29/11/2026 (স্লাশ / দিন-মাস-বছর)',
            'd-m-Y' => '29-11-2026 (হাইফেন / দিন-মাস-বছর)',
            'Y-m-d' => '2026-11-29 (আইএসও / বছর-মাস-দিন)',
        ];
    }
}

if (!function_exists('ebs_format_date')) {
    function ebs_format_date(?string $raw, string $format = 'd M Y'): string
    {
        $raw = trim((string) ($raw ?? ''));
        if ($raw === '' || $raw === '0000-00-00') { return ''; }
        $ts = strtotime($raw);
        if ($ts === false) {
            $d = DateTime::createFromFormat('d/m/Y', $raw)
                ?: DateTime::createFromFormat('d-m-Y', $raw)
                ?: DateTime::createFromFormat('Y-m-d', $raw)
                ?: DateTime::createFromFormat('d M Y', $raw);
            if ($d) { $ts = $d->getTimestamp(); }
            else { return $raw; }
        }
        $valid = ['d M Y', 'd/m/Y', 'd-m-Y', 'Y-m-d'];
        if (!in_array($format, $valid, true)) { $format = 'd M Y'; }
        return date($format, $ts);
    }
}

if (!function_exists('ebs_blank_date_slot')) {
    function ebs_blank_date_slot(string $format = 'd M Y'): string
    {
        switch ($format) {
            case 'd/m/Y': return '___/___/20___';
            case 'd-m-Y': return '___-___-20___';
            case 'Y-m-d': return '20___-___-___';
            default:      return '___ / ___ / 20___';
        }
    }
}

if (!function_exists('ebs_resolve_institute')) {
    function ebs_resolve_institute(PDO $pdo, array $institute, ?array $branch, ?int $branch_id): array
    {
        $S = ac_load_settings($pdo, $branch_id, 'general');
        $br = is_array($branch) ? $branch : [];

        $inst_name = trim((string) ($S['custom_institute_name'] ?? ''))
            ?: (trim((string) ($br['branch_name'] ?? '')) ?: trim((string) ($institute['institute_name'] ?? 'School Name')));

        $custom_slogan = trim((string) ($S['custom_slogan'] ?? ''));
        $slogan = $custom_slogan !== '' ? $custom_slogan : trim((string) ($institute['slogan'] ?? ''));

        $custom_logo = trim((string) ($S['logo_path'] ?? ''));
        $logo = ac_asset_url($custom_logo !== '' ? $custom_logo : ($institute['logo_path'] ?? ''));

        $br_addr_parts = array_filter([
            trim((string) ($br['address'] ?? '')),
            trim((string) ($br['city'] ?? '')),
        ], static fn($v) => $v !== '');
        $br_addr = implode(', ', $br_addr_parts);
        $br_zip = trim((string) ($br['zip_code'] ?? ''));
        if ($br_addr !== '' && $br_zip !== '') {
            $br_addr .= '-' . $br_zip;
        }
        $custom_addr = trim((string) ($S['custom_address'] ?? ''));
        $address = $custom_addr !== '' ? $custom_addr : $br_addr;
        if (!isset($S['address_english_only']) || !empty($S['address_english_only'])) {
            $address = ac_address_to_english($address);
        }

        $phone_raw = trim((string) ($S['custom_phone'] ?? ''))
            ?: (trim((string) ($br['phone'] ?? '')) ?: trim((string) ($institute['phone_number'] ?? '')));
        $phone = ac_format_phone($phone_raw);

        $email = trim((string) ($S['custom_email'] ?? ''))
            ?: (trim((string) ($br['email'] ?? '')) ?: trim((string) ($institute['email'] ?? '')));

        $web_raw = trim((string) ($S['custom_website'] ?? '')) ?: trim((string) ($institute['website'] ?? ''));
        $website = ac_format_website($web_raw);

        $eiin = trim((string) ($S['custom_eiin'] ?? '')) ?: trim((string) ($institute['eiin_no'] ?? ''));

        $principal_label = trim((string) ($S['sig_principal_label'] ?? ''));
        if ($principal_label === '') {
            try {
                $ers = $pdo->query("SELECT right_signature FROM exam_result_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
                $principal_label = trim((string) ($ers['right_signature'] ?? ''));
            } catch (Throwable $e) {
                $principal_label = '';
            }
        }
        if ($principal_label === '') {
            $principal_label = 'Principal / Exam Controller';
        }

        return [
            'name'            => $inst_name,
            'slogan'          => $slogan,
            'slogan_position' => (($S['slogan_position'] ?? 'below') === 'above') ? 'above' : 'below',
            'logo'            => $logo,
            'address'         => $address,
            'phone'           => $phone,
            'email'           => $email,
            'website'         => $website,
            'eiin'            => $eiin,
            'principal_label' => $principal_label,
        ];
    }
}

if (!function_exists('ebs_picker_css')) {
    function ebs_picker_css(): string
    {
        return <<<'CSS'
<style>
.ebs-tpl-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; }
.ebs-tpl-opt { position: relative; display: block; margin: 0; cursor: pointer; }
.ebs-tpl-opt input[type="radio"] { position: absolute; opacity: 0; pointer-events: none; }
.ebs-tpl-card {
    border: 1.5px solid #cbd5e1; border-radius: 10px; padding: 11px 13px; background: #fff;
    height: 100%; transition: all .15s ease; display: flex; flex-direction: column; gap: 4px;
}
.ebs-tpl-opt:hover .ebs-tpl-card { border-color: #3b82f6; background: #f8fafc; }
.ebs-tpl-opt input[type="radio"]:checked + .ebs-tpl-card {
    border-color: #1e3a8a; background: #eff6ff; box-shadow: 0 0 0 2px rgba(30, 58, 138, 0.16);
}
.ebs-tpl-title { font-weight: 700; font-size: 13.5px; color: #0f172a; display: flex; justify-content: space-between; align-items: center; gap: 6px; }
.ebs-tpl-badge { display: inline-block; font-size: 10.5px; font-weight: 600; color: #1e3a8a; background: #dbeafe; border-radius: 999px; padding: 1px 8px; width: fit-content; }
.ebs-tpl-desc { font-size: 11.5px; color: #475569; line-height: 1.35; margin-top: 2px; }
</style>
CSS;
    }
}

if (!function_exists('ebs_css')) {
    function ebs_css(string $paper = 'A4', string $ori = 'portrait'): string
    {
        $p = in_array($paper, ['A4', 'Legal', 'Letter'], true) ? $paper : 'A4';
        $o = ($ori === 'landscape') ? 'landscape' : 'portrait';
        $max_w = ($o === 'landscape')
            ? ($p === 'Legal' ? '355mm' : ($p === 'Letter' ? '279mm' : '297mm'))
            : ($p === 'Legal' ? '216mm' : ($p === 'Letter' ? '216mm' : '210mm'));

        return '<style>'
            . '@page { size: ' . $p . ' ' . $o . '; margin: 8mm 10mm 14mm 10mm; }'
            . <<<'CSS'
@media print {
    .no-print, .sidebar, .sticky-top-area, .top-navbar, .breadcrumb-bar, footer, .sidebar-overlay { display: none !important; }
    html, body { background: #fff !important; margin: 0 !important; padding: 0 !important; height: auto !important; overflow: visible !important; }
    .main-wrapper, .main-wrapper.expanded { margin-left: 0 !important; width: 100% !important; min-height: 0 !important; padding: 0 !important; }
    .content-body { padding: 0 !important; margin: 0 !important; }
    * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .ebs-sheet {
        display: block !important; max-width: 100% !important; width: 100% !important; margin: 0 !important;
        padding: 0 !important; border: none !important; box-shadow: none !important; border-radius: 0 !important;
        min-height: 0 !important; height: auto !important;
        page-break-after: always !important; break-after: page !important;
        box-sizing: border-box !important;
    }
    .ebs-sheet:last-child { page-break-after: auto !important; break-after: auto !important; }
    .ebs-tbl { width: 100% !important; page-break-inside: auto !important; break-inside: auto !important; }
    .ebs-tbl thead { display: table-header-group !important; }
    .ebs-tbl tr { break-inside: avoid !important; page-break-inside: avoid !important; }
    .ebs-bottom-block { margin-top: 12px !important; padding-bottom: 14mm !important; break-inside: avoid !important; page-break-inside: avoid !important; width: 100% !important; }
    .ebs-summary-box, .ebs-sig-grid { break-inside: avoid; page-break-inside: avoid; }
    .ebs-foot {
        position: fixed !important; bottom: 0 !important; left: 0 !important; right: 0 !important;
        background: #fff !important; border-top: 1px solid #cbd5e1 !important;
        padding-top: 4px !important; z-index: 50 !important;
        break-inside: avoid; page-break-inside: avoid;
    }
    .ebs-sheet ~ .ebs-sheet .ebs-foot { display: none !important; }
}
.ebs-sheet {
    background: #fff; border: 1px solid #cbd5e1; border-radius: 8px; padding: 16px 20px 14px;
    margin: 0 auto 24px; box-shadow: 0 4px 18px rgba(15, 23, 42, 0.08);
    font-family: 'Segoe UI', 'Noto Sans Bengali', Arial, sans-serif; color: #111827; box-sizing: border-box;
    display: block; min-height: 0;
}
.ebs-sheet-content { display: block; width: 100%; }
.ebs-bottom-block { margin-top: 14px; width: 100%; }
.ebs-head {
    display: flex; align-items: center; gap: 12px; padding-bottom: 7px;
    border-bottom: 2px solid #1e3a8a; margin-bottom: 8px;
}
.ebs-logo { width: 56px; height: 56px; flex: 0 0 56px; display: flex; align-items: center; justify-content: center; overflow: hidden; }
.ebs-logo img { max-width: 100%; max-height: 100%; object-fit: contain; }
.ebs-logo span {
    width: 48px; height: 48px; border-radius: 50%; border: 2px solid #1e3a8a; color: #1e3a8a;
    font-weight: 800; font-size: 20px; display: flex; align-items: center; justify-content: center;
}
.ebs-inst { flex: 1; min-width: 0; text-align: center; }
.ebs-inst-name { font-size: 18.5px; font-weight: 800; color: #0f172a; line-height: 1.2; }
.ebs-inst-slogan { font-size: 10.5px; font-style: italic; color: #475569; line-height: 1.25; }
.ebs-inst-addr { font-size: 10.5px; color: #334155; margin-top: 1px; line-height: 1.25; }
.ebs-inst-contact { font-size: 10px; color: #1e293b; margin-top: 1px; }
.ebs-head-side { flex: 0 0 92px; text-align: right; font-size: 9.5px; color: #334155; line-height: 1.3; }
.ebs-eiin-pill {
    display: inline-block; border: 1px solid #cbd5e1; background: #f8fafc;
    border-radius: 4px; padding: 3px 6px; font-weight: 700; color: #1e3a8a; font-size: 9.5px;
}
.ebs-banner-wrap { text-align: center; margin: 5px 0 7px; }
.ebs-banner {
    display: inline-block; background: #1e3a8a; color: #fff; font-weight: 800;
    font-size: 12.5px; letter-spacing: .3px; padding: 4px 18px; border-radius: 4px; text-transform: uppercase;
}
.ebs-tpl-govt_board .ebs-banner,
.ebs-tpl-nctb_board .ebs-banner,
.ebs-tpl-main_words .ebs-banner {
    background: #f8fafc; color: #0f172a; border: 1.6px solid #1e293b; border-radius: 2px;
}
.ebs-meta-grid {
    display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 4px 14px;
    background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 4px;
    padding: 5px 12px; margin-bottom: 9px; font-size: 11px;
}
.ebs-meta-item { white-space: nowrap; line-height: 1.35; }
.ebs-meta-item span { color: #475569; font-weight: 600; }
.ebs-meta-item strong { color: #0f172a; }
.ebs-tbl { width: 100%; border-collapse: collapse; font-size: 11.5px; background: #fff; margin-bottom: 10px; }
.ebs-tbl th, .ebs-tbl td { border: 1px solid #64748b; padding: 6px 7px; vertical-align: middle; line-height: 1.3; }
.ebs-tbl thead th { background: #e2e8f0; color: #0f172a; font-weight: 700; text-align: center; font-size: 11.5px; padding: 7px 6px; }
.ebs-tbl tbody tr:nth-child(even) td { background: #fafafa; }
.ebs-tbl tbody tr td { height: 28px; }
.ebs-tc { text-align: center; }
.ebs-tr { text-align: right; }
.ebs-sign-box { height: 28px; }
.ebs-photo {
    width: 32px; height: 38px; object-fit: cover; border: 1px solid #94a3b8; border-radius: 3px;
    display: inline-block; vertical-align: middle; background: #f8fafc;
}
.ebs-photo-empty {
    width: 32px; height: 38px; border: 1px dashed #cbd5e1; border-radius: 3px; display: inline-flex;
    align-items: center; justify-content: center; font-size: 8px; color: #94a3b8; background: #f8fafc;
}
.ebs-tpl-compact_clean .ebs-tbl th,
.ebs-tpl-compact_clean .ebs-tbl td { padding: 3.5px 5px; font-size: 10.5px; }
.ebs-tpl-compact_clean .ebs-tbl tbody tr td { height: 22px; }
.ebs-tpl-compact_clean .ebs-sign-box { height: 20px; }

/* Multi-subject Matrix Styling (Clean, Legible Font, Compact Vertical Density) */
.ebs-tpl-private_matrix .ebs-tbl th,
.ebs-tpl-private_matrix .ebs-tbl td { padding: 5px 4.5px; font-size: 10.5px; }
.ebs-tpl-private_matrix_photo .ebs-tbl th,
.ebs-tpl-private_matrix_photo .ebs-tbl td { padding: 4px 4px; font-size: 10px; }
.ebs-tpl-private_matrix .ebs-tbl tbody tr td { height: 27px; }
.ebs-tpl-private_matrix_photo .ebs-tbl tbody tr td { height: 26px; }
.ebs-tpl-private_matrix_photo .ebs-photo { width: 28px; height: 34px; }
.ebs-tpl-private_matrix_photo .ebs-photo-empty { width: 28px; height: 34px; font-size: 7.5px; }
.ebs-tbl-scroll { overflow-x: auto; width: 100%; }
.ebs-mat-table { table-layout: fixed; width: 100%; }
.ebs-mat-table th, .ebs-mat-table td { word-break: break-word; overflow-wrap: anywhere; }
.ebs-mat-sub-name { font-weight: 700; line-height: 1.18; font-size: 10.2px; }
.ebs-mat-sub-date { font-weight: 600; font-size: 8.5px; color: #1e3a8a; margin-top: 2px; line-height: 1.1; }
.ebs-mat-dense .ebs-mat-table th,
.ebs-mat-dense .ebs-mat-table td { padding: 4.8px 3.5px; font-size: 10px; }
.ebs-mat-dense .ebs-mat-sub-name { font-size: 9.5px; }
.ebs-mat-dense .ebs-mat-sub-date { font-size: 8px; }
.ebs-mat-ultra .ebs-mat-table th,
.ebs-mat-ultra .ebs-mat-table td { padding: 4px 2.5px; font-size: 9.5px; }
.ebs-mat-ultra .ebs-mat-sub-name { font-size: 8.8px; }
.ebs-mat-ultra .ebs-mat-sub-date { font-size: 7.5px; }
.ebs-mat-ultra .ebs-photo { width: 26px; height: 31px; }
.ebs-mat-ultra .ebs-photo-empty { width: 26px; height: 31px; font-size: 7px; }

/* Single-Student Diploma Docket Styling */
.ebs-docket-card {
    display: flex; gap: 14px; align-items: stretch; margin-bottom: 11px;
    background: #f8fafc; border: 1.5px solid #cbd5e1; border-radius: 6px; padding: 10px 14px;
}
.ebs-docket-info { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 6px; justify-content: center; }
.ebs-docket-row { display: flex; flex-wrap: wrap; gap: 6px 16px; align-items: center; }
.ebs-docket-field { font-size: 11.5px; line-height: 1.35; white-space: nowrap; }
.ebs-docket-lbl { color: #475569; font-weight: 600; }
.ebs-docket-val { color: #0f172a; font-weight: 700; }
.ebs-docket-photo-box { flex: 0 0 80px; display: flex; align-items: center; justify-content: center; }
.ebs-docket-photo { width: 74px; height: 90px; object-fit: cover; border: 1.5px solid #94a3b8; border-radius: 4px; background: #fff; }
.ebs-docket-photo-empty {
    width: 74px; height: 90px; border: 1.5px dashed #94a3b8; border-radius: 4px; background: #fff;
    display: flex; align-items: center; justify-content: center; text-align: center;
    font-size: 9px; color: #64748b; font-weight: 600; line-height: 1.25;
}
.ebs-docket-table { margin-bottom: 10px; font-size: 11.5px; }
.ebs-docket-table th { font-size: 11px; padding: 6px 5px; }
.ebs-docket-table td { padding: 6px 5px; height: 28px; }
.ebs-docket-instructions {
    border: 1px solid #cbd5e1; background: #f8fafc; border-radius: 4px; padding: 7px 10px;
    font-size: 10px; color: #1e293b; margin-top: 6px; margin-bottom: 12px;
}

.ebs-page-break { page-break-after: always; break-after: page; }
@media print { .ebs-tbl-scroll { overflow: visible !important; } }
.ebs-dual-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; align-items: start; margin-bottom: 10px; }
.ebs-dual-grid .ebs-tbl { margin-bottom: 0; font-size: 10.5px; }
.ebs-dual-grid .ebs-tbl th,
.ebs-dual-grid .ebs-tbl td { padding: 4px 5px; }

.ebs-summary-box {
    display: flex; flex-wrap: wrap; gap: 8px 18px; align-items: center;
    background: #f8fafc; border: 1px solid #94a3b8; border-radius: 4px;
    padding: 6px 12px; margin-bottom: 16px; font-size: 11px;
}
.ebs-sum-line { display: inline-flex; align-items: center; gap: 6px; }
.ebs-fill-blank { display: inline-block; min-width: 56px; border-bottom: 1px dashed #475569; height: 13px; }
.ebs-sig-grid { display: grid; gap: 24px; margin-top: 14px; margin-bottom: 10px; align-items: end; }
.ebs-sig-grid.cols-2 { grid-template-columns: repeat(2, 1fr); }
.ebs-sig-grid.cols-3 { grid-template-columns: repeat(3, 1fr); }
.ebs-sig-item { text-align: center; font-size: 11px; color: #1e293b; }
.ebs-sig-line { border-top: 1.2px solid #111827; padding-top: 4px; font-weight: 700; margin-top: 54px; }
.ebs-sig-sub { font-size: 9.5px; color: #475569; margin-top: 1px; }
.ebs-foot {
    border-top: 1px solid #cbd5e1; padding-top: 5px; margin-top: 6px;
    display: flex; justify-content: space-between; align-items: flex-end; gap: 10px; font-size: 9.5px; color: #475569;
}
.ebs-foot-right { text-align: right; line-height: 1.1; }
.ebs-pow-lbl { font-size: 7.5px; font-style: italic; color: #64748b; }
.ebs-pow-logo { height: 14px; width: auto; display: block; margin: 1px 0 1px auto; }
.ebs-pow-url { font-size: 8px; font-weight: 600; color: #16285B; }

/* Grayscale B&W print mode */
.ebs-sheet.ebs-gray img { filter: grayscale(100%); -webkit-filter: grayscale(100%); }
.ebs-sheet.ebs-gray .ebs-head { border-bottom-color: #111827 !important; }
.ebs-sheet.ebs-gray .ebs-logo span,
.ebs-sheet.ebs-gray .ebs-eiin-pill,
.ebs-sheet.ebs-gray .ebs-pow-url { color: #111827 !important; border-color: #111827 !important; }
.ebs-sheet.ebs-gray .ebs-banner { background: #f3f4f6 !important; color: #111827 !important; border: 1.5px solid #111827 !important; }
.ebs-sheet.ebs-gray .ebs-tbl thead th { background: #e5e7eb !important; color: #111827 !important; }
.ebs-sheet.ebs-gray .ebs-tbl th,
.ebs-sheet.ebs-gray .ebs-tbl td { border-color: #374151 !important; }
</style>
CSS
            . '<style>.ebs-sheet { max-width: ' . $max_w . '; }</style>';
    }
}

if (!function_exists('ebs_render_header')) {
    function ebs_render_header(array $inst, string $badge_title, array $meta_items): string
    {
        $contact = [];
        if ($inst['phone'] !== '') { $contact[] = 'Phone: ' . ebs_e($inst['phone']); }
        if ($inst['email'] !== '') { $contact[] = 'Email: ' . ebs_e($inst['email']); }
        if ($inst['website'] !== '') { $contact[] = 'Web: ' . ebs_e($inst['website']); }
        $slogan_above = (($inst['slogan_position'] ?? 'below') === 'above');

        ob_start(); ?>
        <div class="ebs-head">
            <div class="ebs-logo">
                <?php if ($inst['logo'] !== ''): ?>
                    <img src="<?php echo ebs_e($inst['logo']); ?>" alt="Logo">
                <?php else: ?>
                    <span><?php echo ebs_e(mb_substr($inst['name'] !== '' ? $inst['name'] : 'S', 0, 1)); ?></span>
                <?php endif; ?>
            </div>
            <div class="ebs-inst">
                <?php if ($slogan_above && $inst['slogan'] !== ''): ?><div class="ebs-inst-slogan"><?php echo ebs_e($inst['slogan']); ?></div><?php endif; ?>
                <div class="ebs-inst-name"><?php echo ebs_e($inst['name']); ?></div>
                <?php if (!$slogan_above && $inst['slogan'] !== ''): ?><div class="ebs-inst-slogan"><?php echo ebs_e($inst['slogan']); ?></div><?php endif; ?>
                <?php if ($inst['address'] !== ''): ?><div class="ebs-inst-addr"><?php echo ebs_e($inst['address']); ?></div><?php endif; ?>
                <?php if ($contact): ?><div class="ebs-inst-contact"><?php echo implode(' &nbsp;|&nbsp; ', $contact); ?></div><?php endif; ?>
            </div>
            <div class="ebs-head-side">
                <?php if ($inst['eiin'] !== ''): ?>
                    <div class="ebs-eiin-pill">EIIN: <?php echo ebs_e($inst['eiin']); ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="ebs-banner-wrap"><span class="ebs-banner"><?php echo ebs_e($badge_title); ?></span></div>
        <div class="ebs-meta-grid">
            <?php foreach ($meta_items as [$mlbl, $mval]): ?>
                <div class="ebs-meta-item"><span><?php echo ebs_e($mlbl); ?>:</span> <strong><?php echo ebs_e($mval); ?></strong></div>
            <?php endforeach; ?>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('ebs_render_footer')) {
    function ebs_render_footer(array $inst, bool $show_powered, string $surface = 'marks_blank_sheet'): string
    {
        ob_start(); ?>
        <div class="ebs-foot">
            <div>
                <div>Printing Date: <strong><?php echo date('d-m-Y'); ?></strong></div>
                <?php if ($inst['name'] !== ''): ?>
                    <div style="font-style:italic;">Official Exam Document &bull; <?php echo ebs_e($inst['name']); ?></div>
                <?php endif; ?>
            </div>
            <div style="flex:1;">
                <?php echo erp_render_powered_by_block(['surface' => $surface, 'school_pref' => $show_powered, 'size' => 'full']); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}

if (!function_exists('ebs_render_attendance_sheet')) {
    /**
     * Renders any of the 6 Attendance Blank Sheet templates:
     * `govt_board`, `single_student_diploma`, `private_matrix`, `private_matrix_photo`, `photo_verify`, `compact_clean`.
     */
    function ebs_render_attendance_sheet(array $ctx): string
    {
        $tpls = ebs_attendance_templates();
        $tpl = isset($tpls[$ctx['template'] ?? '']) ? (string) $ctx['template'] : 'govt_board';
        $inst = $ctx['inst'];
        $students = is_array($ctx['students'] ?? null) ? $ctx['students'] : [];
        $routine_cols = is_array($ctx['routine_cols'] ?? null) ? $ctx['routine_cols'] : [];
        $gray_cls = (($ctx['color_mode'] ?? 'color') === 'grayscale') ? ' ebs-gray' : '';
        $show_powered = erp_branding_resolve_show('attendance_blank_sheet', !array_key_exists('show_powered_by', $ctx) || !empty($ctx['show_powered_by']));

        $meta = [
            ['Session', $ctx['session_name'] ?? '-'],
            ['Class',   $ctx['class_name'] ?? '-'],
            ['Shift',   $ctx['shift_name'] ?? '-'],
            ['Section', $ctx['section_name'] ?? '-'],
        ];
        if (!empty($ctx['group_name'])) { $meta[] = ['Group', $ctx['group_name']]; }
        if (!empty($ctx['room_no']))    { $meta[] = ['Room / Hall', $ctx['room_no']]; }
        $date_fmt = (string) ($ctx['date_format'] ?? 'd M Y');
        $is_matrix = ($tpl === 'private_matrix' || $tpl === 'private_matrix_photo');
        $is_diploma = ($tpl === 'single_student_diploma');

        if (!$is_matrix && !$is_diploma) {
            $sub_lbl = !empty($ctx['subject_name'])
                ? ($ctx['subject_name'] . (!empty($ctx['subject_code']) ? ' (' . $ctx['subject_code'] . ')' : ''))
                : '______________________';
            $meta[] = ['Subject', $sub_lbl];
            $meta[] = ['Exam Date', !empty($ctx['exam_date']) ? ebs_format_date($ctx['exam_date'], $date_fmt) : ebs_blank_date_slot($date_fmt)];
        }

        $title = 'Exam Attendance Blank Sheet : ' . ($ctx['term_name'] ?? '')
            . (!empty($ctx['part_name']) ? ' (' . $ctx['part_name'] . ')' : '')
            . ' - ' . ($ctx['session_name'] ?? date('Y'));

        if (($is_matrix || $is_diploma) && !$routine_cols) {
            for ($i = 1; $i <= 6; $i++) {
                $routine_cols[] = ['subject' => 'Sub ' . $i, 'subject_code' => '', 'date' => ''];
            }
        }

        // ==============================================================
        // 1. SINGLE-STUDENT EXAM DOCKET (CHSC / DIPLOMA STYLE) - 1 STUDENT / PAGE
        // ==============================================================
        if ($is_diploma) {
            $total_students = count($students);
            if ($total_students === 0) {
                ob_start(); ?>
                <div class="ebs-sheet ebs-sheet-portrait ebs-tpl-single_student_diploma<?php echo $gray_cls; ?>">
                    <div class="ebs-sheet-content">
                        <?php echo ebs_render_header($inst, 'STUDENT EXAM ATTENDANCE DOCKET : ' . ($ctx['term_name'] ?? '') . ' - ' . ($ctx['session_name'] ?? date('Y')), $meta); ?>
                        <p class="text-muted text-center py-5 mb-0">নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।</p>
                    </div>
                    <div class="ebs-bottom-block">
                        <?php echo ebs_render_footer($inst, $show_powered, 'attendance_blank_sheet'); ?>
                    </div>
                </div>
                <?php
                return ob_get_clean();
            }

            ob_start();
            foreach ($students as $stu_idx => $stu):
                $ph = ac_asset_url($stu['photo_path'] ?? '');
                $pb_cls = ($stu_idx < ($total_students - 1)) ? ' ebs-page-break' : '';
                $docket_title = 'STUDENT EXAM ATTENDANCE DOCKET : ' . ($ctx['term_name'] ?? '')
                    . (!empty($ctx['part_name']) ? ' (' . $ctx['part_name'] . ')' : '')
                    . ' - ' . ($ctx['session_name'] ?? date('Y'));
                ?>
                <div class="ebs-sheet ebs-sheet-portrait ebs-tpl-single_student_diploma<?php echo $gray_cls . $pb_cls; ?>">
                    <div class="ebs-sheet-content">
                        <?php echo ebs_render_header($inst, $docket_title, $meta); ?>

                        <div class="ebs-docket-card">
                            <div class="ebs-docket-info">
                                <div class="ebs-docket-row">
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Student Name:</span> <strong class="ebs-docket-val" style="font-size:13.5px;"><?php echo ebs_e($stu['name_en'] ?? '-'); ?></strong></div>
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Student ID / Reg:</span> <strong class="ebs-docket-val text-primary"><?php echo ebs_e($stu['student_id'] ?? '-'); ?></strong></div>
                                </div>
                                <div class="ebs-docket-row">
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Class:</span> <strong class="ebs-docket-val"><?php echo ebs_e($ctx['class_name'] ?? '-'); ?></strong></div>
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Roll No:</span> <strong class="ebs-docket-val" style="font-size:14px; color:#1e3a8a;"><?php echo ebs_e($stu['roll_no'] ?? '-'); ?></strong></div>
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Shift:</span> <strong class="ebs-docket-val"><?php echo ebs_e($ctx['shift_name'] ?? '-'); ?></strong></div>
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Section:</span> <strong class="ebs-docket-val"><?php echo ebs_e($ctx['section_name'] ?? '-'); ?></strong></div>
                                </div>
                                <div class="ebs-docket-row">
                                    <?php if (!empty($ctx['group_name'])): ?>
                                        <div class="ebs-docket-field"><span class="ebs-docket-lbl">Group / Dept:</span> <strong class="ebs-docket-val"><?php echo ebs_e($ctx['group_name']); ?></strong></div>
                                    <?php endif; ?>
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Session:</span> <strong class="ebs-docket-val"><?php echo ebs_e($ctx['session_name'] ?? date('Y')); ?></strong></div>
                                    <div class="ebs-docket-field"><span class="ebs-docket-lbl">Room / Hall:</span> <strong class="ebs-docket-val"><?php echo !empty($ctx['room_no']) ? ebs_e($ctx['room_no']) : '___________'; ?></strong></div>
                                </div>
                            </div>
                            <div class="ebs-docket-photo-box">
                                <?php if ($ph !== ''): ?>
                                    <img class="ebs-docket-photo" src="<?php echo ebs_e($ph); ?>" alt="Photo">
                                <?php else: ?>
                                    <div class="ebs-docket-photo-empty">Passport Size<br>Photo</div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <table class="ebs-tbl ebs-docket-table">
                            <thead>
                                <tr>
                                    <th style="width:34px;">Sl.</th>
                                    <th style="width:96px;">Exam Date</th>
                                    <th style="width:72px;">Sub Code</th>
                                    <th style="text-align:left;">Subject Name</th>
                                    <th style="width:55px;">Room</th>
                                    <th style="width:115px;">Answer Script Sl.</th>
                                    <th style="width:85px;">Extra Sheet</th>
                                    <th style="width:125px;">Student Signature</th>
                                    <th style="width:125px;">Invigilator Sign</th>
                                    <th style="width:65px;">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $d_sl = 1; foreach ($routine_cols as $rcol): ?>
                                    <tr>
                                        <td class="ebs-tc"><?php echo $d_sl++; ?></td>
                                        <td class="ebs-tc fw-semibold"><?php echo !empty($rcol['date']) ? ebs_e(ebs_format_date($rcol['date'], $date_fmt)) : ebs_blank_date_slot($date_fmt); ?></td>
                                        <td class="ebs-tc"><?php echo ebs_e($rcol['subject_code'] ?? '—'); ?></td>
                                        <td style="font-weight:600; text-align:left;"><?php echo ebs_e($rcol['subject'] ?? 'Sub'); ?></td>
                                        <td class="ebs-tc"><?php echo !empty($ctx['room_no']) ? ebs_e($ctx['room_no']) : '&nbsp;'; ?></td>
                                        <td class="ebs-tc">&nbsp;</td>
                                        <td class="ebs-tc">&nbsp;</td>
                                        <td class="ebs-sign-box">&nbsp;</td>
                                        <td class="ebs-sign-box">&nbsp;</td>
                                        <td class="ebs-tc">&nbsp;</td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <div class="ebs-docket-instructions">
                            <strong>পরীক্ষার্থী ও পরিদর্শকের জন্য সাধারণ নির্দেশাবলী:</strong>
                            <ol style="margin:2px 0 0 16px; padding:0; line-height:1.35; font-size:9.5px; color:#334155;">
                                <li>প্রতিটি পরীক্ষার দিন পরীক্ষা কক্ষে এই হাজিরা ডকেট প্রদর্শন করতে হবে এবং সংশ্লিষ্ট বিষয়ে উপস্থিতির স্বাক্ষর প্রদান করতে হবে।</li>
                                <li>উত্তরপত্রে রোল, রেজিস্ট্রেশন/আইডি নম্বর ও বিষয় কোড সঠিকভাবে পূরণ করার দায়িত্ব পরীক্ষার্থীর।</li>
                                <li>পরীক্ষা কক্ষে মোবাইল ফোন বা যেকোনো অননুমোদিত ডিভাইস বহন সম্পূর্ণ নিষিদ্ধ ও দণ্ডনীয় অপরাধ।</li>
                            </ol>
                        </div>
                    </div>

                    <div class="ebs-bottom-block">
                        <div class="ebs-sig-grid cols-3">
                            <div class="ebs-sig-item">
                                <div class="ebs-sig-line">Candidate Signature</div>
                                <div class="ebs-sig-sub">শিক্ষার্থীর পূর্ণ স্বাক্ষর ও তারিখ</div>
                            </div>
                            <div class="ebs-sig-item">
                                <div class="ebs-sig-line">Hall Invigilator</div>
                                <div class="ebs-sig-sub">কক্ষ পরিদর্শকের স্বাক্ষর ও তারিখ</div>
                            </div>
                            <div class="ebs-sig-item">
                                <div class="ebs-sig-line"><?php echo ebs_e($inst['principal_label']); ?></div>
                                <div class="ebs-sig-sub">অধ্যক্ষ / পরীক্ষা নিয়ন্ত্রক</div>
                            </div>
                        </div>

                        <?php echo ebs_render_footer($inst, $show_powered, 'attendance_blank_sheet'); ?>
                    </div>
                </div>
            <?php endforeach;
            return ob_get_clean();
        }

        // ==============================================================
        // 2. STANDARD / MATRIX / PHOTO VERIFY / COMPACT ATTENDANCE TEMPLATES
        // ==============================================================
        $ori_cls = $is_matrix ? ' ebs-sheet-landscape' : ' ebs-sheet-portrait';

        // Column chunking for Multi-Subject Matrix
        if ($is_matrix) {
            $max_cols_per_sheet = ($tpl === 'private_matrix_photo') ? 10 : 12;
            $col_chunks = array_chunk($routine_cols, $max_cols_per_sheet);
        } else {
            $col_chunks = [[]];
        }
        $total_col_parts = count($col_chunks);
        $total_enrolled = count($students);

        ob_start();
        foreach ($col_chunks as $part_idx => $chunk_cols):
            $part_num = $part_idx + 1;
            $density_cls = '';
            $sl_w = '42px';
            $roll_w = '70px';
            $sid_w = '110px';
            $photo_w = '46px';
            $name_w_style = 'text-align:left;';
            if ($is_matrix) {
                $n_cols = count($chunk_cols);
                $density_cls = ($n_cols >= 10) ? ' ebs-mat-ultra' : (($n_cols >= 8) ? ' ebs-mat-dense' : '');
                $sl_w = '28px';
                $roll_w = ($n_cols >= 10) ? '36px' : '40px';
                $sid_w = ($n_cols >= 10) ? '66px' : '76px';
                $photo_w = ($n_cols >= 10) ? '36px' : '40px';
                $name_w = ($n_cols >= 10) ? '112px' : (($n_cols >= 8) ? '128px' : '145px');
                $name_w_style = 'text-align:left; width:' . $name_w . ';';
            }
            $tbl_cls = 'ebs-tbl' . ($is_matrix ? ' ebs-mat-table' : '');
            $is_last_sheet = ($part_num === $total_col_parts);
            $pb_cls = !$is_last_sheet ? ' ebs-page-break' : '';

            $part_title = $title;
            if ($is_matrix && $total_col_parts > 1) {
                $part_title .= ' — Part ' . $part_num . '/' . $total_col_parts;
            }
            ?>
            <div class="ebs-sheet ebs-tpl-<?php echo ebs_e($tpl) . $density_cls . $gray_cls . $ori_cls . $pb_cls; ?>">
                <div class="ebs-sheet-content">
                    <?php echo ebs_render_header($inst, $part_title, $meta); ?>

                    <?php if (!$students): ?>
                        <p class="text-muted text-center py-5 mb-0">নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।</p>
                    <?php else: ?>
                        <div class="<?php echo $is_matrix ? 'ebs-tbl-scroll' : ''; ?>">
                        <table class="<?php echo $tbl_cls; ?>">
                            <thead>
                                <tr>
                                    <th style="width:<?php echo $sl_w; ?>;">Sl.</th>
                                    <th style="width:<?php echo $roll_w; ?>;">Roll</th>
                                    <th style="width:<?php echo $sid_w; ?>;">Student ID</th>
                                    <?php if ($tpl === 'photo_verify' || $tpl === 'private_matrix_photo'): ?>
                                        <th style="width:<?php echo $photo_w; ?>;">Photo</th>
                                    <?php endif; ?>
                                    <th style="<?php echo $name_w_style; ?>">Student Name</th>
                                    <?php if ($tpl === 'govt_board'): ?>
                                        <th style="width:145px;">Answer Script / OMR Sl.</th>
                                        <th style="width:150px;">Student Signature</th>
                                        <th style="width:95px;">Remarks (P/A)</th>
                                    <?php elseif ($is_matrix): ?>
                                        <?php foreach ($chunk_cols as $rc): ?>
                                            <th style="text-align:center;">
                                                <div class="ebs-mat-sub-name"><?php echo ebs_e($rc['subject']); ?></div>
                                                <div class="ebs-mat-sub-date">
                                                    <?php echo !empty($rc['date']) ? ebs_e(ebs_format_date($rc['date'], $date_fmt)) : ebs_blank_date_slot($date_fmt); ?>
                                                </div>
                                            </th>
                                        <?php endforeach; ?>
                                    <?php elseif ($tpl === 'photo_verify'): ?>
                                        <th style="width:160px;">Student Signature</th>
                                        <th style="width:95px;">Status (P/A)</th>
                                    <?php else: ?>
                                        <th style="width:145px;">Student Signature</th>
                                        <th style="width:90px;">Status (P/A)</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $srl = 1; foreach ($students as $stu): ?>
                                    <?php $ph = ac_asset_url($stu['photo_path'] ?? ''); ?>
                                    <tr>
                                        <td class="ebs-tc"><?php echo $srl++; ?></td>
                                        <td class="ebs-tc fw-bold"><?php echo ebs_e($stu['roll_no']); ?></td>
                                        <td class="ebs-tc text-primary fw-semibold"><?php echo ebs_e($stu['student_id']); ?></td>
                                        <?php if ($tpl === 'photo_verify' || $tpl === 'private_matrix_photo'): ?>
                                            <td class="ebs-tc">
                                                <?php if ($ph !== ''): ?><img class="ebs-photo" src="<?php echo ebs_e($ph); ?>" alt="Photo">
                                                <?php else: ?><span class="ebs-photo-empty">Photo</span><?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                        <td style="font-weight:600;"><?php echo ebs_e($stu['name_en']); ?></td>
                                        <?php if ($tpl === 'govt_board'): ?>
                                            <td>&nbsp;</td>
                                            <td class="ebs-sign-box">&nbsp;</td>
                                            <td>&nbsp;</td>
                                        <?php elseif ($is_matrix): ?>
                                            <?php foreach ($chunk_cols as $_rc): ?>
                                                <td>&nbsp;</td>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <td class="ebs-sign-box">&nbsp;</td>
                                            <td>&nbsp;</td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="ebs-bottom-block">
                    <?php if ($total_enrolled > 0): ?>
                        <div class="ebs-summary-box">
                            <span class="ebs-sum-line"><strong>Total Enrolled:</strong> <?php echo $total_enrolled; ?></span>
                            <span class="ebs-sum-line"><strong>Total Present:</strong> <span class="ebs-fill-blank"></span></span>
                            <span class="ebs-sum-line"><strong>Total Absent:</strong> <span class="ebs-fill-blank"></span></span>
                            <span class="ebs-sum-line"><strong>Answer Scripts Collected:</strong> <span class="ebs-fill-blank"></span></span>
                        </div>

                        <div class="ebs-sig-grid cols-2">
                            <div class="ebs-sig-item">
                                <div class="ebs-sig-line">Invigilator Signature</div>
                                <div class="ebs-sig-sub">Name &amp; Date: _______________________</div>
                            </div>
                            <div class="ebs-sig-item">
                                <div class="ebs-sig-line"><?php echo ebs_e($inst['principal_label']); ?></div>
                                <div class="ebs-sig-sub">Seal &amp; Date</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php echo ebs_render_footer($inst, $show_powered, 'attendance_blank_sheet'); ?>
                </div>
            </div>
            <?php
        endforeach;
        return ob_get_clean();
    }
}

if (!function_exists('ebs_render_marks_sheet')) {
    /**
     * Renders any of the 4 Marks Entry Blank Sheet templates (`nctb_board`, `private_ca`, `main_words`, `dual_compact`).
     */
    function ebs_render_marks_sheet(array $ctx): string
    {
        $tpls = ebs_marks_templates();
        $tpl = isset($tpls[$ctx['template'] ?? '']) ? (string) $ctx['template'] : 'nctb_board';
        $inst = $ctx['inst'];
        $students = is_array($ctx['students'] ?? null) ? $ctx['students'] : [];
        $gray_cls = (($ctx['color_mode'] ?? 'color') === 'grayscale') ? ' ebs-gray' : '';
        $show_powered = erp_branding_resolve_show('marks_blank_sheet', !array_key_exists('show_powered_by', $ctx) || !empty($ctx['show_powered_by']));

        $fm_str = ($ctx['full_marks'] ?? null) !== null ? rtrim(rtrim(number_format((float) $ctx['full_marks'], 2), '0'), '.') : '_____';
        $pm_str = ($ctx['pass_marks'] ?? null) !== null ? rtrim(rtrim(number_format((float) $ctx['pass_marks'], 2), '0'), '.') : '_____';
        $sub_disp = ($ctx['subject_name'] ?? '-') . (!empty($ctx['subject_code']) ? ' (' . $ctx['subject_code'] . ')' : '');

        $meta = [
            ['Session',    $ctx['session_name'] ?? '-'],
            ['Class',      $ctx['class_name'] ?? '-'],
            ['Shift',      $ctx['shift_name'] ?? '-'],
            ['Section',    $ctx['section_name'] ?? '-'],
            ['Subject',    $sub_disp],
            ['Full Marks', $fm_str . ' (Pass: ' . $pm_str . ')'],
        ];
        if (!empty($ctx['group_name']))    { $meta[] = ['Group', $ctx['group_name']]; }
        if (!empty($ctx['examiner_name'])) { $meta[] = ['Examiner', $ctx['examiner_name']]; }
        $date_fmt = (string) ($ctx['date_format'] ?? 'd M Y');
        if (!empty($ctx['exam_date']))     { $meta[] = ['Exam Date', ebs_format_date($ctx['exam_date'], $date_fmt)]; }

        $title = 'Marks Entry Blank Sheet : ' . ($ctx['term_name'] ?? '')
            . (!empty($ctx['part_name']) ? ' (' . $ctx['part_name'] . ')' : '')
            . ' - ' . ($ctx['session_name'] ?? date('Y'));

        $col_catalog = is_array($ctx['custom_catalog'] ?? null) ? $ctx['custom_catalog'] : ebs_marks_column_catalog();
        $custom_cols = ebs_normalize_marks_columns($ctx['custom_columns'] ?? ebs_default_marks_columns(), $col_catalog);
        $dyn_cols = [];
        if ($tpl === 'nctb_board') {
            $dyn_cols = [
                ['label' => 'CQ / Written',   'width' => '82px'],
                ['label' => 'MCQ',            'width' => '70px'],
                ['label' => 'Practical / CA', 'width' => '80px'],
                ['label' => 'Total (' . $fm_str . ')', 'width' => '85px'],
                ['label' => 'Grade / Rem.',   'width' => '76px'],
            ];
        } elseif ($tpl === 'private_ca') {
            $dyn_cols = [
                ['label' => 'CT / SBA',       'width' => '80px'],
                ['label' => 'Written / Term', 'width' => '92px'],
                ['label' => 'Oral / Prac.',   'width' => '80px'],
                ['label' => 'Total (' . $fm_str . ')', 'width' => '85px'],
                ['label' => 'Remarks',        'width' => '76px'],
            ];
        } elseif ($tpl === 'formative_oral_monthly') {
            $dyn_cols = [
                ['label' => 'Formative', 'width' => '76px'],
                ['label' => 'Written',   'width' => '84px'],
                ['label' => 'Oral',      'width' => '72px'],
                ['label' => 'Monthly',   'width' => '74px'],
                ['label' => 'Total (' . $fm_str . ')', 'width' => '84px'],
            ];
        } elseif ($tpl === 'custom_columns') {
            foreach ($custom_cols as $ck) {
                $clbl = $col_catalog[$ck]['label'] ?? ucfirst(str_replace('_', ' ', $ck));
                if ($ck === 'total') {
                    $clbl = 'Total (' . $fm_str . ')';
                }
                $dyn_cols[] = ['label' => $clbl, 'width' => $col_catalog[$ck]['width'] ?? '74px'];
            }
        }

        ob_start(); ?>
        <div class="ebs-sheet ebs-sheet-portrait ebs-tpl-<?php echo ebs_e($tpl) . $gray_cls; ?>">
            <div class="ebs-sheet-content">
                <?php echo ebs_render_header($inst, $title, $meta); ?>

                <?php if (!$students): ?>
                    <p class="text-muted text-center py-5 mb-0">নির্বাচিত ফিল্টারে কোনো শিক্ষার্থী পাওয়া যায়নি।</p>
                <?php else: ?>
                    <?php if ($tpl === 'dual_compact'): ?>
                        <?php
                        $half = (int) ceil(count($students) / 2);
                        $chunks = [array_slice($students, 0, $half, true), array_slice($students, $half, null, true)];
                        $srl = 1;
                        ?>
                        <div class="ebs-dual-grid">
                            <?php foreach ($chunks as $chunk): ?>
                            <table class="ebs-tbl">
                                <thead>
                                    <tr>
                                        <th style="width:32px;">Sl.</th>
                                        <th style="width:46px;">Roll</th>
                                        <th style="width:82px;">ID</th>
                                        <th style="text-align:left;">Student Name</th>
                                        <th style="width:66px;">Marks (<?php echo ebs_e($fm_str); ?>)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($chunk as $stu): ?>
                                    <tr>
                                        <td class="ebs-tc"><?php echo $srl++; ?></td>
                                        <td class="ebs-tc fw-bold"><?php echo ebs_e($stu['roll_no']); ?></td>
                                        <td class="ebs-tc"><?php echo ebs_e($stu['student_id']); ?></td>
                                        <td><?php echo ebs_e($stu['name_en']); ?></td>
                                        <td>&nbsp;</td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <table class="ebs-tbl">
                            <thead>
                                <tr>
                                    <th style="width:42px;">Sl.</th>
                                    <th style="width:64px;">Roll</th>
                                    <th style="width:105px;">Student ID</th>
                                    <th style="text-align:left;">Student Name</th>
                                    <?php if ($tpl === 'main_words'): ?>
                                        <th style="width:110px;">Marks (In Figure)<br><small>(<?php echo ebs_e($fm_str); ?>)</small></th>
                                        <th style="width:210px;">Marks (In Words)</th>
                                        <th style="width:80px;">Remarks</th>
                                    <?php else: ?>
                                        <?php foreach ($dyn_cols as $dc): ?>
                                            <th style="width:<?php echo ebs_e($dc['width']); ?>;"><?php echo ebs_e($dc['label']); ?></th>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $srl = 1; foreach ($students as $stu): ?>
                                <tr>
                                    <td class="ebs-tc"><?php echo $srl++; ?></td>
                                    <td class="ebs-tc fw-bold"><?php echo ebs_e($stu['roll_no']); ?></td>
                                    <td class="ebs-tc text-primary fw-semibold"><?php echo ebs_e($stu['student_id']); ?></td>
                                    <td><?php echo ebs_e($stu['name_en']); ?></td>
                                    <?php if ($tpl === 'main_words'): ?>
                                        <td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td>
                                    <?php else: ?>
                                        <?php foreach ($dyn_cols as $_dc): ?><td>&nbsp;</td><?php endforeach; ?>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <div class="ebs-bottom-block">
                <?php if ($students): ?>
                    <div class="ebs-summary-box">
                        <span class="ebs-sum-line"><strong>Total Enrolled:</strong> <?php echo count($students); ?></span>
                        <span class="ebs-sum-line"><strong>Scripts Evaluated:</strong> <span class="ebs-fill-blank"></span></span>
                        <span class="ebs-sum-line"><strong>Absent:</strong> <span class="ebs-fill-blank"></span></span>
                        <span class="ebs-sum-line"><strong>Passed:</strong> <span class="ebs-fill-blank"></span></span>
                        <span class="ebs-sum-line"><strong>Failed:</strong> <span class="ebs-fill-blank"></span></span>
                    </div>

                    <div class="ebs-sig-grid cols-3">
                        <div class="ebs-sig-item">
                            <div class="ebs-sig-line">Subject Examiner</div>
                            <div class="ebs-sig-sub"><?php echo !empty($ctx['examiner_name']) ? ebs_e($ctx['examiner_name']) : 'Name & Date'; ?></div>
                        </div>
                        <div class="ebs-sig-item">
                            <div class="ebs-sig-line">Head Examiner / Tabulator</div>
                            <div class="ebs-sig-sub">Signature &amp; Date</div>
                        </div>
                        <div class="ebs-sig-item">
                            <div class="ebs-sig-line"><?php echo ebs_e($inst['principal_label']); ?></div>
                            <div class="ebs-sig-sub">Seal &amp; Date</div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php echo ebs_render_footer($inst, $show_powered, 'marks_blank_sheet'); ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }
}
