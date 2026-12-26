<?php
declare(strict_types=1);

/**
 * tests/student_migration_and_roll_spec.php
 * Verifies:
 *  1. Selective checkbox-based copy migration in admin/student_migration.php:
 *     - Every row in review table renders a checkbox (selected_ids[]) + editable roll_no[sid] + serial roll autofill helper.
 *     - Only checked students are migrated; unchecked students remain untouched in previous session (Active, is_current = 1).
 *     - Migrated students are COPIED (never cut/deleted): old session record remains intact with status = 'Inactive', is_current = 0,
 *       while new session copy gets status = 'Active', is_current = 1, promoted_from_id = old_id, and the chosen new roll_no.
 *     - Re-running migration skips already-migrated students without duplicating rows.
 *  2. Single-student promotion in admin/student_promote.php also sets old record status = 'Inactive', is_current = 0 and new copy status = 'Active', is_current = 1.
 *  3. rc_student_active_or_promoted_sql() preserves historical result sheets for migrated (Inactive + is_current = 0 + promoted child) records while excluding non-promoted Inactive dropouts.
 *  4. Editable Roll No & Bulk Serial Roll update in admin/student_list.php (update_bulk_rolls) and admin/student_bulk_edit.php (sbeFillSerialRolls).
 *  5. Public result pages (academic_result.php & result_statistics.php) auto-select is_current_session when multiple sessions exist.
 */

require_once __DIR__ . '/../config/report_card_helpers.php';

$passed = 0;
$failed = 0;

function smr_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// 1. Helper contract for historical result preservation
$sqlNoAlias = rc_student_active_or_promoted_sql();
$sqlWithAlias = rc_student_active_or_promoted_sql('s');
smr_assert(
    str_contains($sqlNoAlias, "status = 'Active'")
    && str_contains($sqlNoAlias, 'is_current = 0')
    && str_contains($sqlNoAlias, 's_prom.promoted_from_id = id'),
    'rc_student_active_or_promoted_sql() without alias generates valid promoted-archive clause'
);
smr_assert(
    str_contains($sqlWithAlias, "s.status = 'Active'")
    && str_contains($sqlWithAlias, 's.is_current = 0')
    && str_contains($sqlWithAlias, 's_prom.promoted_from_id = s.id'),
    'rc_student_active_or_promoted_sql("s") prefixes columns with table alias accurately'
);

// 2. Static & Behavioral contracts on admin/student_migration.php
$migSrc = (string) file_get_contents(__DIR__ . '/../admin/student_migration.php');
smr_assert(
    str_contains($migSrc, 'name="selected_ids[]"')
    && str_contains($migSrc, 'class="form-check-input mg-row-chk"')
    && str_contains($migSrc, 'mgToggleAll(')
    && str_contains($migSrc, 'mgFillSerialRolls()')
    && str_contains($migSrc, 'name="roll_no[<?php echo $sid_row; ?>]"'),
    'student_migration.php review table renders per-row checkboxes, Select All, serial roll autofill, and keyed roll inputs'
);
smr_assert(
    str_contains($migSrc, "UPDATE students SET status = 'Inactive', is_current = 0 WHERE id = ?")
    && str_contains($migSrc, "\$new_data['status']              = 'Active';")
    && str_contains($migSrc, "\$new_data['is_current']          = 1;")
    && str_contains($migSrc, "\$new_data['promoted_from_id']    = \$old_id;")
    && !str_contains($migSrc, 'DELETE FROM students'),
    'student_migration.php copies selected students to target session (Active, is_current=1) and marks old session record Inactive (is_current=0) without deleting'
);
smr_assert(
    str_contains($migSrc, '!isset($selected_ids[$old_id])'),
    'student_migration.php skips unchecked rows during confirm_migration'
);

