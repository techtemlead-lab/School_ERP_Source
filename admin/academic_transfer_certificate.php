<?php
// admin/academic_transfer_certificate.php - Academic Module > Transfer Certificate (TC)
// একক শিক্ষার্থীর (Single-Student Only, No Bulk) ১৮-পয়েন্ট অফিশিয়াল ট্রান্সফার সার্টিফিকেট তৈরি,
// প্রতিটি তথ্য এডিট ও সেভ করে প্রিন্ট করা এবং টিসি প্রাপ্ত সকল শিক্ষার্থীর সংরক্ষিত তালিকা (Issued TC List)।

if (
    !isset($pdo)
    || empty($_SESSION['admin_logged'])
    || !function_exists('perm_page_allowed')
    || (!perm_page_allowed($pdo, 'academic_transfer_certificate') && !perm_page_allowed($pdo, 'print_transfer_certificate'))
) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . '/../config/transfer_certificate_helpers.php';
tc_records_ensure_schema($pdo);

$atc_perm_key = perm_page_allowed($pdo, 'academic_transfer_certificate')
    ? 'academic_transfer_certificate'
    : 'print_transfer_certificate';
$atc_can_add    = perm_can_add($pdo, $atc_perm_key) || perm_can_edit($pdo, $atc_perm_key);
$atc_can_edit   = perm_can_edit($pdo, $atc_perm_key);
$atc_can_delete = perm_can_delete($pdo, $atc_perm_key);

$atc_msg = $_SESSION['atc_msg'] ?? '';
$atc_err = $_SESSION['atc_err'] ?? '';
unset($_SESSION['atc_msg'], $_SESSION['atc_err']);

// Load institute & branch metadata
try {
    $atc_inst_cols = $pdo->query("SHOW COLUMNS FROM institute_settings")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('website', $atc_inst_cols, true)) {
        $pdo->exec("ALTER TABLE institute_settings ADD COLUMN website VARCHAR(150) NULL");
    }
} catch (Throwable $e) {
}

$inst = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$logo_src = dt_logo_src($inst['logo_path'] ?? '', '../');

$cur_bid = branch_current_id();
if ($cur_bid !== null) {
    $bst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bst->execute([$cur_bid]);
    $branch = $bst->fetch(PDO::FETCH_ASSOC) ?: null;
} else {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC) ?: null;
}
$hdr_defaults = tc_default_header_meta($inst, $branch);

