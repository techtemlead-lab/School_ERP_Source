<?php
require_once __DIR__ . '/config/runtime.php';
if (erp_host() !== erp_primary_host()) {
    erp_stop(404, 'Not found.');
}
require_once __DIR__ . '/landing/layout.php';
landing_header('Terms of use', 'Explore the ERP responsibly', '/terms.php');
?>
<main id="main" class="wrap policy-page">
  <header class="policy-head">
    <span class="eyebrow">SCHOOL ERP POLICIES</span>
    <h1>Terms of use</h1>
    <p class="lead">Explore the ERP responsibly</p>
  </header>
  <div class="policy-sections">
    <section class="policy-section">
      <h2>Public demo</h2>
      <p>The public demo is for evaluation. The school, people and records are fictional. Do not upload personal, financial, confidential or unlawful information. Do not attempt to access other visitors’ sandboxes or the real master panel.</p>
    </section>
    <section class="policy-section">
      <h2>Temporary changes</h2>
      <p>All public demo changes expire at the next clock hour. Save exports or printouts before then. The public demo is not a place to store work permanently.</p>
    </section>
    <section class="policy-section">
      <h2>Services and plans</h2>
      <p>Published prices are subscription guidance. The signed proposal confirms capacity, modules, support scope, connection fee, taxes and renewal terms. Requesting a demo creates no payment obligation.</p>
    </section>
    <section class="policy-section">
      <h2>Integrations</h2>
      <p>Public demo SMS and WhatsApp are simulated. Payments, external API connections and live credentials are disabled. Production integration requirements must be assessed separately.</p>
    </section>
  </div>
</main>
<?php landing_footer(); ?>
