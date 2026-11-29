<?php
// student/seat_plan.php - Exam Fee (Finance Module driven) পরিশোধ থাকলে Seat Plan দেখাবে/প্রিন্ট করা যাবে
require_once __DIR__ . '/../config/exam_fee_helpers.php';
require_once __DIR__ . '/../config/seat_card_helper.php';
require_once __DIR__ . '/../config/admission_fee_helpers.php';
ef_ensure_tables($pdo);
af_ensure_tables($pdo);

function splv($val): string { return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8'); }

$terms_stmt = $pdo->prepare("SELECT id, term_name FROM exam_terms WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
$terms_stmt->execute([(int) $student['session_id']]);
$terms = $terms_stmt->fetchAll();

$parts_stmt = $pdo->prepare("SELECT id, part_name FROM exam_parts WHERE session_id = ? AND status = 'Active' ORDER BY rank ASC");
$parts_stmt->execute([(int) $student['session_id']]);
$parts = $parts_stmt->fetchAll();

$sel_term  = (int) ($_GET['term_id'] ?? ($terms[0]['id'] ?? 0));
$sel_part  = (int) ($_GET['part_id'] ?? 0);
$sel_color = (($_GET['color_mode'] ?? 'color') === 'grayscale') ? 'grayscale' : 'color';
$sel_photo = !empty($_GET['show_photo']) ? 1 : 0;
$sp_student_tpls = [
    'modern_card'    => 'Modern Card',
    'ribbon_10up'    => 'Ribbon Compact',
    'bench_bold_8up' => 'Bench Bold Label',
];
$sel_tpl = sc_normalize_seat_template($_GET['template'] ?? 'modern_card');
if (!isset($sp_student_tpls[$sel_tpl])) { $sel_tpl = 'modern_card'; }

$pay_msg = '';
$pay_err = '';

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
                    $pay_msg = 'আপনার পেমেন্ট তথ্য জমা হয়েছে — স্কুল অফিস যাচাই করার পর Seat Plan এখানে দেখা যাবে।';
                }
            }
        }
        $sel_term = $p_term;
    }
}

$eligibility = $sel_term ? ef_is_eligible($pdo, (int) $student['session_id'], $sel_term, (int) $student['class_id'], (int) $student['id']) : ['eligible' => false, 'amount' => 0, 'claim' => null];
$gateway = ef_gateway_settings($pdo);
// Global Settings > Payment Gateway Settings এ এই Term-এর Account Head "অনলাইনে নেওয়া হবে"
// বলে টিক দেওয়া না থাকলে ম্যানুয়াল পেমেন্টের ফর্মও দেখানো হবে না (অফিসে জমা দিতে হবে)
if (!af_head_online_allowed(af_gateway_settings($pdo), (int) ($eligibility['ac_head_id'] ?? 0))) {
    $gateway['is_enabled'] = 0;
}

$term_name = '';
foreach ($terms as $t) { if ((int) $t['id'] === $sel_term) { $term_name = $t['term_name']; break; } }
$part_name = '';
foreach ($parts as $p) { if ((int) $p['id'] === $sel_part) { $part_name = $p['part_name']; break; } }

// Room তথ্য — Admin Exam Seat Plan জেনারেট করার সময় সেভ হলে এখান থেকে পাওয়া যাবে
$room = '';
if ($eligibility['eligible']) {
    $r_stmt = $pdo->prepare(
        "SELECT room FROM exam_seat_rooms WHERE session_id = ? AND term_id = ? AND part_id = ? AND class_id = ? AND (shift_id = 0 OR shift_id = ?) AND (section_id = 0 OR section_id = ?) ORDER BY (shift_id > 0) DESC, (section_id > 0) DESC LIMIT 1"
    );
    $r_stmt->execute([(int) $student['session_id'], $sel_term, $sel_part, (int) $student['class_id'], (int) $student['shift_id'], (int) $student['section_id']]);
    $room = (string) ($r_stmt->fetchColumn() ?: '');
}

