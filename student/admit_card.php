<?php
// student/admit_card.php - Exam Fee (Finance Module driven) পরিশোধ থাকলে Admit Card দেখাবে/প্রিন্ট করা যাবে,
// না থাকলে ফি পেমেন্টের গাইডেন্স (Online গেটওয়ে থাকলে সেই ফর্ম, না থাকলে অফিসে যেতে বলা)
require_once __DIR__ . '/../config/exam_fee_helpers.php';
require_once __DIR__ . '/../config/admission_fee_helpers.php';
require_once __DIR__ . '/../config/seat_card_helper.php';
ef_ensure_tables($pdo);
af_ensure_tables($pdo);

function acv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$terms_stmt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
$terms_stmt->execute([(int) $student['session_id']]);
$terms = $terms_stmt->fetchAll();

$sel_term = (int) ($_GET['term_id'] ?? ($terms[0]['id'] ?? 0));

$pay_msg = '';
$pay_err = '';

// -----------------------------------------------------------
// Student নিজে bKash/Nagad Transaction ID জমা দিলে — এটা শুধু "Pending" claim হিসেবে
// থাকে, Admin Approve করলে তবেই Finance-এর আসল Paid এন্ট্রি হয়
// -----------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_payment'])) {
    if (!csrf_verify($_POST['csrf_token'] ?? null)) {
        $pay_err = 'ফর্মের মেয়াদ শেষ হয়ে গেছে, পেজ রিলোড করে আবার চেষ্টা করুন।';
    } else {
        $p_term = (int) ($_POST['term_id'] ?? 0);
        $method = in_array($_POST['method'] ?? '', ['bKash', 'Nagad'], true) ? $_POST['method'] : 'bKash';
        $trx_id = trim($_POST['trx_id'] ?? '');
        $term_own = $pdo->prepare("SELECT id FROM exam_terms WHERE id = ? AND session_id = ? AND status = 'Active' LIMIT 1");
        $term_own->execute([$p_term, (int) $student['session_id']]);
        $cfg = $term_own->fetchColumn() ? ef_term_fee_config($pdo, $p_term) : ['fee_month' => 0, 'ac_head_id' => 0];
        $auto_gw_post = af_gateway_settings($pdo);
        $ef_gw_post = ef_gateway_settings($pdo);

        if (empty($ef_gw_post['is_enabled'])) {
            $pay_err = 'ম্যানুয়াল bKash/Nagad পেমেন্ট বর্তমানে বন্ধ আছে।';
        } elseif (strlen($trx_id) < 4) {
            $pay_err = 'সঠিক Transaction ID লিখুন।';
        } elseif ($cfg['fee_month'] <= 0 || $cfg['ac_head_id'] <= 0) {
            $pay_err = 'এই Term-এর জন্য Exam Fee সেট করা নেই।';
        } elseif (!af_head_online_allowed($auto_gw_post, (int) $cfg['ac_head_id'])) {
            $pay_err = 'এই ফি অনলাইনে নেওয়া হয় না — সরাসরি স্কুল অফিসে জমা দিন।';
        } else {
            $dup1 = $pdo->prepare("SELECT id FROM exam_fee_online_claims WHERE trx_id = ? AND status IN ('Pending','Approved') AND NOT (term_id = ? AND student_id = ?) LIMIT 1");
            $dup1->execute([$trx_id, $p_term, (int) $student['id']]);
            $dup2 = $pdo->prepare("SELECT id FROM finance_fee_collections WHERE trx_id = ? AND status = 'Paid' LIMIT 1");
            $dup2->execute([$trx_id]);
            if ($dup1->fetchColumn() || $dup2->fetchColumn()) {
                $pay_err = 'এই Transaction ID ইতিমধ্যে ব্যবহৃত হয়েছে।';
            } else {
                $elig = ef_is_eligible($pdo, (int) $student['session_id'], $p_term, (int) $student['class_id'], (int) $student['id']);
                if ($elig['eligible'] || (float) ($elig['dues'] ?? 0) <= 0) {
                    $pay_err = 'এই Term-এর Exam Fee ইতিমধ্যে পরিশোধ হয়েছে।';
                } else {
                    $stmt = $pdo->prepare(
                        "INSERT INTO exam_fee_online_claims (session_id, term_id, student_id, ac_head_id, month, amount, method, trx_id, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Pending')
                         ON DUPLICATE KEY UPDATE
                            ac_head_id = IF(status = 'Approved', ac_head_id, VALUES(ac_head_id)),
                            month = IF(status = 'Approved', month, VALUES(month)),
                            amount = IF(status = 'Approved', amount, VALUES(amount)),
                            method = IF(status = 'Approved', method, VALUES(method)),
                            trx_id = IF(status = 'Approved', trx_id, VALUES(trx_id)),
                            status = IF(status = 'Approved', 'Approved', 'Pending'),
                            submitted_at = IF(status = 'Approved', submitted_at, CURRENT_TIMESTAMP),
                            verified_by = IF(status = 'Approved', verified_by, NULL),
                            verified_at = IF(status = 'Approved', verified_at, NULL)"
                    );
                    $stmt->execute([(int) $student['session_id'], $p_term, $student['id'], $cfg['ac_head_id'], $cfg['fee_month'], $elig['dues'], $method, $trx_id]);
                    $pay_msg = 'আপনার পেমেন্ট তথ্য জমা হয়েছে — স্কুল অফিস যাচাই করার পর Admit Card এখানে দেখা যাবে।';
                }
            }
        }
        $sel_term = $p_term;
    }
}

