<?php
// admin/result_v2_reports.php - Result Module > Reports & Print Hub
require_once __DIR__ . '/../config/result_v2_engine.php';
rv2_ensure_schema($pdo);

$rep_groups = [
    'Core Results & Transcripts (মূল ফলাফল ও প্রিন্ট)' => [
        ['page' => 'result_students_report_card',    'title' => 'Students Report Card',    'icon' => 'fa-file-lines',     'desc' => 'একক ও শ্রেণিভিত্তিক মার্কশিট প্রিন্ট (Custom Theme সহ)'],
        ['page' => 'result_tabulation_sheet',        'title' => 'Tabulation Sheet',        'icon' => 'fa-table-columns',  'desc' => 'পুরো ক্লাসের সাবজেক্ট ও কম্পোনেন্ট ভিত্তিক ট্যাবুলেশন'],
        ['page' => 'result_students_merit_list',     'title' => 'Students Merit List',     'icon' => 'fa-ranking-star',   'desc' => 'GPA → Total → Tie-Breaker র‍্যাংকিং ও SMS'],
        ['page' => 'result_students_merit_list&arabic_mode=arabic_only', 'title' => 'Arabic Separate Merit List', 'icon' => 'fa-mosque', 'desc' => 'নুরানি / নাজেরা / হিফজ আলাদা আরবি মেধাতালিকা'],
        ['page' => 'result_bulk_pdf_export',         'title' => 'Bulk Result PDF Export',  'icon' => 'fa-file-pdf',       'desc' => 'পুরো সেকশনের সব রিপোর্ট কার্ড এক PDF-এ ডাউনলোড'],
        ['page' => 'result_final_aggregated_result', 'title' => 'Final Aggregated Result', 'icon' => 'fa-layer-group',    'desc' => 'একাধিক টার্ম মিলিয়ে বার্ষিক/চূড়ান্ত ফলাফল'],
    ],
    'Analytics & Progress (বিশ্লেষণ ও অগ্রগতি)' => [
        ['page' => 'result_summary_report',     'title' => 'Result Summary (Class & Gender)', 'icon' => 'fa-chart-pie',        'desc' => 'ক্লাস ও লিঙ্গভিত্তিক পাশ-ফেলের সারসংক্ষেপ'],
        ['page' => 'result_subject_analysis',   'title' => 'Subject-wise Analysis',           'icon' => 'fa-chart-column',     'desc' => 'বিষয়ভিত্তিক পাশ/ফেল ও সর্বোচ্চ নম্বর'],
        ['page' => 'result_student_progress',   'title' => 'Student Progress Tracking',       'icon' => 'fa-chart-line',       'desc' => 'শিক্ষার্থীর ধারাবাহিক উন্নতির গ্রাফ'],
        ['page' => 'result_section_comparison', 'title' => 'Class/Section Comparison',        'icon' => 'fa-code-compare',     'desc' => 'সেকশনগুলোর মধ্যে ফলাফলের তুলনা'],
        ['page' => 'result_performer_alert',    'title' => 'Top/Bottom Performer Alert',      'icon' => 'fa-bell',             'desc' => 'শীর্ষ ও দুর্বল শিক্ষার্থীদের তালিকা'],
        ['page' => 'result_marks_pending',      'title' => 'Marks Entry Pending Status',      'icon' => 'fa-hourglass-half',   'desc' => 'কোন সাবজেক্টের মার্ক এন্ট্রি বাকি তা দেখুন'],
        ['page' => 'result_multiyear_cgpa',     'title' => 'Multi-Year CGPA',                 'icon' => 'fa-award',            'desc' => 'একাধিক সেশনের সমন্বিত সিজিপিএ'],
    ],
];
?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-primary mb-0"><i class="fa-solid fa-print me-2"></i>Reports &amp; Print Hub</h4>
            <div class="text-muted small">রিপোর্ট কার্ড, ট্যাবুলেশন শিট, মেরিট লিস্ট (আরবি আলাদা সহ), Bulk PDF ও বিশ্লেষণ</div>
        </div>
        <div class="d-flex gap-2">
            <a href="index.php?page=result_v2_dashboard" class="btn btn-sm btn-outline-secondary">Result Studio</a>
            <a href="index.php?page=result_v2_theme" class="btn btn-sm btn-outline-primary"><i class="fa-solid fa-palette me-1"></i>Customize Theme</a>
        </div>
    </div>

    <?php foreach ($rep_groups as $gtitle => $items): ?>
        <h6 class="fw-bold text-dark mt-4 mb-2 border-bottom pb-1"><?php echo htmlspecialchars($gtitle, ENT_QUOTES, 'UTF-8'); ?></h6>
        <div class="row g-3">
            <?php foreach ($items as $it):
                $base_page = explode('&', $it['page'], 2)[0];
                if (!perm_page_allowed($pdo, $base_page)) continue;
            ?>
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
