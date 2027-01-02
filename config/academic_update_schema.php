<?php
/** Additive academic & student admission schema for existing schools and fresh isolated demo pools. */
require_once __DIR__ . '/subject_rank.php';
require_once __DIR__ . '/subject_religion.php';
require_once __DIR__ . '/academic_calendar_helpers.php';
require_once __DIR__ . '/student_schema_helpers.php';
require_once __DIR__ . '/book_distribution_helpers.php';
require_once __DIR__ . '/transfer_certificate_helpers.php';
require_once __DIR__ . '/leave_application_helpers.php';
require_once __DIR__ . '/sms.php';
function erp_academic_update_schema(PDO $pdo): void
{
    subject_rank_ensure($pdo);
    sr_ensure($pdo);
    acal_ensure_tables($pdo);
    erp_student_admission_schema_ensure($pdo);
    bds_ensure_schema($pdo, true);
    try { tc_records_ensure_schema($pdo); } catch (Throwable $e) { error_log('[academic_update_schema] tc_records skipped: ' . $e->getMessage()); }
    try { la_ensure_schema($pdo); } catch (Throwable $e) { error_log('[academic_update_schema] la_schema skipped: ' . $e->getMessage()); }
    try { sms_ensure_schema($pdo); } catch (Throwable $e) { error_log('[academic_update_schema] sms_schema skipped: ' . $e->getMessage()); }
    foreach (['sort_order', 'religion'] as $column) {
        $q = $pdo->prepare("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='academic_subjects' AND COLUMN_NAME=?");
        $q->execute([$column]);
        if (!$q->fetchColumn()) { throw new RuntimeException('Academic schema migration is incomplete.'); }
    }
    foreach (['student_book_distributions', 'class_book_set_configs'] as $tbl) {
        $tq = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?");
        $tq->execute([$tbl]);
        if (!$tq->fetchColumn()) { throw new RuntimeException("Book distribution table migration incomplete: {$tbl}"); }
    }
}
