<?php
/**
 * config/fees_period_resolver.php
 *
 * একটা Student + একটা Period (Admission = 0, অথবা মাস 1-12)-এর জন্য হেড-ওয়াইজ
 * Dues / Waived / Paid / Payable রিসলভ করার শেয়ার্ড হেল্পার।
 *
 * আগে এই ফাংশনটা শুধু admin/finance_fees_collection.php-এর ভেতরে ছিল। এখন
 * admin/ajax/fees_dues_preview_ajax.php (মাসে ক্লিক করলেই ডানপাশে লাইভ Dues Summary)
 * থেকেও এটা লাগে, তাই একই লজিক দুই জায়গায় কপি না রেখে এখানে সরিয়ে আনা হয়েছে —
 * দুই জায়গার হিসাব সবসময় হুবহু এক থাকবে।
 */

if (!function_exists('fc_late_fee_cache_store')) {
    function fc_late_fee_cache_store(?PDO $pdo = null, ?string $section = null, $key = null, $value = null)
    {
        static $store = null;
        if ($store === null) {
            $store = new SplObjectStorage();
        }
        if ($pdo === null) {
            $store = new SplObjectStorage();
            return null;
        }
        if ($section === null) {
            if ($store->offsetExists($pdo)) {
                $store->detach($pdo);
            }
            return null;
        }
        $bucket = $store->offsetExists($pdo) ? $store[$pdo] : ['late_head_ids' => null, 'sessions' => [], 'due_days' => []];
        if (func_num_args() >= 4) {
            if ($key === null) {
                $bucket[$section] = $value;
            } else {
                $bucket[$section][$key] = $value;
            }
            $store[$pdo] = $bucket;
            return $value;
        }
        if ($key === null) {
            return $bucket[$section] ?? null;
        }
        return $bucket[$section][$key] ?? null;
    }
}

if (!function_exists('fc_reset_late_fee_cache')) {
    function fc_reset_late_fee_cache(?PDO $pdo = null): void
    {
        fc_late_fee_cache_store($pdo);
    }
}

/**
 * Self-healing schema migration for Conditional Monthly Late Fee Engine.
 */
if (!function_exists('fc_ensure_late_fee_schema')) {
    function fc_ensure_late_fee_schema(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'fc_late_fee_schema')) {
            return;
        }
        try {
            $col = $pdo->query("SHOW COLUMNS FROM `finance_account_heads` LIKE 'is_late_fee'")->fetch();
            if (!$col) {
                $pdo->exec("ALTER TABLE `finance_account_heads` ADD COLUMN `is_late_fee` TINYINT(1) NOT NULL DEFAULT 0");
            }
        } catch (Throwable $e) {
            // টেবিল না থাকলে বা অল্টার করা না গেলে নীরবে এড়িয়ে যাওয়া
        }
        try {
            $col2 = $pdo->query("SHOW COLUMNS FROM `finance_monthly_fee_settings` LIKE 'late_fee_due_day'")->fetch();
            if (!$col2) {
                $pdo->exec("ALTER TABLE `finance_monthly_fee_settings` ADD COLUMN `late_fee_due_day` TINYINT NOT NULL DEFAULT 10");
            }
        } catch (Throwable $e) {
            // টেবিল না থাকলে নীরবে এড়িয়ে যাওয়া
        }
    }
}

if (!function_exists('fc_is_late_fee_head')) {
    function fc_is_late_fee_head(array $head): bool
    {
        if ((int) ($head['is_late_fee'] ?? 0) === 1) {
            return true;
        }
        $label = (string) ($head['ac_head'] ?? ($head['name'] ?? ''));
        return $label !== '' && preg_match('/late[\s_-]*fee|লেট[\s_-]*ফি|বিলম্ব[\s_-]*ফি/iu', $label) === 1;
    }
}

if (!function_exists('fc_late_fee_head_ids')) {
    function fc_late_fee_head_ids(PDO $pdo): array
    {
        fc_ensure_late_fee_schema($pdo);
        $cached = fc_late_fee_cache_store($pdo, 'late_head_ids');
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $ids = $pdo->query("SELECT id FROM finance_account_heads WHERE is_late_fee = 1")->fetchAll(PDO::FETCH_COLUMN);
            $map = array_flip(array_map('intval', $ids));
        } catch (Throwable $e) {
            $map = [];
        }
        fc_late_fee_cache_store($pdo, 'late_head_ids', null, $map);
        return $map;
    }
}

