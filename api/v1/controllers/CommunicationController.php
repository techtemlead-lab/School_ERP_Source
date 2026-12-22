<?php
declare(strict_types=1);

class CommunicationController
{
    private const VALID_TEMPLATES = ['dedicated_only', 'class_teacher', 'all_teachers'];
    private const VALID_MSG_TYPES = ['text', 'call_invite', 'google_meet', 'image', 'file', 'audio'];

    private static function getRoutingTemplate(PDO $pdo): string
    {
        try {
            $tpl = $pdo->query('SELECT routing_template FROM comm_settings WHERE id = 1 LIMIT 1')->fetchColumn();
            if (is_string($tpl) && in_array($tpl, self::VALID_TEMPLATES, true)) {
                return $tpl;
            }
        } catch (Throwable $e) {
        }
        return 'dedicated_only';
    }

    private static function actorIdentity(PDO $pdo, array $auth): array
    {
        $portal = (string) $auth['portal'];
        if ($portal === 'admin') {
            $a = $auth['admin'];
            $roleTitle = trim((string) ($a['role_title'] ?? ''));
            if ($roleTitle === '') {
                $roleTitle = !empty($a['is_super_admin']) ? 'Super Admin' : (string) ($a['user_type'] ?? 'Admin');
            }
            $name = trim((string) ($a['full_name'] ?? ''));
            if ($name === '') {
                $name = (string) ($a['username'] ?? 'Admin');
            }
            return [
                'portal' => 'admin',
                'id' => (int) ($a['id'] ?? 0),
                'name' => $name,
                'role_title' => $roleTitle,
                'branch_id' => !empty($a['branch_id']) ? (int) $a['branch_id'] : 0,
            ];
        }

        if ($portal === 'teacher') {
            $t = $auth['teacher'];
            $desig = '';
            try {
                if (!empty($t['designation_id'])) {
                    $q = $pdo->prepare('SELECT title FROM designations WHERE id = ? LIMIT 1');
                    $q->execute([(int) $t['designation_id']]);
                    $desig = trim((string) ($q->fetchColumn() ?: ''));
                }
            } catch (Throwable $e) {
            }
            return [
                'portal' => 'teacher',
                'id' => (int) $t['id'],
                'name' => (string) ($t['name'] ?? 'Teacher'),
                'role_title' => $desig !== '' ? $desig : 'Teacher',
                'branch_id' => !empty($t['branch_id']) ? (int) $t['branch_id'] : 0,
            ];
        }

        $s = $auth['student'];
        $name = trim((string) ($s['name_en'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($s['name_bn'] ?? '')) ?: (string) ($s['student_id'] ?? 'Student');
        }
        return [
            'portal' => 'student',
            'id' => (int) $s['id'],
            'name' => $name,
            'role_title' => 'Student / Guardian',
            'branch_id' => !empty($s['branch_id']) ? (int) $s['branch_id'] : 0,
        ];
    }

    private static function listActiveTeachers(PDO $pdo): array
    {
        $out = [];
        try {
            $st = $pdo->query(
                "SELECT e.id, e.employee_id, e.name, e.branch_id, COALESCE(d.title, 'Teacher') AS designation
                 FROM employees e
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE e.type = 'Teachers' AND e.status = 'Active'
                 ORDER BY e.name ASC, e.id ASC"
            );
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[] = [
                    'id' => (int) $r['id'],
                    'employee_id' => (string) ($r['employee_id'] ?? ''),
                    'name' => (string) ($r['name'] ?? ''),
                    'designation' => (string) ($r['designation'] ?? 'Teacher'),
                    'branch_id' => !empty($r['branch_id']) ? (int) $r['branch_id'] : null,
                ];
            }
        } catch (Throwable $e) {
        }
        return $out;
    }

