<?php
require_once __DIR__ . '/config/runtime.php';
if (erp_host() !== erp_primary_host()) {
    erp_stop(404, 'Not found.');
}
require_once __DIR__ . '/landing/layout.php';
landing_header('Privacy', 'How we handle demo and enquiry information', '/privacy.php');
?>
<main id="main" class="wrap policy-page">
  <header class="policy-head">
    <span class="eyebrow">SCHOOL ERP POLICIES</span>
    <h1>Privacy</h1>
    <p class="lead">How we handle demo and enquiry information</p>
  </header>
  <div class="policy-sections">
    <section class="policy-section">
      <h2>Public demo information</h2>
      <p>Use fictional information only. Each browser receives a separate temporary school database. Demo records and uploads expire at the next clock hour in Asia/Dhaka. Public demo passwords cannot be changed.</p>
    </section>
    <section class="policy-section">
      <h2>Cookies and optional drafts</h2>
      <p>An essential host-specific session cookie and an opaque demo visitor cookie connect you to your sandbox. Optional form drafts use local storage in that browser, never passwords or access keys. Open pages clear drafts at the reset; closed browsers clear expired drafts on the next demo visit.</p>
    </section>
    <section class="policy-section">
      <h2>Dedicated demo requests</h2>
      <p>Your name, school, contact details, student count and requirements are saved for authorised ERP administrators to review and contact you. These requests are separate from the hourly public demo. Connection addresses are hashed for request limits.</p>
    </section>
    <section class="policy-section">
      <h2>Access and removal</h2>
      <p>Use the dedicated demo form to ask the ERP team about your enquiry or request its removal. Your production school data arrangements, access and retention must be agreed separately before onboarding.</p>
    </section>
    <section class="policy-section">
      <h2>Exports</h2>
      <p>Files you download or print are stored on your own device and are outside the public demo reset. Keep them secure and remove them when no longer needed.</p>
    </section>
  </div>
</main>
<?php landing_footer(); ?>
