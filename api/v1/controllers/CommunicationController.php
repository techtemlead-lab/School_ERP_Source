<?php
declare(strict_types=1);

class CommunicationController
{
    private const VALID_TEMPLATES = ['dedicated_only', 'class_teacher', 'all_teachers'];
    private const VALID_MSG_TYPES = [
        'text',
        'image',
        'video',
        'audio',
        'file',
        'call_invite',
        'audio_call',
        'video_call',
        'group_call',
        'google_meet',
        'poll',
        'erp_card',
    ];
    private const VALID_BROADCAST_AUDIENCES = ['all', 'teachers', 'students', 'class'];
    private const VALID_ERP_CARD_KINDS = ['exam', 'homework', 'fee', 'meeting'];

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
                "SELECT e.id, e.employee_id, e.name, e.branch_id, e.photo_path, COALESCE(d.title, 'Teacher') AS designation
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
                    'photo_url' => api_photo_url($r['photo_path'] ?? null),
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
            'photo_url' => null,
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
                    'photo_url' => null,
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

    private static function isSuperAdminAuth(array $auth): bool
    {
        return (string) ($auth['portal'] ?? '') === 'admin'
            && (!empty($auth['admin']['is_super_admin']) || (int) ($auth['admin']['id'] ?? 0) === 0);
    }