if (!function_exists('fc_late_fee_due_day')) {
    function fc_late_fee_due_day(PDO $pdo, int $session_id, int $class_id, ?int $setting_id = null): int
    {
        fc_ensure_late_fee_schema($pdo);
        $cache_key = $session_id . '|' . $class_id . '|' . (int) ($setting_id ?? 0);
        $cached = fc_late_fee_cache_store($pdo, 'due_days', $cache_key);
        if ($cached !== null) {
            return (int) $cached;
        }

        $due_day = 10;
        try {
            $val = false;
            if ($setting_id !== null && $setting_id > 0) {
                $st = $pdo->prepare("SELECT late_fee_due_day FROM finance_monthly_fee_settings WHERE id = ? LIMIT 1");
                $st->execute([$setting_id]);
                $val = $st->fetchColumn();
            }
            if ($val === false && $session_id > 0 && $class_id > 0) {
                $st = $pdo->prepare(
                    "SELECT late_fee_due_day FROM finance_monthly_fee_settings
                     WHERE session_id = ? AND class_id = ?
                     ORDER BY (status = 'Active') DESC, id ASC LIMIT 1"
                );
                $st->execute([$session_id, $class_id]);
                $val = $st->fetchColumn();
            }
            if ($val !== false && $val !== null && (int) $val > 0) {
                $due_day = max(1, min(31, (int) $val));
            }
        } catch (Throwable $e) {
            $due_day = 10;
        }

        fc_late_fee_cache_store($pdo, 'due_days', $cache_key, $due_day);
        return $due_day;
    }
}

if (!function_exists('fc_session_calendar_year')) {
    function fc_session_calendar_year(PDO $pdo, int $session_id, int $month, string $fallback_date): int
    {
        $fallback_year = (int) substr($fallback_date, 0, 4);
        if ($session_id <= 0) {
            return $fallback_year;
        }

        $sess = fc_late_fee_cache_store($pdo, 'sessions', $session_id);
        if ($sess === null) {
            try {
                $st = $pdo->prepare("SELECT session_name, short_code, is_fiscal_year, start_month, end_month FROM academic_sessions WHERE id = ? LIMIT 1");
                $st->execute([$session_id]);
                $sess = $st->fetch() ?: [];
            } catch (Throwable $e) {
                $sess = [];
            }
            fc_late_fee_cache_store($pdo, 'sessions', $session_id, $sess);
        }

        if (!$sess) {
            return $fallback_year;
        }

        $month_map = [
            'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4, 'may' => 5, 'june' => 6,
            'july' => 7, 'august' => 8, 'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        ];
        $start_m = $month_map[strtolower(trim((string) ($sess['start_month'] ?? '')))] ?? 1;
        $end_m   = $month_map[strtolower(trim((string) ($sess['end_month'] ?? '')))] ?? 12;
        $sname   = trim((string) ($sess['session_name'] ?? ''));

        if (preg_match('/\b(19\d{2}|20\d{2})\s*[-\/–]\s*(19\d{2}|20\d{2}|\d{2})\b/u', $sname, $m)) {
            $y1 = (int) $m[1];
            $y2 = strlen($m[2]) === 2 ? (int) (substr($m[1], 0, 2) . $m[2]) : (int) $m[2];
            if ($start_m > $end_m) {
                return $month >= $start_m ? $y1 : $y2;
            }
            return $y1;
        }

        if (preg_match('/\b(19\d{2}|20\d{2})\b/', $sname, $m)) {
            $y1 = (int) $m[1];
            if ($start_m > $end_m) {
                return $month >= $start_m ? $y1 : ($y1 + 1);
            }
            return $y1;
        }

        $short_code = trim((string) ($sess['short_code'] ?? ''));
        if (preg_match('/^(\d{2})$/', $short_code, $m)) {
            $y1 = 2000 + (int) $m[1];
            if ($start_m > $end_m) {
                return $month >= $start_m ? $y1 : ($y1 + 1);
            }
            return $y1;
        }

        return $fallback_year;
    }
}

if (!function_exists('fc_late_fee_cutoff_date')) {
    function fc_late_fee_cutoff_date(PDO $pdo, int $session_id, int $class_id, int $month, string $today, ?int $setting_id = null): string
    {
        $due_day = fc_late_fee_due_day($pdo, $session_id, $class_id, $setting_id);
        $year = fc_session_calendar_year($pdo, $session_id, $month, $today);
        $days_in_month = (int) date('t', strtotime(sprintf('%04d-%02d-01', $year, $month)));
        $effective_day = min(max(1, $due_day), max(1, $days_in_month));
        return sprintf('%04d-%02d-%02d', $year, $month, $effective_day);
    }
}

/**
 * Conditional Monthly Late Fee Policy:
 * - নির্দিষ্ট তারিখের (due_day) আগে বা সমান তারিখে, অথবা মূল (non-late-fee) বকেয়া ০ হলে
 *   অপরিশোধিত Late Fee চার্জ হবে না; আগে থেকে কিছু পরিশোধ হয়ে থাকলে ঐতিহাসিক রসিদ ঠিক রাখতে
 *   payable = paid এবং dues = 0.0 রাখা হবে।
 */
if (!function_exists('fc_apply_late_fee_policy')) {
    function fc_apply_late_fee_policy(PDO $pdo, int $session_id, int $class_id, int $month, array $items, ?string $as_of_date = null, ?int $setting_id = null): array
    {
        if ($month < 1 || $month > 12 || !$items) {
            return $items;
        }

        $db_late_ids = fc_late_fee_head_ids($pdo);
        $core_dues = 0.0;
        $has_late_fee = false;
        $late_flags = [];

        foreach ($items as $idx => $it) {
            $hid = (int) ($it['ac_head_id'] ?? 0);
            $is_late = $hid > 0 && (fc_is_late_fee_head($it) || isset($db_late_ids[$hid]));
            $late_flags[$idx] = $is_late;
            if ($is_late) {
                $has_late_fee = true;
            } else {
                $core_dues += (float) ($it['dues'] ?? 0);
            }
        }

        if (!$has_late_fee) {
            return $items;
        }

        $today = ($as_of_date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $as_of_date))
            ? $as_of_date
            : date('Y-m-d');
        $cutoff_date = fc_late_fee_cutoff_date($pdo, $session_id, $class_id, $month, $today, $setting_id);

        if ($today <= $cutoff_date || $core_dues <= 0.001) {
            $filtered = [];
            foreach ($items as $idx => $it) {
                if (!$late_flags[$idx]) {
                    $filtered[] = $it;
                    continue;
                }
                $paid = round((float) ($it['paid'] ?? 0), 2);
                if ($paid > 0) {
                    $it['payable'] = $paid;
                    $it['dues'] = 0.0;
                    $it['is_late_fee'] = 1;
                    $filtered[] = $it;
                }
            }
            return $filtered;
        }

        foreach ($items as $idx => &$it) {
            if ($late_flags[$idx]) {
                $it['is_late_fee'] = 1;
            }
        }
        unset($it);

        return $items;
    }
}

