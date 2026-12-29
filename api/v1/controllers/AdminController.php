<?php
declare(strict_types=1);

class AdminController
{
    public static function dashboard(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $admin = $auth['admin'];
        $branchId = !empty($admin['branch_id']) ? (int) $admin['branch_id'] : 0;

        $instName = (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP');
        try {
            $n = $pdo->query('SELECT institute_name FROM institute_settings WHERE id = 1 LIMIT 1')->fetchColumn();
            if (is_string($n) && trim($n) !== '') {
                $instName = trim($n);
            }
        } catch (Throwable $e) {
        }

        $totalStudents = 0;
        $maleStudents = 0;
        $femaleStudents = 0;
        $pendingAdmissions = 0;
        try {
            $bwS = $branchId > 0 ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
            $bpS = $branchId > 0 ? [$branchId] : [];
            $st = $pdo->prepare("SELECT COUNT(*) AS tot, SUM(CASE WHEN LOWER(COALESCE(gender,'')) = 'male' THEN 1 ELSE 0 END) AS m, SUM(CASE WHEN LOWER(COALESCE(gender,'')) = 'female' THEN 1 ELSE 0 END) AS f FROM students WHERE status = 'Active'{$bwS}");
            $st->execute($bpS);
            $sRow = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $totalStudents = (int) ($sRow['tot'] ?? 0);
            $maleStudents = (int) ($sRow['m'] ?? 0);
            $femaleStudents = (int) ($sRow['f'] ?? 0);

            try {
                $paSt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE status = 'Pending'{$bwS}");
                $paSt->execute($bpS);
                $pendingAdmissions += (int) $paSt->fetchColumn();
            } catch (Throwable $ePa1) {
            }
            try {
                $paSt2 = $pdo->query("SELECT COUNT(*) FROM admissions WHERE status = 'Pending'");
                $pendingAdmissions += (int) ($paSt2 ? $paSt2->fetchColumn() : 0);
            } catch (Throwable $ePa2) {
            }
        } catch (Throwable $e) {
        }

        $totalTeachers = 0;
        $totalStaff = 0;
        try {
            if ($branchId > 0) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM employees WHERE type = 'Teachers' AND status = 'Active' AND (branch_id = ? OR branch_id IS NULL)");
                $st->execute([$branchId]);
                $totalTeachers = (int) $st->fetchColumn();
                $st2 = $pdo->prepare("SELECT COUNT(*) FROM employees WHERE type <> 'Teachers' AND status = 'Active' AND (branch_id = ? OR branch_id IS NULL)");
                $st2->execute([$branchId]);
                $totalStaff = (int) $st2->fetchColumn();
            } else {
                $totalTeachers = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE type = 'Teachers' AND status = 'Active'")->fetchColumn();
                $totalStaff = (int) $pdo->query("SELECT COUNT(*) FROM employees WHERE type <> 'Teachers' AND status = 'Active'")->fetchColumn();
            }
        } catch (Throwable $e) {
        }

        $todayPresent = 0;
        $todayAbsent = 0;
        try {
            $today = date('Y-m-d');
            if ($branchId > 0) {
                $st = $pdo->prepare(
                    "SELECT SUM(CASE WHEN sda.status IN ('Present','Late') THEN 1 ELSE 0 END) AS pr,
                            SUM(CASE WHEN sda.status = 'Absent' THEN 1 ELSE 0 END) AS ab
                     FROM student_daily_attendance sda
                     JOIN students s ON s.id = sda.student_id
                     WHERE sda.attendance_date = ? AND (s.branch_id = ? OR s.branch_id IS NULL)"
                );
                $st->execute([$today, $branchId]);
            } else {
                $st = $pdo->prepare("SELECT SUM(CASE WHEN status IN ('Present','Late') THEN 1 ELSE 0 END) AS pr, SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS ab FROM student_daily_attendance WHERE attendance_date = ?");
                $st->execute([$today]);
            }
            $ar = $st->fetch(PDO::FETCH_ASSOC) ?: [];
            $todayPresent = (int) ($ar['pr'] ?? 0);
            $todayAbsent = (int) ($ar['ab'] ?? 0);
        } catch (Throwable $e) {
        }

        $pendingLeaves = 0;
        try {
            $pendingLeaves = (int) $pdo->query("SELECT COUNT(*) FROM leave_registers WHERE approval_status = 'Pending'")->fetchColumn();
        } catch (Throwable $e) {
        }

        $monthlyCollection = 0.0;
        $todayCollection = 0.0;
        $recentPayments = [];
        try {
            $monthStart = date('Y-m-01');
            $today = date('Y-m-d');
            $mcSt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM finance_fee_collections WHERE status = 'Paid' AND DATE(collected_at) >= ?");
            $mcSt->execute([$monthStart]);
            $monthlyCollection = round((float) $mcSt->fetchColumn(), 2);

            $tcSt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM finance_fee_collections WHERE status = 'Paid' AND DATE(collected_at) = ?");
            $tcSt->execute([$today]);
            $todayCollection = round((float) $tcSt->fetchColumn(), 2);

            $rpSt = $pdo->query(
                "SELECT fc.receipt_no, SUM(fc.amount) AS total_paid, MAX(fc.collected_at) AS paid_at,
                        MAX(fc.payment_method) AS payment_method, MAX(s.name_en) AS student_name, MAX(s.student_id) AS student_code
                 FROM finance_fee_collections fc
                 LEFT JOIN students s ON s.id = fc.student_id
                 WHERE fc.status = 'Paid' AND fc.receipt_no IS NOT NULL AND fc.receipt_no <> ''
                 GROUP BY fc.receipt_no
                 ORDER BY paid_at DESC LIMIT 8"
            );
            foreach ($rpSt ? $rpSt->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                $recentPayments[] = [
                    'receipt_no' => (string) $r['receipt_no'],
                    'student_name' => (string) ($r['student_name'] ?? 'Student'),
                    'student_code' => (string) ($r['student_code'] ?? ''),
                    'amount' => round((float) $r['total_paid'], 2),
                    'payment_method' => (string) ($r['payment_method'] ?? 'Cash'),
                    'paid_at' => (string) ($r['paid_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        $commThreadsCount = 0;
        $commTemplate = 'dedicated_only';
        try {
            $commThreadsCount = (int) $pdo->query('SELECT COUNT(*) FROM comm_threads')->fetchColumn();
            $tpl = $pdo->query('SELECT routing_template FROM comm_settings WHERE id = 1 LIMIT 1')->fetchColumn();
            if (is_string($tpl) && $tpl !== '') {
                $commTemplate = $tpl;
            }
        } catch (Throwable $e) {
        }

        $notices = [];
        try {
            $nw = ['is_active = 1'];
            $np = [];
            if ($branchId > 0) {
                $nw[] = '(branch_id IS NULL OR branch_id = ?)';
                $np[] = $branchId;
            }
            $nSt = $pdo->prepare('SELECT id, title, notice_date, attachment_path FROM notices WHERE ' . implode(' AND ', $nw) . ' ORDER BY notice_date DESC, id DESC LIMIT 5');
            $nSt->execute($np);
            foreach ($nSt->fetchAll(PDO::FETCH_ASSOC) as $nr) {
                $notices[] = [
                    'id' => (int) $nr['id'],
                    'title' => (string) $nr['title'],
                    'notice_date' => (string) $nr['notice_date'],
                    'attachment_url' => api_abs_url($nr['attachment_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        $totalDue = 0.0;
        $smsSentCount = 0;
        try {
            $smsSentCount = (int) $pdo->query("SELECT COUNT(*) FROM sms_logs WHERE status = 'Sent'")->fetchColumn();
        } catch (Throwable $e) {
        }
        try {
            $duePendingClaims = (float) $pdo->query("SELECT COALESCE(SUM(amount), 0) FROM monthly_fee_online_claims WHERE status = 'Pending'")->fetchColumn();
            $invDue = 0.0;
            try {
                $invDue = (float) $pdo->query("SELECT COALESCE(SUM(net_amount - paid_amount), 0) FROM hostel_fee_invoices WHERE status <> 'Paid'")->fetchColumn();
            } catch (Throwable $eH) {
            }
            $totalDue = round(max(0.0, $duePendingClaims + $invDue), 2);
        } catch (Throwable $e) {
        }

        api_ok([
            'institute_name' => $instName,
            'total_students' => $totalStudents,
            'male_students' => $maleStudents,
            'female_students' => $femaleStudents,
            'pending_admissions' => $pendingAdmissions,
            'total_teachers' => $totalTeachers,
            'total_staff' => $totalStaff,
            'today_present_students' => $todayPresent,
            'today_absent_students' => $todayAbsent,
            'pending_leaves' => $pendingLeaves,
            'today_collection' => $todayCollection,
            'monthly_collection' => $monthlyCollection,
            'total_due' => $totalDue,
            'sms_sent_count' => $smsSentCount,
            'recent_payments' => $recentPayments,
            'comm_threads_count' => $commThreadsCount,
            'comm_routing_template' => $commTemplate,
            'admin_profile' => $admin,
            'notices' => $notices,
        ]);
    }

    public static function students(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'student', 'current_student_list');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
        $q = trim((string) ($_GET['q'] ?? ''));
        $classId = (int) ($_GET['class_id'] ?? 0);

        $classes = [];
        $sections = [];
        try {
            $cSt = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC");
            foreach ($cSt ? $cSt->fetchAll(PDO::FETCH_ASSOC) : [] as $cr) {
                $classes[] = ['id' => (int) $cr['id'], 'class_name' => (string) $cr['class_name']];
            }
            $secSt = $pdo->query("SELECT id, class_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC");
            foreach ($secSt ? $secSt->fetchAll(PDO::FETCH_ASSOC) : [] as $sr) {
                $sections[] = ['id' => (int) $sr['id'], 'class_id' => (int) $sr['class_id'], 'section_name' => (string) $sr['section_name']];
            }
        } catch (Throwable $e) {
        }

        $items = [];
        try {
            $w = ["s.status = 'Active'"];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $p[] = $branchId;
            }
            if ($classId > 0) {
                $w[] = 's.class_id = ?';
                $p[] = $classId;
            }
            if ($q !== '') {
                $like = '%' . $q . '%';
                $w[] = '(s.name_en LIKE ? OR s.name_bn LIKE ? OR s.student_id LIKE ? OR s.guardian_phone LIKE ? OR s.roll_no LIKE ?)';
                array_push($p, $like, $like, $like, $like, $like);
            }
            $st = $pdo->prepare(
                "SELECT s.id, s.student_id, s.roll_no, s.class_id, s.section_id, s.name_en, s.name_bn, s.gender, s.dob, s.blood_group,
                        s.father_name, s.mother_name, s.guardian_name, s.guardian_phone, s.present_address, s.status, s.photo_path,
                        COALESCE(ac.class_name, '') AS class_name, COALESCE(asec.section_name, '') AS section_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.id DESC
                 LIMIT 150"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $addr = (string) ($r['present_address'] ?? '');
                $items[] = [
                    'id' => (int) $r['id'],
                    'student_id' => (string) ($r['student_id'] ?? ''),
                    'roll_no' => (string) ($r['roll_no'] ?? ''),
                    'class_id' => (int) ($r['class_id'] ?? 0),
                    'section_id' => !empty($r['section_id']) ? (int) $r['section_id'] : null,
                    'name_en' => (string) ($r['name_en'] ?? ''),
                    'name_bn' => (string) ($r['name_bn'] ?? ''),
                    'gender' => (string) ($r['gender'] ?? ''),
                    'dob' => api_str_or_null($r['dob'] ?? null),
                    'blood_group' => (string) ($r['blood_group'] ?? ''),
                    'father_name' => (string) ($r['father_name'] ?? ''),
                    'mother_name' => (string) ($r['mother_name'] ?? ''),
                    'guardian_name' => (string) ($r['guardian_name'] ?? ''),
                    'guardian_phone' => (string) ($r['guardian_phone'] ?? ''),
                    'present_address' => $addr,
                    'address' => $addr,
                    'class_name' => (string) $r['class_name'],
                    'section_name' => (string) $r['section_name'],
                    'status' => (string) ($r['status'] ?? 'Active'),
                    'photo_url' => api_abs_url($r['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['classes' => $classes, 'sections' => $sections, 'items' => $items]);
    }

    public static function employees(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'hr', 'hr_employee_list');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
        $q = trim((string) ($_GET['q'] ?? ''));
        $typeRaw = trim((string) ($_GET['type'] ?? ''));
        $typeMap = ['Staff' => 'Staffs', 'Teacher' => 'Teachers'];
        $type = $typeMap[$typeRaw] ?? $typeRaw;

        $designations = [];
        try {
            $designations = $pdo->query("SELECT id, title FROM designations ORDER BY title ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $items = [];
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
            if ($q !== '') {
                $like = '%' . $q . '%';
                $w[] = '(e.name LIKE ? OR e.employee_id LIKE ? OR e.mobile LIKE ? OR e.email LIKE ?)';
                array_push($p, $like, $like, $like, $like);
            }
            $st = $pdo->prepare(
                "SELECT e.id, e.employee_id, e.name, e.type, e.designation_id, COALESCE(d.title, e.type) AS designation,
                        e.mobile, e.email, e.gender, e.blood_group, e.joining_date, e.present_address, e.status, e.photo_path
                 FROM employees e
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY CASE WHEN e.type = 'Teachers' THEN 1 ELSE 2 END, e.name ASC
                 LIMIT 150"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'employee_id' => (string) ($r['employee_id'] ?? ''),
                    'name' => (string) ($r['name'] ?? ''),
                    'type' => (string) ($r['type'] ?? ''),
                    'designation_id' => !empty($r['designation_id']) ? (int) $r['designation_id'] : null,
                    'designation' => (string) ($r['designation'] ?? ''),
                    'mobile' => (string) ($r['mobile'] ?? ''),
                    'email' => (string) ($r['email'] ?? ''),
                    'gender' => (string) ($r['gender'] ?? ''),
                    'blood_group' => (string) ($r['blood_group'] ?? ''),
                    'joining_date' => api_str_or_null($r['joining_date'] ?? null),
                    'present_address' => (string) ($r['present_address'] ?? ''),
                    'status' => (string) ($r['status'] ?? 'Active'),
                    'photo_url' => api_abs_url($r['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['designations' => $designations, 'items' => $items]);
    }

    public static function attendance(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'attendance', 'attendance_today');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
        $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = date('Y-m-d');
        }

        $totals = ['present' => 0, 'absent' => 0, 'late' => 0, 'leave' => 0];
        $classes = [];
        try {
            $w = ['sda.attendance_date = ?'];
            $p = [$date];
            if ($branchId > 0) {
                $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT COALESCE(ac.id, 0) AS class_id, COALESCE(ac.class_name, 'Unassigned') AS class_name,
                        SUM(CASE WHEN sda.status = 'Present' THEN 1 ELSE 0 END) AS present_cnt,
                        SUM(CASE WHEN sda.status = 'Absent' THEN 1 ELSE 0 END) AS absent_cnt,
                        SUM(CASE WHEN sda.status = 'Late' THEN 1 ELSE 0 END) AS late_cnt,
                        SUM(CASE WHEN sda.status = 'Leave' THEN 1 ELSE 0 END) AS leave_cnt
                 FROM student_daily_attendance sda
                 JOIN students s ON s.id = sda.student_id
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 WHERE " . implode(' AND ', $w) . "
                 GROUP BY ac.id, ac.class_name
                 ORDER BY ac.id ASC"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $pr = (int) $r['present_cnt'];
                $ab = (int) $r['absent_cnt'];
                $la = (int) $r['late_cnt'];
                $lv = (int) $r['leave_cnt'];
                $totals['present'] += $pr;
                $totals['absent'] += $ab;
                $totals['late'] += $la;
                $totals['leave'] += $lv;
                $classes[] = [
                    'class_id' => (int) $r['class_id'],
                    'class_name' => (string) $r['class_name'],
                    'present' => $pr,
                    'absent' => $ab,
                    'late' => $la,
                    'leave' => $lv,
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['date' => $date, 'totals' => $totals, 'classes' => $classes]);
    }

    public static function leaves(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'hr', 'leave_manage');
        $admin = $auth['admin'];
        $branchId = !empty($admin['branch_id']) ? (int) $admin['branch_id'] : 0;

        require_once __DIR__ . '/../../../config/leave_application_helpers.php';
        la_ensure_schema($pdo);

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $leaveId = (int) ($body['leave_id'] ?? $body['id'] ?? 0);
            $decision = trim((string) ($body['decision'] ?? $body['status'] ?? ''));
            if ($leaveId <= 0 || !in_array($decision, ['Approved', 'Rejected'], true)) {
                api_err('সঠিক leave_id ও decision (Approved/Rejected) দিন।', 422, 'VALIDATION_ERROR');
            }
            $st = $pdo->prepare('SELECT id, employee_id, from_date, to_date FROM leave_registers WHERE id = ? LIMIT 1');
            $st->execute([$leaveId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                api_err('ছুটির আবেদন খুঁজে পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
            $reviewer = trim((string) ($admin['full_name'] ?? $admin['username'] ?? 'Admin'));
            $adminNote = mb_substr(trim((string) ($body['admin_review_note'] ?? '')), 0, 255);
            $sanctionPayType = mb_substr(trim((string) ($body['sanction_pay_type'] ?? '')), 0, 60);
            $pdo->prepare(
                "UPDATE leave_registers
                 SET approval_status = ?, reviewed_by = ?, reviewed_at = NOW(),
                     admin_review_note = ?, sanction_pay_type = COALESCE(NULLIF(?, ''), sanction_pay_type)
                 WHERE id = ?"
            )->execute([$decision, mb_substr($reviewer, 0, 100), $adminNote !== '' ? $adminNote : null, $sanctionPayType, $leaveId]);

            try {
                require_once __DIR__ . '/../../../config/fcm_helper.php';
                $label = $decision === 'Approved' ? 'অনুমোদিত হয়েছে' : 'প্রত্যাখ্যান করা হয়েছে';
                erp_fcm_notify_users(
                    $pdo,
                    'teacher',
                    [(int) $row['employee_id']],
                    "ছুটির আবেদন {$label}",
                    "{$row['from_date']} থেকে {$row['to_date']} পর্যন্ত আপনার ছুটির আবেদন {$label}।",
                    ['route' => 't_leaves']
                );
            } catch (Throwable $e) {
            }

            api_ok(['id' => $leaveId, 'approval_status' => $decision], 'ছুটির আবেদনের অবস্থা আপডেট হয়েছে');
        }

        $items = [];
        try {
            $w = ['1=1'];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(e.branch_id = ? OR e.branch_id IS NULL)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare(
                "SELECT lr.id, lr.employee_id, lr.from_date, lr.to_date, lr.total_days, lr.reason, lr.approval_status, lr.reviewed_by,
                        lr.leave_category_box, lr.pay_category_box, lr.reliever_info, lr.leave_address_phone, lr.admin_review_note,
                        COALESCE(e.name, 'Employee') AS employee_name, COALESCE(d.title, e.type, 'Teacher') AS designation
                 FROM leave_registers lr
                 LEFT JOIN employees e ON e.id = lr.employee_id
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY CASE WHEN lr.approval_status = 'Pending' THEN 0 ELSE 1 END, lr.id DESC
                 LIMIT 60"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'employee_id' => (int) $r['employee_id'],
                    'employee_name' => (string) $r['employee_name'],
                    'designation' => (string) $r['designation'],
                    'from_date' => (string) $r['from_date'],
                    'to_date' => (string) $r['to_date'],
                    'total_days' => (int) ($r['total_days'] ?? 0),
                    'reason' => (string) ($r['reason'] ?? ''),
                    'approval_status' => (string) ($r['approval_status'] ?? 'Pending'),
                    'reviewed_by' => (string) ($r['reviewed_by'] ?? ''),
                    'leave_category_box' => (string) ($r['leave_category_box'] ?? ''),
                    'pay_category_box' => (string) ($r['pay_category_box'] ?? ''),
                    'reliever_info' => (string) ($r['reliever_info'] ?? ''),
                    'leave_address_phone' => (string) ($r['leave_address_phone'] ?? ''),
                    'admin_review_note' => (string) ($r['admin_review_note'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['items' => $items]);
    }

    public static function finance(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'finance', 'finance_fees_collection');
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $todayCol = 0.0;
        $monthCol = 0.0;
        $payments = [];
        try {
            $tSt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM finance_fee_collections WHERE status = 'Paid' AND DATE(collected_at) = ?");
            $tSt->execute([$today]);
            $todayCol = round((float) $tSt->fetchColumn(), 2);

            $mSt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM finance_fee_collections WHERE status = 'Paid' AND DATE(collected_at) >= ?");
            $mSt->execute([$monthStart]);
            $monthCol = round((float) $mSt->fetchColumn(), 2);

            $rpSt = $pdo->query(
                "SELECT fc.receipt_no, SUM(fc.amount) AS total_paid, MAX(fc.collected_at) AS paid_at,
                        MAX(fc.payment_method) AS payment_method, MAX(s.name_en) AS student_name, MAX(s.student_id) AS student_code
                 FROM finance_fee_collections fc
                 LEFT JOIN students s ON s.id = fc.student_id
                 WHERE fc.status = 'Paid' AND fc.receipt_no IS NOT NULL AND fc.receipt_no <> ''
                 GROUP BY fc.receipt_no
                 ORDER BY paid_at DESC LIMIT 20"
            );
            foreach ($rpSt ? $rpSt->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                $payments[] = [
                    'receipt_no' => (string) $r['receipt_no'],
                    'student_name' => (string) ($r['student_name'] ?? 'Student'),
                    'student_code' => (string) ($r['student_code'] ?? ''),
                    'amount' => round((float) $r['total_paid'], 2),
                    'payment_method' => (string) ($r['payment_method'] ?? 'Cash'),
                    'paid_at' => (string) ($r['paid_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'today_collection' => $todayCol,
            'month_collection' => $monthCol,
            'total_due' => 0.0,
            'payments' => $payments,
        ]);
    }

    public static function notices(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'website', 'website_notice');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'create')));
            if ($action === 'delete') {
                $nid = (int) ($body['id'] ?? 0);
                if ($nid <= 0) {
                    api_err('সঠিক নোটিশ ID দিন।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare('UPDATE notices SET is_active = 0 WHERE id = ?')->execute([$nid]);
                api_ok(['id' => $nid], 'নোটিশ মুছে ফেলা হয়েছে');
            }
            $title = trim((string) ($body['title'] ?? ''));
            $details = trim((string) ($body['body'] ?? $body['details'] ?? $body['description'] ?? ''));
            $noticeDate = trim((string) ($body['notice_date'] ?? date('Y-m-d')));
            $target = strtolower(trim((string) ($body['target'] ?? 'all')));
            if ($title === '') {
                api_err('নোটিশের শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $noticeDate)) {
                $noticeDate = date('Y-m-d');
            }
            if ($action === 'update' && !empty($body['id'])) {
                $nid = (int) $body['id'];
                $pdo->prepare('UPDATE notices SET title = ?, body = ?, notice_date = ? WHERE id = ?')
                    ->execute([mb_substr($title, 0, 250), $details, $noticeDate, $nid]);
                api_ok(['id' => $nid, 'title' => $title], 'নোটিশ আপডেট হয়েছে');
            }
            $ins = $pdo->prepare('INSERT INTO notices (branch_id, title, body, notice_date, is_active) VALUES (?, ?, ?, ?, 1)');
            $ins->execute([$branchId > 0 ? $branchId : null, mb_substr($title, 0, 250), $details, $noticeDate]);
            $id = (int) $pdo->lastInsertId();

            try {
                require_once __DIR__ . '/../../../config/fcm_helper.php';
                $snippet = mb_substr($details !== '' ? $details : $title, 0, 120);
                if ($target === 'all' || $target === 'students') {
                    $sIds = $pdo->query("SELECT id FROM students WHERE status = 'Active' LIMIT 500")->fetchAll(PDO::FETCH_COLUMN);
                    erp_fcm_notify_users($pdo, 'student', $sIds, $title, $snippet, ['route' => 'notices']);
                }
                if ($target === 'all' || $target === 'teachers') {
                    $tIds = $pdo->query("SELECT id FROM employees WHERE type = 'Teachers' AND status = 'Active' LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
                    erp_fcm_notify_users($pdo, 'teacher', $tIds, $title, $snippet, ['route' => 't_dashboard']);
                }
            } catch (Throwable $e) {
            }

            api_ok(['id' => $id, 'title' => $title, 'notice_date' => $noticeDate], 'নোটিশ প্রকাশিত হয়েছে', 201);
        }

        $items = [];
        try {
            $w = ['is_active = 1'];
            $p = [];
            if ($branchId > 0) {
                $w[] = '(branch_id IS NULL OR branch_id = ?)';
                $p[] = $branchId;
            }
            $st = $pdo->prepare(
                'SELECT id, title, notice_date, body, attachment_path, attachment_name
                 FROM notices WHERE ' . implode(' AND ', $w) . '
                 ORDER BY notice_date DESC, id DESC LIMIT 30'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'title' => (string) $r['title'],
                    'notice_date' => (string) $r['notice_date'],
                    'body' => trim(strip_tags((string) ($r['body'] ?? ''))),
                    'attachment_url' => api_abs_url($r['attachment_path'] ?? null),
                    'attachment_name' => api_str_or_null($r['attachment_name'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['items' => $items]);
    }

    public static function exams(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, 'result', 'result_exam_terms');
        $terms = [];
        $routines = [];
        try {
            $tSt = $pdo->query("SELECT id, term_name, status, website_result_publish FROM exam_terms WHERE status = 'Active' ORDER BY `rank` ASC, id DESC LIMIT 20");
            foreach ($tSt ? $tSt->fetchAll(PDO::FETCH_ASSOC) : [] as $tr) {
                $cnt = 0;
                try {
                    $cSt = $pdo->prepare('SELECT COUNT(DISTINCT student_id) FROM exam_marks WHERE term_id = ?');
                    $cSt->execute([(int) $tr['id']]);
                    $cnt = (int) $cSt->fetchColumn();
                } catch (Throwable $e) {
                }
                $terms[] = [
                    'id' => (int) $tr['id'],
                    'term_name' => (string) $tr['term_name'],
                    'published' => !empty($tr['website_result_publish']),
                    'marked_students' => $cnt,
                ];
            }
            $rSt = $pdo->query(
                "SELECT er.exam_date, er.start_time, er.end_time,
                        COALESCE(ac.class_name, '') AS class_name, COALESCE(sub.subject_name, '') AS subject_name
                 FROM exam_routines er
                 LEFT JOIN academic_classes ac ON ac.id = er.class_id
                 LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                 WHERE er.status = 'Active'
                 ORDER BY er.exam_date ASC, er.start_time ASC LIMIT 25"
            );
            foreach ($rSt ? $rSt->fetchAll(PDO::FETCH_ASSOC) : [] as $rr) {
                $routines[] = [
                    'exam_date' => (string) $rr['exam_date'],
                    'start_time' => (string) ($rr['start_time'] ?? ''),
                    'end_time' => (string) ($rr['end_time'] ?? ''),
                    'room_no' => '',
                    'class_name' => (string) $rr['class_name'],
                    'subject_name' => (string) $rr['subject_name'],
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['terms' => $terms, 'routines' => $routines]);
    }

    public static function users(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $isSuper = !empty($auth['admin']['is_super_admin']);
        if (!$isSuper && (($auth['admin']['user_type'] ?? '') !== 'Admin')) {
            api_err('ইউজার ম্যানেজমেন্টের অনুমতি নেই।', 403, 'FORBIDDEN');
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'update')));

            if ($action === 'create') {
                $uname = trim((string) ($body['username'] ?? ''));
                $pass = (string) ($body['password'] ?? '');
                $fullName = mb_substr(trim((string) ($body['full_name'] ?? '')), 0, 150);
                $roleTitle = mb_substr(trim((string) ($body['role_title'] ?? '')), 0, 100);
                $userType = mb_substr(trim((string) ($body['user_type'] ?? 'Admin')), 0, 40);
                $uBranch = !empty($body['branch_id']) ? (int) $body['branch_id'] : null;
                if ($uname === '' || strlen($pass) < 6) {
                    api_err('সঠিক username ও কমপক্ষে ৬ অক্ষরের password দিন।', 422, 'VALIDATION_ERROR');
                }
                $dup = $pdo->prepare('SELECT id FROM system_users WHERE username = ? LIMIT 1');
                $dup->execute([$uname]);
                if ($dup->fetchColumn()) {
                    api_err('এই username ইতিমধ্যে ব্যবহৃত হয়েছে।', 409, 'DUPLICATE_USER');
                }
                $pdo->prepare(
                    "INSERT INTO system_users (username, password, full_name, role_title, user_type, branch_id, status)
                     VALUES (?, ?, ?, ?, ?, ?, 'Active')"
                )->execute([$uname, password_hash($pass, PASSWORD_DEFAULT), $fullName ?: $uname, $roleTitle ?: $userType, $userType, $uBranch]);
                api_ok(['id' => (int) $pdo->lastInsertId(), 'username' => $uname], 'নতুন ইউজার তৈরি হয়েছে', 201);
            }

            if ($action === 'delete') {
                $uid = (int) ($body['id'] ?? 0);
                if ($uid <= 0) {
                    api_err('সঠিক user id দিন।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare('DELETE FROM system_users WHERE id = ?')->execute([$uid]);
                api_ok(['id' => $uid], 'ইউজার মুছে ফেলা হয়েছে');
            }

            if ($action === 'reset_password') {
                $uid = (int) ($body['id'] ?? 0);
                $newPass = (string) ($body['new_password'] ?? '');
                if ($uid <= 0 || strlen($newPass) < 6) {
                    api_err('সঠিক user id ও কমপক্ষে ৬ অক্ষরের পাসওয়ার্ড দিন।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare('UPDATE system_users SET password = ? WHERE id = ?')
                    ->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid]);
                api_ok(['id' => $uid], 'পাসওয়ার্ড রিসেট সম্পন্ন হয়েছে');
            }

            $uid = (int) ($body['id'] ?? 0);
            $fullName = trim((string) ($body['full_name'] ?? ''));
            $roleTitle = trim((string) ($body['role_title'] ?? ''));
            $status = trim((string) ($body['status'] ?? 'Active'));
            if ($uid <= 0 || !in_array($status, ['Active', 'Inactive'], true)) {
                api_err('সঠিক user id ও status দিন।', 422, 'VALIDATION_ERROR');
            }
            $pdo->prepare('UPDATE system_users SET full_name = ?, role_title = ?, status = ? WHERE id = ?')
                ->execute([mb_substr($fullName, 0, 150), mb_substr($roleTitle, 0, 100), $status, $uid]);
            api_ok(['id' => $uid], 'ব্যবহারকারীর তথ্য আপডেট হয়েছে');
        }

        $items = [];
        try {
            $st = $pdo->query(
                "SELECT id, username, full_name, role_title, user_type, status
                 FROM system_users
                 WHERE user_type <> 'Demo'
                 ORDER BY id ASC LIMIT 100"
            );
            foreach ($st ? $st->fetchAll(PDO::FETCH_ASSOC) : [] as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'username' => (string) ($r['username'] ?? ''),
                    'full_name' => (string) ($r['full_name'] ?? ''),
                    'role_title' => (string) ($r['role_title'] ?? ''),
                    'user_type' => (string) ($r['user_type'] ?? 'Staff'),
                    'status' => (string) ($r['status'] ?? 'Active'),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['items' => $items]);
    }

    public static function settings(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        api_admin_require_access($pdo, $auth, null, 'institute');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'update_institute')));
            if ($action === 'add_branch') {
                if (empty($auth['admin']['is_super_admin'])) {
                    api_err('শুধুমাত্র Super Admin নতুন ব্রাঞ্চ তৈরি করতে পারবেন।', 403, 'SUPER_ADMIN_ONLY');
                }
                $bName = mb_substr(trim((string) ($body['branch_name'] ?? '')), 0, 150);
                if ($bName === '') {
                    api_err('ব্রাঞ্চের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
                }
                $shortName = mb_substr(trim((string) ($body['short_name'] ?? $bName)), 0, 30);
                $city = mb_substr(trim((string) ($body['city'] ?? 'Dhaka')), 0, 100);
                $zip = mb_substr(trim((string) ($body['zip_code'] ?? '1000')), 0, 20);
                $addr = mb_substr(trim((string) ($body['address'] ?? '')), 0, 255);
                $phone = mb_substr(trim((string) ($body['phone'] ?? '')), 0, 40);
                try {
                    $pdo->prepare("INSERT INTO branches (branch_name, short_name, city, zip_code, address, phone, status) VALUES (?, ?, ?, ?, ?, ?, 'Active')")
                        ->execute([$bName, $shortName, $city, $zip, $addr, $phone]);
                } catch (Throwable $eBr) {
                    $pdo->prepare("INSERT INTO branches (branch_name, short_name, city, zip_code, address, phone) VALUES (?, ?, ?, ?, ?, ?)")
                        ->execute([$bName, $shortName, $city, $zip, $addr, $phone]);
                }
                api_ok(['id' => (int) $pdo->lastInsertId(), 'branch_name' => $bName], 'নতুন ব্রাঞ্চ যুক্ত হয়েছে', 201);
            }
            $name = mb_substr(trim((string) ($body['institute_name'] ?? '')), 0, 200);
            $addr = mb_substr(trim((string) ($body['address'] ?? '')), 0, 300);
            $phone = mb_substr(trim((string) ($body['phone'] ?? '')), 0, 60);
            $email = mb_substr(trim((string) ($body['email'] ?? '')), 0, 150);
            $eiin = mb_substr(trim((string) ($body['eiin'] ?? '')), 0, 40);
            if ($name === '') {
                api_err('প্রতিষ্ঠানের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
            try {
                $cols = $pdo->query("SHOW COLUMNS FROM institute_settings")->fetchAll(PDO::FETCH_COLUMN);
                $sets = ['institute_name = ?'];
                $vals = [$name];
                if (in_array('phone_number', $cols, true)) {
                    $sets[] = 'phone_number = ?';
                    $vals[] = $phone;
                } elseif (in_array('phone', $cols, true)) {
                    $sets[] = 'phone = ?';
                    $vals[] = $phone;
                }
                if (in_array('email', $cols, true)) {
                    $sets[] = 'email = ?';
                    $vals[] = $email;
                }
                if (in_array('eiin_no', $cols, true)) {
                    $sets[] = 'eiin_no = ?';
                    $vals[] = $eiin;
                } elseif (in_array('eiin', $cols, true)) {
                    $sets[] = 'eiin = ?';
                    $vals[] = $eiin;
                }
                if (in_array('address', $cols, true)) {
                    $sets[] = 'address = ?';
                    $vals[] = $addr;
                } elseif (in_array('location', $cols, true)) {
                    $sets[] = 'location = ?';
                    $vals[] = $addr;
                }
                $pdo->prepare('UPDATE institute_settings SET ' . implode(', ', $sets) . ' WHERE id = 1')->execute($vals);
            } catch (Throwable $eInst) {
                api_err('প্রতিষ্ঠানের তথ্য আপডেট করা যায়নি।', 500, 'UPDATE_FAILED');
            }
            api_ok(['institute_name' => $name], 'প্রতিষ্ঠানের তথ্য আপডেট হয়েছে');
        }
        $tenant = $GLOBALS['tenant'] ?? [];
        $inst = [
            'institute_name' => (string) ($tenant['school_name'] ?? 'School ERP'),
            'address' => '',
            'phone' => '',
            'email' => '',
            'eiin' => '',
        ];
        try {
            $row = $pdo->query('SELECT * FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $inst['institute_name'] = (string) ($row['institute_name'] ?? $inst['institute_name']);
                $inst['address'] = (string) ($row['address'] ?? $row['location'] ?? '');
                $inst['phone'] = (string) ($row['phone_number'] ?? $row['phone'] ?? '');
                $inst['email'] = (string) ($row['email'] ?? '');
                $inst['eiin'] = (string) ($row['eiin_no'] ?? $row['eiin'] ?? '');
            }
        } catch (Throwable $e) {
        }

        $branches = [];
        try {
            $bSt = $pdo->query("SELECT id, branch_name, status FROM branches ORDER BY id ASC");
            foreach ($bSt ? $bSt->fetchAll(PDO::FETCH_ASSOC) : [] as $br) {
                $branches[] = [
                    'id' => (int) $br['id'],
                    'branch_name' => (string) $br['branch_name'],
                    'status' => (string) ($br['status'] ?? 'Active'),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'institute' => $inst,
            'branches' => $branches,
            'school_code' => (string) ($tenant['school_code'] ?? ''),
            'api_version' => '1.0',
        ]);
    }

    public static function webTicket(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $admin = $auth['admin'];
        $page = trim((string) ($_GET['page'] ?? ''));

        $ticket = api_issue_signed_ticket([
            'portal' => 'admin',
            'uid' => (int) ($admin['id'] ?? 0),
            'target' => 'admin_panel',
            'params' => [
                'username' => (string) ($admin['username'] ?? ''),
                'is_super_admin' => !empty($admin['is_super_admin']),
                'branch_id' => !empty($admin['branch_id']) ? (int) $admin['branch_id'] : null,
                'page' => $page,
            ],
        ], 180);

        api_ok([
            'url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . rawurlencode($ticket),
            'expires_in' => 180,
        ]);
    }
}