$class_name   = sp_lookup_name($pdo, 'academic_classes', $student['class_id'] ?: null);
$section_name = sp_lookup_name($pdo, 'academic_sections', $student['section_id'] ?: null);
$shift_name   = sp_lookup_name($pdo, 'academic_shifts', $student['shift_id'] ?: null);
$group_name   = !empty($student['group_id']) ? sp_lookup_name($pdo, 'academic_groups', (int) $student['group_id']) : '';
if ($group_name === '—') { $group_name = ''; }
$institute = $pdo->query("SELECT institute_name, logo_path FROM institute_settings WHERE id = 1")->fetch();
$st_bid = !empty($student['branch_id']) ? (int) $student['branch_id'] : 0;
if ($st_bid > 0) {
    $st_br_stmt = $pdo->prepare("SELECT branch_name FROM branches WHERE id = ? LIMIT 1");
    $st_br_stmt->execute([$st_bid]);
    $st_branch = $st_br_stmt->fetch();
} else {
    $st_branch = $pdo->query("SELECT branch_name FROM branches WHERE status = 'Active' ORDER BY id ASC LIMIT 1")->fetch();
}
$sp_ac_settings = ac_load_settings($pdo, $st_bid);
$sp_inst_name = trim((string) ($sp_ac_settings['custom_institute_name'] ?? ''))
    ?: (trim((string) ($st_branch['branch_name'] ?? '')) ?: trim((string) ($institute['institute_name'] ?? '')));
$sp_logo_path = trim((string) ($sp_ac_settings['logo_path'] ?? ''))
    ?: trim((string) ($institute['logo_path'] ?? ''));
$st_show_powered = erp_branding_resolve_show('seat_plan', !isset($sp_ac_settings['show_powered_by_seat']) || !empty($sp_ac_settings['show_powered_by_seat']));
?>
<?php if (!$terms): ?>
    <div class="card-custom text-center py-5">
        <i class="fa-solid fa-table-cells-large" style="font-size:48px;color:#14b8a6;"></i>
        <p class="text-muted mt-2 mb-0">এখনো কোনো Exam Term তৈরি করা হয়নি।</p>
    </div>
<?php else: ?>

