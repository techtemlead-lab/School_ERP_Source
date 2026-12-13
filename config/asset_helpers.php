<?php
/**
 * config/asset_helpers.php
 * -----------------------------------------------------------
 * School Asset Management Module — Shared Schema, Helpers,
 * Preset Units, Code Generator, Badges, CSV & Print Utilities.
 */

if (!function_exists('asset_e')) {
    function asset_e($val): string
    {
        return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('asset_units')) {
    function asset_units(): array
    {
        return [
            'টি (Pcs)',
            'শতক (Decimal)',
            'কাঠা',
            'বর্গফুট (Sq.Ft)',
            'কক্ষ (Room)',
            'সেট (Set)',
        ];
    }
}

if (!function_exists('asset_conditions')) {
    function asset_conditions(): array
    {
        return ['Good', 'Needs Repair', 'Damaged', 'Disposed'];
    }
}

if (!function_exists('asset_log_types')) {
    function asset_log_types(): array
    {
        return ['Maintenance', 'Repair', 'Inspection', 'Disposal'];
    }
}

if (!function_exists('asset_presets')) {
    /**
     * Quick-preset chips for fast entry in admin/asset_items.php.
     */
    function asset_presets(): array
    {
        return [
            [
                'label' => 'Land (শতক)',
                'icon'  => 'fa-map-location-dot',
                'name'  => 'School Campus Land',
                'cat'   => 'LND',
                'unit'  => 'শতক (Decimal)',
            ],
            [
                'label' => 'Building (বর্গফুট)',
                'icon'  => 'fa-building',
                'name'  => 'Academic Building',
                'cat'   => 'LND',
                'unit'  => 'বর্গফুট (Sq.Ft)',
            ],
            [
                'label' => 'Classroom (কক্ষ)',
                'icon'  => 'fa-door-open',
                'name'  => 'Classroom',
                'cat'   => 'FRN',
                'unit'  => 'কক্ষ (Room)',
            ],
            [
                'label' => 'Student Bench (টি)',
                'icon'  => 'fa-chair',
                'name'  => 'Student High-Low Bench',
                'cat'   => 'FRN',
                'unit'  => 'টি (Pcs)',
            ],
            [
                'label' => 'Chair / Table (টি)',
                'icon'  => 'fa-table',
                'name'  => 'Teacher Chair & Table',
                'cat'   => 'FRN',
                'unit'  => 'টি (Pcs)',
            ],
            [
                'label' => 'Computer / Laptop (টি)',
                'icon'  => 'fa-desktop',
                'name'  => 'Desktop Computer',
                'cat'   => 'ITE',
                'unit'  => 'টি (Pcs)',
            ],
            [
                'label' => 'Printer / Projector (টি)',
                'icon'  => 'fa-print',
                'name'  => 'Laser Printer',
                'cat'   => 'ITE',
                'unit'  => 'টি (Pcs)',
            ],
        ];
    }
}

if (!function_exists('asset_ensure_tables')) {
    /**
     * Idempotent schema creation & default category seeding.
     */
    function asset_ensure_tables(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'asset_tables')) {
            return;
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                name_bn VARCHAR(150) NULL,
                code VARCHAR(30) NULL,
                description VARCHAR(255) NULL,
                status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                asset_code VARCHAR(40) NOT NULL,
                name VARCHAR(150) NOT NULL,
                category_id INT NOT NULL,
                quantity DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                unit VARCHAR(40) NOT NULL DEFAULT 'টি (Pcs)',
                location VARCHAR(150) NULL,
                serial_no VARCHAR(100) NULL,
                purchase_date DATE NULL,
                unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                total_cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                current_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                condition_status ENUM('Good','Needs Repair','Damaged','Disposed') NOT NULL DEFAULT 'Good',
                assigned_to VARCHAR(120) NULL,
                vendor_name VARCHAR(120) NULL,
                warranty_expiry DATE NULL,
                notes TEXT NULL,
                status ENUM('Active','Archived') NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_category (category_id),
                KEY idx_condition (condition_status),
                KEY idx_status (status),
                KEY idx_code (asset_code)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        try {
            $aiCols = $pdo->query("SHOW COLUMNS FROM asset_items")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('vendor_name', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN vendor_name VARCHAR(120) NULL AFTER assigned_to");
            }
            if (!in_array('warranty_expiry', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN warranty_expiry DATE NULL AFTER purchase_date");
            }
        } catch (Throwable $e) {}

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_maintenance_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                asset_id INT NOT NULL,
                log_type ENUM('Maintenance','Repair','Inspection','Disposal') NOT NULL DEFAULT 'Maintenance',
                log_date DATE NOT NULL,
                cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                vendor_or_person VARCHAR(120) NULL,
                details TEXT NULL,
                new_condition VARCHAR(30) NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_asset (asset_id),
                KEY idx_log_date (log_date),
                KEY idx_type (log_type)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $count = (int) $pdo->query("SELECT COUNT(*) FROM asset_categories")->fetchColumn();
        if ($count === 0) {
            $defaults = [
                ['Land & Building', 'জমি ও ভবন', 'LND', 'School land plots, campus grounds, academic & admin buildings'],
                ['Classroom & Furniture', 'শ্রেণিকক্ষ ও আসবাবপত্র', 'FRN', 'Classrooms, student benches, desks, chairs, tables, almirahs'],
                ['IT & Electronics', 'কম্পিউটার ও ইলেকট্রনিক্স', 'ITE', 'Computers, laptops, printers, projectors, CCTV, fans & AC'],
                ['Lab & Library', 'ল্যাব ও লাইব্রেরি', 'LAB', 'Science lab apparatus, bookshelves, smart boards'],
                ['Sports & Co-curricular', 'খেলাধুলা ও সাংস্কৃতিক', 'SPT', 'Sports equipment, sound systems, cultural instruments'],
                ['Transport & Utility', 'যানবাহন ও ইউটিলিটি', 'TRN', 'School vehicles, generators, water pumps, solar systems'],
            ];
            $ins = $pdo->prepare(
                "INSERT INTO asset_categories (name, name_bn, code, description, status) VALUES (?, ?, ?, ?, 'Active')"
            );
            foreach ($defaults as $cat) {
                $ins->execute($cat);
            }
        }
    }
}

if (!function_exists('asset_generate_code')) {
    function asset_generate_code(PDO $pdo): string
    {
        $maxNum = 0;
        $rows = $pdo->query("SELECT asset_code FROM asset_items WHERE asset_code LIKE 'AST-%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $code) {
            if (preg_match('/^AST-(\d+)$/i', (string) $code, $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }
        $next = max($maxNum + 1, 1);
        $chk = $pdo->prepare("SELECT COUNT(*) FROM asset_items WHERE asset_code = ?");
        for ($i = 0; $i < 50; $i++) {
            $candidate = 'AST-' . str_pad((string) ($next + $i), 4, '0', STR_PAD_LEFT);
            $chk->execute([$candidate]);
            if ((int) $chk->fetchColumn() === 0) {
                return $candidate;
            }
        }
        return 'AST-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }
}

if (!function_exists('asset_condition_badge')) {
    function asset_condition_badge(string $condition): string
    {
        $map = [
            'Good'         => ['bg-success', 'Good'],
            'Needs Repair' => ['bg-warning text-dark', 'Needs Repair'],
            'Damaged'      => ['bg-danger', 'Damaged'],
            'Disposed'     => ['bg-secondary', 'Disposed'],
        ];
        $meta = $map[$condition] ?? ['bg-light text-dark border', $condition];
        return '<span class="badge ' . $meta[0] . '">' . asset_e($meta[1]) . '</span>';
    }
}

if (!function_exists('asset_log_type_badge')) {
    function asset_log_type_badge(string $type): string
    {
        $map = [
            'Maintenance' => ['bg-info text-dark', 'Maintenance'],
            'Repair'      => ['bg-warning text-dark', 'Repair'],
            'Inspection'  => ['bg-primary', 'Inspection'],
            'Disposal'    => ['bg-danger', 'Disposal'],
        ];
        $meta = $map[$type] ?? ['bg-secondary', $type];
        return '<span class="badge ' . $meta[0] . '">' . asset_e($meta[1]) . '</span>';
    }
}

if (!function_exists('asset_money')) {
    function asset_money($amount): string
    {
        return '৳' . number_format((float) $amount, 2);
    }
}

if (!function_exists('asset_qty_fmt')) {
    function asset_qty_fmt($qty): string
    {
        $f = (float) $qty;
        if (abs($f - round($f)) < 0.0001) {
            return number_format($f, 0);
        }
        return rtrim(rtrim(number_format($f, 2, '.', ','), '0'), '.');
    }
}

if (!function_exists('asset_scoped_item')) {
    function asset_scoped_item(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $where = ['id = ?'];
        $params = [$id];
        if (function_exists('branch_apply_filter')) {
            branch_apply_filter($where, $params, 'branch_id');
        }
        $st = $pdo->prepare('SELECT * FROM asset_items WHERE ' . implode(' AND ', $where) . ' LIMIT 1');
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('asset_scoped_log')) {
    function asset_scoped_log(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $where = ['l.id = ?'];
        $params = [$id];
        if (function_exists('branch_apply_filter')) {
            branch_apply_filter($where, $params, 'l.branch_id');
        }
        $st = $pdo->prepare(
            'SELECT l.*, i.asset_code, i.name AS asset_name FROM asset_maintenance_logs l
             LEFT JOIN asset_items i ON i.id = l.asset_id
             WHERE ' . implode(' AND ', $where) . ' LIMIT 1'
        );
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('asset_branch_map')) {
    function asset_branch_map(PDO $pdo): array
    {
        $map = [];
        try {
            $rows = $pdo->query("SELECT id, branch_name, short_name FROM branches ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $map[(int) $r['id']] = $r['short_name'] ?: $r['branch_name'];
            }
        } catch (Throwable $e) {
            $map = [];
        }
        return $map;
    }
}

if (!function_exists('asset_csv_cell')) {
    function asset_csv_cell($value): string
    {
        $s = (string) ($value ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }
}

if (!function_exists('asset_export_csv')) {
    function asset_export_csv(string $filename, array $headers, array $rows): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename) . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $headers);
        foreach ($rows as $row) {
            fputcsv($out, array_map('asset_csv_cell', $row));
        }
        fclose($out);
        exit();
    }
}

if (!function_exists('asset_print_signature_bar')) {
    function asset_print_signature_bar(): string
    {
        return '<div class="d-none d-print-flex justify-content-between align-items-end mt-5 pt-4 px-2" style="page-break-inside:avoid;">'
            . '<div class="text-center" style="width:28%;border-top:1px solid #334155;padding-top:5px;font-size:11px;font-weight:600;">Prepared By / Store Keeper</div>'
            . '<div class="text-center" style="width:28%;border-top:1px solid #334155;padding-top:5px;font-size:11px;font-weight:600;">Checked By / Accounts</div>'
            . '<div class="text-center" style="width:28%;border-top:1px solid #334155;padding-top:5px;font-size:11px;font-weight:600;">Approved By / Principal</div>'
            . '</div>';
    }
}