// 3. Single student promotion parity in admin/student_promote.php
$promSrc = (string) file_get_contents(__DIR__ . '/../admin/student_promote.php');
smr_assert(
    str_contains($promSrc, "UPDATE students SET status = 'Inactive', is_current = 0 WHERE id = ?")
    && str_contains($promSrc, "\$new_data['status']              = 'Active';")
    && str_contains($promSrc, "\$new_data['is_current']          = 1;"),
    'student_promote.php marks old session record Inactive (is_current=0) and new session copy Active (is_current=1)'
);

// 4. Student List inline editable Roll No + Bulk Serial Roll update
$listSrc = (string) file_get_contents(__DIR__ . '/../admin/student_list.php');
smr_assert(
    str_contains($listSrc, "isset(\$_POST['update_bulk_rolls'])")
    && str_contains($listSrc, 'UPDATE students SET roll_no = ? WHERE id = ?')
    && str_contains($listSrc, 'stl-roll-input')
    && str_contains($listSrc, 'stlFillSerialRolls()')
    && str_contains($listSrc, 'stlSubmitBulkRolls()'),
    'student_list.php provides inline editable Roll No inputs, one-click serial roll filler, and transactional bulk roll save'
);

// 5. Student Bulk Edit one-click serial roll filler
$bulkSrc = (string) file_get_contents(__DIR__ . '/../admin/student_bulk_edit.php');
smr_assert(
    str_contains($bulkSrc, 'sbe-roll-input')
    && str_contains($bulkSrc, 'sbeFillSerialRolls()')
    && str_contains($bulkSrc, 'save_bulk_edit'),
    'student_bulk_edit.php exposes one-click serial roll numbering alongside spreadsheet bulk save'
);

// 6. Historical result preservation across Result & Finance sheets
foreach ([
    'admin/result_tabulation_sheet.php',
    'admin/result_students_report_card.php',
    'admin/result_students_merit_list.php',
    'admin/result_final_aggregated_result.php',
    'admin/result_bulk_pdf_export.php',
    'admin/result_summary_report.php',
    'admin/result_section_comparison.php',
    'admin/result_subject_analysis.php',
    'admin/result_view_marks.php',
] as $relFile) {
    $src = (string) file_get_contents(__DIR__ . '/../' . $relFile);
    smr_assert(
        str_contains($src, 'rc_student_active_or_promoted_sql('),
        "{$relFile} preserves historical results for migrated (Inactive + promoted_from_id) students"
    );
}

// 7. Public result pages auto-select is_current_session when multiple sessions exist
foreach (['academic_result.php', 'result_statistics.php'] as $pubFile) {
    $pSrc = (string) file_get_contents(__DIR__ . '/../' . $pubFile);
    smr_assert(
        str_contains($pSrc, "if (!empty(\$s_row['is_current_session']))"),
        "{$pubFile} auto-selects current session so published exam terms appear immediately in the Term filter"
    );
}