// -------------------------------------------------------------------------
// POST Handlers: Save / Update Single TC & Delete Issued TC
// -------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $_SESSION['atc_err'] = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
        header('Location: index.php?page=academic_transfer_certificate');
        exit();
    }

    // 1. Delete an issued TC record
    if (isset($_POST['delete_tc'])) {
        if (!$atc_can_delete) {
            $_SESSION['atc_err'] = 'আপনার টিসি রেকর্ড মুছে ফেলার অনুমতি নেই।';
            header('Location: index.php?page=academic_transfer_certificate');
            exit();
        }
        $del_id = (int) ($_POST['id'] ?? 0);
        $dw = ['id = ?'];
        $dp = [$del_id];
        branch_apply_filter($dw, $dp, 'branch_id');
        $chk = $pdo->prepare("SELECT id, serial_no, student_name FROM student_transfer_certificates WHERE " . implode(' AND ', $dw) . " LIMIT 1");
        $chk->execute($dp);
        $del_row = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$del_row) {
            $_SESSION['atc_err'] = 'টিসি রেকর্ড খুঁজে পাওয়া যায়নি।';
        } else {
            $pdo->prepare("DELETE FROM student_transfer_certificates WHERE id = ?")->execute([(int) $del_row['id']]);
            sec_log_activity($pdo, 'Academic', 'Delete', "Transfer Certificate মুছে ফেলা হয়েছে: Serial #{$del_row['serial_no']} ({$del_row['student_name']})");
            $_SESSION['atc_msg'] = "Serial #{$del_row['serial_no']} ({$del_row['student_name']})-এর টিসি রেকর্ড মুছে ফেলা হয়েছে।";
        }
        header('Location: index.php?page=academic_transfer_certificate&view=list');
        exit();
    }

    // 2. Create or Update a single student's TC
    if (isset($_POST['save_tc_only']) || isset($_POST['save_and_print_tc'])) {
        $tc_id = (int) ($_POST['tc_id'] ?? 0);
        if ($tc_id > 0 && !$atc_can_edit) {
            $_SESSION['atc_err'] = 'আপনার টিসি এডিট করার অনুমতি নেই।';
            header('Location: index.php?page=academic_transfer_certificate');
            exit();
        }
        if ($tc_id === 0 && !$atc_can_add) {
            $_SESSION['atc_err'] = 'আপনার নতুন টিসি তৈরি করার অনুমতি নেই।';
            header('Location: index.php?page=academic_transfer_certificate');
            exit();
        }

        $student_row_id = (int) ($_POST['student_row_id'] ?? 0);
        $serial_no      = trim((string) ($_POST['serial_no'] ?? ''));
        $id_no          = trim((string) ($_POST['id_no'] ?? ''));
        $student_name   = trim((string) ($_POST['student_name'] ?? ''));

        if ($student_row_id <= 0 && $tc_id === 0) {
            $_SESSION['atc_err'] = 'টিসি জেনারেট করতে অবশ্যই একজন শিক্ষার্থী নির্বাচন করতে হবে (বাল্ক আকারে টিসি তৈরি হয় না)।';
            header('Location: index.php?page=academic_transfer_certificate&view=create');
            exit();
        }
        if ($student_name === '' || $serial_no === '') {
            $_SESSION['atc_err'] = 'Serial No এবং শিক্ষার্থীর নাম (1. Name of the student) খালি রাখা যাবে না।';
            $back = $tc_id > 0 ? "view=edit&id={$tc_id}" : ('view=create' . ($student_row_id > 0 ? "&student_id={$student_row_id}" : ''));
            header('Location: index.php?page=academic_transfer_certificate&' . $back);
            exit();
        }

        // Resolve student linkage & branch ownership
        $stu_meta = ['branch_id' => $cur_bid, 'session_id' => null, 'class_id' => null, 'section_id' => null];
        if ($student_row_id > 0) {
            $sw = ['id = ?'];
            $sp = [$student_row_id];
            branch_apply_filter($sw, $sp, 'branch_id');
            $st_chk = $pdo->prepare("SELECT id, branch_id, session_id, class_id, section_id, student_id FROM students WHERE " . implode(' AND ', $sw) . " LIMIT 1");
            $st_chk->execute($sp);
            $srow = $st_chk->fetch(PDO::FETCH_ASSOC);
            if (!$srow) {
                $_SESSION['atc_err'] = 'নির্বাচিত শিক্ষার্থী আপনার ব্রাঞ্চের আওতাভুক্ত নয়।';
                header('Location: index.php?page=academic_transfer_certificate&view=create');
                exit();
            }
            $stu_meta['branch_id']  = $srow['branch_id'] !== null ? (int) $srow['branch_id'] : $cur_bid;
            $stu_meta['session_id'] = $srow['session_id'] !== null ? (int) $srow['session_id'] : null;
            $stu_meta['class_id']   = $srow['class_id'] !== null ? (int) $srow['class_id'] : null;
            $stu_meta['section_id'] = $srow['section_id'] !== null ? (int) $srow['section_id'] : null;
            if ($id_no === '') {
                $id_no = (string) ($srow['student_id'] ?? '');
            }
        }

        $fields = [
            'guardian_name'         => trim((string) ($_POST['guardian_name'] ?? '')),
            'nationality'           => trim((string) ($_POST['nationality'] ?? 'Bangladeshi')) ?: 'Bangladeshi',
            'scheduled_caste_tribe' => trim((string) ($_POST['scheduled_caste_tribe'] ?? 'No')),
            'first_admission_info'  => trim((string) ($_POST['first_admission_info'] ?? '')),
            'dob_text'              => trim((string) ($_POST['dob_text'] ?? '')),
            'last_class_studied'    => trim((string) ($_POST['last_class_studied'] ?? '')),
            'last_exam_result'      => trim((string) ($_POST['last_exam_result'] ?? '')),
            'failed_info'           => trim((string) ($_POST['failed_info'] ?? 'No')),
            'dues_paid_upto'        => trim((string) ($_POST['dues_paid_upto'] ?? '')),
            'fee_concession_info'   => trim((string) ($_POST['fee_concession_info'] ?? 'No')),
            'ncc_scout_guide_info'  => trim((string) ($_POST['ncc_scout_guide_info'] ?? 'No')),
            'extracurricular_info'  => trim((string) ($_POST['extracurricular_info'] ?? '')),
            'general_conduct'       => trim((string) ($_POST['general_conduct'] ?? 'GOOD')),
            'application_date_text' => trim((string) ($_POST['application_date_text'] ?? '')),
            'issue_date_text'       => trim((string) ($_POST['issue_date_text'] ?? date('d/m/Y'))),
            'leaving_reason'        => trim((string) ($_POST['leaving_reason'] ?? '')),
            'other_remarks'         => trim((string) ($_POST['other_remarks'] ?? 'No')),
            'header_website'        => trim((string) ($_POST['header_website'] ?? '')),
            'header_phone'          => trim((string) ($_POST['header_phone'] ?? '')),
            'header_email'          => trim((string) ($_POST['header_email'] ?? '')),
            'sign_left_label'       => trim((string) ($_POST['sign_left_label'] ?? 'Prepared by')) ?: 'Prepared by',
            'sign_center_label'     => trim((string) ($_POST['sign_center_label'] ?? 'Verified by')) ?: 'Verified by',
            'sign_right_label'      => trim((string) ($_POST['sign_right_label'] ?? 'Vice Principal')) ?: 'Vice Principal',
        ];
        $issue_iso = tc_parse_dmy_to_iso($fields['issue_date_text']) ?? date('Y-m-d');
        $issued_by = (string) ($_SESSION['admin_user'] ?? ($_SESSION['username'] ?? 'Admin'));

        if ($tc_id > 0) {
            $uw = ['id = ?'];
            $up = [$tc_id];
            branch_apply_filter($uw, $up, 'branch_id');
            $ex_chk = $pdo->prepare("SELECT id, student_row_id FROM student_transfer_certificates WHERE " . implode(' AND ', $uw) . " LIMIT 1");
            $ex_chk->execute($up);
            $ex_row = $ex_chk->fetch(PDO::FETCH_ASSOC);
            if (!$ex_row) {
                $_SESSION['atc_err'] = 'আপডেট করার মতো টিসি রেকর্ড পাওয়া যায়নি।';
                header('Location: index.php?page=academic_transfer_certificate&view=list');
                exit();
            }
            if ($student_row_id <= 0) {
                $student_row_id = (int) $ex_row['student_row_id'];
            }

            $upd = $pdo->prepare(
                "UPDATE student_transfer_certificates SET
                    student_row_id = ?,
                    session_id = COALESCE(?, session_id),
                    class_id = COALESCE(?, class_id),
                    section_id = COALESCE(?, section_id),
                    serial_no = ?, id_no = ?, student_name = ?, guardian_name = ?,
                    nationality = ?, scheduled_caste_tribe = ?, first_admission_info = ?, dob_text = ?,
                    last_class_studied = ?, last_exam_result = ?, failed_info = ?, dues_paid_upto = ?,
                    fee_concession_info = ?, ncc_scout_guide_info = ?, extracurricular_info = ?, general_conduct = ?,
                    application_date_text = ?, issue_date_text = ?, issue_date_iso = ?,
                    leaving_reason = ?, other_remarks = ?,
                    header_website = ?, header_phone = ?, header_email = ?,
                    sign_left_label = ?, sign_center_label = ?, sign_right_label = ?
                 WHERE id = ?"
            );
            $upd->execute([
                $student_row_id,
                $stu_meta['session_id'], $stu_meta['class_id'], $stu_meta['section_id'],
                $serial_no, $id_no, $student_name, $fields['guardian_name'],
                $fields['nationality'], $fields['scheduled_caste_tribe'], $fields['first_admission_info'], $fields['dob_text'],
                $fields['last_class_studied'], $fields['last_exam_result'], $fields['failed_info'], $fields['dues_paid_upto'],
                $fields['fee_concession_info'], $fields['ncc_scout_guide_info'], $fields['extracurricular_info'], $fields['general_conduct'],
                $fields['application_date_text'], $fields['issue_date_text'], $issue_iso,
                $fields['leaving_reason'], $fields['other_remarks'],
                $fields['header_website'], $fields['header_phone'], $fields['header_email'],
                $fields['sign_left_label'], $fields['sign_center_label'], $fields['sign_right_label'],
                $tc_id,
            ]);
            $saved_id = $tc_id;
            sec_log_activity($pdo, 'Academic', 'Update', "Transfer Certificate আপডেট করা হয়েছে: Serial #{$serial_no} ({$student_name})");
            $_SESSION['atc_msg'] = "Transfer Certificate (Serial #{$serial_no}) সফলভাবে আপডেট ও সেভ হয়েছে।";
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO student_transfer_certificates (
                    branch_id, student_row_id, session_id, class_id, section_id,
                    serial_no, id_no, student_name, guardian_name,
                    nationality, scheduled_caste_tribe, first_admission_info, dob_text,
                    last_class_studied, last_exam_result, failed_info, dues_paid_upto,
                    fee_concession_info, ncc_scout_guide_info, extracurricular_info, general_conduct,
                    application_date_text, issue_date_text, issue_date_iso,
                    leaving_reason, other_remarks,
                    header_website, header_phone, header_email,
                    sign_left_label, sign_center_label, sign_right_label, issued_by
                 ) VALUES (
                    ?, ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?, ?,
                    ?, ?, ?,
                    ?, ?,
                    ?, ?, ?,
                    ?, ?, ?, ?
                 )"
            );
            $ins->execute([
                $stu_meta['branch_id'], $student_row_id, $stu_meta['session_id'], $stu_meta['class_id'], $stu_meta['section_id'],
                $serial_no, $id_no, $student_name, $fields['guardian_name'],
                $fields['nationality'], $fields['scheduled_caste_tribe'], $fields['first_admission_info'], $fields['dob_text'],
                $fields['last_class_studied'], $fields['last_exam_result'], $fields['failed_info'], $fields['dues_paid_upto'],
                $fields['fee_concession_info'], $fields['ncc_scout_guide_info'], $fields['extracurricular_info'], $fields['general_conduct'],
                $fields['application_date_text'], $fields['issue_date_text'], $issue_iso,
                $fields['leaving_reason'], $fields['other_remarks'],
                $fields['header_website'], $fields['header_phone'], $fields['header_email'],
                $fields['sign_left_label'], $fields['sign_center_label'], $fields['sign_right_label'], $issued_by,
            ]);
            $saved_id = (int) $pdo->lastInsertId();
            sec_log_activity($pdo, 'Academic', 'Create', "নতুন Transfer Certificate ইস্যু করা হয়েছে: Serial #{$serial_no} ({$student_name}, ID: {$id_no})");
            $_SESSION['atc_msg'] = "Transfer Certificate (Serial #{$serial_no}) সফলভাবে সেভ করা হয়েছে।";
        }

        // Optional: mark student Inactive (Archive) if admin explicitly checked mark_student_inactive
        if (!empty($_POST['mark_student_inactive']) && $student_row_id > 0) {
            $pdo->prepare("UPDATE students SET status = 'Inactive' WHERE id = ?")->execute([$student_row_id]);
        }

        if (isset($_POST['save_and_print_tc'])) {
            header('Location: index.php?page=academic_transfer_certificate&view=print&id=' . $saved_id . '&autoprint=1');
        } else {
            header('Location: index.php?page=academic_transfer_certificate&view=list');
        }
        exit();
    }
}

