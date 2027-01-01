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
        api_admin_require_access($pdo, $auth, 'student', 'current_student_list');
        $branchId = self::branchId($auth);
        $body = api_read_json_body();

        $action = strtolower(trim((string) ($body['action'] ?? 'save')));
        if ($action === 'delete') {
            $delId = (int) ($body['id'] ?? 0);
            if ($delId <= 0) {
                api_err('সঠিক student id দিন।', 422, 'VALIDATION_ERROR');
            }
            $pdo->prepare("UPDATE students SET status = 'Inactive', is_current = 0 WHERE id = ?")->execute([$delId]);
            api_ok(['id' => $delId], 'শিক্ষার্থী নিষ্ক্রিয় করা হয়েছে');
        }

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
        $presentAddress = mb_substr(trim((string) ($body['present_address'] ?? $body['address'] ?? '')), 0, 255);
        $permanentAddress = mb_substr(trim((string) ($body['permanent_address'] ?? $presentAddress)), 0, 255);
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

        $photoUpload = api_extract_upload(['photo', 'file', 'avatar'], $body, 3 * 1024 * 1024, ['jpg', 'jpeg', 'png', 'webp'], ['image/jpeg', 'image/png', 'image/webp']);
        $savedPhotoPath = null;
        if ($photoUpload !== null) {
            try {
                require_once __DIR__ . '/../../../config/uploads.php';
                $destDir = tenant_upload_dir('students');
                $fname = 'stu_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $photoUpload['ext'];
                $savedPhotoPath = api_save_extracted_upload($photoUpload, $destDir . '/' . $fname, tenant_upload_rel('students') . '/' . $fname);
            } catch (Throwable $eUp) {
            }
        }

        try {
            if ($id > 0) {
                $cw = ['id = ?'];
                $cp = [$id];
                if ($branchId > 0) {
                    $cw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $cp[] = $branchId;
                }
                $chk = $pdo->prepare('SELECT id, student_id, photo_path FROM students WHERE ' . implode(' AND ', $cw) . ' LIMIT 1');
                $chk->execute($cp);
                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$existing) {
                    api_err('শিক্ষার্থী খুঁজে পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $finalCode = $studentCode !== '' ? $studentCode : (string) $existing['student_id'];
                $finalPhoto = $savedPhotoPath !== null ? $savedPhotoPath : ($existing['photo_path'] ?? null);
                $pdo->prepare(
                    "UPDATE students
                     SET student_id = ?, roll_no = ?, session_id = ?, class_id = ?, section_id = ?, shift_id = ?, group_id = ?,
                         name_en = ?, name_bn = ?, gender = ?, religion = ?, blood_group = ?, dob = ?,
                         father_name = ?, mother_name = ?, guardian_name = ?, guardian_phone = ?, mobile = ?, email = ?,
                         present_address = ?, permanent_address = ?, photo_path = ?, status = ?, is_current = ?
                     WHERE id = ?"
                )->execute([
                    $finalCode, $rollNo, $sessionId ?: null, $classId, $sectionId, $shiftId, $groupId,
                    $nameEn, $nameBn, $gender, $religion, $bloodGroup, $dobVal,
                    $fatherName, $motherName, $guardianName, $guardianPhone, $mobile, $email,
                    $presentAddress, $permanentAddress, $finalPhoto, $status, $isCurrent, $id,
                ]);
                api_ok(['id' => $id, 'student_id' => $finalCode, 'name_en' => $nameEn, 'status' => $status, 'photo_url' => api_photo_url($finalPhoto)], 'শিক্ষার্থীর তথ্য আপডেট হয়েছে');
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
                  present_address, permanent_address, photo_path, password, status, is_current)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                $branchId > 0 ? $branchId : null,
                $studentCode, $rollNo, $sessionId ?: null, $classId, $sectionId, $shiftId, $groupId,
                $nameEn, $nameBn, $gender, $religion, $bloodGroup, $dobVal,
                $fatherName, $motherName, $guardianName, $guardianPhone, $mobile, $email,
                $presentAddress, $permanentAddress, $savedPhotoPath, $hashed, $status, $isCurrent,
            ]);
            $newId = (int) $pdo->lastInsertId();
            api_ok(['id' => $newId, 'student_id' => $studentCode, 'name_en' => $nameEn, 'status' => $status, 'photo_url' => api_photo_url($savedPhotoPath)], 'নতুন শিক্ষার্থী সফলভাবে যুক্ত হয়েছে', 201);
        } catch (Throwable $e) {
            error_log('[admin/students POST] ' . $e->getMessage());
            api_err('শিক্ষার্থীর তথ্য সংরক্ষণ করা যায়নি।', 400, 'SAVE_FAILED');
        }
    }

    public static function admissions(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'admission', 'admission_applicants');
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
        $statusFilter = trim((string) ($_GET['status'] ?? 'Pending'));
        $items = [];
        $summary = ['total_pending' => 0, 'selected' => 0, 'waitlisted' => 0, 'rejected' => 0];
        try {
            $w = ['1=1'];
            $p = [];
            if ($statusFilter === 'Approved' || $statusFilter === 'Selected') {
                $w[] = "(s.admission_result = 'Selected' OR (s.status = 'Active' AND s.admission_result IS NOT NULL AND s.admission_result <> ''))";
            } elseif ($statusFilter === 'Rejected') {
                $w[] = "(s.admission_result = 'Rejected' OR s.status = 'Inactive')";
            } elseif ($statusFilter === 'Waitlisted') {
                $w[] = "s.admission_result = 'Waitlisted'";
            } elseif ($statusFilter !== 'All') {
                $w[] = "s.status = 'Pending'";
            }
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
                        s.gender, s.mobile, s.guardian_name, s.guardian_phone, s.status, s.photo_path, s.created_at,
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
                if (($r['status'] ?? '') === 'Pending') {
                    $summary['total_pending']++;
                }
                if ($res === 'Selected') {
                    $summary['selected']++;
                } elseif ($res === 'Waitlisted') {
                    $summary['waitlisted']++;
                } elseif ($res === 'Rejected') {
                    $summary['rejected']++;
                }
                $createdStr = (string) ($r['created_at'] ?? '');
                $items[] = [
                    'id' => (int) $r['id'],
                    'student_id' => (string) ($r['student_id'] ?? ''),
                    'tracking_no' => (string) ($r['student_id'] ?: ('ADM-' . (int) $r['id'])),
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
                    'created_at' => $createdStr,
                    'applied_date' => $createdStr !== '' ? substr($createdStr, 0, 10) : '',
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
        api_admin_require_access($pdo, $auth, 'hr', 'hr_employee_list');
        $branchId = self::branchId($auth);
        $body = api_read_json_body();

        if (strtolower(trim((string) ($body['action'] ?? ''))) === 'delete') {
            $delId = (int) ($body['id'] ?? 0);
            if ($delId <= 0) {
                api_err('সঠিক employee id দিন।', 422, 'VALIDATION_ERROR');
            }
            $pdo->prepare("UPDATE employees SET status = 'Inactive' WHERE id = ?")->execute([$delId]);
            api_ok(['id' => $delId], 'কর্মী নিষ্ক্রিয় করা হয়েছে');
        }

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

        $photoUpload = api_extract_upload(['photo', 'file', 'avatar'], $body, 3 * 1024 * 1024, ['jpg', 'jpeg', 'png', 'webp'], ['image/jpeg', 'image/png', 'image/webp']);
        $savedPhotoPath = null;
        if ($photoUpload !== null) {
            try {
                require_once __DIR__ . '/../../../config/uploads.php';
                $destDir = tenant_upload_dir('employees');
                $fname = 'emp_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $photoUpload['ext'];
                $savedPhotoPath = api_save_extracted_upload($photoUpload, $destDir . '/' . $fname, tenant_upload_rel('employees') . '/' . $fname);
            } catch (Throwable $eUp) {
            }
        }

        try {
            if ($id > 0) {
                $cw = ['id = ?'];
                $cp = [$id];
                if ($branchId > 0) {
                    $cw[] = '(branch_id = ? OR branch_id IS NULL)';
                    $cp[] = $branchId;
                }
                $chk = $pdo->prepare('SELECT id, employee_id, photo_path FROM employees WHERE ' . implode(' AND ', $cw) . ' LIMIT 1');
                $chk->execute($cp);
                $existing = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$existing) {
                    api_err('শিক্ষক/কর্মচারী খুঁজে পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                $finalCode = $employeeCode !== '' ? $employeeCode : (string) $existing['employee_id'];
                $finalPhoto = $savedPhotoPath !== null ? $savedPhotoPath : ($existing['photo_path'] ?? null);
                $pdo->prepare(
                    "UPDATE employees
                     SET employee_id = ?, type = ?, employee_type_id = ?, designation_id = ?, shift_id = ?,
                         name = ?, mobile = ?, email = ?, gender = ?, blood_group = ?, joining_date = ?,
                         present_address = ?, major_subject = ?, photo_path = ?, status = ?
                     WHERE id = ?"
                )->execute([
                    $finalCode, $type, $employeeTypeId, $designationId, $shiftId,
                    $name, $mobile, $email !== '' ? $email : null, $gender, $bloodGroup, $joiningVal,
                    $presentAddress, $majorSubject, $finalPhoto, $status, $id,
                ]);
                api_ok(['id' => $id, 'employee_id' => $finalCode, 'name' => $name, 'type' => $type, 'status' => $status, 'photo_url' => api_photo_url($finalPhoto)], 'তথ্য আপডেট হয়েছে');
            }

            if ($employeeCode === '') {
                $prefix = $type === 'Teachers' ? 'TCH' : 'EMP';
                $employeeCode = $prefix . date('y') . strtoupper(bin2hex(random_bytes(3)));
            }
            $ins = $pdo->prepare(
                "INSERT INTO employees
                 (branch_id, employee_id, type, employee_type_id, designation_id, shift_id,
                  name, mobile, email, gender, blood_group, joining_date, present_address, major_subject, photo_path, status, is_current)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)"
            );
            $ins->execute([
                $branchId > 0 ? $branchId : null,
                $employeeCode, $type, $employeeTypeId, $designationId, $shiftId,
                $name, $mobile, $email !== '' ? $email : null, $gender, $bloodGroup, $joiningVal,
                $presentAddress, $majorSubject, $savedPhotoPath, $status,
            ]);
            api_ok(['id' => (int) $pdo->lastInsertId(), 'employee_id' => $employeeCode, 'name' => $name, 'type' => $type, 'status' => $status, 'photo_url' => api_photo_url($savedPhotoPath)], 'নতুন শিক্ষক/কর্মচারী যুক্ত হয়েছে', 201);
        } catch (Throwable $e) {
            error_log('[admin/employees POST] ' . $e->getMessage());
            api_err('শিক্ষক/কর্মচারীর তথ্য সংরক্ষণ করা যায়নি।', 400, 'SAVE_FAILED');
        }
    }

    public static function attendanceMark(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'attendance', 'attendance_manual');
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
                    status ENUM('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Absent',
                    marked_by VARCHAR(100) NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_student_date (student_id, attendance_date)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $colType = (string) ($pdo->query("SHOW COLUMNS FROM student_daily_attendance LIKE 'status'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? '');
            if ($colType !== '' && !str_contains($colType, "'Late'")) {
                $pdo->exec("ALTER TABLE student_daily_attendance MODIFY COLUMN status ENUM('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Absent'");
            }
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
                    if (!isset($allowed[$sid]) || !in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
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
        if ($classId <= 0 && !empty($classes)) {
            $classId = (int) $classes[0]['id'];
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
                    "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.photo_path, s.section_id, s.shift_id,
                            COALESCE(ac.class_name, '') AS class_name
                     FROM students s
                     LEFT JOIN academic_classes ac ON ac.id = s.class_id
                     WHERE " . implode(' AND ', $w) . '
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
                        'class_name' => (string) ($r['class_name'] ?? ''),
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
        api_admin_require_access($pdo, $auth, 'attendance', 'attendance_absent_list');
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
        api_admin_require_access($pdo, $auth, 'attendance', 'attendance_manual');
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
                    status ENUM('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Present',
                    marked_by VARCHAR(100) NULL,
                    source VARCHAR(30) NOT NULL DEFAULT 'device',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_employee_date (employee_id, attendance_date)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $colType = (string) ($pdo->query("SHOW COLUMNS FROM employee_daily_attendance LIKE 'status'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? '');
            if ($colType !== '' && !str_contains($colType, "'Late'")) {
                $pdo->exec("ALTER TABLE employee_daily_attendance MODIFY COLUMN status ENUM('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Present'");
            }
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
                    $status = (string) ($rec['status'] ?? '');
                    if ($eid <= 0 || !in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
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
        api_admin_require_access($pdo, $auth, 'result', 'result_marks_entry_subject');
        $branchId = self::branchId($auth);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $sessionId = (int) ($_GET['session_id'] ?? 0) ?: self::currentSessionId($pdo);

        $terms = [];
        $classes = [];
        $bands = [];
        try {
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
            $tSt->execute([$sessionId]);
            $terms = $tSt->fetchAll(PDO::FETCH_ASSOC);
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $gSt = $pdo->prepare('SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC');
            $gSt->execute([$sessionId]);
            $bands = $gSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $calcGrade = static function (float $pct) use ($bands): array {
            foreach ($bands as $b) {
                if ($pct >= (float) $b['mark_from'] && $pct <= (float) $b['mark_to'] + 0.99) {
                    return [(string) $b['grade_letter'], (float) $b['gpa']];
                }
            }
            if ($pct >= 80) return ['A+', 5.0];
            if ($pct >= 70) return ['A', 4.0];
            if ($pct >= 60) return ['A-', 3.5];
            if ($pct >= 50) return ['B', 3.0];
            if ($pct >= 40) return ['C', 2.0];
            if ($pct >= 33) return ['D', 1.0];
            return ['F', 0.0];
        };

        $subjects = [];
        $students = [];
        if ($classId > 0 && $termId > 0) {
            try {
                $subSt = $pdo->prepare("SELECT id, subject_name, COALESCE(full_marks, 100) AS full_marks FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY id ASC");
                $subSt->execute([$classId]);
                $subjects = $subSt->fetchAll(PDO::FETCH_ASSOC);
                $fullMap = [];
                foreach ($subjects as $sb) {
                    $fullMap[(int) $sb['id']] = max(1.0, (float) ($sb['full_marks'] ?? 100));
                }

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
                    $grand = round(array_sum($sm), 2);
                    $fullSum = 0.0;
                    $gpaSum = 0.0;
                    $subCnt = 0;
                    $anyFail = false;
                    foreach ($sm as $subId => $ob) {
                        $fm = $fullMap[(int) $subId] ?? 100.0;
                        $fullSum += $fm;
                        $pct = ($ob / $fm) * 100.0;
                        [$gl, $gp] = $calcGrade($pct);
                        if ($gl === 'F' || $gp <= 0.0) {
                            $anyFail = true;
                        }
                        $gpaSum += $gp;
                        $subCnt++;
                    }
                    $avgGpa = ($subCnt > 0 && !$anyFail) ? round($gpaSum / $subCnt, 2) : 0.0;
                    $overallPct = $fullSum > 0 ? ($grand / $fullSum) * 100.0 : 0.0;
                    [$overallGl] = $anyFail ? ['F', 0.0] : ($subCnt > 0 ? $calcGrade($overallPct) : ['—', 0.0]);
                    $students[] = [
                        'id' => $sid,
                        'student_id' => (string) ($sr['student_id'] ?? ''),
                        'roll_no' => (string) ($sr['roll_no'] ?? ''),
                        'name_en' => (string) ($sr['name_en'] ?? ''),
                        'marks' => $sm,
                        'grand_total' => $grand,
                        'total_marks' => $grand,
                        'gpa' => $subCnt > 0 ? $avgGpa : null,
                        'grade' => $overallGl,
                        'passed' => $subCnt > 0 && !$anyFail,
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
        api_admin_require_access($pdo, $auth, 'result', 'result_students_report_card');
        $branchId = self::branchId($auth);
        $studentRaw = trim((string) ($_GET['student_id'] ?? ''));
        $termId = (int) ($_GET['term_id'] ?? 0);

        if ($studentRaw === '') {
            api_err('student_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $studentId = ctype_digit($studentRaw) ? (int) $studentRaw : 0;

        try {
            $sw = ['(s.id = ? OR s.student_id = ?)'];
            $sp = [$studentId, $studentRaw];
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
            $studentId = (int) $stu['id'];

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

                    $totOb = round((float) ($res['total_obtained'] ?? 0), 2);
                    $summary = [
                        'gpa' => !empty($res['overall_fail']) ? 0.0 : round((float) ($res['overall_gpa'] ?? 0), 2),
                        'grade' => (string) ($res['overall_gl'] ?? 'F'),
                        'percentage' => round((float) ($res['percentage'] ?? 0), 2),
                        'passed' => empty($res['overall_fail']),
                        'total_obtained' => $totOb,
                        'total_marks' => $totOb,
                        'total_full' => round((float) ($res['total_full'] ?? 0), 2),
                        'merit_position' => null,
                    ];
                    foreach (($res['rows'] ?? []) as $sr) {
                        $obVal = (float) ($sr['obtained'] ?? $sr['total'] ?? 0);
                        $subjects[] = [
                            'subject_name' => (string) ($sr['subject_name'] ?? $sr['name'] ?? ''),
                            'full_marks' => (float) ($sr['full'] ?? $sr['full_mark'] ?? 0),
                            'obtained' => $obVal,
                            'obtained_marks' => $obVal,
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
        api_admin_require_access($pdo, $auth, 'result', 'result_students_merit_list');
        $branchId = self::branchId($auth);
        $classId = (int) ($_GET['class_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $sessionId = (int) ($_GET['session_id'] ?? 0) ?: self::currentSessionId($pdo);

        $items = [];
        if ($classId > 0 && $termId > 0) {
            try {
                $gSt = $pdo->prepare('SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC');
                $gSt->execute([$sessionId]);
                $bands = $gSt->fetchAll(PDO::FETCH_ASSOC);
                $calcGrade = static function (float $pct) use ($bands): array {
                    foreach ($bands as $b) {
                        if ($pct >= (float) $b['mark_from'] && $pct <= (float) $b['mark_to'] + 0.99) {
                            return [(string) $b['grade_letter'], (float) $b['gpa']];
                        }
                    }
                    if ($pct >= 80) return ['A+', 5.0];
                    if ($pct >= 70) return ['A', 4.0];
                    if ($pct >= 60) return ['A-', 3.5];
                    if ($pct >= 50) return ['B', 3.0];
                    if ($pct >= 40) return ['C', 2.0];
                    if ($pct >= 33) return ['D', 1.0];
                    return ['F', 0.0];
                };

                $subSt = $pdo->prepare("SELECT id, COALESCE(full_marks, 100) AS full_marks FROM academic_subjects WHERE class_id = ? AND status = 'Active'");
                $subSt->execute([$classId]);
                $fullMap = [];
                foreach ($subSt->fetchAll(PDO::FETCH_ASSOC) as $sb) {
                    $fullMap[(int) $sb['id']] = max(1.0, (float) $sb['full_marks']);
                }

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
                    "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, COALESCE(asec.section_name, '') AS section_name
                     FROM students s
                     LEFT JOIN academic_sections asec ON asec.id = s.section_id
                     WHERE " . implode(' AND ', $sw) . ' LIMIT 250'
                );
                $st->execute($sp);
                $stuRows = $st->fetchAll(PDO::FETCH_ASSOC);

                $mSt = $pdo->prepare('SELECT student_id, subject_id, SUM(marks_obtained) AS total FROM exam_marks WHERE term_id = ? AND class_id = ? GROUP BY student_id, subject_id');
                $mSt->execute([$termId, $classId]);
                $marksByStu = [];
                foreach ($mSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    $marksByStu[(int) $mr['student_id']][(int) $mr['subject_id']] = (float) $mr['total'];
                }

                $scored = [];
                foreach ($stuRows as $r) {
                    $sid = (int) $r['id'];
                    $sm = $marksByStu[$sid] ?? [];
                    if (!$sm) {
                        continue;
                    }
                    $tot = round(array_sum($sm), 2);
                    $gpaSum = 0.0;
                    $fullSum = 0.0;
                    $anyFail = false;
                    foreach ($sm as $subId => $ob) {
                        $fm = $fullMap[(int) $subId] ?? 100.0;
                        $fullSum += $fm;
                        [$gl, $gp] = $calcGrade(($ob / $fm) * 100.0);
                        if ($gl === 'F' || $gp <= 0.0) {
                            $anyFail = true;
                        }
                        $gpaSum += $gp;
                    }
                    $gpa = $anyFail ? 0.0 : round($gpaSum / count($sm), 2);
                    [$grade] = $anyFail ? ['F', 0.0] : $calcGrade($fullSum > 0 ? ($tot / $fullSum) * 100.0 : 0.0);
                    $scored[] = [
                        'id' => $sid,
                        'student_id' => (string) ($r['student_id'] ?? ''),
                        'roll_no' => (string) ($r['roll_no'] ?? ''),
                        'name_en' => (string) ($r['name_en'] ?? ''),
                        'name_bn' => (string) ($r['name_bn'] ?? ''),
                        'section_name' => (string) $r['section_name'],
                        'subject_count' => count($sm),
                        'total_marks' => $tot,
                        'gpa' => $gpa,
                        'grade' => $grade,
                        'passed' => !$anyFail,
                    ];
                }
                usort($scored, static function (array $a, array $b): int {
                    if ($a['passed'] !== $b['passed']) {
                        return $a['passed'] ? -1 : 1;
                    }
                    if ($a['gpa'] !== $b['gpa']) {
                        return $b['gpa'] <=> $a['gpa'];
                    }
                    if ($a['total_marks'] !== $b['total_marks']) {
                        return $b['total_marks'] <=> $a['total_marks'];
                    }
                    return (int) $a['roll_no'] <=> (int) $b['roll_no'];
                });
                $pos = 1;
                foreach ($scored as $row) {
                    $row['merit_position'] = $row['passed'] ? $pos++ : null;
                    $items[] = $row;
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
        api_admin_require_access($pdo, $auth, 'result', 'exam_duty_plan');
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
            if ($termId <= 0) {
                $tQ = $pdo->prepare("SELECT id FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC LIMIT 1");
                $tQ->execute([$sessionId]);
                $termId = (int) ($tQ->fetchColumn() ?: 0);
            }
            $partId = (int) ($body['part_id'] ?? 0);
            $employeeId = (int) ($body['employee_id'] ?? 0);
            if ($employeeId <= 0 && !empty($body['teacher_name'])) {
                $eQ = $pdo->prepare('SELECT id FROM employees WHERE name LIKE ? LIMIT 1');
                $eQ->execute(['%' . trim((string) $body['teacher_name']) . '%']);
                $employeeId = (int) ($eQ->fetchColumn() ?: 0);
            }
            $examDate = trim((string) ($body['exam_date'] ?? ''));
            $startTime = trim((string) ($body['start_time'] ?? '10:00:00'));
            $endTime = trim((string) ($body['end_time'] ?? '13:00:00'));
            $roomNo = mb_substr(trim((string) ($body['room_no'] ?? '')), 0, 80);
            $classId = (int) ($body['class_id'] ?? 0) ?: null;
            $subjectId = (int) ($body['subject_id'] ?? 0) ?: null;
            $dutyRole = mb_substr(trim((string) ($body['duty_role'] ?? 'Invigilator')), 0, 60);
            $remarks = mb_substr(trim((string) ($body['remarks'] ?? '')), 0, 255);

            if ($termId <= 0 || $employeeId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate) || $roomNo === '') {
                api_err('শিক্ষক, তারিখ (YYYY-MM-DD) ও রুম নম্বর আবশ্যক।', 422, 'VALIDATION_ERROR');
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
        $terms = [];
        $teachers = [];
        try {
            $sessionId = self::currentSessionId($pdo);
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
            $tSt->execute([$sessionId]);
            $terms = $tSt->fetchAll(PDO::FETCH_ASSOC);
            $teachers = $pdo->query("SELECT id, name, employee_id FROM employees WHERE type = 'Teachers' AND status = 'Active' ORDER BY name ASC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC);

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
                    'teacher_name' => (string) $r['employee_name'],
                    'term_name' => (string) $r['term_name'],
                    'class_name' => (string) $r['class_name'],
                    'subject_name' => (string) $r['subject_name'],
                    'remarks' => (string) ($r['remarks'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['terms' => $terms, 'teachers' => $teachers, 'items' => $items]);
    }

    public static function examTermPublish(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'result', 'result_exam_terms');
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
        api_admin_require_access($pdo, $auth, 'academic', 'academic_class');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $actionRaw = strtolower(trim((string) ($body['action'] ?? '')));
            $actionMap = [
                'add_holiday' => 'holiday',
                'add_session' => 'session',
                'add_class' => 'class',
                'add_section' => 'section',
                'add_subject' => 'subject',
            ];
            $entity = strtolower(trim((string) ($body['entity'] ?? $body['type'] ?? ($actionMap[$actionRaw] ?? ''))));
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
                    $name = mb_substr(trim((string) ($body['holiday_name'] ?? $body['title'] ?? $body['name'] ?? '')), 0, 150);
                    $start = trim((string) ($body['start_date'] ?? $body['holiday_date'] ?? ''));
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
            foreach ($pdo->query("SELECT id, holiday_name, start_date, end_date, holiday_type, remarks FROM academic_holidays WHERE status = 'Active' ORDER BY start_date DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC) as $hr) {
                $hr['title'] = (string) ($hr['holiday_name'] ?? '');
                $hr['holiday_date'] = (string) ($hr['start_date'] ?? '');
                $holidays[] = $hr;
            }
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
        api_admin_require_access($pdo, $auth, 'routine', 'routine_general');
        $branchId = self::branchId($auth);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'create')));
            if ($action === 'delete') {
                $rid = (int) ($body['id'] ?? 0);
                if ($rid <= 0) {
                    api_err('সঠিক routine id দিন।', 422, 'VALIDATION_ERROR');
                }
                if ($branchId > 0) {
                    $pdo->prepare("UPDATE routines SET status = 'Inactive' WHERE id = ? AND (branch_id = ? OR branch_id IS NULL)")->execute([$rid, $branchId]);
                } else {
                    $pdo->prepare("UPDATE routines SET status = 'Inactive' WHERE id = ?")->execute([$rid]);
                }
                api_ok(['id' => $rid], 'রুটিন মুছে ফেলা হয়েছে');
            }

            $classId = (int) ($body['class_id'] ?? 0);
            $shiftId = (int) ($body['shift_id'] ?? 0) ?: null;
            $sectionId = (int) ($body['section_id'] ?? 0);
            $hasBreak = !empty($body['has_break']) ? 1 : 0;
            $subjectId = $hasBreak ? 0 : (int) ($body['subject_id'] ?? 0);
            $teacherId = $hasBreak ? 0 : (int) ($body['teacher_id'] ?? 0);
            $daysInput = $body['routine_days'] ?? $body['day_name'] ?? 'Saturday';
            if (is_array($daysInput)) {
                $daysStr = implode(',', array_values(array_filter(array_map('trim', $daysInput))));
            } else {
                $daysStr = trim((string) $daysInput);
            }
            if ($daysStr === '') {
                $daysStr = 'Saturday';
            }
            $start = trim((string) ($body['start_time'] ?? '09:00:00'));
            $end = trim((string) ($body['end_time'] ?? '09:45:00'));
            if (strlen($start) === 5) {
                $start .= ':00';
            }
            if (strlen($end) === 5) {
                $end .= ':00';
            }

            if ($classId <= 0) {
                api_err('শ্রেণি নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
            }
            if (!$hasBreak && $subjectId <= 0) {
                api_err('বিষয় নির্বাচন করুন অথবা বিরতি (Break) চালু করুন।', 422, 'VALIDATION_ERROR');
            }
            if ($sectionId <= 0) {
                $sQ = $pdo->prepare("SELECT id FROM academic_sections WHERE class_id = ? AND status = 'Active' ORDER BY id ASC LIMIT 1");
                $sQ->execute([$classId]);
                $sectionId = (int) ($sQ->fetchColumn() ?: 0);
            }
            if (!$hasBreak && $teacherId <= 0) {
                $teacherId = (int) ($pdo->query("SELECT id FROM employees WHERE type = 'Teachers' AND status = 'Active' ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 0);
            }

            if ($action === 'update' && !empty($body['id'])) {
                $rid = (int) $body['id'];
                $brSql = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
                $brTail = $branchId > 0 ? [$rid, $branchId] : [$rid];
                try {
                    $pdo->prepare(
                        'UPDATE routines SET class_id = ?, shift_id = ?, section_id = ?, subject_id = ?, teacher_id = ?, routine_days = ?, start_time = ?, end_time = ?, has_break = ? WHERE id = ?' . $brSql
                    )->execute(array_merge([$classId, $shiftId, $sectionId, $subjectId, $teacherId, mb_substr($daysStr, 0, 120), $start, $end, $hasBreak], $brTail));
                } catch (Throwable $eUp) {
                    $pdo->prepare(
                        'UPDATE routines SET class_id = ?, section_id = ?, subject_id = ?, teacher_id = ?, routine_days = ?, start_time = ?, end_time = ?, has_break = ? WHERE id = ?' . $brSql
                    )->execute(array_merge([$classId, $sectionId, $subjectId, $teacherId, mb_substr($daysStr, 0, 120), $start, $end, $hasBreak], $brTail));
                }
                api_ok(['id' => $rid], 'রুটিন আপডেট হয়েছে');
            }

            try {
                $pdo->prepare(
                    "INSERT INTO routines (branch_id, class_id, shift_id, section_id, subject_id, teacher_id, routine_days, start_time, end_time, has_break, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                )->execute([$branchId > 0 ? $branchId : null, $classId, $shiftId, $sectionId, $subjectId, $teacherId, mb_substr($daysStr, 0, 120), $start, $end, $hasBreak]);
            } catch (Throwable $eIns) {
                $pdo->prepare(
                    "INSERT INTO routines (branch_id, class_id, section_id, subject_id, teacher_id, routine_days, start_time, end_time, has_break, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
                )->execute([$branchId > 0 ? $branchId : null, $classId, $sectionId, $subjectId, $teacherId, mb_substr($daysStr, 0, 120), $start, $end, $hasBreak]);
            }
            api_ok(['id' => (int) $pdo->lastInsertId()], 'রুটিন যুক্ত হয়েছে', 201);
        }

        $classId = (int) ($_GET['class_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $dayFilter = trim((string) ($_GET['day'] ?? ''));

        $classes = [];
        $shifts = [];
        $sections = [];
        $subjects = [];
        $teachers = [];
        $institute = ['name' => (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP'), 'address' => '', 'phone' => '', 'logo_url' => null];
        $weekDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $days = array_fill_keys($weekDays, []);
        $items = [];

        try {
            $ir = $pdo->query('SELECT institute_name, address, phone_number, logo_path FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($ir) {
                $institute['name'] = (string) ($ir['institute_name'] ?? $institute['name']);
                $institute['address'] = (string) ($ir['address'] ?? '');
                $institute['phone'] = (string) ($ir['phone_number'] ?? '');
                $institute['logo_url'] = api_abs_url($ir['logo_path'] ?? null);
            }
        } catch (Throwable $e) {
        }

        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            try {
                $shifts = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $eSh) {
            }
            $sections = $pdo->query("SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $subjects = $pdo->query("SELECT id, class_id, subject_name, COALESCE(religion, '') AS religion FROM academic_subjects WHERE status = 'Active' ORDER BY sort_order ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($pdo->query("SELECT id, name, photo_path FROM employees WHERE type = 'Teachers' AND status = 'Active' ORDER BY name ASC LIMIT 150")->fetchAll(PDO::FETCH_ASSOC) as $tr) {
                $teachers[] = [
                    'id' => (int) $tr['id'],
                    'name' => (string) $tr['name'],
                    'photo_url' => api_photo_url($tr['photo_path'] ?? null),
                ];
            }

            $w = ["r.status = 'Active'"];
            $p = [];
            if ($classId > 0) {
                $w[] = 'r.class_id = ?';
                $p[] = $classId;
            }
            if ($shiftId > 0) {
                $w[] = '(r.shift_id = ? OR r.shift_id IS NULL OR r.shift_id = 0)';
                $p[] = $shiftId;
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
                "SELECT r.id, r.class_id, r.shift_id, r.section_id, r.subject_id, r.teacher_id,
                        r.routine_days, r.start_time, r.end_time, r.has_break,
                        COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(ash.shift_name, '') AS shift_name,
                        COALESCE(asec.section_name, '') AS section_name,
                        COALESCE(sub.subject_name, '') AS subject_name,
                        COALESCE(sub.religion, '') AS subject_religion,
                        COALESCE(e.name, '') AS teacher_name,
                        e.photo_path AS teacher_photo_path
                 FROM routines r
                 LEFT JOIN academic_classes ac ON ac.id = r.class_id
                 LEFT JOIN academic_shifts ash ON ash.id = r.shift_id
                 LEFT JOIN academic_sections asec ON asec.id = r.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 LEFT JOIN employees e ON e.id = r.teacher_id
                 WHERE " . implode(' AND ', $w) . '
                 ORDER BY r.start_time ASC, r.id ASC LIMIT 400'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $rDaysArr = array_values(array_filter(array_map('trim', explode(',', (string) ($r['routine_days'] ?? '')))));
                if ($dayFilter !== '' && $dayFilter !== 'All' && !in_array($dayFilter, $rDaysArr, true)) {
                    continue;
                }
                $st24 = $r['start_time'] ? substr((string) $r['start_time'], 0, 5) : '99:99';
                $en24 = $r['end_time'] ? substr((string) $r['end_time'], 0, 5) : '';
                $row = [
                    'id' => (int) $r['id'],
                    'class_id' => (int) ($r['class_id'] ?? 0),
                    'shift_id' => !empty($r['shift_id']) ? (int) $r['shift_id'] : 0,
                    'section_id' => (int) ($r['section_id'] ?? 0),
                    'subject_id' => (int) ($r['subject_id'] ?? 0),
                    'teacher_id' => (int) ($r['teacher_id'] ?? 0),
                    'class_name' => (string) $r['class_name'],
                    'shift_name' => (string) $r['shift_name'],
                    'section_name' => (string) $r['section_name'],
                    'subject_name' => (string) $r['subject_name'],
                    'subject_religion' => (string) ($r['subject_religion'] ?? ''),
                    'teacher_name' => (string) $r['teacher_name'],
                    'teacher_photo_url' => api_photo_url($r['teacher_photo_path'] ?? null),
                    'routine_days' => (string) ($r['routine_days'] ?? ''),
                    'day_name' => $dayFilter !== '' && $dayFilter !== 'All' ? $dayFilter : (string) ($r['routine_days'] ?? ''),
                    'room_no' => '',
                    'start_time' => $r['start_time'] ? date('h:i A', strtotime((string) $r['start_time'])) : '',
                    'end_time' => $r['end_time'] ? date('h:i A', strtotime((string) $r['end_time'])) : '',
                    'start_time_24' => $st24 === '99:99' ? '' : $st24,
                    'end_time_24' => $en24,
                    'has_break' => !empty($r['has_break']),
                ];
                $items[] = $row;
                foreach ($rDaysArr as $d) {
                    if (isset($days[$d])) {
                        $days[$d][] = $row;
                    }
                }
            }
            // Sort each day chronologically by raw 24h start_time
            foreach ($weekDays as $wd) {
                usort($days[$wd], static function (array $a, array $b): int {
                    $ta = $a['start_time_24'] !== '' ? $a['start_time_24'] : '99:99';
                    $tb = $b['start_time_24'] !== '' ? $b['start_time_24'] : '99:99';
                    return strcmp($ta, $tb) ?: ((int) $a['id'] <=> (int) $b['id']);
                });
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'institute' => $institute,
            'classes' => $classes,
            'shifts' => $shifts,
            'sections' => $sections,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'today' => date('l'),
            'days' => $days,
            'items' => $items,
        ]);
    }

    public static function marksEntry(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'result', 'result_marks_entry_subject');
        $branchId = self::branchId($auth);
        $sessionId = self::currentSessionId($pdo);
        require_once __DIR__ . '/../../../config/report_card_helpers.php';

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $classId = (int) ($body['class_id'] ?? 0);
            $termId = (int) ($body['term_id'] ?? 0);
            $partId = (int) ($body['part_id'] ?? 0);
            $subjectId = (int) ($body['subject_id'] ?? 0);
            $marks = is_array($body['marks'] ?? null) ? $body['marks'] : [];
            if (!$classId || !$termId || !$partId || !$subjectId) {
                api_err('Class, Term, Part ও Subject নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
            }
            if (rc_is_result_locked($pdo, $sessionId, $classId, $termId)) {
                api_err('এই Class ও Term-এর রেজাল্ট Lock করা আছে।', 423, 'RESULT_LOCKED');
            }
            $fmSt = $pdo->prepare("SELECT full_mark_exam FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND part_id=? AND subject_id=? AND status='Active' ORDER BY id DESC LIMIT 1");
            $fmSt->execute([$classId, $termId, $partId, $subjectId]);
            $fullMark = (float) ($fmSt->fetchColumn() ?: 100.0);

            $up = $pdo->prepare(
                "INSERT INTO exam_marks (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained)"
            );
            $sQ = $pdo->prepare('SELECT shift_id, section_id FROM students WHERE id = ? LIMIT 1');
            $saved = 0;
            $pdo->beginTransaction();
            try {
                foreach ($marks as $sidRaw => $val) {
                    $sid = (int) $sidRaw;
                    if ($sid <= 0) {
                        continue;
                    }
                    $sQ->execute([$sid]);
                    $sRow = $sQ->fetch(PDO::FETCH_ASSOC);
                    if (!$sRow) {
                        continue;
                    }
                    $strVal = trim((string) ($val ?? ''));
                    if ($strVal === '') {
                        $up->execute([$sessionId, $termId, $partId, $subjectId, $classId, (int) ($sRow['shift_id'] ?? 0), (int) ($sRow['section_id'] ?? 0), $sid, null]);
                        $saved++;
                    } elseif (is_numeric($strVal) && (float) $strVal >= 0 && (float) $strVal <= $fullMark) {
                        $up->execute([$sessionId, $termId, $partId, $subjectId, $classId, (int) ($sRow['shift_id'] ?? 0), (int) ($sRow['section_id'] ?? 0), $sid, (float) $strVal]);
                        $saved++;
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_err('নম্বর সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
            api_ok(['saved_count' => $saved, 'full_mark' => $fullMark], "{$saved} জন শিক্ষার্থীর নম্বর সংরক্ষিত হয়েছে");
        }

        $classes = [];
        $terms = [];
        $parts = [];
        $subjects = [];
        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
            $tSt->execute([$sessionId]);
            $terms = $tSt->fetchAll(PDO::FETCH_ASSOC);
            $pSt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
            $pSt->execute([$sessionId]);
            $parts = $pSt->fetchAll(PDO::FETCH_ASSOC);
            $subjects = $pdo->query("SELECT id, class_id, subject_name FROM academic_subjects WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $classId = (int) ($_GET['class_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $partId = (int) ($_GET['part_id'] ?? 0);
        $subjectId = (int) ($_GET['subject_id'] ?? 0);
        $students = [];
        $fullMark = 100.0;
        $locked = false;

        if ($classId > 0 && $termId > 0 && $partId > 0 && $subjectId > 0) {
            try {
                $locked = rc_is_result_locked($pdo, $sessionId, $classId, $termId);
                $fmSt = $pdo->prepare("SELECT full_mark_exam FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND part_id=? AND subject_id=? AND status='Active' ORDER BY id DESC LIMIT 1");
                $fmSt->execute([$classId, $termId, $partId, $subjectId]);
                $fm = (float) ($fmSt->fetchColumn() ?: 0);
                if ($fm > 0) {
                    $fullMark = $fm;
                }
                $sw = ['class_id = ?', "status = 'Active'", 'COALESCE(is_current, 1) = 1'];
                $sp = [$classId];
                if ($branchId > 0) {
                    $sw[] = '(branch_id IS NULL OR branch_id = ?)';
                    $sp[] = $branchId;
                }
                $sSt = $pdo->prepare('SELECT id, student_id, roll_no, name_en FROM students WHERE ' . implode(' AND ', $sw) . ' ORDER BY CAST(roll_no AS UNSIGNED) ASC, id ASC LIMIT 200');
                $sSt->execute($sp);
                $mkMap = [];
                $mSt = $pdo->prepare('SELECT student_id, marks_obtained FROM exam_marks WHERE term_id=? AND part_id=? AND subject_id=? AND class_id=?');
                $mSt->execute([$termId, $partId, $subjectId, $classId]);
                foreach ($mSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                    $mkMap[(int) $mr['student_id']] = $mr['marks_obtained'];
                }
                foreach ($sSt->fetchAll(PDO::FETCH_ASSOC) as $s) {
                    $id = (int) $s['id'];
                    $students[] = [
                        'id' => $id,
                        'student_id' => (string) ($s['student_id'] ?? ''),
                        'roll_no' => (string) ($s['roll_no'] ?? ''),
                        'name_en' => (string) ($s['name_en'] ?? ''),
                        'marks_obtained' => isset($mkMap[$id]) && $mkMap[$id] !== null ? (float) $mkMap[$id] : null,
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        api_ok([
            'classes' => $classes,
            'terms' => $terms,
            'parts' => $parts,
            'subjects' => $subjects,
            'full_mark' => $fullMark,
            'locked' => $locked,
            'students' => $students,
        ]);
    }

    public static function elearning(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'elearning', 'homework');
        $branchId = self::branchId($auth);
        $actorName = self::actorName($auth);
        $admin = $auth['admin'] ?? [];
        $adminTicketBase = [
            'is_super_admin' => !empty($admin['is_super_admin']),
            'username' => (string) ($admin['username'] ?? ''),
            'branch_id' => $branchId > 0 ? $branchId : (!empty($admin['branch_id']) ? (int) $admin['branch_id'] : null),
        ];
        $adminUid = (int) ($admin['id'] ?? 0);
        require_once __DIR__ . '/../../../config/recorded_class_helpers.php';
        require_once __DIR__ . '/../../../config/lesson_plan_helpers.php';
        require_once __DIR__ . '/../../../config/branch_scope.php';
        try {
            rc_ensure_schema($pdo);
        } catch (Throwable $e) {
        }
        try {
            lp_ensure_tables($pdo);
        } catch (Throwable $e) {
        }
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS elearning_homework (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    class_id INT NOT NULL,
                    section_id INT NULL,
                    subject_id INT NOT NULL,
                    teacher_id INT NULL,
                    title VARCHAR(200) NOT NULL,
                    description TEXT NULL,
                    attachment_path VARCHAR(255) NULL,
                    deadline DATETIME NULL,
                    status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            branch_ensure_column($pdo, 'elearning_homework');
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS elearning_homework_submissions (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    homework_id INT NOT NULL,
                    student_id INT NOT NULL,
                    submission_text TEXT NULL,
                    attachment_path VARCHAR(255) NULL,
                    submitted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    marks DECIMAL(5,2) NULL,
                    feedback TEXT NULL,
                    status ENUM('Submitted','Checked') NOT NULL DEFAULT 'Submitted',
                    UNIQUE KEY uniq_submission (homework_id, student_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS elearning_live_classes (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    class_id INT NOT NULL,
                    section_id INT NULL,
                    subject_id INT NOT NULL,
                    teacher_id INT NULL,
                    title VARCHAR(200) NOT NULL,
                    description TEXT NULL,
                    scheduled_at DATETIME NOT NULL,
                    duration_minutes INT NOT NULL DEFAULT 40,
                    room_id VARCHAR(255) NULL,
                    room_error VARCHAR(500) NULL,
                    status ENUM('Scheduled','Live','Ended','Cancelled') NOT NULL DEFAULT 'Scheduled',
                    branch_id INT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            branch_ensure_column($pdo, 'elearning_live_classes');
        } catch (Throwable $e) {
        }

        $parseLiveMeta = static function (string $rawDesc): array {
            $d = trim($rawDesc);
            $plat = '100ms';
            $mUrl = null;
            if (preg_match('/^\[([^\]]+)\]\s*(https?:\/\/\S+)(?:\r?\n(.*))?$/s', $d, $m)) {
                $plat = trim($m[1]) ?: '100ms';
                $mUrl = trim($m[2]);
                $d = trim((string) ($m[3] ?? ''));
            } elseif (preg_match('/^(https?:\/\/\S+)(?:\r?\n(.*))?$/s', $d, $m)) {
                $mUrl = trim($m[1]);
                $d = trim((string) ($m[2] ?? ''));
            } elseif (preg_match('#https?://[^\s]+#i', $d, $um)) {
                $mUrl = $um[0];
            }
            return ['platform' => $plat, 'meeting_url' => $mUrl, 'clean_description' => $d];
        };

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($_POST['action'] ?? $body['action'] ?? '')));
            $id = (int) ($_POST['id'] ?? $body['id'] ?? 0);
            try {
                $bwAct = $branchId > 0 ? ' AND (branch_id IS NULL OR branch_id = ?)' : '';

                // Lesson Plans: Approve / Reject / Create / Update / Delete
                if (in_array($action, ['approve_lesson_plan', 'reject_lesson_plan'], true) && $id > 0) {
                    $st = $action === 'approve_lesson_plan' ? 'Approved' : 'Rejected';
                    $remarks = mb_substr(trim((string) ($body['remarks'] ?? '')), 0, 500);
                    try {
                        $params = [$st, $remarks !== '' ? $remarks : null, $actorName, $id];
                        if ($branchId > 0) { $params[] = $branchId; }
                        $pdo->prepare("UPDATE elearning_lesson_plans SET status = ?, admin_remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?{$bwAct}")
                            ->execute($params);
                    } catch (Throwable $eC) {
                        $params = $branchId > 0 ? [$st, $id, $branchId] : [$st, $id];
                        $pdo->prepare("UPDATE elearning_lesson_plans SET status = ? WHERE id = ?{$bwAct}")->execute($params);
                    }
                    api_ok(['id' => $id, 'status' => $st], $st === 'Approved' ? 'লেসন প্ল্যান অনুমোদিত হয়েছে' : 'লেসন প্ল্যান প্রত্যাখ্যান করা হয়েছে');
                }
                if (in_array($action, ['create_lesson_plan', 'update_lesson_plan'], true)) {
                    $classId = (int) ($body['class_id'] ?? 0);
                    $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
                    $subjectId = (int) ($body['subject_id'] ?? 0);
                    $teacherId = (int) ($body['teacher_id'] ?? 0) ?: null;
                    $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 200);
                    $chapter = mb_substr(trim((string) ($body['chapter'] ?? '')), 0, 200);
                    $dateRaw = trim((string) ($body['lesson_date'] ?? ''));
                    $lessonDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateRaw) ? $dateRaw : null;
                    $duration = (int) ($body['duration_minutes'] ?? 0) ?: null;
                    $objectives = mb_substr(trim((string) ($body['objectives'] ?? '')), 0, 5000);
                    $methods = mb_substr(trim((string) ($body['methods'] ?? '')), 0, 5000);
                    $materials = mb_substr(trim((string) ($body['materials'] ?? '')), 0, 5000);
                    $activities = mb_substr(trim((string) ($body['activities'] ?? '')), 0, 5000);
                    $assessment = mb_substr(trim((string) ($body['assessment'] ?? '')), 0, 5000);
                    $homeworkTxt = mb_substr(trim((string) ($body['homework'] ?? '')), 0, 5000);
                    if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                        api_err('শ্রেণি, বিষয় ও শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    if ($action === 'update_lesson_plan' && $id > 0) {
                        $params = [$classId, $sectionId, $subjectId, $teacherId, $title, $chapter !== '' ? $chapter : null, $lessonDate, $duration, $objectives, $methods, $materials, $activities, $assessment, $homeworkTxt, $id];
                        if ($branchId > 0) { $params[] = $branchId; }
                        $pdo->prepare(
                            "UPDATE elearning_lesson_plans
                             SET class_id = ?, section_id = ?, subject_id = ?, teacher_id = ?, title = ?, chapter = ?, lesson_date = ?, duration_minutes = ?,
                                 objectives = ?, methods = ?, materials = ?, activities = ?, assessment = ?, homework = ?
                             WHERE id = ?{$bwAct}"
                        )->execute($params);
                        api_ok(['id' => $id], 'লেসন প্ল্যান আপডেট হয়েছে');
                    }
                    $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0) ?: null;
                    $pdo->prepare(
                        "INSERT INTO elearning_lesson_plans
                         (branch_id, session_id, class_id, section_id, subject_id, teacher_id, title, chapter, lesson_date, duration_minutes,
                          objectives, methods, materials, activities, assessment, homework, status, reviewed_by, reviewed_at, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Approved', ?, NOW(), ?)"
                    )->execute([
                        $branchId > 0 ? $branchId : null, $sessionId, $classId, $sectionId, $subjectId, $teacherId, $title,
                        $chapter !== '' ? $chapter : null, $lessonDate, $duration,
                        $objectives, $methods, $materials, $activities, $assessment, $homeworkTxt, $actorName, $actorName,
                    ]);
                    api_ok(['id' => (int) $pdo->lastInsertId(), 'status' => 'Approved'], 'লেসন প্ল্যান যুক্ত ও অনুমোদিত হয়েছে', 201);
                }
                if ($action === 'delete_lesson_plan' && $id > 0) {
                    $params = $branchId > 0 ? [$id, $branchId] : [$id];
                    $pdo->prepare("DELETE FROM elearning_lesson_plans WHERE id = ?{$bwAct}")->execute($params);
                    api_ok(['id' => $id], 'লেসন প্ল্যান মুছে ফেলা হয়েছে');
                }

                // Homework: Create / Update / Delete / Grade Submission
                if ($action === 'delete_homework' && $id > 0) {
                    $params = $branchId > 0 ? [$id, $branchId] : [$id];
                    $pdo->prepare("DELETE FROM elearning_homework WHERE id = ?{$bwAct}")->execute($params);
                    api_ok(['id' => $id], 'হোমওয়ার্ক মুছে ফেলা হয়েছে');
                }
                if ($action === 'grade_submission') {
                    $subId = (int) ($body['submission_id'] ?? 0);
                    $marks = isset($body['marks']) && $body['marks'] !== '' ? (float) $body['marks'] : null;
                    $feedback = mb_substr(trim((string) ($body['feedback'] ?? '')), 0, 1000);
                    if ($subId <= 0) {
                        api_err('সাবমিশন আইডি আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $chk = $pdo->prepare('SELECT s.id, h.branch_id FROM elearning_homework_submissions s JOIN elearning_homework h ON h.id = s.homework_id WHERE s.id = ? LIMIT 1');
                    $chk->execute([$subId]);
                    $sRow = $chk->fetch(PDO::FETCH_ASSOC);
                    if (!$sRow || ($branchId > 0 && !empty($sRow['branch_id']) && (int) $sRow['branch_id'] !== $branchId)) {
                        api_err('এই সাবমিশন মূল্যায়নের অনুমতি নেই।', 403, 'FORBIDDEN');
                    }
                    $pdo->prepare("UPDATE elearning_homework_submissions SET marks = ?, feedback = ?, status = 'Checked' WHERE id = ?")
                        ->execute([$marks, $feedback !== '' ? $feedback : null, $subId]);
                    api_ok(['submission_id' => $subId, 'status' => 'Checked'], 'সাবমিশন মূল্যায়ন সম্পন্ন হয়েছে');
                }
                if (in_array($action, ['create_homework', 'update_homework'], true)) {
                    $classId = (int) ($_POST['class_id'] ?? $body['class_id'] ?? 0);
                    $sectionId = (int) ($_POST['section_id'] ?? $body['section_id'] ?? 0) ?: null;
                    $subjectId = (int) ($_POST['subject_id'] ?? $body['subject_id'] ?? 0);
                    $teacherId = (int) ($_POST['teacher_id'] ?? $body['teacher_id'] ?? 0) ?: null;
                    $title = mb_substr(trim((string) ($_POST['title'] ?? $body['title'] ?? '')), 0, 200);
                    $desc = trim((string) ($_POST['description'] ?? $body['description'] ?? ''));
                    $dlRaw = trim((string) ($_POST['deadline'] ?? $body['deadline'] ?? ''));
                    $dl = $dlRaw !== '' && strtotime($dlRaw) ? date('Y-m-d H:i:s', strtotime($dlRaw)) : null;
                    if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                        api_err('শ্রেণি, বিষয় ও শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $attPath = null;
                    $upload = api_extract_upload(
                        ['attachment'],
                        $body,
                        10 * 1024 * 1024,
                        ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'zip']
                    );
                    if ($upload) {
                        $saved = api_save_extracted_upload($upload, tenant_upload_abs(__DIR__ . '/../../..', 'homework'), tenant_upload_rel('homework'));
                        $attPath = $saved['rel_path'];
                    }
                    if ($action === 'update_homework' && $id > 0) {
                        $params = [$classId, $sectionId, $subjectId, $teacherId, $title, $desc, $dl, $attPath, $id];
                        if ($branchId > 0) { $params[] = $branchId; }
                        $pdo->prepare(
                            "UPDATE elearning_homework
                             SET class_id = ?, section_id = ?, subject_id = ?, teacher_id = ?, title = ?, description = ?, deadline = ?, attachment_path = COALESCE(?, attachment_path)
                             WHERE id = ?{$bwAct}"
                        )->execute($params);
                        api_ok(['id' => $id], 'হোমওয়ার্ক আপডেট হয়েছে');
                    }
                    try {
                        $pdo->prepare("INSERT INTO elearning_homework (branch_id, class_id, section_id, subject_id, teacher_id, title, description, attachment_path, deadline, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')")
                            ->execute([$branchId > 0 ? $branchId : null, $classId, $sectionId, $subjectId, $teacherId, $title, $desc, $attPath, $dl]);
                    } catch (Throwable $eHw) {
                        $pdo->prepare("INSERT INTO elearning_homework (class_id, section_id, subject_id, teacher_id, title, description, attachment_path, deadline, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active')")
                            ->execute([$classId, $sectionId, $subjectId, $teacherId, $title, $desc, $attPath, $dl]);
                    }
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'হোমওয়ার্ক যুক্ত হয়েছে', 201);
                }

                // Live Classes: Create / Update / Set Status / Delete
                if ($action === 'delete_live_class' && $id > 0) {
                    $params = $branchId > 0 ? [$id, $branchId] : [$id];
                    $pdo->prepare("DELETE FROM elearning_live_classes WHERE id = ?{$bwAct}")->execute($params);
                    api_ok(['id' => $id], 'লাইভ ক্লাস মুছে ফেলা হয়েছে');
                }
                if ($action === 'set_live_status' && $id > 0) {
                    $stVal = trim((string) ($body['status'] ?? ''));
                    if (!in_array($stVal, ['Scheduled', 'Live', 'Ended', 'Cancelled'], true)) {
                        api_err('অবৈধ স্ট্যাটাস।', 422, 'VALIDATION_ERROR');
                    }
                    $params = $branchId > 0 ? [$stVal, $id, $branchId] : [$stVal, $id];
                    $pdo->prepare("UPDATE elearning_live_classes SET status = ? WHERE id = ?{$bwAct}")->execute($params);
                    api_ok(['id' => $id, 'status' => $stVal], 'লাইভ ক্লাস স্ট্যাটাস আপডেট হয়েছে');
                }
                if (in_array($action, ['create_live_class', 'update_live_class'], true)) {
                    $classId = (int) ($body['class_id'] ?? 0);
                    $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
                    $subjectId = (int) ($body['subject_id'] ?? 0);
                    $teacherId = (int) ($body['teacher_id'] ?? 0) ?: null;
                    $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 200);
                    $desc = trim((string) ($body['description'] ?? ''));
                    $meetingUrl = trim((string) ($body['meeting_url'] ?? ''));
                    $platform = trim((string) ($body['platform'] ?? '100ms'));
                    $schedRaw = trim((string) ($body['scheduled_at'] ?? ''));
                    $schedTs = $schedRaw !== '' ? strtotime($schedRaw) : false;
                    $duration = max(10, min(240, (int) ($body['duration_minutes'] ?? 40)));
                    if ($classId <= 0 || $subjectId <= 0 || $title === '' || $schedTs === false) {
                        api_err('শ্রেণি, বিষয়, শিরোনাম ও সঠিক সময় আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $cleanDesc = $parseLiveMeta($desc)['clean_description'];
                    $desc = $meetingUrl !== ''
                        ? trim(($platform ? "[{$platform}] " : '') . $meetingUrl . ($cleanDesc !== '' ? "\n" . $cleanDesc : ''))
                        : $cleanDesc;
                    $scheduledAt = date('Y-m-d H:i:s', $schedTs);
                    if ($action === 'update_live_class' && $id > 0) {
                        $params = [$classId, $sectionId, $subjectId, $teacherId, $title, $desc !== '' ? $desc : null, $scheduledAt, $duration, $id];
                        if ($branchId > 0) { $params[] = $branchId; }
                        $pdo->prepare(
                            "UPDATE elearning_live_classes
                             SET class_id = ?, section_id = ?, subject_id = ?, teacher_id = ?, title = ?, description = ?, scheduled_at = ?, duration_minutes = ?
                             WHERE id = ?{$bwAct}"
                        )->execute($params);
                        api_ok(['id' => $id], 'লাইভ ক্লাস আপডেট হয়েছে');
                    }
                    $roomId = null;
                    $roomErr = null;
                    if ($meetingUrl === '' && is_file(__DIR__ . '/../../../config/live_class_100ms.php')) {
                        try {
                            require_once __DIR__ . '/../../../config/live_class_100ms.php';
                            lc_ensure_settings_table($pdo);
                            if (function_exists('lc_create_room')) {
                                $res = lc_create_room($pdo, ['title' => $title]);
                                if (!empty($res['room_id'])) {
                                    $roomId = (string) $res['room_id'];
                                } elseif (!empty($res['error'])) {
                                    $roomErr = mb_substr((string) $res['error'], 0, 500);
                                }
                            }
                        } catch (Throwable $eRoom) {
                            $roomErr = mb_substr($eRoom->getMessage(), 0, 500);
                        }
                    }
                    $pdo->prepare(
                        "INSERT INTO elearning_live_classes (branch_id, class_id, section_id, subject_id, teacher_id, title, description, scheduled_at, duration_minutes, room_id, room_error, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Scheduled')"
                    )->execute([$branchId > 0 ? $branchId : null, $classId, $sectionId, $subjectId, $teacherId, $title, $desc !== '' ? $desc : null, $scheduledAt, $duration, $roomId, $roomErr]);
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'লাইভ ক্লাস শিডিউল হয়েছে', 201);
                }

                // Recorded Classes: Chunk Upload / Create / Update / Toggle / Delete
                if ($action === 'upload_recorded_video_chunk') {
                    $res = rc_handle_video_chunk(__DIR__ . '/../../..', 'admin:' . $actorName, array_merge($body, $_POST), $_FILES['chunk'] ?? null);
                    if (empty($res['ok'])) {
                        api_err((string) ($res['error'] ?? 'ভিডিও আপলোড ব্যর্থ হয়েছে।'), 422, 'VIDEO_UPLOAD_ERROR');
                    }
                    api_ok($res, !empty($res['done']) ? 'ভিডিও আপলোড সম্পন্ন হয়েছে' : 'চাঙ্ক গৃহীত');
                }
                if ($action === 'delete_recorded_class' && $id > 0) {
                    $params = $branchId > 0 ? [$id, $branchId] : [$id];
                    $oldSt = $pdo->prepare("SELECT video_type, video_url FROM elearning_recorded_classes WHERE id = ?{$bwAct} LIMIT 1");
                    $oldSt->execute($params);
                    $old = $oldSt->fetch(PDO::FETCH_ASSOC);
                    $pdo->prepare("DELETE FROM elearning_recorded_classes WHERE id = ?{$bwAct}")->execute($params);
                    if ($old && ($old['video_type'] ?? '') === 'upload') {
                        rc_delete_local_video_if_unreferenced($pdo, __DIR__ . '/../../..', (string) ($old['video_url'] ?? ''));
                    }
                    api_ok(['id' => $id], 'রেকর্ডেড ক্লাস মুছে ফেলা হয়েছে');
                }
                if ($action === 'toggle_recorded_status' && $id > 0) {
                    $params = $branchId > 0 ? [$id, $branchId] : [$id];
                    $pdo->prepare("UPDATE elearning_recorded_classes SET status = IF(status = 'Active', 'Inactive', 'Active') WHERE id = ?{$bwAct}")->execute($params);
                    api_ok(['id' => $id], 'স্ট্যাটাস পরিবর্তন হয়েছে');
                }
                if (in_array($action, ['create_recorded_class', 'update_recorded_class'], true)) {
                    $classId = (int) ($body['class_id'] ?? 0);
                    $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
                    $subjectId = (int) ($body['subject_id'] ?? 0);
                    $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 200);
                    $vp = trim((string) ($body['video_path'] ?? ''));
                    $url = $vp !== '' ? $vp : trim((string) ($body['video_url'] ?? ''));
                    $desc = trim((string) ($body['description'] ?? ''));
                    $vType = strtolower(trim((string) ($body['video_type'] ?? '')));
                    if (!in_array($vType, ['youtube', 'vimeo', 'upload'], true)) {
                        $vType = str_contains(strtolower($url), 'vimeo.com') ? 'vimeo' : 'youtube';
                    }
                    if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                        api_err('শ্রেণি, বিষয় ও শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                    }
                    $old = null;
                    if ($action === 'update_recorded_class' && $id > 0) {
                        $op = $branchId > 0 ? [$id, $branchId] : [$id];
                        $oldSt = $pdo->prepare("SELECT video_type, video_url FROM elearning_recorded_classes WHERE id = ?{$bwAct} LIMIT 1");
                        $oldSt->execute($op);
                        $old = $oldSt->fetch(PDO::FETCH_ASSOC) ?: null;
                    }
                    if ($vType === 'upload') {
                        $cleanRel = ltrim(str_replace('\\', '/', $url), '/');
                        if ($cleanRel === '' && $old && ($old['video_type'] ?? '') === 'upload') {
                            $cleanRel = (string) ($old['video_url'] ?? '');
                        }
                        if (rc_resolve_local_abs(__DIR__ . '/../../..', $cleanRel) === null) {
                            api_err('আপলোডকৃত ভিডিও ফাইল পাওয়া যায়নি। আবার আপলোড করুন।', 422, 'INVALID_VIDEO_UPLOAD');
                        }
                        if (rc_video_claimed_by_other($pdo, $cleanRel, $action === 'update_recorded_class' ? $id : 0)) {
                            api_err('এই ভিডিও ফাইলটি ইতিমধ্যে অন্য ক্লাসে যুক্ত আছে।', 403, 'VIDEO_ALREADY_CLAIMED');
                        }
                        $url = $cleanRel;
                    } else {
                        if ($url === '' || rc_embed_url($url, $vType) === '') {
                            api_err('সঠিক YouTube বা Vimeo লিংক দিন।', 422, 'INVALID_VIDEO_URL');
                        }
                    }
                    if ($action === 'update_recorded_class' && $id > 0) {
                        $params = [$classId, $sectionId, $subjectId, $title, $desc, $vType, mb_substr($url, 0, 500), $id];
                        if ($branchId > 0) { $params[] = $branchId; }
                        $pdo->prepare(
                            "UPDATE elearning_recorded_classes
                             SET class_id = ?, section_id = ?, subject_id = ?, title = ?, description = ?, video_type = ?, video_url = ?
                             WHERE id = ?{$bwAct}"
                        )->execute($params);
                        if ($old && ($old['video_type'] ?? '') === 'upload' && (string) ($old['video_url'] ?? '') !== $url) {
                            rc_delete_local_video_if_unreferenced($pdo, __DIR__ . '/../../..', (string) $old['video_url']);
                        }
                        api_ok(['id' => $id], 'রেকর্ডেড ক্লাস আপডেট হয়েছে');
                    }
                    try {
                        $pdo->prepare("INSERT INTO elearning_recorded_classes (branch_id, class_id, section_id, subject_id, title, description, video_type, video_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Active')")
                            ->execute([$branchId > 0 ? $branchId : null, $classId, $sectionId, $subjectId, $title, $desc, $vType, mb_substr($url, 0, 500)]);
                    } catch (Throwable $eRc) {
                        $pdo->prepare("INSERT INTO elearning_recorded_classes (class_id, section_id, subject_id, title, description, video_type, video_url, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active')")
                            ->execute([$classId, $sectionId, $subjectId, $title, $desc, $vType, mb_substr($url, 0, 500)]);
                    }
                    api_ok(['id' => (int) $pdo->lastInsertId()], 'রেকর্ডেড ক্লাস যুক্ত হয়েছে', 201);
                }
                api_err('সঠিক action দিন।', 422, 'VALIDATION_ERROR');
            } catch (Throwable $e) {
                api_err('ই-লার্নিং আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
        }

        // Optional: fetch submissions for a specific homework
        $hwSubFor = (int) ($_GET['homework_id'] ?? 0);
        if ($hwSubFor > 0) {
            $chkHw = $pdo->prepare('SELECT id, branch_id FROM elearning_homework WHERE id = ? LIMIT 1');
            $chkHw->execute([$hwSubFor]);
            $hwRow = $chkHw->fetch(PDO::FETCH_ASSOC);
            if (!$hwRow || ($branchId > 0 && !empty($hwRow['branch_id']) && (int) $hwRow['branch_id'] !== $branchId)) {
                api_err('এই হোমওয়ার্কের সাবমিশন দেখার অনুমতি নেই।', 403, 'FORBIDDEN');
            }
            $subItems = [];
            try {
                $sSt = $pdo->prepare(
                    "SELECT s.*, st.name_en, st.student_id AS student_code, st.roll_no
                     FROM elearning_homework_submissions s
                     JOIN students st ON st.id = s.student_id
                     WHERE s.homework_id = ?
                     ORDER BY s.submitted_at DESC"
                );
                $sSt->execute([$hwSubFor]);
                foreach ($sSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                    $subItems[] = [
                        'id' => (int) $sr['id'],
                        'student_id' => (int) $sr['student_id'],
                        'student_code' => (string) ($sr['student_code'] ?? ''),
                        'roll_no' => (string) ($sr['roll_no'] ?? ''),
                        'student_name' => (string) ($sr['name_en'] ?? ''),
                        'submission_text' => (string) ($sr['submission_text'] ?? ''),
                        'attachment_url' => api_abs_url($sr['attachment_path'] ?? null),
                        'status' => (string) ($sr['status'] ?? 'Submitted'),
                        'marks' => $sr['marks'] !== null ? (float) $sr['marks'] : null,
                        'feedback' => api_str_or_null($sr['feedback'] ?? null),
                        'submitted_at' => api_str_or_null($sr['submitted_at'] ?? null),
                    ];
                }
            } catch (Throwable $e) {
            }
            api_ok(['homework_id' => $hwSubFor, 'submissions' => $subItems]);
        }

        $homeworks = [];
        $lessonPlans = [];
        $liveClasses = [];
        $recordedClasses = [];
        $classes = [];
        $sections = [];
        $subjects = [];
        $teachers = [];
        $bp = $branchId > 0 ? [$branchId] : [];
        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $secSql = "SELECT id, class_id, section_name FROM academic_sections WHERE status = 'Active'" . ($branchId > 0 ? ' AND (branch_id IS NULL OR branch_id = ?)' : '') . ' ORDER BY id ASC';
            $secSt = $pdo->prepare($secSql);
            $secSt->execute($bp);
            $sections = $secSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $sections = $pdo->query("SELECT id, class_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $subjects = $pdo->query("SELECT id, class_id, subject_name FROM academic_subjects WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $tSql = "SELECT id, name FROM employees WHERE type = 'Teachers' AND status = 'Active'" . ($branchId > 0 ? ' AND (branch_id IS NULL OR branch_id = ?)' : '') . ' ORDER BY name ASC';
            $tSt = $pdo->prepare($tSql);
            $tSt->execute($bp);
            $teachers = $tSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $teachers = $pdo->query("SELECT id, name FROM employees WHERE type = 'Teachers' AND status = 'Active' ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $hwW = $branchId > 0 ? 'WHERE (h.branch_id IS NULL OR h.branch_id = ?)' : '';
            $hwSt = $pdo->prepare(
                "SELECT h.id, h.class_id, h.section_id, h.subject_id, h.teacher_id, h.title, h.description, h.attachment_path, h.deadline, h.status,
                        COALESCE(c.class_name,'') AS class_name, COALESCE(sec.section_name,'') AS section_name,
                        COALESCE(sub.subject_name,'') AS subject_name, COALESCE(e.name,'Admin') AS teacher_name,
                        (SELECT COUNT(*) FROM elearning_homework_submissions hs WHERE hs.homework_id = h.id) AS submission_count
                 FROM elearning_homework h
                 LEFT JOIN academic_classes c ON c.id = h.class_id
                 LEFT JOIN academic_sections sec ON sec.id = h.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = h.subject_id
                 LEFT JOIN employees e ON e.id = h.teacher_id
                 {$hwW}
                 ORDER BY h.id DESC LIMIT 60"
            );
            $hwSt->execute($bp);
            foreach ($hwSt->fetchAll(PDO::FETCH_ASSOC) as $hr) {
                $hr['attachment_url'] = api_abs_url($hr['attachment_path'] ?? null);
                $hr['submission_count'] = (int) ($hr['submission_count'] ?? 0);
                unset($hr['attachment_path']);
                $homeworks[] = $hr;
            }
        } catch (Throwable $e) {
        }
        try {
            $lpW = $branchId > 0 ? 'WHERE (p.branch_id IS NULL OR p.branch_id = ?)' : '';
            $lpSt = $pdo->prepare(
                "SELECT p.id, p.class_id, p.section_id, p.subject_id, p.teacher_id, p.title, p.chapter, p.lesson_date, p.duration_minutes,
                        p.objectives, p.methods, p.materials, p.activities, p.assessment, p.homework, p.admin_remarks, p.status,
                        COALESCE(c.class_name,'') AS class_name, COALESCE(sec.section_name,'') AS section_name,
                        COALESCE(sub.subject_name,'') AS subject_name, COALESCE(e.name,'Admin') AS teacher_name
                 FROM elearning_lesson_plans p
                 LEFT JOIN academic_classes c ON c.id = p.class_id
                 LEFT JOIN academic_sections sec ON sec.id = p.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = p.subject_id
                 LEFT JOIN employees e ON e.id = p.teacher_id
                 {$lpW}
                 ORDER BY FIELD(p.status, 'Pending', 'Draft', 'Approved', 'Rejected'), p.id DESC LIMIT 60"
            );
            $lpSt->execute($bp);
            foreach ($lpSt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
                $tkt = api_issue_signed_ticket([
                    'portal' => 'admin',
                    'uid' => $adminUid,
                    'target' => 'lesson_plan_print',
                    'params' => array_merge($adminTicketBase, ['id' => (int) $lr['id']]),
                ], 600);
                $lr['print_url'] = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($tkt);
                $lessonPlans[] = $lr;
            }
        } catch (Throwable $e) {
        }
        try {
            $lcW = $branchId > 0 ? 'WHERE (lc.branch_id IS NULL OR lc.branch_id = ?)' : '';
            $lcSt = $pdo->prepare(
                "SELECT lc.id, lc.class_id, lc.section_id, lc.subject_id, lc.teacher_id, lc.title, lc.description, lc.scheduled_at, lc.duration_minutes, lc.status,
                        COALESCE(c.class_name,'') AS class_name, COALESCE(sec.section_name,'') AS section_name,
                        COALESCE(sub.subject_name,'') AS subject_name, COALESCE(e.name,'Admin') AS teacher_name
                 FROM elearning_live_classes lc
                 LEFT JOIN academic_classes c ON c.id = lc.class_id
                 LEFT JOIN academic_sections sec ON sec.id = lc.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = lc.subject_id
                 LEFT JOIN employees e ON e.id = lc.teacher_id
                 {$lcW}
                 ORDER BY FIELD(lc.status, 'Live', 'Scheduled', 'Ended', 'Cancelled'), lc.scheduled_at DESC LIMIT 60"
            );
            $lcSt->execute($bp);
            foreach ($lcSt->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $parsedMeta = $parseLiveMeta((string) ($cr['description'] ?? ''));
                $customUrl = $parsedMeta['meeting_url'];
                $tkt = api_issue_signed_ticket([
                    'portal' => 'admin',
                    'uid' => $adminUid,
                    'target' => 'live_class_host',
                    'params' => array_merge($adminTicketBase, ['id' => (int) $cr['id']]),
                ], 600);
                $cr['platform'] = $parsedMeta['platform'];
                $cr['description'] = $parsedMeta['clean_description'];
                $cr['meeting_url'] = $customUrl;
                $cr['host_url'] = $customUrl ?: (api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($tkt));
                $liveClasses[] = $cr;
            }
        } catch (Throwable $e) {
        }
        try {
            $rcW = $branchId > 0 ? 'WHERE (r.branch_id IS NULL OR r.branch_id = ?)' : '';
            $rcSt = $pdo->prepare(
                "SELECT r.id, r.class_id, r.section_id, r.subject_id, r.teacher_id, r.title, r.description, r.video_type, r.video_url, r.status,
                        COALESCE(c.class_name,'') AS class_name, COALESCE(sec.section_name,'') AS section_name,
                        COALESCE(sub.subject_name,'') AS subject_name, COALESCE(e.name,'Admin') AS teacher_name
                 FROM elearning_recorded_classes r
                 LEFT JOIN academic_classes c ON c.id = r.class_id
                 LEFT JOIN academic_sections sec ON sec.id = r.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 LEFT JOIN employees e ON e.id = r.teacher_id
                 {$rcW}
                 ORDER BY r.id DESC LIMIT 60"
            );
            $rcSt->execute($bp);
            foreach ($rcSt->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                $vType = (string) ($rr['video_type'] ?? 'youtube');
                $rawUrl = (string) ($rr['video_url'] ?? '');
                $rr['video_path'] = $rawUrl;
                $rr['video_url'] = $vType === 'upload' ? (api_abs_url($rawUrl) ?? '') : $rawUrl;
                $recordedClasses[] = $rr;
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'classes' => $classes,
            'sections' => $sections,
            'subjects' => $subjects,
            'teachers' => $teachers,
            'homeworks' => $homeworks,
            'lesson_plans' => $lessonPlans,
            'live_classes' => $liveClasses,
            'recorded_classes' => $recordedClasses,
        ]);
    }

    public static function questions(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'question_management', 'teacher_questions');
        $branchId = self::branchId($auth);
        $admin = $auth['admin'] ?? [];
        try {
            require_once __DIR__ . '/../../../config/teacher_question_helpers.php';
            tq_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $id = (int) ($body['id'] ?? 0);
            $action = strtolower(trim((string) ($body['action'] ?? '')));
            $remarks = mb_substr(trim((string) ($body['remarks'] ?? $body['admin_remarks'] ?? '')), 0, 500);
            if ($id <= 0 || !in_array($action, ['approve', 'reject', 'delete'], true)) {
                api_err('সঠিক id ও action (approve/reject/delete) দিন।', 422, 'VALIDATION_ERROR');
            }
            if ($action === 'delete') {
                $pdo->prepare('DELETE FROM teacher_question_papers WHERE id = ?')->execute([$id]);
                api_ok(['id' => $id], 'প্রশ্নপত্র মুছে ফেলা হয়েছে');
            }
            $st = $action === 'approve' ? 'Approved' : 'Rejected';
            try {
                $pdo->prepare('UPDATE teacher_question_papers SET status = ?, admin_remarks = ?, reviewed_by = ?, reviewed_at = NOW() WHERE id = ?')
                    ->execute([$st, $remarks !== '' ? $remarks : null, self::actorName($auth), $id]);
            } catch (Throwable $eQ) {
                $pdo->prepare('UPDATE teacher_question_papers SET status = ? WHERE id = ?')->execute([$st, $id]);
            }
            api_ok(['id' => $id, 'status' => $st], $st === 'Approved' ? 'প্রশ্নপত্র অনুমোদিত হয়েছে' : 'প্রশ্নপত্র প্রত্যাখ্যান করা হয়েছে');
        }

        $items = [];
        try {
            $qw = ['1=1'];
            $qp = [];
            if ($branchId > 0) {
                $qw[] = '(e.branch_id IS NULL OR e.branch_id = ?)';
                $qp[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT q.*, COALESCE(c.class_name,'') AS class_name, COALESCE(sub.subject_name,'') AS subject_name, COALESCE(e.name,'Teacher') AS teacher_name
                 FROM teacher_question_papers q
                 LEFT JOIN academic_classes c ON c.id = q.class_id
                 LEFT JOIN academic_subjects sub ON sub.id = q.subject_id
                 LEFT JOIN employees e ON e.id = q.teacher_id
                 WHERE " . implode(' AND ', $qw) . "
                 ORDER BY FIELD(q.status, 'Pending', 'Approved', 'Rejected'), q.id DESC LIMIT 80"
            );
            $st->execute($qp);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $fUrl = null;
                if (!empty($r['file_path'])) {
                    $ft = api_issue_signed_ticket([
                        'portal' => 'admin',
                        'uid' => (int) ($admin['id'] ?? 0),
                        'target' => 'question_file',
                        'params' => [
                            'id' => (int) $r['id'],
                            'username' => (string) ($admin['username'] ?? ''),
                            'is_super_admin' => !empty($admin['is_super_admin']),
                            'branch_id' => $branchId > 0 ? $branchId : null,
                        ],
                    ], 600);
                    $fUrl = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ft);
                }
                $items[] = [
                    'id' => (int) $r['id'],
                    'title' => (string) ($r['title'] ?? ''),
                    'exam_name' => (string) ($r['exam_name'] ?? ''),
                    'class_name' => (string) $r['class_name'],
                    'subject_name' => (string) $r['subject_name'],
                    'teacher_name' => (string) $r['teacher_name'],
                    'question_text' => (string) ($r['question_text'] ?? ''),
                    'file_name' => api_str_or_null($r['file_name'] ?? null),
                    'file_url' => $fUrl,
                    'admin_remarks' => api_str_or_null($r['admin_remarks'] ?? $r['remarks'] ?? null),
                    'status' => (string) ($r['status'] ?? 'Pending'),
                    'created_at' => (string) ($r['created_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }
}
