<?php
// admin/admissions.php - Admission Requests (Legacy admissions table + Modern Pending Students, branch-isolated & RBAC-guarded)
require_once __DIR__ . '/../config/school_policy.php';
if (!sp_module_enabled('admission')) {
    echo '<div class="alert alert-warning">Admission মডিউলটি বর্তমানে সক্রিয় নয়।</div>';
    return;
}
if (function_exists('perm_require_page')) {
    perm_require_page($pdo, 'admissions');
} elseif (function_exists('perm_page_allowed') && !perm_page_allowed($pdo, 'admissions')) {
    include __DIR__ . '/access_denied.php';
    return;
}

$adm_can_add    = function_exists('perm_can_add') ? perm_can_add($pdo, 'admissions') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admissions', 'add'));
$adm_can_edit   = function_exists('perm_can_edit') ? perm_can_edit($pdo, 'admissions') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admissions', 'edit'));
$adm_can_delete = function_exists('perm_can_delete') ? perm_can_delete($pdo, 'admissions') : (!function_exists('perm_action_allowed') || perm_action_allowed($pdo, 'admissions', 'delete'));

$admissions_msg = $_SESSION['admissions_msg'] ?? '';
$admissions_err = $_SESSION['admissions_err'] ?? '';
unset($_SESSION['admissions_msg'], $_SESSION['admissions_err']);

// Check whether legacy `admissions` table exists
$has_admissions_table = (bool) $pdo->query("SHOW TABLES LIKE 'admissions'")->fetchColumn();
if ($has_admissions_table) {
    branch_ensure_column($pdo, 'admissions');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admission_action'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['admissions_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $action = (string) ($_POST['admission_action'] ?? '');
        $source = (string) ($_POST['source'] ?? 'admissions');
        $id = (int) ($_POST['id'] ?? 0);

        if ($id > 0 && in_array($action, ['reject', 'delete'], true)) {
            if ($action === 'reject' && !$adm_can_edit) {
                $_SESSION['admissions_err'] = 'আপনার Reject করার অনুমতি নেই।';
            } elseif ($action === 'delete' && !$adm_can_delete) {
                $_SESSION['admissions_err'] = 'আপনার Delete করার অনুমতি নেই।';
            } elseif ($source === 'students') {
                [$bf_sql, $bf_params] = branch_sql_and('branch_id');
                $chk = $pdo->prepare("SELECT name_en FROM students WHERE id = ? AND status = 'Pending'{$bf_sql} LIMIT 1");
                $chk->execute(array_merge([$id], $bf_params));
                $stu_name = $chk->fetchColumn();
                if ($stu_name === false) {
                    $_SESSION['admissions_err'] = 'আবেদনটি আপনার Branch-এ পাওয়া যায়নি।';
                } elseif ($action === 'reject') {
                    $upd = $pdo->prepare("UPDATE students SET admission_result = 'Rejected' WHERE id = ? AND status = 'Pending'{$bf_sql}");
                    $upd->execute(array_merge([$id], $bf_params));
                    sec_log_activity($pdo, 'Admission', 'Update', "আবেদন Reject করা হয়েছে: {$stu_name} (#$id)");
                    $_SESSION['admissions_msg'] = "আবেদন #$id Reject করা হয়েছে।";
                } else {
                    $del = $pdo->prepare("DELETE FROM students WHERE id = ? AND status = 'Pending'{$bf_sql}");
                    $del->execute(array_merge([$id], $bf_params));
                    sec_log_activity($pdo, 'Admission', 'Delete', "আবেদন মুছে ফেলা হয়েছে: {$stu_name} (#$id)");
                    $_SESSION['admissions_msg'] = "আবেদন #$id মুছে ফেলা হয়েছে।";
                }
            } elseif ($has_admissions_table) {
                [$bf_sql, $bf_params] = branch_sql_and('branch_id');
                $name_stmt = $pdo->prepare("SELECT student_name_bn FROM admissions WHERE id = ?{$bf_sql} LIMIT 1");
                $name_stmt->execute(array_merge([$id], $bf_params));
                $admission_name = $name_stmt->fetchColumn();

                if ($admission_name === false) {
                    $_SESSION['admissions_err'] = 'আবেদনটি আপনার Branch-এ পাওয়া যায়নি।';
                } elseif ($action === 'reject') {
                    $stmt = $pdo->prepare("UPDATE admissions SET status = 'Rejected' WHERE id = ?{$bf_sql}");
                    $stmt->execute(array_merge([$id], $bf_params));
                    sec_log_activity($pdo, 'Admission', 'Update', "আবেদন Reject করা হয়েছে: " . ($admission_name ?: "#$id") . " (#$id)");
                    $_SESSION['admissions_msg'] = "আবেদন #$id Reject করা হয়েছে।";
                } else {
                    $stmt = $pdo->prepare("DELETE FROM admissions WHERE id = ?{$bf_sql}");
                    $stmt->execute(array_merge([$id], $bf_params));
                    sec_log_activity($pdo, 'Admission', 'Delete', "আবেদন মুছে ফেলা হয়েছে: " . ($admission_name ?: "#$id") . " (#$id)");
                    $_SESSION['admissions_msg'] = "আবেদন #$id মুছে ফেলা হয়েছে।";
                }
            }
        }
    }
    $sf = (string) ($_POST['status_filter'] ?? '');
    header("Location: index.php?page=admissions" . ($sf !== '' ? '&status=' . urlencode($sf) : ''));
    exit();
}