// -------------------------------------------------------------------------
// View Dispatcher: 'list' (Issued TC List) | 'create' | 'edit' | 'print'
// -------------------------------------------------------------------------
$view = trim((string) ($_GET['view'] ?? 'list'));
if (!in_array($view, ['list', 'create', 'edit', 'print'], true)) {
    $view = 'list';
}

// Count total issued TCs for top navigation badge
$cnt_w = ['1=1'];
$cnt_p = [];
branch_apply_filter($cnt_w, $cnt_p, 'branch_id');
$cnt_stmt = $pdo->prepare("SELECT COUNT(*) FROM student_transfer_certificates WHERE " . implode(' AND ', $cnt_w));
$cnt_stmt->execute($cnt_p);
$total_issued_count = (int) $cnt_stmt->fetchColumn();

// =========================================================================
// VIEW 1: PRINT / VIEW SINGLE SAVED TRANSFER CERTIFICATE
// =========================================================================
if ($view === 'print') {
    $print_id = (int) ($_GET['id'] ?? 0);
    $pw = ['id = ?'];
    $pp = [$print_id];
    branch_apply_filter($pw, $pp, 'branch_id');
    $pstmt = $pdo->prepare("SELECT * FROM student_transfer_certificates WHERE " . implode(' AND ', $pw) . " LIMIT 1");
    $pstmt->execute($pp);
    $tc_row = $pstmt->fetch(PDO::FETCH_ASSOC);

    if (!$tc_row) {
        echo '<div class="card-custom"><div class="alert alert-danger mb-2">নির্বাচিত Transfer Certificate খুঁজে পাওয়া যায়নি।</div>'
            . '<a href="index.php?page=academic_transfer_certificate&view=list" class="btn btn-sm btn-secondary"><i class="fa-solid fa-arrow-left me-1"></i> টিসি তালিকায় ফিরে যান</a></div>';
        return;
    }

    $autoprint = !empty($_GET['autoprint']);
    echo '<link rel="preload" href="../assets/fonts/CloisterBlack.ttf" as="font" type="font/ttf" crossorigin>';
    echo '<style>' . tc_official_certificate_css(true) . '</style>';
    ?>
    <div class="no-print card-custom mb-3 py-2 px-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <a href="index.php?page=academic_transfer_certificate&view=list" class="btn btn-sm btn-outline-secondary fw-bold">
                <i class="fa-solid fa-list-check me-1"></i> টিসি প্রাপ্তদের তালিকা (<?php echo $total_issued_count; ?>)
            </a>
            <?php if ($atc_can_add): ?>
            <a href="index.php?page=academic_transfer_certificate&view=create" class="btn btn-sm btn-outline-primary fw-bold">
                <i class="fa-solid fa-plus me-1"></i> নতুন টিসি তৈরি করুন
            </a>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <?php if ($atc_can_edit): ?>
            <a href="index.php?page=academic_transfer_certificate&view=edit&id=<?php echo (int) $tc_row['id']; ?>" class="btn btn-sm btn-warning fw-bold">
                <i class="fa-solid fa-pen-to-square me-1"></i> তথ্য এডিট করুন
            </a>
            <?php endif; ?>
            <button type="button" class="btn btn-sm btn-success fw-bold px-3" onclick="window.print()">
                <i class="fa-solid fa-print me-1"></i> Print Transfer Certificate
            </button>
        </div>
    </div>

    <?php if ($atc_msg): ?>
        <div class="no-print alert alert-success py-2 mb-3"><i class="fa-solid fa-circle-check me-1"></i><?php echo atc_e($atc_msg); ?></div>
    <?php endif; ?>

    <div class="pb-4" style="overflow-x:auto;">
        <?php echo tc_render_official_certificate_html($tc_row, $inst, $logo_src, $branch); ?>
    </div>

    <?php if ($autoprint): ?>
    <script>
        window.addEventListener('load', function () {
            var triggerPrint = function () { setTimeout(function () { window.print(); }, 250); };
            if (document.fonts && document.fonts.ready) {
                document.fonts.ready.then(triggerPrint).catch(triggerPrint);
            } else {
                triggerPrint();
            }
        });
    </script>
    <?php endif; ?>
    <?php
    return;
}

// Common dropdown lists for List & Create/Edit views
$sessions = $pdo->query("SELECT id, session_name FROM academic_sessions ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$classes  = $pdo->query("SELECT id, class_name FROM academic_classes ORDER BY rank ASC, class_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$sections = $pdo->query("SELECT id, section_name, class_id, shift_id FROM academic_sections ORDER BY section_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$shifts   = $pdo->query("SELECT id, shift_name FROM academic_shifts ORDER BY shift_name ASC")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="card-custom mb-3 py-3 px-3 no-print">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="fw-bold mb-1 text-dark">
                <i class="fa-solid fa-file-certificate text-primary me-2"></i>Transfer Certificate (TC) Management
            </h5>
            <div class="small text-muted">
                একজন একজন করে শিক্ষার্থীর সকল তথ্য যাচাই ও এডিট করে টিসি সেভ ও প্রিন্ট করুন এবং প্রদত্ত টিসির সংরক্ষিত তালিকা দেখুন।
            </div>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <a href="index.php?page=academic_transfer_certificate&view=list"
               class="btn btn-sm fw-bold <?php echo $view === 'list' ? 'btn-primary' : 'btn-outline-primary'; ?>">
                <i class="fa-solid fa-table-list me-1"></i> টিসি প্রাপ্তদের তালিকা (Issued TC List)
                <span class="badge <?php echo $view === 'list' ? 'bg-white text-primary' : 'bg-primary text-white'; ?> ms-1"><?php echo $total_issued_count; ?></span>
            </a>
            <?php if ($atc_can_add): ?>
            <a href="index.php?page=academic_transfer_certificate&view=create"
               class="btn btn-sm fw-bold <?php echo in_array($view, ['create', 'edit'], true) ? 'btn-success' : 'btn-outline-success'; ?>">
                <i class="fa-solid fa-plus me-1"></i> <?php echo $view === 'edit' ? 'টিসি এডিট মোড' : 'নতুন টিসি তৈরি করুন (Issue Single TC)'; ?>
            </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($atc_msg): ?>
    <div class="alert alert-success py-2 no-print"><i class="fa-solid fa-circle-check me-1"></i><?php echo atc_e($atc_msg); ?></div>
<?php endif; ?>
<?php if ($atc_err): ?>
    <div class="alert alert-danger py-2 no-print"><i class="fa-solid fa-triangle-exclamation me-1"></i><?php echo atc_e($atc_err); ?></div>
<?php endif; ?>

<?php
// =========================================================================
// VIEW 2: ISSUED TC LIST (যাকে যাকে টিসি দেওয়া হয়েছে তার সংরক্ষিত তালিকা)
// =========================================================================
if ($view === 'list'):
    $f_session = trim((string) ($_GET['f_session'] ?? ''));
    $f_class   = trim((string) ($_GET['f_class'] ?? ''));
    $f_from    = trim((string) ($_GET['f_from'] ?? ''));
    $f_to      = trim((string) ($_GET['f_to'] ?? ''));
    $f_q       = trim((string) ($_GET['f_q'] ?? ''));

    $lw = ['1=1'];
    $lp = [];
    branch_apply_filter($lw, $lp, 'stc.branch_id');

    if ($f_session !== '') {
        $lw[] = 'stc.session_id = ?';
        $lp[] = (int) $f_session;
    }
    if ($f_class !== '') {
        $lw[] = 'stc.class_id = ?';
        $lp[] = (int) $f_class;
    }
    if ($f_from !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_from)) {
        $lw[] = 'COALESCE(stc.issue_date_iso, DATE(stc.created_at)) >= ?';
        $lp[] = $f_from;
    }
    if ($f_to !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f_to)) {
        $lw[] = 'COALESCE(stc.issue_date_iso, DATE(stc.created_at)) <= ?';
        $lp[] = $f_to;
    }
    if ($f_q !== '') {
        $lw[] = '(stc.serial_no LIKE ? OR stc.id_no LIKE ? OR stc.student_name LIKE ? OR stc.guardian_name LIKE ? OR stc.last_class_studied LIKE ?)';
        $like = '%' . $f_q . '%';
        array_push($lp, $like, $like, $like, $like, $like);
    }

    $list_sql = "SELECT stc.*, academic_sessions.session_name, academic_classes.class_name
                 FROM student_transfer_certificates stc
                 LEFT JOIN academic_sessions ON academic_sessions.id = stc.session_id
                 LEFT JOIN academic_classes ON academic_classes.id = stc.class_id
                 WHERE " . implode(' AND ', $lw) . "
                 ORDER BY stc.id DESC
                 LIMIT 500";
    $lst = $pdo->prepare($list_sql);
    $lst->execute($lp);
    $issued_rows = $lst->fetchAll(PDO::FETCH_ASSOC);

    // Quick year & month stats
    $yr_w = ["YEAR(COALESCE(issue_date_iso, created_at)) = YEAR(CURDATE())"];
    $yr_p = [];
    branch_apply_filter($yr_w, $yr_p, 'branch_id');
    $yr_st = $pdo->prepare("SELECT COUNT(*) FROM student_transfer_certificates WHERE " . implode(' AND ', $yr_w));
    $yr_st->execute($yr_p);
    $this_year_cnt = (int) $yr_st->fetchColumn();

    $mo_w = ["YEAR(COALESCE(issue_date_iso, created_at)) = YEAR(CURDATE())", "MONTH(COALESCE(issue_date_iso, created_at)) = MONTH(CURDATE())"];
    $mo_p = [];
    branch_apply_filter($mo_w, $mo_p, 'branch_id');
    $mo_st = $pdo->prepare("SELECT COUNT(*) FROM student_transfer_certificates WHERE " . implode(' AND ', $mo_w));
    $mo_st->execute($mo_p);
    $this_month_cnt = (int) $mo_st->fetchColumn();