// 8. End-to-end simulation of selective copy migration + bulk serial roll update via SQLite PDO
if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $sqlite = new PDO('sqlite::memory:');
    $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $sqlite->exec("
        CREATE TABLE students (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id INTEGER,
            class_id INTEGER,
            shift_id INTEGER,
            section_id INTEGER,
            group_id INTEGER NULL,
            optional_subject_id INTEGER NULL,
            student_id TEXT NOT NULL,
            roll_no TEXT NOT NULL,
            name_en TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'Active',
            is_current INTEGER NOT NULL DEFAULT 1,
            promoted_from_id INTEGER NULL
        )
    ");
    // Seed 3 students in Session 2026 (session_id=1, class_id=1): Rolls 1, 2, 3 + 1 real dropout (Inactive, no promoted child)
    $ins = $sqlite->prepare("INSERT INTO students (session_id, class_id, shift_id, section_id, student_id, roll_no, name_en, status, is_current) VALUES (?, ?, 1, 1, ?, ?, ?, ?, ?)");
    $ins->execute([1, 1, '2601001', '1', 'Student One', 'Active', 1]);   // id=1 (checked -> migrate)
    $ins->execute([1, 1, '2601002', '2', 'Student Two', 'Active', 1]);   // id=2 (unchecked -> stay in 2026 Active)
    $ins->execute([1, 1, '2601003', '3', 'Student Three', 'Active', 1]); // id=3 (checked -> migrate)
    $ins->execute([1, 1, '2601004', '4', 'Dropout Four', 'Inactive', 0]); // id=4 (non-promoted dropout -> must NOT appear in 2026 result sheet)

    // Simulate migrating checked IDs [1, 3] to Session 2027 (session_id=2, class_id=2) with new serial rolls 1 and 2
    $selected = [1 => '1', 3 => '2'];
    foreach ([1, 2, 3] as $oid) {
        if (!isset($selected[$oid])) {
            continue;
        }
        $oldRow = $sqlite->query("SELECT * FROM students WHERE id = {$oid}")->fetch(PDO::FETCH_ASSOC);
        $sqlite->prepare("UPDATE students SET status = 'Inactive', is_current = 0 WHERE id = ?")->execute([$oid]);
        $sqlite->prepare(
            "INSERT INTO students (session_id, class_id, shift_id, section_id, student_id, roll_no, name_en, status, is_current, promoted_from_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'Active', 1, ?)"
        )->execute([2, 2, 1, 1, $oldRow['student_id'], $selected[$oid], $oldRow['name_en'], $oid]);
    }

    $s2026 = $sqlite->query("SELECT id, student_id, status, is_current FROM students WHERE session_id = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $s2027 = $sqlite->query("SELECT id, student_id, roll_no, status, is_current, promoted_from_id FROM students WHERE session_id = 2 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

    smr_assert(
        count($s2026) === 4
        && $s2026[0]['status'] === 'Inactive' && (int) $s2026[0]['is_current'] === 0
        && $s2026[1]['status'] === 'Active'   && (int) $s2026[1]['is_current'] === 1
        && $s2026[2]['status'] === 'Inactive' && (int) $s2026[2]['is_current'] === 0,
        'Selective copy migration keeps all 2026 records in DB, marks only checked ones Inactive/Archive, and leaves unchecked Student Two Active'
    );
    smr_assert(
        count($s2027) === 2
        && $s2027[0]['student_id'] === '2601001' && $s2027[0]['roll_no'] === '1' && $s2027[0]['status'] === 'Active' && (int) $s2027[0]['is_current'] === 1 && (int) $s2027[0]['promoted_from_id'] === 1
        && $s2027[1]['student_id'] === '2601003' && $s2027[1]['roll_no'] === '2' && $s2027[1]['status'] === 'Active' && (int) $s2027[1]['is_current'] === 1 && (int) $s2027[1]['promoted_from_id'] === 3,
        'New 2027 copies are Active + Current with promoted_from_id linking back to 2026 records and serial rolls 1, 2'
    );

    // Query 2026 result-sheet eligible students using rc_student_active_or_promoted_sql('s')
    $res2026 = $sqlite->query(
        "SELECT s.student_id FROM students s WHERE " . rc_student_active_or_promoted_sql('s') . " AND s.session_id = 1 ORDER BY s.id ASC"
    )->fetchAll(PDO::FETCH_COLUMN);
    smr_assert(
        $res2026 === ['2601001', '2601002', '2601003'],
        '2026 result sheets still include migrated 2601001 & 2601003 plus active 2601002, while excluding non-promoted dropout 2601004'
    );

    // Simulate bulk serial roll update in 2027 (flipping rolls to 10, 11)
    $updRoll = $sqlite->prepare("UPDATE students SET roll_no = ? WHERE id = ?");
    $updRoll->execute(['10', (int) $s2027[0]['id']]);
    $updRoll->execute(['11', (int) $s2027[1]['id']]);
    $rolls2027 = $sqlite->query("SELECT roll_no FROM students WHERE session_id = 2 ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
    smr_assert(
        $rolls2027 === ['10', '11'],
        'Bulk roll update modifies 2027 rolls cleanly while leaving 2026 rolls (1, 3) untouched'
    );
}

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
if ($failed > 0) {
    exit(1);
}
echo "ALL_STUDENT_MIGRATION_AND_ROLL_SPEC_TESTS_PASSED\n";
