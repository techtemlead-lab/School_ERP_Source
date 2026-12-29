<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/../config/app_release.php';

landing_header(
    'One connected school. A simpler working day.',
    'Manage admissions, students, attendance, fees and results with School ERP. Explore our Bangladesh school demo or request a dedicated walkthrough.',
    '/'
);

$erpAppRel = erp_app_release_info();
$erpAppVer = (string) $erpAppRel['latest_version'];
$erpApkUrl = (string) $erpAppRel['relative_downloads']['android'];
$erpWinSetupUrl = (string) $erpAppRel['relative_downloads']['windows_setup'];
$erpWinPortUrl = (string) $erpAppRel['relative_downloads']['windows_portable'];
?>
<main id="main">
  <section class="hero wrap">
    <div class="hero-copy">
      <span class="eyebrow"><i></i><span>BUILT FOR THE SCHOOL DAY</span></span>
      <h1>Less paperwork.<br>More progress.<br><em>One School ERP.</em></h1>
      <p>Bring admissions, attendance, fees, results and school communication into one organised workspace. Give your teachers time to teach and your students a clear view of their progress.</p>
      <div class="actions">
        <a class="btn" href="/demo/">
          <span>Explore the public demo</span>
          <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
        </a>
        <a class="btn secondary" href="/demo/#request">Request a walkthrough</a>
      </div>
      <div class="hero-note">
        <span>
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
          <span>Admin, teacher &amp; student portals</span>
        </span>
        <span>
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
          <span>Bangla &amp; English</span>
        </span>
        <span>
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
          <span>School website included</span>
        </span>
      </div>
    </div>

    <div class="product-preview" aria-label="<?= erp_e(landing_t('Illustrative school dashboard preview')) ?>" data-tab-group>
      <div class="preview-bar">
        <span>Shapla Model School / Workspace</span>
        <span class="preview-badge" data-tooltip="<?= erp_e(landing_t('Illustrative numbers from our fictional demo school')) ?>">Sample figures</span>
      </div>

      <div class="tab-list" role="tablist" aria-label="<?= erp_e(landing_t('Preview role workspaces')) ?>" style="display:flex;margin:0;border-radius:0;border-left:0;border-right:0;border-top:0;">
        <button type="button" class="tab-btn" role="tab" id="tab-home-admin" data-tab-target="home-admin" aria-controls="panel-home-admin" aria-selected="true" tabindex="0">Admin</button>
        <button type="button" class="tab-btn" role="tab" id="tab-home-teacher" data-tab-target="home-teacher" aria-controls="panel-home-teacher" aria-selected="false" tabindex="-1">Teacher</button>
        <button type="button" class="tab-btn" role="tab" id="tab-home-student" data-tab-target="home-student" aria-controls="panel-home-student" aria-selected="false" tabindex="-1">Student &amp; Guardian</button>
      </div>

      <div class="tab-panel" role="tabpanel" id="panel-home-admin" data-tab-panel="home-admin" aria-labelledby="tab-home-admin">
        <div class="preview-body">
          <aside>
            <div class="preview-logo">S<span>School ERP</span></div>
            <strong>Overview</strong>
            <span>Students</span>
            <span>Attendance</span>
            <span>Fees &amp; accounts</span>
            <span>Results</span>
            <span>School website</span>
            <div class="preview-bottom">School year 2026</div>
          </aside>
          <div class="preview-content">
            <div class="preview-heading">
              <div>
                <small>MONDAY, A NEW START</small>
                <h3>Your school, at a glance</h3>
              </div>
              <span class="avatar">NA</span>
            </div>
            <div class="preview-stats">
              <div><small>Students</small><strong>240</strong><span>Across five classes</span></div>
              <div><small>Attendance</small><strong>94<span>%</span></strong><span>Illustrative preview</span></div>
              <div><small>Teachers</small><strong>24</strong><span>Connected to their classes</span></div>
            </div>
            <div class="chart-card">
              <div><strong>A clearer view of attendance</strong><small>This week · sample figures</small></div>
              <div class="chart-bars">
                <i style="--h:72%"><span>Sun</span></i>
                <i style="--h:89%"><span>Mon</span></i>
                <i style="--h:80%"><span>Tue</span></i>
                <i style="--h:94%"><span>Wed</span></i>
                <i style="--h:86%"><span>Thu</span></i>
              </div>
            </div>
            <div class="preview-table">
              <strong>Everything has its place</strong>
              <p><span class="table-icon">01</span><span>Student records</span><b>Organised</b></p>
              <p><span class="table-icon">02</span><span>Fee collection</span><b>Trackable</b></p>
              <p><span class="table-icon">03</span><span>Academic results</span><b>Printable</b></p>
            </div>
          </div>
        </div>
      </div>

      <div class="tab-panel" role="tabpanel" id="panel-home-teacher" data-tab-panel="home-teacher" aria-labelledby="tab-home-teacher" hidden>
        <div class="preview-body">
          <aside>
            <div class="preview-logo">S<span>School ERP</span></div>
            <strong>Today's routine</strong>
            <span>Class attendance</span>
            <span>Mark entry</span>
            <span>Homework</span>
            <span>Leave requests</span>
            <div class="preview-bottom">School year 2026</div>
          </aside>
          <div class="preview-content">
            <div class="preview-heading">
              <div>
                <small>TEACHER WORKSPACE</small>
                <h3>Classes and mark entry</h3>
              </div>
              <span class="avatar">TR</span>
            </div>
            <div class="preview-stats">
              <div><small>Classes today</small><strong>4</strong><span>Morning &amp; day shifts</span></div>
              <div><small>Present in VIII</small><strong>42</strong><span>Out of 45 enrolled</span></div>
              <div><small>Mark sheets</small><strong>2</strong><span>Ready for verification</span></div>
            </div>
            <div class="preview-table">
              <strong>Assigned schedule</strong>
              <p><span class="table-icon">01</span><span>Class VIII Mathematics</span><b>08:30 AM</b></p>
              <p><span class="table-icon">02</span><span>Class IX Science</span><b>10:15 AM</b></p>
              <p><span class="table-icon">03</span><span>Result Engine v2</span><b>Marks saved</b></p>
            </div>
          </div>
        </div>
      </div>

      <div class="tab-panel" role="tabpanel" id="panel-home-student" data-tab-panel="home-student" aria-labelledby="tab-home-student" hidden>
        <div class="preview-body">
          <aside>
            <div class="preview-logo">S<span>School ERP</span></div>
            <strong>Student profile</strong>
            <span>Attendance log</span>
            <span>Tuition &amp; fees</span>
            <span>Report card</span>
            <span>Notices</span>
            <div class="preview-bottom">School year 2026</div>
          </aside>
          <div class="preview-content">
            <div class="preview-heading">
              <div>
                <small>STUDENT &amp; GUARDIAN PORTAL</small>
                <h3>Progress and fee summary</h3>
              </div>
              <span class="avatar">ST</span>
            </div>
            <div class="preview-stats">
              <div><small>Term attendance</small><strong>96<span>%</span></strong><span>Sample student record</span></div>
              <div><small>Pending dues</small><strong>৳0</strong><span>Cleared for this month</span></div>
              <div><small>Half-yearly GPA</small><strong>4.88</strong><span>A4 report card ready</span></div>
            </div>
            <div class="preview-table">
              <strong>Available documents</strong>
              <p><span class="table-icon">01</span><span>Admit card — Annual exam</span><b>Printable</b></p>
              <p><span class="table-icon">02</span><span>Tuition receipt #2048</span><b>Verified</b></p>
              <p><span class="table-icon">03</span><span>Guardian multi-child bar</span><b>Connected</b></p>
            </div>
          </div>
        </div>
      </div>

      <div class="floating-note">
        <span>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
        </span>
        <div>
          <strong>One record. Less repetition.</strong>
          <small>A connected workflow from admission to results.</small>
        </div>
      </div>
    </div>
  </section>

  <div class="capability-strip">
    <div class="wrap">
      <span>YOUR SCHOOL, CONNECTED</span>
      <strong>Admissions</strong>
      <strong>Academics</strong>
      <strong>Attendance</strong>
      <strong>Finance</strong>
      <strong>Portals</strong>
      <strong>Website</strong>
    </div>
  </div>

  <section id="features" class="section wrap">
    <div class="section-heading">
      <span class="eyebrow">EVERYDAY WORK, MADE CLEARER</span>
      <h2>From the first admission<br>to the final report card.</h2>
      <p>Work from one set of school records, with practical tools for the people who use them.</p>
    </div>
    <div class="feature-grid">
      <?php
      $features = [
          ['01', 'Student lifecycle', 'Admissions, student records, class placement, promotion and certificates. Keep a student’s journey organised.'],
          ['02', 'Academic operations', 'Sessions, classes, subjects, routines, homework and Result Engine v2 mark sheets in one place.'],
          ['03', 'Attendance & records', 'Record daily attendance, sync biometric or RFID logs and review summaries for students and staff.'],
          ['04', 'Fees & accounts', 'Manage fee heads, taka collections, waivers, dues and printable receipts without manual ledger re-entry.'],
          ['05', 'People & portals', 'School administration, teacher workspaces, student profiles and staff payroll, each with its own entry point.'],
          ['06', 'Your school online', 'Publish notices, events, board results and admission forms through six built-in school website templates.'],
      ];
      foreach ($features as [$number, $title, $copy]):
      ?>
        <article class="feature-card">
          <span class="feature-number"><?= erp_e($number) ?></span>
          <h3><?= erp_e($title) ?></h3>
          <p><?= erp_e($copy) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
    <div class="actions" style="margin-top:28px;">
      <a class="btn secondary" href="/features">
        <span>Explore all ERP modules</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
    </div>
  </section>

  <section id="why" class="why-section">
    <div class="wrap why-grid">
      <div>
        <span class="eyebrow">A WORKSPACE YOUR TEAM CAN USE</span>
        <h2>Built around<br>real school routines.</h2>
        <p>A good system should make everyday work easier to understand. Explore the actual panels before choosing your school's setup.</p>
        <div class="actions" style="margin-top:24px;">
          <a class="text-link" href="/demo/">
            <span>See how it works</span>
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </a>
          <a class="text-link" href="/why-us">
            <span>Why schools choose us</span>
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </a>
        </div>
      </div>
      <div class="why-list">
        <article>
          <span>01</span>
          <div>
            <h3>Clear roles, clear entry points</h3>
            <p>Each school runs on its own isolated database. School admins, teachers, students and guardians sign in on their school's domain.</p>
          </div>
        </article>
        <article>
          <span>02</span>
          <div>
            <h3>Practical for Bangladesh</h3>
            <p>Bangla and English interfaces, taka-based fee workflows, A4 mPDF certificates and familiar academic structures.</p>
          </div>
        </article>
        <article>
          <span>03</span>
          <div>
            <h3>Try the workflow first</h3>
            <p>Explore a fictional school in a private public demo, then request a walkthrough tailored to your team.</p>
          </div>
        </article>
        <article>
          <span>04</span>
          <div>
            <h3>Take your work with you</h3>
            <p>Review reports, export your demo records and print A4 documents before the hourly reset.</p>
          </div>
        </article>
      </div>
    </div>
  </section>

  <?php require __DIR__ . '/plans.php'; ?>

  <section id="download" class="dl-section">
    <div class="wrap">
      <div class="dl-head">
        <div class="section-heading">
          <span class="eyebrow">DESKTOP &amp; MOBILE APPS</span>
          <h2>Take School ERP with you.<br>Download for Android &amp; Windows.</h2>
          <p>Install the standalone app for students, guardians, teachers and school admins. Connect directly to your school's domain with live sync and built-in communication.</p>
        </div>
        <div class="dl-version-pill" data-tooltip="<?= erp_e(landing_t('Checked automatically by installed Android and Windows apps.')) ?>">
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
            <span class="dl-meta" data-tooltip="<?= erp_e(landing_t('Signed Android package ready for direct installation')) ?>">APK · 5.5 MB</span>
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
            <span class="dl-meta" data-tooltip="<?= erp_e(landing_t('Standard Windows 64-bit desktop installer')) ?>">EXE · 97 MB</span>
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
            <span class="dl-meta" data-tooltip="<?= erp_e(landing_t('Run from any folder or USB drive without installation')) ?>">Portable · 97 MB</span>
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

      <div class="actions" style="margin-top:28px;">
        <a class="text-link" href="/download">
          <span>View release notes &amp; system requirements</span>
          <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </a>
      </div>
    </div>
  </section>

  <section class="wrap cta">
    <div>
      <span class="eyebrow">SEE IT FOR YOURSELF</span>
      <h2>Your next school day<br>could feel more organised.</h2>
      <p>Start with the public demo. No account registration needed.</p>
    </div>
    <div class="actions">
      <a class="btn light" href="/demo/">
        <span>Meet the demo school</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
      </a>
      <a class="btn secondary" href="/contact">Onboarding checklist</a>
    </div>
  </section>

  <section class="section wrap faq">
    <div>
      <span class="eyebrow">BEFORE YOU START</span>
      <h2>A few useful answers.</h2>
    </div>
    <div>
      <details>
        <summary>Is the public demo a real school?</summary>
        <p>No. Shapla Model School &amp; College and its records are fictional examples. Use sample information when trying it.</p>
      </details>
      <details>
        <summary>Can I try the teacher and student portals?</summary>
        <p>Yes. The demo guide links to the school website and all three portals, with one-click entry into your browser's sandbox.</p>
      </details>
      <details>
        <summary>Can I bring existing school data?</summary>
        <p>Use the dedicated demo request to discuss your existing records and migration needs. Scope and validation are agreed before migration.</p>
      </details>
      <details>
        <summary>What happens to my public demo changes?</summary>
        <p>They expire at the start of the next hour in Asia/Dhaka. Export or print them before that time. Dedicated demos are arranged separately.</p>
      </details>
    </div>
  </section>
</main>
<?php landing_footer(); ?>
