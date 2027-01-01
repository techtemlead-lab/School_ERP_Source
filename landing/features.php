<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/layout.php';

landing_header(
    'Features & Modules',
    'Explore admissions, Result Engine v2, biometric attendance, taka fee workflows, printable documents, portals, and school website CMS.',
    '/features'
);

$modules = [
    [
        'num' => '01',
        'cat' => 'academics',
        'title' => 'Admissions & Student Lifecycle',
        'copy' => 'Online admission forms, student profiles, class placement, roll assignment, annual promotion, and transfer certificates in one record.',
    ],
    [
        'num' => '02',
        'cat' => 'academics',
        'title' => 'Result Engine v2 & Report Cards',
        'copy' => 'Configure subjects, combined papers, mark entry, GPA grading, merit lists, tabulation sheets, and printable A4 report cards.',
    ],
    [
        'num' => '03',
        'cat' => 'finance',
        'title' => 'Biometric / RFID & Daily Attendance',
        'copy' => 'Take daily or period attendance, sync biometric/RFID device logs, track employee shifts, and review daily absent summaries.',
    ],
    [
        'num' => '04',
        'cat' => 'finance',
        'title' => 'Fee Collection & Accounts in Taka',
        'copy' => 'Set fee heads, waivers, monthly dues, and expense ledgers in Bangladeshi taka with printable money receipts and collection reports.',
    ],
    [
        'num' => '05',
        'cat' => 'academics',
        'title' => 'Printable Certificates & Seat Plans',
        'copy' => 'Generate A4 mPDF admit cards, exam seat plans, testimonials, transfer certificates, and student ID cards straight from live records.',
    ],
    [
        'num' => '06',
        'cat' => 'operations',
        'title' => 'Hostel, Transport, Library & Assets',
        'copy' => 'Manage hostel rooms, transport routes, library book issues, canteen billing, and school asset registers inside the same system.',
    ],
    [
        'num' => '07',
        'cat' => 'operations',
        'title' => 'Admin, Teacher & Student Portals',
        'copy' => 'Separate role workspaces for school administrators, teachers, students, and guardians with a multi-child switcher on mobile and desktop.',
    ],
    [
        'num' => '08',
        'cat' => 'operations',
        'title' => '6-Template School Website CMS',
        'copy' => 'Publish official notices, events, teacher lists, board results, and admission pages using six built-in school website layouts.',
    ],
];

$categories = [
    'all' => 'All modules',
    'academics' => 'Academics & Result Engine v2',
    'finance' => 'Attendance & Finance',
    'operations' => 'Portals & Operations',
];
?>
<main id="main">
  <section class="page-hero wrap">
    <span class="page-kicker">PLATFORM CAPABILITIES</span>
    <h1>Every school workflow.<br><em>One connected record.</em></h1>
    <p class="lead">Built for Bangladeshi schools, colleges, and madrasahs. Replace scattered spreadsheets and manual registers with modules that share the same student and staff records.</p>

    <div class="kpi-band">
      <div class="kpi-item">
        <span class="kpi-value">3</span>
        <span class="kpi-label">Role portals (Admin, Teacher, Student)</span>
      </div>
      <div class="kpi-item">
        <span class="kpi-value">6</span>
        <span class="kpi-label">Built-in school website templates</span>
      </div>
      <div class="kpi-item">
        <span class="kpi-value">1</span>
        <span class="kpi-label">Isolated database per school</span>
      </div>
      <div class="kpi-item">
        <span class="kpi-value">A4</span>
        <span class="kpi-label">mPDF print precision for reports</span>
      </div>
    </div>
  </section>

  <section class="section wrap" style="padding-top:24px;" data-tab-group>
    <div class="tab-list" role="tablist" aria-label="<?= erp_e(landing_t('Module categories')) ?>">
      <?php $idx = 0; foreach ($categories as $catKey => $catLabel): ?>
        <button
          type="button"
          class="tab-btn"
          role="tab"
          id="tab-feat-<?= erp_e($catKey) ?>"
          data-tab-target="feat-<?= erp_e($catKey) ?>"
          aria-controls="panel-feat-<?= erp_e($catKey) ?>"
          aria-selected="<?= $idx === 0 ? 'true' : 'false' ?>"
          tabindex="<?= $idx === 0 ? '0' : '-1' ?>"
        ><?= erp_e($catLabel) ?></button>
      <?php $idx++; endforeach; ?>
    </div>

    <?php $idx = 0; foreach ($categories as $catKey => $catLabel): ?>
      <div
        class="tab-panel"
        role="tabpanel"
        id="panel-feat-<?= erp_e($catKey) ?>"
        data-tab-panel="feat-<?= erp_e($catKey) ?>"
        aria-labelledby="tab-feat-<?= erp_e($catKey) ?>"
        <?= $idx === 0 ? '' : 'hidden' ?>
      >
        <div class="feature-grid">
          <?php foreach ($modules as $mod):
              if ($catKey !== 'all' && $mod['cat'] !== $catKey) {
                  continue;
              }
          ?>
            <article class="feature-card">
              <span class="feature-number"><?= erp_e($mod['num']) ?></span>
              <h3><?= erp_e($mod['title']) ?></h3>
              <p><?= erp_e($mod['copy']) ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    <?php $idx++; endforeach; ?>
  </section>

  <section class="wrap cta" style="margin-bottom:76px;">
    <div>
      <span class="eyebrow">TRY BEFORE YOU DECIDE</span>
      <h2>Test these modules<br>in the live sandbox.</h2>
      <p>Open the Shapla Model School admin, teacher, and student panels directly in your browser.</p>
    </div>
    <div class="actions">
      <a class="btn light" href="/demo/">
        <span>Open public demo</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
      </a>
      <a class="btn secondary" href="/plans">Compare plans</a>
    </div>
  </section>
</main>
<?php landing_footer(); ?>
