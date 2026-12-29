<?php
if (!defined('ERP_LANDING_ENTRY')) { http_response_code(404); exit; }
require_once __DIR__.'/layout.php';
landing_header('One connected school. A simpler working day.','Manage admissions, students, attendance, fees and results with School ERP. Explore our Bangladesh school demo or request a dedicated walkthrough.');
?>
<main id="main">
<section class="hero wrap"><div class="hero-copy"><span class="eyebrow"><i></i> BUILT FOR THE SCHOOL DAY</span><h1>Less paperwork.<br>More progress.<br><em>One School ERP.</em></h1><p>Bring admissions, attendance, fees, results and school communication into one organised workspace. Give your teachers time to teach and your students a clear view of their progress.</p><div class="actions"><a class="btn" href="/demo/">Explore the public demo <span>↗</span></a><a class="btn secondary" href="/demo/#request">Request a walkthrough</a></div><div class="hero-note"><span>✓ Admin, teacher & student portals</span><span>✓ Bangla & English</span><span>✓ School website included</span></div></div>
<div class="product-preview" aria-label="Illustrative school dashboard preview"><div class="preview-bar"><span class="dots">● ● ●</span><span>Shapla Model School / Dashboard</span><span>SM</span></div><div class="preview-body"><aside><div class="preview-logo">S<span>School ERP</span></div><strong>Overview</strong><span>Students</span><span>Attendance</span><span>Fees & accounts</span><span>Results</span><span>School website</span><div class="preview-bottom">School year 2026</div></aside><div class="preview-content"><div class="preview-heading"><div><small>MONDAY, A NEW START</small><h3>Your school, at a glance</h3></div><span class="avatar">NA</span></div><div class="preview-stats"><div><small>Students</small><strong>240</strong><span>Across five classes</span></div><div><small>Attendance</small><strong>94<span>%</span></strong><span>Illustrative preview</span></div><div><small>Teachers</small><strong>24</strong><span>Connected to their classes</span></div></div><div class="chart-card"><div><strong>A clearer view of attendance</strong><small>This week · sample figures</small></div><div class="chart-bars"><i style="--h:72%"><span>Sun</span></i><i style="--h:89%"><span>Mon</span></i><i style="--h:80%"><span>Tue</span></i><i style="--h:94%"><span>Wed</span></i><i style="--h:86%"><span>Thu</span></i></div></div><div class="preview-table"><strong>Everything has its place</strong><p><span class="table-icon">01</span>Student records <b>Organised</b></p><p><span class="table-icon">02</span>Fee collection <b>Trackable</b></p><p><span class="table-icon">03</span>Academic results <b>Printable</b></p></div></div></div><div class="floating-note"><span>✓</span><div><strong>One record. Less repetition.</strong><small>A connected workflow from admission to results.</small></div></div></div></section>
<div class="capability-strip"><div class="wrap"><span>YOUR SCHOOL, CONNECTED</span><strong>Admissions</strong><strong>Academics</strong><strong>Attendance</strong><strong>Finance</strong><strong>People</strong><strong>Website</strong></div></div>
<section id="features" class="section wrap"><div class="section-heading"><span class="eyebrow">EVERYDAY WORK, MADE CLEARER</span><h2>From the first admission<br>to the final report card.</h2><p>Work from one set of school records, with practical tools for the people who use them.</p></div><div class="feature-grid">
<?php $features=[
['01','Student lifecycle','Admissions, student records, class placement, promotion and certificates. Keep a student’s journey organised.'],
['02','Academic operations','Sessions, classes, subjects, routines, homework and results. Put the academic day in order.'],
['03','Attendance & records','Record attendance, review daily summaries and explore reports for students and staff.'],
['04','Fees & accounts','Manage fee heads, collections, dues and printable receipts. Make outstanding balances easier to follow.'],
['05','People & portals','School administration, teacher workspaces, student profiles and staff records, each with its own entry point.'],
['06','Your school online','Publish notices, events, gallery content and admission information through your school website.']];
foreach($features as [$number,$title,$copy]): ?><article class="feature-card"><span class="feature-number"><?= $number ?></span><h3><?= erp_e($title) ?></h3><p><?= erp_e($copy) ?></p></article><?php endforeach; ?></div></section>
<section id="why" class="why-section"><div class="wrap why-grid"><div><span class="eyebrow">A WORKSPACE YOUR TEAM CAN USE</span><h2>Built around<br>real school routines.</h2><p>A good system should make everyday work easier to understand. Explore the actual panels before choosing your school's setup.</p><a class="text-link" href="/demo/">See how it works →</a></div><div class="why-list"><article><span>01</span><div><h3>Clear roles, clear entry points</h3><p>Superadmin manages the platform. School admins, teachers and students use their school's portals.</p></div></article><article><span>02</span><div><h3>Practical for Bangladesh</h3><p>Bangla and English content, familiar academic records and taka-based fee workflows.</p></div></article><article><span>03</span><div><h3>Try the workflow first</h3><p>Explore a fictional school in a private public demo, then request a walkthrough tailored to your team.</p></div></article><article><span>04</span><div><h3>Take your work with you</h3><p>Review reports, export your demo records and print the documents you need before the hourly reset.</p></div></article></div></div></section>
<?php require __DIR__.'/plans.php'; ?>
<?php
$erpAppVer = erp_env('ERP_APP_VERSION', '0.2.4');
$erpApkUrl = erp_env('ERP_APP_DOWNLOAD_ANDROID_URL', '/downloads/School-ERP-Android-' . $erpAppVer . '.apk');
$erpWinSetupUrl = erp_env('ERP_APP_DOWNLOAD_WIN_SETUP_URL', '/downloads/School-ERP-Setup-' . $erpAppVer . '-x64.exe');
$erpWinPortUrl = erp_env('ERP_APP_DOWNLOAD_WIN_PORTABLE_URL', '/downloads/School-ERP-Portable-' . $erpAppVer . '-x64.exe');
?>
<section id="download" class="dl-section">
  <div class="wrap">
    <div class="dl-head">
      <div class="section-heading">
        <span class="eyebrow">DESKTOP &amp; MOBILE APPS</span>
        <h2>Take School ERP with you.<br>Download for Android &amp; Windows.</h2>
        <p>Install the standalone app for students, guardians, teachers and school admins. Connect directly to your school's domain with live sync and built-in communication.</p>
      </div>
      <div class="dl-version-pill">
        <span class="dl-version-dot" aria-hidden="true"></span>
        <span>Latest release</span>
        <strong>v<?= erp_e($erpAppVer) ?></strong>
      </div>
    </div>

    <div class="dl-grid">
      <article class="dl-card dl-card--featured" style="--dl-delay:0ms">
        <div class="dl-card-top">
          <div class="dl-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <rect x="6" y="3" width="12" height="18" rx="2.5"></rect>
              <line x1="10" y1="17.5" x2="14" y2="17.5"></line>
            </svg>
          </div>
          <span class="dl-meta">APK · 5.5 MB</span>
        </div>
        <h3>Android App (APK)</h3>
        <p>Fast native Android app with push notifications, offline attendance backup, dark mode and custom themes.</p>
        <div class="dl-req">Android 7.0+ · Signed release</div>
        <div class="dl-action">
          <a class="btn dl-btn" href="<?= erp_e($erpApkUrl) ?>" download>
            <span>Download APK</span>
            <svg class="dl-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5"></path><path d="M5 20h14"></path></svg>
          </a>
        </div>
      </article>

      <article class="dl-card" style="--dl-delay:90ms">
        <div class="dl-card-top">
          <div class="dl-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <rect x="3" y="4" width="18" height="12" rx="2"></rect>
              <line x1="8" y1="20" x2="16" y2="20"></line>
              <line x1="12" y1="16" x2="12" y2="20"></line>
            </svg>
          </div>
          <span class="dl-meta">EXE · 97 MB</span>
        </div>
        <h3>Windows Installer (Setup)</h3>
        <p>Full desktop installation for Windows 10/11 (64-bit) with Start Menu &amp; Desktop shortcuts and A4 print support.</p>
        <div class="dl-req">Windows 10/11 · 64-bit</div>
        <div class="dl-action">
          <a class="btn dl-btn" href="<?= erp_e($erpWinSetupUrl) ?>" download>
            <span>Download Setup</span>
            <svg class="dl-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5"></path><path d="M5 20h14"></path></svg>
          </a>
        </div>
      </article>

      <article class="dl-card" style="--dl-delay:180ms">
        <div class="dl-card-top">
          <div class="dl-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">
              <path d="M4 7a2 2 0 0 1 2-2h4l2 2h6a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2Z"></path>
              <path d="M12 11v5"></path>
              <path d="m9.5 13.5 2.5 2.5 2.5-2.5"></path>
            </svg>
          </div>
          <span class="dl-meta">Portable · 97 MB</span>
        </div>
        <h3>Windows Portable (.exe)</h3>
        <p>No installation required. Run directly on any Windows 10/11 PC from a folder or USB drive.</p>
        <div class="dl-req">No installation needed</div>
        <div class="dl-action">
          <a class="btn secondary dl-btn" href="<?= erp_e($erpWinPortUrl) ?>" download>
            <span>Download Portable</span>
            <svg class="dl-arrow" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v12"></path><path d="m7 11 5 5 5-5"></path><path d="M5 20h14"></path></svg>
          </a>
        </div>
      </article>
    </div>
  </div>
</section>
<section class="wrap cta"><div><span class="eyebrow">SEE IT FOR YOURSELF</span><h2>Your next school day<br>could feel more organised.</h2><p>Start with the public demo. No account registration needed.</p></div><a class="btn light" href="/demo/">Meet the demo school ↗</a></section>
<section class="section wrap faq"><div><span class="eyebrow">BEFORE YOU START</span><h2>A few useful answers.</h2></div><div><details><summary>Is the public demo a real school?</summary><p>No. Shapla Model School & College and its records are fictional examples. Use sample information when trying it.</p></details><details><summary>Can I try the teacher and student portals?</summary><p>Yes. The demo guide links to the school website and all three portals, with one-click entry into your browser's sandbox.</p></details><details><summary>Can I bring existing school data?</summary><p>Use the dedicated demo request to discuss your existing records and migration needs. Scope and validation are agreed before migration.</p></details><details><summary>What happens to my public demo changes?</summary><p>They expire at the start of the next hour in Asia/Dhaka. Export or print them before that time. Dedicated demos are arranged separately.</p></details></div></section>
</main><?php landing_footer(); ?>
