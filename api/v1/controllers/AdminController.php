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
        try {
            if ($branchId > 0) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM students WHERE status = 'Active' AND (branch_id = ? OR branch_id IS NULL)");
                $st->execute([$branchId]);
            } else {
                $st = $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'Active'");
            }
            $totalStudents = (int) $st->fetchColumn();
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
        try {
            $today = date('Y-m-d');
            if ($branchId > 0) {
                $st = $pdo->prepare(
                    "SELECT COUNT(DISTINCT sda.student_id)
                     FROM student_daily_attendance sda
                     JOIN students s ON s.id = sda.student_id
                     WHERE sda.attendance_date = ? AND sda.status = 'Present' AND (s.branch_id = ? OR s.branch_id IS NULL)"
                );
                $st->execute([$today, $branchId]);
            } else {
                $st = $pdo->prepare("SELECT COUNT(DISTINCT student_id) FROM student_daily_attendance WHERE attendance_date = ? AND status = 'Present'");
                $st->execute([$today]);
            }
            $todayPresent = (int) $st->fetchColumn();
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

        api_ok([
            'institute_name' => $instName,
            'total_students' => $totalStudents,
            'total_teachers' => $totalTeachers,
            'total_staff' => $totalStaff,
            'today_present_students' => $todayPresent,
            'pending_leaves' => $pendingLeaves,
            'today_collection' => $todayCollection,
            'monthly_collection' => $monthlyCollection,
            'total_due' => 0.0,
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
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
        $q = trim((string) ($_GET['q'] ?? ''));
        $classId = (int) ($_GET['class_id'] ?? 0);

        $classes = [];
        try {
            $cSt = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY id ASC");
            foreach ($cSt ? $cSt->fetchAll(PDO::FETCH_ASSOC) : [] as $cr) {
                $classes[] = ['id' => (int) $cr['id'], 'class_name' => (string) $cr['class_name']];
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
                "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.guardian_phone, s.status, s.photo_path,
                        COALESCE(ac.class_name, '') AS class_name, COALESCE(asec.section_name, '') AS section_name
                 FROM students s
                 LEFT JOIN academic_classes ac ON ac.id = s.class_id
                 LEFT JOIN academic_sections asec ON asec.id = s.section_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.id DESC
                 LIMIT 100"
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
                    'guardian_phone' => (string) ($r['guardian_phone'] ?? ''),
                    'status' => (string) ($r['status'] ?? 'Active'),
                    'photo_url' => api_abs_url($r['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['classes' => $classes, 'items' => $items]);
    }

    public static function employees(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;
        $q = trim((string) ($_GET['q'] ?? ''));
        $type = trim((string) ($_GET['type'] ?? ''));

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
                "SELECT e.id, e.employee_id, e.name, e.type, COALESCE(d.title, e.type) AS designation,
                        e.mobile, e.email, e.status, e.photo_path
                 FROM employees e
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE " . implode(' AND ', $w) . "
                 ORDER BY CASE WHEN e.type = 'Teachers' THEN 1 ELSE 2 END, e.name ASC
                 LIMIT 120"
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'employee_id' => (string) ($r['employee_id'] ?? ''),
                    'name' => (string) ($r['name'] ?? ''),
                    'type' => (string) ($r['type'] ?? ''),
                    'designation' => (string) ($r['designation'] ?? ''),
                    'mobile' => (string) ($r['mobile'] ?? ''),
                    'email' => (string) ($r['email'] ?? ''),
                    'status' => (string) ($r['status'] ?? 'Active'),
                    'photo_url' => api_abs_url($r['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['items' => $items]);
    }

    public static function attendance(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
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
        api_require_auth($pdo, 'admin');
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
        $branchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : 0;

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $title = trim((string) ($body['title'] ?? ''));
            $details = trim((string) ($body['body'] ?? $body['details'] ?? ''));
            $noticeDate = trim((string) ($body['notice_date'] ?? date('Y-m-d')));
            $target = strtolower(trim((string) ($body['target'] ?? 'all')));
            if ($title === '') {
                api_err('নোটিশের শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $noticeDate)) {
                $noticeDate = date('Y-m-d');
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
        api_require_auth($pdo, 'admin');
        $terms = [];
        $routines = [];
        try {
            $tSt = $pdo->query("SELECT id, term_name, status, website_result_publish FROM exam_terms WHERE status = 'Active' ORDER BY rank ASC, id DESC LIMIT 20");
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
                "SELECT er.exam_date, er.start_time, er.end_time, er.room_no,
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
                    'room_no' => (string) ($rr['room_no'] ?? ''),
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
        api_require_auth($pdo, 'admin');

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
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
        api_require_auth($pdo, 'admin');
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
                $inst['address'] = (string) ($row['address'] ?? '');
                $inst['phone'] = (string) ($row['phone'] ?? '');
                $inst['email'] = (string) ($row['email'] ?? '');
                $inst['eiin'] = (string) ($row['eiin'] ?? $row['eiin_no'] ?? '');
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