?>
    <div class="row g-3 mb-3 no-print">
        <div class="col-md-4">
            <div class="card-custom py-3 px-3 border-start border-4 border-primary">
                <div class="small text-muted fw-semibold">মোট প্রদত্ত টিসি (Total Issued TCs)</div>
                <div class="fs-4 fw-bold text-primary"><?php echo $total_issued_count; ?> জন</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card-custom py-3 px-3 border-start border-4 border-success">
                <div class="small text-muted fw-semibold">চলতি বছরে প্রদত্ত (<?php echo date('Y'); ?>)</div>
                <div class="fs-4 fw-bold text-success"><?php echo $this_year_cnt; ?> জন</div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card-custom py-3 px-3 border-start border-4 border-info">
                <div class="small text-muted fw-semibold">চলতি মাসে প্রদত্ত (<?php echo date('F Y'); ?>)</div>
                <div class="fs-4 fw-bold text-info"><?php echo $this_month_cnt; ?> জন</div>
            </div>
        </div>
    </div>

    <div class="card-custom mb-3 no-print">
        <form method="GET" action="index.php">
            <input type="hidden" name="page" value="academic_transfer_certificate">
            <input type="hidden" name="view" value="list">
            <div class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Session</label>
                    <select name="f_session" class="form-select form-select-sm">
                        <option value="">All Sessions</option>
                        <?php foreach ($sessions as $s): ?>
                            <option value="<?php echo (int) $s['id']; ?>" <?php echo $f_session === (string) $s['id'] ? 'selected' : ''; ?>><?php echo atc_e($s['session_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">Class</label>
                    <select name="f_class" class="form-select form-select-sm">
                        <option value="">All Classes</option>
                        <?php foreach ($classes as $c): ?>
                            <option value="<?php echo (int) $c['id']; ?>" <?php echo $f_class === (string) $c['id'] ? 'selected' : ''; ?>><?php echo atc_e($c['class_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">From Issue Date</label>
                    <input type="date" name="f_from" class="form-control form-control-sm" value="<?php echo atc_e($f_from); ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-bold mb-1">To Issue Date</label>
                    <input type="date" name="f_to" class="form-control form-control-sm" value="<?php echo atc_e($f_to); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold mb-1">Search (Serial / ID / Name)</label>
                    <input type="text" name="f_q" class="form-control form-control-sm" value="<?php echo atc_e($f_q); ?>" placeholder="Serial No, Student ID বা নাম...">
                </div>
                <div class="col-md-1 d-flex gap-1">
                    <button type="submit" class="btn btn-sm btn-primary w-100 fw-bold">Filter</button>
                </div>
            </div>
        </form>
    </div>

    <form method="POST" action="index.php?page=academic_transfer_certificate" id="atcDeleteForm" style="display:none;">
        <?php echo csrf_field(); ?>
        <input type="hidden" name="delete_tc" value="1">
        <input type="hidden" name="id" id="atcDeleteId" value="">
    </form>
    <script>
        function atcConfirmDelete(id, label) {
            if (!window.confirm(label + '-এর সংরক্ষিত টিসি রেকর্ডটি মুছে ফেলতে চান?')) return false;
            document.getElementById('atcDeleteId').value = id;
            document.getElementById('atcDeleteForm').submit();
            return false;
        }
    </script>

    <div class="card-custom">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h6 class="fw-bold mb-0">
                <i class="fa-solid fa-clipboard-check text-success me-1"></i>
                টিসি প্রাপ্ত শিক্ষার্থীদের তালিকা (Issued Transfer Certificates: <?php echo count($issued_rows); ?>)
            </h6>
            <div class="d-flex gap-2 no-print">
                <button type="button" class="btn btn-sm btn-outline-secondary fw-bold" onclick="window.print()">
                    <i class="fa-solid fa-print me-1"></i> তালিকা প্রিন্ট করুন
                </button>
                <?php if ($atc_can_add): ?>
                <a href="index.php?page=academic_transfer_certificate&view=create" class="btn btn-sm btn-success fw-bold">
                    <i class="fa-solid fa-plus me-1"></i> নতুন টিসি ইস্যু করুন
                </a>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" style="font-size:13px;">
                <thead class="table-light">
                    <tr>
                        <th style="width:46px;">SL</th>
                        <th>Serial No</th>
                        <th>ID No</th>
                        <th>Student Name</th>
                        <th>Father / Guardian</th>
                        <th>Last Class</th>
                        <th>Result</th>
                        <th>Dues Paid Up To</th>
                        <th>Issue Date</th>
                        <th>Reason for Leaving</th>
                        <th class="no-print" style="width:195px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($issued_rows): foreach ($issued_rows as $idx => $r): ?>
                        <tr>
                            <td><?php echo $idx + 1; ?></td>
                            <td><span class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace fs-6"><?php echo atc_e($r['serial_no']); ?></span></td>
                            <td class="font-monospace fw-semibold"><?php echo atc_e($r['id_no'] ?: '-'); ?></td>
                            <td class="fw-bold text-dark"><?php echo atc_e($r['student_name']); ?></td>
                            <td><?php echo atc_e($r['guardian_name'] ?: '-'); ?></td>
                            <td>
                                <?php echo atc_e($r['last_class_studied'] ?: ($r['class_name'] ?? '-')); ?>
                                <?php if (!empty($r['session_name'])): ?>
                                    <div class="text-muted" style="font-size:11px;">Session: <?php echo atc_e($r['session_name']); ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo atc_e($r['last_exam_result'] ?: '-'); ?></td>
                            <td><?php echo atc_e($r['dues_paid_upto'] ?: '-'); ?></td>
                            <td class="text-nowrap fw-semibold"><?php echo atc_e($r['issue_date_text'] ?: '-'); ?></td>
                            <td style="max-width:200px;"><div class="text-truncate" title="<?php echo atc_e($r['leaving_reason']); ?>"><?php echo atc_e($r['leaving_reason'] ?: '-'); ?></div></td>
                            <td class="text-nowrap no-print">
                                <a href="index.php?page=academic_transfer_certificate&view=print&id=<?php echo (int) $r['id']; ?>" class="btn btn-sm btn-success" title="View &amp; Print TC">
                                    <i class="fa-solid fa-print"></i> Print
                                </a>
                                <?php if ($atc_can_edit): ?>
                                <a href="index.php?page=academic_transfer_certificate&view=edit&id=<?php echo (int) $r['id']; ?>" class="btn btn-sm btn-outline-primary" title="Edit TC">
                                    <i class="fa-solid fa-pen"></i> Edit
                                </a>
                                <?php endif; ?>
                                <?php if ($atc_can_delete): ?>
                                <button type="button" class="btn btn-sm btn-outline-danger" title="Delete TC"
                                        onclick="return atcConfirmDelete(<?php echo (int) $r['id']; ?>, <?php echo atc_e(json_encode($r['student_name'] . ' (Serial #' . $r['serial_no'] . ')')); ?>);">
                                    <i class="fa-solid fa-trash"></i>
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; else: ?>
                        <tr>
                            <td colspan="11" class="text-center text-muted py-4">
                                এখনো কাউকে Transfer Certificate (TC) ইস্যু করা হয়নি। নতুন টিসি দিতে উপরের <b>"নতুন টিসি তৈরি করুন"</b> বাটনে ক্লিক করুন।
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php
// =========================================================================
// VIEW 3: CREATE / EDIT SINGLE STUDENT TRANSFER CERTIFICATE (18-POINT FORM + LIVE PREVIEW)
// =========================================================================
else:
    $edit_id = ($view === 'edit') ? (int) ($_GET['id'] ?? 0) : 0;
    $editing_row = null;
    if ($edit_id > 0) {
        $ew = ['id = ?'];
        $ep = [$edit_id];
        branch_apply_filter($ew, $ep, 'branch_id');
        $est = $pdo->prepare("SELECT * FROM student_transfer_certificates WHERE " . implode(' AND ', $ew) . " LIMIT 1");
        $est->execute($ep);
        $editing_row = $est->fetch(PDO::FETCH_ASSOC) ?: null;
        if (!$editing_row) {
            echo '<div class="card-custom"><div class="alert alert-danger mb-0">এডিট করার মতো টিসি রেকর্ড পাওয়া যায়নি।</div></div>';
            return;
        }
    }

    $preselect_stu_id = !$editing_row ? (int) ($_GET['student_id'] ?? 0) : 0;
    $prefill_stu = ($preselect_stu_id > 0) ? tc_build_student_prefill($pdo, $preselect_stu_id) : null;

    $today_dmy = date('d/m/Y');
    $form_data = [
        'tc_id'                 => $editing_row ? (int) $editing_row['id'] : 0,
        'student_row_id'        => $editing_row ? (int) $editing_row['student_row_id'] : ($prefill_stu['student_row_id'] ?? 0),
        'serial_no'             => $editing_row ? (string) $editing_row['serial_no'] : tc_next_serial_no($pdo),
        'id_no'                 => $editing_row ? (string) $editing_row['id_no'] : ($prefill_stu['id_no'] ?? ''),
        'student_name'          => $editing_row ? (string) $editing_row['student_name'] : ($prefill_stu['student_name'] ?? ''),
        'guardian_name'         => $editing_row ? (string) $editing_row['guardian_name'] : ($prefill_stu['guardian_name'] ?? ''),
        'nationality'           => $editing_row ? (string) $editing_row['nationality'] : ($prefill_stu['nationality'] ?? 'Bangladeshi'),
        'scheduled_caste_tribe' => $editing_row ? (string) $editing_row['scheduled_caste_tribe'] : 'No',
        'first_admission_info'  => $editing_row ? (string) $editing_row['first_admission_info'] : ($prefill_stu['first_admission_info'] ?? ''),
        'dob_text'              => $editing_row ? (string) $editing_row['dob_text'] : ($prefill_stu['dob_text'] ?? ''),
        'last_class_studied'    => $editing_row ? (string) $editing_row['last_class_studied'] : ($prefill_stu['last_class_studied'] ?? ''),
        'last_exam_result'      => $editing_row ? (string) $editing_row['last_exam_result'] : ($prefill_stu['last_exam_result'] ?? ''),
        'failed_info'           => $editing_row ? (string) $editing_row['failed_info'] : ($prefill_stu['failed_info'] ?? 'No'),
        'dues_paid_upto'        => $editing_row ? (string) $editing_row['dues_paid_upto'] : ($prefill_stu['dues_paid_upto'] ?? ('December ' . date('Y'))),
        'fee_concession_info'   => $editing_row ? (string) $editing_row['fee_concession_info'] : ($prefill_stu['fee_concession_info'] ?? 'No'),
        'ncc_scout_guide_info'  => $editing_row ? (string) $editing_row['ncc_scout_guide_info'] : 'No',
        'extracurricular_info'  => $editing_row ? (string) $editing_row['extracurricular_info'] : '',
        'general_conduct'       => $editing_row ? (string) $editing_row['general_conduct'] : 'GOOD',
        'application_date_text' => $editing_row ? (string) $editing_row['application_date_text'] : $today_dmy,
        'issue_date_text'       => $editing_row ? (string) $editing_row['issue_date_text'] : $today_dmy,
        'leaving_reason'        => $editing_row ? (string) $editing_row['leaving_reason'] : 'To continue studies in the next class at another institution',
        'other_remarks'         => $editing_row ? (string) $editing_row['other_remarks'] : 'No',
        'header_website'        => $editing_row && $editing_row['header_website'] !== '' ? (string) $editing_row['header_website'] : $hdr_defaults['website'],
        'header_phone'          => $editing_row && $editing_row['header_phone'] !== '' ? (string) $editing_row['header_phone'] : $hdr_defaults['phone'],
        'header_email'          => $editing_row && $editing_row['header_email'] !== '' ? (string) $editing_row['header_email'] : $hdr_defaults['email'],
        'sign_left_label'       => $editing_row ? (string) $editing_row['sign_left_label'] : 'Prepared by',
        'sign_center_label'     => $editing_row ? (string) $editing_row['sign_center_label'] : 'Verified by',
        'sign_right_label'      => $editing_row ? (string) $editing_row['sign_right_label'] : 'Vice Principal',
    ];

    // Load student directory for instant client-side search + filtering (both Active & Inactive students)
    $sw = ['1=1'];
    $sp = [];
    branch_apply_filter($sw, $sp, 'students.branch_id');
    $stu_dir_stmt = $pdo->prepare(
        "SELECT students.id, students.student_id, students.name_en, students.name_bn, students.roll_no,
                students.session_id, students.class_id, students.section_id, students.shift_id, students.status,
                academic_classes.class_name, academic_sessions.session_name, academic_sections.section_name
         FROM students
         LEFT JOIN academic_classes ON academic_classes.id = students.class_id
         LEFT JOIN academic_sessions ON academic_sessions.id = students.session_id
         LEFT JOIN academic_sections ON academic_sections.id = students.section_id
         WHERE " . implode(' AND ', $sw) . "
         ORDER BY students.is_current DESC, students.id DESC
         LIMIT 3500"
    );
    $stu_dir_stmt->execute($sp);
    $stu_directory = $stu_dir_stmt->fetchAll(PDO::FETCH_ASSOC);

    echo '<link rel="preload" href="../assets/fonts/CloisterBlack.ttf" as="font" type="font/ttf" crossorigin>';
    echo '<style>' . tc_official_certificate_css(false) . '
        .atc-preview-stage {
            background: #e2e8f0;
            border-radius: 10px;
            padding: 14px;
            overflow: hidden;
            display: flex;
            justify-content: center;
            align-items: flex-start;
        }
        .atc-preview-scaler {
            transform-origin: top center;
        }
        .atc-field-num {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 24px;
            height: 22px;
            padding: 0 6px;
            border-radius: 5px;
            background: #eff6ff;
            color: #1d4ed8;
            font-weight: 700;
            font-size: 12px;
            margin-right: 5px;
        }
    </style>';
?>

    <!-- Step 1: Single Student Picker -->
    <div class="card-custom mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
            <h6 class="fw-bold mb-0 text-primary">
                <i class="fa-solid fa-user-check me-1"></i>
                ধাপ ১: একজন শিক্ষার্থী নির্বাচন করুন (Single Student Selection — No Bulk)
            </h6>
            <span class="badge bg-warning-subtle text-dark border border-warning-subtle">
                <i class="fa-solid fa-circle-info me-1"></i>একজন সিলেক্ট করলে নিচের ১৮টি ঘর অটো-ফিল হবে এবং প্রতিটি ঘর এডিট করা যাবে
            </span>
        </div>

        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Session</label>
                <select id="atcFilterSession" class="form-select form-select-sm">
                    <option value="">All Sessions</option>
                    <?php foreach ($sessions as $s): ?>
                        <option value="<?php echo (int) $s['id']; ?>"><?php echo atc_e($s['session_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Class</label>
                <select id="atcFilterClass" class="form-select form-select-sm">
                    <option value="">All Classes</option>
                    <?php foreach ($classes as $c): ?>
                        <option value="<?php echo (int) $c['id']; ?>"><?php echo atc_e($c['class_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-bold mb-1">Section</label>
                <select id="atcFilterSection" class="form-select form-select-sm">
                    <option value="">All Sections</option>
                    <?php foreach ($sections as $sec): ?>
                        <option value="<?php echo (int) $sec['id']; ?>" data-class="<?php echo (int) $sec['class_id']; ?>"><?php echo atc_e($sec['section_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label small fw-bold mb-1">শিক্ষার্থী খুঁজুন ও সিলেক্ট করুন (ID / Name / Roll) <span class="text-danger">*</span></label>
                <div class="position-relative">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                        <input type="text" id="atcStudentSearchInput" class="form-control" autocomplete="off"
                               placeholder="Student ID, নাম বা রোল লিখে একজন শিক্ষার্থী সিলেক্ট করুন..."
                               value="<?php echo $form_data['student_name'] !== '' ? atc_e($form_data['id_no'] . ' — ' . $form_data['student_name']) : ''; ?>">
                        <button type="button" class="btn btn-outline-secondary" id="atcClearStudentBtn" title="Clear">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div id="atcStudentDropdown" class="list-group position-absolute w-100 shadow"
                         style="z-index:1050; max-height:260px; overflow-y:auto; display:none; top:100%;"></div>
                </div>
            </div>
        </div>

        <div id="atcExistingTcAlert" class="alert alert-info py-2 px-3 mt-2 mb-0 small" style="display:none;"></div>
    </div>

    <!-- Step 2: Editable 18-Point Form + Real-Time Certificate Preview -->
    <div class="row g-3 align-items-start">
        <div class="col-xl-6">
            <div class="card-custom">
                <h6 class="fw-bold mb-3 pb-2 border-bottom text-dark">
                    <i class="fa-solid fa-pen-to-square text-success me-1"></i>
                    ধাপ ২: টিসি-এর সকল তথ্য যাচাই ও এডিট করুন (Editable Fields)
                </h6>

                <form method="POST" action="index.php?page=academic_transfer_certificate" id="atcMainForm">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="tc_id" value="<?php echo (int) $form_data['tc_id']; ?>">
                    <input type="hidden" name="student_row_id" id="atcStudentRowId" value="<?php echo (int) $form_data['student_row_id']; ?>">

                    <div class="row g-2 mb-3 p-2 rounded bg-light border">
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1">Serial No <span class="text-danger">*</span></label>
                            <input type="text" name="serial_no" class="form-control form-control-sm fw-bold font-monospace" required
                                   data-atc-input="serial_no" value="<?php echo atc_e($form_data['serial_no']); ?>" placeholder="e.g. 2026004">
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1">Id No (Student ID) <span class="text-danger">*</span></label>
                            <input type="text" name="id_no" class="form-control form-control-sm fw-bold font-monospace" required
                                   data-atc-input="id_no" value="<?php echo atc_e($form_data['id_no']); ?>" placeholder="e.g. 2605007">
                        </div>
                    </div>

                    <div class="row g-2">
                        <div class="col-12">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">1</span>Name of the student <span class="text-danger">*</span></label>
                            <input type="text" name="student_name" class="form-control form-control-sm" required
                                   data-atc-input="student_name" value="<?php echo atc_e($form_data['student_name']); ?>">
                        </div>

                        <div class="col-12">
                            <div class="d-flex justify-content-between align-items-center flex-wrap">
                                <label class="form-label small fw-bold mb-1"><span class="atc-field-num">2</span>Father's/Mother's/Guardian's Name</label>
                                <div id="atcGuardianQuickChips" class="d-flex gap-1 mb-1" style="display:none;"></div>
                            </div>
                            <input type="text" name="guardian_name" id="atcGuardianInput" class="form-control form-control-sm"
                                   data-atc-input="guardian_name" value="<?php echo atc_e($form_data['guardian_name']); ?>">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">3</span>Nationality</label>
                            <input type="text" name="nationality" class="form-control form-control-sm"
                                   data-atc-input="nationality" value="<?php echo atc_e($form_data['nationality']); ?>">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">4</span>Scheduled Caste / Scheduled Tribe</label>
                            <input type="text" name="scheduled_caste_tribe" class="form-control form-control-sm"
                                   data-atc-input="scheduled_caste_tribe" value="<?php echo atc_e($form_data['scheduled_caste_tribe']); ?>">
                        </div>

                        <div class="col-sm-7">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">5</span>Date of first admission in school with class</label>
                            <input type="text" name="first_admission_info" class="form-control form-control-sm"
                                   data-atc-input="first_admission_info" value="<?php echo atc_e($form_data['first_admission_info']); ?>"
                                   placeholder="e.g. 01/01/2023 (Play)">
                        </div>

                        <div class="col-sm-5">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">6</span>Date of Birth (dd/mm/yy)</label>
                            <input type="text" name="dob_text" class="form-control form-control-sm"
                                   data-atc-input="dob_text" value="<?php echo atc_e($form_data['dob_text']); ?>"
                                   placeholder="e.g. 13/07/2019">
                        </div>

                        <div class="col-sm-5">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">7</span>Class last studied (in figures/words)</label>
                            <input type="text" name="last_class_studied" class="form-control form-control-sm"
                                   data-atc-input="last_class_studied" value="<?php echo atc_e($form_data['last_class_studied']); ?>"
                                   placeholder="e.g. Two">
                        </div>

                        <div class="col-sm-7">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">8</span>School/Board Annual Exam last taken with result</label>
                            <input type="text" name="last_exam_result" class="form-control form-control-sm"
                                   data-atc-input="last_exam_result" value="<?php echo atc_e($form_data['last_exam_result']); ?>"
                                   placeholder="e.g. A+ (GPA 5.00)">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">9</span>Whether failed (once/twice in same class)</label>
                            <input type="text" name="failed_info" class="form-control form-control-sm"
                                   data-atc-input="failed_info" value="<?php echo atc_e($form_data['failed_info']); ?>">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">10</span>Month up to which paid school dues</label>
                            <input type="text" name="dues_paid_upto" class="form-control form-control-sm"
                                   data-atc-input="dues_paid_upto" value="<?php echo atc_e($form_data['dues_paid_upto']); ?>"
                                   placeholder="e.g. December 2026">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">11</span>Any fee concession availed of &amp; nature</label>
                            <input type="text" name="fee_concession_info" class="form-control form-control-sm"
                                   data-atc-input="fee_concession_info" value="<?php echo atc_e($form_data['fee_concession_info']); ?>">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">12</span>Whether NCC cadet/scout/guide</label>
                            <input type="text" name="ncc_scout_guide_info" class="form-control form-control-sm"
                                   data-atc-input="ncc_scout_guide_info" value="<?php echo atc_e($form_data['ncc_scout_guide_info']); ?>">
                        </div>

                        <div class="col-sm-8">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">13</span>Games / extracurricular activities (*achievement level)</label>
                            <input type="text" name="extracurricular_info" class="form-control form-control-sm"
                                   data-atc-input="extracurricular_info" value="<?php echo atc_e($form_data['extracurricular_info']); ?>"
                                   placeholder="e.g. ART, Nasheeds">
                        </div>

                        <div class="col-sm-4">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">14</span>General conduct</label>
                            <input type="text" name="general_conduct" class="form-control form-control-sm"
                                   data-atc-input="general_conduct" value="<?php echo atc_e($form_data['general_conduct']); ?>">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">15</span>Date of Application for certificate</label>
                            <input type="text" name="application_date_text" class="form-control form-control-sm"
                                   data-atc-input="application_date_text" value="<?php echo atc_e($form_data['application_date_text']); ?>"
                                   placeholder="dd/mm/yyyy">
                        </div>

                        <div class="col-sm-6">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">16</span>Date of issuing the certificate</label>
                            <input type="text" name="issue_date_text" class="form-control form-control-sm"
                                   data-atc-input="issue_date_text" value="<?php echo atc_e($form_data['issue_date_text']); ?>"
                                   placeholder="dd/mm/yyyy">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">17</span>Reasons for leaving the school</label>
                            <input type="text" name="leaving_reason" class="form-control form-control-sm"
                                   data-atc-input="leaving_reason" value="<?php echo atc_e($form_data['leaving_reason']); ?>">
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-bold mb-1"><span class="atc-field-num">18</span>Any Other remarks</label>
                            <input type="text" name="other_remarks" class="form-control form-control-sm"
                                   data-atc-input="other_remarks" value="<?php echo atc_e($form_data['other_remarks']); ?>">
                        </div>
                    </div>

                    <details class="mt-3 p-2 rounded border bg-light">
                        <summary class="small fw-bold text-secondary" style="cursor:pointer;">
                            <i class="fa-solid fa-sliders me-1"></i> হেডার যোগাযোগ ও স্বাক্ষর লেবেল এডিট (ঐচ্ছিক)
                        </summary>
                        <div class="row g-2 mt-1">
                            <div class="col-sm-4">
                                <label class="form-label small mb-1">Top Website</label>
                                <input type="text" name="header_website" class="form-control form-control-sm"
                                       data-atc-input="header_website" value="<?php echo atc_e($form_data['header_website']); ?>">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small mb-1">Header Phone</label>
                                <input type="text" name="header_phone" class="form-control form-control-sm"
                                       data-atc-input="header_phone" value="<?php echo atc_e($form_data['header_phone']); ?>">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small mb-1">Header E-mail</label>
                                <input type="text" name="header_email" class="form-control form-control-sm"
                                       data-atc-input="header_email" value="<?php echo atc_e($form_data['header_email']); ?>">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small mb-1">Left Signature</label>
                                <input type="text" name="sign_left_label" class="form-control form-control-sm"
                                       data-atc-input="sign_left_label" value="<?php echo atc_e($form_data['sign_left_label']); ?>">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small mb-1">Center Signature</label>
                                <input type="text" name="sign_center_label" class="form-control form-control-sm"
                                       data-atc-input="sign_center_label" value="<?php echo atc_e($form_data['sign_center_label']); ?>">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small mb-1">Right Signature</label>
                                <input type="text" name="sign_right_label" class="form-control form-control-sm"
                                       data-atc-input="sign_right_label" value="<?php echo atc_e($form_data['sign_right_label']); ?>">
                            </div>
                        </div>
                    </details>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="mark_student_inactive" value="1" id="atcMarkInactive">
                        <label class="form-check-label small text-muted" for="atcMarkInactive">
                            টিসি সেভ করার সাথে সাথে এই শিক্ষার্থীকে Archive / Inactive তালিকায় স্থানান্তর করুন (ঐচ্ছিক)
                        </label>
                    </div>

                    <div class="d-flex flex-wrap justify-content-end gap-2 mt-3 pt-3 border-top">
                        <a href="index.php?page=academic_transfer_certificate&view=list" class="btn btn-outline-secondary btn-sm fw-bold">
                            বাতিল / তালিকায় ফিরুন
                        </a>
                        <button type="submit" name="save_tc_only" class="btn btn-primary btn-sm fw-bold px-3">
                            <i class="fa-solid fa-floppy-disk me-1"></i> শুধু সেভ করুন
                        </button>
                        <button type="submit" name="save_and_print_tc" class="btn btn-success btn-sm fw-bold px-3">
                            <i class="fa-solid fa-print me-1"></i> সেভ ও প্রিন্ট করুন (Save &amp; Print TC)
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Live Scaled Certificate Preview -->
        <div class="col-xl-6">
            <div class="card-custom">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small fw-bold text-secondary"><i class="fa-solid fa-eye text-primary me-1"></i> লাইভ টিসি প্রিভিউ (A4 Portrait Sample Design)</span>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">Live Editable Preview</span>
                </div>
                <div class="atc-preview-stage" id="atcPreviewStage">
                    <div class="atc-preview-scaler" id="atcPreviewScaler">
                        <?php echo tc_render_official_certificate_html($form_data, $inst, $logo_src, $branch); ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const students = <?php echo json_encode(array_map(static function (array $s): array {
            return [
                'id'         => (int) $s['id'],
                'sid'        => (string) ($s['student_id'] ?? ''),
                'name_en'    => (string) ($s['name_en'] ?? ''),
                'name_bn'    => (string) ($s['name_bn'] ?? ''),
                'roll'       => (string) ($s['roll_no'] ?? ''),
                'session_id' => (int) ($s['session_id'] ?? 0),
                'class_id'   => (int) ($s['class_id'] ?? 0),
                'section_id' => (int) ($s['section_id'] ?? 0),
                'class_name' => (string) ($s['class_name'] ?? ''),
                'session'    => (string) ($s['session_name'] ?? ''),
                'status'     => (string) ($s['status'] ?? ''),
            ];
        }, $stu_directory), JSON_UNESCAPED_UNICODE); ?>;

        const fSession = document.getElementById('atcFilterSession');
        const fClass   = document.getElementById('atcFilterClass');
        const fSection = document.getElementById('atcFilterSection');
        const searchIn = document.getElementById('atcStudentSearchInput');
        const clearBtn = document.getElementById('atcClearStudentBtn');
        const dropdown = document.getElementById('atcStudentDropdown');
        const rowIdIn  = document.getElementById('atcStudentRowId');
        const existBox = document.getElementById('atcExistingTcAlert');
        const chipsBox = document.getElementById('atcGuardianQuickChips');
        const form     = document.getElementById('atcMainForm');

        function esc(s) {
            const d = document.createElement('div');
            d.textContent = s || '';
            return d.innerHTML;
        }

        // Responsive scaling for A4 preview inside right column
        function fitPreview() {
            const stage  = document.getElementById('atcPreviewStage');
            const scaler = document.getElementById('atcPreviewScaler');
            const sheet  = document.getElementById('atcCertificateSheet');
            if (!stage || !scaler || !sheet) return;
            const availW = stage.clientWidth - 24;
            const sheetW = sheet.offsetWidth || 794;
            const sheetH = sheet.offsetHeight || 1121;
            const scale  = Math.min(1, Math.max(0.35, availW / sheetW));
            scaler.style.transform = 'scale(' + scale + ')';
            stage.style.height = Math.ceil(sheetH * scale + 28) + 'px';
        }
        window.addEventListener('resize', fitPreview);
        setTimeout(fitPreview, 60);

        // Bind all inputs -> live certificate DOM
        function syncPreviewField(key, val) {
            document.querySelectorAll('[data-atc-bind="' + key + '"]').forEach(function (el) {
                el.textContent = val;
            });
            const wrap = document.querySelector('[data-atc-wrap="' + key + '"]');
            if (wrap) {
                wrap.style.display = val.trim() !== '' ? '' : 'none';
            }
        }

        document.querySelectorAll('[data-atc-input]').forEach(function (inp) {
            inp.addEventListener('input', function () {
                syncPreviewField(inp.getAttribute('data-atc-input'), inp.value);
            });
        });

        function setFieldValue(key, val) {
            const inp = form.querySelector('[data-atc-input="' + key + '"]');
            if (inp) {
                inp.value = val != null ? String(val) : '';
                syncPreviewField(key, inp.value);
            }
        }

        // Filter sections by class
        fClass.addEventListener('change', function () {
            const cid = fClass.value;
            Array.from(fSection.options).forEach(function (opt) {
                if (!opt.value) return;
                opt.hidden = !!cid && opt.getAttribute('data-class') !== cid;
            });
            if (fSection.value && fSection.selectedOptions[0] && fSection.selectedOptions[0].hidden) {
                fSection.value = '';
            }
            renderDropdown();
        });
        fSession.addEventListener('change', renderDropdown);
        fSection.addEventListener('change', renderDropdown);

        function matchingStudents() {
            const sid  = fSession.value;
            const cid  = fClass.value;
            const sec  = fSection.value;
            const q    = searchIn.value.trim().toLowerCase();
            return students.filter(function (s) {
                if (sid && String(s.session_id) !== sid) return false;
                if (cid && String(s.class_id) !== cid) return false;
                if (sec && String(s.section_id) !== sec) return false;
                if (!q) return true;
                return s.sid.toLowerCase().includes(q)
                    || s.name_en.toLowerCase().includes(q)
                    || s.name_bn.toLowerCase().includes(q)
                    || s.roll.toLowerCase().includes(q);
            });
        }

        function renderDropdown() {
            const list = matchingStudents().slice(0, 60);
            if (!list.length) {
                dropdown.innerHTML = '<div class="list-group-item text-muted small">কোনো শিক্ষার্থী পাওয়া যায়নি</div>';
                dropdown.style.display = 'block';
                return;
            }
            let html = '';
            list.forEach(function (s) {
                const stBadge = s.status !== 'Active' ? ' <span class="badge bg-secondary" style="font-size:10px;">' + esc(s.status) + '</span>' : '';
                html += '<button type="button" class="list-group-item list-group-item-action py-2 small" data-stu-id="' + s.id + '">'
                    + '<div class="d-flex justify-content-between align-items-center">'
                    + '<span><b>' + esc(s.sid) + '</b> — ' + esc(s.name_en) + (s.roll ? ' (Roll: ' + esc(s.roll) + ')' : '') + stBadge + '</span>'
                    + '<span class="text-muted" style="font-size:11px;">' + esc(s.class_name) + (s.session ? ' • ' + esc(s.session) : '') + '</span>'
                    + '</div></button>';
            });
            dropdown.innerHTML = html;
            dropdown.style.display = 'block';
        }

        searchIn.addEventListener('focus', renderDropdown);
        searchIn.addEventListener('input', renderDropdown);
        clearBtn.addEventListener('click', function () {
            searchIn.value = '';
            searchIn.focus();
            renderDropdown();
        });
        document.addEventListener('click', function (e) {
            if (!e.target.closest('#atcStudentSearchInput') && !e.target.closest('#atcStudentDropdown') && !e.target.closest('#atcClearStudentBtn')) {
                dropdown.style.display = 'none';
            }
        });

        function renderGuardianChips(d) {
            const opts = [];
            if (d.father_name) opts.push({ label: 'Father', val: d.father_name });
            if (d.mother_name) opts.push({ label: 'Mother', val: d.mother_name });
            if (d.father_name && d.mother_name) opts.push({ label: 'Father & Mother', val: d.father_name + ' / ' + d.mother_name });
            if (d.raw_guardian_name && d.raw_guardian_name !== d.father_name) opts.push({ label: 'Guardian', val: d.raw_guardian_name });
            if (!opts.length) {
                chipsBox.style.display = 'none';
                chipsBox.innerHTML = '';
                return;
            }
            let h = '';
            opts.forEach(function (o) {
                h += '<button type="button" class="btn btn-outline-secondary py-0 px-2" style="font-size:11px;" data-gval="' + esc(o.val) + '">' + esc(o.label) + '</button>';
            });
            chipsBox.innerHTML = h;
            chipsBox.style.display = 'flex';
        }

        chipsBox.addEventListener('click', function (e) {
            const b = e.target.closest('button[data-gval]');
            if (!b) return;
            setFieldValue('guardian_name', b.getAttribute('data-gval'));
        });

        dropdown.addEventListener('click', function (e) {
            const btn = e.target.closest('button[data-stu-id]');
            if (!btn) return;
            const stuId = btn.getAttribute('data-stu-id');
            dropdown.style.display = 'none';

            fetch('ajax/transfer_certificate_student_ajax.php?student_row_id=' + encodeURIComponent(stuId), { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                    if (!res || !res.success || !res.data) {
                        alert((res && res.message) ? res.message : 'শিক্ষার্থীর তথ্য লোড করা যায়নি।');
                        return;
                    }
                    const d = res.data;
                    rowIdIn.value = d.student_row_id;
                    searchIn.value = (d.id_no ? d.id_no + ' — ' : '') + d.student_name;

                    setFieldValue('id_no', d.id_no);
                    setFieldValue('student_name', d.student_name);
                    setFieldValue('guardian_name', d.guardian_name);
                    setFieldValue('nationality', d.nationality);
                    setFieldValue('scheduled_caste_tribe', d.scheduled_caste_tribe);
                    setFieldValue('first_admission_info', d.first_admission_info);
                    setFieldValue('dob_text', d.dob_text);
                    setFieldValue('last_class_studied', d.last_class_studied);
                    setFieldValue('last_exam_result', d.last_exam_result);
                    setFieldValue('failed_info', d.failed_info);
                    setFieldValue('dues_paid_upto', d.dues_paid_upto);
                    setFieldValue('fee_concession_info', d.fee_concession_info);
                    setFieldValue('ncc_scout_guide_info', d.ncc_scout_guide_info);
                    setFieldValue('extracurricular_info', d.extracurricular_info);
                    setFieldValue('general_conduct', d.general_conduct);
                    setFieldValue('application_date_text', d.application_date_text);
                    setFieldValue('issue_date_text', d.issue_date_text);
                    setFieldValue('leaving_reason', d.leaving_reason);
                    setFieldValue('other_remarks', d.other_remarks);

                    renderGuardianChips(d);

                    if (d.existing_tc && d.existing_tc.id) {
                        existBox.innerHTML = '<i class="fa-solid fa-circle-exclamation me-1"></i>'
                            + 'এই শিক্ষার্থীর নামে পূর্বে একটি টিসি ইস্যু করা হয়েছে (<b>Serial #' + esc(d.existing_tc.serial_no) + '</b>, তারিখ: ' + esc(d.existing_tc.issue_date_text || '-') + ')। '
                            + '<a href="index.php?page=academic_transfer_certificate&view=edit&id=' + encodeURIComponent(d.existing_tc.id) + '" class="fw-bold ms-1">পূর্বের টিসি এডিট করুন</a> অথবা '
                            + '<a href="index.php?page=academic_transfer_certificate&view=print&id=' + encodeURIComponent(d.existing_tc.id) + '" class="fw-bold ms-1">প্রিন্ট করুন</a>।';
                        existBox.style.display = 'block';
                    } else {
                        existBox.style.display = 'none';
                    }
                    fitPreview();
                })
                .catch(function () {
                    alert('নেটওয়ার্ক ত্রুটির কারণে শিক্ষার্থীর তথ্য লোড করা যায়নি।');
                });
        });

        form.addEventListener('submit', function (e) {
            const tcId = parseInt((form.querySelector('input[name="tc_id"]') || {}).value || '0', 10);
            const sId  = parseInt(rowIdIn.value || '0', 10);
            if (tcId === 0 && sId <= 0) {
                e.preventDefault();
                alert('অনুগ্রহ করে আগে উপরের সার্চ বক্স থেকে একজন শিক্ষার্থী সিলেক্ট করুন। বাল্ক আকারে টিসি জেনারেট হয় না।');
                searchIn.focus();
            }
        });
    })();
    </script>
<?php endif; ?>
