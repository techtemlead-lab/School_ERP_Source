<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/layout.php';

landing_header(
    'Why School ERP',
    'Isolated school databases, bilingual Bangla and English workflows, hourly live sandbox, mPDF A4 print precision, and full data ownership.',
    '/why-us'
);

$pillars = [
    [
        'num' => '01',
        'title' => 'Isolated database per school',
        'copy' => 'Every institution runs on its own dedicated database and school domain. Student records, fee ledgers, and staff files are never mixed across schools.',
    ],
    [
        'num' => '02',
        'title' => 'Built for Bangla & English',
        'copy' => 'Switch seamlessly between Bengali and English across public websites, office portals, and parent views using readable Bengali typography.',
    ],
    [
        'num' => '03',
        'title' => 'Hourly live sandbox before commitment',
        'copy' => 'Test the real admin, teacher, and student portals on our fictional Shapla Model School before signing any agreement.',
    ],
    [
        'num' => '04',
        'title' => 'mPDF A4 document precision',
        'copy' => 'Print admit cards, seat plans, tabulation sheets, fee money receipts, and testimonials formatted cleanly for standard A4 school printers.',
    ],
    [
        'num' => '05',
        'title' => 'Tested release pipeline',
        'copy' => 'Updates roll out across web, Android APK, and Windows desktop builds through automated regression checks and version enforcement.',
    ],
    [
        'num' => '06',
        'title' => 'Clear data ownership & exports',
        'copy' => 'Export student lists, attendance logs, fee collections, and academic records in standard formats whenever your office needs an archive.',
    ],
];
?>
<main id="main">
  <section class="page-hero wrap">
    <span class="page-kicker">INSTITUTIONAL ARCHITECTURE</span>
    <h1>Software built around<br><em>how Bangladeshi schools operate.</em></h1>
    <p class="lead">School offices need predictable printing, clear user roles, and clean separation of school records. Here is how School ERP is structured from the ground up.</p>

    <div class="kpi-band">
      <div class="kpi-item">
        <span class="kpi-value">1</span>
        <span class="kpi-label">Dedicated database per school</span>
      </div>
      <div class="kpi-item">
        <span class="kpi-value">2</span>
        <span class="kpi-label">Full Bangla &amp; English support</span>
      </div>
      <div class="kpi-item">
        <span class="kpi-value">60m</span>
        <span class="kpi-label">Hourly sandbox reset cycle</span>
      </div>
      <div class="kpi-item">
        <span class="kpi-value">100%</span>
        <span class="kpi-label">Exportable school records</span>
      </div>
    </div>
  </section>

  <section class="section wrap" style="padding-top:24px;">
    <div class="feature-grid">
      <?php foreach ($pillars as $pillar): ?>
        <article class="why-card">
          <span class="feature-number"><?= erp_e($pillar['num']) ?></span>
          <h3 style="margin:20px 0 10px;font-size:1.18rem;"><?= erp_e($pillar['title']) ?></h3>
          <p style="font-size:0.92rem;color:var(--muted);margin-bottom:0;"><?= erp_e($pillar['copy']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="why-section">
    <div class="wrap why-grid">
      <div>
        <span class="eyebrow">ROLLOUT WITHOUT GUESSWORK</span>
        <h2>Verify the workflow<br>with your own staff.</h2>
        <p>Instead of static slides, we give your principal, office clerk, and senior teachers direct access to a private sandbox that resets cleanly every hour.</p>
        <div class="actions" style="margin-top:24px;">
          <a class="btn" href="/demo/">
            <span>Open public demo</span>
            <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
          </a>
        </div>
      </div>
      <div class="why-list">
        <article>
          <span>01</span>
          <div>
            <h3>Verify A4 prints on office printers</h3>
            <p>Generate sample admit cards, fee receipts, and mark sheets from the demo admin panel and print them right away.</p>
          </div>
        </article>
        <article>
          <span>02</span>
          <div>
            <h3>Confirm role boundaries</h3>
            <p>Open admin, teacher, and student panels side by side in the same browser to see how permissions work across roles.</p>
          </div>
        </article>
        <article>
          <span>03</span>
          <div>
            <h3>Plan migration safely</h3>
            <p>Once your team approves the workflow, we review existing spreadsheets and agree on validation checks before importing records.</p>
          </div>
        </article>
      </div>
    </div>
  </section>

  <section class="wrap cta" style="margin-top:64px;margin-bottom:76px;">
    <div>
      <span class="eyebrow">READY FOR A WALKTHROUGH?</span>
      <h2>Prepare your school's<br>onboarding checklist.</h2>
      <p>Review what to gather before a dedicated walkthrough or request a session now.</p>
    </div>
    <div class="actions">
      <a class="btn light" href="/demo/#request">
        <span>Request a walkthrough</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
      <a class="btn secondary" href="/contact">Contact &amp; checklist</a>
    </div>
  </section>
</main>
<?php landing_footer(); ?>
