<?php
declare(strict_types=1);

class AdminController
{
    public static function dashboard(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $admin = $auth['admin'];
        $isSuper = !empty($admin['is_super_admin']);
        $branchId = !empty($admin['branch_id']) ? (int) $admin['branch_id'] : 0;

        try {
            require_once __DIR__ . '/../../../config/permissions.php';
            require_once __DIR__ . '/../../../config/school_policy.php';
            perm_ensure_tables($pdo);
        } catch (Throwable $e) {
        }

        $canPage = static function (string $pk) use ($pdo, $isSuper): bool {
            $spOk = !function_exists('sp_page_enabled') || sp_page_enabled($pk);
            if (!$spOk) {
                return false;
            }
            if ($isSuper) {
                return true;
            }
            return !function_exists('perm_page_allowed') || perm_page_allowed($pdo, $pk);
        };
        $canAction = static function (string $pk, string $act) use ($pdo, $isSuper): bool {
            if ($isSuper) {
                return true;
            }
            return !function_exists('perm_action_allowed') || perm_action_allowed($pdo, $pk, $act);
        };

        $widgets = [
            'can_stu_list'   => $canPage('current_student_list'),
            'can_hr_list'    => $canPage('hr_employee_list'),
            'can_admission'  => $canPage('student_admission') || $canPage('admission_applicants'),
            'can_adm_proc'   => $canPage('student_admission') && $canAction('student_admission', 'edit'),
            'can_stu_att'    => $canPage('attendance_today'),
            'can_emp_att'    => $canPage('employee_attendance_today'),
            'can_stu_absent' => $canPage('attendance_absent_list'),
            'can_sms'        => $canPage('sms_settings') || $canPage('promo_sms_report'),
            'can_collection' => $canPage('finance_fees_collection') || $canPage('finance_daily_collection'),
            'can_leaves'     => $canPage('leave_manage'),
            'can_notices'    => $canPage('website_notice'),
        ];

        $instName = (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP');
        try {
            $n = $pdo->query('SELECT institute_name FROM institute_settings WHERE id = 1 LIMIT 1')->fetchColumn();
            if (is_string($n) && trim($n) !== '') {
                $instName = trim($n);
            }
        } catch (Throwable $e) {
        }

        $currentSessionId = 0;
        $currentSessionName = '';
        try {
            $sesRow = $pdo->query('SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($sesRow) {
                $currentSessionId = (int) ($sesRow['id'] ?? 0);
                $currentSessionName = (string) ($sesRow['session_name'] ?? '');
            }
        } catch (Throwable $e) {
        }

        $bwStrict = $branchId > 0 ? ' AND branch_id = ?' : '';
        $bwS = $branchId > 0 ? ' AND s.branch_id = ?' : '';
        $bpStrict = $branchId > 0 ? [$branchId] : [];

        $totalStudents = 0;
        $maleStudents = 0;
        $femaleStudents = 0;
        $totalNewAdmissions = 0;
        $pendingAdmissions = 0;
        $pendingAdmissionList = [];
        try {
            if ($widgets['can_stu_list'] || $widgets['can_admission']) {
                $sesWhere = $currentSessionId > 0 ? ' AND session_id = ?' : '';
                $sesParams = $currentSessionId > 0 ? array_merge([$currentSessionId], $bpStrict) : $bpStrict;
                if ($widgets['can_stu_list']) {
                    $st = $pdo->prepare(
                        "SELECT COUNT(*) AS tot,
                                SUM(CASE WHEN LOWER(COALESCE(gender,'')) = 'male' THEN 1 ELSE 0 END) AS m,
                                SUM(CASE WHEN LOWER(COALESCE(gender,'')) = 'female' THEN 1 ELSE 0 END) AS f
                         FROM students WHERE status = 'Active'{$sesWhere}{$bwStrict}"
                    );
                    $st->execute($sesParams);
                    $sRow = $st->fetch(PDO::FETCH_ASSOC) ?: [];
                    $totalStudents = (int) ($sRow['tot'] ?? 0);
                    $maleStudents = (int) ($sRow['m'] ?? 0);
                    $femaleStudents = (int) ($sRow['f'] ?? 0);
                    // Fallback to all sessions if current session has 0 active students
                    if ($totalStudents === 0 && $currentSessionId > 0) {
                        $stFb = $pdo->prepare(
                            "SELECT COUNT(*) AS tot,
                                    SUM(CASE WHEN LOWER(COALESCE(gender,'')) = 'male' THEN 1 ELSE 0 END) AS m,
                                    SUM(CASE WHEN LOWER(COALESCE(gender,'')) = 'female' THEN 1 ELSE 0 END) AS f
                             FROM students WHERE status = 'Active'{$bwStrict}"
                        );
                        $stFb->execute($bpStrict);
                        $sRow2 = $stFb->fetch(PDO::FETCH_ASSOC) ?: [];
                        $totalStudents = (int) ($sRow2['tot'] ?? 0);
                        $maleStudents = (int) ($sRow2['m'] ?? 0);
                        $femaleStudents = (int) ($sRow2['f'] ?? 0);
                    }
                }
                if ($widgets['can_admission']) {
                    $naSt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE 1=1{$sesWhere}{$bwStrict}");
                    $naSt->execute($sesParams);
                    $totalNewAdmissions = (int) $naSt->fetchColumn();

                    $paSt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE status = 'Pending'{$bwStrict}");
                    $paSt->execute($bpStrict);
                    $pendingAdmissions += (int) $paSt->fetchColumn();
                    try {
                        $paSt2 = $pdo->query("SELECT COUNT(*) FROM admissions WHERE status = 'Pending'");
                        $pendingAdmissions += (int) ($paSt2 ? $paSt2->fetchColumn() : 0);
                    } catch (Throwable $ePa2) {
                    }

                    $plSt = $pdo->prepare(
                        "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.photo_path,
                                COALESCE(ses.session_name, '') AS session_name,
                                COALESCE(ac.class_name, '') AS class_name
                         FROM students s
                         LEFT JOIN academic_sessions ses ON ses.id = s.session_id
                         LEFT JOIN academic_classes ac ON ac.id = s.class_id
                         WHERE s.status = 'Pending'{$bwS}
                         ORDER BY s.id DESC LIMIT 6"
                    );
                    $plSt->execute($bpStrict);
                    foreach ($plSt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                        $pendingAdmissionList[] = [
                            'id' => (int) $pr['id'],
                            'student_id' => (string) ($pr['student_id'] ?? ''),
                            'roll_no' => (string) ($pr['roll_no'] ?? ''),
                            'name_en' => (string) ($pr['name_en'] ?? ''),
                            'photo_url' => api_photo_url($pr['photo_path'] ?? null),
                            'session_name' => (string) ($pr['session_name'] ?? ''),
                            'class_name' => (string) ($pr['class_name'] ?? ''),
                            'source' => 'student',
                        ];
                    }
                    if (count($pendingAdmissionList) < 6) {
                        try {
                            $rem = 6 - count($pendingAdmissionList);
                            $adSt = $pdo->query(
                                "SELECT a.id, a.name_en, a.photo_path, COALESCE(ac.class_name, '') AS class_name, COALESCE(ses.session_name, '') AS session_name
                                 FROM admissions a
                                 LEFT JOIN academic_classes ac ON ac.id = a.class_id
                                 LEFT JOIN academic_sessions ses ON ses.id = a.session_id
                                 WHERE a.status = 'Pending'
                                 ORDER BY a.id DESC LIMIT {$rem}"
                            );
                            foreach ($adSt ? $adSt->fetchAll(PDO::FETCH_ASSOC) : [] as $ar) {
                                $pendingAdmissionList[] = [
                                    'id' => (int) $ar['id'],
                                    'student_id' => 'ADM-' . (int) $ar['id'],
                                    'roll_no' => '',
                                    'name_en' => (string) ($ar['name_en'] ?? ''),
                                    'photo_url' => api_photo_url($ar['photo_path'] ?? null),
                                    'session_name' => (string) ($ar['session_name'] ?? ''),
                                    'class_name' => (string) ($ar['class_name'] ?? ''),
                                    'source' => 'admission',
                                ];
                            }
                        } catch (Throwable $eAdm) {
                        }
                    }
                }
            }
        } catch (Throwable $e) {
        }

        $totalTeachers = 0;
        $totalStaff = 0;
        if ($widgets['can_hr_list']) {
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
        }

        $today = date('Y-m-d');
        $todayPresent = 0;
        $todayAbsent = 0;
        $todayStuAttFeed = [];
        if ($widgets['can_stu_att'] || $widgets['can_stu_absent']) {
            try {
                $st = $pdo->prepare(
                    "SELECT SUM(CASE WHEN sda.status IN ('Present','Late') THEN 1 ELSE 0 END) AS pr,
                            SUM(CASE WHEN sda.status = 'Absent' THEN 1 ELSE 0 END) AS ab
                     FROM student_daily_attendance sda
                     JOIN students s ON s.id = sda.student_id
                     WHERE sda.attendance_date = ?{$bwS}"
                );
                $st->execute(array_merge([$today], $bpStrict));
                $ar = $st->fetch(PDO::FETCH_ASSOC) ?: [];
                $todayPresent = (int) ($ar['pr'] ?? 0);
                $todayAbsent = (int) ($ar['ab'] ?? 0);

                if ($widgets['can_stu_att']) {
                    $fSt = $pdo->prepare(
                        "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.photo_path,
                                COALESCE(ac.class_name, '') AS class_name,
                                sda.status, sda.check_in_time, sda.check_out_time,
                                (SELECT zdev.device_name
                                 FROM device_attendance_logs dl
                                 LEFT JOIN attendance_devices zdev ON zdev.device_sn = dl.device_sn
                                 WHERE dl.person_type = 'student' AND dl.person_id = s.id AND DATE(dl.punch_time) = ?
                                 ORDER BY dl.punch_time ASC LIMIT 1) AS punch_zone
                         FROM student_daily_attendance sda
                         JOIN students s ON s.id = sda.student_id
                         LEFT JOIN academic_classes ac ON ac.id = s.class_id
                         WHERE sda.attendance_date = ? AND sda.status IN ('Present','Late'){$bwS}
                         ORDER BY COALESCE(sda.check_in_time, '23:59:59') ASC, sda.id DESC
                         LIMIT 8"
                    );
                    $fSt->execute(array_merge([$today, $today], $bpStrict));
                    foreach ($fSt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
                        $inRaw = trim((string) ($fr['check_in_time'] ?? ''));
                        $outRaw = trim((string) ($fr['check_out_time'] ?? ''));
                        $todayStuAttFeed[] = [
                            'id' => (int) $fr['id'],
                            'student_id' => (string) ($fr['student_id'] ?? ''),
                            'roll_no' => (string) ($fr['roll_no'] ?? ''),
                            'class_name' => (string) ($fr['class_name'] ?? ''),
                            'name_en' => (string) ($fr['name_en'] ?? ''),
                            'photo_url' => api_photo_url($fr['photo_path'] ?? null),
                            'status' => (string) ($fr['status'] ?? 'Present'),
                            'time_in' => $inRaw !== '' ? date('h:i A', strtotime($inRaw)) : 'Present',
                            'time_out' => $outRaw !== '' ? date('h:i A', strtotime($outRaw)) : '—',
                            'punch_zone' => trim((string) ($fr['punch_zone'] ?? '')),
                            'is_manual' => $inRaw === '',
                        ];
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $todayPresentStaff = 0;
        $todayStaffAttFeed = [];
        if ($widgets['can_emp_att']) {
            try {
                $empWhere = "e.status = 'Active'" . ($branchId > 0 ? ' AND (e.branch_id = ? OR e.branch_id IS NULL)' : '');
                $eSt = $pdo->prepare(
                    "SELECT e.id, e.employee_id, e.name, e.photo_path, COALESCE(d.title, e.type, 'Staff') AS designation,
                            eda.status AS manual_status, eda.check_in_time, eda.check_out_time
                     FROM employees e
                     LEFT JOIN designations d ON d.id = e.designation_id
                     LEFT JOIN employee_daily_attendance eda ON eda.employee_id = e.id AND eda.attendance_date = ?
                     WHERE {$empWhere}
                     ORDER BY e.name ASC"
                );
                $eSt->execute($branchId > 0 ? [$today, $branchId] : [$today]);
                $empRows = $eSt->fetchAll(PDO::FETCH_ASSOC);

                $devPunches = [];
                try {
                    $dpSt = $pdo->prepare(
                        "SELECT person_id, punch_time FROM device_attendance_logs
                         WHERE person_type = 'employee' AND DATE(punch_time) = ?
                         ORDER BY punch_time ASC"
                    );
                    $dpSt->execute([$today]);
                    foreach ($dpSt->fetchAll(PDO::FETCH_ASSOC) as $dp) {
                        $pid = (int) ($dp['person_id'] ?? 0);
                        if ($pid > 0 && !empty($dp['punch_time'])) {
                            $devPunches[$pid][] = date('h:i A', strtotime((string) $dp['punch_time']));
                        }
                    }
                } catch (Throwable $eDp) {
                }

                foreach ($empRows as $er) {
                    $eid = (int) $er['id'];
                    $punches = $devPunches[$eid] ?? [];
                    $mStatus = (string) ($er['manual_status'] ?? '');
                    if (!$punches && !in_array($mStatus, ['Present', 'Late'], true)) {
                        continue;
                    }
                    $todayPresentStaff++;
                    if (count($todayStaffAttFeed) < 8) {
                        $inT = $punches ? $punches[0] : (!empty($er['check_in_time']) ? date('h:i A', strtotime((string) $er['check_in_time'])) : 'Present');
                        $outT = count($punches) >= 2 ? $punches[count($punches) - 1] : (!empty($er['check_out_time']) ? date('h:i A', strtotime((string) $er['check_out_time'])) : '—');
                        $midPunches = count($punches) > 2 ? array_slice($punches, 1, -1) : [];
                        $todayStaffAttFeed[] = [
                            'id' => $eid,
                            'employee_id' => (string) ($er['employee_id'] ?? ''),
                            'name' => (string) ($er['name'] ?? ''),
                            'designation' => (string) ($er['designation'] ?? ''),
                            'photo_url' => api_photo_url($er['photo_path'] ?? null),
                            'time_in' => $inT,
                            'time_out' => $outT,
                            'middle_punches' => $midPunches,
                        ];
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $pendingLeaves = 0;
        if ($widgets['can_leaves']) {
            try {
                $pendingLeaves = (int) $pdo->query("SELECT COUNT(*) FROM leave_registers WHERE approval_status = 'Pending'")->fetchColumn();
            } catch (Throwable $e) {
            }
        }

        $monthlyCollection = 0.0;
        $todayCollection = 0.0;
        $recentPayments = [];
        $totalDue = 0.0;
        if ($widgets['can_collection']) {
            try {
                $monthStart = date('Y-m-01');
                $mcSt = $pdo->prepare(
                    "SELECT COALESCE(SUM(fc.amount), 0)
                     FROM finance_fee_collections fc
                     LEFT JOIN students s ON s.id = fc.student_id
                     WHERE fc.status = 'Paid' AND DATE(fc.collected_at) >= ?{$bwS}"
                );
                $mcSt->execute(array_merge([$monthStart], $bpStrict));
                $monthlyCollection = round((float) $mcSt->fetchColumn(), 2);

                $tcSt = $pdo->prepare(
                    "SELECT COALESCE(SUM(fc.amount), 0)
                     FROM finance_fee_collections fc
                     LEFT JOIN students s ON s.id = fc.student_id
                     WHERE fc.status = 'Paid' AND DATE(fc.collected_at) = ?{$bwS}"
                );
                $tcSt->execute(array_merge([$today], $bpStrict));
                $todayCollection = round((float) $tcSt->fetchColumn(), 2);

                $rpSt = $pdo->prepare(
                    "SELECT fc.receipt_no, SUM(fc.amount) AS total_paid, MAX(fc.collected_at) AS paid_at,
                            MAX(fc.payment_method) AS payment_method, MAX(s.name_en) AS student_name,
                            MAX(s.student_id) AS student_code, MAX(s.photo_path) AS student_photo_path
                     FROM finance_fee_collections fc
                     LEFT JOIN students s ON s.id = fc.student_id
                     WHERE fc.status = 'Paid' AND fc.receipt_no IS NOT NULL AND fc.receipt_no <> ''{$bwS}
                     GROUP BY fc.receipt_no
                     ORDER BY paid_at DESC LIMIT 8"
                );
                $rpSt->execute($bpStrict);
                foreach ($rpSt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $recentPayments[] = [
                        'receipt_no' => (string) $r['receipt_no'],
                        'student_name' => (string) ($r['student_name'] ?? 'Student'),
                        'student_code' => (string) ($r['student_code'] ?? ''),
                        'student_photo_url' => api_photo_url($r['student_photo_path'] ?? null),
                        'amount' => round((float) $r['total_paid'], 2),
                        'payment_method' => (string) ($r['payment_method'] ?? 'Cash'),
                        'paid_at' => (string) ($r['paid_at'] ?? ''),
                    ];
                }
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
        if ($widgets['can_notices']) {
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
        }

        $smsSentCount = 0;
        $smsBuy = 0;
        $smsBalance = 0;
        if ($widgets['can_sms']) {
            try {
                if ($branchId > 0) {
                    $smSt = $pdo->prepare("SELECT COUNT(*) FROM sms_logs l INNER JOIN students s ON s.id = l.student_id WHERE l.status = 'Sent' AND s.branch_id = ?");
                    $smSt->execute([$branchId]);
                    $smsSentCount = (int) $smSt->fetchColumn();
                } else {
                    $smsSentCount = (int) $pdo->query("SELECT COUNT(*) FROM sms_logs WHERE status = 'Sent'")->fetchColumn();
                }
            } catch (Throwable $e) {
            }
            try {
                $ssRow = $pdo->query('SELECT COALESCE(sms_buy, 0) AS sms_buy, COALESCE(sms_balance, 0) AS sms_balance FROM sms_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
                if ($ssRow) {
                    $smsBuy = (int) ($ssRow['sms_buy'] ?? 0);
                    $smsBalance = (int) ($ssRow['sms_balance'] ?? 0);
                }
            } catch (Throwable $e) {
            }
        }

        api_ok([
            'institute_name' => $instName,
            'current_session_name' => $currentSessionName,
            'widgets' => $widgets,
            'total_students' => $totalStudents,
            'male_students' => $maleStudents,
            'female_students' => $femaleStudents,
            'total_new_admissions' => $totalNewAdmissions,
            'pending_admissions' => $pendingAdmissions,
            'pending_admission_list' => $pendingAdmissionList,
            'total_teachers' => $totalTeachers,
            'total_staff' => $totalStaff,
            'today_present_students' => $todayPresent,
            'today_absent_students' => $todayAbsent,
            'today_student_attendance_feed' => $todayStuAttFeed,
            'today_present_staff' => $todayPresentStaff,
            'today_staff_attendance_feed' => $todayStaffAttFeed,
            'pending_leaves' => $pendingLeaves,
            'today_collection' => $todayCollection,
            'monthly_collection' => $monthlyCollection,
            'total_due' => $totalDue,
            'sms_sent_count' => $smsSentCount,
            'sms_buy' => $smsBuy,
            'sms_balance' => $smsBalance,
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
                    'photo_url' => api_photo_url($r['photo_path'] ?? null),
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
                    'photo_url' => api_photo_url($r['photo_path'] ?? null),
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
                        COALESCE(e.name, 'Employee') AS employee_name, e.photo_path, COALESCE(d.title, e.type, 'Teacher') AS designation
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
                    'photo_url' => api_photo_url($r['photo_path'] ?? null),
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
                        MAX(fc.payment_method) AS payment_method, MAX(s.name_en) AS student_name,
                        MAX(s.student_id) AS student_code, MAX(s.photo_path) AS student_photo_path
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
                    'student_photo_url' => api_photo_url($r['student_photo_path'] ?? null),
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

        // Ensure exam_routines table exists matching admin/result_exam_routine.php
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS exam_routines (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    session_id INT DEFAULT NULL,
                    class_id INT NOT NULL,
                    shift_id INT NOT NULL DEFAULT 0,
                    section_id INT NOT NULL DEFAULT 0,
                    term_id INT NOT NULL,
                    part_id INT NOT NULL DEFAULT 0,
                    subject_id INT NOT NULL,
                    exam_date DATE DEFAULT NULL,
                    start_time TIME DEFAULT NULL,
                    end_time TIME DEFAULT NULL,
                    status VARCHAR(20) NOT NULL DEFAULT 'Active',
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uniq_routine (class_id, shift_id, section_id, term_id, part_id, subject_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $e) {
        }

        $currentSessionId = 0;
        $currentSessionName = '';
        try {
            $sr = $pdo->query('SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($sr) {
                $currentSessionId = (int) ($sr['id'] ?? 0);
                $currentSessionName = (string) ($sr['session_name'] ?? '');
            }
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'save_batch')));

            if ($action === 'delete') {
                $rid = (int) ($body['id'] ?? 0);
                if ($rid <= 0) {
                    api_err('সঠিক রুটিন ID দিন।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare('DELETE FROM exam_routines WHERE id = ?')->execute([$rid]);
                api_ok(['id' => $rid], 'পরীক্ষার রুটিন সারি মুছে ফেলা হয়েছে');
            }

            if ($action === 'save_single' || $action === 'update') {
                $rid = (int) ($body['id'] ?? 0);
                $sessionId = (int) ($body['session_id'] ?? $currentSessionId);
                $classId = (int) ($body['class_id'] ?? 0);
                $shiftId = (int) ($body['shift_id'] ?? 0);
                $sectionId = (int) ($body['section_id'] ?? 0);
                $termId = (int) ($body['term_id'] ?? 0);
                $partId = (int) ($body['part_id'] ?? 0);
                $subjectId = (int) ($body['subject_id'] ?? 0);
                $examDate = trim((string) ($body['exam_date'] ?? ''));
                $startTime = trim((string) ($body['start_time'] ?? ''));
                $endTime = trim((string) ($body['end_time'] ?? ''));
                if ($examDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDate)) {
                    api_err('সঠিক তারিখ (YYYY-MM-DD) দিন।', 422, 'VALIDATION_ERROR');
                }
                $dVal = $examDate !== '' ? $examDate : null;
                $sVal = $startTime !== '' ? $startTime : null;
                $eVal = $endTime !== '' ? $endTime : null;

                if ($rid > 0) {
                    $pdo->prepare('UPDATE exam_routines SET exam_date = ?, start_time = ?, end_time = ?, status = ? WHERE id = ?')
                        ->execute([$dVal, $sVal, $eVal, 'Active', $rid]);
                    api_ok(['id' => $rid], 'পরীক্ষার রুটিন আপডেট হয়েছে');
                }
                if ($classId <= 0 || $termId <= 0 || $subjectId <= 0) {
                    api_err('শ্রেণি, পরীক্ষা ও বিষয় আবশ্যক।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare(
                    "INSERT INTO exam_routines (session_id, class_id, shift_id, section_id, term_id, part_id, subject_id, exam_date, start_time, end_time, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
                     ON DUPLICATE KEY UPDATE session_id = VALUES(session_id), exam_date = VALUES(exam_date), start_time = VALUES(start_time), end_time = VALUES(end_time), status = 'Active'"
                )->execute([$sessionId > 0 ? $sessionId : null, $classId, $shiftId, $sectionId, $termId, $partId, $subjectId, $dVal, $sVal, $eVal]);
                api_ok(['saved' => true], 'পরীক্ষার রুটিন সংরক্ষিত হয়েছে', 201);
            }

            // Batch save (matching admin/result_exam_routine.php)
            $sessionId = (int) ($body['session_id'] ?? $currentSessionId);
            $classId = (int) ($body['class_id'] ?? 0);
            $shiftId = (int) ($body['shift_id'] ?? 0);
            $sectionId = (int) ($body['section_id'] ?? 0);
            $termId = (int) ($body['term_id'] ?? 0);
            $partId = (int) ($body['part_id'] ?? 0);
            $rows = is_array($body['rows'] ?? null) ? $body['rows'] : [];
            if ($classId <= 0 || $termId <= 0) {
                api_err('শ্রেণি ও পরীক্ষা (Term) নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
            }

            $keptSubjectIds = [];
            $pdo->beginTransaction();
            try {
                $upSt = $pdo->prepare(
                    "INSERT INTO exam_routines (session_id, class_id, shift_id, section_id, term_id, part_id, subject_id, exam_date, start_time, end_time, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')
                     ON DUPLICATE KEY UPDATE session_id = VALUES(session_id), exam_date = VALUES(exam_date), start_time = VALUES(start_time), end_time = VALUES(end_time), status = 'Active'"
                );
                $savedCount = 0;
                foreach ($rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $subId = (int) ($row['subject_id'] ?? 0);
                    if ($subId <= 0) {
                        continue;
                    }
                    $included = !array_key_exists('included', $row) || !empty($row['included']);
                    if (!$included) {
                        continue;
                    }
                    $d = trim((string) ($row['exam_date'] ?? ''));
                    $stT = trim((string) ($row['start_time'] ?? ''));
                    $enT = trim((string) ($row['end_time'] ?? ''));
                    if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
                        continue;
                    }
                    $upSt->execute([
                        $sessionId > 0 ? $sessionId : null,
                        $classId,
                        $shiftId,
                        $sectionId,
                        $termId,
                        $partId,
                        $subId,
                        $d !== '' ? $d : null,
                        $stT !== '' ? $stT : null,
                        $enT !== '' ? $enT : null,
                    ]);
                    $keptSubjectIds[] = $subId;
                    $savedCount++;
                }
                if (!empty($body['prune_unchecked'])) {
                    if ($keptSubjectIds) {
                        $ph = implode(',', array_fill(0, count($keptSubjectIds), '?'));
                        $pdo->prepare(
                            "DELETE FROM exam_routines
                             WHERE class_id = ? AND shift_id = ? AND section_id = ? AND term_id = ? AND part_id = ?
                               AND subject_id NOT IN ($ph)"
                        )->execute(array_merge([$classId, $shiftId, $sectionId, $termId, $partId], $keptSubjectIds));
                    } else {
                        $pdo->prepare(
                            'DELETE FROM exam_routines WHERE class_id = ? AND shift_id = ? AND section_id = ? AND term_id = ? AND part_id = ?'
                        )->execute([$classId, $shiftId, $sectionId, $termId, $partId]);
                    }
                }
                $pdo->commit();
            } catch (Throwable $eTx) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_err('পরীক্ষার রুটিন সংরক্ষণ করা যায়নি।', 500, 'SAVE_FAILED');
            }
            api_ok(['saved_count' => $savedCount], 'পরীক্ষার রুটিন সংরক্ষিত হয়েছে');
        }

        $filterClass = (int) ($_GET['class_id'] ?? 0);
        $filterShift = (int) ($_GET['shift_id'] ?? 0);
        $filterSection = (int) ($_GET['section_id'] ?? 0);
        $filterTerm = (int) ($_GET['term_id'] ?? 0);
        $filterPart = (int) ($_GET['part_id'] ?? 0);

        $terms = [];
        $parts = [];
        $classes = [];
        $shifts = [];
        $sections = [];
        $routines = [];
        $subjectScheduleRows = [];
        $institute = ['name' => (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP'), 'address' => '', 'phone' => '', 'logo_url' => null, 'signature_url' => null];

        try {
            $ir = $pdo->query('SELECT * FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($ir) {
                $institute['name'] = (string) ($ir['institute_name'] ?? $institute['name']);
                $institute['address'] = (string) ($ir['address'] ?? '');
                $institute['phone'] = (string) ($ir['phone_number'] ?? $ir['phone'] ?? '');
                $institute['logo_url'] = api_abs_url($ir['logo_path'] ?? $ir['institute_logo'] ?? null);
            }
            $br = $pdo->query("SELECT address, phone, signature_path FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
            if ($br) {
                if ($institute['address'] === '' && !empty($br['address'])) {
                    $institute['address'] = (string) $br['address'];
                }
                if ($institute['phone'] === '' && !empty($br['phone'])) {
                    $institute['phone'] = (string) $br['phone'];
                }
                $institute['signature_url'] = api_abs_url($br['signature_path'] ?? null);
            }
        } catch (Throwable $e) {
        }

        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $shifts = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $sections = $pdo->query("SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $parts = $pdo->query("SELECT id, part_name FROM exam_parts WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        try {
            $tSt = $pdo->query("SELECT id, term_name, status, website_result_publish FROM exam_terms WHERE status = 'Active' ORDER BY `rank` ASC, id DESC LIMIT 30");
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

            $rw = ["er.status = 'Active'"];
            $rp = [];
            if ($filterClass > 0) {
                $rw[] = 'er.class_id = ?';
                $rp[] = $filterClass;
            }
            if ($filterShift > 0) {
                $rw[] = 'er.shift_id = ?';
                $rp[] = $filterShift;
            }
            if ($filterSection > 0) {
                $rw[] = 'er.section_id = ?';
                $rp[] = $filterSection;
            }
            if ($filterTerm > 0) {
                $rw[] = 'er.term_id = ?';
                $rp[] = $filterTerm;
            }
            if ($filterPart > 0) {
                $rw[] = 'er.part_id = ?';
                $rp[] = $filterPart;
            }
            if ($currentSessionId > 0) {
                $rw[] = '(er.session_id IS NULL OR er.session_id = 0 OR er.session_id = ?)';
                $rp[] = $currentSessionId;
            }

            $rSt = $pdo->prepare(
                "SELECT er.id, er.class_id, er.shift_id, er.section_id, er.term_id, er.part_id, er.subject_id,
                        er.exam_date, er.start_time, er.end_time,
                        COALESCE(ac.class_name, '') AS class_name,
                        COALESCE(ash.shift_name, '') AS shift_name,
                        COALESCE(asec.section_name, '') AS section_name,
                        COALESCE(et.term_name, '') AS term_name,
                        COALESCE(ep.part_name, '') AS part_name,
                        COALESCE(sub.subject_name, '') AS subject_name,
                        COALESCE(sub.subject_code, '') AS subject_code
                 FROM exam_routines er
                 LEFT JOIN academic_classes ac ON ac.id = er.class_id
                 LEFT JOIN academic_shifts ash ON ash.id = er.shift_id
                 LEFT JOIN academic_sections asec ON asec.id = er.section_id
                 LEFT JOIN exam_terms et ON et.id = er.term_id
                 LEFT JOIN exam_parts ep ON ep.id = er.part_id
                 LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                 WHERE " . implode(' AND ', $rw) . "
                 ORDER BY er.exam_date IS NULL, er.exam_date ASC, er.start_time ASC, sub.sort_order ASC, er.id ASC
                 LIMIT 250"
            );
            $rSt->execute($rp);
            foreach ($rSt->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                $dRaw = trim((string) ($rr['exam_date'] ?? ''));
                $sRaw = trim((string) ($rr['start_time'] ?? ''));
                $eRaw = trim((string) ($rr['end_time'] ?? ''));
                $routines[] = [
                    'id' => (int) $rr['id'],
                    'class_id' => (int) $rr['class_id'],
                    'shift_id' => (int) $rr['shift_id'],
                    'section_id' => (int) $rr['section_id'],
                    'term_id' => (int) $rr['term_id'],
                    'part_id' => (int) $rr['part_id'],
                    'subject_id' => (int) $rr['subject_id'],
                    'exam_date' => $dRaw,
                    'exam_date_formatted' => $dRaw !== '' ? date('d M Y', strtotime($dRaw)) : '',
                    'day' => $dRaw !== '' ? date('l', strtotime($dRaw)) : '',
                    'start_time' => $sRaw !== '' ? date('h:i A', strtotime($sRaw)) : '',
                    'end_time' => $eRaw !== '' ? date('h:i A', strtotime($eRaw)) : '',
                    'start_time_24' => $sRaw !== '' ? substr($sRaw, 0, 5) : '',
                    'end_time_24' => $eRaw !== '' ? substr($eRaw, 0, 5) : '',
                    'class_name' => (string) $rr['class_name'],
                    'shift_name' => (string) $rr['shift_name'],
                    'section_name' => (string) $rr['section_name'],
                    'term_name' => (string) $rr['term_name'],
                    'part_name' => (string) $rr['part_name'],
                    'subject_name' => (string) $rr['subject_name'],
                    'subject_code' => (string) $rr['subject_code'],
                ];
            }

            if ($filterClass > 0 && $filterTerm > 0) {
                $existingBySub = [];
                $exSt = $pdo->prepare(
                    'SELECT id, subject_id, exam_date, start_time, end_time FROM exam_routines
                     WHERE class_id = ? AND shift_id = ? AND section_id = ? AND term_id = ? AND part_id = ?'
                );
                $exSt->execute([$filterClass, $filterShift, $filterSection, $filterTerm, $filterPart]);
                foreach ($exSt->fetchAll(PDO::FETCH_ASSOC) as $exr) {
                    $existingBySub[(int) $exr['subject_id']] = $exr;
                }
                $subSt = $pdo->prepare("SELECT id, subject_name, subject_code FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
                $subSt->execute([$filterClass]);
                foreach ($subSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                    $sid = (int) $sr['id'];
                    $ex = $existingBySub[$sid] ?? null;
                    $subjectScheduleRows[] = [
                        'subject_id' => $sid,
                        'subject_name' => (string) $sr['subject_name'],
                        'subject_code' => (string) ($sr['subject_code'] ?? ''),
                        'routine_id' => $ex ? (int) $ex['id'] : 0,
                        'included' => $ex !== null || count($existingBySub) === 0,
                        'exam_date' => $ex && !empty($ex['exam_date']) ? (string) $ex['exam_date'] : '',
                        'start_time' => $ex && !empty($ex['start_time']) ? substr((string) $ex['start_time'], 0, 5) : '10:00',
                        'end_time' => $ex && !empty($ex['end_time']) ? substr((string) $ex['end_time'], 0, 5) : '12:00',
                    ];
                }
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'current_session_id' => $currentSessionId,
            'current_session_name' => $currentSessionName,
            'institute' => $institute,
            'classes' => $classes,
            'shifts' => $shifts,
            'sections' => $sections,
            'terms' => $terms,
            'parts' => $parts,
            'routines' => $routines,
            'subject_schedule_rows' => $subjectScheduleRows,
        ]);
    }

    public static function users(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $isSuper = !empty($auth['admin']['is_super_admin']);
        $myUserId = (int) ($auth['admin']['id'] ?? 0);
        $myBranchId = !empty($auth['admin']['branch_id']) ? (int) $auth['admin']['branch_id'] : null;
        if (!$isSuper && (($auth['admin']['user_type'] ?? '') !== 'Admin')) {
            api_err('ইউজার ম্যানেজমেন্টের অনুমতি নেই।', 403, 'FORBIDDEN');
        }

        try {
            require_once __DIR__ . '/../../../config/permissions.php';
            perm_ensure_tables($pdo);
        } catch (Throwable $e) {
        }
        $menuTree = [];
        try {
            $treePath = __DIR__ . '/../../../admin/inc/menu_permissions_tree.php';
            if (is_file($treePath)) {
                $loadedTree = require $treePath;
                if (is_array($loadedTree)) {
                    $menuTree = $loadedTree;
                }
            }
        } catch (Throwable $e) {
        }

        $revokeUserSessions = static function (PDO $pdo, int $uid, string $username = ''): void {
            try {
                $pdo->prepare("UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE portal = 'admin' AND user_id = ? AND revoked_at IS NULL")->execute([$uid]);
            } catch (Throwable $e) {
            }
            if ($username !== '') {
                try {
                    $pdo->prepare("UPDATE active_sessions SET status = 'ForceLogout' WHERE username = ? AND status = 'Active'")->execute([$username]);
                } catch (Throwable $e) {
                }
            }
        };

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = strtolower(trim((string) ($body['action'] ?? 'update')));

            if ($action === 'list_portal_users') {
                $ptype = strtolower(trim((string) ($body['portal_type'] ?? 'student')));
                $q = trim((string) ($body['q'] ?? ''));
                $classId = (int) ($body['class_id'] ?? 0);
                $empType = trim((string) ($body['emp_type'] ?? ''));
                $rows = [];
                try {
                    if ($ptype === 'employee') {
                        $w = ["e.status = 'Active'"];
                        $p = [];
                        if ($myBranchId) {
                            $w[] = '(e.branch_id = ? OR e.branch_id IS NULL)';
                            $p[] = $myBranchId;
                        }
                        if ($empType !== '' && $empType !== 'All') {
                            $w[] = 'e.type = ?';
                            $p[] = $empType;
                        }
                        if ($q !== '') {
                            $like = '%' . $q . '%';
                            $w[] = '(e.name LIKE ? OR e.employee_id LIKE ? OR e.mobile LIKE ?)';
                            array_push($p, $like, $like, $like);
                        }
                        $st = $pdo->prepare(
                            "SELECT e.id, e.employee_id AS code, e.name, e.type AS sub_label, e.mobile AS phone, e.photo_path,
                                    COALESCE(d.title, e.type) AS detail
                             FROM employees e
                             LEFT JOIN designations d ON d.id = e.designation_id
                             WHERE " . implode(' AND ', $w) . ' ORDER BY e.name ASC LIMIT 80'
                        );
                        $st->execute($p);
                        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                            $rows[] = [
                                'id' => (int) $r['id'],
                                'code' => (string) ($r['code'] ?? ''),
                                'name' => (string) ($r['name'] ?? ''),
                                'detail' => (string) ($r['detail'] ?? ''),
                                'phone' => (string) ($r['phone'] ?? ''),
                                'photo_url' => api_photo_url($r['photo_path'] ?? null),
                            ];
                        }
                    } else {
                        $w = ["s.status = 'Active'"];
                        $p = [];
                        if ($myBranchId) {
                            $w[] = '(s.branch_id = ? OR s.branch_id IS NULL)';
                            $p[] = $myBranchId;
                        }
                        if ($classId > 0) {
                            $w[] = 's.class_id = ?';
                            $p[] = $classId;
                        }
                        if ($q !== '') {
                            $like = '%' . $q . '%';
                            $w[] = '(s.name_en LIKE ? OR s.student_id LIKE ? OR s.roll_no LIKE ? OR s.guardian_phone LIKE ?)';
                            array_push($p, $like, $like, $like, $like);
                        }
                        $st = $pdo->prepare(
                            "SELECT s.id, s.student_id AS code, s.name_en AS name, s.roll_no, s.guardian_phone AS phone, s.photo_path,
                                    COALESCE(ac.class_name, '') AS class_name, COALESCE(asec.section_name, '') AS section_name
                             FROM students s
                             LEFT JOIN academic_classes ac ON ac.id = s.class_id
                             LEFT JOIN academic_sections asec ON asec.id = s.section_id
                             WHERE " . implode(' AND ', $w) . ' ORDER BY s.class_id ASC, CAST(s.roll_no AS UNSIGNED) ASC, s.id DESC LIMIT 80'
                        );
                        $st->execute($p);
                        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                            $rows[] = [
                                'id' => (int) $r['id'],
                                'code' => (string) ($r['code'] ?? ''),
                                'name' => (string) ($r['name'] ?? ''),
                                'detail' => trim((string) $r['class_name'] . ($r['section_name'] ? ' (' . $r['section_name'] . ')' : '') . ($r['roll_no'] ? ' · রোল ' . $r['roll_no'] : '')),
                                'phone' => (string) ($r['phone'] ?? ''),
                                'photo_url' => api_photo_url($r['photo_path'] ?? null),
                            ];
                        }
                    }
                } catch (Throwable $e) {
                }
                api_ok(['items' => $rows]);
            }

            if ($action === 'reset_portal_password') {
                if (erp_is_demo()) {
                    api_err('পাবলিক ডেমোতে পোর্টাল পাসওয়ার্ড পরিবর্তন বন্ধ আছে।', 403, 'DEMO_READ_ONLY');
                }
                $ptype = strtolower(trim((string) ($body['portal_type'] ?? 'student')));
                $targetId = (int) ($body['target_id'] ?? 0);
                $newPass = trim((string) ($body['new_password'] ?? ''));
                if ($newPass === '') {
                    $newPass = 'Erp@' . random_int(100000, 999999);
                }
                if ($targetId <= 0 || strlen($newPass) < 8) {
                    api_err('সঠিক ID ও কমপক্ষে ৮ অক্ষরের পাসওয়ার্ড দিন।', 422, 'VALIDATION_ERROR');
                }
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $brWhere = (!$isSuper && $myBranchId) ? ' AND (branch_id = ? OR branch_id IS NULL)' : '';
                $brParams = (!$isSuper && $myBranchId) ? [$myBranchId] : [];
                if ($ptype === 'employee') {
                    $chk = $pdo->prepare('SELECT id FROM employees WHERE id = ?' . $brWhere . ' LIMIT 1');
                    $chk->execute(array_merge([$targetId], $brParams));
                    if (!$chk->fetchColumn()) {
                        api_err('এই শিক্ষকের পাসওয়ার্ড রিসেটের অনুমতি নেই।', 403, 'FORBIDDEN');
                    }
                    try {
                        $pdo->prepare('UPDATE employees SET password = ?, must_change_password = 1 WHERE id = ?' . $brWhere)->execute(array_merge([$hash, $targetId], $brParams));
                    } catch (Throwable $e) {
                        $pdo->prepare('UPDATE employees SET password = ? WHERE id = ?' . $brWhere)->execute(array_merge([$hash, $targetId], $brParams));
                    }
                    try {
                        $pdo->prepare("UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE portal = 'teacher' AND actor_id = ? AND revoked_at IS NULL")->execute([$targetId]);
                    } catch (Throwable $eTok) {
                    }
                } else {
                    $chk = $pdo->prepare('SELECT id FROM students WHERE id = ?' . $brWhere . ' LIMIT 1');
                    $chk->execute(array_merge([$targetId], $brParams));
                    if (!$chk->fetchColumn()) {
                        api_err('এই শিক্ষার্থীর পাসওয়ার্ড রিসেটের অনুমতি নেই।', 403, 'FORBIDDEN');
                    }
                    try {
                        $pdo->prepare('UPDATE students SET password = ?, must_change_password = 1 WHERE id = ?' . $brWhere)->execute(array_merge([$hash, $targetId], $brParams));
                    } catch (Throwable $e) {
                        $pdo->prepare('UPDATE students SET password = ? WHERE id = ?' . $brWhere)->execute(array_merge([$hash, $targetId], $brParams));
                    }
                    try {
                        $pdo->prepare("UPDATE api_refresh_tokens SET revoked_at = NOW() WHERE portal = 'student' AND actor_id = ? AND revoked_at IS NULL")->execute([$targetId]);
                    } catch (Throwable $eTok) {
                    }
                }
                api_ok(['target_id' => $targetId, 'temp_password' => $newPass], 'পোর্টাল পাসওয়ার্ড রিসেট সম্পন্ন হয়েছে');
            }

            $validRoles = function_exists('perm_all_roles') ? perm_all_roles($pdo) : ['Admin', 'Accountant', 'Human Resource', 'Data Entry Operator', 'Canteen Staff', 'Teacher', 'Student'];

            if ($action === 'create') {
                $uname = trim((string) ($body['username'] ?? ''));
                $pass = (string) ($body['password'] ?? '');
                $fullName = mb_substr(trim((string) ($body['full_name'] ?? '')), 0, 120);
                $roleTitle = mb_substr(trim((string) ($body['role_title'] ?? '')), 0, 80);
                $email = mb_substr(trim((string) ($body['email'] ?? '')), 0, 150);
                $userType = mb_substr(trim((string) ($body['user_type'] ?? 'Admin')), 0, 30);
                $status = in_array(trim((string) ($body['status'] ?? 'Active')), ['Active', 'Inactive'], true) ? trim((string) ($body['status'] ?? 'Active')) : 'Active';
                $uBranch = $isSuper ? (!empty($body['branch_id']) ? (int) $body['branch_id'] : null) : $myBranchId;
                $expiresRaw = trim((string) ($body['expires_at'] ?? ''));
                $expiresAt = $expiresRaw !== '' ? date('Y-m-d H:i:s', strtotime($expiresRaw)) : null;

                if ($uname === '' || strlen($pass) < 8) {
                    api_err('সঠিক username ও কমপক্ষে ৮ অক্ষরের password দিন।', 422, 'VALIDATION_ERROR');
                }
                if ($userType === 'Demo' && !$isSuper) {
                    api_err('শুধুমাত্র Super Admin Demo ইউজার তৈরি করতে পারবেন।', 403, 'FORBIDDEN');
                }
                if (!in_array($userType, $validRoles, true) && $userType !== 'Demo') {
                    api_err('অবৈধ Role নির্বাচন করা হয়েছে।', 422, 'VALIDATION_ERROR');
                }
                $dup = $pdo->prepare('SELECT id FROM system_users WHERE username = ? LIMIT 1');
                $dup->execute([$uname]);
                if ($dup->fetchColumn()) {
                    api_err('এই username ইতিমধ্যে ব্যবহৃত হয়েছে।', 409, 'DUPLICATE_USER');
                }

                $permMode = strtolower(trim((string) ($body['perm_mode'] ?? 'role')));
                $restricted = ($permMode === 'custom') ? 1 : 0;
                $pdo->prepare(
                    'INSERT INTO system_users (branch_id, user_type, username, full_name, role_title, email, password, status, permissions_restricted, expires_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$uBranch, $userType, $uname, $fullName ?: $uname, $roleTitle ?: $userType, $email !== '' ? $email : null, password_hash($pass, PASSWORD_DEFAULT), $status, $restricted, $expiresAt]);
                $newUid = (int) $pdo->lastInsertId();

                if ($restricted === 1 && function_exists('perm_save_user_permissions')) {
                    $pKeys = is_array($body['perm_keys'] ?? null) ? array_map('strval', $body['perm_keys']) : [];
                    $pAdd = is_array($body['perm_add'] ?? null) ? array_map('strval', $body['perm_add']) : [];
                    $pEdit = is_array($body['perm_edit'] ?? null) ? array_map('strval', $body['perm_edit']) : [];
                    $pDel = is_array($body['perm_del'] ?? null) ? array_map('strval', $body['perm_del']) : [];
                    perm_save_user_permissions($pdo, $newUid, 1, $pKeys, $pAdd, $pEdit, $pDel);
                }
                api_ok(['id' => $newUid, 'username' => $uname], 'নতুন ইউজার তৈরি হয়েছে', 201);
            }

            if ($action === 'toggle_status') {
                $uid = (int) ($body['id'] ?? 0);
                if ($uid <= 0) {
                    api_err('সঠিক user id দিন।', 422, 'VALIDATION_ERROR');
                }
                if (!$isSuper && $uid === $myUserId) {
                    api_err('নিজের অ্যাকাউন্ট ব্লক করা যাবে না।', 422, 'SELF_ACTION_FORBIDDEN');
                }
                $uSt = $pdo->prepare('SELECT id, username, user_type, branch_id, status FROM system_users WHERE id = ? LIMIT 1');
                $uSt->execute([$uid]);
                $uRow = $uSt->fetch(PDO::FETCH_ASSOC);
                if (!$uRow) {
                    api_err('ইউজার পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                if (!$isSuper && ($uRow['user_type'] === 'Demo' || ($myBranchId && (int) ($uRow['branch_id'] ?? 0) !== $myBranchId))) {
                    api_err('এই ইউজার পরিবর্তনের অনুমতি নেই।', 403, 'FORBIDDEN');
                }
                $nextStatus = ((string) ($uRow['status'] ?? 'Active') === 'Active') ? 'Inactive' : 'Active';
                $pdo->prepare('UPDATE system_users SET status = ? WHERE id = ?')->execute([$nextStatus, $uid]);
                if ($nextStatus === 'Inactive') {
                    $revokeUserSessions($pdo, $uid, (string) $uRow['username']);
                }
                api_ok(['id' => $uid, 'status' => $nextStatus], $nextStatus === 'Inactive' ? 'ইউজার ব্লক করা হয়েছে' : 'ইউজার পুনরায় সক্রিয় হয়েছে');
            }

            if ($action === 'delete') {
                $uid = (int) ($body['id'] ?? 0);
                if ($uid <= 0) {
                    api_err('সঠিক user id দিন।', 422, 'VALIDATION_ERROR');
                }
                if (!$isSuper && $uid === $myUserId) {
                    api_err('নিজের অ্যাকাউন্ট মুছে ফেলা যাবে না।', 422, 'SELF_ACTION_FORBIDDEN');
                }
                $uSt = $pdo->prepare('SELECT id, username, user_type, branch_id FROM system_users WHERE id = ? LIMIT 1');
                $uSt->execute([$uid]);
                $uRow = $uSt->fetch(PDO::FETCH_ASSOC);
                if (!$uRow) {
                    api_err('ইউজার পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                if (!$isSuper && ($uRow['user_type'] === 'Demo' || ($myBranchId && (int) ($uRow['branch_id'] ?? 0) !== $myBranchId))) {
                    api_err('এই ইউজার মুছে ফেলার অনুমতি নেই।', 403, 'FORBIDDEN');
                }
                $revokeUserSessions($pdo, $uid, (string) $uRow['username']);
                try {
                    $pdo->prepare('DELETE FROM user_menu_permissions WHERE system_user_id = ?')->execute([$uid]);
                } catch (Throwable $e) {
                }
                $pdo->prepare('DELETE FROM system_users WHERE id = ?')->execute([$uid]);
                api_ok(['id' => $uid], 'ইউজার মুছে ফেলা হয়েছে');
            }

            if ($action === 'reset_password') {
                $uid = (int) ($body['id'] ?? 0);
                $newPass = (string) ($body['new_password'] ?? '');
                if ($uid <= 0 || strlen($newPass) < 8) {
                    api_err('সঠিক user id ও কমপক্ষে ৮ অক্ষরের পাসওয়ার্ড দিন।', 422, 'VALIDATION_ERROR');
                }
                $uSt = $pdo->prepare('SELECT id, username, user_type, branch_id FROM system_users WHERE id = ? LIMIT 1');
                $uSt->execute([$uid]);
                $uRow = $uSt->fetch(PDO::FETCH_ASSOC);
                if (!$uRow) {
                    api_err('ইউজার পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                if (!$isSuper && ($uRow['user_type'] === 'Demo' || ($myBranchId && (int) ($uRow['branch_id'] ?? 0) !== $myBranchId))) {
                    api_err('অনুমতি নেই।', 403, 'FORBIDDEN');
                }
                $pdo->prepare('UPDATE system_users SET password = ? WHERE id = ?')->execute([password_hash($newPass, PASSWORD_DEFAULT), $uid]);
                $revokeUserSessions($pdo, $uid, (string) $uRow['username']);
                api_ok(['id' => $uid], 'পাসওয়ার্ড রিসেট সম্পন্ন হয়েছে');
            }

            // Full Update
            $uid = (int) ($body['id'] ?? 0);
            if ($uid <= 0) {
                api_err('সঠিক user id দিন।', 422, 'VALIDATION_ERROR');
            }
            $uSt = $pdo->prepare('SELECT * FROM system_users WHERE id = ? LIMIT 1');
            $uSt->execute([$uid]);
            $uRow = $uSt->fetch(PDO::FETCH_ASSOC);
            if (!$uRow) {
                api_err('ইউজার পাওয়া যায়নি।', 404, 'NOT_FOUND');
            }
            if (!$isSuper && ($uRow['user_type'] === 'Demo' || ($myBranchId && (int) ($uRow['branch_id'] ?? 0) !== $myBranchId))) {
                api_err('এই ইউজার সম্পাদনার অনুমতি নেই।', 403, 'FORBIDDEN');
            }
            $uname = trim((string) ($body['username'] ?? $uRow['username']));
            $fullName = mb_substr(trim((string) ($body['full_name'] ?? $uRow['full_name'] ?? '')), 0, 120);
            $roleTitle = mb_substr(trim((string) ($body['role_title'] ?? $uRow['role_title'] ?? '')), 0, 80);
            $email = mb_substr(trim((string) ($body['email'] ?? $uRow['email'] ?? '')), 0, 150);
            $userType = mb_substr(trim((string) ($body['user_type'] ?? $uRow['user_type'])), 0, 30);
            $status = in_array(trim((string) ($body['status'] ?? $uRow['status'])), ['Active', 'Inactive'], true) ? trim((string) ($body['status'] ?? $uRow['status'])) : 'Active';
            $uBranch = $isSuper
                ? (array_key_exists('branch_id', $body) ? (!empty($body['branch_id']) ? (int) $body['branch_id'] : null) : ($uRow['branch_id'] ? (int) $uRow['branch_id'] : null))
                : $myBranchId;
            $expiresAt = array_key_exists('expires_at', $body)
                ? (trim((string) ($body['expires_at'] ?? '')) !== '' ? date('Y-m-d H:i:s', strtotime((string) $body['expires_at'])) : null)
                : ($uRow['expires_at'] ?? null);

            if (!$isSuper && $uid === $myUserId) {
                $status = 'Active';
                $userType = (string) $uRow['user_type'];
            }
            if (!$isSuper && ($userType === 'Demo' || !in_array($userType, $validRoles, true))) {
                $userType = (string) $uRow['user_type'];
            }
            if ($uname !== (string) $uRow['username']) {
                $dup = $pdo->prepare('SELECT id FROM system_users WHERE username = ? AND id <> ? LIMIT 1');
                $dup->execute([$uname, $uid]);
                if ($dup->fetchColumn()) {
                    api_err('এই username ইতিমধ্যে ব্যবহৃত হয়েছে।', 409, 'DUPLICATE_USER');
                }
            }
            $newPass = (string) ($body['password'] ?? '');
            if ($newPass !== '' && strlen($newPass) < 8) {
                api_err('নতুন পাসওয়ার্ড কমপক্ষে ৮ অক্ষরের হতে হবে।', 422, 'VALIDATION_ERROR');
            }

            if ($newPass !== '') {
                $pdo->prepare(
                    'UPDATE system_users SET branch_id = ?, user_type = ?, username = ?, full_name = ?, role_title = ?, email = ?, password = ?, status = ?, expires_at = ? WHERE id = ?'
                )->execute([$uBranch, $userType, $uname, $fullName, $roleTitle, $email !== '' ? $email : null, password_hash($newPass, PASSWORD_DEFAULT), $status, $expiresAt, $uid]);
                $revokeUserSessions($uid, $uname);
            } else {
                $pdo->prepare(
                    'UPDATE system_users SET branch_id = ?, user_type = ?, username = ?, full_name = ?, role_title = ?, email = ?, status = ?, expires_at = ? WHERE id = ?'
                )->execute([$uBranch, $userType, $uname, $fullName, $roleTitle, $email !== '' ? $email : null, $status, $expiresAt, $uid]);
            }

            if (array_key_exists('perm_mode', $body) && function_exists('perm_save_user_permissions')) {
                $permMode = strtolower(trim((string) $body['perm_mode']));
                if ($permMode === 'custom') {
                    $pKeys = is_array($body['perm_keys'] ?? null) ? array_map('strval', $body['perm_keys']) : [];
                    $pAdd = is_array($body['perm_add'] ?? null) ? array_map('strval', $body['perm_add']) : [];
                    $pEdit = is_array($body['perm_edit'] ?? null) ? array_map('strval', $body['perm_edit']) : [];
                    $pDel = is_array($body['perm_del'] ?? null) ? array_map('strval', $body['perm_del']) : [];
                    perm_save_user_permissions($pdo, $uid, 1, $pKeys, $pAdd, $pEdit, $pDel);
                } else {
                    $pdo->prepare('UPDATE system_users SET permissions_restricted = 0 WHERE id = ?')->execute([$uid]);
                    $pdo->prepare('DELETE FROM user_menu_permissions WHERE system_user_id = ?')->execute([$uid]);
                }
            }
            if ($status === 'Inactive') {
                $revokeUserSessions($pdo, $uid, $uname);
            }
            api_ok(['id' => $uid], 'ব্যবহারকারীর তথ্য আপডেট হয়েছে');
        }

        // GET admin/users
        $fBranch = (int) ($_GET['branch_id'] ?? 0);
        $fRole = trim((string) ($_GET['user_type'] ?? ''));
        $fStatus = trim((string) ($_GET['status'] ?? ''));
        $fQ = trim((string) ($_GET['q'] ?? ''));

        $branches = [];
        try {
            $branches = $pdo->query("SELECT id, branch_name, short_name FROM branches WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $roles = [];
        $rolePermMap = [];
        $roleRestrictedMap = [];
        try {
            foreach ($pdo->query('SELECT user_type, restricted FROM role_permission_settings')->fetchAll(PDO::FETCH_ASSOC) as $rs) {
                $roleRestrictedMap[(string) $rs['user_type']] = !empty($rs['restricted']);
            }
            foreach ($pdo->query('SELECT user_type, page_key, can_add, can_edit, can_delete FROM role_menu_permissions')->fetchAll(PDO::FETCH_ASSOC) as $rp) {
                $rolePermMap[(string) $rp['user_type']][(string) $rp['page_key']] = [
                    'add' => !empty($rp['can_add']),
                    'edit' => !empty($rp['can_edit']),
                    'delete' => !empty($rp['can_delete']),
                ];
            }
        } catch (Throwable $e) {
        }
        try {
            $cntByRole = [];
            foreach ($pdo->query('SELECT user_type, COUNT(*) AS c FROM system_users GROUP BY user_type')->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $cntByRole[(string) $cr['user_type']] = (int) $cr['c'];
            }
            $srRows = $pdo->query('SELECT role_name, description, is_system FROM system_roles ORDER BY is_system DESC, role_name ASC')->fetchAll(PDO::FETCH_ASSOC);
            foreach ($srRows as $sr) {
                $rn = (string) $sr['role_name'];
                if ($rn === 'Demo' && !$isSuper) {
                    continue;
                }
                $roles[] = [
                    'role_name' => $rn,
                    'description' => api_str_or_null($sr['description'] ?? null),
                    'is_system' => !empty($sr['is_system']),
                    'is_privileged' => in_array($rn, ['Admin', 'Demo'], true),
                    'restricted' => !empty($roleRestrictedMap[$rn]),
                    'allowed_count' => count($rolePermMap[$rn] ?? []),
                    'user_count' => $cntByRole[$rn] ?? 0,
                    'perm_rows' => $rolePermMap[$rn] ?? new stdClass(),
                ];
            }
        } catch (Throwable $e) {
        }

        $employeesForLink = [];
        try {
            $ew = ["e.status = 'Active'"];
            $ep = [];
            if ($myBranchId) {
                $ew[] = '(e.branch_id = ? OR e.branch_id IS NULL)';
                $ep[] = $myBranchId;
            }
            $eSt = $pdo->prepare(
                "SELECT e.id, e.employee_id, e.name, e.email, e.mobile, e.branch_id, e.type, e.photo_path, COALESCE(d.title, e.type) AS designation
                 FROM employees e
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE " . implode(' AND ', $ew) . ' ORDER BY e.name ASC LIMIT 150'
            );
            $eSt->execute($ep);
            foreach ($eSt->fetchAll(PDO::FETCH_ASSOC) as $er) {
                $employeesForLink[] = [
                    'id' => (int) $er['id'],
                    'employee_id' => (string) ($er['employee_id'] ?? ''),
                    'name' => (string) ($er['name'] ?? ''),
                    'designation' => (string) ($er['designation'] ?? ''),
                    'email' => (string) ($er['email'] ?? ''),
                    'mobile' => (string) ($er['mobile'] ?? ''),
                    'branch_id' => !empty($er['branch_id']) ? (int) $er['branch_id'] : null,
                    'type' => (string) ($er['type'] ?? ''),
                    'photo_url' => api_photo_url($er['photo_path'] ?? null),
                ];
            }
        } catch (Throwable $e) {
        }

        $userPermMap = [];
        try {
            foreach ($pdo->query('SELECT system_user_id, page_key, can_add, can_edit, can_delete FROM user_menu_permissions')->fetchAll(PDO::FETCH_ASSOC) as $up) {
                $userPermMap[(int) $up['system_user_id']][(string) $up['page_key']] = [
                    'add' => !empty($up['can_add']),
                    'edit' => !empty($up['can_edit']),
                    'delete' => !empty($up['can_delete']),
                ];
            }
        } catch (Throwable $e) {
        }

        $items = [];
        try {
            $uw = ['1=1'];
            $up = [];
            if (!$isSuper) {
                $uw[] = "u.user_type <> 'Demo'";
                if ($myBranchId) {
                    $uw[] = 'u.branch_id = ?';
                    $up[] = $myBranchId;
                }
            }
            if ($fBranch > 0) {
                $uw[] = 'u.branch_id = ?';
                $up[] = $fBranch;
            }
            if ($fRole !== '' && $fRole !== 'All') {
                $uw[] = 'u.user_type = ?';
                $up[] = $fRole;
            }
            if ($fStatus !== '' && $fStatus !== 'All') {
                $uw[] = 'u.status = ?';
                $up[] = $fStatus;
            }
            if ($fQ !== '') {
                $like = '%' . $fQ . '%';
                $uw[] = '(u.username LIKE ? OR u.full_name LIKE ? OR u.email LIKE ? OR u.role_title LIKE ?)';
                array_push($up, $like, $like, $like, $like);
            }
            $st = $pdo->prepare(
                "SELECT u.id, u.branch_id, COALESCE(b.branch_name, '') AS branch_name, u.username, u.full_name, u.role_title,
                        u.user_type, u.email, u.status, u.expires_at, u.last_login, COALESCE(u.permissions_restricted, 0) AS permissions_restricted
                 FROM system_users u
                 LEFT JOIN branches b ON b.id = u.branch_id
                 WHERE " . implode(' AND ', $uw) . '
                 ORDER BY u.id ASC LIMIT 150'
            );
            $st->execute($up);
            $nowTs = time();
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $uid = (int) $r['id'];
                $ut = (string) ($r['user_type'] ?? 'Staff');
                $isRest = !empty($r['permissions_restricted']);
                $uPerms = $userPermMap[$uid] ?? [];
                $expRaw = api_str_or_null($r['expires_at'] ?? null);
                $isExp = $expRaw !== null && strtotime($expRaw) !== false && strtotime($expRaw) < $nowTs;
                if ($isRest) {
                    $permSource = 'custom';
                } elseif (!empty($roleRestrictedMap[$ut])) {
                    $permSource = 'role';
                } elseif (in_array($ut, ['Admin', 'Demo'], true)) {
                    $permSource = 'privileged';
                } else {
                    $permSource = 'locked';
                }
                $items[] = [
                    'id' => $uid,
                    'branch_id' => !empty($r['branch_id']) ? (int) $r['branch_id'] : null,
                    'branch_name' => (string) ($r['branch_name'] ?? ''),
                    'username' => (string) ($r['username'] ?? ''),
                    'full_name' => (string) ($r['full_name'] ?? ''),
                    'role_title' => (string) ($r['role_title'] ?? ''),
                    'user_type' => $ut,
                    'email' => (string) ($r['email'] ?? ''),
                    'status' => (string) ($r['status'] ?? 'Active'),
                    'expires_at' => $expRaw,
                    'is_expired' => $isExp,
                    'last_login' => api_str_or_null($r['last_login'] ?? null),
                    'permissions_restricted' => $isRest,
                    'perm_source' => $permSource,
                    'custom_perm_count' => count($uPerms),
                    'perm_rows' => $uPerms ?: new stdClass(),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'is_super_admin' => $isSuper,
            'my_user_id' => $myUserId,
            'my_branch_id' => $myBranchId,
            'branches' => $branches,
            'roles' => $roles,
            'role_title_presets' => ['Principal', 'Vice Principal', 'Admin', 'Accountant', 'Academic Coordinator', 'Office Staff', 'Librarian', 'Hostel Warden'],
            'employees_for_link' => $employeesForLink,
            'menu_tree' => $menuTree,
            'items' => $items,
        ]);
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