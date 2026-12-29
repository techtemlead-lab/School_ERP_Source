<?php
if (!defined('ERP_LANDING_ENTRY')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/layout.php';

landing_header(
    'Plans & Pricing',
    'Compare Basic, Standard, and Premium School ERP plans in Bangladeshi taka, billing cycles, allowances, and onboarding scope.',
    '/plans'
);
?>
<main id="main">
  <section class="page-hero wrap">
    <span class="page-kicker">SUBSCRIPTION TIERS</span>
    <h1>Transparent taka pricing.<br><em>Built for institutional scale.</em></h1>
    <p class="lead">Every plan includes a dedicated school database, your own public school website, scheduled backups, and web plus mobile/desktop portal access.</p>
  </section>

  <?php require __DIR__ . '/plans.php'; ?>

  <section class="section wrap" style="padding-top:24px;">
    <div class="section-heading">
      <span class="eyebrow">TIER COMPARISON</span>
      <h2>Compare module coverage across plans.</h2>
      <p>Review what is included in Basic, Standard, and Premium before booking a walkthrough.</p>
    </div>

    <div class="table-scroll">
      <table class="compare-table">
        <thead>
          <tr>
            <th>Capability</th>
            <th>Basic</th>
            <th>Standard</th>
            <th>Premium</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <th>Active student allowance</th>
            <td>Up to 300 students</td>
            <td>Up to 750 students</td>
            <td>Up to 1,500 students</td>
          </tr>
          <tr>
            <th>Included campuses / branches</th>
            <td>1 branch</td>
            <td>2 branches</td>
            <td>5 branches</td>
          </tr>
          <tr>
            <th>Admissions &amp; student records</th>
            <td>Included</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Attendance &amp; daily summaries</th>
            <td>Included</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Fees &amp; taka receipts</th>
            <td>Included</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>School website &amp; notices</th>
            <td>Included</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Result Engine v2 &amp; report cards</th>
            <td>Standard reports</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Staff records &amp; payroll</th>
            <td>Not included</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Library &amp; inventory workflows</th>
            <td>Not included</td>
            <td>Included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Transport &amp; hostel workflows</th>
            <td>Not included</td>
            <td>Not included</td>
            <td>Included</td>
          </tr>
          <tr>
            <th>Branch reporting &amp; custom rollout</th>
            <td>Standard setup</td>
            <td>Onboarding walkthrough</td>
            <td>Migration &amp; rollout support</td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>

  <section class="section wrap faq" style="padding-top:16px;">
    <div>
      <span class="eyebrow">BILLING &amp; ONBOARDING</span>
      <h2>Questions about plans and setup.</h2>
    </div>
    <div>
      <details>
        <summary>How does yearly billing save two months?</summary>
        <p>Yearly plans charge 10 monthly periods for 12 full months of service (৳15,000 for Basic, ৳30,000 for Standard, and ৳50,000 for Premium).</p>
      </details>
      <details>
        <summary>What does the initial connection fee cover?</summary>
        <p>It covers tenant domain provisioning, database setup, template configuration, and initial administrator handover agreed before launch.</p>
      </details>
      <details>
        <summary>Can we upgrade mid-year if student enrollment grows?</summary>
        <p>Yes. Upgrading capacity or branches never deletes existing school records, archived students, or past financial receipts.</p>
      </details>
    </div>
  </section>

  <section class="wrap cta" style="margin-bottom:76px;">
    <div>
      <span class="eyebrow">NEED A CUSTOM CAPACITY?</span>
      <h2>Tell us your student count<br>and campus structure.</h2>
      <p>Requesting a walkthrough or proposal creates no payment obligation.</p>
    </div>
    <div class="actions">
      <a class="btn light" href="/demo/#request">
        <span>Request a proposal</span>
        <svg class="btn-icon" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
      </a>
      <a class="btn secondary" href="/contact">Onboarding checklist</a>
    </div>
  </section>
</main>
<?php landing_footer(); ?>
