<?php
/**
 * config/avatar_helpers.php
 * -----------------------------------------------------------
 * Smart Gender & Institutional Culture (General / Islamic Hijab / Madrasah Burqa-Niqab)
 * Vector SVG Avatar Engine controlled from Website CMS.
 */

if (!function_exists('av_catalog')) {
    function av_catalog(): array
    {
        return [
            'm_formal_1' => [
                'id' => 'm_formal_1', 'gender' => 'Male', 'group' => 'male_formal',
                'label' => 'Formal Educator (Navy Suit)', 'label_bn' => 'ফরমাল শিক্ষক (নেভি স্যুট)',
                'file' => 'assets/avatars/m_formal_1.svg',
            ],
            'm_formal_2' => [
                'id' => 'm_formal_2', 'gender' => 'Male', 'group' => 'male_formal',
                'label' => 'Senior Professor (Glasses)', 'label_bn' => 'সিনিয়র অধ্যাপক (চশমাসহ)',
                'file' => 'assets/avatars/m_formal_2.svg',
            ],
            'm_formal_3' => [
                'id' => 'm_formal_3', 'gender' => 'Male', 'group' => 'male_formal',
                'label' => 'Academic Waistcoat', 'label_bn' => 'স্মার্ট ওয়েস্টকোট',
                'file' => 'assets/avatars/m_formal_3.svg',
            ],
            'm_formal_4' => [
                'id' => 'm_formal_4', 'gender' => 'Male', 'group' => 'male_formal',
                'label' => 'Young Lecturer', 'label_bn' => 'তরুণ প্রভাষক',
                'file' => 'assets/avatars/m_formal_4.svg',
            ],
            'm_formal_5' => [
                'id' => 'm_formal_5', 'gender' => 'Male', 'group' => 'male_formal',
                'label' => 'Admin Officer (Glasses)', 'label_bn' => 'প্রশাসনিক কর্মকর্তা',
                'file' => 'assets/avatars/m_formal_5.svg',
            ],
            'm_islamic_1' => [
                'id' => 'm_islamic_1', 'gender' => 'Male', 'group' => 'male_islamic',
                'label' => 'Madrasah Ustadh (Panjabi & Tupi)', 'label_bn' => 'মাদ্রাসা উস্তাদ (পাঞ্জাবি ও টুপি)',
                'file' => 'assets/avatars/m_islamic_1.svg',
            ],
            'm_islamic_2' => [
                'id' => 'm_islamic_2', 'gender' => 'Male', 'group' => 'male_islamic',
                'label' => 'Senior Muhaddis / Principal (Coat & Tupi)', 'label_bn' => 'মুহাদ্দিস / অধ্যক্ষ (কোট ও টুপি)',
                'file' => 'assets/avatars/m_islamic_2.svg',
            ],
            'm_islamic_3' => [
                'id' => 'm_islamic_3', 'gender' => 'Male', 'group' => 'male_islamic',
                'label' => 'Young Alim / Teacher (Tupi)', 'label_bn' => 'তরুণ আলেম শিক্ষক (টুপি)',
                'file' => 'assets/avatars/m_islamic_3.svg',
            ],
            'm_islamic_4' => [
                'id' => 'm_islamic_4', 'gender' => 'Male', 'group' => 'male_islamic',
                'label' => 'Islamic Educator (Green Coat & Tupi)', 'label_bn' => 'ইসলামিক শিক্ষক (সবুজ কোট ও টুপি)',
                'file' => 'assets/avatars/m_islamic_4.svg',
            ],
            'f_formal_1' => [
                'id' => 'f_formal_1', 'gender' => 'Female', 'group' => 'female_formal',
                'label' => 'Classic Saree Educator', 'label_bn' => 'শাড়ি পরিহিতা শিক্ষিকা',
                'file' => 'assets/avatars/f_formal_1.svg',
            ],
            'f_formal_2' => [
                'id' => 'f_formal_2', 'gender' => 'Female', 'group' => 'female_formal',
                'label' => 'Senior Madam (Saree & Glasses)', 'label_bn' => 'সিনিয়র শিক্ষিকা (চশমাসহ)',
                'file' => 'assets/avatars/f_formal_2.svg',
            ],
            'f_formal_3' => [
                'id' => 'f_formal_3', 'gender' => 'Female', 'group' => 'female_formal',
                'label' => 'Formal Blazer Lecturer', 'label_bn' => 'ফরমাল ব্লেজার প্রভাষক',
                'file' => 'assets/avatars/f_formal_3.svg',
            ],
            'f_formal_4' => [
                'id' => 'f_formal_4', 'gender' => 'Female', 'group' => 'female_formal',
                'label' => 'Female Officer (Glasses)', 'label_bn' => 'মহিলা কর্মকর্তা',
                'file' => 'assets/avatars/f_formal_4.svg',
            ],
            'f_hijab_1' => [
                'id' => 'f_hijab_1', 'gender' => 'Female', 'group' => 'female_hijab',
                'label' => 'Modest Teal Hijab Educator', 'label_bn' => 'টিল হিজাব শিক্ষিকা',
                'file' => 'assets/avatars/f_hijab_1.svg',
            ],
            'f_hijab_2' => [
                'id' => 'f_hijab_2', 'gender' => 'Female', 'group' => 'female_hijab',
                'label' => 'Hijab & Glasses Educator', 'label_bn' => 'হিজাব ও চশমা শিক্ষিকা',
                'file' => 'assets/avatars/f_hijab_2.svg',
            ],
            'f_hijab_3' => [
                'id' => 'f_hijab_3', 'gender' => 'Female', 'group' => 'female_hijab',
                'label' => 'Crimson Abaya & Hijab', 'label_bn' => 'মেরুন আবায়া ও হিজাব',
                'file' => 'assets/avatars/f_hijab_3.svg',
            ],
            'f_hijab_4' => [
                'id' => 'f_hijab_4', 'gender' => 'Female', 'group' => 'female_hijab',
                'label' => 'Emerald Hijab Educator', 'label_bn' => 'সবুজ হিজাব শিক্ষিকা',
                'file' => 'assets/avatars/f_hijab_4.svg',
            ],
            'f_niqab_1' => [
                'id' => 'f_niqab_1', 'gender' => 'Female', 'group' => 'female_niqab',
                'label' => 'Black Burqa & Niqab', 'label_bn' => 'কালো বোরকা ও নিকাব',
                'file' => 'assets/avatars/f_niqab_1.svg',
            ],
            'f_niqab_2' => [
                'id' => 'f_niqab_2', 'gender' => 'Female', 'group' => 'female_niqab',
                'label' => 'Strict Madrasah Full Purdah (Veil)', 'label_bn' => 'পূর্ণ পর্দা বোরকা ও নেকাব (মুখ ঢাকা)',
                'file' => 'assets/avatars/f_niqab_2.svg',
            ],
            'f_niqab_3' => [
                'id' => 'f_niqab_3', 'gender' => 'Female', 'group' => 'female_niqab',
                'label' => 'Deep Navy Abaya & Niqab', 'label_bn' => 'নেভি আবায়া ও নিকাব',
                'file' => 'assets/avatars/f_niqab_3.svg',
            ],
            'f_niqab_4' => [
                'id' => 'f_niqab_4', 'gender' => 'Female', 'group' => 'female_niqab',
                'label' => 'Full Modest Jilbab Silhouette', 'label_bn' => 'সম্পূর্ণ পর্দাশীন জিলবাব',
                'file' => 'assets/avatars/f_niqab_4.svg',
            ],
        ];
    }

    function av_presets(): array
    {
        return [
            'general' => [
                'label'       => 'General School / Polytechnic / College',
                'label_bn'    => 'জেনারেল স্কুল / পলিটেকনিক / কলেজ',
                'description' => 'ফরমাল শিক্ষক (স্যুট/কোট/শার্ট) এবং শিক্ষিকাদের জন্য শাড়ি/ফরমাল/হিজাব।',
                'male'        => ['m_formal_1', 'm_formal_2', 'm_formal_3', 'm_formal_4', 'm_formal_5'],
                'female'      => ['f_formal_1', 'f_formal_2', 'f_formal_3', 'f_hijab_1', 'f_hijab_2', 'f_formal_4'],
            ],
            'islamic_hijab' => [
                'label'       => 'Islamic School / Ideal Academy (Tupi & Hijab)',
                'label_bn'    => 'ইসলামিক স্কুল / একাডেমি (পাঞ্জাবি-টুপি ও হিজাব)',
                'description' => 'পুরুষ শিক্ষকদের জন্য পাঞ্জাবি-টুপি এবং নারী শিক্ষিকাদের জন্য মার্জিত হিজাব ও আবায়া।',
                'male'        => ['m_islamic_1', 'm_islamic_2', 'm_islamic_3', 'm_islamic_4'],
                'female'      => ['f_hijab_1', 'f_hijab_2', 'f_hijab_3', 'f_hijab_4'],
            ],
            'madrasah_niqab' => [
                'label'       => 'Madrasah / Purdah Mode (Tupi & Burqa/Niqab)',
                'label_bn'    => 'মাদ্রাসা / পর্দা মোড (পাঞ্জাবি-টুপি ও বোরকা/নিকাব)',
                'description' => 'মাদ্রাসার উস্তাদদের জন্য পাঞ্জাবি-টুপি এবং শিক্ষিকাদের জন্য সম্পূর্ণ পর্দা (বোরকা/নিকাব)।',
                'male'        => ['m_islamic_1', 'm_islamic_2', 'm_islamic_3', 'm_islamic_4'],
                'female'      => ['f_niqab_1', 'f_niqab_2', 'f_niqab_3', 'f_niqab_4'],
            ],
            'custom' => [
                'label'       => 'Custom Selected Pool (চেকবক্স দিয়ে বাছাই)',
                'label_bn'    => 'কাস্টম বাছাই (নিচের চেকবক্স অনুযায়ী)',
                'description' => 'নিচের তালিকা থেকে নিজের পছন্দমতো Male ও Female অ্যাভাটার টিক দিয়ে পুল তৈরি করুন।',
                'male'        => ['m_formal_1', 'm_islamic_1', 'm_formal_2', 'm_islamic_2'],
                'female'      => ['f_hijab_1', 'f_niqab_1', 'f_formal_1', 'f_hijab_2'],
            ],
        ];
    }

    function av_modes(): array
    {
        return [
            'serial'        => 'Serial By Serial (ক্রমানুসারে ১ → ২ → ৩)',
            'random_seeded' => 'Random Pick per Person (কর্মীভেদে র‍্যান্ডম, স্থির)',
            'auto_rotate'   => 'Auto Rotate All (প্রতি ভিজিটে অটো পরিবর্তন)',
            'single'        => 'Single Fixed Avatar (নির্দিষ্ট ১টি Male ও ১টি Female)',
        ];
    }

    function av_parse_pool_ids($raw): array
    {
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $str = trim((string) ($raw ?? ''));
            if ($str === '') {
                return [];
            }
            if ($str[0] === '[') {
                $decoded = json_decode($str, true);
                $items = is_array($decoded) ? $decoded : [];
            } else {
                $items = preg_split('/\s*,\s*/', $str, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            }
        }
        $cat = av_catalog();
        $out = [];
        foreach ($items as $id) {
            $id = trim((string) $id);
            if ($id !== '' && isset($cat[$id]) && !in_array($id, $out, true)) {
                $out[] = $id;
            }
        }
        return $out;
    }

    function av_detect_gender(array $person): string
    {
        $g = strtolower(trim((string) ($person['raw_name_hint_female'] ?? $person['gender'] ?? '')));
        if ($g === 'female' || $g === 'f' || $g === 'নারী' || $g === 'মহিলা' || $g === 'স্ত্রী') {
            return 'Female';
        }
        if ($g === 'male' || $g === 'm' || $g === 'পুরুষ') {
            return 'Male';
        }

        $hay = mb_strtolower(trim((string) ($person['name'] ?? '') . ' ' . ($person['designation_title'] ?? ($person['designation'] ?? ''))), 'UTF-8');
        if ($hay === '') {
            return 'Male';
        }

        $femaleTokens = [
            'mst.', 'mst ', 'mrs.', 'mrs ', 'ms.', 'ms ', 'miss ', 'madam', 'ma\'am',
            'begum', 'khatun', 'akter', 'akhter', 'sultana', 'jahan', 'yasmin', 'parvin',
            'parveen', 'nahar', 'fatema', 'fatima', 'ayesha', 'aisha', 'nusrat', 'sadia',
            'farhana', 'sharmin', 'rubina', 'mousumi', 'sumaiya', 'ishrat', 'fariha', 'afroza',
            'tania', 'dipali', 'nasrin', 'taslima', 'tasnim', 'sabina', 'bilkis', 'mahmuda',
            'naziya', 'razia', 'salma', 'shahana', 'rehana', 'farida', 'hasina', 'khaleda',
            'মিস ', 'মিসেস', 'মোসাঃ', 'মোসা:', 'বেগম', 'খাতুন', 'আক্তার', 'সুলতানা', 'জাহান',
            'ফাতেমা', 'আয়েশা', 'নুসরাত', 'সাদিয়া', 'ফারহানা', 'শারমিন', 'সুমাইয়া', 'ম্যাম', 'শিক্ষিকা', 'উস্তাযা',
        ];
        foreach ($femaleTokens as $tok) {
            if (mb_strpos($hay, $tok, 0, 'UTF-8') !== false) {
                return 'Female';
            }
        }
        return 'Male';
    }

    function av_active_pool(array $ws, string $gender): array
    {
        $gender = ($gender === 'Female') ? 'Female' : 'Male';
        $cat = av_catalog();
        $presets = av_presets();
        $presetKey = trim((string) ($ws['avatar_preset'] ?? 'general'));
        if (!isset($presets[$presetKey])) {
            $presetKey = 'general';
        }

        $presetIds = $presets[$presetKey][$gender === 'Female' ? 'female' : 'male'];
        $rawPool = ($gender === 'Female')
            ? ($ws['avatar_female_pool'] ?? '')
            : ($ws['avatar_male_pool'] ?? '');
        $explicit = array_values(array_filter(
            av_parse_pool_ids($rawPool),
            fn($id) => isset($cat[$id]) && $cat[$id]['gender'] === $gender
        ));

        if ($presetKey === 'custom') {
            $ids = $explicit ?: $presetIds;
        } elseif ($explicit) {
            $subset = array_values(array_intersect($explicit, $presetIds));
            // Use user's narrowed subset within the chosen preset, or ignore stale IDs from an old preset
            $ids = $subset ?: $presetIds;
        } else {
            $ids = $presetIds;
        }

        $paths = [];
        foreach ($ids as $id) {
            if (isset($cat[$id])) {
                $paths[] = $cat[$id]['file'];
            }
        }
        if (!$paths) {
            $paths[] = $gender === 'Female' ? 'assets/avatars/f_formal_1.svg' : 'assets/avatars/m_formal_1.svg';
        }
        return $paths;
    }

    function av_is_placeholder_photo(?string $photoPath): bool
    {
        $p = trim((string) ($photoPath ?? ''));
        if ($p === '') {
            return true;
        }
        if (str_contains($p, 'demo-avatar.svg')) {
            return true;
        }
        if (preg_match('~^(?:https?:)?//~i', $p) || str_starts_with($p, 'data:')) {
            return false;
        }
        $clean = preg_replace('~^(\.\./)+~', '', ltrim($p, '/'));
        return !is_file(dirname(__DIR__) . '/' . $clean);
    }

    function &av_serial_store(): array
    {
        static $counters = ['Male' => 0, 'Female' => 0];
        return $counters;
    }

    function av_reset_serial(): void
    {
        $c = &av_serial_store();
        $c['Male'] = 0;
        $c['Female'] = 0;
    }

    function av_resolve_photo(array $person, array $ws, bool $allowRealPhoto = true, string $urlPrefix = ''): array
    {
        $gender = av_detect_gender($person);
        $pool = av_active_pool($ws, $gender);
        $count = count($pool);
        $mode = trim((string) ($ws['avatar_mode'] ?? 'serial'));
        if (!array_key_exists($mode, av_modes())) {
            $mode = 'serial';
        }

        if ($mode === 'single') {
            $idx = 0;
        } elseif ($mode === 'random_seeded') {
            $seedStr = (string) (($person['id'] ?? '') . ':' . ($person['name'] ?? '') . ':' . ($person['designation_title'] ?? ''));
            $idx = abs(crc32($seedStr)) % $count;
        } elseif ($mode === 'auto_rotate') {
            $idx = $count > 1 ? random_int(0, $count - 1) : 0;
        } else {
            // serial
            $counters = &av_serial_store();
            $idx = ($counters[$gender]++) % $count;
        }

        $prefixedPool = array_map(fn($p) => $urlPrefix . $p, $pool);
        $avatarUrl = $prefixedPool[$idx];
        $rawPhoto = trim((string) ($person['photo_path'] ?? ''));

        if ($allowRealPhoto && !av_is_placeholder_photo($rawPhoto)) {
            $src = preg_match('~^(?:https?:)?//~i', $rawPhoto) ? $rawPhoto : ($urlPrefix . ltrim($rawPhoto, '/'));
            return [
                'src'       => $src,
                'fallback'  => $avatarUrl,
                'is_avatar' => false,
                'gender'    => $gender,
                'pool'      => $prefixedPool,
            ];
        }

        return [
            'src'       => $avatarUrl,
            'fallback'  => $avatarUrl,
            'is_avatar' => true,
            'gender'    => $gender,
            'pool'      => $prefixedPool,
        ];
    }
}