/**
 * একটা Student-এর জন্য কোন Fee Setting (Monthly / Admission) প্রযোজ্য সেটা বেছে নেওয়া।
 *
 * আগে সব জায়গায় শুধু Session+Class মিলিয়ে "প্রথম Setting" (ORDER BY id LIMIT 1) নেওয়া হতো — ফলে একই Class-এ
 * Section/Shift/Gender/Applicability ভেদে একাধিক Setting থাকলে (যেমন FIVE-A আলাদা, FIVE-C আলাদা) সবাই প্রথমটার
 * ফিই পেত; পরের Setting-এ যোগ করা Fee (যেমন Exam Fee) Collection-এ কখনোই আসত না।
 *
 * এখন Student-এর নিজের Shift/Section/Gender মিলিয়ে বাছা হয় (Admission Fees / Student Import-এ যে নিয়মে মিল হয় তাই):
 *   Setting-এর shift_id/section_id = 0 (সব) অথবা Student-এর সাথে মেলে, gender ফাঁকা (সব) অথবা মেলে।
 * একাধিক মিললে যেটা বেশি নির্দিষ্ট (Section > Shift > Gender) সেটা; সমান হলে Monthly-তে Applicability
 * (All > ExceptDiscount > New), তারপর ছোট id। কোনোটাই না মিললে আগের মতো প্রথম Setting-এ ফিরে যায় (কিছু ভাঙে না)।
 */
