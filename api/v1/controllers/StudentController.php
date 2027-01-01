<?php
declare(strict_types=1);

class StudentController
{
    private static function requireModule(string $moduleKey): void
    {
        if (!sp_module_enabled($moduleKey)) {
            api_err('এই মডিউলটি আপনার স্কুলের জন্য সক্রিয় নয়।', 403, 'MODULE_DISABLED');
        }
    }

    public static function switchChild(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        $body = api_read_json_body();
        $targetId = (int) ($body['student_id'] ?? $body['child_id'] ?? 0);
        if ($targetId <= 0 || !in_array($targetId, $auth['siblings'], true)) {
            api_err('নির্বাচিত শিক্ষার্থীর অ্যাক্সেস নেই।', 403, 'INVALID_CHILD');
        }
        $st = $pdo->prepare("SELECT * FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
        $st->execute([$targetId]);
        $child = $st->fetch(PDO::FETCH_ASSOC);
        if (!$child) {
            api_err('শিক্ষার্থী সক্রিয় পাওয়া যায়নি।', 404, 'CHILD_NOT_FOUND');
        }
        $accessToken = api_jwt_issue([
            'portal' => 'student',
            'uid' => (int) $child['id'],
            'siblings' => $auth['siblings'],
            'branch_id' => (int) ($auth['claims']['branch_id'] ?? ($child['branch_id'] ?? 0)),
        ], 1800);

        api_ok([
            'access_token' => $accessToken,
            'expires_in' => 1800,
            'user' => AuthController::studentSummaryPayload($pdo, $child),
            'children' => AuthController::childrenList($pdo, $auth['siblings']),
        ], 'সন্তানের প্রোফাইল পরিবর্তন করা হয়েছে');
    }

    public static function dashboard(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $stuPk = (int) $stu['id'];
        $sessionId = (int) ($stu['session_id'] ?? 0);
        $classId = (int) ($stu['class_id'] ?? 0);

        // Today attendance & current month summary
        $todayStatus = null;
        $monthPresent = 0;
        $monthAbsent = 0;
        $monthLate = 0;
        if (sp_module_enabled('attendance')) {
            try {
                $q = $pdo->prepare('SELECT status FROM student_daily_attendance WHERE student_id = ? AND attendance_date = CURDATE() LIMIT 1');
                $q->execute([$stuPk]);
                $todayStatus = api_str_or_null($q->fetchColumn());

                $mQ = $pdo->prepare(
                    "SELECT status, COUNT(*) AS cnt FROM student_daily_attendance
                     WHERE student_id = ? AND MONTH(attendance_date) = MONTH(CURDATE()) AND YEAR(attendance_date) = YEAR(CURDATE())
                     GROUP BY status"
                );
                $mQ->execute([$stuPk]);
                foreach ($mQ->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    if ($r['status'] === 'Present') {
                        $monthPresent += (int) $r['cnt'];
                    } elseif ($r['status'] === 'Late') {
                        $monthPresent += (int) $r['cnt'];
                        $monthLate += (int) $r['cnt'];
                    } elseif ($r['status'] === 'Absent') {
                        $monthAbsent += (int) $r['cnt'];
                    }
                }
            } catch (Throwable $e) {
            }
        }
        $attTotal = $monthPresent + $monthAbsent;
        $attPercent = $attTotal > 0 ? round(($monthPresent / $attTotal) * 100, 1) : 0.0;

        // Fee summary
        $duesDue = 0.0;
        $duesPaid = 0.0;
        $duesTillCurrent = 0.0;
        if (sp_module_enabled('finance')) {
            try {
                require_once __DIR__ . '/../../../admin/finance_due_report_common.php';
                dr_ensure_tables($pdo);
                $feeHeads = $pdo->query("SELECT id, ac_code, ac_head FROM finance_account_heads WHERE ac_type = 'Academic' AND has_child = 'No' AND status = 'Active' ORDER BY ac_head ASC")->fetchAll(PDO::FETCH_ASSOC);
                $ds = dr_student_summary($pdo, $stu, $sessionId, $feeHeads, (int) date('n'));
                $duesDue = round((float) ($ds['total_due'] ?? 0), 2);
                $duesTillCurrent = round((float) ($ds['till_current'] ?? 0), 2);
                $duesPaid = round(max(0.0, (float) ($ds['total_collection'] ?? 0) - $duesDue), 2);
            } catch (Throwable $e) {
            }
        }

        // Latest published exam result (respects exam-fee eligibility just like web)
        $latestResult = null;
        if (sp_module_enabled('result')) {
            try {
                require_once __DIR__ . '/../../../config/report_card_helpers.php';
                require_once __DIR__ . '/../../../config/exam_fee_helpers.php';
                ef_ensure_columns($pdo);
                $rt = $pdo->prepare(
                    "SELECT et.id, et.term_name FROM exam_terms et
                     WHERE et.session_id = ? AND et.status = 'Active' AND et.website_result_publish = 1
                       AND EXISTS (SELECT 1 FROM exam_marks em WHERE em.term_id = et.id AND em.student_id = ?)
                     ORDER BY et.rank DESC LIMIT 5"
                );
                $rt->execute([$sessionId, $stuPk]);
                $termRow = null;
                foreach ($rt->fetchAll(PDO::FETCH_ASSOC) as $candTerm) {
                    $eligCheck = ef_is_eligible($pdo, $sessionId, (int) $candTerm['id'], $classId, $stuPk);
                    if (!empty($eligCheck['eligible'])) {
                        $termRow = $candTerm;
                        break;
                    }
                }
                if ($termRow) {
                    $defs = rc_split_defs(rc_get_subject_defs($pdo, $classId, (int) $termRow['id'], 0, (int) ($stu['group_id'] ?? 0)))[0];
                    $subIds = array_keys($defs);
                    if ($subIds) {
                        $inSub = implode(',', array_fill(0, count($subIds), '?'));
                        $gSt = $pdo->prepare("SELECT grade_letter, gpa, mark_from, mark_to FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC");
                        $gSt->execute([$sessionId]);
                        $bands = $gSt->fetchAll(PDO::FETCH_ASSOC);

                        $mkSt = $pdo->prepare("SELECT subject_id, part_id, marks_obtained FROM exam_marks WHERE term_id = ? AND student_id = ? AND subject_id IN ($inSub)");
                        $mkSt->execute(array_merge([(int) $termRow['id'], $stuPk], $subIds));
                        $marksMap = [];
                        foreach ($mkSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                            $marksMap[$mr['subject_id']][$mr['part_id']] = $mr['marks_obtained'];
                        }

                        $attMap = [];
                        try {
                            $atSt = $pdo->prepare("SELECT subject_id, part_id, status FROM exam_attendance_subject WHERE term_id = ? AND student_id = ? AND subject_id IN ($inSub)");
                            $atSt->execute(array_merge([(int) $termRow['id'], $stuPk], $subIds));
                            foreach ($atSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                                $attMap[$ar['subject_id']][$ar['part_id']] = $ar['status'];
                            }
                        } catch (Throwable $e) {
                        }

                        $dPrep = rc_apply_term_monthly_and_composition($pdo, $classId, (int) $termRow['id'], 0, $defs, [$stuPk => $marksMap], [$stuPk => $attMap], [$stuPk]);
                        $defs = $dPrep['defs'];
                        $marksMap = $dPrep['marks'][$stuPk] ?? [];
                        $attMap = $dPrep['att'][$stuPk] ?? [];

                        $res = rc_student_result($defs, $marksMap, $attMap, $bands, rc_excluded_subjects($pdo, $defs, (int) $termRow['id'], $stuPk));
                        $latestResult = [
                            'term_id' => (int) $termRow['id'],
                            'term_name' => (string) $termRow['term_name'],
                            'gpa' => !empty($res['overall_fail']) ? 0.0 : (float) ($res['overall_gpa'] ?? 0.0),
                            'grade' => (string) ($res['overall_gl'] ?? 'F'),
                            'percentage' => (float) ($res['percentage'] ?? 0.0),
                            'passed' => empty($res['overall_fail']),
                            'attendance' => rc_resolve_student_attendance($pdo, $stuPk, (int) $termRow['id'], $classId),
                        ];
                    }
                }
            } catch (Throwable $e) {
            }
        }

        // Latest 5 notices
        $notices = [];
        try {
            $nWhere = ['is_active = 1'];
            $nParams = [];
            if (!empty($stu['branch_id'])) {
                $nWhere[] = '(branch_id IS NULL OR branch_id = ?)';
                $nParams[] = (int) $stu['branch_id'];
            }
            $nSt = $pdo->prepare(
                'SELECT id, title, notice_date, attachment_path FROM notices WHERE ' . implode(' AND ', $nWhere) . ' ORDER BY notice_date DESC, id DESC LIMIT 5'
            );
            $nSt->execute($nParams);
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

        // Today's class routine
        $todayRoutine = [];
        if (sp_module_enabled('routine')) {
            try {
                require_once __DIR__ . '/../../../config/subject_religion.php';
                sr_ensure($pdo);
                $todayName = date('l');
                $rw = ['r.class_id = ?', 'r.section_id = ?', "r.status = 'Active'"];
                $rp = [$classId, (int) ($stu['section_id'] ?? 0)];
                if (!empty($stu['shift_id'])) {
                    $rw[] = '(r.shift_id IS NULL OR r.shift_id = 0 OR r.shift_id = ?)';
                    $rp[] = (int) $stu['shift_id'];
                }
                if (!empty($stu['branch_id'])) {
                    $rw[] = '(r.branch_id IS NULL OR r.branch_id = ?)';
                    $rp[] = (int) $stu['branch_id'];
                }
                $rSt = $pdo->prepare(
                    "SELECT r.id, r.routine_days, r.start_time, r.end_time, r.has_break,
                            sub.subject_name, sub.religion AS subject_religion, e.name AS teacher_name
                     FROM routines r
                     LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                     LEFT JOIN employees e ON e.id = r.teacher_id
                     WHERE " . implode(' AND ', $rw) . " ORDER BY r.start_time ASC"
                );
                $rSt->execute($rp);
                foreach ($rSt->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                    if (!sr_applicable($rr['subject_religion'] ?? '', $stu['religion'] ?? '')) {
                        continue;
                    }
                    $days = array_map('trim', explode(',', (string) $rr['routine_days']));
                    if (in_array($todayName, $days, true)) {
                        $todayRoutine[] = [
                            'id' => (int) $rr['id'],
                            'subject_name' => (string) ($rr['subject_name'] ?? ''),
                            'teacher_name' => (string) ($rr['teacher_name'] ?? ''),
                            'start_time' => $rr['start_time'] ? date('h:i A', strtotime((string) $rr['start_time'])) : '',
                            'end_time' => $rr['end_time'] ? date('h:i A', strtotime((string) $rr['end_time'])) : '',
                            'has_break' => !empty($rr['has_break']),
                        ];
                    }
                }
            } catch (Throwable $e) {
            }
        }

        // Pending homework count
        $pendingHomework = 0;
        if (sp_module_enabled('elearning')) {
            try {
                $hwSt = $pdo->prepare(
                    "SELECT COUNT(*) FROM elearning_homework h
                     LEFT JOIN elearning_homework_submissions s ON s.homework_id = h.id AND s.student_id = ?
                     WHERE h.status = 'Active' AND h.class_id = ? AND (h.section_id IS NULL OR h.section_id = ?) AND s.id IS NULL"
                );
                $hwSt->execute([$stuPk, $classId, (int) ($stu['section_id'] ?? 0)]);
                $pendingHomework = (int) $hwSt->fetchColumn();
            } catch (Throwable $e) {
            }
        }

        // Upcoming holidays & store/stationery dues
        $upcomingHolidays = [];
        try {
            $uhSt = $pdo->query("SELECT id, holiday_name, start_date, end_date, holiday_type FROM academic_holidays WHERE status = 'Active' AND end_date >= CURDATE() ORDER BY start_date ASC LIMIT 5");
            $upcomingHolidays = $uhSt ? $uhSt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
        }
        $storeDue = 0.0;
        try {
            $sdSt = $pdo->prepare("SELECT COALESCE(SUM(due_amount), 0) FROM sales_invoices WHERE student_pk = ? AND due_amount > 0");
            $sdSt->execute([$stuPk]);
            $storeDue = round((float) $sdSt->fetchColumn(), 2);
        } catch (Throwable $e) {
        }

        api_ok([
            'student' => AuthController::studentSummaryPayload($pdo, $stu),
            'attendance' => [
                'today_status' => $todayStatus,
                'month_present' => $monthPresent,
                'month_absent' => $monthAbsent,
                'month_late' => $monthLate,
                'month_percentage' => $attPercent,
            ],
            'fees' => [
                'total_due' => $duesDue,
                'due_till_current' => $duesTillCurrent,
                'total_paid' => $duesPaid,
                'store_due' => $storeDue,
            ],
            'store_due' => $storeDue,
            'latest_result' => $latestResult,
            'pending_homework_count' => $pendingHomework,
            'today_routine' => $todayRoutine,
            'recent_notices' => $notices,
            'upcoming_holidays' => $upcomingHolidays,
        ]);
    }

    public static function profile(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (erp_is_demo()) {
                api_err('পাবলিক ডেমোতে প্রোফাইল পরিবর্তন বন্ধ রাখা হয়েছে।', 403, 'DEMO_READ_ONLY');
            }
            $body = api_read_json_body();
            $mobile = trim((string) ($body['mobile'] ?? ($stu['mobile'] ?? '')));
            $email = trim((string) ($body['email'] ?? ($stu['email'] ?? '')));
            $present = mb_substr(trim((string) ($body['present_address'] ?? ($stu['present_address'] ?? ''))), 0, 255);

            if ($mobile !== '' && !preg_match('/^01[3-9]\d{8}$/', $mobile)) {
                api_err('সঠিক ১১ সংখ্যার মোবাইল নাম্বার দিন (01XXXXXXXXX)।', 422, 'INVALID_PHONE');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                api_err('সঠিক ইমেইল দিন।', 422, 'INVALID_EMAIL');
            }
            $pdo->prepare('UPDATE students SET mobile = ?, email = ?, present_address = ? WHERE id = ?')
                ->execute([$mobile, $email, $present, (int) $stu['id']]);
            $st = $pdo->prepare('SELECT * FROM students WHERE id = ? LIMIT 1');
            $st->execute([(int) $stu['id']]);
            $stu = $st->fetch(PDO::FETCH_ASSOC) ?: $stu;
        }

        $summary = AuthController::studentSummaryPayload($pdo, $stu);
        $summary['gender'] = (string) ($stu['gender'] ?? '');
        $summary['religion'] = (string) ($stu['religion'] ?? '');
        $summary['blood_group'] = (string) ($stu['blood_group'] ?? '');
        $summary['date_of_birth'] = api_str_or_null($stu['dob'] ?? $stu['date_of_birth'] ?? null);
        $summary['mobile'] = (string) ($stu['mobile'] ?? '');
        $summary['email'] = (string) ($stu['email'] ?? '');
        $summary['father_name'] = (string) ($stu['father_name'] ?? '');
        $summary['father_phone'] = (string) ($stu['father_phone'] ?? '');
        $summary['mother_name'] = (string) ($stu['mother_name'] ?? '');
        $summary['mother_phone'] = (string) ($stu['mother_phone'] ?? '');
        $summary['guardian_name'] = (string) ($stu['guardian_name'] ?? '');
        $summary['nationality'] = (string) ($stu['nationality'] ?? 'Bangladeshi');
        $summary['birth_reg_no'] = (string) ($stu['birth_reg_no'] ?? '');
        $summary['status'] = (string) ($stu['status'] ?? 'Active');
        $summary['present_address'] = (string) ($stu['present_address'] ?? '');
        $summary['permanent_address'] = (string) ($stu['permanent_address'] ?? '');

        api_ok($summary, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 'প্রোফাইল আপডেট হয়েছে' : 'OK');
    }

    public static function profilePhoto(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে প্রোফাইল ছবি পরিবর্তন বন্ধ রাখা হয়েছে।', 403, 'DEMO_READ_ONLY');
        }
        $stu = $auth['student'];
        $body = api_read_json_body();
        $upload = api_extract_upload(
            ['photo', 'file', 'avatar'],
            $body,
            3 * 1024 * 1024,
            ['jpg', 'jpeg', 'png', 'webp'],
            ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']
        );
        if (!$upload) {
            api_err('আপলোড করার জন্য একটি ছবি (jpg/png/webp, সর্বোচ্চ 3MB) নির্বাচন করুন।', 422, 'MISSING_FILE');
        }
        $saved = api_save_extracted_upload($upload, tenant_upload_abs(__DIR__ . '/../../..', 'students'), tenant_upload_rel('students'));
        $relPath = $saved['rel_path'];
        $pdo->prepare('UPDATE students SET photo_path = ? WHERE id = ?')->execute([$relPath, (int) $stu['id']]);
        api_ok([
            'photo_path' => $relPath,
            'photo_url' => api_abs_url($relPath),
        ], 'প্রোফাইল ছবি সফলভাবে আপডেট হয়েছে');
    }

