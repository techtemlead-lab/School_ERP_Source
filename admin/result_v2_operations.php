<?php
// admin/result_v2_operations.php - Result Module > Exam Operations Hub
require_once __DIR__ . '/../config/result_v2_engine.php';
rv2_ensure_schema($pdo);

$strict_gate = rc_strict_elig_att_gate($pdo);

$ops_groups = [
    'Before Exam (পরীক্ষার পূর্ব প্রস্তুতি)' => [
        ['page' => 'result_exam_routine',          'title' => 'Exam Routine',           'icon' => 'fa-calendar-days',    'desc' => 'পরীক্ষার সময়সূচি তৈরি ও প্রিন্ট'],
        ['page' => 'result_download_admit_card',   'title' => 'Download Admit Card',    'icon' => 'fa-id-card',          'desc' => 'প্রবেশপত্র জেনারেট ও প্রিন্ট'],
        ['page' => 'result_admit_card_customize',  'title' => 'Customize Admit Card',   'icon' => 'fa-sliders',          'desc' => 'অ্যাডমিট কার্ডের নির্দেশনা ও ডিজাইন'],
        ['page' => 'result_exam_seat_plan',        'title' => 'Exam Seat Plan',         'icon' => 'fa-chair',            'desc' => 'রুম ও আসন বিন্যাস তৈরি'],
    ],
    'Blank Sheets (খাতা ও হাজিরা শিট)' => [
        ['page' => 'result_attendance_blank_sheet',  'title' => 'Attendance Blank Sheet',  'icon' => 'fa-clipboard-list', 'desc' => 'স্বাক্ষরের জন্য ফাঁকা হাজিরা শিট'],
        ['page' => 'result_marks_entry_blank_sheet', 'title' => 'Marks Entry Blank Sheet', 'icon' => 'fa-table',          'desc' => 'কাস্টম কলামসহ ফাঁকা নম্বর শিট'],
    ],
    'Eligibility, Attendance & Fees' => [
        ['page' => 'result_exam_eligibility',    'title' => 'Exam Eligibility',          'icon' => 'fa-user-check',     'desc' => $strict_gate ? 'বাধ্যতামূলক (Strict Gate ON)' : 'ঐচ্ছিক (Strict Gate OFF)'],
        ['page' => 'result_attendance_subject',  'title' => 'Attendance (Subject)',      'icon' => 'fa-check-double',   'desc' => 'বিষয়ভিত্তিক পরীক্ষার উপস্থিতি'],
        ['page' => 'result_attendance_exam',     'title' => 'Attendance (Exam)',         'icon' => 'fa-users-viewfinder','desc' => 'পুরো পরীক্ষার একসাথে উপস্থিতি'],
        ['page' => 'result_exam_fee_settings',   'title' => 'Exam Fee Gateway Settings', 'icon' => 'fa-gear',           'desc' => 'অনলাইন পরীক্ষার ফি গেটওয়ে'],
        ['page' => 'result_exam_fee_collection', 'title' => 'Exam Fee Online Payments',  'icon' => 'fa-money-bill-wave','desc' => 'পরীক্ষার ফি পেমেন্ট তালিকা'],
    ],
];
?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-primary mb-0"><i class="fa-solid fa-clipboard-check me-2"></i>Exam Operations Hub</h4>
            <div class="text-muted small">রুটিন, অ্যাডমিট কার্ড, সিট প্ল্যান, ব্ল্যাংক শিট ও ঐচ্ছিক উপস্থিতি/ফি পরিচালনা</div>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=result_v2_dashboard" class="btn btn-sm btn-outline-secondary">Result Studio</a>
            <a href="index.php?page=result_v2_marks_entry" class="btn btn-sm btn-success">Unified Marks Entry</a>
        </div>
    </div>

    <?php if (!$strict_gate): ?>
        <div class="alert alert-success py-2 small">
            <i class="fa-solid fa-circle-check me-1"></i>
            <strong>Simplified Mode সক্রিয়:</strong> Exam Eligibility ও Attendance এখন বাধ্যতামূলক নয় — আপনি চাইলে সরাসরি <strong>Unified Marks Entry</strong> থেকে মার্কস ও অনুপস্থিতি দিতে পারেন।
            (<a href="index.php?page=result_v2_theme" class="fw-bold">Result Theme &amp; Settings</a> থেকে পরিবর্তন করা যাবে)
        </div>
    <?php endif; ?>

    <?php foreach ($ops_groups as $gtitle => $items): ?>
        <h6 class="fw-bold text-dark mt-4 mb-2 border-bottom pb-1"><?php echo htmlspecialchars($gtitle, ENT_QUOTES, 'UTF-8'); ?></h6>
        <div class="row g-3">
            <?php foreach ($items as $it): if (!perm_page_allowed($pdo, $it['page'])) continue; ?>
                <div class="col-md-4 col-lg-3">
                    <a href="index.php?page=<?php echo htmlspecialchars($it['page'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none">
                        <div class="border rounded-3 p-3 h-100 bg-light">
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <i class="fa-solid <?php echo htmlspecialchars($it['icon'], ENT_QUOTES, 'UTF-8'); ?> text-primary fs-5"></i>
                                <span class="fw-bold text-dark"><?php echo htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                            </div>
                            <div class="small text-muted"><?php echo htmlspecialchars($it['desc'], ENT_QUOTES, 'UTF-8'); ?></div>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>