if (!function_exists('sfc_pick_fee_setting')) {
    function sfc_pick_fee_setting(PDO $pdo, string $table, int $student_id, int $session_id, int $class_id): int
    {
        if (!in_array($table, ['finance_monthly_fee_settings', 'finance_admission_fee_settings'], true)) { return 0; }
        static $stu_cache = [];
        if (!array_key_exists($student_id, $stu_cache)) {
            try {
                $st = $pdo->prepare("SELECT shift_id, section_id, gender FROM students WHERE id = ?");
                $st->execute([$student_id]);
                $stu_cache[$student_id] = $st->fetch() ?: [];
            } catch (PDOException $e) {
                $stu_cache[$student_id] = [];
            }
        }
        $stu = $stu_cache[$student_id];
        $shift = (int) ($stu['shift_id'] ?? 0);
        $section = (int) ($stu['section_id'] ?? 0);
        $gender = (string) ($stu['gender'] ?? '');

        $q = $pdo->prepare("SELECT * FROM `$table` WHERE session_id = ? AND class_id = ? ORDER BY id ASC");
        $q->execute([$session_id, $class_id]);
        $rows = $q->fetchAll();
        if (!$rows) { return 0; }

        $app_rank = ['All' => 2, 'ExceptDiscount' => 1, 'New' => 0];
        $best_id = 0; $best_score = -1;
        foreach ($rows as $r) {
            $r_shift = (int) ($r['shift_id'] ?? 0);
            $r_sec = (int) ($r['section_id'] ?? 0);
            $r_gender = (string) ($r['gender'] ?? '');
            if (($r['status'] ?? 'Active') === 'Inactive') { continue; }
            if ($r_shift !== 0 && $r_shift !== $shift) { continue; }
            if ($r_sec !== 0 && $r_sec !== $section) { continue; }
            if ($r_gender !== '' && strcasecmp($r_gender, $gender) !== 0) { continue; }
            $score = ($r_sec ? 400 : 0) + ($r_shift ? 200 : 0) + ($r_gender !== '' ? 100 : 0);
            if ($table === 'finance_monthly_fee_settings') { $score += $app_rank[$r['applicability'] ?? 'New'] ?? 0; }
            if ($score > $best_score) { $best_score = $score; $best_id = (int) $r['id']; } // সমান হলে ছোট id-ই থাকে (id ASC)
        }
        return $best_id; // ম্যাচ না হলে 0 (নিষ্ক্রিয় বা ভিন্ন শ্রেণি/জেন্ডার সেটিং ফলব্যাক করা হবে না)
    }
}

if (!function_exists('fc_distribute_lump_paid')) {
    /**
     * Quick Collection-এর legacy lump-sum (ac_head_id IS NULL) পেমেন্ট আগে মূল ফি হেডগুলোতে
     * বণ্টন করে, তারপর কেবল প্রয়োজন হলে Late Fee হেডে বণ্টন করে — যাতে বর্ণানুক্রমিক
     * নামের কারণে অপ্রাপ্য Late Fee-তে টাকা আটকে না যায়।
     */
    function fc_distribute_lump_paid(array &$items, float $lump_paid): float
    {
        $rem = round($lump_paid, 2);
        if ($rem <= 0) {
            return 0.0;
        }
        foreach ([false, true] as $apply_late) {
            foreach ($items as &$it) {
                if ($rem <= 0) {
                    break 2;
                }
                if ((int) ($it['ac_head_id'] ?? 0) <= 0 || ($it['dues'] ?? 0) <= 0) {
                    continue;
                }
                $is_late = !empty($it['is_late_fee']);
                if ($is_late !== $apply_late) {
                    continue;
                }
                $apply = min((float) $it['dues'], $rem);
                $it['paid'] = round((float) $it['paid'] + $apply, 2);
                $it['dues'] = max(0, round((float) $it['dues'] - $apply, 2));
                $rem = round($rem - $apply, 2);
            }
            unset($it);
        }
        return $rem;
    }
}

