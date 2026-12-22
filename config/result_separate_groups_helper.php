<?php
/**
 * config/result_separate_groups_helper.php
 * Generic Separate Result Groups engine (e.g., Arabic, English Special, Hifz/Nazera, Practical).
 * Allows each school to define optional named groups of subjects whose results can be viewed/printed
 * independently without affecting existing separate / merged / exclude Arabic modes.
 */

if (!function_exists('rsg_ensure_schema')) {
    /**
     * Create result_separate_groups table idempotently.
     */
    function rsg_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $key = function_exists('spl_object_id') ? (string) spl_object_id($pdo) : 'default';
        if (!empty($done[$key])) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS result_separate_groups (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL DEFAULT 0,
                class_id INT NOT NULL DEFAULT 0,
                group_name VARCHAR(120) NOT NULL,
                subject_ids_json TEXT NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                sort_order INT NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_session_class (session_id, class_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done[$key] = true;
    }
}

if (!function_exists('rsg_load_active')) {
    /**
     * Load active Separate Result Groups for the given session and optional class.
     */
    function rsg_load_active(PDO $pdo, int $session_id = 0, int $class_id = 0): array
    {
        try {
            rsg_ensure_schema($pdo);
            $where = ["status = 'Active'"];
            $params = [];
            if ($session_id > 0) {
                $where[] = '(session_id = 0 OR session_id = ?)';
                $params[] = $session_id;
            }
            if ($class_id > 0) {
                $where[] = '(class_id = 0 OR class_id = ?)';
                $params[] = $class_id;
            }
            $st = $pdo->prepare(
                "SELECT * FROM result_separate_groups
                 WHERE " . implode(' AND ', $where) . "
                 ORDER BY sort_order ASC, id ASC"
            );
            $st->execute($params);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}

if (!function_exists('rsg_find_group')) {
    /**
     * Find a single Separate Result Group by ID.
     */
    function rsg_find_group(PDO $pdo, int $group_id): ?array
    {
        if ($group_id <= 0) {
            return null;
        }
        try {
            rsg_ensure_schema($pdo);
            $st = $pdo->prepare("SELECT * FROM result_separate_groups WHERE id = ? LIMIT 1");
            $st->execute([$group_id]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            return is_array($row) ? $row : null;
        } catch (Throwable $e) {
            return null;
        }
    }
}

if (!function_exists('rsg_group_subject_ids')) {
    /**
     * Decode clean integer subject IDs belonging to a Separate Result Group.
     */
    function rsg_group_subject_ids(array $group): array
    {
        $raw = json_decode((string) ($group['subject_ids_json'] ?? '[]'), true);
        if (!is_array($raw)) {
            return [];
        }
        return array_values(array_unique(array_filter(array_map('intval', $raw), static fn($v) => $v > 0)));
    }
}

if (!function_exists('rsg_filter_defs')) {
    /**
     * Filter a subject definition map to only subjects inside the given Separate Result Group.
     */
    function rsg_filter_defs(array $defs_all, array $group): array
    {
        $ids = rsg_group_subject_ids($group);
        if (!$ids) {
            return [];
        }
        $lookup = array_flip($ids);
        $out = [];
        foreach ($defs_all as $k => $def) {
            $sid = (int) ($def['subject_id'] ?? $k);
            if (isset($lookup[$sid])) {
                $out[$k] = $def;
            }
        }
        return $out;
    }
}

if (!function_exists('rsg_picker_options')) {
    /**
     * Build dropdown options combining base Arabic modes with custom Separate Result Groups.
     */
    function rsg_picker_options(
        PDO $pdo,
        int $session_id = 0,
        int $class_id = 0,
        bool $include_arabic_only = true,
        array $base = []
    ): array {
        $opts = $base ?: [
            'separate' => 'আরবি আলাদা ব্লকে',
            'merged'   => 'আরবি সহ (একসাথে)',
            'exclude'  => 'আরবি ছাড়া',
        ];
        if ($include_arabic_only && !isset($opts['arabic_only'])) {
            $opts['arabic_only'] = 'শুধু আরবি রেজাল্ট (Arabic Result)';
        }
        foreach (rsg_load_active($pdo, $session_id, $class_id) as $grp) {
            $opts['group:' . (int) $grp['id']] = 'আলাদা গ্রুপ: ' . $grp['group_name'];
        }
        return $opts;
    }
}

if (!function_exists('rsg_parse_group_id')) {
    /**
     * Extract numeric group ID from a picker mode value like 'group:12', or 0 otherwise.
     */
    function rsg_parse_group_id(string $mode): int
    {
        if (strpos($mode, 'group:') === 0) {
            return max(0, (int) substr($mode, 6));
        }
        return 0;
    }
}
