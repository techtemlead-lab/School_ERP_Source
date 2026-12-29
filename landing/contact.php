<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/layout.php';

landing_header(
    'Contact & Onboarding',
    'Prepare for a dedicated School ERP walkthrough, review our onboarding checklist, and connect with our team.',
    '/contact'
);

$checklist = [
    [
        'num' => '01',
        'title' => 'Approximate student & staff count',
        'copy' => 'Share active student numbers and teaching/office staff count so we can confirm the matching plan tier.',
    ],
    [
        'num' => '02',
        'title' => 'Branches, shifts & academic pattern',
        'copy' => 'Note whether you operate morning/day shifts, multiple campuses, or Bangla/English version sections.',
    ],
    [
        'num' => '03',
        'title' => 'Existing records & migration format',
        'copy' => 'Let us know if student lists or fee dues currently live in Excel sheets, CSV exports, or paper registers.',
    ],
];
?>
<main id="main">
  <section class="page-hero wrap">
    <span class="page-kicker">ONBOARDING &amp; WALKTHROUGHS</span>
    <h1>Plan your school's<br><em>rollout with clarity.</em></h1>
    <p class="lead">Use our single walkthrough request form to share your school structure, schedule a dedicated session, or ask about data migration and pricing.</p>
    <div class="actions" style="margin-top:24px;">
      <a class="btn" href="/demo/#request">
        <span>Request a dedicated walkthrough</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
      </a>
      <a class="btn secondary" href="/demo/">Try the public sandbox first</a>
    </div>
  </section>

  <section class="section wrap" style="padding-top:24px;">
    <div class="section-heading">
      <span class="eyebrow">READINESS CHECKLIST</span>
      <h2>What to prepare before your walkthrough.</h2>
      <p>Having these three details ready helps our team tailor your dedicated demo environment and rollout timeline.</p>
    </div>
    <div class="checklist-grid">
      <?php foreach ($checklist as $item): ?>
        <article class="checklist-card">
          <span class="feature-number"><?= erp_e($item['num']) ?></span>
          <h3 style="margin:20px 0 10px;font-size:1.18rem;"><?= erp_e($item['title']) ?></h3>
          <p style="font-size:0.92rem;color:var(--muted);margin-bottom:0;"><?= erp_e($item['copy']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="section wrap" style="padding-top:16px;">
    <div class="section-heading">
      <span class="eyebrow">WAYS TO CONNECT</span>
      <h2>Choose the quickest next step.</h2>
      <p>Every enquiry routes to our ERP implementation team without creating any subscription obligation.</p>
    </div>
    <div class="channel-grid">
      <article class="channel-card">
        <span class="feature-number">01</span>
        <h3 style="margin:20px 0 10px;font-size:1.18rem;">Dedicated demo intake</h3>
        <p style="font-size:0.92rem;color:var(--muted);margin-bottom:20px;">Submit your school name, phone, email, student count, and priority modules for a scheduled walkthrough.</p>
        <a class="btn" href="/demo/#request">
          <span>Open request form</span>
          <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
        </a>
      </article>

      <article class="channel-card">
        <span class="feature-number">02</span>
        <h3 style="margin:20px 0 10px;font-size:1.18rem;">Self-guided public sandbox</h3>
        <p style="font-size:0.92rem;color:var(--muted);margin-bottom:20px;">Explore Shapla Model School portals immediately in your browser with automatic hourly resets.</p>
        <a class="btn secondary" href="/demo/">
          <span>Explore public demo</span>
          <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
        </a>
      </article>

      <article class="channel-card">
        <span class="feature-number">03</span>
        <h3 style="margin:20px 0 10px;font-size:1.18rem;">Plans &amp; app downloads</h3>
        <p style="font-size:0.92rem;color:var(--muted);margin-bottom:20px;">Review Bangladeshi taka pricing tiers or download the Android APK and Windows desktop builds.</p>
        <div class="actions">
          <a class="text-link" href="/plans">
            <span>View plans</span>
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </a>
          <a class="text-link" href="/download">
            <span>Download apps</span>
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
          </a>
        </div>
      </article>
    </div>
  </section>

  <section class="wrap cta" style="margin-bottom:76px;">
    <div>
      <span class="eyebrow">READY WHEN YOU ARE</span>
      <h2>Book a walkthrough<br>around your school calendar.</h2>
      <p>Submitted requests stay safely stored for our team and are never affected by hourly demo resets.</p>
    </div>
    <a class="btn light" href="/demo/#request">
      <span>Book a demo</span>
      <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
    </a>
  </section>
</main>
<?php landing_footer(); ?>
