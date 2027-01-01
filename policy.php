<?php
require_once __DIR__ . '/config/runtime.php';
if (erp_host() !== erp_primary_host()) {
    erp_stop(404, 'Not found.');
}
require_once __DIR__ . '/landing/layout.php';
landing_header('Demo & data policy', 'A predictable, private space to try school workflows', '/policy.php');
?>
<main id="main" class="wrap policy-page">
  <header class="policy-head">
    <span class="eyebrow">SCHOOL ERP POLICIES</span>
    <h1>Demo &amp; data policy</h1>
    <p class="lead">A predictable, private space to try school workflows</p>
  </header>
  <div class="policy-sections">
    <section class="policy-section">
      <h2>Hourly schedule</h2>
      <p>The server worker runs at minute 00 of every hour in Asia/Dhaka: 1:00, 2:00, 3:00 and so on. Activity and data entry never move this deadline. Expired sandboxes are inaccessible immediately at the boundary, even while the worker finishes deletion.</p>
    </section>
    <section class="policy-section">
      <h2>Visitor isolation</h2>
      <p>Admin, teacher and student portals in one browser use the same private demo database. Another browser has different records. Clearing cookies loses access to your existing sandbox until it is removed at reset.</p>
    </section>
    <section class="policy-section">
      <h2>Restrictions</h2>
      <p>Passwords, account administration and security settings are locked. External messages are simulated, while payments and external integrations are disabled. Uploads are limited to approved file types, 2 MB per file and 20 MB per sandbox.</p>
    </section>
    <section class="policy-section">
      <h2>Export and print</h2>
      <p>You may use panel exports and printing. The demo banner also offers an export of permitted records for the currently signed-in role. Save your downloads before reset.</p>
    </section>
    <section class="policy-section">
      <h2>Browser storage</h2>
      <p>Form drafts are optional and expire with the same server hour. Active pages clear them at reset. A closed browser cannot execute a timer; expired drafts are cleared when the demo is next opened.</p>
    </section>
    <section class="policy-section">
      <h2>Dedicated demos</h2>
      <p>Dedicated demos are arranged by the ERP team with a separate scope and retention period. The enquiry form is stored independently from the public demo and does not reset hourly.</p>
    </section>
  </div>
</main>
<?php landing_footer(); ?>