    private static function assertCanAccessThread(PDO $pdo, array $auth, array $thread): string
    {
        $tpl = self::getRoutingTemplate($pdo);
        $portal = (string) $auth['portal'];
        if ($portal === 'admin') {
            if (!self::isSuperAdminAuth($auth) && (string) ($thread['channel_type'] ?? '') === 'staff_internal') {
                $targetAdminId = $thread['admin_user_id'];
                if ($targetAdminId !== null && (int) $targetAdminId !== (int) ($auth['admin']['id'] ?? 0)) {
                    api_err('এই কথোপকথনে আপনার অ্যাক্সেস নেই।', 403, 'THREAD_FORBIDDEN');
                }
            }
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

    private static function siblingClassIds(PDO $pdo, array $auth): array
    {
        $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) ($auth['student']['id'] ?? 0)]));
        $siblings = array_values(array_filter($siblings, static fn (int $id): bool => $id > 0));
        if (!$siblings) {
            return [];
        }
        $ids = [];
        try {
            $ph = implode(',', array_fill(0, count($siblings), '?'));
            $st = $pdo->prepare("SELECT DISTINCT class_id FROM students WHERE id IN ($ph) AND class_id IS NOT NULL");
            $st->execute($siblings);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $cid) {
                $cidInt = (int) $cid;
                if ($cidInt > 0) {
                    $ids[] = $cidInt;
                }
            }
        } catch (Throwable $e) {
        }
        return $ids;
    }

    private static function canAccessBroadcast(PDO $pdo, array $auth, array $thread): bool
    {
        $portal = (string) $auth['portal'];
        if ($portal === 'admin') {
            return true;
        }
        $aud = strtolower(trim((string) ($thread['broadcast_audience'] ?? 'all')));
        if ($aud === '') {
            $aud = 'all';
        }
        if ($portal === 'teacher') {
            return in_array($aud, ['all', 'teachers'], true);
        }
        // student
        if (in_array($aud, ['all', 'students'], true)) {
            return true;
        }
        if ($aud === 'class') {
            $tcid = (int) ($thread['class_id'] ?? 0);
            if ($tcid <= 0) {
                return false;
            }
            return in_array($tcid, self::siblingClassIds($pdo, $auth), true);
        }
        return false;
    }

    private static function assertCanReadThread(PDO $pdo, array $auth, array $actor, array $thread): string
    {
        $channel = (string) ($thread['channel_type'] ?? '');
        if ($channel === 'group_room') {
            $isSuper = self::isSuperAdminAuth($auth);
            if (!$isSuper && !self::isGroupMember($pdo, (int) $thread['id'], $actor['portal'], $actor['id'])) {
                api_err('এই গ্রুপে আপনার অ্যাক্সেস নেই।', 403, 'THREAD_FORBIDDEN');
            }
            return self::getRoutingTemplate($pdo);
        }
        if ($channel === 'broadcast') {
            if (!self::canAccessBroadcast($pdo, $auth, $thread)) {
                api_err('এই ঘোষণা চ্যানেলে আপনার অ্যাক্সেস নেই।', 403, 'THREAD_FORBIDDEN');
            }
            return self::getRoutingTemplate($pdo);
        }
        return self::assertCanAccessThread($pdo, $auth, $thread);
    }

    private static function isGroupMember(PDO $pdo, int $threadId, string $portal, int $actorId): bool
    {
        try {
            $st = $pdo->prepare('SELECT 1 FROM comm_group_members WHERE thread_id = ? AND member_portal = ? AND member_id = ? LIMIT 1');
            $st->execute([$threadId, $portal, $actorId]);
            return (bool) $st->fetchColumn();
        } catch (Throwable $e) {
            return false;
        }
    }

    private static function formatThreadRow(PDO $pdo, array $r, ?array $actor = null): array
    {
        $tid = (int) $r['id'];
        $channelType = (string) $r['channel_type'];
        $dedicatedIds = [];
        $dedicatedTeachers = [];
        try {
            $dSt = $pdo->prepare(
                "SELECT dt.employee_id, e.name, e.photo_path, COALESCE(d.title, 'Teacher') AS designation
                 FROM comm_dedicated_teachers dt
                 LEFT JOIN employees e ON e.id = dt.employee_id
                 LEFT JOIN designations d ON d.id = e.designation_id
                 WHERE dt.thread_id = ?
                 ORDER BY dt.id ASC"
            );
            $dSt->execute([$tid]);
            foreach ($dSt->fetchAll(PDO::FETCH_ASSOC) as $dr) {
                $eid = (int) ($dr['employee_id'] ?? 0);
                if ($eid > 0) {
                    $dedicatedIds[] = $eid;
                    $dedicatedTeachers[] = [
                        'id' => $eid,
                        'name' => (string) ($dr['name'] ?? ''),
                        'designation' => (string) ($dr['designation'] ?? 'Teacher'),
                        'photo_url' => api_photo_url($dr['photo_path'] ?? null),
                    ];
                }
            }
        } catch (Throwable $e) {
        }

        $memberCount = 0;
        if ($channelType === 'group_room') {
            try {
                $cSt = $pdo->prepare('SELECT COUNT(*) FROM comm_group_members WHERE thread_id = ?');
                $cSt->execute([$tid]);
                $memberCount = (int) $cSt->fetchColumn();
            } catch (Throwable $e) {
            }
        }

        $unreadCount = 0;
        if ($actor !== null) {
            try {
                $rdSt = $pdo->prepare('SELECT last_read_message_id FROM comm_thread_reads WHERE thread_id = ? AND actor_portal = ? AND actor_id = ? LIMIT 1');
                $rdSt->execute([$tid, $actor['portal'], $actor['id']]);
                $lastRead = (int) ($rdSt->fetchColumn() ?: 0);
                $uSt = $pdo->prepare('SELECT COUNT(*) FROM comm_messages WHERE thread_id = ? AND id > ? AND NOT (sender_portal = ? AND sender_id = ?) AND (expires_at IS NULL OR expires_at > NOW() OR is_pinned = 1)');
                $uSt->execute([$tid, $lastRead, $actor['portal'], $actor['id']]);
                $unreadCount = (int) $uSt->fetchColumn();
            } catch (Throwable $e) {
            }
        }

        $lastMsg = null;
        try {
            $mSt = $pdo->prepare(
                'SELECT sender_name, sender_role_title, sender_portal, message_type, body, is_deleted, created_at
                 FROM comm_messages WHERE thread_id = ? AND (expires_at IS NULL OR expires_at > NOW() OR is_pinned = 1) ORDER BY id DESC LIMIT 1'
            );
            $mSt->execute([$tid]);
            $lr = $mSt->fetch(PDO::FETCH_ASSOC);
            if ($lr) {
                $lastMsg = [
                    'sender_name' => (string) $lr['sender_name'],
                    'sender_role_title' => (string) $lr['sender_role_title'],
                    'sender_portal' => (string) $lr['sender_portal'],
                    'message_type' => (string) $lr['message_type'],
                    'body' => !empty($lr['is_deleted']) ? 'এই মেসেজটি মুছে ফেলা হয়েছে' : (string) $lr['body'],
                    'created_at' => (string) $lr['created_at'],
                ];
            }
        } catch (Throwable $e) {
        }

        $title = trim((string) ($r['subject'] ?? ''));
        $subtitle = '';
        if ($channelType === 'student_support') {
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
        } elseif ($channelType === 'group_room') {
            if ($title === '') {
                $title = 'গ্রুপ মিটিং রুম';
            }
            $subtitle = 'গ্রুপ চ্যাট ও গ্রুপ কল';
        } elseif ($channelType === 'broadcast') {
            if ($title === '') {
                $title = 'অফিশিয়াল ঘোষণা চ্যানেল';
            }
            $aud = strtolower(trim((string) ($r['broadcast_audience'] ?? 'all')));
            if ($aud === 'teachers') {
                $subtitle = 'শিক্ষকদের জন্য ঘোষণা';
            } elseif ($aud === 'students') {
                $subtitle = 'শিক্ষার্থী ও অভিভাবকদের জন্য ঘোষণা';
            } elseif ($aud === 'class') {
                $clsName = trim((string) ($r['class_name'] ?? ''));
                $subtitle = $clsName !== '' ? ($clsName . ' ঘোষণা') : 'নির্দিষ্ট শ্রেণির ঘোষণা';
            } else {
                $subtitle = 'সকলের জন্য ঘোষণা';
            }
        } else {
            $tName = trim((string) ($r['teacher_name'] ?? ''));
            $isSuperTarget = $r['admin_user_id'] !== null && (int) $r['admin_user_id'] === 0;
            $aName = $isSuperTarget
                ? 'Super Admin Office'
                : (trim((string) ($r['admin_full_name'] ?? '')) ?: trim((string) ($r['admin_username'] ?? '')));
            $aRole = $isSuperTarget
                ? 'Super Admin'
                : (trim((string) ($r['admin_role_title'] ?? '')) ?: trim((string) ($r['admin_user_type'] ?? '')));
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

        $stuPhotoUrl = api_photo_url($r['student_photo_path'] ?? null);
        $teaPhotoUrl = api_photo_url($r['teacher_photo_path'] ?? null);
        $avatarUrl = null;
        if ($channelType === 'student_support') {
            $avatarUrl = $stuPhotoUrl;
        } elseif ($channelType === 'staff_internal') {
            $avatarUrl = ($actor !== null && ($actor['portal'] ?? '') === 'teacher') ? null : $teaPhotoUrl;
        }

        return [
            'id' => $tid,
            'channel_type' => $channelType,
            'student_id' => $r['student_id'] !== null ? (int) $r['student_id'] : null,
            'class_id' => $r['class_id'] !== null ? (int) $r['class_id'] : null,
            'class_name' => (string) ($r['class_name'] ?? ''),
            'teacher_id' => $r['teacher_id'] !== null ? (int) $r['teacher_id'] : null,
            'teacher_name' => (string) ($r['teacher_name'] ?? ''),
            'admin_user_id' => $r['admin_user_id'] !== null ? (int) $r['admin_user_id'] : null,
            'title' => $title,
            'subtitle' => $subtitle,
            'subject' => (string) ($r['subject'] ?? ''),
            'broadcast_audience' => api_str_or_null($r['broadcast_audience'] ?? null),
            'auto_expire_hours' => (int) ($r['auto_expire_hours'] ?? 0),
            'unread_count' => $unreadCount,
            'member_count' => $memberCount > 0 ? $memberCount : null,
            'dedicated_teacher_ids' => $dedicatedIds,
            'dedicated_teachers' => $dedicatedTeachers,
            'student_photo_url' => $stuPhotoUrl,
            'teacher_photo_url' => $teaPhotoUrl,
            'avatar_url' => $avatarUrl,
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
        $actor = self::actorIdentity($pdo, $auth);
        $portal = (string) $auth['portal'];
        $template = self::getRoutingTemplate($pdo);
        $channelFilter = trim((string) ($_GET['channel_type'] ?? ''));

        $sql = "SELECT t.*,
                       s.student_id AS student_code, s.name_en AS student_name_en, s.name_bn AS student_name_bn, s.photo_path AS student_photo_path,
                       c.class_name,
                       e.name AS teacher_name, e.photo_path AS teacher_photo_path,
                       su.username AS admin_username, su.full_name AS admin_full_name, su.role_title AS admin_role_title, su.user_type AS admin_user_type
                FROM comm_threads t
                LEFT JOIN students s ON s.id = t.student_id
                LEFT JOIN academic_classes c ON c.id = t.class_id
                LEFT JOIN employees e ON e.id = t.teacher_id
                LEFT JOIN system_users su ON su.id = t.admin_user_id";

        $where = [];
        $params = [];
        if (in_array($channelFilter, ['student_support', 'staff_internal', 'group_room', 'broadcast'], true)) {
            $where[] = 't.channel_type = ?';
            $params[] = $channelFilter;
        }
        if ($portal === 'student') {
            $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) $auth['student']['id']]));
            $ph = implode(',', array_fill(0, count($siblings), '?'));
            $where[] = "((t.channel_type = 'student_support' AND t.student_id IN ($ph)) OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'student' AND gm.member_id IN ($ph))) OR t.channel_type = 'broadcast')";
            $params = array_merge($params, $siblings, $siblings);
        } elseif ($portal === 'admin' && !self::isSuperAdminAuth($auth)) {
            $aid = (int) ($auth['admin']['id'] ?? 0);
            $where[] = "(t.channel_type IN ('student_support', 'broadcast')
                         OR (t.channel_type = 'staff_internal' AND (t.admin_user_id IS NULL OR t.admin_user_id = ?))
                         OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'admin' AND gm.member_id = ?)))";
            $params[] = $aid;
            $params[] = $aid;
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
            if ((string) $r['channel_type'] === 'broadcast') {
                if (!self::canAccessBroadcast($pdo, $auth, $r)) {
                    continue;
                }
            } elseif ($portal === 'teacher') {
                if ((string) $r['channel_type'] === 'group_room') {
                    if (!self::isGroupMember($pdo, (int) $r['id'], 'teacher', (int) $auth['teacher']['id'])) {
                        continue;
                    }
                } elseif (!self::teacherCanAccessThread($pdo, (int) $auth['teacher']['id'], $r, $template)) {
                    continue;
                }
            }
            $threads[] = self::formatThreadRow($pdo, $r, $actor);
        }

        api_ok([
            'routing_template' => $template,
            'threads' => $threads,
        ]);
    }

    public static function unreadCount(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $portal = (string) $auth['portal'];
        $template = self::getRoutingTemplate($pdo);

        $where = [];
        $params = [];
        if ($portal === 'student') {
            $siblings = array_map('intval', (array) ($auth['siblings'] ?? [(int) $auth['student']['id']]));
            $ph = implode(',', array_fill(0, count($siblings), '?'));
            $where[] = "((t.channel_type = 'student_support' AND t.student_id IN ($ph)) OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'student' AND gm.member_id IN ($ph))) OR t.channel_type = 'broadcast')";
            $params = array_merge($params, $siblings, $siblings);
        } elseif ($portal === 'admin' && !self::isSuperAdminAuth($auth)) {
            $aid = (int) ($auth['admin']['id'] ?? 0);
            $where[] = "(t.channel_type IN ('student_support', 'broadcast')
                         OR (t.channel_type = 'staff_internal' AND (t.admin_user_id IS NULL OR t.admin_user_id = ?))
                         OR (t.channel_type = 'group_room' AND EXISTS (SELECT 1 FROM comm_group_members gm WHERE gm.thread_id = t.id AND gm.member_portal = 'admin' AND gm.member_id = ?)))";
            $params[] = $aid;
            $params[] = $aid;
        }

        $sql = 'SELECT t.id, t.channel_type, t.student_id, t.class_id, t.teacher_id, t.admin_user_id, t.broadcast_audience FROM comm_threads t';
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $st = $pdo->prepare($sql . ' ORDER BY COALESCE(t.last_message_at, t.created_at) DESC LIMIT 250');
        $st->execute($params);
        $accessibleIds = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ((string) $r['channel_type'] === 'broadcast') {
                if (!self::canAccessBroadcast($pdo, $auth, $r)) {
                    continue;
                }
            } elseif ($portal === 'teacher') {
                if ((string) $r['channel_type'] === 'group_room') {
                    if (!self::isGroupMember($pdo, (int) $r['id'], 'teacher', (int) $auth['teacher']['id'])) {
                        continue;
                    }
                } elseif (!self::teacherCanAccessThread($pdo, (int) $auth['teacher']['id'], $r, $template)) {
                    continue;
                }
            }
            $accessibleIds[] = (int) $r['id'];
        }

        $unreadMessages = 0;
        $unreadThreads = 0;
        if ($accessibleIds) {
            $ph = implode(',', array_fill(0, count($accessibleIds), '?'));
            $uSt = $pdo->prepare(
                "SELECT m.thread_id, COUNT(*) AS cnt
                 FROM comm_messages m
                 LEFT JOIN comm_thread_reads ctr
                   ON ctr.thread_id = m.thread_id AND ctr.actor_portal = ? AND ctr.actor_id = ?
                 WHERE m.thread_id IN ($ph)
                   AND m.id > COALESCE(ctr.last_read_message_id, 0)
                   AND NOT (m.sender_portal = ? AND m.sender_id = ?)
                   AND (m.expires_at IS NULL OR m.expires_at > NOW() OR m.is_pinned = 1)
                 GROUP BY m.thread_id"
            );
            $uSt->execute(array_merge([$actor['portal'], $actor['id']], $accessibleIds, [$actor['portal'], $actor['id']]));
            foreach ($uSt->fetchAll(PDO::FETCH_ASSOC) as $ur) {
                $cnt = (int) ($ur['cnt'] ?? 0);
                if ($cnt > 0) {
                    $unreadMessages += $cnt;
                    $unreadThreads++;
                }
            }
        }

        api_ok([
            'unread_messages' => $unreadMessages,
            'unread_threads' => $unreadThreads,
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
        if (!in_array($channelType, ['student_support', 'staff_internal', 'broadcast'], true)) {
            api_err('অবৈধ চ্যানেল টাইপ।', 422, 'INVALID_CHANNEL');
        }

        $subject = mb_substr(trim((string) ($body['subject'] ?? '')), 0, 200);
        $initialMsg = trim((string) ($body['message'] ?? ''));

        if ($channelType === 'broadcast') {
            if ($portal !== 'admin') {
                api_err('শুধুমাত্র অ্যাডমিন/প্রিন্সিপাল ঘোষণা চ্যানেল তৈরি করতে পারবেন।', 403, 'FORBIDDEN');
            }
            $audience = strtolower(trim((string) ($body['broadcast_audience'] ?? 'all')));
            if (!in_array($audience, self::VALID_BROADCAST_AUDIENCES, true)) {
                api_err('সঠিক দর্শক শ্রেণি নির্বাচন করুন।', 422, 'INVALID_AUDIENCE');
            }
            $classId = null;
            if ($audience === 'class') {
                $classId = (int) ($body['class_id'] ?? 0);
                if ($classId <= 0) {
                    api_err('ঘোষণার জন্য একটি শ্রেণি নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
                }
            }
            $adminUserId = (int) ($auth['admin']['id'] ?? 0);
            $ins = $pdo->prepare(
                "INSERT INTO comm_threads (channel_type, class_id, admin_user_id, broadcast_audience, subject, last_message_at)
                 VALUES ('broadcast', ?, ?, ?, ?, NOW())"
            );
            $ins->execute([$classId, $adminUserId, $audience, $subject !== '' ? $subject : 'অফিশিয়াল ঘোষণা']);
            $threadId = (int) $pdo->lastInsertId();
            if ($initialMsg !== '') {
                self::insertMessage($pdo, $threadId, $actor, 'text', $initialMsg, null);
            }
            api_ok(['thread' => self::loadFormattedThread($pdo, $threadId)], 'ঘোষণা চ্যানেল তৈরি হয়েছে', 201);
        }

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
        api_ok(['thread' => self::loadFormattedThread($pdo, $threadId, $actor)], 'কথোপকথন তৈরি হয়েছে', 201);
    }

    private static function loadFormattedThread(PDO $pdo, int $threadId, ?array $actor = null): array
    {
        $st = $pdo->prepare(
            "SELECT t.*,
                    s.student_id AS student_code, s.name_en AS student_name_en, s.name_bn AS student_name_bn, s.photo_path AS student_photo_path,
                    c.class_name,
                    e.name AS teacher_name, e.photo_path AS teacher_photo_path,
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
        return self::formatThreadRow($pdo, $r, $actor);
    }

    public static function listMessages(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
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

        self::assertCanReadThread($pdo, $auth, $actor, $thread);

        $afterId = (int) ($_GET['after_id'] ?? 0);
        if ($afterId > 0) {
            $mSt = $pdo->prepare('SELECT * FROM comm_messages WHERE thread_id = ? AND id > ? AND (expires_at IS NULL OR expires_at > NOW() OR is_pinned = 1) ORDER BY id ASC LIMIT 200');
            $mSt->execute([$threadId, $afterId]);
        } else {
            $mSt = $pdo->prepare('SELECT * FROM comm_messages WHERE thread_id = ? AND (expires_at IS NULL OR expires_at > NOW() OR is_pinned = 1) ORDER BY id ASC LIMIT 300');
            $mSt->execute([$threadId]);
        }
        $rawMsgs = $mSt->fetchAll(PDO::FETCH_ASSOC);

        $msgById = [];
        $msgIds = [];
        foreach ($rawMsgs as $rm) {
            $mid = (int) $rm['id'];
            $msgById[$mid] = $rm;
            $msgIds[] = $mid;
        }

        $reactionsMap = [];
        $starsMap = [];
        $pollsMap = [];
        if ($msgIds) {
            $ph = implode(',', array_fill(0, count($msgIds), '?'));
            try {
                $rxSt = $pdo->prepare("SELECT message_id, emoji, actor_portal, actor_id FROM comm_message_reactions WHERE message_id IN ($ph)");
                $rxSt->execute($msgIds);
                foreach ($rxSt->fetchAll(PDO::FETCH_ASSOC) as $rx) {
                    $mid = (int) $rx['message_id'];
                    $em = (string) $rx['emoji'];
                    if (!isset($reactionsMap[$mid][$em])) {
                        $reactionsMap[$mid][$em] = ['emoji' => $em, 'count' => 0, 'reacted_by_me' => false];
                    }
                    $reactionsMap[$mid][$em]['count']++;
                    if ((string) $rx['actor_portal'] === $actor['portal'] && (int) $rx['actor_id'] === $actor['id']) {
                        $reactionsMap[$mid][$em]['reacted_by_me'] = true;
                    }
                }
            } catch (Throwable $e) {
            }

            try {
                $stSt = $pdo->prepare("SELECT message_id FROM comm_message_stars WHERE actor_portal = ? AND actor_id = ? AND message_id IN ($ph)");
                $stSt->execute(array_merge([$actor['portal'], $actor['id']], $msgIds));
                foreach ($stSt->fetchAll(PDO::FETCH_COLUMN) as $smid) {
                    $starsMap[(int) $smid] = true;
                }
            } catch (Throwable $e) {
            }

            try {
                $pSt = $pdo->prepare("SELECT * FROM comm_polls WHERE message_id IN ($ph)");
                $pSt->execute($msgIds);
                $pollRows = $pSt->fetchAll(PDO::FETCH_ASSOC);
                if ($pollRows) {
                    $pollIds = array_map(static fn (array $pr): int => (int) $pr['id'], $pollRows);
                    $votesByPoll = [];
                    $pph = implode(',', array_fill(0, count($pollIds), '?'));
                    $vSt = $pdo->prepare("SELECT poll_id, option_index, actor_portal, actor_id FROM comm_poll_votes WHERE poll_id IN ($pph)");
                    $vSt->execute($pollIds);
                    foreach ($vSt->fetchAll(PDO::FETCH_ASSOC) as $vr) {
                        $votesByPoll[(int) $vr['poll_id']][] = $vr;
                    }
                    foreach ($pollRows as $pr) {
                        $pid = (int) $pr['id'];
                        $pollsMap[(int) $pr['message_id']] = self::formatPollRow($pr, $votesByPoll[$pid] ?? [], $actor);
                    }
                }
            } catch (Throwable $e) {
            }
        }

        $maxOtherRead = 0;
        try {
            $oSt = $pdo->prepare('SELECT MAX(last_read_message_id) FROM comm_thread_reads WHERE thread_id = ? AND NOT (actor_portal = ? AND actor_id = ?)');
            $oSt->execute([$threadId, $actor['portal'], $actor['id']]);
            $maxOtherRead = (int) ($oSt->fetchColumn() ?: 0);
        } catch (Throwable $e) {
        }

        $pinnedMessages = [];
        try {
            $pinSt = $pdo->prepare('SELECT id, sender_name, body, message_type FROM comm_messages WHERE thread_id = ? AND is_pinned = 1 AND is_deleted = 0 AND (expires_at IS NULL OR expires_at > NOW() OR is_pinned = 1) ORDER BY id DESC LIMIT 5');
            $pinSt->execute([$threadId]);
            foreach ($pinSt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                $pinnedMessages[] = [
                    'id' => (int) $pr['id'],
                    'sender_name' => (string) $pr['sender_name'],
                    'message_type' => (string) $pr['message_type'],
                    'body' => mb_substr((string) $pr['body'], 0, 140),
                ];
            }
        } catch (Throwable $e) {
        }

        $typingUsers = [];
        try {
            $tySt = $pdo->prepare(
                'SELECT actor_name FROM comm_typing_status
                 WHERE thread_id = ?
                   AND updated_at >= (NOW() - INTERVAL 6 SECOND)
                   AND NOT (actor_portal = ? AND actor_id = ?)
                 ORDER BY updated_at DESC LIMIT 5'
            );
            $tySt->execute([$threadId, $actor['portal'], $actor['id']]);
            foreach ($tySt->fetchAll(PDO::FETCH_COLUMN) as $tn) {
                $name = trim((string) $tn);
                if ($name !== '') {
                    $typingUsers[] = $name;
                }
            }
        } catch (Throwable $e) {
        }

        $senderPhotos = ['student' => [], 'teacher' => []];
        $stuSenderIds = [];
        $teaSenderIds = [];
        foreach ($rawMsgs as $rm) {
            $sp = (string) ($rm['sender_portal'] ?? '');
            $sidVal = (int) ($rm['sender_id'] ?? 0);
            if ($sp === 'student' && $sidVal > 0) {
                $stuSenderIds[$sidVal] = $sidVal;
            } elseif ($sp === 'teacher' && $sidVal > 0) {
                $teaSenderIds[$sidVal] = $sidVal;
            }
        }
        if ($stuSenderIds) {
            try {
                $ph = implode(',', array_fill(0, count($stuSenderIds), '?'));
                $pSt = $pdo->prepare("SELECT id, photo_path FROM students WHERE id IN ($ph)");
                $pSt->execute(array_values($stuSenderIds));
                foreach ($pSt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                    $senderPhotos['student'][(int) $pr['id']] = api_photo_url($pr['photo_path'] ?? null);
                }
            } catch (Throwable $e) {
            }
        }
        if ($teaSenderIds) {
            try {
                $ph = implode(',', array_fill(0, count($teaSenderIds), '?'));
                $pSt = $pdo->prepare("SELECT id, photo_path FROM employees WHERE id IN ($ph)");
                $pSt->execute(array_values($teaSenderIds));
                foreach ($pSt->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                    $senderPhotos['teacher'][(int) $pr['id']] = api_photo_url($pr['photo_path'] ?? null);
                }
            } catch (Throwable $e) {
            }
        }

        $messages = [];
        foreach ($rawMsgs as $m) {
            $mid = (int) $m['id'];
            $isDeleted = !empty($m['is_deleted']);
            $replyId = !empty($m['reply_to_message_id']) ? (int) $m['reply_to_message_id'] : null;
            $replyPreview = null;
            if ($replyId && isset($msgById[$replyId])) {
                $rm = $msgById[$replyId];
                $replyPreview = [
                    'id' => $replyId,
                    'sender_name' => (string) $rm['sender_name'],
                    'message_type' => (string) $rm['message_type'],
                    'body' => !empty($rm['is_deleted']) ? 'এই মেসেজটি মুছে ফেলা হয়েছে' : mb_substr((string) $rm['body'], 0, 120),
                ];
            }
            $cardData = null;
            if (!$isDeleted && !empty($m['card_json'])) {
                $decoded = json_decode((string) $m['card_json'], true);
                if (is_array($decoded)) {
                    $cardData = $decoded;
                }
            }
            $sp = (string) $m['sender_portal'];
            $sId = (int) $m['sender_id'];
            $messages[] = [
                'id' => $mid,
                'thread_id' => (int) $m['thread_id'],
                'sender_portal' => $sp,
                'sender_id' => $sId,
                'sender_name' => (string) $m['sender_name'],
                'sender_role_title' => (string) $m['sender_role_title'],
                'sender_photo_url' => $senderPhotos[$sp][$sId] ?? null,
                'message_type' => (string) $m['message_type'],
                'body' => $isDeleted ? '' : (string) $m['body'],
                'meeting_url' => $isDeleted ? null : api_str_or_null($m['meeting_url'] ?? null),
                'attachment_url' => $isDeleted ? null : api_abs_url($m['attachment_url'] ?? null),
                'attachment_name' => $isDeleted ? null : api_str_or_null($m['attachment_name'] ?? null),
                'attachment_mime' => $isDeleted ? null : api_str_or_null($m['attachment_mime'] ?? null),
                'attachment_size' => $isDeleted || empty($m['attachment_size']) ? null : (int) $m['attachment_size'],
                'reply_to_message_id' => $replyId,
                'reply_preview' => $replyPreview,
                'reactions' => isset($reactionsMap[$mid]) ? array_values($reactionsMap[$mid]) : [],
                'is_deleted' => $isDeleted,
                'is_pinned' => !$isDeleted && !empty($m['is_pinned']),
                'is_edited' => !$isDeleted && !empty($m['is_edited']),
                'edited_at' => $isDeleted ? null : api_str_or_null($m['edited_at'] ?? null),
                'forwarded_from_id' => !empty($m['forwarded_from_id']) ? (int) $m['forwarded_from_id'] : null,
                'starred_by_me' => isset($starsMap[$mid]),
                'card_data' => $cardData,
                'poll' => !$isDeleted && isset($pollsMap[$mid]) ? $pollsMap[$mid] : null,
                'seen_by_other' => ($mid <= $maxOtherRead),
                'expires_at' => $isDeleted ? null : api_str_or_null($m['expires_at'] ?? null),
                'created_at' => (string) $m['created_at'],
            ];
        }

        api_ok([
            'thread' => self::loadFormattedThread($pdo, $threadId, $actor),
            'messages' => $messages,
            'pinned_messages' => $pinnedMessages,
            'typing_users' => $typingUsers,
        ]);
    }

    private static function formatPollRow(array $pollRow, array $voteRows, array $actor): array
    {
        $rawOpts = json_decode((string) ($pollRow['options_json'] ?? '[]'), true);
        if (!is_array($rawOpts)) {
            $rawOpts = [];
        }
        $counts = [];
        $votedMine = [];
        $totalVotes = 0;
        foreach ($voteRows as $vr) {
            $idx = (int) $vr['option_index'];
            $counts[$idx] = ($counts[$idx] ?? 0) + 1;
            $totalVotes++;
            if ((string) $vr['actor_portal'] === $actor['portal'] && (int) $vr['actor_id'] === $actor['id']) {
                $votedMine[$idx] = true;
            }
        }
        $options = [];
        foreach (array_values($rawOpts) as $idx => $label) {
            $v = (int) ($counts[$idx] ?? 0);
            $options[] = [
                'index' => $idx,
                'label' => (string) $label,
                'votes' => $v,
                'percent' => $totalVotes > 0 ? (int) round(($v / $totalVotes) * 100) : 0,
                'voted_by_me' => isset($votedMine[$idx]),
            ];
        }
        return [
            'id' => (int) $pollRow['id'],
            'message_id' => (int) $pollRow['message_id'],
            'question' => (string) $pollRow['question'],
            'allow_multiple' => !empty($pollRow['allow_multiple']),
            'is_closed' => !empty($pollRow['is_closed']),
            'total_votes' => $totalVotes,
            'options' => $options,
        ];
    }

    private static function sanitizeErpCard(mixed $raw): ?array
    {
        if (!is_array($raw)) {
            return null;
        }
        $kind = strtolower(trim((string) ($raw['kind'] ?? '')));
        if (!in_array($kind, self::VALID_ERP_CARD_KINDS, true)) {
            api_err('সঠিক স্কুল কার্ড টাইপ নির্বাচন করুন।', 422, 'INVALID_CARD_KIND');
        }
        $title = mb_substr(trim((string) ($raw['title'] ?? '')), 0, 160);
        if ($title === '') {
            api_err('কার্ডের শিরোনাম আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $subtitle = mb_substr(trim((string) ($raw['subtitle'] ?? '')), 0, 300);
        $dateLabel = mb_substr(trim((string) ($raw['date_label'] ?? '')), 0, 80);
        $route = preg_replace('/[^a-zA-Z0-9_-]/', '', trim((string) ($raw['route'] ?? ''))) ?: '';
        return [
            'kind' => $kind,
            'title' => $title,
            'subtitle' => $subtitle,
            'date_label' => $dateLabel,
            'route' => $route,
        ];
    }

    private static function sanitizeMeetingUrl(?string $rawUrl, string $msgType, int $threadId): ?string
    {
        if (in_array($msgType, ['text', 'image', 'video', 'audio', 'file', 'poll', 'erp_card'], true)) {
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
        $base = 'https://meet.jit.si/SchoolERP-' . $hostHash . '-T' . $threadId . '-' . $rand;
        if ($msgType === 'audio_call') {
            return $base . '#config.startWithVideoMuted=true';
        }
        if ($msgType === 'video_call' || $msgType === 'group_call') {
            return $base . '#config.resolution=720';
        }
        return $base;
    }

    private static function handleAttachmentUpload(array $body = []): ?array
    {
        $file = null;
        foreach (['attachment', 'file', 'media'] as $cand) {
            if (isset($_FILES[$cand]) && ($_FILES[$cand]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES[$cand];
                break;
            }
        }
        $bytes = null;
        $origName = 'file';
        $size = 0;

        if ($file !== null) {
            if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
                api_err('ফাইল আপলোডে সমস্যা হয়েছে।', 400, 'UPLOAD_FAILED');
            }
            $size = (int) ($file['size'] ?? 0);
            if ($size > 25 * 1024 * 1024) {
                api_err('ফাইলের সাইজ ২৫ MB-এর বেশি হতে পারবে না।', 422, 'FILE_TOO_LARGE');
            }
            $origName = basename((string) ($file['name'] ?? 'file'));
        } else {
            // Support JSON base64 uploads from Capacitor (Android) & Electron (Desktop)
            foreach (['attachment', 'file', 'media'] as $cand) {
                $b64Key = $cand . '_base64';
                if (empty($body[$b64Key]) || !is_string($body[$b64Key])) {
                    continue;
                }
                $raw = trim($body[$b64Key]);
                if (str_contains($raw, ',')) {
                    $parts = explode(',', $raw, 2);
                    $raw = $parts[1];
                }
                $decoded = base64_decode($raw, true);
                if ($decoded === false || $decoded === '') {
                    api_err('আপলোডকৃত ফাইলটি সঠিক নয়।', 422, 'INVALID_UPLOAD_DATA');
                }
                $size = strlen($decoded);
                if ($size > 25 * 1024 * 1024) {
                    api_err('ফাইলের সাইজ ২৫ MB-এর বেশি হতে পারবে না।', 422, 'FILE_TOO_LARGE');
                }
                $bytes = $decoded;
                $origName = basename((string) ($body[$cand . '_name'] ?? 'upload.bin'));
                break;
            }
            if ($bytes === null) {
                return null;
            }
        }

        $allowed = [
            'image/jpeg' => ['ext' => 'jpg', 'type' => 'image'],
            'image/png' => ['ext' => 'png', 'type' => 'image'],
            'image/webp' => ['ext' => 'webp', 'type' => 'image'],
            'image/gif' => ['ext' => 'gif', 'type' => 'image'],
            'video/mp4' => ['ext' => 'mp4', 'type' => 'video'],
            'video/quicktime' => ['ext' => 'mov', 'type' => 'video'],
            'video/webm' => ['ext' => 'webm', 'type' => 'video'],
            'application/pdf' => ['ext' => 'pdf', 'type' => 'file'],
            'application/msword' => ['ext' => 'doc', 'type' => 'file'],
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['ext' => 'docx', 'type' => 'file'],
            'application/vnd.ms-excel' => ['ext' => 'xls', 'type' => 'file'],
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['ext' => 'xlsx', 'type' => 'file'],
            'application/vnd.ms-powerpoint' => ['ext' => 'ppt', 'type' => 'file'],
            'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['ext' => 'pptx', 'type' => 'file'],
            'application/zip' => ['ext' => 'zip', 'type' => 'file'],
            'text/plain' => ['ext' => 'txt', 'type' => 'file'],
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
        ];
        $fi = finfo_open(FILEINFO_MIME_TYPE);
        $mime = '';
        if ($fi) {
            $mime = $file !== null
                ? strtolower((string) finfo_file($fi, (string) $file['tmp_name']))
                : strtolower((string) finfo_buffer($fi, (string) $bytes));
            finfo_close($fi);
        }
        $requestedType = trim((string) ($_POST['message_type'] ?? $body['message_type'] ?? ''));
        if ($mime === 'video/webm' && $requestedType === 'audio') {
            $meta = ['ext' => 'webm', 'type' => 'audio'];
        } elseif (!isset($allowed[$mime])) {
            api_err('অনুমোদিত ফাইল নয়। ছবি, HD ভিডিও, অডিও, PDF, Word, Excel, PPT অথবা ZIP (সর্বোচ্চ 25MB) আপলোড করা যাবে।', 422, 'INVALID_FILE_TYPE');
        } else {
            $meta = $allowed[$mime];
        }
        $dir = tenant_upload_abs(__DIR__ . '/../../..', 'comm');
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            api_err('আপলোড ফোল্ডার তৈরি করা যায়নি।', 500, 'UPLOAD_DIR_ERROR');
        }
        $fname = bin2hex(random_bytes(16)) . '.' . $meta['ext'];
        if ($file !== null) {
            if (!move_uploaded_file((string) $file['tmp_name'], $dir . $fname)) {
                api_err('ফাইল সংরক্ষণ করা যায়নি।', 500, 'UPLOAD_MOVE_ERROR');
            }
        } else {
            if (file_put_contents($dir . $fname, (string) $bytes, LOCK_EX) === false) {
                api_err('ফাইল সংরক্ষণ করা যায়নি।', 500, 'UPLOAD_WRITE_ERROR');
            }
        }
        $relPath = tenant_upload_rel('comm') . '/' . $fname;
        return [
            'url' => $relPath,
            'name' => mb_substr($origName, 0, 255),
            'mime' => $mime,
            'size' => $size,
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
        ?array $attachment = null,
        ?int $replyToId = null,
        ?int $forwardedFromId = null,
        ?array $cardData = null
    ): array {
        $cardJson = $cardData !== null ? json_encode($cardData, JSON_UNESCAPED_UNICODE) : null;
        $expireHours = 0;
        try {
            $exSt = $pdo->prepare('SELECT auto_expire_hours FROM comm_threads WHERE id = ? LIMIT 1');
            $exSt->execute([$threadId]);
            $expireHours = max(0, (int) ($exSt->fetchColumn() ?: 0));
        } catch (Throwable $e) {
        }
        $expiresAtExpr = $expireHours > 0 ? 'DATE_ADD(NOW(), INTERVAL ' . $expireHours . ' HOUR)' : 'NULL';
        $ins = $pdo->prepare(
            "INSERT INTO comm_messages (thread_id, sender_portal, sender_id, sender_name, sender_role_title, message_type, body, meeting_url, attachment_url, attachment_name, attachment_mime, attachment_size, reply_to_message_id, forwarded_from_id, card_json, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, {$expiresAtExpr})"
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
            $attachment['size'] ?? null,
            $replyToId && $replyToId > 0 ? $replyToId : null,
            $forwardedFromId && $forwardedFromId > 0 ? $forwardedFromId : null,
            $cardJson,
        ]);
        $msgId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE comm_threads SET last_message_at = NOW() WHERE id = ?')->execute([$threadId]);

        $st = $pdo->prepare('SELECT * FROM comm_messages WHERE id = ? LIMIT 1');
        $st->execute([$msgId]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        $senderPhotoUrl = null;
        try {
            if ((string) $m['sender_portal'] === 'student' && (int) $m['sender_id'] > 0) {
                $pSt = $pdo->prepare('SELECT photo_path FROM students WHERE id = ? LIMIT 1');
                $pSt->execute([(int) $m['sender_id']]);
                $senderPhotoUrl = api_photo_url($pSt->fetchColumn() ?: null);
            } elseif ((string) $m['sender_portal'] === 'teacher' && (int) $m['sender_id'] > 0) {
                $pSt = $pdo->prepare('SELECT photo_path FROM employees WHERE id = ? LIMIT 1');
                $pSt->execute([(int) $m['sender_id']]);
                $senderPhotoUrl = api_photo_url($pSt->fetchColumn() ?: null);
            }
        } catch (Throwable $e) {
        }
        return [
            'id' => (int) $m['id'],
            'thread_id' => (int) $m['thread_id'],
            'sender_portal' => (string) $m['sender_portal'],
            'sender_id' => (int) $m['sender_id'],
            'sender_name' => (string) $m['sender_name'],
            'sender_role_title' => (string) $m['sender_role_title'],
            'sender_photo_url' => $senderPhotoUrl,
            'message_type' => (string) $m['message_type'],
            'body' => (string) $m['body'],
            'meeting_url' => api_str_or_null($m['meeting_url'] ?? null),
            'attachment_url' => api_abs_url($m['attachment_url'] ?? null),
            'attachment_name' => api_str_or_null($m['attachment_name'] ?? null),
            'attachment_mime' => api_str_or_null($m['attachment_mime'] ?? null),
            'attachment_size' => empty($m['attachment_size']) ? null : (int) $m['attachment_size'],
            'reply_to_message_id' => empty($m['reply_to_message_id']) ? null : (int) $m['reply_to_message_id'],
            'reactions' => [],
            'is_deleted' => false,
            'is_pinned' => false,
            'is_edited' => false,
            'edited_at' => null,
            'forwarded_from_id' => empty($m['forwarded_from_id']) ? null : (int) $m['forwarded_from_id'],
            'starred_by_me' => false,
            'card_data' => $cardData,
            'poll' => null,
            'seen_by_other' => false,
            'expires_at' => api_str_or_null($m['expires_at'] ?? null),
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

        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        if ((string) $thread['channel_type'] === 'broadcast' && $actor['portal'] !== 'admin') {
            api_err('ঘোষণা চ্যানেলে শুধুমাত্র অ্যাডমিন/প্রিন্সিপাল মেসেজ পাঠাতে পারবেন।', 403, 'BROADCAST_READ_ONLY');
        }

        $attachment = self::handleAttachmentUpload($body);
        $msgType = trim((string) ($_POST['message_type'] ?? $body['message_type'] ?? ($attachment['msg_type'] ?? 'text')));
        if ($attachment !== null && $msgType === 'text') {
            $msgType = $attachment['msg_type'];
        }
        if ($msgType === 'poll') {
            api_err('পোল তৈরি করতে POST comm/polls ব্যবহার করুন।', 422, 'USE_POLLS_ENDPOINT');
        }
        if (!in_array($msgType, self::VALID_MSG_TYPES, true)) {
            api_err('অবৈধ মেসেজ টাইপ।', 422, 'INVALID_MESSAGE_TYPE');
        }

        $cardData = null;
        if ($msgType === 'erp_card') {
            if ($actor['portal'] === 'student') {
                api_err('শিক্ষার্থী/অভিভাবক স্কুল কার্ড পাঠাতে পারবেন না।', 403, 'FORBIDDEN');
            }
            $cardData = self::sanitizeErpCard($body['card_data'] ?? null);
            if ($cardData === null) {
                api_err('কার্ডের তথ্য আবশ্যক।', 422, 'VALIDATION_ERROR');
            }
        }

        $replyToId = (int) ($_POST['reply_to_message_id'] ?? $body['reply_to_message_id'] ?? 0);
        $meetingUrl = self::sanitizeMeetingUrl($_POST['meeting_url'] ?? $body['meeting_url'] ?? null, $msgType, $threadId);
        $text = trim((string) ($_POST['body'] ?? $_POST['message'] ?? $body['body'] ?? $body['message'] ?? ''));
        if ($text === '') {
            if ($msgType === 'google_meet') {
                $text = 'Google Meet মিটিং লিংক শেয়ার করা হয়েছে';
            } elseif (in_array($msgType, ['call_invite', 'audio_call', 'video_call', 'group_call'], true)) {
                $text = 'কল শুরু করা হয়েছে — জয়েন করুন';
            } elseif ($msgType === 'erp_card' && $cardData !== null) {
                $text = $cardData['title'];
            } elseif ($attachment !== null) {
                $text = $msgType === 'image' ? 'ছবি পাঠানো হয়েছে' : ($msgType === 'video' ? 'HD ভিডিও পাঠানো হয়েছে' : ($msgType === 'audio' ? 'ভয়েস নোট পাঠানো হয়েছে' : 'ফাইল সংযুক্ত করা হয়েছে'));
            } else {
                api_err('মেসেজ লিখুন অথবা ফাইল সংযুক্ত করুন।', 422, 'VALIDATION_ERROR');
            }
        }

        $msg = self::insertMessage($pdo, $threadId, $actor, $msgType, $text, $meetingUrl, $attachment, $replyToId > 0 ? $replyToId : null, null, $cardData);

        try {
            require_once __DIR__ . '/../../../config/fcm_helper.php';
            $notifTitle = $actor['name'] . ($thread['subject'] ? ' — ' . $thread['subject'] : '');
            $notifBody = mb_substr($text, 0, 120);
            $notifData = ['route' => 'comm', 'thread_id' => (string) $threadId];

            if ((string) $thread['channel_type'] === 'group_room') {
                $gmSt = $pdo->prepare('SELECT member_portal, member_id FROM comm_group_members WHERE thread_id = ?');
                $gmSt->execute([$threadId]);
                $byPortal = [];
                foreach ($gmSt->fetchAll(PDO::FETCH_ASSOC) as $gm) {
                    if ($gm['member_portal'] === $actor['portal'] && (int) $gm['member_id'] === $actor['id']) {
                        continue;
                    }
                    $byPortal[$gm['member_portal']][] = (int) $gm['member_id'];
                }
                foreach ($byPortal as $mp => $ids) {
                    erp_fcm_notify_users($pdo, (string) $mp, $ids, $notifTitle, $notifBody, $notifData);
                }
            } elseif ((string) $thread['channel_type'] === 'student_support') {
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
                    // Always notify Super Admin (0) & active system admins on student support messages
                    $adminIds = [0];
                    try {
                        $aIds = array_map('intval', $pdo->query("SELECT id FROM system_users WHERE status = 'Active' AND user_type != 'Demo' LIMIT 50")->fetchAll(PDO::FETCH_COLUMN));
                        $adminIds = array_values(array_unique(array_merge($adminIds, $aIds)));
                    } catch (Throwable $e) {
                    }
                    erp_fcm_notify_users($pdo, 'admin', $adminIds, $notifTitle, $notifBody, $notifData);
                }
            } elseif ((string) $thread['channel_type'] === 'staff_internal') {
                if ($actor['portal'] !== 'teacher' && !empty($thread['teacher_id'])) {
                    erp_fcm_notify_users($pdo, 'teacher', [(int) $thread['teacher_id']], $notifTitle, $notifBody, $notifData);
                } elseif ($actor['portal'] === 'teacher') {
                    if ($thread['admin_user_id'] !== null) {
                        erp_fcm_notify_users($pdo, 'admin', [(int) $thread['admin_user_id']], $notifTitle, $notifBody, $notifData);
                    } else {
                        $adminIds = [0];
                        try {
                            $aIds = array_map('intval', $pdo->query("SELECT id FROM system_users WHERE status = 'Active' AND user_type != 'Demo' LIMIT 50")->fetchAll(PDO::FETCH_COLUMN));
                            $adminIds = array_values(array_unique(array_merge($adminIds, $aIds)));
                        } catch (Throwable $e) {
                        }
                        erp_fcm_notify_users($pdo, 'admin', $adminIds, $notifTitle, $notifBody, $notifData);
                    }
                }
            }
        } catch (Throwable $e) {
        }

        api_ok(['message' => $msg], 'মেসেজ পাঠানো হয়েছে', 201);
    }

    public static function createGroup(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        if ((string) $auth['portal'] === 'student') {
            api_err('শিক্ষার্থী/অভিভাবক গ্রুপ তৈরি করতে পারবেন না।', 403, 'FORBIDDEN');
        }
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $title = mb_substr(trim((string) ($body['title'] ?? $body['subject'] ?? '')), 0, 200);
        if ($title === '') {
            api_err('গ্রুপের নাম আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $ins = $pdo->prepare(
            "INSERT INTO comm_threads (channel_type, admin_user_id, subject, last_message_at)
             VALUES ('group_room', ?, ?, NOW())"
        );
        $ins->execute([$actor['portal'] === 'admin' ? $actor['id'] : null, $title]);
        $threadId = (int) $pdo->lastInsertId();

        $addMember = $pdo->prepare(
            'INSERT IGNORE INTO comm_group_members (thread_id, member_portal, member_id, member_name)
             VALUES (?, ?, ?, ?)'
        );
        $addMember->execute([$threadId, $actor['portal'], $actor['id'], mb_substr($actor['name'], 0, 150)]);

        foreach ((array) ($body['teacher_ids'] ?? []) as $tidRaw) {
            $tid = (int) $tidRaw;
            if ($tid > 0) {
                $addMember->execute([$threadId, 'teacher', $tid, '']);
            }
        }
        foreach ((array) ($body['admin_ids'] ?? []) as $aidRaw) {
            $aid = (int) $aidRaw;
            if ($aid >= 0) {
                $addMember->execute([$threadId, 'admin', $aid, '']);
            }
        }

        self::insertMessage($pdo, $threadId, $actor, 'text', "গ্রুপ তৈরি হয়েছে: {$title}", null);
        api_ok(['thread' => self::loadFormattedThread($pdo, $threadId)], 'গ্রুপ তৈরি হয়েছে', 201);
    }

    public static function toggleReaction(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $msgId = (int) ($body['message_id'] ?? 0);
        $emoji = trim((string) ($body['emoji'] ?? ''));
        if ($msgId <= 0 || $emoji === '' || mb_strlen($emoji) > 16) {
            api_err('সঠিক message_id ও emoji দিন।', 422, 'VALIDATION_ERROR');
        }
        $chk = $pdo->prepare('SELECT id FROM comm_message_reactions WHERE message_id = ? AND actor_portal = ? AND actor_id = ? AND emoji = ? LIMIT 1');
        $chk->execute([$msgId, $actor['portal'], $actor['id'], $emoji]);
        if ($chk->fetchColumn()) {
            $pdo->prepare('DELETE FROM comm_message_reactions WHERE message_id = ? AND actor_portal = ? AND actor_id = ? AND emoji = ?')
                ->execute([$msgId, $actor['portal'], $actor['id'], $emoji]);
            api_ok(['active' => false], 'Reaction removed');
        } else {
            $pdo->prepare('INSERT INTO comm_message_reactions (message_id, actor_portal, actor_id, emoji) VALUES (?, ?, ?, ?)')
                ->execute([$msgId, $actor['portal'], $actor['id'], $emoji]);
            api_ok(['active' => true], 'Reaction added');
        }
    }

    public static function deleteMessage(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $msgId = (int) ($body['message_id'] ?? 0);
        if ($msgId <= 0) {
            api_err('message_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $st = $pdo->prepare('SELECT * FROM comm_messages WHERE id = ? LIMIT 1');
        $st->execute([$msgId]);
        $m = $st->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            api_err('মেসেজ পাওয়া যায়নি।', 404, 'NOT_FOUND');
        }
        $isOwner = (string) $m['sender_portal'] === $actor['portal'] && (int) $m['sender_id'] === $actor['id'];
        if (!$isOwner && $actor['portal'] !== 'admin') {
            api_err('আপনি এই মেসেজটি মুছতে পারবেন না।', 403, 'FORBIDDEN');
        }
        $pdo->prepare('UPDATE comm_messages SET is_deleted = 1, body = "", meeting_url = NULL, attachment_url = NULL WHERE id = ?')->execute([$msgId]);
        api_ok(['id' => $msgId, 'is_deleted' => true], 'মেসেজ মুছে ফেলা হয়েছে');
    }

    public static function markRead(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $threadId = (int) ($body['thread_id'] ?? 0);
        $lastId = (int) ($body['last_read_message_id'] ?? 0);
        if ($threadId <= 0 || $lastId <= 0) {
            api_err('thread_id এবং last_read_message_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $pdo->prepare(
            'INSERT INTO comm_thread_reads (thread_id, actor_portal, actor_id, last_read_message_id)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE last_read_message_id = GREATEST(last_read_message_id, VALUES(last_read_message_id))'
        )->execute([$threadId, $actor['portal'], $actor['id'], $lastId]);
        api_ok(['thread_id' => $threadId, 'last_read_message_id' => $lastId]);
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

    private static function loadMessageWithThread(PDO $pdo, int $msgId): array
    {
        if ($msgId <= 0) {
            api_err('message_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $st = $pdo->prepare('SELECT * FROM comm_messages WHERE id = ? LIMIT 1');
        $st->execute([$msgId]);
        $msg = $st->fetch(PDO::FETCH_ASSOC);
        if (!$msg) {
            api_err('মেসেজ পাওয়া যায়নি।', 404, 'NOT_FOUND');
        }
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([(int) $msg['thread_id']]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        return [$msg, $thread];
    }

    public static function pinMessage(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        if ($actor['portal'] === 'student') {
            api_err('শুধুমাত্র অ্যাডমিন বা শিক্ষক মেসেজ পিন করতে পারবেন।', 403, 'FORBIDDEN');
        }
        $body = api_read_json_body();
        $msgId = (int) ($body['message_id'] ?? 0);
        [$msg, $thread] = self::loadMessageWithThread($pdo, $msgId);
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        if (!empty($msg['is_deleted'])) {
            api_err('মুছে ফেলা মেসেজ পিন করা যাবে না।', 422, 'INVALID_MESSAGE');
        }
        $newState = array_key_exists('pinned', $body) ? ($body['pinned'] ? 1 : 0) : (!empty($msg['is_pinned']) ? 0 : 1);
        $pdo->prepare('UPDATE comm_messages SET is_pinned = ? WHERE id = ?')->execute([$newState, $msgId]);
        api_ok(['id' => $msgId, 'is_pinned' => $newState === 1], $newState === 1 ? 'মেসেজ পিন করা হয়েছে' : 'পিন সরানো হয়েছে');
    }

    public static function toggleStar(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $msgId = (int) ($body['message_id'] ?? 0);
        [, $thread] = self::loadMessageWithThread($pdo, $msgId);
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        $chk = $pdo->prepare('SELECT 1 FROM comm_message_stars WHERE message_id = ? AND actor_portal = ? AND actor_id = ? LIMIT 1');
        $chk->execute([$msgId, $actor['portal'], $actor['id']]);
        if ($chk->fetchColumn()) {
            $pdo->prepare('DELETE FROM comm_message_stars WHERE message_id = ? AND actor_portal = ? AND actor_id = ?')
                ->execute([$msgId, $actor['portal'], $actor['id']]);
            api_ok(['message_id' => $msgId, 'starred_by_me' => false], 'বুকমার্ক সরানো হয়েছে');
        }
        $pdo->prepare('INSERT INTO comm_message_stars (message_id, actor_portal, actor_id) VALUES (?, ?, ?)')
            ->execute([$msgId, $actor['portal'], $actor['id']]);
        api_ok(['message_id' => $msgId, 'starred_by_me' => true], 'মেসেজ স্টার/বুকমার্ক করা হয়েছে');
    }

    public static function forwardMessage(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $msgId = (int) ($body['message_id'] ?? 0);
        $targetThreadId = (int) ($body['target_thread_id'] ?? 0);
        if ($targetThreadId <= 0) {
            api_err('গন্তব্য কথোপকথন নির্বাচন করুন।', 422, 'VALIDATION_ERROR');
        }
        [$srcMsg, $srcThread] = self::loadMessageWithThread($pdo, $msgId);
        self::assertCanReadThread($pdo, $auth, $actor, $srcThread);

        if (!empty($srcMsg['is_deleted'])) {
            api_err('মুছে ফেলা মেসেজ ফরওয়ার্ড করা যাবে না।', 422, 'INVALID_MESSAGE');
        }
        $srcType = (string) $srcMsg['message_type'];
        if (in_array($srcType, ['poll', 'call_invite', 'audio_call', 'video_call', 'group_call', 'google_meet'], true)) {
            api_err('পোল বা কল লিংক সরাসরি ফরওয়ার্ড করা যাবে না।', 422, 'UNFORWARDABLE_TYPE');
        }

        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$targetThreadId]);
        $targetThread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$targetThread) {
            api_err('গন্তব্য থ্রেড পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $targetThread);
        if ((string) $targetThread['channel_type'] === 'broadcast' && $actor['portal'] !== 'admin') {
            api_err('ঘোষণা চ্যানেলে শুধুমাত্র অ্যাডমিন ফরওয়ার্ড করতে পারবেন।', 403, 'BROADCAST_READ_ONLY');
        }

        $attachment = null;
        if (!empty($srcMsg['attachment_url'])) {
            $attachment = [
                'url' => (string) $srcMsg['attachment_url'],
                'name' => $srcMsg['attachment_name'] ?? null,
                'mime' => $srcMsg['attachment_mime'] ?? null,
                'size' => $srcMsg['attachment_size'] ?? null,
            ];
        }
        $cardData = null;
        if (!empty($srcMsg['card_json'])) {
            $decoded = json_decode((string) $srcMsg['card_json'], true);
            if (is_array($decoded)) {
                $cardData = $decoded;
            }
        }
        $newMsg = self::insertMessage(
            $pdo,
            $targetThreadId,
            $actor,
            $srcType,
            (string) $srcMsg['body'],
            null,
            $attachment,
            null,
            (int) $srcMsg['id'],
            $cardData
        );
        api_ok(['message' => $newMsg], 'মেসেজ ফরওয়ার্ড করা হয়েছে', 201);
    }

    public static function editMessage(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $msgId = (int) ($body['message_id'] ?? 0);
        $newText = trim((string) ($body['body'] ?? ''));
        if ($newText === '') {
            api_err('মেসেজ খালি রাখা যাবে না।', 422, 'VALIDATION_ERROR');
        }
        [$msg, $thread] = self::loadMessageWithThread($pdo, $msgId);
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        $isOwner = (string) $msg['sender_portal'] === $actor['portal'] && (int) $msg['sender_id'] === $actor['id'];
        if (!$isOwner) {
            api_err('শুধুমাত্র নিজের পাঠানো মেসেজ সম্পাদনা করা যাবে।', 403, 'FORBIDDEN');
        }
        if (!empty($msg['is_deleted']) || (string) $msg['message_type'] !== 'text') {
            api_err('শুধুমাত্র টেক্সট মেসেজ সম্পাদনা করা যাবে।', 422, 'NOT_EDITABLE');
        }
        $pdo->prepare('UPDATE comm_messages SET body = ?, is_edited = 1, edited_at = NOW() WHERE id = ?')
            ->execute([$newText, $msgId]);
        api_ok(['id' => $msgId, 'body' => $newText, 'is_edited' => true], 'মেসেজ সম্পাদনা করা হয়েছে');
    }

    public static function createPoll(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        if ($actor['portal'] === 'student') {
            api_err('শুধুমাত্র অ্যাডমিন বা শিক্ষক পোল তৈরি করতে পারবেন।', 403, 'FORBIDDEN');
        }
        $body = api_read_json_body();
        $threadId = (int) ($body['thread_id'] ?? 0);
        $question = mb_substr(trim((string) ($body['question'] ?? '')), 0, 300);
        $rawOptions = $body['options'] ?? [];
        $allowMultiple = !empty($body['allow_multiple']) ? 1 : 0;
        if ($threadId <= 0 || $question === '' || !is_array($rawOptions)) {
            api_err('থ্রেড, প্রশ্ন এবং অপশন আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $options = [];
        foreach ($rawOptions as $opt) {
            $clean = mb_substr(trim((string) $opt), 0, 120);
            if ($clean !== '') {
                $options[] = $clean;
            }
        }
        if (count($options) < 2 || count($options) > 6) {
            api_err('পোলে ২ থেকে ৬টি অপশন দিন।', 422, 'INVALID_OPTIONS');
        }
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$threadId]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        if ((string) $thread['channel_type'] === 'broadcast' && $actor['portal'] !== 'admin') {
            api_err('ঘোষণা চ্যানেলে শুধুমাত্র অ্যাডমিন পোল তৈরি করতে পারবেন।', 403, 'BROADCAST_READ_ONLY');
        }

        $msg = self::insertMessage($pdo, $threadId, $actor, 'poll', $question, null);
        $pIns = $pdo->prepare(
            'INSERT INTO comm_polls (message_id, thread_id, question, options_json, allow_multiple)
             VALUES (?, ?, ?, ?, ?)'
        );
        $pIns->execute([
            (int) $msg['id'],
            $threadId,
            $question,
            json_encode($options, JSON_UNESCAPED_UNICODE),
            $allowMultiple,
        ]);
        $pollId = (int) $pdo->lastInsertId();
        $pollRow = [
            'id' => $pollId,
            'message_id' => (int) $msg['id'],
            'question' => $question,
            'options_json' => json_encode($options, JSON_UNESCAPED_UNICODE),
            'allow_multiple' => $allowMultiple,
            'is_closed' => 0,
        ];
        $msg['poll'] = self::formatPollRow($pollRow, [], $actor);
        api_ok(['message' => $msg, 'poll' => $msg['poll']], 'পোল তৈরি হয়েছে', 201);
    }

    public static function votePoll(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $pollId = (int) ($body['poll_id'] ?? 0);
        $optIdx = isset($body['option_index']) ? (int) $body['option_index'] : -1;
        if ($pollId <= 0 || $optIdx < 0) {
            api_err('poll_id এবং option_index আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $pSt = $pdo->prepare('SELECT * FROM comm_polls WHERE id = ? LIMIT 1');
        $pSt->execute([$pollId]);
        $pollRow = $pSt->fetch(PDO::FETCH_ASSOC);
        if (!$pollRow) {
            api_err('পোল পাওয়া যায়নি।', 404, 'POLL_NOT_FOUND');
        }
        if (!empty($pollRow['is_closed'])) {
            api_err('এই পোলটি বন্ধ হয়ে গেছে।', 422, 'POLL_CLOSED');
        }
        $options = json_decode((string) ($pollRow['options_json'] ?? '[]'), true);
        if (!is_array($options) || !isset($options[$optIdx])) {
            api_err('অবৈধ অপশন নির্বাচন করা হয়েছে।', 422, 'INVALID_OPTION');
        }
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([(int) $pollRow['thread_id']]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $thread);

        $chk = $pdo->prepare('SELECT 1 FROM comm_poll_votes WHERE poll_id = ? AND actor_portal = ? AND actor_id = ? AND option_index = ? LIMIT 1');
        $chk->execute([$pollId, $actor['portal'], $actor['id'], $optIdx]);
        $alreadyVoted = (bool) $chk->fetchColumn();

        if (!empty($pollRow['allow_multiple'])) {
            if ($alreadyVoted) {
                $pdo->prepare('DELETE FROM comm_poll_votes WHERE poll_id = ? AND actor_portal = ? AND actor_id = ? AND option_index = ?')
                    ->execute([$pollId, $actor['portal'], $actor['id'], $optIdx]);
            } else {
                $pdo->prepare('INSERT INTO comm_poll_votes (poll_id, option_index, actor_portal, actor_id, actor_name) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$pollId, $optIdx, $actor['portal'], $actor['id'], mb_substr($actor['name'], 0, 150)]);
            }
        } else {
            $pdo->prepare('DELETE FROM comm_poll_votes WHERE poll_id = ? AND actor_portal = ? AND actor_id = ?')
                ->execute([$pollId, $actor['portal'], $actor['id']]);
            if (!$alreadyVoted) {
                $pdo->prepare('INSERT INTO comm_poll_votes (poll_id, option_index, actor_portal, actor_id, actor_name) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$pollId, $optIdx, $actor['portal'], $actor['id'], mb_substr($actor['name'], 0, 150)]);
            }
        }

        $vSt = $pdo->prepare('SELECT poll_id, option_index, actor_portal, actor_id FROM comm_poll_votes WHERE poll_id = ?');
        $vSt->execute([$pollId]);
        api_ok(['poll' => self::formatPollRow($pollRow, $vSt->fetchAll(PDO::FETCH_ASSOC), $actor)], 'ভোট সংরক্ষিত হয়েছে');
    }

    public static function setTyping(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $threadId = (int) ($body['thread_id'] ?? 0);
        if ($threadId <= 0) {
            api_err('thread_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$threadId]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        $pdo->prepare(
            'INSERT INTO comm_typing_status (thread_id, actor_portal, actor_id, actor_name, updated_at)
             VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE actor_name = VALUES(actor_name), updated_at = NOW()'
        )->execute([$threadId, $actor['portal'], $actor['id'], mb_substr($actor['name'], 0, 150)]);
        api_ok(['ok' => true]);
    }

    public static function setAutoExpire(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        if ($actor['portal'] === 'student') {
            api_err('শুধুমাত্র অ্যাডমিন বা শিক্ষক অটো-এক্সপায়ার সেট করতে পারবেন।', 403, 'FORBIDDEN');
        }
        $body = api_read_json_body();
        $threadId = (int) ($body['thread_id'] ?? 0);
        $hours = (int) ($body['auto_expire_hours'] ?? 0);
        if ($threadId <= 0 || !in_array($hours, [0, 24, 168, 720], true)) {
            api_err('সঠিক থ্রেড ও অটো-এক্সপায়ার সময় (0, 24, 168, 720 ঘণ্টা) দিন।', 422, 'VALIDATION_ERROR');
        }
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$threadId]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        if ((string) $thread['channel_type'] === 'broadcast' && $actor['portal'] !== 'admin') {
            api_err('ঘোষণা চ্যানেলে শুধুমাত্র অ্যাডমিন অটো-এক্সপায়ার পরিবর্তন করতে পারবেন।', 403, 'BROADCAST_READ_ONLY');
        }
        $pdo->prepare('UPDATE comm_threads SET auto_expire_hours = ? WHERE id = ?')->execute([$hours, $threadId]);
        api_ok(['thread' => self::loadFormattedThread($pdo, $threadId)], $hours > 0 ? 'অটো-এক্সপায়ার চালু হয়েছে' : 'অটো-এক্সপায়ার বন্ধ করা হয়েছে');
    }

    public static function closePoll(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $body = api_read_json_body();
        $pollId = (int) ($body['poll_id'] ?? 0);
        if ($pollId <= 0) {
            api_err('poll_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $pSt = $pdo->prepare('SELECT * FROM comm_polls WHERE id = ? LIMIT 1');
        $pSt->execute([$pollId]);
        $pollRow = $pSt->fetch(PDO::FETCH_ASSOC);
        if (!$pollRow) {
            api_err('পোল পাওয়া যায়নি।', 404, 'POLL_NOT_FOUND');
        }
        $mSt = $pdo->prepare('SELECT sender_portal, sender_id FROM comm_messages WHERE id = ? LIMIT 1');
        $mSt->execute([(int) $pollRow['message_id']]);
        $parentMsg = $mSt->fetch(PDO::FETCH_ASSOC);
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([(int) $pollRow['thread_id']]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $thread);

        $isOwner = $parentMsg && (string) $parentMsg['sender_portal'] === $actor['portal'] && (int) $parentMsg['sender_id'] === $actor['id'];
        if ($actor['portal'] !== 'admin' && !$isOwner) {
            api_err('শুধুমাত্র অ্যাডমিন বা পোল নির্মাতা পোল বন্ধ/চালু করতে পারবেন।', 403, 'FORBIDDEN');
        }

        $nextClosed = array_key_exists('closed', $body) ? ($body['closed'] ? 1 : 0) : (!empty($pollRow['is_closed']) ? 0 : 1);
        $pdo->prepare('UPDATE comm_polls SET is_closed = ? WHERE id = ?')->execute([$nextClosed, $pollId]);
        $pollRow['is_closed'] = $nextClosed;

        $vSt = $pdo->prepare('SELECT poll_id, option_index, actor_portal, actor_id FROM comm_poll_votes WHERE poll_id = ?');
        $vSt->execute([$pollId]);
        api_ok(
            ['poll' => self::formatPollRow($pollRow, $vSt->fetchAll(PDO::FETCH_ASSOC), $actor)],
            $nextClosed === 1 ? 'পোল বন্ধ করা হয়েছে' : 'পোল পুনরায় চালু হয়েছে'
        );
    }

    public static function streamThread(PDO $pdo): never
    {
        $auth = api_require_auth($pdo, null, true);
        $actor = self::actorIdentity($pdo, $auth);
        $threadId = (int) ($_GET['thread_id'] ?? 0);
        if ($threadId <= 0) {
            api_err('thread_id আবশ্যক।', 422, 'VALIDATION_ERROR');
        }
        $tSt = $pdo->prepare('SELECT * FROM comm_threads WHERE id = ? LIMIT 1');
        $tSt->execute([$threadId]);
        $thread = $tSt->fetch(PDO::FETCH_ASSOC);
        if (!$thread) {
            api_err('থ্রেড খুঁজে পাওয়া যায়নি।', 404, 'THREAD_NOT_FOUND');
        }
        self::assertCanReadThread($pdo, $auth, $actor, $thread);
        $lastId = max(0, (int) ($_GET['after_id'] ?? 0));

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        @set_time_limit(35);
        @ini_set('zlib.output_compression', '0');
        @ini_set('output_buffering', 'off');
        if (function_exists('apache_setenv')) {
            @apache_setenv('no-gzip', '1');
        }
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Content-Encoding: identity');
        header('Cache-Control: no-cache, no-transform');
        header('Connection: keep-alive');
        header('X-Accel-Buffering: no');
        while (ob_get_level() > 0) {
            @ob_end_flush();
        }
        @ob_implicit_flush(true);

        $sigStmt = $pdo->prepare(
            "SELECT
                COALESCE(MAX(id), 0) AS max_id,
                COALESCE(SUM(is_deleted), 0) AS del_cnt,
                COALESCE(SUM(is_pinned), 0) AS pin_cnt,
                COALESCE(MAX(edited_at), '') AS max_edit
             FROM comm_messages
             WHERE thread_id = ? AND (expires_at IS NULL OR expires_at > NOW() OR is_pinned = 1)"
        );
        $rxSigStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM comm_message_reactions r
             INNER JOIN comm_messages m ON m.id = r.message_id
             WHERE m.thread_id = ?'
        );
        $rdSigStmt = $pdo->prepare(
            'SELECT COALESCE(MAX(last_read_message_id), 0) FROM comm_thread_reads
             WHERE thread_id = ? AND NOT (actor_portal = ? AND actor_id = ?)'
        );
        $tyStmt = $pdo->prepare(
            'SELECT actor_name FROM comm_typing_status
             WHERE thread_id = ?
               AND updated_at >= (NOW() - INTERVAL 6 SECOND)
               AND NOT (actor_portal = ? AND actor_id = ?)
             ORDER BY updated_at DESC LIMIT 5'
        );

        echo ':' . str_repeat(' ', 2048) . "\n";
        echo "retry: 1500\n\n";
        @flush();

        $deadline = time() + 25;
        $lastPing = time();
        $lastTypingJson = '';
        $lastSig = '';

        while (time() < $deadline) {
            if (connection_aborted()) {
                exit;
            }
            try {
                $sigStmt->execute([$threadId]);
                $sr = $sigStmt->fetch(PDO::FETCH_ASSOC) ?: [];
                $maxNewId = (int) ($sr['max_id'] ?? 0);
                $rxSigStmt->execute([$threadId]);
                $rxCnt = (int) ($rxSigStmt->fetchColumn() ?: 0);
                $rdSigStmt->execute([$threadId, $actor['portal'], $actor['id']]);
                $maxOtherRd = (int) ($rdSigStmt->fetchColumn() ?: 0);
                $curSig = $maxNewId . '|' . ((int) ($sr['del_cnt'] ?? 0)) . '|' . ((int) ($sr['pin_cnt'] ?? 0)) . '|' . ((string) ($sr['max_edit'] ?? '')) . '|' . $rxCnt . '|' . $maxOtherRd;

                if ($maxNewId > $lastId || ($lastSig !== '' && $curSig !== $lastSig)) {
                    $lastId = max($lastId, $maxNewId);
                    $lastSig = $curSig;
                    echo "event: messages\ndata: " . json_encode(['has_new' => true, 'last_id' => $lastId]) . "\n\n";
                    @flush();
                } elseif ($lastSig === '') {
                    $lastSig = $curSig;
                }

                $tyStmt->execute([$threadId, $actor['portal'], $actor['id']]);
                $typing = [];
                foreach ($tyStmt->fetchAll(PDO::FETCH_COLUMN) as $tn) {
                    $name = trim((string) $tn);
                    if ($name !== '') {
                        $typing[] = $name;
                    }
                }
                $typingJson = json_encode(['typing_users' => $typing], JSON_UNESCAPED_UNICODE);
                if ($typingJson !== $lastTypingJson) {
                    $lastTypingJson = $typingJson;
                    echo "event: typing\ndata: {$typingJson}\n\n";
                    @flush();
                }
            } catch (Throwable $e) {
                break;
            }

            if (time() - $lastPing >= 10) {
                $lastPing = time();
                echo ": ping\n\n";
                @flush();
            }
            usleep(800000);
        }

        echo "event: reconnect\ndata: " . json_encode(['last_id' => $lastId]) . "\n\n";
        @flush();
        exit;
    }
}
