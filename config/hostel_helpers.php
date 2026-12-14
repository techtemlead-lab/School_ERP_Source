<?php
/**
 * config/hostel_helpers.php
 * -----------------------------------------------------------
 * Hostel & Boarding Management Module — Shared Schema,
 * Bed Matrix Sync, Gate Pass, Mess Menu, Night Roll Call,
 * Billing Helpers, CSV & Print Utilities.
 */

if (!function_exists('hostel_e')) {
    function hostel_e($val): string
    {
        return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('hostel_money')) {
    function hostel_money($amount): string
    {
        return '৳' . number_format((float) $amount, 2);
    }
}

if (!function_exists('hostel_types')) {
    function hostel_types(): array
    {
        return ['Boys', 'Girls', 'Co-Ed', 'Staff'];
    }
}

if (!function_exists('hostel_room_types')) {
    function hostel_room_types(): array
    {
        return ['Single', 'Double', 'Triple', 'Dormitory', 'AC', 'Non-AC'];
    }
}

if (!function_exists('hostel_meal_plans')) {
    function hostel_meal_plans(): array
    {
        return ['Full Board', 'Veg Only', 'Special Diet', 'No Mess'];
    }
}

if (!function_exists('hostel_pass_types')) {
    function hostel_pass_types(): array
    {
        return ['Home Visit', 'Weekend Outing', 'Medical', 'Emergency', 'Guardian Pickup'];
    }
}

if (!function_exists('hostel_staff_roles')) {
    function hostel_staff_roles(): array
    {
        return ['Chief Warden', 'Assistant Warden', 'Night Duty Teacher', 'Mess Supervisor', 'House Tutor', 'Security Guard', 'Caretaker / Cleaner', 'Other'];
    }
}

if (!function_exists('hostel_duty_shifts')) {
    function hostel_duty_shifts(): array
    {
        return ['Full-Time Residential', 'Morning', 'Evening', 'Night', 'Rotational'];
    }
}

if (!function_exists('hostel_expense_categories')) {
    function hostel_expense_categories(): array
    {
        return [
            'Bazar / Groceries (বাজার ও খাদ্য)',
            'Gas / Electricity / Water (বিল)',
            'Cook & Staff Salary (বাবুর্চি/স্টাফ বেতন)',
            'Room Repair & Maintenance (মেরামত)',
            'Medical / First Aid (চিকিৎসা)',
            'Cleaning & Toiletries (পরিচ্ছন্নতা)',
            'Furniture & Bedding (আসবাব/বিছানা)',
            'Other Hostel Expense (অন্যান্য)',
        ];
    }
}

if (!function_exists('hostel_income_categories')) {
    function hostel_income_categories(): array
    {
        return [
            'Hostel Admission / Seat Fee',
            'Caution / Security Deposit',
            'Guest Meal Charge',
            'Damage / Late Fine',
            'Laundry / Utility Fee',
            'Other Hostel Income',
        ];
    }
}

if (!function_exists('hostel_complaint_categories')) {
    function hostel_complaint_categories(): array
    {
        return ['Electrical', 'Plumbing & Water', 'Furniture & Bed', 'AC / Fan', 'Wi-Fi / Network', 'Cleaning & Hygiene', 'Mess / Food Quality', 'Security / Other'];
    }
}

if (!function_exists('hostel_complaint_priorities')) {
    function hostel_complaint_priorities(): array
    {
        return ['Low', 'Normal', 'High', 'Urgent'];
    }
}

if (!function_exists('hostel_days_of_week')) {
    function hostel_days_of_week(): array
    {
        return [
            0 => ['en' => 'Saturday',  'bn' => 'শনিবার'],
            1 => ['en' => 'Sunday',    'bn' => 'রবিবার'],
            2 => ['en' => 'Monday',    'bn' => 'সোমবার'],
            3 => ['en' => 'Tuesday',   'bn' => 'মঙ্গলবার'],
            4 => ['en' => 'Wednesday', 'bn' => 'বুধবার'],
            5 => ['en' => 'Thursday',  'bn' => 'বৃহস্পতিবার'],
            6 => ['en' => 'Friday',    'bn' => 'শুক্রবার'],
        ];
    }
}

if (!function_exists('hostel_ensure_tables')) {
    function hostel_ensure_tables(PDO $pdo): void
    {
        if (function_exists('erp_once_per_pdo') && !erp_once_per_pdo($pdo, 'hostel_tables_v3')) {
            return;
        }

        try {
            $stuCols = $pdo->query("SHOW COLUMNS FROM students")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('is_hostel_student', $stuCols, true)) {
                $pdo->exec("ALTER TABLE students ADD COLUMN is_hostel_student TINYINT(1) NOT NULL DEFAULT 0");
            }
        } catch (Throwable $e) {}

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_buildings (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                name VARCHAR(120) NOT NULL,
                code VARCHAR(30) NULL,
                hostel_type ENUM('Boys','Girls','Co-Ed','Staff') NOT NULL DEFAULT 'Boys',
                total_floors INT NOT NULL DEFAULT 1,
                warden_name VARCHAR(120) NULL,
                warden_phone VARCHAR(30) NULL,
                warden_employee_id INT NULL,
                curfew_time TIME NOT NULL DEFAULT '21:00:00',
                address VARCHAR(255) NULL,
                facilities VARCHAR(255) NULL,
                status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_rooms (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                building_id INT NOT NULL,
                room_no VARCHAR(40) NOT NULL,
                floor_label VARCHAR(40) NOT NULL DEFAULT 'Ground Floor',
                room_type ENUM('Single','Double','Triple','Dormitory','AC','Non-AC') NOT NULL DEFAULT 'Dormitory',
                bed_capacity INT NOT NULL DEFAULT 4,
                monthly_seat_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                monthly_mess_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                facilities VARCHAR(255) NULL,
                status ENUM('Available','Full','Maintenance','Inactive') NOT NULL DEFAULT 'Available',
                notes VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_bldg_room (building_id, room_no),
                KEY idx_branch (branch_id),
                KEY idx_building (building_id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_beds (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                room_id INT NOT NULL,
                bed_label VARCHAR(30) NOT NULL,
                status ENUM('Available','Occupied','Reserved','Maintenance') NOT NULL DEFAULT 'Available',
                current_student_id INT NULL,
                notes VARCHAR(150) NULL,
                UNIQUE KEY uniq_room_bed (room_id, bed_label),
                KEY idx_branch (branch_id),
                KEY idx_room (room_id),
                KEY idx_student (current_student_id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_allocations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                student_id INT NOT NULL,
                building_id INT NOT NULL,
                room_id INT NOT NULL,
                bed_id INT NOT NULL,
                allocated_date DATE NOT NULL,
                vacated_date DATE NULL,
                monthly_seat_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                monthly_mess_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                security_deposit DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                damage_deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                deposit_refunded DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                refund_date DATE NULL,
                refund_note VARCHAR(255) NULL,
                meal_plan ENUM('Full Board','Veg Only','Special Diet','No Mess') NOT NULL DEFAULT 'Full Board',
                emergency_contact_name VARCHAR(120) NULL,
                emergency_contact_phone VARCHAR(30) NULL,
                medical_notes VARCHAR(255) NULL,
                status ENUM('Active','Transferred','Vacated') NOT NULL DEFAULT 'Active',
                remarks TEXT NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_student (student_id),
                KEY idx_room (room_id),
                KEY idx_bed (bed_id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_mess_menu (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                day_of_week TINYINT NOT NULL,
                breakfast VARCHAR(255) NULL,
                lunch VARCHAR(255) NULL,
                snacks VARCHAR(255) NULL,
                dinner VARCHAR(255) NULL,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch_day (branch_id, day_of_week)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_mess_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                log_date DATE NOT NULL,
                meal_slot ENUM('Breakfast','Lunch','Snacks','Dinner') NOT NULL DEFAULT 'Lunch',
                boarders_count INT NOT NULL DEFAULT 0,
                guest_count INT NOT NULL DEFAULT 0,
                guest_fee_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                remarks VARCHAR(255) NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_log_date (log_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_gate_passes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                pass_no VARCHAR(40) NOT NULL,
                student_id INT NOT NULL,
                allocation_id INT NULL,
                pass_type ENUM('Home Visit','Weekend Outing','Medical','Emergency','Guardian Pickup') NOT NULL DEFAULT 'Home Visit',
                out_datetime DATETIME NOT NULL,
                expected_return DATETIME NOT NULL,
                actual_out_at DATETIME NULL,
                actual_return_at DATETIME NULL,
                escort_name VARCHAR(120) NULL,
                escort_relation VARCHAR(60) NULL,
                escort_phone VARCHAR(30) NULL,
                reason VARCHAR(255) NULL,
                status ENUM('Pending','Approved','Rejected','Checked Out','Returned') NOT NULL DEFAULT 'Pending',
                requested_by VARCHAR(100) NULL,
                approved_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_student (student_id),
                KEY idx_status (status),
                KEY idx_pass_no (pass_no)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_visitors (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                student_id INT NOT NULL,
                visitor_name VARCHAR(120) NOT NULL,
                relation VARCHAR(60) NULL,
                phone VARCHAR(30) NULL,
                id_proof_no VARCHAR(60) NULL,
                purpose VARCHAR(200) NULL,
                check_in_at DATETIME NOT NULL,
                check_out_at DATETIME NULL,
                remarks VARCHAR(200) NULL,
                logged_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_student (student_id),
                KEY idx_checkin (check_in_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_attendance (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                attendance_date DATE NOT NULL,
                building_id INT NOT NULL,
                student_id INT NOT NULL,
                status ENUM('Present','On Gate Pass','Absent','Sick') NOT NULL DEFAULT 'Present',
                remarks VARCHAR(150) NULL,
                marked_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_date_stu (attendance_date, student_id),
                KEY idx_branch (branch_id),
                KEY idx_bldg_date (building_id, attendance_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_fee_invoices (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                invoice_no VARCHAR(40) NOT NULL,
                student_id INT NOT NULL,
                allocation_id INT NOT NULL,
                month_year VARCHAR(7) NOT NULL,
                seat_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                mess_fee DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                other_charges DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                net_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
                status ENUM('Unpaid','Partial','Paid') NOT NULL DEFAULT 'Unpaid',
                payment_date DATE NULL,
                payment_method VARCHAR(50) NULL,
                trx_id VARCHAR(100) NULL,
                notes VARCHAR(255) NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uniq_hst_stu_month (student_id, month_year),
                KEY idx_branch (branch_id),
                KEY idx_month (month_year),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_staff (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                building_id INT NULL,
                employee_id INT NULL,
                staff_name VARCHAR(120) NOT NULL,
                role_title ENUM('Chief Warden','Assistant Warden','Night Duty Teacher','Mess Supervisor','House Tutor','Security Guard','Caretaker / Cleaner','Other') NOT NULL DEFAULT 'Night Duty Teacher',
                duty_shift ENUM('Full-Time Residential','Morning','Evening','Night','Rotational') NOT NULL DEFAULT 'Full-Time Residential',
                phone VARCHAR(30) NULL,
                assigned_date DATE NULL,
                status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                remarks VARCHAR(255) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_building (building_id),
                KEY idx_employee (employee_id),
                KEY idx_status (status)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_expenses (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                building_id INT NULL,
                expense_date DATE NOT NULL,
                category VARCHAR(80) NOT NULL,
                title VARCHAR(180) NOT NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                payment_method VARCHAR(40) NOT NULL DEFAULT 'Cash',
                voucher_no VARCHAR(60) NULL,
                paid_to VARCHAR(120) NULL,
                notes VARCHAR(255) NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_building (building_id),
                KEY idx_exp_date (expense_date),
                KEY idx_category (category)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_other_incomes (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                building_id INT NULL,
                income_date DATE NOT NULL,
                category VARCHAR(80) NOT NULL,
                title VARCHAR(180) NOT NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                payment_method VARCHAR(40) NOT NULL DEFAULT 'Cash',
                receipt_no VARCHAR(60) NULL,
                received_from VARCHAR(120) NULL,
                notes VARCHAR(255) NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_inc_date (income_date)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        try {
            $alCols = $pdo->query("SHOW COLUMNS FROM hostel_allocations")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('damage_deduction', $alCols, true)) {
                $pdo->exec("ALTER TABLE hostel_allocations ADD COLUMN damage_deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER security_deposit");
            }
            if (!in_array('deposit_refunded', $alCols, true)) {
                $pdo->exec("ALTER TABLE hostel_allocations ADD COLUMN deposit_refunded DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER damage_deduction");
            }
            if (!in_array('refund_date', $alCols, true)) {
                $pdo->exec("ALTER TABLE hostel_allocations ADD COLUMN refund_date DATE NULL AFTER deposit_refunded");
            }
            if (!in_array('refund_note', $alCols, true)) {
                $pdo->exec("ALTER TABLE hostel_allocations ADD COLUMN refund_note VARCHAR(255) NULL AFTER refund_date");
            }
        } catch (Throwable $e) {}

        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS hostel_complaints (
                id INT AUTO_INCREMENT PRIMARY KEY,
                branch_id INT NULL,
                ticket_no VARCHAR(40) NOT NULL,
                student_id INT NULL,
                allocation_id INT NULL,
                building_id INT NULL,
                room_id INT NULL,
                category VARCHAR(60) NOT NULL DEFAULT 'Electrical',
                priority ENUM('Low','Normal','High','Urgent') NOT NULL DEFAULT 'Normal',
                subject VARCHAR(160) NOT NULL,
                description TEXT NULL,
                status ENUM('Open','In Progress','Resolved','Closed') NOT NULL DEFAULT 'Open',
                assigned_to VARCHAR(120) NULL,
                resolution_note VARCHAR(255) NULL,
                resolved_at DATETIME NULL,
                created_by VARCHAR(100) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_branch (branch_id),
                KEY idx_student (student_id),
                KEY idx_status (status),
                KEY idx_priority (priority)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Seed default weekly mess menu once
        $menuCnt = (int) $pdo->query("SELECT COUNT(*) FROM hostel_mess_menu")->fetchColumn();
        if ($menuCnt === 0) {
            $defaultMenu = [
                [0, 'Khichuri & Egg Bhuna, Tea', 'Plain Rice, Rui Fish Curry, Masoor Dal, Salad', 'Chana / Singara & Tea', 'Plain Rice, Chicken Curry, Mixed Veg'],
                [1, 'Paratha, Vegetable Bhaji & Boiled Egg', 'Plain Rice, Chicken Roast, Dal, Bhorta', 'Biscuit, Banana & Milk', 'Plain Rice, Egg Curry, Spinach / Shak'],
                [2, 'Bread, Jam/Butter, Omelette & Milk', 'Plain Rice, Beef/Mutton Curry, Dal', 'Muri-Chanachur & Tea', 'Plain Rice, Fish Fry, Bottle Gourd & Dal'],
                [3, 'Ruti, Dal Bhuna & Halwa', 'Plain Rice, Pangas/Tilapia Fish, Veg & Dal', 'Noodles / Cake & Juice', 'Plain Rice, Chicken Curry, Dal'],
                [4, 'Khichuri & Beguni / Egg', 'Plain Rice, Egg Curry, Potato Bhorta & Dal', 'Jhalmuri & Seasonal Fruit', 'Plain Rice, Fish Curry, Mixed Veg'],
                [5, 'Paratha, Chicken/Egg Bhuna & Tea', 'Tehari / Pulao with Chicken & Salad', 'Payesh / Semai', 'Plain Rice, Rui Fish, Dal & Veg'],
                [6, 'Suji Halwa / Ruti, Boiled Egg & Milk', 'Special Biriyani / Pulao, Roast & Borhani', 'Seasonal Fruit & Snacks', 'Plain Rice, Light Fish Curry & Dal'],
            ];
            $insM = $pdo->prepare(
                "INSERT INTO hostel_mess_menu (branch_id, day_of_week, breakfast, lunch, snacks, dinner) VALUES (NULL, ?, ?, ?, ?, ?)"
            );
            foreach ($defaultMenu as $m) {
                $insM->execute($m);
            }
        }
    }
}

if (!function_exists('hostel_sync_room_beds')) {
    /**
     * Ensures B-1..B-N exist for a room and prunes unoccupied excess beds when capacity shrinks.
     */
    function hostel_sync_room_beds(PDO $pdo, int $roomId, int $capacity, ?int $branchId = null): void
    {
        $capacity = max(1, min(60, $capacity));
        $st = $pdo->prepare("SELECT id, bed_label, status, current_student_id FROM hostel_beds WHERE room_id = ? ORDER BY id ASC");
        $st->execute([$roomId]);
        $existing = $st->fetchAll(PDO::FETCH_ASSOC);

        $byLabel = [];
        foreach ($existing as $row) {
            $byLabel[(string) $row['bed_label']] = $row;
        }

        $ins = $pdo->prepare("INSERT INTO hostel_beds (branch_id, room_id, bed_label, status) VALUES (?, ?, ?, 'Available')");
        for ($i = 1; $i <= $capacity; $i++) {
            $lbl = 'B-' . $i;
            if (!isset($byLabel[$lbl])) {
                $ins->execute([$branchId, $roomId, $lbl]);
            }
        }

        // Remove unoccupied excess numbered beds beyond new capacity
        foreach ($existing as $row) {
            if (preg_match('/^B-(\d+)$/', (string) $row['bed_label'], $m)) {
                $num = (int) $m[1];
                if ($num > $capacity && empty($row['current_student_id']) && $row['status'] !== 'Occupied') {
                    $pdo->prepare("DELETE FROM hostel_beds WHERE id = ?")->execute([(int) $row['id']]);
                }
            }
        }
        hostel_refresh_room_status($pdo, $roomId);
    }
}

if (!function_exists('hostel_refresh_room_status')) {
    function hostel_refresh_room_status(PDO $pdo, int $roomId): void
    {
        $rmSt = $pdo->prepare("SELECT id, status FROM hostel_rooms WHERE id = ? LIMIT 1");
        $rmSt->execute([$roomId]);
        $rm = $rmSt->fetch(PDO::FETCH_ASSOC);
        if (!$rm || in_array($rm['status'], ['Maintenance', 'Inactive'], true)) {
            return;
        }
        $st = $pdo->prepare("SELECT COUNT(*) AS total, SUM(CASE WHEN status = 'Available' THEN 1 ELSE 0 END) AS avail FROM hostel_beds WHERE room_id = ?");
        $st->execute([$roomId]);
        $counts = $st->fetch(PDO::FETCH_ASSOC);
        $nextStatus = ((int) ($counts['avail'] ?? 0) > 0) ? 'Available' : 'Full';
        $pdo->prepare("UPDATE hostel_rooms SET status = ? WHERE id = ?")->execute([$nextStatus, $roomId]);
    }
}

if (!function_exists('hostel_generate_pass_no')) {
    function hostel_generate_pass_no(PDO $pdo): string
    {
        $prefix = 'HGP-' . date('Ym') . '-';
        $maxNum = 0;
        $st = $pdo->prepare("SELECT pass_no FROM hostel_gate_passes WHERE pass_no LIKE ?");
        $st->execute([$prefix . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $pno) {
            if (preg_match('/-(\d+)$/', (string) $pno, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        return $prefix . str_pad((string) ($maxNum + 1), 4, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('hostel_generate_invoice_no')) {
    function hostel_generate_invoice_no(PDO $pdo, string $monthYear): string
    {
        $ym = preg_replace('/[^0-9]/', '', $monthYear);
        $prefix = 'HST-' . ($ym ?: date('Ym')) . '-';
        $maxNum = 0;
        $st = $pdo->prepare("SELECT invoice_no FROM hostel_fee_invoices WHERE invoice_no LIKE ?");
        $st->execute([$prefix . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $ino) {
            if (preg_match('/-(\d+)$/', (string) $ino, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        return $prefix . str_pad((string) ($maxNum + 1), 4, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('hostel_generate_ticket_no')) {
    function hostel_generate_ticket_no(PDO $pdo): string
    {
        $prefix = 'HTK-' . date('Ym') . '-';
        $maxNum = 0;
        $st = $pdo->prepare("SELECT ticket_no FROM hostel_complaints WHERE ticket_no LIKE ?");
        $st->execute([$prefix . '%']);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $tno) {
            if (preg_match('/-(\d+)$/', (string) $tno, $m)) {
                $maxNum = max($maxNum, (int) $m[1]);
            }
        }
        return $prefix . str_pad((string) ($maxNum + 1), 4, '0', STR_PAD_LEFT);
    }
}

if (!function_exists('hostel_scoped_row')) {
    function hostel_scoped_row(PDO $pdo, string $table, int $id): ?array
    {
        $allowedTables = [
            'hostel_buildings', 'hostel_rooms', 'hostel_beds', 'hostel_allocations',
            'hostel_gate_passes', 'hostel_visitors', 'hostel_fee_invoices',
            'hostel_staff', 'hostel_expenses', 'hostel_other_incomes', 'hostel_complaints',
        ];
        if ($id <= 0 || !in_array($table, $allowedTables, true)) {
            return null;
        }
        $where = ['id = ?'];
        $params = [$id];
        if (function_exists('branch_apply_filter')) {
            branch_apply_filter($where, $params, 'branch_id');
        }
        $st = $pdo->prepare("SELECT * FROM `{$table}` WHERE " . implode(' AND ', $where) . " LIMIT 1");
        $st->execute($params);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('hostel_bed_badge')) {
    function hostel_bed_badge(string $status): string
    {
        $map = [
            'Available'   => ['bg-success-subtle text-success border border-success-subtle', 'Available'],
            'Occupied'    => ['bg-primary-subtle text-primary border border-primary-subtle', 'Occupied'],
            'Reserved'    => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Reserved'],
            'Maintenance' => ['bg-danger-subtle text-danger border border-danger-subtle', 'Maintenance'],
            'Full'        => ['bg-secondary-subtle text-secondary border border-secondary-subtle', 'Full'],
            'Active'      => ['bg-success-subtle text-success border border-success-subtle', 'Active'],
            'Inactive'    => ['bg-secondary-subtle text-secondary border border-secondary-subtle', 'Inactive'],
            'Transferred' => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Transferred'],
            'Vacated'     => ['bg-light text-secondary border', 'Vacated'],
        ];
        $meta = $map[$status] ?? ['bg-light text-dark border', $status];
        return '<span class="badge rounded-pill ' . $meta[0] . '">' . hostel_e($meta[1]) . '</span>';
    }
}

if (!function_exists('hostel_pass_badge')) {
    function hostel_pass_badge(string $status): string
    {
        $map = [
            'Pending'     => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Pending'],
            'Approved'    => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'Approved'],
            'Checked Out' => ['bg-primary text-white', 'Checked Out'],
            'Returned'    => ['bg-success-subtle text-success border border-success-subtle', 'Returned'],
            'Rejected'    => ['bg-danger-subtle text-danger border border-danger-subtle', 'Rejected'],
        ];
        $meta = $map[$status] ?? ['bg-light text-dark border', $status];
        return '<span class="badge rounded-pill ' . $meta[0] . '">' . hostel_e($meta[1]) . '</span>';
    }
}

if (!function_exists('hostel_fee_badge')) {
    function hostel_fee_badge(string $status): string
    {
        $map = [
            'Paid'    => ['bg-success-subtle text-success border border-success-subtle', 'Paid'],
            'Partial' => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Partial'],
            'Unpaid'  => ['bg-danger-subtle text-danger border border-danger-subtle', 'Unpaid'],
        ];
        $meta = $map[$status] ?? ['bg-light text-dark border', $status];
        return '<span class="badge rounded-pill ' . $meta[0] . '">' . hostel_e($meta[1]) . '</span>';
    }
}

if (!function_exists('hostel_att_badge')) {
    function hostel_att_badge(string $status): string
    {
        $map = [
            'Present'      => ['bg-success-subtle text-success border border-success-subtle', 'Present'],
            'On Gate Pass' => ['bg-info-subtle text-info-emphasis border border-info-subtle', 'On Gate Pass'],
            'Absent'       => ['bg-danger-subtle text-danger border border-danger-subtle', 'Absent'],
            'Sick'         => ['bg-warning-subtle text-warning-emphasis border border-warning-subtle', 'Sick'],
        ];
        $meta = $map[$status] ?? ['bg-light text-dark border', $status];
        return '<span class="badge rounded-pill ' . $meta[0] . '">' . hostel_e($meta[1]) . '</span>';
    }
}

if (!function_exists('hostel_csv_cell')) {
    function hostel_csv_cell($value): string
    {
        $s = (string) ($value ?? '');
        if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $s;
        }
        return $s;
    }
}

if (!function_exists('hostel_export_csv')) {
    function hostel_export_csv(string $filename, array $headers, array $rows): void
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
            fputcsv($out, array_map('hostel_csv_cell', $row));
        }
        fclose($out);
        exit();
    }
}

if (!function_exists('hostel_print_signature_bar')) {
    function hostel_print_signature_bar(): string
    {
        return '<div class="d-none d-print-flex justify-content-between align-items-end mt-5 pt-4 px-2" style="page-break-inside:avoid;">'
            . '<div class="text-center" style="width:28%;border-top:1px solid #334155;padding-top:5px;font-size:11px;font-weight:600;">Hostel Warden</div>'
            . '<div class="text-center" style="width:28%;border-top:1px solid #334155;padding-top:5px;font-size:11px;font-weight:600;">Accounts / Office</div>'
            . '<div class="text-center" style="width:28%;border-top:1px solid #334155;padding-top:5px;font-size:11px;font-weight:600;">Principal / Superintendent</div>'
            . '</div>';
    }
}
