<?php
// admin/result_v2_reports.php - Result Module > Reports & Print Hub
require_once __DIR__ . '/../config/result_v2_engine.php';
require_once __DIR__ . '/partials/result_v2_ui.php';
rv2_ensure_schema($pdo);

$cur_sess = $pdo->query("SELECT session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$sname = (string) ($cur_sess['session_name'] ?? '');

$rep_groups = [
    'Core Results & Transcripts (মূল ফলাফল ও প্রিন্ট)' => [
        ['page' => 'result_students_report_card',    'title' => 'Students Report Card',    'icon' => 'fa-file-lines',     'tone' => '#0d9488', 'pop' => true,  'desc' => 'একক ও শ্রেণিভিত্তিক মার্কশিট প্রিন্ট (Custom Theme সহ)'],
        ['page' => 'result_tabulation_sheet',        'title' => 'Tabulation Sheet',        'icon' => 'fa-table-columns',  'tone' => '#2563eb', 'pop' => true,  'desc' => 'পুরো ক্লাসের সাবজেক্ট ও কম্পোনেন্ট ভিত্তিক ট্যাবুলেশন'],
        ['page' => 'result_students_merit_list',     'title' => 'Students Merit List',     'icon' => 'fa-ranking-star',   'tone' => '#f59e0b', 'pop' => true,  'desc' => 'GPA → Total → Tie-Breaker র‍্যাংকিং ও SMS'],
        ['page' => 'result_students_merit_list&arabic_mode=arabic_only', 'title' => 'Arabic Separate Merit List', 'icon' => 'fa-mosque', 'tone' => '#059669', 'pop' => true, 'desc' => 'নুরানি / নাজেরা / হিফজ আলাদা আরবি মেধাতালিকা'],
        ['page' => 'result_bulk_pdf_export',         'title' => 'Bulk Result PDF Export',  'icon' => 'fa-file-pdf',       'tone' => '#dc2626', 'pop' => true,  'desc' => 'পুরো সেকশনের সব রিপোর্ট কার্ড এক PDF-এ ডাউনলোড'],
        ['page' => 'result_final_aggregated_result', 'title' => 'Final Aggregated Result', 'icon' => 'fa-layer-group',    'tone' => '#6366f1', 'pop' => false, 'desc' => 'একাধিক টার্ম মিলিয়ে বার্ষিক/চূড়ান্ত ফলাফল'],
    ],
    'Analytics & Progress (বিশ্লেষণ ও অগ্রগতি)' => [
        ['page' => 'result_summary_report',     'title' => 'Result Summary (Class & Gender)', 'icon' => 'fa-chart-pie',        'tone' => '#0ea5e9', 'pop' => false, 'desc' => 'ক্লাস ও লিঙ্গভিত্তিক পাশ-ফেলের সারসংক্ষেপ'],
        ['page' => 'result_subject_analysis',   'title' => 'Subject-wise Analysis',           'icon' => 'fa-chart-column',     'tone' => '#8b5cf6', 'pop' => false, 'desc' => 'বিষয়ভিত্তিক পাশ/ফেল ও সর্বোচ্চ নম্বর'],
        ['page' => 'result_student_progress',   'title' => 'Student Progress Tracking',       'icon' => 'fa-chart-line',       'tone' => '#14b8a6', 'pop' => false, 'desc' => 'শিক্ষার্থীর ধারাবাহিক উন্নতির গ্রাফ'],
        ['page' => 'result_section_comparison', 'title' => 'Class/Section Comparison',        'icon' => 'fa-code-compare',     'tone' => '#0284c7', 'pop' => false, 'desc' => 'সেকশনগুলোর মধ্যে ফলাফলের তুলনা'],
        ['page' => 'result_performer_alert',    'title' => 'Top/Bottom Performer Alert',      'icon' => 'fa-bell',             'tone' => '#ea580c', 'pop' => false, 'desc' => 'শীর্ষ ও দুর্বল শিক্ষার্থীদের তালিকা'],
        ['page' => 'result_marks_pending',      'title' => 'Marks Entry Pending Status',      'icon' => 'fa-hourglass-half',   'tone' => '#ca8a04', 'pop' => false, 'desc' => 'কোন সাবজেক্টের মার্ক এন্ট্রি বাকি তা দেখুন'],
        ['page' => 'result_multiyear_cgpa',     'title' => 'Multi-Year CGPA',                 'icon' => 'fa-award',            'tone' => '#475569', 'pop' => false, 'desc' => 'একাধিক সেশনের সমন্বিত সিজিপিএ'],
    ],
];
?>
<?php rv2_render_top_nav('result_v2_reports', $sname); ?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-print me-2 text-primary"></i>Reports &amp; Print Hub</h5>
            <div class="text-muted small">রিপোর্ট কার্ড, ট্যাবুলেশন শিট, মেরিট লিস্ট (আরবি আলাদা সহ), Bulk PDF ও বিশ্লেষণ</div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input type="search" id="rv2RepSearch" class="form-control form-control-sm" style="width:210px;" placeholder="রিপোর্ট খুঁজুন...">
            <a href="index.php?page=result_v2_theme" class="btn btn-sm btn-outline-primary fw-bold"><i class="fa-solid fa-palette me-1"></i>Customize Theme</a>
        </div>
    </div>

    <?php foreach ($rep_groups as $gtitle => $items): ?>
        <div class="rv2-rep-group">
            <h6 class="fw-bold text-dark mt-4 mb-3 border-bottom pb-2"><?php echo htmlspecialchars($gtitle, ENT_QUOTES, 'UTF-8'); ?></h6>
            <div class="row g-3">
                <?php foreach ($items as $it):
                    $base_page = explode('&', $it['page'], 2)[0];
                    if (!perm_page_allowed($pdo, $base_page)) continue;
                    $tone = $it['tone'] ?? '#0d9488';
                    $blob = mb_strtolower($it['title'] . ' ' . $it['desc'], 'UTF-8');
                ?>
                    <div class="col-md-4 col-lg-3 rv2-rep-item" data-search="<?php echo htmlspecialchars($blob, ENT_QUOTES, 'UTF-8'); ?>">
                        <a href="index.php?page=<?php echo htmlspecialchars($it['page'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none d-block h-100">
                            <div class="rv2-action-card d-flex align-items-start gap-3">
                                <span class="rv2-action-icon" style="background:<?php echo $tone; ?>1a;color:<?php echo $tone; ?>;">
                                    <i class="fa-solid <?php echo htmlspecialchars($it['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                                </span>
                                <div class="flex-fill">
                                    <div class="d-flex justify-content-between align-items-start gap-1 mb-1">
                                        <span class="fw-bold text-dark" style="font-size:.9rem;"><?php echo htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if (!empty($it['pop'])): ?><span class="badge bg-success-subtle text-success border border-success-subtle" style="font-size:.65rem;">Popular</span><?php endif; ?>
                                    </div>
                                    <div class="small text-muted"><?php echo htmlspecialchars($it['desc'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </div>
                            </div>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>
<script>
(function(){
    var inp = document.getElementById('rv2RepSearch');
    if (!inp) return;
    inp.addEventListener('input', function(){
        var q = inp.value.toLowerCase().trim();
        document.querySelectorAll('.rv2-rep-item').forEach(function(el){
            el.style.display = (!q || (el.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
        document.querySelectorAll('.rv2-rep-group').forEach(function(g){
            var any = false;
            g.querySelectorAll('.rv2-rep-item').forEach(function(el){ if (el.style.display !== 'none') any = true; });
            g.style.display = any ? '' : 'none';
        });
    });
})();
</script>
