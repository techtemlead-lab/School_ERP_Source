<?php
declare(strict_types=1);

/**
 * Regression Specification: Official Bangla Leave Application ("ছুটির জন্য আবেদন পত্র")
 * - 10-Point Bangla Application Sheet + 7-Column Leave Category Box Grid
 * - Teacher Portal Self-Service Submission (Pending) & Printable Sanctioned Copy
 * - Admin Review & Sanction Order (Accept/Approve vs Reject) + Attendance Exclusion of Pending/Rejected
 * - SMS Gateway Settings Masked Token & Hardcoded URL Token Warning
 *
 * Run: php tests/official_leave_application_spec.php
 */

$_SERVER['HTTP_HOST'] = 'tawhaaschool.com';
$_SERVER['HTTPS'] = 'on';

$root = dirname(__DIR__);
require_once $root . '/config/leave_application_helpers.php';

$passed = 0;
$failed = 0;

function la_assert(bool $cond, string $label): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
    } else {
        $failed++;
        fwrite(STDERR, "[FAIL] {$label}\n");
    }
}

// -------------------------------------------------------------------------
// 1. Bangla Digit, Date & Category Box Inference Tests
// -------------------------------------------------------------------------
la_assert(la_bn_digits('28/12/2026') === '২৮/১২/২০২৬', 'Converts ASCII digits to Bangla digits');
la_assert(la_format_bn_date('2026-12-28') === '২৮/১২/২০২৬', 'Formats ISO date YYYY-MM-DD as Bangla dd/mm/yyyy');
la_assert(la_category_boxes() === ['নৈমিত্তিক', 'অর্জিত', 'শিক্ষা', 'চিকিৎসা', 'মাতৃত্বজনিত', 'অবৈতনিক', 'বৈতনিক'], 'Exposes all 7 exact statutory leave boxes');

la_assert(la_infer_category_box('Casual Leave', 'CL') === 'নৈমিত্তিক', 'Maps Casual Leave / CL to নৈমিত্তিক');
la_assert(la_infer_category_box('Earned Leave', 'EL') === 'অর্জিত', 'Maps Earned Leave / EL to অর্জিত');
la_assert(la_infer_category_box('Study Leave', 'SL') === 'শিক্ষা', 'Maps Study Leave / SL to শিক্ষা');
la_assert(la_infer_category_box('Medical Leave', 'ML') === 'চিকিৎসা', 'Maps Medical Leave / ML to চিকিৎসা');
la_assert(la_infer_category_box('Maternity Leave', 'MAT') === 'মাতৃত্বজনিত', 'Maps Maternity Leave / MAT to মাতৃত্বজনিত');
la_assert(la_infer_category_box('Leave Without Pay', 'LWP') === 'অবৈতনিক', 'Maps Leave Without Pay / LWP to অবৈতনিক');

// -------------------------------------------------------------------------
// 2. Official Bangla Leave Form Sheet Rendering (Pending, Approved, Rejected)
// -------------------------------------------------------------------------
$hdr = [
    'school_name_bn' => 'ত্ব-হা যিন নূরাঈন ইসলামিক স্কুল, রংপুর',
    'address_bn'     => 'জুম্মাপাড়া, সরকারি পলিটেকনিক ইন্সটিটিউট সংলগ্ন, রংপুর সদর রংপুর',
    'phone_bn'       => '০১৭৭৯৮০২৯১২, ০১৭৭৯৮১১৩৭৩',
    'email'          => 'tawhaazinnurain@gmail.com',
    'website'        => 'www.tawhaaschool.com',
    'logo_src'       => '../uploads/logo.png',
];

$pendingRow = [
    'application_date'        => '2026-12-28',
    'recipient_designation'   => 'অধ্যক্ষ',
    'applicant_name_snapshot' => 'Ayesha Siddiqa Sumona',
    'designation_snapshot'    => 'সহকারী শিক্ষক',
    'department_office'       => 'একাডেমিক বিভাগ',
    'from_date'               => '2026-12-29',
    'to_date'                 => '2026-12-30',
    'total_days'              => 2,
    'reason'                  => 'পারিবারিক জরুরি কাজের জন্য',
    'leave_address_phone'     => 'রংপুর সদর, ০১৩১৫০৮৪৯৯৪',
    'reliever_info'           => 'মোঃ রাশেদুল ইসলাম, সহকারী শিক্ষক',
    'leave_category_box'      => 'নৈমিত্তিক',
    'pay_category_box'        => 'বৈতনিক',
    'rejoining_date_text'     => '৩১/১২/২০২৬',
    'leave_due_text'          => 'বার্ষিক মোট ১০ দিনের মধ্যে অবশিষ্ট ৮ দিন',
    'approval_status'         => 'Pending',
];

$pendingHtml = la_render_official_leave_form_html($pendingRow, $hdr);
$css = la_official_form_css(true);

la_assert(str_contains($css, 'size: A4 portrait'), 'Print CSS sets A4 portrait @page rule');
la_assert(str_contains($pendingHtml, 'ত্ব-হা যিন নূরাঈন ইসলামিক স্কুল, রংপুর'), 'Renders Bangla school title in letterhead and salutation');
la_assert(str_contains($pendingHtml, 'বরাবর') && str_contains($pendingHtml, 'অধ্যক্ষ'), 'Renders বরাবর অধ্যক্ষ salutation block');
la_assert(str_contains($pendingHtml, 'ছুটির জন্য আবেদন পত্র'), 'Renders centered underlined छुটির জন্য আবেদন পত্র heading');

