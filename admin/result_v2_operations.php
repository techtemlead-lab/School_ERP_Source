<?php
// admin/result_v2_operations.php - Result Module > Exam Operations Hub
require_once __DIR__ . '/../config/result_v2_engine.php';
require_once __DIR__ . '/partials/result_v2_ui.php';
rv2_ensure_schema($pdo);

$cur_sess = $pdo->query("SELECT session_name FROM academic_sessions WHERE is_current_session = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$sname = (string) ($cur_sess['session_name'] ?? '');
$strict_gate = rc_strict_elig_att_gate($pdo);

$ops_groups = [
    'Before Exam (পরীক্ষার পূর্ব প্রস্তুতি)' => [
        ['page' => 'result_exam_routine',          'title' => 'Exam Routine',           'icon' => 'fa-calendar-days',    'tone' => '#0ea5e9', 'desc' => 'পরীক্ষার সময়সূচি তৈরি ও প্রিন্ট'],
        ['page' => 'result_download_admit_card',   'title' => 'Download Admit Card',    'icon' => 'fa-id-card',          'tone' => '#0d9488', 'desc' => 'প্রবেশপত্র জেনারেট ও প্রিন্ট'],
        ['page' => 'result_admit_card_customize',  'title' => 'Customize Admit Card',   'icon' => 'fa-sliders',          'tone' => '#6366f1', 'desc' => 'অ্যাডমিট কার্ডের নির্দেশনা ও ডিজাইন'],
        ['page' => 'result_exam_seat_plan',        'title' => 'Exam Seat Plan',         'icon' => 'fa-chair',            'tone' => '#f59e0b', 'desc' => 'রুম ও আসন বিন্যাস তৈরি'],
    ],
    'Blank Sheets (খাতা ও হাজিরা শিট)' => [
        ['page' => 'result_attendance_blank_sheet',  'title' => 'Attendance Blank Sheet',  'icon' => 'fa-clipboard-list', 'tone' => '#10b981', 'desc' => 'স্বাক্ষরের জন্য ফাঁকা হাজিরা শিট'],
        ['page' => 'result_marks_entry_blank_sheet', 'title' => 'Marks Entry Blank Sheet', 'icon' => 'fa-table',          'tone' => '#2563eb', 'desc' => 'কাস্টম কলামসহ ফাঁকা নম্বর শিট'],
    ],
    'Eligibility, Attendance & Fees' => [
        ['page' => 'result_exam_eligibility',    'title' => 'Exam Eligibility',          'icon' => 'fa-user-check',     'tone' => '#8b5cf6', 'desc' => $strict_gate ? 'বাধ্যতামূলক (Strict Gate ON)' : 'ঐচ্ছিক (Strict Gate OFF)'],
        ['page' => 'result_attendance_subject',  'title' => 'Attendance (Subject)',      'icon' => 'fa-check-double',   'tone' => '#14b8a6', 'desc' => 'বিষয়ভিত্তিক পরীক্ষার উপস্থিতি'],
        ['page' => 'result_attendance_exam',     'title' => 'Attendance (Exam)',         'icon' => 'fa-users-viewfinder','tone' => '#0284c7', 'desc' => 'পুরো পরীক্ষার একসাথে উপস্থিতি'],
        ['page' => 'result_exam_fee_settings',   'title' => 'Exam Fee Gateway Settings', 'icon' => 'fa-gear',           'tone' => '#64748b', 'desc' => 'অনলাইন পরীক্ষার ফি গেটওয়ে'],
        ['page' => 'result_exam_fee_collection', 'title' => 'Exam Fee Online Payments',  'icon' => 'fa-money-bill-wave','tone' => '#059669', 'desc' => 'পরীক্ষার ফি পেমেন্ট তালিকা'],
    ],
    'Marks Entry Alternatives & Formative (বিকল্প মার্কস এন্ট্রি ও ফরমেটিভ)' => [
        ['page' => 'result_marks_entry_subject', 'title' => 'Marks Entry (Subject)',     'icon' => 'fa-table-list',     'tone' => '#0ea5e9', 'desc' => 'পুরনো এক-পার্ট বিষয়ভিত্তিক মার্কস এন্ট্রি'],
        ['page' => 'result_marks_entry_exam',    'title' => 'Marks Entry (Exam Wise)',   'icon' => 'fa-list-check',     'tone' => '#2563eb', 'desc' => 'একসাথে একাধিক বিষয়ের মার্কস এন্ট্রি'],
        ['page' => 'result_formative_entry',     'title' => 'Formative / CT Marks Entry','icon' => 'fa-pen-ruler',      'tone' => '#10b981', 'desc' => 'ক্লাস টেস্ট ও ফরমেটিভ মূল্যায়ন এন্ট্রি'],
        ['page' => 'result_formative_report',    'title' => 'Formative / CT Report',     'icon' => 'fa-file-waveform',  'tone' => '#0f766e', 'desc' => 'ফরমেটিভ ও ক্লাস টেস্ট রিপোর্ট প্রিন্ট'],
        ['page' => 'result_formative_settings',  'title' => 'Formative / CT Settings',   'icon' => 'fa-sliders',        'tone' => '#64748b', 'desc' => 'ফরমেটিভ ও ক্লাস টেস্টের নিয়ম সেটআপ'],
    ],
    'Publish, Lock & Assignment Controls (পাবলিশ, লক ও শিক্ষক এসাইন)' => [
        ['page' => 'result_term_settings',         'title' => 'Term Publish Settings',   'icon' => 'fa-globe',          'tone' => '#0d9488', 'desc' => 'ওয়েবসাইটে রেজাল্ট পাবলিশ / আনপাবলিশ'],
        ['page' => 'result_lock_control',          'title' => 'Result Lock / Unlock',    'icon' => 'fa-lock',           'tone' => '#dc2626', 'desc' => 'ফলাফল প্রকাশের পর মার্কস এন্ট্রি লক করুন'],
        ['page' => 'result_assign_subject_teacher','title' => 'Assign Subject to Teacher','icon' => 'fa-user-tie',      'tone' => '#6366f1', 'desc' => 'শিক্ষকদের বিষয় ও ক্লাস নির্ধারণ করুন'],
        ['page' => 'result_working_days',          'title' => 'Working Days',            'icon' => 'fa-calendar-week',  'tone' => '#ca8a04', 'desc' => 'মোট কার্যদিবস সেট করুন (রিপোর্ট কার্ডের জন্য)'],
        ['page' => 'result_merit_tiebreaker',      'title' => 'Merit Tie-Breaker',       'icon' => 'fa-scale-balanced', 'tone' => '#7c3aed', 'desc' => 'সমান নম্বরে মেধাক্রম নির্ধারণের নিয়ম'],
        ['page' => 'result_settings',              'title' => 'Legacy Master Settings',  'icon' => 'fa-wrench',         'tone' => '#475569', 'desc' => 'পুরনো রেজাল্ট মাস্টার সেটিংস'],
    ],
];
?>
<?php rv2_render_top_nav('result_v2_operations', $sname, ['strict_gate' => $strict_gate]); ?>
<div class="card-custom">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-clipboard-check me-2 text-primary"></i>Exam Operations Hub</h5>
            <div class="text-muted small">রুটিন, অ্যাডমিট কার্ড, সিট প্ল্যান, ব্ল্যাংক শিট ও ঐচ্ছিক উপস্থিতি/ফি পরিচালনা</div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input type="search" id="rv2OpsSearch" class="form-control form-control-sm" style="width:210px;" placeholder="অপারেশন খুঁজুন...">
            <a href="index.php?page=result_v2_marks_entry" class="btn btn-sm btn-success fw-bold"><i class="fa-solid fa-pen-to-square me-1"></i>Unified Marks Entry</a>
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
        <div class="rv2-ops-group">
            <h6 class="fw-bold text-dark mt-4 mb-3 border-bottom pb-2"><?php echo htmlspecialchars($gtitle, ENT_QUOTES, 'UTF-8'); ?></h6>
            <div class="row g-3">
                <?php foreach ($items as $it): if (!perm_page_allowed($pdo, $it['page'])) continue;
                    $tone = $it['tone'] ?? '#0d9488';
                    $blob = mb_strtolower($it['title'] . ' ' . $it['desc'], 'UTF-8');
                ?>
                    <div class="col-md-4 col-lg-3 rv2-ops-item" data-search="<?php echo htmlspecialchars($blob, ENT_QUOTES, 'UTF-8'); ?>">
                        <a href="index.php?page=<?php echo htmlspecialchars($it['page'], ENT_QUOTES, 'UTF-8'); ?>" class="text-decoration-none d-block h-100">
                            <div class="rv2-action-card d-flex align-items-start gap-3">
                                <span class="rv2-action-icon" style="background:<?php echo $tone; ?>1a;color:<?php echo $tone; ?>;">
                                    <i class="fa-solid <?php echo htmlspecialchars($it['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                                </span>
                                <div>
                                    <div class="fw-bold text-dark mb-1" style="font-size:.9rem;"><?php echo htmlspecialchars($it['title'], ENT_QUOTES, 'UTF-8'); ?></div>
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
    var inp = document.getElementById('rv2OpsSearch');
    if (!inp) return;
    inp.addEventListener('input', function(){
        var q = inp.value.toLowerCase().trim();
        document.querySelectorAll('.rv2-ops-item').forEach(function(el){
            el.style.display = (!q || (el.getAttribute('data-search') || '').indexOf(q) !== -1) ? '' : 'none';
        });
        document.querySelectorAll('.rv2-ops-group').forEach(function(g){
            var any = false;
            g.querySelectorAll('.rv2-ops-item').forEach(function(el){ if (el.style.display !== 'none') any = true; });
            g.style.display = any ? '' : 'none';
        });
    });
})();
</script>
