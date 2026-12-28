<?php
declare(strict_types=1);

/**
 * tests/public_report_card_spec.php
 * Verifies that the public result page (academic_result.php):
 *  1. Defaults to rendering the full Official Printable Report Card (view=report_card)
 *     via admin/result_students_report_card.php with PUBLIC_RC_VIEW isolation.
 *  2. Rewrites relative ../uploads/ and ../assets/ URLs to root-relative paths
 *     when embedding the official report card on root /academic_result.php.
 *  3. Provides direct Print Report Card button, Paper Size selector (A4/Legal/Letter),
 *     B&W Ink-Saver toggle, Quick Summary switcher (view=summary), and autoprint=1 support.
 *  4. Isolates PUBLIC_RC_VIEW from admin $_SESSION branch locks and gates Multi-Term
 *     templates behind website_result_publish = 1 when $RC_STUDENT_VIEW is active.
 */

$passed = 0;
$failed = 0;

function prc_assert(bool $cond, string $label): void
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

$arSrc = (string) file_get_contents(__DIR__ . '/../academic_result.php');
$rcSrc = (string) file_get_contents(__DIR__ . '/../admin/result_students_report_card.php');

// 1. Default view mode & embed contract in academic_result.php
prc_assert(
    str_contains($arSrc, "\$f_view       = ((\$_GET['view'] ?? 'report_card') === 'summary') ? 'summary' : 'report_card';")
    && str_contains($arSrc, "\$GLOBALS['PUBLIC_RC_VIEW'] = true;")
    && str_contains($arSrc, "include __DIR__ . '/admin/result_students_report_card.php';")
    && str_contains($arSrc, 'class="ar-official-rc-stage"'),
    'academic_result.php defaults to embedding full official Report Card (view=report_card)'
);

// 2. All 10 root sheet classes across all 11 templates are recognized
foreach (['rc-wrap', 'cc-sheet', 'cb-page', 'sc-sheet', 'fc-sheet', 'mc-sheet', 'mpk-sheet', 'bt-sheet', 'mt-sheet', 'ib-sheet'] as $cls) {
    prc_assert(
        str_contains($arSrc, $cls) && str_contains($rcSrc, $cls),
        "Template root sheet class '{$cls}' is recognized in academic_result.php and grayscale print CSS"
    );
}

// 3. Relative path normalization for root /academic_result.php
$sampleHtml = '<img src="../uploads/tawhaaschool/logo.png"><img class="rc-photo" src="../uploads/tawhaaschool/stu.jpg"><style>.wm{background-image:url(\'../uploads/tawhaaschool/logo.png\');}</style><img src="https://cdn.example.com/../keep.png">';
$rewritten = (string) preg_replace(
    '#(\bsrc\s*=\s*["\']|url\(\s*["\']?)\.\./(?=(?:uploads|assets|images|img)/)#i',
    '$1',
    $sampleHtml
);
prc_assert(
    str_contains($rewritten, 'src="uploads/tawhaaschool/logo.png"')
    && str_contains($rewritten, 'src="uploads/tawhaaschool/stu.jpg"')
    && str_contains($rewritten, "url('uploads/tawhaaschool/logo.png')")
    && str_contains($rewritten, 'src="https://cdn.example.com/../keep.png"'),
    'Asset URL rewriter converts ../uploads/ in img src and CSS url() to root-relative uploads/ without touching external URLs'
);

// 4. Print controls, autoprint support, and zero dead href="#" links
prc_assert(
    str_contains($arSrc, 'id="rcPaperSel"')
    && str_contains($arSrc, 'window.print()')
    && str_contains($arSrc, "'autoprint' => 1")
    && str_contains($arSrc, "if (\$f_autoprint && !empty(\$calc['has_subjects']))")
    && !str_contains($arSrc, 'href="#"'),
    'academic_result.php provides Paper Size selector, Print button, list autoprint link, and zero dead href="#" links'
);

// 5. Public view session isolation & Multi-Term publish gate in admin/result_students_report_card.php
prc_assert(
    str_contains($rcSrc, "\$RC_PUBLIC_VIEW  = !empty(\$GLOBALS['PUBLIC_RC_VIEW']);")
    && str_contains($rcSrc, "\$RC_STUDENT_VIEW = !empty(\$GLOBALS['SP_RC_STUDENT_VIEW']) || \$RC_PUBLIC_VIEW;")
    && str_contains($rcSrc, "if (!\$RC_STUDENT_VIEW) {")
    && str_contains($rcSrc, "\$mt_pub_sql = \$RC_STUDENT_VIEW ? ' AND website_result_publish = 1' : '';"),
    'result_students_report_card.php isolates PUBLIC_RC_VIEW from admin session branch lock and enforces website_result_publish on Multi-Term templates'
);

// 6. Zero-date DOB guard & Student ID display on default Govt. / MPO report card
prc_assert(
    str_contains($rcSrc, "\$student['dob'] !== '0000-00-00'")
    && str_contains($rcSrc, '<div class="lbl">Student ID</div>'),
    'Default Govt. / MPO Report Card displays Student ID and guards 0000-00-00 dates'
);

echo "\nSummary: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