    public static function attendance(PDO $pdo): never
    {
        self::requireModule('attendance');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $month = max(1, min(12, (int) ($_GET['month'] ?? date('n'))));
        $year = max(2020, min(2100, (int) ($_GET['year'] ?? date('Y'))));

        $rows = [];
        $present = 0;
        $absent = 0;
        $late = 0;
        $leave = 0;
        try {
            $st = $pdo->prepare(
                "SELECT attendance_date, status, check_in_time, check_out_time
                 FROM student_daily_attendance
                 WHERE student_id = ? AND MONTH(attendance_date) = ? AND YEAR(attendance_date) = ?
                 ORDER BY attendance_date DESC"
            );
            $st->execute([(int) $stu['id'], $month, $year]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $stVal = (string) $r['status'];
                if ($stVal === 'Present') {
                    $present++;
                } elseif ($stVal === 'Late') {
                    $present++;
                    $late++;
                } elseif ($stVal === 'Leave') {
                    $leave++;
                } elseif ($stVal === 'Absent') {
                    $absent++;
                }
                $rows[] = [
                    'date' => (string) $r['attendance_date'],
                    'day' => date('l', strtotime((string) $r['attendance_date'])),
                    'status' => $stVal,
                    'check_in' => !empty($r['check_in_time']) ? date('h:i A', strtotime((string) $r['check_in_time'])) : null,
                    'check_out' => !empty($r['check_out_time']) ? date('h:i A', strtotime((string) $r['check_out_time'])) : null,
                ];
            }
        } catch (Throwable $e) {
            // Fallback if check_in_time column hasn't been added yet
            try {
                $st = $pdo->prepare(
                    "SELECT attendance_date, status FROM student_daily_attendance
                     WHERE student_id = ? AND MONTH(attendance_date) = ? AND YEAR(attendance_date) = ?
                     ORDER BY attendance_date DESC"
                );
                $st->execute([(int) $stu['id'], $month, $year]);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $stVal = (string) $r['status'];
                    if ($stVal === 'Present') {
                        $present++;
                    } elseif ($stVal === 'Late') {
                        $present++;
                        $late++;
                    } elseif ($stVal === 'Leave') {
                        $leave++;
                    } elseif ($stVal === 'Absent') {
                        $absent++;
                    }
                    $rows[] = [
                        'date' => (string) $r['attendance_date'],
                        'day' => date('l', strtotime((string) $r['attendance_date'])),
                        'status' => $stVal,
                        'check_in' => null,
                        'check_out' => null,
                    ];
                }
            } catch (Throwable $e2) {
            }
        }
        $total = $present + $absent;
        $pct = $total > 0 ? round(($present / $total) * 100, 1) : 0.0;
        api_ok([
            'month' => $month,
            'year' => $year,
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'leave' => $leave,
            'percentage' => $pct,
            'summary' => [
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'leave' => $leave,
                'percentage' => $pct,
            ],
            'records' => $rows,
        ]);
    }

    public static function routine(PDO $pdo): never
    {
        self::requireModule('routine');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $weekDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $grouped = [];
        foreach ($weekDays as $wd) {
            $grouped[$wd] = [];
        }

        try {
            require_once __DIR__ . '/../../../config/subject_religion.php';
            sr_ensure($pdo);
            $w = ['r.class_id = ?', 'r.section_id = ?', "r.status = 'Active'"];
            $p = [(int) $stu['class_id'], (int) $stu['section_id']];
            if (!empty($stu['shift_id'])) {
                $w[] = '(r.shift_id IS NULL OR r.shift_id = 0 OR r.shift_id = ?)';
                $p[] = (int) $stu['shift_id'];
            }
            if (!empty($stu['branch_id'])) {
                $w[] = '(r.branch_id IS NULL OR r.branch_id = ?)';
                $p[] = (int) $stu['branch_id'];
            }
            $st = $pdo->prepare(
                "SELECT r.id, r.routine_days, r.start_time, r.end_time, r.has_break,
                        sub.subject_name, sub.religion AS subject_religion,
                        e.name AS teacher_name, e.photo_path AS teacher_photo_path
                 FROM routines r
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 LEFT JOIN employees e ON e.id = r.teacher_id
                 WHERE " . implode(' AND ', $w) . ' ORDER BY r.start_time ASC, r.id ASC'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                if (!sr_applicable($r['subject_religion'] ?? '', $stu['religion'] ?? '')) {
                    continue;
                }
                foreach (array_filter(array_map('trim', explode(',', (string) $r['routine_days']))) as $d) {
                    if (isset($grouped[$d])) {
                        $grouped[$d][] = [
                            'id' => (int) $r['id'],
                            'subject_name' => (string) ($r['subject_name'] ?? ''),
                            'subject_religion' => (string) ($r['subject_religion'] ?? ''),
                            'teacher_name' => (string) ($r['teacher_name'] ?? ''),
                            'teacher_photo_url' => api_photo_url($r['teacher_photo_path'] ?? null),
                            'start_time' => $r['start_time'] ? date('h:i A', strtotime((string) $r['start_time'])) : '',
                            'end_time' => $r['end_time'] ? date('h:i A', strtotime((string) $r['end_time'])) : '',
                            'start_time_24' => $r['start_time'] ? substr((string) $r['start_time'], 0, 5) : '',
                            'end_time_24' => $r['end_time'] ? substr((string) $r['end_time'], 0, 5) : '',
                            'has_break' => !empty($r['has_break']),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'today' => date('l'),
            'days' => $grouped,
        ]);
    }

    public static function examRoutine(PDO $pdo): never
    {
        self::requireModule('result');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $sessionId = (int) ($stu['session_id'] ?? 0);
        if ($sessionId <= 0) {
            try {
                $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
            } catch (Throwable $e) {
            }
        }

        $terms = [];
        $parts = [];
        $rows = [];
        $selTerm = (int) ($_GET['term_id'] ?? 0);
        $selPart = (int) ($_GET['part_id'] ?? 0);

        try {
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
            $tSt->execute([$sessionId]);
            $terms = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name']], $tSt->fetchAll(PDO::FETCH_ASSOC));

            $pSt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
            $pSt->execute([$sessionId]);
            $parts = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name']], $pSt->fetchAll(PDO::FETCH_ASSOC));

            if ($selTerm <= 0 && !empty($terms)) {
                $selTerm = $terms[0]['id'];
            }
            if ($selPart <= 0 && !empty($parts)) {
                $selPart = $parts[0]['id'];
            }

            if ($selTerm > 0 && $selPart > 0) {
                $eSt = $pdo->prepare(
                    "SELECT er.*, sub.subject_name, sub.subject_code
                     FROM exam_routines er
                     LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                     WHERE er.class_id = ? AND er.section_id = ? AND er.term_id = ? AND er.part_id = ? AND er.status = 'Active'
                     ORDER BY er.exam_date IS NULL, er.exam_date ASC, er.start_time ASC, sub.sort_order ASC"
                );
                $eSt->execute([(int) $stu['class_id'], (int) $stu['section_id'], $selTerm, $selPart]);
                $raw = $eSt->fetchAll(PDO::FETCH_ASSOC);
                require_once __DIR__ . '/../../../config/subject_religion.php';
                $relMap = sr_subject_map($pdo, array_column($raw, 'subject_id'));
                foreach ($raw as $er) {
                    if (!sr_applicable($relMap[(int) $er['subject_id']] ?? '', $stu['religion'] ?? '')) {
                        continue;
                    }
                    $dRaw = trim((string) ($er['exam_date'] ?? ''));
                    $rows[] = [
                        'id' => (int) $er['id'],
                        'subject_name' => (string) ($er['subject_name'] ?? ''),
                        'subject_code' => (string) ($er['subject_code'] ?? ''),
                        'exam_date' => $dRaw,
                        'exam_date_formatted' => $dRaw !== '' ? date('d M Y', strtotime($dRaw)) : '',
                        'day' => $dRaw !== '' ? date('l', strtotime($dRaw)) : '',
                        'start_time' => !empty($er['start_time']) ? date('h:i A', strtotime((string) $er['start_time'])) : '',
                        'end_time' => !empty($er['end_time']) ? date('h:i A', strtotime((string) $er['end_time'])) : '',
                    ];
                }
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'terms' => $terms,
            'parts' => $parts,
            'selected_term_id' => $selTerm,
            'selected_part_id' => $selPart,
            'items' => $rows,
        ]);
    }

    public static function calendar(PDO $pdo): never
    {
        self::requireModule('academic');
        api_require_auth($pdo, 'student');
        $upcoming = [];
        $past = [];
        try {
            $u = $pdo->query("SELECT id, holiday_name, start_date, end_date, holiday_type, remarks FROM academic_holidays WHERE status = 'Active' AND end_date >= CURDATE() ORDER BY start_date ASC");
            $upcoming = $u ? $u->fetchAll(PDO::FETCH_ASSOC) : [];
            $p = $pdo->query("SELECT id, holiday_name, start_date, end_date, holiday_type, remarks FROM academic_holidays WHERE status = 'Active' AND end_date < CURDATE() ORDER BY start_date DESC LIMIT 20");
            $past = $p ? $p->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (Throwable $e) {
        }
        api_ok(['upcoming' => $upcoming, 'past' => $past]);
    }

    public static function syllabus(PDO $pdo): never
    {
        self::requireModule('academic');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $items = [];
        try {
            require_once __DIR__ . '/../../../config/subject_religion.php';
            require_once __DIR__ . '/../../../config/lesson_plan_helpers.php';
            sr_ensure($pdo);
            lp_ensure_tables($pdo);

            $plansBySub = [];
            $lpW = ["p.status = 'Approved'", 'p.class_id = ?', '(p.section_id IS NULL OR p.section_id = ?)'];
            $lpP = [(int) ($stu['class_id'] ?? 0), (int) ($stu['section_id'] ?? 0)];
            if (!empty($stu['branch_id'])) {
                $lpW[] = '(p.branch_id IS NULL OR p.branch_id = ?)';
                $lpP[] = (int) $stu['branch_id'];
            }
            $pSt = $pdo->prepare('SELECT p.id, p.subject_id, p.title, p.lesson_date FROM elearning_lesson_plans p WHERE ' . implode(' AND ', $lpW) . ' ORDER BY p.lesson_date ASC, p.id ASC');
            $pSt->execute($lpP);
            foreach ($pSt->fetchAll(PDO::FETCH_ASSOC) as $pl) {
                $plansBySub[(int) $pl['subject_id']][] = [
                    'id' => (int) $pl['id'],
                    'title' => (string) $pl['title'],
                    'lesson_date' => api_str_or_null($pl['lesson_date'] ?? null),
                ];
            }

            try {
                $sSt = $pdo->prepare("SELECT id, subject_name, subject_code, subject_type, full_marks, pass_marks, group_id, religion FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY sort_order ASC, id ASC");
                $sSt->execute([(int) $stu['class_id']]);
            } catch (Throwable $eSort) {
                $sSt = $pdo->prepare("SELECT id, subject_name, subject_code, subject_type, full_marks, group_id, religion FROM academic_subjects WHERE class_id = ? AND status = 'Active' ORDER BY id ASC");
                $sSt->execute([(int) $stu['class_id']]);
            }
            $gid = (int) ($stu['group_id'] ?? 0);
            foreach ($sSt->fetchAll(PDO::FETCH_ASSOC) as $sub) {
                $sg = (int) ($sub['group_id'] ?? 0);
                if ($gid > 0 && $sg > 0 && $sg !== $gid) {
                    continue;
                }
                if (!sr_applicable($sub['religion'] ?? '', $stu['religion'] ?? '')) {
                    continue;
                }
                $sid = (int) $sub['id'];
                $items[] = [
                    'id' => $sid,
                    'subject_name' => (string) $sub['subject_name'],
                    'subject_code' => (string) ($sub['subject_code'] ?? ''),
                    'subject_type' => (string) ($sub['subject_type'] ?? 'Compulsory'),
                    'full_marks' => (int) ($sub['full_marks'] ?? 100),
                    'pass_marks' => (int) ($sub['pass_marks'] ?? 33),
                    'topics' => array_slice($plansBySub[$sid] ?? [], 0, 10),
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['subjects' => $items, 'items' => $items]);
    }

    public static function teachers(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $classId = (int) ($stu['class_id'] ?? 0);
        $sectionId = (int) ($stu['section_id'] ?? 0);
        $shiftId = (int) ($stu['shift_id'] ?? 0);
        $branchId = !empty($stu['branch_id']) ? (int) $stu['branch_id'] : null;

        $teachers = [];
        try {
            $params = [$classId];
            $extra = '';
            if ($sectionId > 0) {
                $extra .= ' AND (r.section_id IS NULL OR r.section_id = 0 OR r.section_id = ?)';
                $params[] = $sectionId;
            }
            if ($shiftId > 0) {
                $extra .= ' AND (r.shift_id IS NULL OR r.shift_id = 0 OR r.shift_id = ?)';
                $params[] = $shiftId;
            }
            if ($branchId !== null) {
                $extra .= ' AND (r.branch_id IS NULL OR r.branch_id = ?)';
                $params[] = $branchId;
            }
            $st1 = $pdo->prepare(
                "SELECT DISTINCT e.id, e.name, e.mobile, e.email, e.photo_path, d.title AS designation, sub.subject_name
                 FROM routines r
                 INNER JOIN employees e ON e.id = r.teacher_id AND e.type = 'Teachers' AND e.status = 'Active'
                 LEFT JOIN designations d ON d.id = e.designation_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 WHERE r.class_id = ? AND r.status = 'Active' $extra"
            );
            $st1->execute($params);
            $rows = $st1->fetchAll(PDO::FETCH_ASSOC);

            try {
                $p2 = [$classId];
                $b2 = $branchId !== null ? ' AND (e.branch_id IS NULL OR e.branch_id = ?)' : '';
                if ($branchId !== null) {
                    $p2[] = $branchId;
                }
                $st2 = $pdo->prepare(
                    "SELECT DISTINCT e.id, e.name, e.mobile, e.email, e.photo_path, d.title AS designation, sub.subject_name
                     FROM teacher_subject_assignments tsa
                     INNER JOIN employees e ON e.id = tsa.employee_id AND e.type = 'Teachers' AND e.status = 'Active'
                     LEFT JOIN designations d ON d.id = e.designation_id
                     LEFT JOIN academic_subjects sub ON sub.id = tsa.subject_id
                     WHERE tsa.class_id = ? $b2"
                );
                $st2->execute($p2);
                $rows = array_merge($rows, $st2->fetchAll(PDO::FETCH_ASSOC));
            } catch (Throwable $e) {
            }

            try {
                $p3 = [$classId];
                $secCond = '';
                if ($sectionId > 0) {
                    $secCond = ' AND (ct.section_id IS NULL OR ct.section_id = 0 OR ct.section_id = ?)';
                    $p3[] = $sectionId;
                }
                $b3 = $branchId !== null ? ' AND (e.branch_id IS NULL OR e.branch_id = ?)' : '';
                if ($branchId !== null) {
                    $p3[] = $branchId;
                }
                $st3 = $pdo->prepare(
                    "SELECT DISTINCT e.id, e.name, e.mobile, e.email, e.photo_path, d.title AS designation, 'Class Teacher' AS subject_name
                     FROM class_teachers ct
                     INNER JOIN employees e ON e.id = ct.employee_id AND e.status = 'Active'
                     LEFT JOIN designations d ON d.id = e.designation_id
                     WHERE ct.class_id = ?{$secCond}{$b3}"
                );
                $st3->execute($p3);
                $rows = array_merge($rows, $st3->fetchAll(PDO::FETCH_ASSOC));
            } catch (Throwable $e) {
            }

            foreach ($rows as $r) {
                $tid = (int) $r['id'];
                if (!isset($teachers[$tid])) {
                    $teachers[$tid] = [
                        'id' => $tid,
                        'name' => (string) $r['name'],
                        'designation' => (string) ($r['designation'] ?? 'Teacher'),
                        'mobile' => (string) ($r['mobile'] ?? ''),
                        'email' => (string) ($r['email'] ?? ''),
                        'photo_url' => api_abs_url($r['photo_path'] ?? null),
                        'subjects' => [],
                    ];
                }
                if (!empty($r['subject_name']) && !in_array($r['subject_name'], $teachers[$tid]['subjects'], true)) {
                    $teachers[$tid]['subjects'][] = (string) $r['subject_name'];
                }
            }
        } catch (Throwable $e) {
        }

        api_ok(['teachers' => array_values($teachers)]);
    }

    public static function homework(PDO $pdo): never
    {
        self::requireModule('elearning');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $items = [];
        try {
            require_once __DIR__ . '/../../../config/branch_scope.php';
            branch_ensure_column($pdo, 'elearning_homework');
            $w = ["h.status = 'Active'", 'h.class_id = ?', '(h.section_id IS NULL OR h.section_id = ?)'];
            $p = [(int) $stu['id'], (int) $stu['class_id'], (int) $stu['section_id']];
            if (!empty($stu['branch_id'])) {
                $w[] = '(h.branch_id IS NULL OR h.branch_id = ?)';
                $p[] = (int) $stu['branch_id'];
            }
            $st = $pdo->prepare(
                "SELECT h.*, c.class_name, sec.section_name, sub.subject_name, e.name AS teacher_name,
                        s.id AS submission_id, s.submission_text, s.attachment_path AS submission_attachment,
                        s.status AS submission_status, s.marks, s.feedback, s.submitted_at
                 FROM elearning_homework h
                 LEFT JOIN academic_classes c ON c.id = h.class_id
                 LEFT JOIN academic_sections sec ON sec.id = h.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = h.subject_id
                 LEFT JOIN employees e ON e.id = h.teacher_id
                 LEFT JOIN elearning_homework_submissions s ON s.homework_id = h.id AND s.student_id = ?
                 WHERE " . implode(' AND ', $w) . '
                 ORDER BY h.deadline IS NULL, h.deadline DESC, h.id DESC LIMIT 100'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $items[] = [
                    'id' => (int) $r['id'],
                    'title' => (string) $r['title'],
                    'description' => (string) ($r['description'] ?? ''),
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'section_name' => (string) ($r['section_name'] ?? ''),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'teacher_name' => (string) ($r['teacher_name'] ?? ''),
                    'deadline' => api_str_or_null($r['deadline'] ?? null),
                    'expired' => !empty($r['deadline']) && strtotime((string) $r['deadline']) < time(),
                    'attachment_url' => api_abs_url($r['attachment_path'] ?? null),
                    'submission' => $r['submission_id'] ? [
                        'id' => (int) $r['submission_id'],
                        'status' => (string) ($r['submission_status'] ?? 'Submitted'),
                        'text' => (string) ($r['submission_text'] ?? ''),
                        'attachment_url' => api_abs_url($r['submission_attachment'] ?? null),
                        'marks' => $r['marks'] !== null ? (float) $r['marks'] : null,
                        'feedback' => api_str_or_null($r['feedback'] ?? null),
                        'submitted_at' => api_str_or_null($r['submitted_at'] ?? null),
                    ] : null,
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }

    public static function submitHomework(PDO $pdo): never
    {
        self::requireModule('elearning');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $body = api_read_json_body();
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
                UNIQUE KEY uniq_submission (homework_id, student_id),
                KEY idx_homework (homework_id),
                KEY idx_student (student_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $hwId = (int) ($_POST['homework_id'] ?? $body['homework_id'] ?? 0);
        $text = trim((string) ($_POST['submission_text'] ?? $body['submission_text'] ?? ''));

        $w = ['id = ?', "status = 'Active'", 'class_id = ?', '(section_id IS NULL OR section_id = ?)'];
        $p = [$hwId, (int) $stu['class_id'], (int) $stu['section_id']];
        if (!empty($stu['branch_id'])) {
            $w[] = '(branch_id IS NULL OR branch_id = ?)';
            $p[] = (int) $stu['branch_id'];
        }
        $chk = $pdo->prepare('SELECT id, deadline FROM elearning_homework WHERE ' . implode(' AND ', $w) . ' LIMIT 1');
        $chk->execute($p);
        $hwRow = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$hwRow) {
            api_err('এই হোমওয়ার্কটি আপনার জন্য সক্রিয় নয়।', 404, 'HOMEWORK_NOT_FOUND');
        }
        if (!empty($hwRow['deadline']) && strtotime((string) $hwRow['deadline']) < time()) {
            api_err('হোমওয়ার্ক জমা দেওয়ার সময়সীমা শেষ হয়ে গেছে।', 422, 'DEADLINE_PASSED');
        }

        $oldSt = $pdo->prepare('SELECT id, status, attachment_path FROM elearning_homework_submissions WHERE homework_id = ? AND student_id = ? LIMIT 1');
        $oldSt->execute([$hwId, (int) $stu['id']]);
        $oldSub = $oldSt->fetch(PDO::FETCH_ASSOC);
        if ($oldSub && ($oldSub['status'] ?? '') === 'Checked') {
            api_err('এই হোমওয়ার্কটি ইতিমধ্যে মূল্যায়ন করা হয়েছে।', 403, 'ALREADY_CHECKED');
        }

        $upload = api_extract_upload(
            ['attachment'],
            $body,
            10 * 1024 * 1024,
            ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'webp', 'zip']
        );
        if (!$upload && $text === '') {
            api_err('উত্তর লিখুন অথবা ফাইল সংযুক্ত করুন।', 422, 'EMPTY_SUBMISSION');
        }

        $path = $oldSub['attachment_path'] ?? null;
        if ($upload) {
            $saved = api_save_extracted_upload($upload, tenant_upload_abs(__DIR__ . '/../../..', 'homework_submissions'), tenant_upload_rel('homework_submissions'));
            $path = $saved['rel_path'];
        }

        $pdo->prepare(
            "INSERT INTO elearning_homework_submissions (homework_id, student_id, submission_text, attachment_path, status)
             VALUES (?, ?, ?, ?, 'Submitted')
             ON DUPLICATE KEY UPDATE submission_text = VALUES(submission_text),
                 attachment_path = COALESCE(VALUES(attachment_path), attachment_path),
                 submitted_at = CURRENT_TIMESTAMP, status = 'Submitted'"
        )->execute([$hwId, (int) $stu['id'], $text, $path]);

        api_ok(['homework_id' => $hwId], 'হোমওয়ার্ক সফলভাবে জমা হয়েছে');
    }

    public static function lessonPlans(PDO $pdo): never
    {
        self::requireModule('elearning');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $subjectId = (int) ($_GET['subject_id'] ?? 0);
        $items = [];
        try {
            require_once __DIR__ . '/../../../config/lesson_plan_helpers.php';
            lp_ensure_tables($pdo);
            $lpW = ["p.status = 'Approved'", 'p.class_id = ?', '(p.section_id IS NULL OR p.section_id = ?)'];
            $params = [(int) ($stu['class_id'] ?? 0), (int) ($stu['section_id'] ?? 0)];
            if (!empty($stu['session_id'])) {
                $lpW[] = '(p.session_id IS NULL OR p.session_id = 0 OR p.session_id = ?)';
                $params[] = (int) $stu['session_id'];
            }
            if (!empty($stu['branch_id'])) {
                $lpW[] = '(p.branch_id IS NULL OR p.branch_id = ?)';
                $params[] = (int) $stu['branch_id'];
            }
            if ($subjectId > 0) {
                $lpW[] = 'p.subject_id = ?';
                $params[] = $subjectId;
            }
            $scope = implode(' AND ', $lpW);
            $st = $pdo->prepare(
                "SELECT p.*, c.class_name, sec.section_name, sub.subject_name, e.name AS teacher_name
                 FROM elearning_lesson_plans p
                 LEFT JOIN academic_classes c ON c.id = p.class_id
                 LEFT JOIN academic_sections sec ON sec.id = p.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = p.subject_id
                 LEFT JOIN employees e ON e.id = p.teacher_id
                 WHERE $scope ORDER BY p.lesson_date DESC, p.id DESC LIMIT 100"
            );
            $st->execute($params);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ticket = api_issue_signed_ticket([
                    'portal' => 'student',
                    'uid' => (int) $stu['id'],
                    'target' => 'lesson_plan_print',
                    'params' => ['id' => (int) $r['id']],
                ], 600);
                $items[] = [
                    'id' => (int) $r['id'],
                    'subject_id' => !empty($r['subject_id']) ? (int) $r['subject_id'] : null,
                    'title' => (string) $r['title'],
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'section_name' => (string) ($r['section_name'] ?? ''),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'teacher_name' => (string) ($r['teacher_name'] ?? ''),
                    'chapter' => (string) ($r['chapter'] ?? ''),
                    'lesson_date' => api_str_or_null($r['lesson_date'] ?? null),
                    'duration_minutes' => !empty($r['duration_minutes']) ? (int) $r['duration_minutes'] : null,
                    'objectives' => (string) ($r['objectives'] ?? ''),
                    'methods' => (string) ($r['methods'] ?? ''),
                    'materials' => (string) ($r['materials'] ?? ''),
                    'activities' => (string) ($r['activities'] ?? ''),
                    'assessment' => (string) ($r['assessment'] ?? ''),
                    'homework' => (string) ($r['homework'] ?? ''),
                    'description' => (string) ($r['objectives'] ?? ''),
                    'print_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket),
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }

    public static function liveClasses(PDO $pdo): never
    {
        self::requireModule('elearning');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $items = [];
        try {
            $st = $pdo->prepare(
                "SELECT lc.*, c.class_name, sec.section_name, sub.subject_name, e.name AS teacher_name
                 FROM elearning_live_classes lc
                 LEFT JOIN academic_classes c ON c.id = lc.class_id
                 LEFT JOIN academic_sections sec ON sec.id = lc.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = lc.subject_id
                 LEFT JOIN employees e ON e.id = lc.teacher_id
                 WHERE lc.class_id = ? AND (lc.section_id IS NULL OR lc.section_id = ?)
                   AND lc.status IN ('Scheduled','Live')
                 ORDER BY FIELD(lc.status, 'Live', 'Scheduled'), lc.scheduled_at ASC LIMIT 50"
            );
            $st->execute([(int) $stu['class_id'], (int) $stu['section_id']]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ticket = api_issue_signed_ticket([
                    'portal' => 'student',
                    'uid' => (int) $stu['id'],
                    'target' => 'live_class',
                    'params' => ['id' => (int) $r['id']],
                ], 600);
                $descTxt = (string) ($r['description'] ?? '');
                $customUrl = null;
                if (preg_match('#https?://[^\s]+#i', $descTxt, $um)) {
                    $customUrl = $um[0];
                }
                $bridgeUrl = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket);
                $items[] = [
                    'id' => (int) $r['id'],
                    'title' => (string) $r['title'],
                    'description' => $descTxt,
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'section_name' => (string) ($r['section_name'] ?? ''),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'teacher_name' => (string) ($r['teacher_name'] ?? ''),
                    'scheduled_at' => (string) $r['scheduled_at'],
                    'duration_minutes' => (int) ($r['duration_minutes'] ?? 40),
                    'status' => (string) $r['status'],
                    'meeting_url' => $customUrl,
                    'join_url' => $r['status'] === 'Live' ? ($customUrl ?: $bridgeUrl) : null,
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }

    public static function recordedClasses(PDO $pdo): never
    {
        self::requireModule('elearning');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $items = [];
        try {
            require_once __DIR__ . '/../../../config/recorded_class_helpers.php';
            rc_ensure_schema($pdo);
            $w = ["r.status = 'Active'", 'r.class_id = ?', '(r.section_id IS NULL OR r.section_id = ?)'];
            $p = [(int) $stu['class_id'], (int) $stu['section_id']];
            if (!empty($stu['branch_id'])) {
                $w[] = '(r.branch_id IS NULL OR r.branch_id = ?)';
                $p[] = (int) $stu['branch_id'];
            }
            $st = $pdo->prepare(
                "SELECT r.*, c.class_name, sec.section_name, sub.subject_name
                 FROM elearning_recorded_classes r
                 LEFT JOIN academic_classes c ON c.id = r.class_id
                 LEFT JOIN academic_sections sec ON sec.id = r.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 WHERE " . implode(' AND ', $w) . ' ORDER BY r.created_at DESC LIMIT 100'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $vType = (string) ($r['video_type'] ?? 'youtube');
                $rawUrl = (string) ($r['video_url'] ?? '');
                $items[] = [
                    'id' => (int) $r['id'],
                    'title' => (string) $r['title'],
                    'description' => (string) ($r['description'] ?? ''),
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'section_name' => (string) ($r['section_name'] ?? ''),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'video_type' => $vType,
                    'video_url' => $vType === 'upload' ? (api_abs_url($rawUrl) ?? '') : $rawUrl,
                    'created_at' => (string) ($r['created_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }

    public static function results(PDO $pdo): never
    {
        self::requireModule('result');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $sessionId = (int) ($stu['session_id'] ?? 0);
        $classId = (int) ($stu['class_id'] ?? 0);
        $stuPk = (int) $stu['id'];

        $terms = [];
        $parts = [];
        $selTerm = (int) ($_GET['term_id'] ?? 0);
        $selPart = (int) ($_GET['part_id'] ?? 0);
        $subjectRows = [];
        $summary = null;
        $termAttendance = ['working_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'percentage' => 0.0, 'source' => 'none'];
        $eligibility = ['eligible' => true, 'amount' => 0.0];

        try {
            require_once __DIR__ . '/../../../config/report_card_helpers.php';
            require_once __DIR__ . '/../../../config/public_result_helpers.php';
            require_once __DIR__ . '/../../../config/subject_religion.php';
            require_once __DIR__ . '/../../../config/exam_fee_helpers.php';
            pr_ensure_result_tables($pdo);

            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' AND website_result_publish = 1 ORDER BY `rank` ASC, id ASC");
            $tSt->execute([$sessionId]);
            $terms = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name']], $tSt->fetchAll(PDO::FETCH_ASSOC));

            $pSt = $pdo->prepare("SELECT id, part_name, COALESCE(part_short_name, '') AS part_short_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
            $pSt->execute([$sessionId]);
            $filteredParts = rc_filter_assignable_parts($pdo, $pSt->fetchAll(PDO::FETCH_ASSOC), $selTerm ?: ($terms[0]['id'] ?? 0), $classId, 0, true);
            $parts = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name']], $filteredParts);

            if ($selTerm <= 0 && $terms) {
                $selTerm = $terms[0]['id'];
            }

            if ($selTerm > 0) {
                ef_ensure_columns($pdo);
                $el = ef_is_eligible($pdo, $sessionId, $selTerm, $classId, $stuPk);
                $eligibility = ['eligible' => !empty($el['eligible']), 'amount' => (float) ($el['dues'] ?? $el['amount'] ?? 0)];

                if ($eligibility['eligible']) {
                    $gSt = $pdo->prepare('SELECT grade_letter, gpa, mark_from, mark_to, remarks FROM exam_grade_points WHERE session_id = ? ORDER BY mark_from DESC');
                    $gSt->execute([$sessionId]);
                    $bands = $gSt->fetchAll(PDO::FETCH_ASSOC);

                    $computed = pr_compute_student_transcript($pdo, $stu, $sessionId, $selTerm, $selPart, $bands);
                    $termAttendance = $computed['attendance'] ?? ['working_days' => 0, 'present_days' => 0, 'absent_days' => 0, 'percentage' => 0.0, 'source' => 'none'];
                    foreach ($computed['subject_rows'] ?? [] as $sr) {
                        $subjectRows[] = [
                            'subject_name' => (string) ($sr['name'] ?? $sr['subject_name'] ?? ''),
                            'full_marks' => (float) ($sr['full'] ?? $sr['full_marks'] ?? 0),
                            'obtained_marks' => (float) ($sr['obtained'] ?? $sr['marks_obtained'] ?? 0),
                            'grade' => (string) ($sr['gl'] ?? $sr['grade_letter'] ?? ''),
                            'gpa' => (float) ($sr['gp'] ?? $sr['gpa'] ?? 0.0),
                            'passed' => empty($sr['fail']),
                            'optional' => !empty($sr['optional']),
                        ];
                    }
                    $summary = [
                        'overall_gpa' => (float) ($computed['gpa'] ?? 0.0),
                        'overall_grade' => (string) ($computed['gl'] ?? 'F'),
                        'passed' => empty($computed['fail']),
                        'obtained_total' => (float) ($computed['obtained_total'] ?? 0.0),
                        'full_total' => (float) ($computed['full_total'] ?? 0.0),
                        'percentage' => (float) ($computed['percentage'] ?? 0.0),
                        'attendance' => $termAttendance,
                    ];
                }
            }
        } catch (Throwable $e) {
        }

        $officialUrl = null;
        if ($selTerm > 0 && !empty($eligibility['eligible'])) {
            $rcTicket = api_issue_signed_ticket([
                'portal' => 'student',
                'uid' => $stuPk,
                'target' => 'report_card',
                'params' => ['term_id' => $selTerm, 'part_id' => $selPart],
            ], 300);
            $officialUrl = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($rcTicket);
        }

        $examFeeAutoReady = false;
        $manualChannels = [];
        try {
            require_once __DIR__ . '/../../../config/admission_fee_helpers.php';
            $gw = af_gateway_settings($pdo);
            $examFeeAutoReady = af_auto_gateway_ready($gw) && !erp_is_demo();
            $manualChannels = self::manualPaymentChannels($gw);
        } catch (Throwable $e) {
        }

        api_ok([
            'terms' => $terms,
            'parts' => $parts,
            'selected_term_id' => $selTerm,
            'selected_part_id' => $selPart,
            'eligibility' => $eligibility,
            'exam_fee_auto_ready' => $examFeeAutoReady,
            'manual_channels' => $manualChannels,
            'summary' => $summary,
            'attendance' => $termAttendance,
            'subjects' => $subjectRows,
            'official_url' => $officialUrl,
        ]);
    }

    private static function manualPaymentChannels(array $gw): array
    {
        if (empty($gw['manual_enabled'])) {
            return [];
        }
        $ch = [];
        if (!empty($gw['bkash_number'])) {
            $ch[] = ['method' => 'bKash', 'number' => (string) $gw['bkash_number'], 'type' => (string) ($gw['bkash_type'] ?? 'Personal')];
        }
        if (!empty($gw['nagad_number'])) {
            $ch[] = ['method' => 'Nagad', 'number' => (string) $gw['nagad_number'], 'type' => (string) ($gw['nagad_type'] ?? 'Personal')];
        }
        if (!empty($gw['mcash_number'])) {
            $ch[] = ['method' => 'IBBL mCash', 'number' => (string) $gw['mcash_number'], 'type' => (string) ($gw['mcash_type'] ?? 'Merchant')];
        }
        if (!empty($gw['cellfin_number'])) {
            $ch[] = ['method' => 'CellFin', 'number' => (string) $gw['cellfin_number'], 'type' => 'Personal'];
        }
        if (!empty($gw['ibbl_account_no'])) {
            $ch[] = ['method' => 'IBBL Bank', 'number' => (string) $gw['ibbl_account_no'], 'type' => (string) ($gw['ibbl_branch_name'] ?? 'Branch')];
        }
        return $ch;
    }

    public static function dues(PDO $pdo): never
    {
        self::requireModule('finance');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $sessionId = (int) ($stu['session_id'] ?? 0);

        $monthsList = [];
        $summaryOut = [
            'total_due' => 0.0,
            'admission_due' => 0.0,
            'till_current' => 0.0,
            'due_till_current' => 0.0,
            'total_collection' => 0.0,
            'total_paid' => 0.0,
        ];
        $receipts = [];
        $autoReady = false;
        $autoProviderLabel = '';
        $manualChannels = [];
        $manualInstructions = '';

        try {
            require_once __DIR__ . '/../../../admin/finance_due_report_common.php';
            require_once __DIR__ . '/../../../config/monthly_fee_helpers.php';
            require_once __DIR__ . '/../../../config/admission_fee_helpers.php';
            dr_ensure_tables($pdo);
            mf_ensure_tables($pdo);
            af_ensure_tables($pdo);

            $feeHeads = $pdo->query("SELECT id, ac_code, ac_head FROM finance_account_heads WHERE ac_type = 'Academic' AND has_child = 'No' AND status = 'Active' ORDER BY ac_head ASC")->fetchAll(PDO::FETCH_ASSOC);
            $curMonth = (int) date('n');
            $ds = dr_student_summary($pdo, $stu, $sessionId, $feeHeads, $curMonth);
            $tillCur = round((float) ($ds['till_current'] ?? 0), 2);
            $totCol = round((float) ($ds['total_collection'] ?? 0), 2);
            $summaryOut = [
                'total_due' => round((float) ($ds['total_due'] ?? 0), 2),
                'admission_due' => round((float) ($ds['admission_due'] ?? 0), 2),
                'till_current' => $tillCur,
                'due_till_current' => $tillCur,
                'total_collection' => $totCol,
                'total_paid' => $totCol,
            ];

            $gw = af_gateway_settings($pdo);
            $autoReady = af_auto_gateway_ready($gw) && !erp_is_demo();
            $autoProviderLabel = af_provider_label($gw['auto_provider'] ?? 'sslcommerz');
            $manualChannels = self::manualPaymentChannels($gw);
            $manualInstructions = (string) ($gw['manual_instructions'] ?? '');

            $claims = [];
            $clSt = $pdo->prepare("SELECT month, status, trx_id, method, sender_number FROM monthly_fee_online_claims WHERE student_id = ? AND session_id = ? AND method <> 'AutoGateway'");
            $clSt->execute([(int) $stu['id'], $sessionId]);
            foreach ($clSt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $claims[(int) $c['month']] = $c;
            }

            $paidByMonth = [];
            $receiptByMonth = [];
            $pmSt = $pdo->prepare(
                "SELECT month, SUM(amount) AS paid_sum, MAX(receipt_no) AS last_rc
                 FROM finance_fee_collections
                 WHERE student_id = ? AND session_id = ? AND status = 'Paid' AND month BETWEEN 1 AND 12
                 GROUP BY month"
            );
            $pmSt->execute([(int) $stu['id'], $sessionId]);
            foreach ($pmSt->fetchAll(PDO::FETCH_ASSOC) as $pm) {
                $paidByMonth[(int) $pm['month']] = round((float) ($pm['paid_sum'] ?? 0), 2);
                if (!empty($pm['last_rc'])) {
                    $receiptByMonth[(int) $pm['month']] = (string) $pm['last_rc'];
                }
            }

            $admDue = round((float) ($ds['admission_due'] ?? 0), 2);
            if ($admDue > 0) {
                $admPaid = 0.0;
                try {
                    $apSt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM finance_fee_collections WHERE student_id = ? AND session_id = ? AND status = 'Paid' AND (period_type = 'Admission' OR month = 0)");
                    $apSt->execute([(int) $stu['id'], $sessionId]);
                    $admPaid = round((float) $apSt->fetchColumn(), 2);
                } catch (Throwable $eAp) {
                }
                $monthsList[] = [
                    'month' => 0,
                    'month_name' => 'ভর্তি / সেশন ফি',
                    'payable' => round($admDue + $admPaid, 2),
                    'paid' => $admPaid,
                    'due' => $admDue,
                    'due_amount' => $admDue,
                    'online_payable_amount' => 0.0,
                    'status' => 'Due',
                    'can_pay_online' => false,
                    'can_claim_manual' => false,
                    'pending_trx_id' => null,
                    'receipt_no' => null,
                ];
            }

            foreach (dr_months() as $m => $mName) {
                $due = round((float) ($ds['month_dues'][$m] ?? 0), 2);
                $paid = $paidByMonth[(int) $m] ?? 0.0;
                $payable = round($due + $paid, 2);
                $onlineDue = $due > 0 ? round((float) mf_month_due($pdo, $stu, $sessionId, (int) $m)['due'], 2) : 0.0;
                $claim = $claims[(int) $m] ?? null;
                $status = $due <= 0
                    ? 'Paid'
                    : (($claim && $claim['status'] === 'Pending') ? 'Pending' : ($m <= $curMonth ? 'Due' : 'Upcoming'));

                $monthsList[] = [
                    'month' => (int) $m,
                    'month_name' => (string) $mName,
                    'payable' => $payable,
                    'paid' => $paid,
                    'due' => $due,
                    'due_amount' => $due,
                    'online_payable_amount' => $onlineDue,
                    'status' => $status,
                    'can_pay_online' => $due > 0 && $autoReady && $onlineDue > 0,
                    'can_claim_manual' => $due > 0 && !empty($manualChannels) && $onlineDue > 0 && !($claim && $claim['status'] === 'Pending'),
                    'pending_trx_id' => $claim['trx_id'] ?? null,
                    'receipt_no' => $receiptByMonth[(int) $m] ?? null,
                ];
            }

            $rcSt = $pdo->prepare(
                "SELECT receipt_no, SUM(amount) AS total_paid, MAX(collected_at) AS paid_at, MAX(payment_method) AS payment_method
                 FROM finance_fee_collections
                 WHERE student_id = ? AND session_id = ? AND status = 'Paid' AND receipt_no IS NOT NULL AND receipt_no <> ''
                 GROUP BY receipt_no
                 ORDER BY paid_at DESC LIMIT 30"
            );
            $rcSt->execute([(int) $stu['id'], $sessionId]);
            foreach ($rcSt->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                $rcNo = (string) $rr['receipt_no'];
                $rcTicket = api_issue_signed_ticket([
                    'portal' => 'student',
                    'uid' => (int) $stu['id'],
                    'target' => 'money_receipt',
                    'params' => ['receipt_no' => $rcNo],
                ], 600);
                $receipts[] = [
                    'receipt_no' => $rcNo,
                    'amount' => round((float) $rr['total_paid'], 2),
                    'payment_method' => (string) ($rr['payment_method'] ?? 'Cash'),
                    'paid_at' => (string) ($rr['paid_at'] ?? ''),
                    'official_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($rcTicket),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'summary' => $summaryOut,
            'auto_gateway_ready' => $autoReady,
            'auto_provider_label' => $autoProviderLabel,
            'manual_channels' => $manualChannels,
            'manual_instructions' => $manualInstructions,
            'months' => $monthsList,
            'receipts' => $receipts,
        ]);
    }

    public static function manualFeeClaim(PDO $pdo): never
    {
        self::requireModule('finance');
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে পেমেন্ট ক্লেইম বন্ধ রাখা হয়েছে।', 403, 'DEMO_PAYMENT_DISABLED');
        }
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $body = api_read_json_body();
        $month = (int) ($body['month'] ?? 0);
        $method = trim((string) ($body['method'] ?? 'bKash'));
        $senderNumber = trim((string) ($body['sender_number'] ?? ''));
        $trxId = trim((string) ($body['trx_id'] ?? ''));
        $note = trim((string) ($body['note'] ?? ''));
        if ($month < 1 || $month > 12 || $trxId === '') {
            api_err('সঠিক মাস ও Transaction ID দিন।', 422, 'VALIDATION_ERROR');
        }
        if (!in_array($method, ['bKash', 'Nagad', 'IBBL mCash', 'CellFin', 'IBBL Bank', 'Rocket'], true)) {
            $method = 'bKash';
        }
        require_once __DIR__ . '/../../../config/monthly_fee_helpers.php';
        mf_ensure_tables($pdo);
        $sessionId = (int) ($stu['session_id'] ?? 0);
        $dueInfo = mf_month_due($pdo, $stu, $sessionId, $month);
        $amount = round((float) ($dueInfo['due'] ?? 0), 2);
        if ($amount <= 0) {
            api_err('এই মাসে অনলাইন পরিশোধযোগ্য কোনো বকেয়া নেই।', 422, 'NO_DUE');
        }
        $pdo->prepare(
            "INSERT INTO monthly_fee_online_claims (student_id, session_id, class_id, month, amount, method, sender_number, trx_id, status, note)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?)
             ON DUPLICATE KEY UPDATE amount = VALUES(amount), method = VALUES(method), sender_number = VALUES(sender_number),
                trx_id = VALUES(trx_id), status = 'Pending', note = VALUES(note), submitted_at = CURRENT_TIMESTAMP"
        )->execute([
            (int) $stu['id'], $sessionId, (int) ($stu['class_id'] ?? 0), $month, $amount,
            $method, $senderNumber !== '' ? mb_substr($senderNumber, 0, 30) : null,
            mb_substr($trxId, 0, 100), $note !== '' ? mb_substr($note, 0, 255) : null,
        ]);
        api_ok(['month' => $month, 'amount' => $amount, 'trx_id' => $trxId], 'ম্যানুয়াল পেমেন্ট ক্লেইম জমা হয়েছে। অ্যাডমিন যাচাই করে অনুমোদন করবেন।', 201);
    }

    public static function examFeePayInit(PDO $pdo): never
    {
        self::requireModule('result');
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে অনলাইন পেমেন্ট বন্ধ রাখা হয়েছে।', 403, 'DEMO_PAYMENT_DISABLED');
        }
        $auth = api_require_auth($pdo, 'student');
        $body = api_read_json_body();
        $termId = (int) ($body['term_id'] ?? $_GET['term_id'] ?? 0);
        if ($termId <= 0) {
            api_err('সঠিক পরীক্ষা (Term) নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
        }
        $ticket = api_issue_signed_ticket([
            'portal' => 'student',
            'uid' => (int) $auth['student']['id'],
            'target' => 'exam_fee_pay',
            'params' => ['term_id' => $termId],
        ], 180);
        api_ok([
            'checkout_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket),
            'term_id' => $termId,
        ]);
    }

    public static function examFeeManualClaim(PDO $pdo): never
    {
        self::requireModule('result');
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে পেমেন্ট ক্লেইম বন্ধ রাখা হয়েছে।', 403, 'DEMO_PAYMENT_DISABLED');
        }
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $body = api_read_json_body();
        $termId = (int) ($body['term_id'] ?? 0);
        $method = trim((string) ($body['method'] ?? 'bKash'));
        $trxId = trim((string) ($body['trx_id'] ?? ''));
        if ($termId <= 0 || $trxId === '') {
            api_err('পরীক্ষা ও Transaction ID দিন।', 422, 'VALIDATION_ERROR');
        }
        require_once __DIR__ . '/../../../config/exam_fee_helpers.php';
        ef_ensure_tables($pdo);
        $sessionId = (int) ($stu['session_id'] ?? 0);
        $elig = ef_is_eligible($pdo, $sessionId, $termId, (int) ($stu['class_id'] ?? 0), (int) $stu['id']);
        if (!empty($elig['eligible'])) {
            api_err('এই পরীক্ষার ফি ইতিমধ্যে পরিশোধিত।', 409, 'ALREADY_ELIGIBLE');
        }
        $termRow = $pdo->prepare('SELECT fee_month, exam_fee_head_id FROM exam_terms WHERE id = ? LIMIT 1');
        $termRow->execute([$termId]);
        $tr = $termRow->fetch(PDO::FETCH_ASSOC) ?: [];
        $headId = (int) ($tr['exam_fee_head_id'] ?? 0);
        $feeMonth = (int) ($tr['fee_month'] ?? date('n'));
        $amt = round((float) ($elig['dues'] ?? $elig['amount'] ?? 0), 2);
        $pdo->prepare(
            "INSERT INTO exam_fee_online_claims (session_id, term_id, student_id, ac_head_id, month, amount, method, trx_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
             ON DUPLICATE KEY UPDATE amount = VALUES(amount), method = VALUES(method), trx_id = VALUES(trx_id), status = 'Pending', submitted_at = CURRENT_TIMESTAMP"
        )->execute([$sessionId, $termId, (int) $stu['id'], $headId, $feeMonth, $amt, mb_substr($method, 0, 20), mb_substr($trxId, 0, 100)]);
        api_ok(['term_id' => $termId, 'amount' => $amt], 'পরীক্ষার ফি-র ম্যানুয়াল ক্লেইম জমা হয়েছে।', 201);
    }

    public static function payInit(PDO $pdo): never
    {
        self::requireModule('finance');
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে অনলাইন পেমেন্ট বন্ধ রাখা হয়েছে।', 403, 'DEMO_PAYMENT_DISABLED');
        }
        $auth = api_require_auth($pdo, 'student');
        $body = api_read_json_body();
        $month = (int) ($body['month'] ?? $_GET['month'] ?? 0);
        if ($month < 1 || $month > 12) {
            api_err('সঠিক মাস নির্বাচন করুন।', 422, 'INVALID_MONTH');
        }
        $ticket = api_issue_signed_ticket([
            'portal' => 'student',
            'uid' => (int) $auth['student']['id'],
            'target' => 'fee_pay',
            'params' => ['month' => $month],
        ], 180);

        api_ok([
            'checkout_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket),
            'month' => $month,
        ]);
    }

    public static function documentUrl(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        $type = trim((string) ($_GET['type'] ?? 'report_card'));
        $allowed = ['admit_card', 'report_card', 'seat_plan', 'money_receipt', 'lesson_plan_print', 'scholarship_application_print', 'scholarship_receipt_print'];
        if (!in_array($type, $allowed, true)) {
            api_err('অবৈধ ডকুমেন্ট টাইপ।', 400, 'INVALID_DOCUMENT_TYPE');
        }
        if ($type === 'money_receipt') {
            self::requireModule('finance');
        } elseif ($type === 'lesson_plan_print') {
            self::requireModule('elearning');
        } elseif (in_array($type, ['scholarship_application_print', 'scholarship_receipt_print'], true)) {
            self::requireModule('scholarship');
        } else {
            self::requireModule('result');
        }
        $params = [
            'id' => (int) ($_GET['id'] ?? 0),
            'term_id' => (int) ($_GET['term_id'] ?? 0),
            'part_id' => (int) ($_GET['part_id'] ?? 0),
            'receipt_no' => trim((string) ($_GET['receipt_no'] ?? '')),
        ];
        $ticket = api_issue_signed_ticket([
            'portal' => 'student',
            'uid' => (int) $auth['student']['id'],
            'target' => $type,
            'params' => $params,
        ], 180);

        api_ok([
            'url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket),
            'type' => $type,
        ]);
    }

    public static function transport(PDO $pdo): never
    {
        self::requireModule('transport');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $assigned = null;
        $invoices = [];
        try {
            $st = $pdo->prepare(
                "SELECT tsa.tracking_token, tr.id AS route_id, tr.route_name, tr.vehicle_id,
                        ts.stop_name, ts.pickup_time, ts.drop_time,
                        tv.vehicle_no, tv.bus_no, tv.vehicle_name,
                        d.name AS driver_name, d.mobile AS driver_phone
                 FROM transport_student_assign tsa
                 JOIN transport_routes tr ON tr.id = tsa.route_id
                 JOIN transport_stops ts ON ts.id = tsa.stop_id
                 LEFT JOIN transport_vehicles tv ON tv.id = tr.vehicle_id
                 LEFT JOIN employees d ON d.id = tv.driver_id
                 WHERE tsa.student_id = ? AND tsa.status = 'Active' AND tr.status = 'Active'
                 LIMIT 1"
            );
            $st->execute([(int) $stu['id']]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $live = null;
                if (!empty($row['vehicle_id'])) {
                    $lSt = $pdo->prepare('SELECT lat, lng, speed_kmh, course_deg, device_time, connection_status FROM transport_vehicle_live WHERE vehicle_id = ? LIMIT 1');
                    $lSt->execute([(int) $row['vehicle_id']]);
                    $lRow = $lSt->fetch(PDO::FETCH_ASSOC);
                    if ($lRow && $lRow['lat'] !== null && $lRow['lng'] !== null) {
                        $live = [
                            'lat' => (float) $lRow['lat'],
                            'lng' => (float) $lRow['lng'],
                            'speed_kmh' => (float) ($lRow['speed_kmh'] ?? 0),
                            'course_deg' => (float) ($lRow['course_deg'] ?? 0),
                            'device_time' => api_str_or_null($lRow['device_time'] ?? null),
                            'connection_status' => (string) ($lRow['connection_status'] ?? 'Offline'),
                        ];
                    }
                }
                $tok = trim((string) ($row['tracking_token'] ?? ''));
                $assigned = [
                    'route_name' => (string) $row['route_name'],
                    'stop_name' => (string) $row['stop_name'],
                    'pickup_time' => api_str_or_null($row['pickup_time'] ?? null),
                    'drop_time' => api_str_or_null($row['drop_time'] ?? null),
                    'vehicle_name' => (string) ($row['vehicle_name'] ?: $row['vehicle_no'] ?: $row['bus_no'] ?: 'School Bus'),
                    'vehicle_no' => (string) ($row['vehicle_no'] ?? ''),
                    'bus_no' => (string) ($row['bus_no'] ?? ''),
                    'driver_name' => (string) ($row['driver_name'] ?? ''),
                    'driver_phone' => (string) ($row['driver_phone'] ?? ''),
                    'tracking_token' => $tok !== '' ? $tok : null,
                    'track_url' => $tok !== '' ? (api_base_url() . '/track.php?token=' . urlencode($tok)) : null,
                    'live' => $live,
                ];
            }
            try {
                $iSt = $pdo->prepare('SELECT id, month_year, amount, paid_amount, status FROM transport_fee_invoices WHERE student_id = ? ORDER BY month_year DESC LIMIT 12');
                $iSt->execute([(int) $stu['id']]);
                $invoices = $iSt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $eInv) {
            }
        } catch (Throwable $e) {
        }
        api_ok(['assigned' => $assigned, 'invoices' => $invoices]);
    }

    public static function notices(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $page = max(1, (int) ($_GET['p'] ?? 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $items = [];
        try {
            $w = ['is_active = 1'];
            $p = [];
            if (!empty($stu['branch_id'])) {
                $w[] = '(branch_id IS NULL OR branch_id = ?)';
                $p[] = (int) $stu['branch_id'];
            }
            $st = $pdo->prepare(
                'SELECT id, title, notice_date, body, attachment_path, attachment_name
                 FROM notices WHERE ' . implode(' AND ', $w) . '
                 ORDER BY notice_date DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset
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
        api_ok(['items' => $items, 'page' => $page]);
    }

    private static function instituteBrief(PDO $pdo, array $stu): array
    {
        $inst = [
            'institute_name' => (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP'),
            'address' => '',
            'phone' => '',
            'email' => '',
            'logo_url' => null,
        ];
        try {
            $row = $pdo->query('SELECT * FROM institute_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $inst['institute_name'] = (string) ($row['institute_name'] ?? $inst['institute_name']);
                $inst['address'] = (string) ($row['address'] ?? '');
                $inst['phone'] = (string) ($row['phone_number'] ?? $row['phone'] ?? '');
                $inst['email'] = (string) ($row['email'] ?? '');
                $lp = trim((string) ($row['logo_path'] ?? ''));
                if ($lp !== '' && is_file(__DIR__ . '/../../../' . ltrim($lp, '/'))) {
                    $inst['logo_url'] = api_abs_url($lp);
                }
            }
            if (!empty($stu['branch_id'])) {
                $bSt = $pdo->prepare('SELECT branch_name, address, phone FROM branches WHERE id = ? LIMIT 1');
                $bSt->execute([(int) $stu['branch_id']]);
                $br = $bSt->fetch(PDO::FETCH_ASSOC);
                if ($br) {
                    $inst['branch_name'] = (string) ($br['branch_name'] ?? '');
                    if (!empty($br['address'])) {
                        $inst['address'] = (string) $br['address'];
                    }
                    if (!empty($br['phone'])) {
                        $inst['phone'] = (string) $br['phone'];
                    }
                }
            }
        } catch (Throwable $e) {
        }
        return $inst;
    }

    public static function admitCard(PDO $pdo): never
    {
        self::requireModule('result');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        require_once __DIR__ . '/../../../config/exam_fee_helpers.php';
        ef_ensure_tables($pdo);

        $sessionId = (int) ($stu['session_id'] ?? 0);
        if ($sessionId <= 0) {
            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
        }
        $terms = [];
        $parts = [];
        $selTerm = (int) ($_GET['term_id'] ?? 0);
        $selPart = (int) ($_GET['part_id'] ?? 0);
        try {
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
            $tSt->execute([$sessionId]);
            $terms = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name']], $tSt->fetchAll(PDO::FETCH_ASSOC));
            $pSt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
            $pSt->execute([$sessionId]);
            $parts = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name']], $pSt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
        }
        if ($selTerm <= 0 && !empty($terms)) {
            $selTerm = $terms[0]['id'];
        }
        if ($selPart <= 0 && !empty($parts)) {
            $selPart = $parts[0]['id'];
        }

        $elig = $selTerm > 0
            ? ef_is_eligible($pdo, $sessionId, $selTerm, (int) ($stu['class_id'] ?? 0), (int) $stu['id'])
            : ['eligible' => false, 'dues' => 0, 'amount' => 0];
        $schedule = [];
        if (!empty($elig['eligible']) && $selTerm > 0) {
            try {
                require_once __DIR__ . '/../../../config/subject_religion.php';
                sr_ensure($pdo);
                $sql = "SELECT er.subject_id, er.exam_date, er.start_time, er.end_time, sub.subject_name, sub.religion AS subject_religion
                        FROM exam_routines er
                        LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                        WHERE er.class_id = ? AND er.section_id = ? AND er.term_id = ? AND er.status = 'Active'";
                $params = [(int) $stu['class_id'], (int) $stu['section_id'], $selTerm];
                if ($selPart > 0) {
                    $sql .= ' AND er.part_id = ?';
                    $params[] = $selPart;
                }
                $sql .= ' ORDER BY er.exam_date ASC, er.start_time ASC';
                $eSt = $pdo->prepare($sql);
                $eSt->execute($params);
                foreach ($eSt->fetchAll(PDO::FETCH_ASSOC) as $er) {
                    if (!sr_applicable($er['subject_religion'] ?? '', $stu['religion'] ?? '')) {
                        continue;
                    }
                    $schedule[] = [
                        'subject_name' => (string) ($er['subject_name'] ?? ''),
                        'exam_date' => (string) ($er['exam_date'] ?? ''),
                        'start_time' => !empty($er['start_time']) ? date('h:i A', strtotime((string) $er['start_time'])) : '',
                        'end_time' => !empty($er['end_time']) ? date('h:i A', strtotime((string) $er['end_time'])) : '',
                        'room_no' => '',
                    ];
                }
            } catch (Throwable $e) {
            }
        }

        $termName = '';
        foreach ($terms as $tm) {
            if ($tm['id'] === $selTerm) {
                $termName = $tm['name'];
                break;
            }
        }
        $partName = '';
        foreach ($parts as $pt) {
            if ($pt['id'] === $selPart) {
                $partName = $pt['name'];
                break;
            }
        }

        $autoReady = false;
        $manualChannels = [];
        try {
            require_once __DIR__ . '/../../../config/admission_fee_helpers.php';
            $gw = af_gateway_settings($pdo);
            $autoReady = af_auto_gateway_ready($gw) && !erp_is_demo();
            $manualChannels = self::manualPaymentChannels($gw);
        } catch (Throwable $e) {
        }

        $officialUrl = null;
        if (!empty($elig['eligible']) && $selTerm > 0) {
            $tkt = api_issue_signed_ticket([
                'portal' => 'student',
                'uid' => (int) $stu['id'],
                'target' => 'admit_card',
                'params' => ['term_id' => $selTerm, 'part_id' => $selPart],
            ], 300);
            $officialUrl = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($tkt);
        }

        api_ok([
            'terms' => $terms,
            'parts' => $parts,
            'selected_term_id' => $selTerm,
            'selected_part_id' => $selPart,
            'term_name' => $termName,
            'part_name' => $partName,
            'eligible' => !empty($elig['eligible']),
            'dues' => (float) ($elig['dues'] ?? $elig['amount'] ?? 0),
            'exam_fee_auto_ready' => $autoReady,
            'manual_channels' => $manualChannels,
            'official_url' => $officialUrl,
            'institute' => self::instituteBrief($pdo, $stu),
            'student' => AuthController::studentSummaryPayload($pdo, $stu),
            'schedule' => $schedule,
        ]);
    }

    public static function seatPlan(PDO $pdo): never
    {
        self::requireModule('result');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        require_once __DIR__ . '/../../../config/exam_fee_helpers.php';
        ef_ensure_tables($pdo);

        $sessionId = (int) ($stu['session_id'] ?? 0);
        if ($sessionId <= 0) {
            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
        }
        $terms = [];
        $parts = [];
        $selTerm = (int) ($_GET['term_id'] ?? 0);
        $selPart = (int) ($_GET['part_id'] ?? 0);
        try {
            $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
            $tSt->execute([$sessionId]);
            $terms = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name']], $tSt->fetchAll(PDO::FETCH_ASSOC));
            $pSt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
            $pSt->execute([$sessionId]);
            $parts = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name']], $pSt->fetchAll(PDO::FETCH_ASSOC));
        } catch (Throwable $e) {
        }
        if ($selTerm <= 0 && !empty($terms)) {
            $selTerm = $terms[0]['id'];
        }
        $elig = $selTerm > 0
            ? ef_is_eligible($pdo, $sessionId, $selTerm, (int) ($stu['class_id'] ?? 0), (int) $stu['id'])
            : ['eligible' => false, 'dues' => 0];
        $room = '';
        if (!empty($elig['eligible']) && $selTerm > 0) {
            try {
                $rSt = $pdo->prepare(
                    'SELECT room FROM exam_seat_rooms
                     WHERE session_id = ? AND term_id = ? AND part_id = ? AND class_id = ?
                       AND (shift_id = 0 OR shift_id = ?) AND (section_id = 0 OR section_id = ?)
                     ORDER BY (shift_id > 0) DESC, (section_id > 0) DESC LIMIT 1'
                );
                $rSt->execute([$sessionId, $selTerm, $selPart, (int) ($stu['class_id'] ?? 0), (int) ($stu['shift_id'] ?? 0), (int) ($stu['section_id'] ?? 0)]);
                $room = (string) ($rSt->fetchColumn() ?: '');
            } catch (Throwable $e) {
            }
        }
        $termName = '';
        foreach ($terms as $tm) {
            if ($tm['id'] === $selTerm) {
                $termName = $tm['name'];
                break;
            }
        }
        $autoReady = false;
        $manualChannels = [];
        try {
            require_once __DIR__ . '/../../../config/admission_fee_helpers.php';
            $gw = af_gateway_settings($pdo);
            $autoReady = af_auto_gateway_ready($gw) && !erp_is_demo();
            $manualChannels = self::manualPaymentChannels($gw);
        } catch (Throwable $e) {
        }
        $officialUrl = null;
        if (!empty($elig['eligible']) && $selTerm > 0) {
            $tkt = api_issue_signed_ticket([
                'portal' => 'student',
                'uid' => (int) $stu['id'],
                'target' => 'seat_plan',
                'params' => ['term_id' => $selTerm, 'part_id' => $selPart],
            ], 300);
            $officialUrl = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($tkt);
        }
        api_ok([
            'terms' => $terms,
            'parts' => $parts,
            'selected_term_id' => $selTerm,
            'selected_part_id' => $selPart,
            'term_name' => $termName,
            'eligible' => !empty($elig['eligible']),
            'dues' => (float) ($elig['dues'] ?? $elig['amount'] ?? 0),
            'room' => $room,
            'exam_fee_auto_ready' => $autoReady,
            'manual_channels' => $manualChannels,
            'official_url' => $officialUrl,
            'institute' => self::instituteBrief($pdo, $stu),
            'student' => AuthController::studentSummaryPayload($pdo, $stu),
        ]);
    }

    public static function receipt(PDO $pdo): never
    {
        self::requireModule('finance');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $receiptNo = trim((string) ($_GET['receipt_no'] ?? ''));
        if ($receiptNo === '') {
            api_err('Receipt number required.', 422, 'VALIDATION_ERROR');
        }
        $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) $stu['id']]));
        $ph = implode(',', array_fill(0, count($siblings), '?'));
        $items = [];
        $totalPaid = 0.0;
        $paymentDate = '';
        $paymentMethod = '';
        try {
            $sql = "SELECT fc.*, ah.ac_head AS head_name
                    FROM finance_fee_collections fc
                    LEFT JOIN finance_account_heads ah ON ah.id = fc.ac_head_id
                    WHERE fc.receipt_no = ? AND fc.student_id IN ($ph) AND fc.status = 'Paid'
                    ORDER BY fc.month ASC, fc.id ASC";
            $st = $pdo->prepare($sql);
            $st->execute(array_merge([$receiptNo], $siblings));
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $amt = (float) ($r['amount'] ?? $r['paid_amount'] ?? 0);
                $totalPaid += $amt;
                if ($paymentDate === '') {
                    $paymentDate = (string) ($r['collected_at'] ?? $r['payment_date'] ?? $r['created_at'] ?? '');
                }
                if ($paymentMethod === '') {
                    $paymentMethod = (string) ($r['payment_method'] ?? $r['method'] ?? 'Cash/Online');
                }
                $items[] = [
                    'title' => (string) ($r['head_name'] ?? 'School Fee'),
                    'month' => (int) ($r['month'] ?? 0),
                    'amount' => $amt,
                ];
            }
        } catch (Throwable $e) {
        }
        if (empty($items)) {
            api_err('রসিদ খুঁজে পাওয়া যায়নি।', 404, 'RECEIPT_NOT_FOUND');
        }
        $rcTicket = api_issue_signed_ticket([
            'portal' => 'student',
            'uid' => (int) $stu['id'],
            'target' => 'money_receipt',
            'params' => ['receipt_no' => $receiptNo],
        ], 300);
        api_ok([
            'receipt_no' => $receiptNo,
            'payment_date' => $paymentDate,
            'payment_method' => $paymentMethod,
            'total_paid' => round($totalPaid, 2),
            'items' => $items,
            'official_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($rcTicket),
            'institute' => self::instituteBrief($pdo, $stu),
            'student' => AuthController::studentSummaryPayload($pdo, $stu),
        ]);
    }

    public static function hostel(PDO $pdo): never
    {
        self::requireModule('hostel');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $stuPk = (int) $stu['id'];
        require_once __DIR__ . '/../../../config/hostel_helpers.php';
        hostel_ensure_tables($pdo);

        $stAlloc = $pdo->prepare(
            "SELECT a.*, b.name AS building_name, b.hostel_type, b.warden_name, b.warden_phone, b.curfew_time,
                    r.room_no, r.floor_label, r.room_type, bd.bed_label
             FROM hostel_allocations a
             LEFT JOIN hostel_buildings b ON b.id = a.building_id
             LEFT JOIN hostel_rooms r ON r.id = a.room_id
             LEFT JOIN hostel_beds bd ON bd.id = a.bed_id
             WHERE a.student_id = ? AND a.status = 'Active' LIMIT 1"
        );
        $stAlloc->execute([$stuPk]);
        $alloc = $stAlloc->fetch(PDO::FETCH_ASSOC) ?: null;

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!$alloc) {
                api_err('আপনি বর্তমানে কোনো হোস্টেল সিটে নিবন্ধিত নন।', 403, 'NO_HOSTEL_ALLOCATION');
            }
            $body = api_read_json_body();
            $action = trim((string) ($body['action'] ?? ''));
            if ($action === 'request_gatepass') {
                $passType = trim((string) ($body['pass_type'] ?? 'Home Visit'));
                if (!in_array($passType, hostel_pass_types(), true)) {
                    $passType = 'Home Visit';
                }
                $outDt = str_replace('T', ' ', trim((string) ($body['out_datetime'] ?? date('Y-m-d H:i'))));
                $retDt = str_replace('T', ' ', trim((string) ($body['expected_return'] ?? date('Y-m-d 18:00'))));
                $escName = trim((string) ($body['escort_name'] ?? ''));
                $escPhone = trim((string) ($body['escort_phone'] ?? ''));
                $reason = trim((string) ($body['reason'] ?? ''));
                if ($reason === '') {
                    api_err('গেট পাসের কারণ লিখুন।', 422, 'VALIDATION_ERROR');
                }
                $passNo = hostel_generate_pass_no($pdo);
                $pdo->prepare(
                    "INSERT INTO hostel_gate_passes
                     (branch_id, pass_no, student_id, allocation_id, pass_type, out_datetime, expected_return, escort_name, escort_phone, reason, status, requested_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', ?)"
                )->execute([
                    $alloc['branch_id'], $passNo, $stuPk, (int) $alloc['id'], $passType, $outDt, $retDt,
                    ($escName ?: null), ($escPhone ?: null), mb_substr($reason, 0, 255),
                    (string) ($stu['name_en'] ?? 'Student'),
                ]);
                api_ok(['pass_no' => $passNo], "গেট পাস আবেদন ({$passNo}) জমা হয়েছে।", 201);
            }
            if ($action === 'submit_complaint') {
                $cat = trim((string) ($body['category'] ?? 'Electrical'));
                $priority = trim((string) ($body['priority'] ?? 'Normal'));
                if (!in_array($priority, hostel_complaint_priorities(), true)) {
                    $priority = 'Normal';
                }
                $subject = trim((string) ($body['subject'] ?? ''));
                $desc = trim((string) ($body['description'] ?? ''));
                if ($subject === '') {
                    api_err('অভিযোগ/সমস্যার বিষয় লিখুন।', 422, 'VALIDATION_ERROR');
                }
                $ticketNo = hostel_generate_ticket_no($pdo);
                $pdo->prepare(
                    "INSERT INTO hostel_complaints
                     (branch_id, ticket_no, student_id, allocation_id, building_id, room_id, category, priority, subject, description, status, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Open', ?)"
                )->execute([
                    $alloc['branch_id'], $ticketNo, $stuPk, (int) $alloc['id'],
                    (int) $alloc['building_id'], (int) $alloc['room_id'],
                    mb_substr($cat, 0, 60), $priority, mb_substr($subject, 0, 160),
                    ($desc !== '' ? $desc : null), (string) ($stu['name_en'] ?? 'Student'),
                ]);
                api_ok(['ticket_no' => $ticketNo], "অভিযোগ ({$ticketNo}) ওয়ার্ডেনের কাছে পাঠানো হয়েছে।", 201);
            }
            api_err('Invalid hostel action.', 422, 'INVALID_ACTION');
        }

        $menuRows = [];
        $invoices = [];
        $passes = [];
        $complaints = [];
        try {
            $menuRows = $pdo->query('SELECT * FROM hostel_mess_menu ORDER BY day_of_week ASC')->fetchAll(PDO::FETCH_ASSOC);
            $stInv = $pdo->prepare('SELECT * FROM hostel_fee_invoices WHERE student_id = ? ORDER BY month_year DESC LIMIT 12');
            $stInv->execute([$stuPk]);
            foreach ($stInv->fetchAll(PDO::FETCH_ASSOC) as $inv) {
                $inv['total_amount'] = (float) ($inv['net_amount'] ?? $inv['total_amount'] ?? 0);
                $invoices[] = $inv;
            }
            $stGp = $pdo->prepare('SELECT * FROM hostel_gate_passes WHERE student_id = ? ORDER BY id DESC LIMIT 12');
            $stGp->execute([$stuPk]);
            $passes = $stGp->fetchAll(PDO::FETCH_ASSOC);
            $stCmp = $pdo->prepare('SELECT * FROM hostel_complaints WHERE student_id = ? ORDER BY id DESC LIMIT 10');
            $stCmp->execute([$stuPk]);
            $complaints = $stCmp->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }

        $categories = function_exists('hostel_complaint_categories')
            ? hostel_complaint_categories()
            : ['Electrical', 'Plumbing', 'Cleanliness', 'Food/Mess', 'Furniture', 'Security', 'Other'];

        api_ok([
            'allocation' => $alloc,
            'mess_menu' => $menuRows,
            'invoices' => $invoices,
            'gate_passes' => $passes,
            'complaints' => $complaints,
            'pass_types' => hostel_pass_types(),
            'priorities' => hostel_complaint_priorities(),
            'categories' => $categories,
            'days' => hostel_days_of_week(),
        ]);
    }

    public static function scholarships(PDO $pdo): never
    {
        self::requireModule('scholarship');
        $auth = api_require_auth($pdo, 'student');
        $stu = $auth['student'];
        $stuPk = (int) $stu['id'];
        require_once __DIR__ . '/../../../config/scholarship_application_helpers.php';
        sa_ensure_tables($pdo);

        $sessionId = !empty($stu['session_id']) ? (int) $stu['session_id'] : 0;
        if ($sessionId <= 0) {
            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = api_read_json_body();
            $action = trim((string) ($body['action'] ?? 'apply'));
            if ($action === 'withdraw') {
                $appId = (int) ($body['app_id'] ?? 0);
                $st = $pdo->prepare("DELETE FROM scholarship_applications WHERE id = ? AND student_id = ? AND status = 'Pending'");
                $st->execute([$appId, $stuPk]);
                if ($st->rowCount() > 0) {
                    api_ok([], 'আবেদন প্রত্যাহার করা হয়েছে।');
                }
                api_err('আবেদনটি প্রত্যাহার করা যায়নি।', 400, 'CANNOT_WITHDRAW');
            }

            $name = mb_substr(trim((string) ($body['applicant_name'] ?? '')), 0, 150);
            $relation = in_array((string) ($body['applicant_relation'] ?? ''), ['Father', 'Mother', 'Guardian'], true)
                ? (string) $body['applicant_relation'] : 'Father';
            $order = max(1, min(4, (int) ($body['child_order'] ?? 1)));
            $occupation = mb_substr(trim((string) ($body['occupation'] ?? '')), 0, 150);
            $income = (float) ($body['monthly_income'] ?? -1);
            $members = (int) ($body['family_members'] ?? 0);
            $earning = (int) ($body['earning_members'] ?? -1);
            $present = mb_substr(trim((string) ($body['present_address'] ?? '')), 0, 500);
            $permanent = mb_substr(trim((string) ($body['permanent_address'] ?? '')), 0, 500);
            $mobile = (string) preg_replace('/[^0-9+]/', '', (string) ($body['mobile'] ?? ''));
            $whatsapp = (string) preg_replace('/[^0-9+]/', '', (string) ($body['whatsapp'] ?? ''));
            $email = trim((string) ($body['email'] ?? ''));
            $reason = mb_substr(trim((string) ($body['reason'] ?? '')), 0, 2000);
            $childrenJson = null;
            if (!empty($body['children']) && is_array($body['children'])) {
                $cleanChildren = [];
                foreach (array_slice($body['children'], 0, 6) as $ch) {
                    if (!is_array($ch)) {
                        continue;
                    }
                    $cRow = [
                        'gender' => mb_substr(trim((string) ($ch['gender'] ?? '')), 0, 20),
                        'age' => mb_substr(trim((string) ($ch['age'] ?? '')), 0, 10),
                        'inst' => mb_substr(trim((string) ($ch['inst'] ?? '')), 0, 150),
                        'class' => mb_substr(trim((string) ($ch['class'] ?? '')), 0, 60),
                    ];
                    if ($cRow['gender'] !== '' || $cRow['age'] !== '' || $cRow['inst'] !== '' || $cRow['class'] !== '') {
                        $cleanChildren[] = $cRow;
                    }
                }
                if ($cleanChildren) {
                    $childrenJson = json_encode($cleanChildren, JSON_UNESCAPED_UNICODE);
                }
            }

            if ($name === '' || $income < 0 || $members < 1 || $earning < 0 || $earning > $members || $present === '' || $permanent === '' || strlen($mobile) < 10) {
                api_err('প্রয়োজনীয় সব তথ্য সঠিকভাবে পূরণ করুন।', 422, 'VALIDATION_ERROR');
            }
            if (sa_has_active_application($pdo, $stuPk, $sessionId ?: null)) {
                api_err('এই শিক্ষাবর্ষে আপনার একটি আবেদন ইতিমধ্যে চলমান বা অনুমোদিত আছে।', 409, 'ALREADY_EXISTS');
            }
            $pdo->prepare(
                "INSERT INTO scholarship_applications
                 (student_id, session_id, class_id, applicant_name, applicant_relation, child_order, occupation, monthly_income,
                  family_members, earning_members, children_json, present_address, permanent_address, mobile, whatsapp, email, reason, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending')"
            )->execute([
                $stuPk, $sessionId ?: null, $stu['class_id'] ?: null, $name, $relation, $order, $occupation ?: null, $income,
                $members, $earning, $childrenJson, $present, $permanent, $mobile, $whatsapp ?: null, $email ?: null, $reason ?: null,
            ]);
            api_ok([], 'আপনার শিক্ষাবৃত্তির আবেদন জমা হয়েছে।', 201);
        }

        $apps = [];
        try {
            $st = $pdo->prepare(sa_select_sql() . ' WHERE a.student_id = ? ORDER BY a.id DESC');
            $st->execute([$stuPk]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
                $printTicket = api_issue_signed_ticket([
                    'portal' => 'student',
                    'uid' => $stuPk,
                    'target' => 'scholarship_application_print',
                    'params' => ['id' => (int) $a['id']],
                ], 600);
                $a['application_no'] = sa_app_no($a);
                $a['children'] = sa_children($a['children_json'] ?? null);
                $a['print_url'] = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($printTicket);
                if (!empty($a['disb_receipt']) && !empty($a['award_id'])) {
                    $rcTkt = api_issue_signed_ticket([
                        'portal' => 'student',
                        'uid' => $stuPk,
                        'target' => 'scholarship_receipt_print',
                        'params' => ['id' => (int) $a['id']],
                    ], 600);
                    $a['receipt_url'] = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($rcTkt);
                } else {
                    $a['receipt_url'] = null;
                }
                $apps[] = $a;
            }
        } catch (Throwable $e) {
        }
        api_ok([
            'items' => $apps,
            'has_active' => sa_has_active_application($pdo, $stuPk, $sessionId ?: null),
            'profile_defaults' => [
                'applicant_name' => (string) ($stu['father_name'] ?? $stu['guardian_name'] ?? ''),
                'present_address' => (string) ($stu['present_address'] ?? ''),
                'permanent_address' => (string) ($stu['permanent_address'] ?? ''),
                'mobile' => (string) ($stu['guardian_phone'] ?? $stu['father_phone'] ?? ''),
            ],
        ]);
    }
}