$eligibility = $sel_term ? ef_is_eligible($pdo, (int) $student['session_id'], $sel_term, (int) $student['class_id'], (int) $student['id']) : ['eligible' => false, 'amount' => 0, 'claim' => null];
$gateway = ef_gateway_settings($pdo); // ম্যানুয়াল bKash/Nagad — Global Payment Gateway Settings থেকেই আসে
$auto_gw = af_gateway_settings($pdo); // Auto (অনলাইন গেটওয়ে) — একই Global সেটিংস
$auto_ready = af_auto_gateway_ready($auto_gw);
$auto_provider_label = af_provider_label($auto_gw['auto_provider'] ?? 'sslcommerz');

// Global Settings > Payment Gateway Settings এ এই Term-এর Account Head টা "অনলাইনে নেওয়া হবে"
// বলে টিক দেওয়া না থাকলে অনলাইন পেমেন্টের কোনো অপশনই দেখানো হবে না (অফিসে জমা দিতে হবে)
if (!af_head_online_allowed($auto_gw, (int) ($eligibility['ac_head_id'] ?? 0))) {
    $auto_ready = false;
    $gateway['is_enabled'] = 0;
}

$pay_result = $_GET['payment'] ?? '';
if ($pay_result === 'success' && !$pay_msg) {
    $pay_msg = 'আপনার পেমেন্ট সফল হয়েছে — Admit Card এখন নিচে দেখা যাচ্ছে।';
} elseif ($pay_result === 'failed' && !$pay_err) {
    $pay_err = 'অনলাইন পেমেন্ট সম্পন্ন হয়নি বা বাতিল হয়ে গেছে। আবার চেষ্টা করুন, অথবা ম্যানুয়ালি bKash/Nagad Transaction ID জমা দিন।';
}

$term_name = '';
foreach ($terms as $t) { if ((int) $t['id'] === $sel_term) { $term_name = $t['term_name']; break; } }

$class_name   = sp_lookup_name($pdo, 'academic_classes', $student['class_id'] ?: null);
$section_name = sp_lookup_name($pdo, 'academic_sections', $student['section_id'] ?: null);
$shift_name   = sp_lookup_name($pdo, 'academic_shifts', $student['shift_id'] ?: null);
$group_name   = !empty($student['group_id']) ? sp_lookup_name($pdo, 'academic_groups', (int) $student['group_id']) : '';
if ($group_name === '—') { $group_name = ''; }