    private static function listActiveClasses(PDO $pdo): array
    {
        $out = [];
        try {
            $st = $pdo->query("SELECT id, class_name FROM academic_classes WHERE status = 'Active' ORDER BY id ASC");
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[] = [
                    'id' => (int) $r['id'],
                    'class_name' => (string) ($r['class_name'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
            try {
                $st = $pdo->query("SELECT id, class_name FROM academic_classes ORDER BY id ASC");
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $out[] = [
                        'id' => (int) $r['id'],
                        'class_name' => (string) ($r['class_name'] ?? ''),
                    ];
                }
            } catch (Throwable $e2) {
            }
        }
        return $out;
    }

    private static function listAdminDirectory(PDO $pdo): array
    {
        $admins = [[
            'id' => 0,
            'username' => 'admin',
            'full_name' => 'Super Admin Office',
            'role_title' => 'Super Admin',
            'user_type' => 'Super Admin',
        ]];
        try {
            $st = $pdo->query(
                "SELECT id, username, full_name, role_title, user_type
                 FROM system_users
                 WHERE status = 'Active' AND user_type != 'Demo'
                   AND (expires_at IS NULL OR expires_at > NOW())
                 ORDER BY CASE
                     WHEN LOWER(COALESCE(role_title, '')) = 'principal' THEN 1
                     WHEN LOWER(COALESCE(role_title, '')) LIKE '%vice principal%' THEN 2
                     WHEN user_type = 'Admin' THEN 3
                     ELSE 4
                 END, id ASC"
            );
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $uname = (string) ($r['username'] ?? '');
                $fname = trim((string) ($r['full_name'] ?? '')) !== '' ? trim((string) ($r['full_name'] ?? '')) : $uname;
                $rtitle = trim((string) ($r['role_title'] ?? '')) !== '' ? trim((string) ($r['role_title'] ?? '')) : (string) ($r['user_type'] ?? 'Admin');
                $admins[] = [
                    'id' => (int) $r['id'],
                    'username' => $uname,
                    'full_name' => $fname,
                    'role_title' => $rtitle,
                    'user_type' => (string) ($r['user_type'] ?? 'Admin'),
                ];
            }
        } catch (Throwable $e) {
        }
        return $admins;
    }

    private static function teacherCanAccessThread(PDO $pdo, int $teacherId, array $thread, string $template): bool
    {
        $channel = (string) ($thread['channel_type'] ?? '');
        if ($channel === 'staff_internal') {
            $tid = isset($thread['teacher_id']) && $thread['teacher_id'] !== null ? (int) $thread['teacher_id'] : null;
            return $tid === null || $tid === $teacherId;
        }
        if ($channel !== 'student_support') {
            return false;
        }

        if ($template === 'all_teachers') {
            return true;
        }

        $threadId = (int) $thread['id'];
        if ($template === 'class_teacher') {
            $classId = (int) ($thread['class_id'] ?? 0);
            if ($classId > 0) {
                $st = $pdo->prepare('SELECT employee_id FROM comm_class_teachers WHERE class_id = ? LIMIT 1');
                $st->execute([$classId]);
                if ((int) ($st->fetchColumn() ?: 0) === $teacherId) {
                    return true;
                }
            }
            // Thread-specific override dedicated by Admin also remains accessible
            $dSt = $pdo->prepare('SELECT 1 FROM comm_dedicated_teachers WHERE thread_id = ? AND employee_id = ? LIMIT 1');
            $dSt->execute([$threadId, $teacherId]);
            return (bool) $dSt->fetchColumn();
        }

        // Template 1: dedicated_only (default: no student message goes to any teacher unless dedicated by Admin)
        $dSt = $pdo->prepare(
            'SELECT 1 FROM comm_dedicated_teachers
             WHERE employee_id = ? AND (thread_id IS NULL OR thread_id = ?)
             LIMIT 1'
        );
        $dSt->execute([$teacherId, $threadId]);
        return (bool) $dSt->fetchColumn();
    }

    private static function assertCanAccessThread(PDO $pdo, array $auth, array $thread): string
    {
        $tpl = self::getRoutingTemplate($pdo);
        $portal = (string) $auth['portal'];
        if ($portal === 'admin') {
            return $tpl;
        }
        if ($portal === 'teacher') {
            if (!self::teacherCanAccessThread($pdo, (int) $auth['teacher']['id'], $thread, $tpl)) {
                api_err('এই কথোপকথনে আপনার অ্যাক্সেস নেই।', 403, 'THREAD_FORBIDDEN');
            }
            return $tpl;
        }
        if ((string) $thread['channel_type'] !== 'student_support') {
            api_err('এই কথোপকথনে আপনার অ্যাক্সেস নেই।', 403, 'THREAD_FORBIDDEN');
        }
        $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) $auth['student']['id']]));
        if (!in_array((int) ($thread['student_id'] ?? 0), $siblings, true)) {
            api_err('এই কথোপকথনে আপনার অ্যাক্সেস নেই।', 403, 'THREAD_FORBIDDEN');
        }
        return $tpl;
    }

    private static function formatThreadRow(PDO $pdo, array $r): array
    {
        $tid = (int) $r['id'];
        $dedicatedIds = [];
        try {
            $dSt = $pdo->prepare('SELECT employee_id FROM comm_dedicated_teachers WHERE thread_id = ? ORDER BY id ASC');
            $dSt->execute([$tid]);
            $dedicatedIds = array_map('intval', $dSt->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
        }

        $lastMsg = null;
        try {
            $mSt = $pdo->prepare(
                'SELECT sender_name, sender_role_title, sender_portal, message_type, body, created_at
                 FROM comm_messages WHERE thread_id = ? ORDER BY id DESC LIMIT 1'
            );
            $mSt->execute([$tid]);
            $lr = $mSt->fetch(PDO::FETCH_ASSOC);
            if ($lr) {
                $lastMsg = [
                    'sender_name' => (string) $lr['sender_name'],
                    'sender_role_title' => (string) $lr['sender_role_title'],
                    'sender_portal' => (string) $lr['sender_portal'],
                    'message_type' => (string) $lr['message_type'],
                    'body' => (string) $lr['body'],
                    'created_at' => (string) $lr['created_at'],
                ];
            }
        } catch (Throwable $e) {
        }

        $title = trim((string) ($r['subject'] ?? ''));
        $subtitle = '';
        if ((string) $r['channel_type'] === 'student_support') {
            $stuName = trim((string) ($r['student_name_en'] ?? '')) ?: trim((string) ($r['student_name_bn'] ?? ''));
            $stuCode = trim((string) ($r['student_code'] ?? ''));
            $clsName = trim((string) ($r['class_name'] ?? ''));
            if ($title === '') {
                $title = $stuName !== '' ? $stuName : 'Student Support';
            }
            $parts = [];
            if ($stuCode !== '') {
                $parts[] = 'ID: ' . $stuCode;
            }
            if ($clsName !== '') {
                $parts[] = $clsName;
            }
            $subtitle = implode(' · ', $parts);
        } else {
            $tName = trim((string) ($r['teacher_name'] ?? ''));
            $aName = trim((string) ($r['admin_full_name'] ?? '')) ?: trim((string) ($r['admin_username'] ?? ''));
            $aRole = trim((string) ($r['admin_role_title'] ?? '')) ?: trim((string) ($r['admin_user_type'] ?? ''));
            if ($title === '') {
                if (empty($r['teacher_id'])) {
                    $title = 'সকল শিক্ষকের মিটিং ও আপডেট';
                } elseif ($tName !== '' && $aName !== '') {
                    $title = $tName . ' ↔ ' . $aName;
                } elseif ($tName !== '') {
                    $title = $tName . ' ↔ Admin Office';
                } else {
                    $title = 'Internal Staff Chat';
                }
            }
            $subtitle = $aName !== ''
                ? ($aName . ($aRole !== '' ? ' (' . $aRole . ')' : ''))
                : 'Admin / Principal Office';
        }

        return [
            'id' => $tid,
            'channel_type' => (string) $r['channel_type'],
            'student_id' => $r['student_id'] !== null ? (int) $r['student_id'] : null,
            'class_id' => $r['class_id'] !== null ? (int) $r['class_id'] : null,
            'class_name' => (string) ($r['class_name'] ?? ''),
            'teacher_id' => $r['teacher_id'] !== null ? (int) $r['teacher_id'] : null,
            'teacher_name' => (string) ($r['teacher_name'] ?? ''),
            'admin_user_id' => $r['admin_user_id'] !== null ? (int) $r['admin_user_id'] : null,
            'title' => $title,
            'subtitle' => $subtitle,
            'subject' => (string) ($r['subject'] ?? ''),
            'dedicated_teacher_ids' => $dedicatedIds,
            'last_message' => $lastMsg,
            'last_message_at' => $r['last_message_at'] ? (string) $r['last_message_at'] : (string) $r['created_at'],
            'created_at' => (string) $r['created_at'],
        ];
    }

    private static function buildSettingsPayload(PDO $pdo): array
    {
        $template = self::getRoutingTemplate($pdo);
        $classTeachers = [];
        try {
            $st = $pdo->query(
                'SELECT ct.class_id, ct.employee_id, c.class_name, e.name AS teacher_name
                 FROM comm_class_teachers ct
                 LEFT JOIN academic_classes c ON c.id = ct.class_id
                 LEFT JOIN employees e ON e.id = ct.employee_id
                 ORDER BY ct.class_id ASC'
            );
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $classTeachers[] = [
                    'class_id' => (int) $r['class_id'],
                    'employee_id' => (int) $r['employee_id'],
                    'class_name' => (string) ($r['class_name'] ?? ''),
                    'teacher_name' => (string) ($r['teacher_name'] ?? ''),
                ];
            }
        } catch (Throwable $e) {
        }

        $globalDedicated = [];
        try {
            $st = $pdo->query('SELECT employee_id FROM comm_dedicated_teachers WHERE thread_id IS NULL ORDER BY id ASC');
            $globalDedicated = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        } catch (Throwable $e) {
        }

        return [
            'routing_template' => $template,
            'class_teachers' => $classTeachers,
            'global_dedicated_teacher_ids' => $globalDedicated,
            'teachers' => self::listActiveTeachers($pdo),
            'classes' => self::listActiveClasses($pdo),
            'admins' => self::listAdminDirectory($pdo),
        ];
    }

    public static function getSettings(PDO $pdo): never
    {
        api_require_auth($pdo, 'admin');
        api_ok(self::buildSettingsPayload($pdo));
    }

    public static function updateSettings(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $updatedBy = $actor['name'] . ' (' . $actor['role_title'] . ')';

        if (isset($body['routing_template'])) {
            $tpl = trim((string) $body['routing_template']);
            if (!in_array($tpl, self::VALID_TEMPLATES, true)) {
                api_err('সঠিক কমিউনিকেশন টেম্পলেট নির্বাচন করুন।', 422, 'INVALID_TEMPLATE');
            }
            $pdo->prepare(
                'INSERT INTO comm_settings (id, routing_template, updated_by)
                 VALUES (1, ?, ?)
                 ON DUPLICATE KEY UPDATE routing_template = VALUES(routing_template), updated_by = VALUES(updated_by)'
            )->execute([$tpl, $updatedBy]);
        }

        if (isset($body['class_teachers']) && is_array($body['class_teachers'])) {
            foreach ($body['class_teachers'] as $ct) {
                if (!is_array($ct)) {
                    continue;
                }
                $cid = (int) ($ct['class_id'] ?? 0);
                $eid = (int) ($ct['employee_id'] ?? 0);
                if ($cid <= 0) {
                    continue;
                }
                if ($eid <= 0) {
                    $pdo->prepare('DELETE FROM comm_class_teachers WHERE class_id = ?')->execute([$cid]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO comm_class_teachers (class_id, employee_id, updated_by)
                         VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE employee_id = VALUES(employee_id), updated_by = VALUES(updated_by)'
                    )->execute([$cid, $eid, $updatedBy]);
                }
            }
        }

        if (isset($body['global_dedicated_teacher_ids']) && is_array($body['global_dedicated_teacher_ids'])) {
            $pdo->exec('DELETE FROM comm_dedicated_teachers WHERE thread_id IS NULL');
            $seen = [];
            $ins = $pdo->prepare('INSERT INTO comm_dedicated_teachers (thread_id, employee_id, assigned_by) VALUES (NULL, ?, ?)');
            foreach ($body['global_dedicated_teacher_ids'] as $rawId) {
                $eid = (int) $rawId;
                if ($eid > 0 && !isset($seen[$eid])) {
                    $seen[$eid] = true;
                    $ins->execute([$eid, $updatedBy]);
                }
            }
        }

        api_ok(self::buildSettingsPayload($pdo), 'কমিউনিকেশন সেটিংস সংরক্ষণ করা হয়েছে');
    }

    public static function directory(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        api_ok([
            'routing_template' => self::getRoutingTemplate($pdo),
            'admins' => $auth['portal'] === 'student' ? [] : self::listAdminDirectory($pdo),
            'teachers' => $auth['portal'] === 'admin' ? self::listActiveTeachers($pdo) : [],
            'classes' => $auth['portal'] === 'admin' ? self::listActiveClasses($pdo) : [],
        ]);
    }

    public static function listThreads(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $portal = (string) $auth['portal'];
        $template = self::getRoutingTemplate($pdo);
        $channelFilter = trim((string) ($_GET['channel_type'] ?? ''));

        $sql = "SELECT t.*,
                       s.student_id AS student_code, s.name_en AS student_name_en, s.name_bn AS student_name_bn,
                       c.class_name,
                       e.name AS teacher_name,
                       su.username AS admin_username, su.full_name AS admin_full_name, su.role_title AS admin_role_title, su.user_type AS admin_user_type
                FROM comm_threads t
                LEFT JOIN students s ON s.id = t.student_id
                LEFT JOIN academic_classes c ON c.id = t.class_id
                LEFT JOIN employees e ON e.id = t.teacher_id
                LEFT JOIN system_users su ON su.id = t.admin_user_id";

        $where = [];
        $params = [];
        if (in_array($channelFilter, ['student_support', 'staff_internal'], true)) {
            $where[] = 't.channel_type = ?';
            $params[] = $channelFilter;
        }
        if ($portal === 'student') {
            $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) $auth['student']['id']]));
            $ph = implode(',', array_fill(0, count($siblings), '?'));
            $where[] = "t.channel_type = 'student_support' AND t.student_id IN ($ph)";
            $params = array_merge($params, $siblings);
        }

        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY COALESCE(t.last_message_at, t.created_at) DESC, t.id DESC LIMIT 200';

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        $threads = [];
        foreach ($rows as $r) {
            if ($portal === 'teacher' && !self::teacherCanAccessThread($pdo, (int) $auth['teacher']['id'], $r, $template)) {
                continue;
            }
            $threads[] = self::formatThreadRow($pdo, $r);
        }

        api_ok([
            'routing_template' => $template,
            'threads' => $threads,
        ]);
    }

    public static function createThread(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $portal = (string) $auth['portal'];
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();

        $channelType = trim((string) ($body['channel_type'] ?? ''));
        if ($channelType === '') {
            $channelType = $portal === 'student' ? 'student_support' : 'staff_internal';
        }
        if (!in_array($channelType, ['student_support', 'staff_internal'], true)) {
            api_err('অবৈধ চ্যানেল টাইপ।', 422, 'INVALID_CHANNEL');
        }

        $subject = mb_substr(trim((string) ($body['subject'] ?? '')), 0, 200);
        $initialMsg = trim((string) ($body['message'] ?? ''));

        if ($channelType === 'student_support') {
            $studentId = 0;
            $classId = null;
            if ($portal === 'student') {
                $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) $auth['student']['id']]));
                $reqSid = (int) ($body['student_id'] ?? $auth['student']['id']);
                $studentId = in_array($reqSid, $siblings, true) ? $reqSid : (int) $auth['student']['id'];
                $sQ = $pdo->prepare('SELECT id, class_id FROM students WHERE id = ? LIMIT 1');
                $sQ->execute([$studentId]);
                $sRow = $sQ->fetch(PDO::FETCH_ASSOC);
                $classId = $sRow && !empty($sRow['class_id']) ? (int) $sRow['class_id'] : null;
            } elseif ($portal === 'admin') {
                $studentId = (int) ($body['student_id'] ?? 0);
                if ($studentId <= 0) {
                    api_err('শিক্ষার্থী নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                }
                $sQ = $pdo->prepare("SELECT id, class_id FROM students WHERE id = ? AND status = 'Active' LIMIT 1");
                $sQ->execute([$studentId]);
                $sRow = $sQ->fetch(PDO::FETCH_ASSOC);
                if (!$sRow) {
                    api_err('সক্রিয় শিক্ষার্থী পাওয়া যায়নি।', 404, 'STUDENT_NOT_FOUND');
                }
                $classId = !empty($sRow['class_id']) ? (int) $sRow['class_id'] : null;
            } else {
                api_err('শিক্ষক সরাসরি নতুন স্টুডেন্ট থ্রেড শুরু করতে পারবেন না।', 403, 'FORBIDDEN');
            }

            // Reuse existing active support thread if one exists for this student (unless custom new subject requested)
            if ($subject === '') {
                $ex = $pdo->prepare("SELECT * FROM comm_threads WHERE channel_type = 'student_support' AND student_id = ? ORDER BY id DESC LIMIT 1");
                $ex->execute([$studentId]);
                $existing = $ex->fetch(PDO::FETCH_ASSOC);
                if ($existing) {
                    $threadId = (int) $existing['id'];
                    if ($initialMsg !== '') {
                        self::insertMessage($pdo, $threadId, $actor, 'text', $initialMsg, null);
                    }
                    api_ok(['thread' => self::loadFormattedThread($pdo, $threadId)], 'Thread ready');
                }
            }

            $ins = $pdo->prepare(
                "INSERT INTO comm_threads (channel_type, student_id, class_id, subject, last_message_at)
                 VALUES ('student_support', ?, ?, ?, NOW())"
            );
            $ins->execute([$studentId, $classId, $subject !== '' ? $subject : 'অভিভাবক ও শিক্ষার্থী সহায়তা']);
            $threadId = (int) $pdo->lastInsertId();
            if ($initialMsg !== '') {
                self::insertMessage($pdo, $threadId, $actor, 'text', $initialMsg, null);
            }
            api_ok(['thread' => self::loadFormattedThread($pdo, $threadId)], 'নতুন কথোপকথন শুরু হয়েছে', 201);
        }

        // staff_internal: Teacher <-> Admin / Principal / Vice Principal
        if ($portal === 'student') {
            api_err('শিক্ষার্থী/অভিভাবক ইন্টারনাল স্টাফ চ্যাটে যুক্ত হতে পারবেন না।', 403, 'FORBIDDEN');
        }

        $teacherId = null;
        $adminUserId = null;

        if ($portal === 'teacher') {
            $teacherId = (int) $auth['teacher']['id'];
            if (array_key_exists('admin_user_id', $body) && $body['admin_user_id'] !== null && $body['admin_user_id'] !== '') {
                $adminUserId = (int) $body['admin_user_id'];
            } else {
                $adminUserId = 0;
            }
            if ($subject === '') {
                $ex = $pdo->prepare(
                    "SELECT id FROM comm_threads
                     WHERE channel_type = 'staff_internal' AND teacher_id = ? AND COALESCE(admin_user_id, 0) = ?
                     ORDER BY id DESC LIMIT 1"
                );
                $ex->execute([$teacherId, (int) $adminUserId]);
                $exId = (int) ($ex->fetchColumn() ?: 0);
                if ($exId > 0) {
                    if ($initialMsg !== '') {
                        self::insertMessage($pdo, $exId, $actor, 'text', $initialMsg, null);
                    }
                    api_ok(['thread' => self::loadFormattedThread($pdo, $exId)], 'Thread ready');
                }
            }
        } else {
            // Admin creating thread with a specific teacher OR broadcast All Teachers (teacher_id = null)
            $rawTid = $body['teacher_id'] ?? null;
            if ($rawTid !== null && $rawTid !== '' && (int) $rawTid > 0) {
                $teacherId = (int) $rawTid;
                $tQ = $pdo->prepare("SELECT id FROM employees WHERE id = ? AND type = 'Teachers' AND status = 'Active' LIMIT 1");
                $tQ->execute([$teacherId]);
                if (!$tQ->fetchColumn()) {
                    api_err('সক্রিয় শিক্ষক পাওয়া যায়নি।', 404, 'TEACHER_NOT_FOUND');
                }
            } else {
                $teacherId = null;
            }
            $adminUserId = (int) ($auth['admin']['id'] ?? 0);
            if ($subject === '') {
                if ($teacherId !== null) {
                    $ex = $pdo->prepare(
                        "SELECT id FROM comm_threads
                         WHERE channel_type = 'staff_internal' AND teacher_id = ? AND COALESCE(admin_user_id, 0) = ?
                         ORDER BY id DESC LIMIT 1"
                    );
                    $ex->execute([$teacherId, $adminUserId]);
                } else {
                    $ex = $pdo->prepare(
                        "SELECT id FROM comm_threads
                         WHERE channel_type = 'staff_internal' AND teacher_id IS NULL
                         ORDER BY id DESC LIMIT 1"
                    );
                    $ex->execute();
                }
                $exId = (int) ($ex->fetchColumn() ?: 0);
                if ($exId > 0) {
                    if ($initialMsg !== '') {
                        self::insertMessage($pdo, $exId, $actor, 'text', $initialMsg, null);
                    }
                    api_ok(['thread' => self::loadFormattedThread($pdo, $exId)], 'Thread ready');
                }
            }
        }

        $ins = $pdo->prepare(
            "INSERT INTO comm_threads (channel_type, teacher_id, admin_user_id, subject, last_message_at)
             VALUES ('staff_internal', ?, ?, ?, NOW())"
        );
        $ins->execute([$teacherId, $adminUserId, $subject]);
        $threadId = (int) $pdo->lastInsertId();
        if ($initialMsg !== '') {
            self::insertMessage($pdo, $threadId, $actor, 'text', $initialMsg, null);
        }
        api_ok(['thread' => self::loadFormattedThread($pdo, $threadId)], 'কথোপকথন তৈরি হয়েছে', 201);
    }

    private static function loadFormattedThread(PDO $pdo, int $threadId): array
    {
        $st = $pdo->prepare(
            "SELECT t.*,
                    s.student_id AS student_code, s.name_en AS student_name_en, s.name_bn AS student_name_bn,
                    c.class_name,
                    e.name AS teacher_name,
                    su.username AS admin_username, su.full_name AS admin_full_name, su.role_title AS admin_role_title, su.user_type AS admin_user_type
             FROM comm_threads t
             LEFT JOIN students s ON s.id = t.student_id
             LEFT JOIN academic_classes c ON c.id = t.class_id
             LEFT JOIN employees e ON e.id = t.teacher_id
             LEFT JOIN system_users su ON su.id = t.admin_user_id
             WHERE t.id = ? LIMIT 1"
        );
        $st->execute([$threadId]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        return self::formatThreadRow($pdo, $r);
    }

    public static function listMessages(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $threadId = (int) ($_GET['thread_id'] ?? 0);
        if ($threadId <= 0) {
            api_err('thread_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }

        $st = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $st->execute([$threadId]);
        $thread = $st->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }

        self::assertCanAccessThread($pdo, $auth, $thread);

        $afterId = (int) ($_GET['after_id'] ?? 0);
        if ($afterId > 0) {
            $mSt = $pdo->prepare('SELECT * FROM comm_messages WHERE thread_id = ? AND id > ? ORDER BY id ASC LIMIT 200');
            $mSt->execute([$threadId, $afterId]);
        } else {
            $mSt = $pdo->prepare('SELECT * FROM comm_messages WHERE thread_id = ? ORDER BY id ASC LIMIT 300');
            $mSt->execute([$threadId]);
        }

        $messages = [];
        foreach ($mSt->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $messages[] = [
                'id' => (int) $m['id'],
                'thread_id' => (int) $m['thread_id'],
                'sender_portal' => (string) $m['sender_portal'],
                'sender_id' => (int) $m['sender_id'],
                'sender_name' => (string) $m['sender_name'],
                'sender_role_title' => (string) $m['sender_role_title'],
                'message_type' => (string) $m['message_type'],
                'body' => (string) $m['body'],
                'meeting_url' => api_str_or_null($m['meeting_url'] ?? null),
                'attachment_url' => api_abs_url($m['attachment_url'] ?? null),
                'attachment_name' => api_str_or_null($m['attachment_name'] ?? null),
                'attachment_mime' => api_str_or_null($m['attachment_mime'] ?? null),
                'created_at' => (string) $m['created_at'],
            ];
        }

        api_ok([
            'thread' => self::loadFormattedThread($pdo, $threadId),
            'messages' => $messages,
        ]);
    }

    private static function sanitizeMeetingUrl(?string $rawUrl, string $msgType, int $threadId): ?string
    {
        if ($msgType === 'text') {
            return null;
        }
        $clean = trim((string) ($rawUrl ?? ''));
        if ($clean !== '') {
            $parsed = parse_url($clean);
            $scheme = strtolower((string) ($parsed['scheme'] ?? ''));
            $host = strtolower((string) ($parsed['host'] ?? ''));
            if ($scheme !== 'https' || !in_array($host, ['meet.google.com', 'meet.jit.si'], true)) {
                api_err('শুধুমাত্র নিরাপদ Google Meet অথবা Jitsi Call লিংক অনুমোদিত।', 422, 'INVALID_MEETING_URL');
            }
            return mb_substr($clean, 0, 500);
        }
        if ($msgType === 'google_meet') {
            return 'https://meet.google.com/new';
        }
        $hostHash = substr(hash('sha256', erp_host()), 0, 8);
        $rand = bin2hex(random_bytes(3));
        return 'https://meet.jit.si/SchoolERP-' . $hostHash . '-T' . $threadId . '-' . $rand;
    }

    private static function handleAttachmentUpload(): ?array
    {
        $file = null;
        foreach (['attachment', 'file', 'media'] as $cand) {
            if (isset($_FILES[$cand]) && ($_FILES[$cand]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES[$cand];
                break;
            }
        }
        if ($file === null) {
            return null;
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            api_err('ফাইল আপলোডে সমস্যা হয়েছে।', 400, 'UPLOAD_FAILED');
        }
        if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
            api_err('ফাইলের সাইজ ৮ MB-এর বেশি হতে পারবে না।', 422, 'FILE_TOO_LARGE');
        }

        $allowed = [
            'image/jpeg' => ['ext' => 'jpg', 'type' => 'image'],
            'image/png' => ['ext' => 'png', 'type' => 'image'],
            'image/webp' => ['ext' => 'webp', 'type' => 'image'],
            'image/gif' => ['ext' => 'gif', 'type' => 'image'],
            'application/pdf' => ['ext' => 'pdf', 'type' => 'file'],
            'audio/mpeg' => ['ext' => 'mp3', 'type' => 'audio'],
            'audio/mp3' => ['ext' => 'mp3', 'type' => 'audio'],
            'audio/mp4' => ['ext' => 'm4a', 'type' => 'audio'],
            'audio/x-m4a' => ['ext' => 'm4a', 'type' => 'audio'],
            'audio/m4a' => ['ext' => 'm4a', 'type' => 'audio'],
            'audio/aac' => ['ext' => 'aac', 'type' => 'audio'],
            'audio/ogg' => ['ext' => 'ogg', 'type' => 'audio'],
            'audio/wav' => ['ext' => 'wav', 'type' => 'audio'],
            'audio/x-wav' => ['ext' => 'wav', 'type' => 'audio'],
            'audio/webm' => ['ext' => 'webm', 'type' => 'audio'],
            'video/webm' => ['ext' => 'webm', 'type' => 'audio'],
        ];
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $fi ? strtolower((string) finfo_file($fi, (string) $file['tmp_name'])) : '';
        if ($fi) {
            finfo_close($fi);
        }
        if (!isset($allowed[$mime])) {
            api_err('অনুমোদিত ফাইল নয়। শুধুমাত্র ছবি, PDF অথবা ভয়েস নোট অডিও (সর্বোচ্চ 8MB) আপলোড করা যাবে।', 422, 'INVALID_FILE_TYPE');
        }
        $meta = $allowed[$mime];
        $dir = tenant_upload_abs(__DIR__ . '/../../..', 'comm');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            api_err('আপলোড ফোল্ডার তৈরি করা যায়নি।', 500, 'UPLOAD_DIR_ERROR');
        }
        $fname = bin2hex(random_bytes(16)) . '.' . $meta['ext'];
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . $fname)) {
            api_err('ফাইল সংরক্ষণ করা যায়নি।', 500, 'UPLOAD_MOVE_ERROR');
        }
        $relPath = tenant_upload_rel('comm') . '/' . $fname;
        return [
            'url' => $relPath,
            'name' => mb_substr(basename((string) ($file['name'] ?? $fname)), 0, 255),
            'mime' => $mime,
            'msg_type' => $meta['type'],
        ];
    }

    private static function insertMessage(
        PDO $pdo,
        int $threadId,
        array $actor,
        string $msgType,
        string $bodyText,
        ?string $meetingUrl,
        ?array $attachment = null
    ): array {
        $ins = $pdo->prepare(
            'INSERT INTO comm_messages (thread_id, sender_portal, sender_id, sender_name, sender_role_title, message_type, body, meeting_url, attachment_url, attachment_name, attachment_mime)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $threadId,
            $actor['portal'],
            $actor['id'],
            mb_substr($actor['name'], 0, 150),
            mb_substr($actor['role_title'], 0, 100),
            $msgType,
            $bodyText,
            $meetingUrl,
            $attachment['url'] ?? null,
            $attachment['name'] ?? null,
            $attachment['mime'] ?? null,
        ]);
        $msgId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE comm_threads SET last_message_at = NOW() WHERE id = ?')->execute([$threadId]);

        $st = $pdo->prepare('SELECT * FROM comm_messages WHERE id = ? LIMIT 1');
        $st->execute([$msgId]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        return [
            'id' => (int) $m['id'],
            'thread_id' => (int) $m['thread_id'],
            'sender_portal' => (string) $m['sender_portal'],
            'sender_id' => (int) $m['sender_id'],
            'sender_name' => (string) $m['sender_name'],
            'sender_role_title' => (string) $m['sender_role_title'],
            'message_type' => (string) $m['message_type'],
            'body' => (string) $m['body'],
            'meeting_url' => api_str_or_null($m['meeting_url'] ?? null),
            'attachment_url' => api_abs_url($m['attachment_url'] ?? null),
            'attachment_name' => api_str_or_null($m['attachment_name'] ?? null),
            'attachment_mime' => api_str_or_null($m['attachment_mime'] ?? null),
            'created_at' => (string) $m['created_at'],
        ];
    }

    public static function sendMessage(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();

        $threadId = (int) ($_POST['thread_id'] ?? $body['thread_id'] ?? 0);
        if ($threadId <= 0) {
            api_err('thread_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }

        $st = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $st->execute([$threadId]);
        $thread = $st->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }

        self::assertCanAccessThread($pdo, $auth, $thread);

        $attachment = self::handleAttachmentUpload();
        $msgType = trim((string) ($_POST['message_type'] ?? $body['message_type'] ?? ($attachment['msg_type'] ?? 'text')));
        if ($attachment !== null && $msgType === 'text') {
            $msgType = $attachment['msg_type'];
        }
        if (!in_array($msgType, self::VALID_MSG_TYPES, true)) {
            api_err('অবৈধ মেসেজ টাইপ।', 422, 'INVALID_MESSAGE_TYPE');
        }

        $meetingUrl = self::sanitizeMeetingUrl($_POST['meeting_url'] ?? $body['meeting_url'] ?? null, $msgType, $threadId);
        $text = trim((string) ($_POST['body'] ?? $_POST['message'] ?? $body['body'] ?? $body['message'] ?? ''));
        if ($text === '') {
            if ($msgType === 'google_meet') {
                $text = 'Google Meet মিটিং লিংক শেয়ার করা হয়েছে';
            } elseif ($msgType === 'call_invite') {
                $text = 'অডিও / ভিডিও কল শুরু করা হয়েছে';
            } elseif ($attachment !== null) {
                $text = $msgType === 'image' ? 'ছবি পাঠানো হয়েছে' : ($msgType === 'audio' ? 'ভয়েস নোট পাঠানো হয়েছে' : 'ফাইল সংযুক্ত করা হয়েছে');
            } else {
                api_err('মেসেজ লিখুন অথবা ফাইল সংযুক্ত করুন।', 422, 'VALIDATION_ERROR');
            }
        }

        $msg = self::insertMessage($pdo, $threadId, $actor, $msgType, $text, $meetingUrl, $attachment);

        try {
            require_once __DIR__ . '/../../../config/fcm_helper.php';
            $notifTitle = $actor['name'] . ($thread['subject'] ? ' — ' . $thread['subject'] : '');
            $notifBody = $msgType === 'google_meet'
                ? 'Google Meet মিটিং লিংক শেয়ার করা হয়েছে'
                : ($msgType === 'call_invite' ? 'অডিও / ভিডিও কল শুরু করা হয়েছে' : mb_substr($text, 0, 120));
            $notifData = ['route' => 'comm', 'thread_id' => (string) $threadId];

            if ((string) $thread['channel_type'] === 'student_support') {
                if ($actor['portal'] !== 'student' && !empty($thread['student_id'])) {
                    erp_fcm_notify_users($pdo, 'student', [(int) $thread['student_id']], $notifTitle, $notifBody, $notifData);
                } elseif ($actor['portal'] === 'student') {
                    $tpl = self::getRoutingTemplate($pdo);
                    $targetTeachers = [];
                    if ($tpl === 'all_teachers') {
                        $targetTeachers = array_map('intval', $pdo->query("SELECT id FROM employees WHERE type = 'Teachers' AND status = 'Active' LIMIT 100")->fetchAll(PDO::FETCH_COLUMN));
                    } elseif ($tpl === 'class_teacher' && !empty($thread['class_id'])) {
                        $ctSt = $pdo->prepare('SELECT employee_id FROM comm_class_teachers WHERE class_id = ?');
                        $ctSt->execute([(int) $thread['class_id']]);
                        $targetTeachers = array_map('intval', $ctSt->fetchAll(PDO::FETCH_COLUMN));
                    } else {
                        $dtSt = $pdo->prepare('SELECT employee_id FROM comm_dedicated_teachers WHERE thread_id = ?');
                        $dtSt->execute([$threadId]);
                        $targetTeachers = array_map('intval', $dtSt->fetchAll(PDO::FETCH_COLUMN));
                    }
                    if ($targetTeachers) {
                        erp_fcm_notify_users($pdo, 'teacher', $targetTeachers, $notifTitle, $notifBody, $notifData);
                    }
                    $adminIds = array_map('intval', $pdo->query("SELECT DISTINCT user_id FROM api_device_tokens WHERE portal = 'admin'")->fetchAll(PDO::FETCH_COLUMN));
                    if ($adminIds) {
                        erp_fcm_notify_users($pdo, 'admin', $adminIds, $notifTitle, $notifBody, $notifData);
                    }
                }
            } elseif ((string) $thread['channel_type'] === 'staff_internal') {
                if ($actor['portal'] !== 'teacher' && !empty($thread['teacher_id'])) {
                    erp_fcm_notify_users($pdo, 'teacher', [(int) $thread['teacher_id']], $notifTitle, $notifBody, $notifData);
                } elseif ($actor['portal'] === 'teacher') {
                    $targetAdmin = (int) ($thread['admin_user_id'] ?? 0);
                    erp_fcm_notify_users($pdo, 'admin', [$targetAdmin], $notifTitle, $notifBody, $notifData);
                }
            }
        } catch (Throwable $e) {
        }

        api_ok(['message' => $msg], 'মেসেজ পাঠানো হয়েছে', 201);
    }

    public static function assignTeacher(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, 'admin');
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();

        $threadId = (int) ($body['thread_id'] ?? 0);
        if ($threadId <= 0) {
            api_err('thread_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $st = $pdo->prepare('SELECT id FROM comm_threads WHERE id = ? LIMIT 1');
        $st->execute([$threadId]);
        if (!$st->fetchColumn()) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }

        $teacherIds = $body['teacher_ids'] ?? null;
        if (!is_array($teacherIds)) {
            $single = (int) ($body['teacher_id'] ?? 0);
            $teacherIds = $single > 0 ? [$single] : [];
        }

        $pdo->prepare('DELETE FROM comm_dedicated_teachers WHERE thread_id = ?')->execute([$threadId]);
        $assignedBy = $actor['name'] . ' (' . $actor['role_title'] . ')';
        $ins = $pdo->prepare('INSERT INTO comm_dedicated_teachers (thread_id, employee_id, assigned_by) VALUES (?, ?, ?)');
        $seen = [];
        foreach ($teacherIds as $rawId) {
            $eid = (int) $rawId;
            if ($eid > 0 && !isset($seen[$eid])) {
                $seen[$eid] = true;
                $ins->execute([$threadId, $eid, $assignedBy]);
            }
        }

        api_ok([
            'thread' => self::loadFormattedThread($pdo, $threadId),
        ], 'থ্রেডের ডেডিকেটেড শিক্ষক আপডেট হয়েছে');
    }
}