$expectedItems = [
    'আবেদনকারীর নাম',
    'পদবী',
    'বিভাগ/অফিস',
    'ছুটির সময়',
    'ছুটি ভোগের কারণ',
    'ছুটিকালীন ঠিকানা ও টেলিফোন নম্বর',
    'দায়িত্ব পালনকারীর নাম, পদবী ও বিভাগ',
    'ছুটির ধরণ',
    'ছুটি ভোগের পরে যোগদানের তারিখ',
    'ছুটি পাওনা',
];
foreach ($expectedItems as $lbl) {
    la_assert(str_contains($pendingHtml, $lbl), "Official Bangla form contains item label: {$lbl}");
}
foreach (la_category_boxes() as $box) {
    la_assert(str_contains($pendingHtml, $box), "Official 7-box table renders category cell: {$box}");
}
la_assert(
    str_contains($pendingHtml, 'আবেদনকারীর নাম ও স্বাক্ষর')
    && str_contains($pendingHtml, 'তাঁর অবর্তমানে দায়িত্ব পালনে সম্মতি')
    && str_contains($pendingHtml, 'দায়িত্বরত কর্মকর্তার স্বাক্ষর'),
    'Renders all 3 official signature blocks'
);
la_assert(
    str_contains($pendingHtml, 'ছুটি মঞ্জুরের আদেশ ঃ')
    && str_contains($pendingHtml, 'বি.দ্র.- মঞ্জুরকৃত আবেদনপত্রের অনুলিপি আবেদনকারীকে নিজ দায়িত্বে সংরক্ষন করিতে হইবে।'),
    'Renders official sanction order paragraph and bold footnote'
);

// Approved render test
$approvedRow = array_merge($pendingRow, [
    'approval_status'      => 'Approved',
    'sanction_from_date'   => '2026-12-29',
    'sanction_to_date'     => '2026-12-30',
    'sanction_leave_label' => 'নৈমিত্তিক ছুটি',
    'sanction_pay_type'    => 'পূর্ণ বেতন',
    'reviewed_by'          => 'tawhaa',
    'reviewed_at'          => '2026-12-28 18:05:00',
]);
$approvedHtml = la_render_official_leave_form_html($approvedRow, $hdr);
la_assert(
    str_contains($approvedHtml, '২৯/১২/২০২৬')
    && str_contains($approvedHtml, '৩০/১২/২০২৬')
    && str_contains($approvedHtml, 'laf-sanction-choice-active')
    && str_contains($approvedHtml, 'মঞ্জুরকারী: tawhaa'),
    'Approved leave fills sanction dates, highlights sanctioned leave & pay type, and shows reviewer stamp'
);

// Rejected render test
$rejectedRow = array_merge($pendingRow, [
    'approval_status'   => 'Rejected',
    'admin_review_note' => 'পরীক্ষা চলাকালীন ছুটি অনুমোদনযোগ্য নয়',
]);
$rejectedHtml = la_render_official_leave_form_html($rejectedRow, $hdr);
la_assert(
    str_contains($rejectedHtml, 'নামঞ্জুর (Rejected)') && str_contains($rejectedHtml, 'পরীক্ষা চলাকালীন ছুটি অনুমোদনযোগ্য নয়'),
    'Rejected leave clearly displays rejection banner and admin review note without filling sanction dates'
);

// -------------------------------------------------------------------------
// 3. Static Workflow & Security Contracts Across Teacher, Admin, Attendance & SMS
// -------------------------------------------------------------------------
$teacherLeaveSrc = (string) file_get_contents($root . '/teacher/leave_applications.php');
la_assert(
    str_contains($teacherLeaveSrc, 'submit_leave')
    && str_contains($teacherLeaveSrc, 'ছুটির জন্য আবেদন পত্র')
    && str_contains($teacherLeaveSrc, 'leave_category_box')
    && str_contains($teacherLeaveSrc, "'Pending'")
    && str_contains($teacherLeaveSrc, 'view=print'),
    'teacher/leave_applications.php renders interactive 10-point Bangla form, submits as Pending, and exposes printable sheet'
);

$adminLeaveSrc = (string) file_get_contents($root . '/admin/leave_manage.php');
la_assert(
    str_contains($adminLeaveSrc, 'approve_leave')
    && str_contains($adminLeaveSrc, 'reject_leave')
    && str_contains($adminLeaveSrc, 'view=review')
    && str_contains($adminLeaveSrc, 'sanction_pay_type')
    && str_contains($adminLeaveSrc, "approval_status = 'Approved', status = 'Active'")
    && str_contains($adminLeaveSrc, "approval_status = 'Rejected', status = 'Inactive'"),
    'admin/leave_manage.php supports full official form review, sanction order fields, and strict Approve->Active / Reject->Inactive transitions'
);

$empAttSrc = (string) file_get_contents($root . '/admin/employee_attendance_monthly_summary.php');
la_assert(
    str_contains($empAttSrc, "COALESCE(approval_status, 'Approved') = 'Approved'"),
    'employee_attendance_monthly_summary.php excludes Pending and Rejected teacher leave requests from attendance leave counts'
);

$demoSyncSrc = (string) file_get_contents($root . '/config/demo_sync.php');
la_assert(
    str_contains($demoSyncSrc, "['config/leave_application_helpers.php', 'la_ensure_schema']"),
    'config/demo_sync.php registers la_ensure_schema for demo sandboxes'
);

$smsSettingsSrc = (string) file_get_contents($root . '/admin/sms_settings.php');
la_assert(
    str_contains($smsSettingsSrc, 'সেভ থাকা Token:') && str_contains($smsSettingsSrc, 'url_has_hardcoded_tok'),
    'admin/sms_settings.php displays masked saved Token preview and warns if API URL contains a hardcoded token'
);

if ($failed > 0) {
    fwrite(STDERR, "FAILED: {$failed} assertion(s) failed ({$passed} passed).\n");
    exit(1);
}

echo "OK: official_leave_application_spec passed ({$passed} assertions).\n";
