<?php
/**
 * config/website_directory_categories.php
 * -----------------------------------------------------------
 * ওয়েবসাইটে শিক্ষক, স্টাফ ও কমিটির ক্যাটাগরি-ভিত্তিক প্রদর্শন ও সিরিয়াল অর্ডারিং ইঞ্জিন।
 * উদাহরণ:
 *   1) Principal & Vice Principal (Spotlight Row)
 *   2) Senior Teachers (Grid)
 *   3) Assistant Teachers (Grid)
 *   4) Administrative Staff (Grid)
 */

if (!function_exists('wdc_ensure_schema')) {
function wdc_ensure_schema(PDO $pdo): void
{
    static $done = [];
    try {
        $dbKey = spl_object_id($pdo) . ':' . (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    } catch (Throwable $e) {
        $dbKey = (string) spl_object_id($pdo);
    }
    if (isset($done[$dbKey])) {
        return;
    }

    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS website_staff_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                category_name VARCHAR(120) NOT NULL,
                category_name_bn VARCHAR(120) NULL,
                applies_to ENUM('All','Teachers','Staffs','Committee') NOT NULL DEFAULT 'All',
                layout_style ENUM('spotlight','grid') NOT NULL DEFAULT 'grid',
                sort_order INT NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        if ($pdo->query("SHOW TABLES LIKE 'employees'")->fetch()) {
            $cols = $pdo->query("SHOW COLUMNS FROM employees")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('website_category_id', $cols, true)) {
                try { $pdo->exec("ALTER TABLE employees ADD COLUMN website_category_id INT NULL DEFAULT NULL"); } catch (Throwable $e) {}
            }
            if (!in_array('website_cat_order', $cols, true)) {
                try { $pdo->exec("ALTER TABLE employees ADD COLUMN website_cat_order INT NULL DEFAULT NULL"); } catch (Throwable $e) {}
            }
        }
    } catch (Throwable $e) {
        error_log('wdc_ensure_schema error: ' . $e->getMessage());
    }

    $done[$dbKey] = true;
}
}

if (!function_exists('wdc_list_categories')) {
function wdc_list_categories(PDO $pdo, bool $only_active = false): array
{
    wdc_ensure_schema($pdo);
    try {
        $sql = "SELECT c.*,
                       (SELECT COUNT(*) FROM employees e WHERE e.website_category_id = c.id AND e.status = 'Active' AND e.is_current = 1) AS member_count
                FROM website_staff_categories c"
            . ($only_active ? " WHERE c.is_active = 1" : "")
            . " ORDER BY c.sort_order ASC, c.id ASC";
        return $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}
}

if (!function_exists('wdc_normalize_orders')) {
function wdc_normalize_orders(PDO $pdo): void
{
    wdc_ensure_schema($pdo);
    $rows = $pdo->query("SELECT id FROM website_staff_categories ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);
    $upd = $pdo->prepare("UPDATE website_staff_categories SET sort_order = ? WHERE id = ?");
    $i = 1;
    foreach ($rows as $cid) {
        $upd->execute([$i++, (int) $cid]);
    }
}
}

if (!function_exists('wdc_move_category')) {
function wdc_move_category(PDO $pdo, int $id, string $dir): void
{
    wdc_normalize_orders($pdo);
    $rows = $pdo->query("SELECT id, sort_order FROM website_staff_categories ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $idx = null;
    foreach ($rows as $i => $r) {
        if ((int) $r['id'] === $id) {
            $idx = $i;
            break;
        }
    }
    if ($idx === null) {
        return;
    }
    $swapIdx = ($dir === 'up') ? ($idx - 1) : ($idx + 1);
    if (!isset($rows[$swapIdx])) {
        return;
    }
    $a = $rows[$idx];
    $b = $rows[$swapIdx];
    $upd = $pdo->prepare("UPDATE website_staff_categories SET sort_order = ? WHERE id = ?");
    $upd->execute([(int) $b['sort_order'], (int) $a['id']]);
    $upd->execute([(int) $a['sort_order'], (int) $b['id']]);
}
}

if (!function_exists('wdc_seed_presets')) {
function wdc_seed_presets(PDO $pdo): int
{
    wdc_ensure_schema($pdo);
    $presets = [
        ['Principal & Vice Principal', 'অধ্যক্ষ ও উপাধ্যক্ষ', 'Teachers', 'spotlight', 1],
        ['Senior Teachers', 'সিনিয়র শিক্ষকবৃন্দ', 'Teachers', 'grid', 2],
        ['Assistant Teachers', 'সহকারী শিক্ষকবৃন্দ', 'Teachers', 'grid', 3],
        ['Administrative Staff', 'কর্মকর্তা ও কর্মচারীবৃন্দ', 'Staffs', 'grid', 4],
    ];
    $existing = [];
    foreach ($pdo->query("SELECT category_name FROM website_staff_categories")->fetchAll(PDO::FETCH_COLUMN) as $nm) {
        $existing[mb_strtolower(trim((string) $nm), 'UTF-8')] = true;
    }
    $ins = $pdo->prepare(
        "INSERT INTO website_staff_categories (category_name, category_name_bn, applies_to, layout_style, sort_order, is_active)
         VALUES (?, ?, ?, ?, ?, 1)"
    );
    $added = 0;
    foreach ($presets as $p) {
        $key = mb_strtolower($p[0], 'UTF-8');
        if (isset($existing[$key])) {
            continue;
        }
        $ins->execute($p);
        $added++;
    }
    wdc_normalize_orders($pdo);
    return $added;
}
}
