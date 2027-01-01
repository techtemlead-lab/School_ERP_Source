<?php
declare(strict_types=1);

class TeacherController
{
    private static function requireEnabled(string $pageKey): void
    {
        if (!sp_page_enabled($pageKey)) {
            api_err('এই মডিউলটি আপনার স্কুলের জন্য সক্রিয় নয়।', 403, 'MODULE_DISABLED');
        }
    }

    private static function teacherAllowedMap(PDO $pdo, int $teacherId): array
    {
        require_once __DIR__ . '/../../../config/teacher_assignment_helpers.php';
        return erp_teacher_allowed_map($pdo, $teacherId);
    }

    /**
     * Parses optional "[Platform] https://..." prefix stored in live class description.
     * @return array{platform: string, meeting_url: ?string, clean_description: string}
     */
    private static function parseLiveClassMeta(string $rawDesc): array
    {
        $desc = trim($rawDesc);
        $platform = '100ms';
        $meetingUrl = null;
        if (preg_match('/^\[([^\]]+)\]\s*(https?:\/\/\S+)(?:\r?\n(.*))?$/s', $desc, $m)) {
            $platform = trim($m[1]) ?: '100ms';
            $meetingUrl = trim($m[2]);
            $desc = trim((string) ($m[3] ?? ''));
        } elseif (preg_match('/^(https?:\/\/\S+)(?:\r?\n(.*))?$/s', $desc, $m)) {
            $meetingUrl = trim($m[1]);
            $desc = trim((string) ($m[2] ?? ''));
        } elseif (preg_match('#https?://[^\s]+#i', $desc, $um)) {
            $meetingUrl = $um[0];
        }
        return [
            'platform' => $platform,
            'meeting_url' => $meetingUrl,
            'clean_description' => $desc,
        ];
    }

    public static function dashboard(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'teacher');
        $teacher = $auth['teacher'];
        $tid = (int) $teacher['id'];

        $pendingLeaves = 0;
        if (sp_module_enabled('hr')) {
            try {
                $st = $pdo->prepare("SELECT COUNT(*) FROM leave_registers WHERE employee_id = ? AND approval_status = 'Pending'");
                $st->execute([$tid]);
                $pendingLeaves = (int) $st->fetchColumn();
            } catch (Throwable $e) {
            }
        }