// Enrolled map scoped by branch
$enrolled_map = [];
$enr_w = ["admission_id IS NOT NULL"];
$enr_p = [];
branch_apply_filter($enr_w, $enr_p, 'branch_id');
$enr_stmt = $pdo->prepare("SELECT id, admission_id FROM students WHERE " . implode(' AND ', $enr_w));
$enr_stmt->execute($enr_p);
foreach ($enr_stmt->fetchAll() as $er) {
    $enrolled_map[(int) $er['admission_id']] = (int) $er['id'];
}

$all_statuses = ['Pending', 'Approved', 'Exam Scheduled', 'Result Published', 'Merit List', 'Waiting List', 'Selected', 'Waitlisted', 'Admitted', 'Rejected'];
$status_filter = $_GET['status'] ?? '';
if (!in_array($status_filter, $all_statuses, true)) {
    $status_filter = '';
}

$rows = [];
if ($has_admissions_table) {
    $adm_w = [];
    $adm_p = [];
    branch_apply_filter($adm_w, $adm_p, 'branch_id');
    if ($status_filter !== '') {
        $adm_w[] = 'status = ?';
        $adm_p[] = $status_filter;
    }
    $sql = "SELECT * FROM admissions" . ($adm_w ? ' WHERE ' . implode(' AND ', $adm_w) : '') . " ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($adm_p);
    foreach ($stmt->fetchAll() as $r) {
        $r['_source'] = 'admissions';
        $rows[] = $r;
    }
}

// Also fetch modern pending applicants from `students` table (status = 'Pending') scoped by branch
$stu_w = ["s.status = 'Pending'"];
$stu_p = [];
branch_apply_filter($stu_w, $stu_p, 's.branch_id');
if ($status_filter !== '') {
    if ($status_filter === 'Pending') {
        $stu_w[] = "(s.admission_result IS NULL OR s.admission_result = '')";
    } else {
        $stu_w[] = "s.admission_result = ?";
        $stu_p[] = $status_filter;
    }
}
$stu_sql = "SELECT s.id, s.student_id, s.name_bn, s.name_en, s.roll_no, s.test_marks, s.admission_result, s.guardian_phone, s.mobile,
                   c.class_name, g.group_name
            FROM students s
            LEFT JOIN academic_classes c ON c.id = s.class_id
            LEFT JOIN academic_groups g ON g.id = s.group_id
            WHERE " . implode(' AND ', $stu_w) . "
            ORDER BY s.id DESC";