if (!function_exists('sfc_resolve_period')) {
    function sfc_resolve_period(PDO $pdo, int $student_id, int $session_id, int $class_id, int $period, array $fee_heads): array
    {
        fc_ensure_late_fee_schema($pdo);
        $base_map = [];
        $csid = 0;
        if ($period === 0) {
            $a = $pdo->prepare("SELECT ac_head_id, amount FROM finance_student_admission_fees WHERE student_id = ? AND session_id = ?");
            $a->execute([$student_id, $session_id]);
            $rows = $a->fetchAll();
            if ($rows) {
                foreach ($rows as $r) { $base_map[(int) $r['ac_head_id']] = (float) $r['amount']; }
            } else {
                $csid = sfc_pick_fee_setting($pdo, 'finance_admission_fee_settings', $student_id, $session_id, $class_id);
                if ($csid) {
                    $ci = $pdo->prepare("SELECT ac_head_id, amount FROM finance_admission_fee_items WHERE setting_id = ?");
                    $ci->execute([$csid]);
                    foreach ($ci->fetchAll() as $r) { $base_map[(int) $r['ac_head_id']] = (float) $r['amount']; }
                }
            }
        } else {
            $m = $pdo->prepare("SELECT ac_head_id, amount FROM finance_student_monthly_fees WHERE student_id = ? AND session_id = ? AND month = ?");
            $m->execute([$student_id, $session_id, $period]);
            $rows = $m->fetchAll();
            if ($rows) {
                foreach ($rows as $r) { $base_map[(int) $r['ac_head_id']] = (float) $r['amount']; }
            } else {
                $csid = sfc_pick_fee_setting($pdo, 'finance_monthly_fee_settings', $student_id, $session_id, $class_id);
                if ($csid) {
                    $ci = $pdo->prepare("SELECT ac_head_id, amount FROM finance_monthly_fee_items WHERE setting_id = ? AND month = ?");
                    $ci->execute([$csid, $period]);
                    foreach ($ci->fetchAll() as $r) { $base_map[(int) $r['ac_head_id']] = (float) $r['amount']; }
                }
            }
        }

        // period = 0 (Admission)-এর জন্যও ওয়েভার এপ্লাই হবে — আগে এখানে "if ($period > 0)" গার্ড
        // থাকায় Admission Fee-এর উপর ওয়েভার দেওয়া থাকলেও এই পেজে সেটা কখনো দেখাতো/এপ্লাই হতো না।
        $waiver_map = [];
        $w = $pdo->prepare("SELECT ac_head_id, waiver_type, waiver_value FROM finance_student_waivers WHERE student_id = ? AND session_id = ? AND month = ? AND status = 'Active'");
        $w->execute([$student_id, $session_id, $period]);
        foreach ($w->fetchAll() as $r) {
            $waiver_map[(int) $r['ac_head_id']][] = ['type' => $r['waiver_type'], 'value' => (float) $r['waiver_value']];
        }

        $period_type = $period === 0 ? 'Admission' : 'Monthly';
        $paid_map = [];
        $p = $pdo->prepare("SELECT ac_head_id, COALESCE(SUM(amount),0) AS paid_amt FROM finance_fee_collections WHERE student_id = ? AND session_id = ? AND period_type = ? AND month = ? AND status = 'Paid' GROUP BY ac_head_id");
        $p->execute([$student_id, $session_id, $period_type, $period]);
        $lump_paid = 0.0;
        foreach ($p->fetchAll() as $r) {
            if ($r['ac_head_id'] === null) { $lump_paid += (float) $r['paid_amt']; continue; }
            $paid_map[(int) $r['ac_head_id']] = (float) $r['paid_amt'];
        }

        $db_late_ids = fc_late_fee_head_ids($pdo);
        $items = [];
        foreach ($fee_heads as $fh) {
            $hid = (int) $fh['id'];
            if (!isset($base_map[$hid]) || $base_map[$hid] <= 0) { continue; }
            $base = $base_map[$hid];
            $waived = 0.0;
            if (!empty($waiver_map[$hid])) {
                foreach ($waiver_map[$hid] as $wv) {
                    $waived += $wv['type'] === 'Percentage'
                        ? round($base * $wv['value'] / 100, 2)
                        : $wv['value'];
                }
                $waived = min(round($waived, 2), $base);
            }
            $payable = round($base - $waived, 2);
            $paid = $paid_map[$hid] ?? 0.0;
            $dues = max(0, round($payable - $paid, 2));
            $is_late = (fc_is_late_fee_head($fh) || isset($db_late_ids[$hid])) ? 1 : 0;
            $items[] = [
                'ac_head_id'  => $hid,
                'name'        => trim($fh['ac_code'] . ' ' . $fh['ac_head']),
                'base'        => $base,
                'waived'      => $waived,
                'paid'        => $paid,
                'payable'     => $payable,
                'dues'        => $dues,
                'is_late_fee' => $is_late,
            ];
        }

        if ($lump_paid > 0) {
            $rem = fc_distribute_lump_paid($items, $lump_paid);
            if ($rem > 0) {
                $items[] = ['ac_head_id' => 0, 'name' => 'Already Collected (Quick Collection Surplus)', 'base' => 0, 'waived' => 0, 'paid' => $rem, 'payable' => 0, 'dues' => 0, 'is_late_fee' => 0];
            }
        }

        if ($period >= 1 && $period <= 12) {
            $items = fc_apply_late_fee_policy($pdo, $session_id, $class_id, $period, $items, null, $csid ?: null);
        }

        return $items;
    }
}
