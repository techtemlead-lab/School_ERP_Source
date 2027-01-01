<?php
/**
 * config/exam_duty_helper.php
 * Self-healing schema and conflict checker for Teacher Exam Duty Plan & Invigilation Roster.
 */

if (!function_exists('edp_roles')) {
    /**
     * Standard examination hall duty roles.
     */
    function edp_roles(): array
    {
        return [
            'Chief Invigilator' => 'Chief Invigilator',
            'Invigilator'       => 'Invigilator',
            'Hall Guard'        => 'Hall Guard',
            'Reliever'          => 'Reliever',
            'Exam Controller'   => 'Exam Controller',
        ];
    }
}

if (!function_exists('edp_ensure_schema')) {
    /**
     * Create exam_duty_plans table idempotently.
     */
    function edp_ensure_schema(PDO $pdo): void
    {
        static $done = [];
        $key = function_exists('spl_object_id') ? (string) spl_object_id($pdo) : 'default';
        if (!empty($done[$key])) {
            return;
        }
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS exam_duty_plans (
                id INT AUTO_INCREMENT PRIMARY KEY,
                session_id INT NOT NULL,
                branch_id INT NULL DEFAULT NULL,
                term_id INT NOT NULL,
                part_id INT NOT NULL DEFAULT 0,
                exam_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                room_no VARCHAR(80) NOT NULL,
                class_id INT NULL DEFAULT NULL,
                subject_id INT NULL DEFAULT NULL,
                employee_id INT NOT NULL,
                duty_role VARCHAR(60) NOT NULL DEFAULT 'Invigilator',
                remarks VARCHAR(255) NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Active',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_session_term (session_id, term_id),
                KEY idx_emp_date (employee_id, exam_date),
                KEY idx_date_room (exam_date, room_no)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $done[$key] = true;
    }
}

if (!function_exists('edp_find_conflict')) {
    /**
     * Detect overlapping active duty slot for the same teacher on the same date.
     */
    function edp_find_conflict(
        PDO $pdo,
        int $employee_id,
        string $exam_date,
        string $start_time,
        string $end_time,
        int $exclude_id = 0
    ): ?array {
        if ($employee_id <= 0 || $exam_date === '' || $start_time === '' || $end_time === '') {
            return null;
        }
        edp_ensure_schema($pdo);
        $sql = "SELECT id, room_no, start_time, end_time, duty_role
                FROM exam_duty_plans
                WHERE employee_id = ?
                  AND exam_date = ?
                  AND status = 'Active'
                  AND id != ?
                  AND start_time < ?
                  AND end_time > ?
                LIMIT 1";
        $st = $pdo->prepare($sql);
        $st->execute([$employee_id, $exam_date, $exclude_id, $end_time, $start_time]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}

if (!function_exists('edp_fmt_time')) {
    /**
     * Format TIME (HH:MM:SS) to clean 12-hour label.
     */
    function edp_fmt_time(?string $t): string
    {
        $raw = trim((string) ($t ?? ''));
        if ($raw === '') {
            return '—';
        }
        $ts = strtotime($raw);
        return $ts !== false ? date('h:i A', $ts) : $raw;
    }
}

if (!function_exists('edp_teacher_exam_routine')) {
    /**
     * Load a teacher's assigned subject exam schedule across subject assignments,
     * active routines, and class teacher assignments.
     */
    function edp_teacher_exam_routine(PDO $pdo, int $session_id, int $employee_id = 0, int $term_id = 0): array
    {
        try {
            if ($employee_id > 0) {
                require_once __DIR__ . '/teacher_assignment_helpers.php';
                $allowedMap = erp_teacher_allowed_map($pdo, $employee_id);
                if (!$allowedMap) {
                    return [];
                }
                $empRow = null;
                try {
                    $eSt = $pdo->prepare("SELECT e.id, e.name, COALESCE(d.title, '') AS designation FROM employees e LEFT JOIN designations d ON d.id = e.designation_id WHERE e.id = ? LIMIT 1");
                    $eSt->execute([$employee_id]);
                    $empRow = $eSt->fetch(PDO::FETCH_ASSOC) ?: null;
                } catch (Throwable $eEmp) {
                }
                $where = ["er.status = 'Active'", 'er.session_id = ?'];
                $params = [$session_id];
                if ($term_id > 0) {
                    $where[] = 'er.term_id = ?';
                    $params[] = $term_id;
                }
                $allowedClasses = array_map('intval', array_keys($allowedMap));
                $inC = implode(',', array_fill(0, count($allowedClasses), '?'));
                $where[] = "er.class_id IN ($inC)";
                $params = array_merge($params, $allowedClasses);
                $sql = "SELECT er.class_id, er.subject_id, er.exam_date, er.start_time, er.end_time,
                               c.class_name, sh.shift_name, sec.section_name,
                               t.term_name, p.part_name, sub.subject_name, sub.subject_code
                        FROM exam_routines er
                        LEFT JOIN academic_classes c ON c.id = er.class_id
                        LEFT JOIN academic_shifts sh ON sh.id = er.shift_id
                        LEFT JOIN academic_sections sec ON sec.id = er.section_id
                        LEFT JOIN exam_terms t ON t.id = er.term_id
                        LEFT JOIN exam_parts p ON p.id = er.part_id
                        LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                        WHERE " . implode(' AND ', $where) . "
                        ORDER BY er.exam_date ASC, er.start_time ASC, c.`rank` ASC";
                $st = $pdo->prepare($sql);
                $st->execute($params);
                $out = [];
                foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $cid = (int) ($r['class_id'] ?? 0);
                    $sid = (int) ($r['subject_id'] ?? 0);
                    if (!isset($allowedMap[$cid][$sid])) {
                        continue;
                    }
                    $r['employee_id'] = $employee_id;
                    $r['teacher_name'] = (string) ($empRow['name'] ?? '');
                    $r['designation'] = (string) ($empRow['designation'] ?? '');
                    $out[] = $r;
                }
                return $out;
            }

            $where = ["er.status = 'Active'", 'er.session_id = ?'];
            $params = [$session_id];
            if ($term_id > 0) {
                $where[] = 'er.term_id = ?';
                $params[] = $term_id;
            }
            $sql = "SELECT er.exam_date, er.start_time, er.end_time,
                           c.class_name, sh.shift_name, sec.section_name,
                           t.term_name, p.part_name, sub.subject_name, sub.subject_code,
                           emp.id AS employee_id, emp.name AS teacher_name, COALESCE(des.title, '') AS designation
                    FROM exam_routines er
                    INNER JOIN teacher_subject_assignments tsa
                        ON tsa.class_id = er.class_id AND tsa.subject_id = er.subject_id
                    INNER JOIN employees emp ON emp.id = tsa.employee_id
                    LEFT JOIN designations des ON des.id = emp.designation_id
                    LEFT JOIN academic_classes c ON c.id = er.class_id
                    LEFT JOIN academic_shifts sh ON sh.id = er.shift_id
                    LEFT JOIN academic_sections sec ON sec.id = er.section_id
                    LEFT JOIN exam_terms t ON t.id = er.term_id
                    LEFT JOIN exam_parts p ON p.id = er.part_id
                    LEFT JOIN academic_subjects sub ON sub.id = er.subject_id
                    WHERE " . implode(' AND ', $where) . "
                    ORDER BY er.exam_date ASC, er.start_time ASC, emp.name ASC, c.`rank` ASC";
            $st = $pdo->prepare($sql);
            $st->execute($params);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return [];
        }
    }
}