$stu_stmt = $pdo->prepare($stu_sql);
$stu_stmt->execute($stu_p);
foreach ($stu_stmt->fetchAll() as $sr) {
    $rows[] = [
        '_source'         => 'students',
        'id'              => (int) $sr['id'],
        'student_id'      => $sr['student_id'],
        'student_name_bn' => $sr['name_bn'] ?: $sr['name_en'],
        'student_name_en' => $sr['name_en'],
        'apply_class'     => $sr['class_name'] ?? '-',
        'apply_group'     => $sr['group_name'] ?? '',
        'exam_roll'       => $sr['roll_no'] ?? '',
        'exam_marks'      => $sr['test_marks'],
        'merit_rank'      => null,
        'guardian_phone'  => $sr['guardian_phone'] ?: ($sr['mobile'] ?? ''),
        'status'          => $sr['admission_result'] ?: 'Pending',
    ];
}

$badge_colors = [
    'Pending'          => 'bg-warning text-dark',
    'Approved'         => 'bg-success',
    'Exam Scheduled'   => 'bg-info text-dark',
    'Result Published' => 'bg-primary',
    'Merit List'       => 'bg-success',
    'Selected'         => 'bg-success',
    'Waiting List'     => 'bg-secondary',
    'Waitlisted'       => 'bg-warning text-dark',
    'Admitted'         => 'bg-success',
    'Rejected'         => 'bg-danger',
];
?>

<div class="card-custom mb-3">
    <div class="d-flex flex-wrap gap-2">
        <a href="index.php?page=admission_settings" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-sliders"></i> Admission Settings</a>
        <a href="index.php?page=admission_applicants" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-list-check"></i> Applied Student List</a>
        <a href="index.php?page=admission_mark_entry" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-pen-to-square"></i> Admission Mark Entry</a>
        <a href="index.php?page=admission_publish" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-ranking-star"></i> Result / Merit Publish</a>
    </div>
</div>

