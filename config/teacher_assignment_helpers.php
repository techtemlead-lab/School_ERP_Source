<?php
declare(strict_types=1);

/**
 * config/teacher_assignment_helpers.php
 * -----------------------------------------------------------
 * Single source of truth for resolving a teacher's allowed (class_id, subject_id)
 * permissions across both PC Web (admin/teacher portals) and Mobile/Desktop REST API.
 *
 * Unions 3 independent sources (each guarded so a missing table never breaks access):
 *   1. teacher_subject_assignments (explicit subject assignments)
 *   2. routines (active class routines, resolving nullable r.class_id via section/subject)
 *   3. class_teachers (class teacher gets all active subjects of their assigned class)
 */

if (!function_exists('erp_teacher_allowed_map')) {
    /**
     * @return array<int, array<int, true>> [class_id => [subject_id => true]]
     */
    function erp_teacher_allowed_map(PDO $pdo, int $teacherId): array
    {
        if ($teacherId <= 0) {
            return [];
        }
        $map = [];

        // 1. Explicit subject assignments
        try {
            $st = $pdo->prepare('SELECT class_id, subject_id FROM teacher_subject_assignments WHERE employee_id = ?');
            $st->execute([$teacherId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cid = (int) ($r['class_id'] ?? 0);
                $sid = (int) ($r['subject_id'] ?? 0);
                if ($cid > 0 && $sid > 0) {
                    $map[$cid][$sid] = true;
                }
            }
        } catch (Throwable $e) {
        }

        // 2. Active routines (resolve nullable r.class_id via academic_sections / academic_subjects)
        try {
            $st = $pdo->prepare(
                "SELECT COALESCE(r.class_id, sec.class_id, sub.class_id) AS class_id, r.subject_id
                 FROM routines r
                 LEFT JOIN academic_sections sec ON sec.id = r.section_id
                 LEFT JOIN academic_subjects sub ON sub.id = r.subject_id
                 WHERE r.teacher_id = ? AND r.status = 'Active' AND r.subject_id > 0"
            );
            $st->execute([$teacherId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cid = (int) ($r['class_id'] ?? 0);
                $sid = (int) ($r['subject_id'] ?? 0);
                if ($cid > 0 && $sid > 0) {
                    $map[$cid][$sid] = true;
                }
            }
        } catch (Throwable $e) {
        }

        // 3. Class Teachers -> all active subjects of their assigned class(es)
        try {
            $st = $pdo->prepare(
                "SELECT ct.class_id, sub.id AS subject_id
                 FROM class_teachers ct
                 JOIN academic_subjects sub ON sub.class_id = ct.class_id
                 WHERE ct.employee_id = ? AND (sub.status IS NULL OR sub.status = 'Active')"
            );
            $st->execute([$teacherId]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $cid = (int) ($r['class_id'] ?? 0);
                $sid = (int) ($r['subject_id'] ?? 0);
                if ($cid > 0 && $sid > 0) {
                    $map[$cid][$sid] = true;
                }
            }
        } catch (Throwable $e) {
        }

        return $map;
    }
}

if (!function_exists('erp_teacher_allowed_class_subjects_list')) {
    /**
     * @return array<int, int[]> [class_id => [subject_id, ...]]
     */
    function erp_teacher_allowed_class_subjects_list(PDO $pdo, int $teacherId): array
    {
        $map = erp_teacher_allowed_map($pdo, $teacherId);
        $out = [];
        foreach ($map as $cid => $subMap) {
            $out[(int) $cid] = array_map('intval', array_keys($subMap));
        }
        return $out;
    }
}

if (!function_exists('erp_teacher_allowed_pairs')) {
    /**
     * @return array<int, array{class_id:int, subject_id:int}>
     */
    function erp_teacher_allowed_pairs(PDO $pdo, int $teacherId): array
    {
        $map = erp_teacher_allowed_map($pdo, $teacherId);
        $out = [];
        foreach ($map as $cid => $subMap) {
            foreach (array_keys($subMap) as $sid) {
                $out[] = ['class_id' => (int) $cid, 'subject_id' => (int) $sid];
            }
        }
        return $out;
    }
}