        $todayClasses = [];
        if (sp_module_enabled('routine')) {
            try {
                $today = date('l');
                $w = ['r.teacher_id = ?', "r.status = 'Active'"];
                $p = [$tid];
                if (!empty($teacher['branch_id'])) {
                    $w[] = '(r.branch_id IS NULL OR r.branch_id = ?)';
                    $p[] = (int) $teacher['branch_id'];
                }
                $st = $pdo->prepare(
                    "SELECT r.id, r.routine_days, r.start_time, r.end_time, r.class_id, r.section_id, r.shift_id,
                            c.class_name, s.section_name, sh.shift_name, sub.subject_name
                     FROM routines r
                     LEFT JOIN academic_classes c ON c.id = r.class_id
                     LEFT JOIN academic_sections s ON s.id = r.section_id
                     LEFT JOIN academic_shifts sh ON sh.id = r.shift_id
                     LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                     WHERE " . implode(' AND ', $w) . ' ORDER BY r.start_time ASC'
                );
                $st->execute($p);
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $days = array_map('trim', explode(',', (string) $r['routine_days']));
                    if (in_array($today, $days, true)) {
                        $todayClasses[] = [
                            'id' => (int) $r['id'],
                            'class_id' => (int) ($r['class_id'] ?? 0),
                            'section_id' => (int) ($r['section_id'] ?? 0),
                            'shift_id' => (int) ($r['shift_id'] ?? 0),
                            'class_name' => (string) ($r['class_name'] ?? ''),
                            'section_name' => (string) ($r['section_name'] ?? ''),
                            'shift_name' => (string) ($r['shift_name'] ?? ''),
                            'subject_name' => (string) ($r['subject_name'] ?? ''),
                            'start_time' => $r['start_time'] ? date('h:i A', strtotime((string) $r['start_time'])) : '',
                            'end_time' => $r['end_time'] ? date('h:i A', strtotime((string) $r['end_time'])) : '',
                        ];
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $notices = [];
        try {
            $nw = ['is_active = 1'];
            $np = [];
            if (!empty($teacher['branch_id'])) {
                $nw[] = '(branch_id IS NULL OR branch_id = ?)';
                $np[] = (int) $teacher['branch_id'];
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
            'teacher' => AuthController::teacherSummaryPayload($pdo, $teacher),
            'pending_leaves' => $pendingLeaves,
            'today_classes' => $todayClasses,
            'recent_notices' => $notices,
            'notices' => $notices,
        ]);
    }

    public static function profile(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            self::requireEnabled('hr_update_info');
            if (erp_is_demo()) {
                api_err('পাবলিক ডেমোতে প্রোফাইল পরিবর্তন বন্ধ রাখা হয়েছে।', 403, 'DEMO_READ_ONLY');
            }
            $body = api_read_json_body();
            $mobile = trim((string) ($body['mobile'] ?? ($t['mobile'] ?? '')));
            $email = trim((string) ($body['email'] ?? ($t['email'] ?? '')));
            $bloodGroup = trim((string) ($body['blood_group'] ?? ($t['blood_group'] ?? '')));
            $marital = trim((string) ($body['marital_status'] ?? ($t['marital_status'] ?? '')));
            $presentAdd = mb_substr(trim((string) ($body['present_address'] ?? ($t['present_address'] ?? ''))), 0, 255);
            $permanentAdd = mb_substr(trim((string) ($body['permanent_address'] ?? ($t['permanent_address'] ?? ''))), 0, 255);
            $fbLink = mb_substr(trim((string) ($body['facebook_link'] ?? ($t['facebook_link'] ?? ''))), 0, 255);

            if (!preg_match('/^01[3-9]\d{8}$/', $mobile)) {
                api_err('সঠিক ১১ সংখ্যার মোবাইল নাম্বার দিন (01XXXXXXXXX)।', 422, 'INVALID_PHONE');
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                api_err('সঠিক ইমেইল দিন।', 422, 'INVALID_EMAIL');
            }
            $allowedBg = ['', 'Unknown', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
            $allowedMs = ['', 'Single', 'Married', 'Divorced', 'Widowed'];
            if (!in_array($bloodGroup, $allowedBg, true) || !in_array($marital, $allowedMs, true)) {
                api_err('রক্তের গ্রুপ বা বৈবাহিক অবস্থার মান সঠিক নয়।', 422, 'VALIDATION_ERROR');
            }
            if ($bloodGroup === 'Unknown') {
                try {
                    $bgCol = $pdo->query("SHOW COLUMNS FROM employees LIKE 'blood_group'")->fetch(PDO::FETCH_ASSOC);
                    if ($bgCol && preg_match('/varchar\((\d+)\)/i', (string) ($bgCol['Type'] ?? ''), $bm) && (int) $bm[1] < 10) {
                        $pdo->exec('ALTER TABLE employees MODIFY COLUMN blood_group VARCHAR(10) NULL');
                    }
                } catch (Throwable $eBg) {
                }
            }
            try {
                $pdo->prepare(
                    'UPDATE employees SET mobile = ?, email = ?, blood_group = ?, marital_status = ?, present_address = ?, permanent_address = ?, facebook_link = ? WHERE id = ?'
                )->execute([$mobile, $email, $bloodGroup, $marital, $presentAdd, $permanentAdd, $fbLink, (int) $t['id']]);
            } catch (Throwable $eFb) {
                $pdo->prepare(
                    'UPDATE employees SET mobile = ?, email = ?, blood_group = ?, marital_status = ?, present_address = ?, permanent_address = ? WHERE id = ?'
                )->execute([$mobile, $email, $bloodGroup, $marital, $presentAdd, $permanentAdd, (int) $t['id']]);
            }
            $st = $pdo->prepare('SELECT * FROM employees WHERE id = ? LIMIT 1');
            $st->execute([(int) $t['id']]);
            $t = $st->fetch(PDO::FETCH_ASSOC) ?: $t;
        } else {
            self::requireEnabled('hr_view_info');
        }

        $shiftName = '';
        $gradeName = '';
        try {
            $empShiftId = (int) ($t['shift_id'] ?? $t['working_shift_id'] ?? 0);
            if ($empShiftId > 0) {
                $q = $pdo->prepare('SELECT name FROM employee_shifts WHERE id = ? LIMIT 1');
                $q->execute([$empShiftId]);
                $shiftName = (string) ($q->fetchColumn() ?: '');
            }
            if (!empty($t['grade_id'])) {
                $q2 = $pdo->prepare('SELECT grade_name FROM employee_grades WHERE id = ? LIMIT 1');
                $q2->execute([(int) $t['grade_id']]);
                $gradeName = (string) ($q2->fetchColumn() ?: '');
            }
        } catch (Throwable $e) {
        }

        $summary = AuthController::teacherSummaryPayload($pdo, $t);
        $summary['blood_group'] = (string) ($t['blood_group'] ?? '');
        $summary['marital_status'] = (string) ($t['marital_status'] ?? '');
        $summary['gender'] = (string) ($t['gender'] ?? '');
        $summary['dob'] = api_str_or_null($t['dob'] ?? $t['date_of_birth'] ?? null);
        $summary['religion'] = (string) ($t['religion'] ?? '');
        $summary['national_id'] = (string) ($t['national_id'] ?? $t['nid'] ?? '');
        $summary['fathers_name'] = (string) ($t['fathers_name'] ?? $t['father_name'] ?? '');
        $summary['mothers_name'] = (string) ($t['mothers_name'] ?? $t['mother_name'] ?? '');
        $summary['shift_name'] = $shiftName;
        $summary['grade_name'] = $gradeName;
        $summary['present_address'] = (string) ($t['present_address'] ?? '');
        $summary['permanent_address'] = (string) ($t['permanent_address'] ?? '');
        $summary['qualification'] = (string) ($t['qualification'] ?? '');
        $summary['facebook_link'] = (string) ($t['facebook_link'] ?? '');
        $summary['status'] = (string) ($t['status'] ?? 'Active');

        api_ok($summary, ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? 'তথ্য সফলভাবে আপডেট হয়েছে' : 'OK');
    }

    public static function profilePhoto(PDO $pdo): never
    {
        self::requireEnabled('hr_update_info');
        if (erp_is_demo()) {
            api_err('পাবলিক ডেমোতে ছবি পরিবর্তন বন্ধ রাখা হয়েছে।', 403, 'DEMO_READ_ONLY');
        }
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $body = api_read_json_body();
        $upload = api_extract_upload(
            ['photo', 'file'],
            $body,
            3 * 1024 * 1024,
            ['jpg', 'jpeg', 'png', 'webp'],
            ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']
        );
        if (!$upload) {
            api_err('আপলোড করার জন্য একটি ছবি নির্বাচন করুন (jpg/png/webp, সর্বোচ্চ 3MB)।', 422, 'MISSING_FILE');
        }
        $saved = api_save_extracted_upload($upload, tenant_upload_abs(__DIR__ . '/../../..', 'employees'), tenant_upload_rel('employees'));
        $relPath = $saved['rel_path'];
        $pdo->prepare('UPDATE employees SET photo_path = ? WHERE id = ?')->execute([$relPath, (int) $t['id']]);
        api_ok(['photo_path' => $relPath, 'photo_url' => api_abs_url($relPath)], 'প্রোফাইল ছবি সফলভাবে আপডেট হয়েছে');
    }

    public static function routine(PDO $pdo): never
    {
        self::requireEnabled('routine_view');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $weekDays = ['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'];
        $grouped = [];
        foreach ($weekDays as $wd) {
            $grouped[$wd] = [];
        }

        try {
            $w = ['r.teacher_id = ?', "r.status = 'Active'"];
            $p = [(int) $t['id']];
            if (!empty($t['branch_id'])) {
                $w[] = '(r.branch_id IS NULL OR r.branch_id = ?)';
                $p[] = (int) $t['branch_id'];
            }
            $st = $pdo->prepare(
                "SELECT r.*, sub.subject_name, c.class_name, sh.shift_name, s.section_name
                 FROM routines r
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 LEFT JOIN academic_classes c ON c.id = r.class_id
                 LEFT JOIN academic_shifts sh ON sh.id = r.shift_id
                 LEFT JOIN academic_sections s ON s.id = r.section_id
                 WHERE " . implode(' AND ', $w) . ' ORDER BY r.start_time ASC'
            );
            $st->execute($p);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                foreach (array_filter(array_map('trim', explode(',', (string) $r['routine_days']))) as $d) {
                    if (isset($grouped[$d])) {
                        $grouped[$d][] = [
                            'id' => (int) $r['id'],
                            'class_name' => (string) ($r['class_name'] ?? ''),
                            'shift_name' => (string) ($r['shift_name'] ?? ''),
                            'section_name' => (string) ($r['section_name'] ?? ''),
                            'subject_name' => (string) ($r['subject_name'] ?? ''),
                            'start_time' => $r['start_time'] ? date('h:i A', strtotime((string) $r['start_time'])) : '',
                            'end_time' => $r['end_time'] ? date('h:i A', strtotime((string) $r['end_time'])) : '',
                            'has_break' => !empty($r['has_break']),
                        ];
                    }
                }
            }
        } catch (Throwable $e) {
        }

        api_ok(['today' => date('l'), 'days' => $grouped]);
    }

    public static function examRoutine(PDO $pdo): never
    {
        self::requireEnabled('result_exam_routine');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $allowedMap = self::teacherAllowedMap($pdo, (int) $t['id']);
        $allowedClasses = array_keys($allowedMap);

        $sessionId = 0;
        $terms = [];
        $parts = [];
        $rows = [];
        $selTerm = (int) ($_GET['term_id'] ?? 0);
        $selPart = (int) ($_GET['part_id'] ?? 0);
        $selClass = (int) ($_GET['class_id'] ?? 0);
        $selShift = (int) ($_GET['shift_id'] ?? 0);
        $selSection = (int) ($_GET['section_id'] ?? 0);

        try {
            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
            if ($sessionId > 0) {
                $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
                $tSt->execute([$sessionId]);
                $terms = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name']], $tSt->fetchAll(PDO::FETCH_ASSOC));

                $pSt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC");
                $pSt->execute([$sessionId]);
                $parts = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['part_name']], $pSt->fetchAll(PDO::FETCH_ASSOC));
            }
            if ($selTerm <= 0 && $terms) {
                $selTerm = $terms[0]['id'];
            }
            if ($selPart <= 0 && $parts) {
                $selPart = $parts[0]['id'];
            }
            if ($selTerm > 0 && $selPart > 0 && $allowedClasses) {
                $inC = implode(',', array_fill(0, count($allowedClasses), '?'));
                $ew = ["er.term_id = ?", "er.part_id = ?", "er.status = 'Active'", "er.class_id IN ($inC)"];
                $ep = array_merge([$selTerm, $selPart], $allowedClasses);
                if ($selClass > 0) {
                    $ew[] = 'er.class_id = ?';
                    $ep[] = $selClass;
                }
                if ($selShift > 0) {
                    $ew[] = '(er.shift_id IS NULL OR er.shift_id = 0 OR er.shift_id = ?)';
                    $ep[] = $selShift;
                }
                if ($selSection > 0) {
                    $ew[] = '(er.section_id IS NULL OR er.section_id = 0 OR er.section_id = ?)';
                    $ep[] = $selSection;
                }
                $eSt = $pdo->prepare(
                    "SELECT er.*, c.class_name, s.section_name, COALESCE(sh.shift_name, '') AS shift_name, sub.subject_name, sub.subject_code
                     FROM exam_routines er
                     LEFT JOIN academic_classes c ON c.id = er.class_id
                     LEFT JOIN academic_sections s ON s.id = er.section_id
                     LEFT JOIN academic_shifts sh ON sh.id = er.shift_id
                     LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                     WHERE " . implode(' AND ', $ew) . '
                     ORDER BY er.exam_date IS NULL, er.exam_date ASC, er.start_time ASC, sub.sort_order ASC'
                );
                $eSt->execute($ep);
                foreach ($eSt->fetchAll(PDO::FETCH_ASSOC) as $er) {
                    $dRaw = trim((string) ($er['exam_date'] ?? ''));
                    $rows[] = [
                        'id' => (int) $er['id'],
                        'class_id' => (int) ($er['class_id'] ?? 0),
                        'class_name' => (string) ($er['class_name'] ?? ''),
                        'shift_name' => (string) ($er['shift_name'] ?? ''),
                        'section_name' => (string) ($er['section_name'] ?? ''),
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

    public static function meta(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $branchId = !empty($t['branch_id']) ? (int) $t['branch_id'] : null;

        $classes = [];
        $shifts = [];
        $sections = [];
        $subjects = [];
        $terms = [];
        $parts = [];
        $activeExamAssignments = [];
        $sessionId = 0;

        try {
            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
        } catch (Throwable $e) {
        }
        try {
            $classes = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY `rank` ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        try {
            $shSql = "SELECT id, shift_name FROM academic_shifts WHERE status = 'Active'";
            $shP = [];
            if ($branchId !== null) {
                $shSql .= ' AND (branch_id IS NULL OR branch_id = ?)';
                $shP[] = $branchId;
            }
            $shSt = $pdo->prepare($shSql . ' ORDER BY id ASC');
            $shSt->execute($shP);
            $shifts = $shSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $shifts = $pdo->query("SELECT id, shift_name FROM academic_shifts WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $secSql = "SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE status = 'Active'";
            $secP = [];
            if ($branchId !== null) {
                $secSql .= ' AND (branch_id IS NULL OR branch_id = ?)';
                $secP[] = $branchId;
            }
            $secSt = $pdo->prepare($secSql . ' ORDER BY id ASC');
            $secSt->execute($secP);
            $sections = $secSt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            try {
                $sections = $pdo->query("SELECT id, class_id, shift_id, section_name FROM academic_sections WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }
        try {
            $subjects = $pdo->query("SELECT id, class_id, subject_name FROM academic_subjects WHERE status = 'Active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
        }
        if ($sessionId > 0) {
            try {
                $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
                $tSt->execute([$sessionId]);
                $terms = $tSt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
            }
            try {
                $pSt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
                $pSt->execute([$sessionId]);
                $parts = $pSt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
            }
            try {
                $eaSt = $pdo->prepare(
                    "SELECT DISTINCT eas.class_id, eas.term_id, eas.part_id, eas.subject_id, eas.full_mark_exam, eas.pass_mark_exam
                     FROM exam_assign_subjects eas
                     JOIN academic_subjects sub ON sub.id = eas.subject_id AND sub.status = 'Active'
                     WHERE eas.status = 'Active' AND eas.full_mark_exam > 0
                     ORDER BY eas.class_id ASC, eas.term_id ASC, eas.part_id ASC, eas.subject_id ASC"
                );
                $eaSt->execute();
                $activeExamAssignments = $eaSt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e2) {
            }
        }

        $allowedMap = self::teacherAllowedMap($pdo, (int) $t['id']);
        $assignedPairs = [];
        foreach ($allowedMap as $cid => $sMap) {
            foreach (array_keys($sMap) as $sid) {
                $assignedPairs[] = ['class_id' => (int) $cid, 'subject_id' => (int) $sid];
            }
        }

        $castRows = static function (array $rows, array $intKeys): array {
            foreach ($rows as &$r) {
                foreach ($intKeys as $k) {
                    if (array_key_exists($k, $r) && $r[$k] !== null) {
                        $r[$k] = (int) $r[$k];
                    }
                }
            }
            return $rows;
        };

        $castedTerms = $castRows($terms, ['id']);
        $castedParts = $castRows($parts, ['id']);
        foreach ($activeExamAssignments as &$ea) {
            $ea['class_id'] = (int) ($ea['class_id'] ?? 0);
            $ea['term_id'] = (int) ($ea['term_id'] ?? 0);
            $ea['part_id'] = (int) ($ea['part_id'] ?? 0);
            $ea['subject_id'] = (int) ($ea['subject_id'] ?? 0);
            $ea['full_mark_exam'] = (float) ($ea['full_mark_exam'] ?? 0);
            $ea['pass_mark_exam'] = (float) ($ea['pass_mark_exam'] ?? 0);
        }
        unset($ea);

        api_ok([
            'current_session_id' => $sessionId,
            'classes' => $castRows($classes, ['id']),
            'shifts' => $castRows($shifts, ['id']),
            'sections' => $castRows($sections, ['id', 'class_id', 'shift_id']),
            'subjects' => $castRows($subjects, ['id', 'class_id']),
            'exam_terms' => $castedTerms,
            'exam_parts' => $castedParts,
            'terms' => $castedTerms,
            'parts' => $castedParts,
            'assigned_class_subjects' => $assignedPairs,
            'active_exam_assignments' => $activeExamAssignments,
        ]);
    }

    public static function attendanceStudents(PDO $pdo): never
    {
        if (!sp_module_enabled('attendance')) {
            api_err('Attendance মডিউলটি বর্তমানে সক্রিয় নয়।', 403, 'MODULE_DISABLED');
        }
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $classId = (int) ($_GET['class_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $date = trim((string) ($_GET['date'] ?? date('Y-m-d')));

        if ($classId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            api_err('Class ও সঠিক তারিখ (YYYY-MM-DD) দিন।', 422, 'VALIDATION_ERROR');
        }

        $w = ['s.class_id = ?', "s.status = 'Active'", 'COALESCE(s.is_current, 1) = 1'];
        $p = [$classId];
        if ($shiftId > 0) {
            $w[] = 's.shift_id = ?';
            $p[] = $shiftId;
        }
        if ($sectionId > 0) {
            $w[] = 's.section_id = ?';
            $p[] = $sectionId;
        }
        if (!empty($t['branch_id'])) {
            $w[] = '(s.branch_id IS NULL OR s.branch_id = ?)';
            $p[] = (int) $t['branch_id'];
        }

        $st = $pdo->prepare(
            "SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.photo_path
             FROM students s
             WHERE " . implode(' AND ', $w) . '
             ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC, s.id ASC'
        );
        $st->execute($p);
        $students = $st->fetchAll(PDO::FETCH_ASSOC);

        $existingMap = [];
        try {
            $attSt = $pdo->prepare('SELECT student_id, status FROM student_daily_attendance WHERE attendance_date = ? AND class_id = ?');
            $attSt->execute([$date, $classId]);
            foreach ($attSt->fetchAll(PDO::FETCH_ASSOC) as $ar) {
                $existingMap[(int) $ar['student_id']] = (string) $ar['status'];
            }
        } catch (Throwable $e) {
        }

        $out = [];
        foreach ($students as $s) {
            $id = (int) $s['id'];
            $out[] = [
                'id' => $id,
                'student_id' => (string) ($s['student_id'] ?? ''),
                'roll_no' => (string) ($s['roll_no'] ?? ''),
                'name_en' => (string) ($s['name_en'] ?? ''),
                'name_bn' => (string) ($s['name_bn'] ?? ''),
                'photo_url' => api_abs_url($s['photo_path'] ?? null),
                'status' => $existingMap[$id] ?? null,
            ];
        }

        api_ok(['date' => $date, 'class_id' => $classId, 'students' => $out]);
    }

    public static function attendanceSync(PDO $pdo): never
    {
        if (!sp_module_enabled('attendance')) {
            api_err('Attendance মডিউলটি বর্তমানে সক্রিয় নয়।', 403, 'MODULE_DISABLED');
        }
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $body = api_read_json_body();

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
        try {
            $colType = (string) ($pdo->query("SHOW COLUMNS FROM student_daily_attendance LIKE 'status'")->fetch(PDO::FETCH_ASSOC)['Type'] ?? '');
            if ($colType !== '' && !str_contains($colType, "'Late'")) {
                $pdo->exec("ALTER TABLE student_daily_attendance MODIFY COLUMN status ENUM('Present','Absent','Late','Leave') NOT NULL DEFAULT 'Absent'");
            }
        } catch (Throwable $eCol) {
        }

        $batches = isset($body['batches']) && is_array($body['batches']) ? $body['batches'] : [$body];
        $markedBy = 'Teacher:' . ($t['employee_id'] ?? $t['id']);
        $totalRecords = 0;
        $syncedBatchIds = [];
        $notifyStudentIds = [];

        $upsert = $pdo->prepare(
            "INSERT INTO student_daily_attendance (student_id, class_id, section_id, shift_id, attendance_date, status, marked_by)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), class_id = VALUES(class_id),
                 section_id = VALUES(section_id), shift_id = VALUES(shift_id), marked_by = VALUES(marked_by)"
        );

        $pdo->beginTransaction();
        try {
            foreach ($batches as $batch) {
                if (!is_array($batch)) {
                    continue;
                }
                $date = trim((string) ($batch['date'] ?? date('Y-m-d')));
                $classId = (int) ($batch['class_id'] ?? 0);
                $shiftId = (int) ($batch['shift_id'] ?? 0);
                $sectionId = (int) ($batch['section_id'] ?? 0);
                $records = is_array($batch['records'] ?? null) ? $batch['records'] : [];
                if ($classId <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !$records) {
                    continue;
                }

                $aw = ['class_id = ?', "status = 'Active'", 'COALESCE(is_current, 1) = 1'];
                $ap = [$classId];
                if ($shiftId > 0) {
                    $aw[] = 'shift_id = ?';
                    $ap[] = $shiftId;
                }
                if ($sectionId > 0) {
                    $aw[] = 'section_id = ?';
                    $ap[] = $sectionId;
                }
                if (!empty($t['branch_id'])) {
                    $aw[] = '(branch_id IS NULL OR branch_id = ?)';
                    $ap[] = (int) $t['branch_id'];
                }
                $aSt = $pdo->prepare('SELECT id, section_id, shift_id FROM students WHERE ' . implode(' AND ', $aw));
                $aSt->execute($ap);
                $allowed = [];
                foreach ($aSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                    $allowed[(int) $sr['id']] = $sr;
                }

                foreach ($records as $rec) {
                    $sid = (int) ($rec['student_id'] ?? 0);
                    $status = (string) ($rec['status'] ?? '');
                    if (!isset($allowed[$sid]) || !in_array($status, ['Present', 'Absent', 'Late', 'Leave'], true)) {
                        continue;
                    }
                    $effSec = $sectionId > 0 ? $sectionId : (int) ($allowed[$sid]['section_id'] ?? 0);
                    $effShift = $shiftId > 0 ? $shiftId : (int) ($allowed[$sid]['shift_id'] ?? 0);
                    $upsert->execute([$sid, $classId, $effSec ?: null, $effShift ?: null, $date, $status, $markedBy]);
                    $totalRecords++;
                    if ($date === date('Y-m-d')) {
                        $notifyStudentIds[$sid] = $status;
                    }
                }
                if (!empty($batch['client_batch_id'])) {
                    $syncedBatchIds[] = (string) $batch['client_batch_id'];
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            api_err('হাজিরা সংরক্ষণে সমস্যা হয়েছে।', 500, 'ATTENDANCE_SYNC_FAILED');
        }

        if ($notifyStudentIds) {
            require_once __DIR__ . '/../../../config/fcm_helper.php';
            $presentIds = array_keys(array_filter($notifyStudentIds, fn($s) => $s === 'Present'));
            $absentIds = array_keys(array_filter($notifyStudentIds, fn($s) => $s === 'Absent'));
            if ($presentIds) {
                erp_fcm_notify_users($pdo, 'student', $presentIds, 'Attendance Update', 'আপনার সন্তান আজ স্কুলে উপস্থিত (Present) হিসেবে চিহ্নিত হয়েছে।', ['type' => 'attendance', 'channel' => 'erp_attendance']);
            }
            if ($absentIds) {
                erp_fcm_notify_users($pdo, 'student', $absentIds, 'Attendance Alert', 'আপনার সন্তান আজ স্কুলে অনুপস্থিত (Absent) হিসেবে চিহ্নিত হয়েছে।', ['type' => 'attendance', 'channel' => 'erp_attendance']);
            }
        }

        api_ok([
            'total_records' => $totalRecords,
            'synced_batch_ids' => $syncedBatchIds,
        ], "{$totalRecords} জন শিক্ষার্থীর হাজিরা সিঙ্ক সম্পন্ন হয়েছে");
    }

    public static function homework(PDO $pdo): never
    {
        self::requireEnabled('homework');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];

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
        require_once __DIR__ . '/../../../config/branch_scope.php';
        branch_ensure_column($pdo, 'elearning_homework');

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = api_read_json_body();
            $action = trim((string) ($_POST['action'] ?? $body['action'] ?? 'create'));
            $allowed = self::teacherAllowedMap($pdo, $tid);

            if ($action === 'delete') {
                $hwId = (int) ($body['id'] ?? $_POST['id'] ?? 0);
                $del = $pdo->prepare('DELETE FROM elearning_homework WHERE id = ? AND teacher_id = ?');
                $del->execute([$hwId, $tid]);
                if ($del->rowCount() === 0) {
                    api_err('হোমওয়ার্ক পাওয়া যায়নি বা মুছে ফেলার অনুমতি নেই।', 404, 'NOT_FOUND');
                }
                api_ok([], 'হোমওয়ার্ক মুছে ফেলা হয়েছে');
            }

            if ($action === 'grade_submission') {
                $subId = (int) ($body['submission_id'] ?? 0);
                $marks = isset($body['marks']) && $body['marks'] !== '' ? (float) $body['marks'] : null;
                $feedback = mb_substr(trim((string) ($body['feedback'] ?? '')), 0, 1000);
                $chk = $pdo->prepare(
                    'SELECT s.id, h.class_id, h.subject_id, h.teacher_id
                     FROM elearning_homework_submissions s
                     JOIN elearning_homework h ON h.id = s.homework_id
                     WHERE s.id = ? LIMIT 1'
                );
                $chk->execute([$subId]);
                $sRow = $chk->fetch(PDO::FETCH_ASSOC);
                if (!$sRow || ((int) $sRow['teacher_id'] !== $tid && !isset($allowed[(int) $sRow['class_id']][(int) $sRow['subject_id']]))) {
                    api_err('এই সাবমিশন মূল্যায়নের অনুমতি নেই।', 403, 'FORBIDDEN');
                }
                $pdo->prepare("UPDATE elearning_homework_submissions SET marks = ?, feedback = ?, status = 'Checked' WHERE id = ?")
                    ->execute([$marks, $feedback !== '' ? $feedback : null, $subId]);
                api_ok(['submission_id' => $subId, 'status' => 'Checked'], 'সাবমিশন মূল্যায়ন সম্পন্ন হয়েছে');
            }

            $hwEditId = (int) ($_POST['id'] ?? $body['id'] ?? 0);
            $classId = (int) ($_POST['class_id'] ?? $body['class_id'] ?? 0);
            $sectionId = (int) ($_POST['section_id'] ?? $body['section_id'] ?? 0) ?: null;
            $subjectId = (int) ($_POST['subject_id'] ?? $body['subject_id'] ?? 0);
            $title = mb_substr(trim((string) ($_POST['title'] ?? $body['title'] ?? '')), 0, 200);
            $desc = trim((string) ($_POST['description'] ?? $body['description'] ?? ''));
            $deadlineRaw = trim((string) ($_POST['deadline'] ?? $body['deadline'] ?? ''));
            $deadline = $deadlineRaw !== '' && strtotime($deadlineRaw) ? date('Y-m-d H:i:s', strtotime($deadlineRaw)) : null;

            if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                api_err('Class, Subject ও শিরোনাম অবশ্যই দিতে হবে।', 422, 'VALIDATION_ERROR');
            }
            if (!isset($allowed[$classId][$subjectId])) {
                api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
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

            if ($action === 'update' && $hwEditId > 0) {
                $upd = $pdo->prepare(
                    'UPDATE elearning_homework SET class_id = ?, section_id = ?, subject_id = ?, title = ?, description = ?, deadline = ?, attachment_path = COALESCE(?, attachment_path) WHERE id = ? AND teacher_id = ?'
                );
                $upd->execute([$classId, $sectionId, $subjectId, $title, $desc, $deadline, $attPath, $hwEditId, $tid]);
                api_ok(['id' => $hwEditId], 'হোমওয়ার্ক আপডেট হয়েছে');
            }

            $branchId = !empty($t['branch_id']) ? (int) $t['branch_id'] : null;
            $ins = $pdo->prepare(
                "INSERT INTO elearning_homework (branch_id, class_id, section_id, subject_id, teacher_id, title, description, attachment_path, deadline, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
            );
            $ins->execute([$branchId, $classId, $sectionId, $subjectId, $tid, $title, $desc, $attPath, $deadline]);
            api_ok(['id' => (int) $pdo->lastInsertId()], 'হোমওয়ার্ক সফলভাবে তৈরি হয়েছে', 201);
        }

        // Optional submissions listing for a specific homework_id
        $hwSubFor = (int) ($_GET['homework_id'] ?? 0);
        if ($hwSubFor > 0) {
            $allowed = self::teacherAllowedMap($pdo, $tid);
            $chkHw = $pdo->prepare('SELECT id, teacher_id, class_id, subject_id FROM elearning_homework WHERE id = ? LIMIT 1');
            $chkHw->execute([$hwSubFor]);
            $hwRow = $chkHw->fetch(PDO::FETCH_ASSOC);
            if (!$hwRow || ((int) ($hwRow['teacher_id'] ?? 0) !== $tid && !isset($allowed[(int) $hwRow['class_id']][(int) $hwRow['subject_id']]))) {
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

        $allowed = self::teacherAllowedMap($pdo, $tid);
        $allowedClasses = array_keys($allowed);
        $whereParts = ['h.teacher_id = ?'];
        $params = [$tid];
        if ($allowedClasses) {
            $inC = implode(',', array_fill(0, count($allowedClasses), '?'));
            $whereParts[] = "(h.teacher_id IS NULL AND h.class_id IN ($inC))";
            $params = array_merge($params, $allowedClasses);
        }
        $st = $pdo->prepare(
            "SELECT h.*, c.class_name, s.section_name, sub.subject_name,
                    (SELECT COUNT(*) FROM elearning_homework_submissions hs WHERE hs.homework_id = h.id) AS submission_count
             FROM elearning_homework h
             LEFT JOIN academic_classes c ON c.id = h.class_id
             LEFT JOIN academic_sections s ON s.id = h.section_id
             LEFT JOIN academic_subjects sub ON sub.id = h.subject_id
             WHERE (" . implode(' OR ', $whereParts) . ")
             ORDER BY h.id DESC LIMIT 100"
        );
        $st->execute($params);
        $items = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $items[] = [
                'id' => (int) $r['id'],
                'class_id' => (int) ($r['class_id'] ?? 0),
                'section_id' => !empty($r['section_id']) ? (int) $r['section_id'] : null,
                'subject_id' => (int) ($r['subject_id'] ?? 0),
                'title' => (string) $r['title'],
                'description' => (string) ($r['description'] ?? ''),
                'class_name' => (string) ($r['class_name'] ?? ''),
                'section_name' => (string) ($r['section_name'] ?? 'All'),
                'subject_name' => (string) ($r['subject_name'] ?? ''),
                'deadline' => api_str_or_null($r['deadline'] ?? null),
                'status' => (string) ($r['status'] ?? 'Active'),
                'submission_count' => (int) ($r['submission_count'] ?? 0),
                'is_owner' => (int) ($r['teacher_id'] ?? 0) === $tid,
                'attachment_url' => api_abs_url($r['attachment_path'] ?? null),
            ];
        }
        api_ok(['items' => $items]);
    }

    public static function lessonPlans(PDO $pdo): never
    {
        self::requireEnabled('lesson_plan');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        require_once __DIR__ . '/../../../config/lesson_plan_helpers.php';
        lp_ensure_tables($pdo);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = api_read_json_body();
            $action = trim((string) ($body['action'] ?? 'create'));

            if ($action === 'delete') {
                $lpId = (int) ($body['id'] ?? 0);
                $del = $pdo->prepare("DELETE FROM elearning_lesson_plans WHERE id = ? AND teacher_id = ? AND status IN ('Draft','Rejected')");
                $del->execute([$lpId, $tid]);
                if ($del->rowCount() === 0) {
                    api_err('শুধুমাত্র Draft বা Rejected লেসন প্ল্যান মুছে ফেলা যাবে।', 404, 'CANNOT_DELETE');
                }
                api_ok([], 'লেসন প্ল্যান মুছে ফেলা হয়েছে');
            }

            if ($action === 'submit') {
                $lpId = (int) ($body['id'] ?? 0);
                $upd = $pdo->prepare("UPDATE elearning_lesson_plans SET status = 'Pending', submitted_at = NOW() WHERE id = ? AND teacher_id = ? AND status IN ('Draft','Rejected')");
                $upd->execute([$lpId, $tid]);
                if ($upd->rowCount() === 0) {
                    api_err('লেসন প্ল্যান সাবমিট করা যায়নি।', 400, 'CANNOT_SUBMIT');
                }
                api_ok(['id' => $lpId, 'status' => 'Pending'], 'অনুমোদনের জন্য সাবমিট করা হয়েছে');
            }

            $lpEditId = (int) ($body['id'] ?? 0);
            $classId = (int) ($body['class_id'] ?? 0);
            $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
            $subjectId = (int) ($body['subject_id'] ?? 0);
            $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 200);
            $chapter = mb_substr(trim((string) ($body['chapter'] ?? '')), 0, 200);
            $dateRaw = trim((string) ($body['lesson_date'] ?? ''));
            $lessonDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateRaw) ? $dateRaw : null;
            $duration = (int) ($body['duration_minutes'] ?? 0) ?: null;
            $objectives = mb_substr(trim((string) ($body['objectives'] ?? $body['description'] ?? '')), 0, 5000);
            $methods = mb_substr(trim((string) ($body['methods'] ?? '')), 0, 5000);
            $materials = mb_substr(trim((string) ($body['materials'] ?? '')), 0, 5000);
            $activities = mb_substr(trim((string) ($body['activities'] ?? '')), 0, 5000);
            $assessment = mb_substr(trim((string) ($body['assessment'] ?? '')), 0, 5000);
            $homework = mb_substr(trim((string) ($body['homework'] ?? '')), 0, 5000);
            $submit = !empty($body['submit_for_approval']);

            $allowed = self::teacherAllowedMap($pdo, $tid);
            if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                api_err('Class, Subject ও শিরোনাম দিন।', 422, 'VALIDATION_ERROR');
            }
            if (!isset($allowed[$classId][$subjectId])) {
                api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
            }

            $status = $submit ? 'Pending' : 'Draft';
            $submittedAt = $submit ? date('Y-m-d H:i:s') : null;

            if ($action === 'update' && $lpEditId > 0) {
                $pdo->prepare(
                    "UPDATE elearning_lesson_plans
                     SET class_id = ?, section_id = ?, subject_id = ?, title = ?, chapter = ?, lesson_date = ?, duration_minutes = ?,
                         objectives = ?, methods = ?, materials = ?, activities = ?, assessment = ?, homework = ?,
                         status = ?, submitted_at = COALESCE(?, submitted_at)
                     WHERE id = ? AND teacher_id = ? AND status IN ('Draft','Rejected')"
                )->execute([
                    $classId, $sectionId, $subjectId, $title, $chapter, $lessonDate, $duration,
                    $objectives, $methods, $materials, $activities, $assessment, $homework,
                    $status, $submittedAt, $lpEditId, $tid,
                ]);
                api_ok(['id' => $lpEditId, 'status' => $status, 'approval_status' => $status], 'Lesson Plan আপডেট হয়েছে');
            }

            $ins = $pdo->prepare(
                "INSERT INTO elearning_lesson_plans
                 (branch_id, class_id, section_id, subject_id, teacher_id, title, chapter, lesson_date, duration_minutes,
                  objectives, methods, materials, activities, assessment, homework, status, submitted_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $ins->execute([
                !empty($t['branch_id']) ? (int) $t['branch_id'] : null,
                $classId, $sectionId, $subjectId, $tid, $title, $chapter, $lessonDate, $duration,
                $objectives, $methods, $materials, $activities, $assessment, $homework, $status, $submittedAt,
            ]);
            api_ok(['id' => (int) $pdo->lastInsertId(), 'status' => $status, 'approval_status' => $status], 'Lesson Plan সংরক্ষণ করা হয়েছে', 201);
        }

        $st = $pdo->prepare(
            "SELECT p.*, c.class_name, s.section_name, sub.subject_name
             FROM elearning_lesson_plans p
             LEFT JOIN academic_classes c ON c.id = p.class_id
             LEFT JOIN academic_sections s ON s.id = p.section_id
             LEFT JOIN academic_subjects sub ON sub.id = p.subject_id
             WHERE p.teacher_id = ?
             ORDER BY p.id DESC LIMIT 100"
        );
        $st->execute([$tid]);
        $items = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $lpStatus = (string) ($r['status'] ?? 'Draft');
            $tkt = api_issue_signed_ticket([
                'portal' => 'teacher',
                'uid' => $tid,
                'target' => 'lesson_plan_print',
                'params' => ['id' => (int) $r['id']],
            ], 600);
            $items[] = [
                'id' => (int) $r['id'],
                'class_id' => (int) ($r['class_id'] ?? 0),
                'section_id' => !empty($r['section_id']) ? (int) $r['section_id'] : null,
                'subject_id' => (int) ($r['subject_id'] ?? 0),
                'title' => (string) $r['title'],
                'chapter' => (string) ($r['chapter'] ?? ''),
                'class_name' => (string) ($r['class_name'] ?? ''),
                'section_name' => (string) ($r['section_name'] ?? 'All'),
                'subject_name' => (string) ($r['subject_name'] ?? ''),
                'lesson_date' => api_str_or_null($r['lesson_date'] ?? null),
                'duration_minutes' => !empty($r['duration_minutes']) ? (int) $r['duration_minutes'] : null,
                'objectives' => (string) ($r['objectives'] ?? ''),
                'description' => (string) ($r['objectives'] ?? ''),
                'methods' => (string) ($r['methods'] ?? ''),
                'materials' => (string) ($r['materials'] ?? ''),
                'activities' => (string) ($r['activities'] ?? ''),
                'assessment' => (string) ($r['assessment'] ?? ''),
                'homework' => (string) ($r['homework'] ?? ''),
                'admin_remarks' => api_str_or_null($r['admin_remarks'] ?? $r['remarks'] ?? null),
                'status' => $lpStatus,
                'approval_status' => $lpStatus,
                'print_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($tkt),
            ];
        }
        api_ok(['items' => $items]);
    }

    public static function marksSubject(PDO $pdo): never
    {
        self::requireEnabled('result_marks_entry_subject');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        require_once __DIR__ . '/../../../config/report_card_helpers.php';
        require_once __DIR__ . '/../../../config/exam_att_grid.php';
        require_once __DIR__ . '/../../../config/result_scope.php';

        $allowed = self::teacherAllowedMap($pdo, $tid);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = api_read_json_body();
            $classId = (int) ($body['class_id'] ?? 0);
            $shiftId = (int) ($body['shift_id'] ?? 0);
            $sectionId = (int) ($body['section_id'] ?? 0);
            $termId = (int) ($body['term_id'] ?? 0);
            $partId = (int) ($body['part_id'] ?? 0);
            $subjectId = (int) ($body['subject_id'] ?? 0);
            $marks = is_array($body['marks'] ?? null) ? $body['marks'] : [];

            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);

            if (!$classId || !$shiftId || !$sectionId || !$termId || !$partId || !$subjectId) {
                api_err('Class, Shift, Section, Term, Part ও Subject নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
            }
            if (!isset($allowed[$classId][$subjectId])) {
                api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
            }
            if (rc_is_result_locked($pdo, $sessionId, $classId, $termId)) {
                api_err('এই Class ও Term-এর রেজাল্ট Lock করা আছে।', 423, 'RESULT_LOCKED');
            }

            $fmSt = $pdo->prepare("SELECT full_mark_exam FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND part_id=? AND subject_id=? AND status='Active' AND full_mark_exam > 0 ORDER BY id DESC LIMIT 1");
            $fmSt->execute([$classId, $termId, $partId, $subjectId]);
            $fmRow = $fmSt->fetch(PDO::FETCH_ASSOC);
            if (!$fmRow) {
                api_err('এই Subject-এ পরীক্ষার Full Mark সেট করা নেই।', 422, 'SUBJECT_NOT_ASSIGNED_TO_EXAM');
            }
            $fullMark = (float) $fmRow['full_mark_exam'];

            $scopedIds = result_scope_students($pdo, array_map('intval', array_keys($marks)), $classId, $shiftId, $sectionId);
            $scopedMap = array_flip($scopedIds);
            $gate = ea_mark_states($pdo, $classId, $shiftId, $sectionId, $termId, $partId, $scopedIds, [$subjectId]);

            $up = $pdo->prepare(
                "INSERT INTO exam_marks (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained)"
            );
            $saved = 0;
            $skipped = 0;
            $pdo->beginTransaction();
            try {
                foreach ($marks as $stid => $val) {
                    $sid = (int) $stid;
                    if (!isset($scopedMap[$sid]) || ($gate['state'][$sid][$subjectId] ?? 'noelig') !== 'open') {
                        $skipped++;
                        continue;
                    }
                    $strVal = trim((string) ($val ?? ''));
                    if ($strVal === '') {
                        $up->execute([$sessionId, $termId, $partId, $subjectId, $classId, $shiftId, $sectionId, $sid, null]);
                        $saved++;
                    } elseif (is_numeric($strVal) && (float) $strVal >= 0 && (float) $strVal <= $fullMark) {
                        $up->execute([$sessionId, $termId, $partId, $subjectId, $classId, $shiftId, $sectionId, $sid, (float) $strVal]);
                        $saved++;
                    } else {
                        $skipped++;
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_err('মার্ক সংরক্ষণে ত্রুটি হয়েছে।', 500, 'MARKS_SAVE_FAILED');
            }

            api_ok(['saved_count' => $saved, 'skipped_count' => $skipped, 'full_mark' => $fullMark], "{$saved} জন শিক্ষার্থীর মার্ক সেভ হয়েছে");
        }

        // GET students + existing marks
        $classId = (int) ($_GET['class_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $partId = (int) ($_GET['part_id'] ?? 0);
        $subjectId = (int) ($_GET['subject_id'] ?? 0);

        if (!$classId || !$shiftId || !$sectionId || !$termId || !$partId || !$subjectId) {
            api_err('সব ফিল্টার নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
        }
        if (!isset($allowed[$classId][$subjectId])) {
            api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
        }

        $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
        $locked = rc_is_result_locked($pdo, $sessionId, $classId, $termId);
        $fmSt = $pdo->prepare("SELECT full_mark_exam FROM exam_assign_subjects WHERE class_id=? AND term_id=? AND part_id=? AND subject_id=? AND status='Active' ORDER BY id DESC LIMIT 1");
        $fmSt->execute([$classId, $termId, $partId, $subjectId]);
        $fullMark = (float) ($fmSt->fetchColumn() ?: 0);

        $w = ['s.class_id = ?', 's.shift_id = ?', 's.section_id = ?', "s.status = 'Active'", 'COALESCE(s.is_current, 1) = 1'];
        $p = [$classId, $shiftId, $sectionId];
        $groupId = (int) ($_GET['group_id'] ?? 0);
        if ($groupId > 0) {
            $w[] = 's.group_id = ?';
            $p[] = $groupId;
        }
        if (!empty($t['branch_id'])) {
            $w[] = '(s.branch_id IS NULL OR s.branch_id = ?)';
            $p[] = (int) $t['branch_id'];
        }
        $sSt = $pdo->prepare('SELECT s.id, s.student_id, s.roll_no, s.name_en, s.name_bn, s.religion FROM students s WHERE ' . implode(' AND ', $w) . ' ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC');
        $sSt->execute($p);
        $students = $sSt->fetchAll(PDO::FETCH_ASSOC);

        require_once __DIR__ . '/../../../config/subject_religion.php';
        sr_ensure($pdo);
        $subRel = '';
        try {
            $srQ = $pdo->prepare('SELECT religion FROM academic_subjects WHERE id = ? LIMIT 1');
            $srQ->execute([$subjectId]);
            $subRel = (string) ($srQ->fetchColumn() ?: '');
        } catch (Throwable $e) {
        }

        $mkMap = [];
        try {
            $mSt = $pdo->prepare('SELECT student_id, marks_obtained FROM exam_marks WHERE term_id=? AND part_id=? AND subject_id=? AND class_id=? AND shift_id=? AND section_id=?');
            $mSt->execute([$termId, $partId, $subjectId, $classId, $shiftId, $sectionId]);
            foreach ($mSt->fetchAll(PDO::FETCH_ASSOC) as $mr) {
                $mkMap[(int) $mr['student_id']] = $mr['marks_obtained'];
            }
        } catch (Throwable $e) {
        }

        $sids = array_map(fn($s) => (int) $s['id'], $students);
        $gate = $sids ? ea_mark_states($pdo, $classId, $shiftId, $sectionId, $termId, $partId, $sids, [$subjectId]) : ['state' => []];

        $rows = [];
        foreach ($students as $s) {
            $id = (int) $s['id'];
            $relOk = sr_applicable($subRel, (string) ($s['religion'] ?? ''));
            $stState = $relOk ? ($gate['state'][$id][$subjectId] ?? 'open') : 'norel';
            $rows[] = [
                'id' => $id,
                'student_id' => (string) $s['student_id'],
                'roll_no' => (string) $s['roll_no'],
                'name_en' => (string) $s['name_en'],
                'name_bn' => (string) ($s['name_bn'] ?? ''),
                'marks_obtained' => isset($mkMap[$id]) && $mkMap[$id] !== null ? (float) $mkMap[$id] : null,
                'editable' => !$locked && $fullMark > 0 && $stState === 'open',
                'gate_state' => $stState,
            ];
        }

        api_ok([
            'full_mark' => $fullMark,
            'locked' => $locked,
            'students' => $rows,
        ]);
    }

    public static function marksFormative(PDO $pdo): never
    {
        self::requireEnabled('result_formative_entry');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        require_once __DIR__ . '/../../../config/report_card_helpers.php';
        require_once __DIR__ . '/../../../config/formative_helpers.php';

        $pdo->exec("CREATE TABLE IF NOT EXISTS formative_scores (id INT AUTO_INCREMENT PRIMARY KEY, session_id INT NOT NULL, term_id INT NOT NULL, subject_id INT NOT NULL, student_id INT NOT NULL, kind VARCHAR(12) NOT NULL, ref_id INT NOT NULL DEFAULT 0, score DECIMAL(6,2) NOT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uniq_score (term_id, subject_id, student_id, kind, ref_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS formative_settings (id INT AUTO_INCREMENT PRIMARY KEY, session_id INT NOT NULL, class_id INT NOT NULL, subject_id INT NOT NULL DEFAULT 0, term_id INT NOT NULL DEFAULT 0, part_id INT NOT NULL DEFAULT 0, mode VARCHAR(20) NOT NULL DEFAULT 'Component', full_mark DECIMAL(6,2) NOT NULL DEFAULT 10, aggregate_method VARCHAR(20) NOT NULL DEFAULT 'Average', best_n INT NOT NULL DEFAULT 1, status VARCHAR(20) NOT NULL DEFAULT 'Active', updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, UNIQUE KEY uniq_scope (session_id, class_id, subject_id, term_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS formative_components (id INT AUTO_INCREMENT PRIMARY KEY, session_id INT NOT NULL, class_id INT NOT NULL, subject_id INT NOT NULL DEFAULT 0, name VARCHAR(100) NOT NULL, weight_percent DECIMAL(6,2) NOT NULL DEFAULT 0, source VARCHAR(20) NOT NULL DEFAULT 'Manual', `rank` INT NOT NULL DEFAULT 1, status VARCHAR(20) NOT NULL DEFAULT 'Active', KEY idx_scope (session_id, class_id, subject_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS formative_tests (id INT AUTO_INCREMENT PRIMARY KEY, session_id INT NOT NULL, class_id INT NOT NULL, subject_id INT NOT NULL DEFAULT 0, test_name VARCHAR(100) NOT NULL, max_score DECIMAL(6,2) NOT NULL DEFAULT 10, status VARCHAR(20) NOT NULL DEFAULT 'Active', KEY idx_scope (session_id, class_id, subject_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $pdo->exec("CREATE TABLE IF NOT EXISTS formative_test_terms (test_id INT NOT NULL, term_id INT NOT NULL, PRIMARY KEY (test_id, term_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $allowed = self::teacherAllowedMap($pdo, $tid);
        $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);

        $isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $body = $isPost ? api_read_json_body() : [];
        $classId = (int) ($isPost ? ($body['class_id'] ?? 0) : ($_GET['class_id'] ?? 0));
        $shiftId = (int) ($isPost ? ($body['shift_id'] ?? 0) : ($_GET['shift_id'] ?? 0));
        $sectionId = (int) ($isPost ? ($body['section_id'] ?? 0) : ($_GET['section_id'] ?? 0));
        $termId = (int) ($isPost ? ($body['term_id'] ?? 0) : ($_GET['term_id'] ?? 0));
        $subjectId = (int) ($isPost ? ($body['subject_id'] ?? 0) : ($_GET['subject_id'] ?? 0));

        if (!$classId || !$shiftId || !$sectionId || !$termId || !$subjectId) {
            api_err('Class, Shift, Section, Term ও Subject নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
        }
        if (!isset($allowed[$classId][$subjectId])) {
            api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
        }

        [$setting, $components, $tests] = fe_resolve($pdo, $sessionId, $classId, $subjectId, $termId);
        if (!$setting) {
            api_err('এই Class/Subject-এর জন্য এখনো Formative Settings কনফিগার করা হয়নি।', 404, 'FORMATIVE_NOT_CONFIGURED');
        }
        $locked = rc_is_result_locked($pdo, $sessionId, $classId, $termId);
        $fullMark = (float) ($setting['full_mark'] ?? 10);

        $w = ['s.class_id = ?', 's.shift_id = ?', 's.section_id = ?', "s.status = 'Active'", 'COALESCE(s.is_current, 1) = 1'];
        $p = [$classId, $shiftId, $sectionId];
        if (!empty($t['branch_id'])) {
            $w[] = '(s.branch_id IS NULL OR s.branch_id = ?)';
            $p[] = (int) $t['branch_id'];
        }
        $sSt = $pdo->prepare('SELECT s.id, s.student_id, s.roll_no, s.name_en FROM students s WHERE ' . implode(' AND ', $w) . ' ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC');
        $sSt->execute($p);
        $students = $sSt->fetchAll(PDO::FETCH_ASSOC);
        $studentIds = array_flip(array_map(fn($r) => (int) $r['id'], $students));

        if ($isPost) {
            if ($locked) {
                api_err('এই Class ও Term-এর রেজাল্ট Lock করা আছে।', 423, 'RESULT_LOCKED');
            }
            $mode = (string) ($setting['mode'] ?? 'Direct');
            $partId = (int) ($setting['part_id'] ?? 0);
            $upScore = $pdo->prepare(
                "INSERT INTO formative_scores (session_id, term_id, subject_id, student_id, kind, ref_id, score)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE score = VALUES(score)"
            );
            $upExam = $partId > 0 ? $pdo->prepare(
                "INSERT INTO exam_marks (session_id, term_id, part_id, subject_id, class_id, shift_id, section_id, student_id, marks_obtained)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE marks_obtained = VALUES(marks_obtained)"
            ) : null;

            $matrixInput = is_array($body['matrix'] ?? null) ? $body['matrix'] : null;
            $scoresInput = is_array($body['scores'] ?? null) ? $body['scores'] : [];
            $saved = 0;
            $pdo->beginTransaction();
            try {
                if ($mode === 'Component' && $components && $matrixInput !== null) {
                    foreach ($matrixInput as $sidRaw => $cols) {
                        $sid = (int) $sidRaw;
                        if (!isset($studentIds[$sid]) || !is_array($cols)) {
                            continue;
                        }
                        $inComp = [];
                        foreach ($components as $c) {
                            $cid = (int) $c['id'];
                            if (!array_key_exists((string) $cid, $cols) && !array_key_exists($cid, $cols)) {
                                continue;
                            }
                            $rawV = $cols[(string) $cid] ?? $cols[$cid] ?? '';
                            if (trim((string) $rawV) === '' || !is_numeric($rawV)) {
                                continue;
                            }
                            $v = min(100.0, max(0.0, (float) $rawV));
                            $inComp[$cid] = $v;
                            $upScore->execute([$sessionId, $termId, $subjectId, $sid, 'comp', $cid, $v]);
                        }
                        $tot = fe_compute($setting, $components, $tests, ['c' => $inComp]);
                        if ($tot !== null) {
                            if ($upExam) {
                                $upExam->execute([$sessionId, $termId, $partId, $subjectId, $classId, $shiftId, $sectionId, $sid, $tot]);
                            }
                            $saved++;
                        }
                    }
                } elseif ($tests && $matrixInput !== null) {
                    foreach ($matrixInput as $sidRaw => $cols) {
                        $sid = (int) $sidRaw;
                        if (!isset($studentIds[$sid]) || !is_array($cols)) {
                            continue;
                        }
                        $inTest = [];
                        foreach ($tests as $tst) {
                            $tidRef = (int) $tst['id'];
                            $tMax = (float) ($tst['max_score'] ?? 10);
                            if (!array_key_exists((string) $tidRef, $cols) && !array_key_exists($tidRef, $cols)) {
                                continue;
                            }
                            $rawV = $cols[(string) $tidRef] ?? $cols[$tidRef] ?? '';
                            if (trim((string) $rawV) === '' || !is_numeric($rawV)) {
                                continue;
                            }
                            $v = min($tMax, max(0.0, (float) $rawV));
                            $inTest[$tidRef] = $v;
                            $upScore->execute([$sessionId, $termId, $subjectId, $sid, 'test', $tidRef, $v]);
                        }
                        $tot = fe_compute($setting, $components, $tests, ['t' => $inTest]);
                        if ($tot !== null) {
                            if ($upExam) {
                                $upExam->execute([$sessionId, $termId, $partId, $subjectId, $classId, $shiftId, $sectionId, $sid, $tot]);
                            }
                            $saved++;
                        }
                    }
                } else {
                    foreach ($scoresInput as $sidRaw => $val) {
                        $sid = (int) $sidRaw;
                        if (!isset($studentIds[$sid])) {
                            continue;
                        }
                        $strVal = trim((string) ($val ?? ''));
                        if ($strVal === '' || !is_numeric($strVal)) {
                            continue;
                        }
                        $num = min($fullMark, max(0.0, (float) $strVal));
                        $upScore->execute([$sessionId, $termId, $subjectId, $sid, 'direct', 0, $num]);
                        if ($upExam) {
                            $upExam->execute([$sessionId, $termId, $partId, $subjectId, $classId, $shiftId, $sectionId, $sid, $num]);
                        }
                        $saved++;
                    }
                }
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                api_err('Formative মার্ক সেভ করা যায়নি।', 500, 'FORMATIVE_SAVE_FAILED');
            }
            api_ok(['saved_count' => $saved, 'full_mark' => $fullMark], "{$saved} জন শিক্ষার্থীর Formative মার্ক সেভ হয়েছে");
        }

        $allScores = [];
        $fsSt = $pdo->prepare('SELECT student_id, kind, ref_id, score FROM formative_scores WHERE term_id=? AND subject_id=?');
        $fsSt->execute([$termId, $subjectId]);
        foreach ($fsSt->fetchAll(PDO::FETCH_ASSOC) as $fr) {
            $sid = (int) $fr['student_id'];
            $kind = (string) $fr['kind'];
            $refId = (int) $fr['ref_id'];
            $val = (float) $fr['score'];
            if ($kind === 'comp') {
                $allScores[$sid]['c'][$refId] = $val;
            } elseif ($kind === 'test') {
                $allScores[$sid]['t'][$refId] = $val;
            } else {
                $allScores[$sid]['d'] = $val;
            }
        }

        $rows = [];
        foreach ($students as $s) {
            $id = (int) $s['id'];
            $in = $allScores[$id] ?? ['c' => [], 't' => [], 'd' => null];
            $computed = fe_compute($setting, $components, $tests, $in);
            $rows[] = [
                'id' => $id,
                'student_id' => (string) $s['student_id'],
                'roll_no' => (string) $s['roll_no'],
                'name_en' => (string) $s['name_en'],
                'score' => $computed ?? ($in['d'] ?? null),
                'comp_scores' => $in['c'] ?? [],
                'test_scores' => $in['t'] ?? [],
                'editable' => !$locked,
            ];
        }

        api_ok([
            'mode' => (string) ($setting['mode'] ?? 'Direct'),
            'aggregate_method' => (string) ($setting['aggregate_method'] ?? 'Average'),
            'full_mark' => $fullMark,
            'locked' => $locked,
            'components' => array_map(fn($c) => ['id' => (int) $c['id'], 'name' => (string) $c['name'], 'weight_percent' => (float) $c['weight_percent'], 'source' => (string) ($c['source'] ?? 'Manual')], $components),
            'tests' => array_map(fn($x) => ['id' => (int) $x['id'], 'test_name' => (string) $x['test_name'], 'max_score' => (float) $x['max_score']], $tests),
            'students' => $rows,
        ]);
    }

    public static function leaves(PDO $pdo): never
    {
        if (!sp_module_enabled('hr')) {
            api_err('HR / Leave মডিউলটি বর্তমানে সক্রিয় নয়।', 403, 'MODULE_DISABLED');
        }
        self::requireEnabled('leave_applications');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        $empTypeId = (int) ($t['employee_type_id'] ?? 0);

        require_once __DIR__ . '/../../../config/branch_scope.php';
        require_once __DIR__ . '/../../../config/leave_application_helpers.php';
        la_ensure_schema($pdo);
        la_ensure_default_leave_types($pdo);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = api_read_json_body();
            $action = (string) ($body['action'] ?? 'apply');

            if ($action === 'cancel') {
                $leaveId = (int) ($body['leave_id'] ?? 0);
                $del = $pdo->prepare("DELETE FROM leave_registers WHERE id = ? AND employee_id = ? AND approval_status = 'Pending'");
                $del->execute([$leaveId, $tid]);
                if ($del->rowCount() === 0) {
                    api_err('শুধু নিজের Pending ছুটির আবেদন বাতিল করা যাবে।', 404, 'LEAVE_NOT_FOUND');
                }
                api_ok([], 'ছুটির আবেদন বাতিল করা হয়েছে');
            }

            $leaveTypeId = (int) ($body['leave_type_id'] ?? 0);
            $fromDate = trim((string) ($body['from_date'] ?? ''));
            $toDate = trim((string) ($body['to_date'] ?? ''));
            $reason = mb_substr(trim((string) ($body['reason'] ?? '')), 0, 1000);
            $applicationDate = trim((string) ($body['application_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $applicationDate)) {
                $applicationDate = date('Y-m-d');
            }
            $recipientDesig = mb_substr(trim((string) ($body['recipient_designation'] ?? 'অধ্যক্ষ')), 0, 100);
            $desigSnapshot = mb_substr(trim((string) ($body['designation_snapshot'] ?? '')), 0, 120);
            $departmentOffice = mb_substr(trim((string) ($body['department_office'] ?? '')), 0, 180);
            $leaveAddressPhone = mb_substr(trim((string) ($body['leave_address_phone'] ?? '')), 0, 255);
            $relieverInfo = mb_substr(trim((string) ($body['reliever_info'] ?? '')), 0, 255);
            $leaveCategoryBox = mb_substr(trim((string) ($body['leave_category_box'] ?? '')), 0, 60);
            $payCategoryBox = mb_substr(trim((string) ($body['pay_category_box'] ?? 'বৈতনিক')), 0, 40);
            $leaveTimeText = mb_substr(trim((string) ($body['leave_time_text'] ?? '')), 0, 120);
            $leaveDueText = mb_substr(trim((string) ($body['leave_due_text'] ?? '')), 0, 120);
            $rejoiningDateText = mb_substr(trim((string) ($body['rejoining_date_text'] ?? '')), 0, 100);

            $ltSt = $pdo->prepare("SELECT id, title, employee_type_id FROM leave_types WHERE id = ? AND status = 'Active' LIMIT 1");
            $ltSt->execute([$leaveTypeId]);
            $ltRow = $ltSt->fetch(PDO::FETCH_ASSOC);
            if (!$ltRow || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
                api_err('Leave Type ও সঠিক তারিখ দিন।', 422, 'VALIDATION_ERROR');
            }
            if (strtotime($toDate) < strtotime($fromDate)) {
                api_err('To Date অবশ্যই From Date-এর সমান বা পরে হতে হবে।', 422, 'INVALID_DATE_RANGE');
            }
            if ($reason === '') {
                api_err('ছুটির কারণ লিখুন।', 422, 'REASON_REQUIRED');
            }
            if ($leaveCategoryBox === '') {
                $leaveCategoryBox = la_infer_category_box((string) ($ltRow['title'] ?? ''));
            }
            $totalDays = (int) ((strtotime($toDate) - strtotime($fromDate)) / 86400) + 1;
            $effTypeId = $empTypeId > 0 ? $empTypeId : (!empty($ltRow['employee_type_id']) ? (int) $ltRow['employee_type_id'] : null);
            $pdo->prepare(
                "INSERT INTO leave_registers (
                    branch_id, employee_type_id, employee_id, leave_type_id,
                    from_date, to_date, total_days, status, approval_status, reason, applied_by_teacher,
                    application_date, recipient_designation, applicant_name_snapshot, designation_snapshot, department_office,
                    leave_address_phone, reliever_info, leave_category_box, pay_category_box, leave_time_text, leave_due_text, rejoining_date_text
                ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', 'Pending', ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                !empty($t['branch_id']) ? (int) $t['branch_id'] : null,
                $effTypeId, $tid, $leaveTypeId, $fromDate, $toDate, $totalDays, $reason,
                $applicationDate, $recipientDesig, mb_substr((string) ($t['name'] ?? ''), 0, 180),
                $desigSnapshot, $departmentOffice, $leaveAddressPhone, $relieverInfo,
                $leaveCategoryBox, $payCategoryBox, $leaveTimeText, $leaveDueText, $rejoiningDateText,
            ]);
            api_ok(['id' => (int) $pdo->lastInsertId()], 'ছুটির আবেদন জমা হয়েছে (Approval Pending)', 201);
        }

        $types = [];
        $balances = [];
        $colleagues = [];
        $applications = [];
        try {
            $usedMap = [];
            $uSt = $pdo->prepare("SELECT leave_type_id, SUM(total_days) AS used_days FROM leave_registers WHERE employee_id = ? AND approval_status = 'Approved' AND YEAR(from_date) = YEAR(CURDATE()) GROUP BY leave_type_id");
            $uSt->execute([$tid]);
            foreach ($uSt->fetchAll(PDO::FETCH_ASSOC) as $ur) {
                $usedMap[(int) $ur['leave_type_id']] = (int) $ur['used_days'];
            }

            $ltSt = $pdo->prepare("SELECT id, title, short_title, leave_days FROM leave_types WHERE status = 'Active' AND (employee_type_id IS NULL OR employee_type_id = 0 OR employee_type_id = ?) ORDER BY title ASC");
            $ltSt->execute([$empTypeId]);
            foreach ($ltSt->fetchAll(PDO::FETCH_ASSOC) as $lt) {
                $ltId = (int) $lt['id'];
                $quota = (int) $lt['leave_days'];
                $used = $usedMap[$ltId] ?? 0;
                $types[] = [
                    'id' => $ltId,
                    'title' => (string) $lt['title'],
                    'short_title' => (string) $lt['short_title'],
                    'leave_days' => $quota,
                ];
                $balances[] = [
                    'leave_type_id' => $ltId,
                    'title' => (string) $lt['title'],
                    'short_title' => (string) $lt['short_title'],
                    'quota' => $quota,
                    'used' => $used,
                    'remaining' => max(0, $quota - $used),
                ];
            }

            $cW = ["type = 'Teachers'", "status = 'Active'", 'id <> ?'];
            $cP = [$tid];
            if (!empty($t['branch_id'])) {
                $cW[] = '(branch_id IS NULL OR branch_id = ?)';
                $cP[] = (int) $t['branch_id'];
            }
            $cSt = $pdo->prepare('SELECT id, name, mobile FROM employees WHERE ' . implode(' AND ', $cW) . ' ORDER BY name ASC LIMIT 100');
            $cSt->execute($cP);
            foreach ($cSt->fetchAll(PDO::FETCH_ASSOC) as $cr) {
                $colleagues[] = ['id' => (int) $cr['id'], 'name' => (string) $cr['name'], 'mobile' => (string) ($cr['mobile'] ?? '')];
            }

            $lrSt = $pdo->prepare(
                "SELECT lr.*, lt.title AS leave_type_title
                 FROM leave_registers lr
                 LEFT JOIN leave_types lt ON lt.id = lr.leave_type_id
                 WHERE lr.employee_id = ?
                 ORDER BY lr.id DESC LIMIT 50"
            );
            $lrSt->execute([$tid]);
            foreach ($lrSt->fetchAll(PDO::FETCH_ASSOC) as $lr) {
                $pt = api_issue_signed_ticket([
                    'portal' => 'teacher',
                    'uid' => $tid,
                    'target' => 'leave_print',
                    'params' => ['id' => (int) $lr['id']],
                ], 600);
                $applications[] = [
                    'id' => (int) $lr['id'],
                    'leave_type_title' => (string) ($lr['leave_type_title'] ?? 'Leave'),
                    'leave_category_box' => (string) ($lr['leave_category_box'] ?? ''),
                    'pay_category_box' => (string) ($lr['pay_category_box'] ?? ''),
                    'sanction_pay_type' => api_str_or_null($lr['sanction_pay_type'] ?? null),
                    'from_date' => (string) $lr['from_date'],
                    'to_date' => (string) $lr['to_date'],
                    'total_days' => (int) $lr['total_days'],
                    'approval_status' => (string) ($lr['approval_status'] ?? 'Pending'),
                    'reason' => (string) ($lr['reason'] ?? ''),
                    'admin_review_note' => api_str_or_null($lr['admin_review_note'] ?? null),
                    'reviewed_by' => api_str_or_null($lr['reviewed_by'] ?? null),
                    'print_url' => api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($pt),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['leave_types' => $types, 'balances' => $balances, 'colleagues' => $colleagues, 'applications' => $applications]);
    }

    public static function questions(PDO $pdo): never
    {
        self::requireEnabled('teacher_questions');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        require_once __DIR__ . '/../../../config/teacher_question_helpers.php';
        tq_ensure_tables($pdo);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $body = api_read_json_body();
            $action = trim((string) ($_POST['action'] ?? $body['action'] ?? 'create'));

            if ($action === 'delete') {
                $qId = (int) ($body['id'] ?? $_POST['id'] ?? 0);
                $del = $pdo->prepare("DELETE FROM teacher_question_papers WHERE id = ? AND teacher_id = ? AND status IN ('Pending','Rejected')");
                $del->execute([$qId, $tid]);
                if ($del->rowCount() === 0) {
                    api_err('শুধুমাত্র Pending বা Rejected প্রশ্নপত্র মুছে ফেলা যাবে।', 404, 'CANNOT_DELETE');
                }
                api_ok([], 'প্রশ্নপত্র মুছে ফেলা হয়েছে');
            }

            $qEditId = (int) ($_POST['id'] ?? $body['id'] ?? 0);
            $classId = (int) ($_POST['class_id'] ?? $body['class_id'] ?? 0);
            $subjectId = (int) ($_POST['subject_id'] ?? $body['subject_id'] ?? 0);
            $examName = mb_substr(trim((string) ($_POST['exam_name'] ?? $body['exam_name'] ?? '')), 0, 150);
            $examDateRaw = trim((string) ($_POST['exam_date'] ?? $body['exam_date'] ?? ''));
            $examDate = preg_match('/^\d{4}-\d{2}-\d{2}$/', $examDateRaw) ? $examDateRaw : null;
            $fullMarks = (float) ($_POST['full_marks'] ?? $body['full_marks'] ?? 100);
            $duration = (int) ($_POST['duration_minutes'] ?? $body['duration_minutes'] ?? 0) ?: null;
            $title = mb_substr(trim((string) ($_POST['title'] ?? $body['title'] ?? '')), 0, 200);
            $qText = mb_substr(trim((string) ($_POST['question_text'] ?? $body['question_text'] ?? '')), 0, 60000);

            $allowed = self::teacherAllowedMap($pdo, $tid);
            if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                api_err('Class, Subject ও শিরোনাম দিন।', 422, 'VALIDATION_ERROR');
            }
            if (!isset($allowed[$classId][$subjectId])) {
                api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
            }

            $filePath = null;
            $fileName = null;
            $fileExt = null;
            $file = $_FILES['question_file'] ?? null;
            if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $upRes = tq_handle_upload($file, __DIR__ . '/../../..');
                if (empty($upRes['ok'])) {
                    api_err((string) ($upRes['error'] ?? 'ফাইল আপলোড ব্যর্থ হয়েছে।'), 422, 'UPLOAD_ERROR');
                }
                $filePath = $upRes['file_path'];
                $fileName = $upRes['file_name'];
                $fileExt = $upRes['file_ext'];
            } else {
                $allowedExts = array_keys(tq_allowed_types());
                $upload = api_extract_upload(['question_file'], $body, 10 * 1024 * 1024, $allowedExts);
                if ($upload) {
                    $ext = (string) $upload['ext'];
                    $bytes = (string) ($upload['bytes'] ?? '');
                    if (function_exists('finfo_open')) {
                        $fi = finfo_open(FILEINFO_MIME_TYPE);
                        $mime = $fi ? (string) finfo_buffer($fi, $bytes) : '';
                        if ($fi) {
                            finfo_close($fi);
                        }
                        $mimeMap = [
                            'pdf' => ['application/pdf'],
                            'jpg' => ['image/jpeg'],
                            'jpeg' => ['image/jpeg'],
                            'png' => ['image/png'],
                            'doc' => ['application/msword', 'application/octet-stream', 'application/CDFV2'],
                            'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
                        ];
                        if (!isset($mimeMap[$ext]) || !in_array($mime, $mimeMap[$ext], true)) {
                            api_err('ফাইলের ধরন ও কনটেন্ট মিলছে না। শুধু PDF, Word (doc/docx) বা JPG/PNG দিন।', 422, 'INVALID_FILE_TYPE');
                        }
                    }
                    $storageDir = tq_storage_dir(__DIR__ . '/../../..');
                    $fname = 'q_' . bin2hex(random_bytes(16)) . '.' . $ext;
                    if (file_put_contents($storageDir . $fname, $bytes, LOCK_EX) === false) {
                        api_err('প্রশ্নপত্র ফাইল সেভ করা যায়নি।', 500, 'UPLOAD_WRITE_ERROR');
                    }
                    $filePath = $fname;
                    $fileName = mb_substr((string) ($upload['name'] ?? $fname), 0, 200);
                    $fileExt = $ext;
                }
            }

            if ($action === 'update' && $qEditId > 0) {
                try {
                    $pdo->prepare(
                        "UPDATE teacher_question_papers
                         SET class_id = ?, subject_id = ?, exam_name = ?, exam_date = ?, full_marks = ?, duration_minutes = ?, title = ?, question_text = ?,
                             file_path = COALESCE(?, file_path), file_name = COALESCE(?, file_name), file_ext = COALESCE(?, file_ext), status = 'Pending'
                         WHERE id = ? AND teacher_id = ? AND status IN ('Pending','Rejected')"
                    )->execute([$classId, $subjectId, $examName, $examDate, $fullMarks, $duration, $title, $qText, $filePath, $fileName, $fileExt, $qEditId, $tid]);
                } catch (Throwable $eU) {
                    $pdo->prepare(
                        "UPDATE teacher_question_papers SET class_id = ?, subject_id = ?, exam_name = ?, title = ?, question_text = ?, status = 'Pending'
                         WHERE id = ? AND teacher_id = ? AND status IN ('Pending','Rejected')"
                    )->execute([$classId, $subjectId, $examName, $title, $qText, $qEditId, $tid]);
                }
                api_ok(['id' => $qEditId], 'প্রশ্নপত্র আপডেট হয়েছে');
            }

            try {
                $pdo->prepare(
                    "INSERT INTO teacher_question_papers
                     (branch_id, class_id, subject_id, teacher_id, exam_name, exam_date, full_marks, duration_minutes, title, question_text, file_path, file_name, file_ext, status, submitted_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())"
                )->execute([
                    !empty($t['branch_id']) ? (int) $t['branch_id'] : null,
                    $classId, $subjectId, $tid, $examName, $examDate, $fullMarks, $duration,
                    $title, $qText, $filePath, $fileName, $fileExt,
                ]);
            } catch (Throwable $eI) {
                $pdo->prepare(
                    "INSERT INTO teacher_question_papers (branch_id, class_id, subject_id, teacher_id, exam_name, title, question_text, file_path, file_name, file_ext, status, submitted_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Pending', NOW())"
                )->execute([
                    !empty($t['branch_id']) ? (int) $t['branch_id'] : null,
                    $classId, $subjectId, $tid, $examName, $title, $qText, $filePath, $fileName, $fileExt,
                ]);
            }
            api_ok(['id' => (int) $pdo->lastInsertId()], 'প্রশ্নপত্র আপলোড হয়েছে', 201);
        }

        $st = $pdo->prepare(
            "SELECT q.*, c.class_name, sub.subject_name
             FROM teacher_question_papers q
             LEFT JOIN academic_classes c ON c.id = q.class_id
             LEFT JOIN academic_subjects sub ON sub.id = q.subject_id
             WHERE q.teacher_id = ?
             ORDER BY q.id DESC LIMIT 50"
        );
        $st->execute([$tid]);
        $items = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $fileUrl = null;
            if (!empty($r['file_path'])) {
                $ft = api_issue_signed_ticket([
                    'portal' => 'teacher',
                    'uid' => $tid,
                    'target' => 'question_file',
                    'params' => ['id' => (int) $r['id']],
                ], 600);
                $fileUrl = api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ft);
            }
            $items[] = [
                'id' => (int) $r['id'],
                'class_id' => (int) ($r['class_id'] ?? 0),
                'subject_id' => (int) ($r['subject_id'] ?? 0),
                'title' => (string) $r['title'],
                'exam_name' => (string) ($r['exam_name'] ?? ''),
                'exam_date' => api_str_or_null($r['exam_date'] ?? null),
                'full_marks' => isset($r['full_marks']) ? (float) $r['full_marks'] : null,
                'duration_minutes' => !empty($r['duration_minutes']) ? (int) $r['duration_minutes'] : null,
                'question_text' => (string) ($r['question_text'] ?? ''),
                'file_name' => api_str_or_null($r['file_name'] ?? null),
                'file_url' => $fileUrl,
                'admin_remarks' => api_str_or_null($r['admin_remarks'] ?? $r['remarks'] ?? null),
                'class_name' => (string) ($r['class_name'] ?? ''),
                'subject_name' => (string) ($r['subject_name'] ?? ''),
                'status' => (string) ($r['status'] ?? 'Pending'),
                'created_at' => (string) ($r['created_at'] ?? ''),
            ];
        }
        api_ok(['items' => $items]);
    }

    public static function liveClasses(PDO $pdo): never
    {
        self::requireEnabled('live_class');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];

        try {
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
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY idx_class_section (class_id, section_id),
                    KEY idx_subject (subject_id),
                    KEY idx_teacher (teacher_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            require_once __DIR__ . '/../../../config/branch_scope.php';
            branch_ensure_column($pdo, 'elearning_live_classes');
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = trim((string) ($body['action'] ?? 'create'));

            if ($action === 'delete') {
                $lcId = (int) ($body['id'] ?? 0);
                $del = $pdo->prepare('DELETE FROM elearning_live_classes WHERE id = ? AND teacher_id = ?');
                $del->execute([$lcId, $tid]);
                if ($del->rowCount() === 0) {
                    api_err('লাইভ ক্লাস পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                api_ok([], 'লাইভ ক্লাস মুছে ফেলা হয়েছে');
            }

            if ($action === 'set_status') {
                $lcId = (int) ($body['id'] ?? 0);
                $stVal = trim((string) ($body['status'] ?? ''));
                if (!in_array($stVal, ['Scheduled', 'Live', 'Ended', 'Cancelled'], true)) {
                    api_err('অবৈধ স্ট্যাটাস।', 422, 'VALIDATION_ERROR');
                }
                $pdo->prepare('UPDATE elearning_live_classes SET status = ? WHERE id = ? AND teacher_id = ?')
                    ->execute([$stVal, $lcId, $tid]);
                api_ok(['id' => $lcId, 'status' => $stVal], 'লাইভ ক্লাস স্ট্যাটাস আপডেট হয়েছে');
            }

            $lcEditId = (int) ($body['id'] ?? 0);
            $classId = (int) ($body['class_id'] ?? 0);
            $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
            $subjectId = (int) ($body['subject_id'] ?? 0);
            $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 200);
            $desc = trim((string) ($body['description'] ?? ''));
            $meetingUrl = trim((string) ($body['meeting_url'] ?? ''));
            $platform = trim((string) ($body['platform'] ?? '100ms'));
            $schedRaw = trim((string) ($body['scheduled_at'] ?? ''));
            $schedTs = $schedRaw !== '' ? strtotime($schedRaw) : false;
            $duration = max(10, min(240, (int) ($body['duration_minutes'] ?? 40)));

            $allowed = self::teacherAllowedMap($pdo, $tid);
            if ($classId <= 0 || $subjectId <= 0 || $title === '' || $schedTs === false) {
                api_err('Class, Subject, শিরোনাম ও সঠিক সময় (scheduled_at) আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
            if (!isset($allowed[$classId][$subjectId])) {
                api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
            }
            $cleanDesc = self::parseLiveClassMeta($desc)['clean_description'];
            $desc = $meetingUrl !== ''
                ? trim(($platform ? "[{$platform}] " : '') . $meetingUrl . ($cleanDesc !== '' ? "\n" . $cleanDesc : ''))
                : $cleanDesc;
            $scheduledAt = date('Y-m-d H:i:s', $schedTs);
            $branchId = !empty($t['branch_id']) ? (int) $t['branch_id'] : null;

            if ($action === 'update' && $lcEditId > 0) {
                $pdo->prepare(
                    'UPDATE elearning_live_classes SET class_id = ?, section_id = ?, subject_id = ?, title = ?, description = ?, scheduled_at = ?, duration_minutes = ? WHERE id = ? AND teacher_id = ?'
                )->execute([$classId, $sectionId, $subjectId, $title, $desc !== '' ? $desc : null, $scheduledAt, $duration, $lcEditId, $tid]);
                api_ok(['id' => $lcEditId], 'লাইভ ক্লাস আপডেট হয়েছে');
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
            )->execute([$branchId, $classId, $sectionId, $subjectId, $tid, $title, $desc !== '' ? $desc : null, $scheduledAt, $duration, $roomId, $roomErr]);
            $id = (int) $pdo->lastInsertId();
            $ticket = api_issue_signed_ticket([
                'portal' => 'teacher',
                'uid' => $tid,
                'target' => 'live_class_host',
                'params' => ['id' => $id],
            ], 600);
            api_ok([
                'id' => $id,
                'title' => $title,
                'description' => $desc,
                'class_id' => $classId,
                'section_id' => $sectionId,
                'subject_id' => $subjectId,
                'scheduled_at' => $scheduledAt,
                'duration_minutes' => $duration,
                'status' => 'Scheduled',
                'meeting_url' => $meetingUrl !== '' ? $meetingUrl : null,
                'host_url' => $meetingUrl !== '' ? $meetingUrl : (api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket)),
            ], 'লাইভ ক্লাস নির্ধারণ করা হয়েছে', 201);
        }

        $items = [];
        try {
            $st = $pdo->prepare(
                "SELECT lc.*, c.class_name, s.section_name, sub.subject_name
                 FROM elearning_live_classes lc
                 LEFT JOIN academic_classes c ON c.id = lc.class_id
                 LEFT JOIN academic_sections s ON s.id = lc.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = lc.subject_id
                 WHERE lc.teacher_id = ?
                 ORDER BY FIELD(lc.status, 'Live', 'Scheduled', 'Ended', 'Cancelled'), lc.scheduled_at DESC LIMIT 50"
            );
            $st->execute([$tid]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $ticket = api_issue_signed_ticket([
                    'portal' => 'teacher',
                    'uid' => $tid,
                    'target' => 'live_class_host',
                    'params' => ['id' => (int) $r['id']],
                ], 600);
                $parsedMeta = self::parseLiveClassMeta((string) ($r['description'] ?? ''));
                $customUrl = $parsedMeta['meeting_url'];
                $items[] = [
                    'id' => (int) $r['id'],
                    'class_id' => (int) ($r['class_id'] ?? 0),
                    'section_id' => !empty($r['section_id']) ? (int) $r['section_id'] : null,
                    'subject_id' => (int) ($r['subject_id'] ?? 0),
                    'title' => (string) $r['title'],
                    'description' => $parsedMeta['clean_description'],
                    'platform' => $parsedMeta['platform'],
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'section_name' => (string) ($r['section_name'] ?? 'All'),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'scheduled_at' => (string) $r['scheduled_at'],
                    'duration_minutes' => (int) ($r['duration_minutes'] ?? 40),
                    'status' => (string) $r['status'],
                    'meeting_url' => $customUrl,
                    'host_url' => $customUrl ?: (api_base_url() . '/api/v1/web_bridge.php?ticket=' . urlencode($ticket)),
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }

    public static function recordedClasses(PDO $pdo): never
    {
        self::requireEnabled('recorded_class');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];

        require_once __DIR__ . '/../../../config/recorded_class_helpers.php';
        try {
            rc_ensure_schema($pdo);
        } catch (Throwable $e) {
        }

        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) === 'POST') {
            $body = api_read_json_body();
            $action = trim((string) ($_POST['action'] ?? $body['action'] ?? 'create'));

            if ($action === 'upload_video_chunk') {
                $res = rc_handle_video_chunk(__DIR__ . '/../../..', 'teacher:' . $tid, array_merge($body, $_POST), $_FILES['chunk'] ?? null);
                if (empty($res['ok'])) {
                    api_err((string) ($res['error'] ?? 'ভিডিও আপলোড ব্যর্থ হয়েছে।'), 422, 'VIDEO_UPLOAD_ERROR');
                }
                api_ok($res, !empty($res['done']) ? 'ভিডিও আপলোড সম্পন্ন হয়েছে' : 'চাঙ্ক গৃহীত');
            }

            if ($action === 'delete') {
                $rcId = (int) ($body['id'] ?? 0);
                $oldSt = $pdo->prepare('SELECT video_type, video_url FROM elearning_recorded_classes WHERE id = ? AND teacher_id = ? LIMIT 1');
                $oldSt->execute([$rcId, $tid]);
                $old = $oldSt->fetch(PDO::FETCH_ASSOC);
                $del = $pdo->prepare('DELETE FROM elearning_recorded_classes WHERE id = ? AND teacher_id = ?');
                $del->execute([$rcId, $tid]);
                if ($del->rowCount() === 0) {
                    api_err('রেকর্ডেড ক্লাস পাওয়া যায়নি।', 404, 'NOT_FOUND');
                }
                if ($old && ($old['video_type'] ?? '') === 'upload') {
                    rc_delete_local_video_if_unreferenced($pdo, __DIR__ . '/../../..', (string) ($old['video_url'] ?? ''));
                }
                api_ok([], 'রেকর্ডেড ক্লাস মুছে ফেলা হয়েছে');
            }

            if ($action === 'toggle_status') {
                $rcId = (int) ($body['id'] ?? 0);
                $pdo->prepare("UPDATE elearning_recorded_classes SET status = IF(status = 'Active', 'Inactive', 'Active') WHERE id = ? AND teacher_id = ?")
                    ->execute([$rcId, $tid]);
                api_ok(['id' => $rcId], 'স্ট্যাটাস পরিবর্তন হয়েছে');
            }

            $rcEditId = (int) ($body['id'] ?? 0);
            $classId = (int) ($body['class_id'] ?? 0);
            $sectionId = (int) ($body['section_id'] ?? 0) ?: null;
            $subjectId = (int) ($body['subject_id'] ?? 0);
            $title = mb_substr(trim((string) ($body['title'] ?? '')), 0, 200);
            $desc = trim((string) ($body['description'] ?? ''));
            $vp = trim((string) ($body['video_path'] ?? ''));
            $videoUrl = $vp !== '' ? $vp : trim((string) ($body['video_url'] ?? ''));
            $videoType = strtolower(trim((string) ($body['video_type'] ?? 'youtube')));
            if (!in_array($videoType, ['youtube', 'vimeo', 'upload'], true)) {
                $videoType = str_contains(strtolower($videoUrl), 'vimeo.com') ? 'vimeo' : 'youtube';
            }

            $allowed = self::teacherAllowedMap($pdo, $tid);
            if ($classId <= 0 || $subjectId <= 0 || $title === '') {
                api_err('Class, Subject ও শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
            if (!isset($allowed[$classId][$subjectId])) {
                api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
            }

            $old = null;
            if ($action === 'update' && $rcEditId > 0) {
                $oldSt = $pdo->prepare('SELECT video_type, video_url FROM elearning_recorded_classes WHERE id = ? AND teacher_id = ? LIMIT 1');
                $oldSt->execute([$rcEditId, $tid]);
                $old = $oldSt->fetch(PDO::FETCH_ASSOC) ?: null;
            }

            if ($videoType === 'upload') {
                $cleanRel = ltrim(str_replace('\\', '/', $videoUrl), '/');
                if ($cleanRel === '' && $old && ($old['video_type'] ?? '') === 'upload') {
                    $cleanRel = (string) ($old['video_url'] ?? '');
                }
                if (rc_resolve_local_abs(__DIR__ . '/../../..', $cleanRel) === null) {
                    api_err('আপলোডকৃত ভিডিও ফাইল পাওয়া যায়নি। অনুগ্রহ করে আবার আপলোড করুন।', 422, 'INVALID_VIDEO_UPLOAD');
                }
                if (rc_video_claimed_by_other($pdo, $cleanRel, $rcEditId)) {
                    api_err('এই ভিডিও ফাইলটি ইতিমধ্যে অন্য ক্লাসে যুক্ত আছে।', 403, 'VIDEO_ALREADY_CLAIMED');
                }
                $videoUrl = $cleanRel;
            } else {
                if ($videoUrl === '' || rc_embed_url($videoUrl, $videoType) === '') {
                    api_err('সঠিক YouTube বা Vimeo লিংক দিন।', 422, 'INVALID_VIDEO_URL');
                }
            }

            if ($action === 'update' && $rcEditId > 0) {
                $pdo->prepare(
                    'UPDATE elearning_recorded_classes SET class_id = ?, section_id = ?, subject_id = ?, title = ?, description = ?, video_type = ?, video_url = ? WHERE id = ? AND teacher_id = ?'
                )->execute([$classId, $sectionId, $subjectId, $title, $desc !== '' ? $desc : null, $videoType, mb_substr($videoUrl, 0, 500), $rcEditId, $tid]);
                if ($old && ($old['video_type'] ?? '') === 'upload' && (string) ($old['video_url'] ?? '') !== $videoUrl) {
                    rc_delete_local_video_if_unreferenced($pdo, __DIR__ . '/../../..', (string) $old['video_url']);
                }
                api_ok(['id' => $rcEditId], 'রেকর্ডেড ক্লাস আপডেট হয়েছে');
            }

            $branchId = !empty($t['branch_id']) ? (int) $t['branch_id'] : null;

            $pdo->prepare(
                "INSERT INTO elearning_recorded_classes (branch_id, class_id, section_id, subject_id, teacher_id, title, description, video_type, video_url, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Active')"
            )->execute([$branchId, $classId, $sectionId, $subjectId, $tid, $title, $desc !== '' ? $desc : null, $videoType, mb_substr($videoUrl, 0, 500)]);
            api_ok([
                'id' => (int) $pdo->lastInsertId(),
                'title' => $title,
                'video_type' => $videoType,
                'video_url' => $videoType === 'upload' ? (api_abs_url($videoUrl) ?? '') : $videoUrl,
                'video_path' => $videoUrl,
                'status' => 'Active',
            ], 'রেকর্ডেড ক্লাস যুক্ত হয়েছে', 201);
        }

        $items = [];
        try {
            $st = $pdo->prepare(
                "SELECT r.*, c.class_name, s.section_name, sub.subject_name
                 FROM elearning_recorded_classes r
                 LEFT JOIN academic_classes c ON c.id = r.class_id
                 LEFT JOIN academic_sections s ON s.id = r.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 WHERE r.teacher_id = ?
                 ORDER BY r.created_at DESC LIMIT 50"
            );
            $st->execute([$tid]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $vType = (string) ($r['video_type'] ?? 'youtube');
                $rawUrl = (string) ($r['video_url'] ?? '');
                $items[] = [
                    'id' => (int) $r['id'],
                    'class_id' => (int) ($r['class_id'] ?? 0),
                    'section_id' => !empty($r['section_id']) ? (int) $r['section_id'] : null,
                    'subject_id' => (int) ($r['subject_id'] ?? 0),
                    'title' => (string) $r['title'],
                    'description' => (string) ($r['description'] ?? ''),
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'section_name' => (string) ($r['section_name'] ?? 'All'),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'video_type' => $vType,
                    'video_url' => $vType === 'upload' ? (api_abs_url($rawUrl) ?? '') : $rawUrl,
                    'video_path' => $rawUrl,
                    'status' => (string) ($r['status'] ?? 'Active'),
                    'created_at' => (string) ($r['created_at'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }
        api_ok(['items' => $items]);
    }

    public static function blankSheet(PDO $pdo): never
    {
        self::requireEnabled('result_marks_entry_subject');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        $allowed = self::teacherAllowedMap($pdo, $tid);

        $classId = (int) ($_GET['class_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $partId = (int) ($_GET['part_id'] ?? 0);
        $subjectId = (int) ($_GET['subject_id'] ?? 0);

        if ($classId <= 0 || $subjectId <= 0) {
            api_err('class_id ও subject_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        if (!isset($allowed[$classId][$subjectId])) {
            api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
        }

        $instName = (string) ($GLOBALS['tenant']['school_name'] ?? 'School ERP');
        $className = '';
        $shiftName = '';
        $sectionName = '';
        $termName = '';
        $partName = '';
        $subjectName = '';
        $fullMark = 100.0;
        $passMark = 33.0;
        $students = [];

        try {
            $n = $pdo->query('SELECT institute_name FROM institute_settings WHERE id = 1 LIMIT 1')->fetchColumn();
            if (is_string($n) && trim($n) !== '') {
                $instName = trim($n);
            }
        } catch (Throwable $e) {
        }
        try {
            $c = $pdo->prepare('SELECT class_name FROM academic_classes WHERE id = ? LIMIT 1');
            $c->execute([$classId]);
            $className = (string) ($c->fetchColumn() ?: '');
            if ($shiftId > 0) {
                $sh = $pdo->prepare('SELECT shift_name FROM academic_shifts WHERE id = ? LIMIT 1');
                $sh->execute([$shiftId]);
                $shiftName = (string) ($sh->fetchColumn() ?: '');
            }
            if ($sectionId > 0) {
                $sec = $pdo->prepare('SELECT section_name FROM academic_sections WHERE id = ? LIMIT 1');
                $sec->execute([$sectionId]);
                $sectionName = (string) ($sec->fetchColumn() ?: '');
            }
            if ($termId > 0) {
                $tm = $pdo->prepare('SELECT term_name FROM exam_terms WHERE id = ? LIMIT 1');
                $tm->execute([$termId]);
                $termName = (string) ($tm->fetchColumn() ?: '');
            }
            if ($partId > 0) {
                $pt = $pdo->prepare('SELECT part_name FROM exam_parts WHERE id = ? LIMIT 1');
                $pt->execute([$partId]);
                $partName = (string) ($pt->fetchColumn() ?: '');
            }
            $sb = $pdo->prepare('SELECT subject_name, full_marks FROM academic_subjects WHERE id = ? LIMIT 1');
            $sb->execute([$subjectId]);
            $sbRow = $sb->fetch(PDO::FETCH_ASSOC);
            if ($sbRow) {
                $subjectName = (string) ($sbRow['subject_name'] ?? '');
                $fullMark = (float) ($sbRow['full_marks'] ?? 100);
            }
            if ($termId > 0 && $partId > 0) {
                $fm = $pdo->prepare("SELECT full_mark_exam, pass_mark_exam FROM exam_assign_subjects WHERE class_id = ? AND term_id = ? AND part_id = ? AND subject_id = ? AND status = 'Active' AND full_mark_exam > 0 ORDER BY id DESC LIMIT 1");
                $fm->execute([$classId, $termId, $partId, $subjectId]);
                $fmRow = $fm->fetch(PDO::FETCH_ASSOC);
                if ($fmRow) {
                    $fullMark = (float) ($fmRow['full_mark_exam'] ?? $fullMark);
                    $passMark = (float) ($fmRow['pass_mark_exam'] ?? $passMark);
                }
            }

            $sw = ['class_id = ?', "status = 'Active'", 'COALESCE(is_current, 1) = 1'];
            $sp = [$classId];
            if ($shiftId > 0) {
                $sw[] = 'shift_id = ?';
                $sp[] = $shiftId;
            }
            if ($sectionId > 0) {
                $sw[] = 'section_id = ?';
                $sp[] = $sectionId;
            }
            if (!empty($t['branch_id'])) {
                $sw[] = '(branch_id IS NULL OR branch_id = ?)';
                $sp[] = (int) $t['branch_id'];
            }
            $sSt = $pdo->prepare(
                'SELECT id, student_id, roll_no, name_en, name_bn FROM students WHERE ' . implode(' AND ', $sw) . ' ORDER BY CAST(roll_no AS UNSIGNED) ASC, id ASC'
            );
            $sSt->execute($sp);
            foreach ($sSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $students[] = [
                    'id' => (int) $sr['id'],
                    'student_id' => (string) ($sr['student_id'] ?? ''),
                    'roll_no' => (string) ($sr['roll_no'] ?? ''),
                    'name_en' => (string) ($sr['name_en'] ?? ''),
                    'name_bn' => (string) ($sr['name_bn'] ?? ''),
                    'marks_obtained' => null,
                    'remarks' => '',
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'institute_name' => $instName,
            'class_name' => $className,
            'shift_name' => $shiftName,
            'section_name' => $sectionName,
            'term_name' => $termName,
            'part_name' => $partName,
            'subject_name' => $subjectName,
            'full_mark' => $fullMark,
            'pass_mark' => $passMark,
            'header' => [
                'institute_name' => $instName,
                'class_id' => $classId,
                'class_name' => $className,
                'shift_name' => $shiftName,
                'section_name' => $sectionName,
                'term_name' => $termName,
                'part_name' => $partName,
                'subject_name' => $subjectName,
                'teacher_name' => (string) ($t['name'] ?? ''),
                'full_mark' => $fullMark,
                'pass_mark' => $passMark,
                'generated_at' => date('Y-m-d H:i:s'),
            ],
            'students' => $students,
        ]);
    }

    public static function examDutyPlan(PDO $pdo): never
    {
        self::requireEnabled('teacher_exam_duty_plan');
        $auth = api_require_auth($pdo, 'teacher');
        $teacherId = (int) $auth['teacher']['id'];
        require_once __DIR__ . '/../../../config/exam_duty_helper.php';
        edp_ensure_schema($pdo);

        $sessionRow = $pdo->query('SELECT id, session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
        $sessionId = $sessionRow ? (int) $sessionRow['id'] : 0;
        $sessionName = (string) ($sessionRow['session_name'] ?? '—');

        $tSt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY `rank` ASC, id ASC");
        $tSt->execute([$sessionId]);
        $terms = array_map(fn($r) => ['id' => (int) $r['id'], 'name' => (string) $r['term_name']], $tSt->fetchAll(PDO::FETCH_ASSOC));
        $fTerm = (int) ($_GET['term_id'] ?? 0);

        $dw = ['dp.session_id = ?', 'dp.employee_id = ?', "dp.status = 'Active'"];
        $dp = [$sessionId, $teacherId];
        if ($fTerm > 0) {
            $dw[] = 'dp.term_id = ?';
            $dp[] = $fTerm;
        }
        $duties = [];
        try {
            $dSt = $pdo->prepare(
                'SELECT dp.*, t.term_name, p.part_name, c.class_name, sub.subject_name
                 FROM exam_duty_plans dp
                 LEFT JOIN exam_terms t ON t.id = dp.term_id
                 LEFT JOIN exam_parts p ON p.id = dp.part_id
                 LEFT JOIN academic_classes c ON c.id = dp.class_id
                 LEFT JOIN academic_subjects sub ON sub.id = dp.subject_id
                 WHERE ' . implode(' AND ', $dw) . '
                 ORDER BY dp.exam_date ASC, dp.start_time ASC'
            );
            $dSt->execute($dp);
            foreach ($dSt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $duties[] = [
                    'id' => (int) $r['id'],
                    'exam_date' => (string) ($r['exam_date'] ?? ''),
                    'start_time' => edp_fmt_time($r['start_time'] ?? null),
                    'end_time' => edp_fmt_time($r['end_time'] ?? null),
                    'room_no' => (string) ($r['room_no'] ?? ''),
                    'duty_role' => (string) ($r['duty_role'] ?? ''),
                    'term_name' => (string) ($r['term_name'] ?? ''),
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'subject_name' => (string) ($r['subject_name'] ?? ''),
                    'remarks' => (string) ($r['remarks'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        $routine = [];
        try {
            foreach (edp_teacher_exam_routine($pdo, $sessionId, $teacherId, $fTerm) as $rr) {
                $routine[] = [
                    'exam_date' => (string) ($rr['exam_date'] ?? ''),
                    'start_time' => edp_fmt_time($rr['start_time'] ?? null),
                    'end_time' => edp_fmt_time($rr['end_time'] ?? null),
                    'class_name' => (string) ($rr['class_name'] ?? ''),
                    'section_name' => (string) ($rr['section_name'] ?? ''),
                    'subject_name' => (string) ($rr['subject_name'] ?? ''),
                    'term_name' => (string) ($rr['term_name'] ?? ''),
                    'part_name' => (string) ($rr['part_name'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok([
            'session_name' => $sessionName,
            'terms' => $terms,
            'selected_term_id' => $fTerm,
            'duties' => $duties,
            'exam_routine' => $routine,
        ]);
    }

    public static function formativeReport(PDO $pdo): never
    {
        self::requireEnabled('result_formative_report');
        $auth = api_require_auth($pdo, 'teacher');
        $t = $auth['teacher'];
        $tid = (int) $t['id'];
        $allowed = self::teacherAllowedMap($pdo, $tid);

        $classId = (int) ($_GET['class_id'] ?? 0);
        $shiftId = (int) ($_GET['shift_id'] ?? 0);
        $sectionId = (int) ($_GET['section_id'] ?? 0);
        $termId = (int) ($_GET['term_id'] ?? 0);
        $subjectId = (int) ($_GET['subject_id'] ?? 0);
        if (!$classId || !$shiftId || !$sectionId || !$termId || !$subjectId) {
            api_err('Class, Shift, Section, Term ও Subject নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
        }
        if (!isset($allowed[$classId][$subjectId])) {
            api_err('এই Class/Subject আপনাকে অ্যাসাইন করা হয়নি।', 403, 'NOT_ASSIGNED');
        }

        $items = [];
        $fullMark = 10.0;
        $mode = 'Direct';
        try {
            require_once __DIR__ . '/../../../config/formative_helpers.php';
            $sessionId = (int) ($pdo->query('SELECT id FROM academic_sessions WHERE is_current_session = 1 LIMIT 1')->fetchColumn() ?: 0);
            [$setting, $components, $tests] = fe_resolve($pdo, $sessionId, $classId, $subjectId, $termId);
            if ($setting) {
                $fullMark = (float) ($setting['full_mark'] ?? 10.0);
                $mode = (string) ($setting['mode'] ?? 'Direct');
            }

            $sw = ['class_id = ?', 'shift_id = ?', 'section_id = ?', "status = 'Active'", 'COALESCE(is_current, 1) = 1'];
            $sp = [$classId, $shiftId, $sectionId];
            if (!empty($t['branch_id'])) {
                $sw[] = '(branch_id IS NULL OR branch_id = ?)';
                $sp[] = (int) $t['branch_id'];
            }
            $sSt = $pdo->prepare('SELECT id, student_id, roll_no, name_en FROM students WHERE ' . implode(' AND ', $sw) . ' ORDER BY CAST(roll_no AS UNSIGNED) ASC, id ASC');
            $sSt->execute($sp);
            $students = $sSt->fetchAll(PDO::FETCH_ASSOC);

            $allScores = [];
            $scSt = $pdo->prepare('SELECT student_id, kind, ref_id, score FROM formative_scores WHERE term_id = ? AND subject_id = ?');
            $scSt->execute([$termId, $subjectId]);
            foreach ($scSt->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $sid = (int) $sr['student_id'];
                $k = (string) $sr['kind'];
                $ref = (int) $sr['ref_id'];
                $v = (float) $sr['score'];
                if ($k === 'comp') {
                    $allScores[$sid]['c'][$ref] = $v;
                } elseif ($k === 'test') {
                    $allScores[$sid]['t'][$ref] = $v;
                } else {
                    $allScores[$sid]['d'] = $v;
                }
            }

            foreach ($students as $s) {
                $sid = (int) $s['id'];
                $in = $allScores[$sid] ?? ['c' => [], 't' => [], 'd' => null];
                $sc = $setting ? fe_compute($setting, $components, $tests, $in) : ($in['d'] ?? null);
                $items[] = [
                    'id' => $sid,
                    'student_id' => (string) $s['student_id'],
                    'roll_no' => (string) $s['roll_no'],
                    'name_en' => (string) $s['name_en'],
                    'score' => $sc,
                    'percentage' => $sc !== null && $fullMark > 0 ? round(($sc / $fullMark) * 100, 1) : null,
                ];
            }
        } catch (Throwable $e) {
        }

        api_ok(['mode' => $mode, 'full_mark' => $fullMark, 'items' => $items]);
    }
}
