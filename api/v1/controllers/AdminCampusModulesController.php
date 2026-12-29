<?php
declare(strict_types=1);

class AdminCampusModulesController
{
    private static function branchId(array $auth): int
    {
        return !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
    }

    private static function actorName(array $auth): string
    {
        $name = trim((string) ($auth['admin']['full_name'] ?? $auth['admin']['username'] ?? 'Admin'));
        return $name !== '' ? mb_substr($name, 0, 100) : 'Admin';
    }

    public static function hostel(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'hostel', 'hostel_rooms');
        $branchId = self::branchId($auth);
        try {
            require_once __DIR__ . '/../../../config/hostel_helpers.php';
            hostel_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? '')));
            try {
                if (in_array($action, ['approve_gatepass', 'reject_gatepass', 'gatepass_decision'], true)) {
                    $id = (int) ($body['id'] ?? $body['pass_id'] ?? $body['gatepass_id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক gatepass id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $dec = strtolower(trim((string) ($body['decision'] ?? $body['status'] ?? '')));
                    $status = ($action === 'approve_gatepass' || in_array($dec, ['approve', 'approved'], true)) ? 'Approved' : 'Rejected';
                    $pdo->prepare('UPDATE hostel_gate_passes SET status = ?, approved_by = ? WHERE id = ?')
                        ->execute([$status, self::actorName($auth), $id]);
                    api_ok(['id' => $id, 'status' => $status], 'গেটপাস স্ট্যাটাস আপডেট হয়েছে');
                }
                if ($action === 'resolve_complaint') {
                    $id = (int) ($body['id'] ?? $body['complaint_id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক complaint id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $note = mb_substr(trim((string) ($body['resolution_note'] ?? $body['note'] ?? '')), 0, 255);
                    $pdo->prepare("UPDATE hostel_complaints SET status = 'Resolved', resolution_note = ?, resolved_at = NOW(), assigned_to = COALESCE(assigned_to, ?) WHERE id = ?")
                        ->execute([$note ?: 'Resolved by Admin', self::actorName($auth), $id]);
                    api_ok(['id' => $id, 'status' => 'Resolved'], 'অভিযোগ সমাধান হিসেবে চিহ্নিত হয়েছে');
                }
                if ($action === 'allocate') {
                    $stuRaw = trim((string) ($body['student_id'] ?? ''));
                    $roomId = (int) ($body['room_id'] ?? 0);
                    $seatNo = mb_substr(trim((string) ($body['seat_no'] ?? '')), 0, 30);
                    $seatFee = round((float) ($body['monthly_seat_fee'] ?? 0), 2);
                    $messFee = round((float) ($body['monthly_mess_fee'] ?? 0), 2);
                    $mealRaw = trim((string) ($body['meal_plan'] ?? 'Full Board'));
                    $mealMap = ['Full' => 'Full Board', 'Veg' => 'Veg Only', 'None' => 'No Mess'];
                    $mealPlan = $mealMap[$mealRaw] ?? (in_array($mealRaw, ['Full Board', 'Veg Only', 'Special Diet', 'No Mess'], true) ? $mealRaw : 'Full Board');
                    $sSt = $pdo->prepare('SELECT id FROM students WHERE id = ? OR student_id = ? LIMIT 1');
                    $sSt->execute([ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
                    $stuPk = (int) ($sSt->fetchColumn() ?: 0);
                    if ($stuPk <= 0 || $roomId <= 0) {
                        api_err('সঠিক শিক্ষার্থী ও রুম নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                    }
                    $rRowSt = $pdo->prepare('SELECT building_id, monthly_seat_fee FROM hostel_rooms WHERE id = ? LIMIT 1');
                    $rRowSt->execute([$roomId]);
                    $rRow = $rRowSt->fetch(PDO::FETCH_ASSOC) ?: [];
                    $bldId = (int) ($rRow['building_id'] ?? 0);
                    if ($bldId <= 0) {
                        $bldId = (int) ($pdo->query('SELECT id FROM hostel_buildings ORDER BY id ASC LIMIT 1')->fetchColumn() ?: 0);
                    }
                    if ($seatFee <= 0 && !empty($rRow['monthly_seat_fee'])) {
                        $seatFee = (float) $rRow['monthly_seat_fee'];
                    }
                    $bedId = (int) ($body['bed_id'] ?? 0);
                    if ($bedId <= 0) {
                        $bQ = $pdo->prepare("SELECT id FROM hostel_beds WHERE room_id = ? AND status = 'Available' ORDER BY id ASC LIMIT 1");
                        $bQ->execute([$roomId]);
                        $bedId = (int) ($bQ->fetchColumn() ?: 0);
                    }
                    if ($bedId <= 0) {
                        $bedLabel = $seatNo !== '' ? $seatNo : ('B-' . random_int(10, 99));
                        $pdo->prepare("INSERT INTO hostel_beds (branch_id, room_id, bed_label, status, current_student_id) VALUES (?, ?, ?, 'Occupied', ?)")
                            ->execute([$branchId > 0 ? $branchId : null, $roomId, $bedLabel, $stuPk]);
                        $bedId = (int) $pdo->lastInsertId();
                    } else {
                        $pdo->prepare("UPDATE hostel_beds SET status = 'Occupied', current_student_id = ? WHERE id = ?")->execute([$stuPk, $bedId]);
                    }
                    $pdo->prepare(
                        "INSERT INTO hostel_allocations (branch_id, student_id, building_id, room_id, bed_id, allocated_date, monthly_seat_fee, monthly_mess_fee, meal_plan, status)
                         VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, ?, 'Active')"
                    )->execute([$branchId > 0 ? $branchId : null, $stuPk, $bldId, $roomId, $bedId, $seatFee, $messFee, $mealPlan]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'bed_id' => $bedId], 'শিক্ষার্থীর জন্য হোস্টেল সিট বরাদ্দ হয়েছে', 201);
                }
                if ($action === 'update_mess') {
                    // Canonical 0-indexed day_of_week matching config/hostel_helpers.php (0=Saturday..6=Friday)
                    $dayNameMap = [
                        'saturday' => 0, 'sunday' => 1, 'monday' => 2, 'tuesday' => 3,
                        'wednesday' => 4, 'thursday' => 5, 'friday' => 6,
                    ];
                    $day = -1;
                    if (array_key_exists('day_of_week', $body) && is_numeric($body['day_of_week'])) {
                        $day = (int) $body['day_of_week'];
                    } else {
                        $dnKey = strtolower(trim((string) ($body['day_name'] ?? $body['day'] ?? '')));
                        if (array_key_exists($dnKey, $dayNameMap)) {
                            $day = $dayNameMap[$dnKey];
                        }
                    }
                    $breakfast = mb_substr(trim((string) ($body['breakfast'] ?? '')), 0, 255);
                    $lunch = mb_substr(trim((string) ($body['lunch'] ?? '')), 0, 255);
                    $hasSnacks = array_key_exists('snacks', $body);
                    $snacks = $hasSnacks ? mb_substr(trim((string) ($body['snacks'] ?? '')), 0, 255) : '';
                    $dinner = mb_substr(trim((string) ($body['dinner'] ?? '')), 0, 255);
                    if ($day < 0 || $day > 6) {
                        api_err('সঠিক দিন (Saturday–Friday / 0–6) নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                    }
                    $ex = $pdo->prepare('SELECT id FROM hostel_mess_menu WHERE day_of_week = ? LIMIT 1');
                    $ex->execute([$day]);
                    $mid = (int) ($ex->fetchColumn() ?: 0);
                    if ($mid > 0) {
                        if ($hasSnacks) {
                            $pdo->prepare('UPDATE hostel_mess_menu SET breakfast = ?, lunch = ?, snacks = ?, dinner = ? WHERE id = ?')
                                ->execute([$breakfast, $lunch, $snacks, $dinner, $mid]);
                        } else {
                            $pdo->prepare('UPDATE hostel_mess_menu SET breakfast = ?, lunch = ?, dinner = ? WHERE id = ?')
                                ->execute([$breakfast, $lunch, $dinner, $mid]);
                        }
                    } else {
                        $pdo->prepare('INSERT INTO hostel_mess_menu (branch_id, day_of_week, breakfast, lunch, snacks, dinner) VALUES (?, ?, ?, ?, ?, ?)')
                            ->execute([$branchId > 0 ? $branchId : null, $day, $breakfast, $lunch, $snacks, $dinner]);
                    }
                    api_ok(['day_of_week' => $day], 'মেস মেনু আপডেট হয়েছে');
                }
                api_err('সঠিক action দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                api_err('হোস্টেল আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        $bw = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
        $bp = $branchId > 0 ? [$branchId] : [];

        $rooms = [];
        $allocations = [];
        $gatepasses = [];
        $complaints = [];
        $messMenu = [];

        try {
            $rSt = $pdo->prepare(
                "SELECT r.*, COALESCE(b.name, '') AS building_name
                 FROM hostel_rooms r
                 LEFT JOIN hostel_buildings b ON b.id = r.building_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (r.branch_id = ? OR r.branch_id IS NULL)' : '') . '
                 ORDER BY r.building_id ASC, r.room_no ASC LIMIT 100'
            );
            $rSt->execute($bp);
            $rooms = $rSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $aSt = $pdo->prepare(
                "SELECT a.id, a.student_id, a.room_id, a.bed_id, a.allocated_date, a.monthly_seat_fee, a.monthly_mess_fee, a.meal_plan, a.status,
                        COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code,
                        COALESCE(r.room_no, '') AS room_no, COALESCE(hb.bed_label, CONCAT('#', a.bed_id)) AS seat_no
                 FROM hostel_allocations a
                 LEFT JOIN students s ON s.id = a.student_id
                 LEFT JOIN hostel_rooms r ON r.id = a.room_id
                 LEFT JOIN hostel_beds hb ON hb.id = a.bed_id
                 WHERE a.status = 'Active'" . ($branchId > 0 ? ' AND (a.branch_id = ? OR a.branch_id IS NULL)' : '') . '
                 ORDER BY a.id DESC LIMIT 100'
            );
            $aSt->execute($bp);
            $allocations = $aSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $gSt = $pdo->prepare(
                "SELECT g.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code
                 FROM hostel_gate_passes g
                 LEFT JOIN students s ON s.id = g.student_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (g.branch_id = ? OR g.branch_id IS NULL)' : '') . "
                 ORDER BY CASE WHEN g.status = 'Pending' THEN 0 ELSE 1 END, g.id DESC LIMIT 60"
            );
            $gSt->execute($bp);
            foreach ($gSt->fetchAll(PDO::FETCH_ASSOC) as $gr) {
                $gr['out_date'] = (string) ($gr['out_datetime'] ?? $gr['out_date'] ?? '');
                $gr['in_date'] = (string) ($gr['expected_return'] ?? $gr['in_date'] ?? '');
                $gatepasses[] = $gr;
            }
        } catch (Throwable $e) {
        }
        try {
            $cSt = $pdo->prepare(
                "SELECT c.*, COALESCE(s.name_en, 'Student') AS student_name
                 FROM hostel_complaints c
                 LEFT JOIN students s ON s.id = c.student_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (c.branch_id = ? OR c.branch_id IS NULL)' : '') . "
                 ORDER BY CASE WHEN c.status IN ('Open','In Progress') THEN 0 ELSE 1 END, c.id DESC LIMIT 60"
            );
            $cSt->execute($bp);
            $complaints = $cSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $dayLabels = [0 => 'Saturday', 1 => 'Sunday', 2 => 'Monday', 3 => 'Tuesday', 4 => 'Wednesday', 5 => 'Thursday', 6 => 'Friday'];
            $mSt = $pdo->prepare("SELECT * FROM hostel_mess_menu WHERE 1=1{$bw} ORDER BY day_of_week ASC");
            $mSt->execute($bp);
            foreach ($mSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                $dow = (int) ($mr['day_of_week'] ?? 0);
                $mr['day_name'] = $dayLabels[$dow] ?? (string) ($mr['day_of_week'] ?? '');
                $messMenu[] = $mr;
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'rooms' => $rooms,
            'allocations' => $allocations,
            'gatepasses' => $gatepasses,
            'complaints' => $complaints,
            'mess_menu' => $messMenu,
        ]);
    }

    public static function transport(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'transport', 'transport_routes');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? '')));
            try {
                if (is_file(__DIR__ . '/../../../admin/transport_common.php')) {
                    require_once __DIR__ . '/../../../admin/transport_common.php';
                }
                if ($action === 'create_route') {
                    $rName = mb_substr(trim((string) ($body['route_name'] ?? '')), 0, 150);
                    $vehicleId = (int) ($body['vehicle_id'] ?? 0) ?: null;
                    $vehicleNo = mb_substr(trim((string) ($body['vehicle_no'] ?? '')), 0, 50);
                    $driverName = mb_substr(trim((string) ($body['driver_name'] ?? '')), 0, 120);
                    $driverPhone = mb_substr(trim((string) ($body['driver_phone'] ?? '')), 0, 30);
                    $fare = round((float) ($body['monthly_fee'] ?? $body['monthly_fare'] ?? $body['fare'] ?? 0), 2);
                    if ($rName === '') {
                        api_err('রুটের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if ($vehicleId === null && $vehicleNo !== '') {
                        try {
                            $vChk = $pdo->prepare('SELECT id FROM transport_vehicles WHERE vehicle_no = ? LIMIT 1');
                            $vChk->execute([$vehicleNo]);
                            $foundVid = (int) ($vChk->fetchColumn() ?: 0);
                            if ($foundVid > 0) {
                                $vehicleId = $foundVid;
                            } else {
                                $remarksParts = [];
                                if ($driverName !== '') { $remarksParts[] = 'Driver: ' . $driverName; }
                                if ($driverPhone !== '') { $remarksParts[] = 'Phone: ' . $driverPhone; }
                                $pdo->prepare("INSERT INTO transport_vehicles (vehicle_no, vehicle_name, status, remarks) VALUES (?, ?, 'Active', ?)")
                                    ->execute([$vehicleNo, $vehicleNo, $remarksParts ? implode(' | ', $remarksParts) : null]);
                                $vehicleId = (int) $pdo->lastInsertId();
                            }
                        } catch (Throwable $eVeh) {
                        }
                    }
                    try {
                        $pdo->prepare("INSERT INTO transport_routes (route_name, vehicle_id, monthly_fee, status) VALUES (?, ?, ?, 'Active')")
                            ->execute([$rName, $vehicleId, $fare]);
                    } catch (Throwable $eF) {
                        $pdo->prepare("INSERT INTO transport_routes (route_name, vehicle_id, status) VALUES (?, ?, 'Active')")
                            ->execute([$rName, $vehicleId]);
                    }
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'route_name' => $rName, 'vehicle_id' => $vehicleId], 'নতুন রুট যুক্ত হয়েছে', 201);
                }
                if ($action === 'assign_student') {
                    $stuRaw = trim((string) ($body['student_id'] ?? ''));
                    $sSt = $pdo->prepare('SELECT id FROM students WHERE id = ? OR student_id = ? LIMIT 1');
                    $sSt->execute([ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
                    $studentId = (int) ($sSt->fetchColumn() ?: 0);
                    $routeId = (int) ($body['route_id'] ?? 0);
                    $stopId = (int) ($body['stop_id'] ?? 0);
                    if ($studentId <= 0 || $routeId <= 0) {
                        api_err('সঠিক student_id ও route_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $token = bin2hex(random_bytes(16));
                    $pdo->prepare(
                        "INSERT INTO transport_student_assign (student_id, route_id, stop_id, tracking_token, assigned_date, status)
                         VALUES (?, ?, ?, ?, CURDATE(), 'Active')"
                    )->execute([$studentId, $routeId, $stopId, $token]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'শিক্ষার্থী রুটে যুক্ত হয়েছে', 201);
                }
                api_err('সঠিক action (create_route/assign_student) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                api_err('পরিবহন তথ্য সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
        }

        $routes = [];
        $vehicles = [];
        $drivers = [];
        $gps = ['provider_name' => 'traccar', 'connection_status' => 'Not Tested', 'configured' => false, 'last_tested_at' => null];
        $assignments = [];

        try {
            $rRows = $pdo->query(
                "SELECT r.*, COALESCE(v.vehicle_no, '') AS vehicle_no, COALESCE(e.name, '') AS driver_name, COALESCE(e.mobile, '') AS driver_phone
                 FROM transport_routes r
                 LEFT JOIN transport_vehicles v ON v.id = r.vehicle_id
                 LEFT JOIN employees e ON e.id = v.driver_id
                 ORDER BY r.id ASC LIMIT 80"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rRows as $rr) {
                $rr['fare'] = round((float) ($rr['monthly_fee'] ?? $rr['fare'] ?? 0), 2);
                $routes[] = $rr;
            }
        } catch (Throwable $e) {
        }
        try {
            $vehicles = $pdo->query(
                "SELECT v.*, COALESCE(e.name, '') AS driver_name, COALESCE(e.mobile, '') AS driver_phone
                 FROM transport_vehicles v
                 LEFT JOIN employees e ON e.id = v.driver_id
                 ORDER BY v.id ASC LIMIT 80"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $drivers = $pdo->query("SELECT id, employee_id, name, mobile FROM employees WHERE status = 'Active' AND (LOWER(type) LIKE '%staff%' OR id IN (SELECT driver_id FROM transport_vehicles WHERE driver_id IS NOT NULL)) ORDER BY name ASC LIMIT 60")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $gRow = $pdo->query('SELECT provider_name, base_url, poll_interval_sec, connection_status, last_tested_at FROM transport_gps_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($gRow) {
                $gps = [
                    'provider_name' => (string) ($gRow['provider_name'] ?? 'traccar'),
                    'connection_status' => (string) ($gRow['connection_status'] ?? 'Not Tested'),
                    'configured' => trim((string) ($gRow['base_url'] ?? '')) !== '',
                    'poll_interval_sec' => (int) ($gRow['poll_interval_sec'] ?? 20),
                    'last_tested_at' => $gRow['last_tested_at'] ?? null,
                ];
            }
        } catch (Throwable $e) {
        }
        try {
            $aw = ["ta.status = 'Active'"];
            $ap = [];
            if ($branchId > 0) {
                $aw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $ap[] = $branchId;
            }
            $aSt = $pdo->prepare(
                "SELECT ta.id, ta.student_id, ta.route_id, ta.stop_id, ta.assigned_date, ta.status,
                        COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code,
                        COALESCE(r.route_name, '') AS route_name, COALESCE(st.stop_name, '') AS stop_name
                 FROM transport_student_assign ta
                 LEFT JOIN students s ON s.id = ta.student_id
                 LEFT JOIN transport_routes r ON r.id = ta.route_id
                 LEFT JOIN transport_stops st ON st.id = ta.stop_id
                 WHERE " . implode(' AND ', $aw) . '
                 ORDER BY ta.id DESC LIMIT 120'
            );
            $aSt->execute($ap);
            $assignments = $aSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok([
            'routes' => $routes,
            'vehicles' => $vehicles,
            'drivers' => $drivers,
            'gps_status' => $gps,
            'assignments' => $assignments,
        ]);
    }

    public static function library(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'library', 'library_books');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'add_book')));
            try {
                if ($action === 'add_book') {
                    $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 255);
                    if ($title === '') {
                        api_err('বইয়ের নাম (title) আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $author = mb_substr(trim((string) ($body['author'] ?? '')), 0, 150);
                    $code = mb_substr(trim((string) ($body['book_code'] ?? '')), 0, 50) ?: ('BK' . strtoupper(bin2hex(random_bytes(3))));
                    $isbn = mb_substr(trim((string) ($body['isbn'] ?? '')), 0, 30) ?: null;
                    $categoryId = (int) ($body['category_id'] ?? 0) ?: null;
                    $catName = trim((string) ($body['category'] ?? ''));
                    if ($categoryId === null && $catName !== '') {
                        try {
                            $cSt = $pdo->prepare('SELECT id FROM library_categories WHERE category_name = ? LIMIT 1');
                            $cSt->execute([$catName]);
                            $cid = (int) ($cSt->fetchColumn() ?: 0);
                            if ($cid <= 0) {
                                $pdo->prepare("INSERT INTO library_categories (category_name, status) VALUES (?, 'Active')")->execute([mb_substr($catName, 0, 100)]);
                                $cid = (int) $pdo->lastInsertId();
                            }
                            $categoryId = $cid;
                        } catch (Throwable $eCat) {
                        }
                    }
                    $copies = max(1, (int) ($body['total_copies'] ?? $body['copies'] ?? 1));
                    $price = round((float) ($body['price'] ?? 0), 2);
                    $shelf = mb_substr(trim((string) ($body['shelf_no'] ?? '')), 0, 30) ?: null;

                    $pdo->prepare(
                        "INSERT INTO library_books (book_code, isbn, title, author, category_id, shelf_no, price, total_copies, available_copies, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                    )->execute([$code, $isbn, $title, $author, $categoryId, $shelf, $price, $copies, $copies]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'book_code' => $code, 'title' => $title], 'বই যুক্ত হয়েছে', 201);
                }

                if ($action === 'issue') {
                    $bookId = (int) ($body['book_id'] ?? 0);
                    $stuRaw = trim((string) ($body['student_id'] ?? ''));
                    $sSt = $pdo->prepare('SELECT id FROM students WHERE id = ? OR student_id = ? LIMIT 1');
                    $sSt->execute([ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
                    $studentId = (int) ($sSt->fetchColumn() ?: 0);
                    $dueDateRaw = trim((string) ($body['due_date'] ?? ''));
                    $dueDate = $dueDateRaw !== '' ? $dueDateRaw : date('Y-m-d', strtotime('+14 days'));
                    if ($bookId <= 0 || $studentId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
                        api_err('সঠিক book_id, student_id ও due_date আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->beginTransaction();
                    $bSt = $pdo->prepare('SELECT id, available_copies FROM library_books WHERE id = ? FOR UPDATE');
                    $bSt->execute([$bookId]);
                    $bk = $bSt->fetch(PDO::FETCH_ASSOC);
                    if (!$bk || (int) $bk['available_copies'] <= 0) {
                        $pdo->rollBack();
                        api_err('এই বইটি বর্তমানে স্টকে নেই।', 409, 'OUT_OF_STOCK');
                    }
                    $pdo->prepare(
                        "INSERT INTO library_issues (book_id, student_id, issue_date, due_date, status, issued_by)
                         VALUES (?, ?, CURDATE(), ?, 'Issued', ?)"
                    )->execute([$bookId, $studentId, $dueDate, self::actorName($auth)]);
                    $issueId = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE library_books SET available_copies = available_copies - 1 WHERE id = ?')->execute([$bookId]);
                    $pdo->commit();
                    api_ok(['id' => $issueId, 'book_id' => $bookId, 'student_id' => $studentId, 'due_date' => $dueDate], 'বই ইস্যু সম্পন্ন হয়েছে', 201);
                }

                if ($action === 'return') {
                    $issueId = (int) ($body['issue_id'] ?? $body['id'] ?? 0);
                    if ($issueId <= 0) {
                        api_err('issue_id আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $fine = round(max(0.0, (float) ($body['fine_amount'] ?? 0)), 2);
                    $pdo->beginTransaction();
                    $iSt = $pdo->prepare("SELECT id, book_id FROM library_issues WHERE id = ? AND status = 'Issued' FOR UPDATE");
                    $iSt->execute([$issueId]);
                    $iss = $iSt->fetch(PDO::FETCH_ASSOC);
                    if (!$iss) {
                        $pdo->rollBack();
                        api_err('সক্রিয় ইস্যু রেকর্ড পাওয়া যায়নি।', 404, 'NOT_FOUND');
                    }
                    $pdo->prepare("UPDATE library_issues SET status = 'Returned', return_date = CURDATE(), fine_amount = ? WHERE id = ?")
                        ->execute([$fine, $issueId]);
                    $pdo->prepare('UPDATE library_books SET available_copies = LEAST(total_copies, available_copies + 1) WHERE id = ?')
                        ->execute([(int) $iss['book_id']]);
                    $pdo->commit();
                    api_ok(['id' => $issueId, 'status' => 'Returned', 'fine_amount' => $fine], 'বই ফেরত নেওয়া হয়েছে');
                }
                api_err('সঠিক action (add_book/issue/return) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[admin/library POST] ' . $e->getMessage());
                api_err('লাইব্রেরি কার্যক্রম সম্পন্ন করা যায়নি।', 500, 'OPERATION_FAILED');
            }
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        $books = [];
        $issues = [];
        $summary = ['total_copies' => 0, 'available_copies' => 0, 'active_issues' => 0];

        try {
            $bw = ["lb.status = 'Active'"];
            $bp = [];
            if ($q !== '') {
                $like = '%' . $q . '%';
                $bw[] = '(lb.title LIKE ? OR lb.author LIKE ? OR lb.book_code LIKE ? OR lb.isbn LIKE ?)';
                array_push($bp, $like, $like, $like, $like);
            }
            $bSt = $pdo->prepare(
                "SELECT lb.*, COALESCE(lc.category_name, '') AS category_name
                 FROM library_books lb
                 LEFT JOIN library_categories lc ON lc.id = lb.category_id
                 WHERE " . implode(' AND ', $bw) . ' ORDER BY lb.id DESC LIMIT 120'
            );
            $bSt->execute($bp);
            foreach ($bSt->fetchAll(PDO::FETCH_ASSOC) as $bk) {
                $bk['category'] = (string) ($bk['category_name'] ?? '');
                $books[] = $bk;
            }
            $summary['total_copies'] = (int) $pdo->query('SELECT COALESCE(SUM(total_copies), 0) FROM library_books')->fetchColumn();
            $summary['available_copies'] = (int) $pdo->query('SELECT COALESCE(SUM(available_copies), 0) FROM library_books')->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $iw = ['1=1'];
            $ip = [];
            if ($branchId > 0) {
                $iw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $ip[] = $branchId;
            }
            $iSt = $pdo->prepare(
                "SELECT li.*, COALESCE(lb.title, '') AS book_title, COALESCE(lb.book_code, '') AS book_code,
                        COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code
                 FROM library_issues li
                 LEFT JOIN library_books lb ON lb.id = li.book_id
                 LEFT JOIN students s ON s.id = li.student_id
                 WHERE " . implode(' AND ', $iw) . "
                 ORDER BY CASE WHEN li.status = 'Issued' THEN 0 ELSE 1 END, li.id DESC LIMIT 80"
            );
            $iSt->execute($ip);
            $issues = $iSt->fetchAll(PDO::FETCH_ASSOC);
            $summary['active_issues'] = (int) $pdo->query("SELECT COUNT(*) FROM library_issues WHERE status = 'Issued'")->fetchColumn();
        } catch (Throwable $e) {
        }

        api_ok(['summary' => $summary, 'books' => $books, 'issues' => $issues]);
    }

    public static function inventory(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'inventory', 'inventory_items');
        $branchId = self::branchId($auth);
        $bw = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
        $bp = $branchId > 0 ? [$branchId] : [];

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'add_item')));
            try {
                if ($action === 'add_item') {
                    try {
                        $pdo->exec("CREATE TABLE IF NOT EXISTS inv_categories (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Active') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                        foreach ([
                            'item_code' => 'VARCHAR(50) NULL',
                            'category_id' => 'INT NULL',
                            'cost_price' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
                            'sale_price' => 'DECIMAL(12,2) NOT NULL DEFAULT 0',
                            'status' => "VARCHAR(20) NOT NULL DEFAULT 'Active'",
                            'branch_id' => 'INT NULL',
                        ] as $iCol => $iDef) {
                            $chkI = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'inventory_items' AND COLUMN_NAME = ?");
                            $chkI->execute([$iCol]);
                            if (!$chkI->fetch()) {
                                $pdo->exec("ALTER TABLE inventory_items ADD COLUMN `$iCol` $iDef");
                            }
                        }
                    } catch (Throwable $eInvCol) {
                    }
                    $name = mb_substr(trim((string) ($body['name'] ?? $body['item_name'] ?? '')), 0, 150);
                    if ($name === '') {
                        api_err('পণ্যের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $code = mb_substr(trim((string) ($body['item_code'] ?? '')), 0, 50) ?: null;
                    $catName = mb_substr(trim((string) ($body['category'] ?? '')), 0, 100);
                    $catId = (int) ($body['category_id'] ?? 0) ?: null;
                    if ($catId === null && $catName !== '') {
                        try {
                            $cChk = $pdo->prepare('SELECT id FROM inv_categories WHERE name = ? LIMIT 1');
                            $cChk->execute([$catName]);
                            $catId = (int) ($cChk->fetchColumn() ?: 0) ?: null;
                            if ($catId === null) {
                                $pdo->prepare("INSERT INTO inv_categories (name, status) VALUES (?, 'Active')")->execute([$catName]);
                                $catId = (int) $pdo->lastInsertId();
                            }
                        } catch (Throwable $eCat) {
                        }
                    }
                    $stock = max(0, (int) ($body['stock_qty'] ?? $body['quantity'] ?? 0));
                    $unitPrice = round(max(0.0, (float) ($body['unit_price'] ?? 0)), 2);
                    $cost = round(max(0.0, (float) ($body['cost_price'] ?? $unitPrice)), 2);
                    $sale = round(max(0.0, (float) ($body['sale_price'] ?? $unitPrice)), 2);
                    $pdo->prepare("INSERT INTO inventory_items (name, item_code, category_id, stock_qty, cost_price, sale_price, status, branch_id) VALUES (?, ?, ?, ?, ?, ?, 'Active', ?)")
                        ->execute([$name, $code, $catId, $stock, $cost, $sale, $branchId > 0 ? $branchId : null]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'name' => $name], 'পণ্য যুক্ত হয়েছে', 201);
                }
                api_err('সঠিক action (add_item) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                api_err('ইনভেন্টরি সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
        }

        $items = [];
        $purchases = [];
        $sales = [];
        $summary = ['total_items' => 0, 'low_stock_count' => 0, 'total_stock_value' => 0.0, 'total_sales_due' => 0.0, 'total_purchase_due' => 0.0];

        $dues = [];
        try {
            $iSt = $pdo->prepare(
                "SELECT ii.*, COALESCE(ic.name, '') AS category_name
                 FROM inventory_items ii
                 LEFT JOIN inv_categories ic ON ic.id = ii.category_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (ii.branch_id = ? OR ii.branch_id IS NULL)' : '') . '
                 ORDER BY ii.id DESC LIMIT 120'
            );
            $iSt->execute($bp);
            foreach ($iSt->fetchAll(PDO::FETCH_ASSOC) as $it) {
                $it['item_name'] = (string) ($it['name'] ?? '');
                $it['category'] = (string) ($it['category_name'] ?? '');
                $it['unit_price'] = round((float) ($it['sale_price'] ?? $it['cost_price'] ?? 0), 2);
                $qty = (int) ($it['stock_qty'] ?? 0);
                $reorder = (int) ($it['reorder_level'] ?? 0);
                if ($reorder > 0 && $qty <= $reorder) {
                    $summary['low_stock_count']++;
                }
                $summary['total_stock_value'] += $qty * (float) ($it['cost_price'] ?? 0);
                $items[] = $it;
            }
            $summary['total_items'] = count($items);
            $summary['total_stock_value'] = round($summary['total_stock_value'], 2);
        } catch (Throwable $e) {
            try {
                $iSt2 = $pdo->prepare("SELECT * FROM inventory_items WHERE 1=1{$bw} ORDER BY id DESC LIMIT 120");
                $iSt2->execute($bp);
                foreach ($iSt2->fetchAll(PDO::FETCH_ASSOC) as $it) {
                    $it['item_name'] = (string) ($it['name'] ?? '');
                    $it['unit_price'] = round((float) ($it['sale_price'] ?? $it['cost_price'] ?? 0), 2);
                    $items[] = $it;
                }
                $summary['total_items'] = count($items);
            } catch (Throwable $e2) {
            }
        }
        try {
            $pSt = $pdo->prepare("SELECT * FROM inv_purchases WHERE 1=1{$bw} ORDER BY id DESC LIMIT 30");
            $pSt->execute($bp);
            $purchases = $pSt->fetchAll(PDO::FETCH_ASSOC);
            $dSt = $pdo->prepare("SELECT COALESCE(SUM(due_amount), 0) FROM inv_purchases WHERE 1=1{$bw}");
            $dSt->execute($bp);
            $summary['total_purchase_due'] = round((float) $dSt->fetchColumn(), 2);
        } catch (Throwable $e) {
        }
        try {
            $sSt = $pdo->prepare("SELECT * FROM sales_invoices WHERE 1=1{$bw} ORDER BY id DESC LIMIT 30");
            $sSt->execute($bp);
            $sales = $sSt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($sales as $sr) {
                if ((float) ($sr['due_amount'] ?? 0) > 0) {
                    $sr['buyer_name'] = (string) ($sr['customer_name'] ?? $sr['buyer_name'] ?? 'Student/Buyer');
                    $dues[] = $sr;
                }
            }
            $sdSt = $pdo->prepare("SELECT COALESCE(SUM(due_amount), 0) FROM sales_invoices WHERE 1=1{$bw}");
            $sdSt->execute($bp);
            $summary['total_sales_due'] = round((float) $sdSt->fetchColumn(), 2);
        } catch (Throwable $e) {
        }

        api_ok(['summary' => $summary, 'items' => $items, 'purchases' => $purchases, 'sales' => $sales, 'dues' => $dues]);
    }

    public static function canteen(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'canteen', 'canteen_pos');
        $branchId = self::branchId($auth);
        $bw = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
        $bp = $branchId > 0 ? [$branchId] : [];

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'pos_sale')));
            try {
                require_once __DIR__ . '/../../../config/branch_scope.php';
                try { branch_ensure_column($pdo, 'canteen_menu_items'); } catch (Throwable $eB1) {}
                try { branch_ensure_column($pdo, 'canteen_sales'); } catch (Throwable $eB2) {}
                if ($action === 'add_menu_item') {
                    $name = mb_substr(trim((string) ($body['name'] ?? '')), 0, 150);
                    $price = round(max(0.0, (float) ($body['price'] ?? 0)), 2);
                    if ($name === '' || $price <= 0) {
                        api_err('মেনু আইটেমের নাম ও মূল্য আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare("INSERT INTO canteen_menu_items (name, price, status, branch_id) VALUES (?, ?, 'Active', ?)")
                        ->execute([$name, $price, $branchId > 0 ? $branchId : null]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'name' => $name], 'মেনু আইটেম যুক্ত হয়েছে', 201);
                }
                if ($action === 'pos_sale') {
                    $customerName = mb_substr(trim((string) ($body['customer_name'] ?? $body['buyer_name'] ?? 'Walk-in Customer')), 0, 150);
                    $buyerType = in_array((string) ($body['buyer_type'] ?? 'walkin'), ['walkin', 'student', 'employee'], true) ? (string) $body['buyer_type'] : 'walkin';
                    $studentPk = (int) ($body['student_pk'] ?? 0) ?: null;
                    $employeePk = (int) ($body['employee_pk'] ?? 0) ?: null;
                    $discount = round(max(0.0, (float) ($body['discount_amount'] ?? 0)), 2);
                    $lineItems = is_array($body['items'] ?? null) ? $body['items'] : [];
                    if (!$lineItems && !empty($body['item_id'])) {
                        $lineItems = [['menu_item_id' => (int) $body['item_id'], 'qty' => max(1, (int) ($body['qty'] ?? $body['quantity'] ?? 1))]];
                    }
                    if (!$lineItems) {
                        api_err('কমপক্ষে একটি আইটেম নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                    }

                    $pdo->beginTransaction();
                    $total = 0.0;
                    $prepared = [];
                    $mSt = $pdo->prepare('SELECT id, price FROM canteen_menu_items WHERE id = ? LIMIT 1');
                    foreach ($lineItems as $li) {
                        $mid = (int) ($li['menu_item_id'] ?? $li['item_id'] ?? $li['id'] ?? 0);
                        $qty = max(1, (int) ($li['qty'] ?? $li['quantity'] ?? 1));
                        if ($mid <= 0) {
                            continue;
                        }
                        $mSt->execute([$mid]);
                        $mRow = $mSt->fetch(PDO::FETCH_ASSOC);
                        if (!$mRow) {
                            continue;
                        }
                        $rate = round((float) $mRow['price'], 2);
                        $amt = round($rate * $qty, 2);
                        $total += $amt;
                        $prepared[] = [$mid, $qty, $rate, $amt];
                    }
                    if (!$prepared) {
                        $pdo->rollBack();
                        api_err('সঠিক মেনু আইটেম পাওয়া যায়নি।', 422, 'VALIDATION_ERROR');
                    }
                    $net = max(0.0, round($total - $discount, 2));
                    $payStatus = strtolower(trim((string) ($body['payment_status'] ?? 'paid')));
                    if (array_key_exists('paid_amount', $body)) {
                        $paid = round(max(0.0, (float) $body['paid_amount']), 2);
                    } elseif ($payStatus === 'due' || $payStatus === 'unpaid') {
                        $paid = 0.0;
                    } else {
                        $paid = $net;
                    }
                    $due = max(0.0, round($net - $paid, 2));
                    $invNo = 'CNT' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));

                    $pdo->prepare(
                        "INSERT INTO canteen_sales (invoice_no, buyer_type, student_pk, employee_pk, customer_name, total_amount, discount_amount, paid_amount, due_amount, branch_id)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([$invNo, $buyerType, $studentPk, $employeePk, $customerName, $total, $discount, $paid, $due, $branchId > 0 ? $branchId : null]);
                    $saleId = (int) $pdo->lastInsertId();

                    $insLine = $pdo->prepare('INSERT INTO canteen_sale_items (sale_id, menu_item_id, qty, rate, amount) VALUES (?, ?, ?, ?, ?)');
                    foreach ($prepared as [$mid, $qty, $rate, $amt]) {
                        $insLine->execute([$saleId, $mid, $qty, $rate, $amt]);
                    }
                    if ($paid > 0) {
                        $pdo->prepare('INSERT INTO canteen_sale_payments (sale_id, amount) VALUES (?, ?)')->execute([$saleId, $paid]);
                    }
                    $pdo->commit();
                    api_ok(['id' => $saleId, 'invoice_no' => $invNo, 'total_amount' => $total, 'paid_amount' => $paid, 'due_amount' => $due], 'ক্যান্টিন বিক্রয় সম্পন্ন হয়েছে', 201);
                }
                api_err('সঠিক action (pos_sale) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[admin/canteen POST] ' . $e->getMessage());
                api_err('ক্যান্টিন বিক্রয় সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
        }

        $menu = [];
        $dues = [];
        $summary = ['menu_count' => 0, 'today_sales' => 0.0, 'total_due' => 0.0];

        try {
            $mSt = $pdo->prepare("SELECT * FROM canteen_menu_items WHERE status = 'Active'{$bw} ORDER BY name ASC LIMIT 120");
            $mSt->execute($bp);
            $menu = $mSt->fetchAll(PDO::FETCH_ASSOC);
            $summary['menu_count'] = count($menu);
        } catch (Throwable $e) {
        }
        try {
            $tSt = $pdo->prepare("SELECT COALESCE(SUM(total_amount - discount_amount), 0) FROM canteen_sales WHERE DATE(created_at) = CURDATE(){$bw}");
            $tSt->execute($bp);
            $summary['today_sales'] = round((float) $tSt->fetchColumn(), 2);

            $dTot = $pdo->prepare("SELECT COALESCE(SUM(due_amount), 0) FROM canteen_sales WHERE due_amount > 0{$bw}");
            $dTot->execute($bp);
            $summary['total_due'] = round((float) $dTot->fetchColumn(), 2);

            $dSt = $pdo->prepare("SELECT * FROM canteen_sales WHERE due_amount > 0{$bw} ORDER BY id DESC LIMIT 50");
            $dSt->execute($bp);
            foreach ($dSt->fetchAll(PDO::FETCH_ASSOC) as $cd) {
                $cd['buyer_name'] = (string) ($cd['customer_name'] ?? 'Customer');
                $dues[] = $cd;
            }
        } catch (Throwable $e) {
        }

        api_ok(['summary' => $summary, 'menu' => $menu, 'dues' => $dues]);
    }

    public static function assets(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'assets', 'asset_items');
        $branchId = self::branchId($auth);
        try {
            require_once __DIR__ . '/../../../config/asset_helpers.php';
            asset_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'add_maintenance')));
            try {
                if ($action === 'add_item') {
                    $name = mb_substr(trim((string) ($body['name'] ?? '')), 0, 150);
                    if ($name === '') {
                        api_err('সম্পদের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $code = mb_substr(trim((string) ($body['asset_code'] ?? '')), 0, 50) ?: ('AST-' . strtoupper(bin2hex(random_bytes(3))));
                    $catId = (int) ($body['category_id'] ?? 0);
                    $catName = mb_substr(trim((string) ($body['category'] ?? '')), 0, 100);
                    if ($catId <= 0 && $catName !== '') {
                        $cQ = $pdo->prepare('SELECT id FROM asset_categories WHERE LOWER(name) = LOWER(?) LIMIT 1');
                        $cQ->execute([$catName]);
                        $catId = (int) ($cQ->fetchColumn() ?: 0);
                        if ($catId <= 0) {
                            $pdo->prepare("INSERT INTO asset_categories (name, status) VALUES (?, 'Active')")->execute([$catName]);
                            $catId = (int) $pdo->lastInsertId();
                        }
                    }
                    if ($catId <= 0) {
                        $catId = (int) ($pdo->query("SELECT id FROM asset_categories ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
                        if ($catId <= 0) {
                            $pdo->exec("INSERT INTO asset_categories (name, status) VALUES ('General', 'Active')");
                            $catId = (int) $pdo->lastInsertId();
                        }
                    }
                    $cost = round(max(0.0, (float) ($body['purchase_cost'] ?? $body['unit_cost'] ?? $body['value'] ?? 0)), 2);
                    $cond = mb_substr(trim((string) ($body['condition_status'] ?? $body['condition'] ?? 'Good')), 0, 40);
                    $loc = mb_substr(trim((string) ($body['location'] ?? '')), 0, 120) ?: null;
                    try {
                        $pdo->prepare("INSERT INTO asset_items (branch_id, asset_code, name, category_id, unit_cost, total_cost, current_value, condition_status, location, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')")
                            ->execute([$branchId > 0 ? $branchId : null, $code, $name, $catId, $cost, $cost, $cost, $cond, $loc]);
                    } catch (Throwable $eA) {
                        $pdo->prepare("INSERT INTO asset_items (branch_id, asset_code, name, category_id, unit_cost, total_cost, current_value, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active')")
                            ->execute([$branchId > 0 ? $branchId : null, $code, $name, $catId, $cost, $cost, $cost]);
                    }
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'asset_code' => $code, 'name' => $name], 'নতুন সম্পদ যুক্ত হয়েছে', 201);
                }
                if ($action === 'add_maintenance') {
                    $assetId = (int) ($body['asset_id'] ?? 0);
                    $logType = in_array((string) ($body['log_type'] ?? 'Maintenance'), ['Maintenance', 'Repair', 'Inspection', 'Disposal'], true) ? (string) $body['log_type'] : 'Maintenance';
                    $logDate = trim((string) ($body['log_date'] ?? date('Y-m-d')));
                    $cost = round(max(0.0, (float) ($body['cost'] ?? 0)), 2);
                    $vendor = mb_substr(trim((string) ($body['vendor_or_person'] ?? '')), 0, 120) ?: null;
                    $details = mb_substr(trim((string) ($body['details'] ?? '')), 0, 1000) ?: null;
                    if ($assetId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $logDate)) {
                        api_err('asset_id ও সঠিক log_date আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare(
                        "INSERT INTO asset_maintenance_logs (branch_id, asset_id, log_type, log_date, cost, vendor_or_person, details, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                    )->execute([$branchId > 0 ? $branchId : null, $assetId, $logType, $logDate, $cost, $vendor, $details, self::actorName($auth)]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'মেইনটেন্যান্স লগ যুক্ত হয়েছে', 201);
                }
                api_err('সঠিক action (add_item/add_maintenance) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                api_err('অ্যাসেট তথ্য সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
        }

        $bw = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
        $bp = $branchId > 0 ? [$branchId] : [];
        $kpis = ['total_items' => 0, 'total_categories' => 0, 'total_value' => 0.0, 'total_maintenance_cost' => 0.0, 'needs_repair_count' => 0];
        $items = [];
        $categories = [];
        $logs = [];

        try {
            $categories = $pdo->query("SELECT * FROM asset_categories WHERE status = 'Active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            $kpis['total_categories'] = count($categories);
        } catch (Throwable $e) {
        }
        try {
            $iSt = $pdo->prepare(
                "SELECT ai.*, COALESCE(ac.name, '') AS category_name
                 FROM asset_items ai
                 LEFT JOIN asset_categories ac ON ac.id = ai.category_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (ai.branch_id = ? OR ai.branch_id IS NULL)' : '') . '
                 ORDER BY ai.id DESC LIMIT 100'
            );
            $iSt->execute($bp);
            foreach ($iSt->fetchAll(PDO::FETCH_ASSOC) as $it) {
                $val = round((float) ($it['total_cost'] ?? $it['current_value'] ?? $it['unit_cost'] ?? $it['purchase_cost'] ?? 0), 2);
                $it['purchase_cost'] = $val;
                $it['category'] = (string) ($it['category_name'] ?? '');
                $it['condition'] = (string) ($it['condition_status'] ?? 'Good');
                $kpis['total_value'] += $val;
                if (in_array((string) ($it['condition_status'] ?? ''), ['Needs Repair', 'Damaged'], true)) {
                    $kpis['needs_repair_count']++;
                }
                $items[] = $it;
            }
            $kpis['total_items'] = count($items);
            $kpis['total_value'] = round($kpis['total_value'], 2);
        } catch (Throwable $e) {
        }
        try {
            $lSt = $pdo->prepare(
                "SELECT ml.*, COALESCE(ai.name, '') AS asset_name, COALESCE(ai.asset_code, '') AS asset_code
                 FROM asset_maintenance_logs ml
                 LEFT JOIN asset_items ai ON ai.id = ml.asset_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (ml.branch_id = ? OR ml.branch_id IS NULL)' : '') . '
                 ORDER BY ml.log_date DESC, ml.id DESC LIMIT 50'
            );
            $lSt->execute($bp);
            foreach ($lSt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
                $lr['note'] = (string) ($lr['details'] ?? '');
                $lr['maintenance_date'] = (string) ($lr['log_date'] ?? '');
                $logs[] = $lr;
            }
            $cSt = $pdo->prepare("SELECT COALESCE(SUM(cost), 0) FROM asset_maintenance_logs WHERE 1=1{$bw}");
            $cSt->execute($bp);
            $kpis['total_maintenance_cost'] = round((float) $cSt->fetchColumn(), 2);
        } catch (Throwable $e) {
        }

        api_ok([
            'kpis' => $kpis,
            'categories' => $categories,
            'items' => $items,
            'maintenance_logs' => $logs,
            'maintenance' => $logs,
        ]);
    }
}
