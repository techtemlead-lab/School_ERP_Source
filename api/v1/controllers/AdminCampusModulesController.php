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
                // 1. Buildings CRUD
                if ($action === 'save_building') {
                    $id = (int) ($body['id'] ?? 0);
                    $name = mb_substr(trim((string) ($body['name'] ?? '')), 0, 120);
                    $code = mb_substr(trim((string) ($body['code'] ?? '')), 0, 30);
                    $genderType = trim((string) ($body['gender_type'] ?? 'Boys'));
                    if (!in_array($genderType, ['Boys', 'Girls', 'Mixed', 'Staff'], true)) {
                        $genderType = 'Boys';
                    }
                    $floors = max(1, min(30, (int) ($body['total_floors'] ?? 1)));
                    $address = mb_substr(trim((string) ($body['address'] ?? '')), 0, 255);
                    $wardenName = mb_substr(trim((string) ($body['warden_name'] ?? '')), 0, 120);
                    $wardenPhone = mb_substr(trim((string) ($body['warden_phone'] ?? '')), 0, 30);
                    $status = in_array((string) ($body['status'] ?? 'Active'), ['Active', 'Inactive'], true) ? (string) $body['status'] : 'Active';
                    if ($name === '') {
                        api_err('হোস্টেল ভবনের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if ($id > 0) {
                        $pdo->prepare(
                            'UPDATE hostel_buildings SET name = ?, code = ?, gender_type = ?, total_floors = ?, address = ?, warden_name = ?, warden_phone = ?, status = ? WHERE id = ?'
                        )->execute([$name, $code ?: null, $genderType, $floors, $address ?: null, $wardenName ?: null, $wardenPhone ?: null, $status, $id]);
                        api_ok(['id' => $id], 'হোস্টেল ভবন আপডেট হয়েছে');
                    }
                    $pdo->prepare(
                        'INSERT INTO hostel_buildings (branch_id, name, code, gender_type, total_floors, address, warden_name, warden_phone, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$branchId > 0 ? $branchId : null, $name, $code ?: null, $genderType, $floors, $address ?: null, $wardenName ?: null, $wardenPhone ?: null, $status]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'নতুন হোস্টেল ভবন যুক্ত হয়েছে', 201);
                }
                if ($action === 'delete_building') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক building id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $cntSt = $pdo->prepare('SELECT COUNT(*) FROM hostel_rooms WHERE building_id = ?');
                    $cntSt->execute([$id]);
                    if ((int) $cntSt->fetchColumn() > 0) {
                        api_err('এই ভবনে রুম রয়েছে। আগে রুমগুলো মুছে ফেলুন।', 422, 'BUILDING_HAS_ROOMS');
                    }
                    $pdo->prepare('DELETE FROM hostel_buildings WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id], 'হোস্টেল ভবন মুছে ফেলা হয়েছে');
                }

                // 2. Rooms & Beds CRUD
                if ($action === 'save_room') {
                    $id = (int) ($body['id'] ?? 0);
                    $buildingId = (int) ($body['building_id'] ?? 0);
                    $roomNo = mb_substr(trim((string) ($body['room_no'] ?? '')), 0, 30);
                    $floorNo = max(0, min(30, (int) ($body['floor_no'] ?? 1)));
                    $roomType = mb_substr(trim((string) ($body['room_type'] ?? 'Shared')), 0, 40);
                    $capacity = max(1, min(40, (int) ($body['bed_capacity'] ?? $body['capacity'] ?? 4)));
                    $seatFee = max(0.0, round((float) ($body['monthly_seat_fee'] ?? 0), 2));
                    $hasAc = !empty($body['has_ac']) ? 1 : 0;
                    $hasBath = !empty($body['has_attached_bath']) ? 1 : 0;
                    $status = in_array((string) ($body['status'] ?? 'Available'), ['Available', 'Full', 'Maintenance'], true) ? (string) $body['status'] : 'Available';
                    if ($buildingId <= 0 || $roomNo === '') {
                        api_err('ভবন এবং রুম নম্বর আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if ($id > 0) {
                        $pdo->prepare(
                            'UPDATE hostel_rooms SET building_id = ?, room_no = ?, floor_no = ?, room_type = ?, bed_capacity = ?, monthly_seat_fee = ?, has_ac = ?, has_attached_bath = ?, status = ? WHERE id = ?'
                        )->execute([$buildingId, $roomNo, $floorNo, $roomType, $capacity, $seatFee, $hasAc, $hasBath, $status, $id]);
                        if (function_exists('hostel_sync_room_beds')) {
                            hostel_sync_room_beds($pdo, $id, $capacity, $branchId > 0 ? $branchId : null);
                        }
                        api_ok(['id' => $id], 'হোস্টেল রুম আপডেট হয়েছে');
                    }
                    $pdo->prepare(
                        'INSERT INTO hostel_rooms (branch_id, building_id, room_no, floor_no, room_type, bed_capacity, monthly_seat_fee, has_ac, has_attached_bath, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$branchId > 0 ? $branchId : null, $buildingId, $roomNo, $floorNo, $roomType, $capacity, $seatFee, $hasAc, $hasBath, $status]);
                    $newRoomId = (int) $pdo->lastInsertId();
                    if (function_exists('hostel_sync_room_beds')) {
                        hostel_sync_room_beds($pdo, $newRoomId, $capacity, $branchId > 0 ? $branchId : null);
                    }
                    api_ok(['id' => $newRoomId], 'নতুন হোস্টেল রুম ও বেড তৈরি হয়েছে', 201);
                }
                if ($action === 'delete_room') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক room id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $occSt = $pdo->prepare("SELECT COUNT(*) FROM hostel_beds WHERE room_id = ? AND status = 'Occupied'");
                    $occSt->execute([$id]);
                    if ((int) $occSt->fetchColumn() > 0) {
                        api_err('এই রুমে বর্তমানে শিক্ষার্থী অবস্থান করছে। আগে সিট খালি করুন।', 422, 'ROOM_OCCUPIED');
                    }
                    $pdo->prepare('DELETE FROM hostel_beds WHERE room_id = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM hostel_rooms WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id], 'হোস্টেল রুম মুছে ফেলা হয়েছে');
                }
                if ($action === 'toggle_bed_maint') {
                    $bedId = (int) ($body['bed_id'] ?? $body['id'] ?? 0);
                    if ($bedId <= 0) {
                        api_err('সঠিক bed_id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $bSt = $pdo->prepare('SELECT id, room_id, status FROM hostel_beds WHERE id = ? LIMIT 1');
                    $bSt->execute([$bedId]);
                    $bed = $bSt->fetch(PDO::FETCH_ASSOC);
                    if (!$bed) {
                        api_err('বেড পাওয়া যায়নি।', 404, 'NOT_FOUND');
                    }
                    if ((string) $bed['status'] === 'Occupied') {
                        api_err('বরাদ্দকৃত বেড মেইনটেন্যান্সে দেওয়া যাবে না।', 422, 'BED_OCCUPIED');
                    }
                    $next = ((string) $bed['status'] === 'Maintenance') ? 'Available' : 'Maintenance';
                    $pdo->prepare('UPDATE hostel_beds SET status = ? WHERE id = ?')->execute([$next, $bedId]);
                    if (function_exists('hostel_refresh_room_status')) {
                        hostel_refresh_room_status($pdo, (int) $bed['room_id']);
                    }
                    api_ok(['bed_id' => $bedId, 'status' => $next], 'বেড স্ট্যাটাস আপডেট হয়েছে');
                }

                // 3. Allocations (Allocate / Update / Transfer / Vacate)
                if ($action === 'allocate') {
                    $stuRaw = trim((string) ($body['student_id'] ?? ''));
                    $roomId = (int) ($body['room_id'] ?? 0);
                    $bedId = (int) ($body['bed_id'] ?? 0);
                    $seatFee = round((float) ($body['monthly_seat_fee'] ?? 0), 2);
                    $messFee = round((float) ($body['monthly_mess_fee'] ?? 0), 2);
                    $deposit = max(0.0, round((float) ($body['security_deposit'] ?? 0), 2));
                    $mealRaw = trim((string) ($body['meal_plan'] ?? 'Full Board'));
                    $mealMap = ['Full' => 'Full Board', 'Veg' => 'Veg Only', 'None' => 'No Mess'];
                    $mealPlan = $mealMap[$mealRaw] ?? (in_array($mealRaw, ['Full Board', 'Veg Only', 'Special Diet', 'No Mess'], true) ? $mealRaw : 'Full Board');
                    $emgName = mb_substr(trim((string) ($body['emergency_contact_name'] ?? '')), 0, 120) ?: null;
                    $emgPhone = mb_substr(trim((string) ($body['emergency_contact_phone'] ?? '')), 0, 30) ?: null;

                    $sSt = $pdo->prepare('SELECT id FROM students WHERE id = ? OR student_id = ? LIMIT 1');
                    $sSt->execute([ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
                    $stuPk = (int) ($sSt->fetchColumn() ?: 0);
                    if ($stuPk <= 0 || ($roomId <= 0 && $bedId <= 0)) {
                        api_err('সঠিক শিক্ষার্থী এবং রুম/বেড নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                    }

                    $dupSt = $pdo->prepare("SELECT id FROM hostel_allocations WHERE student_id = ? AND status = 'Active' LIMIT 1");
                    $dupSt->execute([$stuPk]);
                    if ($dupSt->fetchColumn()) {
                        api_err('এই শিক্ষার্থীর ইতিমধ্যে একটি সক্রিয় হোস্টেল সিট বরাদ্দ আছে।', 409, 'ALREADY_ALLOCATED');
                    }

                    $pdo->beginTransaction();
                    if ($bedId > 0) {
                        $bQ = $pdo->prepare("SELECT id, room_id, status FROM hostel_beds WHERE id = ? LIMIT 1 FOR UPDATE");
                        $bQ->execute([$bedId]);
                        $bRow = $bQ->fetch(PDO::FETCH_ASSOC);
                        if (!$bRow || (string) $bRow['status'] !== 'Available') {
                            $pdo->rollBack();
                            api_err('নির্বাচিত বেডটি এখন খালি নেই। অন্য বেড বেছে নিন।', 409, 'BED_UNAVAILABLE');
                        }
                        $roomId = (int) $bRow['room_id'];
                    } else {
                        $rCapSt = $pdo->prepare('SELECT id, building_id, bed_capacity, monthly_seat_fee FROM hostel_rooms WHERE id = ? LIMIT 1');
                        $rCapSt->execute([$roomId]);
                        $rCapRow = $rCapSt->fetch(PDO::FETCH_ASSOC);
                        if (!$rCapRow) {
                            $pdo->rollBack();
                            api_err('রুম পাওয়া যায়নি।', 404, 'NOT_FOUND');
                        }
                        if (function_exists('hostel_sync_room_beds')) {
                            hostel_sync_room_beds($pdo, $roomId, max(1, (int) ($rCapRow['bed_capacity'] ?? 4)), $branchId > 0 ? $branchId : null);
                        }
                        $bQ = $pdo->prepare("SELECT id FROM hostel_beds WHERE room_id = ? AND status = 'Available' ORDER BY id ASC LIMIT 1 FOR UPDATE");
                        $bQ->execute([$roomId]);
                        $bedId = (int) ($bQ->fetchColumn() ?: 0);
                        if ($bedId <= 0) {
                            $pdo->rollBack();
                            api_err('এই রুমের সব সিট পূর্ণ হয়ে গেছে। অন্য রুম বেছে নিন বা রুমের ক্যাপাসিটি বাড়ান।', 409, 'ROOM_FULL');
                        }
                    }

                    $rRowSt = $pdo->prepare('SELECT building_id, monthly_seat_fee FROM hostel_rooms WHERE id = ? LIMIT 1');
                    $rRowSt->execute([$roomId]);
                    $rRow = $rRowSt->fetch(PDO::FETCH_ASSOC) ?: [];
                    $bldId = (int) ($rRow['building_id'] ?? 0);
                    if ($seatFee <= 0 && !empty($rRow['monthly_seat_fee'])) {
                        $seatFee = (float) $rRow['monthly_seat_fee'];
                    }

                    $pdo->prepare("UPDATE hostel_beds SET status = 'Occupied', current_student_id = ? WHERE id = ?")->execute([$stuPk, $bedId]);
                    $pdo->prepare(
                        "INSERT INTO hostel_allocations
                         (branch_id, student_id, building_id, room_id, bed_id, allocated_date, monthly_seat_fee, monthly_mess_fee, security_deposit, meal_plan, emergency_contact_name, emergency_contact_phone, status)
                         VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?, ?, ?, ?, ?, 'Active')"
                    )->execute([$branchId > 0 ? $branchId : null, $stuPk, $bldId, $roomId, $bedId, $seatFee, $messFee, $deposit, $mealPlan, $emgName, $emgPhone]);
                    $allocId = (int) $pdo->lastInsertId();
                    try {
                        $pdo->prepare('UPDATE students SET is_hostel_student = 1 WHERE id = ?')->execute([$stuPk]);
                    } catch (Throwable $eS) {
                    }
                    if (function_exists('hostel_refresh_room_status')) {
                        hostel_refresh_room_status($pdo, $roomId);
                    }
                    $pdo->commit();
                    api_ok(['id' => $allocId, 'bed_id' => $bedId], 'শিক্ষার্থীর জন্য হোস্টেল সিট বরাদ্দ হয়েছে', 201);
                }
                if ($action === 'update_allocation') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক allocation id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $seatFee = max(0.0, round((float) ($body['monthly_seat_fee'] ?? 0), 2));
                    $messFee = max(0.0, round((float) ($body['monthly_mess_fee'] ?? 0), 2));
                    $mealPlan = trim((string) ($body['meal_plan'] ?? 'Full Board'));
                    if (!in_array($mealPlan, ['Full Board', 'Veg Only', 'Special Diet', 'No Mess'], true)) {
                        $mealPlan = 'Full Board';
                    }
                    $emgName = mb_substr(trim((string) ($body['emergency_contact_name'] ?? '')), 0, 120) ?: null;
                    $emgPhone = mb_substr(trim((string) ($body['emergency_contact_phone'] ?? '')), 0, 30) ?: null;
                    $pdo->prepare(
                        'UPDATE hostel_allocations SET monthly_seat_fee = ?, monthly_mess_fee = ?, meal_plan = ?, emergency_contact_name = ?, emergency_contact_phone = ? WHERE id = ?'
                    )->execute([$seatFee, $messFee, $mealPlan, $emgName, $emgPhone, $id]);
                    api_ok(['id' => $id], 'সিট বরাদ্দের তথ্য আপডেট হয়েছে');
                }
                if ($action === 'transfer_bed') {
                    $id = (int) ($body['id'] ?? 0);
                    $newBedId = (int) ($body['new_bed_id'] ?? $body['bed_id'] ?? 0);
                    if ($id <= 0 || $newBedId <= 0) {
                        api_err('সঠিক allocation id এবং নতুন bed_id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->beginTransaction();
                    $aSt = $pdo->prepare("SELECT * FROM hostel_allocations WHERE id = ? AND status = 'Active' LIMIT 1 FOR UPDATE");
                    $aSt->execute([$id]);
                    $alloc = $aSt->fetch(PDO::FETCH_ASSOC);
                    $nbSt = $pdo->prepare("SELECT id, room_id, status FROM hostel_beds WHERE id = ? LIMIT 1 FOR UPDATE");
                    $nbSt->execute([$newBedId]);
                    $newBed = $nbSt->fetch(PDO::FETCH_ASSOC);
                    if (!$alloc || !$newBed || (string) $newBed['status'] !== 'Available') {
                        $pdo->rollBack();
                        api_err('বেড পরিবর্তন করা সম্ভব হয়নি (নতুন বেড খালি নেই)।', 409, 'BED_UNAVAILABLE');
                    }
                    $oldBedId = (int) $alloc['bed_id'];
                    $oldRoomId = (int) $alloc['room_id'];
                    $newRoomId = (int) $newBed['room_id'];
                    $nrSt = $pdo->prepare('SELECT building_id FROM hostel_rooms WHERE id = ? LIMIT 1');
                    $nrSt->execute([$newRoomId]);
                    $newBldId = (int) ($nrSt->fetchColumn() ?: 0);

                    $pdo->prepare("UPDATE hostel_beds SET status = 'Available', current_student_id = NULL WHERE id = ?")->execute([$oldBedId]);
                    $pdo->prepare("UPDATE hostel_beds SET status = 'Occupied', current_student_id = ? WHERE id = ?")->execute([(int) $alloc['student_id'], $newBedId]);
                    $pdo->prepare('UPDATE hostel_allocations SET building_id = ?, room_id = ?, bed_id = ? WHERE id = ?')->execute([$newBldId, $newRoomId, $newBedId, $id]);
                    if (function_exists('hostel_refresh_room_status')) {
                        hostel_refresh_room_status($pdo, $oldRoomId);
                        hostel_refresh_room_status($pdo, $newRoomId);
                    }
                    $pdo->commit();
                    api_ok(['id' => $id, 'bed_id' => $newBedId], 'শিক্ষার্থীর সিট পরিবর্তন সম্পন্ন হয়েছে');
                }
                if ($action === 'vacate_bed') {
                    $id = (int) ($body['id'] ?? 0);
                    $damage = max(0.0, round((float) ($body['damage_deduction'] ?? 0), 2));
                    $refundNote = mb_substr(trim((string) ($body['refund_note'] ?? '')), 0, 255) ?: null;
                    if ($id <= 0) {
                        api_err('সঠিক allocation id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->beginTransaction();
                    $aSt = $pdo->prepare("SELECT * FROM hostel_allocations WHERE id = ? AND status = 'Active' LIMIT 1 FOR UPDATE");
                    $aSt->execute([$id]);
                    $alloc = $aSt->fetch(PDO::FETCH_ASSOC);
                    if (!$alloc) {
                        $pdo->rollBack();
                        api_err('সক্রিয় সিট বরাদ্দ পাওয়া যায়নি।', 404, 'NOT_FOUND');
                    }
                    $dep = (float) ($alloc['security_deposit'] ?? 0);
                    $refund = max(0.0, round($dep - $damage, 2));
                    $pdo->prepare("UPDATE hostel_allocations SET status = 'Vacated', vacated_date = CURDATE(), damage_deduction = ?, deposit_refunded = ?, refund_note = ? WHERE id = ?")
                        ->execute([$damage, $refund, $refundNote, $id]);
                    $pdo->prepare("UPDATE hostel_beds SET status = 'Available', current_student_id = NULL WHERE id = ?")->execute([(int) $alloc['bed_id']]);
                    try {
                        $pdo->prepare('UPDATE students SET is_hostel_student = 0 WHERE id = ?')->execute([(int) $alloc['student_id']]);
                    } catch (Throwable $eS) {
                    }
                    if (function_exists('hostel_refresh_room_status')) {
                        hostel_refresh_room_status($pdo, (int) $alloc['room_id']);
                    }
                    $pdo->commit();
                    api_ok(['id' => $id, 'deposit_refunded' => $refund], 'সিট খালি করা হয়েছে');
                }

                // 4. Gate Pass & Visitors
                if ($action === 'issue_gatepass') {
                    $stuPk = (int) ($body['student_id'] ?? 0);
                    $passType = trim((string) ($body['pass_type'] ?? 'Home Visit'));
                    $reason = mb_substr(trim((string) ($body['reason'] ?? '')), 0, 255);
                    $outDt = trim((string) ($body['out_datetime'] ?? date('Y-m-d H:i:s')));
                    $retDt = trim((string) ($body['expected_return'] ?? ''));
                    $escort = mb_substr(trim((string) ($body['escort_name'] ?? '')), 0, 120) ?: null;
                    $escortPhone = mb_substr(trim((string) ($body['escort_phone'] ?? '')), 0, 30) ?: null;
                    if ($stuPk <= 0 || $reason === '') {
                        api_err('শিক্ষার্থী ও গেটপাসের কারণ আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare(
                        "INSERT INTO hostel_gate_passes (branch_id, student_id, pass_type, reason, out_datetime, expected_return, escort_name, escort_phone, status, approved_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Approved', ?)"
                    )->execute([$branchId > 0 ? $branchId : null, $stuPk, $passType, $reason, date('Y-m-d H:i:s', strtotime($outDt)), $retDt !== '' ? date('Y-m-d H:i:s', strtotime($retDt)) : null, $escort, $escortPhone, self::actorName($auth)]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'গেটপাস ইস্যু করা হয়েছে', 201);
                }
                if (in_array($action, ['approve_gatepass', 'reject_gatepass', 'gatepass_decision'], true)) {
                    $id = (int) ($body['id'] ?? $body['pass_id'] ?? $body['gatepass_id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক gatepass id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $dec = strtolower(trim((string) ($body['decision'] ?? $body['status'] ?? '')));
                    if ($dec === 'checkout' || $dec === 'checked_out') {
                        $pdo->prepare("UPDATE hostel_gate_passes SET status = 'Checked Out', actual_out_at = NOW() WHERE id = ?")->execute([$id]);
                        api_ok(['id' => $id, 'status' => 'Checked Out'], 'চেক-আউট নথিভুক্ত হয়েছে');
                    }
                    if ($dec === 'return' || $dec === 'returned') {
                        $pdo->prepare("UPDATE hostel_gate_passes SET status = 'Returned', actual_return_at = NOW() WHERE id = ?")->execute([$id]);
                        api_ok(['id' => $id, 'status' => 'Returned'], 'প্রত্যাবর্তন নথিভুক্ত হয়েছে');
                    }
                    $status = ($action === 'approve_gatepass' || in_array($dec, ['approve', 'approved'], true)) ? 'Approved' : 'Rejected';
                    $pdo->prepare('UPDATE hostel_gate_passes SET status = ?, approved_by = ? WHERE id = ?')
                        ->execute([$status, self::actorName($auth), $id]);
                    api_ok(['id' => $id, 'status' => $status], 'গেটপাস স্ট্যাটাস আপডেট হয়েছে');
                }
                if ($action === 'log_visitor') {
                    $stuPk = (int) ($body['student_id'] ?? 0);
                    $vName = mb_substr(trim((string) ($body['visitor_name'] ?? '')), 0, 120);
                    $relation = mb_substr(trim((string) ($body['relation'] ?? '')), 0, 60);
                    $phone = mb_substr(trim((string) ($body['phone'] ?? '')), 0, 30);
                    $purpose = mb_substr(trim((string) ($body['purpose'] ?? '')), 0, 200);
                    if ($stuPk <= 0 || $vName === '') {
                        api_err('শিক্ষার্থী ও ভিজিটরের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare(
                        'INSERT INTO hostel_visitors (branch_id, student_id, visitor_name, relation, phone, purpose, check_in_at)
                         VALUES (?, ?, ?, ?, ?, ?, NOW())'
                    )->execute([$branchId > 0 ? $branchId : null, $stuPk, $vName, $relation ?: null, $phone ?: null, $purpose ?: null]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'ভিজিটর এন্ট্রি সংরক্ষিত হয়েছে', 201);
                }
                if ($action === 'checkout_visitor') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক visitor id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare('UPDATE hostel_visitors SET check_out_at = NOW() WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id], 'ভিজিটর চেক-আউট সম্পন্ন হয়েছে');
                }

                // 5. Complaints / Maintenance Tickets
                if ($action === 'save_complaint') {
                    $roomId = (int) ($body['room_id'] ?? 0) ?: null;
                    $stuPk = (int) ($body['student_id'] ?? 0) ?: null;
                    $cat = mb_substr(trim((string) ($body['category'] ?? 'Maintenance')), 0, 60);
                    $prio = in_array((string) ($body['priority'] ?? 'Normal'), ['Low', 'Normal', 'High', 'Urgent'], true) ? (string) $body['priority'] : 'Normal';
                    $desc = mb_substr(trim((string) ($body['description'] ?? '')), 0, 500);
                    if ($desc === '') {
                        api_err('অভিযোগ বা সমস্যার বিবরণ লিখুন।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare(
                        "INSERT INTO hostel_complaints (branch_id, student_id, room_id, category, priority, description, status)
                         VALUES (?, ?, ?, ?, ?, ?, 'Open')"
                    )->execute([$branchId > 0 ? $branchId : null, $stuPk, $roomId, $cat, $prio, $desc]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'অভিযোগ টিকেট তৈরি হয়েছে', 201);
                }
                if ($action === 'resolve_complaint' || $action === 'update_complaint') {
                    $id = (int) ($body['id'] ?? $body['complaint_id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক complaint id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $status = trim((string) ($body['status'] ?? 'Resolved'));
                    if (!in_array($status, ['Open', 'In Progress', 'Resolved', 'Closed'], true)) {
                        $status = 'Resolved';
                    }
                    $note = mb_substr(trim((string) ($body['resolution_note'] ?? $body['note'] ?? '')), 0, 255);
                    $assigned = mb_substr(trim((string) ($body['assigned_to'] ?? '')), 0, 120) ?: self::actorName($auth);
                    $resolvedAtSql = in_array($status, ['Resolved', 'Closed'], true) ? ', resolved_at = NOW()' : '';
                    $pdo->prepare("UPDATE hostel_complaints SET status = ?, resolution_note = ?, assigned_to = ?{$resolvedAtSql} WHERE id = ?")
                        ->execute([$status, $note ?: 'Updated by Admin', $assigned, $id]);
                    api_ok(['id' => $id, 'status' => $status], 'অভিযোগ আপডেট হয়েছে');
                }

                // 6. Mess Menu (branch-scoped)
                if ($action === 'update_mess') {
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
                    $snacks = mb_substr(trim((string) ($body['snacks'] ?? '')), 0, 255);
                    $dinner = mb_substr(trim((string) ($body['dinner'] ?? '')), 0, 255);
                    if ($day < 0 || $day > 6) {
                        api_err('সঠিক দিন (Saturday–Friday / 0–6) নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                    }
                    if ($branchId > 0) {
                        $ex = $pdo->prepare('SELECT id FROM hostel_mess_menu WHERE day_of_week = ? AND branch_id = ? LIMIT 1');
                        $ex->execute([$day, $branchId]);
                    } else {
                        $ex = $pdo->prepare('SELECT id FROM hostel_mess_menu WHERE day_of_week = ? AND (branch_id IS NULL OR branch_id = 0) LIMIT 1');
                        $ex->execute([$day]);
                    }
                    $mid = (int) ($ex->fetchColumn() ?: 0);
                    if ($mid > 0) {
                        $pdo->prepare('UPDATE hostel_mess_menu SET breakfast = ?, lunch = ?, snacks = ?, dinner = ? WHERE id = ?')
                            ->execute([$breakfast, $lunch, $snacks, $dinner, $mid]);
                    } else {
                        $pdo->prepare('INSERT INTO hostel_mess_menu (branch_id, day_of_week, breakfast, lunch, snacks, dinner) VALUES (?, ?, ?, ?, ?, ?)')
                            ->execute([$branchId > 0 ? $branchId : null, $day, $breakfast, $lunch, $snacks, $dinner]);
                    }
                    api_ok(['day_of_week' => $day], 'মেস মেনু আপডেট হয়েছে');
                }

                // 7. Hostel Monthly Billing & Fee Collection
                if ($action === 'generate_bills') {
                    $monthYear = trim((string) ($body['month_year'] ?? date('Y-m')));
                    if (!preg_match('/^\d{4}-\d{2}$/', $monthYear)) {
                        $monthYear = date('Y-m');
                    }
                    $aSt = $pdo->prepare("SELECT * FROM hostel_allocations WHERE status = 'Active'" . ($branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : ''));
                    $aSt->execute($branchId > 0 ? [$branchId] : []);
                    $created = 0;
                    $chk = $pdo->prepare('SELECT id FROM hostel_fee_invoices WHERE allocation_id = ? AND month_year = ? LIMIT 1');
                    $ins = $pdo->prepare(
                        "INSERT INTO hostel_fee_invoices
                         (branch_id, invoice_no, allocation_id, student_id, month_year, seat_fee, mess_fee, net_amount, paid_amount, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 'Unpaid')"
                    );
                    foreach ($aSt->fetchAll(PDO::FETCH_ASSOC) as $al) {
                        $chk->execute([(int) $al['id'], $monthYear]);
                        if ($chk->fetchColumn()) {
                            continue;
                        }
                        $sf = round((float) ($al['monthly_seat_fee'] ?? 0), 2);
                        $mf = round((float) ($al['monthly_mess_fee'] ?? 0), 2);
                        $net = round($sf + $mf, 2);
                        if ($net <= 0) {
                            continue;
                        }
                        $invNo = function_exists('hostel_generate_invoice_no') ? hostel_generate_invoice_no($pdo) : ('HINV-' . date('ym') . '-' . strtoupper(bin2hex(random_bytes(3))));
                        $ins->execute([$branchId > 0 ? $branchId : null, $invNo, (int) $al['id'], (int) $al['student_id'], $monthYear, $sf, $mf, $net]);
                        $created++;
                    }
                    api_ok(['created' => $created, 'month_year' => $monthYear], "{$created}টি হোস্টেল বিল তৈরি হয়েছে");
                }
                if ($action === 'collect_fee') {
                    $invId = (int) ($body['invoice_id'] ?? $body['id'] ?? 0);
                    $payAmt = round((float) ($body['amount'] ?? 0), 2);
                    $method = mb_substr(trim((string) ($body['payment_method'] ?? 'Cash')), 0, 30);
                    if ($invId <= 0 || $payAmt <= 0) {
                        api_err('সঠিক বিল ও টাকার পরিমাণ দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->beginTransaction();
                    $brSql = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
                    $iSt = $pdo->prepare('SELECT id, net_amount, paid_amount FROM hostel_fee_invoices WHERE id = ?' . $brSql . ' LIMIT 1 FOR UPDATE');
                    $iSt->execute($branchId > 0 ? [$invId, $branchId] : [$invId]);
                    $inv = $iSt->fetch(PDO::FETCH_ASSOC);
                    if (!$inv) {
                        $pdo->rollBack();
                        api_err('হোস্টেল বিল পাওয়া যায়নি।', 404, 'NOT_FOUND');
                    }
                    $newPaid = round((float) $inv['paid_amount'] + $payAmt, 2);
                    $net = round((float) $inv['net_amount'], 2);
                    $newStatus = $newPaid >= $net ? 'Paid' : 'Partial';
                    $pdo->prepare('UPDATE hostel_fee_invoices SET paid_amount = ?, payment_method = ?, paid_at = NOW(), status = ? WHERE id = ?')
                        ->execute([min($newPaid, $net), $method, $newStatus, $invId]);
                    $pdo->commit();
                    api_ok(['id' => $invId, 'status' => $newStatus], 'হোস্টেল ফি আদায় সম্পন্ন হয়েছে');
                }

                // 8. Night Roll Call
                if ($action === 'save_rollcall') {
                    $attDate = trim((string) ($body['att_date'] ?? date('Y-m-d')));
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
                        $attDate = date('Y-m-d');
                    }
                    $records = is_array($body['records'] ?? null) ? $body['records'] : [];
                    $up = $pdo->prepare(
                        'INSERT INTO hostel_attendance (branch_id, allocation_id, student_id, building_id, att_date, status, marked_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?)
                         ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)'
                    );
                    $saved = 0;
                    foreach ($records as $rec) {
                        if (!is_array($rec)) {
                            continue;
                        }
                        $alId = (int) ($rec['allocation_id'] ?? 0);
                        $sId = (int) ($rec['student_id'] ?? 0);
                        $bId = (int) ($rec['building_id'] ?? 0);
                        $stVal = trim((string) ($rec['status'] ?? 'Present'));
                        if (!in_array($stVal, ['Present', 'On Gate Pass', 'Absent', 'Sick'], true)) {
                            $stVal = 'Present';
                        }
                        if ($alId > 0 && $sId > 0) {
                            $up->execute([$branchId > 0 ? $branchId : null, $alId, $sId, $bId, $attDate, $stVal, self::actorName($auth)]);
                            $saved++;
                        }
                    }
                    api_ok(['saved' => $saved, 'att_date' => $attDate], 'রাতের রোল কল সংরক্ষিত হয়েছে');
                }

                api_err('সঠিক action দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('[admin/hostel POST] ' . $e->getMessage());
                api_err('হোস্টেল আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        $bw = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
        $bp = $branchId > 0 ? [$branchId] : [];
        $monthParam = trim((string) ($_GET['month'] ?? date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = date('Y-m');
        }
        $attDate = trim((string) ($_GET['date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $attDate)) {
            $attDate = date('Y-m-d');
        }

        $buildings = [];
        $rooms = [];
        $availableBeds = [];
        $eligibleStudents = [];
        $allocations = [];
        $gatepasses = [];
        $visitors = [];
        $complaints = [];
        $messMenu = [];
        $invoices = [];
        $rollcallMap = [];

        try {
            $bSt = $pdo->prepare("SELECT * FROM hostel_buildings WHERE 1=1{$bw} ORDER BY id ASC");
            $bSt->execute($bp);
            $buildings = $bSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $bedsByRoom = [];
        try {
            $bdSt = $pdo->prepare(
                "SELECT hb.*, COALESCE(s.name_en, '') AS student_name, COALESCE(s.student_id, '') AS student_code,
                        COALESCE(r.room_no, '') AS room_no, COALESCE(b.name, '') AS building_name,
                        COALESCE(r.monthly_seat_fee, 0) AS room_seat_fee
                 FROM hostel_beds hb
                 LEFT JOIN hostel_rooms r ON r.id = hb.room_id
                 LEFT JOIN hostel_buildings b ON b.id = r.building_id
                 LEFT JOIN students s ON s.id = hb.current_student_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (hb.branch_id = ? OR hb.branch_id IS NULL)' : '') . '
                 ORDER BY hb.room_id ASC, hb.id ASC'
            );
            $bdSt->execute($bp);
            foreach ($bdSt->fetchAll(PDO::FETCH_ASSOC) as $bd) {
                $rid = (int) $bd['room_id'];
                $bedsByRoom[$rid][] = [
                    'id' => (int) $bd['id'],
                    'room_id' => $rid,
                    'bed_label' => (string) ($bd['bed_label'] ?? ''),
                    'status' => (string) ($bd['status'] ?? 'Available'),
                    'student_name' => (string) ($bd['student_name'] ?? ''),
                    'student_code' => (string) ($bd['student_code'] ?? ''),
                ];
                if ((string) ($bd['status'] ?? '') === 'Available') {
                    $availableBeds[] = [
                        'id' => (int) $bd['id'],
                        'room_id' => $rid,
                        'bed_label' => (string) ($bd['bed_label'] ?? ''),
                        'room_no' => (string) ($bd['room_no'] ?? ''),
                        'building_name' => (string) ($bd['building_name'] ?? ''),
                        'monthly_seat_fee' => round((float) ($bd['room_seat_fee'] ?? 0), 2),
                    ];
                }
            }
        } catch (Throwable $e) {
        }

        $totalBeds = 0;
        $occupiedBeds = 0;
        try {
            $rSt = $pdo->prepare(
                "SELECT r.*, COALESCE(b.name, '') AS building_name
                 FROM hostel_rooms r
                 LEFT JOIN hostel_buildings b ON b.id = r.building_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (r.branch_id = ? OR r.branch_id IS NULL)' : '') . '
                 ORDER BY r.building_id ASC, r.room_no ASC LIMIT 120'
            );
            $rSt->execute($bp);
            foreach ($rSt->fetchAll(PDO::FETCH_ASSOC) as $rm) {
                $rid = (int) $rm['id'];
                $rBeds = $bedsByRoom[$rid] ?? [];
                $occ = 0;
                $avail = 0;
                foreach ($rBeds as $rb) {
                    if ($rb['status'] === 'Occupied') {
                        $occ++;
                    } elseif ($rb['status'] === 'Available') {
                        $avail++;
                    }
                }
                $cap = max((int) ($rm['bed_capacity'] ?? $rm['capacity'] ?? 0), count($rBeds));
                $totalBeds += $cap;
                $occupiedBeds += $occ;
                $rm['occupied'] = $occ;
                $rm['available'] = $avail;
                $rm['capacity'] = $cap;
                $rm['beds'] = $rBeds;
                $rooms[] = $rm;
            }
        } catch (Throwable $e) {
        }

        try {
            $eSt = $pdo->prepare(
                "SELECT s.id, s.student_id, s.name_en, s.roll_no, s.photo_path, COALESCE(ac.class_name, '') AS class_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 WHERE s.status = 'Active'
                   AND NOT EXISTS (SELECT 1 FROM hostel_allocations ha WHERE ha.student_id = s.id AND ha.status = 'Active')"
                 . ($branchId > 0 ? ' AND (s.branch_id = ? OR s.branch_id IS NULL)' : '') . '
                 ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.name_en ASC LIMIT 200'
            );
            $eSt->execute($bp);
            foreach ($eSt->fetchAll(PDO::FETCH_ASSOC) as $es) {
                $eligibleStudents[] = [
                    'id' => (int) $es['id'],
                    'student_id' => (string) ($es['student_id'] ?? ''),
                    'name_en' => (string) ($es['name_en'] ?? ''),
                    'roll_no' => (string) ($es['roll_no'] ?? ''),
                    'class_name' => (string) ($es['class_name'] ?? ''),
                    'photo_url' => api_photo_url($es['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        try {
            $aSt = $pdo->prepare(
                "SELECT a.id, a.student_id, a.building_id, a.room_id, a.bed_id, a.allocated_date,
                        a.monthly_seat_fee, a.monthly_mess_fee, a.security_deposit, a.meal_plan,
                        a.emergency_contact_name, a.emergency_contact_phone, a.status,
                        COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code, s.photo_path,
                        COALESCE(b.name, '') AS building_name, COALESCE(r.room_no, '') AS room_no,
                        COALESCE(hb.bed_label, CONCAT('#', a.bed_id)) AS seat_no
                 FROM hostel_allocations a
                 LEFT JOIN students s ON s.id = a.student_id
                 LEFT JOIN hostel_buildings b ON b.id = a.building_id
                 LEFT JOIN hostel_rooms r ON r.id = a.room_id
                 LEFT JOIN hostel_beds hb ON hb.id = a.bed_id
                 WHERE a.status = 'Active'" . ($branchId > 0 ? ' AND (a.branch_id = ? OR a.branch_id IS NULL)' : '') . '
                 ORDER BY a.id DESC LIMIT 120'
            );
            $aSt->execute($bp);
            foreach ($aSt->fetchAll(PDO::FETCH_ASSOC) as $al) {
                $al['student_photo_url'] = api_photo_url($al['photo_path'] ?? null);
                $allocations[] = $al;
            }
        } catch (Throwable $e) {
        }
        try {
            $gSt = $pdo->prepare(
                "SELECT g.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code, s.photo_path
                 FROM hostel_gate_passes g
                 LEFT JOIN students s ON s.id = g.student_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (g.branch_id = ? OR g.branch_id IS NULL)' : '') . "
                 ORDER BY CASE WHEN g.status = 'Pending' THEN 0 WHEN g.status = 'Approved' THEN 1 WHEN g.status = 'Checked Out' THEN 2 ELSE 3 END, g.id DESC LIMIT 60"
            );
            $gSt->execute($bp);
            foreach ($gSt->fetchAll(PDO::FETCH_ASSOC) as $gr) {
                $gr['out_date'] = (string) ($gr['out_datetime'] ?? $gr['out_date'] ?? '');
                $gr['in_date'] = (string) ($gr['expected_return'] ?? $gr['in_date'] ?? '');
                $gr['student_photo_url'] = api_photo_url($gr['photo_path'] ?? null);
                $gatepasses[] = $gr;
            }
        } catch (Throwable $e) {
        }
        try {
            $vSt = $pdo->prepare(
                "SELECT v.*, COALESCE(s.name_en, 'Student') AS student_name
                 FROM hostel_visitors v
                 LEFT JOIN students s ON s.id = v.student_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (v.branch_id = ? OR v.branch_id IS NULL)' : '') . '
                 ORDER BY v.id DESC LIMIT 50'
            );
            $vSt->execute($bp);
            $visitors = $vSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $cSt = $pdo->prepare(
                "SELECT c.*, COALESCE(s.name_en, 'Student') AS student_name, s.photo_path,
                        COALESCE(r.room_no, '') AS room_no, COALESCE(b.name, '') AS building_name
                 FROM hostel_complaints c
                 LEFT JOIN students s ON s.id = c.student_id
                 LEFT JOIN hostel_rooms r ON r.id = c.room_id
                 LEFT JOIN hostel_buildings b ON b.id = r.building_id
                 WHERE 1=1" . ($branchId > 0 ? ' AND (c.branch_id = ? OR c.branch_id IS NULL)' : '') . "
                 ORDER BY CASE WHEN c.status IN ('Open','In Progress') THEN 0 ELSE 1 END, c.id DESC LIMIT 60"
            );
            $cSt->execute($bp);
            foreach ($cSt->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $cr['student_photo_url'] = api_photo_url($cr['photo_path'] ?? null);
                $complaints[] = $cr;
            }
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
        try {
            $iSt = $pdo->prepare(
                "SELECT hi.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code, s.photo_path
                 FROM hostel_fee_invoices hi
                 LEFT JOIN students s ON s.id = hi.student_id
                 WHERE hi.month_year = ?" . ($branchId > 0 ? ' AND (hi.branch_id = ? OR hi.branch_id IS NULL)' : '') . '
                 ORDER BY CASE WHEN hi.status <> \'Paid\' THEN 0 ELSE 1 END, hi.id DESC LIMIT 120'
            );
            $iSt->execute($branchId > 0 ? [$monthParam, $branchId] : [$monthParam]);
            foreach ($iSt->fetchAll(PDO::FETCH_ASSOC) as $ir) {
                $ir['student_photo_url'] = api_photo_url($ir['photo_path'] ?? null);
                $invoices[] = $ir;
            }
        } catch (Throwable $e) {
        }
        try {
            $rcSt = $pdo->prepare('SELECT allocation_id, status FROM hostel_attendance WHERE att_date = ?');
            $rcSt->execute([$attDate]);
            foreach ($rcSt->fetchAll(PDO::FETCH_ASSOC) as $rc) {
                $rollcallMap[(int) $rc['allocation_id']] = (string) $rc['status'];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'kpis' => [
                'buildings' => count($buildings),
                'rooms' => count($rooms),
                'total_beds' => $totalBeds,
                'occupied_beds' => $occupiedBeds,
                'available_beds' => count($availableBeds),
                'active_boarders' => count($allocations),
                'pending_gatepasses' => count(array_filter($gatepasses, static fn (array $g): bool => ($g['status'] ?? '') === 'Pending')),
            ],
            'month' => $monthParam,
            'att_date' => $attDate,
            'buildings' => $buildings,
            'rooms' => $rooms,
            'available_beds' => $availableBeds,
            'eligible_students' => $eligibleStudents,
            'allocations' => $allocations,
            'gatepasses' => $gatepasses,
            'visitors' => $visitors,
            'complaints' => $complaints,
            'mess_menu' => $messMenu,
            'invoices' => $invoices,
            'rollcall_map' => $rollcallMap ?: new stdClass(),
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

                // 1. Vehicles CRUD
                if ($action === 'save_vehicle') {
                    $id = (int) ($body['id'] ?? 0);
                    $busNo = mb_substr(trim((string) ($body['bus_no'] ?? '')), 0, 30) ?: null;
                    $vName = mb_substr(trim((string) ($body['vehicle_name'] ?? '')), 0, 120);
                    $vNo = mb_substr(trim((string) ($body['vehicle_no'] ?? '')), 0, 60);
                    $vType = trim((string) ($body['vehicle_type'] ?? 'Bus'));
                    if (!in_array($vType, ['Bus', 'Microbus', 'Car', 'Van', 'Other'], true)) {
                        $vType = 'Bus';
                    }
                    $capacity = max(1, min(120, (int) ($body['capacity'] ?? 30)));
                    $driverId = (int) ($body['driver_id'] ?? 0) ?: null;
                    $helperId = (int) ($body['helper_id'] ?? 0) ?: null;
                    $gpsId = mb_substr(trim((string) ($body['gps_device_identifier'] ?? '')), 0, 100) ?: null;
                    $status = in_array((string) ($body['status'] ?? 'Active'), ['Active', 'Maintenance', 'Inactive'], true) ? (string) $body['status'] : 'Active';
                    $remarks = mb_substr(trim((string) ($body['remarks'] ?? '')), 0, 255) ?: null;
                    if ($vNo === '') {
                        api_err('গাড়ির নম্বর (Plate No) আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if ($id > 0) {
                        $pdo->prepare(
                            'UPDATE transport_vehicles
                             SET bus_no = ?, vehicle_name = ?, vehicle_no = ?, vehicle_type = ?, capacity = ?, driver_id = ?, helper_id = ?, gps_device_identifier = ?, status = ?, remarks = ?
                             WHERE id = ?'
                        )->execute([$busNo, $vName ?: $vNo, $vNo, $vType, $capacity, $driverId, $helperId, $gpsId, $status, $remarks, $id]);
                        api_ok(['id' => $id], 'যানবাহনের তথ্য আপডেট হয়েছে');
                    }
                    $pdo->prepare(
                        'INSERT INTO transport_vehicles (bus_no, vehicle_name, vehicle_no, vehicle_type, capacity, driver_id, helper_id, gps_device_identifier, status, remarks)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$busNo, $vName ?: $vNo, $vNo, $vType, $capacity, $driverId, $helperId, $gpsId, $status, $remarks]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'নতুন যানবাহন যুক্ত হয়েছে', 201);
                }
                if ($action === 'delete_vehicle') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক vehicle id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $inUse = $pdo->prepare('SELECT COUNT(*) FROM transport_routes WHERE vehicle_id = ?');
                    $inUse->execute([$id]);
                    if ((int) $inUse->fetchColumn() > 0) {
                        api_err('এই যানবাহনটি একটি রুটে অ্যাসাইন করা আছে। আগে রুট থেকে সরান।', 422, 'VEHICLE_IN_USE');
                    }
                    $pdo->prepare('DELETE FROM transport_vehicles WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id], 'যানবাহন মুছে ফেলা হয়েছে');
                }

                // 2. Routes CRUD
                if (in_array($action, ['create_route', 'save_route', 'update_route'], true)) {
                    $id = (int) ($body['id'] ?? 0);
                    $routeNo = mb_substr(trim((string) ($body['route_no'] ?? '')), 0, 30) ?: null;
                    $rName = mb_substr(trim((string) ($body['route_name'] ?? '')), 0, 150);
                    $cat = in_array((string) ($body['route_category'] ?? 'Student'), ['Student', 'Staff', 'Mixed'], true) ? (string) $body['route_category'] : 'Student';
                    $vehicleId = (int) ($body['vehicle_id'] ?? 0) ?: null;
                    $vehicleNo = mb_substr(trim((string) ($body['vehicle_no'] ?? '')), 0, 50);
                    $fare = max(0.0, round((float) ($body['monthly_fee'] ?? $body['monthly_fare'] ?? $body['fare'] ?? 0), 2));
                    $status = in_array((string) ($body['status'] ?? 'Active'), ['Active', 'Inactive'], true) ? (string) $body['status'] : 'Active';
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
                                $pdo->prepare("INSERT INTO transport_vehicles (vehicle_no, vehicle_name, status) VALUES (?, ?, 'Active')")
                                    ->execute([$vehicleNo, $vehicleNo]);
                                $vehicleId = (int) $pdo->lastInsertId();
                            }
                        } catch (Throwable $eVeh) {
                        }
                    }
                    if ($id > 0) {
                        try {
                            $pdo->prepare('UPDATE transport_routes SET route_no = ?, route_name = ?, route_category = ?, vehicle_id = ?, monthly_fee = ?, status = ? WHERE id = ?')
                                ->execute([$routeNo, $rName, $cat, $vehicleId, $fare, $status, $id]);
                        } catch (Throwable $eUp) {
                            $pdo->prepare('UPDATE transport_routes SET route_name = ?, vehicle_id = ?, monthly_fee = ?, status = ? WHERE id = ?')
                                ->execute([$rName, $vehicleId, $fare, $status, $id]);
                        }
                        api_ok(['id' => $id], 'রুট আপডেট হয়েছে');
                    }
                    try {
                        $pdo->prepare('INSERT INTO transport_routes (route_no, route_name, route_category, vehicle_id, monthly_fee, status) VALUES (?, ?, ?, ?, ?, ?)')
                            ->execute([$routeNo, $rName, $cat, $vehicleId, $fare, $status]);
                    } catch (Throwable $eF) {
                        $pdo->prepare("INSERT INTO transport_routes (route_name, vehicle_id, monthly_fee, status) VALUES (?, ?, ?, 'Active')")
                            ->execute([$rName, $vehicleId, $fare]);
                    }
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'route_name' => $rName, 'vehicle_id' => $vehicleId], 'নতুন রুট যুক্ত হয়েছে', 201);
                }
                if ($action === 'toggle_route_status') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক route id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $cur = (string) ($pdo->query("SELECT status FROM transport_routes WHERE id = {$id} LIMIT 1")->fetchColumn() ?: 'Active');
                    $next = $cur === 'Active' ? 'Inactive' : 'Active';
                    $pdo->prepare('UPDATE transport_routes SET status = ? WHERE id = ?')->execute([$next, $id]);
                    api_ok(['id' => $id, 'status' => $next], 'রুটের স্ট্যাটাস পরিবর্তিত হয়েছে');
                }
                if ($action === 'delete_route') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক route id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $aCnt = $pdo->prepare("SELECT COUNT(*) FROM transport_student_assign WHERE route_id = ? AND status = 'Active'");
                    $aCnt->execute([$id]);
                    if ((int) $aCnt->fetchColumn() > 0) {
                        api_err('এই রুটে সক্রিয় শিক্ষার্থী অ্যাসাইন আছে। আগে শিক্ষার্থীদের সরান।', 422, 'ROUTE_IN_USE');
                    }
                    $pdo->prepare('DELETE FROM transport_stops WHERE route_id = ?')->execute([$id]);
                    $pdo->prepare('DELETE FROM transport_routes WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id], 'রুট মুছে ফেলা হয়েছে');
                }

                // 3. Stops CRUD
                if ($action === 'save_stop') {
                    $id = (int) ($body['id'] ?? 0);
                    $routeId = (int) ($body['route_id'] ?? 0);
                    $stopName = mb_substr(trim((string) ($body['stop_name'] ?? '')), 0, 120);
                    $order = max(1, (int) ($body['stop_order'] ?? 1));
                    $pickup = trim((string) ($body['pickup_time'] ?? '')) ?: null;
                    $drop = trim((string) ($body['drop_time'] ?? '')) ?: null;
                    if ($routeId <= 0 || $stopName === '') {
                        api_err('রুট ও স্টপেজের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if ($id > 0) {
                        $pdo->prepare('UPDATE transport_stops SET route_id = ?, stop_name = ?, stop_order = ?, pickup_time = ?, drop_time = ? WHERE id = ?')
                            ->execute([$routeId, $stopName, $order, $pickup, $drop, $id]);
                        api_ok(['id' => $id], 'স্টপেজ আপডেট হয়েছে');
                    }
                    $pdo->prepare('INSERT INTO transport_stops (route_id, stop_name, stop_order, pickup_time, drop_time) VALUES (?, ?, ?, ?, ?)')
                        ->execute([$routeId, $stopName, $order, $pickup, $drop]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'নতুন স্টপেজ যুক্ত হয়েছে', 201);
                }
                if ($action === 'delete_stop') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক stop id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare('DELETE FROM transport_stops WHERE id = ?')->execute([$id]);
                    api_ok(['id' => $id], 'স্টপেজ মুছে ফেলা হয়েছে');
                }

                // 4. Student Assignments (Assign / Update / Unassign)
                if ($action === 'assign_student' || $action === 'update_student_assign') {
                    $id = (int) ($body['id'] ?? 0);
                    $routeId = (int) ($body['route_id'] ?? 0);
                    $stopId = (int) ($body['stop_id'] ?? 0) ?: null;
                    $feeOverride = isset($body['fee_override']) && $body['fee_override'] !== '' ? max(0.0, round((float) $body['fee_override'], 2)) : null;
                    $remarks = mb_substr(trim((string) ($body['remarks'] ?? '')), 0, 200) ?: null;
                    if ($id > 0) {
                        if ($routeId <= 0) {
                            api_err('রুট নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                        }
                        try {
                            $pdo->prepare('UPDATE transport_student_assign SET route_id = ?, stop_id = ?, fee_override = ?, remarks = ? WHERE id = ?')
                                ->execute([$routeId, $stopId, $feeOverride, $remarks, $id]);
                        } catch (Throwable $eU) {
                            $pdo->prepare('UPDATE transport_student_assign SET route_id = ?, stop_id = ? WHERE id = ?')
                                ->execute([$routeId, $stopId ?: 0, $id]);
                        }
                        api_ok(['id' => $id], 'শিক্ষার্থীর বাস অ্যাসাইনমেন্ট আপডেট হয়েছে');
                    }
                    $stuRaw = trim((string) ($body['student_id'] ?? ''));
                    $sSt = $pdo->prepare('SELECT id FROM students WHERE (id = ? OR student_id = ?)' . ($branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '') . ' LIMIT 1');
                    $sSt->execute($branchId > 0 ? [ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw, $branchId] : [ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
                    $studentId = (int) ($sSt->fetchColumn() ?: 0);
                    if ($studentId <= 0 || $routeId <= 0) {
                        api_err('সঠিক শিক্ষার্থী ও রুট আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $dup = $pdo->prepare("SELECT id FROM transport_student_assign WHERE student_id = ? AND status = 'Active' LIMIT 1");
                    $dup->execute([$studentId]);
                    if ($dup->fetchColumn()) {
                        api_err('এই শিক্ষার্থী ইতিমধ্যে একটি সক্রিয় বাস রুটে যুক্ত আছে।', 409, 'ALREADY_ASSIGNED');
                    }
                    $token = bin2hex(random_bytes(16));
                    try {
                        $pdo->prepare(
                            "INSERT INTO transport_student_assign (student_id, route_id, stop_id, fee_override, remarks, tracking_token, assigned_date, status)
                             VALUES (?, ?, ?, ?, ?, ?, CURDATE(), 'Active')"
                        )->execute([$studentId, $routeId, $stopId ?: 0, $feeOverride, $remarks, $token]);
                    } catch (Throwable $eI) {
                        $pdo->prepare(
                            "INSERT INTO transport_student_assign (student_id, route_id, stop_id, tracking_token, assigned_date, status)
                             VALUES (?, ?, ?, ?, CURDATE(), 'Active')"
                        )->execute([$studentId, $routeId, $stopId ?: 0, $token]);
                    }
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'শিক্ষার্থী রুটে যুক্ত হয়েছে', 201);
                }
                if ($action === 'unassign_student') {
                    $id = (int) ($body['id'] ?? 0);
                    if ($id <= 0) {
                        api_err('সঠিক assignment id দিন।', 422, 'VALIDATION_ERROR');
                    }
                    if ($branchId > 0) {
                        $chk = $pdo->prepare('SELECT ta.id FROM transport_student_assign ta INNER JOIN students s ON s.id = ta.student_id WHERE ta.id = ? AND (s.branch_id = ? OR s.branch_id IS NULL) LIMIT 1');
                        $chk->execute([$id, $branchId]);
                        if (!$chk->fetchColumn()) {
                            api_err('এই অ্যাসাইনমেন্ট পরিবর্তনের অনুমতি নেই।', 403, 'FORBIDDEN');
                        }
                    }
                    $pdo->prepare("UPDATE transport_student_assign SET status = 'Inactive' WHERE id = ?")->execute([$id]);
                    api_ok(['id' => $id], 'শিক্ষার্থীকে রুট থেকে সরানো হয়েছে');
                }

                api_err('সঠিক action দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                error_log('[admin/transport POST] ' . $e->getMessage());
                api_err('পরিবহন তথ্য সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
        }

        $routes = [];
        $vehicles = [];
        $stops = [];
        $drivers = [];
        $eligibleStudents = [];
        $gps = ['provider_name' => 'traccar', 'connection_status' => 'Not Tested', 'configured' => false, 'last_tested_at' => null];
        $assignments = [];

        try {
            $stops = $pdo->query('SELECT * FROM transport_stops ORDER BY route_id ASC, stop_order ASC, id ASC')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        $stopCntByRoute = [];
        foreach ($stops as $stRow) {
            $rid = (int) ($stRow['route_id'] ?? 0);
            $stopCntByRoute[$rid] = ($stopCntByRoute[$rid] ?? 0) + 1;
        }
        $stuCntByRoute = [];
        try {
            foreach ($pdo->query("SELECT route_id, COUNT(*) AS c FROM transport_student_assign WHERE status = 'Active' GROUP BY route_id")->fetchAll(PDO::FETCH_ASSOC) as $rc) {
                $stuCntByRoute[(int) $rc['route_id']] = (int) $rc['c'];
            }
        } catch (Throwable $e) {
        }

        $liveByVehicle = [];
        try {
            foreach ($pdo->query('SELECT vehicle_id, connection_status, speed_kmh, lat, lng, updated_at FROM transport_vehicle_live')->fetchAll(PDO::FETCH_ASSOC) as $lv) {
                $liveByVehicle[(int) $lv['vehicle_id']] = $lv;
            }
        } catch (Throwable $e) {
        }

        try {
            $rRows = $pdo->query(
                "SELECT r.*, COALESCE(v.vehicle_no, '') AS vehicle_no, COALESCE(v.bus_no, '') AS bus_no,
                        COALESCE(e.name, '') AS driver_name, COALESCE(e.mobile, '') AS driver_phone, e.photo_path AS driver_photo_path
                 FROM transport_routes r
                 LEFT JOIN transport_vehicles v ON v.id = r.vehicle_id
                 LEFT JOIN employees e ON e.id = v.driver_id
                 ORDER BY r.id ASC LIMIT 100"
            )->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rRows as $rr) {
                $rid = (int) $rr['id'];
                $vid = (int) ($rr['vehicle_id'] ?? 0);
                $lv = $liveByVehicle[$vid] ?? null;
                $rr['fare'] = round((float) ($rr['monthly_fee'] ?? $rr['fare'] ?? 0), 2);
                $rr['stop_count'] = $stopCntByRoute[$rid] ?? 0;
                $rr['student_count'] = $stuCntByRoute[$rid] ?? 0;
                $rr['driver_photo_url'] = api_photo_url($rr['driver_photo_path'] ?? null);
                $rr['gps_online'] = $lv && strtolower((string) ($lv['connection_status'] ?? '')) === 'online';
                $rr['gps_status'] = $rr['gps_online'] ? 'Online' : 'Offline';
                $routes[] = $rr;
            }
        } catch (Throwable $e) {
        }
        try {
            foreach ($pdo->query(
                "SELECT v.*, COALESCE(e.name, '') AS driver_name, COALESCE(e.mobile, '') AS driver_phone, e.photo_path AS driver_photo_path,
                        COALESCE(h.name, '') AS helper_name
                 FROM transport_vehicles v
                 LEFT JOIN employees e ON e.id = v.driver_id
                 LEFT JOIN employees h ON h.id = v.helper_id
                 ORDER BY v.id ASC LIMIT 100"
            )->fetchAll(PDO::FETCH_ASSOC) as $vr) {
                $vid = (int) $vr['id'];
                $lv = $liveByVehicle[$vid] ?? null;
                $vr['driver_photo_url'] = api_photo_url($vr['driver_photo_path'] ?? null);
                $vr['gps_online'] = $lv && strtolower((string) ($lv['connection_status'] ?? '')) === 'online';
                $vr['gps_status'] = $vr['gps_online'] ? 'Online' : 'Offline';
                $vr['speed_kmh'] = $lv ? (float) ($lv['speed_kmh'] ?? 0) : null;
                $vehicles[] = $vr;
            }
        } catch (Throwable $e) {
        }
        try {
            $drivers = $pdo->query("SELECT id, employee_id, name, mobile, type FROM employees WHERE status = 'Active' ORDER BY name ASC LIMIT 120")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $eSt = $pdo->prepare(
                "SELECT s.id, s.student_id, s.name_en, s.roll_no, s.photo_path, COALESCE(ac.class_name, '') AS class_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 WHERE s.status = 'Active'" . ($branchId > 0 ? ' AND (s.branch_id = ? OR s.branch_id IS NULL)' : '') . '
                 ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.name_en ASC LIMIT 200'
            );
            $eSt->execute($branchId > 0 ? [$branchId] : []);
            foreach ($eSt->fetchAll(PDO::FETCH_ASSOC) as $es) {
                $eligibleStudents[] = [
                    'id' => (int) $es['id'],
                    'student_id' => (string) ($es['student_id'] ?? ''),
                    'name_en' => (string) ($es['name_en'] ?? ''),
                    'roll_no' => (string) ($es['roll_no'] ?? ''),
                    'class_name' => (string) ($es['class_name'] ?? ''),
                    'photo_url' => api_photo_url($es['photo_path'] ?? null),
                ];
            }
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
                "SELECT ta.*, COALESCE(s.name_en, 'Student') AS student_name, COALESCE(s.student_id, '') AS student_code,
                        s.roll_no, s.photo_path, COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(r.route_name, '') AS route_name, COALESCE(r.monthly_fee, 0) AS route_monthly_fee,
                        COALESCE(st.stop_name, '') AS stop_name
                 FROM transport_student_assign ta
                 LEFT JOIN students s ON s.id = ta.student_id
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN transport_routes r ON r.id = ta.route_id
                 LEFT JOIN transport_stops st ON st.id = ta.stop_id
                 WHERE " . implode(' AND ', $aw) . '
                 ORDER BY ta.id DESC LIMIT 150'
            );
            $aSt->execute($ap);
            foreach ($aSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                $ar['student_photo_url'] = api_photo_url($ar['photo_path'] ?? null);
                $ar['track_url'] = !empty($ar['tracking_token']) ? api_abs_url('track.php?token=' . urlencode((string) $ar['tracking_token'])) : null;
                $assignments[] = $ar;
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'routes' => $routes,
            'vehicles' => $vehicles,
            'stops' => $stops,
            'drivers' => $drivers,
            'eligible_students' => $eligibleStudents,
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
                    $sSt = $pdo->prepare('SELECT id FROM students WHERE (id = ? OR student_id = ?)' . ($branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '') . ' LIMIT 1');
                    $sSt->execute($branchId > 0 ? [ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw, $branchId] : [ctype_digit($stuRaw) ? (int) $stuRaw : 0, $stuRaw]);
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
