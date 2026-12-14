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
        try {
            if ($branchId > 0) {
                $st = $pdo->prepare("SELECT COUNT(*) FROM employees WHERE type = 'Teachers' AND status = 'Active' AND (branch_id = ? OR branch_id IS NULL)");
                $st->execute([$branchId]);
            } else {
                $st = $pdo->query("SELECT COUNT(*) FROM employees WHERE type = 'Teachers' AND status = 'Active'");
            }
            $totalTeachers = (int) $st->fetchColumn();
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
            'today_present_students' => $todayPresent,
            'pending_leaves' => $pendingLeaves,
            'comm_threads_count' => $commThreadsCount,
            'comm_routing_template' => $commTemplate,
            'admin_profile' => $admin,
            'notices' => $notices,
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
