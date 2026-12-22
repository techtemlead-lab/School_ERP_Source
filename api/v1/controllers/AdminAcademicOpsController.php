<?php
declare(strict_types=1);

class AdminAcademicOpsController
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

    private static function currentSessionId(PDO $pdo): int
    {
        try {
            $id = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
            if ($id > 0) {
                return $id;
            }
            return (int) ($pdo->query('SELECT id FROM academic_sessions ORDER BY id DESC LIMIT 1')->fetchColumn() ?: 0);
        } catch (Throwable $e) {
            return 0;
        }
    }

    public static function studentsSave(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $body = api_read_json_body();

        $id = (int) ($body['id'] ?? 0);
        $nameEn = mb_substr(trim((string) ($body['name_en'] ?? '')), 0, 150);
        $nameBn = mb_substr(trim((string) ($body['name_bn'] ?? '')), 0, 150);
        $studentCode = mb_substr(trim((string) ($body['student_id'] ?? '')), 0, 50);
        $rollNo = mb_substr(trim((string) ($body['roll_no'] ?? '')), 0, 30);
        $sessionId = (int) ($body['session_id'] ?? 0) ?: self::currentSessionId($pdo);
        $classId = (int) ($body['class_id'] ?? 0);
        $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
        $shiftId = (int) ($body['shift_id'] ?? 0) ?: null;
        $groupId = (int) ($body['group_id'] ?? 0) ?: null;
        $gender = trim((string) ($body['gender'] ?? 'Male'));
        $religion = mb_substr(trim((string) ($body['religion'] ?? 'Islam')), 0, 40);
        $bloodGroup = mb_substr(trim((string) ($body['blood_group'] ?? '')), 0, 10);
        $dob = trim((string) ($body['dob'] ?? $body['date_of_birth'] ?? ''));
        $dobVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dob) ? $dob : null;
        $fatherName = mb_substr(trim((string) ($body['father_name'] ?? '')), 0, 150);
        $motherName = mb_substr(trim((string) ($body['mother_name'] ?? '')), 0, 150);
        $guardianName = mb_substr(trim((string) ($body['guardian_name'] ?? $fatherName)), 0, 150);
        $guardianPhone = mb_substr(trim((string) ($body['guardian_phone'] ?? '')), 0, 30);
        $mobile = mb_substr(trim((string) ($body['mobile'] ?? $guardianPhone)), 0, 30);
        $email = mb_substr(trim((string) ($body['email'] ?? '')), 0, 150);
        $presentAddress = mb_substr(trim((string) ($body['present_address'] ?? '')), 0, 255);
        $permanentAddress = mb_substr(trim((string) ($body['permanent_address'] ?? '')), 0, 255);
        $status = trim((string) ($body['status'] ?? 'Active'));
        if (!in_array($status, ['Active', 'Inactive', 'Pending', 'Transfer'], true)) {
            $status = 'Active';
        }
        $isCurrent = $status === 'Transfer' ? 0 : 1;

        if ($nameEn === '' || $classId <= 0) {
            api_err('শিক্ষার্থীর নাম (name_en) ও শ্রেণি (class_id) আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            api_err('সঠিক ইমেইল ঠিকানা দিন।', 422, 'INVALID_EMAIL');
        }

        try {
            if ($id > 0) {
                $cw = ['id = ?'];
                $cp = [$id];
                if ($branchId > 0) {
                    $cw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $cp[] = $branchId;
                }
                $chk = $pdo->prepare('SELECT id, student_id FROM students WHERE ' . implode(' AND ', $cw) . ' LIMIT 1');
                $chk->execute($cp);
                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$existing) {
                    api_err('শিক্ষার্থী খুঁজে পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $finalCode = $studentCode !== '' ? $studentCode : (string) $existing['student_id'];
                $pdo->prepare(
                    "UPDATE students
                     SET student_id = ?, roll_no = ?, session_id = ?, class_id = ?, section_id = ?, shift_id = ?, group_id = ?,
                         name_en = ?, name_bn = ?, gender = ?, religion = ?, blood_group = ?, dob = ?,
                         father_name = ?, mother_name = ?, guardian_name = ?, guardian_phone = ?, mobile = ?, email = ?,
                         present_address = ?, permanent_address = ?, status = ?, is_current = ?
                     WHERE id = ?"
                )->execute([
                    $finalCode, $rollNo, $sessionId ?: null, $classId, $sectionId, $shiftId, $groupId,
                    $nameEn, $nameBn, $gender, $religion, $bloodGroup, $dobVal,
                    $fatherName, $motherName, $guardianName, $guardianPhone, $mobile, $email,
                    $presentAddress, $permanentAddress, $status, $isCurrent, $id,
                ]);
                api_ok(['id' => $id, 'student_id' => $finalCode, 'name_en' => $nameEn, 'status' => $status], 'শিক্ষার্থীর তথ্য আপডেট হয়েছে');
            }

            if ($studentCode === '') {
                $studentCode = 'STD' . date('y') . strtoupper(bin2hex(random_bytes(3)));
            }
            $rawPass = trim((string) ($body['password'] ?? ''));
            if ($rawPass === '') {
                $rawPass = '123456';
            }
            $hashed = password_hash($rawPass, PASSWORD_DEFAULT);

            $ins = $pdo->prepare(
                "INSERT INTO students
                 (branch_id, student_id, roll_no, session_id, class_id, section_id, shift_id, group_id,
                  name_en, name_bn, gender, religion, blood_group, dob,
                  father_name, mother_name, guardian_name, guardian_phone, mobile, email,
                  present_address, permanent_address, password, status, is_current)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                $branchId > 0 ? $branchId : null,
                $studentCode, $rollNo, $sessionId ?: null, $classId, $sectionId, $shiftId, $groupId,
                $nameEn, $nameBn, $gender, $religion, $bloodGroup, $dobVal,
                $fatherName, $motherName, $guardianName, $guardianPhone, $mobile, $email,
                $presentAddress, $permanentAddress, $hashed, $status, $isCurrent,
            ]);
            $newId = (int) $pdo->lastInsertId();
            api_ok(['id' => $newId, 'student_id' => $studentCode, 'name_en' => $nameEn, 'status' => $status], 'নতুন শিক্ষার্থী সফলভাবে যুক্ত হয়েছে', 201);
        } catch (Throwable $e) {
            error_log('[admin/students POST] ' . $e->getMessage());
            api_err('শিক্ষার্থীর তথ্য সংরক্ষণ করা যায়নি।', 400, 'SAVE_FAILED');
        }
    }

    public static function admissions(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $applicantId = (int) ($body['id'] ?? $body['student_id'] ?? $body['applicant_id'] ?? 0);
            $action = strtolower(trim((string) ($body['action'] ?? $body['decision'] ?? '')));
            if ($applicantId <= 0 || !in_array($action, ['approve', 'approved', 'selected', 'reject', 'rejected', 'waitlist', 'waitlisted'], true)) {
                api_err('সঠিক applicant id ও action (approve/reject/waitlist) দিন।', 422, 'VALIDATION_ERROR');
            }
            try {
                $w = ['id = ?'];
                $p = [$applicantId];
                if ($branchId > 0) {
                    $w[] = '(branch_id = ? OR branch_id IS NULL)';
                    $p[] = $branchId;
                }
                $chk = $pdo->prepare('SELECT id, status, name_en FROM students WHERE ' . implode(' AND ', $w) . ' LIMIT 1');
                $chk->execute($p);
                $row = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$row) {
                    api_err('আবেদনকারী শিক্ষার্থী পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $rollNo = isset($body['roll_no']) ? trim((string) $body['roll_no']) : null;
                $sectionId = isset($body['section_id']) ? ((int) $body['section_id'] ?: null) : null;

                if (in_array($action, ['approve', 'approved', 'selected'], true)) {
                    $sets = ["status = 'Active'", "admission_result = 'Selected'", 'is_current = 1'];
                    $params = [];
                    if ($rollNo !== null && $rollNo !== '') {
                        $sets[] = 'roll_no = ?';
                        $params[] = $rollNo;
                    }
                    if ($sectionId !== null) {
                        $sets[] = 'section_id = ?';
                        $params[] = $sectionId;
                    }
                    $params[] = $applicantId;
                    $pdo->prepare('UPDATE students SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($params);
                    api_ok(['id' => $applicantId, 'status' => 'Active', 'admission_result' => 'Selected'], 'আবেদন অনুমোদন করে শিক্ষার্থী সক্রিয় করা হয়েছে');
                }
                if (in_array($action, ['waitlist', 'waitlisted'], true)) {
                    $pdo->prepare("UPDATE students SET admission_result = 'Waitlisted' WHERE id = ?")->execute([$applicantId]);
                    api_ok(['id' => $applicantId, 'status' => 'Pending', 'admission_result' => 'Waitlisted'], 'আবেদনকারীকে অপেক্ষমাণ তালিকায় রাখা হয়েছে');
                }
                $pdo->prepare("UPDATE students SET status = 'Inactive', admission_result = 'Rejected' WHERE id = ?")->execute([$applicantId]);
                api_ok(['id' => $applicantId, 'status' => 'Inactive', 'admission_result' => 'Rejected'], 'আবেদন প্রত্যাখ্যান করা হয়েছে');
            } catch (Throwable $e) {
                error_log('[admin/admissions POST] ' . $e->getMessage());
                api_err('আবেদন আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        $q = trim((string) ($_GET['q'] ?? ''));
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sessionId = (int) ($_GET['session_id'] ?? 0);
        $items = [];
        $summary = ['total_pending' => 0, 'selected' => 0, 'waitlisted' => 0, 'rejected' => 0];
        try {
            $w = ["s.status = 'Pending'"];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $p[] = $branchId;
            }
            if ($sessionId > 0) {
                $w[] = 's.session_id = ?';
                $p[] = $sessionId;
            }
            if ($classId > 0) {
                $w[] = 's.class_id = ?';
                $p[] = $classId;
            }
            if ($q !== '') {
                $like = '%' . $q . '%';
                $w[] = '(s.name_en LIKE ? OR s.name_bn LIKE ? OR s.student_id LIKE ? OR s.guardian_phone LIKE ? OR s.mobile LIKE ?)';
                array_push($p, $like, $like, $like, $like, $like);
            }
            $st = $pdo->prepare(
                "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.class_id, s.section_id, s.session_id,
                        s.gender, s.mobile, s.guardian_name, s.guardian_phone, s.status, s.photo_path,
                        COALESCE(s.test_marks, NULL) AS test_marks,
                        COALESCE(s.admission_result, '') AS admission_result,
                        COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(asec.section_name, '') AS section_name,
                        COALESCE(ses.session_name, '') AS session_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 LEFT JOIN academic_sessions ses ON ses.id = s.session_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY s.id DESC LIMIT 150"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $res = (string) ($r['admission_result'] ?? '');
                $summary['total_pending']++;
                if ($res === 'Selected') {
                    $summary['selected']++;
                } elseif ($res === 'Waitlisted') {
                    $summary['waitlisted']++;
                } elseif ($res === 'Rejected') {
                    $summary['rejected']++;
                }
                $items[] = [
                    'id' => (int) $r['id'],
                    'student_id' => (string) ($r['student_id'] ?? ''),
                    'roll_no' => (string) ($r['roll_no'] ?? ''),
                    'name_en' => (string) ($r['name_en'] ?? ''),
                    'name_bn' => (string) ($r['name_bn'] ?? ''),
                    'class_id' => (int) ($r['class_id'] ?? 0),
                    'class_name' => (string) $r['class_name'],
                    'section_name' => (string) $r['section_name'],
                    'session_name' => (string) $r['session_name'],
                    'gender' => (string) ($r['gender'] ?? ''),
                    'mobile' => (string) ($r['mobile'] ?? ''),
                    'guardian_name' => (string) ($r['guardian_name'] ?? ''),
                    'guardian_phone' => (string) ($r['guardian_phone'] ?? ''),
                    'test_marks' => $r['test_marks'] !== null ? (float) $r['test_marks'] : null,
                    'admission_result' => $res !== '' ? $res : 'Pending',
                    'status' => (string) ($r['status'] ?? 'Pending'),
                    'photo_url' => api_abs_url($r['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
            // Fallback without optional test_marks/admission_result columns
            try {
                $st = $pdo->prepare(
                    "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.class_id,
                            s.mobile, s.guardian_name, s.guardian_phone, s.status, s.photo_path,
                            COALESCE(ac.class_name, '') AS class_name
                     FROM students s
                     LEFT JOIN academic_classes ac ON ac.id = s.class_id
                     WHERE s.status = 'Pending'" . ($branchId > 0 ? ' AND (s.branch_id = ? OR s.branch_id IS NULL)' : '') . '
                     ORDER BY s.id DESC LIMIT 150'
                );
                $st->execute($branchId > 0 ? [$branchId] : []);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $summary['total_pending']++;
                    $items[] = [
                        'id' => (int) $r['id'],
                        'student_id' => (string) ($r['student_id'] ?? ''),
                        'roll_no' => (string) ($r['roll_no'] ?? ''),
                        'name_en' => (string) ($r['name_en'] ?? ''),
                        'name_bn' => (string) ($r['name_bn'] ?? ''),
                        'class_id' => (int) ($r['class_id'] ?? 0),
                        'class_name' => (string) $r['class_name'],
                        'mobile' => (string) ($r['mobile'] ?? ''),
                        'guardian_name' => (string) ($r['guardian_name'] ?? ''),
                        'guardian_phone' => (string) ($r['guardian_phone'] ?? ''),
                        'test_marks' => null,
                        'admission_result' => 'Pending',
                        'status' => (string) ($r['status'] ?? 'Pending'),
                        'photo_url' => api_abs_url($r['photo_path'] ?? null),
                    ];
                }
            } catch (Throwable $e2) {
            }
        }

        api_ok(['summary' => $summary, 'items' => $items]);
    }

    public static function employeesSave(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $body = api_read_json_body();

        $id = (int) ($body['id'] ?? 0);
        $name = mb_substr(trim((string) ($body['name'] ?? '')), 0, 150);
        $type = trim((string) ($body['type'] ?? 'Teachers'));
        if (!in_array($type, ['Teachers', 'Staffs', 'Board Of Directors', 'Academic Committee'], true)) {
            $type = 'Teachers';
        }
        $employeeCode = mb_substr(trim((string) ($body['employee_id'] ?? '')), 0, 50);
        $mobile = mb_substr(trim((string) ($body['mobile'] ?? '')), 0, 20);
        $email = mb_substr(trim((string) ($body['email'] ?? '')), 0, 150);
        $designationId = (int) ($body['designation_id'] ?? 0) ?: null;
        $employeeTypeId = (int) ($body['employee_type_id'] ?? 0) ?: null;
        $shiftId = (int) ($body['shift_id'] ?? 0) ?: null;
        $gender = mb_substr(trim((string) ($body['gender'] ?? '')), 0, 15) ?: null;
        $bloodGroup = mb_substr(trim((string) ($body['blood_group'] ?? '')), 0, 10) ?: null;
        $joiningDate = trim((string) ($body['joining_date'] ?? ''));
        $joiningVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $joiningDate) ? $joiningDate : null;
        $presentAddress = mb_substr(trim((string) ($body['present_address'] ?? '')), 0, 255) ?: null;
        $majorSubject = mb_substr(trim((string) ($body['major_subject'] ?? '')), 0, 150) ?: null;
        $status = trim((string) ($body['status'] ?? 'Active'));
        if (!in_array($status, ['Active', 'Inactive'], true)) {
            $status = 'Active';
        }

        if ($name === '' || $mobile === '') {
            api_err('নাম (name) ও মোবাইল নম্বর (mobile) আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            api_err('সঠিক ইমেইল দিন।', 422, 'INVALID_EMAIL');
        }

        try {
            if ($id > 0) {
                $cw = ['id = ?'];
                $cp = [$id];
                if ($branchId > 0) {
                    $cw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $cp[] = $branchId;
                }
                $chk = $pdo->prepare('SELECT id, employee_id FROM employees WHERE ' . implode(' AND ', $cw) . ' LIMIT 1');
                $chk->execute($cp);
                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$existing) {
                    api_err('শিক্ষক/কর্মচারী খুঁজে পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $finalCode = $employeeCode !== '' ? $employeeCode : (string) $existing['employee_id'];
                $pdo->prepare(
                    "UPDATE employees
                     SET employee_id = ?, type = ?, employee_type_id = ?, designation_id = ?, shift_id = ?,
                         name = ?, mobile = ?, email = ?, gender = ?, blood_group = ?, joining_date = ?,
                         present_address = ?, major_subject = ?, status = ?
                     WHERE id = ?"
                )->execute([
                    $finalCode, $type, $employeeTypeId, $designationId, $shiftId,
                    $name, $mobile, $email !== '' ? $email : null, $gender, $bloodGroup, $joiningVal,
                    $presentAddress, $majorSubject, $status, $id,
                ]);
                api_ok(['id' => $id, 'employee_id' => $finalCode, 'name' => $name, 'type' => $type, 'status' => $status], 'তথ্য আপডেট হয়েছে');
            }

            if ($employeeCode === '') {
                $prefix = $type === 'Teachers' ? 'TCH' : 'EMP';
                $employeeCode = $prefix . date('y') . strtoupper(bin2hex(random_bytes(3)));
            }
            $ins = $pdo->prepare(
                "INSERT INTO employees
                 (branch_id, employee_id, type, employee_type_id, designation_id, shift_id,
                  name, mobile, email, gender, blood_group, joining_date, present_address, major_subject, status, is_current)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $ins->execute([
                $branchId > 0 ? $branchId : null,
                $employeeCode, $type, $employeeTypeId, $designationId, $shiftId,
                $name, $mobile, $email !== '' ? $email : null, $gender, $bloodGroup, $joiningVal,
                $presentAddress, $majorSubject, $status,
            ]);
            api_ok(['id' => (int) $pdo->lastInsertId(), 'employee_id' => $employeeCode, 'name' => $name, 'type' => $type, 'status' => $status], 'নতুন শিক্ষক/কর্মচারী যুক্ত হয়েছে', 201);
        } catch (Throwable $e) {
            error_log('[admin/employees POST] ' . $e->getMessage());
            api_err('শিক্ষক/কর্মচারীর তথ্য সংরক্ষণ করা যায়নি।', 400, 'SAVE_FAILED');
        }
    }

    public static function attendanceMark(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS student_daily_attendance (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    student_id INT NOT NULL,
                    class_id INT NULL,
                    section_id INT NULL,
                    shift_id INT NULL,
                    attendance_date DATE NOT NULL,
                    status ENUM('Present','Absent') NOT NULL DEFAULT 'Absent',
                    marked_by VARCHAR(100) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_student_date (student_id, attendance_date)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $date = trim((string) ($body['date'] ?? date('Y-m-d')));
            $classId = (int) ($body['class_id'] ?? 0);
            $sectionId = (int) ($body['section_id'] ?? 0);
            $shiftId = (int) ($body['shift_id'] ?? 0);
            $records = is_array($body['records'] ?? null) ? $body['records'] : [];

            if ($classId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$records) {
                api_err('class_id, সঠিক তারিখ (YYYY-MM-DD) এবং records আবশ্যক।', 422, 'VALIDATION_ERROR');
            }

            $markedBy = 'Admin:' . self::actorName($auth);
            $saved = 0;
            $pdo->beginTransaction();
            try {
                $sw = ['class_id = ?', "status = 'Active'", 'COALESCE(is_current, 1) = 1'];
                $sp = [$classId];
                if ($sectionId > 0) {
                    $sw[] = 'section_id = ?';
                    $sp[] = $sectionId;
                }
                if ($shiftId > 0) {
                    $sw[] = 'shift_id = ?';
                    $sp[] = $shiftId;
                }
                if ($branchId > 0) {
                    $sw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $sp[] = $branchId;
                }
                $aSt = $pdo->prepare('SELECT id, section_id, shift_id FROM students WHERE ' . implode(' AND ', $sw));
                $aSt->execute($sp);
                $allowed = [];
                foreach ($aSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                    $allowed[(int) $sr['id']] = $sr;
                }

                $up = $pdo->prepare(
                    "INSERT INTO student_daily_attendance (student_id, class_id, section_id, shift_id, attendance_date, status, marked_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE status = VALUES(status), class_id = VALUES(class_id),
                         section_id = VALUES(section_id), shift_id = VALUES(shift_id), marked_by = VALUES(marked_by)"
                );
                foreach ($records as $rec) {
                    if (!is_array($rec)) {
                        continue;
                    }
                    $sid = (int) ($rec['student_id'] ?? 0);
                    $status = (string) ($rec['status'] ?? '');
                    if (!isset($allowed[$sid]) || !in_array($status, ['Present', 'Absent'], true)) {
                        continue;
                    }
                    $effSec = $sectionId > 0 ? $sectionId : (int) ($allowed[$sid]['section_id'] ?? 0);
                    $effShift = $shiftId > 0 ? $shiftId : (int) ($allowed[$sid]['shift_id'] ?? 0);
                    $up->execute([$sid, $classId, $effSec ?: null, $effShift ?: null, $date, $status, $markedBy]);
                    $saved++;
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_err('হাজিরা সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
            api_ok(['date' => $date, 'class_id' => $classId, 'saved_count' => $saved], "{$saved} জন শিক্ষার্থীর হাজিরা সংরক্ষিত হয়েছে");
        }

        $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);

        $classes = [];
        $sections = [];
        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $sections = $pdo->query("SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $students = [];
        if ($classId > 0) {
            try {
                $w = ['s.class_id = ?', "s.status = 'Active'", 'COALESCE(s.is_current, 1) = 1'];
                $p = [$classId];
                if ($sectionId > 0) {
                    $w[] = 's.section_id = ?';
                    $p[] = $sectionId;
                }
                if ($shiftId > 0) {
                    $w[] = 's.shift_id = ?';
                    $p[] = $shiftId;
                }
                if ($branchId > 0) {
                    $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                    $p[] = $branchId;
                }
                $st = $pdo->prepare(
                    "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.photo_path, s.section_id, s.shift_id
                     FROM students s WHERE " . implode(' AND ', $w) . '
                     ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC'
                );
                $st->execute($p);
                $rows = $st->fetchAll(PDO::FETCH_ASSOC);

                $existing = [];
                try {
                    $attSt = $pdo->prepare('SELECT student_id, status FROM student_daily_attendance WHERE attendance_date = ? AND class_id = ?');
                    $attSt->execute([$date, $classId]);
                    foreach ($attSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                        $existing[(int) $ar['student_id']] = (string) $ar['status'];
                    }
                } catch (Throwable $e) {
                }

                foreach ($rows as $r) {
                    $sid = (int) $r['id'];
                    $students[] = [
                        'id' => $sid,
                        'student_id' => (string) ($r['student_id'] ?? ''),
                        'roll_no' => (string) ($r['roll_no'] ?? ''),
                        'name_en' => (string) ($r['name_en'] ?? ''),
                        'name_bn' => (string) ($r['name_bn'] ?? ''),
                        'photo_url' => api_abs_url($r['photo_path'] ?? null),
                        'status' => $existing[$sid] ?? null,
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        api_ok([
            'date' => $date,
            'class_id' => $classId,
            'section_id' => $sectionId,
            'classes' => $classes,
            'sections' => $sections,
            'students' => $students,
        ]);
    }

    public static function attendanceAbsent(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);

        $items = [];
        try {
            $w = ['sda.attendance_date = ?', "sda.status = 'Absent'"];
            $p = [$date];
            if ($classId > 0) {
                $w[] = 's.class_id = ?';
                $p[] = $classId;
            }
            if ($sectionId > 0) {
                $w[] = 's.section_id = ?';
                $p[] = $sectionId;
            }
            if ($branchId > 0) {
                $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.guardian_name, s.guardian_phone, s.mobile,
                        COALESCE(ac.class_name, '') AS class_name, COALESCE(asec.section_name, '') AS section_name
                 FROM student_daily_attendance sda
                 JOIN students s ON s.id = sda.student_id
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 WHERE " . implode(' AND ', $w) . '
                 ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC LIMIT 300'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'student_id' => (string) ($r['student_id'] ?? ''),
                    'roll_no' => (string) ($r['roll_no'] ?? ''),
                    'name_en' => (string) ($r['name_en'] ?? ''),
                    'name_bn' => (string) ($r['name_bn'] ?? ''),
                    'class_name' => (string) $r['class_name'],
                    'section_name' => (string) $r['section_name'],
                    'guardian_name' => (string) ($r['guardian_name'] ?? ''),
                    'guardian_phone' => (string) ($r['guardian_phone'] ?? $r['mobile'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['date' => $date, 'total_absent' => count($items), 'items' => $items]);
    }

    public static function employeeAttendance(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS employee_daily_attendance (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    employee_id INT NOT NULL,
                    attendance_date DATE NOT NULL,
                    shift_id INT NULL,
                    check_in_time DATETIME NULL,
                    check_out_time DATETIME NULL,
                    status ENUM('Present','Absent') NOT NULL DEFAULT 'Present',
                    marked_by VARCHAR(100) NULL,
                    source VARCHAR(30) NOT NULL DEFAULT 'device',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_employee_date (employee_id, attendance_date)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $date = trim((string) ($body['date'] ?? date('Y-m-d')));
            $records = is_array($body['records'] ?? null) ? $body['records'] : [];
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$records) {
                api_err('সঠিক তারিখ (YYYY-MM-DD) ও records দিন।', 422, 'VALIDATION_ERROR');
            }
            $markedBy = 'Admin:' . self::actorName($auth);
            $saved = 0;
            try {
                $up = $pdo->prepare(
                    "INSERT INTO employee_daily_attendance (employee_id, attendance_date, status, marked_by, source)
                     VALUES (?, ?, ?, ?, 'manual')
                     ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by), source = 'manual'"
                );
                foreach ($records as $rec) {
                    if (!is_array($rec)) {
                        continue;
                    }
                    $eid = (int) ($rec['employee_id'] ?? 0);
                    $status = ($rec['status'] ?? '') === 'Present' ? 'Present' : (($rec['status'] ?? '') === 'Absent' ? 'Absent' : '');
                    if ($eid <= 0 || $status === '') {
                        continue;
                    }
                    $up->execute([$eid, $date, $status, $markedBy]);
                    $saved++;
                }
            } catch (Throwable $e) {
                api_err('কর্মচারী হাজিরা সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
            api_ok(['date' => $date, 'saved_count' => $saved], "{$saved} জন কর্মীর হাজিরা সংরক্ষিত হয়েছে");
        }

        $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }
        $type = trim((string) ($_GET['type'] ?? ''));

        $items = [];
        $totals = ['present' => 0, 'absent' => 0, 'unmarked' => 0];
        try {
            $w = ["e.status = 'Active'"];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(e.branch_id = ? OR e.branch_id IS NULL)';
                $p[] = $branchId;
            }
            if ($type !== '' && $type !== 'All') {
                $w[] = 'e.type = ?';
                $p[] = $type;
            }
            $st = $pdo->prepare(
                "SELECT e.id, e.employee_id, e.name, e.type, e.mobile, COALESCE(d.title, e.type) AS designation
                 FROM employees e
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY CASE WHEN e.type = 'Teachers' THEN 1 ELSE 2 END, e.name ASC LIMIT 200"
            );
            $st->execute($p);
            $emps = $st->fetchAll(PDO::FETCH_ASSOC);

            $attMap = [];
            try {
                $aSt = $pdo->prepare('SELECT employee_id, status, check_in_time, check_out_time FROM employee_daily_attendance WHERE attendance_date = ?');
                $aSt->execute([$date]);
                foreach ($aSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                    $attMap[(int) $ar['employee_id']] = $ar;
                }
            } catch (Throwable $e) {
            }

            foreach ($emps as $eRow) {
                $eid = (int) $eRow['id'];
                $ar = $attMap[$eid] ?? null;
                $status = $ar ? (string) $ar['status'] : null;
                if ($status === 'Present') {
                    $totals['present']++;
                } elseif ($status === 'Absent') {
                    $totals['absent']++;
                } else {
                    $totals['unmarked']++;
                }
                $items[] = [
                    'id' => $eid,
                    'employee_id' => (string) ($eRow['employee_id'] ?? ''),
                    'name' => (string) ($eRow['name'] ?? ''),
                    'type' => (string) ($eRow['type'] ?? ''),
                    'designation' => (string) ($eRow['designation'] ?? ''),
                    'mobile' => (string) ($eRow['mobile'] ?? ''),
                    'status' => $status,
                    'check_in' => ($ar && !empty($ar['check_in_time'])) ? date('h:i A', strtotime((string) $ar['check_in_time'])) : null,
                    'check_out' => ($ar && !empty($ar['check_out_time'])) ? date('h:i A', strtotime((string) $ar['check_out_time'])) : null,
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['date' => $date, 'totals' => $totals, 'items' => $items]);
    }

    public static function resultsViewMarks(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $sessionId = (int) ($_GET['session_id'] ?? 0) ?: self::currentSessionId($pdo);

        $terms = [];
        $classes = [];
        try {
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
            $tSt->execute([$sessionId]);
            $terms = $tSt->fetchAll(PDO::FETCH_ASSOC);
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $subjects = [];
        $students = [];
        if ($classId > 0 && $termId > 0) {
            try {
                $subSt = $pdo->prepare("SELECT id, subject_name FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY id ASC");
                $subSt->execute([$classId]);
                $subjects = $subSt->fetchAll(PDO::FETCH_ASSOC);

                $sw = ['s.class_id = ?', "s.status = 'Active'"];
                $sp = [$classId];
                if ($sectionId > 0) {
                    $sw[] = 's.section_id = ?';
                    $sp[] = $sectionId;
                }
                if ($branchId > 0) {
                    $sw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                    $sp[] = $branchId;
                }
                $sSt = $pdo->prepare(
                    "SELECT s.id, s.student_id, s.roll_no, s.name_en
                     FROM students s WHERE " . implode(' AND ', $sw) . '
                     ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC LIMIT 200'
                );
                $sSt->execute($sp);
                $stuRows = $sSt->fetchAll(PDO::FETCH_ASSOC);

                $marksByStu = [];
                $mSt = $pdo->prepare('SELECT student_id, subject_id, SUM(marks_obtained) AS total FROM exam_marks WHERE term_id = ? AND class_id = ? GROUP BY student_id, subject_id');
                $mSt->execute([$termId, $classId]);
                foreach ($mSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    $marksByStu[(int) $mr['student_id']][(int) $mr['subject_id']] = round((float) $mr['total'], 2);
                }

                foreach ($stuRows as $sr) {
                    $sid = (int) $sr['id'];
                    $sm = $marksByStu[$sid] ?? [];
                    $students[] = [
                        'id' => $sid,
                        'student_id' => (string) ($sr['student_id'] ?? ''),
                        'roll_no' => (string) ($sr['roll_no'] ?? ''),
                        'name_en' => (string) ($sr['name_en'] ?? ''),
                        'marks' => $sm,
                        'grand_total' => round(array_sum($sm), 2),
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        api_ok([
            'session_id' => $sessionId,
            'term_id' => $termId,
            'class_id' => $classId,
            'terms' => $terms,
            'classes' => $classes,
            'subjects' => $subjects,
            'students' => $students,
        ]);
    }

    public static function resultsReportCard(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);

        if ($studentId <= 0) {
            api_err('student_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }

        try {
            $sw = ['s.id = ?'];
            $sp = [$studentId];
            if ($branchId > 0) {
                $sw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $sp[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT s.*, COALESCE(ac.class_name, '') AS class_name, COALESCE(asec.section_name, '') AS section_name,
                        COALESCE(ses.session_name, '') AS session_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 LEFT JOIN academic_sessions ses ON ses.id = s.session_id
                 WHERE " . implode(' AND ', $sw) . ' LIMIT 1'
            );
            $st->execute($sp);
            $stu = $st->fetch(PDO::FETCH_ASSOC);
            if (!$stu) {
                api_err('শিক্ষার্থী পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }

            $sessionId = (int) ($stu['session_id'] ?? 0) ?: self::currentSessionId($pdo);
            $classId = (int) ($stu['class_id'] ?? 0);

            if ($termId <= 0) {
                $tQ = $pdo->prepare("SELECT id FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` DESC, id DESC LIMIT 1");
                $tQ->execute([$sessionId]);
                $termId = (int) ($tQ->fetchColumn() ?: 0);
            }
            $termName = '';
            if ($termId > 0) {
                $tnQ = $pdo->prepare('SELECT term_name FROM exam_terms WHERE id = ? LIMIT 1');
                $tnQ->execute([$termId]);
                $termName = (string) ($tnQ->fetchColumn() ?: '');
            }

            $summary = ['gpa' => 0.0, 'grade' => 'N/A', 'percentage' => 0.0, 'passed' => false, 'total_obtained' => 0.0, 'total_full' => 0.0];
            $subjects = [];

            if ($termId > 0 && $classId > 0) {
                require_once __DIR__ . '/../../../config/report_card_helpers.php';
                $defs = rc_split_defs(rc_get_subject_defs($pdo, $classId, $termId, 0, (int) ($stu['group_id'] ?? 0)))[0];
                $subIds = array_keys($defs);
                if ($subIds) {
                    $inSub = implode(',', array_fill(0, count($subIds), '?'));
                    $gSt = $pdo->prepare('SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC');
                    $gSt->execute([$sessionId]);
                    $bands = $gSt->fetchAll(PDO::FETCH_ASSOC);

                    $mkSt = $pdo->prepare("SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND student_id = ? AND subject_id IN ($inSub)");
                    $mkSt->execute(array_merge([$termId, $studentId], $subIds));
                    $marksMap = [];
                    foreach ($mkSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                        $marksMap[$mr['subject_id']][$mr['part_id']] = $mr['marks_obtained'];
                    }
                    $attMap = [];
                    try {
                        $atSt = $pdo->prepare("SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND student_id = ? AND subject_id IN ($inSub)");
                        $atSt->execute(array_merge([$termId, $studentId], $subIds));
                        foreach ($atSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                            $attMap[$ar['subject_id']][$ar['part_id']] = $ar['status'];
                        }
                    } catch (Throwable $e) {
                    }
                    $dPrep = rc_apply_term_monthly_and_composition($pdo, $classId, $termId, 0, $defs, [$studentId => $marksMap], [$studentId => $attMap], [$studentId]);
                    $defs = $dPrep['defs'];
                    $marksMap = $dPrep['marks'][$studentId] ?? [];
                    $attMap = $dPrep['att'][$studentId] ?? [];
                    $res = rc_student_result($defs, $marksMap, $attMap, $bands, rc_excluded_subjects($pdo, $defs, $termId, $studentId));

                    $summary = [
                        'gpa' => !empty($res['overall_fail']) ? 0.0 : round((float) ($res['overall_gpa'] ?? 0), 2),
                        'grade' => (string) ($res['overall_gl'] ?? 'F'),
                        'percentage' => round((float) ($res['percentage'] ?? 0), 2),
                        'passed' => empty($res['overall_fail']),
                        'total_obtained' => round((float) ($res['total_obtained'] ?? 0), 2),
                        'total_full' => round((float) ($res['total_full'] ?? 0), 2),
                    ];
                    foreach (($res['rows'] ?? []) as $sr) {
                        $subjects[] = [
                            'subject_name' => (string) ($sr['subject_name'] ?? $sr['name'] ?? ''),
                            'full_marks' => (float) ($sr['full'] ?? $sr['full_mark'] ?? 0),
                            'obtained' => (float) ($sr['obtained'] ?? $sr['total'] ?? 0),
                            'gpa' => (float) ($sr['gp'] ?? $sr['gpa'] ?? 0),
                            'grade' => (string) ($sr['gl'] ?? $sr['grade'] ?? ''),
                            'passed' => empty($sr['fail']),
                        ];
                    }
                }
            }

            api_ok([
                'student' => [
                    'id' => (int) $stu['id'],
                    'student_id' => (string) ($stu['student_id'] ?? ''),
                    'roll_no' => (string) ($stu['roll_no'] ?? ''),
                    'name_en' => (string) ($stu['name_en'] ?? ''),
                    'name_bn' => (string) ($stu['name_bn'] ?? ''),
                    'class_name' => (string) $stu['class_name'],
                    'section_name' => (string) $stu['section_name'],
                    'session_name' => (string) $stu['session_name'],
                    'photo_url' => api_abs_url($stu['photo_path'] ?? null),
                ],
                'term_id' => $termId,
                'term_name' => $termName,
                'summary' => $summary,
                'subjects' => $subjects,
            ]);
        } catch (Throwable $e) {
            error_log('[admin/results/report-card] ' . $e->getMessage());
            api_err('রিপোর্ট কার্ড লোড করা যায়নি।', 500, 'SERVER_ERROR');
        }
    }

    public static function resultsMeritList(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $sessionId = (int) ($_GET['session_id'] ?? 0) ?: self::currentSessionId($pdo);

        $items = [];
        if ($classId > 0 && $termId > 0) {
            try {
                $sw = ['s.class_id = ?', "s.status = 'Active'"];
                $sp = [$classId];
                if ($sectionId > 0) {
                    $sw[] = 's.section_id = ?';
                    $sp[] = $sectionId;
                }
                if ($branchId > 0) {
                    $sw[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                    $sp[] = $branchId;
                }
                $st = $pdo->prepare(
                    "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, COALESCE(asec.section_name, '') AS section_name,
                            COALESCE(SUM(em.marks_obtained), 0) AS total_marks,
                            COUNT(DISTINCT em.subject_id) AS subject_count
                     FROM students s
                     LEFT JOIN academic_sections asec ON asec.id = s.section_id
                     LEFT JOIN exam_marks em ON em.student_id = s.id AND em.term_id = ?
                     WHERE " . implode(' AND ', $sw) . '
                     GROUP BY s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, asec.section_name
                     HAVING subject_count > 0
                     ORDER BY total_marks DESC, CAST(s.roll_no AS UNSIGNED) ASC
                     LIMIT 200'
                );
                $st->execute(array_merge([$termId], $sp));
                $pos = 1;
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $items[] = [
                        'merit_position' => $pos++,
                        'id' => (int) $r['id'],
                        'student_id' => (string) ($r['student_id'] ?? ''),
                        'roll_no' => (string) ($r['roll_no'] ?? ''),
                        'name_en' => (string) ($r['name_en'] ?? ''),
                        'name_bn' => (string) ($r['name_bn'] ?? ''),
                        'section_name' => (string) $r['section_name'],
                        'subject_count' => (int) $r['subject_count'],
                        'total_marks' => round((float) $r['total_marks'], 2),
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        api_ok([
            'session_id' => $sessionId,
            'class_id' => $classId,
            'term_id' => $termId,
            'items' => $items,
        ]);
    }

    public static function examDutyPlan(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        try {
            require_once __DIR__ . '/../../../config/exam_duty_helper.php';
            edp_ensure_schema($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'create')));
            if ($action === 'delete') {
                $did = (int) ($body['id'] ?? 0);
                if ($did <= 0) {
                    api_err('সঠিক id দিন।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare("UPDATE exam_duty_plans SET status = 'Inactive' WHERE id = ?")->execute([$did]);
                api_ok(['id' => $did], 'ডিউটি প্ল্যান মুছে ফেলা হয়েছে');
            }

            $sessionId = (int) ($body['session_id'] ?? 0) ?: self::currentSessionId($pdo);
            $termId = (int) ($body['term_id'] ?? 0);
            $partId = (int) ($body['part_id'] ?? 0);
            $employeeId = (int) ($body['employee_id'] ?? 0);
            $examDate = trim((string) ($body['exam_date'] ?? ''));
            $startTime = trim((string) ($body['start_time'] ?? '10:00:00'));
            $endTime = trim((string) ($body['end_time'] ?? '13:00:00'));
            $roomNo = mb_substr(trim((string) ($body['room_no'] ?? '')), 0, 80);
            $classId = (int) ($body['class_id'] ?? 0) ?: null;
            $subjectId = (int) ($body['subject_id'] ?? 0) ?: null;
            $dutyRole = mb_substr(trim((string) ($body['duty_role'] ?? 'Invigilator')), 0, 60);
            $remarks = mb_substr(trim((string) ($body['remarks'] ?? '')), 0, 255);

            if ($termId <= 0 || $employeeId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate) || $roomNo === '') {
                api_err('term_id, employee_id, exam_date ও room_no আবশ্যক।', 422, 'VALIDATION_ERROR');
            }

            try {
                $pdo->prepare(
                    "INSERT INTO exam_duty_plans
                     (session_id, branch_id, term_id, part_id, exam_date, start_time, end_time, room_no, class_id, subject_id, employee_id, duty_role, remarks, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                )->execute([
                    $sessionId, $branchId > 0 ? $branchId : null, $termId, $partId,
                    $examDate, $startTime, $endTime, $roomNo, $classId, $subjectId, $employeeId, $dutyRole, $remarks,
                ]);
                api_ok(['id' => (int) $pdo->lastInsertId()], 'পরীক্ষার ডিউটি যুক্ত হয়েছে', 201);
            } catch (Throwable $e) {
                api_err('ডিউটি সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
        }

        $termId = (int) ($_GET['term_id'] ?? 0);
        $items = [];
        try {
            $w = ["dp.status = 'Active'"];
            $p = [];
            if ($termId > 0) {
                $w[] = 'dp.term_id = ?';
                $p[] = $termId;
            }
            if ($branchId > 0) {
                $w[] = '(dp.branch_id = ? OR dp.branch_id IS NULL)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT dp.*, COALESCE(e.name, 'Teacher') AS employee_name, COALESCE(t.term_name, '') AS term_name,
                        COALESCE(ac.class_name, '') AS class_name, COALESCE(sub.subject_name, '') AS subject_name
                 FROM exam_duty_plans dp
                 LEFT JOIN employees e ON e.id = dp.employee_id
                 LEFT JOIN exam_terms t ON t.id = dp.term_id
                 LEFT JOIN academic_classes ac ON ac.id = dp.class_id
                 LEFT JOIN academic_subjects sub ON sub.id = dp.subject_id
                 WHERE " . implode(' AND ', $w) . '
                 ORDER BY dp.exam_date ASC, dp.start_time ASC LIMIT 120'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'exam_date' => (string) ($r['exam_date'] ?? ''),
                    'start_time' => (string) ($r['start_time'] ?? ''),
                    'end_time' => (string) ($r['end_time'] ?? ''),
                    'room_no' => (string) ($r['room_no'] ?? ''),
                    'duty_role' => (string) ($r['duty_role'] ?? 'Invigilator'),
                    'employee_id' => (int) ($r['employee_id'] ?? 0),
                    'employee_name' => (string) $r['employee_name'],
                    'term_name' => (string) $r['term_name'],
                    'class_name' => (string) $r['class_name'],
                    'subject_name' => (string) $r['subject_name'],
                    'remarks' => (string) ($r['remarks'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['items' => $items]);
    }

    public static function examTermPublish(PDO $pdo): never
    {
        api_require_auth($pdo, 'admin');
        $body = api_read_json_body();
        $termId = (int) ($body['term_id'] ?? $body['id'] ?? 0);
        if ($termId <= 0) {
            api_err('term_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $publish = array_key_exists('published', $body)
            ? (!empty($body['published']) ? 1 : 0)
            : (array_key_exists('publish', $body) ? (!empty($body['publish']) ? 1 : 0) : 1);

        try {
            $chk = $pdo->prepare('SELECT id, term_name FROM exam_terms WHERE id = ? LIMIT 1');
            $chk->execute([$termId]);
            $term = $chk->fetch(PDO::FETCH_ASSOC);
            if (!$term) {
                api_err('পরীক্ষার টার্ম পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
            $pdo->prepare('UPDATE exam_terms SET website_result_publish = ? WHERE id = ?')->execute([$publish, $termId]);
            api_ok([
                'term_id' => $termId,
                'term_name' => (string) $term['term_name'],
                'published' => (bool) $publish,
            ], $publish ? 'ফলাফল প্রকাশিত হয়েছে' : 'ফলাফল প্রকাশনা বন্ধ করা হয়েছে');
        } catch (Throwable $e) {
            api_err('টার্ম প্রকাশনা আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
        }
    }

    public static function academic(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $entity = strtolower(trim((string) ($body['entity'] ?? $body['type'] ?? '')));
            try {
                if ($entity === 'session') {
                    $name = mb_substr(trim((string) ($body['session_name'] ?? $body['name'] ?? '')), 0, 100);
                    if ($name === '') {
                        api_err('session_name আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $isCurrent = !empty($body['is_current']) ? 1 : 0;
                    if ($isCurrent) {
                        $pdo->exec('UPDATE academic_sessions SET is_current_session = 0');
                    }
                    $pdo->prepare("INSERT INTO academic_sessions (session_name, is_current_session, status) VALUES (?, ?, 'Active')")
                        ->execute([$name, $isCurrent]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'session_name' => $name], 'সেশন তৈরি হয়েছে', 201);
                }
                if ($entity === 'class') {
                    $name = mb_substr(trim((string) ($body['class_name'] ?? $body['name'] ?? '')), 0, 100);
                    $rank = (int) ($body['rank'] ?? 0);
                    if ($name === '') {
                        api_err('class_name আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare("INSERT INTO academic_classes (class_name, `rank`, status) VALUES (?, ?, 'Active')")
                        ->execute([$name, $rank]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'class_name' => $name], 'শ্রেণি তৈরি হয়েছে', 201);
                }
                if ($entity === 'section') {
                    $name = mb_substr(trim((string) ($body['section_name'] ?? $body['name'] ?? '')), 0, 100);
                    $classId = (int) ($body['class_id'] ?? 0);
                    $shiftId = (int) ($body['shift_id'] ?? 0) ?: null;
                    if ($name === '' || $classId <= 0) {
                        api_err('class_id ও section_name আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare("INSERT INTO academic_sections (branch_id, class_id, shift_id, section_name, status) VALUES (?, ?, ?, ?, 'Active')")
                        ->execute([$branchId > 0 ? $branchId : null, $classId, $shiftId, $name]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'section_name' => $name], 'শাখা তৈরি হয়েছে', 201);
                }
                if ($entity === 'subject') {
                    $name = mb_substr(trim((string) ($body['subject_name'] ?? $body['name'] ?? '')), 0, 150);
                    $classId = (int) ($body['class_id'] ?? 0);
                    $code = mb_substr(trim((string) ($body['subject_code'] ?? '')), 0, 30);
                    $fullMarks = (int) ($body['full_marks'] ?? 100);
                    if ($name === '' || $classId <= 0) {
                        api_err('class_id ও subject_name আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare("INSERT INTO academic_subjects (class_id, subject_name, subject_code, full_marks, status) VALUES (?, ?, ?, ?, 'Active')")
                        ->execute([$classId, $name, $code, $fullMarks]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'subject_name' => $name], 'বিষয় যুক্ত হয়েছে', 201);
                }
                if ($entity === 'holiday') {
                    $name = mb_substr(trim((string) ($body['holiday_name'] ?? $body['name'] ?? '')), 0, 150);
                    $start = trim((string) ($body['start_date'] ?? ''));
                    $end = trim((string) ($body['end_date'] ?? $start));
                    $hType = mb_substr(trim((string) ($body['holiday_type'] ?? 'General')), 0, 50);
                    $remarks = mb_substr(trim((string) ($body['remarks'] ?? '')), 0, 255);
                    if ($name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $start) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
                        api_err('holiday_name, start_date ও end_date (YYYY-MM-DD) আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $pdo->prepare("INSERT INTO academic_holidays (holiday_name, start_date, end_date, holiday_type, remarks, status) VALUES (?, ?, ?, ?, ?, 'Active')")
                        ->execute([$name, $start, $end, $hType, $remarks]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'holiday_name' => $name], 'ছুটির দিন যুক্ত হয়েছে', 201);
                }
                api_err('সঠিক entity (session/class/section/subject/holiday) দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                error_log('[admin/academic POST] ' . $e->getMessage());
                api_err('একাডেমিক তথ্য সংরক্ষণ করা যায়নি।', 400, 'SAVE_FAILED');
            }
        }

        $sessions = [];
        $classes = [];
        $sections = [];
        $subjects = [];
        $holidays = [];
        try {
            $sessions = $pdo->query('SELECT id, session_name, is_current_session, status FROM academic_sessions ORDER BY is_current_session DESC, id DESC LIMIT 20')->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $classes = $pdo->query("SELECT id, class_name, `rank`, status FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $sections = $pdo->query("SELECT id, class_id, shift_id, section_name, status FROM academic_sections WHERE status = 'Active' ORDER BY class_id ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $classFilter = (int) ($_GET['class_id'] ?? 0);
            if ($classFilter > 0) {
                $sSt = $pdo->prepare("SELECT id, class_id, subject_name, subject_code, full_marks, status FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY id ASC");
                $sSt->execute([$classFilter]);
                $subjects = $sSt->fetchAll(PDO::FETCH_ASSOC);
            } else {
                $subjects = $pdo->query("SELECT id, class_id, subject_name, subject_code, full_marks, status FROM academic_subjects WHERE status = 'Active' ORDER BY class_id ASC, id ASC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
            }
        } catch (Throwable $e) {
        }
        try {
            $holidays = $pdo->query("SELECT id, holiday_name, start_date, end_date, holiday_type, remarks FROM academic_holidays WHERE status = 'Active' ORDER BY start_date DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        api_ok([
            'sessions' => $sessions,
            'classes' => $classes,
            'sections' => $sections,
            'subjects' => $subjects,
            'holidays' => $holidays,
        ]);
    }

    public static function routine(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = self::branchId($auth);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);

        $classes = [];
        $weekDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $days = array_fill_keys($weekDays, []);
        $items = [];

        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $w = ["r.status = 'Active'"];
            $p = [];
            if ($classId > 0) {
                $w[] = 'r.class_id = ?';
                $p[] = $classId;
            }
            if ($sectionId > 0) {
                $w[] = 'r.section_id = ?';
                $p[] = $sectionId;
            }
            if ($branchId > 0) {
                $w[] = '(r.branch_id IS NULL OR r.branch_id = ?)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT r.id, r.class_id, r.section_id, r.routine_days, r.start_time, r.end_time, r.has_break,
                        COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(asec.section_name, '') AS section_name,
                        COALESCE(sub.subject_name, '') AS subject_name,
                        COALESCE(e.name, '') AS teacher_name
                 FROM routines r
                 LEFT JOIN academic_classes ac ON ac.id = r.class_id
                 LEFT JOIN academic_sections asec ON asec.id = r.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 LEFT JOIN employees e ON e.id = r.teacher_id
                 WHERE " . implode(' AND ', $w) . '
                 ORDER BY r.class_id ASC, r.start_time ASC LIMIT 250'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $row = [
                    'id' => (int) $r['id'],
                    'class_id' => (int) ($r['class_id'] ?? 0),
                    'class_name' => (string) $r['class_name'],
                    'section_name' => (string) $r['section_name'],
                    'subject_name' => (string) $r['subject_name'],
                    'teacher_name' => (string) $r['teacher_name'],
                    'routine_days' => (string) ($r['routine_days'] ?? ''),
                    'start_time' => $r['start_time'] ? date('h:i A', strtotime((string) $r['start_time'])) : '',
                    'end_time' => $r['end_time'] ? date('h:i A', strtotime((string) $r['end_time'])) : '',
                    'has_break' => !empty($r['has_break']),
                ];
                $items[] = $row;
                foreach (array_filter(array_map('trim', explode(',', $row['routine_days']))) as $d) {
                    if (isset($days[$d])) {
                        $days[$d][] = $row;
                    }
                }
            }
        } catch (Throwable $e) {
        }

        api_ok(['classes' => $classes, 'today' => date('l'), 'days' => $days, 'items' => $items]);
    }
}
