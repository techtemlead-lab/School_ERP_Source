<?php
/**
 * config/asset_helpers.php
 * -----------------------------------------------------------
 * School Asset Management Module — Shared Schema, Helpers,
 * Depreciation Engine, Custody Transfers, Physical Audits,
 * Offline Barcode/Tag SVG Generator, CSV & Print Utilities.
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

if (!function_exists('asset_funding_sources')) {
    function asset_funding_sources(): array
    {
        return [
            'School General Fund',
            'Government Grant',
            'Donation / Waqf',
            'PTA / Guardian Fund',
            'Development Fund',
            'Other',
        ];
    }
}

if (!function_exists('asset_depreciation_methods')) {
    function asset_depreciation_methods(): array
    {
        return ['None', 'Straight-Line', 'Reducing-Balance'];
    }
}

if (!function_exists('asset_transfer_types')) {
    function asset_transfer_types(): array
    {
        return ['Assignment', 'Transfer', 'Return'];
    }
}

if (!function_exists('asset_audit_statuses')) {
    function asset_audit_statuses(): array
    {
        return ['Pending', 'Found', 'Needs Repair', 'Damaged', 'Missing', 'Relocated'];
    }
}

if (!function_exists('asset_property_types')) {
    function asset_property_types(): array
    {
        return ['Campus Land', 'Academic Building', 'Hostel Building', 'Playground / Field', 'Commercial / Other'];
    }
}

if (!function_exists('asset_ownership_types')) {
    function asset_ownership_types(): array
    {
        return ['Own Land', 'Rented / Leased', 'Government Allotted', 'Waqf / Trust'];
    }
}

if (!function_exists('asset_acquisition_sources')) {
    function asset_acquisition_sources(): array
    {
        return [
            'Purchased by School',
            'Government Grant / Khas',
            'Donated / Waqf',
            'Private / Founder',
            'Community Fund',
            'Lease / Rental',
            'Other',
        ];
    }
}

if (!function_exists('asset_room_categories')) {
    function asset_room_categories(): array
    {
        return [
            'Class-Named Classroom',
            'Numbered Classroom',
            'Lab / Library',
            'Office / Staff Room',
            'Hall / Prayer Room',
            'Other Room',
        ];
    }
}

if (!function_exists('asset_borrower_types')) {
    function asset_borrower_types(): array
    {
        return ['Teacher', 'Staff', 'Student', 'Department', 'External'];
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
     * Idempotent schema creation, self-healing columns, & default category seeding.
     */
    function asset_ensure_tables(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'asset_tables_v4')) {
            return;
        }

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                name_bn VARCHAR(150) NULL,
                code VARCHAR(30) NULL,
                description VARCHAR(255) NULL,
                default_useful_life INT NULL DEFAULT 5,
                default_depreciation_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00,
                icon_class VARCHAR(60) NULL DEFAULT 'fa-cube',
                status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        try {
            $acCols = $pdo->query("SHOW COLUMNS FROM asset_categories")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('default_useful_life', $acCols, true)) {
                $pdo->exec("ALTER TABLE asset_categories ADD COLUMN default_useful_life INT NULL DEFAULT 5 AFTER description");
            }
            if (!in_array('default_depreciation_rate', $acCols, true)) {
                $pdo->exec("ALTER TABLE asset_categories ADD COLUMN default_depreciation_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00 AFTER default_useful_life");
            }
            if (!in_array('icon_class', $acCols, true)) {
                $pdo->exec("ALTER TABLE asset_categories ADD COLUMN icon_class VARCHAR(60) NULL DEFAULT 'fa-cube' AFTER default_depreciation_rate");
            }
        } catch (Throwable $e) {}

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
                room_id INT NULL,
                serial_no VARCHAR(100) NULL,
                purchase_date DATE NULL,
                warranty_expiry DATE NULL,
                unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                total_cost DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                current_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                depreciation_method ENUM('None','Straight-Line','Reducing-Balance') NOT NULL DEFAULT 'None',
                useful_life_years INT NULL,
                salvage_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                depreciation_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00,
                condition_status ENUM('Good','Needs Repair','Damaged','Disposed') NOT NULL DEFAULT 'Good',
                qty_good DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                qty_repair DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                qty_damaged DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                qty_disposed DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                assigned_to VARCHAR(120) NULL,
                vendor_name VARCHAR(120) NULL,
                invoice_no VARCHAR(80) NULL,
                funding_source VARCHAR(100) NULL,
                qr_token VARCHAR(64) NULL,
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
            if (!in_array('invoice_no', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN invoice_no VARCHAR(80) NULL AFTER vendor_name");
            }
            if (!in_array('funding_source', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN funding_source VARCHAR(100) NULL AFTER invoice_no");
            }
            if (!in_array('depreciation_method', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN depreciation_method ENUM('None','Straight-Line','Reducing-Balance') NOT NULL DEFAULT 'None' AFTER current_value");
            }
            if (!in_array('useful_life_years', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN useful_life_years INT NULL AFTER depreciation_method");
            }
            if (!in_array('salvage_value', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN salvage_value DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER useful_life_years");
            }
            if (!in_array('depreciation_rate', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN depreciation_rate DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER salvage_value");
            }
            if (!in_array('qr_token', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN qr_token VARCHAR(64) NULL AFTER funding_source");
            }
            if (!in_array('room_id', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN room_id INT NULL AFTER location");
            }
            if (!in_array('qty_good', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN qty_good DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER condition_status");
            }
            if (!in_array('qty_repair', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN qty_repair DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_good");
            }
            if (!in_array('qty_damaged', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN qty_damaged DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_repair");
            }
            if (!in_array('qty_disposed', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN qty_disposed DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER qty_damaged");
            }
            if (!in_array('amc_provider', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN amc_provider VARCHAR(140) NULL AFTER warranty_expiry");
            }
            if (!in_array('amc_expiry', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN amc_expiry DATE NULL AFTER amc_provider");
            }
            if (!in_array('insurance_policy_no', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN insurance_policy_no VARCHAR(100) NULL AFTER amc_expiry");
            }
            if (!in_array('insurance_expiry', $aiCols, true)) {
                $pdo->exec("ALTER TABLE asset_items ADD COLUMN insurance_expiry DATE NULL AFTER insurance_policy_no");
            }
            $pdo->exec(
                "UPDATE asset_items
                 SET qty_good     = CASE WHEN condition_status = 'Good' THEN quantity ELSE 0 END,
                     qty_repair   = CASE WHEN condition_status = 'Needs Repair' THEN quantity ELSE 0 END,
                     qty_damaged  = CASE WHEN condition_status = 'Damaged' THEN quantity ELSE 0 END,
                     qty_disposed = CASE WHEN condition_status = 'Disposed' THEN quantity ELSE 0 END
                 WHERE quantity > 0 AND (qty_good + qty_repair + qty_damaged + qty_disposed) = 0"
            );
        } catch (Throwable $e) {}

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_maintenance_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                asset_id INT NOT NULL,
                log_type ENUM('Maintenance','Repair','Inspection','Disposal') NOT NULL DEFAULT 'Maintenance',
                log_date DATE NOT NULL,
                next_service_date DATE NULL,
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

        try {
            $amCols = $pdo->query("SHOW COLUMNS FROM asset_maintenance_logs")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('next_service_date', $amCols, true)) {
                $pdo->exec("ALTER TABLE asset_maintenance_logs ADD COLUMN next_service_date DATE NULL AFTER log_date");
            }
        } catch (Throwable $e) {}

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_transfers (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                asset_id INT NOT NULL,
                transfer_type ENUM('Assignment','Transfer','Return') NOT NULL DEFAULT 'Transfer',
                transfer_date DATE NOT NULL,
                from_location VARCHAR(150) NULL,
                to_location VARCHAR(150) NULL,
                from_custodian VARCHAR(120) NULL,
                to_custodian VARCHAR(120) NULL,
                handover_notes TEXT NULL,
                approved_by VARCHAR(120) NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_asset (asset_id),
                KEY idx_transfer_date (transfer_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_checkouts (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                checkout_no VARCHAR(40) NOT NULL,
                asset_id INT NOT NULL,
                borrower_type ENUM('Teacher','Staff','Student','Department','External') NOT NULL DEFAULT 'Teacher',
                borrower_name VARCHAR(120) NOT NULL,
                borrower_phone VARCHAR(30) NULL,
                quantity DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                checkout_date DATE NOT NULL,
                expected_return_date DATE NOT NULL,
                actual_return_date DATE NULL,
                return_condition VARCHAR(30) NULL,
                status ENUM('Checked Out','Returned','Overdue','Lost') NOT NULL DEFAULT 'Checked Out',
                notes VARCHAR(255) NULL,
                issued_by VARCHAR(100) NULL,
                returned_to VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_asset (asset_id),
                KEY idx_status (status),
                KEY idx_expected (expected_return_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_audits (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                audit_code VARCHAR(40) NOT NULL,
                title VARCHAR(150) NOT NULL,
                audit_date DATE NOT NULL,
                location_scope VARCHAR(150) NULL,
                auditor_name VARCHAR(120) NULL,
                status ENUM('Open','Completed') NOT NULL DEFAULT 'Open',
                remarks TEXT NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                completed_at DATETIME NULL,
                KEY idx_branch (branch_id),
                KEY idx_status (status),
                KEY idx_audit_date (audit_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_audit_items (
                id INT AUTO_INCREMENT PRIMARY KEY,
                audit_id INT NOT NULL,
                asset_id INT NOT NULL,
                expected_location VARCHAR(150) NULL,
                expected_qty DECIMAL(12,2) NOT NULL DEFAULT 1.00,
                verified_status ENUM('Pending','Found','Needs Repair','Damaged','Missing','Relocated') NOT NULL DEFAULT 'Pending',
                found_qty DECIMAL(12,2) NULL,
                remarks VARCHAR(255) NULL,
                verified_by VARCHAR(100) NULL,
                verified_at DATETIME NULL,
                UNIQUE KEY uniq_audit_asset (audit_id, asset_id),
                KEY idx_audit (audit_id),
                KEY idx_status (verified_status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_properties (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                property_code VARCHAR(40) NOT NULL,
                title VARCHAR(150) NOT NULL,
                property_type ENUM('Campus Land','Academic Building','Hostel Building','Playground / Field','Commercial / Other') NOT NULL DEFAULT 'Campus Land',
                ownership_type ENUM('Own Land','Rented / Leased','Government Allotted','Waqf / Trust') NOT NULL DEFAULT 'Own Land',
                acquisition_source ENUM('Purchased by School','Government Grant / Khas','Donated / Waqf','Private / Founder','Community Fund','Lease / Rental','Other') NOT NULL DEFAULT 'Purchased by School',
                area_qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                area_unit VARCHAR(40) NOT NULL DEFAULT 'শতক (Decimal)',
                mouza_dag_khatian VARCHAR(180) NULL,
                deed_no VARCHAR(80) NULL,
                estimated_value DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                monthly_rent DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                advance_deposit DECIMAL(14,2) NOT NULL DEFAULT 0.00,
                landlord_name VARCHAR(120) NULL,
                landlord_phone VARCHAR(30) NULL,
                lease_start DATE NULL,
                lease_expiry DATE NULL,
                rent_due_day TINYINT NULL DEFAULT 5,
                address VARCHAR(255) NULL,
                notes TEXT NULL,
                status ENUM('Active','Archived') NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_ownership (ownership_type),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS asset_rooms (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                room_name VARCHAR(100) NOT NULL,
                room_code VARCHAR(40) NULL,
                room_category ENUM('Class-Named Classroom','Numbered Classroom','Lab / Library','Office / Staff Room','Hall / Prayer Room','Other Room') NOT NULL DEFAULT 'Numbered Classroom',
                building_floor VARCHAR(100) NULL,
                seat_capacity INT NOT NULL DEFAULT 40,
                area_sqft DECIMAL(10,2) NULL,
                custodian_name VARCHAR(120) NULL,
                status ENUM('Active','Under Maintenance','Inactive') NOT NULL DEFAULT 'Active',
                notes VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_cat (room_category),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $count = (int) $pdo->query("SELECT COUNT(*) FROM asset_categories")->fetchColumn();
        if ($count === 0) {
            $defaults = [
                ['Land & Building', 'জমি ও ভবন', 'LND', 'School land plots, campus grounds, academic & admin buildings', 0, 0.00, 'fa-building-columns'],
                ['Classroom & Furniture', 'শ্রেণিকক্ষ ও আসবাবপত্র', 'FRN', 'Classrooms, student benches, desks, chairs, tables, almirahs', 10, 10.00, 'fa-chair'],
                ['IT & Electronics', 'কম্পিউটার ও ইলেকট্রনিক্স', 'ITE', 'Computers, laptops, printers, projectors, CCTV, fans & AC', 4, 25.00, 'fa-laptop-code'],
                ['Lab & Library', 'ল্যাব ও লাইব্রেরি', 'LAB', 'Science lab apparatus, bookshelves, smart boards', 7, 15.00, 'fa-flask-vial'],
                ['Sports & Co-curricular', 'খেলাধুলা ও সাংস্কৃতিক', 'SPT', 'Sports equipment, sound systems, cultural instruments', 5, 20.00, 'fa-futbol'],
                ['Transport & Utility', 'যানবাহন ও ইউটিলিটি', 'TRN', 'School vehicles, generators, water pumps, solar systems', 8, 15.00, 'fa-bus'],
            ];
            $ins = $pdo->prepare(
                "INSERT INTO asset_categories (name, name_bn, code, description, default_useful_life, default_depreciation_rate, icon_class, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active')"
            );
            foreach ($defaults as $cat) {
                $ins->execute($cat);
            }
        } else {
            try {
                $presetMeta = [
                    'LND' => [0, 0.00, 'fa-building-columns'],
                    'FRN' => [10, 10.00, 'fa-chair'],
                    'ITE' => [4, 25.00, 'fa-laptop-code'],
                    'LAB' => [7, 15.00, 'fa-flask-vial'],
                    'SPT' => [5, 20.00, 'fa-futbol'],
                    'TRN' => [8, 15.00, 'fa-bus'],
                ];
                $updCat = $pdo->prepare(
                    "UPDATE asset_categories SET default_useful_life = ?, default_depreciation_rate = ?, icon_class = ? WHERE code = ? AND (icon_class IS NULL OR icon_class = 'fa-cube')"
                );
                foreach ($presetMeta as $cCode => $m) {
                    $updCat->execute([$m[0], $m[1], $m[2], $cCode]);
                }
            } catch (Throwable $e) {}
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

if (!function_exists('asset_generate_audit_code')) {
    function asset_generate_audit_code(PDO $pdo): string
    {
        $prefix = 'AUD-' . date('Ym') . '-';
        $maxNum = 0;
        $st = $pdo->prepare("SELECT audit_code FROM asset_audits WHERE audit_code LIKE ?");
        $st->execute([$prefix . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $code) {
            if (preg_match('/-(\d+)$/', (string) $code, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        return $prefix . str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('asset_compute_depreciation')) {
    /**
     * Compute real-time asset valuation & accumulated depreciation.
     */
    function asset_compute_depreciation(array $item, ?string $asOfDate = null): array
    {
        $purchaseCost = max(0.0, (float) ($item['total_cost'] ?? 0));
        $storedCurrent = max(0.0, (float) ($item['current_value'] ?? $purchaseCost));
        $method = (string) ($item['depreciation_method'] ?? 'None');
        $life = max(0, (int) ($item['useful_life_years'] ?? 0));
        $salvage = min($purchaseCost, max(0.0, (float) ($item['salvage_value'] ?? 0)));
        $rate = max(0.0, min(100.0, (float) ($item['depreciation_rate'] ?? 0)));
        $purchaseDate = trim((string) ($item['purchase_date'] ?? ''));

        $ageYears = 0.0;
        if ($purchaseDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $purchaseDate)) {
            $refTs = $asOfDate ? strtotime($asOfDate) : time();
            $pTs = strtotime($purchaseDate);
            if ($pTs !== false && $refTs !== false && $refTs > $pTs) {
                $ageYears = round(($refTs - $pTs) / (365.25 * 86400), 2);
            }
        }

        if ($method === 'None' || $purchaseCost <= 0 || ($item['condition_status'] ?? '') === 'Disposed') {
            $bookVal = (($item['condition_status'] ?? '') === 'Disposed') ? 0.0 : $storedCurrent;
            $accDep = max(0.0, round($purchaseCost - $bookVal, 2));
            return [
                'method'                   => $method,
                'purchase_cost'            => round($purchaseCost, 2),
                'annual_depreciation'      => 0.0,
                'accumulated_depreciation' => $accDep,
                'book_value'               => round($bookVal, 2),
                'age_years'                => $ageYears,
                'remaining_years'          => $life > 0 ? max(0.0, round($life - $ageYears, 1)) : 0.0,
                'pct_depreciated'          => $purchaseCost > 0 ? min(100.0, round(($accDep / $purchaseCost) * 100, 1)) : 0.0,
            ];
        }

        $depreciable = max(0.0, $purchaseCost - $salvage);
        $annualDep = 0.0;
        $bookVal = $purchaseCost;

        if ($method === 'Straight-Line') {
            $effLife = $life > 0 ? $life : ($rate > 0 ? (int) round(100 / $rate) : 5);
            $annualDep = $effLife > 0 ? ($depreciable / $effLife) : 0.0;
            $effectiveAge = $effLife > 0 ? min($ageYears, (float) $effLife) : $ageYears;
            $accDep = min($depreciable, $annualDep * $effectiveAge);
            $bookVal = max($salvage, $purchaseCost - $accDep);
        } elseif ($method === 'Reducing-Balance') {
            $effRate = $rate > 0 ? $rate : ($life > 0 ? round(100 / $life, 2) : 10.0);
            $factor = max(0.0, 1.0 - ($effRate / 100.0));
            $bookVal = max($salvage, $purchaseCost * pow($factor, $ageYears));
            $annualDep = $bookVal * ($effRate / 100.0);
        }

        $bookVal = round($bookVal, 2);
        $accDep = max(0.0, round($purchaseCost - $bookVal, 2));
        $effLifeOut = $life > 0 ? $life : ($rate > 0 ? round(100 / $rate, 1) : 0.0);

        return [
            'method'                   => $method,
            'purchase_cost'            => round($purchaseCost, 2),
            'annual_depreciation'      => round($annualDep, 2),
            'accumulated_depreciation' => $accDep,
            'book_value'               => $bookVal,
            'age_years'                => $ageYears,
            'remaining_years'          => $effLifeOut > 0 ? max(0.0, round($effLifeOut - $ageYears, 1)) : 0.0,
            'pct_depreciated'          => $purchaseCost > 0 ? min(100.0, round(($accDep / $purchaseCost) * 100, 1)) : 0.0,
        ];
    }
}

if (!function_exists('asset_barcode_svg')) {
    /**
     * Generates a crisp, 100% offline deterministic SVG barcode from the asset code
     * so printed asset stickers never depend on external CDN scripts.
     */
    function asset_barcode_svg(string $code, int $height = 34): string
    {
        $clean = strtoupper(preg_replace('/[^A-Z0-9\-_.]/', '', $code));
        if ($clean === '') {
            $clean = 'AST-0000';
        }
        $bars = [2, 1, 2, 1, 1, 2]; // start guard
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $ord = ord($clean[$i]);
            for ($b = 0; $b < 6; $b++) {
                $bars[] = (($ord >> $b) & 1) ? 2 : 1;
            }
        }
        array_push($bars, 2, 1, 1, 2, 2); // stop guard

        $x = 2;
        $rects = '';
        foreach ($bars as $idx => $w) {
            $px = $w * 2;
            if ($idx % 2 === 0) {
                $rects .= '<rect x="' . $x . '" y="0" width="' . $px . '" height="' . $height . '" fill="#0f172a"/>';
            }
            $x += $px + 1;
        }
        $totalW = $x + 2;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $totalW . ' ' . $height . '" style="width:100%;max-width:170px;height:' . $height . 'px;display:block;" role="img" aria-label="Barcode ' . asset_e($clean) . '">' . $rects . '</svg>';
    }
}

if (!function_exists('asset_condition_badge')) {
    function asset_condition_badge(string $condition): string
    {
        $map = [
            'Good'         => ['bg-success-subtle text-success border border-success-subtle', 'fa-circle-check', 'Good'],
            'Needs Repair' => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'fa-wrench', 'Needs Repair'],
            'Damaged'      => ['bg-danger-subtle text-danger border border-danger-subtle', 'fa-triangle-exclamation', 'Damaged'],
            'Disposed'     => ['bg-secondary-subtle text-secondary border border-secondary-subtle', 'fa-ban', 'Disposed'],
        ];
        $meta = $map[$condition] ?? ['bg-light text-dark border', 'fa-circle', $condition];
        return '<span class="badge rounded-pill ' . $meta[0] . '"><i class="fa-solid ' . $meta[1] . ' me-1"></i>' . asset_e($meta[2]) . '</span>';
    }
}

if (!function_exists('asset_log_type_badge')) {
    function asset_log_type_badge(string $type): string
    {
        $map = [
            'Maintenance' => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Maintenance'],
            'Repair'      => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Repair'],
            'Inspection'  => ['bg-primary-subtle text-primary border border-primary-subtle', 'Inspection'],
            'Disposal'    => ['bg-danger-subtle text-danger border border-danger-subtle', 'Disposal'],
        ];
        $meta = $map[$type] ?? ['bg-secondary text-white', $type];
        return '<span class="badge rounded-pill ' . $meta[0] . '">' . asset_e($meta[1]) . '</span>';
    }
}

if (!function_exists('asset_transfer_type_badge')) {
    function asset_transfer_type_badge(string $type): string
    {
        $map = [
            'Assignment' => ['bg-primary-subtle text-primary border border-primary-subtle', 'fa-user-check', 'Assignment'],
            'Transfer'   => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'fa-right-left', 'Room Transfer'],
            'Return'     => ['bg-success-subtle text-success border border-success-subtle', 'fa-rotate-left', 'Store Return'],
        ];
        $meta = $map[$type] ?? ['bg-light text-dark border', 'fa-exchange-alt', $type];
        return '<span class="badge rounded-pill ' . $meta[0] . '"><i class="fa-solid ' . $meta[1] . ' me-1"></i>' . asset_e($meta[2]) . '</span>';
    }
}

if (!function_exists('asset_audit_status_badge')) {
    function asset_audit_status_badge(string $status): string
    {
        $map = [
            'Pending'      => ['bg-light text-secondary border', 'Pending'],
            'Found'        => ['bg-success-subtle text-success border border-success-subtle', 'Found'],
            'Needs Repair' => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Needs Repair'],
            'Damaged'      => ['bg-danger-subtle text-danger border border-danger-subtle', 'Damaged'],
            'Missing'      => ['bg-danger text-white', 'Missing'],
            'Relocated'    => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Relocated'],
            'Open'         => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Open'],
            'Completed'    => ['bg-success-subtle text-success border border-success-subtle', 'Completed'],
        ];
        $meta = $map[$status] ?? ['bg-light text-dark border', $status];
        return '<span class="badge rounded-pill ' . $meta[0] . '">' . asset_e($meta[1]) . '</span>';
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

if (!function_exists('asset_scoped_audit')) {
    function asset_scoped_audit(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $where = ['id = ?'];
        $params = [$id];
        if (function_exists('branch_apply_filter')) {
            branch_apply_filter($where, $params, 'branch_id');
        }
        $st = $pdo->prepare('SELECT * FROM asset_audits WHERE ' . implode(' AND ', $where) . ' LIMIT 1');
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

if (!function_exists('asset_generate_property_code')) {
    function asset_generate_property_code(PDO $pdo): string
    {
        $maxNum = 0;
        $rows = $pdo->query("SELECT property_code FROM asset_properties WHERE property_code LIKE 'PRP-%'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($rows as $c) {
            if (preg_match('/^PRP-(\d+)$/i', (string) $c, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        return 'PRP-' . str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('asset_derive_condition')) {
    function asset_derive_condition(float $good, float $repair, float $damaged, float $disposed, string $fallback = 'Good'): string
    {
        $tot = $good + $repair + $damaged + $disposed;
        if ($tot <= 0) {
            return $fallback;
        }
        if ($good > 0 && $repair <= 0 && $damaged <= 0 && $disposed <= 0) {
            return 'Good';
        }
        if ($repair > 0 && $good <= 0 && $damaged <= 0) {
            return 'Needs Repair';
        }
        if ($damaged > 0 && $good <= 0 && $repair <= 0) {
            return 'Damaged';
        }
        if ($disposed >= $tot) {
            return 'Disposed';
        }
        if ($damaged > 0) {
            return 'Damaged';
        }
        if ($repair > 0) {
            return 'Needs Repair';
        }
        return 'Good';
    }
}

if (!function_exists('asset_quality_pills_html')) {
    function asset_quality_pills_html(array $item): string
    {
        $g = (float) ($item['qty_good'] ?? 0);
        $r = (float) ($item['qty_repair'] ?? 0);
        $d = (float) ($item['qty_damaged'] ?? 0);
        $x = (float) ($item['qty_disposed'] ?? 0);
        if (($g + $r + $d + $x) <= 0) {
            return asset_condition_badge((string) ($item['condition_status'] ?? 'Good'));
        }
        $parts = [];
        if ($g > 0) {
            $parts[] = '<span class="badge rounded-pill bg-success-subtle text-success border border-success-subtle">' . asset_qty_fmt($g) . ' Good</span>';
        }
        if ($r > 0) {
            $parts[] = '<span class="badge rounded-pill bg-warning-subtle text-warning-emphasis border border-warning-subtle">' . asset_qty_fmt($r) . ' Repair</span>';
        }
        if ($d > 0) {
            $parts[] = '<span class="badge rounded-pill bg-danger-subtle text-danger border border-danger-subtle">' . asset_qty_fmt($d) . ' Damaged</span>';
        }
        if ($x > 0) {
            $parts[] = '<span class="badge rounded-pill bg-secondary-subtle text-secondary border border-secondary-subtle">' . asset_qty_fmt($x) . ' Disposed</span>';
        }
        return '<div class="d-flex flex-wrap gap-1 justify-content-center">' . implode('', $parts) . '</div>';
    }
}

if (!function_exists('asset_scoped_property')) {
    function asset_scoped_property(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) return null;
        $w = ['id = ?']; $p = [$id];
        if (function_exists('branch_apply_filter')) { branch_apply_filter($w, $p, 'branch_id'); }
        $st = $pdo->prepare('SELECT * FROM asset_properties WHERE ' . implode(' AND ', $w) . ' LIMIT 1');
        $st->execute($p);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('asset_scoped_room')) {
    function asset_scoped_room(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) return null;
        $w = ['id = ?']; $p = [$id];
        if (function_exists('branch_apply_filter')) { branch_apply_filter($w, $p, 'branch_id'); }
        $st = $pdo->prepare('SELECT * FROM asset_rooms WHERE ' . implode(' AND ', $w) . ' LIMIT 1');
        $st->execute($p);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}

if (!function_exists('asset_generate_checkout_no')) {
    function asset_generate_checkout_no(PDO $pdo): string
    {
        $prefix = 'CHK-' . date('Ym') . '-';
        $maxNum = 0;
        $st = $pdo->prepare("SELECT checkout_no FROM asset_checkouts WHERE checkout_no LIKE ?");
        $st->execute([$prefix . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $code) {
            if (preg_match('/-(\d+)$/', (string) $code, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        return $prefix . str_pad((string) ($maxNum + 1), 3, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('asset_scoped_checkout')) {
    function asset_scoped_checkout(PDO $pdo, int $id): ?array
    {
        if ($id <= 0) return null;
        $w = ['id = ?']; $p = [$id];
        if (function_exists('branch_apply_filter')) { branch_apply_filter($w, $p, 'branch_id'); }
        $st = $pdo->prepare('SELECT * FROM asset_checkouts WHERE ' . implode(' AND ', $w) . ' LIMIT 1');
        $st->execute($p);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }
}