$institute = $pdo->query("SELECT * FROM institute_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC) ?: [];
$st_bid = !empty($student['branch_id']) ? (int) $student['branch_id'] : 0;
if ($st_bid > 0) {
    $bst = $pdo->prepare("SELECT * FROM branches WHERE id = ? LIMIT 1");
    $bst->execute([$st_bid]);
    $branch = $bst->fetch(PDO::FETCH_ASSOC);
} else {
    $branch = null;
}
if (!$branch) {
    $branch = $pdo->query("SELECT * FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
}
$ac_ses_st = $pdo->prepare("SELECT session_name FROM academic_sessions WHERE id = ? LIMIT 1");
$ac_ses_st->execute([(int) ($student['session_id'] ?? 0)]);
$ac_year_label = trim((string) ($ac_ses_st->fetchColumn() ?: '')) ?: date('Y');
$addr_line = $branch ? trim(($branch['address'] ?? '') . ', ' . ($branch['city'] ?? '') . (!empty($branch['zip_code']) ? '-' . $branch['zip_code'] : ''), ' ,-') : '';
$inst_display_name = ($branch['branch_name'] ?? null) ?: ($institute['institute_name'] ?? '');

$st_ac_settings = ac_load_settings($pdo, $st_bid > 0 ? $st_bid : null, 'general');
$st_ac_instructions = ac_load_instructions($pdo, $st_bid > 0 ? $st_bid : null, 'general');
$st_ac_color = isset($_GET['color_mode'])
    ? (($_GET['color_mode'] === 'grayscale') ? 'grayscale' : 'color')
    : ((($st_ac_settings['default_color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color');
?>
<?php if (!$terms): ?>
    <div class="card-custom text-center py-5">
        <i class="fa-solid fa-id-card" style="font-size:48px;color:#14b8a6;"></i>
        <p class="text-muted mt-2 mb-0">এখনো কোনো Exam Term তৈরি করা হয়নি।</p>
    </div>
<?php else: ?>

<div class="card-custom no-print">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="admit_card">
        <div class="col-auto">
            <label class="form-label fw-bold" style="font-size:12.5px;">Exam Term</label>
            <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($terms as $t): ?>
                    <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === $sel_term ? 'selected' : ''; ?>><?php echo acv($t['term_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>
</div>

<?php if ($pay_msg): ?><div class="alert alert-success py-2"><?php echo acv($pay_msg); ?></div><?php endif; ?>
<?php if ($pay_err): ?><div class="alert alert-danger py-2"><?php echo acv($pay_err); ?></div><?php endif; ?>

<?php if ($eligibility['eligible']): ?>
    <!-- ================= ADMIT CARD ================= -->
    <?php
    $st_ac_layout = ac_layout([
        'preset'        => $st_ac_settings['default_layout'] ?? '1full_modern',
        'full_template' => $st_ac_settings['full_template'] ?? 'modern',
        'ori'           => $st_ac_settings['default_ori'] ?? 'portrait',
        'w'             => $st_ac_settings['default_w'] ?? 94,
        'h'             => $st_ac_settings['default_h'] ?? 135,
        'gap'           => $st_ac_settings['default_gap'] ?? 4,
        'paper'         => 'A4',
        'margin'        => 'normal',
    ]);

    $st_sig_left = 'Class Teacher';
    $st_sig_right = 'Head of Institute';
    try {
        $ers_row = $pdo->query("SELECT left_signature, right_signature FROM exam_result_settings WHERE id = 1")->fetch(PDO::FETCH_ASSOC);
        if ($ers_row) {
            if (!empty($ers_row['left_signature'])) { $st_sig_left = trim((string) $ers_row['left_signature']); }
            if (!empty($ers_row['right_signature'])) { $st_sig_right = trim((string) $ers_row['right_signature']); }
        }
    } catch (Throwable $e) {}

    $st_version = 'All';
    try {
        if (!empty($student['class_id'])) {
            $vm = $pdo->prepare("SELECT am.medium_name FROM academic_classes ac LEFT JOIN academic_mediums am ON am.id = ac.medium_id WHERE ac.id = ? LIMIT 1");
            $vm->execute([(int) $student['class_id']]);
            $v_name = trim((string) ($vm->fetchColumn() ?: ''));
            if ($v_name !== '') { $st_version = $v_name; }
        }
    } catch (Throwable $e) {}

    $st_routine_rows = [];
    if (!empty($student['class_id']) && $sel_term > 0) {
        try {
            $er_st = $pdo->prepare(
                "SELECT er.shift_id, er.section_id, er.subject_id, er.exam_date, er.start_time, er.end_time, s.subject_name, s.subject_code, s.full_marks
                 FROM exam_routines er
                 LEFT JOIN academic_subjects s ON s.id = er.subject_id
                 WHERE er.class_id = ? AND er.term_id = ? AND er.status = 'Active'
                   AND (er.exam_date IS NOT NULL OR er.start_time IS NOT NULL)
                   AND (er.shift_id = 0 OR er.shift_id = ?)
                   AND (er.section_id = 0 OR er.section_id = ?)
                 ORDER BY (er.exam_date IS NULL) ASC, er.exam_date ASC, er.start_time ASC"
            );
            $er_st->execute([(int) $student['class_id'], $sel_term, (int) ($student['shift_id'] ?? 0), (int) ($student['section_id'] ?? 0)]);
            $seen_r = [];
            foreach ($er_st->fetchAll(PDO::FETCH_ASSOC) as $rr) {
                $st_t = !empty($rr['start_time']) ? strtotime($rr['start_time']) : false;
                $en_t = !empty($rr['end_time']) ? strtotime($rr['end_time']) : false;
                $t_str = ($st_t !== false && $en_t !== false) ? (date('g:i A', $st_t) . ' - ' . date('g:i A', $en_t)) : ($st_t !== false ? date('g:i A', $st_t) : '—');
                $d_raw = trim((string) ($rr['exam_date'] ?? ''));
                $d_disp = ($d_raw !== '' && $d_raw !== '0000-00-00' && strtotime($d_raw) !== false) ? date('d M Y (D)', strtotime($d_raw)) : '—';
                $rkey = ((int) ($rr['subject_id'] ?? 0)) . '|' . $d_raw . '|' . $t_str;
                if (isset($seen_r[$rkey])) { continue; }
                $seen_r[$rkey] = true;
                $st_routine_rows[] = [
                    'date'         => $d_disp,
                    'time'         => $t_str,
                    'subject'      => trim((string) ($rr['subject_name'] ?? '')) ?: '—',
                    'subject_code' => trim((string) ($rr['subject_code'] ?? '')),
                    'full_marks'   => isset($rr['full_marks']) && $rr['full_marks'] !== null ? (string) $rr['full_marks'] : '',
                ];
            }
        } catch (Throwable $e) {
            $st_routine_rows = [];
        }
    }

    $st_subject_list = [];
    if (!empty($student['class_id']) && $sel_term > 0) {
        try {
            if (is_file(__DIR__ . '/../config/subject_religion.php')) {
                require_once __DIR__ . '/../config/subject_religion.php';
            }
            $ss = $pdo->prepare(
                "SELECT DISTINCT asub.id, asub.subject_code, asub.subject_name, COALESCE(asub.group_id, 0) AS group_id, COALESCE(asub.religion, '') AS religion, asub.sort_order
                 FROM exam_assign_subjects eas
                 INNER JOIN academic_subjects asub ON asub.id = eas.subject_id
                 WHERE eas.class_id = ? AND eas.term_id = ? AND eas.status = 'Active' AND asub.status = 'Active'
                 ORDER BY asub.sort_order ASC, asub.id ASC"
            );
            $ss->execute([(int) $student['class_id'], $sel_term]);
            $st_grp = (int) ($student['group_id'] ?? 0);
            $st_rel = (string) ($student['religion'] ?? '');
            foreach ($ss->fetchAll(PDO::FETCH_ASSOC) as $sr) {
                $sg = (int) ($sr['group_id'] ?? 0);
                if ($sg > 0 && $st_grp > 0 && $sg !== $st_grp) { continue; }
                if (function_exists('sr_applicable') && !sr_applicable((string) ($sr['religion'] ?? ''), $st_rel)) { continue; }
                $st_subject_list[] = [
                    'code' => trim((string) ($sr['subject_code'] ?? '')),
                    'name' => trim((string) ($sr['subject_name'] ?? '')),
                ];
            }
        } catch (Throwable $e) {
            $st_subject_list = [];
        }
    }

    $st_phone = trim((string) (($institute['phone_number'] ?? '') ?: ($branch['phone'] ?? '')));
    $st_email = trim((string) (($institute['email'] ?? '') ?: ($branch['email'] ?? '')));
    ?>
    <?php echo ac_css($st_ac_layout); ?>
    <style>
        @media screen {
            .sp-admit-stage .ac-page { width: auto !important; border: none !important; padding: 4px !important; margin: 0 auto !important; display: flex !important; justify-content: center; }
        }
        @media print {
            .sp-admit-stage .ac-page { display: grid !important; width: 100% !important; min-height: 0 !important; }
        }
    </style>

    <div class="no-print d-flex justify-content-end align-items-center gap-2 mb-3">
        <a href="index.php?page=admit_card&term_id=<?php echo (int) $sel_term; ?>&color_mode=<?php echo $st_ac_color === 'grayscale' ? 'color' : 'grayscale'; ?>" class="btn btn-sm btn-outline-secondary">
            <i class="fa-solid fa-circle-half-stroke me-1"></i><?php echo $st_ac_color === 'grayscale' ? 'Color Mode' : 'B&amp;W Print'; ?>
        </a>
        <button type="button" class="btn text-white fw-bold" style="background:#0f766e;" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print / Download</button>
    </div>

    <div class="sp-admit-stage ac-pages<?php echo $st_ac_color === 'grayscale' ? ' ac-gray' : ''; ?>">
        <div class="ac-page">
            <?php echo ac_card([
                'admit_type'       => 'general',
                'institute'        => $inst_display_name,
                'logo'             => $institute['logo_path'] ?? '',
                'slogan'           => trim((string) ($institute['slogan'] ?? '')),
                'phone'            => $st_phone,
                'email'            => $st_email,
                'eiin'             => trim((string) ($institute['eiin_no'] ?? '')),
                'address'          => $addr_line,
                'website'          => trim((string) ($institute['website'] ?? '')),
                'branch_name'      => trim((string) ($branch['branch_name'] ?? '')),
                'branch_short'     => trim((string) ($branch['short_name'] ?? '')),
                'branch_address'   => $addr_line,
                'branch_signature' => trim((string) ($branch['signature_path'] ?? '')),
                'term'             => $term_name,
                'part'             => '',
                'year'             => $ac_year_label,
                'issue_date'       => date('d/m/Y'),
                'sig_left_label'   => $st_sig_left,
                'sig_right_label'  => $st_sig_right,
                'session'          => $ac_year_label,
                'name'             => $student['name_en'] ?? '',
                'username'         => $student['student_id'] ?? '',
                'father_name'      => $student['father_name'] ?? '',
                'mother_name'      => $student['mother_name'] ?? '',
                'dob'              => $student['dob'] ?? '',
                'birth_reg_no'     => $student['birth_reg_no'] ?? '',
                'student_mobile'   => trim((string) (($student['guardian_phone'] ?? '') ?: ($student['mobile'] ?? ''))),
                'gender'           => $student['gender'] ?? '',
                'religion'         => $student['religion'] ?? '',
                'blood_group'      => $student['blood_group'] ?? '',
                'present_address'  => $student['present_address'] ?? '',
                'permanent_address'=> $student['permanent_address'] ?? '',
                'class'            => $class_name === '—' ? '' : $class_name,
                'version'          => $st_version,
                'group'            => $group_name,
                'shift'            => $shift_name === '—' ? '' : $shift_name,
                'section'          => $section_name === '—' ? '' : $section_name,
                'roll'             => $student['roll_no'] ?? '',
                'student_id'       => $student['student_id'] ?? '',
                'photo'            => $student['photo_path'] ?? '',
                'qr_id'            => 'acqr-st-0',
                'layout'           => $st_ac_layout,
                'routine_rows'     => $st_routine_rows,
                'subject_list'     => $st_subject_list,
                'instructions'     => $st_ac_instructions,
                'settings'         => $st_ac_settings,
            ]); ?>
        </div>
    </div>

    <?php if (!empty($st_ac_settings['show_qr']) && !in_array($st_ac_layout['preset'], ['2half', '1full_classic'], true)): ?>
        <?php echo sc_qr_script(); ?>
    <?php endif; ?>

<?php else: ?>
    <!-- ================= FEE DUE — PAYMENT GATE ================= -->
    <div class="card-custom">
        <div class="text-center mb-3">
            <i class="fa-solid fa-lock" style="font-size:40px;color:#f59e0b;"></i>
            <h6 class="fw-bold mt-2">এই টার্মের Exam Fee এখনো পরিশোধ হয়নি</h6>
            <p class="text-muted mb-0">Exam Fee (<?php echo acv($eligibility['ac_head'] ?: 'Exam Fee'); ?>): <strong><?php echo number_format((float) $eligibility['amount'], 2); ?> ৳</strong></p>
        </div>

        <?php $claim = $eligibility['claim'] ?? null; ?>
        <?php if ($claim && $claim['status'] === 'Pending'): ?>
            <div class="alert alert-warning text-center py-2">
                আপনার <?php echo acv($claim['method']); ?> পেমেন্ট (Trx ID: <?php echo acv($claim['trx_id']); ?>) যাচাইয়ের অপেক্ষায় আছে। অফিস থেকে যাচাই সম্পন্ন হলে এখানেই Admit Card দেখা যাবে।
            </div>
        <?php else: ?>
            <?php if ($claim && $claim['status'] === 'Rejected'): ?>
                <div class="alert alert-danger text-center py-2">
                    আপনার আগের পেমেন্ট তথ্য Reject হয়েছে। সঠিক তথ্য দিয়ে আবার জমা দিন, অথবা সরাসরি অফিসে যোগাযোগ করুন।
                </div>
            <?php endif; ?>

            <?php if ($auto_ready): ?>
                <div class="text-center mb-3">
                    <a href="exam_fee_payment_init.php?term_id=<?php echo $sel_term; ?>" class="btn btn-lg fw-bold text-white" style="background:#0f766e;">
                        <i class="fa-solid fa-globe me-1"></i> Pay Online (via <?php echo acv($auto_provider_label); ?>)
                    </a>
                    <p class="text-muted mt-2 mb-0" style="font-size:12.5px;">Card / bKash / Nagad / Rocket দিয়ে সরাসরি পে করুন — পেমেন্ট সফল হলে সাথে সাথেই Admit Card আনলক হয়ে যাবে।</p>
                </div>
                <?php if (!empty($gateway['is_enabled']) && (trim((string) $gateway['bkash_number']) !== '' || trim((string) $gateway['nagad_number']) !== '')): ?>
                    <hr class="my-3">
                    <p class="text-muted text-center mb-2" style="font-size:12.5px;">অথবা ম্যানুয়ালি bKash/Nagad এ পাঠিয়ে Transaction ID জমা দিন —</p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!empty($gateway['is_enabled']) && (trim((string) $gateway['bkash_number']) !== '' || trim((string) $gateway['nagad_number']) !== '')): ?>
                <div class="p-3 rounded mb-3" style="background:#ecfdf5;">
                    <?php if (trim((string) $gateway['bkash_number']) !== ''): ?>
                        <div class="mb-1"><strong>bKash (<?php echo acv($gateway['bkash_type']); ?>):</strong> <?php echo acv($gateway['bkash_number']); ?></div>
                    <?php endif; ?>
                    <?php if (trim((string) $gateway['nagad_number']) !== ''): ?>
                        <div class="mb-1"><strong>Nagad (<?php echo acv($gateway['nagad_type']); ?>):</strong> <?php echo acv($gateway['nagad_number']); ?></div>
                    <?php endif; ?>
                    <?php if (trim((string) $gateway['instructions']) !== ''): ?>
                        <div class="text-muted mt-2" style="font-size:12.5px;"><?php echo nl2br(acv($gateway['instructions'])); ?></div>
                    <?php endif; ?>
                </div>

                <form method="POST" class="row g-2 align-items-end justify-content-center">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="term_id" value="<?php echo $sel_term; ?>">
                    <div class="col-auto">
                        <label class="form-label fw-bold" style="font-size:12.5px;">Method</label>
                        <select name="method" class="form-select form-select-sm">
                            <?php if (trim((string) $gateway['bkash_number']) !== ''): ?><option value="bKash">bKash</option><?php endif; ?>
                            <?php if (trim((string) $gateway['nagad_number']) !== ''): ?><option value="Nagad">Nagad</option><?php endif; ?>
                        </select>
                    </div>
                    <div class="col-auto">
                        <label class="form-label fw-bold" style="font-size:12.5px;">Transaction ID</label>
                        <input type="text" name="trx_id" class="form-control form-control-sm" placeholder="যেমন: 8N7A6B5C4D" required>
                    </div>
                    <div class="col-auto">
                        <button type="submit" name="submit_payment" class="btn btn-sm text-white" style="background:#0f766e;">Submit Payment</button>
                    </div>
                </form>
                <p class="text-muted text-center mt-3 mb-0" style="font-size:12px;">জমা দেওয়ার পর অফিস যাচাই করে Approve করলে Admit Card এখানে দেখা যাবে।</p>
            <?php else: ?>
                <p class="text-center text-muted mb-0">অনুগ্রহ করে সরাসরি স্কুল অফিসে গিয়ে Exam Fee জমা দিন। ফি জমা হলে Admit Card এখানে দেখা যাবে।</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php endif; ?>