<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">
        <h4 class="fw-bold text-dark mb-0"><i class="fa-solid fa-users-rectangle"></i> All Student Admission Requests</h4>
        <form method="GET" action="index.php" class="d-flex align-items-center gap-2">
            <input type="hidden" name="page" value="admissions">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">-- সব স্ট্যাটাস --</option>
                <?php foreach ($all_statuses as $st): ?>
                    <option value="<?php echo htmlspecialchars($st); ?>" <?php echo $status_filter === $st ? 'selected' : ''; ?>><?php echo htmlspecialchars($st); ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($admissions_msg): ?>
        <div class="alert alert-success py-2"><?php echo htmlspecialchars($admissions_msg); ?></div>
    <?php endif; ?>
    <?php if ($admissions_err): ?>
        <div class="alert alert-danger py-2"><?php echo htmlspecialchars($admissions_err); ?></div>
    <?php endif; ?>

    <div class="table-responsive">
        <table class="table table-hover align-middle">
            <thead class="table-dark">
                <tr><th>ID</th><th>Student Name</th><th>Class &amp; Group</th><th>Exam Roll</th><th>Marks</th><th>Mobile</th><th>Status</th><th class="text-end">Action</th></tr>
            </thead>
            <tbody>
                <?php
                if ($rows) {
                    foreach ($rows as $row) {
                        $status = (string) ($row['status'] ?? 'Pending');
                        $badge_class = $badge_colors[$status] ?? 'bg-secondary';
                        $status_badge = '<span class="badge ' . $badge_class . '">' . htmlspecialchars($status) . '</span>';

                        $id = (int) $row['id'];
                        $source = (string) ($row['_source'] ?? 'admissions');
                        $csrf = htmlspecialchars(csrf_token());
                        $already_enrolled = ($source === 'admissions') ? ($enrolled_map[$id] ?? null) : null;

                        $enroll_btn = '';
                        if ($source === 'students') {
                            $enroll_btn = "<a href='index.php?page=admission_applicants&view=details&id={$id}' class='btn btn-outline-secondary btn-sm' title='View'><i class=\"fa-solid fa-eye\"></i></a> ";
                            if ($adm_can_edit) {
                                $enroll_btn .= "<a href='index.php?page=student_admission&view=edit&id={$id}&from=applicants' class='btn btn-info btn-sm text-white' title='Edit'><i class=\"fa-solid fa-pen\"></i> Edit</a>";
                            }
                        } elseif ($already_enrolled) {
                            $enroll_btn = "<a href='index.php?page=student_admission&view=edit&id={$already_enrolled}' class='btn btn-outline-secondary btn-sm' title='View'><i class=\"fa-solid fa-eye\"></i></a>";
                            if ($adm_can_edit) {
                                $enroll_btn .= " <a href='index.php?page=student_admission&view=edit&id={$already_enrolled}' class='btn btn-info btn-sm text-white' title='Edit'><i class=\"fa-solid fa-pen\"></i> Edit</a>";
                            }
                        } elseif (in_array($status, ['Merit List', 'Waiting List', 'Approved'], true) && $adm_can_add) {
                            $enroll_btn = "<a href='index.php?page=student_admission&view=add&from_admission={$id}' class='btn btn-success btn-sm'>Enroll</a>";
                        }

                        $exam_roll = $row['exam_roll'] ?? '';
                        $exam_marks = $row['exam_marks'] ?? null;
                        $merit_rank = $row['merit_rank'] ?? null;

                        $roll_cell = $exam_roll !== '' ? htmlspecialchars((string) $exam_roll) : '<span class="text-muted">-</span>';
                        $marks_cell = $exam_marks !== null ? htmlspecialchars((string) $exam_marks) . ($merit_rank ? ' <small class="text-muted">(Rank ' . (int) $merit_rank . ')</small>' : '') : '<span class="text-muted">-</span>';

                        $display_id = $source === 'students' ? htmlspecialchars((string) ($row['student_id'] ?: "#{$id}")) : "#{$id}";

                        echo "<tr>
                            <td>{$display_id}</td>
                            <td><strong>" . htmlspecialchars((string) ($row['student_name_bn'] ?? '')) . "</strong><br><small class='text-muted'>" . htmlspecialchars((string) ($row['student_name_en'] ?? '')) . "</small></td>
                            <td>" . htmlspecialchars((string) ($row['apply_class'] ?? '-')) . "<br><small class='text-muted'>" . htmlspecialchars((string) ($row['apply_group'] ?? '')) . "</small></td>
                            <td>{$roll_cell}</td>
                            <td>{$marks_cell}</td>
                            <td>" . htmlspecialchars((string) ($row['guardian_phone'] ?? '')) . "</td>
                            <td>{$status_badge}</td>
                            <td class='text-end text-nowrap'>
                                {$enroll_btn}";
                        if ($adm_can_edit || $adm_can_delete) {
                            echo "<form method='POST' action='index.php?page=admissions' class='d-inline ms-1' onsubmit=\"return confirm('আপনি কি নিশ্চিত?');\">
                                <input type='hidden' name='csrf_token' value='{$csrf}'>
                                <input type='hidden' name='id' value='{$id}'>
                                <input type='hidden' name='source' value='" . htmlspecialchars($source) . "'>
                                <input type='hidden' name='status_filter' value='" . htmlspecialchars($status_filter) . "'>";
                            if ($adm_can_edit) {
                                echo "<button type='submit' name='admission_action' value='reject' class='btn btn-warning btn-sm text-dark me-1'>Reject</button>";
                            }
                            if ($adm_can_delete) {
                                echo "<button type='submit' name='admission_action' value='delete' class='btn btn-danger btn-sm'>Delete</button>";
                            }
                            echo "</form>";
                        }
                        echo "</td>
                        </tr>";
                    }
                } else {
                    echo "<tr><td colspan='8' class='text-center text-muted py-4'>No data found</td></tr>";
                }
                ?>
            </tbody>
        </table>
    </div>
</div>