<div class="card-custom no-print">
    <form method="GET" class="row g-2 align-items-end">
        <input type="hidden" name="page" value="seat_plan">
        <div class="col-auto">
            <label class="form-label fw-bold" style="font-size:12.5px;">Exam Term</label>
            <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($terms as $t): ?>
                    <option value="<?php echo (int) $t['id']; ?>" <?php echo (int) $t['id'] === $sel_term ? 'selected' : ''; ?>><?php echo splv($t['term_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php if ($parts): ?>
        <div class="col-auto">
            <label class="form-label fw-bold" style="font-size:12.5px;">Part</label>
            <select name="part_id" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0">-- N/A --</option>
                <?php foreach ($parts as $p): ?>
                    <option value="<?php echo (int) $p['id']; ?>" <?php echo (int) $p['id'] === $sel_part ? 'selected' : ''; ?>><?php echo splv($p['part_name']); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col-auto">
            <label class="form-label fw-bold" style="font-size:12.5px;">Template</label>
            <select name="template" data-ss="off" class="form-select form-select-sm" onchange="this.form.submit()">
                <?php foreach ($sp_student_tpls as $tk => $tlbl): ?>
                    <option value="<?php echo splv($tk); ?>"<?php echo $sel_tpl === $tk ? ' selected' : ''; ?>><?php echo splv($tlbl); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label fw-bold" style="font-size:12.5px;">Mode</label>
            <select name="color_mode" data-ss="off" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="color"<?php echo $sel_color === 'color' ? ' selected' : ''; ?>>Color</option>
                <option value="grayscale"<?php echo $sel_color === 'grayscale' ? ' selected' : ''; ?>>Grayscale (B&amp;W)</option>
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label fw-bold" style="font-size:12.5px;">Photo</label>
            <select name="show_photo" data-ss="off" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="0"<?php echo $sel_photo === 0 ? ' selected' : ''; ?>>Without Photo</option>
                <option value="1"<?php echo $sel_photo === 1 ? ' selected' : ''; ?>>With Photo</option>
            </select>
        </div>
    </form>
</div>

<?php if ($pay_msg): ?><div class="alert alert-success py-2"><?php echo splv($pay_msg); ?></div><?php endif; ?>
<?php if ($pay_err): ?><div class="alert alert-danger py-2"><?php echo splv($pay_err); ?></div><?php endif; ?>

<?php if ($eligibility['eligible']): ?>
    <!-- ================= SEAT PLAN CARD ================= -->
    <?php echo sc_css($sel_tpl); ?>
    <style>
        .sp-stu-stage .sc-page-10up, .sp-stu-stage .sc-page-8up {
            width: auto !important; min-height: 0 !important; border: none !important;
            display: flex !important; justify-content: center; padding: 4px !important;
        }
        @media print {
            .sp-stu-stage .sc-page-10up { display: grid !important; width: 210mm !important; }
            .sp-stu-stage .sc-page-8up { display: grid !important; width: 210mm !important; }
        }
    </style>

    <div class="no-print d-flex justify-content-end mb-3">
        <button type="button" class="btn text-white fw-bold" style="background:#0f766e;" onclick="window.print()"><i class="fa-solid fa-print me-1"></i>Print / Download</button>
    </div>

    <div class="sp-stu-stage">
    <?php
    $sp_year_val = (sp_lookup_name($pdo, 'academic_sessions', $student['session_id'] ?: null) ?: date('Y'));
    echo sc_render_seat_plan([[
        'institute' => $sp_inst_name, 'logo' => $sp_logo_path,
        'room' => $room, 'term' => $term_name, 'part' => $part_name, 'year' => $sp_year_val,
        'name' => $student['name_en'], 'class' => $class_name, 'shift' => $shift_name,
        'section' => $section_name, 'group' => $group_name,
        'roll' => $student['roll_no'], 'student_id' => $student['student_id'],
        'photo' => $student['photo_path'] ?? '', 'show_photo' => ($sel_photo === 1), 'show_powered_by' => $st_show_powered,
    ]], [
        'template' => $sel_tpl, 'color_mode' => $sel_color,
        'institute' => $sp_inst_name, 'logo' => $sp_logo_path,
        'term' => $term_name, 'part' => $part_name, 'year' => $sp_year_val,
        'show_photo' => ($sel_photo === 1), 'show_powered_by' => $st_show_powered,
    ]);
    ?>
    </div>

    <?php if ($room === ''): ?>
        <p class="text-muted text-center mt-2" style="font-size:12.5px;">এখনো Room নাম্বার নির্ধারণ করা হয়নি — নির্ধারণ হলে এখানে দেখা যাবে।</p>
    <?php endif; ?>

<?php else: ?>
    <!-- ================= FEE DUE — PAYMENT GATE ================= -->
    <div class="card-custom">
        <div class="text-center mb-3">
            <i class="fa-solid fa-lock" style="font-size:40px;color:#f59e0b;"></i>
            <h6 class="fw-bold mt-2">এই টার্মের Exam Fee এখনো পরিশোধ হয়নি</h6>
            <p class="text-muted mb-0">Exam Fee (<?php echo splv($eligibility['ac_head'] ?: 'Exam Fee'); ?>): <strong><?php echo number_format((float) $eligibility['amount'], 2); ?> ৳</strong></p>
        </div>

        <?php $claim = $eligibility['claim'] ?? null; ?>
        <?php if ($claim && $claim['status'] === 'Pending'): ?>
            <div class="alert alert-warning text-center py-2">
                আপনার <?php echo splv($claim['method']); ?> পেমেন্ট (Trx ID: <?php echo splv($claim['trx_id']); ?>) যাচাইয়ের অপেক্ষায় আছে। অফিস থেকে যাচাই সম্পন্ন হলে এখানেই Seat Plan দেখা যাবে।
            </div>
        <?php else: ?>
            <?php if ($claim && $claim['status'] === 'Rejected'): ?>
                <div class="alert alert-danger text-center py-2">
                    আপনার আগের পেমেন্ট তথ্য Reject হয়েছে। সঠিক তথ্য দিয়ে আবার জমা দিন, অথবা সরাসরি অফিসে যোগাযোগ করুন।
                </div>
            <?php endif; ?>

            <?php
            $sp_auto_gw = af_gateway_settings($pdo);
            $sp_auto_ready = af_head_online_allowed($sp_auto_gw, (int) ($eligibility['ac_head_id'] ?? 0)) && af_auto_gateway_ready($sp_auto_gw);
            $sp_auto_label = af_provider_label($sp_auto_gw['auto_provider'] ?? 'sslcommerz');
            ?>
            <?php if ($sp_auto_ready): ?>
                <div class="text-center mb-3">
                    <a href="exam_fee_payment_init.php?term_id=<?php echo $sel_term; ?>&return=seat_plan" class="btn btn-lg fw-bold text-white" style="background:#0f766e;">
                        <i class="fa-solid fa-globe me-1"></i> Pay Online (via <?php echo splv($sp_auto_label); ?>)
                    </a>
                    <p class="text-muted mt-2 mb-0" style="font-size:12.5px;">Card / bKash / Nagad / Rocket দিয়ে সরাসরি পে করুন — পেমেন্ট সফল হলে সাথে সাথেই Seat Plan আনলক হয়ে যাবে।</p>
                </div>
                <?php if (!empty($gateway['is_enabled']) && (trim((string) $gateway['bkash_number']) !== '' || trim((string) $gateway['nagad_number']) !== '')): ?>
                    <hr class="my-3">
                    <p class="text-muted text-center mb-2" style="font-size:12.5px;">অথবা ম্যানুয়ালি bKash/Nagad এ পাঠিয়ে Transaction ID জমা দিন —</p>
                <?php endif; ?>
            <?php endif; ?>

            <?php if (!empty($gateway['is_enabled']) && (trim((string) $gateway['bkash_number']) !== '' || trim((string) $gateway['nagad_number']) !== '')): ?>
                <div class="p-3 rounded mb-3" style="background:#ecfdf5;">
                    <?php if (trim((string) $gateway['bkash_number']) !== ''): ?>
                        <div class="mb-1"><strong>bKash (<?php echo splv($gateway['bkash_type']); ?>):</strong> <?php echo splv($gateway['bkash_number']); ?></div>
                    <?php endif; ?>
                    <?php if (trim((string) $gateway['nagad_number']) !== ''): ?>
                        <div class="mb-1"><strong>Nagad (<?php echo splv($gateway['nagad_type']); ?>):</strong> <?php echo splv($gateway['nagad_number']); ?></div>
                    <?php endif; ?>
                    <?php if (trim((string) $gateway['instructions']) !== ''): ?>
                        <div class="text-muted mt-2" style="font-size:12.5px;"><?php echo nl2br(splv($gateway['instructions'])); ?></div>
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
                <p class="text-muted text-center mt-3 mb-0" style="font-size:12px;">জমা দেওয়ার পর অফিস যাচাই করে Approve করলে Seat Plan এখানে দেখা যাবে।</p>
            <?php else: ?>
                <p class="text-center text-muted mb-0">অনুগ্রহ করে সরাসরি স্কুল অফিসে গিয়ে Exam Fee জমা দিন। ফি জমা হলে Seat Plan এখানে দেখা যাবে।</p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php endif; ?>
